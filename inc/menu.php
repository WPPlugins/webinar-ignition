<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Exit if accessed directly
function check_freemius_update_available() {
    // need to write freemius version checking code here
    return false;
    // $product_id       = 7606;                          // your Freemius “product” ID
    // $api_token        = 'xxxxxxxxxxxxxxxxxxxxxxxxx'; // from Freemius dashboard
    // $installed        = WEBINARIGNITION_VERSION;       // your current version
    // $url = "https://api.freemius.com/v1/products/{$product_id}.json";
    // $response = wp_remote_get( $url, [
    //     'headers' => [
    //         'Authorization' => 'Bearer ' . $api_token,
    //         'Accept'        => 'application/json',
    //     ],
    //     'timeout' => 15,
    // ] );
    // if ( is_wp_error( $response ) ) return false;
    // $body = wp_remote_retrieve_body( $response );
    // $data = json_decode( $body );
    // if ( empty( $data->version ) ) return false;
    // return version_compare( $data->version, $installed, '>' );
}

function is_webinarignition_wporg_update_available() {
    if ( class_exists( 'WiPluginVersion' ) && function_exists( 'webinarignition_fs' ) && !webinarignition_fs()->is__premium_only() ) {
        $info = WiPluginVersion::resolve( false );
        return !empty( $info['update_available'] );
    }
    if ( !function_exists( 'get_plugin_updates' ) ) {
        require_once ABSPATH . 'wp-admin/includes/update.php';
    }
    // Get update info - wordpress built in update system
    $update_plugins = get_site_transient( 'update_plugins' );
    if ( isset( $update_plugins->response['webinarignition/webinarignition.php'] ) || isset( $update_plugins->response['webinar-ignition/webinarignition.php'] ) ) {
        return true;
    }
    return false;
}

function get_latest_plugin_version_from_wporg(  $plugin_slug  ) {
    $option_key = 'wi_latest_version_in_wp_org';
    $data = get_option( $option_key );
    $current_time = time();
    $one_day = 24 * 60 * 60;
    // $one_day = 1;
    // Check if version is cached and not expired
    if ( is_array( $data ) && isset( $data['version'], $data['timestamp'] ) ) {
        if ( $current_time - $data['timestamp'] < $one_day ) {
            return $data['version'];
            // Return cached version
        }
    }
    // Make API call if cache is expired or not set
    if ( !function_exists( 'plugins_api' ) ) {
        require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
    }
    $api = plugins_api( 'plugin_information', array(
        'slug'   => sanitize_text_field( $plugin_slug ),
        'fields' => array(
            'sections' => false,
        ),
    ) );
    if ( is_wp_error( $api ) || !isset( $api->version ) ) {
        return ( isset( $data['version'] ) ? $data['version'] : false );
        // fallback to old version if available
    }
    // Webinarignition::print_pre($api);
    // wp_die();
    // Save new version and timestamp
    update_option( $option_key, array(
        'version'   => $api->version,
        'timestamp' => $current_time,
    ) );
    return $api->version;
}

function webinarignition_get_pending_notifications_count(  $menu_item = "all"  ) {
    $notif_count = 0;
    $is_pending_activation = webinarignition_fs()->is_pending_activation();
    $is_registered = ( function_exists( 'wi_agent_site_is_fully_connected' ) ? wi_agent_site_is_fully_connected() : webinarignition_fs()->is_registered() && webinarignition_fs()->is_tracking_allowed() );
    // $latest_version = "0.0.0";
    // Check if activation is pending and user is not registered
    // var_dump($is_pending_activation); // false
    // Webinarignition::print_pre($is_pending_activation);
    // wp_die();
    // $latest_version = get_latest_plugin_version_from_wporg('webinar-ignition');
    // $current_version = defined('WEBINARIGNITION_VERSION') ? WEBINARIGNITION_VERSION : null;
    // update_option('webinarignition_update_available', false);
    // $update_flag = false;
    // if (webinarignition_fs()->is__premium_only()) {
    // 	if (check_freemius_update_available()) {
    // 		if (!$update_flag) {
    // 			update_option('webinarignition_update_available', true);
    // 		}
    // 	}
    // } else {
    // 	if ($latest_version && $current_version && version_compare($current_version, $latest_version, '<')) {
    // 		if (!$update_flag) {
    // 			update_option('webinarignition_update_available', true);
    // 		}
    // 	}
    // }
    // If the update flag is set, increment the count
    // if (get_option('webinarignition_update_available', false)) {
    // 	$notif_count++;
    // }
    if ( is_webinarignition_wporg_update_available() ) {
        $notif_count++;
    }
    if ( $menu_item == "changelog" ) {
        return $notif_count;
    }
    if ( ( function_exists( 'wi_optin_pending_ui_menu_visible' ) ? wi_optin_pending_ui_menu_visible() : !$is_pending_activation && !$is_registered ) ) {
        $notif_count++;
    }
    return $notif_count;
}

function wi_redirect_legacy_webinars_dashboard_param() {
    if ( !current_user_can( 'edit_posts' ) ) {
        return;
    }
    if ( empty( $_GET['page'] ) || 'webinarignition-dashboard' !== $_GET['page'] ) {
        return;
    }
    if ( !isset( $_GET['webinars'] ) ) {
        return;
    }
    if ( isset( $_GET['id'] ) || isset( $_GET['create'] ) ) {
        return;
    }
    wp_safe_redirect( admin_url( 'admin.php?page=webinarignition-dashboard' ) );
    exit;
}

add_action( 'load-toplevel_page_webinarignition-dashboard', 'wi_redirect_legacy_webinars_dashboard_param', 0 );
function wi_redirect_missing_campaign_dashboard() {
    if ( !current_user_can( 'edit_posts' ) ) {
        return;
    }
    if ( isset( $_GET['create'] ) ) {
        return;
    }
    $id = ( isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0 );
    if ( $id <= 0 ) {
        return;
    }
    global $wpdb;
    $table = $wpdb->prefix . 'webinarignition';
    $exists = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$table} WHERE ID = %d LIMIT 1", $id ) );
    if ( !$exists ) {
        set_transient( 'wi_admin_notice_missing_campaign_' . get_current_user_id(), $id, 60 );
        wp_safe_redirect( admin_url( 'admin.php?page=webinarignition-dashboard' ) );
        exit;
    }
}

add_action( 'load-toplevel_page_webinarignition-dashboard', 'wi_redirect_missing_campaign_dashboard' );
/**
 * Show a one-time admin notice after a missing-campaign redirect.
 *
 * The transient is set only in the redirect branch above, so this notice never
 * fires on a normal overview load. It is per user, expires after ~60s, and is
 * deleted right here after rendering — hence it shows exactly once.
 *
 * @return void
 */
