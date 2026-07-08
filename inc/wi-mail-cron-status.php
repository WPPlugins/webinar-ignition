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
/**
 * Site-wide mail cron driver preference (Auto = pick best measured trigger).
 *
 * @return string auto|wi_pulse|external
 */
function wi_mail_cron_driver() {
	$driver = get_option( 'wi_mail_cron_driver', 'auto' );
	$driver = is_string( $driver ) ? sanitize_key( $driver ) : 'auto';
	if ( ! in_array( $driver, array( 'auto', 'wi_pulse', 'external' ), true ) ) {
		$driver = 'auto';
	}
	return $driver;
}

/**
 * Host panel hint for external cron copy in preflight details.
 *
 * @return string cloudways|cpanel|generic
 */
function wi_mail_cron_host_hint() {
	$hint = get_option( 'wi_mail_cron_host_hint', 'none' );
	$hint = is_string( $hint ) ? sanitize_key( $hint ) : 'none';
	if ( ! in_array( $hint, array( 'none', 'cloudways', 'cpanel', 'generic' ), true ) ) {
		$hint = 'none';
	}
	return $hint;
}

/**
 * External cron setup line for preflight details (dynamic site URL).
 *
 * @param string $host cloudways|cpanel|generic.
 * @param string $cron_url wp-cron.php URL.
 * @return string
 */
function wi_mail_cron_host_action_line( $host, $cron_url ) {
	if ( 'none' === $host ) {
		return '';
	}
	$cron_url = esc_url( $cron_url );
	switch ( $host ) {
		case 'cpanel':
			return sprintf(
				/* translators: %s: wp-cron.php URL */
				__( 'cPanel → Cron Jobs → * * * * * curl -s %s >/dev/null', 'webinar-ignition' ),
				$cron_url
			);
		case 'generic':
			return sprintf(
				/* translators: %s: wp-cron.php URL */
				__( 'Host cron every minute → %s', 'webinar-ignition' ),
				$cron_url
			);
		default:
			return sprintf(
				/* translators: %s: wp-cron.php URL */
				__( 'Cloudways → Cron → * * * * * wget -q -O - %s', 'webinar-ignition' ),
				$cron_url
			);
	}
}

/**
 * Setup snippets for all host cron hints (copy-paste).
 *
 * @param string $cron_url wp-cron.php URL.
 * @return array<int,array<string,string>>
 */
function wi_mail_cron_host_examples( $cron_url ) {
	$cron_url = (string) $cron_url;
	$hosts    = array(
		'cloudways' => __( 'Cloudways', 'webinar-ignition' ),
		'cpanel'    => __( 'cPanel', 'webinar-ignition' ),
		'generic'   => __( 'Generic', 'webinar-ignition' ),
	);
	$out      = array();
	foreach ( $hosts as $host => $label ) {
		$out[] = array(
			'host'  => $host,
			'label' => $label,
			'line'  => wi_mail_cron_host_action_line( $host, $cron_url ),
		);
	}
	return $out;
}

/**
 * True when WI or external driver uses the 1-minute WI mail hook schedule.
 *
 * @return bool
 */
function wi_mail_cron_use_one_minute_schedule() {
	return in_array( wi_mail_cron_driver(), array( 'auto', 'wi_pulse', 'external' ), true );
}

/**
 * Enable Auto cron (default — picks host or WI from measured gaps).
 *
 * @return void
 */
function wi_mail_cron_enable_auto_driver() {
	update_option( 'wi_mail_cron_driver', 'auto', false );
	if ( function_exists( 'wi_mail_cron_sync_driver_state' ) ) {
		wi_mail_cron_sync_driver_state();
	}
}

/**
 * Enable WI 1-min cron site-wide (pinned driver).
 *
 * @return void
 */
function wi_mail_cron_enable_wi_pulse_driver() {
	update_option( 'wi_mail_cron_driver', 'wi_pulse', false );
	if ( function_exists( 'wi_mail_cron_sync_driver_state' ) ) {
		wi_mail_cron_sync_driver_state();
	}
}

/**
 * Set external cron as preferred driver.
 *
 * @return void
 */
function wi_mail_cron_enable_external_driver() {
	update_option( 'wi_mail_cron_driver', 'external', false );
	if ( function_exists( 'wi_mail_cron_sync_driver_state' ) ) {
		wi_mail_cron_sync_driver_state();
	}
}

/**
 * @param string $host cloudways|cpanel|generic.
 * @return void
 */
function wi_mail_cron_set_host_hint( $host ) {
	$host = sanitize_key( (string) $host );
	if ( ! in_array( $host, array( 'none', 'cloudways', 'cpanel', 'generic' ), true ) ) {
		$host = 'none';
	}
	update_option( 'wi_mail_cron_host_hint', $host, false );
}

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

	$limits  = wi_mail_cron_stability_limits();
	$max_age = (int) $limits['max_age'];
	$max_gap = (int) $limits['max_gap'];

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
 * Expected WI cron interval from last measured gap (five_minutes default).
 *
 * @return int Seconds.
 */
function wi_mail_cron_expected_interval_sec() {
	if ( wi_mail_cron_use_one_minute_schedule() ) {
		return (int) apply_filters( 'wi_mail_cron_expected_interval_sec', 60 );
	}
	$last = get_option( 'wi_mail_cron_last_run', array() );
	$gap  = ( is_array( $last ) && isset( $last['gap_sec'] ) && null !== $last['gap_sec'] ) ? (int) $last['gap_sec'] : 0;
	if ( $gap >= 45 && $gap <= 150 ) {
		return 60;
	}
	return (int) apply_filters( 'wi_mail_cron_expected_interval_sec', 300 );
}

/**
 * Dynamic age/gap limits from expected interval.
 *
 * @param int|null $expected Expected interval seconds.
 * @return array{expected:int,max_age:int,max_gap:int}
 */
function wi_mail_cron_stability_limits( $expected = null ) {
	if ( null === $expected ) {
		$expected = wi_mail_cron_expected_interval_sec();
	}
	$expected = max( 60, (int) $expected );
	return array(
		'expected' => $expected,
		'max_age'  => (int) apply_filters( 'wi_mail_cron_max_age_sec', (int) round( $expected * 1.5 ) ),
		'max_gap'  => (int) apply_filters( 'wi_mail_cron_max_gap_sec', (int) round( $expected * 1.35 ) ),
	);
}

/**
 * Last measured gap between WI cron runs (seconds).
 *
 * @return int|null
 */
function wi_mail_cron_measured_gap_sec() {
	$last = get_option( 'wi_mail_cron_last_run', array() );
	if ( ! is_array( $last ) || ! isset( $last['gap_sec'] ) || null === $last['gap_sec'] ) {
		return null;
	}
	return (int) $last['gap_sec'];
}

/**
 * Human-readable measured interval for preflight copy.
 *
 * @param int|null $gap_sec Gap seconds.
 * @param bool     $slow    Host ~5 min path.
 * @return string
 */
