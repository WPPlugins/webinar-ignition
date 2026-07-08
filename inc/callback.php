<?php

defined( 'ABSPATH' ) || exit;
// TODO - Separate Backend and Frontend callbacks
/**
 * Auto-DSGVO timezone check — shared by every lead-submission callback.
 * Mirrors the client-side EU list in registration-page.js (wiApplyGdprFieldVisibility). EU/EEA/UK/CH visitors
 * MUST affirm the Privacy Policy consent or the server rejects the lead.
 *
 * @param string $tz IANA timezone id from the registration POST.
 * @return bool
 */
if ( !function_exists( 'webinarignition_get_eu_timezone_identifier_list' ) ) {
    /**
     * IANA identifiers treated as EU/EEA/UK/CH for optional UI (e.g. privacy field visibility).
     * Keep in sync with client-side list in registration-page.js (wiApplyGdprFieldVisibility).
     *
     * @return string[]
     */
    function webinarignition_get_eu_timezone_identifier_list() {
        return array(
            'Europe/Berlin',
            'Europe/Busingen',
            'Europe/Vienna',
            'Europe/Brussels',
            'Europe/Sofia',
            'Europe/Zagreb',
            'Asia/Nicosia',
            'Asia/Famagusta',
            'Europe/Prague',
            'Europe/Copenhagen',
            'Atlantic/Faroe',
            'America/Godthab',
            'America/Nuuk',
            'America/Danmarkshavn',
            'America/Scoresbysund',
            'America/Thule',
            'Europe/Tallinn',
            'Europe/Helsinki',
            'Europe/Mariehamn',
            'Europe/Paris',
            'America/Cayenne',
            'America/Guadeloupe',
            'America/Martinique',
            'Europe/Monaco',
            'Indian/Mayotte',
            'Indian/Reunion',
            'Europe/Athens',
            'Europe/Budapest',
            'Europe/Dublin',
            'Europe/Rome',
            'Europe/Vatican',
            'Europe/San_Marino',
            'Europe/Riga',
            'Europe/Vilnius',
            'Europe/Luxembourg',
            'Europe/Malta',
            'Europe/Amsterdam',
            'Europe/Warsaw',
            'Europe/Lisbon',
            'Atlantic/Madeira',
            'Atlantic/Azores',
            'Europe/Bucharest',
            'Europe/Bratislava',
            'Europe/Ljubljana',
            'Europe/Madrid',
            'Atlantic/Canary',
            'Africa/Ceuta',
            'Europe/Stockholm',
            'Europe/Oslo',
            'Arctic/Longyearbyen',
            'Atlantic/Reykjavik',
            'Europe/Vaduz',
            'Europe/London',
            'Europe/Jersey',
            'Europe/Guernsey',
            'Europe/Isle_of_Man',
            'Europe/Gibraltar',
            'Europe/Zurich',
            'Europe/Andorra'
        );
    }

}
if ( !function_exists( 'webinarignition_is_eu_timezone' ) ) {
    function webinarignition_is_eu_timezone(  $tz  ) {
        $tz = (string) $tz;
        if ( '' === $tz ) {
            return false;
        }
        static $eu = null;
        if ( null === $eu ) {
            $eu = array_flip( webinarignition_get_eu_timezone_identifier_list() );
        }
        return isset( $eu[$tz] );
    }

}
// ADD NEW LEAD
add_action( 'wp_ajax_nopriv_webinarignition_add_lead', 'webinarignition_add_lead_callback' );
add_action( 'wp_ajax_webinarignition_add_lead', 'webinarignition_add_lead_callback' );
add_action( 'admin_post_nopriv_webinarignition_register_fallback', 'webinarignition_register_fallback_callback' );
add_action( 'admin_post_webinarignition_register_fallback', 'webinarignition_register_fallback_callback' );
function webinarignition_add_lead_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    $post_input = array();
    $post_input['name'] = sanitize_text_field( filter_input( INPUT_POST, 'name' ) );
    $post_input['firstName'] = sanitize_text_field( filter_input( INPUT_POST, 'firstName' ) );
    $post_input['email'] = ( isset( $_POST['email'] ) ? sanitize_email( filter_input( INPUT_POST, 'email', FILTER_SANITIZE_EMAIL ) ) : '' );
    $post_input['phone'] = sanitize_text_field( filter_input( INPUT_POST, 'phone' ) );
    $post_input['source'] = sanitize_text_field( filter_input( INPUT_POST, 'source', FILTER_UNSAFE_RAW ) );
    $post_input['gdpr_data'] = sanitize_text_field( filter_input( INPUT_POST, 'gdpr_data', FILTER_UNSAFE_RAW ) );
    $post_input['ip'] = sanitize_text_field( filter_input( INPUT_POST, 'ip', FILTER_UNSAFE_RAW ) );
    $post_input['timezone'] = sanitize_text_field( filter_input( INPUT_POST, 'timezone', FILTER_UNSAFE_RAW ) );
    $post_input['optGDPR_PP'] = sanitize_text_field( filter_input( INPUT_POST, 'optGDPR_PP', FILTER_UNSAFE_RAW ) );
    $post_input['id'] = absint( filter_input( INPUT_POST, 'id', FILTER_UNSAFE_RAW ) );
    // Persist Privacy Policy consent into the gdpr_data audit column when it's otherwise empty,
    // so the admin lead export reflects consent given via the registration form.
    if ( empty( $post_input['gdpr_data'] ) ) {
        $pp_raw = strtolower( trim( (string) $post_input['optGDPR_PP'] ) );
        if ( in_array( $pp_raw, array(
            'yes',
            '1',
            'on',
            'true'
        ), true ) ) {
            $post_input['gdpr_data'] = sanitize_text_field( 'privacy_policy=yes; tz=' . $post_input['timezone'] . '; ts=' . gmdate( 'c' ) );
        }
    }
    $post_input['id'] = ( empty( $post_input['id'] ) && !empty( filter_input( INPUT_POST, 'campaignID', FILTER_SANITIZE_NUMBER_INT ) ) ? absint( filter_input( INPUT_POST, 'campaignID', FILTER_SANITIZE_NUMBER_INT ) ) : $post_input['id'] );
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $post_input['id'] );
    if ( !empty( $webinar_data ) ) {
        WebinarignitionManager::webinarignition_set_locale( $webinar_data );
    }
    if ( function_exists( 'wi_mail_email_domain_check' ) ) {
        $wi_email_domain = wi_mail_email_domain_check( $post_input['email'] );
        if ( is_array( $wi_email_domain ) && empty( $wi_email_domain['valid'] ) ) {
            wp_send_json_error( array(
                'message' => ( isset( $wi_email_domain['message'] ) ? $wi_email_domain['message'] : __( 'Please use a real email address for your webinar access.', 'webinar-ignition' ) ),
                'reason'  => ( isset( $wi_email_domain['reason'] ) ? $wi_email_domain['reason'] : 'invalid_domain' ),
            ), 400 );
        }
    }
    // Live: participant TZ — wi_registrant_timezone preferred, legacy `timezone` fallback.
    $wi_live_lead_tz = sanitize_text_field( ( filter_input( INPUT_POST, 'wi_registrant_timezone' ) ?: filter_input( INPUT_POST, 'timezone' ) ) );
    $wi_live_lead_tz_discovered = sanitize_text_field( ( filter_input( INPUT_POST, 'wi_registrant_timezone_discovered' ) ?: '' ) );
    if ( class_exists( 'WiEventSchedule' ) && '' !== trim( $wi_live_lead_tz ) ) {
        $wi_live_lead_tz = WiEventSchedule::normalize_tz( $wi_live_lead_tz );
    } elseif ( class_exists( 'WiEventSchedule' ) && !empty( $webinar_data->webinar_timezone ) ) {
        $wi_live_lead_tz = WiEventSchedule::normalize_tz( $webinar_data->webinar_timezone );
    }
    $wi_live_lead_tz_browser = '';
    if ( class_exists( 'WiEventSchedule' ) && '' !== trim( $wi_live_lead_tz_discovered ) ) {
        $wi_live_lead_tz_browser = WiEventSchedule::normalize_tz( $wi_live_lead_tz_discovered );
    }
    if ( '' === $wi_live_lead_tz_browser ) {
        $wi_live_lead_tz_browser = $wi_live_lead_tz;
    }
    if ( !empty( $webinar_data->webinar_lang ) ) {
        $applang = $webinar_data->webinar_lang;
        switch_to_locale( $applang );
        unload_textdomain( 'webinar-ignition' );
        load_textdomain( 'webinar-ignition', WEBINARIGNITION_PATH . 'languages/webinar-ignition-' . $applang . '.mo' );
    }
    if ( !empty( $webinar_data->time_format ) && ('12hour' === $webinar_data->time_format || '24hour' === $webinar_data->time_format) ) {
        $webinar_data->time_format = get_option( 'time_format', 'H:i' );
    }
    $time_format = $webinar_data->time_format;
    $is_lead_protected = wi_is_lead_id_protected();
    global $wpdb;
    $is_ajax = false;
    if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
        $is_ajax = true;
    }
    $table_db_name = $wpdb->prefix . 'webinarignition_leads';
    if ( $is_lead_protected ) {
        $lead = $wpdb->get_row( $wpdb->prepare( "SELECT hash_ID AS ID FROM {$table_db_name} WHERE email = %s AND app_id = %d", $post_input['email'], $post_input['id'] ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    } else {
        $lead = $wpdb->get_row( $wpdb->prepare( "SELECT ID FROM {$table_db_name} WHERE email = %s AND app_id = %d", $post_input['email'], $post_input['id'] ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }
    if ( $lead ) {
        $lead_id = ( isset( $lead->hash_ID ) ? $lead->hash_ID : $lead->ID );
        $is_unsubscribed_to_all = update_option( 'lead_data_restricted_mails' . $post_input['email'], false );
        $webinar_restricted_emails = get_option( 'webinar_data_restricted_mails' . $post_input['id'], array() );
        if ( in_array( $post_input['email'], $webinar_restricted_emails ) ) {
            $key = array_search( $post_input['email'], $webinar_restricted_emails );
            if ( $key !== false ) {
                unset($webinar_restricted_emails[$key]);
            }
            update_option( 'webinar_data_restricted_mails' . $post_input['id'], $webinar_restricted_emails );
        }
        $deleted = $wpdb->delete( $table_db_name, [
            'email'  => $post_input['email'],
            'app_id' => $post_input['id'],
        ], ['%s', '%s'] );
        $lead = NULL;
    }
    if ( $lead ) {
        wp_send_json( $lead->ID );
    }
    $data = array(
        'app_id'              => intval( $post_input['id'] ),
        'name'                => $post_input['name'],
        'email'               => $post_input['email'],
        'phone'               => $post_input['phone'],
        'trk1'                => $post_input['source'],
        'trk3'                => $post_input['ip'],
        'lead_browser_and_os' => $wi_live_lead_tz_browser,
        'event'               => 'No',
        'replay'              => 'No',
        'created'             => gmdate( 'F j, Y' ),
        'gdpr_data'           => $post_input['gdpr_data'],
    );
    if ( function_exists( 'wi_leads_live_has_timezone_column' ) && wi_leads_live_has_timezone_column() ) {
        $data['lead_timezone'] = $wi_live_lead_tz;
    }
    $wpdb->insert( $table_db_name, $data );
    $out = (int) $wpdb->insert_id;
    if ( $out < 1 ) {
        if ( $is_ajax ) {
            status_header( 500 );
            echo wp_json_encode( array(
                'success' => false,
                'message' => __( 'Registration could not be saved. Please try again.', 'webinar-ignition' ),
            ) );
            die;
        }
        return;
    }
    update_option( 'webinarignition_lead_confirmed_' . $out, false );
    $hash_ID = sha1( $post_input['id'] . $post_input['email'] . $out );
    $wpdb->update( $table_db_name, array(
        'hash_ID' => $hash_ID,
    ), array(
        'ID' => $out,
    ) );
    $wiRegForm_data = ( !empty( filter_input(
        INPUT_POST,
        'wiRegForm',
        FILTER_DEFAULT,
        FILTER_REQUIRE_ARRAY
    ) ) ? filter_input(
        INPUT_POST,
        'wiRegForm',
        FILTER_DEFAULT,
        FILTER_REQUIRE_ARRAY
    ) : array() );
    $lead_meta = array();
    foreach ( $wiRegForm_data as $field_name => $field ) {
        $field_label = rtrim( sanitize_text_field( $field['label'] ), '*' );
        if ( $field_name == 'full_name' ) {
            $salutation = ( isset( $wiRegForm_data['optSalutation'] ) ? sanitize_text_field( $wiRegForm_data['optSalutation']['value'] ) : '' );
            $first_name = ( isset( $wiRegForm_data['optFName'] ) ? sanitize_text_field( $wiRegForm_data['optFName']['value'] ) : $wiRegForm_data['optName']['value'] );
            $last_name = ( isset( $wiRegForm_data['optLName'] ) ? sanitize_text_field( $wiRegForm_data['optLName']['value'] ) : '' );
            $field_value = trim( implode( ' ', array_filter( [$salutation, $first_name, $last_name] ) ) );
            // If salutation is
        } else {
            $field_value = sanitize_text_field( $field['value'] );
        }
        if ( 'webinar_timezone' === $field_name && !WebinarignitionManager::webinarignition_is_auto_webinar( $webinar_data ) && '' !== trim( (string) $wi_live_lead_tz ) ) {
            $field_value = $wi_live_lead_tz;
        }
        $lead_meta[$field_name] = array(
            'label' => $field_label,
            'value' => $field_value,
        );
    }
    // Persist browser-detected TZ for Webhook participant_* (separate from campaign-normalized webinar_timezone / lead row).
    if ( !empty( $post_input['timezone'] ) && class_exists( 'WiEventSchedule' ) ) {
        $lead_meta['wi_lead_device_tz'] = array(
            'label' => 'wi_lead_device_tz',
            'value' => WiEventSchedule::normalize_tz( $post_input['timezone'] ),
        );
    }
    if ( !empty( $lead_meta ) ) {
        $lead_meta = WebinarignitionLeadsManager::webinarignition_fix_opt_name( $lead_meta );
        WebinarignitionLeadsManager::webinarignition_update_lead_meta(
            $out,
            'wiRegForm',
            serialize( $lead_meta ),
            'live'
        );
        WebinarignitionLeadsManager::webinarignition_update_lead_meta(
            $out,
            'wiRegForm_' . $post_input['id'],
            serialize( $lead_meta ),
            'live'
        );
        /**
         * Action Hook: webinarignition_live_lead_added
         *
         * @param int $webinar_id Webinar ID for which the lead was added
         * @param int $lead_id Lead ID which was added
         * @param array $lead_metadata Associated lead metadata
         */
        $webhook_lead_data = array();
        foreach ( $lead_meta as $lead_meta_key => $lead_meta_value ) {
            if ( is_array( $lead_meta_value ) ) {
                $webhook_lead_data[$lead_meta_key] = $lead_meta_value['value'];
            }
        }
        // do_action( 'webinarignition_lead_status_changed', 'attended', $out, absint( $post_input['id'] ) );
    }
    //end if
    //new lead function start
    if ( class_exists( 'Wp2leadsItmWebinarignitionRedirection' ) ) {
        $webinar_to_map = get_option( 'wp2leads_itm_webinarignition_webinar_to_map', array() );
        if ( empty( $webinar_to_map[$post_input['id']] ) ) {
            do_action( 'webinarignition_live_lead_added_email', $out, $post_input['id'] );
        }
    } else {
        // Class doesn't exist, handle gracefully
        do_action( 'webinarignition_live_lead_added_email', $out, $post_input['id'] );
    }
    // Build lead details string once (used by email_signup=off branch + normal registration logs).
    $lead_details_string = "Name: {$post_input['name']}\nEmail: {$post_input['email']}\n";
    if ( isset( $post_input['phone'] ) && 'undefined' !== $post_input['phone'] ) {
        $lead_details_string .= "Phone: {$post_input['phone']}";
    }
    // registration email has been disabled in notification settings
    if ( 'off' === $webinar_data->email_signup ) {
        WebinarIgnition_Logs::add( __( 'New Lead Added', 'webinar-ignition' ) . "\n{$lead_details_string}\n\n" . __( 'Not sending registration email (DISABLED)', 'webinar-ignition' ), $post_input['id'], WebinarIgnition_Logs::LIVE_EMAIL );
        if ( $is_lead_protected ) {
            echo esc_html( $hash_ID );
        } else {
            echo esc_attr( $out );
        }
        die;
    }
    WebinarIgnition_Logs::add( __( 'New Lead Added', 'webinar-ignition' ) . "\n{$lead_details_string}\n\n" . __( 'Firing registration email', 'webinar-ignition' ), $post_input['id'], WebinarIgnition_Logs::LIVE_EMAIL );
    //new lead function end
    if ( wi_registration_notice_can_send( $webinar_data ) ) {
        wi_lead_mail_dispatch_admin_registration_notice( 'live', $out, $post_input['id'] );
    }
    //end if
    if ( !empty( $webinar_data->webinar_lang ) ) {
        restore_previous_locale();
    }
    if ( false !== $is_ajax ) {
        if ( $is_lead_protected ) {
            echo esc_html( $hash_ID );
        } else {
            echo esc_attr( $out );
        }
        die;
    }
    if ( $is_lead_protected ) {
        return $hash_ID;
    } else {
        return $out;
    }
}

function webinarignition_register_fallback_callback() {
    if ( !empty( $_POST['full_name'] ) ) {
        wp_safe_redirect( ( wp_get_referer() ? wp_get_referer() : home_url( '/' ) ) );
        exit;
    }
    $webinar_id = absint( wp_unslash( $_POST['wi_webinar_id'] ?? 0 ) );
    $email = sanitize_email( wp_unslash( $_POST['optEmail'] ?? '' ) );
    $name = sanitize_text_field( wp_unslash( $_POST['optName'] ?? '' ) );
    if ( !$webinar_id || !is_email( $email ) || '' === $name ) {
        wp_safe_redirect( ( wp_get_referer() ? wp_get_referer() : home_url( '/' ) ) );
        exit;
    }
    $ip = ( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown' );
    $key = 'wi_reg_fallback_rl_' . md5( $ip . '|' . $webinar_id );
    $hits = (int) get_transient( $key );
    if ( $hits > 20 ) {
        wp_safe_redirect( ( wp_get_referer() ? wp_get_referer() : home_url( '/' ) ) );
        exit;
    }
    set_transient( $key, $hits + 1, MINUTE_IN_SECONDS );
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
    if ( !is_object( $webinar_data ) || isset( $webinar_data->webinar_status ) && 'draft' === $webinar_data->webinar_status ) {
        wp_safe_redirect( ( wp_get_referer() ? wp_get_referer() : home_url( '/' ) ) );
        exit;
    }
    $webinar_type = ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ? 'evergreen' : 'live' );
    $result = wi_add_lead_auto_reg_core( array(
        'id'           => $webinar_id,
        'name'         => $name,
        'firstName'    => $name,
        'email'        => $email,
        'phone'        => sanitize_text_field( wp_unslash( $_POST['optPhone'] ?? '' ) ),
        'source'       => 'Optin',
        'ip'           => $ip,
        'usertimezone' => ( !empty( $webinar_data->webinar_timezone ) ? sanitize_text_field( $webinar_data->webinar_timezone ) : '' ),
        'webinar_type' => $webinar_type,
        'gdpr_data'    => '',
        'optGDPR_PP'   => ( isset( $_POST['optGDPR_PP'] ) ? 'yes' : '' ),
    ) );
    if ( empty( $result['success'] ) || empty( $result['lid'] ) ) {
        wp_safe_redirect( ( wp_get_referer() ? wp_get_referer() : home_url( '/' ) ) );
        exit;
    }
    $lead_id = $result['lid'];
    $ty_url = esc_url_raw( wp_specialchars_decode( wp_unslash( $_POST['wi_webinar_ty_url'] ?? '' ), ENT_QUOTES ) );
    if ( '' === $ty_url ) {
        $ty_url = ( function_exists( 'wi_url_thankyou_base_for_auto_register' ) ? wi_url_thankyou_base_for_auto_register( $webinar_data ) : WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'thank_you' ) );
    }
    $target = add_query_arg( array(
        'lid'  => $lead_id,
        'code' => '',
    ), $ty_url );
    wp_safe_redirect( wp_validate_redirect( $target, home_url( '/' ) ) );
    exit;
}

add_action(
    'webinarignition_live_lead_added_email',
    'webinarignition_live_lead_added_email_callback',
    10,
    4
);
function webinarignition_live_lead_added_email_callback(  $out, $webinar_id  ) {
    global $wpdb;
    $table_db_name = $wpdb->prefix . 'webinarignition_leads';
    update_option( 'webinarignition_lead_confirmed_' . $out, true );
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
    $leadInfo = webinarignition_get_lead_info( $out, $webinar_data, false );
    $time_format = $webinar_data->time_format;
    $hash_ID = $leadInfo->hash_ID;
    if ( !empty( $webinar_data->webinar_lang ) ) {
        $applang = $webinar_data->webinar_lang;
        switch_to_locale( $applang );
        unload_textdomain( 'webinar-ignition' );
        load_textdomain( 'webinar-ignition', WEBINARIGNITION_PATH . 'languages/webinar-ignition-' . $applang . '.mo' );
    }
    do_action(
        'webinarignition_lead_added',
        absint( $webinar_id ),
        $out,
        $leadInfo
    );
    do_action(
        'webinarignition_live_lead_added',
        absint( $webinar_id ),
        $out,
        $leadInfo
    );
    do_action( 'webinarignition_lead_created', $out, $table_db_name );
    if ( wi_lead_mail_async_schedule_signup( 'live', $out, $webinar_id ) ) {
        return;
    }
    wi_lead_mail_send_live_signup( $out, $webinar_id );
}

// ADD NEW EVERGREEN (auto) LEAD
add_action( 'wp_ajax_nopriv_webinarignition_get_lead_auto', 'webinarignition_get_lead_auto_callback' );
add_action( 'wp_ajax_webinarignition_get_lead_auto', 'webinarignition_get_lead_auto_callback' );
function webinarignition_get_lead_auto_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    // Only get the required input values
    $lead_id = absint( filter_input( INPUT_GET, 'lid', FILTER_SANITIZE_NUMBER_INT ) );
    global $wpdb;
    $table_db_name = $wpdb->prefix . 'webinarignition_leads_evergreen';
    $table_db_name = esc_sql( $table_db_name );
    // Prepare and execute the query
    $lead = $wpdb->get_row( $wpdb->prepare( "SELECT `app_id`, `name`, `email`, `phone`, `date_picked_and_live`, `lead_timezone` \n\t\tFROM {$table_db_name} \n\t\tWHERE ID = %d", $lead_id ), OBJECT );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    if ( empty( $lead ) ) {
        // Sanitize input values
        $hash_id = sanitize_text_field( filter_input( INPUT_GET, 'lid', FILTER_UNSAFE_RAW ) );
        // Prepare and execute the query
        $lead = $wpdb->get_row( $wpdb->prepare( "SELECT `app_id`, `name`, `email`, `phone`, `date_picked_and_live`, `lead_timezone` \n\t\t\tFROM {$table_db_name} \n\t\t\tWHERE hash_ID = %s", $hash_id ), OBJECT );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }
    if ( is_object( $lead ) ) {
        if ( !isset( $lead->lname ) && strrpos( $lead->name, ' ' ) ) {
            $lead->lname = explode( ' ', $lead->name, 2 );
            $lead->name = $lead->lname[0];
            $lead->lname = $lead->lname[1];
        }
        $webinar = WebinarignitionManager::webinarignition_get_webinar_data( $lead->app_id );
        $arCustomDateFormat = ( isset( $webinar->ar_custom_date_format ) ? $webinar->ar_custom_date_format : 'not-set' );
        $webinarignition_webinar_timestamp = strtotime( $lead->date_picked_and_live );
        $arWebinarDate = webinarignition_format_date_for_ar_service( $arCustomDateFormat, $webinarignition_webinar_timestamp );
        $lead->webinar_date = $arWebinarDate;
        $lead->webinar_time = gmdate( 'g:i A', strtotime( $lead->date_picked_and_live ) );
        $lead->lead_timezone = $lead->lead_timezone . ' (UTC' . webinarignition_get_timezone_offset_by_name( $lead->lead_timezone ) . ')';
        echo wp_json_encode( $lead );
        exit;
    }
    $object = new stdClass();
    $object->message = 'lead not found';
    echo wp_json_encode( $object );
    exit;
}

// ADD NEW EVERGREEN (auto) LEAD
add_action( 'wp_ajax_nopriv_webinarignition_add_lead_auto', 'webinarignition_add_lead_auto_callback' );
add_action( 'wp_ajax_webinarignition_add_lead_auto', 'webinarignition_add_lead_auto_callback' );
function webinarignition_add_lead_auto_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    $post_input = array();
    $post_input['name'] = ( isset( $_POST['name'] ) ? sanitize_text_field( $_POST['name'] ) : null );
    $post_input['email'] = ( isset( $_POST['email'] ) ? sanitize_email( $_POST['email'] ) : null );
    $post_input['phone'] = ( isset( $_POST['phone'] ) ? sanitize_text_field( $_POST['phone'] ) : null );
    $post_input['id'] = ( isset( $_POST['id'] ) ? sanitize_text_field( $_POST['id'] ) : null );
    $post_input['date'] = ( isset( $_POST['date'] ) ? sanitize_text_field( $_POST['date'] ) : null );
    $post_input['time'] = ( isset( $_POST['time'] ) ? sanitize_text_field( $_POST['time'] ) : null );
    $post_input['gdpr_data'] = ( isset( $_POST['gdpr_data'] ) ? sanitize_text_field( $_POST['gdpr_data'] ) : null );
    $post_input['optGDPR_PP'] = ( isset( $_POST['optGDPR_PP'] ) ? sanitize_text_field( $_POST['optGDPR_PP'] ) : '' );
    $wi_eg_tz_raw = sanitize_text_field( ( filter_input( INPUT_POST, 'wi_registrant_timezone' ) ?: (( isset( $_POST['timezone'] ) ? wp_unslash( (string) $_POST['timezone'] ) : '' )) ) );
    $wi_eg_tz_raw = trim( $wi_eg_tz_raw );
    $post_input['timezone'] = ( '' !== $wi_eg_tz_raw ? $wi_eg_tz_raw : null );
    $wi_eg_tz_discovered_raw = sanitize_text_field( ( filter_input( INPUT_POST, 'wi_registrant_timezone_discovered' ) ?: '' ) );
    $wi_eg_lead_tz_stored = '';
    if ( class_exists( 'WiEventSchedule' ) ) {
        $wi_eg_lead_tz_stored = WiEventSchedule::normalize_tz( $wi_eg_tz_raw );
        $lead_timezone = WiEventSchedule::make_dtz( $wi_eg_lead_tz_stored );
    } else {
        if ( '' !== $wi_eg_tz_raw ) {
            if ( preg_match( '/UTC([+-]\\d+(\\.\\d+)?)/', $wi_eg_tz_raw, $matches ) ) {
                $offset = floatval( $matches[1] );
                $hours = floor( $offset );
                $minutes = ($offset - $hours) * 60;
                $wi_eg_lead_tz_stored = sprintf( '%+03d:%02d', $hours, abs( $minutes ) );
            } else {
                $wi_eg_lead_tz_stored = $wi_eg_tz_raw;
            }
            try {
                $lead_timezone = new DateTimeZone($wi_eg_lead_tz_stored);
            } catch ( Exception $e ) {
                $wi_eg_lead_tz_stored = 'UTC';
                $lead_timezone = new DateTimeZone('UTC');
            }
        } else {
            $site_tz = (string) get_option( 'timezone_string', '' );
            if ( '' === $site_tz && function_exists( 'wp_timezone_string' ) ) {
                $site_tz = (string) wp_timezone_string();
            }
            $wi_eg_lead_tz_stored = $site_tz;
            $lead_timezone = new DateTimeZone(( '' !== $site_tz ? $site_tz : 'UTC' ));
        }
    }
    if ( empty( $post_input['gdpr_data'] ) ) {
        $pp_raw = strtolower( trim( (string) $post_input['optGDPR_PP'] ) );
        if ( in_array( $pp_raw, array(
            'yes',
            '1',
            'on',
            'true'
        ), true ) ) {
            $post_input['gdpr_data'] = sanitize_text_field( 'privacy_policy=yes; tz=' . $wi_eg_lead_tz_stored . '; ts=' . gmdate( 'c' ) );
        }
    }
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $post_input['id'] );
    // Delete existing lead
    if ( !empty( $webinar_data ) ) {
        $delete_lead_id = webinarignition_existing_lead_id( $post_input['id'], $post_input['email'] );
        if ( !empty( $delete_lead_id ) ) {
            webinarignition_delete_lead_by_id( $delete_lead_id );
        }
    }
    $applang = $webinar_data->webinar_lang;
    if ( $applang ) {
        switch_to_locale( $applang );
        unload_textdomain( 'webinar-ignition' );
        load_textdomain( 'webinar-ignition', WEBINARIGNITION_PATH . 'languages/webinar-ignition-' . $applang . '.mo' );
    }
    if ( !empty( $webinar_data->time_format ) && ('12hour' === $webinar_data->time_format || '24hour' === $webinar_data->time_format) ) {
        $webinar_data->time_format = get_option( 'time_format', 'H:i' );
    }
    $time_format = $webinar_data->time_format;
    $date_format = ( !empty( $webinar_data->date_format ) ? $webinar_data->date_format : 'l, F j, Y' );
    // Get info
    $webinarLength = $webinar_data->auto_video_length;
    $setCheckInstant = '';
    $instant = 'no';
    $lp_schedule_type = ( isset( $webinar_data->lp_schedule_type ) ? (string) $webinar_data->lp_schedule_type : '' );
    if ( 'instant_access' === $post_input['date'] && !in_array( $lp_schedule_type, array('fixed', 'delayed'), true ) ) {
        $current_time = new DateTime('now', $lead_timezone);
        $post_input['date'] = $current_time->format( 'Y-m-d' );
        $post_input['time'] = $current_time->format( 'H:i' );
        $instant = 'yes';
    }
    $is_ty_page_skipped = 'yes' === $instant;
    // instant_access always skips TY since 4.09.0
    // Fixed / delayed: authoritative slot from campaign kernel (not stale hidden POST).
    if ( class_exists( 'WiEventSchedule' ) && !in_array( $post_input['date'], array('instant_access', 'time_zone_instant'), true ) && in_array( $lp_schedule_type, array('fixed', 'delayed'), true ) ) {
        $wi_slot_dt = WiEventSchedule::evergreen_authoritative_slot_for_lead( $webinar_data, $wi_eg_lead_tz_stored );
        if ( $wi_slot_dt instanceof DateTimeImmutable ) {
            $post_input['date'] = $wi_slot_dt->format( 'Y-m-d' );
            $post_input['time'] = $wi_slot_dt->format( 'H:i' );
        }
    }
    // Get & Set Dates For Emails...
    // Build a DateTimeImmutable in the lead timezone so all reminder offsets are TZ-aware.
    $dpl = $post_input['date'] . ' ' . $post_input['time'];
    $fmt = 'Y-m-d H:i';
    $_tz_obj = ( $lead_timezone instanceof DateTimeZone ? $lead_timezone : new DateTimeZone(( !empty( $lead_timezone ) ? $lead_timezone : 'UTC' )) );
    if ( function_exists( 'wi_notif_dst_safe_create' ) ) {
        $_dpl_dt = wi_notif_dst_safe_create( $dpl, $_tz_obj->getName() );
    } else {
        $_dpl_dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $dpl, $_tz_obj );
        if ( !$_dpl_dt ) {
            $_dpl_dt = new DateTimeImmutable($dpl, $_tz_obj);
        }
    }
    $date_picked_and_live = $_dpl_dt->format( $fmt );
    $wi_eg_lead_dates = ( function_exists( 'wi_mail_notif_eg_build_lead_date_columns' ) ? wi_mail_notif_eg_build_lead_date_columns( $_dpl_dt, $webinar_data, $fmt ) : array(
        'date_picked_and_live' => $date_picked_and_live,
        'date_1_day_before'    => $_dpl_dt->modify( '-1 day' )->format( $fmt ),
        'date_1_hour_before'   => $_dpl_dt->modify( '-1 hour' )->format( $fmt ),
        'date_after_live'      => $_dpl_dt->modify( '+' . (int) $webinarLength . ' minutes' )->format( $fmt ),
        'date_1_day_after'     => $_dpl_dt->modify( '+1 day' )->format( $fmt ),
    ) );
    $date_1_day_before = ( isset( $wi_eg_lead_dates['date_1_day_before'] ) ? $wi_eg_lead_dates['date_1_day_before'] : $date_picked_and_live );
    $date_1_hour_before = ( isset( $wi_eg_lead_dates['date_1_hour_before'] ) ? $wi_eg_lead_dates['date_1_hour_before'] : $date_picked_and_live );
    $date_after_live = ( isset( $wi_eg_lead_dates['date_after_live'] ) ? $wi_eg_lead_dates['date_after_live'] : $date_picked_and_live );
    $date_1_day_after = ( isset( $wi_eg_lead_dates['date_1_day_after'] ) ? $wi_eg_lead_dates['date_1_day_after'] : $date_picked_and_live );
    if ( isset( $wi_eg_lead_dates['date_picked_and_live'] ) ) {
        $date_picked_and_live = $wi_eg_lead_dates['date_picked_and_live'];
    }
    if ( 'no' === $instant && in_array( $lp_schedule_type, array('fixed', 'delayed'), true ) && function_exists( 'wi_mail_notif_is_immediate_start' ) ) {
        if ( wi_mail_notif_is_immediate_start( $_dpl_dt, 5, $_tz_obj->getName() ) ) {
            $instant = 'yes';
            $is_ty_page_skipped = true;
        }
    }
    if ( 'yes' === $instant ) {
        $_dpl_dt = new DateTimeImmutable('now', $_tz_obj);
        $date_picked_and_live = $_dpl_dt->format( $fmt );
        if ( function_exists( 'wi_mail_notif_eg_build_lead_date_columns' ) ) {
            $wi_eg_lead_dates = wi_mail_notif_eg_build_lead_date_columns( $_dpl_dt, $webinar_data, $fmt );
            $date_1_day_before = ( isset( $wi_eg_lead_dates['date_1_day_before'] ) ? $wi_eg_lead_dates['date_1_day_before'] : $date_picked_and_live );
            $date_1_hour_before = ( isset( $wi_eg_lead_dates['date_1_hour_before'] ) ? $wi_eg_lead_dates['date_1_hour_before'] : $date_picked_and_live );
            $date_after_live = ( isset( $wi_eg_lead_dates['date_after_live'] ) ? $wi_eg_lead_dates['date_after_live'] : $date_picked_and_live );
            $date_1_day_after = ( isset( $wi_eg_lead_dates['date_1_day_after'] ) ? $wi_eg_lead_dates['date_1_day_after'] : $date_picked_and_live );
        }
    }
    $date_picked_and_live_gmt = ( isset( $wi_eg_lead_dates['date_picked_and_live_gmt'] ) ? $wi_eg_lead_dates['date_picked_and_live_gmt'] : '' );
    $date_1_day_before_gmt = ( isset( $wi_eg_lead_dates['date_1_day_before_gmt'] ) ? $wi_eg_lead_dates['date_1_day_before_gmt'] : '' );
    $date_1_hour_before_gmt = ( isset( $wi_eg_lead_dates['date_1_hour_before_gmt'] ) ? $wi_eg_lead_dates['date_1_hour_before_gmt'] : '' );
    $date_after_live_gmt = ( isset( $wi_eg_lead_dates['date_after_live_gmt'] ) ? $wi_eg_lead_dates['date_after_live_gmt'] : '' );
    $date_1_day_after_gmt = ( isset( $wi_eg_lead_dates['date_1_day_after_gmt'] ) ? $wi_eg_lead_dates['date_1_day_after_gmt'] : '' );
    $wi_eg_check_picked = '';
    $wi_eg_check_day_bef = '';
    $wi_eg_check_hour_bef = '';
    $wi_eg_check_after = '';
    $wi_eg_check_day_aft = '';
    if ( function_exists( 'wi_mail_notif_eg_lead_check_columns_at_registration' ) ) {
        $wi_eg_reg_checks = wi_mail_notif_eg_lead_check_columns_at_registration( $_dpl_dt, $webinar_data );
        $wi_eg_check_day_bef = $wi_eg_reg_checks['date_1_day_before_check'];
        $wi_eg_check_hour_bef = $wi_eg_reg_checks['date_1_hour_before_check'];
        $wi_eg_check_picked = $wi_eg_reg_checks['date_picked_and_live_check'];
        $wi_eg_check_after = $wi_eg_reg_checks['date_after_live_check'];
        $wi_eg_check_day_aft = $wi_eg_reg_checks['date_1_day_after_check'];
    }
    if ( 'time_zone_instant' === $post_input['date'] ) {
        $current_time = new DateTime('now', $lead_timezone);
        $todaysDate = $current_time->format( 'Y-m-d' );
        $todaysTime = $current_time->format( 'H:i' );
        $webinar_timezone_selected = $lead_timezone;
    }
    $wiRegForm_data = ( !empty( $_POST['wiRegForm'] ) ? $_POST['wiRegForm'] : array() );
    $lead_meta = array();
    foreach ( $wiRegForm_data as $field_name => $field ) {
        $field_label = rtrim( sanitize_text_field( $field['label'] ), '*' );
        if ( $field_name == 'full_name' ) {
            $salutation = ( isset( $wiRegForm_data['optSalutation'] ) ? sanitize_text_field( $wiRegForm_data['optSalutation']['value'] ) : '' );
            $first_name = ( isset( $wiRegForm_data['optFName'] ) ? sanitize_text_field( $wiRegForm_data['optFName']['value'] ) : $wiRegForm_data['optName']['value'] );
            $last_name = ( isset( $wiRegForm_data['optLName'] ) ? sanitize_text_field( $wiRegForm_data['optLName']['value'] ) : '' );
            $field_value = trim( implode( ' ', array_filter( [$salutation, $first_name, $last_name] ) ) );
            // If salutation is
        } else {
            $field_value = sanitize_text_field( $field['value'] );
        }
        $lead_meta[$field_name] = array(
            'label' => $field_label,
            'value' => $field_value,
        );
    }
    global $wpdb;
    $table_db_name = $wpdb->prefix . 'webinarignition_leads_evergreen';
    $wi_eg_lead_tz_browser_stored = '';
    if ( class_exists( 'WiEventSchedule' ) && '' !== trim( $wi_eg_tz_discovered_raw ) ) {
        $wi_eg_lead_tz_browser_stored = WiEventSchedule::normalize_tz( $wi_eg_tz_discovered_raw );
    }
    if ( '' === $wi_eg_lead_tz_browser_stored ) {
        $wi_eg_lead_tz_browser_stored = $wi_eg_lead_tz_stored;
    }
    $d = array(
        'app_id'                     => $post_input['id'],
        'name'                       => $post_input['name'],
        'email'                      => $post_input['email'],
        'phone'                      => ( !empty( $post_input['phone'] ) ? $post_input['phone'] : '' ),
        'lead_timezone'              => $wi_eg_lead_tz_stored,
        'lead_browser_and_os'        => $wi_eg_lead_tz_browser_stored,
        'trk1'                       => 'Optin',
        'trk3'                       => ( !empty( $post_input['ip'] ) ? $post_input['ip'] : '' ),
        'trk8'                       => $instant,
        'event'                      => ( 'yes' === $instant && $is_ty_page_skipped ? 'Yes' : 'No' ),
        'replay'                     => ( 'yes' === $instant && $is_ty_page_skipped ? 'Yes' : 'No' ),
        'created'                    => gmdate( 'F j, Y' ),
        'date_picked_and_live'       => $date_picked_and_live,
        'date_1_day_before'          => $date_1_day_before,
        'date_1_hour_before'         => $date_1_hour_before,
        'date_after_live'            => $date_after_live,
        'date_1_day_after'           => $date_1_day_after,
        'date_picked_and_live_gmt'   => $date_picked_and_live_gmt,
        'date_1_day_before_gmt'      => $date_1_day_before_gmt,
        'date_1_hour_before_gmt'     => $date_1_hour_before_gmt,
        'date_after_live_gmt'        => $date_after_live_gmt,
        'date_1_day_after_gmt'       => $date_1_day_after_gmt,
        'date_picked_and_live_check' => $wi_eg_check_picked,
        'date_1_day_before_check'    => $wi_eg_check_day_bef,
        'date_1_hour_before_check'   => $wi_eg_check_hour_bef,
        'date_after_live_check'      => $wi_eg_check_after,
        'date_1_day_after_check'     => $wi_eg_check_day_aft,
        'gdpr_data'                  => ( !empty( $post_input['gdpr_data'] ) ? $post_input['gdpr_data'] : '' ),
    );
    $wpdb->insert( $table_db_name, $d );
    $is_unsubscribed_to_all = update_option( 'lead_data_restricted_mails' . $post_input['email'], false );
    $webinar_restricted_emails = get_option( 'webinar_data_restricted_mails' . $post_input['id'], array() );
    if ( in_array( $post_input['email'], $webinar_restricted_emails ) ) {
        $key = array_search( $post_input['email'], $webinar_restricted_emails );
        if ( $key !== false ) {
            unset($webinar_restricted_emails[$key]);
        }
        update_option( 'webinar_data_restricted_mails' . $post_input['id'], $webinar_restricted_emails );
    }
    $out = $wpdb->insert_id;
    $hash_ID = sha1( $post_input['id'] . $post_input['email'] . $out );
    update_option( 'webinarignition_lead_confirmed_' . $out, false );
    $wpdb->query( $wpdb->prepare( "UPDATE {$table_db_name} SET hash_ID = %s WHERE ID = %d", $hash_ID, $out ) );
    if ( !empty( $lead_meta ) ) {
        $lead_meta = WebinarignitionLeadsManager::webinarignition_fix_opt_name( $lead_meta );
        WebinarignitionLeadsManager::webinarignition_update_lead_meta(
            $out,
            'wiRegForm',
            serialize( $lead_meta ),
            'evergreen'
        );
        WebinarignitionLeadsManager::webinarignition_update_lead_meta(
            $out,
            'wiRegForm_' . $post_input['id'],
            serialize( $lead_meta ),
            'evergreen'
        );
        /**
         * Action Hook: webinarignition_lead_added
         *
         * @param int $webinar_id Webinar ID for which the lead was added
         * @param int $lead_id Lead ID which was added
         * @param array $lead_metadata Associated lead metadata
         */
        $webhook_lead_data = array();
        foreach ( $lead_meta as $lead_meta_key => $lead_meta_value ) {
            if ( is_array( $lead_meta_value ) ) {
                $webhook_lead_data[$lead_meta_key] = $lead_meta_value['value'];
            }
        }
        if ( 'yes' === $instant ) {
            // Attended webhooks: fired from webinarignition_evergreen_lead_added_email_callback after lead_added (keeps plain lid AJAX body).
        }
    }
    //end if
    $cookieID = $out;
    $lead_id = $out;
    $is_lead_protected = wi_is_lead_id_protected();
    if ( $is_lead_protected ) {
        $lead_id = $hash_ID;
    }
    /*
     * Registration JS expects a plain lead id/hash as the entire AJAX body (registration-page.js $.post).
     * Hooks and wp_mail must not append notices/HTML after that — breaks lid param and can block redirect.
     */
    ob_start();
    $lead_details_string = "Name: {$post_input['name']}\nEmail: {$post_input['email']}\n";
    if ( !empty( $post_input['phone'] ) ) {
        $lead_details_string .= "Phone: {$post_input['phone']}";
    }
    WebinarIgnition_Logs::add( __( 'New Lead Added', 'webinar-ignition' ), $post_input['id'], WebinarIgnition_Logs::AUTO_EMAIL );
    WebinarIgnition_Logs::add( $lead_details_string, $post_input['id'], WebinarIgnition_Logs::AUTO_EMAIL );
    if ( class_exists( 'Wp2leadsItmWebinarignitionRedirection' ) ) {
        $webinar_to_map = get_option( 'wp2leads_itm_webinarignition_webinar_to_map', array() );
        $wi_eg_wb_key = absint( $post_input['id'] );
        $wi_eg_wp2_mapped = is_array( $webinar_to_map ) && (!empty( $webinar_to_map[$wi_eg_wb_key] ) || !empty( $webinar_to_map[(string) $wi_eg_wb_key] ));
        if ( !$wi_eg_wp2_mapped ) {
            do_action( 'webinarignition_evergreen_lead_added_email', absint( $out ), $post_input['id'] );
        } else {
            // WP2Leads mapped webinars defer the signup email until `webinarignition_wp2leads_lead_confirmed`.
            // Instant flows often confirm on the webinar page; "watch later" may land on a custom TY URL that never fires that action.
            // Fire the same lead hooks as `webinarignition_evergreen_lead_added_email_callback` early, and skip duplicates via transient.
            $wi_eg_lead_hooks = webinarignition_get_lead_info( $out, $webinar_data, false );
            if ( !empty( $wi_eg_lead_hooks ) ) {
                do_action(
                    'webinarignition_lead_added',
                    absint( $post_input['id'] ),
                    $out,
                    $wi_eg_lead_hooks
                );
                do_action(
                    'webinarignition_live_lead_added',
                    absint( $post_input['id'] ),
                    $out,
                    $wi_eg_lead_hooks
                );
                do_action( 'webinarignition_lead_created', $out, $table_db_name );
                set_transient( 'wi_eg_skip_dup_lead_hooks_' . $wi_eg_wb_key . '_' . absint( $out ), 1, DAY_IN_SECONDS );
            }
        }
    } else {
        do_action( 'webinarignition_evergreen_lead_added_email', absint( $out ), $post_input['id'] );
    }
    if ( !empty( $webinar_data->webinar_lang ) ) {
        restore_previous_locale();
    }
    $send_signup_user_notification = isset( $webinar_data->email_signup ) && 'off' !== $webinar_data->email_signup;
    $send_signup_admin_notification = isset( $webinar_data->get_registration_notices_state ) && 'show' === $webinar_data->get_registration_notices_state;
    // Send new user sign-up notification email to admin
    if ( $send_signup_admin_notification && wi_registration_notice_can_send( $webinar_data ) ) {
        WebinarIgnition_Logs::add( __( 'Sending new user sign-up notification email to admin', 'webinar-ignition' ), $post_input['id'], WebinarIgnition_Logs::AUTO_EMAIL );
        wi_lead_mail_dispatch_admin_registration_notice( 'evergreen', $out, $post_input['id'] );
    } else {
        WebinarIgnition_Logs::add( __( 'Not sending new user sign-up notification email to admin', 'webinar-ignition' ), $post_input['id'], WebinarIgnition_Logs::AUTO_EMAIL );
    }
    //end if
    ob_end_clean();
    echo esc_attr( $lead_id );
    die;
}

