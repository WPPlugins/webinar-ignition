<?php
/**
 * #A1203 Admin / self-test funnel overlay: seed (login) → IP|browser-sig match → dual bucket.
 *
 * Seeds expire after 24h. Purge button clears seeds + is_admin_test daily rows only.
 * Never calls wi_funnel_reset_lifetime_stats().
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Seed TTL in seconds (locked: 24 hours). */
define( 'WI_FUNNEL_TESTER_SEED_TTL', DAY_IN_SECONDS );

/** Option key for hashed tester seeds. */
define( 'WI_FUNNEL_TESTER_SEEDS_OPTION', 'wi_funnel_tester_seeds' );

/** Cookie minted at seed time for stable browser signature. */
define( 'WI_FUNNEL_TESTER_COOKIE', 'wi_ft_seed' );

/**
 * Site-wide secret for tester IP/sig hashes (not campaign-scoped).
 *
 * @return string
 */
function wi_funnel_tester_secret() {
	$key    = 'wi_funnel_tester_secret';
	$secret = get_option( $key );
	if ( empty( $secret ) ) {
		$secret = wp_generate_password( 40, false, false );
		update_option( $key, $secret, false );
	}
	return (string) $secret;
}

/**
 * Client IP (hashed later; never store raw).
 *
 * @return string
 */
function wi_funnel_client_ip() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	return $ip;
}

/**
 * Raw browser signature: UA + optional seed cookie (+ Sec-CH-UA when present).
 *
 * @return string
 */
function wi_funnel_browser_sig_raw() {
	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	$ch = isset( $_SERVER['HTTP_SEC_CH_UA'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_CH_UA'] ) ) : '';
	$ck = isset( $_COOKIE[ WI_FUNNEL_TESTER_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ WI_FUNNEL_TESTER_COOKIE ] ) ) : '';
	return $ua . '|' . $ch . '|' . $ck;
}

/**
 * @param string $ip Raw IP.
 * @return string 64-char hex.
 */
function wi_funnel_hash_ip( $ip ) {
	return hash( 'sha256', wi_funnel_tester_secret() . '|ip|' . (string) $ip );
}

/**
 * @param string $sig_raw Raw browser signature.
 * @return string 64-char hex.
 */
function wi_funnel_hash_sig( $sig_raw ) {
	return hash( 'sha256', wi_funnel_tester_secret() . '|sig|' . (string) $sig_raw );
}

/**
 * Host/editor may create a tester seed (logged-in only).
 *
 * @return bool
 */
function wi_funnel_can_seed_as_tester() {
	if ( ! is_user_logged_in() ) {
		return false;
	}
	return current_user_can( 'manage_options' ) || current_user_can( 'edit_posts' );
}

/**
 * Drop expired seeds from the option array.
 *
 * @param array<int,array<string,mixed>> $seeds Seeds.
 * @return array<int,array<string,mixed>>
 */
function wi_funnel_prune_expired_seeds( $seeds ) {
	if ( ! is_array( $seeds ) ) {
		return array();
	}
	$now = time();
	$out = array();
	foreach ( $seeds as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$exp = isset( $row['expires_at'] ) ? (int) $row['expires_at'] : 0;
		if ( $exp > $now && ! empty( $row['ip_hash'] ) && ! empty( $row['sig_hash'] ) ) {
			$out[] = array(
				'ip_hash'    => (string) $row['ip_hash'],
				'sig_hash'   => (string) $row['sig_hash'],
				'expires_at' => $exp,
			);
		}
	}
	return $out;
}

/**
 * @return array<int,array{ip_hash:string,sig_hash:string,expires_at:int}>
 */
function wi_funnel_get_tester_seeds() {
	$seeds = get_option( WI_FUNNEL_TESTER_SEEDS_OPTION, array() );
	$pruned = wi_funnel_prune_expired_seeds( is_array( $seeds ) ? $seeds : array() );
	if ( $pruned !== $seeds ) {
		update_option( WI_FUNNEL_TESTER_SEEDS_OPTION, $pruned, false );
	}
	return $pruned;
}

/**
 * Register or refresh a tester seed for the current request (24h TTL).
 * Mints wi_ft_seed cookie when missing for stable browser signature.
 *
 * @return bool True when a seed was stored/refreshed.
 */
function wi_funnel_seed_tester() {
	if ( ! wi_funnel_can_seed_as_tester() ) {
		return false;
	}

	$ip = wi_funnel_client_ip();
	if ( '' === $ip ) {
		return false;
	}

	// Mint stable seed cookie once (survives same browser session; Incognito starts empty → IP match).
	$cookie_id = isset( $_COOKIE[ WI_FUNNEL_TESTER_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ WI_FUNNEL_TESTER_COOKIE ] ) ) : '';
	if ( '' === $cookie_id ) {
		$cookie_id = wp_generate_uuid4();
		if ( ! headers_sent() ) {
			setcookie(
				WI_FUNNEL_TESTER_COOKIE,
				$cookie_id,
				array(
					'expires'  => time() + WI_FUNNEL_TESTER_SEED_TTL,
					'path'     => '/',
					'samesite' => 'Lax',
					'httponly' => true,
				)
			);
		}
		$_COOKIE[ WI_FUNNEL_TESTER_COOKIE ] = $cookie_id;
	}

	$ip_hash  = wi_funnel_hash_ip( $ip );
	$sig_hash = wi_funnel_hash_sig( wi_funnel_browser_sig_raw() );
	$expires  = time() + WI_FUNNEL_TESTER_SEED_TTL;

	$seeds   = wi_funnel_get_tester_seeds();
	$updated = false;
	foreach ( $seeds as $i => $row ) {
		if ( $row['ip_hash'] === $ip_hash || $row['sig_hash'] === $sig_hash ) {
			$seeds[ $i ]['ip_hash']    = $ip_hash;
			$seeds[ $i ]['sig_hash']   = $sig_hash;
			$seeds[ $i ]['expires_at'] = $expires;
			$updated                   = true;
			break;
		}
	}
	if ( ! $updated ) {
		$seeds[] = array(
			'ip_hash'    => $ip_hash,
			'sig_hash'   => $sig_hash,
			'expires_at' => $expires,
		);
	}
	// Cap list size (hosts rarely need hundreds of seeds).
	if ( count( $seeds ) > 50 ) {
		$seeds = array_slice( $seeds, -50 );
	}
	update_option( WI_FUNNEL_TESTER_SEEDS_OPTION, $seeds, false );
	return true;
}

