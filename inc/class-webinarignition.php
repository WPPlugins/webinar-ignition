<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Exit if accessed directly
if ( defined( 'WEBINARIGNITION_PATH' ) && is_readable( WEBINARIGNITION_PATH . 'inc/wi-save-dispatcher.php' ) ) {
    wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-save-dispatcher.php' );
}
/**
 * WebinarIgnition setup
 *
 * @package WebinarIgnition
 * @since   1.9.187
 */
/**
 * Main WebinarIgnition Class.
 *
 * @class WebinarIgnition
 */
final class WebinarIgnition {
    /**
     * WebinarIgnition version.
     *
     * @var string
     */
    public $version = WEBINARIGNITION_VERSION;

    /**
     * WebinarIgnition version.
     *
     * @var string
     */
    public static $plugin_basename = null;

    /**
     * The single instance of the class.
     *
     * @var WebinarIgnition
     */
    protected static $instance = null;

    /**
     * Whether the AI/agent stack has been loaded on this request.
     *
     * @var bool
     */
    protected static $agent_stack_loaded = false;

    /**
     * Whether the embedded WI prompter (inc/wi-prompter/wi-prompter.php) has been
     * loaded on this request.
     *
     * @var bool
     */
    protected static $wi_prompter_loaded = false;

    /**
     * Main WebinarIgnition Instance.
     *
     * Ensures only one instance of WebinarIgnition is loaded or can be loaded.
     *
     * @return WebinarIgnition - Main instance.
     */
    public static function instance() {
        if ( is_null( self::$instance ) ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * WebinarIgnition Constructor.
     */
    public function __construct() {
        self::$plugin_basename = self::webinarignition_get_plugin_basename();
        $this->includes();
        $this->init_hooks();
    }

    /**
     * Hook into actions and filters.
     */
    private function init_hooks() {
        add_action( 'webinarignition_activate', 'webinarignition_installer' );
        add_filter( 'plugin_action_links_' . WEBINARIGNITION_PLUGIN_BASENAME, array($this, 'webinarignition_add_get_started_link') );
        add_filter( 'safe_style_css', function ( $styles ) {
            $styles[] = 'display';
            return $styles;
        } );
        add_action( 'admin_init', array($this, 'webinarignition_redirect_after_installation') );
        add_action( 'init', array($this, 'webinarignition_register_textdomain'), 1 );
        add_action( 'init', array($this, 'init') );
        // REST/MCP requests define REST_REQUEST only after init, so the AI/agent stack that
        // registers those routes is lazy-loaded here at the start of rest_api_init (priority 1),
        // before any route is matched. No-op when the normal gate already loaded it.
        add_action( 'rest_api_init', array($this, 'wi_maybe_load_agent_stack_on_rest'), 1 );
        add_action( 'init', array($this, 'webinarignition_sign_in_support_staff') );
        add_filter(
            'sac_logged_username',
            array('WebinarignitionIntegration', 'webinarignition_set_sac_logged_username'),
            999,
            2
        );
        add_action( 'admin_init', array($this, 'webinarignition_activate_branding') );
        webinarignition_fs()->add_filter( 'after_skip_url', array($this, 'fs_after_connect_skip_url_cb') );
        webinarignition_fs()->add_filter( 'after_connect_url', array($this, 'fs_after_connect_skip_url_cb') );
        // 21.11.2026: der Ruecksprung nach dem Verbinden reist als Merkmal in der Adresse. Der
        // Filter oben (Prioritaet 10) setzt die Adresse ganz; dieser (Prioritaet 20) haengt an,
        // was er vorfindet. Nicht auf `after_skip_url`: wer das Verbinden ueberspringt, hat
        // keinen offenen Ruecksprung aus der Karte.
        webinarignition_fs()->add_filter( 'after_connect_url', array($this, 'wi_optin_home_connect_url_cb'), 20 );
        webinarignition_fs()->add_filter( 'after_pending_connect_url', array($this, 'wi_optin_home_connect_url_cb'), 20 );
        wi_register_save_surface( array(
            'surface'  => 'funnel',
            'priority' => 100,
            'callback' => array($this, 'webinarignition_update_webinarignition_data'),
        ) );
        // Register WI post type.
        add_action( 'init', array($this, 'webinarignition_register_post_types') );
        add_action(
            'webinarignition_campaign_created',
            array($this, 'webinarignition_create_post_for_campaign'),
            10,
            1
        );
        // Save data in post type.
        add_action(
            'added_option',
            array($this, 'webinarignition_save_option_data_in_post_meta'),
            100,
            2
        );
        // Save data in post type (updated_option passes option, old_value, value — need 3 accepted args).
        add_action(
            'updated_option',
            array($this, 'webinarignition_save_option_data_in_post_meta'),
            100,
            3
        );
        // Add cron job to convert the data.
        add_action( 'init', array($this, 'webinarignition_schedule_cron_job'), 100 );
        add_filter(
            'cron_schedules',
            array($this, 'webinarignition_add_hourly'),
            100,
            1
        );
        add_action( 'wi_cron_convert_data', array($this, 'webinarignition_convert_data'), 100 );
        add_action( 'admin_head', array($this, 'webinarignition_prevent_theme_deletion_assets') );
        // ai_content_page is the Advanced iFrame plugin temp-page post type; hide from admin sidebar clutter.
        add_action( 'admin_menu', array($this, 'webinarignition_hide_ai_content_pages_menu'), 999 );
    }

    /**
     * Remove Advanced iFrame temp pages from the admin menu (post type ai_content_page).
     */
    public function webinarignition_hide_ai_content_pages_menu() {
        remove_menu_page( 'edit.php?post_type=ai_content_page' );
    }

    public function webinarignition_add_get_started_link( $links ) {
        // Der KI-Agent ist der primaere Einstieg; ist er abgeschaltet (WI_AGENT_FORCE_DISABLE
        // oder Filter), gibt es seine Seite nicht — dann faellt der Link aufs Dashboard zurueck,
        // statt in ein 404 zu zeigen.
        $url = ( function_exists( 'wi_agent_is_enabled' ) && wi_agent_is_enabled() ? admin_url( 'admin.php?page=webinarignition_agent' ) : admin_url( 'admin.php?page=webinarignition-dashboard' ) );
        $get_started_link = sprintf( '<a style="font-weight:bold; color:#e64f1d;" href="%s">%s</a>', esc_url( $url ), __( 'Get Started', 'webinar-ignition' ) );
        // Insert the link at the beginning of the array
        array_unshift( $links, $get_started_link );
        return $links;
    }

    public function webinarignition_add_hourly( $schedules ) {
        if ( !in_array( 'every_minute', array_keys( $schedules ), true ) ) {
            $schedules['every_minute'] = array(
                'interval' => 60,
                'display'  => 'Every Minute',
            );
        }
        return $schedules;
    }

    public function webinarignition_schedule_cron_job() {
        if ( !wp_next_scheduled( 'wi_cron_convert_data' ) ) {
            if ( 'completed' !== get_option( 'wi_data_conversion_status' ) ) {
                wp_schedule_event( time() + 5, 'every_minute', 'wi_cron_convert_data' );
            }
        } elseif ( 'completed' === get_option( 'wi_data_conversion_status' ) ) {
            wp_unschedule_event( time() + 5, 'wi_cron_convert_data' );
        }
    }

    public function webinarignition_convert_data() {
        global $wpdb;
        if ( 'no' === get_option( 'wi_update_once', 'no' ) ) {
            update_option( 'wi_update_once', 'yes' );
            update_option( 'wi_data_conversion_status', 'start' );
            update_option( 'wi_data_conversion_page', 0 );
            update_option( 'wi_converted_webinars', array() );
        }
        $page_number = get_option( 'wi_data_conversion_page', 0 );
        $status = get_option( 'wi_data_conversion_status', 'start' );
        if ( 'completed' === $status ) {
            return;
        }
        ++$page_number;
        $start_index = ($page_number - 1) * 10;
        $records = 10;
        $query = "SELECT * FROM {$wpdb->prefix}webinarignition as WIA WHERE 1=1 LIMIT {$start_index}, {$records}";
        $results = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}webinarignition as WIA WHERE 1=1 LIMIT %d, %d", $start_index, $records ) );
        if ( empty( $results ) ) {
            update_option( 'wi_data_conversion_status', 'completed' );
            return;
        }
        $total_records = count( $results );
        $converted_webinars = (array) get_option( 'wi_converted_webinars' );
        $converted_webinars_to_posts = array();
        foreach ( $results as $webinar ) {
            $id = $webinar->ID;
            if ( in_array( $id, (array) $converted_webinars, true ) ) {
                continue;
            }
            $camtype = $webinar->camtype;
            $page_id = $webinar->postID;
            $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar->ID );
            $title = ( is_object( $webinar_data ) && !empty( $webinar_data->webinarURLName2 ) ? $webinar_data->webinarURLName2 : $webinar->appname );
            $date_created = gmdate( 'Y-m-d', strtotime( $webinar->created ) );
            $total_lp = $webinar->total_lp;
            $total_ty = $webinar->total_ty;
            $total_live = $webinar->total_live;
            $total_replay = $webinar->total_replay;
            $meta_array = array();
            foreach ( (array) $webinar_data as $data_key => $data ) {
                $meta_key = 'wi_' . $data_key;
                $meta_array[$meta_key] = $data;
            }
            $post_id = wp_insert_post( array(
                'post_type'    => 'wi_webinar',
                'post_status'  => 'publish',
                'post_content' => 'Automatically created by WI on Conversion.',
                'post_title'   => $title,
                'date_created' => $date_created,
                'meta_input'   => $meta_array,
            ) );
            if ( $post_id && !is_wp_error( $post_id ) ) {
                update_option( 'wi_webinar_post_id_' . $id, $post_id );
            } else {
                continue;
            }
            $converted_webinars_to_posts[] = $webinar->ID;
        }
        //end foreach
        update_option( 'wi_data_conversion_page', $page_number );
        update_option( 'wi_data_conversion_status', 'processing' );
        update_option( 'wi_converted_webinars', array_filter( array_unique( array_merge( $converted_webinars, $converted_webinars_to_posts ) ) ) );
    }

    public function webinarignition_register_post_types() {
        $labels = array(
            'name'                => esc_html__( 'Webinars', 'webinar-ignition' ),
            'singular_name'       => esc_html__( 'Webinar', 'webinar-ignition' ),
            'add_new'             => esc_html__( 'Add New Webinar', 'webinar-ignition' ),
            'add_new_item'        => esc_html__( 'Add New Webinar', 'webinar-ignition' ),
            'edit_item'           => esc_html__( 'Edit Webinar', 'webinar-ignition' ),
            'new_item'            => esc_html__( 'New Webinar', 'webinar-ignition' ),
            'view_item'           => esc_html__( 'View Webinar', 'webinar-ignition' ),
            'search_items'        => esc_html__( 'Search Webinar', 'webinar-ignition' ),
            'exclude_from_search' => true,
            'not_found'           => esc_html__( 'No Webinar found', 'webinar-ignition' ),
            'not_found_in_trash'  => esc_html__( 'No Webinar found in trash', 'webinar-ignition' ),
            'parent_item_colon'   => '',
            'all_items'           => esc_html__( 'WebinarIgnition', 'webinar-ignition' ),
            'menu_name'           => esc_html__( 'WebinarIgnition', 'webinar-ignition' ),
            'attributes'          => esc_html__( 'Webinar Priority', 'webinar-ignition' ),
            'item_published'      => esc_html__( 'Webinar published', 'webinar-ignition' ),
            'item_updated'        => esc_html__( 'Webinar updated', 'webinar-ignition' ),
        );
        $show_in_menu = ( defined( 'WI_WEBINAR_DATA_POST' ) && WI_WEBINAR_DATA_POST ? true : false );
        $args = array(
            'labels'             => $labels,
            'menu_icon'          => 'dashicons-format-video',
            'public'             => false,
            'publicly_queryable' => false,
            'show_ui'            => true,
            'show_in_menu'       => $show_in_menu,
            'query_var'          => true,
            'capability_type'    => 'post',
            'has_archive'        => true,
            'hierarchical'       => false,
            'menu_position'      => 30,
            'rewrite'            => array(
                'slug'       => 'wi_webinar',
                'with_front' => false,
            ),
            'supports'           => array('title', 'page-attributes'),
        );
        register_post_type( 'wi_webinar', $args );
    }