function wi_admin_notice_missing_campaign() {
    if ( !current_user_can( 'edit_posts' ) ) {
        return;
    }
    $transient_key = 'wi_admin_notice_missing_campaign_' . get_current_user_id();
    $id = absint( get_transient( $transient_key ) );
    if ( $id <= 0 ) {
        return;
    }
    delete_transient( $transient_key );
    printf( '<div class="notice notice-warning is-dismissible"><p>%s</p></div>', esc_html( sprintf( __( 'Webinar #%d existiert nicht – vermutlich gelöscht. Du bist jetzt auf der Übersicht.', 'webinar-ignition' ), $id ) ) );
}

add_action( 'admin_notices', 'wi_admin_notice_missing_campaign' );
/**
 * Streaming menu redirect — runs before the admin head, like the siblings above.
 *
 * The submenu slug is `webinarignition_streaming` under the toplevel `webinarignition-dashboard`
 * (registered via add_menu_page with menu_title "WebinarIgnition"), so its page hook suffix is
 * `webinarignition_page_webinarignition_streaming` — hence this load-hook name.
 *
 * Destination:
 *  - Host can use 100ms → the per-campaign 100ms settings (Video tab, wi_tab=tab2). There is no
 *    global 100ms settings page, so point at the NEWEST campaign (same id=0 → newest pattern as
 *    UI/index.php); when none exists yet, the list view is the only sensible landing spot.
 *  - Otherwise → the external detail page. wp_safe_redirect() would block the external host and
 *    silently fall back to wp-admin, so wp_redirect(302) is used — it also keeps the
 *    #live-streaming-webinars anchor intact.
 *
 * The target is never `webinarignition_streaming` again, so there is no redirect loop.
 *
 * @return void
 */
function wi_redirect_streaming_menu() {
    if ( !current_user_can( 'manage_options' ) ) {
        return;
    }
    if ( empty( $_GET['page'] ) || 'webinarignition_streaming' !== $_GET['page'] ) {
        return;
    }
    if ( function_exists( 'wi_license_includes_100ms_admin_ui' ) && wi_license_includes_100ms_admin_ui() ) {
        global $wpdb;
        $wi_streaming_table = $wpdb->prefix . 'webinarignition';
        $wi_streaming_id = absint( $wpdb->get_var( "SELECT ID FROM {$wi_streaming_table} ORDER BY ID DESC LIMIT 1" ) );
        if ( $wi_streaming_id > 0 ) {
            wp_safe_redirect( admin_url( 'admin.php?page=webinarignition-dashboard&id=' . $wi_streaming_id . '&wi_tab=tab2' ) );
            exit;
        }
        wp_safe_redirect( admin_url( 'admin.php?page=webinarignition-dashboard' ) );
        exit;
    }
    wp_redirect( 'https://webinarignition.com/webinarignition-details/#live-streaming-webinars', 302 );
    exit;
}

add_action( 'load-webinarignition_page_webinarignition_streaming', 'wi_redirect_streaming_menu', 1 );
add_action( 'admin_menu', 'webinarignition_admin_menu' );
/**
 * Remove Freemius' own "Account" submenu row so the WI "Konto"/"Account" entry (inc/menu.php) is
 * the only one. Runs last on admin_menu, after Freemius registered its item
 * (WP_FS__LOWEST_PRIORITY). The account page itself stays registered and Freemius' visibility flag
 * is untouched, so accessing it does not trigger Freemius' "account hidden -> redirect" path.
 *
 * The row must keep the page slug (not a full URL): WordPress resolves the parent menu and the
 * access hookname from it. WI's own row is added early (admin_menu priority 10), Freemius' later,
 * so this keeps the first row and drops the duplicates. remove_submenu_page() would drop the
 * first match, i.e. ours.
 *
 * @return void
 */
function wi_optin_remove_duplicate_freemius_account_menu() {
    if ( !is_admin() ) {
        return;
    }
    global $submenu;
    $menu_slug = 'webinarignition-dashboard';
    $page_slug = 'webinarignition-dashboard-account';
    if ( empty( $submenu[$menu_slug] ) || !is_array( $submenu[$menu_slug] ) ) {
        return;
    }
    $seen = false;
    foreach ( $submenu[$menu_slug] as $i => $item ) {
        if ( isset( $item[2] ) && $page_slug === $item[2] ) {
            if ( $seen ) {
                unset($submenu[$menu_slug][$i]);
            } else {
                $seen = true;
            }
        }
    }
}

add_action( 'admin_menu', 'wi_optin_remove_duplicate_freemius_account_menu', PHP_INT_MAX );
/**
 * Freemius' Konto-Seite hat keinen Menuepunkt mehr, deshalb verweigert WordPress den Aufruf mit
 * 403 (admin_page_access_denied, wp-admin/includes/menu.php). Tobias 2026-11-16: statt eine
 * eigene Seite zu registrieren, die dann wieder sichtbar waere, schickt dieser Haken den Host
 * auf den Assistenten. Er feuert nur bei Verweigerung; im Zustand "verified" bleibt Freemius
 * Herr der Konto-Seite und der Aufruf gibt weiter 200.
 *
 * @return void
 */
function wi_optin_account_page_send_to_agent() {
    if ( empty( $_GET['page'] ) ) {
        return;
    }
    if ( 'webinarignition-dashboard-account' !== sanitize_text_field( wp_unslash( $_GET['page'] ) ) ) {
        return;
    }
    if ( !current_user_can( 'manage_options' ) ) {
        return;
    }
    wp_safe_redirect( admin_url( 'admin.php?page=webinarignition_agent' ) );
    exit;
}