add_action(
    'webinarignition_wp2leads_lead_confirmed',
    'webinarignition_wp2leads_lead_confirmed_callback',
    10,
    2
);
function webinarignition_wp2leads_lead_confirmed_callback(  $out, $webinar_id  ) {
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
    if ( WebinarignitionManager::webinarignition_is_auto_webinar( $webinar_data ) ) {
        update_option( 'webinarignition_lead_confirmed_' . $out, true );
        do_action( 'webinarignition_evergreen_lead_added_email', $out, $webinar_id );
    } else {
        update_option( 'webinarignition_lead_confirmed_' . $out, true );
        do_action( 'webinarignition_live_lead_added_email', $out, $webinar_id );
    }
}

add_action(
    'webinarignition_evergreen_lead_added_email',
    'webinarignition_evergreen_lead_added_email_callback',
    10,
    2
);
function webinarignition_evergreen_lead_added_email_callback(  $out, $webinar_id  ) {
    global $wpdb;
    $table_db_name = $wpdb->prefix . 'webinarignition_leads_evergreen';
    $wi_eg_email_cb_lock = 'wi_eg_lead_email_cb_' . (int) $webinar_id . '_' . (int) $out;
    if ( get_transient( $wi_eg_email_cb_lock ) ) {
        return;
    }
    set_transient( $wi_eg_email_cb_lock, 1, 5 * MINUTE_IN_SECONDS );
    update_option( 'webinarignition_lead_confirmed_' . $out, true );
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
    $leadInfo = webinarignition_get_lead_info( $out, $webinar_data, false );
    $instant = $leadInfo->trk8;
    $time_format = $webinar_data->time_format;
    $date_format = ( !empty( $webinar_data->date_format ) ? $webinar_data->date_format : 'l, F j, Y' );
    $hash_ID = $leadInfo->hash_ID;
    $wi_skip_dup_lead_hooks = get_transient( 'wi_eg_skip_dup_lead_hooks_' . (int) $webinar_id . '_' . (int) $out );
    if ( $wi_skip_dup_lead_hooks ) {
        delete_transient( 'wi_eg_skip_dup_lead_hooks_' . (int) $webinar_id . '_' . (int) $out );
    } else {
        do_action(
            'webinarignition_lead_added',
            absint( $webinar_id ),
            $out,
            $leadInfo
        );
        do_action(
            'webinarignition_live_lead_added',
            absint( $webinar_id ),
            $out,
            $leadInfo
        );
        do_action( 'webinarignition_lead_created', $out, $table_db_name );
    }
    // Instant evergreen: `attended` is emitted via `webinarignition_lead_mark_attended` from
    // `webinar-auto-video-inline.js` on `wi_player_play` (autoplay). Firing `lead_status_changed` here
    // duplicates that AJAX path when playback starts in the same second as confirmation.
    if ( !empty( $webinar_data->webinar_lang ) ) {
        $applang = $webinar_data->webinar_lang;
        switch_to_locale( $applang );
        unload_textdomain( 'webinar-ignition' );
        load_textdomain( 'webinar-ignition', WEBINARIGNITION_PATH . 'languages/webinar-ignition-' . $applang . '.mo' );
    }
    $wi_eg_immediate_start = isset( $leadInfo->trk8 ) && 'yes' === (string) $leadInfo->trk8;
    if ( !$wi_eg_immediate_start && !empty( $leadInfo->date_picked_and_live ) && function_exists( 'wi_mail_notif_is_immediate_start' ) ) {
        $wi_eg_stored_tz = ( !empty( $leadInfo->lead_timezone ) ? (string) $leadInfo->lead_timezone : wp_timezone_string() );
        $wi_eg_stored_dt = ( function_exists( 'wi_notif_dst_safe_create' ) ? wi_notif_dst_safe_create( (string) $leadInfo->date_picked_and_live, $wi_eg_stored_tz ) : DateTimeImmutable::createFromFormat( 'Y-m-d H:i', (string) $leadInfo->date_picked_and_live ) );
        if ( $wi_eg_stored_dt instanceof DateTimeImmutable ) {
            $wi_eg_immediate_start = wi_mail_notif_is_immediate_start( $wi_eg_stored_dt, 5, $wi_eg_stored_tz );
        }
    }
    if ( $wi_eg_immediate_start ) {
        $wi_eg_sync_slot = ( function_exists( 'wi_mail_notif_eg_immediate_sync_slot' ) ? wi_mail_notif_eg_immediate_sync_slot( $webinar_data ) : 0 );
        if ( $wi_eg_sync_slot > 0 ) {
            if ( function_exists( 'wi_lead_mail_async_schedule_eg_slot' ) && wi_lead_mail_async_schedule_eg_slot( $wi_eg_sync_slot, (int) $out, (int) $webinar_id ) ) {
                return;
            }
            if ( function_exists( 'wi_mail_notif_send_eg_slot' ) ) {
                wi_mail_notif_send_eg_slot( $wi_eg_sync_slot, (int) $out, (int) $webinar_id );
            }
        }
        return;
    }
    if ( wi_lead_mail_async_schedule_signup( 'evergreen', $out, $webinar_id ) ) {
        return;
    }
    wi_lead_mail_send_evergreen_signup( $out, $webinar_id );
}

/**
 * Verify public registration AJAX nonce (timezone + picker endpoints).
 *
 * Soft by design: the timezone picker and localized date/time endpoints are
 * read-only (no state change). On a full-page-cached registration page the
 * embedded nonce can be stale (12-24h tick); failing hard would break the
 * visitor's localized times for no security benefit. State-changing endpoints
 * (lead submit) keep their strict nonce check. See cache-friendly Reg/Grid plan.
 */
function wi_verify_registrant_ajax_nonce() {
    return true;
}

/**
 * Public fresh-nonce endpoint.
 *
 * Lets a full-page-cached registration / grid page refresh a stale
 * webinarignition_ajax_nonce without a full reload, so the lead-submit endpoints
 * keep their strict CSRF check while still working behind page caches. Public by
 * design (the nonce is also embedded in the page HTML for the same anonymous
 * uid 0 session); lightly rate-limited per IP to avoid abuse.
 */
add_action( 'wp_ajax_nopriv_webinarignition_get_fresh_nonce', 'webinarignition_get_fresh_nonce_callback' );
add_action( 'wp_ajax_webinarignition_get_fresh_nonce', 'webinarignition_get_fresh_nonce_callback' );
function webinarignition_get_fresh_nonce_callback() {
    $ip = ( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown' );
    $key = 'wi_fresh_nonce_rl_' . md5( $ip );
    $hits = (int) get_transient( $key );
    if ( $hits > 60 ) {
        wp_send_json_error( array(
            'message' => 'Rate limited',
        ), 429 );
    }
    set_transient( $key, $hits + 1, MINUTE_IN_SECONDS );
    wp_send_json_success( array(
        'nonce' => wp_create_nonce( 'webinarignition_ajax_nonce' ),
    ) );
}

add_action( 'wp_ajax_nopriv_wi_get_tz_picker_html', 'wi_get_tz_picker_html_callback' );
add_action( 'wp_ajax_wi_get_tz_picker_html', 'wi_get_tz_picker_html_callback' );
function wi_get_tz_picker_html_callback() {
    wi_verify_registrant_ajax_nonce();
    $current_tz = sanitize_text_field( filter_input( INPUT_POST, 'current_tz' ) );
    $locale = sanitize_text_field( filter_input( INPUT_POST, 'locale' ) );
    $webinar_id = absint( filter_input( INPUT_POST, 'webinar_id' ) );
    if ( '' === $locale && $webinar_id ) {
        $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
        if ( $webinar_data && !empty( $webinar_data->webinar_lang ) ) {
            $locale = (string) $webinar_data->webinar_lang;
        }
    }
    if ( !function_exists( 'wp_timezone_choice' ) ) {
        require_once ABSPATH . 'wp-admin/includes/template.php';
    }
    $html = wp_timezone_choice( $current_tz, ( $locale ? $locale : get_locale() ) );
    if ( preg_match( '/<select[^>]*>(.*)<\\/select>/s', $html, $m ) ) {
        $html = $m[1];
    }
    wp_send_json_success( array(
        'html' => $html,
    ) );
}

add_action( 'wp_ajax_nopriv_webinarignition_get_tz_time_date_delayed', 'webinarignition_get_tz_time_date_delayed' );
add_action( 'wp_ajax_webinarignition_get_tz_time_date_delayed', 'webinarignition_get_tz_time_date_delayed' );
function webinarignition_get_tz_time_date_delayed() {
    wi_verify_registrant_ajax_nonce();
    $webinar_id = absint( filter_input( INPUT_POST, 'id' ) );
    $user_timezone = sanitize_text_field( filter_input( INPUT_POST, 'userTimezone' ) );
    $delayed_ts = absint( filter_input( INPUT_POST, 'delayed_ts' ) );
    if ( !$webinar_id || !$delayed_ts ) {
        wp_send_json_error();
    }
    $now = time();
    if ( $delayed_ts < $now - YEAR_IN_SECONDS || $delayed_ts > $now + 60 * DAY_IN_SECONDS ) {
        wp_send_json_error( array(
            'message' => 'Invalid timestamp',
        ), 400 );
    }
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
    if ( !$webinar_data ) {
        wp_send_json_error();
    }
    WebinarignitionManager::webinarignition_set_locale( $webinar_data );
    $display_tz = new DateTimeZone(WiEventSchedule::normalize_tz( $user_timezone ));
    $date_format = WiEventSchedule::wi_resolve_display_format( $webinar_data, 'date' );
    $time_format = WiEventSchedule::wi_resolve_display_format( $webinar_data, 'time' );
    $date = wp_date( $date_format, $delayed_ts, $display_tz );
    $time = wp_date( $time_format, $delayed_ts, $display_tz );
    wp_send_json( array(
        'date' => $date,
        'time' => $time,
    ) );
}

add_action( 'wp_ajax_nopriv_webinarignition_get_tz_time_date', 'webinarignition_webinarignition_get_tz_time_date' );
add_action( 'wp_ajax_webinarignition_get_tz_time_date', 'webinarignition_webinarignition_get_tz_time_date' );
function webinarignition_webinarignition_get_tz_time_date() {
    wi_verify_registrant_ajax_nonce();
    global $wp_locale;
    $webinar_id = sanitize_text_field( filter_input( INPUT_POST, 'id' ) );
    $userTimezone = sanitize_text_field( filter_input( INPUT_POST, 'userTimezone' ) );
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
    WebinarignitionManager::webinarignition_set_locale( $webinar_data );
    // A046: Use kernel to compute timestamp — eliminates createFromFormat multi-attempt drift.
    $wi_dt = ( class_exists( 'WiEventSchedule' ) ? WiEventSchedule::from_campaign_live( $webinar_data ) : null );
    if ( null === $wi_dt ) {
        wp_send_json_error();
        return;
    }
    $display_tz = new DateTimeZone(WiEventSchedule::normalize_tz( $userTimezone ));
    $webinarTimestamp = $wi_dt->getTimestamp();
    $time_format = WiEventSchedule::wi_resolve_display_format( $webinar_data, 'time' );
    $webinarTime = wp_date( $time_format, $webinarTimestamp, $display_tz );
    $date_format = WiEventSchedule::wi_resolve_display_format( $webinar_data, 'date' );
    $date = wp_date( $date_format, $webinarTimestamp, $display_tz );
    $webinar_duration = ( function_exists( 'wi_participant_campaign_duration_minutes' ) ? wi_participant_campaign_duration_minutes( $webinar_data ) : (( !empty( $webinar_data->webinar_start_duration ) ? max( 1, (int) $webinar_data->webinar_start_duration ) : 60 )) );
    $webinar_duration = esc_html( webinarignition_format_participant_duration_display( $webinar_duration ) );
    $payload = array(
        'date'     => $date,
        'time'     => $webinarTime,
        'duration' => $webinar_duration,
    );
    wp_send_json( $payload );
}

add_action( 'wp_ajax_nopriv_webinarignition_participant_grid_status', 'webinarignition_participant_grid_status_callback' );
add_action( 'wp_ajax_webinarignition_participant_grid_status', 'webinarignition_participant_grid_status_callback' );
function webinarignition_participant_grid_status_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( array(
            'message' => 'Invalid security token',
        ), 403 );
    }
    $raw_ids = ( isset( $_POST['webinar_ids'] ) ? wp_unslash( $_POST['webinar_ids'] ) : array() );
    if ( !is_array( $raw_ids ) ) {
        $raw_ids = array($raw_ids);
    }
    $webinar_ids = array();
    foreach ( $raw_ids as $wid ) {
        $wid = absint( $wid );
        if ( $wid > 0 ) {
            $webinar_ids[] = $wid;
        }
    }
    $webinar_ids = array_slice( array_unique( $webinar_ids ), 0, 20 );
    if ( empty( $webinar_ids ) ) {
        wp_send_json_success( array(
            'identity' => null,
            'webinars' => array(),
        ) );
    }
    $identity = ( function_exists( 'wi_participant_identity_get' ) ? wi_participant_identity_get( null ) : null );
    $webinars = array();
    foreach ( $webinar_ids as $webinar_id ) {
        $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
        if ( empty( $webinar_data ) ) {
            continue;
        }
        $registered_user = ( function_exists( 'wi_participant_lead_for_webinar' ) ? wi_participant_lead_for_webinar( $webinar_data ) : null );
        $registered = !empty( $registered_user );
        $lid_hash = '';
        if ( $registered && is_object( $registered_user ) ) {
            if ( !empty( $registered_user->hash_ID ) ) {
                $lid_hash = (string) $registered_user->hash_ID;
            } elseif ( !empty( $registered_user->ID ) && function_exists( 'wi_is_lead_id_protected' ) && wi_is_lead_id_protected() ) {
                $lid_hash = (string) $registered_user->ID;
            }
        }
        $join_url = '';
        $register_url = ( function_exists( 'wi_participant_grid_register_url' ) ? wi_participant_grid_register_url( $webinar_data, $identity ) : '' );
        if ( $registered && !empty( $webinar_data->webinar_permalink ) && '' !== $lid_hash ) {
            $join_url = add_query_arg( array(
                'live'    => '',
                'webinar' => '',
                'lid'     => $lid_hash,
            ), $webinar_data->webinar_permalink );
        }
        $webinars[(string) $webinar_id] = array(
            'registered'   => $registered,
            'lid_hash'     => $lid_hash,
            'register_url' => $register_url,
            'join_url'     => $join_url,
        );
    }
    wp_send_json_success( array(
        'identity' => $identity,
        'webinars' => $webinars,
    ) );
}

add_action( 'wp_ajax_nopriv_webinarignition_get_wig_date', 'webinarignition_webinarignition_get_wig_date' );
add_action( 'wp_ajax_webinarignition_get_wig_date', 'webinarignition_webinarignition_get_wig_date' );
function webinarignition_webinarignition_get_wig_date() {
    global $wp_locale;
    $webinar_id = sanitize_text_field( filter_input( INPUT_POST, 'id' ) );
    $userTimezone = sanitize_text_field( filter_input( INPUT_POST, 'userTimezone' ) );
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
    $applang = $webinar_data->webinar_lang;
    if ( $applang ) {
        switch_to_locale( $applang );
        unload_textdomain( 'webinar-ignition' );
        load_textdomain( 'webinar-ignition', WEBINARIGNITION_PATH . 'languages/webinar-ignition-' . $applang . '.mo' );
    }
    // A046: Use kernel — eliminates createFromFormat multi-attempt drift.
    $wi_dt2 = ( class_exists( 'WiEventSchedule' ) ? WiEventSchedule::from_campaign_live( $webinar_data ) : null );
    if ( null === $wi_dt2 ) {
        wp_send_json_error();
        die;
    }
    $display_tz2 = new DateTimeZone(WiEventSchedule::normalize_tz( $userTimezone ));
    $webinarTimestamp = $wi_dt2->getTimestamp();
    $time_format = ( !empty( $webinar_data->time_format ) ? $webinar_data->time_format : get_option( 'time_format', 'H:i' ) );
    if ( in_array( $time_format, array('i', '24hour', '12hour'), true ) ) {
        $time_format = get_option( 'time_format', 'H:i' );
    }
    $webinarTime = wp_date( $time_format, $webinarTimestamp, $display_tz2 );
    $date_format = ( !empty( $webinar_data->date_format ) ? $webinar_data->date_format : (( webinarignition_is_auto( $webinar_data ) ? 'l, F j, Y' : get_option( 'date_format' ) )) );
    $date = wp_date( $date_format, $webinarTimestamp, $display_tz2 );
    $webinar_duration2 = ( function_exists( 'wi_participant_campaign_duration_minutes' ) ? wi_participant_campaign_duration_minutes( $webinar_data ) : (( !empty( $webinar_data->webinar_start_duration ) ? max( 1, (int) $webinar_data->webinar_start_duration ) : 60 )) );
    $webinar_duration = esc_html( webinarignition_format_participant_duration_display( $webinar_duration2 ) );
    wp_send_json( array(
        'date'     => $date,
        'time'     => $webinarTime,
        'duration' => $webinar_duration,
    ) );
}

add_action( 'wp_ajax_nopriv_webinarignition_get_tz_time_date_fixed', 'webinarignition_webinarignition_get_tz_time_date_fixed' );
add_action( 'wp_ajax_webinarignition_get_tz_time_date_fixed', 'webinarignition_webinarignition_get_tz_time_date_fixed' );
function webinarignition_webinarignition_get_tz_time_date_fixed() {
    wi_verify_registrant_ajax_nonce();
    global $wp_locale;
    $webinar_id = sanitize_text_field( filter_input( INPUT_POST, 'id' ) );
    $userTimezone = sanitize_text_field( filter_input( INPUT_POST, 'userTimezone' ) );
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
    WebinarignitionManager::webinarignition_set_locale( $webinar_data );
    $wi_user_tz = ( class_exists( 'WiEventSchedule' ) ? WiEventSchedule::normalize_tz( (string) $userTimezone ) : (string) $userTimezone );
    $wi_dt2 = ( class_exists( 'WiEventSchedule' ) ? WiEventSchedule::parse_fixed_evergreen_submit( $webinar_data ) : null );
    if ( !$wi_dt2 instanceof DateTimeImmutable ) {
        wp_send_json_error();
    }
    $display_tz = new DateTimeZone($wi_user_tz);
    $wi_ts = $wi_dt2->setTimezone( $display_tz )->getTimestamp();
    $date_format = WiEventSchedule::wi_resolve_display_format( $webinar_data, 'date' );
    $time_format = WiEventSchedule::wi_resolve_display_format( $webinar_data, 'time' );
    $date = wp_date( $date_format, $wi_ts, $display_tz );
    $webinarTime = wp_date( $time_format, $wi_ts, $display_tz );
    wp_send_json( array(
        'date' => $date,
        'time' => $webinarTime,
    ) );
}

