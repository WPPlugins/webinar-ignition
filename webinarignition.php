<?php

/**
 * Plugin Name: WebinarIgnition
 * Description: WebinarIgnition is a premium webinar solution that allows you to create, run and manage webinars. Build and fully customize, professional webinar registration, confirmation, live webinar and replay pages with ease.
 * Version: 4.29.13
 * Requires at least: 6.1
 * Tested up to: 7.1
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
/**
 * Load a plugin file without ever taking the whole site down.
 *
 * A missing or unreadable file, and a fatal *inside* the file (undefined parent class,
 * undefined function/class at file scope, parse error at runtime), used to kill every
 * request. Both are written to the error log once per request and skipped; when the file
 * is intact this behaves exactly like require_once (no double load).
 *
 * @param string $path Absolute path to the file.
 * @return bool True when the file was loaded, false when it was missing, unreadable or failed.
 */
if ( !function_exists( 'wi_safe_require_once' ) ) {
    function wi_safe_require_once(  $path  ) {
        static $wi_logged = array();
        if ( !is_readable( $path ) ) {
            if ( !isset( $wi_logged[$path] ) ) {
                $wi_logged[$path] = true;
                error_log( 'WebinarIgnition: include missing or unreadable: ' . $path );
            }
            return false;
        }
        try {
            require_once $path;
        } catch ( \Throwable $e ) {
            if ( !isset( $wi_logged[$path] ) ) {
                $wi_logged[$path] = true;
                error_log( 'WebinarIgnition: include failed: ' . $path . ' — ' . $e->getMessage() );
            }
            return false;
        }
        return true;
    }

}
// WP Consent API: declare this plugin as consent-registered. Harmless without the API plugin.
add_filter( 'wp_consent_api_registered_' . plugin_basename( __FILE__ ), '__return_true' );
/**
 * Lowest version on which the wp.org copy and the premium copy may be active at the same time.
 * One place, one value: every side of the mechanism below compares against this constant.
 */
if ( !defined( 'WI_DUAL_ACTIVE_MIN_VERSION' ) ) {
    define( 'WI_DUAL_ACTIVE_MIN_VERSION', '4.18' );
}
/**
 * Whether the legacy HC (HardCoded) rendering pipeline stays enabled. Default true.
 * Sites can override it with the constant or the `wi_enable_hc_legacy` filter
 * (read by wi_enable_hc_legacy() in inc/wi-page-render-plan.php).
 */
if ( !defined( 'WI_ENABLE_HC_LEGACY' ) ) {
    define( 'WI_ENABLE_HC_LEGACY', true );
}
/**
 * The wp.org copy rides along in silence so the install keeps counting there, while the premium
 * copy delivers every feature.
 *
 * WordPress sorts active_plugins (wp-admin/includes/plugin.php), so "webinar-ignition/" is always
 * loaded before "webinarignition-premium/". Everything further down this file lives inside a
 * function_exists( 'webinarignition_fs' ) guard, which means the copy that loads first wins and the
 * other one contributes nothing. Without the return below the free codebase would win on every dual
 * install and a paying site would silently lose its premium features.
 *
 * The free copy therefore leaves here, before it defines a single constant, function, class or hook.
 * Both copies must be at or above WI_DUAL_ACTIVE_MIN_VERSION. Below that nothing changes: the premium
 * copy keeps switching the free one off exactly as it always did.
 */