/**
 * True when current request matches an active (non-expired) tester seed via IP or browser sig.
 * Never invents testers without a prior login seed.
 *
 * Always active: the host's own calls are counted in the parallel admin bucket (Tobias
 * 2026-09-29: the admin must be tracked again, and the "Remove admin statistics" button
 * must have rows to remove). Removing a stored `wi_funnel_track_admin_as_test` option is
 * therefore not required — this reader no longer consults it.
 *
 * @return bool
 */
function wi_funnel_request_is_admin_test() {
	static $cached = null;

	if ( null !== $cached ) {
		return $cached;
	}

	$seeds = wi_funnel_get_tester_seeds();
	if ( empty( $seeds ) ) {
		$cached = false;
		return false;
	}

	$ip_hash  = wi_funnel_hash_ip( wi_funnel_client_ip() );
	$sig_hash = wi_funnel_hash_sig( wi_funnel_browser_sig_raw() );

	foreach ( $seeds as $row ) {
		if ( $row['ip_hash'] === $ip_hash || $row['sig_hash'] === $sig_hash ) {
			$cached = true;
			return true;
		}
	}
	$cached = false;
	return false;
}

/**
 * Whether wi_funnel_daily has the is_admin_test column.
 *
 * @return bool
 */
function wi_funnel_daily_has_admin_test_col() {
	static $has = null;
	if ( null !== $has ) {
		return $has;
	}
	global $wpdb;
	$table = function_exists( 'wi_funnel_daily_table' ) ? wi_funnel_daily_table() : ( $wpdb->prefix . 'wi_funnel_daily' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$col = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM `{$table}` LIKE %s", 'is_admin_test' ) );
	$has = ! empty( $col );
	return $has;
}

/**
 * Seed on logged-in host: admin screens, or participant WI surfaces.
 *
 * @return void
 */
function wi_funnel_maybe_seed_tester() {
	if ( ! wi_funnel_can_seed_as_tester() ) {
		return;
	}
	if ( is_admin() ) {
		wi_funnel_seed_tester();
		return;
	}
	// Participant / funnel surfaces.
	if ( function_exists( 'webinarignition_post_has_webinar_id' ) && webinarignition_post_has_webinar_id() ) {
		wi_funnel_seed_tester();
		return;
	}
	$post_id = function_exists( 'get_queried_object_id' ) ? (int) get_queried_object_id() : 0;
	if ( $post_id > 0 && function_exists( 'wi_user_can_bypass_wi_funnel_guest_redirects' ) && wi_user_can_bypass_wi_funnel_guest_redirects( $post_id ) ) {
		wi_funnel_seed_tester();
	}
}
add_action( 'admin_init', 'wi_funnel_maybe_seed_tester', 20 );
add_action( 'wp', 'wi_funnel_maybe_seed_tester', 20 );

/**
 * Tag new leads created under an active tester seed; bump registered into admin bucket.
 *
 * @param int   $webinar_id Campaign ID.
 * @param mixed $lead_id    Lead ID.
 * @param mixed $lead_info  Unused.
 * @return void
 */
function wi_funnel_tag_admin_test_lead( $webinar_id, $lead_id, $lead_info = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
	$webinar_id = absint( $webinar_id );
	$lead_id    = absint( $lead_id );
	if ( $webinar_id < 1 || $lead_id < 1 || ! wi_funnel_request_is_admin_test() ) {
		return;
	}

	// Require the seed cookie — prevents tagging real visitors who share the same
	// remote IP (load-balancer / NAT) as an admin tester.
	$has_cookie = isset( $_COOKIE[ WI_FUNNEL_TESTER_COOKIE ] ) && '' !== $_COOKIE[ WI_FUNNEL_TESTER_COOKIE ];
	if ( ! $has_cookie ) {
		return;
	}

	$camtype = 'live';
	$wdata   = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id ) : null;
	if ( $wdata && function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $wdata ) ) {
		$camtype = 'evergreen';
	}
	if ( class_exists( 'WebinarignitionLeadsManager' ) ) {
		WebinarignitionLeadsManager::webinarignition_update_lead_meta( $lead_id, 'wi_funnel_is_admin_test', 1, $camtype );
	}
	if ( function_exists( 'wi_funnel_bump' ) ) {
		wi_funnel_bump( $webinar_id, 'registered', 0, null, true );
	}
}
add_action( 'webinarignition_lead_added', 'wi_funnel_tag_admin_test_lead', 20, 3 );

