<?php
/**
 * Site-wide WI mail throughput profile (Phase 2b/2d).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const WI_MAIL_THROUGHPUT_OPTION = 'wi_mail_throughput_profile';

if ( ! function_exists( 'wi_mail_throughput_get_profile' ) ) {

	/**
	 * @return array<string,mixed>
	 */
	function wi_mail_throughput_get_profile() {
		$raw = get_option( WI_MAIL_THROUGHPUT_OPTION, array() );
		return is_array( $raw ) ? $raw : array();
	}
}

if ( ! function_exists( 'wi_mail_throughput_tier_config' ) ) {

	/**
	 * @param string $tier conservative|standard|bulk.
	 * @return array{batch_size:int,gap_sec:int,due_per_cron:int,max_per_pulse:int}
	 */
	function wi_mail_throughput_tier_config( $tier ) {
		$tier = sanitize_key( (string) $tier );
		if ( 'bulk' === $tier ) {
			return array(
				'batch_size'    => 400,
				'gap_sec'       => 15,
				'due_per_cron'  => 5,
				'max_per_pulse' => 50,
			);
		}
		if ( 'conservative' === $tier ) {
			return array(
				'batch_size'    => 100,
				'gap_sec'       => 60,
				'due_per_cron'  => 2,
				'max_per_pulse' => 20,
			);
		}
		return array(
			'batch_size'    => 200,
			'gap_sec'       => 30,
			'due_per_cron'  => 3,
			'max_per_pulse' => 35,
		);
	}
}

if ( ! function_exists( 'wi_mail_throughput_store_profile' ) ) {

	/**
	 * @param string               $tier        Tier slug.
	 * @param array<string,mixed> $measurement Ladder stats.
	 * @return array<string,mixed>
	 */
	function wi_mail_throughput_store_profile( $tier, $measurement = array() ) {
		$cfg = wi_mail_throughput_tier_config( $tier );
		$fp  = function_exists( 'wi_preflight_mail_fingerprint' ) ? wi_preflight_mail_fingerprint() : '';
		$payload = array_merge(
			$cfg,
			array(
				'tier'         => sanitize_key( (string) $tier ),
				'fingerprint'  => $fp,
				'measured_at'  => time(),
				'measurement'  => is_array( $measurement ) ? $measurement : array(),
			)
		);
		update_option( WI_MAIL_THROUGHPUT_OPTION, $payload, false );
		return $payload;
	}
}

if ( ! function_exists( 'wi_mail_throughput_run_ladder' ) ) {

	/**
	 * Burst ladder 1→5 on Readiness refresh (site-wide, same SMTP path as speed test).
	 *
	 * @param bool $force Only runs when true (Refresh click).
	 * @return array<string,mixed>|null
	 */
	function wi_mail_throughput_run_ladder( $force = false ) {
		if ( ! $force ) {
			return null;
		}
		if ( ! function_exists( 'wi_preflight_benchmark_recipient_email' ) || ! function_exists( 'wi_preflight_mail_fingerprint' ) ) {
			return null;
		}

		$fp_now = wi_preflight_mail_fingerprint();
		$existing = wi_mail_throughput_get_profile();
		if ( ! empty( $existing['fingerprint'] ) && (string) $existing['fingerprint'] === $fp_now && ! empty( $existing['measured_at'] ) ) {
			return $existing;
		}

		$to      = wi_preflight_benchmark_recipient_email();
		$headers = function_exists( 'wi_mail_default_headers' ) ? wi_mail_default_headers() : array( 'Content-Type: text/plain; charset=UTF-8' );
		$burst   = 5;
		$ok      = 0;
		$elapsed = 0.0;

		for ( $i = 1; $i <= $burst; $i++ ) {
			$start = microtime( true );
			$sent  = wp_mail(
				$to,
				'[WI Throughput] Burst ' . $i . '/' . $burst . ' — ' . gmdate( 'Y-m-d H:i:s' ),
				__( 'Automated WebinarIgnition throughput probe. Safe to ignore.', 'webinar-ignition' ),
				$headers
			);
			$step = microtime( true ) - $start;
			$elapsed += $step;
			if ( ! $sent || $step > 8.0 ) {
				break;
			}
			$ok++;
		}

		$avg = $ok > 0 ? ( $elapsed / $ok ) : 999.0;
		if ( $ok < 3 || $avg > 4.0 ) {
			$tier = 'conservative';
		} elseif ( $ok >= 5 && $avg <= 1.5 ) {
			$tier = 'bulk';
		} else {
			$tier = 'standard';
		}

		return wi_mail_throughput_store_profile(
			$tier,
			array(
				'burst_ok'    => $ok,
				'burst_total' => $burst,
				'avg_sec'     => round( $avg, 3 ),
			)
		);
	}
}