    public function webinarignition_save_option_data_in_post_meta( $option_name = '', $arg2 = null, $arg3 = null ) {
        if ( false === strpos( (string) $option_name, 'webinarignition_campaign_' ) ) {
            return;
        }
        $campaign_id = (int) str_replace( 'webinarignition_campaign_', '', (string) $option_name );
        if ( $campaign_id <= 0 ) {
            return;
        }
        $webinar_post_id = get_option( 'wi_webinar_post_id_' . $campaign_id );
        if ( empty( $webinar_post_id ) || empty( get_post( $webinar_post_id ) ) ) {
            $webinar_post_id = $this->webinarignition_create_post_for_campaign( $campaign_id );
        }
        // added_option: ( name, value ). updated_option: ( name, old_value, value ) — second arg was wrongly used as the new value before.
        $option_value = ( null !== $arg3 ? $arg3 : $arg2 );
        if ( empty( $option_value ) ) {
            $option_value = get_option( $option_name );
        }
        if ( !empty( $option_value ) && is_object( $option_value ) ) {
            // #468 — Derived mirror only. The canonical store is the campaign
            // option above; this loop copies its already-normalized values into
            // `wi_*` post meta. Field-specific sanitize callbacks live in
            // `inc/wi-campaign-meta-registration.php` (`register_post_meta`),
            // so on hardened hosts (WordPress.com / WP VIP) HTML body and
            // multi-line preview fields no longer get silently emptied by the
            // default `wp_filter_nohtml_kses` for unregistered meta. We do not
            // re-sanitize here to avoid a second, divergent code path.
            foreach ( (array) $option_value as $index => $value ) {
                // Gleiche Slash-Symmetrie wie store_pending_texts()/load_approved_texts():
                // update_metadata() wendet wp_unslash() auf den Wert an — ohne wp_slash() hier
                // verlöre jeder Backslash (JSON-\n in custom_registration_pages) den Slash und
                // würde beim Lesen zu einsamen "n"-Zeichen (Fix, Tobias 2026-08-31).
                update_post_meta( $webinar_post_id, 'wi_' . $index, wp_slash( $value ) );
            }
        }
    }

