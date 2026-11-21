<?php
/**
 * Live webinar reminder run after admin save (deferred) + eligibility helpers.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Campaign timezone object (IANA-normalized).
 *
 * @param object $campaign Webinar campaign object.
 * @return DateTimeZone
 */
function wi_live_notif_campaign_tz( $campaign ) {
	$wi_tz_raw = isset( $campaign->webinar_timezone ) ? (string) $campaign->webinar_timezone : 'UTC';
	if ( class_exists( 'WiEventSchedule' ) ) {
		$wi_tz_raw = WiEventSchedule::normalize_tz( $wi_tz_raw );
	}
	try {
		return new DateTimeZone( $wi_tz_raw );
	} catch ( Exception $e ) {
		return new DateTimeZone( 'UTC' );
	}
}

/**
 * Unix timestamp for a notification slot, or null.
 *
 * @param object $campaign Campaign object.
 * @param int    $num      Notification index 1–5.
 * @return int|null
 */
function wi_live_notif_notif_timestamp( $campaign, $num ) {
	$num = (int) $num;
	if ( $num < 1 || $num > 5 || ! is_object( $campaign ) ) {
		return null;
	}
	if ( empty( $campaign->{"email_notiff_date_{$num}"} ) || empty( $campaign->{"email_notiff_time_{$num}"} ) ) {
		return null;
	}
	if ( ! function_exists( 'webinarignition_build_time' ) ) {
		return null;
	}
	$wi_dtz            = wi_live_notif_campaign_tz( $campaign );
	$notification_date = webinarignition_build_time( $campaign->{"email_notiff_date_{$num}"}, $campaign->{"email_notiff_time_{$num}"} );
	$dt_notif          = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $notification_date, $wi_dtz );
	if ( $dt_notif instanceof DateTimeImmutable ) {
		return $dt_notif->getTimestamp();
	}
	$wi_ts = strtotime( $notification_date );
	return false !== $wi_ts ? (int) $wi_ts : null;
}

/**
 * Whether notification scheduled time is still in the future (campaign TZ).
 *
 * @param object $campaign Campaign object.
 * @param int    $num      Notification index.
 * @return bool
 */
function wi_live_notif_is_future( $campaign, $num ) {
	$notif_ts = wi_live_notif_notif_timestamp( $campaign, $num );
	if ( null === $notif_ts ) {
		return false;
	}
	$wi_now = ( new DateTimeImmutable( 'now', wi_live_notif_campaign_tz( $campaign ) ) )->getTimestamp();
	return $notif_ts > $wi_now;
}

/**
 * Event start unix timestamp (UTC), or null.
 *
 * @param object $campaign Campaign object.
 * @return int|null
 */
function wi_live_notif_event_start_ts( $campaign ) {
	if ( empty( $campaign->webinar_event_start_gmt ) ) {
		return null;
	}
	try {
		return ( new DateTimeImmutable( $campaign->webinar_event_start_gmt, new DateTimeZone( 'UTC' ) ) )->getTimestamp();
	} catch ( Exception $e ) {
		return null;
	}
}

/**
 * Mirror schedule_email_live.php send conditions for one notification.
 *
 * @param object   $campaign          Campaign object.
 * @param int      $num               Notification index.
 * @param int      $campaign_id       Campaign ID (for adaptive live email).
 * @param int|null $time              Now (unix); default campaign TZ now.
 * @param int|null $wi_event_start_ts Event start unix.
 * @return bool
 */
function wi_live_notif_would_send_now( $campaign, $num, $campaign_id = 0, $time = null, $wi_event_start_ts = null ) {
	$num = (int) $num;
	if ( $num < 1 || $num > 5 || ! is_object( $campaign ) ) {
		return false;
	}
	if ( ! isset( $campaign->{"email_notiff_{$num}"} ) || 'off' === $campaign->{"email_notiff_{$num}"} ) {
		return false;
	}
	$status = isset( $campaign->{"email_notiff_status_{$num}"} ) ? (string) $campaign->{"email_notiff_status_{$num}"} : '';
	if ( 'sent' === $status ) {
		return false;
	}
	$notif_ts = wi_live_notif_notif_timestamp( $campaign, $num );
	if ( null === $notif_ts ) {
		return false;
	}
	if ( null === $time ) {
		$time = ( new DateTimeImmutable( 'now', wi_live_notif_campaign_tz( $campaign ) ) )->getTimestamp();
	}
	if ( null === $wi_event_start_ts ) {
		$wi_event_start_ts = wi_live_notif_event_start_ts( $campaign );
	}

	if ( 3 === $num ) {
		// Dieselbe Regel wie im Cron: die Live-Mail nicht vor dem Start (Tobias 2026-11-14).
		$floor = ( null !== $wi_event_start_ts && (int) $wi_event_start_ts > 0 ) ? max( (int) $notif_ts, (int) $wi_event_start_ts ) : (int) $notif_ts;
		return $time >= $floor;
	}

	if ( function_exists( 'wi_mail_notif_should_dispatch_now' ) ) {
		return wi_mail_notif_should_dispatch_now( $campaign, $num, $time );
	}

	return $time >= $notif_ts && $time <= ( $notif_ts + 45 * MINUTE_IN_SECONDS );
}

