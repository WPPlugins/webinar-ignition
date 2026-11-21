<?php
use Twilio\Rest\Client;

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

if ( ! function_exists( 'wi_mail_wave_begin_live' ) && defined( 'WEBINARIGNITION_PATH' ) ) {
	$wi_mail_wave_path = WEBINARIGNITION_PATH . 'inc/wi-mail-wave-stats.php';
	if ( is_readable( $wi_mail_wave_path ) ) {
		require_once $wi_mail_wave_path;
	}
}

/**
 * Webinar live END instant (UTC unix) for abort checks. Returns 0 if unknown — do not abort.
 *
 * Warum das Ende und nicht der Start (Tobias 2026-11-14): die Live-Mail ("Wir sind live")
 * geht erst ab dem Start raus, nicht mehr zehn Minuten vorher. Ein Abbruch beim Start
 * wuerde sie deshalb genau in dem Moment toeten, in dem sie faellig wird. Der Abbruch
 * gehoert ans Ende: waehrend des Webinars darf die Mail raus, danach nicht mehr.
 *
 * @param object $webinar_data Campaign data object.
 * @return int Unix timestamp (UTC), or 0.
 */
if ( ! function_exists( 'wi_live_webinar_end_unix_for_notification_abort' ) ) {
function wi_live_webinar_end_unix_for_notification_abort( $webinar_data ) {
	if ( ! is_object( $webinar_data ) || ! class_exists( 'WiEventSchedule' ) ) {
		return 0;
	}
	$dt = WiEventSchedule::from_campaign_live( $webinar_data );
	if ( ! ( $dt instanceof DateTimeImmutable ) ) {
		return 0;
	}
	$duration = isset( $webinar_data->webinar_start_duration ) ? absint( $webinar_data->webinar_start_duration ) : 0;
	if ( $duration < 1 ) {
		$duration = 60; // Dieselbe Vorgabe wie WiEventSchedule::prepare_live_event().
	}
	return $dt->getTimestamp() + ( $duration * 60 );
}
}

/**
 * Replace the date slot of an instant-access mail.
 *
 * #M3 (2026-09-08): the instant "we're live" mail (slot #3) must not carry a date/time
 * line — there is no upcoming event time to announce. Canonical templates wrap the date
 * as "Date: Join us live on {DATE}" (evergreen seed) or "When we go live: {DATE}" (live
 * seed); the live send stack already drops the first form for replay slots (see
 * webinarignition_send_email()).
 *
 * #U1 (2026-09-11): the instant *confirmation* mail is a different mail and DOES name a
 * day — the one the registrant walks into right now. Its host template "Am {DATE} um 18:00"
 * must read "Am Dienstag um 18:00" in the campaign language (and "on Tuesday" in English),
 * never "Am um 18:00" or a literal {DATE}. Pass that localized weekday as $label; leave it
 * empty for the dateless "we're live" mail (the default keeps the previous behaviour).
 *
 * @param string $html  Mail body or subject.
 * @param string $label Localized weekday to fill {DATE} with; '' to drop the token.
 * @return string
 */
if ( ! function_exists( 'wi_mail_eg_instant_dateless' ) ) {
	function wi_mail_eg_instant_dateless( $html, $label = '' ) {
		$html = str_replace( '<p>Date: Join us live on {DATE}</p>', '', $html );
		$html = str_replace( 'Date: Join us live on {DATE}', '', $html );
		$html = str_replace( '<p>When we go live: {DATE}</p>', '', $html );
		$html = str_replace( 'When we go live: {DATE}', '', $html );
		return str_replace( '{DATE}', (string) $label, $html );
	}
}

/**
 * Localized weekday of an instant-access ("trk8=yes") slot.
 *
 * The instant slot starts right now, so it has no upcoming date — but it does have a
 * weekday, and that is what the confirmation's {DATE} must name ("Dienstag", "Tuesday",
 * "martes", …) in the campaign language. The caller is expected to have switched to the
 * campaign locale already (switch_to_locale), so wp_date() renders the localized name.
 * The lead's stored slot is preferred over "now" so a resend keeps the original day.
 *
 * @param object      $webinar_data Campaign data (timezone fallback).
 * @param object|null $lead         Lead row (lead_timezone, date_picked_and_live).
 * @return string Localized weekday name, or '' when it cannot be resolved.
 */
if ( ! function_exists( 'wi_mail_eg_instant_weekday' ) ) {
	function wi_mail_eg_instant_weekday( $webinar_data, $lead = null ) {
		$tz = ( is_object( $lead ) && ! empty( $lead->lead_timezone ) ) ? (string) $lead->lead_timezone : '';
		if ( '' === $tz && is_object( $webinar_data ) && ! empty( $webinar_data->webinar_timezone ) ) {
			$tz = (string) $webinar_data->webinar_timezone;
		}
		if ( class_exists( 'WiEventSchedule' ) ) {
			$tz = WiEventSchedule::normalize_tz( $tz );
		}
		if ( '' === $tz ) {
			$tz = wp_timezone_string();
		}
		try {
			$timezone = new DateTimeZone( $tz );
		} catch ( Exception $e ) {
			$timezone = wp_timezone();
		}

		$dt = false;
		if ( is_object( $lead ) && ! empty( $lead->date_picked_and_live ) ) {
			$dt = function_exists( 'wi_notif_dst_safe_create' )
				? wi_notif_dst_safe_create( (string) $lead->date_picked_and_live, $tz )
				: DateTimeImmutable::createFromFormat( 'Y-m-d H:i', (string) $lead->date_picked_and_live, $timezone );
		}
		if ( ! ( $dt instanceof DateTimeInterface ) ) {
			$dt = new DateTimeImmutable( 'now', $timezone );
		}

		return (string) wp_date( 'l', $dt->getTimestamp(), $timezone );
	}
}

// ####################################
//
// Check If Current Is Within Range Of Email Date
//
// ####################################


function webinarignition_dt_check( $start_date, $end_date, $date_from_db ) {
	// Convert to timestamp
	$start_ts = strtotime( $start_date );
	$end_ts = strtotime( $end_date );
	$user_ts = strtotime( $date_from_db );

	// Check that user date is between start & end
	if ( ( $user_ts >= $start_ts ) && ( $user_ts <= $end_ts ) ) {
		return 'yes';
	} else {
		return 'no';
	}
}

