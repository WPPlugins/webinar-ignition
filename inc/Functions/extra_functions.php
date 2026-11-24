<?php


if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

if ( ! function_exists( 'wi_is_lead_id_protected' ) ) {
	/**
	 * Lead-ID protection policy: always on.
	 *
	 * Historically each campaign had a `protected_lead_id` toggle ('protected' vs 'public').
	 * The toggle has been removed — every campaign now uses the hashed lead id in URLs so
	 * registration / thank-you / live / replay links cannot be iterated or guessed.
	 * Legacy callers that used the old `$webinar_data->protected_lead_id === 'protected'`
	 * pattern now go through this helper and get `true` unconditionally.
	 *
	 * @return bool Always true.
	 */
	function wi_is_lead_id_protected() {
		return true;
	}
}

if ( ! function_exists( 'wi_is_webinar_id_protected' ) ) {
	/**
	 * Webinar/campaign ID in URLs is always the encoded hash (`hash_id`), never the numeric id.
	 *
	 * The `protected_webinar_id` admin toggle has been removed; this helper replaces checks like
	 * `! empty( $webinar_data->protected_webinar_id ) && 'protected' === $webinar_data->protected_webinar_id`.
	 *
	 * @return bool Always true.
	 */
	function wi_is_webinar_id_protected() {
		return true;
	}
}

// fnc fix permalink uri variable deliminator
// --------------------------------------------------------
function webinarignition_fixPerma( $postID = false, $url = false ) {
	$pml = $url;
	if ( ! $pml ) {
		$pml = $postID ? get_permalink( $postID ) : get_permalink();
	}
	$pml = ( ( strpos( $pml, '?' ) !== false ) ? "$pml&" : "$pml?" );

	return $pml;
}

// --------------------------------------------------------


function webinarignition_display( $var, $placeholder = null ) { 
	 // Check if $var is not empty
	 if ( ! empty( $var ) ) {
        // Use stripslashes only if necessary and escape the content
		// Define all HTML tags and their attributes, including <script>.
		$all_html_tags = array(
			'a' => array(),
			'abbr' => array(),
			'address' => array(),
			'area' => array(),
			'article' => array(),
			'aside' => array(),
			'audio' => array(),
			'b' => array(),
			'base' => array(),
			'bdi' => array(),
			'bdo' => array(),
			'blockquote' => array(),
			'body' => array(),
			'br' => array(),
			'button' => array(),
			'canvas' => array(),
			'caption' => array(),
			'cite' => array(),
			'code' => array(),
			'col' => array(),
			'colgroup' => array(),
			'data' => array(),
			'datalist' => array(),
			'dd' => array(),
			'del' => array(),
			'details' => array(),
			'dfn' => array(),
			'dialog' => array(),
			'div' => array(),
			'dl' => array(),
			'dt' => array(),
			'em' => array(),
			'embed' => array(),
			'fieldset' => array(),
			'figcaption' => array(),
			'figure' => array(),
			'footer' => array(),
			'form' => array(),
			'h1' => array(),
			'h2' => array(),
			'h3' => array(),
			'h4' => array(),
			'h5' => array(),
			'h6' => array(),
			'head' => array(),
			'header' => array(),
			'hgroup' => array(),
			'hr' => array(),
			'html' => array(),
			'i' => array(),
			'iframe' => array(
				'allowfullscreen' => true,
				'allow' => true,
			),
			'img' => array(),
			'input' => array(),
			'ins' => array(),
			'kbd' => array(),
			'keygen' => array(),
			'label' => array(),
			'legend' => array(),
			'li' => array(),
			'link' => array(),
			'main' => array(),
			'map' => array(),
			'mark' => array(),
			'menu' => array(),
			'menuitem' => array(),
			'meta' => array(),
			'meter' => array(),
			'nav' => array(),
			'noscript' => array(),
			'object' => array(),
			'ol' => array(),
			'optgroup' => array(),
			'option' => array(),
			'output' => array(),
			'p' => array(),
			'param' => array(),
			'picture' => array(),
			'pre' => array(),
			'progress' => array(),
			'q' => array(),
			'rp' => array(),
			'rt' => array(),
			'ruby' => array(),
			's' => array(),
			'samp' => array(),
			'script' => array( // Explicitly allow <script> and its attributes.
				'type' => true,
				'src' => true,
				'async' => true,
				'defer' => true,
			),
			'section' => array(),
			'select' => array(),
			'small' => array(),
			'source' => array(),
			'span' => array(),
			'strong' => array(),
			'style' => array(),
			'sub' => array(),
			'summary' => array(),
			'sup' => array(),
			'table' => array(),
			'tbody' => array(),
			'td' => array(),
			'textarea' => array(),
			'tfoot' => array(),
			'th' => array(),
			'thead' => array(),
			'time' => array(),
			'title' => array(),
			'tr' => array(),
			'track' => array(),
			'u' => array(),
			'ul' => array(),
			'var' => array(),
			'video' => array(),
			'wbr' => array(),
		);

		// Dynamically add attributes to all tags.
		foreach ($all_html_tags as $tag => $attributes) {
			$all_html_tags[$tag] = array_merge(
				$attributes,
				array_fill_keys(
					array(
						'class', 'id', 'style', 'src', 'href', 'alt', 'title', 'type', 
						'value', 'name', 'target', 'action', 'method', 'checked', 
						'selected', 'placeholder', 'width', 'height', 'border', 
						'align', 'valign', 'lang', 'xml:lang', 'aria-label', 'role', 
						'data-*', 'aria-hidden', 'aria-labelledby', 'aria-describedby', 
						'rel', 'media', 'accept', 'accept-charset', 'charset', 'async', 
						'defer', 'property', 'http-equiv', 'content', 'viewBox', 'd', 
						'x', 'y', 'viewbox', 'preserveAspectRatio', 'xmlns', 'version', 
						'baseProfile'
					), 
					true
				)
			);
		}

		// Safely output the content.
		echo wp_kses(
			$var, 
			array_merge(
				wp_kses_allowed_html('post'), // Allow default WordPress post tags and attributes.
				$all_html_tags
			)
		);

    } else {
        // Output the placeholder image safely
        echo wp_kses(
            $placeholder,
            array(
                'img' => array(
                    'class' => array(),
                    'style' => array(),
                    'src'   => array(),
                    'alt'   => array(),
                ),
                'p' => array(
                    'class' => array(),
                    'style' => array(),
                ),
                'span' => array(
                    'class' => array(),
                    'style' => array(),
                ),
                'div' => array(
                    'class' => array(),
                    'style' => array(),
                ),
            )
        );
    }
}

function webinarignition_btn_color($btn_color = '#6bba40') {
    // Sanitize the button color and remove the leading '#'
    $btn_color = isset($btn_color) ? sanitize_hex_color($btn_color) : '#6bba40';
    $hexCode   = ltrim($btn_color, '#');

    // Ensure the hex code only contains valid characters
    $hexCode = preg_replace('/[^a-fA-F0-9]/', '', $hexCode);

    // Convert 3-character hex to 6-character hex
    if (strlen($hexCode) === 3) {
        $hexCode = $hexCode[0] . $hexCode[0] . $hexCode[1] . $hexCode[1] . $hexCode[2] . $hexCode[2];
    }

    // Validate the length of the hex code
    if (strlen($hexCode) !== 6) {
        $hexCode = '6bba40'; // Default fallback (same as .wi-fse-primary-cta theme-primary fallback)
    }

    // Convert hex to RGB values
    $hoverCode = array_map('hexdec', str_split($hexCode, 2));

    // Adjust color brightness for hover effect
    $adjustPercent = -0.05;
    foreach ($hoverCode as &$color) {
        $adjustableLimit = $adjustPercent < 0 ? $color : 255 - $color;
        $adjustAmount    = ceil($adjustableLimit * $adjustPercent);
        $color = str_pad(dechex($color + $adjustAmount), 2, '0', STR_PAD_LEFT);
    }

    // Generate hover color
    $hover_color = '#' . implode('', $hoverCode);

    // Convert hex to RGB for text color calculation
    $r = hexdec(substr($btn_color, 1, 2));
    $g = hexdec(substr($btn_color, 3, 2));
    $b = hexdec(substr($btn_color, 5, 2));

    // Calculate YIQ value to determine text color (black or white)
    $yiq = ( ( $r * 299 ) + ( $g * 587 ) + ( $b * 114 ) ) / 1000;
    $text_color = ( $yiq >= 198 ) ? 'black' : 'white';

    // Return color array
    $color_array = array(
        'hover_color' => $hover_color,
        'text_color'  => $text_color
    );

    return $color_array;
}

if(!function_exists('webinarignition_get')){
	function webinarignition_get( $var, $placeholder ) {
		// check if var is set
		if ( empty( $var ) ) {
			return $placeholder;
		} else {
			return wp_kses_post( stripslashes( $var ) );
		}
	}
}


function webinarignition_generate_key( $length = 32 ) {
	return wp_generate_password( $length, false );
}


function webinarignition_live_notification_times( $start_date, $start_time, $webinar_timezone, $webinar_duration ) {
	// Delegates to WiEventSchedule kernel for DST-correct reminder arithmetic.
	// $start_date is ['m', 'd', 'Y'] as supplied by callback2.php.
	$date_str = $start_date[0] . '-' . $start_date[1] . '-' . $start_date[2]; // m-d-Y

	$iana     = WiEventSchedule::normalize_tz( $webinar_timezone );
	$dtz      = WiEventSchedule::make_dtz( $iana );
	$dt_live  = WiEventSchedule::parse_local( $date_str, $start_time, $iana );

	if ( null === $dt_live ) {
		// Fallback to old UTC-based behaviour if parse fails (edge case).
		$dt_live = new DateTimeImmutable(
			$start_date[2] . '-' . $start_date[0] . '-' . $start_date[1] . ' ' . $start_time,
			new DateTimeZone( 'UTC' )
		);
	}

	return WiEventSchedule::build_notification_times( $dt_live, (int) $webinar_duration, $dtz );
}

function webinarignition_prettifyNotificationTitle( $num ) {
	switch ( $num ) {
		case 1:
			return __( 'Day Before Notification', 'webinar-ignition' );
		case 2:
			return __( 'Hour Before Notification', 'webinar-ignition' );
		case 3:
			return __( 'Live Notification', 'webinar-ignition' );
		case 4:
			return __( 'Hour After Notification', 'webinar-ignition' );
		case 5:
			return __( 'Day After Notification', 'webinar-ignition' );
		default:
			return '';
	}
}


// export leads
add_action( 'admin_post_webinarignition_export_leads', 'webinarignition_export_leads' );
add_action( 'wp_ajax_webinarignition_export_leads', 'webinarignition_export_leads' );
function webinarignition_export_leads() {
	// Check user capabilities
	if ( ! current_user_can( 'edit_posts' ) ) {
		if ( wp_doing_ajax() ) {
			wp_send_json_error( [ 'message' => 'Insufficient permissions' ], 403 );
			wp_die();
		} else {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'webinar-ignition' ) );
		}
	}
	
	// Verify nonce - handle both admin_post and ajax
	if ( wp_doing_ajax() ) {
		if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'webinarignition_ajax_nonce' ) ) {
			wp_send_json_error( [ 'message' => 'Invalid security token' ], 403 );
			wp_die();
		}
	} else {
		if ( ! isset( $_POST['webinarignition_export_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['webinarignition_export_nonce'] ) ), 'webinarignition_export_leads' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'webinar-ignition' ) );
		}
	}

	// Paid licence only — the trial deliberately cannot export. One gate, deny by default
	// (inc/wi-export-gate.php): a missing gate file blocks the download instead of opening it.
	if ( ! wi_export_is_allowed() ) {
		$wi_export_denied = wi_export_gate_is_broken()
			? __(
				'The registrant download is switched off right now because a plugin file did not load. Nothing is lost: upload the plugin files of this version once more and the download works again.',
				'webinar-ignition'
			)
			: _x(
				'Downloading your registrant list needs an active paid licence. Your registrants stay in this webinar and nothing is lost. As soon as your licence is active, the download works.',
				'admin_marketing',
				'webinar-ignition'
			);
		if ( wp_doing_ajax() ) {
			wp_send_json_error( array( 'message' => $wi_export_denied ), 403 );
			wp_die();
		}
		// The console button submits a real form to admin-post.php, so this is the door a host
		// really hits. wp_die() answers 500 by default, which reads as "the site broke".
		// A refused download is a 403, like the AJAX door next to it.
		wp_die( esc_html( $wi_export_denied ), '', array( 'response' => 403 ) );
	}

	require_once WEBINARIGNITION_PATH . 'inc/ex/ex.php';
}

// export leads
add_action( 'admin_post_webinarignition_export_leads_example', 'webinarignition_export_leads_example' );
add_action( 'wp_ajax_webinarignition_export_leads_example', 'webinarignition_export_leads_example' );
function webinarignition_export_leads_example() {
	// Check user capabilities
	if ( ! current_user_can( 'edit_posts' ) ) {
		if ( wp_doing_ajax() ) {
			wp_send_json_error( [ 'message' => 'Insufficient permissions' ], 403 );
			wp_die();
		} else {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'webinar-ignition' ) );
		}
	}
	
	// Verify nonce - handle both admin_post and ajax
	if ( wp_doing_ajax() ) {
		if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'webinarignition_ajax_nonce' ) ) {
			wp_send_json_error( [ 'message' => 'Invalid security token' ], 403 );
			wp_die();
		}
	} else {
		if ( ! isset( $_POST['webinarignition_export_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['webinarignition_export_nonce'] ) ), 'webinarignition_export_leads_example' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'webinar-ignition' ) );
		}
	}
	
	require_once WEBINARIGNITION_PATH . 'inc/ex/ex-example.php';
}

// extra stuff
function webinarignition_admin_scripts() {
	// Only load jquery-ui-sortable on WI admin screens. No reason to add it to every wp-admin page,
	// especially not inside Thrive Architect / Elementor / Divi visual editors.
	if ( function_exists( 'webinarignition_admin_should_stand_down' )
		&& webinarignition_admin_should_stand_down() ) {
		return;
	}
	wp_enqueue_script( 'jquery-ui-sortable' );
}


add_action( 'admin_enqueue_scripts', 'webinarignition_admin_scripts' );


function webinarignition_check_admin() {
	$query_string = isset($_SERVER['QUERY_STRING']) ? sanitize_text_field(wp_unslash($_SERVER['QUERY_STRING'])) : '';
	if ( $query_string && strstr( $query_string, 'preview-' ) && ! is_user_logged_in() ) {
		wp_safe_redirect( home_url() );
		exit;
	}
}

add_action( 'init', 'webinarignition_check_admin' );

/**
 * @param String $client (is the webinar id in the webinarignition_leads table
 *
 * @return String
 */
function webinarignition_getLid( $client ) {
	$lid = filter_input(INPUT_GET, 'lid', FILTER_UNSAFE_RAW);
	$lid = sanitize_text_field($lid);

	if ( ! empty( $_COOKIE[ 'we-trk-' . $client ] ) ) {
		return sanitize_text_field(wp_unslash($_COOKIE[ 'we-trk-' . $client ]));
	} elseif ( ! empty( $lid ) ) {
		return $lid;
	} else {
		return '';
	}
}


function webinarignition_determinePaymentProvider( $webinar ) {
	if ( webinarignition_usingStripePaymentOption( $webinar ) ) {
		return 'stripe';
	} elseif ( webinarignition_usingPaypalPaymentOption( $webinar ) ) {
		return 'paypal';
	} elseif (isset($webinar->paid_button_type) && ! empty( sanitize_text_field( $webinar->paid_button_type ) ) ) {
		return sanitize_text_field( $webinar->paid_button_type );
	}

	return 'unknown';
}

function webinarignition_usingStripePaymentOption( $results ) {
	if ( isset( $results->paid_button_type ) && $results->paid_button_type === 'stripe' ) {
		return true;
	} elseif ( isset($results->paid_button_type) && $results->paid_button_type === 'default' && $results->stripe_secret_key && $results->stripe_publishable_key ) {
		return true;
	}

	return false;
}

function webinarignition_usingPaypalPaymentOption( $results ) {
	return isset( $results->paid_button_type ) && ( $results->paid_button_type === 'paypal' || $results->paid_button_type === 'default' );
}

if ( ! function_exists( 'wi_stripe_zero_decimal_currencies' ) ) {
	/**
	 * Currencies Stripe charges without a minor unit (amount is the whole unit).
	 *
	 * Kept as one list so the price shown to the participant matches the amount the
	 * PaymentIntent actually charges. Source: Stripe supported currencies.
	 *
	 * @return string[] Lowercase ISO currency codes.
	 */
	function wi_stripe_zero_decimal_currencies() {
		return array(
			'bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga',
			'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf',
		);
	}
}

if ( ! function_exists( 'wi_format_price' ) ) {
	/**
	 * Human-readable price for the paid registration page.
	 *
	 * The host enters the charge in the smallest currency unit (cents) exactly as the
	 * PaymentIntent charges it, so the participant is shown the same amount. Zero-decimal
	 * currencies (JPY, KRW, …) are printed without decimals; every other currency with two.
	 *
	 * @param int|string $charge_cents Charge as stored on the campaign.
	 * @param string     $currency     ISO currency code, e.g. 'usd'.
	 * @return string Formatted amount including the currency code, e.g. '1,00 USD'.
	 */
	function wi_format_price( $charge_cents, $currency ) {
		$currency   = strtolower( trim( (string) $currency ) );
		if ( '' === $currency ) {
			$currency = 'usd';
		}
		$zero_decimal = in_array( $currency, wi_stripe_zero_decimal_currencies(), true );

		$raw  = is_string( $charge_cents ) ? trim( $charge_cents ) : $charge_cents;
		$cents = is_numeric( $raw ) ? (float) $raw : 0;
		if ( ! $zero_decimal ) {
			$cents = $cents / 100;
		}

		$decimals = $zero_decimal ? 0 : 2;
		$formatted = function_exists( 'number_format_i18n' )
			? number_format_i18n( $cents, $decimals )
			: number_format( $cents, $decimals );

		return $formatted . ' ' . strtoupper( $currency );
	}
}


function webinarignition_should_use_videojs( $results ) {
	// don't use Videojs if it is a live webinar
	if ( ! isset( $results->webinar_date ) || $results->webinar_date !== 'AUTO' ) {
		return false;
	}

	// don't use Videojs if iframe (3rd party e.g Youtube) is used
	if ( isset( $results->webinar_source_toggle ) && $results->webinar_source_toggle === 'iframe' ) {
		return false;
	}

	// don't use Videojs if the YouTube evergreen player is selected — it uses the same
	// responsive live-style YouTube player instead (see webinar-auto-youtube-video-content.php).
	if ( isset( $results->webinar_source_toggle ) && $results->webinar_source_toggle === 'youtube' ) {
		return false;
	}

	return true;
}

/**
 * @param $path
 * @param $webinar_data
 */
function webinarignition_inline_css_file( $path, $webinar_data ) {
	extract( webinarignition_get_global_templates_vars( $webinar_data ) );
	$to_include = array();

	if ( ! is_array( $path ) ) {
		$to_include[] = $path;
	} else {
		$to_include = $path;
	}

	ob_start();
	foreach ( $to_include as $path ) {
		if ( file_exists( $path ) ) {
			include $path;
		}
	}
	$inline_css = ob_get_clean();

	$inline_css = str_replace( '<style type="text/css">', '', $inline_css );
	$inline_css = str_replace( '<style>', '', $inline_css );
	$inline_css = str_replace( '</style>', '', $inline_css );
	$inline_css = trim( $inline_css );

	return $inline_css;
}


/**
 * @param $path string | array
 *
 * @return string
 */
function webinarignition_inline_js_file( $path, $webinar_data ) {
	extract( webinarignition_get_global_templates_vars( $webinar_data ) );

	$to_include = array();

	if ( ! is_array( $path ) ) {
		$to_include[] = $path;
	} else {
		$to_include = $path;
	}

	ob_start();
	foreach ( $to_include as $path ) {
		if ( file_exists( $path ) ) {
			include $path;
		}
	}

	$inline_js = ob_get_clean();
	$inline_js = str_replace( '<script type="text/javascript">', '', $inline_js );
	$inline_js = str_replace( '<script>', '', $inline_js );
	$inline_js = str_replace( '</script>', '', $inline_js );
	$inline_js = trim( $inline_js );

	return $inline_js;
}

function webinarignition_is_auto( $webinar ) {
	return isset( $webinar->webinar_date ) && ( $webinar->webinar_date === 'AUTO' );
}

if ( ! function_exists( 'wi_registration_requires_phone_field' ) ) {
	/**
	 * Does this campaign render a phone input on its registration form?
	 *
	 * Mirrors the optin-form-generate.php loop: the `.wi_phone_number` element is only
	 * rendered when `ar_fields_order` contains `ar_phone`. Used to decide whether the
	 * intl-tel-input library (~316 KB) is worth loading at all — a campaign without the
	 * field must not pay for it (measured on befreiedeinpotential.com, 2026-09-10:
	 * intlTelInput alone ~2.8 s on Slow-4G, while the delivered page contained no
	 * `.wi_phone_number` field).
	 *
	 * @param object $webinar_data Campaign row object.
	 * @return bool
	 */
	function wi_registration_requires_phone_field( $webinar_data ) {
		if ( ! is_object( $webinar_data ) ) {
			return false;
		}
		return isset( $webinar_data->ar_fields_order )
			&& is_array( $webinar_data->ar_fields_order )
			&& in_array( 'ar_phone', $webinar_data->ar_fields_order, true );
	}
}

if ( ! function_exists( 'wi_registration_requires_evergreen_dates' ) ) {
	/**
	 * Does this campaign render a date/time selection (the `.webinar_start_date` select)?
	 *
	 * Only evergreen (webinar_date === 'AUTO') registration pages carry that select and
	 * therefore need luxon + wi-evergreen-dates.js. A live campaign with a fixed slot
	 * renders its date/time as static text (live-dates.php) — luxon is never called there
	 * (the only luxon use in registration-page.js is the evergreen time-select path).
	 *
	 * @param object $webinar_data Campaign row object.
	 * @return bool
	 */
	function wi_registration_requires_evergreen_dates( $webinar_data ) {
		return is_object( $webinar_data ) && webinarignition_is_auto( $webinar_data );
	}
}

if ( ! function_exists( 'wi_thankyou_requires_phone_field' ) ) {
	/**
	 * Does this campaign render the thank-you SMS reminder phone field
	 * (`.wi_phone_number` in partials/thank_you_page/partials/sms-form.php)?
	 *
	 * Both SMS reminder templates gate the form on `txt_area === 'on'`.
	 *
	 * @param object $webinar_data Campaign row object.
	 * @return bool
	 */
	function wi_thankyou_requires_phone_field( $webinar_data ) {
		return is_object( $webinar_data )
			&& ! empty( $webinar_data->txt_area )
			&& 'on' === $webinar_data->txt_area;
	}
}

if ( ! function_exists( 'wi_build_consent_label_html' ) ) {
	/**
	 * Build a consent-checkbox label ("… <a>phrase</a>.") from the translated sentence.
	 *
	 * The sentence is translated as ONE msgid; the link phrase is translated separately. When
	 * the translated sentence contains the translated phrase, that occurrence is wrapped in the
	 * anchor — so a catalog that only holds the joined sentence still gets a real link (this is
	 * the fix for the half-translated label: German sentence + English "I have read and
	 * understood the" prefix). When it does not contain it (translations can word the phrase
	 * differently), we fall back to the two historical split msgids, so no language loses a
	 * translation that only exists in the split form.
	 *
	 * @param string $joined_msgid Full sentence msgid, e.g. "I have read and understood the Privacy Policy".
	 * @param string $link_msgid   Link phrase msgid, e.g. "Privacy Policy".
	 * @param string $url          Target href.
	 * @param string $class_attr   Optional attribute string for the anchor (already escaped).
	 * @return string HTML fragment.
	 */
	function wi_build_consent_label_html( $joined_msgid, $link_msgid, $url, $class_attr = '' ) {
		$link_text = (string) __( $link_msgid, 'webinar-ignition' );
		$sentence  = (string) __( $joined_msgid, 'webinar-ignition' );
		$anchor    = sprintf(
			'<a href="%s" target="_blank" rel="noopener noreferrer"%s>%s</a>',
			esc_url( $url ),
			$class_attr,
			esc_html( $link_text )
		);

		if ( '' !== $link_text && function_exists( 'mb_strrpos' ) ) {
			$pos = mb_strrpos( $sentence, $link_text );
			if ( false !== $pos ) {
				$prefix = mb_substr( $sentence, 0, $pos );
				$suffix = mb_substr( $sentence, $pos + mb_strlen( $link_text ) );
				// Never run the sentence through sprintf(): a translated sentence may contain a
				// literal percent sign, and the anchor is inserted by plain concatenation.
				$label = $prefix . $anchor . $suffix;
				$label = rtrim( $label, ". \t\n\r" );
				return $label . '.';
			}
		}

		// Fallback: the historical split msgids (source: "I have read and understood the").
		$before = (string) __( 'I have read and understood the', 'webinar-ignition' );
		return sprintf( '%s %s.', $before, $anchor );
	}
}

if ( ! function_exists( 'wi_is_builtin_default_privacy_label' ) ) {
	/**
	 * Is this stored label the plugin's own built-in English default?
	 *
	 * The 4.10.16/4.10.17 migrations (inc/class.WebinarignitionUpdates.php) and the HC import
	 * wrote the default label INTO the campaign option while the site language was English, so
	 * every later save kept the English wording frozen for a German (or any) campaign. Compare
	 * the plain text only: a host's own wording keeps its text and is never touched, even when
	 * it carries a link, and only the exact built-in wording is treated as "not set".
	 *
	 * @param string $html Stored label HTML.
	 * @return bool
	 */
	function wi_is_builtin_default_privacy_label( $html ) {
		$text = wp_strip_all_tags( (string) $html );
		$text = trim( preg_replace( '/\s+/', ' ', $text ) );
		if ( '' === $text ) {
			return false;
		}
		$builtins = array(
			'I have read and understood the Privacy Policy.',
			'I have read and understood the Privacy Policy',
			'Have read and understood our Privacy Policy',
		);
		return in_array( $text, $builtins, true );
	}
}

if ( ! function_exists( 'wi_get_default_lp_optin_privacy_policy_html' ) ) {
	/**
	 * Default Privacy Policy checkbox label HTML with a link.
	 *
	 * Uses the WordPress privacy policy URL when set. If the host keeps privacy and imprint on
	 * one page and never assigned it under Settings > Privacy, the same combined page is used —
	 * a participant has to tick this box, so the link behind it must lead somewhere real.
	 * Only when no legal page exists at all does the reserved placeholder URL (filterable) stay,
	 * so the label remains a real anchor and can be replaced in the campaign option later.
	 *
	 * @return string HTML fragment.
	 */
	function wi_get_default_lp_optin_privacy_policy_html() {
		$url = '';
		if ( function_exists( 'get_privacy_policy_url' ) ) {
			$candidate = get_privacy_policy_url();
			if ( is_string( $candidate ) ) {
				$url = trim( $candidate );
			}
		}

		if ( '' === $url && function_exists( 'wi_get_legal_footer_links' ) ) {
			$legal_links = wi_get_legal_footer_links();
			if ( isset( $legal_links['privacy_policy_url'] ) && is_string( $legal_links['privacy_policy_url'] ) ) {
				$url = trim( $legal_links['privacy_policy_url'] );
			}
		}

		$used_placeholder = false;
		if ( '' === $url ) {
			$used_placeholder = true;
			/**
			 * Placeholder href when no WP privacy page is configured yet.
			 *
			 * Must stay an absolute http(s) URL so wp_kses_post keeps the anchor on output.
			 *
			 * @param string $placeholder_url Default reserved TLD placeholder.
			 */
			$url = (string) apply_filters(
				'wi_privacy_policy_missing_url_placeholder',
				'https://wi.invalid/privacy-policy'
			);
		}

		$class_attr = $used_placeholder ? ' class="wi-privacy-policy-url-placeholder"' : '';

		return wi_build_consent_label_html(
			'I have read and understood the Privacy Policy',
			'Privacy Policy',
			$url,
			$class_attr
		);
	}
}

if ( ! function_exists( 'wi_get_lp_optin_privacy_policy_label_html' ) ) {
	/**
	 * Resolves Privacy Policy checkbox label HTML: saved campaign value or default link HTML.
	 *
	 * @param object $webinar_data Campaign settings object.
	 * @return string HTML suitable for wp_kses_post().
	 */
	function wi_get_lp_optin_privacy_policy_label_html( $webinar_data ) {
		$raw = '';
		if ( is_object( $webinar_data ) && isset( $webinar_data->lp_optin_privacy_policy ) ) {
			$raw = trim( (string) $webinar_data->lp_optin_privacy_policy );
		}
		if ( '' !== $raw ) {
			// A stored value that is only the plugin's own built-in English default (written by
			// the 4.10.16/4.10.17 backfill or by a campaign import) must not freeze the label in
			// English for a German campaign — render the translatable default instead. A host's
			// own wording (even with a link) keeps its text and is returned unchanged.
			if ( function_exists( 'wi_is_builtin_default_privacy_label' ) && wi_is_builtin_default_privacy_label( $raw ) ) {
				return wp_kses_post( wi_get_default_lp_optin_privacy_policy_html() );
			}
			return wp_kses_post( $raw );
		}

		return wp_kses_post( wi_get_default_lp_optin_privacy_policy_html() );
	}
}

/**
 * Does this registration have to prove its e-mail address before the thank-you page?
 *
 * Order, unchanged: the campaign's own answer wins ('yes' -> on, 'no' -> off), then the global
 * setting, and only then the default.
 *
 * CHANGED 2026-11-03 (Tobias): the last fallback is 0 (off) again, it was 1 (on) from 2026-10-16.
 * Reason: the admin tab "General" reads the same switch with a default of 0 (inc/menu.php), so a
 * site that never saved that tab showed "off" in the admin while the runtime did the opposite. A
 * never answered switch now means what the admin shows. The one case that always asks for the code
 * is an address that already belongs to a WordPress account, and that case lives in
 * wi_registration_email_verification_required() right below.
 *
 * @param object $webinarData Campaign row.
 * @return bool
 */
function webinarignition_is_email_verification_enabled( $webinarData ) {
	if ( ! empty( $webinarData->email_verification ) ) {
		if ( $webinarData->email_verification === 'no' ) {
			return false;
		}
		if ( $webinarData->email_verification === 'yes' ) {
			return true;
		}
	}

	// 2026-11-03: default 1 (on) -> 0 (off), so the runtime agrees with the admin switch. An
	// explicitly saved 0/1 in the general settings is returned unchanged.
	$webinarignition_email_verification = get_option( 'webinarignition_email_verification', 0 );

	return ( 1 == $webinarignition_email_verification );
}

if ( ! function_exists( 'wi_registration_email_verification_required' ) ) {
	/**
	 * Does this registration have to prove its e-mail address before the lead is created?
	 *
	 * One case always needs the code: the address already belongs to a WordPress account. Then
	 * somebody could be claiming an identity that is not new. Every other address follows the
	 * switch: the campaign answer first ('yes' / 'no'), then the general settings.
	 *
	 * @param object $webinar_data Campaign row.
	 * @param string $email        Address the visitor typed.
	 * @return bool
	 */
	function wi_registration_email_verification_required( $webinar_data, $email = '' ) {
		// A signed-in visitor is already proven: the page never asked them for a code, and a host
		// testing in his own browser must not be sent one. This is the same rule the page data
		// already uses ( `! is_user_logged_in()` ), now on the side that decides.
		if ( is_user_logged_in() ) {
			return false;
		}

		$email = sanitize_email( (string) $email );
		if ( '' !== $email && is_email( $email ) && email_exists( $email ) ) {
			return true;
		}
		return webinarignition_is_email_verification_enabled( $webinar_data );
	}
}


if ( ! function_exists( 'wi_normalize_autoresponder_url' ) ) {
	function wi_normalize_autoresponder_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url || 0 === strcasecmp( $url, 'none' ) ) {
			return 'none';
		}
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			return 'none';
		}
		$validated = esc_url_raw( $url );
		return $validated ? $validated : 'none';
	}
}