function wi_mail_cron_gap_display( $gap_sec, $slow = false ) {
	if ( $slow ) {
		return __( '~5 min', 'webinar-ignition' );
	}
	if ( null === $gap_sec || $gap_sec <= 0 ) {
		return __( 'speed not measured yet', 'webinar-ignition' );
	}
	if ( $gap_sec <= 150 ) {
		return sprintf(
			/* translators: %d: gap seconds */
			__( 'gap ~%ds (~1 min)', 'webinar-ignition' ),
			(int) $gap_sec
		);
	}
	return sprintf(
		/* translators: 1: gap seconds, 2: minutes rounded */
		__( 'gap ~%1$ds (~%2$d min)', 'webinar-ignition' ),
		(int) $gap_sec,
		max( 1, (int) round( $gap_sec / 60 ) )
	);
}

/**
 * Last measured gaps per trigger (host wp-cron vs WI pulse).
 *
 * @return array{host:int|null,wi:int|null}
 */
function wi_mail_cron_get_trigger_gaps() {
	$gaps   = get_option( 'wi_mail_cron_trigger_gaps', array() );
	$last   = get_option( 'wi_mail_cron_last_run', array() );
	$imp    = get_option( 'wi_mail_impulse_last', array() );
	$source = ( is_array( $imp ) && ! empty( $imp['source'] ) ) ? (string) $imp['source'] : '';
	$last_gap = ( is_array( $last ) && isset( $last['gap_sec'] ) && null !== $last['gap_sec'] ) ? (int) $last['gap_sec'] : null;
	$host_gap = ( is_array( $gaps ) && isset( $gaps['host'] ) ) ? $gaps['host'] : null;
	$wi_gap   = ( is_array( $gaps ) && isset( $gaps['wi'] ) ) ? $gaps['wi'] : null;
	if ( null === $host_gap && 'server_cron' === $source && null !== $last_gap ) {
		$host_gap = $last_gap;
	}
	if ( null === $wi_gap && in_array( $source, array( 'self_cron', 'global_tick', 'heartbeat' ), true ) && null !== $last_gap ) {
		$wi_gap = $last_gap;
	}
	return array(
		'host' => is_numeric( $host_gap ) ? (int) $host_gap : null,
		'wi'   => is_numeric( $wi_gap ) ? (int) $wi_gap : null,
	);
}

/**
 * Generic Host cron label for driver UI (never host-panel names like cPanel).
 *
 * @return string
 */
function wi_mail_cron_driver_option_label_host() {
	return __( 'Host cron', 'webinar-ignition' );
}

/**
 * Generic WI 1-min cron label for driver UI.
 *
 * @return string
 */
function wi_mail_cron_driver_option_label_wi() {
	return __( 'WI 1-min cron', 'webinar-ignition' );
}

/**
 * WI trigger is selectable in the timing dropdown (on or available while host runs).
 *
 * @param array<string,mixed> $snap Trigger snapshot.
 * @return bool
 */
function wi_mail_cron_wi_available_for_switch( $snap ) {
	if ( ! empty( $snap['wi_active'] ) ) {
		return true;
	}
	if ( ! empty( $snap['host_active'] ) && ! empty( $snap['run_fresh'] ) ) {
		return true;
	}
	return false;
}

/**
 * Driver switch payload when host cron is available and user can choose.
 *
 * @param array<string,mixed> $snap Trigger snapshot.
 * @return array<string,mixed>|null
 */
function wi_mail_cron_driver_switch_payload( $snap ) {
	$host_ok = ! empty( $snap['host_active'] );
	$wi_ok   = wi_mail_cron_wi_available_for_switch( $snap );
	if ( ! $host_ok || ! $wi_ok ) {
		return null;
	}
	$host_label = wi_mail_cron_driver_option_label_host();
	$wi_label   = wi_mail_cron_driver_option_label_wi();
	$gaps       = wi_mail_cron_get_trigger_gaps();
	$current    = wi_mail_cron_driver();
	$effective  = wi_mail_cron_effective_driver( $snap );
	$host_speed = wi_mail_cron_gap_display( $gaps['host'], ! empty( $snap['host_slow'] ) );
	$wi_speed   = wi_mail_cron_gap_display(
		! empty( $snap['wi_active'] ) ? $gaps['wi'] : 60,
		false
	);
	$auto_acting = ( 'external' === $effective ) ? $host_label : $wi_label;
	$auto_speed  = ( 'external' === $effective ) ? $host_speed : $wi_speed;
	$auto_label  = sprintf(
		/* translators: %s: currently active trigger label inside Auto cron */
		__( 'Auto cron (%s)', 'webinar-ignition' ),
		$auto_acting
	);
	return array(
		'current'   => $current,
		'effective' => $effective,
		'label'     => __( 'Use for WI mail timing', 'webinar-ignition' ),
		'options'   => array(
			array(
				'value'  => 'auto',
				'label'  => $auto_label,
				'speed'  => $auto_speed,
				'active' => 'auto' === $current,
			),
			array(
				'value'  => 'external',
				'label'  => $host_label,
				'speed'  => $host_speed,
				'active' => 'external' === $current,
			),
			array(
				'value'  => 'wi_pulse',
				'label'  => $wi_label,
				'speed'  => $wi_speed,
				'active' => 'wi_pulse' === $current,
			),
		),
	);
}

/**
 * External host cron hits about every minute (gap <= ~2.5 min).
 *
 * @return bool
 */
function wi_mail_cron_external_runs_every_minute() {
	if ( ! function_exists( 'wi_mail_pulse_server_cron_stable' ) || ! wi_mail_pulse_server_cron_stable() ) {
		return false;
	}
	$gap = wi_mail_cron_measured_gap_sec();
	if ( null === $gap ) {
		return false;
	}
	return $gap <= (int) apply_filters( 'wi_mail_cron_external_one_min_max_gap_sec', 150 );
}

/**
 * External host cron slower (~5 min) — WI 1-min should stay on for live/reminder mail.
 *
 * @return bool
 */
function wi_mail_cron_external_runs_slow() {
	if ( ! function_exists( 'wi_mail_pulse_server_cron_stable' ) || ! wi_mail_pulse_server_cron_stable() ) {
		return false;
	}
	$gap = wi_mail_cron_measured_gap_sec();
	if ( null === $gap ) {
		return false;
	}
	return $gap >= (int) apply_filters( 'wi_mail_cron_external_slow_min_gap_sec', 180 );
}

/**
 * WI self-pulse gap is about every minute.
 *
 * @return bool
 */
function wi_mail_cron_wi_runs_every_minute() {
	$gaps = wi_mail_cron_get_trigger_gaps();
	$wi   = isset( $gaps['wi'] ) ? $gaps['wi'] : null;
	if ( ! is_numeric( $wi ) ) {
		return false;
	}
	return (int) $wi <= (int) apply_filters( 'wi_mail_cron_external_one_min_max_gap_sec', 150 );
}

/**
 * WI self-pulse gap is slow (~5 min path).
 *
 * @return bool
 */
function wi_mail_cron_wi_runs_slow() {
	$gaps = wi_mail_cron_get_trigger_gaps();
	$wi   = isset( $gaps['wi'] ) ? $gaps['wi'] : null;
	if ( ! is_numeric( $wi ) ) {
		return false;
	}
	return (int) $wi >= (int) apply_filters( 'wi_mail_cron_external_slow_min_gap_sec', 180 );
}

