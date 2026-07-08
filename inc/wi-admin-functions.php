<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

add_action( 'load-toplevel_page_webinarignition-dashboard', 'wi_arm_admin_webinar_dashboard_locale', 1 );
add_filter( 'plugin_locale', array( 'WebinarignitionManager', 'webinarignition_filter_admin_dashboard_plugin_locale' ), 100, 2 );

function wi_arm_admin_webinar_dashboard_locale() {
	if ( empty( $_GET['id'] ) || ! class_exists( 'WebinarignitionManager' ) ) {
		return;
	}
	$id = absint( $_GET['id'] );
	if ( $id < 1 ) {
		return;
	}
	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $id );
	if ( ! empty( $webinar_data ) ) {
		WebinarignitionManager::webinarignition_arm_admin_dashboard_locale( $webinar_data );
	}
}

add_action( 'admin_enqueue_scripts', 'webinarignition_enqueue_admin_scripts' );
function webinarignition_enqueue_admin_scripts( $hook ) {
	// Stand down on non-WI admin screens + third-party editors (Thrive Architect, Elementor, Divi…).
	// Prevents WI notice CSS/JS from leaking into every wp-admin page.
	if ( function_exists( 'webinarignition_admin_should_stand_down' )
		&& webinarignition_admin_should_stand_down() ) {
		return;
	}

	wp_enqueue_style( 'wi-notice-assets', WEBINARIGNITION_URL . 'css/notices-style.css', false, WEBINARIGNITION_VERSION, 'all' );

	wp_enqueue_script( 'webinarignition-admin-notice-js', WEBINARIGNITION_URL . 'inc/js/admin-notice.js', array( 'jquery' ), WEBINARIGNITION_VERSION, true );
	wp_localize_script( 'webinarignition-admin-notice-js', 'wi_notice_var', array(
		'ajaxurl' => admin_url( 'admin-ajax.php' ),
		'nonce'   => wp_create_nonce( 'webinarignition-notice' ),
	));

	$assets         = WEBINARIGNITION_URL . 'inc/lp/';
	$current_screen = get_current_screen();
	$webinar_data   = null;

	// Media, editor, locale: only on WebinarIgnition admin screens (#A127 wp-admin perf).
	if ( ! $current_screen instanceof WP_Screen || strpos( $current_screen->id, 'webinarignition' ) === false ) {
		return;
	}

	if (
		( $current_screen->base === 'webinarignition_page_webinarignition_settings' ) ||
		( $current_screen->base === 'webinarignition_page_webinarignition_welcome' ) ||
		( $current_screen->base === 'webinarignition_page_webinarignition_grid' ) ||
		( $current_screen->base === 'webinarignition_page_webinarignition_changelog' )
	) :
			wp_enqueue_style( 'webinarignition-admin', WEBINARIGNITION_URL . 'css/webinarignition-admin.css', array(), '2.2.9' );
	endif;

	$wi_use_lite_editor = function_exists( 'wi_editor_host_prefers_lite' ) && wi_editor_host_prefers_lite();
	$wi_dashboard_without_editor_stack = (
		'toplevel_page_webinarignition-dashboard' === $current_screen->base
		&& ( $wi_use_lite_editor || ( ! isset( $_GET['wi_editor'] ) || '1' !== sanitize_text_field( wp_unslash( $_GET['wi_editor'] ) ) ) )
	);
	if ( ! $wi_dashboard_without_editor_stack || $wi_use_lite_editor ) {
		wp_enqueue_media();
	}

	if ( isset( $_GET['id'] ) ) {
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $_GET['id'] );
		if ( ! empty( $webinar_data ) && class_exists( 'WebinarignitionManager' ) ) {
			WebinarignitionManager::webinarignition_arm_admin_dashboard_locale( $webinar_data );
		}
	}

	if ( $current_screen->base === 'toplevel_page_webinarignition-dashboard' ) :
		// <head> css
		// #A302 perf: load the Google font non-render-blocking (media=print + onload swap, see
		// webinarignition_async_google_font) and add display=swap so admin text paints immediately
		// with the system fallback instead of waiting ~1.5s for the font round-trip.
		wp_enqueue_style( 'google-font', 'https://fonts.googleapis.com/css?family=Source+Sans+Pro:400,600&display=swap', array(), WEBINARIGNITION_VERSION );
		wp_enqueue_style( 'webinarignition-admin', WEBINARIGNITION_URL . 'css/webinarignition-admin.css', array(), wi_asset_version( 'css/webinarignition-admin.css' ) );
		$wi_tab = isset( $_GET['wi_tab'] ) ? sanitize_key( wp_unslash( $_GET['wi_tab'] ) ) : '';
		$wi_needs_color_picker = (
			isset( $_GET['create'] )
			|| in_array( $wi_tab, array( 'tab2', 'tab6' ), true )
			|| ( isset( $_GET['wi_editor'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['wi_editor'] ) ) )
		);
		if ( $wi_needs_color_picker ) {
			wp_enqueue_script( 'wp-color-picker' );
			wp_enqueue_style( 'wp-color-picker' );
		}
		if ( ! $wi_dashboard_without_editor_stack ) {
			wp_enqueue_editor();
		}
		if ( $wi_use_lite_editor && 'toplevel_page_webinarignition-dashboard' !== $current_screen->base ) {
			if ( function_exists( 'wi_enqueue_shared_editor' ) ) {
				wi_enqueue_shared_editor();
			}
		}
		// Enqueueing Moment.js for date and time management
		wp_enqueue_script( 'webinarignition_moment', WEBINARIGNITION_URL . 'inc/js/moment/moment-with-locales.min.js', array(), WEBINARIGNITION_VERSION, true );
		// Enqueueing Moment-Timezone.js for time zone management
		wp_enqueue_script( 'webinarignition_moment_tz', WEBINARIGNITION_URL . 'inc/js/moment/moment-timezone-with-data-10-year-range.min.js', array( 'webinarignition_moment' ), WEBINARIGNITION_VERSION, true );
		// Enqueueing custom JavaScript for admin functionality

		$privacy_policy_link    = get_privacy_policy_url();
		$privacy_policy         = '<a href="' . $privacy_policy_link . '" target="_blank">' . __( 'Privacy Policy', 'webinar-ignition' ) . '</a>';

		

	endif;

	if ( ! empty( $webinar_data ) && class_exists( 'WebinarignitionManager' ) && '' === WebinarignitionManager::webinarignition_get_forced_admin_dashboard_locale() ) {
		WebinarignitionManager::webinarignition_restore_locale( $webinar_data );
	}
}