// ####################################
//
// Send Live-Webinar Email Notification
//
// ####################################
// --------------------------------------------------------------------------------------
function webinarignition_send_email( $ID, $num, $webinar_data, $wi_batch_last_id = 0, $wi_batch_mode = false, $wi_only_lead_id = 0 ) {
	if ( $webinar_data->{'email_notiff_' . $num} == 'off' ) {
		return;
	}
	if ( function_exists( 'wi_mail_notif_room_link_without_replay' ) && wi_mail_notif_room_link_without_replay( $webinar_data, $num ) ) {
		if ( class_exists( 'WebinarIgnition_Logs' ) ) {
			WebinarIgnition_Logs::add( __( 'Replay mail skipped: no replay video source set for this campaign.', 'webinar-ignition' ), $ID, WebinarIgnition_Logs::LIVE_EMAIL );
		}
		return;
	}
	$date_format    = ! empty( $webinar_data->date_format ) ? $webinar_data->date_format : get_option( 'date_format' );
	if ( ! empty( $webinar_data->time_format ) && ( $webinar_data->time_format == '12hour' || $webinar_data->time_format == '24hour' ) ) { // old formats
			$webinar_data->time_format = get_option( 'time_format', 'H:i' );
	}
		$time_format    = $webinar_data->time_format;

		global $wpdb;
		$table_db_name = $wpdb->prefix . 'webinarignition_leads';
		$wi_batch_last_id = absint( $wi_batch_last_id );
		$wi_batch_mode    = (bool) $wi_batch_mode;
		$wi_only_lead_id  = absint( $wi_only_lead_id );
		$wi_send_claimed  = false;

		if ( ( ! $wi_batch_mode || 0 === $wi_batch_last_id ) && $wi_only_lead_id < 1 ) {
			if ( function_exists( 'wi_mail_try_claim_live_notif' ) && ! wi_mail_try_claim_live_notif( (int) $ID, (int) $num ) ) {
				if ( function_exists( 'wi_mail_log_send_claim_skip' ) ) {
					wi_mail_log_send_claim_skip( (int) $ID, 'live', (int) $num, 0, WebinarIgnition_Logs::LIVE_EMAIL );
				}
				return $wi_batch_mode ? 0 : false;
			}
			$wi_send_claimed = true;
		}

		// #A1463: reset the wave tally once per wave, not once per pass. The second reset further
		// down ran on every batch chunk, so the stored recipient count only ever described the last
		// chunk — and when the registrant count was an exact multiple of the batch size, the extra
		// empty round zeroed it completely (measured: 38 leads, batch 19 => sent_ok 0).
		if ( 0 === $wi_batch_last_id && $wi_only_lead_id < 1 && function_exists( 'wi_mail_notif_tally_reset' ) ) {
			wi_mail_notif_tally_reset( (int) $ID, (int) $num );
		}

		if ( $wi_only_lead_id > 0 ) {
			$list = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table_db_name} WHERE app_id = %d AND ID = %d",
					(int) $ID,
					(int) $wi_only_lead_id
				),
				OBJECT
			);
		} elseif ( $wi_batch_mode && function_exists( 'wi_mail_batch_size' ) ) {
			$list = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table_db_name} WHERE app_id = %d AND ID > %d ORDER BY ID ASC LIMIT %d",
					(int) $ID,
					$wi_batch_last_id,
					wi_mail_batch_size()
				),
				OBJECT
			);
		} else {
			$list = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table_db_name} WHERE app_id = %d", (int) $ID ), OBJECT );
			$wi_list_count = is_array( $list ) ? count( $list ) : 0;
			if ( $wi_list_count > 0 && function_exists( 'wi_mail_batch_start_live' ) && function_exists( 'wi_mail_batch_should_queue_live' ) && wi_mail_batch_should_queue_live( (int) $ID, (int) $num, $wi_list_count ) ) {
				if ( wi_mail_batch_start_live( (int) $ID, (int) $num ) ) {
					if ( $wi_send_claimed && function_exists( 'wi_mail_release_live_notif_claim' ) ) {
						wi_mail_release_live_notif_claim( (int) $ID, (int) $num );
						$wi_send_claimed = false;
					}
					return true;
				}
				if ( $wi_send_claimed && function_exists( 'wi_mail_release_live_notif_claim' ) ) {
					wi_mail_release_live_notif_claim( (int) $ID, (int) $num );
					$wi_send_claimed = false;
				}
				return true;
			}
		}

		$wi_bulk_threshold = (int) apply_filters( 'wi_live_bulk_mail_stagger_threshold', 80, (int) $ID, (int) $num );
		$wi_should_stagger  = ( is_array( $list ) ? count( $list ) : 0 ) >= $wi_bulk_threshold;
		$wi_burst_current    = max( 10, (int) apply_filters( 'wi_live_bulk_mail_burst_start', 40, (int) $ID, (int) $num ) );
		$wi_send_in_burst    = 0;

		$wi_stagger_before_send = function () use ( &$wi_burst_current, &$wi_send_in_burst, $wi_should_stagger, $ID, $num ) {
			if ( ! $wi_should_stagger ) {
				return;
			}
			if ( $wi_send_in_burst > 0 && 0 === ( $wi_send_in_burst % $wi_burst_current ) ) {
				usleep( (int) apply_filters( 'wi_live_bulk_mail_chunk_gap_us', 200000, (int) $ID, (int) $num ) );
			}
		};

		$wi_note_send_attempt = function () use ( &$wi_send_in_burst ) {
			$wi_send_in_burst++;
		};

		$wi_on_send_fail = function () use ( &$wi_burst_current, &$wi_send_in_burst, $wi_should_stagger, $ID, $num ) {
			if ( ! $wi_should_stagger ) {
				return;
			}
			$wi_burst_current = max( 10, (int) floor( $wi_burst_current / 2 ) );
			$sleep_sec        = min( 5, max( 0, (int) apply_filters( 'wi_live_bulk_mail_error_sleep_sec', 2, (int) $ID, (int) $num ) ) );
			if ( $sleep_sec > 0 ) {
				sleep( $sleep_sec );
			}
			$wi_send_in_burst = 0;
		};

		$body = '';

	$Subject  = isset( $webinar_data->{'email_notiff_sbj_' . $num} ) ? $webinar_data->{'email_notiff_sbj_' . $num} : '';
	if ( ! empty( $webinar_data->templates_version ) || ( ! empty( $webinar_data->use_new_email_signup_template ) && ( $webinar_data->use_new_email_signup_template == 'yes' ) ) ) {

		// use new templates
		$webinar_data->emailheading     = isset( $webinar_data->{'email_notiff_' . $num . '_heading'} ) ? $webinar_data->{'email_notiff_' . $num . '_heading'} : '';
		$webinar_data->emailpreview     = isset( $webinar_data->{'email_notiff_' . $num . '_preview'} ) ? $webinar_data->{'email_notiff_' . $num . '_preview'} : '';
		$webinar_data->bodyContent      = isset( $webinar_data->{'email_notiff_body_' . $num} ) ? $webinar_data->{'email_notiff_body_' . $num} : '';
		$webinar_data->footerContent    = ( property_exists( $webinar_data, 'show_or_hide_local_notiff_' . $num . '_footer' ) && $webinar_data->{'show_or_hide_local_notiff_' . $num . '_footer'} == 'show' ) ? $webinar_data->{'local_notiff_' . $num . '_footer'} : '';

		$email                     = new WI_Emails();
		$getBodyEmail              = $email->webinarignition_build_email( $webinar_data );

	} else {

		$emailHead = WebinarignitionEmailManager::webinarignition_get_email_head();
		$getBodyEmail = $emailHead;
		$getBodyEmail .= $webinar_data->{'email_notiff_body_' . $num};
		$getBodyEmail .= '</html>';

	}
	if ( ! empty( $webinar_data->webinar_lang ) ) {
		switch_to_locale( $webinar_data->webinar_lang );
		WebinarignitionManager::webinarignition_load_participant_textdomain( $webinar_data->webinar_lang );
	}
	$translated_date      = webinarignition_get_localized_date( $webinar_data );
		// Normalize to IANA via kernel so legacy offsets and DST are handled correctly.
		$webinarTZ			  = isset( $webinar_data->webinar_timezone ) ? WiEventSchedule::normalize_tz( $webinar_data->webinar_timezone ) : wp_timezone_string();
		$timeonly = true;
		$body 				  = $getBodyEmail;
		$errs                 = 0;
		$mesg                 = '';

		// #A1463: this is the pass that WI deliberately leaves out of the mailing — bounced,
		// unreachable, paused or unsubscribed. Counted here, where the decision is made, so the
		// silent-loss guard never has to guess afterwards why somebody was not written to.
		$wi_skipped_on_purpose = 0;
		$wi_stopped_at_live    = false;

		$wi_track_live_wave = false;
		if ( ! $wi_batch_mode && function_exists( 'wi_mail_wave_begin_live' ) && ( 1 === (int) $num || 2 === (int) $num ) ) {
			$wi_track_live_wave = true;
			$wi_wave_key = ( 1 === (int) $num ) ? 'day_before' : 'hour_before';
			wi_mail_wave_begin_live( (int) $ID, $wi_wave_key, (int) $num );
		}

		$wi_live_num3_abort_utc = 0;
		if ( 3 === (int) $num && apply_filters( 'wi_live_abort_num3_after_webinar_end', true, $webinar_data, (int) $ID ) ) {
			$wi_live_num3_abort_utc = (int) wi_live_webinar_end_unix_for_notification_abort( $webinar_data );
		}
		$wi_live_num3_abort_logged = false;

		$wi_notif_fp = function_exists( 'wi_mail_live_notif_fingerprint' ) ? wi_mail_live_notif_fingerprint( $webinar_data, (int) $num ) : '';

		try {

	foreach ( $list as $lead ) {
		if ( function_exists( 'wi_mail_should_send_to_lead' ) && ! wi_mail_should_send_to_lead( $lead ) ) {
			$wi_skipped_on_purpose++;
			continue;
		}
		// #A1041 Draft mail pause: skip non-allowlisted recipients before claim/tally/wp_mail (not terminal).
		if ( function_exists( 'wi_campaign_mail_is_paused_for_recipient' ) && wi_campaign_mail_is_paused_for_recipient( $webinar_data, isset( $lead->email ) ? $lead->email : '' ) ) {
			$wi_skipped_on_purpose++;
			continue;
		}
		if ( '' !== $wi_notif_fp && function_exists( 'wi_mail_lead_live_was_sent' ) && wi_mail_lead_live_was_sent( (int) $ID, (int) $lead->ID, 'notif_' . (int) $num, $wi_notif_fp ) ) {
			if ( class_exists( 'WebinarIgnition_Logs' ) ) {
				WebinarIgnition_Logs::add( 'Skipped live notification — already sent for schedule.', $ID, WebinarIgnition_Logs::LIVE_EMAIL );
			}
			continue;
		}
		if ( $wi_live_num3_abort_utc > 0 && time() >= $wi_live_num3_abort_utc ) {
			if ( ! $wi_live_num3_abort_logged && class_exists( 'WebinarIgnition_Logs' ) ) {
				WebinarIgnition_Logs::add(
					__( 'Live notification #3 stopped: the webinar has ended. The remaining recipients get no mail. A live mail after the event would send them into a closed room.', 'webinar-ignition' ),
					$ID,
					WebinarIgnition_Logs::LIVE_EMAIL
				);
				$wi_live_num3_abort_logged = true;
			}
			// #A1463: this stop is the protection working, not a delivery failure. Remember it so
			// the admin line can name the reason instead of reporting missing recipients.
			$wi_stopped_at_live = true;
			break;
		}
		$is_unsubscribed_to_all = get_option( 'lead_data_restricted_mails'.$lead->email, false );
		$webinar_restricted_emails = get_option( 'webinar_data_restricted_mails'.$ID, array() );
		

		if($is_unsubscribed_to_all || in_array($lead->email, $webinar_restricted_emails)){
			$wi_skipped_on_purpose++;
			continue;
		}
		$bdy = $body;
		$bdy = str_replace( '{FIRSTNAME}', $lead->name, $bdy );
		$additional_params = ( isset( $webinar_data->paid_status ) && 'paid' === $webinar_data->paid_status && ! empty( $webinar_data->paid_code ) ) ? md5( (string) $webinar_data->paid_code ) : '';
		$unsubscribe_text = '<p style="text-align: center; font-size: 12px; color: #666; margin-top: 5px;">
								<a href="{SUBLINK}&unsubnextwebinar=true" style="color: #666; text-decoration: underline;">' . _x( 'Unsubscribe next webinar', 'user_journey', 'webinar-ignition' ) . '</a> | 
								<a href="{SUBLINK}&unsuballwebinar=true" style="color: #666; text-decoration: underline;">' . _x( 'Unsubscribe all these webinars', 'user_journey', 'webinar-ignition' ) . '</a>
							</p>';
		
		$webinarignition_unsubscribe_links					= absint( get_option( 'webinarignition_unsubscribe_links', 1 ) );

		// Check if the setting value is 1
		if (1 === absint($webinarignition_unsubscribe_links)) {
			$bdy .= $unsubscribe_text;
		}
		$is_lead_protected          = wi_is_lead_id_protected();

		if ( $is_lead_protected ) {
			$ics_lid = $lead->hash_ID;
		} else {
			$ics_lid = $lead->ID;
		}
		$wi_calendar_base_url = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' );
		$googleCalendarURL = add_query_arg(
					array(
						'googlecalendar' => '1', // This line ensures '=' is included
						'lid'             => $ics_lid,
					),
					$wi_calendar_base_url
				);

				ob_start();
				?>
				<a style="color: rgba(102, 102, 102, 1); text-decoration: underline" href="<?php echo esc_url_raw( $googleCalendarURL ); ?>" class="small button wiButton wiButton-info wiButton-block" target="_blank">
					<i class="icon-google-plus"></i>
					<?php
					webinarignition_display(
						$webinar_data->ty_calendar_google,
						_x( 'Add to Google Calendar', 'user_journey', 'webinar-ignition' )
					);
					?>
				</a>
				<?php
				$wi_calendar_url = ob_get_clean();
		$bdy = WebinarignitionManager::webinarignition_replace_email_body_placeholders( $webinar_data, $lead->ID, $bdy, $additional_params, array( 'slot_num' => (int) $num ) );
		
		// Add Unsubscribe Text
		
		$mesg = "Added {$lead->name} ({$lead->email}) to email recipient list\n";

		WebinarIgnition_Logs::add( $mesg, $ID, WebinarIgnition_Logs::LIVE_EMAIL );		
		$event_data = [
			'id'		  	=> $ics_lid,
			'webdata'       => $webinar_data,
			'leadinfo'      => [
				'lead_timezone' => $lead->lead_timezone ?? '',
			],
		];
		$ics_file = generate_ics_file($event_data);
	


		$unsubscribe_next_header_url = '{SUBLINK}&unsubnextwebinar=true';
		$unsubscribe_all_header_url = '{SUBLINK}&unsuballwebinar=true';
		$unsubscribe_next_header_url = WebinarignitionManager::webinarignition_replace_email_body_placeholders( $webinar_data, $lead->ID, $unsubscribe_next_header_url );
		$unsubscribe_all_header_url = WebinarignitionManager::webinarignition_replace_email_body_placeholders( $webinar_data, $lead->ID, $unsubscribe_all_header_url );
	
		$headers = wi_mail_default_headers(
			array(
				'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
				'List-Unsubscribe'      => '<' . $unsubscribe_next_header_url . '>, <' . $unsubscribe_all_header_url . '>',
			)
		);
		$webinar_duration = function_exists( 'wi_participant_campaign_duration_minutes' ) ? wi_participant_campaign_duration_minutes( $webinar_data ) : ( isset( $webinar_data->webinar_start_duration ) ? max( 1, (int) $webinar_data->webinar_start_duration ) : 60 );
		$duration_txt     = esc_html( function_exists( 'wi_mail_duration_display' ) ? wi_mail_duration_display( $webinar_duration ) : webinarignition_format_participant_duration_display( $webinar_duration ) );

		// Additive datetime tags (2026-09-15): same event, same pieces as {DATE}, lead TZ.
		$wi_live_dt_parts = class_exists( 'WiEventSchedule' )
			? WiEventSchedule::participant_event_context( $webinar_data, $lead, $date_format, $time_format )
			: array();
		$wi_live_ctx      = array(
			'date'     => isset( $wi_live_dt_parts['date'] ) ? (string) $wi_live_dt_parts['date'] : ( isset( $translated_date ) ? (string) $translated_date : '' ),
			'time'     => isset( $wi_live_dt_parts['time'] ) ? (string) $wi_live_dt_parts['time'] : '',
			'tz'       => function_exists( 'wi_mail_datetime_tz_label' ) ? wi_mail_datetime_tz_label( $webinar_data, $lead ) : '',
			'calendar' => $wi_calendar_url,
		);

		$attachments = [$ics_file];
		if($num == 2 || $num == 1){
			// A046: Use kernel to format date+time in lead's TZ — eliminates strtotime("H:i") drift.
			$webinar_email_timezone = WiCalendarExport::resolve_lead_tz( $lead ) ?: WiEventSchedule::normalize_tz( $webinar_data->webinar_timezone );
			$wi_email_datetime = class_exists( 'WiEventSchedule' )
				? WiEventSchedule::format_for_lead_tz( $webinar_data, $webinar_email_timezone )
				: ( $translated_date . ' ' . $webinar_data->webinar_start_time );
			$wi_date_duration_tz = function_exists( 'wi_mail_date_duration_tz_block' ) ? wi_mail_date_duration_tz_block( $lead, $webinar_data, $duration_txt ) : ( ' · ' . $duration_txt );
			$bdy = str_replace( '{DATE}', wi_mail_date_calendar_html_block( $wi_email_datetime . $wi_date_duration_tz, $wi_calendar_url ), $bdy );
			// Additive datetime tags (2026-09-15) in the live notif body; {DATE} stays byte-identical.
			$bdy = wi_mail_apply_datetime_tags( $bdy, $wi_live_ctx );
			$wi_subject_date = trim( wp_strip_all_tags( $wi_email_datetime . wp_strip_all_tags( $wi_date_duration_tz ) ) );
			$lead_subject = WebinarignitionManager::webinarignition_replace_email_field_placeholders( $webinar_data, $lead->ID, $Subject, array( 'date_plain' => $wi_subject_date, 'datetime_ctx' => $wi_live_ctx ) );
			$wi_stagger_before_send();
			try {
				if ( ! wi_mail_wp_send_tracked( (int) $lead->ID, 'live', 'notif_' . (int) $num, $lead->email, $lead_subject, $bdy, $headers, $attachments, $lead ) ) {
					if ( function_exists( 'wi_mail_wave_live_fail' ) ) {
						wi_mail_wave_live_fail();
					}
					$wi_note_send_attempt();
					if ( function_exists( 'wi_mail_notif_tally_add' ) ) {
						wi_mail_notif_tally_add( (int) $ID, (int) $num, false, 'wp_mail returned false' );
					}
					$wi_on_send_fail();
					WebinarIgnition_Logs::add( "ERROR:: Email could not be sent to {$lead->email}.", $ID, WebinarIgnition_Logs::LIVE_EMAIL );
				} else {
					if ( function_exists( 'wi_mail_wave_live_ok' ) ) {
						wi_mail_wave_live_ok();
					}
					$wi_note_send_attempt();
					if ( function_exists( 'wi_mail_notif_tally_add' ) ) {
						wi_mail_notif_tally_add( (int) $ID, (int) $num, true );
					}
					if ( function_exists( 'wi_mail_lead_live_mark_sent' ) && '' !== $wi_notif_fp ) {
					wi_mail_lead_live_mark_sent( (int) $ID, (int) $lead->ID, 'notif_' . (int) $num, $wi_notif_fp );
				}
				WebinarIgnition_Logs::add( __( 'Mail Sent.', 'webinar-ignition' ), $ID, WebinarIgnition_Logs::LIVE_EMAIL );
				}
			} catch ( Exception $e ) {
				if ( function_exists( 'wi_mail_wave_live_fail' ) ) {
					wi_mail_wave_live_fail();
				}
				$wi_note_send_attempt();
					if ( function_exists( 'wi_mail_notif_tally_add' ) ) {
						wi_mail_notif_tally_add( (int) $ID, (int) $num, false, 'wp_mail returned false' );
					}
				$wi_on_send_fail();
				WebinarIgnition_Logs::add( __( 'ERROR:: Email could not be sent to', 'webinar-ignition' ) . " {$lead->email}.", $ID, WebinarIgnition_Logs::LIVE_EMAIL );
			}
		}else{
			// A046: Use kernel to format date+time in lead's TZ.
			$webinar_email_timezone = WiCalendarExport::resolve_lead_tz( $lead ) ?: WiEventSchedule::normalize_tz( $webinar_data->webinar_timezone );
			$wi_email_datetime = class_exists( 'WiEventSchedule' )
				? WiEventSchedule::format_for_lead_tz( $webinar_data, $webinar_email_timezone )
				: ( $translated_date . ' ' . $webinar_data->webinar_start_time );
			if($num == 5 || $num == 4){
				$bdy = str_replace( 'Date: Join us live on {DATE}', '', $bdy );
			}else{
				$bdy = str_replace( '{DATE}', $wi_email_datetime, $bdy );
			}
			// Additive datetime tags (2026-09-15) in the live notif body; {DATE} stays byte-identical.
			$bdy = wi_mail_apply_datetime_tags( $bdy, $wi_live_ctx );
			$wi_subject_date = trim( wp_strip_all_tags( $wi_email_datetime ) );
			$lead_subject = WebinarignitionManager::webinarignition_replace_email_field_placeholders( $webinar_data, $lead->ID, $Subject, array( 'date_plain' => $wi_subject_date, 'datetime_ctx' => $wi_live_ctx ) );
			$wi_stagger_before_send();
			try {
				if ( ! wi_mail_wp_send_tracked( (int) $lead->ID, 'live', 'notif_' . (int) $num, $lead->email, $lead_subject, $bdy, $headers, array(), $lead ) ) {
					if ( function_exists( 'wi_mail_wave_live_fail' ) ) {
						wi_mail_wave_live_fail();
					}
					$wi_note_send_attempt();
					if ( function_exists( 'wi_mail_notif_tally_add' ) ) {
						wi_mail_notif_tally_add( (int) $ID, (int) $num, false, 'wp_mail returned false' );
					}
					$wi_on_send_fail();
					WebinarIgnition_Logs::add( "ERROR:: Email could not be sent to {$lead->email}.", $ID, WebinarIgnition_Logs::LIVE_EMAIL );
				} else {
					if ( function_exists( 'wi_mail_wave_live_ok' ) ) {
						wi_mail_wave_live_ok();
					}
					$wi_note_send_attempt();
					if ( function_exists( 'wi_mail_notif_tally_add' ) ) {
						wi_mail_notif_tally_add( (int) $ID, (int) $num, true );
					}
					if ( function_exists( 'wi_mail_lead_live_mark_sent' ) && '' !== $wi_notif_fp ) {
					wi_mail_lead_live_mark_sent( (int) $ID, (int) $lead->ID, 'notif_' . (int) $num, $wi_notif_fp );
				}
				WebinarIgnition_Logs::add( __( 'Mail Sent.', 'webinar-ignition' ), $ID, WebinarIgnition_Logs::LIVE_EMAIL );
				}
			} catch ( Exception $e ) {
				if ( function_exists( 'wi_mail_wave_live_fail' ) ) {
					wi_mail_wave_live_fail();
				}
				$wi_note_send_attempt();
					if ( function_exists( 'wi_mail_notif_tally_add' ) ) {
						wi_mail_notif_tally_add( (int) $ID, (int) $num, false, 'wp_mail returned false' );
					}
				$wi_on_send_fail();
				WebinarIgnition_Logs::add( __( 'ERROR:: Email could not be sent to', 'webinar-ignition' ) . " {$lead->email}.", $ID, WebinarIgnition_Logs::LIVE_EMAIL );
			}
		}
		
	}//end foreach

		} finally {
			// #A1463: hand the pass result to the wave tally. One option write per pass, never per
			// lead, and it survives into the batch run that finalises the slot in a later request.
			// Written even when nothing was skipped: the mark says "this wave was counted", which is
			// what lets the guard tell a clean wave from one it never watched. Single-recipient
			// sends ($wi_only_lead_id) walk a different road and are deliberately left unmarked.
			if ( $wi_only_lead_id < 1 && function_exists( 'wi_mail_notif_tally_note_pass' ) ) {
				wi_mail_notif_tally_note_pass( (int) $ID, (int) $num, $wi_skipped_on_purpose, $wi_stopped_at_live );
			}
			if ( ! $wi_batch_mode && ! empty( $wi_track_live_wave ) && function_exists( 'wi_mail_wave_end_live' ) ) {
				wi_mail_wave_end_live();
			}
			if ( $wi_send_claimed && ! $wi_batch_mode && function_exists( 'wi_mail_release_live_notif_claim' ) ) {
				wi_mail_release_live_notif_claim( (int) $ID, (int) $num );
			}
		}

		if ( ! $wi_batch_mode && function_exists( 'wi_mail_finalize_notification_slot' ) ) {
			wi_mail_finalize_notification_slot( (int) $ID, (int) $num, $webinar_data );
		}

		if ( $wi_batch_mode ) {
			if ( empty( $list ) ) {
				return 0;
			}
			$wi_last_lead = end( $list );
			$wi_last_id   = ( is_object( $wi_last_lead ) && ! empty( $wi_last_lead->ID ) ) ? (int) $wi_last_lead->ID : 0;
			if ( is_array( $list ) && count( $list ) >= ( function_exists( 'wi_mail_batch_size' ) ? wi_mail_batch_size() : 200 ) ) {
				return $wi_last_id;
			}
			return 0;
		}

		return true;
}
// --------------------------------------------------------------------------------------