if ( ! function_exists( 'wi_private_campaign_field_keys' ) ) {
	/**
	 * #AS: campaign fields that must NEVER reach a participant's browser.
	 *
	 * Two kinds live in here. Secrets (provider keys, tokens) — handing those to every visitor of a
	 * public registration page means handing them to anyone. And the host's own agent conversation
	 * (`wi_agent_thread_json`), which is his private working material, word for word.
	 *
	 * Every key on this list was checked against the shipped participant JavaScript first: none of
	 * them is read there. `node_socket_token` deliberately is NOT on the list — the participant
	 * browser really does need it to reach the realtime relay, and it travels as its own top-level
	 * entry, not inside the campaign record.
	 *
	 * The 100ms room codes are the third kind: they are not secrets in the API-key sense, they are
	 * *entry*. A 100ms room code is enough to join that room in the role it was minted for, so
	 * `admin_meeting_code` in a public page source lets any visitor walk into the host's own room
	 * with broadcaster rights, and `attendee_meeting_code` lets one in without ever registering.
	 * The room partial reads both server-side and already picks between them by host context
	 * (`webinar-live-video-content-hunderedms.php`) — nothing in the shipped JavaScript reads
	 * either, so removing them from the browser copy costs the journey nothing. Measured on the
	 * public registration page of campaign 221: both codes were present, twice each.
	 *
	 * `hundered_ms_management_token_webinar` is the per-webinar management token — empty on our
	 * staging, but set on a configured install, which is exactly why it belongs here rather than
	 * waiting for a customer to prove it.
	 *
	 * The launch kit (4.17.207) is the fourth kind and the same mistake as the agent thread:
	 * material written FOR the host, not for his visitors. `wi_launch_kit_json` holds the four
	 * invitation emails and the full teleprompter script; `wi_launch_kit_pending_json` holds the
	 * facts they are about to be written from, including the host's own request word for word.
	 * Measured on the public registration page of campaign 286 before this: `wi_launch_kit_json`
	 * twice in the page source, and with it the "last call" email nobody had sent yet and the
	 * talk nobody had given yet. Nothing in the shipped participant JavaScript reads either key.
	 *
	 * @return array<int,string>
	 */
	function wi_private_campaign_field_keys() {
		return apply_filters(
			'webinarignition_private_campaign_field_keys',
			array(
				'wi_agent_thread_json',
				'wi_launch_kit_json',
				'wi_launch_kit_pending_json',
				'video_sdk_api_key',
				'video_sdk_secret_key',
				'video_sdk_token',
				'hundered_ms_token',
				'hundered_ms_management_token_webinar',
				'admin_meeting_code',
				'attendee_meeting_code',
				'stripe_secret_key',
				'twilio_token',
				'fb_secret',
				'csv_key',
				'paid_code',
				'custom_registration_pages',
				// #AS-40036 (2026-11-23): the two console registration tokens. They were the key of
				// the 9.8 chain: whoever read them from the public registration page could open the
				// register form and create a webinarignition_host account with any e-mail. The
				// registration is closed; the tokens stay private anyway, because a future route
				// that reads them must never find them in a browser again.
				'host_presenters_url',
				'support_stuff_url',
			)
		);
	}
}

if ( ! function_exists( 'wi_ar_url_is_deliverable' ) ) {
	/**
	 * #AS (2026-11-23): may this autoresponder URL receive the leads of a webinar?
	 *
	 * The URL is where every lead of one webinar is posted, so it is the one place where a wrong
	 * value moves somebody else's data. A private, local or loopback target is refused here; the
	 * lead sender additionally uses `wp_safe_remote_post`, so a value that slipped past an older
	 * save is still not fetched.
	 *
	 * Existing customers whose autoresponder really lives inside their own network keep their
	 * setup with one line:
	 *
	 *     add_filter( 'wi_ar_url_allow_private', '__return_true' );
	 *
	 * @param string $url Autoresponder form action URL.
	 * @return bool True when empty (no target) or when the address is a public http(s) URL.
	 */
	function wi_ar_url_is_deliverable( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return true;
		}
		$allow_private = (bool) apply_filters( 'wi_ar_url_allow_private', false, $url );
		if ( ! $allow_private ) {
			if ( ! wp_http_validate_url( $url ) ) {
				return false;
			}
			// Measured 2026-11-23: wp_http_validate_url() lets `http://localhost/hook` through,
			// because it only inspects IP addresses. A host without a dot, or with one of the
			// local suffixes, is the same internal target with a name instead of a number.
			$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			if ( '' === $host || false === strpos( $host, '.' ) ) {
				return false;
			}
			foreach ( array( '.local', '.internal', '.localhost', '.home.arpa', '.lan' ) as $suffix ) {
				if ( substr( $host, -strlen( $suffix ) ) === $suffix ) {
					return false;
				}
			}

			return true;
		}
		// The filter widens the rule to a well formed http(s) URL, never to javascript: or data:.
		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );

		return in_array( $scheme, array( 'http', 'https' ), true ) && '' !== (string) wp_parse_url( $url, PHP_URL_HOST );
	}
}

if ( ! function_exists( 'wi_campaign_lists_user' ) ) {
	/**
	 * #AS-40036 (2026-11-23): is this e-mail on the campaign's own host or support list?
	 *
	 * One place for the question, because three callers ask it: the console router, the console
	 * flags and the CTA reload. Before this, support access was granted by the role name alone,
	 * so a helper of one campaign could open the console of every other campaign.
	 *
	 * Lives in this always loaded file on purpose: `wi-frontend-functions.php` is only included on
	 * frontend requests, and an AJAX call is not one, so a helper defined there cannot be used by
	 * an AJAX handler.
	 *
	 * @param object $webinar_data Campaign record.
	 * @param string $email        User e-mail.
	 * @param string $kind         'host' or 'support'.
	 * @return bool
	 */
	function wi_campaign_lists_user( $webinar_data, $email, $kind = 'host' ) {
		if ( ! is_object( $webinar_data ) ) {
			return false;
		}
		$email = sanitize_email( (string) $email );
		if ( '' === $email ) {
			return false;
		}
		$is_host = ( 'host' === $kind );
		$count   = isset( $webinar_data->{ $is_host ? 'host_member_count' : 'support_staff_count' } )
			? (int) $webinar_data->{ $is_host ? 'host_member_count' : 'support_staff_count' }
			: 0;
		$prefix  = $is_host ? 'host_member_email_' : 'member_email_';
		for ( $x = 1; $x <= $count; $x++ ) {
			$key = $prefix . $x;
			if ( ! empty( $webinar_data->{$key} ) && $email === $webinar_data->{$key} ) {
				return true;
			}
		}

		return false;
	}
}

if ( ! function_exists( 'wi_strip_private_campaign_fields' ) ) {
	/**
	 * #AS: remove the fields above from a campaign record before it is handed to the browser.
	 *
	 * Deliberately a removal list, not an allow list: the participant pages read dozens of fields
	 * off this record, and an allow list built without measuring every one of them would break the
	 * registration, the room or the replay. This closes the leak without touching anything the
	 * journey depends on. Narrowing it to an allow list stays worth doing — separately, measured.
	 *
	 * @param object|array|null $record Campaign record as it would go out.
	 * @return object|array|null Same shape, minus the private fields.
	 */
	function wi_strip_private_campaign_fields( $record ) {
		if ( empty( $record ) ) {
			return $record;
		}
		$keys = wi_private_campaign_field_keys();
		if ( is_object( $record ) ) {
			$clone = clone $record;
			foreach ( $keys as $key ) {
				if ( isset( $clone->$key ) || property_exists( $clone, $key ) ) {
					unset( $clone->$key );
				}
			}
			if ( isset( $clone->wi_100ms_language_streams ) ) {
				$clone->wi_100ms_language_streams = wi_strip_private_stream_codes( $clone->wi_100ms_language_streams );
			}
			// #FUND-HANDTEST (2026-09-29): this is the ONE place every campaign record passes
			// before it is handed to a browser (all `'webinar' => …` localizes call it), so the
			// one-click token in its CTA markup is made safe HERE — resolved for this request's
			// participant or emptied, never left as the `{WI_AT}` template. See
			// wi_cta_localized_record_secure_wi_at() (inc/callback.php).
			if ( function_exists( 'wi_cta_localized_record_secure_wi_at' ) ) {
				$clone = wi_cta_localized_record_secure_wi_at( $clone );
			}
			return $clone;
		}
		if ( is_array( $record ) ) {
			foreach ( $keys as $key ) {
				unset( $record[ $key ] );
			}
			if ( isset( $record['wi_100ms_language_streams'] ) ) {
				$record['wi_100ms_language_streams'] = wi_strip_private_stream_codes( $record['wi_100ms_language_streams'] );
			}
			if ( function_exists( 'wi_cta_localized_record_secure_wi_at' ) ) {
				$record = wi_cta_localized_record_secure_wi_at( $record );
			}
			return $record;
		}
		return $record;
	}
}

if ( ! function_exists( 'wi_campaign_option_never_autoloads' ) ) {
	/**
	 * A campaign record must never ride along on every page view.
	 *
	 * `webinarignition_campaign_<id>` is created by `add_option( $name, '' )` — empty. WordPress
	 * decides the autoload value at that moment, sees a tiny value and says "autoload". The record
	 * is filled in afterwards by `update_option()`, which does NOT revisit that decision. So a
	 * campaign that grows to 140 KB keeps being loaded into memory on every single request for the
	 * rest of its life, admin and participant alike.
	 *
	 * Measured on staging before this filter: 6.25 MB of autoloaded options, of which 5.77 MB
	 * (92.3%) were 68 campaign records. Nothing needs them in bulk — every read in the plugin is
	 * `get_option( 'webinarignition_campaign_' . $id )` for one known id, and nothing anywhere
	 * walks `wp_load_alloptions()`.
	 *
	 * The filter is WordPress 6.6+; on older cores it simply never fires and the behaviour is
	 * unchanged. Existing rows are corrected once in `inc/migrations.php`.
	 *
	 * @param string|bool|null $autoload Autoload value WordPress has settled on so far.
	 * @param string           $option   Option name.
	 * @return string|bool|null False for campaign records, untouched otherwise.
	 */
	function wi_campaign_option_never_autoloads( $autoload, $option ) {
		if ( is_string( $option ) && 0 === strpos( $option, 'webinarignition_campaign_' ) ) {
			return false;
		}
		return $autoload;
	}
}
add_filter( 'wp_default_autoload_value', 'wi_campaign_option_never_autoloads', 10, 2 );

if ( ! function_exists( 'wi_lead_confirmed_option_never_autoloads' ) ) {
	/**
	 * The same mistake one row per registrant: a confirmation flag on every page view.
	 *
	 * `webinarignition_lead_confirmed_<lead id>` is one boolean per registrant, written by
	 * `update_option()` on signup and on confirm. WordPress autoloads it, so the set grows by one
	 * row per registration and is read into memory on every single request for the life of the
	 * site — including every participant page view, where all but one of the flags are irrelevant.
	 *
	 * Measured on this staging before this filter: 748 of the site's 1877 autoloaded options were
	 * these flags — 26 KB carried into memory on every request, and 174 of them belonged to
	 * registrants who no longer exist.
	 *
	 * Nothing needs them in bulk. All eight read sites are
	 * `get_option( 'webinarignition_lead_confirmed_' . $lead_id )` for one known registrant
	 * (thank-you, room, replay, evergreen dispatch, auto mail schedule), and nothing anywhere
	 * walks `wp_load_alloptions()` for this prefix.
	 *
	 * The filter is WordPress 6.6+; on older cores it never fires and behaviour is unchanged.
	 * Existing rows are corrected once in `inc/migrations.php`.
	 *
	 * @param string|bool|null $autoload Autoload value WordPress has settled on so far.
	 * @param string           $option   Option name.
	 * @return string|bool|null False for registrant confirmation flags, untouched otherwise.
	 */
	function wi_lead_confirmed_option_never_autoloads( $autoload, $option ) {
		if ( is_string( $option ) && 0 === strpos( $option, 'webinarignition_lead_confirmed_' ) ) {
			return false;
		}
		return $autoload;
	}
}
add_filter( 'wp_default_autoload_value', 'wi_lead_confirmed_option_never_autoloads', 10, 2 );

if ( ! function_exists( 'wi_strip_private_stream_codes' ) ) {
	/**
	 * #AS: the same room codes again, one level deeper.
	 *
	 * On a multilingual webinar each language stream carries its own `hms_admin_code` /
	 * `hms_attendee_code`, and the removal list above only unsets top-level keys — so the top-level
	 * copy went away while the per-language copy kept shipping. Measured on the public registration
	 * page of campaign 174 after the first fix: field name `admin_meeting_code` 0 hits, the code
	 * value itself still 2, inside `wi_100ms_language_streams`. Searching for the value rather than
	 * the field name is what surfaced it.
	 *
	 * The label / language_code / room_id stay: they are what a language switcher legitimately
	 * needs, and a room id without a code is not an entry ticket. The room builds its embed URLs
	 * server-side (`wi_100ms_get_language_streams_for_embed`), so it never reads these from the
	 * browser copy.
	 *
	 * @param mixed $streams Language stream list as stored on the campaign.
	 * @return mixed Same shape, minus the join codes.
	 */
	function wi_strip_private_stream_codes( $streams ) {
		if ( ! is_array( $streams ) ) {
			return $streams;
		}
		foreach ( $streams as $index => $stream ) {
			if ( is_array( $stream ) ) {
				unset( $stream['hms_admin_code'], $stream['hms_attendee_code'] );
				$streams[ $index ] = $stream;
			} elseif ( is_object( $stream ) ) {
				$stream = clone $stream;
				unset( $stream->hms_admin_code, $stream->hms_attendee_code );
				$streams[ $index ] = $stream;
			}
		}
		return $streams;
	}
}

function webinarignition_parse_registration_page_data( $webinarId, $rawWebinarData ) {
	$webinarId = absint( $webinarId );
	if ( ! $webinarId && ! empty( $rawWebinarData->id ) ) {
		$webinarId = absint( $rawWebinarData->id );
	}
	$w = $rawWebinarData;

	if ( ! empty( $w->paid_status ) ) :
		// paid_code kann bei paid_status='paid' fehlen (Altbestand/Import) — sonst
		// "Undefined property: stdClass::$paid_code" auf jeder Paid-TY-Seite (gemessen 2026-09-19).
		$paidCode = ( 'paid' === $w->paid_status && ! empty( $w->paid_code ) ) ? '&' . urlencode( (string) $w->paid_code ) : '';
	else :
		$paidCode = '';
	endif;

	$webinarUrl = webinarignition_fixPerma();

	if ( ! empty( $w->webinar_url ) ) {
		$webinarUrl = webinarignition_fixPerma( false, $w->webinar_url );
	} elseif ( ! empty( $w->webinar_id ) ) {
		$webinarUrl = webinarignition_fixPerma( $w->webinar_id );
	}

	$thankYouPageUrl = '';
	if ( function_exists( 'wi_url_thankyou_base_for_auto_register' ) ) {
		$thankYouPageUrl = wi_url_thankyou_base_for_auto_register( $w );
	} elseif ( class_exists( 'WebinarignitionManager' ) ) {
		$thankYouPageUrl = WebinarignitionManager::webinarignition_get_permalink( $w, 'thank_you' );
	}
	if ( '' === (string) $thankYouPageUrl ) {
		if ( ! empty( $w->ty_url ) ) {
			$thankYouPageUrl = webinarignition_fixPerma( false, $w->ty_url );
		} elseif ( ! empty( $w->webinar_permalink ) ) {
			$thankYouPageUrl = webinarignition_fixPerma( false, $w->webinar_permalink );
		} else {
			$thankYouPageUrl = webinarignition_fixPerma();
		}
		$thankYouPageUrl = $thankYouPageUrl . ( ( strpos( $thankYouPageUrl, '?' ) !== false ) ? '&' : '?' ) . 'confirmed' . $paidCode;
	} elseif ( '' !== (string) $paidCode ) {
		$thankYouPageUrl .= ( ( strpos( $thankYouPageUrl, '?' ) !== false ) ? '&' : '?' ) . ltrim( $paidCode, '&?' );
	}

	$useCustomThankYouUrl = false;
	if ( isset( $w->custom_ty_url_state ) && $w->custom_ty_url_state === 'show' && ! empty( $w->custom_ty_url ) ) {
		$useCustomThankYouUrl = true;
		$thankYouPageUrl      = $w->custom_ty_url;
	}

	if ( webinarignition_is_auto( $w ) ) {
		$scheduleType = $w->lp_schedule_type;
		if ( ! empty( $scheduleType ) && ! in_array( $w->lp_schedule_type, array( 'fixed', 'delayed' ) ) ) {
			$scheduleType          = 'custom';
			$customScheduleMaxTime = webinarignition_get_cs_max_time( $w );
		}
	}

	$custom_thankyou_page_url = '';

	$is_webinar_protected = function_exists( 'wi_is_webinar_id_protected' ) && wi_is_webinar_id_protected();
	$webinarIdUrl = $is_webinar_protected ? (isset($rawWebinarData->hash_id) ? $rawWebinarData->hash_id : '') : $webinarId;

	if ( class_exists( 'WebinarignitionManager' ) ) {
		$custom_thankyou_page_url = WebinarignitionManager::webinarignition_get_permalink( $rawWebinarData, 'thank_you' );
	}

	$current_locale = determine_locale();

	if ( class_exists( 'WebinarignitionManager' ) && ! empty( $rawWebinarData ) ) {
		WebinarignitionManager::webinarignition_set_locale( $rawWebinarData );
		$current_locale = determine_locale();
	}

	$parsed = array(
		'webinarId'                 => $webinarId,
		'webinarType'               => webinarignition_is_auto( $rawWebinarData ) ? 'evergreen' : 'live',
		'ajaxUrl'                   => admin_url( 'admin-ajax.php' ),
		// Used by registration-page.js AJAX (same action as window.WEBINARIGNITION.nonce on legacy TY).
		'nonce'                     => wp_create_nonce( 'webinarignition_ajax_nonce' ),
		'webinarUrl'                => $webinarUrl,
		'liveJoinRoomBase'          => ( function () use ( $w, $webinarUrl ) {
			if ( isset( $w->ty_webinar_url ) && 'custom' === (string) $w->ty_webinar_url && ! empty( $w->ty_werbinar_custom_url ) ) {
				return esc_url_raw( (string) $w->ty_werbinar_custom_url );
			}
			if ( function_exists( 'wi_resolve_webinar_room_base_url' ) ) {
				$_wi_room = wi_resolve_webinar_room_base_url( $w );
				if ( '' !== (string) $_wi_room ) {
					return esc_url_raw( $_wi_room );
				}
			}
			if ( class_exists( 'WebinarignitionManager' ) ) {
				$_wi_room = WebinarignitionManager::webinarignition_get_permalink( $w, 'webinar' );
				if ( '' !== (string) $_wi_room ) {
					return esc_url_raw( $_wi_room );
				}
			}
			return esc_url_raw( (string) $webinarUrl );
		} )(),
		'custom_thankyou_page_url'  => $custom_thankyou_page_url,
		'custom_webinar_page_url'   => '',
		// This is the registration page url, to get the event/webinar page url, just append &live to it later (and the lid of course).
		'thankYouPageUrl'           => $thankYouPageUrl,
		'skipThankYouPage'          => false, // skip_ty_page setting removed in 4.09.0
		'useCustomThankYouUrl'      => $useCustomThankYouUrl,
		'arUrl'                     => function_exists( 'wi_normalize_autoresponder_url' ) ? wi_normalize_autoresponder_url( $w->ar_url ?? '' ) : ( ! empty( $w->ar_url ) ? $w->ar_url : 'none' ),
		// #AS4: the paid code is the access gate (?<code> unlocks a paid webinar), so it only goes to
		// the browser when the webinar is actually paid — the same condition the server already uses
		// above and in WebinarignitionPowerupsShortcodes. Free campaigns carry a generated code too;
		// shipping it on every public registration page handed it out for nothing.
		'paidCode'                  => ( isset( $w->paid_status ) && 'paid' === $w->paid_status && ! empty( $rawWebinarData->paid_code ) ) ? $rawWebinarData->paid_code : '',
		'isPaidWebinar'             => isset( $w->paid_status ) && $w->paid_status === 'paid',
		'isSigningUpWithFB'         => false,
		'fbUserData'                => array(),
		'paymentProvider'           => webinarignition_determinePaymentProvider( $rawWebinarData ),
		'scheduleType'              => ! empty( $scheduleType ) ? $scheduleType : '',
		'leadDeviceInfo'            => array(),
		'userIp'                    => isset( $_SERVER['REMOTE_ADDR'] ) ? filter_var( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ), FILTER_VALIDATE_IP ) : null,
		'emailVerificationEnabled'  => ( ! is_user_logged_in() ) ? webinarignition_is_email_verification_enabled( $w ) : false,
		'translations' => array(
			'ar_modal_head'         => __( 'Autoresponder (AR) data submitted!', 'webinar-ignition' ),
			'ar_modal_body'         => __( 'If everything went well, the data should be in your autoresponder list. Check your autoresponder list to confirm.', 'webinar-ignition' ),
			'done'                  => __( 'Done', 'webinar-ignition' ),
			'verify_email_btn'      => __( 'Confirm code', 'webinar-ignition' ),
			'verify_email_text'     => __( 'Please enter the code. It was sent to your email.', 'webinar-ignition' ),
			'wrong_code_text'       => __( 'The entered code is incorrect.', 'webinar-ignition' ),
			'verify_email'          => esc_html__( 'Please enter a valid email address', 'webinar-ignition' ),
			'email_required'        => esc_html__( 'Email required', 'webinar-ignition' ),
			'payment_unavailable'   => esc_html__( 'Payment is not ready yet. Please reload the page and try again.', 'webinar-ignition' ),
			'email_real_access'     => esc_html__( 'Please use a real email address for your webinar access.', 'webinar-ignition' ),
			'disposable_email_message' => esc_html__( 'Please use a real email address. Temporary email services are not allowed.', 'webinar-ignition' ),
			'bot_submission'        => esc_html__( 'This could be a bot registration, please open the link in the mail in a different browser.', 'webinar-ignition' ),
			'current_locale'        => $current_locale,
		),

		// This is for values only used in live webinars.
		'live'                 => array(
			'webinar_switch'   => ! empty( $rawWebinarData->webinar_switch ) ? $rawWebinarData->webinar_switch : '',
		),

		// This is for values only used in evergreen webinars.
		'evergreen'            => array(
			'schedules' => array(
				'custom'  => array(
					'maxTime' => ! empty( $customScheduleMaxTime ) ? $customScheduleMaxTime : '',
				),
				'fixed'   => array(),
				'delayed' => array(),
			),
			'skip_instant_acces_confirm_page' => true, // always skip TY for instant_access since 4.09.0
		),
	);

	$wi_gdpr_vis = isset( $rawWebinarData->gdpr_field_visibility ) ? sanitize_key( (string) $rawWebinarData->gdpr_field_visibility ) : 'eu_only';
	if ( ! in_array( $wi_gdpr_vis, array( 'always', 'eu_only', 'never' ), true ) ) {
		$wi_gdpr_vis = 'eu_only';
	}
	$parsed['gdpr_field_visibility'] = $wi_gdpr_vis;
	$parsed['webinar_timezone_identifier'] = ! empty( $rawWebinarData->webinar_timezone ) ? (string) $rawWebinarData->webinar_timezone : '';
	$parsed['eu_tz_identifiers']     = function_exists( 'webinarignition_get_privacy_timezone_identifier_list' )
		? webinarignition_get_privacy_timezone_identifier_list()
		: ( function_exists( 'webinarignition_get_eu_timezone_identifier_list' ) ? webinarignition_get_eu_timezone_identifier_list() : array() );

	// Ownership (P-A, THEMA-wi-wp-standard-sprache): the set_locale() above armed the campaign
	// locale for the duration of this data build so the participant-facing JS strings are
	// translated in the campaign language. Restore here — otherwise the arm stays on the global
	// stack and leaks the campaign language into the page chrome (measured: <html lang> + theme
	// followed a later block's campaign language on multi-language pages). The translated strings
	// above are already captured; this only puts the request locale back.
	if ( class_exists( 'WebinarignitionManager' ) ) {
		WebinarignitionManager::webinarignition_restore_locale( $rawWebinarData );
	}

	return $parsed;
}