// #A302 perf: make the WI admin Google font non-render-blocking. Loading it as media="print" and
// swapping to media="all" on load keeps the font off the critical rendering path so it no longer
// delays first paint of the dashboard editor.
if ( ! function_exists( 'webinarignition_async_google_font' ) ) {
	function webinarignition_async_google_font( $tag, $handle, $href, $media ) {
		if ( 'google-font' !== $handle ) {
			return $tag;
		}
		return str_replace( "media='all'", "media='print' onload=\"this.media='all'\"", $tag );
	}
	add_filter( 'style_loader_tag', 'webinarignition_async_google_font', 10, 4 );
}

add_action( 'admin_enqueue_scripts', 'webinarignition_dequeue_dashboard_block_ui_stack', 1000 );
function webinarignition_dequeue_dashboard_block_ui_stack() {
	$current_screen = get_current_screen();
	if (
		! $current_screen instanceof WP_Screen
		|| 'toplevel_page_webinarignition-dashboard' !== $current_screen->base
		|| ( isset( $_GET['wi_editor'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['wi_editor'] ) ) )
	) {
		return;
	}

	foreach ( array( 'wp-core-commands', 'wp-commands', 'wp-components', 'wp-notices', 'wp-core-data', 'wp-data', 'wp-element', 'react-jsx-runtime', 'react-dom', 'react' ) as $handle ) {
		wp_dequeue_script( $handle );
	}
	foreach ( array( 'wp-components', 'wp-commands' ) as $handle ) {
		wp_dequeue_style( $handle );
	}
}

add_action( 'admin_enqueue_scripts', 'webinarignition_dequeue_dashboard_advanced_iframe_stack', 1001 );
function webinarignition_dequeue_dashboard_advanced_iframe_stack() {
	$current_screen = get_current_screen();
	if (
		! $current_screen instanceof WP_Screen
		|| 'toplevel_page_webinarignition-dashboard' !== $current_screen->base
	) {
		return;
	}

	wp_dequeue_script( 'ai-js' );
	wp_dequeue_script( 'ai-external-js' );
}



/**
 * Description why this function is used in callback2
 * Explaination: when we were serializing data and saving in db new lines that user enters in textarea (CTA Headline Copy)
 * were causing issue. and while unserialize the data were lost but solution is fixing that problem
 */
if(!function_exists(('wi_normalize_data'))){
	function wi_normalize_data($data) {
		if (is_array($data) || is_object($data)) {
			// Recursively normalize arrays and objects
			foreach ($data as $key => $value) {
				$data[$key] = wi_normalize_data($value);
			}
		} elseif (is_string($data)) {
			// Replace newlines with a placeholder
			$data = str_replace("\n", "<span style='color:white;'><span>", $data);
		}
	
		return $data;
	}
}
