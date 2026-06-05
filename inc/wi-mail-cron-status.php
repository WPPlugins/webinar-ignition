<?php
/**
 * WI mail cron health — last run timestamp and gap (for preflight + agent diagnostics).
 * External cron (Cloudways Cron Optimizer, system crontab) may set DISABLE_WP_CRON while still running on schedule.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bold minute count for preflight HTML (already escaped).
 *
 * @param int $minutes Minutes.
 * @return string
 */
function wi_mail_cron_bold_minutes( $minutes ) {
	return '<strong>' . (int) $minutes . '</strong>';
}

/**
 * Human "5 minutes ago" with bold minute number.
 *
 * @param int $age_sec Seconds since last run.
 * @return string HTML (strong tags only).
 */
function wi_mail_cron_minutes_ago_phrase( $age_sec ) {
	$mins = max( 1, (int) round( $age_sec / 60 ) );
	return wi_mail_cron_bold_minutes( $mins ) . ' ' . _n( 'minute', 'minutes', $mins, 'webinar-ignition' ) . ' ' . __( 'ago', 'webinar-ignition' );
}

/**
 * Allow only <strong> in preflight cron copy.
 *
 * @param string $html HTML fragment.
 * @return string
 */
function wi_mail_cron_kses_message( $html ) {
	return wp_kses( $html, array( 'strong' => array() ) );
}

/**
 * Technical line for preflight "details" toggle.
 *
 * @param array<string,mixed> $last Last-run payload.
 * @param int               $age_sec Age in seconds.
 * @return string
 */
function wi_mail_cron_technical_details( $last, $age_sec ) {
	$iso     = isset( $last['iso_utc'] ) ? (string) $last['iso_utc'] : '';
	$gap_sec = isset( $last['gap_sec'] ) && null !== $last['gap_sec'] ? (int) $last['gap_sec'] : null;
	$lines   = array(
		sprintf(
			/* translators: %s: ISO-8601 UTC timestamp */
			__( 'Last run: %s UTC', 'webinar-ignition' ),
			$iso
		),
		sprintf(
			/* translators: %d: seconds */
			__( 'Age: %d seconds', 'webinar-ignition' ),
			(int) $age_sec
		),
	);
	if ( null !== $gap_sec ) {
		$lines[] = sprintf(
			/* translators: %d: seconds */
			__( 'Gap since previous run: %d seconds', 'webinar-ignition' ),
			$gap_sec
		);
	}
	if ( defined( 'DISABLE_WP_CRON' ) ) {
		$lines[] = 'DISABLE_WP_CRON: ' . ( DISABLE_WP_CRON ? 'true' : 'false' );
	}
	return implode( "\n", $lines );
}

/**
 * Record each execution of webinarignition_cron_exec.
 *
 * @return array<string,mixed>
 */
function wi_cron_record_last_run() {
	$now     = time();
	$prev    = get_option( 'wi_mail_cron_last_run', array() );
	$prev_ts = ( is_array( $prev ) && isset( $prev['ts'] ) ) ? (int) $prev['ts'] : 0;
	$payload = array(
		'ts'                => $now,
		'iso_utc'           => gmdate( 'c', $now ),
		'gap_sec'           => $prev_ts > 0 ? ( $now - $prev_ts ) : null,
		'disable_wp_cron'   => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
		'wp_next_scheduled' => function_exists( 'wp_next_scheduled' ) ? (int) wp_next_scheduled( 'webinarignition_cron_hook' ) : 0,
	);
	update_option( 'wi_mail_cron_last_run', $payload, false );
	return $payload;
}

/**
 * Evaluate cron health from last recorded run (gap matters; DISABLE_WP_CRON alone does not).
 *
 * @return array{status:string,message:string,message_html:string,details:string,value:string,gap_sec:int|null,iso_utc:string}
 */