/**
 * WEBINAR-TITEL UND GASTGEBER (Tobias 2026-08-06, Entscheidung): "pruefen dass Host und Titel
 * gefuellt ist". Beide Werte stehen auf Teilnehmer-Oberflaechen. Leer heisst dort nicht "kein
 * Name" — es weckt die Platzhalter-Anleitung, die fuer den Gastgeber im Backend gedacht war:
 * die Danke-Seite schreibt dem Teilnehmer "Host: Your host"
 * (inc/lp/partials/thank_you_page/ty-ticket-host.php), Bestaetigungsmail und alle fuenf
 * Erinnerungen schreiben "Hosts:" und dahinter nichts
 * (inc/class.WebinarignitionEmailManager.php), und wer so eine Kampagne klont, bekommt den
 * abgebrochenen Satz "Du bist eingeladen, gemeinsam mit" (inc/callback2.php).
 *
 * Das Anlegen ist seit 2026-08-05 verriegelt (WI_Capability_Kernel, "WER HAELT DAS WEBINAR").
 * Diese Funktion ist derselbe Riegel fuer das AENDERN, den es dort noch nicht gab.
 *
 * DER RIEGEL GREIFT NUR BEIM TATSAECHLICH GELEERTEN FELD, nicht bei jedem leeren Wert.
 * Gemessen auf Staging am 2026-08-06: von 209 Kampagnen tragen 6 schon heute keinen Gastgeber
 * und 2 keinen Titel. Das Uebersichtsformular speichert alle Felder in EINEM Zug — ein Riegel,
 * der jeden leeren Wert ablehnt, koennte an diesen Kampagnen also keine einzige andere
 * Einstellung mehr speichern, bis der Name nachgetragen ist. Ob ein Gastgeber dazu gezwungen
 * wird, ist eine Produktentscheidung und gehoert nicht hierher. Dieser Riegel verhindert nur,
 * dass NEUE leere Faelle entstehen.
 *
 * @param array $posted Posted values keyed like the campaign fields.
 * @param mixed $stored Stored campaign object. Anything else means nothing can be judged.
 * @return array<string,string> field key => plain label. Empty array = the save may pass.
 */
function wi_required_campaign_identity_emptied( $posted, $stored ) {
	$emptied = array();
	if ( ! is_array( $posted ) || ! is_object( $stored ) ) {
		return $emptied;
	}
	// Same msgids the agent already uses for these two fields (humanize_changed_fields in
	// inc/wi-capability-kernel.php), so no catalog entry is orphaned by adding this.
	$required = array(
		'webinarURLName2' => __( 'Webinar title', 'webinar-ignition' ),
		'webinar_host'    => __( 'Host name', 'webinar-ignition' ),
	);
	foreach ( $required as $key => $label ) {
		// A save that does not carry the field at all is not judged: the dashboard form posts
		// both every time, but other callers legitimately touch one single setting.
		//
		// DERSELBE SCHLUESSEL, DEN DIE SCHREIBSCHLEIFE SCHREIBT (Prueferbefund 2026-08-06):
		// tool_update_settings() in inc/wi-capability-kernel.php normalisiert jeden Feldnamen
		// erst mit sanitize_key() und schreibt dann. Ein buchstabengenauer Vergleich liess
		// darum `Webinar_Host`, `WEBINAR_HOST` und `webinar_host ` durch — nach sanitize_key()
		// landen alle drei im Feld `webinar_host`, und der Gastgebername einer laufenden
		// Kampagne war leer. Deshalb wird normalisiert gegen normalisiert verglichen. Nur die
		// eine Seite zu normalisieren reicht nicht: sanitize_key( 'webinarURLName2' ) ergibt
		// `webinarurlname2`, das Uebersichtsformular postet aber die Grossschreibung.
		$needle  = sanitize_key( $key );
		$carried = false;
		$new     = '';
		foreach ( $posted as $posted_key => $posted_value ) {
			if ( sanitize_key( (string) $posted_key ) !== $needle ) {
				continue;
			}
			// Mehrere Schreibweisen in einem Zug: die Schleife dort schreibt sie der Reihe
			// nach, der letzte Wert bleibt stehen. Genau den beurteilen wir.
			$carried = true;
			$new     = is_scalar( $posted_value ) ? trim( (string) $posted_value ) : '';
		}
		if ( ! $carried || '' !== $new ) {
			continue;
		}
		$old = isset( $stored->{$key} ) ? trim( (string) $stored->{$key} ) : '';
		if ( '' === $old ) {
			continue;
		}
		$emptied[ $key ] = $label;
	}

	return $emptied;
}

/**
 * The one sentence a host reads when wi_required_campaign_identity_emptied() found something.
 * Shared by the dashboard save and the agent tool so both say the same thing.
 *
 * @param array<string,string> $emptied Output of wi_required_campaign_identity_emptied().
 * @return string
 */
function wi_required_campaign_identity_message( $emptied ) {
	return sprintf(
		/* translators: %s: comma separated field names, for example "Webinar title, Host name". */
		__( 'Please fill in: %s. Left empty, your registrants see placeholder text instead of a name on the thank-you page and in every reminder email.', 'webinar-ignition' ),
		implode( ', ', array_values( (array) $emptied ) )
	);
}

/**
 * One short sentence per offending field, for the line the host reads directly AT the field.
 * The summary sentence above names the reason once; this one only says which field is meant.
 *
 * @param array<string,string> $emptied Output of wi_required_campaign_identity_emptied().
 * @return array<string,string> field key => sentence.
 */
function wi_required_campaign_identity_field_notes( $emptied ) {
	$notes = array();
	foreach ( (array) $emptied as $key => $label ) {
		$notes[ $key ] = sprintf(
			/* translators: %s: field name, for example "Host name". */
			__( '%s cannot be empty.', 'webinar-ignition' ),
			$label
		);
	}

	return $notes;
}

// ARRAY TO OBJECT FUNCTION::
function webinarignition_array_to_object( $array ) {
	$obj = new stdClass();
	foreach ( $array as $k => $v ) {
		if ( is_array( $v ) ) {
			$obj->{$k} = $v; // RECURSION
		} else {
			$obj->{$k} = $v;
		}
	}

	return $obj;
}

// Timezone UTC To Abrv.
function webinarignition_utc_to_abrc( $utc ) {
	switch ( $utc ) {
		case '-12':
			return 'Y';
		case '-11':
			return 'SST';
		case '-10':
			return 'CKT';
		case '-930':
			return 'MART';
		case '-9':
			return 'AKST';
		case '-8':
			return 'PST';
		case '-7':
			return 'MST';
		case '-6':
			return 'CST';
		case '-5':
			return 'EST';
		case '-430':
			return 'VST';
		case '-330':
			return 'NST';
		case '-3':
			return 'SRT';
		case '-2':
			return 'O';
		case '-1':
			return 'EGT';
		case '0':
			return 'GMT';
		case '+1':
			return 'CET';
		case '+2':
			return 'CAT';
		case '+3':
			return 'EAT';
		case '+330':
			return 'IST';
		case '+4':
			return 'AST';
		case '+430':
			return 'AFT';
		case '+5':
			return 'PKT';
		case '+530':
			return 'IST';
		case '+545':
			return 'NPT';
		case '+6':
			return 'BTT';
		case '+630':
			return 'MMT';
		case '+7':
			return 'ICT';
		case '+8':
			return 'HKT';
		case '+845':
			return 'ACWST';
		case '+9':
			return 'JST';
		case '+930':
			return 'ACST';
		case '+10':
			return 'PGT';
		case '+1030':
			return 'LHST';
		case '+11':
			return 'VUT';
		case '+1130':
			return 'NFT';
		case '+12':
			return 'MHT';
		case '+1245':
			return 'CHAST';
		case '+13':
			return 'WST';
		case '+14':
			return 'LINT';
	}//end switch
}


add_filter( 'cron_schedules', 'webinarignition_cron_add_five_minutes' );
function webinarignition_cron_add_five_minutes( $schedules ) {

	$schedules['five_minutes'] = array(
		'interval' => 300,
		'display'  => 'Once Every Five Minutes',
	);

	return $schedules;
}


add_action( 'webinarignition_cron_hook', 'webinarignition_cron_exec' );

function webinarignition_cron_exec() {
	if ( function_exists( 'wi_cron_record_last_run' ) ) {
		wi_cron_record_last_run();
	}
	include_once WEBINARIGNITION_PATH . 'inc/schedule_notifications.php';
	if ( function_exists( 'wi_mail_batch_run_due_in_request' ) ) {
		wi_mail_batch_run_due_in_request();
	}
}
add_action( 'webinarignition_daily_hook', 'run_on_date_change' );

function run_on_date_change() {
    global $wpdb;

    // Get the table name
    $table_db_name = $wpdb->prefix . 'webinarignition';

    // Get all entries from the table
    $webinars = $wpdb->get_results( "SELECT ID FROM {$table_db_name}", ARRAY_A );

    // Loop through and update each option to an empty value
    if ( ! empty( $webinars ) ) {
        foreach ( $webinars as $webinar ) {
            $webinar_id = $webinar['ID'];
            update_option( 'webinar_data_restricted_mails' . $webinar_id, array() );
        }
    }
}


if ( ! wp_next_scheduled( 'webinarignition_cron_hook' ) ) {
	wp_schedule_event( time(), 'five_minutes', 'webinarignition_cron_hook' );
}



function webinarignition_get_text_color_from_bg_color( $hex_color ) {
	$hexCode = ltrim( $hex_color, '#' );

	if ( strlen( $hexCode ) == 3 ) {
		$hexCode_array = str_split( $hexCode );
		$hexCode = $hexCode_array[0] . $hexCode_array[0] . $hexCode_array[1] . $hexCode_array[1] . $hexCode_array[2] . $hexCode_array[2];
	}
	$hex_color = '#' . $hexCode;

	$r = hexdec( substr( $hex_color, 1, 2 ) );
	$g = hexdec( substr( $hex_color, 3, 2 ) );
	$b = hexdec( substr( $hex_color, 5, 2 ) );
	$yiq = ( ( $r * 299 ) + ( $g * 587 ) + ( $b * 114 ) ) / 1000;
	$text_color = ( $yiq >= 198 ) ? 'black' : 'white';

	return $text_color;
}

function webinarignition_get_hover_color_from_bg_color( $hex_color ) {
	$hexCode = ltrim( $hex_color, '#' );

	if ( strlen( $hexCode ) == 3 ) {
		$hexCode = $hexCode[0] . $hexCode[0] . $hexCode[1] . $hexCode[1] . $hexCode[2] . $hexCode[2];
	}

	$hoverCode = array_map( 'hexdec', str_split( $hexCode, 2 ) );

	$adjustPercent = -0.08;
	foreach ( $hoverCode as & $color ) {
		$adjustableLimit = $adjustPercent < 0 ? $color : 255 - $color;
		$adjustAmount = ceil( $adjustableLimit * $adjustPercent );

		$color = str_pad( dechex( $color + $adjustAmount ), 2, '0', STR_PAD_LEFT );
	}

	$hover_color = '#' . implode( $hoverCode );

	return $hover_color;
}

add_action( 'webinarignition_delete_logs_db_cron_hook', 'webinarignition_delete_logs_db_cron_exec' );

function webinarignition_delete_logs_db_cron_exec() {

	if ( get_option( 'webinarignition_auto_clean_log_db' ) ) {
		WebinarIgnition_Logs::webinarignition_deleteOldLogs();
	}
}


if ( ! wp_next_scheduled( 'webinarignition_delete_logs_db_cron_hook' ) ) {
	wp_schedule_event( time(), 'daily', 'webinarignition_delete_logs_db_cron_hook' );
}


register_deactivation_hook( __FILE__, 'webinarignition_deactivate_delete_logs_cron' );

function webinarignition_deactivate_delete_logs_cron() {
	$timestamp = wp_next_scheduled( 'webinarignition_delete_logs_db_cron_hook' );
	wp_unschedule_event( $timestamp, 'webinarignition_delete_logs_db_cron_hook' );
}


if ( ! defined( 'WEBINAR_IGNITION_DISABLE_LOGIN_ON_REGISTER' ) || WEBINAR_IGNITION_DISABLE_LOGIN_ON_REGISTER !== true ) {

	/**
	 * Redefine "webinarignition_new_user_notification" to send login details to user
	 *
	 * @param $user_id
	 * @param string $plaintext_pass
	 */
	if ( ! function_exists( 'webinarignition_new_user_notification' ) ) {
		function webinarignition_new_user_notification( $user_id, $plaintext_pass = '' ) {
			$user = new WP_User( $user_id );

			$user_login = stripslashes( $user->user_login );
			$user_email = stripslashes( $user->user_email );

			$message = sprintf(
				/* translators: %s: blog name */
				__( 'New user registration on your blog %s:', 'webinar-ignition' ),
				get_option( 'blogname' )
			) . "\r\n\r\n";
			/* translators: %s: username */
			$message .= sprintf( __( 'Username: %s', 'webinar-ignition' ), $user_login ) . "\r\n\r\n";
			/* translators: %s: user email address */
			$message .= sprintf( __( 'E-mail: %s', 'webinar-ignition' ), $user_email ) . "\r\n";

			/* translators: %s: blog name */
			@wp_mail( get_option( 'admin_email' ), sprintf( __( '[%s] New User Registration', 'webinar-ignition' ), get_option( 'blogname' ) ), $message );

			if ( empty( $plaintext_pass ) ) {
				return;
			}

			// #AS-40414b (2026-11-23): this is a PLAIN-TEXT mail (wp_mail default), so the HTML
			// escaping showed up in the host's inbox as "Here&#039;s how to log in". Escaping is
			// for HTML, and nothing here is printed into HTML.
			/* translators: %s: user's display name */
			$message = sprintf( __( 'Hi %s,', 'webinar-ignition' ), $user->display_name ) . "\r\n\r\n";
			/* translators: %s: blog name */
			$message .= sprintf( __( 'Welcome to %s! Here\'s how to log in:', 'webinar-ignition' ), get_option( 'blogname' ) ) . "\r\n\r\n";
			$message .= wp_login_url() . "\r\n";
			/* translators: %s: user's login name */
			$message .= sprintf( __( 'Username: %s', 'webinar-ignition' ), $user_login ) . "\r\n";
			/* translators: %s: user's password */
			$message .= sprintf( __( 'Password: %s', 'webinar-ignition' ), $plaintext_pass ) . "\r\n\r\n";
			/* translators: %s: admin email address */
			$message .= sprintf( __( 'If you have any problems, please contact us at %s.', 'webinar-ignition' ), get_option( 'admin_email' ) ) . "\r\n\r\n";
			$message .= __( 'Thank You,', 'webinar-ignition' ) . "\r\n";
			/* translators: %s: blog name */
			$message .= sprintf( __( 'The %s Team', 'webinar-ignition' ), get_option( 'blogname' ) );

			/* translators: %s: blog name */
			wp_mail( $user_email, sprintf( __( '[%s] Your username and password', 'webinar-ignition' ), get_option( 'blogname' ) ), $message );
		}
	}//end if

	/**
	 * Register/Login user when new lead has been created
	 *
	 * @param $webinar_data
	 * @param $lead_id
	 * @param $lead_meta
	 */
	function webinarignition_auto_login_cb( $webinar_id, $lead_id ) {
		if ( wp_doing_cron() || wp_doing_ajax() || current_user_can( 'manage_options' ) ) {
			return; // bail here, skip cron, ajax, admin users
		}
		if ( empty( $webinar_id ) || empty( $lead_id ) ) {
			return; // bail here, missing required IDs
		}

		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );

		if ( empty( $webinar_data ) ) {
			return; // bail here, invalid webinar
		}

		if ( isset($_GET['register-now']) && $webinar_data->webinar_date != 'AUTO' && ( ! isset( $_GET['login'] ) || $_GET['login'] != 'true' ) ) {
			return; // bail here, login is not true in live
		}

		$lead = webinarignition_get_lead_info( $lead_id, $webinar_data, false );

		if ( empty( $lead ) ) {
			return; // bail here, invalid lead
		}

		$lead_data = WebinarignitionLeadsManager::webinarignition_get_lead_meta( $lead->ID, 'wiRegForm', $webinar_data->webinar_date == 'AUTO' ? 'evergreen' : 'live' );

		if ( empty( $lead_data ) ) {
			return; // bail here, invalid lead_data
		}

		$names = array();
		$user_display_name = '';

		$wiRegForm_data = (array) maybe_unserialize( $lead_data['meta_value'] );
		$lead_meta = array();

		foreach ( $wiRegForm_data as $field_name => $field ) {

			$field_value = is_array($field) && isset($field['value']) ? sanitize_text_field($field['value']) : $field;
			$lead_meta[ $field_name ] = $field_value;
		}
		if ( isset( $lead_meta['optName'] ) ) {
			$names[]           = isset( $lead_meta['optName'] ) ? trim( sanitize_text_field( $lead_meta['optName'] ) ) : '';
			$user_display_name = isset( $lead_meta['optName'] ) ? trim( sanitize_text_field( $lead_meta['optName'] ) ) : '';
		
		}
		if ( isset( $lead_meta['optLName'] ) ) {
			$names[]           = isset( $lead_meta['optLName'] ) ? trim( sanitize_text_field( $lead_meta['optLName'] ) ) : '';
		}
		
		
		

		$user_email = isset($lead_meta['optEmail']) ? sanitize_text_field($lead_meta['optEmail']) : (isset($lead_meta['email']) ? sanitize_text_field($lead_meta['email']) : '');
		$user_email = !isset($user_email) || $user_email =='' ? $lead->email : $user_email ;

		// Do email verification
		global $wpdb;
		$table_db_name = $wpdb->prefix . 'webinarignition_verification';
		$code = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table_db_name} WHERE email = %s",
				$user_email
			),
			ARRAY_A
		);
		
		// if ( ! isset( $_GET['code'] ) || ( isset($code['code']) && $_GET['code'] != $code['code'])  ) {
		// 	return; // bail here, invalid verification code
		// }

		// Cookie-only participant session (no WP subscriber creation).
		if ( function_exists( 'wi_participant_session_issue_from_lead' ) ) {
			// Stufe B ('auto', Gabelung 2): the TY render path. When the request still carries a
			// valid ?wi_ptab it is the registration's own hop in the same tab — tab-bound, nothing
			// browser-wide. Without the handle (the mail-link click) it settles browser-wide.
			wi_participant_session_issue_from_lead( $webinar_id, $lead_id, $user_email, $user_display_name, 'auto' );
		} elseif ( function_exists( 'wi_webinar_cookie_set' ) ) {
			wi_webinar_cookie_set( $webinar_id, $lead_id );
		}
		do_action( 'webinarignition_after_webinar_cookie_issued', $webinar_id, $lead_id );
	}

	add_action( 'webinarignition_auto_login', 'webinarignition_auto_login_cb', 10, 2 );
}//end if

add_action( 'webinarignition_auto_register_import', 'webinarignition_auto_register_cb', 10, 2 );

function webinarignition_auto_register_cb( $webinar_id, $lead_id ) {
	if ( empty( $webinar_id ) || empty( $lead_id ) ) {
		return; // bail here, missing required IDs
	}
	
	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );

	if ( empty( $webinar_data ) ) {
		return; // bail here, invalid webinar
	}

	$lead = webinarignition_get_lead_info( $lead_id, $webinar_data, false );

	if ( empty( $lead ) ) {
		return; // bail here, invalid lead
	}

	$lead_data = WebinarignitionLeadsManager::webinarignition_get_lead_meta( $lead->ID, 'wiRegForm', $webinar_data->webinar_date == 'AUTO' ? 'evergreen' : 'live' );

	if ( empty( $lead_data ) ) {
		$lead_data = array(); // bail here, invalid lead_data
		$lead_data['meta_value'] =''; // bail here, invalid lead_data
	}

	$names = array();
	$user_display_name = '';

	$wiRegForm_data = (array) maybe_unserialize( $lead_data['meta_value'] );
	$lead_meta = array();

	foreach ( $wiRegForm_data as $field_name => $field ) {

		$field_value = is_array($field) && isset($field['value']) ? sanitize_text_field($field['value']) : $field;
		$lead_meta[ $field_name ] = $field_value;
	}

	if ( isset( $lead_meta['optName'] ) ) {

		if ( trim( $lead_meta['optName'] ) == '#firstlast#' ) {
			$names[]           = isset( $lead_meta['optFName'] ) ? trim( sanitize_text_field( $lead_meta['optFName'] ) ) : '';
			$names[]           = isset( $lead_meta['optLName'] ) ? trim( sanitize_text_field( $lead_meta['optLName'] ) ) : '';
			$user_display_name = implode( ' ', $names );
		} else {
			$user_display_name = trim( sanitize_text_field( $lead_meta['optName'] ) );
			$names = explode( ' ', $user_display_name, 2 );
		}
	}else{
		$user_display_name = $lead->name;

		$names[0] = $lead->name;
	}
	

	$user_email = isset($lead_meta['optEmail']) ? sanitize_text_field($lead_meta['optEmail']) : (isset($lead_meta['email']) ? sanitize_text_field($lead_meta['email']) : '');
	$user_email = !isset($user_email) || $user_email =='' ? $lead->email : $user_email ;

	// Do email verification
	global $wpdb;
	$table_db_name = $wpdb->prefix . 'webinarignition_verification';
	$code = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT * FROM {$table_db_name} WHERE email = %s",
			$user_email
		),
		ARRAY_A
	);
	
	// if ( ! isset( $_GET['code'] ) || ( isset($code['code']) && $_GET['code'] != $code['code'])  ) {
	// 	return; // bail here, invalid verification code
	// }

	$user              = get_user_by( 'email', $user_email );

	if ( ! $user && false == email_exists( $user_email ) ) {
		$random_password = wp_generate_password( $length = 12, $include_standard_special_chars = false );

		$user_data = array(
			'user_login'    => $user_email,
			'user_email'    => $user_email,
			'user_pass'     => $random_password,
			'user_nicename' => $user_display_name,
			'display_name'  => $user_display_name,
		);
		$last_name = '';
		if ( ! empty( $names ) ) {
			$user_data['first_name'] = isset( $names[0] ) ? $names[0] : '';
			$user_data['user_nicename'] = $user_data['user_nicename'] == '' ? $names[0] : $user_data['user_nicename'];
			$user_data['display_name'] = $user_data['display_name'] == '' ? $names[0] : $user_data['display_name'];
			$user_data['last_name'] = isset( $names[1] ) ? $names[1] : '';
			$last_name = isset( $names[1] ) ? $names[1] : '';
			$user_display_name =  $user_display_name == '' ? $names[0] : $user_display_name;
			$user_data['nickname'] = isset( $user_display_name ) ? $user_display_name : '';


		}

		$user_id = wp_insert_user( $user_data );

		if ( ! is_wp_error( $user_id ) ) {
			$user_id = wp_update_user( array( 'ID' => $user_id, 'display_name' => $user_display_name ) );

			update_user_meta( $user_id, 'billing_first_name', $user_display_name );
			update_user_meta( $user_id, 'billing_last_name', $last_name );
			$webinarignition_auto_login_password_email = absint( get_option( 'webinarignition_auto_login_password_email', 0 ) );

			if ( $webinarignition_auto_login_password_email !== 0 ) {
				webinarignition_new_user_notification( $user_id, $random_password );
			}
		}
	} else {
		$user_id = $user->ID;

		$user_data = array(
			'ID' => $user_id,
			'user_nicename' => $user_display_name,
			'display_name'  => $user_display_name,
		);
		$last_name = '';

		if ( ! empty( $names ) ) {
			$user_data['first_name'] = isset( $names[0] ) ? $names[0] : $user->get( 'first_name' );
			$user_data['last_name']  = isset( $names[1] ) ? $names[1] : '';
			$last_name = isset( $names[1] ) ? $names[1] : '';
		}

		wp_update_user( $user_data );
		update_user_meta( $user_id, 'billing_first_name', $user_display_name );
		update_user_meta( $user_id, 'billing_last_name', $last_name );

	}//end if
}


