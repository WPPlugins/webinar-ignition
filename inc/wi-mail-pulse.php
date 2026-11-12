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

		if ( function_exists( 'wi_mail_pulse_record_source' ) && 'nudge' !== (string) $context ) {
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
		} elseif ( in_array( $source, array( 'self_cron', 'global_tick' ), true ) ) {
			$gaps['wi'] = $gap;
		}
		update_option( 'wi_mail_cron_trigger_gaps', $gaps, false );
		if ( in_array( $source, array( 'server_cron', 'self_cron', 'global_tick' ), true ) ) {
			update_option(
				'wi_mail_impulse_last_timer',
				array(
					'ts'     => time(),
					'source' => $source,
				),
				false
			);
		}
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
			// LOG-2: two callers (self-pulse cron + init hook) otherwise fetch the same slot
			// ~1s apart. Reuse the answer inside the same UTC minute (max 30s old) so a page
			// build never pays for a second blocking request; a new minute always refetches.
			$now_minute = wi_mail_pulse_global_slot_utc();
			$cached     = get_transient( 'wi_mail_global_tick_fetch' );
			if ( is_array( $cached ) && isset( $cached['minute'], $cached['ts'] )
				&& $cached['minute'] === $now_minute
				&& ( time() - (int) $cached['ts'] ) < 30 ) {
				$cached_slot = isset( $cached['slot'] ) ? (string) $cached['slot'] : '';
				return ( '' !== $cached_slot ) ? $cached_slot : wi_mail_pulse_global_slot_utc();
			}
			$url  = trailingslashit( wi_node_get_base_url() ) . 'v1/global-tick';
			$resp = wp_remote_get(
				$url,
				array(
					'timeout' => 3,
					'headers' => array( 'Accept' => 'application/json' ),
				)
			);
			$slot = '';
			if ( ! is_wp_error( $resp ) ) {
				$code = (int) wp_remote_retrieve_response_code( $resp );
				if ( $code >= 200 && $code < 300 ) {
					$body = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
					if ( is_array( $body ) && ! empty( $body['slot'] ) ) {
						$slot = (string) $body['slot'];
					}
				}
			}
			// Empty slot is cached too: a silent relay must not stall the next page build again.
			set_transient(
				'wi_mail_global_tick_fetch',
				array(
					'minute' => $now_minute,
					'slot'   => $slot,
					'ts'     => time(),
				),
				120
			);
			if ( '' !== $slot ) {
				return $slot;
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
				'display'  => 'Every minute (WI mail pulse)',
			);
		}
		return $schedules;
	}
);

add_action(
	'wi_mail_self_pulse_hook',
	function () {
		if ( wi_mail_pulse_poll_global_tick() ) {
			if ( function_exists( 'wi_mail_pulse_chain_cron_wake' ) ) {
				wi_mail_pulse_chain_cron_wake();
			}
			return;
		}
		if ( wi_mail_pulse_self_schedule_needed() ) {
			wi_mail_pulse_run( 'self_cron' );
			if ( function_exists( 'wi_mail_pulse_chain_cron_wake' ) ) {
				wi_mail_pulse_chain_cron_wake();
			}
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
			wi_mail_pulse_run( 'nudge', array( 'force' => true ) );
		}
	}
}