if ( !function_exists( 'wi_add_lead_auto_reg_core' ) ) {
    function wi_add_lead_auto_reg_core(  array $post_input  ) {
        if ( empty( $post_input['email'] ) || empty( $post_input['id'] ) ) {
            return array(
                'success' => 0,
                'message' => __( 'Error', 'webinar-ignition' ) . ': ' . __( 'Cheating, huh!!!.1', 'webinar-ignition' ),
            );
        }
        $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $post_input['id'] );
        if ( !isset( $webinar_data->webinar_status ) || 'draft' === $webinar_data->webinar_status ) {
            return array(
                'success' => 0,
                'message' => __( 'Webinar is not published.', 'webinar-ignition' ),
            );
        }
        $applang = $webinar_data->webinar_lang;
        if ( $applang ) {
            switch_to_locale( $applang );
            unload_textdomain( 'webinar-ignition' );
            load_textdomain( 'webinar-ignition', WEBINARIGNITION_PATH . 'languages/webinar-ignition-' . $applang . '.mo' );
        }
        if ( !empty( $webinar_data->time_format ) && ('12hour' === $webinar_data->time_format || '24hour' === $webinar_data->time_format) ) {
            $webinar_data->time_format = get_option( 'time_format', 'H:i' );
        }
        $time_format = $webinar_data->time_format;
        $date_format = ( !empty( $webinar_data->date_format ) ? $webinar_data->date_format : 'l, F j, Y' );
        $is_lead_protected = wi_is_lead_id_protected();
        global $wpdb;
        $table_db_name = $wpdb->prefix . (( WebinarignitionManager::webinarignition_is_auto_webinar( $webinar_data ) ? 'webinarignition_leads_evergreen' : 'webinarignition_leads' ));
        // Check if lead with such email exists in database
        $email = sanitize_email( $post_input['email'] );
        $app_id = intval( $post_input['id'] );
        if ( $is_lead_protected ) {
            // Prepare and execute the query for protected leads
            $lead = $wpdb->get_row( $wpdb->prepare( "SELECT hash_ID AS ID FROM {$table_db_name} WHERE email = %s AND app_id = %d", $email, $app_id ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        } else {
            // Prepare and execute the query for non-protected leads
            $lead = $wpdb->get_row( $wpdb->prepare( "SELECT ID FROM {$table_db_name} WHERE email = %s AND app_id = %d", $email, $app_id ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
        if ( $lead ) {
            $is_unsubscribed_to_all = update_option( 'lead_data_restricted_mails' . $email, false );
            $webinar_restricted_emails = get_option( 'webinar_data_restricted_mails' . $app_id, array() );
            if ( in_array( $email, $webinar_restricted_emails ) ) {
                $key = array_search( $email, $webinar_restricted_emails );
                if ( $key !== false ) {
                    unset($webinar_restricted_emails[$key]);
                }
                update_option( 'webinar_data_restricted_mails' . $app_id, $webinar_restricted_emails );
            }
            $wpdb->delete( $table_db_name, [
                'email'  => $email,
                'app_id' => $app_id,
            ], ['%s', '%d'] );
            $lead = NULL;
        }
        // If the lead exists, return success response
        if ( $lead ) {
            $response = array(
                'success' => 1,
                'lid'     => $lead->ID,
            );
            echo wp_json_encode( $response );
            wp_die();
        }
        // Sanitize input values
        $name = sanitize_text_field( $post_input['name'] );
        $source = ( !empty( $post_input['source'] ) ? sanitize_text_field( $post_input['source'] ) : 'Optin' );
        $ip = sanitize_text_field( $post_input['ip'] );
        // Convert date to MySQL datetime format
        $created = gmdate( 'Y-m-d H:i:s' );
        // Live auto/1-click: use campaign webinar timezone for TY/mails (browser Intl zone is not the event wall clock).
        $wi_auto_reg_lead_tz = $post_input['usertimezone'];
        if ( !WebinarignitionManager::webinarignition_is_auto_webinar( $webinar_data ) && !empty( $webinar_data->webinar_timezone ) && class_exists( 'WiEventSchedule' ) ) {
            $wi_auto_reg_lead_tz = WiEventSchedule::normalize_tz( $webinar_data->webinar_timezone );
        }
        $data = array(
            'app_id'              => $app_id,
            'name'                => $name,
            'email'               => $email,
            'trk1'                => $source,
            'trk3'                => $ip,
            'lead_browser_and_os' => $wi_auto_reg_lead_tz,
            'event'               => 'No',
            'replay'              => 'No',
            'created'             => $created,
        );
        $format = array(
            '%d',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s'
        );
        // Correct usage of wpdb->insert
        $db_lead_created = $wpdb->insert( $table_db_name, $data, $format );
        // Get the ID of the inserted row
        $out = $wpdb->insert_id;
        $hash_ID = sha1( $post_input['id'] . $post_input['email'] . $out );
        $wpdb->query( $wpdb->prepare( "UPDATE {$table_db_name} SET hash_ID = %s WHERE ID = %d", $hash_ID, $out ) );
        if ( $is_lead_protected ) {
            $ics_lid = $hash_ID;
        } else {
            $ics_lid = $out;
        }
        $lead_meta = array();
        $applang = $webinar_data->webinar_lang;
        foreach ( $post_input as $field_name => $field ) {
            $field_value = '';
            $field_label = '';
            if ( $field_name == 'name' ) {
                $field_name = 'optName';
                $field_value = $field;
                $field_label = WebinarignitionManager::webinarignition_ar_field_translated_name( 'optName', $applang );
            } elseif ( $field_name == 'lname' ) {
                $field_name = 'optLName';
                $field_value = $field;
                $field_label = WebinarignitionManager::webinarignition_ar_field_translated_name( 'optLName', $applang );
            } elseif ( $field_name == 'salutation' ) {
                $field_name = 'optSalutation';
                $field_value = $field;
                $field_label = $field_name;
            } elseif ( $field_name == 'reason' ) {
                $field_name = 'optReason';
                $field_value = $field;
                $field_label = 'Reason';
            } elseif ( $field_name == 'email' ) {
                $field_name = 'optEmail';
                $field_value = $field;
                $field_label = WebinarignitionManager::webinarignition_ar_field_translated_name( 'optEmail', $applang );
            } elseif ( $field_name == 'usertimezone' ) {
                $field_name = 'webinar_timezone';
                $field_value = $wi_auto_reg_lead_tz;
                $field_label = $field_name;
            }
            if ( $field_value == '' ) {
                continue;
            }
            $lead_meta[$field_name] = array(
                'label' => $field_label,
                'value' => $field_value,
            );
        }
        $salutation = ( isset( $post_input['salutation'] ) ? sanitize_text_field( $post_input['salutation'] ) : '' );
        $first_name = ( isset( $post_input['name'] ) ? sanitize_text_field( $post_input['name'] ) : '' );
        $last_name = ( isset( $post_input['lname'] ) ? sanitize_text_field( $post_input['lname'] ) : '' );
        $field_value = trim( implode( ' ', array_filter( [$salutation, $first_name, $last_name] ) ) );
        $field_label = 'full_name';
        $lead_meta['full_name'] = array(
            'label' => $field_label,
            'value' => $field_value,
        );
        if ( !empty( $post_input['usertimezone'] ) && class_exists( 'WiEventSchedule' ) ) {
            $lead_meta['wi_lead_device_tz'] = array(
                'label' => 'wi_lead_device_tz',
                'value' => WiEventSchedule::normalize_tz( $post_input['usertimezone'] ),
            );
        }
        $webinar_type = $post_input['webinar_type'];
        /**
         * Action Hook: webinarignition_lead_added
         *
         * @param int $webinar_id Webinar ID for which the lead was added
         * @param int $lead_id Lead ID which was added
         * @param array $lead_metadata Associated lead metadata
         */
        $webhook_lead_data = array();
        foreach ( $lead_meta as $lead_meta_key => $lead_meta_value ) {
            if ( is_array( $lead_meta_value ) ) {
                $webhook_lead_data[$lead_meta_key] = $lead_meta_value['value'];
            }
        }
        if ( !empty( $lead_meta ) ) {
            $lead_meta = WebinarignitionLeadsManager::webinarignition_fix_opt_name( $lead_meta );
            WebinarignitionLeadsManager::webinarignition_update_lead_meta(
                $out,
                'wiRegForm',
                serialize( $lead_meta ),
                $webinar_type
            );
            WebinarignitionLeadsManager::webinarignition_update_lead_meta(
                $out,
                'wiRegForm_' . $post_input['id'],
                serialize( $lead_meta ),
                $webinar_type
            );
        }
        $lead_details_string = "Name: {$post_input['name']}\nEmail: {$post_input['email']}\n";
        WebinarIgnition_Logs::add( __( 'New Lead Added', 'webinar-ignition' ) . "\n{$lead_details_string}\n\n" . __( 'Firing registration email', 'webinar-ignition' ), $post_input['id'], WebinarIgnition_Logs::LIVE_EMAIL );
        if ( class_exists( 'Wp2leadsItmWebinarignitionRedirection' ) ) {
            $webinar_to_map = get_option( 'wp2leads_itm_webinarignition_webinar_to_map', array() );
            if ( empty( $webinar_to_map[$post_input['id']] ) ) {
                do_action( 'webinarignition_live_lead_added_email', $out, $post_input['id'] );
            }
        } else {
            // Class doesn't exist, handle gracefully
            do_action( 'webinarignition_live_lead_added_email', $out, $post_input['id'] );
        }
        if ( wi_registration_notice_can_send( $webinar_data ) ) {
            wi_lead_mail_dispatch_admin_registration_notice( 'live', $out, $post_input['id'] );
        }
        if ( !empty( $webinar_data->webinar_lang ) ) {
            restore_previous_locale();
        }
        if ( function_exists( 'wi_participant_session_issue_from_lead' ) ) {
            wi_participant_session_issue_from_lead(
                $app_id,
                $out,
                $email,
                $name
            );
        }
        if ( $is_lead_protected ) {
            $response = array(
                'success' => 1,
                'lid'     => $hash_ID,
            );
        } else {
            $response = array(
                'success' => 1,
                'lid'     => $out,
            );
        }
        return $response;
    }

}
// ADD NEW LEAD
add_action( 'wp_ajax_nopriv_webinarignition_add_lead_auto_reg', 'webinarignition_add_lead_auto_reg_callback' );
add_action( 'wp_ajax_webinarignition_add_lead_auto_reg', 'webinarignition_add_lead_auto_reg_callback' );
function webinarignition_add_lead_auto_reg_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    $post_input = array();
    $post_input['name'] = sanitize_text_field( filter_input( INPUT_POST, 'name' ) );
    $post_input['lname'] = sanitize_text_field( filter_input( INPUT_POST, 'lname' ) );
    $post_input['salutation'] = sanitize_text_field( filter_input( INPUT_POST, 'salutation' ) );
    $post_input['reason'] = sanitize_text_field( filter_input( INPUT_POST, 'reason' ) );
    $post_input['firstName'] = ( filter_input( INPUT_POST, 'firstName' ) != '' ? sanitize_text_field( filter_input( INPUT_POST, 'firstName' ) ) : sanitize_text_field( filter_input( INPUT_POST, 'name' ) ) );
    $post_input['webinar_type'] = sanitize_text_field( filter_input( INPUT_POST, 'weibnar_type' ) );
    $post_input['email'] = ( isset( $_POST['email'] ) ? sanitize_email( filter_input( INPUT_POST, 'email', FILTER_SANITIZE_EMAIL ) ) : '' );
    $post_input['phone'] = sanitize_text_field( filter_input( INPUT_POST, 'phone' ) );
    $post_input['id'] = sanitize_text_field( filter_input( INPUT_POST, 'id' ) );
    $post_input['source'] = ( isset( $_POST['source'] ) ? sanitize_text_field( filter_input( INPUT_POST, 'source' ) ) : '' );
    $post_input['usertimezone'] = ( isset( $_POST['userTimezone'] ) ? sanitize_text_field( filter_input( INPUT_POST, 'userTimezone' ) ) : '' );
    $post_input['gdpr_data'] = sanitize_text_field( filter_input( INPUT_POST, 'gdpr_data', FILTER_UNSAFE_RAW ) );
    $post_input['optGDPR_PP'] = sanitize_text_field( filter_input( INPUT_POST, 'optGDPR_PP', FILTER_UNSAFE_RAW ) );
    $post_input['ip'] = sanitize_text_field( filter_input( INPUT_POST, 'ip' ) );
    if ( empty( $post_input['gdpr_data'] ) ) {
        $pp_raw = strtolower( trim( (string) $post_input['optGDPR_PP'] ) );
        if ( in_array( $pp_raw, array(
            'yes',
            '1',
            'on',
            'true'
        ), true ) ) {
            $tz_for_audit = ( !empty( $post_input['usertimezone'] ) ? (string) $post_input['usertimezone'] : '' );
            $post_input['gdpr_data'] = sanitize_text_field( 'privacy_policy=yes; tz=' . $tz_for_audit . '; ts=' . gmdate( 'c' ) );
        }
    }
    $result = wi_add_lead_auto_reg_core( $post_input );
    if ( empty( $result['success'] ) ) {
        WebinarignitionAjax::error_response( array(
            'message' => ( isset( $result['message'] ) ? $result['message'] : __( 'Error', 'webinar-ignition' ) ),
        ) );
    }
    echo wp_json_encode( $result );
    wp_die();
}

/**
 * TODO: This function might not be in used, need to check further before removing it.
 *
 * @param int    $ID The lead id.
 * @param string $name The lead name.
 * @param string $email The lead email.
 * @param string $IP The lead ip address.
 */
function webinarignition_add_lead_fb(
    $ID,
    $name,
    $email,
    $IP
) {
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
    $applang = $webinar_data->webinar_lang;
    if ( $applang ) {
        switch_to_locale( $applang );
        unload_textdomain( 'webinar-ignition' );
        load_textdomain( 'webinar-ignition', WEBINARIGNITION_PATH . 'languages/webinar-ignition-' . $applang . '.mo' );
    }
    global $wpdb;
    $table_db_name = $wpdb->prefix . 'webinarignition_leads';
    $ID = sanitize_text_field( $ID );
    $name = sanitize_text_field( $name );
    $email = sanitize_email( $email );
    $wpdb->prepare(
        "INSERT INTO {$table_db_name}\n\t\t(app_id, name, email, trk1, trk3, created)\n\t\tVALUES (%s, %s, %s, %s, %s, %s)",
        $ID,
        $name,
        $email,
        'FB',
        $IP,
        gmdate( 'F j, Y' )
    );
    $wpdb->query( $wpdb->prepare );
    $get_lead_id = $wpdb->insert_id;
    $hash_ID = sha1( $ID . $email . $get_lead_id );
    $wpdb->prepare( "UPDATE {$table_db_name} SET hash_ID = %s WHERE ID = %d", $hash_ID, $get_lead_id );
    $wpdb->query( $wpdb->prepare );
    echo esc_attr( $get_lead_id );
    $lead_details_string = "Name: {$name}\nEmail: {$email}\n";
    WebinarIgnition_Logs::add( __( 'New Lead Added', 'webinar-ignition' ) . "\n{$lead_details_string}\n\n" . __( 'Firing registration email', 'webinar-ignition' ), $ID, WebinarIgnition_Logs::LIVE_EMAIL );
    if ( !empty( $webinar_data->time_format ) && ('12hour' === $webinar_data->time_format || '24hour' === $webinar_data->time_format) ) {
        $webinar_data->time_format = get_option( 'time_format', 'H:i' );
    }
    $time_format = $webinar_data->time_format;
    $date_format = ( !empty( $webinar_data->date_format ) ? $webinar_data->date_format : (( webinarignition_is_auto( $webinar_data ) ? 'l, F j, Y' : get_option( 'date_format' ) )) );
    $emailBody = $webinar_data->email_signup_body;
    // NB: date format for Live webinars always saved in DB as m-d-Y
    $translated_date = webinarignition_get_translated_date( $webinar_data->webinar_date, 'm-d-Y', $date_format );
    $timeonly = true;
    // Replace
    $emailBody = str_replace( '{DATE}', $translated_date . ' ' . webinarignition_get_time_tz(
        $webinar_data->webinar_start_time,
        $time_format,
        $webinar_data->webinar_timezone,
        false,
        $timeonly
    ), $emailBody );
    $emailBody = WebinarignitionManager::webinarignition_replace_email_body_placeholders( $webinar_data, $get_lead_id, $emailBody );
    $wi_fb_date_plain = trim( wp_strip_all_tags( $translated_date . ' ' . webinarignition_get_time_tz(
        $webinar_data->webinar_start_time,
        $time_format,
        $webinar_data->webinar_timezone,
        false,
        $timeonly
    ) ) );
    $email_signup_sbj = WebinarignitionManager::webinarignition_replace_email_field_placeholders(
        $webinar_data,
        $get_lead_id,
        $webinar_data->email_signup_sbj,
        array(
            'date_plain' => $wi_fb_date_plain,
        )
    );
    $headers = wi_mail_default_headers();
    try {
        if ( !wp_mail(
            $email,
            $email_signup_sbj,
            $emailBody,
            $headers
        ) ) {
            WebinarIgnition_Logs::add( __( 'Registration email could not be sent to', 'webinar-ignition' ) . " {$email}", $ID, WebinarIgnition_Logs::LIVE_EMAIL );
            exit;
        } else {
            WebinarIgnition_Logs::add( __( 'Registration email has been sent.', 'webinar-ignition' ), $ID, WebinarIgnition_Logs::LIVE_EMAIL );
        }
    } catch ( Exception $e ) {
        WebinarIgnition_Logs::add( __( 'Registration email could not be sent to', 'webinar-ignition' ) . " {$email}", $ID, WebinarIgnition_Logs::LIVE_EMAIL );
        exit;
    }
    if ( wi_registration_notice_can_send( $webinar_data ) ) {
        $subj = __( 'New Registration For Webinar', 'webinar-ignition' ) . ' ' . $webinar_data->webinarURLName2;
        $emailBody = $name . ' ' . __( 'has just registered for your webinar', 'webinar-ignition' ) . ' ' . $webinar_data->webinarURLName2;
        try {
            wp_mail(
                wi_registration_notice_recipients_string( $webinar_data, true ),
                $subj,
                $emailBody,
                $headers
            );
        } catch ( Exception $e ) {
            echo esc_attr( $e->getMessage() );
        }
    }
    if ( !empty( $webinar_data->webinar_lang ) ) {
        restore_previous_locale();
    }
}

function webinarignition_get_fb_id(  $ID, $email  ) {
    // Get ID for the FB Lead
    global $wpdb;
    $table_db_name = $wpdb->prefix . 'webinarignition_leads';
    $findstat = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_db_name} WHERE app_id = %s AND email = %s", $ID, $email ), OBJECT );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    return $findstat->ID;
}

// Track View - LANDING PAGE
add_action( 'wp_ajax_nopriv_webinarignition_track_lp_view', 'webinarignition_track_lp_view_callback' );
add_action( 'wp_ajax_webinarignition_track_lp_view', 'webinarignition_track_lp_view_callback' );
function webinarignition_track_lp_view_callback() {
    // Read-mostly view counter — tolerant of a stale nonce so it keeps counting on
    // full-page-cached registration pages (no sensitive state change). See cache plan.
    $ID = sanitize_text_field( filter_input( INPUT_POST, 'id' ) );
    global $wpdb;
    $table_db_name = $wpdb->prefix . 'webinarignition';
    // Sanitize input value
    $ID = intval( $ID );
    // Prepare and execute the query
    $findstat = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_db_name} WHERE id = %d", $ID ), OBJECT );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    // Prepare the update query
    $wpdb->query( $wpdb->prepare( "UPDATE {$table_db_name} SET total_views = total_views + 1 WHERE id = %d", $ID ) );
}

// ADD NEW QUESTION
add_action( 'wp_ajax_nopriv_webinarignition_submit_question', 'webinarignition_submit_question_callback' );
add_action( 'wp_ajax_webinarignition_submit_question', 'webinarignition_submit_question_callback' );
function webinarignition_submit_question_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    $post_input = array(
        'name'              => sanitize_text_field( filter_input( INPUT_POST, 'name' ) ),
        'email'             => ( isset( $_POST['email'] ) ? sanitize_email( filter_input( INPUT_POST, 'email', FILTER_SANITIZE_EMAIL ) ) : '' ),
        'id'                => absint( filter_input( INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT ) ),
        'question'          => sanitize_text_field( filter_input( INPUT_POST, 'question' ) ),
        'lead'              => sanitize_text_field( filter_input( INPUT_POST, 'lead' ) ),
        'webinar_type'      => sanitize_text_field( filter_input( INPUT_POST, 'webinar_type' ) ),
        'webinarTime'       => sanitize_text_field( filter_input( INPUT_POST, 'webinarTime' ) ),
        'is_first_question' => wp_validate_boolean( filter_input( INPUT_POST, 'is_first_question' ) ),
    );
    $timezone_string = get_option( 'timezone_string' );
    $created = gmdate( 'Y-m-d h:i:sa' );
    $post_input['name'] = ( isset( $post_input['name'] ) ? sanitize_text_field( $post_input['name'] ) : null );
    $post_input['email'] = ( isset( $post_input['email'] ) ? sanitize_email( $post_input['email'] ) : null );
    $post_input['id'] = ( isset( $post_input['id'] ) ? sanitize_text_field( $post_input['id'] ) : null );
    $post_input['question'] = ( isset( $post_input['question'] ) ? sanitize_text_field( $post_input['question'] ) : null );
    $post_input['lead'] = ( isset( $post_input['lead'] ) ? sanitize_text_field( $post_input['lead'] ) : null );
    $post_input['webinar_type'] = ( isset( $post_input['webinar_type'] ) ? sanitize_text_field( $post_input['webinar_type'] ) : null );
    $post_input['webinarTime'] = ( isset( $post_input['webinarTime'] ) ? sanitize_text_field( $post_input['webinarTime'] ) : null );
    $post_input['is_first_question'] = wp_validate_boolean( $post_input['is_first_question'] );
    $webinar_data_for_name = WebinarignitionManager::webinarignition_get_webinar_data( absint( $post_input['id'] ) );
    if ( function_exists( 'wi_lead_regform_display_name' ) && !empty( $webinar_data_for_name ) ) {
        $wi_submitter_name = '';
        $wi_lead_row = null;
        $wi_post_lead = ( !empty( $post_input['lead'] ) ? (string) $post_input['lead'] : '' );
        if ( '' !== $wi_post_lead && function_exists( 'wi_resolve_participant_lead' ) ) {
            $wi_lead_row = wi_resolve_participant_lead( $wi_post_lead, $webinar_data_for_name, true );
        } elseif ( '' !== $wi_post_lead && function_exists( 'webinarignition_get_lead_info' ) ) {
            $wi_lead_row = webinarignition_get_lead_info( $wi_post_lead, $webinar_data_for_name, false );
        }
        if ( is_object( $wi_lead_row ) ) {
            $wi_submitter_name = wi_lead_regform_display_name( $wi_lead_row, $webinar_data_for_name );
        }
        if ( '' === $wi_submitter_name && function_exists( 'wi_console_question_attendee_display_name' ) ) {
            $wi_q_hash = '';
            if ( function_exists( 'wi_qa_lid_hash_is_valid' ) && wi_qa_lid_hash_is_valid( $wi_post_lead ) ) {
                $wi_q_hash = strtolower( trim( $wi_post_lead ) );
            } elseif ( is_object( $wi_lead_row ) && !empty( $wi_lead_row->hash_ID ) ) {
                $wi_q_hash = strtolower( trim( (string) $wi_lead_row->hash_ID ) );
            }
            $wi_q_stub = (object) array(
                'name'   => $post_input['name'],
                'email'  => $post_input['email'],
                'app_id' => absint( $post_input['id'] ),
                'attr1'  => $wi_q_hash,
            );
            $wi_submitter_name = wi_console_question_attendee_display_name( $wi_q_stub, $webinar_data_for_name );
        }
        if ( '' !== $wi_submitter_name ) {
            $post_input['name'] = $wi_submitter_name;
        }
    }
    $data = array(
        'app_id'      => $post_input['id'],
        'name'        => $post_input['name'],
        'email'       => $post_input['email'],
        'question'    => $post_input['question'],
        'type'        => 'question',
        'status'      => 'live',
        'created'     => current_time( 'mysql' ),
        'webinarTime' => $post_input['webinarTime'],
    );
    if ( !empty( $post_input['lead'] ) && function_exists( 'wi_qa_lid_hash_is_valid' ) && wi_qa_lid_hash_is_valid( $post_input['lead'] ) ) {
        $data['attr1'] = strtolower( trim( (string) $post_input['lead'] ) );
    }
    $id = WebinarignitionQA::webinarignition_create_question( $data );
    $data['webinar_type'] = $post_input['webinar_type'];
    $data['is_first_question'] = $post_input['is_first_question'];
    do_action( 'webinarignition_question_asked', $data );
    wp_send_json( $id );
}

add_action( 'webinarignition_question_asked', 'webinarignition_send_after_question_live_support_request' );
function webinarignition_send_after_question_live_support_request(  $supportData  ) {
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $supportData['app_id'] );
    $applang = $webinar_data->webinar_lang;
    if ( $applang ) {
        switch_to_locale( $applang );
        unload_textdomain( 'webinar-ignition' );
        load_textdomain( 'webinar-ignition', WEBINARIGNITION_PATH . 'languages/webinar-ignition-' . $applang . '.mo' );
    }
    if ( webinarignition_is_auto( $webinar_data ) || !WebinarignitionPowerups::webinarignition_is_multiple_support_enabled( $webinar_data ) ) {
        return;
    }
    $send_question_notification = false;
    if ( isset( $webinar_data->enable_first_question_notification ) && 'yes' === $webinar_data->enable_first_question_notification && 'no' === $webinar_data->first_question_notification_sent ) {
        $send_question_notification = true;
    }
    if ( $send_question_notification && isset( $webinar_data->support_staff_count ) && !empty( $webinar_data->support_staff_count ) ) {
        for ($x = 1; $x <= $webinar_data->support_staff_count; $x++) {
            $member_email = 'member_email_' . $x;
            if ( property_exists( $webinar_data, $member_email ) ) {
                $qstn_notification_email_body = $webinar_data->qstn_notification_email_body;
                $emailSubj = $webinar_data->qstn_notification_email_sbj;
                $member = get_user_by( 'email', $webinar_data->{'member_email_' . $x} );
                if ( is_object( $member ) ) {
                    $email_data = new stdClass();
                    $_wi_support_token = get_user_meta( $member->ID, '_wi_support_token', true );
                    $support_link = $webinar_data->webinar_permalink . '?console&_wi_support_token=' . $_wi_support_token . '#/questions';
                    $replacement = array(
                        $member->first_name,
                        $supportData['name'],
                        $webinar_data->webinarURLName2,
                        $support_link
                    );
                    $replace = array(
                        '{support}',
                        '{attendee}',
                        '{webinarTitle}',
                        '{link}'
                    );
                    $email_data->bodyContent = str_replace( $replace, $replacement, $qstn_notification_email_body );
                    $email_data->footerContent = ( !empty( $webinar_data->show_or_hide_local_qstn_answer_email_footer ) && 'show' === $webinar_data->show_or_hide_local_qstn_answer_email_footer ? $webinar_data->qstn_answer_email_footer : '' );
                    $email_data->email_subject = __( 'Questions From Your Webinar', 'webinar-ignition' );
                    $email_data->emailheading = __( 'Questions From Your Webinar', 'webinar-ignition' );
                    $email_data->emailpreview = __( 'Questions From Your Webinar', 'webinar-ignition' );
                    $email = new WI_Emails();
                    $emailBody = $email->webinarignition_build_email( $email_data );
                    $headers = wi_mail_default_headers();
                    try {
                        if ( !wp_mail(
                            $member->user_email,
                            $emailSubj,
                            $emailBody,
                            $headers
                        ) ) {
                            WebinarIgnition_Logs::add( __( 'Support request email could not be sent to', 'webinar-ignition' ) . " {$member->email}", WebinarIgnition_Logs::LIVE_EMAIL );
                        } elseif ( property_exists( $webinar_data, 'first_question_notification_sent' ) && 'no' === $webinar_data->first_question_notification_sent ) {
                            $webinar_data->first_question_notification_sent = 'yes';
                            update_option( 'webinarignition_campaign_' . $supportData['app_id'], $webinar_data );
                            WebinarIgnition_Logs::add( __( 'Support request has been sent.', 'webinar-ignition' ), $supportData['app_id'], WebinarIgnition_Logs::LIVE_EMAIL );
                        }
                    } catch ( Exception $e ) {
                        WebinarIgnition_Logs::add( __( 'Support request email could not be sent to', 'webinar-ignition' ) . " {$member->user_email}", WebinarIgnition_Logs::LIVE_EMAIL );
                    }
                }
                //end if
            }
            //end if
        }
        //end for
    }
    //end if
    if ( $send_question_notification && isset( $webinar_data->send_host_questions_notifications ) && 'yes' === $webinar_data->send_host_questions_notifications && isset( $webinar_data->host_questions_notifications_email ) ) {
        if ( filter_var( $webinar_data->host_questions_notifications_email, FILTER_VALIDATE_EMAIL ) ) {
            $qstn_notification_email_body = $webinar_data->qstn_notification_email_body;
            $emailSubj = $webinar_data->qstn_notification_email_sbj;
            $support_link = $webinar_data->webinar_permalink . '/?console#/questions';
            $replacement = array(
                $webinar_data->webinar_host,
                $supportData['name'],
                $webinar_data->webinarURLName2,
                $support_link
            );
            $replace = array(
                '{support}',
                '{attendee}',
                '{webinarTitle}',
                '{link}'
            );
            $email_data = new stdClass();
            $email_data->bodyContent = str_replace( $replace, $replacement, $qstn_notification_email_body );
            $email_data->footerContent = ( !empty( $webinar_data->show_or_hide_local_qstn_answer_email_footer ) && 'show' === $webinar_data->show_or_hide_local_qstn_answer_email_footer ? $webinar_data->qstn_answer_email_footer : '' );
            $email_data->email_subject = __( 'Questions From Your Webinar', 'webinar-ignition' );
            $email_data->emailheading = __( 'Questions From Your Webinar', 'webinar-ignition' );
            $email_data->emailpreview = __( 'Questions From Your Webinar', 'webinar-ignition' );
            $wi_emails = new WI_Emails();
            $emailBody = $wi_emails->webinarignition_build_email( $email_data );
            $headers = wi_mail_default_headers();
            try {
                if ( !wp_mail(
                    $webinar_data->host_questions_notifications_email,
                    $emailSubj,
                    $emailBody,
                    $headers
                ) ) {
                    WebinarIgnition_Logs::add( __( 'Support request email to webinar host could not be sent', 'webinar-ignition' ), WebinarIgnition_Logs::LIVE_EMAIL );
                }
            } catch ( Exception $e ) {
                WebinarIgnition_Logs::add( __( 'Support request email to webinar host could not be sent.', 'webinar-ignition' ), WebinarIgnition_Logs::LIVE_EMAIL );
            }
        }
        //end if
    }
    //end if
    if ( !empty( $webinar_data->webinar_lang ) ) {
        restore_previous_locale();
    }
}

wi_register_save_surface( array(
    'surfaces' => array('funnel', 'reg', 'ty'),
    'priority' => 20,
    'callback' => 'wi_update_registration_template_data',
) );
function wi_update_registration_template_data(  $post_id, $post, $update  ) {
    // Avoid auto-saves, revisions, trash, non-page post types
    if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
        return;
    }
    if ( $post->post_type !== 'page' ) {
        return;
    }
    // Get webinar ID meta
    $webinar_id = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
    if ( !$webinar_id ) {
        return;
        // Not one of our webinar registration pages
    }
    // Get template key: "template-1", "template-2", etc.
    $template_slug = get_post_meta( $post_id, 'wi_reg_page_template', true );
    if ( !$template_slug ) {
        return;
    }
    // Convert template-1 → template_1
    $template_key = str_replace( '-', '_', $template_slug );
    // Get raw Gutenberg content
    $raw_content = get_post_field( 'post_content', $post_id );
    // Prepare data (JSON encode content)
    $data = [
        'page_id' => $post_id,
        'title'   => get_the_title( $post_id ),
        'content' => json_encode( $raw_content ),
    ];
    // Load existing templates from options
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
    if ( $webinar_data === false ) {
        return;
    }
    // Update this specific template (normalize storage to avoid object/array mismatch)
    $custom_pages = $webinar_data->custom_registration_pages ?? array();
    if ( is_object( $custom_pages ) ) {
        $custom_pages = json_decode( wp_json_encode( $custom_pages ), true );
    }
    if ( !is_array( $custom_pages ) ) {
        $custom_pages = array();
    }
    $custom_pages[$template_key] = $data;
    $webinar_data->custom_registration_pages = webinarignition_array_to_object( $custom_pages );
    // Save back to options
    update_option( 'webinarignition_campaign_' . $webinar_id, $webinar_data );
    // Save updated templates
}

add_action( 'webinarignition_question_asked', 'webinarignition_send_after_question_auto_support_request' );
function webinarignition_send_after_question_auto_support_request(  $supportData  ) {
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $supportData['app_id'] );
    $applang = $webinar_data->webinar_lang;
    if ( $applang ) {
        switch_to_locale( $applang );
        unload_textdomain( 'webinar-ignition' );
        load_textdomain( 'webinar-ignition', WEBINARIGNITION_PATH . 'languages/webinar-ignition-' . $applang . '.mo' );
    }
    if ( !WebinarignitionPowerups::webinarignition_is_multiple_support_enabled( $webinar_data ) || webinarignition_is_auto( $webinar_data ) && !$supportData['is_first_question'] ) {
        return;
    }
    $send_question_notification = false;
    if ( isset( $webinar_data->enable_first_question_notification ) && 'yes' === $webinar_data->enable_first_question_notification ) {
        $send_question_notification = true;
    }
    if ( $send_question_notification && isset( $webinar_data->support_staff_count ) && !empty( $webinar_data->support_staff_count ) ) {
        for ($x = 1; $x <= $webinar_data->support_staff_count; $x++) {
            $member_email = 'member_email_' . $x;
            if ( property_exists( $webinar_data, $member_email ) ) {
                $qstn_notification_email_body = $webinar_data->qstn_notification_email_body;
                $emailSubj = $webinar_data->qstn_notification_email_sbj;
                $member = get_user_by( 'email', $webinar_data->{'member_email_' . $x} );
                if ( is_object( $member ) ) {
                    $_wi_support_token = get_user_meta( $member->ID, '_wi_support_token', true );
                    $support_link = $webinar_data->webinar_permalink . '?console&_wi_support_token=' . $_wi_support_token . '#/questions';
                    $replacement = array(
                        $member->first_name,
                        $supportData['name'],
                        $webinar_data->webinarURLName2,
                        $support_link
                    );
                    $replace = array(
                        '{support}',
                        '{attendee}',
                        '{webinarTitle}',
                        '{link}'
                    );
                    $email_data = new stdClass();
                    $email_data->bodyContent = str_replace( $replace, $replacement, $qstn_notification_email_body );
                    $email_data->footerContent = ( !empty( $webinar_data->show_or_hide_local_qstn_answer_email_footer ) && 'show' === $webinar_data->show_or_hide_local_qstn_answer_email_footer ? $webinar_data->qstn_answer_email_footer : '' );
                    $email_data->email_subject = $webinar_data->qstn_notification_email_sbj;
                    $email = new WI_Emails();
                    $emailBody = $email->webinarignition_build_email( $email_data );
                    $headers = wi_mail_default_headers();
                    try {
                        if ( !wp_mail(
                            $member->user_email,
                            $emailSubj,
                            $emailBody,
                            $headers
                        ) ) {
                            WebinarIgnition_Logs::add( __( 'Support request email could not be sent to', 'webinar-ignition' ) . " {$member->email}", WebinarIgnition_Logs::LIVE_EMAIL );
                        } elseif ( property_exists( $webinar_data, 'first_question_notification_sent' ) && 'no' === $webinar_data->first_question_notification_sent ) {
                            $webinar_data->first_question_notification_sent = 'yes';
                            update_option( 'webinarignition_campaign_' . $supportData['app_id'], $webinar_data );
                            WebinarIgnition_Logs::add( __( 'Support request has been sent.', 'webinar-ignition' ), $supportData['app_id'], WebinarIgnition_Logs::LIVE_EMAIL );
                        }
                    } catch ( Exception $e ) {
                        WebinarIgnition_Logs::add( __( 'Support request email could not be sent to', 'webinar-ignition' ) . " {$member->user_email}", WebinarIgnition_Logs::LIVE_EMAIL );
                    }
                }
                //end if
            }
            //end if
        }
        //end for
    }
    //end if
    if ( $send_question_notification && isset( $webinar_data->send_host_questions_notifications ) && 'yes' === $webinar_data->send_host_questions_notifications && isset( $webinar_data->host_questions_notifications_email ) ) {
        if ( filter_var( $webinar_data->host_questions_notifications_email, FILTER_VALIDATE_EMAIL ) ) {
            $qstn_notification_email_body = $webinar_data->qstn_notification_email_body;
            $emailSubj = $webinar_data->qstn_notification_email_sbj;
            $support_link = $webinar_data->webinar_permalink . '/?console#/questions';
            $replacement = array(
                $webinar_data->webinar_host,
                $supportData['name'],
                $webinar_data->webinarURLName2,
                $support_link
            );
            $replace = array(
                '{support}',
                '{attendee}',
                '{webinarTitle}',
                '{link}'
            );
            $email_data = new stdClass();
            $email_data->bodyContent = str_replace( $replace, $replacement, $qstn_notification_email_body );
            $email_data->footerContent = ( !empty( $webinar_data->show_or_hide_local_qstn_answer_email_footer ) && 'show' === $webinar_data->show_or_hide_local_qstn_answer_email_footer ? $webinar_data->qstn_answer_email_footer : '' );
            $email_data->email_subject = $webinar_data->qstn_notification_email_sbj;
            $email = new WI_Emails();
            $emailBody = $email->webinarignition_build_email( $email_data );
            $headers = wi_mail_default_headers();
            try {
                if ( !wp_mail(
                    $webinar_data->host_questions_notifications_email,
                    $emailSubj,
                    $emailBody,
                    $headers
                ) ) {
                    WebinarIgnition_Logs::add( __( 'Support request email to webinar host could not be sent', 'webinar-ignition' ), WebinarIgnition_Logs::LIVE_EMAIL );
                }
            } catch ( Exception $e ) {
                WebinarIgnition_Logs::add( __( 'Support request email to webinar host could not be sent.', 'webinar-ignition' ), WebinarIgnition_Logs::LIVE_EMAIL );
            }
        }
        //end if
    }
    //end if
    if ( !empty( $webinar_data->webinar_lang ) ) {
        restore_previous_locale();
    }
}

add_action( 'wp_ajax_webinarignition_delete_question', 'webinarignition_delete_question_callback' );
function webinarignition_delete_question_callback() {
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
    $ID = sanitize_text_field( filter_input( INPUT_POST, 'id' ) );
    global $wpdb;
    $data = array(
        'ID'     => $ID,
        'status' => 'deleted',
    );
    $result = WebinarignitionQA::webinarignition_create_question( $data );
    if ( $result ) {
        WebinarignitionQA::webinarignition_delete_answers( $ID );
        $qrow = WebinarignitionQA::webinarigntion_get_question( $ID );
        if ( !empty( $qrow['app_id'] ) && function_exists( 'wi_node_push_questions_signal' ) ) {
            wi_node_push_questions_signal( (int) $qrow['app_id'] );
        }
        $message = __( 'Question successfully deleted', 'webinar-ignition' );
        wp_send_json_success( array(
            'success' => true,
            'message' => $message,
        ) );
    }
    wp_die();
}

add_action( 'wp_ajax_webinarignition_delete_all_questions', 'webinarignition_delete_all_questions_callback' );
function webinarignition_delete_all_questions_callback() {
    if ( !current_user_can( 'edit_posts' ) ) {
        wp_send_json_error( array(
            'message' => 'Insufficient permissions',
        ), 403 );
    }
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( array(
            'message' => 'Invalid security token',
        ), 403 );
    }
    $app_id = absint( $_POST['id'] ?? 0 );
    $scope = sanitize_key( wp_unslash( $_POST['scope'] ?? '' ) );
    if ( !$app_id || !in_array( $scope, array('active', 'answered'), true ) ) {
        wp_send_json_error( array(
            'message' => 'Invalid request',
        ), 400 );
    }
    $status = ( 'active' === $scope ? 'live' : 'done' );
    global $wpdb;
    if ( !class_exists( 'WebinarignitionQA' ) ) {
        require_once WEBINARIGNITION_PATH . 'inc/class.WebinarignitionQA.php';
    }
    $table = WebinarignitionQA::webinarignition_get_table();
    $ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM `{$table}` WHERE app_id = %d AND status = %s", $app_id, $status ) );
    if ( empty( $ids ) ) {
        wp_send_json_success( array(
            'deleted' => 0,
            'message' => __( 'No questions to delete', 'webinar-ignition' ),
        ) );
    }
    $deleted = 0;
    foreach ( $ids as $qid ) {
        $qid = (int) $qid;
        $result = WebinarignitionQA::webinarignition_create_question( array(
            'ID'     => $qid,
            'status' => 'deleted',
        ) );
        if ( $result ) {
            WebinarignitionQA::webinarignition_delete_answers( $qid );
            $deleted++;
        }
    }
    if ( $deleted > 0 && function_exists( 'wi_node_push_questions_signal' ) ) {
        wi_node_push_questions_signal( $app_id );
    }
    wp_send_json_success( array(
        'deleted' => $deleted,
        'message' => __( 'Questions successfully deleted', 'webinar-ignition' ),
    ) );
}

/**
 * Parse admin dashboard HTML5 event datetime (wire: date Y-m-d, time H:i or H:i:s).
 * Single contract for AJAX from native date/time inputs — avoids ambiguous multi-format chains.
 *
 * @param string $date_str      Expected Y-m-d from HTML5 type="date".
 * @param string $time_str      Expected H:i or H:i:s from HTML5 type="time".
 * @param string $timezone_raw  IANA or legacy WI timezone string.
 * @return DateTimeImmutable|null Null if empty or unparseable.
 */
function wi_parse_admin_html5_event_local(  $date_str, $time_str, $timezone_raw  ) {
    $date_str = ( is_string( $date_str ) ? trim( $date_str ) : '' );
    $time_str = ( is_string( $time_str ) ? trim( preg_replace( '/\\s+Uhr\\s*$/i', '', trim( $time_str ) ) ) : '' );
    if ( '' === $date_str || '' === $time_str ) {
        return null;
    }
    $tz_raw = ( is_string( $timezone_raw ) ? trim( $timezone_raw ) : '' );
    if ( '' === $tz_raw ) {
        $tz_raw = 'UTC';
    }
    $tzid = ( class_exists( 'WiEventSchedule' ) ? WiEventSchedule::normalize_tz( $tz_raw ) : $tz_raw );
    try {
        $dtz = new DateTimeZone($tzid);
    } catch ( Exception $e ) {
        return null;
    }
    $combo = $date_str . ' ' . $time_str;
    foreach ( array(
        'Y-m-d H:i',
        'Y-m-d H:i:s',
        'Y-m-d G:i',
        'Y-m-d G:i:s'
    ) as $fmt ) {
        $dt = DateTimeImmutable::createFromFormat( $fmt, $combo, $dtz );
        if ( $dt instanceof DateTimeImmutable ) {
            return $dt;
        }
    }
    return null;
}

