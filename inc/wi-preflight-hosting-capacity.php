<?php
/**
 * WI Preflight — Hosting capacity (measured, not promised).
 *
 * Adds an extra preflight row via the 'wi_preflight_extra_items' filter
 * (see inc/wi-preflight-check.php). Works on any host, including cheap
 * shared hosting: it measures the site's own PHP+DB round trip, keeps a
 * small rolling history (min/max/avg over the last 14 days, capped to a
 * few dozen samples so it never grows large), and reports the swing
 * between quiet and busy moments instead of promising a fixed participant
 * count.
 *
 * Measured twice a day at minimum (usually far more often): a sample is
 * also taken from the existing background cron tick (webinarignition_cron_hook,
 * every 5 minutes), not only when someone opens the Preflight tab. That
 * background tick already runs without any participant waiting on it —
 * this reuses it instead of adding a new one. A host that is never opened
 * in the admin still ends up with a same-day picture of quiet vs busy
 * hours, and the sample times drift across the day run to run instead of
 * only reflecting whenever an admin happened to look.
 *
 * No load test: only a lightweight SELECT + a small option write, timed.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const WI_PREFLIGHT_HOSTING_HISTORY_OPTION   = 'wi_preflight_hosting_bench_history';
const WI_PREFLIGHT_HOSTING_HISTORY_MAX      = 60;
const WI_PREFLIGHT_HOSTING_HISTORY_DAYS     = 14;
const WI_PREFLIGHT_HOSTING_SAMPLE_MIN_GAP   = 1800; // 30 min — avoid piling up near-duplicate samples on every dashboard load.

/**
 * Parse a PHP ini size string ("256M", "1G", "-1") into bytes.
 *
 * @param string $val Raw ini value.
 * @return int Bytes, or -1 for unlimited/unknown.
 */
function wi_preflight_hosting_parse_bytes( $val ) {
	$val = trim( (string) $val );
	if ( '' === $val || '-1' === $val || '0' === $val ) {
		return -1;
	}
	$last = strtolower( substr( $val, -1 ) );
	$num  = (float) $val;
	switch ( $last ) {
		case 'g':
			$num *= 1024 * 1024 * 1024;
			break;
		case 'm':
			$num *= 1024 * 1024;
			break;
		case 'k':
			$num *= 1024;
			break;
	}
	return (int) $num;
}

/**
 * Measure this request's PHP+DB round trip right now. Cheap: one SELECT,
 * one small option write (autoload off). No load test, no external calls.
 *
 * @return array<string,mixed>
 */
function wi_preflight_hosting_measure_now() {
	global $wpdb;

	$t0         = microtime( true );
	$wpdb->get_var( 'SELECT 1' );
	$db_read_ms = ( microtime( true ) - $t0 ) * 1000;
	$db_error   = ! empty( $wpdb->last_error );

	$t1          = microtime( true );
	update_option( 'wi_preflight_hosting_probe', (string) $t1, false );
	$db_write_ms = ( microtime( true ) - $t1 ) * 1000;

	$mem_bytes = wi_preflight_hosting_parse_bytes( (string) ini_get( 'memory_limit' ) );
	$exec_sec  = (int) ini_get( 'max_execution_time' );

	return array(
		'ts'                 => time(),
		'db_read_ms'         => round( $db_read_ms, 1 ),
		'db_write_ms'        => round( $db_write_ms, 1 ),
		'total_ms'           => round( $db_read_ms + $db_write_ms, 1 ),
		'memory_limit_mb'    => $mem_bytes > 0 ? (int) round( $mem_bytes / 1048576 ) : -1,
		'max_execution_sec'  => $exec_sec,
		'db_error'           => $db_error,
	);
}

/**
 * Append a measurement to the rolling history (throttled, capped, pruned).
 * Keeps the option small on purpose — a handful of numbers, not a log table.
 *
 * @param array<string,mixed> $sample From wi_preflight_hosting_measure_now().
 * @return array<int,array<string,mixed>> Updated history.
 */
