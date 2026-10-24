<?php
/**
 * #A1DASHASYNC — our dashboard widgets paint instantly and stream their content in.
 *
 * Why: the WP dashboard HTML must arrive fast. With a cold object cache it can take seconds,
 * and every widget we add to the page makes that worse. So our widgets now render a
 * fixed-size placeholder first (exactly the height the real content will have — nothing on the
 * page moves while loading) and their content is fetched afterwards, one widget after another.
 *
 * Wrap, don't rewrite: the widget callbacks stay where they are (premium files + mu-plugin).
 * This module only swaps them inside $wp_meta_boxes for a placeholder and serves the original
 * callbacks over admin-ajax.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Our dashboard widgets: id => array( content callback, reserved height px, label ).
 *
 * The heights are the measured heights of the real widgets, so the reserved space matches what
 * appears afterwards. They are deliberately generous: a slightly too tall placeholder is
 * invisible, a too short one would move everything below it.
 *
 * @return array<string,array{0:string,1:int,2:string}>
 */
function wi_dash_async_widgets() {
	// [ content callback, [ reserved height narrow / wide in px ], label ]
	// Measured on the live dashboard: the narrow (panel) layout stacks the KPI cards, so those
	// widgets are taller there. Both values are the real content heights, so the reservation
	// leaves (almost) no empty space and still nothing moves when the content arrives.
	// #A1FDCOMPACT: the funnel widget is compact now (numbers moved into the legend, the rest
	// sits behind "Show more"). Measured collapsed heights from the widget preview with the
	// widget JS running (UTM chips filled): 380px wide → 369px, 906px wide → 410px (the wide
	// chart is the taller part). Rounded up; the chip row can wrap and add a line on busy sites.
	$widgets = array(
		'wi_dashboard_overview'        => array( 'wi_dashboard_overview_render', array( 104, 88 ), __( 'WebinarIgnition Overview', 'webinar-ignition' ) ),
		'wi_dashboard_idea_chat'       => array( 'wi_dashboard_idea_chat_render', array( 88, 72 ), __( 'Webinar Idea (AI chat)', 'webinar-ignition' ) ),
		// #A1ABCOMPACT: the A/B card is compact now — chart + legend stay visible, the variant
		// table + link sit behind "Show more". Measured compact card content: chart 180 + peek ≈ 27
		// + margins ≈ 222 px. The loader keeps this min-height (it never releases it), so a value
		// close to the real content avoids a big empty gap below the peek.
		'wi_optin_ab_dashboard_widget' => array( 'wi_optin_ab_receiver_render_dashboard_widget', array( 240, 232 ), __( 'WI Opt-in A/B', 'webinar-ignition' ) ),
		'wi_funnel_dashboard'          => array( 'wi_funnel_dashboard_render', array( 369, 410 ), __( 'WebinarIgnition Funnel', 'webinar-ignition' ) ),
		'wi_ai_funnel_dashboard'       => array( 'wi_ai_funnel_dashboard_render', array( 260, 258 ), __( 'AI funnel', 'webinar-ignition' ) ),
		'wi_node_health_status'        => array( 'wi_node_health_render_dashboard_widget', array( 300, 288 ), __( 'WebinarIgnition Node-Status', 'webinar-ignition' ) ),
	);

	/**
	 * Filter the asynchronously loaded dashboard widgets.
	 *
	 * @param array<string,array{0:string,1:int,2:string}> $widgets Widget map.
	 */
	return apply_filters( 'wi_dash_async_widgets', $widgets );
}

/**
 * Placeholder markup for one widget.
 *
 * @param string $id      Widget id.
 * @param int[]  $heights Reserved height in px: array( narrow, wide ).
 * @return void
 */
function wi_dash_async_render_placeholder( $id, $heights ) {
	$narrow = (int) ( $heights[0] ?? 200 );
	$wide   = (int) ( $heights[1] ?? $narrow );
	printf(
		'<div class="wi-dash-async" data-wi-async="%1$s" data-wi-async-height="%2$d" data-wi-async-height-wide="%3$d" data-wi-async-nonce="%4$s" style="min-height:%2$dpx">'
			. '<div class="wi-dash-async__skel" aria-hidden="true"><span></span><span></span><span></span><span></span></div>'
			. '<p class="wi-dash-async__note">%5$s</p>'
			. '</div>',
		esc_attr( $id ),
		$narrow,
		$wide,
		esc_attr( wp_create_nonce( 'wi_dash_async' ) ),
		esc_html__( 'Loading …', 'webinar-ignition' )
	);
}

