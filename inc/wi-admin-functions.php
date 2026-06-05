<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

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

	wp_enqueue_media();

	if ( isset( $_GET['id'] ) ) {
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $_GET['id'] );
		if ( ! empty( $webinar_data->webinar_lang ) ) {
			$applang = $webinar_data->webinar_lang;
			switch_to_locale( $applang );
			unload_textdomain( 'webinar-ignition' );
			load_textdomain( 'webinar-ignition', WEBINARIGNITION_PATH . 'languages/webinar-ignition-' . $applang . '.mo' );
		}
	}

	if ( $current_screen->base === 'toplevel_page_webinarignition-dashboard' ) :
		// <head> css
		wp_enqueue_style( 'google-font', '//fonts.googleapis.com/css?family=Source+Sans+Pro:400,600', array(), WEBINARIGNITION_VERSION, true );
		wp_enqueue_style( 'webinarignition-admin', WEBINARIGNITION_URL . 'css/webinarignition-admin.css', array(), wi_asset_version( 'css/webinarignition-admin.css' ) );
		wp_enqueue_script( 'wp-color-picker' );
		wp_enqueue_style( 'wp-color-picker' );

		wp_add_inline_script(
			'wp-color-picker',
			'jQuery( function() {		         
                    jQuery( ".cp-picker" ).wpColorPicker({
                        clear: function() {
                            jQuery(this).prev().find(\'.cp-picker\').val( \'transparent\' );
                        }
                    }); 
		        } );'
		);
		wp_enqueue_editor();
		// Enqueueing Moment.js for date and time management
		wp_enqueue_script( 'webinarignition_moment', WEBINARIGNITION_URL . 'inc/js/moment/moment-with-locales.min.js', array(), WEBINARIGNITION_VERSION, false );
		// Enqueueing Moment-Timezone.js for time zone management
		wp_enqueue_script( 'webinarignition_moment_tz', WEBINARIGNITION_URL . 'inc/js/moment/moment-timezone-with-data-10-year-range.min.js', array(), WEBINARIGNITION_VERSION, false );
		// Enqueueing custom JavaScript for admin functionality

		$privacy_policy_link    = get_privacy_policy_url();
		$privacy_policy         = '<a href="' . $privacy_policy_link . '" target="_blank">' . __( 'Privacy Policy', 'webinar-ignition' ) . '</a>';

		

	endif;

	if ( ! empty( $webinar_data ) && ! empty( $webinar_data->webinar_lang ) ) {
		restore_previous_locale(); }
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