if ( ! function_exists( 'wi_mail_throughput_active_tier' ) ) {

	/**
	 * @return string
	 */
	function wi_mail_throughput_active_tier() {
		$p = wi_mail_throughput_get_profile();
		if ( empty( $p['tier'] ) ) {
			return 'standard';
		}
		$fp = function_exists( 'wi_preflight_mail_fingerprint' ) ? wi_preflight_mail_fingerprint() : '';
		if ( $fp && ! empty( $p['fingerprint'] ) && (string) $p['fingerprint'] !== $fp ) {
			return 'standard';
		}
		return sanitize_key( (string) $p['tier'] );
	}
}

if ( ! function_exists( 'wi_mail_throughput_apply_batch_filters' ) ) {

	/**
	 * Hook batch size/gap/due limits from stored tier.
	 *
	 * @return void
	 */
	function wi_mail_throughput_apply_batch_filters() {
		add_filter(
			'wi_mail_batch_size',
			function ( $size ) {
				$cfg = wi_mail_throughput_tier_config( wi_mail_throughput_active_tier() );
				return max( 1, (int) $cfg['batch_size'] );
			},
			20
		);
		add_filter(
			'wi_mail_batch_gap_seconds',
			function ( $gap, $app_id, $num ) {
				unset( $app_id, $num );
				$cfg = wi_mail_throughput_tier_config( wi_mail_throughput_active_tier() );
				return max( 5, (int) $cfg['gap_sec'] );
			},
			20,
			3
		);
		add_filter(
			'wi_mail_batch_due_per_cron',
			function ( $limit ) {
				$cfg = wi_mail_throughput_tier_config( wi_mail_throughput_active_tier() );
				return max( 1, (int) $cfg['due_per_cron'] );
			},
			20
		);
	}
}
wi_mail_throughput_apply_batch_filters();

if ( ! function_exists( 'wi_mail_site_send_budget_per_pulse' ) ) {

	/**
	 * Max WI batch steps per mail pulse (Phase 2d — shared queue fairness).
	 *
	 * @return int
	 */
	function wi_mail_site_send_budget_per_pulse() {
		$cfg = wi_mail_throughput_tier_config( wi_mail_throughput_active_tier() );
		return max( 1, (int) apply_filters( 'wi_mail_site_send_budget_per_pulse', (int) $cfg['max_per_pulse'] ) );
	}
}