function wi_preflight_hosting_bench_record( $sample ) {
	$history = get_option( WI_PREFLIGHT_HOSTING_HISTORY_OPTION, array() );
	if ( ! is_array( $history ) ) {
		$history = array();
	}
	$now  = (int) $sample['ts'];
	$last = end( $history );
	if ( is_array( $last ) && isset( $last['ts'] ) && ( $now - (int) $last['ts'] ) < WI_PREFLIGHT_HOSTING_SAMPLE_MIN_GAP ) {
		return $history;
	}

	$history[] = array(
		'ts' => $now,
		'ms' => (float) $sample['total_ms'],
	);

	$cutoff  = $now - ( WI_PREFLIGHT_HOSTING_HISTORY_DAYS * DAY_IN_SECONDS );
	$history = array_values(
		array_filter(
			$history,
			static function ( $row ) use ( $cutoff ) {
				return is_array( $row ) && isset( $row['ts'] ) && (int) $row['ts'] >= $cutoff;
			}
		)
	);
	if ( count( $history ) > WI_PREFLIGHT_HOSTING_HISTORY_MAX ) {
		$history = array_slice( $history, -1 * WI_PREFLIGHT_HOSTING_HISTORY_MAX );
	}

	update_option( WI_PREFLIGHT_HOSTING_HISTORY_OPTION, $history, false );
	return $history;
}

/**
 * Min/max/avg/count of the rolling response-time history.
 *
 * @param array<int,array<string,mixed>> $history From get_option( WI_PREFLIGHT_HOSTING_HISTORY_OPTION ).
 * @return array{count:int,min:float,max:float,avg:float}|null
 */
function wi_preflight_hosting_bench_stats( $history ) {
	if ( empty( $history ) || ! is_array( $history ) ) {
		return null;
	}
	$values = array();
	foreach ( $history as $row ) {
		if ( is_array( $row ) && isset( $row['ms'] ) ) {
			$values[] = (float) $row['ms'];
		}
	}
	if ( empty( $values ) ) {
		return null;
	}
	return array(
		'count' => count( $values ),
		'min'   => round( min( $values ), 1 ),
		'max'   => round( max( $values ), 1 ),
		'avg'   => round( array_sum( $values ) / count( $values ), 1 ),
	);
}

/**
 * Background sample: take one measurement per background cron tick, unless
 * the rolling history already has a fresh-enough entry. This is what makes
 * the history fill up on its own — twice a day at an absolute minimum,
 * usually every ~30 minutes — instead of only when an admin happens to open
 * the Preflight tab. Runs from webinarignition_cron_hook, the same
 * background tick WI already uses for reminder mail (never a participant
 * page load), so it adds no wait time for anyone.
 *
 * Cost when due (at most every 30 min): one SELECT + one option write, both
 * already timed by wi_preflight_hosting_measure_now() — see 'details' on
 * the preflight row for the measured milliseconds. Cost when not due (most
 * ticks): one small option read, no DB write.
 *
 * @return void
 */
function wi_preflight_hosting_capacity_cron_sample() {
	$history = get_option( WI_PREFLIGHT_HOSTING_HISTORY_OPTION, array() );
	$last    = is_array( $history ) ? end( $history ) : false;
	if ( is_array( $last ) && isset( $last['ts'] ) && ( time() - (int) $last['ts'] ) < WI_PREFLIGHT_HOSTING_SAMPLE_MIN_GAP ) {
		return;
	}
	wi_preflight_hosting_bench_record( wi_preflight_hosting_measure_now() );
}
add_action( 'webinarignition_cron_hook', 'wi_preflight_hosting_capacity_cron_sample', 20 );

/**
 * Bucket the rolling history by hour of day (site local time) so the admin
 * can see which hours run slower, not just an overall min/max. Needs at
 * least a handful of samples spread across the day before it says anything
 * — on day one, with only one or two hours covered, it stays quiet rather
 * than guessing a curve from almost no data.
 *
 * @param array<int,array<string,mixed>> $history From get_option( WI_PREFLIGHT_HOSTING_HISTORY_OPTION ).
 * @return array{hours:int,slowest_hour:int,slowest_avg:float,fastest_hour:int,fastest_avg:float}|null
 */