// ####################################
//
// Send TXT Notification
//
// ####################################
function webinarignition_send_txt( $results ) {
	// LOOP THROUGH EMAILS HERE ::
	global $wpdb;
	$table_db_name = $wpdb->prefix . 'webinarignition_leads';
	$app_id = intval($results->id);

	// Prepare and execute the query with error handling
	$leads = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT * FROM $table_db_name WHERE app_id = %d", 
			$app_id
		),
		OBJECT
	);
	// Loop Through Each Lead & Send ::
	// Send TXT Messages
	$AccountSid = $results->twilio_id;
	$AuthToken  = $results->twilio_token;

	$client = new Client( $AccountSid, $AuthToken );

	$MSG = $results->twilio_msg;
	// Shortcode {LINK}
	$txt_sent = false;

	foreach ( $leads as $lead ) {
		if ( $lead->phone == 'undefined' || $lead->phone == '' ) {

		} else {
			$txt_sent = true;
			try {
				$additional_params = ( isset( $results->paid_status ) && 'paid' === $results->paid_status && ! empty( $results->paid_code ) ) ? md5( (string) $results->paid_code ) : '';
				// Additive datetime tags (2026-09-15) for SMS: same event as {DATE}; calendar as plain URL.
				$wi_sms_parts = class_exists( 'WiEventSchedule' ) ? WiEventSchedule::participant_event_context( $results, $lead ) : array();
				$wi_sms_lid   = function_exists( 'wi_is_lead_id_protected' ) && wi_is_lead_id_protected() ? $lead->hash_ID : $lead->ID;
				$wi_sms_cal_base = method_exists( 'WebinarignitionManager', 'webinarignition_get_permalink' ) ? WebinarignitionManager::webinarignition_get_permalink( $results, 'webinar' ) : '';
				$wi_sms_calendar = ( '' !== (string) $wi_sms_cal_base ) ? add_query_arg( array( 'googlecalendar' => '1', 'lid' => (string) $wi_sms_lid ), $wi_sms_cal_base ) : '';
				$wi_sms_ctx   = array(
					'date'     => isset( $wi_sms_parts['date'] ) ? (string) $wi_sms_parts['date'] : '',
					'time'     => isset( $wi_sms_parts['time'] ) ? (string) $wi_sms_parts['time'] : '',
					'tz'       => function_exists( 'wi_mail_datetime_tz_label' ) ? wi_mail_datetime_tz_label( $results, $lead ) : '',
					'calendar' => $wi_sms_calendar,
				);
				$MSG = WebinarignitionManager::webinarignition_replace_email_body_placeholders( $results, $lead->ID, $MSG, $additional_params, array( 'is_sms' => true, 'datetime_ctx' => $wi_sms_ctx ) );

				$client->messages->create(
					sanitize_text_field( trim( $lead->phone ) ),
					array(
						'from' => $results->twilio_number,
						'body' => $MSG,
					)
				);

				WebinarIgnition_Logs::add( "TXT Sent to {$lead->name} ({$lead->phone})", $results->id, WebinarIgnition_Logs::LIVE_SMS );
				// echo 'TXT Sent :: ' . $leads->phone;
				// echo "<br>";
			} catch ( Exception $e ) {
				// Error On Phone Number - Do Nothing
				// echo 'Error: ' . $e->getMessage();
				WebinarIgnition_Logs::add( __( 'Error sending TXT to', 'webinar-ignition' ) . " {$lead->name} ({$lead->phone}): " . $e->getMessage(), $results->id, WebinarIgnition_Logs::LIVE_SMS );
			}//end try
		}//end if
	}//end foreach
	if ( ! $txt_sent ) {
		WebinarIgnition_Logs::add( __( 'No leads to send TXT to.', 'webinar-ignition' ), $results->id, WebinarIgnition_Logs::LIVE_SMS );
	}
}
// --------------------------------------------------------------------------------------




