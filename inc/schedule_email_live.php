<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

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

	for ( $num = 5; $num >= 1; $num-- ) {
		if ( $num == 5 || $num == 4 ) {
			$live_video_data = isset( $webinar_data->webinar_live_video ) ? $webinar_data->webinar_live_video : '';
			if ( $live_video_data == '' ) {
				continue;
			}
		}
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
			&& ! in_array( (string) $webinar_data->{"email_notiff_status_{$num}"}, array( 'sent', 'skipped' ), true )
			&& null !== $notif_ts
			&& (
				( 3 === (int) $num && $time >= ( $notif_ts - wi_live_email_adaptive_offset_sec( $campaignID ) ) )
				|| ( 3 !== (int) $num && function_exists( 'wi_mail_notif_should_dispatch_now' ) && wi_mail_notif_should_dispatch_now( $webinar_data, $num, $time ) )
			)
		) {
			if ( isset( $webinar_data->webinar_date ) ) {
				WebinarIgnition_Logs::add( webinarignition_prettifyNotificationTitle( $num ) . " ($notification_date) " . __( 'triggered for webinar starting on', 'webinar-ignition' ) . " {$webinar_data->webinar_date} @ {$webinar_data->webinar_start_time} ($webinar_utc)", $campaignID, WebinarIgnition_Logs::LIVE_EMAIL );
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
			$wi_diag_key = 'wi_mail_cron_diag_' . absint( $campaignID );
			if ( ! get_transient( $wi_diag_key ) && class_exists( 'WebinarIgnition_Logs' ) ) {
				set_transient( $wi_diag_key, 1, 5 * MINUTE_IN_SECONDS );
				WebinarIgnition_Logs::add(
					sprintf(
						'Reminder #%1$d skip: notif_ts=%2$s now=%3$s status=%4$s tz=%5$s',
						$num,
						$notification_date,
						gmdate( 'Y-m-d H:i', $time ),
						$webinar_data->{"email_notiff_status_{$num}"},
						$wi_tz_raw
					),
					$campaignID,
					WebinarIgnition_Logs::LIVE_EMAIL
				);
			}
		}//end if
	}//end for
	//
	// #####################################
	//
	// NOTIFICATION TXT
	//
	// #####################################
	//

	if ( isset( $webinar_data->email_twilio ) && $webinar_data->email_twilio != 'off' ) {

		$notification_date = webinarignition_build_time( $webinar_data->email_twilio_date, $webinar_data->email_twilio_time );
		$twilio_ts         = null;
		$dt_twilio         = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $notification_date, $wi_webinar_dtz );
		if ( $dt_twilio instanceof DateTimeImmutable ) {
			$twilio_ts = $dt_twilio->getTimestamp();
		} else {
			$twilio_ts = strtotime( $notification_date );
		}
		if ( isset( $webinar_data->email_twilio_status ) && $webinar_data->email_twilio_status != 'sent' && null !== $twilio_ts && ( $time - $twilio_ts ) >= 0 ) {

			WebinarIgnition_Logs::add( "TXT notification ($notification_date) " . __( 'triggered for webinar starting on', 'webinar-ignition' ) . " {$webinar_data->webinar_date} @ {$webinar_data->webinar_start_time} ($webinar_utc)", $campaignID, WebinarIgnition_Logs::LIVE_SMS );
			if ( ! empty( $webinar_data->twilio_id ) && ! empty( $webinar_data->twilio_token ) ) {
				webinarignition_send_txt( $webinar_data );
				$webinar_data->email_twilio_status = 'sent';
			}

			update_option( 'webinarignition_campaign_' . $campaignID, $webinar_data );
		}
	}
}//end if
