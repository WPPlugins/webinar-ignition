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
if ( !function_exists( 'webinarignition_get_privacy_timezone_identifier_list' ) ) {
    /**
     * IANA identifiers for the privacy-region hint (EU/EEA + UK/CH + Brazil, Canada, US).
     *
     * Built from country codes via DateTimeZone::listIdentifiers(PER_COUNTRY, …) instead of a
     * hand-kept list, so territories are complete and stay correct across tzdata updates.
     * Filterable via `webinarignition_privacy_timezone_identifiers`.
     *
     * @return string[]
     */
    function webinarignition_get_privacy_timezone_identifier_list() {
        $countries = array(
            // EU / EEA.
            'AT',
            'BE',
            'BG',
            'HR',
            'CY',
            'CZ',
            'DK',
            'EE',
            'FI',
            'FR',
            'DE',
            'GR',
            'HU',
            'IE',
            'IT',
            'LV',
            'LT',
            'LU',
            'MT',
            'NL',
            'PL',
            'PT',
            'RO',
            'SK',
            'SI',
            'ES',
            'SE',
            'IS',
            'LI',
            'NO',
            // UK, CH and the extra privacy regions.
            'GB',
            'CH',
            'BR',
            'CA',
            'US',
        );
        $list = array();
        if ( class_exists( 'DateTimeZone' ) ) {
            foreach ( $countries as $cc ) {
                $identifiers = DateTimeZone::listIdentifiers( DateTimeZone::PER_COUNTRY, $cc );
                if ( is_array( $identifiers ) ) {
                    foreach ( $identifiers as $identifier ) {
                        $list[] = $identifier;
                    }
                }
            }
        }
        $list = array_values( array_unique( $list ) );
        return (array) apply_filters( 'webinarignition_privacy_timezone_identifiers', $list );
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
if ( !function_exists( 'wi_lead_utm_columns_from_request' ) ) {
    /**
     * Pick the five canonical UTM parameters out of a request payload.
     *
     * Only non-empty values are returned. Registration must never wipe stored UTM
     * data with an empty string (returning lead, no fresh UTM on the URL → old UTM
     * stays). "Always track when present, no field mapping needed."
     *
     * @param array $input Raw request array (e.g. $_POST).
     * @return array<string,string> Column => sanitized value.
     */
    function wi_lead_utm_columns_from_request(  $input  ) {
        $utm_keys = array(
            'utm_source',
            'utm_medium',
            'utm_campaign',
            'utm_term',
            'utm_content'
        );
        $out = array();
        foreach ( $utm_keys as $utm_key ) {
            $utm_raw = ( isset( $input[$utm_key] ) && is_string( $input[$utm_key] ) ? (string) $input[$utm_key] : '' );
            $utm_val = trim( sanitize_text_field( wp_unslash( $utm_raw ) ) );
            if ( '' !== $utm_val ) {
                $out[$utm_key] = $utm_val;
            }
        }
        return $out;
    }

    /**
     * Collect the five UTM values for the CURRENT request using the same source chain as
     * auto-register.php: $_GET, then REQUEST_URI, then the per-campaign UTM cookie, then
     * HTTP_REFERER. Only non-empty values are returned.
     *
     * @param int         $webinar_id     Campaign id (for the per-campaign cookie lookup).
     * @param bool|null   $derived_source By-ref: set true when utm_source came from the
     *                                    referrer-DOMAIN fallback (not URL/POST/cookie/query),
     *                                    so a re-registration can tell "derived" from "real".
     * @return array<string,string>
     */
    function wi_lead_utm_request_values(  $webinar_id = 0, &$derived_source = null  ) {
        $derived_source = false;
        $utm = array();
        if ( function_exists( 'wi_lead_utm_columns_from_request' ) ) {
            $utm = wi_lead_utm_columns_from_request( $_GET );
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }
        if ( empty( $utm ) && isset( $_SERVER['REQUEST_URI'] ) ) {
            $wi_qs = (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_QUERY );
            if ( '' !== $wi_qs ) {
                parse_str( $wi_qs, $wi_parsed );
                $utm = ( function_exists( 'wi_lead_utm_columns_from_request' ) ? wi_lead_utm_columns_from_request( $wi_parsed ) : array() );
            }
        }
        if ( empty( $utm ) && (int) $webinar_id > 0 && function_exists( 'wi_funnel_utm_cookie_map' ) ) {
            $wi_utm_cookie = wi_funnel_utm_cookie_map( (int) $webinar_id );
            if ( !empty( $wi_utm_cookie ) ) {
                $utm = $wi_utm_cookie;
            }
        }
        if ( empty( $utm ) && isset( $_SERVER['HTTP_REFERER'] ) && function_exists( 'wi_lead_utm_columns_from_request' ) ) {
            $wi_ref = (string) wp_unslash( $_SERVER['HTTP_REFERER'] );
            $wi_ref_q = (string) wp_parse_url( $wi_ref, PHP_URL_QUERY );
            if ( '' !== $wi_ref_q ) {
                parse_str( $wi_ref_q, $wi_ref_p );
                $wi_utm_ref = wi_lead_utm_columns_from_request( $wi_ref_p );
                if ( !empty( $wi_utm_ref ) ) {
                    $utm = $wi_utm_ref;
                }
            }
        }
        // Referrer-domain fallback: nothing carried a utm_source yet → derive one from the
        // referrer host (facebook.com → facebook, mail.google.com → email). Never overwrites an
        // existing source and never invents a utm_medium. DNT suppresses the derivation.
        if ( !isset( $utm['utm_source'] ) && isset( $_SERVER['HTTP_REFERER'] ) && function_exists( 'wi_source_from_referrer' ) && function_exists( 'wi_funnel_dnt_requested' ) && !wi_funnel_dnt_requested() ) {
            $wi_ref_source = wi_source_from_referrer( (string) wp_unslash( $_SERVER['HTTP_REFERER'] ) );
            if ( '' !== $wi_ref_source ) {
                $utm['utm_source'] = $wi_ref_source;
                $derived_source = true;
            }
        }
        return $utm;
    }

    /**
     * Combine the five UTM values into a URL query string in order
     * source,medium,campaign,term,content — only non-empty values, each URL-encoded.
     *
     * @param array $utm_values Column => value map.
     * @return string
     */
    function wi_lead_utm_combined_query(  $utm_values  ) {
        $parts = array();
        foreach ( array(
            'utm_source',
            'utm_medium',
            'utm_campaign',
            'utm_term',
            'utm_content'
        ) as $utm_key ) {
            $utm_val = ( isset( $utm_values[$utm_key] ) ? trim( (string) $utm_values[$utm_key] ) : '' );
            if ( '' === $utm_val ) {
                continue;
            }
            $parts[] = $utm_key . '=' . rawurlencode( $utm_val );
        }
        return implode( '&', $parts );
    }

}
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
    // Cloudflare Turnstile — off unless both keys are set (inc/wi-turnstile.php); if the
    // check service is unreachable the registration still goes through (fail-open by design).
    if ( function_exists( 'wi_turnstile_verify' ) && !wi_turnstile_verify( wp_unslash( $_POST['cf_turnstile_token'] ?? '' ) ) ) {
        wp_send_json_error( array(
            'message' => __( 'We could not confirm you are human. Please try again.', 'webinar-ignition' ),
        ), 403 );
        exit;
    }
    $post_input = array();
    $post_input['name'] = sanitize_text_field( filter_input( INPUT_POST, 'name' ) );
    $post_input['firstName'] = sanitize_text_field( filter_input( INPUT_POST, 'firstName' ) );
    $post_input['email'] = ( isset( $_POST['email'] ) ? sanitize_email( filter_input( INPUT_POST, 'email', FILTER_SANITIZE_EMAIL ) ) : '' );
    $post_input['phone'] = ( function_exists( 'wi_normalize_phone_e164' ) ? wi_normalize_phone_e164( sanitize_text_field( filter_input( INPUT_POST, 'phone' ) ) ) : sanitize_text_field( filter_input( INPUT_POST, 'phone' ) ) );
    $post_input['source'] = sanitize_text_field( filter_input( INPUT_POST, 'source', FILTER_UNSAFE_RAW ) );
    $post_input['gdpr_data'] = sanitize_text_field( filter_input( INPUT_POST, 'gdpr_data', FILTER_UNSAFE_RAW ) );
    $post_input['ip'] = sanitize_text_field( filter_input( INPUT_POST, 'ip', FILTER_UNSAFE_RAW ) );
    $post_input['timezone'] = sanitize_text_field( filter_input( INPUT_POST, 'timezone', FILTER_UNSAFE_RAW ) );
    $post_input['optGDPR_PP'] = sanitize_text_field( filter_input( INPUT_POST, 'optGDPR_PP', FILTER_UNSAFE_RAW ) );
    $post_input['id'] = absint( filter_input( INPUT_POST, 'id', FILTER_UNSAFE_RAW ) );
    // #A1UTM: automatic UTM tracking — any utm_* present in the registration request is stored.
    $wi_utm_post = wi_lead_utm_columns_from_request( $_POST );
    // phpcs:ignore WordPress.Security.NonceVerification.Missing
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
    // #A1UTMSRC: when the form POST carried no utm_source, fall back to the per-campaign
    // cookie (beacon: URL UTM or referrer host) and the request context. Fills the source only.
    // The client marks its referrer-derived source with wi_utm_source_derived so it stays
    // distinguishable from a real URL/POST UTM on re-registration.
    $wi_utm_derived = !empty( $_POST['wi_utm_source_derived'] );
    // phpcs:ignore WordPress.Security.NonceVerification.Missing
    if ( !isset( $wi_utm_post['utm_source'] ) && !empty( $post_input['id'] ) && function_exists( 'wi_lead_utm_request_values' ) ) {
        $wi_utm_ctx_derived = false;
        $wi_utm_ctx = wi_lead_utm_request_values( (int) $post_input['id'], $wi_utm_ctx_derived );
        if ( isset( $wi_utm_ctx['utm_source'] ) ) {
            $wi_utm_post['utm_source'] = $wi_utm_ctx['utm_source'];
            $wi_utm_derived = !empty( $wi_utm_ctx_derived );
        }
    }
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
    // Two zones, two meanings (Tobias 2026-10-15, mirrors the 1-click path at ~line 1592):
    //   - lead_browser_and_os = the DEVICE/participant zone from the browser (Intl) — per person.
    //     When the browser sends nothing, this stays EMPTY ("unknown"), never the campaign zone.
    //   - lead_timezone       = the EVENT wall clock a TY/reminder mail must show. For a live
    //     webinar this stays the campaign zone, because that is the wall clock the participant
    //     was invited to. TY/mails prefer lead_timezone, then lead_browser_and_os, then campaign.
    // Why: before this split the normal form path copied the campaign zone (e.g. America/Panama)
    // into lead_browser_and_os whenever the browser sent nothing, so every such lead *looked*
    // like a Panama participant (measured 2026-10-15: 8 of 11 filled leads = America/Panama).
    if ( class_exists( 'WiEventSchedule' ) && '' !== trim( $wi_live_lead_tz ) ) {
        $wi_live_lead_tz = WiEventSchedule::normalize_tz( $wi_live_lead_tz );
    } elseif ( class_exists( 'WiEventSchedule' ) && !empty( $webinar_data->webinar_timezone ) ) {
        $wi_live_lead_tz = WiEventSchedule::normalize_tz( $webinar_data->webinar_timezone );
    }
    $wi_live_lead_tz_browser = '';
    if ( class_exists( 'WiEventSchedule' ) && '' !== trim( $wi_live_lead_tz_discovered ) ) {
        $wi_live_lead_tz_browser = WiEventSchedule::normalize_tz( $wi_live_lead_tz_discovered );
    }
    // #A1TZSPLIT: do NOT fall back to the event/campaign zone here. An unknown participant zone
    // must stay unknown so it is not mistaken for a real location (and not mailed at Panama time).
    if ( !empty( $webinar_data->webinar_lang ) ) {
        $applang = $webinar_data->webinar_lang;
        switch_to_locale( $applang );
        WebinarignitionManager::webinarignition_load_participant_textdomain( $applang );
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
    // P0b Single-Lead: fetch full row (ID + hash_ID + trk2 + utm_source) so same-email re-reg can
    // REUSE instead of delete — utm_source also tells the reuse whether its stored source is set.
    $lead = $wpdb->get_row( $wpdb->prepare( "SELECT ID, hash_ID, trk2, utm_source FROM {$table_db_name} WHERE email = %s AND app_id = %d", $post_input['email'], $post_input['id'] ) );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    $wi_reuse_lead = false;
    // Identity gate (2026-11-24, Scanner-Befund webinarignition_add_lead): die Zeile wird ueber
    // die GETIPPTE E-Mail gefunden, und das beweist nichts. Reuse, Delete und das Aufheben eines
    // Abmelde-Vermerks brauchen jetzt einen Nachweis, dass die Zeile diesem Besucher gehoert:
    // die Anfrage-Kennung, die genau auf diese Zeile fuehrt (40-Hex-Hash, oder Zahl plus Kampagne
    // aus dem eigenen signierten Cookie), oder das eigene signierte Kampagnen-Cookie mit dieser
    // Zeile. Ohne Nachweis bleibt die Zeile unveraendert, und die Anmeldung wird eine eigene Zeile.
    $wi_own_lead_row = null;
    if ( $lead ) {
        $wi_lid_raw = ( function_exists( 'wi_lead_request_lid_value' ) ? wi_lead_request_lid_value() : '' );
        $wi_own_lead_row = ( '' !== $wi_lid_raw && function_exists( 'wi_lead_own_row_from_request_lid' ) ? wi_lead_own_row_from_request_lid( $wi_lid_raw, $table_db_name, true ) : null );
    }
    $wi_row_is_own = false;
    if ( $lead ) {
        $wi_lead_row_id = (int) $lead->ID;
        $wi_own_row_id = ( is_object( $wi_own_lead_row ) ? (int) $wi_own_lead_row->ID : 0 );
        $wi_campaign_id = (int) $post_input['id'];
        $wi_row_is_own = 0 !== $wi_own_row_id && $wi_own_row_id === $wi_lead_row_id || function_exists( 'wi_lead_row_matches_own_cookie' ) && wi_lead_row_matches_own_cookie( $wi_lead_row_id, $wi_campaign_id );
    }
    if ( $lead && $wi_row_is_own ) {
        $is_unsubscribed_to_all = update_option( 'lead_data_restricted_mails' . $post_input['email'], false );
        $webinar_restricted_emails = get_option( 'webinar_data_restricted_mails' . $post_input['id'], array() );
        if ( in_array( $post_input['email'], $webinar_restricted_emails ) ) {
            $key = array_search( $post_input['email'], $webinar_restricted_emails );
            if ( $key !== false ) {
                unset($webinar_restricted_emails[$key]);
            }
            update_option( 'webinar_data_restricted_mails' . $post_input['id'], $webinar_restricted_emails );
        }
        if ( wi_single_lead_should_reuse_existing( $webinar_data, $lead ) ) {
            // Reuse: update mutable fields only — never trk2, never hash_ID.
            $wi_reuse_update = array(
                'name'                => $post_input['name'],
                'phone'               => $post_input['phone'],
                'gdpr_data'           => $post_input['gdpr_data'],
                'lead_browser_and_os' => $wi_live_lead_tz_browser,
            );
            if ( function_exists( 'wi_leads_live_has_timezone_column' ) && wi_leads_live_has_timezone_column() ) {
                $wi_reuse_update['lead_timezone'] = $wi_live_lead_tz;
            }
            // #A1UTM: re-registration with fresh UTM values refreshes them; empty stays untouched.
            // #A1UTMSRC: a referrer-DERIVED source may only fill an empty stored utm_source — a
            // real URL/POST/cookie UTM still refreshes. First registration wins over derivation.
            if ( $wi_utm_derived && isset( $wi_utm_post['utm_source'] ) && '' !== (string) $lead->utm_source ) {
                unset($wi_utm_post['utm_source']);
            }
            $wi_reuse_update = array_merge( $wi_reuse_update, $wi_utm_post );
            $wpdb->update( $table_db_name, $wi_reuse_update, array(
                'ID' => (int) $lead->ID,
            ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wi_reuse_lead = true;
            // #B1-R2: re-arm the per-lead mail dedup so the live signup + admin notice fire again
            // on this re-registration (the stable reused ID would otherwise suppress them forever).
            if ( function_exists( 'wi_mail_lead_reuse_rearm' ) ) {
                wi_mail_lead_reuse_rearm( (int) $post_input['id'], (int) $lead->ID );
            }
        } else {
            $wpdb->delete( $table_db_name, [
                'email'  => $post_input['email'],
                'app_id' => $post_input['id'],
            ], ['%s', '%s'] );
            $lead = null;
        }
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
    // #A1UTM: automatic UTM tracking — present utm_* values ride along on the new lead row.
    $data = array_merge( $data, $wi_utm_post );
    if ( $wi_reuse_lead ) {
        // Reused existing lead — skip insert, keep stable ID + hash_ID.
        $out = (int) $lead->ID;
        $hash_ID = $lead->hash_ID;
    } else {
        $wi_live_insert = wi_insert_live_lead( array(
            'webinar_id' => $post_input['id'],
            'email'      => $post_input['email'],
            'row'        => $data,
        ) );
        if ( empty( $wi_live_insert['success'] ) ) {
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
        $out = (int) $wi_live_insert['lead_id'];
        $hash_ID = $wi_live_insert['hash_ID'];
    }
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
    // Stufe B FUND 2: make sure the response carries a tab handle even if the hook above did not
    // open one (e.g. WP2Leads defers the signup hook). Additive — a hook-opened handle wins.
    wi_participant_registration_ensure_tab_token(
        $post_input['id'],
        $out,
        $post_input['email'],
        $post_input['name']
    );
    // Build lead details string once (used by email_signup=off branch + normal registration logs).
    $lead_details_string = "Name: {$post_input['name']}\nEmail: {$post_input['email']}\n";
    if ( isset( $post_input['phone'] ) && 'undefined' !== $post_input['phone'] ) {
        $lead_details_string .= "Phone: {$post_input['phone']}";
    }
    // registration email has been disabled in notification settings
    if ( 'off' === $webinar_data->email_signup ) {
        WebinarIgnition_Logs::add( __( 'New Lead Added', 'webinar-ignition' ) . "\n{$lead_details_string}\n\n" . __( 'Not sending registration email (DISABLED)', 'webinar-ignition' ), $post_input['id'], WebinarIgnition_Logs::LIVE_EMAIL );
        if ( $is_lead_protected ) {
            wi_participant_registration_emit_lead( $hash_ID, true );
        } else {
            wi_participant_registration_emit_lead( $out, false );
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
            wi_participant_registration_emit_lead( $hash_ID, true );
        } else {
            wi_participant_registration_emit_lead( $out, false );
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
    // Stufe B: no-JS server route — keep the TY tab-bound with the handle (Satz 1).
    if ( !empty( $result['wi_ptab'] ) ) {
        $target = add_query_arg( 'wi_ptab', $result['wi_ptab'], $target );
    }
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
    $hash_ID = ( isset( $leadInfo->hash_ID ) ? $leadInfo->hash_ID : '' );
    if ( !empty( $webinar_data->webinar_lang ) ) {
        $applang = $webinar_data->webinar_lang;
        switch_to_locale( $applang );
        WebinarignitionManager::webinarignition_load_participant_textdomain( $applang );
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
    // Identity (Patchstack 35263, 2026-11-03): ONE value, ONE check, ONE lookup.
    // Before, the gate inspected the raw ?lid while the query used a second, differently
    // filtered copy of it. FILTER_SANITIZE_NUMBER_INT strips letters and absint() collapses a
    // 40-hex string to a small number, so "aaaa...aaa1" passed the gate as a hash and then read
    // lead 1. The resolver below gets the raw request string and queries exactly it: a hash is
    // never turned into a number, a number is never padded into a hash.
    global $wpdb;
    $wi_lid_raw = ( isset( $_GET['lid'] ) && is_scalar( $_GET['lid'] ) ? trim( rawurldecode( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) ) ) : '' );
    $lead = ( function_exists( 'wi_lead_own_row_from_request_lid' ) ? wi_lead_own_row_from_request_lid( $wi_lid_raw, $wpdb->prefix . 'webinarignition_leads_evergreen' ) : null );
    if ( is_object( $lead ) ) {
        // Ausgabe (Gegenpruefung 2026-11-03): der Resolver liefert die ganze Zeile. Davon gehen nur
        // die sechs Felder hinaus, die das Frontend braucht. hash_ID ist der Zugangsschluessel
        // selbst, trk3 die IP, gdpr_data und die utm-Felder gehoeren nicht in eine oeffentliche
        // Antwort ohne Anmeldung.
        $wi_lead_out = new stdClass();
        foreach ( array(
            'app_id',
            'name',
            'email',
            'phone',
            'date_picked_and_live',
            'lead_timezone'
        ) as $wi_lead_field ) {
            $wi_lead_out->{$wi_lead_field} = ( isset( $lead->{$wi_lead_field} ) ? $lead->{$wi_lead_field} : '' );
        }
        $lead_name_for_split = ( isset( $wi_lead_out->name ) ? (string) $wi_lead_out->name : '' );
        if ( !isset( $wi_lead_out->lname ) && false !== strrpos( $lead_name_for_split, ' ' ) ) {
            $wi_lead_out->lname = explode( ' ', $lead_name_for_split, 2 );
            $wi_lead_out->name = $wi_lead_out->lname[0];
            $wi_lead_out->lname = $wi_lead_out->lname[1];
        }
        $webinar = WebinarignitionManager::webinarignition_get_webinar_data( $wi_lead_out->app_id );
        $arCustomDateFormat = ( isset( $webinar->ar_custom_date_format ) ? $webinar->ar_custom_date_format : 'not-set' );
        $webinarignition_webinar_timestamp = strtotime( $wi_lead_out->date_picked_and_live );
        $arWebinarDate = webinarignition_format_date_for_ar_service( $arCustomDateFormat, $webinarignition_webinar_timestamp );
        $wi_lead_out->webinar_date = $arWebinarDate;
        $wi_lead_out->webinar_time = gmdate( 'g:i A', strtotime( $wi_lead_out->date_picked_and_live ) );
        $wi_lead_out->lead_timezone = $wi_lead_out->lead_timezone . ' (UTC' . webinarignition_get_timezone_offset_by_name( $wi_lead_out->lead_timezone ) . ')';
        echo wp_json_encode( $wi_lead_out );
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
    // Cloudflare Turnstile — see webinarignition_add_lead_callback() above (same behavior, off by
    // default, fail-open on outage).
    if ( function_exists( 'wi_turnstile_verify' ) && !wi_turnstile_verify( wp_unslash( $_POST['cf_turnstile_token'] ?? '' ) ) ) {
        wp_send_json_error( array(
            'message' => __( 'We could not confirm you are human. Please try again.', 'webinar-ignition' ),
        ), 403 );
        exit;
    }
    $post_input = array();
    $post_input['name'] = ( isset( $_POST['name'] ) ? sanitize_text_field( $_POST['name'] ) : null );
    $post_input['email'] = ( isset( $_POST['email'] ) ? sanitize_email( $_POST['email'] ) : null );
    $post_input['phone'] = ( isset( $_POST['phone'] ) ? sanitize_text_field( $_POST['phone'] ) : null );
    if ( isset( $post_input['phone'] ) && function_exists( 'wi_normalize_phone_e164' ) ) {
        $post_input['phone'] = wi_normalize_phone_e164( $post_input['phone'] );
    }
    $post_input['id'] = ( isset( $_POST['id'] ) ? sanitize_text_field( $_POST['id'] ) : null );
    $post_input['date'] = ( isset( $_POST['date'] ) ? sanitize_text_field( $_POST['date'] ) : null );
    $post_input['time'] = ( isset( $_POST['time'] ) ? sanitize_text_field( $_POST['time'] ) : null );
    $post_input['gdpr_data'] = ( isset( $_POST['gdpr_data'] ) ? sanitize_text_field( $_POST['gdpr_data'] ) : null );
    $post_input['optGDPR_PP'] = ( isset( $_POST['optGDPR_PP'] ) ? sanitize_text_field( $_POST['optGDPR_PP'] ) : '' );
    // #A1UTM: automatic UTM tracking — any utm_* present in the registration request is stored.
    $wi_utm_post = wi_lead_utm_columns_from_request( $_POST );
    // phpcs:ignore WordPress.Security.NonceVerification.Missing
    // #A1UTMSRC: POST without utm_source → pull it from the per-campaign cookie / request context.
    // The client marks a referrer-derived source with wi_utm_source_derived.
    $wi_utm_derived = !empty( $_POST['wi_utm_source_derived'] );
    // phpcs:ignore WordPress.Security.NonceVerification.Missing
    if ( !isset( $wi_utm_post['utm_source'] ) && !empty( $post_input['id'] ) && function_exists( 'wi_lead_utm_request_values' ) ) {
        $wi_utm_ctx_derived = false;
        $wi_utm_ctx = wi_lead_utm_request_values( absint( $post_input['id'] ), $wi_utm_ctx_derived );
        if ( isset( $wi_utm_ctx['utm_source'] ) ) {
            $wi_utm_post['utm_source'] = $wi_utm_ctx['utm_source'];
            $wi_utm_derived = !empty( $wi_utm_ctx_derived );
        }
    }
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
    if ( function_exists( 'wi_mail_email_domain_check' ) ) {
        $wi_email_domain = wi_mail_email_domain_check( $post_input['email'] );
        if ( is_array( $wi_email_domain ) && empty( $wi_email_domain['valid'] ) ) {
            wp_send_json_error( array(
                'message' => ( isset( $wi_email_domain['message'] ) ? $wi_email_domain['message'] : __( 'Please use a real email address for your webinar access.', 'webinar-ignition' ) ),
                'reason'  => ( isset( $wi_email_domain['reason'] ) ? $wi_email_domain['reason'] : 'invalid_domain' ),
            ), 400 );
        }
    }
    // P0b Single-Lead: reuse existing evergreen lead (stable hash_ID/trk2) instead of delete when guarded.
    $wi_reuse_eg_lead = null;
    $wi_eg_row_is_own = false;
    if ( !empty( $webinar_data ) ) {
        global $wpdb;
        $wi_eg_lead_table = $wpdb->prefix . 'webinarignition_leads_evergreen';
        $wi_eg_existing = $wpdb->get_row( $wpdb->prepare( "SELECT ID, hash_ID, trk2, utm_source FROM {$wi_eg_lead_table} WHERE app_id = %d AND email = %s", intval( $post_input['id'] ), $post_input['email'] ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        if ( $wi_eg_existing ) {
            // Identitaets-Tor, gleiche Klasse wie webinarignition_add_lead: die getippte E-Mail
            // beweist nichts. Ohne eigene Anfrage-Kennung und ohne eigenes signiertes Cookie
            // bleibt die fremde Zeile stehen (kein Reuse, kein Delete, kein Abmelde-Aufheben),
            // und die Anmeldung wird eine eigene Zeile.
            $wi_eg_lid_raw = ( function_exists( 'wi_lead_request_lid_value' ) ? wi_lead_request_lid_value() : '' );
            $wi_eg_own_row = ( '' !== $wi_eg_lid_raw && function_exists( 'wi_lead_own_row_from_request_lid' ) ? wi_lead_own_row_from_request_lid( $wi_eg_lid_raw, $wi_eg_lead_table, true ) : null );
            $wi_eg_row_id = (int) $wi_eg_existing->ID;
            $wi_eg_own_row_id = ( is_object( $wi_eg_own_row ) ? (int) $wi_eg_own_row->ID : 0 );
            $wi_eg_row_is_own = 0 !== $wi_eg_own_row_id && $wi_eg_own_row_id === $wi_eg_row_id || function_exists( 'wi_lead_row_matches_own_cookie' ) && wi_lead_row_matches_own_cookie( $wi_eg_row_id, (int) $post_input['id'] );
        }
        if ( $wi_eg_existing && $wi_eg_row_is_own ) {
            if ( wi_single_lead_should_reuse_existing( $webinar_data, $wi_eg_existing ) ) {
                $wi_reuse_eg_lead = $wi_eg_existing;
                // #B1-R2: re-arm the per-lead mail dedup so the admin notice fires again on this
                // re-registration (the stable reused ID would otherwise suppress it forever).
                if ( function_exists( 'wi_mail_lead_reuse_rearm' ) ) {
                    wi_mail_lead_reuse_rearm( (int) $post_input['id'], (int) $wi_eg_existing->ID );
                }
            } else {
                webinarignition_delete_lead_by_id( (int) $wi_eg_existing->ID );
            }
        }
    }
    $applang = $webinar_data->webinar_lang;
    if ( $applang ) {
        switch_to_locale( $applang );
        WebinarignitionManager::webinarignition_load_participant_textdomain( $applang );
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
    if ( !$_dpl_dt instanceof DateTimeImmutable ) {
        wp_send_json_error( array(
            'message' => __( 'Please choose a date and time for the webinar.', 'webinar-ignition' ),
        ), 400 );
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
    // #A1UTM: automatic UTM tracking — present utm_* values ride along (insert + reuse update alike).
    // #A1UTMSRC: on reuse, a referrer-DERIVED source only fills an empty stored utm_source.
    if ( $wi_utm_derived && isset( $wi_utm_post['utm_source'] ) && !empty( $wi_reuse_eg_lead ) && '' !== (string) $wi_reuse_eg_lead->utm_source ) {
        unset($wi_utm_post['utm_source']);
    }
    $d = array_merge( $d, $wi_utm_post );
    if ( !empty( $wi_reuse_eg_lead ) ) {
        // Reuse: update the existing evergreen row ($d has no trk2/hash_ID), skip insert.
        $wpdb->update( $table_db_name, $d, array(
            'ID' => (int) $wi_reuse_eg_lead->ID,
        ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wi_eg_insert = array(
            'success' => 1,
            'lead_id' => (int) $wi_reuse_eg_lead->ID,
            'hash_ID' => $wi_reuse_eg_lead->hash_ID,
        );
    } else {
        $wi_eg_insert = wi_insert_evergreen_lead( array(
            'webinar_id' => $post_input['id'],
            'email'      => $post_input['email'],
            'row'        => $d,
            'instant'    => $instant,
        ) );
        if ( empty( $wi_eg_insert['success'] ) ) {
            wp_send_json_error( array(
                'message' => $wi_eg_insert['error'],
            ), 500 );
        }
    }
    if ( $wi_eg_row_is_own ) {
        $is_unsubscribed_to_all = update_option( 'lead_data_restricted_mails' . $post_input['email'], false );
        $webinar_restricted_emails = get_option( 'webinar_data_restricted_mails' . $post_input['id'], array() );
        if ( in_array( $post_input['email'], $webinar_restricted_emails ) ) {
            $key = array_search( $post_input['email'], $webinar_restricted_emails );
            if ( $key !== false ) {
                unset($webinar_restricted_emails[$key]);
            }
            update_option( 'webinar_data_restricted_mails' . $post_input['id'], $webinar_restricted_emails );
        }
    }
    $out = (int) $wi_eg_insert['lead_id'];
    $hash_ID = $wi_eg_insert['hash_ID'];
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
                // #A1451: durable mark, not a transient — with a persistent object cache a flush
                // between the early fire here and the confirmation below dropped the marker, and
                // webinarignition_lead_added / live_lead_added / lead_created fired a SECOND time
                // for the same lead (duplicate CRM contact, duplicate webhook).
                wi_durable_mark_set( 'wi_eg_skip_dup_lead_hooks_' . $wi_eg_wb_key . '_' . absint( $out ), 1, DAY_IN_SECONDS );
            }
        }
    } else {
        do_action( 'webinarignition_evergreen_lead_added_email', absint( $out ), $post_input['id'] );
    }
    if ( !empty( $webinar_data->webinar_lang ) ) {
        restore_previous_locale();
    }
    // Stufe B FUND 2: guarantee a tab handle even if the signup hook above did not open one.
    wi_participant_registration_ensure_tab_token(
        $post_input['id'],
        $out,
        $post_input['email'],
        $post_input['name']
    );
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
    wi_participant_registration_emit_lead( $lead_id, $is_lead_protected );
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
    // #A1452: durable mark, not a transient — same reasoning as the skip-dup mark above. With a
    // persistent object cache (Redis on Cloudways and Kinsta) a transient WITH an expiry lives
    // only in that cache, so any flush between two fires of this hook drops the lock and the
    // evergreen signup mail goes out a second time to the same lead.
    $wi_eg_email_cb_lock = 'wi_eg_lead_email_cb_' . (int) $webinar_id . '_' . (int) $out;
    if ( wi_durable_mark_get( $wi_eg_email_cb_lock ) ) {
        return;
    }
    wi_durable_mark_set( $wi_eg_email_cb_lock, 1, 5 * MINUTE_IN_SECONDS );
    update_option( 'webinarignition_lead_confirmed_' . $out, true );
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
    $leadInfo = webinarignition_get_lead_info( $out, $webinar_data, false );
    $instant = ( isset( $leadInfo->trk8 ) ? $leadInfo->trk8 : '' );
    $time_format = $webinar_data->time_format;
    $date_format = ( !empty( $webinar_data->date_format ) ? $webinar_data->date_format : 'l, F j, Y' );
    $hash_ID = ( isset( $leadInfo->hash_ID ) ? $leadInfo->hash_ID : '' );
    $wi_skip_dup_lead_hooks = wi_durable_mark_get( 'wi_eg_skip_dup_lead_hooks_' . (int) $webinar_id . '_' . (int) $out );
    if ( $wi_skip_dup_lead_hooks ) {
        wi_durable_mark_delete( 'wi_eg_skip_dup_lead_hooks_' . (int) $webinar_id . '_' . (int) $out );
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
        WebinarignitionManager::webinarignition_load_participant_textdomain( $applang );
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
            $wi_eg_slot_queued = function_exists( 'wi_lead_mail_async_schedule_eg_slot' ) && wi_lead_mail_async_schedule_eg_slot( $wi_eg_sync_slot, (int) $out, (int) $webinar_id );
            if ( !$wi_eg_slot_queued && function_exists( 'wi_mail_notif_send_eg_slot' ) ) {
                wi_mail_notif_send_eg_slot( $wi_eg_sync_slot, (int) $out, (int) $webinar_id );
            }
        }
        // B2 (2026-09-11): NO early return here anymore. An instant-access lead must also get the
        // configured confirmation (email_signup); the immediate live slot above is a SEPARATE mail
        // ("we are live"), not a replacement. Previously the hard return skipped the signup mail
        // entirely (measured: lead 497 / campaign 99044 got only slot #3). The signup path below
        // carries its own durable dedup marks (wi_mail_lead_live_was_sent 'registration_eg'), so
        // falling through cannot double-send.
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
    // Stufe B FUND 1c (2026-10-02): wi_participant_identity_get(null) could only run the host
    // guard with webinar_id = 0, so a Tab 8 additional host of a displayed campaign (subscriber,
    // no WI role/cap) was not recognised and read a foreign wi_psn. Pass a campaign he is listed
    // in, so the guard's Tab-8 list check fires. Not listed anywhere -> unchanged (null context).
    $wi_grid_guard_ctx = null;
    if ( function_exists( 'wi_participant_host_listed_in_campaign' ) && function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
        $wi_grid_user = ( function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null );
        $wi_grid_own = ( is_object( $wi_grid_user ) && !empty( $wi_grid_user->user_email ) ? sanitize_email( (string) $wi_grid_user->user_email ) : '' );
        if ( '' !== $wi_grid_own ) {
            foreach ( $webinar_ids as $wi_grid_wid ) {
                if ( wi_participant_host_listed_in_campaign( $wi_grid_wid, $wi_grid_own ) ) {
                    $wi_grid_guard_ctx = WebinarignitionManager::webinarignition_get_webinar_data( $wi_grid_wid );
                    break;
                }
            }
        }
    }
    $identity = ( function_exists( 'wi_participant_identity_get' ) ? wi_participant_identity_get( ( is_object( $wi_grid_guard_ctx ) ? $wi_grid_guard_ctx : null ) ) : null );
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

/**
 * Build localized date/time/duration payload for one grid webinar card.
 *
 * @param int|string $webinar_id     Campaign ID.
 * @param string     $user_timezone  Visitor IANA timezone.
 * @return array{date:string,time:string,duration:string}|false
 */
function webinarignition_build_wig_date_payload(  $webinar_id, $user_timezone  ) {
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
    if ( !is_object( $webinar_data ) ) {
        return false;
    }
    $applang = ( !empty( $webinar_data->webinar_lang ) ? $webinar_data->webinar_lang : '' );
    $wi_locale_switched = false;
    if ( $applang ) {
        $wi_locale_switched = (bool) switch_to_locale( $applang );
        WebinarignitionManager::webinarignition_load_participant_textdomain( $applang );
    }
    // One request formats many cards (webinarignition_get_wig_dates walks a list). Without the
    // restore, every card after the first inherited the previous card's language: a German card
    // followed by an English one printed "Donnerstag" under an English title (measured
    // 2026-12-05 in review). The finally block also covers the early return below.
    try {
        $wi_dt2 = ( class_exists( 'WiEventSchedule' ) ? WiEventSchedule::from_campaign_live( $webinar_data ) : null );
        if ( null === $wi_dt2 ) {
            return false;
        }
        $display_tz2 = new DateTimeZone(WiEventSchedule::normalize_tz( $user_timezone ));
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
        return array(
            'date'     => $date,
            'time'     => $webinarTime,
            'duration' => $webinar_duration,
        );
    } finally {
        if ( $wi_locale_switched ) {
            restore_previous_locale();
        }
    }
}

add_action( 'wp_ajax_nopriv_webinarignition_get_wig_date', 'webinarignition_webinarignition_get_wig_date' );
add_action( 'wp_ajax_webinarignition_get_wig_date', 'webinarignition_webinarignition_get_wig_date' );
function webinarignition_webinarignition_get_wig_date() {
    wi_verify_registrant_ajax_nonce();
    $webinar_id = sanitize_text_field( filter_input( INPUT_POST, 'id' ) );
    $userTimezone = sanitize_text_field( filter_input( INPUT_POST, 'userTimezone' ) );
    $payload = webinarignition_build_wig_date_payload( $webinar_id, $userTimezone );
    if ( false === $payload ) {
        wp_send_json_error();
        die;
    }
    wp_send_json( $payload );
}

add_action( 'wp_ajax_nopriv_webinarignition_get_wig_dates', 'webinarignition_webinarignition_get_wig_dates' );
add_action( 'wp_ajax_webinarignition_get_wig_dates', 'webinarignition_webinarignition_get_wig_dates' );
/**
 * Batch grid date/time for many webinar IDs (one admin-ajax boot).
 * POST: userTimezone, ids[] (max 200), security (soft registrant nonce).
 */
function webinarignition_webinarignition_get_wig_dates() {
    wi_verify_registrant_ajax_nonce();
    $user_timezone = ( isset( $_POST['userTimezone'] ) ? sanitize_text_field( wp_unslash( $_POST['userTimezone'] ) ) : '' );
    $ids_raw = ( isset( $_POST['ids'] ) ? wp_unslash( $_POST['ids'] ) : array() );
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per id below.
    if ( is_string( $ids_raw ) ) {
        $decoded = json_decode( $ids_raw, true );
        if ( is_array( $decoded ) ) {
            $ids_raw = $decoded;
        } else {
            $ids_raw = array_filter( array_map( 'trim', explode( ',', $ids_raw ) ) );
        }
    }
    if ( !is_array( $ids_raw ) ) {
        $ids_raw = array();
    }
    $ids = array();
    foreach ( $ids_raw as $id ) {
        $id = absint( $id );
        if ( $id > 0 ) {
            $ids[] = $id;
        }
    }
    $ids = array_values( array_unique( $ids ) );
    if ( count( $ids ) > 200 ) {
        $ids = array_slice( $ids, 0, 200 );
    }
    $dates = array();
    foreach ( $ids as $webinar_id ) {
        $payload = webinarignition_build_wig_date_payload( $webinar_id, $user_timezone );
        if ( false !== $payload ) {
            $dates[(string) $webinar_id] = $payload;
        }
    }
    wp_send_json( array(
        'dates' => $dates,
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
        // intl-tel-input v29 (2026-09-07): conservative E.164 fallback for no-JS/legacy callers —
        // see wi_normalize_phone_e164() in inc/wi-lead-insert.php. Covers register-fallback and
        // the auto-reg AJAX path (both call this core function).
        if ( isset( $post_input['phone'] ) && function_exists( 'wi_normalize_phone_e164' ) ) {
            $post_input['phone'] = wi_normalize_phone_e164( $post_input['phone'] );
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
            WebinarignitionManager::webinarignition_load_participant_textdomain( $applang );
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
        // Two zones, two columns (Tobias 2026-09-30, mirrors the normal form path):
        //   - lead_browser_and_os = the DEVICE/contact zone from the browser (Intl) — per person.
        //   - lead_timezone       = the EVENT wall clock a TY/mail must show (campaign zone for live).
        // The 1-click path used to store the campaign zone in lead_browser_and_os and never set
        // lead_timezone, so every 1-click lead of a live webinar showed the SAME zone (measured
        // 2026-09-30, campaign 10: four AutoReg leads all "America/Panama" while the normal form
        // lead carried the real "Europe/Warsaw"). Keeping the event zone in lead_timezone preserves
        // exactly what TY/mails read (wi-lead-mail-async.php prefers lead_timezone, then
        // lead_browser_and_os, then the campaign zone), while the device zone becomes the truth.
        $wi_auto_reg_lead_tz = ( isset( $post_input['usertimezone'] ) ? (string) $post_input['usertimezone'] : '' );
        $wi_auto_reg_device_tz = ( class_exists( 'WiEventSchedule' ) && '' !== trim( $wi_auto_reg_lead_tz ) ? WiEventSchedule::normalize_tz( $wi_auto_reg_lead_tz ) : '' );
        if ( !WebinarignitionManager::webinarignition_is_auto_webinar( $webinar_data ) && !empty( $webinar_data->webinar_timezone ) && class_exists( 'WiEventSchedule' ) ) {
            $wi_auto_reg_lead_tz = WiEventSchedule::normalize_tz( $webinar_data->webinar_timezone );
        }
        // P0b Single-Lead: fetch full row (ID + hash_ID + trk2 + utm_source) for reuse-vs-delete decision.
        $lead = $wpdb->get_row( $wpdb->prepare( "SELECT ID, hash_ID, trk2, utm_source FROM {$table_db_name} WHERE email = %s AND app_id = %d", $email, $app_id ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wi_reuse_lead = false;
        // Identitaets-Tor, gleiche Klasse wie webinarignition_add_lead: die getippte E-Mail beweist
        // nichts. Ohne eigene Anfrage-Kennung und ohne eigenes signiertes Cookie bleibt die fremde
        // Zeile stehen (kein Reuse, kein Delete, kein Abmelde-Aufheben), die Anmeldung wird eine
        // eigene Zeile.
        $wi_own_lead_row = null;
        if ( $lead ) {
            $wi_lid_raw = ( function_exists( 'wi_lead_request_lid_value' ) ? wi_lead_request_lid_value() : '' );
            $wi_own_lead_row = ( '' !== $wi_lid_raw && function_exists( 'wi_lead_own_row_from_request_lid' ) ? wi_lead_own_row_from_request_lid( $wi_lid_raw, $table_db_name, true ) : null );
        }
        $wi_row_is_own = false;
        if ( $lead ) {
            $wi_lead_row_id = (int) $lead->ID;
            $wi_own_row_id = ( is_object( $wi_own_lead_row ) ? (int) $wi_own_lead_row->ID : 0 );
            $wi_row_is_own = 0 !== $wi_own_row_id && $wi_own_row_id === $wi_lead_row_id || function_exists( 'wi_lead_row_matches_own_cookie' ) && wi_lead_row_matches_own_cookie( $wi_lead_row_id, (int) $app_id );
        }
        if ( $lead && $wi_row_is_own ) {
            $is_unsubscribed_to_all = update_option( 'lead_data_restricted_mails' . $email, false );
            $webinar_restricted_emails = get_option( 'webinar_data_restricted_mails' . $app_id, array() );
            if ( in_array( $email, $webinar_restricted_emails ) ) {
                $key = array_search( $email, $webinar_restricted_emails );
                if ( $key !== false ) {
                    unset($webinar_restricted_emails[$key]);
                }
                update_option( 'webinar_data_restricted_mails' . $app_id, $webinar_restricted_emails );
            }
            if ( wi_single_lead_should_reuse_existing( $webinar_data, $lead ) ) {
                // B1: reuse — update mutable fields (never trk2/hash_ID), keep the stable ID + hash_ID,
                // and continue through the SAME channel-firing flow as a new lead (mail, webhooks, admin
                // notify) instead of returning early. Insert is skipped below via $wi_reuse_lead.
                $wi_reuse_update = array(
                    'name'                => sanitize_text_field( $post_input['name'] ),
                    'lead_browser_and_os' => ( '' !== $wi_auto_reg_device_tz ? $wi_auto_reg_device_tz : $wi_auto_reg_lead_tz ),
                );
                if ( !WebinarignitionManager::webinarignition_is_auto_webinar( $webinar_data ) && function_exists( 'wi_leads_live_has_timezone_column' ) && wi_leads_live_has_timezone_column() ) {
                    $wi_reuse_update['lead_timezone'] = $wi_auto_reg_lead_tz;
                }
                if ( isset( $post_input['phone'] ) && '' !== (string) $post_input['phone'] ) {
                    $wi_reuse_update['phone'] = sanitize_text_field( $post_input['phone'] );
                }
                // #A1UTM: automatic UTM tracking — fresh UTM values refresh, empty leaves the stored ones.
                // #A1UTMSRC: a referrer-DERIVED utm_source only fills an empty stored value on reuse;
                // a real URL/POST/cookie UTM still refreshes. First registration wins over derivation.
                $wi_reuse_utm = wi_lead_utm_columns_from_request( $post_input );
                if ( !empty( $post_input['wi_utm_source_derived'] ) && isset( $wi_reuse_utm['utm_source'] ) && '' !== (string) $lead->utm_source ) {
                    unset($wi_reuse_utm['utm_source']);
                }
                $wi_reuse_update = array_merge( $wi_reuse_update, $wi_reuse_utm );
                $wpdb->update( $table_db_name, $wi_reuse_update, array(
                    'ID' => (int) $lead->ID,
                ) );
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $wi_reuse_lead = true;
                $out = (int) $lead->ID;
                $hash_ID = $lead->hash_ID;
                // #B1-R2: re-arm the per-lead mail dedup so the live signup + admin notice fire again
                // on this re-registration (the stable reused ID would otherwise suppress them forever).
                if ( function_exists( 'wi_mail_lead_reuse_rearm' ) ) {
                    wi_mail_lead_reuse_rearm( (int) $app_id, (int) $lead->ID );
                }
            } else {
                $wpdb->delete( $table_db_name, [
                    'email'  => $email,
                    'app_id' => $app_id,
                ], ['%s', '%d'] );
                $lead = null;
            }
        }
        // If the lead exists (and was not reused), return success response
        if ( !$wi_reuse_lead && $lead ) {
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
        $data = array(
            'app_id'              => $app_id,
            'name'                => $name,
            'email'               => $email,
            'trk1'                => $source,
            'trk3'                => $ip,
            'lead_browser_and_os' => ( '' !== $wi_auto_reg_device_tz ? $wi_auto_reg_device_tz : $wi_auto_reg_lead_tz ),
            'event'               => 'No',
            'replay'              => 'No',
            'created'             => $created,
        );
        // Live leads table carries lead_timezone (migration 18). Fill it with the event zone so
        // TY/mails keep the wall clock they had before. Evergreen is left untouched: its event
        // moment is per lead and its own flow already owns that column.
        if ( !WebinarignitionManager::webinarignition_is_auto_webinar( $webinar_data ) && function_exists( 'wi_leads_live_has_timezone_column' ) && wi_leads_live_has_timezone_column() ) {
            $data['lead_timezone'] = $wi_auto_reg_lead_tz;
        }
        // #A1UTM: automatic UTM tracking — present utm_* values ride along on the new lead row.
        $data = array_merge( $data, wi_lead_utm_columns_from_request( $post_input ) );
        $format = array_merge( array('%d'), array_fill( 0, count( $data ) - 1, '%s' ) );
        // B1: on reuse the existing row was already updated above — skip the insert entirely so the
        // stable ID + hash_ID survive and the channel-firing flow below runs for the reused lead.
        if ( !$wi_reuse_lead ) {
            if ( WebinarignitionManager::webinarignition_is_auto_webinar( $webinar_data ) && function_exists( 'wi_insert_evergreen_lead' ) ) {
                $wi_core_insert = wi_insert_evergreen_lead( array(
                    'webinar_id' => $post_input['id'],
                    'email'      => $email,
                    'row'        => $data,
                ) );
                if ( empty( $wi_core_insert['success'] ) ) {
                    return array(
                        'success' => 0,
                        'message' => __( 'We could not save your registration. Please try again.', 'webinar-ignition' ),
                    );
                }
                $out = (int) $wi_core_insert['lead_id'];
                $hash_ID = $wi_core_insert['hash_ID'];
            } else {
                $db_lead_created = $wpdb->insert( $table_db_name, $data, $format );
                $out = (int) $wpdb->insert_id;
                if ( false === $db_lead_created || $out < 1 ) {
                    return array(
                        'success' => 0,
                        'message' => __( 'We could not save your registration. Please try again.', 'webinar-ignition' ),
                    );
                }
                $hash_ID = wi_lead_new_hash_id();
                $wpdb->query( $wpdb->prepare( "UPDATE {$table_db_name} SET hash_ID = %s WHERE ID = %d", $hash_ID, $out ) );
            }
        }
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
        // Stufe B (2026-10-02): registration opens ONLY a tab-bound handle; the handle travels back in
        // the response (Gabelung 1+3) and the client appends it to the TY redirect. The lead_added hook
        // above already opened it for this request — reuse that handle, else open one here.
        $wi_ptab_token = ( function_exists( 'wi_participant_tab_token_current' ) ? wi_participant_tab_token_current() : '' );
        if ( '' === $wi_ptab_token && function_exists( 'wi_participant_session_issue_from_lead' ) ) {
            $wi_ptab_token = wi_participant_session_issue_from_lead(
                $app_id,
                $out,
                $email,
                $name,
                'tab'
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
        if ( '' !== (string) $wi_ptab_token ) {
            // Random handle only — no PII. Absent key = old clients are unaffected.
            $response['wi_ptab'] = $wi_ptab_token;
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
    // Cloudflare Turnstile — see webinarignition_add_lead_callback() above (same behavior, off by
    // default, fail-open on outage).
    if ( function_exists( 'wi_turnstile_verify' ) && !wi_turnstile_verify( wp_unslash( $_POST['cf_turnstile_token'] ?? '' ) ) ) {
        wp_send_json_error( array(
            'message' => __( 'We could not confirm you are human. Please try again.', 'webinar-ignition' ),
        ), 403 );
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
    // #A1UTM: automatic UTM tracking — any utm_* present in the registration request is stored.
    $post_input = array_merge( $post_input, wi_lead_utm_columns_from_request( $_POST ) );
    // phpcs:ignore WordPress.Security.NonceVerification.Missing
    // #A1UTMSRC: POST without utm_source → pull it from the per-campaign cookie / request context.
    if ( !empty( $_POST['wi_utm_source_derived'] ) ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        // Client marked its referrer-derived source.
        $post_input['wi_utm_source_derived'] = true;
    }
    if ( !isset( $post_input['utm_source'] ) && !empty( $post_input['id'] ) && function_exists( 'wi_lead_utm_request_values' ) ) {
        $wi_derived_ctx = false;
        $wi_utm_ctx = wi_lead_utm_request_values( absint( $post_input['id'] ), $wi_derived_ctx );
        if ( isset( $wi_utm_ctx['utm_source'] ) ) {
            $post_input['utm_source'] = $wi_utm_ctx['utm_source'];
            // Hand the "derived" flag to wi_add_lead_auto_reg_core() for its reuse branch.
            if ( !empty( $wi_derived_ctx ) ) {
                $post_input['wi_utm_source_derived'] = true;
            }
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
        WebinarignitionManager::webinarignition_load_participant_textdomain( $applang );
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
    $hash_ID = wi_lead_new_hash_id();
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
    // Additive datetime tags (2026-09-15): {DATE_ONLY}/{TIME}/{TZ}/{CALENDAR} — {DATE} stays byte-identical.
    $wi_fb_time = webinarignition_get_time_tz(
        $webinar_data->webinar_start_time,
        $time_format,
        $webinar_data->webinar_timezone,
        false,
        $timeonly
    );
    $wi_fb_tz = ( function_exists( 'wi_mail_datetime_tz_label' ) ? wi_mail_datetime_tz_label( $webinar_data, null ) : '' );
    $emailBody = wi_mail_apply_datetime_tags( $emailBody, array(
        'date'     => $translated_date,
        'time'     => $wi_fb_time,
        'tz'       => $wi_fb_tz,
        'calendar' => '',
    ) );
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
            'date_plain'   => $wi_fb_date_plain,
            'datetime_ctx' => array(
                'date'     => $translated_date,
                'time'     => $wi_fb_time,
                'tz'       => $wi_fb_tz,
                'calendar' => '',
            ),
        )
    );
    $headers = wi_mail_default_headers();
    // #A1041 Draft mail pause: only deliver the confirmation to allowlisted recipients.
    $wi_draft_paused = function_exists( 'wi_campaign_mail_is_paused_for_recipient' ) && wi_campaign_mail_is_paused_for_recipient( $webinar_data, $email );
    if ( $wi_draft_paused ) {
        WebinarIgnition_Logs::add( __( 'Confirmation email paused: campaign is unpublished (Draft).', 'webinar-ignition' ), $ID, WebinarIgnition_Logs::LIVE_EMAIL );
    } else {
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
    }
    if ( wi_registration_notice_can_send( $webinar_data ) ) {
        $subj = __( 'New Registration For Webinar', 'webinar-ignition' ) . ' ' . $webinar_data->webinarURLName2;
        $emailBody = $name . ' ' . __( 'has just registered for your webinar', 'webinar-ignition' ) . ' ' . $webinar_data->webinarURLName2;
        // #A1041 Draft mail pause: restrict admin notice recipients to the allowlist while in Draft.
        $wi_notice_to = ( function_exists( 'wi_draft_mail_filter_recipients_string' ) ? wi_draft_mail_filter_recipients_string( $webinar_data, wi_registration_notice_recipients_string( $webinar_data, true ) ) : wi_registration_notice_recipients_string( $webinar_data, true ) );
        if ( '' !== $wi_notice_to ) {
            try {
                wp_mail(
                    $wi_notice_to,
                    $subj,
                    $emailBody,
                    $headers
                );
            } catch ( Exception $e ) {
                echo esc_attr( $e->getMessage() );
            }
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

// #A1111: dead ajax track_lp_view removed (wrote total_views with no UI reader).
// track_view / track_view_total kept until funnel-chart rebuild (Fable Mon 2026-07-20).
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
        'name'              => ( isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '' ),
        'email'             => ( isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '' ),
        'id'                => ( isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0 ),
        'question'          => ( isset( $_POST['question'] ) ? sanitize_text_field( wp_unslash( $_POST['question'] ) ) : '' ),
        'lead'              => ( isset( $_POST['lead'] ) ? sanitize_text_field( wp_unslash( $_POST['lead'] ) ) : '' ),
        'webinar_type'      => ( isset( $_POST['webinar_type'] ) ? sanitize_text_field( wp_unslash( $_POST['webinar_type'] ) ) : '' ),
        'webinarTime'       => ( isset( $_POST['webinarTime'] ) ? sanitize_text_field( wp_unslash( $_POST['webinarTime'] ) ) : '' ),
        'is_first_question' => wp_validate_boolean( wp_unslash( $_POST['is_first_question'] ?? false ) ),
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
        // Stufe B FUND C (2026-10-02): same hash gate as the chat path — a personal link ALWAYS
        // carries a 40-hex hash; a raw numeric id (POST lead=<id>) must never resolve a stranger's
        // display name into the question. Host preview keeps its legacy numeric sentinel.
        $wi_post_lead_preview = function_exists( 'wi_is_host_preview_request' ) && wi_is_host_preview_request() || function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active( $webinar_data_for_name );
        $wi_post_lead_trusted = function_exists( 'wi_qa_lid_hash_is_valid' ) && wi_qa_lid_hash_is_valid( $wi_post_lead ) || '' !== $wi_post_lead && $wi_post_lead_preview;
        if ( '' !== $wi_post_lead && $wi_post_lead_trusted && function_exists( 'wi_resolve_participant_lead' ) ) {
            $wi_lead_row = wi_resolve_participant_lead( $wi_post_lead, $webinar_data_for_name, true );
        } elseif ( '' !== $wi_post_lead && $wi_post_lead_trusted && function_exists( 'webinarignition_get_lead_info' ) ) {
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
        WebinarignitionManager::webinarignition_load_participant_textdomain( $applang );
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
                    $support_link = wi_get_console_url( $webinar_data, 'questions', array(
                        '_wi_support_token' => $_wi_support_token,
                    ) );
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
            $support_link = wi_get_console_url( $webinar_data, 'questions' );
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
        WebinarignitionManager::webinarignition_load_participant_textdomain( $applang );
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
                    $support_link = wi_get_console_url( $webinar_data, 'questions', array(
                        '_wi_support_token' => $_wi_support_token,
                    ) );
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
            $support_link = wi_get_console_url( $webinar_data, 'questions' );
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
            WebinarignitionManager::webinarignition_load_participant_textdomain( $applang );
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
        // Additive datetime tags (2026-09-15): same pieces as {DATE}; the tag itself stays byte-identical.
        $wi_resend_ctx = array(
            'date'     => $date,
            'time'     => $webinarTime,
            'tz'       => ( function_exists( 'wi_mail_datetime_tz_label' ) ? wi_mail_datetime_tz_label( $webinar_data, (object) $lead ) : '' ),
            'calendar' => $wi_calendar_url,
        );
        $emailBody = wi_mail_apply_datetime_tags( $emailBody, $wi_resend_ctx );
        $send_mail = true;
        // Seconds until start (UTC instants — avoids TZ mismatch between "now" and event).
        $diff_in_seconds = $ts_event - time();
        // If webinar is within 5 minutes, use current datetime
        $wi_sandbox_active = function_exists( 'wi_webinar_sandbox_is_active' ) && wi_webinar_sandbox_is_active( $webinar_data );
        if ( $diff_in_seconds <= 300 && $diff_in_seconds > 0 && !$wi_sandbox_active ) {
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
                'date_plain'   => $wi_resend_date_plain,
                'datetime_ctx' => $wi_resend_ctx,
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
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( absint( $_POST['id'] ) );
    $ID = intval( $_POST['id'] );
    // Ensure $ID is an integer
    $message = webinarignition_delete_all_leads_core( $webinar_data, $ID );
    wp_send_json_success( array(
        'success' => true,
        'message' => $message,
    ) );
}

/**
 * Delete ALL registrants of a campaign (live or evergreen lead table + their lead meta).
 *
 * Shared by the wp-admin AJAX "delete all leads" (webinarignition_all_lead_delete_callback) and the
 * capability kernel tool wi_delete_all_leads. The logic is byte-for-byte the old inline block.
 *
 * @param object|null $webinar_data Campaign data.
 * @param int         $ID           Campaign id.
 * @return string
 */
function webinarignition_delete_all_leads_core(  $webinar_data, $ID  ) {
    global $wpdb;
    // Get Leads
    $table_db_name = $wpdb->prefix . 'webinarignition_leads_evergreen';
    $table_meta_db_name = $wpdb->prefix . 'webinarignition_leadmeta';
    $ID = intval( $ID );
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
    return $message;
}

add_action( 'wp_ajax_save_csv_mapping', function () {
    // E-033: writes post meta for a freely chosen ID. No edit_post check here on
    // purpose — inc/lp/console/lead.php:26 reads this meta with the CAMPAIGN id
    // ($webinar_data->id), not a post ID, so current_user_can( 'edit_post', $id )
    // would answer "no" even for an administrator and break CSV mapping.
    webinarignition_ajax_require_manage();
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
    $message = webinarignition_delete_lead_core( $ID, $webinar_id );
    if ( '' !== $message ) {
        wp_send_json_success( array(
            'success' => true,
            'message' => $message,
        ) );
    }
}

if ( !function_exists( 'wi_console_lead_normalize_tz' ) ) {
    /**
     * Eine Zeitzone aus einem Formular- oder CSV-Feld prüfen und auf IANA normalisieren.
     *
     * EINE Prüfung für alle drei Stellen (Zeitzone nachtragen, Registrant manuell anlegen,
     * CSV-Import), damit nicht jede Stelle anders entscheidet. Fehlt die Klasse
     * WiCalendarExport, zählt allein timezone_identifiers_list(); fehlt WiEventSchedule,
     * bleibt der Wert unverändert. Ein Wert, der auch nach der Normalisierung nicht
     * akzeptiert wird, kommt nie in die Spalte: dann ist das Ergebnis leer.
     *
     * @param string $raw      Roher Wert aus Post oder CSV.
     * @param string $fallback Wert, der bei leerer Eingabe zurückkommt (darf leer sein).
     * @return string IANA-Zone oder leer.
     */
    function wi_console_lead_normalize_tz(  $raw, $fallback = ''  ) {
        $raw = trim( (string) $raw );
        if ( '' === $raw ) {
            return (string) $fallback;
        }
        $tz_ids = ( function_exists( 'timezone_identifiers_list' ) ? timezone_identifiers_list() : array() );
        // Erst der rohe Wert: WiEventSchedule::normalize_tz() ersetzt Unbekanntes durch die
        // Website-Zeitzone, ein erfundenes "Mars/Olympus" käme sonst als gültige Zone zurück.
        $raw_ok = in_array( $raw, $tz_ids, true );
        if ( !$raw_ok && class_exists( 'WiCalendarExport' ) ) {
            $raw_ok = WiCalendarExport::is_valid_timezone_candidate( $raw );
        }
        if ( !$raw_ok ) {
            return '';
        }
        $tz = ( class_exists( 'WiEventSchedule' ) ? WiEventSchedule::normalize_tz( $raw ) : $raw );
        $tz_ok = in_array( $tz, $tz_ids, true );
        if ( !$tz_ok && class_exists( 'WiCalendarExport' ) ) {
            $tz_ok = WiCalendarExport::is_valid_timezone_candidate( $tz );
        }
        return ( $tz_ok ? $tz : '' );
    }

}
if ( !function_exists( 'wi_console_lead_extra_select_options' ) ) {
    /**
     * Optionen eines Kampagnen-Auswahlfeldes (ar_custom_15..18) in Reihenfolge.
     *
     * Die Einstellung lp_optin_custom_select_N enthält eine Option je Zeile. Wie im
     * Registrierungsformular (inc/lp/partials/registration_page/optin-form-generate.php:1144)
     * gilt "Wert::Beschriftung"; ohne "::" sind Wert und Beschriftung gleich.
     *
     * @param object $webinar_data Kampagnen-Objekt.
     * @param int    $index        Feldnummer (15..18).
     * @return array<int,array{value:string,label:string}>
     */
    function wi_console_lead_extra_select_options(  $webinar_data, $index  ) {
        $options = array();
        if ( !is_object( $webinar_data ) ) {
            return $options;
        }
        $setting = 'lp_optin_custom_select_' . (int) $index;
        if ( !isset( $webinar_data->{$setting} ) ) {
            return $options;
        }
        $raw = (string) $webinar_data->{$setting};
        if ( '' === trim( $raw ) ) {
            return $options;
        }
        foreach ( preg_split( '/\\r\\n|\\r|\\n/', $raw ) as $line ) {
            $line = trim( $line );
            if ( '' === $line ) {
                continue;
            }
            $parts = explode( '::', $line, 2 );
            $value = trim( $parts[0] );
            $label = ( isset( $parts[1] ) ? trim( $parts[1] ) : $value );
            if ( '' === $value ) {
                continue;
            }
            $options[] = array(
                'value' => $value,
                'label' => $label,
            );
        }
        return $options;
    }

}
if ( !function_exists( 'wi_console_lead_extra_field_definitions' ) ) {
    /**
     * Zusatzfelder, die ein manuell angelegter Registrant zusätzlich bekommen kann.
     *
     * Quelle ist die Feldreihenfolge der Kampagne ($webinar_data->ar_fields_order), damit die
     * Konsole dieselben Felder in derselben Reihenfolge zeigt wie die Anmeldung. Ein Eintrag je
     * Slug: 'label' (Beschriftung wie in der Anmeldung), 'type' (text, email, tel, textarea,
     * select), 'options' (nur select) und 'ar_field' (der Eintrag in ar_fields_order).
     *
     * Bewusst NICHT dabei: optEmail und optPhone (stehen in der ersten Zeile des Kontakt-Kastens),
     * die reinen GDPR-Häkchen (ar_privacy_policy, ar_terms_and_conditions, ar_mailing_list) und
     * ar_custom_8..14.
     *
     * Dieselbe Liste entscheidet serverseitig, welche Slugs aus dem Browser angenommen werden
     * (wi_console_lead_add_callback), und liefert dort die Beschriftung für das Lead-Meta. Damit
     * kann kein Client ein Feld schreiben, das die Kampagne gar nicht hat.
     *
     * @param object $webinar_data Kampagnen-Objekt.
     * @return array<string,array{slug:string,label:string,type:string,options:array,ar_field:string}>
     */
    function wi_console_lead_extra_field_definitions(  $webinar_data  ) {
        $fields = array();
        if ( !is_object( $webinar_data ) || empty( $webinar_data->ar_fields_order ) || !is_array( $webinar_data->ar_fields_order ) ) {
            return $fields;
        }
        $lang = ( isset( $webinar_data->webinar_lang ) ? (string) $webinar_data->webinar_lang : '' );
        $select_indexes = array(
            15,
            16,
            17,
            18
        );
        foreach ( $webinar_data->ar_fields_order as $ar_slug ) {
            $ar_slug = ( is_string( $ar_slug ) ? trim( $ar_slug ) : '' );
            if ( '' === $ar_slug ) {
                continue;
            }
            $slug = '';
            $label = '';
            $type = 'text';
            $options = array();
            switch ( $ar_slug ) {
                case 'ar_lname':
                    $slug = 'optLName';
                    $label = WebinarignitionManager::webinarignition_ar_field_translated_name( 'optLName', $lang );
                    break;
                case 'ar_salutation':
                    // Anrede: die Anmeldung beschriftet das Feld mit "Title"
                    // (optin-form-generate.php:639). webinarignition_ar_field_translated_name()
                    // kennt diesen Slug nicht.
                    $slug = 'optSalutation';
                    $label = __( 'Title', 'webinar-ignition' );
                    break;
                case 'ar_reason':
                    $slug = 'optReason';
                    $label = __( 'Participation Reason', 'webinar-ignition' );
                    $type = 'textarea';
                    break;
                case 'ar_email':
                case 'ar_phone':
                case 'ar_name':
                    // Stehen in der ersten Zeile des Kontakt-Kastens, nicht doppelt.
                    // ar_name gehoert dazu: sonst haette der Kasten zwei Namensfelder und das
                    // Zusatzfeld ueberschriebe den Namen in der Karteikarte (gemessen 2026-10-30).
                    continue 2;
                default:
                    if ( !preg_match( '/^ar_custom_([0-9]{1,2})$/', $ar_slug, $ar_match ) ) {
                        continue 2;
                    }
                    $index = (int) $ar_match[1];
                    if ( 7 !== $index && !in_array( $index, $select_indexes, true ) && ($index < 1 || $index > 6) ) {
                        // ar_custom_8..14 bleiben draußen.
                        continue 2;
                    }
                    $slug = 'optCustom_' . $index;
                    $label_setting = 'lp_optin_custom_' . $index;
                    $label = ( isset( $webinar_data->{$label_setting} ) ? trim( wp_strip_all_tags( (string) $webinar_data->{$label_setting} ) ) : '' );
                    if ( '' === $label ) {
                        $label = $slug;
                    }
                    if ( 7 === $index ) {
                        $type = 'textarea';
                    } elseif ( in_array( $index, $select_indexes, true ) ) {
                        $type = 'select';
                        $options = wi_console_lead_extra_select_options( $webinar_data, $index );
                    }
                    break;
            }
            if ( '' === $slug || isset( $fields[$slug] ) ) {
                continue;
            }
            $fields[$slug] = array(
                'slug'     => $slug,
                'label'    => $label,
                'type'     => $type,
                'options'  => $options,
                'ar_field' => $ar_slug,
            );
        }
        return $fields;
    }

}
add_action( 'wp_ajax_wi_console_lead_timezone_save', 'wi_console_lead_timezone_save_callback' );
/**
 * Nachtragen der Teilnehmer-Zeitzone eines Registranten aus der Registranten-Tabelle.
 *
 * Nur Live. Bei Evergreen bestimmt lead_timezone den Slot und damit alle Reminder-Zeiten
 * (inc/pk/pkHelper.php:335-394); ein Nachtragen würde die ganze Reminder-Kette verschieben.
 *
 * Geschrieben wird ausschließlich die Spalte lead_timezone. lead_browser_and_os bleibt stehen
 * (erkannt bleibt erkannt) und Lead-Meta wird nicht angefasst, auch nicht "webinar_timezone".
 */
function wi_console_lead_timezone_save_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( array(
            'message' => __( 'Invalid security token', 'webinar-ignition' ),
        ), 403 );
    }
    $webinar_id = ( isset( $_POST['webinar_id'] ) ? absint( wp_unslash( $_POST['webinar_id'] ) ) : 0 );
    $webinar_data = ( $webinar_id ? WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id ) : null );
    if ( !function_exists( 'webinarignition_reh_wi_current_user_can_import_csv' ) || !webinarignition_reh_wi_current_user_can_import_csv( $webinar_data ) ) {
        wp_send_json_error( array(
            'message' => __( 'You are not allowed to change this registrant.', 'webinar-ignition' ),
        ), 403 );
    }
    if ( !is_object( $webinar_data ) ) {
        wp_send_json_error( array(
            'message' => __( 'Campaign not found.', 'webinar-ignition' ),
        ), 404 );
    }
    if ( webinarignition_is_auto( $webinar_data ) ) {
        wp_send_json_error( array(
            'message' => __( 'For an instant webinar the timezone decides the slot and every reminder. It stays as it is.', 'webinar-ignition' ),
        ), 400 );
    }
    $lead_id = ( isset( $_POST['lead_id'] ) ? absint( wp_unslash( $_POST['lead_id'] ) ) : 0 );
    if ( !$lead_id ) {
        wp_send_json_error( array(
            'message' => __( 'Registrant not found.', 'webinar-ignition' ),
        ), 404 );
    }
    // Ohne die Spalte würde der Wert stillschweigend verschwinden; dann lieber klar sagen, dass
    // die Datenbank noch nachzieht (Migration), statt Erfolg zu melden.
    if ( function_exists( 'wi_leads_live_has_timezone_column' ) && !wi_leads_live_has_timezone_column() ) {
        wp_send_json_error( array(
            'message' => __( 'The database does not have the timezone column yet, so the timezone cannot be saved. Reload the page and try again.', 'webinar-ignition' ),
        ), 409 );
    }
    $raw_tz = ( isset( $_POST['timezone'] ) ? sanitize_text_field( wp_unslash( $_POST['timezone'] ) ) : '' );
    $chosen = wi_console_lead_normalize_tz( $raw_tz );
    if ( '' === $chosen ) {
        wp_send_json_error( array(
            'message' => __( 'That is not a valid timezone.', 'webinar-ignition' ),
        ), 400 );
    }
    global $wpdb;
    $table_db_name = $wpdb->prefix . 'webinarignition_leads';
    $lead = $wpdb->get_row( $wpdb->prepare( "SELECT ID, email, lead_browser_and_os FROM `{$table_db_name}` WHERE ID = %d AND app_id = %d", $lead_id, $webinar_id ) );
    if ( empty( $lead ) ) {
        wp_send_json_error( array(
            'message' => __( 'Registrant not found.', 'webinar-ignition' ),
        ), 404 );
    }
    $updated = $wpdb->update(
        $table_db_name,
        array(
            'lead_timezone' => $chosen,
        ),
        array(
            'ID' => (int) $lead->ID,
        ),
        array('%s'),
        array('%d')
    );
    if ( false === $updated ) {
        wp_send_json_error( array(
            'message' => __( 'The timezone could not be saved.', 'webinar-ignition' ),
        ), 500 );
    }
    $detected = ( function_exists( 'wi_lead_participant_tz_iana_from_field' ) ? wi_lead_participant_tz_iana_from_field( (string) $lead->lead_browser_and_os ) : '' );
    $detected_label = '';
    $differs = false;
    if ( '' !== $detected ) {
        if ( function_exists( 'wi_participant_timezone_display_label' ) ) {
            $detected_label = wi_participant_timezone_display_label( $detected );
        }
        if ( class_exists( 'WiEventSchedule' ) ) {
            $event_ts = WiEventSchedule::participant_event_ts( $webinar_data );
            $differs = (bool) WiEventSchedule::tz_offsets_differ( $detected, $chosen, $event_ts );
        } else {
            $differs = $detected !== $chosen;
        }
    }
    wp_send_json_success( array(
        'chosen'         => $chosen,
        'chosen_label'   => ( function_exists( 'wi_participant_timezone_display_label' ) ? wi_participant_timezone_display_label( $chosen ) : $chosen ),
        'detected'       => $detected,
        'detected_label' => $detected_label,
        'differs'        => $differs,
    ) );
}

add_action( 'wp_ajax_wi_console_lead_add', 'wi_console_lead_add_callback' );
/**
 * Manuell Registranten in der Konsole anlegen (nur Live).
 *
 * Für Anmeldungen, die nicht über das Formular kamen (Telefon, Mail, Messe). Bei Evergreen
 * bleibt das zu: dort bestimmt lead_timezone den Slot und damit alle Reminder-Zeiten
 * (inc/pk/pkHelper.php:335-394).
 *
 * Eine bereits vorhandene Mail wird NICHT überschrieben und nicht neu angelegt, sondern als
 * übersprungen mit dem Namen des vorhandenen Registranten zurückgegeben (der Host trägt die
 * Zeitzone in der Liste nach). Lead-Meta wird nicht geschrieben; lead_browser_and_os bleibt
 * leer, weil dort die ERKANNTE Browserzone steht und hier nichts erkannt wurde.
 */
function wi_console_lead_add_callback() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( array(
            'message' => __( 'Invalid security token', 'webinar-ignition' ),
        ), 403 );
    }
    $webinar_id = ( isset( $_POST['webinar_id'] ) ? absint( wp_unslash( $_POST['webinar_id'] ) ) : 0 );
    $webinar_data = ( $webinar_id ? WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id ) : null );
    if ( !function_exists( 'webinarignition_reh_wi_current_user_can_import_csv' ) || !webinarignition_reh_wi_current_user_can_import_csv( ( is_object( $webinar_data ) ? $webinar_data : null ) ) ) {
        wp_send_json_error( array(
            'message' => __( 'You are not allowed to add registrants to this campaign.', 'webinar-ignition' ),
        ), 403 );
    }
    if ( !is_object( $webinar_data ) ) {
        wp_send_json_error( array(
            'message' => __( 'Campaign not found.', 'webinar-ignition' ),
        ), 404 );
    }
    if ( webinarignition_is_auto( $webinar_data ) ) {
        wp_send_json_error( array(
            'message' => __( 'For an instant webinar the timezone decides the slot and every reminder. Registrants can only be added to a live webinar.', 'webinar-ignition' ),
        ), 400 );
    }
    $rows_raw = ( isset( $_POST['rows'] ) ? (string) wp_unslash( $_POST['rows'] ) : '' );
    $rows = json_decode( $rows_raw, true );
    if ( !is_array( $rows ) ) {
        wp_send_json_error( array(
            'message' => __( 'The registrants could not be read.', 'webinar-ignition' ),
        ), 400 );
    }
    $rows = array_values( array_filter( $rows, 'is_array' ) );
    if ( empty( $rows ) ) {
        wp_send_json_error( array(
            'message' => __( 'No registrant to add.', 'webinar-ignition' ),
        ), 400 );
    }
    if ( count( $rows ) > 50 ) {
        wp_send_json_error( array(
            'message' => __( 'You can add up to 50 registrants at a time.', 'webinar-ignition' ),
        ), 400 );
    }
    $send_mail = !empty( $_POST['send_mail'] );
    if ( !function_exists( 'wi_insert_live_lead' ) ) {
        wp_send_json_error( array(
            'message' => __( 'Adding registrants is not available in this build.', 'webinar-ignition' ),
        ), 500 );
    }
    // Vorbelegung: die Ereignis-Zeitzone der Kampagne.
    $event_tz = 'UTC';
    if ( class_exists( 'WiEventSchedule' ) ) {
        $event_tz = WiEventSchedule::normalize_tz( WiEventSchedule::webinar_display_tz( $webinar_data )->getName() );
    } elseif ( isset( $webinar_data->webinar_timezone ) && '' !== trim( (string) $webinar_data->webinar_timezone ) ) {
        $event_tz = trim( (string) $webinar_data->webinar_timezone );
    }
    // Auch die Kampagnen-Zeitzone geht durch dieselbe Prüfung; bleibt sie leer, gilt UTC.
    $event_tz = wi_console_lead_normalize_tz( $event_tz );
    if ( '' === $event_tz ) {
        $event_tz = 'UTC';
    }
    global $wpdb;
    $table_db_name = $wpdb->prefix . 'webinarignition_leads';
    $has_tz_column = function_exists( 'wi_leads_live_has_timezone_column' ) && wi_leads_live_has_timezone_column();
    // Zusatzfelder der Kampagne: dieselbe Liste bestimmt, welche Slugs aus dem Browser
    // angenommen werden und wie sie im Lead-Meta beschriftet sind.
    $wi_add_extra_defs = ( function_exists( 'wi_console_lead_extra_field_definitions' ) ? wi_console_lead_extra_field_definitions( $webinar_data ) : array() );
    $added = array();
    $skipped = array();
    foreach ( $rows as $row_in ) {
        $mail_skipped = false;
        $name = ( isset( $row_in['name'] ) ? sanitize_text_field( (string) $row_in['name'] ) : '' );
        $email = ( isset( $row_in['email'] ) ? sanitize_email( (string) $row_in['email'] ) : '' );
        $phone = ( isset( $row_in['phone'] ) ? sanitize_text_field( (string) $row_in['phone'] ) : '' );
        if ( '' === $name ) {
            $skipped[] = array(
                'email'  => $email,
                'name'   => '',
                'reason' => 'missing_name',
            );
            continue;
        }
        if ( '' === $email || !is_email( $email ) ) {
            $skipped[] = array(
                'email'  => $email,
                'name'   => $name,
                'reason' => 'invalid_email',
            );
            continue;
        }
        if ( '' !== $phone && function_exists( 'wi_normalize_phone_e164' ) ) {
            $phone = wi_normalize_phone_e164( $phone );
        }
        $tz_raw = ( isset( $row_in['timezone'] ) ? sanitize_text_field( (string) $row_in['timezone'] ) : '' );
        $tz = wi_console_lead_normalize_tz( $tz_raw, $event_tz );
        if ( '' === $tz ) {
            $skipped[] = array(
                'email'  => $email,
                'name'   => $name,
                'reason' => 'invalid_timezone',
            );
            continue;
        }
        if ( !$has_tz_column ) {
            // Ohne Spalte ginge die Zone verloren; dann lieber überspringen als eine Zone melden,
            // die nicht in der Datenbank steht.
            $skipped[] = array(
                'email'  => $email,
                'name'   => $name,
                'reason' => 'no_timezone_column',
            );
            continue;
        }
        $existing = $wpdb->get_row( $wpdb->prepare( "SELECT ID, name FROM `{$table_db_name}` WHERE email = %s AND app_id = %d", $email, $webinar_id ) );
        if ( !empty( $existing ) ) {
            $skipped[] = array(
                'email'  => $email,
                'name'   => ( isset( $existing->name ) ? (string) $existing->name : '' ),
                'reason' => 'exists',
            );
            continue;
        }
        $lead_row = array(
            'app_id'              => $webinar_id,
            'name'                => $name,
            'email'               => $email,
            'phone'               => $phone,
            'trk1'                => 'manual',
            'trk3'                => '-',
            'lead_browser_and_os' => '',
            'event'               => 'No',
            'replay'              => 'No',
            'created'             => gmdate( 'F j, Y' ),
            'lead_timezone'       => $tz,
        );
        $insert = wi_insert_live_lead( array(
            'webinar_id' => $webinar_id,
            'email'      => $email,
            'row'        => $lead_row,
        ) );
        if ( empty( $insert['success'] ) ) {
            $skipped[] = array(
                'email'  => $email,
                'name'   => $name,
                'reason' => 'insert_failed',
            );
            continue;
        }
        $lead_id = (int) $insert['lead_id'];
        // Wie der CSV-Import: vom Host eingetragen heißt bestätigt (inc/callback.php:5290).
        update_option( 'webinarignition_lead_confirmed_' . $lead_id, true );
        // Zusatzfelder als Lead-Meta im Format einer echten Anmeldung schreiben
        // (wiRegForm + wiRegForm_<Kampagne>, je Feld label/value). Ohne diese Zeilen sähe der
        // Host in der Registranten-Zeile und im Export nur Name, Mail und Telefon.
        $wi_extra_meta = array();
        $wi_row_extra = ( isset( $row_in['extra'] ) && is_array( $row_in['extra'] ) ? $row_in['extra'] : array() );
        foreach ( $wi_add_extra_defs as $wi_extra_slug => $wi_extra_def ) {
            if ( !isset( $wi_row_extra[$wi_extra_slug] ) ) {
                continue;
            }
            $wi_extra_raw = $wi_row_extra[$wi_extra_slug];
            if ( !is_scalar( $wi_extra_raw ) ) {
                continue;
            }
            $wi_extra_value = ( 'textarea' === $wi_extra_def['type'] ? sanitize_textarea_field( (string) $wi_extra_raw ) : sanitize_text_field( (string) $wi_extra_raw ) );
            $wi_extra_value = trim( $wi_extra_value );
            if ( '' === $wi_extra_value ) {
                continue;
            }
            $wi_extra_meta[$wi_extra_slug] = array(
                'label' => $wi_extra_def['label'],
                'value' => $wi_extra_value,
            );
        }
        if ( !empty( $wi_extra_meta ) ) {
            // Der Name steht in der ersten Zeile des Kontakt-Kastens, nicht in den Zusatzfeldern.
            // Ohne diesen Eintrag haette die Karteikarte keinen Namen (und full_name waere aus
            // dem falschen Feld gebaut, gemessen 2026-10-30).
            if ( !isset( $wi_extra_meta['optName'] ) && '' !== $name ) {
                $wi_extra_meta = array(
                    'optName' => array(
                        'label' => ( class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_ar_field_translated_name( 'optName', ( isset( $webinar_data->webinar_lang ) ? (string) $webinar_data->webinar_lang : '' ) ) : 'optName' ),
                        'value' => $name,
                    ),
                ) + $wi_extra_meta;
            }
            $wi_extra_salutation = ( isset( $wi_extra_meta['optSalutation'] ) ? $wi_extra_meta['optSalutation']['value'] : '' );
            $wi_extra_first = ( isset( $wi_extra_meta['optName'] ) ? $wi_extra_meta['optName']['value'] : $name );
            $wi_extra_last = ( isset( $wi_extra_meta['optLName'] ) ? $wi_extra_meta['optLName']['value'] : '' );
            $wi_extra_full_name = trim( implode( ' ', array_filter( array($wi_extra_salutation, $wi_extra_first, $wi_extra_last) ) ) );
            if ( '' !== $wi_extra_full_name ) {
                $wi_extra_meta['full_name'] = array(
                    'label' => 'full_name',
                    'value' => $wi_extra_full_name,
                );
            }
            if ( class_exists( 'WebinarignitionLeadsManager' ) ) {
                $wi_extra_meta = WebinarignitionLeadsManager::webinarignition_fix_opt_name( $wi_extra_meta );
                WebinarignitionLeadsManager::webinarignition_update_lead_meta(
                    $lead_id,
                    'wiRegForm',
                    serialize( $wi_extra_meta ),
                    'live'
                );
                WebinarignitionLeadsManager::webinarignition_update_lead_meta(
                    $lead_id,
                    'wiRegForm_' . $webinar_id,
                    serialize( $wi_extra_meta ),
                    'live'
                );
            }
        }
        do_action(
            'webinarignition_lead_added',
            $webinar_id,
            $lead_id,
            array()
        );
        do_action(
            'webinarignition_live_lead_added',
            $webinar_id,
            $lead_id,
            array()
        );
        do_action( 'webinarignition_lead_created', $lead_id, $table_db_name );
        if ( $send_mail && function_exists( 'wi_lead_mail_send_live_signup' ) ) {
            // Dieselbe Sperre wie im CSV-Import: Bounce, ungültige oder gesperrte Empfänger-Domain
            // bekommen keine Mail. Die Zeile wird danach im Ergebnis als mail_skipped gemeldet.
            $wi_lead_add_mail_ok = true;
            if ( function_exists( 'wi_mail_should_send_to_lead' ) ) {
                $wi_lead_add_row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE ID = %d", $lead_id ) );
                $wi_lead_add_mail_ok = wi_mail_should_send_to_lead( $wi_lead_add_row );
            }
            if ( $wi_lead_add_mail_ok ) {
                wi_lead_mail_send_live_signup( $lead_id, $webinar_id );
            } else {
                $mail_skipped = true;
            }
        }
        $added_row = array(
            'email' => $email,
            'id'    => $lead_id,
            'label' => ( function_exists( 'wi_participant_timezone_display_label' ) ? wi_participant_timezone_display_label( $tz ) : $tz ),
        );
        if ( $mail_skipped ) {
            $added_row['mail_skipped'] = true;
        }
        $added[] = $added_row;
    }
    wp_send_json_success( array(
        'added'   => $added,
        'skipped' => $skipped,
    ) );
}

/**
 * Delete one registrant from a campaign (live or evergreen lead table + its lead meta).
 *
 * Shared by the wp-admin AJAX delete-lead (webinarignition_delete_lead_callback) and the capability
 * kernel tool wi_delete_lead. The logic is byte-for-byte the old inline block.
 *
 * @param int|string $ID         Lead id.
 * @param int|string $webinar_id Campaign id.
 * @return string Message when the lead was deleted, empty string when it was not.
 */
function webinarignition_delete_lead_core(  $ID, $webinar_id  ) {
    global $wpdb;
    $table_db_name = $wpdb->prefix . 'webinarignition_leads';
    $table_meta_db_name = $wpdb->prefix . 'webinarignition_leadmeta';
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
    $table_db_name = ( webinarignition_is_auto( $webinar_data ) ? $wpdb->prefix . 'webinarignition_leads_evergreen' : $wpdb->prefix . 'webinarignition_leads' );
    $message = '';
    if ( $wpdb->delete( $table_db_name, array(
        'ID' => $ID,
    ) ) ) {
        $message = 'lead ' . $ID . ' deleted';
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$table_meta_db_name} WHERE lead_id = %d", $ID ) );
    }
    return $message;
}

add_action( 'wp_ajax_webinarignition_delete_lead_auto', 'webinarignition_delete_lead_auto_callback' );
function webinarignition_delete_lead_auto_callback() {
    // #AS-40414 (2026-11-24): `edit_posts` liess einen Contributor jede Evergreen-Anmeldung
    // loeschen, weil der Nonce auf jeder oeffentlichen Webinarseite steht. Die Konsole zeigt
    // den Loesch-Knopf ohnehin nur bei `manage_options` (data-can-delete-leads in
    // inc/lp/console/index.php), der Server zieht jetzt nach.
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
    // P102: legacy view counter superseded by the funnel beacon (inc/wi-funnel-stats.php).
    // Kept for backward compatibility; no DB write.
    wp_send_json_success( array(
        'deprecated' => true,
    ) );
    return;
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
    // P102: legacy view counter superseded by the funnel beacon (inc/wi-funnel-stats.php).
    // Kept for backward compatibility; no DB write.
    wp_send_json_success( array(
        'deprecated' => true,
    ) );
    return;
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

if ( !function_exists( 'wi_mark_replay_watched' ) ) {
    /**
     * Record a real replay visit: replay flag + status, never a live attendance fact.
     *
     * Called from the replay surface after 30 seconds of engaged watching. An attended
     * participant keeps his status (he did attend live); only the replay flag is added.
     *
     * @param object     $webinar_data Campaign row.
     * @param int|string $lead_id      Numeric ID or hash_ID.
     * @return bool True when something was written.
     */
    function wi_mark_replay_watched(  $webinar_data, $lead_id  ) {
        if ( !is_object( $webinar_data ) || empty( $webinar_data->id ) || '' === (string) $lead_id ) {
            return false;
        }
        global $wpdb;
        $is_auto = function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data );
        $table = ( $is_auto ? $wpdb->prefix . 'webinarignition_leads_evergreen' : $wpdb->prefix . 'webinarignition_leads' );
        $column = ( is_numeric( $lead_id ) ? 'ID' : 'hash_ID' );
        // Both interpolated names are picked from fixed lists just above (prefix table, ID or
        // hash_ID); the lead id and the campaign id are the %s and %d values.
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $lead = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE `{$column}` = %s AND app_id = %d", $lead_id, (int) $webinar_data->id ) );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        if ( empty( $lead ) ) {
            return false;
        }
        // B2 (2026-11-24): an old, computable hash writes nothing unless this browser's own
        // signed cookie proves the same row. Administrators stay allowed.
        if ( 'hash_ID' === $column && !wi_lead_write_hash_is_allowed( $lead ) ) {
            return false;
        }
        $written = false;
        if ( 'yes' !== strtolower( trim( (string) $lead->replay ) ) ) {
            $wpdb->update( $table, array(
                'replay' => 'Yes',
            ), array(
                'ID' => (int) $lead->ID,
            ) );
            $written = true;
        }
        $status = strtolower( trim( (string) $lead->lead_status ) );
        // A live attendee keeps his status; "attending" already means he was in the room.
        if ( !in_array( $status, array(
            'attending',
            'attended',
            'complete',
            'watched',
            'watched_replay'
        ), true ) ) {
            webinarignition_mark_lead_status( $webinar_data, $lead, 'watched' );
            $written = true;
        }
        if ( $written ) {
            do_action( 'webinarignition_lead_updated', (int) $lead->ID );
        }
        return $written;
    }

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
    // One clock for every attendance fact (2026-11-04). Before the start nobody has attended,
    // after the end the live event is over. The old gate let every non-VideoJS room through,
    // so 30 seconds on the countdown page counted as "attended" before the webinar began
    // (Michael, lebedeinenlebenstraum.com: 12 of 64 leads before the start).
    $wi_surface = ( isset( $_POST['surface'] ) ? sanitize_key( wp_unslash( (string) $_POST['surface'] ) ) : 'live' );
    $wi_state = ( function_exists( 'wi_live_attendance_window_state' ) ? wi_live_attendance_window_state( $webinar_data ) : 'unknown' );
    $online_secs = absint( ( filter_input( INPUT_POST, 'online_secs', FILTER_UNSAFE_RAW ) ?: 0 ) );
    $updated = false;
    $replay_recorded = false;
    if ( !empty( $lead_id ) && !empty( $webinar_data ) && $online_secs >= 30 ) {
        if ( 'replay' === $wi_surface ) {
            // Replay is a fact of its own and only after the live event: a 30-second watch on
            // the replay surface, never the registration or thank-you page.
            if ( function_exists( 'wi_live_replay_allowed' ) && wi_live_replay_allowed( $webinar_data ) && function_exists( 'wi_mark_replay_watched' ) ) {
                $replay_recorded = wi_mark_replay_watched( $webinar_data, $lead_id );
            }
        } elseif ( function_exists( 'wi_live_attendance_allowed' ) && wi_live_attendance_allowed( $webinar_data ) ) {
            $updated = webinarignition_update_webinar_lead_status( $webinar_data->webinar_date, $lead_id );
        }
    }
    wp_send_json_success( array(
        'message'             => __( 'Data updated successfully', 'webinar-ignition' ),
        'attendance_recorded' => (bool) $updated,
        'replay_recorded'     => (bool) $replay_recorded,
        'window_state'        => $wi_state,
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
    $cookieStatus = ( isset( $_POST['cookie'] ) ? sanitize_text_field( wp_unslash( $_POST['cookie'] ) ) : '' );
    $IP = ( isset( $_POST['ip'] ) ? sanitize_text_field( wp_unslash( $_POST['ip'] ) ) : '' );
    $wi_lid_trim = trim( (string) $cookieStatus );
    $wi_is_hash = function_exists( 'wi_qa_lid_hash_is_valid' ) && wi_qa_lid_hash_is_valid( $wi_lid_trim );
    // Stufe B FUND A (2026-10-02): this endpoint used to echo ANY lead's name//email//ID for a
    // client-supplied numeric id or a client-supplied IP — a guest could read a stranger's address.
    // Identity is ONLY the 40-hex hash that a real participant link/cookie carries. Host preview
    // keeps its legacy behavior (it may still resolve by numeric id / request IP).
    $wi_is_host_preview = function_exists( 'wi_is_host_preview_request' ) && wi_is_host_preview_request() || function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active();
    $data = null;
    if ( $wi_is_host_preview ) {
        if ( '' !== $wi_lid_trim && !$wi_is_hash ) {
            // Prepare the query
            $data = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_db_name} WHERE id = %d", intval( $wi_lid_trim ) ), OBJECT );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        } elseif ( '' === $wi_lid_trim && '' !== $IP ) {
            $data = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_db_name} WHERE trk3 = %s", $IP ), OBJECT );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    } elseif ( $wi_is_hash ) {
        // Resolve ONLY the row that owns this hash — the participant's own identity.
        $data = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_db_name} WHERE hash_ID = %s", strtolower( $wi_lid_trim ) ), OBJECT );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }
    if ( is_object( $data ) ) {
        echo esc_attr( $data->name . '//' . $data->email . '//' . $data->ID );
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
    $cookieStatus = ( isset( $_POST['cookie'] ) ? sanitize_text_field( wp_unslash( $_POST['cookie'] ) ) : '' );
    $wi_lid_trim = trim( (string) $cookieStatus );
    $wi_is_hash = function_exists( 'wi_qa_lid_hash_is_valid' ) && wi_qa_lid_hash_is_valid( $wi_lid_trim );
    // Stufe B FUND B (2026-10-02): same fix as the live handler above — only the 40-hex hash of the
    // participant's own link is identity; a client-supplied numeric id was previously looked up
    // directly and handed back a stranger's name//email//ID.
    $wi_is_host_preview = function_exists( 'wi_is_host_preview_request' ) && wi_is_host_preview_request() || function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active();
    $data = null;
    if ( $wi_is_host_preview ) {
        if ( '' !== $wi_lid_trim && !$wi_is_hash ) {
            $data = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_db_name} WHERE id = %d", intval( $wi_lid_trim ) ), OBJECT );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    } elseif ( $wi_is_hash ) {
        $data = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_db_name} WHERE hash_ID = %s", strtolower( $wi_lid_trim ) ), OBJECT );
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
    $valid = array(
        'countdown',
        'live',
        'replay',
        'closed'
    );
    if ( !in_array( $status, $valid, true ) || '' === $ID ) {
        wp_send_json_error( array(
            'message' => 'Invalid webinar status',
        ), 400 );
    }
    // Return Option Object:
    $results = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
    if ( !is_object( $results ) ) {
        wp_send_json_error( array(
            'message' => 'Webinar not found',
        ), 404 );
    }
    $old_switch = ( isset( $results->webinar_switch ) ? (string) $results->webinar_switch : '' );
    $is_100ms = function_exists( 'wi_webinar_uses_100ms_video_integration' ) && wi_webinar_uses_100ms_video_integration( $results );
    // The go-live cooldown guards the room-time budget too, not just 100ms: on a plan
    // with a room clock the two-hour lock is the whole point of the limit.
    $wi_limit_applies = $is_100ms || function_exists( 'wi_live_room_time_limit_seconds' ) && wi_live_room_time_limit_seconds() > 0;
    if ( $wi_limit_applies && 'live' === $status && 'live' !== $old_switch && function_exists( 'wi_live_watch_limit_is_globally_locked' ) && wi_live_watch_limit_is_globally_locked() ) {
        $until = ( function_exists( 'wi_live_watch_limit_get_global_reopen_until' ) ? wi_live_watch_limit_get_global_reopen_until() : 0 );
        $msg = ( function_exists( 'wi_live_watch_limit_blocked_go_live_message_plain' ) ? wi_live_watch_limit_blocked_go_live_message_plain( $until ) : __( 'Live limit reached. New live sessions stay locked across this site for two hours.', 'webinar-ignition' ) );
        wp_send_json_error( array(
            'message' => $msg,
        ), 400 );
    }
    if ( $wi_limit_applies && 'closed' === $old_switch && 'closed' !== $status && function_exists( 'wi_live_watch_limit_is_reopen_blocked' ) && wi_live_watch_limit_is_reopen_blocked( (int) $ID ) ) {
        $until = ( function_exists( 'wi_live_watch_limit_get_min_closed_until' ) ? wi_live_watch_limit_get_min_closed_until( (int) $ID ) : 0 );
        $msg = ( function_exists( 'wi_live_watch_limit_blocked_go_live_message_plain' ) ? wi_live_watch_limit_blocked_go_live_message_plain( $until ) : __( 'This webinar was auto-ended after the live watch limit. It must stay closed for at least two hours before you can change the status again.', 'webinar-ignition' ) );
        wp_send_json_error( array(
            'message' => $msg,
        ), 400 );
    }
    $results->webinar_switch = $status;
    update_option( 'webinarignition_campaign_' . $ID, $results );
    // The room clock follows the switch: live starts it, countdown/replay pause it,
    // closed ends the broadcast. Plans without a room-time limit never notice this.
    if ( function_exists( 'wi_live_room_clock_on_switch' ) ) {
        wi_live_room_clock_on_switch( (int) $ID, $status, $old_switch );
    }
    if ( function_exists( 'wi_node_push_master_switch_signal' ) ) {
        wi_node_push_master_switch_signal( (int) $ID, $status );
    }
    wp_send_json_success();
    wp_die();
}

// ---------------------------------------------------------------------------------------------
// ARCHIVIERT 2026-10-01 (Tobias) — NICHT MEHR AUFGERUFEN.
// Die Warnung am Speichern-Knopf ist stillgelegt: gemessen (Demo 30.09.2026, siehe
// plans/abnahme-beweise/2026-09-30-cta-live-warnung-wortlaut/BEWEIS.md:130-143) bleibt beim
// Inhalts-Speichern waehrend live der Warenkorb byte-gleich, die Eingabe steht, und der Rahmen
// wird NICHT neu gebaut — die Nachfrage war also ueberfluessig. Das JS ruft diesen Endpunkt nicht
// mehr auf (assets/webinarignition-live-cta-manager.js: saveCtaData() ruft direkt postCtaData()).
// Endpunkt und die zwei Helfer bleiben erhalten statt geloescht (Haus-Regel: archivieren statt
// loeschen) — nicht wieder anschliessen, ohne den Aufruf im Speichern-Knopf zurueckzuholen.
//
// CTA-Warnung im Live-Moment (Tobias 2026-09-30).
//
// Gemessen am 30.09.2026 auf der Demo (Auftrag 12, Kampagnen 9702/9703): speichert der Host den
// CTA-Inhalt, waehrend das Webinar live ist, dann kommt ueber den Relay ein `cta_updated` an, der
// Teilnehmer holt den neuen Stand — und die neue Fassung wird AN ORT UND STELLE in die Kopie
// nachgezogen (patchCtaCopyHtmlKeepingFrames, assets/webinarignition-cta-live-frontend-a312.js).
// Der geladene Angebots-Rahmen bleibt derselbe (gleiches Element, gleiches Token, gleiche Sitzung),
// Eingetipptes ueberlebt, der Warenkorb bleibt; die Aenderung steht ~2 s spaeter im Raum.
// Verloren gehen kann nur ein halb ausgefuelltes Kassenformular, und nur, wenn das Angebot
// wirklich neu geladen werden muss.
//
// Die Warnung selbst gehoert in den Speicher-Knopf (assets/webinarignition-live-cta-manager.js):
// nur DORT weiss der Host, was er gerade tut. Dies hier ist die Nachfrage dafuer — "laeuft das
// Webinar gerade, und ist jemand da, der dabei etwas verlieren kann?".
// ---------------------------------------------------------------------------------------------
if ( !function_exists( 'wi_cta_live_guard_switch_is_live' ) ) {
    /**
     * ARCHIVIERT 2026-10-01 (Tobias) — NICHT MEHR AUFGERUFEN. Nur noch vom ebenfalls archivierten
     * Endpunkt webinarignition_cta_live_guard_callback() gerufen; das JS fragt ihn nicht mehr.
     *
     * Ob die Kampagne JETZT live ist — und woran das haengt.
     *
     * Der Master-Schalter ist die Wahrheit (Tobias 2026-09-30: "Nur wenn der Webinar-Masterstatus
     * `live` ist ... Nicht ausserhalb der Live-Zeit"): genau bei `live` bekommen Teilnehmer die
     * Live-Oberflaeche (inc/wi-frontend-functions.php:268-271 setzt `$webinar_status` nur dann auf
     * 'live'), und nur dort gibt es ein Angebot und eine Kasse zu verlieren.
     *
     * Ein frueherer Zwischenstand dieses Waechters liess auch ein laufendes ZEITFENSTER als "live"
     * gelten (Start + Dauer). Das ist weg: ohne den Schalter `live` rendert der Raum nicht live, die
     * Nachfrage kaeme also nicht "im Live-Moment", sondern davor oder danach.
     *
     * Einzige Ausnahme, und die ist fuer den Teilnehmer da: ein AUTO-/EVERGREEN-Webinar
     * (`webinarignition_is_auto`). Dort ist nicht der Schalter der Taktgeber, sondern der Zeitplan
     * JEDES EINZELNEN LEADS (`webinarignition_get_lead_status`) — ein Lead kann mitten in seinem
     * eigenen Live-Fenster sein, waehrend der Schalter etwas anderes sagt. Dort wird gefragt,
     * sobald jemand im Raum ist: genau der Moment, den Tobias beschreibt.
     *
     * @param object|null $webinar_data Kampagnen-Objekt.
     * @return array{live:bool,reason:string,window_from:int,window_to:int}
     */
    function wi_cta_live_guard_switch_is_live(  $webinar_data  ) {
        $out = array(
            'live'        => false,
            'reason'      => 'no_campaign',
            'window_from' => 0,
            'window_to'   => 0,
        );
        if ( !is_object( $webinar_data ) ) {
            return $out;
        }
        $switch = ( isset( $webinar_data->webinar_switch ) ? strtolower( trim( (string) $webinar_data->webinar_switch ) ) : '' );
        // Nur zur Information (der Aufrufer nennt das Fenster nicht): Start + Dauer.
        $start_gmt = ( isset( $webinar_data->webinar_event_start_gmt ) ? trim( (string) $webinar_data->webinar_event_start_gmt ) : '' );
        $from = ( '' !== $start_gmt ? (int) strtotime( $start_gmt . ' UTC' ) : 0 );
        $minutes = ( isset( $webinar_data->webinar_start_duration ) ? absint( $webinar_data->webinar_start_duration ) : 0 );
        $to = ( $from > 0 && $minutes > 0 ? $from + $minutes * MINUTE_IN_SECONDS : 0 );
        $out['window_from'] = $from;
        $out['window_to'] = $to;
        if ( 'live' === $switch ) {
            $out['live'] = true;
            $out['reason'] = 'master_switch';
            return $out;
        }
        if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ) {
            $out['live'] = true;
            $out['reason'] = 'evergreen_lead_window';
            return $out;
        }
        if ( 'closed' === $switch ) {
            $out['reason'] = 'master_switch_closed';
            return $out;
        }
        if ( 'countdown' === $switch ) {
            $out['reason'] = 'master_switch_countdown';
            return $out;
        }
        $out['reason'] = 'no_live_switch';
        return $out;
    }

}
if ( !function_exists( 'wi_cta_live_guard_participants' ) ) {
    /**
     * Wie viele Teilnehmer JETZT im Raum sind — mit ehrlicher Aussage ueber die Quelle.
     *
     * Zum Warum der Quellen-Wahl (gemessen, nicht geraten):
     *  - Der Relay weiss es als einziger wirklich: er zaehlt die verbundenen Clients. Ist er
     *    erreichbar, ist seine Zahl in beide Richtungen belastbar (0 = niemand da).
     *  - Die Tabelle `webinarignition_users_online` ist KEIN Ersatz dafuer. Gemessen am 30.09.2026
     *    auf der Demo: solange der Socket steht, schreibt der Raum dort gar nichts (geschrieben wird
     *    nur im Polling-Rueckfall, assets/webinarignition-cta-live-frontend-a312.js,
     *    buildPollingPayload → track_presence). Eine 0 daraus beweist also nichts.
     *    Deshalb gilt: >0 darf sie melden ("jemand ist da"), 0 wird als `unknown` zurueckgegeben.
     *  - Host-Vorschauen schreiben den Sentinels lead_id 11111 (inc/wi-frontend-functions.php:5455).
     *    Er wird abgezogen, damit "nur der Admin im Raum" nicht als Teilnehmer zaehlt.
     *  - Faellt beides aus, ist die Antwort `unknown` — und der Aufrufer zeigt die Warnung. Ein
     *    ueberfluessiger Klick wiegt weniger als eine geloeschte Bestellung.
     *
     * @param int $webinar_id Kampagnen-ID.
     * @return array{count:int|null,source:string}
     */
    function wi_cta_live_guard_participants(  $webinar_id  ) {
        $webinar_id = absint( $webinar_id );
        if ( $webinar_id < 1 ) {
            return array(
                'count'  => null,
                'source' => 'unknown',
            );
        }
        // 1) Relay — dieselbe Abfrage, die /wp-json/wi/v1/presence stellt (inc/wi-node-push.php).
        if ( function_exists( 'wi_node_get_base_url' ) && function_exists( 'wi_node_get_site_key' ) ) {
            $url = wi_node_get_base_url() . '/presence?webinar_id=' . $webinar_id . '&site_key=' . rawurlencode( wi_node_get_site_key() );
            $res = wp_remote_get( $url, array(
                'timeout' => 3,
                'headers' => ( function_exists( 'wi_node_realtime_json_headers' ) ? wi_node_realtime_json_headers() : array() ),
            ) );
            if ( !is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
                $body = json_decode( wp_remote_retrieve_body( $res ), true );
                if ( is_array( $body ) ) {
                    $viewers = ( isset( $body['viewers'] ) ? $body['viewers'] : (( isset( $body['count'] ) ? $body['count'] : null )) );
                    if ( null !== $viewers ) {
                        return array(
                            'count'  => max( 0, absint( $viewers ) ),
                            'source' => 'relay',
                        );
                    }
                }
            }
        }
        // 2) Nur als JA-Sager: die Praesenz-Tabelle kann Anwesenheit belegen, nie Abwesenheit.
        global $wpdb;
        $table = $wpdb->prefix . 'webinarignition_users_online';
        $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
        if ( !$exists ) {
            return array(
                'count'  => null,
                'source' => 'unknown',
            );
        }
        $cutoff = gmdate( 'Y-m-d H:i:s', time() - 60 );
        // Read-only und mit eigener Fensterbreite: dieselbe Zeilen-Regel wie
        // wi_auto_close_lead_presence_count() (inc/wi-auto-close-room.php), hier aber OHNE den
        // Host-Vorschau-Sentinel 11111 — genau das ist "nur der Admin ist da".
        $count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT lead_id) FROM `{$table}` WHERE app_id = %d AND lead_id IS NOT NULL AND lead_id != 0 AND lead_id != '0' AND lead_id != 11111 AND dt >= %s", $webinar_id, $cutoff ) );
        $count = max( 0, (int) $count );
        if ( $count > 0 ) {
            return array(
                'count'  => $count,
                'source' => 'presence_table',
            );
        }
        return array(
            'count'  => null,
            'source' => 'unknown',
        );
    }

}
if ( !function_exists( 'webinarignition_cta_live_guard_callback' ) ) {
    /**
     * ARCHIVIERT 2026-10-01 (Tobias) — NICHT MEHR AUFGERUFEN. Kein Aufrufer mehr: der Speichern-Knopf
     * speichert direkt (siehe Kommentarblock ueber wi_cta_live_guard_switch_is_live()). Die Action
     * bleibt registriert, damit nichts still verschwindet.
     *
     * AJAX: "Was geht gerade verloren, wenn ich jetzt speichere?" — nur lesend.
     *
     * Antwort: live/reason/window/participants/participants_source. Kein Schreiben, kein Loeschen.
     */
    function webinarignition_cta_live_guard_callback() {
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
        $id = absint( filter_input( INPUT_POST, 'id', FILTER_UNSAFE_RAW ) );
        if ( $id < 1 ) {
            wp_send_json_error( array(
                'message' => 'Missing campaign id',
            ), 400 );
        }
        $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $id );
        if ( !is_object( $webinar_data ) ) {
            wp_send_json_error( array(
                'message' => 'Campaign not found',
            ), 404 );
        }
        $live = wi_cta_live_guard_switch_is_live( $webinar_data );
        $people = ( $live['live'] ? wi_cta_live_guard_participants( $id ) : array(
            'count'  => null,
            'source' => 'skipped_not_live',
        ) );
        wp_send_json_success( array(
            'live'                => (bool) $live['live'],
            'reason'              => (string) $live['reason'],
            'window_from'         => (int) $live['window_from'],
            'window_to'           => (int) $live['window_to'],
            'participants'        => ( null === $people['count'] ? null : (int) $people['count'] ),
            'participants_source' => (string) $people['source'],
        ) );
    }

}
add_action( 'wp_ajax_webinarignition_cta_live_guard', 'webinarignition_cta_live_guard_callback' );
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
    // Check plan restrictions and enforce single CTA limit for free users.
    // §7 (Tobias 2026-09-29): the limit ITSELF is a licence question (inc/wi-plan-matrix.php,
    // column `multi_cta`: Essential/Free/one-time-Pro = false, Unlimited/Plus/VIP = true) — that
    // part is not ours to decide. What WAS a code defect is the SILENCE: a save carrying more
    // than one CTA on a plan without the feature dropped CTA 2..n and still answered
    // "CTAs saved successfully", so the host's work disappeared without a word. From here on the
    // answer names the restriction (`restricted` + how many were not saved) — the same truth the
    // kernel path already tells (inc/wi-capability-kernel-part2.php: `license_required`).
    $can_use_multi_cta = false;
    $wi_cta_dropped = 0;
    // Enforce single CTA limit for free users
    if ( !$can_use_multi_cta && count( $live_ctas ) > 1 ) {
        // Only keep the first CTA for free users
        $first_key = array_keys( $live_ctas )[0];
        $wi_cta_dropped = count( $live_ctas ) - 1;
        $live_ctas = [
            $first_key => $live_ctas[$first_key],
        ];
        // Log the restriction for debugging
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( "WebinarIgnition: Plan without multi_cta restricted to a single CTA. Webinar ID: {$ID}, CTAs limited to 1." );
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }
    }
    $results->live_ctas = [];
    // Initialize the live_ctas array
    // Loop through each CTA and update the webinar data
    foreach ( $live_ctas as $cta ) {
        $ctaAirToggle = sanitize_text_field( $cta['air_toggle'] ?? 'off' );
        $isTabNameAvailable = sanitize_text_field( $cta['isTabNameAvailable'] ?? '0' );
        // #0p Teil 4: store the canonical 'on'/'off' pair instead of passing the console's raw
        // '1'/'0' (Advanced Iframe plugin presence at render time) straight through — nothing
        // reads this stored value back into the console form, so this is safe format cleanup.
        $isAdvaceIframeActive = ( function_exists( 'wi_webinarignition_cta_iframe_is_active' ) ? ( wi_webinarignition_cta_iframe_is_active( $cta['isAdvaceIframeActive'] ?? '0' ) ? 'on' : 'off' ) : sanitize_text_field( $cta['isAdvaceIframeActive'] ?? '0' ) );
        // Sanitize HTML content
        $airAmeliaToggle = sanitize_text_field( $cta['air_amelia_toggle'] ?? 'off' );
        $iframeUserSet = ( !empty( $cta['iframe_user_set'] ) && '1' === (string) $cta['iframe_user_set'] ? '1' : '0' );
        $ctaId = sanitize_text_field( $cta['ctaId'] );
        if ( !array_key_exists( $ctaId, $existing_live_ctas ) ) {
            $ctaAirToggle = 'off';
        }
        // #CTA-zwei Teil 1b (§FUND1, 2026-10-02): the shown offer stage is host state, not a form
        // field — a console save (e.g. the host edits the button text mid-webinar) must NOT reset the
        // participant's stage to 0. The field is carried over from the stored row when the console
        // sends none; a legitimately sent value still wins.
        $wi_active_stage = 0;
        if ( isset( $cta['active_stage'] ) && '' !== (string) $cta['active_stage'] ) {
            $wi_active_stage = max( 0, (int) $cta['active_stage'] );
        } elseif ( isset( $existing_live_ctas[$ctaId]['active_stage'] ) ) {
            $wi_active_stage = max( 0, (int) $existing_live_ctas[$ctaId]['active_stage'] );
        }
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
        // Server-side auto-toggle: if the CTA carries a generic WP shortcode that has no
        // iframe of its own (e.g. [democracy …], [booking …]), force the iframe flag ON so it
        // loads inside an iframe and never triggers the "set CTA in iframe" hint again.
        if ( function_exists( 'webinarignition_cta_should_wrap_in_iframe' ) && webinarignition_cta_should_wrap_in_iframe( $contenta ) ) {
            $airAmeliaToggle = 'on';
        }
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
            'active_stage'         => $wi_active_stage,
        ];
    }
    // Save the updated webinar data
    $updated = update_option( 'webinarignition_campaign_' . $ID, $results );
    // §7: the honest half of the answer. Empty string when nothing was held back.
    $wi_cta_notice = '';
    if ( $wi_cta_dropped > 0 ) {
        $wi_cta_notice = sprintf( 
            /* translators: %d: how many CTAs were not saved */
            _n(
                'Only the first CTA was saved. %d further CTA needs a plan with multiple CTAs (Unlimited or higher) — your other CTAs were not saved.',
                'Only the first CTA was saved. %d further CTAs need a plan with multiple CTAs (Unlimited or higher) — your other CTAs were not saved.',
                $wi_cta_dropped,
                'webinar-ignition'
            ),
            $wi_cta_dropped
         );
    }
    $wi_cta_payload = array(
        'message'    => ( '' !== $wi_cta_notice ? $wi_cta_notice : 'CTAs saved successfully' ),
        'ctas'       => $results->live_ctas,
        'restricted' => ( $wi_cta_dropped > 0 ? 'multi_cta' : '' ),
        'dropped'    => (int) $wi_cta_dropped,
    );
    if ( $updated ) {
        if ( function_exists( 'wi_node_third_party_enabled' ) && !wi_node_third_party_enabled() ) {
            wp_send_json_success( $wi_cta_payload );
        }
        $notification_service_url = ( function_exists( 'wi_node_get_cta_updated_url' ) ? wi_node_get_cta_updated_url() : 'https://rt.webinarignition.com/cta-updated' );
        // #CTA-sofort (2026-10-07, Tobias): "Muss dann trotzdem mit über den Hash. […] Ich habe
        // schon einmal neu Laden geklickt, aber irgendwie reicht das nicht. […] Das muss direkt
        // kommen, wenn sich der Inhalt ändert vom CTA und gespeichert habe."
        //
        // FUND (Prüfer 2026-10-08): this broadcast first carried the RAW row ($results->live_ctas).
        // The participant client does NOT read that shape — it reads `cta.hash` and `cta.showHTML`
        // (webinarignition-cta-live-frontend-a312.js: handleCTAsUpdate → applyCtaContentInPlace /
        // createOverlayCTA / createOuterCTA), while the raw row carries `response` (never read) and
        // NEITHER `showHTML` NOR `hash`. The result: `cta.hash === undefined` marked every CTA as
        // changed, `applyCtaContentInPlace` computed `ci.showHTML || '' = ''` → the content stayed
        // old; a freshly switched-on/created CTA drew an EMPTY offer card; and syncCtaBarFromRemote
        // overwrote the correct `window.liveCtas` with the raw row.
        //
        // The broadcast now carries the SAME BUILT shape the poll endpoints deliver
        // (wi_build_live_ctas_payload_shared(): showHTML + hash, `response` removed, same row set
        // and the same off/empty drop). The shared builder is the right one here: its payload is
        // lead-neutral (it keeps the `wi_at` token for the client-side map), exactly like the
        // shared poll every participant hits.
        $wi_cta_broadcast_extra = array(
            'action' => 'updated',
            'title'  => $results->webinarURLName2,
        );
        if ( function_exists( 'wi_build_live_ctas_payload_shared' ) ) {
            $wi_cta_broadcast_built = wi_build_live_ctas_payload_shared(
                $ID,
                $results,
                ( function_exists( 'wi_get_cta_toggle_revision' ) ? wi_get_cta_toggle_revision( $ID ) : (int) get_option( 'webinarignition_cta_toggle_revision_' . $ID, 0 ) ),
                1 === (int) get_option( 'webinarignition_100ms_language_switch_visible_' . (int) $ID, 1 ),
                1 === (int) get_option( 'webinarignition_live_qa_visible_' . (int) $ID, 0 )
            );
            if ( is_array( $wi_cta_broadcast_built ) && !empty( $wi_cta_broadcast_built['live_ctas'] ) && is_array( $wi_cta_broadcast_built['live_ctas'] ) ) {
                // Only when there is something to apply. An empty list is left OUT on purpose: the
                // client then falls back to its fetchLatestCTAs({reason:'cta-content-changed'})
                // branch (a312.js:6459) instead of applying an empty payload — so a wiped CTA list
                // still settles, and a builder hiccup can never blank the room.
                $wi_cta_broadcast_extra['ctas'] = $wi_cta_broadcast_built['live_ctas'];
            }
        }
        $data = ( function_exists( 'wi_node_cta_broadcast_body' ) ? wi_node_cta_broadcast_body( $ID, $wi_cta_broadcast_extra ) : array_merge( array(
            'id'         => 'webinarID-' . $ID,
            'webinar_id' => (string) $ID,
            'site'       => site_url(),
            'timestamp'  => current_time( 'c' ),
        ), $wi_cta_broadcast_extra ) );
        $response = ( function_exists( 'wi_node_wp_remote_post_json_logged' ) ? wi_node_wp_remote_post_json_logged( $notification_service_url, array(
            'method'  => 'POST',
            'headers' => ( function_exists( 'wi_node_realtime_json_headers' ) ? wi_node_realtime_json_headers() : array(
                'Content-Type' => 'application/json',
            ) ),
            'body'    => json_encode( $data ),
            'timeout' => 15,
        ) ) : wp_remote_post( $notification_service_url, array(
            'method'  => 'POST',
            'headers' => ( function_exists( 'wi_node_realtime_json_headers' ) ? wi_node_realtime_json_headers() : array(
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
            wp_send_json_success( $wi_cta_payload );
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
    // Identity (2026-11-03): same rule as everywhere else, one resolver, write scoped to the row.
    // The lead id in the request is the participant's own hash, never a bare number.
    $wi_track_row = ( function_exists( 'wi_lead_own_row_from_request_lid' ) ? wi_lead_own_row_from_request_lid( $lead, $table_db_name, true ) : null );
    if ( is_object( $wi_track_row ) ) {
        // app_id nur setzen, wenn die Zeile eines hat: aus NULL wird sonst eine 0, und
        // WHERE app_id = 0 trifft nie eine Zeile. Die Zeile ist ueber die Kennung schon aufgeloest.
        $wi_track_where = array(
            'ID' => (int) $wi_track_row->ID,
        );
        $wi_track_format = array('%d');
        if ( isset( $wi_track_row->app_id ) && null !== $wi_track_row->app_id && '' !== $wi_track_row->app_id ) {
            $wi_track_where['app_id'] = (int) $wi_track_row->app_id;
            $wi_track_format[] = '%d';
        }
        $wpdb->update(
            $table_db_name,
            array(
                'trk2' => 'Yes',
            ),
            $wi_track_where,
            array('%s'),
            $wi_track_format
        );
        // Der Kauf wird nur gemeldet, wenn die Zeile wirklich aufgeloest wurde. Sonst meldet ein
        // Webhook einen Kauf, den es nicht gibt.
        do_action( 'webinarignition_lead_purchased', $lead, $ID );
    }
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
    $wi_raw = ( isset( $_POST['id'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_POST['id'] ) ) ) : '' );
    $PHONE = ( isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['phone'] ) ) : '' );
    // intl-tel-input v29 (2026-09-07): E.164 fallback for the SMS opt-in (see wi-lead-insert.php).
    if ( function_exists( 'wi_normalize_phone_e164' ) ) {
        $PHONE = wi_normalize_phone_e164( $PHONE );
    }
    // Identity (Patchstack 35263 follow-up, 2026-11-03): the request value used to be cast to
    // int and used as the primary key of the UPDATE, with no app_id and no ownership check, so
    // any visitor could overwrite any lead's phone number. The shared resolver decides once what
    // the value is, and the write is scoped to that row.
    $lead = ( function_exists( 'wi_lead_own_row_from_request_lid' ) ? wi_lead_own_row_from_request_lid( $wi_raw, $table_db_name, true ) : null );
    if ( empty( $lead ) ) {
        // Antwort ohne 404: das Frontend haengt am Erfolgs-Handler und zeigt den Telefon-Block
        // sonst gar nicht. Gespeichert wird in diesem Fall nichts.
        wp_send_json_error( array(
            'message' => 'lead not found',
        ), 200 );
    }
    // Set Phone Number
    $wi_where = array(
        'ID' => (int) $lead->ID,
    );
    if ( isset( $lead->app_id ) && null !== $lead->app_id && '' !== $lead->app_id ) {
        $wi_where['app_id'] = (int) $lead->app_id;
    }
    $wpdb->update( $table_db_name, array(
        'phone' => $PHONE,
    ), $wi_where );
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
    $wi_raw = ( isset( $_POST['id'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_POST['id'] ) ) ) : '' );
    $PHONE = ( isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['phone'] ) ) : '' );
    // intl-tel-input v29 (2026-09-07): E.164 fallback for the SMS opt-in (see wi-lead-insert.php).
    if ( function_exists( 'wi_normalize_phone_e164' ) ) {
        $PHONE = wi_normalize_phone_e164( $PHONE );
    }
    // Identity (Patchstack 35263 follow-up, 2026-11-03): the request value used to be cast to
    // int and used as the primary key of the UPDATE, with no app_id and no ownership check, so
    // any visitor could overwrite any lead's phone number. The shared resolver decides once what
    // the value is, and the write is scoped to that row.
    $lead = ( function_exists( 'wi_lead_own_row_from_request_lid' ) ? wi_lead_own_row_from_request_lid( $wi_raw, $table_db_name, true ) : null );
    if ( empty( $lead ) ) {
        // Antwort ohne 404: das Frontend haengt am Erfolgs-Handler und zeigt den Telefon-Block
        // sonst gar nicht. Gespeichert wird in diesem Fall nichts.
        wp_send_json_error( array(
            'message' => 'lead not found',
        ), 200 );
    }
    // Set Phone Number
    $wi_where = array(
        'ID' => (int) $lead->ID,
    );
    if ( isset( $lead->app_id ) && null !== $lead->app_id && '' !== $lead->app_id ) {
        $wi_where['app_id'] = (int) $lead->app_id;
    }
    $wpdb->update( $table_db_name, array(
        'phone' => $PHONE,
    ), $wi_where );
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

function webinarignition_live_lead_import(  $import_data, $arfield_data = array(), $send_mail = true  ) {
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
    if ( function_exists( 'wi_mail_email_domain_check' ) ) {
        $wi_import_domain = wi_mail_email_domain_check( $post_input['email'] );
        if ( is_array( $wi_import_domain ) && empty( $wi_import_domain['valid'] ) ) {
            $wi_stats = ( function_exists( 'wi_csv_import_active_stats' ) ? wi_csv_import_active_stats() : null );
            if ( is_array( $wi_stats ) ) {
                $wi_block_reason = ( isset( $wi_import_domain['reason'] ) ? (string) $wi_import_domain['reason'] : 'invalid_domain' );
                wi_csv_import_stats_append_blocked( $wi_stats, $post_input['email'], $wi_block_reason );
            }
            return 'blocked_email';
        }
    }
    $post_input['phone'] = $import_data['optPhone'] ?? (( isset( $import_data[$opt_phone_key] ) ? $import_data[$opt_phone_key] : '' ));
    $post_input['gdpr_data'] = null;
    $post_input['ip'] = null;
    $post_input['timezone'] = ( !empty( $import_data['webinar_timezone'] ) && $import_data['webinar_timezone'] != '' ? $import_data['webinar_timezone'] : (( isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : '' )) );
    $post_input['gdpr_data'] = null;
    $post_input['ip'] = null;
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
        WebinarignitionManager::webinarignition_load_participant_textdomain( $applang );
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
        $lead = null;
    }
    if ( $lead ) {
        wp_send_json( $lead->ID );
    }
    $data = array(
        'app_id'              => intval( $post_input['id'] ),
        'name'                => $lead_name,
        'email'               => $post_input['email'],
        'phone'               => $post_input['phone'],
        'trk1'                => 'import',
        'trk3'                => $post_input['ip'],
        'lead_browser_and_os' => '',
        'event'               => 'No',
        'replay'              => 'No',
        'created'             => $post_input['created_date'],
        'lead_status'         => $post_input['attended'],
        'gdpr_data'           => $post_input['gdpr_data'],
    );
    if ( !empty( $post_input['timezone'] ) && function_exists( 'wi_leads_live_has_timezone_column' ) && wi_leads_live_has_timezone_column() ) {
        $data['lead_timezone'] = wi_console_lead_normalize_tz( (string) $post_input['timezone'] );
    }
    $wi_import_insert = wi_insert_live_lead( array(
        'webinar_id' => $post_input['id'],
        'email'      => $post_input['email'],
        'row'        => $data,
    ) );
    if ( empty( $wi_import_insert['success'] ) ) {
        return 'insert_failed';
    }
    $out = (int) $wi_import_insert['lead_id'];
    $hash_ID = $wi_import_insert['hash_ID'];
    // Host-trusted import: mark confirmed so other mail flows treat the lead as registered.
    update_option( 'webinarignition_lead_confirmed_' . $out, true );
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
    $wi_import_send_signup = true;
    if ( !$send_mail ) {
        // Der Host hat "Send confirmation email" im Datei-Reiter abgewählt: keine Mail und
        // auch kein Eintrag unter "Signup email skipped" (das wäre hier eine falsche Warnung).
        $wi_import_send_signup = false;
    } elseif ( function_exists( 'wi_mail_should_send_to_lead' ) ) {
        $wi_import_lead_row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_db_name} WHERE ID = %d", $out ) );
        $wi_import_send_signup = wi_mail_should_send_to_lead( $wi_import_lead_row );
        if ( !$wi_import_send_signup ) {
            $wi_stats = ( function_exists( 'wi_csv_import_active_stats' ) ? wi_csv_import_active_stats() : null );
            if ( is_array( $wi_stats ) ) {
                $wi_skip_reason = ( function_exists( 'wi_csv_import_mail_skip_reason_from_lead' ) ? wi_csv_import_mail_skip_reason_from_lead( $wi_import_lead_row ) : 'mail_blocked' );
                wi_csv_import_stats_append_mail_skipped( $wi_stats, $post_input['email'], $wi_skip_reason );
            }
        }
    }
    if ( $wi_import_send_signup && function_exists( 'wi_lead_mail_send_live_signup' ) ) {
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

if ( !function_exists( 'wi_csv_import_empty_stats' ) ) {
    /**
     * @return array<string,mixed>
     */
    function wi_csv_import_empty_stats() {
        return array(
            'total_rows'            => 0,
            'imported'              => 0,
            'skipped_duplicate'     => 0,
            'skipped_empty_email'   => 0,
            'skipped_malformed'     => 0,
            'blocked_email'         => 0,
            'blocked_list'          => array(),
            'imported_mail_skipped' => 0,
            'mail_skipped_list'     => array(),
        );
    }

}
if ( !function_exists( 'wi_csv_import_reason_label' ) ) {
    /**
     * @param string $reason Machine reason key.
     * @return string
     */
    function wi_csv_import_reason_label(  $reason  ) {
        $labels = array(
            'invalid_format'    => __( 'Invalid email format', 'webinar-ignition' ),
            'invalid_domain'    => __( 'Domain has no mail server', 'webinar-ignition' ),
            'disposable_domain' => __( 'Disposable or blocked domain', 'webinar-ignition' ),
            'email_bounced'     => __( 'Previously bounced', 'webinar-ignition' ),
            'blocked_domain'    => __( 'Blocked recipient domain', 'webinar-ignition' ),
            'mail_blocked'      => __( 'Mail delivery blocked', 'webinar-ignition' ),
        );
        $reason = sanitize_key( (string) $reason );
        return ( isset( $labels[$reason] ) ? $labels[$reason] : __( 'Blocked', 'webinar-ignition' ) );
    }

}
if ( !function_exists( 'wi_csv_import_active_stats' ) ) {
    /**
     * @return array<string,mixed>|null
     */
    function wi_csv_import_active_stats() {
        global $wi_csv_bulk_import_active, $wi_csv_import_stats;
        if ( empty( $wi_csv_bulk_import_active ) || !is_array( $wi_csv_import_stats ) ) {
            return null;
        }
        return $wi_csv_import_stats;
    }

}
if ( !function_exists( 'wi_csv_import_stats_append_blocked' ) ) {
    /**
     * @param array<string,mixed> $stats  Stats array (by reference).
     * @param string              $email  Email address.
     * @param string              $reason Reason key.
     */
    function wi_csv_import_stats_append_blocked(  &$stats, $email, $reason  ) {
        $stats['blocked_email'] = ( isset( $stats['blocked_email'] ) ? (int) $stats['blocked_email'] + 1 : 1 );
        if ( !isset( $stats['blocked_list'] ) || !is_array( $stats['blocked_list'] ) ) {
            $stats['blocked_list'] = array();
        }
        if ( count( $stats['blocked_list'] ) >= 50 ) {
            $stats['blocked_list_truncated'] = true;
            return;
        }
        $stats['blocked_list'][] = array(
            'email'        => sanitize_email( (string) $email ),
            'reason'       => sanitize_key( (string) $reason ),
            'reason_label' => wi_csv_import_reason_label( $reason ),
        );
    }

}
if ( !function_exists( 'wi_csv_import_stats_append_mail_skipped' ) ) {
    /**
     * @param array<string,mixed> $stats  Stats array (by reference).
     * @param string              $email  Email address.
     * @param string              $reason Reason key.
     */
    function wi_csv_import_stats_append_mail_skipped(  &$stats, $email, $reason  ) {
        $stats['imported_mail_skipped'] = ( isset( $stats['imported_mail_skipped'] ) ? (int) $stats['imported_mail_skipped'] + 1 : 1 );
        if ( !isset( $stats['mail_skipped_list'] ) || !is_array( $stats['mail_skipped_list'] ) ) {
            $stats['mail_skipped_list'] = array();
        }
        if ( count( $stats['mail_skipped_list'] ) >= 50 ) {
            $stats['mail_skipped_list_truncated'] = true;
            return;
        }
        $stats['mail_skipped_list'][] = array(
            'email'        => sanitize_email( (string) $email ),
            'reason'       => sanitize_key( (string) $reason ),
            'reason_label' => wi_csv_import_reason_label( $reason ),
        );
    }

}
if ( !function_exists( 'wi_csv_import_mail_skip_reason_from_lead' ) ) {
    /**
     * @param object|null $row Lead row.
     * @return string
     */
    function wi_csv_import_mail_skip_reason_from_lead(  $row  ) {
        if ( !is_object( $row ) ) {
            return 'mail_blocked';
        }
        if ( isset( $row->email_bounced ) && (int) $row->email_bounced === 1 ) {
            return 'email_bounced';
        }
        if ( !empty( $row->email ) && function_exists( 'wi_mail_is_blocked_recipient_domain' ) && wi_mail_is_blocked_recipient_domain( (string) $row->email ) ) {
            return 'blocked_domain';
        }
        return 'mail_blocked';
    }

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

/**
 * #A2137: which timezone does a webinar language suggest?
 *
 * Deliberately coarse and deliberately silent for ambiguous languages. English and Spanish
 * webinars have audiences on several continents, so recommending one timezone for them would be
 * confident nonsense — they return '' and the importer then only asks the neutral question.
 *
 * @param string $lang Webinar language, e.g. de_DE.
 * @return string IANA timezone, or '' when no honest recommendation is possible.
 */
function wi_csv_import_expected_timezone_for_language(  $lang  ) {
    $lang = strtolower( str_replace( '-', '_', (string) $lang ) );
    if ( '' === $lang ) {
        return '';
    }
    $map = array(
        'de' => 'Europe/Berlin',
        'nl' => 'Europe/Amsterdam',
        'fr' => 'Europe/Paris',
        'it' => 'Europe/Rome',
        'pl' => 'Europe/Warsaw',
        'cs' => 'Europe/Prague',
        'da' => 'Europe/Copenhagen',
        'sv' => 'Europe/Stockholm',
        'nb' => 'Europe/Oslo',
        'no' => 'Europe/Oslo',
        'fi' => 'Europe/Helsinki',
        'hu' => 'Europe/Budapest',
        'ro' => 'Europe/Bucharest',
        'el' => 'Europe/Athens',
        'tr' => 'Europe/Istanbul',
        'ru' => 'Europe/Moscow',
        'ja' => 'Asia/Tokyo',
        'ko' => 'Asia/Seoul',
    );
    foreach ( $map as $prefix => $tz ) {
        if ( 0 === strpos( $lang, $prefix ) ) {
            return $tz;
        }
    }
    return '';
}

/**
 * #A2137: how far apart are two timezones, in hours?
 *
 * @param string $tz_a IANA timezone.
 * @param string $tz_b IANA timezone.
 * @return float Absolute difference in hours, 0.0 when either side is unusable.
 */
function wi_csv_import_timezone_offset_hours(  $tz_a, $tz_b  ) {
    if ( '' === (string) $tz_a || '' === (string) $tz_b ) {
        return 0.0;
    }
    try {
        $when = new DateTime('now', new DateTimeZone('UTC'));
        $a = new DateTimeZone($tz_a);
        $b = new DateTimeZone($tz_b);
        return abs( $a->getOffset( $when ) - $b->getOffset( $when ) ) / 3600;
    } catch ( Exception $e ) {
        return 0.0;
    }
}

/**
 * #A2137: read the uploaded file and decide whether the host needs to be asked about timezones.
 *
 * The decision comes from the file itself, not from a setting: is there a timezone column at all,
 * is it actually filled, and does the timezone these rows would inherit contradict the language
 * the webinar is held in. Without this a host in Panama silently gives a German audience Panama
 * times in every reminder mail.
 *
 * @param object $webinar_data Campaign.
 * @param array  $headers      CSV header cells.
 * @param array  $rows         Sample of data rows (already parsed).
 * @return array Advice payload; 'needed' false when there is nothing worth saying.
 */
function wi_csv_import_timezone_advice(  $webinar_data, $headers, $rows  ) {
    $advice = array(
        'needed'       => false,
        'reason'       => '',
        'column'       => '',
        'rows_checked' => 0,
        'rows_missing' => 0,
        'fallback'     => '',
        'recommended'  => '',
        'webinar_tz'   => '',
        'language'     => '',
        'offset_hours' => 0,
    );
    if ( !is_object( $webinar_data ) ) {
        return $advice;
    }
    $webinar_tz = ( isset( $webinar_data->webinar_timezone ) ? (string) $webinar_data->webinar_timezone : '' );
    $language = ( isset( $webinar_data->webinar_lang ) ? (string) $webinar_data->webinar_lang : '' );
    $advice['fallback'] = $webinar_tz;
    $advice['webinar_tz'] = $webinar_tz;
    $advice['language'] = $language;
    // Which column, if any, carries a timezone?
    $tz_index = -1;
    foreach ( $headers as $i => $header ) {
        $needle = strtolower( trim( (string) $header ) );
        $needle = str_replace( array(' ', '-'), '_', $needle );
        if ( in_array( $needle, array(
            'webinar_timezone',
            'timezone',
            'time_zone',
            'zeitzone',
            'tz',
            'lead_timezone'
        ), true ) ) {
            $tz_index = (int) $i;
            $advice['column'] = (string) $header;
            break;
        }
    }
    $checked = 0;
    $missing = 0;
    foreach ( $rows as $row ) {
        if ( !is_array( $row ) ) {
            continue;
        }
        $checked++;
        if ( $tz_index < 0 || !isset( $row[$tz_index] ) || '' === trim( (string) $row[$tz_index] ) ) {
            $missing++;
        }
    }
    $advice['rows_checked'] = $checked;
    $advice['rows_missing'] = $missing;
    if ( 0 === $checked || 0 === $missing ) {
        return $advice;
        // Every row brings its own timezone — nothing to ask.
    }
    if ( $tz_index < 0 ) {
        $advice['reason'] = 'missing_column';
    } elseif ( $missing >= (int) ceil( $checked / 2 ) ) {
        $advice['reason'] = 'mostly_empty';
    } else {
        $advice['reason'] = 'some_empty';
    }
    $expected = wi_csv_import_expected_timezone_for_language( $language );
    if ( '' !== $expected && '' !== $webinar_tz && $expected !== $webinar_tz ) {
        $offset = wi_csv_import_timezone_offset_hours( $expected, $webinar_tz );
        $same_region = 0 === strcasecmp( strtok( $expected, '/' ), strtok( $webinar_tz, '/' ) );
        if ( !$same_region || $offset > 3 ) {
            $advice['reason'] = 'language_mismatch';
            $advice['recommended'] = $expected;
            $advice['offset_hours'] = $offset;
        }
    }
    $advice['needed'] = true;
    return $advice;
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
        // #A2136: three preview rows instead of one — a single row hides whether a column is
        // consistently filled, which is exactly what the host needs to see before mapping.
        $preview_rows = array();
        for ($wi_i = 1; $wi_i <= 3; $wi_i++) {
            if ( isset( $lines[$wi_i] ) && '' !== trim( (string) $lines[$wi_i] ) ) {
                $preview_rows[] = webinarignition_reh_wi_trim_csv_row( str_getcsv( $lines[$wi_i] ) );
            }
        }
        // #A2137: sample up to 200 rows so the timezone question is answered from the real file
        // without reading a huge import into memory twice.
        $wi_sample = array();
        $wi_max = min( count( $lines ), 201 );
        for ($wi_i = 1; $wi_i < $wi_max; $wi_i++) {
            if ( isset( $lines[$wi_i] ) && '' !== trim( (string) $lines[$wi_i] ) ) {
                $wi_sample[] = webinarignition_reh_wi_trim_csv_row( str_getcsv( $lines[$wi_i] ) );
            }
        }
        wp_send_json_success( [
            'headers'      => $headers,
            'file'         => $target_path,
            'preview_row'  => $preview_row,
            'preview_rows' => $preview_rows,
            'tz_advice'    => wi_csv_import_timezone_advice( $preview_webinar_data, $headers, $wi_sample ),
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
        global $wi_csv_bulk_import_active, $wi_csv_import_stats;
        // #A2137: validated against the IANA list — never write a raw posted string into a lead.
        $wi_import_fallback_tz = sanitize_text_field( wp_unslash( $_POST['fallback_timezone'] ?? '' ) );
        if ( '' !== $wi_import_fallback_tz && !in_array( $wi_import_fallback_tz, timezone_identifiers_list(), true ) ) {
            $wi_import_fallback_tz = '';
        }
        $wi_csv_bulk_import_active = true;
        $import_stats = ( function_exists( 'wi_csv_import_empty_stats' ) ? wi_csv_import_empty_stats() : array(
            'imported'            => 0,
            'skipped_duplicate'   => 0,
            'skipped_empty_email' => 0,
            'skipped_malformed'   => 0,
        ) );
        $wi_csv_import_stats =& $import_stats;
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
            $import_stats['total_rows'] = ( isset( $import_stats['total_rows'] ) ? (int) $import_stats['total_rows'] + 1 : 1 );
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
            // #A2137: the host answered the timezone question in the mapping step — use that for
            // rows that bring none of their own, instead of silently inheriting the campaign's
            // timezone (which is how a Panama host gave a German audience Panama reminder times).
            if ( '' !== $wi_import_fallback_tz && '' === trim( (string) ($filtered_row['webinar_timezone'] ?? '') ) ) {
                $filtered_row['webinar_timezone'] = $wi_import_fallback_tz;
            }
            $filtered_row['app_id'] = $app_id;
            // Add app_id to filtered_row
            // Bestätigungsmail: der Reiter "CSV-Datei" hat ein eigenes Häkchen. Fehlt das Feld
            // (alter Client, Kernel-Aufruf), bleibt es beim bisherigen Verhalten und es wird gemailt.
            $wi_file_send_mail = ( array_key_exists( 'send_mail', $_POST ) ? !empty( sanitize_text_field( wp_unslash( $_POST['send_mail'] ) ) ) : true );
            $import_result = webinarignition_live_lead_import( $filtered_row, $all_row, $wi_file_send_mail );
            if ( 'duplicate' === $import_result ) {
                $import_stats['skipped_duplicate']++;
            } elseif ( 'skipped_empty' === $import_result ) {
                $import_stats['skipped_empty_email']++;
            } elseif ( 'blocked_email' === $import_result ) {
                // blocked_email count recorded in wi_csv_import_stats_append_blocked().
            } elseif ( is_numeric( $import_result ) && (int) $import_result > 0 ) {
                $import_stats['imported']++;
            }
        }
        $wi_csv_bulk_import_active = false;
        unset($wi_csv_import_stats);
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
    $app_id = (int) sanitize_text_field( $post_input['id'] );
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $app_id );
    if ( !webinarignition_reh_wi_current_user_can_import_csv( ( is_object( $webinar_data ) ? $webinar_data : null ) ) ) {
        wp_send_json_error( array(
            'message' => 'Insufficient permissions',
        ), 403 );
        exit;
    }
    // Zeitzone und Bestätigungsmail kommen aus dem CSV-Bereich der Konsole. send_mail wird nur
    // gesetzt, wenn das Feld mitkommt: ein alter (zwischengespeicherter) Client schickt es nicht
    // und behält damit das bisherige Verhalten (Mail an).
    $wi_import_opts = array(
        'timezone' => ( isset( $_POST['timezone'] ) ? sanitize_text_field( wp_unslash( $_POST['timezone'] ) ) : '' ),
    );
    if ( array_key_exists( 'send_mail', $_POST ) ) {
        $wi_import_opts['send_mail'] = !empty( $_POST['send_mail'] );
    }
    $import_stats = webinarignition_import_csv_leads_core( $app_id, $post_input['csv'], $wi_import_opts );
    wp_send_json_success( $import_stats );
}

/**
 * Import registrants from a CSV string into a campaign's lead table (dedupe, re-notify-safe).
 *
 * Shared by the wp-admin CSV import (webinarignition_import_csv_leads_callback) and the capability
 * kernel tool wi_import_leads_csv. The logic is byte-for-byte the old inline block.
 *
 * @param int    $app_id     Campaign id.
 * @param string $csv_string Raw CSV text.
 * @param array  $opts       Optional: 'timezone' (IANA id for every imported row, empty = the
 *                           campaign's event timezone; an invalid value falls back to it) and
 *                           'send_mail' (false sends no sign-up email; default true, so callers
 *                           without $opts keep mailing).
 * @return array<int,mixed> Import stats (imported / skipped / total_rows, ...).
 */
function webinarignition_import_csv_leads_core(  $app_id, $csv_string, $opts = array()  ) {
    global $wpdb;
    $app_id = (int) sanitize_text_field( $app_id );
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $app_id );
    $opts = ( is_array( $opts ) ? $opts : array() );
    // Zeitzone für alle importierten Zeilen: leer heißt Ereignis-Zeitzone der Kampagne,
    // ein ungültiger Wert fällt ebenfalls darauf zurück (der Import soll nicht scheitern).
    // Geprüft wird mit derselben Funktion wie in der Konsole (wi_console_lead_normalize_tz).
    $wi_import_tz_raw = ( isset( $opts['timezone'] ) ? trim( (string) $opts['timezone'] ) : '' );
    $wi_import_tz = wi_console_lead_normalize_tz( $wi_import_tz_raw );
    if ( '' === $wi_import_tz ) {
        $wi_import_event_tz = '';
        if ( class_exists( 'WiEventSchedule' ) ) {
            $wi_import_event_tz = WiEventSchedule::normalize_tz( WiEventSchedule::webinar_display_tz( $webinar_data )->getName() );
        } elseif ( isset( $webinar_data->webinar_timezone ) ) {
            $wi_import_event_tz = trim( (string) $webinar_data->webinar_timezone );
        }
        $wi_import_tz = wi_console_lead_normalize_tz( $wi_import_event_tz );
        if ( '' === $wi_import_tz ) {
            $wi_import_tz = 'UTC';
        }
    }
    // Standard TRUE: Kernel-Aufruf und alte Aufrufer ohne $opts mailen wie bisher.
    $wi_import_send_mail = ( array_key_exists( 'send_mail', $opts ) ? (bool) $opts['send_mail'] : true );
    $wi_import_has_tz_column = function_exists( 'wi_leads_live_has_timezone_column' ) && wi_leads_live_has_timezone_column();
    $time_format = $webinar_data->time_format;
    $date_format = ( !empty( $webinar_data->date_format ) ? $webinar_data->date_format : 'l, F j, Y' );
    // Normalize line endings
    $csv_string = str_replace( array("\r\n", "\r"), "\n", $csv_string );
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
    global $wi_csv_bulk_import_active, $wi_csv_import_stats;
    $wi_csv_bulk_import_active = true;
    $import_stats = ( function_exists( 'wi_csv_import_empty_stats' ) ? wi_csv_import_empty_stats() : array(
        'imported' => 0,
    ) );
    $wi_csv_import_stats =& $import_stats;
    // Der Host hat "Send confirmation email" abgewählt: kein Eintrag unter "Signup email skipped",
    // sondern ein eigener Hinweis im Report (Schlüssel nur setzen, wenn er zutrifft).
    if ( !$wi_import_send_mail ) {
        $import_stats['mail_disabled'] = true;
    }
    foreach ( $leads as $key => $lead ) {
        $name = ( isset( $lead[0] ) ? trim( $lead[0] ) : '' );
        $email = ( isset( $lead[1] ) ? trim( $lead[1] ) : '' );
        ( isset( $lead[2] ) ? $phone = trim( $lead[2] ) : ($phone = '') );
        // Vierte Spalte: Zeitzone DIESER Zeile. Ist sie gefüllt und gültig, gewinnt sie gegen
        // die Zeitzone des ganzen Imports ($opts['timezone']); sonst bleibt es wie bisher.
        $wi_row_tz = '';
        if ( isset( $lead[3] ) && '' !== trim( (string) $lead[3] ) ) {
            $wi_row_tz = wi_console_lead_normalize_tz( trim( (string) $lead[3] ) );
        }
        $wi_lead_tz = ( '' !== $wi_row_tz ? $wi_row_tz : $wi_import_tz );
        if ( 'email' === strtolower( $email ) ) {
            continue;
        }
        $import_stats['total_rows'] = ( isset( $import_stats['total_rows'] ) ? (int) $import_stats['total_rows'] + 1 : 1 );
        if ( '' === $email || !is_email( $email ) ) {
            $import_stats['skipped_empty_email'] = ( isset( $import_stats['skipped_empty_email'] ) ? (int) $import_stats['skipped_empty_email'] + 1 : 1 );
            continue;
        }
        if ( function_exists( 'wi_mail_email_domain_check' ) ) {
            $wi_import_domain_check = wi_mail_email_domain_check( $email );
            if ( is_array( $wi_import_domain_check ) && empty( $wi_import_domain_check['valid'] ) ) {
                $wi_block_reason = ( isset( $wi_import_domain_check['reason'] ) ? (string) $wi_import_domain_check['reason'] : 'invalid_domain' );
                wi_csv_import_stats_append_blocked( $import_stats, $email, $wi_block_reason );
                continue;
            }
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
        if ( $wi_import_has_tz_column ) {
            $wpdb->query( $wpdb->prepare(
                "INSERT INTO {$table_db_name}\n\t\t\t\t(app_id, name, email, phone, trk1, trk3, event, replay, created, lead_timezone)\n\t\t\t\tVALUES (%d, %s, %s, %s, %s, %s, %s, %s, %s, %s)",
                intval( $app_id ),
                sanitize_text_field( $name ),
                sanitize_email( $email ),
                sanitize_text_field( $phone ),
                'import',
                '-',
                'No',
                'No',
                gmdate( 'F j, Y' ),
                $wi_lead_tz
            ) );
        } else {
            $wpdb->query( $wpdb->prepare(
                "INSERT INTO {$table_db_name}\n\t\t\t\t(app_id, name, email, phone, trk1, trk3, event, replay, created)\n\t\t\t\tVALUES (%d, %s, %s, %s, %s, %s, %s, %s, %s)",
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
        }
        $new_lead_id = $wpdb->insert_id;
        $hash_ID = wi_lead_new_hash_id();
        // Host-trusted CSV/console import: mark confirmed so renotify and mail flows include the lead.
        update_option( 'webinarignition_lead_confirmed_' . $new_lead_id, true );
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
        $wi_import_send_signup = true;
        if ( !$wi_import_send_mail ) {
            // Der Host hat "Send confirmation email" nicht angehakt: keine Mail, auch keine
            // Einträge unter "Signup email skipped" (das wäre hier eine falsche Warnung).
            $wi_import_send_signup = false;
        } elseif ( function_exists( 'wi_mail_should_send_to_lead' ) ) {
            $wi_import_lead_row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_db_name} WHERE ID = %d", $new_lead_id ) );
            $wi_import_send_signup = wi_mail_should_send_to_lead( $wi_import_lead_row );
            if ( !$wi_import_send_signup ) {
                $wi_skip_reason = ( function_exists( 'wi_csv_import_mail_skip_reason_from_lead' ) ? wi_csv_import_mail_skip_reason_from_lead( $wi_import_lead_row ) : 'mail_blocked' );
                wi_csv_import_stats_append_mail_skipped( $import_stats, $email, $wi_skip_reason );
            }
        }
        if ( $wi_import_send_signup && function_exists( 'wi_lead_mail_send_live_signup' ) ) {
            wi_lead_mail_send_live_signup( $new_lead_id, $app_id );
        }
        $import_stats['imported'] = ( isset( $import_stats['imported'] ) ? (int) $import_stats['imported'] + 1 : 1 );
    }
    //end foreach
    $wi_csv_bulk_import_active = false;
    unset($wi_csv_import_stats);
    return $import_stats;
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
        // #salutation (2026-09-30): {SALUTATION_CODE} is NOT the free text above — it is the
        // TRANSLATED value the checkout really accepts (the form's own codes M/F — see
        // inc/wi-checkout-salutation.php), and it stays EMPTY
        // whenever the free text cannot be translated by itself ("Herr Dr.", "Divers", ……).
        // Nothing is guessed here: the rules and the language table live in
        // inc/wi-checkout-salutation.php (always loaded — this runs on an anonymous
        // participant request, where the agent stack is not loaded), and a value the host
        // decided on for THIS campaign replaces nothing but the doubt — he is asked in the
        // console instead (wi_cta_link_prefill_plan()), never left with a silent omission.
        $salutation_code = '';
        if ( '' !== $salutation && function_exists( 'wi_checkout_salutation_value' ) ) {
            // The host's stored answer is read ONLY when there really is something to translate:
            // most registrations leave this free-text field empty, and then no option is touched.
            $wi_salutation_id = ( isset( $webinar_data->id ) && $webinar_data->id ? (int) $webinar_data->id : 0 );
            $wi_salutation_choice = ( $wi_salutation_id > 0 && function_exists( 'wi_checkout_salutation_choice_get' ) ? wi_checkout_salutation_choice_get( $wi_salutation_id ) : '' );
            $salutation_code = wi_checkout_salutation_value( $salutation, ( isset( $webinar_data->webinar_lang ) ? (string) $webinar_data->webinar_lang : '' ), $wi_salutation_choice );
        }
        $webinar_url = ( class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' ) : '' );
        $lead_hash = ( is_object( $lead ) && !empty( $lead->hash_ID ) ? sanitize_text_field( (string) $lead->hash_ID ) : '' );
        $wi_host_preview_ctx = is_object( $wi_host_preview_identity ) || is_object( $lead ) && !empty( $lead->wi_host_preview );
        // ---------------------------------------------------------------------------------------
        // Der WordPress-User als Lueckenfueller (Tobias 2026-09-30).
        //
        // "Pruefe, dass Namen und E-Mail-Adresse und die Daten, die wir bei der Registrierung haben
        // UND die wir auch bei dem derzeitigen WordPress-User haben, mit uebergeben werden an das
        // iFrame." Ist der Teilnehmer im selben Browser angemeldet, kennen wir seinen Namen und
        // seine Adresse — die sollen mit, damit die Kasse so schnell wie moeglich abgeschickt wird.
        //
        // Die Reihenfolge ist Absicht und die Bedingung ist streng:
        //   - Die REGISTRIERUNG gewinnt IMMER. Hier wird ausschliesslich gefuellt, was leer ist.
        //   - Uebernommen wird nur, wenn der angemeldete User dieselbe Person sein KANN: hat der
        //     Lead eine E-Mail und lautet sie anders als die des Users, ist es ein anderer Mensch
        //     (typisch: der Host sitzt im eigenen Browser) — dann wird NICHTS genommen. Lieber ein
        //     leeres Feld als ein falsches.
        //   - Die Host-Vorschau ist ausgenommen ($wi_host_preview_ctx): dort IST der WordPress-User
        //     der Host, und dieser Weg ist oben bereits eigens geregelt.
        // ---------------------------------------------------------------------------------------
        if ( !$wi_host_preview_ctx && function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
            $wi_wp_user = wp_get_current_user();
            if ( $wi_wp_user && !empty( $wi_wp_user->ID ) ) {
                $wi_wp_email = ( !empty( $wi_wp_user->user_email ) && is_email( $wi_wp_user->user_email ) ? sanitize_email( (string) $wi_wp_user->user_email ) : '' );
                $wi_same_person = '' === $lead_email || '' !== $wi_wp_email && 0 === strcasecmp( $wi_wp_email, $lead_email );
                if ( $wi_same_person ) {
                    $wi_wp_first = ( isset( $wi_wp_user->first_name ) ? trim( sanitize_text_field( (string) $wi_wp_user->first_name ) ) : '' );
                    $wi_wp_last = ( isset( $wi_wp_user->last_name ) ? trim( sanitize_text_field( (string) $wi_wp_user->last_name ) ) : '' );
                    if ( '' === $wi_wp_first && '' === $wi_wp_last && function_exists( 'wi_get_wp_user_public_display_name' ) ) {
                        $wi_wp_display = trim( (string) wi_get_wp_user_public_display_name( (int) $wi_wp_user->ID, '' ) );
                        if ( '' !== $wi_wp_display ) {
                            $wi_wp_parts = preg_split( '/\\s+/', $wi_wp_display, 2 );
                            $wi_wp_first = ( isset( $wi_wp_parts[0] ) ? $wi_wp_parts[0] : '' );
                            $wi_wp_last = ( isset( $wi_wp_parts[1] ) ? $wi_wp_parts[1] : '' );
                        }
                    }
                    if ( '' === $lead_email && '' !== $wi_wp_email ) {
                        $lead_email = $wi_wp_email;
                    }
                    if ( '' === $first_name && '' !== $wi_wp_first ) {
                        $first_name = $wi_wp_first;
                    }
                    if ( '' === $last_name && '' !== $wi_wp_last ) {
                        $last_name = $wi_wp_last;
                    }
                    if ( '' === $lead_name ) {
                        $lead_name = trim( $first_name . ' ' . $last_name );
                    }
                    if ( '' === $full_name ) {
                        $full_name = trim( $first_name . ' ' . $last_name );
                    }
                }
            }
        }
        if ( $wi_host_preview_ctx && !empty( $webinar_url ) ) {
            $webinar_url = add_query_arg( array(
                'live'    => '1',
                'webinar' => '1',
                'lid'     => '11111',
                'preview' => 'true',
            ), $webinar_url );
        } elseif ( !empty( $webinar_url ) && !empty( $lead_hash ) ) {
            if ( function_exists( 'wi_build_room_query_args' ) ) {
                $webinar_url = add_query_arg( wi_build_room_query_args(
                    ( isset( $webinar_data->id ) ? (int) $webinar_data->id : 0 ),
                    'live',
                    $lead_hash,
                    false
                ), $webinar_url );
            } else {
                // WI_LEGACY_ROOM_QUERY: accepted until WI_LEGACY_ROOM_QUERY_UNTIL — delete after.
                $webinar_url = add_query_arg( array(
                    'live'       => '1',
                    'webinar'    => '1',
                    'lid'        => $lead_hash,
                    'watch_type' => 'live',
                ), $webinar_url );
            }
        }
        $replacements = array(
            '{EMAIL}'           => esc_html( $lead_email ),
            '{FULLNAME}'        => esc_html( $full_name ),
            '{FIRSTNAME}'       => esc_html( $first_name ),
            '{LASTNAME}'        => esc_html( $last_name ),
            '{PHONENUM}'        => esc_html( $phone ),
            '{REASON}'          => esc_html( $reason ),
            '{SALUTATION}'      => esc_html( $salutation ),
            '{SALUTATION_CODE}' => esc_html( $salutation_code ),
            '{WEBINARURL}'      => esc_url( $webinar_url ),
            '{WEBINARDESC}'     => esc_html( ( isset( $webinar_data->webinar_desc ) ? wp_strip_all_tags( (string) $webinar_data->webinar_desc ) : '' ) ),
            '{DATE}'            => esc_html( ( isset( $webinar_data->webinar_date ) ? sanitize_text_field( (string) $webinar_data->webinar_date ) : '' ) ),
            '{TITLE}'           => esc_html( ( isset( $webinar_data->webinarURLName2 ) ? sanitize_text_field( (string) $webinar_data->webinarURLName2 ) : '' ) ),
            '{HOST}'            => esc_html( ( isset( $webinar_data->webinar_host ) ? sanitize_text_field( (string) $webinar_data->webinar_host ) : '' ) ),
            '{LEAD_NAME}'       => esc_html( $lead_name ),
            '{NAME}'            => esc_html( $lead_name ),
        );
        // {WI_AT} — one-click checkout token for this lead (Strang A, inc/wi-bridge.php). The
        // value is URL-safe and carries no e-mail address, so it may reach the browser; it is
        // strictly empty when the bridge is not connected or the lead has no hash. strtr then
        // empties the placeholder rather than ever writing a raw token into a CTA URL.
        $wi_at_token = '';
        if ( function_exists( 'wi_bridge_token_build' ) ) {
            $wi_at_token = wi_bridge_token_build( ( isset( $webinar_data->id ) ? (int) $webinar_data->id : 0 ), $lead_hash );
        }
        $replacements['{WI_AT}'] = (string) $wi_at_token;
        for ($i = 1; $i <= 18; $i++) {
            $custom_value = esc_html( webinarignition_cta_placeholder_value( $lead_meta_data, 'optCustom_' . $i, '' ) );
            $replacements['{CUSTOM' . $i . '}'] = $custom_value;
            // Legacy-Alias (Tobias 2026-09-15): the old dropdown emitted '{Custom Field1}'
            // (no space before the digit) while the label read "Custom Field 1". Stored CTAs
            // show that literal token, so both alias forms are replaced with the same value.
            // Pure receive-alias: never offered in the dropdown, never shown to the AI.
            $replacements['{Custom Field' . $i . '}'] = $custom_value;
            $replacements['{Custom Field ' . $i . '}'] = $custom_value;
        }
        return array(
            'replacements' => $replacements,
            'webinar_url'  => $webinar_url,
        );
    }

}
if ( !function_exists( 'wi_cta_drop_empty_url_pairs' ) ) {
    /**
     * Take every placeholder pair that has NO value to fill out of the link — completely.
     *
     * Tobias, 2026-09-30 (hard rule, about the invoice at the payment provider): "Fehlt ein Wert,
     * bleibt das Feld LEER — niemals ein Platzhalter-Wort oder ein Rest ({EMAIL}, EMAIL, TITLE,
     * 0)" and "Prüfe besonders: Wird irgendwo heute ein wörtlicher Platzhalter ODER ein leerer
     * Wert als `x=` ausgeliefert? Zeig das und beseitige es." A `email=` / `first_name=` /
     * `salutation=` without a value is the same rubbish in the buyer's order form as the bare
     * token was: it is a field nobody filled, and it is not one of the vendor's documented
     * shapes ("Pre-fill … falls abgefragt" means *if the field is asked for*).
     *
     * So the pair goes — WITH its separator:
     *
     *   ?email={EMAIL}&first_name={FIRSTNAME}   →   ?first_name={FIRSTNAME}   (or nothing at all)
     *   …/product/581652?quantity=1&email=      →   …/product/581652?quantity=1
     *
     * Both spellings are handled, because the Advanced-iFrame shortcode eats the braces of a
     * {TOKEN} inside its src (measured on campaign 10): `{EMAIL}` and the brace-less `EMAIL`.
     * Only a pair whose VALUE is exactly this token is touched — a parameter the HOST wrote
     * with his own value (`&salutation=Herr`) is never removed.
     *
     * {WI_AT} is deliberately NOT part of this: it is not registration data, and an empty
     * `wi_at=` is the documented "normal checkout, no discount" form for the coupled shop —
     * see wi_cta_wi_at_apply_to_string() and emptyUnfilledWiAtPlaceholders() in the frontend.
     *
     * @param string $content HTML/URL string.
     * @param array  $values  Map token => raw value, e.g. '{EMAIL}' => 'a@b.com' ('' = no value).
     * @return string
     */
    function wi_cta_drop_empty_url_pairs(  $content, $values  ) {
        $content = (string) $content;
        if ( '' === $content || !is_array( $values ) || empty( $values ) ) {
            return $content;
        }
        foreach ( $values as $token => $value ) {
            $token = (string) $token;
            if ( '{WI_AT}' === $token || '' !== trim( (string) $value ) ) {
                continue;
            }
            $inner = trim( $token, '{}' );
            if ( '' === $inner ) {
                continue;
            }
            $quoted = preg_quote( $inner, '/' );
            $shape = '(?:\\{' . $quoted . '\\}|' . $quoted . ')';
            $sep = '(?:&amp;|&#0*38;|&)';
            // Der Parameter-NAME darf prozentkodiert oder mit Klammern geschrieben sein:
            // ThriveCarts Doku-Name `passthrough[customer_email]` steht in der Adresse als
            // `passthrough%5Bcustomer_email%5D` (wi_agent_checkout_build_url() kodiert ihn).
            $name = '[A-Za-z0-9_\\-%\\[\\]]+';
            // 1) '&'-led: the pair goes together with the separator in front of it.
            $content = (string) preg_replace( '/' . $sep . $name . '=' . $shape . '(?=[&"\'<>\\s#]|$)/', '', $content );
            // 2) '?'-led and a second pair behind it: the '?' stays, the next pair takes its place.
            $content = (string) preg_replace( '/\\?' . $name . '=' . $shape . $sep . '/', '?', $content );
            // 3) '?'-led and the only pair: the '?' goes with it — no dangling question mark.
            $content = (string) preg_replace( '/\\?' . $name . '=' . $shape . '(?=[#"\'<>\\s]|$)/', '', $content );
        }
        return $content;
    }

}
if ( !function_exists( 'wi_cta_replace_bare_url_placeholders' ) ) {
    /**
     * Replace bare URL-parameter placeholders (email=EMAIL, phone=PHONENUM, name=FIRSTNAME, …)
     * in a link with the real value, percent-encoded. Only query-string positions (right after
     * ? or &) are touched, so a normal word is never altered. A missing value removes the WHOLE
     * pair (wi_cta_drop_empty_url_pairs()) instead of leaving `param=` or the raw token inside an
     * embedded form (Calendly, checkout, CRM) — a field that is not mentioned is better than a
     * field that reads "PHONENUM" or carries an empty `=`.
     *
     * The parameter NAME may be percent-encoded or bracketed (ThriveCart's documented
     * `passthrough[customer_email]` stands in the address as `passthrough%5Bcustomer_email%5D`).
     * Such a pair is filled HERE as well — and therefore percent-encoded; before, only the later
     * strtr() pass filled it, with the RAW value, which turned a phone `+507…` into a leading
     * space inside the order form.
     *
     * @param string $content HTML/URL string.
     * @param array  $values  Map token => raw value, e.g. '{EMAIL}' => 'a@b.com'.
     * @return string
     */
    function wi_cta_replace_bare_url_placeholders(  $content, $values  ) {
        $content = (string) $content;
        if ( '' === $content || !is_array( $values ) || empty( $values ) ) {
            return $content;
        }
        // #EMPTY (2026-09-30): first the pairs nobody can fill — while the token is still in the
        // link. Afterwards the rest is filled; a pair we just removed is never written as `x=`.
        if ( function_exists( 'wi_cta_drop_empty_url_pairs' ) ) {
            $content = wi_cta_drop_empty_url_pairs( $content, $values );
        }
        $replaced = preg_replace_callback( '/(&amp;|&#0*38;|[?&])([a-zA-Z0-9_\\-%\\[\\]]+)=(\\{)?([A-Z][A-Z0-9_]*)(\\})?/', static function ( $matches ) use($values) {
            $token = '{' . $matches[4] . '}';
            if ( !array_key_exists( $token, $values ) ) {
                return $matches[0];
            }
            $value = rawurlencode( (string) $values[$token] );
            // #salutation (2026-09-30): an EMPTY salutation drops the whole pair instead of
            // going out as `salutation=`. Digistore24's article names the parameter only for
            // a value ("Anrede (Herr, Frau), falls abgefragt") — a bare, valueless pair is
            // not one of its documented shapes and has no business in the buyer's order
            // form. Same honest rule as everywhere in this file: no value → no parameter.
            // #EMPTY (2026-09-30): the general pass above (wi_cta_drop_empty_url_pairs())
            // has already taken every valueless pair out, '?'-led form included, so this
            // branch is the safety net for a caller that hands a value map straight in.
            if ( '' === $value && '?' !== $matches[1] && in_array( $matches[4], array('SALUTATION_CODE'), true ) ) {
                return '';
            }
            return $matches[1] . $matches[2] . '=' . $value;
        }, $content );
        return ( is_string( $replaced ) ? $replaced : $content );
    }

}
if ( !function_exists( 'wi_cta_wi_at_fields' ) ) {
    /**
     * CTA row fields that can carry a `wi_at=` parameter.
     *
     * @return array
     */
    function wi_cta_wi_at_fields() {
        return array(
            'showHTML',
            'response',
            'tab_text',
            'button_url',
            'button_text'
        );
    }

}
if ( !function_exists( 'wi_cta_wi_at_sentinel' ) ) {
    /**
     * Shortcode-proof stand-in for the {WI_AT} token inside CTA HTML.
     *
     * The Advanced iFrame shortcode rewrites its own src attribute and swallows the braces of a
     * {TOKEN} inside it — measured live on campaign 10: the stored
     * [advanced_iframe src="…&amp;wi_at={WI_AT}"] leaves the shortcode as
     * <iframe src="…&#038;wi_at=WI_AT">. The placeholder was gone at that point, so the later
     * replacement pass searched for {WI_AT} and found nothing. An alphanumeric stand-in passes
     * that shortcode unchanged and is handed back as a placeholder afterwards.
     *
     * @return string
     */
    function wi_cta_wi_at_sentinel() {
        return 'wiAtOneClickToken7c4f';
    }

}
if ( !function_exists( 'wi_cta_wi_at_protect' ) ) {
    /**
     * Hide {WI_AT} from the do_shortcode() pass (see wi_cta_wi_at_sentinel()).
     *
     * @param string $content CTA HTML before do_shortcode().
     * @return string
     */
    function wi_cta_wi_at_protect(  $content  ) {
        $content = (string) $content;
        if ( '' === $content || false === strpos( $content, '{WI_AT}' ) ) {
            return $content;
        }
        return str_replace( '{WI_AT}', wi_cta_wi_at_sentinel(), $content );
    }

}
if ( !function_exists( 'wi_cta_wi_at_restore' ) ) {
    /**
     * Undo wi_cta_wi_at_protect() after the shortcode pass and put the bare name back into its
     * placeholder form: a CTA that was stored after the shortcode ate the braces carries
     * "WI_AT" as the parameter VALUE, and that literal name must never be delivered — the
     * placeholder is what the per-lead delivery step can still resolve or empty.
     *
     * @param string $content CTA HTML after do_shortcode().
     * @return string
     */
    function wi_cta_wi_at_restore(  $content  ) {
        $content = (string) $content;
        if ( '' === $content ) {
            return $content;
        }
        $sentinel = wi_cta_wi_at_sentinel();
        if ( false !== strpos( $content, $sentinel ) ) {
            $content = str_replace( $sentinel, '{WI_AT}', $content );
        }
        if ( false !== strpos( $content, 'wi_at=WI_AT' ) ) {
            $content = str_replace( 'wi_at=WI_AT', 'wi_at={WI_AT}', $content );
        }
        return $content;
    }

}
if ( !function_exists( 'wi_cta_wi_at_apply_to_string' ) ) {
    /**
     * Write the one-click checkout token of ONE lead into a CTA string.
     *
     * @param string $content CTA HTML or URL.
     * @param string $token   Token from wi_cta_get_placeholder_replacements() — empty empties the
     *                        parameter instead of leaving a name or a placeholder behind.
     * @return string
     */
    function wi_cta_wi_at_apply_to_string(  $content, $token  ) {
        $content = (string) $content;
        if ( '' === $content || false === strpos( $content, 'wi_at=' ) ) {
            return $content;
        }
        $value = ( '' !== (string) $token ? rawurlencode( (string) $token ) : '' );
        $search = array('wi_at={WI_AT}', 'wi_at=' . wi_cta_wi_at_sentinel(), 'wi_at=WI_AT');
        return str_replace( $search, 'wi_at=' . $value, $content );
    }

}
if ( !function_exists( 'wi_cta_wi_at_map_cta_rows' ) ) {
    /**
     * Run one string callback over every CTA field that carries a `wi_at=` parameter.
     *
     * @param array    $live_ctas CTA rows.
     * @param callable $callback  Receives one string, returns the rewritten string.
     * @return array
     */
    function wi_cta_wi_at_map_cta_rows(  $live_ctas, $callback  ) {
        if ( !is_array( $live_ctas ) || empty( $live_ctas ) || !is_callable( $callback ) ) {
            return $live_ctas;
        }
        foreach ( $live_ctas as $index => $cta ) {
            if ( !is_array( $cta ) ) {
                continue;
            }
            foreach ( wi_cta_wi_at_fields() as $field ) {
                if ( empty( $cta[$field] ) || !is_string( $cta[$field] ) || false === strpos( $cta[$field], 'wi_at=' ) ) {
                    continue;
                }
                $live_ctas[$index][$field] = call_user_func( $callback, $cta[$field] );
            }
        }
        return $live_ctas;
    }

}
if ( !function_exists( 'wi_cta_wi_at_map_nested_strings' ) ) {
    /**
     * Run one string callback over every string inside a nested array/object.
     *
     * Used for the EVERGREEN offer box: its additional slots are stored as a nested array (the
     * settings screen serializes it), and the token can sit in any `auto_action_copy` of any slot.
     * Only string leaves containing `wi_at=` are handed to the callback; everything else is kept
     * exactly as it was, so nothing is dropped.
     *
     * @param mixed    $value    Array, object or scalar.
     * @param callable $callback Receives one string, returns the rewritten string.
     * @return mixed Same shape.
     */
    function wi_cta_wi_at_map_nested_strings(  $value, $callback  ) {
        if ( is_string( $value ) ) {
            if ( '' === $value || false === strpos( $value, 'wi_at=' ) ) {
                return $value;
            }
            return call_user_func( $callback, $value );
        }
        if ( is_array( $value ) ) {
            foreach ( $value as $wi_key => $wi_item ) {
                $value[$wi_key] = wi_cta_wi_at_map_nested_strings( $wi_item, $callback );
            }
            return $value;
        }
        if ( is_object( $value ) ) {
            // Work on a CLONE: the record handed in here shares its nested objects with the
            // caller's value, and this pass must never write into a value the caller still holds.
            $wi_object = clone $value;
            foreach ( get_object_vars( $wi_object ) as $wi_key => $wi_item ) {
                $wi_object->{$wi_key} = wi_cta_wi_at_map_nested_strings( $wi_item, $callback );
            }
            return $wi_object;
        }
        return $value;
    }

}
if ( !function_exists( 'wi_cta_wi_at_map_serialized_rows' ) ) {
    /**
     * The same rewrite for a field the settings screen stores SERIALIZED (additional_autoactions).
     *
     * A length-prefixed serialized string cannot be rewritten with str_replace — every changed
     * byte would invalidate all following `s:<len>:` prefixes and the record would read back as
     * `false` (the classic "the whole box vanished after one edit"). So it is unserialized, walked
     * and serialized again, which recalculates every length. Measured on the shipped demo campaign
     * 15: `serialize( maybe_unserialize( $value ) )` is byte-identical to the stored string — the
     * round trip loses nothing.
     *
     * Refuses to touch anything it cannot read back (unreadable string, object payload): the value
     * is then returned byte-for-byte as it was, because a corrupted offer box is worse than a
     * placeholder this fund is about.
     *
     * @param mixed    $value    Serialized string, array, or plain string.
     * @param callable $callback Receives one string, returns the rewritten string.
     * @return mixed Same shape.
     */
    function wi_cta_wi_at_map_serialized_rows(  $value, $callback  ) {
        if ( is_array( $value ) || is_object( $value ) ) {
            return wi_cta_wi_at_map_nested_strings( $value, $callback );
        }
        if ( !is_string( $value ) || '' === $value || false === strpos( $value, 'wi_at=' ) ) {
            return $value;
        }
        if ( !function_exists( 'is_serialized' ) || !is_serialized( $value ) ) {
            return call_user_func( $callback, $value );
        }
        // No class autoloading while reading: a payload we never wrote must not be able to
        // instantiate anything, and an object of an unknown class would come back as
        // __PHP_Incomplete_Class — recognized and refused below.
        $decoded = @unserialize( $value, array(
            'allowed_classes' => false,
        ) );
        if ( is_string( $decoded ) ) {
            return serialize( call_user_func( $callback, $decoded ) );
        }
        if ( !is_array( $decoded ) ) {
            return $value;
        }
        $out = serialize( wi_cta_wi_at_map_nested_strings( $decoded, $callback ) );
        if ( false !== strpos( $out, '__PHP_Incomplete_Class' ) ) {
            // Something inside is not one of ours — hand back the original bytes untouched.
            return $value;
        }
        return $out;
    }

}
if ( !function_exists( 'wi_cta_live_ctas_carry_wi_at' ) ) {
    /**
     * Cheap pre-check: does any CTA row carry a `wi_at=` parameter at all?
     *
     * The per-lead resolution costs a lead lookup, so campaigns that never use the token (the
     * majority) must not pay for it.
     *
     * @param array $live_ctas CTA rows.
     * @return bool
     */
    function wi_cta_live_ctas_carry_wi_at(  $live_ctas  ) {
        if ( !is_array( $live_ctas ) || empty( $live_ctas ) ) {
            return false;
        }
        foreach ( $live_ctas as $cta ) {
            if ( !is_array( $cta ) ) {
                continue;
            }
            foreach ( wi_cta_wi_at_fields() as $field ) {
                if ( !empty( $cta[$field] ) && is_string( $cta[$field] ) && false !== strpos( $cta[$field], 'wi_at=' ) ) {
                    return true;
                }
            }
        }
        return false;
    }

}
if ( !function_exists( 'wi_cta_shared_payload_resolve_wi_at' ) ) {
    /**
     * Delivery step for a shared (lead-neutral, cached) CTA payload: write the one-click
     * checkout token of THIS request's lead into the copy that goes out.
     *
     * The shared payload is built and cached once per campaign, so it can never carry a token
     * itself: every participant would then receive a checkout link that is attributed to that
     * one lead (wi-bridge-shop.php writes the token's lead onto the order). It therefore keeps
     * the {WI_AT} placeholder, and this step resolves it per request — or empties the parameter
     * when nobody is there to attribute the order to. Both are fine, the raw name "WI_AT" is not.
     *
     * The token itself comes from wi_cta_get_placeholder_replacements(), the same builder the
     * server-side CTA paths and the client map use — there is exactly one place that knows how a
     * token is built.
     *
     * @param array       $payload                 Shared CTA payload from the builder.
     * @param int         $webinar_id              Campaign id.
     * @param string      $lead_id                 Lead hash or id when the caller knows it.
     * @param object|null $lead                    Lead row when already loaded.
     * @param object|null $webinar_data            Campaign object to reuse (optional).
     * @param bool        $keep_placeholder_when_unknown Keep the {WI_AT} placeholder instead of
     *                                                   emptying it when no lead is known.
     * @return array
     */
    function wi_cta_shared_payload_resolve_wi_at(
        $payload,
        $webinar_id,
        $lead_id = '',
        $lead = null,
        $webinar_data = null,
        $keep_placeholder_when_unknown = false
    ) {
        if ( !is_array( $payload ) || empty( $payload['live_ctas'] ) || !is_array( $payload['live_ctas'] ) ) {
            return $payload;
        }
        $ID = absint( $webinar_id );
        if ( $ID < 1 || !wi_cta_live_ctas_carry_wi_at( $payload['live_ctas'] ) ) {
            return $payload;
        }
        if ( !is_object( $webinar_data ) && class_exists( 'WebinarignitionManager' ) ) {
            $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
        }
        $token = '';
        if ( is_object( $webinar_data ) && function_exists( 'wi_cta_get_placeholder_replacements' ) ) {
            $lead_id = trim( (string) $lead_id );
            if ( !is_object( $lead ) && '' !== $lead_id && '11111' !== $lead_id && function_exists( 'webinarignition_get_lead_info' ) ) {
                $lead = webinarignition_get_lead_info( $lead_id, $webinar_data, false );
            }
            if ( is_object( $lead ) && function_exists( 'wi_hydrate_lead_row_for_display' ) ) {
                $lead = wi_hydrate_lead_row_for_display( $lead, $webinar_data );
            }
            $lead_meta = ( is_object( $lead ) && function_exists( 'wi_cta_load_lead_regform_meta' ) ? wi_cta_load_lead_regform_meta( $lead, $webinar_data ) : array() );
            // Passing no lead is fine: the builder resolves the request's own participant
            // (?lid= / access cookie) or the host preview itself and returns an empty token when
            // there is nobody — the empty value is the intended fallback, not an error.
            $ctx = wi_cta_get_placeholder_replacements( $webinar_data, $lead, $lead_meta );
            $token = ( isset( $ctx['replacements']['{WI_AT}'] ) ? (string) $ctx['replacements']['{WI_AT}'] : '' );
        }
        if ( '' === $token && $keep_placeholder_when_unknown ) {
            // Poll delivery: the client asked for the shared payload only because it holds the
            // per-lead map (shouldUseSharedCtaFetch()), so it can still fill the placeholder.
            // It is handed back in the token form — never as the bare name.
            $payload['live_ctas'] = wi_cta_wi_at_map_cta_rows( $payload['live_ctas'], 'wi_cta_wi_at_restore' );
            return $payload;
        }
        $payload['live_ctas'] = wi_cta_wi_at_map_cta_rows( $payload['live_ctas'], static function ( $content ) use($token) {
            return wi_cta_wi_at_apply_to_string( $content, $token );
        } );
        return $payload;
    }

}
if ( !function_exists( 'wi_cta_localized_record_secure_wi_at' ) ) {
    /**
     * #FUND-HANDTEST (2026-09-29): no campaign record that goes into a page's JSON blob
     * (`window.WEBINARIGNITION.webinar` / `.webinar_record`) may carry the TEMPLATE form of the
     * one-click token.
     *
     * Measured in the hand test: the room delivered `wi_at={WI_AT}` 12 times in those blobs while
     * every RENDERED link was correct (the delivery step resolves/empties the placeholder for the
     * participant). A CTA drawn again from the raw blob — a re-render, the console's "show me the
     * offer it just wrote", any consumer that does not run the placeholder pass — would then carry
     * `wi_at={WI_AT}` into the checkout: the shop cannot verify it, the buyer pays full price, and
     * nothing said so.
     *
     * The rule is the SAME delivery step every other path uses, applied to the record's CTA markup:
     * write THIS request's token, or EMPTY the parameter when nobody is there to attribute the order
     * to. The template form never leaves the server. The stored campaign option is not touched — the
     * function works on a copy, so the recorded markup (e.g. `wi_commerce_own_cta`, which the write
     * path compares byte-for-byte) stays exactly as it was written.
     *
     * @param object|array|null $record Campaign record as it would be handed to the browser.
     * @return object|array|null Same shape, CTA markup without the token template.
     */
    function wi_cta_localized_record_secure_wi_at(  $record  ) {
        if ( !is_object( $record ) && !is_array( $record ) ) {
            return $record;
        }
        if ( !function_exists( 'wi_cta_wi_at_apply_to_string' ) || !function_exists( 'wi_cta_get_placeholder_replacements' ) ) {
            return $record;
        }
        $is_object = is_object( $record );
        $data = ( $is_object ? get_object_vars( $record ) : $record );
        // Cheap pre-check: no `wi_at=` in the fields that can carry it, nothing to do at all.
        // #FUND-EVERGREEN (2026-09-29): the EVERGREEN offer box is not drawn from `live_ctas` at
        // all — it is drawn from `auto_action_copy` (and its `additional_autoactions` slots), which
        // were missing from this list. Measured on demo campaign 15 (`?wi_id=15`): the delivered
        // blob still carried `wi_at={WI_AT}` in `auto_action_copy` while `additional_cta_html` was
        // already empty — every LIVE room was clean, the evergreen box was not.
        $probe = wp_json_encode( array(
            'live_ctas'              => ( isset( $data['live_ctas'] ) ? $data['live_ctas'] : null ),
            'additional_cta_html'    => ( isset( $data['additional_cta_html'] ) ? $data['additional_cta_html'] : null ),
            'wi_commerce_own_cta'    => ( isset( $data['wi_commerce_own_cta'] ) ? $data['wi_commerce_own_cta'] : null ),
            'auto_action_copy'       => ( isset( $data['auto_action_copy'] ) ? $data['auto_action_copy'] : null ),
            'additional_autoactions' => ( isset( $data['additional_autoactions'] ) ? $data['additional_autoactions'] : null ),
        ) );
        if ( !is_string( $probe ) || false === strpos( $probe, 'wi_at=' ) ) {
            return $record;
        }
        // One token for the whole request, per campaign (this function is called by every
        // localize path a page has). The lead is resolved in the SAME order the seed builder uses
        // (?lid= → host preview → host WP profile → participant session), so the token written
        // here is exactly the one the client map would have filled — the scrub cannot take a
        // token away from a participant. No participant at all → '' → the parameter is emptied,
        // never left as a name.
        static $wi_token_cache = array();
        $token = '';
        if ( !empty( $data['id'] ) ) {
            $wi_cache_key = (string) absint( $data['id'] );
            if ( !array_key_exists( $wi_cache_key, $wi_token_cache ) ) {
                $wi_token_cache[$wi_cache_key] = '';
                if ( function_exists( 'wi_cta_get_placeholder_replacements' ) ) {
                    $webinar_obj = ( $is_object ? $record : (object) $data );
                    $wi_lead = null;
                    if ( isset( $_GET['lid'] ) ) {
                        $wi_lid = trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) );
                        if ( '' !== $wi_lid && '11111' !== $wi_lid ) {
                            // Hash-gate: resolve through the ONE guarded resolver (numeric ?lid → null).
                            if ( function_exists( 'wi_resolve_participant_lead' ) ) {
                                $wi_lead = wi_resolve_participant_lead( $wi_lid, $webinar_obj, false );
                            } elseif ( function_exists( 'webinarignition_get_lead_info' ) ) {
                                $wi_lead = webinarignition_get_lead_info( $wi_lid, $webinar_obj, false );
                            }
                        }
                    }
                    if ( !is_object( $wi_lead ) && function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active( $webinar_obj ) && function_exists( 'wi_live_room_host_identity' ) ) {
                        $wi_lead = wi_live_room_host_identity( $webinar_obj );
                    }
                    if ( !is_object( $wi_lead ) && function_exists( 'wi_host_wp_profile_lead_for_cta' ) ) {
                        $wi_lead = wi_host_wp_profile_lead_for_cta( $webinar_obj );
                    }
                    if ( !is_object( $wi_lead ) && function_exists( 'wi_lead_row_from_participant_session' ) ) {
                        $wi_lead = wi_lead_row_from_participant_session( $webinar_obj );
                    }
                    if ( is_object( $wi_lead ) && function_exists( 'wi_hydrate_lead_row_for_display' ) ) {
                        $wi_lead = wi_hydrate_lead_row_for_display( $wi_lead, $webinar_obj );
                    }
                    $ctx = wi_cta_get_placeholder_replacements( $webinar_obj, $wi_lead, array() );
                    $wi_token_cache[$wi_cache_key] = ( isset( $ctx['replacements']['{WI_AT}'] ) ? (string) $ctx['replacements']['{WI_AT}'] : '' );
                }
            }
            $token = (string) $wi_token_cache[$wi_cache_key];
        }
        $apply = static function ( $content ) use($token) {
            return wi_cta_wi_at_apply_to_string( (string) $content, $token );
        };
        if ( !empty( $data['live_ctas'] ) && is_array( $data['live_ctas'] ) && function_exists( 'wi_cta_wi_at_map_cta_rows' ) ) {
            $data['live_ctas'] = wi_cta_wi_at_map_cta_rows( $data['live_ctas'], $apply );
        }
        if ( isset( $data['additional_cta_html'] ) && is_string( $data['additional_cta_html'] ) && false !== strpos( $data['additional_cta_html'], 'wi_at=' ) ) {
            $data['additional_cta_html'] = $apply( $data['additional_cta_html'] );
        }
        if ( isset( $data['wi_commerce_own_cta'] ) ) {
            if ( is_array( $data['wi_commerce_own_cta'] ) ) {
                foreach ( $data['wi_commerce_own_cta'] as $wi_own_key => $wi_own_value ) {
                    if ( is_string( $wi_own_value ) && false !== strpos( $wi_own_value, 'wi_at=' ) ) {
                        $data['wi_commerce_own_cta'][$wi_own_key] = $apply( $wi_own_value );
                    }
                }
            } elseif ( is_string( $data['wi_commerce_own_cta'] ) && false !== strpos( $data['wi_commerce_own_cta'], 'wi_at=' ) ) {
                $data['wi_commerce_own_cta'] = $apply( $data['wi_commerce_own_cta'] );
            }
        }
        // #FUND-EVERGREEN (2026-09-29): the same treatment for the evergreen twin — `auto_action_copy`
        // is the main offer box of an EVERGREEN/AUTO campaign, `additional_autoactions` holds its
        // extra slots (serialized, see wi_cta_wi_at_map_serialized_rows()). Token or empty, never
        // `{WI_AT}`.
        if ( isset( $data['auto_action_copy'] ) && is_string( $data['auto_action_copy'] ) && false !== strpos( $data['auto_action_copy'], 'wi_at=' ) ) {
            $data['auto_action_copy'] = $apply( $data['auto_action_copy'] );
        }
        if ( isset( $data['additional_autoactions'] ) && function_exists( 'wi_cta_wi_at_map_serialized_rows' ) ) {
            $data['additional_autoactions'] = wi_cta_wi_at_map_serialized_rows( $data['additional_autoactions'], $apply );
        }
        if ( $is_object ) {
            $clone = clone $record;
            foreach ( array(
                'live_ctas',
                'additional_cta_html',
                'wi_commerce_own_cta',
                'auto_action_copy',
                'additional_autoactions'
            ) as $wi_own_field ) {
                if ( array_key_exists( $wi_own_field, $data ) ) {
                    $clone->{$wi_own_field} = $data[$wi_own_field];
                }
            }
            return $clone;
        }
        return $data;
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
        // Bare URL parameters first (name=FIRSTNAME, phone=PHONENUM, …) while the token is still
        // there; then the {TOKEN} forms via strtr. Both together cover the editor examples.
        if ( function_exists( 'wi_cta_replace_bare_url_placeholders' ) ) {
            $wi_raw_values = array();
            foreach ( $ctx['replacements'] as $wi_token => $wi_value ) {
                if ( 0 === strpos( (string) $wi_token, '{' ) ) {
                    $wi_raw_values[$wi_token] = html_entity_decode( (string) $wi_value, ENT_QUOTES, 'UTF-8' );
                }
            }
            $content = wi_cta_replace_bare_url_placeholders( $content, $wi_raw_values );
        }
        $content = strtr( $content, $ctx['replacements'] );
        if ( !empty( $ctx['webinar_url'] ) ) {
            if ( !function_exists( 'wi_email_replace_link_placeholders_in_body' ) ) {
                require_once WEBINARIGNITION_PATH . 'inc/wi-email-theme-colors.php';
            }
            $content = wi_email_replace_link_placeholders_in_body( $content, $ctx['webinar_url'], wp_validate_boolean( $html_link ) );
        }
        // §6 (2026-09-29): WI's own checkout URL inside delivered CTA content (shipped example
        // offer, stored CTAs, the two template JSONs in inc/wi-ai-genrator/templates/) is built by
        // hand and carries no site context, so the hosted checkout answers `pending_activation`
        // (licence key by e-mail) even for the site owner. That context is session-bound (it holds
        // a nonce'd activation_url), so it can only be attached HERE, on the way out — never baked
        // into a stored default or a shipped template. Attaches only for the site owner; a
        // third-party buyer (host's audience) keeps the plain URL. Idempotent.
        if ( function_exists( 'wi_freemius_cta_attach_install_data' ) ) {
            $content = wi_freemius_cta_attach_install_data( $content );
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
        // #EMPTY (2026-09-30): derselbe erste Schritt wie in wi_cta_replace_bare_url_placeholders() —
        // ein Token ohne Wert nimmt sein ganzes Paar mit (kein `email=`).
        if ( function_exists( 'wi_cta_drop_empty_url_pairs' ) ) {
            $content = wi_cta_drop_empty_url_pairs( $content, $map );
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
            // #EMPTY (2026-09-30, Tobias): kein Wert → KEIN Parameter. Hier stand bis heute
            // ein nacktes `r=` (bzw. `&r=`) — ein Parameter ohne Wert gehört genauso wenig in
            // ein Bestellformular wie der rohe Token. Das Paar geht MIT seinem Trennzeichen;
            // stand es an erster Stelle der Query, übernimmt das nächste Paar das '?'.
            $content = str_replace( array(
                '&amp;r=REASON',
                '&amp;r={REASON}',
                '&#038;r=REASON',
                '&#038;r={REASON}',
                '&r=REASON',
                '&r={REASON}'
            ), '', $content );
            $content = str_replace( array('?r=REASON&', '?r={REASON}&'), '?', $content );
            $content = str_replace( array(
                '?r=REASON',
                '?r={REASON}',
                'r=REASON',
                'r={REASON}'
            ), '', $content );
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
        // The legacy alias form '{Custom Field1}' / '{Custom Field 1}' (old dropdown, Tobias
        // 2026-09-15) is recognized alongside the canonical '{CUSTOM<n>}' tokens so the client
        // map path can substitute stored CTAs that still carry it. Existing capture unchanged.
        if ( preg_match_all( '/\\{[A-Z0-9_:]+\\}|\\{Custom Field ?\\d+\\}/', $haystack, $matches ) && !empty( $matches[0] ) ) {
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
        // 2026-10-08 (Tobias, "Voller Fix"): the master-switch CTA lock is REMOVED. The inline seed
        // is now built on every surface (live/countdown/replay/closed) and for every visitor. The
        // lock only ever blocked the admin preview and never protected a real participant: while the
        // master switch is not `live`, no participant is in the room ("bei closed sind außer
        // previewenden Admins alle weg"). No capability gate, no preview exception, no master-switch
        // gate remains in this CTA path. `webinar_closed` stays in the shared payload (the client
        // still reads it) but no longer decides whether CTAs arrive.
        $wi_shared_cta_payload = wi_get_live_ctas_shared_payload_cached(
            absint( $webinar_data->id ),
            $lead_id,
            $lead,
            $webinar_data
        );
        if ( empty( $wi_shared_cta_payload ) || !is_array( $wi_shared_cta_payload ) || isset( $wi_shared_cta_payload['webinar_closed'] ) && 'YES' === $wi_shared_cta_payload['webinar_closed'] ) {
            return $seed;
        }
        $seed['initial_live_ctas'] = $wi_shared_cta_payload;
        // Host preview (2026-09-29): the room manager renders the CTAs it finds in this seed
        // while the realtime relay is connected (measured on the demo: no AJAX CTA poll happens in
        // a preview at all), so THIS is where the WooCommerce example has to arrive for the host.
        // #admin-gleich-teilnehmer (2026-09-29): the example is no longer preview-only — the shared
        // payload above (wi_build_live_ctas_payload_shared()) already carries it for every request,
        // so this branch now only repeats the same build for a preview. It stays because a preview
        // request is still recognised here and nothing is removed. See inc/wi-woo-cta-example.php.
        $wi_cta_example_seed = null;
        if ( function_exists( 'wi_woo_cta_example_shared_preview_payload' ) && function_exists( 'wi_woo_cta_example_is_host_preview' ) && wi_woo_cta_example_is_host_preview( $webinar_data ) ) {
            $wi_cta_example_seed = wi_woo_cta_example_shared_preview_payload(
                absint( $webinar_data->id ),
                $webinar_data,
                ( function_exists( 'wi_get_cta_toggle_revision' ) ? wi_get_cta_toggle_revision( absint( $webinar_data->id ) ) : (int) get_option( 'webinarignition_cta_toggle_revision_' . absint( $webinar_data->id ), 0 ) ),
                1 === (int) get_option( 'webinarignition_100ms_language_switch_visible_' . absint( $webinar_data->id ), 1 ),
                1 === (int) get_option( 'webinarignition_live_qa_visible_' . absint( $webinar_data->id ), 0 )
            );
        }
        if ( is_array( $wi_cta_example_seed ) && !empty( $wi_cta_example_seed['live_ctas'] ) ) {
            $seed['initial_live_ctas'] = $wi_cta_example_seed;
        }
        $lead_id = trim( (string) $lead_id );
        // #FUND-HANDTEST (2026-09-29): the seed may NEVER leave this function in its TEMPLATE form.
        // Measured in the hand test: the room's JSON blob still carried `wi_at={WI_AT}` (and, out of
        // an older build, the brace-less `wi_at=WI_AT`) although every RENDERED link was correct — a
        // CTA re-drawn from that raw blob had no token and would buy without one. The shared payload
        // keeps the placeholder on purpose (it is built once per campaign and cannot carry one lead's
        // token), so THIS delivery step resolves it: the real token for a known participant, an EMPTY
        // parameter when nobody is there to attribute the order to. Same step every other delivery
        // path uses — no placeholder, no bare name, ever reaches the page.
        if ( '' === $lead_id || !function_exists( 'wi_build_cta_lead_data_map' ) ) {
            if ( function_exists( 'wi_cta_shared_payload_resolve_wi_at' ) && !empty( $seed['initial_live_ctas'] ) ) {
                $seed['initial_live_ctas'] = wi_cta_shared_payload_resolve_wi_at(
                    $seed['initial_live_ctas'],
                    absint( $webinar_data->id ),
                    '',
                    null,
                    $webinar_data
                );
            }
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
        // The shared payload kept the placeholder for the delivery step. The lead is resolved and
        // hydrated right above, so the room's own HTML carries the real token from the start —
        // the room must not depend on the client map path having arrived.
        if ( function_exists( 'wi_cta_shared_payload_resolve_wi_at' ) && !empty( $seed['initial_live_ctas'] ) ) {
            $seed['initial_live_ctas'] = wi_cta_shared_payload_resolve_wi_at(
                $seed['initial_live_ctas'],
                absint( $webinar_data->id ),
                '',
                $wi_seed_lead,
                $webinar_data
            );
        }
        return $seed;
    }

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
    // #admin-gleich-teilnehmer (2026-09-29, Tobias): "Ich würde diese Beschränkungen aufheben und
    // Admin gleich Teilnehmer machen." The WooCommerce EXAMPLE CTA belongs to the ROOM, not to a
    // host preview — this builder is the one path every live-room request goes through (the inline
    // seed for participant pages and the shared poll endpoint alike), so guest and host receive the
    // same payload by construction. The example is added to a request-local copy of the campaign
    // (see inc/wi-woo-cta-example.php); the campaign option itself is never written. An offer the
    // host configured himself silences the example (wi_woo_cta_example_host_has_own_offer()).
    if ( function_exists( 'wi_woo_cta_example_inject_live' ) ) {
        $results = wi_woo_cta_example_inject_live( $results );
    }
    // Same-page checkout (Tobias 16.10.2026): a CTA content may carry a WooCommerce shortcode
    // WITHOUT an iframe. inc/wi-woo-same-page.php renders such a campaign once per request, on a
    // copy — inside its own guard, so the real shop stays untouched. It returns null whenever a
    // campaign carries no such shortcode, and $results then stays exactly as it is.
    if ( function_exists( 'wi_woo_same_page_render_cta' ) ) {
        $wi_same_page = wi_woo_same_page_render_cta( absint( $ID ), $results );
        if ( is_object( $wi_same_page ) ) {
            $results = $wi_same_page;
        }
    }
    // #Stufen-Farben (Tobias 2026-10-17): ein GESPEICHERTER CTA-Text trägt die Stufe nicht im Chip
    // (der Shop, der die Chips geschrieben hat, kennt das Attribut nicht). Hier wird sie beim
    // Ausliefern auf einer Kopie ergänzt — ein Zeichen am Chip, kein Neuschreiben des Host-Textes.
    // Siehe inc/wi-stage-chips.php: ohne Attribut bleibt der Chip neutral.
    if ( function_exists( 'wi_stage_chips_add_index_in_ctas' ) ) {
        $results = wi_stage_chips_add_index_in_ctas( $results );
        // Stufen-Beschriftung host-only, auch in gespeicherten Angeboten (Tobias 21.10.2026).
        if ( function_exists( 'wi_stage_label_host_only' ) && is_object( $results ) && !empty( $results->live_ctas ) && is_array( $results->live_ctas ) ) {
            $wi_label_rows = array();
            $wi_label_hit = false;
            foreach ( $results->live_ctas as $wi_label_slot => $wi_label_row ) {
                $wi_label_row = (array) $wi_label_row;
                if ( isset( $wi_label_row['response'] ) && is_string( $wi_label_row['response'] ) ) {
                    $wi_label_new = wi_stage_label_host_only( $wi_label_row['response'] );
                    if ( $wi_label_new !== $wi_label_row['response'] ) {
                        $wi_label_row['response'] = $wi_label_new;
                        $wi_label_hit = true;
                    }
                }
                $wi_label_rows[$wi_label_slot] = $wi_label_row;
            }
            if ( $wi_label_hit ) {
                $results = clone $results;
                $results->live_ctas = $wi_label_rows;
            }
        }
    }
    // Zahlen in Klammern je Stufe (nur Host): der gespeicherte Text traegt {WI_STAGE_CLICKS}.
    if ( function_exists( 'wi_stage_clicks_render' ) ) {
        $results = wi_stage_clicks_render( $results, absint( $ID ) );
    }
    $last_changed = get_option( 'webinarignition_cta_last_changed_' . absint( $ID ), array() );
    if ( !is_object( $results ) || !property_exists( $results, 'live_ctas' ) || !is_array( $results->live_ctas ) ) {
        return array(
            'air_toggle'                       => 'OFF',
            'webinar_closed'                   => 'NO',
            'hash'                             => '',
            'message'                          => 'live ctas does not exist or is not an array',
            'wi_100ms_language_switch_visible' => $wi_100ms_language_switch_visible,
            'live_qa_visible'                  => $wi_live_qa_visible,
            'toggle_revision'                  => $_wi_toggle_revision,
            'changed_cta_id'                   => ( isset( $last_changed['cta_id'] ) ? absint( $last_changed['cta_id'] ) : 0 ),
            'changed_cta_action'               => wi_get_cta_last_changed_action( $last_changed ),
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
    // WORKING COPY (FUND Tor 1, 2026-09-28): $results is the per-request cached campaign object.
    // WebinarignitionManager::webinarignition_get_webinar_data() hands the SAME instance to
    // every caller. The loop below drops the raw 'response' field per row, and doing that on the
    // cached object emptied the slot for the rest of the request. wi_build_cta_lead_data_map()
    // collects its tokens from exactly that raw text, so the cold request built a lead map
    // without {WI_AT} (and without {EMAIL}/{FIRSTNAME} of the other slots). Warm never reaches
    // this code (transient hit), which is why only the first request of a cache window broke.
    // The built rows below are therefore assembled on this copy; $results stays untouched.
    $wi_live_ctas_built = array();
    foreach ( $results->live_ctas as $wi_cta_row_index => $wi_cta_row ) {
        $wi_live_ctas_built[$wi_cta_row_index] = $wi_cta_row;
    }
    foreach ( $wi_live_ctas_built as $index => $cta ) {
        if ( !is_array( $cta ) ) {
            continue;
        }
        $response_has_advanced_iframe = isset( $cta['response'] ) && strpos( $cta['response'], '[advanced_iframe' ) !== false;
        $showHTML = ( isset( $cta['response'] ) ? (string) $cta['response'] : '' );
        $air_toggle = ( isset( $cta['air_toggle'] ) ? $cta['air_toggle'] : 'off' );
        if ( '' === trim( $showHTML ) ) {
            $wi_live_ctas_built[$index]['show_install_advanced_iframe'] = false;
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
        if ( class_exists( 'advancediFrame' ) && '' !== trim( $showHTML ) ) {
            $wi_auto_wrap = 'off' !== $air_amelia_toggle && false === strpos( $showHTML, '[advanced_ifram' );
            $wi_auto_wrap = $wi_auto_wrap || function_exists( 'webinarignition_cta_should_wrap_in_iframe' ) && webinarignition_cta_should_wrap_in_iframe( $showHTML );
            // Same-page checkout (Tobias 2026-10-16): a CTA that carries a WooCommerce shortcode is
            // rendered by inc/wi-woo-same-page.php ON THIS PAGE — it must not be put into a frame.
            // Measured 2026-10-16 on staging: BOTH wrapping rules above turned such a CTA into
            // `[woocommerce_checkout]` plus an [advanced_iframe src="page"] pair, and the room showed
            // the plugin's error box instead of the checkout. The automatic wrapping therefore stands
            // down for this one shape of content. What stays untouched: a host's OWN [advanced_iframe]
            // in a CTA (`$air_amelia_toggle` path only applies to a content that has none) and every
            // CTA without a WooCommerce shortcode.
            if ( $wi_auto_wrap && function_exists( 'wi_woo_same_page_cta_has_woo_shortcode' ) && wi_woo_same_page_cta_has_woo_shortcode( $showHTML ) ) {
                $wi_auto_wrap = false;
            }
            if ( $wi_auto_wrap ) {
                $cta_index = ( isset( $cta['ctaId'] ) ? absint( $cta['ctaId'] ) : absint( $index ) );
                $advance_iframe_sc = $showHTML . webinarignition_get_cta_aiframe_sc( $ID, $cta_index, '' );
                $showHTML = apply_filters( 'ai_handle_temp_pages', $advance_iframe_sc );
            }
        }
        // {WI_AT} is hidden from the shortcode pass BEFORE the native fallback below reads the
        // src out of an [advanced_iframe] shortcode (see wi_cta_wi_at_sentinel()). That reader
        // (webinarignition_extract_advanced_iframe_src()) refuses every src that still carries a
        // brace, so a bare {WI_AT} inside it made the fallback drop the whole offer and replace it
        // with the "ask the host to install Advanced iFrame" hint (measured 2026-09-28, without
        // the advanced-iframe plugin: the shared, PII-free payload keeps the placeholder, so the
        // per-lead pass afterwards had nothing left to resolve). With the alphanumeric stand-in
        // the src IS readable: the participant gets the embedded checkout and a clickable offer
        // link, and the per-lead pass below writes this lead's token in from the stand-in form.
        $_wi_cta_sc_input = wi_cta_wi_at_protect( $showHTML );
        if ( !$advanced_iframe_active && ($response_has_advanced_iframe || false !== strpos( $_wi_cta_sc_input, '[advanced_iframe' )) && function_exists( 'webinarignition_cta_native_iframe_fallback_html' ) ) {
            $_wi_cta_sc_input = webinarignition_cta_native_iframe_fallback_html( $_wi_cta_sc_input );
            $response_has_advanced_iframe = false;
        }
        $_wi_cta_sc_html = $_wi_cta_sc_input;
        if ( function_exists( 'wi_live_cta_shortcode_render_push' ) ) {
            wi_live_cta_shortcode_render_push();
            $_wi_cta_sc_html = do_shortcode( $_wi_cta_sc_input );
            wi_live_cta_shortcode_render_pop();
        } else {
            $_wi_cta_sc_html = do_shortcode( $_wi_cta_sc_input );
        }
        $_wi_cta_sc_html = wi_cta_wi_at_restore( $_wi_cta_sc_html );
        // #0s: an unregistered [democracy ...] (Democracy Poll plugin missing/deactivated)
        // must never reach the participant as raw shortcode text — treat the slot as empty.
        if ( false !== strpos( $showHTML, '[democracy' ) && !shortcode_exists( 'democracy' ) ) {
            $_wi_cta_sc_html = '';
        }
        $wi_live_ctas_built[$index] = array_merge( (array) $wi_live_ctas_built[$index], array(
            'showHTML'                     => $_wi_cta_sc_html,
            'tab_text'                     => $live_webinar_ctas_tab_name,
            'button_url'                   => $live_air_btn_url,
            'button_text'                  => $live_air_btn_copy,
            'hash'                         => $current_hash,
            'iframe_ver'                   => $iframe_ver,
            'show_install_advanced_iframe' => false,
        ) );
        unset($wi_live_ctas_built[$index]['response']);
    }
    if ( $active_cta_found ) {
        $final_hash = wp_hash( implode( '', $hashes ) );
        return array(
            'live_ctas'                        => $wi_live_ctas_built,
            'webinar_closed'                   => 'NO',
            'hash'                             => $final_hash,
            'message'                          => 'Active CTAs found',
            'advanced_iframe_install_url'      => $advanced_iframe_install_url,
            'install_advanced_iframe_text'     => $install_advanced_iframe_text,
            'wi_100ms_language_switch_visible' => $wi_100ms_language_switch_visible,
            'live_qa_visible'                  => $wi_live_qa_visible,
            'toggle_revision'                  => $_wi_toggle_revision,
            'changed_cta_id'                   => ( isset( $last_changed['cta_id'] ) ? absint( $last_changed['cta_id'] ) : 0 ),
            'changed_cta_action'               => wi_get_cta_last_changed_action( $last_changed ),
            'changed_toggle_revision'          => ( isset( $last_changed['toggle_revision'] ) ? absint( $last_changed['toggle_revision'] ) : 0 ),
        );
    }
    return array(
        'air_toggle'                       => 'OFF',
        'webinar_closed'                   => 'NO',
        'hash'                             => ( function_exists( 'wi_compute_global_hash' ) ? wi_compute_global_hash( $ID ) : '' ),
        'message'                          => 'No active CTAs found',
        'live_ctas'                        => $wi_live_ctas_built,
        'advanced_iframe_install_url'      => $advanced_iframe_install_url,
        'install_advanced_iframe_text'     => $install_advanced_iframe_text,
        'wi_100ms_language_switch_visible' => $wi_100ms_language_switch_visible,
        'live_qa_visible'                  => $wi_live_qa_visible,
        'toggle_revision'                  => $_wi_toggle_revision,
        'changed_cta_id'                   => ( isset( $last_changed['cta_id'] ) ? absint( $last_changed['cta_id'] ) : 0 ),
        'changed_cta_action'               => wi_get_cta_last_changed_action( $last_changed ),
        'changed_toggle_revision'          => ( isset( $last_changed['toggle_revision'] ) ? absint( $last_changed['toggle_revision'] ) : 0 ),
    );
}

if ( !function_exists( 'wi_get_live_ctas_shared_payload_cached' ) ) {
    /**
     * Cached PII-free shared CTA payload for inline seed / shared poll.
     *
     * The cached array is the lead-neutral template; the returned array is the delivery copy of
     * THIS request, with the {WI_AT} placeholder resolved to the request's own lead (or emptied
     * when there is none) — see wi_cta_shared_payload_resolve_wi_at().
     *
     * @param int         $webinar_id   Campaign id.
     * @param string      $lead_id      Lead hash or id when the caller knows it.
     * @param object|null $lead         Lead row when already loaded.
     * @param object|null $webinar_data Campaign object to reuse (optional).
     * @return array
     */
    function wi_get_live_ctas_shared_payload_cached(
        $webinar_id,
        $lead_id = '',
        $lead = null,
        $webinar_data = null
    ) {
        $ID = absint( $webinar_id );
        if ( $ID < 1 ) {
            return array();
        }
        $_wi_toggle_revision = ( function_exists( 'wi_get_cta_toggle_revision' ) ? wi_get_cta_toggle_revision( $ID ) : (int) get_option( 'webinarignition_cta_toggle_revision_' . $ID, 0 ) );
        $_wi_cache_key = wi_get_live_ctas_shared_cache_key( $ID, $_wi_toggle_revision );
        $_wi_cached = get_transient( $_wi_cache_key );
        if ( false !== $_wi_cached && is_array( $_wi_cached ) ) {
            return wi_cta_shared_payload_resolve_wi_at(
                $_wi_cached,
                $ID,
                $lead_id,
                $lead,
                $webinar_data
            );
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
        // The transient keeps the lead-neutral template — only the copy that goes out is resolved.
        // 2026-10-08: with the master-switch lock gone the old "a preview-only payload must not
        // enter the shared transient" guard is gone too — the payload is no longer surface- or
        // preview-conditional, so it is always cached like every other answer.
        //
        // 2026-10-16 (same-page checkout): a campaign whose CTA carries a WooCommerce shortcode must
        // NOT be cached. inc/wi-woo-same-page.php fills the cart while it renders such a CTA, and the
        // builder only runs on a cache MISS — a cached answer would show the next visitor a checkout
        // drawn for somebody else, with an empty cart of his own. The marker is request-local, so
        // every campaign keeps its 30-second cache as before.
        if ( function_exists( 'wi_woo_same_page_payload_needs_render' ) && wi_woo_same_page_payload_needs_render() ) {
            return wi_cta_shared_payload_resolve_wi_at(
                $_wi_response,
                $ID,
                $lead_id,
                $lead,
                $webinar_data
            );
        }
        set_transient( $_wi_cache_key, $_wi_response, 30 );
        if ( !is_object( $webinar_data ) ) {
            $webinar_data = $results;
        }
        return wi_cta_shared_payload_resolve_wi_at(
            $_wi_response,
            $ID,
            $lead_id,
            $lead,
            $webinar_data
        );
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
    // Hash-gate (FUND C follow-up, 2026-10-02): $LEAD_ID arrives as ?lead_id / ?lid on the CTA
    // poll. A bare numeric id (a guessed stranger) must not reach the raw lookup OR the direct
    // numeric SQL below, or the CTA placeholders ({NAME}/{EMAIL}) would leak that person's data.
    // '11111' stays untouched: it is the host-preview sentinel handled by the paths above/below.
    if ( '11111' !== (string) $LEAD_ID && function_exists( 'wi_external_lid_lookup_is_denied' ) && wi_external_lid_lookup_is_denied( $LEAD_ID ) ) {
        $LEAD_ID = '';
    }
    // #admin-gleich-teilnehmer (2026-09-29): the WooCommerce EXAMPLE CTA stands in the room for
    // everyone — the lead-aware payload is the one a host's preview asks for, and since the shared
    // builder carries the example as well (wi_build_live_ctas_payload_shared()) both answers are
    // identical. It is added to a request-local copy of the campaign (see
    // inc/wi-woo-cta-example.php); nothing is stored.
    if ( function_exists( 'wi_woo_cta_example_inject_live' ) ) {
        $results = wi_woo_cta_example_inject_live( $results );
    }
    // Same-page checkout (Tobias 2026-10-16): the lead-aware builder is the one a PARTICIPANT's poll
    // goes through, so it needs the same render as the shared builder — otherwise the room's own
    // channel would show the host the correct checkout while the buyer still sees the wrapped
    // shortcode. See inc/wi-woo-same-page.php; it returns null and changes nothing when a campaign
    // carries no such CTA.
    if ( function_exists( 'wi_woo_same_page_render_cta' ) ) {
        $wi_same_page = wi_woo_same_page_render_cta( absint( $ID ), $results );
        if ( is_object( $wi_same_page ) ) {
            $results = $wi_same_page;
        }
    }
    // #Stufen-Farben (Tobias 2026-10-17): ein GESPEICHERTER CTA-Text trägt die Stufe nicht im Chip
    // (der Shop, der die Chips geschrieben hat, kennt das Attribut nicht). Hier wird sie beim
    // Ausliefern auf einer Kopie ergänzt — ein Zeichen am Chip, kein Neuschreiben des Host-Textes.
    // Siehe inc/wi-stage-chips.php: ohne Attribut bleibt der Chip neutral.
    if ( function_exists( 'wi_stage_chips_add_index_in_ctas' ) ) {
        $results = wi_stage_chips_add_index_in_ctas( $results );
        // Stufen-Beschriftung host-only, auch in gespeicherten Angeboten (Tobias 21.10.2026).
        if ( function_exists( 'wi_stage_label_host_only' ) && is_object( $results ) && !empty( $results->live_ctas ) && is_array( $results->live_ctas ) ) {
            $wi_label_rows = array();
            $wi_label_hit = false;
            foreach ( $results->live_ctas as $wi_label_slot => $wi_label_row ) {
                $wi_label_row = (array) $wi_label_row;
                if ( isset( $wi_label_row['response'] ) && is_string( $wi_label_row['response'] ) ) {
                    $wi_label_new = wi_stage_label_host_only( $wi_label_row['response'] );
                    if ( $wi_label_new !== $wi_label_row['response'] ) {
                        $wi_label_row['response'] = $wi_label_new;
                        $wi_label_hit = true;
                    }
                }
                $wi_label_rows[$wi_label_slot] = $wi_label_row;
            }
            if ( $wi_label_hit ) {
                $results = clone $results;
                $results->live_ctas = $wi_label_rows;
            }
        }
    }
    // Zahlen in Klammern je Stufe (nur Host): der gespeicherte Text traegt {WI_STAGE_CLICKS}.
    if ( function_exists( 'wi_stage_clicks_render' ) ) {
        $results = wi_stage_clicks_render( $results, absint( $ID ) );
    }
    $last_changed = get_option( 'webinarignition_cta_last_changed_' . absint( $ID ), array() );
    if ( !is_object( $results ) || !property_exists( $results, 'live_ctas' ) || !is_array( $results->live_ctas ) ) {
        return array(
            'air_toggle'                       => 'OFF',
            'webinar_closed'                   => 'NO',
            'hash'                             => '',
            'message'                          => 'live ctas does not exist or is not an array',
            'wi_100ms_language_switch_visible' => $wi_100ms_language_switch_visible,
            'live_qa_visible'                  => $wi_live_qa_visible,
            'toggle_revision'                  => $_wi_toggle_revision,
            'changed_cta_id'                   => ( isset( $last_changed['cta_id'] ) ? absint( $last_changed['cta_id'] ) : 0 ),
            'changed_cta_action'               => wi_get_cta_last_changed_action( $last_changed ),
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
                if ( class_exists( 'advancediFrame' ) && '' !== trim( $showHTML ) ) {
                    $wi_auto_wrap = 'off' !== $air_amelia_toggle && false === strpos( $showHTML, '[advanced_ifram' );
                    $wi_auto_wrap = $wi_auto_wrap || function_exists( 'webinarignition_cta_should_wrap_in_iframe' ) && webinarignition_cta_should_wrap_in_iframe( $showHTML );
                    if ( $wi_auto_wrap ) {
                        $cta_index = ( isset( $cta['ctaId'] ) ? absint( $cta['ctaId'] ) : absint( $index ) );
                        $advance_iframe_sc = $showHTML . webinarignition_get_cta_aiframe_sc( $ID, $cta_index, '' );
                        $showHTML = apply_filters( 'ai_handle_temp_pages', $advance_iframe_sc );
                    }
                }
                if ( !$advanced_iframe_active && ($response_has_advanced_iframe || false !== strpos( $showHTML, '[advanced_iframe' )) && function_exists( 'webinarignition_cta_native_iframe_fallback_html' ) ) {
                    $showHTML = webinarignition_cta_native_iframe_fallback_html( $showHTML );
                    $response_has_advanced_iframe = false;
                }
                $_wi_cta_sc_html = $showHTML;
                if ( function_exists( 'wi_live_cta_shortcode_render_push' ) ) {
                    wi_live_cta_shortcode_render_push();
                    $_wi_cta_sc_html = do_shortcode( $showHTML );
                    wi_live_cta_shortcode_render_pop();
                } else {
                    $_wi_cta_sc_html = do_shortcode( $showHTML );
                }
                // Belt and braces for the lead-aware poll: the replacement above ran BEFORE the
                // shortcode, so no {WI_AT} placeholder should be left here. If one survived
                // anyway, it is emptied — the bare name must never reach the browser.
                $_wi_cta_sc_html = wi_cta_wi_at_apply_to_string( $_wi_cta_sc_html, '' );
                // #0s: same guard as in wi_build_live_ctas_payload_shared() — an unregistered
                // [democracy ...] must never reach the participant as raw shortcode text.
                if ( false !== strpos( $showHTML, '[democracy' ) && !shortcode_exists( 'democracy' ) ) {
                    $_wi_cta_sc_html = '';
                }
                $results->live_ctas[$index] = array_merge( (array) $results->live_ctas[$index], [
                    'showHTML'                     => $_wi_cta_sc_html,
                    'tab_text'                     => $live_webinar_ctas_tab_name,
                    'button_url'                   => $live_air_btn_url,
                    'button_text'                  => $live_air_btn_copy,
                    'hash'                         => $current_hash,
                    'iframe_ver'                   => $iframe_ver,
                    'show_install_advanced_iframe' => false,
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
            'changed_cta_id'                   => ( isset( $last_changed['cta_id'] ) ? absint( $last_changed['cta_id'] ) : 0 ),
            'changed_cta_action'               => wi_get_cta_last_changed_action( $last_changed ),
            'changed_toggle_revision'          => ( isset( $last_changed['toggle_revision'] ) ? absint( $last_changed['toggle_revision'] ) : 0 ),
        );
    }
    foreach ( $results->live_ctas as $idx => $cta_item ) {
        $results->live_ctas[$idx]['show_install_advanced_iframe'] = false;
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
        'changed_cta_id'                   => ( isset( $last_changed['cta_id'] ) ? absint( $last_changed['cta_id'] ) : 0 ),
        'changed_cta_action'               => wi_get_cta_last_changed_action( $last_changed ),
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
    // Same-page checkout (Tobias 2026-10-16): a campaign whose CTA carries a WooCommerce shortcode is
    // drawn in the buyer's OWN session, so its answer may not be handed to the next visitor. This is the
    // THIRD cache of the same payload (FUND 2, Prüfer 2026-10-16): the first two are guarded in
    // wi_get_live_ctas_shared_payload_cached() and in the shared endpoint, this one is the lead-aware
    // poll's per-lead cache below. The marker is only readable AFTER a build, so the campaign row is
    // asked directly whenever the cache is about to be used.
    // Return Option Object:
    $results = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
    if ( is_object( $results ) && function_exists( 'wi_webinarignition_normalize_live_ctas' ) ) {
        $results->live_ctas = wi_webinarignition_normalize_live_ctas( ( isset( $results->live_ctas ) ? $results->live_ctas : null ) );
    }
    // Same-page checkout (Tobias 2026-10-16): a campaign whose CTA carries a WooCommerce shortcode is
    // drawn in the buyer's OWN session, so its answer may not be handed to the next visitor. This is the
    // THIRD cache of the same payload (FUND 2, Prüfer 2026-10-16): the two others are guarded in
    // wi_get_live_ctas_shared_payload_cached() and in the shared endpoint. The campaign row is asked
    // directly, because the mutable marker can only be read after a build. The cache is neither read nor
    // written for such a campaign — reading happens here, writing further down, from ONE flag.
    $_wi_same_page_campaign = function_exists( 'wi_woo_same_page_campaign_needs_fresh_render' ) && wi_woo_same_page_campaign_needs_fresh_render( $results );
    $_wi_cached = false;
    if ( !$_wi_same_page_campaign ) {
        $_wi_cached = get_transient( $_wi_cache_key );
    }
    if ( !$_wi_same_page_campaign && false !== $_wi_cached && is_array( $_wi_cached ) ) {
        wp_send_json( $_wi_cached );
    }
    $wi_100ms_language_switch_visible = 1 === (int) get_option( 'webinarignition_100ms_language_switch_visible_' . (int) $ID, 1 );
    $wi_live_qa_visible = 1 === (int) get_option( 'webinarignition_live_qa_visible_' . (int) $ID, 0 );
    $is_lead_protected = wi_is_lead_id_protected();
    // 2026-10-08 (Tobias, "Voller Fix"): the master-switch CTA lock is REMOVED here. CTAs are
    // delivered on every surface (live/countdown/replay/closed) and in every preview. The lock
    // only ever blocked the admin preview and never protected a real participant: while the
    // master switch is not `live`, no participant is in the room ("bei closed sind außer
    // previewenden Admins alle weg"). No capability gate, no preview exception, no master-switch
    // gate remains in this CTA path. `webinar_closed` stays in the payload (the client still reads
    // it) but no longer decides whether CTAs arrive.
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
    if ( !$_wi_same_page_campaign ) {
        set_transient( $_wi_cache_key, $_wi_response, 30 );
    }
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
    // #admin-gleich-teilnehmer (2026-09-29): the room's manager may fall back to THIS shared
    // endpoint (measured on the demo: a preview page asked for it). The example is no longer
    // preview-only — the regular build below carries it for every request — so this branch is now
    // the same answer, simply built fresh instead of read from the transient. It stays as it is;
    // the preview gate is the same one the locks use (see the note below). See
    // inc/wi-woo-cta-example.php.
    $_wi_shared_preview_key = ( isset( $_GET['host_preview_key'] ) ? sanitize_text_field( wp_unslash( $_GET['host_preview_key'] ) ) : '' );
    // 2026-10-01 (corrected): the preview exception is ONE truth now. The first-run
    // `is_user_logged_in()` here let ANY logged-in user (a subscriber, a customer) pull the CTA
    // payload from this endpoint on a non-live surface — the restored switch lock below would have
    // had a hole right in front of it. A real preview always carries its server-issued poll key
    // (wi_store_host_preview_lead_for_poll()) or is recognised by wi_is_host_preview_request(),
    // so nothing is lost.
    if ( function_exists( 'wi_woo_cta_example_shared_preview_payload' ) && function_exists( 'wi_cta_ajax_request_is_host_preview' ) && wi_cta_ajax_request_is_host_preview( null, $_wi_shared_preview_key ) ) {
        $_wi_preview_results = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
        if ( is_object( $_wi_preview_results ) && function_exists( 'wi_webinarignition_normalize_live_ctas' ) ) {
            $_wi_preview_results->live_ctas = wi_webinarignition_normalize_live_ctas( ( isset( $_wi_preview_results->live_ctas ) ? $_wi_preview_results->live_ctas : null ) );
        }
        $_wi_preview_payload = wi_woo_cta_example_shared_preview_payload(
            $ID,
            $_wi_preview_results,
            $_wi_toggle_revision,
            1 === (int) get_option( 'webinarignition_100ms_language_switch_visible_' . (int) $ID, 1 ),
            1 === (int) get_option( 'webinarignition_live_qa_visible_' . (int) $ID, 0 )
        );
        if ( null !== $_wi_preview_payload ) {
            wp_send_json( wi_cta_shared_payload_resolve_wi_at(
                $_wi_preview_payload,
                $ID,
                '',
                null,
                $_wi_preview_results,
                true
            ) );
            die;
        }
    }
    // 2026-10-08 (Tobias, "Voller Fix"): the master-switch lock (and with it the preview
    // exception) is REMOVED. The transient below is campaign-keyed and PII-free and is handed to
    // every request on every surface — the same payload the inline seed and the lead-aware poll
    // carry. The campaign row comes from the options/object cache, so fetching it here costs
    // nothing measurable.
    $results = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
    if ( is_object( $results ) && function_exists( 'wi_webinarignition_normalize_live_ctas' ) ) {
        $results->live_ctas = wi_webinarignition_normalize_live_ctas( ( isset( $results->live_ctas ) ? $results->live_ctas : null ) );
    }
    $wi_100ms_language_switch_visible = 1 === (int) get_option( 'webinarignition_100ms_language_switch_visible_' . (int) $ID, 1 );
    $wi_live_qa_visible = 1 === (int) get_option( 'webinarignition_live_qa_visible_' . (int) $ID, 0 );
    // No master-switch gate here either (see the endpoint above): the shared payload is built and
    // answered on every surface.
    $_wi_cached = get_transient( $_wi_cache_key );
    // Same-page checkout (Tobias 2026-10-16): a campaign whose CTA carries a WooCommerce shortcode is
    // rendered fresh on every request (inc/wi-woo-same-page.php fills the cart while it renders), so it
    // may not be served from the 30-second transient — a cached copy would show the next visitor a
    // checkout drawn for somebody else, with an empty cart of his own. `wi_woo_same_page_…needs_render()`
    // only answers for ids marked DURING this request, which is too late here, so the campaign row that
    // was just loaded is asked directly (wi_woo_same_page_campaign_needs_fresh_render()).
    $_wi_same_page_campaign = function_exists( 'wi_woo_same_page_payload_needs_render' ) && wi_woo_same_page_payload_needs_render() || function_exists( 'wi_woo_same_page_campaign_needs_fresh_render' ) && wi_woo_same_page_campaign_needs_fresh_render( $results );
    if ( !$_wi_same_page_campaign && false !== $_wi_cached && is_array( $_wi_cached ) ) {
        // Delivery copy: resolve {WI_AT} for this request's lead, or keep the placeholder for
        // the client map (the shared endpoint is only asked for by clients that hold one).
        wp_send_json( wi_cta_shared_payload_resolve_wi_at(
            $_wi_cached,
            $ID,
            '',
            null,
            null,
            true
        ) );
    }
    $_wi_response = wi_build_live_ctas_payload_shared(
        $ID,
        $results,
        $_wi_toggle_revision,
        $wi_100ms_language_switch_visible,
        $wi_live_qa_visible
    );
    // The marker is set now, if this build really rendered a same-page CTA — read it AFTER the build,
    // never before: only then does it carry an answer.
    $_wi_same_page_campaign = $_wi_same_page_campaign || function_exists( 'wi_woo_same_page_payload_needs_render' ) && wi_woo_same_page_payload_needs_render();
    if ( !$_wi_same_page_campaign ) {
        set_transient( $_wi_cache_key, $_wi_response, 30 );
    }
    wp_send_json( wi_cta_shared_payload_resolve_wi_at(
        $_wi_response,
        $ID,
        '',
        null,
        $results,
        true
    ) );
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
    // The built-in WooCommerce example has no switch (2026-09-29). It is not stored anywhere — it
    // exists only in the render copy of a host preview (inc/wi-woo-cta-example.php), so a toggle
    // on that slot has nothing to write, and answering "CTA ID not found" would read like a defect
    // in the host's own room. Answer honestly: the example is on by design, replace it with your
    // own offer. A REAL slot carrying that number (a host can reach any number with the clone
    // button) keeps the normal path below.
    if ( function_exists( 'wi_woo_cta_example_slot_id' ) && function_exists( 'wi_woo_cta_example_row_is_ours' ) && (string) $cta_id === (string) wi_woo_cta_example_slot_id() ) {
        $_wi_example_wd = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
        $_wi_example_stored = ( is_object( $_wi_example_wd ) && !empty( $_wi_example_wd->live_ctas[$cta_id] ) ? $_wi_example_wd->live_ctas[$cta_id] : null );
        if ( !wi_woo_cta_example_row_is_ours( $_wi_example_stored ) ) {
            wp_send_json_success( array(
                'message'        => __( 'This is the built-in example offer. It is not part of your webinar data and has nothing to switch — write your own offer and it replaces it.', 'webinar-ignition' ),
                'cta_id'         => $cta_id,
                'new_state'      => 'on',
                'wi_woo_example' => true,
            ) );
        }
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
    if ( function_exists( 'wi_invalidate_cta_poll_response_cache' ) ) {
        wi_invalidate_cta_poll_response_cache( $ID );
    } elseif ( function_exists( 'wi_invalidate_global_hash_cache' ) ) {
        wi_invalidate_global_hash_cache( $ID );
    }
    if ( function_exists( 'wi_node_get_cta_updated_url' ) && function_exists( 'wi_node_cta_broadcast_body' ) && (!function_exists( 'wi_node_third_party_enabled' ) || wi_node_third_party_enabled()) ) {
        // #CTA-Inhalt-eine-Tuer (Tobias 2026-11-12): the relay is the ONLY door for CTA content,
        // for host and participant alike, and this toggle push therefore carries the CONTENT of the
        // toggled offer in the same built shape the poll answers with (showHTML + hash, raw
        // `response` dropped). Before this, the browser answered the clicker with the RAW rows and
        // the client drew an empty offer from the missing `showHTML`, measured 2026-11-12 on
        // wp2leads.com, webinar 27: the host saw a blank CTA 5, a CTA 3 with only its button and an
        // empty CTA 8 popup, while participants had the full offer from the Node push. Same fix the
        // save path got on 2026-10-08 (see the FUND note near line 4500); the toggle path was
        // forgotten there.
        // Answer the click FIRST, then build and push. Measured 2026-11-12 on the staging host:
        // building this row takes 126 ms warm and 483 ms cold on a webinar with 13 offers. Done
        // inline, the host's tile and his buttons would wait for that on every click. The work
        // itself stays in this request either way; only the reply goes out before it, so the room
        // flips at once and the content follows through the same door.
        $wi_cta_toggle_push = function () use(
            $ID,
            $results,
            $toggle_revision,
            $cta_id,
            $new_state,
            $client_id,
            $cta_position
        ) {
            $wi_cta_broadcast_extra = array(
                'action'           => 'cta_toggle_changed',
                'cta_id'           => $cta_id,
                'new_state'        => $new_state,
                'origin_client_id' => $client_id,
                'toggle_revision'  => $toggle_revision,
                'cta_position'     => $cta_position,
            );
            if ( function_exists( 'wi_build_live_ctas_payload_shared' ) ) {
                $wi_cta_broadcast_built = wi_build_live_ctas_payload_shared(
                    $ID,
                    $results,
                    $toggle_revision,
                    1 === (int) get_option( 'webinarignition_100ms_language_switch_visible_' . (int) $ID, 1 ),
                    1 === (int) get_option( 'webinarignition_live_qa_visible_' . (int) $ID, 0 )
                );
                if ( is_array( $wi_cta_broadcast_built ) && !empty( $wi_cta_broadcast_built['live_ctas'][$cta_id] ) && is_array( $wi_cta_broadcast_built['live_ctas'][$cta_id] ) ) {
                    $wi_row = $wi_cta_broadcast_built['live_ctas'][$cta_id];
                    // ONE row, not the whole set. Measured 2026-11-12 against rt.webinarignition.com:
                    // the relay refuses any body above 100 KiB (102.400 bytes took the request, 102.500
                    // answered 500). A webinar with 13 offers builds 115 KB, so a full snapshot cannot
                    // travel at all, while the toggled offer alone is a few KB. The row is built by the
                    // SAME builder the poll uses, so host and participant still read one source.
                    // A row without `hash` did not go through the build (an offer that is off AND has
                    // no content). Nothing to show there: leave the content out, the state still travels.
                    if ( isset( $wi_row['hash'] ) ) {
                        // Safety margin below the relay limit: a single offer may itself carry a lot
                        // of HTML. Over the cap the content stays out; the room then says the content
                        // did not arrive and the 30 s poll brings it. Honest, never a 500.
                        if ( strlen( (string) wp_json_encode( $wi_row ) ) <= 48000 ) {
                            $wi_cta_broadcast_extra['cta'] = $wi_row;
                        }
                    }
                }
            }
            $data = wi_node_cta_broadcast_body( $ID, $wi_cta_broadcast_extra );
            $headers = ( function_exists( 'wi_node_realtime_json_headers' ) ? wi_node_realtime_json_headers() : array(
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
        };
        // Priority 999: WordPress closes its output buffers at the start of shutdown, so the answer
        // is complete when the connection goes. Hosts without fastcgi_finish_request (LiteSpeed,
        // IIS, mod_php) take the same closure right here, so the push never depends on the SAPI.
        if ( function_exists( 'fastcgi_finish_request' ) ) {
            add_action( 'shutdown', function () use($wi_cta_toggle_push) {
                if ( function_exists( 'session_write_close' ) ) {
                    session_write_close();
                }
                fastcgi_finish_request();
                $wi_cta_toggle_push();
            }, 999 );
        } else {
            $wi_cta_toggle_push();
        }
    }
    // No CTA content in this answer (Tobias 2026-11-12): the relay push above is the one door for
    // content, so the browser must not rebuild anything from raw rows. Answer the switch itself.
    wp_send_json_success( array(
        'message'         => 'CTA state updated successfully',
        'cta_id'          => $cta_id,
        'new_state'       => $new_state,
        'toggle_revision' => $toggle_revision,
        'client_id'       => $client_id,
        'cta_position'    => $cta_position,
    ) );
}

// SECURITY: nopriv removed — admin-only endpoint.
// #CTA-zwei Teil 1b (2026-10-02, Tobias): "Die Pfeile sind in der Admin-Bar, die Chips sind
// untergewandert in den CTA … Sie haben die Websocket-Anbindung und die globalen
// Vorwärts-/Zurück-/Chip-Funktionen. Und das wird genau beim Teilnehmer ausgespielt." The host's
// arrow/chip click writes WHICH stage of a staged offer is on screen:
// live_ctas[$slot]['active_stage'] = index. ONE field, nothing else — air_toggle and every offer
// address stay untouched. The same Node push as the on/off toggle (inc/callback.php:7295) carries
// the new stage to every participant as `action => 'stage_changed'`; the poll path carries the very
// same field because the stored live_ctas row travels into the payload untouched.
add_action( 'wp_ajax_webinarignition_update_cta_stage', 'webinarignition_update_cta_stage' );
function webinarignition_update_cta_stage() {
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
    $active_stage = ( isset( $_REQUEST['active_stage'] ) ? (int) wp_unslash( $_REQUEST['active_stage'] ) : -1 );
    $client_id = ( isset( $_REQUEST['client_id'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['client_id'] ) ) : '' );
    if ( $active_stage < 0 ) {
        wp_send_json_error( array(
            'message' => 'Invalid stage',
        ) );
    }
    // The built-in WooCommerce example carries no stored row (same guard as update_cta_state above):
    // an arrow/chip click on that example has nothing to write, and answering "CTA ID not found"
    // would read like a defect in the host's own room. The example is a single offer, so it has no
    // stage control anyway — answer honestly and change nothing.
    if ( function_exists( 'wi_woo_cta_example_slot_id' ) && function_exists( 'wi_woo_cta_example_row_is_ours' ) && (string) $cta_id === (string) wi_woo_cta_example_slot_id() ) {
        $_wi_example_wd = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
        $_wi_example_stored = ( is_object( $_wi_example_wd ) && !empty( $_wi_example_wd->live_ctas[$cta_id] ) ? $_wi_example_wd->live_ctas[$cta_id] : null );
        if ( !wi_woo_cta_example_row_is_ours( $_wi_example_stored ) ) {
            wp_send_json_success( array(
                'message'        => __( 'This is the built-in example offer. It is not part of your webinar data and has nothing to switch — write your own offer and it replaces it.', 'webinar-ignition' ),
                'cta_id'         => $cta_id,
                'active_stage'   => 0,
                'wi_woo_example' => true,
            ) );
        }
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
    $previous_stage = ( isset( $results->live_ctas[$cta_id]['active_stage'] ) ? (int) $results->live_ctas[$cta_id]['active_stage'] : 0 );
    $results->live_ctas[$cta_id]['active_stage'] = $active_stage;
    $updated = update_option( 'webinarignition_campaign_' . $ID, $results );
    if ( !$updated && $previous_stage !== (int) $active_stage ) {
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
        'active_stage'    => (int) $active_stage,
        'toggle_revision' => $toggle_revision,
    ), false );
    // #CTA-zwei Teil 1b: the stage lives in live_ctas and therefore in the global hash — the poll
    // short-circuit (`wi_poll_hash`) must notice it even when the Node push is switched off. Prefer
    // the hash invalidation (it clears the per-lead poll cache AND the shared payload cache too).
    if ( function_exists( 'wi_invalidate_global_hash_cache' ) ) {
        wi_invalidate_global_hash_cache( $ID );
    } elseif ( function_exists( 'wi_invalidate_cta_poll_response_cache' ) ) {
        wi_invalidate_cta_poll_response_cache( $ID );
    }
    if ( function_exists( 'wi_node_get_cta_updated_url' ) && function_exists( 'wi_node_cta_broadcast_body' ) && (!function_exists( 'wi_node_third_party_enabled' ) || wi_node_third_party_enabled()) ) {
        $data = wi_node_cta_broadcast_body( $ID, array(
            'action'           => 'stage_changed',
            'cta_id'           => $cta_id,
            'active_stage'     => (int) $active_stage,
            'origin_client_id' => $client_id,
            'toggle_revision'  => $toggle_revision,
            'cta_position'     => $cta_position,
        ) );
        $headers = ( function_exists( 'wi_node_realtime_json_headers' ) ? wi_node_realtime_json_headers() : array(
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
    // Same rule as webinarignition_update_cta_state() above: no raw rows in the answer. This
    // endpoint carries ONE field, `active_stage`; the stored row travels to every client inside
    // the stage_changed push and the poll payload.
    wp_send_json_success( array(
        'message'         => 'CTA stage updated successfully',
        'cta_id'          => $cta_id,
        'active_stage'    => (int) $active_stage,
        'toggle_revision' => $toggle_revision,
        'client_id'       => $client_id,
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

/**
 * Resolve plugin pretty-name from a PHP file under WP_PLUGIN_DIR.
 *
 * @param string $file Absolute path.
 * @return string
 */
function wi_gutenberg_plugin_label_from_file(  $file  ) {
    $file = wp_normalize_path( (string) $file );
    $plugin_dir = wp_normalize_path( WP_PLUGIN_DIR );
    if ( '' === $file || 0 !== strpos( $file, $plugin_dir . '/' ) ) {
        return '';
    }
    $rel = ltrim( substr( $file, strlen( $plugin_dir ) ), '/' );
    $parts = explode( '/', $rel );
    if ( empty( $parts[0] ) ) {
        return '';
    }
    $main = $parts[0] . '/' . $parts[0] . '.php';
    if ( count( $parts ) >= 2 ) {
        $main = $parts[0] . '/' . $parts[1];
        // Prefer plugin root main file when possible.
        $candidates = array($parts[0] . '/' . $parts[0] . '.php');
        if ( !function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        foreach ( get_plugins() as $basename => $data ) {
            if ( 0 === strpos( $basename, $parts[0] . '/' ) ) {
                $name = ( isset( $data['Name'] ) ? (string) $data['Name'] : '' );
                if ( '' !== $name ) {
                    return $name;
                }
            }
        }
    }
    return $parts[0];
}

/**
 * Resolve theme pretty-name from a PHP file under a theme root (#A1111).
 *
 * @param string $file Absolute path.
 * @return string
 */
function wi_gutenberg_theme_label_from_file(  $file  ) {
    $file = wp_normalize_path( (string) $file );
    if ( '' === $file || !function_exists( 'get_theme_root' ) ) {
        return '';
    }
    $roots = array(get_theme_root());
    if ( !empty( $GLOBALS['wp_theme_directories'] ) && is_array( $GLOBALS['wp_theme_directories'] ) ) {
        $roots = array_merge( $roots, $GLOBALS['wp_theme_directories'] );
    }
    foreach ( array_unique( array_filter( array_map( 'wp_normalize_path', $roots ) ) ) as $root ) {
        if ( 0 !== strpos( $file, $root . '/' ) ) {
            continue;
        }
        $parts = explode( '/', ltrim( substr( $file, strlen( $root ) ), '/' ) );
        if ( empty( $parts[0] ) ) {
            continue;
        }
        $theme = wp_get_theme( $parts[0] );
        if ( $theme->exists() && '' !== (string) $theme->get( 'Name' ) ) {
            return (string) $theme->get( 'Name' );
        }
        return $parts[0];
    }
    return '';
}

/**
 * Detailed plugin/theme culprits hooking Gutenberg disable filters (best-effort attribution, #A1111).
 *
 * @param string[]|null $tags Filter tags to inspect (default: all editor-disable tags).
 * @return array<int,array{label:string,type:string,tag:string}>
 */
function wi_gutenberg_filter_culprits_detailed(  $tags = null  ) {
    global $wp_filter;
    $culprits = array();
    if ( null === $tags ) {
        $tags = array('use_block_editor_for_post_type', 'use_block_editor_for_post', 'replace_editor');
    }
    foreach ( (array) $tags as $tag ) {
        if ( empty( $wp_filter[$tag] ) || !$wp_filter[$tag] instanceof WP_Hook ) {
            continue;
        }
        foreach ( $wp_filter[$tag]->callbacks as $callbacks ) {
            foreach ( $callbacks as $cb ) {
                $fn = ( isset( $cb['function'] ) ? $cb['function'] : null );
                if ( !$fn ) {
                    continue;
                }
                if ( is_string( $fn ) && 0 === strpos( $fn, 'wi_' ) ) {
                    continue;
                }
                if ( is_array( $fn ) && isset( $fn[0] ) && is_string( $fn[0] ) && 0 === strpos( $fn[0], 'wi_' ) ) {
                    continue;
                }
                $file = '';
                try {
                    if ( is_array( $fn ) && is_object( $fn[0] ) ) {
                        $ref = new ReflectionMethod($fn[0], $fn[1]);
                        $file = (string) $ref->getFileName();
                    } elseif ( is_array( $fn ) && is_string( $fn[0] ) ) {
                        $ref = new ReflectionMethod($fn[0], $fn[1]);
                        $file = (string) $ref->getFileName();
                    } elseif ( is_string( $fn ) && function_exists( $fn ) ) {
                        $ref = new ReflectionFunction($fn);
                        $file = (string) $ref->getFileName();
                    } elseif ( $fn instanceof Closure ) {
                        $ref = new ReflectionFunction($fn);
                        $file = (string) $ref->getFileName();
                    }
                } catch ( Exception $e ) {
                    $file = '';
                }
                if ( '' === $file ) {
                    continue;
                }
                // Skip WordPress core.
                $norm = wp_normalize_path( $file );
                if ( false !== strpos( $norm, wp_normalize_path( ABSPATH . 'wp-includes/' ) ) || false !== strpos( $norm, wp_normalize_path( ABSPATH . 'wp-admin/' ) ) ) {
                    continue;
                }
                $label = wi_gutenberg_plugin_label_from_file( $file );
                $type = 'plugin';
                if ( '' === $label ) {
                    $theme_name = wi_gutenberg_theme_label_from_file( $file );
                    if ( '' !== $theme_name ) {
                        $type = 'theme';
                        /* translators: %s: theme name */
                        $label = sprintf( __( '%s (theme)', 'webinar-ignition' ), $theme_name );
                    }
                }
                if ( '' !== $label && !isset( $culprits[$label] ) ) {
                    $culprits[$label] = array(
                        'label' => $label,
                        'type'  => $type,
                        'tag'   => $tag,
                    );
                }
            }
        }
    }
    return array_values( $culprits );
}

/**
 * List plugin/theme names that hook Gutenberg disable filters (best-effort attribution).
 *
 * @return string[]
 */
function wi_gutenberg_disabled_filter_culprits() {
    $labels = array();
    foreach ( wi_gutenberg_filter_culprits_detailed() as $culprit ) {
        $labels[$culprit['label']] = true;
    }
    return array_keys( $labels );
}

/**
 * True when a culprit row is a page builder or theme (vs a Classic-Editor-style plugin) (#A1111).
 *
 * @param array{label:string,type:string} $culprit Culprit row from wi_gutenberg_filter_culprits_detailed().
 * @return bool
 */
function wi_gutenberg_culprit_is_builder_or_theme(  $culprit  ) {
    if ( !is_array( $culprit ) ) {
        return false;
    }
    if ( isset( $culprit['type'] ) && 'theme' === $culprit['type'] ) {
        return true;
    }
    $label = ( isset( $culprit['label'] ) ? (string) $culprit['label'] : '' );
    if ( '' === $label ) {
        return false;
    }
    $needles = array(
        'optimizepress',
        'optimize press',
        'elementor',
        'divi',
        'beaver',
        'oxygen',
        'brizy',
        'thrive',
        'bakery',
        'avada',
        'fusion',
        'bricks',
        'breakdance',
        'seedprod',
        'cornerstone',
        'builder'
    );
    foreach ( $needles as $needle ) {
        if ( false !== stripos( $label, $needle ) ) {
            return true;
        }
    }
    return false;
}

/**
 * Split culprits into Classic-Editor-style plugins vs page builders/themes (#A1111).
 *
 * @param string[]|null $tags Filter tags to inspect (default: all editor-disable tags).
 * @return array{classic:string[],builder:string[]}
 */
function wi_gutenberg_culprit_split(  $tags = null  ) {
    $classic = array();
    $builder = array();
    foreach ( wi_gutenberg_filter_culprits_detailed( $tags ) as $culprit ) {
        if ( wi_gutenberg_culprit_is_builder_or_theme( $culprit ) ) {
            $builder[$culprit['label']] = true;
        } else {
            $classic[$culprit['label']] = true;
        }
    }
    return array(
        'classic' => array_keys( $classic ),
        'builder' => array_keys( $builder ),
    );
}

/**
 * Shared Gutenberg-disabled state for admin + frontend notices (#A1105).
 *
 * @return array{disabled:bool,culprits:string[],is_optimizepress:bool,primary:string}
 */
function wi_gutenberg_pages_editor_state() {
    $disabled = true;
    if ( function_exists( 'use_block_editor_for_post_type' ) ) {
        $disabled = !use_block_editor_for_post_type( 'page' );
    }
    $culprits = array();
    $is_op = false;
    if ( $disabled ) {
        $culprits = wi_gutenberg_disabled_filter_culprits();
        if ( class_exists( 'OPBuilder\\Providers\\BuilderBootstrap' ) ) {
            $is_op = true;
        }
        if ( function_exists( 'wi_list_active_page_builders' ) && in_array( 'optimizepress', wi_list_active_page_builders(), true ) ) {
            $is_op = true;
        }
        foreach ( $culprits as $name ) {
            if ( false !== stripos( $name, 'optimizepress' ) || false !== stripos( $name, 'optimize press' ) || 0 === stripos( $name, 'op ' ) ) {
                $is_op = true;
                break;
            }
        }
        if ( $is_op ) {
            $has_op_label = false;
            foreach ( $culprits as $name ) {
                if ( false !== stripos( $name, 'optimize' ) ) {
                    $has_op_label = true;
                    break;
                }
            }
            if ( !$has_op_label ) {
                array_unshift( $culprits, 'OptimizePress' );
            }
        }
    }
    $primary = '';
    if ( !empty( $culprits ) ) {
        $primary = (string) $culprits[0];
    } elseif ( $disabled ) {
        $primary = __( 'an unknown plugin or filter', 'webinar-ignition' );
    }
    return array(
        'disabled'         => (bool) $disabled,
        'culprits'         => $culprits,
        'is_optimizepress' => (bool) $is_op,
        'primary'          => $primary,
    );
}

/**
 * True when the page is an OptimizePress canvas landing (OP primary; leftover shortcodes in post_content ignored).
 * Hybrid rule: OP only for pure landings (no Gutenberg block document).
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function wi_admin_post_is_optimizepress_landing(  $post_id  ) {
    $post_id = absint( $post_id );
    if ( $post_id <= 0 ) {
        return false;
    }
    if ( '1' !== (string) get_post_meta( $post_id, '_op3_mode', true ) ) {
        return false;
    }
    $data = get_post_meta( $post_id, '_op3_data', true );
    if ( empty( $data ) ) {
        return false;
    }
    $content = (string) get_post_field( 'post_content', $post_id );
    // Gutenberg document → WI/GB surface, not a pure OP landing.
    if ( '' !== $content && false !== strpos( $content, '<!-- wp:' ) ) {
        return false;
    }
    return true;
}

/**
 * True when the edited page is a WI shortcode / GB-SC surface (hybrid rule: edit in WP, not OP).
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function wi_admin_post_is_wi_shortcode_surface(  $post_id  ) {
    $post_id = absint( $post_id );
    if ( $post_id <= 0 ) {
        return false;
    }
    // Pure OP landings stay OP-primary even if stale WI shortcode meta remains.
    if ( wi_admin_post_is_optimizepress_landing( $post_id ) ) {
        return false;
    }
    if ( get_post_meta( $post_id, 'webinarignition_has_sc_page', true ) ) {
        return true;
    }
    $mode = (string) get_post_meta( $post_id, '_wi_page_mode', true );
    if ( function_exists( 'wi_is_gb_sc_mode' ) && wi_is_gb_sc_mode( $mode ) ) {
        return true;
    }
    if ( in_array( $mode, array('gb_sc_custom', 'gb_sc', 'gutenberg'), true ) ) {
        return true;
    }
    $shortcodes = get_post_meta( $post_id, '_wi_page_shortcodes', true );
    if ( is_array( $shortcodes ) && !empty( $shortcodes ) ) {
        return true;
    }
    $content = (string) get_post_field( 'post_content', $post_id );
    if ( '' === $content ) {
        return false;
    }
    if ( function_exists( 'has_shortcode' ) ) {
        if ( has_shortcode( $content, 'wi_webinar_block' ) || has_shortcode( $content, 'wi_grid' ) || has_shortcode( $content, 'webinarignition' ) ) {
            return true;
        }
    }
    return false !== stripos( $content, '[wi_webinar_block' ) || false !== stripos( $content, '[wi_grid' ) || false !== stripos( $content, '[webinarignition' );
}

function wi_gutenberg_disabled_notice() {
    // Only show to admins
    if ( !current_user_can( 'manage_options' ) ) {
        return;
    }
    if ( !is_admin() ) {
        return;
    }
    $state = wi_gutenberg_pages_editor_state();
    $split = wi_gutenberg_culprit_split();
    // #A1111 Message 2: page builder/theme took over THIS page (not sitewide Classic Editor).
    wi_gutenberg_builder_takeover_notice( $state, $split );
    // #A1111 Message 1: sitewide Gutenberg off (Classic Editor / Disable Gutenberg) - last-week red notice.
    if ( empty( $state['disabled'] ) ) {
        return;
    }
    // Pure builder/theme sitewide attribution without Classic plugins → skip Classic notice.
    if ( empty( $split['classic'] ) && (!empty( $split['builder'] ) || !empty( $state['is_optimizepress'] )) ) {
        return;
    }
    $plugins_link = admin_url( 'plugins.php?s=classic&plugin_status=all' );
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

if ( !defined( 'WI_GB_BUILDER_NOTICE_DISMISSED_META' ) ) {
    define( 'WI_GB_BUILDER_NOTICE_DISMISSED_META', '_wi_gb_builder_notice_dismissed' );
}
/**
 * Notice when a page builder or theme takes over a single page's editor (#A1111).
 * Separate from the Classic Editor sitewide notice. No "Edit with builder" CTA (builder already has one).
 *
 * @param array $state Result of wi_gutenberg_pages_editor_state().
 * @param array $split Result of wi_gutenberg_culprit_split().
 */
function wi_gutenberg_builder_takeover_notice(  $state, $split  ) {
    $screen = ( function_exists( 'get_current_screen' ) ? get_current_screen() : null );
    if ( !$screen || 'post' !== $screen->base || 'page' !== $screen->post_type ) {
        return;
    }
    $post_id = ( isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0 );
    if ( $post_id <= 0 ) {
        return;
    }
    /*
     * 2026-10-21 (Michael): this notice explains a normal state (an OptimizePress page opened in
     * the normal editor). Shown on every visit without a way to close it, it costs a block of the
     * working screen and trains people to ignore notices. So: one line, dismissible, and the
     * dismissal is remembered per user.
     */
    if ( get_user_meta( get_current_user_id(), WI_GB_BUILDER_NOTICE_DISMISSED_META, true ) ) {
        return;
    }
    $op_recoverable = '1' === (string) get_post_meta( $post_id, '_op3_mode', true );
    $post = get_post( $post_id );
    $post_blocked = $post && function_exists( 'use_block_editor_for_post' ) && !use_block_editor_for_post( $post );
    $type_ok = function_exists( 'use_block_editor_for_post_type' ) && use_block_editor_for_post_type( 'page' );
    // Per-page takeover: OP mode, or this page blocked while sitewide Gutenberg can still be on,
    // or builder/theme culprits while Classic Editor is not the sitewide cause.
    $builder_only_sitewide = empty( $split['classic'] ) && (!empty( $split['builder'] ) || !empty( $state['is_optimizepress'] ));
    $show = $op_recoverable || $post_blocked && ($type_ok || $builder_only_sitewide) || $builder_only_sitewide && !empty( $state['disabled'] );
    if ( !$show ) {
        return;
    }
    // Prefer OP when this page is in OptimizePress mode (other builders may also hook filters).
    if ( $op_recoverable || !empty( $state['is_optimizepress'] ) ) {
        $label = 'OptimizePress';
    } else {
        $page_split = wi_gutenberg_culprit_split( array('use_block_editor_for_post', 'replace_editor') );
        $culprits = ( !empty( $page_split['builder'] ) ? $page_split['builder'] : (( isset( $split['builder'] ) ? $split['builder'] : array() )) );
        if ( !empty( $culprits ) ) {
            $label = (string) $culprits[0];
        } else {
            $label = __( 'Your page builder or theme', 'webinar-ignition' );
        }
    }
    $recover_url = '';
    if ( $op_recoverable && current_user_can( 'edit_post', $post_id ) ) {
        $recover_url = wp_nonce_url( admin_url( 'admin-post.php?action=wi_op_back_to_wp_editor&post_id=' . $post_id ), 'wi_op_back_to_wp_editor_' . $post_id );
    }
    $dismiss_url = wp_nonce_url( admin_url( 'admin-post.php?action=wi_dismiss_builder_takeover_notice&post_id=' . $post_id ), 'wi_dismiss_builder_takeover_notice_' . $post_id );
    ?>
	<div class="notice notice-info">
		<p>
			<strong><?php 
    esc_html_e( 'WebinarIgnition', 'webinar-ignition' );
    ?>:</strong>
			<?php 
    echo esc_html( sprintf( 
        /* translators: %s: page builder or theme name */
        __( '%s turned off the WordPress block editor (Gutenberg) for this page.', 'webinar-ignition' ),
        $label
     ) );
    ?>
			<?php 
    echo esc_html( sprintf( 
        /* translators: %s: page builder or theme name */
        __( 'Keep going in %s with its own Edit button. Shortcodes can still show on the live page (for example via Custom HTML). In the block editor your shortcode layout stays clear (for example in columns).', 'webinar-ignition' ),
        $label
     ) );
    ?>
			<?php 
    if ( $recover_url ) {
        ?>
				<a class="button button-small" href="<?php 
        echo esc_url( $recover_url );
        ?>" style="margin-left:8px;vertical-align:baseline;"><?php 
        esc_html_e( 'Recover to WordPress block editor', 'webinar-ignition' );
        ?></a>
			<?php 
    }
    ?>
			<a href="<?php 
    echo esc_url( $dismiss_url );
    ?>" style="margin-left:10px;white-space:nowrap;"><?php 
    esc_html_e( 'Dismiss', 'webinar-ignition' );
    ?></a>
		</p>
	</div>
	<?php 
}

/**
 * Remember, per user, that the builder-takeover notice was read.
 */
function wi_dismiss_builder_takeover_notice_handler() {
    if ( !is_user_logged_in() ) {
        wp_die( esc_html__( 'You need to be logged in.', 'webinar-ignition' ), 403 );
    }
    $post_id = ( isset( $_GET['post_id'] ) ? absint( wp_unslash( $_GET['post_id'] ) ) : 0 );
    check_admin_referer( 'wi_dismiss_builder_takeover_notice_' . $post_id );
    update_user_meta( get_current_user_id(), WI_GB_BUILDER_NOTICE_DISMISSED_META, 1 );
    $redirect = ( $post_id > 0 && current_user_can( 'edit_post', $post_id ) ? get_edit_post_link( $post_id, 'raw' ) : '' );
    wp_safe_redirect( ( $redirect ? $redirect : admin_url() ) );
    exit;
}

add_action( 'admin_post_wi_dismiss_builder_takeover_notice', 'wi_dismiss_builder_takeover_notice_handler' );
/**
 * Switch OptimizePress page mode back to WordPress editor (_op3_mode = 0).
 */
function wi_op_back_to_wp_editor_handler() {
    if ( !is_user_logged_in() ) {
        wp_die( esc_html__( 'You need to be logged in.', 'webinar-ignition' ), 403 );
    }
    $post_id = ( isset( $_GET['post_id'] ) ? absint( wp_unslash( $_GET['post_id'] ) ) : 0 );
    if ( $post_id <= 0 || !current_user_can( 'edit_post', $post_id ) ) {
        wp_die( esc_html__( 'You cannot edit this page.', 'webinar-ignition' ), 403 );
    }
    check_admin_referer( 'wi_op_back_to_wp_editor_' . $post_id );
    update_post_meta( $post_id, '_op3_mode', 0 );
    $redirect = get_edit_post_link( $post_id, 'raw' );
    if ( !$redirect ) {
        $redirect = admin_url( 'post.php?post=' . $post_id . '&action=edit' );
    }
    wp_safe_redirect( $redirect );
    exit;
}

add_action( 'admin_post_wi_op_back_to_wp_editor', 'wi_op_back_to_wp_editor_handler' );
add_action( 'admin_notices', 'wi_gutenberg_disabled_notice' );
// FRONTEND WARNING - positioned below admin bar
function wi_gutenberg_frontend_warning_head() {
    if ( !current_user_can( 'manage_options' ) ) {
        return;
    }
    $state = wi_gutenberg_pages_editor_state();
    if ( empty( $state['disabled'] ) ) {
        return;
    }
    // Builder/theme hosts (OptimizePress etc.): no red frontend banner (#A1111 page-edit notice explains).
    $split = wi_gutenberg_culprit_split();
    if ( empty( $split['classic'] ) && (!empty( $split['builder'] ) || !empty( $state['is_optimizepress'] )) ) {
        return;
    }
    $primary = ( !empty( $split['classic'] ) ? (string) $split['classic'][0] : (( isset( $state['primary'] ) ? (string) $state['primary'] : '' )) );
    $plugins_link = admin_url( 'plugins.php?s=classic&plugin_status=all' );
    $msg = sprintf( 
        /* translators: %s: plugin name that disabled the block editor */
        __( 'The block editor (Gutenberg) is disabled for pages (detected: %s). This webinar page may not display correctly.', 'webinar-ignition' ),
        $primary
     );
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
    echo esc_js( __( 'WebinarIgnition Warning (Admin Only)', 'webinar-ignition' ) );
    ?>:</strong> <?php 
    echo esc_js( $msg );
    ?> <a href="<?php 
    echo esc_url( $plugins_link );
    ?>" target="_blank"><?php 
    echo esc_js( __( 'Fix This Now', 'webinar-ignition' ) );
    ?></a>';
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

// #HostWPUser: search WP users for the "Webinar Host(s)" picker. Matches display
// name, email, login and nicename, plus first/last name, so a host can be found by
// whatever the admin remembers. Empty term returns the first 20 users.
add_action( 'wp_ajax_webinarignition_search_wp_users', 'webinarignition_search_wp_users' );
function webinarignition_search_wp_users() {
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
    $term = ( isset( $_POST['term'] ) ? sanitize_text_field( wp_unslash( $_POST['term'] ) ) : '' );
    if ( '' !== $term ) {
        // Two paths, merged by hand: WP_User_Query ANDs its 'search' with a meta_query, so
        // the core columns and the first/last-name meta cannot be ORed in a single call.
        // Mirrors WI_Capability_Kernel::tool_wp_user_search(), which serves the same search
        // to the Mini-Agent.
        $found = array();
        $by_columns = get_users( array(
            'number'         => 20,
            'search'         => '*' . $term . '*',
            'search_columns' => array(
                'display_name',
                'user_email',
                'user_login',
                'user_nicename'
            ),
        ) );
        foreach ( (array) $by_columns as $user ) {
            if ( $user instanceof WP_User ) {
                $found[(int) $user->ID] = $user;
            }
        }
        $by_meta = get_users( array(
            'number'     => 20,
            'meta_query' => array(
                'relation' => 'OR',
                array(
                    'key'     => 'first_name',
                    'value'   => $term,
                    'compare' => 'LIKE',
                ),
                array(
                    'key'     => 'last_name',
                    'value'   => $term,
                    'compare' => 'LIKE',
                ),
            ),
        ) );
        foreach ( (array) $by_meta as $user ) {
            if ( $user instanceof WP_User ) {
                $found[(int) $user->ID] = $user;
            }
        }
        $users = array_values( $found );
        usort( $users, static function ( $a, $b ) {
            return strcasecmp( (string) $a->display_name, (string) $b->display_name );
        } );
        $users = array_slice( $users, 0, 20 );
    } else {
        $users = get_users( array(
            'number'  => 20,
            'orderby' => 'display_name',
            'order'   => 'ASC',
        ) );
    }
    $result = array();
    foreach ( $users as $user ) {
        $result[] = array(
            'id'          => (int) $user->ID,
            'name'        => (string) $user->display_name,
            'email'       => (string) $user->user_email,
            'avatar'      => get_avatar_url( $user->ID, array(
                'size' => 32,
            ) ),
            'avatar_full' => get_avatar_url( $user->ID, array(
                'size'    => 96,
                'default' => '404',
            ) ),
        );
    }
    wp_send_json_success( $result );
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
    wp_send_json_success( webinarignition_set_qa_status( $webinar_data, $status ) );
}

/**
 * Turn the live Q&A on or off for a campaign.
 *
 * Shared by the wp-admin live console toggle (webinarignition_set_q_a_status) and the capability
 * kernel tool wi_set_qa_status. The logic is byte-for-byte the old inline block.
 *
 * @param object $webinar_data Campaign data.
 * @param string $status       'hide' or 'show'.
 * @return array{webinar_qa:string,status:string}
 */
function webinarignition_set_qa_status(  $webinar_data, $status  ) {
    $webinar_id = absint( $webinar_data->id );
    if ( 'hide' === $status ) {
        $webinar_data->enable_qa = 'no';
        update_option( 'webinarignition_campaign_' . $webinar_id, $webinar_data );
        return array(
            'webinar_qa' => '1849',
            'status'     => $webinar_data->enable_qa,
        );
    } else {
        $webinar_data->enable_qa = 'yes';
        update_option( 'webinarignition_campaign_' . $webinar_id, $webinar_data );
        return array(
            'webinar_qa' => '1853',
            'status'     => $webinar_data->enable_qa,
        );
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
    $params = array(
        'webinarId'        => absint( filter_input( INPUT_POST, 'webinarId', FILTER_SANITIZE_NUMBER_INT ) ),
        'attendeeEmail'    => ( isset( $_POST['attendeeEmail'] ) ? wp_unslash( $_POST['attendeeEmail'] ) : '' ),
        'answer'           => ( isset( $_POST['answer'] ) ? $_POST['answer'] : '' ),
        'attendeeQuestion' => filter_input( INPUT_POST, 'attendeeQuestion' ),
        'subject'          => filter_input( INPUT_POST, 'subject' ),
        'answerText'       => filter_input( INPUT_POST, 'answerText' ),
        'questionId'       => filter_input( INPUT_POST, 'questionId' ),
        'supportId'        => filter_input( INPUT_POST, 'supportId' ),
        'supportName'      => filter_input( INPUT_POST, 'supportName' ),
        'emailQAEnabled'   => filter_input( INPUT_POST, 'emailQAEnabled' ),
    );
    $result = webinarignition_answer_attendee_question_core( $params );
    if ( !empty( $result['__held'] ) ) {
        wp_send_json_error( array(
            'code'   => 'held',
            'holder' => $result['__holder'],
        ) );
    }
    if ( !empty( $result['__error'] ) ) {
        wp_send_json_error( array(
            'message' => $result['__error'],
        ), $result['__status'] );
    }
    wp_send_json_success();
}

/**
 * Email the host's answer to one attendee question (live console moderation): marks the question
 * done, creates the answer thread, emails the attendee and pushes the node signal.
 *
 * Shared by the wp-admin live console (webinarignition_answer_attendee_question) and the capability
 * kernel tool wi_answer_question. The logic is byte-for-byte the old inline block.
 *
 * @param array<string,mixed> $p Params: webinarId, attendeeEmail, answer, attendeeQuestion, subject,
 *                               answerText, questionId, supportId, supportName, emailQAEnabled.
 * @return array<string,mixed> {__ok:true} on success, or {__error,__status} / {__held,__holder}.
 */
function webinarignition_answer_attendee_question_core(  $p  ) {
    $webinarId = absint( ( isset( $p['webinarId'] ) ? $p['webinarId'] : 0 ) );
    $attendee_email_raw = ( isset( $p['attendeeEmail'] ) ? $p['attendeeEmail'] : '' );
    $attendeeEmail = sanitize_email( (string) $attendee_email_raw );
    $emailAnswer = wp_kses_post( wp_unslash( (string) (( isset( $p['answer'] ) ? $p['answer'] : '' )) ) );
    if ( function_exists( 'wi_qa_format_answer_email_body' ) ) {
        $emailAnswer = wi_qa_format_answer_email_body( $emailAnswer );
    }
    $attendeeQuestion = sanitize_textarea_field( ( isset( $p['attendeeQuestion'] ) ? $p['attendeeQuestion'] : '' ) );
    $subject = sanitize_text_field( ( isset( $p['subject'] ) ? $p['subject'] : '' ) );
    $answerText = ( isset( $p['answerText'] ) ? $p['answerText'] : '' );
    $questionId = sanitize_text_field( ( isset( $p['questionId'] ) ? $p['questionId'] : '' ) );
    $supportId = sanitize_text_field( ( isset( $p['supportId'] ) ? $p['supportId'] : '' ) );
    $supportName = wi_get_wp_user_public_display_name( $supportId, sanitize_text_field( ( isset( $p['supportName'] ) ? $p['supportName'] : '' ) ) );
    $emailQAEnabled = sanitize_text_field( ( isset( $p['emailQAEnabled'] ) ? $p['emailQAEnabled'] : '' ) );
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinarId );
    if ( !webinarignition_ajax_current_user_can_live_console( $webinar_data ) ) {
        return array(
            '__error'  => 'Insufficient permissions',
            '__status' => 403,
        );
    }
    $existing_question = WebinarignitionQA::webinarigntion_get_question( $questionId );
    if ( !empty( $existing_question ) && 'live' === $existing_question['status'] && 'hold' === ($existing_question['attr4'] ?? '') && (int) ($existing_question['attr2'] ?? 0) !== (int) $supportId ) {
        return array(
            '__held'   => true,
            '__holder' => wi_get_wp_user_public_display_name( (int) ($existing_question['attr2'] ?? 0), $existing_question['attr5'] ?? '' ),
        );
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
            WebinarIgnition_Logs::add( __( 'Support answer email could not be sent, no deliverable address for', 'webinar-ignition' ) . " {$attendeeEmail}", WebinarIgnition_Logs::LIVE_EMAIL );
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
    return array(
        '__ok' => true,
    );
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
    // E-033: sends mail from the host's domain. The key alone is public.
    webinarignition_ajax_require_manage();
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
    $subject = ( isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '' );
    if ( $email_data->webinarid > 0 && '' !== $subject && class_exists( 'WebinarignitionManager' ) ) {
        $wi_test_webinar = WebinarignitionManager::webinarignition_get_webinar_data( $email_data->webinarid );
        if ( is_object( $wi_test_webinar ) ) {
            $wi_test_tf = ( !empty( $wi_test_webinar->time_format ) ? $wi_test_webinar->time_format : get_option( 'time_format', 'H:i' ) );
            // Pruefer 2026-09-15 ({TIME}-Leck): dieser Test-Versand ersetzte nur {DATE} (date_plain)
            // und liess ein Agent-{TIME}/{TZ}/{CALENDAR}/{DATE_ONLY} im Betreff UND im Body wörtlich
            // stehen. Gleiche additive Behandlungen wie die echten Sende-Pfade: datetime_ctx an die
            // Feld-Replacements und wi_mail_apply_datetime_tags auf den Body. {DATE} bleibt byte-identisch.
            $wi_test_date = (string) webinarignition_get_localized_date( $wi_test_webinar );
            $wi_test_time = (string) webinarignition_get_time_tz(
                $wi_test_webinar->webinar_start_time,
                $wi_test_tf,
                $wi_test_webinar->webinar_timezone,
                false,
                true
            );
            $wi_test_dp = trim( wp_strip_all_tags( $wi_test_date . ' ' . $wi_test_time ) );
            $wi_test_ctx = array(
                'date'     => $wi_test_date,
                'time'     => $wi_test_time,
                'tz'       => ( function_exists( 'wi_mail_datetime_tz_label' ) ? wi_mail_datetime_tz_label( $wi_test_webinar, null ) : '' ),
                'calendar' => '',
            );
            $subject = WebinarignitionManager::webinarignition_replace_email_field_placeholders(
                $wi_test_webinar,
                0,
                $subject,
                array(
                    'date_plain'   => $wi_test_dp,
                    'datetime_ctx' => $wi_test_ctx,
                )
            );
            $emailBody = WebinarignitionManager::webinarignition_replace_email_body_placeholders( $wi_test_webinar, 0, $emailBody );
            // Pruefer 2026-09-15 ({DATE}-Leck): der Body-Placeholder-Replacer laesst {DATE}
            // bewusst stehen (EmailManager) — die echten Sende-Pfade ersetzen es selbst. Der
            // Test-Versand tat das nicht und liess {DATE} wörtlich im Posteingang. Gleich
            // behandeln wie die Sende-Pfade: date+time als Block (Test-Kontext hat leeren
            // Kalender -> reiner Datum/Zeit-Text, byte-identisch zum Betreff-date_plain).
            if ( function_exists( 'wi_mail_date_calendar_html_block' ) ) {
                $emailBody = str_replace( '{DATE}', wi_mail_date_calendar_html_block( $wi_test_dp, $wi_test_ctx['calendar'] ), $emailBody );
            }
            if ( function_exists( 'wi_mail_apply_datetime_tags' ) ) {
                $emailBody = wi_mail_apply_datetime_tags( $emailBody, $wi_test_ctx );
            }
            $emailBody = str_replace( array('{FIRSTNAME}', '{LEAD_NAME}', '{NAME}'), array('Test', 'Tester', 'Test'), $emailBody );
        }
    } elseif ( function_exists( 'wi_mail_plain_mail_text' ) && '' !== $subject ) {
        $subject = wi_mail_plain_mail_text( $subject );
    }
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
    $is_100ms = function_exists( 'wi_webinar_uses_100ms_video_integration' ) && wi_webinar_uses_100ms_video_integration( $webinar_data );
    // The go-live cooldown guards the room-time budget too, not just 100ms: on a plan
    // with a room clock the two-hour lock is the whole point of the limit.
    $wi_limit_applies = $is_100ms || function_exists( 'wi_live_room_time_limit_seconds' ) && wi_live_room_time_limit_seconds() > 0;
    if ( $wi_limit_applies && 'live' === $webinar_switch && 'live' !== $old_switch && function_exists( 'wi_live_watch_limit_is_globally_locked' ) && wi_live_watch_limit_is_globally_locked() ) {
        $until = ( function_exists( 'wi_live_watch_limit_get_global_reopen_until' ) ? wi_live_watch_limit_get_global_reopen_until() : 0 );
        $msg = ( function_exists( 'wi_live_watch_limit_blocked_go_live_message_plain' ) ? wi_live_watch_limit_blocked_go_live_message_plain( $until ) : __( 'Live limit reached. New live sessions stay locked across this site for two hours.', 'webinar-ignition' ) );
        wp_send_json_error( array(
            'message' => $msg,
        ), 400 );
    }
    if ( $wi_limit_applies && 'closed' === $old_switch && 'closed' !== $webinar_switch && function_exists( 'wi_live_watch_limit_is_reopen_blocked' ) && wi_live_watch_limit_is_reopen_blocked( (int) $webinarId ) ) {
        $until = ( function_exists( 'wi_live_watch_limit_get_min_closed_until' ) ? wi_live_watch_limit_get_min_closed_until( (int) $webinarId ) : 0 );
        $msg = ( function_exists( 'wi_live_watch_limit_blocked_go_live_message_plain' ) ? wi_live_watch_limit_blocked_go_live_message_plain( $until ) : __( 'This webinar was auto-ended after the live watch limit. It must stay closed for at least two hours before you can change the status again.', 'webinar-ignition' ) );
        wp_send_json_error( array(
            'message' => $msg,
        ), 400 );
    }
    if ( 'replay' === $webinar_switch ) {
        // Self-contained truth (wi_room_replay_has_video() is frontend-only, so the old gate
        // ran empty in admin-ajax and let a replay room open without a recording).
        $wi_replay_ok = ( function_exists( 'wi_mail_notif_campaign_has_replay_video' ) ? wi_mail_notif_campaign_has_replay_video( $webinar_data ) : (( function_exists( 'wi_room_replay_has_video' ) ? wi_room_replay_has_video( $webinar_data ) : true )) );
        if ( !$wi_replay_ok ) {
            wp_send_json_error( array(
                'message' => __( 'Needs a recording added in replay-tab', 'webinar-ignition' ),
            ), 400 );
        }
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
    // The room clock follows the switch: live starts it, countdown/replay pause it,
    // closed ends the broadcast. Plans without a room-time limit never notice this.
    if ( function_exists( 'wi_live_room_clock_on_switch' ) ) {
        wi_live_room_clock_on_switch( (int) $webinarId, $webinar_switch, $old_switch );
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
        // #Wizard-Sprache (THEMA-wi-wp-standard-sprache): the language a host picks in the
        // create wizard must become the webinar's STORED date format. Return the target
        // locale's own core default (short weekday in front, language day/month order) via
        // the same helper every empty-format fallback uses — not a hardcoded 'F j, Y'.
        if ( class_exists( 'WiEventSchedule' ) && !empty( $selected_lng ) ) {
            $date_format = WiEventSchedule::wi_locale_default_format( 'date', $selected_lng );
        } else {
            $date_format = ( 'de_DE' === $selected_lng ? 'D, j. F Y' : 'D, F j, Y' );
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

/**
 * Record an attended-webhook fingerprint on a lead so "attended" can re-fire once per live
 * schedule window while the lifetime event=Yes flag is preserved. Appends history (cap 50),
 * bumps count, stores last-fired datetime + fingerprint.
 *
 * @param int    $lead_id   Numeric lead ID.
 * @param string $meta_type 'live' | 'evergreen'.
 * @param string $fp        Current schedule fingerprint.
 * @return void
 */
function wi_record_attended_fp_meta(  $lead_id, $meta_type, $fp  ) {
    $lead_id = absint( $lead_id );
    $fp = (string) $fp;
    if ( !$lead_id || '' === $fp || !class_exists( 'WebinarignitionLeadsManager' ) ) {
        return;
    }
    $count = (int) (WebinarignitionLeadsManager::webinarignition_get_lead_meta( $lead_id, 'wi_attended_count', $meta_type )['meta_value'] ?? 0);
    $hist_row = WebinarignitionLeadsManager::webinarignition_get_lead_meta( $lead_id, 'wi_attended_history', $meta_type );
    $history = array();
    if ( !empty( $hist_row['meta_value'] ) ) {
        $decoded = json_decode( (string) $hist_row['meta_value'], true );
        if ( is_array( $decoded ) ) {
            $history = $decoded;
        }
    }
    $now = current_time( 'mysql' );
    $history[] = array(
        'fp' => $fp,
        'at' => $now,
    );
    if ( count( $history ) > 50 ) {
        $history = array_slice( $history, -50 );
    }
    WebinarignitionLeadsManager::webinarignition_update_lead_meta(
        $lead_id,
        'wi_attended_fp',
        $fp,
        $meta_type
    );
    WebinarignitionLeadsManager::webinarignition_update_lead_meta(
        $lead_id,
        'wi_attended_count',
        (string) ($count + 1),
        $meta_type
    );
    WebinarignitionLeadsManager::webinarignition_update_lead_meta(
        $lead_id,
        'wi_attended_last',
        $now,
        $meta_type
    );
    WebinarignitionLeadsManager::webinarignition_update_lead_meta(
        $lead_id,
        'wi_attended_history',
        wp_json_encode( $history ),
        $meta_type
    );
}

function webinarignition_update_webinar_lead_status(
    $webinar_type,
    $lead_id,
    $fire_status_hooks = true,
    $allow_event_yes = true
) {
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
        // B2 (2026-11-24): an old, computable hash writes no status unless this browser's own
        // signed cookie proves the same row. Administrators stay allowed.
        if ( 'hash_ID' === $id_column && !wi_lead_write_hash_is_allowed( $data ) ) {
            return false;
        }
        $attended = trim( strtolower( $data->event ) );
        $watched_replay = trim( strtolower( $data->replay ) );
        $status_column_value = 'Yes';
        // Current live schedule fingerprint for attended re-fire gating (Groundhogg etc.).
        $wi_app_id = ( isset( $data->app_id ) ? (int) $data->app_id : 0 );
        $wi_meta_type = ( 'auto' === trim( strtolower( (string) $webinar_type ) ) ? 'evergreen' : 'live' );
        $wi_show_fp = '';
        if ( $wi_app_id && class_exists( 'WebinarignitionManager' ) && function_exists( 'wi_mail_live_schedule_fingerprint' ) ) {
            $wi_wd = WebinarignitionManager::webinarignition_get_webinar_data( $wi_app_id );
            if ( is_object( $wi_wd ) ) {
                $wi_show_fp = (string) wi_mail_live_schedule_fingerprint( $wi_wd );
            }
        }
        // Repeat attendance on a NEW schedule window: lifetime event stays Yes, but fire "attended"
        // again once per fingerprint so webhooks re-trigger for this show. Only when this show's
        // fingerprint has not already fired for the lead.
        if ( 'yes' === $attended && $fire_status_hooks && '' !== $wi_show_fp && class_exists( 'WebinarignitionLeadsManager' ) ) {
            $stored_fp = (string) (WebinarignitionLeadsManager::webinarignition_get_lead_meta( (int) $data->ID, 'wi_attended_fp', $wi_meta_type )['meta_value'] ?? '');
            if ( $stored_fp !== $wi_show_fp ) {
                wi_record_attended_fp_meta( (int) $data->ID, $wi_meta_type, $wi_show_fp );
                // Raise the funnel "live" window count once per lead+fingerprint.
                $wi_bump_flag = 'wi_attbump_' . substr( md5( $wi_show_fp ), 0, 16 );
                if ( function_exists( 'wi_funnel_bump' ) && empty( WebinarignitionLeadsManager::webinarignition_get_lead_meta( (int) $data->ID, $wi_bump_flag, $wi_meta_type )['meta_value'] ) ) {
                    if ( function_exists( 'wi_funnel_bump_live_for_lead' ) ) {
                        wi_funnel_bump_live_for_lead( $wi_app_id, (int) $data->ID, $wi_meta_type );
                    } else {
                        wi_funnel_bump( $wi_app_id, 'live' );
                    }
                    WebinarignitionLeadsManager::webinarignition_update_lead_meta(
                        (int) $data->ID,
                        $wi_bump_flag,
                        '1',
                        $wi_meta_type
                    );
                }
                do_action( 'webinarignition_lead_updated', $data->ID );
                do_action(
                    'webinarignition_lead_status_changed',
                    'attended',
                    $lead_id,
                    $data->app_id
                );
                return true;
            }
        }
        // #A1206: sync-only calls (mark_attending) must not promote event=Yes leads to replay.
        if ( 'yes' === $attended && !$fire_status_hooks ) {
            if ( $wi_app_id && function_exists( 'wi_funnel_bump' ) && class_exists( 'WebinarignitionLeadsManager' ) ) {
                $wi_bump_fp = ( '' !== $wi_show_fp ? $wi_show_fp : 'first' );
                $wi_bump_flag = 'wi_attbump_' . substr( md5( $wi_bump_fp ), 0, 16 );
                if ( empty( WebinarignitionLeadsManager::webinarignition_get_lead_meta( (int) $data->ID, $wi_bump_flag, $wi_meta_type )['meta_value'] ) ) {
                    if ( function_exists( 'wi_funnel_bump_live_for_lead' ) ) {
                        wi_funnel_bump_live_for_lead( $wi_app_id, (int) $data->ID, $wi_meta_type );
                    } else {
                        wi_funnel_bump( $wi_app_id, 'live' );
                    }
                    WebinarignitionLeadsManager::webinarignition_update_lead_meta(
                        (int) $data->ID,
                        $wi_bump_flag,
                        '1',
                        $wi_meta_type
                    );
                }
            }
            return true;
        }
        if ( 'yes' !== $attended && $allow_event_yes ) {
            $status_column = 'event';
        } else {
            // A live attendance call must never write the replay flag (2026-11-04): entering
            // the room or watching 30 live seconds is not a replay. Replay is written only by
            // the replay surface (wi_mark_replay_watched) after a real replay watch.
            $status_column = false;
        }
        // #A1206: status_column is 'event'|'replay'|false — do NOT use wp_validate_boolean()
        // on the column name ((bool)'event' === true, so the update block never ran).
        if ( false !== $status_column && is_string( $status_column ) && '' !== $status_column ) {
            $lead_status = 'attended';
            // Give more logical names to lead status
            if ( 'replay' === $status_column ) {
                $lead_status = 'watched_replay';
            }
            $status_update = array(
                $status_column => $status_column_value,
            );
            // One truth (Nachpruefung 18:20): the same write also sets lead_status, so an
            // attendance can no longer show event=Yes next to an empty status (or the reverse).
            if ( 'event' === $status_column ) {
                $current_status = ( isset( $data->lead_status ) ? strtolower( trim( (string) $data->lead_status ) ) : '' );
                if ( '' === $current_status || 'no' === $current_status ) {
                    $status_update['lead_status'] = 'attended';
                }
            }
            $updated = $wpdb->update( $table_name, $status_update, array(
                $id_column => $lead_id,
            ) );
            // Fresh attendance: seed the attended fingerprint meta so future shows can re-fire.
            if ( 'attended' === $lead_status && '' !== $wi_show_fp ) {
                wi_record_attended_fp_meta( (int) $data->ID, $wi_meta_type, $wi_show_fp );
            }
            // #A1206: bump funnel "live" on first attendance (repeat path above already bumps).
            if ( 'attended' === $lead_status && !empty( $updated ) && $wi_app_id && function_exists( 'wi_funnel_bump' ) ) {
                $wi_bump_fp = ( '' !== $wi_show_fp ? $wi_show_fp : 'first' );
                $wi_bump_flag = 'wi_attbump_' . substr( md5( $wi_bump_fp ), 0, 16 );
                if ( class_exists( 'WebinarignitionLeadsManager' ) ) {
                    if ( empty( WebinarignitionLeadsManager::webinarignition_get_lead_meta( (int) $data->ID, $wi_bump_flag, $wi_meta_type )['meta_value'] ) ) {
                        if ( function_exists( 'wi_funnel_bump_live_for_lead' ) ) {
                            wi_funnel_bump_live_for_lead( $wi_app_id, (int) $data->ID, $wi_meta_type );
                        } else {
                            wi_funnel_bump( $wi_app_id, 'live' );
                        }
                        WebinarignitionLeadsManager::webinarignition_update_lead_meta(
                            (int) $data->ID,
                            $wi_bump_flag,
                            '1',
                            $wi_meta_type
                        );
                    }
                } else {
                    wi_funnel_bump( $wi_app_id, 'live' );
                }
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
 * P0b Single-Lead: decide whether a same-email re-registration should REUSE the existing
 * lead row (stable hash_ID + trk2) instead of the legacy delete-then-insert.
 * Reuse when the campaign has limit_lead_visit enabled OR the existing row is a paid lead
 * (trk2=Yes) — a paid lead must never be wiped even when the setting is off.
 *
 * @param object      $webinar_data Campaign row.
 * @param object|null $lead_row     Existing lead row (needs trk2 when available).
 * @return bool
 */
function wi_single_lead_should_reuse_existing(  $webinar_data, $lead_row = null  ) {
    // B1 (2026-09-08): re-registration of the SAME email on the SAME webinar ALWAYS reuses the
    // existing lead (stable ID + hash_ID, old join links stay valid, stats stay at 1 lead) —
    // independent of limit_lead_visit / trk2. The registration pass then fires the same channels
    // as a new lead (signup/"we're live" mail incl. dup-locks, webhook hooks, admin notify).
    // The previous limit_lead_visit='enabled' / trk2='Yes' gates deleted + re-inserted the row,
    // which broke the 1st join link and could double-send the "we're live" mail.
    return true;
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
        // B2 (2026-11-24, Nachpruefung 18:20): a status is a WRITE, so the same rule as every
        // other write path applies. An old, recomputable hash proves reading and confirming, not
        // writing; without this check anyone who types a participant's e-mail could set the
        // status through the room-join hook or the public attending endpoint.
        if ( function_exists( 'wi_lead_write_hash_is_allowed' ) && !wi_lead_write_hash_is_allowed( $lead ) ) {
            return false;
        }
        $is_auto = webinarignition_is_auto( $webinar_data );
        global $wpdb;
        $leads_table = "{$wpdb->prefix}webinarignition_leads";
        if ( $is_auto ) {
            $leads_table .= '_evergreen';
        }
        $status_norm = strtolower( trim( (string) $status ) );
        $update = array(
            'lead_status' => $status,
        );
        // One truth for the console: a live attendance status must also raise the legacy event
        // column, otherwise the detail row says attending while the event tile still says No.
        if ( in_array( $status_norm, array('attending', 'attended', 'complete'), true ) ) {
            $update['event'] = 'Yes';
        }
        $wpdb->update( $leads_table, $update, array(
            'ID'     => $lead->ID,
            'app_id' => $webinar_data->id,
        ) );
        // #ATT30: 'attending' does NOT fire the 'attended' webhook anymore — only the
        // promotion in wi_funnel_event_ajax (≥30s engaged) triggers it.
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

if ( !function_exists( 'wi_participant_attendance_gate_response' ) ) {
    /**
     * Server-side clock for the participant attendance endpoints (2026-11-04).
     *
     * Answers success without writing when the request comes before the start or after the
     * end, so the browser stops retrying, and hands the client "starts_in" so it can come
     * back when the room opens. Returns true when the response was already sent.
     *
     * @param object $webinar_data Campaign row.
     * @param string $surface      'live' (attendance) or 'replay' (replay visit).
     * @return bool
     */
    function wi_participant_attendance_gate_response(  $webinar_data, $surface = 'live'  ) {
        if ( 'replay' === $surface ) {
            if ( function_exists( 'wi_live_replay_allowed' ) && wi_live_replay_allowed( $webinar_data ) ) {
                return false;
            }
            wp_send_json_success( array(
                'ok'                  => true,
                'attendance_recorded' => false,
                'window_state'        => 'live',
            ) );
            return true;
        }
        if ( function_exists( 'wi_live_attendance_allowed' ) && wi_live_attendance_allowed( $webinar_data ) ) {
            return false;
        }
        $state = ( function_exists( 'wi_live_attendance_window_state' ) ? wi_live_attendance_window_state( $webinar_data ) : 'unknown' );
        $starts_in = 0;
        if ( 'before' === $state && is_object( $webinar_data ) && !empty( $webinar_data->webinar_event_start_gmt ) ) {
            $start = strtotime( (string) $webinar_data->webinar_event_start_gmt . ' UTC' );
            if ( false !== $start ) {
                $starts_in = max( 0, (int) $start - time() );
            }
        }
        wp_send_json_success( array(
            'ok'                  => true,
            'attendance_recorded' => false,
            'window_state'        => $state,
            'starts_in'           => $starts_in,
        ) );
        return true;
    }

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
            // Replay only after the live event is over (2026-11-04).
            if ( wi_participant_attendance_gate_response( $webinar_data, 'replay' ) ) {
                return;
            }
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
            // Live attendance only inside the live window (2026-11-04).
            if ( wi_participant_attendance_gate_response( $webinar_data ) ) {
                return;
            }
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
        // Entering the room before the start or after the end is not attendance (2026-11-04).
        if ( wi_participant_attendance_gate_response( $webinar_data ) ) {
            return;
        }
        $lead = webinarignition_get_lead_info( $lead_id, $webinar_data );
        if ( isset( $lead->lead_status ) && in_array( (string) $lead->lead_status, array('attending', 'attended', 'complete'), true ) ) {
            $response_type = 'success';
            // #A1206: still sync event=Yes + funnel live bump when status was set without legacy columns.
            webinarignition_update_webinar_lead_status(
                $webinar_data->webinar_date,
                $lead_id,
                false,
                false
            );
        } elseif ( !isset( $lead->lead_status ) || 'watched' !== $lead->lead_status ) {
            if ( webinarignition_mark_lead_status( $webinar_data, $lead, 'attending' ) ) {
                $response_type = 'success';
                // Sync legacy event/replay columns without a second Webhook "attended" fire (sentinel also used update_view_status).
                webinarignition_update_webinar_lead_status(
                    $webinar_data->webinar_date,
                    $lead_id,
                    false,
                    false
                );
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
        // Leaving a page before the start or after the end is not attendance (2026-11-04).
        if ( wi_participant_attendance_gate_response( $webinar_data ) ) {
            return;
        }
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
add_action( 'wp_ajax_webinarignition_bump_cta_version', 'webinarignition_bump_cta_version' );
function webinarignition_bump_cta_version() {
    // #AS (2026-11-23): this was `wp_ajax_nopriv_` with only a nonce in front of it, so any
    // visitor of any registration page could raise the CTA version of any campaign and empty
    // the cart of everybody in that room. Only the host console reloads a CTA, so only the host
    // console may bump it. The participant side polls `webinarignition_cta_last_changed`, it
    // never calls this action.
    //
    // `wi_current_user_can_live_host_controls()` lives in wi-frontend-functions.php, which an AJAX
    // request never loads (measured: the fallback gave a host 403 and broke his own CTA button).
    // The role is checked here and the campaign list right after the record is read.
    $wi_bump_user = wp_get_current_user();
    $wi_bump_roles = (array) $wi_bump_user->roles;
    $wi_bump_admin = user_can( $wi_bump_user, 'manage_options' );
    if ( !$wi_bump_admin && !in_array( 'webinarignition_host', $wi_bump_roles, true ) ) {
        wp_send_json_error( array(
            'message' => 'Insufficient permissions',
        ), 403 );
        wp_die();
    }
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
    // A host may reload only the CTA of a campaign that lists him. Admin above, list here.
    if ( !$wi_bump_admin && !wi_campaign_lists_user( $results, $wi_bump_user->user_email, 'host' ) ) {
        wp_send_json_error( array(
            'message' => 'Insufficient permissions',
        ), 403 );
        wp_die();
    }
    $current_ver = ( isset( $results->live_ctas[$cta_id]['iframe_ver'] ) ? intval( $results->live_ctas[$cta_id]['iframe_ver'] ) : 0 );
    $results->live_ctas[$cta_id]['iframe_ver'] = (string) ($current_ver + 1);
    $updated = update_option( 'webinarignition_campaign_' . $ID, $results );
    if ( $updated || true ) {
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
        $notification_service_url = ( function_exists( 'wi_node_get_cta_updated_url' ) ? wi_node_get_cta_updated_url() : 'https://rt.webinarignition.com/cta-updated' );
        $data = ( function_exists( 'wi_node_cta_broadcast_body' ) ? wi_node_cta_broadcast_body( $ID, array(
            'action'       => 'iframe_version_bumped',
            'title'        => ( isset( $results->webinarURLName2 ) ? $results->webinarURLName2 : 'Webinar CTA' ),
            'cta_id'       => $cta_id,
            'iframe_ver'   => $results->live_ctas[$cta_id]['iframe_ver'],
            'cta_position' => $cta_position,
        ) ) : array(
            'id'           => 'webinarID-' . $ID,
            'webinar_id'   => (string) $ID,
            'site'         => site_url(),
            'action'       => 'iframe_version_bumped',
            'title'        => ( isset( $results->webinarURLName2 ) ? $results->webinarURLName2 : 'Webinar CTA' ),
            'cta_id'       => $cta_id,
            'iframe_ver'   => $results->live_ctas[$cta_id]['iframe_ver'],
            'cta_position' => $cta_position,
            'timestamp'    => current_time( 'c' ),
        ) );
        $response = ( function_exists( 'wi_node_wp_remote_post_json_logged' ) ? wi_node_wp_remote_post_json_logged( $notification_service_url, array(
            'method'   => 'POST',
            'headers'  => wi_node_realtime_json_headers(),
            'body'     => json_encode( $data ),
            'timeout'  => 3,
            'blocking' => false,
        ) ) : wp_remote_post( $notification_service_url, array(
            'method'   => 'POST',
            'headers'  => wi_node_realtime_json_headers(),
            'body'     => json_encode( $data ),
            'timeout'  => 3,
            'blocking' => false,
        ) ) );
        if ( is_wp_error( $response ) ) {
        }
        wp_send_json_success( array(
            'iframe_ver'   => $results->live_ctas[$cta_id]['iframe_ver'],
            'cta_position' => $results->live_ctas[$cta_id]['cta_position'],
        ) );
    } else {
        wp_send_json_error( array(
            'message' => 'Failed to update CTA version',
        ) );
    }
}