/**
 * Host cron is not healthy enough as primary (pinned fallback → WI helps).
 *
 * @param array<string,mixed> $snap Trigger snapshot.
 * @return bool
 */
function wi_mail_cron_host_primary_unhealthy( $snap ) {
	if ( empty( $snap['run_fresh'] ) ) {
		return true;
	}
	if ( ! empty( $snap['host_slow'] ) ) {
		return true;
	}
	if ( empty( $snap['host_active'] ) ) {
		return true;
	}
	return false;
}

/**
 * WI 1-min pulse is not healthy enough as primary (host may help).
 *
 * @param array<string,mixed> $snap Trigger snapshot.
 * @return bool
 */
function wi_mail_cron_wi_primary_unhealthy( $snap ) {
	if ( empty( $snap['run_fresh'] ) ) {
		return true;
	}
	if ( wi_mail_cron_wi_runs_slow() ) {
		return true;
	}
	if ( empty( $snap['wi_active'] ) && empty( $snap['wi_scheduled'] ) ) {
		return true;
	}
	return false;
}

/**
 * Auto mode: pick external or wi_pulse from measured triggers (better wins).
 *
 * @param array<string,mixed> $snap Trigger snapshot.
 * @return string external|wi_pulse
 */
function wi_mail_cron_resolve_auto_pick( $snap ) {
	$gaps     = wi_mail_cron_get_trigger_gaps();
	$host_gap = is_numeric( $gaps['host'] ) ? (int) $gaps['host'] : null;
	$wi_gap   = is_numeric( $gaps['wi'] ) ? (int) $gaps['wi'] : null;

	if ( wi_mail_cron_wi_primary_unhealthy( $snap ) && ! wi_mail_cron_host_primary_unhealthy( $snap ) ) {
		return 'external';
	}
	if ( wi_mail_cron_host_primary_unhealthy( $snap ) && ! wi_mail_cron_wi_primary_unhealthy( $snap ) ) {
		return 'wi_pulse';
	}

	if ( ! empty( $snap['host_one_min'] ) && ! empty( $snap['host_active'] ) ) {
		if ( ! empty( $snap['wi_active'] ) && wi_mail_cron_wi_runs_slow() && ! wi_mail_cron_wi_runs_every_minute() ) {
			return 'external';
		}
		return 'external';
	}
	if ( ! empty( $snap['host_slow'] ) ) {
		return 'wi_pulse';
	}
	if ( null !== $host_gap && null !== $wi_gap ) {
		if ( $wi_gap <= 150 && $host_gap > 150 ) {
			return 'wi_pulse';
		}
		if ( $host_gap <= 150 && $wi_gap > 150 ) {
			return 'external';
		}
		if ( $wi_gap < $host_gap ) {
			return 'wi_pulse';
		}
		if ( $host_gap <= $wi_gap ) {
			return 'external';
		}
	}
	if ( ! empty( $snap['wi_active'] ) && ( wi_mail_cron_wi_runs_every_minute() || empty( $snap['host_active'] ) ) ) {
		return 'wi_pulse';
	}
	if ( ! empty( $snap['host_active'] ) && empty( $snap['host_slow'] ) ) {
		return 'external';
	}
	return 'wi_pulse';
}

/**
 * Effective driver for mail timing (auto resolved or pinned).
 *
 * @param array<string,mixed>|null $snap Optional trigger snapshot.
 * @return string external|wi_pulse
 */
function wi_mail_cron_effective_driver( $snap = null ) {
	$mode = wi_mail_cron_driver();
	if ( 'auto' !== $mode ) {
		return $mode;
	}
	if ( null === $snap ) {
		$snap = wi_mail_cron_trigger_snapshot();
	}
	return wi_mail_cron_resolve_auto_pick( $snap );
}

/**
 * Fallback note when pinned driver is down and the other trigger helps.
 *
 * @param array<string,mixed> $snap Trigger snapshot.
 * @return string
 */
function wi_mail_cron_fallback_note( $snap ) {
	$mode = wi_mail_cron_driver();
	if ( 'external' === $mode && wi_mail_cron_host_primary_unhealthy( $snap ) ) {
		return __( 'Host cron pinned — WI 1-min is helping until host cron is stable again.', 'webinar-ignition' );
	}
	if ( 'wi_pulse' === $mode && wi_mail_cron_wi_primary_unhealthy( $snap ) && ! empty( $snap['host_active'] ) && ! empty( $snap['run_fresh'] ) ) {
		return __( 'WI cron pinned — host cron is helping until WI pulse is stable again.', 'webinar-ignition' );
	}
	if ( 'auto' === $mode ) {
		return __( 'Auto picks the faster stable trigger. Pin Host or WI below to override.', 'webinar-ignition' );
	}
	return '';
}

/**
 * Sync hook schedules + stored effective driver from preference + measurements.
 *
 * @return string external|wi_pulse Effective driver after sync.
 */
function wi_mail_cron_sync_driver_state() {
	$snap      = wi_mail_cron_trigger_snapshot();
	$effective = wi_mail_cron_effective_driver( $snap );
	update_option( 'wi_mail_cron_effective_driver', $effective, false );
	if ( function_exists( 'wi_mail_cron_sync_main_hook_schedule' ) ) {
		wi_mail_cron_sync_main_hook_schedule();
	}
	if ( function_exists( 'wi_mail_pulse_sync_self_schedule' ) ) {
		wi_mail_pulse_sync_self_schedule();
	}
	if ( 'wi_pulse' === $effective && function_exists( 'wi_mail_cron_nudge_pulse' ) ) {
		wi_mail_cron_nudge_pulse();
	}
	return $effective;
}

/**
 * Human label for WI mail impulse / cron source slug.
 *
 * @param string $source Source slug.
 * @return string
 */
function wi_mail_cron_source_label( $source ) {
	$map = array(
		'server_cron' => __( 'Host cron (wp-cron.php)', 'webinar-ignition' ),
		'self_cron'   => __( 'WI 1-min cron', 'webinar-ignition' ),
		'global_tick' => __( 'WI global tick', 'webinar-ignition' ),
		'heartbeat'   => __( 'WI heartbeat', 'webinar-ignition' ),
		'traffic'     => __( 'Site request', 'webinar-ignition' ),
		'rest'        => __( 'REST pulse', 'webinar-ignition' ),
		'smoke'       => __( 'Smoke test', 'webinar-ignition' ),
	);
	return isset( $map[ $source ] ) ? $map[ $source ] : (string) $source;
}

/**
 * Label for host-side wp-cron.php trigger (from host hint).
 *
 * @return string
 */
function wi_mail_cron_host_trigger_label() {
	$hint = wi_mail_cron_host_hint();
	$labels = array(
		'cloudways' => __( 'Cloudways cron', 'webinar-ignition' ),
		'cpanel'    => __( 'cPanel cron', 'webinar-ignition' ),
		'generic'   => __( 'Host cron', 'webinar-ignition' ),
		'none'      => __( 'Host cron', 'webinar-ignition' ),
	);
	return isset( $labels[ $hint ] ) ? $labels[ $hint ] : __( 'Host cron', 'webinar-ignition' );
}

/**
 * Whether WI self-pulse should be scheduled (uses snapshot — no recursion).
 *
 * @param array<string,mixed> $snap Trigger snapshot (partial ok).
 * @return bool
 */