add_filter( 'display_post_states', 'webinarignition_display_post_states', 10, 2 );

function webinarignition_display_post_states( $post_states, $post ) {
	$is_webinar_page = webinarignition_admin_is_webinar_page( $post->ID );

	if ( $is_webinar_page ) {
		$wi_ps_title = $is_webinar_page['appname'];
		$wi_ps_data  = get_option( 'webinarignition_campaign_' . $is_webinar_page['ID'] );
		if ( is_object( $wi_ps_data ) && ! empty( $wi_ps_data->webinarURLName2 ) ) {
			$wi_ps_title = $wi_ps_data->webinarURLName2;
		}
		if ( $wi_ps_title ) {
			$post_states['wi_webinar_page'] = __( 'Webinar', 'webinar-ignition' ) . " ({$wi_ps_title} - ID: {$is_webinar_page['ID']})";
		} else {
			$post_states['wi_webinar_page'] = __( 'Webinar Page', 'webinar-ignition' );
		}
	}
	return $post_states;
}


add_filter( 'page_row_actions', 'webinarignition_page_row_actions', 10, 2 );

function webinarignition_page_row_actions( $actions, $post ) {
	$is_webinar_page = webinarignition_admin_is_webinar_page( $post->ID );

	if ( $is_webinar_page && ! empty( $actions['trash'] ) ) {
		// unset($actions['trash']);
		$actions['trash'] = '<span>' . __( 'Trash (delete webinar first)', 'webinar-ignition' ) . '</span>';
	}

	return $actions;
}

function webinarignition_admin_is_webinar_page( $id ) {
	global $webinarignition_webinars_list;

	if ( empty( $webinarignition_webinars_list ) ) {
		global $wpdb;
		$table_db_name = $wpdb->prefix . 'webinarignition';
		
		// Directly include the table name without using prepare for it
		$webinarignition_webinars_list = $wpdb->get_results( 
			"SELECT postID, ID, appname FROM `{$table_db_name}`", 
			ARRAY_A 
		);
	}

	if ( empty( $webinarignition_webinars_list ) ) {
		return false;
	}

	foreach ( $webinarignition_webinars_list as $webinar ) {
		if ( ! empty( $webinar['postID'] ) && (int) $webinar['postID'] === (int) $id ) {
			return $webinar;
		}
	}

	return false;
}

add_action( 'wp_trash_post', 'webinarignition_protect_webinar_page' );
add_action( 'before_delete_post', 'webinarignition_protect_webinar_page' );

function webinarignition_protect_webinar_page( $postid ) {
	$is_webinar_page = webinarignition_admin_is_webinar_page( $postid );

	if ( $is_webinar_page ) {
		wp_die( esc_html__( 'The page you are trying to delete is used for one of your webinars, you need to delete the webinar first.', 'webinar-ignition' ) );
	}	
}

add_action( 'pre_post_update', 'webinarignition_protect_update_webinar_page', 1, 2 );

function webinarignition_protect_update_webinar_page( $post_id, $data ) {
	$is_webinar_page = webinarignition_admin_is_webinar_page( $post_id );

	if ( $is_webinar_page && $data['post_status'] !== 'publish' ) {
		wp_die( esc_html__( 'You cannot change the status of this page, as it is used for one of your webinars. You need to delete the webinar first.', 'webinar-ignition' ) );
	}	
}

add_action( 'admin_enqueue_scripts', 'webinarignition_hide_trash_button_in_editor' );

function webinarignition_hide_trash_button_in_editor() {
	$screen = get_current_screen();

	if (
		$screen->post_type !== 'page' ||
		( $screen->action !== 'edit' && $screen->action !== '' ) ||
		! isset( $_GET['post'] )
	) {
		return;
	}

	$is_webinar_page = webinarignition_admin_is_webinar_page( $_GET['post'] );
	if ( $is_webinar_page ) {
		$elements = '.editor-post-trash, #delete-action, .editor-post-switch-to-draft, .edit-post-post-template';
		$post = get_post( $_GET['post'] );
		$post_status = $post->post_status;
		$additional_styles = '';

		if ( 'publish' === $post_status ) {
			$elements .= ', .misc-pub-post-status .edit-post-status';
			$elements .= ', .misc-pub-visibility .edit-visibility';
			$elements .= ', .misc-pub-curtime .edit-timestamp';
			$additional_styles .= '.edit-post-post-visibility__toggle, .edit-post-post-schedule__toggle {
                pointer-events: none;
                font-weight: 600;
                color: #333!important;
            }';
		}

		wp_add_inline_style('wp-admin', "
            {$elements} { 
                display: none; 
            }
            {$additional_styles}
        ");
	}//end if
}

if ( isset( $_GET['page'] ) && $_GET['page'] == 'webinarignition-dashboard' && isset( $_GET['i_confirmed'] ) && ( $_GET['i_confirmed'] == 'true' || $_GET['i_confirmed'] == true ) ) {
	if ( function_exists( 'wi_optin_pending_ui_dismiss' ) ) {
		wi_optin_pending_ui_dismiss();
	} else {
		update_option( 'wi_optin_confirmed', true );
	}
}

if ( isset( $_GET['page'] ) && $_GET['page'] == 'webinarignition-dashboard' && isset( $_GET['wi_support_confirmed'] ) && ( $_GET['wi_support_confirmed'] == 'true' || $_GET['wi_support_confirmed'] == true ) ) {
	update_option( 'wi_support_confirmed', true );
}
function wi_get_fse_color_by_slug( $slug ) {
    $theme_json = wp_get_global_settings( [ 'color', 'palette' ] );
    if ( isset( $theme_json['theme'] ) && is_array( $theme_json['theme'] ) ) {
        foreach ( $theme_json['theme'] as $color_item ) {
            if ( isset( $color_item['slug'] ) && $color_item['slug'] === $slug ) {
                return $color_item['color'];
            }
        }
    }
    return null; // Return null if slug not found
}
/**
 
* Helper function to validate if the current page is the configured thank you page for a webinar
 * 
 * @param int $webinar_id The webinar ID
 * @return bool True if current page is the configured thank you page, false otherwise
 */
function webinarignition_is_current_page_thankyou_page( $webinar_id ) {
    // Get the current page ID
    $current_page_id = get_the_ID();
    
    // If we can't get current page ID, return false
    if ( ! $current_page_id ) {
        return false;
    }
    
    // Get webinar data
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
    
    // If no webinar data found, return false
    if ( ! $webinar_data ) {
        return false;
    }
    
    // Check if webinar has a custom thank you page configured
    if ( empty( $webinar_data->custom_thankyou_page ) ) {
        return false;
    }
    
    // Compare current page ID with configured thank you page ID
    return absint( $current_page_id ) === absint( $webinar_data->custom_thankyou_page );
}

/**
 * Enhanced validation function that also checks for legacy thank you pages
 * 
 * @param int $webinar_id The webinar ID
 * @return bool True if current page is a valid thank you page for the webinar, false otherwise
 */
function webinarignition_validate_thankyou_page_context( $webinar_id ) {
    // First check if it's the configured custom thank you page
    if ( webinarignition_is_current_page_thankyou_page( $webinar_id ) ) {
        return true;
    }
    
    // Get webinar data
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
    
    if ( ! $webinar_data ) {
        return false;
    }
    
    // For legacy webinars without custom thank you page, check if current page is the main webinar page
    // and we have the 'thankyou' query parameter
    if ( empty( $webinar_data->custom_thankyou_page ) ) {
        $webinar_post_id = WebinarignitionManager::webinarignition_get_webinar_post_id( $webinar_id );
        $current_page_id = get_the_ID();
        
        // Check if we're on the webinar post page with thankyou parameter
        if ( $current_page_id === $webinar_post_id ) {
            return true;
        }
    }
    
    return false;
}

/**
 * validation function that works with webinar_data object instead of webinar ID
 * 
 * @param object $webinar_data The webinar data object
 * @param object $page_id The ID of the current page
 * @return bool True if current page is a valid registration page for the webinar, false otherwise
 */
function webinarignition_validate_registration_page_context_by_data( $webinar_data, $page_id ) {
	$selected_page_id = isset($webinar_data->custom_registration_page) && !empty($webinar_data->custom_registration_page)
		? (array) $webinar_data->custom_registration_page 
		: array($first_reg_page_id);
	$selected_page_id = is_array($selected_page_id) ? array_unique(array_filter($selected_page_id)) : $selected_page_id;
	$saved_registration_page = empty($webinar_data->default_registration_page) || get_post_type( $webinar_data->default_registration_page ) != 'page' 
		? ( !empty($selected_page_id) ? absint(reset($selected_page_id)) : 0 )
		: absint($webinar_data->default_registration_page);
    if ( in_array( absint($page_id), $selected_page_id ) || absint($page_id) === $saved_registration_page ) {
        return true;
    }
    return false;
}

/**

 * Alternative validation function that works with webinar_data object instead of webinar ID
 * 
 * @param object $webinar_data The webinar data object
 * @return bool True if current page is a valid thank you page for the webinar, false otherwise
 */
function webinarignition_validate_thankyou_page_context_by_data( $webinar_data ) {
    if ( ! $webinar_data || ! isset( $webinar_data->id ) ) {
        return false;
    }
    
    return webinarignition_validate_thankyou_page_context( $webinar_data->id );
}

/**
 * Language-aware duration string (no label, no emoji).
 * Latin: "60 min", "2 h 30 min". CJK ja/zh/ko: native units without spaces.
 *
 * @param int $minutes
 * @return string Plain text, not HTML-escaped.
 */
function wi_format_duration( $minutes ) {
	$minutes = max( 1, (int) $minutes );
	$locale  = get_locale();
	$prefix  = substr( $locale, 0, 2 );

	$cjk_min = array(
		'ja'    => "分",
		'ja_JP' => "分",
		'zh_CN' => "分钟",
		'zh_TW' => "分鐘",
		'zh_HK' => "分鐘",
		'ko'    => "분",
		'ko_KR' => "분",
	);
	$cjk_h = array(
		'ja'    => "時間",
		'ja_JP' => "時間",
		'zh_CN' => "小时",
		'zh_TW' => "小時",
		'zh_HK' => "小時",
		'ko'    => "시간",
		'ko_KR' => "시간",
	);
	$pfx_min = array(
		'ja' => "分",
		'zh' => "分钟",
		'ko' => "분",
	);
	$pfx_h = array(
		'ja' => "時間",
		'zh' => "小时",
		'ko' => "시간",
	);

	$min_unit = isset( $cjk_min[ $locale ] ) ? $cjk_min[ $locale ] : ( isset( $pfx_min[ $prefix ] ) ? $pfx_min[ $prefix ] : null );
	$h_unit   = isset( $cjk_h[ $locale ] )   ? $cjk_h[ $locale ]   : ( isset( $pfx_h[ $prefix ] )   ? $pfx_h[ $prefix ]   : null );

	if ( null !== $min_unit ) {
		if ( $minutes <= 90 ) {
			return $minutes . $min_unit;
		}
		$h = intdiv( $minutes, 60 );
		$m = $minutes % 60;
		return $m > 0 ? $h . $h_unit . $m . $min_unit : $h . $h_unit;
	}

	$min_abbr = _x( 'min', 'duration minute abbreviation', 'webinar-ignition' );
	$hour_abbr = _x( 'h', 'duration hour abbreviation', 'webinar-ignition' );
	if ( $minutes <= 90 ) {
		return $minutes . ' ' . $min_abbr;
	}
	$h = intdiv( $minutes, 60 );
	$m = $minutes % 60;
	return $m > 0 ? $h . ' ' . $hour_abbr . ' ' . $m . ' ' . $min_abbr : $h . ' ' . $hour_abbr;
}

/**
 * Stopwatch icon (U+23F1) for participant duration labels — UTF-8 via entity decode.
 *
 * @return string Single character, not HTML-escaped.
 */
function wi_duration_icon_char() {
	static $icon = null;
	if ( null === $icon ) {
		$icon = html_entity_decode( '&#x23F1;&#xFE0E;', ENT_QUOTES, 'UTF-8' );
	}
	return $icon;
}

/**
 * Participant-facing duration with stopwatch prefix: "⏱ 47 min".
 * Uses wi_format_duration() — no Loco label, not HTML-escaped (caller: esc_html).
 *
 * @param int $minutes Duration in minutes.
 * @return string Plain text, not HTML-escaped.
 */
function webinarignition_format_participant_duration_display( $minutes ) {
	$minutes = (int) $minutes;
	if ( $minutes < 1 ) {
		return '';
	}
	return wi_duration_icon_char() . ' ' . wi_format_duration( $minutes );
}

/**
 * Mail-only duration: stopwatch glued to the value (no Variation Selector, no extra space).
 * Email clients render U+FE0E + the trailing space as a visible double-gap before the number;
 * mails want "⏱60 min". Web/TY keep webinarignition_format_participant_duration_display().
 *
 * @param int $minutes Duration in minutes.
 * @return string Plain text, not HTML-escaped (caller: esc_html).
 */
function wi_mail_duration_display( $minutes ) {
	$minutes = (int) $minutes;
	if ( $minutes < 1 ) {
		return '';
	}
	$icon = html_entity_decode( '&#x23F1;', ENT_QUOTES, 'UTF-8' );
	return $icon . wi_format_duration( $minutes );
}

/**
 * Canonical duration in minutes for participant display.
 * Prefers auto_video_length (EG MP4) over webinar_start_duration; falls back to 60.
 *
 * @param object|null $webinar_data Campaign row.
 * @return int Always >= 1.
 */

/**
 * Localize registrant timezone picker strings for assets/wi-registrant-tz.js.
 *
 * @param object|null $webinar_data Campaign row.
 */
function wi_enqueue_registrant_tz_i18n( $webinar_data = null ) {
	if ( ! wp_script_is( 'wi_registrant_tz_js', 'registered' ) && ! wp_script_is( 'wi_registrant_tz_js', 'enqueued' ) ) {
		return;
	}
	$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
	if ( class_exists( 'WebinarignitionManager' ) && is_object( $webinar_data ) ) {
		WebinarignitionManager::webinarignition_set_locale( $webinar_data );
		$resolved = WebinarignitionManager::webinarignition_get_webinar_locale( $webinar_data );
		if ( '' !== $resolved ) {
			$locale = $resolved;
		}
	}
	wp_localize_script(
		'wi_registrant_tz_js',
		'WI_TZ_I18N',
		array(
			'locale'         => str_replace( '_', '-', (string) $locale ),
			'selectTimezone' => __( 'Select your timezone', 'webinar-ignition' ),
			'searchTimezone' => __( 'Search timezone', 'webinar-ignition' ),
		)
	);

	// Ownership (P-A, THEMA-wi-wp-standard-sprache): the set_locale() above armed the campaign
	// locale only to translate these two registrant-facing strings. Restore right after the
	// localization so the arm cannot leak into the surrounding page chrome.
	if ( class_exists( 'WebinarignitionManager' ) && is_object( $webinar_data ) ) {
		WebinarignitionManager::webinarignition_restore_locale( $webinar_data );
	}
}

/**
 * Participant-facing timezone label (mirrors assets/wi-registrant-tz.js formatTzLabel).
 *
 * @param string $iana IANA timezone id.
 * @return string e.g. "Berlin, Europe (UTC+1)".
 */
function wi_participant_timezone_display_label( $iana ) {
	$iana = trim( (string) $iana );
	if ( '' === $iana ) {
		return '';
	}
	if ( class_exists( 'WiEventSchedule' ) ) {
		$iana = WiEventSchedule::normalize_tz( $iana );
	}
	$parts  = explode( '/', $iana );
	$city   = $parts ? str_replace( '_', ' ', (string) end( $parts ) ) : $iana;
	$region = count( $parts ) > 1 ? str_replace( '_', ' ', (string) $parts[0] ) : '';
	$offset = '';
	try {
		$tz     = new DateTimeZone( $iana );
		$dt     = new DateTime( 'now', $tz );
		$secs   = (int) $tz->getOffset( $dt );
		$sign   = $secs >= 0 ? '+' : '-';
		$secs   = abs( $secs );
		$hours  = (int) floor( $secs / 3600 );
		$mins   = (int) floor( ( $secs % 3600 ) / 60 );
		$offset = 0 === $mins ? 'UTC' . $sign . $hours : sprintf( 'UTC%s%d:%02d', $sign, $hours, $mins );
	} catch ( Exception $e ) {
		$offset = '';
	}
	$label = $city;
	if ( '' !== $region && $region !== $city ) {
		$label = $city . ', ' . $region;
	}
	if ( '' !== $offset ) {
		$label .= ' (' . $offset . ')';
	}
	return $label;
}

/**
 * Normalize a lead TZ field to IANA when valid.
 *
 * @param string $raw Raw DB/post value.
 * @return string Empty or normalized IANA.
 */
function wi_lead_participant_tz_iana_from_field( $raw ) {
	$raw = trim( (string) $raw );
	if ( '' === $raw ) {
		return '';
	}
	if ( class_exists( 'WiCalendarExport' ) && ! WiCalendarExport::is_valid_timezone_candidate( $raw ) ) {
		return '';
	}
	return class_exists( 'WiEventSchedule' ) ? WiEventSchedule::normalize_tz( $raw ) : $raw;
}

/**
 * Whether the participant chose a TZ different from browser-detected at registration.
 *
 * Different name but same UTC offset is no difference the participant can see, so it does
 * not count — same rule as WiEventSchedule::tz_offsets_differ().
 *
 * @param object|array|null $lead Lead row.
 * @param int|null          $ts   Event moment for the offset comparison; null = now.
 * @return bool
 */
function wi_lead_tz_differs_discovered_from_chosen( $lead, $ts = null ) {
	if ( is_array( $lead ) ) {
		$lead = (object) $lead;
	}
	if ( empty( $lead ) || ! is_object( $lead ) ) {
		return false;
	}
	$chosen = wi_lead_participant_tz_iana_from_field( isset( $lead->lead_timezone ) ? $lead->lead_timezone : '' );
	if ( '' === $chosen ) {
		return false;
	}
	$discovered = wi_lead_participant_tz_iana_from_field( isset( $lead->lead_browser_and_os ) ? $lead->lead_browser_and_os : '' );
	if ( '' === $discovered ) {
		return false;
	}
	if ( class_exists( 'WiEventSchedule' ) ) {
		return WiEventSchedule::tz_offsets_differ( $chosen, $discovered, $ts );
	}
	return $chosen !== $discovered;
}

/**
 * Participant TZ label for mail (chosen/lead_timezone).
 *
 * @param object|array|null $lead Lead row.
 * @return string Empty or "City, Region (UTC±N)".
 */
function wi_mail_participant_tz_label_for_lead( $lead ) {
	if ( is_array( $lead ) ) {
		$lead = (object) $lead;
	}
	if ( empty( $lead ) || ! is_object( $lead ) ) {
		return '';
	}
	$iana = wi_lead_participant_tz_iana_from_field( isset( $lead->lead_timezone ) ? $lead->lead_timezone : '' );
	if ( '' === $iana ) {
		return '';
	}
	$label = wi_participant_timezone_display_label( $iana );
	return is_string( $label ) ? $label : '';
}

/**
 * HTML block for mail {DATE}: duration line, optional " · TZ" when chosen ≠ discovered.
 *
 * @param object|array|null $lead Lead row.
 * @param object|null       $webinar_data Campaign row; supplies the moment for the offset check.
 * @param string            $duration_txt Escaped duration text (e.g. "⏱︎ 46 Min.").
 * @return string Empty or "<br>46 Min." or "<br>46 Min. · Berlin, Europe (UTC+2)".
 */
function wi_mail_date_duration_tz_block( $lead, $webinar_data, $duration_txt ) {
	$wi_event_ts = ( ! empty( $webinar_data ) && is_object( $webinar_data ) && class_exists( 'WiEventSchedule' ) )
		? WiEventSchedule::participant_event_ts( $webinar_data, is_object( $lead ) ? $lead : null )
		: null;
	$duration_txt = trim( (string) $duration_txt );
	if ( '' === $duration_txt ) {
		return '';
	}
	// Inline suffix — no leading <br> (callers put <br> before the calendar link).
	$suffix = ' · ' . $duration_txt;
	if ( ! wi_lead_tz_differs_discovered_from_chosen( $lead, $wi_event_ts ) ) {
		return $suffix;
	}
	$label = wi_mail_participant_tz_label_for_lead( $lead );
	if ( '' === $label ) {
		return $suffix;
	}
	return $suffix . ' · ' . esc_html( $label );
}

/**
 * HTML for mail {DATE} when a calendar button follows: datetime line, blank line, calendar CTA.
 *
 * @param string            $datetime_line     Date/time text (may include duration suffix).
 * @param string            $calendar_url_html Calendar anchor HTML from ob_get_clean().
 * @param object|array|null $lead              Optional lead for duration/TZ suffix.
 * @param object|null       $webinar_data      Campaign row.
 * @param string            $duration_txt      Escaped duration label.
 * @return string
 */
function wi_mail_date_calendar_html_block( $datetime_line, $calendar_url_html, $lead = null, $webinar_data = null, $duration_txt = '' ) {
	$line = trim( (string) $datetime_line );
	if ( '' !== trim( (string) $duration_txt ) && false === strpos( $line, trim( (string) $duration_txt ) ) ) {
		$tz_block = function_exists( 'wi_mail_date_duration_tz_block' )
			? wi_mail_date_duration_tz_block( $lead, $webinar_data, $duration_txt )
			: ( ' · ' . trim( (string) $duration_txt ) );
		$line    .= $tz_block;
	}
	$cal = trim( (string) $calendar_url_html );
	if ( '' === $cal ) {
		return $line;
	}
	return $line . '<br><br>' . $cal;
}

/**
 * Calendar anchor for the {CALENDAR} / {CALENDAR:Label} merge-tags.
 *
 * Reuses the href the caller already built (a full <a> anchor, e.g. the mail {DATE} calendar
 * block) or accepts a bare URL. With an explicit label it returns the same button look as the
 * mail {DATE} calendar block; without one it hands the given HTML through unchanged.
 *
 * @param string $calendar_html Calendar <a> anchor or URL ('' = no calendar).
 * @param string $label         Optional custom link label.
 * @return string
 */
function wi_mail_calendar_anchor_with_label( $calendar_html, $label ) {
	$calendar_html = trim( (string) $calendar_html );
	$label         = trim( (string) $label );
	if ( '' === $calendar_html ) {
		return '';
	}
	if ( preg_match( '/href="([^"]+)"/', $calendar_html, $m ) ) {
		$url = esc_url_raw( $m[1] );
	} elseif ( false !== strpos( $calendar_html, 'http' ) ) {
		$url = esc_url_raw( $calendar_html );
	} else {
		return $calendar_html;
	}
	if ( '' === $label ) {
		return $calendar_html;
	}
	return '<a style="color: rgba(102, 102, 102, 1); text-decoration: underline" href="' . esc_url_raw( $url ) . '" class="small button wiButton wiButton-info wiButton-block" target="_blank">' . esc_html( $label ) . '</a>';
}

/**
 * Canonical calendar <a> anchor for the new {CALENDAR} tag (participant journey label).
 *
 * Same look as the calendar block the legacy mail {DATE} replacement builds, generated from
 * the campaign + lead so call sites without an already-built $wi_calendar_url (plain fields,
 * evergreen args) get an identical anchor. Never used to change {DATE} itself.
 *
 * @param object      $webinar_data Campaign data object.
 * @param string|int  $ics_lid      Lead id/hash for the calendar link.
 * @return string Empty when the campaign has no permalink.
 */
