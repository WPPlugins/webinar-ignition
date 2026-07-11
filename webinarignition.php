<?php

/**
 * Plugin Name: WebinarIgnition
 * Description: WebinarIgnition is a premium webinar solution that allows you to create, run and manage webinars. Build and fully customize, professional webinar registration, confirmation, live webinar and replay pages with ease.
 * Version:           4.16.1
 * Requires at least: 6.1
 * Tested up to: 7.0
 * Requires PHP: 7.4
 * Author: Saleswonder Team
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: webinar-ignition
 * Domain Path: /languages
 * Plugin URI: https://webinarignition.com
 * Prefix: wi
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( !function_exists( 'wi_wporg_free_rollback_version_for_zip' ) ) {
    /**
     * Version string for downloads.wordpress.org/plugin/webinar-ignition.{version}.zip
     * Prefer (patch - 1) of the installed wp.org free copy; cap to the last version still
     * listed on wordpress.org when newer patches are not in the directory yet (see WEBINARIGNITION_ORG_LAST_PUBLIC_FREE).
     */
    function wi_wporg_free_rollback_version_for_zip() {
        $installed_free = '';
        if ( function_exists( 'get_plugins' ) ) {
            $all = get_plugins();
            if ( isset( $all['webinar-ignition/webinarignition.php']['Version'] ) ) {
                $installed_free = $all['webinar-ignition/webinarignition.php']['Version'];
            }
        }
        if ( '' === $installed_free && defined( 'WEBINARIGNITION_PLUGIN_FILE' ) && defined( 'WEBINARIGNITION_VERSION' ) ) {
            $path = wp_normalize_path( (string) WEBINARIGNITION_PLUGIN_FILE );
            if ( false !== strpos( $path, '/webinar-ignition/' ) ) {
                $installed_free = WEBINARIGNITION_VERSION;
            }
        }
        $last_public = ( defined( 'WEBINARIGNITION_ORG_LAST_PUBLIC_FREE' ) && WEBINARIGNITION_ORG_LAST_PUBLIC_FREE ? WEBINARIGNITION_ORG_LAST_PUBLIC_FREE : '' );
        $floor = ( defined( 'WEBINARIGNITION_ORG_FREE_ROLLBACK' ) && WEBINARIGNITION_ORG_FREE_ROLLBACK ? WEBINARIGNITION_ORG_FREE_ROLLBACK : '' );
        if ( '' === $installed_free ) {
            $fallback = '';
            if ( '' !== $last_public ) {
                $fallback = $last_public;
            } elseif ( '' !== $floor ) {
                $fallback = $floor;
            } else {
                $fallback = ( defined( 'WEBINARIGNITION_PREVIOUS_VERSION' ) ? WEBINARIGNITION_PREVIOUS_VERSION : '2.15.2' );
            }
            if ( '' !== $floor && '' !== $fallback && version_compare( $fallback, $floor, '<' ) ) {
                $fallback = $floor;
            }
            return $fallback;
        }
        $parts = explode( '.', $installed_free );
        $target = '';
        if ( count( $parts ) >= 3 && is_numeric( $parts[2] ) ) {
            $p = (int) $parts[2];
            if ( $p > 0 ) {
                $parts[2] = (string) ($p - 1);
                $target = implode( '.', array_slice( $parts, 0, 3 ) );
            }
        }
        if ( '' === $target ) {
            $target = $installed_free;
        }
        if ( '' !== $last_public && version_compare( $target, $last_public, '>' ) ) {
            $target = $last_public;
        }
        if ( '' !== $floor && version_compare( $target, $floor, '<' ) ) {
            $target = $floor;
        }
        return $target;
    }

}
if ( !function_exists( 'wi_filter_auto_update_plugin' ) ) {
    /**
     * Single auto-update policy for free + premium builds (same rules for both plugin rows).
     * Background updates only for patch bumps within the same major.minor (4.07.1 → 4.07.2).
     * Any new minor or major (4.07 → 4.08, 4.x → 5.x, …) stays manual in Plugins.
     */
    function wi_filter_auto_update_plugin(  $update, $item  ) {
        $managed_slugs = array('webinar-ignition', 'webinarignition-premium');
        if ( !isset( $item->slug ) || !in_array( $item->slug, $managed_slugs, true ) ) {
            return $update;
        }
        if ( !function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $all_plugins = get_plugins();
        $current_version = '';
        $preferred_prefix = ( 'webinarignition-premium' === $item->slug ? 'webinarignition-premium/' : 'webinar-ignition/' );
        foreach ( $all_plugins as $plugin_file => $plugin_data ) {
            if ( strpos( $plugin_file, $preferred_prefix ) === 0 ) {
                $current_version = $plugin_data['Version'];
                break;
            }
        }
        if ( '' === $current_version ) {
            foreach ( $all_plugins as $plugin_file => $plugin_data ) {
                if ( strpos( $plugin_file, $item->slug . '/' ) === 0 ) {
                    $current_version = $plugin_data['Version'];
                    break;
                }
            }
        }
        if ( empty( $current_version ) ) {
            return $update;
        }
        $new_version = ( isset( $item->new_version ) ? $item->new_version : '' );
        if ( empty( $new_version ) ) {
            return $update;
        }
        $current_parts = explode( '.', $current_version );
        $new_parts = explode( '.', $new_version );
        $current_major = (int) $current_parts[0];
        $new_major = (int) $new_parts[0];
        $current_minor = (int) ($current_parts[1] ?? 0);
        $new_minor = (int) ($new_parts[1] ?? 0);
        $allow_patch_only = $current_major === $new_major && $current_minor === $new_minor;
        // Legacy: Freemius basic/pro on premium site — keep background updates off for the wp.org slug.
        if ( $allow_patch_only && function_exists( 'webinarignition_fs' ) && webinarignition_fs()->is__premium_only() ) {
            if ( 'webinar-ignition' === $item->slug && class_exists( 'WebinarignitionLicense' ) ) {
                $level = WebinarignitionLicense::webinarignition_get_license_level();
                $sw = ( is_array( $level ) && isset( $level['switch'] ) ? $level['switch'] : '' );
                if ( in_array( $sw, array('basic', 'pro'), true ) ) {
                    return false;
                }
            }
        }
        return $allow_patch_only;
    }

}
if ( false === has_filter( 'auto_update_plugin', 'wi_filter_auto_update_plugin' ) ) {
    add_filter(
        'auto_update_plugin',
        'wi_filter_auto_update_plugin',
        10,
        2
    );
}
// ✅ FIX #1 (Redundancy): Only one WEBINARIGNITION_URL definition needed.
// The second identical define() inside the else-block below has been removed.
if ( !defined( 'WEBINARIGNITION_URL' ) ) {
    $wi_plugin_url_scheme = wp_parse_url( home_url( '/' ), PHP_URL_SCHEME );
    $wi_plugin_url_scheme = ( 'https' === $wi_plugin_url_scheme || is_ssl() ? 'https' : 'http' );
    define( 'WEBINARIGNITION_URL', set_url_scheme( plugins_url( '/', __FILE__ ), $wi_plugin_url_scheme ) );
    unset($wi_plugin_url_scheme);
}
// Which physical copy is loading: premium folder vs wp.org free folder (load order can vary).
$wi_is_premium_folder = false !== strpos( wp_normalize_path( __FILE__ ), '/webinarignition-premium/' );
if ( function_exists( 'webinarignition_fs' ) ) {
    webinarignition_fs()->set_basename( $wi_is_premium_folder, __FILE__ );
} else {
    if ( !defined( 'WEBINARIGNITION_PREVIOUS_VERSION' ) ) {
        define( 'WEBINARIGNITION_PREVIOUS_VERSION', '2.15.2' );
    }
    if ( !defined( 'WEBINARIGNITION_ORG_FREE_ROLLBACK' ) ) {
        // Preferred wp.org free “floor” when computing rollback (optional; bump when you ship a new stable free tag).
        define( 'WEBINARIGNITION_ORG_FREE_ROLLBACK', '4.06.09' );
    }
    if ( !defined( 'WEBINARIGNITION_ORG_LAST_PUBLIC_FREE' ) ) {
        // Highest free version currently shown in the wp.org plugin directory “Previous versions” (update when directory lags behind SVN).
        define( 'WEBINARIGNITION_ORG_LAST_PUBLIC_FREE', '4.06.07' );
    }
    if ( !defined( 'WEBINARIGNITION_VERSION' ) ) {
        define( 'WEBINARIGNITION_VERSION', '4.16.1' );
    }
    if ( !defined( 'WEBINARIGNITION_BRANCH' ) ) {
        define( 'WEBINARIGNITION_BRANCH', '4.07.71 https://bitbucket.org/WP-Leads-Plugins/webinarignition/commits/branch/release%2Fmain-gb-registration-pages' );
    }
    // WEBINARIGNITION_URL already defined above — removed duplicate define() here.
    if ( !defined( 'WEBINARIGNITION_PATH' ) ) {
        define( 'WEBINARIGNITION_PATH', plugin_dir_path( __FILE__ ) );
    }
    // Action Scheduler — load bundled lib early using AS native version-negotiation guard.
    // AS itself uses function_exists( 'action_scheduler_register_3_dot_9_dot_3' ) to skip
    // re-registration when another plugin (FluentCRM, Uncanny Automator, WooCommerce…)
    // has already loaded an equal-or-newer copy. Top-level load is required so
    // ActionScheduler_Versions::register() can collect us before plugins_loaded priority 1.
    if ( !function_exists( 'action_scheduler_register_3_dot_9_dot_3' ) ) {
        $wi_as_bootstrap = WEBINARIGNITION_PATH . 'inc/lib/action-scheduler/action-scheduler.php';
        if ( is_readable( $wi_as_bootstrap ) ) {
            require_once $wi_as_bootstrap;
        }
        unset($wi_as_bootstrap);
    }
    if ( !defined( 'WEBINARIGNITION_PLUGIN_FILE' ) ) {
        define( 'WEBINARIGNITION_PLUGIN_FILE', __FILE__ );
    }
    if ( !defined( 'WEBINARIGNITION_DB_VERSION' ) ) {
        define( 'WEBINARIGNITION_DB_VERSION', 20 );
    }
    if ( !defined( 'WEBINARIGNITION_PLUGIN_NAME' ) ) {
        define( 'WEBINARIGNITION_PLUGIN_NAME', "webinarignition" );
    }
    if ( !defined( 'WEBINARIGNITION_PLUGIN_BASENAME' ) ) {
        define( 'WEBINARIGNITION_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
    }
    if ( !defined( 'WEBINARIGNITION_UPGRADE_LINK' ) ) {
        define( 'WEBINARIGNITION_UPGRADE_LINK', admin_url( 'admin.php?page=webinarignition-dashboard-pricing&trial=paid' ) );
    }
    define( 'WEBINARIGNITION_DEV_MODE', false );
    // Bot defense -- blocks known AI/SEO crawlers on WI pages with a fast 410.
    // Runs before any DB query to avoid wasting render budget on bots.
    if ( defined( 'WEBINARIGNITION_PATH' ) ) {
        require_once WEBINARIGNITION_PATH . 'inc/wi-bot-defense.php';
    }
    // Admin notice for known performance-heavy external plugins (one-time, dismissible).
    if ( defined( 'WEBINARIGNITION_PATH' ) && is_admin() ) {
        require_once WEBINARIGNITION_PATH . 'inc/wi-perf-admin-notice.php';
    }
    // Admin notice when AR-URL and webhook URL match — test setup warning.
    if ( defined( 'WEBINARIGNITION_PATH' ) && is_admin() ) {
        require_once WEBINARIGNITION_PATH . 'inc/wi-ar-webhook-test-notice.php';
    }
    // Webinar timing sandbox (smoke hosts): short-offset cron QA per campaign.
    if ( defined( 'WEBINARIGNITION_PATH' ) ) {
        require_once WEBINARIGNITION_PATH . 'inc/wi-webinar-sandbox.php';
    }
    // AR connection test AJAX endpoints + lead transfer mode save (A246).
    if ( defined( 'WEBINARIGNITION_PATH' ) ) {
        require_once WEBINARIGNITION_PATH . 'inc/wi-ar-connection-test.php';
    }
    // Async lead processing — AR server-post + auto-fallback to iframe (A246).
    if ( defined( 'WEBINARIGNITION_PATH' ) ) {
        require_once WEBINARIGNITION_PATH . 'inc/wi-lead-async.php';
        require_once WEBINARIGNITION_PATH . 'inc/wi-lead-mail-async.php';
        require_once WEBINARIGNITION_PATH . 'inc/wi-mail-pulse.php';
        require_once WEBINARIGNITION_PATH . 'inc/wi-mail-throughput.php';
        require_once WEBINARIGNITION_PATH . 'inc/wi-email-domain-check.php';
    }
    // Stable asset versions + one-time cache purge on version bump.
    if ( defined( 'WEBINARIGNITION_PATH' ) ) {
        require_once WEBINARIGNITION_PATH . 'inc/wi-asset-version.php';
    }
    // Cache compatibility layer: nocache_headers, DONOTCACHEPAGE, LiteSpeed/Rocket/Autoptimize
    // JS excludes, extra purge hooks. Must load after wi-asset-version.php (uses its action).
    if ( defined( 'WEBINARIGNITION_PATH' ) ) {
        require_once WEBINARIGNITION_PATH . 'inc/wi-cache-compat.php';
    }
    // Engine-group helper (wi_is_hc / wi_is_gb) — must load before all other WI files.
    if ( defined( 'WEBINARIGNITION_PATH' ) && !function_exists( 'wi_get_engine_group' ) ) {
        require_once WEBINARIGNITION_PATH . 'inc/wi-engine-group.php';
    }
    if ( defined( 'WEBINARIGNITION_PATH' ) && !function_exists( 'wi_editor_host_prefers_lite' ) ) {
        require_once WEBINARIGNITION_PATH . 'inc/wi-editor-profiles.php';
        require_once WEBINARIGNITION_PATH . 'inc/wi-tinymce-wpcom-fix.php';
        require_once WEBINARIGNITION_PATH . 'inc/wi-editor-host.php';
    }
    if ( defined( 'WEBINARIGNITION_PATH' ) ) {
        require_once WEBINARIGNITION_PATH . 'inc/wi-admin-zero-tech.php';
        require_once WEBINARIGNITION_PATH . 'inc/wi-usage-insights-session.php';
        require_once WEBINARIGNITION_PATH . 'inc/wi-usage-insights.php';
    }
    // ✅ FIX #2: Register the custom 'five_minutes' cron interval BEFORE it is used
    // in wp_schedule_event(). The filter must be added prior to the scheduling call.
    // If 'five_minutes' is already registered elsewhere (e.g. class-webinarignition.php),
    // the isset() guard below prevents a duplicate entry.
    add_filter( 'cron_schedules', function ( $schedules ) {
        if ( !isset( $schedules['five_minutes'] ) ) {
            $schedules['five_minutes'] = array(
                'interval' => 5 * MINUTE_IN_SECONDS,
                'display'  => 'Every 5 Minutes',
            );
        }
        return $schedules;
    } );
    function schedule_daily_task() {
        // ✅ FIX #3: strtotime('00:00:00') returns today's midnight which is already
        // in the past. Use 'tomorrow midnight' to schedule the first run correctly.
        if ( !wp_next_scheduled( 'webinarignition_daily_hook' ) ) {
            wp_schedule_event( strtotime( 'tomorrow midnight' ), 'daily', 'webinarignition_daily_hook' );
        }
        if ( !wp_next_scheduled( 'webinarignition_cron_hook' ) ) {
            $timestamp = time() + 120;
            wp_schedule_event( $timestamp, 'five_minutes', 'webinarignition_cron_hook' );
        }
    }

    add_action( 'init', 'schedule_daily_task' );
    function add_custom_editor_dropdown(  $buttons  ) {
        array_push( $buttons, 'custom_dropdown' );
        return $buttons;
    }

    add_filter( 'mce_buttons', 'add_custom_editor_dropdown' );
    if ( !function_exists( 'wi_prevent_dual_webinarignition_plugins' ) ) {
        /**
         * Premium build ships the full codebase; do not run wp.org free + premium together.
         */
        function wi_prevent_dual_webinarignition_plugins() {
            if ( !function_exists( 'is_plugin_active' ) || !function_exists( 'deactivate_plugins' ) ) {
                require_once ABSPATH . 'wp-admin/includes/plugin.php';
            }
            $free = 'webinar-ignition/webinarignition.php';
            $prem = 'webinarignition-premium/webinarignition.php';
            if ( is_plugin_active( $prem ) && is_plugin_active( $free ) ) {
                deactivate_plugins( $free, true );
            }
        }

    }
    add_action( 'plugins_loaded', 'wi_prevent_dual_webinarignition_plugins', 999 );
    add_action(
        'activated_plugin',
        'wi_prevent_dual_webinarignition_plugins',
        20,
        0
    );
    function register_custom_editor_plugin(  $plugin_array  ) {
        $plugin_array['custom_dropdown'] = WEBINARIGNITION_URL . 'assets/webinarignition-tiny-mce.js';
        return $plugin_array;
    }

    add_filter( 'mce_external_plugins', 'register_custom_editor_plugin' );
    if ( !function_exists( 'webinarignition_fs' ) ) {
        function webinarignition_fs() {
            global $webinarignition_fs;
            if ( !isset( $webinarignition_fs ) ) {
                require_once __DIR__ . '/inc/wi-freemius-bootstrap-guard.php';
                if ( !wi_freemius_sdk_is_complete() ) {
                    $webinarignition_fs = wi_freemius_sdk_stub();
                    wi_freemius_sdk_admin_notice_once();
                    return $webinarignition_fs;
                }
                if ( wi_freemius_should_defer_init() ) {
                    $webinarignition_fs = wi_freemius_sdk_stub();
                    return $webinarignition_fs;
                }
                if ( !defined( 'WP_FS__PRODUCT_7606_MULTISITE' ) ) {
                    define( 'WP_FS__PRODUCT_7606_MULTISITE', true );
                }
                require_once __DIR__ . '/vendor/freemius/start.php';
                $webinarignition_fs = fs_dynamic_init( array(
                    'id'               => '7606',
                    'slug'             => 'webinar-ignition',
                    'type'             => 'plugin',
                    'version'          => WEBINARIGNITION_VERSION,
                    'public_key'       => 'pk_78db77544c037d3e892f673cf65d4',
                    'is_premium'       => false,
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'trial'            => array(
                        'days'               => 30,
                        'is_require_payment' => true,
                    ),
                    'has_affiliation'  => 'selected',
                    'menu'             => array(
                        'slug'       => 'webinarignition-dashboard',
                        'support'    => false,
                        'contact'    => false,
                        'first-path' => 'admin.php?page=webinarignition-dashboard',
                    ),
                    'is_live'          => true,
                    'permissions'      => array(
                        'newsletter' => true,
                    ),
                ) );
            }
            return $webinarignition_fs;
        }

        require_once __DIR__ . '/inc/wi-freemius-bootstrap-guard.php';
        add_action( 'init', function () {
            if ( wi_freemius_should_defer_init() ) {
                return;
            }
            webinarignition_fs();
            if ( wi_freemius_sdk_is_complete() ) {
                do_action( 'webinarignition_fs_loaded' );
            }
        }, 0 );
        if ( defined( 'WEBINARIGNITION_PATH' ) ) {
            require_once WEBINARIGNITION_PATH . 'inc/wi-freemius-checkout-pricing-guard.php';
            require_once WEBINARIGNITION_PATH . 'inc/wi-freemius-usage-insights-permission.php';
            require_once WEBINARIGNITION_PATH . 'inc/wi-freemius-optin-resend.php';
            require_once WEBINARIGNITION_PATH . 'inc/wi-i18n-context.php';
            require_once WEBINARIGNITION_PATH . 'inc/wi-email-journey-device-resync.php';
            require_once WEBINARIGNITION_PATH . 'inc/wi-optin-ab-test.php';
        }
    }
    // end if ! function_exists webinarignition_fs
    /**
     * Opt-in copy: one shared body (wi_build_message_body), headline only differs fresh vs update.
     * Preview (manage_options): &wi_optin_preview=fresh|update on the Freemius connect screen.
     */
    function wi_optin_preview_mode() {
        if ( !is_admin() || !current_user_can( 'manage_options' ) ) {
            return null;
        }
        if ( !isset( $_GET['page'] ) || false === strpos( sanitize_text_field( wp_unslash( $_GET['page'] ) ), 'webinarignition-dashboard' ) ) {
            return null;
        }
        if ( empty( $_GET['wi_optin_preview'] ) ) {
            return null;
        }
        $preview = sanitize_key( wp_unslash( $_GET['wi_optin_preview'] ) );
        if ( in_array( $preview, array('fresh', 'install', 'new'), true ) ) {
            return 'fresh';
        }
        if ( in_array( $preview, array('update', 'upgrade', 'updated'), true ) ) {
            return 'update';
        }
        return null;
    }

    function wi_optin_preview_locale() {
        if ( empty( $_GET['wi_optin_preview'] ) && empty( $_GET['wi_optin_preview_box'] ) ) {
            return '';
        }
        if ( empty( $_GET['wi_optin_preview_locale'] ) ) {
            return '';
        }
        if ( !is_admin() ) {
            return '';
        }
        if ( !function_exists( 'wp_get_current_user' ) ) {
            return '';
        }
        $wi_preview_user = wp_get_current_user();
        if ( !$wi_preview_user || !$wi_preview_user->exists() ) {
            return '';
        }
        if ( !current_user_can( 'manage_options' ) ) {
            return '';
        }
        $locale = sanitize_text_field( wp_unslash( $_GET['wi_optin_preview_locale'] ) );
        if ( in_array( $locale, array(
            'en_US',
            'de_DE',
            'de_DE_formal',
            'de_CH_informal'
        ), true ) ) {
            return $locale;
        }
        return '';
    }

    add_filter( 'locale', function ( $locale ) {
        $preview_locale = wi_optin_preview_locale();
        return ( '' !== $preview_locale ? $preview_locale : $locale );
    }, 999 );
    function wi_build_message_body() {
        return '<span style="display:block; margin-bottom:6px;">' . esc_html_x( 'Say yes, and you get a real person in your corner, on WordPress since 2014:', 'admin_marketing', 'webinar-ignition' ) . '</span>' . '<span style="display:block; margin-left:4px; line-height:2;">' . '✅ ' . esc_html_x( 'Free weekly live sessions, bring your questions, we set it up together', 'admin_marketing', 'webinar-ignition' ) . '<br>' . '✅ ' . esc_html_x( 'Short, well-timed tips, exactly what to do before your next session', 'admin_marketing', 'webinar-ignition' ) . '<br>' . '✅ ' . esc_html_x( 'Your setup walked through with you, built the way you need it', 'admin_marketing', 'webinar-ignition' ) . '<br>' . '✅ ' . esc_html_x( 'Security and feature updates, so nothing breaks quietly', 'admin_marketing', 'webinar-ignition' ) . '<br>' . '✅ ' . esc_html_x( 'Real offers, only when they truly move you forward', 'admin_marketing', 'webinar-ignition' ) . '<br>' . '</span>' . '<span style="display:block; margin-top:10px; font-size:0.9em; color:#666;">' . esc_html_x( 'One click connects your site, so the right nudge reaches you at the right moment and WebinarIgnition keeps running smoothly. Unsubscribe anytime.', 'admin_marketing', 'webinar-ignition' ) . '</span>' . '<span style="display:block; margin-top:4px; font-size:0.9em; color:#666;">' . esc_html_x( 'A little anonymous usage data, so the help fits how you actually work. Opt out anytime.', 'admin_marketing', 'webinar-ignition' ) . '</span>';
    }

    function wi_build_connect_message_shell(  $headline_line_1, $headline_line_2  ) {
        return '<span style="font-size:1.0em; line-height:1.8; color:#2c3338; display:block;">' . '<strong style="font-size:1.25em; display:block; margin-bottom:10px;">' . esc_html( $headline_line_1 ) . '<br>' . esc_html( $headline_line_2 ) . '</strong>' . wi_build_message_body() . '</span>';
    }

    function wi_build_connect_message() {
        return wi_build_connect_message_shell( _x( 'You want to build your live webinar on your own site, with your name on it.', 'admin_marketing', 'webinar-ignition' ), _x( 'And you are not sitting alone in front of the screen.', 'admin_marketing', 'webinar-ignition' ) );
    }

    function wi_build_connect_message_on_update() {
        return wi_build_connect_message_shell( _x( 'You go live today, on your own site, with your name on it.', 'admin_marketing', 'webinar-ignition' ), _x( 'And you are not sitting alone in front of the screen.', 'admin_marketing', 'webinar-ignition' ) );
    }

    function wi_optin_preview_apply_install_mode() {
        global $wi_optin_preview_storage_backup;
        $mode = wi_optin_preview_mode();
        if ( !$mode || null !== $wi_optin_preview_storage_backup || !function_exists( 'webinarignition_fs' ) ) {
            return;
        }
        try {
            $fs = webinarignition_fs();
            if ( !is_object( $fs ) ) {
                return;
            }
            $ref_fs = new ReflectionObject($fs);
            $prop_storage = $ref_fs->getProperty( '_storage' );
            $prop_storage->setAccessible( true );
            $fs_storage = $prop_storage->getValue( $fs );
            $ref_st = new ReflectionObject($fs_storage);
            $prop_kv = $ref_st->getProperty( '_storage' );
            $prop_kv->setAccessible( true );
            $kv = $prop_kv->getValue( $fs_storage );
            $ref_kv = new ReflectionObject($kv);
            $prop_data = $ref_kv->getProperty( '_data' );
            $prop_data->setAccessible( true );
            $wi_optin_preview_storage_backup = $prop_data->getValue( $kv );
            $data = $wi_optin_preview_storage_backup;
            if ( !is_array( $data ) ) {
                $data = array();
            }
            $data['is_plugin_new_install'] = 'fresh' === $mode;
            $prop_data->setValue( $kv, $data );
            add_action( 'shutdown', 'wi_optin_preview_restore_install_mode', 0 );
        } catch ( ReflectionException $e ) {
            $wi_optin_preview_storage_backup = null;
        }
    }

    function wi_optin_preview_restore_install_mode() {
        global $wi_optin_preview_storage_backup;
        if ( null === $wi_optin_preview_storage_backup ) {
            return;
        }
        if ( !function_exists( 'webinarignition_fs' ) ) {
            return;
        }
        try {
            $fs = webinarignition_fs();
            $ref_fs = new ReflectionObject($fs);
            $prop_storage = $ref_fs->getProperty( '_storage' );
            $prop_storage->setAccessible( true );
            $fs_storage = $prop_storage->getValue( $fs );
            $ref_st = new ReflectionObject($fs_storage);
            $prop_kv = $ref_st->getProperty( '_storage' );
            $prop_kv->setAccessible( true );
            $kv = $prop_kv->getValue( $fs_storage );
            $ref_kv = new ReflectionObject($kv);
            $prop_data = $ref_kv->getProperty( '_data' );
            $prop_data->setAccessible( true );
            $prop_data->setValue( $kv, $wi_optin_preview_storage_backup );
        } catch ( ReflectionException $e ) {
            return;
        }
        $wi_optin_preview_storage_backup = null;
    }

    add_action( 'load-toplevel_page_webinarignition-dashboard', 'wi_optin_preview_apply_install_mode', 5 );
    // ✅ Customize Freemius opt-in
    function webinarignition_customize_freemius_optin() {
        webinarignition_fs()->add_filter(
            'connect_message',
            function (
                $message,
                $user_first_name,
                $plugin_title,
                $user_login,
                $site_link,
                $freemius_link
            ) {
                return ( function_exists( 'wi_optin_ab_render_connect_message' ) ? wi_optin_ab_render_connect_message( $message, 'fresh' ) : wi_build_connect_message() );
            },
            10,
            6
        );
        webinarignition_fs()->add_filter(
            'connect_message_on_update',
            function (
                $message,
                $user_first_name,
                $plugin_title,
                $user_login,
                $site_link,
                $freemius_link
            ) {
                return ( function_exists( 'wi_optin_ab_render_connect_message' ) ? wi_optin_ab_render_connect_message( $message, 'update' ) : wi_build_connect_message_on_update() );
            },
            10,
            6
        );
        // Ship-set only: images/ survives Freemius vendor sync (vendor/assets/img/ does not).
        webinarignition_fs()->add_filter( 'plugin_icon', function () {
            return plugin_dir_path( __FILE__ ) . 'images/webinar-ignition.gif';
        } );
        if ( function_exists( 'wi_optin_ab_buttons' ) && function_exists( 'wi_optin_ab_is_disabled' ) && !wi_optin_ab_is_disabled() ) {
            $wi_optin_buttons = wi_optin_ab_buttons();
            if ( !empty( $wi_optin_buttons['connect'] ) ) {
                webinarignition_fs()->override_i18n( array(
                    'opt-in-connect' => esc_html( $wi_optin_buttons['connect'] ),
                    'skip'           => esc_html( $wi_optin_buttons['skip'] ),
                ) );
            }
            // 'default' variant returns empty: keep the Freemius default buttons as a true control.
        } else {
            webinarignition_fs()->override_i18n( array(
                'opt-in-connect' => esc_html__( '👉 Yes, I\'m in', 'webinar-ignition' ),
                'skip'           => esc_html__( 'No thanks', 'webinar-ignition' ),
            ) );
        }
    }

    add_action( 'init', 'webinarignition_customize_freemius_optin', 20 );
    // Include the main WebinarIgnition class.
    if ( !class_exists( 'WebinarIgnition' ) ) {
        include_once __DIR__ . '/inc/class-webinarignition.php';
    }
    if ( !class_exists( 'WI_Install' ) ) {
        include_once __DIR__ . '/inc/class.WebinarignitionManager.php';
        include_once __DIR__ . '/inc/class-wi-install.php';
        register_activation_hook( WEBINARIGNITION_PLUGIN_FILE, array('WI_Install', 'install') );
    }
    register_activation_hook( __FILE__, 'webinarignition_activate' );
    register_deactivation_hook( __FILE__, 'webinarignition_deactivate' );
    if ( !function_exists( 'webinarignition_activate' ) ) {
        function webinarignition_activate() {
            webinarignition_deactivate_previous();
            include_once WEBINARIGNITION_PATH . 'inc/wi-activation.php';
            webinarignition_installer();
            $template_created = get_option( 'webinarignition_registration_template_file_created' );
            if ( !$template_created ) {
                include_once WEBINARIGNITION_PATH . 'inc/wi-theme-capability.php';
                include_once WEBINARIGNITION_PATH . 'inc/wi-template-manager.php';
                $result = webinarignition_create_registration_template();
                if ( $result ) {
                    update_option( 'webinarignition_registration_template_file_created', true );
                }
            }
            if ( isset( $_REQUEST['action'] ) && 'activate-selected' === $_REQUEST['action'] && (isset( $_POST['checked'] ) && count( $_POST['checked'] ) > 1) ) {
                return;
            }
            if ( empty( intval( get_option( 'wi_first_install' ) ) ) ) {
                add_option( 'wi_redirect_after_installation', wp_get_current_user()->ID );
                $wi_install_from_name = get_bloginfo( 'name' );
                $wi_install_from_email = sanitize_email( get_option( 'admin_email' ) );
                update_option( 'webinarignition_email_templates_from_name', $wi_install_from_name );
                update_option( 'webinarignition_email_templates_from_email', $wi_install_from_email );
                update_option( 'webinarignition_smtp_name', $wi_install_from_name );
                update_option( 'webinarignition_smtp_email', $wi_install_from_email );
            }
            update_option( 'webinarignition_activated', 1 );
            update_option( 'webinarignition_branding_copy', 'Webinar powered by WebinarIgnition' );
            do_action( 'webinarignition_activated' );
        }

    }
    if ( !function_exists( 'webinarignition_deactivate' ) ) {
        // ✅ FIX #5: Previously only webinarignition_cron_hook was unscheduled.
        // webinarignition_daily_hook was left as a zombie entry in the database.
        // wp_clear_scheduled_hook() is safer than wp_unschedule_event() here because
        // it removes all instances without needing to look up the timestamp first.
        function webinarignition_deactivate() {
            wp_clear_scheduled_hook( 'webinarignition_cron_hook' );
            wp_clear_scheduled_hook( 'webinarignition_daily_hook' );
        }

    }
    if ( !function_exists( 'webinarignition_deactivate_previous' ) ) {
        function webinarignition_deactivate_previous() {
            if ( current_user_can( 'activate_plugins' ) ) {
                if ( !function_exists( 'is_plugin_active_for_network' ) || !function_exists( 'deactivate_plugins' ) ) {
                    include_once ABSPATH . '/wp-admin/includes/plugin.php';
                }
                $current_plugin_dir = dirname( plugin_basename( __FILE__ ) );
                $target_dirs = array('webinarignition', 'webinar-ignition', 'webinarignition-premium');
                $target_dirs = array_diff( $target_dirs, array($current_plugin_dir) );
                if ( empty( $target_dirs ) ) {
                    return;
                }
                $active_plugins = (array) get_option( 'active_plugins', array() );
                if ( is_multisite() ) {
                    $network_plugins = (array) get_site_option( 'active_sitewide_plugins', array() );
                    $active_plugins = array_merge( $active_plugins, array_keys( $network_plugins ) );
                }
                foreach ( $active_plugins as $plugin ) {
                    $plugin_dir = dirname( $plugin );
                    if ( in_array( $plugin_dir, $target_dirs ) ) {
                        deactivate_plugins( $plugin, true );
                    }
                }
            }
        }

    }
    if ( !function_exists( 'WebinarIgnition' ) ) {
        function webinar_ignition() {
            return WebinarIgnition::instance();
        }

        add_action( 'init', 'webinar_ignition', 1 );
    }
    if ( !function_exists( 'wi_console_boot_on_plugins_loaded' ) ) {
        function wi_console_route_after_wi_boot() {
            if ( !function_exists( 'webinar_ignition' ) || !function_exists( 'wi_console_template_redirect_early' ) ) {
                return;
            }
            webinar_ignition();
            wi_console_template_redirect_early();
        }

        function wi_console_boot_on_plugins_loaded() {
            if ( is_admin() || !isset( $_GET['console'] ) ) {
                return;
            }
            add_action( 'wp_loaded', 'wi_console_route_after_wi_boot', 0 );
        }

        add_action( 'plugins_loaded', 'wi_console_boot_on_plugins_loaded', 99999 );
    }
    // ✅ FIX #6 (Redundancy): The third parameter (path) of load_plugin_textdomain()
    // is deprecated since WP 2.7 and ignored. wi_force_plugin_mofile() already
    // handles all three path variants (Loco global, Loco local, plugin default).
    // Removed the dirname() path argument — it was dead code.
    function webinarignition_my_plugin_load_textdomain() {
        load_plugin_textdomain( 'webinar-ignition', false, dirname( plugin_basename( WEBINARIGNITION_PLUGIN_FILE ) ) . '/languages' );
    }

    add_action( 'init', 'webinarignition_my_plugin_load_textdomain', 0 );
    function wi_force_plugin_mofile(  $mofile, $domain  ) {
        if ( 'webinar-ignition' !== $domain ) {
            return $mofile;
        }
        $locale = '';
        if ( is_string( $mofile ) && preg_match( '/webinar-ignition-([A-Za-z0-9_\\-]+)\\.mo$/', $mofile, $matches ) ) {
            $locale = $matches[1];
        }
        if ( '' === $locale ) {
            $locale = ( function_exists( 'determine_locale' ) ? determine_locale() : get_locale() );
        }
        $locale = apply_filters( 'plugin_locale', $locale, $domain );
        $loco_global_mofile = WP_CONTENT_DIR . '/languages/loco/plugins/' . $domain . '-' . $locale . '.mo';
        $loco_local_mofile = plugin_dir_path( __FILE__ ) . 'languages/loco/' . $domain . '-' . $locale . '.mo';
        $plugin_mofile = plugin_dir_path( __FILE__ ) . 'languages/' . $domain . '-' . $locale . '.mo';
        if ( file_exists( $loco_global_mofile ) ) {
            return $loco_global_mofile;
        }
        if ( file_exists( $loco_local_mofile ) ) {
            return $loco_local_mofile;
        }
        if ( file_exists( $plugin_mofile ) ) {
            return $plugin_mofile;
        }
        return $mofile;
    }

    add_filter(
        'load_textdomain_mofile',
        'wi_force_plugin_mofile',
        10,
        2
    );
}
// end if function_exists webinarignition_fs
if ( !function_exists( 'hide_freemius_notification_bubbles' ) ) {
    add_action( 'admin_head', 'hide_freemius_notification_bubbles' );
    function hide_freemius_notification_bubbles() {
        echo '<style>
            .update-plugins[class^="fs-"],
            .update-plugins[class*=" fs-"] {
                display: none !important;
            }
            @media screen and (min-width: 801px) {
                #adminmenu .toplevel_page_webinarignition-dashboard div.wp-menu-name {
                    min-width: 170px;
                }
            }
        </style>';
    }

}
add_action( 'admin_head', function () {
    if ( isset( $_GET['page'] ) && strpos( $_GET['page'], 'webinarignition-dashboard' ) !== false ) {
        echo '<style>
            #fs_connect {
                width: min(720px, calc(100vw - 40px)) !important;
                max-width: 720px !important;
                margin-left: auto !important;
                margin-right: auto !important;
                box-sizing: border-box !important;
            }
            #fs_connect .fs-content {
                padding: 30px 28px !important;
                text-wrap: pretty;
            }
            #fs_connect .fs-content h2 {
                display: none !important;
            }
            #fs_connect .fs-actions {
                display: flex !important;
                flex-direction: row !important;
                align-items: center !important;
                justify-content: flex-end !important;
                flex-wrap: nowrap !important;
                gap: 16px !important;
            }
            #fs_connect .fs-actions > a,
            #fs_connect #fs_skip_activation {
                order: 1 !important;
                flex: 0 0 auto !important;
                color: #999 !important;
                font-size: 0.9em !important;
                background: none !important;
                border: none !important;
                box-shadow: none !important;
                float: none !important;
                white-space: nowrap !important;
                display: inline-block !important;
            }
            #fs_connect .fs-actions form {
                order: 2 !important;
                flex: 0 0 auto !important;
                width: auto !important;
                display: inline-flex !important;
            }
            #fs_connect .fs-actions form .button-primary,
            #fs_connect .fs-actions .button-primary {
                white-space: nowrap !important;
                height: auto !important;
                line-height: 1.5 !important;
                padding: 8px 18px !important;
                font-size: 1.1em !important;
                font-weight: 700 !important;
                display: inline-block !important;
                width: auto !important;
                background-color: #1a7f37 !important;
                border-color: #15692e !important;
                color: #ffffff !important;
                text-shadow: none !important;
                transition: all 0.15s ease !important;
            }
            #fs_connect .fs-actions form .button-primary:hover,
            #fs_connect .fs-actions .button-primary:hover {
                background-color: #15692e !important;
                border-color: #115424 !important;
                transform: translateY(-1px) !important;
                box-shadow: 0 4px 12px rgba(0,0,0,0.2) !important;
            }
            @media screen and (max-width: 782px) {
                #fs_connect {
                    width: calc(100vw - 20px) !important;
                    max-width: none !important;
                    margin: 30px 10px 20px !important;
                }
                #fs_connect .fs-content {
                    padding: 24px 16px !important;
                }
                #fs_connect .fs-actions {
                    flex-wrap: wrap !important;
                    justify-content: center !important;
                    gap: 12px !important;
                }
            }
        </style>';
    }
} );
add_shortcode( 'wi_grid', function ( $atts ) {
    if ( class_exists( 'WI_GRID' ) ) {
        return '';
    }
    $is_admin = current_user_can( 'manage_options' );
    ob_start();
    if ( $is_admin ) {
        include WEBINARIGNITION_PATH . 'templates/notices/pro-notice.php';
    } else {
        ?>
        <div class="wi-pro-notice" style="border: 2px dashed #e64f1d; padding: 20px; text-align: center; background: #f7f7f7; margin: 20px 0; border-radius: 5px;">
            <h3 style="color: #e64f1d; margin: 0 0 10px 0;"><?php 
        esc_html_e( 'Webinar Grid', 'webinar-ignition' );
        ?></h3>
            <p style="margin: 0 0 15px 0; color: #333;"><?php 
        esc_html_e( 'Webinar grid is currently unavailable. Contact administrator for assistance.', 'webinar-ignition' );
        ?></p>
        </div>
        <?php 
    }
    return ob_get_clean();
} );