function wi_mail_cron_self_schedule_needed_for_snap( $snap ) {
	if ( ! apply_filters( 'wi_mail_self_pulse_enabled', true ) ) {
		return false;
	}
	$mode = wi_mail_cron_driver();
	if ( 'wi_pulse' === $mode ) {
		return true;
	}
	if ( 'external' === $mode ) {
		return wi_mail_cron_host_primary_unhealthy( $snap );
	}
	$effective = wi_mail_cron_resolve_auto_pick( $snap );
	if ( 'wi_pulse' === $effective ) {
		return true;
	}
	return wi_mail_cron_host_primary_unhealthy( $snap );
}

/**
 * Snapshot of host cron vs WI 1-min cron for preflight UX.
 *
 * @return array<string,mixed>
 */
function wi_mail_cron_trigger_snapshot() {
	$driver         = wi_mail_cron_driver();
	$last           = get_option( 'wi_mail_cron_last_run', array() );
	$impulse        = get_option( 'wi_mail_impulse_last', array() );
	$last_source    = ( is_array( $impulse ) && ! empty( $impulse['source'] ) ) ? (string) $impulse['source'] : '';
	$limits         = wi_mail_cron_stability_limits();
	$run_eval       = wi_mail_cron_evaluate_last_run();
	$age_sec        = ( is_array( $last ) && ! empty( $last['ts'] ) ) ? ( time() - (int) $last['ts'] ) : 99999;
	$run_fresh      = in_array( $run_eval['value'], array( 'ok', 'slow_gap' ), true ) || ( 'never' !== $run_eval['value'] && $age_sec <= (int) $limits['max_age'] );
	$ext_one_min    = function_exists( 'wi_mail_cron_external_runs_every_minute' ) && wi_mail_cron_external_runs_every_minute();
	$ext_slow       = function_exists( 'wi_mail_cron_external_runs_slow' ) && wi_mail_cron_external_runs_slow();
	$server_stable  = function_exists( 'wi_mail_pulse_server_cron_stable' ) && wi_mail_pulse_server_cron_stable();
	$snap           = get_option( 'wi_mail_cron_stability_snapshot', array() );
	$verify_ok_at   = ( is_array( $snap ) && ! empty( $snap['verify_ok_at'] ) ) ? (int) $snap['verify_ok_at'] : 0;
	$verify_recent  = $verify_ok_at > 0 && ( time() - $verify_ok_at ) < 86400;
	$wi_last        = in_array( $last_source, array( 'self_cron', 'global_tick', 'heartbeat' ), true );
	$host_last_hit  = ( 'server_cron' === $last_source );
	$host_active    = $server_stable && ( $host_last_hit || $verify_recent || $ext_one_min );
	$partial        = array(
		'run_fresh'    => $run_fresh,
		'host_active'  => $host_active,
		'host_one_min' => $ext_one_min,
		'host_slow'    => $ext_slow,
		'wi_active'    => false,
		'wi_scheduled' => false,
	);
	$self_needed    = wi_mail_cron_self_schedule_needed_for_snap( $partial );
	$self_scheduled = $self_needed && wp_next_scheduled( 'wi_mail_self_pulse_hook' );
	$wi_active      = $self_scheduled || ( $run_fresh && $wi_last );
	$both_active    = $host_active && $wi_active;
	$redundant      = $both_active && $ext_one_min && ! $ext_slow;

	return array(
		'run_fresh'      => $run_fresh,
		'last_source'    => $last_source,
		'host_active'    => $host_active,
		'host_one_min'   => $ext_one_min,
		'host_slow'      => $ext_slow,
		'host_verified'  => $verify_recent,
		'host_last_hit'  => $host_last_hit,
		'wi_active'      => $wi_active,
		'wi_scheduled'   => (bool) $self_scheduled,
		'both_active'    => $both_active,
		'redundant'      => $redundant,
		'host_label'     => wi_mail_cron_driver_option_label_host(),
		'wi_label'       => wi_mail_cron_driver_option_label_wi(),
	);
}

/**
 * Preflight trigger lines (host cron + WI cron) for tab1 UI.
 *
 * @param array<string,mixed> $snap Trigger snapshot.
 * @return array<int,array<string,string>>
 */
function wi_mail_cron_trigger_lines( $snap ) {
	$gaps  = wi_mail_cron_get_trigger_gaps();
	$lines = array();
	if ( ! empty( $snap['host_active'] ) ) {
		if ( ! empty( $snap['host_one_min'] ) ) {
			$text   = sprintf(
				/* translators: %s: measured gap phrase */
				__( 'On — about every minute (%s)', 'webinar-ignition' ),
				wi_mail_cron_gap_display( $gaps['host'], false )
			);
			$status = 'green';
		} elseif ( ! empty( $snap['host_slow'] ) ) {
			$text   = sprintf(
				/* translators: %s: measured gap phrase */
				__( 'On — slower host cron (%s)', 'webinar-ignition' ),
				wi_mail_cron_gap_display( $gaps['host'], true )
			);
			$status = 'yellow';
		} elseif ( ! empty( $snap['host_verified'] ) && empty( $snap['host_last_hit'] ) ) {
			$text   = __( 'Confirmed — verify check passed', 'webinar-ignition' );
			$status = 'green';
		} else {
			$text   = __( 'On', 'webinar-ignition' );
			$status = 'green';
		}
	} else {
		$text   = __( 'Not detected — set up host cron (wp-cron.php) in your hosting panel.', 'webinar-ignition' );
		$status = 'yellow';
	}
	$lines[] = array(
		'key'    => 'host',
		'label'  => (string) $snap['host_label'],
		'text'   => $text,
		'status' => $status,
	);

	if ( ! empty( $snap['wi_active'] ) ) {
		if ( ! empty( $snap['wi_scheduled'] ) ) {
			$text = sprintf(
				/* translators: %s: measured gap phrase */
				__( 'On — scheduled every minute (%s)', 'webinar-ignition' ),
				wi_mail_cron_gap_display( $gaps['wi'], false )
			);
		} else {
			$src  = wi_mail_cron_source_label( (string) $snap['last_source'] );
			$text = sprintf(
				/* translators: 1: last WI trigger label, 2: measured gap phrase */
				__( 'On — last trigger: %1$s (%2$s)', 'webinar-ignition' ),
				$src,
				wi_mail_cron_gap_display( $gaps['wi'], false )
			);
		}
		$status = 'green';
	} elseif ( ! empty( $snap['host_active'] ) ) {
		$wi_gap_phrase = wi_mail_cron_gap_display( is_numeric( $gaps['wi'] ) ? (int) $gaps['wi'] : 60, false );
		if ( ! empty( $snap['host_one_min'] ) ) {
			$text = sprintf(
				/* translators: %s: WI 1-min gap phrase */
				__( 'Available — every minute (%s), select below to use', 'webinar-ignition' ),
				$wi_gap_phrase
			);
		} elseif ( ! empty( $snap['host_slow'] ) ) {
			$text = sprintf(
				/* translators: %s: WI 1-min gap phrase */
				__( 'Available — every minute (%s), select below for faster timing', 'webinar-ignition' ),
				$wi_gap_phrase
			);
		} else {
			$text = sprintf(
				/* translators: %s: WI 1-min gap phrase */
				__( 'Available — every minute (%s), select below to use', 'webinar-ignition' ),
				$wi_gap_phrase
			);
		}
		$status = 'green';
	} else {
		$text   = __( 'Off — enable WI 1-min cron', 'webinar-ignition' );
		$status = 'yellow';
	}
	$lines[] = array(
		'key'    => 'wi',
		'label'  => (string) $snap['wi_label'],
		'text'   => $text,
		'status' => $status,
	);

	return $lines;
}

