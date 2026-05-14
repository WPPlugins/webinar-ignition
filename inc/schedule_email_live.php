<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

if ( ! isset( $campaignID ) ) {
	require_once 'schedule_notifications.php';
} else {
	// Get Results
	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaignID );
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
	$timeonly         = ( empty( $webinar_data->display_tz ) || ( ! empty( $webinar_data->display_tz ) && ( $webinar_data->display_tz == 'yes' ) ) ) ? false : true;
	$webinar_timezone = isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : 'UTC';
	$webinar_utc      = trim( webinarignition_get_time_tz( $time, $time_format, $webinar_timezone, true, $timeonly ) );

	for ( $num = 5; $num > 1; $num-- ) {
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
			$notification_date = webinarignition_build_time( $webinar_data->{"email_notiff_date_{$num}"}, $webinar_data->{"email_notiff_time_{$num}"} );
			$dt_notif          = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $notification_date, $wi_webinar_dtz );
			if ( $dt_notif instanceof DateTimeImmutable ) {
				$notif_ts = $dt_notif->getTimestamp();
			} else {
				// Legacy fallback if build_time produced an unexpected shape.
				$notif_ts = strtotime( $notification_date );
			}
		}
		if (
			isset( $webinar_data->{'email_notiff_' . $num} )
			&& $webinar_data->{'email_notiff_' . $num} != 'off'
			&& isset( $webinar_data->{"email_notiff_status_{$num}"} )
			&& $webinar_data->{"email_notiff_status_{$num}"} != 'sent'
			&& null !== $notif_ts
			&& (
				( $num == 3 && $time >= ( $notif_ts - wi_live_email_adaptive_offset_sec( $campaignID ) ) ) // adaptive: 5-15 min before
				|| ( $num != 3 && ( $time - $notif_ts >= 0 ) && ( $notif_ts >= ( $time - 2700 ) ) ) // all others
			)
		) {
			$webinar_data->webinar_timezone = ! empty( $webinar_data->webinar_timezone )
				&& in_array( $webinar_data->webinar_timezone, timezone_identifiers_list(), true )
				? $webinar_data->webinar_timezone
				: wp_timezone_string();
			$dateInWebinarTz = new DateTime( 'now', $wi_webinar_dtz );
			$dateInWebinarTz->setTime( 0, 0 ); // Start of local day in campaign TZ.
			$formattedDate = $dateInWebinarTz->format( 'm-d-Y' );

			// Day-before notification: if the webinar starts today (local), do not send.
			if ( ( 1 == $num ) && ( $formattedDate === $wi_event_local_date ) ) {
				$webinar_data->{"email_notiff_status_{$num}"} = 'sent';
				update_option( 'webinarignition_campaign_' . $campaignID, $webinar_data );
				continue;
			}

			if ( isset( $webinar_data->webinar_date ) ) {
				WebinarIgnition_Logs::add( webinarignition_prettifyNotificationTitle( $num ) . " ($notification_date) " . __( 'triggered for webinar starting on', 'webinar-ignition' ) . " {$webinar_data->webinar_date} @ {$webinar_data->webinar_start_time} ($webinar_utc)", $campaignID, WebinarIgnition_Logs::LIVE_EMAIL );
			}

			$webinar_data->{"email_notiff_status_{$num}"} = 'sent';
			update_option( 'webinarignition_campaign_' . $campaignID, $webinar_data );
			webinarignition_send_email( $campaignID, $num, $webinar_data );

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
