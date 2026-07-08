<?php
/**
 * WI mail pulse — shared runner + REST GET wi/v1/mail-pulse (P67 Mail-Pulse S).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_mail_pulse_run' ) ) {

	/**
	 * Run WI notification cron + AS mail queue once (same work as traffic heartbeat).
	 *
	 * @param string               $context heartbeat|traffic|rest|smoke.
	 * @param array<string,mixed> $args    dry (bool), force (bool).
	 * @return array<string,mixed>
	 */
	function wi_mail_pulse_run( $context = 'heartbeat', $args = array() ) {
		$dry    = ! empty( $args['dry'] );
		$force  = ! empty( $args['force'] );
		$now    = time();
		$result = array(
			'ok'       => true,
			'context'  => (string) $context,
			'ran_cron' => false,
			'ran_as'   => false,
			'skipped'  => '',
		);

		$interval = (int) apply_filters( 'wi_mail_heartbeat_interval', 60 );
		if ( $interval < 15 ) {
			$interval = 15;
		}

		if ( $dry ) {
			$result['due']       = function_exists( 'wi_mail_heartbeat_due' ) ? wi_mail_heartbeat_due( $now ) : false;
			$result['locked']      = (bool) get_transient( 'wi_mail_heartbeat_lock' );
			$result['last_run']    = get_option( 'wi_mail_cron_last_run', array() );
			$result['version']     = defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '';
			return $result;
		}

		if ( get_transient( 'wi_mail_heartbeat_lock' ) && ! $force ) {
			$result['ok']      = false;
			$result['skipped'] = 'locked';
			return $result;
		}

		if ( ! $force && function_exists( 'wi_mail_heartbeat_due' ) && ! wi_mail_heartbeat_due( $now ) ) {
			set_transient( 'wi_mail_heartbeat_lock', 1, min( 30, $interval ) );
			$result['skipped'] = 'not_due';
			return $result;
		}

		set_transient( 'wi_mail_heartbeat_lock', 1, $interval );

		if ( function_exists( 'wp_next_scheduled' ) ) {
			$next = wp_next_scheduled( 'webinarignition_cron_hook' );
			if ( $next && $next <= $now && function_exists( 'webinarignition_cron_exec' ) ) {
				if ( function_exists( 'wp_unschedule_event' ) ) {
					wp_unschedule_event( $next, 'webinarignition_cron_hook' );
				}
				webinarignition_cron_exec();
				$result['ran_cron'] = true;
				if ( ! wp_next_scheduled( 'webinarignition_cron_hook' ) && function_exists( 'wp_schedule_event' ) ) {
					$recurrence = ( function_exists( 'wi_mail_cron_use_one_minute_schedule' ) && wi_mail_cron_use_one_minute_schedule() )
						? 'wi_every_minute'
						: 'five_minutes';
					wp_schedule_event( $now + ( 'wi_every_minute' === $recurrence ? 60 : 300 ), $recurrence, 'webinarignition_cron_hook' );
				}
			}
		}

		if ( function_exists( 'wi_lead_mail_async_run_queue_once' ) ) {
			wi_lead_mail_async_run_queue_once();
			$result['ran_as'] = true;
		}
		if ( function_exists( 'wi_lead_mail_async_record_health_status' ) ) {
			wi_lead_mail_async_record_health_status();
		}

		if ( function_exists( 'wi_mail_pulse_record_source' ) ) {
			$record_source = (string) $context;
			if ( ! empty( $result['ran_cron'] ) && 'traffic' === $context ) {
				$record_source = 'traffic';
			}
			wi_mail_pulse_record_source( $record_source );
		}
		if ( ! empty( $result['ran_cron'] ) && function_exists( 'wi_mail_pulse_sync_self_schedule' ) ) {
			wi_mail_pulse_sync_self_schedule();
		}

		return $result;
	}
}

if ( ! function_exists( 'wi_mail_pulse_record_source' ) ) {

	/**
	 * @param string $source traffic|rest|smoke|self_cron|global_tick|heartbeat.
	 * @return void
	 */
	function wi_mail_pulse_record_source( $source ) {
		$source = sanitize_key( (string) $source );
		update_option(
			'wi_mail_impulse_last',
			array(
				'ts'     => time(),
				'source' => $source,
			),
			false
		);
		$last = get_option( 'wi_mail_cron_last_run', array() );
		$gap  = ( is_array( $last ) && isset( $last['gap_sec'] ) && null !== $last['gap_sec'] ) ? (int) $last['gap_sec'] : null;
		if ( null === $gap || $gap <= 0 ) {
			return;
		}
		$gaps = get_option( 'wi_mail_cron_trigger_gaps', array() );
		if ( ! is_array( $gaps ) ) {
			$gaps = array();
		}
		if ( 'server_cron' === $source ) {
			$gaps['host'] = $gap;
		} elseif ( in_array( $source, array( 'self_cron', 'global_tick', 'heartbeat' ), true ) ) {
			$gaps['wi'] = $gap;
		}
		update_option( 'wi_mail_cron_trigger_gaps', $gaps, false );
	}
}