/**
 * Main preflight message from trigger snapshot.
 *
 * @param array<string,mixed> $snap Trigger snapshot.
 * @return array{message:string,status:string,value:string,cron_enable_wi:bool,cron_trigger_note:string}
 */
function wi_mail_cron_message_from_snapshot( $snap ) {
	$mode      = wi_mail_cron_driver();
	$effective = wi_mail_cron_effective_driver( $snap );
	$gaps      = wi_mail_cron_get_trigger_gaps();
	$switch    = wi_mail_cron_driver_switch_payload( $snap );
	$fallback  = wi_mail_cron_fallback_note( $snap );
	$host_speed = wi_mail_cron_gap_display( $gaps['host'], ! empty( $snap['host_slow'] ) );
	$wi_speed   = wi_mail_cron_gap_display( ! empty( $snap['wi_active'] ) ? $gaps['wi'] : 60, false );
	$host_label = wi_mail_cron_driver_option_label_host();
	$wi_label   = wi_mail_cron_driver_option_label_wi();

	if ( 'auto' === $mode && ! $switch ) {
		$acting = ( 'external' === $effective ) ? $host_label : $wi_label;
		$speed  = ( 'external' === $effective ) ? $host_speed : $wi_speed;
		return array(
			'message'           => sprintf(
				/* translators: 1: active trigger label, 2: measured gap phrase */
				__( 'Auto cron — using %1$s (%2$s).', 'webinar-ignition' ),
				$acting,
				$speed
			),
			'status'            => 'green',
			'value'             => 'auto_' . $effective,
			'cron_enable_wi'    => false,
			'cron_trigger_note' => $fallback,
		);
	}

	if ( $switch ) {
		$note = $fallback;
		if ( ! empty( $snap['both_active'] ) && 'auto' !== $mode ) {
			$note = __( 'Both triggers are running — pick one below for WI mail timing.', 'webinar-ignition' );
		}
		if ( 'auto' === $mode ) {
			$acting = ( 'external' === $effective ) ? $host_label : $wi_label;
			$speed  = ( 'external' === $effective ) ? $host_speed : $wi_speed;
			return array(
				'message'            => sprintf(
					/* translators: 1: active trigger label, 2: measured gap phrase */
					__( 'Auto cron — using %1$s (%2$s).', 'webinar-ignition' ),
					$acting,
					$speed
				),
				'status'             => 'green',
				'value'              => 'auto_' . $effective,
				'cron_enable_wi'     => false,
				'cron_trigger_note'  => $note,
				'cron_driver_switch' => $switch,
			);
		}
		if ( 'wi_pulse' === $mode ) {
			return array(
				'message'            => sprintf(
					/* translators: %s: measured WI gap phrase */
					__( 'Using WI 1-min cron for mail timing (%s).', 'webinar-ignition' ),
					$wi_speed
				),
				'status'             => 'green',
				'value'              => ! empty( $snap['both_active'] ) ? 'both_redundant' : 'wi_pulse',
				'cron_enable_wi'     => false,
				'cron_trigger_note'  => $note ? $note : sprintf(
					/* translators: %s: host gap phrase */
					__( 'Host cron also available (%s).', 'webinar-ignition' ),
					$host_speed
				),
				'cron_driver_switch' => $switch,
			);
		}
		return array(
			'message'            => sprintf(
				/* translators: 1: host label, 2: measured host gap phrase */
				__( 'Using %1$s for mail timing (%2$s).', 'webinar-ignition' ),
				$host_label,
				$host_speed
			),
			'status'             => 'green',
			'value'              => ! empty( $snap['both_active'] ) ? 'both_redundant' : 'host_cron',
			'cron_enable_wi'     => false,
			'cron_trigger_note'  => $note ? $note : sprintf(
				/* translators: %s: WI gap phrase */
				__( 'WI 1-min cron also available (%s).', 'webinar-ignition' ),
				$wi_speed
			),
			'cron_driver_switch' => $switch,
		);
	}

	$note = '';
	if ( ! empty( $snap['redundant'] ) ) {
		$note = __( 'Both triggers are active — redundant but safe. Host cron every minute is enough on its own.', 'webinar-ignition' );
	}
	if ( ! empty( $snap['both_active'] ) ) {
		if ( ! empty( $snap['host_slow'] ) ) {
			return array(
				'message'          => __( 'Mail timing OK — WI 1-min cron active; host cron is slower (~5 min).', 'webinar-ignition' ),
				'status'           => 'green',
				'value'            => 'both_host_slow',
				'cron_enable_wi'   => false,
				'cron_trigger_note'=> $note,
			);
		}
		if ( ! empty( $snap['redundant'] ) ) {
			return array(
				'message'          => __( 'Mail timing OK — host cron and WI 1-min cron are both active.', 'webinar-ignition' ),
				'status'           => 'green',
				'value'            => 'both_redundant',
				'cron_enable_wi'   => false,
				'cron_trigger_note'=> $note,
			);
		}
		return array(
			'message'          => __( 'Mail timing OK — host cron and WI 1-min cron are both active.', 'webinar-ignition' ),
			'status'           => 'green',
			'value'            => 'both_active',
			'cron_enable_wi'   => false,
			'cron_trigger_note'=> $note,
		);
	}
	if ( ! empty( $snap['host_active'] ) && ! empty( $snap['host_one_min'] ) ) {
		return array(
			'message'          => __( 'Mail timing OK — host cron every minute.', 'webinar-ignition' ),
			'status'           => 'green',
			'value'            => 'host_cron',
			'cron_enable_wi'   => false,
			'cron_trigger_note'=> '',
		);
	}
	if ( ! empty( $snap['wi_active'] ) ) {
		return array(
			'message'          => __( 'Mail timing OK — WI 1-min cron active.', 'webinar-ignition' ),
			'status'           => 'green',
			'value'            => 'wi_pulse',
			'cron_enable_wi'   => false,
			'cron_trigger_note'=> '',
		);
	}
	if ( ! empty( $snap['host_active'] ) ) {
		return array(
			'message'          => __( 'Mail timing OK — host cron detected.', 'webinar-ignition' ),
			'status'           => 'green',
			'value'            => 'host_cron',
			'cron_enable_wi'   => true,
			'cron_trigger_note'=> __( 'Enable WI 1-min cron if host cron is not every minute.', 'webinar-ignition' ),
		);
	}
	return array(
		'message'          => __( 'Enable WI 1-min cron or set up host cron (wp-cron.php).', 'webinar-ignition' ),
		'status'           => 'yellow',
		'value'            => 'needs_setup',
		'cron_enable_wi'   => true,
		'cron_trigger_note'=> '',
	);
}