function wi_mail_calendar_anchor( $webinar_data, $ics_lid ) {
	if ( ! is_object( $webinar_data ) || ! method_exists( 'WebinarignitionManager', 'webinarignition_get_permalink' ) ) {
		return '';
	}
	$base = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' );
	if ( '' === (string) $base ) {
		return '';
	}
	$url = add_query_arg(
		array(
			'googlecalendar' => '1',
			'lid'            => (string) $ics_lid,
		),
		$base
	);
	$label = '';
	if ( function_exists( 'webinarignition_display' ) ) {
		ob_start();
		webinarignition_display(
			isset( $webinar_data->ty_calendar_google ) ? $webinar_data->ty_calendar_google : '',
			_x( 'Add to Google Calendar', 'user_journey', 'webinar-ignition' )
		);
		$label = (string) ob_get_clean();
	}
	if ( '' === trim( $label ) ) {
		$label = esc_html__( 'Add to Google Calendar', 'webinar-ignition' );
	}
	return '<a style="color: rgba(102, 102, 102, 1); text-decoration: underline" href="' . esc_url_raw( $url ) . '" class="small button wiButton wiButton-info wiButton-block" target="_blank">' . trim( $label ) . '</a>';
}

/**
 * Participant timezone label for the new {TZ} tag (lead TZ, fallback campaign TZ).
 *
 * Uses the same participant label as the rest of the journey ("Berlin, Europe (UTC+2)"); falls
 * back to the IANA name, then to the raw value, then to the WP default timezone.
 *
 * @param object|null $webinar_data Campaign data object.
 * @param object|null $lead         Lead row.
 * @return string
 */
function wi_mail_datetime_tz_label( $webinar_data, $lead = null ) {
	$iana = '';
	if ( is_object( $lead ) && ! empty( $lead->lead_timezone ) ) {
		$iana = function_exists( 'wi_lead_participant_tz_iana_from_field' )
			? wi_lead_participant_tz_iana_from_field( (string) $lead->lead_timezone )
			: (string) $lead->lead_timezone;
	}
	if ( '' === $iana && is_object( $webinar_data ) && ! empty( $webinar_data->webinar_timezone ) ) {
		$iana = function_exists( 'wi_lead_participant_tz_iana_from_field' )
			? wi_lead_participant_tz_iana_from_field( (string) $webinar_data->webinar_timezone )
			: (string) $webinar_data->webinar_timezone;
	}
	if ( '' !== $iana ) {
		$label = function_exists( 'wi_participant_timezone_display_label' ) ? wi_participant_timezone_display_label( $iana ) : '';
		return '' !== (string) $label ? (string) $label : $iana;
	}
	if ( is_object( $webinar_data ) && ! empty( $webinar_data->webinar_timezone ) ) {
		return (string) $webinar_data->webinar_timezone;
	}
	return wp_timezone_string();
}

/**
 * New datetime merge-tags {DATE_ONLY}, {TIME}, {TZ}, {CALENDAR} / {CALENDAR:Label}.
 *
 * Additive (Tobias 2026-09-15): the legacy {DATE} tag is NEVER touched here — callers keep
 * their existing {DATE} replacement so it stays byte-identical (§45). This is the one central
 * place that defines what each tag renders; call sites only feed the pieces they already
 * computed for {DATE}. A missing/empty ctx key renders empty so a leftover tag never reaches a
 * participant literally.
 *
 * @param string $text Text that may contain the new tags.
 * @param array  $ctx  Keys: date, time, tz, calendar. Optional 'plain' => true (SMS/TXT):
 *                     {CALENDAR:Label} reduziert sich auf die nackte URL statt HTML-Anker.
 * @return string
 */
function wi_mail_apply_datetime_tags( $text, $ctx ) {
	$text = (string) $text;
	if ( '' === $text || false === strpos( $text, '{' ) ) {
		return $text;
	}
	$ctx   = is_array( $ctx ) ? $ctx : array();
	$date  = isset( $ctx['date'] ) ? (string) $ctx['date'] : '';
	$time  = isset( $ctx['time'] ) ? (string) $ctx['time'] : '';
	$tz    = isset( $ctx['tz'] ) ? (string) $ctx['tz'] : '';
	$cal   = isset( $ctx['calendar'] ) ? (string) $ctx['calendar'] : '';
	$plain = ! empty( $ctx['plain'] ); // SMS/TXT: kein HTML-Anker.
	// {CALENDAR:Label} first (needs its own callback), then the bare tags.
	$text = (string) preg_replace_callback(
		'/\{CALENDAR\s*:\s*([^{}]*)\}/u',
		function ( $m ) use ( $cal, $plain ) {
			$label = isset( $m[1] ) ? trim( $m[1] ) : '';
			if ( $plain ) {
				// SMS/TXT (Pruefer 2026-09-15): die Label-Form reduziert sich auf die nackte
				// URL — exakt das, was {CALENDAR} rendert; nie Markup in einem TXT-Body.
				return $cal;
			}
			return wi_mail_calendar_anchor_with_label( $cal, $label );
		},
		$text
	);
	return str_replace( array( '{DATE_ONLY}', '{TIME}', '{TZ}', '{CALENDAR}' ), array( $date, $time, $tz, $cal ), $text );
}

/**
 * Single source of truth for the "Insert Placeholder" dropdown in every WI editor.
 *
 * Grouped structure (Tobias 2026-09-15): Mail editor, notification editors, live CTA
 * editor/console and the frontend console all build their placeholder dropdown from this
 * function, so the shared date tags {DATE_ONLY}, {TIME}, {TZ}, {CALENDAR} / {CALENDAR:Label}
 * appear everywhere without per-editor copies. Group items carry `menu` (no `value`, they
 * open a flyout), leaf items carry `value` — the shape TinyMCE 4 ListBox renders as nested
 * submenus and wi-rich-text-lite renders as <optgroup>/<option>.
 *
 * $context exists because of Tobias' 2026-09-15 decision: the "Date & time" tags describe
 * the webinar *before* it starts and therefore belong only in the mail/notification editors.
 * In in-webinar CTAs they are not offered at all ("im webinar macht es keinen sinn"). For
 * `$context === 'cta'` the whole mail-only group is omitted server-side; the group is marked
 * `mail_only` in every other context so JS CTA readers (which share one dashboard payload
 * with the mail editors) can filter it client-side too.
 *
 * @see wi_mail_apply_datetime_tags() for what each date tag renders.
 *
 * @param object|null $webinar  Campaign data; ar_fields_order drives the Participant group.
 * @param string      $context  Editor context: 'mail' (default) or 'cta'.
 * @return array
 */
function wi_merge_tag_dropdown_items( $webinar = null, $context = 'mail' ) {
	$items = array();

	// Date & time — mail-only (Tobias 2026-09-15): the group is skipped entirely in CTA
	// context; elsewhere it carries `mail_only => true` so the JS CTA readers can filter it.
	if ( 'cta' !== $context ) {
		$items[] = array(
			'text'      => __( 'Date & time', 'webinar-ignition' ),
			'mail_only' => true,
			'menu'      => array(
				array( 'text' => __( 'Date (full)', 'webinar-ignition' ), 'value' => '{DATE}' ),
				array( 'text' => __( 'Date only', 'webinar-ignition' ), 'value' => '{DATE_ONLY}' ),
				array( 'text' => __( 'Time', 'webinar-ignition' ), 'value' => '{TIME}' ),
				array( 'text' => __( 'Time zone', 'webinar-ignition' ), 'value' => '{TZ}' ),
				array( 'text' => __( 'Calendar link', 'webinar-ignition' ), 'value' => '{CALENDAR}' ),
				array( 'text' => __( 'Calendar link (custom label)', 'webinar-ignition' ), 'value' => '{CALENDAR:' . __( 'Add to calendar', 'webinar-ignition' ) . '}' ),
			),
		);
	}

	$items[] = array(
		'text' => __( 'Join & links', 'webinar-ignition' ),
		'menu' => array(
			array( 'text' => __( 'Webinar join button', 'webinar-ignition' ), 'value' => '{LINK}' ),
			array( 'text' => __( 'Join button (custom label)', 'webinar-ignition' ), 'value' => '{LINK:Join now}' ),
			array( 'text' => __( 'Webinar URL', 'webinar-ignition' ), 'value' => '{WEBINARURL}' ),
			array( 'text' => __( 'Webinar Description', 'webinar-ignition' ), 'value' => '{WEBINARDESC}' ),
		),
	);

	$items[] = array(
		'text' => __( 'Webinar', 'webinar-ignition' ),
		'menu' => array(
			array( 'text' => __( 'Title', 'webinar-ignition' ), 'value' => '{TITLE}' ),
			array( 'text' => __( 'Host', 'webinar-ignition' ), 'value' => '{HOST}' ),
		),
	);
	// Participant group: {FULLNAME} was always offered before (it sat in the flat base list),
	// so it stays regardless — plus the registration fields the campaign actually has. Without
	// a campaign object the historic console fallback set is kept (no silent tag removal, §45).
	$participant = array(
		array( 'text' => __( 'Full Name', 'webinar-ignition' ), 'value' => '{FULLNAME}' ),
	);
	if ( is_object( $webinar ) && ! empty( $webinar->ar_fields_order ) && is_array( $webinar->ar_fields_order ) ) {
		foreach ( $webinar->ar_fields_order as $_field ) {
			switch ( $_field ) {
				case 'ar_name':
					$participant[] = array( 'text' => __( 'First Name', 'webinar-ignition' ), 'value' => '{FIRSTNAME}' );
					break;
				case 'ar_lname':
					$participant[] = array( 'text' => __( 'Last Name', 'webinar-ignition' ), 'value' => '{LASTNAME}' );
					break;
				case 'ar_email':
					$participant[] = array( 'text' => __( 'Email Address', 'webinar-ignition' ), 'value' => '{EMAIL}' );
					break;
				case 'ar_phone':
					$participant[] = array( 'text' => __( 'Phone No', 'webinar-ignition' ), 'value' => '{PHONENUM}' );
					break;
				case 'ar_salutation':
					$participant[] = array( 'text' => __( 'Title/Salutation', 'webinar-ignition' ), 'value' => '{SALUTATION}' );
					break;
				case 'ar_reason':
					$participant[] = array( 'text' => __( 'Participation Reason', 'webinar-ignition' ), 'value' => '{REASON}' );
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
					/* translators: %s: custom field number */
					$participant[] = array( 'text' => sprintf( __( 'Custom Field %s', 'webinar-ignition' ), $index ), 'value' => '{CUSTOM' . $index . '}' );
					break;
				default:
					break;
			}
		}
	} elseif ( ! is_object( $webinar ) ) {
		$participant[] = array( 'text' => __( 'First Name', 'webinar-ignition' ), 'value' => '{FIRSTNAME}' );
		$participant[] = array( 'text' => __( 'Last Name', 'webinar-ignition' ), 'value' => '{LASTNAME}' );
		$participant[] = array( 'text' => __( 'Email Address', 'webinar-ignition' ), 'value' => '{EMAIL}' );
		$participant[] = array( 'text' => __( 'Phone No', 'webinar-ignition' ), 'value' => '{PHONENUM}' );
		$participant[] = array( 'text' => __( 'Title/Salutation', 'webinar-ignition' ), 'value' => '{SALUTATION}' );
		$participant[] = array( 'text' => __( 'Participation Reason', 'webinar-ignition' ), 'value' => '{REASON}' );
	}
	$items[] = array(
		'text' => __( 'Participant', 'webinar-ignition' ),
		'menu' => $participant,
	);
	return $items;
}

/**
 * HTML suffix for mail {DATE} blocks (legacy): use wi_mail_date_duration_tz_block().
 *
 * @param object|array|null $lead Lead row.
 * @param object|null     $webinar_data Campaign row (unused; signature parity).
 * @return string Empty (duration+TZ via wi_mail_date_duration_tz_block).
 */
function wi_mail_date_tz_suffix( $lead, $webinar_data ) {
	unset( $webinar_data, $lead );
	return '';
}

function wi_participant_campaign_duration_minutes( $webinar_data ) {
	if ( function_exists( 'wi_mail_notif_campaign_duration_minutes' ) ) {
		return wi_mail_notif_campaign_duration_minutes( $webinar_data );
	}
	$d = is_object( $webinar_data ) && isset( $webinar_data->webinar_start_duration )
		? (int) $webinar_data->webinar_start_duration : 0;
	return max( 1, $d > 0 ? $d : 60 );
}

if ( ! function_exists( 'wi_live_attendance_window_state' ) ) {
	/**
	 * Where is the clock relative to a live webinar?
	 *
	 * One rule for every attendance writer (room enter, 30s watch, page leave, funnel
	 * promotion, replay): before the start nobody has attended yet, after the end the
	 * live event is over. Both were leaks until 2026-11-04: a registrant who opened
	 * the countdown page was counted as attended (Michael, lebedeinenlebenstraum.com,
	 * 12 of 64 leads before the webinar had started).
	 *
	 * 'before'    = before webinar_event_start_gmt — no live attendance.
	 * 'live'      = inside [start, start + duration] — live attendance allowed.
	 * 'after'     = after start + duration — live attendance closed, replay only.
	 * 'evergreen' = AUTO campaign, its own per-lead schedule decides.
	 * 'unknown'   = no usable schedule; keep the legacy behaviour instead of blocking.
	 *
	 * @param object   $webinar_data Campaign row.
	 * @param int|null $now          Unix timestamp, defaults to time().
	 * @return string before|live|after|evergreen|unknown
	 */
	function wi_live_attendance_window_state( $webinar_data, $now = null ) {
		if ( ! is_object( $webinar_data ) ) {
			return 'unknown';
		}
		if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ) {
			return 'evergreen';
		}

		$start_ts = 0;
		if ( class_exists( 'WiEventSchedule' ) ) {
			$start = WiEventSchedule::from_campaign_live( $webinar_data );
			if ( $start instanceof DateTimeInterface ) {
				$start_ts = (int) $start->getTimestamp();
			}
		}
		if ( $start_ts < 1 && ! empty( $webinar_data->webinar_event_start_gmt ) ) {
			$parsed = strtotime( (string) $webinar_data->webinar_event_start_gmt . ' UTC' );
			if ( false !== $parsed ) {
				$start_ts = (int) $parsed;
			}
		}
		if ( $start_ts < 1 ) {
			return 'unknown';
		}

		$duration = wi_participant_campaign_duration_minutes( $webinar_data );
		$end_ts   = $start_ts + ( max( 1, (int) $duration ) * 60 );
		$now      = ( null === $now ) ? time() : (int) $now;

		if ( $now < $start_ts ) {
			return 'before';
		}
		if ( $now > $end_ts ) {
			return 'after';
		}
		return 'live';
	}
}

if ( ! function_exists( 'wi_live_attendance_allowed' ) ) {
	/**
	 * May a live attendance fact be written right now?
	 *
	 * Evergreen (its per-lead schedule) and unknown schedules keep working as before.
	 *
	 * @param object   $webinar_data Campaign row.
	 * @param int|null $now          Unix timestamp.
	 * @return bool
	 */
	function wi_live_attendance_allowed( $webinar_data, $now = null ) {
		return in_array( wi_live_attendance_window_state( $webinar_data, $now ), array( 'live', 'evergreen', 'unknown' ), true );
	}
}

if ( ! function_exists( 'wi_live_replay_allowed' ) ) {
	/**
	 * May a replay fact be written right now? Only once the live event is over.
	 *
	 * @param object   $webinar_data Campaign row.
	 * @param int|null $now          Unix timestamp.
	 * @return bool
	 */
	function wi_live_replay_allowed( $webinar_data, $now = null ) {
		return in_array( wi_live_attendance_window_state( $webinar_data, $now ), array( 'after', 'evergreen', 'unknown' ), true );
	}
}

/**
 * Sanitize minutes-after-start stored on a question row (reject NaN / non-numeric).
 *
 * @param mixed $raw Value from DB or POST.
 * @return string|null Integer minutes as string, or null if invalid.
 */
function wi_sanitize_question_webinar_time_minutes( $raw ) {
	if ( null === $raw || '' === $raw ) {
		return null;
	}
	if ( is_string( $raw ) && ( stripos( $raw, 'nan' ) !== false || stripos( $raw, 'inf' ) !== false ) ) {
		return null;
	}
	if ( ! is_numeric( $raw ) ) {
		return null;
	}
	$minutes = (float) $raw;
	if ( ! is_finite( $minutes ) ) {
		return null;
	}
	return (string) (int) round( $minutes );
}

/**
 * Minutes after webinar start for console display (never NaN).
 *
 * @param object      $question     Question row.
 * @param object|null $webinar_data Webinar campaign.
 * @return string Empty or integer minutes as string.
 */
function wi_question_minutes_into_webinar_display( $question, $webinar_data = null ) {
	$stored = wi_sanitize_question_webinar_time_minutes( isset( $question->webinarTime ) ? $question->webinarTime : null );
	if ( null !== $stored ) {
		if ( (int) $stored < 0 ) {
			return '';
		}
		return $stored;
	}
	if ( ! is_object( $webinar_data ) || empty( $question->created ) ) {
		return '';
	}
	if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ) {
		return '';
	}
	if ( empty( $webinar_data->webinar_date ) || empty( $webinar_data->webinar_start_time ) ) {
		return '';
	}
	$tz_name = ! empty( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : wp_timezone_string();
	try {
		$tz      = new DateTimeZone( $tz_name );
		$start   = new DateTimeImmutable( $webinar_data->webinar_date . ' ' . $webinar_data->webinar_start_time, $tz );
		$created = new DateTimeImmutable( (string) $question->created, $tz );
	} catch ( Exception $e ) {
		return '';
	}
	$minutes = (string) (int) floor( ( $created->getTimestamp() - $start->getTimestamp() ) / 60 );
	if ( (int) $minutes < 0 ) {
		return '';
	}
	return $minutes;
}

/**
 * Read a single wiRegForm field value (array with value key or scalar).
 *
 * @param array  $lead_meta_data Unserialized wiRegForm.
 * @param string $field_name     Meta key.
 * @return string
 */
function wi_lead_regform_field_value( $lead_meta_data, $field_name ) {
	if ( ! is_array( $lead_meta_data ) || ! isset( $lead_meta_data[ $field_name ] ) ) {
		return '';
	}
	$field = $lead_meta_data[ $field_name ];
	if ( is_array( $field ) && isset( $field['value'] ) ) {
		return trim( sanitize_text_field( (string) $field['value'] ) );
	}
	return trim( sanitize_text_field( (string) $field ) );
}

/**
 * Full registrant display name from lead row + wiRegForm (salutation, first, last).
 *
 * @param object      $lead_row     Lead DB row (needs numeric ID).
 * @param object|null $webinar_data Webinar campaign.
 * @return string
 */
function wi_lead_regform_display_name( $lead_row, $webinar_data = null ) {
	if ( ! is_object( $lead_row ) ) {
		return '';
	}
	$fallback = ! empty( $lead_row->name ) ? trim( sanitize_text_field( (string) $lead_row->name ) ) : '';
	$lead_id  = isset( $lead_row->ID ) ? absint( $lead_row->ID ) : ( isset( $lead_row->id ) ? absint( $lead_row->id ) : 0 );
	if ( $lead_id < 1 || empty( $webinar_data ) || ! class_exists( 'WebinarignitionLeadsManager' ) ) {
		return $fallback;
	}
	$webinar_type = function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ? 'evergreen' : 'live';
	$lead_meta    = WebinarignitionLeadsManager::webinarignition_get_lead_meta( $lead_id, 'wiRegForm', $webinar_type );
	if ( empty( $lead_meta['meta_value'] ) && ! empty( $webinar_data->id ) ) {
		$lead_meta = WebinarignitionLeadsManager::webinarignition_get_lead_meta( $lead_id, 'wiRegForm_' . absint( $webinar_data->id ), $webinar_type );
	}
	if ( empty( $lead_meta['meta_value'] ) ) {
		return $fallback;
	}
	$lead_meta_data = maybe_unserialize( $lead_meta['meta_value'] );
	if ( ! is_array( $lead_meta_data ) ) {
		return $fallback;
	}
	WebinarignitionLeadsManager::webinarignition_fix_opt_name( $lead_meta_data );
	$full_name = wi_lead_regform_field_value( $lead_meta_data, 'full_name' );
	if ( '' !== $full_name ) {
		return $full_name;
	}
	$salutation = wi_lead_regform_field_value( $lead_meta_data, 'optSalutation' );
	$first_name = wi_lead_regform_field_value( $lead_meta_data, 'optFName' );
	if ( '' === $first_name ) {
		$first_name = wi_lead_regform_field_value( $lead_meta_data, 'optName' );
	}
	$last_name = wi_lead_regform_field_value( $lead_meta_data, 'optLName' );
	$composed  = trim( implode( ' ', array_filter( array( $salutation, $first_name, $last_name ) ) ) );
	if ( '' !== $composed ) {
		return $composed;
	}
	return $fallback;
}

/**
 * Load wiRegForm meta for CTA placeholder replacement (skip host preview / ID 0).
 *
 * @param object      $lead         Lead row.
 * @param object|null $webinar_data Webinar campaign.
 * @return array
 */
function wi_cta_load_lead_regform_meta( $lead, $webinar_data = null ) {
	if ( ! is_object( $lead ) || empty( $webinar_data ) || ! class_exists( 'WebinarignitionLeadsManager' ) ) {
		return array();
	}
	if ( ! empty( $lead->wi_host_preview ) ) {
		return array();
	}
	$lead_id = isset( $lead->ID ) ? absint( $lead->ID ) : 0;
	if ( $lead_id < 1 ) {
		return array();
	}
	$webinar_type = function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ? 'evergreen' : 'live';
	$lead_meta    = WebinarignitionLeadsManager::webinarignition_get_lead_meta( $lead_id, 'wiRegForm', $webinar_type );
	if ( empty( $lead_meta['meta_value'] ) && ! empty( $webinar_data->id ) ) {
		$lead_meta = WebinarignitionLeadsManager::webinarignition_get_lead_meta( $lead_id, 'wiRegForm_' . absint( $webinar_data->id ), $webinar_type );
	}
	if ( empty( $lead_meta['meta_value'] ) ) {
		return array();
	}
	$lead_meta_data = maybe_unserialize( $lead_meta['meta_value'] );
	if ( ! is_array( $lead_meta_data ) ) {
		return array();
	}
	WebinarignitionLeadsManager::webinarignition_fix_opt_name( $lead_meta_data );
	return $lead_meta_data;
}

/**
 * {FULLNAME} for live-room CTAs — wiRegForm full_name, display name, or host WP profile.
 *
 * @param object|null $lead           Lead row.
 * @param array       $lead_meta_data Unserialized wiRegForm.
 * @param object|null $webinar_data   Webinar campaign.
 * @return string
 */
function wi_cta_placeholder_fullname( $lead, $lead_meta_data = array(), $webinar_data = null ) {
	$full_name = wi_lead_regform_field_value( $lead_meta_data, 'full_name' );
	if ( '' === $full_name && is_object( $lead ) && function_exists( 'wi_lead_regform_display_name' ) && ! empty( $webinar_data ) ) {
		$full_name = wi_lead_regform_display_name( $lead, $webinar_data );
	}
	if ( '' === $full_name && is_object( $lead ) && ! empty( $lead->name ) ) {
		$full_name = trim( sanitize_text_field( (string) $lead->name ) );
	}
	if ( '' === $full_name && ( ( is_object( $lead ) && ! empty( $lead->wi_host_preview ) ) || ( function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active( $webinar_data ) ) ) ) {
		$user_id = get_current_user_id();
		if ( $user_id > 0 && function_exists( 'wi_get_wp_user_public_display_name' ) ) {
			$full_name = wi_get_wp_user_public_display_name( $user_id, '' );
		}
		if ( '' === $full_name && $user_id > 0 ) {
			$user = wp_get_current_user();
			if ( $user && ! empty( $user->ID ) ) {
				$first = isset( $user->first_name ) ? trim( (string) $user->first_name ) : '';
				$last  = isset( $user->last_name ) ? trim( (string) $user->last_name ) : '';
				$full_name = trim( $first . ' ' . $last );
			}
		}
	}
	return sanitize_text_field( $full_name );
}

/**
 * Registrant email from lead row + wiRegForm meta (optEmail).
 *
 * @param object      $lead_row     Lead DB row.
 * @param object|null $webinar_data Webinar campaign.
 * @return string Sanitized email or empty.
 */
function wi_lead_resolve_email( $lead_row, $webinar_data = null ) {
	if ( ! is_object( $lead_row ) ) {
		return '';
	}
	$email = ! empty( $lead_row->email ) ? sanitize_email( (string) $lead_row->email ) : '';
	if ( '' !== $email ) {
		return $email;
	}
	$lead_id = isset( $lead_row->ID ) ? absint( $lead_row->ID ) : ( isset( $lead_row->id ) ? absint( $lead_row->id ) : 0 );
	if ( $lead_id < 1 || empty( $webinar_data ) || ! class_exists( 'WebinarignitionLeadsManager' ) ) {
		return '';
	}
	$webinar_type = function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ? 'evergreen' : 'live';
	$lead_meta    = WebinarignitionLeadsManager::webinarignition_get_lead_meta( $lead_id, 'wiRegForm', $webinar_type );
	if ( empty( $lead_meta['meta_value'] ) && ! empty( $webinar_data->id ) ) {
		$lead_meta = WebinarignitionLeadsManager::webinarignition_get_lead_meta( $lead_id, 'wiRegForm_' . absint( $webinar_data->id ), $webinar_type );
	}
	if ( empty( $lead_meta['meta_value'] ) ) {
		return '';
	}
	$lead_meta_data = maybe_unserialize( $lead_meta['meta_value'] );
	if ( ! is_array( $lead_meta_data ) ) {
		return '';
	}
	$from_meta = wi_lead_regform_field_value( $lead_meta_data, 'optEmail' );
	if ( '' !== $from_meta ) {
		return sanitize_email( $from_meta );
	}
	$from_meta = wi_lead_regform_field_value( $lead_meta_data, 'email' );
	if ( '' !== $from_meta ) {
		return sanitize_email( $from_meta );
	}
	foreach ( $lead_meta_data as $wi_field_key => $wi_field_val ) {
		$wi_candidate = wi_lead_regform_field_value( $lead_meta_data, $wi_field_key );
		if ( '' !== $wi_candidate && is_email( $wi_candidate ) ) {
			return sanitize_email( $wi_candidate );
		}
	}
	return '';
}

/**
 * Valid WI lead hash in URL (?lid=).
 *
 * @param string $lid Lead hash from URL or POST.
 * @return bool
 */
