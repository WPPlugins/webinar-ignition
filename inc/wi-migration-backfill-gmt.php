<?php
/**
 * WebinarIgnition — Backfill migration for webinar_event_start_gmt.
 *
 * Iterates all live webinar campaigns that are missing the canonical UTC
 * field (webinar_event_start_gmt) and populates it from the legacy
 * webinar_date + webinar_start_time + webinar_timezone values via the
 * WiEventSchedule kernel.
 *
 * This migration is idempotent: campaigns that already have the field are
 * skipped, so it is safe to run multiple times.
 *
 * Triggered automatically on admin_init once per install (flag-guarded).
 * Results are logged in the WP option 'webinarignition_backfill_gmt_log'.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_backfill_event_start_gmt' ) ) {
	/**
	 * Backfill webinar_event_start_gmt for all live campaigns that lack it.
	 *
	 * @param bool $dry_run  When true, only counts without writing.
	 * @return array{processed:int,skipped:int,failed:int,already_set:int}
	 */
	function wi_backfill_event_start_gmt( $dry_run = false ) {
		if ( ! class_exists( 'WiEventSchedule' ) ) {
			return array(
				'processed'   => 0,
				'skipped'     => 0,
				'failed'      => 0,
				'already_set' => 0,
				'error'       => 'WiEventSchedule class not loaded',
			);
		}

		global $wpdb;

		$option_names = $wpdb->get_col(
			"SELECT option_name FROM {$wpdb->options}
			 WHERE option_name LIKE 'webinarignition_campaign_%'
			 ORDER BY option_name ASC"
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$processed   = 0;
		$skipped     = 0;
		$failed      = 0;
		$already_set = 0;
		$log_entries = array();

		foreach ( $option_names as $option_name ) {
			$webinar = get_option( $option_name );

			if ( ! is_object( $webinar ) ) {
				++$skipped;
				continue;
			}

			// Skip evergreen — no single start GMT.
			if ( isset( $webinar->webinar_date ) && webinarignition_is_auto( $webinar ) ) {
				++$skipped;
				continue;
			}

			// Already set.
			if ( ! empty( $webinar->webinar_event_start_gmt ) ) {
				++$already_set;
				continue;
			}

			// Need both legacy fields to compute GMT.
			if ( empty( $webinar->webinar_date ) || empty( $webinar->webinar_start_time ) ) {
				++$skipped;
				$log_entries[] = $option_name . ': missing webinar_date or webinar_start_time - skipped';
				continue;
			}

			$tz     = isset( $webinar->webinar_timezone ) ? $webinar->webinar_timezone : '';
			$dur    = isset( $webinar->webinar_start_duration ) ? (int) $webinar->webinar_start_duration : 60;
			$result = WiEventSchedule::prepare_live_event(
				$webinar->webinar_date,
				$webinar->webinar_start_time,
				$tz,
				$dur
			);

			if ( ! is_array( $result ) || empty( $result['webinar_event_start_gmt'] ) ) {
				++$failed;
				$log_entries[] = $option_name . ': could not compute GMT from '
					. $webinar->webinar_date . ' ' . $webinar->webinar_start_time . ' ' . $tz;
				continue;
			}

			if ( ! $dry_run ) {
				$webinar->webinar_event_start_gmt = $result['webinar_event_start_gmt'];
				$webinar->webinar_timezone        = $result['webinar_timezone'];
				update_option( $option_name, $webinar );
			}

			++$processed;
			$log_entries[] = $option_name . ': '
				. $webinar->webinar_date . ' ' . $webinar->webinar_start_time . ' ' . $tz
				. ' -> ' . $result['webinar_event_start_gmt'];
		}

		$summary = array(
			'processed'   => $processed,
			'skipped'     => $skipped,
			'failed'      => $failed,
			'already_set' => $already_set,
			'dry_run'     => $dry_run,
			'ran_at'      => gmdate( 'Y-m-d H:i:s' ),
			'log'         => $log_entries,
		);

		if ( ! $dry_run ) {
			update_option( 'webinarignition_backfill_gmt_log', $summary );
		}

		return $summary;
	}
}

if ( ! function_exists( 'wi_backfill_event_start_gmt_auto_run' ) ) {
	/**
	 * Run once on admin_init — guarded by an option flag so it only executes
	 * once per install. Re-runs if the flag is cleared manually.
	 */
	function wi_backfill_event_start_gmt_auto_run() {
		$ran = get_option( 'webinarignition_backfill_gmt_ran', false );
		if ( $ran ) {
			return;
		}
		// Mark immediately to prevent concurrent double-runs.
		update_option( 'webinarignition_backfill_gmt_ran', true );
		wi_backfill_event_start_gmt( false );
	}

	add_action( 'admin_init', 'wi_backfill_event_start_gmt_auto_run', 25 );
}