if ( ! function_exists( 'wi_mail_pulse_global_slot_utc' ) ) {

	/**
	 * UTC minute bucket (fallback when Node global-tick unavailable).
	 *
	 * @return string YYYY-MM-DDTHH:mm
	 */
	function wi_mail_pulse_global_slot_utc() {
		return gmdate( 'Y-m-d\TH:i', time() );
	}
}

if ( ! function_exists( 'wi_mail_pulse_fetch_global_slot' ) ) {

	/**
	 * Fetch slot from Node global-tick or UTC fallback.
	 *
	 * @return string Slot or empty on total failure.
	 */
	function wi_mail_pulse_fetch_global_slot() {
		if ( apply_filters( 'wi_mail_global_tick_enabled', true ) && function_exists( 'wi_node_get_base_url' ) ) {
			$url  = trailingslashit( wi_node_get_base_url() ) . 'v1/global-tick';
			$resp = wp_remote_get(
				$url,
				array(
					'timeout' => 10,
					'headers' => array( 'Accept' => 'application/json' ),
				)
			);
			if ( ! is_wp_error( $resp ) ) {
				$code = (int) wp_remote_retrieve_response_code( $resp );
				if ( $code >= 200 && $code < 300 ) {
					$body = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
					if ( is_array( $body ) && ! empty( $body['slot'] ) ) {
						return (string) $body['slot'];
					}
				}
			}
		}
		return wi_mail_pulse_global_slot_utc();
	}
}