add_action( 'admin_page_access_denied', 'wi_optin_account_page_send_to_agent', 1 );
// 2. Add the notification bubble using the 'admin_menu' filter
add_filter( 'admin_menu', function () {
    global $menu;
    // Get the number of pending notifications (replace with your logic)
    $notification_count = webinarignition_get_pending_notifications_count();
    // Example: returns 5
    if ( $notification_count > 0 ) {
        // Loop through the admin menu to find our item
        foreach ( $menu as $key => $value ) {
            // Check if this is our menu item (matching the slug)
            if ( $menu[$key][2] === 'webinarignition-dashboard' ) {
                // Append the WordPress-style notification bubble
                $menu[$key][0] .= sprintf( '<span class="update-plugins count-%d"><span class="plugin-count">%d</span></span>', $notification_count, $notification_count );
                break;
            }
        }
    }
} );
// Custom class mapping laeuft NACH wi_agent_admin_menu (prio 20): Seit der Create-Seite = KI-Agent
// wird der "Create Webinar"-Eintrag dort registriert (nicht mehr hier bei prio 10), die Closure
// muss ihn daher spaeter sehen, sonst verliert der Menuepunkt seine Highlight-Klasse.
add_action( 'admin_menu', function () {
    global $submenu;
    if ( isset( $submenu['webinarignition-dashboard'] ) ) {
        // Define the mapping of submenu items to their custom classes
        $custom_classes = [
            'Webinars'        => 'webinarIgnition_dashboard_webinar',
            'Create Webinar'  => 'webinarIgnition_dashboard_create',
            'WebinarIgnition' => 'webinarIgnition_dashboard_main',
        ];
        foreach ( $submenu['webinarignition-dashboard'] as &$item ) {
            // Check if the item exists in the mapping and apply the custom class
            if ( array_key_exists( $item[0], $custom_classes ) ) {
                $item[0] = '<span class="' . $custom_classes[$item[0]] . '">' . $item[0] . '</span>';
                // Add custom class
            }
        }
    }
}, 30 );
function webinarignition_admin_menu() {
    // Create a new stdClass object
    $site_url = get_site_url();
    $statusCheck = new stdClass();
    $statusCheck->switch = 'free';
    $statusCheck->slug = 'free';
    $statusCheck->licensor = '';
    $statusCheck->is_free = 1;
    $statusCheck->is_dev = '';
    $statusCheck->is_registered = '';
    $statusCheck->title = 'Free';
    $statusCheck->member_area = '';
    $statusCheck->is_pending_activation = 1;
    $statusCheck->upgrade_url = WEBINARIGNITION_UPGRADE_LINK;
    $statusCheck->trial_url = WEBINARIGNITION_UPGRADE_LINK;
    $statusCheck->reconnect_url = $site_url . '/wp-admin/admin.php?nonce=fc5eb326b0&fs_action=webinar-ignition_reconnect&page=webinarignition-dashboard';
    $statusCheck->account_url = $site_url . '/wp-admin/admin.php?page=webinarignition-dashboard-account';
    $statusCheck->name = '';
    $icon_image = 'data:image/svg+xml;base64,' . base64_encode( '<svg version="1.1" id="Layer_1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" x="0px" y="0px" viewBox="0 0 32 32" enable-background="new 0 0 32 32" xml:space="preserve">  <image id="image0" x="0" y="0"
			href="data:image/png;base64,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" />
		</svg>' );
    add_menu_page(
        'WebinarIgnition',
        'WebinarIgnition',
        'manage_options',
        'webinarignition-dashboard',
        'webinarignition_dashboard',
        $icon_image,
        2
    );
    add_submenu_page(
        'webinarignition-dashboard',
        __( 'Webinars', 'webinar-ignition' ),
        __( 'Webinars', 'webinar-ignition' ),
        'manage_options',
        'webinarignition-dashboard',
        'webinarignition_dashboard'
    );
    // #Create-Seite = KI-Agent (Tobias 2026-09-08): Der Menüpunkt "Create Webinar" IST die
    // Agent-Seite. Dafür registriert wi_agent_admin_menu() (inc/wi-agent-rest.php, prio 20) den
    // Punkt mit diesem Label direkt hinter "Webinars" und mit dem slug webinarignition_agent,
    // damit WordPress den Menüpunkt beim Besuch der Agent-Seite korrekt hervorhebt.
    // Hier wird der Eintrag NUR im Fallback angelegt: ist der Agent deaktiviert
    // (WI_AGENT_FORCE_DISABLE / wi_agent_is_enabled()=false), führt "Create Webinar" zum
    // klassischen Wizard (dashboard&create). Ist der Agent aktiv, kommt der Eintrag aus
    // wi_agent_admin_menu() — doppelte Registrierung wäre sichtbar als zwei Einträge.
    if ( !(function_exists( 'wi_agent_is_enabled' ) && wi_agent_is_enabled()) ) {
        add_submenu_page(
            'webinarignition-dashboard',
            __( 'Create Webinar', 'webinar-ignition' ),
            __( 'Create Webinar', 'webinar-ignition' ),
            'manage_options',
            esc_url( admin_url( 'admin.php?page=webinarignition-dashboard&create' ) )
        );
    }
    // Streaming (100ms) — the former "NEW Built in Meeting" entry, back as a real menu item.
    // The page itself is only a landing stub: the actual jump happens on the
    // load-webinarignition_page_webinarignition_streaming hook before the admin head renders.
    add_submenu_page(
        'webinarignition-dashboard',
        __( 'Streaming', 'webinar-ignition' ),
        __( 'Streaming', 'webinar-ignition' ),
        'manage_options',
        'webinarignition_streaming',
        'webinarignition_streaming_submenu_page'
    );
    add_submenu_page(
        'webinarignition-dashboard',
        __( 'WebinarIgnition Settings', 'webinar-ignition' ),
        __( 'Settings', 'webinar-ignition' ),
        'manage_options',
        'webinarignition_settings',
        'webinarignition_settings_submenu_page'
    );
    $is_registered = ( function_exists( 'wi_agent_site_is_fully_connected' ) ? wi_agent_site_is_fully_connected() : webinarignition_fs()->is_registered() && webinarignition_fs()->is_tracking_allowed() );
    // ONE permanent account entry (Tobias 2026-09-11 — "saugut"). Before the opt-in it opens the
    // opt-in modal (label "Connect site", badge kept — the host's guaranteed way back into the
    // connect flow). Once connected (registered + tracking) it becomes the single "Account" entry
    // and points at the Freemius account page, where the host manages everything. Never two
    // entries, never hidden in either state.
    global $submenu;
    if ( $is_registered && method_exists( webinarignition_fs(), 'get_account_url' ) ) {
        // Use the page SLUG, not get_account_url(). WordPress derives both the menu parent and
        // the access hookname from this third value: a full URL leaves get_admin_page_parent()
        // empty, so user_can_access_admin_page() computes "admin_page_…" while the page is
        // registered as "webinarignition_page_…" and the account page dies with "not allowed".
        $submenu['webinarignition-dashboard'][] = array(
            //phpcs:ignore
            sprintf( '<span class="wi-account-menu-item">%s</span>', __( 'Account', 'webinar-ignition' ) ),
            'manage_options',
            'webinarignition-dashboard-account',
            __( 'Account', 'webinar-ignition' ),
        );
        // Freemius also registers its own "Account" submenu (very late on admin_menu); the
        // file-scope hook wi_optin_remove_duplicate_freemius_account_menu() drops that duplicate.
        // The page itself stays registered and its visibility flag untouched, so it does NOT
        // redirect to the settings page (Freemius redirects away only when account is invisible).
    } else {
        // Tobias 2026-11-11: die Karte sitzt im Assistenten. Der Klick auf "Seite verbinden"
        // landete vorher auf dem Dashboard, wo bei leerer Webinar-Liste keine Karte steht.
        $optin_menu_url = ( function_exists( 'wi_agent_is_enabled' ) && wi_agent_is_enabled() ? admin_url( 'admin.php?page=webinarignition_agent' ) : (( function_exists( 'wi_optin_pending_ui_reopen_url' ) ? wi_optin_pending_ui_reopen_url( false ) : 'admin.php?page=webinarignition-dashboard#opt-in-box' )) );
        // 21.11.2026 (Tobias): steht die Bestaetigung noch aus, ist der naechste Schritt die
        // Mail, nicht ein zweites Verbinden. Derselbe Ort wie "Connect site", nur der Name sagt
        // den Schritt (§11q: keine Behauptung "verbunden", solange die Adresse offen ist).
        if ( function_exists( 'wi_agent_site_connection_state' ) && 'pending' === wi_agent_site_connection_state() ) {
            $wi_menu_confirm_label = __( 'Confirm email address', 'webinar-ignition' );
            $submenu['webinarignition-dashboard'][] = array(
                //phpcs:ignore
                sprintf( '<span class="opt-in-menu-item">%s <span class="update-plugins">1</span></span>', $wi_menu_confirm_label ),
                'manage_options',
                $optin_menu_url,
                $wi_menu_confirm_label,
            );
        } else {
            $submenu['webinarignition-dashboard'][] = array(
                //phpcs:ignore
                sprintf( '<span class="opt-in-menu-item">%s <span class="update-plugins">1</span></span>', __( 'Connect site', 'webinar-ignition' ) ),
                'manage_options',
                $optin_menu_url,
                __( 'Connect site', 'webinar-ignition' ),
            );
        }
    }
    // "Grid View" im Menue ist NICHT das Grid — es ist die Upgrade-Seite dazu
    // (admin/views/tabs/grid.php). Sie gehoert deshalb genau denen, die das Grid NICHT haben.
    // Wer es hat, braucht keine Werbung dafuer; bei dem laedt stattdessen der Grid-Code
    // (inc/class-webinarignition.php). Frueher stand hier ein leerer if-Zweig mit dem
    // Menue im else — richtig gedacht, aber nicht lesbar, und die Bedingung war eine andere
    // als drueben. Jetzt entscheidet beide Male dieselbe Spalte: wi_plan_matrix(), 'grid'.
    $wi_has_grid = function_exists( 'wi_plan_can' ) && wi_plan_is_paid() && wi_plan_can( 'grid' );
    if ( !$wi_has_grid ) {
        add_submenu_page(
            'webinarignition-dashboard',
            __( 'Grid View', 'webinar-ignition' ),
            __( 'Grid View', 'webinar-ignition' ),
            'manage_options',
            'webinarignition_grid',
            'webinarignition_grid_submenu_page'
        );
    }
    // Support ist KEINE eigene Seite mehr (Tobias 2026-09-12): der Eintrag ist ein Auslöser,
    // der den Mini-Agenten dort öffnet, wo der Host gerade steht; ist dort keiner verfügbar,
    // führt er auf die Webinar-Übersicht, wo der Mini-Chat sich ebenfalls öffnet. Kein
    // Handbuch-iframe, kein Seiten-Reload. Die alte Callback-Funktion bleibt unregistriert
    // stehen (kein stilles Löschen von Code, §45).
    $submenu['webinarignition-dashboard'][] = array(
        //phpcs:ignore
        __( 'Support', 'webinar-ignition' ),
        'manage_options',
        'admin.php?page=webinarignition-dashboard#wi-support',
        __( 'Support', 'webinar-ignition' ),
    );
    add_submenu_page(
        'webinarignition-dashboard',
        __( 'Webinarignition Changelog', 'webinar-ignition' ),
        __( 'Changelog', 'webinar-ignition' ),
        'manage_options',
        'webinarignition_changelog',
        'webinarignition_changelog_submenu_page'
    );
    global $submenu;
    // Get the number of pending notifications or use a dummy value
    $notification_count = webinarignition_get_pending_notifications_count( 'changelog' );
    if ( $notification_count > 0 && isset( $submenu['webinarignition-dashboard'] ) ) {
        foreach ( $submenu['webinarignition-dashboard'] as &$submenu_item ) {
            // Check if this is the submenu item for "webinarignition_changelog"
            if ( $submenu_item[2] === 'webinarignition_changelog' ) {
                $display_count = substr( (string) $notification_count, 0, 1 );
                // show only first digit
                // Append notification bubble to submenu title
                $submenu_item[0] .= sprintf( ' <span class="update-plugins count-%d"><span class="plugin-count">%s</span></span>', $display_count, $display_count );
                break;
            }
        }
    }
}

if ( !function_exists( 'wi_admin_bar_menu_new_webinar' ) ) {
    /**
     * Add "WI Webinar" (and optional "—Custom pages" child) under the admin bar "+ New" menu.
     *
     * Uses `wp_before_admin_bar_render` so the parent `new-content` node already exists (Core adds it
     * on `admin_bar_menu` priority 70). Core calls `do_action( 'wp_before_admin_bar_render' )` with no
     * arguments — use the global `$wp_admin_bar` instance.
     *
     * @return void
     */
    function wi_admin_bar_menu_new_webinar() {
        global $wp_admin_bar;
        if ( !is_object( $wp_admin_bar ) || !method_exists( $wp_admin_bar, 'add_node' ) ) {
            return;
        }
        if ( !$wp_admin_bar->get_node( 'new-content' ) ) {
            return;
        }
        /**
         * Filter whether to show the "+ New → WI Webinar → —Custom pages" admin bar item.
         *
         * @param bool $show Whether the current user should see the link. Default: edit_posts.
         */
        $show_registration = apply_filters( 'wi_admin_bar_new_webinar_registration_show', current_user_can( 'edit_posts' ) );
        /**
         * Filter whether to show the "+ New → WI Webinar" admin bar item.
         *
         * @param bool $show Whether the current user should see the link. Default: manage_options.
         */
        $show = apply_filters( 'wi_admin_bar_new_webinar_show', current_user_can( 'manage_options' ) );
        if ( !$show && !$show_registration ) {
            return;
        }
        if ( !$wp_admin_bar->get_node( 'new-wi-webinar' ) ) {
            // #Create-Seite = KI-Agent (Tobias 2026-09-08): konsistenter KI-Einstieg wie der
            // Menüpunkt "Create Webinar". Ohne aktiven Agent fällt der Link auf dashboard&create
            // (klassischer Wizard) zurück.
            $parent_href = ( $show ? ( function_exists( 'wi_agent_is_enabled' ) && wi_agent_is_enabled() ? admin_url( 'admin.php?page=webinarignition_agent' ) : admin_url( 'admin.php?page=webinarignition-dashboard&create' ) ) : '#' );
            $wp_admin_bar->add_node( array(
                'parent' => 'new-content',
                'id'     => 'new-wi-webinar',
                'title'  => esc_html__( 'WI Webinar', 'webinar-ignition' ),
                'href'   => $parent_href,
            ) );
        }
        if ( $show_registration && !$wp_admin_bar->get_node( 'new-wi-webinar-registration' ) ) {
            $reg_href = ( function_exists( 'wi_page_builder_registration_wizard_admin_url' ) ? wi_page_builder_registration_wizard_admin_url() : admin_url( 'post-new.php?post_type=page&wi_registration_wizard=1' ) );
            $wp_admin_bar->add_node( array(
                'parent' => 'new-wi-webinar',
                'id'     => 'new-wi-webinar-registration',
                'title'  => esc_html__( 'Custom pages', 'webinar-ignition' ),
                'href'   => $reg_href,
            ) );
        }
    }

    add_action( 'wp_before_admin_bar_render', 'wi_admin_bar_menu_new_webinar', 10 );
}
/**
 * Body class for the Webinars list screen so admin CSS can target the core .wrap h1
 * (WordPress prints it outside the plugin toolbar — previous rules never matched).
 *
 * @param string $classes Space-prefixed body classes.
 * @return string
 */
function wi_admin_body_class_webinars_list(  $classes  ) {
    if ( !is_admin() || !isset( $_GET['page'] ) ) {
        return $classes;
    }
    if ( 'webinarignition-dashboard' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
        return $classes;
    }
    if ( isset( $_GET['id'] ) || isset( $_GET['create'] ) ) {
        return $classes;
    }
    return $classes . ' wi-admin-webinars-list';
}

add_filter( 'admin_body_class', 'wi_admin_body_class_webinars_list' );
/**
 * Body class on EVERY WebinarIgnition admin screen (Tobias 2026-10-05).
 *
 * This is the single switch between "inside WI" and "rest of wp-admin":
 * inside a WI screen the brand colours apply immediately, everywhere else only
 * when the user picked the "WebinarIgnition" colour scheme in their profile
 * (registered in inc/wi-admin-functions.php). Without this class the colour
 * rules cannot stay off the WordPress screens — which is exactly what the
 * previous global override did wrong.
 *
 * @param string $classes Space-prefixed body classes.
 * @return string
 */
function wi_admin_body_class_brand_screen(  $classes  ) {
    if ( !is_admin() || !function_exists( 'get_current_screen' ) ) {
        return $classes;
    }
    $screen = get_current_screen();
    if ( $screen instanceof WP_Screen && false !== strpos( (string) $screen->id, 'webinarignition' ) ) {
        $classes .= ' wi-admin-screen';
    }
    return $classes;
}

add_filter( 'admin_body_class', 'wi_admin_body_class_brand_screen' );
if ( !function_exists( 'wi_settings_admin_default_tab_redirect' ) ) {
    /**
     * Settings submenu slug must stay webinarignition_settings (WP capability map).
     * Default first tab via redirect when tab query arg is missing.
     *
     * @return void
     */
    function wi_settings_admin_default_tab_redirect() {
        global $pagenow;
        if ( 'admin.php' !== $pagenow || empty( $_GET['page'] ) ) {
            return;
        }
        if ( 'webinarignition_settings' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
            return;
        }
        $tab = ( isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : '' );
        if ( '' === $tab ) {
            wp_safe_redirect( admin_url( 'admin.php?page=webinarignition_settings&tab=general' ) );
            exit;
        }
    }

    add_action( 'admin_init', 'wi_settings_admin_default_tab_redirect', 1 );
}
add_action( 'admin_head', 'webinarignition_modify_submenu_link' );
function webinarignition_modify_submenu_link() {
    $wi_menu_pricing_href = ( function_exists( 'wi_get_upgrade_link' ) ? wi_get_upgrade_link( array(
        'currency' => 'auto',
    ) ) : 'admin.php?page=webinarignition-dashboard-pricing&currency=auto' );
    if ( function_exists( 'wi_freemius_pricing_url_should_include_trial' ) && wi_freemius_pricing_url_should_include_trial() && !function_exists( 'wi_get_upgrade_link' ) ) {
        $wi_menu_pricing_href = 'admin.php?page=webinarignition-dashboard-pricing&trial=true&currency=auto';
    }
    ?>
		<script>
			document.addEventListener("DOMContentLoaded", function() {
				const menuupgrade = document.querySelector("a[href='admin.php?page=webinarignition-dashboard-pricing']");
				if (menuupgrade) {
					menuupgrade.setAttribute("href", <?php 
    echo wp_json_encode( $wi_menu_pricing_href );
    ?>);
				}
				const menuSettings = document.querySelector("a[href='admin.php?page=webinarignition_settings']");
				if (menuSettings) {
					menuSettings.setAttribute("href", "admin.php?page=webinarignition_settings&tab=general");
				}
			});
		</script>
<?php 
}

function webinarignition_settings_submenu_page() {
    $tab = ( isset( $_GET['tab'] ) ? sanitize_text_field( filter_input( INPUT_GET, 'tab', FILTER_SANITIZE_SPECIAL_CHARS ) ) : '' );
    $active_tab = ( isset( $_GET['tab'] ) ? sanitize_text_field( filter_input( INPUT_GET, 'tab', FILTER_SANITIZE_SPECIAL_CHARS ) ) : 'general' );
    if ( in_array( $active_tab, array('smtp-settings', 'spam-test'), true ) ) {
        wp_safe_redirect( admin_url( 'admin.php?page=webinarignition_settings&tab=email-templates' ) );
        exit;
    }
    if ( 'email-templates' === $active_tab ) {
        return webinarignition_display_email_templates_tab();
    }
    if ( !defined( 'WEBINAR_IGNITION_DISABLE_WEBHOOKS' ) || WEBINAR_IGNITION_DISABLE_WEBHOOKS === false ) {
        if ( 'webhooks' === $active_tab ) {
            return webinarignition_display_webhooks_tab();
        }
    }
    return webinarignition_display_general_settings_tab();
}

/**
 * Table list output.
 */
function webinar_ignition_table_list_output() {
    $wiAdminWebhooksListTable = new WebinarIgnition_Admin_Webhooks_List_Table();
    $wiAdminWebhooksListTable->prepare_items();
    $wiAdminWebhooksListTable->display();
}

function webinar_ignition_table_list_form() {
    include_once wi_premium_path( 'admin/views/tabs/webhooks_form.php' );
}

function webinarignition_display_webhooks_tab() {
    include_once wi_premium_path( 'admin/views/tabs/webhooks.php' );
}

function webinarignition_display_spam_test_tab() {
    if ( isset( $_POST['webinarignition_spam_test_email'] ) ) {
        check_admin_referer( 'webinarignition-spam-test-save', 'webinarignition-spam-test-save-nonce' );
        $spam_test_email_address = sanitize_email( filter_input( INPUT_POST, 'webinarignition_spam_test_email', FILTER_SANITIZE_EMAIL ) );
        $email_data = new stdClass();
        $email_data->email_subject = __( 'WebinarIgnition Spammyness Test', 'webinar-ignition' );
        $email_data->emailheading = __( 'This Is The Message Heading', 'webinar-ignition' );
        $email_data->emailpreview = __( 'This is the preview text', 'webinar-ignition' );
        ob_start();
        include_once WEBINARIGNITION_PATH . 'templates/emails/html-email-template-preview.php';
        $email_data->bodyContent = ob_get_clean();
        $email = new WI_Emails();
        $email_data->bodyContent = $email->webinarignition_build_email( $email_data );
        $email_data->bodyContent = str_replace( '{YEAR}', gmdate( 'Y' ), $email_data->bodyContent );
        $headers = wi_mail_default_headers();
        $emailSent = wp_mail(
            $spam_test_email_address,
            $email_data->email_subject,
            $email_data->bodyContent,
            $headers
        );
    }
    //end if
    $locale = substr( get_locale(), 0, 2 );
    include_once plugin_dir_path( __DIR__ ) . 'admin/views/tabs/spam-test.php';
}

function webinarignition_display_email_templates_tab() {
    $wi_email_settings_just_saved = false;
    if ( isset( $_POST['submit-webinarignition-email-templ-settings'] ) && check_admin_referer( 'webinarignition-template-settings-save', 'webinarignition-template-settings-save-nonce' ) ) {
        $wi_email_settings_just_saved = true;
        update_option( 'webinarignition_show_email_header_img', sanitize_text_field( filter_input( INPUT_POST, 'webinarignition_show_email_header_img' ) ) );
        update_option( 'webinarignition_email_logo_url', sanitize_text_field( filter_input( INPUT_POST, 'webinarignition_email_logo_url' ) ) );
        update_option( 'header_img_algnmnt', sanitize_text_field( filter_input( INPUT_POST, 'header_img_algnmnt' ) ) );
        update_option( 'webinarignition_enable_header_img_max_width', sanitize_text_field( filter_input( INPUT_POST, 'webinarignition_enable_header_img_max_width' ) ) );
        update_option( 'webinarignition_email_logo_max_width', sanitize_text_field( filter_input( INPUT_POST, 'webinarignition_email_logo_max_width' ) ) );
        if ( function_exists( 'wi_email_update_color_option_from_post' ) ) {
            wi_email_update_color_option_from_post( 'webinarignition_email_background_color' );
            wi_email_update_color_option_from_post( 'webinarignition_email_body_background_color' );
            wi_email_update_color_option_from_post( 'webinarignition_email_text_color' );
            wi_email_update_color_option_from_post( 'webinarignition_headings_color' );
            wi_email_update_color_option_from_post( 'webinarignition_heading_background_color' );
            wi_email_update_color_option_from_post( 'webinarignition_heading_text_color' );
        } else {
            update_option( 'webinarignition_email_background_color', sanitize_text_field( filter_input( INPUT_POST, 'webinarignition_email_background_color' ) ) );
            update_option( 'webinarignition_email_body_background_color', sanitize_text_field( filter_input( INPUT_POST, 'webinarignition_email_body_background_color' ) ) );
            update_option( 'webinarignition_email_text_color', sanitize_text_field( filter_input( INPUT_POST, 'webinarignition_email_text_color' ) ) );
            update_option( 'webinarignition_headings_color', sanitize_text_field( filter_input( INPUT_POST, 'webinarignition_headings_color' ) ) );
            update_option( 'webinarignition_heading_background_color', sanitize_text_field( filter_input( INPUT_POST, 'webinarignition_heading_background_color' ) ) );
            update_option( 'webinarignition_heading_text_color', sanitize_text_field( filter_input( INPUT_POST, 'webinarignition_heading_text_color' ) ) );
        }
        update_option( 'webinarignition_body_text_line_height', sanitize_text_field( filter_input( INPUT_POST, 'webinarignition_body_text_line_height' ) ) );
        update_option( 'webinarignition_email_templates_from_name', sanitize_text_field( filter_input( INPUT_POST, 'webinarignition_email_templates_from_name' ) ) );
        update_option( 'webinarignition_email_templates_from_email', sanitize_text_field( filter_input( INPUT_POST, 'webinarignition_email_templates_from_email' ) ) );
        update_option( 'webinarignition_email_templates_reply_to', sanitize_email( (string) filter_input( INPUT_POST, 'webinarignition_email_templates_reply_to' ) ) );
        if ( function_exists( 'wi_mail_tester_reset_burst_all' ) ) {
            wi_mail_tester_reset_burst_all();
        }
        update_option( 'webinarignition_email_font_family', sanitize_text_field( filter_input( INPUT_POST, 'webinarignition_email_font_family' ) ) );
        update_option( 'webinarignition_heading_font_size', sanitize_text_field( filter_input( INPUT_POST, 'webinarignition_heading_font_size' ) ) );
        update_option( 'webinarignition_email_font_size', sanitize_text_field( filter_input( INPUT_POST, 'webinarignition_email_font_size' ) ) );
        update_option( 'webinarignition_email_signature', filter_input( INPUT_POST, 'webinarignition_email_signature' ) );
        $post_webinarignition_unsubscribe_links = absint( filter_input( INPUT_POST, 'webinarignition_unsubscribe_links' ) );
        update_option( 'webinarignition_unsubscribe_links', $post_webinarignition_unsubscribe_links );
        $wi_email_sync_site_editor = ( !empty( filter_input( INPUT_POST, 'webinarignition_email_sync_site_editor_colors' ) ) ? 1 : 0 );
        if ( $wi_email_sync_site_editor && function_exists( 'wi_email_posted_color_map_differs_from_site_editor' ) && wi_email_posted_color_map_differs_from_site_editor() ) {
            $wi_email_sync_site_editor = 0;
        }
        update_option( 'webinarignition_email_sync_site_editor_colors', $wi_email_sync_site_editor );
    }
    //end if
    $default_webinarignition_email_logo_url = WEBINARIGNITION_URL . 'images/wi-email-design-logo.png';
    $webinarignition_show_email_header_img = get_option( 'webinarignition_show_email_header_img', '1' );
    $webinarignition_email_logo_url = get_option( 'webinarignition_email_logo_url' );
    $header_img_algnmnt = get_option( 'header_img_algnmnt', 'none' );
    $webinarignition_enable_header_img_max_width = get_option( 'webinarignition_enable_header_img_max_width', 'yes' );
    $webinarignition_email_logo_max_width = get_option( 'webinarignition_email_logo_max_width', 265 );
    $webinarignition_emails_signatur = get_option( 'webinarignition_emails_signatur', '' );
    if ( !$wi_email_settings_just_saved && function_exists( 'wi_email_maybe_reconcile_synced_colors' ) ) {
        wi_email_maybe_reconcile_synced_colors();
    }
    $webinarignition_email_background_color = get_option( 'webinarignition_email_background_color', '#ffffff' );
    $webinarignition_email_body_background_color = get_option( 'webinarignition_email_body_background_color', '#ededed' );
    $webinarignition_email_text_color = get_option( 'webinarignition_email_text_color', '#3f3f3f' );
    $webinarignition_heading_font_size = get_option( 'webinarignition_heading_font_size', '22' );
    $webinarignition_email_font_family = get_option( 'webinarignition_email_font_family', 'Arial, sans-serif' );
    $webinarignition_email_font_size = get_option( 'webinarignition_email_font_size' );
    $webinarignition_body_text_line_height = get_option( 'webinarignition_body_text_line_height', 'normal' );
    $webinarignition_email_templates_from_name = (string) get_option( 'webinarignition_email_templates_from_name', '' );
    $webinarignition_email_templates_from_email = (string) get_option( 'webinarignition_email_templates_from_email', '' );
    $webinarignition_email_templates_reply_to = get_option( 'webinarignition_email_templates_reply_to', '' );
    $webinarignition_headings_color = get_option( 'webinarignition_headings_color', '#ffffff' );
    $webinarignition_heading_background_color = get_option( 'webinarignition_heading_background_color', '#000' );
    $webinarignition_heading_text_color = get_option( 'webinarignition_heading_text_color', '#fff' );
    $webinarignition_email_signature = get_option( 'webinarignition_email_signature', '' );
    $webinarignition_unsubscribe_links = absint( get_option( 'webinarignition_unsubscribe_links', 1 ) );
    $statusCheck = null;
    $wp_editor_settings = array(
        'wpautop'       => true,
        'textarea_name' => 'webinarignition_email_signature',
        'tinymce'       => array(
            'height' => '300',
        ),
    );
    wp_enqueue_script( 'wp-color-picker' );
    $wi_email_live_preview_html = ( function_exists( 'wi_email_template_preview_render' ) ? wi_email_template_preview_render() : '' );
    $wi_email_theme_palette = ( function_exists( 'wi_email_get_site_editor_palette' ) ? wi_email_get_site_editor_palette() : array() );
    $wi_email_theme_colors_available = ( function_exists( 'wi_email_theme_colors_available' ) ? wi_email_theme_colors_available() : false );
    $wi_email_sync_site_editor_colors = ( function_exists( 'wi_email_sync_site_editor_colors_enabled' ) ? wi_email_sync_site_editor_colors_enabled() : false );
    $wi_email_site_editor_styles_url = ( function_exists( 'wi_get_site_editor_global_styles_url' ) ? wi_get_site_editor_global_styles_url() : admin_url( 'site-editor.php?p=' . rawurlencode( '/styles' ) ) );
    $wi_site_uses_block_theme = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();
    $wi_email_test_recipient = '';
    $wi_current_user = wp_get_current_user();
    if ( $wi_current_user instanceof WP_User && $wi_current_user->exists() && is_email( $wi_current_user->user_email ) ) {
        $wi_email_test_recipient = $wi_current_user->user_email;
    } else {
        $wi_email_test_recipient = (string) get_option( 'admin_email' );
    }
    include_once plugin_dir_path( __DIR__ ) . 'admin/views/tabs/email-templates.php';
}

function webinarignition_display_general_settings_tab() {
    if ( isset( $_POST['submit-webinarignition-general-settings'] ) && check_admin_referer( 'webinarignition-general-settings-save', 'webinarignition-general-settings-save-nonce' ) ) {
        update_option( 'webinarignition_show_footer_branding', sanitize_text_field( filter_input( INPUT_POST, 'webinarignition_show_footer_branding' ) ) );
        update_option( 'webinarignition_branding_copy', sanitize_text_field( filter_input( INPUT_POST, 'webinarignition_branding_copy' ) ) );
        update_option( 'webinarignition_affiliate_link', sanitize_text_field( filter_input( INPUT_POST, 'webinarignition_affiliate_link' ) ) );
        update_option( 'show_webinarignition_footer_logo', sanitize_text_field( filter_input( INPUT_POST, 'show_webinarignition_footer_logo' ) ) );
        update_option( 'webinarignition_branding_background_color', sanitize_text_field( filter_input( INPUT_POST, 'webinarignition_branding_background_color' ) ) );
        update_option( 'webinarignition_auto_clean_log_db', sanitize_text_field( filter_input( INPUT_POST, 'webinarignition_auto_clean_log_db' ) ) );
        $email_verification = ( isset( $_POST['webinarignition_email_verification'] ) ? sanitize_text_field( $_POST['webinarignition_email_verification'] ) : '' );
        $email_verification = ( $email_verification ? absint( $email_verification ) : 0 );
        update_option( 'webinarignition_email_verification', absint( $email_verification ) );
        update_option( 'webinarignition_email_verification_template', sanitize_textarea_field( filter_input( INPUT_POST, 'webinarignition_email_verification_template' ) ) );
        $post_webinarignition_registration_auto_login = sanitize_text_field( $_POST['webinarignition_registration_auto_login'] );
        $webinarignition_enable_honeypot_field = ( isset( $_POST['webinarignition_enable_honeypot_field'] ) ? sanitize_text_field( $_POST['webinarignition_enable_honeypot_field'] ) : 0 );
        $webinarignition_registration_shortcode = sanitize_text_field( $_POST['webinarignition_registration_shortcode'] );
        $post_webinarignition_registration_auto_login = ( $post_webinarignition_registration_auto_login ? absint( $post_webinarignition_registration_auto_login ) : 0 );
        update_option( 'webinarignition_registration_auto_login', $post_webinarignition_registration_auto_login );
        $webinarignition_enable_honeypot_field = ( $webinarignition_enable_honeypot_field ? absint( $webinarignition_enable_honeypot_field ) : 0 );
        update_option( 'webinarignition_enable_honeypot_field', $webinarignition_enable_honeypot_field );
        update_option( 'webinarignition_registration_shortcode', $webinarignition_registration_shortcode );
        update_option( 'webinarignition_turnstile_site_key', sanitize_text_field( filter_input( INPUT_POST, 'webinarignition_turnstile_site_key' ) ) );
        update_option( 'webinarignition_turnstile_secret_key', sanitize_text_field( filter_input( INPUT_POST, 'webinarignition_turnstile_secret_key' ) ) );
        $post_webinarignition_auto_login_password_email = absint( filter_input( INPUT_POST, 'webinarignition_auto_login_password_email' ) );
        if ( 0 === $post_webinarignition_registration_auto_login ) {
            $post_webinarignition_auto_login_password_email = 0;
        }
        update_option( 'webinarignition_auto_login_password_email', $post_webinarignition_auto_login_password_email );
        // Cookie-based participant session is always on (see inc/wi-webinar-access-cookie.php).
        update_option( 'webinarignition_use_webinar_cookie', 1 );
        $post_webinarignition_hide_top_admin_bar = absint( filter_input( INPUT_POST, 'webinarignition_hide_top_admin_bar' ) );
        update_option( 'webinarignition_hide_top_admin_bar', $post_webinarignition_hide_top_admin_bar );
        $webinarignition_enable_third_party_server = ( isset( $_POST['webinarignition_enable_third_party_server'] ) ? absint( $_POST['webinarignition_enable_third_party_server'] ) : 0 );
        update_option( 'webinarignition_enable_third_party_server', $webinarignition_enable_third_party_server );
        $webinarignition_node_push_questions = ( isset( $_POST['webinarignition_node_push_questions'] ) ? absint( $_POST['webinarignition_node_push_questions'] ) : 0 );
        update_option( 'webinarignition_node_push_questions', $webinarignition_node_push_questions );
        update_option( 'webinarignition_footer_text', wp_kses_post( filter_input( INPUT_POST, 'webinarignition_footer_text' ) ) );
        update_option( 'webinarignition_footer_text_color', sanitize_text_field( filter_input( INPUT_POST, 'webinarignition_footer_text_color' ) ) );
        update_option( 'webinarignition_brand_color', sanitize_text_field( filter_input( INPUT_POST, 'webinarignition_brand_color' ) ) );
        update_option( 'webinarignition_brand_contrast_color', sanitize_text_field( filter_input( INPUT_POST, 'webinarignition_brand_contrast_color' ) ) );
        // Unchecked checkboxes are not sent at all — "not present" means "off" here, not "leave unchanged".
        $wi_usage_insights_enabled = ( isset( $_POST['wi_usage_insights_enabled'] ) ? 1 : 0 );
        update_option( 'wi_usage_insights_opt_out', ( $wi_usage_insights_enabled ? 0 : 1 ) );
        $wi_admin_advanced_mode = ( isset( $_POST['wi_admin_advanced_mode'] ) ? 'yes' : 'no' );
        update_user_meta( get_current_user_id(), 'wi_admin_advanced_mode', $wi_admin_advanced_mode );
        // On by default: hide other plugins' notices on WI screens unless the host unchecks the box.
        update_option( 'wi_admin_focus_mode', ( isset( $_POST['wi_admin_focus_mode'] ) ? 'on' : '' ) );
        // Off by default: WebinarIgnition's own screens never rely on emoji images anyway,
        // and switching this on changes how every other plugin renders too.
        update_option( 'wi_disable_emoji_images', ( isset( $_POST['wi_disable_emoji_images'] ) ? 'on' : '' ) );
        // On by default: the AI assistant may write emoji into participant-facing copy
        // unless the host unchecks the box (unchecked checkboxes are not sent at all).
        update_option( 'wi_agent_emojis_enabled', ( isset( $_POST['wi_agent_emojis_enabled'] ) ? 'on' : '' ) );
        // Video (AI), the engy key (Tobias 2026-11-06): the host enters it here and nowhere else.
        // Only a TYPED value is stored. The field is rendered empty on every load (a stored key
        // shows as its last four characters only), so an empty POST means "keep what is there",
        // never "delete". Removing has its own button with its own confirmation
        // (wi_explainer_video_ajax_key_remove(), inc/wi-explainer-video.php).
        $wi_engy_key_input = ( isset( $_POST['wi_explainer_video_api_key'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_POST['wi_explainer_video_api_key'] ) ) ) : '' );
        if ( '' !== $wi_engy_key_input ) {
            update_option( 'wi_explainer_video_api_key', $wi_engy_key_input );
        }
    }
    //end if
    $webinarignition_show_footer_branding = get_option( 'webinarignition_show_footer_branding' );
    $show_webinarignition_footer_logo = get_option( 'show_webinarignition_footer_logo' );
    $webinarignition_branding_copy = get_option( 'webinarignition_branding_copy' );
    $webinarignition_affiliate_link = get_option( 'webinarignition_affiliate_link' );
    $webinarignition_branding_background_color = get_option( 'webinarignition_branding_background_color', '#000' );
    $webinarignition_auto_clean_log_db = get_option( 'webinarignition_auto_clean_log_db', 'no' );
    $statusCheck = null;
    if ( class_exists( 'NextendSocialLogin' ) ) {
        $webinarignition_registration_shortcode = get_option( 'webinarignition_registration_shortcode', '[nextend_social_login]' );
    } else {
        $webinarignition_registration_shortcode = get_option( 'webinarignition_registration_shortcode', '' );
    }
    $webinarignition_registration_auto_login = absint( get_option( 'webinarignition_registration_auto_login', 1 ) );
    $webinarignition_enable_honeypot_field = absint( get_option( 'webinarignition_enable_honeypot_field', 1 ) );
    $webinarignition_email_verification = get_option( 'webinarignition_email_verification', 0 );
    $webinarignition_email_verification_template = WebinarignitionManager::webinarignition_get_webinarignition_email_verification_template();
    $webinarignition_auto_login_password_email = absint( get_option( 'webinarignition_auto_login_password_email', 0 ) );
    $webinarignition_hide_top_admin_bar = absint( get_option( 'webinarignition_hide_top_admin_bar', 1 ) );
    $webinarignition_footer_text = get_option( 'webinarignition_footer_text', '' );
    $webinarignition_footer_text_color = get_option( 'webinarignition_footer_text_color', '#3f3f3f' );
    $webinarignition_brand_color = get_option( 'webinarignition_brand_color', '#3f3f3f' );
    $webinarignition_brand_contrast_color = get_option( 'webinarignition_brand_contrast_color', '#ffffff' );
    global $wpdb;
    $table_db_name = $wpdb->prefix . 'webinarignition';
    $webinars = $wpdb->get_results( "SELECT * FROM `{$table_db_name}`", ARRAY_A );
    if ( is_array( $webinars ) && !empty( $webinars ) ) {
        $all_webinars = array_reverse( $webinars );
        $latest_webinar_id = $all_webinars[0]['ID'];
        $latest_webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $latest_webinar_id );
        $latest_webinar_permalink = '';
        if ( $latest_webinar_data ) {
            $latest_webinar_permalink = ( function_exists( 'wi_webinar_admin_dashboard_preview_url' ) ? wi_webinar_admin_dashboard_preview_url( $latest_webinar_data ) : add_query_arg( 'preview', 'true', WebinarignitionManager::webinarignition_get_permalink( $latest_webinar_data, 'webinar' ) ) );
        }
    }
    wp_enqueue_script( 'wp-color-picker' );
    $wi_email_live_preview_html = ( function_exists( 'wi_email_template_preview_render' ) ? wi_email_template_preview_render() : '' );
    include_once plugin_dir_path( __DIR__ ) . 'admin/views/tabs/general.php';
}