if ( ! function_exists( 'wi_mail_pulse_chain_cron_wake' ) ) {

	/**
	 * Chain the next WP-Cron wake (zero-traffic sites with DISABLE_WP_CRON).
	 *
	 * @return void
	 */
	function wi_mail_pulse_chain_cron_wake() {
		if ( ! wi_mail_pulse_self_schedule_needed() ) {
			return;
		}
		if ( ! function_exists( 'spawn_cron' ) ) {
			return;
		}
		if ( get_transient( 'wi_mail_cron_chain_wake_lock' ) ) {
			return;
		}
		set_transient( 'wi_mail_cron_chain_wake_lock', 1, 45 );
		spawn_cron();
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

if ( ! function_exists( 'wi_mail_pulse_shutdown_memory_tight' ) ) {

	/**
	 * True when the PHP memory limit is nearly exhausted.
	 *
	 * A 'shutdown' hook runs after the visitor's page is already built. If memory is almost
	 * gone, any further cache/transient work risks the "Allowed memory size exhausted" fatal
	 * that replaces an otherwise fine response with a white error screen (seen on Cloudways
	 * 2026-10-03/04 on the WI dashboard). In that situation the pulse is simply skipped: the
	 * next request retries it, so nothing is lost — but the visitor keeps their page.
	 *
	 * @return bool
	 */
	function wi_mail_pulse_shutdown_memory_tight() {
		$limit = ini_get( 'memory_limit' );
		$limit_bytes = 0;
		if ( $limit && -1 !== (int) $limit ) {
			$limit_bytes = (int) $limit;
			switch ( strtolower( substr( trim( (string) $limit ), -1 ) ) ) {
				case 'g':
					$limit_bytes *= 1024 * 1024 * 1024;
					break;
				case 'm':
					$limit_bytes *= 1024 * 1024;
					break;
				case 'k':
					$limit_bytes *= 1024;
					break;
			}
		}
		// Wenn PHP unbegrenzt meldet (z. B. unter WP-CLI), zaehlt das WordPress-Kontingent.
		if ( $limit_bytes <= 0 && defined( 'WP_MEMORY_LIMIT' ) && function_exists( 'wp_convert_hr_to_bytes' ) ) {
			$limit_bytes = (int) wp_convert_hr_to_bytes( WP_MEMORY_LIMIT );
		}
		if ( $limit_bytes <= 0 ) {
			return false; // Unlimited.
		}
		return memory_get_usage( true ) >= (int) ( $limit_bytes * 0.8 );
	}
}

if ( ! function_exists( 'wi_mail_pulse_shutdown_safe' ) ) {

	/**
	 * Run a shutdown-time pulse callback without ever letting it fatal the response.
	 *
	 * Two independent hazards are handled here, because both broke real requests:
	 * 1. Memory: a shutdown hook must not push PHP over the limit (white error screen).
	 * 2. Exceptions/Errors: PHP 8.4 turns the Redis drop-in's "clone of an uncloneable
	 *    object" into a fatal Error that bubbles through wp_cache_get()/get_transient().
	 *    Catching Throwable keeps a cache backend glitch from reaching the visitor.
	 *
	 * @param callable $cb Callback to run.
	 * @return void
	 */
	function wi_mail_pulse_shutdown_safe( $cb ) {
		if ( wi_mail_pulse_shutdown_memory_tight() ) {
			return;
		}
		try {
			call_user_func( $cb );
		} catch ( \Throwable $e ) {
			if ( function_exists( 'error_log' ) ) {
				error_log( 'WI mail pulse shutdown skipped: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		}
	}
}

if ( ! function_exists( 'wi_mail_pulse_finish_response_early' ) ) {

	/**
	 * End the visitor's HTTP connection before WI does any background mail-pulse work on
	 * 'shutdown', on hosts that support it (PHP-FPM/fastcgi, or LiteSpeed's own call). This is what
	 * actually makes moving work from 'init'/'admin_init' to 'shutdown' free for the visitor instead
	 * of merely later: the browser already has its response while this function keeps running
	 * server-side.
	 *
	 * LiteSpeed does NOT provide fastcgi_finish_request(), it provides litespeed_finish_request()
	 * (measured 2026-11-02 on lightnode: PHP_SAPI = litespeed, fastcgi_finish_request = no,
	 * litespeed_finish_request = yes). Without this branch the early finish was a silent no-op there
	 * and every uncached visit waited on the relay call (0.88 s page, 5.92 s delivery).
	 *
	 * No-op on hosts without either function: 'shutdown' still runs after WordPress finished
	 * building the page, so it is never worse than running the same work earlier.
	 *
	 * @return void
	 */
	function wi_mail_pulse_finish_response_early() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		if ( function_exists( 'session_id' ) && session_id() ) {
			session_write_close();
		}
		if ( 'cli' === PHP_SAPI ) {
			return;
		}
		if ( function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
			return;
		}
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		}
	}
}

if ( ! function_exists( 'wi_mail_pulse_init_slot_check' ) ) {

	/**
	 * On any request: sync slot + nudge WP-Cron when self-pulse is active (low-traffic hosts).
	 *
	 * Runs on 'shutdown', not 'init': this can make a blocking wp_remote_get() call to the Node
	 * global-tick relay (see wi_mail_pulse_fetch_global_slot(), 3s timeout). On 'init' that request
	 * sits in front of every page WordPress still has to build — including a registration submit
	 * via admin-ajax.php. On 'shutdown' the response has already been produced (and, where the
	 * host supports it, already sent — see wi_mail_pulse_finish_response_early()), so the same
	 * fallback trigger keeps working without a visitor ever waiting on it.
	 *
	 * @return void
	 */
	function wi_mail_pulse_init_slot_check() {
		wi_mail_pulse_shutdown_safe( 'wi_mail_pulse_init_slot_check_body' );
	}
}

if ( ! function_exists( 'wi_mail_pulse_init_slot_check_body' ) ) {

	/**
	 * Body of the shutdown slot check (see wi_mail_pulse_init_slot_check()).
	 *
	 * @return void
	 */
	function wi_mail_pulse_init_slot_check_body() {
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
		wi_mail_pulse_finish_response_early();
		wi_mail_pulse_poll_global_tick();
		$next = wp_next_scheduled( 'wi_mail_self_pulse_hook' );
		if ( $next && $next <= time() && function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
	}
}
add_action( 'shutdown', 'wi_mail_pulse_init_slot_check', 10 );

if ( ! function_exists( 'wi_mail_pulse_shutdown_wake' ) ) {

	/**
	 * After requests: spawn WP-Cron when WI impulse is stale (WordPress low-traffic pattern).
	 *
	 * @return void
	 */
	function wi_mail_pulse_shutdown_wake() {
		wi_mail_pulse_shutdown_safe( 'wi_mail_pulse_shutdown_wake_body' );
	}
}

if ( ! function_exists( 'wi_mail_pulse_shutdown_wake_body' ) ) {

	/**
	 * Body of the shutdown wake (see wi_mail_pulse_shutdown_wake()).
	 *
	 * @return void
	 */
	function wi_mail_pulse_shutdown_wake_body() {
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
		// shutdown also fires on requests that died before wp-includes constants were defined:
		// spawn_cron() then fatals on WP_CRON_LOCK_TIMEOUT and the visitor gets a 500.
		if ( function_exists( 'spawn_cron' ) && defined( 'WP_CRON_LOCK_TIMEOUT' ) ) {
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
	 * Nur ein ECHTER 1-Minuten-Host-Cron darf den WI-Puls abschalten. Die Grenze kommt aus
	 * derselben Messung wie wi_mail_cron_external_runs_every_minute(): <= 150 s gilt als
	 * "laeuft etwa jede Minute". Ein 6-Minuten-Cron (360 s) ist KEIN Ersatz fuer den
	 * Minutentakt und darf das 1-Minuten-Sicherheitsnetz nicht abschalten. Vorher hing diese
	 * Entscheidung an wi_mail_cron_stability_limits(): steht dort expected auf 300 (statt 60),
	 * las die Funktion einen 6-Minuten-Cron als "stabil". Ob das den IIS-Build blockierte,
	 * wurde widerlegt (der Blocker war der nicht speicherbare Build-Zustand, siehe
	 * inc/wi-ai-build-async.php) — die Angleichung bleibt trotzdem richtig: eine Entscheidung
	 * ueber das Abschalten des Minutenpulses darf nicht von einer anderen Frist abhaengen.
	 *
	 * @return bool
	 */
	function wi_mail_pulse_server_cron_stable() {
		if ( ! function_exists( 'wi_mail_cron_host_gap_sec' ) ) {
			return false;
		}
		$host_gap = wi_mail_cron_host_gap_sec();
		if ( null === $host_gap ) {
			return false;
		}
		$one_min_max = (int) apply_filters( 'wi_mail_cron_external_one_min_max_gap_sec', 150 );
		if ( $host_gap > $one_min_max ) {
			return false;
		}
		$last = get_option( 'wi_mail_cron_last_run', array() );
		if ( ! is_array( $last ) || empty( $last['ts'] ) ) {
			return false;
		}
		// Frisch heisst hier ebenfalls ~1 Minute (nicht die grosszuegige Mail-Limit-Frist).
		if ( ( time() - (int) $last['ts'] ) > $one_min_max ) {
			return false;
		}
		$timer = get_option( 'wi_mail_impulse_last_timer', array() );
		$source = ( is_array( $timer ) && ! empty( $timer['source'] ) ) ? (string) $timer['source'] : '';
		if ( 'server_cron' === $source ) {
			return true;
		}
		$snap = get_option( 'wi_mail_cron_stability_snapshot', array() );
		if ( is_array( $snap ) && ! empty( $snap['verify_ok_at'] ) && ( time() - (int) $snap['verify_ok_at'] ) < 86400 ) {
			return true;
		}
		return false;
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
