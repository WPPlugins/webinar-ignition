<?php

use Twilio\Rest\Client;
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Exit if accessed directly
// Ensure theme installation function is available
if ( !function_exists( 'webinarignition_ensure_twentytwentyfive_theme' ) ) {
    function webinarignition_ensure_twentytwentyfive_theme() {
        // Check if the download function exists
        if ( function_exists( 'webinarignition_download_twenty_twenty_five_theme' ) ) {
            try {
                webinarignition_download_twenty_twenty_five_theme();
                return true;
            } catch ( Exception $e ) {
                return false;
            }
        } else {
            // If the download function doesn't exist, try to include the frontend functions
            $frontend_functions_file = __DIR__ . '/wi-frontend-functions.php';
            if ( file_exists( $frontend_functions_file ) ) {
                include_once $frontend_functions_file;
                // Try again after including
                if ( function_exists( 'webinarignition_download_twenty_twenty_five_theme' ) ) {
                    try {
                        webinarignition_download_twenty_twenty_five_theme();
                        return true;
                    } catch ( Exception $e ) {
                        return false;
                    }
                }
            }
            // If all else fails, just log and continue
            return false;
        }
    }

}
// Edit Campaign // Save
add_action( 'wp_ajax_webinarignition_test_sms', 'webinarignition_test_sms' );
add_action( 'wp_ajax_webinarignition_process_stripe_charge', 'webinarignition_process_stripe_charge' );
add_action( 'wp_ajax_nopriv_webinarignition_process_stripe_charge', 'webinarignition_process_stripe_charge' );
function webinarignition_process_stripe_charge() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    $campaign_id = sanitize_text_field( filter_input( INPUT_POST, 'campaign_id' ) );
    $token = sanitize_text_field( filter_input( INPUT_POST, 'token' ) );
    $stripe_receipt_email = ( isset( $_POST['stripe_receipt_email'] ) ? sanitize_email( filter_input( INPUT_POST, 'stripe_receipt_email' ) ) : '' );
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
    $stripe_secret_key = $webinar_data->stripe_secret_key;
    $stripe_charge = $webinar_data->stripe_charge;
    $stripe_charge_description = $webinar_data->stripe_charge_description;
    $stripe_currency = ( !empty( $webinar_data->stripe_currency ) ? $webinar_data->stripe_currency : 'usd' );
    if ( empty( $webinar_data ) ) {
        die;
    }
    // Set your secret key: remember to change this to your live secret key in production
    // See your keys here https://dashboard.stripe.com/account/apikeys
    \Stripe\Stripe::setApiKey( $stripe_secret_key );
    $token = $token;
    $customers = \Stripe\Customer::all( array(
        'limit' => 1,
        'email' => $stripe_receipt_email,
    ) );
    if ( empty( $customers['data'] ) ) {
        // Create a Customer
        $customer = \Stripe\Customer::create( array(
            'email'  => $stripe_receipt_email,
            'source' => $token,
        ) );
        $customer_data_proess = $customer;
        $customerID = $customer->id;
    } else {
        $customerID = $customers['data'][0]['id'];
        $customer_data_proess = $customer;
    }
    // Create the charge on Stripe's servers - this will charge the user's card
    try {
        $customer_data_id = $customer_data_proess->id;
        $charge = \Stripe\Charge::create( array(
            'amount'      => $stripe_charge,
            'currency'    => $stripe_currency,
            'description' => $stripe_charge_description,
            'customer'    => $customerID,
        ) );
    } catch ( \Stripe\Error\Card $e ) {
        // The card has been declined
        die( wp_json_encode( array(
            'status' => 0,
            'error'  => $e->getMessage(),
            'token'  => $token,
        ) ) );
    } catch ( Exception $e ) {
        wp_send_json( array(
            'status' => 0,
            'error'  => $e->getMessage(),
        ) );
    }
    //end try
    die( wp_json_encode( array(
        'status' => 1,
        'token'  => $token,
        'charge' => $charge,
    ) ) );
}

function webinarignition_test_sms() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    $campaign_id = sanitize_text_field( filter_input( INPUT_POST, 'campaign_id' ) );
    $phone_number = sanitize_text_field( filter_input( INPUT_POST, 'phone_number' ) );
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
    if ( empty( $webinar_data ) ) {
        die;
    }
    $AccountSid = $webinar_data->twilio_id;
    $AuthToken = $webinar_data->twilio_token;
    try {
        $client = new Client($AccountSid, $AuthToken);
        $client->messages->create( $phone_number, array(
            'from' => $webinar_data->twilio_number,
            'body' => __( 'You received this message to test WebinarIgnition SMS integration.', 'webinar-ignition' ),
        ) );
        echo wp_json_encode( array(
            'status' => 1,
        ) );
    } catch ( Exception $e ) {
        echo wp_json_encode( array(
            'status' => -1,
            'errors' => $e->getMessage(),
        ) );
    }
    die;
}

if ( !function_exists( 'webinarignition_build_time' ) ) {
    function webinarignition_build_time(  $date, $time  ) {
        // ReArrange Date To Fit Format
        if ( strpos( $date, '-' ) ) {
            $exDate = explode( '-', $date );
        } else {
            $exDate = explode( '/', $date );
        }
        $exYear = ( isset( $exDate[2] ) ? $exDate[2] : 0 );
        $exMonth = ( isset( $exDate[0] ) ? $exDate[0] : 0 );
        $exDay = ( isset( $exDate[1] ) ? $exDate[1] : 0 );
        $newDate = $exYear . '-' . $exMonth . '-' . $exDay . ' ' . $time;
        return $newDate;
    }

}
/**
 * True when AI import provided a CTA field value (non-empty string or non-empty array/object).
 *
 * @param mixed $value Value from decoded AI JSON.
 * @return bool
 */
if ( !function_exists( 'wi_webinarignition_ai_cta_value_is_set' ) ) {
    function wi_webinarignition_ai_cta_value_is_set(  $value  ) {
        if ( !isset( $value ) ) {
            return false;
        }
        if ( is_string( $value ) ) {
            return '' !== trim( $value );
        }
        if ( is_array( $value ) ) {
            return !empty( $value );
        }
        if ( is_object( $value ) ) {
            return !empty( get_object_vars( $value ) );
        }
        return true;
    }

}
if ( !function_exists( 'wi_webinarignition_default_auto_action_copy_freemius' ) ) {
    /**
     * Default evergreen CTA body (matches manual `auto` new-campaign defaults).
     *
     * @return string
     */
    function wi_webinarignition_default_auto_action_copy_freemius() {
        return '<p>[advanced_iframe src="https://checkout.freemius.com/plugin/7606/plan/23433/?billing_cycle=monthly&amp;hide_coupon=true&amp;trial=paid&amp;affiliate_user_id=0&amp;currency=auto&amp;locale=auto&amp;user_email={EMAIL}&amp;user_firstname={FIRSTNAME}" width="100%" height="100%" transparency="true" use_shortcode_attributes_only="true" scrolling="auto"]</p>';
    }

}
if ( !function_exists( 'wi_webinarignition_default_live_ctas_for_new_campaign' ) ) {
    /**
     * Default live webinar CTA slot 1 (matches manual `new` new-campaign defaults).
     *
     * @return array<string,array<string,string>>
     */
    function wi_webinarignition_default_live_ctas_for_new_campaign() {
        return array(
            '1' => array(
                'air_toggle'           => 'on',
                'isAdvaceIframeActive' => '',
                'air_amelia_toggle'    => 'on',
                'response'             => '[advanced_iframe src="https://checkout.freemius.com/plugin/7606/plan/23433/?billing_cycle=monthly&hide_coupon=true&trial=paid&affiliate_user_id=0&currency=auto&locale=auto&user_email={EMAIL}&user_firstname={FIRSTNAME}" width=”100%” height="100%" transparency="true" use_shortcode_attributes_only=”true” scrolling="auto"]',
                'cta_position'         => 'outer',
                'isTabNameAvailable'   => '',
                'tab_text'             => 'Inside Webinar offer',
                'button_text'          => '',
                'button_url'           => '',
                'button_color'         => '#6BBA40',
                'box_width'            => '60%',
                'bg_transparency'      => '0',
                'box_alignment'        => 'center',
            ),
        );
    }

}
if ( !function_exists( 'wi_webinarignition_normalize_live_ctas' ) ) {
    /**
     * Normalize live_ctas to array (manual create uses array; AI/import may store stdClass).
     *
     * @param mixed $live_ctas Stored live_ctas value.
     * @return array<string,array<string,string>>
     */
    function wi_webinarignition_normalize_live_ctas(  $live_ctas  ) {
        if ( !isset( $live_ctas ) ) {
            return array();
        }
        if ( is_object( $live_ctas ) ) {
            $live_ctas = json_decode( wp_json_encode( $live_ctas ), true );
        }
        if ( !is_array( $live_ctas ) ) {
            return array();
        }
        foreach ( $live_ctas as $slot => $slot_data ) {
            if ( is_object( $slot_data ) ) {
                $live_ctas[$slot] = json_decode( wp_json_encode( $slot_data ), true );
            }
        }
        return $live_ctas;
    }

}
if ( !function_exists( 'wi_webinarignition_live_ctas_has_active_response' ) ) {
    /**
     * @param mixed $live_ctas Stored live_ctas value.
     * @return bool
     */
    function wi_webinarignition_live_ctas_has_active_response(  $live_ctas  ) {
        $live_ctas = wi_webinarignition_normalize_live_ctas( $live_ctas );
        if ( empty( $live_ctas ) ) {
            return false;
        }
        foreach ( $live_ctas as $cta ) {
            if ( !is_array( $cta ) ) {
                continue;
            }
            $toggle = ( isset( $cta['air_toggle'] ) ? (string) $cta['air_toggle'] : '' );
            $response = ( isset( $cta['response'] ) ? trim( (string) $cta['response'] ) : '' );
            if ( 'on' === $toggle && '' !== $response ) {
                return true;
            }
        }
        return false;
    }

}
if ( !function_exists( 'wi_webinarignition_ensure_live_cta_defaults' ) ) {
    /**
     * Ensure live_ctas slot 1 exists with Freemius default when missing or without active content.
     *
     * @param object $webinar Campaign object (stdClass).
     */
    function wi_webinarignition_ensure_live_cta_defaults(  $webinar  ) {
        if ( !is_object( $webinar ) ) {
            return;
        }
        if ( class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_is_auto_webinar( $webinar ) ) {
            return;
        }
        $incoming = wi_webinarignition_normalize_live_ctas( ( isset( $webinar->live_ctas ) ? $webinar->live_ctas : null ) );
        if ( empty( $incoming ) ) {
            $webinar->live_ctas = wi_webinarignition_default_live_ctas_for_new_campaign();
            return;
        }
        if ( wi_webinarignition_live_ctas_has_active_response( $incoming ) ) {
            $webinar->live_ctas = $incoming;
            return;
        }
        $base = wi_webinarignition_default_live_ctas_for_new_campaign();
        $merged = $base;
        if ( isset( $incoming['1'] ) && is_array( $incoming['1'] ) ) {
            foreach ( $base['1'] as $bk => $bv ) {
                if ( isset( $incoming['1'][$bk] ) && wi_webinarignition_ai_cta_value_is_set( $incoming['1'][$bk] ) ) {
                    $merged['1'][$bk] = $incoming['1'][$bk];
                }
            }
            foreach ( $incoming['1'] as $bk => $bv ) {
                if ( !array_key_exists( $bk, $merged['1'] ) && wi_webinarignition_ai_cta_value_is_set( $bv ) ) {
                    $merged['1'][$bk] = $bv;
                }
            }
        }
        foreach ( $incoming as $slot => $slot_data ) {
            if ( '1' === (string) $slot ) {
                continue;
            }
            $merged[$slot] = $slot_data;
        }
        $webinar->live_ctas = $merged;
    }

}
/**
 * Default new AI/import campaigns to hidden giveaway unless the host explicitly enabled show.
 *
 * @param object $webinar Campaign object (stdClass).
 * @return object
 */
if ( !function_exists( 'wi_webinarignition_ensure_giveaway_hidden_by_default' ) ) {
    function wi_webinarignition_ensure_giveaway_hidden_by_default(  $webinar  ) {
        if ( !is_object( $webinar ) ) {
            return $webinar;
        }
        $toggle = ( isset( $webinar->webinar_giveaway_toggle ) ? trim( (string) $webinar->webinar_giveaway_toggle ) : '' );
        if ( 'show' === $toggle ) {
            return $webinar;
        }
        $webinar->webinar_giveaway_toggle = 'hide';
        if ( empty( $webinar->webinar_tabs ) ) {
            return $webinar;
        }
        $tabs = $webinar->webinar_tabs;
        if ( is_object( $tabs ) ) {
            $tabs = json_decode( wp_json_encode( $tabs ), true );
        }
        if ( !is_array( $tabs ) ) {
            return $webinar;
        }
        $filtered = array();
        foreach ( $tabs as $tab ) {
            $tab = (array) $tab;
            if ( !empty( $tab['type'] ) && 'giveaway_tab' === $tab['type'] ) {
                continue;
            }
            $filtered[] = $tab;
        }
        $webinar->webinar_tabs = $filtered;
        return $webinar;
    }

}
/**
 * Fills non-AI default CTA fields on AI-created imports when the JSON omits them; non-empty AI values win.
 *
 * @param object $webinar Campaign object (stdClass).
 * @param string $clone   `ailive` or `aievergreen`.
 */
if ( !function_exists( 'wi_webinarignition_apply_default_cta_to_ai_imported_webinar' ) ) {
    function wi_webinarignition_apply_default_cta_to_ai_imported_webinar(  $webinar, $clone  ) {
        if ( !is_object( $webinar ) ) {
            return;
        }
        if ( 'aievergreen' === $clone ) {
            $defaults = array(
                'auto_action'              => 'time',
                'auto_action_time'         => '00:01',
                'auto_action_time_end'     => '02:00',
                'auto_action_copy'         => wi_webinarignition_default_auto_action_copy_freemius(),
                'auto_action_btn_copy'     => 'Mid‑Webinar‑Offer',
                'auto_action_url'          => '',
                'auto_action_max_width'    => '',
                'auto_action_transparency' => '',
                'cta_position'             => 'outer',
                'cta_iframe'               => 'no',
            );
            foreach ( $defaults as $key => $default_val ) {
                $cur = ( isset( $webinar->{$key} ) ? $webinar->{$key} : null );
                if ( wi_webinarignition_ai_cta_value_is_set( $cur ) ) {
                    continue;
                }
                $webinar->{$key} = $default_val;
            }
            return;
        }
        if ( 'ailive' !== $clone ) {
            return;
        }
        $base = wi_webinarignition_default_live_ctas_for_new_campaign();
        $incoming = array();
        if ( isset( $webinar->live_ctas ) ) {
            if ( is_array( $webinar->live_ctas ) ) {
                $incoming = $webinar->live_ctas;
            } else {
                $tmp = json_decode( wp_json_encode( $webinar->live_ctas ), true );
                $incoming = ( is_array( $tmp ) ? $tmp : array() );
            }
        }
        $merged = $base;
        if ( isset( $incoming['1'] ) && is_array( $incoming['1'] ) ) {
            foreach ( $base['1'] as $bk => $bv ) {
                if ( isset( $incoming['1'][$bk] ) && wi_webinarignition_ai_cta_value_is_set( $incoming['1'][$bk] ) ) {
                    $merged['1'][$bk] = $incoming['1'][$bk];
                }
            }
            foreach ( $incoming['1'] as $bk => $bv ) {
                if ( !array_key_exists( $bk, $merged['1'] ) && wi_webinarignition_ai_cta_value_is_set( $bv ) ) {
                    $merged['1'][$bk] = $bv;
                }
            }
        }
        foreach ( $incoming as $slot => $slot_data ) {
            if ( '1' === (string) $slot ) {
                continue;
            }
            $merged[$slot] = $slot_data;
        }
        $webinar->live_ctas = $merged;
    }

}
/**
 * AI/import JSON may omit registration fields — without ar_fields_order the Reg-LP renders no inputs.
 * Minimum: Email first, then first name (both required).
 *
 * @param object $webinar  Campaign object.
 * @param string $applang  Locale for field labels.
 * @return object
 */
