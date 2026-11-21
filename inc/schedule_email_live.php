<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

if ( ! function_exists( 'wi_mail_cron_log_state_already_written' ) ) {
	/**
	 * #A1441: one line per state for the host's mail log — and it has to survive a cache flush.
	 *
	 * The three throttles below used to keep their mark in a transient. On a site with a
	 * persistent object cache a transient with an expiry lives ONLY in that cache — measured on
	 * staging: get_transient() returned the mark while wp_options held nothing at all. So every
	 * object-cache flush (plugin update, cache purge, deploy) wiped the mark and the identical
	 * diagnostic line was written to the mail log again. The signature was unmistakable: five
	 * campaigns writing their byte-identical "Reminder skip" state in the SAME second, ~15 lines
	 * an hour, 2100 rows in two days — where the design promised silence for a day.
	 *
	 * An option is read through the object cache just the same, but it falls back to the row in
	 * the database, so a flush costs one query instead of one wrong log line. Written only when
	 * the state actually changed, so the extra write is rare. Autoload stays off — this is never
	 * needed on a front-end request.
	 *
	 * @param string $key    Option name (per campaign, cleaned up on campaign delete).
	 * @param string $stamp  Fingerprint of the state being reported.
	 * @param int    $window Seconds the same state stays silent.
	 * @return bool True when this exact state was already written inside the window.
	 */
	function wi_mail_cron_log_state_already_written( $key, $stamp, $window ) {
		$mark = get_option( $key, array() );
		if ( is_array( $mark )
			&& isset( $mark['stamp'], $mark['time'] )
			&& (string) $mark['stamp'] === (string) $stamp
			&& ( time() - (int) $mark['time'] ) < (int) $window
		) {
			return true;
		}
		update_option( $key, array( 'stamp' => (string) $stamp, 'time' => time() ), false );
		return false;
	}
}