    public function webinarignition_create_post_for_campaign( $campaign_id, $args = array() ) {
        $webinar = WebinarignitionManager::webinarignition_get_webinar_record_by_id( $campaign_id, 'object' );
        $id = $webinar->ID;
        $camtype = $webinar->camtype;
        $page_id = $webinar->postID;
        $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar->ID );
        $title = ( is_object( $webinar_data ) && !empty( $webinar_data->webinarURLName2 ) ? $webinar_data->webinarURLName2 : $webinar->appname );
        $date_created = gmdate( 'Y-m-d', strtotime( $webinar->created ) );
        $total_lp = $webinar->total_lp;
        $total_ty = $webinar->total_ty;
        $total_live = $webinar->total_live;
        $total_replay = $webinar->total_replay;
        // Ein vorhandener Zwilling wird adoptiert, statt einen zweiten anzulegen. Die Option
        // `wi_webinar_post_id_<id>` kann leer sein oder ins Nichts zeigen (Migration, abgebrochener
        // Lauf); der Aufruf von webinarignition_save_option_data_in_post_meta() hat dann bisher bei
        // jedem Speichern einen weiteren verwaisten CPT-Post erzeugt, beide mit demselben `wi_id`
        // (bei Michael gemessen 2026-11-03: 317 und 426 für Kampagne 3, 381 und 427 für Kampagne 4).
        // Ein veröffentlichter Zwilling geht vor: ein alter Entwurf darf den lebenden Raum nicht
        // verdängen.
        $lookup = array(
            'post_type'   => 'wi_webinar',
            'fields'      => 'ids',
            'numberposts' => 1,
            'orderby'     => 'ID',
            'order'       => 'ASC',
            'meta_key'    => 'wi_id',
            'meta_value'  => $id,
        );
        $existing_ids = get_posts( array_merge( $lookup, array(
            'post_status' => 'publish',
        ) ) );
        if ( empty( $existing_ids[0] ) ) {
            $existing_ids = get_posts( array_merge( $lookup, array(
                'post_status' => 'any',
            ) ) );
        }
        if ( !empty( $existing_ids[0] ) ) {
            $post_id = (int) $existing_ids[0];
        } else {
            $post_id = wp_insert_post( array(
                'post_type'    => 'wi_webinar',
                'post_status'  => 'publish',
                'post_content' => 'Enter description here.',
                'post_title'   => $title,
                'date_created' => $date_created,
            ) );
        }
        if ( $post_id && !is_wp_error( $post_id ) ) {
            update_option( 'wi_webinar_post_id_' . $id, $post_id );
            $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar->ID );
            foreach ( (array) $webinar_data as $data_key => $data ) {
                $meta_key = 'wi_' . $data_key;
                // Gleiche Slash-Symmetrie wie oben — wp_slash, damit Backslashes den
                // get_post_meta()-Round-Trip überleben.
                update_post_meta( $post_id, $meta_key, wp_slash( $data ) );
            }
            return $post_id;
        }
    }

    public function webinarignition_update_webinarignition_data( $post_id, $post ) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'webinarignition';
        if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table_name ) ) !== $table_name ) {
            return;
        }
        $webinars = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table_name} WHERE postID = %d", $post_id ) );
        if ( empty( $webinars ) ) {
            return;
        }
        $permalink = get_permalink( $post_id );
        foreach ( $webinars as $webinar ) {
            $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar->ID );
            // #gemessen (Staging 2026-10-17): liegt fuer die Kampagnenzeile keine Option vor
            // (Staging: 3 von 269 Zeilen), liefert der Resolver `false` — der Zugriff auf
            // `->webinar_permalink` warf dann einen Fatal Error auf JEDEM Speichern dieser Seite
            // (der Text war schon geschrieben, die Antwort des Hosts kam nie). Fuer eine Zeile
            // ohne Daten gibt es keinen Permalink zu pflegen: ueberspringen statt sterben.
            if ( !is_object( $webinar_data ) ) {
                continue;
            }
            $permalink_alt = ( property_exists( $webinar_data, 'webinar_permalink' ) ? (string) $webinar_data->webinar_permalink : '' );
            if ( $permalink !== $permalink_alt ) {
                $webinar_data->webinar_permalink = $permalink;
                update_option( 'webinarignition_campaign_' . $webinar->ID, $webinar_data );
                if ( defined( 'WI_WEBINAR_DATA_POST' ) && WI_WEBINAR_DATA_POST ) {
                    $meta_key = 'wi_webinar_permalink';
                    update_post_meta( $post_id, $meta_key, wp_slash( $permalink ) );
                }
            }
        }
        $wpdb->get_results( $wpdb->prepare( "UPDATE {$table_name} SET appname = %s WHERE postID = %d", $post->post_title, $post_id ) );
    }

    public function webinarignition_has_webinars_before_date( $date_before ) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'webinarignition';
        return !empty( $wpdb->get_var( $wpdb->prepare( "SELECT W.ID FROM {$table_name} AS W WHERE STR_TO_DATE(W.created , '%%M %%d, %%Y') <= %s;", $date_before ) ) );
    }

    public function webinarignition_display_registration_num_message() {
    }

    /**
     * Return to user WI dashboard after connect/skip Freemius opt-in
     *
     * @param string $url The url.
     *
     * @return mixed|string
     */
    public static function fs_after_connect_skip_url_cb( $url ) {
        if ( 1 !== absint( get_option( 'webinarignition_activated', 0 ) ) ) {
            $url = add_query_arg( 'page', 'webinarignition-dashboard', admin_url( 'admin.php' ) );
        }
        return $url;
    }

    /**
     * Der Ruecksprung nach dem Verbinden traegt das Merkmal in der Adresse (21.11.2026).
     *
     * WARUM: Freemius leitet nach dem Opt-in selbst um (`admin_init` 10), unser Waechter laeuft
     * erst bei 20. Das Merkmal muss also in der Adresse stehen, die Freemius fuer
     * `after_connect_url` und `after_pending_connect_url` baut; die Landung ist ein neuer
     * Request. Gesetzt wird es nur, solange ein Ruecksprung-Merker offen ist; ohne Merker gibt
     * es nichts zurueckzuspringen.
     *
     * Der Filter laeuft bei Prioritaet 20, weil `fs_after_connect_skip_url_cb` bei 10 die
     * Adresse ganz ersetzt.
     *
     * @param mixed $url Adresse aus dem Freemius-Filter.
     * @return mixed Dieselbe Adresse, mit `wi_optin_home=1` bei offenem Merker.
     */
    public static function wi_optin_home_connect_url_cb( $url ) {
        if ( !function_exists( 'wi_optin_return_surface_read' ) ) {
            return $url;
        }
        if ( null === wi_optin_return_surface_read() ) {
            return $url;
        }
        return add_query_arg( 'wi_optin_home', '1', $url );
    }

    public static function webinarignition_get_plugin_basename() {
        return plugin_basename( WEBINARIGNITION_PLUGIN_FILE );
    }

    public function webinarignition_restrict__auto_plugin_update( $value ) {
        if ( isset( $value[self::$plugin_basename] ) ) {
            unset($value[self::$plugin_basename]);
        }
        return $value;
    }

    public static function print_pre( $data ) {
        // @developer time saving function
        // this is function can be used to display array or object easily in a well readable format
        if ( !defined( 'WI_DEBUG_LOG' ) || !WI_DEBUG_LOG ) {
            return;
        }
        echo "<pre>";
        print_r( $data );
        echo "</pre>";
    }

    public function webinarignition_restrict_plugin_update( $value ) {
        global $pagenow;
        if ( 'update-core.php' !== $pagenow ) {
            return $value;
        }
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
        if ( isset( $value->response[self::$plugin_basename] ) ) {
            unset($value->response[self::$plugin_basename]);
        }
        return $value;
    }

    public function webinarignition_activate_branding() {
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
        if ( isset( $_GET['action'] ) && 'toggle_branding' === sanitize_text_field( wp_unslash( $_GET['action'] ) ) ) {
            update_option( 'webinarignition_branding_copy', 'Webinar powered by WebinarIgnition' );
            if ( get_option( 'webinarignition_show_footer_branding', false ) ) {
                update_option( 'webinarignition_show_footer_branding', false );
            } else {
                update_option( 'webinarignition_show_footer_branding', true );
                $fg_color = get_option( 'webinarignition_footer_text_color', false );
                $bg_color = get_option( 'webinarignition_branding_background_color', false );
                if ( $bg_color == $fg_color ) {
                    update_option( 'webinarignition_footer_text_color', '#ffffff' );
                    update_option( 'webinarignition_branding_background_color', '#000000' );
                }
            }
            if ( !$statusCheck->is_registered ) {
                $reconnect_url = webinarignition_fs()->get_activation_url( array(
                    'nonce'     => wp_create_nonce( webinarignition_fs()->get_unique_affix() . '_reconnect' ),
                    'fs_action' => webinarignition_fs()->get_unique_affix() . '_reconnect',
                ) );
                wp_safe_redirect( $reconnect_url );
                exit;
            } else {
                wp_safe_redirect( admin_url( 'admin.php?page=webinarignition-dashboard' ) );
                exit;
            }
        }
        //end if
    }

    public function check_backup( $data ) {
    }

    public function webinarignition_register_textdomain() {
        add_filter(
            'plugin_locale',
            array($this, 'webinarignition_check_de_locale'),
            10,
            2
        );
    }

    public function webinarignition_check_de_locale( $locale, $domain ) {
        if ( 'webinar-ignition' !== $domain ) {
            return $locale;
        }
        $de_lang_map = array(
            'de_AT' => 'de_DE',
            'de_CH' => 'de_DE',
        );
        if ( isset( $de_lang_map[$locale] ) ) {
            return $de_lang_map[$locale];
        }
        return $locale;
    }

    public function webinarignition_redirect_after_installation() {
        if ( is_user_logged_in() && intval( get_option( 'wi_redirect_after_installation' ) ) === wp_get_current_user()->ID ) {
            delete_option( 'wi_redirect_after_installation' );
            add_option( 'wi_first_install', wp_get_current_user()->ID );
            wp_safe_redirect( get_admin_url() . 'admin.php?page=webinarignition-dashboard' );
            exit;
        }
    }

    public function webinarignition_sign_in_support_staff() {
        $wi_is_console = ( function_exists( 'wi_console_is_request' ) ? wi_console_is_request() : isset( $_GET['console'] ) );
        if ( !$wi_is_console || empty( $_GET['_wi_host_token'] ) && empty( $_GET['_wi_support_token'] ) ) {
            return;
        }
        // The console address names the campaign, so url_to_postid() is no longer
        // the only way in — it returns 0 for /wi-console/<id>/.
        $webinar_id = ( function_exists( 'wi_console_resolve_request' ) ? (int) wi_console_resolve_request() : 0 );
        if ( $webinar_id < 1 ) {
            $request_uri = ( isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '' );
            $postID = url_to_postid( $request_uri );
            if ( empty( $postID ) ) {
                return;
            }
            $webinar_id = absint( get_post_meta( $postID, 'webinarignitionx_meta_box_select', true ) );
            // Check if webinar page
        }
        if ( empty( $webinar_id ) ) {
            return;
        }
        $webinar_data = get_option( 'webinarignition_campaign_' . $webinar_id );
        if ( empty( $webinar_data ) ) {
            return;
        }
        if ( !empty( $_GET['_wi_support_token'] ) ) {
            if ( !WebinarignitionManager::webinarignition_is_support_enabled( $webinar_data ) || empty( $webinar_data->support_staff_count ) ) {
                return;
            }
            $wtlwp_token = sanitize_key( $_GET['_wi_support_token'] );
            // Input var okay.
            $user_query = new WP_User_Query(array(
                'meta_key'   => '_wi_support_token',
                'meta_value' => $wtlwp_token,
            ));
        }
        if ( !empty( $_GET['_wi_host_token'] ) ) {
            if ( !WebinarignitionManager::webinarignition_is_support_enabled( $webinar_data, 'host' ) || empty( $webinar_data->host_member_count ) ) {
                return;
            }
            $wtlwp_token = sanitize_key( $_GET['_wi_host_token'] );
            // Input var okay.
            $user_query = new WP_User_Query(array(
                'meta_key'   => '_wi_host_token',
                'meta_value' => $wtlwp_token,
            ));
        }
        if ( empty( $user_query ) ) {
            return;
        }
        $users = $user_query->get_results();
        if ( empty( $users ) ) {
            return;
        }
        $support_link = ( function_exists( 'wi_get_console_url' ) ? wi_get_console_url( $webinar_data ) : $webinar_data->webinar_permalink . '?console' );
        wp_safe_redirect( $support_link );
        exit;
    }

    /**
     * @param int    $id The lead id.
     * @param string $table The table name.
     * TODO - Move it to another place later.
     */
    public function webinarignition_lead_created( $id, $table ) {
    }

    /**
     * What type of request is this?
     *
     * @param  string $type admin, ajax, cron or frontend.
     * @return bool
     */
    private function webinarignition_is_request( $type ) {
        switch ( $type ) {
            case 'admin':
                return is_admin();
            case 'ajax':
                return defined( 'DOING_AJAX' );
            case 'cron':
                return defined( 'DOING_CRON' );
            case 'frontend':
                return !is_admin() && !defined( 'DOING_CRON' );
        }
    }

    /**
     * Whether the AI/agent stack (kernel, REST/MCP surface, generator, chat, launch kit)
     * must be loaded on this request.
     *
     * The participant journey (registration / room / replay / thank-you) rendered for an
     * anonymous visitor does not use any of it — only the ~2.4 MB of includes it costs.
     * It stays loaded for admin, AJAX, cron, WP-CLI, logged-in hosts (frontend edit agent)
     * and — via the `rest_api_init` fallback — for REST/MCP requests, whose route matching
     * happens after `init`, so `REST_REQUEST` is not defined yet when `includes()` runs.
     *
     * @return bool
     */
    protected static function should_load_agent_stack() {
        if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || is_user_logged_in() ) {
            return true;
        }
        if ( defined( 'WP_CLI' ) && WP_CLI ) {
            return true;
        }
        if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
            return true;
        }
        // Two anonymous, non-REST surfaces the agent stack also serves, detected by path at
        // init (their hooks fire later on parse_request / template_redirect):
        //   - OAuth .well-known discovery (RFC 8414/9728) for MCP clients
        //   - /llms.txt for AI crawlers
        $uri = ( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '' );
        if ( is_string( $uri ) && '' !== $uri ) {
            if ( false !== stripos( $uri, '.well-known/oauth-' ) ) {
                return true;
            }
            $path = (string) wp_parse_url( $uri, PHP_URL_PATH );
            if ( preg_match( '#/llms\\.txt$#', $path ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Load the AI/agent stack once per request (idempotent).
     */
    protected function includes_agent_stack() {
        if ( self::$agent_stack_loaded ) {
            return;
        }
        self::$agent_stack_loaded = true;
        // P122: checkout-link knowledge (provider table, iframe probe, prefill gate). Loaded
        // before the kernel because the kernel's commerce CTA writer asks it what a checkout
        // link can actually do instead of assuming it.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-agent-checkout-links.php' );
        // Phase 1 (Tobias 2026-08-31): die EINE Quelle fuer das Facts-Vokabular. Muss VOR
        // wi-agent-structures.php / wi-capability-kernel.php / wi-agent-rest.php geladen sein,
        // weil deren Allowlists und die Synonym-Map die Namen/Arg-Zuordnungen hieraus ableiten.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-agent-facts.php' );
        // P102 Capability Kernel (#A1118): load the kernel + inclusive tokens
        // BEFORE the AI generator so the wizard can act as a kernel client and
        // reserve inclusive AI tokens before any billable provider call.
        // E-016 (2026-07-29): wi-agent-structures.php defines wi_agent_snapshot_slice() /
        // wi_agent_structure_group_ids() + the clarify-questions helpers the kernel below and
        // inc/wi-ai-genrator/wi-ai-generator.php already call behind function_exists() guards
        // (see the #A1232 header comment there). The file was never require/include'd anywhere,
        // so every guard silently fell through to "no context" / "skip". Load it right before the
        // kernel it serves, same load-order group as the other agent includes below.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-agent-structures.php' );
        // #HC-Import (2026-09-17): the 301 registry the kernel tool writes and the frontend
        // template_redirect hook serves. Loaded in BOTH the agent stack (so the kernel tool can
        // register/clear entries) and on the frontend (so the redirect is actually served) — one
        // source of truth (§19). Loaded before the kernel it serves.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-hc-import-redirects.php' );
        // Edit-Lock (Ziel D): dirty-based conflict protection between wp-admin and MCP/kernel.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-edit-lock.php' );
        // Full Gutenberg access to the registration page (read/edit blocks via chat, Tobias 2026-08-31).
        // Loaded before the kernel so the kernel's wi_reg_page_* / wi_media_search tools can use it.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-gutenberg-access.php' );
        // #G1 (Tobias 2026-11-07): the reference book for block work. The block writer may never
        // invent a class or an attribute, so the presets of this theme (palette, font sizes, spacing,
        // widths), the attribute schema of the block types and the abilities of the page's editor are
        // read from the site itself. Read-only, one payload per page, cached for an hour.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-gutenberg-presets.php' );
        // #G2 (Tobias 2026-11-07): the atomic plan writer behind wi_reg_page_layout. It applies
        // every operation to a copy of the block tree, validates attributes against the block type
        // schema, writes the page once and proves the write with a read-back.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-gutenberg-layout.php' );
        // #G4 (Tobias 2026-11-07): the structural half of the writer (insert, delete, move,
        // duplicate, wrap). It builds new blocks from a small explicit table of the shapes
        // WordPress saves and resyncs only the containers a change really touched.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-gutenberg-layout-structure.php' );
        // #Transform (Tobias 2026-11-08): a text block changes its type (paragraph, heading,
        // quote) and keeps its inline content, its alignment and its anchor. The one operation
        // neither we nor the compared plugins had as a real type change.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-gutenberg-layout-transform.php' );
        // #Editor-Abilities (Tobias 2026-11-07): the third door. A page whose layout belongs to
        // Elementor, Divi, Thrive, Oxygen, Beaver Builder, OptimizePress or WPBakery keeps its
        // content outside post_content, so the block tools above cannot reach it. This file names
        // that editor and lists/guards the abilities it registers in the WordPress Abilities API.
        // Loaded before the kernel, whose wi_list_abilities / wi_apply_ability tools call it.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-editor-abilities.php' );
        // #tier2-fields (2026-09-12): the displayed Tier-2 editor fields (Replay, Q&A, opt-in
        // button, redirect/latecomer, tracking tags, thank-you URL/lead transfer, notifications)
        // as ONE registry + reader/writer. Loaded before the kernel, which declares the args and
        // wires the apply/read-back.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-tier2-settings.php' );
        // #tier3-fields (2026-09-12): the remaining DISPLAYED tab6/tab8 fields (Live Console,
        // WP integration/asset guard, protected access, hosts/support). Same registry pattern;
        // the access/script/member fields are confirm-gated through wi_update_advanced_settings.
        // Loaded before the kernel, which declares the args and wires the apply/read-back.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-tier3-settings.php' );
        // #wi_sc_colors (Tobias 2026-11-08): surface and text colour of a registration block are
        // shortcode attributes (background_color / contrast_color). This file holds the WCAG check
        // and the one write path; the kernel registers the tool right after it.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-sc-paint.php' );
        // Meeting button (Tobias 2026-11-08): the label, the prepared question and the URL that
        // opens the built-in chat with it. Loaded before the kernel because both the settings
        // registry and the agent prompt name the same defaults.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-meeting-help.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-capability-kernel.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-host-task-bar.php' );
        // Host-only Hinweis "Bildschirm teilen" im Live-Raum (Daily und 100ms): der Weg zum
        // Teilen-Knopf des Anbieters plus ehrliche Antwort, wenn das Geraet es nicht kann.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-live-screen-share-hint.php' );
        // Browser-Hinweis fuer den Gastgeber (Tobias 2026-11-10): Spracheingabe, Wort-Mitlauf im
        // Teleprompter und Ton beim Bildschirm-Teilen gibt es nur in Chrome und Edge. Eine
        // Erkennung, zwei Orte: Pre-Flight im wp-admin und der Kasten im Live-Raum.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-browser-hint.php' );
        // One shared z-index scale for all WI host overlays (hint, icons, mini agent, task strip).
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-host-overlay-z.php' );
        // P136 W3-W6: the host-only floating edit prompt on WI participant surfaces. Loaded
        // right after wi-host-task-bar.php because it reuses the same campaign-resolution +
        // host gate; it only enqueues and renders, the REST calls happen at request time.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-frontend-edit-agent.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-inclusive-tokens.php' );
        // Bau-Quittung + wi_degrade(): die eine Rueckfall-Tuer. Muss VOR dem Generator
        // und vor dem Node-Client geladen sein, weil beide sie aufrufen (P1b).
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-build-receipt.php' );
        // Anrede du/Sie aus Material + WP-Sprache ableiten (Tobias 2026-08-29).
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-text-address-form.php' );
        // Selbsttest fuer die vier Dinge, die still kaputtgingen (P10). Laedt nur
        // Funktionen, laeuft nie von selbst: `wp eval 'echo wi_agent_selftest_report();'`.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-agent-selftest.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-ai-model-route.php' );
        // Opt-in-Rate (Tobias 2026-11-09): die zwei Momente der Verbinden- und Lizenz-Karte
        // (gesehen, erledigt) in einem Ereignis. Vor wi-ai-relay-auth.php, weil dessen
        // wi_ai_relay_gate_clear_if_connected() das "erledigt" quittiert.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-agent-optin-funnel.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-ai-relay-auth.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-ai-node-client.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-ai-genrator/wi-ai-generator.php' );
        // Agent REST surface + admin page (#A1119), MCP manifest (#A1121).
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-agent-rest.php' );
        // EIN Fluss fuer alle Tueren (Tobias 2026-11-28): wi/v1/flow und wi/v1/flow/resume.
        // Reicht an den Relay durch und rechnet nichts nach; braucht den Node-Client oben.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-flow-rest.php' );
        // Standalone agent rail (Dashboard-Onboarding Paket 2): quiet support column on the
        // full-screen agent page. Nach wi-agent-rest.php, weil es dessen wi_agent_is_admin_screen()
        // / wi_agent_is_embed() benutzt; rendert nur in admin_footer und nur standalone.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-agent-rail.php' );
        // Gentle-pause gate reads wi_agent_turn_log_* from wi-agent-rest.php above; load it
        // before wi-agent-chat.php calls wi_ai_gentle_pause_check() during a chat turn.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-ai-gentle-pause.php' );
        // Relative day/hour words ("nächsten Dienstag", "in zwei Stunden") to ONE exact date
        // (Tobias 2026-11-22). Loaded before wi-agent-chat.php, which asks it every turn.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-relative-time.php' );
        // Link-Register (Stueck 3, 2026-11-21): EINE Stelle baut die Adressen, die der Chat
        // anbietet. Vor wi-agent-chat.php geladen, weil der Turn-Pfad dort die Ziele in Links
        // verwandelt; kein Modell baut je eine URL.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-agent-links.php' );
        // Uebergabe-Schluessel (Stueck 4, 2026-11-21): ein kurzlebiger, einmal einloesbarer
        // Schluessel traegt die letzte Antwort ins Studio. Eigene REST-Route, eigener Transient.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-agent-task.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-agent-chat.php' );
        // Versions-Hinweis (Tobias 2026-10-15): EINE Entscheidung fuer alle Tueren — sagt dem
        // Agenten, wenn eine Funktion eine neuere Plugin-Fassung braucht, und trennt den
        // Lizenz-Sonderfall (Premium-Code ohne aktive Lizenz). Nach wi-agent-chat.php, weil
        // beide Oberflaechen (Mini + Backend) sich hier anhaengen.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-agent-version-notice.php' );
        // P4 v4.0: der Stand von der oeffentlichen Einladungstexte-Seite kommt hier an.
        // Nach wi-agent-rest.php, weil es sich an dessen Skript-Handle 'wi-agent-admin' haengt.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-agent-handoff.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-mcp-adapter.php' );
        // P178 P1: the same kernel tools, declared to the WordPress Abilities API (Core 6.9+)
        // so the canonical WordPress/mcp-adapter can offer them to any AI client. No-op on
        // older cores. The wi/v1/agent/mcp route above stays exactly as it is.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-abilities.php' );
        // P1a: this site as its own OAuth 2.1 authorization server, plus the MCP
        // endpoint that trusts its tokens (wi-mcp/v1). Store first, then the
        // server that reads it, then the MCP endpoint that authenticates through
        // it. The 2024-11-05 route above is untouched and stays off by default.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-oauth-server.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-mcp-server.php' );
        // Outbound channel (2026-09-13): for sites a bot wall keeps us from reaching, the site
        // polls us instead. Loaded after wi-mcp-server.php because it executes commands through
        // wi_mcp_server_dispatch() — the same handler, second transport.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-mcp-outbound.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-agent-kernel-macros.php' );
        // P6 v4.0: die Einladungsserie, das Teleprompter-Skript und die Konsole dafuer. Haengt am
        // Haken `wi_capability_invoked`, den der Kern oben ohnehin feuert — nach dem Kern geladen,
        // damit der Haken beim ersten Bau schon steht.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-agent-launch-kit.php' );
        // F1-F4 (THEMA-wi-einladungstexte-speichern-verbessern): der dauerhafte Speicherort je
        // Webinar je Kanal fuer die abgesegneten Einladungstexte. Nach dem Launch-Kit geladen,
        // weil es dessen Schreibmuster (wi_launch_kit_write_campaign_field) mitbenutzt.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-invite-texts.php' );
        // A1 bis A3 (05.12.2026): die Einladungs-Mailstrecke. Der Textweg im Relay schreibt die
        // Mails, dieses Werkzeug liest sie und legt sie an zwei Stellen ab (Turn + Kampagne).
        // Nach dem Launch-Kit geladen, weil es dessen Schreibmuster mitbenutzt.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-mail-series.php' );
        // THEMA-wi-approved-texts (Tobias 2026-10-05): der dauerhafte Besitz der FERTIGEN,
        // ABGESEGNETEN Texte je Kampagne (`wi_approved_texts_json`) — Nachbar des
        // Einladungs-Speichers, gleiches Schreibmuster. Nach wi-invite-texts geladen, weil es
        // wi_invite_texts_get() fuer den Einladungs-Verweis mitliest.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-approved-texts.php' );
        // #A2170: die Mailtexte einer KI-Kampagne entstehen nach dem Anlegen im Hintergrund,
        // damit der Gastgeber seine Anmeldeseite sofort bekommt statt nach zehn Minuten einen
        // Abbruch. Nach dem Einladungs-Kit geladen, weil es dessen Schreibmuster mitbenutzt.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-ai-texts-async.php' );
        // #A-async (2026-09-06): die Lang-Text-Generierung des Agenten als Action-Scheduler-Long-Job
        // (eine LLM-Phase pro Request + Selbst-Antrieb ueber Poll-Anfragen), damit komplette
        // KI-Builds auch auf 60-s-Hosts (Byethost) durchlaufen. Nach dem Kernel und dem Generator
        // geladen, die es beide benutzt; die AS-Haken registriert es selbst.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-ai-build-async.php' );
        // P121 P1 (#A1280): the way back — per-user reveal for hidden settings.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-settings-reveal.php' );
    }

    /**
     * Lazy-load the AI/agent stack on REST/MCP requests.
     *
     * `REST_REQUEST` is defined only after `init` (in `rest_api_loaded`), so the gate in
     * `should_load_agent_stack()` cannot see it when `includes()` runs. This hook fires at the
     * very start of `rest_api_init`, before any route is matched, so the agent REST/MCP routes
     * are registered in time. Anonymous AJAX/admin/cron/logged-in requests already loaded the
     * stack through the normal gate and hit the idempotency check inside includes_agent_stack().
     */
    public function wi_maybe_load_agent_stack_on_rest() {
        $this->includes_agent_stack();
    }

    /**
     * Lazy-load the embedded WI prompter (inc/wi-prompter/wi-prompter.php).
     *
     * The file registers the [wi_prompter] shortcode, the public wp_ajax_wi_prompter_*
     * endpoints and the prompter REST routes. It is only meaningful where it is used:
     *   - REST requests: the prompter's routes are registered on rest_api_init, so the
     *     file must be in place before that hook runs (REST_REQUEST is defined only
     *     after init, which is why includes() could not see it).
     *   - a singular page/post whose content embeds [wi_prompter].
     *   - the content actually rendered — via the lazy stub shortcode
     *     (wi_prompter_lazy_shortcode()), which also catches reusable blocks / widgets /
     *     builders / FSE template parts where the queried post_content has no shortcode.
     * Anonymous participant pages (registration / room / replay / thank-you) never use
     * it, so it stays out of their request entirely.
     *
     * Hooked on rest_api_init (priority 1) and template_redirect (priority 0); the
     * render path is served by the stub shortcode. The function_exists() guard mirrors
     * includes(): when the legacy standalone wi-prompter plugin is active, its functions
     * already exist and nothing loads. The static flag makes the load once-per-request.
     *
     * @return void
     */
    public function wi_maybe_load_wi_prompter() {
        if ( self::$wi_prompter_loaded || function_exists( 'wi_prompter_shortcode' ) ) {
            return;
        }
        $needed = defined( 'REST_REQUEST' ) && REST_REQUEST;
        // Main query is available on template_redirect (is_singular()/get_queried_object());
        // it is NOT available in includes() (init, priority 1).
        //
        // Deliberately NOT has_shortcode(): that helper matches the content against the
        // REGISTERED shortcodes (it returns false unless shortcode_exists( $tag )), so it
        // is false exactly when the prompter is not loaded yet — the chicken-and-egg this
        // lazy load is about. Measured on staging page 6263: the content holds
        // "[wi_prompter]" and CLI has_shortcode() (file loaded) said true, while at
        // template_redirect (file not loaded) it said false, so the shortcode rendered as
        // literal text. A plain content match is the test that actually works here.
        if ( !$needed && is_singular() ) {
            $queried = get_queried_object();
            if ( $queried instanceof WP_Post ) {
                $needed = (bool) preg_match( '/\\[wi_prompter[\\s\\/\\]]/', (string) $queried->post_content );
            }
        }
        if ( $needed ) {
            $this->wi_load_wi_prompter();
        }
    }

    /**
     * Lazy [wi_prompter] placeholder handler (anonymous frontend requests).
     *
     * F1 fix: instead of the 809 KB file we register this tiny stub. It loads the real
     * file only when the shortcode actually renders, then delegates to
     * wi_prompter_shortcode() — the output is byte-for-byte the same.
     *
     * Why a stub and not a the_content filter (F1 was first built that way and measured):
     * a the_content callback does NOT see the prompter in a reusable block. Core resolves
     * `<!-- wp:block {"ref":N} /-->` inside do_blocks (priority 9), and the inner
     * core/shortcode block calls do_shortcode() directly — that content never passes
     * through the_content. The same is true for widget_block widgets and builder widgets.
     * Measured on staging: with the the_content filter (even at -99999) a page embedding
     * [wi_prompter] via a reusable block rendered the literal "[wi_prompter]"
     * (wi-prompter-wrap = 0). EVERY storage form — direct post_content, reusable block,
     * widget_block, builder meta, FSE template part — resolves through do_shortcode(),
     * which only calls a tag that is registered; therefore the stub is the one place that
     * covers all of them.
     *
     * @param array|string $atts Shortcode attributes (forwarded unchanged).
     * @return string Rendered prompter, or '' if the file is unavailable.
     */
    public function wi_prompter_lazy_shortcode( $atts = array() ) {
        if ( !function_exists( 'wi_prompter_shortcode' ) ) {
            $this->wi_load_wi_prompter();
        }
        if ( function_exists( 'wi_prompter_shortcode' ) ) {
            return wi_prompter_shortcode( ( is_array( $atts ) ? $atts : array() ) );
        }
        return '';
    }

    /**
     * Require inc/wi-prompter/wi-prompter.php once, for real.
     *
     * Sets the static flag ONLY after a successful require (wi_safe_require_once()
     * returns false for a missing/unreadable/failing file), so a later trigger can try
     * again instead of leaving the prompter permanently unloaded.
     *
     * @return bool True when the prompter is loaded (or already available after this call).
     */
    protected function wi_load_wi_prompter() {
        if ( self::$wi_prompter_loaded || function_exists( 'wi_prompter_shortcode' ) ) {
            return true;
        }
        if ( wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-prompter/wi-prompter.php' ) ) {
            self::$wi_prompter_loaded = true;
            return true;
        }
        return false;
    }

    /**
     * Include required core files used in admin and on the frontend.
     */
    public function includes() {
        $wi_autoload = WEBINARIGNITION_PATH . 'vendor/autoload.php';
        if ( file_exists( $wi_autoload ) ) {
            include_once $wi_autoload;
        } elseif ( is_admin() && function_exists( 'add_action' ) ) {
            // Vendor missing (partial upload / failed update): admin notice, no fatal.
            add_action( 'admin_notices', function () {
                if ( !current_user_can( 'manage_options' ) ) {
                    return;
                }
                echo '<div class="notice notice-error"><p><strong>WebinarIgnition:</strong> vendor/autoload.php missing. Composer dependencies are not loaded — re-upload the plugin ZIP.</p></div>';
            } );
        }
        // Always-loaded: strips leftover AI landing-page tokens from the_content/the_excerpt
        // on anonymous participant pages. Lives outside the lazy AI/agent stack on purpose.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-ai-lp-token-strip.php' );
        // Always-loaded (#salutation, 2026-09-30): the documented salutation mapping
        // (Herr/Frau · Mr/Ms) that fills {SALUTATION_CODE} in an offer URL. It is needed on
        // ANONYMOUS participant requests (the live room delivers the offer), where the agent
        // stack is deliberately not loaded — so it cannot live in there. Deliberately tiny.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-checkout-salutation.php' );
        // Spracheingabe (Plan ~/.opencode/plan/spracheingabe.md, S3): ein Modul fuer Kontext und
        // Faehigkeiten plus die sieben Saetze je Ursache. Beide Flaechen des Hinweises und die
        // vier Diktat-Menues lesen denselben Stand, statt ihn je Datei zu erraten.
        //
        // Hier und NICHT im Agenten-Stack: die Raum-Konsole und die oeffentliche Prompter-Seite
        // laufen fuer anonyme Besucher, dort wird der Agenten-Stack absichtlich nicht geladen.
        // Am 21.11. gemessen: mit dem Require im Stack fehlte window.wiVoice auf beiden Seiten,
        // die Sperre vor dem Klick fiel damit still aus.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-voice-input.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/class-wi-asset-gate.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-save-dispatcher.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/class-wi-save-scanner.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/class-wi-asset-rest.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-asset-guard.php' );
        if ( class_exists( 'WI_Asset_Gate' ) ) {
            WI_Asset_Gate::init();
        }
        if ( class_exists( 'WI_Asset_Guard' ) ) {
            WI_Asset_Guard::init();
        }
        if ( class_exists( 'WI_Save_Dispatcher' ) ) {
            WI_Save_Dispatcher::init();
        }
        if ( class_exists( 'WI_Save_Scanner' ) ) {
            WI_Save_Scanner::init();
        }
        if ( class_exists( 'WI_Asset_Rest' ) ) {
            WI_Asset_Rest::init();
        }
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/class-webinar-user-role-manager.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/class-assets-manager.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-builder-context.php' );
        // Editor-Schutz (Tobias 2026-11-11): einen Page Builder nicht still abschalten, solange
        // Webinar-Seiten ihren Shortcode in seinen Daten tragen. Nur lesend; die Riegel-Funktion
        // prüft selbst, ob sie auf der Plugin-Liste im Admin läuft. Immer geladen, damit sie auch
        // von wp-cli (Tests, Messungen) aufrufbar ist.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-builder-deactivation-guard.php' );
        // Shortcode asset guard: styles of a shortcode rendered in the body (page builders) still
        // arrive, either early via page-content detection or printed at the footer.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-shortcode-assets.php' );
        // One read-only resolver for "who renders this WI page" (Stufe 1: bundles existing decisions).
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-page-render-plan.php' );
        // Console address + router. Loaded in admin too: tab1/tab2 build console links.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-console-routing.php' );
        // Admin editors + Oxygen 6 / Breakdance frontend builder shell (?oxygen=builder&id=).
        $wi_load_builder_panel = is_admin();
        if ( !$wi_load_builder_panel && isset( $_GET['oxygen'] ) && 'builder' === sanitize_text_field( wp_unslash( (string) $_GET['oxygen'] ) ) ) {
            $wi_load_builder_panel = true;
        }
        if ( !$wi_load_builder_panel && isset( $_GET['breakdance'] ) && 'builder' === sanitize_text_field( wp_unslash( (string) $_GET['breakdance'] ) ) ) {
            $wi_load_builder_panel = true;
        }
        if ( !$wi_load_builder_panel && isset( $_GET['ct_builder'] ) && 'true' === sanitize_text_field( wp_unslash( (string) $_GET['ct_builder'] ) ) ) {
            $wi_load_builder_panel = true;
        }
        if ( $wi_load_builder_panel ) {
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-builder-panel.php' );
        }
        // Die Plan-Tabelle zuerst — sie ist die eine Wahrheit, aus der jedes Lizenz-Tor liest.
        wi_safe_require_once( wi_premium_path( 'inc/wi-plan-matrix.php' ) );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-plan-upgrade.php' );
        include_once WEBINARIGNITION_PATH . 'inc/class-webinar-ignition-helper.php';
        // Wer das Webinar-Grid hat, bekommt den Code. Wer es nicht hat, bekommt stattdessen im
        // Menue die Upgrade-Seite (inc/menu.php) — die beiden Stellen sind das Gegenstueck
        // zueinander, nicht zwei Meinungen ueber dasselbe. Genau EINE Spalte entscheidet:
        // wi_plan_matrix(), 'grid'. Vorher stand hier ein Ausdruck, der einen einzigen Plan
        // beim Namen ausschloss; welche Plaene es dadurch bekamen, konnte niemand ablesen.
        if ( function_exists( 'wi_plan_is_paid' ) && function_exists( 'wi_plan_can' ) && wi_plan_is_paid() && wi_plan_can( 'grid' ) ) {
            include_once WEBINARIGNITION_PATH . 'vendor/webinarignitiongrid/webinarignition-grid.php';
        }
        include_once WEBINARIGNITION_PATH . 'inc/wi-registration-content-decode.php';
        // E-033: shared capability gate for admin-only AJAX handlers. Loaded here
        // so every callback file can ask it; the handlers only call it at request
        // time, long after this bootstrap.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-ajax-guard.php' );
        // AI/agent stack (~2.4 MB of includes: kernel, REST/MCP, generator, chat, launch kit).
        // Participant pages served to anonymous visitors never use it, so it lazy-loads only
        // on admin/AJAX/cron/WP-CLI/logged-in requests (see should_load_agent_stack()) and on
        // REST requests via the rest_api_init fallback (wi_maybe_load_agent_stack_on_rest).
        if ( self::should_load_agent_stack() ) {
            $this->includes_agent_stack();
        }
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-export-gate.php' );
        wi_safe_require_once( wi_premium_path( 'inc/wi-100ms-license-gate.php' ) );
        wi_safe_require_once( wi_premium_path( 'inc/wi-live-watch-limits.php' ) );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-free-language-limit.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-embed-language-streams.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-youtube-streams.php' );
        $wi_hms_streaming_premium = wi_premium_path( 'inc/wi-100ms-streaming__premium_only.php' );
        if ( is_readable( $wi_hms_streaming_premium ) ) {
            wi_safe_require_once( $wi_hms_streaming_premium );
        } else {
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-100ms-streaming-stub.php' );
        }
        $wi_daily_streaming_premium = wi_premium_path( 'inc/wi-daily-streaming__premium_only.php' );
        if ( is_readable( $wi_daily_streaming_premium ) ) {
            wi_safe_require_once( $wi_daily_streaming_premium );
        } else {
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-daily-streaming-stub.php' );
        }
        include_once WEBINARIGNITION_PATH . 'inc/wi-formatting-functions.php';
        include_once WEBINARIGNITION_PATH . 'inc/WebinarIgnition_Logs.php';
        include_once WEBINARIGNITION_PATH . 'inc/wi-admin-functions.php';
        // #EWEBHOOK (2026-07-30, site-down fix, out of this task's own scope but blocking every
        // request): extra_functions.php used to load far below, AFTER class.WebinarignitionManager.php
        // and migrations.php — both of which call webinarignition_array_to_object() (defined in
        // extra_functions.php) during THIS SAME includes() pass. On every request that reached
        // migrations.php before extra_functions.php had loaded, that was a fatal "Call to undefined
        // function webinarignition_array_to_object()" — the whole site down. Moved the one
        // definition-only include earlier so the function exists before anything calls it; the
        // later `include_once` further down (now a no-op, PHP dedupes `include_once`) is left in
        // place rather than removed, to keep this a one-line fix.
        include_once WEBINARIGNITION_PATH . 'inc/Functions/extra_functions.php';
        include_once WEBINARIGNITION_PATH . 'inc/class.WebinarignitionManager.php';
        include_once WEBINARIGNITION_PATH . 'inc/class.WebinarignitionEmailManager.php';
        // #A1136: Join/TY URL builders must exist in admin-ajax / AS mail (not frontend-only).
        include_once WEBINARIGNITION_PATH . 'inc/wi-participant-url-builders.php';
        include_once WEBINARIGNITION_PATH . 'inc/wi-participant-urls.php';
        // Page-mode helpers (must load before migrations so wi_auto_classify_registration_pages is available).
        include_once WEBINARIGNITION_PATH . 'inc/wi-page-mode-admin.php';
        include_once WEBINARIGNITION_PATH . 'inc/wi-ai-publish-path.php';
        // #468 — Register `wi_*` campaign post meta with field-aware sanitize
        // callbacks so HTML body / preview fields survive hardened-host
        // nohtml_kses on the option->meta mirror.
        include_once WEBINARIGNITION_PATH . 'inc/wi-campaign-meta-registration.php';
        // #wi_set_registration_fields (2026-10-08): the registration form-field type map +
        // the hidden-slot truth, shared by the kernel tool and the renderer.
        include_once WEBINARIGNITION_PATH . 'inc/wi-registration-fields.php';
        // Canonical schema registry (before legacy migrations).
        include_once WEBINARIGNITION_PATH . 'inc/wi-schema-registry.php';
        include_once WEBINARIGNITION_PATH . 'inc/wi-schema-apply.php';
        // migrations
        include_once WEBINARIGNITION_PATH . 'inc/migrations.php';
        $wi_mail_bounce = WEBINARIGNITION_PATH . 'inc/wi-mail-bounce.php';
        if ( is_readable( $wi_mail_bounce ) ) {
            include_once $wi_mail_bounce;
        }
        $wi_mail_suremail_bounce = WEBINARIGNITION_PATH . 'inc/wi-mail-suremail-bounce.php';
        if ( is_readable( $wi_mail_suremail_bounce ) ) {
            include_once $wi_mail_suremail_bounce;
        }
        $wi_mail_gh_bounce = WEBINARIGNITION_PATH . 'inc/wi-mail-groundhogg-bounce.php';
        if ( is_readable( $wi_mail_gh_bounce ) ) {
            include_once $wi_mail_gh_bounce;
        }
        $wi_mail_notif_sched = WEBINARIGNITION_PATH . 'inc/wi-mail-notification-schedule.php';
        if ( is_readable( $wi_mail_notif_sched ) ) {
            include_once $wi_mail_notif_sched;
        }
        $wi_notif_registry = WEBINARIGNITION_PATH . 'inc/wi-notification-registry.php';
        if ( is_readable( $wi_notif_registry ) ) {
            include_once $wi_notif_registry;
        }
        $wi_draft_mail = WEBINARIGNITION_PATH . 'inc/wi-draft-mail.php';
        if ( is_readable( $wi_draft_mail ) ) {
            include_once $wi_draft_mail;
        }
        $wi_mail_send_helper = WEBINARIGNITION_PATH . 'inc/wi-mail-send-helper.php';
        if ( is_readable( $wi_mail_send_helper ) ) {
            include_once $wi_mail_send_helper;
        }
        $wi_mail_health = WEBINARIGNITION_PATH . 'inc/wi-mail-health.php';
        if ( is_readable( $wi_mail_health ) ) {
            include_once $wi_mail_health;
        }
        include_once WEBINARIGNITION_PATH . 'inc/wi-mail-batch-scheduler.php';
        $wi_notif_eg_dispatch = WEBINARIGNITION_PATH . 'inc/wi-notif-eg-dispatch.php';
        if ( is_readable( $wi_notif_eg_dispatch ) ) {
            include_once $wi_notif_eg_dispatch;
        }
        include_once WEBINARIGNITION_PATH . 'inc/wi-live-notif-retrigger.php';
        $wi_mail_cron_status = WEBINARIGNITION_PATH . 'inc/wi-mail-cron-status.php';
        if ( is_readable( $wi_mail_cron_status ) ) {
            include_once $wi_mail_cron_status;
        }
        include_once WEBINARIGNITION_PATH . 'inc/wi-mail-tester-api.php';
        // A046: backfill webinar_event_start_gmt for existing live campaigns
        include_once WEBINARIGNITION_PATH . 'inc/wi-migration-backfill-gmt.php';
        // leads
        include_once WEBINARIGNITION_PATH . 'inc/class.WebinarignitionLeadsManager.php';
        // updates
        include_once WEBINARIGNITION_PATH . 'inc/class.WebinarignitionUpdates.php';
        // Ajax
        include_once wi_premium_path( 'inc/class.WebinarignitionAjax.php' );
        // Ajax
        include_once WEBINARIGNITION_PATH . 'inc/class.WebinarignitionQA.php';
        // Ajax
        include_once WEBINARIGNITION_PATH . 'inc/class.WebinarignitionPowerups.php';
        include_once WEBINARIGNITION_PATH . 'inc/class.WebinarignitionPowerupsShortcodes.php';
        // Third party plugins integration
        include_once WEBINARIGNITION_PATH . 'inc/class.WebinarignitionIntegration.php';
        // Functions
        include_once WEBINARIGNITION_PATH . 'inc/Functions/DateTimeFunctions.php';
        include_once WEBINARIGNITION_PATH . 'inc/Functions/WebinarFunctions.php';
        include_once WEBINARIGNITION_PATH . 'inc/wi-campaign-health.php';
        // #Liste-Index (Tobias 2026-11-10): kompakter Index ueber alle Kampagnen. Die
        // Webinar-Liste zaehlt, sortiert und schneidet daraus, statt bei jedem Seitenaufbau
        // alle Kampagnen zu laden. Muss vor callback2.php stehen, weil der Speicher- und der
        // Loeschpfad dort den Index leeren.
        include_once WEBINARIGNITION_PATH . 'inc/wi-campaign-index.php';
        // #Startet-in und Status (Tobias 2026-11-12): ein Zustand fuer Karte, Registrierungsseite
        // und Raum (countdown, live, replay, too_late, closed). Die Texte liegen hier in inc/,
        // weil der POT-Lauf vendor/ nicht liest.
        include_once WEBINARIGNITION_PATH . 'inc/wi-campaign-state.php';
        // #Seiten-Pruefer (Tobias 2026-10-29): welche Seiten und Menue-Links gehoeren zu einer
        // Kampagne, und welche gehoeren zu einer ueberholten. Lesen, nie schreiben.
        include_once WEBINARIGNITION_PATH . 'inc/wi-page-audit.php';
        // #Import-Handover (Tobias 2026-10-29): sichtbarer Zustand "uebernommen" + die eine Stelle,
        // die entscheidet, ob so eine Kampagne wieder veroeffentlicht werden darf.
        include_once WEBINARIGNITION_PATH . 'inc/wi-campaign-handover.php';
        include_once WEBINARIGNITION_PATH . 'inc/Functions/LeadFunctions.php';
        include_once WEBINARIGNITION_PATH . 'inc/Helpers/DateHelpers.php';
        include_once WEBINARIGNITION_PATH . 'inc/Helpers/class-wi-event-schedule.php';
        include_once WEBINARIGNITION_PATH . 'inc/Helpers/class-wi-calendar-export.php';
        include_once WEBINARIGNITION_PATH . 'inc/Helpers/class-wi-plugin-version.php';
        // Short-lived webinar access cookie (opt-in alternative to wp_insert_user auto-login).
        include_once WEBINARIGNITION_PATH . 'inc/wi-webinar-access-cookie.php';
        include_once WEBINARIGNITION_PATH . 'inc/wi-site-participant-session.php';
        // #B2 (2026-11-24): participants have no WordPress account, so WordPress needs to be
        // told where their data lives — exporter, eraser, policy text and the consent answer.
        include_once WEBINARIGNITION_PATH . 'inc/wi-privacy.php';
        include_once WEBINARIGNITION_PATH . 'inc/Functions/extra_functions.php';
        // Node.js relay helpers (CTA URLs, minimal Q&A tick — no PII).
        include_once WEBINARIGNITION_PATH . 'inc/wi-node-push.php';
        // Node -> WP health alerts (one plain admin mail; reuses the invite mail path).
        $wi_node_health = WEBINARIGNITION_PATH . 'inc/wi-node-health.php';
        if ( is_readable( $wi_node_health ) ) {
            include_once $wi_node_health;
        }
        // Preflight check (email rate, server capacity, readiness tacho).
        include_once wi_premium_path( 'inc/wi-preflight-check.php' );
        // #link-check (2026-09-29): the offer links of the campaign as a pre-flight row (is the
        // endpoint alive, may it be framed?). Registers itself on 'wi_preflight_extra_items'.
        include_once wi_premium_path( 'inc/wi-cta-link-preflight.php' );
        // #link-check, the rest of it: the per-domain record/list, the prefill preview plan and
        // their AJAX handlers — the functions the console panel already asks for
        // (UI: inc/lp/console/air.php, `wi_cta_link_checks_list()` / `wi_cta_link_prefill_plan()`,
        // actions `wi_cta_link_check` + `wi_cta_link_salutation`). Nothing included this file, so
        // that whole section answered "not available" behind its function_exists() guards.
        include_once wi_premium_path( 'inc/wi-cta-link-checks.php' );
        $wi_reminder_health = WEBINARIGNITION_PATH . 'inc/wi-reminder-health.php';
        if ( is_readable( $wi_reminder_health ) ) {
            include_once $wi_reminder_health;
        }
        // Hosting capacity (measured PHP+DB round trip, min/max/avg over time — works on shared hosting too).
        $wi_preflight_hosting = WEBINARIGNITION_PATH . 'inc/wi-preflight-hosting-capacity.php';
        if ( is_readable( $wi_preflight_hosting ) ) {
            include_once $wi_preflight_hosting;
        }
        // AJAX Callbacks:
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-auto-open-room.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-auto-close-room.php' );
        // Keep the host's login alive on the room / console (same beat as admin presence).
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-session-keepalive.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-lead-insert.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-funnel-stats.php' );
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-turnstile.php' );
        include_once wi_premium_path( 'inc/callback.php' );
        include_once wi_premium_path( 'inc/callback2.php' );
        // Build progress (2026-10-25): the state option, the card and the background worker
        // that finishes a webinar build after the request already answered. Loaded after
        // callback2.php because it calls the page builders defined there.
        include_once wi_premium_path( 'inc/wi-build-progress.php' );
        // Teilnehmer-Zentrale: die Registranten-Liste fragt ihre Zeilen serverseitig ab
        // (Filter, Sortierung, Nachladen, UTM-Zahlen). Wird von inc/lp/console/lead.php und
        // vom AJAX-Handler in inc/callback3.php gebraucht.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-console-leads.php' );
        include_once WEBINARIGNITION_PATH . 'inc/callback3.php';
        include_once WEBINARIGNITION_PATH . 'inc/class.WebinarignitionGdprNotice.php';
        if ( class_exists( 'WebinarignitionGdprNotice' ) ) {
            WebinarignitionGdprNotice::init();
        }
        // Email service integration
        // Premium only: Freemius strips the lead-transfer engine from the free build, so the
        // file is simply not there. wp.org does not allow shipping a feature behind a lock.
        if ( file_exists( WEBINARIGNITION_PATH . 'inc/email_service_integration.php' ) ) {
            include_once WEBINARIGNITION_PATH . 'inc/email_service_integration.php';
        }
        include_once WEBINARIGNITION_PATH . 'inc/autowebinar_get_dates.php';
        // Image Uploader:
        include_once WEBINARIGNITION_PATH . 'inc/image.php';
        // Menu Here:
        include_once wi_premium_path( 'inc/menu.php' );
        // Dashboard:
        include_once wi_premium_path( 'UI/index.php' );
        // Page Link:
        include_once WEBINARIGNITION_PATH . 'inc/page_link.php';
        // Registration hero animation (block pattern + self-hide + editor hint).
        include_once WEBINARIGNITION_PATH . 'inc/wi-reg-hero.php';
        // Registration animation editor: one stored state per campaign (`lp_animation_json`),
        // the wp-admin panel and the surgical page writer.
        include_once WEBINARIGNITION_PATH . 'inc/wi-animation-editor.php';
        // Native language names, offline: a participant page must never ask api.wordpress.org
        // for a language name (measured 2026-11-02: 90 s HTTP 000 on the OpenLiteSpeed VPS).
        include_once WEBINARIGNITION_PATH . 'inc/wi-locale-names.php';
        // Language on-demand (A, 2026-09-19): .mo files are fetched from the relay, not shipped.
        include_once WEBINARIGNITION_PATH . 'inc/wi-language-relay.php';
        include_once wi_premium_path( 'inc/wi-frontend-templates-functions.php' );
        include_once WEBINARIGNITION_PATH . 'inc/wi-room-modern-only-migration.php';
        include_once WEBINARIGNITION_PATH . 'inc/wi-general-functions.php';
        // Surface detection for WI frontend pages. The tawk.to widget is gone (2026-11-20);
        // human support runs through the mini agent later.
        include_once WEBINARIGNITION_PATH . 'inc/wi-support-chat.php';
        // Suppress site-wide GTranslate / cookie banners on the webinar room surface only.
        include_once WEBINARIGNITION_PATH . 'inc/wi-participant-distractions.php';
        // Registration / TY router (frontend render + admin notices when Gutenberg mode is active).
        include_once WEBINARIGNITION_PATH . 'inc/lp/wi-router.php';
        // Theme capability matrix (FSE / classic+GB / classic-no-GB) — before template manager + admin overrides.
        include_once WEBINARIGNITION_PATH . 'inc/wi-theme-capability.php';
        // Campaign type migration (HC-by-default policy + admin_init auto-run + dashboard button).
        include_once WEBINARIGNITION_PATH . 'inc/wi-campaign-type-migration.php';
        include_once WEBINARIGNITION_PATH . 'inc/wi-lead-identity-migration.php';
        // One-time repair for campaigns whose page was never created (postID=0 bug).
        include_once WEBINARIGNITION_PATH . 'inc/wi-page-repair-migration.php';
        // Refresh stored webinar_permalink when Settings → Permalinks structure changes.
        include_once WEBINARIGNITION_PATH . 'inc/wi-permalink-structure-refresh.php';
        include_once WEBINARIGNITION_PATH . 'inc/wi-ty-dedupe-migration.php';
        // Live-over helpers (closed page detection) — before template manager; admin editor hooks need these.
        if ( file_exists( WEBINARIGNITION_PATH . 'inc/wi-live-over-native.php' ) ) {
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-live-over-native.php' );
        }
        // FSE page template meta (stylesheet//slug), body class, landing cleanup — must load on every request (not only on activation).
        include_once WEBINARIGNITION_PATH . 'inc/wi-template-manager.php';
        // Teilnehmer-Standardtexte (Labels) zur Laufzeit in der Kampagnen-Sprache: Shortcode
        // [wi_label] für neue Seiten + the_content-Ersatz für bereits eingefrorene Bestandsseiten.
        // Auf jedem Request geladen, damit der Shortcode auch im Editor-Vorschau-Kontext steht.
        if ( file_exists( WEBINARIGNITION_PATH . 'inc/wi-participant-default-labels.php' ) ) {
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-participant-default-labels.php' );
        }
        // Include Block Editor / builder override guards early for wp-admin and
        // frontend builder editor iframes (Oxygen/Breakdance are not is_admin()).
        $is_builder_editor_request = function_exists( 'webinarignition_is_builder_editor_request' ) && webinarignition_is_builder_editor_request() || isset( $_GET['oxygen'] ) && 'builder' === sanitize_text_field( wp_unslash( $_GET['oxygen'] ) ) && !empty( $_GET['id'] ) || isset( $_GET['breakdance_iframe'] ) && 'true' === sanitize_text_field( wp_unslash( $_GET['breakdance_iframe'] ) ) && !empty( $_GET['breakdance_open_document'] );
        if ( is_admin() || $is_builder_editor_request ) {
            include_once wi_premium_path( 'inc/block-editor-theme-override.php' );
            if ( file_exists( WEBINARIGNITION_PATH . 'inc/wi-sc-admin-notice.php' ) ) {
                wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-sc-admin-notice.php' );
            }
            if ( file_exists( WEBINARIGNITION_PATH . 'inc/wi-theme-setup-notice.php' ) ) {
                wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-theme-setup-notice.php' );
            }
            if ( file_exists( WEBINARIGNITION_PATH . 'inc/wi-thankyou-routing.php' ) ) {
                wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-thankyou-routing.php' );
            }
            if ( file_exists( WEBINARIGNITION_PATH . 'inc/wi-participant-urls.php' ) ) {
                wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-participant-urls.php' );
            }
        }
        if ( $this->webinarignition_is_request( 'frontend' ) ) {
            $this->frontend_includes();
        }
        include_once WEBINARIGNITION_PATH . 'inc/class-wi-emails.php';
        if ( is_admin() ) {
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-email-template-preview.php' );
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-email-theme-colors.php' );
        }
        if ( defined( 'WP_CLI' ) && WP_CLI ) {
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/cli/wi-page-mode-cli.php' );
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/cli/wi-mail-check-cli.php' );
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/cli/wi-role-migration-cli.php' );
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/cli/wi-builder-report-cli.php' );
        }
        // THEMA-wi-chat-vereinheitlichung (Schritt 1, 2026-09-09): WI Prompter (Frontend-Chat,
        // frueher eigenstaendiges Plugin) ist jetzt hier eingebettet — inc/wi-prompter/.
        // Lazy (2026-10-05): die Datei (809 KB / ~14.700 Zeilen) wird nur noch geladen, wenn
        // der Prompter auf DIESER Anfrage gebraucht wird. Sie registriert den Shortcode
        // [wi_prompter], die oeffentlichen wp_ajax_wi_prompter_*-Endpunkte und die REST-Routen;
        // auf einer anonymen Registrierungs-/Danke-/Raumseite wird nichts davon benutzt — dort
        // kostete sie bisher nur Ladezeit. Ladebedingung:
        //   (a) Admin / AJAX / Cron / WP-CLI / eingeloggt / REST — dieselbe Denke wie
        //       should_load_agent_stack(); der Prompter ist dort ein Werkzeug und wird sofort
        //       geladen. (REST_REQUEST steht hier erst nach init zur Verfuegung; fuer den
        //       REST-Fall greift der Nachlader auf rest_api_init.)
        //   (b) sonst nur, wenn eine Einzel-Seite/-Beitrag den Shortcode [wi_prompter] im
        //       post_content traegt (preg_match('/\[wi_prompter[\s\/\]]/', …) +
        //       get_queried_object()). In includes() (init, Prioritaet 1) existiert die
        //       Hauptabfrage noch nicht, deshalb haengt dieser Check an template_redirect
        //       (nach dem Query, vor dem Rendern). BEWUSST kein has_shortcode(): das prueft
        //       gegen die REGISTRIERTEN Shortcodes und ist damit false, solange der Prompter
        //       nicht geladen ist (Henne-Ei) — siehe Begruendung an der Methode.
        //   (c) fuer das RENDERN: ein winziger Stub-Shortcode (wi_prompter_lazy_shortcode())
        //       wird registriert und laedt die Datei erst, wenn der Shortcode tatsaechlich
        //       gerendert wird. Das faengt ALLE Ablageformen ab — direkter post_content,
        //       Reusable Blocks, Widgets (widget_block), Builder-Inhalte, FSE-Templates —,
        //       weil jede davon am Ende durch do_shortcode() geht und do_shortcode() nur
        //       einen REGISTRIERTEN Tag aufruft. Gemessen: ein the_content-Filter (auch bei
        //       -99999) sieht einen Reusable-Block-Inhalt NICHT (render_block_core_block()
        //       ruft do_shortcode() direkt), die Seite zeigte "[wi_prompter]" als Klartext;
        //       der Stub rendert sie. Genau einmal pro Request; der static bool wird erst
        //       nach erfolgreichem require in wi_load_wi_prompter() gesetzt.
        // Doppel-Definitions-Schutz: nur laden, wenn das alte eigenstaendige wi-prompter-Plugin
        // NICHT aktiv ist. Der Guard laeuft auf init P1, das Standalone definiert seine
        // Funktionen top-level beim Plugin-Load (vor init) — existieren sie, wird der require
        // uebersprungen, existieren sie nicht, laedt das Premium. (Pruefer-Hinweis 2026-09-09:
        // die eingebettete Datei hat bewusst KEINEN Top-of-file-Guard — ein function_exists-
        // Check dort wuerde wegen PHP-Funktions-Hoisting immer die eigenen, bereits
        // registrierten Funktionen sehen und define()/add_shortcode() nie ausfuehren. Der
        // Schutz sitzt allein hier.)
        if ( !function_exists( 'wi_prompter_shortcode' ) ) {
            if ( self::should_load_agent_stack() ) {
                $this->wi_load_wi_prompter();
            } else {
                add_action( 'rest_api_init', array($this, 'wi_maybe_load_wi_prompter'), 1 );
                add_action( 'template_redirect', array($this, 'wi_maybe_load_wi_prompter'), 0 );
                // Render path: tiny stub, loads the real file only when [wi_prompter] renders.
                if ( !shortcode_exists( 'wi_prompter' ) ) {
                    add_shortcode( 'wi_prompter', array($this, 'wi_prompter_lazy_shortcode') );
                }
            }
        }
    }

    /**
     * Include required frontend files.
     */
    public function frontend_includes() {
        include_once WEBINARIGNITION_PATH . 'inc/wi-hc-import-redirects.php';
        include_once wi_premium_path( 'inc/wi-frontend-functions.php' );
        // #wi_sc_colors (Tobias 2026-11-08): the WCAG check behind background_color/contrast_color,
        // so the render path can pick the matching color-scheme for native controls.
        wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-sc-paint.php' );
        if ( file_exists( WEBINARIGNITION_PATH . 'inc/wi-theme-setup-notice.php' ) ) {
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-theme-setup-notice.php' );
        }
        if ( file_exists( WEBINARIGNITION_PATH . 'inc/wi-participant-access.php' ) ) {
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-participant-access.php' );
        }
        if ( file_exists( WEBINARIGNITION_PATH . 'inc/wi-ty-bootstrap.php' ) ) {
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-ty-bootstrap.php' );
        }
        if ( file_exists( WEBINARIGNITION_PATH . 'inc/wi-thankyou-routing.php' ) ) {
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-thankyou-routing.php' );
        }
        if ( file_exists( WEBINARIGNITION_PATH . 'inc/wi-participant-urls.php' ) ) {
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-participant-urls.php' );
        }
        // UTM → audience registration page (landing page routing). Additive: without the
        // 'wi_reg_routing' option it does nothing at all. Data, not code — see the file header.
        if ( file_exists( WEBINARIGNITION_PATH . 'inc/wi-reg-routing.php' ) ) {
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-reg-routing.php' );
        }
        if ( file_exists( WEBINARIGNITION_PATH . 'inc/lp/class-wi-router-dispatch.php' ) ) {
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/lp/class-wi-router-dispatch.php' );
        }
        if ( file_exists( WEBINARIGNITION_PATH . 'inc/lp/class-wi-router-hc.php' ) ) {
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/lp/class-wi-router-hc.php' );
        }
        if ( file_exists( WEBINARIGNITION_PATH . 'inc/lp/class-wi-router-gb.php' ) ) {
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/lp/class-wi-router-gb.php' );
        }
        if ( file_exists( WEBINARIGNITION_PATH . 'inc/lp/class-wi-router-funnel.php' ) ) {
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/lp/class-wi-router-funnel.php' );
        }
        if ( file_exists( WEBINARIGNITION_PATH . 'inc/wi-thankyou-native.php' ) ) {
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-thankyou-native.php' );
        }
        if ( file_exists( WEBINARIGNITION_PATH . 'inc/wi-live-over-native.php' ) ) {
            wi_safe_require_once( WEBINARIGNITION_PATH . 'inc/wi-live-over-native.php' );
        }
    }

    /**
     * Function used to Init WebinarIgnition Template Functions - This makes them pluggable by plugins and themes.
     */
    public function include_template_functions() {
        // include_once WEBINARIGNITION_PATH . 'inc/wi-template-functions.php';
    }

    /**
     * Init WebinarIgnition when WordPress Initialises.
     */
    public function init() {
        WebinarignitionUpdates::webinarignition_check_updates();
        // Init action.
        // do_action( 'webinarignition_init' );
    }

    /**
     * Get the template path.
     *
     * @return string
     */
    public function template_path() {
        return apply_filters( 'webinarignition_template_path', 'webinarignition/' );
    }

    /**
     * Get Ajax URL.
     *
     * @return string
     */
    public function ajax_url() {
        return admin_url( 'admin-ajax.php', 'relative' );
    }

    /**
     * Add CSS and JavaScript to hide delete button for Twenty Twenty-Five theme.
     * 
     * Provides a fallback UI protection in case the filter doesn't catch all cases.
     * Specifically targets the theme overlay screen where the delete button appears.
     *
     * @return void
     */
    public function webinarignition_prevent_theme_deletion_assets() {
        // Only run on themes page.
        global $pagenow;
        if ( 'themes.php' !== $pagenow ) {
            return;
        }
        ?>
		<style type="text/css">
			/* Hide delete button for Twenty Twenty-Five theme in theme grid */
			.theme[data-slug="twentytwentyfive"] .theme-actions .delete-theme,
			.theme[data-slug="twentytwentyfive"] .theme-id-container .delete-theme,
			.theme-browser .theme[data-slug="twentytwentyfive"] .theme-actions a[href*="action=delete"],
			.theme-browser .theme[data-slug="twentytwentyfive"] .theme-id-container a[href*="action=delete"],
			.theme[data-slug="twentytwentyfive"] a.delete-theme,
			.theme[data-slug="twentytwentyfive"] button.delete-theme {
				display: none !important;
				pointer-events: none !important;
			}
			
			/* Hide delete button in theme overlay ONLY for twentytwentyfive - using data-slug attribute */
			.theme-overlay[data-slug="twentytwentyfive"] .delete-theme.button,
			.theme-overlay[data-slug="twentytwentyfive"] a.delete-theme.button,
			.theme-overlay[data-slug="twentytwentyfive"] button.delete-theme.button,
			.theme-overlay[data-slug="twentytwentyfive"] .theme-actions .delete-theme,
			.theme-overlay[data-slug="twentytwentyfive"] .theme-actions a.delete-theme,
			.theme-overlay[data-slug="twentytwentyfive"] .theme-actions button.delete-theme {
				display: none !important;
				visibility: hidden !important;
				pointer-events: none !important;
				opacity: 0 !important;
				height: 0 !important;
				width: 0 !important;
				overflow: hidden !important;
				margin: 0 !important;
				padding: 0 !important;
			}
			
			/* Style for the notice message that appears after theme-about */
			.webinarignition-theme-protection-notice {
				display: block;
				width: 100%;
				padding: 12px 16px;
				margin: 20px 0 0 0;
				background-color: #fff3cd;
				border-left: 4px solid #ffc107;
				color: #856404;
				font-size: 13px;
				line-height: 1.6;
				border-radius: 3px;
				box-shadow: 0 1px 1px rgba(0,0,0,.04);
				box-sizing: border-box;
				position:absolute;
				bottom: 60px;
			}
		</style>
		<script type="text/javascript">
			(function($) {
				'use strict';
				
				// Translated notice message
				var protectionNoticeText = '<?php 
        echo esc_js( __( 'You cannot delete this theme because it is used by WebinarIgnition.', 'webinar-ignition' ) );
        ?>';
				
				// Function to hide delete button and show notice message for twentytwentyfive ONLY
				function removeDeleteButton() {
					// Remove from theme grid - only for twentytwentyfive
					$('.theme[data-slug="twentytwentyfive"]').each(function() {
						$(this).find('a[href*="action=delete"], a.delete-theme, button.delete-theme, .delete-theme').remove();
					});
					
					// Check if overlay is open for twentytwentyfive (check URL parameter)
					var urlParams = new URLSearchParams(window.location.search);
					var themeParam = urlParams.get('theme');
					
					// Only process overlay if it's for twentytwentyfive
					if (themeParam === 'twentytwentyfive') {
						// Find and remove delete buttons in overlay
						$('.theme-overlay[data-slug="twentytwentyfive"] .delete-theme.button, .theme-overlay[data-slug="twentytwentyfive"] a.delete-theme.button, .theme-overlay[data-slug="twentytwentyfive"] button.delete-theme.button, .theme-overlay[data-slug="twentytwentyfive"] .theme-actions .delete-theme, .theme-overlay[data-slug="twentytwentyfive"] .theme-actions a.delete-theme, .theme-overlay[data-slug="twentytwentyfive"] .theme-actions button.delete-theme').remove();
						
						// If URL parameter says twentytwentyfive, also check visible overlays (fallback if data-slug is not present)
						$('.theme-overlay:visible').each(function() {
							var $overlay = $(this);
							if (themeParam === 'twentytwentyfive') {
								// Remove delete buttons
								$overlay.find('.delete-theme.button, a.delete-theme.button, button.delete-theme.button, .theme-actions .delete-theme, .theme-actions a.delete-theme, .theme-actions button.delete-theme').remove();
								
								// Find .theme-about.wp-clearfix and add notice after it
								var $themeAbout = $overlay.find('.theme-about.wp-clearfix');
								if ($themeAbout.length) {
									// Check if notice already exists to avoid duplicates
									if (!$themeAbout.next('.webinarignition-theme-protection-notice').length) {
										// Create and insert notice after .theme-about.wp-clearfix
										var $notice = $('<div class="webinarignition-theme-protection-notice">' + protectionNoticeText + '</div>');
										$themeAbout.after($notice);
									}
								}
							}
						});
						
						// Also handle overlays with data-slug attribute
						$('.theme-overlay[data-slug="twentytwentyfive"]').each(function() {
							var $overlay = $(this);
							// Remove delete buttons
							$overlay.find('.delete-theme.button, a.delete-theme.button, button.delete-theme.button, .theme-actions .delete-theme, .theme-actions a.delete-theme, .theme-actions button.delete-theme').remove();
							
							// Find .theme-about.wp-clearfix and add notice after it
							var $themeAbout = $overlay.find('.theme-about.wp-clearfix');
							if ($themeAbout.length) {
								// Check if notice already exists to avoid duplicates
								if (!$themeAbout.next('.webinarignition-theme-protection-notice').length) {
									// Create and insert notice after .theme-about.wp-clearfix
									var $notice = $('<div class="webinarignition-theme-protection-notice">' + protectionNoticeText + '</div>');
									$themeAbout.after($notice);
								}
							}
						});
					} else {
						// If URL parameter is NOT twentytwentyfive, make sure we don't remove delete buttons
						// This ensures other themes' delete buttons remain visible
						// Also remove any notices that might have been added incorrectly
						$('.webinarignition-theme-protection-notice').remove();
					}
				}
				
				// Run immediately
				removeDeleteButton();
				
				// Run on document ready
				$(document).ready(function() {
					removeDeleteButton();
					
					// Watch for URL changes (when overlay opens/closes)
					var currentUrl = window.location.href;
					setInterval(function() {
						if (window.location.href !== currentUrl) {
							currentUrl = window.location.href;
							removeDeleteButton();
						}
					}, 100);
				});
				
				// Use MutationObserver to watch for dynamically added overlay content
				var observer = new MutationObserver(function(mutations) {
					removeDeleteButton();
				});
				
				// Start observing when DOM is ready
				$(document).ready(function() {
					observer.observe(document.body, {
						childList: true,
						subtree: true
					});
				});
				
				// Intercept click events on delete button as last resort
				$(document).on('click', '.delete-theme.button, a.delete-theme.button, button.delete-theme.button', function(e) {
					var urlParams = new URLSearchParams(window.location.search);
					var themeParam = urlParams.get('theme');
					
					// Also check if the button is in a theme overlay for twentytwentyfive
					var $overlay = $(this).closest('.theme-overlay');
					if ($overlay.length && $overlay.attr('data-slug') === 'twentytwentyfive') {
						e.preventDefault();
						e.stopPropagation();
						e.stopImmediatePropagation();
						alert('<?php 
        echo esc_js( __( 'The Twenty Twenty-Five theme cannot be deleted while WebinarIgnition is active.', 'webinar-ignition' ) );
        ?>');
						return false;
					}
					
					// Check URL parameter
					if (themeParam === 'twentytwentyfive') {
						e.preventDefault();
						e.stopPropagation();
						e.stopImmediatePropagation();
						alert('<?php 
        echo esc_js( __( 'The Twenty Twenty-Five theme cannot be deleted while WebinarIgnition is active.', 'webinar-ignition' ) );
        ?>');
						return false;
					}
				});
				
				// Intercept AJAX delete requests
				$(document).ajaxSend(function(event, xhr, settings) {
					if (settings.data && typeof settings.data === 'string') {
						// Check if this is a delete-theme AJAX request for twentytwentyfive
						if ((settings.data.indexOf('action=delete-theme') !== -1 || (settings.url && settings.url.indexOf('delete-theme') !== -1)) &&
							(settings.data.indexOf('twentytwentyfive') !== -1 || settings.data.indexOf('slug=twentytwentyfive') !== -1 || settings.data.indexOf('theme=twentytwentyfive') !== -1)) {
							xhr.abort();
							alert('<?php 
        echo esc_js( __( 'The Twenty Twenty-Five theme cannot be deleted while WebinarIgnition is active.', 'webinar-ignition' ) );
        ?>');
							return false;
						}
					}
				});
				
				// Also watch for hash changes (some themes use hash for overlay)
				$(window).on('hashchange', function() {
					removeDeleteButton();
				});
				
			})(jQuery);
		</script>
		<?php 
    }

}
