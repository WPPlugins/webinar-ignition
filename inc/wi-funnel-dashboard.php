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
		true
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
			),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'wi_funnel_dashboard_assets' );

/**
 * Distinct UTM values seen on site-wide funnel events (the widget's clickable chips).
 *
 * Sources from the daily utm_key dimension (events recorded since the UTM release, real
 * visitors only). Each space-separated value inside a utm_key becomes a chip token.
 *
 * @return string[]
 */
function wi_funnel_dashboard_utm_chips() {
	if ( ! function_exists( 'wi_funnel_daily_table' ) || ! function_exists( 'wi_funnel_daily_has_utm_col' ) || ! wi_funnel_daily_has_utm_col() ) {
		return array();
	}
	global $wpdb;
	$daily = wi_funnel_daily_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows  = $wpdb->get_results( "SELECT DISTINCT utm_key FROM `{$daily}` WHERE utm_key <> '' AND is_admin_test = 0 LIMIT 1200", ARRAY_A );
	$out   = array();
	$seen  = array();
	if ( is_array( $rows ) ) {
		foreach ( $rows as $r ) {
			$key = is_string( $r['utm_key'] ?? null ) ? (string) $r['utm_key'] : '';
			foreach ( preg_split( '/\s+/', strtolower( trim( $key ) ) ) as $tok ) {
				if ( '' === $tok || isset( $seen[ $tok ] ) ) {
					continue;
				}
				$seen[ $tok ] = true;
				$out[]        = $tok;
				if ( count( $out ) >= 300 ) {
					return $out;
				}
			}
		}
	}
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
 * Build cached list of funnel rows for the dashboard (all campaigns, traffic-first).
 *
 * @return array{rows:array<int,array>,new_reg:int,new_purch:int}
 */
function wi_funnel_dashboard_data() {
	$cached = get_transient( 'wi_funnel_dash_v5' );
	if ( is_array( $cached ) ) {
		return $cached;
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
	foreach ( array( $wpdb->prefix . 'webinarignition_leads', $wpdb->prefix . 'webinarignition_leads_evergreen' ) as $leads_table ) {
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
					$by_id[ $wid ]['counts']['registered'] = (int) $r['c'];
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
 * @param array<string,mixed>   $extra    Optional series: attended, sold (int lists).
 * @return string Safe SVG HTML (no user text).
 */
function wi_funnel_dashboard_svg( $days, $primary, $overlay = array(), $mode = '', $extra = array() ) {
	$n = count( $days );
	if ( $n < 1 ) {
		return '';
	}
	$w      = 560;
	$h      = 180;
	$pad_l  = 36;
	$pad_r  = 12;
	$pad_t  = 16;
	$pad_b  = 28;
	$plot_w = $w - $pad_l - $pad_r;
	$plot_h = $h - $pad_t - $pad_b;

	$attended = ( isset( $extra['attended'] ) && is_array( $extra['attended'] ) ) ? $extra['attended'] : array();
	$sold     = ( isset( $extra['sold'] ) && is_array( $extra['sold'] ) ) ? $extra['sold'] : array();

	$max = 1;
	foreach ( $primary as $v ) {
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

	$x_at = static function ( $i ) use ( $n, $pad_l, $plot_w ) {
		if ( $n <= 1 ) {
			return $pad_l + ( $plot_w / 2 );
		}
		return $pad_l + ( ( $i / ( $n - 1 ) ) * $plot_w );
	};
	$y_at = static function ( $v ) use ( $pad_t, $plot_h, $max ) {
		return $pad_t + $plot_h - ( ( (int) $v / $max ) * $plot_h );
	};

	$pts_for = static function ( $vals ) use ( $n, $x_at, $y_at ) {
		$op = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$op[] = round( $x_at( $i ), 2 ) . ',' . round( $y_at( $vals[ $i ] ?? 0 ), 2 );
		}
		return implode( ' ', $op );
	};

	$line_pts = array();
	$area     = '';
	for ( $i = 0; $i < $n; $i++ ) {
		$x = $x_at( $i );
		$y = $y_at( $primary[ $i ] ?? 0 );
		$line_pts[] = round( $x, 2 ) . ',' . round( $y, 2 );
		if ( 0 === $i ) {
			$area = 'M ' . round( $x, 2 ) . ' ' . round( $y_at( 0 ), 2 ) . ' L ' . round( $x, 2 ) . ' ' . round( $y, 2 );
		} else {
			$area .= ' L ' . round( $x, 2 ) . ' ' . round( $y, 2 );
		}
	}
	$area .= ' L ' . round( $x_at( $n - 1 ), 2 ) . ' ' . round( $y_at( 0 ), 2 ) . ' Z';

	$attended_pts = ( count( $attended ) === $n ) ? $pts_for( $attended ) : '';
	$sold_pts     = ( count( $sold ) === $n ) ? $pts_for( $sold ) : '';
	$overlay_pts  = '';
	if ( is_array( $overlay ) && count( $overlay ) === $n ) {
		$overlay_pts = $pts_for( $overlay );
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

	ob_start();
	?>
	<svg class="wi-fd-svg" viewBox="0 0 <?php echo esc_attr( (string) $w ); ?> <?php echo esc_attr( (string) $h ); ?>" role="img" aria-label="<?php esc_attr_e( 'Opt-ins over time', 'webinar-ignition' ); ?>" preserveAspectRatio="none">
		<defs>
			<linearGradient id="wiFdArea" x1="0" y1="0" x2="0" y2="1">
				<stop offset="0%" stop-color="#14b8a6" stop-opacity="0.35"/>
				<stop offset="100%" stop-color="#22c55e" stop-opacity="0.02"/>
			</linearGradient>
		</defs>
		<line x1="<?php echo esc_attr( (string) $pad_l ); ?>" y1="<?php echo esc_attr( (string) ( $pad_t + $plot_h ) ); ?>" x2="<?php echo esc_attr( (string) ( $w - $pad_r ) ); ?>" y2="<?php echo esc_attr( (string) ( $pad_t + $plot_h ) ); ?>" stroke="#e4e7ec" stroke-width="1"/>
		<path class="wi-fd-series wi-fd-series--registered" data-series="registered" d="<?php echo esc_attr( $area ); ?>" fill="url(#wiFdArea)"/>
		<polyline class="wi-fd-series wi-fd-series--registered" data-series="registered" fill="none" stroke="#0f766e" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" points="<?php echo esc_attr( implode( ' ', $line_pts ) ); ?>"/>
		<?php if ( '' !== $attended_pts ) : ?>
			<polyline class="wi-fd-series wi-fd-series--attended" data-series="attended" fill="none" stroke="#0369a1" stroke-width="2.25" stroke-linejoin="round" stroke-linecap="round" points="<?php echo esc_attr( $attended_pts ); ?>"/>
		<?php endif; ?>
		<?php if ( '' !== $sold_pts ) : ?>
			<polyline class="wi-fd-series wi-fd-series--sold" data-series="sold" fill="none" stroke="#15803d" stroke-width="2.25" stroke-linejoin="round" stroke-linecap="round" points="<?php echo esc_attr( $sold_pts ); ?>"/>
		<?php endif; ?>
		<?php if ( '' !== $overlay_pts ) : ?>
			<polyline class="wi-fd-series wi-fd-series--overlay" data-series="overlay" fill="none" stroke="<?php echo 'compare' === $mode ? '#6366f1' : '#f59e0b'; ?>" stroke-width="2" stroke-dasharray="5 4" stroke-linejoin="round" points="<?php echo esc_attr( $overlay_pts ); ?>"/>
		<?php endif; ?>
		<?php foreach ( $ticks as $ti ) : ?>
			<?php
			$label = isset( $days[ $ti ] ) ? gmdate( 'M j', strtotime( $days[ $ti ] . ' UTC' ) ) : '';
			$tx    = $x_at( $ti );
			?>
			<text x="<?php echo esc_attr( (string) round( $tx, 1 ) ); ?>" y="<?php echo esc_attr( (string) ( $h - 8 ) ); ?>" text-anchor="middle" font-size="10" fill="#667085"><?php echo esc_html( $label ); ?></text>
		<?php endforeach; ?>
		<text x="<?php echo esc_attr( (string) ( $pad_l - 6 ) ); ?>" y="<?php echo esc_attr( (string) ( $pad_t + 4 ) ); ?>" text-anchor="end" font-size="10" fill="#98a2b3"><?php echo esc_html( number_format_i18n( $max ) ); ?></text>
		<text x="<?php echo esc_attr( (string) ( $pad_l - 6 ) ); ?>" y="<?php echo esc_attr( (string) ( $pad_t + $plot_h ) ); ?>" text-anchor="end" font-size="10" fill="#98a2b3">0</text>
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

	// #A1UTMF: optional UTM filter tokens (AND) — chips on the dashboard widget.
	$utm_tokens = array_values( array_filter( array_map( 'strval', (array) $utm_tokens ), 'strlen' ) );
	$utm_tokens = array_map( function ( $t ) {
		return substr( trim( strtolower( $t ) ), 0, 64 );
	}, $utm_tokens );
	$utm_tokens = array_values( array_filter( $utm_tokens, 'strlen' ) );

	$pack = function_exists( 'wi_funnel_site_series' )
		? wi_funnel_site_series( $range['from'], $range['to'], array( 'registered', 'live', 'purchased' ), 0, 0, $utm_tokens )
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
			'registered' => 0,
			'attended'   => 0,
			'sold'       => 0,
		);

	$primary  = isset( $pack['series']['registered'] ) ? $pack['series']['registered'] : array();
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
		foreach ( array( 'registered', 'attended', 'sold' ) as $k ) {
			$a = (int) ( $kpis[ $k ] ?? 0 );
			$b = (int) ( $kpis_b[ $k ] ?? 0 );
			$deltas[ $k ] = ( 0 === $b ) ? ( $a > 0 ? 100 : 0 ) : (int) round( ( ( $a - $b ) / $b ) * 100 );
		}
	}

	$sum_series = 0;
	foreach ( array( $primary, $attended, $sold ) as $series_vals ) {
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
			'attended' => $attended,
			'sold'     => $sold,
		)
	);

	return array(
		'range'     => $range,
		'days'      => $pack['days'],
		'primary'   => $primary,
		'attended'  => $attended,
		'sold'      => $sold,
		'kpis'      => $kpis,
		'deltas'    => $deltas,
		'compare'   => $compare,
		'has_admin' => $has_admin,
		'svg'       => $svg,
		'empty'     => ( 0 === $sum_series && empty( $compare ) ),
	);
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

	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$rl = 'wi_fd_series_' . md5( $ip . '|' . get_current_user_id() );
	if ( get_transient( $rl ) ) {
		wp_send_json_error( array( 'message' => 'rate_limited' ), 429 );
	}
	set_transient( $rl, 1, 2 );

	$preset = isset( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : '30';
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
		? wi_funnel_site_series( $payload['range']['from'], $payload['range']['to'], array( 'registered', 'live', 'purchased' ), 0 )
		: array( 'series' => array() );

	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=wi-funnel-series-' . $payload['range']['from'] . '-' . $payload['range']['to'] . '.csv' );

	$out = fopen( 'php://output', 'w' );
	if ( false === $out ) {
		wp_die( esc_html__( 'Export failed', 'webinar-ignition' ), 500 );
	}
	fputcsv( $out, array( 'day', 'registered', 'attended', 'sold' ) );
	$reg  = isset( $series['series']['registered'] ) ? $series['series']['registered'] : array();
	$live = isset( $series['series']['live'] ) ? $series['series']['live'] : array();
	$sold = isset( $series['series']['purchased'] ) ? $series['series']['purchased'] : array();
	foreach ( $days as $i => $day ) {
		fputcsv(
			$out,
			array(
				$day,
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
	$preset  = '30';
	$payload = wi_funnel_dashboard_series_payload( $preset );
	$kpis    = $payload['kpis'];
	?>
	<div class="wi-fd-root" data-preset="<?php echo esc_attr( $preset ); ?>" data-from="<?php echo esc_attr( $payload['range']['from'] ); ?>" data-to="<?php echo esc_attr( $payload['range']['to'] ); ?>" data-days="<?php echo esc_attr( wp_json_encode( $payload['days'] ) ); ?>">
		<section class="wi-fd-ts" aria-labelledby="wi-fd-ts-title">
			<div class="wi-fd-ts__head">
				<div>
					<h3 class="wi-fd-ts__title" id="wi-fd-ts-title"><?php esc_html_e( 'Opt-ins over time', 'webinar-ignition' ); ?></h3>
					<span class="wi-fd-ts__sub"><?php esc_html_e( 'All webinars · real visitors only', 'webinar-ignition' ); ?></span>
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
						<button type="button" class="wi-fd-preset<?php echo $key === $preset ? ' is-active' : ''; ?>" data-preset="<?php echo esc_attr( $key ); ?>" aria-pressed="<?php echo $key === $preset ? 'true' : 'false'; ?>"><?php echo esc_html( $label ); ?></button>
					<?php endforeach; ?>
				</div>
			</div>

			<?php
			$utm_all   = function_exists( 'wi_funnel_dashboard_utm_chips' ) ? wi_funnel_dashboard_utm_chips() : array();
			$utm_all   = array_values( array_filter( array_map( 'strval', (array) $utm_all ), 'strlen' ) );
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
			<div class="wi-fd-utm" data-utm-all="<?php echo esc_attr( wp_json_encode( $utm_all ) ); ?>">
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
				<button type="button" class="wi-fd-legend__btn is-on" data-series="registered" aria-pressed="true">
					<span class="wi-fd-legend__swatch wi-fd-legend__swatch--optins" aria-hidden="true"></span><?php esc_html_e( 'Opt-ins (registered)', 'webinar-ignition' ); ?>
				</button>
				<button type="button" class="wi-fd-legend__btn is-on" data-series="attended" aria-pressed="true">
					<span class="wi-fd-legend__swatch wi-fd-legend__swatch--attended" aria-hidden="true"></span><?php esc_html_e( 'Attended', 'webinar-ignition' ); ?>
				</button>
				<button type="button" class="wi-fd-legend__btn is-on" data-series="sold" aria-pressed="true">
					<span class="wi-fd-legend__swatch wi-fd-legend__swatch--sold" aria-hidden="true"></span><?php esc_html_e( 'Sold', 'webinar-ignition' ); ?>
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

			<div class="wi-fd-kpis" data-role="kpis">
				<div class="wi-fd-kpi wi-fd-kpi--registered">
					<span class="wi-fd-kpi__label"><?php esc_html_e( 'Registered', 'webinar-ignition' ); ?></span>
					<span class="wi-fd-kpi__value" data-kpi="registered"><?php echo esc_html( number_format_i18n( (int) $kpis['registered'] ) ); ?></span>
					<span class="wi-fd-kpi__delta" data-kpi-delta="registered" hidden></span>
				</div>
				<div class="wi-fd-kpi wi-fd-kpi--attended">
					<span class="wi-fd-kpi__label"><?php esc_html_e( 'Attended', 'webinar-ignition' ); ?></span>
					<span class="wi-fd-kpi__value" data-kpi="attended"><?php echo esc_html( number_format_i18n( (int) $kpis['attended'] ) ); ?></span>
					<span class="wi-fd-kpi__delta" data-kpi-delta="attended" hidden></span>
				</div>
				<div class="wi-fd-kpi wi-fd-kpi--sold">
					<span class="wi-fd-kpi__label"><?php esc_html_e( 'Sold', 'webinar-ignition' ); ?></span>
					<span class="wi-fd-kpi__value" data-kpi="sold"><?php echo esc_html( number_format_i18n( (int) $kpis['sold'] ) ); ?></span>
					<span class="wi-fd-kpi__delta" data-kpi-delta="sold" hidden></span>
				</div>
			</div>
		</section>

		<?php if ( $badge > 0 ) : ?>
			<div class="wi-fd-head">
				<span class="wi-fd-badge"><?php echo esc_html( sprintf( /* translators: %d: purchase count */ _n( '%d new purchase (7d)', '%d new purchases (7d)', $badge, 'webinar-ignition' ), $badge ) ); ?></span>
			</div>
		<?php endif; ?>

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
	</div>
	<script>
	(function(){
		var btn = document.querySelector('.wi-fd-purge-admin');
		if (!btn || btn.getAttribute('data-bound')) return;
		btn.setAttribute('data-bound', '1');
		btn.addEventListener('click', function(ev){
			ev.preventDefault();
			if (!window.confirm(<?php echo wp_json_encode( __( 'Remove admin/self-test funnel statistics and tester seeds? Real visitor numbers stay.', 'webinar-ignition' ) ); ?>)) return;
			btn.disabled = true;
			var body = new FormData();
			body.append('action', 'wi_funnel_purge_admin_stats');
			body.append('nonce', btn.getAttribute('data-nonce') || '');
			fetch(<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, { method: 'POST', credentials: 'same-origin', body: body })
				.then(function(r){ return r.json(); })
				.then(function(json){
					btn.disabled = false;
					var st = document.querySelector('.wi-fd-purge-status');
					if (json && json.success) {
						if (st) st.textContent = <?php echo wp_json_encode( __( 'Admin statistics removed.', 'webinar-ignition' ) ); ?>;
						window.setTimeout(function(){ window.location.reload(); }, 500);
					} else if (st) {
						st.textContent = <?php echo wp_json_encode( __( 'Could not remove admin statistics.', 'webinar-ignition' ) ); ?>;
					}
				}).catch(function(){
					btn.disabled = false;
				});
		});
	})();
	</script>
	<?php
}