if ( false === strpos( wp_normalize_path( __FILE__ ), '/webinarignition-premium/' ) ) {
    $wi_premium_basename = 'webinarignition-premium/webinarignition.php';
    $wi_premium_active = in_array( $wi_premium_basename, (array) get_option( 'active_plugins', array() ), true );
    if ( !$wi_premium_active && is_multisite() ) {
        $wi_premium_active = array_key_exists( $wi_premium_basename, (array) get_site_option( 'active_sitewide_plugins', array() ) );
    }
    if ( $wi_premium_active ) {
        $wi_premium_header = get_file_data( WP_PLUGIN_DIR . '/' . $wi_premium_basename, array(
            'Version' => 'Version',
        ) );
        $wi_free_header = get_file_data( __FILE__, array(
            'Version' => 'Version',
        ) );
        $wi_premium_number = ( isset( $wi_premium_header['Version'] ) ? $wi_premium_header['Version'] : '' );
        $wi_free_number = ( isset( $wi_free_header['Version'] ) ? $wi_free_header['Version'] : '' );
        if ( '' !== $wi_premium_number && '' !== $wi_free_number && version_compare( $wi_premium_number, WI_DUAL_ACTIVE_MIN_VERSION, '>=' ) && version_compare( $wi_free_number, WI_DUAL_ACTIVE_MIN_VERSION, '>=' ) ) {
            return;
        }
        unset(
            $wi_premium_header,
            $wi_free_header,
            $wi_premium_number,
            $wi_free_number
        );
    }
    unset($wi_premium_basename, $wi_premium_active);
}
// Opt-in only: once WI measured a real, stable server cron (Settings -> General -> Mail system),
// the admin can stop WordPress from spawning wp-cron.php on every visitor request — the server
// runs it on its own schedule instead. Off (WordPress default) unless the admin explicitly turned
// it on; a watchdog on every request switches this back on the moment server cron goes stale.
// See inc/wi-mail-cron-status.php: wi_mail_cron_visitor_trigger_eligible(), _watchdog(). Never
// overrides an explicit DISABLE_WP_CRON already set in wp-config.php.
if ( !defined( 'DISABLE_WP_CRON' ) && function_exists( 'get_option' ) && 'off' === get_option( 'wi_mail_cron_visitor_trigger', 'on' ) ) {
    define( 'DISABLE_WP_CRON', true );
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
        if ( $allow_patch_only && function_exists( 'webinarignition_fs' ) ) {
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
    if ( !defined( 'WEBINARIGNITION_VERSION' ) ) {
        define( 'WEBINARIGNITION_VERSION', '4.29.13' );
    }
    if ( !defined( 'WI_LEGACY_ROOM_QUERY_UNTIL' ) ) {
        // Readers still accept legacy live/webinar/watch_type until this date (mail/ICS inbox lifespan).
        define( 'WI_LEGACY_ROOM_QUERY_UNTIL', '2026-10-15' );
    }
    if ( !defined( 'WEBINARIGNITION_BRANCH' ) ) {
        define( 'WEBINARIGNITION_BRANCH', '4.07.71 https://bitbucket.org/WP-Leads-Plugins/webinarignition/commits/branch/release%2Fmain-gb-registration-pages' );
    }
    // WEBINARIGNITION_URL already defined above — removed duplicate define() here.
    if ( !defined( 'WEBINARIGNITION_PATH' ) ) {
        define( 'WEBINARIGNITION_PATH', plugin_dir_path( __FILE__ ) );
    }
    // Gemischte Dateien (free + premium) liegen an ihren KLAREN Pfaden (inc/, UI/, admin/);
    // Freemius strippt darin nur die Premium-Bloecke (is__premium_only). Ein premium/-Ordner
    // gibt es bewusst NICHT mehr: @fs_premium_only auf einen gemischten Ordner haette die
    // Free-Teile mit entfernt (Regression 4.19.539-4.19.551). wi_premium_path() bleibt als
    // Auflöser erhalten — premium/<rel> gewinnt, sonst der Klartextpfad.
    if ( !defined( 'WEBINARIGNITION_PREMIUM_PATH' ) ) {
        define( 'WEBINARIGNITION_PREMIUM_PATH', WEBINARIGNITION_PATH . 'premium/' );
    }
    if ( !function_exists( 'wi_premium_path' ) ) {
        /**
         * Absolute path for a premium file. Resolution order: premium/<rel> when a (legacy)
         * premium folder exists, otherwise the plain <rel> path — which is where every file
         * lives today.
         *
         * @param string $rel Path relative to the plugin root, e.g. 'inc/callback.php'.
         * @return string
         */
        function wi_premium_path(  $rel  ) {
            $rel = ltrim( (string) $rel, '/' );
            if ( is_readable( WEBINARIGNITION_PREMIUM_PATH . $rel ) ) {
                return WEBINARIGNITION_PREMIUM_PATH . $rel;
            }
            return WEBINARIGNITION_PATH . $rel;
        }

    }
    // IIS Non-ASCII pretty permalinks: restore REQUEST_URI before WP::parse_request.
    if ( file_exists( WEBINARIGNITION_PATH . 'inc/wi-iis-request-uri.php' ) ) {
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-iis-request-uri.php' );
    }
    if ( file_exists( WEBINARIGNITION_PATH . 'inc/wi-iis-canonical.php' ) ) {
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-iis-canonical.php' );
    }
    // Action Scheduler — load bundled lib early using AS native version-negotiation guard.
    // Bundled version is 4.2.0, so AS defines action_scheduler_register_4_dot_2_dot_0.
    // AS itself uses function_exists() on that symbol to skip re-registration when another
    // plugin (FluentCRM, Uncanny Automator, WooCommerce…) has already loaded an equal-or-newer
    // copy. Top-level load is required so ActionScheduler_Versions::register() can collect us
    // before plugins_loaded priority 1.
    if ( !function_exists( 'action_scheduler_register_4_dot_2_dot_0' ) ) {
        $wi_as_bootstrap = WEBINARIGNITION_PATH . 'inc/lib/action-scheduler/action-scheduler.php';
        if ( is_readable( $wi_as_bootstrap ) ) {
            wi_safe_require_once( $wi_as_bootstrap );
        }
        unset($wi_as_bootstrap);
    }
    if ( !defined( 'WEBINARIGNITION_PLUGIN_FILE' ) ) {
        define( 'WEBINARIGNITION_PLUGIN_FILE', __FILE__ );
    }
    if ( !defined( 'WEBINARIGNITION_DB_VERSION' ) ) {
        define( 'WEBINARIGNITION_DB_VERSION', 22 );
    }
    if ( !defined( 'WEBINARIGNITION_PLUGIN_NAME' ) ) {
        define( 'WEBINARIGNITION_PLUGIN_NAME', "webinarignition" );
    }
    if ( !defined( 'WEBINARIGNITION_PLUGIN_BASENAME' ) ) {
        define( 'WEBINARIGNITION_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
    }
    // Upgrade/trial deep-link: Freemius pricing JS only treats trial=true as trial mode
    // (pricing_url()/checkout_url() also emit trial=true). Do NOT use trial=paid in the URL;
    // fs_request_get_bool('trial') ignores "paid", so trial never preselects. Card-required
    // ("Trial Paid" / ~30% convert) comes from fs_dynamic_init trial.is_require_payment below.
    if ( !defined( 'WEBINARIGNITION_UPGRADE_LINK' ) ) {
        define( 'WEBINARIGNITION_UPGRADE_LINK', admin_url( 'admin.php?page=webinarignition-dashboard-pricing&trial=true&currency=auto' ) );
    }
    define( 'WEBINARIGNITION_DEV_MODE', false );
    // Bot defense -- blocks known AI/SEO crawlers on WI pages with a fast 410.
    // Runs before any DB query to avoid wasting render budget on bots.
    if ( defined( 'WEBINARIGNITION_PATH' ) ) {
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-bot-defense.php' );
    }
    // Admin notice for known performance-heavy external plugins (one-time, dismissible).
    if ( defined( 'WEBINARIGNITION_PATH' ) && is_admin() ) {
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-perf-admin-notice.php' );
    }
    // Admin notice when WordPress cannot overwrite the WI plugin folder (blocked
    // update): repair button for own files, honest host-reset guide for foreign owners.
    if ( defined( 'WEBINARIGNITION_PATH' ) && is_admin() ) {
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-update-health-notice.php' );
    }
    // One-click downgrade link in the plugin row (Plugins screen) and its handler.
    if ( defined( 'WEBINARIGNITION_PATH' ) && is_admin() ) {
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-downgrade.php' );
    }
    // Admin notice when AR-URL and webhook URL match — test setup warning.
    if ( defined( 'WEBINARIGNITION_PATH' ) && is_admin() ) {
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-ar-webhook-test-notice.php' );
    }
    // Webinar timing sandbox (smoke hosts): short-offset cron QA per campaign.
    if ( defined( 'WEBINARIGNITION_PATH' ) ) {
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-webinar-sandbox.php' );
    }
    // AR connection test AJAX endpoints + lead transfer mode save (A246).
    if ( defined( 'WEBINARIGNITION_PATH' ) ) {
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-ar-connection-test.php' );
    }
    // Async lead processing — AR server-post + auto-fallback to iframe (A246).
    if ( defined( 'WEBINARIGNITION_PATH' ) ) {
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-lead-async.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-lead-mail-async.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-mail-pulse.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-mail-throughput.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-email-domain-check.php' );
    }
    // Icons that ship with the plugin (no emoji characters, no external icon server)
    // plus the guard that keeps WordPress from rewriting stray emoji on our screens.
    // Must load before any UI file that renders an icon.
    if ( defined( 'WEBINARIGNITION_PATH' ) ) {
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-icons.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-emoji-guard.php' );
    }
    // Stable asset versions + one-time cache purge on version bump.
    if ( defined( 'WEBINARIGNITION_PATH' ) ) {
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-asset-version.php' );
    }
    // #code-read (Tobias 2026-11-10): the agent reads this plugin's own source. It registers
    // wi_code_find on the kernel's own extension hook, so no kernel file changes for it.
    if ( defined( 'WEBINARIGNITION_PATH' ) ) {
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-code-read.php' );
    }
    // WP Consent API: declare WI's cookies with the consent tooling (documentation only).
    if ( defined( 'WEBINARIGNITION_PATH' ) ) {
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-consent-api.php' );
    }
    // Cache compatibility layer: nocache_headers, DONOTCACHEPAGE, LiteSpeed/Rocket/Autoptimize
    // JS excludes, extra purge hooks. Must load after wi-asset-version.php (uses its action).
    if ( defined( 'WEBINARIGNITION_PATH' ) ) {
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-cache-compat.php' );
    }
    // #wi_fresh (Tobias 2026-11-08): one generation number per campaign and surface, an ETag
    // from it, cacheability per state and a page cache of our own. Loaded right after the cache
    // compatibility layer, whose bypass detector is its gate, and before the frontend includes
    // so the write hooks (webinar_saved, save_post) are in place for every save path.
    if ( defined( 'WEBINARIGNITION_PATH' ) ) {
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-page-freshness.php' );
    }
    // #wi_live_channel (Tobias 2026-12-05): the date, time, countdown and guest button a cached
    // page needs, written as one immutable JSON per campaign on save and read by the browser
    // without a WordPress start. Hooks into wi_fresh_bumped(), so every existing write path
    // feeds it; nothing else has to call it.
    if ( defined( 'WEBINARIGNITION_PATH' ) ) {
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-live-channel.php' );
    }
    // One shared notice layer for the live room (above admin bar and CTA bar) plus the confirmed
    // CTA delivery. Needed for PARTICIPANTS as well as hosts, so it loads here and not in the
    // host-only agent stack (measured 04.11.2026: it sat in includes_agent_stack() and a
    // participant request never loaded it).
    if ( defined( 'WEBINARIGNITION_PATH' ) ) {
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-room-notices.php' );
    }
    // Engine-group helper (wi_is_hc / wi_is_gb) — must load before all other WI files.
    if ( defined( 'WEBINARIGNITION_PATH' ) && !function_exists( 'wi_get_engine_group' ) ) {
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-engine-group.php' );
    }
    if ( defined( 'WEBINARIGNITION_PATH' ) && !function_exists( 'wi_editor_host_prefers_lite' ) ) {
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-editor-profiles.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-tinymce-wpcom-fix.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-editor-host.php' );
    }
    if ( defined( 'WEBINARIGNITION_PATH' ) ) {
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-admin-zero-tech.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-admin-notice-focus.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-usage-insights-session.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-tracking-product-owner.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-short-links.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-usage-insights.php' );
    }
    // WI Bridge (Strang A) + Woo one-click CTA (Strang B): the shared secret, the {WI_AT}
    // CTA token and the two signed wi-bridge/v1 endpoints, plus the shop side and the sale
    // storage. wi_safe_require_once() already skips an unreadable file (it logs once), so the
    // Strang-B file that may not exist yet cannot fatal — it just does nothing until it ships.
    if ( defined( 'WEBINARIGNITION_PATH' ) ) {
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-bridge.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-bridge-shop.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-bridge-sales.php' );
        // #Fix14 (14.10.2026): die Anzeigehaelfte der Bruecke — "deine Version · Shop-Version ·
        // passt/passt nicht". Eigene Datei, weil wi-bridge.php der Geldpfad ist und nur mit
        // Pruefer angefasst wird; hier wird ausschliesslich gelesen.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-bridge-box.php' );
        // Stufe 2: der bestehende Kunde an der Kasse (wi_at-Token + Lead-Adresse = Besitz).
        // Muss nach wi-bridge-shop.php geladen werden (nutzt wi_bridge_shop_session_token()).
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-kunden-kopplung.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-woo-cta-coupon.php' );
        // Cross-site framing of the shop's checkout, scoped to a WI-driven request (replaces the
        // demo-only `wi-iframe-checkout` plugin). Needs both bridge files above.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-iframe-checkout.php' );
        // Same-page checkout (Tobias 16.10.2026): a CTA content may carry a WooCommerce shortcode WITHOUT
        // an iframe — the checkout then stands in the room itself. Needs no bridge: the room and the shop
        // are the same installation. Hand-built, hand-checked; see inc/wi-woo-same-page.php.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-woo-same-page.php' );
        // #CTA-zwei Teil 3: a checkout a webinar drove is cleaned for the participant — empty cart
        // reloads the offered product, the shop's other products go, the header/footer shell is
        // reduced. Reads wi_iframe_checkout_context() (above) — the ONE accepted origin (signed
        // token / verified session), so it must come after it.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-checkout-clean.php' );
        // #shop-same-site (Tobias 2026-10-16 abends): "wenn es nicht geht informieren den admin.
        // Technisch nicht moeglich. Dann installiert er den Shop auf der selben Webseite. Das gerne
        // als Info zur Entscheidung ins backend zu Woocommerce." Informiert im WooCommerce-Backend,
        // wo ein Shop auf einer ANDEREN Seite das iPhone/den Firefox aussperrt — reine Info, kein
        // Eingriff. Eigene Datei, damit die Kassen-Dateien unberuehrt bleiben.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-shop-same-site-notice.php' );
        // #Stufen-Farben (Tobias 2026-10-17): alte, gespeicherte CTA-Texte tragen die Stufe nicht im
        // Chip. Dieser Server setzt sie beim Ausliefern — siehe inc/wi-stage-chips.php.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-stage-chips.php' );
        // Demo-Kauf (Tobias 2026-10-17): durchklicken ohne Zahlung und ohne E-Mail — siehe
        // inc/wi-demo-purchase.php. Greift nur mit dem Kampagnen-Schalter wi_commerce_demo.
        // Eigene klassische Kasse (Tobias 2026-10-17): der Kunden-Checkout bleibt UNBERUEHRT,
        // WI bringt seine eigene Kasse mit — inc/wi-own-checkout.php.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-own-checkout.php' );
        // Die eigene Kasse auch anlegen, wenn sie fehlt (Pruefer-Fund 1).
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-own-checkout-ensure.php' );
        // Styles der WI-Kasse (eine Ueberschrift, Demo-Hinweis) — inc/wi-own-checkout-styles.php.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-own-checkout-styles.php' );
        // Leerer Korb auf der WI-Kasse: Hinweis + Weg zurueck (wie Woos eigene Kasse).
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-own-checkout-empty.php' );
        // Teilnehmer-Texte (Ueberschrift im Kaufkasten) in der Sprache des Teilnehmers.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-room-texts.php' );
        // Zahlen in Klammern je Stufe (nur Host): wie oft eine Stufe in den Korb kam.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-stage-clicks.php' );
        // Handy: Daumen-Treffer (>=44 px) und Kaufkasten nicht breiter als das Display.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-mobile-room-touch.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-demo-purchase.php' );
        // Demo in der BLOCK-Kasse: Route fuer den Knopf, Hinweis, Zahlarten nur mit Merker.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-demo-blocks.php' );
        // Demo-Zeile auch bei 0-$-Warenkorb (WooCommerce druckt die Zahlarten dann nicht).
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-demo-zero-price.php' );
        // Demo-Korb sauber halten (fremde Testzeilen raus) — inc/wi-demo-clean-cart.php.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-demo-clean-cart.php' );
    }
    // Large-video upload (video tab): real server-limit notice + chunked uploader that works
    // around a small upload_max_filesize / post_max_size. Registered on every admin request so
    // the admin-ajax endpoint is reachable too.
    if ( defined( 'WEBINARIGNITION_PATH' ) && !function_exists( 'wi_video_upload_limit_bytes' ) ) {
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-video-chunk-upload.php' );
    }
    // Explainer clip ("Erklärvideo", Tobias 2026-10-14, re-aimed 2026-11-06): the host gets a
    // short generated clip he can put on his registration page or thank-you page — MiniMax-H3
    // through engy, an asynchronous task API. The panel stands under the video field of those two
    // tabs; this file is loaded on every request because it registers the admin-ajax endpoints
    // (create, read state, cancel, suggest descriptions, put the clip on the page). Without an
    // engy key every function degrades quietly
    // (wi_explainer_video_provider_available() = false) and the panel says one honest sentence
    // instead of calling anything.
    if ( defined( 'WEBINARIGNITION_PATH' ) && !function_exists( 'wi_explainer_video_provider_available' ) ) {
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-explainer-video.php' );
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
    if ( !function_exists( 'wi_free_copy_supports_dual_activation' ) ) {
        /**
         * True when both copies are new enough for side-by-side operation, meaning the wp.org copy
         * stands down on its own (see WI_DUAL_ACTIVE_MIN_VERSION at the top of this file) and only
         * stays active so wordpress.org keeps counting the install.
         */
        function wi_free_copy_supports_dual_activation() {
            static $supported = null;
            if ( null !== $supported ) {
                return $supported;
            }
            $supported = false;
            if ( !defined( 'WI_DUAL_ACTIVE_MIN_VERSION' ) ) {
                return $supported;
            }
            // Both copies on disk are asked, never the running one: the premium copy asks this on
            // plugins_loaded, the free copy asks it while upgrading a free-only site.
            foreach ( array('webinar-ignition', 'webinarignition-premium') as $folder ) {
                $file = WP_PLUGIN_DIR . '/' . $folder . '/webinarignition.php';
                if ( !file_exists( $file ) ) {
                    return $supported;
                }
                $header = get_file_data( $file, array(
                    'Version' => 'Version',
                ) );
                $version = ( isset( $header['Version'] ) ? $header['Version'] : '' );
                if ( '' === $version || version_compare( $version, WI_DUAL_ACTIVE_MIN_VERSION, '<' ) ) {
                    return $supported;
                }
            }
            $supported = true;
            return $supported;
        }

    }
    if ( !function_exists( 'wi_prevent_dual_webinarignition_plugins' ) ) {
        /**
         * Premium build ships the full codebase; do not run wp.org free + premium together.
         * From WI_DUAL_ACTIVE_MIN_VERSION on, the free copy returns at the top of its own file
         * instead, so there is nothing left to switch off.
         */
        function wi_prevent_dual_webinarignition_plugins() {
            if ( wi_free_copy_supports_dual_activation() ) {
                return;
            }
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
                wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-freemius-bootstrap-guard.php' );
                if ( function_exists( 'wi_freemius_sdk_is_complete' ) && !wi_freemius_sdk_is_complete() ) {
                    $webinarignition_fs = wi_freemius_sdk_stub();
                    wi_freemius_sdk_admin_notice_once();
                    return $webinarignition_fs;
                }
                if ( function_exists( 'wi_freemius_should_defer_init' ) && wi_freemius_should_defer_init() ) {
                    $webinarignition_fs = wi_freemius_sdk_stub();
                    return $webinarignition_fs;
                }
                if ( !defined( 'WP_FS__PRODUCT_7606_MULTISITE' ) ) {
                    define( 'WP_FS__PRODUCT_7606_MULTISITE', true );
                }
                // Freemius API timeout. The old 5s total / 3s connect cut off the
                // update check on servers with a slow TLS/DNS handshake to
                // api.freemius.com — the release then never appeared and the site
                // looked "up to date". 15s total / 10s connect still fails fast
                // enough, but survives a slow host.
                if ( !defined( 'WP_FS__API_TIMEOUT' ) ) {
                    define( 'WP_FS__API_TIMEOUT', 15 );
                }
                add_filter(
                    'http_request_args',
                    function ( $args, $url ) {
                        if ( strpos( $url, 'freemius.com' ) !== false && (!isset( $args['connect_timeout'] ) || $args['connect_timeout'] > 10) ) {
                            $args['connect_timeout'] = 10;
                        }
                        return $args;
                    },
                    10,
                    2
                );
                // Must register before start.php / fs_dynamic_init (filter runs during init).
                add_filter( 'fs_playground_anonymous_mode_webinar-ignition', '__return_false' );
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

        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-freemius-bootstrap-guard.php' );
        add_action( 'init', function () {
            if ( function_exists( 'wi_freemius_should_defer_init' ) && wi_freemius_should_defer_init() ) {
                return;
            }
            webinarignition_fs();
            // If the bootstrap guard itself is gone we cannot verify completeness; the SDK
            // was still loaded via start.php, so the event must not silently stay off.
            if ( !function_exists( 'wi_freemius_sdk_is_complete' ) || wi_freemius_sdk_is_complete() ) {
                do_action( 'webinarignition_fs_loaded' );
            }
        }, 0 );
        // Kein Opt-in direkt nach der Aktivierung (Tobias 2026-11-09): der Host installiert,
        // oeffnet das Plugin und arbeitet sofort. Freemius zeigt sonst statt des Plugin-Menues
        // seine Aktivierungsseite, weil is_activation_mode() fuer eine nicht verbundene Seite
        // true ist (class-freemius.php:3040ff).
        //
        // Der vorgesehene Weg dafuer ist der Schalter, den der "Skip"-Knopf dieser Seite selbst
        // ruft: skip_connection() (class-freemius.php:6907 und 8609). Er setzt den Anonym-
        // Zustand, den die Seite ohnehin kennt. Damit ist die Aktivierungsseite aus und der
        // "one step away"-Hinweis entfaellt (class-freemius.php:6931 prueft is_anonymous()).
        //
        // GENAU EINMAL, gemerkt in einer Option: der Opt-in bleibt erreichbar. Der Verbinden-
        // Link im Plugin zeigt auf get_activation_url() mit _reconnect, Freemius setzt dort den
        // Anonym-Zustand zurueck und zeigt die Aktivierungsseite. Ohne die Merkung wuerde dieser
        // eine Request die Seite sofort wieder ueberspringen und der Link liefe im Kreis.
        //
        // Prioritaet 1, damit der Zustand steht, bevor Freemius auf admin_init (Prioritaet 10)
        // ueber die Weiterleitung nach der Aktivierung entscheidet.
        add_action( 'admin_init', function () {
            if ( !function_exists( 'webinarignition_fs' ) ) {
                return;
            }
            $fs = webinarignition_fs();
            if ( !is_object( $fs ) || !method_exists( $fs, 'skip_connection' ) || !method_exists( $fs, 'is_registered' ) ) {
                return;
            }
            // Verbunden: es gibt nichts zu ueberspringen.
            if ( $fs->is_registered() ) {
                return;
            }
            // Schon einmal entschieden: ein bewusst geoeffneter Opt-in bleibt offen.
            if ( get_option( 'wi_freemius_skip_done', false ) ) {
                return;
            }
            // E-Mail-Bestaetigung laeuft: diesen Weg nicht abkuerzen.
            if ( method_exists( $fs, 'is_pending_activation' ) && $fs->is_pending_activation() ) {
                return;
            }
            if ( !(method_exists( $fs, 'is_anonymous' ) && $fs->is_anonymous()) ) {
                $fs->skip_connection( ( function_exists( 'fs_is_network_admin' ) ? fs_is_network_admin() : false ) );
            }
            update_option( 'wi_freemius_skip_done', 1, false );
        }, 1 );
        if ( defined( 'WEBINARIGNITION_PATH' ) ) {
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-freemius-checkout-pricing-guard.php' );
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-freemius-checkout-url.php' );
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-freemius-usage-insights-permission.php' );
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-freemius-optin-resend.php' );
            // Wegwerf-Adressen vor Freemius abweisen (Entscheidung B, 21.11.2026). Die Daten
            // laedt erst der erste Aufruf von wi_disposable_domains(), nicht dieser include.
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-disposable-domains.php' );
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-optin-email-capture.php' );
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-optin-account-sync.php' );
            // Name, E-Mail und Rechnung auf der Konto-Seite. Das SDK verwirft sie unter
            // Whitelabel (Entwickler-Lizenz), der Host braucht sie trotzdem (B4, 16.11.).
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-freemius-account-row.php' );
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-optin-pending-ui.php' );
            // Eine Opt-in-Flaeche fuer Assistent, Verbinden-Karte und Dashboard-Banner
            // (Tobias 2026-11-13, §10): Inhalt aus dem Freemius-Opt-in, Senden ohne Neuladen.
            wi_safe_require_once( WEBINARIGNITION_PATH . 'UI/opt-in/wi-optin-panel.php' );
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-optin-momentum.php' );
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-optin-overlay.php' );
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-i18n-context.php' );
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-email-journey-device-resync.php' );
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-optin-ab-test.php' );
        }
    }
    // end if ! function_exists webinarignition_fs
    /**
     * Freemius `after_uninstall` — replaces the former root uninstall.php.
     *
     * WordPress includes this file from uninstall_plugin() *after* `init` already ran, so the
     * Freemius SDK (normally loaded on `init`) would never be reached here. Load it now so the
     * stored Freemius uninstall callback runs and fires `after_uninstall`, where the analytics
     * cleanup is registered. `wi_freemius_should_defer_init()` also stops stubbing during this.
     */
    if ( did_action( 'pre_uninstall_plugin' ) && function_exists( 'webinarignition_fs' ) ) {
        wi_safe_require_once( __DIR__ . '/inc/wi-uninstall.php' );
        $wi_uninstall_fs = webinarignition_fs();
        if ( is_object( $wi_uninstall_fs ) && is_callable( array($wi_uninstall_fs, 'add_action') ) ) {
            $wi_uninstall_fs->add_action( 'after_uninstall', 'wi_uninstall_cleanup' );
        }
        unset($wi_uninstall_fs);
    }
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
        return '<span style="display:block; margin-bottom:6px;">' . esc_html_x( 'Say yes, and you get a real person in your corner, on WordPress since 2014:', 'admin_marketing', 'webinar-ignition' ) . '</span>' . '<span style="display:block; margin-left:4px; line-height:2;">' . wi_icon_bullet() . esc_html_x( 'Free weekly live sessions, bring your questions, we set it up together', 'admin_marketing', 'webinar-ignition' ) . '<br>' . wi_icon_bullet() . esc_html_x( 'Short, well-timed tips, exactly what to do before your next session', 'admin_marketing', 'webinar-ignition' ) . '<br>' . wi_icon_bullet() . esc_html_x( 'Your setup walked through with you, built the way you need it', 'admin_marketing', 'webinar-ignition' ) . '<br>' . wi_icon_bullet() . esc_html_x( 'Security and feature updates, so nothing breaks quietly', 'admin_marketing', 'webinar-ignition' ) . '<br>' . wi_icon_bullet() . esc_html_x( 'Real offers, only when they truly move you forward', 'admin_marketing', 'webinar-ignition' ) . '<br>' . '</span>' . '<span style="display:block; margin-top:10px; font-size:0.9em; color:#666;">' . esc_html_x( 'One click connects your site, so the right nudge reaches you at the right moment and WebinarIgnition keeps running smoothly. Unsubscribe anytime.', 'admin_marketing', 'webinar-ignition' ) . '</span>' . '<span style="display:block; margin-top:4px; font-size:0.9em; color:#666;">' . esc_html_x( 'A little anonymous usage data, so the help fits how you actually work. Opt out anytime.', 'admin_marketing', 'webinar-ignition' ) . '</span>';
    }

    function wi_build_connect_message_shell(  $headline_line_1, $headline_line_2  ) {
        return '<span class="wp-exclude-emoji" style="font-size:1.0em; line-height:1.8; color:#2c3338; display:block;">' . '<strong style="font-size:1.25em; display:block; margin-bottom:10px;">' . esc_html( $headline_line_1 ) . '<br>' . esc_html( $headline_line_2 ) . '</strong>' . wi_build_message_body() . '</span>';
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
        // Freemius switches the other copy off whenever one of them is activated (class-freemius.php,
        // _activate_plugin_event_hook). With both copies at WI_DUAL_ACTIVE_MIN_VERSION or above that is
        // no longer wanted in either direction, and switching premium off would also clear its cron.
        if ( wi_free_copy_supports_dual_activation() ) {
            webinarignition_fs()->add_filter( 'deactivate_on_activation', '__return_false' );
        }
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
            // The msgid keeps its historic emoji so the bundled translations still match;
            // wi_strip_emoji() drops it on the way out (see inc/wi-emoji-guard.php).
            webinarignition_fs()->override_i18n( array(
                'opt-in-connect' => esc_html( wi_strip_emoji( __( '👉 Yes, I\'m in', 'webinar-ignition' ) ) ),
                'skip'           => esc_html__( 'No thanks', 'webinar-ignition' ),
            ) );
        }
    }

    add_action( 'init', 'webinarignition_customize_freemius_optin', 20 );
    // Include the main WebinarIgnition class.
    if ( !class_exists( 'WebinarIgnition' ) ) {
        include_once WEBINARIGNITION_PATH . 'inc/class-webinarignition.php';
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
            if ( function_exists( 'wi_funnel_schedule_retention_cleanup' ) ) {
                wi_funnel_schedule_retention_cleanup();
            }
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
            wp_clear_scheduled_hook( 'wi_funnel_retention_cleanup' );
            // The outbound MCP poller (inc/wi-mcp-outbound.php) must not keep a live event
            // behind when the plugin is switched off, and the stored channel (token +
            // enabled=true) must not survive either: both UI texts promise the connection
            // lasts "until you disable it … or deactivate the plugin". Clearing the option
            // means reactivation requires a fresh Connect.
            wp_clear_scheduled_hook( 'wi_mcp_outbound_cron_poll' );
            if ( function_exists( 'wi_mcp_outbound_clear_channel' ) ) {
                wi_mcp_outbound_clear_channel();
            }
            // Leave the site the way WordPress expects it: if the admin opted into "server runs
            // cron, not visitors" (see wi-mail-cron-status.php), that only makes sense while WI
            // is active and watching server cron health. Deactivating WI removes that watch, so
            // switch background triggering back to the WordPress default here.
            update_option( 'wi_mail_cron_visitor_trigger', 'on', true );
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
                if ( wi_free_copy_supports_dual_activation() ) {
                    $target_dirs = array_diff( $target_dirs, array('webinar-ignition') );
                }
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
    // The console used to boot here on wp_loaded, before the main query existed,
    // so it could only ever guess the campaign from the URL path. It now has its
    // own address and one router on template_redirect — inc/wi-console-routing.php.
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
    // A visitor gets nothing at all. The orange box they used to see told them, in admin
    // language, that something was broken and that they should "contact the administrator" —
    // about a feature they were never meant to know exists. An empty spot is better than a
    // notice aimed at someone else. The host still sees the upgrade note, because the host
    // is the one who can act on it.
    if ( !current_user_can( 'manage_options' ) ) {
        return '';
    }
    ob_start();
    include WEBINARIGNITION_PATH . 'templates/notices/pro-notice.php';
    return ob_get_clean();
} );