if ( ! function_exists( 'wi_mail_preflight_upcoming_load_stats' ) ) {

	/**
	 * Aggregate queued WI reminder slots in next 24h (site-wide).
	 *
	 * @return array{live_webinars:int,queued_slots:int,label:string}
	 */
	function wi_mail_preflight_upcoming_load_stats() {
		global $wpdb;

		$live_webinars = 0;
		$queued_slots  = 0;
		$now           = time();
		$end           = $now + DAY_IN_SECONDS;
		$table         = $wpdb->prefix . 'webinarignition';
		$ids           = $wpdb->get_col( "SELECT ID FROM `{$table}`" );

		if ( empty( $ids ) || ! class_exists( 'WebinarignitionManager' ) ) {
			return array(
				'live_webinars' => 0,
				'queued_slots'  => 0,
				'label'         => __( 'No WI campaigns found.', 'webinar-ignition' ),
			);
		}

		foreach ( $ids as $id ) {
			$data = WebinarignitionManager::webinarignition_get_webinar_data( (int) $id );
			if ( ! is_object( $data ) ) {
				continue;
			}
			$had_slot = false;
			for ( $num = 1; $num <= 5; $num++ ) {
				$status = isset( $data->{"email_notiff_status_{$num}"} ) ? (string) $data->{"email_notiff_status_{$num}"} : '';
				if ( 'queued' !== $status && 'failed' !== $status ) {
					continue;
				}
				if ( ! function_exists( 'wi_mail_notif_dispatch_params' ) ) {
					continue;
				}
				$params = wi_mail_notif_dispatch_params( $data, $num );
				if ( ! is_array( $params ) || empty( $params['notif_ts'] ) ) {
					continue;
				}
				$ts = (int) $params['notif_ts'];
				if ( $ts >= $now && $ts <= $end ) {
					$queued_slots++;
					$had_slot = true;
				}
			}
			if ( $had_slot ) {
				$live_webinars++;
			}
		}

		if ( $queued_slots < 1 ) {
			$label = __( 'No WI reminder slots queued in the next 24 hours.', 'webinar-ignition' );
		} else {
			$label = sprintf(
				/* translators: 1: webinar count, 2: slot count */
				__( '%1$d webinars with %2$d queued WI reminder slots in the next 24 hours.', 'webinar-ignition' ),
				$live_webinars,
				$queued_slots
			);
		}

		return array(
			'live_webinars' => $live_webinars,
			'queued_slots'  => $queued_slots,
			'label'         => $label,
		);
	}
}

if ( ! function_exists( 'wi_preflight_item_mail_throughput_tier' ) ) {

	/**
	 * Preflight row: measured WI throughput tier.
	 *
	 * @return array<string,string>
	 */
	function wi_preflight_item_mail_throughput_tier() {
		$p    = wi_mail_throughput_get_profile();
		$tier = wi_mail_throughput_active_tier();
		$hint = __( 'Measured from WI test bursts on your mail path. Other plugins (Groundhog, WooCommerce) are not counted but may share SMTP limits.', 'webinar-ignition' );
		$hint_span = ' <span class="wi-preflight-info-tip" title="' . esc_attr( $hint ) . '" style="cursor:help;opacity:0.75;">ℹ</span>';

		if ( empty( $p['measured_at'] ) ) {
			$message = __( 'WI throughput tier not measured — click Refresh to run the burst probe.', 'webinar-ignition' );
			return array(
				'key'          => 'mail_throughput_tier',
				'status'       => 'yellow',
				'message'      => $message,
				'message_html' => esc_html( $message ) . $hint_span,
				'value'        => 'unknown',
			);
		}

		$cfg = wi_mail_throughput_tier_config( $tier );
		$msg = sprintf(
			/* translators: 1: tier name, 2: batch size, 3: gap seconds */
			__( 'WI throughput tier: %1$s (batch %2$d, gap %3$ds).', 'webinar-ignition' ),
			$tier,
			(int) $cfg['batch_size'],
			(int) $cfg['gap_sec']
		);

		return array(
			'key'          => 'mail_throughput_tier',
			'status'       => 'green',
			'message'      => $msg,
			'message_html' => esc_html( $msg ) . $hint_span,
			'value'        => $tier,
		);
	}
}

if ( ! function_exists( 'wi_preflight_item_upcoming_wi_mail_load' ) ) {

	/**
	 * Preflight row: upcoming WI reminder load (site-wide aggregate).
	 *
	 * @return array<string,string>
	 */
	function wi_preflight_item_upcoming_wi_mail_load() {
		$stats = wi_mail_preflight_upcoming_load_stats();
		$hint  = __( 'Counts WebinarIgnition reminder slots only — not total participant emails.', 'webinar-ignition' );
		$hint_span = ' <span class="wi-preflight-info-tip" title="' . esc_attr( $hint ) . '" style="cursor:help;opacity:0.75;">ℹ</span>';

		$message = (string) $stats['label'];
		$queued  = (int) $stats['queued_slots'];
		return array(
			'key'          => 'mail_upcoming_load',
			'status'       => 'green',
			'message'      => $message,
			'message_html' => esc_html( $message ) . $hint_span,
			'value'        => (string) $queued,
			'grayed'       => $queued <= 0,
		);
	}
}