if ( ! function_exists( 'wi_mail_pulse_poll_global_tick' ) ) {

	/**
	 * Poll global minute slot; run pulse when slot changes.
	 *
	 * @return bool True when pulse ran.
	 */
	function wi_mail_pulse_poll_global_tick() {
		$slot = wi_mail_pulse_fetch_global_slot();
		if ( '' === $slot ) {
			return false;
		}
		$prev = get_transient( 'wi_mail_global_tick_slot' );
		set_transient( 'wi_mail_global_tick_slot', $slot, 120 );
		if ( false === $prev ) {
			$last = get_option( 'wi_mail_impulse_last', array() );
			$age  = ( is_array( $last ) && ! empty( $last['ts'] ) ) ? ( time() - (int) $last['ts'] ) : 99999;
			if ( $age > 300 ) {
				wi_mail_pulse_run( 'global_tick' );
				return true;
			}
			return false;
		}
		if ( $prev !== $slot ) {
			wi_mail_pulse_run( 'global_tick' );
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_mail_pulse_self_schedule_needed' ) ) {

	/**
	 * @return bool
	 */
	function wi_mail_pulse_self_schedule_needed() {
		if ( ! function_exists( 'wi_mail_cron_trigger_snapshot' ) || ! function_exists( 'wi_mail_cron_self_schedule_needed_for_snap' ) ) {
			return true;
		}
		$snap = wi_mail_cron_trigger_snapshot();
		return wi_mail_cron_self_schedule_needed_for_snap( $snap );
	}
}

if ( ! function_exists( 'wi_mail_pulse_sync_self_schedule' ) ) {

	/**
	 * Schedule or clear WP-Cron self-pulse (~1 min).
	 *
	 * @return void
	 */
	function wi_mail_pulse_sync_self_schedule() {
		$hook = 'wi_mail_self_pulse_hook';
		if ( ! wi_mail_pulse_self_schedule_needed() ) {
			while ( $ts = wp_next_scheduled( $hook ) ) {
				wp_unschedule_event( $ts, $hook );
			}
			return;
		}
		if ( ! wp_next_scheduled( $hook ) ) {
			wp_schedule_event( time() + 60, 'wi_every_minute', $hook );
		}
	}
}

add_filter(
	'cron_schedules',
	function ( $schedules ) {
		if ( ! isset( $schedules['wi_every_minute'] ) ) {
			$schedules['wi_every_minute'] = array(
				'interval' => 60,
				'display'  => __( 'Every minute (WI mail pulse)', 'webinar-ignition' ),
			);
		}
		return $schedules;
	}
);

add_action(
	'wi_mail_self_pulse_hook',
	function () {
		if ( wi_mail_pulse_poll_global_tick() ) {
			return;
		}
		if ( wi_mail_pulse_self_schedule_needed() ) {
			wi_mail_pulse_run( 'self_cron' );
		}
	}
);

add_action( 'init', 'wi_mail_pulse_sync_self_schedule', 25 );

if ( ! function_exists( 'wi_mail_cron_sync_main_hook_schedule' ) ) {

	/**
	 * Reschedule webinarignition_cron_hook to 1-minute when WI or external driver is active.
	 *
	 * @return void
	 */
	function wi_mail_cron_sync_main_hook_schedule() {
		if ( ! function_exists( 'wi_mail_cron_use_one_minute_schedule' ) || ! wi_mail_cron_use_one_minute_schedule() ) {
			return;
		}
		if ( ! function_exists( 'wp_next_scheduled' ) || ! function_exists( 'wp_schedule_event' ) ) {
			return;
		}
		$hook = 'webinarignition_cron_hook';
		$want = 'wi_every_minute';
		$flag = get_option( 'wi_mail_cron_hook_1min', '' );
		if ( 'yes' === $flag && wp_next_scheduled( $hook ) ) {
			return;
		}
		while ( $ts = wp_next_scheduled( $hook ) ) {
			wp_unschedule_event( $ts, $hook );
		}
		wp_schedule_event( time() + 60, $want, $hook );
		update_option( 'wi_mail_cron_hook_1min', 'yes', false );
		if ( function_exists( 'wi_mail_cron_nudge_pulse' ) ) {
			wi_mail_cron_nudge_pulse();
		}
	}
}
add_action( 'init', 'wi_mail_cron_sync_main_hook_schedule', 24 );

if ( ! function_exists( 'wi_mail_cron_nudge_pulse' ) ) {

	/**
	 * Run WI mail pulse once (after enable/reschedule).
	 *
	 * @return void
	 */
	function wi_mail_cron_nudge_pulse() {
		if ( function_exists( 'wi_mail_pulse_run' ) ) {
			wi_mail_pulse_run( 'heartbeat', array( 'force' => true ) );
		}
	}
}

if ( ! function_exists( 'wi_mail_cron_bootstrap_driver' ) ) {

	/**
	 * Default driver WI 1-min cron on first run after update.
	 *
	 * @return void
	 */
	function wi_mail_cron_bootstrap_driver() {
		if ( false === get_option( 'wi_mail_cron_driver', false ) ) {
			update_option( 'wi_mail_cron_driver', 'auto', false );
		}
		if ( function_exists( 'wi_mail_cron_sync_driver_state' ) ) {
			wi_mail_cron_sync_driver_state();
			return;
		}
		if ( function_exists( 'wi_mail_cron_ensure_default_pulse' ) ) {
			wi_mail_cron_ensure_default_pulse();
		}
	}
}
add_action( 'init', 'wi_mail_cron_bootstrap_driver', 23 );

if ( ! function_exists( 'wi_mail_pulse_init_slot_check' ) ) {

	/**
	 * On any request: sync slot + nudge WP-Cron when self-pulse is active (low-traffic hosts).
	 *
	 * @return void
	 */
	function wi_mail_pulse_init_slot_check() {
		if ( ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		if ( ! wi_mail_pulse_self_schedule_needed() ) {
			return;
		}
		if ( get_transient( 'wi_mail_init_tick_lock' ) ) {
			return;
		}
		set_transient( 'wi_mail_init_tick_lock', 1, 60 );
		wi_mail_pulse_poll_global_tick();
		$next = wp_next_scheduled( 'wi_mail_self_pulse_hook' );
		if ( $next && $next <= time() && function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
	}
}
add_action( 'init', 'wi_mail_pulse_init_slot_check', 26 );

if ( ! function_exists( 'wi_mail_pulse_shutdown_wake' ) ) {

	/**
	 * After requests: spawn WP-Cron when WI impulse is stale (WordPress low-traffic pattern).
	 *
	 * @return void
	 */
	function wi_mail_pulse_shutdown_wake() {
		if ( ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		if ( ! wi_mail_pulse_self_schedule_needed() ) {
			return;
		}
		$last = get_option( 'wi_mail_impulse_last', array() );
		$age  = ( is_array( $last ) && ! empty( $last['ts'] ) ) ? ( time() - (int) $last['ts'] ) : 99999;
		if ( $age < 90 ) {
			return;
		}
		if ( function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
	}
}
add_action( 'shutdown', 'wi_mail_pulse_shutdown_wake', 999 );

add_action(
	'webinarignition_cron_hook',
	function () {
		if ( function_exists( 'wi_mail_pulse_record_source' ) ) {
			wi_mail_pulse_record_source( 'server_cron' );
		}
		wi_mail_pulse_sync_self_schedule();
	},
	999
);

if ( ! function_exists( 'wi_mail_pulse_server_cron_stable' ) ) {

	/**
	 * True when server cron recently ran with a tight gap (skip traffic heartbeat).
	 *
	 * @return bool
	 */
	function wi_mail_pulse_server_cron_stable() {
		$last = get_option( 'wi_mail_cron_last_run', array() );
		if ( ! is_array( $last ) || empty( $last['ts'] ) ) {
			return false;
		}
		$limits  = function_exists( 'wi_mail_cron_stability_limits' )
			? wi_mail_cron_stability_limits()
			: array(
				'max_age' => 450,
				'max_gap' => 405,
			);
		$age_sec = time() - (int) $last['ts'];
		if ( $age_sec > (int) $limits['max_age'] ) {
			return false;
		}
		$gap_sec = isset( $last['gap_sec'] ) && null !== $last['gap_sec'] ? (int) $last['gap_sec'] : null;
		if ( null !== $gap_sec && $gap_sec > (int) $limits['max_gap'] ) {
			return false;
		}
		if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
			$impulse = get_option( 'wi_mail_impulse_last', array() );
			$source  = ( is_array( $impulse ) && ! empty( $impulse['source'] ) ) ? (string) $impulse['source'] : '';
			if ( 'traffic' === $source ) {
				return false;
			}
			if ( 'server_cron' === $source ) {
				return true;
			}
			$snap = get_option( 'wi_mail_cron_stability_snapshot', array() );
			if ( is_array( $snap ) && ! empty( $snap['verify_ok_at'] ) && ( time() - (int) $snap['verify_ok_at'] ) < 86400 ) {
				return true;
			}
		}
		if ( null !== $gap_sec && $gap_sec <= (int) $limits['max_gap'] ) {
			return true;
		}
		return $age_sec <= (int) $limits['max_age'];
	}
}

add_filter(
	'wi_mail_heartbeat_enabled',
	function ( $enabled ) {
		if ( ! $enabled ) {
			return false;
		}
		if ( wi_mail_pulse_server_cron_stable() ) {
			return false;
		}
		return $enabled;
	},
	20
);

if ( ! function_exists( 'wi_rest_mail_pulse_permission' ) ) {

	/**
	 * REST permission: manage_options (Application Password Basic auth ok).
	 *
	 * @return bool
	 */
	function wi_rest_mail_pulse_permission() {
		return current_user_can( 'manage_options' );
	}
}

if ( ! function_exists( 'wi_rest_mail_pulse_callback' ) ) {

	/**
	 * REST GET wi/v1/mail-pulse
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	function wi_rest_mail_pulse_callback( $request ) {
		$dry = rest_sanitize_boolean( $request->get_param( 'dry' ) );
		if ( $dry ) {
			$payload = wi_mail_pulse_run( 'rest', array( 'dry' => true ) );
			return new WP_REST_Response( $payload, 200 );
		}

		$run = wi_mail_pulse_run( 'rest' );
		if ( 'locked' === $run['skipped'] ) {
			return new WP_REST_Response(
				array(
					'ok'       => false,
					'skipped'  => 'locked',
					'ran_cron' => false,
					'ran_as'   => false,
					'last_run' => get_option( 'wi_mail_cron_last_run', array() ),
					'version'  => defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '',
				),
				409
			);
		}

		return new WP_REST_Response(
			array(
				'ok'       => ! empty( $run['ok'] ),
				'skipped'  => isset( $run['skipped'] ) ? (string) $run['skipped'] : '',
				'ran_cron' => ! empty( $run['ran_cron'] ),
				'ran_as'   => ! empty( $run['ran_as'] ),
				'last_run' => get_option( 'wi_mail_cron_last_run', array() ),
				'version'  => defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '',
			),
			200
		);
	}
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'wi/v1',
			'/mail-pulse',
			array(
				'methods'             => 'GET',
				'callback'            => 'wi_rest_mail_pulse_callback',
				'permission_callback' => 'wi_rest_mail_pulse_permission',
				'args'                => array(
					'dry' => array(
						'type'              => 'boolean',
						'default'           => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			)
		);
	}
);