if ( !function_exists( 'wi_webinarignition_ensure_min_registration_fields' ) ) {
    function wi_webinarignition_ensure_min_registration_fields(  $webinar, $applang = ''  ) {
        if ( !is_object( $webinar ) ) {
            return $webinar;
        }
        $lang = ( $applang ? $applang : (( isset( $webinar->webinar_lang ) ? (string) $webinar->webinar_lang : get_locale() )) );
        $order = ( isset( $webinar->ar_fields_order ) && is_array( $webinar->ar_fields_order ) ? array_values( array_filter( $webinar->ar_fields_order ) ) : array() );
        if ( empty( $order ) ) {
            $order = array('ar_email', 'ar_name');
        } else {
            if ( !in_array( 'ar_email', $order, true ) ) {
                array_unshift( $order, 'ar_email' );
            }
            if ( !in_array( 'ar_name', $order, true ) ) {
                $wi_email_idx = array_search( 'ar_email', $order, true );
                array_splice(
                    $order,
                    ( false === $wi_email_idx ? count( $order ) : $wi_email_idx + 1 ),
                    0,
                    array('ar_name')
                );
            }
        }
        $webinar->ar_fields_order = $order;
        $required = ( isset( $webinar->ar_required_fields ) && is_array( $webinar->ar_required_fields ) ? $webinar->ar_required_fields : array() );
        foreach ( array('ar_email', 'ar_name') as $wi_req_field ) {
            if ( !in_array( $wi_req_field, $required, true ) ) {
                $required[] = $wi_req_field;
            }
        }
        $webinar->ar_required_fields = $required;
        if ( empty( $webinar->lp_optin_email ) && class_exists( 'WebinarignitionManager' ) ) {
            $webinar->lp_optin_email = WebinarignitionManager::webinarignition_ar_field_translated_name( 'optEmail', $lang, true );
        }
        if ( empty( $webinar->lp_optin_name ) && class_exists( 'WebinarignitionManager' ) ) {
            $webinar->lp_optin_name = WebinarignitionManager::webinarignition_ar_field_translated_name( 'optName', $lang, true );
        }
        return $webinar;
    }

}
// Create Campaign
add_action( 'wp_ajax_webinarignition_create', 'webinarignition_create_callback' );
function webinarignition_create_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    if ( !current_user_can( 'edit_posts' ) ) {
        wp_die( esc_html__( 'You do not have permissions to access this page.', 'webinar-ignition' ) );
    }
    // Ensure Twenty Twenty-Five theme is installed
    if ( function_exists( 'webinarignition_ensure_twentytwentyfive_theme' ) ) {
        webinarignition_ensure_twentytwentyfive_theme();
    }
    // WP DB Include
    global $wpdb;
    global $wp_locale;
    $table_db_name = $wpdb->prefix . 'webinarignition';
    $clone = ( isset( $_POST['cloneapp'] ) ? sanitize_text_field( wp_unslash( $_POST['cloneapp'] ) ) : null );
    $template_names = array();
    $importcode = ( isset( $_POST['importcode'] ) ? $_POST['importcode'] : null );
    $maintitle = ( !empty( $_POST['webinarURLName2'] ) ? sanitize_text_field( wp_unslash( $_POST['webinarURLName2'] ) ) : sanitize_text_field( wp_unslash( $_POST['appname'] ?? '' ) ) );
    if ( is_numeric( $clone ) ) {
        $clone_parent_early = WebinarignitionManager::webinarignition_get_webinar_data( $clone );
        if ( is_object( $clone_parent_early ) ) {
            $parent_title = '';
            if ( !empty( $clone_parent_early->webinarURLName2 ) ) {
                $parent_title = sanitize_text_field( wp_unslash( $clone_parent_early->webinarURLName2 ) );
            } elseif ( !empty( $clone_parent_early->appname ) ) {
                $parent_title = sanitize_text_field( wp_unslash( $clone_parent_early->appname ) );
            }
            if ( '' === $maintitle && '' !== $parent_title ) {
                $maintitle = $parent_title . ' (Copy)';
            }
            if ( empty( $_POST['appname'] ) ) {
                $slug_source = ( !empty( $clone_parent_early->appname ) ? $clone_parent_early->appname : $maintitle );
                if ( '' !== (string) $slug_source ) {
                    $_POST['appname'] = sanitize_title( $slug_source . '-copy' );
                }
            }
        }
    }
    if ( 'import' === $clone || 'ailive' === $clone || 'aievergreen' === $clone ) {
        $clean = preg_replace( '/^\\xEF\\xBB\\xBF/', '', trim( $importcode ) );
        // Fix escaped quotes
        $clean = stripslashes( $clean );
        // Remove first & last quotes if present
        if ( substr( $clean, 0, 1 ) === '"' && substr( $clean, -1 ) === '"' ) {
            $clean = substr( $clean, 1, -1 );
        }
        $webinar_imported = json_decode( $clean, true );
        //phpcs:ignore
        $webinar_imported = webinarignition_array_to_object( $webinar_imported );
        if ( 'import' === $clone ) {
            if ( '' === trim( (string) $importcode ) || !is_object( $webinar_imported ) || empty( $webinar_imported->webinar_permalink ) ) {
                echo '0';
                die;
            }
        }
        $wi_import_title = ( isset( $webinar_imported->webinarURLName2 ) && '' !== trim( (string) $webinar_imported->webinarURLName2 ) ? sanitize_text_field( wp_unslash( $webinar_imported->webinarURLName2 ) ) : '' );
        if ( '' === $maintitle && '' !== $wi_import_title ) {
            $maintitle = $wi_import_title;
        }
        $_POST['appname'] = ( '' !== $wi_import_title ? $wi_import_title : $_POST['appname'] );
        // Only extract GB registration page titles when the imported campaign has them (GB campaign).
        // HC/Legacy imports do not have custom_registration_pages.
        $_imp_crp = ( isset( $webinar_imported->custom_registration_pages ) ? (array) $webinar_imported->custom_registration_pages : [] );
        $template_names = [
            'template_1_title' => $_imp_crp['template_1']['title'] ?? $maintitle . ' Registration layout 1',
            'template_2_title' => $_imp_crp['template_2']['title'] ?? $maintitle . ' Registration layout 2',
            'template_3_title' => $_imp_crp['template_3']['title'] ?? $maintitle . ' Registration layout 3',
        ];
    } elseif ( 'new' != $clone && 'auto' != $clone ) {
        // get option from parent campaign
        $cloneParent = WebinarignitionManager::webinarignition_get_webinar_data( $clone );
        $imported_custom_pages = ( isset( $cloneParent->custom_registration_pages ) ? $cloneParent->custom_registration_pages : array() );
        foreach ( $created_registration_page_ids as $index => $page_id ) {
            $template_key = 'template_' . ($index + 1);
            if ( isset( $imported_custom_pages[$template_key] ) ) {
                // Get imported content (it's JSON encoded string in the export)
                $imported_title = $imported_custom_pages[$template_key]['title'] ?? '';
                $template_names['template_' . ($index + 1) . '_title'] = $imported_title;
            }
        }
    } else {
        $template_names = [
            'template_1_title' => $maintitle . ' Registration layout 1',
            'template_2_title' => $maintitle . ' Registration layout 2',
            'template_3_title' => $maintitle . ' Registration layout 3',
        ];
    }
    // Save DB Info - Name & Created Date
    $_wi_inserted = $wpdb->insert( $table_db_name, array(
        'appname'      => sanitize_text_field( wp_unslash( $_POST['appname'] ) ),
        'camtype'      => $clone,
        'total_lp'     => '0%%0',
        'total_ty'     => '0%%0',
        'total_live'   => '0%%0',
        'total_replay' => '0%%0',
        'created'      => gmdate( 'F j, Y' ),
    ) );
    // Return The ID Of Campaign Created
    $campaignID = absint( $wpdb->insert_id );
    if ( false === $_wi_inserted || $campaignID < 1 ) {
        echo '0';
        die;
    }
    // CREATE A CORRESPONDING POST ::
    $my_post = array(
        'post_title'   => $maintitle,
        'post_type'    => 'page',
        'post_content' => $maintitle,
        'post_status'  => 'publish',
    );
    // Insert the post into the database
    $getPostID = wp_insert_post( $my_post );
    // Prepare the data and where clauses
    $data = array(
        'postID' => $getPostID,
    );
    $where = array(
        'id' => $campaignID,
    );
    // Execute the update query
    $wpdb->update( $table_db_name, $data, $where );
    // Set Meta Info so it links this page with the bonus page::
    update_post_meta( $getPostID, 'webinarignitionx_meta_box_select', esc_attr( $campaignID ) );
    // Set the option for webinar post id so helpers can find it
    update_option( 'wi_webinar_post_id_' . $campaignID, $getPostID );
    // Save Language Meta early
    $applang = ( isset( $_POST['applang'] ) ? sanitize_text_field( wp_unslash( $_POST['applang'] ) ) : null );
    if ( !empty( $applang ) ) {
        update_post_meta( $getPostID, 'wi_webinar_lang', $applang );
    }
    // GB registration pages: AI (ailive, aievergreen), imports / numeric clones (below), and
    // manual webinars (new, auto) so classic themes (e.g. Astra) always get WI shortcode content,
    // template meta, and linked default/custom registration page IDs on initial create.
    $wi_ai_page_output_path = 'standard';
    if ( in_array( $clone, array('ailive', 'aievergreen'), true ) && function_exists( 'wi_sanitize_ai_page_output_path' ) ) {
        $wi_ai_page_output_path = wi_sanitize_ai_page_output_path( ( isset( $_POST['wi_page_output_path'] ) ? wp_unslash( $_POST['wi_page_output_path'] ) : 'standard' ) );
    }
    $create_gb_pages = in_array( $clone, [
        'ailive',
        'aievergreen',
        'new',
        'auto'
    ], true );
    if ( in_array( $clone, array('ailive', 'aievergreen'), true ) && 'page_builder' === $wi_ai_page_output_path ) {
        $create_gb_pages = false;
    }
    if ( !$create_gb_pages && 'import' === $clone ) {
        // Import: create GB pages only when the source campaign has GB registration page data.
        $_imp_crp_check = ( isset( $webinar_imported->custom_registration_pages ) ? (array) $webinar_imported->custom_registration_pages : [] );
        $create_gb_pages = !empty( $_imp_crp_check['template_1'] ) || !empty( $_imp_crp_check['template_2'] );
    } elseif ( !$create_gb_pages && 'new' !== $clone && 'auto' !== $clone && !empty( $clone ) && is_numeric( $clone ) ) {
        // Clone of an existing campaign: inherit GB mode from the parent campaign.
        $_parent_mode = ( function_exists( 'wi_get_page_mode' ) ? wi_get_page_mode( (int) $clone ) : 'legacy' );
        $create_gb_pages = 'gutenberg' === $_parent_mode;
    }
    $created_registration_page_ids = ( $create_gb_pages ? webinarignition_create_registration_pages( $campaignID, $applang, $template_names ) : [] );
    $templates = [];
    foreach ( $created_registration_page_ids as $index => $page_id ) {
        // Raw Gutenberg content
        $raw = get_post_field( 'post_content', $page_id );
        // Template name: template_1, template_2, template_3...
        $template_key = 'template_' . ($index + 1);
        // Add mapped data
        $templates[$template_key] = [
            'page_id' => $page_id,
            'title'   => get_the_title( $page_id ),
            'content' => json_encode( $raw ),
        ];
    }
    // Default = last registration template (big landing page, highest template number).
    $default_registration_page_id = 0;
    if ( !empty( $created_registration_page_ids ) && is_array( $created_registration_page_ids ) ) {
        $default_registration_page_id = ( function_exists( 'wi_pick_last_campaign_registration_page_id' ) ? (int) wi_pick_last_campaign_registration_page_id( $created_registration_page_ids, $campaignID ) : (int) end( array_map( 'intval', array_filter( $created_registration_page_ids ) ) ) );
    }
    // Set all created registration pages as selected in custom_registration_page array
    $all_registration_page_ids = ( !empty( $created_registration_page_ids ) && is_array( $created_registration_page_ids ) ? array_map( 'intval', array_filter( $created_registration_page_ids ) ) : array() );
    // Track Thank You page creation per scenario to avoid duplicates
    $created_thank_you_page_id = 0;
    do_action( 'webinarignition_campaign_created', $campaignID );
    $site_url = get_site_url();
    $statusCheck = new stdClass();
    $statusCheck->switch = 'free';
    $statusCheck->slug = 'free';
    $statusCheck->licensor = '';
    $statusCheck->is_free = 1;
    $statusCheck->is_dev = '';
    $statusCheck->is_registered = '';
    $statusCheck->title = 'Free';
    $statusCheck->account_url = $site_url . '/wp-admin/admin.php?page=webinarignition-dashboard-account';
    $statusCheck->name = '';
    $current_locale_temp = determine_locale();
    $show_all_live_languages = true;
    $show_all_eg_languages = true;
    $applang = ( isset( $_POST['applang'] ) ? sanitize_text_field( wp_unslash( $_POST['applang'] ) ) : null );
    if ( empty( $applang ) || (!$show_all_live_languages && 'new' === $clone || !$show_all_eg_languages && 'auto' === $clone) ) {
        $applang = 'en_US';
    }
    if ( class_exists( 'WebinarignitionManager' ) ) {
        $applang = WebinarignitionManager::webinarignition_resolve_participant_locale( $applang );
    }
    $settings_language = ( isset( $_POST['settings_language'] ) ? sanitize_text_field( wp_unslash( $_POST['settings_language'] ) ) : null );
    if ( empty( $settings_language ) ) {
        $settings_language = 'yes';
    }
    if ( 'no' === $settings_language && (!$show_all_live_languages && 'new' === $clone || !$show_all_eg_languages && 'auto' === $clone) ) {
        $settings_language = 'yes';
    }
    $_POST['settings_language'] = $settings_language;
    if ( class_exists( 'WebinarignitionManager' ) && 'no' !== $settings_language ) {
        $_POST['settings_language'] = WebinarignitionManager::webinarignition_resolve_settings_language_for_save( $settings_language, $applang );
    }
    switch_to_locale( $applang );
    $mo_file = WebinarignitionManager::webinarignition_get_mofile_for_locale( $applang );
    if ( '' !== $mo_file ) {
        unload_textdomain( 'webinar-ignition', true );
        load_textdomain( 'webinar-ignition', $mo_file );
    }
    echo esc_attr( $campaignID );
    // MODEL :: CORE DATA
    add_option( 'webinarignition_campaign_' . $campaignID, '' );
    $wi_apply_new_global_streaming_defaults = static function ( $webinar ) {
        if ( !is_object( $webinar ) ) {
            return $webinar;
        }
        $global = ( function_exists( 'wi_get_global_streaming_profile' ) ? wi_get_global_streaming_profile() : array() );
        $type = ( isset( $global['video_integration'] ) && '' !== (string) $global['video_integration'] ? (string) $global['video_integration'] : '100_ms_integration' );
        $webinar->wi_streaming_use_global = 'yes';
        $webinar->video_integration = $type;
        if ( 'embeded_video' === $type ) {
            $webinar->webinar_video_type_toggle = ( isset( $global['webinar_video_type_toggle'] ) ? (string) $global['webinar_video_type_toggle'] : 'iframe' );
            $webinar->webinar_youtube_url = ( isset( $global['webinar_youtube_url'] ) ? (string) $global['webinar_youtube_url'] : '' );
            $webinar->webinar_youtube_gdpr = ( isset( $global['webinar_youtube_gdpr'] ) ? (string) $global['webinar_youtube_gdpr'] : 'no' );
            $webinar->webinar_live_video = ( isset( $global['webinar_live_video'] ) ? (string) $global['webinar_live_video'] : '' );
        } elseif ( '100_ms_integration' === $type ) {
            if ( empty( $webinar->hunderedms_template ) && !empty( $global['hunderedms_template'] ) ) {
                $webinar->hunderedms_template = (string) $global['hunderedms_template'];
            }
            if ( empty( $webinar->hundered_ms_template_subdomain ) && !empty( $global['hundered_ms_template_subdomain'] ) ) {
                $webinar->hundered_ms_template_subdomain = (string) $global['hundered_ms_template_subdomain'];
            }
        }
        return $webinar;
    };
    $wi_preserve_imported_streaming_defaults = static function ( $webinar ) {
        if ( !is_object( $webinar ) ) {
            return $webinar;
        }
        $scope = ( isset( $webinar->wi_streaming_use_global ) ? strtolower( trim( (string) $webinar->wi_streaming_use_global ) ) : '' );
        if ( in_array( $scope, array('yes', 'no'), true ) ) {
            return $webinar;
        }
        $type = ( function_exists( 'wi_infer_current_webinar_streaming_type' ) ? wi_infer_current_webinar_streaming_type( $webinar ) : '' );
        $webinar->wi_streaming_use_global = ( '' !== $type ? 'no' : 'yes' );
        if ( '' !== $type && empty( $webinar->video_integration ) ) {
            $webinar->video_integration = $type;
        }
        return $webinar;
    };
    $maintitle = ( !empty( $_POST['webinarURLName2'] ) ? sanitize_text_field( wp_unslash( $_POST['webinarURLName2'] ) ) : sanitize_text_field( wp_unslash( $_POST['appname'] ) ) );
    if ( 'auto' === $clone ) {
        $_POST['webinar_date'] = 'AUTO';
    }
    $live_date = sanitize_text_field( wp_unslash( $_POST['webinar_date'] ) );
    if ( 'new' === $clone ) {
        // Accept both Y-m-d (HTML5 date input) and legacy m-d-Y format.
        $webinarDateObject = ( DateTime::createFromFormat( 'Y-m-d', $live_date ) ?: DateTime::createFromFormat( 'm-d-Y', $live_date ) );
        // Normalise to stored m-d-Y format so DB storage is consistent.
        if ( $webinarDateObject instanceof DateTime ) {
            $live_date = $webinarDateObject->format( 'm-d-Y' );
            $webinarTimestamp = $webinarDateObject->getTimestamp();
            $localized_date = date_i18n( $_POST['date_format_custom'] ?? get_option( 'date_format' ), $webinarTimestamp );
            $localized_month = $wp_locale->get_month( $webinarDateObject->format( 'm' ) );
            $localized_week_day = $wp_locale->get_weekday( $webinarDateObject->format( 'w' ) );
        }
        // Date is stored in DB as m-d-Y.
        if ( !empty( $live_date ) ) {
            $live_date_array = explode( '-', $live_date );
            // ['m', 'd', 'Y'] after normalisation above
        }
        $setTime = sanitize_text_field( wp_unslash( $_POST['webinar_start_time'] ) );
    }
    //end if
    $timezone = '-5';
    if ( !empty( $_POST['webinar_timezone'] ) ) {
        $timezone = sanitize_text_field( wp_unslash( $_POST['webinar_timezone'] ) );
    }
    $host = __( 'Your Name', 'webinar-ignition' );
    if ( !empty( $_POST['webinar_host'] ) ) {
        $host = sanitize_text_field( wp_unslash( $_POST['webinar_host'] ) );
    }
    $desc = __( 'How We Crush It With Webinars', 'webinar-ignition' );
    if ( !empty( $_POST['webinar_desc'] ) ) {
        $desc = sanitize_text_field( wp_unslash( $_POST['webinar_desc'] ) );
    }
    $cloneapp_raw = ( isset( $_POST['cloneapp'] ) ? wp_unslash( $_POST['cloneapp'] ) : '' );
    if ( $cloneapp_raw && !is_numeric( $cloneapp_raw ) && wp_validate_boolean( $cloneapp_raw ) ) {
        $desc = ( isset( $_POST['appname'] ) ? sanitize_text_field( wp_unslash( $_POST['appname'] ) ) : null );
    }
    $emailSetup = '';
    $emailSetup .= '<p>';
    $emailSetup .= ( !empty( $statusCheck->account_url ) ? _x( 'Hi', 'user_journey', 'webinar-ignition' ) : 'Hi' );
    $emailSetup .= ' {FULLNAME}.</p><p>%%INTRO%%</p><p>';
    $emailSetup .= ( !empty( $statusCheck->account_url ) ? _x( 'When we go live:', 'user_journey', 'webinar-ignition' ) : 'When we go live:' );
    $emailSetup .= ' {DATE}</p><p>';
    $emailSetup .= ( !empty( $statusCheck->account_url ) ? _x( 'What it is about:', 'user_journey', 'webinar-ignition' ) : 'What it is about:' );
    $emailSetup .= ' {TITLE}</p><p>';
    $emailSetup .= ( !empty( $statusCheck->account_url ) ? _x( 'Your host:', 'user_journey', 'webinar-ignition' ) : 'Your host:' );
    $emailSetup .= ' {HOST}</p><p><strong>';
    $emailSetup .= ( !empty( $statusCheck->account_url ) ? _x( 'How to join us', 'user_journey', 'webinar-ignition' ) : 'How to join us' );
    $emailSetup .= '</strong></p><p>';
    $emailSetup .= ( !empty( $statusCheck->account_url ) ? _x( 'Your personal link:', 'user_journey', 'webinar-ignition' ) : 'Your personal link:' );
    $emailSetup .= '</p><p></p>{LINK}<p></p>';
    $emailSetup_replay = '';
    $emailSetup_replay .= '<p>';
    $emailSetup_replay .= ( !empty( $statusCheck->account_url ) ? _x( 'Hi', 'user_journey', 'webinar-ignition' ) : 'Hi' );
    $emailSetup_replay .= ' {FULLNAME}.</p><p>%%INTRO%%</p><p>';
    $emailSetup_replay .= ( !empty( $statusCheck->account_url ) ? _x( 'What it is about:', 'user_journey', 'webinar-ignition' ) : 'What it is about:' );
    $emailSetup_replay .= ' {TITLE}</p><p>';
    $emailSetup_replay .= ( !empty( $statusCheck->account_url ) ? _x( 'Your host:', 'user_journey', 'webinar-ignition' ) : 'Your host:' );
    $emailSetup_replay .= ' {HOST}</p><p><strong>';
    $emailSetup_replay .= ( !empty( $statusCheck->account_url ) ? _x( 'How to join us', 'user_journey', 'webinar-ignition' ) : 'How to join us' );
    $emailSetup_replay .= '</strong></p><p>';
    $emailSetup_replay .= ( !empty( $statusCheck->account_url ) ? _x( 'Your personal link:', 'user_journey', 'webinar-ignition' ) : 'Your personal link:' );
    $emailSetup_replay .= '</p><p></p>{LINK}<p></p>';
    $systemRequirements = '<p style="font-size: 14px;">';
    $systemRequirements .= ( !empty( $statusCheck->account_url ) ? _x( 'You will join in your browser. A headset helps you hear clearly.', 'user_journey', 'webinar-ignition' ) : 'You will join in your browser. A headset helps you hear clearly.' );
    $systemRequirements .= '</p><p style="font-size: 14px;"><strong>';
    $systemRequirements .= ( !empty( $statusCheck->account_url ) ? _x( 'Before you join', 'user_journey', 'webinar-ignition' ) : 'Before you join' );
    $systemRequirements .= '</strong></p><p style="font-size: 14px;">';
    $systemRequirements .= ( !empty( $statusCheck->account_url ) ? _x( 'Desktop or tablet gives you the best experience. Phone works in a pinch, but a larger screen makes chat and slides easier to follow.', 'user_journey', 'webinar-ignition' ) : 'Desktop or tablet gives you the best experience. Phone works in a pinch, but a larger screen makes chat and slides easier to follow.' );
    $systemRequirements .= '</p>';
    $lp_main_headline = ( !empty( $statusCheck->account_url ) ? _x( 'You are invited to learn with', 'user_journey', 'webinar-ignition' ) : 'You are invited to learn with' );
    $cd_headline = ( !empty( $statusCheck->account_url ) ? _x( 'We are not live yet — <b>we start soon!</b>', 'user_journey', 'webinar-ignition' ) : 'We are not live yet — <b>we start soon!</b>' );
    $webinar_starts_soon = ( !empty( $statusCheck->account_url ) ? _x( 'Starting very soon', 'user_journey', 'webinar-ignition' ) : 'Starting very soon' );
    $email_signup_sbj = ( !empty( $statusCheck->account_url ) ? _x( 'Your webinar details —', 'user_journey', 'webinar-ignition' ) : 'Your webinar details —' );
    $email_signup_intro = ( !empty( $statusCheck->account_url ) ? _x( 'You are registered — here are your details so you know exactly when to join.', 'user_journey', 'webinar-ignition' ) : 'You are registered — here are your details so you know exactly when to join.' );
    $email_notiff_sbj_1 = ( !empty( $statusCheck->account_url ) ? _x( 'Tomorrow: your webinar goes live —', 'user_journey', 'webinar-ignition' ) : 'Tomorrow: your webinar goes live —' );
    $email_notiff_body_1 = ( !empty( $statusCheck->account_url ) ? _x( 'Quick reminder — we are live tomorrow. Here are your details again.', 'user_journey', 'webinar-ignition' ) : 'Quick reminder — we are live tomorrow. Here are your details again.' );
    $email_notiff_sbj_2 = ( !empty( $statusCheck->account_url ) ? _x( 'One hour until we go live —', 'user_journey', 'webinar-ignition' ) : 'One hour until we go live —' );
    $email_signup_heading = ( !empty( $statusCheck->account_url ) ? _x( 'Everything you need for the webinar', 'user_journey', 'webinar-ignition' ) : 'Everything you need for the webinar' );
    $email_signup_preview = ( !empty( $statusCheck->account_url ) ? _x( 'Save this email — your link and time are inside.', 'user_journey', 'webinar-ignition' ) : 'Save this email — your link and time are inside.' );
    $email_notiff_1_heading = ( !empty( $statusCheck->account_url ) ? _x( 'Tomorrow\'s webinar — your details', 'user_journey', 'webinar-ignition' ) : 'Tomorrow\'s webinar — your details' );
    $email_notiff_1_preview = ( !empty( $statusCheck->account_url ) ? _x( 'We go live tomorrow — here is what you need.', 'user_journey', 'webinar-ignition' ) : 'We go live tomorrow — here is what you need.' );
    $email_notiff_2_heading = ( !empty( $statusCheck->account_url ) ? _x( 'One hour to go', 'user_journey', 'webinar-ignition' ) : 'One hour to go' );
    $email_notiff_2_preview = ( !empty( $statusCheck->account_url ) ? _x( 'We start in one hour — see you soon.', 'user_journey', 'webinar-ignition' ) : 'We start in one hour — see you soon.' );
    $email_notiff_3_heading = ( !empty( $statusCheck->account_url ) ? _x( 'We are live now', 'user_journey', 'webinar-ignition' ) : 'We are live now' );
    $email_notiff_3_preview = ( !empty( $statusCheck->account_url ) ? _x( 'Tap below — we are on air.', 'user_journey', 'webinar-ignition' ) : 'Tap below — we are on air.' );
    $email_notiff_4_heading = ( !empty( $statusCheck->account_url ) ? _x( 'Replay is ready for you', 'user_journey', 'webinar-ignition' ) : 'Replay is ready for you' );
    $email_notiff_4_preview = ( !empty( $statusCheck->account_url ) ? _x( 'Catch the replay while it is available.', 'user_journey', 'webinar-ignition' ) : 'Catch the replay while it is available.' );
    $email_notiff_5_heading = ( !empty( $statusCheck->account_url ) ? _x( 'Replay coming down soon', 'user_journey', 'webinar-ignition' ) : 'Replay coming down soon' );
    $email_notiff_5_preview = ( !empty( $statusCheck->account_url ) ? _x( 'Last chance to watch the replay.', 'user_journey', 'webinar-ignition' ) : 'Last chance to watch the replay.' );
    $email_notiff_body_2 = ( !empty( $statusCheck->account_url ) ? _x( 'We start in one hour — your link is below.', 'user_journey', 'webinar-ignition' ) : 'We start in one hour — your link is below.' );
    $email_notiff_sbj_3 = ( !empty( $statusCheck->account_url ) ? _x( 'We are live — join us now', 'user_journey', 'webinar-ignition' ) : 'We are live — join us now' );
    $email_notiff_body_3 = ( !empty( $statusCheck->account_url ) ? _x( 'We are on air — tap below to join us.', 'user_journey', 'webinar-ignition' ) : 'We are on air — tap below to join us.' );
    $email_notiff_sbj_4 = ( !empty( $statusCheck->account_url ) ? _x( 'Replay is ready —', 'user_journey', 'webinar-ignition' ) : 'Replay is ready —' );
    $email_notiff_body_4 = ( !empty( $statusCheck->account_url ) ? _x( 'The replay is up — watch it while you can.', 'user_journey', 'webinar-ignition' ) : 'The replay is up — watch it while you can.' );
    $email_notiff_sbj_5 = ( !empty( $statusCheck->account_url ) ? _x( 'Replay coming down soon —', 'user_journey', 'webinar-ignition' ) : 'Replay coming down soon —' );
    $email_notiff_body_5 = ( !empty( $statusCheck->account_url ) ? _x( 'Have you watched the replay yet? It will not stay up much longer.', 'user_journey', 'webinar-ignition' ) : 'Have you watched the replay yet? It will not stay up much longer.' );
    $twilio_msg = ( !empty( $statusCheck->account_url ) ? _x( 'We start soon — join live:', 'user_journey', 'webinar-ignition' ) : 'We start soon — join live:' );
    $email_signup_body = $emailSetup . $systemRequirements;
    // Save Campaign Setup
    if ( 'new' === $clone ) {
        if ( $created_thank_you_page_id <= 0 ) {
            $thank_you_page_title = ( isset( $_POST['appname'] ) ? $maintitle . ' ' . __( 'Thank You', 'webinar-ignition' ) : null );
            $created_thank_you_page_id = webinarignition_create_thank_you_page( $campaignID, $applang, $thank_you_page_title );
        }
        $webinar_duration = ( isset( $_POST['webinar_start_duration'] ) ? sanitize_text_field( wp_unslash( $_POST['webinar_start_duration'] ) ) : 60 );
        // Kernel call: normalise TZ to IANA, compute UTC instant and DST-correct reminders.
        $wi_event = WiEventSchedule::prepare_live_event(
            $live_date,
            $setTime,
            $timezone,
            $webinar_duration
        );
        $notification_times = $wi_event['notification_times'];
        // Data For New Webinar
        $dataArray = array(
            'id'                                         => (string) $campaignID,
            'webinarURLName2'                            => ( !empty( $_POST['webinarURLName2'] ) ? sanitize_text_field( wp_unslash( $_POST['webinarURLName2'] ) ) : (( !empty( $_POST['appname'] ) ? sanitize_text_field( wp_unslash( $_POST['appname'] ) ) : '' )) ),
            'webinar_lang'                               => $applang,
            'webinar_permalink'                          => get_permalink( $getPostID ),
            'webinar_desc'                               => $desc,
            'webinar_host'                               => $host,
            'webinar_date'                               => $wi_event['webinar_date'],
            'webinar_event_start_gmt'                    => $wi_event['webinar_event_start_gmt'],
            'webinar_start_time'                         => $wi_event['webinar_start_time'],
            'webinar_start_duration'                     => ( isset( $_POST['webinar_start_duration'] ) ? sanitize_text_field( wp_unslash( $_POST['webinar_start_duration'] ) ) : 60 ),
            'webinar_end_time'                           => $wi_event['webinar_start_time'],
            'webinar_timezone'                           => $wi_event['webinar_timezone'],
            'lp_metashare_title'                         => $maintitle,
            'lp_metashare_desc'                          => $desc,
            'lp_main_headline'                           => '<h4 class="subheader">' . $lp_main_headline . ' ' . $host . '</h4><h2 class="wiWebinarTitle" id="150">' . $desc . '</h2>',
            'lp_webinar_subheadline'                     => '',
            'cd_headline'                                => '<h4 class="subheader">' . $cd_headline . '</h4><h2 margin-bottom: 30px;">' . $webinar_starts_soon . '</h2>',
            'email_signup_sbj'                           => $email_signup_sbj . " {$desc}",
            'email_signup_body'                          => str_replace( '%%INTRO%%', $email_signup_intro, $email_signup_body ),
            'email_notiff_date_1'                        => $notification_times['daybefore']['date'],
            'email_notiff_time_1'                        => $notification_times['daybefore']['time'],
            'email_notiff_status_1'                      => 'queued',
            'email_notiff_sbj_1'                         => $email_notiff_sbj_1 . " {$desc}",
            'email_notiff_body_1'                        => str_replace( '%%INTRO%%', $email_notiff_body_1, $emailSetup ),
            'email_notiff_date_2'                        => $notification_times['hourbefore']['date'],
            'email_notiff_time_2'                        => $notification_times['hourbefore']['time'],
            'email_notiff_status_2'                      => 'queued',
            'email_notiff_sbj_2'                         => $email_notiff_sbj_2 . " {$desc}",
            'email_signup_heading'                       => $email_signup_heading,
            'email_signup_preview'                       => $email_signup_preview,
            'email_notiff_1_heading'                     => $email_notiff_1_heading,
            'email_notiff_1_preview'                     => $email_notiff_1_preview,
            'email_notiff_2_heading'                     => $email_notiff_2_heading,
            'email_notiff_2_preview'                     => $email_notiff_2_preview,
            'email_notiff_3_heading'                     => $email_notiff_3_heading,
            'email_notiff_3_preview'                     => $email_notiff_3_preview,
            'email_notiff_4_heading'                     => $email_notiff_4_heading,
            'email_notiff_4_preview'                     => $email_notiff_4_preview,
            'email_notiff_5_heading'                     => $email_notiff_5_heading,
            'email_notiff_5_preview'                     => $email_notiff_5_preview,
            'email_notiff_body_2'                        => str_replace( '%%INTRO%%', $email_notiff_body_2, $emailSetup ) . $systemRequirements,
            'email_notiff_date_3'                        => $notification_times['live']['date'],
            'email_notiff_time_3'                        => $notification_times['live']['time'],
            'email_notiff_status_3'                      => 'queued',
            'email_notiff_sbj_3'                         => $email_notiff_sbj_3,
            'email_notiff_body_3'                        => str_replace( '%%INTRO%%', $email_notiff_body_3, $emailSetup ) . $systemRequirements,
            'email_notiff_date_4'                        => $notification_times['hourafter']['date'],
            'email_notiff_time_4'                        => $notification_times['hourafter']['time'],
            'email_notiff_status_4'                      => 'queued',
            'email_notiff_sbj_4'                         => $email_notiff_sbj_4,
            'email_notiff_body_4'                        => str_replace( '%%INTRO%%', $email_notiff_body_4, $emailSetup_replay ),
            'email_notiff_date_5'                        => $notification_times['dayafter']['date'],
            'email_notiff_time_5'                        => $notification_times['dayafter']['time'],
            'email_notiff_status_5'                      => 'queued',
            'email_notiff_sbj_5'                         => $email_notiff_sbj_5 . " {$desc}",
            'email_notiff_body_5'                        => str_replace( '%%INTRO%%', $email_notiff_body_5, $emailSetup_replay ),
            'email_twilio_date'                          => $notification_times['live']['date'],
            'email_twilio_time'                          => $notification_times['hourbefore']['time'],
            'email_twilio_status'                        => 'queued',
            'email_twilio'                               => 'off',
            'twilio_msg'                                 => $twilio_msg . ' {LINK}',
            'lp_banner_bg_style'                         => 'hide',
            'webinar_banner_bg_style'                    => 'hide',
            'ar_fields_order'                            => array('ar_name', 'ar_email'),
            'ar_required_fields'                         => array('ar_name', 'ar_email'),
            'ar_name'                                    => '',
            'ar_email'                                   => '',
            'lp_optin_name'                              => WebinarignitionManager::webinarignition_ar_field_translated_name( 'optName', $applang, true ),
            'lp_optin_email'                             => WebinarignitionManager::webinarignition_ar_field_translated_name( 'optEmail', $applang, true ),
            'ar_hidden'                                  => '',
            'fb_id'                                      => '',
            'fb_secret'                                  => '',
            'ty_share_image'                             => '',
            'ar_url'                                     => '',
            'ar_method'                                  => '',
            'lp_background_color'                        => '',
            'lp_background_image'                        => '',
            'lp_cta_bg_color'                            => 'transparent',
            'lp_cta_type'                                => '',
            'lp_cta_video_url'                           => '',
            'lp_cta_video_code'                          => '',
            'lp_sales_headline'                          => '',
            'lp_sales_headline_color'                    => '',
            'lp_sales_copy'                              => '',
            'lp_optin_headline'                          => '',
            'lp_webinar_host_block'                      => '',
            'lp_host_image'                              => '',
            'lp_host_info'                               => '',
            'paid_status'                                => '',
            'ar_code'                                    => '',
            'lp_fb_button'                               => '',
            'ar_custom_date_format'                      => '',
            'lp_optin_button'                            => '',
            'lp_optin_btn_color'                         => '',
            'lp_optin_spam'                              => '',
            'lp_optin_closed'                            => '',
            'custom_ty_url_state'                        => '',
            'ty_ticket_headline'                         => '',
            'ty_ticket_subheadline'                      => '',
            'ty_cta_bg_color'                            => 'transparent',
            'ty_cta_type'                                => '',
            'ty_cta_html'                                => '',
            'ty_webinar_headline'                        => '',
            'ty_webinar_subheadline'                     => '',
            'ty_webinar_url'                             => '',
            'ty_share_toggle'                            => '',
            'ty_step2_headline'                          => '',
            'ty_fb_share'                                => '',
            'ty_tw_share'                                => '',
            'ty_share_intro'                             => '',
            'ty_share_reveal'                            => '',
            'webinar_switch'                             => 'countdown',
            'total_cd'                                   => '',
            'cd_button_show'                             => '',
            'cd_button_copy'                             => '',
            'cd_button_color'                            => '',
            'cd_button'                                  => '',
            'cd_button_url'                              => '',
            'cd_headline2'                               => '',
            'cd_months'                                  => '',
            'cd_weeks'                                   => '',
            'cd_days'                                    => '',
            'cd_hours'                                   => '',
            'cd_minutes'                                 => '',
            'cd_seconds'                                 => '',
            'webinar_info_block'                         => '',
            'webinar_info_block_title'                   => '',
            'webinar_info_block_host'                    => '',
            'webinar_info_block_eventtitle'              => '',
            'webinar_info_block_desc'                    => '',
            'webinar_live_video'                         => '',
            'webinar_live_overlay'                       => '0',
            'webinar_live_bgcolor'                       => '',
            'webinar_banner_bg_color'                    => '',
            'webinar_banner_bg_repeater'                 => '',
            'webinar_banner_image'                       => '',
            'webinar_background_color'                   => '',
            'webinar_background_image'                   => '',
            'webinar_qa_title'                           => '',
            'webinar_qa'                                 => 'chat',
            'webinar_qa_name_placeholder'                => '',
            'webinar_qa_email_placeholder'               => '',
            'webinar_qa_desc_placeholder'                => '',
            'webinar_qa_button'                          => '',
            'webinar_qa_button_color'                    => '',
            'webinar_qa_thankyou'                        => '',
            'webinar_qa_custom'                          => '',
            'webinar_speaker'                            => '',
            'webinar_speaker_color'                      => '',
            'social_share_links'                         => '',
            'webinar_invite'                             => '',
            'webinar_invite_color'                       => '',
            'webinar_fb_share'                           => '',
            'webinar_tw_share'                           => '',
            'webinar_ld_share'                           => '',
            'webinar_callin'                             => '',
            'webinar_callin_copy'                        => '',
            'webinar_callin_color'                       => '',
            'webinar_callin_number'                      => '',
            'webinar_callin_color2'                      => '',
            'webinar_live'                               => '',
            'webinar_live_color'                         => '',
            'webinar_giveaway_toggle'                    => 'hide',
            'webinar_giveaway_title'                     => '',
            'webinar_giveaway'                           => '',
            'lp_banner_bg_color'                         => '',
            'lp_banner_bg_repeater'                      => '',
            'lp_banner_image'                            => '',
            'lp_cta_image'                               => '',
            'paid_headline'                              => '',
            'paid_button_type'                           => '',
            'paid_button_custom'                         => '',
            'payment_form'                               => '',
            'paypal_paid_btn_copy'                       => '',
            'paid_btn_color'                             => '',
            'stripe_secret_key'                          => '',
            'stripe_publishable_key'                     => '',
            'stripe_charge'                              => '',
            'stripe_charge_description'                  => '',
            'stripe_paid_btn_copy'                       => '',
            'paid_pay_url'                               => '',
            'lp_fb_copy'                                 => '',
            'lp_fb_or'                                   => '',
            'lp_optin_btn_image'                         => '',
            'lp_optin_btn'                               => '',
            'custom_ty_url'                              => '',
            'ty_cta_video_url'                           => '',
            'ty_cta_video_code'                          => '',
            'ty_cta_image'                               => '',
            'ty_werbinar_custom_url'                     => '',
            'ty_ticket_webinar_option'                   => '',
            'ty_ticket_webinar'                          => '',
            'ty_webinar_option_custom_title'             => '',
            'ty_ticket_host_option'                      => '',
            'ty_ticket_host'                             => '',
            'ty_webinar_option_custom_host'              => '',
            'ty_ticket_date_option'                      => '',
            'ty_ticket_date'                             => '',
            'ty_webinar_option_custom_date'              => '',
            'ty_ticket_time_option'                      => '',
            'ty_ticket_time'                             => '',
            'ty_webinar_option_custom_time'              => '',
            'tycd_countdown'                             => '',
            'tycd_progress'                              => '',
            'tycd_years'                                 => '',
            'tycd_months'                                => '',
            'tycd_weeks'                                 => '',
            'tycd_days'                                  => '',
            'ty_add_to_calendar_option'                  => '',
            'ty_calendar_headline'                       => '',
            'ty_calendar_html'                           => '',
            'ty_calendar_google'                         => '',
            'ty_calendar_ical'                           => '',
            'skip_ty_page'                               => '',
            'txt_area'                                   => 'off',
            'txt_headline'                               => '',
            'txt_placeholder'                            => '',
            'txt_btn'                                    => '',
            'txt_reveal'                                 => '',
            'replay_video'                               => '',
            'replay_optional'                            => '',
            'replay_cd_date'                             => '',
            'replay_cd_time'                             => '',
            'replay_cd_headline'                         => '',
            'replay_timed_style'                         => '',
            'replay_order_copy'                          => '',
            'replay_order_url'                           => '',
            'replay_order_html'                          => '',
            'replay_order_time'                          => '',
            'replay_closed'                              => '',
            'footer_copy'                                => '',
            'footer_branding'                            => 'hide',
            'gdpr_field_visibility'                      => 'eu_only',
            'custom_lp_js'                               => '',
            'custom_lp_css'                              => '',
            'meta_site_title_ty'                         => '',
            'meta_desc_ty'                               => '',
            'custom_ty_js'                               => '',
            'custom_ty_css'                              => '',
            'meta_site_title_webinar'                    => '',
            'meta_desc_webinar'                          => '',
            'custom_webinar_js'                          => '',
            'custom_webinar_css'                         => '',
            'meta_site_title_replay'                     => '',
            'meta_desc_replay'                           => '',
            'custom_replay_js'                           => '',
            'custom_replay_css'                          => '',
            'footer_code'                                => '',
            'footer_code_ty'                             => '',
            'live_stats'                                 => '',
            'wp_head_footer'                             => '',
            'asset_guard_allowed_plugins'                => '',
            'email_signup'                               => '',
            'email_notiff_1'                             => '',
            'email_notiff_2'                             => '',
            'email_notiff_3'                             => '',
            'email_notiff_4'                             => 'off',
            'email_notiff_5'                             => 'off',
            'twilio_id'                                  => '',
            'twilio_token'                               => '',
            'twilio_number'                              => '',
            'webinar_live_overlay'                       => '0',
            'replay_order_color'                         => '',
            'air_toggle'                                 => '',
            'live_ctas'                                  => [
                "1" => [
                    "air_toggle"           => "on",
                    "isAdvaceIframeActive" => "",
                    "air_amelia_toggle"    => "on",
                    "response"             => '[advanced_iframe src="https://checkout.freemius.com/plugin/7606/plan/23433/?billing_cycle=monthly&hide_coupon=true&trial=paid&affiliate_user_id=0&currency=auto&locale=auto&user_email={EMAIL}&user_firstname={FIRSTNAME}" width=”100%” height="100%" transparency="true" use_shortcode_attributes_only=”true” scrolling="auto"]',
                    "cta_position"         => "outer",
                    "isTabNameAvailable"   => "",
                    "tab_text"             => "Inside Webinar offer",
                    "button_text"          => "",
                    "button_url"           => "",
                    "button_color"         => "#6BBA40",
                    "box_width"            => "60%",
                    "bg_transparency"      => "0",
                    "box_alignment"        => "center",
                ],
            ],
            'protected_webinar_id'                       => 'protected',
            'email_verification'                         => 'global',
            'protected_lead_id'                          => 'protected',
            'protected_webinar_redirection'              => '',
            'limit_lead_visit'                           => 'disabled',
            'limit_lead_timer'                           => '30',
            'webinar_status'                             => 'draft',
            'cta_position'                               => 'outer',
            'cta_alignment'                              => 'Center',
            'console_q_notifications'                    => 'no',
            'qstn_notification_email_sbj'                => __( 'You have new support questions for webinar ', 'webinar-ignition' ) . $desc,
            'enable_first_question_notification'         => 'no',
            'enable_after_webinar_question_notification' => 'no',
            'first_question_notification_sent'           => 'no',
            'after_webinar_question_notification_sent'   => 'no',
            'qstn_notification_email_body'               => __( 'Hi', 'webinar-ignition' ) . ' {support}, {attendee} ' . __( 'has asked a question in the', 'webinar-ignition' ) . ' {webinarTitle} ' . __( 'webinar and needs an answer. Click', 'webinar-ignition' ) . ' {link} ' . __( 'to answer this question now.', 'webinar-ignition' ),
            'templates_version'                          => 2,
            'date_format'                                => ( isset( $_POST['date_format'] ) ? sanitize_text_field( wp_unslash( $_POST['date_format'] ) ) : '' ),
            'date_format_custom'                         => ( isset( $_POST['date_format_custom'] ) ? sanitize_text_field( wp_unslash( $_POST['date_format_custom'] ) ) : '' ),
            'date_format_custom_new'                     => ( isset( $_POST['date_format_custom_new'] ) ? sanitize_text_field( wp_unslash( $_POST['date_format_custom_new'] ) ) : '' ),
            'time_format'                                => ( isset( $_POST['time_format'] ) ? sanitize_text_field( wp_unslash( $_POST['time_format'] ) ) : '' ),
            'time_format_custom'                         => ( isset( $_POST['time_format_custom'] ) ? sanitize_text_field( wp_unslash( $_POST['time_format_custom'] ) ) : '' ),
            'display_day'                                => ( isset( $_POST['display_day'] ) ? sanitize_text_field( wp_unslash( $_POST['display_day'] ) ) : '' ),
            'settings_language'                          => ( isset( $_POST['settings_language'] ) ? sanitize_text_field( wp_unslash( $_POST['settings_language'] ) ) : '' ),
            'display_tz'                                 => 'no',
            'custom_registration_page'                   => $all_registration_page_ids,
            'default_registration_page'                  => ( $default_registration_page_id > 0 ? (string) $default_registration_page_id : '' ),
            'custom_registration_pages'                  => $templates,
            'wi_registration_pages_usage_mode'           => 'all',
            'custom_thankyou_page'                       => (string) $created_thank_you_page_id,
        );
        $obj = webinarignition_array_to_object( $dataArray );
        $obj->campaign_type = 'gb';
        $obj = $wi_apply_new_global_streaming_defaults( $obj );
        if ( function_exists( 'wi_apply_auto_live_chat_qa_for_non_100ms' ) ) {
            $obj = wi_apply_auto_live_chat_qa_for_non_100ms( $obj, array(
                'context' => 'create_new',
            ) );
        }
        if ( function_exists( 'wi_mail_notif_force_live_offset_scheduling' ) ) {
            $obj = wi_mail_notif_force_live_offset_scheduling( $obj );
        }
        // no clone - new
        update_option( 'webinarignition_campaign_' . $campaignID, $obj );
        if ( function_exists( 'wi_campaign_type_sync_after_campaign_save' ) ) {
            wi_campaign_type_sync_after_campaign_save( $campaignID );
        }
    } elseif ( 'import' === $clone ) {
        // importing campaign -- update Name & Permalink
        // Remove BOM (Byte Order Mark)
        $clean = preg_replace( '/^\\xEF\\xBB\\xBF/', '', trim( $importcode ) );
        // Fix escaped quotes
        $clean = stripslashes( $clean );
        // Remove first & last quotes if present
        if ( substr( $clean, 0, 1 ) === '"' && substr( $clean, -1 ) === '"' ) {
            $clean = substr( $clean, 1, -1 );
        }
        $webinar = json_decode( $clean, true );
        //phpcs:ignore
        $webinar = webinarignition_array_to_object( $webinar );
        $webinar->webinarURLName2 = $maintitle;
        //phpcs:ignore
        $webinar->webinar_permalink = get_permalink( $getPostID );
        $webinar->id = (string) $campaignID;
        // Update registration pages content from import if available
        if ( isset( $webinar->custom_registration_pages ) ) {
            // Normalize to array (export can be stored as object in options)
            $imported_custom_pages = $webinar->custom_registration_pages;
            if ( is_object( $imported_custom_pages ) ) {
                $imported_custom_pages = json_decode( wp_json_encode( $imported_custom_pages ), true );
            }
            if ( is_array( $imported_custom_pages ) ) {
                foreach ( $created_registration_page_ids as $index => $page_id ) {
                    $template_key = 'template_' . ($index + 1);
                    if ( isset( $imported_custom_pages[$template_key] ) ) {
                        // Get imported content (it's JSON encoded string in the export)
                        $imported_content_encoded = $imported_custom_pages[$template_key]['content'] ?? '';
                        // Decode to get the raw HTML/Block content (fallback to raw if decode fails)
                        $imported_content = json_decode( $imported_content_encoded, true );
                        if ( empty( $imported_content ) && !empty( $imported_content_encoded ) ) {
                            $imported_content = $imported_content_encoded;
                        }
                        // Replace placeholder IDs with the newly created webinar ID
                        $imported_content = preg_replace( '/(\\[wi_webinar_block\\b[^]]*?\\bid=")(\\d+)(")/', '${1}' . $campaignID . '${3}', $imported_content );
                        // Update the page content
                        if ( !empty( $imported_content ) ) {
                            wp_update_post( array(
                                'ID'           => $page_id,
                                'post_content' => $imported_content,
                            ) );
                        }
                        // Update the ID in the webinar object to the new page ID
                        $imported_custom_pages[$template_key]['page_id'] = $page_id;
                        // Persist content with the correct webinar ID for future edits/exports
                        if ( !empty( $imported_content ) ) {
                            $imported_custom_pages[$template_key]['content'] = json_encode( $imported_content );
                        }
                    }
                }
                // Store the normalized structure back on the webinar object
                $webinar->custom_registration_pages = webinarignition_array_to_object( $imported_custom_pages );
            }
        }
        $webinar->custom_registration_page = $all_registration_page_ids;
        $webinar->default_registration_page = ( $default_registration_page_id > 0 ? (string) $default_registration_page_id : '' );
        // Create or import Thank You page for imported webinar
        if ( $created_thank_you_page_id <= 0 && isset( $webinar->custom_thankyou_page ) && !empty( $webinar->custom_thankyou_page ) ) {
            // Import existing Thank You page content if available
            $imported_ty_page_id = absint( $webinar->custom_thankyou_page );
            $imported_ty_page = get_post( $imported_ty_page_id );
            if ( $imported_ty_page && $imported_ty_page->post_type === 'page' ) {
                // Create new Thank You page with imported content
                $thank_you_page_title = ( isset( $_POST['appname'] ) ? $maintitle . ' ' . __( 'Thank You', 'webinar-ignition' ) : $imported_ty_page->post_title );
                $created_thank_you_page_id = webinarignition_create_thank_you_page( $campaignID, $applang, $thank_you_page_title );
                if ( $created_thank_you_page_id > 0 ) {
                    // Get imported content and update webinar ID placeholders
                    $imported_ty_content = $imported_ty_page->post_content;
                    $imported_ty_content = preg_replace( '/(\\[wi_webinar_block\\b[^]]*?\\bid=")(\\d+)(")/', '${1}' . $campaignID . '${3}', $imported_ty_content );
                    wp_update_post( array(
                        'ID'           => $created_thank_you_page_id,
                        'post_content' => $imported_ty_content,
                    ) );
                    $webinar->custom_thankyou_page = (string) $created_thank_you_page_id;
                }
            } else {
                // Create new Thank You page if imported page doesn't exist
                $thank_you_page_title = ( isset( $_POST['appname'] ) ? $maintitle . ' ' . __( 'Thank You', 'webinar-ignition' ) : null );
                $created_thank_you_page_id = webinarignition_create_thank_you_page( $campaignID, $applang, $thank_you_page_title );
                if ( $created_thank_you_page_id > 0 ) {
                    $webinar->custom_thankyou_page = (string) $created_thank_you_page_id;
                }
            }
        } elseif ( $created_thank_you_page_id <= 0 ) {
            // Create new Thank You page if not in import
            $thank_you_page_title = ( isset( $_POST['appname'] ) ? $maintitle . ' ' . __( 'Thank You', 'webinar-ignition' ) : null );
            $created_thank_you_page_id = webinarignition_create_thank_you_page( $campaignID, $applang, $thank_you_page_title );
            if ( $created_thank_you_page_id > 0 ) {
                $webinar->custom_thankyou_page = (string) $created_thank_you_page_id;
            }
        }
        if ( isset( $webinar->campaign_type ) && ('hc' === (string) $webinar->campaign_type || 'gb' === (string) $webinar->campaign_type) ) {
            // Keep explicit type from export JSON.
        } elseif ( function_exists( 'wi_classify_campaign_type_from_data' ) ) {
            $webinar->campaign_type = wi_classify_campaign_type_from_data( $campaignID, $webinar );
        } else {
            $webinar->campaign_type = 'hc';
        }
        $webinar = $wi_preserve_imported_streaming_defaults( $webinar );
        if ( function_exists( 'wi_webinarignition_ensure_min_registration_fields' ) ) {
            $webinar = wi_webinarignition_ensure_min_registration_fields( $webinar, $applang );
        }
        if ( function_exists( 'wi_webinarignition_ensure_live_cta_defaults' ) ) {
            wi_webinarignition_ensure_live_cta_defaults( $webinar );
        }
        if ( function_exists( 'wi_webinarignition_ensure_giveaway_hidden_by_default' ) ) {
            $webinar = wi_webinarignition_ensure_giveaway_hidden_by_default( $webinar );
        }
        update_option( 'webinarignition_campaign_' . $campaignID, $webinar );
        if ( function_exists( 'wi_campaign_type_sync_after_campaign_save' ) ) {
            wi_campaign_type_sync_after_campaign_save( $campaignID );
        }
        if ( function_exists( 'wi_apply_campaign_page_mode' ) && function_exists( 'wi_page_mode_from_import_object' ) ) {
            $wi_import_mode = wi_page_mode_from_import_object( $webinar );
            $wi_linked_for_mode = array_filter( array_map( 'intval', $all_registration_page_ids ) );
            if ( !empty( $created_thank_you_page_id ) ) {
                $wi_linked_for_mode[] = (int) $created_thank_you_page_id;
            }
            wi_apply_campaign_page_mode( $campaignID, $wi_import_mode, $wi_linked_for_mode );
        }
        if ( function_exists( 'wi_auto_classify_registration_pages' ) ) {
            wi_auto_classify_registration_pages( $campaignID );
        }
    } elseif ( 'ailive' === $clone || 'aievergreen' === $clone ) {
        // importing campaign -- update Name & Permalink
        // Remove BOM (Byte Order Mark)
        $clean = preg_replace( '/^\\xEF\\xBB\\xBF/', '', trim( $importcode ) );
        // Fix escaped quotes
        $clean = stripslashes( $clean );
        // Remove first & last quotes if present
        if ( substr( $clean, 0, 1 ) === '"' && substr( $clean, -1 ) === '"' ) {
            $clean = substr( $clean, 1, -1 );
        }
        $webinar = json_decode( $clean, true );
        //phpcs:ignore
        $webinar = webinarignition_array_to_object( $webinar );
        $webinar->webinarURLName2 = $maintitle;
        //phpcs:ignore
        $thank_you_page_title = ( isset( $_POST['appname'] ) ? $maintitle . ' ' . __( 'Thank You', 'webinar-ignition' ) : null );
        if ( $created_thank_you_page_id <= 0 ) {
            $created_thank_you_page_id = webinarignition_create_thank_you_page( $campaignID, $webinar->webinar_lang, $thank_you_page_title );
        }
        $webinar->webinar_permalink = get_permalink( $getPostID );
        $webinar->id = (string) $campaignID;
        $wi_lang_source = '';
        if ( isset( $webinar->webinar_lang ) && '' !== trim( (string) $webinar->webinar_lang ) ) {
            $wi_lang_source = (string) $webinar->webinar_lang;
        } elseif ( !empty( $_POST['wi_ai_language'] ) ) {
            $wi_lang_source = sanitize_text_field( wp_unslash( $_POST['wi_ai_language'] ) );
        } elseif ( !empty( $applang ) ) {
            $wi_lang_source = $applang;
        }
        if ( '' !== $wi_lang_source && class_exists( 'WebinarignitionManager' ) ) {
            $webinar->webinar_lang = WebinarignitionManager::webinarignition_resolve_participant_locale( $wi_lang_source );
        }
        // Update registration pages content from import if available
        if ( isset( $webinar->custom_registration_pages ) ) {
            // Normalize to array (export can be stored as object in options)
            $imported_custom_pages = $webinar->custom_registration_pages;
            if ( is_object( $imported_custom_pages ) ) {
                $imported_custom_pages = json_decode( wp_json_encode( $imported_custom_pages ), true );
            }
            if ( is_array( $imported_custom_pages ) ) {
                foreach ( $created_registration_page_ids as $index => $page_id ) {
                    $template_key = 'template_' . ($index + 1);
                    if ( isset( $imported_custom_pages[$template_key] ) ) {
                        // Get imported content (it's JSON encoded string in the export)
                        $imported_content_encoded = $imported_custom_pages[$template_key]['content'] ?? '';
                        // Decode to get the raw HTML/Block content (fallback to raw if decode fails)
                        $imported_content = json_decode( $imported_content_encoded, true );
                        if ( empty( $imported_content ) && !empty( $imported_content_encoded ) ) {
                            $imported_content = $imported_content_encoded;
                        }
                        // Replace placeholder IDs with the newly created webinar ID
                        $imported_content = preg_replace( '/(\\[wi_webinar_block\\b[^]]*?\\bid=")(\\d+)(")/', '${1}' . $campaignID . '${3}', $imported_content );
                        // Update the page content (skip broken AI placeholder shells — keep locale-rendered template).
                        if ( !empty( $imported_content ) && false === strpos( $imported_content, '{HERO_HEADLINE}' ) ) {
                            wp_update_post( array(
                                'ID'           => $page_id,
                                'post_content' => $imported_content,
                            ) );
                        }
                        // Update the ID in the webinar object to the new page ID
                        $imported_custom_pages[$template_key]['page_id'] = $page_id;
                        // Persist content with the correct webinar ID for future edits/exports
                        if ( !empty( $imported_content ) && false === strpos( $imported_content, '{HERO_HEADLINE}' ) ) {
                            $imported_custom_pages[$template_key]['content'] = json_encode( $imported_content );
                        }
                    }
                }
                // Store the normalized structure back on the webinar object
                $webinar->custom_registration_pages = webinarignition_array_to_object( $imported_custom_pages );
            }
        }
        $webinar->custom_registration_page = $all_registration_page_ids;
        $webinar->default_registration_page = ( $default_registration_page_id > 0 ? (string) $default_registration_page_id : '' );
        // Create or import Thank You page for AI-generated webinar
        if ( $created_thank_you_page_id > 0 ) {
            $webinar->custom_thankyou_page = (string) $created_thank_you_page_id;
        }
        $webinar->campaign_type = 'gb';
        $webinar->webinar_created_by = 'ai';
        $webinar->wi_page_output_path = $wi_ai_page_output_path;
        if ( 'page_builder' === $wi_ai_page_output_path ) {
            $webinar->custom_registration_page = array();
            $webinar->default_registration_page = '';
            if ( isset( $webinar->custom_registration_pages ) ) {
                foreach ( (array) $webinar->custom_registration_pages as $_wi_crp_slot ) {
                    if ( is_object( $_wi_crp_slot ) ) {
                        $_wi_crp_slot->page_id = '';
                    } elseif ( is_array( $_wi_crp_slot ) ) {
                        $_wi_crp_slot['page_id'] = '';
                    }
                }
            }
            if ( function_exists( 'wi_get_host_latest_ai_gutenberg_webinar_reference' ) ) {
                $_wi_ref = wi_get_host_latest_ai_gutenberg_webinar_reference( $campaignID );
                if ( is_array( $_wi_ref ) && !empty( $_wi_ref['id'] ) ) {
                    $webinar->wi_reference_webinar_id = (string) absint( $_wi_ref['id'] );
                }
            }
        }
        $webinar = $wi_apply_new_global_streaming_defaults( $webinar );
        if ( function_exists( 'wi_webinarignition_apply_default_cta_to_ai_imported_webinar' ) ) {
            wi_webinarignition_apply_default_cta_to_ai_imported_webinar( $webinar, $clone );
        }
        if ( 'ailive' === $clone && function_exists( 'wi_webinarignition_ensure_live_cta_defaults' ) ) {
            wi_webinarignition_ensure_live_cta_defaults( $webinar );
        }
        if ( function_exists( 'wi_apply_auto_live_chat_qa_for_non_100ms' ) ) {
            $webinar = wi_apply_auto_live_chat_qa_for_non_100ms( $webinar, array(
                'context' => 'create_ailive',
            ) );
        }
        if ( function_exists( 'wi_webinarignition_ensure_min_registration_fields' ) ) {
            $webinar = wi_webinarignition_ensure_min_registration_fields( $webinar, ( isset( $webinar->webinar_lang ) ? $webinar->webinar_lang : $applang ) );
        }
        if ( 'ailive' === $clone && function_exists( 'wi_mail_notif_force_live_offset_scheduling' ) ) {
            $webinar = wi_mail_notif_force_live_offset_scheduling( $webinar, true );
        }
        if ( empty( $webinar->webinar_lang ) && !empty( $applang ) ) {
            $webinar->webinar_lang = $applang;
        }
        if ( class_exists( 'WebinarignitionManager' ) ) {
            $webinar->settings_language = WebinarignitionManager::webinarignition_resolve_settings_language_for_save( ( isset( $_POST['settings_language'] ) ? sanitize_text_field( wp_unslash( $_POST['settings_language'] ) ) : 'yes' ), ( isset( $webinar->webinar_lang ) ? (string) $webinar->webinar_lang : $applang ) );
        } elseif ( empty( $webinar->settings_language ) && !empty( $applang ) ) {
            $webinar->settings_language = $applang;
        }
        if ( function_exists( 'wi_webinarignition_ensure_giveaway_hidden_by_default' ) ) {
            $webinar = wi_webinarignition_ensure_giveaway_hidden_by_default( $webinar );
        }
        if ( class_exists( 'WiEventSchedule' ) ) {
            $webinar = WiEventSchedule::wi_sync_stored_formats_from_locale( $webinar );
        }
        update_option( 'webinarignition_campaign_' . $campaignID, $webinar );
        if ( function_exists( 'wi_campaign_type_sync_after_campaign_save' ) ) {
            wi_campaign_type_sync_after_campaign_save( $campaignID );
        }
        if ( function_exists( 'wi_apply_campaign_page_mode' ) && function_exists( 'wi_page_mode_from_import_object' ) ) {
            if ( 'page_builder' === $wi_ai_page_output_path ) {
                $wi_import_mode = 'gb_sc_custom';
                $wi_linked_for_mode = array();
                if ( !empty( $created_thank_you_page_id ) ) {
                    $wi_linked_for_mode[] = (int) $created_thank_you_page_id;
                }
            } else {
                $wi_import_mode = wi_page_mode_from_import_object( $webinar );
                $wi_linked_for_mode = array_filter( array_map( 'intval', $all_registration_page_ids ) );
                if ( !empty( $created_thank_you_page_id ) ) {
                    $wi_linked_for_mode[] = (int) $created_thank_you_page_id;
                }
            }
            wi_apply_campaign_page_mode( $campaignID, $wi_import_mode, $wi_linked_for_mode );
        }
        if ( function_exists( 'wi_auto_classify_registration_pages' ) ) {
            wi_auto_classify_registration_pages( $campaignID );
        }
    } elseif ( 'auto' === $clone ) {
        if ( $created_thank_you_page_id <= 0 ) {
            $thank_you_page_title = ( isset( $_POST['appname'] ) ? $maintitle . ' ' . __( 'Thank You', 'webinar-ignition' ) : null );
            $created_thank_you_page_id = webinarignition_create_thank_you_page( $campaignID, $applang, $thank_you_page_title );
        }
        // Data For New Webinar
        $webinar_starts_soon = ( !empty( $statusCheck->account_url ) ? __( 'Webinar Starts Very Soon', 'webinar-ignition' ) : 'Webinar Starts Very Soon' );
        $email_signup_sbj = ( !empty( $statusCheck->account_url ) ? __( '[Reminder] Your Webinar Information', 'webinar-ignition' ) : '[Reminder] Your Webinar Information' );
        $settings_language_save = ( isset( $_POST['settings_language'] ) ? sanitize_text_field( wp_unslash( $_POST['settings_language'] ) ) : '' );
        if ( class_exists( 'WebinarignitionManager' ) ) {
            $settings_language_save = WebinarignitionManager::webinarignition_resolve_settings_language_for_save( $settings_language_save, $applang );
        } elseif ( 'yes' === $settings_language_save || '' === $settings_language_save ) {
            $settings_language_save = $applang;
        }
        $dataArray = array(
            'id'                                         => (string) $campaignID,
            'webinar_lang'                               => $applang,
            'webinar_permalink'                          => get_permalink( $getPostID ),
            'webinarURLName2'                            => ( !empty( $_POST['webinarURLName2'] ) ? sanitize_text_field( wp_unslash( $_POST['webinarURLName2'] ) ) : (( !empty( $_POST['appname'] ) ? sanitize_text_field( wp_unslash( $_POST['appname'] ) ) : '' )) ),
            'settings_language'                          => $settings_language_save,
            'webinar_desc'                               => $desc,
            'webinar_host'                               => $host,
            'webinar_date'                               => 'AUTO',
            'lp_metashare_title'                         => $maintitle,
            'lp_metashare_desc'                          => $desc,
            'lp_main_headline'                           => '<h4 class="subheader">' . $lp_main_headline . ' ' . $host . '</h4><h2 id="229">' . $desc . '</h2>',
            'cd_headline'                                => '<h4 class="subheader">' . $cd_headline . '</h4><h2 margin-bottom: 30px;">' . $webinar_starts_soon . '</h2>',
            'email_signup_sbj'                           => $email_signup_sbj,
            'email_signup_body'                          => str_replace( '%%INTRO%%', $email_signup_intro, $email_signup_body ),
            'email_notiff_sbj_1'                         => $email_notiff_sbj_1 . " {$desc}",
            'email_notiff_body_1'                        => str_replace( '%%INTRO%%', $email_notiff_body_1, $emailSetup ),
            'email_notiff_sbj_2'                         => $email_notiff_sbj_2 . " {$desc}",
            'email_signup_heading'                       => $email_signup_heading,
            'email_signup_preview'                       => $email_signup_preview,
            'email_notiff_1_heading'                     => $email_notiff_1_heading,
            'email_notiff_1_preview'                     => $email_notiff_1_preview,
            'email_notiff_2_heading'                     => $email_notiff_2_heading,
            'email_notiff_2_preview'                     => $email_notiff_2_preview,
            'email_notiff_3_heading'                     => $email_notiff_3_heading,
            'email_notiff_3_preview'                     => $email_notiff_3_preview,
            'email_notiff_4_heading'                     => $email_notiff_4_heading,
            'email_notiff_4_preview'                     => $email_notiff_4_preview,
            'email_notiff_5_heading'                     => $email_notiff_5_heading,
            'email_notiff_5_preview'                     => $email_notiff_5_preview,
            'email_notiff_body_2'                        => str_replace( '%%INTRO%%', $email_notiff_body_2, $emailSetup ) . $systemRequirements,
            'email_notiff_sbj_3'                         => $email_notiff_sbj_3,
            'email_notiff_body_3'                        => str_replace( '%%INTRO%%', $email_notiff_body_3, $emailSetup ) . $systemRequirements,
            'email_notiff_sbj_4'                         => $email_notiff_sbj_4,
            'email_notiff_body_4'                        => str_replace( '%%INTRO%%', $email_notiff_body_4, $emailSetup ),
            'email_notiff_sbj_5'                         => $email_notiff_sbj_5 . " {$desc}",
            'email_notiff_body_5'                        => str_replace( '%%INTRO%%', $email_notiff_body_5, $emailSetup ),
            'twilio_msg'                                 => $twilio_msg . ' {LINK}',
            'email_twilio'                               => 'off',
            'lp_banner_bg_style'                         => 'hide',
            'webinar_banner_bg_style'                    => 'hide',
            'auto_saturday'                              => 'yes',
            'auto_sunday'                                => 'yes',
            'auto_thursday'                              => 'yes',
            'auto_monday'                                => 'yes',
            'auto_friday'                                => 'yes',
            'auto_tuesday'                               => 'yes',
            'auto_wednesday'                             => 'yes',
            'auto_time_1'                                => '16:00',
            'auto_time_2'                                => '18:00',
            'auto_time_3'                                => '20:00',
            'auto_video_length'                          => '60',
            'auto_translate_local'                       => 'Local Time',
            'ar_fields_order'                            => array('ar_name', 'ar_email'),
            'ar_required_fields'                         => array('ar_name', 'ar_email'),
            'ar_name'                                    => '',
            'ar_email'                                   => '',
            'lp_optin_name'                              => WebinarignitionManager::webinarignition_ar_field_translated_name( 'optName', $applang, true ),
            'lp_optin_email'                             => WebinarignitionManager::webinarignition_ar_field_translated_name( 'optEmail', $applang, true ),
            'lp_schedule_type'                           => 'customized',
            'auto_today'                                 => 'yes',
            'auto_day_offset'                            => 0,
            'auto_day_limit'                             => 7,
            'auto_blacklisted_dates'                     => '',
            'auto_timezone_type'                         => 'user_specific',
            'lp_background_color'                        => '',
            'lp_background_image'                        => '',
            'ty_share_image'                             => '',
            'lp_cta_bg_color'                            => 'transparent',
            'lp_cta_type'                                => '',
            'lp_cta_video_url'                           => '',
            'lp_cta_video_code'                          => '',
            'lp_sales_headline'                          => '',
            'lp_sales_headline_color'                    => '',
            'lp_sales_copy'                              => '',
            'lp_optin_headline'                          => '',
            'lp_webinar_host_block'                      => '',
            'lp_host_image'                              => '',
            'lp_host_info'                               => '',
            'paid_status'                                => '',
            'ar_code'                                    => '',
            'ar_custom_date_format'                      => '',
            'lp_optin_button'                            => '',
            'lp_optin_btn_color'                         => '',
            'lp_optin_spam'                              => '',
            'lp_optin_closed'                            => '',
            'custom_ty_url_state'                        => '',
            'ty_ticket_headline'                         => '',
            'ty_ticket_subheadline'                      => '',
            'ty_cta_bg_color'                            => 'transparent',
            'ty_cta_type'                                => '',
            'ty_cta_html'                                => '',
            'ty_webinar_headline'                        => '',
            'ty_webinar_subheadline'                     => '',
            'ty_webinar_url'                             => '',
            'ty_share_toggle'                            => '',
            'ty_step2_headline'                          => '',
            'ty_fb_share'                                => '',
            'ty_tw_share'                                => '',
            'ty_share_intro'                             => '',
            'ty_share_reveal'                            => '',
            'webinar_switch'                             => 'countdown',
            'total_cd'                                   => '',
            'cd_button_show'                             => '',
            'cd_button_copy'                             => '',
            'cd_button_color'                            => '',
            'cd_button'                                  => '',
            'cd_button_url'                              => '',
            'cd_headline2'                               => '',
            'cd_months'                                  => '',
            'cd_weeks'                                   => '',
            'cd_days'                                    => '',
            'cd_hours'                                   => '',
            'cd_minutes'                                 => '',
            'cd_seconds'                                 => '',
            'webinar_info_block'                         => 'default',
            'webinar_info_block_title'                   => '',
            'webinar_info_block_host'                    => '',
            'webinar_info_block_eventtitle'              => '',
            'webinar_info_block_desc'                    => '',
            'webinar_live_video'                         => '',
            'webinar_live_overlay'                       => '0',
            'webinar_live_bgcolor'                       => '',
            'webinar_banner_bg_color'                    => '',
            'webinar_banner_bg_repeater'                 => '',
            'webinar_banner_image'                       => '',
            'webinar_background_color'                   => '',
            'webinar_background_image'                   => '',
            'webinar_qa_title'                           => '',
            'webinar_qa'                                 => 'chat',
            'webinar_qa_name_placeholder'                => '',
            'webinar_qa_email_placeholder'               => '',
            'webinar_qa_desc_placeholder'                => '',
            'webinar_qa_button'                          => '',
            'webinar_qa_button_color'                    => '',
            'webinar_qa_thankyou'                        => '',
            'webinar_qa_custom'                          => '',
            'webinar_speaker'                            => '',
            'webinar_speaker_color'                      => '',
            'social_share_links'                         => '',
            'webinar_invite'                             => '',
            'webinar_invite_color'                       => '',
            'webinar_fb_share'                           => '',
            'webinar_tw_share'                           => '',
            'webinar_ld_share'                           => '',
            'webinar_callin'                             => '',
            'webinar_callin_copy'                        => '',
            'webinar_callin_color'                       => '',
            'webinar_callin_number'                      => '',
            'webinar_callin_color2'                      => '',
            'webinar_live'                               => '',
            'webinar_live_color'                         => '',
            'webinar_giveaway_toggle'                    => 'hide',
            'webinar_giveaway_title'                     => '',
            'webinar_giveaway'                           => '',
            'lp_banner_bg_color'                         => '',
            'lp_banner_bg_repeater'                      => '',
            'lp_banner_image'                            => '',
            'lp_cta_image'                               => '',
            'paid_headline'                              => '',
            'paid_button_type'                           => '',
            'paid_button_custom'                         => '',
            'payment_form'                               => '',
            'paid_btn_copy'                              => '',
            'paid_btn_color'                             => '',
            'stripe_secret_key'                          => '',
            'stripe_publishable_key'                     => '',
            'stripe_charge'                              => '',
            'stripe_charge_description'                  => '',
            'paid_pay_url'                               => '',
            'lp_fb_copy'                                 => '',
            'lp_fb_or'                                   => '',
            'lp_optin_btn_image'                         => '',
            'lp_optin_btn'                               => '',
            'custom_ty_url'                              => '',
            'ty_cta_video_url'                           => '',
            'ty_cta_video_code'                          => '',
            'ty_cta_image'                               => '',
            'ty_werbinar_custom_url'                     => '',
            'ty_ticket_webinar_option'                   => '',
            'ty_ticket_webinar'                          => '',
            'ty_webinar_option_custom_title'             => '',
            'ty_ticket_host_option'                      => '',
            'ty_ticket_host'                             => '',
            'ty_webinar_option_custom_host'              => '',
            'ty_ticket_date_option'                      => '',
            'ty_ticket_date'                             => '',
            'ty_webinar_option_custom_date'              => '',
            'ty_ticket_time_option'                      => '',
            'ty_ticket_time'                             => '',
            'ty_webinar_option_custom_time'              => '',
            'tycd_countdown'                             => '',
            'tycd_progress'                              => '',
            'tycd_years'                                 => '',
            'tycd_months'                                => '',
            'tycd_weeks'                                 => '',
            'tycd_days'                                  => '',
            'ty_add_to_calendar_option'                  => '',
            'ty_calendar_headline'                       => '',
            'ty_calendar_html'                           => '',
            'ty_calendar_google'                         => '',
            'ty_calendar_ical'                           => '',
            'skip_ty_page'                               => '',
            'txt_area'                                   => 'off',
            'skip_instant_acces_confirm_page'            => 'yes',
            'txt_headline'                               => '',
            'txt_placeholder'                            => '',
            'txt_btn'                                    => '',
            'txt_reveal'                                 => '',
            'replay_video'                               => '',
            'replay_optional'                            => '',
            'replay_cd_date'                             => '',
            'replay_cd_time'                             => '',
            'replay_cd_headline'                         => '',
            'replay_timed_style'                         => '',
            'replay_order_copy'                          => '',
            'replay_order_url'                           => '',
            'replay_order_html'                          => '',
            'replay_order_time'                          => '',
            'replay_closed'                              => '',
            'footer_copy'                                => '',
            'footer_branding'                            => '',
            'gdpr_field_visibility'                      => 'eu_only',
            'custom_lp_js'                               => '',
            'custom_lp_css'                              => '',
            'meta_site_title_ty'                         => '',
            'meta_desc_ty'                               => '',
            'custom_ty_js'                               => '',
            'custom_ty_css'                              => '',
            'meta_site_title_webinar'                    => '',
            'meta_desc_webinar'                          => '',
            'custom_webinar_js'                          => '',
            'custom_webinar_css'                         => '',
            'meta_site_title_replay'                     => '',
            'meta_desc_replay'                           => '',
            'custom_replay_js'                           => '',
            'custom_replay_css'                          => '',
            'footer_code'                                => '',
            'footer_code_ty'                             => '',
            'live_stats'                                 => '',
            'wp_head_footer'                             => '',
            'asset_guard_allowed_plugins'                => '',
            'email_signup'                               => '',
            'email_notiff_1'                             => '',
            'email_notiff_2'                             => '',
            'email_notiff_3'                             => '',
            'email_notiff_4'                             => 'off',
            'email_notiff_5'                             => 'off',
            'twilio_id'                                  => '',
            'twilio_token'                               => '',
            'twilio_number'                              => '',
            'webinar_source_toggle'                      => 'default',
            'webinar_video_type_toggle'                  => 'iframe',
            'webinar_youtube_url'                        => '',
            'webinar_youtube_gdpr'                       => 'no',
            'auto_video_url'                             => 'https://demo.webinarignition.com/wp-content/uploads/wi-15-demo-woo-3-optim.mp4',
            'auto_video_load'                            => '',
            'webinar_show_videojs_controls'              => '',
            'webinar_iframe_source'                      => '',
            'auto_action'                                => 'time',
            'auto_action_time'                           => '',
            'auto_action_max_width'                      => '',
            'auto_action_transparency'                   => '',
            'auto_action_copy'                           => wi_webinarignition_default_auto_action_copy_freemius(),
            'auto_action_btn_copy'                       => 'Mid‑Webinar‑Offer',
            'auto_action_url'                            => '',
            'replay_order_color'                         => '',
            'auto_redirect'                              => '',
            'auto_redirect_url'                          => '',
            'auto_redirect_delay'                        => 0,
            'auto_timezone_custom'                       => '',
            'auto_time_fixed'                            => '',
            'auto_timezone_fixed'                        => '',
            'delayed_day_offset'                         => '',
            'auto_time_delayed'                          => '',
            'delayed_timezone_type'                      => '',
            'auto_timezone_user_specific_name'           => '',
            'auto_timezone_delayed'                      => '',
            'delayed_blacklisted_dates'                  => '',
            'auto_translate_instant'                     => '',
            'auto_translate_headline1'                   => '',
            'auto_translate_subheadline1'                => '',
            'auto_translate_headline2'                   => '',
            'auto_translate_subheadline2'                => '',
            'lp_webinar_subheadline'                     => '',
            'fb_id'                                      => '',
            'fb_secret'                                  => '',
            'auto_video_url2'                            => '',
            'auto_date_fixed'                            => '',
            'auto_replay'                                => '',
            'protected_webinar_id'                       => 'protected',
            'email_verification'                         => 'global',
            'protected_webinar_redirection'              => '',
            'limit_lead_visit'                           => 'disabled',
            'limit_lead_timer'                           => '30',
            'webinar_status'                             => 'draft',
            'cta_position'                               => 'outer',
            'cta_alignment'                              => 'Center',
            'console_q_notifications'                    => 'no',
            'qstn_notification_email_sbj'                => __( 'You have new support questions for webinar ', 'webinar-ignition' ) . $desc,
            'enable_first_question_notification'         => 'no',
            'enable_after_webinar_question_notification' => 'no',
            'first_question_notification_sent'           => 'no',
            'after_webinar_question_notification_sent'   => 'no',
            'qstn_notification_email_body'               => __( 'Hi', 'webinar-ignition' ) . ' {support}, {attendee} ' . __( 'has asked a question in the', 'webinar-ignition' ) . ' {webinarTitle} ' . __( 'webinar and needs an answer. Click', 'webinar-ignition' ) . ' {link} ' . __( 'to answer this question now.', 'webinar-ignition' ),
            'templates_version'                          => 2,
            'date_format'                                => ( isset( $_POST['date_format'] ) ? sanitize_text_field( wp_unslash( $_POST['date_format'] ) ) : '' ),
            'date_format_custom'                         => ( isset( $_POST['date_format_custom'] ) ? sanitize_text_field( wp_unslash( $_POST['date_format_custom'] ) ) : '' ),
            'date_format_custom_new'                     => ( isset( $_POST['date_format_custom_new'] ) ? sanitize_text_field( wp_unslash( $_POST['date_format_custom_new'] ) ) : '' ),
            'time_format'                                => ( isset( $_POST['time_format'] ) ? sanitize_text_field( wp_unslash( $_POST['time_format'] ) ) : '' ),
            'time_format_custom'                         => ( isset( $_POST['time_format_custom'] ) ? sanitize_text_field( wp_unslash( $_POST['time_format_custom'] ) ) : '' ),
            'display_day'                                => ( isset( $_POST['display_day'] ) ? sanitize_text_field( wp_unslash( $_POST['display_day'] ) ) : '' ),
            'auto_weekdays_1'                            => array(
                'mon',
                'tue',
                'wed',
                'thu',
                'fri',
                'sat',
                'sun'
            ),
            'auto_weekdays_2'                            => array(
                'mon',
                'tue',
                'wed',
                'thu',
                'fri',
                'sat',
                'sun'
            ),
            'auto_weekdays_3'                            => array(
                'mon',
                'tue',
                'wed',
                'thu',
                'fri',
                'sat',
                'sun'
            ),
            'display_tz'                                 => 'no',
            'custom_registration_page'                   => $all_registration_page_ids,
            'default_registration_page'                  => ( $default_registration_page_id > 0 ? (string) $default_registration_page_id : '' ),
            'custom_registration_pages'                  => $templates,
            'wi_registration_pages_usage_mode'           => 'all',
            'custom_thankyou_page'                       => ( $created_thank_you_page_id > 0 ? (string) $created_thank_you_page_id : '' ),
            'cta_position'                               => 'outer',
            'auto_action_time'                           => '00:01',
            'auto_action_time_end'                       => '02:00',
            'cta_iframe'                                 => 'no',
        );
        $obj = webinarignition_array_to_object( $dataArray );
        $obj->wi_show_day = ( isset( $_POST['wi_show_day'] ) && !empty( $_POST['wi_show_day'] ) ? 1 : 0 );
        $obj->day_string = ( isset( $_POST['day_string'] ) && !empty( $_POST['day_string'] ) ? sanitize_text_field( wp_unslash( $_POST['day_string'] ) ) : 'D' );
        $obj->campaign_type = 'gb';
        $obj = $wi_apply_new_global_streaming_defaults( $obj );
        // save
        update_option( 'webinarignition_campaign_' . $campaignID, $obj );
        if ( function_exists( 'wi_campaign_type_sync_after_campaign_save' ) ) {
            wi_campaign_type_sync_after_campaign_save( $campaignID );
        }
    } else {
        // get option from parent campaign
        $cloneParent = WebinarignitionManager::webinarignition_get_webinar_data( $clone );
        $cloneParent->id = (string) $campaignID;
        $cloneParent->webinarURLName2 = $maintitle;
        $cloneParent->webinar_desc = sanitize_text_field( wp_unslash( $_POST['webinar_desc'] ) );
        $cloneParent->lp_metashare_title = $maintitle;
        $cloneParent->lp_metashare_desc = $maintitle;
        $cloneParent->custom_registration_page = $all_registration_page_ids;
        $cloneParent->default_registration_page = ( $default_registration_page_id > 0 ? (string) $default_registration_page_id : '' );
        $imported_custom_pages = ( isset( $cloneParent->custom_registration_pages ) ? $cloneParent->custom_registration_pages : array() );
        if ( is_object( $imported_custom_pages ) ) {
            $imported_custom_pages = json_decode( wp_json_encode( $imported_custom_pages ), true );
        }
        foreach ( $created_registration_page_ids as $index => $page_id ) {
            $template_key = 'template_' . ($index + 1);
            if ( isset( $imported_custom_pages[$template_key] ) ) {
                // Get imported content (it's JSON encoded string in the export)
                $imported_content_encoded = $imported_custom_pages[$template_key]['content'] ?? '';
                $imported_title = $imported_custom_pages[$template_key]['title'] ?? '';
                // Decode to get the raw HTML/Block content (fallback to raw if decode fails)
                $imported_content = json_decode( $imported_content_encoded, true );
                if ( empty( $imported_content ) && !empty( $imported_content_encoded ) ) {
                    $imported_content = $imported_content_encoded;
                }
                // Replace placeholder IDs with the newly created webinar ID
                $imported_content = preg_replace( '/(\\[wi_webinar_block\\b[^]]*?\\bid=")(\\d+)(")/', '${1}' . $campaignID . '${3}', $imported_content );
                // Update the page content
                if ( !empty( $imported_content ) ) {
                    wp_update_post( array(
                        'ID'           => $page_id,
                        'post_title'   => wp_strip_all_tags( $imported_title ),
                        'post_content' => $imported_content,
                    ) );
                }
                // Update the ID in the webinar object to the new page ID
                $imported_custom_pages[$template_key]['page_id'] = $page_id;
                // Persist content with the correct webinar ID for future edits/exports
                if ( !empty( $imported_content ) ) {
                    $imported_custom_pages[$template_key]['content'] = json_encode( $imported_content );
                }
            }
        }
        $cloneParent->lp_main_headline = "<h4 class='subheader'>" . $lp_main_headline . ' ' . $cloneParent->webinar_host . "</h4><h2 style='margin-top: -10px;'>" . $desc . '</h2>';
        // Create Thank You page for cloned webinar if not already set
        if ( empty( $cloneParent->custom_thankyou_page ) ) {
            $thank_you_page_title = ( isset( $_POST['appname'] ) ? $maintitle . ' ' . __( 'Thank You', 'webinar-ignition' ) : null );
            $created_thank_you_page_id = webinarignition_create_thank_you_page( $campaignID, $applang, $thank_you_page_title );
            if ( $created_thank_you_page_id > 0 ) {
                $cloneParent->custom_thankyou_page = (string) $created_thank_you_page_id;
            }
        }
        $wi_parent_campaign_id_for_type = ( is_numeric( $clone ) ? (int) $clone : 0 );
        if ( $wi_parent_campaign_id_for_type > 0 && function_exists( 'wi_get_campaign_type' ) ) {
            $cloneParent->campaign_type = wi_get_campaign_type( $wi_parent_campaign_id_for_type );
        } elseif ( function_exists( 'wi_classify_campaign_type_from_data' ) ) {
            $cloneParent->campaign_type = wi_classify_campaign_type_from_data( $campaignID, $cloneParent );
        } else {
            $cloneParent->campaign_type = 'hc';
        }
        $cloneParent = $wi_preserve_imported_streaming_defaults( $cloneParent );
        update_option( 'webinarignition_campaign_' . $campaignID, $cloneParent );
        if ( function_exists( 'wi_campaign_type_sync_after_campaign_save' ) ) {
            wi_campaign_type_sync_after_campaign_save( $campaignID );
        }
        $wi_parent_campaign_id = ( is_numeric( $clone ) ? (int) $clone : 0 );
        if ( $wi_parent_campaign_id > 0 && function_exists( 'wi_apply_campaign_page_mode' ) && function_exists( 'wi_get_page_mode' ) ) {
            $wi_parent_mode = wi_get_page_mode( $wi_parent_campaign_id );
            $wi_linked_for_mode = array_filter( array_map( 'intval', $all_registration_page_ids ) );
            if ( !empty( $created_thank_you_page_id ) ) {
                $wi_linked_for_mode[] = (int) $created_thank_you_page_id;
            }
            wi_apply_campaign_page_mode( $campaignID, $wi_parent_mode, $wi_linked_for_mode );
        }
        if ( function_exists( 'wi_auto_classify_registration_pages' ) ) {
            wi_auto_classify_registration_pages( $campaignID );
        }
    }
    //end if
    // Sanitize the campaign ID
    $campaignID = intval( $campaignID );
    // Assuming $campaignID is an integer
    $table_options = esc_sql( $wpdb->options );
    $webinar = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table_options}` WHERE option_name LIKE %s", "webinarignition_campaign_{$campaignID}" . '%' ), ARRAY_A );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    $webinar_settings_string = $webinar['option_id'] . $webinar['option_value'];
    $webinar_hashed_id = sha1( $webinar_settings_string );
    $map = get_option( 'webinarignition_map_campaign_hash_to_id', array() );
    $map_rev = get_option( 'webinarignition_map_campaign_id_to_hash', array() );
    $map[$webinar_hashed_id] = $campaignID;
    $map_rev[$campaignID] = $webinar_hashed_id;
    update_option( 'webinarignition_map_campaign_hash_to_id', $map );
    update_option( 'webinarignition_map_campaign_id_to_hash', $map_rev );
    switch_to_locale( $current_locale_temp );
    // $webinar_data_readable = $webinar;
    // if ( isset( $webinar_data_readable['option_value'] ) ) {
    // 	$webinar_data_readable['option_value'] = maybe_unserialize( $webinar_data_readable['option_value'] );
    // }
    // *****************************************************************************
    die;
}

/**
 * Creates three registration pages and associates them with a webinar
 * 
 * @param int $campaignID The ID of the webinar to associate with the pages
 * @param string $force_lang Optional. Force a specific locale.
 * @return array Array of created page IDs
 */
function webinarignition_create_registration_pages(  $campaignID, $force_lang = null, $template_names = array()  ) {
    $campaignID = absint( $campaignID );
    if ( $campaignID < 1 ) {
        return array();
    }
    $page_ids = array();
    $page_templates = array(
        1 => WEBINARIGNITION_PATH . 'templates/registration/template-1.php',
        2 => WEBINARIGNITION_PATH . 'templates/registration/template-2.php',
        3 => WEBINARIGNITION_PATH . 'templates/registration/template-3.php',
    );
    // Retrieve webinar data to access the language setting
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaignID );
    // Switch to webinar locale so translations in templates are applied correctly
    if ( !empty( $force_lang ) ) {
        if ( !is_object( $webinar_data ) ) {
            $webinar_data = new stdClass();
        }
        $webinar_data->webinar_lang = $force_lang;
    }
    if ( !empty( $webinar_data ) ) {
        WebinarignitionManager::webinarignition_set_locale( $webinar_data );
    }
    // Create three registration pages
    for ($i = 1; $i <= 3; $i++) {
        $page_title = ( $template_names && isset( $template_names['template_' . $i . '_title'] ) ? $template_names['template_' . $i . '_title'] : 'Webinar Registration Page ' . $i );
        // Get template content
        $template_path = $page_templates[$i];
        if ( file_exists( $template_path ) ) {
            // Get the template content and process it for the database
            ob_start();
            // Define placeholder if template uses PHP variable
            $webinar_id = '[WEBINAR_ID]';
            include $template_path;
            $template_content = ob_get_clean();
            // Clean up the shortcode format for Gutenberg
            $template_content = str_replace( 'echo do_shortcode(\'[wi_webinar_block id="\' . [WEBINAR_ID] . \'" block="reg_video_area" custom_video_url="" border="false"]\');', '[wi_webinar_block id="[WEBINAR_ID]" block="reg_video_area" custom_video_url="" border="false"]', $template_content );
            $template_content = str_replace( 'echo do_shortcode(\'[wi_webinar_block id="\' . [WEBINAR_ID] . \'" block="reg_main_headline"]\');', '[wi_webinar_block id="[WEBINAR_ID]" block="reg_main_headline"]', $template_content );
            $template_content = str_replace( 'echo do_shortcode(\'[wi_webinar_block id="\' . [WEBINAR_ID] . \'" block="reg_optin_section" readonly="false"]\');', '[wi_webinar_block id="[WEBINAR_ID]" block="reg_optin_section" readonly="false"]', $template_content );
            $template_content = str_replace( 'echo do_shortcode(\'[webinarignition_footer]\');', '[webinarignition_footer]', $template_content );
            $page_args = array(
                'post_title'   => $page_title,
                'post_type'    => 'page',
                'post_content' => $template_content,
                'post_status'  => 'publish',
                'post_author'  => get_current_user_id(),
            );
            // Insert the page
            $page_id = wp_insert_post( $page_args );
            if ( $page_id ) {
                // Set the webinar ID as meta for the page
                update_post_meta( $page_id, 'webinarignitionx_webinar_id', $campaignID );
                // Also set the meta box select for compatibility
                update_post_meta( $page_id, 'webinarignitionx_meta_box_select', $campaignID );
                // Optionally, you could also store which registration page this is
                update_post_meta( $page_id, 'webinarignition_registration_page_number', $i );
                // Set template
                update_post_meta( $page_id, 'wi_reg_page_template', 'template-' . $i );
                // Mark as WI-created in Gutenberg mode so auto-classify never treats it as a custom SC page.
                update_post_meta( $page_id, '_wi_created_by_wi', '1' );
                $_wi_reg_page_mode = 'gutenberg';
                if ( function_exists( 'wi_is_hc' ) && wi_is_hc( $campaignID ) && false !== strpos( $template_content, '[wi_webinar_block' ) ) {
                    $_wi_reg_page_mode = 'gb_sc_custom';
                }
                update_post_meta( $page_id, '_wi_page_mode', $_wi_reg_page_mode );
                // Block / classic template id for active theme (not hardcoded TT5).
                $wi_reg_tpl = ( function_exists( 'webinarignition_get_registration_template_name' ) ? webinarignition_get_registration_template_name() : 'twentytwentyfive//page-webinar-registration' );
                update_post_meta( $page_id, '_wp_page_template', $wi_reg_tpl );
                // IMPORTANT: Replace [WEBINAR_ID] placeholder with actual webinar ID
                $updated_content = ( function_exists( 'webinarignition_replace_wi_webinar_id_placeholders_in_content' ) ? webinarignition_replace_wi_webinar_id_placeholders_in_content( $template_content, $campaignID ) : str_replace( '[WEBINAR_ID]', $campaignID, $template_content ) );
                // Update the page content with the actual webinar ID
                wp_update_post( array(
                    'ID'           => $page_id,
                    'post_content' => $updated_content,
                ) );
                $page_ids[] = $page_id;
                // Ensure Twenty Twenty-Five theme is available for this registration page
                webinarignition_ensure_twentytwentyfive_theme();
                // Ensure the template exists in DB so it can be edited without ID errors
                if ( class_exists( 'WebinarIgnition_Theme_Manager' ) ) {
                    WebinarIgnition_Theme_Manager::ensure_template_in_db();
                }
            }
        }
    }
    return $page_ids;
}

/**
 * Creates a Thank You page and associates it with a webinar
 * 
 * @param int $campaignID The ID of the webinar to associate with the page
 * @param string $force_lang Optional. Force a specific locale.
 * @param string $page_title Optional. Custom page title.
 * @return int|false The created page ID on success, false on failure
 */
function webinarignition_create_thank_you_page(  $campaignID, $force_lang = null, $page_title = null  ) {
    $campaignID = absint( $campaignID );
    if ( $campaignID < 1 ) {
        return 0;
    }
    if ( function_exists( 'wi_get_campaign_default_gb_thankyou_page_id' ) ) {
        $existing = (int) wi_get_campaign_default_gb_thankyou_page_id( $campaignID );
        if ( $existing > 0 && 'page' === get_post_type( $existing ) ) {
            return $existing;
        }
    }
    if ( function_exists( 'get_webinar_thank_you_pages' ) ) {
        $ty_pages = get_webinar_thank_you_pages( $campaignID );
        if ( !empty( $ty_pages ) && is_array( $ty_pages ) ) {
            $first = $ty_pages[0];
            $existing = ( is_object( $first ) && isset( $first->ID ) ? (int) $first->ID : 0 );
            if ( $existing > 0 ) {
                return $existing;
            }
        }
    }
    $template_path = WEBINARIGNITION_PATH . 'templates/thankyou/template-thankyou.php';
    // Retrieve webinar data to access the language setting
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaignID );
    // Switch to webinar locale so translations in templates are applied correctly
    if ( !empty( $force_lang ) ) {
        if ( !is_object( $webinar_data ) ) {
            $webinar_data = new stdClass();
        }
        $webinar_data->webinar_lang = $force_lang;
    }
    if ( !empty( $webinar_data ) ) {
        WebinarignitionManager::webinarignition_set_locale( $webinar_data );
    }
    // Determine page title
    if ( empty( $page_title ) ) {
        $webinar_name = ( !empty( $webinar_data->webinarURLName2 ) ? $webinar_data->webinarURLName2 : '' );
        $page_title = ( !empty( $webinar_name ) ? $webinar_name . ' ' . __( 'Thank You', 'webinar-ignition' ) : __( 'Webinar Thank You Page', 'webinar-ignition' ) );
    }
    if ( !file_exists( $template_path ) ) {
        return false;
    }
    // Get the template content and process it for the database
    ob_start();
    // Define placeholder if template uses PHP variable
    $webinar_id = '[WEBINAR_ID]';
    include $template_path;
    $template_content = ob_get_clean();
    $page_args = array(
        'post_title'   => $page_title,
        'post_type'    => 'page',
        'post_content' => $template_content,
        'post_status'  => 'publish',
        'post_author'  => get_current_user_id(),
    );
    // Insert the page
    $page_id = wp_insert_post( $page_args );
    if ( $page_id ) {
        // Set the webinar ID as meta for the page (same pattern as registration pages)
        update_post_meta( $page_id, 'webinarignitionx_webinar_id', $campaignID );
        // Also set the meta box select for compatibility
        update_post_meta( $page_id, 'webinarignitionx_meta_box_select', $campaignID );
        // Mark this as a Thank You page
        update_post_meta( $page_id, 'webinarignition_thank_you_page', 'yes' );
        update_post_meta( $page_id, '_wi_created_by_wi', '1' );
        $wi_reg_tpl = ( function_exists( 'webinarignition_get_registration_template_name' ) ? webinarignition_get_registration_template_name() : 'twentytwentyfive//page-webinar-registration' );
        update_post_meta( $page_id, '_wp_page_template', $wi_reg_tpl );
        // IMPORTANT: Replace [WEBINAR_ID] placeholder with actual webinar ID
        $updated_content = str_replace( '[WEBINAR_ID]', $campaignID, $template_content );
        // Update the page content with the actual webinar ID
        wp_update_post( array(
            'ID'           => $page_id,
            'post_content' => $updated_content,
        ) );
        if ( function_exists( 'wi_ty_ensure_default_gutenberg_thankyou_content' ) ) {
            wi_ty_ensure_default_gutenberg_thankyou_content( $page_id, (int) $campaignID );
        }
        // Ensure Twenty Twenty-Five theme is available for this Thank You page
        webinarignition_ensure_twentytwentyfive_theme();
        // Ensure the template exists in DB so it can be edited without ID errors
        if ( class_exists( 'WebinarIgnition_Theme_Manager' ) ) {
            WebinarIgnition_Theme_Manager::ensure_template_in_db();
        }
    }
    return $page_id;
}

// Edit Campaign
add_action( 'wp_ajax_webinarignition_edit', 'webinarignition_edit_callback' );
/**
 * Legacy no-op: Modern Room renders on the registration URL; no HCR shortcode seeding.
 *
 * @param int         $campaign_id  Webinar campaign id.
 * @param int         $page_id      Room edit page id.
 * @param object|null $webinar_data Optional campaign row.
 * @return void
 */
function wi_maybe_seed_gb_modern_room_edit_page_content(  $campaign_id, $page_id, $webinar_data = null  ) {
    return;
}

/**
 * Remove in-page [webinarignition_footer] from GB Modern Room editor pages (template supplies footer).
 *
 * @param int $page_id Page ID.
 * @return void
 */
function wi_strip_gb_modern_room_page_footer_shortcode(  $page_id  ) {
    $page_id = absint( $page_id );
    if ( $page_id < 1 || (int) get_post_meta( $page_id, '_wi_gb_modern_room_edit_page', true ) < 1 ) {
        return;
    }
    $post = get_post( $page_id );
    if ( !$post instanceof WP_Post ) {
        return;
    }
    $content = (string) $post->post_content;
    if ( false === stripos( $content, 'webinarignition_footer' ) ) {
        return;
    }
    $updated = preg_replace( '/<!-- wp:shortcode -->\\s*\\[webinarignition_footer\\]\\s*<!-- \\/wp:shortcode -->\\s*\\n?/i', '', $content );
    $updated = preg_replace( '/\\[webinarignition_footer\\]\\s*/i', '', (string) $updated );
    $updated = trim( (string) $updated );
    if ( $updated === $content ) {
        return;
    }
    wp_update_post( array(
        'ID'           => $page_id,
        'post_content' => $updated,
    ) );
}

/**
 * Find the GB Modern Room editor page (does not change live join URL when custom_webinar_page is empty).
 *
 * @param int $campaign_id Campaign id.
 * @return int
 */
function wi_find_gb_modern_room_edit_page_id(  $campaign_id  ) {
    $campaign_id = absint( $campaign_id );
    if ( $campaign_id < 1 ) {
        return 0;
    }
    $pages = get_posts( array(
        'post_type'              => 'page',
        'post_status'            => array('publish', 'draft', 'private'),
        'posts_per_page'         => 1,
        'fields'                 => 'ids',
        'no_found_rows'          => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
        'meta_key'               => '_wi_gb_modern_room_edit_page',
        'meta_value'             => (string) $campaign_id,
    ) );
    return ( !empty( $pages[0] ) ? absint( $pages[0] ) : 0 );
}

/**
 * Create or return the editable GB Modern Room page (room shortcodes, WebinarIgnition template).
 *
 * @param int         $campaign_id  Campaign id.
 * @param object|null $webinar_data Optional campaign row.
 * @return int Page id or 0.
 */
function wi_ensure_gb_modern_room_edit_page(  $campaign_id, $webinar_data = null  ) {
    $campaign_id = absint( $campaign_id );
    if ( $campaign_id < 1 ) {
        return 0;
    }
    if ( !function_exists( 'wi_is_gb' ) || !wi_is_gb( $campaign_id ) ) {
        return 0;
    }
    if ( function_exists( 'wi_is_hc' ) && wi_is_hc( $campaign_id ) ) {
        return 0;
    }
    $existing = wi_find_gb_modern_room_edit_page_id( $campaign_id );
    if ( $existing > 0 && function_exists( 'wi_strip_gb_modern_room_page_footer_shortcode' ) ) {
        wi_strip_gb_modern_room_page_footer_shortcode( $existing );
    }
    return ( $existing > 0 ? $existing : 0 );
}

function webinarignition_edit_callback() {
    if ( !current_user_can( 'edit_posts' ) ) {
        wp_send_json_error( array(
            'message' => 'Insufficient permissions',
        ), 403 );
    }
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    //We need to process whole input here as we need the data
    $post_input = filter_input_array( INPUT_POST );
    $webinar_iid = sanitize_text_field( $post_input['id'] );
    $webinar_oold_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_iid );
    $hundered_saved_template = ( !empty( $webinar_oold_data->hunderedms_template ) ? esc_html( $webinar_oold_data->hunderedms_template ) : '' );
    $room_id = ( isset( $webinar_oold_data->hunderedms_template_room_id ) && !empty( $webinar_oold_data->hunderedms_template_room_id ) ? esc_html( $webinar_oold_data->hunderedms_template_room_id ) : '' );
    $hundered_ms_template_saved_subdomain = ( isset( $webinar_oold_data->hundered_ms_template_subdomain ) && !empty( $webinar_oold_data->hundered_ms_template_subdomain ) ? esc_html( $webinar_oold_data->hundered_ms_template_subdomain ) : '' );
    $admin_meeting_code = ( isset( $webinar_oold_data->admin_meeting_code ) && !empty( $webinar_oold_data->admin_meeting_code ) ? esc_html( $webinar_oold_data->admin_meeting_code ) : '' );
    $attendee_meeting_code = ( isset( $webinar_oold_data->attendee_meeting_code ) && !empty( $webinar_oold_data->attendee_meeting_code ) ? esc_html( $webinar_oold_data->attendee_meeting_code ) : '' );
    $post_input['webinar_switch'] = $webinar_oold_data->webinar_switch;
    $wi_old_streaming_use_global = ( function_exists( 'wi_streaming_use_global_100ms' ) && is_object( $webinar_oold_data ) && wi_streaming_use_global_100ms( $webinar_oold_data ) ? 'yes' : 'no' );
    $wi_streaming_use_global = ( isset( $post_input['wi_streaming_use_global'] ) ? sanitize_text_field( wp_unslash( $post_input['wi_streaming_use_global'] ) ) : $wi_old_streaming_use_global );
    if ( 'no' !== $wi_streaming_use_global ) {
        $wi_streaming_use_global = 'yes';
    }
    $post_input['wi_streaming_use_global'] = $wi_streaming_use_global;
    $wi_video_integration = ( isset( $post_input['video_integration'] ) ? sanitize_text_field( wp_unslash( $post_input['video_integration'] ) ) : '' );
    $wi_video_integration = ( function_exists( 'wi_normalize_streaming_video_integration' ) ? wi_normalize_streaming_video_integration( $wi_video_integration ) : $wi_video_integration );
    if ( '' === $wi_video_integration && is_object( $webinar_oold_data ) ) {
        if ( 'yes' === $wi_old_streaming_use_global && function_exists( 'wi_get_global_streaming_profile' ) ) {
            $wi_global_profile = wi_get_global_streaming_profile();
            $wi_video_integration = ( isset( $wi_global_profile['video_integration'] ) ? (string) $wi_global_profile['video_integration'] : '' );
        } elseif ( function_exists( 'wi_infer_current_webinar_streaming_type' ) ) {
            $wi_video_integration = wi_infer_current_webinar_streaming_type( $webinar_oold_data );
        }
    }
    if ( '' === $wi_video_integration ) {
        $wi_video_integration = 'embeded_video';
    }
    if ( 'embeded_video' === $wi_video_integration && is_object( $webinar_oold_data ) && function_exists( 'wi_license_includes_100ms_admin_ui' ) && wi_license_includes_100ms_admin_ui() && function_exists( 'wi_webinar_has_saved_100ms_room_ready' ) && wi_webinar_has_saved_100ms_room_ready( $webinar_oold_data ) ) {
        $wi_posted_embed = ( isset( $post_input['webinar_live_video'] ) ? trim( (string) wp_unslash( $post_input['webinar_live_video'] ) ) : '' );
        $wi_posted_yt = ( isset( $post_input['webinar_youtube_url'] ) ? trim( (string) wp_unslash( $post_input['webinar_youtube_url'] ) ) : '' );
        $wi_old_mode = ( function_exists( 'wi_normalize_streaming_video_integration' ) ? wi_normalize_streaming_video_integration( $webinar_oold_data->video_integration ?? '' ) : trim( (string) ($webinar_oold_data->video_integration ?? '') ) );
        if ( '100_ms_integration' === $wi_old_mode && '' === $wi_posted_embed && '' === $wi_posted_yt ) {
            $wi_video_integration = '100_ms_integration';
        }
    }
    $post_input['video_integration'] = $wi_video_integration;
    $hundered_ms_template_subdomain = ( isset( $post_input['hundered_ms_template_subdomain'] ) ? sanitize_text_field( wp_unslash( $post_input['hundered_ms_template_subdomain'] ) ) : '' );
    $hunderedms_template = ( isset( $post_input['hunderedms_template'] ) ? sanitize_text_field( wp_unslash( $post_input['hunderedms_template'] ) ) : '' );
    if ( is_object( $webinar_oold_data ) ) {
        if ( '' === $hunderedms_template && !empty( $webinar_oold_data->hunderedms_template ) ) {
            $hunderedms_template = sanitize_text_field( (string) $webinar_oold_data->hunderedms_template );
        }
        if ( '' === $hundered_ms_template_subdomain && !empty( $webinar_oold_data->hundered_ms_template_subdomain ) ) {
            $hundered_ms_template_subdomain = sanitize_text_field( (string) $webinar_oold_data->hundered_ms_template_subdomain );
        }
        if ( '' === $room_id && !empty( $webinar_oold_data->hunderedms_template_room_id ) ) {
            $room_id = sanitize_text_field( (string) $webinar_oold_data->hunderedms_template_room_id );
        }
        if ( '' === $admin_meeting_code && !empty( $webinar_oold_data->admin_meeting_code ) ) {
            $admin_meeting_code = sanitize_text_field( (string) $webinar_oold_data->admin_meeting_code );
        }
        if ( '' === $attendee_meeting_code && !empty( $webinar_oold_data->attendee_meeting_code ) ) {
            $attendee_meeting_code = sanitize_text_field( (string) $webinar_oold_data->attendee_meeting_code );
        }
    }
    if ( '' !== $hunderedms_template && '' !== $hundered_ms_template_subdomain ) {
        $wi_100ms_template_subdomain_map = get_option( 'wi_100ms_template_subdomain_map', array() );
        if ( !is_array( $wi_100ms_template_subdomain_map ) ) {
            $wi_100ms_template_subdomain_map = array();
        }
        $wi_100ms_template_subdomain_map[$hunderedms_template] = $hundered_ms_template_subdomain;
        update_option( 'wi_100ms_template_subdomain_map', $wi_100ms_template_subdomain_map, false );
    }
    $token_in = ( isset( $post_input['hundered_ms_token'] ) ? trim( (string) wp_unslash( $post_input['hundered_ms_token'] ) ) : '' );
    $wi_normalize_100ms_role = static function ( $role ) {
        $role = strtolower( trim( (string) $role ) );
        $role = preg_replace( '/[^a-z0-9]+/', '-', $role );
        return trim( (string) $role, '-' );
    };
    $wi_100ms_room_code_map = array();
    $wi_100ms_existing_streams_by_role = array();
    if ( is_object( $webinar_oold_data ) && !empty( $webinar_oold_data->wi_100ms_language_streams ) && is_array( $webinar_oold_data->wi_100ms_language_streams ) ) {
        foreach ( $webinar_oold_data->wi_100ms_language_streams as $wi_existing_stream ) {
            if ( !is_array( $wi_existing_stream ) || empty( $wi_existing_stream['hms_role'] ) ) {
                continue;
            }
            $wi_existing_role_key = $wi_normalize_100ms_role( $wi_existing_stream['hms_role'] );
            if ( '' !== $wi_existing_role_key ) {
                $wi_100ms_existing_streams_by_role[$wi_existing_role_key] = $wi_existing_stream;
            }
        }
    }
    $wi_100ms_multilingual_enabled = isset( $post_input['wi_100ms_multilingual_enabled'] ) && 'yes' === sanitize_text_field( wp_unslash( $post_input['wi_100ms_multilingual_enabled'] ) );
    $wi_100ms_recreate_room = isset( $post_input['wi_100ms_recreate_room'] ) && 'yes' === sanitize_text_field( wp_unslash( $post_input['wi_100ms_recreate_room'] ) );
    $wi_100ms_language_default = ( isset( $post_input['wi_100ms_language_default'] ) ? absint( $post_input['wi_100ms_language_default'] ) : 0 );
    $wi_100ms_language_streams = array();
    $wi_100ms_posted_streams = ( isset( $post_input['wi_100ms_language_streams'] ) && is_array( $post_input['wi_100ms_language_streams'] ) ? $post_input['wi_100ms_language_streams'] : array() );
    foreach ( array_slice(
        $wi_100ms_posted_streams,
        0,
        4,
        true
    ) as $wi_stream_index => $wi_stream_input ) {
        if ( !is_array( $wi_stream_input ) ) {
            continue;
        }
        $wi_label = ( isset( $wi_stream_input['label'] ) ? sanitize_text_field( wp_unslash( $wi_stream_input['label'] ) ) : '' );
        $wi_lang = ( isset( $wi_stream_input['language_code'] ) ? sanitize_key( wp_unslash( $wi_stream_input['language_code'] ) ) : '' );
        $wi_role = ( isset( $wi_stream_input['hms_role'] ) ? $wi_normalize_100ms_role( wp_unslash( $wi_stream_input['hms_role'] ) ) : '' );
        if ( '' === $wi_label && '' === $wi_role ) {
            continue;
        }
        if ( '' === $wi_lang ) {
            $wi_lang = sanitize_key( $wi_label );
        }
        if ( '' === $wi_role && '' !== $wi_lang ) {
            $wi_role = 'viewer-' . $wi_lang;
        }
        $wi_existing_stream = ( isset( $wi_100ms_existing_streams_by_role[$wi_role] ) ? $wi_100ms_existing_streams_by_role[$wi_role] : array() );
        $wi_100ms_language_streams[] = array(
            'label'             => $wi_label,
            'language_code'     => $wi_lang,
            'hms_role'          => $wi_role,
            'hms_attendee_code' => ( isset( $wi_existing_stream['hms_attendee_code'] ) ? sanitize_text_field( $wi_existing_stream['hms_attendee_code'] ) : '' ),
            'hms_admin_code'    => ( isset( $wi_existing_stream['hms_admin_code'] ) ? sanitize_text_field( $wi_existing_stream['hms_admin_code'] ) : '' ),
            'is_default'        => (int) $wi_stream_index === $wi_100ms_language_default,
        );
    }
    if ( !empty( $wi_100ms_language_streams ) && !array_filter( wp_list_pluck( $wi_100ms_language_streams, 'is_default' ) ) ) {
        $wi_100ms_language_streams[0]['is_default'] = true;
    }
    $wi_100ms_admin_role = ( isset( $post_input['wi_100ms_admin_role'] ) ? $wi_normalize_100ms_role( wp_unslash( $post_input['wi_100ms_admin_role'] ) ) : '' );
    $wi_100ms_participant_role = ( isset( $post_input['wi_100ms_participant_role'] ) ? $wi_normalize_100ms_role( wp_unslash( $post_input['wi_100ms_participant_role'] ) ) : '' );
    if ( '' === $wi_100ms_admin_role && is_object( $webinar_oold_data ) && !empty( $webinar_oold_data->wi_100ms_admin_role ) ) {
        $wi_100ms_admin_role = $wi_normalize_100ms_role( $webinar_oold_data->wi_100ms_admin_role );
    }
    if ( '' === $wi_100ms_participant_role && is_object( $webinar_oold_data ) && !empty( $webinar_oold_data->wi_100ms_participant_role ) ) {
        $wi_100ms_participant_role = $wi_normalize_100ms_role( $webinar_oold_data->wi_100ms_participant_role );
    }
    if ( '' === $wi_100ms_admin_role ) {
        $wi_100ms_admin_role = 'host';
    }
    if ( '' === $wi_100ms_participant_role ) {
        $wi_100ms_participant_role = 'guest';
    }
    $post_input['wi_100ms_admin_role'] = $wi_100ms_admin_role;
    $post_input['wi_100ms_participant_role'] = $wi_100ms_participant_role;
    $post_input['wi_100ms_multilingual_enabled'] = ( $wi_100ms_multilingual_enabled ? 'yes' : 'no' );
    $wi_save_video_type_toggle = ( isset( $post_input['webinar_video_type_toggle'] ) ? sanitize_text_field( wp_unslash( $post_input['webinar_video_type_toggle'] ) ) : 'iframe' );
    if ( 'youtube' !== $wi_save_video_type_toggle && function_exists( 'wi_parse_embed_language_streams_from_post' ) ) {
        $wi_embed_parsed = wi_parse_embed_language_streams_from_post( $post_input );
    } else {
        $wi_embed_parsed = array(
            'enabled' => false,
            'streams' => array(),
        );
    }
    $post_input['wi_embed_multilingual_enabled'] = ( !empty( $wi_embed_parsed['enabled'] ) ? 'yes' : 'no' );
    $post_input['wi_embed_language_streams'] = ( !empty( $wi_embed_parsed['streams'] ) ? $wi_embed_parsed['streams'] : array() );
    if ( 'youtube' !== $wi_save_video_type_toggle && !empty( $wi_embed_parsed['enabled'] ) && !empty( $wi_embed_parsed['streams'] ) ) {
        foreach ( $wi_embed_parsed['streams'] as $wi_embed_stream ) {
            if ( !empty( $wi_embed_stream['is_default'] ) && !empty( $wi_embed_stream['embed_code'] ) ) {
                $post_input['webinar_live_video'] = $wi_embed_stream['embed_code'];
                break;
            }
        }
    }
    $post_input['wi_100ms_language_streams'] = $wi_100ms_language_streams;
    $wi_100ms_global_default_streams = array();
    foreach ( $wi_100ms_language_streams as $wi_language_stream ) {
        $wi_100ms_global_default_streams[] = array(
            'label'         => ( isset( $wi_language_stream['label'] ) ? sanitize_text_field( $wi_language_stream['label'] ) : '' ),
            'language_code' => ( isset( $wi_language_stream['language_code'] ) ? sanitize_key( $wi_language_stream['language_code'] ) : '' ),
            'hms_role'      => ( isset( $wi_language_stream['hms_role'] ) ? $wi_normalize_100ms_role( $wi_language_stream['hms_role'] ) : '' ),
            'is_default'    => !empty( $wi_language_stream['is_default'] ),
        );
    }
    $wi_global_management_token = (string) get_option( 'hundered_ms_management_token', '' );
    $wi_100ms_bearer_before_save = $wi_global_management_token;
    if ( 'yes' === $wi_streaming_use_global ) {
        update_option( 'wi_streaming_global_video_integration', $wi_video_integration, false );
        if ( 'embeded_video' === $wi_video_integration ) {
            $wi_global_video_type = ( isset( $post_input['webinar_video_type_toggle'] ) ? sanitize_text_field( wp_unslash( $post_input['webinar_video_type_toggle'] ) ) : 'iframe' );
            if ( !in_array( $wi_global_video_type, array('youtube', 'iframe'), true ) ) {
                $wi_global_video_type = 'iframe';
            }
            update_option( 'wi_streaming_global_webinar_video_type_toggle', $wi_global_video_type, false );
            update_option( 'wi_streaming_global_webinar_youtube_url', ( isset( $post_input['webinar_youtube_url'] ) ? esc_url_raw( wp_unslash( $post_input['webinar_youtube_url'] ) ) : '' ), false );
            update_option( 'wi_streaming_global_webinar_youtube_gdpr', ( isset( $post_input['webinar_youtube_gdpr'] ) && 'yes' === sanitize_text_field( wp_unslash( $post_input['webinar_youtube_gdpr'] ) ) ? 'yes' : 'no' ), false );
            if ( !function_exists( 'wi_user_can_edit_campaign_admin_code' ) || wi_user_can_edit_campaign_admin_code() ) {
                update_option( 'wi_streaming_global_webinar_live_video', ( function_exists( 'wi_sanitize_live_video_embed_code' ) ? wi_sanitize_live_video_embed_code( $post_input['webinar_live_video'] ?? '' ) : (( isset( $post_input['webinar_live_video'] ) ? wp_kses_post( wp_unslash( $post_input['webinar_live_video'] ) ) : '' )) ), false );
            }
        }
        if ( '' !== $token_in ) {
            update_option( 'hundered_ms_management_token', $token_in );
            $wi_global_management_token = $token_in;
        }
        $bearer_token = (string) get_option( 'hundered_ms_management_token', '' );
        if ( '100_ms_integration' === $wi_video_integration ) {
            if ( '' !== $hunderedms_template ) {
                update_option( 'wi_100ms_default_template_id', $hunderedms_template );
            }
            update_option( 'wi_100ms_default_template_subdomain', $hundered_ms_template_subdomain );
            update_option( 'wi_100ms_default_room_switcher_enabled', ( $wi_100ms_multilingual_enabled ? 'yes' : 'no' ), false );
            update_option( 'wi_100ms_default_room_switcher_streams', $wi_100ms_global_default_streams, false );
        }
        $post_input['hundered_ms_management_token_webinar'] = '';
    } else {
        $wi_existing_webinar_token = ( is_object( $webinar_oold_data ) && isset( $webinar_oold_data->hundered_ms_management_token_webinar ) ? trim( (string) $webinar_oold_data->hundered_ms_management_token_webinar ) : '' );
        $wi_webinar_token = $token_in;
        if ( '' === $wi_webinar_token ) {
            $wi_webinar_token = $wi_existing_webinar_token;
        }
        if ( '' !== $wi_webinar_token && $wi_webinar_token === $wi_global_management_token ) {
            $wi_webinar_token = '';
        }
        $post_input['hundered_ms_management_token_webinar'] = ( '100_ms_integration' === $wi_video_integration ? $wi_webinar_token : '' );
        $bearer_token = ( '' !== $wi_webinar_token ? $wi_webinar_token : $wi_global_management_token );
    }
    $wi_100ms_dedicate_shared_room = isset( $post_input['wi_100ms_dedicate_shared_room'] ) && 'yes' === sanitize_text_field( wp_unslash( $post_input['wi_100ms_dedicate_shared_room'] ) );
    if ( 'yes' !== $wi_streaming_use_global ) {
        $wi_100ms_bearer_before_save = ( is_object( $webinar_oold_data ) && !empty( $webinar_oold_data->hundered_ms_management_token_webinar ) ? trim( (string) $webinar_oold_data->hundered_ms_management_token_webinar ) : $wi_global_management_token );
    }
    $wi_100ms_token_changed = '' !== $token_in && $token_in !== $wi_100ms_bearer_before_save;
    if ( !$wi_100ms_recreate_room && function_exists( 'wi_100ms_should_dedicate_shared_room_on_save' ) && wi_100ms_should_dedicate_shared_room_on_save(
        (int) $webinar_iid,
        $room_id,
        $bearer_token,
        $wi_100ms_token_changed,
        $wi_100ms_dedicate_shared_room
    ) ) {
        $wi_100ms_recreate_room = true;
    }
    if ( $wi_100ms_recreate_room && !empty( $post_input['video_integration'] ) && '100_ms_integration' === $post_input['video_integration'] ) {
        $room_id = '';
        $admin_meeting_code = '';
        $attendee_meeting_code = '';
        foreach ( $wi_100ms_language_streams as $wi_stream_index => $wi_language_stream ) {
            $wi_100ms_language_streams[$wi_stream_index]['hms_attendee_code'] = '';
            $wi_100ms_language_streams[$wi_stream_index]['hms_admin_code'] = '';
        }
    }
    $wi_100ms_room_id_before_api = $room_id;
    $wi_100ms_admin_code_before_api = $admin_meeting_code;
    $wi_100ms_attendee_code_before_api = $attendee_meeting_code;
    $wi_save_100ms_room_created = false;
    $wi_100ms_needs_new_room = '' === $room_id || $hunderedms_template !== $hundered_saved_template || $wi_100ms_recreate_room;
    $wi_100ms_needs_codes_refresh = '' !== $room_id && ('' === $admin_meeting_code || '' === $attendee_meeting_code);
    $wi_100ms_save_token_failed = false;
    if ( '100_ms_integration' === $wi_video_integration && function_exists( 'wi_license_includes_100ms_admin_ui' ) && wi_license_includes_100ms_admin_ui() && '' !== $bearer_token && '' !== $hunderedms_template && '' !== $hundered_ms_template_subdomain ) {
        if ( $wi_100ms_needs_new_room ) {
            $room_body = wp_json_encode( array(
                'name'        => 'webinarignition-room-' . $webinar_iid,
                'description' => 'This is a webinarignition room for webinar id ' . $webinar_iid,
                'template_id' => $hunderedms_template,
            ) );
            $response_room = wp_remote_post( 'https://api.100ms.live/v2/rooms', array(
                'method'  => 'POST',
                'headers' => array(
                    'Authorization' => 'Bearer ' . $bearer_token,
                    'Content-Type'  => 'application/json',
                ),
                'body'    => $room_body,
                'timeout' => 60,
            ) );
            $wi_new_room_id = '';
            if ( is_wp_error( $response_room ) ) {
                error_log( 'Request failed: ' . $response_room->get_error_message() );
            } else {
                $wi_room_http_code = (int) wp_remote_retrieve_response_code( $response_room );
                $response_body = json_decode( wp_remote_retrieve_body( $response_room ), true );
                if ( 401 === $wi_room_http_code ) {
                    $wi_100ms_save_token_failed = true;
                }
                if ( !in_array( $wi_room_http_code, array(401, 403), true ) && is_array( $response_body ) && !empty( $response_body['id'] ) ) {
                    $wi_new_room_id = (string) $response_body['id'];
                }
            }
            if ( '' !== $wi_new_room_id ) {
                $wi_save_100ms_room_created = true;
                $room_id = $wi_new_room_id;
                $hundered_ms_room_codes = WebinarignitionManager::generate_100ms_room_codes( $bearer_token, $room_id );
                if ( is_array( $hundered_ms_room_codes ) && !empty( $hundered_ms_room_codes['data'] ) && is_array( $hundered_ms_room_codes['data'] ) ) {
                    $wi_100ms_room_code_map = ( function_exists( 'wi_100ms_build_role_code_map_from_api' ) ? wi_100ms_build_role_code_map_from_api( $hundered_ms_room_codes['data'] ) : array() );
                    $wi_picked_meeting_codes = ( function_exists( 'wi_100ms_pick_meeting_codes_from_map' ) ? wi_100ms_pick_meeting_codes_from_map( $wi_100ms_room_code_map, $wi_100ms_admin_role, $wi_100ms_participant_role ) : array(
                        'admin'       => '',
                        'participant' => '',
                    ) );
                    if ( !empty( $wi_picked_meeting_codes['admin'] ) ) {
                        $admin_meeting_code = $wi_picked_meeting_codes['admin'];
                    }
                    if ( !empty( $wi_picked_meeting_codes['participant'] ) ) {
                        $attendee_meeting_code = $wi_picked_meeting_codes['participant'];
                    }
                }
            } else {
                $room_id = $wi_100ms_room_id_before_api;
                $admin_meeting_code = $wi_100ms_admin_code_before_api;
                $attendee_meeting_code = $wi_100ms_attendee_code_before_api;
            }
        } elseif ( $wi_100ms_needs_codes_refresh ) {
            $hundered_ms_room_codes = WebinarignitionManager::generate_100ms_room_codes( $bearer_token, $room_id );
            if ( is_array( $hundered_ms_room_codes ) && !empty( $hundered_ms_room_codes['data'] ) && is_array( $hundered_ms_room_codes['data'] ) ) {
                $wi_100ms_room_code_map = ( function_exists( 'wi_100ms_build_role_code_map_from_api' ) ? wi_100ms_build_role_code_map_from_api( $hundered_ms_room_codes['data'] ) : array() );
                $wi_picked_meeting_codes = ( function_exists( 'wi_100ms_pick_meeting_codes_from_map' ) ? wi_100ms_pick_meeting_codes_from_map( $wi_100ms_room_code_map, $wi_100ms_admin_role, $wi_100ms_participant_role ) : array(
                    'admin'       => '',
                    'participant' => '',
                ) );
                if ( !empty( $wi_picked_meeting_codes['admin'] ) ) {
                    $admin_meeting_code = $wi_picked_meeting_codes['admin'];
                }
                if ( !empty( $wi_picked_meeting_codes['participant'] ) ) {
                    $attendee_meeting_code = $wi_picked_meeting_codes['participant'];
                }
            }
        }
    }
    $wi_100ms_language_codes_missing = false;
    foreach ( $wi_100ms_language_streams as $wi_language_stream ) {
        if ( empty( $wi_language_stream['hms_attendee_code'] ) ) {
            $wi_100ms_language_codes_missing = true;
            break;
        }
    }
    if ( $wi_100ms_multilingual_enabled && $wi_100ms_language_codes_missing && '' !== $room_id && '' !== $bearer_token ) {
        $wi_hms_room_codes = WebinarignitionManager::generate_100ms_room_codes( $bearer_token, $room_id );
        if ( is_array( $wi_hms_room_codes ) && !empty( $wi_hms_room_codes['data'] ) && is_array( $wi_hms_room_codes['data'] ) ) {
            $wi_100ms_room_code_map = ( function_exists( 'wi_100ms_build_role_code_map_from_api' ) ? array_merge( $wi_100ms_room_code_map, wi_100ms_build_role_code_map_from_api( $wi_hms_room_codes['data'] ) ) : $wi_100ms_room_code_map );
            if ( '' === $admin_meeting_code || '' === $attendee_meeting_code ) {
                $wi_picked_meeting_codes = ( function_exists( 'wi_100ms_pick_meeting_codes_from_map' ) ? wi_100ms_pick_meeting_codes_from_map( $wi_100ms_room_code_map, $wi_100ms_admin_role, $wi_100ms_participant_role ) : array(
                    'admin'       => '',
                    'participant' => '',
                ) );
                if ( '' === $admin_meeting_code ) {
                    $admin_meeting_code = ( !empty( $wi_picked_meeting_codes['admin'] ) ? $wi_picked_meeting_codes['admin'] : '' );
                }
                if ( '' === $attendee_meeting_code ) {
                    $attendee_meeting_code = ( !empty( $wi_picked_meeting_codes['participant'] ) ? $wi_picked_meeting_codes['participant'] : '' );
                }
            }
        }
    }
    if ( $wi_100ms_multilingual_enabled ) {
        foreach ( $wi_100ms_language_streams as $wi_stream_index => $wi_language_stream ) {
            $wi_role_key = ( isset( $wi_language_stream['hms_role'] ) ? $wi_normalize_100ms_role( $wi_language_stream['hms_role'] ) : '' );
            if ( '' !== $wi_role_key && !empty( $wi_100ms_room_code_map[$wi_role_key] ) ) {
                $wi_100ms_language_streams[$wi_stream_index]['hms_attendee_code'] = sanitize_text_field( $wi_100ms_room_code_map[$wi_role_key] );
            }
            if ( empty( $wi_100ms_language_streams[$wi_stream_index]['hms_admin_code'] ) ) {
                $wi_100ms_language_streams[$wi_stream_index]['hms_admin_code'] = $admin_meeting_code;
            }
        }
    }
    if ( '100_ms_integration' === $wi_video_integration && '' !== $room_id && '' !== $bearer_token && function_exists( 'wi_100ms_build_role_code_map_from_api' ) && function_exists( 'wi_100ms_pick_meeting_codes_from_map' ) ) {
        if ( empty( $wi_100ms_room_code_map ) ) {
            $wi_hms_join_codes_response = WebinarignitionManager::generate_100ms_room_codes( $bearer_token, $room_id );
            if ( is_array( $wi_hms_join_codes_response ) && !empty( $wi_hms_join_codes_response['data'] ) && is_array( $wi_hms_join_codes_response['data'] ) ) {
                $wi_100ms_room_code_map = wi_100ms_build_role_code_map_from_api( $wi_hms_join_codes_response['data'] );
            }
        }
        if ( !empty( $wi_100ms_room_code_map ) && !$wi_100ms_multilingual_enabled ) {
            $wi_picked_join_codes = wi_100ms_pick_meeting_codes_from_map( $wi_100ms_room_code_map, $wi_100ms_admin_role, $wi_100ms_participant_role );
            if ( !empty( $wi_picked_join_codes['admin'] ) ) {
                $admin_meeting_code = $wi_picked_join_codes['admin'];
            }
            if ( !empty( $wi_picked_join_codes['participant'] ) ) {
                $attendee_meeting_code = $wi_picked_join_codes['participant'];
            }
        }
    }
    $post_input['wi_100ms_language_streams'] = $wi_100ms_language_streams;
    // Remove extra spaces from $post_input array values
    $post_input = array_map( function ( $value ) {
        if ( is_string( $value ) ) {
            return trim( $value );
        } elseif ( is_array( $value ) ) {
            // Recursively trim sub-arrays
            return array_map( function ( $item ) {
                return ( is_array( $item ) ? array_map( 'trim', $item ) : trim( $item ) );
            }, $value );
        }
        return $value;
    }, $post_input );
    // NB: Date is stored in DB in format m-d-Y but displayed according to user's chosen option.
    // A069: HTML5 date inputs send Y-m-d directly (no _submit hidden field).
    $live_date = sanitize_text_field( $post_input['webinar_date'] );
    if ( !empty( $live_date ) && 'AUTO' !== $live_date ) {
        // Accept both Y-m-d (HTML5) and legacy m-d-Y; normalise to m-d-Y for DB.
        if ( !empty( $post_input['webinar_date_submit'] ) ) {
            $live_date = $post_input['webinar_date_submit'];
        }
        $wi_dt_obj = ( DateTime::createFromFormat( 'Y-m-d', $live_date ) ?: DateTime::createFromFormat( 'm-d-Y', $live_date ) );
        if ( $wi_dt_obj instanceof DateTime ) {
            $live_date = $wi_dt_obj->format( 'm-d-Y' );
        }
        $post_input['webinar_date'] = $live_date;
        // Guard: never overwrite a valid date with empty.
        if ( empty( $post_input['webinar_date'] ) && !empty( $id ) ) {
            $wi_prev = get_option( 'webinarignition_campaign_' . $id );
            if ( is_object( $wi_prev ) && !empty( $wi_prev->webinar_date ) && !webinarignition_is_auto( $wi_prev ) ) {
                $post_input['webinar_date'] = $wi_prev->webinar_date;
                $live_date = $wi_prev->webinar_date;
            }
        }
        $live_date_array = explode( '-', $live_date );
        // ['m', 'd', 'Y']
        // HTML5 date inputs send Y-m-d directly; normalise notification dates to m-d-Y.
        for ($wi_nd = 1; $wi_nd <= 5; $wi_nd++) {
            $wi_ndk = 'email_notiff_date_' . $wi_nd;
            $wi_ndv = ( !empty( $post_input[$wi_ndk . '_submit'] ) ? $post_input[$wi_ndk . '_submit'] : $post_input[$wi_ndk] ?? '' );
            $wi_ndt = ( DateTime::createFromFormat( 'Y-m-d', $wi_ndv ) ?: DateTime::createFromFormat( 'm-d-Y', $wi_ndv ) );
            $post_input[$wi_ndk] = ( $wi_ndt instanceof DateTime ? $wi_ndt->format( 'm-d-Y' ) : $wi_ndv );
        }
        // HTML5 time inputs send the value directly (H:i), not via a _submit hidden field.
        // Coalesce so the assignments below always have a source value.
        for ($wi_i = 1; $wi_i <= 5; $wi_i++) {
            $wi_key = 'email_notiff_time_' . $wi_i;
            if ( empty( $post_input[$wi_key . '_submit'] ) && !empty( $post_input[$wi_key] ) ) {
                $post_input[$wi_key . '_submit'] = $post_input[$wi_key];
            }
        }
        $post_input['email_notiff_time_1'] = $post_input['email_notiff_time_1_submit'];
        $post_input['email_notiff_time_2'] = $post_input['email_notiff_time_2_submit'];
        $post_input['email_notiff_time_3'] = $post_input['email_notiff_time_3_submit'];
        $post_input['email_notiff_time_4'] = $post_input['email_notiff_time_4_submit'];
        $post_input['email_notiff_time_5'] = $post_input['email_notiff_time_5_submit'];
        // A066: HTML5 time input sends webinar_start_time (H:i), not webinar_start_time_submit.
        // Coalesce so legacy code reading _submit still gets a value.
        if ( empty( $post_input['webinar_start_time_submit'] ) && !empty( $post_input['webinar_start_time'] ) ) {
            $post_input['webinar_start_time_submit'] = $post_input['webinar_start_time'];
        }
        $post_input['webinar_start_time'] = $post_input['webinar_start_time_submit'];
        // HTML5 date input sends Y-m-d; normalise replay_cd_date to m-d-Y.
        $wi_rcd = ( !empty( $post_input['replay_cd_date_submit'] ) ? $post_input['replay_cd_date_submit'] : $post_input['replay_cd_date'] ?? '' );
        $wi_rcd_dt = ( DateTime::createFromFormat( 'Y-m-d', $wi_rcd ) ?: DateTime::createFromFormat( 'm-d-Y', $wi_rcd ) );
        $post_input['replay_cd_date'] = ( $wi_rcd_dt instanceof DateTime ? $wi_rcd_dt->format( 'm-d-Y' ) : $wi_rcd );
    }
    // HTML5 time inputs for evergreen Fixed/Delayed send H:i directly.
    // Populate _submit so backend readers (registration, calendar, schedule) get a value.
    foreach ( array(
        'auto_time_fixed',
        'auto_time_delayed',
        'auto_time_1',
        'auto_time_2',
        'auto_time_3'
    ) as $wi_tf ) {
        if ( empty( $post_input[$wi_tf . '_submit'] ) && !empty( $post_input[$wi_tf] ) ) {
            $post_input[$wi_tf . '_submit'] = $post_input[$wi_tf];
        }
        if ( !empty( $post_input[$wi_tf] ) && 'no' !== $post_input[$wi_tf] && class_exists( 'WiEventSchedule' ) ) {
            $post_input[$wi_tf] = WiEventSchedule::normalize_time_string( $post_input[$wi_tf] );
        }
    }
    if ( !empty( $post_input['multiple__auto_time'] ) && is_array( $post_input['multiple__auto_time'] ) ) {
        foreach ( $post_input['multiple__auto_time'] as $wi_mi => $wi_mt ) {
            if ( empty( $wi_mt ) || 'no' === $wi_mt ) {
                continue;
            }
            if ( class_exists( 'WiEventSchedule' ) ) {
                $post_input['multiple__auto_time'][$wi_mi] = WiEventSchedule::normalize_time_string( $wi_mt );
            }
        }
    }
    // HTML5 date input sends Y-m-d directly; accept both sources and normalise to Y-m-d for DB.
    $wi_adf_raw = ( !empty( $post_input['auto_date_fixed_submit'] ) ? $post_input['auto_date_fixed_submit'] : $post_input['auto_date_fixed'] ?? '' );
    $wi_adf_dt = ( DateTime::createFromFormat( 'Y-m-d', $wi_adf_raw ) ?: DateTime::createFromFormat( 'm-d-Y', $wi_adf_raw ) );
    $post_input['auto_date_fixed'] = ( $wi_adf_dt instanceof DateTime ? $wi_adf_dt->format( 'Y-m-d' ) : null );
    // Get ID & Post Data Array
    $id = sanitize_text_field( $post_input['id'] );
    $data = $post_input;
    unset(
        $data['wi_100ms_recreate_room'],
        $post_input['wi_100ms_recreate_room'],
        $data['wi_100ms_dedicate_shared_room'],
        $post_input['wi_100ms_dedicate_shared_room']
    );
    // #A-custom-auto-dates: empty schedule offset/limit -> safe integer defaults so blank input behaves like 0/7 and re-renders correctly.
    if ( isset( $data['auto_day_offset'] ) && '' === trim( (string) $data['auto_day_offset'] ) ) {
        $data['auto_day_offset'] = 0;
    }
    if ( isset( $data['auto_day_limit'] ) && '' === trim( (string) $data['auto_day_limit'] ) ) {
        $data['auto_day_limit'] = 7;
    }
    // get old webinar data for comparison
    $old_webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $id );
    $additional_autoactions = array();
    $auto_action_time_array = array();
    $auto_action_time_end_array = array();
    foreach ( $post_input as $key => $value ) {
        if ( is_string( $key ) && false !== strpos( $key, 'additional-autoaction__' ) ) {
            $additional_autoaction = explode( '__', $key );
            if ( 3 === count( $additional_autoaction ) && !empty( $additional_autoaction[2] ) ) {
                $index = $additional_autoaction[2];
                $field = $additional_autoaction[1];
                if ( 'auto_action_time_min' === $field ) {
                    //phpcs:ignore
                } elseif ( 'auto_action_time_sec' === $field ) {
                    //phpcs:ignore
                } elseif ( 'auto_action_time' === $field ) {
                    $additional_autoactions[$index][$field] = stripslashes( $value );
                } elseif ( 'auto_action_time_end' === $field ) {
                    $additional_autoactions[$index][$field] = stripslashes( $value );
                } else {
                    $additional_autoactions[$index][$field] = stripslashes( $value );
                }
                unset($post_input[$key]);
                unset($data[$key]);
            } else {
                unset($post_input[$key]);
                unset($data[$key]);
            }
            //end if
        }
        //end if
        if ( 'auto_action_time_min' === $key ) {
            $auto_action_time_array['min'] = (int) $value;
            unset($post_input[$key]);
            unset($data[$key]);
        }
        if ( 'auto_action_time_sec' === $key ) {
            $auto_action_time_array['sec'] = (int) $value;
            unset($post_input[$key]);
            unset($data[$key]);
        }
        if ( 'auto_action_time_end_min' === $key ) {
            $auto_action_time_end_array['min'] = (int) $value;
            unset($post_input[$key]);
            unset($data[$key]);
        }
        if ( 'auto_action_time_end_sec' === $key ) {
            $auto_action_time_end_array['sec'] = (int) $value;
            unset($post_input[$key]);
            unset($data[$key]);
        }
    }
    $post_input['video_integration'] = 'embeded_video';
    $data['video_integration'] = 'embeded_video';
    if ( !empty( $auto_action_time_array ) ) {
        $auto_action_time = '';
        if ( !empty( $auto_action_time_array['min'] ) ) {
            $auto_action_time .= $auto_action_time_array['min'];
        } else {
            $auto_action_time .= '0';
        }
        if ( !empty( $auto_action_time_array['sec'] ) ) {
            $sec = (int) $auto_action_time_array['sec'];
            if ( $sec < 10 ) {
                $sec = '0' . $sec;
            } elseif ( $sec > 60 ) {
                $sec = '60';
            }
            $auto_action_time .= ':' . $sec;
        } else {
            $auto_action_time .= ':00';
        }
    } else {
        $auto_action_time = ( !empty( $data['auto_action_time'] ) ? $data['auto_action_time'] : '' );
    }
    //end if
    if ( !empty( $auto_action_time_end_array ) ) {
        $auto_action_time_end = '';
        if ( !empty( $auto_action_time_end_array['min'] ) ) {
            $auto_action_time_end .= $auto_action_time_end_array['min'];
        } else {
            $auto_action_time_end .= '0';
        }
        if ( !empty( $auto_action_time_end_array['sec'] ) ) {
            $sec = (int) $auto_action_time_end_array['sec'];
            if ( $sec < 10 ) {
                $sec = '0' . $sec;
            } elseif ( $sec > 60 ) {
                $sec = '60';
            }
            $auto_action_time_end .= ':' . $sec;
        } else {
            $auto_action_time_end .= ':00';
        }
    } else {
        $auto_action_time_end = ( !empty( $data['auto_action_time_end'] ) ? $data['auto_action_time_end'] : '' );
    }
    //end if
    if ( empty( $additional_autoactions ) && isset( $post_input['additional_autoactions_serialise'] ) ) {
        $data['additional_autoactions'] = $post_input['additional_autoactions_serialise'];
    } else {
        /**
         * First normalize data and then serialize to proper data serialization without any loss
         */
        $normalized_data = wi_normalize_data( $additional_autoactions );
        $data['additional_autoactions'] = maybe_serialize( $normalized_data );
    }
    $data['auto_action_time'] = $auto_action_time;
    $data['auto_action_time_end'] = $auto_action_time_end;
    // fix issue where default webinar length and iframe video length settings override each other.
    if ( isset( $post_input['webinar_source_toggle'] ) && $post_input['webinar_source_toggle'] === 'default' ) {
        if ( !empty( $post_input['auto_video_length_default'] ) && is_numeric( $post_input['auto_video_length_default'] ) ) {
            $data['auto_video_length'] = $post_input['auto_video_length_default'];
        }
    }
    // change Youtube urls (iframe only) from http to https
    $youtubeUrlsToCheck = ( function_exists( 'wi_campaign_meta_embed_code_keys' ) ? wi_campaign_meta_embed_code_keys() : array(
        'webinar_live_video',
        'lp_cta_video_code',
        'ty_cta_video_code',
        'replay_video',
        'webinar_iframe_source'
    ) );
    foreach ( $youtubeUrlsToCheck as $formFieldName ) {
        if ( !empty( $data[$formFieldName] ) ) {
            $wi_iframe = $data[$formFieldName];
            if ( strpos( $wi_iframe, 'youtube' ) || strpos( $wi_iframe, 'youtu.be' ) ) {
                $wi_iframe = str_replace( 'http://', 'https://', $wi_iframe );
                $data[$formFieldName] = $wi_iframe;
            }
        }
    }
    if ( isset( $post_input['webinar_source_toggle'] ) && 'iframe' === $post_input['webinar_source_toggle'] ) {
        $data['webinar_live_overlay'] = $post_input['webinar_live_overlay1'];
        unset($data['webinar_live_overlay1']);
    }
    if ( isset( $_POST['notify_current_user'] ) && $_POST['notify_current_user'] === 'yes' ) {
        $data['notify_current_user'] = 'yes';
    } else {
        $data['notify_current_user'] = 'no';
    }
    if ( isset( $_POST['wi_live_previous_date'] ) && !empty( $_POST['wi_live_previous_date'] ) ) {
        // Save the actual previous_date value in the $data array
        $data['wi_live_previous_date'] = $_POST['wi_live_previous_date'];
    } else {
        // Handle the case where the previous_date is not set
        $data['wi_live_previous_date'] = '';
    }
    if ( isset( $_POST['wi_compare_timestamp'] ) && !empty( $_POST['wi_compare_timestamp'] ) ) {
        // Save the actual wi_compare_timestamp value in the $data array
        $data['wi_compare_timestamp'] = $_POST['wi_compare_timestamp'];
    } else {
        // Handle the case where the wi_compare_timestamp is not set
        $data['wi_compare_timestamp'] = '';
    }
    foreach ( $data as $key => $value ) {
        // Check if the value is not null and is not an array before calling stripslashes()
        if ( !is_array( $value ) && $value !== null ) {
            $data[$key] = stripslashes( $value );
        } else {
            $data[$key] = $value;
        }
    }
    // Handle registration page selection from tab1 (multi-select array)
    // Tab1 has priority - if it sends data, use it (allows selecting any pages)
    if ( isset( $data['custom_registration_page'] ) && is_array( $data['custom_registration_page'] ) ) {
        // Filter out empty values and ensure all are integers
        $selected_pages = array_map( 'intval', array_filter( $data['custom_registration_page'] ) );
        if ( !empty( $selected_pages ) ) {
            $data['custom_registration_page'] = array_unique( $selected_pages );
        } else {
            // If no pages selected, set to empty array
            $data['custom_registration_page'] = array();
        }
        // Remove tab9's selection since tab1 takes priority
        unset($data['custom_registration_page_selected']);
    } elseif ( isset( $data['custom_registration_page_selected'] ) && !empty( $data['custom_registration_page_selected'] ) ) {
        $tab9_selected_pages = explode( ',', $data['custom_registration_page_selected'] );
        $tab9_selected_pages = array_map( 'intval', array_filter( $tab9_selected_pages ) );
        // Get existing selections from old_webinar_data to preserve tab1 selections
        // $old_webinar_data is already fetched earlier in the function
        $existing_selections = array();
        if ( isset( $old_webinar_data->custom_registration_page ) && is_array( $old_webinar_data->custom_registration_page ) ) {
            $existing_selections = array_map( 'intval', array_filter( $old_webinar_data->custom_registration_page ) );
        }
        // Merge tab9 selections with existing selections (preserve pages not in tab9)
        $merged_selections = array_unique( array_merge( $existing_selections, $tab9_selected_pages ) );
        if ( !empty( $merged_selections ) ) {
            $data['custom_registration_page'] = $merged_selections;
        } elseif ( !empty( $tab9_selected_pages ) ) {
            $data['custom_registration_page'] = array_unique( $tab9_selected_pages );
        }
        unset($data['custom_registration_page_selected']);
    }
    if ( function_exists( 'wi_campaign_filter_registration_selection_page_ids' ) && isset( $data['custom_registration_page'] ) && is_array( $data['custom_registration_page'] ) ) {
        $data['custom_registration_page'] = wi_campaign_filter_registration_selection_page_ids( $data['custom_registration_page'] );
    }
    // Handle empty color values - explicitly set to empty string if field is empty or not set
    // This allows users to clear the color field and save it as empty
    if ( !isset( $post_input['lp_optin_btn_color'] ) || trim( $post_input['lp_optin_btn_color'] ?? '' ) === '' ) {
        $data['lp_optin_btn_color'] = '';
    }
    // #468 — Field-aware sanitization for notification HTML body and preview/heading
    // text fields. The general stripslashes loop above does not enforce a content
    // type, which lets hardened hosts (WordPress.com / WP VIP) decide it later in
    // the option->meta mirror via wp_filter_nohtml_kses. Normalizing here makes the
    // canonical option already match the registered meta sanitizer, so the mirror
    // is a true copy instead of a second source of truth.
    if ( function_exists( 'wi_campaign_meta_html_body_keys' ) ) {
        foreach ( wi_campaign_meta_html_body_keys() as $wi_html_key ) {
            if ( isset( $_POST[$wi_html_key] ) ) {
                $data[$wi_html_key] = wp_kses_post( wp_unslash( $_POST[$wi_html_key] ) );
                // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified at the top of webinarignition_edit_callback.
            }
        }
    }
    if ( function_exists( 'wi_campaign_meta_textarea_keys' ) ) {
        foreach ( wi_campaign_meta_textarea_keys() as $wi_text_key ) {
            if ( isset( $_POST[$wi_text_key] ) ) {
                $data[$wi_text_key] = sanitize_textarea_field( wp_unslash( $_POST[$wi_text_key] ) );
                // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified at the top of webinarignition_edit_callback.
            }
        }
    }
    if ( function_exists( 'wi_apply_campaign_admin_code_fields_save' ) ) {
        wi_apply_campaign_admin_code_fields_save( $data, $old_webinar_data );
    }
    // Convert Array To Object
    $object = webinarignition_array_to_object( $data );
    // A256 — Preserve AJAX-only fields that the editApp form does NOT carry.
    // webinarignition_array_to_object() builds a fresh stdClass from POST only,
    // so without this block every form save wipes server/iframe test state,
    // lead_transfer_mode, fallback flags and the ar_last_lead_sent_at stamp.
    // POST values still win — we only copy keys that POST did not provide.
    if ( is_object( $webinar_oold_data ) ) {
        $wi_a256_preserve_keys = array(
            'lead_transfer_mode',
            'server_test_ok',
            'server_test_message',
            'server_test_confirmed_at',
            'iframe_test_ok',
            'iframe_test_confirmed_at',
            'ar_test_last_run',
            'ar_test_last_result',
            'ar_fallback_activated',
            'ar_fallback_at',
            'ar_url_updated_at',
            'ar_last_lead_sent_at',
            'ar_server_consecutive_fails'
        );
        foreach ( $wi_a256_preserve_keys as $wi_a256_pk ) {
            if ( !isset( $object->{$wi_a256_pk} ) && isset( $webinar_oold_data->{$wi_a256_pk} ) ) {
                $object->{$wi_a256_pk} = $webinar_oold_data->{$wi_a256_pk};
            }
        }
    }
    // Evergreen Tab 2 video fields: saving from another tab often POSTs empty hidden inputs.
    if ( is_object( $webinar_oold_data ) && function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $object ) ) {
        $wi_evergreen_preserve_keys = array('auto_video_url', 'auto_video_url2', 'webinar_iframe_source');
        foreach ( $wi_evergreen_preserve_keys as $wi_eg_pk ) {
            $wi_eg_posted = ( isset( $post_input[$wi_eg_pk] ) ? trim( (string) wp_unslash( $post_input[$wi_eg_pk] ) ) : null );
            if ( (null === $wi_eg_posted || '' === $wi_eg_posted) && !empty( $webinar_oold_data->{$wi_eg_pk} ) ) {
                $object->{$wi_eg_pk} = $webinar_oold_data->{$wi_eg_pk};
            }
        }
        if ( (!isset( $post_input['webinar_source_toggle'] ) || '' === trim( (string) wp_unslash( $post_input['webinar_source_toggle'] ) )) && !empty( $webinar_oold_data->webinar_source_toggle ) ) {
            $object->webinar_source_toggle = $webinar_oold_data->webinar_source_toggle;
        }
    }
    // Sanitize GDPR privacy field visibility (Registration tab).
    $wi_gv = ( isset( $object->gdpr_field_visibility ) ? sanitize_key( (string) $object->gdpr_field_visibility ) : 'eu_only' );
    if ( !in_array( $wi_gv, array('always', 'eu_only', 'never'), true ) ) {
        $wi_gv = 'eu_only';
    }
    $object->gdpr_field_visibility = $wi_gv;
    // Live: auto-open room in grace window (checkbox; default on when unset).
    if ( function_exists( 'webinarignition_is_auto' ) && !webinarignition_is_auto( $object ) ) {
        $object->wi_on_time_auto_open_room = ( isset( $_POST['wi_on_time_auto_open_room'] ) ? 1 : 0 );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
    } elseif ( is_object( $old_webinar_data ) && isset( $old_webinar_data->wi_on_time_auto_open_room ) ) {
        $object->wi_on_time_auto_open_room = (int) $old_webinar_data->wi_on_time_auto_open_room;
    }
    // Privacy Policy checkbox: required whenever it can be shown (not "Never").
    $wi_ar_req = ( isset( $object->ar_required_fields ) ? $object->ar_required_fields : array() );
    if ( is_string( $wi_ar_req ) ) {
        $wi_ar_req_maybe = maybe_unserialize( $wi_ar_req );
        $wi_ar_req = ( is_array( $wi_ar_req_maybe ) ? $wi_ar_req_maybe : array() );
    }
    if ( !is_array( $wi_ar_req ) ) {
        $wi_ar_req = array();
    }
    $wi_ar_req = array_values( array_unique( array_map( 'strval', $wi_ar_req ) ) );
    if ( 'never' === $wi_gv ) {
        $wi_ar_req = array_values( array_diff( $wi_ar_req, array('ar_privacy_policy') ) );
    } elseif ( !in_array( 'ar_privacy_policy', $wi_ar_req, true ) ) {
        $wi_ar_req[] = 'ar_privacy_policy';
    }
    $object->ar_required_fields = $wi_ar_req;
    if ( strpos( $object->webinar_date, '-' ) ) {
        $fullDate = explode( '-', $object->webinar_date );
    } else {
        $fullDate = explode( '/', $object->webinar_date );
    }
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $id );
    // A066: Compare canonical UTC instants instead of strtotime(build_time()) which lacks explicit TZ context
    // and can misfire on Berlin-TZ servers at DST boundaries or with 12h/24h format mix.
    $wi_gmt_old = ( !empty( $webinar_data->webinar_event_start_gmt ) ? $webinar_data->webinar_event_start_gmt : '' );
    if ( empty( $wi_gmt_old ) && !empty( $webinar_data->webinar_date ) && !empty( $webinar_data->webinar_start_time ) && class_exists( 'WiEventSchedule' ) ) {
        // Legacy record without pre-computed GMT — derive it now for comparison.
        $wi_old_tz = ( !empty( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : 'UTC' );
        $wi_gmt_old = WiEventSchedule::prepare_live_event(
            $webinar_data->webinar_date,
            $webinar_data->webinar_start_time,
            $wi_old_tz,
            0
        )['webinar_event_start_gmt'];
    }
    $wi_gmt_new = '';
    if ( class_exists( 'WiEventSchedule' ) && !empty( $object->webinar_date ) && !empty( $object->webinar_start_time ) ) {
        $wi_gmt_new = WiEventSchedule::prepare_live_event(
            $object->webinar_date,
            $object->webinar_start_time,
            $object->webinar_timezone,
            0
        )['webinar_event_start_gmt'];
    }
    $wi_tz_old_norm = ( class_exists( 'WiEventSchedule' ) ? WiEventSchedule::normalize_tz( ( isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : '' ) ) : '' );
    $wi_tz_new_norm = ( class_exists( 'WiEventSchedule' ) ? WiEventSchedule::normalize_tz( ( isset( $object->webinar_timezone ) ? $object->webinar_timezone : '' ) ) : '' );
    $wi_gmt_changed = !empty( $wi_gmt_old ) && !empty( $wi_gmt_new ) && $wi_gmt_old !== $wi_gmt_new;
    $wi_tz_changed = $wi_tz_old_norm !== $wi_tz_new_norm;
    if ( $wi_gmt_changed || $wi_tz_changed ) {
        delete_option( 'webinarignition_auto_opened_' . (int) $id );
        delete_option( 'webinarignition_auto_opened_source_' . (int) $id );
        if ( $wi_gmt_changed && class_exists( 'WiEventSchedule' ) ) {
            $wi_event_upd = WiEventSchedule::prepare_live_event(
                $object->webinar_date,
                $object->webinar_start_time,
                $object->webinar_timezone,
                (int) $object->webinar_start_duration
            );
            $object->webinar_event_start_gmt = $wi_event_upd['webinar_event_start_gmt'];
            $object->webinar_timezone = $wi_event_upd['webinar_timezone'];
            if ( !empty( $wi_event_upd['notification_times']['live'] ) ) {
                $object->email_twilio_date = $wi_event_upd['notification_times']['live']['date'];
                $object->email_twilio_time = $wi_event_upd['notification_times']['hourbefore']['time'];
            }
        }
        if ( function_exists( 'wi_mail_notif_on_event_schedule_sync' ) ) {
            $object = wi_mail_notif_on_event_schedule_sync( $object, $webinar_data );
        }
        // A048: When date/time changes and the new event is in the future, force webinar_switch
        // to 'countdown' so the master status is always consistent after rescheduling.
        if ( class_exists( 'WiEventSchedule' ) && !empty( $object->webinar_event_start_gmt ) ) {
            $wi_new_dt = new DateTime($object->webinar_event_start_gmt, new DateTimeZone('UTC'));
            $wi_now_utc = new DateTime('now', new DateTimeZone('UTC'));
            if ( $wi_new_dt > $wi_now_utc ) {
                $object->webinar_switch = 'countdown';
            }
        }
    }
    //end if
    // Always ensure the canonical UTC moment is stored, even when the date did not change.
    if ( empty( $object->webinar_event_start_gmt ) && 'AUTO' !== $live_date ) {
        $wi_event_ensure = WiEventSchedule::prepare_live_event(
            $object->webinar_date,
            $object->webinar_start_time,
            $object->webinar_timezone,
            (int) $object->webinar_start_duration
        );
        $object->webinar_event_start_gmt = $wi_event_ensure['webinar_event_start_gmt'];
        $object->webinar_timezone = $wi_event_ensure['webinar_timezone'];
    }
    // Resolve Tab6 format fields to a single canonical value (A066).
    // resolve_admin_format() returns the one authoritative PHP format string.
    // date_format + date_format_custom = resolved string (used for display everywhere).
    // date_format_custom_new = sentinel __WI_CUSTOM__ or the selected preset value,
    //   so Tab6 radios reload correctly after save.
    if ( class_exists( 'WiEventSchedule' ) ) {
        $wi_resolved_fmt = WiEventSchedule::resolve_admin_format( $post_input );
        $object->date_format = $wi_resolved_fmt['date_format'];
        $object->date_format_custom = $wi_resolved_fmt['date_format'];
        // Preserve sentinel / preset token so the Tab6 radio reloads in the right state.
        $wi_dfcn_raw = ( isset( $post_input['date_format_custom_new'] ) ? trim( (string) $post_input['date_format_custom_new'] ) : '' );
        $object->date_format_custom_new = ( '' !== $wi_dfcn_raw ? $wi_dfcn_raw : $wi_resolved_fmt['date_format'] );
        $object->time_format = $wi_resolved_fmt['time_format'];
        // Legacy alias kept in sync.
        if ( isset( $post_input['time_format_custom'] ) ) {
            $object->time_format_custom = $wi_resolved_fmt['time_format'];
        }
    } else {
        // Fallback: verbatim assignment (same as before A046).
        $object->date_format = $post_input['date_format'];
        $object->date_format_custom = $post_input['date_format_custom'];
        $object->date_format_custom_new = ( isset( $post_input['date_format_custom_new'] ) ? $post_input['date_format_custom_new'] : '' );
        $object->time_format = $post_input['time_format'];
    }
    if ( function_exists( 'wi_mail_notif_apply_after_live_toggle_rules' ) ) {
        $object = wi_mail_notif_apply_after_live_toggle_rules( $object, $webinar_data );
    }
    if ( 'AUTO' === $live_date ) {
        $object->wi_show_day = ( isset( $post_input['wi_show_day'] ) && !empty( $post_input['wi_show_day'] ) ? 1 : 0 );
        $object->day_string = ( isset( $post_input['day_string'] ) && !empty( $post_input['day_string'] ) ? sanitize_text_field( $post_input['day_string'] ) : 'D' );
    }
    // Keep air CTA settings intact on webinar save
    // $air_cta_fields = array( 'air_toggle', 'air_btn_copy', 'air_btn_url', 'air_btn_color', 'air_html', 'air_tab_copy', 'live_webinar_ctas_position_radios', 'live_webinar_ctas_alignment_radios', 'air_amelia_toggle', 'air_broadcast_message_width', 'air_broadcast_message_bg_transparency' );
    // foreach ( $air_cta_fields as $air_cta_field ) {
    // 	if ( ! isset( $webinar_data->{$air_cta_field} ) || empty( $webinar_data->{$air_cta_field} ) ) {
    // 		continue;
    // 	}
    // 	if ( 'air_html' === $air_cta_field ) {
    // 		$object->{$air_cta_field} = sanitize_post( $webinar_data->{$air_cta_field} );
    // 	} else {
    // 		$object->{$air_cta_field} = sanitize_text_field( $webinar_data->{$air_cta_field} );
    // 	}
    // }
    if ( isset( $webinar_data->live_ctas ) && is_array( $webinar_data->live_ctas ) ) {
        $object->live_ctas = [];
        foreach ( $webinar_data->live_ctas as $cta_index => $cta_data ) {
            $sanitized_cta = [];
            foreach ( $cta_data as $key => $value ) {
                // Choose appropriate sanitization
                if ( 'air_html' === $key || 'response' === $key ) {
                    $sanitized_cta[$key] = wp_kses_post( wp_unslash( (string) $value ) );
                } else {
                    $sanitized_cta[$key] = sanitize_text_field( $value );
                }
            }
            $object->live_ctas[$cta_index] = $sanitized_cta;
        }
    }
    // Keep webinar settings language intact after saving AR fields
    $object->hundered_ms_template_subdomain = $hundered_ms_template_subdomain;
    $object->hunderedms_template = $hunderedms_template;
    $object->admin_meeting_code = $admin_meeting_code;
    $object->attendee_meeting_code = $attendee_meeting_code;
    $object->hunderedms_template_room_id = $room_id;
    if ( '100_ms_integration' === $wi_video_integration && function_exists( 'wi_100ms_update_template_join_registry' ) && function_exists( 'wi_100ms_live_join_ready' ) && wi_100ms_live_join_ready( $object ) ) {
        wi_100ms_update_template_join_registry( $hunderedms_template, $object, (int) $webinar_iid );
    }
    if ( $wi_100ms_room_id_before_api !== $room_id && function_exists( 'wi_100ms_remove_campaign_from_room_share_index' ) ) {
        wi_100ms_remove_campaign_from_room_share_index( (int) $webinar_iid, $wi_100ms_room_id_before_api );
    }
    if ( $wi_100ms_save_token_failed ) {
        set_transient( 'wi_100ms_save_token_failed_' . get_current_user_id() . '_' . (int) $webinar_iid, 1, 5 * MINUTE_IN_SECONDS );
    }
    $object->wi_streaming_use_global = ( isset( $data['wi_streaming_use_global'] ) ? sanitize_text_field( $data['wi_streaming_use_global'] ) : 'yes' );
    if ( 'no' !== $object->wi_streaming_use_global ) {
        $object->wi_streaming_use_global = 'yes';
    }
    $object->hundered_ms_management_token_webinar = ( isset( $data['hundered_ms_management_token_webinar'] ) ? sanitize_text_field( $data['hundered_ms_management_token_webinar'] ) : '' );
    $object->wi_100ms_multilingual_enabled = ( $wi_100ms_multilingual_enabled ? 'yes' : 'no' );
    $object->wi_100ms_language_streams = $wi_100ms_language_streams;
    $object->wi_100ms_admin_role = $wi_100ms_admin_role;
    $object->wi_100ms_participant_role = $wi_100ms_participant_role;
    if ( '100_ms_integration' === $wi_video_integration && '' !== $hunderedms_template && function_exists( 'wi_100ms_get_cached_template_details' ) && function_exists( 'wi_100ms_save_webinar_template_snapshot' ) ) {
        $wi_100ms_snapshot_payload = wi_100ms_get_cached_template_details( $hunderedms_template );
        if ( !is_array( $wi_100ms_snapshot_payload ) && is_object( $webinar_oold_data ) && !empty( $webinar_oold_data->wi_100ms_template_details_snapshot ) && is_array( $webinar_oold_data->wi_100ms_template_details_snapshot ) ) {
            $wi_100ms_snapshot_payload = $webinar_oold_data->wi_100ms_template_details_snapshot;
        }
        if ( is_array( $wi_100ms_snapshot_payload ) ) {
            $wi_100ms_snapshot_payload['saved_admin_role'] = $wi_100ms_admin_role;
            $wi_100ms_snapshot_payload['saved_participant_role'] = $wi_100ms_participant_role;
            wi_100ms_save_webinar_template_snapshot( (int) $webinar_iid, $hunderedms_template, $wi_100ms_snapshot_payload );
            $object->wi_100ms_template_details_snapshot = array_merge( $wi_100ms_snapshot_payload, array(
                'template_id' => $hunderedms_template,
                'snapshot_at' => time(),
            ) );
        }
    }
    $wi_object_video_type = ( isset( $data['webinar_video_type_toggle'] ) ? sanitize_text_field( $data['webinar_video_type_toggle'] ) : (( isset( $post_input['webinar_video_type_toggle'] ) ? sanitize_text_field( wp_unslash( $post_input['webinar_video_type_toggle'] ) ) : 'iframe' )) );
    if ( 'youtube' === $wi_object_video_type ) {
        $object->wi_embed_multilingual_enabled = 'no';
        $object->wi_embed_language_streams = array();
    } else {
        $object->wi_embed_multilingual_enabled = ( isset( $post_input['wi_embed_multilingual_enabled'] ) && 'yes' === (string) $post_input['wi_embed_multilingual_enabled'] ? 'yes' : 'no' );
        $object->wi_embed_language_streams = ( 'yes' === $object->wi_embed_multilingual_enabled && !empty( $post_input['wi_embed_language_streams'] ) && is_array( $post_input['wi_embed_language_streams'] ) ? $post_input['wi_embed_language_streams'] : array() );
    }
    $object->settings_language = $old_webinar_data->settings_language;
    $object->custom_registration_pages = $old_webinar_data->custom_registration_pages;
    $object->webinarURLName2 = ( !empty( $object->webinarURLName2 ) ? $object->webinarURLName2 : $object->webinar_desc );
    // Custom registration pages cannot use a default fallback without WI shortcode (or WI wizard markup).
    if ( function_exists( 'wi_registration_fallback_page_has_working_shortcode' ) ) {
        $wi_default_reg_pid = ( isset( $object->default_registration_page ) ? absint( $object->default_registration_page ) : 0 );
        if ( $wi_default_reg_pid > 0 && !wi_registration_fallback_page_has_working_shortcode( $wi_default_reg_pid, (int) $id, $object ) ) {
            $wi_cleared_invalid_default = $wi_default_reg_pid;
            $object->default_registration_page = '';
            $wi_reassigned = 0;
            $cands = ( isset( $object->custom_registration_page ) ? (array) $object->custom_registration_page : array() );
            foreach ( array_map( 'absint', $cands ) as $cand ) {
                if ( $cand > 0 && wi_registration_fallback_page_has_working_shortcode( $cand, (int) $id, $object ) ) {
                    $object->default_registration_page = (string) $cand;
                    $wi_reassigned = $cand;
                    break;
                }
            }
            // #A134 — Keep notice long enough to survive redirects and revisits until the user dismisses it.
            set_transient( 'wi_notice_default_reg_no_sc_' . get_current_user_id() . '_' . (int) $id, array(
                'invalid_page_id'  => $wi_cleared_invalid_default,
                'fallback_page_id' => $wi_reassigned,
            ), 7 * DAY_IN_SECONDS );
            if ( function_exists( 'wi_invalidate_fallback_no_sc_cache' ) ) {
                wi_invalidate_fallback_no_sc_cache();
            } else {
                delete_transient( 'wi_fallback_pages_no_sc' );
            }
        }
    }
    // Thank-you dropdown: Auto select default stores the auto GB thank-you page ID (not an empty slot).
    if ( isset( $_POST['custom_thankyou_page'] ) ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $wi_ty_sel_raw = wp_unslash( $_POST['custom_thankyou_page'] );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( is_array( $wi_ty_sel_raw ) ) {
            $wi_ty_sel_raw = reset( $wi_ty_sel_raw );
        }
        $wi_ty_sel = absint( $wi_ty_sel_raw );
        if ( $wi_ty_sel > 0 ) {
            $object->custom_thankyou_page = (string) $wi_ty_sel;
        } elseif ( function_exists( 'wi_get_campaign_default_thankyou_page_id' ) ) {
            $wi_ty_def_save = (int) wi_get_campaign_default_thankyou_page_id( (int) $id );
            $object->custom_thankyou_page = ( $wi_ty_def_save > 0 ? (string) $wi_ty_def_save : '' );
        } else {
            $object->custom_thankyou_page = '';
        }
    }
    if ( function_exists( 'wi_custom_thankyou_page_has_working_ty_countdown_shortcode' ) ) {
        $wi_ty_pid = ( isset( $object->custom_thankyou_page ) ? absint( $object->custom_thankyou_page ) : 0 );
        $wi_ty_skip_sc_check = false;
        if ( function_exists( 'wi_campaign_is_hc' ) && wi_campaign_is_hc( (int) $id ) ) {
            $wi_ty_skip_sc_check = true;
        }
        if ( !$wi_ty_skip_sc_check && $wi_ty_pid > 0 && function_exists( 'wi_get_campaign_default_thankyou_page_id' ) ) {
            $wi_ty_def_chk = (int) wi_get_campaign_default_thankyou_page_id( (int) $id );
            if ( $wi_ty_def_chk > 0 && $wi_ty_pid === $wi_ty_def_chk ) {
                $wi_ty_skip_sc_check = true;
            }
        }
        if ( !$wi_ty_skip_sc_check && $wi_ty_pid > 0 && function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( $wi_ty_pid ) ) {
            $wi_ty_skip_sc_check = true;
        }
        if ( $wi_ty_pid > 0 && !$wi_ty_skip_sc_check ) {
            $wi_ty_def_restore = ( function_exists( 'wi_get_campaign_default_thankyou_page_id' ) ? (int) wi_get_campaign_default_thankyou_page_id( (int) $id ) : 0 );
            $wi_ty_needs_cd_sc = function_exists( 'wi_custom_thankyou_page_needs_countdown_validation' ) && wi_custom_thankyou_page_needs_countdown_validation( $wi_ty_pid, (int) $id, $object );
            $wi_ty_has_cd_sc = wi_custom_thankyou_page_has_working_ty_countdown_shortcode( $wi_ty_pid, (int) $id, $object );
            if ( $wi_ty_needs_cd_sc && !$wi_ty_has_cd_sc ) {
                $wi_cleared_invalid_ty = $wi_ty_pid;
                $object->custom_thankyou_page = ( $wi_ty_def_restore > 0 ? (string) $wi_ty_def_restore : '' );
                set_transient( 'wi_notice_custom_ty_no_cd_sc_' . get_current_user_id() . '_' . (int) $id, array(
                    'invalid_page_id' => $wi_cleared_invalid_ty,
                    'default_page_id' => $wi_ty_def_restore,
                ), 7 * DAY_IN_SECONDS );
            } elseif ( !$wi_ty_needs_cd_sc && $wi_ty_def_restore > 0 && $wi_ty_pid !== $wi_ty_def_restore ) {
                $object->custom_thankyou_page = (string) $wi_ty_def_restore;
            }
        }
    }
    if ( function_exists( 'wi_is_gb' ) && wi_is_gb( (int) $id ) && function_exists( 'wi_get_campaign_default_gb_thankyou_page_id' ) ) {
        $wi_gb_def_ty = (int) wi_get_campaign_default_gb_thankyou_page_id( (int) $id );
        if ( $wi_gb_def_ty <= 0 && function_exists( 'webinarignition_create_thank_you_page' ) ) {
            $wi_new_ty = (int) webinarignition_create_thank_you_page( (int) $id, ( isset( $object->webinar_lang ) ? $object->webinar_lang : null ), null );
            if ( $wi_new_ty > 0 ) {
                $object->custom_thankyou_page = (string) $wi_new_ty;
            }
        }
    }
    if ( function_exists( 'wi_normalize_webinar_room_template' ) ) {
        $object = wi_normalize_webinar_room_template( $object );
    }
    // Live reminders: re-queue when scheduled date/time changes to a future moment.
    if ( !webinarignition_is_auto( $object ) && is_object( $old_webinar_data ) ) {
        for ($wi_rn = 1; $wi_rn <= 5; $wi_rn++) {
            $wi_rd_old = ( isset( $old_webinar_data->{"email_notiff_date_{$wi_rn}"} ) ? (string) $old_webinar_data->{"email_notiff_date_{$wi_rn}"} : '' );
            $wi_rt_old = ( isset( $old_webinar_data->{"email_notiff_time_{$wi_rn}"} ) ? (string) $old_webinar_data->{"email_notiff_time_{$wi_rn}"} : '' );
            $wi_rd_new = ( isset( $object->{"email_notiff_date_{$wi_rn}"} ) ? (string) $object->{"email_notiff_date_{$wi_rn}"} : '' );
            $wi_rt_new = ( isset( $object->{"email_notiff_time_{$wi_rn}"} ) ? (string) $object->{"email_notiff_time_{$wi_rn}"} : '' );
            $wi_sched_changed = $wi_rd_old !== $wi_rd_new || $wi_rt_old !== $wi_rt_new;
            if ( !$wi_sched_changed && function_exists( 'wi_mail_notif_get_offset' ) ) {
                $wi_off_old = wi_mail_notif_get_offset( $old_webinar_data, $wi_rn );
                $wi_off_new = wi_mail_notif_get_offset( $object, $wi_rn );
                $wi_sched_changed = $wi_off_old !== $wi_off_new;
            }
            if ( !$wi_sched_changed ) {
                continue;
            }
            if ( function_exists( 'wi_mail_notif_trigger_is_future' ) && wi_mail_notif_trigger_is_future( $object, $wi_rn ) ) {
                if ( function_exists( 'wi_mail_notif_requeue_for_resend' ) ) {
                    $object = wi_mail_notif_requeue_for_resend( $object, $wi_rn );
                } else {
                    $object->{"email_notiff_status_{$wi_rn}"} = 'queued';
                }
            }
        }
    }
    if ( is_object( $object ) ) {
        if ( function_exists( 'wi_mail_notif_sanitize_offset_post' ) ) {
            $object = wi_mail_notif_sanitize_offset_post( $object );
        }
        if ( !webinarignition_is_auto( $object ) && function_exists( 'wi_mail_notif_sync_offset_mode_dates' ) ) {
            $object = wi_mail_notif_sync_offset_mode_dates( $object );
        }
        if ( webinarignition_is_auto( $object ) && function_exists( 'wi_mail_notif_eg_recalc_pending_leads' ) ) {
            wi_mail_notif_eg_recalc_pending_leads( $id, $object );
        }
    }
    if ( function_exists( 'wi_mail_notif_apply_impossible_skips' ) && is_object( $object ) && !webinarignition_is_auto( $object ) ) {
        $object = wi_mail_notif_apply_impossible_skips( $object );
    }
    if ( function_exists( 'wi_campaign_data_sanitize_inactive_registration_selections' ) && is_object( $object ) ) {
        wi_campaign_data_sanitize_inactive_registration_selections( $object );
    }
    if ( function_exists( 'wi_registration_notice_normalize_campaign_setting' ) && is_object( $object ) ) {
        $object = wi_registration_notice_normalize_campaign_setting( $object );
    }
    if ( function_exists( 'wi_sync_registration_templates_selection' ) ) {
        $wi_reg_active_save = array();
        if ( isset( $_POST['wi_registration_templates_active'] ) && is_array( $_POST['wi_registration_templates_active'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $wi_reg_active_save = array_map( 'absint', wp_unslash( $_POST['wi_registration_templates_active'] ) );
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
        }
        $wi_reg_default_save = 0;
        if ( isset( $_POST['wi_registration_template_default'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $wi_reg_default_save = absint( wp_unslash( $_POST['wi_registration_template_default'] ) );
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
        }
        if ( $wi_reg_default_save <= 0 && isset( $_POST['wi_sidebar_default_registration_page'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $wi_reg_default_save = absint( wp_unslash( $_POST['wi_sidebar_default_registration_page'] ) );
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
        }
        if ( $wi_reg_default_save <= 0 && isset( $_POST['default_registration_page'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $wi_reg_default_save = absint( wp_unslash( $_POST['default_registration_page'] ) );
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
        }
        if ( empty( $wi_reg_default_save ) && isset( $object->default_registration_page ) ) {
            $wi_reg_default_save = absint( $object->default_registration_page );
        }
        if ( !empty( $wi_reg_active_save ) || $wi_reg_default_save > 0 ) {
            $object = wi_sync_registration_templates_selection(
                (int) $id,
                $wi_reg_active_save,
                $wi_reg_default_save,
                $object
            );
        }
    }
    if ( function_exists( 'wi_apply_auto_live_chat_qa_for_non_100ms' ) && is_object( $object ) ) {
        $wi_posted_webinar_qa = ( isset( $_POST['webinar_qa'] ) ? sanitize_text_field( wp_unslash( $_POST['webinar_qa'] ) ) : '' );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $object = wi_apply_auto_live_chat_qa_for_non_100ms( $object, array(
            'context'           => 'save',
            'old_webinar_data'  => $old_webinar_data,
            'posted_webinar_qa' => $wi_posted_webinar_qa,
        ) );
    }
    // Modern Room canonical: refresh stored webinar_permalink from the resolver on every save so it
    // self-heals after default_registration_page / custom_webinar_page changes instead of staying stale.
    if ( is_object( $object ) && function_exists( 'wi_resolve_webinar_room_base_url' ) ) {
        $wi_room_base_refresh = wi_resolve_webinar_room_base_url( $object );
        if ( '' !== (string) $wi_room_base_refresh ) {
            $object->webinar_permalink = $wi_room_base_refresh;
        }
    }
    // Update Option Field:
    update_option( 'webinarignition_campaign_' . $id, $object );
    if ( function_exists( 'wi_campaign_touch_admin_saved_at' ) ) {
        wi_campaign_touch_admin_saved_at( (int) $id );
    }
    // 4.11.18: Optional re-notification on same save (legacy notify-yes sets wi_wants_renotify).
    if ( !empty( $_POST['wi_wants_renotify'] ) && function_exists( 'wi_mail_notif_on_event_renotification' ) && !webinarignition_is_auto( $object ) ) {
        wi_mail_notif_on_event_renotification( (int) $id );
    }
    if ( function_exists( 'wi_campaign_type_sync_after_campaign_save' ) ) {
        wi_campaign_type_sync_after_campaign_save( (int) $id );
    }
    // Resave & Redo URL
    $webinarName = ( !empty( $object->webinarURLName2 ) ? $object->webinarURLName2 : $object->webinar_desc );
    // Get Current Name From DB
    global $wpdb;
    $table_db_name = $wpdb->prefix . 'webinarignition';
    // Sanitize the input value
    $id = intval( $id );
    // Assuming $id is an integer
    $webinars = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE ID = %d", $id ), OBJECT );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    if ( count( $webinars ) ) {
        $webinar = $webinars[0];
        if ( $webinar->appname !== $webinarName ) {
            $result = $wpdb->update( $table_db_name, array(
                'appname' => $webinarName,
            ), array(
                'ID' => $id,
            ) );
            // ReName permalink URL
            $my_post = array();
            $my_post['ID'] = $webinar->postID;
            $my_post['post_title'] = $webinarName;
            wp_update_post( $my_post );
        }
    }
    do_action( 'webinar_saved', $webinar_data, $old_webinar_data );
    $fresh_webinar = WebinarignitionManager::webinarignition_get_webinar_data( $id );
    $response_data = array(
        'webinar'               => $fresh_webinar,
        'webinar_switch_status' => ( is_object( $object ) && isset( $object->webinar_switch ) ? (string) $object->webinar_switch : '' ),
        'reload_required'       => !empty( $wi_save_100ms_room_created ) || !empty( $wi_100ms_dedicate_shared_room ),
    );
    if ( function_exists( 'wi_mail_notif_build_ajax_post_save_ui' ) ) {
        $response_data = array_merge( $response_data, wi_mail_notif_build_ajax_post_save_ui( (int) $id ) );
    }
    wp_send_json_success( $response_data );
}

add_action(
    'webinar_saved',
    'webinarignition_save_support_staff',
    10,
    2
);
// A246 — Set ar_url_updated_at timestamp when AR URL changes, so the Nudge can detect "untested current URL".
add_action(
    'webinar_saved',
    'wi_a246_mark_ar_url_change',
    5,
    2
);
function wi_a246_mark_ar_url_change(  $webinar_data, $old_webinar_data  ) {
    $old_url = ( is_object( $old_webinar_data ) && isset( $old_webinar_data->ar_url ) ? (string) $old_webinar_data->ar_url : '' );
    $new_url = ( is_object( $webinar_data ) && isset( $webinar_data->ar_url ) ? (string) $webinar_data->ar_url : '' );
    if ( $old_url === $new_url ) {
        return;
    }
    $id = ( isset( $webinar_data->id ) ? (int) $webinar_data->id : 0 );
    if ( $id <= 0 ) {
        return;
    }
    $fresh = get_option( 'webinarignition_campaign_' . $id );
    if ( !is_object( $fresh ) ) {
        return;
    }
    $fresh->ar_url_updated_at = time();
    // Reset previous test results — settings changed, recommendation no longer valid.
    $fresh->ar_test_last_run = 0;
    $fresh->ar_test_last_result = '';
    $fresh->ar_fallback_activated = 0;
    $old_host = ( function_exists( 'wi_ar_get_esp_host_from_url' ) ? wi_ar_get_esp_host_from_url( $old_url ) : '' );
    $new_host = ( function_exists( 'wi_ar_get_esp_host_from_url' ) ? wi_ar_get_esp_host_from_url( $new_url ) : '' );
    if ( $old_host === $new_host && '' !== $new_host ) {
        $fresh->iframe_test_ok = '';
        $fresh->iframe_test_confirmed_at = 0;
    } else {
        $fresh->server_test_ok = '';
        $fresh->server_test_message = '';
        $fresh->server_test_confirmed_at = 0;
        $fresh->iframe_test_ok = '';
        $fresh->iframe_test_confirmed_at = 0;
    }
    update_option( 'webinarignition_campaign_' . $id, $fresh );
}

function webinarignition_save_support_staff(  $webinar_data, $old_webinar_data  ) {
    if ( isset( $webinar_data->enable_support ) && 'yes' === $webinar_data->enable_support && isset( $webinar_data->support_staff_count ) && !empty( $webinar_data->support_staff_count ) ) {
        for ($x = 1; $x <= $webinar_data->support_staff_count; $x++) {
            $member_email_str = 'member_email_' . $x;
            $member_first_name_str = 'member_first_name_' . $x;
            $member_last_name_str = 'member_last_name_' . $x;
            if ( property_exists( $webinar_data, $member_email_str ) && property_exists( $webinar_data, $member_first_name_str ) && property_exists( $webinar_data, $member_last_name_str ) ) {
                $member_email = $webinar_data->{'member_email_' . $x};
                $member = get_user_by( 'email', $member_email );
                $member_first_name = $webinar_data->{'member_first_name_' . $x};
                $member_last_name = $webinar_data->{'member_last_name_' . $x};
                if ( empty( $member ) ) {
                    $password = wp_generate_password( absint( 15 ), true, false );
                    $display_name = $member_first_name . ' ' . $member_last_name;
                    $user_id = wp_insert_user( array(
                        'user_login'   => $member_email,
                        'user_email'   => sanitize_email( $member_email ),
                        'user_pass'    => $password,
                        'display_name' => $display_name,
                        'first_name'   => $member_first_name,
                        'last_name'    => $member_last_name,
                        'role'         => 'subscriber',
                    ) );
                    $str = $user_id . time() . uniqid( '', true );
                    $_wi_support_token = md5( $str );
                    update_user_meta( $user_id, '_wi_support_token', $_wi_support_token );
                }
                //end if
            }
            //end if
        }
        //end for
    }
    //end if
}

add_action( 'init', 'webinarignition_add_additional_host_role' );
function webinarignition_add_additional_host_role() {
    add_role( 'webinarignition_host', 'WebinarIgnition Host', array(
        'edit_posts'           => true,
        'edit_others_posts'    => true,
        'edit_published_posts' => true,
        'publish_posts'        => true,
        'edit_pages'           => true,
        'edit_published_pages' => true,
        'publish_pages'        => true,
        'edit_others_pages'    => true,
    ) );
    $host_role = get_role( 'webinarignition_host' );
    if ( $host_role && $host_role->has_cap( 'manage_options' ) ) {
        $host_role->remove_cap( 'manage_options' );
    }
    $subscriber_role = get_role( 'subscriber' );
    if ( $subscriber_role ) {
        add_role( 'webinarignition_support', 'WebinarIgnition Support', $subscriber_role->capabilities );
    }
    $support_role = get_role( 'webinarignition_support' );
    if ( $support_role && !$support_role->has_cap( 'wi_access_live_console' ) ) {
        $support_role->add_cap( 'wi_access_live_console' );
    }
}

add_filter(
    'login_redirect',
    'webinarignition_redirect_webinarignition_host',
    10,
    3
);
function webinarignition_redirect_webinarignition_host(  $redirect_to, $request, $user  ) {
    if ( !isset( $user->roles ) || !is_array( $user->roles ) ) {
        return $redirect_to;
    }
    $wi_console_redirect = '';
    if ( !empty( $redirect_to ) && false !== strpos( (string) $redirect_to, 'console' ) ) {
        $wi_console_redirect = wp_validate_redirect( $redirect_to, '' );
    }
    if ( '' === $wi_console_redirect && !empty( $request ) && false !== strpos( (string) $request, 'console' ) ) {
        $wi_console_redirect = wp_validate_redirect( $request, '' );
    }
    if ( '' !== $wi_console_redirect && array_intersect( array('webinarignition_host', 'webinarignition_support'), $user->roles ) ) {
        return $wi_console_redirect;
    }
    if ( in_array( 'webinarignition_host', $user->roles, true ) ) {
        $redirect_to = get_admin_url() . '?page=webinarignition-dashboard';
    }
    return $redirect_to;
}

add_action(
    'webinar_saved',
    'webinarignition_save_additional_hosts',
    20,
    2
);
function webinarignition_save_additional_hosts(  $webinar_data  ) {
    if ( isset( $webinar_data->enable_multiple_hosts ) && 'yes' === $webinar_data->enable_multiple_hosts && isset( $webinar_data->host_member_count ) && !empty( $webinar_data->host_member_count ) ) {
        for ($x = 1; $x <= $webinar_data->host_member_count; $x++) {
            $host_member_email_str = 'host_member_email_' . $x;
            $host_member_first_name_str = 'host_member_first_name_' . $x;
            $host_member_last_name_str = 'host_member_last_name_' . $x;
            if ( property_exists( $webinar_data, $host_member_email_str ) && property_exists( $webinar_data, $host_member_first_name_str ) && property_exists( $webinar_data, $host_member_last_name_str ) ) {
                $host_member_email = $webinar_data->{'host_member_email_' . $x};
                if ( filter_var( $host_member_email, FILTER_VALIDATE_EMAIL ) ) {
                    $member = get_user_by( 'email', $host_member_email );
                    $host_member_first_name = $webinar_data->{'host_member_first_name_' . $x};
                    $host_member_last_name = $webinar_data->{'host_member_last_name_' . $x};
                    if ( empty( $member ) ) {
                        $password = wp_generate_password( absint( 15 ), true, false );
                        $display_name = $host_member_first_name . ' ' . $host_member_last_name;
                        $user_id = wp_insert_user( array(
                            'user_login'   => $host_member_email,
                            'user_email'   => sanitize_email( $host_member_email ),
                            'user_pass'    => $password,
                            'display_name' => $display_name,
                            'first_name'   => $host_member_first_name,
                            'last_name'    => $host_member_last_name,
                            'role'         => 'webinarignition_host',
                        ) );
                        if ( isset( $webinar_data->send_user_notification ) && !empty( $webinar_data->send_user_notification ) ) {
                            webinarignition_new_user_notification( $user_id, null, 'both' );
                        }
                    }
                }
                //end if
            }
            //end if
        }
        //end for
    }
    //end if
}

add_action(
    'webinar_saved',
    'webinarignition_send_after_live_webinar_questions',
    10,
    2
);
function webinarignition_send_after_live_webinar_questions(  $webinar_data, $webinar_old_data  ) {
    if ( webinarignition_is_auto( $webinar_data ) ) {
        return;
    }
    if ( !empty( $webinar_data->console_q_notifications ) && 'yes' === $webinar_data->console_q_notifications && !empty( $webinar_data->enable_after_webinar_question_notification ) && 'yes' === $webinar_data->enable_after_webinar_question_notification && 'closed' === $webinar_data->webinar_switch && $webinar_data->webinar_switch !== $webinar_old_data->webinar_switch ) {
        if ( filter_var( $webinar_data->host_questions_notifications_email, FILTER_VALIDATE_EMAIL ) ) {
            global $wpdb;
            $table_db_name = $wpdb->prefix . 'webinarignition_questions';
            $results = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %s WHERE app_id = %d", $table_db_name, $webinar_data->id ), OBJECT );
            if ( empty( $results ) ) {
                $table_db_name = $wpdb->prefix . 'webinarignition_questions_new';
                // for older installations that stored questions in this table
                $results = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %s WHERE app_id = %d", $table_db_name, $webinar_data->id ), OBJECT );
            }
            $upload_dir = wp_upload_dir();
            $wi_dirname = $upload_dir['basedir'] . '/webinarignition';
            if ( !file_exists( $wi_dirname ) ) {
                wp_mkdir_p( $wi_dirname );
            }
            $filename = $wi_dirname . '/webinar_' . $webinar_data->id . '_questions.csv';
            // Initialize the WordPress filesystem, no direct file operations allowed
            if ( !function_exists( 'WP_Filesystem' ) ) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
            }
            global $wp_filesystem;
            WP_Filesystem();
            $file = $filename;
            $handle = $wp_filesystem->fopen( $file, 'w' );
            foreach ( $results as $result ) {
                $question = array();
                $question[] = $result->name;
                $question[] = $result->email;
                $question[] = str_replace( ',', ' -', $result->created );
                $question[] = $result->status;
                $question[] = $result->question;
                // Use $wp_filesystem methods
                $wp_filesystem->fputcsv( $handle, $question );
            }
            $wp_filesystem->fclose( $handle );
            $email_data = new stdClass();
            $csv_link = $upload_dir['baseurl'] . '/webinarignition/webinar_' . $webinar_data->id . '_questions.csv';
            $host_email = ( !empty( $webinar_data->host_questions_notifications_email ) ? $webinar_data->host_questions_notifications_email : (( function_exists( 'wi_mail_get_from_email' ) ? wi_mail_get_from_email() : get_option( 'webinarignition_email_templates_from_email', get_option( 'admin_email' ) ) )) );
            $email_data->email_subject = __( 'Questions From Your Webinar', 'webinar-ignition' );
            $headers = wi_mail_default_headers();
            $email_data->bodyContent = '<p>' . __( 'Here is a link to the questions your webinar attendees asked in your recent webinar:', 'webinar-ignition' );
            $email_data->bodyContent .= '<a href="' . $csv_link . '">' . __( 'Webinar Questions', 'webinar-ignition' ) . '</a></p>';
            $email_data->bodyContent .= '<p>' . __( 'The file is also attached to this email for your convenience.', 'webinar-ignition' ) . '</p>';
            $attachments = array($wi_dirname . '/webinar_' . $webinar_data->id . '_questions.csv');
            $email_data->footerContent = ( !empty( $webinar_data->show_or_hide_local_qstn_answer_email_footer ) && 'show' === $webinar_data->show_or_hide_local_qstn_answer_email_footer ? $webinar_data->qstn_answer_email_footer : '' );
            $email_data->emailheading = __( 'Questions From Your Webinar', 'webinar-ignition' );
            $email_data->emailpreview = __( 'Questions From Your Webinar', 'webinar-ignition' );
            $email = new WI_Emails();
            $emailBody = $email->webinarignition_build_email( $email_data );
            wp_mail(
                $host_email,
                $email_data->email_subject,
                $emailBody,
                $headers,
                $attachments
            );
        }
        //end if
    }
    //end if
}

add_action( 'wp_ajax_nopriv_webinarignition_after_auto_webinar', 'webinarignition_after_auto_webinar_callback' );
add_action( 'wp_ajax_webinarignition_after_auto_webinar', 'webinarignition_after_auto_webinar_callback' );
function webinarignition_after_auto_webinar_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    $webinar_id = sanitize_text_field( filter_input( INPUT_POST, 'webinar_id' ) );
    $email = ( isset( $_POST['email'] ) ? sanitize_email( filter_input( INPUT_POST, 'email', FILTER_SANITIZE_EMAIL ) ) : '' );
    $attendee_name = sanitize_text_field( filter_input( INPUT_POST, 'name' ) );
    $lead_id = sanitize_text_field( filter_input( INPUT_POST, 'lead' ) );
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
    $send_question_notification = false;
    $host_notification_email = filter_var( $webinar_data->host_questions_notifications_email, FILTER_VALIDATE_EMAIL );
    if ( isset( $webinar_data->console_q_notifications ) && 'yes' === $webinar_data->console_q_notifications && isset( $webinar_data->enable_after_webinar_question_notification ) && 'yes' === $webinar_data->enable_after_webinar_question_notification ) {
        global $wpdb;
        $table_db_name = $wpdb->prefix . 'webinarignition_questions';
        // Sanitize the input values
        $webinar_id = intval( $webinar_id );
        // Assuming $webinar_id is an integer
        $wi_after_lid = ( function_exists( 'wi_qa_participant_lid_from_request' ) ? wi_qa_participant_lid_from_request( $lead_id ) : strtolower( trim( (string) $lead_id ) ) );
        $results = array();
        if ( '' !== $wi_after_lid && function_exists( 'wi_qa_chat_identity_where_sql' ) ) {
            $wi_identity = wi_qa_chat_identity_where_sql( $wi_after_lid, $webinar_data );
            if ( !empty( $wi_identity['sql'] ) ) {
                $query_values = array_merge( array($webinar_id), $wi_identity['values'] );
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $results = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE `app_id` = %d{$wi_identity['sql']}", $query_values ), OBJECT );
            }
        }
        if ( empty( $results ) && '' !== $email && is_email( $email ) ) {
            $results = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE `app_id` = %d AND `email` = %s", $webinar_id, $email ), OBJECT );
        }
        if ( !empty( $results ) ) {
            $upload_dir = wp_upload_dir();
            $wi_dirname = $upload_dir['basedir'] . '/webinarignition';
            if ( !file_exists( $wi_dirname ) ) {
                wp_mkdir_p( $wi_dirname );
            }
            $filename = $wi_dirname . '/webinar_' . $webinar_data->id . '_questions_' . $lead_id . '.csv';
            if ( !function_exists( 'WP_Filesystem' ) ) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
            }
            global $wp_filesystem;
            WP_Filesystem();
            $handle = $wp_filesystem->fopen( $filename, 'w' );
            foreach ( $results as $result ) {
                $question = array();
                $question[] = $result->name;
                $question[] = $result->email;
                $question[] = str_replace( ',', ' -', $result->created );
                $question[] = $result->status;
                $question[] = $result->question;
                $wp_filesystem->fputcsv( $handle, $question );
            }
            $wp_filesystem->fclose( $handle );
            $email_data = new stdClass();
            $csv_link = $upload_dir['baseurl'] . '/webinarignition/webinar_' . $webinar_data->id . '_questions_' . $lead_id . '.csv';
            $email_data->bodyContent = '';
            $email_data->email_subject = __( 'Questions From Your Webinar', 'webinar-ignition' );
            $headers = wi_mail_default_headers();
            $email_data->bodyContent = '<p>' . $attendee_name . __( ' has just finished watching your webinar ', 'webinar-ignition' ) . $webinar_data->webinar_desc . '.</p><p>' . __( 'Here is a link to the questions they asked in your recent webinar: ', 'webinar-ignition' );
            $email_data->bodyContent .= '<a href="' . $csv_link . '">' . __( 'Webinar Questions', 'webinar-ignition' ) . '</a></p>';
            $email_data->bodyContent .= '<p>' . __( 'The file is also attached to this email for your convenience.', 'webinar-ignition' ) . '</p>';
            $email_data->footerContent = ( !empty( $webinar_data->show_or_hide_local_qstn_answer_email_footer ) && $webinar_data->show_or_hide_local_qstn_answer_email_footer == 'show' ? $webinar_data->qstn_answer_email_footer : '' );
            $email_data->emailheading = __( 'Questions From Your Webinar', 'webinar-ignition' );
            $email_data->emailpreview = __( 'Questions From Your Webinar', 'webinar-ignition' );
            $attachments = array($wi_dirname . '/webinar_' . $webinar_data->id . '_questions_' . $lead_id . '.csv');
            $email = new WI_Emails();
            $emailBody = $email->webinarignition_build_email( $email_data );
            wp_mail(
                $webinar_data->host_questions_notifications_email,
                $email_data->email_subject,
                $emailBody,
                $headers,
                $attachments
            );
        }
        //end if
    }
    //end if
}

// Delete Campaign
add_action( 'wp_ajax_webinarignition_delete_campaign', 'webinarignition_delete_campaign_callback' );
function webinarignition_delete_campaign_callback() {
    // Check user capabilities
    if ( !current_user_can( 'edit_posts' ) ) {
        wp_send_json_error( [
            'message' => 'Insufficient permissions',
        ], 403 );
        wp_die();
    }
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    global $wpdb;
    $ID = absint( filter_input( INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT ) );
    $getVersion = 'webinarignition';
    $table_db_name = $wpdb->prefix . $getVersion;
    // Get webinar data BEFORE deleting it, so we can access custom_thankyou_page
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
    // Temporarily remove protection hooks to allow deletion of webinar-related pages
    remove_action( 'wp_trash_post', 'webinarignition_protect_webinar_page' );
    remove_action( 'before_delete_post', 'webinarignition_protect_webinar_page' );
    // Prepare and execute the query to get the main post ID
    $ID = intval( $ID );
    // Assuming $ID is an integer
    $results = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE id = %d", $ID ), OBJECT );
    if ( isset( $results->postID ) ) {
        wp_delete_post( $results->postID, true );
    }
    // Now delete the campaign from database
    $wpdb->query( $wpdb->prepare( "DELETE FROM {$table_db_name} WHERE id = %d", $ID ) );
    delete_option( 'webinarignition_campaign_' . $ID );
    delete_option( 'wi_webinar_post_id_' . $ID );
    $hash_to_id = get_option( 'webinarignition_map_campaign_hash_to_id', array() );
    $id_to_hash = get_option( 'webinarignition_map_campaign_id_to_hash', array() );
    if ( !empty( $id_to_hash[$ID] ) ) {
        $hash = $id_to_hash[$ID];
        unset($id_to_hash[$ID]);
        if ( !empty( $hash_to_id[$hash] ) ) {
            unset($hash_to_id[$hash]);
        }
    }
    update_option( 'webinarignition_map_campaign_hash_to_id', $hash_to_id );
    update_option( 'webinarignition_map_campaign_id_to_hash', $id_to_hash );
    // Remove old webinar warning, if there are no old webinars exists in DB
    $date_before = '2022-03-25';
    $has_old_webinars = WebinarIgnition::instance()->webinarignition_has_webinars_before_date( $date_before );
    if ( !$has_old_webinars ) {
        set_transient( 'wi_has_old_webinars', 0 );
    }
    // Delete related registration page templates
    $registration_pages = get_posts( array(
        'post_type'   => 'page',
        'meta_key'    => 'webinarignitionx_webinar_id',
        'meta_value'  => $ID,
        'numberposts' => -1,
        'fields'      => 'ids',
    ) );
    if ( !empty( $registration_pages ) ) {
        foreach ( $registration_pages as $page_id ) {
            wp_delete_post( $page_id, true );
        }
    }
    // Delete related thank you page(s)
    // First, try to get the thank you page ID from webinar data
    if ( !empty( $webinar_data ) && is_object( $webinar_data ) && !empty( $webinar_data->custom_thankyou_page ) ) {
        $thank_you_page_id = absint( $webinar_data->custom_thankyou_page );
        if ( $thank_you_page_id > 0 && get_post_type( $thank_you_page_id ) === 'page' ) {
            wp_delete_post( $thank_you_page_id, true );
        }
    }
    // Also find and delete any thank you pages by meta query (to catch edge cases)
    $thank_you_pages = get_posts( array(
        'post_type'   => 'page',
        'meta_query'  => array(
            'relation' => 'AND',
            array(
                'key'   => 'webinarignitionx_webinar_id',
                'value' => $ID,
            ),
            array(
                'key'   => 'webinarignition_thank_you_page',
                'value' => 'yes',
            ),
        ),
        'numberposts' => -1,
        'fields'      => 'ids',
    ) );
    if ( !empty( $thank_you_pages ) ) {
        foreach ( $thank_you_pages as $page_id ) {
            wp_delete_post( $page_id, true );
        }
    }
    // Re-add protection hooks after deletion is complete
    add_action( 'wp_trash_post', 'webinarignition_protect_webinar_page' );
    add_action( 'before_delete_post', 'webinarignition_protect_webinar_page' );
    // "Registration fallback has no shortcode" admin notice uses a 24h transient; without this,
    // deleted campaigns can still appear until the cache expires (wi-page-mode-admin.php).
    if ( function_exists( 'wi_invalidate_fallback_no_sc_cache' ) ) {
        wi_invalidate_fallback_no_sc_cache();
    } else {
        delete_transient( 'wi_fallback_pages_no_sc' );
    }
    wp_send_json_success();
    wp_die();
}

/**
 * Mark a health-flagged "broken" campaign as draft (list UX only; does not delete pages).
 */
add_action( 'wp_ajax_webinarignition_mark_campaign_draft', 'webinarignition_mark_campaign_draft_callback' );
function webinarignition_mark_campaign_draft_callback() {
    if ( !current_user_can( 'edit_posts' ) ) {
        wp_send_json_error( array(
            'message' => 'Insufficient permissions',
        ), 403 );
        wp_die();
    }
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( array(
            'message' => 'Invalid security token',
        ), 403 );
        wp_die();
    }
    $id = absint( filter_input( INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT ) );
    if ( $id <= 0 ) {
        wp_send_json_error( array(
            'message' => 'Invalid campaign id',
        ), 400 );
        wp_die();
    }
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $id );
    if ( !$webinar_data || !is_object( $webinar_data ) ) {
        wp_send_json_error( array(
            'message' => 'Campaign not found',
        ), 404 );
        wp_die();
    }
    $health = ( function_exists( 'wi_campaign_health_assess' ) ? wi_campaign_health_assess( $id, $webinar_data ) : array(
        'broken' => false,
    ) );
    if ( empty( $health['broken'] ) ) {
        wp_send_json_error( array(
            'message' => 'Campaign is not flagged as broken',
        ), 400 );
        wp_die();
    }
    $webinar_data->webinar_status = 'draft';
    update_option( 'webinarignition_campaign_' . $id, $webinar_data );
    if ( function_exists( 'wi_campaign_type_sync_after_campaign_save' ) ) {
        wi_campaign_type_sync_after_campaign_save( $id );
    }
    $verify = WebinarignitionManager::webinarignition_get_webinar_data( $id );
    if ( !$verify || !is_object( $verify ) || 'draft' !== $verify->webinar_status ) {
        wp_send_json_error( array(
            'message' => 'Could not set draft status',
        ), 500 );
        wp_die();
    }
    wp_send_json_success();
    wp_die();
}

// Function to fix existing registration pages with [WEBINAR_ID] placeholder
function webinarignition_fix_existing_registration_pages() {
    // Get all pages that have webinar meta
    $pages = get_posts( array(
        'post_type'      => 'page',
        'posts_per_page' => -1,
        'meta_query'     => array(array(
            'key'     => 'webinarignitionx_webinar_id',
            'compare' => 'EXISTS',
        )),
    ) );
    $fixed_count = 0;
    foreach ( $pages as $page ) {
        $webinar_id = absint( get_post_meta( $page->ID, 'webinarignitionx_webinar_id', true ) );
        if ( $webinar_id < 1 ) {
            continue;
        }
        $needs_fix = false !== strpos( $page->post_content, '[WEBINAR_ID]' ) || false !== stripos( $page->post_content, 'WEBINARID' ) || false !== strpos( $page->post_content, 'id="0"' ) || false !== strpos( $page->post_content, "id='0'" );
        if ( !$needs_fix ) {
            continue;
        }
        $updated_content = ( function_exists( 'webinarignition_replace_wi_webinar_id_placeholders_in_content' ) ? webinarignition_replace_wi_webinar_id_placeholders_in_content( $page->post_content, $webinar_id ) : str_replace( '[WEBINAR_ID]', $webinar_id, $page->post_content ) );
        if ( $updated_content === $page->post_content ) {
            continue;
        }
        wp_update_post( array(
            'ID'           => $page->ID,
            'post_content' => $updated_content,
        ) );
        $fixed_count++;
    }
    return $fixed_count;
}

// AJAX handler to fix existing pages
add_action( 'wp_ajax_webinarignition_fix_webinar_ids', 'webinarignition_fix_webinar_ids_callback' );
function webinarignition_fix_webinar_ids_callback() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Insufficient permissions' );
        return;
    }
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( 'Invalid security token' );
        return;
    }
    $fixed_count = webinarignition_fix_existing_registration_pages();
    wp_send_json_success( array(
        'message'     => "Fixed {$fixed_count} registration pages",
        'fixed_count' => $fixed_count,
    ) );
}

// Debug function to check webinar ID replacement
function webinarignition_debug_webinar_id_replacement() {
    if ( !current_user_can( 'manage_options' ) || !is_admin() ) {
        return;
    }
    // Check if we're editing a post
    if ( isset( $_GET['post'] ) && isset( $_GET['action'] ) && $_GET['action'] === 'edit' ) {
        $post_id = intval( $_GET['post'] );
        $post = get_post( $post_id );
        if ( $post ) {
            $webinar_id = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
            if ( !empty( $webinar_id ) ) {
                $has_placeholder = strpos( $post->post_content, '[WEBINAR_ID]' ) !== false;
                $has_actual_id = strpos( $post->post_content, $webinar_id ) !== false;
                if ( $has_placeholder ) {
                    error_log( "WebinarIgnition: WARNING - Post {$post_id} still contains [WEBINAR_ID] placeholder!" );
                }
            }
        }
    }
}

add_action( 'admin_init', 'webinarignition_debug_webinar_id_replacement' );