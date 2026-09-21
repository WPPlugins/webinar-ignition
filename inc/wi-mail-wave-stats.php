<?php
/**
 * Aggregated mail wave stats for Readiness (day-before / hour-before), live bulk + evergreen daily buckets.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const WI_MAIL_WAVE_STATS_OPTION      = 'wi_mail_wave_stats';
const WI_MAIL_WAVE_STATS_VERSION     = 1;
const WI_MAIL_WAVE_EG_RETENTION_DAYS = 14;

/**
 * @var array<string,mixed>|null
 */
$GLOBALS['wi_mail_wave_tracking'] = null;

/**
 * Strip HTML and redact obvious secret patterns from SMTP error snippets (admin-only display).
 *
 * @param string $msg Raw message.
 * @return string
 */
function wi_mail_wave_sanitize_error( $msg ) {
	$msg = wp_strip_all_tags( (string) $msg );
	$msg = preg_replace( '/\b(pass|pwd|password|secret|token|api[_-]?key)\s*[:=]\s*\S+/i', '$1:…', $msg );
	if ( function_exists( 'mb_substr' ) ) {
		return mb_substr( $msg, 0, 400 );
	}
	// AR class, remaining occurrence: this no-mbstring fallback cut BYTES, so a cut landing inside
	// ä/ö/ü/ß left invalid UTF-8 in an error snippet that is stored and later shown to the host.
	// wi_agent_safe_cut() keeps the exact same 400-BYTE budget and never splits a character; the
	// mbstring branch above is untouched, so nothing changes on a host that has mbstring.
	return function_exists( 'wi_agent_safe_cut' ) ? wi_agent_safe_cut( $msg, 400 ) : substr( $msg, 0, 400 );
}

/**
 * @param WP_Error $wp_error Error from wp_mail_failed.
 */
function wi_mail_wave_wp_mail_failed( $wp_error ) {
	if ( empty( $GLOBALS['wi_mail_wave_tracking']['active'] ) ) {
		return;
	}
	if ( ! $wp_error instanceof WP_Error ) {
		return;
	}
	$GLOBALS['wi_mail_wave_tracking']['last_error'] = wi_mail_wave_sanitize_error( $wp_error->get_error_message() );
}

/**
 * Start tracking a live bulk wave (notification num 1 or 2).
 *
 * @param int    $campaign_id Campaign ID.
 * @param string $wave        day_before|hour_before.
 * @param int    $num         1|2.
 */
function wi_mail_wave_begin_live( $campaign_id, $wave, $num ) {
	add_action( 'wp_mail_failed', 'wi_mail_wave_wp_mail_failed', 5, 1 );
	$GLOBALS['wi_mail_wave_tracking'] = array(
		'active'      => true,
		'campaign_id' => absint( $campaign_id ),
		'wave'        => (string) $wave,
		'num'         => (int) $num,
		'started'     => microtime( true ),
		'sent_ok'     => 0,
		'sent_fail'   => 0,
		'last_error'  => '',
	);
}

/**
 * Persist live bulk stats and remove wp_mail_failed listener.
 */
function wi_mail_wave_end_live() {
	remove_action( 'wp_mail_failed', 'wi_mail_wave_wp_mail_failed', 5 );
	$t = $GLOBALS['wi_mail_wave_tracking'];
	$GLOBALS['wi_mail_wave_tracking'] = null;
	if ( ! is_array( $t ) || empty( $t['active'] ) || empty( $t['campaign_id'] ) || empty( $t['wave'] ) ) {
		return;
	}
	$ended    = microtime( true );
	$duration = max( 0.0, $ended - (float) $t['started'] );
	wi_mail_wave_save_live_row(
		(int) $t['campaign_id'],
		(string) $t['wave'],
		array(
			'version'          => WI_MAIL_WAVE_STATS_VERSION,
			'source'           => 'live_bulk',
			'notification_num' => (int) $t['num'],
			'started_unix'     => (int) $t['started'],
			'ended_unix'       => time(),
			'duration_sec'     => round( $duration, 2 ),
			'sent_ok'          => (int) $t['sent_ok'],
			'sent_fail'        => (int) $t['sent_fail'],
			'last_error'       => isset( $t['last_error'] ) ? (string) $t['last_error'] : '',
		)
	);
}

/**
 * @return void
 */
function wi_mail_wave_live_ok() {
	if ( ! empty( $GLOBALS['wi_mail_wave_tracking']['active'] ) ) {
		$GLOBALS['wi_mail_wave_tracking']['sent_ok']++;
	}
}

/**
 * @return void
 */
function wi_mail_wave_live_fail() {
	if ( ! empty( $GLOBALS['wi_mail_wave_tracking']['active'] ) ) {
		$GLOBALS['wi_mail_wave_tracking']['sent_fail']++;
	}
}

/**
 * @param int    $campaign_id Campaign ID.
 * @param string $wave        day_before|hour_before.
 * @param array  $row         Stats row.
 */