/**
 * Ensure WI 1-min cron unless a stable 1-min host cron is already enough.
 *
 * @return void
 */
function wi_mail_cron_ensure_default_pulse() {
	if ( function_exists( 'wi_mail_cron_sync_driver_state' ) ) {
		wi_mail_cron_sync_driver_state();
	}
}

/**
 * Active server-cron verify watch (Check server cron button).
 *
 * @return array<string,mixed>|null
 */
function wi_mail_cron_verify_watch_get() {
	$watch = get_option( 'wi_mail_cron_verify_watch', null );
	if ( ! is_array( $watch ) || empty( $watch['started_at'] ) ) {
		return null;
	}
	$deadline = isset( $watch['deadline'] ) ? (int) $watch['deadline'] : ( (int) $watch['started_at'] + 360 );
	if ( time() > $deadline ) {
		delete_option( 'wi_mail_cron_verify_watch' );
		return null;
	}
	$watch['deadline'] = $deadline;
	return $watch;
}

/**
 * Start verify watch (WI does not call wp-cron.php).
 *
 * @return array<string,mixed>
 */
function wi_mail_cron_verify_watch_start() {
	$last        = get_option( 'wi_mail_cron_last_run', array() );
	$baseline_ts = ( is_array( $last ) && ! empty( $last['ts'] ) ) ? (int) $last['ts'] : 0;
	$started     = time();
	$watch       = array(
		'started_at'  => $started,
		'baseline_ts' => $baseline_ts,
		'deadline'    => $started + 360,
	);
	update_option( 'wi_mail_cron_verify_watch', $watch, false );
	return $watch;
}

/**
 * Poll verify watch — true when a new server-cron-driven run is detected.
 *
 * @return array{done:bool,ok:bool,message:string}
 */
function wi_mail_cron_verify_watch_poll() {
	$watch = wi_mail_cron_verify_watch_get();
	if ( ! $watch ) {
		return array(
			'done'    => true,
			'ok'      => false,
			'message' => __( 'Verify watch expired — no new server cron run detected.', 'webinar-ignition' ),
		);
	}
	$last       = get_option( 'wi_mail_cron_last_run', array() );
	$run_ts     = ( is_array( $last ) && ! empty( $last['ts'] ) ) ? (int) $last['ts'] : 0;
	$baseline   = (int) $watch['baseline_ts'];
	$impulse    = get_option( 'wi_mail_impulse_last', array() );
	$imp_source = ( is_array( $impulse ) && ! empty( $impulse['source'] ) ) ? (string) $impulse['source'] : '';

	if ( $run_ts > $baseline && $run_ts >= (int) $watch['started_at'] ) {
		$limits  = wi_mail_cron_stability_limits();
		$age_sec = time() - $run_ts;
		$gap_sec = ( is_array( $last ) && isset( $last['gap_sec'] ) && null !== $last['gap_sec'] ) ? (int) $last['gap_sec'] : null;
		$fresh   = $age_sec <= (int) $limits['max_age'];
		if ( null !== $gap_sec ) {
			$fresh = $fresh && $gap_sec <= (int) $limits['max_gap'];
		}
		$hook_ok = ( 'server_cron' === $imp_source );
		delete_option( 'wi_mail_cron_verify_watch' );
		if ( $fresh && ( $hook_ok || wi_mail_pulse_server_cron_stable() ) ) {
			$snap = get_option( 'wi_mail_cron_stability_snapshot', array() );
			if ( ! is_array( $snap ) ) {
				$snap = array();
			}
			$snap['verify_ok_at'] = time();
			$snap['verify_log']   = gmdate( 'c' ) . ' — ' . __( 'Server cron confirmed via verify watch.', 'webinar-ignition' );
			update_option( 'wi_mail_cron_stability_snapshot', $snap, false );
			return array(
				'done'    => true,
				'ok'      => true,
				'message' => __( 'Server cron confirmed.', 'webinar-ignition' ),
			);
		}
		return array(
			'done'    => true,
			'ok'      => false,
			'message' => __( 'WI cron ran, but not from server cron (wp-cron.php). Check Cloudways cron URL.', 'webinar-ignition' ),
		);
	}

	if ( time() >= (int) $watch['deadline'] ) {
		delete_option( 'wi_mail_cron_verify_watch' );
		return array(
			'done'    => true,
			'ok'      => false,
			'message' => __( 'Verify timed out — no new WI cron run. Save Cloudways cron, wait 2–5 minutes, try again.', 'webinar-ignition' ),
		);
	}

	$elapsed = time() - (int) $watch['started_at'];
	$max     = max( 1, (int) $watch['deadline'] - (int) $watch['started_at'] );

	return array(
		'done'       => false,
		'ok'         => false,
		'message'    => __( 'Checking server cron…', 'webinar-ignition' ),
		'started_at' => (int) $watch['started_at'],
		'elapsed'    => $elapsed,
		'max'        => $max,
	);
}

/**
 * Build technical details block for mail_server_cron preflight row.
 *
 * @param array<string,mixed> $stability Stability payload.
 * @return string
 */
function wi_mail_cron_stability_details( $stability ) {
	$last  = get_option( 'wi_mail_cron_last_run', array() );
	$imp   = get_option( 'wi_mail_impulse_last', array() );
	$snap  = get_option( 'wi_mail_cron_stability_snapshot', array() );
	$lines = array();
	$disable_wp_cron = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
	$lines[]         = 'DISABLE_WP_CRON: ' . ( $disable_wp_cron ? 'true' : 'false' );
	if ( function_exists( 'wi_mail_cron_driver' ) ) {
		$driver    = wi_mail_cron_driver();
		$effective = function_exists( 'wi_mail_cron_effective_driver' ) ? wi_mail_cron_effective_driver() : $driver;
		$lines[] = sprintf(
			/* translators: 1: preference (auto/external/wi_pulse), 2: effective driver, 3: on/off */
			__( 'Driver: %1$s (effective: %2$s) | WI 1-min cron: %3$s', 'webinar-ignition' ),
			$driver,
			$effective,
			( function_exists( 'wi_mail_pulse_self_schedule_needed' ) && wi_mail_pulse_self_schedule_needed() ) ? __( 'on', 'webinar-ignition' ) : __( 'off', 'webinar-ignition' )
		);
	}
	if ( is_array( $last ) && ! empty( $last['ts'] ) ) {
		$gap = ( isset( $last['gap_sec'] ) && null !== $last['gap_sec'] ) ? (int) $last['gap_sec'] : null;
		$lines[] = sprintf(
			/* translators: 1: minutes ago, 2: gap seconds or dash */
			__( 'Last WI mail run: %1$s ago (gap %2$s s)', 'webinar-ignition' ),
			human_time_diff( (int) $last['ts'], time() ),
			null !== $gap ? (string) $gap : '—'
		);
	}
	if ( is_array( $imp ) && ! empty( $imp['source'] ) ) {
		$lines[] = sprintf(
			/* translators: %s: trigger source label */
			__( 'Last WI trigger: %s', 'webinar-ignition' ),
			wi_mail_cron_source_label( (string) $imp['source'] )
		);
	}
	if ( is_array( $snap ) && ! empty( $snap['verify_log'] ) ) {
		$lines[] = (string) $snap['verify_log'];
	}
	return implode( "\n", $lines );
}

