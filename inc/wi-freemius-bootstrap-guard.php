<?php

/**
 * Freemius SDK integrity guard — avoid fatals when vendor/freemius is partial (failed ZIP unpack).
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( !function_exists( 'wi_freemius_sdk_required_relative_paths' ) ) {
    function wi_freemius_sdk_required_relative_paths() {
        return array('vendor/freemius/start.php', 'vendor/freemius/includes/fs-core-functions.php', 'vendor/freemius/templates/clone-resolution-js.php');
    }

}
if ( !function_exists( 'wi_freemius_sdk_is_complete' ) ) {
    function wi_freemius_sdk_is_complete() {
        if ( !defined( 'WEBINARIGNITION_PATH' ) ) {
            $base = plugin_dir_path( dirname( __FILE__ ) . '/webinarignition.php' );
        } else {
            $base = WEBINARIGNITION_PATH;
        }
        foreach ( wi_freemius_sdk_required_relative_paths() as $rel ) {
            if ( !is_readable( $base . $rel ) ) {
                return false;
            }
        }
        return true;
    }

}
if ( !function_exists( 'wi_freemius_should_defer_init' ) ) {
    function wi_freemius_should_defer_init() {
        // WordPress uninstall includes the plugin file from uninstall_plugin() after init ran.
        // Never stub there — Freemius must load so its `after_uninstall` action fires.
        if ( did_action( 'pre_uninstall_plugin' ) ) {
            return false;
        }
        // On non-admin (frontend participant) requests the SDK must stay available
        // for premium gates (can_use_premium_code / is__premium_only).
        if ( !is_admin() ) {
            return false;
        }
        global $pagenow;
        // Update check + upgrader screens MUST use the real SDK: only it registers
        // FS_Plugin_Updater, which writes our release into the `update_plugins`
        // transient. Stubbed, "Plugins → Check again" answers "no update" even when a
        // newer release exists — the update would then appear only after the next
        // WP-Cron run, and some hosts disable WP-Cron entirely. Same for the
        // upload-plugin activation handshake (the old code stubbed it although the
        // comment already said the SDK is needed there).
        $wi_sdk_pages = array(
            'update.php',
            'update-core.php',
            'plugins.php',
            'plugin-install.php'
        );
        if ( in_array( (string) $pagenow, $wi_sdk_pages, true ) ) {
            return false;
        }
        // #PERF: On wp-admin pages that are NOT WebinarIgnition screens we never render
        // the WI UI and do not need the full ~400 KB Freemius SDK. The lightweight stub
        // (is__premium_only => true, can_use_premium_code => is_admin()) is enough for
        // the menu entries, notices and permission checks that still fire there.
        if ( function_exists( 'webinarignition_is_wi_admin_context' ) && !webinarignition_is_wi_admin_context() ) {
            return true;
        }
        return false;
    }

}
if ( !class_exists( 'WI_Freemius_Stub' ) ) {
    class WI_Freemius_Stub {
        public function can_use_premium_code() {
            return is_admin();
        }

        public function is_registered() {
            return false;
        }

        public function is_pending_activation() {
            return false;
        }

        public function is_tracking_allowed() {
            return false;
        }

        public function is_trial() {
            return false;
        }

        public function is_free_plan() {
            return false;
        }

        public function set_basename( $is_premium, $file ) {
            return null;
        }

        public function add_filter(
            $tag,
            $function,
            $priority = 10,
            $accepted_args = 1
        ) {
            return null;
        }

        public function add_action(
            $tag,
            $function,
            $priority = 10,
            $accepted_args = 1
        ) {
            return null;
        }

        public function override_i18n( $args ) {
            return null;
        }

        public function __call( $name, $arguments ) {
            if ( 0 === strpos( $name, 'is_' ) ) {
                return false;
            }
            if ( 0 === strpos( $name, 'can_' ) ) {
                return is_admin();
            }
            return null;
        }

    }

}
if ( !function_exists( 'wi_freemius_sdk_stub' ) ) {
    function wi_freemius_sdk_stub() {
        static $stub = null;
        if ( null === $stub ) {
            $stub = new WI_Freemius_Stub();
        }
        return $stub;
    }

}
if ( !function_exists( 'wi_freemius_sdk_admin_notice_once' ) ) {
    function wi_freemius_sdk_admin_notice_once() {
        static $hooked = false;
        if ( $hooked || !is_admin() ) {
            return;
        }
        $hooked = true;
        add_action( 'admin_notices', function () {
            if ( !current_user_can( 'manage_options' ) ) {
                return;
            }
            echo '<div class="notice notice-error"><p><strong>WebinarIgnition:</strong> ' . esc_html__( 'The Freemius SDK files in this install are incomplete. Delete the webinarignition-premium folder (or use Plugins → delete), then upload the full plugin ZIP again.', 'webinar-ignition' ) . '</p></div>';
        } );
    }

}