add_action( 'wp_ajax_check_webinar_time_change', 'handle_webinar_time_change_check' );
add_action( 'wp_ajax_nopriv_check_webinar_time_change', 'handle_webinar_time_change_check' );
function handle_webinar_time_change_check() {
    // Verify nonce for security if needed
    if ( !wp_verify_nonce( $_POST['wp_nonce'], 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( 'Invalid nonce' );
    }
    try {
        if ( !isset( $_POST['webinar_id'] ) || !isset( $_POST['new_date'] ) || !isset( $_POST['new_time'] ) || !isset( $_POST['new_timezone'] ) ) {
            wp_send_json_error( 'Missing required parameters' );
        }
        $date_str = sanitize_text_field( wp_unslash( $_POST['new_date'] ) );
        $time_str = sanitize_text_field( wp_unslash( $_POST['new_time'] ) );
        $timezone_str = sanitize_text_field( wp_unslash( $_POST['new_timezone'] ) );
        $dt_im = wi_parse_admin_html5_event_local( $date_str, $time_str, $timezone_str );
        if ( !$dt_im instanceof DateTimeImmutable ) {
            wp_send_json_error( 'Invalid new date or time format' );
        }
        $new_datetime = DateTime::createFromImmutable( $dt_im );
        // Convert new datetime to UTC
        $new_datetime->setTimezone( new DateTimeZone('UTC') );
        // Get current time in UTC
        $current_utc = new DateTime('now', new DateTimeZone('UTC'));
        // Compare new datetime to current UTC time
        $is_moved_forward = $new_datetime > $current_utc;
        wp_send_json( ( $is_moved_forward ? 'true' : 'false' ) );
    } catch ( Exception $e ) {
        wp_send_json_error( $e->getMessage() );
    }
}

add_action( 'wp_ajax_check_webinar_time_new', 'handle_webinar_time_future_check' );
function handle_webinar_time_future_check() {
    // Verify nonce for security
    if ( !isset( $_POST['wp_nonce'] ) || !wp_verify_nonce( $_POST['wp_nonce'], 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( 'Invalid nonce' );
    }
    try {
        $new_date = ( isset( $_POST['new_date'] ) ? sanitize_text_field( $_POST['new_date'] ) : '' );
        $new_time = ( isset( $_POST['new_time'] ) ? sanitize_text_field( $_POST['new_time'] ) : '' );
        $timezone = ( !empty( $_POST['new_timezone'] ) ? sanitize_text_field( $_POST['new_timezone'] ) : 'UTC' );
        $dt_im = wi_parse_admin_html5_event_local( $new_date, $new_time, $timezone );
        if ( !$dt_im instanceof DateTimeImmutable ) {
            wp_send_json_error( 'Invalid date or time format' );
        }
        $new_datetime = DateTime::createFromImmutable( $dt_im );
        // Convert new datetime to UTC
        $new_datetime->setTimezone( new DateTimeZone('UTC') );
        // Get current UTC time
        $current_utc = new DateTime('now', new DateTimeZone('UTC'));
        // Check if new datetime is in the future
        $is_future = $new_datetime > $current_utc;
        wp_send_json( ( $is_future ? 'true' : 'false' ) );
    } catch ( Exception $e ) {
        wp_send_json_error( $e->getMessage() );
    }
}

add_action( 'wp_ajax_date_change_on_no', 'date_change_on_no_callback' );
add_action( 'wp_ajax_nopriv_date_change_on_no', 'date_change_on_no_callback' );
function date_change_on_no_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    if ( !isset( $_POST['wi_webinar_id_resend_mail'] ) ) {
        wp_send_json_error( [
            'message' => 'Invalid request.',
        ] );
    }
    global $wpdb;
    $wi_webinar_id_resend_mail = $_POST['wi_webinar_id_resend_mail'];
    $table_db_name = $wpdb->prefix . 'webinarignition_leads';
    $ID = intval( $wi_webinar_id_resend_mail );
    // Sanitize as integer
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
    // 4.11.18: Do not delete leads — schedule-only save (A1 runs on campaign save).
    wp_send_json_success( array(
        'message' => __( 'Saved without re-notification.', 'webinar-ignition' ),
    ) );
}

add_action( 'wp_ajax_notification_current_user', 'notification_current_user_callback' );
// Remove nopriv hook - this should only be available to authenticated users
// add_action('wp_ajax_nopriv_notification_current_user', 'notification_current_user_callback');
function notification_current_user_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    if ( !isset( $_POST['notify_current_user'] ) ) {
        wp_send_json_error( [
            'message' => 'Invalid request.',
        ] );
        wp_die();
    }
    global $wpdb;
    $wi_webinar_date_resent_mail = sanitize_text_field( wp_unslash( $_POST['wi_webinar_date_resent_mail'] ?? '' ) );
    $webinar_start_time_submit = sanitize_text_field( wp_unslash( $_POST['webinar_start_time_submit'] ?? '' ) );
    $wi_webinar_timezone_resend = sanitize_text_field( wp_unslash( $_POST['wi_webinar_timezone_resend'] ?? '' ) );
    $wi_webinar_id_resend_mail = sanitize_text_field( wp_unslash( $_POST['wi_webinar_id_resend_mail'] ?? '' ) );
    $table_db_name = $wpdb->prefix . 'webinarignition_leads';
    $ID = intval( $wi_webinar_id_resend_mail );
    // Sanitize as integer
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
    $is_lead_protected = wi_is_lead_id_protected();
    // Prepare and execute the query
    $leads = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE `app_id` = %d ORDER BY `created` ASC", $ID ), ARRAY_A );
    foreach ( $leads as $lead ) {
        $wpdb->update(
            $table_db_name,
            array(
                'trk2'        => null,
                'lead_status' => null,
            ),
            array(
                'ID' => $lead['ID'],
            ),
            array('%s', '%s'),
            // data formats
            array('%d')
        );
        $is_unsubscribed_to_all = get_option( 'lead_data_restricted_mails' . $lead['email'], false );
        $webinar_restricted_emails = get_option( 'webinar_data_restricted_mails' . $ID, array() );
        if ( $is_unsubscribed_to_all || in_array( $lead['email'], $webinar_restricted_emails ) ) {
            continue;
        }
        if ( !empty( $webinar_data->templates_version ) || !empty( $webinar_data->use_new_email_signup_template ) && 'yes' === $webinar_data->use_new_email_signup_template ) {
            // use new templates
            $webinar_data->emailheading = $webinar_data->email_signup_heading;
            $webinar_data->emailpreview = $webinar_data->email_signup_preview;
            $webinar_data->bodyContent = $webinar_data->email_signup_body;
            $webinar_data->footerContent = ( property_exists( $webinar_data, 'show_or_hide_local_email_signup_footer' ) && 'show' === $webinar_data->show_or_hide_local_email_signup_footer ? $webinar_data->local_email_signup_footer : '' );
            $email = new WI_Emails();
            $emailBody = $email->webinarignition_build_email( $webinar_data );
        } else {
            // This is an old webinar, created before this version
            $emailHead = WebinarignitionEmailManager::webinarignition_get_email_head();
            $emailBody = $emailHead;
            $emailBody .= $webinar_data->email_signup_body;
            $emailBody .= '</html>';
        }
        $emailBody = str_replace( '{LEAD_NAME}', ( !empty( $lead['name'] ) ? sanitize_text_field( $lead['name'] ) : $lead['firstName'] ), $emailBody );
        $emailBody = str_replace( '{FIRSTNAME}', ( !empty( $lead['firstName'] ) ? sanitize_text_field( $lead['firstName'] ) : $lead['name'] ), $emailBody );
        $localized_date = webinarignition_get_localized_date( $webinar_data );
        $timeonly = true;
        // Replace
        if ( $is_lead_protected ) {
            $ics_lid = $lead['hash_ID'];
        } else {
            $ics_lid = $lead['ID'];
        }
        $wi_calendar_base_url = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' );
        $googleCalendarURL = add_query_arg( array(
            'googlecalendar' => '1',
            'lid'            => $ics_lid,
        ), $wi_calendar_base_url );
        ob_start();
        ?>
		<a style="color: rgba(102, 102, 102, 1); text-decoration: underline" href="<?php 
        echo esc_url_raw( $googleCalendarURL );
        ?>" class="small button wiButton wiButton-info wiButton-block" target="_blank">
			<i class="icon-google-plus"></i>
			<?php 
        webinarignition_display( $webinar_data->ty_calendar_google, __( 'Add to Google Calendar', 'webinar-ignition' ) );
        ?>
		</a>
		<?php 
        $applang = $webinar_data->webinar_lang;
        if ( $applang ) {
            switch_to_locale( $applang );
            unload_textdomain( 'webinar-ignition' );
            load_textdomain( 'webinar-ignition', WEBINARIGNITION_PATH . 'languages/webinar-ignition-' . $applang . '.mo' );
        }
        // A067: Native HTML5 time is usually "H:i" / "H:i:s". Legacy createFromFormat only tried h:i A / H:i → false + fatal on ->setTimezone().
        $dt_event = null;
        if ( class_exists( 'WiEventSchedule' ) && !empty( $wi_webinar_date_resent_mail ) && !empty( $webinar_start_time_submit ) ) {
            $dt_event = WiEventSchedule::parse_local( $wi_webinar_date_resent_mail, $webinar_start_time_submit, WiEventSchedule::normalize_tz( $wi_webinar_timezone_resend ) );
        }
        if ( !$dt_event instanceof DateTimeImmutable ) {
            $tz_try = new DateTimeZone(( class_exists( 'WiEventSchedule' ) ? WiEventSchedule::normalize_tz( $wi_webinar_timezone_resend ) : $wi_webinar_timezone_resend ));
            $webinarDateObject = DateTime::createFromFormat( 'm-d-Y h:i A', $wi_webinar_date_resent_mail . ' ' . $webinar_start_time_submit, $tz_try );
            if ( false === $webinarDateObject ) {
                $webinarDateObject = DateTime::createFromFormat( 'm-d-Y H:i', $wi_webinar_date_resent_mail . ' ' . $webinar_start_time_submit, $tz_try );
            }
            if ( $webinarDateObject instanceof DateTime ) {
                $dt_event = DateTimeImmutable::createFromMutable( $webinarDateObject );
            }
        }
        if ( !$dt_event instanceof DateTimeImmutable ) {
            WebinarIgnition_Logs::add( sprintf( 
                /* translators: 1: date, 2: time. */
                __( 'Renotification: could not parse event datetime (%1$s %2$s). Skipping lead.', 'webinar-ignition' ),
                $wi_webinar_date_resent_mail,
                $webinar_start_time_submit
             ), WebinarIgnition_Logs::LIVE_EMAIL );
            continue;
        }
        $ts_event = $dt_event->getTimestamp();
        $lead_display_tz = ( class_exists( 'WiCalendarExport' ) ? WiCalendarExport::resolve_lead_tz( (object) $lead ) : $wi_webinar_timezone_resend );
        $dtz_display = new DateTimeZone(( class_exists( 'WiEventSchedule' ) ? WiEventSchedule::normalize_tz( $lead_display_tz ) : $lead_display_tz ));
        $date_format = ( !empty( $webinar_data->date_format ) ? $webinar_data->date_format : (( isset( $webinar_data->webinar_date ) && webinarignition_is_auto( $webinar_data ) ? 'l, F j, Y' : get_option( 'date_format' ) )) );
        $time_format = ( !empty( $webinar_data->time_format ) ? $webinar_data->time_format : get_option( 'time_format', 'H:i' ) );
        if ( in_array( $time_format, array('12hour', '24hour'), true ) ) {
            $time_format = get_option( 'time_format', 'H:i' );
        }
        if ( class_exists( 'WiEventSchedule' ) ) {
            $date = WiEventSchedule::format_for_display( $ts_event, $date_format, $dtz_display );
            $webinarTime = WiEventSchedule::format_for_display( $ts_event, $time_format, $dtz_display );
        } else {
            $webinarDateObject = DateTime::createFromImmutable( $dt_event )->setTimezone( $dtz_display );
            $webinarTime = $webinarDateObject->format( $webinar_data->time_format );
            $webinarDateObject = $webinarDateObject->format( 'm-d-Y' );
            $webinarDateObject = DateTime::createFromFormat( 'm-d-Y', $webinarDateObject, new DateTimeZone('UTC') );
            $webinarTimestamp = $webinarDateObject->getTimestamp();
            $date = date_i18n( $date_format, $webinarTimestamp );
        }
        $wi_calendar_url = ob_get_clean();
        $emailBody = str_replace( '{DATE}', wi_mail_date_calendar_html_block( $date . ' ' . $webinarTime, $wi_calendar_url ), $emailBody );
        $send_mail = true;
        // Seconds until start (UTC instants — avoids TZ mismatch between "now" and event).
        $diff_in_seconds = $ts_event - time();
        // If webinar is within 5 minutes, use current datetime
        if ( $diff_in_seconds <= 300 && $diff_in_seconds > 0 ) {
            $send_mail = false;
        }
        // Add Unsubscribe Text
        $unsubscribe_text = '<p style="text-align: center; font-size: 12px; color: #666; margin-top: 5px;">
			<a href="{SUBLINK}&unsubnextwebinar=true" style="color: #666; text-decoration: underline;">' . __( 'Unsubscribe next webinar', 'webinar-ignition' ) . '</a> | 
			<a href="{SUBLINK}&unsuballwebinar=true" style="color: #666; text-decoration: underline;">' . __( 'Unsubscribe all these webinars', 'webinar-ignition' ) . '</a>
		</p>';
        $webinarignition_unsubscribe_links = absint( get_option( 'webinarignition_unsubscribe_links', 1 ) );
        // Check if the setting value is 1
        if ( 1 === absint( $webinarignition_unsubscribe_links ) ) {
            $emailBody .= $unsubscribe_text;
        }
        $emailBody = WebinarignitionManager::webinarignition_replace_email_body_placeholders( $webinar_data, $lead['ID'], $emailBody );
        $wi_resend_date_plain = trim( wp_strip_all_tags( $date . ' ' . $webinarTime ) );
        $email_signup_sbj = WebinarignitionManager::webinarignition_replace_email_field_placeholders(
            $webinar_data,
            $lead['ID'],
            $webinar_data->email_signup_sbj,
            array(
                'date_plain' => $wi_resend_date_plain,
            )
        );
        $is_lead_protected = wi_is_lead_id_protected();
        $event_data = [
            'id'      => $ics_lid,
            'webdata' => $webinar_data,
            'webdate' => $wi_webinar_date_resent_mail,
            'webtime' => $webinar_start_time_submit,
        ];
        $ics_file = generate_renotification_ics_file( $event_data );
        $unsubscribe_next_header_url = '{SUBLINK}&unsubnextwebinar=true';
        $unsubscribe_all_header_url = '{SUBLINK}&unsuballwebinar=true';
        $unsubscribe_next_header_url = WebinarignitionManager::webinarignition_replace_email_body_placeholders( $webinar_data, $lead['ID'], $unsubscribe_next_header_url );
        $unsubscribe_all_header_url = WebinarignitionManager::webinarignition_replace_email_body_placeholders( $webinar_data, $lead['ID'], $unsubscribe_all_header_url );
        $headers = wi_mail_default_headers( array('List-Unsubscribe-Post: List-Unsubscribe=One-Click', 'List-Unsubscribe: <' . $unsubscribe_next_header_url . '>, <' . $unsubscribe_all_header_url . '>') );
        $attachments = [$ics_file];
        if ( $send_mail ) {
            try {
                if ( !wi_mail_wp_send_tracked(
                    (int) $lead['ID'],
                    'live',
                    'registration',
                    $lead['email'],
                    $email_signup_sbj,
                    $emailBody,
                    $headers,
                    $attachments,
                    $lead
                ) ) {
                    WebinarIgnition_Logs::add( __( 'Registration email could not be sent to', 'webinar-ignition' ) . " {$lead['email']}", WebinarIgnition_Logs::LIVE_EMAIL );
                } else {
                    WebinarIgnition_Logs::add( __( 'Registration email has been sent.', 'webinar-ignition' ), $lead['ID'], WebinarIgnition_Logs::LIVE_EMAIL );
                }
            } catch ( Exception $e ) {
                WebinarIgnition_Logs::add( __( 'Registration email could not be sent to', 'webinar-ignition' ) . " {$lead['email']}", WebinarIgnition_Logs::LIVE_EMAIL );
            }
        }
    }
    $notify_current = sanitize_text_field( $_POST['notify_current_user'] );
    wp_send_json_success( [
        'message' => 'Notification preference updated successfully!',
    ] );
    wp_die();
}

add_action( 'wp_ajax_webinarignition_all_lead_delete', 'webinarignition_all_lead_delete_callback' );
function webinarignition_all_lead_delete_callback() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array(
            'message' => 'Forbidden',
        ), 403 );
    }
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( array(
            'message' => 'Invalid security token',
        ), 403 );
    }
    global $wpdb;
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( absint( $_POST['id'] ) );
    // Get Leads
    $table_db_name = $wpdb->prefix . 'webinarignition_leads_evergreen';
    $table_meta_db_name = $wpdb->prefix . 'webinarignition_leadmeta';
    $ID = intval( $_POST['id'] );
    // Ensure $ID is an integer
    if ( webinarignition_is_auto( $webinar_data ) ) {
        $table_db_name = $wpdb->prefix . 'webinarignition_leads_evergreen';
        $ID = intval( $ID );
        // Sanitize as integer
        // Prepare and execute the query
        $leads = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE `app_id` = %d", $ID ), ARRAY_A );
        $totalLeads = count( $leads );
    } else {
        $table_db_name = $wpdb->prefix . 'webinarignition_leads';
        // Sanitize input values
        // Prepare and execute the query
        $leads = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE `app_id` = %d", $ID ), ARRAY_A );
        $totalLeads = count( $leads );
    }
    $message = '';
    foreach ( $leads as $lead ) {
        if ( $wpdb->delete( $table_db_name, array(
            'ID' => $lead['ID'],
        ) ) ) {
            $message = 'lead ' . $ID . ' deleted';
            $wpdb->query( $wpdb->prepare( "DELETE FROM {$table_meta_db_name} WHERE lead_id = %d", $lead['ID'] ) );
        }
    }
    wp_send_json_success( array(
        'success' => true,
        'message' => $message,
    ) );
}

add_action( 'wp_ajax_save_csv_mapping', function () {
    check_ajax_referer( 'webinarignition_ajax_nonce', 'nonce' );
    parse_str( $_POST['data'], $form_data );
    $webinar_id = ( isset( $form_data['webinarignition_webinar_id'] ) ? intval( $form_data['webinarignition_webinar_id'] ) : 0 );
    $field_map = array();
    foreach ( $form_data['field_map'] as $default => $custom ) {
        $field_map[$default] = ( !empty( $custom ) ? sanitize_text_field( $custom ) : $default );
    }
    update_post_meta( $webinar_id, 'webinar_import_mapped_fields', $field_map );
    wp_send_json_success( array(
        'message' => 'Field mapping saved successfully.',
        'mapping' => $field_map,
    ) );
} );
add_action( 'wp_ajax_webinarignition_delete_lead', 'webinarignition_delete_lead_callback' );
function webinarignition_delete_lead_callback() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array(
            'message' => 'Forbidden',
        ), 403 );
    }
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( array(
            'message' => 'Invalid security token',
        ), 403 );
    }
    $ID = sanitize_text_field( filter_input( INPUT_POST, 'id' ) );
    $webinar_id = sanitize_text_field( filter_input( INPUT_POST, 'webinar_id' ) );
    global $wpdb;
    $table_db_name = $wpdb->prefix . 'webinarignition_leads';
    $table_meta_db_name = $wpdb->prefix . 'webinarignition_leadmeta';
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
    $table_db_name = ( webinarignition_is_auto( $webinar_data ) ? $wpdb->prefix . 'webinarignition_leads_evergreen' : $wpdb->prefix . 'webinarignition_leads' );
    if ( $wpdb->delete( $table_db_name, array(
        'ID' => $ID,
    ) ) ) {
        $message = 'lead ' . $ID . ' deleted';
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$table_meta_db_name} WHERE lead_id = %d", $ID ) );
        wp_send_json_success( array(
            'success' => true,
            'message' => $message,
        ) );
    }
}

add_action( 'wp_ajax_webinarignition_delete_lead_auto', 'webinarignition_delete_lead_auto_callback' );
function webinarignition_delete_lead_auto_callback() {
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
    $ID = sanitize_text_field( filter_input( INPUT_POST, 'id' ) );
    global $wpdb;
    $table_db_name = $wpdb->prefix . 'webinarignition_leads_evergreen';
    $table_meta_db_name = $wpdb->prefix . 'webinarignition_lead_evergreenmeta';
    $wpdb->query( $wpdb->prepare( "DELETE FROM {$table_db_name} WHERE id = %d", $ID ) );
    $wpdb->query( $wpdb->prepare( "DELETE FROM {$table_meta_db_name} WHERE lead_id = %d", $ID ) );
    wp_send_json_success();
    wp_die();
}

add_action( 'wp_ajax_webinarignition_reset_stats', 'webinarignition_reset_stats_callback' );
function webinarignition_reset_stats_callback() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array(
            'message' => 'Forbidden',
        ), 403 );
    }
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( array(
            'message' => 'Invalid security token',
        ), 403 );
    }
    $ID = sanitize_text_field( filter_input( INPUT_POST, 'id' ) );
    global $wpdb;
    $table_db_name = $wpdb->prefix . 'webinarignition';
    $wpdb->query( $wpdb->prepare(
        "UPDATE {$table_db_name} SET\n\t\ttotal_lp = %s,\n\t\ttotal_ty = %s,\n\t\ttotal_live = %s,\n\t\ttotal_replay = %s\n\t\tWHERE id = %d",
        '0%%0',
        '0%%0',
        '0%%0',
        '0%%0',
        $ID
    ) );
    wp_send_json_success();
    wp_die();
}

// COUNTDOWN - EXPIRE -- UPDATE TO LIVE
add_action( 'wp_ajax_nopriv_webinarignition_update_to_live', 'webinarignition_update_to_live_callback' );
add_action( 'wp_ajax_webinarignition_update_to_live', 'webinarignition_update_to_live_callback' );
function webinarignition_update_to_live_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    $ID = ( isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0 );
    if ( $ID < 1 || !function_exists( 'wi_maybe_auto_open_webinar_room' ) ) {
        wp_send_json_error( array(
            'message' => 'Auto-open unavailable',
        ), 400 );
        exit;
    }
    $result = wi_maybe_auto_open_webinar_room( $ID, 'ajax' );
    wp_send_json_success( $result );
}

add_action( 'wp_ajax_nopriv_webinarignition_get_master_switch_status', 'webinarignition_get_master_switch_status_callback' );
add_action( 'wp_ajax_webinarignition_get_master_switch_status', 'webinarignition_get_master_switch_status_callback' );
function webinarignition_get_master_switch_status_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    $ID = sanitize_text_field( filter_input( INPUT_POST, 'id' ) );
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
    wp_send_json( array(
        'webinar_switch_status' => $webinar_data->webinar_switch,
    ) );
}

// TRACK VIEW
add_action( 'wp_ajax_nopriv_webinarignition_track_view', 'webinarignition_track_view_callback' );
add_action( 'wp_ajax_webinarignition_track_view', 'webinarignition_track_view_callback' );
function webinarignition_track_view_callback() {
    // Read-mostly view counter — tolerant of a stale nonce so it keeps counting on
    // full-page-cached pages (no sensitive state change). See cache-friendly plan.
    // Campaign ID
    $ID = sanitize_text_field( filter_input( INPUT_POST, 'id' ) );
    $PAGE = sanitize_text_field( filter_input( INPUT_POST, 'page' ) );
    global $wpdb;
    $table_db_name = $wpdb->prefix . 'webinarignition';
    $findstat = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_db_name} WHERE id = %d", $ID ), OBJECT );
    if ( 'lp' === $PAGE ) {
        // LANDING PAGE
        $getData = $findstat->total_lp;
        $getData = explode( '%%', $getData );
        $getUnique = (int) $getData[0] + 1;
        $getTotal = $getData[1];
        $wpdb->query( $wpdb->prepare( "UPDATE {$table_db_name} SET total_lp = %s WHERE id = %d", $getUnique . '%%' . $getTotal, $ID ) );
    } elseif ( 'ty' === $PAGE ) {
        // THANK YOU PAGE
        $getData = $findstat->total_ty;
        $getData = explode( '%%', $getData );
        $getUnique = (int) $getData[0] + 1;
        $getTotal = $getData[1];
        $wpdb->query( $wpdb->prepare( "UPDATE {$table_db_name} SET total_ty = %s WHERE id = %d", $getUnique . '%%' . $getTotal, $ID ) );
    } elseif ( 'live' === $PAGE ) {
        // LIVE
        $getData = $findstat->total_live;
        $getData = explode( '%%', $getData );
        $getUnique = (int) $getData[0] + 1;
        $getTotal = $getData[1];
        $wpdb->query( $wpdb->prepare( "UPDATE {$table_db_name} SET total_live = %s WHERE id = %d", $getUnique . '%%' . $getTotal, $ID ) );
    } elseif ( 'replay' === $PAGE ) {
        // REPLAY
        $getData = $findstat->total_replay;
        $getData = explode( '%%', $getData );
        $getUnique = (int) $getData[0] + 1;
        $getTotal = $getData[1];
        $wpdb->query( $wpdb->prepare( "UPDATE {$table_db_name} SET total_replay = %s WHERE id = %d", $getUnique . '%%' . $getTotal, $ID ) );
    }
    //end if
}

// TRACK VIEW
add_action( 'wp_ajax_nopriv_webinarignition_track_view_total', 'webinarignition_track_view_total_callback' );
add_action( 'wp_ajax_webinarignition_track_view_total', 'webinarignition_track_view_total_callback' );
function webinarignition_track_view_total_callback() {
    check_ajax_referer( 'webinarignition_ajax_nonce', 'security', false );
    // Campaign ID
    $ID = sanitize_text_field( filter_input( INPUT_POST, 'id' ) );
    $PAGE = sanitize_text_field( filter_input( INPUT_POST, 'page' ) );
    global $wpdb;
    $table_db_name = $wpdb->prefix . 'webinarignition';
    $findstat = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_db_name} WHERE id = %d", $ID ), OBJECT );
    if ( 'lp' === $PAGE ) {
        // LANDING PAGE
        $getData = $findstat->total_lp;
        $getData = explode( '%%', $getData );
        $getUnique = $getData[0];
        $current_visitors = $getData[1];
        $getTotal = (int) $current_visitors + 1;
        $wpdb->query( $wpdb->prepare( "UPDATE {$table_db_name} SET total_lp = %s WHERE id = %d", $getUnique . '%%' . $getTotal, $ID ) );
    } elseif ( 'ty' === $PAGE ) {
        // THANK YOU PAGE
        $getData = $findstat->total_ty;
        $getData = explode( '%%', $getData );
        $getUnique = $getData[0];
        $current_visitors = $getData[1];
        $getTotal = (int) $current_visitors + 1;
        $wpdb->query( $wpdb->prepare( "UPDATE {$table_db_name} SET total_ty = %s WHERE id = %d", $getUnique . '%%' . $getTotal, $ID ) );
    } elseif ( 'live' === $PAGE ) {
        // LIVE
        $getData = $findstat->total_live;
        $getData = explode( '%%', $getData );
        $getUnique = $getData[0];
        $current_visitors = $getData[1];
        $getTotal = (int) $current_visitors + 1;
        $wpdb->query( $wpdb->prepare( "UPDATE {$table_db_name} SET total_live = %s WHERE id = %d", $getUnique . '%%' . $getTotal, $ID ) );
    } elseif ( 'replay' === $PAGE ) {
        // REPLAY
        $getData = $findstat->total_replay;
        $getData = explode( '%%', $getData );
        $getUnique = $getData[0];
        $current_visitors = $getData[1];
        $getTotal = (int) $current_visitors + 1;
        $wpdb->query( $wpdb->prepare( "UPDATE {$table_db_name} SET total_replay = %s WHERE id = %d", $getUnique . '%%' . $getTotal, $ID ) );
    }
    //end if
}

// TRACK LIVE ATTEND
add_action( 'wp_ajax_nopriv_webinarignition_update_view_status', 'webinarignition_update_view_status_callback' );
add_action( 'wp_ajax_webinarignition_update_view_status', 'webinarignition_update_view_status_callback' );
function webinarignition_update_view_status_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    $lead_id = sanitize_text_field( filter_input( INPUT_POST, 'lead_id', FILTER_UNSAFE_RAW ) );
    $webinar_id = absint( filter_input( INPUT_POST, 'id', FILTER_UNSAFE_RAW ) );
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
    // VideoJS: legacy gate required a resume cookie (player not "started" yet). When the host switches the campaign to LIVE early,
    // participants join before that cookie exists — still count attendance + fire attended webhooks via update path.
    $is_videojs = function_exists( 'webinarignition_should_use_videojs' ) && webinarignition_should_use_videojs( $webinar_data );
    $on_air = isset( $webinar_data->webinar_switch ) && 'live' === (string) $webinar_data->webinar_switch;
    $room_enter = !empty( $lead_id );
    if ( $is_videojs ) {
        $webinar_started = isset( $_COOKIE['videoResumeTime-' . $lead_id] ) || $on_air || $room_enter;
    } else {
        $webinar_started = true;
    }
    $updated = false;
    if ( !empty( $lead_id ) && !empty( $webinar_data ) && $webinar_started ) {
        $updated = webinarignition_update_webinar_lead_status( $webinar_data->webinar_date, $lead_id );
    }
    wp_send_json_success( array(
        'message' => __( 'Data updated successfully', 'webinar-ignition' ),
    ) );
}

// GET QA -- NAME AND EMAIL
add_action( 'wp_ajax_nopriv_webinarignition_get_qa_name_email', 'webinarignition_get_qa_name_email_callback' );
add_action( 'wp_ajax_webinarignition_get_qa_name_email', 'webinarignition_get_qa_name_email_callback' );
function webinarignition_get_qa_name_email_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    // Get Variables
    global $wpdb;
    $table_db_name = $wpdb->prefix . 'webinarignition_leads';
    $cookieStatus = sanitize_text_field( filter_input( INPUT_POST, 'cookie', FILTER_UNSAFE_RAW ) );
    $IP = sanitize_text_field( filter_input( INPUT_POST, 'ip', FILTER_UNSAFE_RAW ) );
    if ( empty( $cookieStatus ) ) {
        // No Cookie Found -- Try IP
        // Prepare the query
        $data = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_db_name} WHERE trk3 = %s", $IP ), OBJECT );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        if ( empty( $data ) ) {
            // TODO: Improve the codes.
            // No IP Found - Do Nothing...
        } else {
            // IP Found - GET NAME / EMAIL
            echo esc_attr( $data->name . '//' . $data->email . '//' . $data->ID );
        }
    } else {
        // Cookie Was Found - Get Info
        // Assuming $cookieStatus is an ID and should be an integer
        $id = intval( $cookieStatus );
        // Prepare the query
        $data = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_db_name} WHERE id = %d", $id ), OBJECT );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        if ( is_object( $data ) ) {
            echo esc_attr( $data->name . '//' . $data->email . '//' . $data->ID );
        }
        //end if
    }
    die;
}

// GET QA -- NAME AND EMAIL AUTO
add_action( 'wp_ajax_nopriv_webinarignition_get_qa_name_email2', 'webinarignition_get_qa_name_email2_callback' );
add_action( 'wp_ajax_webinarignition_get_qa_name_email2', 'webinarignition_get_qa_name_email2_callback' );
function webinarignition_get_qa_name_email2_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    // Get Variables
    global $wpdb;
    $table_db_name = $wpdb->prefix . 'webinarignition_leads_evergreen';
    $cookieStatus = sanitize_text_field( filter_input( INPUT_POST, 'cookie', FILTER_UNSAFE_RAW ) );
    if ( !empty( $cookieStatus ) ) {
        $data = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_db_name} WHERE id = %d", intval( $cookieStatus ) ), OBJECT );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }
    if ( is_object( $data ) ) {
        echo esc_attr( $data->name . '//' . $data->email . '//' . $data->ID );
    }
    die;
}

// add_action('wp_ajax_nopriv_webinarignition_update_master_switch', 'webinarignition_update_master_switch_callback');
add_action( 'wp_ajax_webinarignition_update_master_switch', 'webinarignition_update_master_switch_callback' );
function webinarignition_update_master_switch_callback() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array(
            'message' => 'Forbidden',
        ), 403 );
    }
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( array(
            'message' => 'Invalid security token',
        ), 403 );
    }
    $ID = sanitize_text_field( filter_input( INPUT_POST, 'id', FILTER_UNSAFE_RAW ) );
    $status = sanitize_text_field( filter_input( INPUT_POST, 'status', FILTER_UNSAFE_RAW ) );
    // Return Option Object:
    $results = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
    $results->webinar_switch = $status;
    update_option( 'webinarignition_campaign_' . $ID, $results );
    if ( function_exists( 'wi_node_push_master_switch_signal' ) ) {
        wi_node_push_master_switch_signal( (int) $ID, $status );
    }
    wp_send_json_success();
    wp_die();
}

// SAVE AIR MESSAGE
// SECURITY: nopriv removed — admin-only endpoint.
add_action( 'wp_ajax_webinarignition_save_air', 'webinarignition_save_air_callback' );
function webinarignition_save_air_callback() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array(
            'message' => 'Forbidden',
        ), 403 );
    }
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( array(
            'message' => 'Invalid security token',
        ), 403 );
    }
    // Get the webinar ID
    $ID = sanitize_text_field( filter_input( INPUT_POST, 'id', FILTER_UNSAFE_RAW ) );
    // Decode the JSON string containing all CTAs
    $live_ctas = json_decode( stripslashes( $_POST['ctas'] ?? '' ), true );
    // Get the existing webinar data
    $results = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
    $existing_live_ctas = ( is_object( $results ) && property_exists( $results, 'live_ctas' ) && is_array( $results->live_ctas ) ? $results->live_ctas : array() );
    if ( empty( $live_ctas ) || !is_array( $live_ctas ) ) {
        $results->live_ctas = [];
        update_option( 'webinarignition_campaign_' . $ID, $results );
        wp_send_json_error( [
            'message' => 'No CTAs found',
            'Ctas'    => $results->live_ctas,
        ] );
        exit;
    }
    // Check plan restrictions and enforce single CTA limit for free users
    $can_use_multi_cta = false;
    // Enforce single CTA limit for free users
    if ( !$can_use_multi_cta && count( $live_ctas ) > 1 ) {
        // Only keep the first CTA for free users
        $first_key = array_keys( $live_ctas )[0];
        $live_ctas = [
            $first_key => $live_ctas[$first_key],
        ];
        // Log the restriction for debugging
        error_log( "WebinarIgnition: Free plan user restricted to single CTA. Webinar ID: {$ID}, CTAs limited to 1." );
    }
    $results->live_ctas = [];
    // Initialize the live_ctas array
    // Loop through each CTA and update the webinar data
    foreach ( $live_ctas as $cta ) {
        $ctaAirToggle = sanitize_text_field( $cta['air_toggle'] ?? 'off' );
        $isTabNameAvailable = sanitize_text_field( $cta['isTabNameAvailable'] ?? '0' );
        $isAdvaceIframeActive = sanitize_text_field( $cta['isAdvaceIframeActive'] ?? '0' );
        // Sanitize HTML content
        $airAmeliaToggle = sanitize_text_field( $cta['air_amelia_toggle'] ?? 'off' );
        $iframeUserSet = ( !empty( $cta['iframe_user_set'] ) && '1' === (string) $cta['iframe_user_set'] ? '1' : '0' );
        $ctaId = sanitize_text_field( $cta['ctaId'] );
        if ( !array_key_exists( $ctaId, $existing_live_ctas ) ) {
            $ctaAirToggle = 'off';
        }
        $wiActivatedSeq = ( isset( $existing_live_ctas[$ctaId]['wi_activated_seq'] ) ? absint( $existing_live_ctas[$ctaId]['wi_activated_seq'] ) : 0 );
        // Allow iframe tags along with standard post content
        $allowed_html = wp_kses_allowed_html( 'post' );
        $allowed_html['iframe'] = array(
            'src'             => array(),
            'width'           => array(),
            'height'          => array(),
            'frameborder'     => array(),
            'allowfullscreen' => array(),
            'allow'           => array(),
            'loading'         => array(),
            'title'           => array(),
            'id'              => array(),
            'class'           => array(),
            'style'           => array(),
            'name'            => array(),
            'scrolling'       => array(),
            'sandbox'         => array(),
        );
        $contenta = wp_kses( $cta['response'], $allowed_html );
        $ctaPosition = sanitize_text_field( $cta['cta_position'] );
        $tabName = sanitize_text_field( $cta['tab_text'] );
        $buttonText = sanitize_text_field( $cta['button_text'] );
        $buttonUrl = esc_url_raw( $cta['button_url'] );
        $buttonColor = sanitize_hex_color( $cta['button_color'] );
        $broadcastMessageWidth = sanitize_text_field( $cta['box_width'] ?? '60%' );
        if ( preg_match( '/^\\d+$/', $broadcastMessageWidth ) ) {
            $broadcastMessageWidth .= 'px';
        } elseif ( preg_match( '/^\\d+p$/i', $broadcastMessageWidth ) ) {
            $broadcastMessageWidth = preg_replace( '/p$/i', '', $broadcastMessageWidth ) . 'px';
        }
        if ( '' === $broadcastMessageWidth || '0' === $broadcastMessageWidth ) {
            $broadcastMessageWidth = '60%';
        }
        $broadcastMessageBgTransparency = intval( $cta['bg_transparency'] ?? 0 );
        $broadcastMessageAlignment = sanitize_text_field( $cta['box_alignment'] ?? 'center' );
        // Store the CTA data in an array
        $results->live_ctas[$ctaId] = [
            'ctaId'                => $ctaId,
            'air_toggle'           => $ctaAirToggle,
            'isAdvaceIframeActive' => $isAdvaceIframeActive,
            'air_amelia_toggle'    => $airAmeliaToggle,
            'iframe_user_set'      => $iframeUserSet,
            'response'             => $contenta,
            'cta_position'         => $ctaPosition,
            'isTabNameAvailable'   => $isTabNameAvailable,
            'tab_text'             => $tabName,
            'button_text'          => $buttonText,
            'button_url'           => $buttonUrl,
            'button_color'         => $buttonColor,
            'box_width'            => $broadcastMessageWidth,
            'bg_transparency'      => $broadcastMessageBgTransparency,
            'box_alignment'        => $broadcastMessageAlignment,
            'wi_activated_seq'     => $wiActivatedSeq,
        ];
    }
    // Save the updated webinar data
    $updated = update_option( 'webinarignition_campaign_' . $ID, $results );
    if ( $updated ) {
        if ( function_exists( 'wi_node_third_party_enabled' ) && !wi_node_third_party_enabled() ) {
            wp_send_json_success( [
                'message' => 'CTAs saved successfully',
                'ctas'    => $results->live_ctas,
            ] );
        }
        $notification_service_url = ( function_exists( 'wi_node_get_cta_updated_url' ) ? wi_node_get_cta_updated_url() : 'https://nodejs-small-wildflower-8030.fly.dev/cta-updated' );
        $data = ( function_exists( 'wi_node_cta_broadcast_body' ) ? wi_node_cta_broadcast_body( $ID, array(
            'action' => 'updated',
            'title'  => $results->webinarURLName2,
        ) ) : array(
            'id'         => 'webinarID-' . $ID,
            'webinar_id' => (string) $ID,
            'site'       => site_url(),
            'action'     => 'updated',
            'title'      => $results->webinarURLName2,
            'timestamp'  => current_time( 'c' ),
        ) );
        $response = ( function_exists( 'wi_node_wp_remote_post_json_logged' ) ? wi_node_wp_remote_post_json_logged( $notification_service_url, array(
            'method'  => 'POST',
            'headers' => ( function_exists( 'wi_node_json_headers' ) ? wi_node_json_headers() : array(
                'Content-Type' => 'application/json',
            ) ),
            'body'    => json_encode( $data ),
            'timeout' => 15,
        ) ) : wp_remote_post( $notification_service_url, array(
            'method'  => 'POST',
            'headers' => ( function_exists( 'wi_node_json_headers' ) ? wi_node_json_headers() : array(
                'Content-Type' => 'application/json',
            ) ),
            'body'    => json_encode( $data ),
            'timeout' => 15,
        ) ) );
        if ( is_wp_error( $response ) ) {
            wp_send_json_error( [
                'message' => 'Notification service error: ' . $response->get_error_message(),
            ] );
        } else {
            wp_send_json_success( [
                'message' => 'CTAs saved successfully',
                'ctas'    => $results->live_ctas,
            ] );
        }
    } else {
        wp_send_json_error( [
            'message' => 'Failed to save CTAs',
        ] );
    }
    wp_die();
}

add_action( 'wp_ajax_nopriv_webinarignition_track_order', 'webinarignition_track_order_callback' );
add_action( 'wp_ajax_webinarignition_track_order', 'webinarignition_track_order_callback' );
function webinarignition_track_order_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    global $wpdb;
    $ID = sanitize_text_field( filter_input( INPUT_POST, 'id', FILTER_UNSAFE_RAW ) );
    $lead = sanitize_text_field( filter_input( INPUT_POST, 'lead', FILTER_UNSAFE_RAW ) );
    if ( empty( $ID ) || empty( $lead ) ) {
        wp_send_json( 'invalid webinar or lead id' );
    }
    $webinarData = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
    if ( empty( $webinarData ) ) {
        wp_send_json( 'webinar not found: ' . $ID );
    }
    $table_db_name = ( webinarignition_is_auto( $webinarData ) ? $wpdb->prefix . 'webinarignition_leads_evergreen' : $wpdb->prefix . 'webinarignition_leads' );
    $is_lead_protected = wi_is_lead_id_protected();
    if ( $is_lead_protected ) {
        $updated = $wpdb->update(
            $table_db_name,
            array(
                'trk2' => 'Yes',
            ),
            array(
                'hash_ID' => $lead,
            ),
            // no prepare here
            array('%s'),
            array('%s')
        );
    } else {
        $updated = $wpdb->update(
            $table_db_name,
            array(
                'trk2' => 'Yes',
            ),
            array(
                'id' => $lead,
            ),
            // no prepare here either
            array('%s'),
            array('%d')
        );
    }
    do_action( 'webinarignition_lead_purchased', $lead, $ID );
    wp_send_json( 'tracked lead' );
}

// Store New / Add Phone Number webinarignition_store_phone
add_action( 'wp_ajax_nopriv_webinarignition_store_phone', 'webinarignition_store_phone_callback' );
add_action( 'wp_ajax_webinarignition_store_phone', 'webinarignition_store_phone_callback' );
function webinarignition_store_phone_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    // Get Variables
    global $wpdb;
    $table_db_name = $wpdb->prefix . 'webinarignition_leads';
    $ID = sanitize_text_field( filter_input( INPUT_POST, 'id', FILTER_UNSAFE_RAW ) );
    $PHONE = sanitize_text_field( filter_input( INPUT_POST, 'phone', FILTER_UNSAFE_RAW ) );
    $ID = intval( $ID );
    // Sanitize the ID to ensure it's an integer
    // Prepare and execute the query
    $lead = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE `id` = %d", $ID ), OBJECT );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    if ( empty( $lead ) ) {
        $lead = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE `hash_ID` = %d", $ID ), OBJECT );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }
    if ( !empty( $lead ) ) {
        $ID = $lead->ID;
    }
    // Set Phone Number
    $wpdb->update( $table_db_name, array(
        'phone' => $PHONE,
    ), array(
        'id' => $ID,
    ) );
}

