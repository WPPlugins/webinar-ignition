<?php
/**
 * Temporary staging probe — delete after diagnosis. Requires ?k= wi_staging_probe_2026.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	$wp_load = dirname( __DIR__, 4 ) . '/wp-load.php';
	if ( ! is_readable( $wp_load ) ) {
		header( 'Content-Type: application/json', true, 500 );
		echo wp_json_encode( array( 'error' => 'wp-load not found' ) );
		exit;
	}
	require_once $wp_load;
}

if ( ! isset( $_GET['k'] ) || 'wi_staging_probe_2026' !== $_GET['k'] ) {
	status_header( 403 );
	exit;
}

header( 'Content-Type: application/json; charset=utf-8' );

$campaign_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 11;
$webinar     = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );



$out = array(
	'version'               => defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : null,
	'wi_mail_cron_last_run' => get_option( 'wi_mail_cron_last_run', array() ),
	'disable_wp_cron'       => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
	'next_cron'             => wp_next_scheduled( 'webinarignition_cron_hook' ),
	'campaign_id'           => $campaign_id,
);

if ( ! $webinar || ! is_object( $webinar ) ) {
	$out['error'] = 'campaign not found';
	echo wp_json_encode( $out );
	exit;
}

$wi_tz_raw = isset( $webinar->webinar_timezone ) ? (string) $webinar->webinar_timezone : 'UTC';
if ( class_exists( 'WiEventSchedule' ) ) {
	$wi_tz_raw = WiEventSchedule::normalize_tz( $wi_tz_raw );
}
try {
	$wi_dtz = new DateTimeZone( $wi_tz_raw );
} catch ( Exception $e ) {
	$wi_dtz = new DateTimeZone( 'UTC' );
}
$wi_now = new DateTimeImmutable( 'now', $wi_dtz );
$time   = $wi_now->getTimestamp();
// Optional: push webinar +N hours and re-queue notifications (staging test only).
if ( isset( $_GET['bump_hours'] ) && is_numeric( $_GET['bump_hours'] ) && class_exists( 'WiEventSchedule' ) && $webinar && is_object( $webinar ) ) {
	$hours = (float) $_GET['bump_hours'];
	$wi_now_utc = new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
	$wi_new     = $wi_now_utc->modify( '+' . $hours . ' hours' );
	$wi_local   = $wi_new->setTimezone( $wi_dtz );
	$webinar->webinar_date            = $wi_local->format( 'm-d-Y' );
	$webinar->webinar_start_time      = $wi_local->format( 'H:i' );
	$wi_upd = WiEventSchedule::prepare_live_event(
		$webinar->webinar_date,
		$webinar->webinar_start_time,
		$wi_tz_raw,
		(int) ( $webinar->webinar_start_duration ?? 60 )
	);
	$webinar->webinar_event_start_gmt = $wi_upd['webinar_event_start_gmt'];
	$nt = $wi_upd['notification_times'];
	foreach ( array( 1 => 'daybefore', 2 => 'hourbefore', 3 => 'live', 4 => 'hourafter', 5 => 'dayafter' ) as $n => $key ) {
		$webinar->{"email_notiff_date_{$n}"}   = $nt[ $key ]['date'];
		$webinar->{"email_notiff_time_{$n}"}   = $nt[ $key ]['time'];
		$webinar->{"email_notiff_status_{$n}"} = 'queued';
	}
	update_option( 'webinarignition_campaign_' . $campaign_id, $webinar );
}



$out['webinar'] = array(
	'date'            => $webinar->webinar_date ?? null,
	'start_time'      => $webinar->webinar_start_time ?? null,
	'event_start_gmt' => $webinar->webinar_event_start_gmt ?? null,
	'timezone'        => $wi_tz_raw,
	'now_local'       => $wi_now->format( 'Y-m-d H:i' ),
	'now_ts'          => $time,
	'webinar_switch'  => $webinar->webinar_switch ?? null,
);

$notifs = array();
for ( $num = 1; $num <= 5; $num++ ) {
	$dp       = null;
	$notif_ts = null;
	$built    = '';
	if ( isset( $webinar->{"email_notiff_date_{$num}"}, $webinar->{"email_notiff_time_{$num}"} ) ) {
		$built    = webinarignition_build_time( $webinar->{"email_notiff_date_{$num}"}, $webinar->{"email_notiff_time_{$num}"} );
		$dt_notif = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $built, $wi_dtz );
		if ( $dt_notif instanceof DateTimeImmutable ) {
			$notif_ts = $dt_notif->getTimestamp();
		} else {
			$notif_ts = strtotime( $built );
		}
	}
	$on     = isset( $webinar->{"email_notiff_{$num}"} ) ? $webinar->{"email_notiff_{$num}"} : null;
	$status = $webinar->{"email_notiff_status_{$num}"} ?? null;
	$would  = false;
	$reason = '';
	if ( 'off' === $on ) {
		$reason = 'off';
	} elseif ( 'sent' === $status ) {
		$reason = 'already_sent';
	} elseif ( null === $notif_ts ) {
		$reason = 'notif_ts_null';
	} elseif ( 3 === (int) $num ) {
		$offset = function_exists( 'wi_live_email_adaptive_offset_sec' ) ? wi_live_email_adaptive_offset_sec( $campaign_id ) : 900;
		$would  = ( $time >= ( $notif_ts - $offset ) );
		$reason = $would ? 'would_fire_live_adaptive' : 'window_not_yet_live';
	} else {
		$dp = function_exists( 'wi_mail_notif_dispatch_params' ) ? wi_mail_notif_dispatch_params( $webinar, $num ) : null;
		if ( is_array( $dp ) && function_exists( 'wi_mail_notif_should_dispatch_now' ) ) {
			$would = wi_mail_notif_should_dispatch_now( $webinar, $num, $time );
			if ( $time < (int) $dp['send_from_ts'] ) {
				$reason = 'scheduled_future';
			} elseif ( function_exists( 'wi_mail_notif_slot_is_past_grace' ) && wi_mail_notif_slot_is_past_grace( $webinar, $num, $time ) ) {
				$reason = 'missed_grace_window';
			} elseif ( $would ) {
				$reason = 'would_fire_dispatch';
			} else {
				$reason = 'window_not_yet';
			}
		} else {
			$would  = ( $time - $notif_ts >= 0 ) && ( $notif_ts >= ( $time - 2700 ) );
			$reason = $would ? 'would_fire_legacy' : ( $time < $notif_ts ? 'scheduled_future' : 'missed_45min_window' );
		}
	}
	$row = array(
		'on'            => $on,
		'status'        => $status,
		'date'          => $webinar->{"email_notiff_date_{$num}"} ?? null,
		'time'          => $webinar->{"email_notiff_time_{$num}"} ?? null,
		'built'         => $built,
		'notif_ts'      => $notif_ts,
		'sec_since'     => null !== $notif_ts ? ( $time - $notif_ts ) : null,
		'would_trigger' => $would,
		'reason'        => $reason,
		'last_error'    => isset( $webinar->{"email_notiff_last_error_{$num}"} ) ? (string) $webinar->{"email_notiff_last_error_{$num}"} : '',
	);
	if ( is_array( $dp ) ) {
		$row['grace_tier'] = $dp['tier'];
		$row['send_from_ts'] = $dp['send_from_ts'];
		$row['window_until_ts'] = $dp['window_until_ts'];
	}
	$notifs[ $num ] = $row;
}

if ( ! empty( $_GET['sandbox_arm'] ) && function_exists( 'wi_webinar_sandbox_arm_campaign' ) ) {
	$lead_min = isset( $_GET['lead_minutes'] ) && is_numeric( $_GET['lead_minutes'] ) ? max( 3, (int) $_GET['lead_minutes'] ) : 6;
	if ( ! defined( 'WI_WEBINAR_SANDBOX_LIVE_LEAD_MINUTES' ) ) {
		define( 'WI_WEBINAR_SANDBOX_LIVE_LEAD_MINUTES', $lead_min );
	}
	putenv( 'WI_WEBINAR_SANDBOX_LIVE_LEAD_MINUTES=' . $lead_min );
	$out['sandbox_lead_minutes'] = $lead_min;
	add_filter(
		'wi_webinar_sandbox_live_lead_minutes',
		static function () use ( $lead_min ) {
			return $lead_min;
		},
		99999
	);
	$arm_result = wi_webinar_sandbox_arm_campaign( $campaign_id );
	if ( is_wp_error( $arm_result ) ) {
		$out['sandbox_arm_error'] = $arm_result->get_error_message();
	} else {
		$out['sandbox_arm']       = 'ok';
		$webinar                  = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		$out['sandbox_arm_live']  = $webinar->webinar_event_start_gmt ?? null;
		$out['sandbox_lead_effective'] = function_exists( 'wi_webinar_sandbox_live_lead_minutes' ) ? wi_webinar_sandbox_live_lead_minutes() : null;
		$out['wi_timing_sandbox'] = ! empty( $webinar->wi_timing_sandbox ) ? 1 : 0;
		$wi_now = new DateTimeImmutable( 'now', $wi_dtz );
		$time   = $wi_now->getTimestamp();
		$notifs = array();
		for ( $num = 1; $num <= 5; $num++ ) {
			$dp       = null;
			$notif_ts = null;
			$built    = '';
			if ( isset( $webinar->{"email_notiff_date_{$num}"}, $webinar->{"email_notiff_time_{$num}"} ) ) {
				$built    = webinarignition_build_time( $webinar->{"email_notiff_date_{$num}"}, $webinar->{"email_notiff_time_{$num}"} );
				$dt_notif = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $built, $wi_dtz );
				if ( $dt_notif instanceof DateTimeImmutable ) {
					$notif_ts = $dt_notif->getTimestamp();
				} else {
					$notif_ts = strtotime( $built );
				}
			}
			$on     = isset( $webinar->{"email_notiff_{$num}"} ) ? $webinar->{"email_notiff_{$num}"} : null;
			$status = $webinar->{"email_notiff_status_{$num}"} ?? null;
			$notifs[ $num ] = array(
				'on'         => $on,
				'status'     => $status,
				'date'       => $webinar->{"email_notiff_date_{$num}"} ?? null,
				'time'       => $webinar->{"email_notiff_time_{$num}"} ?? null,
				'built'      => $built,
				'notif_ts'   => $notif_ts,
				'last_error' => isset( $webinar->{"email_notiff_last_error_{$num}"} ) ? (string) $webinar->{"email_notiff_last_error_{$num}"} : '',
			);
		}
	}
}

if ( ! empty( $_GET['run_cron'] ) && defined( 'WEBINARIGNITION_PATH' ) ) {
	$campaignID = $campaign_id;
	require WEBINARIGNITION_PATH . 'inc/schedule_email_live.php';
	if ( function_exists( 'wi_lead_mail_async_run_queue_once' ) ) {
		for ( $wi_as_batch = 0; $wi_as_batch < 5; $wi_as_batch++ ) {
			wi_lead_mail_async_run_queue_once();
		}
	}
	$webinar = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
	$wi_now  = new DateTimeImmutable( 'now', $wi_dtz );
	$time    = $wi_now->getTimestamp();
	$notifs  = array();
	for ( $num = 1; $num <= 5; $num++ ) {
		$dp       = null;
		$notif_ts = null;
		$built    = '';
		if ( isset( $webinar->{"email_notiff_date_{$num}"}, $webinar->{"email_notiff_time_{$num}"} ) ) {
			$built    = webinarignition_build_time( $webinar->{"email_notiff_date_{$num}"}, $webinar->{"email_notiff_time_{$num}"} );
			$dt_notif = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $built, $wi_dtz );
			if ( $dt_notif instanceof DateTimeImmutable ) {
				$notif_ts = $dt_notif->getTimestamp();
			} else {
				$notif_ts = strtotime( $built );
			}
		}
		$on     = isset( $webinar->{"email_notiff_{$num}"} ) ? $webinar->{"email_notiff_{$num}"} : null;
		$status = $webinar->{"email_notiff_status_{$num}"} ?? null;
		$would  = false;
		$reason = '';
		if ( 'off' === $on ) {
			$reason = 'off';
		} elseif ( 'sent' === $status ) {
			$reason = 'already_sent';
		} elseif ( null === $notif_ts ) {
			$reason = 'notif_ts_null';
		} elseif ( 3 === (int) $num ) {
			$offset = function_exists( 'wi_live_email_adaptive_offset_sec' ) ? wi_live_email_adaptive_offset_sec( $campaign_id ) : 900;
			$would  = ( $time >= ( $notif_ts - $offset ) );
			$reason = $would ? 'would_fire_live_adaptive' : 'window_not_yet_live';
		} else {
			$dp = function_exists( 'wi_mail_notif_dispatch_params' ) ? wi_mail_notif_dispatch_params( $webinar, $num ) : null;
			if ( is_array( $dp ) && function_exists( 'wi_mail_notif_should_dispatch_now' ) ) {
				$would = wi_mail_notif_should_dispatch_now( $webinar, $num, $time );
				if ( $time < (int) $dp['send_from_ts'] ) {
					$reason = 'scheduled_future';
				} elseif ( function_exists( 'wi_mail_notif_slot_is_past_grace' ) && wi_mail_notif_slot_is_past_grace( $webinar, $num, $time ) ) {
					$reason = 'missed_grace_window';
				} elseif ( $would ) {
					$reason = 'would_fire_dispatch';
				} else {
					$reason = 'window_not_yet';
				}
			} else {
				$would  = ( $time - $notif_ts >= 0 ) && ( $notif_ts >= ( $time - 2700 ) );
				$reason = $would ? 'would_fire_legacy' : ( $time < $notif_ts ? 'scheduled_future' : 'missed_45min_window' );
			}
		}
		$row = array(
			'on'            => $on,
			'status'        => $status,
			'date'          => $webinar->{"email_notiff_date_{$num}"} ?? null,
			'time'          => $webinar->{"email_notiff_time_{$num}"} ?? null,
			'built'         => $built,
			'notif_ts'      => $notif_ts,
			'sec_since'     => null !== $notif_ts ? ( $time - $notif_ts ) : null,
			'would_trigger' => $would,
			'reason'        => $reason,
			'last_error'    => isset( $webinar->{"email_notiff_last_error_{$num}"} ) ? (string) $webinar->{"email_notiff_last_error_{$num}"} : '',
		);
		if ( is_array( $dp ) ) {
			$row['grace_tier']      = $dp['tier'];
			$row['send_from_ts']    = $dp['send_from_ts'];
			$row['window_until_ts'] = $dp['window_until_ts'];
		}
		$notifs[ $num ] = $row;
	}
}


$out['notifications'] = $notifs;

global $wpdb;
$table = $wpdb->prefix . 'wi_logs';
$logs  = $wpdb->get_results(
	$wpdb->prepare(
		"SELECT type, message, created FROM `{$table}` WHERE campaign_id = %d ORDER BY id DESC LIMIT 15",
		$campaign_id
	),
	ARRAY_A
);
$out['recent_logs'] = $logs;

echo wp_json_encode( $out, JSON_PRETTY_PRINT );