// AUTO
// --------------------------------------------------------------------------------------
// Send Out AUTO Emails
function webinarignition_cron_email( $ID, $LEADID, $num, $NAME, $EMAIL, $DATE, $TIMEZONE ) {
	// Setup Info
	$webinar_data   = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
	// #A1041 Draft mail pause: before claim/tally (defense-in-depth; not terminal).
	if ( function_exists( 'wi_campaign_mail_is_paused_for_recipient' ) && wi_campaign_mail_is_paused_for_recipient( $webinar_data, $EMAIL ) ) {
		return;
	}
	$is_unsubscribed_to_all = get_option( 'lead_data_restricted_mails'.$EMAIL, false );
	$webinar_restricted_emails = get_option( 'webinar_data_restricted_mails'.$ID, array() );
	if($is_unsubscribed_to_all || in_array($EMAIL, $webinar_restricted_emails)){
		return;
	}
	$is_instant_lead = false;
	$is_watched_lead = false;
	if ( ! empty( $LEADID ) ) {
		$lead = webinarignition_get_lead_info( $LEADID, $webinar_data, false );
		if ( ! empty( $lead ) ) {
			if ( isset( $lead->trk8 ) && 'yes' === $lead->trk8 ) {
				$is_instant_lead = true;
			}

			if ( isset( $lead->lead_status ) && 'watched' === $lead->lead_status ) {
				$is_watched_lead = true;
			}
		}
	}

	if ( $is_instant_lead && ! in_array( (int) $num, array( 3, 4, 5 ), true ) ) {
		return;
	}
	if ( $is_watched_lead && ! in_array( (int) $num, array( 4, 5 ), true ) ) {
		return;
	}
	// #M3 (2026-09-08): instant-access leads start right now. Their live slot mail
	// (#3) is the immediate welcome mail and must not carry a date/time line.
	$wi_eg_omit_live_date = $is_instant_lead && 3 === (int) $num;

	if ( ! empty( $webinar_data->time_format ) && ( '12hour' === $webinar_data->time_format || $webinar_data->time_format == '24hour' ) ) { // old formats
		$webinar_data->time_format = get_option( 'time_format', 'H:i' );
	}
	$time_format    = $webinar_data->time_format;
	$date_format    = ! empty( $webinar_data->date_format ) ? $webinar_data->date_format : get_option( 'date_format' );

	// check if notification is disabled, and halt sending it
	if ( $webinar_data->{'email_notiff_' . $num} == 'off' ) {
		WebinarIgnition_Logs::add( webinarignition_prettifyNotificationTitle( $num ) . ' disabled - aborting!', $ID, WebinarIgnition_Logs::AUTO_EMAIL );
		// return true so that it can be marked as sent (else the logs table ends up with millions of useless entries)
		return true;
	}
	if ( function_exists( 'wi_mail_notif_room_link_without_replay' ) && wi_mail_notif_room_link_without_replay( $webinar_data, $num ) ) {
		WebinarIgnition_Logs::add( __( 'Replay mail skipped: no replay video source set for this campaign.', 'webinar-ignition' ), $ID, WebinarIgnition_Logs::AUTO_EMAIL );
		// return true so it is treated as handled (same as the disabled path) — no retry loop.
		return true;
	}
	$wi_eg_send_claimed = false;
	if ( function_exists( 'wi_mail_try_claim_evergreen_notif' ) ) {
		if ( ! wi_mail_try_claim_evergreen_notif( (int) $ID, (int) $LEADID, (int) $num ) ) {
			if ( function_exists( 'wi_mail_log_send_claim_skip' ) ) {
				wi_mail_log_send_claim_skip( (int) $ID, 'eg', (int) $num, (int) $LEADID, WebinarIgnition_Logs::AUTO_EMAIL );
			}
			return false;
		}
		$wi_eg_send_claimed = true;
	}
	try {
	// Preprocess Email w/ Shortcodes
	$getBody = 'email_notiff_body_' . $num;

	if ( ! empty( $webinar_data->templates_version ) || ( ! empty( $webinar_data->use_new_email_signup_template ) && ( $webinar_data->use_new_email_signup_template == 'yes' ) ) ) {

			// use new templates
			$webinar_data->emailheading     = isset( $webinar_data->{'email_notiff_' . $num . '_heading'} ) ? $webinar_data->{'email_notiff_' . $num . '_heading'} : '';
			$webinar_data->emailpreview     = isset( $webinar_data->{'email_notiff_' . $num . '_preview'} ) ? $webinar_data->{'email_notiff_' . $num . '_preview'} : '';
			$webinar_data->bodyContent      = isset( $webinar_data->{'email_notiff_body_' . $num} ) ? $webinar_data->{'email_notiff_body_' . $num} : '';
			$webinar_data->footerContent    = ( property_exists( $webinar_data, 'show_or_hide_local_notiff_' . $num . '_footer' ) && $webinar_data->{'show_or_hide_local_notiff_' . $num . '_footer'} == 'show' ) ? $webinar_data->{'local_notiff_' . $num . '_footer'} : '';

			$email                      = new WI_Emails();
			$getBodyEmail               = $email->webinarignition_build_email( $webinar_data );

	} else {

			$emailHead          = WebinarignitionEmailManager::webinarignition_get_email_head();
			$getBodyEmail       = $emailHead;
			$getBodyEmail       .= $webinar_data->$getBody;
			$getBodyEmail       .= '</html>';

	}
	$is_lead_protected = wi_is_lead_id_protected();

	if ( $is_lead_protected ) {
		$ics_lid = $lead->hash_ID;
	} else {
		$ics_lid = $LEADID;
	}
	$autoDate_info      = explode( ' ', $DATE ?? '' );
	$translated_date    = webinarignition_get_translated_date( $autoDate_info[0], 'Y-m-d', $date_format );

	// Replace
	$timeonly = true;
	$wi_calendar_base_url = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' );
	$googleCalendarURL = add_query_arg(
				array(
					'googlecalendarA' => '1', // This line ensures '=' is included
					'lid'             => $ics_lid,
				),
			$wi_calendar_base_url
			);

	ob_start();
	?>
	<a style="color: rgba(102, 102, 102, 1); text-decoration: underline" href="<?php echo esc_url_raw( $googleCalendarURL ); ?>" class="small button wiButton wiButton-info wiButton-block" target="_blank">
		<i class="icon-google-plus"></i>
		<?php
		webinarignition_display(
			$webinar_data->ty_calendar_google,
			_x( 'Add to Google Calendar', 'user_journey', 'webinar-ignition' )
		);
		?>
	</a>
	<?php
	$wi_calendar_url = ob_get_clean();
	// Additive datetime tags (2026-09-15): same pieces as {DATE}, lead $TIMEZONE; instant omits date/time.
	$wi_eg_notif_time   = webinarignition_get_time_tz( isset($autoDate_info[1]) ? $autoDate_info[1] : '', $time_format, $TIMEZONE, false, $timeonly );
	$wi_eg_notif_ctx    = array(
		'date'     => $wi_eg_omit_live_date ? '' : $translated_date,
		'time'     => $wi_eg_omit_live_date ? '' : $wi_eg_notif_time,
		'tz'       => function_exists( 'wi_mail_datetime_tz_label' ) ? wi_mail_datetime_tz_label( $webinar_data, (object) array( 'lead_timezone' => $TIMEZONE ) ) : (string) $TIMEZONE,
		'calendar' => $wi_calendar_url,
	);
	if ( $wi_eg_omit_live_date ) {
		// Instant access: no upcoming date to announce — drop the date line/token entirely.
		if ( function_exists( 'wi_mail_eg_instant_dateless' ) ) {
			$getBodyEmail = wi_mail_eg_instant_dateless( $getBodyEmail );
		} else {
			$getBodyEmail = str_replace( '{DATE}', '', $getBodyEmail );
		}
	} elseif ( $num == 2 || $num == 1 ) {
		$getBodyEmail = str_replace( '{DATE}', wi_mail_date_calendar_html_block( $translated_date . ' ' . webinarignition_get_time_tz( isset($autoDate_info[1]) ? $autoDate_info[1] : '', $time_format, $TIMEZONE, false, $timeonly ), $wi_calendar_url ), $getBodyEmail );
	} else {
		$getBodyEmail = str_replace( '{DATE}', $translated_date . ' ' . webinarignition_get_time_tz( isset($autoDate_info[1]) ? $autoDate_info[1] : '', $time_format, $TIMEZONE, false, $timeonly ), $getBodyEmail );
	}
	if ( ! $wi_eg_omit_live_date ) {
		$getBodyEmail = str_replace( '{DATE}', $translated_date . ' ' . webinarignition_get_time_tz( isset($autoDate_info[1]) ? $autoDate_info[1] : '', $time_format, $TIMEZONE, false, $timeonly ), $getBodyEmail );
	}
	// Additive datetime tags (2026-09-15) in the evergreen notif body; {DATE} stays byte-identical.
	$getBodyEmail = wi_mail_apply_datetime_tags( $getBodyEmail, $wi_eg_notif_ctx );
	$getBodyEmail = str_replace( '{FIRSTNAME}', $NAME, $getBodyEmail );

	$getSBJ   = 'email_notiff_sbj_' . $num;
	$Subject  = $webinar_data->$getSBJ;
	if ( $wi_eg_omit_live_date && function_exists( 'wi_mail_eg_instant_dateless' ) ) {
		$Subject = wi_mail_eg_instant_dateless( $Subject );
	}
	$wi_eg_notif_date_plain = $wi_eg_omit_live_date
		? ''
		: trim( wp_strip_all_tags( $translated_date . ' ' . webinarignition_get_time_tz( isset($autoDate_info[1]) ? $autoDate_info[1] : '', $time_format, $TIMEZONE, false, $timeonly ) ) );
	$unsubscribe_next_header_url = '{SUBLINK}&unsubnextwebinar=true';
	$unsubscribe_all_header_url = '{SUBLINK}&unsuballwebinar=true';
	$unsubscribe_next_header_url = WebinarignitionManager::webinarignition_replace_email_body_placeholders( $webinar_data, $LEADID, $unsubscribe_next_header_url );
	$unsubscribe_all_header_url = WebinarignitionManager::webinarignition_replace_email_body_placeholders( $webinar_data, $LEADID, $unsubscribe_all_header_url );

		$headers = wi_mail_default_headers(
			array(
				'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
				'List-Unsubscribe'      => '<' . $unsubscribe_next_header_url . '>, <' . $unsubscribe_all_header_url . '>',
			)
		);
	// One link for every mail (Tobias 2026-09-12): the room decides its own state —
	// before live it shows live/countdown, after live replay when a recording exists,
	// otherwise the closed/end page. No per-slot state override.
	$watch_type = 'live';
	$additional_params = array(
		'event'    => 'OI3shBXlqsw',
		'wi_state' => $watch_type,
	);
	if ( ! empty( $webinar_data->id ) ) {
		$additional_params['wi_id'] = absint( $webinar_data->id );
	}
	if ( isset( $webinar_data->paid_status ) && 'paid' === $webinar_data->paid_status && ! empty( $webinar_data->paid_code ) ) {
		$additional_params[ md5( $webinar_data->paid_code ) ] = '';
	}

	$Subject = WebinarignitionManager::webinarignition_replace_email_field_placeholders( $webinar_data, $LEADID, $Subject, array( 'date_plain' => $wi_eg_notif_date_plain, 'datetime_ctx' => $wi_eg_notif_ctx, 'additional_params' => $additional_params ) );

	
	$event_data = [
		'id'		  	=> $ics_lid,
		'webdata'       => $webinar_data,
		'leadinfo'		=> array(
			'lead_timezone' 		=>$lead->lead_timezone,
			'date_picked_and_live' 	=> $lead->date_picked_and_live

		)
	];
	$ics_file = generate_icsA_file($event_data);
	if(!$ics_file){
		$ics_file = '';
	}
	// Add Unsubscribe Text
	$unsubscribe_text = '<p style="text-align: center; font-size: 12px; color: #666; margin-top: 5px;">
	<a href="{SUBLINK}&unsubnextwebinar=true" style="color: #666; text-decoration: underline;">' . _x( 'Unsubscribe next webinar', 'user_journey', 'webinar-ignition' ) . '</a> | 
	<a href="{SUBLINK}&unsuballwebinar=true" style="color: #666; text-decoration: underline;">' . _x( 'Unsubscribe all these webinars', 'user_journey', 'webinar-ignition' ) . '</a>
	</p>';

	$webinarignition_unsubscribe_links					= absint( get_option( 'webinarignition_unsubscribe_links', 1 ) );

	// Check if the setting value is 1
	if (1 === absint($webinarignition_unsubscribe_links)) {
		$getBodyEmail .= $unsubscribe_text;
	}
	
	$getBodyEmail = WebinarignitionManager::webinarignition_replace_email_body_placeholders( $webinar_data, $LEADID, $getBodyEmail, $additional_params, array( 'slot_num' => (int) $num ) );
	
	$attachments = [$ics_file];
	if($num == 2 || $num == 1){
		if($getBodyEmail === 'send_mail_wp'){
			$email_sent = wp_mail( $EMAIL, $Subject, $getBodyEmail, $headers, $attachments);
			WebinarIgnition_Logs::add( __( 'Email sent to', 'webinar-ignition' ) . " {$EMAIL}", $ID, WebinarIgnition_Logs::AUTO_EMAIL );
		}
		try {
			if ( ! wi_mail_send_keep_native_emoji( $EMAIL, $Subject, $getBodyEmail, $headers, $attachments ) ) {
				// echo 'Mailer Error: ' . $mail->ErrorInfo;
				WebinarIgnition_Logs::add( __( 'ERROR:: Email could not be sent to', 'webinar-ignition' ) . " {$EMAIL}", $ID, WebinarIgnition_Logs::AUTO_EMAIL );
				if ( function_exists( 'wi_mail_wave_record_evergreen_attempt' ) && ( 1 === (int) $num || 2 === (int) $num ) ) {
					wi_mail_wave_record_evergreen_attempt( (int) $ID, (int) $num, false, '' );
				}
				return false;

			} else {
				// echo 'Email Sent :: ' . $EMAIL;
				// echo "<br>";
				WebinarIgnition_Logs::add( __( 'Mail Sent.', 'webinar-ignition' ), $ID, WebinarIgnition_Logs::AUTO_EMAIL );
				if ( function_exists( 'wi_mail_wave_record_evergreen_attempt' ) && ( 1 === (int) $num || 2 === (int) $num ) ) {
					wi_mail_wave_record_evergreen_attempt( (int) $ID, (int) $num, true, '' );
				}
				return true;
			}
		} catch ( Exception $e ) {
			WebinarIgnition_Logs::add( __( 'ERROR:: Email could not be sent to', 'webinar-ignition' ) . " {$EMAIL}", $ID, WebinarIgnition_Logs::AUTO_EMAIL );
			if ( function_exists( 'wi_mail_wave_record_evergreen_attempt' ) && ( 1 === (int) $num || 2 === (int) $num ) ) {
				wi_mail_wave_record_evergreen_attempt( (int) $ID, (int) $num, false, $e->getMessage() );
			}
			return false;
		}
	}else{
		if($getBodyEmail === 'send_mail_wp'){
			$email_sent = wp_mail( $EMAIL, $Subject, $getBodyEmail, $headers);
			WebinarIgnition_Logs::add( __( 'Email sent to', 'webinar-ignition' ) . " {$EMAIL}", $ID, WebinarIgnition_Logs::AUTO_EMAIL );
		}
		try {
			if ( ! wi_mail_send_keep_native_emoji( $EMAIL, $Subject, $getBodyEmail, $headers ) ) {
				// echo 'Mailer Error: ' . $mail->ErrorInfo;
				WebinarIgnition_Logs::add( __( 'ERROR:: Email could not be sent to', 'webinar-ignition' ) . " {$EMAIL}", $ID, WebinarIgnition_Logs::AUTO_EMAIL );
				if ( function_exists( 'wi_mail_wave_record_evergreen_attempt' ) && ( 1 === (int) $num || 2 === (int) $num ) ) {
					wi_mail_wave_record_evergreen_attempt( (int) $ID, (int) $num, false, '' );
				}
				return false;

			} else {
				// echo 'Email Sent :: ' . $EMAIL;
				// echo "<br>";
				WebinarIgnition_Logs::add( __( 'Mail Sent.', 'webinar-ignition' ), $ID, WebinarIgnition_Logs::AUTO_EMAIL );
				if ( function_exists( 'wi_mail_wave_record_evergreen_attempt' ) && ( 1 === (int) $num || 2 === (int) $num ) ) {
					wi_mail_wave_record_evergreen_attempt( (int) $ID, (int) $num, true, '' );
				}
				return true;
			}
		} catch ( Exception $e ) {
			WebinarIgnition_Logs::add( __( 'ERROR:: Email could not be sent to', 'webinar-ignition' ) . " {$EMAIL}", $ID, WebinarIgnition_Logs::AUTO_EMAIL );
			if ( function_exists( 'wi_mail_wave_record_evergreen_attempt' ) && ( 1 === (int) $num || 2 === (int) $num ) ) {
				wi_mail_wave_record_evergreen_attempt( (int) $ID, (int) $num, false, $e->getMessage() );
			}
			return false;
		}
	}
	} finally {
		if ( ! empty( $wi_eg_send_claimed ) && function_exists( 'wi_mail_release_evergreen_notif_claim' ) ) {
			wi_mail_release_evergreen_notif_claim( (int) $ID, (int) $LEADID, (int) $num );
		}
	}
}