/**
 * Evaluate mail cron stability for preflight ampel (green/yellow/red/gray).
 *
 * @return array<string,mixed>
 */
function wi_mail_cron_evaluate_stability() {
	$watch = wi_mail_cron_verify_watch_get();
	if ( $watch ) {
		$elapsed = time() - (int) $watch['started_at'];
		$max     = max( 1, (int) $watch['deadline'] - (int) $watch['started_at'] );
		return array(
			'status'           => 'gray',
			'grayed'           => true,
			'message'          => sprintf(
				/* translators: 1: elapsed mm:ss, 2: max mm:ss */
				__( 'Checking server cron… %1$s / %2$s', 'webinar-ignition' ),
				gmdate( 'i:s', $elapsed ),
				gmdate( 'i:s', $max )
			),
			'value'            => 'watching',
			'verify_watching'  => true,
			'verify_elapsed'   => $elapsed,
			'verify_max'       => $max,
			'verify_started_at'=> (int) $watch['started_at'],
			'cron_verify'      => true,
			'cron_url'         => site_url( 'wp-cron.php' ),
			'cron_triggers'    => wi_mail_cron_trigger_lines( wi_mail_cron_trigger_snapshot() ),
			'cron_enable_wi'   => false,
			'details'          => wi_mail_cron_stability_details( array() ),
		);
	}

	$disable_wp_cron = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
	$cron_url        = site_url( 'wp-cron.php' );
	$snap_triggers   = wi_mail_cron_trigger_snapshot();
	$last_source     = (string) $snap_triggers['last_source'];
	$run_fresh       = ! empty( $snap_triggers['run_fresh'] );

	$base = array(
		'cron_url'         => $cron_url,
		'last_source'      => $last_source,
		'run_fresh'        => $run_fresh,
		'expected_sec'     => (int) wi_mail_cron_stability_limits()['expected'],
		'cron_verify'      => true,
		'cron_host_hint'   => wi_mail_cron_host_hint(),
		'cron_triggers'    => wi_mail_cron_trigger_lines( $snap_triggers ),
		'cron_enable_wi'   => false,
	);

	if ( ! $run_fresh ) {
		if ( function_exists( 'wi_mail_cron_ensure_default_pulse' ) ) {
			wi_mail_cron_ensure_default_pulse();
			$snap_triggers = wi_mail_cron_trigger_snapshot();
			$run_fresh     = ! empty( $snap_triggers['run_fresh'] );
			$last_source   = (string) $snap_triggers['last_source'];
			$base['cron_triggers'] = wi_mail_cron_trigger_lines( $snap_triggers );
			$base['run_fresh']     = $run_fresh;
			$base['last_source']   = $last_source;
		}
	}
	if ( ! $run_fresh ) {
		$msg = __( 'WI mail cron stale — no recent run. WI 1-min cron is being enabled automatically.', 'webinar-ignition' );
		$out = array_merge(
			$base,
			array(
				'status'            => 'red',
				'message'           => $msg,
				'message_html'      => esc_html( $msg ),
				'value'             => 'stale',
				'cron_enable_wi'    => true,
				'cron_trigger_note' => '',
			)
		);
	} elseif ( ! $disable_wp_cron && $run_fresh && empty( $snap_triggers['host_active'] ) && empty( $snap_triggers['wi_active'] ) && 'traffic' === $last_source ) {
		$msg = __( 'WP-Cron on page visits only — reminders stop without traffic. Prefer WI 1-min cron or host cron (wp-cron.php).', 'webinar-ignition' );
		$out = array_merge(
			$base,
			array(
				'status'            => 'yellow',
				'message'           => $msg,
				'message_html'      => esc_html( $msg ),
				'value'             => 'visitor_wp_cron',
				'cron_enable_wi'    => true,
				'cron_trigger_note' => '',
			)
		);
	} elseif ( $disable_wp_cron && 'traffic' === $last_source && empty( $snap_triggers['wi_active'] ) ) {
		$msg = __( 'Mail runs only when someone loads the site. Enable WI 1-min cron or set up host cron (wp-cron.php).', 'webinar-ignition' );
		$out = array_merge(
			$base,
			array(
				'status'            => 'red',
				'message'           => $msg,
				'message_html'      => esc_html( $msg ),
				'value'             => 'traffic_only',
				'cron_enable_wi'    => true,
				'cron_trigger_note' => '',
			)
		);
	} else {
		$derived = wi_mail_cron_message_from_snapshot( $snap_triggers );
		$out     = array_merge(
			$base,
			array(
				'status'            => $derived['status'],
				'message'           => $derived['message'],
				'message_html'      => esc_html( $derived['message'] ),
				'value'             => $derived['value'],
				'cron_enable_wi'    => ! empty( $derived['cron_enable_wi'] ),
				'cron_trigger_note' => (string) $derived['cron_trigger_note'],
			)
		);
		if ( ! empty( $derived['cron_driver_switch'] ) ) {
			$out['cron_driver_switch'] = $derived['cron_driver_switch'];
			$out['cron_enable_wi']     = false;
		}
	}

	$snap = get_option( 'wi_mail_cron_stability_snapshot', array() );
	update_option(
		'wi_mail_cron_stability_snapshot',
		array_merge(
			is_array( $snap ) ? $snap : array(),
			array(
				'status'        => $out['status'],
				'updated_at'    => time(),
				'last_source'   => $last_source,
				'run_fresh'     => $run_fresh ? 1 : 0,
				'server_stable' => ! empty( $snap_triggers['host_active'] ) ? 1 : 0,
			)
		),
		false
	);
	$out['details'] = wi_mail_cron_stability_details( $out );
	return $out;
}

/**
 * Preflight row: server cron ampel (replaces mail_impulse + mail_impulse_source).
 *
 * @return array<string,mixed>
 */
