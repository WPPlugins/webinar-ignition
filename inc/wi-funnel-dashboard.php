<?php
/**
 * P102 / #A1138 P111: WordPress dashboard widget — site-wide timeseries + KPIs + campaign table.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the WI Funnel dashboard widget.
 *
 * @return void
 */
function wi_funnel_dashboard_register() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	wp_add_dashboard_widget(
		'wi_funnel_dashboard',
		__( 'WebinarIgnition Funnel', 'webinar-ignition' ),
		'wi_funnel_dashboard_render',
		null,
		null,
		'side',
		'high'
	);
}
add_action( 'wp_dashboard_setup', 'wi_funnel_dashboard_register' );

/**
 * One-time promotion: move the funnel widget to the top of the side column once per admin.
 *
 * Sites that already had WebinarIgnition installed keep a saved dashboard order, so the
 * widget stays buried at the bottom where it is easy to miss. We nudge it up exactly once
 * per user, remember that we did, and never touch the order again — from then on the admin
 * decides where it lives.
 *
 * @return void
 */
function wi_funnel_dashboard_promote_once() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$user_id = get_current_user_id();
	if ( ! $user_id ) {
		return;
	}

	if ( get_user_option( 'wi_funnel_dashboard_promoted', $user_id ) ) {
		return;
	}

	// Remember first: even if there is nothing to reorder, we never run again for this user.
	update_user_option( $user_id, 'wi_funnel_dashboard_promoted', 1, true );

	$order = get_user_option( 'meta-box-order_dashboard', $user_id );
	if ( ! is_array( $order ) ) {
		// No saved order — the registered 'side' / 'high' default already places it correctly.
		return;
	}

	$found = false;
	foreach ( $order as $column => $ids ) {
		$list = array_filter( explode( ',', (string) $ids ) );
		if ( ! in_array( 'wi_funnel_dashboard', $list, true ) ) {
			continue;
		}
		$found           = true;
		$order[ $column ] = implode( ',', array_diff( $list, array( 'wi_funnel_dashboard' ) ) );
	}

	if ( ! $found ) {
		return;
	}

	$side           = isset( $order['side'] ) ? array_filter( explode( ',', (string) $order['side'] ) ) : array();
	$order['side']  = implode( ',', array_merge( array( 'wi_funnel_dashboard' ), $side ) );

	update_user_option( $user_id, 'meta-box-order_dashboard', $order, true );
}
add_action( 'wp_dashboard_setup', 'wi_funnel_dashboard_promote_once', 5 );

/**
 * Enqueue dashboard chart CSS/JS only on index.php.
 *
 * @param string $hook Current admin page hook.
 * @return void
 */