function wi_qa_lid_hash_is_valid( $lid ) {
	if ( function_exists( 'wi_lid_is_hash' ) ) {
		return wi_lid_is_hash( $lid );
	}
	$lid = trim( (string) $lid );
	return 40 === strlen( $lid ) && (bool) preg_match( '/^[a-f0-9]{40}$/i', $lid );
}

/**
 * Stable synthetic email for orphan / legacy URL lids (private Q&A identity).
 *
 * @param string $lid Lead hash.
 * @return string
 */
function wi_qa_synthetic_email_for_lid_hash( $lid ) {
	$lid = strtolower( trim( (string) $lid ) );
	return $lid . '@wi-qa.link';
}

/**
 * @param string $email Attendee email.
 * @return bool
 */
function wi_qa_is_synthetic_attendee_email( $email ) {
	return (bool) preg_match( '/^[a-f0-9]{40}@wi-qa\.link$/i', (string) $email );
}

/**
 * @param string $email Candidate recipient.
 * @return bool
 */
function wi_qa_mail_recipient_is_deliverable( $email ) {
	$email = sanitize_email( (string) $email );
	if ( '' === $email || ! is_email( $email ) ) {
		return false;
	}
	if ( function_exists( 'wi_qa_is_synthetic_attendee_email' ) && wi_qa_is_synthetic_attendee_email( $email ) ) {
		return false;
	}
	return true;
}

/**
 * Resolve console Q&A answer mail recipient (synthetic @wi-qa.link → real lead email).
 *
 * @param string               $attendee_email Posted/hidden attendee email.
 * @param array|object|null    $question_row   Question row (attr1 = lid hash).
 * @param object|null          $webinar_data   Campaign.
 * @return string Deliverable email or empty.
 */
function wi_qa_resolve_mail_recipient( $attendee_email, $question_row, $webinar_data = null ) {
	$attendee_email = sanitize_email( (string) $attendee_email );
	$question_email = '';
	$question_attr1 = '';
	if ( is_array( $question_row ) ) {
		$question_email = isset( $question_row['email'] ) ? (string) $question_row['email'] : '';
		$question_attr1 = isset( $question_row['attr1'] ) ? (string) $question_row['attr1'] : '';
	} elseif ( is_object( $question_row ) ) {
		$question_email = isset( $question_row->email ) ? (string) $question_row->email : '';
		$question_attr1 = isset( $question_row->attr1 ) ? (string) $question_row->attr1 : '';
	}
	if ( wi_qa_mail_recipient_is_deliverable( $attendee_email ) ) {
		return $attendee_email;
	}
	if ( wi_qa_mail_recipient_is_deliverable( $question_email ) ) {
		return sanitize_email( (string) $question_email );
	}
	if ( function_exists( 'wi_host_preview_lid' ) && wi_host_preview_lid() === trim( $question_attr1 ) ) {
		if ( is_object( $webinar_data ) && ! empty( $webinar_data->host_questions_notifications_email ) ) {
			$host_mail = sanitize_email( (string) $webinar_data->host_questions_notifications_email );
			if ( wi_qa_mail_recipient_is_deliverable( $host_mail ) ) {
				return $host_mail;
			}
		}
	}
	$lid = strtolower( trim( $question_attr1 ) );
	if ( '' !== $lid && function_exists( 'wi_qa_lid_hash_is_valid' ) && wi_qa_lid_hash_is_valid( $lid ) && function_exists( 'wi_qa_resolve_attendee_from_lid' ) ) {
		$lead_row = wi_qa_resolve_attendee_from_lid( $lid, $webinar_data );
		if ( is_object( $lead_row ) && function_exists( 'wi_lead_resolve_email' ) && is_object( $webinar_data ) ) {
			$resolved = wi_lead_resolve_email( $lead_row, $webinar_data );
			if ( wi_qa_mail_recipient_is_deliverable( $resolved ) ) {
				return sanitize_email( $resolved );
			}
		}
		if ( is_object( $lead_row ) && wi_qa_mail_recipient_is_deliverable( $lead_row->email ) ) {
			return sanitize_email( (string) $lead_row->email );
		}
	}
	return '';
}

/**
 * Q&A answer email: space after closing quote before answer text (e.g. "question" answer).
 *
 * @param string $body Rendered email body HTML/text.
 * @return string
 */
function wi_qa_format_answer_email_body( $body ) {
	if ( ! is_string( $body ) || '' === $body ) {
		return $body;
	}
	return preg_replace( '/"(\S)/u', '" $1', $body );
}

/**
 * Node/socket lead scope hash for a participant lid (matches data-lead-hash on #chatQArea).
 *
 * @param string $lid Lead hash.
 * @return string
 */
function wi_qa_participant_lead_hash_for_node( $lid ) {
	$lid = strtolower( trim( (string) $lid ) );
	if ( '' === $lid || ! function_exists( 'wi_qa_lid_hash_is_valid' ) || ! wi_qa_lid_hash_is_valid( $lid ) ) {
		return '';
	}
	return hash( 'sha256', $lid );
}

/**
 * Chat/Q&A storage key: one thread per personal lid (avoids shared-email collisions).
 *
 * @param string      $lid          Lead hash from URL or POST.
 * @param object|null $leadinfo     Optional resolved lead row.
 * @param object|null $webinar_data Campaign.
 * @return string Synthetic or resolved real email for DB chat filter.
 */
function wi_qa_chat_storage_email_for_lead( $lid, $leadinfo = null, $webinar_data = null ) {
	$lid = strtolower( trim( (string) $lid ) );
	if ( function_exists( 'wi_qa_lid_hash_is_valid' ) && wi_qa_lid_hash_is_valid( $lid ) ) {
		return wi_qa_synthetic_email_for_lid_hash( $lid );
	}
	if ( is_object( $leadinfo ) && function_exists( 'wi_lead_resolve_email' ) && is_object( $webinar_data ) ) {
		$resolved = wi_lead_resolve_email( $leadinfo, $webinar_data );
		if ( '' !== $resolved ) {
			return $resolved;
		}
	}
	if ( is_object( $leadinfo ) && ! empty( $leadinfo->email ) ) {
		return sanitize_email( (string) $leadinfo->email );
	}
	return '';
}

/**
 * @param string $lid Lead hash.
 * @return string
 */
function wi_qa_participant_lid_from_request( $lid = '' ) {
	if ( '' === $lid && isset( $_GET['lid'] ) ) {
		$lid = sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) );
	}
	if ( '' === $lid && isset( $_POST['lead'] ) ) {
		$lid = sanitize_text_field( wp_unslash( (string) $_POST['lead'] ) );
	}
	$lid = strtolower( trim( (string) $lid ) );
	if ( function_exists( 'wi_qa_lid_hash_is_valid' ) && wi_qa_lid_hash_is_valid( $lid ) ) {
		return $lid;
	}
	return '';
}

/**
 * SQL fragment + values to load chat rows for one personal lid (new + legacy).
 *
 * @param string      $lead_hash    Lead hash from URL.
 * @param object|null $webinar_data Campaign.
 * @return array{sql:string,values:array}
 */
function wi_qa_chat_identity_where_sql( $lead_hash, $webinar_data = null ) {
	$lead_hash = strtolower( trim( (string) $lead_hash ) );
	if ( ! function_exists( 'wi_qa_lid_hash_is_valid' ) || ! wi_qa_lid_hash_is_valid( $lead_hash ) ) {
		return array(
			'sql'    => '',
			'values' => array(),
		);
	}
	$synthetic = wi_qa_synthetic_email_for_lid_hash( $lead_hash );
	$values    = array( $lead_hash, $synthetic );
	$sql       = ' AND ((attr1 = %s AND email = %s)';
	$real      = '';
	if ( is_object( $webinar_data ) && function_exists( 'wi_resolve_participant_lead' ) ) {
		$lead_row = wi_resolve_participant_lead( $lead_hash, $webinar_data, false );
		if ( is_object( $lead_row ) && function_exists( 'wi_lead_resolve_email' ) ) {
			$real = wi_lead_resolve_email( $lead_row, $webinar_data );
		}
	}
	if ( '' !== $real && is_email( $real ) && strtolower( $real ) !== strtolower( $synthetic ) ) {
		$sql     .= " OR ((attr1 = '' OR attr1 IS NULL) AND email = %s)";
		$values[] = $real;
	}
	$sql .= ')';
	return array(
		'sql'    => $sql,
		'values' => $values,
	);
}

/**
 * Fill empty lead name/email from regform meta for templates, CTA, overlay.
 *
 * @param object      $lead_row     Lead row.
 * @param object|null $webinar_data Campaign.
 * @return object
 */
function wi_hydrate_lead_row_for_display( $lead_row, $webinar_data = null ) {
	if ( ! is_object( $lead_row ) ) {
		return $lead_row;
	}
	if ( function_exists( 'wi_lead_resolve_email' ) ) {
		$resolved_email = wi_lead_resolve_email( $lead_row, $webinar_data );
		if ( '' !== $resolved_email ) {
			$lead_row->email = $resolved_email;
		}
	}
	$name_snap = ! empty( $lead_row->name ) ? trim( (string) $lead_row->name ) : '';
	if ( '' === $name_snap && function_exists( 'wi_lead_regform_display_name' ) && ! empty( $webinar_data ) ) {
		$name_snap = wi_lead_regform_display_name( $lead_row, $webinar_data );
		if ( '' !== $name_snap ) {
			$lead_row->name = $name_snap;
		}
	}
	return $lead_row;
}

/**
 * RAW resolution of a participant lead — no host guard. Internal.
 *
 * Only for callers that must SEE the foreign lead in order to CLASSIFY it (the
 * wi_participant_lid_foreign_for_current_host() detector). Every READER must use
 * wi_resolve_participant_lead() so the central Stufe-B host guard applies.
 *
 * @param string      $lid              Lead hash or numeric id.
 * @param object|null $webinar_data     Campaign.
 * @param bool        $allow_synthetic  Allow orphan valid hash stub.
 * @return object|null
 */
function wi_resolve_participant_lead_raw( $lid, $webinar_data = null, $allow_synthetic = true ) {
	$lid = trim( (string) $lid );
	if ( '' === $lid ) {
		return null;
	}
	$row = null;
	if ( function_exists( 'wi_qa_lid_hash_is_valid' ) && wi_qa_lid_hash_is_valid( $lid ) ) {
		if ( $allow_synthetic && function_exists( 'wi_qa_resolve_attendee_from_lid' ) ) {
			$row = wi_qa_resolve_attendee_from_lid( $lid, $webinar_data );
		} elseif ( function_exists( 'webinarignition_get_lead_info' ) && ! empty( $webinar_data ) ) {
			$row = webinarignition_get_lead_info( $lid, $webinar_data, false );
		}
	} elseif ( function_exists( 'webinarignition_get_lead_info' ) && ! empty( $webinar_data ) ) {
		$row = webinarignition_get_lead_info( $lid, $webinar_data, false );
	}
	if ( is_object( $row ) && function_exists( 'wi_hydrate_lead_row_for_display' ) ) {
		$row = wi_hydrate_lead_row_for_display( $row, $webinar_data );
	}
	return is_object( $row ) ? $row : null;
}

/**
 * Canonical participant lead for live room, CTA, Q&A (DB, legacy hash, optional synthetic stub).
 *
 * Stufe B FUND 1 (2026-10-02) — CENTRAL host guard. This is the ONE resolver every reader
 * (thank-you, room, Q&A, chat, calendar, grid, Ajax) goes through, so the guard lives here
 * once: a logged-in host/admin who opens a FOREIGN ?lid must not receive that lead's
 * name/address. Anonymous participants are untouched (guard returns false), a real logged-in
 * participant without a host signal is untouched, and the host's own address always resolves
 * (self-test). Host PREVIEW is deliberately exempt — there the host is meant to see the lead
 * (wi_participant_lead_is_foreign_for_current_host() knows wi_is_host_preview_request()).
 *
 * Known boundary: a lead that carries only a name and no e-mail cannot be compared, so the
 * guard cannot classify it as foreign and lets it through. That case is not silently guessed.
 *
 * Stufe B FUND C (2026-10-02) — NUMERIC LID GATE. A personal participant link always carries a
 * 40-hex hash (wi_qa_lid_hash_is_valid); a raw numeric lead id is NEVER proof of identity. Without
 * this gate an anonymous guest could send ?lid=<numeric id> (or POST lead=<numeric id>) and the raw
 * lookup would hand back a STRANGER's name/e-mail — the same class as FUND 3 in the chat path.
 * Numeric lids therefore only resolve inside a host preview (wi_is_host_preview_request() /
 * wi_live_room_host_preview_identity_active()); everywhere else identity IS the hash. Trusted
 * server-side callers that resolve a numeric id from their own signed cookie/tab identity do not go
 * through this resolver (see wi_lead_row_from_participant_session / wi_webinar_cookie_get_participant),
 * so cookie-mode participants are untouched.
 *
 * @param string      $lid              Lead hash or numeric id.
 * @param object|null $webinar_data     Campaign.
 * @param bool        $allow_synthetic  Allow orphan valid hash stub.
 * @return object|null
 */
function wi_resolve_participant_lead( $lid, $webinar_data = null, $allow_synthetic = true ) {
	$wi_lid_trim = trim( (string) $lid );
	if ( '' !== $wi_lid_trim && ! wi_qa_lid_hash_is_valid( $wi_lid_trim ) ) {
		$wi_numeric_preview = ( function_exists( 'wi_is_host_preview_request' ) && wi_is_host_preview_request( $webinar_data ) )
			|| ( function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active( $webinar_data ) );
		if ( ! $wi_numeric_preview ) {
			return null;
		}
	}
	$row = wi_resolve_participant_lead_raw( $lid, $webinar_data, $allow_synthetic );
	if ( ! is_object( $row ) ) {
		return null;
	}
	if ( function_exists( 'wi_participant_lead_is_foreign_for_current_host' )
		&& wi_participant_lead_is_foreign_for_current_host( $row, $webinar_data ) ) {
		return null;
	}
	return $row;
}

function wi_qa_resolve_attendee_from_lid( $lid, $webinar_data = null ) {
	$lid = trim( (string) $lid );
	if ( ! wi_qa_lid_hash_is_valid( $lid ) ) {
		return null;
	}
	if ( ! empty( $webinar_data ) && function_exists( 'webinarignition_get_lead_info' ) ) {
		$row = webinarignition_get_lead_info( $lid, $webinar_data, false );
		if ( is_object( $row ) ) {
			if ( empty( $row->email ) && function_exists( 'wi_lead_resolve_email' ) ) {
				$resolved = wi_lead_resolve_email( $row, $webinar_data );
				if ( '' !== $resolved ) {
					$row->email = $resolved;
				}
			}
			if ( ! empty( $row->email ) || ! empty( $row->hash_ID ) ) {
				if ( function_exists( 'wi_hydrate_lead_row_for_display' ) ) {
					$row = wi_hydrate_lead_row_for_display( $row, $webinar_data );
				}
				return $row;
			}
		}
	}
	$stub              = new stdClass();
	$stub->ID          = 0;
	$stub->hash_ID     = strtolower( $lid );
	$stub->app_id      = ( is_object( $webinar_data ) && ! empty( $webinar_data->id ) ) ? absint( $webinar_data->id ) : 0;
	$stub->email       = wi_qa_synthetic_email_for_lid_hash( $lid );
	$stub->name        = '';
	$stub->wi_qa_synthetic = true;
	if ( function_exists( 'wi_hydrate_lead_row_for_display' ) ) {
		$stub = wi_hydrate_lead_row_for_display( $stub, $webinar_data );
	}
	return $stub;
}


/**
 * Lead row by email for console question name resolution.
 *
 * @param int    $webinar_id   Campaign id.
 * @param string $email        Lead email.
 * @param object $webinar_data Webinar campaign.
 * @return object|null
 */
function wi_console_get_lead_row_by_email( $webinar_id, $email, $webinar_data ) {
	$webinar_id = absint( $webinar_id );
	$email      = sanitize_email( $email );
	if ( $webinar_id < 1 || '' === $email || ! is_object( $webinar_data ) ) {
		return null;
	}
	global $wpdb;
	$is_auto = function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data );
	$table   = $wpdb->prefix . ( $is_auto ? 'webinarignition_leads_evergreen' : 'webinarignition_leads' );
	if ( $is_auto ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM `{$table}` WHERE `email` = %s AND `app_id` = %d ORDER BY `date_picked_and_live` DESC LIMIT 1",
				$email,
				$webinar_id
			),
			OBJECT
		);
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return $wpdb->get_row(
		$wpdb->prepare(
			"SELECT * FROM `{$table}` WHERE `email` = %s AND `app_id` = %d LIMIT 1",
			$email,
			$webinar_id
		),
		OBJECT
	);
}


/**
 * Lead hash stored on a Q&A row (attr1 or hash_ID only — never the viewer request lid).
 *
 * @param object $question_row Question row.
 * @return string
 */
function wi_console_question_row_lead_hash( $question_row ) {
	if ( ! is_object( $question_row ) ) {
		return '';
	}
	$candidates = array();
	if ( ! empty( $question_row->attr1 ) ) {
		$candidates[] = (string) $question_row->attr1;
	}
	if ( ! empty( $question_row->hash_ID ) ) {
		$candidates[] = (string) $question_row->hash_ID;
	}
	foreach ( $candidates as $candidate ) {
		$candidate = strtolower( trim( (string) $candidate ) );
		if ( function_exists( 'wi_qa_lid_hash_is_valid' ) && wi_qa_lid_hash_is_valid( $candidate ) ) {
			return $candidate;
		}
	}
	return '';
}

/**
 * Lead row by hash_ID for console / chat name resolution.
 *
 * @param int    $webinar_id   Campaign id.
 * @param string $hash         Lead hash (40 hex).
 * @param object $webinar_data Webinar campaign.
 * @return object|null
 */
function wi_console_get_lead_row_by_hash( $webinar_id, $hash, $webinar_data ) {
	$webinar_id = absint( $webinar_id );
	$hash       = strtolower( trim( (string) $hash ) );
	if ( $webinar_id < 1 || ! is_object( $webinar_data ) || ! function_exists( 'wi_qa_lid_hash_is_valid' ) || ! wi_qa_lid_hash_is_valid( $hash ) ) {
		return null;
	}
	if ( function_exists( 'webinarignition_get_lead_info' ) ) {
		$row = webinarignition_get_lead_info( $hash, $webinar_data, false );
		if ( is_object( $row ) ) {
			return $row;
		}
	}
	global $wpdb;
	$is_auto = function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data );
	$table   = $wpdb->prefix . ( $is_auto ? 'webinarignition_leads_evergreen' : 'webinarignition_leads' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return $wpdb->get_row(
		$wpdb->prepare(
			"SELECT * FROM `{$table}` WHERE `hash_ID` = %s AND `app_id` = %d LIMIT 1",
			$hash,
			$webinar_id
		),
		OBJECT
	);
}

/**
 * Console Q&A: attendee display name from lead meta (full_name / salutation + names).
 *
 * @param object      $question_row Question row (name, email, app_id).
 * @param object|null $webinar_data Webinar campaign.
 * @return string
 */
function wi_console_question_attendee_display_name( $question_row, $webinar_data = null ) {
	if ( ! is_object( $question_row ) ) {
		return '';
	}
	$snapshot = ! empty( $question_row->name ) ? trim( sanitize_text_field( (string) $question_row->name ) ) : '';
	$webinar_id = 0;
	if ( is_object( $webinar_data ) && isset( $webinar_data->id ) ) {
		$webinar_id = absint( $webinar_data->id );
	}
	if ( $webinar_id < 1 && isset( $question_row->app_id ) ) {
		$webinar_id = absint( $question_row->app_id );
	}
	if ( $webinar_id < 1 || empty( $webinar_data ) ) {
		return $snapshot;
	}
	static $cache = array();
	$lead_hash = wi_console_question_row_lead_hash( $question_row );
	if ( '' !== $lead_hash ) {
		$cache_key = $webinar_id . '|h|' . $lead_hash;
		if ( isset( $cache[ $cache_key ] ) ) {
			return $cache[ $cache_key ];
		}
		$lead_row = wi_console_get_lead_row_by_hash( $webinar_id, $lead_hash, $webinar_data );
		if ( is_object( $lead_row ) && function_exists( 'wi_lead_regform_display_name' ) ) {
			$display = wi_lead_regform_display_name( $lead_row, $webinar_data );
			if ( '' !== $display ) {
				$cache[ $cache_key ] = $display;
				return $display;
			}
		}
	}
	$email = ! empty( $question_row->email ) ? sanitize_email( (string) $question_row->email ) : '';
	if ( '' !== $email && ( ! function_exists( 'wi_qa_is_synthetic_attendee_email' ) || ! wi_qa_is_synthetic_attendee_email( $email ) ) ) {
		$cache_key = $webinar_id . '|e|' . strtolower( $email );
		if ( isset( $cache[ $cache_key ] ) ) {
			return $cache[ $cache_key ];
		}
		$lead_row = wi_console_get_lead_row_by_email( $webinar_id, $email, $webinar_data );
		if ( is_object( $lead_row ) && function_exists( 'wi_lead_regform_display_name' ) ) {
			$display = wi_lead_regform_display_name( $lead_row, $webinar_data );
			if ( '' !== $display ) {
				$cache[ $cache_key ] = $display;
				return $display;
			}
		}
	}
	if ( '' !== $snapshot ) {
		return $snapshot;
	}
	return $snapshot;
}



/**
 * Console Q&A: resolve attendee display name from question row id.
 *
 * @param int         $question_id  Question row ID.
 * @param object|null $webinar_data Webinar campaign.
 * @return string
 */
function wi_console_question_attendee_display_name_by_id( $question_id, $webinar_data = null ) {
	$question_id = absint( $question_id );
	if ( $question_id < 1 || ! class_exists( 'WebinarignitionQA' ) ) {
		return '';
	}
	global $wpdb;
	$table = WebinarignitionQA::webinarignition_get_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$question_row = $wpdb->get_row(
		$wpdb->prepare( "SELECT * FROM `{$table}` WHERE `ID` = %d LIMIT 1", $question_id ),
		OBJECT
	);
	if ( ! is_object( $question_row ) ) {
		return '';
	}
	if ( empty( $webinar_data ) && ! empty( $question_row->app_id ) && class_exists( 'WebinarignitionManager' ) ) {
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $question_row->app_id );
	}
	if ( ! function_exists( 'wi_console_question_attendee_display_name' ) ) {
		return ! empty( $question_row->name ) ? trim( (string) $question_row->name ) : '';
	}
	return wi_console_question_attendee_display_name( $question_row, $webinar_data );
}

/**
 * Host live-room preview: WP profile replaces TN lead/cookie for display identity.
 *
 * @param object|null $webinar_data Campaign row.
 * @return bool
 */
function wi_store_host_preview_lead_for_poll( $webinar_data, $leadinfo = null ) {
	if ( ! is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
		return '';
	}
	if ( ! function_exists( 'wi_live_room_host_preview_identity_active' ) || ! wi_live_room_host_preview_identity_active( $webinar_data ) ) {
		return '';
	}
	if ( ( ! is_object( $leadinfo ) || empty( $leadinfo->wi_host_preview ) ) && function_exists( 'wi_live_room_host_identity' ) ) {
		$leadinfo = wi_live_room_host_identity( $webinar_data );
	}
	if ( ! is_object( $leadinfo ) ) {
		return '';
	}
	$key = wp_generate_password( 20, false, false );
	set_transient( 'wi_hp_' . $key, $leadinfo, 15 * MINUTE_IN_SECONDS );
	return $key;
}

/**
 * Host preview poll: resolve lead row stored at page render (admin-ajax may not carry auth cookie).
 *
 * @param string      $key          Key from WEBINARIGNITION.host_preview_key.
 * @param object|null $webinar_data Campaign row.
 * @return object|null
 */
function wi_resolve_host_preview_lead_from_poll_key( $key, $webinar_data = null ) {
	$key = sanitize_text_field( (string) $key );
	if ( '' === $key || ! preg_match( '/^[A-Za-z0-9]{10,32}$/', $key ) ) {
		return null;
	}
	$lead = get_transient( 'wi_hp_' . $key );
	return is_object( $lead ) ? $lead : null;
}

/**
 * ONE truth for "this request is a host/admin preview of the live room".
 *
 * Before this, a preview was recognised in three different spellings in three different places
 * (the plugin's own preview page URL, `?preview=1` and POST `host_view=1`, `lid=11111` here; a
 * raw `isset($_GET['preview'])` in the CTA seed; a raw `$_GET['isPreview']` in the two poll
 * endpoints in inc/callback.php). The CTA locks on the wait/closed/replay surfaces and the
 * identity helpers must all give the SAME answer, so the check lives here once and everyone calls
 * it — wi_live_room_host_preview_identity_active() and wi_woo_cta_example_is_host_preview()
 * included. Accepted spellings:
 *   - the plugin's own preview page URL (WebinarignitionManager::webinarignition_url_is_preview_page())
 *   - `?wi_preview=1` (the marker inc/wi-bot-defense.php:65 already knows)
 *   - `?preview=1` / `?preview=true`
 *   - `?isPreview=true` (the spelling the old poll locks carried, and the one the room's own poll
 *     sends for a preview: assets/webinarignition-cta-live-frontend-a312.js:7853/6006)
 *   - `host_view=1` in the POST body (the room's own form) or in the URL
 *   - `?lid=11111` / `?lead_id=11111` (the preview sentinel lead)
 *
 * A GUEST NEVER PASSES. For everything above the capability gate runs FIRST
 * (wi_current_user_can_live_host_controls(), inc/wi-frontend-functions.php:707: `manage_options`
 * or `edit_published_pages` on a logged-in user). Without it every spelling above is worth
 * nothing — that is exactly what keeps a visitor on the countdown/replay page from pulling CTAs
 * with a hand-typed `?wi_preview=1` or `?isPreview=true`.
 *
 * The two CTA poll endpoints in inc/callback.php add ONE further, cookie-independent proof on top
 * (see wi_cta_ajax_request_is_host_preview() right below): inc/wi-frontend-functions.php is not
 * loaded inside admin-ajax at all (Webinarignition::frontend_includes() runs only when
 * `! is_admin()`; measured 2026-09-29 on the demo, see the note in inc/wi-woo-cta-example.php:334),
 * so without a second proof a host preview would lose its CTAs on a non-live surface. That second
 * proof is a server-issued token, never a query spelling, and it deliberately does NOT live in this
 * function: this one stays exactly "spelling AND capability" so a guest can never talk it into a
 * `true`.
 *
 * @param object|null $webinar_data Campaign row (unused, kept for signature parity).
 * @return bool
 */