/**
 * Count leads tagged as admin tests for a campaign (for KPI soft-exclude).
 *
 * @param int    $webinar_id Campaign ID.
 * @param string $camtype    live|evergreen.
 * @return int
 */
function wi_funnel_admin_test_lead_count( $webinar_id, $camtype = 'live' ) {
	global $wpdb;
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id < 1 ) {
		return 0;
	}
	$meta  = ( 'evergreen' === $camtype )
		? $wpdb->prefix . 'webinarignition_lead_evergreenmeta'
		: $wpdb->prefix . 'webinarignition_leadmeta';
	$leads = ( 'evergreen' === $camtype )
		? $wpdb->prefix . 'webinarignition_leads_evergreen'
		: $wpdb->prefix . 'webinarignition_leads';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $meta ) );
	if ( ! $exists ) {
		return 0;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(DISTINCT m.lead_id) FROM `{$meta}` m
			 INNER JOIN `{$leads}` l ON l.ID = m.lead_id
			 WHERE l.app_id = %d AND l.email_bounced = 0 AND m.meta_key = %s AND m.meta_value = %s",
			$webinar_id,
			'wi_funnel_is_admin_test',
			'1'
		)
	);
}

/**
 * #A1370: admin/self-test lead counts for many campaigns of one type — in one query.
 *
 * Same soft-exclude rule as wi_funnel_admin_test_lead_count(), which the dashboard list's batch
 * reader owes its rows; one query per lead table instead of one per campaign.
 *
 * @param array<int,int> $webinar_ids Campaign IDs.
 * @param string         $camtype     live|evergreen.
 * @return array<int,int> campaign_id => admin-test lead count.
 */