// Store New / Add Phone Number webinarignition_store_phone
add_action( 'wp_ajax_nopriv_webinarignition_store_phone_auto', 'webinarignition_store_phone_auto_callback' );
add_action( 'wp_ajax_webinarignition_store_phone_auto', 'webinarignition_store_phone_auto_callback' );
function webinarignition_store_phone_auto_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    // Get Variables
    global $wpdb;
    $table_db_name = $wpdb->prefix . 'webinarignition_leads_evergreen';
    $ID = sanitize_text_field( filter_input( INPUT_POST, 'id', FILTER_UNSAFE_RAW ) );
    $PHONE = sanitize_text_field( filter_input( INPUT_POST, 'phone', FILTER_UNSAFE_RAW ) );
    $ID = intval( $ID );
    // Sanitize the ID to ensure it's an integer
    // Prepare and execute the query
    $lead = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE `id` = %d", $ID ), OBJECT );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    if ( empty( $lead ) ) {
        // Prepare and execute the query
        $lead = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE `id` = %d", $ID ), OBJECT );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }
    if ( !empty( $lead ) ) {
        $ID = $lead->ID;
    }
    // Set Phone Number
    $wpdb->query( $wpdb->prepare( "UPDATE `{$table_db_name}` SET `phone` = %s WHERE `id` = %d", $PHONE, $ID ) );
}

// Get Timezone & Local Time For Users
add_action( 'wp_ajax_nopriv_webinarignition_get_local_tz', 'webinarignition_get_local_tz_callback' );
add_action( 'wp_ajax_webinarignition_get_local_tz', 'webinarignition_get_local_tz_callback' );
function webinarignition_get_local_tz_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    // Get Olson Time ::
    $timezone = sanitize_text_field( filter_input( INPUT_POST, 'tz', FILTER_UNSAFE_RAW ) );
    $dtz = new DateTimeZone($timezone);
    $time_in_sofia = new DateTime('now', $dtz);
    $offset = $dtz->getOffset( $time_in_sofia ) / 3600;
    echo "<i class='icon-globe' style='margin-right: 10px;' ></i> <b>UTC</b> :: " . (( $offset < 0 ? esc_attr( $offset ) : '+' . esc_attr( $offset ) )) . "<i class='icon-time' style='margin-left: 10px; margin-right:10px;' ></i><b>" . esc_html__( 'Local Time', 'webinar-ignition' ) . '</b> :: ' . esc_attr( gmdate( 'g:i A' ) );
    die;
}

// Get Timezone & Local Time For Users
add_action( 'wp_ajax_nopriv_webinarignition_get_local_tz_set', 'webinarignition_get_local_tz_set_callback' );
add_action( 'wp_ajax_webinarignition_get_local_tz_set', 'webinarignition_get_local_tz_set_callback' );
function webinarignition_get_local_tz_set_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    // Get Olson Time ::
    $timezone = sanitize_text_field( filter_input( INPUT_POST, 'tz', FILTER_UNSAFE_RAW ) );
    $dtz = new DateTimeZone($timezone);
    $time_in_sofia = new DateTime('now', $dtz);
    $offset = $dtz->getOffset( $time_in_sofia ) / 3600;
    $set = ( $offset < 0 ? $offset : '+' . $offset );
    // ReFormat UTC - GMT and half'rs
    if ( '+0' === $set ) {
        $set = '0';
    } elseif ( '-9.5' === $set ) {
        $set = '-930';
    } elseif ( '-4.5' === $set ) {
        $set = '-430';
    } elseif ( '+5.5' === $set ) {
        $set = '+530';
    } elseif ( '+5.75' === $set ) {
        $set = '+545';
    } elseif ( '+6.5' === $set ) {
        $set = '+630';
    } elseif ( '+9.5' === $set ) {
        $set = '+930';
    }
    echo esc_html( $set );
    die;
}

function webinarignition_live_lead_import(  $import_data, $arfield_data = array()  ) {
    $post_input['id'] = $import_data['app_id'];
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $post_input['id'] );
    $applang = $webinar_data->webinar_lang;
    $post_input['name'] = ( isset( $import_data['full_name'] ) ? $import_data['full_name'] : '' );
    $opt_email_key = WebinarignitionManager::webinarignition_ar_field_translated_name( 'optEmail', $applang );
    $opt_phone_key = WebinarignitionManager::webinarignition_ar_field_translated_name( 'optPhone', $applang );
    $post_input['email'] = $import_data['optEmail'] ?? (( isset( $import_data[$opt_email_key] ) ? $import_data[$opt_email_key] : '' ));
    $post_input['email'] = sanitize_email( trim( (string) $post_input['email'] ) );
    if ( empty( $post_input['email'] ) ) {
        return 'skipped_empty';
    }
    $post_input['phone'] = $import_data['optPhone'] ?? (( isset( $import_data[$opt_phone_key] ) ? $import_data[$opt_phone_key] : '' ));
    $post_input['gdpr_data'] = NULL;
    $post_input['ip'] = NULL;
    $post_input['timezone'] = ( !empty( $import_data['webinar_timezone'] ) && $import_data['webinar_timezone'] != '' ? $import_data['webinar_timezone'] : (( isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : '' )) );
    $post_input['gdpr_data'] = NULL;
    $post_input['ip'] = NULL;
    $post_input['created_date'] = gmdate( 'F j, Y' );
    $post_input['attended'] = '';
    $arfields_array = array();
    $change_name_fields = array(
        'optEmail'                                                                               => array(
            'field_key_name'  => 'optEmail',
            'field_key_label' => WebinarignitionManager::webinarignition_ar_field_translated_name( 'optEmail', $applang ),
        ),
        'optPhone'                                                                               => array(
            'field_key_name'  => 'optPhone',
            'field_key_label' => WebinarignitionManager::webinarignition_ar_field_translated_name( 'optPhone', $applang ),
        ),
        'optName'                                                                                => array(
            'field_key_name'  => 'optName',
            'field_key_label' => WebinarignitionManager::webinarignition_ar_field_translated_name( 'optName', $applang ),
        ),
        'optLName'                                                                               => array(
            'field_key_name'  => 'optLName',
            'field_key_label' => WebinarignitionManager::webinarignition_ar_field_translated_name( 'optLName', $applang ),
        ),
        WebinarignitionManager::webinarignition_ar_field_translated_name( 'optEmail', $applang ) => array(
            'field_key_name'  => 'optEmail',
            'field_key_label' => WebinarignitionManager::webinarignition_ar_field_translated_name( 'optEmail', $applang ),
        ),
        WebinarignitionManager::webinarignition_ar_field_translated_name( 'optPhone', $applang ) => array(
            'field_key_name'  => 'optPhone',
            'field_key_label' => WebinarignitionManager::webinarignition_ar_field_translated_name( 'optPhone', $applang ),
        ),
        WebinarignitionManager::webinarignition_ar_field_translated_name( 'optName', $applang )  => array(
            'field_key_name'  => 'optName',
            'field_key_label' => WebinarignitionManager::webinarignition_ar_field_translated_name( 'optName', $applang ),
        ),
        WebinarignitionManager::webinarignition_ar_field_translated_name( 'optLName', $applang ) => array(
            'field_key_name'  => 'optLName',
            'field_key_label' => WebinarignitionManager::webinarignition_ar_field_translated_name( 'optLName', $applang ),
        ),
    );
    $csv_field_labels = webinarignition_reh_wi_build_csv_field_label_map( $webinar_data );
    foreach ( $csv_field_labels as $field_key => $field_label ) {
        if ( '' !== $field_label && !isset( $change_name_fields[$field_label] ) ) {
            $change_name_fields[$field_label] = array(
                'field_key_name'  => $field_key,
                'field_key_label' => $field_label,
            );
        }
    }
    foreach ( $arfield_data as $field_name => $field ) {
        if ( isset( $change_name_fields[$field_name] ) ) {
            $field_label = $change_name_fields[$field_name]['field_key_label'];
            $field_value = sanitize_text_field( $field );
            $field_name = $change_name_fields[$field_name]['field_key_name'];
        } else {
            $field_label = sanitize_text_field( $field_name );
            $field_value = sanitize_text_field( $field );
        }
        $arfields_array[$field_name] = array(
            'label' => $field_label,
            'value' => $field_value,
        );
        $salutation = ( isset( $arfields_array['optSalutation'] ) ? sanitize_text_field( $arfields_array['optSalutation']['value'] ) : '' );
        $first_name = ( isset( $arfields_array['optFName'] ) ? sanitize_text_field( $arfields_array['optFName']['value'] ) : (( isset( $arfields_array['optName']['value'] ) ? sanitize_text_field( $arfields_array['optName']['value'] ) : '' )) );
        $last_name = ( isset( $arfields_array['optLName'] ) ? sanitize_text_field( $arfields_array['optLName']['value'] ) : '' );
        $field_value = trim( implode( ' ', array_filter( [$salutation, $first_name, $last_name] ) ) );
        $arfields_array['full_name'] = array(
            'label' => 'full_name',
            'value' => $field_value,
        );
        // If salutation is
    }
    $first_name = ( isset( $arfields_array['optFName'] ) ? sanitize_text_field( $arfields_array['optFName']['value'] ) : (( isset( $arfields_array['optName']['value'] ) ? sanitize_text_field( $arfields_array['optName']['value'] ) : '' )) );
    $last_name = ( isset( $arfields_array['optLName'] ) ? sanitize_text_field( $arfields_array['optLName']['value'] ) : '' );
    $lead_name = trim( implode( ' ', array_filter( [$first_name, $last_name] ) ) );
    if ( !empty( $webinar_data->webinar_lang ) ) {
        $applang = $webinar_data->webinar_lang;
        switch_to_locale( $applang );
        unload_textdomain( 'webinar-ignition' );
        load_textdomain( 'webinar-ignition', WEBINARIGNITION_PATH . 'languages/webinar-ignition-' . $applang . '.mo' );
    }
    if ( !empty( $webinar_data->time_format ) && ('12hour' === $webinar_data->time_format || '24hour' === $webinar_data->time_format) ) {
        $webinar_data->time_format = get_option( 'time_format', 'H:i' );
    }
    $time_format = $webinar_data->time_format;
    $is_lead_protected = wi_is_lead_id_protected();
    global $wpdb;
    $is_ajax = false;
    if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
        $is_ajax = true;
    }
    $table_db_name = $wpdb->prefix . 'webinarignition_leads';
    if ( $is_lead_protected ) {
        $lead = $wpdb->get_row( $wpdb->prepare( "SELECT hash_ID AS ID FROM {$table_db_name} WHERE email = %s AND app_id = %d", $post_input['email'], $post_input['id'] ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    } else {
        $lead = $wpdb->get_row( $wpdb->prepare( "SELECT ID FROM {$table_db_name} WHERE email = %s AND app_id = %d", $post_input['email'], $post_input['id'] ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }
    if ( $lead ) {
        return 'duplicate';
        $lead_id = ( isset( $lead->hash_ID ) ? $lead->hash_ID : $lead->ID );
        $is_unsubscribed_to_all = update_option( 'lead_data_restricted_mails' . $post_input['email'], false );
        $webinar_restricted_emails = get_option( 'webinar_data_restricted_mails' . $post_input['id'], array() );
        if ( in_array( $post_input['email'], $webinar_restricted_emails ) ) {
            $key = array_search( $post_input['email'], $webinar_restricted_emails );
            if ( $key !== false ) {
                unset($webinar_restricted_emails[$key]);
            }
            update_option( 'webinar_data_restricted_mails' . $post_input['id'], $webinar_restricted_emails );
        }
        $deleted = $wpdb->delete( $table_db_name, [
            'email'  => $post_input['email'],
            'app_id' => $post_input['id'],
        ], ['%s', '%s'] );
        $lead = NULL;
    }
    if ( $lead ) {
        wp_send_json( $lead->ID );
    }
    $data = array(
        'app_id'              => intval( $post_input['id'] ),
        'name'                => $lead_name,
        'email'               => $post_input['email'],
        'phone'               => $post_input['phone'],
        'trk3'                => $post_input['ip'],
        'lead_browser_and_os' => $post_input['timezone'],
        'event'               => 'No',
        'replay'              => 'No',
        'created'             => $post_input['created_date'],
        'lead_status'         => $post_input['attended'],
        'gdpr_data'           => $post_input['gdpr_data'],
    );
    $wpdb->insert( $table_db_name, $data );
    $out = $wpdb->insert_id;
    $hash_ID = sha1( $post_input['id'] . $post_input['email'] . $out );
    $wpdb->update( $table_db_name, array(
        'hash_ID' => $hash_ID,
    ), array(
        'ID' => $out,
    ) );
    $lead_meta = $arfields_array;
    if ( !empty( $lead_meta ) ) {
        $lead_meta = WebinarignitionLeadsManager::webinarignition_fix_opt_name( $lead_meta );
        WebinarignitionLeadsManager::webinarignition_update_lead_meta(
            $out,
            'wiRegForm',
            serialize( $lead_meta ),
            'live'
        );
        WebinarignitionLeadsManager::webinarignition_update_lead_meta(
            $out,
            'wiRegForm_' . $post_input['id'],
            serialize( $lead_meta ),
            'live'
        );
        /**
         * Action Hook: webinarignition_live_lead_added
         *
         * @param int $webinar_id Webinar ID for which the lead was added
         * @param int $lead_id Lead ID which was added
         * @param array $lead_metadata Associated lead metadata
         */
        $webhook_lead_data = array();
        foreach ( $lead_meta as $lead_meta_key => $lead_meta_value ) {
            if ( is_array( $lead_meta_value ) ) {
                $webhook_lead_data[$lead_meta_key] = $lead_meta_value['value'];
            }
        }
        do_action(
            'webinarignition_lead_added',
            absint( $post_input['id'] ),
            $out,
            $webhook_lead_data
        );
        do_action(
            'webinarignition_live_lead_added',
            absint( $post_input['id'] ),
            $out,
            $webhook_lead_data
        );
        // do_action( 'webinarignition_lead_status_changed', 'attended', $out, absint( $post_input['id'] ) );
    }
    //end if
    do_action(
        'webinarignition_lead_imported',
        $out,
        $data,
        $lead_meta
    );
    do_action( 'webinarignition_lead_created', $out, $table_db_name );
    $lead_details_string = "Name: {$post_input['name']}\nEmail: {$post_input['email']}\n";
    if ( isset( $post_input['phone'] ) && 'undefined' !== $post_input['phone'] ) {
        $lead_details_string .= "Phone: {$post_input['phone']}";
    }
    // registration email has been disabled in notification settings
    if ( 'off' === $webinar_data->email_signup ) {
        WebinarIgnition_Logs::add( __( 'New Lead Added', 'webinar-ignition' ) . "\n{$lead_details_string}\n\n" . __( 'Not sending registration email (DISABLED)', 'webinar-ignition' ), $post_input['id'], WebinarIgnition_Logs::LIVE_EMAIL );
        global $wi_csv_bulk_import_active;
        if ( !empty( $wi_csv_bulk_import_active ) ) {
            return $out;
        }
        if ( $is_lead_protected ) {
            echo esc_html( $hash_ID );
        } else {
            echo esc_attr( $out );
        }
        die;
    }
    WebinarIgnition_Logs::add( __( 'New Lead Added', 'webinar-ignition' ) . "\n\${$lead_details_string}\n\n" . __( 'Firing registration email', 'webinar-ignition' ), $post_input['id'], WebinarIgnition_Logs::LIVE_EMAIL );
    if ( function_exists( 'wi_lead_mail_send_live_signup' ) ) {
        wi_lead_mail_send_live_signup( $out, (int) $post_input['id'] );
    }
    if ( !empty( $webinar_data->webinar_lang ) ) {
        restore_previous_locale();
    }
    global $wi_csv_bulk_import_active;
    if ( !empty( $wi_csv_bulk_import_active ) ) {
        return $out;
    }
}

add_action( 'wp_ajax_reh_wi_handle_csv_preview', 'reh_wi_handle_csv_preview_callback' );
function webinarignition_reh_wi_build_csv_field_label_map(  $webinar_data  ) {
    $field_labels = array();
    if ( empty( $webinar_data ) || !is_object( $webinar_data ) || empty( $webinar_data->ar_fields_order ) ) {
        return $field_labels;
    }
    $applang = ( isset( $webinar_data->webinar_lang ) ? $webinar_data->webinar_lang : '' );
    foreach ( $webinar_data->ar_fields_order as $_field ) {
        $field_name = '';
        switch ( $_field ) {
            case 'ar_name':
                $field_name = 'optName';
                $label = $webinar_data->lp_optin_name ?? WebinarignitionManager::webinarignition_ar_field_translated_name( 'optName', $applang );
                break;
            case 'ar_lname':
                $field_name = 'optLName';
                $label = WebinarignitionManager::webinarignition_ar_field_translated_name( 'optLName', $applang );
                break;
            case 'ar_email':
                $field_name = 'optEmail';
                $label = $webinar_data->lp_optin_email ?? WebinarignitionManager::webinarignition_ar_field_translated_name( 'optEmail', $applang );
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
                $label = $webinar_data->{$label_property} ?? 'Custom Field ' . $index;
                break;
            case 'ar_privacy_policy':
                $field_name = 'optGDPR_PP';
                $label = ( !empty( $webinar_data->lp_optin_privacy_policy ) ? $webinar_data->lp_optin_privacy_policy : __( 'Have read and understood our Privacy Policy', 'webinar-ignition' ) );
                break;
            case 'ar_terms_and_conditions':
                $field_name = 'optGDPR_TC';
                $label = ( !empty( $webinar_data->lp_optin_terms_and_conditions ) ? $webinar_data->lp_optin_terms_and_conditions : __( 'Accept our Terms & Conditions', 'webinar-ignition' ) );
                break;
            case 'ar_mailing_list':
                $field_name = 'optGDPR_ML';
                $label = ( !empty( $webinar_data->lp_optin_mailing_list ) ? $webinar_data->lp_optin_mailing_list : __( 'Want to be added to our mailing list', 'webinar-ignition' ) );
                break;
            default:
                break;
        }
        if ( '' !== $field_name ) {
            $field_labels[$field_name] = trim( wp_strip_all_tags( $label ) );
        }
    }
    if ( !isset( $field_labels['webinar_timezone'] ) ) {
        $field_labels['webinar_timezone'] = 'webinar_timezone';
    }
    return $field_labels;
}

function webinarignition_reh_wi_normalize_csv_mapping(  $mapping, $webinar_data  ) {
    $normalized = array();
    if ( !is_array( $mapping ) ) {
        return $normalized;
    }
    $field_labels = webinarignition_reh_wi_build_csv_field_label_map( $webinar_data );
    $label_to_key = array();
    foreach ( $field_labels as $field_key => $label ) {
        if ( '' !== $label ) {
            $label_to_key[$label] = $field_key;
        }
    }
    foreach ( $mapping as $map_key => $csv_column ) {
        $csv_column = sanitize_text_field( $csv_column );
        if ( '' === $csv_column ) {
            continue;
        }
        if ( isset( $field_labels[$map_key] ) ) {
            $normalized[$map_key] = $csv_column;
        } elseif ( isset( $label_to_key[$map_key] ) ) {
            $normalized[$label_to_key[$map_key]] = $csv_column;
        } else {
            $normalized[sanitize_key( $map_key )] = $csv_column;
        }
    }
    return $normalized;
}

function webinarignition_reh_wi_current_user_can_import_csv(  $webinar_data = null  ) {
    if ( current_user_can( 'manage_options' ) ) {
        return true;
    }
    if ( !is_user_logged_in() || empty( $webinar_data ) || !is_object( $webinar_data ) ) {
        return false;
    }
    if ( function_exists( 'wi_user_can_access_live_console' ) ) {
        return wi_user_can_access_live_console( $webinar_data );
    }
    return false;
}

function webinarignition_ajax_current_user_can_live_console(  $webinar_data = null  ) {
    if ( !is_object( $webinar_data ) ) {
        return false;
    }
    if ( current_user_can( 'manage_options' ) ) {
        return true;
    }
    if ( function_exists( 'wi_current_user_can_live_host_controls' ) && wi_current_user_can_live_host_controls() ) {
        return true;
    }
    if ( function_exists( 'wi_user_can_access_live_console' ) ) {
        return wi_user_can_access_live_console( $webinar_data );
    }
    return false;
}

function webinarignition_reh_wi_normalize_csv_text(  $csv_data  ) {
    if ( !is_string( $csv_data ) || '' === $csv_data ) {
        return '';
    }
    if ( 0 === strpos( $csv_data, "﻿" ) ) {
        $csv_data = substr( $csv_data, 3 );
    }
    $csv_data = str_replace( array("\r\n", "\r"), "\n", $csv_data );
    return trim( $csv_data );
}

function webinarignition_reh_wi_parse_csv_lines(  $csv_data  ) {
    $csv_data = webinarignition_reh_wi_normalize_csv_text( $csv_data );
    if ( '' === $csv_data ) {
        return array();
    }
    $lines = explode( "\n", $csv_data );
    return array_values( array_filter( $lines, function ( $line ) {
        return '' !== trim( $line );
    } ) );
}

function webinarignition_reh_wi_trim_csv_row(  $row  ) {
    if ( !is_array( $row ) ) {
        return array();
    }
    return array_map( function ( $value ) {
        return ( is_string( $value ) ? trim( $value ) : $value );
    }, $row );
}

function webinarignition_reh_wi_validate_csv_import_file_path(  $target_path  ) {
    if ( empty( $target_path ) ) {
        return false;
    }
    $real_target_path = realpath( $target_path );
    if ( false === $real_target_path || !is_file( $real_target_path ) ) {
        return false;
    }
    $uploads = wp_upload_dir();
    if ( !empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
        return false;
    }
    $real_upload_base = realpath( $uploads['basedir'] );
    if ( false === $real_upload_base ) {
        return false;
    }
    $normalized_target = wp_normalize_path( $real_target_path );
    $normalized_base = trailingslashit( wp_normalize_path( $real_upload_base ) );
    if ( 0 !== strpos( $normalized_target, $normalized_base ) ) {
        return false;
    }
    if ( 'csv' !== strtolower( pathinfo( $normalized_target, PATHINFO_EXTENSION ) ) ) {
        return false;
    }
    return $normalized_target;
}

function reh_wi_handle_csv_preview_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
    }
    $preview_app_id = absint( wp_unslash( $_POST['id'] ?? 0 ) );
    $preview_webinar_data = ( $preview_app_id ? WebinarignitionManager::webinarignition_get_webinar_data( $preview_app_id ) : null );
    if ( !webinarignition_reh_wi_current_user_can_import_csv( $preview_webinar_data ) ) {
        wp_send_json_error( [
            'message' => 'Insufficient permissions.',
        ], 403 );
    }
    if ( !isset( $_FILES['csv_file'] ) ) {
        wp_send_json_error( [
            'message' => 'No CSV file provided.',
        ] );
    }
    require_once ABSPATH . 'wp-admin/includes/file.php';
    $uploadedfile = $_FILES['csv_file'];
    $upload_overrides = [
        'test_form' => false,
    ];
    $movefile = wp_handle_upload( $uploadedfile, $upload_overrides );
    if ( $movefile && !isset( $movefile['error'] ) ) {
        WP_Filesystem();
        global $wp_filesystem;
        $target_path = webinarignition_reh_wi_validate_csv_import_file_path( $movefile['file'] );
        if ( empty( $target_path ) ) {
            wp_send_json_error( [
                'message' => 'Invalid CSV file path.',
            ], 400 );
        }
        $csv_data = $wp_filesystem->get_contents( $target_path );
        $lines = webinarignition_reh_wi_parse_csv_lines( $csv_data );
        $first_line = $lines[0] ?? '';
        $preview_row = ( isset( $lines[1] ) ? webinarignition_reh_wi_trim_csv_row( str_getcsv( $lines[1] ) ) : array() );
        $headers = webinarignition_reh_wi_trim_csv_row( str_getcsv( $first_line ) );
        wp_send_json_success( [
            'headers'     => $headers,
            'file'        => $target_path,
            'preview_row' => $preview_row,
        ] );
    }
    wp_send_json_error( [
        'message' => 'Failed to upload and read CSV.',
    ] );
}

add_action( 'wp_ajax_reh_wi_handle_csv_upload_mapped', 'webinarignition_reh_wi_handle_csv_upload_mapped_callback' );
function webinarignition_reh_wi_handle_csv_upload_mapped_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( 'Invalid security token' );
    }
    global $wpdb;
    $app_id = absint( wp_unslash( $_POST['id'] ?? 0 ) );
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $app_id );
    if ( empty( $webinar_data ) || !is_object( $webinar_data ) ) {
        wp_send_json_error( 'Invalid webinar.' );
    }
    if ( !webinarignition_reh_wi_current_user_can_import_csv( $webinar_data ) ) {
        wp_send_json_error( [
            'message' => 'Insufficient permissions.',
        ], 403 );
    }
    $applang = $webinar_data->webinar_lang;
    $time_format = $webinar_data->time_format;
    $date_format = ( !empty( $webinar_data->date_format ) ? $webinar_data->date_format : 'l, F j, Y' );
    $target_path = webinarignition_reh_wi_validate_csv_import_file_path( sanitize_text_field( wp_unslash( $_POST['file'] ?? '' ) ) );
    if ( empty( $target_path ) ) {
        wp_send_json_error( [
            'message' => 'Invalid CSV file path.',
        ], 400 );
    }
    $raw_mapping = ( isset( $_POST['mapping'] ) && is_array( $_POST['mapping'] ) ? wp_unslash( $_POST['mapping'] ) : array() );
    $mapping = webinarignition_reh_wi_normalize_csv_mapping( $raw_mapping, $webinar_data );
    if ( empty( $mapping ) ) {
        wp_send_json_error( [
            'message' => 'No CSV columns mapped.',
        ], 400 );
    }
    $table_db_name = $wpdb->prefix . 'webinarignition_leads';
    WP_Filesystem();
    global $wp_filesystem;
    if ( $wp_filesystem->exists( $target_path ) ) {
        $csv_data = $wp_filesystem->get_contents( $target_path );
        $lines = webinarignition_reh_wi_parse_csv_lines( $csv_data );
        if ( count( $lines ) < 2 ) {
            wp_send_json_error( 'CSV contains no data.' );
        }
        // Read header and rows
        $headers = webinarignition_reh_wi_trim_csv_row( str_getcsv( $lines[0] ) );
        $data_lines = array_slice( $lines, 1 );
        $mapped_indexes = [];
        foreach ( $headers as $index => $header ) {
            $header = trim( $header );
            if ( $header === '' ) {
                unset($headers[$index]);
                continue;
            }
            $matched_field_key = array_search( $header, $mapping, true );
            if ( false !== $matched_field_key && '' !== $matched_field_key ) {
                $headers[$index] = $matched_field_key;
                $mapped_indexes[] = $index;
            } else {
                unset($headers[$index]);
            }
        }
        // Reindex headers to ensure array_combine works correctly
        $headers = array_values( $headers );
        $mapped_indexes = array_values( $mapped_indexes );
        unset($header);
        // break reference
        global $wi_csv_bulk_import_active;
        $wi_csv_bulk_import_active = true;
        $import_stats = array(
            'imported'            => 0,
            'skipped_duplicate'   => 0,
            'skipped_empty_email' => 0,
            'skipped_malformed'   => 0,
        );
        $csv_array = array();
        // new code
        $fields_to_extract = array(
            'Registration date',
            'Attended',
            'optName',
            'optEmail',
            'optPhone',
            'optLName',
            'webinar_timezone',
            WebinarignitionManager::webinarignition_ar_field_translated_name( 'optEmail', $applang ),
            WebinarignitionManager::webinarignition_ar_field_translated_name( 'optPhone', $applang ),
            WebinarignitionManager::webinarignition_ar_field_translated_name( 'optName', $applang ),
            WebinarignitionManager::webinarignition_ar_field_translated_name( 'optLName', $applang )
        );
        $fields_to_extract = array_values( array_unique( $fields_to_extract ) );
        foreach ( $lines as $index => $line ) {
            $row = webinarignition_reh_wi_trim_csv_row( str_getcsv( $line ) );
            // First row: set headers
            if ( $index === 0 ) {
                continue;
            }
            // Skip rows that are empty or all values are empty after trimming
            if ( empty( array_filter( $row, function ( $value ) {
                return trim( $value ) !== '';
            } ) ) ) {
                continue;
            }
            // Only keep the values that correspond to mapped headers
            $filtered_values = [];
            foreach ( $mapped_indexes as $i => $original_index ) {
                $filtered_values[] = ( isset( $row[$original_index] ) ? $row[$original_index] : '' );
            }
            if ( count( $headers ) !== count( $filtered_values ) ) {
                $import_stats['skipped_malformed']++;
                continue;
            }
            $full_row = array_combine( $headers, $filtered_values );
            if ( false === $full_row ) {
                $import_stats['skipped_malformed']++;
                continue;
            }
            // Remove core fields from full_row to get all remaining values
            $all_row = $full_row;
            unset($all_row['Registration date'], $all_row['Attended']);
            // Create filtered_row with selected fields
            $filtered_row = [];
            foreach ( $fields_to_extract as $field ) {
                $filtered_row[$field] = ( isset( $full_row[$field] ) ? $full_row[$field] : '' );
            }
            $filtered_row['app_id'] = $app_id;
            // Add app_id to filtered_row
            $import_result = webinarignition_live_lead_import( $filtered_row, $all_row );
            if ( 'duplicate' === $import_result ) {
                $import_stats['skipped_duplicate']++;
            } elseif ( 'skipped_empty' === $import_result ) {
                $import_stats['skipped_empty_email']++;
            } elseif ( is_numeric( $import_result ) && (int) $import_result > 0 ) {
                $import_stats['imported']++;
            }
        }
        $wi_csv_bulk_import_active = false;
        if ( file_exists( $target_path ) ) {
            wp_delete_file( $target_path );
        }
        wp_send_json_success( $import_stats );
    } else {
        wp_send_json_error( 'Failed to read the CSV file.' );
    }
}

// Add CSV Lead
add_action( 'wp_ajax_webinarignition_import_csv_leads', 'webinarignition_import_csv_leads_callback' );
function webinarignition_import_csv_leads_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    $post_input = array(
        'id'  => absint( filter_input( INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT ) ),
        'csv' => wp_kses_post( filter_input( INPUT_POST, 'csv' ) ),
    );
    global $wpdb;
    $app_id = (int) sanitize_text_field( $post_input['id'] );
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $app_id );
    if ( !webinarignition_reh_wi_current_user_can_import_csv( ( is_object( $webinar_data ) ? $webinar_data : null ) ) ) {
        wp_send_json_error( array(
            'message' => 'Insufficient permissions',
        ), 403 );
        exit;
    }
    $time_format = $webinar_data->time_format;
    $date_format = ( !empty( $webinar_data->date_format ) ? $webinar_data->date_format : 'l, F j, Y' );
    // Normalize line endings
    $csv_string = str_replace( array("\r\n", "\r"), "\n", $post_input['csv'] );
    // Split into lines
    $lines = explode( "\n", $csv_string );
    // Parse each line as CSV
    $leads = array();
    foreach ( $lines as $line ) {
        if ( trim( $line ) === '' ) {
            continue;
        }
        // skip empty lines
        $leads[] = str_getcsv( $line );
    }
    $table_db_name = $wpdb->prefix . 'webinarignition_leads';
    foreach ( $leads as $key => $lead ) {
        $name = ( isset( $lead[0] ) ? trim( $lead[0] ) : '' );
        $email = ( isset( $lead[1] ) ? trim( $lead[1] ) : '' );
        ( isset( $lead[2] ) ? $phone = trim( $lead[2] ) : ($phone = '') );
        if ( 'email' === strtolower( $email ) ) {
            continue;
        }
        $lead = $wpdb->get_row( $wpdb->prepare( "SELECT ID FROM {$table_db_name} WHERE email = %s AND app_id = %d", $email, $app_id ) );
        if ( $lead ) {
            $is_unsubscribed_to_all = update_option( 'lead_data_restricted_mails' . $email, false );
            $webinar_restricted_emails = get_option( 'webinar_data_restricted_mails' . $app_id, array() );
            if ( in_array( $email, $webinar_restricted_emails ) ) {
                $key = array_search( $email, $webinar_restricted_emails );
                if ( $key !== false ) {
                    unset($webinar_restricted_emails[$key]);
                }
                update_option( 'webinar_data_restricted_mails' . $app_id, $webinar_restricted_emails );
            }
            $deleted = $wpdb->delete( $table_db_name, [
                'email'  => $email,
                'app_id' => $app_id,
            ], ['%s', '%s'] );
        }
        $wpdb->query( $wpdb->prepare(
            "INSERT INTO {$table_db_name}\n\t\t\t(app_id, name, email, phone, trk1, trk3, event, replay, created)\n\t\t\tVALUES (%d, %s, %s, %s, %s, %s, %s, %s, %s)",
            intval( $app_id ),
            sanitize_text_field( $name ),
            sanitize_email( $email ),
            sanitize_text_field( $phone ),
            'import',
            '-',
            'No',
            'No',
            gmdate( 'F j, Y' )
        ) );
        $new_lead_id = $wpdb->insert_id;
        $hash_ID = sha1( $app_id . $email . $new_lead_id );
        $wpdb->query( $wpdb->prepare( "UPDATE {$table_db_name} SET hash_ID = %s WHERE ID = %d", $hash_ID, $new_lead_id ) );
        do_action(
            'webinarignition_lead_added',
            absint( $app_id ),
            $new_lead_id,
            array()
        );
        do_action(
            'webinarignition_live_lead_added',
            absint( $app_id ),
            $new_lead_id,
            array()
        );
        do_action( 'webinarignition_auto_register_import', absint( $app_id ), $new_lead_id );
        // do_action( 'webinarignition_lead_status_changed', 'attended', $new_lead_id, absint( $app_id ) );
        do_action( 'webinarignition_lead_created', $new_lead_id, $table_db_name );
        if ( function_exists( 'wi_lead_mail_send_live_signup' ) ) {
            wi_lead_mail_send_live_signup( $new_lead_id, $app_id );
        }
    }
    //end foreach
    die;
}

add_action( 'wp_ajax_wi_show_logs_get', 'webinarignition_ajax_show_logs' );
function webinarignition_ajax_show_logs() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    if ( !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [
            'message' => 'Insufficient permissions',
        ], 403 );
        exit;
    }
    $campaign_id = sanitize_text_field( filter_input( INPUT_POST, 'campaign_id' ) );
    $page = sanitize_text_field( filter_input( INPUT_POST, 'page' ) );
    $webinar = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
    $log_types = array(WebinarIgnition_Logs::LIVE_EMAIL, WebinarIgnition_Logs::LIVE_SMS);
    if ( webinarignition_is_auto( $webinar ) ) {
        $log_types = array(WebinarIgnition_Logs::AUTO_EMAIL, WebinarIgnition_Logs::AUTO_SMS);
        $webinar->webinar_timezone = false;
    }
    webinarignition_show_logs(
        $webinar->id,
        $log_types,
        $page,
        $webinar->timezone
    );
    die;
}

add_action( 'wp_ajax_wi_delete_logs', 'webinarignition_ajax_delete_logs' );
function webinarignition_ajax_delete_logs() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    if ( !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [
            'message' => 'Insufficient permissions',
        ], 403 );
        exit;
    }
    $campaign_id = sanitize_text_field( filter_input( INPUT_POST, 'campaign_id' ) );
    $logs = WebinarIgnition_Logs::webinarignition_deleteCampaignLogs( $campaign_id );
    return $logs;
}

function webinarignition_show_logs(
    $id,
    $log_types,
    $page,
    $timezone = false
) {
    $logs = WebinarIgnition_Logs::webinarignition_getLogs(
        $id,
        $log_types,
        $page,
        $timezone
    );
    ?>
	<table>
		<tr>
			<th>Date</th>
			<th>Message</th>
		</tr>
		<?php 
    foreach ( $logs as $log ) {
        ?>
			<tr>
				<td><?php 
        echo esc_html( $log->date );
        ?></td>
				<td><?php 
        echo nl2br( esc_attr( $log->message ) );
        ?></td>
			</tr>
		<?php 
    }
    ?>
	</table>
	<?php 
    WebinarIgnition_Logs::webinarignition_pagination( $id );
    ?>
	<?php 
    if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
        die;
    }
}