function wi_mail_cron_evaluate_last_run() {
	$last = get_option( 'wi_mail_cron_last_run', array() );
	if ( ! is_array( $last ) || empty( $last['ts'] ) ) {
		$message_html = wi_mail_cron_kses_message(
			sprintf(
				/* translators: %s: bold minute count */
				__( 'WI reminder cron has not run yet (wait ~%1$s minutes or trigger server cron).', 'webinar-ignition' ),
				wi_mail_cron_bold_minutes( 5 )
			)
		);
		return array(
			'status'       => 'yellow',
			'message'      => wp_strip_all_tags( $message_html ),
			'message_html' => $message_html,
			'details'      => '',
			'value'        => 'never',
			'gap_sec'      => null,
			'iso_utc'      => '',
		);
	}

	$age_sec      = time() - (int) $last['ts'];
	$gap_sec      = isset( $last['gap_sec'] ) && null !== $last['gap_sec'] ? (int) $last['gap_sec'] : null;
	$iso          = isset( $last['iso_utc'] ) ? (string) $last['iso_utc'] : '';
	$interval_min = null !== $gap_sec ? max( 1, (int) round( $gap_sec / 60 ) ) : max( 1, (int) round( $age_sec / 60 ) );
	$details      = wi_mail_cron_technical_details( $last, $age_sec );

	// Expected: five_minutes schedule (~300s). Allow slack for host cron jitter.
	$max_age = (int) apply_filters( 'wi_mail_cron_max_age_sec', 900 );
	$max_gap = (int) apply_filters( 'wi_mail_cron_max_gap_sec', 720 );

	if ( $age_sec > $max_age ) {
		$message_html = wi_mail_cron_kses_message(
			sprintf(
				/* translators: 1: bold minutes ago phrase, 2: bold interval minutes */
				__( 'WI reminder cron stale: last run %1$s. Check server cron — not WP-Cron disabled alone.', 'webinar-ignition' ),
				wi_mail_cron_minutes_ago_phrase( $age_sec )
			)
		);
		return array(
			'status'       => 'red',
			'message'      => wp_strip_all_tags( $message_html ),
			'message_html' => $message_html,
			'details'      => $details,
			'value'        => 'stale',
			'gap_sec'      => $gap_sec,
			'iso_utc'      => $iso,
		);
	}

	if ( null !== $gap_sec && $gap_sec > $max_gap ) {
		$message_html = wi_mail_cron_kses_message(
			sprintf(
				/* translators: 1: bold minutes ago, 2: bold interval minutes */
				__( 'WI reminder cron slow: last run %1$s, interval ~%2$s min.', 'webinar-ignition' ),
				wi_mail_cron_minutes_ago_phrase( $age_sec ),
				wi_mail_cron_bold_minutes( $interval_min )
			)
		);
		return array(
			'status'       => 'yellow',
			'message'      => wp_strip_all_tags( $message_html ),
			'message_html' => $message_html,
			'details'      => $details,
			'value'        => 'slow_gap',
			'gap_sec'      => $gap_sec,
			'iso_utc'      => $iso,
		);
	}

	$ext_note = ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON )
		? ' ' . __( '(external/server cron — OK)', 'webinar-ignition' )
		: '';

	$message_html = wi_mail_cron_kses_message(
		sprintf(
			/* translators: 1: bold minutes ago phrase, 2: bold interval minutes, 3: optional external-cron note */
			__( 'WI reminder cron active: %1$s, interval ~%2$s min.%3$s', 'webinar-ignition' ),
			wi_mail_cron_minutes_ago_phrase( $age_sec ),
			wi_mail_cron_bold_minutes( $interval_min ),
			$ext_note
		)
	);

	return array(
		'status'       => 'green',
		'message'      => wp_strip_all_tags( $message_html ),
		'message_html' => $message_html,
		'details'      => $details,
		'value'        => 'ok',
		'gap_sec'      => $gap_sec,
		'iso_utc'      => $iso,
	);
}

/**
 * Preflight row for mail/reminder cron.
 *
 * @return array<string,string>
 */
function wi_preflight_item_mail_cron() {
	$eval = wi_mail_cron_evaluate_last_run();
	$item = array(
		'key'     => 'mail_cron',
		'status'  => $eval['status'],
		'message' => $eval['message'],
		'value'   => $eval['value'],
	);
	if ( ! empty( $eval['message_html'] ) ) {
		$item['message_html'] = $eval['message_html'];
	}
	if ( ! empty( $eval['details'] ) ) {
		$item['details'] = $eval['details'];
	}
	return $item;
}