/**
 * @param object $campaign Campaign object.
 * @return bool
 */
function wi_live_notif_should_run_after_save( $campaign ) {
	if ( ! is_object( $campaign ) || ! function_exists( 'webinarignition_is_auto' ) || webinarignition_is_auto( $campaign ) ) {
		return false;
	}
	$campaign_id       = isset( $campaign->id ) ? (int) $campaign->id : 0;
	$wi_event_start_ts = wi_live_notif_event_start_ts( $campaign );
	$wi_dtz            = wi_live_notif_campaign_tz( $campaign );
	$time              = ( new DateTimeImmutable( 'now', $wi_dtz ) )->getTimestamp();

	for ( $num = 1; $num <= 5; $num++ ) {
		if ( ! isset( $campaign->{"email_notiff_{$num}"} ) || 'off' === $campaign->{"email_notiff_{$num}"} ) {
			continue;
		}
		if ( wi_live_notif_is_future( $campaign, $num ) ) {
			return true;
		}
		if ( wi_live_notif_would_send_now( $campaign, $num, $campaign_id, $time, $wi_event_start_ts ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Schedule a deferred single-campaign schedule_email_live run.
 *
 * @param int $campaign_id Campaign ID.
 * @return bool
 */
function wi_live_notif_schedule_after_save( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return false;
	}
	$wi_dedupe_key = 'wi_live_notif_save_' . $campaign_id;
	if ( get_transient( $wi_dedupe_key ) ) {
		return false;
	}
	set_transient( $wi_dedupe_key, 1, 30 );

	$args = array( 'app_id' => $campaign_id );
	$when = time() + 3;
	$hook = 'wi_live_notif_run_campaign';

	if ( function_exists( 'wi_mail_batch_schedule' ) ) {
		wi_mail_batch_schedule( $hook, $args, $when );
		return true;
	}

	if ( function_exists( 'as_schedule_single_action' ) ) {
		$wi_group = defined( 'WI_MAIL_BATCH_GROUP' ) ? WI_MAIL_BATCH_GROUP : 'webinarignition';
		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( $hook, $args, $wi_group ) ) {
			return true;
		}
		as_schedule_single_action( $when, $hook, $args, $wi_group );
		return true;
	}

	wp_schedule_single_event( $when, $hook, array( $args ) );
	return true;
}

/**
 * Run schedule_email_live for one campaign.
 *
 * @param array<string,mixed>|int $args Action args.
 */
function wi_live_notif_run_campaign_handler( $args ) {
	if ( ! is_array( $args ) ) {
		$args = array( 'app_id' => absint( $args ) );
	}
	$campaign_id = isset( $args['app_id'] ) ? absint( $args['app_id'] ) : 0;
	if ( $campaign_id < 1 || ! defined( 'WEBINARIGNITION_PATH' ) ) {
		return;
	}
	$campaignID = $campaign_id;
	$wi_file    = WEBINARIGNITION_PATH . 'inc/schedule_email_live.php';
	if ( is_readable( $wi_file ) ) {
		require $wi_file;
	}
}

/**
 * @param object      $webinar_data     Pre-save snapshot (may be stale).
 * @param object|null $old_webinar_data Older snapshot.
 */
function wi_live_notif_on_webinar_saved( $webinar_data, $old_webinar_data = null ) {
	unset( $old_webinar_data );
	$campaign_id = 0;
	if ( is_object( $webinar_data ) && ! empty( $webinar_data->id ) ) {
		$campaign_id = (int) $webinar_data->id;
	}
	if ( $campaign_id < 1 ) {
		$campaign_id = absint( filter_input( INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT ) );
	}
	if ( $campaign_id < 1 ) {
		return;
	}
	$fresh = get_option( 'webinarignition_campaign_' . $campaign_id );
	if ( ! is_object( $fresh ) ) {
		return;
	}
	if ( ! wi_live_notif_should_run_after_save( $fresh ) ) {
		return;
	}
	wi_live_notif_schedule_after_save( $campaign_id );
}

add_action( 'wi_live_notif_run_campaign', 'wi_live_notif_run_campaign_handler', 10, 1 );
add_action( 'webinar_saved', 'wi_live_notif_on_webinar_saved', 15, 2 );