function wi_funnel_admin_test_lead_count_bulk( $webinar_ids, $camtype = 'live' ) {
	global $wpdb;

	$out = array();
	$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $webinar_ids ) ) ) );
	if ( empty( $ids ) ) {
		return $out;
	}

	$meta  = ( 'evergreen' === $camtype )
		? $wpdb->prefix . 'webinarignition_lead_evergreenmeta'
		: $wpdb->prefix . 'webinarignition_leadmeta';
	$leads = ( 'evergreen' === $camtype )
		? $wpdb->prefix . 'webinarignition_leads_evergreen'
		: $wpdb->prefix . 'webinarignition_leads';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $meta ) );
	if ( ! $exists ) {
		return $out;
	}

	$ph = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT l.app_id, COUNT(DISTINCT m.lead_id) AS c FROM `{$meta}` m
			 INNER JOIN `{$leads}` l ON l.ID = m.lead_id
			 WHERE l.app_id IN ({$ph}) AND l.email_bounced = 0 AND m.meta_key = %s AND m.meta_value = %s
			 GROUP BY l.app_id",
			array_merge( $ids, array( 'wi_funnel_is_admin_test', '1' ) )
		),
		ARRAY_A
	);
	if ( $rows ) {
		foreach ( $rows as $r ) {
			$out[ absint( $r['app_id'] ) ] = (int) $r['c'];
		}
	}

	return $out;
}

/**
 * Delete is_admin_test daily rows site-wide (or one campaign) and clear seeds.
 * Does not wipe lifetime real rows or leads.
 *
 * @param int $webinar_id Optional campaign scope (0 = all).
 * @return array{deleted_rows:int,seeds_cleared:int}
 */
function wi_funnel_purge_admin_statistics( $webinar_id = 0 ) {
	global $wpdb;

	$webinar_id = absint( $webinar_id );
	$deleted    = 0;

	if ( wi_funnel_daily_has_admin_test_col() && function_exists( 'wi_funnel_daily_table' ) ) {
		$daily = wi_funnel_daily_table();
		if ( $webinar_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$deleted = (int) $wpdb->query(
				$wpdb->prepare( "DELETE FROM `{$daily}` WHERE is_admin_test = 1 AND webinar_id = %d", $webinar_id )
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$deleted = (int) $wpdb->query( "DELETE FROM `{$daily}` WHERE is_admin_test = 1" );
		}
	}

	$seeds = get_option( WI_FUNNEL_TESTER_SEEDS_OPTION, array() );
	$n     = is_array( $seeds ) ? count( $seeds ) : 0;
	delete_option( WI_FUNNEL_TESTER_SEEDS_OPTION );

	// Invalidate dashboard cache.
	delete_transient( 'wi_funnel_dash_v3' );
	delete_transient( 'wi_funnel_dash_v5' );

	return array(
		'deleted_rows'   => max( 0, $deleted ),
		'seeds_cleared'  => $n,
	);
}

/**
 * Delete wi_funnel_daily rows for specific days (and optionally specific campaigns).
 *
 * Built for the measured mis-bucketing: the admin-test page-view/unique beacon wrote its rows into
 * `is_admin_test = 0`, so those rows cannot be found by the flag — they are found by day. The
 * function is deliberately narrow: an explicit day list is mandatory (empty ⇒ 0, nothing deleted),
 * the campaign list is optional, and there is never a table-wide DELETE. `$only_admin_test = true`
 * restricts the same day window to rows flagged is_admin_test = 1.
 *
 * @param string[]       $days            Day values YYYY-MM-DD; anything else is dropped.
 * @param array<int,int> $webinar_ids     Optional campaign scope; empty = all campaigns.
 * @param bool           $only_admin_test True: only rows flagged is_admin_test = 1 are removed.
 * @return int Deleted rows (0 when nothing matched or the day list was empty/invalid).
 */
function wi_funnel_purge_admin_test_days( array $days, array $webinar_ids = array(), $only_admin_test = false ) {
	global $wpdb;

	$days = array_values(
		array_unique(
			array_filter(
				array_map(
					static function ( $d ) {
						$d = is_string( $d ) ? trim( $d ) : '';
						return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ? $d : '';
					},
					$days
				),
				'strlen'
			)
		)
	);
	if ( empty( $days ) || ! function_exists( 'wi_funnel_daily_table' ) ) {
		return 0;
	}

	$table = (string) wi_funnel_daily_table();
	if ( '' === $table ) {
		return 0;
	}
	if ( $only_admin_test && ! wi_funnel_daily_has_admin_test_col() ) {
		return 0;
	}

	$where = array( 'day IN (' . implode( ',', array_fill( 0, count( $days ), '%s' ) ) . ')' );
	$args  = $days;

	$ids = array_values( array_unique( array_filter( array_map( 'absint', $webinar_ids ) ) ) );
	if ( ! empty( $ids ) ) {
		$where[] = 'webinar_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')';
		$args    = array_merge( $args, $ids );
	}
	if ( $only_admin_test ) {
		$where[] = 'is_admin_test = 1';
	}

	$sql = 'DELETE FROM `' . $table . '` WHERE ' . implode( ' AND ', $where );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
	$deleted = $wpdb->query( $wpdb->prepare( $sql, $args ) );

	// Same cache invalidation as wi_funnel_purge_admin_statistics().
	delete_transient( 'wi_funnel_dash_v3' );
	delete_transient( 'wi_funnel_dash_v5' );

	return max( 0, (int) $deleted );
}