// ####################################
//
// Send TXT Notification
//
// ####################################
function webinarignition_send_txt_auto( $ID, $PHONE, $LEADID ) {

	// Get Results
	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $ID );

	$is_instant_lead = false;
	if ( ! empty( $LEADID ) ) {
		$lead = webinarignition_get_lead_info( $LEADID, $webinar_data, false );
		if ( ! empty( $lead ) && isset( $lead->trk8 ) && $lead->trk8 === 'yes' ) {
			$is_instant_lead = true;
		}
	}

	if ( $is_instant_lead ) {
		return; // Disable SMS notification for instant leads
	}

	if ( ! empty( $webinar_data->twilio_id ) && ! empty( $webinar_data->twilio_token ) ) {

		$AccountSid = $webinar_data->twilio_id;
		$AuthToken  = $webinar_data->twilio_token;
		$client     = new Client( $AccountSid, $AuthToken );

		$MSG = $webinar_data->twilio_msg;

		$additional_params = array( 'event' => 'OI3shBXlqsw' );
		if ( isset( $webinar_data->paid_status ) && 'paid' === $webinar_data->paid_status && ! empty( $webinar_data->paid_code ) ) {
			$additional_params[ md5( $webinar_data->paid_code ) ] = '';
		}

		// Additive datetime tags (2026-09-15) for SMS: same event as {DATE}; calendar as plain URL.
		$wi_smsa_parts = class_exists( 'WiEventSchedule' ) && ! empty( $lead ) ? WiEventSchedule::participant_event_context( $webinar_data, $lead ) : array();
		$wi_smsa_lid   = ( ! empty( $lead ) && function_exists( 'wi_is_lead_id_protected' ) && wi_is_lead_id_protected() ) ? $lead->hash_ID : ( ( ! empty( $lead ) && isset( $lead->ID ) ) ? $lead->ID : $LEADID );
		$wi_smsa_cal_base = method_exists( 'WebinarignitionManager', 'webinarignition_get_permalink' ) ? WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' ) : '';
		$wi_smsa_calendar = ( '' !== (string) $wi_smsa_cal_base ) ? add_query_arg( array( 'googlecalendar' => '1', 'lid' => (string) $wi_smsa_lid ), $wi_smsa_cal_base ) : '';
		$wi_smsa_ctx   = array(
			'date'     => isset( $wi_smsa_parts['date'] ) ? (string) $wi_smsa_parts['date'] : '',
			'time'     => isset( $wi_smsa_parts['time'] ) ? (string) $wi_smsa_parts['time'] : '',
			'tz'       => function_exists( 'wi_mail_datetime_tz_label' ) ? wi_mail_datetime_tz_label( $webinar_data, $lead ) : '',
			'calendar' => $wi_smsa_calendar,
		);
		$MSG = WebinarignitionManager::webinarignition_replace_email_body_placeholders( $webinar_data, $LEADID, $MSG, $additional_params, array( 'is_sms' => true, 'datetime_ctx' => $wi_smsa_ctx ) );

		try {

			$client->messages->create(
				sanitize_text_field( trim( $PHONE ) ),
				array(
					'from' => $webinar_data->twilio_number,
					'body' => $MSG,
				)
			);

			WebinarIgnition_Logs::add( __( 'TXT notification Sent.', 'webinar-ignition' ), $ID, WebinarIgnition_Logs::AUTO_SMS );
		} catch ( Exception $e ) {

			WebinarIgnition_Logs::add( __( 'Error sending TXT to', 'webinar-ignition' ) . " {$PHONE}: " . $e->getMessage(), $ID, WebinarIgnition_Logs::AUTO_SMS );
		}
	} else {

		WebinarIgnition_Logs::add( __( 'Error sending TXT to', 'webinar-ignition' ) . " {$PHONE}: Credentials are required to create a Client.", $ID, WebinarIgnition_Logs::AUTO_SMS );

	}//end if
}
function renotification_url($webinar_id = null, $lead_id = null) {
	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
	if ( is_object( $webinar_data ) && function_exists( 'wi_url_thankyou_confirmed' ) && ! empty( $lead_id ) ) {
		$url = wi_url_thankyou_confirmed( $webinar_data, (string) $lead_id );
		if ( '' !== (string) $url ) {
			return $url;
		}
	}
	if ( is_object( $webinar_data ) && function_exists( 'webinarignition_get_thankyou_confirmed_url' ) && ! empty( $lead_id ) ) {
		$url = webinarignition_get_thankyou_confirmed_url( $webinar_data, (string) $lead_id );
		if ( '' !== (string) $url ) {
			return $url;
		}
	}
    $webinar_landing_page = '';
	if (!empty($webinar_id)) {
        $webinar_post_status = get_post_status($webinar_id);
        if (wp_validate_boolean($webinar_post_status)) { // post exists
            $webinar_landing_page = get_the_permalink($webinar_id);
        }
    }

    if (!empty($lead_id)) {
        $webinar_landing_page = add_query_arg('confirmed', '', $webinar_landing_page);
        $webinar_landing_page = add_query_arg('lid', $lead_id, $webinar_landing_page);
    }

    if (WebinarignitionManager::webinarignition_is_paid_webinar($webinar_data) && ! empty($webinar_data->paid_code)) {
        $webinar_landing_page = add_query_arg($webinar_data->paid_code, '', $webinar_landing_page);
    }

    return $webinar_landing_page;
}
