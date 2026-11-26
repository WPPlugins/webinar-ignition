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
if ( !function_exists( 'wi_stripe_rest_request' ) ) {
    /**
     * Minimal Stripe REST client — replaces the bundled stripe-php SDK (477 files / 3.8 MB).
     *
     * Only the endpoints this plugin uses: Customers list/create, attach source, Charges create.
     * Stripe is plain HTTP + form-encoded with Bearer auth; the SDK is only a convenience wrapper,
     * so shipping it (and parsing it at every release) is unnecessary weight.
     *
     * @param string $secret Stripe secret key (sk_…).
     * @param string $method HTTP method (GET|POST).
     * @param string $path   API path beginning with /v1/….
     * @param array  $params Form params (GET → query string).
     * @return array{ok:bool,http:int,data:array,error:array} error: {type,message}
     */
    function wi_stripe_rest_request(
        $secret,
        $method,
        $path,
        $params = array()
    ) {
        $method = strtoupper( (string) $method );
        $url = 'https://api.stripe.com' . $path;
        $args = array(
            'method'  => $method,
            'timeout' => 30,
            'headers' => array(
                'Authorization'  => 'Bearer ' . (string) $secret,
                'Stripe-Version' => '2023-10-16',
            ),
        );
        if ( 'GET' === $method ) {
            if ( !empty( $params ) ) {
                $url = add_query_arg( $params, $url );
            }
        } else {
            $args['body'] = $params;
        }
        $response = wp_remote_request( $url, $args );
        if ( is_wp_error( $response ) ) {
            return array(
                'ok'    => false,
                'http'  => 0,
                'data'  => array(),
                'error' => array(
                    'type'    => 'network_error',
                    'message' => $response->get_error_message(),
                ),
            );
        }
        $http = (int) wp_remote_retrieve_response_code( $response );
        $data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
        $data = ( is_array( $data ) ? $data : array() );
        if ( $http >= 200 && $http < 300 ) {
            return array(
                'ok'    => true,
                'http'  => $http,
                'data'  => $data,
                'error' => array(),
            );
        }
        $err = ( isset( $data['error'] ) && is_array( $data['error'] ) ? $data['error'] : array() );
        return array(
            'ok'    => false,
            'http'  => $http,
            'data'  => $data,
            'error' => array(
                'type'    => ( isset( $err['type'] ) ? (string) $err['type'] : 'error' ),
                'message' => ( isset( $err['message'] ) ? (string) $err['message'] : 'Stripe request failed' ),
            ),
        );
    }

}
add_action( 'wp_ajax_webinarignition_create_stripe_payment_intent', 'webinarignition_create_stripe_payment_intent' );
add_action( 'wp_ajax_nopriv_webinarignition_create_stripe_payment_intent', 'webinarignition_create_stripe_payment_intent' );
if ( !function_exists( 'wi_paid_reg_prefill_key' ) ) {
    /**
     * Transient key for the pre-payment registration data of one participant. Keyed by a random
     * one-time token that only the paying participant's browser knows (it comes back on the return
     * URL), never by the guessable campaign+email pair — no stranger can enumerate a prefill (#238).
     *
     * @param string $token Random token minted with the PaymentIntent.
     * @return string
     */
    function wi_paid_reg_prefill_key(  $token  ) {
        return 'wi_paid_reg_prefill_' . md5( (string) $token );
    }

}
if ( !function_exists( 'wi_paid_reg_prefill_sanitize' ) ) {
    /**
     * Whitelist + sanitize the registration values carried from the pre-payment form. Anything not
     * on the list is dropped; consent checkboxes normalise to 'yes' or ''.
     *
     * @param mixed $raw Decoded form data.
     * @return array
     */
    function wi_paid_reg_prefill_sanitize(  $raw  ) {
        $allowed = array(
            'optName',
            'optLName',
            'optEmail',
            'optPhone',
            'optSalutation',
            'optReason',
            'optGDPR_PP',
            'optGDPR_TC',
            'optGDPR_ML'
        );
        // #wi_field (2026-10-08): slots 8-14 are the hidden assignment fields now (e.g. "who
        // referred this person"); they must survive a paid prefill like every other field.
        for ($i = 1; $i <= 18; $i++) {
            $allowed[] = 'optCustom_' . $i;
        }
        $out = array();
        if ( !is_array( $raw ) ) {
            return $out;
        }
        foreach ( $raw as $key => $value ) {
            if ( !in_array( $key, $allowed, true ) || is_array( $value ) || is_object( $value ) ) {
                continue;
            }
            $value = (string) $value;
            if ( 'optEmail' === $key ) {
                $value = sanitize_email( $value );
            } elseif ( in_array( $key, array('optGDPR_PP', 'optGDPR_TC', 'optGDPR_ML'), true ) ) {
                $value = ( in_array( strtolower( $value ), array(
                    'yes',
                    'on',
                    '1',
                    'true'
                ), true ) ? 'yes' : '' );
            } else {
                $value = sanitize_text_field( $value );
            }
            if ( '' !== $value ) {
                $out[$key] = $value;
            }
        }
        return $out;
    }

}
/**
 * Start a Stripe PaymentIntent for the paid registration (Stripe.js v3, #Option b 2026-09-19).
 *
 * Card tokens (tok_…) are end-of-life, so the participant's card is confirmed browser-side with
 * Stripe Elements against this intent's client_secret — the participant never leaves the page.
 *
 * @return void
 */
function webinarignition_create_stripe_payment_intent() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( array(
            'message' => 'Invalid security token',
        ), 403 );
    }
    $campaign_id = sanitize_text_field( filter_input( INPUT_POST, 'campaign_id' ) );
    $email = ( isset( $_POST['stripe_receipt_email'] ) ? sanitize_email( filter_input( INPUT_POST, 'stripe_receipt_email' ) ) : '' );
    // Name the participant typed before paying; stored on the intent so the post-payment
    // registration form can come back pre-filled (#238). No new form field — metadata only.
    // Truncated to Stripe's 500-char metadata limit: a longer value would make the whole
    // PaymentIntent creation fail and the participant could not pay at all.
    $full_name = ( isset( $_POST['full_name'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['full_name'] ) ), 0, 500 ) : '' );
    // Every registration value the participant filled BEFORE paying (incl. consent) is kept for a
    // short while, behind a random one-time token that travels back on the return URL. The
    // post-payment form reads it back, so the lead created after the charge still has phone,
    // custom fields and the GDPR/TC/ML consent the participant already gave (#238).
    $wi_prefill_token = wp_generate_password( 32, false, false );
    $wi_prefill = array();
    if ( isset( $_POST['form_data'] ) && is_string( $_POST['form_data'] ) && strlen( $_POST['form_data'] ) < 20000 ) {
        $wi_prefill = wi_paid_reg_prefill_sanitize( json_decode( wp_unslash( $_POST['form_data'] ), true ) );
    }
    if ( !empty( $wi_prefill ) && '' !== $email ) {
        set_transient( wi_paid_reg_prefill_key( $wi_prefill_token ), $wi_prefill, 2 * HOUR_IN_SECONDS );
    }
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
    if ( empty( $webinar_data ) || empty( $webinar_data->stripe_secret_key ) ) {
        wp_send_json( array(
            'status' => 0,
            'error'  => __( 'Payment is not configured for this webinar.', 'webinar-ignition' ),
        ) );
    }
    $amount = (int) $webinar_data->stripe_charge;
    $currency = ( !empty( $webinar_data->stripe_currency ) ? (string) $webinar_data->stripe_currency : 'usd' );
    $wi_pi_params = array(
        'amount'                  => $amount,
        'currency'                => $currency,
        'description'             => (string) $webinar_data->stripe_charge_description,
        'receipt_email'           => $email,
        'payment_method_types[0]' => 'card',
        'metadata[campaign_id]'   => (string) $campaign_id,
        'metadata[source]'        => 'webinarignition-registration',
    );
    if ( '' !== $full_name ) {
        $wi_pi_params['metadata[full_name]'] = $full_name;
    }
    $pi = wi_stripe_rest_request(
        $webinar_data->stripe_secret_key,
        'POST',
        '/v1/payment_intents',
        $wi_pi_params
    );
    if ( empty( $pi['ok'] ) || empty( $pi['data']['client_secret'] ) ) {
        wp_send_json( array(
            'status' => 0,
            'error'  => ( !empty( $pi['error']['message'] ) ? $pi['error']['message'] : __( 'Payment could not be started.', 'webinar-ignition' ) ),
        ) );
    }
    wp_send_json( array(
        'status'          => 1,
        'client_secret'   => (string) $pi['data']['client_secret'],
        'publishable_key' => (string) $webinar_data->stripe_publishable_key,
        'prefill_token'   => ( empty( $wi_prefill ) ? '' : $wi_prefill_token ),
    ) );
}

function webinarignition_test_sms() {
    // E-033: sends a paid SMS to a freely chosen number. The key alone is public.
    webinarignition_ajax_require_manage();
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
    echo wp_json_encode( webinarignition_send_test_sms( $webinar_data, $phone_number ) );
    die;
}

/**
 * Send a real test SMS via the campaign's Twilio account to a phone number the host names.
 *
 * Used by the wp-admin "Test SMS" button (webinarignition_test_sms). The logic is byte-for-byte
 * the old inline block. The capability kernel tool wi_send_test_sms was removed (Tobias 2026-09-01).
 *
 * @param object $webinar_data Campaign data (carries twilio_id / twilio_token / twilio_number).
 * @param string $phone_number Recipient phone number.
 * @return array{status:int,errors?:string}
 */
function webinarignition_send_test_sms(  $webinar_data, $phone_number  ) {
    $AccountSid = $webinar_data->twilio_id;
    $AuthToken = $webinar_data->twilio_token;
    try {
        $client = new Client($AccountSid, $AuthToken);
        $client->messages->create( $phone_number, array(
            'from' => $webinar_data->twilio_number,
            'body' => __( 'You received this message to test WebinarIgnition SMS integration.', 'webinar-ignition' ),
        ) );
        return array(
            'status' => 1,
        );
    } catch ( Exception $e ) {
        return array(
            'status' => -1,
            'errors' => $e->getMessage(),
        );
    }
}