function webinarignition_support_submenu_page() {
    $lang = get_locale();
    if ( strlen( $lang ) > 0 ) {
        $lang = explode( '_', $lang )[0];
    }
    $support_link = ( 'en' === $lang ? 'https://webinarignition.tawk.help/' : 'https://webinarignition.tawk.help/' . $lang );
    include_once plugin_dir_path( __DIR__ ) . 'admin/views/tabs/support.php';
}

function webinarignition_changelog_submenu_page() {
    $changelog_link = get_admin_url() . 'plugin-install.php?tab=plugin-information&plugin=webinar-ignition&section=changelog';
    include_once plugin_dir_path( __DIR__ ) . 'admin/views/tabs/changelog.php';
}

function webinarignition_grid_submenu_page() {
    include_once plugin_dir_path( __DIR__ ) . 'admin/views/tabs/grid.php';
}

/**
 * Streaming submenu landing stub. The real jump happens on
 * load-webinarignition_page_webinarignition_streaming (wi_redirect_streaming_menu) before the
 * admin head renders; this callback is only ever reached if that redirect did not fire.
 */
function webinarignition_streaming_submenu_page() {
    ?>
	<div class="wrap">
		<h1><?php 
    esc_html_e( 'Streaming', 'webinar-ignition' );
    ?></h1>
		<p><?php 
    esc_html_e( 'Opening streaming settings…', 'webinar-ignition' );
    ?></p>
	</div>
	<?php 
}