if ( !function_exists( 'webinarignition_cta_placeholder_value' ) ) {
    function webinarignition_cta_placeholder_value(  $lead_meta_data, $key, $fallback = ''  ) {
        if ( isset( $lead_meta_data[$key]['value'] ) ) {
            $value = sanitize_text_field( (string) $lead_meta_data[$key]['value'] );
            if ( '' !== $value ) {
                return $value;
            }
        }
        return sanitize_text_field( (string) $fallback );
    }

}
if ( !function_exists( 'wi_cta_get_placeholder_replacements' ) ) {
    /**
     * Build escaped CTA placeholder token map for one lead (no {LINK} expansion).
     *
     * @param object      $webinar_data Webinar object.
     * @param object|null $lead         Lead row.
     * @param array       $lead_meta_data Registration meta.
     * @return array{replacements: array, webinar_url: string}
     */
    function wi_cta_get_placeholder_replacements(  $webinar_data, $lead, $lead_meta_data = array()  ) {
        $replacements = array();
        $webinar_url = '';
        if ( !is_object( $webinar_data ) ) {
            return array(
                'replacements' => $replacements,
                'webinar_url'  => $webinar_url,
            );
        }
        $wi_host_preview_identity = null;
        if ( function_exists( 'wi_host_wp_profile_lead_for_cta' ) ) {
            $wi_host_preview_identity = wi_host_wp_profile_lead_for_cta( $webinar_data );
        }
        if ( !is_object( $wi_host_preview_identity ) && function_exists( 'wi_live_room_host_identity' ) ) {
            $wi_host_preview_identity = wi_live_room_host_identity( $webinar_data );
        }
        $wi_host_preview_active = function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active( $webinar_data );
        if ( !$wi_host_preview_active && function_exists( 'wi_has_real_participant_session' ) && wi_has_real_participant_session( $webinar_data ) ) {
            $wi_host_preview_identity = null;
            if ( function_exists( 'wi_lead_row_from_participant_session' ) ) {
                $wi_session_lead = wi_lead_row_from_participant_session( $webinar_data );
                if ( is_object( $wi_session_lead ) ) {
                    $lead = $wi_session_lead;
                }
            }
        } elseif ( is_object( $wi_host_preview_identity ) ) {
            $lead = $wi_host_preview_identity;
        }
        if ( empty( $lead_meta_data ) && is_object( $lead ) && function_exists( 'wi_cta_load_lead_regform_meta' ) ) {
            $lead_meta_data = wi_cta_load_lead_regform_meta( $lead, $webinar_data );
        }
        $lead_email = ( is_object( $lead ) && !empty( $lead->email ) ? sanitize_email( $lead->email ) : '' );
        if ( function_exists( 'wi_qa_is_synthetic_attendee_email' ) && wi_qa_is_synthetic_attendee_email( $lead_email ) ) {
            $lead_email = '';
        }
        $lead_name = ( is_object( $lead ) && !empty( $lead->name ) ? sanitize_text_field( (string) $lead->name ) : '' );
        $first_name = webinarignition_cta_placeholder_value( $lead_meta_data, 'optName', $lead_name );
        $last_name = webinarignition_cta_placeholder_value( $lead_meta_data, 'optLName', '' );
        $full_name = ( function_exists( 'wi_cta_placeholder_fullname' ) ? wi_cta_placeholder_fullname( $lead, $lead_meta_data, $webinar_data ) : $lead_name );
        if ( is_object( $wi_host_preview_identity ) ) {
            $user = wp_get_current_user();
            if ( $user && !empty( $user->ID ) ) {
                $host_first = ( isset( $user->first_name ) ? trim( sanitize_text_field( (string) $user->first_name ) ) : '' );
                $host_last = ( isset( $user->last_name ) ? trim( sanitize_text_field( (string) $user->last_name ) ) : '' );
                if ( '' !== $host_first ) {
                    $first_name = $host_first;
                }
                if ( '' !== $host_last ) {
                    $last_name = $host_last;
                }
                if ( '' === $full_name ) {
                    $full_name = ( function_exists( 'wi_get_wp_user_public_display_name' ) ? wi_get_wp_user_public_display_name( (int) $user->ID, trim( $host_first . ' ' . $host_last ) ) : trim( $host_first . ' ' . $host_last ) );
                }
                if ( '' === $lead_email && !empty( $user->user_email ) && is_email( $user->user_email ) ) {
                    $lead_email = sanitize_email( (string) $user->user_email );
                }
            }
        }
        $phone = preg_replace( '/\\s+/', '', webinarignition_cta_placeholder_value( $lead_meta_data, 'optPhone', '' ) );
        $reason = webinarignition_cta_placeholder_value( $lead_meta_data, 'optReason', '' );
        $salutation = webinarignition_cta_placeholder_value( $lead_meta_data, 'optSalutation', '' );
        $webinar_url = ( class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' ) : '' );
        $lead_hash = ( is_object( $lead ) && !empty( $lead->hash_ID ) ? sanitize_text_field( (string) $lead->hash_ID ) : '' );
        $wi_host_preview_ctx = is_object( $wi_host_preview_identity ) || is_object( $lead ) && !empty( $lead->wi_host_preview );
        if ( $wi_host_preview_ctx && !empty( $webinar_url ) ) {
            $webinar_url = add_query_arg( array(
                'live'    => '1',
                'webinar' => '1',
                'lid'     => '11111',
                'preview' => 'true',
            ), $webinar_url );
        } elseif ( !empty( $webinar_url ) && !empty( $lead_hash ) ) {
            $webinar_url = add_query_arg( array(
                'live'       => '1',
                'webinar'    => '1',
                'lid'        => $lead_hash,
                'watch_type' => 'live',
            ), $webinar_url );
        }
        $replacements = array(
            '{EMAIL}'       => esc_html( $lead_email ),
            '{FULLNAME}'    => esc_html( $full_name ),
            '{FIRSTNAME}'   => esc_html( $first_name ),
            '{LASTNAME}'    => esc_html( $last_name ),
            '{PHONENUM}'    => esc_html( $phone ),
            '{REASON}'      => esc_html( $reason ),
            '{SALUTATION}'  => esc_html( $salutation ),
            '{WEBINARURL}'  => esc_url( $webinar_url ),
            '{WEBINARDESC}' => esc_html( ( isset( $webinar_data->webinar_desc ) ? wp_strip_all_tags( (string) $webinar_data->webinar_desc ) : '' ) ),
            '{DATE}'        => esc_html( ( isset( $webinar_data->webinar_date ) ? sanitize_text_field( (string) $webinar_data->webinar_date ) : '' ) ),
            '{TITLE}'       => esc_html( ( isset( $webinar_data->webinarURLName2 ) ? sanitize_text_field( (string) $webinar_data->webinarURLName2 ) : '' ) ),
            '{HOST}'        => esc_html( ( isset( $webinar_data->webinar_host ) ? sanitize_text_field( (string) $webinar_data->webinar_host ) : '' ) ),
            '{LEAD_NAME}'   => esc_html( $lead_name ),
            '{NAME}'        => esc_html( $lead_name ),
        );
        for ($i = 1; $i <= 18; $i++) {
            $replacements['{CUSTOM' . $i . '}'] = esc_html( webinarignition_cta_placeholder_value( $lead_meta_data, 'optCustom_' . $i, '' ) );
        }
        return array(
            'replacements' => $replacements,
            'webinar_url'  => $webinar_url,
        );
    }

}
if ( !function_exists( 'webinarignition_cta_replace_placeholders' ) ) {
    function webinarignition_cta_replace_placeholders(
        $content,
        $webinar_data,
        $lead,
        $lead_meta_data = array(),
        $html_link = true
    ) {
        if ( null === $content || '' === $content || !is_object( $webinar_data ) ) {
            return $content;
        }
        $content = (string) $content;
        $ctx = wi_cta_get_placeholder_replacements( $webinar_data, $lead, $lead_meta_data );
        $content = strtr( $content, $ctx['replacements'] );
        if ( !empty( $ctx['webinar_url'] ) ) {
            if ( !function_exists( 'wi_email_replace_link_placeholders_in_body' ) ) {
                require_once WEBINARIGNITION_PATH . 'inc/wi-email-theme-colors.php';
            }
            $content = wi_email_replace_link_placeholders_in_body( $content, $ctx['webinar_url'], wp_validate_boolean( $html_link ) );
        }
        return $content;
    }

}
if ( !function_exists( 'wi_apply_cta_lead_map_to_string' ) ) {
    /**
     * Replace {TOKEN} placeholders (and URL-encoded variants) in CTA HTML/URLs.
     *
     * @param string $content HTML or URL string.
     * @param array  $map     Token => value map from wi_build_cta_lead_data_map().
     * @return string
     */
    function wi_apply_cta_lead_map_to_string(  $content, $map  ) {
        $content = (string) $content;
        if ( '' === $content || empty( $map ) || !is_array( $map ) ) {
            return $content;
        }
        uksort( $map, function ( $a, $b ) {
            return strlen( (string) $b ) - strlen( (string) $a );
        } );
        foreach ( $map as $token => $value ) {
            $token = (string) $token;
            $value = (string) $value;
            if ( '' === $token ) {
                continue;
            }
            $content = str_replace( $token, $value, $content );
            $content = str_replace( rawurlencode( $token ), rawurlencode( $value ), $content );
        }
        $email = ( isset( $map['{EMAIL}'] ) ? (string) $map['{EMAIL}'] : '' );
        $first = ( isset( $map['{FIRSTNAME}'] ) ? (string) $map['{FIRSTNAME}'] : '' );
        $last = ( isset( $map['{LASTNAME}'] ) ? (string) $map['{LASTNAME}'] : '' );
        $reason = ( isset( $map['{REASON}'] ) ? (string) $map['{REASON}'] : '' );
        $phone = ( isset( $map['{PHONENUM}'] ) ? (string) $map['{PHONENUM}'] : '' );
        if ( '' !== $email ) {
            $content = str_replace( 'e=EMAIL', 'e=' . rawurlencode( $email ), $content );
            $content = str_replace( 'e={EMAIL}', 'e=' . rawurlencode( $email ), $content );
            $content = str_replace( 'email=EMAIL', 'email=' . rawurlencode( $email ), $content );
            $content = str_replace( 'user_email=EMAIL', 'user_email=' . rawurlencode( $email ), $content );
        }
        if ( '' !== $first ) {
            $content = str_replace( 'n=FIRSTNAME', 'n=' . rawurlencode( $first ), $content );
            $content = str_replace( 'n={FIRSTNAME}', 'n=' . rawurlencode( $first ), $content );
            $content = str_replace( 'name=FIRSTNAME', 'name=' . rawurlencode( $first ), $content );
            $content = str_replace( 'user_firstname=FIRSTNAME', 'user_firstname=' . rawurlencode( $first ), $content );
        }
        if ( '' !== $last ) {
            $content = str_replace( 'lastname=LASTNAME', 'lastname=' . rawurlencode( $last ), $content );
            $content = str_replace( 'user_lastname=LASTNAME', 'user_lastname=' . rawurlencode( $last ), $content );
        }
        if ( '' !== $reason ) {
            $content = str_replace( 'r=REASON', 'r=' . rawurlencode( $reason ), $content );
            $content = str_replace( 'r={REASON}', 'r=' . rawurlencode( $reason ), $content );
        } else {
            $content = str_replace( array(
                'r=REASON',
                'r={REASON}',
                '&r=REASON',
                '&r={REASON}'
            ), array(
                'r=',
                'r=',
                '&r=',
                '&r='
            ), $content );
        }
        if ( '' !== $phone ) {
            $content = str_replace( 'phone=PHONENUM', 'phone=' . rawurlencode( $phone ), $content );
        }
        return $content;
    }

}
if ( !function_exists( 'wi_apply_cta_lead_map_to_cta_item' ) ) {
    /**
     * Apply lead placeholder map to one CTA payload row.
     *
     * @param array $cta CTA row.
     * @param array $map Token map.
     * @return array
     */
    function wi_apply_cta_lead_map_to_cta_item(  $cta, $map  ) {
        if ( !is_array( $cta ) || empty( $map ) ) {
            return $cta;
        }
        foreach ( array(
            'showHTML',
            'tab_text',
            'button_url',
            'button_text'
        ) as $field ) {
            if ( empty( $cta[$field] ) ) {
                continue;
            }
            $cta[$field] = wi_apply_cta_lead_map_to_string( (string) $cta[$field], $map );
        }
        return $cta;
    }

}
if ( !function_exists( 'wi_cta_collect_placeholder_tokens' ) ) {
    /**
     * Find unique {TOKEN} strings used in CTA template fields.
     *
     * @param array $strings Template field values.
     * @return array
     */
    function wi_cta_collect_placeholder_tokens(  $strings  ) {
        $haystack = implode( "\n", array_map( 'strval', (array) $strings ) );
        if ( '' === $haystack ) {
            return array();
        }
        $matches = array();
        if ( preg_match_all( '/\\{[A-Z0-9_:]+\\}/', $haystack, $matches ) && !empty( $matches[0] ) ) {
            return array_values( array_unique( $matches[0] ) );
        }
        return array();
    }

}
if ( !function_exists( 'wi_build_cta_lead_data_map' ) ) {
    /**
     * Server-built per-lead placeholder values for client-side substitution (data minimization).
     *
     * @param object      $webinar_data   Webinar object.
     * @param object|null $lead           Lead row.
     * @param array       $lead_meta_data Registration meta.
     * @param array       $shared_payload Shared CTA payload from wi_build_live_ctas_payload_shared().
     * @return array
     */
    function wi_build_cta_lead_data_map(
        $webinar_data,
        $lead,
        $lead_meta_data,
        $shared_payload
    ) {
        if ( !is_object( $webinar_data ) || !is_array( $shared_payload ) || empty( $shared_payload['live_ctas'] ) || !is_array( $shared_payload['live_ctas'] ) ) {
            return array();
        }
        $template_strings = array();
        foreach ( $shared_payload['live_ctas'] as $cta ) {
            if ( !is_array( $cta ) ) {
                continue;
            }
            foreach ( array(
                'showHTML',
                'tab_text',
                'button_url',
                'button_text',
                'response'
            ) as $field ) {
                if ( !empty( $cta[$field] ) ) {
                    $template_strings[] = (string) $cta[$field];
                }
            }
        }
        if ( is_object( $webinar_data ) && property_exists( $webinar_data, 'live_ctas' ) && is_array( $webinar_data->live_ctas ) ) {
            foreach ( $webinar_data->live_ctas as $raw_cta ) {
                if ( !is_array( $raw_cta ) ) {
                    continue;
                }
                foreach ( array(
                    'response',
                    'tab_text',
                    'button_url',
                    'button_text'
                ) as $field ) {
                    if ( !empty( $raw_cta[$field] ) ) {
                        $template_strings[] = (string) $raw_cta[$field];
                    }
                }
            }
        }
        $tokens = wi_cta_collect_placeholder_tokens( $template_strings );
        if ( empty( $tokens ) ) {
            return array();
        }
        $ctx = wi_cta_get_placeholder_replacements( $webinar_data, $lead, $lead_meta_data );
        $map = array();
        $link_tokens = array();
        foreach ( $tokens as $token ) {
            if ( 0 === strpos( $token, '{LINK' ) ) {
                $link_tokens[] = $token;
                continue;
            }
            if ( isset( $ctx['replacements'][$token] ) ) {
                $map[$token] = $ctx['replacements'][$token];
            }
        }
        if ( !empty( $link_tokens ) && !empty( $ctx['webinar_url'] ) ) {
            if ( !function_exists( 'wi_email_replace_link_placeholders_in_body' ) ) {
                require_once WEBINARIGNITION_PATH . 'inc/wi-email-theme-colors.php';
            }
            foreach ( $link_tokens as $link_token ) {
                $map[$link_token] = wi_email_replace_link_placeholders_in_body( $link_token, $ctx['webinar_url'], true );
            }
        }
        return $map;
    }

}
if ( !function_exists( 'wi_get_live_cta_inline_seed_for_lead' ) ) {
    /**
     * Inline CTA seed payload for participant live-room pages (PII-free template + per-lead map).
     *
     * @param object      $webinar_data Webinar object.
     * @param string      $lead_id      Lead hash or id.
     * @param object|null $lead         Lead row when already loaded.
     * @return array{initial_live_ctas?: array, cta_lead_data?: array}
     */
    function wi_get_live_cta_inline_seed_for_lead(  $webinar_data, $lead_id = '', $lead = null  ) {
        $seed = array();
        if ( !is_object( $webinar_data ) || empty( $webinar_data->id ) || !function_exists( 'wi_get_live_ctas_shared_payload_cached' ) ) {
            return $seed;
        }
        $wi_cta_seed_preview = isset( $_GET['preview'] );
        $wi_webinar_closed_for_seed = property_exists( $webinar_data, 'webinar_switch' ) && !empty( $webinar_data->webinar_switch ) && 'live' !== (string) $webinar_data->webinar_switch && !$wi_cta_seed_preview;
        if ( $wi_webinar_closed_for_seed ) {
            return $seed;
        }
        $wi_shared_cta_payload = wi_get_live_ctas_shared_payload_cached( absint( $webinar_data->id ) );
        if ( empty( $wi_shared_cta_payload ) || !is_array( $wi_shared_cta_payload ) || isset( $wi_shared_cta_payload['webinar_closed'] ) && 'YES' === $wi_shared_cta_payload['webinar_closed'] ) {
            return $seed;
        }
        $seed['initial_live_ctas'] = $wi_shared_cta_payload;
        $lead_id = trim( (string) $lead_id );
        if ( '' === $lead_id || !function_exists( 'wi_build_cta_lead_data_map' ) ) {
            return $seed;
        }
        $wi_seed_lead = null;
        $wi_seed_lead_meta = array();
        if ( '' !== $lead_id && function_exists( 'webinarignition_get_lead_info' ) ) {
            $wi_seed_lead = webinarignition_get_lead_info( $lead_id, $webinar_data, false );
        }
        if ( !$wi_seed_lead && is_object( $lead ) ) {
            $wi_seed_lead = $lead;
        }
        if ( !$wi_seed_lead && function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active( $webinar_data ) && function_exists( 'wi_live_room_host_identity' ) ) {
            $wi_seed_lead = wi_live_room_host_identity( $webinar_data );
        }
        if ( !$wi_seed_lead && function_exists( 'wi_host_wp_profile_lead_for_cta' ) ) {
            $wi_seed_lead = wi_host_wp_profile_lead_for_cta( $webinar_data );
        }
        if ( !$wi_seed_lead && function_exists( 'wi_lead_row_from_participant_session' ) ) {
            $wi_seed_lead = wi_lead_row_from_participant_session( $webinar_data );
        }
        if ( $wi_seed_lead && function_exists( 'wi_hydrate_lead_row_for_display' ) ) {
            $wi_seed_lead = wi_hydrate_lead_row_for_display( $wi_seed_lead, $webinar_data );
        }
        if ( $wi_seed_lead && function_exists( 'wi_cta_load_lead_regform_meta' ) ) {
            $wi_seed_lead_meta = wi_cta_load_lead_regform_meta( $wi_seed_lead, $webinar_data );
        }
        $seed['cta_lead_data'] = wi_build_cta_lead_data_map(
            $webinar_data,
            $wi_seed_lead,
            $wi_seed_lead_meta,
            $wi_shared_cta_payload
        );
        return $seed;
    }

}
function wi_get_live_cta_front_cta_id(  $live_ctas  ) {
    if ( !is_array( $live_ctas ) ) {
        return 0;
    }
    $front_cta_id = 0;
    $front_seq = -1;
    foreach ( $live_ctas as $cta_id => $cta ) {
        if ( empty( $cta['air_toggle'] ) || 'on' !== (string) $cta['air_toggle'] || empty( $cta['cta_position'] ) || 'outer' !== (string) $cta['cta_position'] ) {
            continue;
        }
        $seq = ( isset( $cta['wi_activated_seq'] ) ? absint( $cta['wi_activated_seq'] ) : 0 );
        $id = absint( $cta_id );
        if ( $seq > $front_seq || $seq === $front_seq && $id > $front_cta_id ) {
            $front_seq = $seq;
            $front_cta_id = $id;
        }
    }
    return $front_cta_id;
}

if ( !function_exists( 'wi_get_cta_last_changed_action' ) ) {
    /**
     * Map last-changed option to client action hint (reload vs toggle).
     *
     * @param array $last_changed Stored webinarignition_cta_last_changed_* row.
     * @return string reload|toggle|''
     */
    function wi_get_cta_last_changed_action(  $last_changed  ) {
        if ( !is_array( $last_changed ) ) {
            return '';
        }
        if ( isset( $last_changed['change_type'] ) && 'reload' === sanitize_key( (string) $last_changed['change_type'] ) ) {
            return 'reload';
        }
        if ( isset( $last_changed['new_state'] ) && '' !== sanitize_key( (string) $last_changed['new_state'] ) ) {
            return 'toggle';
        }
        return '';
    }

}
if ( !function_exists( 'wi_cta_prepare_show_html_before_placeholders' ) ) {
    /**
     * Normalize CTA response HTML (iframe gating) before placeholder replace / do_shortcode.
     *
     * @param string $showHTML Raw response HTML.
     * @return string
     */
    function wi_cta_prepare_show_html_before_placeholders(  $showHTML  ) {
        $showHTML = (string) $showHTML;
        if ( function_exists( 'wi_cta_normalize_tawk_embed_markup' ) ) {
            $showHTML = wi_cta_normalize_tawk_embed_markup( $showHTML );
        }
        $hasFreemiusAdvancedIframe = preg_match( '/\\[advanced_iframe[^>]*src="https:\\/\\/checkout\\.freemius\\.com\\/[^"]*"[^\\]]*\\]/i', $showHTML );
        $hasFreemiusIframe = preg_match( '/<iframe[^>]*src="https:\\/\\/checkout\\.freemius\\.com\\/[^"]*"[^>]*>/i', $showHTML );
        if ( !$hasFreemiusAdvancedIframe && !$hasFreemiusIframe ) {
            $has_advance = preg_match( '/\\[advanced_iframe\\b/i', $showHTML );
            $has_iframe = preg_match( '/<iframe\\b/i', $showHTML );
            if ( $has_advance || $has_iframe ) {
                $showHTML = preg_replace( '/<iframe[^>]*>.*?<\\/iframe>/is', '', $showHTML );
                $showHTML = preg_replace( '/\\[advanced_iframe[^\\]]*\\]/i', '', $showHTML );
                ob_start();
                include WEBINARIGNITION_PATH . 'templates/notices/pro-notice.php';
                $showHTML .= ob_get_clean();
            }
        }
        $showHTML = str_replace( '<!DOCTYPE html><html><head></head><body>', '', $showHTML );
        $showHTML = str_replace( '</body></html>', '', $showHTML );
        if ( function_exists( 'wi_normalize_cta_smart_quotes' ) ) {
            $showHTML = wi_normalize_cta_smart_quotes( $showHTML );
        }
        $showHTML = stripcslashes( $showHTML );
        return $showHTML;
    }

}
if ( !function_exists( 'wi_get_live_ctas_shared_cache_key' ) ) {
    /**
     * Transient key for PII-free shared CTA payload (no lead id).
     *
     * @param int $webinar_id Campaign id.
     * @param int $toggle_revision Toggle revision.
     * @return string
     */
    function wi_get_live_ctas_shared_cache_key(  $webinar_id, $toggle_revision  ) {
        $wid = absint( $webinar_id );
        if ( !function_exists( 'is_plugin_active' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $advanced_iframe_active = function_exists( 'is_plugin_active' ) && (is_plugin_active( 'advanced-iframe/advanced-iframe.php' ) || is_plugin_active( 'advanced-iframe-pro/advanced-iframe-pro.php' ));
        $license_tier = 'free';
        if ( function_exists( 'webinarignition_fs' ) && webinarignition_fs()->can_use_premium_code() && class_exists( 'WebinarignitionLicense' ) ) {
            $statusCheck = WebinarignitionLicense::webinarignition_get_license_level();
            $license_tier = sanitize_key( (string) ($statusCheck->name ?? 'premium') );
        }
        $fingerprint = $license_tier . '|' . (int) $advanced_iframe_active . '|' . absint( $toggle_revision );
        return 'wi_cta_shared_' . $wid . '_' . substr( md5( $fingerprint ), 0, 12 );
    }

}
function wi_build_live_ctas_payload_shared(
    $ID,
    $results,
    $_wi_toggle_revision,
    $wi_100ms_language_switch_visible,
    $wi_live_qa_visible
) {
    $front_cta_id = ( is_object( $results ) && property_exists( $results, 'live_ctas' ) ? wi_get_live_cta_front_cta_id( $results->live_ctas ) : 0 );
    $last_changed = get_option( 'webinarignition_cta_last_changed_' . absint( $ID ), array() );
    if ( !is_object( $results ) || !property_exists( $results, 'live_ctas' ) || !is_array( $results->live_ctas ) ) {
        return array(
            'air_toggle'                       => 'OFF',
            'webinar_closed'                   => 'NO',
            'hash'                             => '',
            'message'                          => 'live ctas does not exist or is not an array',
            'wi_100ms_language_switch_visible' => $wi_100ms_language_switch_visible,
            'live_qa_visible'                  => $wi_live_qa_visible,
            'front_cta_id'                     => 0,
            'toggle_revision'                  => $_wi_toggle_revision,
            'changed_cta_id'                   => ( isset( $last_changed['cta_id'] ) ? absint( $last_changed['cta_id'] ) : 0 ),
            'changed_cta_action'               => wi_get_cta_last_changed_action( $last_changed ),
            'changed_cta_position'             => ( isset( $last_changed['cta_position'] ) ? sanitize_key( $last_changed['cta_position'] ) : '' ),
            'changed_cta_state'                => ( isset( $last_changed['new_state'] ) ? sanitize_key( $last_changed['new_state'] ) : '' ),
            'changed_toggle_revision'          => ( isset( $last_changed['toggle_revision'] ) ? absint( $last_changed['toggle_revision'] ) : 0 ),
        );
    }
    $hashes = array();
    if ( !function_exists( 'is_plugin_active' ) ) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    $advanced_iframe_active = function_exists( 'is_plugin_active' ) && (is_plugin_active( 'advanced-iframe/advanced-iframe.php' ) || is_plugin_active( 'advanced-iframe-pro/advanced-iframe-pro.php' ));
    $advanced_iframe_install_url = admin_url( 'plugin-install.php?tab=plugin-information&plugin=advanced-iframe' );
    $install_advanced_iframe_text = __( 'Install Advanced Iframe', 'webinar-ignition' );
    $active_cta_found = false;
    foreach ( $results->live_ctas as $index => $cta ) {
        if ( !is_array( $cta ) ) {
            continue;
        }
        $response_has_advanced_iframe = isset( $cta['response'] ) && strpos( $cta['response'], '[advanced_iframe' ) !== false;
        $showHTML = ( isset( $cta['response'] ) ? (string) $cta['response'] : '' );
        $air_toggle = ( isset( $cta['air_toggle'] ) ? $cta['air_toggle'] : 'off' );
        if ( '' === trim( $showHTML ) ) {
            $results->live_ctas[$index]['show_install_advanced_iframe'] = !$advanced_iframe_active && $response_has_advanced_iframe;
            if ( 'on' !== (string) $air_toggle ) {
                continue;
            }
        } else {
            $showHTML = wi_cta_prepare_show_html_before_placeholders( $showHTML );
        }
        $bg_color = ( empty( $cta['button_color'] ) ? '#6BBA40' : $cta['button_color'] );
        if ( empty( $cta['air_amelia_toggle'] ) || 'off' === $cta['air_amelia_toggle'] ) {
            $air_amelia_toggle = 'off';
        } else {
            $air_amelia_toggle = 'on';
        }
        $air_broadcast_message_width = ( isset( $cta['box_width'] ) ? $cta['box_width'] : '60%' );
        $air_broadcast_message_bg_transparency = ( isset( $cta['bg_transparency'] ) ? $cta['bg_transparency'] : '0' );
        $live_webinar_ctas_alignment_radios = ( isset( $cta['box_alignment'] ) ? $cta['box_alignment'] : 'center' );
        $live_webinar_ctas_tab_name = ( isset( $cta['tab_text'] ) && !empty( $cta['tab_text'] ) ? $cta['tab_text'] : '' );
        $live_webinar_ctas_position_radios = ( isset( $cta['cta_position'] ) ? $cta['cta_position'] : 'overlay' );
        $live_air_btn_url = ( isset( $cta['button_url'] ) ? $cta['button_url'] : '' );
        $live_air_btn_copy = ( isset( $cta['button_text'] ) ? $cta['button_text'] : '' );
        $iframe_ver = ( isset( $cta['iframe_ver'] ) ? (string) $cta['iframe_ver'] : '' );
        if ( 'on' === (string) $air_toggle ) {
            $active_cta_found = true;
        }
        $current_hash = wp_hash( $showHTML . $air_amelia_toggle . $air_broadcast_message_width . $live_webinar_ctas_alignment_radios . $bg_color . $live_air_btn_url . $live_air_btn_copy . $live_webinar_ctas_tab_name . $live_webinar_ctas_position_radios . $air_broadcast_message_bg_transparency . $iframe_ver );
        if ( 'on' === (string) $air_toggle ) {
            $hashes[] = $current_hash;
        }
        if ( 'off' !== $air_amelia_toggle && class_exists( 'advancediFrame' ) && false === strpos( $showHTML, '[advanced_ifram' ) ) {
            $cta_index = ( isset( $cta['ctaId'] ) ? absint( $cta['ctaId'] ) : absint( $index ) );
            $advance_iframe_sc = $showHTML . webinarignition_get_cta_aiframe_sc( $ID, $cta_index, '' );
            $showHTML = apply_filters( 'ai_handle_temp_pages', $advance_iframe_sc );
        }
        $_wi_cta_sc_html = $showHTML;
        if ( function_exists( 'wi_live_cta_shortcode_render_push' ) ) {
            wi_live_cta_shortcode_render_push();
            $_wi_cta_sc_html = do_shortcode( $showHTML );
            wi_live_cta_shortcode_render_pop();
        } else {
            $_wi_cta_sc_html = do_shortcode( $showHTML );
        }
        $results->live_ctas[$index] = array_merge( (array) $results->live_ctas[$index], array(
            'showHTML'                     => $_wi_cta_sc_html,
            'tab_text'                     => $live_webinar_ctas_tab_name,
            'button_url'                   => $live_air_btn_url,
            'button_text'                  => $live_air_btn_copy,
            'hash'                         => $current_hash,
            'iframe_ver'                   => $iframe_ver,
            'show_install_advanced_iframe' => !$advanced_iframe_active && $response_has_advanced_iframe,
        ) );
        unset($results->live_ctas[$index]['response']);
    }
    if ( $active_cta_found ) {
        $final_hash = wp_hash( implode( '', $hashes ) );
        return array(
            'live_ctas'                        => $results->live_ctas,
            'webinar_closed'                   => 'NO',
            'hash'                             => $final_hash,
            'message'                          => 'Active CTAs found',
            'advanced_iframe_install_url'      => $advanced_iframe_install_url,
            'install_advanced_iframe_text'     => $install_advanced_iframe_text,
            'wi_100ms_language_switch_visible' => $wi_100ms_language_switch_visible,
            'live_qa_visible'                  => $wi_live_qa_visible,
            'toggle_revision'                  => $_wi_toggle_revision,
            'front_cta_id'                     => absint( $front_cta_id ),
            'changed_cta_id'                   => ( isset( $last_changed['cta_id'] ) ? absint( $last_changed['cta_id'] ) : 0 ),
            'changed_cta_action'               => wi_get_cta_last_changed_action( $last_changed ),
            'changed_cta_position'             => ( isset( $last_changed['cta_position'] ) ? sanitize_key( $last_changed['cta_position'] ) : '' ),
            'changed_cta_state'                => ( isset( $last_changed['new_state'] ) ? sanitize_key( $last_changed['new_state'] ) : '' ),
            'changed_toggle_revision'          => ( isset( $last_changed['toggle_revision'] ) ? absint( $last_changed['toggle_revision'] ) : 0 ),
        );
    }
    return array(
        'air_toggle'                       => 'OFF',
        'webinar_closed'                   => 'NO',
        'hash'                             => ( function_exists( 'wi_compute_global_hash' ) ? wi_compute_global_hash( $ID ) : '' ),
        'message'                          => 'No active CTAs found',
        'live_ctas'                        => $results->live_ctas,
        'advanced_iframe_install_url'      => $advanced_iframe_install_url,
        'install_advanced_iframe_text'     => $install_advanced_iframe_text,
        'wi_100ms_language_switch_visible' => $wi_100ms_language_switch_visible,
        'live_qa_visible'                  => $wi_live_qa_visible,
        'toggle_revision'                  => $_wi_toggle_revision,
        'front_cta_id'                     => absint( $front_cta_id ),
        'changed_cta_id'                   => ( isset( $last_changed['cta_id'] ) ? absint( $last_changed['cta_id'] ) : 0 ),
        'changed_cta_action'               => wi_get_cta_last_changed_action( $last_changed ),
        'changed_cta_position'             => ( isset( $last_changed['cta_position'] ) ? sanitize_key( $last_changed['cta_position'] ) : '' ),
        'changed_cta_state'                => ( isset( $last_changed['new_state'] ) ? sanitize_key( $last_changed['new_state'] ) : '' ),
        'changed_toggle_revision'          => ( isset( $last_changed['toggle_revision'] ) ? absint( $last_changed['toggle_revision'] ) : 0 ),
    );
}

if ( !function_exists( 'wi_get_live_ctas_shared_payload_cached' ) ) {
    /**
     * Cached PII-free shared CTA payload for inline seed / shared poll.
     *
     * @param int $webinar_id Campaign id.
     * @return array
     */
    function wi_get_live_ctas_shared_payload_cached(  $webinar_id  ) {
        $ID = absint( $webinar_id );
        if ( $ID < 1 ) {
            return array();
        }
        $_wi_toggle_revision = ( function_exists( 'wi_get_cta_toggle_revision' ) ? wi_get_cta_toggle_revision( $ID ) : (int) get_option( 'webinarignition_cta_toggle_revision_' . $ID, 0 ) );
        $_wi_cache_key = wi_get_live_ctas_shared_cache_key( $ID, $_wi_toggle_revision );
        $_wi_cached = get_transient( $_wi_cache_key );
        if ( false !== $_wi_cached && is_array( $_wi_cached ) ) {
            return $_wi_cached;
        }
        $results = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
        if ( is_object( $results ) && function_exists( 'wi_webinarignition_normalize_live_ctas' ) ) {
            $results->live_ctas = wi_webinarignition_normalize_live_ctas( ( isset( $results->live_ctas ) ? $results->live_ctas : null ) );
        }
        $wi_100ms_language_switch_visible = 1 === (int) get_option( 'webinarignition_100ms_language_switch_visible_' . (int) $ID, 1 );
        $wi_live_qa_visible = 1 === (int) get_option( 'webinarignition_live_qa_visible_' . (int) $ID, 0 );
        $_wi_response = wi_build_live_ctas_payload_shared(
            $ID,
            $results,
            $_wi_toggle_revision,
            $wi_100ms_language_switch_visible,
            $wi_live_qa_visible
        );
        set_transient( $_wi_cache_key, $_wi_response, 30 );
        return $_wi_response;
    }

}
function wi_build_live_ctas_payload(
    $ID,
    $results,
    $LEAD_ID,
    $wi_host_preview_poll_key,
    $is_lead_protected,
    $_wi_toggle_revision,
    $wi_100ms_language_switch_visible,
    $wi_live_qa_visible
) {
    global $wpdb;
    $front_cta_id = ( is_object( $results ) && property_exists( $results, 'live_ctas' ) ? wi_get_live_cta_front_cta_id( $results->live_ctas ) : 0 );
    $last_changed = get_option( 'webinarignition_cta_last_changed_' . absint( $ID ), array() );
    if ( !is_object( $results ) || !property_exists( $results, 'live_ctas' ) || !is_array( $results->live_ctas ) ) {
        return array(
            'air_toggle'                       => 'OFF',
            'webinar_closed'                   => 'NO',
            'hash'                             => '',
            'message'                          => 'live ctas does not exist or is not an array',
            'wi_100ms_language_switch_visible' => $wi_100ms_language_switch_visible,
            'live_qa_visible'                  => $wi_live_qa_visible,
            'front_cta_id'                     => 0,
            'toggle_revision'                  => $_wi_toggle_revision,
            'changed_cta_id'                   => ( isset( $last_changed['cta_id'] ) ? absint( $last_changed['cta_id'] ) : 0 ),
            'changed_cta_action'               => wi_get_cta_last_changed_action( $last_changed ),
            'changed_cta_position'             => ( isset( $last_changed['cta_position'] ) ? sanitize_key( $last_changed['cta_position'] ) : '' ),
            'changed_cta_state'                => ( isset( $last_changed['new_state'] ) ? sanitize_key( $last_changed['new_state'] ) : '' ),
            'changed_toggle_revision'          => ( isset( $last_changed['toggle_revision'] ) ? absint( $last_changed['toggle_revision'] ) : 0 ),
        );
    }
    $active_cta_found = false;
    foreach ( $results->live_ctas as $cta ) {
        if ( !empty( $cta['air_toggle'] ) && $cta['air_toggle'] === 'on' ) {
            $active_cta_found = true;
            break;
        }
    }
    $hashes = [];
    if ( !function_exists( 'is_plugin_active' ) ) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    $advanced_iframe_active = function_exists( 'is_plugin_active' ) && (is_plugin_active( 'advanced-iframe/advanced-iframe.php' ) || is_plugin_active( 'advanced-iframe-pro/advanced-iframe-pro.php' ));
    $advanced_iframe_install_url = admin_url( 'plugin-install.php?tab=plugin-information&plugin=advanced-iframe' );
    $install_advanced_iframe_text = __( 'Install Advanced Iframe', 'webinar-ignition' );
    if ( $active_cta_found ) {
        foreach ( $results->live_ctas as $index => $cta ) {
            if ( !empty( $cta['air_toggle'] ) && $cta['air_toggle'] === 'on' ) {
                $response_has_advanced_iframe = isset( $cta['response'] ) && strpos( $cta['response'], '[advanced_iframe' ) !== false;
                $showHTML = ( isset( $cta['response'] ) ? (string) $cta['response'] : '' );
                $showHTML = wi_cta_prepare_show_html_before_placeholders( $showHTML );
                $bg_color = ( empty( $cta['button_color'] ) ? '#6BBA40' : $cta['button_color'] );
                if ( empty( $cta['air_amelia_toggle'] ) || 'off' === $cta['air_amelia_toggle'] ) {
                    $air_amelia_toggle = 'off';
                } else {
                    $air_amelia_toggle = 'on';
                }
                $table_db_name_leads = $wpdb->prefix . 'webinarignition_leads';
                $lead = null;
                if ( function_exists( 'wi_host_wp_profile_lead_for_cta' ) ) {
                    $lead = wi_host_wp_profile_lead_for_cta( $results );
                }
                if ( (empty( $lead ) || !is_object( $lead )) && (empty( $LEAD_ID ) || '11111' === (string) $LEAD_ID) && function_exists( 'wi_live_room_host_identity' ) ) {
                    $lead = wi_live_room_host_identity( $results );
                }
                if ( (empty( $lead ) || !is_object( $lead )) && '11111' === (string) $LEAD_ID && '' !== $wi_host_preview_poll_key && function_exists( 'wi_resolve_host_preview_lead_from_poll_key' ) ) {
                    $lead = wi_resolve_host_preview_lead_from_poll_key( $wi_host_preview_poll_key, $results );
                }
                if ( !empty( $LEAD_ID ) && (empty( $lead ) || !is_object( $lead )) && function_exists( 'webinarignition_get_lead_info' ) ) {
                    $lead = webinarignition_get_lead_info( $LEAD_ID, $results, false );
                }
                if ( empty( $lead ) && !empty( $LEAD_ID ) && ($is_lead_protected || !is_numeric( $LEAD_ID )) ) {
                    $lead = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_db_name_leads} WHERE `hash_ID` = %s AND `app_id` = %d", $LEAD_ID, $ID ) );
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                } elseif ( empty( $lead ) && !empty( $LEAD_ID ) ) {
                    $lead = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_db_name_leads} WHERE `ID` = %d AND `app_id` = %d", absint( $LEAD_ID ), $ID ) );
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                }
                $lead_meta_data = array();
                if ( $lead ) {
                    if ( function_exists( 'wi_hydrate_lead_row_for_display' ) ) {
                        $lead = wi_hydrate_lead_row_for_display( $lead, $results );
                    }
                    if ( function_exists( 'wi_cta_load_lead_regform_meta' ) ) {
                        $lead_meta_data = wi_cta_load_lead_regform_meta( $lead, $results );
                    }
                }
                $showHTML = webinarignition_cta_replace_placeholders(
                    $showHTML,
                    $results,
                    $lead,
                    $lead_meta_data,
                    true
                );
                $air_broadcast_message_width = ( isset( $cta['box_width'] ) ? $cta['box_width'] : '60%' );
                $air_broadcast_message_bg_transparency = ( isset( $cta['bg_transparency'] ) ? $cta['bg_transparency'] : '0' );
                $live_webinar_ctas_alignment_radios = ( isset( $cta['box_alignment'] ) ? $cta['box_alignment'] : 'center' );
                $live_webinar_ctas_tab_name = ( isset( $cta['tab_text'] ) && !empty( $cta['tab_text'] ) ? $cta['tab_text'] : '' );
                $live_webinar_ctas_position_radios = ( isset( $cta['cta_position'] ) ? $cta['cta_position'] : 'overlay' );
                $live_air_btn_url = ( isset( $cta['button_url'] ) ? $cta['button_url'] : '' );
                $live_air_btn_copy = ( isset( $cta['button_text'] ) ? $cta['button_text'] : '' );
                $live_webinar_ctas_tab_name = webinarignition_cta_replace_placeholders(
                    $live_webinar_ctas_tab_name,
                    $results,
                    $lead,
                    $lead_meta_data,
                    false
                );
                $live_air_btn_url = webinarignition_cta_replace_placeholders(
                    $live_air_btn_url,
                    $results,
                    $lead,
                    $lead_meta_data,
                    false
                );
                $live_air_btn_copy = webinarignition_cta_replace_placeholders(
                    $live_air_btn_copy,
                    $results,
                    $lead,
                    $lead_meta_data,
                    false
                );
                $air_toggle = ( isset( $cta['air_toggle'] ) ? $cta['air_toggle'] : 'off' );
                $iframe_ver = ( isset( $cta['iframe_ver'] ) ? (string) $cta['iframe_ver'] : '' );
                $current_hash = wp_hash( $showHTML . $air_amelia_toggle . $air_broadcast_message_width . $live_webinar_ctas_alignment_radios . $bg_color . $live_air_btn_url . $live_air_btn_copy . $live_webinar_ctas_tab_name . $live_webinar_ctas_position_radios . $air_broadcast_message_bg_transparency . $iframe_ver );
                $hashes[] = $current_hash;
                if ( 'off' !== $air_amelia_toggle && class_exists( 'advancediFrame' ) && false === strpos( $showHTML, '[advanced_ifram' ) ) {
                    $cta_index = ( isset( $cta['ctaId'] ) ? absint( $cta['ctaId'] ) : absint( $index ) );
                    $advance_iframe_sc = $showHTML . webinarignition_get_cta_aiframe_sc( $ID, $cta_index, '' );
                    $showHTML = apply_filters( 'ai_handle_temp_pages', $advance_iframe_sc );
                }
                $_wi_cta_sc_html = $showHTML;
                if ( function_exists( 'wi_live_cta_shortcode_render_push' ) ) {
                    wi_live_cta_shortcode_render_push();
                    $_wi_cta_sc_html = do_shortcode( $showHTML );
                    wi_live_cta_shortcode_render_pop();
                } else {
                    $_wi_cta_sc_html = do_shortcode( $showHTML );
                }
                $results->live_ctas[$index] = array_merge( (array) $results->live_ctas[$index], [
                    'showHTML'                     => $_wi_cta_sc_html,
                    'tab_text'                     => $live_webinar_ctas_tab_name,
                    'button_url'                   => $live_air_btn_url,
                    'button_text'                  => $live_air_btn_copy,
                    'hash'                         => $current_hash,
                    'iframe_ver'                   => $iframe_ver,
                    'show_install_advanced_iframe' => !$advanced_iframe_active && $response_has_advanced_iframe,
                ] );
                unset($results->live_ctas[$index]['response']);
            }
        }
        $final_hash = wp_hash( implode( '', $hashes ) );
        return array(
            'live_ctas'                        => $results->live_ctas,
            'webinar_closed'                   => 'NO',
            'hash'                             => $final_hash,
            'message'                          => 'Active CTAs found',
            'advanced_iframe_install_url'      => $advanced_iframe_install_url,
            'install_advanced_iframe_text'     => $install_advanced_iframe_text,
            'wi_100ms_language_switch_visible' => $wi_100ms_language_switch_visible,
            'live_qa_visible'                  => $wi_live_qa_visible,
            'toggle_revision'                  => $_wi_toggle_revision,
            'front_cta_id'                     => absint( $front_cta_id ),
            'changed_cta_id'                   => ( isset( $last_changed['cta_id'] ) ? absint( $last_changed['cta_id'] ) : 0 ),
            'changed_cta_action'               => wi_get_cta_last_changed_action( $last_changed ),
            'changed_cta_position'             => ( isset( $last_changed['cta_position'] ) ? sanitize_key( $last_changed['cta_position'] ) : '' ),
            'changed_cta_state'                => ( isset( $last_changed['new_state'] ) ? sanitize_key( $last_changed['new_state'] ) : '' ),
            'changed_toggle_revision'          => ( isset( $last_changed['toggle_revision'] ) ? absint( $last_changed['toggle_revision'] ) : 0 ),
        );
    }
    foreach ( $results->live_ctas as $idx => $cta_item ) {
        $resp = ( isset( $cta_item['response'] ) ? $cta_item['response'] : '' );
        $results->live_ctas[$idx]['show_install_advanced_iframe'] = !$advanced_iframe_active && strpos( $resp, '[advanced_iframe' ) !== false;
    }
    return array(
        'air_toggle'                       => 'OFF',
        'webinar_closed'                   => 'NO',
        'hash'                             => ( function_exists( 'wi_compute_global_hash' ) ? wi_compute_global_hash( $ID ) : '' ),
        'message'                          => 'No active CTAs found',
        'live_ctas'                        => $results->live_ctas,
        'advanced_iframe_install_url'      => $advanced_iframe_install_url,
        'install_advanced_iframe_text'     => $install_advanced_iframe_text,
        'wi_100ms_language_switch_visible' => $wi_100ms_language_switch_visible,
        'live_qa_visible'                  => $wi_live_qa_visible,
        'toggle_revision'                  => $_wi_toggle_revision,
        'front_cta_id'                     => absint( $front_cta_id ),
        'changed_cta_id'                   => ( isset( $last_changed['cta_id'] ) ? absint( $last_changed['cta_id'] ) : 0 ),
        'changed_cta_action'               => wi_get_cta_last_changed_action( $last_changed ),
        'changed_cta_position'             => ( isset( $last_changed['cta_position'] ) ? sanitize_key( $last_changed['cta_position'] ) : '' ),
        'changed_cta_state'                => ( isset( $last_changed['new_state'] ) ? sanitize_key( $last_changed['new_state'] ) : '' ),
        'changed_toggle_revision'          => ( isset( $last_changed['toggle_revision'] ) ? absint( $last_changed['toggle_revision'] ) : 0 ),
    );
}

add_action( 'wp_ajax_nopriv_webinarignition_broadcast_msg_poll_callback', 'webinarignition_broadcast_msg_poll_callback' );
add_action( 'wp_ajax_webinarignition_broadcast_msg_poll_callback', 'webinarignition_broadcast_msg_poll_callback' );
function webinarignition_broadcast_msg_poll_callback() {
    // ! TODO: Use nonce verification if possible.
    if ( !isset( $_GET['security'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['security'] ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( array(
            'message' => 'Invalid nonce',
        ) );
        wp_die();
        // terminate the script if nonce is invalid
    }
    $ID = sanitize_text_field( $_GET['id'] );
    $IP = sanitize_text_field( $_GET['ip'] );
    $LEAD_ID = ( isset( $_GET['lead_id'] ) ? sanitize_text_field( $_GET['lead_id'] ) : '' );
    $wi_host_preview_poll_key = ( isset( $_GET['host_preview_key'] ) ? sanitize_text_field( wp_unslash( $_GET['host_preview_key'] ) ) : '' );
    global $wpdb;
    $ID = intval( $ID );
    $_wi_toggle_revision = ( function_exists( 'wi_get_cta_toggle_revision' ) ? wi_get_cta_toggle_revision( $ID ) : (int) get_option( 'webinarignition_cta_toggle_revision_' . $ID, 0 ) );
    $IP = sanitize_text_field( $IP );
    // Assuming $IP is a text field. Use appropriate sanitization if it's an IP address.
    // Count user as online only on an explicit throttled presence tick. CTA polling can run
    // more often than presence tracking; writing on every poll melts the DB at 1000 attendees.
    $track_presence = isset( $_GET['track_presence'] ) && '1' === (string) sanitize_text_field( wp_unslash( $_GET['track_presence'] ) );
    if ( $track_presence ) {
        $table_db_name = $wpdb->prefix . 'webinarignition_users_online';
        $now_mysql = gmdate( 'Y-m-d H:i:s' );
        $lookUpIP = $wpdb->get_row( $wpdb->prepare(
            "SELECT `ID`, `dt` FROM `{$table_db_name}` WHERE `app_id` = %d AND `ip` = %s AND `lead_id` = %d LIMIT 1",
            $ID,
            $IP,
            $LEAD_ID
        ), OBJECT );
        if ( empty( $lookUpIP ) ) {
            $wpdb->query( $wpdb->prepare(
                "INSERT INTO {$table_db_name} (app_id, ip, lead_id, dt) VALUES (%d, %s, %d, %s)",
                $ID,
                $IP,
                $LEAD_ID,
                $now_mysql
            ) );
        } else {
            $last_seen = ( !empty( $lookUpIP->dt ) ? strtotime( (string) $lookUpIP->dt . ' UTC' ) : 0 );
            if ( !$last_seen || time() - $last_seen >= 25 ) {
                $wpdb->query( $wpdb->prepare( "UPDATE {$table_db_name} SET dt = %s WHERE id = %d", $now_mysql, $lookUpIP->ID ) );
            }
        }
    }
    // Purge All Who Havent been updated in 5 minutes...
    // $currentTime = date("Y-m-d H:i:s");
    // $currentTime = strtotime($currentTime);
    // $minus5Minutes = date("Y-m-d H:i:s", strtotime('-5 minutes', $currentTime));
    // $wpdb->query("DELETE FROM $table_db_name WHERE dt < '$minus5Minutes' ");
    // Phase 3a: Transient-Cache for CTA response (invalidated on admin actions via wi_invalidate_global_hash_cache).
    $_wi_cache_lead = trim( (string) $LEAD_ID );
    if ( '' === $_wi_cache_lead && isset( $_GET['lid'] ) ) {
        $_wi_cache_lead = trim( (string) sanitize_text_field( wp_unslash( $_GET['lid'] ) ) );
    }
    $_wi_cache_user = ( is_user_logged_in() ? (string) get_current_user_id() : '0' );
    $_wi_cache_key = 'wi_cta_resp_' . $ID . '_' . substr( md5( $_wi_cache_lead . '|' . $_wi_cache_user . '|' . $wi_host_preview_poll_key ), 0, 12 );
    $_wi_cached = get_transient( $_wi_cache_key );
    if ( false !== $_wi_cached && is_array( $_wi_cached ) ) {
        wp_send_json( $_wi_cached );
    }
    // Return Option Object:
    $results = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
    if ( is_object( $results ) && function_exists( 'wi_webinarignition_normalize_live_ctas' ) ) {
        $results->live_ctas = wi_webinarignition_normalize_live_ctas( ( isset( $results->live_ctas ) ? $results->live_ctas : null ) );
    }
    $wi_100ms_language_switch_visible = 1 === (int) get_option( 'webinarignition_100ms_language_switch_visible_' . (int) $ID, 1 );
    $wi_live_qa_visible = 1 === (int) get_option( 'webinarignition_live_qa_visible_' . (int) $ID, 0 );
    $is_lead_protected = wi_is_lead_id_protected();
    if ( property_exists( $results, 'webinar_switch' ) && !empty( $results->webinar_switch ) && 'live' != $results->webinar_switch && $_GET['isPreview'] != 'true' ) {
        // Air Message Not On
        wp_send_json( array(
            'webinar_closed' => 'YES',
            'air_toggle'     => 'OFF',
            'hash'           => '',
        ) );
    }
    $_wi_response = wi_build_live_ctas_payload(
        $ID,
        $results,
        $LEAD_ID,
        $wi_host_preview_poll_key,
        $is_lead_protected,
        $_wi_toggle_revision,
        $wi_100ms_language_switch_visible,
        $wi_live_qa_visible
    );
    set_transient( $_wi_cache_key, $_wi_response, 30 );
    wp_send_json( $_wi_response );
    die;
}

add_action( 'wp_ajax_nopriv_webinarignition_broadcast_msg_poll_shared_callback', 'webinarignition_broadcast_msg_poll_shared_callback' );
add_action( 'wp_ajax_webinarignition_broadcast_msg_poll_shared_callback', 'webinarignition_broadcast_msg_poll_shared_callback' );
function webinarignition_broadcast_msg_poll_shared_callback() {
    if ( !isset( $_GET['security'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['security'] ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( array(
            'message' => 'Invalid nonce',
        ) );
        wp_die();
    }
    $ID = ( isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0 );
    if ( $ID < 1 ) {
        wp_send_json_error( array(
            'message' => 'Invalid webinar id',
        ) );
        wp_die();
    }
    $_wi_toggle_revision = ( function_exists( 'wi_get_cta_toggle_revision' ) ? wi_get_cta_toggle_revision( $ID ) : (int) get_option( 'webinarignition_cta_toggle_revision_' . $ID, 0 ) );
    $_wi_cache_key = wi_get_live_ctas_shared_cache_key( $ID, $_wi_toggle_revision );
    $_wi_cached = get_transient( $_wi_cache_key );
    if ( false !== $_wi_cached && is_array( $_wi_cached ) ) {
        wp_send_json( $_wi_cached );
    }
    $results = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
    if ( is_object( $results ) && function_exists( 'wi_webinarignition_normalize_live_ctas' ) ) {
        $results->live_ctas = wi_webinarignition_normalize_live_ctas( ( isset( $results->live_ctas ) ? $results->live_ctas : null ) );
    }
    $wi_100ms_language_switch_visible = 1 === (int) get_option( 'webinarignition_100ms_language_switch_visible_' . (int) $ID, 1 );
    $wi_live_qa_visible = 1 === (int) get_option( 'webinarignition_live_qa_visible_' . (int) $ID, 0 );
    $is_preview = isset( $_GET['isPreview'] ) && 'true' === (string) sanitize_text_field( wp_unslash( $_GET['isPreview'] ) );
    if ( is_object( $results ) && property_exists( $results, 'webinar_switch' ) && !empty( $results->webinar_switch ) && 'live' !== $results->webinar_switch && !$is_preview ) {
        wp_send_json( array(
            'webinar_closed' => 'YES',
            'air_toggle'     => 'OFF',
            'hash'           => '',
        ) );
    }
    $_wi_response = wi_build_live_ctas_payload_shared(
        $ID,
        $results,
        $_wi_toggle_revision,
        $wi_100ms_language_switch_visible,
        $wi_live_qa_visible
    );
    set_transient( $_wi_cache_key, $_wi_response, 30 );
    wp_send_json( $_wi_response );
    die;
}

// SECURITY: nopriv removed — admin-only endpoint.
add_action( 'wp_ajax_webinarignition_update_cta_state', 'webinarignition_update_cta_state' );
function webinarignition_update_cta_state() {
    $can_host = function_exists( 'wi_current_user_can_live_host_controls' ) && wi_current_user_can_live_host_controls();
    if ( !$can_host && !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array(
            'message' => 'Forbidden',
        ), 403 );
    }
    $security = ( isset( $_REQUEST['security'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['security'] ) ) : '' );
    if ( '' === $security || !wp_verify_nonce( $security, 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( array(
            'message' => 'Invalid nonce',
        ) );
    }
    $ID = ( isset( $_REQUEST['id'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['id'] ) ) : '' );
    $cta_id = ( isset( $_REQUEST['cta_id'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['cta_id'] ) ) : '' );
    $new_state = ( isset( $_REQUEST['new_state'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['new_state'] ) ) : '' );
    $client_id = ( isset( $_REQUEST['client_id'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['client_id'] ) ) : '' );
    if ( !in_array( $new_state, array('on', 'off'), true ) ) {
        wp_send_json_error( array(
            'message' => 'Invalid state',
        ) );
    }
    $results = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
    if ( is_object( $results ) && function_exists( 'wi_webinarignition_normalize_live_ctas' ) ) {
        $results->live_ctas = wi_webinarignition_normalize_live_ctas( ( isset( $results->live_ctas ) ? $results->live_ctas : null ) );
    }
    if ( !is_object( $results ) || !property_exists( $results, 'live_ctas' ) || !is_array( $results->live_ctas ) ) {
        wp_send_json_error( array(
            'message' => 'No live_ctas property found or it\'s not an array',
        ) );
    }
    if ( !isset( $results->live_ctas[$cta_id] ) ) {
        wp_send_json_error( array(
            'message' => 'CTA ID not found in live_ctas',
        ) );
    }
    $cta_position = ( isset( $results->live_ctas[$cta_id]['cta_position'] ) ? sanitize_key( (string) $results->live_ctas[$cta_id]['cta_position'] ) : '' );
    $previous_state = ( isset( $results->live_ctas[$cta_id]['air_toggle'] ) ? (string) $results->live_ctas[$cta_id]['air_toggle'] : '' );
    $results->live_ctas[$cta_id]['air_toggle'] = $new_state;
    if ( 'on' === $new_state && 'on' !== $previous_state ) {
        $activation_seq = (int) get_option( 'webinarignition_cta_activation_seq_' . $ID, 0 );
        $activation_seq++;
        update_option( 'webinarignition_cta_activation_seq_' . $ID, $activation_seq, false );
        $results->live_ctas[$cta_id]['wi_activated_seq'] = $activation_seq;
    }
    $updated = update_option( 'webinarignition_campaign_' . $ID, $results );
    if ( !$updated && $previous_state !== (string) $new_state ) {
        wp_send_json_error( array(
            'message' => 'Failed to update database option',
        ) );
    }
    $toggle_revision = (int) get_option( 'webinarignition_cta_toggle_revision_' . $ID, 0 );
    $toggle_revision++;
    update_option( 'webinarignition_cta_toggle_revision_' . $ID, $toggle_revision, false );
    update_option( 'webinarignition_cta_last_changed_' . $ID, array(
        'cta_id'          => absint( $cta_id ),
        'cta_position'    => $cta_position,
        'new_state'       => $new_state,
        'toggle_revision' => $toggle_revision,
    ), false );
    $front_cta_id = ( function_exists( 'wi_get_live_cta_front_cta_id' ) ? wi_get_live_cta_front_cta_id( $results->live_ctas ) : 0 );
    if ( function_exists( 'wi_invalidate_cta_poll_response_cache' ) ) {
        wi_invalidate_cta_poll_response_cache( $ID );
    } elseif ( function_exists( 'wi_invalidate_global_hash_cache' ) ) {
        wi_invalidate_global_hash_cache( $ID );
    }
    if ( function_exists( 'wi_node_get_cta_updated_url' ) && function_exists( 'wi_node_cta_broadcast_body' ) && (!function_exists( 'wi_node_third_party_enabled' ) || wi_node_third_party_enabled()) ) {
        $data = wi_node_cta_broadcast_body( $ID, array(
            'action'           => 'cta_toggle_changed',
            'cta_id'           => $cta_id,
            'new_state'        => $new_state,
            'origin_client_id' => $client_id,
            'toggle_revision'  => $toggle_revision,
            'front_cta_id'     => absint( $front_cta_id ),
            'cta_position'     => $cta_position,
        ) );
        $headers = ( function_exists( 'wi_node_json_headers' ) ? wi_node_json_headers() : array(
            'Content-Type' => 'application/json',
        ) );
        wp_remote_post( wi_node_get_cta_updated_url(), array(
            'method'      => 'POST',
            'headers'     => $headers,
            'body'        => wp_json_encode( $data ),
            'timeout'     => 3,
            'blocking'    => false,
            'data_format' => 'body',
        ) );
        if ( function_exists( 'wi_node_record_cta_outbound_tick' ) ) {
            wi_node_record_cta_outbound_tick();
        }
    }
    wp_send_json_success( array(
        'message'         => 'CTA state updated successfully',
        'live_ctas'       => $results->live_ctas,
        'cta_id'          => $cta_id,
        'new_state'       => $new_state,
        'toggle_revision' => $toggle_revision,
        'client_id'       => $client_id,
        'front_cta_id'    => absint( $front_cta_id ),
        'cta_position'    => $cta_position,
    ) );
}

// New endpoint to fetch latest air_toggle values for console
add_action( 'wp_ajax_webinarignition_get_latest_air_toggle', 'webinarignition_get_latest_air_toggle' );
function webinarignition_get_latest_air_toggle() {
    // Verify nonce first
    if ( !isset( $_GET['nonce'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['nonce'] ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( array(
            'message' => 'Invalid nonce',
        ) );
        wp_die();
    }
    // Sanitize input data
    $ID = sanitize_text_field( $_GET['id'] );
    // Get current webinar data
    $results = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
    if ( is_object( $results ) && function_exists( 'wi_webinarignition_normalize_live_ctas' ) ) {
        $results->live_ctas = wi_webinarignition_normalize_live_ctas( ( isset( $results->live_ctas ) ? $results->live_ctas : null ) );
    }
    // Check if live_ctas exists and is an array
    if ( property_exists( $results, 'live_ctas' ) && is_array( $results->live_ctas ) ) {
        // Extract only the air_toggle values for each CTA
        $air_toggle_values = array();
        foreach ( $results->live_ctas as $cta_id => $cta_data ) {
            if ( isset( $cta_data['air_toggle'] ) ) {
                $air_toggle_values[$cta_id] = $cta_data['air_toggle'];
            }
        }
        wp_send_json_success( array(
            'message'           => 'Latest air_toggle values fetched successfully',
            'air_toggle_values' => $air_toggle_values,
        ) );
    } else {
        wp_send_json_success( array(
            'message'           => 'No live_ctas found',
            'air_toggle_values' => array(),
        ) );
    }
    die;
}

add_action( 'wp_ajax_webinarignition_delete_smtp_updated_status', 'webinarignition_delete_smtp_updated_status' );
function webinarignition_delete_smtp_updated_status() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    if ( !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [
            'message' => 'Insufficient permissions',
        ], 403 );
        exit;
    }
    $option_deleted = delete_option( 'webinarignition_upgraded_smtp' );
    wp_send_json( array(
        'result' => $option_deleted,
    ) );
}

function wi_gutenberg_disabled_notice() {
    // Only show to admins
    if ( !current_user_can( 'manage_options' ) ) {
        return;
    }
    // GENERAL CHECK: Is block editor actually available for pages?
    if ( !function_exists( 'use_block_editor_for_post_type' ) ) {
        $gutenberg_disabled = true;
    } else {
        $gutenberg_disabled = !use_block_editor_for_post_type( 'page' );
    }
    // Additional check at post level
    if ( !$gutenberg_disabled && function_exists( 'use_block_editor_for_post' ) ) {
        $test_page = (object) array(
            'post_type' => 'page',
            'ID'        => 0,
        );
        $gutenberg_disabled = !use_block_editor_for_post( $test_page );
    }
    if ( !$gutenberg_disabled ) {
        return;
    }
    $plugins_link = admin_url( 'plugins.php?s=classic&plugin_status=all' );
    // BACKEND NOTICE (admin area)
    if ( is_admin() ) {
        ?>
        <div class="notice notice-error">
            <p>
                <strong><?php 
        esc_html_e( 'WebinarIgnition Warning', 'webinar-ignition' );
        ?>:</strong>
                <?php 
        esc_html_e( 'The block editor (Gutenberg) is disabled for pages. WebinarIgnition requires Gutenberg to be enabled for pages to work correctly. Please deactivate any plugin that disables Gutenberg (like "Classic Editor" or "Disable Gutenberg").', 'webinar-ignition' );
        ?>
            </p>
            <p>
                <a class="button button-primary" href="<?php 
        echo esc_url( $plugins_link );
        ?>" target="_blank">
                    <?php 
        esc_html_e( 'Check Classic Editor plugins', 'webinar-ignition' );
        ?>
                </a>
                <span style="margin-left: 10px; color: #646970;">
                    <?php 
        esc_html_e( '(Opens in new tab - deactivate the plugin, then reload this page)', 'webinar-ignition' );
        ?>
                </span>
            </p>
        </div>
        <?php 
    }
}

add_action( 'admin_notices', 'wi_gutenberg_disabled_notice' );
// FRONTEND WARNING - positioned below admin bar
function wi_gutenberg_frontend_warning_head() {
    if ( !current_user_can( 'manage_options' ) ) {
        return;
    }
    // Method 1: Check if block editor is enabled
    if ( !function_exists( 'use_block_editor_for_post_type' ) ) {
        $gutenberg_disabled = true;
    } else {
        $gutenberg_disabled = !use_block_editor_for_post_type( 'page' );
    }
    // Method 2: Check at post level
    if ( !$gutenberg_disabled && function_exists( 'use_block_editor_for_post' ) ) {
        global $post;
        if ( $post && $post->post_type === 'page' ) {
            $gutenberg_disabled = !use_block_editor_for_post( $post );
        } else {
            $test_page = (object) array(
                'post_type' => 'page',
                'ID'        => 0,
            );
            $gutenberg_disabled = !use_block_editor_for_post( $test_page );
        }
    }
    // Method 3: FALLBACK - Check if known Gutenberg-blocking plugins are active
    if ( !$gutenberg_disabled ) {
        if ( !function_exists( 'is_plugin_active' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $gutenberg_blocking_plugins = array(
            'disable-gutenberg/disable-gutenberg.php',
            'classic-editor/classic-editor.php',
            'classic-editor-plus/classic-editor-plus.php',
            'classic-editor-addon/classic-editor-addon.php'
        );
        foreach ( $gutenberg_blocking_plugins as $plugin ) {
            if ( is_plugin_active( $plugin ) ) {
                $gutenberg_disabled = true;
                break;
            }
        }
    }
    if ( !$gutenberg_disabled ) {
        return;
    }
    $plugins_link = admin_url( 'plugins.php?s=classic&plugin_status=all' );
    ?>
    <style>
        /* Position below admin bar (32px on desktop, 46px on mobile) */
        #wi-gutenberg-warning {
            position: fixed;
            top: 32px; /* Admin bar height */
            left: 0;
            right: 0;
            z-index: 99999;
            background: #d63638;
            color: #fff;
            padding: 12px 20px;
            text-align: center;
            box-shadow: 0 2px 5px rgba(0,0,0,0.2);
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            font-size: 14px;
            line-height: 1.5;
        }
        #wi-gutenberg-warning a {
            color: #fff;
            text-decoration: underline;
            margin-left: 10px;
            font-weight: bold;
        }
        #wi-gutenberg-warning a:hover {
            color: #ffeb3b;
        }
        /* Mobile admin bar is taller */
        @media screen and (max-width: 782px) {
            #wi-gutenberg-warning {
                top: 46px;
            }
        }
    </style>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var warningDiv = document.createElement('div');
            warningDiv.id = 'wi-gutenberg-warning';
            warningDiv.innerHTML = '<strong><?php 
    esc_html_e( 'WebinarIgnition Warning (Admin Only)', 'webinar-ignition' );
    ?>:</strong> <?php 
    esc_html_e( 'The block editor (Gutenberg) is disabled for pages. This webinar page cannot display correctly. Please enable Gutenberg to see the real output.', 'webinar-ignition' );
    ?> <a href="<?php 
    echo esc_url( $plugins_link );
    ?>" target="_blank"><?php 
    esc_html_e( 'Fix This Now', 'webinar-ignition' );
    ?></a> <span style="font-size: 12px; opacity: 0.9;"><?php 
    esc_html_e( '(Opens in new tab - deactivate the plugin, then reload this page)', 'webinar-ignition' );
    ?></span>';
            document.body.insertBefore(warningDiv, document.body.firstChild);
        });
    </script>
    <?php 
}

add_action( 'wp_head', 'wi_gutenberg_frontend_warning_head' );
add_action( 'admin_notices', 'webinarignition_check_defer_plugins' );
function webinarignition_check_defer_plugins() {
    // WebinarIgnition is now cache- and optimizer-robust by design: participant
    // scripts stay excluded from JS defer/combine/delay on WI pages, timezone and
    // date endpoints tolerate stale nonces, and lead submit refreshes its nonce
    // automatically behind full-page caches. The old "please exclude our script"
    // warning is therefore obsolete and intentionally no longer shown. Scaling
    // guidance lives in the WebinarIgnition Preflight check instead.
    return;
}

add_action( 'admin_footer', 'webinarignition_admin_notice_inline_js' );
function webinarignition_admin_notice_inline_js() {
    // Only show for admins
    if ( !current_user_can( 'manage_options' ) ) {
        return;
    }
    ?>
    <script type="text/javascript">
        (function($){
            var ajaxurl = "<?php 
    echo esc_url( admin_url( 'admin-ajax.php' ) );
    ?>";

            $(document).on('click', '.webinarignition-defer-notice .notice-dismiss', function() {
                $.post(ajaxurl, { 
                    action: 'webinarignition_dismiss_defer_notice',
                    security: '<?php 
    echo esc_js( wp_create_nonce( 'webinarignition_ajax_nonce' ) );
    ?>'
                });
            });
        })(jQuery);
    </script>
    <?php 
}

add_action( 'wp_ajax_webinarignition_dismiss_defer_notice', 'webinarignition_dismiss_defer_notice' );
/**
 * AJAX handler to save dismissal.
 */
function webinarignition_dismiss_defer_notice() {
    // Check user capabilities
    if ( !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [
            'message' => 'Insufficient permissions',
        ], 403 );
        wp_die();
    }
    // Verify nonce
    if ( !isset( $_POST['security'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        wp_die();
    }
    update_option( 'webinarignition_defer_notice_dismissed', 1 );
    wp_send_json_success();
    wp_die();
}

// Remove nopriv hook - this should only be available to authenticated admins
// add_action( 'wp_ajax_nopriv_webinarignition_get_support_users', 'webinarignition_get_support_users' );
add_action( 'wp_ajax_webinarignition_get_support_users', 'webinarignition_get_support_users' );
function webinarignition_get_support_users() {
    // Check user capabilities
    if ( !current_user_can( 'manage_options' ) ) {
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
    $users = get_users();
    wp_send_json_success( $users );
    wp_die();
}

add_action( 'wp_ajax_nopriv_webinarignition_check_if_q_and_a_enabled', 'webinarignition_check_if_q_and_a_enabled' );
add_action( 'wp_ajax_webinarignition_check_if_q_and_a_enabled', 'webinarignition_check_if_q_and_a_enabled' );
function webinarignition_check_if_q_and_a_enabled() {
    if ( !isset( $_POST['security'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( array(
            'message' => 'Invalid nonce',
        ) );
        wp_die();
        // terminate the script if nonce is invalid
    }
    $webinar_id = ( isset( $_POST['webinar_id'] ) ? absint( wp_unslash( $_POST['webinar_id'] ) ) : 0 );
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
    if ( isset( $webinar_data->enable_qa ) && 'yes' !== $webinar_data->enable_qa ) {
        return wp_send_json_success( array(
            'enable_qa' => 'no',
        ) );
    }
    wp_send_json_success( array(
        'enable_qa' => 'yes',
    ) );
}

add_action( 'wp_ajax_webinarignition_set_q_a_status', 'webinarignition_set_q_a_status' );
function webinarignition_set_q_a_status() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    $webinar_id = absint( filter_input( INPUT_POST, 'webinarId', FILTER_SANITIZE_NUMBER_INT ) );
    $status = sanitize_text_field( filter_input( INPUT_POST, 'status' ) );
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
    if ( !webinarignition_ajax_current_user_can_live_console( $webinar_data ) ) {
        wp_send_json_error( array(
            'message' => 'Insufficient permissions',
        ), 403 );
        exit;
    }
    if ( 'hide' === $status ) {
        $webinar_data->enable_qa = 'no';
        update_option( 'webinarignition_campaign_' . $webinar_id, $webinar_data );
        wp_send_json_success( array(
            'webinar_qa' => '1849',
            'status'     => $webinar_data->enable_qa,
        ) );
    } else {
        $webinar_data->enable_qa = 'yes';
        update_option( 'webinarignition_campaign_' . $webinar_id, $webinar_data );
        wp_send_json_success( array(
            'webinar_qa' => '1853',
            'status'     => $webinar_data->enable_qa,
        ) );
    }
}

add_action( 'wp_ajax_nopriv_webinarignition_answer_attendee_question', 'webinarignition_answer_attendee_question' );
add_action( 'wp_ajax_webinarignition_answer_attendee_question', 'webinarignition_answer_attendee_question' );
function webinarignition_answer_attendee_question() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    $webinarId = absint( filter_input( INPUT_POST, 'webinarId', FILTER_SANITIZE_NUMBER_INT ) );
    $attendee_email_raw = ( isset( $_POST['attendeeEmail'] ) ? wp_unslash( $_POST['attendeeEmail'] ) : '' );
    $attendeeEmail = sanitize_email( (string) $attendee_email_raw );
    $emailAnswer = sanitize_textarea_field( filter_input( INPUT_POST, 'answer' ) );
    if ( function_exists( 'wi_qa_format_answer_email_body' ) ) {
        $emailAnswer = wi_qa_format_answer_email_body( $emailAnswer );
    }
    $attendeeQuestion = sanitize_textarea_field( filter_input( INPUT_POST, 'attendeeQuestion' ) );
    $subject = sanitize_text_field( filter_input( INPUT_POST, 'subject' ) );
    $answerText = filter_input( INPUT_POST, 'answerText' );
    $questionId = sanitize_text_field( filter_input( INPUT_POST, 'questionId' ) );
    $supportId = sanitize_text_field( filter_input( INPUT_POST, 'supportId' ) );
    $supportName = wi_get_wp_user_public_display_name( $supportId, sanitize_text_field( filter_input( INPUT_POST, 'supportName' ) ) );
    $emailQAEnabled = sanitize_text_field( filter_input( INPUT_POST, 'emailQAEnabled' ) );
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinarId );
    if ( !webinarignition_ajax_current_user_can_live_console( $webinar_data ) ) {
        wp_send_json_error( array(
            'message' => 'Insufficient permissions',
        ), 403 );
        exit;
    }
    $existing_question = WebinarignitionQA::webinarigntion_get_question( $questionId );
    if ( !empty( $existing_question ) && 'live' === $existing_question['status'] && 'hold' === ($existing_question['attr4'] ?? '') && (int) ($existing_question['attr2'] ?? 0) !== (int) $supportId ) {
        wp_send_json_error( array(
            'code'   => 'held',
            'holder' => wi_get_wp_user_public_display_name( (int) ($existing_question['attr2'] ?? 0), $existing_question['attr5'] ?? '' ),
        ) );
    }
    $answer_text_stored = sanitize_textarea_field( (string) $answerText );
    if ( '' === $answer_text_stored && '' !== $emailAnswer ) {
        $answer_text_stored = $emailAnswer;
    }
    WebinarignitionQA::webinarignition_create_question( array(
        'ID'          => $questionId,
        'status'      => 'done',
        'attr2'       => $supportId,
        'attr3'       => $supportName,
        'attr4'       => '',
        'attr5'       => $supportName,
        'answer'      => $emailAnswer,
        'answer_text' => $answer_text_stored,
    ) );
    $parent = WebinarignitionQA::webinarigntion_get_question( $questionId );
    if ( !empty( $parent ) ) {
        unset($parent['ID']);
        $parent['type'] = 'answer';
        $parent['status'] = 'answer';
        $parent['created'] = current_time( 'mysql' );
        $parent['parent_id'] = $questionId;
        $parent['answer_text'] = $answer_text_stored;
        $answer_id = WebinarignitionQA::webinarignition_create_question( $parent );
    }
    if ( empty( $emailQAEnabled ) || 'off' !== $emailQAEnabled ) {
        $mail_to = ( function_exists( 'wi_qa_resolve_mail_recipient' ) ? wi_qa_resolve_mail_recipient( $attendeeEmail, $parent, $webinar_data ) : $attendeeEmail );
        if ( '' !== $mail_to && is_email( $mail_to ) ) {
            $email_data = new stdClass();
            $email_data->bodyContent = $emailAnswer;
            $email_data->email_subject = $subject;
            $email_data->footerContent = ( !empty( $webinar_data->show_or_hide_local_qstn_answer_email_footer ) && 'show' === $webinar_data->show_or_hide_local_qstn_answer_email_footer ? $webinar_data->qstn_answer_email_footer : '' );
            if ( !empty( $webinar_data->show_or_hide_local_qstn_answer_email_footer ) && 'show' === $webinar_data->show_or_hide_local_qstn_answer_email_footer ) {
                $email_data->footerContent = str_replace( '{YEAR}', gmdate( 'Y' ), $email_data->footerContent );
            }
            $email_data->emailheading = $subject;
            $email_data->emailpreview = $subject;
            $email = new WI_Emails();
            $emailBody = $email->webinarignition_build_email( $email_data );
            $headers = wi_mail_default_headers();
            if ( !wp_mail(
                $mail_to,
                $subject,
                $emailBody,
                $headers
            ) ) {
                WebinarIgnition_Logs::add( __( 'Support answer email could not be sent to', 'webinar-ignition' ) . " {$mail_to}", WebinarIgnition_Logs::LIVE_EMAIL );
            }
        } elseif ( '' !== $attendeeEmail ) {
            WebinarIgnition_Logs::add( __( 'Support answer email could not be sent — no deliverable address for', 'webinar-ignition' ) . " {$attendeeEmail}", WebinarIgnition_Logs::LIVE_EMAIL );
        }
    }
    //end if
    if ( function_exists( 'wi_node_push_questions_signal' ) ) {
        $extra = array();
        if ( !empty( $parent['attr1'] ) && function_exists( 'wi_qa_participant_lead_hash_for_node' ) ) {
            $lead_hash = wi_qa_participant_lead_hash_for_node( $parent['attr1'] );
            if ( '' !== $lead_hash ) {
                $extra['scope'] = 'lead';
                $extra['lead_hash'] = $lead_hash;
            }
        } elseif ( function_exists( 'wi_node_get_lead_hash' ) ) {
            $push_email = $attendeeEmail;
            if ( !empty( $parent['attr1'] ) && function_exists( 'wi_qa_lid_hash_is_valid' ) && wi_qa_lid_hash_is_valid( $parent['attr1'] ) && function_exists( 'wi_qa_synthetic_email_for_lid_hash' ) ) {
                $push_email = wi_qa_synthetic_email_for_lid_hash( $parent['attr1'] );
            }
            $lead_hash = wi_node_get_lead_hash( $push_email );
            if ( '' !== $lead_hash ) {
                $extra['scope'] = 'lead';
                $extra['lead_hash'] = $lead_hash;
            }
        }
        wi_node_push_questions_signal( $webinarId, $extra );
    }
    wp_send_json_success();
}

add_action( 'wp_ajax_nopriv_webinarignition_hold_or_release_console_question', 'webinarignition_hold_or_release_console_question' );
add_action( 'wp_ajax_webinarignition_hold_or_release_console_question', 'webinarignition_hold_or_release_console_question' );
function webinarignition_hold_or_release_console_question() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    $questionId = sanitize_text_field( filter_input( INPUT_POST, 'questionId' ) );
    $webinarId = sanitize_text_field( filter_input( INPUT_POST, 'webinarId' ) );
    $supportId = sanitize_text_field( filter_input( INPUT_POST, 'supportId' ) );
    $wi_console_webinar = WebinarignitionManager::webinarignition_get_webinar_data( absint( $webinarId ) );
    if ( !webinarignition_ajax_current_user_can_live_console( $wi_console_webinar ) ) {
        wp_send_json_error( array(
            'message' => 'Insufficient permissions',
        ), 403 );
        exit;
    }
    global $wpdb;
    $table_db_name = WebinarignitionQA::webinarignition_get_table();
    // Release other questions first
    // Sanitize the input value
    $supportId = intval( $supportId );
    // Assuming $supportId is an integer
    $supportName = wi_get_wp_user_public_display_name( $supportId, sanitize_text_field( filter_input( INPUT_POST, 'supportName' ) ) );
    // Prepare and execute the query
    $questions = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE `attr2` = %d", $supportId ), ARRAY_A );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    foreach ( $questions as $question ) {
        if ( 'hold' === $question['attr4'] ) {
            $wpdb->update( $table_db_name, array(
                'attr2' => '',
                'attr3' => '',
                'attr4' => '',
                'attr5' => '',
            ), array(
                'ID' => $question['ID'],
            ) );
        }
    }
    $questionId = intval( $questionId );
    $target_question = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE `ID` = %d", $questionId ), ARRAY_A );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    if ( wp_validate_boolean( filter_input( INPUT_POST, 'hold' ) ) ) {
        if ( !empty( $target_question ) && 'hold' === $target_question['attr4'] && (int) $target_question['attr2'] !== $supportId ) {
            $holder = wi_get_wp_user_public_display_name( (int) $target_question['attr2'], $target_question['attr5'] );
            wp_send_json_error( array(
                'code'   => 'held',
                'holder' => $holder,
            ) );
        }
        $wpdb->update( $table_db_name, array(
            'attr2' => $supportId,
            'attr3' => $supportName,
            'attr4' => 'hold',
            'attr5' => $supportName,
        ), array(
            'ID' => $questionId,
        ) );
    } else {
        if ( !empty( $target_question ) && 'hold' === $target_question['attr4'] && (int) $target_question['attr2'] !== $supportId ) {
            wp_send_json_success();
        }
        $wpdb->update( $table_db_name, array(
            'attr2' => '',
            'attr3' => '',
            'attr4' => '',
            'attr5' => '',
        ), array(
            'ID' => $questionId,
        ) );
    }
    //end if
    if ( function_exists( 'wi_node_push_questions_signal' ) ) {
        wi_node_push_questions_signal( (int) $webinarId );
    }
    wp_send_json_success();
}