/**
 * Admin AJAX: Remove admin statistics (site-wide).
 *
 * @return void
 */
function wi_funnel_purge_admin_stats_ajax() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'edit_posts' ) ) {
		wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
	}
	check_ajax_referer( 'wi_funnel_purge_admin_stats', 'nonce' );
	$result = wi_funnel_purge_admin_statistics( 0 );
	wp_send_json_success( $result );
}
add_action( 'wp_ajax_wi_funnel_purge_admin_stats', 'wi_funnel_purge_admin_stats_ajax' );

/**
 * Admin-test daily counts by step (overlay series). Empty when column missing.
 *
 * @param int      $webinar_id Campaign ID.
 * @param string   $mode       lifetime|window.
 * @param string[] $utm_tokens Optional UTM filter tokens (AND).
 * @return array<string,int>
 */
function wi_funnel_counts_admin_test( $webinar_id, $mode = 'lifetime', $utm_tokens = array() ) {
	global $wpdb;

	$webinar_id = absint( $webinar_id );
	$counts     = function_exists( 'wi_funnel_steps' ) ? array_fill_keys( wi_funnel_steps(), 0 ) : array();
	if ( $webinar_id < 1 || ! wi_funnel_daily_has_admin_test_col() || ! function_exists( 'wi_funnel_daily_table' ) ) {
		return $counts;
	}

	$utm_tokens = array_values( array_filter( array_map( 'strval', (array) $utm_tokens ), 'strlen' ) );
	list( $utm_daily_sql, $utm_daily_args ) = function_exists( 'wi_funnel_utm_daily_condition' )
		? wi_funnel_utm_daily_condition( $utm_tokens )
		: array( '', array() );

	$daily        = wi_funnel_daily_table();
	$is_window    = ( 'window' === $mode );
	$window_start = ( $is_window && function_exists( 'wi_funnel_window_start_day' ) ) ? wi_funnel_window_start_day( $webinar_id ) : '';
	if ( $is_window && '' === $window_start ) {
		return $counts;
	}

	if ( $is_window ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql  = "SELECT step, SUM(count) AS c FROM `{$daily}` WHERE webinar_id = %d AND is_admin_test = 1 AND day >= %s{$utm_daily_sql} GROUP BY step";
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( array( $webinar_id, $window_start ), $utm_daily_args ) ), ARRAY_A );
	} else {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql  = "SELECT step, SUM(count) AS c FROM `{$daily}` WHERE webinar_id = %d AND is_admin_test = 1{$utm_daily_sql} GROUP BY step";
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( array( $webinar_id ), $utm_daily_args ) ), ARRAY_A );
	}
	if ( $rows ) {
		foreach ( $rows as $r ) {
			if ( isset( $counts[ $r['step'] ] ) ) {
				$counts[ $r['step'] ] = (int) $r['c'];
			}
		}
	}
	return $counts;
}

/**
 * True when any admin-test count is non-zero.
 *
 * @param array<string,int> $counts Step => count.
 * @return bool
 */
function wi_funnel_admin_test_counts_nonzero( $counts ) {
	if ( ! is_array( $counts ) ) {
		return false;
	}
	foreach ( $counts as $c ) {
		if ( (int) $c > 0 ) {
			return true;
		}
	}
	return false;
}
