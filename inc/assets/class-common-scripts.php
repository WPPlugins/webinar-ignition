<?php

/**
 * Responsible plugin common assets.
 *
 * @package    Webinar_Ignition
 * @subpackage Webinar_Ignition/inc
 * @since 2.9.1
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( !class_exists( 'Webinar_Ignition_Common_Scripts' ) ) {
    /**
     * Plugin common assets manager.
     *
     * @since 3.08.1
     */
    if ( !function_exists( 'wi_get_js_localized_current_user' ) ) {
        /**
         * Scalar array for wp_localize_script (WP_User objects are dropped).
         *
         * @return array|null
         */
        function wi_get_js_localized_current_user() {
            if ( !is_user_logged_in() ) {
                return null;
            }
            $user = wp_get_current_user();
            if ( !$user instanceof WP_User || !$user->ID ) {
                return null;
            }
            return array(
                'ID'   => (int) $user->ID,
                'data' => array(
                    'display_name' => (string) $user->display_name,
                ),
            );
        }

    }
    class Webinar_Ignition_Common_Scripts {
        public function webinarignition_get_default_localizeable() {
            $localizeable_data = array(
                'ajax_url'                  => esc_url( admin_url( 'admin-ajax.php' ) ),
                'nonce'                     => esc_attr( wp_create_nonce( 'webinarignition_ajax_nonce' ) ),
                'site_url'                  => esc_url( get_site_url() ),
                'home_url'                  => esc_url( home_url() ),
                'plugin_name'               => 'webinarignition',
                'is_preview'                => isset( $_GET['preview'] ),
                'wi_use_fse_primary_cta'    => function_exists( 'webinarignition_wi_page_use_native_theme_assets' ) && webinarignition_wi_page_use_native_theme_assets(),
                'current_webinar_page'      => get_query_var( 'webinarignition_page' ),
                'current_user'              => wi_get_js_localized_current_user(),
                'support_display_name'      => ( is_user_logged_in() ? (string) wp_get_current_user()->display_name : '' ),
                'current_user_can'          => array(
                    'edit_posts' => current_user_can( 'edit_posts' ),
                ),
                'branding'                  => wp_validate_boolean( get_option( 'webinarignition_show_footer_branding', false ) ),
                'enable_third_party_server' => absint( get_option( 'webinarignition_enable_third_party_server', 1 ) ),
                'node_push_questions'       => absint( get_option( 'webinarignition_node_push_questions', 1 ) ),
                'site_key'                  => ( function_exists( 'wi_node_get_site_key' ) ? wi_node_get_site_key() : '' ),
                'node_socket_base_url'      => ( function_exists( 'wi_node_get_base_url' ) ? esc_url_raw( trailingslashit( wi_node_get_base_url() ) ) : esc_url_raw( trailingslashit( 'https://nodejs-small-wildflower-8030.fly.dev' ) ) ),
                'node_socket_token'         => ( function_exists( 'wi_node_get_socket_token' ) ? wi_node_get_socket_token() : '' ),
                'node_relay_health'         => ( function_exists( 'wi_node_get_cached_health_status' ) ? wi_node_get_cached_health_status() : array(
                    'enabled'   => false,
                    'available' => false,
                ) ),
                'node_relay_available'      => ( function_exists( 'wi_node_get_cached_health_status' ) ? ( !empty( wi_node_get_cached_health_status()['available'] ) ? '1' : '0' ) : '1' ),
                'wi_socket_cta_toast_admin' => ( current_user_can( 'manage_options' ) ? '1' : '0' ),
                'wi_node_relay_tip'         => ( current_user_can( 'manage_options' ) && function_exists( 'wi_node_get_relay_tip_for_js' ) ? wp_json_encode( wi_node_get_relay_tip_for_js(), JSON_UNESCAPED_UNICODE ) : '' ),
            );
            if ( is_user_logged_in() ) {
                $site_url = get_site_url();
                $lkey = new stdClass();
                $lkey->switch = 'free';
                $lkey->slug = 'free';
                $lkey->licensor = '';
                $lkey->is_free = 1;
                $lkey->is_dev = '';
                $lkey->is_registered = '';
                $lkey->title = 'Free';
                $lkey->member_area = '';
                $lkey->is_pending_activation = 1;
                $lkey->upgrade_url = WEBINARIGNITION_UPGRADE_LINK;
                $lkey->trial_url = WEBINARIGNITION_UPGRADE_LINK;
                $lkey->reconnect_url = $site_url . '/wp-admin/admin.php?nonce=fc5eb326b0&fs_action=webinar-ignition_reconnect&page=webinarignition-dashboard';
                $lkey->account_url = $site_url . '/wp-admin/admin.php?page=webinarignition-dashboard-account';
                $lkey->name = '';
                $lkey->is_trial = null;
            }
            return apply_filters( 'webinarignition_common_localizeable_scripts', $localizeable_data );
        }

        /**
         * @deprecated Grid JS/CSS is owned by vendor WI_GRID (wi-grid-js / wi-grid). Kept for backwards compatibility if called elsewhere.
         */
        function webinarignition_register_grid_scripts() {
            $assets = WEBINARIGNITION_URL . 'inc/lp/';
            wp_register_script(
                'webinarignition_grid_js',
                $assets . 'js/webinar-grid.js',
                array('jquery'),
                WEBINARIGNITION_VERSION,
                false
            );
            wp_enqueue_script( 'webinarignition_grid_js' );
        }

        function webinarignition_register_frontend_scripts() {
            $assets = WEBINARIGNITION_URL . 'inc/lp/';
            // Register styles
            wp_register_style(
                'webinarignition_webinar_new',
                $assets . 'css/webinar-new.css',
                array(),
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition_webinar_modern',
                $assets . 'css/webinar-modern.css',
                array(),
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition_webinar_shared',
                $assets . 'css/webinar-shared.css',
                array(),
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition_head_style',
                $assets . 'css/head-style.css',
                array(),
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition_video_css',
                $assets . 'video-js-8.17.4/video-js.min.css',
                array(),
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition_normalize',
                $assets . 'css/normalize.css',
                array(),
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition_bootstrap',
                $assets . 'css/bootstrap.min.css',
                array(),
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition_foundation',
                $assets . 'css/foundation.css',
                array(),
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition_font-awesome',
                $assets . 'css/font-awesome.min.css',
                array(),
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition_main',
                $assets . 'css/main.css',
                array(),
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition_main_template',
                $assets . 'css/main-template.css',
                array(),
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition_cp',
                $assets . 'css/cp.css',
                array(),
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition_ss',
                $assets . 'css/ss.css',
                array(),
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition_cpres_ty',
                $assets . 'css/cpres_ty.css',
                array(),
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition_intlTelInput',
                $assets . 'js-libs/css/intlTelInput.css',
                array(),
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition_css_utils',
                $assets . 'css/utils.css',
                array(),
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition_cdres',
                $assets . 'css/cdres.css',
                array(),
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition_countdown',
                $assets . 'css/countdown.css',
                array(),
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition_countdown_ty',
                $assets . 'css/countdown-ty.css',
                array('webinarignition_countdown'),
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition_ty_gutenberg',
                $assets . 'css/ty-gutenberg.css',
                array(),
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition_ty_countdown_grid',
                $assets . 'css/ty-countdown-grid.css',
                array('webinarignition_ty_gutenberg', 'webinarignition_countdown_ty'),
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition_countdown_ty_inline',
                false,
                array('webinarignition_countdown_ty'),
                WEBINARIGNITION_VERSION
            );
            wp_register_style(
                'webinarignition_countdown_replay',
                $assets . 'css/countdown-replay.css',
                array(),
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition_auto_register_css',
                $assets . 'css/auto_register_css.css',
                array(),
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition_webinar',
                $assets . 'css/webinar.css',
                array(),
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition_head_style_after',
                $assets . 'css/head-style-after.css',
                array(),
                WEBINARIGNITION_VERSION,
                'all'
            );
            // Register head scripts
            wp_register_script(
                'webinarignition_linkedin_js',
                '//platform.linkedin.com/in.js',
                array(),
                WEBINARIGNITION_VERSION,
                false
            );
            wp_register_script(
                'webinarignition_video_js',
                $assets . 'video-js-8.17.4/video-js.min.js',
                array(),
                WEBINARIGNITION_VERSION,
                false
            );
            wp_enqueue_script( 'moment' );
            wp_register_script(
                'webinarignition_js_utils',
                $assets . 'js/utils.js',
                array('moment'),
                WEBINARIGNITION_VERSION,
                false
            );
            wp_register_script(
                'webinarignition_cookie_js',
                $assets . 'js/cookie.js',
                array('jquery'),
                WEBINARIGNITION_VERSION,
                false
            );
            wp_register_script(
                'webinarignition_webinar_data_after_js',
                $assets . 'js/webinar-data-after.js',
                array('jquery'),
                WEBINARIGNITION_VERSION,
                false
            );
            wp_register_script(
                'webinarignition_js_countdown',
                $assets . 'js/countdown.js',
                array('jquery'),
                WEBINARIGNITION_VERSION,
                false
            );
            wp_register_script(
                'webinarignition_polling_js',
                $assets . 'js/polling.js',
                array('jquery', 'webinarignition_cookie_js'),
                WEBINARIGNITION_VERSION,
                false
            );
            // Register footer scripts
            wp_register_script(
                'webinarignition_after_head_js',
                $assets . 'js/after-head.js',
                array('jquery'),
                WEBINARIGNITION_VERSION,
                true
            );
            // Register footer scripts
            wp_register_script(
                'webinarignition_before_footer_js',
                $assets . 'js/before-footer.js',
                array('jquery'),
                WEBINARIGNITION_VERSION,
                true
            );
            wp_register_script(
                'webinarignition_stripe_js',
                'https://js.stripe.com/v2/',
                array(),
                WEBINARIGNITION_VERSION,
                true
            );
            wp_register_script(
                'webinarignition_intlTelInput_js',
                $assets . 'js-libs/js/intlTelInput.js',
                array('jquery', 'webinarignition_cookie_js'),
                WEBINARIGNITION_VERSION,
                true
            );
            wp_register_script(
                'webinarignition_updater_js',
                $assets . 'js/updater.js',
                array('jquery', 'webinarignition_cookie_js', 'webinarignition_polling_js'),
                WEBINARIGNITION_VERSION,
                true
            );
            wp_register_script(
                'webinarignition_frontend_js',
                $assets . 'js/frontend.js',
                array('jquery', 'webinarignition_cookie_js', 'webinarignition_intlTelInput_js'),
                wi_asset_version( 'inc/lp/js/frontend.js' ),
                true
            );
            wp_register_script(
                'webinarignition_countdown_js',
                $assets . 'js/countdown.js',
                array('webinarignition_cookie_js', 'webinarignition_intlTelInput_js', 'webinarignition_frontend_js'),
                WEBINARIGNITION_VERSION,
                false
            );
            // WP does not load in-line scripts/styles in shorcodes by default
            // Workaround - Register a script with false path and then enqueue inline script to it
            wp_register_script(
                'webinarignition_countdown_ty_inline',
                false,
                array('webinarignition_countdown_js'),
                WEBINARIGNITION_VERSION,
                true
            );
            wp_register_script(
                'webinarignition_tz_js',
                $assets . 'js/tz.js',
                array(
                    'jquery',
                    'webinarignition_cookie_js',
                    'webinarignition_intlTelInput_js',
                    'webinarignition_frontend_js'
                ),
                WEBINARIGNITION_VERSION,
                true
            );
            wp_register_script(
                'webinarignition_luxon_js',
                $assets . 'js/luxon.min.js',
                array(
                    'jquery',
                    'webinarignition_cookie_js',
                    'webinarignition_intlTelInput_js',
                    'webinarignition_frontend_js'
                ),
                WEBINARIGNITION_VERSION,
                true
            );
            wp_register_script(
                'wi_registrant_tz_js',
                WEBINARIGNITION_URL . 'assets/wi-registrant-tz.js',
                array('jquery', 'webinarignition_tz_js'),
                wi_asset_version( 'assets/wi-registrant-tz.js' ),
                true
            );
            wp_register_script(
                'webinarignition_registration_js',
                $assets . 'js/registration-page.js',
                array(
                    'jquery',
                    'webinarignition_cookie_js',
                    'webinarignition_intlTelInput_js',
                    'webinarignition_frontend_js',
                    'webinarignition_tz_js',
                    'webinarignition_luxon_js',
                    'wi_registrant_tz_js'
                ),
                wi_asset_version( 'inc/lp/js/registration-page.js' ),
                true
            );
            wp_register_script(
                'webinarignition_webinar_new_js',
                $assets . 'js/webinar-new.js',
                array('jquery'),
                wi_asset_version( 'inc/lp/js/webinar-new.js' ),
                true
            );
            wp_register_script(
                'webinarignition_webinar_modern_js',
                $assets . 'js/webinar-modern-a312.js',
                array('jquery'),
                wi_asset_version( 'inc/lp/js/webinar-modern-a312.js' ),
                true
            );
            wp_register_script(
                'webinarignition_backup_js',
                $assets . 'js/backup.js',
                array('jquery', 'webinarignition_video_js'),
                wi_asset_version( 'inc/lp/js/backup.js' ),
                true
            );
            wp_register_script(
                'webinarignition_webinar_cta_js',
                $assets . 'js/webinar-cta.js',
                array('jquery'),
                wi_asset_version( 'inc/lp/js/webinar-cta.js' ),
                true
            );
            wp_register_script(
                'webinarignition_webinar_shared_js',
                $assets . 'js/webinar-shared.js',
                array('jquery', 'wi_registrant_tz_js'),
                wi_asset_version( 'inc/lp/js/webinar-shared.js' ),
                true
            );
            wp_register_script(
                'webinarignition_after_footer_js',
                $assets . 'js/after-footer.js',
                array('jquery', 'webinarignition_countdown_js'),
                WEBINARIGNITION_VERSION,
                true
            );
        }

        public function webinarignition_register_styles() {
            $assets = WEBINARIGNITION_URL . 'inc/lp/';
            wp_register_style(
                'webinarignition-bootstrap',
                $assets . 'css/bootstrap.min.css',
                '',
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition-foundation',
                $assets . 'css/foundation.css',
                '',
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition-intlTelInput',
                $assets . 'js-libs/css/intlTelInput.css',
                '',
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition-main',
                $assets . 'css/main.css',
                '',
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition-font-awesome',
                $assets . 'css/font-awesome.min.css',
                '',
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition-css-utils',
                $assets . 'css/utils.css',
                '',
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_style(
                'webinarignition-ss',
                $assets . 'css/ss.css',
                '',
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_register_script(
                'webinarignition-momentjs',
                $assets . 'js/moment.min.js',
                array('jquery'),
                WEBINARIGNITION_VERSION,
                array(
                    'in_footer' => true,
                )
            );
            wp_register_script(
                'webinarignition-utils',
                $assets . 'js/utils.js',
                array('webinarignition-momentjs'),
                WEBINARIGNITION_VERSION,
                array(
                    'in_footer' => true,
                )
            );
            wp_register_style(
                'webinarignition-video-player',
                $assets . 'video-js-8.17.4/video-js.min.css',
                array('jquery'),
                WEBINARIGNITION_VERSION,
                array(
                    'in_footer' => true,
                )
            );
        }

    }

}
//end if
if ( !function_exists( 'wi_script_loader_src_use_plugin_header_version' ) ) {
    /**
     * OPcache may keep an old WEBINARIGNITION_VERSION; read Version from plugin header on disk for ?ver=.
     *
     * @param string $src    Script or style URL.
     * @param string $handle Handle.
     * @return string
     */
    function wi_script_loader_src_use_plugin_header_version(  $src, $handle  ) {
        unset($handle);
        if ( !is_string( $src ) || false === strpos( $src, 'webinarignition-premium' ) ) {
            return $src;
        }
        static $ver = null;
        if ( null === $ver ) {
            $main = ( defined( 'WEBINARIGNITION_PLUGIN_FILE' ) ? WEBINARIGNITION_PLUGIN_FILE : '' );
            if ( $main && is_readable( $main ) ) {
                $data = get_file_data( $main, array(
                    'Version' => 'Version',
                ) );
                $ver = ( !empty( $data['Version'] ) ? $data['Version'] : '' );
            }
            if ( '' === $ver && defined( 'WEBINARIGNITION_VERSION' ) ) {
                $ver = WEBINARIGNITION_VERSION;
            }
        }
        if ( '' === $ver ) {
            return $src;
        }
        return add_query_arg( 'ver', $ver, remove_query_arg( 'ver', $src ) );
    }

}
add_filter(
    'script_loader_src',
    'wi_script_loader_src_use_plugin_header_version',
    999,
    2
);
add_filter(
    'style_loader_src',
    'wi_script_loader_src_use_plugin_header_version',
    999,
    2
);