add_action( 'wp_ajax_webinarignition_release_unanswered_questions', 'webinarignition_release_unanswered_questions' );
function webinarignition_release_unanswered_questions() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    $webinarId = sanitize_text_field( filter_input( INPUT_POST, 'webinarId' ) );
    $supportId = sanitize_text_field( filter_input( INPUT_POST, 'supportId' ) );
    // Sanitize the input values
    $webinarId = intval( $webinarId );
    // Assuming $webinarId is an integer
    $supportId = intval( $supportId );
    // Assuming $supportId is an integer
    $wi_console_webinar = WebinarignitionManager::webinarignition_get_webinar_data( $webinarId );
    if ( !webinarignition_ajax_current_user_can_live_console( $wi_console_webinar ) ) {
        wp_send_json_error( array(
            'message' => 'Insufficient permissions',
        ), 403 );
        exit;
    }
    global $wpdb;
    $table_db_name = WebinarignitionQA::webinarignition_get_table();
    // Prepare and execute the query
    $questions = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE `app_id` = %d AND `attr2` = %d", $webinarId, $supportId ), ARRAY_A );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    foreach ( $questions as $question ) {
        if ( 'hold' === $question['attr4'] ) {
            $wpdb->update( $table_db_name, array(
                'attr2' => '',
                'attr3' => '',
                'attr4' => '',
                'attr5' => '',
            ), array(
                'ID' => $question['ID'],
            ) );
        }
    }
    if ( function_exists( 'wi_node_push_questions_signal' ) ) {
        wi_node_push_questions_signal( (int) $webinarId );
    }
    wp_send_json_success();
}