function wi_is_host_preview_request( $webinar_data = null ) {
	unset( $webinar_data );
	// Guests and ordinary participants never qualify — the capability check comes first.
	if ( ! function_exists( 'wi_current_user_can_live_host_controls' ) || ! wi_current_user_can_live_host_controls() ) {
		return false;
	}
	// 1) The plugin's own preview page.
	if ( class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_url_is_preview_page() ) {
		return true;
	}
	// 2) Explicit preview flags — every spelling that is in use.
	if ( isset( $_GET['wi_preview'] ) && wp_validate_boolean( wp_unslash( $_GET['wi_preview'] ) ) ) {
		return true;
	}
	if ( isset( $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) ) ) {
		return true;
	}
	if ( isset( $_GET['isPreview'] ) && 'true' === strtolower( trim( (string) wp_unslash( $_GET['isPreview'] ) ) ) ) {
		return true;
	}
	// 3) host_view — POST (the room's own form) and GET (a hand-built preview link).
	if ( ! empty( $_POST['host_view'] ) && '1' === (string) wp_unslash( $_POST['host_view'] ) ) {
		return true;
	}
	if ( ! empty( $_GET['host_view'] ) && '1' === (string) wp_unslash( $_GET['host_view'] ) ) {
		return true;
	}
	// 4) The preview sentinel lead id.
	$wi_preview_lid = '';
	if ( isset( $_GET['lid'] ) ) {
		$wi_preview_lid = trim( (string) wp_unslash( $_GET['lid'] ) );
	} elseif ( isset( $_GET['lead_id'] ) ) {
		$wi_preview_lid = trim( (string) wp_unslash( $_GET['lead_id'] ) );
	}
	if ( '11111' === $wi_preview_lid ) {
		return true;
	}
	return false;
}

/**
 * CTA payload request: host preview — the answer the two AJAX poll endpoints need.
 *
 * It is wi_is_host_preview_request() OR the server-issued preview POLL KEY. The key is a 20-char
 * random token handed out only while a preview page is rendered (wi_store_host_preview_lead_for_poll(),
 * 15-minute transient) and sent back by the preview's own poll
 * (assets/webinarignition-cta-live-frontend-a312.js: settings.host_preview_key). It is needed
 * because admin-ajax never loads inc/wi-frontend-functions.php — measured 2026-09-29 on the demo:
 * `function_exists('wi_current_user_can_live_host_controls')` is false inside the CTA poll, so the
 * capability gate above can never answer there. The same reason
 * wi_woo_cta_example_is_host_preview() uses this key (see its note). Nothing a caller can GUESS,
 * and no participant's page ever carries it (the key is created only while
 * wi_live_room_host_preview_identity_active() held true at render).
 *
 * @param object|null $webinar_data     Campaign row.
 * @param string      $preview_poll_key Preview key from the request, or ''.
 * @return bool
 */
function wi_cta_ajax_request_is_host_preview( $webinar_data = null, $preview_poll_key = '' ) {
	if ( function_exists( 'wi_is_host_preview_request' ) && wi_is_host_preview_request( $webinar_data ) ) {
		return true;
	}
	$preview_poll_key = trim( (string) $preview_poll_key );
	if ( '' === $preview_poll_key || ! function_exists( 'wi_resolve_host_preview_lead_from_poll_key' ) ) {
		return false;
	}
	return is_object( wi_resolve_host_preview_lead_from_poll_key( $preview_poll_key, $webinar_data ) );
}

/**
 * Host live-room preview: is the CURRENT request such a preview?
 *
 * 2026-10-01 (Tobias): the raw checks that used to live here (URL preview page, `?preview`,
 * POST `host_view`, `lid=11111`) moved into wi_is_host_preview_request() without a loss — that
 * function knows those four and additionally `wi_preview` and `isPreview=true`, and it carries
 * the same capability gate (guests out). ONE truth instead of two that could drift apart.
 *
 * @param object|null $webinar_data Campaign row (unused, kept for existing callers).
 * @return bool
 */
function wi_live_room_host_preview_identity_active( $webinar_data = null ) {
	return function_exists( 'wi_is_host_preview_request' ) && wi_is_host_preview_request( $webinar_data );
}

/**
 * True when a registration/CTA value is still an unreplaced editor placeholder token.
 *
 * TITLE, SALUTATION and SALUTATION_CODE joined the list on 2026-09-30 (Tobias: "niemals ein
 * Platzhalter-Wort oder ein Rest ({EMAIL}, EMAIL, TITLE, 0)"): the one-click link the console
 * hands the host carries `sal=SALUTATION` (and before that a `sal=TITLE` that put the WEBINAR
 * title into the registrant's salutation box — see inc/assets/class-admin-scripts.php), and a
 * participant who opens such a link before anything filled it must get an EMPTY field, never
 * the word.
 *
 * @param string $value Raw value.
 * @return bool
 */
function wi_is_cta_placeholder_literal( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return false;
	}
	if ( preg_match( '/^\{[A-Z0-9_:]+\}$/', $value ) ) {
		return true;
	}
	$decoded = rawurldecode( $value );
	if ( $decoded !== $value && preg_match( '/^\{[A-Z0-9_:]+\}$/', $decoded ) ) {
		return true;
	}
	return in_array( strtoupper( $value ), array( 'FIRSTNAME', 'EMAIL', 'REASON', 'LASTNAME', 'FULLNAME', 'PHONENUM', 'NAME', 'TITLE', 'SALUTATION', 'SALUTATION_CODE' ), true );
}

/**
 * True when logged-in host preview should use WP profile for CTA placeholders / reg prefill.
 *
 * @param object|null $webinar_data Campaign row.
 * @return bool
 */
function wi_is_host_wp_profile_cta_context( $webinar_data = null ) {
	if ( ! function_exists( 'wi_current_user_can_live_host_controls' ) || ! wi_current_user_can_live_host_controls() ) {
		return false;
	}
	if ( function_exists( 'wi_has_real_participant_session' ) && wi_has_real_participant_session( $webinar_data ) ) {
		return false;
	}
	if ( function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active( $webinar_data ) ) {
		return true;
	}
	if ( function_exists( 'wi_is_advanced_iframe_cta_embed_page' ) && wi_is_advanced_iframe_cta_embed_page() ) {
		return true;
	}
	return false;
}

/**
 * Synthetic lead row from the logged-in WP user profile.
 *
 * @return object|null Lead-shaped stdClass or null.
 */
function wi_synthetic_lead_from_current_wp_user() {
	$user = wp_get_current_user();
	if ( ! $user || empty( $user->ID ) || empty( $user->user_email ) || ! is_email( $user->user_email ) ) {
		return null;
	}
	$display_name = function_exists( 'wi_get_wp_user_public_display_name' )
		? wi_get_wp_user_public_display_name( (int) $user->ID, '' )
		: trim( (string) $user->display_name );
	$first = isset( $user->first_name ) ? trim( (string) $user->first_name ) : '';
	$last  = isset( $user->last_name ) ? trim( (string) $user->last_name ) : '';
	if ( '' === $first && '' !== $display_name ) {
		$parts = preg_split( '/\s+/', $display_name, 2 );
		$first = isset( $parts[0] ) ? $parts[0] : '';
		$last  = isset( $parts[1] ) ? $parts[1] : '';
	}
	if ( '' === $display_name && '' !== $first ) {
		$display_name = trim( $first . ' ' . $last );
	}
	$lead                    = new stdClass();
	$lead->ID                = 0;
	$lead->hash_ID           = '11111';
	$lead->name              = $display_name;
	$lead->email             = sanitize_email( (string) $user->user_email );
	$lead->wi_host_preview   = true;
	return $lead;
}

/**
 * Host WP profile lead for live CTA placeholders (preview room or CTA iframe embed).
 *
 * @param object|null $webinar_data Campaign row.
 * @return object|null Lead-shaped stdClass or null.
 */
function wi_host_wp_profile_lead_for_cta( $webinar_data = null ) {
	if ( ! wi_is_host_wp_profile_cta_context( $webinar_data ) ) {
		return null;
	}
	return wi_synthetic_lead_from_current_wp_user();
}

/**
 * True when a lead row is a stored registrant (not host-preview / dummy 11111).
 *
 * @param object|null $leadinfo Lead row.
 * @return bool
 */
function wi_global_lead_shortcode_is_real_lead_row( $leadinfo ) {
	if ( ! is_object( $leadinfo ) ) {
		return false;
	}
	if ( ! empty( $leadinfo->wi_host_preview ) ) {
		return false;
	}
	$hash = ! empty( $leadinfo->hash_ID ) ? trim( (string) $leadinfo->hash_ID ) : '';
	if ( '' !== $hash && '11111' !== $hash && function_exists( 'wi_qa_lid_hash_is_valid' ) && wi_qa_lid_hash_is_valid( $hash ) ) {
		return true;
	}
	$id = isset( $leadinfo->ID ) ? trim( (string) $leadinfo->ID ) : '';
	if ( '' !== $id && '11111' !== $id && is_numeric( $id ) && (int) $id > 0 ) {
		return true;
	}
	return false;
}

/**
 * Lead row for global_lead_* shortcodes: real session, CTA host profile, or logged-in editor.
 *
 * @param object|null $webinar_data Campaign row.
 * @param object|false|null $leadinfo  From global template vars.
 * @param bool        $is_preview    Admin preview page (keep dummy lead).
 * @return object|null
 */
function wi_global_lead_shortcode_resolved_lead( $webinar_data, $leadinfo, $is_preview = false ) {
	if ( $is_preview && is_object( $leadinfo ) ) {
		return $leadinfo;
	}

	if ( function_exists( 'wi_has_real_participant_session' ) && wi_has_real_participant_session( $webinar_data ) ) {
		if ( function_exists( 'wi_lead_row_from_participant_session' ) ) {
			$session_lead = wi_lead_row_from_participant_session( $webinar_data );
			if ( is_object( $session_lead ) ) {
				return $session_lead;
			}
		}
		if ( is_object( $leadinfo ) && wi_global_lead_shortcode_is_real_lead_row( $leadinfo ) ) {
			return $leadinfo;
		}
	}

	if ( is_object( $leadinfo ) && wi_global_lead_shortcode_is_real_lead_row( $leadinfo ) ) {
		return $leadinfo;
	}

	if ( is_object( $leadinfo ) && ! empty( $leadinfo->wi_host_preview ) ) {
		return $leadinfo;
	}

	if ( function_exists( 'wi_host_wp_profile_lead_for_cta' ) ) {
		$cta_lead = wi_host_wp_profile_lead_for_cta( $webinar_data );
		if ( is_object( $cta_lead ) ) {
			return $cta_lead;
		}
	}

	if ( function_exists( 'wi_has_real_participant_session' ) && wi_has_real_participant_session( $webinar_data ) ) {
		return null;
	}

	if ( function_exists( 'wi_current_user_can_live_host_controls' ) && wi_current_user_can_live_host_controls() ) {
		if ( function_exists( 'wi_synthetic_lead_from_current_wp_user' ) ) {
			$admin_lead = wi_synthetic_lead_from_current_wp_user();
			if ( is_object( $admin_lead ) ) {
				return $admin_lead;
			}
		}
	}

	return null;
}

/**
 * Guest placeholder for global lead shortcodes without a registrant session.
 *
 * @return string Escaped HTML.
 */
function wi_global_lead_shortcode_guest_placeholder() {
	return esc_html_x( 'Visible after registration', 'user_journey', 'webinar-ignition' );
}

/**
 * Display value for global_lead_name / global_lead_email shortcodes.
 *
 * @param object|null $webinar_data Campaign row.
 * @param object|false|null $leadinfo  From global template vars.
 * @param string      $field         name|email.
 * @param bool        $is_preview    Admin preview page.
 * @return string Escaped HTML.
 */
function wi_global_lead_shortcode_field_value( $webinar_data, $leadinfo, $field, $is_preview = false ) {
	$field = ( 'email' === $field ) ? 'email' : 'name';
	$lead  = wi_global_lead_shortcode_resolved_lead( $webinar_data, $leadinfo, $is_preview );
	if ( is_object( $lead ) ) {
		if ( 'email' === $field ) {
			if ( ! empty( $lead->email ) && ( ! function_exists( 'wi_qa_is_synthetic_attendee_email' ) || ! wi_qa_is_synthetic_attendee_email( $lead->email ) ) ) {
				return esc_html( (string) $lead->email );
			}
		} elseif ( ! empty( $lead->name ) ) {
			return esc_html( (string) $lead->name );
		}
	}
	return wi_global_lead_shortcode_guest_placeholder();
}

/**
 * Synthetic lead row from logged-in host WP profile (preview / host_view).
 *
 * @param object|null $webinar_data Campaign row.
 * @return object|null Lead-shaped stdClass or null.
 */
function wi_live_room_host_identity( $webinar_data = null ) {
	if ( ! wi_live_room_host_preview_identity_active( $webinar_data ) ) {
		return null;
	}
	return wi_synthetic_lead_from_current_wp_user();
}

/**
 * Synthetic host-preview lead hash (never a real TN row).
 *
 * @return string
 */
function wi_host_preview_lid() {
	return '11111';
}

/**
 * Ist der Wert eine Teilnehmer-Kennung, also ein 40-Hex-Hash?
 *
 * Eine rohe Zahlen-ID ist kein Beleg für Identität (siehe wi_resolve_participant_lead()) und
 * zählt hier nicht. Eine Stelle für die Regel, damit Leser und Prüfung nicht auseinanderlaufen.
 *
 * @param mixed $value Kandidat aus dem Aufruf.
 * @return bool
 */
function wi_participant_request_value_is_hash( $value ) {
	if ( ! is_scalar( $value ) ) {
		return false;
	}
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return false;
	}
	if ( function_exists( 'wi_lid_is_hash' ) ) {
		return wi_lid_is_hash( $value );
	}
	return 40 === strlen( $value ) && (bool) preg_match( '/^[a-f0-9]{40}$/i', $value );
}

/**
 * Teilnehmer-Kennung aus dem laufenden Aufruf, oder '' wenn keine da ist.
 *
 * Eine Stelle für den Zugriff auf die Superglobalen, damit die Prüfungen darunter nicht jede für
 * sich liest. Drei Namen, in dieser Reihenfolge, je zuerst GET, dann POST:
 *
 *   - `lid`:        der Teilnehmerlink selbst (`?lid=<40-hex>&wi_state=live`), auch im Cookie-Fall.
 *   - `lead_id`:    die AJAX-Endpunkte des Raums schicken die Kennung so (inc/callback.php:10252,
 *                   10286, 10324, 10367; inc/assets/class-frontend-scripts.php). Ohne diesen Namen
 *                   wäre der Besuch des Administrators in genau dem Aufruf unerkannt geblieben, der
 *                   den Lead-Status schreibt (gemessen auf QA 2026-11-03).
 *   - `lead`:       der Funnel-Handler schickt die Kennung so (assets/wi-funnel-events.js:19).
 *
 * Nur ein 40-Hex-Hash gilt. Ein Kandidat, der kein Hash ist, wird übersprungen und der nächste
 * Name probiert; Zahlen-IDs sind kein Beleg für Identität.
 *
 * @return string 40-Hex-Hash oder ''.
 */
function wi_participant_test_request_lid() {
	// Nur vergleichen, nie speichern: der Hash bleibt unverändert, damit die Prüfung stimmt.
	// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- reiner Hash-Vergleich, kein Speichern.
	foreach ( array( 'lid', 'lead_id', 'lead' ) as $wi_key ) {
		$wi_value = '';
		if ( isset( $_GET[ $wi_key ] ) && is_scalar( $_GET[ $wi_key ] ) ) {
			$wi_value = trim( (string) wp_unslash( $_GET[ $wi_key ] ) );
		} elseif ( isset( $_POST[ $wi_key ] ) && is_scalar( $_POST[ $wi_key ] ) ) {
			$wi_value = trim( (string) wp_unslash( $_POST[ $wi_key ] ) );
		}
		if ( wi_participant_request_value_is_hash( $wi_value ) ) {
			return $wi_value;
		}
	}
	// phpcs:enable

	return '';
}

/**
 * Testet der angemeldete Seiten-Administrator gerade einen echten Teilnehmerlink?
 *
 * Der Host klickt denselben Link, den ein Teilnehmer bekommt (`?lid=<40-hex>&wi_state=live`),
 * um zu sehen, was der Teilnehmer sieht. Ohne diese Ausnahme stuft
 * wi_participant_lead_is_foreign_for_current_host() den fremden Lead als fremd ein, der Raum
 * zeigt „Dieser Link ist nicht mehr gültig“, und der Besuch landet in der Teilnahme-Zahl.
 *
 * Bewusst nur `manage_options` (§15): ein Redakteur behält seine eigene Teilnehmer-Identität,
 * die Rolle `webinarignition_host` bleibt gesperrt. Die Ausnahme hängt an der Lid aus dem
 * AUFRUF, nicht am Hash der aufgelösten Zeile: der ist nach dem Auflösen immer 40-hex und würde
 * die Prüfung auf „ist Administrator“ schrumpfen lassen, also auch für Aufrufer ohne
 * Teilnehmerlink gelten (Kalender-Export, inc/wi-frontend-functions.php). Wird ein Lid
 * übergeben, muss es GENAU die Lid des Aufrufs sein; ein Administrator mit `?lid=<hash>` kann
 * damit nicht beliebige andere Leads als Test deklarieren.
 *
 * Der Schreib-Schutz wi_participant_cookie_block_foreign_host() bleibt absichtlich unberührt:
 * hier wird LESEN und NICHT-ZÄHLEN erlaubt, niemals das Schreiben einer fremden Identität in
 * den Browser des Administrators.
 *
 * @param string|null $lid Zu prüfender Lead-Hash; ohne Angabe genügt ein Teilnehmerlink im Aufruf.
 * @return bool True nur für einen Administrator mit echtem Teilnehmerlink im Aufruf.
 */
function wi_request_is_admin_participant_test( $lid = null ) {
	if ( ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in() ) {
		return false;
	}
	if ( ! function_exists( 'user_can' ) || ! user_can( get_current_user_id(), 'manage_options' ) ) {
		return false;
	}
	$wi_request_lid = wi_participant_test_request_lid();
	if ( '' === $wi_request_lid ) {
		return false;
	}
	if ( null === $lid ) {
		return true;
	}
	if ( ! is_scalar( $lid ) ) {
		return false;
	}
	return 0 === strcasecmp( trim( (string) $lid ), $wi_request_lid );
}

/**
 * Gehört diese Lead-Zeile dem angemeldeten Benutzer?
 *
 * Vergleich über die E-Mail. Der eigene Lead ist ein echter Teilnehmer-Besuch und darf nicht als
 * Host-Test durchgehen, sonst bliebe die eigene Anmeldung ungezählt. Fehlt die Adresse auf einer
 * der beiden Seiten, ist die Frage nicht beantwortbar und die Antwort bleibt false (kein stiller
 * Treffer über einen leeren Wert).
 *
 * @param object $lead  Aufgelöste Lead-Zeile.
 * @param string $email Bereits aufgelöste Adresse (leer = aus der Zeile lesen).
 * @return bool
 */
function wi_lead_row_belongs_to_current_user( $lead, $email = '' ) {
	if ( ! is_object( $lead ) || ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in() ) {
		return false;
	}
	$wi_user       = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
	$wi_own_email  = ( is_object( $wi_user ) && isset( $wi_user->user_email ) ) ? sanitize_email( (string) $wi_user->user_email ) : '';
	$wi_lead_email = '' !== (string) $email
		? sanitize_email( (string) $email )
		: ( isset( $lead->email ) ? sanitize_email( (string) $lead->email ) : '' );
	if ( '' === $wi_own_email || '' === $wi_lead_email ) {
		return false;
	}
	return 0 === strcasecmp( $wi_own_email, $wi_lead_email );
}

/**
 * Skip lead_status DB writes during admin/host preview AJAX.
 *
 * @param mixed $lead_id POST lead_id (numeric id or hash).
 * @return bool
 */
function wi_ajax_skip_lead_status_write( $lead_id = null ) {
	// Host-Test (2026-11-03): ein Administrator, der einen echten Teilnehmerlink öffnet, schreibt
	// keinen Status. Die Prüfung hängt am GEPRÜFTEN Lead: übergeben wird die Lead-Kennung des
	// Aufrufs (die Aufrufer in inc/callback.php reichen `lead_id` aus dem Formular weiter), und
	// wi_request_is_admin_participant_test() akzeptiert sie nur, wenn sie genau die Lid des
	// Aufrufs ist. Ein Administrator mit `?lid=<hash>` kann damit keinen fremden `lead_id`
	// stilllegen, und ohne übergebene Kennung wird nichts übersprungen.
	if ( null !== $lead_id && function_exists( 'wi_request_is_admin_participant_test' )
		&& wi_request_is_admin_participant_test( $lead_id ) ) {
		return true;
	}
	if ( isset( $_POST['is_preview_page'] ) && wp_validate_boolean( wp_unslash( $_POST['is_preview_page'] ) ) ) {
		return true;
	}
	if ( isset( $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) ) ) {
		return true;
	}
	if ( isset( $_POST['preview'] ) && wp_validate_boolean( wp_unslash( $_POST['preview'] ) ) ) {
		return true;
	}
	if ( function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active() ) {
		return true;
	}
	if ( class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_url_is_preview_page() ) {
		return true;
	}
	$host_lid = wi_host_preview_lid();
	if ( null !== $lead_id ) {
		$lid_raw = trim( (string) $lead_id );
		if ( '' === $lid_raw || '0' === $lid_raw || $host_lid === $lid_raw ) {
			return true;
		}
	}
	if ( isset( $_GET['lid'] ) ) {
		$get_lid = trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) );
		if ( $host_lid === $get_lid ) {
			return true;
		}
	}
	if ( isset( $_POST['lid'] ) ) {
		$post_lid = trim( sanitize_text_field( wp_unslash( (string) $_POST['lid'] ) ) );
		if ( $host_lid === $post_lid ) {
			return true;
		}
	}
	return false;
}

/**
 * Live room / preview: host WP display name first, else lead regform name.
 *
 * @param object|null $webinar_data Campaign row.
 * @param object|null $leadinfo     Lead row.
 * @return string
 */
function wi_get_live_room_actor_display_name( $webinar_data = null, $leadinfo = null ) {
	if ( function_exists( 'wi_current_user_can_live_host_controls' ) && wi_current_user_can_live_host_controls() ) {
		$host_name = wi_get_wp_user_public_display_name( get_current_user_id(), '' );
		if ( '' !== $host_name ) {
			return $host_name;
		}
	}
	if ( is_object( $leadinfo ) ) {
		$snap = ! empty( $leadinfo->name ) ? trim( sanitize_text_field( (string) $leadinfo->name ) ) : '';
		if ( '' === $snap && function_exists( 'wi_lead_regform_display_name' ) && ! empty( $webinar_data ) ) {
			$snap = wi_lead_regform_display_name( $leadinfo, $webinar_data );
		}
		if ( '' !== $snap ) {
			return $snap;
		}
	}
	return __( 'Guest', 'webinar-ignition' );
}

/**
 * Host/admin chat Q&A: load all campaign messages (preview / host_view), not one lead email.
 *
 * @return bool
 */
function wi_chat_qa_host_should_load_all_messages() {
	if ( ! function_exists( 'wi_current_user_can_live_host_controls' ) || ! wi_current_user_can_live_host_controls() ) {
		return false;
	}
	if ( ! empty( $_POST['host_view'] ) && '1' === (string) wp_unslash( $_POST['host_view'] ) ) {
		return true;
	}
	if ( class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_url_is_preview_page() ) {
		return true;
	}
	return ! empty( $_GET['preview'] );
}

/**
 * Live chat status for console badge (read-only): off | on | onshow.
 *
 * @param object|null $webinar_data WI webinar row.
 * @return array{state:string,label:string,tip:string,bg:string}
 */
function wi_get_live_chat_status_display( $webinar_data ) {
	$qa_type = '';
	if ( is_object( $webinar_data ) && isset( $webinar_data->webinar_qa ) ) {
		$qa_type = trim( (string) $webinar_data->webinar_qa );
	}
	/* Die Plakette traegt weisse Schrift. Transluzente Flaechen (rgba 0.5 - 0.55) wurden auf
	   dem cremefarbenen Grund so hell, dass "Chat: ON" weiss auf weiss stand (gemessen
	   2026-11-12: 1,00:1, nur noch ein leerer Kasten). Jetzt drei feste, deckende Status-
	   Toene, auf denen weiss mindestens 4,5:1 erreicht: grau 5,1, gruen 5,4, bernstein 6,3. */
	if ( 'chat' !== $qa_type ) {
		return array(
			'state' => 'off',
			'label' => __( 'Chat: Off', 'webinar-ignition' ),
			'tip'   => __( 'Chat Q&A not selected in webinar settings.', 'webinar-ignition' ),
			'bg'    => '#6b6f75',
		);
	}
	$webinar_id = ( is_object( $webinar_data ) && isset( $webinar_data->id ) ) ? (int) $webinar_data->id : 0;
	$visible    = $webinar_id > 0 && ( 1 === (int) get_option( 'webinarignition_live_qa_visible_' . $webinar_id, 0 ) );
	if ( $visible ) {
		return array(
			'state' => 'onshow',
			'label' => __( 'Chat: ON&Show', 'webinar-ignition' ),
			'tip'   => __( 'Chat is enabled and visible to attendees in the live room.', 'webinar-ignition' ),
			'bg'    => '#0f7a3d',
		);
	}
	return array(
		'state' => 'on',
		'label' => __( 'Chat: ON', 'webinar-ignition' ),
		'tip'   => __( 'Chat Q&A is selected; sidebar may be hidden in the live room.', 'webinar-ignition' ),
		'bg'    => '#8a5300',
	);
}

