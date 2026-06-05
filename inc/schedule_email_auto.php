<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

if ( ! isset( $campaignID ) ) {
	require_once 'schedule_notifications.php';
} else {
	global $wpdb;
	$table_db_name          = $wpdb->prefix . 'webinarignition_leads_evergreen';
	$timezone_string_option = get_option( 'timezone_string' );

	// UTC "now" timestamp used for all slot-window comparisons.
	$utc_now_ts = time();
	// Lookahead window: 10 minutes into the future (catches cron drift).
	$window_end = $utc_now_ts + 600;

	/**
	 * Parse a stored 'Y-m-d H:i' wall-clock string to a Unix timestamp in the
	 * lead's own timezone. Returns null on empty/invalid input.
	 *
	 * @param string      $s   Stored date string.
	 * @param DateTimeZone $dtz Lead timezone.
	 * @return int|null
	 */
	$wi_parse_lead_schedule_ts = static function ( $s, DateTimeZone $dtz ) {
		$s = trim( (string) $s );
		if ( '' === $s ) {
			return null;
		}
		foreach ( array( 'Y-m-d H:i', 'Y-m-d H:i:s' ) as $fmt ) {
			$dt = DateTimeImmutable::createFromFormat( $fmt, $s, $dtz );
			if ( $dt instanceof DateTimeImmutable ) {
				$errs = DateTimeImmutable::getLastErrors();
				if ( false === $errs || ( empty( $errs['warning_count'] ) && empty( $errs['error_count'] ) ) ) {
					return $dt->getTimestamp();
				}
			}
		}
		return strtotime( $s );
	};

	$wi_eg_slot_is_pending = static function ( $check_value ) {
		return ! in_array( (string) $check_value, array( 'sent', 'skipped' ), true );
	};

	/**
	 * Build a DateTimeZone for a lead, falling back through site TZ to UTC.
	 *
	 * @param string $tz_raw Raw TZ string from lead row.
	 * @return DateTimeZone
	 */
	$wi_lead_dtz = static function ( $tz_raw ) use ( $timezone_string_option ) {
		$tz_raw = empty( $tz_raw ) ? (string) $timezone_string_option : (string) $tz_raw;
		if ( function_exists( 'wi_notif_validate_lead_tz' ) ) {
			$tz_raw = wi_notif_validate_lead_tz( $tz_raw );
		} elseif ( class_exists( 'WiEventSchedule' ) ) {
			$tz_raw = WiEventSchedule::normalize_tz( $tz_raw );
		}
		try {
			return new DateTimeZone( $tz_raw );
		} catch ( Exception $e ) {
			error_log( 'Invalid timezone string: ' . $tz_raw ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return new DateTimeZone( 'UTC' );
		}
	};

	// ── Registry-aware slot loop ─────────────────────────────────────────────
	// Load slot definitions from Registry; fall back to hard-coded map so this
	// file works even if the registry was not loaded (safe degradation).
	if ( function_exists( 'wi_notif_registry' ) ) {
		$slot_defs = wi_notif_registry();
	} else {
		$slot_defs = array(
			1 => array( 'num' => 1, 'eg_date_col' => 'date_1_day_before',    'eg_check_col' => 'date_1_day_before_check'    ),
			2 => array( 'num' => 2, 'eg_date_col' => 'date_1_hour_before',   'eg_check_col' => 'date_1_hour_before_check'   ),
			3 => array( 'num' => 3, 'eg_date_col' => 'date_picked_and_live', 'eg_check_col' => 'date_picked_and_live_check' ),
			4 => array( 'num' => 4, 'eg_date_col' => 'date_after_live',      'eg_check_col' => 'date_after_live_check'      ),
			5 => array( 'num' => 5, 'eg_date_col' => 'date_1_day_after',     'eg_check_col' => 'date_1_day_after_check'     ),
		);
	}

	// UTC cutoff used to exclude dates too far in the future (avoids loading
	// leads that registered today for a webinar 30 days from now on every cron run).
	$cutoff_future = gmdate( 'Y-m-d H:i', $window_end );

	// Process slots in chronological order (1→5). Each slot query only loads
	// leads where the scheduled date is due and the check column is still pending.
	foreach ( $slot_defs as $slot_num => $slot ) {
		$date_col  = $slot['eg_date_col'];
		$check_col = $slot['eg_check_col'];

		// Index-efficient: WHERE app_id + check_col = '' + date_col <= now+window.
		// Slot 3 (live start) uses a 5-minute early window (300s) for timely delivery.
		$early_s       = ( 3 === (int) $slot_num ) ? 300 : 0;
		$cutoff_ts     = $utc_now_ts + $early_s;
		$cutoff_mysql  = gmdate( 'Y-m-d H:i', $cutoff_ts );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, app_id, name, email, phone, lead_status, lead_timezone,
				        date_picked_and_live,
				        date_1_day_before, date_1_day_before_check,
				        date_1_hour_before, date_1_hour_before_check,
				        date_picked_and_live_check,
				        date_after_live, date_after_live_check,
				        date_1_day_after, date_1_day_after_check
				FROM {$table_db_name}
				WHERE app_id          = %s
				  AND ( {$check_col} = '' OR {$check_col} IS NULL )
				  AND {$date_col}     <= %s
				  AND {$date_col}     != ''
				  AND lead_status NOT IN ('complete','attending','watched')
				LIMIT 200",
				$campaignID,
				$cutoff_mysql
			),
			OBJECT
		);

		if ( empty( $results ) ) {
			continue;
		}

		foreach ( $results as $result ) {
			$dtz  = $wi_lead_dtz( $result->lead_timezone );
			$now  = ( new DateTimeImmutable( 'now', $dtz ) )->getTimestamp();

			$ts_slot = $wi_parse_lead_schedule_ts( $result->$date_col, $dtz );
			if ( null === $ts_slot ) {
				continue;
			}

			// Gate: slot must be due (with early window for slot 3).
			if ( $now < $ts_slot - $early_s ) {
				continue;
			}

			if ( ! $wi_eg_slot_is_pending( $result->$check_col ) ) {
				continue;
			}

			// Slot 1 (1 day before): skip if webinar start is today (same calendar day).
			if ( 1 === (int) $slot_num ) {
				if ( ! isset( $result->date_picked_and_live ) ) {
					continue;
				}
				$input_date = trim( $result->date_picked_and_live );
				$date_picked = null;
				foreach ( array( 'Y-m-d H:i', 'Y-m-d H:i:s' ) as $fmt ) {
					$candidate = DateTimeImmutable::createFromFormat( $fmt, $input_date, $dtz );
					if ( $candidate instanceof DateTimeImmutable ) {
						$errs = DateTimeImmutable::getLastErrors();
						if ( false === $errs || ( empty( $errs['warning_count'] ) && empty( $errs['error_count'] ) ) ) {
							$date_picked = $candidate;
							break;
						}
					}
				}
				if ( ! $date_picked ) {
					continue;
				}
				$now_dt         = new DateTimeImmutable( 'now', $dtz );
				$today_start    = $now_dt->setTime( 0, 0 );
				if ( $today_start->format( 'm-d-Y' ) === $date_picked->format( 'm-d-Y' ) ) {
					$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
						$wpdb->prepare(
							"UPDATE {$table_db_name} SET date_1_day_before_check = %s WHERE id = %d",
							'skipped',
							$result->ID
						)
					);
					continue;
				}
			}

			// Only send if lead has confirmed opt-in.
			if ( ! get_option( 'webinarignition_lead_confirmed_' . $result->ID ) ) {
				continue;
			}

			if ( function_exists( 'wi_lead_mail_async_eg_slot_is_pending' ) && wi_lead_mail_async_eg_slot_is_pending( $slot_num, (int) $result->ID, (int) $campaignID ) ) {
				continue;
			}

			WebinarIgnition_Logs::add(
				webinarignition_prettifyNotificationTitle( $slot_num ) . " ({$result->$date_col}) " .
				__( 'queued for', 'webinar-ignition' ) . " {$result->name} ({$result->email}) - " .
				__( 'chosen starting date:', 'webinar-ignition' ) . " {$result->date_picked_and_live}",
				$campaignID,
				WebinarIgnition_Logs::AUTO_EMAIL
			);
			if ( function_exists( 'wi_lead_mail_async_dispatch_eg_slot' ) ) {
				wi_lead_mail_async_dispatch_eg_slot( $slot_num, (int) $result->ID, (int) $campaignID );
			}
		} // end foreach results
	} // end foreach slot_defs
} // end if campaignID