function wi_funnel_dashboard_assets( $hook ) {
	if ( 'index.php' !== $hook || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( ! defined( 'WEBINARIGNITION_URL' ) || ! defined( 'WEBINARIGNITION_VERSION' ) ) {
		return;
	}
	wp_enqueue_style(
		'wi-funnel-dashboard',
		WEBINARIGNITION_URL . 'css/wi-funnel-dashboard.css',
		array(),
		function_exists( 'wi_fingerprint_asset_version' ) ? wi_fingerprint_asset_version( 'css/wi-funnel-dashboard.css' ) : WEBINARIGNITION_VERSION
	);
	wp_enqueue_script(
		'wi-funnel-dashboard',
		WEBINARIGNITION_URL . 'assets/wi-funnel-dashboard.js',
		array(),
		function_exists( 'wi_fingerprint_asset_version' ) ? wi_fingerprint_asset_version( 'assets/wi-funnel-dashboard.js' ) : WEBINARIGNITION_VERSION,
		array(
			'in_footer' => false,
			'strategy'  => 'defer',
		)
	);
	wp_localize_script(
		'wi-funnel-dashboard',
		'wiFunnelDash',
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'wi_funnel_dash_series' ),
			'i18n'    => array(
				'loading'    => __( 'Updating…', 'webinar-ignition' ),
				'error'      => __( 'Could not load chart data.', 'webinar-ignition' ),
				'compareOn'  => __( 'Hide compare', 'webinar-ignition' ),
				'compareOff' => __( 'Compare periods', 'webinar-ignition' ),
				'export'     => __( 'Export CSV', 'webinar-ignition' ),
				'empty'      => __( 'No opt-ins in this range yet. New registrations will appear day by day.', 'webinar-ignition' ),
				'emptyUtm'   => __( 'No opt-ins from this UTM source in this range yet — registration page views from it are already counted, so try a longer range.', 'webinar-ignition' ),
				'showMore'   => __( 'Show more', 'webinar-ignition' ),
				'showLess'   => __( 'Show less', 'webinar-ignition' ),
				'purgeConfirm' => __( 'Remove admin/self-test funnel statistics and tester seeds? Real visitor numbers stay.', 'webinar-ignition' ),
				'purgeMailConfirm' => __( 'Also delete the self-test mail addresses (catch@… / @saleswonder.biz)? Only those test rows are removed, never a lead that bought something. Cancel keeps them.', 'webinar-ignition' ),
				'purgeDone'    => __( 'Admin statistics removed.', 'webinar-ignition' ),
				'purgeFail'    => __( 'Could not remove admin statistics.', 'webinar-ignition' ),
				/* translators: 1: visitors count, 2: registrations count — all-time totals in a UTM chip tooltip. */
				'utmChipTitle' => __( 'All time: %1$s visitors · %2$s registered', 'webinar-ignition' ),
				'visitorsIncomplete' => function_exists( 'wi_funnel_visitors_incomplete_note' )
					? wi_funnel_visitors_incomplete_note()
					: __( 'Visitor counting is incomplete (consent, JavaScript, or data retention) — registrations are exact.', 'webinar-ignition' ),
			),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'wi_funnel_dashboard_assets' );

/**
 * UTM chip tokens with their numbers (the widget's clickable chips).
 *
 * Sources from the daily utm_key dimension (events recorded since the UTM release, real
 * visitors only). Each space-separated value inside a utm_key becomes a chip token; the
 * per-token totals are summed over the whole stored period from the reg_unique (visitors)
 * and registered steps. Cached in a short transient — the result is identical for every
 * admin, so it is site-wide and holds nothing user-specific.
 *
 * @return array<int,array{key:string,visitors:int,reg:int}>
 */
function wi_funnel_dashboard_utm_chips() {
	if ( ! function_exists( 'wi_funnel_daily_table' ) || ! function_exists( 'wi_funnel_daily_has_utm_col' ) || ! wi_funnel_daily_has_utm_col() ) {
		return array();
	}

	$cached = get_transient( 'wi_funnel_dash_utm_chips_v1' );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	global $wpdb;
	$daily = wi_funnel_daily_table();
	// Only values that still carry real (non-admin-test) events: a chip without data behind it
	// would open an empty chart, e.g. after test activity has been removed again.
	$admin_filter = ( function_exists( 'wi_funnel_daily_has_admin_test_col' ) && wi_funnel_daily_has_admin_test_col() )
		? ' AND is_admin_test = 0'
		: '';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = $wpdb->get_results(
		"SELECT utm_key, step, SUM(count) AS c FROM `{$daily}`
		 WHERE utm_key <> ''{$admin_filter} AND step IN ('reg_unique','registered') AND count > 0
		 GROUP BY utm_key, step LIMIT 1200",
		ARRAY_A
	);

	$by_token = array();
	$order    = array();
	if ( is_array( $rows ) ) {
		foreach ( $rows as $r ) {
			$key  = is_string( $r['utm_key'] ?? null ) ? (string) $r['utm_key'] : '';
			$step = isset( $r['step'] ) ? (string) $r['step'] : '';
			$sum  = (int) ( $r['c'] ?? 0 );
			if ( '' === $key || ( 'reg_unique' !== $step && 'registered' !== $step ) ) {
				continue;
			}
			foreach ( preg_split( '/\s+/', strtolower( trim( $key ) ) ) as $tok ) {
				if ( '' === $tok ) {
					continue;
				}
				if ( ! isset( $by_token[ $tok ] ) ) {
					$by_token[ $tok ] = array( 'key' => $tok, 'visitors' => 0, 'reg' => 0 );
					$order[]          = $tok;
				}
				if ( 'reg_unique' === $step ) {
					$by_token[ $tok ]['visitors'] += $sum;
				} else {
					$by_token[ $tok ]['reg'] += $sum;
				}
			}
		}
	}

	$out = array();
	foreach ( $order as $tok ) {
		$out[] = $by_token[ $tok ];
		if ( count( $out ) >= 300 ) {
			break;
		}
	}
	set_transient( 'wi_funnel_dash_utm_chips_v1', $out, 10 * MINUTE_IN_SECONDS );
	return $out;
}

/**
 * Ampell for one campaign relative to peer median conversion.
 *
 * @param object $webinar Campaign row/object with status-ish fields.
 * @param array  $counts  wi_funnel_counts().
 * @param float  $median  Peer median of registered/reg_unique among published with traffic.
 * @return string grey|red|orange|green
 */
function wi_funnel_dashboard_ampell( $webinar, $counts, $median, $visitors_incomplete = false ) {
	$status = '';
	if ( is_object( $webinar ) ) {
		if ( isset( $webinar->status ) ) {
			$status = strtolower( (string) $webinar->status );
		} elseif ( isset( $webinar->webinar_status ) ) {
			$status = strtolower( (string) $webinar->webinar_status );
		}
	}
	$published = ( '' === $status || 'live' === $status || 'published' === $status || 'closed' === $status || 'replay' === $status );
	if ( ! $published && 'draft' === $status ) {
		return 'grey';
	}
	// Treat missing status as published (legacy campaigns).
	if ( 'draft' === $status || 'pending' === $status ) {
		return 'grey';
	}

	// The visitor count is consent-gated and can be incomplete — never claim green then.
	if ( $visitors_incomplete ) {
		return 'grey';
	}

	$reg = (int) ( $counts['registered'] ?? 0 );
	if ( $reg < 1 ) {
		return 'red';
	}
	$unique = max( 1, (int) ( $counts['reg_unique'] ?? 0 ) );
	$rate   = $reg / $unique;
	if ( $median > 0 && $rate < $median ) {
		return 'orange';
	}
	return 'green';
}

/**
 * True when free PHP memory is too small for the dashboard's aggregate build.
 *
 * Mirrors the guard in wi-mail-pulse.php: rather than risk "Allowed memory size exhausted"
 * on a host whose memory_limit sits close to the real baseline (WI dashboard RSS ~200 MB,
 * WP_MEMORY_LIMIT 40M on some hosts), we skip the heavy build and let the next request
 * refill the cache.
 *
 * @return bool
 */
function wi_funnel_dashboard_memory_tight() {
	$limit = ini_get( 'memory_limit' );
	$bytes = 0;
	if ( $limit && -1 !== (int) $limit ) {
		$bytes = (int) $limit;
		switch ( strtolower( substr( trim( (string) $limit ), -1 ) ) ) {
			case 'g':
				$bytes *= 1024 * 1024 * 1024;
				break;
			case 'm':
				$bytes *= 1024 * 1024;
				break;
			case 'k':
				$bytes *= 1024;
				break;
		}
	}
	// Fallback, wenn PHP selbst unbegrenzt meldet (WP-CLI setzt -1): das von WordPress
	// definierte Kontingent ist die ehrlichere Grenze fuer "ist hier noch Luft?".
	if ( $bytes <= 0 && defined( 'WP_MEMORY_LIMIT' ) ) {
		$bytes = (int) wp_convert_hr_to_bytes( WP_MEMORY_LIMIT );
	}
	if ( $bytes <= 0 ) {
		return false; // Wirklich unbegrenzt: nichts, wogegen wir absichern koennten.
	}
	// Reserve ~64 MB fuer die SQL-Zeilen, das SVG und das folgende Rendern.
	return ( $bytes - memory_get_usage( true ) ) < ( 64 * 1048576 );
}

/**
 * Build cached list of funnel rows for the dashboard (all campaigns, traffic-first).
 *
 * @return array{rows:array<int,array>,new_reg:int,new_purch:int}
 */
function wi_funnel_dashboard_data() {
	$cached = get_transient( 'wi_funnel_dash_v5' );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	// Speicher-Bremse: auf Staging/kleinen Limits (WP_MEMORY_LIMIT) reichte der teure Aufbau
	// am 2026-10-04, um die Seite in einen Fatal zu werfen. Lieber ein leerer Zwischenstand
	// als ein weißer Fehlerbildschirm; der nächste Aufruf mit mehr Luft füllt den Cache.
	if ( wi_funnel_dashboard_memory_tight() ) {
		return array(
			'rows'      => array(),
			'new_reg'   => 0,
			'new_purch' => 0,
			'median'    => 0.0,
			'deferred'  => true,
		);
	}

	global $wpdb;
	$table = $wpdb->prefix . 'webinarignition';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$campaigns = $wpdb->get_results( "SELECT ID, appname FROM `{$table}` ORDER BY ID DESC LIMIT 300" );
	if ( ! is_array( $campaigns ) ) {
		$campaigns = array();
	}

	$by_id = array();
	foreach ( $campaigns as $c ) {
		$wid = (int) $c->ID;
		$title = ! empty( $c->appname ) ? (string) $c->appname : ( 'Webinar #' . $wid );
		$by_id[ $wid ] = array(
			'id'     => $wid,
			'title'  => wp_html_excerpt( $title, 48, '…' ),
			'status' => '',
			'counts' => function_exists( 'wi_funnel_steps' ) ? array_fill_keys( wi_funnel_steps(), 0 ) : array(),
		);
	}

	$daily = function_exists( 'wi_funnel_daily_table' ) ? wi_funnel_daily_table() : '';
	if ( $daily && $by_id ) {
		$admin_filter = ( function_exists( 'wi_funnel_daily_has_admin_test_col' ) && wi_funnel_daily_has_admin_test_col() )
			? ' WHERE is_admin_test = 0'
			: '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$agg = $wpdb->get_results( "SELECT webinar_id, step, SUM(count) AS c FROM `{$daily}`{$admin_filter} GROUP BY webinar_id, step", ARRAY_A );
		if ( is_array( $agg ) ) {
			foreach ( $agg as $r ) {
				$wid = (int) $r['webinar_id'];
				if ( ! isset( $by_id[ $wid ] ) ) {
					continue;
				}
				$step = (string) $r['step'];
				if ( isset( $by_id[ $wid ]['counts'][ $step ] ) ) {
					$by_id[ $wid ]['counts'][ $step ] = (int) $r['c'];
				}
			}
		}
	}

	// Reset lead-ground-truth stages before querying (daily aggregates may be stale).
	foreach ( $by_id as &$reset ) {
		$reset['counts']['registered'] = 0;
		$reset['counts']['purchased'] = 0;
		$reset['counts']['live'] = 0;
	}
	unset( $reset );

	// Lead ground-truth for registered / purchased (live + evergreen).
	$wi_lead_tables = array(
		'live'      => $wpdb->prefix . 'webinarignition_leads',
		'evergreen' => $wpdb->prefix . 'webinarignition_leads_evergreen',
	);
	// #A1203: admin/self-test sign-ups are real lead rows, so every reader that takes its
	// registered count from the exact lead table owes them the same soft-exclude the per-campaign
	// readers already apply. Two bulk queries in total (one per lead-table kind) — never one per
	// campaign. The count is the number of tester leads, which is the same unit as `registered`.
	$wi_admin_leads = array( 'live' => array(), 'evergreen' => array() );
	if ( function_exists( 'wi_funnel_admin_test_lead_count_bulk' ) ) {
		$wi_all_ids = array_keys( $by_id );
		foreach ( $wi_lead_tables as $wi_kind => $wi_unused_table ) { // phpcs:ignore Generic.CodeAnalysis.UnusedVariable
			$wi_admin_leads[ $wi_kind ] = wi_funnel_admin_test_lead_count_bulk( $wi_all_ids, $wi_kind );
		}
	}
	foreach ( $wi_lead_tables as $wi_kind => $leads_table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $leads_table ) );
		if ( ! $exists ) {
			continue;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$regs = $wpdb->get_results( "SELECT app_id, COUNT(*) AS c FROM `{$leads_table}` WHERE email_bounced = 0 GROUP BY app_id", ARRAY_A );
		if ( is_array( $regs ) ) {
			foreach ( $regs as $r ) {
				$wid = (int) $r['app_id'];
				if ( isset( $by_id[ $wid ] ) ) {
					$reg_c = (int) $r['c'];
					if ( ! empty( $wi_admin_leads[ $wi_kind ][ $wid ] ) ) {
						$reg_c = max( 0, $reg_c - (int) $wi_admin_leads[ $wi_kind ][ $wid ] );
					}
					$by_id[ $wid ]['counts']['registered'] = $reg_c;
				}
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$purch = $wpdb->get_results( "SELECT app_id, COUNT(*) AS c FROM `{$leads_table}` WHERE LOWER(trk2) = 'yes' AND email_bounced = 0 GROUP BY app_id", ARRAY_A );
		if ( is_array( $purch ) ) {
			foreach ( $purch as $r ) {
				$wid = (int) $r['app_id'];
				if ( isset( $by_id[ $wid ] ) ) {
					$by_id[ $wid ]['counts']['purchased'] = (int) $r['c'];
				}
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$lives = $wpdb->get_results( "SELECT app_id, COUNT(*) AS c FROM `{$leads_table}` WHERE LOWER(event) = 'yes' AND email_bounced = 0 GROUP BY app_id", ARRAY_A );
		if ( is_array( $lives ) ) {
			foreach ( $lives as $r ) {
				$wid = (int) $r['app_id'];
				if ( isset( $by_id[ $wid ] ) ) {
					$by_id[ $wid ]['counts']['live'] = (int) $r['c'];
				}
			}
		}
	}

	foreach ( $by_id as $wid => &$item ) {
		// Consent-gated visitor counting can be a lower bound. Keep that visible before the
		// legacy clamp raises reg_unique to registered (campaigns with no visitor data at all).
		// The self-test lead count is NOT subtracted here: see wi_funnel_counts() — leads and
		// visitors are different units, and the visitor reader already filters is_admin_test = 0.
		$item['visitors_incomplete'] = ( (int) $item['counts']['reg_unique'] < (int) $item['counts']['registered'] );
		if ( (int) $item['counts']['reg_unique'] < (int) $item['counts']['registered'] ) {
			$item['counts']['reg_unique'] = (int) $item['counts']['registered'];
		}
		if ( 0 === (int) $item['counts']['watch_ok'] ) {
			$item['counts']['watch_ok'] = (int) $item['counts']['live'];
		}
	}
	unset( $item );

	$rates = array();
	$rows  = array();
	foreach ( $by_id as $row ) {
		$unique = max( 0, (int) ( $row['counts']['reg_unique'] ?? 0 ) );
		$reg    = (int) ( $row['counts']['registered'] ?? 0 );
		if ( $unique > 0 && $reg > 0 ) {
			$rates[] = $reg / $unique;
		}
		$row['score']  = $unique + $reg + (int) ( $row['counts']['purchased'] ?? 0 ) + (int) ( $row['counts']['live'] ?? 0 );
		$row['pseudo'] = (object) array( 'status' => $row['status'] );
		$rows[]        = $row;
	}

	usort(
		$rows,
		static function ( $a, $b ) {
			if ( $a['score'] === $b['score'] ) {
				return $b['id'] - $a['id'];
			}
			return $b['score'] - $a['score'];
		}
	);

	sort( $rates, SORT_NUMERIC );
	$median = 0.0;
	$n      = count( $rates );
	if ( $n > 0 ) {
		$mid    = (int) floor( ( $n - 1 ) / 2 );
		$median = ( 0 === $n % 2 ) ? ( ( $rates[ $mid ] + $rates[ $mid + 1 ] ) / 2 ) : $rates[ $mid ];
	}

	$new_purch = 0;
	if ( $daily ) {
		$since = gmdate( 'Y-m-d', time() - ( 7 * DAY_IN_SECONDS ) );
		$admin_sql = ( function_exists( 'wi_funnel_daily_has_admin_test_col' ) && wi_funnel_daily_has_admin_test_col() )
			? ' AND is_admin_test = 0'
			: '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$new_purch = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(count),0) FROM `{$daily}` WHERE step = %s AND day >= %s{$admin_sql}",
				'purchased',
				$since
			)
		);
	}
	foreach ( $rows as &$row ) {
		$row['ampell'] = wi_funnel_dashboard_ampell( $row['pseudo'], $row['counts'], $median, ! empty( $row['visitors_incomplete'] ) );
		unset( $row['pseudo'], $row['score'] );
	}
	unset( $row );

	$out = array(
		'rows'      => $rows,
		'new_reg'   => 0,
		'new_purch' => $new_purch,
		'median'    => $median,
	);
	set_transient( 'wi_funnel_dash_v5', $out, 5 * MINUTE_IN_SECONDS );
	return $out;
}

/**
 * Build SVG markup for daily series (opt-ins area + attended/sold + optional overlay).
 *
 * @param array<int,string>     $days     YYYY-MM-DD list.
 * @param array<int,int>        $primary  Primary values (opt-ins / registered).
 * @param array<int,int>        $overlay  Optional admin-test or compare-B values (same length).
 * @param string                $mode     'overlay'|'compare'|''.
 * @param array<string,mixed>   $extra    Optional series: unique, attended, sold (int lists) + aria_label.
 * @return string Safe SVG HTML (no user text).
 */
function wi_funnel_dashboard_svg( $days, $primary, $overlay = array(), $mode = '', $extra = array() ) {
	$n = count( $days );
	if ( $n < 1 ) {
		return '';
	}
	$w      = 560;
	$h      = 180;
	$pad_l  = 46;
	$pad_r  = 12;
	$pad_t  = 16;
	$pad_b  = 30;
	$plot_w = $w - $pad_l - $pad_r;
	$plot_h = $h - $pad_t - $pad_b;

	$attended = ( isset( $extra['attended'] ) && is_array( $extra['attended'] ) ) ? $extra['attended'] : array();
	$sold     = ( isset( $extra['sold'] ) && is_array( $extra['sold'] ) ) ? $extra['sold'] : array();
	$unique   = ( isset( $extra['unique'] ) && is_array( $extra['unique'] ) ) ? $extra['unique'] : array();
	// Shared chart: the dashboard widget names itself, the single-campaign callers keep the
	// previous wording. Default follows the visible caption ("Registered") so screen readers
	// agree with the label on the campaign funnel.
	$aria_label = ( isset( $extra['aria_label'] ) && is_string( $extra['aria_label'] ) && '' !== $extra['aria_label'] ) ? $extra['aria_label'] : __( 'Registered over time', 'webinar-ignition' );

	// #A1BUCKET: at most ~14 points. 7 days keep one point per day, 30 days become 3-day
	// buckets, longer ranges wider ones. Values are summed, so peaks and totals stay exact —
	// the chart just stops drawing one marker per day along the zero line.
	$bucket_len = ( $n > 14 ) ? (int) ceil( $n / 14 ) : 1;
	$buckets    = array();
	for ( $bi = 0; $bi < $n; $bi += $bucket_len ) {
		$buckets[] = array( $bi, min( $n - 1, $bi + $bucket_len - 1 ) );
	}
	$bucket_start_days = array();
	$bucket_titles     = array();
	foreach ( $buckets as $bucket ) {
		$from_day            = isset( $days[ $bucket[0] ] ) ? (string) $days[ $bucket[0] ] : '';
		$to_day              = isset( $days[ $bucket[1] ] ) ? (string) $days[ $bucket[1] ] : '';
		$bucket_start_days[] = $from_day;
		$from_ts             = ( '' !== $from_day ) ? strtotime( $from_day . ' UTC' ) : 0;
		$to_ts               = ( '' !== $to_day ) ? strtotime( $to_day . ' UTC' ) : 0;
		// Hover shows the bucket's range, not a single day, once a point covers several days.
		if ( 0 === $to_ts || $from_ts === $to_ts ) {
			$bucket_titles[] = gmdate( 'M j, Y', (int) $from_ts );
		} elseif ( gmdate( 'Y-m', (int) $from_ts ) === gmdate( 'Y-m', (int) $to_ts ) ) {
			$bucket_titles[] = gmdate( 'M j', (int) $from_ts ) . ' – ' . gmdate( 'j, Y', (int) $to_ts );
		} else {
			$bucket_titles[] = gmdate( 'M j', (int) $from_ts ) . ' – ' . gmdate( 'M j, Y', (int) $to_ts );
		}
	}
	$bucket_sum = static function ( $vals ) use ( $buckets, $n ) {
		if ( ! is_array( $vals ) || count( $vals ) !== $n ) {
			return null;
		}
		$out = array();
		foreach ( $buckets as $bucket ) {
			$sum = 0;
			for ( $i = $bucket[0]; $i <= $bucket[1]; $i++ ) {
				$sum += (int) ( $vals[ $i ] ?? 0 );
			}
			$out[] = $sum;
		}
		return $out;
	};
	$summed_primary  = $bucket_sum( $primary );
	$summed_unique   = $bucket_sum( $unique );
	$summed_attended = $bucket_sum( $attended );
	$summed_sold     = $bucket_sum( $sold );
	$summed_overlay  = $bucket_sum( $overlay );
	if ( null !== $summed_primary ) {
		$n        = count( $buckets );
		$primary  = $summed_primary;
		$unique   = ( null !== $summed_unique ) ? $summed_unique : array();
		$attended = ( null !== $summed_attended ) ? $summed_attended : array();
		$sold     = ( null !== $summed_sold ) ? $summed_sold : array();
		$overlay  = ( null !== $summed_overlay ) ? $summed_overlay : array();
		$days     = $bucket_start_days;
	}

	$max = 1;
	foreach ( $primary as $v ) {
		$max = max( $max, (int) $v );
	}
	foreach ( $unique as $v ) {
		$max = max( $max, (int) $v );
	}
	foreach ( $attended as $v ) {
		$max = max( $max, (int) $v );
	}
	foreach ( $sold as $v ) {
		$max = max( $max, (int) $v );
	}
	if ( is_array( $overlay ) ) {
		foreach ( $overlay as $v ) {
			$max = max( $max, (int) $v );
		}
	}

	// #A1LANES: several series can hold the same value in one bucket — usually 0. Drawn exactly
	// on top of each other only the last one would be visible, which reads as a series that
	// "starts out of nowhere". So coinciding points get a small upward lane (4 plot units),
	// in legend order, for the line and its marker alike. Values stay the real ones: the hover
	// rows and every KPI keep reading the raw series.
	$draw_primary  = is_array( $primary ) ? $primary : array();
	$draw_attended = is_array( $attended ) ? $attended : array();
	$draw_sold     = is_array( $sold ) ? $sold : array();
	$draw_unique   = is_array( $unique ) ? $unique : array();
	if ( $max > 0 && $n > 0 ) {
		$lane_unit = ( 4 * $max ) / max( 1, $plot_h );
		$lane_offs = array();
		for ( $li = 0; $li < $n; $li++ ) {
			$lane_seen = array();
			foreach ( array(
				'unique'     => $draw_unique,
				'registered' => $draw_primary,
				'attended'   => $draw_attended,
				'sold'       => $draw_sold,
			) as $lane_key => $lane_vals ) {
				if ( ! is_array( $lane_vals ) || count( $lane_vals ) !== $n ) {
					continue;
				}
				$lane_v = (int) $lane_vals[ $li ];
				$lane_c = isset( $lane_seen[ $lane_v ] ) ? (int) $lane_seen[ $lane_v ] : 0;
				$lane_seen[ $lane_v ] = $lane_c + 1;
				if ( $lane_c > 0 ) {
					$lane_offs[ $lane_key ][ $li ] = $lane_c * $lane_unit;
				}
			}
		}
		foreach ( $lane_offs as $lane_key => $lane_rows ) {
			foreach ( $lane_rows as $lane_i => $lane_add ) {
				if ( 'registered' === $lane_key ) {
					$draw_primary[ $lane_i ] = $draw_primary[ $lane_i ] + $lane_add;
				} elseif ( 'attended' === $lane_key ) {
					$draw_attended[ $lane_i ] = $draw_attended[ $lane_i ] + $lane_add;
				} elseif ( 'unique' === $lane_key ) {
					$draw_unique[ $lane_i ] = $draw_unique[ $lane_i ] + $lane_add;
				} else {
					$draw_sold[ $lane_i ] = $draw_sold[ $lane_i ] + $lane_add;
				}
			}
		}
	}

	$x_at = static function ( $i ) use ( $n, $pad_l, $plot_w ) {
		if ( $n <= 1 ) {
			return $pad_l + ( $plot_w / 2 );
		}
		return $pad_l + ( ( $i / ( $n - 1 ) ) * $plot_w );
	};
	$y_at = static function ( $v ) use ( $pad_t, $plot_h, $max ) {
		return $pad_t + $plot_h - ( ( (float) $v / max( 1, (float) $max ) ) * $plot_h );
	};

	$pts_for = static function ( $vals ) use ( $n, $x_at, $y_at ) {
		$op = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$op[] = array( $x_at( $i ), $y_at( $vals[ $i ] ?? 0 ) );
		}
		return $op;
	};

	// #A1SPLINE: same rounded line as the A/B chart (Chart.js tension 0.25 → splineCurve
	// helper), so the funnel no longer looks angular next to the split-test chart.
	$sp_tension = 0.25;
	$sp_spline  = static function ( $pts ) use ( $sp_tension ) {
		$count = count( $pts );
		if ( $count < 1 ) {
			return '';
		}
		$fmt = static function ( $p ) {
			return round( $p[0], 2 ) . ' ' . round( $p[1], 2 );
		};
		if ( $count < 2 ) {
			return 'M ' . $fmt( $pts[0] );
		}
		$cp = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$prev = $pts[ max( 0, $i - 1 ) ];
			$cur  = $pts[ $i ];
			$next = $pts[ min( $count - 1, $i + 1 ) ];
			$d01  = sqrt( pow( $cur[0] - $prev[0], 2 ) + pow( $cur[1] - $prev[1], 2 ) );
			$d12  = sqrt( pow( $next[0] - $cur[0], 2 ) + pow( $next[1] - $cur[1], 2 ) );
			$sum  = $d01 + $d12;
			$fa   = ( $sum > 0 ) ? ( $sp_tension * ( $d01 / $sum ) ) : 0;
			$fb   = ( $sum > 0 ) ? ( $sp_tension * ( $d12 / $sum ) ) : 0;
			$cp[ $i ] = array(
				'p1' => array( $cur[0] - ( $fa * ( $next[0] - $prev[0] ) ), $cur[1] - ( $fa * ( $next[1] - $prev[1] ) ) ),
				'p2' => array( $cur[0] + ( $fb * ( $next[0] - $prev[0] ) ), $cur[1] + ( $fb * ( $next[1] - $prev[1] ) ) ),
			);
		}
		$path = 'M ' . $fmt( $pts[0] );
		for ( $i = 1; $i < $count; $i++ ) {
			$path .= ' C ' . $fmt( $cp[ $i - 1 ]['p2'] ) . ' ' . $fmt( $cp[ $i ]['p1'] ) . ' ' . $fmt( $pts[ $i ] );
		}
		return $path;
	};

	$primary_path  = $sp_spline( $pts_for( $draw_primary ) );
	$area          = ( '' !== $primary_path )
		? $primary_path . ' L ' . round( $x_at( $n - 1 ), 2 ) . ' ' . round( $y_at( 0 ), 2 )
			. ' L ' . round( $x_at( 0 ), 2 ) . ' ' . round( $y_at( 0 ), 2 ) . ' Z'
		: '';
	$attended_path = ( count( $attended ) === $n ) ? $sp_spline( $pts_for( $draw_attended ) ) : '';
	$sold_path     = ( count( $sold ) === $n ) ? $sp_spline( $pts_for( $draw_sold ) ) : '';
	$unique_path   = ( count( $unique ) === $n ) ? $sp_spline( $pts_for( $draw_unique ) ) : '';
	$overlay_pts   = '';
	if ( is_array( $overlay ) && count( $overlay ) === $n ) {
		$overlay_pts = $sp_spline( $pts_for( $overlay ) );
	}

	// Tick labels: first, mid, last.
	$ticks = array( 0 );
	if ( $n > 2 ) {
		$ticks[] = (int) floor( ( $n - 1 ) / 2 );
	}
	if ( $n > 1 ) {
		$ticks[] = $n - 1;
	}
	$ticks = array_values( array_unique( $ticks ) );

	// #A1CROSS: graph-paper look — only small crosses where a coarse day column meets a
	// coarse value row. No full grid lines (no boxes) and no millimetre sub-grid: one
	// "nice unit", about a dozen day columns and three value rows (0, mid, max).
	$grid_step = ( $n > 1 ) ? max( 1, (int) round( ( $n - 1 ) / 12 ) ) : 1;
	$grid_cols = array();
	for ( $gi = 0; $gi < $n; $gi += $grid_step ) {
		$grid_cols[] = $gi;
	}
	if ( end( $grid_cols ) !== ( $n - 1 ) ) {
		$grid_cols[] = $n - 1;
	}
	$grid_rows = array( 0 );
	if ( $max > 1 ) {
		$grid_rows[] = (int) round( $max / 2 );
	}
	if ( $max > 0 ) {
		$grid_rows[] = $max;
	}
	$grid_rows = array_values( array_unique( $grid_rows ) );

	$cross_arm = 3;
	$crosses   = array();
	foreach ( $grid_rows as $cross_row ) {
		$cy = $y_at( $cross_row );
		foreach ( $grid_cols as $cross_col ) {
			$cx        = $x_at( $cross_col );
			$crosses[] = 'M ' . round( $cx - $cross_arm, 2 ) . ' ' . round( $cy, 2 ) . ' H ' . round( $cx + $cross_arm, 2 )
				. ' M ' . round( $cx, 2 ) . ' ' . round( $cy - $cross_arm, 2 ) . ' V ' . round( $cy + $cross_arm, 2 );
		}
	}

	// A/B look: every series carries a connected line AND a marker on each day. Markers are
	// solid in the series colour with a thin white ring (like the split-test chart) — a white
	// filled marker became invisible white blobs wherever several series share the zero line.
	// The marker group reuses the legend's series class so hiding a series hides both.
	$markers_for = static function ( $vals, $series, $color, $strict = true ) use ( $n, $x_at, $y_at ) {
		if ( ! is_array( $vals ) || ( $strict && count( $vals ) !== $n ) ) {
			return '';
		}
		$out = '<g class="wi-fd-series wi-fd-points wi-fd-series--' . esc_attr( $series ) . '" data-series="' . esc_attr( $series ) . '">';
		for ( $i = 0; $i < $n; $i++ ) {
			$out .= '<circle cx="' . esc_attr( (string) round( $x_at( $i ), 2 ) ) . '" cy="' . esc_attr( (string) round( $y_at( $vals[ $i ] ?? 0 ), 2 ) ) . '" r="3.4" fill="' . esc_attr( $color ) . '" stroke="#ffffff" stroke-width="1.3"/>';
		}
		return $out . '</g>';
	};

	$markers_registered = $markers_for( $draw_primary, 'registered', '#2271b1', false );
	$markers_attended   = $markers_for( $draw_attended, 'attended', '#d9822b' );
	$markers_sold       = $markers_for( $draw_sold, 'sold', '#1f8f45' );
	$markers_unique     = $markers_for( $draw_unique, 'unique', '#7c3aed' );

	// #A1HOVER: per-day hover data like the A/B chart — built from the SVG itself (inline
	// <style> + transparent day columns), so it needs no JS, survives the AJAX refresh and
	// also works on pages that never load the dashboard script (campaign funnel, console).
	// Tooltip rows follow the SAME order and labels as the legend chips below the chart
	// (Unique visitors · Registered · Attended · Sold), so the hover never disagrees with the
	// chips. The "Registered" series keeps its old tracking key (`registered`) and colour.
	$tip_rows = array();
	if ( count( $unique ) === $n ) {
		$tip_rows[] = array(
			'series' => 'unique',
			'label'  => __( 'Unique visitors', 'webinar-ignition' ),
			'color'  => '#7c3aed',
			'vals'   => $unique,
		);
	}
	$tip_rows[] = array(
		'series' => 'registered',
		'label'  => __( 'Registered', 'webinar-ignition' ),
		'color'  => '#2271b1',
		'vals'   => is_array( $primary ) ? $primary : array(),
	);
	if ( count( $attended ) === $n ) {
		$tip_rows[] = array(
			'series' => 'attended',
			'label'  => __( 'Attended', 'webinar-ignition' ),
			'color'  => '#d9822b',
			'vals'   => $attended,
		);
	}
	if ( count( $sold ) === $n ) {
		$tip_rows[] = array(
			'series' => 'sold',
			'label'  => __( 'Sold', 'webinar-ignition' ),
			'color'  => '#1f8f45',
			'vals'   => $sold,
		);
	}
	if ( '' !== $overlay_pts ) {
		$tip_rows[] = array(
			'series' => 'overlay',
			'label'  => 'compare' === $mode ? __( 'Compare period', 'webinar-ignition' ) : __( 'Your test activity', 'webinar-ignition' ),
			'color'  => 'compare' === $mode ? '#6366f1' : '#f59e0b',
			'vals'   => is_array( $overlay ) ? $overlay : array(),
		);
	}

	// Box width follows the longest line, so a range title ("Aug 19 – 27, 2026") never spills
	// out of the dark box.
	$wi_tip_chars = static function ( $s ) {
		return function_exists( 'mb_strlen' ) ? (int) mb_strlen( (string) $s ) : (int) strlen( (string) $s );
	};
	$tip_need = 0;
	foreach ( $bucket_titles as $wi_bt ) {
		$tip_need = max( $tip_need, (int) round( $wi_tip_chars( $wi_bt ) * 9.6 ) + 24 );
	}
	foreach ( $tip_rows as $wi_tr ) {
		$wi_val_len = 0;
		foreach ( (array) $wi_tr['vals'] as $wi_v ) {
			$wi_val_len = max( $wi_val_len, $wi_tip_chars( number_format_i18n( (int) $wi_v ) ) );
		}
		$tip_need = max( $tip_need, (int) round( ( $wi_tip_chars( $wi_tr['label'] ) + 2 + $wi_val_len ) * 8.6 ) + 40 );
	}
	$tip_w    = (int) min( 330, max( 150, $tip_need ) );
	$tip_rowh = 20;
	$tip_h    = 12 + 20 + ( count( $tip_rows ) * $tip_rowh ) + 8;
	$hot_half = ( $n > 1 ) ? ( ( $x_at( 1 ) - $x_at( 0 ) ) / 2 ) : ( $plot_w / 2 );
	$hots     = array();
	for ( $hi = 0; $hi < $n; $hi++ ) {
		$hpx = $x_at( $hi );
		$hl  = max( $pad_l, $hpx - $hot_half );
		$hr  = min( $w - $pad_r, $hpx + $hot_half );
		$tipx = ( $hpx + 8 + $tip_w <= $w - $pad_r ) ? ( $hpx + 8 ) : ( $hpx - 8 - $tip_w );
		$tipx = max( $pad_l, min( $tipx, $w - $pad_r - $tip_w ) );
		$tipy = $pad_t + 2;
		$hday = isset( $bucket_titles[ $hi ] ) ? (string) $bucket_titles[ $hi ] : '';

		$tip  = '<g class="wi-fd-tip" aria-hidden="true" transform="translate(' . round( $tipx, 2 ) . ' ' . round( $tipy, 2 ) . ')">'
			. '<rect class="wi-fd-tip__bg" width="' . esc_attr( (string) $tip_w ) . '" height="' . esc_attr( (string) $tip_h ) . '" rx="4"/>'
			. '<text class="wi-fd-tip__title" x="11" y="23">' . esc_html( $hday ) . '</text>';
		$rowy = 43;
		foreach ( $tip_rows as $tip_row ) {
			$row_cls = 'wi-fd-tip__row--' . $tip_row['series'];
			$tip    .= '<rect class="' . esc_attr( $row_cls ) . '" x="11" y="' . esc_attr( (string) ( $rowy - 11 ) ) . '" width="8" height="8" rx="1.5" fill="' . esc_attr( $tip_row['color'] ) . '"/>'
				. '<text class="wi-fd-tip__row ' . esc_attr( $row_cls ) . '" x="25" y="' . esc_attr( (string) $rowy ) . '">'
				. esc_html( $tip_row['label'] . ': ' . number_format_i18n( (int) ( $tip_row['vals'][ $hi ] ?? 0 ) ) )
				. '</text>';
			$rowy += $tip_rowh;
		}
		$tip .= '</g>';

		$hots[] = '<g class="wi-fd-hot">'
			. '<rect class="wi-fd-hot__area" x="' . round( $hl, 2 ) . '" y="' . esc_attr( (string) $pad_t ) . '" width="' . round( max( 1, $hr - $hl ), 2 ) . '" height="' . esc_attr( (string) $plot_h ) . '" fill="transparent" pointer-events="all"/>'
			. '<line class="wi-fd-hot__line" x1="' . round( $hpx, 2 ) . '" y1="' . esc_attr( (string) $pad_t ) . '" x2="' . round( $hpx, 2 ) . '" y2="' . esc_attr( (string) ( $pad_t + $plot_h ) ) . '"/>'
			. $tip
			. '</g>';
	}

	// Keep the top axis label inside the left padding even for long totals (e.g. 12.000).
	$y_label = number_format_i18n( $max );
	$y_font  = min( 18, max( 9, (int) floor( 68 / max( 1, strlen( $y_label ) ) ) ) );

	// #A1ZORDER: all three series share the zero line, but only one of them can win a single
	// pixel row — whichever is painted last hides the others there, which reads as a "gap" in
	// a series that does have activity elsewhere. So: drop series that are completely empty in
	// this window (their legend entry and hover row stay) and paint the busiest series last.
	$draw_series = array();
	if ( '' !== $primary_path ) {
		$draw_series[] = array(
			'key'     => 'registered',
			'path'    => $primary_path,
			'color'   => '#2271b1',
			'width'   => 2.5,
			'sum'     => array_sum( (array) $primary ),
			'markers' => $markers_registered,
			'area'    => $area,
		);
	}
	if ( '' !== $attended_path ) {
		$draw_series[] = array(
			'key'     => 'attended',
			'path'    => $attended_path,
			'color'   => '#d9822b',
			'width'   => 2.25,
			'sum'     => array_sum( (array) $attended ),
			'markers' => $markers_attended,
			'area'    => '',
		);
	}
	if ( '' !== $sold_path ) {
		$draw_series[] = array(
			'key'     => 'sold',
			'path'    => $sold_path,
			'color'   => '#1f8f45',
			'width'   => 2.25,
			'sum'     => array_sum( (array) $sold ),
			'markers' => $markers_sold,
			'area'    => '',
		);
	}
	// Unique visitors: top line, own colour, markers — and deliberately no area, so the
	// registered area stays the single filled series.
	if ( '' !== $unique_path ) {
		$draw_series[] = array(
			'key'     => 'unique',
			'path'    => $unique_path,
			'color'   => '#7c3aed',
			'width'   => 2.25,
			'sum'     => array_sum( (array) $unique ),
			'markers' => $markers_unique,
			'area'    => '',
		);
	}
	$draw_has_activity = false;
	foreach ( $draw_series as $wi_ds ) {
		if ( $wi_ds['sum'] > 0 ) {
			$draw_has_activity = true;
			break;
		}
	}
	if ( $draw_has_activity ) {
		$draw_series = array_values(
			array_filter(
				$draw_series,
				static function ( $wi_ds ) {
					return $wi_ds['sum'] > 0;
				}
			)
		);
	}
	usort(
		$draw_series,
		static function ( $wi_a, $wi_b ) {
			return $wi_a['sum'] <=> $wi_b['sum'];
		}
	);

	ob_start();
	?>
	<?php
	/*
	 * The chart used to be stretched into any card width with preserveAspectRatio="none"
	 * (measured 2026-11-07: card 1250 px wide, CSS max-height 140 px, so a 560x180 drawing was
	 * rendered as 1250x140). Text and strokes were stretched horizontally and the axis labels
	 * came out huge and wide. The drawing now keeps its own ratio, never grows past its natural
	 * width, and only gets smaller on narrow pages.
	 */
	?>
	<svg class="wi-fd-svg" width="<?php echo esc_attr( (string) $w ); ?>" height="<?php echo esc_attr( (string) $h ); ?>" viewBox="0 0 <?php echo esc_attr( (string) $w ); ?> <?php echo esc_attr( (string) $h ); ?>" role="img" aria-label="<?php echo esc_attr( $aria_label ); ?>" preserveAspectRatio="xMidYMid meet">
		<style>
			.wi-fd-hot__line { opacity: 0; stroke: #98a2b3; stroke-width: 1; stroke-dasharray: 3 3; }
			.wi-fd-hot:hover .wi-fd-hot__line { opacity: 1; }
			.wi-fd-tip { opacity: 0; pointer-events: none; }
			.wi-fd-hot:hover .wi-fd-tip { opacity: 1; }
			.wi-fd-tip__bg { fill: rgba(17, 24, 39, 0.92); }
			.wi-fd-tip__title { fill: #ffffff; font-size: 17px; font-weight: 600; }
			.wi-fd-tip__row { fill: #e5e7eb; font-size: 16px; }
			.wi-fd-svg.is-off-registered .wi-fd-tip__row--registered,
			.wi-fd-svg.is-off-unique .wi-fd-tip__row--unique,
			.wi-fd-svg.is-off-attended .wi-fd-tip__row--attended,
			.wi-fd-svg.is-off-sold .wi-fd-tip__row--sold,
			.wi-fd-svg.is-off-overlay .wi-fd-tip__row--overlay { display: none; }
		</style>
		<defs>
			<linearGradient id="wiFdArea" x1="0" y1="0" x2="0" y2="1">
				<stop offset="0%" stop-color="#2271b1" stop-opacity="0.32"/>
				<stop offset="100%" stop-color="#2271b1" stop-opacity="0.02"/>
			</linearGradient>
			<clipPath id="wiFdClip">
				<rect x="<?php echo esc_attr( (string) $pad_l ); ?>" y="<?php echo esc_attr( (string) $pad_t ); ?>" width="<?php echo esc_attr( (string) $plot_w ); ?>" height="<?php echo esc_attr( (string) $plot_h ); ?>"/>
			</clipPath>
		</defs>
		<line x1="<?php echo esc_attr( (string) $pad_l ); ?>" y1="<?php echo esc_attr( (string) ( $pad_t + $plot_h ) ); ?>" x2="<?php echo esc_attr( (string) ( $w - $pad_r ) ); ?>" y2="<?php echo esc_attr( (string) ( $pad_t + $plot_h ) ); ?>" stroke="#e4e7ec" stroke-width="1"/>
		<g clip-path="url(#wiFdClip)">
			<?php foreach ( $draw_series as $wi_series ) : ?>
				<?php if ( '' !== $wi_series['area'] ) : ?>
			<path class="wi-fd-series wi-fd-series--registered" data-series="registered" d="<?php echo esc_attr( $wi_series['area'] ); ?>" fill="url(#wiFdArea)"/>
				<?php endif; ?>
			<?php endforeach; ?>
			<path class="wi-fd-grid" fill="none" stroke="#d8dce2" stroke-width="1" stroke-linecap="round" d="<?php echo esc_attr( implode( ' ', $crosses ) ); ?>"/>
			<?php foreach ( $draw_series as $wi_series ) : ?>
			<path class="wi-fd-series wi-fd-series--<?php echo esc_attr( $wi_series['key'] ); ?>" data-series="<?php echo esc_attr( $wi_series['key'] ); ?>" fill="none" stroke="<?php echo esc_attr( $wi_series['color'] ); ?>" stroke-width="<?php echo esc_attr( (string) $wi_series['width'] ); ?>" stroke-linejoin="round" stroke-linecap="round" d="<?php echo esc_attr( $wi_series['path'] ); ?>"/>
			<?php endforeach; ?>
			<?php if ( '' !== $overlay_pts ) : ?>
				<path class="wi-fd-series wi-fd-series--overlay" data-series="overlay" fill="none" stroke="<?php echo 'compare' === $mode ? '#6366f1' : '#f59e0b'; ?>" stroke-width="2" stroke-dasharray="5 4" stroke-linejoin="round" d="<?php echo esc_attr( $overlay_pts ); ?>"/>
			<?php endif; ?>
		</g>
		<?php
		// Markers stay outside the clip (a point on the zero line keeps its full circle) and keep
		// the same order as the lines, so the busiest series is on top in both layers.
		foreach ( $draw_series as $wi_series ) {
			echo $wi_series['markers']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ints + fixed colors only.
		}
		?>
		<?php foreach ( $ticks as $ti ) : ?>
			<?php
			$label = isset( $days[ $ti ] ) ? gmdate( 'M j', strtotime( $days[ $ti ] . ' UTC' ) ) : '';
			$tx    = $x_at( $ti );
			?>
			<text x="<?php echo esc_attr( (string) round( $tx, 1 ) ); ?>" y="<?php echo esc_attr( (string) ( $h - 9 ) ); ?>" text-anchor="middle" font-size="18" fill="#667085"><?php echo esc_html( $label ); ?></text>
		<?php endforeach; ?>
		<text x="<?php echo esc_attr( (string) ( $pad_l - 6 ) ); ?>" y="<?php echo esc_attr( (string) ( $pad_t + 4 ) ); ?>" text-anchor="end" font-size="<?php echo esc_attr( (string) $y_font ); ?>" fill="#667085"><?php echo esc_html( $y_label ); ?></text>
		<text x="<?php echo esc_attr( (string) ( $pad_l - 6 ) ); ?>" y="<?php echo esc_attr( (string) ( $pad_t + $plot_h ) ); ?>" text-anchor="end" font-size="18" fill="#667085">0</text>
		<?php echo implode( '', $hots ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ints, dates and fixed colors only. ?>
	</svg>
	<?php
	return (string) ob_get_clean();
}

/**
 * Pack chart + KPI payload for a preset or custom range (shared by render + AJAX).
 *
 * @param string      $preset Preset key.
 * @param string|null $from   Optional custom from.
 * @param string|null $to     Optional custom to.
 * @param string|null $b_from Optional compare B from.
 * @param string|null $b_to   Optional compare B to.
 * @return array<string,mixed>
 */
function wi_funnel_dashboard_series_payload( $preset = '30', $from = null, $to = null, $b_from = null, $b_to = null, $utm_tokens = array() ) {
	// #A1UTMF: optional UTM filter tokens (AND) — chips on the dashboard widget. Normalized
	// up front so equivalent input always maps to the same cache key below.
	$utm_tokens = array_values( array_filter( array_map( 'strval', (array) $utm_tokens ), 'strlen' ) );
	$utm_tokens = array_map( function ( $t ) {
		return substr( trim( strtolower( $t ) ), 0, 64 );
	}, $utm_tokens );
	$utm_tokens = array_values( array_filter( $utm_tokens, 'strlen' ) );

	// #A1FDSLOW: the payload only depends on the arguments plus the admin's language, so a short
	// transient takes the repeated aggregate queries off the dashboard/AJAX path. The language
	// belongs in the key: the payload carries locale-dependent markup (SVG hover labels,
	// aria_label, number_format_i18n). Nothing account-specific beyond that goes into key or
	// value. The 5-minute rows cache (wi_funnel_dash_v5) stays where it is.
	$cache_locale = function_exists( 'get_user_locale' )
		? (string) get_user_locale()
		: ( function_exists( 'get_locale' ) ? (string) get_locale() : '' );
	$cache_key = 'wi_fd_payload_v1_' . md5(
		wp_json_encode(
			array(
				'preset' => (string) $preset,
				'from'   => is_string( $from ) ? $from : '',
				'to'     => is_string( $to ) ? $to : '',
				'b_from' => is_string( $b_from ) ? $b_from : '',
				'b_to'   => is_string( $b_to ) ? $b_to : '',
				'utm'    => $utm_tokens,
				'locale' => $cache_locale,
			)
		)
	);
	$cache_hit = get_transient( $cache_key );
	if ( is_array( $cache_hit ) ) {
		return $cache_hit;
	}

	if ( is_string( $from ) && is_string( $to ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) && $from <= $to ) {
		$range = array(
			'from'   => $from,
			'to'     => $to,
			'preset' => 'custom',
		);
	} else {
		$range = function_exists( 'wi_funnel_resolve_range' ) ? wi_funnel_resolve_range( $preset ) : array(
			'from'   => gmdate( 'Y-m-d', current_time( 'timestamp' ) - ( 29 * DAY_IN_SECONDS ) ),
			'to'     => current_time( 'Y-m-d' ),
			'preset' => '30',
		);
	}

	$pack = function_exists( 'wi_funnel_site_series' )
		? wi_funnel_site_series( $range['from'], $range['to'], array( 'reg_unique', 'registered', 'live', 'purchased' ), 0, 0, $utm_tokens )
		: array(
			'days'   => array(),
			'series' => array(),
		);
	$admin = function_exists( 'wi_funnel_site_series' )
		? wi_funnel_site_series( $range['from'], $range['to'], array( 'registered' ), 1, 0, $utm_tokens )
		: array(
			'days'   => array(),
			'series' => array(),
		);
	$kpis  = function_exists( 'wi_funnel_site_kpis' )
		? wi_funnel_site_kpis( $range['from'], $range['to'], $range['preset'], $utm_tokens )
		: array(
			'unique'     => 0,
			'registered' => 0,
			'attended'   => 0,
			'sold'       => 0,
		);

	$primary  = isset( $pack['series']['registered'] ) ? $pack['series']['registered'] : array();
	// Unique visitors are the top funnel row and the honest lower bound of the chart.
	$unique   = isset( $pack['series']['reg_unique'] ) ? $pack['series']['reg_unique'] : array();
	// KPI "attended" uses the live funnel step (same as CSV export).
	$attended = isset( $pack['series']['live'] ) ? $pack['series']['live'] : array();
	$sold     = isset( $pack['series']['purchased'] ) ? $pack['series']['purchased'] : array();
	$overlay  = isset( $admin['series']['registered'] ) ? $admin['series']['registered'] : array();
	$has_admin = false;
	foreach ( $overlay as $v ) {
		if ( (int) $v > 0 ) {
			$has_admin = true;
			break;
		}
	}

	$compare = null;
	$deltas  = null;
	if ( is_string( $b_from ) && is_string( $b_to ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $b_from ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $b_to ) && $b_from <= $b_to ) {
		$pack_b = wi_funnel_site_series( $b_from, $b_to, array( 'registered', 'live', 'purchased' ), 0, 0, $utm_tokens );
		$kpis_b = wi_funnel_site_kpis( $b_from, $b_to, 'custom', $utm_tokens );
		// Align compare B onto A's day count by resampling ends (same length pad).
		$b_vals = isset( $pack_b['series']['registered'] ) ? $pack_b['series']['registered'] : array();
		$n_a    = count( $primary );
		$n_b    = count( $b_vals );
		$aligned = array_fill( 0, $n_a, 0 );
		if ( $n_a > 0 && $n_b > 0 ) {
			for ( $i = 0; $i < $n_a; $i++ ) {
				$src = (int) round( ( $i / max( 1, $n_a - 1 ) ) * ( $n_b - 1 ) );
				$aligned[ $i ] = (int) ( $b_vals[ $src ] ?? 0 );
			}
		}
		$overlay   = $aligned;
		$has_admin = false;
		$compare   = array(
			'from' => $b_from,
			'to'   => $b_to,
			'kpis' => $kpis_b,
		);
		$deltas = array();
		foreach ( array( 'unique', 'registered', 'attended', 'sold' ) as $k ) {
			$a = (int) ( $kpis[ $k ] ?? 0 );
			$b = (int) ( $kpis_b[ $k ] ?? 0 );
			$deltas[ $k ] = ( 0 === $b ) ? ( $a > 0 ? 100 : 0 ) : (int) round( ( ( $a - $b ) / $b ) * 100 );
		}
	}

	$sum_series = 0;
	foreach ( array( $unique, $primary, $attended, $sold ) as $series_vals ) {
		foreach ( $series_vals as $v ) {
			$sum_series += (int) $v;
		}
	}

	$svg_mode = $compare ? 'compare' : ( $has_admin ? 'overlay' : '' );
	$svg      = wi_funnel_dashboard_svg(
		$pack['days'],
		$primary,
		( $has_admin || $compare ) ? $overlay : array(),
		$svg_mode,
		array(
			'unique'     => $unique,
			'attended'   => $attended,
			'sold'       => $sold,
			'aria_label' => __( 'Stats over all webinars', 'webinar-ignition' ),
		)
	);

	$out = array(
		'range'      => $range,
		'days'       => $pack['days'],
		'primary'    => $primary,
		'registered' => $primary,
		'unique'     => $unique,
		'attended'   => $attended,
		'sold'       => $sold,
		'kpis'       => $kpis,
		'deltas'     => $deltas,
		'compare'    => $compare,
		'has_admin'  => $has_admin,
		'svg'        => $svg,
		'empty'      => ( 0 === $sum_series && empty( $compare ) ),
	);
	set_transient( $cache_key, $out, MINUTE_IN_SECONDS );
	return $out;
}

/**
 * AJAX: refresh chart/KPIs for preset, custom range, or compare (P1).
 *
 * @return void
 */
function wi_funnel_dash_series_ajax() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
	}
	check_ajax_referer( 'wi_funnel_dash_series', 'nonce' );

	// #A1FDFAST: no self-imposed 2-second rate limit here. The handler is nonce- and
	// capability-protected, and a rapid preset/range/UTM click is exactly what an admin does —
	// the old set_transient/get_transient pair answered the second click with HTTP 429, which
	// the client silently dropped, so the chart looked "stuck". The payload cache below makes
	// quick consecutive calls cheap instead of blocking them.

	$preset = isset( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : '7';
	if ( 'custom' === $preset ) {
		// #A1PRESET: a custom range must not overwrite the remembered preset.
		$preset = '7';
	} elseif ( in_array( $preset, array( '7', '30', '90', 'lifetime' ), true ) ) {
		update_user_option( get_current_user_id(), 'wi_funnel_dash_preset', $preset, true );
	} else {
		$preset = '7';
	}
	$from   = isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : null;
	$to     = isset( $_POST['to'] ) ? sanitize_text_field( wp_unslash( $_POST['to'] ) ) : null;
	$b_from = isset( $_POST['b_from'] ) ? sanitize_text_field( wp_unslash( $_POST['b_from'] ) ) : null;
	$b_to   = isset( $_POST['b_to'] ) ? sanitize_text_field( wp_unslash( $_POST['b_to'] ) ) : null;

	// #A1UTMF: optional UTM chips (AND) — one 'utm' per active chip.
	$utm_tokens = array();
	if ( isset( $_POST['utm'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		foreach ( (array) wp_unslash( $_POST['utm'] ) as $raw_utm ) {
			if ( is_string( $raw_utm ) ) {
				$t = trim( strtolower( $raw_utm ) );
				if ( '' !== $t && ! in_array( $t, $utm_tokens, true ) ) {
					$utm_tokens[] = substr( $t, 0, 64 );
				}
			}
		}
	}

	$payload = wi_funnel_dashboard_series_payload( $preset, $from, $to, $b_from, $b_to, $utm_tokens );
	wp_send_json_success( $payload );
}
add_action( 'wp_ajax_wi_funnel_dash_series', 'wi_funnel_dash_series_ajax' );

/**
 * AJAX: CSV export of site-wide series (P2).
 *
 * @return void
 */
function wi_funnel_dash_export_csv_ajax() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Forbidden', 'webinar-ignition' ), 403 );
	}
	check_ajax_referer( 'wi_funnel_dash_series', 'nonce' );

	$preset = isset( $_GET['preset'] ) ? sanitize_key( wp_unslash( $_GET['preset'] ) ) : '30';
	$from   = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : null;
	$to     = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : null;
	$payload = wi_funnel_dashboard_series_payload( $preset, $from, $to, null, null );
	$days    = $payload['days'];
	$series  = function_exists( 'wi_funnel_site_series' )
		? wi_funnel_site_series( $payload['range']['from'], $payload['range']['to'], array( 'reg_unique', 'registered', 'live', 'purchased' ), 0 )
		: array( 'series' => array() );

	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=wi-funnel-series-' . $payload['range']['from'] . '-' . $payload['range']['to'] . '.csv' );

	$out = fopen( 'php://output', 'w' );
	if ( false === $out ) {
		wp_die( esc_html__( 'Export failed', 'webinar-ignition' ), 500 );
	}
	fputcsv( $out, array( 'day', 'unique', 'registered', 'attended', 'sold' ) );
	$uniq = isset( $series['series']['reg_unique'] ) ? $series['series']['reg_unique'] : array();
	$reg  = isset( $series['series']['registered'] ) ? $series['series']['registered'] : array();
	$live = isset( $series['series']['live'] ) ? $series['series']['live'] : array();
	$sold = isset( $series['series']['purchased'] ) ? $series['series']['purchased'] : array();
	foreach ( $days as $i => $day ) {
		fputcsv(
			$out,
			array(
				$day,
				(int) ( $uniq[ $i ] ?? 0 ),
				(int) ( $reg[ $i ] ?? 0 ),
				(int) ( $live[ $i ] ?? 0 ),
				(int) ( $sold[ $i ] ?? 0 ),
			)
		);
	}
	fclose( $out );
	exit;
}
add_action( 'wp_ajax_wi_funnel_dash_export_csv', 'wi_funnel_dash_export_csv_ajax' );

/**
 * Render dashboard widget HTML.
 *
 * @return void
 */
function wi_funnel_dashboard_render() {
	$data    = wi_funnel_dashboard_data();
	$rows    = $data['rows'];
	$list    = admin_url( 'admin.php?page=webinarignition-dashboard' );
	$badge   = (int) $data['new_purch'];
	// #A1PRESET: 7d is the first-visit default only — once an admin picks another range, that
	// choice is remembered for their next visits.
	$preset = '7';
	$saved  = get_user_option( 'wi_funnel_dash_preset', get_current_user_id() );
	if ( is_string( $saved ) && in_array( $saved, array( '7', '30', '90', 'lifetime' ), true ) ) {
		$preset = $saved;
	}
	$payload = wi_funnel_dashboard_series_payload( $preset );
	$kpis    = $payload['kpis'];
	// Honest display, same rule as the table below: a consent-gated visitor count that sits
	// below the exact registrations can only be a lower bound ("≥ N").
	$kpi_unique = (int) ( $kpis['unique'] ?? 0 );
	$kpi_reg    = (int) ( $kpis['registered'] ?? 0 );
	$kpi_unique_incomplete = ( $kpi_unique < $kpi_reg );
	?>
	<div class="wi-fd-root" data-preset="<?php echo esc_attr( $preset ); ?>" data-from="<?php echo esc_attr( $payload['range']['from'] ); ?>" data-to="<?php echo esc_attr( $payload['range']['to'] ); ?>" data-days="<?php echo esc_attr( wp_json_encode( $payload['days'] ) ); ?>">
		<section class="wi-fd-ts" aria-labelledby="wi-fd-ts-title">
			<div class="wi-fd-ts__head">
				<div>
					<h3 class="wi-fd-ts__title" id="wi-fd-ts-title"><?php esc_html_e( 'Stats over all webinars', 'webinar-ignition' ); ?></h3>
				</div>
				<div class="wi-fd-presets" role="group" aria-label="<?php esc_attr_e( 'Date range', 'webinar-ignition' ); ?>">
					<?php
					$presets = array(
						'7'        => __( '7d', 'webinar-ignition' ),
						'30'       => __( '30d', 'webinar-ignition' ),
						'90'       => __( '90d', 'webinar-ignition' ),
						'lifetime' => __( 'Lifetime', 'webinar-ignition' ),
					);
					foreach ( $presets as $key => $label ) :
						?>
						<button type="button" class="wi-fd-preset<?php echo ( (string) $key === (string) $preset ) ? ' is-active' : ''; ?>" data-preset="<?php echo esc_attr( $key ); ?>" aria-pressed="<?php echo ( (string) $key === (string) $preset ) ? 'true' : 'false'; ?>"><?php echo esc_html( $label ); ?></button>
					<?php endforeach; ?>
				</div>
			</div>

			<?php
			$utm_all = function_exists( 'wi_funnel_dashboard_utm_chips' ) ? wi_funnel_dashboard_utm_chips() : array();
			// Chips are objects now: { key, visitors, reg }. Keep only well-formed rows.
			$utm_all   = array_values(
				array_filter(
					(array) $utm_all,
					static function ( $wi_chip ) {
						return is_array( $wi_chip ) && isset( $wi_chip['key'] ) && '' !== (string) $wi_chip['key'];
					}
				)
			);
			$utm_empty = empty( $utm_all );
			?>
			<?php if ( $utm_empty ) : ?>
			<div class="wi-fd-utm is-empty" data-utm-all="[]">
				<span class="wi-fd-utm__empty"><?php
				esc_html_e( 'No UTM traffic yet — want to see which source brings the most sign-ups?', 'webinar-ignition' );
				echo ' ';
				if ( function_exists( 'wi_agent_ask_link' ) ) {
					echo wi_agent_ask_link( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helper escapes its own output.
						__( 'Create one registration short link with a UTM parameter per source (Facebook, Instagram, LinkedIn, email) so I can see which source brings the most sign-ups. Use my current webinar.', 'webinar-ignition' ),
						0,
						__( 'Let the assistant build you one registration link with UTM per source.', 'webinar-ignition' )
					);
				} else {
					esc_html_e( 'Let the assistant build you one registration link with UTM per source.', 'webinar-ignition' );
				}
				?></span>
			</div>
			<?php else : ?>
			<div class="wi-fd-utm" data-utm-all="<?php echo esc_attr( wp_json_encode( $utm_all ) ); ?>" data-utm-labels="<?php echo esc_attr( wp_json_encode( function_exists( 'wi_short_link_label_map' ) ? wi_short_link_label_map( 0 ) : array() ) ); ?>">
				<span class="wi-fd-utm__label"><?php esc_html_e( 'Filter by UTM:', 'webinar-ignition' ); ?></span>
				<span class="wi-fd-utm__info" role="note" tabindex="0" aria-label="<?php esc_attr_e( 'Click one value — or several (all must match).', 'webinar-ignition' ); ?>">
					<span class="wi-fd-utm__info-glyph" aria-hidden="true">i</span>
					<span class="wi-fd-utm__tip" hidden><?php esc_html_e( 'Click one value — or several (all must match).', 'webinar-ignition' ); ?></span>
				</span>
				<span class="wi-fd-utm__chips"></span>
			</div>
			<?php endif; ?>

			<div class="wi-fd-chart-wrap" data-role="chart">
				<?php if ( ! empty( $payload['empty'] ) ) : ?>
					<p class="wi-fd-empty"><?php esc_html_e( 'No opt-ins in this range yet. New registrations will appear day by day.', 'webinar-ignition' ); ?></p>
				<?php else : ?>
					<?php echo $payload['svg']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from ints/dates via esc_* in helper. ?>
				<?php endif; ?>
			</div>

			<p class="wi-fd-legend" data-role="legend">
				<?php
				// Swatch colours are inlined as well as styled by CSS: the chart colours are rendered
				// into the page (never cached), so the legend must not disagree just because a stale
				// plugin CSS survived in a browser or edge cache.
				?>
				<button type="button" class="wi-fd-legend__btn is-on" data-series="unique" aria-pressed="true">
					<span class="wi-fd-legend__swatch wi-fd-legend__swatch--unique" style="background:#7c3aed" aria-hidden="true"></span><?php esc_html_e( 'Unique visitors', 'webinar-ignition' ); ?>
					<span class="wi-fd-legend__value" data-kpi="unique"><?php
					if ( $kpi_unique_incomplete ) {
						echo '<span title="' . esc_attr( wi_funnel_visitors_incomplete_note() ) . '">≥ ' . esc_html( number_format_i18n( $kpi_unique ) ) . '</span>';
					} else {
						echo esc_html( number_format_i18n( $kpi_unique ) );
					}
					?></span>
					<span class="wi-fd-legend__delta" data-kpi-delta="unique" hidden></span>
				</button>
				<button type="button" class="wi-fd-legend__btn is-on" data-series="registered" aria-pressed="true">
					<span class="wi-fd-legend__swatch wi-fd-legend__swatch--optins" style="background:#2271b1" aria-hidden="true"></span><?php esc_html_e( 'Registered', 'webinar-ignition' ); ?>
					<span class="wi-fd-legend__value" data-kpi="registered"><?php echo esc_html( number_format_i18n( (int) $kpis['registered'] ) ); ?></span>
					<span class="wi-fd-legend__delta" data-kpi-delta="registered" hidden></span>
				</button>
				<button type="button" class="wi-fd-legend__btn is-on" data-series="attended" aria-pressed="true">
					<span class="wi-fd-legend__swatch wi-fd-legend__swatch--attended" style="background:#d9822b" aria-hidden="true"></span><?php esc_html_e( 'Attended', 'webinar-ignition' ); ?>
					<span class="wi-fd-legend__value" data-kpi="attended"><?php echo esc_html( number_format_i18n( (int) $kpis['attended'] ) ); ?></span>
					<span class="wi-fd-legend__delta" data-kpi-delta="attended" hidden></span>
				</button>
				<button type="button" class="wi-fd-legend__btn is-on" data-series="sold" aria-pressed="true">
					<span class="wi-fd-legend__swatch wi-fd-legend__swatch--sold" style="background:#1f8f45" aria-hidden="true"></span><?php esc_html_e( 'Sold', 'webinar-ignition' ); ?>
					<span class="wi-fd-legend__value" data-kpi="sold"><?php echo esc_html( number_format_i18n( (int) $kpis['sold'] ) ); ?></span>
					<span class="wi-fd-legend__delta" data-kpi-delta="sold" hidden></span>
				</button>
				<button type="button" class="wi-fd-legend__btn is-on" data-series="overlay" data-role="admin-legend" aria-pressed="true"<?php echo empty( $payload['has_admin'] ) ? ' hidden' : ''; ?>>
					<span class="wi-fd-legend__swatch wi-fd-legend__swatch--admin" aria-hidden="true"></span><?php esc_html_e( 'Your test activity (not in totals)', 'webinar-ignition' ); ?>
				</button>
			</p>

			<div class="wi-fd-range" data-role="range">
				<div class="wi-fd-range__sliders">
					<div class="wi-fd-range__track" aria-hidden="true"></div>
					<div class="wi-fd-range__fill" data-role="range-fill" aria-hidden="true"></div>
					<input type="range" data-role="range-min" min="0" max="<?php echo esc_attr( (string) max( 0, count( $payload['days'] ) - 1 ) ); ?>" value="0" aria-label="<?php esc_attr_e( 'Range start', 'webinar-ignition' ); ?>" />
					<input type="range" data-role="range-max" min="0" max="<?php echo esc_attr( (string) max( 0, count( $payload['days'] ) - 1 ) ); ?>" value="<?php echo esc_attr( (string) max( 0, count( $payload['days'] ) - 1 ) ); ?>" aria-label="<?php esc_attr_e( 'Range end', 'webinar-ignition' ); ?>" />
				</div>
				<div class="wi-fd-range__labels">
					<span data-role="range-from-label"><?php echo esc_html( $payload['range']['from'] ); ?></span>
					<span data-role="range-to-label"><?php echo esc_html( $payload['range']['to'] ); ?></span>
				</div>
			</div>

			<div class="wi-fd-actions">
				<button type="button" class="button-link" data-role="toggle-range"><?php esc_html_e( 'Custom range', 'webinar-ignition' ); ?></button>
				<button type="button" class="button-link" data-role="toggle-compare"><?php esc_html_e( 'Compare periods', 'webinar-ignition' ); ?></button>
				<button type="button" class="button-link" data-role="export-csv"><?php esc_html_e( 'Export CSV', 'webinar-ignition' ); ?></button>
			</div>

			<div class="wi-fd-compare" data-role="compare">
				<div class="wi-fd-compare__row">
					<label><?php esc_html_e( 'Period A', 'webinar-ignition' ); ?>
						<input type="date" data-role="a-from" value="<?php echo esc_attr( $payload['range']['from'] ); ?>" />
						<input type="date" data-role="a-to" value="<?php echo esc_attr( $payload['range']['to'] ); ?>" />
					</label>
				</div>
				<div class="wi-fd-compare__row">
					<label><?php esc_html_e( 'Period B', 'webinar-ignition' ); ?>
						<?php
						$b_to   = gmdate( 'Y-m-d', strtotime( $payload['range']['from'] . ' UTC' ) - DAY_IN_SECONDS );
						$span   = max( 0, (int) ( ( strtotime( $payload['range']['to'] . ' UTC' ) - strtotime( $payload['range']['from'] . ' UTC' ) ) / DAY_IN_SECONDS ) );
						$b_from = gmdate( 'Y-m-d', strtotime( $b_to . ' UTC' ) - ( $span * DAY_IN_SECONDS ) );
						?>
						<input type="date" data-role="b-from" value="<?php echo esc_attr( $b_from ); ?>" />
						<input type="date" data-role="b-to" value="<?php echo esc_attr( $b_to ); ?>" />
					</label>
					<button type="button" class="button button-small" data-role="apply-compare"><?php esc_html_e( 'Apply', 'webinar-ignition' ); ?></button>
				</div>
			</div>

		</section>

		<?php if ( $badge > 0 ) : ?>
			<div class="wi-fd-head">
				<span class="wi-fd-badge"><?php echo esc_html( sprintf( /* translators: %d: purchase count */ _n( '%d new purchase (7d)', '%d new purchases (7d)', $badge, 'webinar-ignition' ), $badge ) ); ?></span>
			</div>
		<?php endif; ?>

		<?php // #A1FDCOMPACT: everything below the count line lives behind "show more" (Pattern: WI Overview). ?>
		<button type="button" class="wi-fd-peek" aria-expanded="false" aria-controls="wi-fd-more">
			<span class="wi-fd-peek-text"><?php esc_html_e( 'By webinar and more', 'webinar-ignition' ); ?></span>
			<span class="wi-fd-peek-label"><?php esc_html_e( 'Show more', 'webinar-ignition' ); ?></span>
		</button>

		<div class="wi-fd-more" id="wi-fd-more">

		<details class="wi-fd-by">
			<summary><?php esc_html_e( 'By webinar', 'webinar-ignition' ); ?></summary>
			<?php if ( empty( $rows ) ) : ?>
				<p><?php esc_html_e( 'No webinars yet. Create one to see funnel numbers here.', 'webinar-ignition' ); ?></p>
			<?php else : ?>
				<div class="wi-fd-scroll">
				<table class="wi-fd-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Webinar', 'webinar-ignition' ); ?></th>
							<th><?php esc_html_e( 'Unique', 'webinar-ignition' ); ?></th>
							<th><?php esc_html_e( 'Reg', 'webinar-ignition' ); ?></th>
							<th><?php esc_html_e( 'Live', 'webinar-ignition' ); ?></th>
							<th><?php esc_html_e( 'Purchased', 'webinar-ignition' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<?php
						$url = admin_url( 'admin.php?page=webinarignition-dashboard&id=' . (int) $row['id'] );
						$c   = $row['counts'];
						$dot = 'wi-fd-dot--' . sanitize_html_class( $row['ampell'] );
						$unique_incomplete = ! empty( $row['visitors_incomplete'] );
						?>
						<tr>
							<td>
								<span class="wi-fd-dot <?php echo esc_attr( $dot ); ?>" aria-hidden="true"></span>
								<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $row['title'] ); ?></a>
							</td>
							<td><?php
							if ( $unique_incomplete ) {
								echo '<span title="' . esc_attr( wi_funnel_visitors_incomplete_note() ) . '">≥ ' . esc_html( number_format_i18n( (int) ( $c['reg_unique'] ?? 0 ) ) ) . '</span>';
							} else {
								echo esc_html( number_format_i18n( (int) ( $c['reg_unique'] ?? 0 ) ) );
							}
							?></td>
							<td><?php echo esc_html( number_format_i18n( (int) ( $c['registered'] ?? 0 ) ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( (int) ( $c['live'] ?? 0 ) ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( (int) ( $c['purchased'] ?? 0 ) ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				</div>
			<?php endif; ?>
		</details>

		<p style="margin-top:10px;margin-bottom:8px;">
			<a href="<?php echo esc_url( $list ); ?>"><?php esc_html_e( 'Open full Funnel', 'webinar-ignition' ); ?></a>
		</p>
		<p class="wi-fd-ai-hint">
			<?php
			if ( function_exists( 'wi_agent_ask_link' ) ) {
				echo wi_agent_ask_link( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helper escapes its own output.
					__( 'Look at my webinars and tell me which one performs best and, for it, which funnel step loses the most people — and what I should change first.', 'webinar-ignition' ),
					0,
					__( 'Which step is losing the most people? Ask the assistant — it reads these numbers and tells you the weakest step and what to change.', 'webinar-ignition' )
				);
			} else {
				esc_html_e( 'Which step is losing the most people? Ask the assistant — it reads these numbers and tells you the weakest step and what to change.', 'webinar-ignition' );
			}
			?>
		</p>
		<?php
		if ( function_exists( 'wi_agent_ask_bootstrap' ) ) {
			wi_agent_ask_bootstrap();
		}
		?>
		<p class="wi-fd-admin-test">
			<span style="display:inline-block;width:10px;height:10px;border-radius:2px;background:#f59e0b;margin-right:4px;vertical-align:middle;"></span>
			<?php esc_html_e( 'Your test activity is tracked separately and not included in these totals.', 'webinar-ignition' ); ?>
			<button type="button" class="button-link wi-fd-purge-admin" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wi_funnel_purge_admin_stats' ) ); ?>">
				<?php esc_html_e( 'Remove admin statistics', 'webinar-ignition' ); ?>
			</button>
			<span class="wi-fd-purge-status" aria-live="polite"></span>
		</p>
		<p class="wi-fd-consent-note">
			<?php esc_html_e( 'For total traffic use your host\'s server logs or Cloudflare — WebinarIgnition counts visitors only with statistics consent.', 'webinar-ignition' ); ?>
		</p>
		</div><!-- .wi-fd-more -->
	</div>
	<?php
	/*
	 * #A1FDCOMPACT: both the compact/expanded switch and the "remove admin statistics" handler
	 * live in assets/wi-funnel-dashboard.js — this widget is streamed in by wi-dashboard-async
	 * via innerHTML, and <script> inside injected HTML never runs (see the loader's comment in
	 * inc/wi-dashboard-async.php). The inline <style> only keeps the collapse working even if an
	 * older cached stylesheet is still served; styles inside injected HTML do apply.
	 */
	?>
	<style>
	.wi-fd-more { display: none; }
	.wi-fd-root.is-expanded .wi-fd-more { display: block; }
	@media (hover: hover) and (pointer: fine) { .wi-fd-root.is-hover-open .wi-fd-more { display: block; } }
	</style>
	<?php
}