function wi_preflight_item_mail_server_cron() {
	$stability = wi_mail_cron_evaluate_stability();
	$hint      = __( 'Green: host cron (wp-cron.php) and/or WI 1-min cron. Both triggers are listed when active.', 'webinar-ignition' );
	$hint_span = ' <span class="wi-preflight-info-tip" title="' . esc_attr( $hint ) . '" style="cursor:help;opacity:0.75;">ℹ</span>';

	$item = array(
		'key'     => 'mail_server_cron',
		'status'  => isset( $stability['status'] ) ? (string) $stability['status'] : 'yellow',
		'message' => isset( $stability['message'] ) ? (string) $stability['message'] : '',
		'value'   => isset( $stability['value'] ) ? (string) $stability['value'] : '',
	);
	if ( ! empty( $stability['message_html'] ) ) {
		$item['message_html'] = (string) $stability['message_html'] . $hint_span;
	} else {
		$item['message_html'] = esc_html( $item['message'] ) . $hint_span;
	}
	$details = ! empty( $stability['details'] ) ? (string) $stability['details'] : wi_mail_cron_stability_details( $stability );
	if ( $details ) {
		$item['details'] = $details;
	}
	if ( ! empty( $stability['grayed'] ) ) {
		$item['grayed'] = true;
	}
	if ( ! empty( $stability['cron_verify'] ) && empty( $stability['verify_watching'] ) ) {
		$item['cron_verify'] = true;
	}
	if ( ! empty( $stability['verify_watching'] ) ) {
		$item['cron_verify']        = true;
		$item['cron_verify_active'] = true;
		if ( isset( $stability['verify_elapsed'] ) ) {
			$item['verify_elapsed'] = (int) $stability['verify_elapsed'];
		}
		if ( isset( $stability['verify_max'] ) ) {
			$item['verify_max'] = (int) $stability['verify_max'];
		}
		if ( ! empty( $stability['verify_started_at'] ) ) {
			$item['verify_started_at'] = (int) $stability['verify_started_at'];
		}
	}
	if ( ! empty( $stability['cron_enable_wi'] ) ) {
		$item['cron_enable_wi'] = true;
	}
	if ( ! empty( $stability['cron_triggers'] ) && is_array( $stability['cron_triggers'] ) ) {
		$item['cron_triggers'] = $stability['cron_triggers'];
	}
	if ( ! empty( $stability['cron_trigger_note'] ) ) {
		$item['cron_trigger_note'] = (string) $stability['cron_trigger_note'];
	}
	if ( ! empty( $stability['cron_driver_switch'] ) && is_array( $stability['cron_driver_switch'] ) ) {
		$item['cron_driver_switch'] = $stability['cron_driver_switch'];
		$item['cron_enable_wi']     = false;
	}
	if ( ! empty( $stability['cron_url'] ) ) {
		$item['cron_host_examples'] = wi_mail_cron_host_examples( (string) $stability['cron_url'] );
	}
	return $item;
}

/**
 * Preflight row for WI mail impulse (last cron/AS pulse).
 *
 * @return array<string,string>
 */
function wi_preflight_item_mail_impulse() {
	return wi_preflight_item_mail_server_cron();
}

/**
 * Preflight row for mail/reminder cron.
 *
 * @return array<string,string>
 * @deprecated 4.15.67 Use wi_preflight_item_mail_impulse().
 */
function wi_preflight_item_mail_cron() {
	return wi_preflight_item_mail_impulse();
}

/**
 * Preflight row: active WI mail impulse source.
 *
 * @return array<string,string>
 */
function wi_preflight_item_mail_impulse_source() {
	return wi_preflight_item_mail_server_cron();
}

/**
 * Preflight info row: WI-only mail scope disclaimer.
 *
 * @return array<string,string>
 */
function wi_preflight_item_mail_wi_scope() {
	$hint    = __( 'Measures WebinarIgnition wp_mail() timing only. Other plugins (Groundhog, WooCommerce) may share your SMTP provider and affect delivery limits; WI does not count those sends.', 'webinar-ignition' );
	$message = __( 'WI mail scope: WebinarIgnition reminders and confirmations only.', 'webinar-ignition' );
	$hint_span = ' <span class="wi-preflight-info-tip" title="' . esc_attr( $hint ) . '" style="cursor:help;opacity:0.75;">ℹ</span>';
	return array(
		'key'          => 'mail_wi_scope',
		'status'       => 'green',
		'message'      => $message,
		'message_html' => esc_html( $message ) . $hint_span,
		'value'        => 'wi_only',
		'grayed'       => true,
	);
}

/**
 * AJAX: start server cron verify watch.
 *
 * @return void
 */
function wi_ajax_preflight_cron_verify_start_callback() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'webinar-ignition' ) ), 403 );
	}
	if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'webinarignition_ajax_nonce' ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid security token.', 'webinar-ignition' ) ), 403 );
	}
	$watch = wi_mail_cron_verify_watch_start();
	wp_send_json_success(
		array(
			'watch'    => $watch,
			'poll_sec' => 45,
			'max_sec'  => 360,
		)
	);
}
add_action( 'wp_ajax_wi_preflight_cron_verify_start', 'wi_ajax_preflight_cron_verify_start_callback' );

/**
 * AJAX: poll server cron verify watch.
 *
 * @return void
 */
function wi_ajax_preflight_cron_verify_poll_callback() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'webinar-ignition' ) ), 403 );
	}
	if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'webinarignition_ajax_nonce' ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid security token.', 'webinar-ignition' ) ), 403 );
	}
	$result = wi_mail_cron_verify_watch_poll();
	wp_send_json_success( $result );
}
add_action( 'wp_ajax_wi_preflight_cron_verify_poll', 'wi_ajax_preflight_cron_verify_poll_callback' );

/**
 * AJAX: enable WI 1-min cron site-wide.
 *
 * @return void
 */
function wi_ajax_preflight_cron_enable_wi_callback() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'webinar-ignition' ) ), 403 );
	}
	if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'webinarignition_ajax_nonce' ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid security token.', 'webinar-ignition' ) ), 403 );
	}
	wi_mail_cron_enable_wi_pulse_driver();
	wp_send_json_success( array( 'driver' => 'wi_pulse' ) );
}
add_action( 'wp_ajax_wi_preflight_cron_enable_wi', 'wi_ajax_preflight_cron_enable_wi_callback' );

/**
 * AJAX: save host cron hint (Cloudways / cPanel / generic).
 *
 * @return void
 */
function wi_ajax_preflight_cron_host_hint_callback() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'webinar-ignition' ) ), 403 );
	}
	if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'webinarignition_ajax_nonce' ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid security token.', 'webinar-ignition' ) ), 403 );
	}
	$host = isset( $_POST['host'] ) ? sanitize_key( wp_unslash( $_POST['host'] ) ) : 'none';
	wi_mail_cron_set_host_hint( $host );
	wp_send_json_success(
		array(
			'host'   => wi_mail_cron_host_hint(),
			'action' => ( 'none' !== wi_mail_cron_host_hint() && function_exists( 'wi_mail_cron_host_action_line' ) )
				? wi_mail_cron_host_action_line( wi_mail_cron_host_hint(), site_url( 'wp-cron.php' ) )
				: '',
		)
	);
}
add_action( 'wp_ajax_wi_preflight_cron_host_hint', 'wi_ajax_preflight_cron_host_hint_callback' );

/**
 * AJAX: set preferred WI mail cron driver (host vs WI 1-min).
 *
 * @return void
 */
function wi_ajax_preflight_cron_driver_callback() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'webinar-ignition' ) ), 403 );
	}
	if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'webinarignition_ajax_nonce' ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid security token.', 'webinar-ignition' ) ), 403 );
	}
	$driver = isset( $_POST['driver'] ) ? sanitize_key( wp_unslash( $_POST['driver'] ) ) : '';
	if ( 'auto' === $driver ) {
		wi_mail_cron_enable_auto_driver();
	} elseif ( 'wi_pulse' === $driver ) {
		wi_mail_cron_enable_wi_pulse_driver();
	} elseif ( 'external' === $driver ) {
		wi_mail_cron_enable_external_driver();
	} else {
		wp_send_json_error( array( 'message' => __( 'Invalid driver.', 'webinar-ignition' ) ), 400 );
	}
	wp_send_json_success(
		array(
			'driver'    => wi_mail_cron_driver(),
			'effective' => wi_mail_cron_effective_driver(),
		)
	);
}
add_action( 'wp_ajax_wi_preflight_cron_driver', 'wi_ajax_preflight_cron_driver_callback' );