/**
 * WordPress profile "Öffentlicher Name" (display_name) for a user ID.
 *
 * @param int    $user_id  WP user ID.
 * @param string $fallback Used when user or display_name is missing.
 * @return string
 */
function wi_get_wp_user_public_display_name( $user_id, $fallback = '' ) {
	$user_id = absint( $user_id );
	if ( $user_id > 0 ) {
		$user = get_userdata( $user_id );
		if ( $user ) {
			$display = isset( $user->display_name ) ? trim( (string) $user->display_name ) : '';
			if ( '' !== $display ) {
				return $display;
			}
			$first = isset( $user->first_name ) ? trim( (string) $user->first_name ) : '';
			$last  = isset( $user->last_name ) ? trim( (string) $user->last_name ) : '';
			$composed = trim( $first . ' ' . $last );
			if ( '' !== $composed ) {
				return $composed;
			}
			$nick = isset( $user->nickname ) ? trim( (string) $user->nickname ) : '';
			if ( '' !== $nick ) {
				return $nick;
			}
			$login = isset( $user->user_login ) ? trim( (string) $user->user_login ) : '';
			if ( '' !== $login ) {
				return $login;
			}
		}
	}
	$fallback = is_string( $fallback ) ? trim( $fallback ) : '';
	return $fallback;
}

/**
 * Q&A answer author: resolve from support user ID (attr2), else legacy attr3 snapshot.
 *
 * @param array|object $row Question or answer row with attr2 and attr3.
 * @return string
 */
function wi_resolve_qa_answer_author( $row ) {
	if ( empty( $row ) ) {
		return '';
	}
	$user_id  = 0;
	$fallback = '';
	$snapshot = '';
	if ( is_array( $row ) ) {
		$user_id  = isset( $row['attr2'] ) ? $row['attr2'] : 0;
		$fallback = isset( $row['attr3'] ) ? $row['attr3'] : '';
		$snapshot = isset( $row['attr5'] ) ? $row['attr5'] : '';
	} elseif ( is_object( $row ) ) {
		$user_id  = isset( $row->attr2 ) ? $row->attr2 : 0;
		$fallback = isset( $row->attr3 ) ? $row->attr3 : '';
		$snapshot = isset( $row->attr5 ) ? $row->attr5 : '';
	}
	$name = wi_get_wp_user_public_display_name( $user_id, $fallback );
	if ( '' === $name ) {
		$snapshot = is_string( $snapshot ) ? trim( $snapshot ) : '';
		if ( '' !== $snapshot ) {
			$name = $snapshot;
		}
	}
	return $name;
}

/**
 * Render stored email signature HTML for outbound/preview emails.
 *
 * @param string $signature Raw signature from option/editor.
 * @return string
 */
function wi_format_email_signature_html( $signature ) {
	if ( empty( $signature ) ) {
		return '';
	}

	return wp_kses_post( wpautop( do_shortcode( $signature ) ) );
}

/**
 * Insert plain attachment images in the email signature editor (no caption shortcode).
 */
function wi_email_signature_image_send_to_editor( $html, $id, $caption, $title, $align, $url, $size, $alt ) {
	if ( ! is_admin() || empty( $_GET['page'] ) || 'webinarignition_settings' !== $_GET['page'] ) {
		return $html;
	}

	if ( empty( $_GET['tab'] ) || 'email-templates' !== $_GET['tab'] ) {
		return $html;
	}

	$attrs = array();
	if ( ! empty( $alt ) ) {
		$attrs['alt'] = $alt;
	}
	if ( ! empty( $align ) ) {
		$attrs['class'] = 'align' . $align;
	}

	$image = wp_get_attachment_image( $id, $size, false, $attrs );

	return $image ? $image : $html;
}
add_filter( 'image_send_to_editor', 'wi_email_signature_image_send_to_editor', 10, 8 );

if ( ! function_exists( 'wi_durable_mark_get' ) ) {
	/**
	 * #A1451: an expiring mark that survives an object-cache flush.
	 *
	 * Same idea as wi_mail_cron_log_state_already_written() in schedule_email_live.php, but with
	 * the plain get/set/delete shape of the transient API so a call site only swaps the function
	 * name. On a site with a persistent object cache (Redis — the Cloudways and Kinsta default) a
	 * transient WITH an expiry is stored ONLY in that cache: measured on staging, get_transient()
	 * returned the mark while wp_options held no row at all. Every flush (deploy, plugin update,
	 * cache purge) therefore drops it.
	 *
	 * For a cache that is fine — it is rebuilt. For a mark that guards a side effect it is not:
	 * the four call sites moved over here each pay for a lost mark with a duplicate mail, a
	 * duplicate integration hook, a duplicate webinar, or a banner the host never sees again.
	 *
	 * An option is read through the object cache just the same, but falls back to the database
	 * row, so a flush costs one query instead of a wrong side effect. Autoload stays off — none of
	 * these are needed on a front-end request.
	 *
	 * @param string $key Mark name (unchanged from the transient key it replaces).
	 * @return mixed Stored value, or false when absent or expired.
	 */
	function wi_durable_mark_get( $key ) {
		$key = (string) $key;
		if ( '' === $key ) {
			return false;
		}
		$row = get_option( $key, null );
		if ( ! is_array( $row ) || ! isset( $row['exp'] ) ) {
			// Upgrade window: a mark set as a transient before this release is still honoured,
			// so the release itself cannot cause the very duplicate this guard exists to stop.
			return get_transient( $key );
		}
		if ( (int) $row['exp'] > 0 && time() >= (int) $row['exp'] ) {
			delete_option( $key );
			return false;
		}
		return isset( $row['v'] ) ? $row['v'] : true;
	}
}

if ( ! function_exists( 'wi_durable_mark_set' ) ) {
	/**
	 * Store an expiring mark that survives a cache flush. See wi_durable_mark_get().
	 *
	 * @param string $key   Mark name.
	 * @param mixed  $value Value to remember (true when the mark itself is the information).
	 * @param int    $ttl   Seconds until the mark expires (0 = no expiry).
	 * @return void
	 */
	function wi_durable_mark_set( $key, $value = true, $ttl = 0 ) {
		$key = (string) $key;
		if ( '' === $key ) {
			return;
		}
		$ttl = (int) $ttl;
		update_option(
			$key,
			array(
				'v'   => $value,
				'exp' => $ttl > 0 ? time() + $ttl : 0,
			),
			false
		);
	}
}

if ( ! function_exists( 'wi_durable_mark_delete' ) ) {
	/**
	 * Remove an expiring mark. See wi_durable_mark_get().
	 *
	 * @param string $key Mark name.
	 * @return void
	 */
	function wi_durable_mark_delete( $key ) {
		$key = (string) $key;
		if ( '' === $key ) {
			return;
		}
		delete_option( $key );
		// The legacy transient of the same name may still exist during the upgrade window.
		delete_transient( $key );
	}
}

// ---------------------------------------------------------------------------------------------
// Saving a campaign merges into what is stored — it does not replace it.
//
// Why (measured 2026-08-27, customer site webinar.campfiremarketing.de, campaign 22): the save
// path rebuilt the whole campaign object from $_POST and wrote it over the option row. Every
// field the form did not carry was gone in one write. Three hand-kept "restore this key"
// lists had grown in inc/callback2.php, one per incident — and all three only fire when the
// key is MISSING. Campaign 22 lost all six mail templates with the keys PRESENT and empty,
// so none of them caught it. The default was the defect: these helpers turn it around.
// ---------------------------------------------------------------------------------------------

if ( ! function_exists( 'wi_campaign_declared_form_scope' ) ) {
	/**
	 * Field names the submitted editApp form actually rendered.
	 *
	 * The browser sends this list with every save (`wi_form_fields`, `wi_form_checkboxes`).
	 * Only a name on that list may be emptied by the save; anything else keeps what is stored,
	 * because the host never had it in front of them and cannot have meant to clear it.
	 *
	 * @param string $raw Comma separated field names as posted.
	 * @return string[] Unique field names, array brackets removed.
	 */
	function wi_campaign_declared_form_scope( $raw ) {
		$raw = is_string( $raw ) ? $raw : '';
		if ( '' === $raw ) {
			return array();
		}
		$names = array();
		foreach ( explode( ',', $raw ) as $name ) {
			$name = trim( (string) $name );
			if ( '[]' === substr( $name, -2 ) ) {
				$name = substr( $name, 0, -2 );
			}
			$name = preg_replace( '/[^A-Za-z0-9_\-]/', '', $name );
			if ( '' !== $name ) {
				$names[ $name ] = true;
			}
		}
		return array_keys( $names );
	}
}

if ( ! function_exists( 'wi_campaign_value_is_blank' ) ) {
	/**
	 * Whether a stored campaign value carries nothing a reader would see.
	 *
	 * An editor left alone often holds `<p></p>` or a non-breaking space; that counts as blank.
	 * A body that holds only an image or an embed does not — there is content, just no words.
	 *
	 * @param mixed $value Stored or incoming value.
	 * @return bool
	 */
	function wi_campaign_value_is_blank( $value ) {
		if ( is_array( $value ) ) {
			return empty( $value );
		}
		if ( ! is_string( $value ) ) {
			return ( '' === (string) $value );
		}
		if ( preg_match( '/<(img|iframe|video|source|table|hr)\b/i', $value ) ) {
			return false;
		}
		$text = str_replace( array( '&nbsp;', "\xc2\xa0" ), ' ', wp_strip_all_tags( $value ) );
		return ( '' === trim( $text ) );
	}
}

if ( ! function_exists( 'wi_campaign_content_guard_keys' ) ) {
	/**
	 * Campaign fields that hold the host's own wording.
	 *
	 * A save may fill or change these freely. Turning one from filled to blank is a deletion,
	 * and a deletion gets asked about once instead of happening quietly — see
	 * wi_campaign_merge_form_save().
	 *
	 * @return string[]
	 */
	function wi_campaign_content_guard_keys() {
		$keys = array();
		if ( function_exists( 'wi_campaign_meta_html_body_keys' ) ) {
			$keys = array_merge( $keys, wi_campaign_meta_html_body_keys() );
		}
		if ( function_exists( 'wi_campaign_meta_textarea_keys' ) ) {
			$keys = array_merge( $keys, wi_campaign_meta_textarea_keys() );
		}
		$keys = array_merge(
			$keys,
			array(
				'lp_main_headline',
				'lp_webinar_subheadline',
				'cd_headline',
				'webinar_desc',
				'webinar_host',
				'lp_metashare_title',
				// Not wording, but it decides which mail template renders. Campaign 22 lost this
				// one together with the texts, which would have flipped every mail back to the
				// legacy layout even after the texts came back.
				'templates_version',
			)
		);
		/**
		 * Filter the fields protected against a silent clear on save.
		 *
		 * @param string[] $keys Field names.
		 */
		return array_values( array_unique( array_filter( (array) apply_filters( 'wi_campaign_content_guard_keys', $keys ) ) ) );
	}
}

if ( ! function_exists( 'wi_campaign_merge_form_save' ) ) {
	/**
	 * Merge one editApp submit into the stored campaign.
	 *
	 * Order of precedence, highest first:
	 *   1. what the browser actually sent,
	 *   2. a rendered checkbox that was not sent — that is a deliberate "off",
	 *   3. what is already stored.
	 *
	 * Without a declared scope (a stale cached page, or a caller that is not editApp) the
	 * function returns the submit untouched, so nothing behaves differently than before.
	 *
	 * @param object   $posted     Object built from the submit.
	 * @param object   $stored     Campaign as it stands in the database.
	 * @param string[] $declared   Field names the form rendered.
	 * @param string[] $checkboxes Field names rendered as checkboxes.
	 * @param bool     $allow_clear Host confirmed the clear on the previous attempt.
	 * @return array{object:object,kept:string[]} Merged object and the fields kept against a blank.
	 */
	function wi_campaign_merge_form_save( $posted, $stored, $declared, $checkboxes = array(), $allow_clear = false ) {
		$result = array(
			'object' => $posted,
			'kept'   => array(),
		);
		if ( ! is_object( $posted ) || ! is_object( $stored ) || empty( $declared ) ) {
			return $result;
		}

		$merged = new stdClass();
		foreach ( get_object_vars( $stored ) as $key => $value ) {
			$merged->{$key} = $value;
		}
		foreach ( get_object_vars( $posted ) as $key => $value ) {
			$merged->{$key} = $value;
		}
		foreach ( (array) $checkboxes as $checkbox ) {
			if ( ! property_exists( $posted, $checkbox ) ) {
				$merged->{$checkbox} = '';
			}
		}

		// The submit envelope is not campaign data. Older campaigns carry it from the years
		// before it was stripped, and it must not travel back in through the stored blob.
		foreach ( array( 'security', 'action', 'wi_form_fields', 'wi_form_checkboxes', 'wi_allow_clear' ) as $envelope_key ) {
			unset( $merged->{$envelope_key} );
		}

		if ( ! $allow_clear ) {
			foreach ( wi_campaign_content_guard_keys() as $key ) {
				$was = property_exists( $stored, $key ) ? $stored->{$key} : '';
				$now = property_exists( $merged, $key ) ? $merged->{$key} : '';
				if ( ! wi_campaign_value_is_blank( $was ) && wi_campaign_value_is_blank( $now ) ) {
					$merged->{$key} = $was;
					$result['kept'][] = $key;
				}
			}
		}

		$result['object'] = $merged;
		return $result;
	}
}

if ( ! function_exists( 'wi_campaign_field_labels' ) ) {
	/**
	 * Feldnamen einer Kampagne in der Webinarsprache, Schluessel = Lead-Meta-Schluessel.
	 *
	 * Warum das nicht aus der Lead-Meta kommt: die Anmeldung schickt das sichtbare Label des
	 * Formulars mit, und eine Browser-Uebersetzung schreibt dann Arabisch (oder jede andere
	 * Sprache) dauerhaft in die Daten. Anzeige und CSV-Export lesen deshalb diesen Katalog,
	 * das gespeicherte Label bleibt nur Rueckfall fuer unbekannte Schluessel
	 * (Tobias 2026-10-30).
	 *
	 * @param object $webinar_data Campaign data.
	 * @return array<string,string> slug => label
	 */
	function wi_campaign_field_labels( $webinar_data ) {
		$labels = array();
		if ( ! is_object( $webinar_data ) ) {
			return $labels;
		}
		$applang = isset( $webinar_data->webinar_lang ) ? (string) $webinar_data->webinar_lang : '';
		$order   = ( isset( $webinar_data->ar_fields_order ) && is_array( $webinar_data->ar_fields_order ) ) ? $webinar_data->ar_fields_order : array();

		// Die Texte unten laufen durch __(): ohne feste Sprache gilt die Sprache der Verwaltung,
		// und ein englisches Webinar bekam deutsche Feldnamen ("Vorname"), ein japanisches
		// japanische (gemessen 2026-10-31). Deshalb wird die Sprache der Kampagne fuer die
		// Dauer dieser Funktion festgehalten, genau wie in webinarignition_ar_field_translated_name().
		// Hat die Kampagne keine eigene Sprachdatei (Quellsprache Englisch), bleiben die Texte
		// ENGLISCH, egal welche Sprache die Verwaltung gerade geladen hat. Ohne das bekam ein
		// englisches Webinar "Vorname" und ein japanisches japanische Namen (2026-10-31).
		$wi_label_is_source_lang = true;
		if ( '' !== $applang && class_exists( 'WebinarignitionManager' ) ) {
			$wi_probe = WebinarignitionManager::webinarignition_resolve_participant_locale( $applang );
			$wi_label_is_source_lang = ( '' === $wi_probe || 'en_US' === $wi_probe || 'en' === substr( $wi_probe, 0, 2 ) );
		}
		$wi_txt = function ( $text ) use ( $wi_label_is_source_lang ) {
			return $wi_label_is_source_lang ? $text : __( $text, 'webinar-ignition' );
		};

		$wi_label_lock    = null;
		$wi_label_restore = '';
		if ( '' !== $applang && class_exists( 'WebinarignitionManager' ) ) {
			$wi_target_locale = WebinarignitionManager::webinarignition_resolve_participant_locale( $applang );
			if ( '' !== $wi_target_locale && function_exists( 'determine_locale' ) && $wi_target_locale !== determine_locale() ) {
				$wi_label_restore = determine_locale();
				$wi_label_lock    = function () use ( $wi_target_locale ) {
					return $wi_target_locale;
				};
				add_filter( 'determine_locale', $wi_label_lock, 99999 );
				WebinarignitionManager::webinarignition_load_participant_textdomain( $applang );
			}
		}

		foreach ( $order as $ar_field ) {
			$slug  = '';
			$label = '';
			switch ( $ar_field ) {
				case 'ar_name':
					$slug  = 'optName';
					// Standardname statt des Formular-Platzhalters ("Enter first name"): der Kopf
					// der CSV und die Auswahl beim Zuordnen lesen denselben Text, so passt der
					// Import ohne Handarbeit (Tobias 2026-10-30).
					$label = $wi_label_is_source_lang ? 'First Name' : WebinarignitionManager::webinarignition_ar_field_translated_name( 'optName', $applang );
					break;
				case 'ar_lname':
					$slug  = 'optLName';
					$label = $wi_label_is_source_lang ? 'Last Name' : WebinarignitionManager::webinarignition_ar_field_translated_name( 'optLName', $applang );
					break;
				case 'ar_email':
					$slug  = 'optEmail';
					$label = $wi_label_is_source_lang ? 'Email' : WebinarignitionManager::webinarignition_ar_field_translated_name( 'optEmail', $applang );
					break;
				case 'ar_phone':
					$slug  = 'optPhone';
					$label = $wi_label_is_source_lang ? 'Phone Number' : WebinarignitionManager::webinarignition_ar_field_translated_name( 'optPhone', $applang );
					break;
				case 'ar_salutation':
					$slug  = 'optSalutation';
					$label = $wi_txt( 'Title' );
					break;
				case 'ar_reason':
					$slug  = 'optReason';
					$label = $wi_txt( 'Participation Reason' );
					break;
				case 'ar_privacy_policy':
					$slug  = 'optGDPR_PP';
					$label = ! empty( $webinar_data->lp_optin_privacy_policy ) ? wp_strip_all_tags( (string) $webinar_data->lp_optin_privacy_policy ) : __( 'Privacy Policy', 'webinar-ignition' );
					break;
				case 'ar_terms_and_conditions':
					$slug  = 'optGDPR_TC';
					$label = ! empty( $webinar_data->lp_optin_terms_and_conditions ) ? wp_strip_all_tags( (string) $webinar_data->lp_optin_terms_and_conditions ) : __( 'Terms and Conditions', 'webinar-ignition' );
					break;
				case 'ar_mailing_list':
					$slug  = 'optGDPR_ML';
					$label = ! empty( $webinar_data->lp_optin_mailing_list ) ? wp_strip_all_tags( (string) $webinar_data->lp_optin_mailing_list ) : __( 'Mailing list', 'webinar-ignition' );
					break;
				default:
					if ( preg_match( '/^ar_custom_([0-9]{1,2})$/', (string) $ar_field, $m ) ) {
						$index        = (int) $m[1];
						$label_prop   = 'lp_optin_custom_' . $index;
						$slug         = 'optCustom_' . $index;
						$label        = isset( $webinar_data->{$label_prop} ) ? trim( wp_strip_all_tags( (string) $webinar_data->{$label_prop} ) ) : '';
						if ( '' === $label ) {
							/* translators: %d: number of the campaign's custom form field. */
							$label = sprintf( $wi_txt( 'Custom field %d' ), $index );
						}
					}
					break;
			}
			if ( '' !== $slug && '' !== $label && ! isset( $labels[ $slug ] ) ) {
				$labels[ $slug ] = $label;
			}
		}

		if ( null !== $wi_label_lock ) {
			remove_filter( 'determine_locale', $wi_label_lock, 99999 );
			if ( '' !== $wi_label_restore ) {
				WebinarignitionManager::webinarignition_load_participant_textdomain( $wi_label_restore );
			}
		}

		return $labels;
	}
}

if ( ! function_exists( 'wi_lead_field_label' ) ) {
	/**
	 * Anzeigename eines Lead-Feldes in der Webinarsprache.
	 *
	 * Bekannter Schluessel: Katalog der Kampagne. Unbekannter Schluessel: das gespeicherte Label
	 * (Rueckfall), damit nichts verschwindet, was wir nicht kennen.
	 *
	 * @param string $field_name   Lead-meta key (optName, optCustom_15, ...).
	 * @param object $webinar_data Campaign data.
	 * @param string $stored_label Label as stored with the lead (may be translated by a browser).
	 * @return string
	 */
	function wi_lead_field_label( $field_name, $webinar_data, $stored_label = '' ) {
		$field_name = (string) $field_name;
		static $cache = array();
		$cache_key = is_object( $webinar_data ) && isset( $webinar_data->id ) ? (string) $webinar_data->id : '0';
		if ( ! isset( $cache[ $cache_key ] ) ) {
			$cache[ $cache_key ] = wi_campaign_field_labels( $webinar_data );
		}
		if ( isset( $cache[ $cache_key ][ $field_name ] ) ) {
			return (string) $cache[ $cache_key ][ $field_name ];
		}
		if ( 'full_name' === $field_name ) {
			return __( 'Name', 'webinar-ignition' );
		}
		if ( 'webinar_timezone' === $field_name ) {
			return __( 'Timezone', 'webinar-ignition' );
		}
		if ( 'optFName' === $field_name ) {
			// Aeltere Anmeldungen schreiben den Vornamen unter optFName; gleicher Name wie optName.
			return wi_lead_field_label( 'optName', $webinar_data, $stored_label );
		}
		$stored_label = trim( wp_strip_all_tags( (string) $stored_label ) );
		if ( '' !== $stored_label ) {
			return $stored_label;
		}
		if ( preg_match( '/^optCustom_([0-9]{1,2})$/', $field_name, $m ) ) {
			/* translators: %d: number of the campaign's custom form field. */
			return sprintf( __( 'Custom field %d', 'webinar-ignition' ), (int) $m[1] );
		}
		return $field_name;
	}
}

if ( ! function_exists( 'wi_csv_safe_cell' ) ) {
	/**
	 * Eine CSV-Zelle entschaerfen, damit Excel sie nicht als Formel ausfuehrt.
	 *
	 * Werte und Labels kommen vom Teilnehmer (Anmeldeformular). Ein Wert, der mit = + - @,
	 * Tabulator oder Wagenruecklauf beginnt, kann in Excel eine Formel starten. Ein fuehrendes
	 * Apostroph macht daraus Text (Prüfer-Fund 2026-10-30).
	 *
	 * @param mixed $value Raw cell value.
	 * @return string
	 */
	function wi_csv_safe_cell( $value ) {
		$value = (string) $value;
		if ( '' === $value ) {
			return $value;
		}
		if ( preg_match( '/^[=@\t\r]/', $value ) ) {
			return "'" . $value;
		}
		// Vorzeichen: eine Telefonnummer (+49 151 234, -49 30 ...) bleibt lesbar, sonst wuerde
		// jedes internationale Feld einen Apostroph bekommen und der Re-Import kippt.
		if ( preg_match( '/^[+\-]/', $value ) ) {
			if ( ! preg_match( '/^[+\-][0-9 ()\/.\-]{6,}$/', $value ) ) {
				return "'" . $value;
			}
		}
		return $value;
	}
}

if ( ! function_exists( 'wi_lead_meta_hidden_keys' ) ) {
	/**
	 * Lead-Meta-Schluessel, die weder Karte noch CSV-Export zeigen.
	 *
	 * Das sind die technischen Felder, die das Anmeldeformular mitschickt (Kampagnen-ID, URLs,
	 * Slot) und die Identitaets-Dubletten, die im Export eigene Spalten haben. Sie bleiben in
	 * den Daten, werden nur nicht mehr angezeigt (Tobias 2026-10-30).
	 *
	 * @return array<int,string>
	 */
	function wi_lead_meta_hidden_keys() {
		return array(
			'firstName',
			'optFName',
			'name',
			'email',
			'phone',
			'webinar_type',
			'id',
			'source',
			'gdpr_data',
			'ip',
			'hash_ID',
			'action',
			'wi_lead_device_tz',
			'wi_webinar_id',
			'wi_webinar_type',
			'wi_webinar_ty_url',
			'wi_webinar_join_url',
			'wi_webinar_redirect_target',
			'wi_webinar_slot_unix',
		);
	}
}

if ( ! function_exists( 'wi_campaign_translate' ) ) {
	/**
	 * Einen festen Text in der Sprache der Kampagne ausgeben.
	 *
	 * Die Verwaltung laeuft in der Sprache des Hosts, die Kampagne kann eine andere haben.
	 * Ein englischer Webinar-Export mit deutschen Spalten ("Registrierungsdatum") war genau das
	 * (Tobias 2026-10-30). Gleiche Sprachumschaltung wie
	 * WebinarignitionManager::webinarignition_ar_field_translated_name().
	 *
	 * @param string $text         Source text (English) with text domain 'webinar-ignition'.
	 * @param object $webinar_data Campaign data.
	 * @return string
	 */
	function wi_campaign_translate( $text, $webinar_data ) {
		if ( ! is_object( $webinar_data ) ) {
			return __( $text, 'webinar-ignition' );
		}
		$applang = isset( $webinar_data->webinar_lang ) ? (string) $webinar_data->webinar_lang : '';
		if ( '' === $applang || ! class_exists( 'WebinarignitionManager' ) ) {
			return __( $text, 'webinar-ignition' );
		}
		$target = WebinarignitionManager::webinarignition_resolve_participant_locale( $applang );
		if ( '' === $target ) {
			return __( $text, 'webinar-ignition' );
		}
		$restore = '';
		if ( function_exists( 'determine_locale' ) && $target !== determine_locale() ) {
			$restore = determine_locale();
			$lock    = function () use ( $target ) {
				return $target;
			};
			add_filter( 'determine_locale', $lock, 99999 );
			WebinarignitionManager::webinarignition_load_participant_textdomain( $applang );
			$out = __( $text, 'webinar-ignition' );
			remove_filter( 'determine_locale', $lock, 99999 );
			WebinarignitionManager::webinarignition_load_participant_textdomain( $restore );
			return $out;
		}
		return __( $text, 'webinar-ignition' );
	}
}
