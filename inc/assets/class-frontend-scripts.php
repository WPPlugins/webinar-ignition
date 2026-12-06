<?php

/**
 * Responsible plugin frontend assets.
 *
 * @package    Webinar_Ignition
 * @subpackage Webinar_Ignition/inc
 * @since 2.9.1
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( !function_exists( 'wi_frontend_cta_translations' ) ) {
    /**
     * One source for the frontend string map (T, 2026-11-12): the live room localized
     * WEBINARIGNITION a second time with its own short list and replaced this one wholesale,
     * so newer lines never reached the host window.
     *
     * @return array<string,string>
     */
    function wi_frontend_cta_translations() {
        return array(
            'verify_email'                         => esc_html__( 'Please enter a valid email address', 'webinar-ignition' ),
            'email_required'                       => esc_html__( 'Email required', 'webinar-ignition' ),
            'payment_unavailable'                  => esc_html__( 'Payment is not ready yet. Please reload the page and try again.', 'webinar-ignition' ),
            'email_real_access'                    => esc_html__( 'Please use a real email address for your webinar access.', 'webinar-ignition' ),
            'disposable_email_message'             => esc_html__( 'Please use a real email address. Temporary email services are not allowed.', 'webinar-ignition' ),
            'bot_submission'                       => esc_html__( 'This could be a bot registration, please open the link in the mail in a different browser.', 'webinar-ignition' ),
            'answer_sent_successfully'             => esc_html__( 'Your answer was successfully sent', 'webinar-ignition' ),
            'something_went_wrong'                 => esc_html__( 'Something went wrong', 'webinar-ignition' ),
            'text_saving'                          => esc_html__( 'Save', 'webinar-ignition' ),
            'save_broadcast'                       => esc_html__( 'Saved Broadcast Message Settings', 'webinar-ignition' ),
            'save_on_air'                          => esc_html__( 'Save', 'webinar-ignition' ),
            'cta_live_structure_deferred'          => esc_html__( 'An offer frame was added or removed. Participants who already have the offer open keep what they typed and see this change the next time they open it.', 'webinar-ignition' ),
            'cta_live_push_missing'                => esc_html__( 'The content of this offer did not arrive through the relay within 5 seconds. Participants see it with the next refresh, at most 30 seconds.', 'webinar-ignition' ),
            'adv_iframe_activate'                  => esc_html__( 'Please install and activate the Advance Iframe plugin', 'webinar-ignition' ),
            'adv_iframe_activate_link'             => esc_html__( 'Click Here', 'webinar-ignition' ),
            'tabName_required'                     => esc_html__( 'Tab Name is required', 'webinar-ignition' ),
            'adv_iframe_on'                        => __( 'Please set the option Display CTA in iFrame to "on"', 'webinar-ignition' ),
            'adv_ifram_plus_not_working_shortcode' => __( 'The Advanced iFrames shortcode and iFrames only work with the Ultimate Unlimited Plus licence. Please upgrade ', 'webinar-ignition' ),
            'adv_ifram_plus_another_shortcode'     => __( "If Mix iframe non iframe Shortcode, it won't work properly and it's not recommended. If you have an [advanced_iframe...] shortcode and you want to add another shortcode like [hurrytimer...] countdown, add it on the other overlay side via a second CTA. (Soon will have unlimited CTAs).", 'webinar-ignition' ),
            'free_plan_limit'                      => esc_html__( 'Plan Limit', 'webinar-ignition' ),
            'multiple_ctas_require_ultimate'       => esc_html__( 'Multiple CTAs require Higher plan', 'webinar-ignition' ),
            'upgrade_now'                          => esc_html__( 'Upgrade Now', 'webinar-ignition' ),
            'empty_table'                          => esc_html__( 'No data available in table', 'webinar-ignition' ),
            'info'                                 => esc_html__( 'Showing _START_ to _END_ of _TOTAL_ entries', 'webinar-ignition' ),
            'info_empty'                           => esc_html__( 'Showing 0 to 0 of 0 entries', 'webinar-ignition' ),
            'length_menu'                          => esc_html__( 'Show _MENU_ entries', 'webinar-ignition' ),
            'loading_records'                      => esc_html__( 'Loading...', 'webinar-ignition' ),
            'text_processing'                      => esc_html__( 'Processing...', 'webinar-ignition' ),
            'search'                               => esc_html__( 'Search:', 'webinar-ignition' ),
            'zero_records'                         => esc_html__( 'No matching records found', 'webinar-ignition' ),
            'paginate_first'                       => esc_html__( 'First', 'webinar-ignition' ),
            'paginate_last'                        => esc_html__( 'Last', 'webinar-ignition' ),
            'paginate_next'                        => esc_html__( 'Next', 'webinar-ignition' ),
            'paginate_previous'                    => esc_html__( 'Previous', 'webinar-ignition' ),
            'search_your_leads'                    => esc_html__( 'Search Through Your Leads Here...', 'webinar-ignition' ),
            'console_leads_x_of_y'                 => esc_html__( '%1$s of %2$s loaded', 'webinar-ignition' ),
            'console_leads_all_shown'              => esc_html__( 'All %s shown', 'webinar-ignition' ),
            'console_leads_none'                   => esc_html__( 'No registrants match.', 'webinar-ignition' ),
            'console_leads_loading'                => esc_html__( 'Loading...', 'webinar-ignition' ),
            'console_leads_show_all'               => esc_html__( 'Show all', 'webinar-ignition' ),
            'console_leads_sort_asc'               => esc_html__( 'Sort ascending', 'webinar-ignition' ),
            'console_leads_sort_desc'              => esc_html__( 'Sort descending', 'webinar-ignition' ),
            'console_leads_sort_off'               => esc_html__( 'Remove sorting', 'webinar-ignition' ),
            'csv_paste_first'                      => esc_html__( 'Please paste CSV data first.', 'webinar-ignition' ),
            'csv_import_failed'                    => esc_html__( 'Import failed. Please try again or check the CSV format.', 'webinar-ignition' ),
            'hide_show_cta'                        => esc_html__( 'Hide/Show CTA', 'webinar-ignition' ),
            'del_lead_confirmation'                => esc_html__( 'Delete lead?', 'webinar-ignition' ),
            'del_question_confirmation'            => esc_html__( 'Delete this question?', 'webinar-ignition' ),
            'paste_iframe_code'                    => esc_html__( 'Paste This iFrame Code On Your Download Page:', 'webinar-ignition' ),
            'premium_feature'                      => esc_html__( 'Higher Plan Needed!', 'webinar-ignition' ),
            'multiple_cta_premium_message'         => esc_html__( 'Multiple CTA controls are available in higher plan. Upgrade to unlock all CTA features and enhance your webinar experience.', 'webinar-ignition' ),
            'upgrade_to_premium'                   => esc_html__( 'Upgrade', 'webinar-ignition' ),
            'maybe_later'                          => esc_html__( 'Maybe Later', 'webinar-ignition' ),
            'live_room_chat_toggle'                => esc_html__( 'Room chat', 'webinar-ignition' ),
            'live_room_chat_on'                    => esc_html__( 'Chat: on', 'webinar-ignition' ),
            'live_room_chat_off'                   => esc_html__( 'Chat: off', 'webinar-ignition' ),
            'hide_offer'                           => esc_html__( 'Hide offer', 'webinar-ignition' ),
            'show_offer'                           => esc_html__( 'Show offer', 'webinar-ignition' ),
            'master_switch_status_saved'           => esc_html__( 'Status updated and saved', 'webinar-ignition' ),
            'webinar_status'                       => esc_html__( 'Webinar status', 'webinar-ignition' ),
            'statusCountdown'                      => esc_html__( 'Countdown', 'webinar-ignition' ),
            'statusLive'                           => esc_html__( 'Live', 'webinar-ignition' ),
            'statusReplay'                         => esc_html__( 'Replay', 'webinar-ignition' ),
            'statusClosed'                         => esc_html__( 'Closed', 'webinar-ignition' ),
            'status_countdown'                     => esc_html__( 'Countdown', 'webinar-ignition' ),
            'status_live'                          => esc_html__( 'Live', 'webinar-ignition' ),
            'status_replay'                        => esc_html__( 'Replay', 'webinar-ignition' ),
            'status_closed'                        => esc_html__( 'Closed', 'webinar-ignition' ),
            'room_switcher'                        => esc_html__( 'Room switcher', 'webinar-ignition' ),
            'rooms_on'                             => esc_html__( 'Rooms: on', 'webinar-ignition' ),
            'rooms_off'                            => esc_html__( 'Rooms: off', 'webinar-ignition' ),
            'wait_host'                            => esc_html__( 'Wait until the host open the webinar.', 'webinar-ignition' ),
            'relay_status'                         => esc_html__( 'Relay status', 'webinar-ignition' ),
            'realtime_relay_node'                  => esc_html__( 'Realtime relay (Node)', 'webinar-ignition' ),
            'relay_site_node_push'                 => esc_html__( 'Site → Node push', 'webinar-ignition' ),
            'relay_socket_http_tick'               => esc_html__( 'Active (socket + HTTP tick to Node)', 'webinar-ignition' ),
            'relay_http_tick'                      => esc_html__( 'Active (HTTP tick to Node; socket not connected)', 'webinar-ignition' ),
            'relay_off_no_tick'                    => esc_html__( 'Off (no HTTP tick to Node)', 'webinar-ignition' ),
            'relay_browser_connection'             => esc_html__( 'Browser connection', 'webinar-ignition' ),
            'relay_last_questions'                 => esc_html__( 'Last Q&A tick sent to Node (this site)', 'webinar-ignition' ),
            'relay_last_cta'                       => esc_html__( 'Last CTA notify sent to Node (this site)', 'webinar-ignition' ),
            'relay_last_inbound'                   => esc_html__( 'Last push received in this tab', 'webinar-ignition' ),
            'relay_third_party_off'                => esc_html__( 'Third-party relay disabled: WordPress polling only.', 'webinar-ignition' ),
            'relay_socket_active'                  => esc_html__( 'Socket active', 'webinar-ignition' ),
            'relay_polling'                        => esc_html__( 'Polling (no socket)', 'webinar-ignition' ),
            'relay_disconnected'                   => esc_html__( 'Disconnected', 'webinar-ignition' ),
            'relay_connecting'                     => esc_html__( 'Connecting…', 'webinar-ignition' ),
            'relay_reconnecting'                   => esc_html__( 'Reconnecting…', 'webinar-ignition' ),
            'relay_failed'                         => esc_html__( 'Connection failed', 'webinar-ignition' ),
            'relay_idle'                           => esc_html__( 'Idle', 'webinar-ignition' ),
            'relay_state_ok'                       => esc_html__( 'Node relay active', 'webinar-ignition' ),
            'relay_state_bad'                      => esc_html__( 'Node relay problem', 'webinar-ignition' ),
            'tz_label'                             => esc_html__( 'TZ:', 'webinar-ignition' ),
            'error_saving_ctas'                    => esc_html__( 'Error saving CTAs', 'webinar-ignition' ),
            'delete_cta_confirm'                   => esc_html__( 'Are you sure you want to delete this CTA?', 'webinar-ignition' ),
            'import_failed_csv'                    => esc_html__( 'Import failed. Please try again or check the CSV format.', 'webinar-ignition' ),
            'csv_map_skip'                         => esc_html_x( '— do not import —', 'admin_ui', 'webinar-ignition' ),
            'csv_map_preview'                      => esc_html_x( 'Values from your file', 'admin_ui', 'webinar-ignition' ),
            'csv_map_required'                     => esc_html_x( 'required', 'admin_ui', 'webinar-ignition' ),
            'csv_tz_headline'                      => esc_html_x( 'Your file does not bring a timezone for everyone.', 'admin_marketing', 'webinar-ignition' ),
            'csv_tz_detail'                        => esc_html_x( '%1$d contacts would get %2$s, the timezone of this webinar.', 'admin_marketing', 'webinar-ignition' ),
            'csv_tz_mismatch'                      => esc_html_x( 'You run this webinar in %1$s, so your audience is most likely in %2$s — %3$d hours away. Leave it as it is and every reminder mail tells them the wrong time.', 'admin_marketing', 'webinar-ignition' ),
            'csv_tz_recommended'                   => esc_html_x( 'recommended', 'admin_marketing', 'webinar-ignition' ),
            'csv_tz_opt_language'                  => esc_html_x( 'matches the webinar language', 'admin_marketing', 'webinar-ignition' ),
            'csv_tz_opt_webinar'                   => esc_html_x( 'timezone of this webinar', 'admin_ui', 'webinar-ignition' ),
            'csv_tz_opt_other'                     => esc_html_x( 'Choose another timezone', 'admin_ui', 'webinar-ignition' ),
        );
    }

}
if ( !class_exists( 'Webinar_Ignition_Frontend_Scripts' ) ) {
    /**
     * Plugin common assets manager.
     *
     * @since 3.08.1
     */
    class Webinar_Ignition_Frontend_Scripts extends Webinar_Ignition_Common_Scripts {
        private static $instance;

        /**
         * When true, skip wp-editor / live-CTA stack for peripheral WI-only pages (grid/footer SC or global widget tags).
         *
         * @var bool
         */
        private $wi_minimal_sc_bundle = false;

        public static function init() {
            if ( is_null( self::$instance ) ) {
                self::$instance = new self();
            }
            add_action( 'webinarignition_order_track_from_leads', array(self::$instance, 'webinarignition_load_order_track_from_leads_script') );
            add_action( 'wp_enqueue_scripts', array(self::$instance, 'scripts') );
            add_action( 'wp_enqueue_scripts', array(self::$instance, 'wi_enqueue_participant_attend_sentinel_once'), 99 );
            add_action( 'wp_enqueue_scripts', array(self::$instance, 'wi_enqueue_stream_scroll_once'), 99 );
            add_filter(
                'script_loader_tag',
                array(self::$instance, 'add_data_jetpack_boost_tag'),
                10,
                2
            );
            add_filter(
                'script_loader_tag',
                array(self::$instance, 'add_data_cfasync_tag'),
                10,
                2
            );
            // DASSELBE FUER DIE DATEN-SKRIPTE (Befund 2026-12-02, auf test.saleswonder.biz
            // gemessen): `wp_localize_script()` schreibt `var wiPrompterConfig = {...}` als
            // eigenes Inline-Skript. Cloudflare Rocket Loader schrieb dessen Typ auf einen
            // fremden Wert und fuehrte es ERST NACH dem Prompter-Skript aus — dort standen dann
            // leere ajaxUrl und leere nonce, jeder Klick ging an die Seite selbst und der Chat
            // schwieg. Die Daten-Skripte tragen jetzt dieselbe Marke wie die Dateien.
            add_filter(
                'wp_inline_script_attributes',
                array(self::$instance, 'add_data_cfasync_inline'),
                10,
                1
            );
            // add_filter('tiny_mce_before_init', array( self::$instance, 'tiny_mce_before_init_frontend' ) );
            return self::$instance;
        }

        function add_data_jetpack_boost_tag( $src, $handle ) {
            if ( function_exists( 'wi_needs_participant_js_protection' ) && wi_needs_participant_js_protection() ) {
                // All WI participant handles keep their load order + timing. data-no-optimize /
                // data-no-defer is honored by WP Rocket, LiteSpeed, Autoptimize, Perfmatters,
                // FlyingPress. The list is the same registry-derived union that feeds the Jetpack
                // Boost exclusions in wi-cache-compat.php — no handle can be forgotten again.
                $no_optimize_handles = ( function_exists( 'wi_participant_js_handles' ) ? wi_participant_js_handles() : array() );
                if ( in_array( $handle, $no_optimize_handles, true ) && false === strpos( $src, ' data-no-optimize=' ) ) {
                    return str_replace( ' src', ' data-no-optimize="1" data-no-defer="1" src', $src );
                }
            }
            if ( 'auto_register' !== get_query_var( 'webinarignition_page' ) ) {
                return $src;
            }
            $boost_handles = array(
                'jquery',
                'jquery-core',
                'jquery-migrate',
                'webinarignition-auto-register'
            );
            if ( !in_array( $handle, $boost_handles, true ) ) {
                return $src;
            }
            return str_replace( ' src', ' data-jetpack-boost="ignore" src', $src );
        }

        /**
         * Mark every WI-namespaced script with data-cfasync="false" so Cloudflare
         * Rocket Loader never reorders/defer it. Generic prefix rule — no hand list.
         *
         * @param string $tag    The full <script> tag.
         * @param string $handle The script handle.
         * @return string
         */
        function add_data_cfasync_tag( $tag, $handle ) {
            $handle = (string) $handle;
            if ( 0 !== strpos( $handle, 'webinarignition' ) && 0 !== strpos( $handle, 'wi_' ) && 0 !== strpos( $handle, 'wi-' ) ) {
                return $tag;
            }
            if ( false !== strpos( $tag, ' data-cfasync=' ) ) {
                return $tag;
            }
            return str_replace( ' src', ' data-cfasync="false" src', $tag );
        }

        /**
         * Dieselbe Marke fuer die DATEN-Skripte (wp_localize_script).
         *
         * Ein Inline-Skript hat kein `src`, an dem add_data_cfasync_tag() ansetzen koennte — es
         * kommt hier als Attribut-Liste an. Ohne die Marke darf ein Optimierer es verschieben,
         * und dann fehlt der Konfiguration der Datei, die sie liest (gemessen 2026-12-02:
         * Rocket Loader, leere ajaxUrl, stiller Chat).
         *
         * @param array<string,string> $attributes Attribute des Inline-Skripts (id, type).
         * @return array<string,string>
         */
        function add_data_cfasync_inline( $attributes ) {
            $id = ( isset( $attributes['id'] ) ? (string) $attributes['id'] : '' );
            if ( '' === $id ) {
                return $attributes;
            }
            if ( 0 !== strpos( $id, 'webinarignition' ) && 0 !== strpos( $id, 'wi-' ) && 0 !== strpos( $id, 'wi_' ) ) {
                return $attributes;
            }
            $attributes['data-cfasync'] = 'false';
            $attributes['data-no-optimize'] = '1';
            return $attributes;
        }

        public function scripts() {
            if ( !is_admin() && defined( 'WI_ASSET_NEEDED' ) && !WI_ASSET_NEEDED ) {
                return;
            }
            global $post;
            $webinar_page = get_query_var( 'webinarignition_page' );
            $wi_frontend_locale_webinar = null;
            if ( !is_admin() && class_exists( 'WebinarignitionManager' ) ) {
                $wi_frontend_locale_webinar_id = absint( get_query_var( 'webinar_id' ) );
                if ( $wi_frontend_locale_webinar_id < 1 && is_singular( 'page' ) ) {
                    $wi_frontend_locale_webinar_id = (int) get_post_meta( (int) get_queried_object_id(), 'webinarignitionx_webinar_id', true );
                }
                if ( $wi_frontend_locale_webinar_id < 1 && is_singular( 'page' ) ) {
                    $wi_frontend_locale_webinar_id = (int) get_post_meta( (int) get_queried_object_id(), 'webinarignitionx_meta_box_select', true );
                }
                if ( $wi_frontend_locale_webinar_id < 1 && is_singular( 'page' ) && function_exists( 'wi_ty_resolve_campaign_id_for_post' ) ) {
                    $wi_frontend_locale_webinar_id = (int) wi_ty_resolve_campaign_id_for_post( (int) get_queried_object_id() );
                }
                if ( $wi_frontend_locale_webinar_id > 0 ) {
                    $wi_frontend_locale_webinar = WebinarignitionManager::webinarignition_get_webinar_data( $wi_frontend_locale_webinar_id );
                    if ( !empty( $wi_frontend_locale_webinar ) ) {
                        WebinarignitionManager::webinarignition_set_locale( $wi_frontend_locale_webinar );
                    }
                }
            }
            // Grid assets: vendor WI_GRID registers/enqueues wi-grid + wi-grid-js  -  no duplicate webinar-grid.js stack here.
            // if ( empty( $webinar_page ) && ! webinarignition_is_webinar_common_page() ) {
            // 	return;
            // }
            do_action( 'webinarignition_before_frontend_scripts' );
            $this->wi_minimal_sc_bundle = self::wi_should_use_minimal_frontend_bundle();
            // Anonymous registration landings need the participant form stack, not WP's
            // editor/media UI. Keeping this out of HC preserves the legacy bootstrap path.
            if ( !$this->wi_minimal_sc_bundle && self::wi_should_use_minimal_registration_bundle() ) {
                $this->wi_minimal_sc_bundle = true;
            }
            $this->webinarignition_register_frontend_scripts();
            $localizeable_data = array(
                'translations' => wi_frontend_cta_translations(),
                'assets'       => array(
                    'watermark' => esc_url( WEBINARIGNITION_URL . 'images/watermark-webinar.png' ),
                ),
                'ip'           => esc_html( sanitize_text_field( $_SERVER['REMOTE_ADDR'] ) ),
                'current_time' => current_time( 'mysql' ),
            );
            $show_advance_iframe_message = true;
            $localizeable_data['show_advance_iframe_message'] = $show_advance_iframe_message;
            // Host-only control strings (chat toggle, master switch, 100ms room switcher) in the
            // WP user locale; the participant strings above stay in the campaign language (§35).
            if ( is_user_logged_in() && function_exists( 'wi_get_room_host_control_translations' ) ) {
                $localizeable_data['hostTranslations'] = wi_get_room_host_control_translations();
            }
            // #A2134: the console has its own address now (/wi-console/<id>/); ?console only exists
            // on the legacy URL. wi_console_is_request() knows both, so every console gate in this
            // method reads this one variable instead of the raw query parameter.
            $wi_is_console = ( function_exists( 'wi_console_is_request' ) ? wi_console_is_request() : isset( $_GET['console'] ) );
            $needs_wp_editor_stack = !$this->wi_minimal_sc_bundle && $wi_is_console;
            $should_load_live_cta_frontend = false;
            $webinar_id = absint( get_query_var( 'webinar_id' ) );
            // #A2134: the pretty console URL carries wi_console_id, not webinar_id, and it is no
            // singular page — without this the console localised an empty campaign and the CSV
            // mapping table rendered without any fields to map.
            if ( $webinar_id < 1 && $wi_is_console && function_exists( 'wi_console_resolve_request' ) ) {
                $webinar_id = (int) wi_console_resolve_request();
            }
            if ( $webinar_id < 1 && is_singular( 'page' ) && function_exists( 'wi_ty_resolve_campaign_id_for_post' ) ) {
                $webinar_id = (int) wi_ty_resolve_campaign_id_for_post( (int) get_queried_object_id() );
            }
            $webinar = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
            // #A1450: get_webinar_data() can still hand back a non-object for a campaign that
            // has no option at all (false) or was left as an array by an old writer. Guard on
            // is_object() rather than a loose truthiness check — assigning a property on an
            // array is a fatal in PHP 8, and this block only ever needs a real campaign object.
            if ( is_array( $webinar ) && function_exists( 'webinarignition_array_to_object' ) ) {
                $webinar = webinarignition_array_to_object( $webinar );
            }
            $applang = ( is_object( $webinar ) && isset( $webinar->webinar_lang ) ? $webinar->webinar_lang : '' );
            if ( is_object( $webinar ) ) {
                if ( empty( $webinar->ar_fields_order ) || !is_array( $webinar->ar_fields_order ) ) {
                    $webinar->ar_fields_order = array('ar_email', 'ar_name');
                }
                foreach ( $webinar->ar_fields_order as $_field ) {
                    switch ( $_field ) {
                        case 'ar_name':
                            $field_name = 'optName';
                            $label = $webinar->lp_optin_name ?? WebinarignitionManager::webinarignition_ar_field_translated_name( 'optName', $applang );
                            break;
                        case 'ar_lname':
                            $field_name = 'optLName';
                            $label = WebinarignitionManager::webinarignition_ar_field_translated_name( 'optLName', $applang );
                            break;
                        case 'ar_email':
                            $field_name = 'optEmail';
                            $label = $webinar->lp_optin_email ?? WebinarignitionManager::webinarignition_ar_field_translated_name( 'optEmail', $applang );
                            break;
                        case 'ar_phone':
                            $field_name = 'optPhone';
                            $label = WebinarignitionManager::webinarignition_ar_field_translated_name( 'optPhone', $applang );
                            break;
                        case 'ar_salutation':
                            $field_name = 'optSalutation';
                            $label = 'Salutation';
                            break;
                        case 'ar_reason':
                            $field_name = 'optReason';
                            $label = 'Reason';
                            break;
                        case 'ar_custom_1':
                        case 'ar_custom_2':
                        case 'ar_custom_3':
                        case 'ar_custom_4':
                        case 'ar_custom_5':
                        case 'ar_custom_6':
                        case 'ar_custom_7':
                        case 'ar_custom_8':
                        case 'ar_custom_9':
                        case 'ar_custom_10':
                        case 'ar_custom_11':
                        case 'ar_custom_12':
                        case 'ar_custom_13':
                        case 'ar_custom_14':
                        case 'ar_custom_15':
                        case 'ar_custom_16':
                        case 'ar_custom_17':
                        case 'ar_custom_18':
                            $index = str_replace( 'ar_custom_', '', $_field );
                            $field_name = 'optCustom_' . $index;
                            $label_property = 'lp_optin_custom_' . $index;
                            $label = $webinar->{$label_property} ?? 'Custom Field ' . $index;
                            break;
                        case 'ar_privacy_policy':
                            $field_name = 'optGDPR_PP';
                            // Same normalization as the rendered label: a stored built-in English
                            // default resolves to the translatable default, so the client-side
                            // field label never freezes in English for a non-English campaign.
                            if ( function_exists( 'wi_get_lp_optin_privacy_policy_label_html' ) ) {
                                $label = wi_get_lp_optin_privacy_policy_label_html( $webinar );
                            } else {
                                $label = ( !empty( $webinar->lp_optin_privacy_policy ) ? $webinar->lp_optin_privacy_policy : __( 'Have read and understood our Privacy Policy', 'webinar-ignition' ) );
                            }
                            break;
                        case 'ar_terms_and_conditions':
                            $field_name = 'optGDPR_TC';
                            $label = ( !empty( $webinar->lp_optin_terms_and_conditions ) ? $webinar->lp_optin_terms_and_conditions : __( 'Accept our Terms & Conditions', 'webinar-ignition' ) );
                            break;
                        case 'ar_mailing_list':
                            $field_name = 'optGDPR_ML';
                            $label = ( !empty( $webinar->lp_optin_mailing_list ) ? $webinar->lp_optin_mailing_list : __( 'Want to be added to our mailing list', 'webinar-ignition' ) );
                            break;
                        default:
                            break;
                    }
                    $field_labels[$field_name] = trim( wp_strip_all_tags( $label ) );
                }
            }
            // Eine Quelle fuer Spalten und Zuordnung: derselbe Katalog wie Karte und Export
            // (inc/Functions/extra_functions.php). Die Schleife oben bleibt als Rueckfall fuer
            // Felder, die der Katalog nicht kennt; bekannte Namen gewinnen, damit der Kopf der
            // CSV und die Auswahl beim Zuordnen identisch sind (2026-10-30).
            if ( function_exists( 'wi_campaign_field_labels' ) ) {
                $wi_catalog = wi_campaign_field_labels( $webinar );
                foreach ( $wi_catalog as $wi_slug => $wi_label ) {
                    if ( '' !== $wi_label ) {
                        $field_labels[$wi_slug] = $wi_label;
                    }
                }
            }
            if ( !isset( $field_labels['webinar_timezone'] ) ) {
                $field_labels['webinar_timezone'] = ( function_exists( 'wi_lead_field_label' ) ? wi_lead_field_label( 'webinar_timezone', $webinar ) : 'webinar_timezone' );
            }
            if ( !isset( $field_labels['full_name'] ) ) {
                $field_labels['full_name'] = 'full_name';
            }
            unset($field_labels['full_name']);
            $reordered_fields = [];
            // Append any remaining fields
            $field_labels = array_merge( $reordered_fields, $field_labels );
            $show_label = array(
                'optEmail',
                'optName',
                'optLName',
                'optPhone'
            );
            $export_labels = array();
            $export_map_fields = array();
            foreach ( $field_labels as $field_name => $label ) {
                // Der Klartext-Name gilt fuer ALLE Felder, nicht nur fuer die vier Kernfelder:
                // sonst zeigt die Zuordnung "optCustom_15" und die Beispiel-CSV passt nicht
                // mehr dazu (Tobias 2026-10-30).
                $wi_show_label = ( '' !== (string) $label ? (string) $label : (string) $field_name );
                $export_labels[] = $wi_show_label;
                $export_map_fields[] = array(
                    'key'   => $field_name,
                    'label' => $wi_show_label,
                );
            }
            $localizeable_data['webinar_map_labels'] = $export_labels;
            $localizeable_data['webinar_map_fields'] = $export_map_fields;
            if ( $webinar ) {
                $webinar_record = WebinarignitionManager::webinarignition_get_webinar_record_by_id( $webinar_id );
                // #AS: this record goes into window.WEBINARIGNITION on every public page — the
                // host's agent conversation and the provider secrets must not travel with it.
                $localizeable_data['webinar_record'] = ( function_exists( 'wi_strip_private_campaign_fields' ) ? wi_strip_private_campaign_fields( $webinar_record ) : $webinar_record );
                $wi_webinar_payload = ( function_exists( 'wi_strip_private_campaign_fields' ) ? wi_strip_private_campaign_fields( $webinar ) : $webinar );
                // The built-in English default must not ride into the page source: it would keep
                // "I have read and understood the …" in the HTML of a German webinar even though
                // nothing renders it (the label is rendered from the translated default). A label
                // the host wrote himself is left untouched. wi_strip_private_campaign_fields()
                // returns a clone, so the caller's object is not changed.
                if ( is_object( $wi_webinar_payload ) && isset( $wi_webinar_payload->lp_optin_privacy_policy ) && function_exists( 'wi_is_builtin_default_privacy_label' ) && wi_is_builtin_default_privacy_label( $wi_webinar_payload->lp_optin_privacy_policy ) ) {
                    $wi_webinar_payload->lp_optin_privacy_policy = '';
                }
                $localizeable_data['webinar'] = $wi_webinar_payload;
                $localizeable_data['webinar_type'] = ( webinarignition_is_auto( $webinar ) ? 'evergreen' : 'live' );
                $localizeable_data['lid'] = webinarignition_getLid( $webinar_id );
                // Leads to order id.
                $order_id = WebinarignitionManager::webinarignition_is_paid_webinar( $webinar ) && WebinarignitionManager::webinarignition_get_paid_webinar_type( $webinar ) === 'woocommerce' && WebinarignitionManager::webinarignition_url_has_valid_wc_order_id();
                $is_preview = WebinarignitionManager::webinarignition_url_is_preview_page();
                $localizeable_data['order_id'] = $order_id;
                // Webinar user role.
                if ( is_user_logged_in() ) {
                    $webinar_user_role_manager = new Webinar_User_Role_Manager($webinar);
                    $localizeable_data['webinar_user_roles'] = array(
                        'is_support' => $webinar_user_role_manager->webinarignition_is_support(),
                        'is_host'    => $webinar_user_role_manager->webinarignition_is_host(),
                        'is_admin'   => $webinar_user_role_manager->webinarignition_is_admin(),
                    );
                    $webinar_page = get_query_var( 'webinarignition_page' );
                    if ( !empty( $webinar_page ) ) {
                        $localizeable_data['webinar_page'] = $webinar_page;
                    }
                }
            }
            wp_enqueue_style(
                'wi-notice-assets',
                WEBINARIGNITION_URL . 'css/notices-style.css',
                false,
                WEBINARIGNITION_VERSION,
                'all'
            );
            if ( isset( $webinar->webinar_ld_share ) && 'on' === $webinar->webinar_ld_share ) {
                wp_enqueue_script(
                    'linkedin-platform',
                    '//platform.linkedin.com/in.js',
                    array(),
                    WEBINARIGNITION_VERSION,
                    false
                );
            }
            // if ( 'disabled' !== $webinar->live_stats ) {
            // 	wp_enqueue_script(
            // 		'webinarignition-live-counter',
            // 		WEBINARIGNITION_URL . 'inc/lp/livecounter.php',
            // 		array( 'jquery' ),
            // 		WEBINARIGNITION_VERSION
            // 	);
            // }
            if ( $webinar && property_exists( $webinar, 'webinar_date' ) && !webinarignition_is_auto( $webinar ) && isset( $webinar->paid_status ) && 'paid' === $webinar->paid_status && !empty( $webinar->paid_code ) ) {
                $localizeable_data['paid_code'] = array(
                    'code' => $webinar->paid_code,
                );
            }
            $lead_id = ( !empty( $_GET['lid'] ) ? sanitize_text_field( $_GET['lid'] ) : '' );
            if ( !empty( $lead_id ) ) {
                // Hash-gate: resolve through the ONE central resolver so a numeric ?lid never
                // hands a stranger's name/e-mail to the page JS (lead_info). A real participant
                // link carries a 40-hex hash; host preview is exempt inside the resolver.
                $lead_info = ( function_exists( 'wi_resolve_participant_lead' ) ? wi_resolve_participant_lead( $lead_id, $webinar, false ) : webinarignition_get_lead_info( $lead_id, $webinar, false ) );
                $localizeable_data['lead_id'] = $lead_id;
                $localizeable_data['lead_info'] = ( is_object( $lead_info ) ? $lead_info : null );
            }
            $is_auto_login_enabled = get_option( 'webinarignition_registration_auto_login', 1 ) == 1;
            $is_user_registered = $webinar && Webinar_Ignition_Helper::webinarignition_is_user_registered_on_this_webinar( $webinar->id, $lead_id ) || is_user_logged_in();
            $is_webinar_page = get_query_var( 'webinarignition_page' ) === 'webinar';
            $is_alt_webinar_page = isset( $webinarignition_page ) && 'webinar' === $webinarignition_page;
            $is_console_url = $wi_is_console;
            $_wi_state_room = function_exists( 'wi_request_surface_state_from_query' ) && in_array( wi_request_surface_state_from_query(), array('live', 'replay'), true );
            $is_live_watch_url = $_wi_state_room || (isset( $_GET['webinar'] ) || isset( $_GET['live'] )) && isset( $_GET['lid'] );
            // WI_LEGACY_ROOM_QUERY
            $should_load_live_cta_frontend = $is_live_watch_url && !($is_webinar_page || $is_alt_webinar_page) && (isset( $_GET['preview'] ) || isset( $_GET['watch_type'] ) || $_wi_state_room);
            if ( function_exists( 'wi_is_ty_wait_on_live_deep_link' ) && wi_is_ty_wait_on_live_deep_link( $webinar ) ) {
                $should_load_live_cta_frontend = false;
            }
            if ( $is_console_url ) {
                $localizeable_data['webinar_page'] = 'console';
            } elseif ( $should_load_live_cta_frontend && empty( $localizeable_data['webinar_page'] ) ) {
                $localizeable_data['webinar_page'] = 'webinar';
            }
            $localizeable_data['is_auto_login_enabled'] = $is_auto_login_enabled;
            $localizeable_data['is_user_registered'] = $is_user_registered;
            $localizeable_data['is_webinar_page'] = $is_webinar_page;
            $localizeable_data['is_alt_webinar_page'] = $is_alt_webinar_page;
            if ( $should_load_live_cta_frontend && $webinar && !empty( $webinar->id ) ) {
                if ( function_exists( 'webinarignition_master_switch_realtime_data' ) ) {
                    $localizeable_data = array_merge( $localizeable_data, webinarignition_master_switch_realtime_data( $webinar, $lead_id, 'webinar' ) );
                }
                if ( function_exists( 'wi_room_replay_has_video' ) ) {
                    $localizeable_data['replay_available'] = ( wi_room_replay_has_video( $webinar ) ? 1 : 0 );
                }
                if ( function_exists( 'wi_get_live_cta_inline_seed_for_lead' ) ) {
                    $localizeable_data = array_merge( $localizeable_data, wi_get_live_cta_inline_seed_for_lead( $webinar, $lead_id, null ) );
                }
                if ( current_user_can( 'manage_options' ) || current_user_can( 'edit_published_pages' ) ) {
                    $fabs = array();
                    // One source for the FAB row — this block used to rebuild
                    // wi_get_live_admin_fab_localize() inline and drifted from it.
                    if ( function_exists( 'wi_get_live_admin_fab_localize' ) ) {
                        $fabs = wi_get_live_admin_fab_localize( $webinar );
                    }
                    if ( !empty( $fabs ) ) {
                        $localizeable_data['wi_live_admin_fabs'] = $fabs;
                    }
                }
            }
            if ( $this->wi_minimal_sc_bundle ) {
                $frontend_dependencies = array('jquery');
            } elseif ( $needs_wp_editor_stack ) {
                $frontend_dependencies = ( wp_script_is( 'linkedin-platform', 'enqueued' ) ? array('jquery', 'linkedin-platform', 'wp-editor') : array('jquery', 'wp-editor') );
            } else {
                $frontend_dependencies = ( wp_script_is( 'linkedin-platform', 'enqueued' ) ? array('jquery', 'linkedin-platform') : array('jquery') );
            }
            global $pagenow;
            $screen = $pagenow;
            if ( $needs_wp_editor_stack ) {
                wp_enqueue_editor();
            }
            if ( !$this->wi_minimal_sc_bundle && $is_console_url ) {
                wp_enqueue_script(
                    'webinarignition-admin-dashboard',
                    WEBINARIGNITION_URL . 'assets/webinarignition-admin-dashboard.js',
                    // #WP-WAY: webinarignition_tz_js (jstimezonedetect) entfernt — das Dashboard
                    // ermittelt die Zeitzone über Intl.DateTimeFormat (kein jstz-Global mehr).
                    array('jquery'),
                    WEBINARIGNITION_VERSION,
                    array(
                        'in_footer' => true,
                    )
                );
                // Zeitzonen-Suche in der Konsole (Zeile nachtragen, Zeile anlegen, Import):
                // dieselbe Bedienung wie im Dashboard, ein gemeinsames Bauteil.
                wp_enqueue_script(
                    'wi-tz-search',
                    WEBINARIGNITION_URL . 'assets/wi-tz-search.js',
                    array('jquery', 'jquery-ui-autocomplete'),
                    WEBINARIGNITION_VERSION,
                    array(
                        'in_footer' => true,
                    )
                );
            }
            if ( $is_console_url && !$this->wi_minimal_sc_bundle && function_exists( 'wi_node_third_party_enabled' ) && wi_node_third_party_enabled() ) {
                wp_register_script(
                    'socket-io',
                    WEBINARIGNITION_URL . 'assets/socket.io.min.js',
                    array(),
                    null,
                    true
                );
                if ( !in_array( 'socket-io', $frontend_dependencies, true ) ) {
                    $frontend_dependencies[] = 'socket-io';
                }
            }
            wp_register_script(
                'webinarignition-frontend',
                WEBINARIGNITION_URL . 'assets/webinarignition-frontend.js',
                $frontend_dependencies,
                WEBINARIGNITION_VERSION,
                true
            );
            // 2026-09-19: contrast guard for builder/theme surfaces the server role system cannot
            // reach (late JS paint). Vanilla, no jQuery dep, only rewrites below-AA text colours.
            wp_register_script(
                'wi-contrast-guard',
                WEBINARIGNITION_URL . 'assets/wi-contrast-guard.js',
                array(),
                WEBINARIGNITION_VERSION,
                true
            );
            if ( $needs_wp_editor_stack ) {
                wp_enqueue_media();
            }
            if ( $needs_wp_editor_stack ) {
                wp_register_script(
                    'webinarignition-live-cta-manager',
                    WEBINARIGNITION_URL . 'assets/webinarignition-live-cta-manager.js',
                    array('jquery', 'wp-editor', 'wp-tinymce'),
                    WEBINARIGNITION_VERSION,
                    true
                );
            }
            wp_register_script(
                'webinarignition-webinar-inline',
                WEBINARIGNITION_URL . 'assets/webinarignition-webinar-inline.js',
                array('jquery'),
                WEBINARIGNITION_VERSION,
                true
            );
            wp_register_script(
                'webinarignition-webinar-cta-frontend',
                WEBINARIGNITION_URL . 'assets/webinarignition-cta-live-frontend-a312.js',
                array('jquery', 'socket-io'),
                // #Asset-Cache (Tobias 15.10.2026): dieselbe Datei wird auch in
                // inc/assets/class-common-scripts.php registriert — dort MIT Fingerprint
                // (filemtime). WordPress behaelt die ERSTE Registrierung, und diese hier stand
                // zuerst in der Warteschlange: der Browser bekam die Fassung mit `?ver=4.24.0`
                // aus dem Cache und sah den Fix nicht. Beide Stellen tragen jetzt denselben
                // Fingerprint — dann kann die Reihenfolge nichts mehr ausmachen.
                ( function_exists( 'wi_fingerprint_asset_version' ) ? wi_fingerprint_asset_version( 'assets/webinarignition-cta-live-frontend-a312.js' ) : WEBINARIGNITION_VERSION ),
                true
            );
            wp_localize_script( 'webinarignition-frontend', 'WEBINARIGNITION', apply_filters( 'webinarignition_frontend_localizeable_scripts', array_merge( $this->webinarignition_get_default_localizeable(), $localizeable_data ) ) );
            $localizeable_data['can_use_multi_cta'] = false;
            // Add custom dropdown items for live CTA manager
            $custom_dropdown_items = array();
            // Check if we're in console mode and have webinar data
            if ( $wi_is_console ) {
                $webinar_id = absint( get_query_var( 'webinar_id' ) );
                // #A2134: same reason as above — the pretty console URL carries wi_console_id.
                if ( $webinar_id < 1 && function_exists( 'wi_console_resolve_request' ) ) {
                    $webinar_id = (int) wi_console_resolve_request();
                }
                $webinar = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
                if ( $webinar && isset( $webinar->ar_fields_order ) ) {
                    $custom_dropdown_items = wi_merge_tag_dropdown_items( $webinar, 'cta' );
                }
            }
            // Fallback to default items if no webinar-specific data
            if ( empty( $custom_dropdown_items ) ) {
                $custom_dropdown_items = wi_merge_tag_dropdown_items( null, 'cta' );
            }
            $localizeable_data['custom_dropdown_items'] = $custom_dropdown_items;
            if ( $needs_wp_editor_stack ) {
                wp_localize_script( 'webinarignition-live-cta-manager', 'WEBINARIGNITION', apply_filters( 'webinarignition_frontend_localizeable_scripts', array_merge( $this->webinarignition_get_default_localizeable(), $localizeable_data ) ) );
            }
            // The WEBINARIGNITION payload is localized once on `webinarignition-frontend`
            // (which every frontend page enqueues); registration-page.js and the other
            // consumer scripts read window.WEBINARIGNITION, so a second copy here only
            // doubled the ~123 KB inline JSON per page. `webinarignition_registration_js`
            // declares `webinarignition-frontend` as a dependency to keep the print order.
            wp_localize_script( 'webinarignition-webinar-inline', 'WEBINARIGNITION', apply_filters( 'webinarignition_frontend_localizeable_scripts', array_merge( $this->webinarignition_get_default_localizeable(), $localizeable_data ) ) );
            wp_localize_script( 'webinarignition-webinar-cta-frontend', 'WEBINARIGNITION', apply_filters( 'webinarignition_frontend_localizeable_scripts', array_merge( $this->webinarignition_get_default_localizeable(), $localizeable_data ) ) );
            global $post;
            // if ( 'auto_register' === get_query_var( 'webinarignition_page' ) || webinarignition_is_webinar_common_page() ) {
            if ( 'auto_register' === get_query_var( 'webinarignition_page' ) ) {
                wp_enqueue_script(
                    'webinarignition-auto-register',
                    WEBINARIGNITION_URL . 'assets/webinarignition-auto-register.js',
                    array('jquery'),
                    WEBINARIGNITION_VERSION,
                    true
                );
                wp_localize_script( 'webinarignition-auto-register', 'WEBINARIGNITION', apply_filters( 'webinarignition_auto_reg_localizeable_scripts', array_merge( $this->webinarignition_get_default_localizeable(), $localizeable_data ) ) );
            }
            wp_enqueue_script( 'webinarignition-frontend' );
            wp_enqueue_script( 'wi-contrast-guard' );
            if ( $needs_wp_editor_stack ) {
                wp_enqueue_script( 'webinarignition-live-cta-manager' );
            }
            if ( $should_load_live_cta_frontend || $needs_wp_editor_stack ) {
                if ( function_exists( 'wi_enqueue_advanced_iframe_parent_assets' ) ) {
                    wi_enqueue_advanced_iframe_parent_assets();
                }
            }
            if ( $should_load_live_cta_frontend ) {
                wp_enqueue_script( 'webinarignition-webinar-inline' );
                wp_enqueue_script(
                    'socket-io',
                    WEBINARIGNITION_URL . 'assets/socket.io.min.js',
                    array(),
                    null,
                    true
                );
                global $wp_scripts;
                if ( isset( $wp_scripts->registered['webinarignition-webinar-cta-frontend'] ) && wp_script_is( 'ai-external-js', 'registered' ) ) {
                    $wp_scripts->registered['webinarignition-webinar-cta-frontend']->deps[] = 'ai-js';
                    $wp_scripts->registered['webinarignition-webinar-cta-frontend']->deps[] = 'ai-external-js';
                }
                wp_enqueue_script( 'webinarignition-webinar-cta-frontend' );
            }
            $registration_scripts = false;
            if ( $registration_scripts ) {
                wp_enqueue_script( 'registration-scripts' );
            }
            $this->webinarignition_load_webinar_page_scripts();
            do_action( 'webinarignition_after_frontend_scripts' );
            if ( !empty( $wi_frontend_locale_webinar ) ) {
                WebinarignitionManager::webinarignition_restore_locale( $wi_frontend_locale_webinar );
            }
        }

        public function webinarignition_load_registration_page_scripts( $webinar_data, $template_number, $dynamically_generated_css ) {
            // <head> css
            // A1110/P1: GB/native registration rendering (placeholder + native-theme paths) must not
            // load the HC Bootstrap/Foundation stack — HC (legacy / hc_sc_custom) still needs it here.
            $wi_reg_campaign_id = ( isset( $webinar_data->id ) ? absint( $webinar_data->id ) : absint( get_query_var( 'webinar_id' ) ) );
            $wi_reg_page_mode = ( function_exists( 'wi_get_page_mode' ) ? (string) wi_get_page_mode( $wi_reg_campaign_id ) : '' );
            $wi_reg_is_gb_native = function_exists( 'wi_is_gb' ) && wi_is_gb( $wi_reg_campaign_id ) || function_exists( 'webinarignition_wi_page_use_native_theme_assets' ) && webinarignition_wi_page_use_native_theme_assets() || 'gutenberg' === $wi_reg_page_mode || 0 === strpos( $wi_reg_page_mode, 'gb_' );
            // The same one truth the body gate reads: the HC asset bundle belongs to the HC special
            // path (HC-typed campaign, legacy pipeline on). This closes the earlier half state from
            // the other side too: a page whose body is skipped can never leave Bootstrap/Foundation/
            // Font Awesome behind, and a GB page never got them anyway (wi_is_gb above).
            $wi_reg_hc_legacy = function_exists( 'wi_hc_legacy_should_render' ) && wi_hc_legacy_should_render( $wi_reg_campaign_id );
            if ( !$wi_reg_is_gb_native && $wi_reg_hc_legacy ) {
                wp_enqueue_style( 'webinarignition_bootstrap' );
                wp_enqueue_style( 'webinarignition_foundation' );
                // #FAFREE: Font Awesome stays with the HC/legacy registration stack; GB/native pages render inline SVG.
                wp_enqueue_style( 'webinarignition_font-awesome' );
            }
            // #TEMPO-BEDINGT (2026-09-10): intl-tel-input's CSS (18.9 KB) is only needed when
            // this registration form actually renders the `.wi_phone_number` field — same
            // trigger as the conditional JS further down.
            if ( function_exists( 'wi_registration_requires_phone_field' ) && wi_registration_requires_phone_field( $webinar_data ) ) {
                wp_enqueue_style( 'webinarignition_intlTelInput' );
            }
            wp_enqueue_style( 'webinarignition_main' );
            wp_enqueue_style( 'webinarignition_css_utils' );
            wp_enqueue_style( 'webinarignition_ss' );
            // Stripe-Kassenkarte auf den klassischen Templates (2026-10-17, Prüfer-Fund 2):
            // `wi-sc-form.css` wird hier nicht geladen, das Kartenfeld blieb deshalb bei
            // Stripe-Standard (16.8–24px hoch neben 52px Textfeldern). Eigene, kleine Datei;
            // nur für bezahlte Stripe-Kampagnen.
            if ( 'paid' === (( isset( $webinar_data->paid_status ) ? $webinar_data->paid_status : '' )) && function_exists( 'webinarignition_usingStripePaymentOption' ) && webinarignition_usingStripePaymentOption( $webinar_data ) ) {
                if ( !wp_style_is( 'wi_paid_checkout', 'registered' ) ) {
                    wp_register_style(
                        'wi_paid_checkout',
                        WEBINARIGNITION_URL . 'inc/lp/css/wi-paid-checkout.css',
                        array(),
                        WEBINARIGNITION_VERSION
                    );
                }
                wp_enqueue_style( 'wi_paid_checkout' );
            }
            if ( '02' === $template_number || '03' === $template_number ) {
                wp_enqueue_style( 'webinarignition_ss' );
            }
            // `video_and_animation` (Tobias 2026-09-30) plays the SAME video player on top, so it
            // needs the same player CSS/JS as the plain `video` type. The animation brings its own
            // assets (wi_reg_hero_maybe_enqueue_assets). Name lives in
            // wi_cta_type_is_video_and_animation() (inc/wi-reg-hero.php).
            $wi_reg_cta_renders_video = empty( $webinar_data->lp_cta_type ) || 'video' === $webinar_data->lp_cta_type || function_exists( 'wi_cta_type_is_video_and_animation' ) && wi_cta_type_is_video_and_animation( $webinar_data->lp_cta_type );
            if ( $wi_reg_cta_renders_video && !empty( $webinar_data->lp_cta_video_url ) ) {
                wp_enqueue_style( 'webinarignition_video_css' );
            }
            // <head> js
            // #TEMPO-LADELAST 10: moment.js was forced here too; nothing in the registration JS
            // stack calls moment() (luxon + Intl handle date/timezone work) — see the matching
            // note at wi-frontend-functions.php webinarignition_js_utils registration.
            wp_enqueue_script( 'webinarignition_js_utils' );
            wp_enqueue_script( 'webinarignition_cookie_js' );
            // footer scripts — same condition as the player CSS above, computed once there.
            if ( $wi_reg_cta_renders_video && !empty( $webinar_data->lp_cta_video_url ) ) {
                wp_enqueue_script( 'webinarignition_video_js' );
            }
            // #TEMPO-BEDINGT (2026-09-10): intl-tel-input / luxon only when this campaign
            // actually needs them — same trigger helpers as the shortcode path (see
            // inc/Functions/extra_functions.php). A live campaign with a fixed slot and no
            // phone field loads neither; the JS stack degrades cleanly without them.
            if ( function_exists( 'wi_registration_requires_phone_field' ) && wi_registration_requires_phone_field( $webinar_data ) ) {
                wp_enqueue_script( 'webinarignition_intlTelInput_js' );
            }
            wp_enqueue_script( 'webinarignition_frontend_js' );
            if ( function_exists( 'wi_registration_requires_evergreen_dates' ) && wi_registration_requires_evergreen_dates( $webinar_data ) ) {
                wp_enqueue_script( 'webinarignition_luxon_js' );
            }
            if ( !empty( $dynamically_generated_css ) ) {
                wp_add_inline_style( 'webinarignition_main', esc_html( $dynamically_generated_css ) );
            }
            if ( !empty( $webinar_data->custom_lp_css ) ) {
                wp_add_inline_style( 'webinarignition_main', $webinar_data->custom_lp_css );
            }
            if ( !empty( $webinar_data->custom_lp_js ) ) {
                wp_add_inline_script( 'wi_js_utils', $webinar_data->custom_lp_js );
            }
            if ( !empty( $webinar_data->stripe_publishable_key ) ) {
                wp_enqueue_script( 'webinarignition_stripe_js' );
                // Stripe.js v3 (PaymentIntents): the key is read by the page script as window.WI_STRIPE_PK.
                wp_add_inline_script( 'webinarignition_stripe_js', 'window.WI_STRIPE_PK=' . wp_json_encode( $webinar_data->stripe_publishable_key ) . ';' );
            }
            // JS-1: see class.WebinarignitionPowerupsShortcodes.php — same dead `var paid_code`
            // inline script removed here, same reasons.
            $wi_parsed = webinarignition_parse_registration_page_data( get_query_var( 'webinar_id' ), $webinar_data );
            $isSigningUpWithFB = false;
            $fbUserData = array();
            if ( !empty( $webinar_data->fb_id ) && !empty( $webinar_data->fb_secret ) && isset( $_GET['code'] ) ) {
                include 'lp/fbaccess.php';
                /**
                 * @var $user_info
                 */
                $isSigningUpWithFB = true;
                $fbUserData['name'] = $user_info['name'];
                $fbUserData['email'] = $user_info['email'];
            }
            $wi_parsed['isSigningUpWithFB'] = $isSigningUpWithFB;
            $wi_parsed['fbUserData'] = $fbUserData;
            $wi_campaign_id = ( isset( $webinar_data->id ) ? absint( $webinar_data->id ) : absint( get_query_var( 'webinar_id' ) ) );
            $wi_json = wp_json_encode( $wi_parsed, JSON_HEX_APOS );
            $window_webinarignition = 'window.wiRegistrationCampaigns=window.wiRegistrationCampaigns||{};';
            if ( $wi_campaign_id > 0 ) {
                $window_webinarignition .= 'window.wiRegistrationCampaigns["' . $wi_campaign_id . '"]=' . $wi_json . ';';
            }
            $window_webinarignition .= 'window.webinarignition = ' . $wi_json . ';';
            wp_enqueue_script( 'webinarignition_registration_js' );
            wp_add_inline_script( 'webinarignition_registration_js', $window_webinarignition, 'before' );
            // #A1UTMSRC: registration-page.js reads wiRegJS.source_map to derive a utm_source
            // from document.referrer when the URL carries none. The standard registration path
            // must localize it too (the shortcode path localizes the same map), so one mapping
            // serves both — otherwise facebook.com would arrive as the bare host here.
            wp_localize_script( 'webinarignition_registration_js', 'wiRegJS', array(
                'ajax_nonce' => wp_create_nonce( 'webinarignition_ajax_nonce' ),
                'source_map' => ( function_exists( 'wi_source_referrer_map' ) ? wi_source_referrer_map() : array() ),
            ) );
            // P102 funnel: reg-page reach beacon (unique deduped server-side, exactly once per
            // request across the HC and GB registration paths).
            if ( function_exists( 'wi_funnel_enqueue_beacon' ) ) {
                wi_funnel_enqueue_beacon( $wi_campaign_id );
            }
            // A050: auto-inject EU GDPR script removed  -  use admin contextual hints + optional form setting.
        }

        public function webinarignition_load_webinar_closed_page_header_scripts( $webinar_data ) {
            // #A1348 (2026-07-29): assets/webinarignition-webinar-closed.js was registered and
            // enqueued here but has never existed — not in the repository history, not on any
            // server (measured: the file 404s, the stylesheet next to it serves 200). So every
            // participant who reached the "webinar has ended" page fired one dead request. The
            // stylesheet below is real and stays; nothing depends on the script handle (checked
            // repo-wide: no dependency array, no wp_localize_script, no wp_add_inline_script).
            wp_register_style(
                'webinarignition-webinar-closed',
                WEBINARIGNITION_URL . 'assets/webinarignition-webinar-closed.css',
                '',
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_enqueue_style( 'webinarignition-webinar-closed' );
        }

        public function webinarignition_load_thank_you_page_inline_scripts() {
            wp_enqueue_script(
                'webinarignition-thank-you-page',
                WEBINARIGNITION_URL . 'assets/webinarignition-thank-you-page.js',
                array('jquery'),
                WEBINARIGNITION_VERSION,
                true
            );
        }

        public function webinarignition_load_order_track_from_leads_script() {
            $webinar_id = absint( get_query_var( 'webinar_id' ) );
            $webinar_id = ( !empty( $_GET['trkorder'] ) ? trim( $_GET['trkorder'] ) : $webinar_id );
            if ( !$webinar_id ) {
                return;
            }
            wp_enqueue_script(
                'webinarignition-order-track',
                WEBINARIGNITION_URL . 'assets/webinarignition-order-track.js',
                array('jquery'),
                WEBINARIGNITION_VERSION,
                true
            );
        }

        public function webinarignition_load_thankyou_cp_preview_scripts( $webinar ) {
            if ( !empty( $webinar->custom_ty_js ) ) {
                wp_add_inline_script( 'webinarignition-frontend', $webinar->custom_ty_js );
            }
            if ( !empty( $webinar->custom_ty_css ) ) {
                wp_add_inline_style( 'webinarignition-frontend', $webinar->custom_ty_css );
            }
        }

        public function webinarignition_load_webinar_page_scripts() {
            $webinar_page = get_query_var( 'webinarignition_page' );
            add_action( 'webinarignition_webinar_closed_before_head', array($this, 'webinarignition_load_webinar_closed_page_header_scripts') );
            add_action( 'webinarignition_thankyou_cp_page_header', array($this, 'webinarignition_load_thankyou_cp_preview_scripts') );
            switch ( $webinar_page ) {
                case 'registration':
                    add_action(
                        'webinarignition/webinar_page_header',
                        array($this, 'webinarignition_load_registration_page_scripts'),
                        10,
                        3
                    );
                    break;
                case 'auto_register':
                    break;
                case 'preview_auto_thankyou':
                    $this->webinarignition_load_thank_you_page_inline_scripts();
                    break;
                case 'closed':
                    $this->webinarignition_load_webinar_closed_page_header_scripts( null );
                    break;
                default:
            }
        }

        /**
         * Participant attend sentinel (Option A): passive retries on live-ish watch URLs.
         *
         * Covers HCR gateway pages and embed-only streams where player hooks never fire.
         */
        public function wi_enqueue_participant_attend_sentinel_once() {
            if ( is_admin() ) {
                return;
            }
            $lid = ( isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : '' );
            if ( '' === $lid ) {
                return;
            }
            // The thank-you/confirmation surface carries `webinar=1` and the same lid, so it
            // passed the room check and marked a registrant as attended without any webinar
            // (Michael, 2026-11-04: 10 of 12 came from the thank-you link). Never here.
            if ( isset( $_GET['confirmed'] ) || isset( $_GET['thankyou'] ) ) {
                return;
            }
            // Thank-you URLs often include empty `webinar=` / `watch_type=`; isset() is still true; require non-empty values
            // for those keys. Live join URLs use `?live` / `?live=1` or wi_state=live|replay.
            $live_flag = isset( $_GET['live'] );
            // WI_LEGACY_ROOM_QUERY
            $webinar_param = ( isset( $_GET['webinar'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['webinar'] ) ) : '' );
            $watch_type = ( isset( $_GET['watch_type'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['watch_type'] ) ) : '' );
            $_wi_state_room = function_exists( 'wi_request_surface_state_from_query' ) && in_array( wi_request_surface_state_from_query(), array('live', 'replay'), true );
            $watch = $_wi_state_room || $live_flag || '' !== $webinar_param || '' !== $watch_type;
            if ( !$watch ) {
                return;
            }
            // Avoid double-firing only where the legacy stack really carries the attendance
            // timer: webinarignition-webinar-inline.js runs its 30-second timer exclusively on
            // real webinar pages (is_webinar_page). On block/master-switch rooms the file is
            // enqueued but prints nothing, so the old unconditional skip left the room with no
            // writer at all (Michael, 04.11.2026: 55 room opens, 0 attended).
            $wi_inline_carries_attend = 'webinar' === (string) get_query_var( 'webinarignition_page' ) && (wp_script_is( 'webinarignition-webinar-inline', 'enqueued' ) || wp_script_is( 'webinarignition-webinar-inline', 'done' ));
            if ( $wi_inline_carries_attend ) {
                return;
            }
            $webinar_id = absint( get_query_var( 'webinar_id' ) );
            if ( $webinar_id < 1 ) {
                $webinar_id = absint( get_query_var( 'wi_webinar_id' ) );
            }
            // Room links carry the campaign as ?wi_id= (block/master-switch rooms). Without this
            // fallback the sentinel found no campaign and never loaded (Michael, 04.11.2026).
            if ( $webinar_id < 1 && isset( $_GET['wi_id'] ) ) {
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $webinar_id = absint( wp_unslash( $_GET['wi_id'] ) );
            }
            global $post;
            $post_id_for_meta = ( $post instanceof WP_Post ? (int) $post->ID : (int) get_queried_object_id() );
            // #A1206: HC pages use webinarignitionx_*; GB may use _wi_high_capacity_gb_campaign_id.
            if ( $webinar_id < 1 && $post_id_for_meta > 0 ) {
                foreach ( array('webinarignitionx_webinar_id', 'webinarignitionx_meta_box_select', '_wi_high_capacity_gb_campaign_id') as $wi_meta_key ) {
                    $webinar_id = absint( get_post_meta( $post_id_for_meta, $wi_meta_key, true ) );
                    if ( $webinar_id > 0 ) {
                        break;
                    }
                }
            }
            if ( $webinar_id < 1 && !empty( $GLOBALS['webinar_id'] ) ) {
                $webinar_id = absint( $GLOBALS['webinar_id'] );
            }
            if ( $webinar_id < 1 || !class_exists( 'WebinarignitionManager' ) ) {
                return;
            }
            $webinar = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
            if ( empty( $webinar ) ) {
                return;
            }
            if ( !defined( 'WEBINARIGNITION_URL' ) || !defined( 'WEBINARIGNITION_VERSION' ) ) {
                return;
            }
            $block = 0;
            // #A2134: console detection via the canonical helper — the pretty URL has no ?console.
            $wi_is_console = ( function_exists( 'wi_console_is_request' ) ? wi_console_is_request() : isset( $_GET['console'] ) );
            if ( $wi_is_console || isset( $_GET['preview'] ) || isset( $_GET['preview-webinar'] ) ) {
                $block = 1;
            }
            wp_register_script(
                'wi_participant_attend_once',
                WEBINARIGNITION_URL . 'assets/wi-participant-attend-once.js',
                array('jquery'),
                WEBINARIGNITION_VERSION,
                true
            );
            wp_localize_script( 'wi_participant_attend_once', 'WI_PARTICIPANT_ATTEND', array(
                'ajax_url'   => admin_url( 'admin-ajax.php' ),
                'nonce'      => wp_create_nonce( 'webinarignition_ajax_nonce' ),
                'webinar_id' => (int) $webinar_id,
                'lead_id'    => $lid,
                'block'      => (int) $block,
            ) );
            wp_enqueue_script( 'wi_participant_attend_once' );
        }

        /**
         * Stream scroll layer: makes the page scroll under a cross-origin player.
         *
         * A cross-origin iframe (100ms, Daily, a plain embed) keeps every wheel and touch gesture
         * for its own document, so a room whose player fills the screen can only be scrolled from
         * the thin strip beside it (measured in Chromium, 05.11.2026; Tobias: "man kann nur im
         * Titel scrollen"). The layer is 3 KB and does nothing when the room has no iframe.
         *
         * @return void
         */
        public function wi_enqueue_stream_scroll_once() {
            if ( is_admin() || !defined( 'WEBINARIGNITION_URL' ) ) {
                return;
            }
            $is_room = false;
            $page = (string) get_query_var( 'webinarignition_page' );
            if ( in_array( $page, array('webinar', 'replay', 'auto_register'), true ) ) {
                $is_room = true;
            }
            if ( function_exists( 'wi_request_surface_state_from_query' ) ) {
                $state = (string) wi_request_surface_state_from_query();
                if ( in_array( $state, array('live', 'replay'), true ) ) {
                    $is_room = true;
                }
            }
            // Block/master-switch rooms carry the campaign as ?wi_id=, legacy links as ?live.
            if ( !$is_room && (isset( $_GET['wi_id'] ) || isset( $_GET['live'] ) || isset( $_GET['watch_type'] )) ) {
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $is_room = true;
            }
            if ( !$is_room ) {
                return;
            }
            $ver = ( function_exists( 'wi_fingerprint_asset_version' ) ? wi_fingerprint_asset_version( 'assets/wi-stream-scroll.js' ) : (( defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1' )) );
            wp_enqueue_script(
                'wi-stream-scroll',
                WEBINARIGNITION_URL . 'assets/wi-stream-scroll.js',
                array(),
                $ver,
                true
            );
            wp_localize_script( 'wi-stream-scroll', 'wiStreamScrollL10n', array(
                'label' => __( 'Scroll page', 'webinar-ignition' ),
            ) );
        }

        /**
         * Use a slimmer script stack on custom/global shortcode surfaces that only reference peripheral WI tags (grid/footer).
         *
         * @return bool
         */
        private static function wi_should_use_minimal_frontend_bundle() {
            if ( !defined( 'WI_ASSET_NEEDED' ) || !WI_ASSET_NEEDED ) {
                return false;
            }
            if ( !defined( 'WI_ASSET_MODE' ) || !defined( 'WI_ASSET_TAGS' ) ) {
                return false;
            }
            $mode = (string) WI_ASSET_MODE;
            if ( !in_array( $mode, array('gb_sc_custom', 'global_sc'), true ) ) {
                return false;
            }
            $tags = array_values( array_map( 'strval', (array) WI_ASSET_TAGS ) );
            $heavy = array('wi_webinar_block', 'wi_flow');
            if ( array_intersect( $tags, $heavy ) ) {
                return false;
            }
            $allowed = array('wi_grid', 'webinarignition_footer');
            foreach ( $tags as $t ) {
                if ( !in_array( $t, $allowed, true ) ) {
                    return false;
                }
            }
            return !empty( $tags );
        }

        /**
         * Use the participant form stack without WP editor/media assets on anonymous registration pages.
         *
         * @return bool
         */
        private static function wi_should_use_minimal_registration_bundle() {
            if ( is_admin() || is_user_logged_in() || !is_singular( 'page' ) ) {
                return false;
            }
            $webinar_page = get_query_var( 'webinarignition_page' );
            if ( in_array( (string) $webinar_page, array('webinar', 'console', 'replay'), true ) ) {
                return false;
            }
            // #A2134: console detection via the canonical helper — the pretty URL has no ?console.
            if ( (( function_exists( 'wi_console_is_request' ) ? wi_console_is_request() : isset( $_GET['console'] ) )) || isset( $_GET['live'] ) ) {
                return false;
            }
            $post_id = (int) get_queried_object_id();
            if ( $post_id <= 0 ) {
                return false;
            }
            $asset_mode = ( defined( 'WI_ASSET_MODE' ) ? (string) WI_ASSET_MODE : '' );
            $asset_tags = ( defined( 'WI_ASSET_TAGS' ) ? (array) WI_ASSET_TAGS : array() );
            if ( 'gb_sc_custom' === $asset_mode && in_array( 'wi_webinar_block', $asset_tags, true ) ) {
                return true;
            }
            $campaign_id = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
            if ( $campaign_id <= 0 ) {
                $campaign_id = (int) get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true );
            }
            if ( $campaign_id > 0 && function_exists( 'wi_campaign_uses_hc_bootstrap' ) && wi_campaign_uses_hc_bootstrap( $campaign_id ) ) {
                return false;
            }
            $content = (string) get_post_field( 'post_content', $post_id, 'raw' );
            if ( preg_match( '/\\[\\s*wi_webinar_block\\b/i', $content ) ) {
                return true;
            }
            return function_exists( 'webinarignition_is_fse_wi_landing_context' ) && webinarignition_is_fse_wi_landing_context( $post_id );
        }

    }

}
//end if