if ( !function_exists( 'webinarignition_build_time' ) ) {
    function webinarignition_build_time(  $date, $time  ) {
        $date = (string) $date;
        $time = (string) $time;
        // ReArrange Date To Fit Format
        if ( false !== strpos( $date, '-' ) ) {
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
if ( !function_exists( 'wi_webinarignition_cta_contains_wi_own_checkout' ) ) {
    /**
     * True when a stored CTA still embeds WebinarIgnition's OWN Freemius checkout
     * (plugin 7606). That checkout sells WebinarIgnition to the host's audience — it must
     * never be shipped as a default or inherited CTA, for the live slots and the evergreen
     * auto CTA (auto_action_copy) alike.
     *
     * Matches on the plugin-id path, so every shipped variant counts (single/double quotes,
     * `&amp;`, the extra `coupon=` param, the legacy smart quotes in the live template)
     * without needing a byte-identical copy of each.
     *
     * @param mixed $content CTA response / auto_action_copy value.
     * @return bool
     */
    function wi_webinarignition_cta_contains_wi_own_checkout(  $content  ) {
        return false !== strpos( (string) $content, 'checkout.freemius.com/plugin/7606' );
    }

}
if ( !function_exists( 'wi_webinarignition_auto_action_copy_is_stock_example' ) ) {
    /**
     * Evergreen counterpart to wi_webinarignition_live_cta_slot_is_stock_example(): true while
     * the main auto CTA (auto_action_copy) is empty or still carries our shipped example
     * (WI's own Freemius checkout). False once the host wrote their own offer text.
     *
     * @param mixed $copy Stored auto_action_copy value.
     * @return bool
     */
    function wi_webinarignition_auto_action_copy_is_stock_example(  $copy  ) {
        $copy = trim( (string) $copy );
        if ( '' === $copy ) {
            return true;
        }
        return wi_webinarignition_cta_contains_wi_own_checkout( $copy );
    }

}
if ( !function_exists( 'wi_webinarignition_default_auto_action_copy_freemius' ) ) {
    /**
     * Default evergreen CTA body (matches manual `auto` new-campaign defaults).
     *
     * Restored 2026-09-13 (Tobias): the WI checkout is the shipped EXAMPLE CTA again — it may
     * be used deliberately (affiliate) and shows a host what a CTA looks like. It is still
     * recognised as "stock" by wi_webinarignition_auto_action_copy_is_stock_example(), so the
     * host's own offer (apply_commerce_frame) replaces it whenever they set one.
     *
     * @return string
     */
    function wi_webinarignition_default_auto_action_copy_freemius() {
        // §6 (2026-09-29): the checkout URL is deliberately shipped WITHOUT `install_data`. The
        // site context is session-bound (nonce'd activation_url) and is attached at delivery time
        // by wi_freemius_cta_attach_install_data() (called from
        // webinarignition_cta_replace_placeholders(), inc/callback.php) — for the site owner only.
        // Never bake it in here: a stored value would be stale, a shipped one wrong for other sites.
        // #invoice (2026-09-30): `user_lastname={LASTNAME}` ergänzt — Freemius dokumentiert die
        // drei Felder user_email/user_firstname/user_lastname (inc/wi-agent-checkout-links.php),
        // und Tobias' eigene Vorlage vom 2026-07-28 trägt genau diese drei. Ohne den letzten
        // Parameter blieb der Nachname auf der Rechnung des Zahlungsanbieters leer, obwohl die
        // Registrierung ihn abfragt.
        return '<p>[advanced_iframe src="https://checkout.freemius.com/plugin/7606/plan/23433/?billing_cycle=monthly&amp;hide_coupon=true&amp;trial=paid&amp;affiliate_user_id=0&amp;currency=auto&amp;locale=auto&amp;user_email={EMAIL}&amp;user_firstname={FIRSTNAME}&amp;user_lastname={LASTNAME}" width="100%" height="100%" transparency="true" use_shortcode_attributes_only="true" scrolling="auto"]</p>';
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
                'isAdvaceIframeActive' => 'off',
                'air_amelia_toggle'    => 'on',
                'response'             => '[advanced_iframe src="https://checkout.freemius.com/plugin/7606/plan/23433/?billing_cycle=monthly&hide_coupon=true&trial=paid&affiliate_user_id=0&currency=auto&locale=auto&user_email={EMAIL}&user_firstname={FIRSTNAME}&user_lastname={LASTNAME}" width="100%" height="100%" transparency="true" use_shortcode_attributes_only="true" scrolling="auto"]',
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
if ( !function_exists( 'wi_webinarignition_default_live_cta_poll_example' ) ) {
    /**
     * Default live webinar CTA slot 2: a ready-made Democracy Poll example (#0s, Tobias
     * 2026-07-28). Mirrors slot 1's stock example, but off by default — the host switches it
     * on themselves; see wi_webinarignition_live_cta_poll_example_is_available() for who gets it.
     *
     * @return array<string,array<string,string>>
     */
    function wi_webinarignition_default_live_cta_poll_example() {
        return array(
            '2' => array(
                'air_toggle'           => 'off',
                'isAdvaceIframeActive' => 'off',
                'air_amelia_toggle'    => 'off',
                'response'             => '[democracy id="1"]',
                'cta_position'         => 'outer',
                'isTabNameAvailable'   => '',
                'tab_text'             => 'Example poll',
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
if ( !function_exists( 'wi_webinarignition_live_cta_poll_example_is_available' ) ) {
    /**
     * True only when the Democracy Poll example (#0s) may be seeded/shown: Trial or
     * Unlimited+ license (same gate as other multi-CTA plans), and the `[democracy]`
     * shortcode is actually registered — never seed a shortcode nobody can render.
     *
     * Filterable so test installs that cannot flip the shipped license/plugin state directly
     * can still prove the positive path; default behaviour (license + Democracy Poll active)
     * is unchanged.
     *
     * @return bool
     */
    function wi_webinarignition_live_cta_poll_example_is_available() {
        $has_license = ( function_exists( 'wi_license_has_multi_cta' ) ? wi_license_has_multi_cta() : false );
        $has_shortcode = ( function_exists( 'shortcode_exists' ) ? shortcode_exists( 'democracy' ) : false );
        $available = $has_license && $has_shortcode;
        return (bool) apply_filters( 'wi_webinarignition_live_cta_poll_example_available', $available );
    }

}
if ( !function_exists( 'wi_webinarignition_cta_iframe_is_active' ) ) {
    /**
     * Rückwärtskompatibler Reader für den "Display CTA in iFrame"-Schalter (isAdvaceIframeActive).
     *
     * Das Feld wurde historisch dreifach geschrieben: PHP-Defaults ''/'on'
     * (wi_webinarignition_default_live_ctas_for_new_campaign(), apply_commerce_frame()),
     * die Konsole '0'/'1' (inc/lp/console/air.php, assets/webinarignition-live-cta-manager.js),
     * campaign_readback() prüfte nur auf 'on'. #0p Teil 4: eine Lese-Wahrheit für alle drei.
     *
     * @param mixed $value Stored isAdvaceIframeActive value.
     * @return bool
     */
    function wi_webinarignition_cta_iframe_is_active(  $value  ) {
        if ( is_bool( $value ) ) {
            return $value;
        }
        if ( is_int( $value ) ) {
            return 1 === $value;
        }
        $value = strtolower( trim( (string) $value ) );
        return in_array( $value, array(
            'on',
            '1',
            'true',
            'yes'
        ), true );
    }

}
if ( !function_exists( 'wi_webinarignition_live_cta_slot_is_stock_example' ) ) {
    /**
     * True when a CTA slot still carries our shipped Freemius example content untouched
     * (or is empty/not yet filled in). False once the host has written their own response.
     *
     * #0p: detect "the host has their own CTA" by content, not just by a toggle — a toggle
     * flipped off while drafting must not make us think the example is gone (and vice versa).
     *
     * #0s: accepts an optional stock-text override so the same check works for slot 2's
     * Democracy Poll example, not just slot 1's Freemius offer — backwards compatible,
     * existing single-argument callers keep comparing against slot 1's stock text.
     *
     * @param mixed       $cta            CTA slot data (array or object).
     * @param string|null $stock_response Optional stock response text to compare against
     *                                    instead of slot 1's default.
     * @return bool
     */
    function wi_webinarignition_live_cta_slot_is_stock_example(  $cta, $stock_response = null  ) {
        if ( is_object( $cta ) ) {
            $cta = json_decode( wp_json_encode( $cta ), true );
        }
        if ( !is_array( $cta ) ) {
            return true;
        }
        $response = ( isset( $cta['response'] ) ? trim( (string) $cta['response'] ) : '' );
        if ( '' === $response ) {
            return true;
        }
        // A slot still holding WI's own checkout counts as stock, whatever byte-variant was
        // shipped at the time (the templates and the PHP defaults differed slightly).
        if ( wi_webinarignition_cta_contains_wi_own_checkout( $response ) ) {
            return true;
        }
        if ( null === $stock_response ) {
            $stock = wi_webinarignition_default_live_ctas_for_new_campaign();
            $stock_response = ( isset( $stock['1']['response'] ) ? trim( (string) $stock['1']['response'] ) : '' );
        } else {
            $stock_response = trim( (string) $stock_response );
        }
        return '' !== $stock_response && $response === $stock_response;
    }

}
if ( !function_exists( 'wi_webinarignition_live_ctas_has_other_active_host_cta' ) ) {
    /**
     * True when a slot other than '1' carries an active (air_toggle on), non-empty response —
     * i.e. the host's own live CTA, separate from our example in slot 1.
     *
     * @param array $live_ctas Normalized live_ctas.
     * @return bool
     */
    function wi_webinarignition_live_ctas_has_other_active_host_cta(  $live_ctas  ) {
        if ( !is_array( $live_ctas ) ) {
            return false;
        }
        foreach ( $live_ctas as $slot => $cta ) {
            if ( '1' === (string) $slot || !is_array( $cta ) ) {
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
if ( !function_exists( 'wi_webinarignition_maybe_seed_live_cta_poll_example' ) ) {
    /**
     * Adds our Democracy Poll example to slot '2' on brand-new campaigns only, when the
     * license/plugin allow it (#0s) and the host/import has not already put their own
     * content there — never overwrites an existing slot 2, on new campaigns or later reads.
     *
     * @param array $live_ctas       Normalized live_ctas.
     * @param bool  $is_new_campaign True only right after creating a brand-new campaign.
     * @return array
     */
    function wi_webinarignition_maybe_seed_live_cta_poll_example(  $live_ctas, $is_new_campaign  ) {
        if ( !$is_new_campaign || !is_array( $live_ctas ) || isset( $live_ctas['2'] ) ) {
            return $live_ctas;
        }
        if ( !function_exists( 'wi_webinarignition_live_cta_poll_example_is_available' ) || !wi_webinarignition_live_cta_poll_example_is_available() ) {
            return $live_ctas;
        }
        $poll = wi_webinarignition_default_live_cta_poll_example();
        $live_ctas['2'] = $poll['2'];
        return $live_ctas;
    }

}
if ( !function_exists( 'wi_webinarignition_ensure_live_cta_defaults' ) ) {
    /**
     * Ensure live_ctas slot 1 carries our Freemius example when missing or without active
     * content — but only for a brand-new campaign (#0p Teil 3). An existing webinar that was
     * never seeded (live_ctas unset) is left exactly as it is; no retroactive migration.
     *
     * #0p Teil 1: the example in slot 1 "weicht" once the host has their own CTA — detected by
     * comparing the stored content against our known stock text, not just by a toggle. On a
     * license without multi-CTA (Free/Essential), a host CTA elsewhere replaces our example
     * outright (single slot, nothing left to show alongside); on Trial/Unlimited+ our example
     * simply stays untouched next to the host's own CTA.
     *
     * @param object $webinar          Campaign object (stdClass).
     * @param bool   $is_new_campaign  True only right after creating a brand-new campaign
     *                                 (import/AI-live paths). Defaults to false so the
     *                                 read-time self-heal in webinarignition_get_webinar_data()
     *                                 never seeds our example into an old, untouched webinar.
     */
    function wi_webinarignition_ensure_live_cta_defaults(  $webinar, $is_new_campaign = false  ) {
        if ( !is_object( $webinar ) ) {
            return;
        }
        if ( class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_is_auto_webinar( $webinar ) ) {
            return;
        }
        $incoming = wi_webinarignition_normalize_live_ctas( ( isset( $webinar->live_ctas ) ? $webinar->live_ctas : null ) );
        if ( empty( $incoming ) ) {
            // Nothing stored at all. Only a genuinely new campaign gets our example seeded —
            // an existing webinar with no live_ctas stays untouched (#0p, "nur Neuanlagen").
            if ( $is_new_campaign ) {
                $webinar->live_ctas = wi_webinarignition_maybe_seed_live_cta_poll_example( wi_webinarignition_default_live_ctas_for_new_campaign(), $is_new_campaign );
            }
            return;
        }
        $has_multi_cta = ( function_exists( 'wi_license_has_multi_cta' ) ? wi_license_has_multi_cta() : true );
        if ( wi_webinarignition_live_ctas_has_active_response( $incoming ) ) {
            // Free/Essential: once the host's own CTA lives in another slot, our example in
            // slot 1 has nothing left to do there (single-CTA plans only ever show one).
            if ( !$has_multi_cta && isset( $incoming['1'] ) && wi_webinarignition_live_cta_slot_is_stock_example( $incoming['1'] ) && wi_webinarignition_live_ctas_has_other_active_host_cta( $incoming ) ) {
                unset($incoming['1']);
            }
            $webinar->live_ctas = wi_webinarignition_maybe_seed_live_cta_poll_example( $incoming, $is_new_campaign );
            return;
        }
        // Slot 1 already holds the host's own content (no longer our stock example) — never
        // backfill our example fields over it, that would look like the example is coming back.
        if ( isset( $incoming['1'] ) && !wi_webinarignition_live_cta_slot_is_stock_example( $incoming['1'] ) ) {
            $webinar->live_ctas = wi_webinarignition_maybe_seed_live_cta_poll_example( $incoming, $is_new_campaign );
            return;
        }
        // Slot 1 does not exist at all (e.g. an old webinar whose only stored slots are other,
        // inactive ones) and this is not a fresh campaign — do not manufacture a slot 1 out of
        // our example from that (#0p Teil 3, "nur Neuanlagen").
        if ( !isset( $incoming['1'] ) && !$is_new_campaign ) {
            $webinar->live_ctas = $incoming;
            return;
        }
        // Slot 1 is still empty/unset or still our own stock example: safe to backfill any
        // missing fields from the shipped default (self-heal only — never overwrites real
        // host input, see the stock-example check above).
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
        $webinar->live_ctas = wi_webinarignition_maybe_seed_live_cta_poll_example( $merged, $is_new_campaign );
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
            // Product default: email before name on AI/import seeds (even when both already present).
            $wi_email_idx = array_search( 'ar_email', $order, true );
            $wi_name_idx = array_search( 'ar_name', $order, true );
            if ( false !== $wi_email_idx && false !== $wi_name_idx && $wi_email_idx > $wi_name_idx ) {
                unset($order[$wi_email_idx]);
                $order = array_values( $order );
                $wi_name_idx = array_search( 'ar_name', $order, true );
                array_splice(
                    $order,
                    ( false === $wi_name_idx ? 0 : (int) $wi_name_idx ),
                    0,
                    array('ar_email')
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
/**
 * E-053: give one campaign its own public link identity and record it in both maps.
 *
 * The public hash is minted from sha1( option_id . option_value ). Minting a second time would
 * produce a different value and break registration links that are already out in the world, so
 * the map is the authority: a campaign that already owns a hash pointing back at itself keeps it.
 *
 * @param int $campaignID Webinar campaign id.
 * @return string The campaign's own public hash. Never empty, never another campaign's.
 */
function wi_campaign_mint_own_public_hash(  $campaignID  ) {
    global $wpdb;
    $campaignID = intval( $campaignID );
    if ( $campaignID <= 0 ) {
        return '';
    }
    $hash_to_id = get_option( 'webinarignition_map_campaign_hash_to_id', array() );
    $id_to_hash = get_option( 'webinarignition_map_campaign_id_to_hash', array() );
    if ( !is_array( $hash_to_id ) ) {
        $hash_to_id = array();
    }
    if ( !is_array( $id_to_hash ) ) {
        $id_to_hash = array();
    }
    // Already owns one — keep it, or the public registration link changes under the host's feet.
    if ( !empty( $id_to_hash[$campaignID] ) ) {
        $existing = (string) $id_to_hash[$campaignID];
        if ( isset( $hash_to_id[$existing] ) && (int) $hash_to_id[$existing] === $campaignID ) {
            return $existing;
        }
    }
    $table_options = esc_sql( $wpdb->options );
    // #A1452: exact match, not LIKE. 'webinarignition_campaign_1%' also matches campaign 10, 12
    // and 100, and without ORDER BY the row with the lower option_id wins — so a campaign that
    // was deleted and recreated took a longer-numbered sibling's row and minted that sibling's
    // public hash_id. Two campaigns then shared one public link.
    $row = $wpdb->get_row( $wpdb->prepare( "SELECT option_id, option_value FROM `{$table_options}` WHERE option_name = %s", 'webinarignition_campaign_' . $campaignID ), ARRAY_A );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    if ( is_array( $row ) && isset( $row['option_id'], $row['option_value'] ) ) {
        $webinar_hashed_id = sha1( $row['option_id'] . $row['option_value'] );
    } else {
        // Never leave a campaign without a hash: an empty one turns its public address into the
        // site front page. Deterministic per campaign, so a repeat call returns the same value.
        $webinar_hashed_id = sha1( 'wi-campaign-' . $campaignID . '-' . wp_salt( 'nonce' ) );
    }
    // Maps first, then the stored object — never a moment where the campaign has no identity.
    $hash_to_id[$webinar_hashed_id] = $campaignID;
    $id_to_hash[$campaignID] = $webinar_hashed_id;
    update_option( 'webinarignition_map_campaign_hash_to_id', $hash_to_id );
    update_option( 'webinarignition_map_campaign_id_to_hash', $id_to_hash );
    $webinar_data = get_option( 'webinarignition_campaign_' . $campaignID );
    if ( is_object( $webinar_data ) ) {
        $webinar_data->hash_id = $webinar_hashed_id;
        update_option( 'webinarignition_campaign_' . $campaignID, $webinar_data );
    }
    return $webinar_hashed_id;
}

/**
 * Turn a wp_insert_post()-style result into a real post id — never into "1" (2026-09-12).
 *
 * wp_insert_post() returns a WP_Error on failure, and (int) WP_Error === 1. A caller that
 * casts blindly can then link meta or delete WordPress' post ID 1 (usually the front page
 * or "Hello world"). This helper is the single gate: WP_Error, arrays, objects, false,
 * null, non-numeric and <= 0 all become 0. Used everywhere a fresh page id is derived.
 *
 * @param mixed $value Raw result (int|WP_Error|false|null|numeric string).
 * @return int Post id > 0, or 0 when the value is not a usable id.
 */
function wi_created_post_id(  $value  ) {
    if ( is_wp_error( $value ) || is_array( $value ) || is_object( $value ) ) {
        return 0;
    }
    if ( is_int( $value ) ) {
        return ( $value > 0 ? $value : 0 );
    }
    if ( is_string( $value ) && is_numeric( $value ) ) {
        $value = (int) $value;
        return ( $value > 0 ? $value : 0 );
    }
    return 0;
}

/**
 * Strictly reduce a helper result to the post ids it really created (2026-09-12).
 *
 * Keeps only positive integers — a WP_Error that slipped into the array drops out as 0
 * instead of being flattened to post ID 1 by intval(). Used before every rollback.
 *
 * @param mixed $value Array of ids, a single id, or mixed leftovers.
 * @return int[] Positive, unique ids.
 */
function wi_sanitize_created_post_ids(  $value  ) {
    $ids = array();
    foreach ( (array) $value as $candidate ) {
        $id = wi_created_post_id( $candidate );
        if ( $id > 0 ) {
            $ids[] = $id;
        }
    }
    return array_values( array_unique( $ids ) );
}

/**
 * Whether a campaign currently has a usable stored data set (2026-09-12).
 *
 * A create writes the wp_webinarignition row first and the data option
 * (webinarignition_campaign_<id>) after it. When the option is missing or only an empty
 * placeholder, the row is a phantom: no term, no links, a webinar that cannot run.
 *
 * @param int $campaign_id Campaign id.
 * @return bool
 */
function wi_campaign_dataset_present(  $campaign_id  ) {
    $campaign_id = absint( $campaign_id );
    if ( $campaign_id < 1 ) {
        return false;
    }
    $stored = get_option( 'webinarignition_campaign_' . $campaign_id );
    if ( is_object( $stored ) ) {
        return true;
    }
    return is_array( $stored ) && !empty( $stored );
}

/**
 * Check a create against the live-schedule rule before anything is written (2026-11-07).
 *
 * Measured on staging: campaign 99571 was created through a JSON path that accepted an
 * empty date, so the campaign was live without a term and its registration page rendered
 * no date at all. Tobias' decision: no hint on the page, instead every write path writes
 * the date and the time correctly. This is the entry check for the classic create form,
 * which carries three different sources for the schedule (the form itself, an import JSON,
 * or a clone of an existing campaign).
 *
 * @param string      $clone    Create mode: 'new', 'auto', 'import', 'ailive', 'aievergreen' or a clone id.
 * @param object|null $imported Parsed import/JSON payload, when this mode carries one.
 * @param array       $post     Submitted values ($_POST-shaped).
 * @return array{status:string,gaps:string[],message:string} status 'ok' means "may be written".
 */
function wi_create_live_schedule_check(  $clone, $imported, $post  ) {
    $ok = array(
        'status'  => 'ok',
        'gaps'    => array(),
        'message' => '',
    );
    $clone = (string) $clone;
    // Evergreen runs on the AUTO marker by design; it has no single start.
    if ( in_array( $clone, array('auto', 'aievergreen'), true ) ) {
        return $ok;
    }
    $date = '';
    $time = '';
    if ( 'new' === $clone ) {
        $date = ( isset( $post['webinar_date'] ) ? (string) $post['webinar_date'] : '' );
        $time = ( isset( $post['webinar_start_time'] ) ? (string) $post['webinar_start_time'] : '' );
    } elseif ( is_object( $imported ) ) {
        $date = ( isset( $imported->webinar_date ) ? (string) $imported->webinar_date : '' );
        $time = ( isset( $imported->webinar_start_time ) ? (string) $imported->webinar_start_time : '' );
    } elseif ( is_numeric( $clone ) && class_exists( 'WebinarignitionManager' ) ) {
        $parent = WebinarignitionManager::webinarignition_get_webinar_data( $clone );
        if ( is_object( $parent ) ) {
            // Cloning an evergreen gives an evergreen: no term required.
            if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $parent ) ) {
                return $ok;
            }
            $date = ( isset( $parent->webinar_date ) ? (string) $parent->webinar_date : '' );
            $time = ( isset( $parent->webinar_start_time ) ? (string) $parent->webinar_start_time : '' );
        }
    }
    // The payload itself may be the evergreen marker.
    if ( 'AUTO' === strtoupper( trim( $date ) ) ) {
        return $ok;
    }
    if ( !class_exists( 'WiEventSchedule' ) ) {
        return $ok;
    }
    $gaps = WiEventSchedule::live_event_gaps( $date, $time );
    if ( empty( $gaps ) ) {
        return $ok;
    }
    return array(
        'status'  => 'missing_schedule',
        'gaps'    => $gaps,
        'message' => wi_create_live_schedule_message( $gaps ),
    );
}

/**
 * One plain sentence for a refused write, in the host's admin language.
 *
 * @param string[] $gaps    From WiEventSchedule::live_event_gaps().
 * @param string   $context 'create' (a new webinar) or 'save' (an existing one).
 * @return string
 */
function wi_create_live_schedule_message(  $gaps, $context = 'create'  ) {
    $gaps = (array) $gaps;
    $has_date = in_array( 'date', $gaps, true );
    $has_time = in_array( 'time', $gaps, true );
    $is_save = 'save' === $context;
    if ( $has_date && $has_time ) {
        return ( $is_save ? __( 'A live webinar needs a date and a start time, and this one has neither yet, so nothing was saved. Please pick the day and the time it starts.', 'webinar-ignition' ) : __( 'A live webinar needs a date and a start time, and this one has neither yet, so nothing was created. Please pick the day and the time it starts.', 'webinar-ignition' ) );
    }
    if ( $has_date ) {
        return ( $is_save ? __( 'A live webinar needs a date, and this one has none yet, so nothing was saved. Please pick the day it starts.', 'webinar-ignition' ) : __( 'A live webinar needs a date, and this one has none yet, so nothing was created. Please pick the day it starts.', 'webinar-ignition' ) );
    }
    return ( $is_save ? __( 'A live webinar needs a start time, and this one has none yet, so nothing was saved. Please pick the time it starts.', 'webinar-ignition' ) : __( 'A live webinar needs a start time, and this one has none yet, so nothing was created. Please pick the time it starts.', 'webinar-ignition' ) );
}

/**
 * Prove that a stored campaign data set really carries the fields a create expected (2026-09-12).
 * "An object exists" is not proof that THIS create landed: when the final write fails, the
 * previous object stays in place, so the readback still finds something — only without the
 * freshly linked pages. This compares the expected fields (scalar or list) against the stored
 * option, read fresh, and answers false on the first difference. Used by every create path
 * before it may report success; a false here means rollback, never "created".
 *
 * @param int   $campaign_id Campaign id.
 * @param array $expected    Map of field => value, or field => list of values that must all be present.
 * @return bool
 */
function wi_campaign_dataset_matches(  $campaign_id, $expected  ) {
    $campaign_id = absint( $campaign_id );
    if ( $campaign_id < 1 ) {
        return false;
    }
    $expected = ( is_array( $expected ) ? $expected : array() );
    if ( empty( $expected ) ) {
        return true;
    }
    if ( function_exists( 'wp_cache_delete' ) ) {
        wp_cache_delete( 'webinarignition_campaign_' . $campaign_id, 'options' );
    }
    $stored = get_option( 'webinarignition_campaign_' . $campaign_id );
    if ( is_array( $stored ) ) {
        $stored = (object) $stored;
    }
    if ( !is_object( $stored ) ) {
        return false;
    }
    foreach ( $expected as $field => $value ) {
        $actual = ( isset( $stored->{$field} ) ? $stored->{$field} : null );
        if ( is_array( $value ) ) {
            $actual_list = array();
            if ( is_array( $actual ) || is_object( $actual ) ) {
                $actual_list = array_map( 'strval', (array) $actual );
            } elseif ( '' !== (string) $actual ) {
                $actual_list = array((string) $actual);
            }
            foreach ( array_map( 'strval', $value ) as $needle ) {
                if ( !in_array( $needle, $actual_list, true ) ) {
                    return false;
                }
            }
        } elseif ( (string) $actual !== (string) $value ) {
            return false;
        }
    }
    return true;
}

/**
 * Remove a half-created campaign: row, data option and the pages it already made (2026-09-12).
 *
 * Used only after a create's own write step failed, so a dangling row never survives as a
 * phantom webinar (Tobias §45). Pages are removed by the ids this create actually made.
 *
 * @param int   $campaign_id Campaign id.
 * @param int   $post_id     Linked page id (0 when none).
 * @param array $page_ids    Extra pages created for this campaign.
 * @return void
 */
function wi_campaign_rollback_incomplete(  $campaign_id, $post_id = 0, $page_ids = array()  ) {
    global $wpdb;
    $campaign_id = absint( $campaign_id );
    if ( $campaign_id < 1 ) {
        return;
    }
    $table = $wpdb->prefix . 'webinarignition';
    // Only ids this create really produced may enter the rollback. wi_sanitize_created_post_ids()
    // drops WP_Error / 0 / non-numeric leftovers instead of flattening them to 1.
    $ids = wi_sanitize_created_post_ids( array_merge( array($post_id), (array) $page_ids ) );
    // The campaign-created hook may already have made the wi_webinar CPT twin (post meta wi_id
    // maps it back). Collect it and the option-pointed post before the options are deleted, so a
    // rolled-back create leaves no orphan post of either kind.
    $cpt_ids = get_posts( array(
        'post_type'   => 'wi_webinar',
        'post_status' => 'any',
        'fields'      => 'ids',
        'numberposts' => 10,
        'meta_key'    => 'wi_id',
        'meta_value'  => $campaign_id,
    ) );
    $ids = array_merge( $ids, wi_sanitize_created_post_ids( $cpt_ids ) );
    $opted_cpt = wi_created_post_id( get_option( 'wi_webinar_post_id_' . $campaign_id, 0 ) );
    if ( $opted_cpt > 0 && 'wi_webinar' === get_post_type( $opted_cpt ) ) {
        $ids[] = $opted_cpt;
    }
    $wpdb->delete( $table, array(
        'id' => $campaign_id,
    ), array('%d') );
    delete_option( 'webinarignition_campaign_' . $campaign_id );
    delete_option( 'wi_webinar_post_id_' . $campaign_id );
    $ids = wi_sanitize_created_post_ids( $ids );
    // See the kernel twin: the admin guard caches the campaign-page list, so a row deleted at the
    // start of this rollback can still look "in use" and wp_die() mid-rollback. Re-query instead.
    unset($GLOBALS['webinarignition_webinars_list']);
    foreach ( array_unique( $ids ) as $pid ) {
        // Post ID 1 is the classic front page / "Hello world". A create never produces it, so it
        // can only arrive through a bad cast — never delete it (irreversible, Tobias §45).
        if ( $pid > 1 && get_post( $pid ) ) {
            wp_delete_post( $pid, true );
        }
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
    // Live-schedule rule (Tobias 2026-11-07): a live campaign is never created without a date
    // and a start time. Checked before the first write below, so a refused create leaves
    // nothing behind — no campaign row, no page, no option. Evergreen modes are exempt.
    $wi_schedule_check = wi_create_live_schedule_check( $clone, ( isset( $webinar_imported ) ? $webinar_imported : null ), $_POST );
    if ( 'ok' !== $wi_schedule_check['status'] ) {
        echo wp_json_encode( array(
            'success' => false,
            'data'    => array(
                'message' => $wi_schedule_check['message'],
            ),
        ) );
        die;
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
    // Insert the post into the database. wp_insert_post() hands back a WP_Error on failure, and
    // (int) WP_Error === 1 — so the id goes through wi_created_post_id() and every write below
    // is skipped when the insert failed. Nothing may link meta to (or later delete) post ID 1.
    $getPostID = wi_created_post_id( wp_insert_post( $my_post ) );
    // Prepare the data and where clauses
    $data = array(
        'postID' => $getPostID,
    );
    $where = array(
        'id' => $campaignID,
    );
    // Execute the update query
    $wpdb->update( $table_db_name, $data, $where );
    if ( $getPostID > 0 ) {
        // Set Meta Info so it links this page with the bonus page::
        update_post_meta( $getPostID, 'webinarignitionx_meta_box_select', esc_attr( $campaignID ) );
        // Set the option for webinar post id so helpers can find it
        update_option( 'wi_webinar_post_id_' . $campaignID, $getPostID );
    }
    // Save Language Meta early
    $applang = ( isset( $_POST['applang'] ) ? sanitize_text_field( wp_unslash( $_POST['applang'] ) ) : null );
    if ( $getPostID > 0 && !empty( $applang ) ) {
        update_post_meta( $getPostID, 'wi_webinar_lang', $applang );
    }
    // GB registration pages: AI (ailive, aievergreen), imports / numeric clones (below), and
    // manual webinars (new, auto) so classic themes (e.g. Astra) always get WI shortcode content,
    // template meta, and linked default/custom registration page IDs on initial create.
    $wi_create_output_mode = ( isset( $_POST['wi_create_output_mode'] ) ? sanitize_key( wp_unslash( $_POST['wi_create_output_mode'] ) ) : '' );
    $wi_ai_page_output_path = 'standard';
    if ( in_array( $clone, array('ailive', 'aievergreen'), true ) && function_exists( 'wi_sanitize_ai_page_output_path' ) ) {
        if ( isset( $_POST['wi_page_output_path'] ) && '' !== (string) wp_unslash( $_POST['wi_page_output_path'] ) ) {
            $wi_ai_page_output_path = wi_sanitize_ai_page_output_path( wp_unslash( $_POST['wi_page_output_path'] ) );
        } elseif ( 'wi_mode_page_builder' === $wi_create_output_mode ) {
            $wi_ai_page_output_path = 'page_builder';
        } else {
            $wi_ai_page_output_path = 'standard';
        }
    } elseif ( in_array( $clone, array('new', 'auto'), true ) && 'wi_mode_page_builder' === $wi_create_output_mode ) {
        $wi_ai_page_output_path = 'page_builder';
    }
    $create_gb_pages = in_array( $clone, [
        'ailive',
        'aievergreen',
        'new',
        'auto'
    ], true );
    if ( in_array( $clone, array(
        'ailive',
        'aievergreen',
        'new',
        'auto'
    ), true ) && 'page_builder' === $wi_ai_page_output_path ) {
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
    $created_registration_page_ids = ( $create_gb_pages ? wi_sanitize_created_post_ids( webinarignition_create_registration_pages( $campaignID, $applang, $template_names ) ) : [] );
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
    $all_registration_page_ids = ( !empty( $created_registration_page_ids ) && is_array( $created_registration_page_ids ) ? wi_sanitize_created_post_ids( $created_registration_page_ids ) : array() );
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
        // Unreloadable on purpose — see WebinarignitionManager::webinarignition_set_locale().
        // The guard above already proves a readable MO exists, so nothing is dropped when
        // switch_to_locale() a few lines up declined.
        unload_textdomain( 'webinar-ignition' );
        load_textdomain( 'webinar-ignition', $mo_file );
    }
    // F2 (2026-09-12): the campaign id is NOT echoed here any more. It used to go out before the
    // row was proven real, so a later rollback still answered "here is your campaign" and the
    // dashboard redirected into a deleted webinar. The id is echoed once, at the very end, only
    // after the atomic guard below proved the data set really exists.
    // MODEL :: CORE DATA
    // Initialize the data option (2026-09-12): update_option(), never add_option() — add_option()
    // silently fails when the name already exists, which is one way a row without data was born.
    // A branch below writes the real object; the end guard removes the placeholder again if no
    // branch ever did, so a half-finished create never stays as a phantom.
    update_option( 'webinarignition_campaign_' . $campaignID, '' );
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
    $live_date = ( isset( $_POST['webinar_date'] ) ? sanitize_text_field( wp_unslash( $_POST['webinar_date'] ) ) : '' );
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified at the top of webinarignition_create_callback.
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
        // Tobias 2026-09-13: the field holds a NAME, not a bio — same guard as the agent path.
        if ( class_exists( 'WI_Capability_Kernel' ) && method_exists( 'WI_Capability_Kernel', 'sanitize_agent_host_name_arg' ) ) {
            $host = WI_Capability_Kernel::sanitize_agent_host_name_arg( $host );
        }
    }
    $desc = __( 'How We Crush It With Webinars', 'webinar-ignition' );
    if ( !empty( $_POST['webinar_desc'] ) ) {
        // F2 (Tobias 2026-09-13): the description is a plain-text AREA that may carry paragraphs.
        // sanitize_textarea_field() keeps the line breaks; sanitize_text_field() flattened them.
        $desc = sanitize_textarea_field( wp_unslash( $_POST['webinar_desc'] ) );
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
    $cd_headline = ( !empty( $statusCheck->account_url ) ? _x( 'We are not live yet. <b>we start soon!</b>', 'user_journey', 'webinar-ignition' ) : 'We are not live yet — <b>we start soon!</b>' );
    $webinar_starts_soon = ( !empty( $statusCheck->account_url ) ? _x( 'Starting very soon', 'user_journey', 'webinar-ignition' ) : 'Starting very soon' );
    $email_signup_sbj = ( !empty( $statusCheck->account_url ) ? _x( 'Your webinar details: ', 'user_journey', 'webinar-ignition' ) : 'Your webinar details —' );
    $email_signup_intro = ( !empty( $statusCheck->account_url ) ? _x( 'You are registered. Here are your details so you know exactly when to join.', 'user_journey', 'webinar-ignition' ) : 'You are registered — here are your details so you know exactly when to join.' );
    $email_notiff_sbj_1 = ( !empty( $statusCheck->account_url ) ? _x( 'Tomorrow: your webinar goes live: ', 'user_journey', 'webinar-ignition' ) : 'Tomorrow: your webinar goes live —' );
    $email_notiff_body_1 = ( !empty( $statusCheck->account_url ) ? _x( 'Quick reminder: we are live tomorrow. Here are your details again.', 'user_journey', 'webinar-ignition' ) : 'Quick reminder — we are live tomorrow. Here are your details again.' );
    $email_notiff_sbj_2 = ( !empty( $statusCheck->account_url ) ? _x( 'One hour until we go live: ', 'user_journey', 'webinar-ignition' ) : 'One hour until we go live —' );
    $email_signup_heading = ( !empty( $statusCheck->account_url ) ? _x( 'Everything you need for the webinar', 'user_journey', 'webinar-ignition' ) : 'Everything you need for the webinar' );
    $email_signup_preview = ( !empty( $statusCheck->account_url ) ? _x( 'Save this email. Your link and time are inside.', 'user_journey', 'webinar-ignition' ) : 'Save this email — your link and time are inside.' );
    $email_notiff_1_heading = ( !empty( $statusCheck->account_url ) ? _x( 'Tomorrow\'s webinar: your details', 'user_journey', 'webinar-ignition' ) : 'Tomorrow\'s webinar — your details' );
    $email_notiff_1_preview = ( !empty( $statusCheck->account_url ) ? _x( 'We go live tomorrow. Here is what you need.', 'user_journey', 'webinar-ignition' ) : 'We go live tomorrow — here is what you need.' );
    $email_notiff_2_heading = ( !empty( $statusCheck->account_url ) ? _x( 'One hour to go', 'user_journey', 'webinar-ignition' ) : 'One hour to go' );
    $email_notiff_2_preview = ( !empty( $statusCheck->account_url ) ? _x( 'We start in one hour. See you soon.', 'user_journey', 'webinar-ignition' ) : 'We start in one hour — see you soon.' );
    $email_notiff_3_heading = ( !empty( $statusCheck->account_url ) ? _x( 'We are live now', 'user_journey', 'webinar-ignition' ) : 'We are live now' );
    $email_notiff_3_preview = ( !empty( $statusCheck->account_url ) ? _x( 'Tap below: we are on air.', 'user_journey', 'webinar-ignition' ) : 'Tap below — we are on air.' );
    $email_notiff_4_heading = ( !empty( $statusCheck->account_url ) ? _x( 'Replay is ready for you', 'user_journey', 'webinar-ignition' ) : 'Replay is ready for you' );
    $email_notiff_4_preview = ( !empty( $statusCheck->account_url ) ? _x( 'Catch the replay while it is available.', 'user_journey', 'webinar-ignition' ) : 'Catch the replay while it is available.' );
    $email_notiff_5_heading = ( !empty( $statusCheck->account_url ) ? _x( 'Replay coming down soon', 'user_journey', 'webinar-ignition' ) : 'Replay coming down soon' );
    $email_notiff_5_preview = ( !empty( $statusCheck->account_url ) ? _x( 'Last chance to watch the replay.', 'user_journey', 'webinar-ignition' ) : 'Last chance to watch the replay.' );
    $email_notiff_body_2 = ( !empty( $statusCheck->account_url ) ? _x( 'We start in one hour. Your link is below.', 'user_journey', 'webinar-ignition' ) : 'We start in one hour — your link is below.' );
    $email_notiff_sbj_3 = ( !empty( $statusCheck->account_url ) ? _x( 'We are live. Join us now', 'user_journey', 'webinar-ignition' ) : 'We are live — join us now' );
    $email_notiff_body_3 = ( !empty( $statusCheck->account_url ) ? _x( 'We are on air. Tap below to join us.', 'user_journey', 'webinar-ignition' ) : 'We are on air — tap below to join us.' );
    $email_notiff_sbj_4 = ( !empty( $statusCheck->account_url ) ? _x( 'Replay is ready, ', 'user_journey', 'webinar-ignition' ) : 'Replay is ready —' );
    $email_notiff_body_4 = ( !empty( $statusCheck->account_url ) ? _x( 'The replay is up. Watch it while you can.', 'user_journey', 'webinar-ignition' ) : 'The replay is up — watch it while you can.' );
    $email_notiff_sbj_5 = ( !empty( $statusCheck->account_url ) ? _x( 'Replay coming down soon: ', 'user_journey', 'webinar-ignition' ) : 'Replay coming down soon —' );
    $email_notiff_body_5 = ( !empty( $statusCheck->account_url ) ? _x( 'Have you watched the replay yet? It will not stay up much longer.', 'user_journey', 'webinar-ignition' ) : 'Have you watched the replay yet? It will not stay up much longer.' );
    $twilio_msg = ( !empty( $statusCheck->account_url ) ? _x( 'We start soon. Join live:', 'user_journey', 'webinar-ignition' ) : 'We start soon — join live:' );
    $email_signup_body = $emailSetup . $systemRequirements;
    // Save Campaign Setup
    if ( 'new' === $clone ) {
        if ( $created_thank_you_page_id <= 0 ) {
            $thank_you_page_title = ( isset( $_POST['appname'] ) ? $maintitle . ' ' . __( 'Thank You', 'webinar-ignition' ) : null );
            $created_thank_you_page_id = webinarignition_create_thank_you_page( $campaignID, $applang, $thank_you_page_title );
        }
        $webinar_duration = ( isset( $_POST['webinar_start_duration'] ) ? sanitize_text_field( wp_unslash( $_POST['webinar_start_duration'] ) ) : 60 );
        // Kernel call: normalise TZ to IANA, compute UTC instant and DST-correct reminders.
        // prepare_live_event() refuses an unreadable date/time (null). The check above already
        // stopped such a create before the first write; this is the belt to that braces —
        // nothing may be written from a missing schedule.
        $wi_event = WiEventSchedule::prepare_live_event(
            $live_date,
            $setTime,
            $timezone,
            $webinar_duration
        );
        if ( !is_array( $wi_event ) ) {
            wi_campaign_rollback_incomplete( $campaignID, wi_created_post_id( ( isset( $getPostID ) ? $getPostID : 0 ) ), wi_sanitize_created_post_ids( $created_registration_page_ids ) );
            echo wp_json_encode( array(
                'success' => false,
                'data'    => array(
                    'message' => wi_create_live_schedule_message( array('date', 'time') ),
                ),
            ) );
            die;
        }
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
            'ar_fields_order'                            => array('ar_email', 'ar_name'),
            'ar_required_fields'                         => array('ar_email', 'ar_name'),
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
            'webinar_host_wp_user_id'                    => 0,
            'webinar_created_by_user_id'                 => 0,
            'lp_host_info'                               => '',
            'lp_offer_description'                       => '',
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
            'lp_optin_btn_short'                         => '',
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
                    "isAdvaceIframeActive" => "off",
                    "air_amelia_toggle"    => "on",
                    "response"             => '[advanced_iframe src="https://checkout.freemius.com/plugin/7606/plan/23433/?billing_cycle=monthly&hide_coupon=true&trial=paid&affiliate_user_id=0&currency=auto&locale=auto&user_email={EMAIL}&user_firstname={FIRSTNAME}&user_lastname={LASTNAME}" width="100%" height="100%" transparency="true" use_shortcode_attributes_only="true" scrolling="auto"]',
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
        // #0s: adds the Democracy Poll example to slot 2 for Trial/Unlimited+ hosts with the
        // plugin active; slot 1 above is already the seeded stock example, this only tops it up.
        if ( function_exists( 'wi_webinarignition_ensure_live_cta_defaults' ) ) {
            wi_webinarignition_ensure_live_cta_defaults( $obj, true );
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
                        $imported_content = preg_replace( '/(\\[wi_webinar_block\\b[^]]*?\\bid=\\\\?")(\\d+|\\[WEBINAR_ID\\])(\\\\?")/', '${1}' . $campaignID . '${3}', $imported_content );
                        // Base-template fixtures ship the privacy line as {PRIVACY_NOTE} — translate it under the campaign language.
                        if ( function_exists( 'wi_registration_content_apply_privacy_note' ) ) {
                            $imported_content = wi_registration_content_apply_privacy_note( $imported_content, ( isset( $webinar->webinar_lang ) ? (string) $webinar->webinar_lang : '' ) );
                        }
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
                    $imported_ty_content = preg_replace( '/(\\[wi_webinar_block\\b[^]]*?\\bid=\\\\?")(\\d+|\\[WEBINAR_ID\\])(\\\\?")/', '${1}' . $campaignID . '${3}', $imported_ty_content );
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
            wi_webinarignition_ensure_live_cta_defaults( $webinar, true );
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
                        $imported_content = preg_replace( '/(\\[wi_webinar_block\\b[^]]*?\\bid=\\\\?")(\\d+|\\[WEBINAR_ID\\])(\\\\?")/', '${1}' . $campaignID . '${3}', $imported_content );
                        // Base-template fixtures ship the privacy line as {PRIVACY_NOTE} — translate it under the campaign language.
                        if ( function_exists( 'wi_registration_content_apply_privacy_note' ) ) {
                            $imported_content = wi_registration_content_apply_privacy_note( $imported_content, ( isset( $webinar->webinar_lang ) ? (string) $webinar->webinar_lang : '' ) );
                        }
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
        $webinar->webinar_created_by_user_id = get_current_user_id();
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
            wi_webinarignition_ensure_live_cta_defaults( $webinar, true );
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
            $webinar->webinar_lang = ( class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_normalize_language_slug( $applang ) : $applang );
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
            'ar_fields_order'                            => array('ar_email', 'ar_name'),
            'ar_required_fields'                         => array('ar_email', 'ar_name'),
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
            'webinar_host_wp_user_id'                    => 0,
            'webinar_created_by_user_id'                 => 0,
            'lp_host_info'                               => '',
            'lp_offer_description'                       => '',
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
            'lp_optin_btn_short'                         => '',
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
            'email_notiff_1'                             => 'on',
            'email_notiff_2'                             => 'on',
            'email_notiff_3'                             => 'on',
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
        // #E-022 (2026-07-30): an evergreen campaign already has a playable "live" video at
        // creation (the demo/default auto_video_url above, or one supplied by the wizard),
        // which the shared helper also counts as replay content — see
        // wi_mail_notif_campaign_has_replay_video(). Match the same rule the Save path
        // already applies later (wi_mail_notif_apply_after_live_toggle_rules): a campaign
        // that already has a replay source should not default reminders #4/#5 to off.
        // Slots stay 'off' from the array above when there is no video yet.
        if ( function_exists( 'wi_mail_notif_campaign_has_replay_video' ) && wi_mail_notif_campaign_has_replay_video( $obj ) ) {
            $obj->email_notiff_4 = 'on';
            $obj->email_notiff_5 = 'on';
        }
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
        $cloneParent->webinar_desc = sanitize_textarea_field( wp_unslash( $_POST['webinar_desc'] ) );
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
                $imported_content = preg_replace( '/(\\[wi_webinar_block\\b[^]]*?\\bid=\\\\?")(\\d+|\\[WEBINAR_ID\\])(\\\\?")/', '${1}' . $campaignID . '${3}', $imported_content );
                // Base-template fixtures ship the privacy line as {PRIVACY_NOTE} — translate it under the campaign language.
                if ( function_exists( 'wi_registration_content_apply_privacy_note' ) ) {
                    $imported_content = wi_registration_content_apply_privacy_note( $imported_content, ( isset( $cloneParent->webinar_lang ) ? (string) $cloneParent->webinar_lang : '' ) );
                }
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
        // P124 (2026-07-27): the loop above only updated the local $imported_custom_pages
        // array — it was never written back onto $cloneParent, so every numeric-ID clone
        // persisted the PARENT's old custom_registration_pages (old page_id/content,
        // e.g. the CTA headline shortcode) instead of the child's newly synced content.
        // Same write-back pattern already used by the 'import' === $clone branch above.
        if ( is_array( $imported_custom_pages ) ) {
            $cloneParent->custom_registration_pages = webinarignition_array_to_object( $imported_custom_pages );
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
    // #A1083: page-builder path with a page the host already has — link it instead of starting the page wizard.
    $wi_existing_page_id = ( isset( $_POST['wi_create_existing_page_id'] ) ? absint( wp_unslash( $_POST['wi_create_existing_page_id'] ) ) : 0 );
    if ( $wi_existing_page_id > 0 && 'page_builder' === $wi_ai_page_output_path && function_exists( 'wi_link_registration_page_to_campaign' ) && current_user_can( 'edit_post', $wi_existing_page_id ) && 'page' === get_post_type( $wi_existing_page_id ) && in_array( get_post_status( $wi_existing_page_id ), array('publish', 'draft'), true ) ) {
        // Ask before writing. The opt-in shortcode used to be appended unconditionally, and only
        // afterwards was the page offered for linking — so a thank-you page picked here came out of
        // the request carrying a sign-up form while the link itself was refused: changed content,
        // no registration page, and not a word to the host. Refuse first, touch nothing after.
        $wi_existing_blocked = function_exists( 'wi_page_role_blocks_registration_use' ) && wi_page_role_blocks_registration_use( $wi_existing_page_id );
        if ( $wi_existing_blocked ) {
            set_transient( 'wi_create_reg_page_notice_' . get_current_user_id(), __( 'That page is your thank-you or ended page — visitors see it after the webinar, so it cannot also be the page they sign up on. The page was left untouched. Pick another page, or let WebinarIgnition create the registration page for you.', 'webinar-ignition' ), 5 * MINUTE_IN_SECONDS );
        }
        $wi_existing_content = (string) get_post_field( 'post_content', $wi_existing_page_id );
        if ( !$wi_existing_blocked && false === strpos( $wi_existing_content, '[wi_webinar_block' ) ) {
            wp_update_post( array(
                'ID'           => $wi_existing_page_id,
                'post_content' => $wi_existing_content . "\n\n" . '[wi_webinar_block id="' . $campaignID . '" block="reg_optin_section"]',
            ) );
        }
        if ( wi_link_registration_page_to_campaign( $campaignID, $wi_existing_page_id ) ) {
            if ( function_exists( 'wi_mark_page_builder_shortcodes_unlocked' ) ) {
                wi_mark_page_builder_shortcodes_unlocked( $campaignID );
            }
            if ( function_exists( 'wi_mark_page_builder_build_done' ) ) {
                wi_mark_page_builder_build_done( $campaignID );
            }
        }
    }
    // Sanitize the campaign ID
    $campaignID = intval( $campaignID );
    // Assuming $campaignID is an integer
    // E-053: the new campaign gets a public link identity of its own — never the one it was
    // cloned from, and never the one baked into a template file.
    wi_campaign_mint_own_public_hash( $campaignID );
    // Atomic guard (2026-09-12): a placeholder option is not a webinar. If no branch wrote real
    // data, take the half-created row and its pages back instead of leaving a phantom behind.
    if ( function_exists( 'wi_campaign_dataset_present' ) && !wi_campaign_dataset_present( $campaignID ) ) {
        // Only ids this create really produced; WP_Error / 0 never reach the rollback (F1).
        $wi_rollback_pages = wi_sanitize_created_post_ids( $created_registration_page_ids );
        $wi_rollback_pages[] = wi_created_post_id( ( isset( $created_thank_you_page_id ) ? $created_thank_you_page_id : 0 ) );
        wi_campaign_rollback_incomplete( $campaignID, wi_created_post_id( ( isset( $getPostID ) ? $getPostID : 0 ) ), $wi_rollback_pages );
        // F2: the campaign is gone — never hand its id back. Answer with a plain error object the
        // dashboard JS shows as a failure, instead of redirecting into the deleted campaign.
        echo wp_json_encode( array(
            'success' => false,
            'data'    => array(
                'message' => __( 'The webinar could not be created — its data could not be stored. Nothing was created, please try again.', 'webinar-ignition' ),
            ),
        ) );
        die;
    }
    switch_to_locale( $current_locale_temp );
    // $webinar_data_readable = $webinar;
    // if ( isset( $webinar_data_readable['option_value'] ) ) {
    // 	$webinar_data_readable['option_value'] = maybe_unserialize( $webinar_data_readable['option_value'] );
    // }
    // *****************************************************************************
    // Success is echoed only here, after the guard above proved the campaign is real.
    echo esc_attr( $campaignID );
    die;
}

/**
 * Compact search text: lowercase, strip accents, ignore spaces / hyphens / underscores.
 * So "100ms" matches "100 ms" and "New York" matches "New_York" / "NewYork".
 *
 * @param string $value Raw query or haystack.
 * @return string
 */
function wi_normalize_search_text(  $value  ) {
    $value = (string) $value;
    if ( function_exists( 'remove_accents' ) ) {
        $value = remove_accents( $value );
    }
    $value = strtolower( $value );
    $value = preg_replace( '/[\\s\\-_\\.]+/u', '', $value );
    return ( is_string( $value ) ? $value : '' );
}

add_action( 'wp_ajax_wi_create_search_pages', 'wi_create_search_pages_callback' );
/**
 * Create flow (#A1083): search WP pages for the "I already have a registration page" picker.
 */
function wi_create_search_pages_callback() {
    if ( !check_ajax_referer( 'wi_create_pages', 'security', false ) ) {
        wp_send_json_error( array(
            'message' => 'invalid_nonce',
        ), 403 );
    }
    if ( !current_user_can( 'edit_pages' ) && !current_user_can( 'edit_posts' ) ) {
        wp_send_json_error( array(
            'message' => 'forbidden',
        ), 403 );
    }
    $q = ( isset( $_REQUEST['q'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['q'] ) ) : '' );
    $wi_pages = array();
    $seen_ids = array();
    $compact_q = ( function_exists( 'wi_normalize_search_text' ) ? wi_normalize_search_text( $q ) : strtolower( preg_replace( '/\\s+/', '', $q ) ) );
    // Exact page ID match first (search by ID).
    if ( '' !== $q && ctype_digit( $q ) ) {
        $wi_by_id = get_post( (int) $q );
        if ( $wi_by_id instanceof WP_Post && 'page' === $wi_by_id->post_type && in_array( $wi_by_id->post_status, array('publish', 'draft'), true ) && current_user_can( 'edit_post', $wi_by_id->ID ) ) {
            $wi_pages[] = $wi_by_id;
            $seen_ids[$wi_by_id->ID] = true;
        }
    }
    $args = array(
        'post_type'              => 'page',
        'post_status'            => array('publish', 'draft'),
        'posts_per_page'         => 30,
        'orderby'                => 'date',
        'order'                  => 'DESC',
        'no_found_rows'          => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    );
    if ( '' !== $q && !ctype_digit( $q ) ) {
        $args['s'] = $q;
    } elseif ( '' !== $q && ctype_digit( $q ) ) {
        // Also title-search numeric strings (e.g. "2026" in titles).
        $args['s'] = $q;
    }
    foreach ( get_posts( $args ) as $wi_page ) {
        if ( isset( $seen_ids[$wi_page->ID] ) ) {
            continue;
        }
        $wi_pages[] = $wi_page;
        $seen_ids[$wi_page->ID] = true;
        if ( count( $wi_pages ) >= 30 ) {
            break;
        }
    }
    // Space-insensitive match (#A1093): WP `s=` often returns unrelated recent posts.
    // Prefer compact SQL matches ("100ms" ≡ "100 ms") across all pages.
    if ( '' !== $compact_q && strlen( $compact_q ) >= 2 ) {
        global $wpdb;
        $like = '%' . $wpdb->esc_like( $compact_q ) . '%';
        $compact_ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts}\n\t\t\t\tWHERE post_type = 'page'\n\t\t\t\tAND post_status IN ('publish','draft')\n\t\t\t\tAND REPLACE(REPLACE(REPLACE(LOWER(post_title),' ',''),'-',''),'_','') LIKE %s\n\t\t\t\tORDER BY post_date DESC\n\t\t\t\tLIMIT 30", $like ) );
        $compact_pages = array();
        $compact_seen = array();
        foreach ( (array) $compact_ids as $compact_id ) {
            $compact_id = absint( $compact_id );
            if ( $compact_id < 1 || isset( $compact_seen[$compact_id] ) ) {
                continue;
            }
            $wi_page = get_post( $compact_id );
            if ( !$wi_page instanceof WP_Post ) {
                continue;
            }
            $compact_pages[] = $wi_page;
            $compact_seen[$wi_page->ID] = true;
        }
        // Keep ID-exact hits even when title does not compact-match.
        $wi_pages = array();
        $seen_ids = array();
        if ( '' !== $q && ctype_digit( $q ) ) {
            $wi_by_id = get_post( (int) $q );
            if ( $wi_by_id instanceof WP_Post && 'page' === $wi_by_id->post_type && in_array( $wi_by_id->post_status, array('publish', 'draft'), true ) && current_user_can( 'edit_post', $wi_by_id->ID ) ) {
                $wi_pages[] = $wi_by_id;
                $seen_ids[$wi_by_id->ID] = true;
            }
        }
        foreach ( $compact_pages as $wi_page ) {
            if ( isset( $seen_ids[$wi_page->ID] ) ) {
                continue;
            }
            $wi_pages[] = $wi_page;
            $seen_ids[$wi_page->ID] = true;
        }
    }
    $items = array();
    foreach ( $wi_pages as $wi_page ) {
        // This picker feeds "I already have a page people visit", which turns the chosen page into
        // the campaign's registration page. Offering thank-you and ended pages here is how a host
        // ends up with a sign-up form on the page his registrants land on after signing up. Same
        // restraint as everywhere else: only a proven thankyou/closed page disappears from the
        // list, "unknown" and "room" stay pickable.
        if ( function_exists( 'wi_page_role_blocks_registration_use' ) && wi_page_role_blocks_registration_use( (int) $wi_page->ID ) ) {
            continue;
        }
        $wi_title = ( '' !== $wi_page->post_title ? $wi_page->post_title : __( '(no title)', 'webinar-ignition' ) );
        $wi_label = (int) $wi_page->ID . ' - ' . $wi_title;
        if ( 'draft' === $wi_page->post_status ) {
            $wi_label .= ' (' . __( 'Draft', 'webinar-ignition' ) . ')';
        }
        $items[] = array(
            'id'     => (int) $wi_page->ID,
            'title'  => $wi_title,
            'status' => $wi_page->post_status,
            'label'  => $wi_label,
        );
    }
    wp_send_json_success( array(
        'items' => $items,
    ) );
}

/**
 * Creates three registration pages and associates them with a webinar
 * 
 * @param int $campaignID The ID of the webinar to associate with the pages
 * @param string $force_lang Optional. Force a specific locale.
 * @param array $template_names Optional. Per-layout page titles from the campaign JSON.
 * @param int $only Optional. Build only this layout number (1, 2 or 3). 0 builds all three,
 *                  which is what every existing caller gets. The background build uses it to
 *                  write one page per step and to report progress between them.
 * @return array Array of created page IDs
 */
function webinarignition_create_registration_pages(
    $campaignID,
    $force_lang = null,
    $template_names = array(),
    $only = 0
) {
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
        $webinar_data->webinar_lang = WebinarignitionManager::webinarignition_normalize_language_slug( $force_lang );
    }
    if ( !empty( $webinar_data ) ) {
        WebinarignitionManager::webinarignition_set_locale( $webinar_data );
    }
    // The pages bake the host photo into their saved markup. Settle the Gravatar question
    // now (one HEAD request, admin action) so a host who has a photo really gets it — and a
    // host who has none gets no image box instead of a broken one.
    if ( !empty( $webinar_data ) && function_exists( 'webinarignition_prime_host_gravatar_verdict' ) ) {
        webinarignition_prime_host_gravatar_verdict( $webinar_data );
    }
    // Create three registration pages
    for ($i = 1; $i <= 3; $i++) {
        // $only: build exactly one layout (background build, 2026-10-25). 0, the default,
        // keeps the original behaviour: all three in this one call.
        if ( $only > 0 && (int) $only !== $i ) {
            continue;
        }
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
            // Insert the page. wp_insert_post() returns WP_Error on failure — never let that
            // reach the meta writes or the returned id list (it would become post ID 1).
            $page_id = wi_created_post_id( wp_insert_post( $page_args ) );
            if ( $page_id > 0 ) {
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
                // Applied-once mark: the WI landing template was set here, so later admin choices win.
                update_post_meta( $page_id, '_wi_landing_template_applied', '1' );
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
        $webinar_data->webinar_lang = WebinarignitionManager::webinarignition_normalize_language_slug( $force_lang );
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
    // Insert the page. A WP_Error must never leave this function — every caller casts the
    // result to int, and (int) WP_Error === 1 would point them at post ID 1.
    $page_id = wi_created_post_id( wp_insert_post( $page_args ) );
    if ( $page_id > 0 ) {
        // Set the webinar ID as meta for the page (same pattern as registration pages)
        update_post_meta( $page_id, 'webinarignitionx_webinar_id', $campaignID );
        // Also set the meta box select for compatibility
        update_post_meta( $page_id, 'webinarignitionx_meta_box_select', $campaignID );
        // Mark this as a Thank You page
        update_post_meta( $page_id, 'webinarignition_thank_you_page', 'yes' );
        update_post_meta( $page_id, '_wi_created_by_wi', '1' );
        $wi_reg_tpl = ( function_exists( 'webinarignition_get_registration_template_name' ) ? webinarignition_get_registration_template_name() : 'twentytwentyfive//page-webinar-registration' );
        update_post_meta( $page_id, '_wp_page_template', $wi_reg_tpl );
        // Applied-once mark: the WI landing template was set here, so later admin choices win.
        update_post_meta( $page_id, '_wi_landing_template_applied', '1' );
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

/**
 * Merge one themed registration layout's content into one page (2026-10-25).
 *
 * This is the body of the loop that used to sit inline in
 * wi_ai_create_webinar_from_json(): privacy line, host photo, hero marker, the remembered
 * animation hash. It is a function of its own because the build can now run in two places,
 * the synchronous create and the background worker (wi_build_run_step() in
 * inc/wi-build-progress.php), and both must write a page the same way.
 *
 * @param int    $campaignID Campaign id.
 * @param int    $page_id    The page to write.
 * @param int    $index      Layout number 1..3.
 * @param array  $slot       The layout's entry from `custom_registration_pages`.
 * @param object $webinar    Campaign object (language, host photo come from it).
 * @return array The layout entry, with page_id (and content, when it was written).
 */
function wi_ai_merge_registration_page_content(
    $campaignID,
    $page_id,
    $index,
    $slot,
    $webinar
) {
    $campaignID = absint( $campaignID );
    $page_id = absint( $page_id );
    $slot = ( is_array( $slot ) ? $slot : array() );
    $template_key = 'template_' . (int) $index;
    $imported_content_encoded = ( isset( $slot['content'] ) ? $slot['content'] : '' );
    $imported_content = json_decode( $imported_content_encoded, true );
    if ( empty( $imported_content ) && !empty( $imported_content_encoded ) ) {
        $imported_content = $imported_content_encoded;
    }
    $imported_content = preg_replace( '/(\\[wi_webinar_block\\b[^]]*?\\bid=\\\\?")(\\d+|\\[WEBINAR_ID\\])(\\\\?")/', '${1}' . $campaignID . '${3}', $imported_content );
    // Base-template fixtures ship the privacy line as {PRIVACY_NOTE} — translate it under the campaign language.
    if ( function_exists( 'wi_registration_content_apply_privacy_note' ) ) {
        $imported_content = wi_registration_content_apply_privacy_note( $imported_content, ( is_object( $webinar ) && isset( $webinar->webinar_lang ) ? (string) $webinar->webinar_lang : '' ) );
    }
    // #E-147: the host photo is baked into the markup, never read at render time. This is
    // the moment where markup and campaign are both at hand — put lp_host_image in (when
    // the campaign carries one) and keep the portrait address on the page, so a photo
    // stored later still finds the slot.
    $wi_host_portrait_src = '';
    if ( class_exists( 'WI_AI_Generator' ) ) {
        $wi_host_photo_applied = WI_AI_Generator::get_instance()->apply_host_photo_to_registration_content( $template_key, (string) $imported_content, $webinar );
        $imported_content = $wi_host_photo_applied['content'];
        $wi_host_portrait_src = $wi_host_photo_applied['portrait_src'];
    }
    if ( !empty( $imported_content ) && false === strpos( $imported_content, '{HERO_HEADLINE}' ) ) {
        // #Geltungsbereich (Tobias 2026-09-27, Prüfer FUND 1): the animation travels
        // marker-less out of the template (the campaign did not exist while it was
        // built). NOW page and campaign are both at hand — stamp THIS campaign's marker
        // onto it, so a later host edit stays detectable and the portrait swap finds its
        // block. This is the CREATE path (wi_ai_create_webinar_from_json); the improve/
        // rebuild path stamps in wi-ai-generator.php the same way.
        if ( $campaignID > 0 && function_exists( 'wi_reg_hero_stamp_campaign_marker' ) ) {
            $imported_content = wi_reg_hero_stamp_campaign_marker( $imported_content, $campaignID );
        }
        $wi_written = wp_update_post( array(
            'ID'           => $page_id,
            'post_content' => $imported_content,
        ), true );
        if ( is_wp_error( $wi_written ) ) {
            // A page that could not be written is never remembered as done.
            $slot['page_id'] = $page_id;
            return $slot;
        }
        if ( class_exists( 'WI_AI_Generator' ) ) {
            WI_AI_Generator::get_instance()->remember_host_portrait_on_page( $page_id, $wi_host_portrait_src );
        }
        // Remember what THIS run placed — the same no-clobber memory
        // wi_reg_hero_apply_animation_to_page() keeps.
        if ( $campaignID > 0 && function_exists( 'wi_reg_hero_content_animation_hash' ) && function_exists( 'wi_reg_hero_hash_meta_key' ) ) {
            $wi_fresh = (string) get_post_field( 'post_content', $page_id, 'raw' );
            $wi_hash = wi_reg_hero_content_animation_hash( $wi_fresh, $campaignID );
            if ( '' === $wi_hash ) {
                $wi_hash = wi_reg_hero_content_animation_hash( $wi_fresh, 0 );
            }
            if ( '' !== $wi_hash ) {
                update_post_meta( $page_id, wi_reg_hero_hash_meta_key( $campaignID ), $wi_hash );
            }
        }
        $slot['content'] = json_encode( $imported_content );
    }
    $slot['page_id'] = $page_id;
    return $slot;
}

/**
 * Create a webinar campaign from an already-generated AI campaign JSON (#A1130).
 *
 * Same end result as the `ailive`/`aievergreen` branch of webinarignition_create_callback()
 * (themed registration pages + thank-you page + mail schedule + streaming defaults), but
 * callable in-process with a decoded JSON array instead of round-tripping through $_POST.
 * Used by the AI wizard's confirm/generate step and by the capability-kernel agent tool.
 *
 * Since 2026-10-25 the caller can ask for the build to be SPLIT (`$opts['defer']`): this
 * function then writes the campaign row, its main page and the complete campaign option and
 * returns, while the pages (three registration layouts, thank-you page, room step) are built
 * by wi_build_run_step() in inc/wi-build-progress.php. That is what turns a 46 second wait
 * into an answer within seconds. Without the flag nothing changes: the same function builds
 * everything here, in one go, exactly as before.
 *
 * @param array       $json  Decoded campaign JSON (assoc array), e.g. from
 *                           WI_AI_Generator::generate_campaign_json().
 * @param string      $clone 'ailive' or 'aievergreen'.
 * @param string|null $title Optional title override; defaults to the JSON's webinarURLName2/appname.
 * @param array       $opts  Optional. array( 'defer' => true ) builds the pages in the background.
 * @return int Campaign ID on success, 0 on failure.
 */
function wi_ai_create_webinar_from_json(
    $json,
    $clone,
    $title = null,
    $opts = array()
) {
    global $wpdb;
    if ( !is_array( $json ) || !in_array( $clone, array('ailive', 'aievergreen'), true ) ) {
        return 0;
    }
    // Split build (2026-10-25): only when the caller asks for it AND the background is really
    // there. A site without inc/wi-build-progress.php keeps the fully synchronous build.
    $wi_build_defer = !empty( $opts['defer'] ) && function_exists( 'wi_build_queue_start' );
    if ( function_exists( 'webinarignition_ensure_twentytwentyfive_theme' ) ) {
        webinarignition_ensure_twentytwentyfive_theme();
    }
    $table_db_name = $wpdb->prefix . 'webinarignition';
    $wi_import_title = ( isset( $json['webinarURLName2'] ) && '' !== trim( (string) $json['webinarURLName2'] ) ? sanitize_text_field( $json['webinarURLName2'] ) : '' );
    $maintitle = ( null !== $title && '' !== trim( (string) $title ) ? sanitize_text_field( $title ) : (( '' !== $wi_import_title ? $wi_import_title : sanitize_text_field( $json['appname'] ?? __( 'New Webinar', 'webinar-ignition' ) ) )) );
    // REQUIRED-FIELDS-POLICY (M2, Tobias 2026-09-08) — Daten-Ebene des gemeinsamen
    // Anlege-Engpasses. Die Rueckfrage-Ebene sitzt davor im Kernel
    // (WI_Capability_Kernel::required_create_fields_halt() in tool_create_webinar()); diese
    // Invarianten sind der letzte Riegel direkt am JSON-Eingang, unabhaengig davon, welcher
    // Weg eine Kampagne hier hineinreicht: (a) ein Gastgeber-Name muss auf der Kampagne stehen
    // (kein Platzhalter-/leerer Name auf Teilnehmer-Seiten), (b) Evergreen traegt nie ein fixes
    // Datum (AUTO-Invariante, webinarignition_is_auto() liest genau dieses Feld), (c) Live
    // laeuft nie auf dem AUTO-Marker.
    if ( '' === trim( ( isset( $json['webinar_host'] ) ? (string) $json['webinar_host'] : '' ) ) ) {
        return 0;
    }
    if ( 'aievergreen' === $clone ) {
        $json['webinar_date'] = 'AUTO';
        $json['webinar_date_submit'] = 'AUTO';
    } elseif ( 'ailive' === $clone ) {
        // Live-schedule rule (Tobias 2026-11-07): a live campaign without a date or a start
        // time is refused here, whatever door it came through (import, agent, wizard). It
        // used to be accepted and written as-is: campaign 99571 on staging was created that
        // way and its registration page showed no date at all.
        $wi_live_date_raw = ( isset( $json['webinar_date'] ) ? (string) $json['webinar_date'] : '' );
        $wi_live_time_raw = ( isset( $json['webinar_start_time'] ) ? (string) $json['webinar_start_time'] : '' );
        if ( 'AUTO' === strtoupper( trim( $wi_live_date_raw ) ) ) {
            return 0;
        }
        if ( class_exists( 'WiEventSchedule' ) && !empty( WiEventSchedule::live_event_gaps( $wi_live_date_raw, $wi_live_time_raw ) ) ) {
            return 0;
        }
    }
    $_imp_crp = ( isset( $json['custom_registration_pages'] ) ? (array) $json['custom_registration_pages'] : array() );
    $template_names = array(
        'template_1_title' => $_imp_crp['template_1']['title'] ?? sprintf( __( '%s Registration layout 1', 'webinar-ignition' ), $maintitle ),
        'template_2_title' => $_imp_crp['template_2']['title'] ?? sprintf( __( '%s Registration layout 2', 'webinar-ignition' ), $maintitle ),
        'template_3_title' => $_imp_crp['template_3']['title'] ?? sprintf( __( '%s Registration layout 3', 'webinar-ignition' ), $maintitle ),
    );
    $_wi_inserted = $wpdb->insert( $table_db_name, array(
        'appname'      => $maintitle,
        'camtype'      => $clone,
        'total_lp'     => '0%%0',
        'total_ty'     => '0%%0',
        'total_live'   => '0%%0',
        'total_replay' => '0%%0',
        'created'      => gmdate( 'F j, Y' ),
    ) );
    $campaignID = absint( $wpdb->insert_id );
    if ( false === $_wi_inserted || $campaignID < 1 ) {
        return 0;
    }
    $getPostID = wp_insert_post( array(
        'post_title'   => $maintitle,
        'post_type'    => 'page',
        'post_content' => $maintitle,
        'post_status'  => 'publish',
    ) );
    if ( is_wp_error( $getPostID ) ) {
        $getPostID = 0;
    }
    $wpdb->update( $table_db_name, array(
        'postID' => $getPostID,
    ), array(
        'id' => $campaignID,
    ) );
    update_post_meta( $getPostID, 'webinarignitionx_meta_box_select', esc_attr( $campaignID ) );
    update_option( 'wi_webinar_post_id_' . $campaignID, $getPostID );
    $applang = ( isset( $json['webinar_lang'] ) ? sanitize_text_field( $json['webinar_lang'] ) : '' );
    if ( class_exists( 'WebinarignitionManager' ) ) {
        $applang = WebinarignitionManager::webinarignition_resolve_participant_locale( ( '' !== $applang ? $applang : 'en_US' ) );
    }
    if ( '' !== $applang ) {
        update_post_meta( $getPostID, 'wi_webinar_lang', $applang );
    }
    $wi_ai_page_output_path = 'standard';
    if ( function_exists( 'wi_sanitize_ai_page_output_path' ) && !empty( $json['wi_page_output_path'] ) ) {
        $wi_ai_page_output_path = wi_sanitize_ai_page_output_path( $json['wi_page_output_path'] );
    }
    // Split build: the queue and the first state mark go out HERE, right after the campaign row
    // and its main page exist, not at the end of the function. A client that asks three seconds
    // later already sees the campaign step instead of "there is no build": the earliest honest
    // sign of life this request can give. The page steps may start at once (they write no
    // campaign option); the last step reads back what it wrote, so a later write from this
    // request can never leave a "finished" build without pages (inc/wi-build-progress.php).
    if ( $wi_build_defer ) {
        wi_build_queue_start( $campaignID, array(
            'json'             => $json,
            'clone'            => $clone,
            'title'            => $title,
            'maintitle'        => $maintitle,
            'applang'          => $applang,
            'template_names'   => $template_names,
            'page_output_path' => $wi_ai_page_output_path,
            'post_id'          => $getPostID,
        ) );
    }
    $create_gb_pages = 'page_builder' !== $wi_ai_page_output_path && !$wi_build_defer;
    $created_registration_page_ids = ( $create_gb_pages ? wi_sanitize_created_post_ids( webinarignition_create_registration_pages( $campaignID, $applang, $template_names ) ) : array() );
    $all_registration_page_ids = ( !empty( $created_registration_page_ids ) && is_array( $created_registration_page_ids ) ? wi_sanitize_created_post_ids( $created_registration_page_ids ) : array() );
    $default_registration_page_id = 0;
    if ( !empty( $all_registration_page_ids ) ) {
        $default_registration_page_id = ( function_exists( 'wi_pick_last_campaign_registration_page_id' ) ? (int) wi_pick_last_campaign_registration_page_id( $all_registration_page_ids, $campaignID ) : (int) end( $all_registration_page_ids ) );
    }
    do_action( 'webinarignition_campaign_created', $campaignID );
    // Initialize the data option (2026-09-12): update_option(), never add_option() — add_option()
    // silently fails when the name already exists, which is one way a row without data was born.
    // A branch below writes the real object; the end guard removes the placeholder again if no
    // branch ever did, so a half-finished create never stays as a phantom.
    update_option( 'webinarignition_campaign_' . $campaignID, '' );
    $webinar = webinarignition_array_to_object( $json );
    $webinar->webinarURLName2 = $maintitle;
    // Live-schedule rule, writing half (Tobias 2026-11-07): the schedule is normalised here,
    // through the same kernel every other write uses — one rule, never a second date logic.
    // This also fills the canonical UTC moment when an import JSON carries date and time but
    // no computed instant, so reminders and the room read one truth.
    if ( 'ailive' === $clone && class_exists( 'WiEventSchedule' ) ) {
        $wi_live_event = WiEventSchedule::prepare_live_event(
            ( isset( $webinar->webinar_date ) ? (string) $webinar->webinar_date : '' ),
            ( isset( $webinar->webinar_start_time ) ? (string) $webinar->webinar_start_time : '' ),
            ( isset( $webinar->webinar_timezone ) ? (string) $webinar->webinar_timezone : '' ),
            ( isset( $webinar->webinar_start_duration ) ? (int) $webinar->webinar_start_duration : 60 )
        );
        if ( !is_array( $wi_live_event ) ) {
            // Unreachable behind the same check above; if it ever happens, create nothing.
            wi_campaign_rollback_incomplete( $campaignID, wi_created_post_id( $getPostID ), wi_sanitize_created_post_ids( $all_registration_page_ids ) );
            return 0;
        }
        $webinar->webinar_date = $wi_live_event['webinar_date'];
        $webinar->webinar_date_submit = $wi_live_event['webinar_date'];
        $webinar->webinar_start_time = $wi_live_event['webinar_start_time'];
        $webinar->webinar_start_time_submit = $wi_live_event['webinar_start_time'];
        $webinar->webinar_timezone = $wi_live_event['webinar_timezone'];
        $webinar->webinar_event_start_gmt = $wi_live_event['webinar_event_start_gmt'];
    }
    // In the split build the thank-you page belongs to the background (step 6), so the
    // campaign option is written here without it and the worker writes the page id in.
    $created_thank_you_page_id = ( $wi_build_defer ? 0 : wi_created_post_id( webinarignition_create_thank_you_page( $campaignID, ( !empty( $webinar->webinar_lang ) ? $webinar->webinar_lang : $applang ), sprintf( 
        /* translators: %s: webinar title */
        __( '%s Thank You', 'webinar-ignition' ),
        $maintitle
     ) ) ) );
    $webinar->webinar_permalink = get_permalink( $getPostID );
    $webinar->id = (string) $campaignID;
    $wi_lang_source = '';
    if ( isset( $webinar->webinar_lang ) && '' !== trim( (string) $webinar->webinar_lang ) ) {
        $wi_lang_source = (string) $webinar->webinar_lang;
    } elseif ( '' !== $applang ) {
        $wi_lang_source = $applang;
    }
    if ( '' !== $wi_lang_source && class_exists( 'WebinarignitionManager' ) ) {
        $webinar->webinar_lang = WebinarignitionManager::webinarignition_resolve_participant_locale( $wi_lang_source );
    }
    // Merge themed registration-page content from the JSON into the freshly created pages.
    if ( isset( $webinar->custom_registration_pages ) ) {
        $imported_custom_pages = $webinar->custom_registration_pages;
        if ( is_object( $imported_custom_pages ) ) {
            $imported_custom_pages = json_decode( wp_json_encode( $imported_custom_pages ), true );
        }
        if ( is_array( $imported_custom_pages ) ) {
            foreach ( $created_registration_page_ids as $index => $page_id ) {
                $template_key = 'template_' . ($index + 1);
                if ( !isset( $imported_custom_pages[$template_key] ) ) {
                    continue;
                }
                // One page's themed content. The body lives in
                // wi_ai_merge_registration_page_content() above, because the background
                // worker writes the same page the same way (wi_build_run_step()).
                $imported_custom_pages[$template_key] = wi_ai_merge_registration_page_content(
                    $campaignID,
                    (int) $page_id,
                    (int) $index + 1,
                    $imported_custom_pages[$template_key],
                    $webinar
                );
            }
            $webinar->custom_registration_pages = webinarignition_array_to_object( $imported_custom_pages );
        }
    }
    $webinar->custom_registration_page = $all_registration_page_ids;
    $webinar->default_registration_page = ( $default_registration_page_id > 0 ? (string) $default_registration_page_id : '' );
    if ( $created_thank_you_page_id > 0 ) {
        $webinar->custom_thankyou_page = (string) $created_thank_you_page_id;
    }
    $webinar->campaign_type = 'gb';
    $webinar->webinar_created_by = 'ai';
    $webinar->webinar_created_by_user_id = get_current_user_id();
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
    // Streaming defaults: a fresh AI create always inherits the site's global streaming profile.
    $wi_global_streaming = ( function_exists( 'wi_get_global_streaming_profile' ) ? wi_get_global_streaming_profile() : array() );
    $wi_streaming_type = ( isset( $wi_global_streaming['video_integration'] ) && '' !== (string) $wi_global_streaming['video_integration'] ? (string) $wi_global_streaming['video_integration'] : '100_ms_integration' );
    $webinar->wi_streaming_use_global = 'yes';
    $webinar->video_integration = $wi_streaming_type;
    if ( 'embeded_video' === $wi_streaming_type ) {
        $webinar->webinar_video_type_toggle = ( isset( $wi_global_streaming['webinar_video_type_toggle'] ) ? (string) $wi_global_streaming['webinar_video_type_toggle'] : 'iframe' );
        $webinar->webinar_youtube_url = ( isset( $wi_global_streaming['webinar_youtube_url'] ) ? (string) $wi_global_streaming['webinar_youtube_url'] : '' );
        $webinar->webinar_youtube_gdpr = ( isset( $wi_global_streaming['webinar_youtube_gdpr'] ) ? (string) $wi_global_streaming['webinar_youtube_gdpr'] : 'no' );
        $webinar->webinar_live_video = ( isset( $wi_global_streaming['webinar_live_video'] ) ? (string) $wi_global_streaming['webinar_live_video'] : '' );
    } elseif ( '100_ms_integration' === $wi_streaming_type ) {
        if ( empty( $webinar->hunderedms_template ) && !empty( $wi_global_streaming['hunderedms_template'] ) ) {
            $webinar->hunderedms_template = (string) $wi_global_streaming['hunderedms_template'];
        }
        if ( empty( $webinar->hundered_ms_template_subdomain ) && !empty( $wi_global_streaming['hundered_ms_template_subdomain'] ) ) {
            $webinar->hundered_ms_template_subdomain = (string) $wi_global_streaming['hundered_ms_template_subdomain'];
        }
    }
    if ( function_exists( 'wi_webinarignition_apply_default_cta_to_ai_imported_webinar' ) ) {
        wi_webinarignition_apply_default_cta_to_ai_imported_webinar( $webinar, $clone );
    }
    if ( 'ailive' === $clone && function_exists( 'wi_webinarignition_ensure_live_cta_defaults' ) ) {
        wi_webinarignition_ensure_live_cta_defaults( $webinar, true );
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
    // #A1132 Frames: only apply a reminder frame when the agent create explicitly asked for
    // one (wi_reminder_frame injected into $json by WI_Capability_Kernel::create_webinar_via_ai()).
    // 'factory' (the default when the prompt was silent) means "leave the AI/base-template
    // reminders alone" — no forced apply on every ailive create anymore.
    if ( 'ailive' === $clone && isset( $webinar->wi_reminder_frame ) && class_exists( 'WI_Capability_Kernel' ) && is_callable( array('WI_Capability_Kernel', 'apply_reminder_frame') ) ) {
        $reminder_frame = WI_Capability_Kernel::sanitize_reminder_frame( $webinar->wi_reminder_frame );
        if ( 'factory' !== $reminder_frame ) {
            $webinar = WI_Capability_Kernel::apply_reminder_frame( $webinar, $reminder_frame );
        }
    }
    if ( empty( $webinar->webinar_lang ) && '' !== $applang ) {
        $webinar->webinar_lang = ( class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_normalize_language_slug( $applang ) : $applang );
    }
    if ( class_exists( 'WebinarignitionManager' ) ) {
        $webinar->settings_language = WebinarignitionManager::webinarignition_resolve_settings_language_for_save( 'yes', ( isset( $webinar->webinar_lang ) ? (string) $webinar->webinar_lang : $applang ) );
    } elseif ( empty( $webinar->settings_language ) && '' !== $applang ) {
        $webinar->settings_language = $applang;
    }
    if ( function_exists( 'wi_webinarignition_ensure_giveaway_hidden_by_default' ) ) {
        $webinar = wi_webinarignition_ensure_giveaway_hidden_by_default( $webinar );
    }
    if ( class_exists( 'WiEventSchedule' ) ) {
        $webinar = WiEventSchedule::wi_sync_stored_formats_from_locale( $webinar );
    }
    // KI default: Privacy checkbox visibility = EU/EEA/UK/CH only (not Always), unless host JSON set never.
    $wi_ai_gv = ( isset( $webinar->gdpr_field_visibility ) ? sanitize_key( (string) $webinar->gdpr_field_visibility ) : '' );
    if ( 'never' !== $wi_ai_gv ) {
        $webinar->gdpr_field_visibility = 'eu_only';
    }
    // Verified write (2026-09-12). F3: it is not enough that SOME object is stored — the fields
    // THIS create made (linked page, registration pages, thank-you page) must really be in it.
    // A failed final write would leave the previous object behind and still read as "present",
    // so the expected fields are compared explicitly. Any miss means rollback + return 0.
    $wi_expected = array();
    if ( $default_registration_page_id > 0 ) {
        $wi_expected['default_registration_page'] = (string) $default_registration_page_id;
    }
    if ( !empty( $all_registration_page_ids ) ) {
        $wi_expected['custom_registration_page'] = array_map( 'strval', $all_registration_page_ids );
    }
    if ( $created_thank_you_page_id > 0 ) {
        $wi_expected['custom_thankyou_page'] = (string) $created_thank_you_page_id;
    }
    update_option( 'webinarignition_campaign_' . $campaignID, $webinar );
    if ( function_exists( 'wp_cache_delete' ) ) {
        wp_cache_delete( 'webinarignition_campaign_' . $campaignID, 'options' );
    }
    $wi_dataset_ok = function_exists( 'wi_campaign_dataset_present' ) && wi_campaign_dataset_present( $campaignID );
    if ( $wi_dataset_ok && function_exists( 'wi_campaign_dataset_matches' ) ) {
        $wi_dataset_ok = wi_campaign_dataset_matches( $campaignID, $wi_expected );
    }
    // In the split build the pages do not exist yet, so there is nothing to compare them
    // with: the page fields are checked by the background worker (wi_build_step_finish())
    // once it has written them. Everything this request itself wrote is still checked.
    if ( $getPostID < 1 || !$wi_build_defer && !$wi_dataset_ok ) {
        $wi_rollback_pages = wi_sanitize_created_post_ids( $created_registration_page_ids );
        $wi_rollback_pages[] = wi_created_post_id( $created_thank_you_page_id );
        wi_campaign_rollback_incomplete( $campaignID, wi_created_post_id( $getPostID ), $wi_rollback_pages );
        // The queue and the state belong to a campaign that no longer exists.
        if ( $wi_build_defer && function_exists( 'wi_build_discard' ) ) {
            wi_build_discard( $campaignID );
        }
        return 0;
    }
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
    // E-053: the imported campaign gets a public link identity of its own — never the one baked
    // into the template JSON it was built from.
    wi_campaign_mint_own_public_hash( $campaignID );
    // The queue for the remaining steps was already handed over right after the campaign row
    // (see the split-build block above); the background worker takes it from there.
    return $campaignID;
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
    // #AS-40414 (2026-11-23): `edit_posts` let a contributor write ANY campaign field of ANY
    // campaign, `ar_url` included, and with it redirect every lead of that webinar to his own
    // server. A campaign is the host's property, so only an administrator saves it.
    if ( !current_user_can( 'manage_options' ) ) {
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
    // #AS (2026-11-23): the autoresponder URL is where every lead of this webinar is posted.
    // A local, private or malformed address is refused before the first write, and the field is
    // handed back with the stored value, so the form does not show a URL that was never saved.
    $wi_form_ar_url = ( isset( $post_input['ar_url'] ) ? trim( (string) $post_input['ar_url'] ) : '' );
    if ( '' !== $wi_form_ar_url && !wi_ar_url_is_deliverable( $wi_form_ar_url ) ) {
        $wi_ar_url_message = __( 'The autoresponder URL must be a public web address. A local or private address cannot receive leads.', 'webinar-ignition' );
        // #AS-40414c (2026-11-23): the refusal is a FIELD error, not a page error. `wi_required_empty`
        // puts the sentence at the field and marks it, `wi_required_restore` puts the stored address
        // back in — without it the box kept the address that was never saved. The top notice that
        // alone carried this sentence sits over the status buttons on the Übersicht.
        wp_send_json_error( array(
            'message'             => $wi_ar_url_message,
            'wi_ar_url_invalid'   => true,
            'wi_required_empty'   => array(
                'ar_url' => $wi_ar_url_message,
            ),
            'wi_required_restore' => array(
                'ar_url' => ( is_object( $webinar_oold_data ) && isset( $webinar_oold_data->ar_url ) ? (string) $webinar_oold_data->ar_url : '' ),
            ),
        ) );
    }
    // WEBINAR-TITEL UND GASTGEBER (Tobias 2026-08-06): Der Halt sitzt hier, VOR dem ersten
    // Schreibvorgang dieser Funktion (100ms-Vorlagenkarte, verknuepfte Seite, Kampagnen-Zeile).
    // Ein Halt weiter unten haette die Haelfte davon schon geschrieben.
    //
    // Warum HTTP 200 mit success:false und nicht 4xx: webinarignition_saveIt() in
    // assets/webinarignition-admin-dashboard.js zeigt `data.data.message` nur im .done()-Zweig.
    // Ein 4xx landet in .fail(), und dann liest der Gastgeber "Could not save settings." ohne
    // den Grund. wp_send_json_error() ohne Statuscode antwortet mit 200.
    //
    // wi_required_campaign_identity_* stehen in inc/Functions/extra_functions.php — dieselbe
    // Datei, aus der diese Funktion weiter unten webinarignition_array_to_object() aufruft.
    // Deshalb ohne function_exists(): waere sie nicht geladen, wuerde dieser Save ohnehin schon
    // fatal enden, und ein stiller Guard wuerde die Pruefung nur vortaeuschen.
    $wi_identity_emptied = wi_required_campaign_identity_emptied( $post_input, $webinar_oold_data );
    if ( !empty( $wi_identity_emptied ) ) {
        // Was noch in der Datenbank steht, reist mit zurueck: das Speichern-Skript stellt Feld
        // UND Kopfzeile darauf zurueck, damit die Kampagne nicht an einer Stelle einen Namen
        // zeigt und an der anderen keinen. Eine Wahrheit.
        $wi_identity_restore = array();
        foreach ( array_keys( $wi_identity_emptied ) as $wi_identity_key ) {
            $wi_identity_restore[$wi_identity_key] = ( isset( $webinar_oold_data->{$wi_identity_key} ) ? (string) $webinar_oold_data->{$wi_identity_key} : '' );
        }
        wp_send_json_error( array(
            'message'             => wi_required_campaign_identity_message( $wi_identity_emptied ),
            'wi_required_empty'   => wi_required_campaign_identity_field_notes( $wi_identity_emptied ),
            'wi_required_restore' => $wi_identity_restore,
        ) );
    }
    // Live-schedule rule (Tobias 2026-11-07): a save never empties a live term, and it decides
    // that BEFORE the first write of this function (the 100ms/streaming options below are
    // written too). The whole form is written later on ($data = $post_input), so a field that
    // arrives empty overwrites what is stored: a save from another tab does not carry the term
    // at all, and a cleared date input is far more often a slip than an intent. An empty field
    // therefore keeps the stored value; only a campaign that has no term either is refused,
    // with the reason. The old guard sat inside a branch that only ran when a date arrived, so
    // it could never fire.
    $wi_form_live_date = ( isset( $post_input['webinar_date'] ) ? trim( (string) $post_input['webinar_date'] ) : '' );
    $wi_form_live_time = ( isset( $post_input['webinar_start_time'] ) ? trim( (string) $post_input['webinar_start_time'] ) : '' );
    if ( '' === $wi_form_live_time && !empty( $post_input['webinar_start_time_submit'] ) ) {
        $wi_form_live_time = trim( (string) $post_input['webinar_start_time_submit'] );
    }
    $wi_edit_is_auto = 'AUTO' === strtoupper( $wi_form_live_date ) || '' === $wi_form_live_date && function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_oold_data );
    $wi_stored_schedule = array(
        'webinar_date'       => ( is_object( $webinar_oold_data ) && isset( $webinar_oold_data->webinar_date ) ? (string) $webinar_oold_data->webinar_date : '' ),
        'webinar_start_time' => ( is_object( $webinar_oold_data ) && isset( $webinar_oold_data->webinar_start_time ) ? (string) $webinar_oold_data->webinar_start_time : '' ),
        'webinar_timezone'   => ( is_object( $webinar_oold_data ) && isset( $webinar_oold_data->webinar_timezone ) ? (string) $webinar_oold_data->webinar_timezone : '' ),
    );
    $wi_schedule_fill = array();
    $wi_schedule_will_gaps = array();
    // An explicit clear is a decision, not a slip (the dashboard sends wi_allow_clear when the
    // host confirmed deleting something). Then nothing is filled in, and the rule below refuses
    // the save with the reason instead of silently putting the old term back.
    $wi_schedule_allow_clear = !empty( $post_input['wi_allow_clear'] );
    if ( !$wi_edit_is_auto && !$wi_schedule_allow_clear ) {
        foreach ( array('webinar_date', 'webinar_start_time', 'webinar_timezone') as $wi_sched_key ) {
            $wi_incoming_value = ( isset( $post_input[$wi_sched_key] ) ? trim( (string) $post_input[$wi_sched_key] ) : '' );
            if ( '' === $wi_incoming_value ) {
                $wi_schedule_fill[$wi_sched_key] = $wi_stored_schedule[$wi_sched_key];
            }
        }
    }
    if ( !$wi_edit_is_auto ) {
        $wi_effective_date = ( isset( $wi_schedule_fill['webinar_date'] ) ? $wi_schedule_fill['webinar_date'] : $wi_form_live_date );
        $wi_effective_time = ( isset( $wi_schedule_fill['webinar_start_time'] ) ? $wi_schedule_fill['webinar_start_time'] : $wi_form_live_time );
        if ( class_exists( 'WiEventSchedule' ) ) {
            $wi_schedule_will_gaps = WiEventSchedule::live_event_gaps( $wi_effective_date, $wi_effective_time );
        }
        if ( !empty( $wi_schedule_will_gaps ) ) {
            // Nothing else is written: the campaign would end up live without a term, and the
            // registration page would show no date. HTTP 200 with success:false, because the
            // dashboard script shows data.data.message only in its .done() branch.
            //
            // wi_required_empty / wi_required_restore are the shape the save script already
            // understands (wiMarkRequiredEmptyFields): it puts the stored value back into the
            // field, frames it red and puts the cursor on it — so the host sees WHERE the term
            // is missing instead of reading a sentence and hunting for the field.
            $wi_schedule_flags = array();
            $wi_schedule_restore = array();
            foreach ( $wi_schedule_will_gaps as $wi_gap ) {
                $wi_field = ( 'date' === $wi_gap ? 'webinar_date' : 'webinar_start_time' );
                $wi_schedule_flags[$wi_field] = 'required';
                $wi_schedule_restore[$wi_field] = ( isset( $wi_stored_schedule[$wi_field] ) ? $wi_stored_schedule[$wi_field] : '' );
            }
            wp_send_json_error( array(
                'message'             => wi_create_live_schedule_message( $wi_schedule_will_gaps, 'save' ),
                'wi_schedule_missing' => $wi_schedule_will_gaps,
                'wi_schedule_kept'    => $wi_stored_schedule,
                'wi_required_empty'   => $wi_schedule_flags,
                'wi_required_restore' => $wi_schedule_restore,
            ) );
        }
    }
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
        $wi_posted_has_lang_embed = false;
        if ( isset( $post_input['wi_embed_language_streams'] ) && is_array( $post_input['wi_embed_language_streams'] ) ) {
            foreach ( $post_input['wi_embed_language_streams'] as $wi_lang_row ) {
                if ( !is_array( $wi_lang_row ) ) {
                    continue;
                }
                $wi_lang_embed = ( isset( $wi_lang_row['embed_code'] ) ? trim( (string) wp_unslash( $wi_lang_row['embed_code'] ) ) : '' );
                if ( '' !== $wi_lang_embed ) {
                    $wi_posted_has_lang_embed = true;
                    break;
                }
            }
        }
        $wi_old_mode = ( function_exists( 'wi_normalize_streaming_video_integration' ) ? wi_normalize_streaming_video_integration( $webinar_oold_data->video_integration ?? '' ) : trim( (string) ($webinar_oold_data->video_integration ?? '') ) );
        // Language-stream embeds count as an embed source (single textarea may be hidden when multilingual is on).
        if ( '100_ms_integration' === $wi_old_mode && '' === $wi_posted_embed && '' === $wi_posted_yt && !$wi_posted_has_lang_embed ) {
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
    $wi_100ms_max_rooms = ( function_exists( 'wi_100ms_max_language_rooms' ) ? wi_100ms_max_language_rooms() : 24 );
    foreach ( array_slice(
        $wi_100ms_posted_streams,
        0,
        $wi_100ms_max_rooms,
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
        $wi_posted_room_id = ( isset( $wi_stream_input['hms_room_id'] ) ? sanitize_text_field( wp_unslash( $wi_stream_input['hms_room_id'] ) ) : '' );
        $wi_room_id = ( '' !== $wi_posted_room_id ? $wi_posted_room_id : (( isset( $wi_existing_stream['hms_room_id'] ) ? sanitize_text_field( $wi_existing_stream['hms_room_id'] ) : '' )) );
        $wi_100ms_language_streams[] = array(
            'label'             => $wi_label,
            'language_code'     => $wi_lang,
            'hms_role'          => $wi_role,
            'hms_room_id'       => $wi_room_id,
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
    // A saved role that the selected 100ms template does not contain silently joined with a
    // viewer code (measured 04.11.2026: host/guest vs broadcaster/viewer-on-stage). Repair it
    // to the suggested template role and report the change after the reload.
    if ( '100_ms_integration' === $wi_video_integration && '' !== $hunderedms_template && function_exists( 'wi_100ms_resolve_join_roles_for_template' ) ) {
        $wi_100ms_template_details = ( function_exists( 'wi_100ms_get_effective_template_details_for_admin' ) ? wi_100ms_get_effective_template_details_for_admin( $webinar_oold_data, $hunderedms_template ) : (( function_exists( 'wi_100ms_get_cached_template_details' ) ? wi_100ms_get_cached_template_details( $hunderedms_template ) : null )) );
        $wi_100ms_role_resolution = wi_100ms_resolve_join_roles_for_template( $wi_100ms_template_details, $wi_100ms_admin_role, $wi_100ms_participant_role );
        if ( !empty( $wi_100ms_role_resolution['repaired'] ) ) {
            $wi_100ms_admin_role = (string) $wi_100ms_role_resolution['admin'];
            $wi_100ms_participant_role = (string) $wi_100ms_role_resolution['participant'];
            set_transient( 'wi_100ms_join_role_repaired_' . get_current_user_id() . '_' . absint( $webinar_iid ), $wi_100ms_role_resolution['repaired'], 5 * MINUTE_IN_SECONDS );
        }
    }
    $post_input['wi_100ms_admin_role'] = $wi_100ms_admin_role;
    $post_input['wi_100ms_participant_role'] = $wi_100ms_participant_role;
    $post_input['wi_100ms_multilingual_enabled'] = ( $wi_100ms_multilingual_enabled ? 'yes' : 'no' );
    $wi_save_video_type_toggle = ( isset( $post_input['webinar_video_type_toggle'] ) ? sanitize_text_field( wp_unslash( $post_input['webinar_video_type_toggle'] ) ) : 'iframe' );
    if ( !in_array( $wi_save_video_type_toggle, array('youtube', 'iframe'), true ) ) {
        $wi_save_video_type_toggle = 'iframe';
    }
    $wi_posted_video_type_toggle = $wi_save_video_type_toggle;
    // Persist language streams when Embedded (iframe) is the active sub-tab. YouTube-tab saves
    // still post hidden embed rows — do not let those rewrite iframe streams or force iframe mode.
    $wi_embed_fields_posted = isset( $post_input['wi_embed_language_streams'] ) && is_array( $post_input['wi_embed_language_streams'] );
    if ( 'iframe' === $wi_posted_video_type_toggle && $wi_embed_fields_posted && function_exists( 'wi_parse_embed_language_streams_from_post' ) ) {
        $wi_embed_parsed = wi_parse_embed_language_streams_from_post( $post_input );
        $post_input['wi_embed_multilingual_enabled'] = ( !empty( $wi_embed_parsed['enabled'] ) ? 'yes' : 'no' );
        $post_input['wi_embed_language_streams'] = ( !empty( $wi_embed_parsed['streams'] ) ? $wi_embed_parsed['streams'] : array() );
        if ( !empty( $wi_embed_parsed['streams'] ) ) {
            foreach ( $wi_embed_parsed['streams'] as $wi_embed_stream ) {
                if ( !empty( $wi_embed_stream['is_default'] ) && !empty( $wi_embed_stream['embed_code'] ) ) {
                    $post_input['webinar_live_video'] = $wi_embed_stream['embed_code'];
                    break;
                }
            }
            if ( empty( $post_input['webinar_live_video'] ) && !empty( $wi_embed_parsed['streams'][0]['embed_code'] ) ) {
                $post_input['webinar_live_video'] = $wi_embed_parsed['streams'][0]['embed_code'];
            }
        }
    } elseif ( is_object( $webinar_oold_data ) ) {
        $post_input['wi_embed_multilingual_enabled'] = ( !empty( $webinar_oold_data->wi_embed_multilingual_enabled ) && 'yes' === (string) $webinar_oold_data->wi_embed_multilingual_enabled ? 'yes' : 'no' );
        $post_input['wi_embed_language_streams'] = ( !empty( $webinar_oold_data->wi_embed_language_streams ) && is_array( $webinar_oold_data->wi_embed_language_streams ) ? $webinar_oold_data->wi_embed_language_streams : array() );
    } else {
        $post_input['wi_embed_multilingual_enabled'] = 'no';
        $post_input['wi_embed_language_streams'] = array();
    }
    // #A1214 P118: parallel YouTube room streams (separate from embed language streams).
    // Only rewrite when the YouTube sub-tab is active; Embedded-tab saves must not wipe rooms.
    $wi_yt_fields_posted = isset( $post_input['wi_youtube_streams'] ) && is_array( $post_input['wi_youtube_streams'] );
    if ( 'youtube' === $wi_posted_video_type_toggle && $wi_yt_fields_posted && function_exists( 'wi_parse_youtube_streams_from_post' ) ) {
        $wi_yt_parsed = wi_parse_youtube_streams_from_post( $post_input );
        $post_input['wi_youtube_multilingual_enabled'] = ( !empty( $wi_yt_parsed['enabled'] ) ? 'yes' : 'no' );
        $post_input['wi_youtube_streams'] = ( !empty( $wi_yt_parsed['streams'] ) ? $wi_yt_parsed['streams'] : array() );
        if ( !empty( $wi_yt_parsed['streams'] ) ) {
            $wi_yt_default_url = '';
            foreach ( $wi_yt_parsed['streams'] as $wi_yt_stream ) {
                if ( !empty( $wi_yt_stream['is_default'] ) && !empty( $wi_yt_stream['youtube_url'] ) ) {
                    $wi_yt_default_url = (string) $wi_yt_stream['youtube_url'];
                    break;
                }
            }
            if ( '' === $wi_yt_default_url && !empty( $wi_yt_parsed['streams'][0]['youtube_url'] ) ) {
                $wi_yt_default_url = (string) $wi_yt_parsed['streams'][0]['youtube_url'];
            }
            if ( '' !== $wi_yt_default_url ) {
                $post_input['webinar_youtube_url'] = $wi_yt_default_url;
            }
        }
    } elseif ( is_object( $webinar_oold_data ) ) {
        $post_input['wi_youtube_multilingual_enabled'] = ( !empty( $webinar_oold_data->wi_youtube_multilingual_enabled ) && 'yes' === (string) $webinar_oold_data->wi_youtube_multilingual_enabled ? 'yes' : 'no' );
        $post_input['wi_youtube_streams'] = ( !empty( $webinar_oold_data->wi_youtube_streams ) && is_array( $webinar_oold_data->wi_youtube_streams ) ? $webinar_oold_data->wi_youtube_streams : array() );
    } else {
        $post_input['wi_youtube_multilingual_enabled'] = 'no';
        $post_input['wi_youtube_streams'] = array();
    }
    $post_input['webinar_video_type_toggle'] = $wi_posted_video_type_toggle;
    $wi_save_video_type_toggle = $wi_posted_video_type_toggle;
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
    // 100ms app credentials (App Access Key + App Secret) for self-signed management tokens.
    // The secret is always stored encrypted; the plaintext option is removed so it never lingers.
    // Empty secret input is ignored so saving a form with an optional secret never wipes a stored one.
    if ( isset( $post_input['wi_100ms_app_access_key'] ) ) {
        update_option( 'wi_100ms_app_access_key', sanitize_text_field( wp_unslash( $post_input['wi_100ms_app_access_key'] ) ) );
    }
    if ( isset( $post_input['wi_100ms_app_secret'] ) && '' !== trim( (string) wp_unslash( $post_input['wi_100ms_app_secret'] ) ) ) {
        $wi_100ms_secret_in = trim( (string) wp_unslash( $post_input['wi_100ms_app_secret'] ) );
        if ( class_exists( 'WebinarignitionLicense' ) && method_exists( 'WebinarignitionLicense', 'webinarignition_encrypt_data' ) ) {
            update_option( 'wi_100ms_app_secret_enc', WebinarignitionLicense::webinarignition_encrypt_data( $wi_100ms_secret_in ) );
            delete_option( 'wi_100ms_app_secret' );
        }
    }
    // Daily lives on site-wide options (like the 100ms app credentials): one pair of values for every webinar.
    if ( function_exists( 'wi_daily_save_global_settings_from_input' ) ) {
        wi_daily_save_global_settings_from_input( $post_input );
    }
    if ( 'yes' === $wi_streaming_use_global ) {
        // An install-wide default may only move to Daily when Daily actually works: otherwise one
        // save without credentials would point every webinar that uses Global at an empty Daily
        // room (measured 17.09.2026 in review). The existing value stays untouched in that case.
        $wi_global_integration_writable = true;
        if ( 'daily_integration' === $wi_video_integration && function_exists( 'wi_daily_is_configured' ) && !wi_daily_is_configured() ) {
            $wi_global_integration_writable = false;
        }
        if ( $wi_global_integration_writable ) {
            update_option( 'wi_streaming_global_video_integration', $wi_video_integration, false );
        }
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
    // Prefer a self-signed token (from app credentials) for any room/API work on this save.
    $bearer_token = ( function_exists( 'wi_100ms_get_effective_management_token' ) ? wi_100ms_get_effective_management_token( $bearer_token ) : $bearer_token );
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
            $wi_100ms_language_streams[$wi_stream_index]['hms_room_id'] = '';
            $wi_100ms_language_streams[$wi_stream_index]['hms_attendee_code'] = '';
            $wi_100ms_language_streams[$wi_stream_index]['hms_admin_code'] = '';
        }
    }
    $wi_100ms_room_id_before_api = $room_id;
    $wi_100ms_admin_code_before_api = $admin_meeting_code;
    $wi_100ms_attendee_code_before_api = $attendee_meeting_code;
    $wi_save_100ms_room_created = false;
    $wi_100ms_rooms_created_count = 0;
    $wi_100ms_save_result_notice_set = false;
    $wi_100ms_needs_new_room = '' === $room_id || $hunderedms_template !== $hundered_saved_template || $wi_100ms_recreate_room;
    $wi_100ms_needs_codes_refresh = '' !== $room_id && ('' === $admin_meeting_code || '' === $attendee_meeting_code);
    $wi_100ms_save_token_failed = false;
    // P88: each language stream is its own 100ms room; detect streams still missing a room/code.
    $wi_100ms_streams_missing_room = false;
    if ( $wi_100ms_multilingual_enabled ) {
        foreach ( $wi_100ms_language_streams as $wi_language_stream ) {
            if ( empty( $wi_language_stream['hms_room_id'] ) || empty( $wi_language_stream['hms_attendee_code'] ) ) {
                $wi_100ms_streams_missing_room = true;
                break;
            }
        }
    }
    if ( '100_ms_integration' === $wi_video_integration && function_exists( 'wi_license_includes_100ms_admin_ui' ) && wi_license_includes_100ms_admin_ui() && '' !== $bearer_token && '' !== $hunderedms_template && '' !== $hundered_ms_template_subdomain ) {
        if ( $wi_100ms_multilingual_enabled && ($wi_100ms_needs_new_room || $wi_100ms_streams_missing_room) && function_exists( 'wi_100ms_create_room_with_codes_for_language' ) ) {
            // P88: create one 100ms room per language stream so each row is its own DE/EN stream.
            foreach ( $wi_100ms_language_streams as $wi_stream_index => $wi_language_stream ) {
                $wi_stream_room_id = ( isset( $wi_language_stream['hms_room_id'] ) ? trim( (string) $wi_language_stream['hms_room_id'] ) : '' );
                $wi_stream_needs_room = $wi_100ms_needs_new_room || '' === $wi_stream_room_id || empty( $wi_language_stream['hms_attendee_code'] );
                if ( !$wi_stream_needs_room ) {
                    continue;
                }
                $wi_stream_role_key = ( isset( $wi_language_stream['hms_role'] ) ? $wi_normalize_100ms_role( $wi_language_stream['hms_role'] ) : '' );
                $wi_stream_slug = ( isset( $wi_language_stream['language_code'] ) && '' !== (string) $wi_language_stream['language_code'] ? (string) $wi_language_stream['language_code'] : $wi_stream_role_key );
                $wi_stream_room = wi_100ms_create_room_with_codes_for_language(
                    $bearer_token,
                    $hunderedms_template,
                    $webinar_iid,
                    $wi_stream_slug
                );
                if ( !empty( $wi_stream_room['token_failed'] ) ) {
                    $wi_100ms_save_token_failed = true;
                }
                if ( '' === $wi_stream_room['room_id'] ) {
                    continue;
                }
                // Each language room uses host/guest (or template defaults). Prefer stream role for attendee when that role exists in this room.
                $wi_stream_codes = ( function_exists( 'wi_100ms_pick_meeting_codes_from_map' ) ? wi_100ms_pick_meeting_codes_from_map( $wi_stream_room['role_codes'], $wi_100ms_admin_role, $wi_100ms_participant_role ) : array(
                    'admin'       => '',
                    'participant' => '',
                ) );
                if ( '' !== $wi_stream_role_key && !empty( $wi_stream_room['role_codes'][$wi_stream_role_key] ) ) {
                    $wi_stream_codes['participant'] = (string) $wi_stream_room['role_codes'][$wi_stream_role_key];
                }
                $wi_100ms_language_streams[$wi_stream_index]['hms_room_id'] = $wi_stream_room['room_id'];
                $wi_100ms_language_streams[$wi_stream_index]['hms_attendee_code'] = sanitize_text_field( (string) $wi_stream_codes['participant'] );
                $wi_100ms_language_streams[$wi_stream_index]['hms_admin_code'] = sanitize_text_field( (string) $wi_stream_codes['admin'] );
                $wi_save_100ms_room_created = true;
                $wi_100ms_rooms_created_count++;
            }
            // Primary room id / codes mirror the default language stream for backward compatibility.
            $wi_100ms_default_stream = null;
            foreach ( $wi_100ms_language_streams as $wi_language_stream ) {
                if ( !empty( $wi_language_stream['is_default'] ) ) {
                    $wi_100ms_default_stream = $wi_language_stream;
                    break;
                }
            }
            if ( null === $wi_100ms_default_stream && !empty( $wi_100ms_language_streams ) ) {
                $wi_100ms_default_stream = $wi_100ms_language_streams[0];
            }
            if ( is_array( $wi_100ms_default_stream ) && !empty( $wi_100ms_default_stream['hms_room_id'] ) ) {
                $room_id = (string) $wi_100ms_default_stream['hms_room_id'];
                if ( !empty( $wi_100ms_default_stream['hms_admin_code'] ) ) {
                    $admin_meeting_code = (string) $wi_100ms_default_stream['hms_admin_code'];
                }
                if ( !empty( $wi_100ms_default_stream['hms_attendee_code'] ) ) {
                    $attendee_meeting_code = (string) $wi_100ms_default_stream['hms_attendee_code'];
                }
            }
        } elseif ( $wi_100ms_needs_new_room ) {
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
                error_log( 'WebinarIgnition: 100ms room request failed: ' . $response_room->get_error_message() );
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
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
                $wi_100ms_rooms_created_count++;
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
    // Legacy single-room role→code fill: only for streams that still share the primary room (no per-language room_id yet).
    $wi_100ms_language_codes_missing = false;
    foreach ( $wi_100ms_language_streams as $wi_language_stream ) {
        if ( empty( $wi_language_stream['hms_attendee_code'] ) && empty( $wi_language_stream['hms_room_id'] ) ) {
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
            // Do not overwrite dedicated per-language rooms with the primary room's role map.
            if ( !empty( $wi_language_stream['hms_room_id'] ) ) {
                continue;
            }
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
    // Daily room: created on save when the two global values are set, so a new webinar is live-ready
    // without a second click. The fields are assigned onto $object next to the 100ms join fields.
    $wi_daily_room_name = ( is_object( $webinar_oold_data ) && !empty( $webinar_oold_data->wi_daily_room_name ) ? sanitize_key( (string) $webinar_oold_data->wi_daily_room_name ) : '' );
    $wi_daily_room_url = ( is_object( $webinar_oold_data ) && !empty( $webinar_oold_data->wi_daily_room_url ) ? esc_url_raw( (string) $webinar_oold_data->wi_daily_room_url ) : '' );
    $wi_daily_created_at = ( is_object( $webinar_oold_data ) && !empty( $webinar_oold_data->wi_daily_room_created_at ) ? (int) $webinar_oold_data->wi_daily_room_created_at : 0 );
    if ( 'daily_integration' === $wi_video_integration && function_exists( 'wi_daily_ensure_room' ) && function_exists( 'wi_license_includes_daily_admin_ui' ) && wi_license_includes_daily_admin_ui() && $webinar_iid > 0 ) {
        $wi_daily_probe = new stdClass();
        $wi_daily_probe->id = (int) $webinar_iid;
        $wi_daily_probe->wi_daily_room_name = $wi_daily_room_name;
        $wi_daily_probe->wi_daily_room_url = $wi_daily_room_url;
        $wi_daily_probe->wi_daily_room_created_at = $wi_daily_created_at;
        if ( wi_daily_ensure_room( $wi_daily_probe, true ) ) {
            $wi_daily_room_name = (string) $wi_daily_probe->wi_daily_room_name;
            $wi_daily_room_url = (string) $wi_daily_probe->wi_daily_room_url;
            $wi_daily_created_at = (int) $wi_daily_probe->wi_daily_room_created_at;
        }
    }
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
    $live_date = ( isset( $post_input['webinar_date'] ) ? sanitize_text_field( $post_input['webinar_date'] ) : '' );
    // Live-schedule rule, applying half (decided at the top of this function): an empty date or
    // time keeps what is stored, in both the visible and the _submit field, so the coalescing
    // below and the write at the end see the same truth. The timezone has no _submit field, so
    // only the two that do get one — a made-up key would travel into the campaign as junk.
    foreach ( $wi_schedule_fill as $wi_sched_key => $wi_sched_value ) {
        $post_input[$wi_sched_key] = $wi_sched_value;
        if ( in_array( $wi_sched_key, array('webinar_date', 'webinar_start_time'), true ) ) {
            $post_input[$wi_sched_key . '_submit'] = $wi_sched_value;
        }
    }
    if ( !empty( $wi_schedule_fill ) ) {
        $live_date = ( isset( $post_input['webinar_date'] ) ? sanitize_text_field( $post_input['webinar_date'] ) : $live_date );
    }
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
    // Handle registration page selection from tab1 (multi-select array).
    // Empty / missing array must not wipe AJAX panel attachments (multiselect removed from Tab1).
    if ( isset( $data['custom_registration_page'] ) && is_array( $data['custom_registration_page'] ) ) {
        $selected_pages = array_map( 'intval', array_filter( $data['custom_registration_page'] ) );
        if ( !empty( $selected_pages ) ) {
            $data['custom_registration_page'] = array_unique( $selected_pages );
            unset($data['custom_registration_page_selected']);
        } else {
            unset($data['custom_registration_page']);
        }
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
    // Short mobile registration-button label (Tobias 2026-09-14): one plain word, never HTML.
    // The generic stripslashes loop above already ran, so this is the final normalization.
    if ( isset( $data['lp_optin_btn_short'] ) ) {
        $data['lp_optin_btn_short'] = trim( sanitize_text_field( (string) $data['lp_optin_btn_short'] ) );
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
    // The envelope of the submit itself is not campaign data. editApp.php ships three hidden
    // inputs — `security` (the one-shot nonce), `action` (the AJAX route) and `id` — and the
    // first two ended up stored inside the campaign on every save. Measured on staging
    // 2026-08-12: 157 of 209 campaigns already carry them, so this is the normal state, not an
    // edge case. Nothing reads them back; the nonce is long spent and belonged to the logged-in
    // admin anyway. `id` stays — it is a real campaign field (present on all 209, including the
    // ones that were never saved through this form).
    // Dropped here rather than inside webinarignition_array_to_object(), because that helper is
    // shared with import, clone and the AI publish path, where a filter would be a wider change
    // than this defect asks for. Existing campaigns are not rewritten — they clean themselves
    // up on their next save.
    // `wi_form_fields`, `wi_form_checkboxes` and `wi_allow_clear` join that envelope: they tell
    // this save what the form had on screen (see the merge below) and are not campaign data.
    // `lp_animation_json` joins them too (Tobias 2026-11-26): the animation editor posts
    // its whole state as ONE hidden field. Without this the merge below would store that raw
    // string as a campaign field and every save from that tab invented a stored state.
    foreach ( array(
        'security',
        'action',
        'wi_form_fields',
        'wi_form_checkboxes',
        'wi_allow_clear',
        'wi_animation_edited',
        'lp_animation_json'
    ) as $wi_envelope_key ) {
        unset($data[$wi_envelope_key]);
    }
    // Convert Array To Object
    $object = webinarignition_array_to_object( $data );
    // A save merges into the stored campaign instead of replacing it. Whatever the form did not
    // render keeps its stored value — a save from the Übersicht can no longer empty a field the
    // host could not even see. What the form DID render still wins, including a deliberate clear.
    //
    // Measured 2026-08-27 on webinar.campfiremarketing.de, campaign 22: all six mail templates
    // (subject, body, heading, preview) were gone while the seven neighbouring campaigns were
    // untouched, so it was one single write. The keys were PRESENT with empty values, which is
    // exactly what the three `! isset()` rescue lists below cannot see. They stay in place as a
    // second net for callers that send no scope; with a scope they never have to fire.
    $wi_form_scope = ( function_exists( 'wi_campaign_declared_form_scope' ) ? wi_campaign_declared_form_scope( ( isset( $post_input['wi_form_fields'] ) ? $post_input['wi_form_fields'] : '' ) ) : array() );
    $wi_form_checkboxes = ( function_exists( 'wi_campaign_declared_form_scope' ) ? wi_campaign_declared_form_scope( ( isset( $post_input['wi_form_checkboxes'] ) ? $post_input['wi_form_checkboxes'] : '' ) ) : array() );
    $wi_allow_clear = !empty( $post_input['wi_allow_clear'] );
    $wi_kept_content = array();
    if ( function_exists( 'wi_campaign_merge_form_save' ) ) {
        $wi_merge = wi_campaign_merge_form_save(
            $object,
            $webinar_oold_data,
            $wi_form_scope,
            $wi_form_checkboxes,
            $wi_allow_clear
        );
        $object = $wi_merge['object'];
        $wi_kept_content = $wi_merge['kept'];
    }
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
            'ar_server_consecutive_fails',
            // The Registration tab hides this input once every linked page carries the privacy
            // paragraph, so the form stops posting it. Without this line one save from any tab
            // would delete the host's own wording from the campaign.
            'lp_optin_spam',
            // The Registration tab drops the whole host block on AI (Gutenberg) campaigns, so the
            // form never posts this URL there. Without this line one save from any tab would
            // delete the host's own photo from the campaign.
            'lp_host_image',
            // Same hidden block, same loss: this is the host's own introduction text, written by
            // hand. Keeping only the photo would leave a half-healed box — picture stays, words
            // gone — which is harder to understand than the old behaviour.
            'lp_host_info',
            // Third field of that same box (show/hide). Losing it renders identically today
            // (host-info.php treats a missing key as "show"), but the three fields belong to one
            // box: whoever sets "hide" later should not run into a silent exception.
            'lp_webinar_host_block',
            // #J6 (Tobias B, 2026-08-30): the Registration tab hides whole areas on AI (Gutenberg)
            // campaigns, so these four fields are never posted and a save from any tab wipes them
            // silently. lp_metashare_title is read as the Modern Room page title, lp_metashare_desc
            // as the share preview — losing them is a real regression, not a cosmetic one.
            'lp_banner_bg_style',
            'lp_metashare_title',
            'lp_metashare_desc',
            'lp_main_headline',
        );
        foreach ( $wi_a256_preserve_keys as $wi_a256_pk ) {
            if ( !isset( $object->{$wi_a256_pk} ) && isset( $webinar_oold_data->{$wi_a256_pk} ) ) {
                $object->{$wi_a256_pk} = $webinar_oold_data->{$wi_a256_pk};
            }
        }
    }
    // Preserve email notification content (subject + body for slots 1–5 and signup)
    // that the form does not carry when saving from any tab other than Tab8 (E-Mails).
    // Without this, a save from the Übersicht tab wipes every notification template.
    if ( is_object( $webinar_oold_data ) ) {
        for ($wi_slot = 1; $wi_slot <= 5; $wi_slot++) {
            $wi_sbj_key = "email_notiff_sbj_{$wi_slot}";
            $wi_bdy_key = "email_notiff_body_{$wi_slot}";
            if ( !isset( $object->{$wi_sbj_key} ) && isset( $webinar_oold_data->{$wi_sbj_key} ) ) {
                $object->{$wi_sbj_key} = $webinar_oold_data->{$wi_sbj_key};
            }
            if ( !isset( $object->{$wi_bdy_key} ) && isset( $webinar_oold_data->{$wi_bdy_key} ) ) {
                $object->{$wi_bdy_key} = $webinar_oold_data->{$wi_bdy_key};
            }
        }
        $wi_signup_sbj = 'email_signup_sbj';
        if ( !isset( $object->{$wi_signup_sbj} ) && isset( $webinar_oold_data->{$wi_signup_sbj} ) ) {
            $object->{$wi_signup_sbj} = $webinar_oold_data->{$wi_signup_sbj};
        }
        $wi_signup_body = 'email_signup_body';
        if ( !isset( $object->{$wi_signup_body} ) && isset( $webinar_oold_data->{$wi_signup_body} ) ) {
            $object->{$wi_signup_body} = $webinar_oold_data->{$wi_signup_body};
        }
    }
    // campaign_type is deliberately kept out of the A256 list above: that list is about
    // "AJAX-only fields the form does not carry". This one is different — it is the stored
    // HC/GB verdict, and no input in editApp ever posts it. Dropping it makes
    // wi_classify_campaign_type_from_data() guess again from heuristics, and the guess is not
    // as good as the stored value. Measured on staging 2026-08-12: campaigns 13 and 24 are
    // stored as gb but guessed as hc, and wi_get_campaign_type() then persists that flip
    // (stored gb + classified hc is one of its overwrite branches). HC vs GB decides which
    // registration page a participant sees, so a save from any tab must not change it.
    if ( is_object( $webinar_oold_data ) && !isset( $object->campaign_type ) && isset( $webinar_oold_data->campaign_type ) ) {
        $object->campaign_type = $webinar_oold_data->campaign_type;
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
    // #A1UTM (auto-add): when the campaign actively uses HTML-code lead transfer (AR-URL set,
    // iframe field rendering active — i.e. not server mode — and a field order already configured)
    // and `ar_utm` is missing from ar_fields_order, add it once so the combined UTM hidden field
    // rides along on the next registration. Idempotent — only when it is absent. Prefill the
    // host-facing field name to "utm" when it is empty.
    $wi_ar_lead_mode = ( isset( $object->lead_transfer_mode ) ? (string) $object->lead_transfer_mode : '' );
    if ( !empty( $object->ar_url ) && 'server' !== $wi_ar_lead_mode ) {
        $wi_ar_order = ( isset( $object->ar_fields_order ) ? $object->ar_fields_order : array() );
        if ( is_string( $wi_ar_order ) ) {
            $wi_ar_order_maybe = maybe_unserialize( $wi_ar_order );
            $wi_ar_order = ( is_array( $wi_ar_order_maybe ) ? $wi_ar_order_maybe : array() );
        }
        if ( !is_array( $wi_ar_order ) ) {
            $wi_ar_order = array();
        }
        $wi_ar_order = array_values( array_filter( array_map( 'strval', $wi_ar_order ) ) );
        if ( !empty( $wi_ar_order ) ) {
            if ( !in_array( 'ar_utm', $wi_ar_order, true ) ) {
                $wi_ar_order[] = 'ar_utm';
                $object->ar_fields_order = $wi_ar_order;
            }
            if ( empty( $object->ar_utm ) ) {
                $object->ar_utm = 'utm';
            }
        }
    }
    if ( false !== strpos( (string) $object->webinar_date, '-' ) ) {
        $fullDate = explode( '-', (string) $object->webinar_date );
    } else {
        $fullDate = explode( '/', (string) $object->webinar_date );
    }
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $id );
    // A066: Compare canonical UTC instants instead of strtotime(build_time()) which lacks explicit TZ context
    // and can misfire on Berlin-TZ servers at DST boundaries or with 12h/24h format mix.
    $wi_gmt_old = ( !empty( $webinar_data->webinar_event_start_gmt ) ? $webinar_data->webinar_event_start_gmt : '' );
    if ( empty( $wi_gmt_old ) && !empty( $webinar_data->webinar_date ) && !empty( $webinar_data->webinar_start_time ) && class_exists( 'WiEventSchedule' ) ) {
        // Legacy record without pre-computed GMT — derive it now for comparison.
        $wi_old_tz = ( !empty( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : 'UTC' );
        $wi_old_ev = WiEventSchedule::prepare_live_event(
            $webinar_data->webinar_date,
            $webinar_data->webinar_start_time,
            $wi_old_tz,
            0
        );
        $wi_gmt_old = ( is_array( $wi_old_ev ) ? (string) $wi_old_ev['webinar_event_start_gmt'] : '' );
    }
    $wi_gmt_new = '';
    if ( class_exists( 'WiEventSchedule' ) && !empty( $object->webinar_date ) && !empty( $object->webinar_start_time ) ) {
        $wi_new_ev = WiEventSchedule::prepare_live_event(
            $object->webinar_date,
            $object->webinar_start_time,
            $object->webinar_timezone,
            0
        );
        $wi_gmt_new = ( is_array( $wi_new_ev ) ? (string) $wi_new_ev['webinar_event_start_gmt'] : '' );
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
            if ( is_array( $wi_event_upd ) ) {
                $object->webinar_event_start_gmt = $wi_event_upd['webinar_event_start_gmt'];
                $object->webinar_timezone = $wi_event_upd['webinar_timezone'];
                if ( !empty( $wi_event_upd['notification_times']['live'] ) ) {
                    $object->email_twilio_date = $wi_event_upd['notification_times']['live']['date'];
                    $object->email_twilio_time = $wi_event_upd['notification_times']['hourbefore']['time'];
                }
            }
        }
        if ( function_exists( 'wi_mail_notif_on_event_schedule_sync' ) ) {
            $object = wi_mail_notif_on_event_schedule_sync( $object, $webinar_data );
        }
        // Master-Switch is changed only via the webinarignition_update_admin_webinar_status AJAX;
        // a normal Save preserves webinar_switch from the value assigned at line ~2492.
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
        if ( is_array( $wi_event_ensure ) ) {
            $object->webinar_event_start_gmt = $wi_event_ensure['webinar_event_start_gmt'];
            $object->webinar_timezone = $wi_event_ensure['webinar_timezone'];
        }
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
    $wi_replay_requeue_slots = array();
    // Tobias 2026-09-12: after a live webinar the room first shows the closed/end page. The
    // moment a replay recording is added, the room returns to replay and the after-live mails
    // are re-queued, so the one room link works for everyone who opens the replay mail.
    if ( function_exists( 'wi_mail_notif_campaign_has_replay_video' ) && wi_mail_notif_campaign_has_replay_video( $object ) && !wi_mail_notif_campaign_has_replay_video( $webinar_data ) && isset( $object->webinar_switch ) && 'closed' === (string) $object->webinar_switch && !(function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $object )) && function_exists( 'wi_auto_close_live_end_unix' ) && wi_auto_close_live_end_unix( $object ) > 0 && time() >= wi_auto_close_live_end_unix( $object ) ) {
        $object->webinar_switch = 'replay';
        for ($wi_rp_num = 1; $wi_rp_num <= 5; $wi_rp_num++) {
            $wi_rp_dir = ( isset( $object->{"email_notiff_offset_dir_{$wi_rp_num}"} ) ? (string) $object->{"email_notiff_offset_dir_{$wi_rp_num}"} : '' );
            if ( 'after' !== $wi_rp_dir ) {
                continue;
            }
            if ( function_exists( 'wi_mail_notif_slot_body_uses_room_link' ) && wi_mail_notif_slot_body_uses_room_link( $object, $wi_rp_num ) ) {
                $object->{"email_notiff_{$wi_rp_num}"} = 'on';
                if ( function_exists( 'wi_mail_notif_requeue_for_resend' ) ) {
                    $object = wi_mail_notif_requeue_for_resend( $object, $wi_rp_num );
                }
                $wi_replay_requeue_slots[] = (int) $wi_rp_num;
            }
        }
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
    if ( '' !== $wi_daily_room_name ) {
        $object->wi_daily_room_name = $wi_daily_room_name;
    }
    if ( '' !== $wi_daily_room_url ) {
        $object->wi_daily_room_url = $wi_daily_room_url;
    }
    if ( $wi_daily_created_at > 0 ) {
        $object->wi_daily_room_created_at = $wi_daily_created_at;
    }
    if ( '100_ms_integration' === $wi_video_integration && function_exists( 'wi_100ms_update_template_join_registry' ) && function_exists( 'wi_100ms_live_join_ready' ) && wi_100ms_live_join_ready( $object ) ) {
        wi_100ms_update_template_join_registry( $hunderedms_template, $object, (int) $webinar_iid );
    }
    if ( $wi_100ms_room_id_before_api !== $room_id && function_exists( 'wi_100ms_remove_campaign_from_room_share_index' ) ) {
        wi_100ms_remove_campaign_from_room_share_index( (int) $webinar_iid, $wi_100ms_room_id_before_api );
    }
    // P91 #A1071: deliver 100ms save notices via the save-JSON hydrate path (below) so the tab
    // updates in place. Only fall back to transients when this save also forces a page reload
    // (dedicate-shared), which is the one case the JSON notices would not be rendered on.
    $wi_100ms_save_missing_labels = array();
    if ( '100_ms_integration' === $wi_video_integration && $wi_100ms_multilingual_enabled ) {
        foreach ( $wi_100ms_language_streams as $wi_result_stream ) {
            if ( empty( $wi_result_stream['label'] ) && empty( $wi_result_stream['hms_role'] ) ) {
                continue;
            }
            if ( empty( $wi_result_stream['hms_room_id'] ) || empty( $wi_result_stream['hms_attendee_code'] ) ) {
                $wi_result_label = ( !empty( $wi_result_stream['label'] ) ? (string) $wi_result_stream['label'] : (string) $wi_result_stream['hms_role'] );
                if ( '' !== $wi_result_label ) {
                    $wi_100ms_save_missing_labels[] = $wi_result_label;
                }
            }
        }
    }
    if ( '100_ms_integration' === $wi_video_integration && ($wi_100ms_rooms_created_count > 0 || !empty( $wi_100ms_save_missing_labels )) ) {
        $wi_100ms_save_result_notice_set = true;
    }
    if ( !empty( $wi_100ms_dedicate_shared_room ) ) {
        if ( $wi_100ms_save_token_failed ) {
            set_transient( 'wi_100ms_save_token_failed_' . get_current_user_id() . '_' . (int) $webinar_iid, 1, 5 * MINUTE_IN_SECONDS );
        }
        if ( $wi_100ms_save_result_notice_set ) {
            set_transient( 'wi_100ms_save_result_' . get_current_user_id() . '_' . (int) $webinar_iid, array(
                'created' => (int) $wi_100ms_rooms_created_count,
                'missing' => array_values( $wi_100ms_save_missing_labels ),
            ), 5 * MINUTE_IN_SECONDS );
        }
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
    if ( '100_ms_integration' === $wi_video_integration ) {
        $object->wi_embed_multilingual_enabled = 'no';
        $object->wi_embed_language_streams = array();
    } elseif ( 'youtube' === $wi_object_video_type && empty( $post_input['wi_embed_language_streams'] ) ) {
        $object->wi_embed_multilingual_enabled = 'no';
        $object->wi_embed_language_streams = array();
    } else {
        $object->wi_embed_multilingual_enabled = ( isset( $post_input['wi_embed_multilingual_enabled'] ) && 'yes' === (string) $post_input['wi_embed_multilingual_enabled'] ? 'yes' : 'no' );
        // Persist filled language streams independently of the switcher checkbox.
        $object->wi_embed_language_streams = ( !empty( $post_input['wi_embed_language_streams'] ) && is_array( $post_input['wi_embed_language_streams'] ) ? $post_input['wi_embed_language_streams'] : array() );
    }
    // #A1214 P118: persist YouTube room streams (parallel to embed language streams).
    if ( '100_ms_integration' === $wi_video_integration ) {
        $object->wi_youtube_multilingual_enabled = 'no';
        $object->wi_youtube_streams = array();
    } else {
        $object->wi_youtube_multilingual_enabled = ( isset( $post_input['wi_youtube_multilingual_enabled'] ) && 'yes' === (string) $post_input['wi_youtube_multilingual_enabled'] ? 'yes' : 'no' );
        if ( isset( $post_input['wi_youtube_streams'] ) && is_array( $post_input['wi_youtube_streams'] ) ) {
            $object->wi_youtube_streams = $post_input['wi_youtube_streams'];
        } elseif ( is_object( $old_webinar_data ) && !empty( $old_webinar_data->wi_youtube_streams ) && is_array( $old_webinar_data->wi_youtube_streams ) ) {
            $object->wi_youtube_streams = $old_webinar_data->wi_youtube_streams;
            $object->wi_youtube_multilingual_enabled = ( !empty( $old_webinar_data->wi_youtube_multilingual_enabled ) && 'yes' === (string) $old_webinar_data->wi_youtube_multilingual_enabled ? 'yes' : 'no' );
        } else {
            $object->wi_youtube_streams = array();
        }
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
    // Funnel purchase thank-you page (sale completed) — tracked without a manual pixel.
    if ( isset( $_POST['purchase_thankyou_page'] ) ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $object->purchase_thankyou_page = (string) absint( wp_unslash( $_POST['purchase_thankyou_page'] ) );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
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
        // Eine unmoegliche manuelle Zeit wird nicht gespeichert (Tobias 2026-11-14): Slot 4
        // stand auf 12:00, waehrend die Mail "eine Stunde nach dem Webinar" heisst. Der Slot
        // faellt auf seinen Offset zurueck, der Host bekommt den Grund.
        if ( !webinarignition_is_auto( $object ) && function_exists( 'wi_mail_notif_reject_impossible_manual_slots' ) ) {
            list( $object, $wi_bad_slot_times ) = wi_mail_notif_reject_impossible_manual_slots( $object );
            if ( !empty( $wi_bad_slot_times ) && function_exists( 'wi_mail_notif_notice_impossible_slots' ) ) {
                wi_mail_notif_notice_impossible_slots( $object, $wi_bad_slot_times );
            }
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
    // Registration Active/Default live in the AJAX panel. Only re-sync from POST when the
    // active[] checkbox array is present (legacy forms). Orphan default radio values must not
    // rewrite custom_registration_page after the multiselect was removed from Tab1.
    if ( function_exists( 'wi_sync_registration_templates_selection' ) ) {
        $wi_reg_active_save = array();
        if ( isset( $_POST['wi_registration_templates_active'] ) && is_array( $_POST['wi_registration_templates_active'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $wi_reg_active_save = array_map( 'absint', wp_unslash( $_POST['wi_registration_templates_active'] ) );
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
        }
        if ( !empty( $wi_reg_active_save ) ) {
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
            $object = wi_sync_registration_templates_selection(
                (int) $id,
                $wi_reg_active_save,
                $wi_reg_default_save,
                $object
            );
        }
    }
    // #A1428: the panel radio is the host's visible choice, but the sync above only runs when the
    // active[] array is posted — every other save path left default_registration_page empty, which is
    // the field the participant-side resolver reads. Mirror the posted pick so no new case appears.
    // Read from $_POST, not from $object: an unchecked radio group is simply not submitted, so a save
    // that carries no pick must never rewrite an existing default.
    if ( is_object( $object ) && isset( $_POST['wi_registration_template_default'] ) ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $wi_reg_default_pick = absint( wp_unslash( $_POST['wi_registration_template_default'] ) );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( $wi_reg_default_pick > 0 && 'page' === get_post_type( $wi_reg_default_pick ) ) {
            $object->default_registration_page = (string) $wi_reg_default_pick;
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
    // Normalize webinar_status from checkbox boolean to canonical published/draft.
    if ( isset( $object->webinar_status ) ) {
        $wi_raw = $object->webinar_status;
        if ( 'true' === $wi_raw || '1' === $wi_raw || 'published' === $wi_raw ) {
            $object->webinar_status = 'published';
        } else {
            $object->webinar_status = 'draft';
        }
    }
    // #Import-Handover (Tobias 2026-10-29): a campaign that was imported into another one does not
    // publish again by accident. Measured: the host kept working in the old campaign (10) for weeks
    // although participants and links already lived in the new one (77). Publishing now needs the
    // explicit "Publish anyway" tick from the same save; without it the campaign stays draft and the
    // answer names the successor. One gate for every save path (this is the only writer of
    // webinar_status), so the dashboard and the agent can never disagree.
    if ( is_object( $object ) && isset( $object->webinar_status ) && 'published' === $object->webinar_status && function_exists( 'wi_campaign_may_publish' ) ) {
        $wi_publish_gate = wi_campaign_may_publish( (int) $id, !empty( $_POST['wi_confirm_republish'] ) );
        if ( empty( $wi_publish_gate['ok'] ) ) {
            $object->webinar_status = 'draft';
            update_option( 'webinarignition_campaign_' . $id, $object );
            wp_send_json_error( array(
                'message' => $wi_publish_gate['message'],
            ) );
        }
    }
    // Free language limit: block publishing in a non-active language.
    if ( function_exists( 'wi_free_language_can_publish' ) && 'published' === $object->webinar_status ) {
        $wi_lang = ( isset( $object->webinar_lang ) ? (string) $object->webinar_lang : 'en_US' );
        $wi_can = wi_free_language_can_publish( (int) $id, $wi_lang );
        if ( !$wi_can['can'] ) {
            $object->webinar_status = 'draft';
            update_option( 'webinarignition_campaign_' . $id, $object );
            wp_send_json_error( array(
                'message' => $wi_can['message'],
            ) );
        }
    }
    // A campaign saved as "published" is no longer a free-tier paused campaign: clear the pause
    // flag before the write, so a manually re-published webinar stops showing as "Paused" in the
    // dashboard / list. Only when the save really ends up published — the free-language guard
    // above may have forced it back to draft, and that case must keep the flag.
    if ( is_object( $object ) && isset( $object->webinar_status ) && 'published' === $object->webinar_status ) {
        unset($object->wi_webinar_paused);
    }
    // Update Option Field:
    update_option( 'webinarignition_campaign_' . $id, $object );
    // Registration animation editor (Tobias 2026-11-26): the panel posts ONE hidden JSON field.
    // When it is absent nothing is invented and no page is rewritten. When it is present the
    // state is normalized, stored as `lp_animation_json` and written onto the campaign's page(s).
    if ( function_exists( 'wi_animation_maybe_save_from_request' ) ) {
        wi_animation_maybe_save_from_request( (int) $id, $object );
    }
    if ( !empty( $wi_replay_requeue_slots ) ) {
        foreach ( $wi_replay_requeue_slots as $wi_rq_num ) {
            if ( function_exists( 'wi_mail_notif_requeue_for_resend' ) ) {
                $object = wi_mail_notif_requeue_for_resend( $object, (int) $wi_rq_num );
            }
        }
        // Persist the queued status (apply_impossible_skips had set it to failed before the write).
        update_option( 'webinarignition_campaign_' . $id, $object );
        if ( function_exists( 'webinarignition_queue_live_notif_as' ) ) {
            foreach ( $wi_replay_requeue_slots as $wi_rq_num ) {
                webinarignition_queue_live_notif_as( absint( $id ), (int) $wi_rq_num, $object );
            }
        }
    }
    if ( function_exists( 'wi_campaign_touch_admin_saved_at' ) ) {
        wi_campaign_touch_admin_saved_at( (int) $id );
    }
    // E-053: campaigns created before this existed have no public identity of their own. Saving
    // the webinar once gives them one. Idempotent — a campaign that already owns a hash keeps it,
    // so a public registration link that is already out in the world never changes here.
    wi_campaign_mint_own_public_hash( (int) $id );
    // #ATT30-AUTO: on fingerprint change (new date/time) reset attendance silently, no emails.
    // Admin may use webhooks for email — never force-duplicate sends.
    if ( function_exists( 'wi_mail_live_schedule_fingerprint' ) && is_object( $object ) && is_object( $old_webinar_data ) && (string) wi_mail_live_schedule_fingerprint( $object ) !== (string) wi_mail_live_schedule_fingerprint( $old_webinar_data ) ) {
        global $wpdb;
        $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}webinarignition_leads SET event='No', lead_status=NULL WHERE app_id=%d", (int) $id ) );
        wp_cache_flush();
    }
    // 4.11.18: Optional re-notification on same save (legacy notify-yes sets wi_wants_renotify).
    if ( !empty( $_POST['wi_wants_renotify'] ) && function_exists( 'wi_mail_notif_on_event_renotification' ) && !webinarignition_is_auto( $object ) ) {
        wi_mail_notif_on_event_renotification( (int) $id );
    }
    // Funnel "since last move": open a fresh window when this save changed the live schedule
    // fingerprint (renotify path opens its own window). Idempotent + never zeroes wi_funnel_daily.
    if ( function_exists( 'wi_funnel_open_show_window' ) && function_exists( 'wi_mail_live_schedule_fingerprint' ) && is_object( $object ) && is_object( $old_webinar_data ) && !webinarignition_is_auto( $object ) && (string) wi_mail_live_schedule_fingerprint( $object ) !== (string) wi_mail_live_schedule_fingerprint( $old_webinar_data ) ) {
        wi_funnel_open_show_window( (int) $id );
    }
    if ( function_exists( 'wi_campaign_type_sync_after_campaign_save' ) ) {
        wi_campaign_type_sync_after_campaign_save( (int) $id );
    }
    // #E-147: the host photo is baked into the registration markup, never read at render time.
    // A photo stored after those pages were built therefore has to be written into them here,
    // or the visitor keeps seeing the Gravatar. Idempotent; does nothing without a stored photo.
    // An animation-editor save has already written its own page markup. The photo sync would
    // re-render the WHOLE animation from the campaign fields and drop every block the editor
    // does not know, so it is skipped for exactly that one save.
    $wi_animation_editor_save = function_exists( 'wi_animation_editor_did_save' ) && wi_animation_editor_did_save();
    if ( function_exists( 'wi_sync_host_photo_into_registration_pages' ) && is_object( $object ) && !$wi_animation_editor_save ) {
        wi_sync_host_photo_into_registration_pages( (int) $id, $object );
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
    // #AS-40414b (2026-11-23): an action called "after save" has to carry the campaign as it stands
    // AFTER the write. `$webinar_data` above is the row as it stood before it (read at the top of
    // this function for the schedule comparison), and $old_webinar_data is the same row — so every
    // listener that compared a field saw "no change", and every listener that creates a member
    // account saw the member list of the PREVIOUS save. Measured on staging 2026-11-23, campaign
    // 99563: a host added in the Emails tab only got his WordPress account on the SECOND save, and
    // the invitation mail hung on a checkbox that the stored row no longer renders.
    $wi_saved_webinar = WebinarignitionManager::webinarignition_get_webinar_data( $id );
    if ( !is_object( $wi_saved_webinar ) ) {
        $wi_saved_webinar = $webinar_data;
    }
    do_action( 'webinar_saved', $wi_saved_webinar, $old_webinar_data );
    // Read once more after the listeners ran: their writes (100ms codes, AR change stamps) belong in
    // the response, not in the snapshot the action saw.
    $fresh_webinar = WebinarignitionManager::webinarignition_get_webinar_data( $id );
    $response_data = array(
        'webinar'               => $fresh_webinar,
        'webinar_switch_status' => ( is_object( $object ) && isset( $object->webinar_switch ) ? (string) $object->webinar_switch : '' ),
        'reload_required'       => !empty( $wi_100ms_dedicate_shared_room ),
    );
    if ( '100_ms_integration' === $wi_video_integration && function_exists( 'wi_100ms_build_admin_payload' ) ) {
        $response_data['100ms_admin'] = wi_100ms_build_admin_payload( $fresh_webinar, array(
            'created'      => (int) $wi_100ms_rooms_created_count,
            'missing'      => array_values( $wi_100ms_save_missing_labels ),
            'token_failed' => !empty( $wi_100ms_save_token_failed ),
        ) );
    }
    if ( function_exists( 'wi_mail_notif_build_ajax_post_save_ui' ) ) {
        $response_data = array_merge( $response_data, wi_mail_notif_build_ajax_post_save_ui( (int) $id ) );
    }
    // Fields that arrived blank although something was stored. The save went through; these kept
    // their text. The browser asks once whether the clear was meant and, if so, saves again with
    // wi_allow_clear — so deleting on purpose still works, it just cannot happen by accident.
    if ( !empty( $wi_kept_content ) ) {
        // Plain host wording, never the raw key — WI_Capability_Kernel already keeps that table.
        $wi_kept_labels = array();
        foreach ( $wi_kept_content as $wi_kept_key ) {
            $wi_kept_label = ( class_exists( 'WI_Capability_Kernel' ) ? WI_Capability_Kernel::campaign_field_label( $wi_kept_key ) : '' );
            $wi_kept_labels[] = ( '' !== $wi_kept_label ? $wi_kept_label : $wi_kept_key );
        }
        $wi_kept_labels = array_values( array_unique( $wi_kept_labels ) );
        $response_data['wi_kept_content'] = array_values( $wi_kept_content );
        // Counted over the labels, not the raw keys: subject and body of one reminder share a
        // label, and "2 fields: Reminder one day before" would read like a miscount.
        $response_data['wi_kept_content_message'] = sprintf( 
            /* translators: 1: number of fields, 2: comma separated field names. */
            _nx(
                '%1$d field arrived empty and kept its saved text: %2$s. Clear it for real?',
                '%1$d fields arrived empty and kept their saved text: %2$s. Clear them for real?',
                count( $wi_kept_labels ),
                'admin_ui',
                'webinar-ignition'
            ),
            count( $wi_kept_labels ),
            implode( ', ', $wi_kept_labels )
         );
    }
    wp_send_json_success( $response_data );
}

add_action(
    'webinar_saved',
    'webinarignition_save_support_staff',
    10,
    2
);
// HAUSAUFGABE TYPWECHSEL (Entscheidung A): Beim Umschalten Live<->Evergreen werden die vorhandenen
// Leads in die andere Lead-Tabelle verschoben, damit wi_lead_lookup_canonical sie auch nach dem
// Wechsel wieder findet (sonst: keine Bestaetigungsmail, kein Beitrittslink, keine Danke-Seite).
// Der neue Typ wird frisch aus der Option gelesen: der an diesen Hook uebergebene $webinar_data
// ist im Save-Pfad das Vor-Speichern-Objekt (update_option laeuft nach seinem Fetch).
// Die ID wird nicht kopiert (beide Tabellen haben eigene Auto-Increment-Reihen); die hash_ID als
// oeffentliche Lead-Identitaet bleibt erhalten, die date_*-Spalten bleiben leer (Evergreen-
// Scheduler berechnet sie neu).
add_action(
    'webinar_saved',
    'wi_migrate_leads_on_campaign_type_switch',
    10,
    2
);
function wi_migrate_leads_on_campaign_type_switch(  $webinar_data, $old_webinar_data  ) {
    if ( !is_object( $old_webinar_data ) ) {
        return;
    }
    // Typ-Erkennung identisch zu wi_lead_lookup_canonical (case-insensitive auf webinar_date),
    // damit das Migrationsziel exakt der Lookup-Tabelle entspricht.
    $old_is_auto = class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_is_auto_webinar( $old_webinar_data );
    $webinar_id = ( isset( $webinar_data->id ) ? absint( $webinar_data->id ) : 0 );
    if ( $webinar_id < 1 ) {
        $webinar_id = ( isset( $old_webinar_data->id ) ? absint( $old_webinar_data->id ) : 0 );
    }
    if ( $webinar_id < 1 ) {
        return;
    }
    // Post-Save-Zustand: frisch lesen, siehe Kommentar oben.
    $fresh = get_option( 'webinarignition_campaign_' . $webinar_id );
    if ( !is_object( $fresh ) ) {
        return;
    }
    $new_is_auto = class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_is_auto_webinar( $fresh );
    if ( $old_is_auto === $new_is_auto ) {
        return;
    }
    global $wpdb;
    $src_table = $wpdb->prefix . (( $old_is_auto ? 'webinarignition_leads_evergreen' : 'webinarignition_leads' ));
    $dst_table = $wpdb->prefix . (( $new_is_auto ? 'webinarignition_leads_evergreen' : 'webinarignition_leads' ));
    // Nur die Schnittmenge der in beiden Tabellen existierenden Spalten kopieren, ohne ID
    // (frische Auto-Increment-Reihe im Ziel). Fehlt eine Ziel-Spalte, faellt sie aus der
    // Schnittmenge heraus statt einen Fatal zu werfen.
    $src_cols = wi_lead_migration_table_columns( $src_table );
    $dst_cols = wi_lead_migration_table_columns( $dst_table );
    $cols = array_diff( array_values( array_intersect( $src_cols, $dst_cols ) ), array('ID') );
    if ( empty( $cols ) ) {
        return;
    }
    $cols_sql = '`' . implode( '`, `', $cols ) . '`';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Spalten aus DB-Introspection, Tabellen aus festen Slugs.
    $insert_result = $wpdb->query( $wpdb->prepare( "INSERT INTO `{$dst_table}` ({$cols_sql}) SELECT {$cols_sql} FROM `{$src_table}` WHERE app_id = %d", $webinar_id ) );
    if ( false === $insert_result ) {
        if ( class_exists( 'WebinarIgnition_Logs' ) ) {
            $direction = ( $old_is_auto ? 'Evergreen->Live' : 'Live->Evergreen' );
            WebinarIgnition_Logs::add( sprintf(
                'Typwechsel %s fehlgeschlagen (Kampagne %d): %s',
                $direction,
                $webinar_id,
                $wpdb->last_error
            ), $webinar_id, WebinarIgnition_Logs::NOTICE );
        }
        return;
    }
    // Verschieben, nicht duplizieren: Quell-Zeilen erst nach erfolgreichem Insert loeschen.
    $deleted = $wpdb->delete( $src_table, array(
        'app_id' => $webinar_id,
    ), array('%d') );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    $rows_moved = ( is_numeric( $deleted ) ? (int) $deleted : 0 );
    if ( class_exists( 'WebinarIgnition_Logs' ) ) {
        $direction = ( $old_is_auto ? 'Evergreen->Live' : 'Live->Evergreen' );
        WebinarIgnition_Logs::add( sprintf(
            'Typwechsel %s: %d Leads uebertragen (Kampagne %d)',
            $direction,
            $rows_moved,
            $webinar_id
        ), $webinar_id, WebinarIgnition_Logs::NOTICE );
    }
}

function wi_lead_migration_table_columns(  $table  ) {
    global $wpdb;
    if ( !is_string( $table ) || '' === $table ) {
        return array();
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fester WI-Tabellen-Slug.
    $rows = $wpdb->get_results( "SHOW COLUMNS FROM `{$table}`", ARRAY_A );
    if ( !is_array( $rows ) ) {
        return array();
    }
    $cols = array();
    foreach ( $rows as $row ) {
        $name = ( isset( $row['Field'] ) ? (string) $row['Field'] : '' );
        if ( '' !== $name && preg_match( '/^[a-zA-Z0-9_]+$/', $name ) ) {
            $cols[] = $name;
        }
    }
    return $cols;
}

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
                    // #AS-40414b (2026-11-23): the console gate reads the ROLE and the campaign's
                    // support list (wi_console_resolve_access_flags). A supporter created here as
                    // `subscriber` therefore stood in the list and still could not enter — the same
                    // door the hotfix closed for strangers was closed for him too.
                    $user_id = wp_insert_user( array(
                        'user_login'   => $member_email,
                        'user_email'   => sanitize_email( $member_email ),
                        'user_pass'    => $password,
                        'display_name' => $display_name,
                        'first_name'   => $member_first_name,
                        'last_name'    => $member_last_name,
                        'role'         => 'webinarignition_support',
                    ) );
                    if ( !is_wp_error( $user_id ) ) {
                        $str = $user_id . time() . uniqid( '', true );
                        $_wi_support_token = md5( $str );
                        update_user_meta( $user_id, '_wi_support_token', $_wi_support_token );
                        // Same invitation as for a host: without the password the account is unusable.
                        webinarignition_new_user_notification( $user_id, $password );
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

add_action( 'init', 'webinarignition_add_additional_host_role' );
function webinarignition_add_additional_host_role() {
    add_role( 'webinarignition_host', 'WebinarIgnition Host', array(
        'edit_published_pages' => true,
    ) );
    $host_role = get_role( 'webinarignition_host' );
    if ( $host_role ) {
        // Existing installs already carry the old role: add_role() does nothing there, so the
        // eight caps are removed here, on every load, but only written when one is still there.
        foreach ( array(
            'edit_posts',
            'edit_others_posts',
            'edit_published_posts',
            'publish_posts',
            'edit_pages',
            'publish_pages',
            'edit_others_pages',
            'manage_options'
        ) as $wi_host_forbidden_cap ) {
            if ( $host_role->has_cap( $wi_host_forbidden_cap ) ) {
                $host_role->remove_cap( $wi_host_forbidden_cap );
            }
        }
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
    'map_meta_cap',
    'wi_host_role_cannot_edit_pages',
    10,
    4
);
/**
 * #AS-40036 (2026-11-23): a host moderates a webinar, he does not edit pages.
 *
 * `webinarignition_host` keeps `edit_published_pages` for one week as the marker that
 * `wi_current_user_can_live_host_controls()` reads, because roughly twenty console checks hang on
 * that function. The marker must not hand back the WordPress page editor with it: WordPress maps
 * `edit_page` on a published page to `edit_published_pages`, so any published page of the site was
 * editable by a host. This filter turns the concrete page caps off for the host role and leaves the
 * bare capability alone, so the console keeps its signal and the editor stays closed.
 *
 * Week 1 of 4.29 removes the marker and with it this filter.
 *
 * @param string[] $caps    Primitive capabilities.
 * @param string   $cap     Capability being checked.
 * @param int      $user_id User ID.
 * @param array    $args    Capability arguments, `$args[0]` is the post ID for a page.
 * @return string[]
 */
function wi_host_role_cannot_edit_pages(
    $caps,
    $cap,
    $user_id,
    $args
) {
    if ( !in_array( $cap, array(
        'edit_page',
        'delete_page',
        'publish_pages',
        'edit_others_pages'
    ), true ) ) {
        return $caps;
    }
    $user = get_userdata( $user_id );
    if ( !$user || !in_array( 'webinarignition_host', (array) $user->roles, true ) ) {
        return $caps;
    }
    if ( user_can( $user_id, 'manage_options' ) ) {
        return $caps;
    }
    return array('do_not_allow');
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
                        // #AS-40414b (2026-11-23): the invitation used to hang on two things that could
                        // never both be true.
                        // 1. `send_user_notification` is posted only by the "Add Host Member" row the
                        //    browser builds (assets/webinarignition-webinar.js). The stored row in
                        //    UI/app/tab8.php has no such checkbox, so every save after the first posts
                        //    nothing — and the first save was the one that created no account.
                        // 2. The call read like wp_new_user_notification( $id, null, 'both' ), while
                        //    webinarignition_new_user_notification() takes the plaintext password as
                        //    its second argument; an empty password returned before the host's mail.
                        // An admin who adds a host expects that host to be able to log in, so the
                        // invitation goes out whenever this function creates the account.
                        if ( !is_wp_error( $user_id ) ) {
                            webinarignition_new_user_notification( $user_id, $password );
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
            // #A1041 Draft mail pause: hold host question notices for non-allowlisted recipients while in Draft.
            if ( !(function_exists( 'wi_campaign_mail_is_paused_for_recipient' ) && wi_campaign_mail_is_paused_for_recipient( $webinar_data, $host_email )) ) {
                wp_mail(
                    $host_email,
                    $email_data->email_subject,
                    $emailBody,
                    $headers,
                    $attachments
                );
            }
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
            // #A1041 Draft mail pause: hold host question notices for non-allowlisted recipients while in Draft.
            if ( !(function_exists( 'wi_campaign_mail_is_paused_for_recipient' ) && wi_campaign_mail_is_paused_for_recipient( $webinar_data, $webinar_data->host_questions_notifications_email )) ) {
                wp_mail(
                    $webinar_data->host_questions_notifications_email,
                    $email_data->email_subject,
                    $emailBody,
                    $headers,
                    $attachments
                );
            }
        }
        //end if
    }
    //end if
}

// Delete Campaign
add_action( 'wp_ajax_webinarignition_delete_campaign', 'webinarignition_delete_campaign_callback' );
function webinarignition_delete_campaign_callback() {
    // #AS-40414 (2026-11-24): `edit_posts` liess einen Contributor JEDE Kampagne loeschen, auch
    // die des Administrators, weil der Nonce auf jeder oeffentlichen Webinarseite steht. Loeschen
    // ist nicht umkehrbar, also gilt hier dieselbe Wache wie in webinarignition_edit_callback
    // und in webinarignition_delete_lead_callback: nur ein Administrator.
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
    $ID = absint( filter_input( INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT ) );
    webinarignition_delete_campaign_core( $ID );
    wp_send_json_success();
    wp_die();
}

/**
 * Delete a webinar campaign completely: its database row, all its options, its registration and
 * thank-you pages and the orphaned tracking post.
 *
 * Shared by the wp-admin AJAX delete (webinarignition_delete_campaign_callback) and the capability
 * kernel tool wi_delete_campaign. The logic is byte-for-byte the old inline block, only moved out
 * so the agent path reuses exactly what the wp-admin button does.
 *
 * @param int $ID Campaign id.
 * @return void
 */
function webinarignition_delete_campaign_core(  $ID  ) {
    global $wpdb;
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
    // #Axxx orphan-post fix (E-005 residue): the wi_webinar tracking CPT post was never
    // deleted here — only its option was cleared below — so every manual delete left an
    // orphaned "wi_webinar" post behind (found live on staging as post 4751, "AT Probe
    // Kaffee", campaign #235, days after that campaign's DB row and options were gone).
    // Fetch it BEFORE the option is deleted and remove the post too, guarding against the
    // (already handled) case where it is the same post as $results->postID.
    $wi_webinar_cpt_id = (int) get_option( 'wi_webinar_post_id_' . $ID, 0 );
    if ( $wi_webinar_cpt_id > 0 && (!isset( $results->postID ) || (int) $results->postID !== $wi_webinar_cpt_id) && 'wi_webinar' === get_post_type( $wi_webinar_cpt_id ) ) {
        wp_delete_post( $wi_webinar_cpt_id, true );
    }
    // Now delete the campaign from database
    $wpdb->query( $wpdb->prepare( "DELETE FROM {$table_db_name} WHERE id = %d", $ID ) );
    delete_option( 'webinarignition_campaign_' . $ID );
    delete_option( 'wi_webinar_post_id_' . $ID );
    // Der Bau-Fortschritt gehoert zur Kampagne (2026-10-25): bleibt er stehen, meldet der
    // Status einem nachfragenden Client "fertig" fuer ein Webinar, das es nicht mehr gibt.
    if ( function_exists( 'wi_build_discard' ) ) {
        wi_build_discard( $ID );
    }
    // #Axxx orphan-option fix: these three were never cleaned up here, so every manual delete
    // left behind persistent options for an ID that no longer has a DB row or page.
    delete_option( 'wi_campaign_type_' . $ID );
    delete_option( 'wi_setup_checklist_manual_' . $ID );
    delete_option( 'webinarignition_live_qa_visible_' . $ID );
    // Der Listen-Index (inc/wi-campaign-index.php) haelt eine Kopie dieser Zeile. Ohne das
    // Leeren stuende die geloeschte Kampagne bis zu einer Stunde weiter in der Liste.
    if ( function_exists( 'wi_campaign_index_mark_dirty' ) ) {
        wi_campaign_index_mark_dirty();
    }
    // #A1441: the mail-log throttle marks moved from transients to options so a cache flush stops
    // resetting them. Options outlive the campaign, so they get removed here with the rest.
    delete_option( 'wi_mail_cron_diag_' . $ID );
    delete_option( 'wi_txt_cron_diag_' . $ID );
    for ($wi_trig_slot = 1; $wi_trig_slot <= 5; $wi_trig_slot++) {
        delete_option( 'wi_mail_cron_trig_' . $ID . '_' . $wi_trig_slot );
    }
    // #A1441: the per-lead "this mail already went out" marks (wi_lms_<campaign>_<lead>_<key>).
    // They outlive the campaign, one row per lead per mail — the sandbox reset already clears them
    // this way, a manual delete never did.
    // #A1451: escape the id before LIKE. An unescaped '_' is a single-character wildcard, so
    // 'wi_lms_1_%' also matched wi_lms_12_..., wi_lms_13_... — deleting campaign 1 wiped the
    // "already sent" marks of campaigns 12 and up, and their leads could be mailed twice.
    $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'wi_lms_' . absint( $ID ) . '_' ) . '%' ) );
    // #A1451: the durable marks that replaced cache-only transients. Same reasoning as above —
    // they are options now, so they outlive the campaign unless they are removed here.
    delete_option( 'wi_mail_notif_renotify_pending_' . absint( $ID ) );
    $wpdb->query( $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
        $wpdb->esc_like( 'wi_hb_sent_' . absint( $ID ) . '_' ) . '%',
        $wpdb->esc_like( 'wi_eg_skip_dup_lead_hooks_' . absint( $ID ) . '_' ) . '%',
        $wpdb->esc_like( 'wi_eg_lead_email_cb_' . absint( $ID ) . '_' ) . '%'
    ) );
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
        // #Builder-Escape (2026-09-28): the literal id="0" / id='0' probes only saw plain quotes, so
        // a page whose shortcode sits in escaped builder JSON (id=\"0\", id=\u0022 0 \u0022,
        // id=&quot;0&quot;, …) was skipped here and kept its placeholder forever — the button said
        // "nothing to fix". Same regex as wi_sc_fix_webinar_id_placeholders_on_save()
        // (inc/wi-builder-context.php), so the fix path and the save guard agree.
        $needs_fix = false !== strpos( $page->post_content, '[WEBINAR_ID]' ) || false !== stripos( $page->post_content, 'WEBINARID' ) || function_exists( 'wi_webinar_id_placeholder_attr_regex' ) && 1 === preg_match( wi_webinar_id_placeholder_attr_regex(), $page->post_content );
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
if ( !function_exists( 'wi_create_reg_page_admin_notice' ) ) {
    /**
     * Show the one refusal the create flow can produce silently: the host picked his thank-you
     * page as "the page people already visit". The campaign is created either way, so without
     * this he would only notice much later that it has no registration page.
     *
     * @return void
     */
    function wi_create_reg_page_admin_notice() {
        $key = 'wi_create_reg_page_notice_' . get_current_user_id();
        $notice = get_transient( $key );
        if ( !$notice ) {
            return;
        }
        delete_transient( $key );
        echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( (string) $notice ) . '</p></div>';
    }

    add_action( 'admin_notices', 'wi_create_reg_page_admin_notice' );
}
// AJAX handler for free language switch.
add_action( 'wp_ajax_wi_free_language_switch', 'wi_free_language_switch_handler' );
function wi_free_language_switch_handler() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
    }
    if ( !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array(
            'message' => __( 'Permission denied.', 'webinar-ignition' ),
        ), 403 );
    }
    if ( !function_exists( 'wi_free_language_is_free' ) || !wi_free_language_is_free() ) {
        wp_send_json_error( array(
            'message' => __( 'Nur in der kostenlosen Version verfügbar.', 'webinar-ignition' ),
        ), 400 );
    }
    $locale = ( isset( $_POST['locale'] ) ? sanitize_text_field( wp_unslash( $_POST['locale'] ) ) : '' );
    if ( empty( $locale ) ) {
        wp_send_json_error( array(
            'message' => __( 'Keine Sprache ausgewählt.', 'webinar-ignition' ),
        ), 400 );
    }
    $result = wi_free_language_apply_language_choice( $locale );
    wi_free_language_set_active( $locale );
    // Der Sprachwechsel pausiert Kampagnen anderer Sprachen. Das ist ein anderes Bucket im
    // Listen-Index (inc/wi-campaign-index.php), also muss er neu gebaut werden.
    if ( function_exists( 'wi_campaign_index_mark_dirty' ) ) {
        wi_campaign_index_mark_dirty();
    }
    $paused = (int) $result['paused'];
    $restored = (int) $result['restored'];
    if ( $restored > 0 ) {
        $message = sprintf( 
            /* translators: %1$d: number of webinars paused, %2$d: number restored */
            __( 'Aktive Sprache gewechselt. %1$d Webinare pausiert, %2$d wieder aktiviert.', 'webinar-ignition' ),
            $paused,
            $restored
         );
    } else {
        $message = sprintf( 
            /* translators: %d: number of webinars paused */
            __( 'Aktive Sprache gewechselt. %d Webinare pausiert.', 'webinar-ignition' ),
            $paused
         );
    }
    wp_send_json_success( array(
        'message'  => $message,
        'paused'   => $paused,
        'restored' => $restored,
    ) );
}

// AJAX handler for restoring all paused webinars (premium: no language switch there).
add_action( 'wp_ajax_wi_free_language_restore_paused', 'wi_free_language_restore_paused_handler' );
function wi_free_language_restore_paused_handler() {
    if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
        wp_send_json_error( [
            'message' => 'Invalid security token',
        ], 403 );
    }
    if ( !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array(
            'message' => __( 'Permission denied.', 'webinar-ignition' ),
        ), 403 );
    }
    // Only the premium tier needs this button; in the free tier the language switch
    // is the way to bring paused webinars back.
    if ( !function_exists( 'wi_free_language_is_free' ) || wi_free_language_is_free() ) {
        wp_send_json_error( array(
            'message' => __( 'Not available in the free version.', 'webinar-ignition' ),
        ), 400 );
    }
    $restored = ( function_exists( 'wi_free_language_restore_all_paused' ) ? (int) wi_free_language_restore_all_paused() : 0 );
    // Wiederherstellen aendert das Bucket jeder betroffenen Kampagne im Listen-Index
    // (inc/wi-campaign-index.php), also wird er danach neu gebaut.
    if ( function_exists( 'wi_campaign_index_mark_dirty' ) ) {
        wi_campaign_index_mark_dirty();
    }
    $message = sprintf( 
        /* translators: %d: number of webinars restored */
        _n(
            '%d webinar has been published again.',
            '%d webinars have been published again.',
            $restored,
            'webinar-ignition'
        ),
        $restored
     );
    wp_send_json_success( array(
        'message'  => $message,
        'restored' => $restored,
    ) );
}