function wi_preflight_hosting_bench_hourly_stats( $history ) {
	if ( empty( $history ) || ! is_array( $history ) ) {
		return null;
	}
	$by_hour = array();
	foreach ( $history as $row ) {
		if ( ! is_array( $row ) || ! isset( $row['ts'], $row['ms'] ) ) {
			continue;
		}
		$hour              = (int) wp_date( 'G', (int) $row['ts'] );
		$by_hour[ $hour ][] = (float) $row['ms'];
	}
	// Need at least 3 different hours of the day covered before a "slower at
	// this hour" comparison means anything.
	if ( count( $by_hour ) < 3 ) {
		return null;
	}
	$slowest_hour = -1;
	$slowest_avg  = -1.0;
	$fastest_hour = -1;
	$fastest_avg  = -1.0;
	foreach ( $by_hour as $hour => $values ) {
		$avg = array_sum( $values ) / count( $values );
		if ( $avg > $slowest_avg ) {
			$slowest_avg  = $avg;
			$slowest_hour = $hour;
		}
		if ( $fastest_avg < 0 || $avg < $fastest_avg ) {
			$fastest_avg  = $avg;
			$fastest_hour = $hour;
		}
	}
	return array(
		'hours'        => count( $by_hour ),
		'slowest_hour' => $slowest_hour,
		'slowest_avg'  => round( $slowest_avg, 1 ),
		'fastest_hour' => $fastest_hour,
		'fastest_avg'  => round( $fastest_avg, 1 ),
	);
}

/**
 * Compare this webinar's scheduled local hour against the measured hourly
 * curve — the part that turns a bare number into a usable answer to "what
 * can I expect at my webinar time". Only speaks up when the scheduled hour
 * measurably sits in the slower part of the day (at least 50% slower than
 * the fastest measured hour); otherwise stays quiet instead of manufacturing
 * a warning.
 *
 * @param object|null                                     $webinar_data Campaign, or null when not available.
 * @param array{hours:int,slowest_hour:int,slowest_avg:float,fastest_hour:int,fastest_avg:float}|null $hourly Result of wi_preflight_hosting_bench_hourly_stats().
 * @return string Empty string when there is nothing worth saying.
 */
function wi_preflight_hosting_webinar_time_note( $webinar_data, $hourly ) {
	if ( ! is_array( $hourly ) || $hourly['fastest_avg'] <= 0 ) {
		return '';
	}
	if ( ! function_exists( 'wi_mail_notif_live_start_ts' ) ) {
		return '';
	}
	$start_ts = wi_mail_notif_live_start_ts( $webinar_data );
	if ( empty( $start_ts ) ) {
		return '';
	}
	$by_hour = array();
	// Re-derive the per-hour average for the webinar's own hour from the
	// same history the caller already bucketed, so both numbers come from
	// the same measured facts.
	$history = get_option( WI_PREFLIGHT_HOSTING_HISTORY_OPTION, array() );
	if ( ! is_array( $history ) ) {
		return '';
	}
	foreach ( $history as $row ) {
		if ( ! is_array( $row ) || ! isset( $row['ts'], $row['ms'] ) ) {
			continue;
		}
		$hour              = (int) wp_date( 'G', (int) $row['ts'] );
		$by_hour[ $hour ][] = (float) $row['ms'];
	}
	$webinar_hour = (int) wp_date( 'G', (int) $start_ts );
	if ( empty( $by_hour[ $webinar_hour ] ) ) {
		return '';
	}
	$webinar_hour_avg = array_sum( $by_hour[ $webinar_hour ] ) / count( $by_hour[ $webinar_hour ] );
	if ( $webinar_hour_avg < ( $hourly['fastest_avg'] * 1.5 ) ) {
		return '';
	}
	$tz             = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
	$fastest_hour_ts = ( new DateTimeImmutable( 'today', $tz ) )->setTime( (int) $hourly['fastest_hour'], 0 )->getTimestamp();
	return sprintf(
		/* translators: 1: webinar hour (e.g. "8 PM"), 2: measured ms at that hour, 3: fastest measured hour, 4: fastest ms */
		wi_i18n_admin_marketing( 'Your webinar is scheduled around %1$s local time. That hour has measured around %2$sms so far, slower than your quietest hour (%3$s, %4$sms). Worth keeping an eye on if many people join at once.' ),
		wp_date( get_option( 'time_format', 'g A' ), $start_ts ),
		number_format_i18n( round( $webinar_hour_avg, 1 ) ),
		wp_date( get_option( 'time_format', 'g A' ), $fastest_hour_ts ),
		number_format_i18n( $hourly['fastest_avg'] )
	);
}

