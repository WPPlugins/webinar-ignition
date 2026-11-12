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
                'node_socket_base_url'      => ( function_exists( 'wi_node_get_base_url' ) ? esc_url_raw( trailingslashit( wi_node_get_base_url() ) ) : esc_url_raw( trailingslashit( 'https://rt.webinarignition.com' ) ) ),
                'node_socket_token'         => ( function_exists( 'wi_node_get_socket_token' ) ? wi_node_get_socket_token() : '' ),
                'node_license_token'        => ( function_exists( 'wi_node_license_token_get' ) ? wi_node_license_token_get() : '' ),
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
         * EINE Quelle der Wahrheit für alle Frontend-Handle-Registrierungen (P5-Konsolidierung,
         * Tobias 2026-09-07). Vorher registrierte auch die globale Funktion
         * webinarignition_register_frontend_scripts() (inc/wi-frontend-functions.php) dieselben
         * Handles erneut — "first registration wins", je nach Render-Pfad gewann eine andere
         * Fassung (Standard-Pfade: diese Methode; Shortcode-/header-Pfade: die globale Funktion).
         * Seit dem Merge ruft die globale Funktion nur noch diese Methode auf; jede Änderung an
         * einer Registrierung passiert hier, genau einmal. Handle-Namen sind Vertrag: Die ~30+
         * Enqueue-Stellen (Frontend/Router/Shortcodes) hängen unverändert an denselben Namen.
         *
         * Diese Methode registriert NUR — sie enqueued nicht (einzige Ausnahme: das premium-
         * limit-custom-video-Enqueue unten, das historisch hier lief und von scripts() gerufen
         * wird; es respektiert WI_ASSET_NEEDED, damit der Wrapper-Aufruf aus der globalen
         * Funktion auf Nicht-WI-Seiten nichts enqueued).
         */
        function webinarignition_register_frontend_scripts() {
            $assets = WEBINARIGNITION_URL . 'inc/lp/';
            // Register styles
            wp_register_style(
                'webinarignition_webinar_modern',
                $assets . 'css/webinar-modern.css',
                array(),
                wi_fingerprint_asset_version( 'inc/lp/css/webinar-modern.css' ),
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
                $assets . 'video-js-8.24.1/video-js.min.css',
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
            // #TEMPO-LADELAST 9: video.js (671 KB) does not need to block <head> — every videojs()
            // call in the participant JS stack runs from a jQuery-ready handler. (Die früher
            // parallele Registrierung in wi-frontend-functions.php ist seit der P5-Konsolidierung
            // entfernt — diese Methode ist die einzige Quelle.)
            wp_register_script(
                'webinarignition_video_js',
                $assets . 'video-js-8.24.1/video-js.min.js',
                array(),
                WEBINARIGNITION_VERSION,
                true
            );
            // #TEMPO-LADELAST 10: dropping the unused moment() dependency here
            // (utils.js/registration-page.js/tz.js/luxon.js never call moment(); date/timezone work
            // runs on luxon.DateTime and the native Intl API).
            wp_register_script(
                'webinarignition_js_utils',
                $assets . 'js/utils.js',
                array(),
                WEBINARIGNITION_VERSION,
                false
            );
            // #WP-WAY (AGENTS §34): jquery-cookie 1.3.1 (EOL) durch eigenen Shim ersetzt
            // (inc/lp/js/wi-cookie.js) — gleiche API ($.cookie/get/set/removeCookie),
            // Cookie-Namen/-Werte unverändert (we-trk-* wird serverseitig gelesen).
            wp_register_script(
                'webinarignition_cookie_js',
                $assets . 'js/wi-cookie.js',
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
                'webinarignition_polling_js',
                $assets . 'js/polling.js',
                array('jquery', 'webinarignition_cookie_js'),
                WEBINARIGNITION_VERSION,
                false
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
                'https://js.stripe.com/v3/',
                array(),
                WEBINARIGNITION_VERSION,
                true
            );
            wp_register_script(
                'webinarignition_intlTelInput_js',
                // intl-tel-input v29.2.3 (2026-09-07, jackocnr/intl-tel-input) — the
                // intlTelInputWithUtils build bundles the libphonenumber utils.js, so
                // isValidNumber()/getNumber() (E.164) work synchronously without a
                // utilsScript round-trip. Old 0.9.13 jQuery-plugin files deleted.
                // See scripts/deps/webinarignition-deps.yaml (intl-tel-input).
                $assets . 'js-libs/js/intlTelInputWithUtils.min.js',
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
                array('jquery', 'webinarignition_cookie_js'),
                wi_asset_version( 'inc/lp/js/frontend.js' ),
                true
            );
            wp_register_script(
                'webinarignition_luxon_js',
                $assets . 'js/luxon.min.js',
                array(
                    'jquery',
                    'webinarignition_cookie_js',
                    // #TEMPO-BEDINGT (2026-09-10): intl-tel-input used to be a dependency of
                    // luxon, which forced the phone library onto every evergreen page — even
                    // ones without a phone field. luxon does not use it (it is a standalone
                    // date library); the phone library is now enqueued only where a
                    // `.wi_phone_number` field exists (wi_registration_requires_phone_field()).
                    'webinarignition_frontend_js',
                ),
                WEBINARIGNITION_VERSION,
                true
            );
            wp_register_script(
                'wi_registrant_tz_js',
                WEBINARIGNITION_URL . 'assets/wi-registrant-tz.js',
                // #A1215: jquery-ui-autocomplete is bundled with WordPress core (no extra
                // download); only loads where wi_registrant_tz_js itself loads (registration /
                // TY / grid — see enqueue call sites), not sitewide.
                array('jquery', 'jquery-ui-autocomplete'),
                wi_asset_version( 'assets/wi-registrant-tz.js' ),
                true
            );
            wp_register_script(
                'webinarignition_registration_js',
                $assets . 'js/registration-page.js',
                array(
                    'jquery',
                    'webinarignition_cookie_js',
                    // #TEMPO-BEDINGT (2026-09-10): webinarignition_intlTelInput_js and
                    // webinarignition_luxon_js are no longer hard dependencies. Naming them
                    // here enqueued ~397 KB on every registration page — including live
                    // campaigns with a fixed slot and no phone field, which use neither.
                    // The enqueue call sites add them back conditionally (phone field /
                    // evergreen date select) via
                    // wi_registration_requires_phone_field() and
                    // wi_registration_requires_evergreen_dates(); registration-page.js
                    // guards the one luxon use (showAvailableTimes) with a typeof check.
                    'webinarignition_frontend_js',
                    'wi_registrant_tz_js',
                    // WEBINARIGNITION is localized once on webinarignition-frontend; this
                    // dependency guarantees it prints before registration-page.js reads it.
                    'webinarignition-frontend',
                ),
                wi_asset_version( 'inc/lp/js/registration-page.js' ),
                true
            );
            wp_register_script(
                'webinarignition_webinar_modern_js',
                $assets . 'js/webinar-modern-a312.js',
                array('jquery'),
                wi_fingerprint_asset_version( 'inc/lp/js/webinar-modern-a312.js' ),
                true
            );
            wp_register_script(
                'webinarignition_backup_js',
                $assets . 'js/backup.js',
                array(
                    // #A1440: video.js is no longer listed here. backup.js only calls videojs()
                    // when a #wi_ctaVideoPlayer element exists, and it now checks for the library
                    // first — naming it as a dependency dragged 219 KB onto every page that
                    // enqueued this handle, whether or not that page shows a CTA video.
                    // #A1453: measured, this is where the saving actually lands — 103 of 192
                    // registration pages load backup.js and no video-js at all.
                    'jquery',
                ),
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
            // after-footer.js reads $.cookie at the top of its second block, so cookie.js must print
            // first. Until now that only held because of where the two files sit (head vs footer) and
            // because of the dependency on cookie.js — position is not a contract, and a
            // JS optimizer that moves one of them breaks the room silently. Naming the dependency makes
            // the order WordPress's job instead of the page layout's.
            // (Die früher parallele Registrierung in wi-frontend-functions.php ist seit der
            // P5-Konsolidierung entfernt — diese Methode ist die einzige Quelle.)
            wp_register_script(
                'webinarignition_after_footer_js',
                $assets . 'js/after-footer.js',
                array('jquery', 'webinarignition_cookie_js'),
                WEBINARIGNITION_VERSION,
                true
            );
            // --- P5-Konsolidierung: Registrierungen, die früher NUR die globale Funktion
            // (inc/wi-frontend-functions.php) trug — jetzt Teil der einen Quelle. Die globale
            // Funktion ruft nur noch diese Methode auf, deshalb müssen auch diese Handles hier
            // registriert werden, damit beide Render-Pfade dieselben Registrierungen bekommen.
            // Parameter sind 1:1 aus der globalen Funktion übernommen (socket-io wird zusätzlich
            // in wi-node-push / wi-live-over-native / interactive-overlay-area gleich registriert
            // — identische Parameter, first-wins).
            wp_register_script(
                'socket-io',
                WEBINARIGNITION_URL . 'assets/socket.io.min.js',
                array(),
                null,
                true
            );
            wp_register_script(
                'webinarignition_webinar_cta_live_frontend_js',
                WEBINARIGNITION_URL . 'assets/webinarignition-cta-live-frontend-a312.js',
                array('jquery', 'socket-io'),
                wi_fingerprint_asset_version( 'assets/webinarignition-cta-live-frontend-a312.js' ),
                true
            );
            wp_register_script(
                'webinarignition_auto_video_inline_js',
                $assets . 'js/webinar-auto-video-inline.js',
                array('jquery'),
                WEBINARIGNITION_VERSION,
                true
            );
            if ( function_exists( 'webinarignition_register_wi_event_countdown_assets' ) ) {
                webinarignition_register_wi_event_countdown_assets();
            }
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
        if ( !is_string( $src ) || false === strpos( $src, 'webinarignition-premium' ) ) {
            return $src;
        }
        // wi-prompter traegt seine eigene Version (WI_PROMPTER_VERSION) im ?ver=. Nicht auf die
        // Plugin-Header-Version ueberschreiben — sonst erreicht ein JS-Fix die gecachten Browser
        // erst beim naechsten Plugin-Release (2.8.111-Retry kam so nie an).
        if ( 'wi-prompter' === $handle ) {
            return $src;
        }
        // wi-builder-panel likewise: its enqueue carries a filemtime fingerprint so an editor
        // fix reaches the browser without waiting for a plugin-header version bump (the
        // shortcodes panel sat on a stale JS for this exact reason).
        if ( 'wi-builder-panel' === $handle ) {
            return $src;
        }
        // A real file fingerprint (…?ver=4.20.8-1790483239) already changes whenever the file
        // changes — that is what a cached browser or Cloudflare edge needs. Overwriting it with
        // the plugin header version made every JS/CSS fix invisible until the next release
        // (an unchanged URL is served from the edge cache for up to a year).
        $wi_query = (string) wp_parse_url( $src, PHP_URL_QUERY );
        if ( '' !== $wi_query ) {
            parse_str( $wi_query, $wi_args );
            if ( !empty( $wi_args['ver'] ) && preg_match( '/-\\d{6,}$/', (string) $wi_args['ver'] ) ) {
                return $src;
            }
            // #wi_fresh (Tobias 2026-11-08): our own build stamp, …?ver=4.27.0.805c4923, set by
            // wi_asset_stamp_url() at priority 20. Eight hex digits are the md5 of the delivered
            // file, so the URL changes exactly when the file changes. Overwriting it with the
            // plugin header version is the very bug this filter exists for: measured twice on
            // 2026-11-08, inc/lp/js/registration-page.js sat on the server with a new md5 and
            // every page still said ?ver=4.27.1, so a browser that had the file never asked again.
            if ( !empty( $wi_args['ver'] ) && preg_match( '/\\.[0-9a-f]{8}$/', (string) $wi_args['ver'] ) ) {
                return $src;
            }
        }
        unset($handle);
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