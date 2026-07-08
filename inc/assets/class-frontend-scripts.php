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
            add_filter(
                'script_loader_tag',
                array(self::$instance, 'add_data_jetpack_boost_tag'),
                10,
                2
            );
            // add_filter('tiny_mce_before_init', array( self::$instance, 'tiny_mce_before_init_frontend' ) );
            return self::$instance;
        }

        function add_data_jetpack_boost_tag( $src, $handle ) {
            if ( function_exists( 'wi_is_wi_participant_page' ) && wi_is_wi_participant_page() ) {
                $no_optimize_handles = array(
                    'jquery',
                    'jquery-core',
                    'moment',
                    'webinarignition_luxon_js',
                    'wi_evergreen_dates_js',
                    'webinarignition_registration_js',
                    'webinarignition_frontend_js',
                    'webinarignition_after_footer_js',
                    'webinarignition_countdown_js',
                    'webinarignition-frontend'
                );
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
                'translations' => array(
                    'verify_email'                         => esc_html__( 'Please enter a valid email address', 'webinar-ignition' ),
                    'email_required'                       => esc_html__( 'Email required', 'webinar-ignition' ),
                    'email_real_access'                    => esc_html__( 'Please use a real email address for your webinar access.', 'webinar-ignition' ),
                    'disposable_email_message'             => esc_html__( 'Please use a real email address. Temporary email services are not allowed.', 'webinar-ignition' ),
                    'bot_submission'                       => esc_html__( 'This could be a bot registration, please open the link in the mail in a different browser.', 'webinar-ignition' ),
                    'answer_sent_successfully'             => esc_html__( 'Your answer was successfully sent', 'webinar-ignition' ),
                    'something_went_wrong'                 => esc_html__( 'Something went wrong', 'webinar-ignition' ),
                    'text_saving'                          => esc_html__( 'Save', 'webinar-ignition' ),
                    'save_broadcast'                       => esc_html__( 'Saved Broadcast Message Settings', 'webinar-ignition' ),
                    'save_on_air'                          => esc_html__( 'Save', 'webinar-ignition' ),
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
                    'relay_third_party_off'                => esc_html__( 'Third-party relay disabled — WordPress polling only.', 'webinar-ignition' ),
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
                ),
                'assets'       => array(
                    'watermark' => esc_url( WEBINARIGNITION_URL . 'images/watermark-webinar.png' ),
                ),
                'ip'           => esc_html( sanitize_text_field( $_SERVER['REMOTE_ADDR'] ) ),
                'current_time' => current_time( 'mysql' ),
            );
            $show_advance_iframe_message = true;
            $localizeable_data['show_advance_iframe_message'] = $show_advance_iframe_message;
            $needs_wp_editor_stack = !$this->wi_minimal_sc_bundle && isset( $_GET['console'] );
            $should_load_live_cta_frontend = false;
            $webinar_id = absint( get_query_var( 'webinar_id' ) );
            if ( $webinar_id < 1 && is_singular( 'page' ) && function_exists( 'wi_ty_resolve_campaign_id_for_post' ) ) {
                $webinar_id = (int) wi_ty_resolve_campaign_id_for_post( (int) get_queried_object_id() );
            }
            $webinar = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
            $applang = ( isset( $webinar->webinar_lang ) ? $webinar->webinar_lang : '' );
            if ( $webinar ) {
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
                            $label = ( !empty( $webinar->lp_optin_privacy_policy ) ? $webinar->lp_optin_privacy_policy : __( 'Have read and understood our Privacy Policy', 'webinar-ignition' ) );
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
            if ( !isset( $field_labels['webinar_timezone'] ) ) {
                $field_labels['webinar_timezone'] = 'webinar_timezone';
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
                if ( in_array( $field_name, $show_label ) ) {
                    $export_labels[] = $label;
                    $export_map_fields[] = array(
                        'key'   => $field_name,
                        'label' => $label,
                    );
                } else {
                    $export_labels[] = $field_name;
                    $export_map_fields[] = array(
                        'key'   => $field_name,
                        'label' => $field_name,
                    );
                }
            }
            $localizeable_data['webinar_map_labels'] = $export_labels;
            $localizeable_data['webinar_map_fields'] = $export_map_fields;
            if ( $webinar ) {
                $webinar_record = WebinarignitionManager::webinarignition_get_webinar_record_by_id( $webinar_id );
                $localizeable_data['webinar_record'] = $webinar_record;
                $localizeable_data['webinar'] = $webinar;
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
            if ( $webinar && property_exists( $webinar, 'webinar_date' ) && !webinarignition_is_auto( $webinar ) && isset( $webinar->paid_status ) && 'paid' === $webinar->paid_status ) {
                $localizeable_data['paid_code'] = array(
                    'code' => $webinar->paid_code,
                );
            }
            $lead_id = ( !empty( $_GET['lid'] ) ? sanitize_text_field( $_GET['lid'] ) : '' );
            if ( !empty( $lead_id ) ) {
                $lead_info = webinarignition_get_lead_info( $lead_id, $webinar, false );
                $localizeable_data['lead_id'] = $lead_id;
                $localizeable_data['lead_info'] = $lead_info;
            }
            $is_auto_login_enabled = get_option( 'webinarignition_registration_auto_login', 1 ) == 1;
            $is_user_registered = $webinar && Webinar_Ignition_Helper::webinarignition_is_user_registered_on_this_webinar( $webinar->id, $lead_id ) || is_user_logged_in();
            $is_webinar_page = get_query_var( 'webinarignition_page' ) === 'webinar';
            $is_alt_webinar_page = isset( $webinarignition_page ) && 'webinar' === $webinarignition_page;
            $is_console_url = isset( $_GET['console'] );
            $is_live_watch_url = (isset( $_GET['webinar'] ) || isset( $_GET['live'] )) && isset( $_GET['lid'] );
            $should_load_live_cta_frontend = $is_live_watch_url && !($is_webinar_page || $is_alt_webinar_page) && (isset( $_GET['preview'] ) || isset( $_GET['watch_type'] ));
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
                if ( function_exists( 'wi_get_live_cta_inline_seed_for_lead' ) ) {
                    $localizeable_data = array_merge( $localizeable_data, wi_get_live_cta_inline_seed_for_lead( $webinar, $lead_id, null ) );
                }
                if ( current_user_can( 'manage_options' ) || current_user_can( 'edit_published_pages' ) ) {
                    $fabs = array();
                    if ( current_user_can( 'edit_theme_options' ) && class_exists( 'WebinarIgnition_Theme_Manager' ) ) {
                        $fabs['styles_url'] = WebinarIgnition_Theme_Manager::get_wi_site_editor_styles_url();
                        $fabs['styles_label'] = __( 'Edit colours (Site Editor → Styles)', 'webinar-ignition' );
                    }
                    if ( current_user_can( 'manage_options' ) ) {
                        $fabs['settings_url'] = admin_url( 'admin.php?page=webinarignition-dashboard&id=' . absint( $webinar->id ) );
                        $fabs['settings_label'] = __( 'Webinar settings', 'webinar-ignition' );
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
            if ( !$this->wi_minimal_sc_bundle && isset( $_GET['console'] ) ) {
                wp_enqueue_script(
                    'webinarignition-admin-dashboard',
                    WEBINARIGNITION_URL . 'assets/webinarignition-admin-dashboard.js',
                    array('jquery', 'webinarignition_tz_js'),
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
                WEBINARIGNITION_VERSION,
                true
            );
            wp_localize_script( 'webinarignition-frontend', 'WEBINARIGNITION', apply_filters( 'webinarignition_frontend_localizeable_scripts', array_merge( $this->webinarignition_get_default_localizeable(), $localizeable_data ) ) );
            $localizeable_data['can_use_multi_cta'] = false;
            // Add custom dropdown items for live CTA manager
            $custom_dropdown_items = array();
            // Check if we're in console mode and have webinar data
            if ( isset( $_GET['console'] ) ) {
                $webinar_id = absint( get_query_var( 'webinar_id' ) );
                $webinar = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
                if ( $webinar && isset( $webinar->ar_fields_order ) ) {
                    $custom_dropdown_items = array(
                        array(
                            'text'  => 'Webinar join button',
                            'value' => '{LINK}',
                        ),
                        array(
                            'text'  => 'Join button (custom label)',
                            'value' => '{LINK:Join now}',
                        ),
                        array(
                            'text'  => 'Webinar URL',
                            'value' => '{WEBINARURL}',
                        ),
                        array(
                            'text'  => 'Webinar Description',
                            'value' => '{WEBINARDESC}',
                        ),
                        array(
                            'text'  => 'Date',
                            'value' => '{DATE}',
                        ),
                        array(
                            'text'  => 'Title',
                            'value' => '{TITLE}',
                        ),
                        array(
                            'text'  => 'Host',
                            'value' => '{HOST}',
                        ),
                        array(
                            'text'  => 'Full Name',
                            'value' => '{FULLNAME}',
                        )
                    );
                    foreach ( $webinar->ar_fields_order as $_field ) {
                        switch ( $_field ) {
                            case 'ar_name':
                                $custom_dropdown_items[] = array(
                                    'text'  => 'First Name',
                                    'value' => '{FIRSTNAME}',
                                );
                                break;
                            case 'ar_lname':
                                $custom_dropdown_items[] = array(
                                    'text'  => 'Last Name',
                                    'value' => '{LASTNAME}',
                                );
                                break;
                            case 'ar_email':
                                $custom_dropdown_items[] = array(
                                    'text'  => 'Email Address',
                                    'value' => '{EMAIL}',
                                );
                                break;
                            case 'ar_phone':
                                $custom_dropdown_items[] = array(
                                    'text'  => 'Phone No',
                                    'value' => '{PHONENUM}',
                                );
                                break;
                            case 'ar_salutation':
                                $custom_dropdown_items[] = array(
                                    'text'  => 'Title/Salutation',
                                    'value' => '{SALUTATION}',
                                );
                                break;
                            case 'ar_reason':
                                $custom_dropdown_items[] = array(
                                    'text'  => 'Participation Reason',
                                    'value' => '{REASON}',
                                );
                                break;
                            case 'ar_custom_1':
                            case 'ar_custom_2':
                            case 'ar_custom_3':
                            case 'ar_custom_4':
                            case 'ar_custom_5':
                            case 'ar_custom_6':
                            case 'ar_custom_7':
                            case 'ar_custom_15':
                            case 'ar_custom_16':
                            case 'ar_custom_17':
                            case 'ar_custom_18':
                                $index = str_replace( 'ar_custom_', '', $_field );
                                $custom_dropdown_items[] = array(
                                    'text'  => 'Custom Field' . $index,
                                    'value' => '{CUSTOM' . $index . '}',
                                );
                                break;
                            default:
                                break;
                        }
                    }
                }
            }
            // Fallback to default items if no webinar-specific data
            if ( empty( $custom_dropdown_items ) ) {
                $custom_dropdown_items = array(
                    array(
                        'text'  => 'Email Address',
                        'value' => '{EMAIL}',
                    ),
                    array(
                        'text'  => 'Participation Reason',
                        'value' => '{REASON}',
                    ),
                    array(
                        'text'  => 'Title/Salutation',
                        'value' => '{SALUTATION}',
                    ),
                    array(
                        'text'  => 'Webinar join button',
                        'value' => '{LINK}',
                    ),
                    array(
                        'text'  => 'Webinar URL',
                        'value' => '{WEBINARURL}',
                    ),
                    array(
                        'text'  => 'Webinar Description',
                        'value' => '{WEBINARDESC}',
                    ),
                    array(
                        'text'  => 'Date',
                        'value' => '{DATE}',
                    ),
                    array(
                        'text'  => 'Title',
                        'value' => '{TITLE}',
                    ),
                    array(
                        'text'  => 'Host',
                        'value' => '{HOST}',
                    ),
                    array(
                        'text'  => 'Full Name',
                        'value' => '{FULLNAME}',
                    ),
                    array(
                        'text'  => 'First Name',
                        'value' => '{FIRSTNAME}',
                    ),
                    array(
                        'text'  => 'Last Name',
                        'value' => '{LASTNAME}',
                    ),
                    array(
                        'text'  => 'Phone No',
                        'value' => '{PHONENUM}',
                    )
                );
                // Add custom fields
                for ($i = 1; $i <= 18; $i++) {
                    $custom_dropdown_items[] = array(
                        'text'  => 'Custom Field' . $i,
                        'value' => '{CUSTOM' . $i . '}',
                    );
                }
            }
            $localizeable_data['custom_dropdown_items'] = $custom_dropdown_items;
            if ( $needs_wp_editor_stack ) {
                wp_localize_script( 'webinarignition-live-cta-manager', 'WEBINARIGNITION', apply_filters( 'webinarignition_frontend_localizeable_scripts', array_merge( $this->webinarignition_get_default_localizeable(), $localizeable_data ) ) );
            }
            wp_localize_script( 'webinarignition_registration_js', 'WEBINARIGNITION', apply_filters( 'webinarignition_frontend_localizeable_scripts', array_merge( $this->webinarignition_get_default_localizeable(), $localizeable_data ) ) );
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
            wp_enqueue_style( 'webinarignition_bootstrap' );
            wp_enqueue_style( 'webinarignition_foundation' );
            wp_enqueue_style( 'webinarignition_intlTelInput' );
            wp_enqueue_style( 'webinarignition_main' );
            wp_enqueue_style( 'webinarignition_font-awesome' );
            wp_enqueue_style( 'webinarignition_css_utils' );
            wp_enqueue_style( 'webinarignition_ss' );
            if ( '02' === $template_number || '03' === $template_number ) {
                wp_enqueue_style( 'webinarignition_ss' );
            }
            if ( (empty( $webinar_data->lp_cta_type ) || 'video' === $webinar_data->lp_cta_type) && !empty( $webinar_data->lp_cta_video_url ) ) {
                wp_enqueue_style( 'webinarignition_video_css' );
            }
            // <head> js
            wp_enqueue_script( 'moment' );
            wp_enqueue_script( 'webinarignition_js_utils' );
            wp_enqueue_script( 'webinarignition_cookie_js' );
            // footer scripts
            if ( (empty( $webinar_data->lp_cta_type ) || $webinar_data->lp_cta_type == 'video') && !empty( $webinar_data->lp_cta_video_url ) ) {
                wp_enqueue_script( 'webinarignition_video_js' );
            }
            wp_enqueue_script( 'webinarignition_intlTelInput_js' );
            wp_enqueue_script( 'webinarignition_frontend_js' );
            wp_enqueue_script( 'webinarignition_tz_js' );
            wp_enqueue_script( 'webinarignition_luxon_js' );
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
                $setPublishableKey = 'Stripe.setPublishableKey("' . $webinar_data->stripe_publishable_key . '")';
                wp_add_inline_script( 'webinarignition_stripe_js', $setPublishableKey );
            }
            if ( !empty( $webinar_data->paid_status ) && $webinar_data->paid_status == 'paid' ) {
                $paid_js_code = "var paid_code = {code: {$webinar_data->paid_code}}";
                wp_add_inline_script( 'wi_js_utils', $paid_js_code );
            }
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
            // A050: auto-inject EU GDPR script removed  -  use admin contextual hints + optional form setting.
        }

        public function webinarignition_load_webinar_closed_page_header_scripts( $webinar_data ) {
            wp_register_script(
                'webinarignition-webinar-closed',
                WEBINARIGNITION_URL . 'assets/webinarignition-webinar-closed.js',
                array('jquery'),
                WEBINARIGNITION_VERSION,
                true
            );
            wp_register_style(
                'webinarignition-webinar-closed',
                WEBINARIGNITION_URL . 'assets/webinarignition-webinar-closed.css',
                '',
                WEBINARIGNITION_VERSION,
                'all'
            );
            wp_enqueue_style( 'webinarignition-webinar-closed' );
            wp_enqueue_script( 'webinarignition-webinar-closed' );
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
            // Thank-you URLs often include empty `webinar=` / `watch_type=`; isset() is still true; require non-empty values
            // for those keys. Live join URLs use `?live` / `?live=1` (presence of `live` is enough).
            $live_flag = isset( $_GET['live'] );
            $webinar_param = ( isset( $_GET['webinar'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['webinar'] ) ) : '' );
            $watch_type = ( isset( $_GET['watch_type'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['watch_type'] ) ) : '' );
            $watch = $live_flag || '' !== $webinar_param || '' !== $watch_type;
            if ( !$watch ) {
                return;
            }
            // Avoid double-firing when the legacy live stack already includes attend tracking.
            if ( wp_script_is( 'webinarignition-webinar-inline', 'enqueued' ) || wp_script_is( 'webinarignition-webinar-inline', 'done' ) ) {
                return;
            }
            $webinar_id = absint( get_query_var( 'webinar_id' ) );
            global $post;
            if ( $webinar_id < 1 && $post instanceof WP_Post ) {
                $webinar_id = absint( get_post_meta( $post->ID, '_wi_high_capacity_gb_campaign_id', true ) );
            }
            if ( $webinar_id < 1 ) {
                $webinar_id = absint( get_post_meta( (int) get_queried_object_id(), '_wi_high_capacity_gb_campaign_id', true ) );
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
            if ( isset( $_GET['console'] ) || isset( $_GET['preview'] ) || isset( $_GET['preview-webinar'] ) ) {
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
            if ( isset( $_GET['console'] ) || isset( $_GET['live'] ) ) {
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