if ( ! isset( $campaignID ) ) {
	require_once 'schedule_notifications.php';
} else {
	// Get Results
	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaignID );
	if ( function_exists( 'wi_mail_notif_apply_impossible_skips' ) && is_object( $webinar_data ) ) {
		$wi_skip_before = isset( $webinar_data->email_notiff_status_1 ) ? (string) $webinar_data->email_notiff_status_1 : '';
		$webinar_data   = wi_mail_notif_apply_impossible_skips( $webinar_data );
		if ( $wi_skip_before !== ( isset( $webinar_data->email_notiff_status_1 ) ? (string) $webinar_data->email_notiff_status_1 : '' ) ) {
			update_option( 'webinarignition_campaign_' . $campaignID, $webinar_data );
		}
	}
	if ( ! empty( $webinar_data->time_format ) && ( $webinar_data->time_format == '12hour' || $webinar_data->time_format == '24hour' ) ) { // old formats
		$webinar_data->time_format = get_option( 'time_format', 'H:i' );
	}
	$time_format = isset( $webinar_data->time_format ) ? $webinar_data->time_format : get_option( 'time_format', 'H:i' );

	// SETUP :: Core Time Settings — A046: use IANA-normalized campaign TZ + immutable "now" (no strtotime(server-TZ) drift).
	$wi_tz_raw = isset( $webinar_data->webinar_timezone ) ? (string) $webinar_data->webinar_timezone : 'UTC';
	if ( class_exists( 'WiEventSchedule' ) ) {
		$wi_tz_raw = WiEventSchedule::normalize_tz( $wi_tz_raw );
	}
	try {
		$wi_webinar_dtz = new DateTimeZone( $wi_tz_raw );
	} catch ( Exception $e ) {
		$wi_webinar_dtz = new DateTimeZone( 'UTC' );
	}
	$wi_now_webinar = new DateTimeImmutable( 'now', $wi_webinar_dtz );
	$date_and_time  = $wi_now_webinar->format( 'Y-m-d H:i' );
	$date_only      = $wi_now_webinar->format( 'Y-m-d' );
	$time_only      = $wi_now_webinar->format( 'H:i' );
	$time_only_e    = array_map( 'intval', explode( ':', $time_only . ':0' ) );

	// Unix "now" for comparisons (UTC instant).
	$time = $wi_now_webinar->getTimestamp();

	// Canonical local event date for day-before guard (prefer persisted GMT instant).
	$wi_event_local_date = null;
	if ( ! empty( $webinar_data->webinar_event_start_gmt ) ) {
		try {
			$wi_event_local_date = ( new DateTimeImmutable( $webinar_data->webinar_event_start_gmt, new DateTimeZone( 'UTC' ) ) )
				->setTimezone( $wi_webinar_dtz )
				->format( 'm-d-Y' );
		} catch ( Exception $e ) {
			$wi_event_local_date = null;
		}
	}
	if ( null === $wi_event_local_date && ! empty( $webinar_data->webinar_date ) ) {
		$wi_event_local_date = (string) $webinar_data->webinar_date;
	}

	// UTC instant of live start — used for catch-up sends after reschedule (queued, past notif, before event).
	$wi_event_start_ts = null;
	if ( ! empty( $webinar_data->webinar_event_start_gmt ) ) {
		try {
			$wi_event_start_ts = ( new DateTimeImmutable( $webinar_data->webinar_event_start_gmt, new DateTimeZone( 'UTC' ) ) )->getTimestamp();
		} catch ( Exception $e ) {
			$wi_event_start_ts = null;
		}
	}


	// #####################################
	//
	// ### Schedule Checks - Match Time/Date
	//
	// #####################################
	//
	// NOTIFICATION EMAIL #1
	//
	// #####################################
	//
	$timeonly = true;
	$webinar_timezone = isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : 'UTC';
	$webinar_utc      = trim( webinarignition_get_time_tz( $time, $time_format, $webinar_timezone, true, $timeonly ) );

	// #A1130: the adaptive early-send window for reminder #3 only applies when #3 is
	// actually scheduled at the live start; a #3 deliberately offset (e.g. 1 hour before,
	// per the AI "5 mails before" frame) dispatches on its normal schedule instead.
	$wi_slot3_at_live = function_exists( 'wi_mail_notif_slot3_is_at_live' ) ? wi_mail_notif_slot3_is_at_live( $webinar_data ) : true;

	// #A1357 (O): every waiting slot of this campaign, collected in the loop and reported in one
	// line afterwards.
	$wi_diag_pending = array();
	// A slot whose due time is still ahead was not skipped, it is simply not due yet — the label
	// below says so instead of reading like a defect to the host and to support.
	$wi_diag_has_past = false;

	for ( $num = 5; $num >= 1; $num-- ) {
		$webinar_timestamp   = null;
		$notification_date   = '';
		$notif_ts            = null;
		if ( isset( $webinar_data->{"email_notiff_date_{$num}"} ) && isset( $webinar_data->{"email_notiff_time_{$num}"} ) ) {
			// A060-P1: always via WiEventSchedule kernel (no strtotime without explicit TZ).
			if ( function_exists( 'wi_mail_notif_slot_notif_dt' ) ) {
				$dt_notif = wi_mail_notif_slot_notif_dt( $webinar_data, $num );
			} else {
				$notification_date = webinarignition_build_time( $webinar_data->{"email_notiff_date_{$num}"}, $webinar_data->{"email_notiff_time_{$num}"} );
				$dt_notif          = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $notification_date, $wi_webinar_dtz );
			}
			if ( $dt_notif instanceof DateTimeImmutable ) {
				$notif_ts = $dt_notif->getTimestamp();
				if ( function_exists( 'wi_mail_notif_slot_notif_ts' ) ) {
					$notif_ts = wi_mail_notif_slot_notif_ts( $webinar_data, $num );
				}
			}
		}
		$wi_self_heal_changed = false;
		if ( function_exists( 'wi_mail_notif_cron_self_heal_slot' ) && null !== $notif_ts ) {
			list( $webinar_data, $notif_ts, $wi_self_heal_changed ) = wi_mail_notif_cron_self_heal_slot( $webinar_data, $campaignID, $num, $notif_ts, $wi_webinar_dtz );
			if ( $wi_self_heal_changed ) {
				update_option( 'webinarignition_campaign_' . $campaignID, $webinar_data );
			}
		}
		if (
			isset( $webinar_data->{'email_notiff_' . $num} )
			&& $webinar_data->{'email_notiff_' . $num} != 'off'
			&& isset( $webinar_data->{"email_notiff_status_{$num}"} )
			&& ! wi_mail_notif_is_terminal_status( (string) $webinar_data->{"email_notiff_status_{$num}"} )
			&& null !== $notif_ts
			&& (
				( 3 === (int) $num && $wi_slot3_at_live && $time >= max( (int) $notif_ts, (int) ( function_exists( 'wi_mail_notif_live_start_ts' ) ? (int) wi_mail_notif_live_start_ts( $webinar_data ) : 0 ) ) )
				|| ( ( 3 !== (int) $num || ! $wi_slot3_at_live ) && function_exists( 'wi_mail_notif_should_dispatch_now' ) && wi_mail_notif_should_dispatch_now( $webinar_data, $num, $time ) )
			)
		) {
			if ( isset( $webinar_data->webinar_date ) ) {
				// #A1357 (O), second place, same cause as the skip line below: $notification_date is
				// only filled in the fallback branch above, so every send was recorded as
				// "Day Before Notification () triggered for ..." — empty brackets where the due
				// time belongs. Read back on staging: 5 of 5 newest send records were empty.
				$wi_sent_due = '';
				try {
					$wi_sent_due = ( new DateTimeImmutable( '@' . (int) $notif_ts ) )->setTimezone( $wi_webinar_dtz )->format( 'Y-m-d H:i' );
				} catch ( Exception $e ) {
					$wi_sent_due = gmdate( 'Y-m-d H:i', (int) $notif_ts ) . ' UTC';
				}
				// #A1366: this line is written BEFORE the send is attempted, and the slot only leaves
				// this branch once its status becomes terminal. Whenever the attempt queues nothing —
				// a campaign still in draft (mail deliberately paused, #A1041), a campaign with no
				// leads at all, or a past slot whose leads were all served already — the status stays
				// 'queued' and the very same "triggered" line is written again on every cron tick,
				// for as long as the campaign exists. Measured on staging 2026-07-30: 71,778 such
				// lines in 24h across 138 campaigns (~565 per campaign per day, one per tick), in a
				// wp_wi_logs table that had grown to 2.9M rows / 463 MB. Published campaigns are
				// affected too, not only drafts: #92 (37 leads, slots 1-4 sent) keeps reporting its
				// last unresolved slot forever. Same fingerprint throttle as the skip line below —
				// unchanged state stays silent, while a real send, a moved reminder or a changed
				// status differs from the mark and is logged at once. A slot that actually sends
				// leaves this branch on the next tick, so a genuine send is logged exactly as before.
				$wi_trig_key   = 'wi_mail_cron_trig_' . absint( $campaignID ) . '_' . absint( $num );
				$wi_trig_stamp = md5(
					implode(
						'|',
						array(
							(int) $num,
							(string) $wi_sent_due,
							(string) $webinar_data->webinar_date,
							(string) ( isset( $webinar_data->webinar_start_time ) ? $webinar_data->webinar_start_time : '' ),
							(string) ( isset( $webinar_data->{"email_notiff_status_{$num}"} ) ? $webinar_data->{"email_notiff_status_{$num}"} : '' ),
						)
					)
				);
				if ( ! wi_mail_cron_log_state_already_written( $wi_trig_key, $wi_trig_stamp, DAY_IN_SECONDS ) ) {
					WebinarIgnition_Logs::add( webinarignition_prettifyNotificationTitle( $num ) . " ($wi_sent_due) " . __( 'triggered for webinar starting on', 'webinar-ignition' ) . " {$webinar_data->webinar_date} @ {$webinar_data->webinar_start_time} ($webinar_utc)", $campaignID, WebinarIgnition_Logs::LIVE_EMAIL );
				}
			}

			if ( function_exists( 'webinarignition_queue_live_notif_as' ) ) {
				webinarignition_queue_live_notif_as( $campaignID, $num, $webinar_data );
			} else {
				webinarignition_send_email( $campaignID, $num, $webinar_data );
			}

		} elseif (
			isset( $webinar_data->{'email_notiff_' . $num} )
			&& 'off' !== $webinar_data->{'email_notiff_' . $num}
			&& isset( $webinar_data->{"email_notiff_status_{$num}"} )
			&& 'queued' === (string) $webinar_data->{"email_notiff_status_{$num}"}
			&& null !== $notif_ts
		) {
			// #A1357 (O): this is the ONE line that answers "when was this reminder due, and what
			// time is it now" — and it answered neither. It printed $notification_date, which is
			// only ever assigned in the fallback branch above (line ~94, when
			// wi_mail_notif_slot_notif_dt() is missing); on a real install that helper exists, so
			// the variable stayed '' on every campaign, always. Measured on staging: 3,282 such
			// lines in 24h across 25 campaigns, every single one with an empty notif_ts. The real
			// instant was in $notif_ts all along, one variable away. Second half of the same
			// problem: "now" came from gmdate() (UTC) and sat right next to tz=America/Panama,
			// five hours apart with nothing saying so — the two clocks in one line could not be
			// compared. Both are now rendered in the campaign's own timezone, the one the host
			// reads in the reminder settings. Collected here and written once after the loop, see
			// the writer below for why.
			$wi_diag_due = '';
			try {
				$wi_diag_due = ( new DateTimeImmutable( '@' . (int) $notif_ts ) )->setTimezone( $wi_webinar_dtz )->format( 'Y-m-d H:i' );
			} catch ( Exception $e ) {
				$wi_diag_due = gmdate( 'Y-m-d H:i', (int) $notif_ts ) . ' UTC';
			}
			if ( (int) $notif_ts <= (int) $time ) {
				$wi_diag_has_past = true;
			}
			$wi_diag_pending[ $num ] = sprintf(
				'#%1$d due %2$s (%3$s)',
				$num,
				$wi_diag_due,
				(string) $webinar_data->{"email_notiff_status_{$num}"}
			);
		}//end if
	}//end for

	// #A1357 (O): one line per campaign, not one per waiting slot. The old throttle stored a bare
	// "1" for five minutes, which meant one line per campaign per cron tick forever — measured
	// here as 3,282 lines in 24h across 25 campaigns, and it grows with every webinar a host
	// sells. Keying the throttle per slot instead was measurably worse (three lines per tick,
	// each slot overwriting the previous one's mark), so the whole campaign reports together and
	// the mark is a fingerprint of WHAT was reported: unchanged state stays silent for a day,
	// while a host who moves a reminder or whose slot changes status gets a fresh line on the
	// very next tick instead of waiting the window out. "now" is deliberately not part of the
	// fingerprint — it changes every tick and would defeat the whole throttle.
	if ( ! empty( $wi_diag_pending ) && class_exists( 'WebinarIgnition_Logs' ) ) {
		ksort( $wi_diag_pending );
		$wi_diag_key   = 'wi_mail_cron_diag_' . absint( $campaignID );
		// The label is part of the fingerprint: a single-slot campaign keeps the very same
		// slot string when its due time passes, so without this the mark would hold the
		// reassuring "Reminder scheduled" for a whole day over a reminder that is overdue.
		$wi_diag_stamp = md5( ( $wi_diag_has_past ? 'past' : 'future' ) . ' | ' . implode( ' | ', $wi_diag_pending ) );
		if ( ! wi_mail_cron_log_state_already_written( $wi_diag_key, $wi_diag_stamp, DAY_IN_SECONDS ) ) {
			WebinarIgnition_Logs::add(
				sprintf(
					( $wi_diag_has_past ? 'Reminder skip: ' : 'Reminder scheduled: ' ) . '%1$s now=%2$s tz=%3$s (all times in campaign timezone)',
					implode( ' · ', $wi_diag_pending ),
					$date_and_time,
					$wi_tz_raw
				),
				$campaignID,
				WebinarIgnition_Logs::LIVE_EMAIL
			);
		}
	}
	//
	// #####################################
	//
	// NOTIFICATION TXT
	//
	// #####################################
	//

	// #A1354 (LOG-1): an SMS reminder that was never switched on is off, not on. The old gate only
	// rejected the literal 'off', so the empty default passed, built the date "0--0 ", and logged
	// once per campaign per cron tick forever — 158 of 198 campaigns on staging, ~463 MB of log.
	if ( ! empty( $webinar_data->email_twilio ) && $webinar_data->email_twilio != 'off' ) {

		$notification_date = webinarignition_build_time( $webinar_data->email_twilio_date, $webinar_data->email_twilio_time );
		$twilio_ts         = null;
		$dt_twilio         = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $notification_date, $wi_webinar_dtz );
		if ( $dt_twilio instanceof DateTimeImmutable ) {
			$twilio_ts = $dt_twilio->getTimestamp();
		} else {
			// #A1354: strtotime() answers false, not null, on an unusable date — the "null !== $twilio_ts"
			// gate below let that through and compared against 0, which is always due.
			$twilio_ts = strtotime( $notification_date );
			if ( false === $twilio_ts ) {
				$twilio_ts = null;
			}
		}
		if ( isset( $webinar_data->email_twilio_status ) && $webinar_data->email_twilio_status != 'sent' && null !== $twilio_ts && ( $time - $twilio_ts ) >= 0 ) {

			$wi_txt_blocked = '';
			if ( empty( $webinar_data->twilio_id ) || empty( $webinar_data->twilio_token ) ) {
				$wi_txt_blocked = 'no Twilio credentials are set';
			} elseif ( ! class_exists( 'Twilio\Rest\Client' ) ) {
				// #A1354: the Twilio SDK is not shipped with the plugin, so sending would raise a
				// fatal inside the mail cron and take that tick's EMAIL reminders down with it.
				$wi_txt_blocked = 'the Twilio library is not installed on this site';
			}

			if ( '' === $wi_txt_blocked ) {
				WebinarIgnition_Logs::add( "TXT notification ($notification_date) " . __( 'triggered for webinar starting on', 'webinar-ignition' ) . " {$webinar_data->webinar_date} @ {$webinar_data->webinar_start_time} ($webinar_utc)", $campaignID, WebinarIgnition_Logs::LIVE_SMS );
				webinarignition_send_txt( $webinar_data );
				$webinar_data->email_twilio_status = 'sent';

				update_option( 'webinarignition_campaign_' . $campaignID, $webinar_data );
			} else {
				// #A1354: due, but nothing can be sent — the status stays open, so this branch is
				// reached on every tick. Say the real reason once an hour instead of claiming
				// "triggered" every minute.
				$wi_txt_diag_key = 'wi_txt_cron_diag_' . absint( $campaignID );
				if ( class_exists( 'WebinarIgnition_Logs' )
					&& ! wi_mail_cron_log_state_already_written( $wi_txt_diag_key, md5( (string) $wi_txt_blocked ), HOUR_IN_SECONDS )
				) {
					WebinarIgnition_Logs::add(
						sprintf(
							'TXT notification (%1$s) due for webinar on %2$s, but %3$s — nothing sent.',
							$notification_date,
							$webinar_data->webinar_date,
							$wi_txt_blocked
						),
						$campaignID,
						WebinarIgnition_Logs::LIVE_SMS
					);
				}
			}
		}
	}
}//end if