/**
 * Rough, measured requests/second estimate for wi_preflight_item_server_capacity()
 * — replaces a hardcoded guess with this site's own measured PHP+DB round trip.
 * Bounded to a sane range so a single fast/slow sample can't swing the gauge wildly.
 *
 * @return int
 */
function wi_preflight_hosting_estimate_rps() {
	$history = get_option( WI_PREFLIGHT_HOSTING_HISTORY_OPTION, array() );
	$stats   = wi_preflight_hosting_bench_stats( is_array( $history ) ? $history : array() );
	if ( ! is_array( $stats ) || $stats['avg'] <= 0 ) {
		return 5;
	}
	$rps = 1000 / max( 5, $stats['avg'] );
	return (int) max( 1, min( 50, round( $rps ) ) );
}

/**
 * Preflight row: hosting capacity — measured, stated as facts, never a promise.
 * Always green/yellow (advisory), except a genuine DB error, and never
 * affects the readiness score (see wi_preflight_score()).
 *
 * @param object|null $webinar_data Campaign, when known — used only to relate the
 *                                  measured hourly curve to this webinar's own time.
 * @return array<string,mixed>
 */
function wi_preflight_item_hosting_capacity( $webinar_data = null ) {
	$now     = wi_preflight_hosting_measure_now();
	$history = wi_preflight_hosting_bench_record( $now );
	$stats   = wi_preflight_hosting_bench_stats( $history );
	$hourly  = wi_preflight_hosting_bench_hourly_stats( $history );

	if ( ! empty( $now['db_error'] ) ) {
		return array(
			'key'     => 'hosting_capacity',
			'status'  => 'red',
			'message' => __( 'Your server could not answer a basic database check just now. This usually points to a database or hosting problem. Check with your host.', 'webinar-ignition' ),
			'value'   => 'db_error',
		);
	}

	$total_ms = (float) $now['total_ms'];
	$mem_mb   = (int) $now['memory_limit_mb'];
	$exec_sec = (int) $now['max_execution_sec'];
	$status   = 'green';
	$notes    = array();

	if ( is_array( $stats ) && $stats['count'] >= 3 && $stats['min'] > 0 ) {
		$ratio = $stats['max'] / max( 0.1, $stats['min'] );
		if ( $ratio >= 4 ) {
			$status  = 'yellow';
			$notes[] = sprintf(
				/* translators: 1: lowest measured ms, 2: highest measured ms, 3: number of measurements */
				wi_i18n_admin_marketing( 'Your server answered between %1$sms and %2$sms over the last %3$d checks — that swing can feel slower for participants when many join at once. How many people do you usually expect at the same time?' ),
				number_format_i18n( $stats['min'] ),
				number_format_i18n( $stats['max'] ),
				(int) $stats['count']
			);
		} else {
			$notes[] = sprintf(
				/* translators: 1: lowest measured ms, 2: highest measured ms, 3: number of measurements */
				wi_i18n_admin_marketing( 'Your server answered between %1$sms and %2$sms over the last %3$d checks — steady.' ),
				number_format_i18n( $stats['min'] ),
				number_format_i18n( $stats['max'] ),
				(int) $stats['count']
			);
		}
	} elseif ( is_array( $stats ) && $stats['count'] >= 2 ) {
		$notes[] = sprintf(
			/* translators: 1: number of measurements, 2: lowest measured ms, 3: highest measured ms */
			wi_i18n_admin_marketing( 'Measured %1$d times so far, %2$sms to %3$sms. Check back at a different time of day to see how steady it stays.' ),
			(int) $stats['count'],
			number_format_i18n( $stats['min'] ),
			number_format_i18n( $stats['max'] )
		);
	} else {
		$notes[] = sprintf(
			/* translators: %s: measured response time in ms */
			wi_i18n_admin_marketing( 'First measurement: %sms. Come back later at a different time of day — WI compares readings over time to show quiet and busy moments.' ),
			number_format_i18n( $total_ms, 0 )
		);
	}

	if ( $exec_sec > 0 && $exec_sec < 20 ) {
		$status  = ( 'red' === $status ) ? $status : 'yellow';
		// #HOSTING-KI (Tobias 2026-09-06): a low per-request time limit used to read as "the AI
		// cannot run here" — but WI builds the AI texts through the background job (Action
		// Scheduler, wi_ai_build_enabled()), so a 30s/60s shared host still runs the agent
		// fine. Say that plainly instead of scaring the host away from the AI product.
		if ( function_exists( 'wi_ai_build_enabled' ) && wi_ai_build_enabled() ) {
			$notes[] = sprintf(
				/* translators: %d: max execution time in seconds allowed by the host */
				wi_i18n_admin_marketing( 'Your host allows %ds per request. Your AI texts and reminders run through the background job, so this is fine for WebinarIgnition — only a very large audience joining the live room at once would benefit from more.' ),
				$exec_sec
			);
		} else {
			$notes[] = sprintf(
				/* translators: %d: max execution time in seconds allowed by the host */
				wi_i18n_admin_marketing( 'Your host allows %ds per request. If you plan for a large audience joining at once, ask your host to raise this.' ),
				$exec_sec
			);
		}
	}

	if ( $mem_mb > 0 && $mem_mb < 128 ) {
		$status  = ( 'red' === $status ) ? $status : 'yellow';
		$notes[] = sprintf(
			/* translators: %d: memory limit in MB allowed by the host */
			wi_i18n_admin_marketing( 'Your host allows %dMB of memory per request — on the low side. A larger hosting plan usually solves this.' ),
			$mem_mb
		);
	}

	$webinar_time_note = wi_preflight_hosting_webinar_time_note( $webinar_data, $hourly );
	if ( '' !== $webinar_time_note ) {
		$notes[] = $webinar_time_note;
	}

	$message = trim(
		sprintf(
			/* translators: %s: measured response time in ms */
			wi_i18n_admin_marketing( 'Hosting speed right now: %sms.' ),
			number_format_i18n( $total_ms, 0 )
		) . ' ' . implode( ' ', $notes )
	);

	return array(
		'key'     => 'hosting_capacity',
		'status'  => $status,
		'message' => $message,
		'value'   => round( $total_ms, 1 ),
		'details' => sprintf(
			'response=%1$sms (db_read=%2$sms db_write=%3$sms) memory_limit=%4$s max_execution=%5$ds history_count=%6$d min=%7$sms max=%8$sms avg=%9$sms hours_covered=%10$d',
			$total_ms,
			$now['db_read_ms'],
			$now['db_write_ms'],
			( $mem_mb > 0 ? $mem_mb . 'MB' : 'unlimited' ),
			$exec_sec,
			is_array( $stats ) ? $stats['count'] : 1,
			is_array( $stats ) ? $stats['min'] : $total_ms,
			is_array( $stats ) ? $stats['max'] : $total_ms,
			is_array( $stats ) ? $stats['avg'] : $total_ms,
			is_array( $hourly ) ? $hourly['hours'] : 0
		),
	);
}

/**
 * Attach the hosting-capacity row to the preflight check via filter.
 *
 * @param array<int,array<string,mixed>> $extra        Existing extra items.
 * @param int                            $wid          Webinar id (unused here, kept for filter signature).
 * @param object|null                    $webinar_data Campaign, when known.
 * @return array<int,array<string,mixed>>
 */
function wi_preflight_hosting_capacity_add_item( $extra, $wid = 0, $webinar_data = null ) {
	if ( ! is_array( $extra ) ) {
		$extra = array();
	}
	$extra[] = wi_preflight_item_hosting_capacity( $webinar_data );
	return $extra;
}
add_filter( 'wi_preflight_extra_items', 'wi_preflight_hosting_capacity_add_item', 10, 3 );
