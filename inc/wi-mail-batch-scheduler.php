<?php
/**
 * Batched live notification sends — 200 mails / 30s (Action Scheduler or WP-Cron).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** @var string Action Scheduler group. */
const WI_MAIL_BATCH_GROUP = 'webinarignition';

/**
 * @return int
 */
function wi_mail_batch_size() {
	return max( 1, (int) apply_filters( 'wi_mail_batch_size', 200 ) );
}

/**
 * @return int
 */
function wi_mail_batch_gap_seconds( $app_id = 0, $num = 0 ) {
	$gap = 30;
	$app_id = absint( $app_id );
	$num    = absint( $num );
	if ( $app_id > 0 && $num > 0 && class_exists( 'WebinarignitionManager' ) && function_exists( 'wi_mail_notif_dispatch_params' ) ) {
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $app_id );
		$params       = is_object( $webinar_data ) ? wi_mail_notif_dispatch_params( $webinar_data, $num ) : null;
		if ( is_array( $params ) && isset( $params['lead_sec'] ) && (int) $params['lead_sec'] < ( 30 * MINUTE_IN_SECONDS ) ) {
			$gap = 60;
		}
	}
	return max( 5, (int) apply_filters( 'wi_mail_batch_gap_seconds', $gap, $app_id, $num ) );
}

/**
 * @param int    $app_id   Campaign ID.
 * @param string $mail_key Mail wave key (e.g. live_notif_3).
 * @return string
 */
function wi_mail_batch_lock_transient_key( $app_id, $mail_key ) {
	return 'wi_mail_blk_' . absint( $app_id ) . '_' . sanitize_key( (string) $mail_key );
}

/**
 * @param int    $app_id   Campaign ID.
 * @param string $mail_key Lock key suffix.
 * @return bool
 */
function wi_mail_batch_acquire_lock( $app_id, $mail_key ) {
	$key = wi_mail_batch_lock_transient_key( $app_id, $mail_key );
	if ( get_transient( $key ) ) {
		return false;
	}
	set_transient( $key, 1, 2 * HOUR_IN_SECONDS );
	return true;
}

/**
 * @param int    $app_id   Campaign ID.
 * @param string $mail_key Lock key suffix.
 */
function wi_mail_batch_release_lock( $app_id, $mail_key ) {
	delete_transient( wi_mail_batch_lock_transient_key( $app_id, $mail_key ) );
}

/**
 * Schedule a single batch step.
 *
 * @param string               $hook Hook name.
 * @param array<string,mixed>  $args Arguments.
 * @param int                  $when Unix timestamp.
 */
function wi_mail_batch_schedule( $hook, $args, $when ) {
	$when = max( time() + 2, (int) $when );

	if ( function_exists( 'as_schedule_single_action' ) ) {
		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( $hook, $args, WI_MAIL_BATCH_GROUP ) ) {
			return;
		}
		as_schedule_single_action( $when, $hook, $args, WI_MAIL_BATCH_GROUP );
		return;
	}

	wp_schedule_single_event( $when, $hook, array( $args ) );
}

/**
 * Whether live bulk notifications should use the batch scheduler.
 *
 * @param int $app_id Campaign ID.
 * @param int $num    Notification index.
 * @param int $count  Lead count.
 * @return bool
 */
function wi_mail_batch_should_queue_live( $app_id, $num, $count ) {
	$count     = max( 0, (int) $count );
	$threshold = (int) apply_filters( 'wi_live_bulk_mail_stagger_threshold', 80, (int) $app_id, (int) $num );
	return (bool) apply_filters( 'wi_mail_use_batch_scheduler', $count >= max( 1, $threshold ), (int) $app_id, (int) $num, $count );
}

/**
 * Queue the first chunk of a live notification wave.
 *
 * @param int    $app_id Campaign ID.
 * @param int    $num    Notification number.
 * @return bool
 */
function wi_mail_batch_start_live( $app_id, $num ) {
	$app_id   = absint( $app_id );
	$num      = absint( $num );
	$mail_key = 'live_notif_' . $num;

	if ( ! wi_mail_batch_acquire_lock( $app_id, $mail_key ) ) {
		return false;
	}

	if ( function_exists( 'wi_mail_wave_begin_live' ) && ( 1 === $num || 2 === $num ) ) {
		$wave_key = ( 1 === $num ) ? 'day_before' : 'hour_before';
		wi_mail_wave_begin_live( $app_id, $wave_key, $num );
	}

	wi_mail_batch_schedule(
		'wi_mail_batch_process_live',
		array(
			'app_id'  => $app_id,
			'num'     => $num,
			'last_id' => 0,
		),
		time() + 5
	);

	return true;
}

/**
 * Process one batch chunk of live notification emails.
 *
 * @param array<string,mixed>|int $args Action args.
 */