function wi_mail_wave_save_live_row( $campaign_id, $wave, array $row ) {
	$cid = (string) absint( $campaign_id );
	if ( '' === $cid || '0' === $cid ) {
		return;
	}
	$all = get_option( WI_MAIL_WAVE_STATS_OPTION, array() );
	if ( ! is_array( $all ) ) {
		$all = array();
	}
	if ( ! isset( $all[ $cid ] ) || ! is_array( $all[ $cid ] ) ) {
		$all[ $cid ] = array();
	}
	if ( ! isset( $all[ $cid ]['live'] ) || ! is_array( $all[ $cid ]['live'] ) ) {
		$all[ $cid ]['live'] = array();
	}
	$all[ $cid ]['live'][ $wave ] = $row;
	wi_mail_wave_prune_old_evergreen_buckets( $all[ $cid ] );
	update_option( WI_MAIL_WAVE_STATS_OPTION, $all, false );
}

/**
 * Record one evergreen automated email attempt (cron, single recipient).
 *
 * @param int    $campaign_id Campaign ID.
 * @param int    $num         1|2.
 * @param bool   $ok          Delivery ok.
 * @param string $last_error  Optional error summary.
 */
function wi_mail_wave_record_evergreen_attempt( $campaign_id, $num, $ok, $last_error = '' ) {
	$n = (int) $num;
	if ( 1 !== $n && 2 !== $n ) {
		return;
	}
	$wave       = ( 1 === $n ) ? 'day_before' : 'hour_before';
	$bucket_day = function_exists( 'wp_date' ) ? wp_date( 'Ymd' ) : gmdate( 'Ymd' );

	$cid = (string) absint( $campaign_id );
	if ( '' === $cid || '0' === $cid ) {
		return;
	}
	$all = get_option( WI_MAIL_WAVE_STATS_OPTION, array() );
	if ( ! is_array( $all ) ) {
		$all = array();
	}
	if ( ! isset( $all[ $cid ] ) || ! is_array( $all[ $cid ] ) ) {
		$all[ $cid ] = array();
	}
	if ( ! isset( $all[ $cid ]['evergreen'] ) || ! is_array( $all[ $cid ]['evergreen'] ) ) {
		$all[ $cid ]['evergreen'] = array();
	}
	$eg =& $all[ $cid ]['evergreen'];
	if ( ! isset( $eg[ $wave ] ) || ! is_array( $eg[ $wave ] ) || ( isset( $eg[ $wave ]['bucket_day'] ) && (string) $eg[ $wave ]['bucket_day'] !== (string) $bucket_day ) ) {
		$eg[ $wave ] = array(
			'version'      => WI_MAIL_WAVE_STATS_VERSION,
			'source'       => 'evergreen_daily',
			'bucket_day'   => (string) $bucket_day,
			'sent_ok'      => 0,
			'sent_fail'    => 0,
			'started_unix' => time(),
			'ended_unix'   => time(),
			'last_error'   => '',
		);
	}
	if ( $ok ) {
		$eg[ $wave ]['sent_ok']++;
	} else {
		$eg[ $wave ]['sent_fail']++;
		if ( '' !== (string) $last_error ) {
			$eg[ $wave ]['last_error'] = wi_mail_wave_sanitize_error( $last_error );
		}
	}
	$eg[ $wave ]['ended_unix'] = time();
	wi_mail_wave_prune_old_evergreen_buckets( $all[ $cid ] );
	update_option( WI_MAIL_WAVE_STATS_OPTION, $all, false );
}

/**
 * @param array<string,mixed> $campaign_row One campaign's stats subtree.
 */
function wi_mail_wave_prune_old_evergreen_buckets( array &$campaign_row ) {
	if ( empty( $campaign_row['evergreen'] ) || ! is_array( $campaign_row['evergreen'] ) ) {
		return;
	}
	$today = function_exists( 'wp_date' ) ? (int) wp_date( 'Ymd' ) : (int) gmdate( 'Ymd' );
	foreach ( $campaign_row['evergreen'] as $w => $row ) {
		if ( ! is_array( $row ) || empty( $row['bucket_day'] ) ) {
			continue;
		}
		$d = (int) $row['bucket_day'];
		if ( $d > 0 && ( $today - $d ) > WI_MAIL_WAVE_EG_RETENTION_DAYS ) {
			unset( $campaign_row['evergreen'][ $w ] );
		}
	}
}

/**
 * @param int $campaign_id Campaign ID.
 * @return array<string,mixed>|null
 */
function wi_mail_wave_get_campaign_stats( $campaign_id ) {
	$cid = (string) absint( $campaign_id );
	if ( '' === $cid || '0' === $cid ) {
		return null;
	}
	$all = get_option( WI_MAIL_WAVE_STATS_OPTION, array() );
	if ( ! is_array( $all ) || empty( $all[ $cid ] ) || ! is_array( $all[ $cid ] ) ) {
		return null;
	}
	return $all[ $cid ];
}