/**
 * Swap our registered widgets for placeholders (after every widget is registered).
 *
 * @return void
 */
function wi_dash_async_wrap_widgets() {
	global $wp_meta_boxes;
	if ( ! current_user_can( 'manage_options' ) || empty( $wp_meta_boxes['dashboard'] ) ) {
		return;
	}
	$map = wi_dash_async_widgets();
	foreach ( $wp_meta_boxes['dashboard'] as $col => $priorities ) {
		foreach ( (array) $priorities as $prio => $boxes ) {
			foreach ( (array) $boxes as $id => $box ) {
				if ( ! isset( $map[ $id ] ) || empty( $box['callback'] ) ) {
					continue;
				}
				$heights = (array) $map[ $id ][1];
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- replacing our own widget callback on purpose.
				$wp_meta_boxes['dashboard'][ $col ][ $prio ][ $id ]['callback'] = static function () use ( $id, $heights ) {
					wi_dash_async_render_placeholder( $id, $heights );
				};
			}
		}
	}
}
add_action( 'wp_dashboard_setup', 'wi_dash_async_wrap_widgets', 9999 );
// Some of our widgets register on wp_dashboard_setup from files loaded later (node health, AI
// funnel), so wrap once more right before the boxes are printed.
add_action( 'admin_head', 'wi_dash_async_wrap_widgets', 9999 );

/**
 * Assets for the loader (dashboard only).
 *
 * @param string $hook Current admin page hook.
 * @return void
 */
function wi_dash_async_assets( $hook ) {
	if ( 'index.php' !== $hook || ! current_user_can( 'manage_options' ) || ! defined( 'WEBINARIGNITION_URL' ) ) {
		return;
	}
	$ver = function_exists( 'wi_fingerprint_asset_version' ) ? 'file' : 'ver';
	$css_v = function_exists( 'wi_fingerprint_asset_version' ) ? wi_fingerprint_asset_version( 'css/wi-dashboard-async.css' ) : WEBINARIGNITION_VERSION;
	$js_v  = function_exists( 'wi_fingerprint_asset_version' ) ? wi_fingerprint_asset_version( 'assets/wi-dashboard-async.js' ) : WEBINARIGNITION_VERSION;
	unset( $ver );

	wp_enqueue_style( 'wi-dash-async', WEBINARIGNITION_URL . 'css/wi-dashboard-async.css', array(), $css_v );
	// In the <head>, deferred on purpose: the WP.com/Cloudflare pipeline has been cutting the
	// dashboard response short before its footer scripts, and a truncated page would otherwise
	// leave every placeholder empty. A head script always arrives.
	wp_enqueue_script(
		'wi-dash-async',
		WEBINARIGNITION_URL . 'assets/wi-dashboard-async.js',
		array(),
		$js_v,
		array(
			'in_footer' => false,
			'strategy'  => 'defer',
		)
	);
	wp_localize_script(
		'wi-dash-async',
		'wiDashAsync',
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'wi_dash_async' ),
			'i18n'    => array(
				'loading'  => __( 'Loading …', 'webinar-ignition' ),
				'error'    => __( 'Could not load this panel.', 'webinar-ignition' ),
				'retry'    => __( 'Try again', 'webinar-ignition' ),
				'showMore' => __( 'Show more', 'webinar-ignition' ),
				'showLess' => __( 'Show less', 'webinar-ignition' ),
			),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'wi_dash_async_assets' );

/**
 * Serve one widget's real content.
 *
 * @return void
 */
function wi_dash_async_ajax() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
	}
	check_ajax_referer( 'wi_dash_async', 'nonce' );

	$id  = isset( $_POST['widget'] ) ? sanitize_key( wp_unslash( $_POST['widget'] ) ) : '';
	$map = wi_dash_async_widgets();
	if ( '' === $id || ! isset( $map[ $id ] ) ) {
		wp_send_json_error( array( 'message' => 'unknown_widget' ), 400 );
	}
	$callback = $map[ $id ][0];
	if ( ! is_callable( $callback ) ) {
		wp_send_json_error( array( 'message' => 'unavailable' ), 500 );
	}

	ob_start();
	call_user_func( $callback );
	$html = (string) ob_get_clean();

	wp_send_json_success(
		array(
			'widget' => $id,
			'html'   => $html,
		)
	);
}
add_action( 'wp_ajax_wi_dash_widget', 'wi_dash_async_ajax' );