add_action( 'wp_ajax_nopriv_webinarignition_get_answer_template', 'webinarignition_get_answer_template' );
add_action( 'wp_ajax_webinarignition_get_answer_template', 'webinarignition_get_answer_template' );
function webinarignition_get_answer_template() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    $webinarId = sanitize_text_field( filter_input( INPUT_POST, 'webinarId' ) );
    $question_id = absint( filter_input( INPUT_POST, 'questionId', FILTER_SANITIZE_NUMBER_INT ) );
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinarId );
    if ( !webinarignition_ajax_current_user_can_live_console( $webinar_data ) ) {
        wp_send_json_error( array(
            'message' => 'Insufficient permissions',
        ), 403 );
        exit;
    }
    $emailBody = $webinar_data->qstn_answer_email_body;
    $attendee_display_name = '';
    if ( $question_id > 0 && function_exists( 'wi_console_question_attendee_display_name_by_id' ) ) {
        $attendee_display_name = wi_console_question_attendee_display_name_by_id( $question_id, $webinar_data );
    }
    $return = array(
        'template'              => $emailBody,
        'attendee_display_name' => $attendee_display_name,
    );
    wp_send_json_success( $return );
}

add_action( 'wp_ajax_webinarignition_send_test_email', 'webinarignition_send_test_email_callback' );
function webinarignition_send_test_email_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    $required_fields = array(
        'subject',
        'showLocalFooter',
        'emailheadingval',
        'emailpreviewval',
        'bodyContent',
        'footerContent',
        'webinarid',
        'templates_version',
        'use_new_template'
    );
    $post_input = array();
    foreach ( $required_fields as $field ) {
        $post_input[$field] = filter_input( INPUT_POST, $field );
    }
    $email_data = new stdClass();
    $email_data->email_subject = ( isset( $_POST['subject'] ) ? sanitize_text_field( $_POST['subject'] ) : '' );
    //sanitize text data
    $email_data->showLocalFooter = ( isset( $_POST['showLocalFooter'] ) ? sanitize_text_field( $_POST['showLocalFooter'] ) : '' );
    //sanitize text data
    $email_data->emailheading = ( isset( $_POST['emailheadingval'] ) ? sanitize_text_field( $_POST['emailheadingval'] ) : '' );
    //sanitize text data
    $email_data->emailpreview = ( isset( $_POST['emailpreviewval'] ) ? sanitize_text_field( $_POST['emailpreviewval'] ) : '' );
    //sanitize text data
    $email_data->bodyContent = ( isset( $_POST['bodyContent'] ) ? wp_kses_post( $_POST['bodyContent'] ) : '' );
    //sanitize text data
    $email_data->footerContent = ( isset( $_POST['footerContent'] ) ? sanitize_text_field( $_POST['footerContent'] ) : '' );
    //sanitize text data
    $email_data->webinarid = ( isset( $_POST['webinarid'] ) ? absint( $_POST['webinarid'] ) : 0 );
    // validate numbers
    $email_data->templates_version = ( isset( $_POST['templates_version'] ) ? sanitize_text_field( $_POST['templates_version'] ) : '' );
    $email_data->use_new_template = ( isset( $_POST['use_new_template'] ) ? sanitize_text_field( $_POST['use_new_template'] ) : '' );
    if ( 'yes' === $email_data->use_new_template || !empty( $email_data->templates_version ) ) {
        $email = new WI_Emails();
        $emailBody = $email->webinarignition_build_email( $email_data );
    } else {
        $emailHead = WebinarignitionEmailManager::webinarignition_get_email_head();
        $emailBody = $emailHead;
        $emailBody .= $email_data->bodyContent;
    }
    $headers = wi_mail_default_headers();
    $response = array();
    $email = ( isset( $_POST['email'] ) ? sanitize_email( $_POST['email'] ) : '' );
    $subject = ( isset( $_POST['subject'] ) ? sanitize_text_field( $_POST['subject'] ) : '' );
    $email_test_ruuning = wp_mail(
        $email,
        $subject,
        $emailBody,
        $headers
    );
    if ( !$email_test_ruuning ) {
        $response['status'] = 0;
        $response['message'] = __( 'Sorry; email could not be sent.', 'webinar-ignition' );
    } else {
        $response['status'] = 1;
        $response['message'] = __( 'Email was successfully sent.', 'webinar-ignition' );
    }
    echo wp_json_encode( $response );
    die;
}

add_action( 'wp_ajax_nopriv_webinarignition_update_admin_webinar_status', 'webinarignition_update_admin_webinar_status' );
add_action( 'wp_ajax_webinarignition_update_admin_webinar_status', 'webinarignition_update_admin_webinar_status' );
function webinarignition_update_admin_webinar_status() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    if ( !current_user_can( 'edit_posts' ) ) {
        wp_send_json_error( array(
            'message' => __( 'Permission denied.', 'webinar-ignition' ),
        ), 403 );
    }
    // filter_input( INPUT_POST, … ) is unreliable on some PHP-FPM setups; use $_POST with sanitization.
    $webinarId = ( isset( $_POST['webinarId'] ) ? sanitize_text_field( wp_unslash( $_POST['webinarId'] ) ) : '' );
    $webinar_switch = ( isset( $_POST['webinar_switch'] ) ? sanitize_text_field( wp_unslash( $_POST['webinar_switch'] ) ) : '' );
    $valid = array(
        'countdown',
        'live',
        'replay',
        'closed'
    );
    if ( !in_array( $webinar_switch, $valid, true ) || '' === $webinarId ) {
        wp_send_json_error( [
            'message' => 'Invalid webinar status',
        ] );
    }
    $option_key = 'webinarignition_campaign_' . $webinarId;
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinarId );
    if ( !is_object( $webinar_data ) ) {
        wp_send_json_error( [
            'message' => 'Webinar not found',
        ] );
    }
    $post_id = ( class_exists( 'WebinarignitionManager' ) ? (int) WebinarignitionManager::webinarignition_get_webinar_post_id( (int) $webinarId ) : 0 );
    if ( $post_id > 0 && !current_user_can( 'edit_post', $post_id ) && !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array(
            'message' => __( 'Permission denied.', 'webinar-ignition' ),
        ), 403 );
    }
    $old_switch = ( isset( $webinar_data->webinar_switch ) ? (string) $webinar_data->webinar_switch : '' );
    if ( 'closed' === $old_switch && 'closed' !== $webinar_switch && function_exists( 'wi_live_watch_limit_is_reopen_blocked' ) && wi_live_watch_limit_is_reopen_blocked( (int) $webinarId ) ) {
        wp_send_json_error( array(
            'message' => __( 'This webinar was auto-ended after the live watch limit. It must stay closed for at least two hours before you can change the status again.', 'webinar-ignition' ),
        ), 400 );
    }
    $webinar_data->webinar_switch = $webinar_switch;
    $updated = update_option( $option_key, $webinar_data );
    $again = get_option( $option_key );
    $db_ok = $updated || is_object( $again ) && isset( $again->webinar_switch ) && (string) $again->webinar_switch === (string) $webinar_switch;
    if ( !$db_ok ) {
        wp_send_json_error( array(
            'message' => 'Failed to update database option',
        ) );
    }
    if ( 'live' === $webinar_switch && 'live' !== $old_switch && function_exists( 'wi_usage_insights_on_live_started' ) ) {
        wi_usage_insights_on_live_started( (int) $webinarId, $old_switch );
    }
    $node = ( function_exists( 'wi_webinar_broadcast_status_to_node' ) ? wi_webinar_broadcast_status_to_node( $webinarId, $webinar_switch, $webinar_data ) : array(
        'ok'    => true,
        'error' => '',
    ) );
    $node_ok = !empty( $node['ok'] );
    $node_err = ( isset( $node['error'] ) ? (string) $node['error'] : '' );
    wp_send_json_success( array(
        'message'          => 'Webinar status updated successfully',
        'webinar_switch'   => $webinar_switch,
        'node_relayed'     => $node_ok,
        'node_relay_error' => ( $node_ok ? '' : $node_err ),
    ) );
}

function webinarignition_ajax_get_localized_time() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    $time = sanitize_text_field( filter_input( INPUT_POST, 'time' ) );
    echo esc_attr( webinarignition_get_localized_time( $time ) );
    die;
}

add_action( 'wp_ajax_webinarignition_ajax_get_event_tz_time', 'webinarignition_ajax_get_event_tz_time_callback' );
function webinarignition_ajax_get_event_tz_time_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
    }
    if ( !current_user_can( 'edit_posts' ) ) {
        wp_send_json_error( [
            'message' => 'Forbidden',
        ], 403 );
    }
    $tz_string = sanitize_text_field( wp_unslash( $_POST['tz'] ?? '' ) );
    $date_format = sanitize_text_field( wp_unslash( $_POST['date_format'] ?? '' ) );
    $time_format = sanitize_text_field( wp_unslash( $_POST['time_format'] ?? '' ) );
    if ( class_exists( 'WiEventSchedule' ) ) {
        wp_send_json_success( [
            'formatted' => WiEventSchedule::format_current_time_in_tz( $tz_string, $date_format, $time_format ),
        ] );
    }
    wp_send_json_error( [
        'message' => 'WiEventSchedule not available',
    ] );
}

add_action( 'wp_ajax_nopriv_webinarignition_ajax_get_date_format', 'webinarignition_ajax_get_date_format' );
add_action( 'wp_ajax_webinarignition_ajax_get_date_format', 'webinarignition_ajax_get_date_format' );
function webinarignition_ajax_get_date_format() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    $locale = sanitize_text_field( filter_input( INPUT_POST, 'locale' ) );
    $format = sanitize_text_field( filter_input( INPUT_POST, 'format' ) );
    switch_to_locale( $locale );
    echo esc_attr( date_i18n( $format ) );
    restore_previous_locale();
    wp_die();
}

add_action( 'wp_ajax_nopriv_webinarignition_ajax_get_date_in_chosen_language', 'webinarignition_ajax_get_date_in_chosen_language' );
add_action( 'wp_ajax_webinarignition_ajax_get_date_in_chosen_language', 'webinarignition_ajax_get_date_in_chosen_language' );
/**
 * Retrieves the date in localized format, based on the format and language provided.
 */
function webinarignition_ajax_get_date_in_chosen_language() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    $selected_lng = sanitize_text_field( filter_input( INPUT_POST, 'locale' ) );
    $selected_lng_web = 'webinar-ignition-' . $selected_lng;
    require_once ABSPATH . 'wp-admin/includes/translation-install.php';
    $available_languages = webinarignition_get_available_languages();
    $wp_available_languages = get_available_languages();
    if ( get_locale() !== $selected_lng && in_array( $selected_lng_web, $available_languages, true ) && !in_array( $selected_lng, $wp_available_languages, true ) ) {
        $downloaded = wp_download_language_pack( $selected_lng );
        if ( $downloaded ) {
            wp_send_json_success( 'downloaded' );
        }
    } else {
        $response = array();
        $switched_locale = switch_to_locale( $selected_lng );
        $date_format = 'F j, Y';
        if ( $selected_lng === 'de_DE' ) {
            $date_format = 'j. F Y';
            // Dutch format
        }
        $response['date_in_chosen_locale'] = date_i18n( $date_format );
        $response['date_in_chosen_day_D_locale'] = date_i18n( 'D' );
        $response['date_in_chosen_day_l_locale'] = date_i18n( 'l' );
        $response['monthsFull'] = WiDateHelpers::webinarignition_get_locale_months();
        $response['weekdaysFull'] = WiDateHelpers::webinarignition_get_locale_days();
        $response['weekdaysShort'] = WiDateHelpers::webinarignition_get_locale_weekday_abbrev();
        $response['js_date_format'] = webinarignition_convert_php_to_js_date_format( $date_format );
        $response['php_date_format'] = $date_format;
        // Define time formats for each locale
        $time_formats = [
            'en_US' => 'g:i a',
            'af'    => 'g:i a',
            'de_DE' => 'H:i',
            'es_ES' => 'H:i',
            'es_MX' => 'g:i a',
            'fr_FR' => 'H:i',
            'hi_IN' => 'g:i a',
            'hr'    => 'H:i',
            'hu_HU' => 'H:i',
            'it_IT' => 'H:i',
            'ja'    => 'g:i a',
            'nb_NO' => 'H:i',
            'nl_NL' => 'H:i',
            'pl_PL' => 'H:i',
            'pt_BR' => 'H:i',
            'ru_RU' => 'H:i',
            'tr_TR' => 'H:i',
            'uk'    => 'H:i',
            'ur'    => 'g:i a',
            'zh_CN' => 'H:i',
        ];
        // Fallback to default time format if locale is not mapped
        $time_format = ( isset( $time_formats[$selected_lng] ) ? $time_formats[$selected_lng] : 'H:i' );
        $response['php_time_format'] = $time_format;
        $response['time_in_chosen_locale'] = date_i18n( $time_format );
        $response['js_time_format'] = webinarignition_convert_wp_to_js_time_format( $time_format );
        $response['preview_text'] = __( 'Preview:', 'webinar-ignition' );
        $response['custom_text'] = __( 'Custom:', 'webinar-ignition' );
        restore_previous_locale();
        wp_send_json_success( $response );
    }
    //end if
}

add_action( 'wp_ajax_nopriv_webinarignition_ajax_convert_php_to_js_date_format', 'webinarignition_ajax_convert_php_to_js_date_format' );
add_action( 'wp_ajax_webinarignition_ajax_convert_php_to_js_date_format', 'webinarignition_ajax_convert_php_to_js_date_format' );
function webinarignition_ajax_convert_php_to_js_date_format() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    $date_format = sanitize_text_field( filter_input( INPUT_POST, 'date_format' ) );
    $response = array();
    $response['date_format'] = webinarignition_convert_php_to_js_date_format( $date_format );
    wp_send_json_success( $response );
}

add_action( 'wp_ajax_nopriv_webinarignition_ajax_convert_wp_to_js_time_format', 'webinarignition_ajax_convert_wp_to_js_time_format' );
add_action( 'wp_ajax_webinarignition_ajax_convert_wp_to_js_time_format', 'webinarignition_ajax_convert_wp_to_js_time_format' );
function webinarignition_ajax_convert_wp_to_js_time_format() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
        exit;
    }
    $time_format = sanitize_text_field( filter_input( INPUT_POST, 'time_format' ) );
    $response = array();
    $response['time_format'] = webinarignition_convert_wp_to_js_time_format( $time_format );
    wp_send_json_success( $response );
}

// TODO: Need to check how not to duplicate this function, after reviewing the whole plugin structure
if ( !function_exists( 'webinarignition_get_available_languages' ) ) {
    function webinarignition_get_available_languages() {
        $webinarignition_languages = get_available_languages( WEBINARIGNITION_PATH . '/languages/' );
        $loco_translate_languages = get_available_languages( WP_CONTENT_DIR . '/languages/loco/plugins/' );
        $system_languages = get_available_languages( WP_CONTENT_DIR . '/languages/plugins/' );
        $all_languages = array_merge( $loco_translate_languages, $system_languages, $webinarignition_languages );
        $available_languages = array();
        $all_languages_count = count( $all_languages );
        $available_languages_count = count( $available_languages );
        for ($i = 0; $i < $all_languages_count; $i++) {
            if ( strpos( $all_languages[$i], 'webinar-ignition' ) !== false || strpos( $all_languages[$i], 'webinar-ignition' ) !== false ) {
                $available_languages[] = $all_languages[$i];
            }
        }
        for ($i = 0; $i < $available_languages_count; $i++) {
            if ( strpos( $available_languages[$i], 'webinar-ignition-' ) !== false ) {
                $available_languages[$i] = substr( $available_languages[$i], 16 );
            }
            if ( strpos( $available_languages[$i], 'webinar-ignition-' ) !== false ) {
                $available_languages[$i] = substr( $available_languages[$i], 17 );
            }
        }
        return array_unique( $available_languages );
    }

}
//end if
function webinarignition_get_lead_table(  $webinar_type  ) {
    global $wpdb;
    $table = "{$wpdb->prefix}webinarignition_leads";
    $webinar_type = trim( strtolower( $webinar_type ) );
    if ( 'auto' === $webinar_type ) {
        $table = "{$table}_evergreen";
    }
    return $table;
}

function webinarignition_update_webinar_lead_status(  $webinar_type, $lead_id, $fire_status_hooks = true  ) {
    global $wpdb;
    $table_name = webinarignition_get_lead_table( $webinar_type );
    $id_column = 'ID';
    if ( !is_numeric( $lead_id ) ) {
        $id_column = 'hash_ID';
    }
    $id_column = esc_sql( $id_column );
    // Escape column name if necessary
    // Prepare and execute the query
    $data = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table_name}` L WHERE L.`{$id_column}` = %s", $lead_id ), OBJECT );
    if ( !empty( $data ) ) {
        $attended = trim( strtolower( $data->event ) );
        $watched_replay = trim( strtolower( $data->replay ) );
        $status_column_value = 'Yes';
        if ( 'yes' !== $attended ) {
            $status_column = 'event';
        } elseif ( 'yes' !== $watched_replay ) {
            $status_column = 'replay';
        } else {
            $status_column = false;
        }
        if ( !wp_validate_boolean( $status_column ) ) {
            $lead_status = 'attended';
            // Give more logical names to lead status
            if ( 'replay' === $status_column ) {
                $lead_status = 'watched_replay';
            }
            $updated = false;
            if ( $status_column ) {
                $updated = $wpdb->update( $table_name, array(
                    $status_column => $status_column_value,
                ), array(
                    $id_column => $lead_id,
                ) );
            }
            if ( $fire_status_hooks ) {
                do_action( 'webinarignition_lead_updated', $data->ID );
                do_action(
                    'webinarignition_lead_status_changed',
                    $lead_status,
                    $lead_id,
                    $data->app_id
                );
            }
            return !empty( $updated );
        }
    }
    //end if
    return false;
}

/**
 * Check if current logged in user has existing un-attempted lead for the given webinar ID
 *
 * Returns 0 if no lead found, numeric lead ID otherwise
 *
 * @param int    $webinar_id The webinar id.
 * @param string $user_email The webinar associated email.
 * @param string $webinar_type The webinar type.
 *
 * @return int
 */
function webinarignition_existing_lead_id(  $webinar_id, $user_email, $webinar_type = 'auto'  ) {
    $webinar_id = absint( $webinar_id );
    if ( empty( $webinar_id ) || empty( $webinar_type ) || empty( $user_email ) ) {
        return 0;
    }
    global $wpdb;
    $table_lead = ( 'auto' === $webinar_type ? $wpdb->prefix . 'webinarignition_leads_evergreen' : $wpdb->prefix . 'webinarignition_leads' );
    // Escape the table name
    $table_lead = esc_sql( $table_lead );
    // Prepare and execute the query
    $lead_id = $wpdb->get_var( $wpdb->prepare( "SELECT L.ID FROM `{$table_lead}` L WHERE L.app_id = %d AND L.email = %s", $webinar_id, $user_email ) );
    $lead_id = absint( $lead_id );
    return $lead_id;
}

/**
 * Delete lead by ID and webinar type
 *
 * @param int    $lead_id The lead id.
 * @param string $webinar_type The webinar type.
 */
function webinarignition_delete_lead_by_id(  $lead_id, $webinar_type = 'auto'  ) {
    global $wpdb;
    if ( 'auto' === $webinar_type ) {
        $table_lead = $wpdb->prefix . 'webinarignition_leads_evergreen';
        $table_lead_meta = $wpdb->prefix . 'webinarignition_lead_evergreenmeta';
    } else {
        $table_lead = $wpdb->prefix . 'webinarignition_leads';
        $table_lead_meta = $wpdb->prefix . 'webinarignition_leadmeta';
    }
    $lead_id = absint( $lead_id );
    $lead_deleted = $wpdb->delete( $table_lead, array(
        'ID' => $lead_id,
    ), array('%d') );
    if ( $lead_deleted ) {
        $wpdb->delete( $table_lead_meta, array(
            'lead_id' => $lead_id,
        ), array('%d') );
    }
}

/**
 * @param obj    $webinar_data The webinar data.
 * @param obj    $lead The lead data..
 * @param string $status The lead status.
 */
function webinarignition_mark_lead_status(  $webinar_data, $lead, $status  ) {
    if ( !empty( $webinar_data ) && !empty( $lead ) ) {
        $is_auto = webinarignition_is_auto( $webinar_data );
        global $wpdb;
        $leads_table = "{$wpdb->prefix}webinarignition_leads";
        if ( $is_auto ) {
            $leads_table .= '_evergreen';
        }
        $wpdb->update( $leads_table, array(
            'lead_status' => $status,
        ), array(
            'ID'     => $lead->ID,
            'app_id' => $webinar_data->id,
        ) );
        if ( 'attending' === $status ) {
            $status = 'attended';
        }
        do_action(
            'webinarignition_lead_status_changed',
            $status,
            $lead->ID,
            $webinar_data->id
        );
        return true;
    }
    //end if
    return false;
}

function webinarignition_mark_lead_watched() {
    check_admin_referer( 'webinarignition_mark_lead_status', 'nonce' );
    if ( !wp_doing_ajax() ) {
        return;
    }
    $response_type = 'error';
    if ( isset( $_POST['webinar_id'] ) && isset( $_POST['lead_id'] ) ) {
        if ( function_exists( 'wi_ajax_skip_lead_status_write' ) && wi_ajax_skip_lead_status_write( wp_unslash( $_POST['lead_id'] ) ) ) {
            $response_type = 'success';
        } else {
            $webinar_id = absint( $_POST['webinar_id'] );
            $lead_id = absint( $_POST['lead_id'] );
            $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
            $lead = webinarignition_get_lead_info( $lead_id, $webinar_data, false );
            if ( 'watched' !== $lead->lead_status ) {
                if ( webinarignition_mark_lead_status( $webinar_data, $lead, 'watched' ) ) {
                    $response_type = 'success';
                }
            }
        }
    }
    call_user_func( "wp_send_json_{$response_type}" );
}

add_action( 'wp_ajax_nopriv_webinarignition_lead_mark_watched', 'webinarignition_mark_lead_watched' );
add_action( 'wp_ajax_webinarignition_lead_mark_watched', 'webinarignition_mark_lead_watched' );
function webinarignition_mark_lead_attended() {
    check_admin_referer( 'webinarignition_mark_lead_status', 'nonce' );
    if ( !wp_doing_ajax() ) {
        return;
    }
    $response_type = 'error';
    if ( isset( $_POST['webinar_id'] ) && isset( $_POST['lead_id'] ) ) {
        if ( function_exists( 'wi_ajax_skip_lead_status_write' ) && wi_ajax_skip_lead_status_write( wp_unslash( $_POST['lead_id'] ) ) ) {
            $response_type = 'success';
        } else {
            $webinar_id = absint( $_POST['webinar_id'] );
            $lead_id = absint( $_POST['lead_id'] );
            $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
            $lead = webinarignition_get_lead_info( $lead_id, $webinar_data, false );
            if ( 'attended' !== $lead->lead_status ) {
                if ( empty( $lead->lead_status ) ) {
                    if ( webinarignition_mark_lead_status( $webinar_data, $lead, 'attended' ) ) {
                        $response_type = 'success';
                    }
                }
            }
        }
    }
    call_user_func( "wp_send_json_{$response_type}" );
}

add_action( 'wp_ajax_nopriv_webinarignition_lead_mark_attended', 'webinarignition_mark_lead_attended' );
add_action( 'wp_ajax_webinarignition_lead_mark_attended', 'webinarignition_mark_lead_attended' );
function webinarignition_mark_lead_attending() {
    if ( !isset( $_POST['nonce'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( array(
            'message' => 'Invalid nonce',
        ) );
        wp_die();
        // Terminate the script if nonce is invalid
    }
    if ( !wp_doing_ajax() ) {
        return;
    }
    $response_type = 'error';
    if ( isset( $_POST['webinar_id'] ) && isset( $_POST['lead_id'] ) ) {
        $lead_id = wp_unslash( $_POST['lead_id'] );
        if ( function_exists( 'wi_ajax_skip_lead_status_write' ) && wi_ajax_skip_lead_status_write( $lead_id ) ) {
            $response_type = 'success';
            call_user_func( "wp_send_json_{$response_type}" );
            return;
        }
        $webinar_id = absint( $_POST['webinar_id'] );
        $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
        $lead = webinarignition_get_lead_info( $lead_id, $webinar_data );
        if ( isset( $lead->lead_status ) && in_array( (string) $lead->lead_status, array('attending', 'attended', 'complete'), true ) ) {
            $response_type = 'success';
        } elseif ( !isset( $lead->lead_status ) || 'watched' !== $lead->lead_status ) {
            if ( webinarignition_mark_lead_status( $webinar_data, $lead, 'attending' ) ) {
                $response_type = 'success';
                // Sync legacy event/replay columns without a second Webhook "attended" fire (sentinel also used update_view_status).
                webinarignition_update_webinar_lead_status( $webinar_data->webinar_date, $lead_id, false );
            }
        }
    }
    call_user_func( "wp_send_json_{$response_type}" );
}

add_action( 'wp_ajax_nopriv_webinarignition_lead_mark_attending', 'webinarignition_mark_lead_attending' );
add_action( 'wp_ajax_webinarignition_lead_mark_attending', 'webinarignition_mark_lead_attending' );
function webinarignition_mark_lead_complete() {
    if ( !isset( $_POST['nonce'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( array(
            'message' => 'Invalid nonce',
        ) );
        wp_die();
        // Terminate the script if nonce is invalid
    }
    if ( !wp_doing_ajax() ) {
        return;
    }
    $response_type = 'error';
    if ( isset( $_POST['webinar_id'] ) && isset( $_POST['lead_id'] ) ) {
        $lead_id = wp_unslash( $_POST['lead_id'] );
        if ( function_exists( 'wi_ajax_skip_lead_status_write' ) && wi_ajax_skip_lead_status_write( $lead_id ) ) {
            $response_type = 'success';
            call_user_func( "wp_send_json_{$response_type}" );
            return;
        }
        $webinar_id = absint( $_POST['webinar_id'] );
        $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
        $lead = webinarignition_get_lead_info( $lead_id, $webinar_data, false );
        if ( isset( $lead ) && 'watched' !== $lead->lead_status ) {
            if ( webinarignition_mark_lead_status( $webinar_data, $lead, 'complete' ) ) {
                $response_type = 'success';
            }
        }
    }
    call_user_func( "wp_send_json_{$response_type}" );
}

add_action( 'wp_ajax_nopriv_webinarignition_lead_mark_complete', 'webinarignition_mark_lead_complete' );
add_action( 'wp_ajax_webinarignition_lead_mark_complete', 'webinarignition_mark_lead_complete' );
// Bump CTA iframe version so all clients reload iframe via polling
add_action( 'wp_ajax_nopriv_webinarignition_bump_cta_version', 'webinarignition_bump_cta_version' );
add_action( 'wp_ajax_webinarignition_bump_cta_version', 'webinarignition_bump_cta_version' );
function webinarignition_bump_cta_version() {
    if ( !isset( $_POST['security'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( array(
            'message' => 'Invalid security token',
        ), 403 );
        wp_die();
    }
    $ID = ( isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '' );
    $cta_id = ( isset( $_POST['cta_id'] ) ? sanitize_text_field( wp_unslash( $_POST['cta_id'] ) ) : '' );
    if ( empty( $ID ) || '' === $cta_id ) {
        wp_send_json_error( array(
            'message' => 'Missing parameters',
        ), 400 );
        wp_die();
    }
    $results = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
    if ( is_object( $results ) && function_exists( 'wi_webinarignition_normalize_live_ctas' ) ) {
        $results->live_ctas = wi_webinarignition_normalize_live_ctas( ( isset( $results->live_ctas ) ? $results->live_ctas : null ) );
    }
    if ( !property_exists( $results, 'live_ctas' ) || !is_array( $results->live_ctas ) || !isset( $results->live_ctas[$cta_id] ) ) {
        wp_send_json_error( array(
            'message' => 'CTA not found',
        ), 404 );
        wp_die();
    }
    $current_ver = ( isset( $results->live_ctas[$cta_id]['iframe_ver'] ) ? intval( $results->live_ctas[$cta_id]['iframe_ver'] ) : 0 );
    $results->live_ctas[$cta_id]['iframe_ver'] = (string) ($current_ver + 1);
    $activation_seq = (int) get_option( 'webinarignition_cta_activation_seq_' . $ID, 0 );
    $activation_seq++;
    update_option( 'webinarignition_cta_activation_seq_' . $ID, $activation_seq, false );
    $results->live_ctas[$cta_id]['wi_activated_seq'] = $activation_seq;
    $updated = update_option( 'webinarignition_campaign_' . $ID, $results );
    if ( $updated || true ) {
        $front_cta_id = ( function_exists( 'wi_get_live_cta_front_cta_id' ) ? wi_get_live_cta_front_cta_id( $results->live_ctas ) : 0 );
        $cta_position = ( isset( $results->live_ctas[$cta_id]['cta_position'] ) ? sanitize_key( (string) $results->live_ctas[$cta_id]['cta_position'] ) : '' );
        update_option( 'webinarignition_cta_last_changed_' . $ID, array(
            'cta_id'       => absint( $cta_id ),
            'cta_position' => $cta_position,
            'change_type'  => 'reload',
            'iframe_ver'   => $results->live_ctas[$cta_id]['iframe_ver'],
        ), false );
        if ( function_exists( 'wi_invalidate_cta_poll_response_cache' ) ) {
            wi_invalidate_cta_poll_response_cache( $ID );
        } elseif ( function_exists( 'wi_invalidate_global_hash_cache' ) ) {
            wi_invalidate_global_hash_cache( $ID );
        }
        // Send notification to Node.js server
        $notification_service_url = ( function_exists( 'wi_node_get_cta_updated_url' ) ? wi_node_get_cta_updated_url() : 'https://nodejs-small-wildflower-8030.fly.dev/cta-updated' );
        $data = ( function_exists( 'wi_node_cta_broadcast_body' ) ? wi_node_cta_broadcast_body( $ID, array(
            'action'       => 'iframe_version_bumped',
            'title'        => ( isset( $results->webinarURLName2 ) ? $results->webinarURLName2 : 'Webinar CTA' ),
            'cta_id'       => $cta_id,
            'iframe_ver'   => $results->live_ctas[$cta_id]['iframe_ver'],
            'front_cta_id' => absint( $front_cta_id ),
            'cta_position' => $cta_position,
        ) ) : array(
            'id'           => 'webinarID-' . $ID,
            'webinar_id'   => (string) $ID,
            'site'         => site_url(),
            'action'       => 'iframe_version_bumped',
            'title'        => ( isset( $results->webinarURLName2 ) ? $results->webinarURLName2 : 'Webinar CTA' ),
            'cta_id'       => $cta_id,
            'iframe_ver'   => $results->live_ctas[$cta_id]['iframe_ver'],
            'front_cta_id' => absint( $front_cta_id ),
            'cta_position' => $cta_position,
            'timestamp'    => current_time( 'c' ),
        ) );
        $response = ( function_exists( 'wi_node_wp_remote_post_json_logged' ) ? wi_node_wp_remote_post_json_logged( $notification_service_url, array(
            'method'   => 'POST',
            'headers'  => array(
                'Content-Type' => 'application/json',
            ),
            'body'     => json_encode( $data ),
            'timeout'  => 3,
            'blocking' => false,
        ) ) : wp_remote_post( $notification_service_url, array(
            'method'   => 'POST',
            'headers'  => array(
                'Content-Type' => 'application/json',
            ),
            'body'     => json_encode( $data ),
            'timeout'  => 3,
            'blocking' => false,
        ) ) );
        if ( is_wp_error( $response ) ) {
        }
        wp_send_json_success( array(
            'iframe_ver'   => $results->live_ctas[$cta_id]['iframe_ver'],
            'cta_position' => $results->live_ctas[$cta_id]['cta_position'],
            'front_cta_id' => absint( $front_cta_id ),
        ) );
    } else {
        wp_send_json_error( array(
            'message' => 'Failed to update CTA version',
        ) );
    }
}