function wi_mail_batch_process_live_handler( $args ) {
	if ( ! is_array( $args ) ) {
		$args = array( 'app_id' => 0, 'num' => 0, 'last_id' => 0 );
	}

	$app_id   = isset( $args['app_id'] ) ? absint( $args['app_id'] ) : 0;
	$num      = isset( $args['num'] ) ? absint( $args['num'] ) : 0;
	$last_id  = isset( $args['last_id'] ) ? absint( $args['last_id'] ) : 0;
	$mail_key = $num >= 1 ? 'live_notif_' . $num : '';

	$wi_release_batch_lock = static function () use ( $app_id, $mail_key ) {
		if ( $app_id >= 1 && '' !== $mail_key && function_exists( 'wi_mail_batch_release_lock' ) ) {
			wi_mail_batch_release_lock( $app_id, $mail_key );
		}
	};

	$wi_release_send_claim = static function () use ( $app_id, $num ) {
		if ( function_exists( 'wi_mail_release_live_notif_claim' ) ) {
			wi_mail_release_live_notif_claim( $app_id, $num );
		}
	};

	if ( $app_id < 1 || $num < 1 || ! function_exists( 'webinarignition_send_email' ) ) {
		$wi_release_batch_lock();
		$wi_release_send_claim();
		return;
	}

	if ( ! class_exists( 'WebinarignitionManager' ) ) {
		$wi_release_batch_lock();
		$wi_release_send_claim();
		return;
	}

	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $app_id );
	if ( ! is_object( $webinar_data ) ) {
		$wi_release_send_claim();
		wi_mail_batch_release_lock( $app_id, 'live_notif_' . $num );
		return;
	}

	$next_last_id = webinarignition_send_email( $app_id, $num, $webinar_data, $last_id, true );

	if ( false === $next_last_id ) {
		$wi_release_send_claim();
		wi_mail_batch_release_lock( $app_id, 'live_notif_' . $num );
		return;
	}

	if ( $next_last_id > 0 ) {
		wi_mail_batch_schedule(
			'wi_mail_batch_process_live',
			array(
				'app_id'  => $app_id,
				'num'     => $num,
				'last_id' => $next_last_id,
			),
			time() + wi_mail_batch_gap_seconds( $app_id, $num )
		);
		return;
	}

	if ( function_exists( 'wi_mail_wave_end_live' ) && ( 1 === $num || 2 === $num ) ) {
		wi_mail_wave_end_live();
	}
	if ( function_exists( 'wi_mail_finalize_notification_slot' ) ) {
		wi_mail_finalize_notification_slot( $app_id, $num );
	}
	$wi_release_send_claim();
	wi_mail_batch_release_lock( $app_id, 'live_notif_' . $num );
}

add_action( 'wi_mail_batch_process_live', 'wi_mail_batch_process_live_handler', 10, 1 );


/**
 * Run due wi_mail_batch_process_live cron steps in the current request (after main WI cron).
 */
function wi_mail_batch_run_due_in_request() {
	if ( ! function_exists( '_get_cron_array' ) || ! has_action( 'wi_mail_batch_process_live' ) ) {
		return;
	}

	$crons = _get_cron_array();
	if ( ! is_array( $crons ) || empty( $crons ) ) {
		return;
	}

	$now   = time();
	$hook  = 'wi_mail_batch_process_live';
	$ran   = 0;
	$limit = (int) apply_filters( 'wi_mail_batch_due_per_cron', 3 );
	if ( function_exists( 'wi_mail_site_send_budget_per_pulse' ) ) {
		$limit = min( $limit, wi_mail_site_send_budget_per_pulse() );
	}

	foreach ( $crons as $timestamp => $hooks ) {
		if ( $timestamp > $now || empty( $hooks[ $hook ] ) ) {
			continue;
		}
		foreach ( $hooks[ $hook ] as $event ) {
			if ( $ran >= $limit ) {
				return;
			}
			$args = isset( $event['args'] ) && is_array( $event['args'] ) ? $event['args'] : array();
			if ( function_exists( 'wp_unschedule_event' ) ) {
				wp_unschedule_event( $timestamp, $hook, $args );
			}
			do_action_ref_array( $hook, $args );
			$ran++;
		}
	}
}

/**
 * Load Action Scheduler when bundled under lib/ (legacy bootstrap).
 *
 * @deprecated since 4.12.127 — AS is now loaded top-level from webinarignition.php
 * using AS's native version-negotiation guard (`action_scheduler_register_4_dot_2_dot_0`).
 * This stub stays as a no-op to keep any external callers safe.
 */
function wi_mail_batch_bootstrap_action_scheduler() {
	return; // No-Op since 4.12.127 — see webinarignition.php top-level AS require_once.
}
// Hook removed in 4.12.127: AS native pattern handles plugins_loaded priority 0/1 itself.
