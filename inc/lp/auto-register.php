<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
// make the thank you page url

$webinar_status = 'draft';
if ( !isset( $webinar_data->webinar_status ) || ( 'draft' === $webinar_data->webinar_status )){
	$webinar_status = 'draft';

}else{
	$webinar_status = 'published';
}

if ( function_exists( 'wi_url_thankyou_base_for_auto_register' ) ) {
	$thank_you_page_url = wi_url_thankyou_base_for_auto_register( $webinar_data );
} elseif ( 'show' === $webinar_data->custom_ty_url_state && ! empty( $webinar_data->custom_ty_url ) ) {
	$thank_you_page_url = esc_url_raw($webinar_data->custom_ty_url);
} else {
	if(! webinarignition_is_auto( $webinar_data )){
		$request_uri = get_the_permalink(WebinarignitionManager::webinarignition_get_webinar_post_id($webinar_data->id));
	}else{
		$request_uri = isset($_SERVER['REQUEST_URI']) ? esc_url_raw($_SERVER['REQUEST_URI']) : '';
		$request_uri = strtok($request_uri, '?');

	}
		$thank_you_page_url = ( isset($webinar_data->webinar_switch) && 'live' === $webinar_data->webinar_switch ) 
        ? wp_parse_url($request_uri, PHP_URL_PATH) . '?live' 
        : wp_parse_url($request_uri, PHP_URL_PATH) . '?confirmed';
	if ( 'paid' === $webinar_data->paid_status ) {
		$paid_code = isset($webinar_data->paid_code) ? sanitize_text_field($webinar_data->paid_code) : '';
		$thank_you_page_url .= '&' . rawurlencode( $paid_code );
	}
}
$reg_page_url = function_exists( 'wi_url_registration' ) ? wi_url_registration( $webinar_data ) : '';
if ( '' === (string) $reg_page_url && 'show' === $webinar_data->custom_ty_url_state && ! empty( $webinar_data->custom_ty_url ) ) {
	$reg_page_url = esc_url_raw( $webinar_data->custom_ty_url );
}
$current_url = ( isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http" );
$current_url .= "://".$_SERVER['HTTP_HOST'].$_SERVER['REQUEST_URI'];

// remove any ?query=string
if ( '' === (string) $reg_page_url ) {
	$reg_page_url = strtok($current_url, '?');
}
$plain_email         = isset( $_GET['e'] ) ? sanitize_text_field( wp_unslash( $_GET['e'] ) ) : '';
if ( function_exists( 'wi_is_cta_placeholder_literal' ) && wi_is_cta_placeholder_literal( $plain_email ) ) {
	$plain_email = '';
}
$email               = is_email( $plain_email ) ? $plain_email : base64_decode( $plain_email );//phpcs:ignore
$email               = is_email( $email ) ? sanitize_email( $email ) : '';
$name 				 = isset( $_GET['n'] ) ? sanitize_text_field( wp_unslash( $_GET['n'] ) ) : '';
if ( function_exists( 'wi_is_cta_placeholder_literal' ) && wi_is_cta_placeholder_literal( $name ) ) {
	$name = '';
}
$salutation			 = isset( $_GET['sal'] ) ? sanitize_text_field( wp_unslash( $_GET['sal'] ) ) : '';
$reason			 	 = isset( $_GET['r'] ) ? sanitize_text_field( wp_unslash( $_GET['r'] ) ) : '';
if ( function_exists( 'wi_is_cta_placeholder_literal' ) && wi_is_cta_placeholder_literal( $reason ) ) {
	$reason = '';
}
$last_name			 = isset( $_GET['ln'] ) ? sanitize_text_field( wp_unslash( $_GET['ln'] ) ) : '';
$readonly_param      = isset( $_GET['readonly'] ) ? sanitize_text_field( wp_unslash( $_GET['readonly'] ) ) : '';
$login_raw           = isset( $_GET['login'] ) ? sanitize_text_field( wp_unslash( $_GET['login'] ) ) : '';
$login_enabled       = in_array( strtolower( $login_raw ), array( 'true', '1', 'yes' ), true );

if ( ( '' === $email || '' === $name ) && is_object( $webinar_data ) && function_exists( 'wi_lead_row_from_participant_session' ) ) {
	$wi_ar_session_lead = wi_lead_row_from_participant_session( $webinar_data );
	if ( is_object( $wi_ar_session_lead ) ) {
		if ( '' === $email && ! empty( $wi_ar_session_lead->email ) ) {
			$email       = sanitize_email( (string) $wi_ar_session_lead->email );
			$plain_email = $email;
		}
		if ( '' === $name && ! empty( $wi_ar_session_lead->name ) ) {
			$name = sanitize_text_field( (string) $wi_ar_session_lead->name );
		}
	}
}

if ( ( '' === $email || '' === $name ) && is_user_logged_in() && ! ( function_exists( 'wi_has_real_participant_session' ) && wi_has_real_participant_session( $webinar_data ) ) ) {
	$wi_ar_user = wp_get_current_user();
	if ( $wi_ar_user && ! empty( $wi_ar_user->user_email ) && is_email( $wi_ar_user->user_email ) ) {
		if ( '' === $email ) {
			$email       = sanitize_email( (string) $wi_ar_user->user_email );
			$plain_email = $email;
		}
		if ( '' === $name ) {
			$name = function_exists( 'wi_get_wp_user_public_display_name' )
				? wi_get_wp_user_public_display_name( (int) $wi_ar_user->ID, '' )
				: trim( (string) $wi_ar_user->display_name );
			if ( '' === $name && ! empty( $wi_ar_user->first_name ) ) {
				$name = trim( (string) $wi_ar_user->first_name );
			}
		}
	}
}

$auto_reg_query_args = array();
if ( '' !== $name ) {
	$auto_reg_query_args['n'] = $name;
}
if ( '' !== $plain_email ) {
	$auto_reg_query_args['e'] = $plain_email;
}
if ( '' !== $salutation ) {
	$auto_reg_query_args['sal'] = $salutation;
}
if ( '' !== $reason ) {
	$auto_reg_query_args['r'] = $reason;
}
if ( '' !== $last_name ) {
	$auto_reg_query_args['ln'] = $last_name;
}
if ( '' !== $readonly_param ) {
	$auto_reg_query_args['readonly'] = $readonly_param;
}

$reg_page_url = add_query_arg( $auto_reg_query_args, $reg_page_url );

// #A1UTMSHORT: the EVERGREEN 1-click path only PREFILLS and redirects to the registration page.
// Carry any incoming UTM params onto that hop, otherwise the source is lost before the visitor
// ever submits (the live/login path below stores them on the lead directly).
$wi_ar_utm = array();
if ( function_exists( 'wi_lead_utm_columns_from_request' ) ) {
	$wi_ar_utm = wi_lead_utm_columns_from_request( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}
if ( empty( $wi_ar_utm ) && isset( $_SERVER['REQUEST_URI'] ) ) {
	$wi_ar_qs = (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_QUERY );
	if ( '' !== $wi_ar_qs ) {
		parse_str( $wi_ar_qs, $wi_ar_parsed );
		if ( function_exists( 'wi_lead_utm_columns_from_request' ) ) {
			$wi_ar_utm = wi_lead_utm_columns_from_request( $wi_ar_parsed );
		}
	}
}
if ( ! empty( $wi_ar_utm ) ) {
	$reg_page_url = add_query_arg( $wi_ar_utm, $reg_page_url );
}

$thank_you_query_args = $auto_reg_query_args;
$thank_you_query_args['webinar'] = '';
$thank_you_query_args['first']   = $name;
$thank_you_query_args['email']   = $email;
if ( $login_enabled ) {
	$thank_you_query_args['login'] = 'true';
}
$thank_you_page_url = add_query_arg( $thank_you_query_args, $thank_you_page_url );

$ip                  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

if ( 'published' === $webinar_status && is_email( $email ) ) {
	$wi_is_auto_webinar = function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data );
	if ( ! $login_enabled ) {
		if ( $wi_is_auto_webinar ) {
			// #A1UTMSHORT: count this 1-click before the prefill hop, so an evergreen click is not
			// lost when the visitor never submits. Either/or like the beacon: with statistics
			// consent the landing page books the full unique, so only book anonymous without it.
			if ( function_exists( 'wi_funnel_reg_anon_beacon' ) && is_object( $webinar_data )
				&& ! ( function_exists( 'wp_has_consent' ) && wp_has_consent( 'statistics' ) ) ) {
				wi_funnel_reg_anon_beacon( (int) $webinar_data->id, 0 );
			}
			wp_safe_redirect( $reg_page_url );
			exit;
		}
	} elseif ( function_exists( 'wi_add_lead_auto_reg_core' )
		&& ( $wi_is_auto_webinar || isset( $_GET['wi_ar_server'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// LIVE 1-click (login=true), 2026-09-30: no longer registered here. Only the browser knows
		// the visitor's real timezone (Intl), and this server branch used to run BEFORE any JS —
		// so every live 1-click lead got the site timezone (measured campaign 10: four AutoReg
		// leads all "America/Panama", Steve/UK included). For a live webinar the page is rendered
		// instead and assets/webinarignition-auto-register.js registers via AJAX, sending the real
		// browser timezone. Evergreen keeps the server path (its JS branch does not register), and
		// the <noscript> fallback below re-enters here with ?wi_ar_server=1 so a JS-less visitor is
		// still registered — then with the site timezone, which is the honest best we can do.
		$post_input = array(
			'name'         => $name,
			'lname'        => $last_name,
			'salutation'   => $salutation,
			'reason'       => $reason,
			'firstName'    => $name,
			'webinar_type' => $wi_is_auto_webinar ? 'evergreen' : 'live',
			'email'        => $email,
			'phone'        => '',
			'id'           => (string) absint( $webinar_id ),
			'source'       => 'AutoReg',
			'usertimezone' => function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : '',
			'gdpr_data'    => '',
			'optGDPR_PP'   => '',
			'ip'           => $ip,
		);
		// #A1UTM: automatic UTM tracking — carry any UTM values from this page URL into the lead.
		// Prefer the parsed request URI as source of truth: auto-register often runs in contexts
		// where $_GET was already consumed/rewritten, while REQUEST_URI still carries the params.
		$wi_utm_from_get = array();
		if ( function_exists( 'wi_lead_utm_columns_from_request' ) ) {
			$wi_utm_from_get = wi_lead_utm_columns_from_request( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		if ( empty( $wi_utm_from_get ) && isset( $_SERVER['REQUEST_URI'] ) ) {
			$wi_qs = (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_QUERY );
			if ( is_string( $wi_qs ) && '' !== $wi_qs ) {
				parse_str( $wi_qs, $wi_parsed );
				if ( function_exists( 'wi_lead_utm_columns_from_request' ) ) {
					$wi_utm_from_get = wi_lead_utm_columns_from_request( $wi_parsed );
				} else {
					foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ) as $wi_utm_key ) {
						$wi_v = isset( $wi_parsed[ $wi_utm_key ] ) && is_string( $wi_parsed[ $wi_utm_key ] ) ? trim( sanitize_text_field( wp_unslash( $wi_parsed[ $wi_utm_key ] ) ) ) : '';
						if ( '' !== $wi_v ) {
							$wi_utm_from_get[ $wi_utm_key ] = $wi_v;
						}
					}
				}
			}
		}
		// Last resort: the per-campaign UTM cookie this browser got from a previous WI page
		// view (funnel beacon). Covers hosts/edges that strip utm_* from the GET request —
		// the cookie still carries the values for the whole 30-day attribution window.
		if ( empty( $wi_utm_from_get ) && is_object( $webinar_data ) && function_exists( 'wi_funnel_utm_cookie_map' ) ) {
			$wi_utm_cookie = wi_funnel_utm_cookie_map( (int) $webinar_data->id );
			if ( ! empty( $wi_utm_cookie ) ) {
				$wi_utm_from_get = $wi_utm_cookie;
			}
		}
		// Referrer fallback: when this 1-click page is reached from a page whose own URL still
		// carried utm_* (e.g. the host's landing/sales page), read them from HTTP_REFERER.
		if ( empty( $wi_utm_from_get ) && isset( $_SERVER['HTTP_REFERER'] ) && function_exists( 'wi_lead_utm_columns_from_request' ) ) {
			$wi_ref = (string) wp_unslash( $_SERVER['HTTP_REFERER'] );
			$wi_ref_q = (string) wp_parse_url( $wi_ref, PHP_URL_QUERY );
			if ( '' !== $wi_ref_q ) {
				parse_str( $wi_ref_q, $wi_ref_p );
				$wi_utm_ref = wi_lead_utm_columns_from_request( $wi_ref_p );
				if ( ! empty( $wi_utm_ref ) ) {
					$wi_utm_from_get = $wi_utm_ref;
				}
			}
		}
		// #A1UTMSRC: nothing carried a utm_source yet → derive one from the referrer host
		// (facebook.com → facebook, mail.google.com → email). Never overwrites an existing
		// source and never invents a utm_medium. DNT suppresses the derivation.
		$wi_utm_source_derived = false;
		if ( ! isset( $wi_utm_from_get['utm_source'] ) && isset( $_SERVER['HTTP_REFERER'] ) && function_exists( 'wi_source_from_referrer' ) && function_exists( 'wi_funnel_dnt_requested' ) && ! wi_funnel_dnt_requested() ) {
			$wi_ref_source = wi_source_from_referrer( (string) wp_unslash( $_SERVER['HTTP_REFERER'] ) );
			if ( '' !== $wi_ref_source ) {
				$wi_utm_from_get['utm_source'] = $wi_ref_source;
				$wi_utm_source_derived         = true;
			}
		}
		foreach ( $wi_utm_from_get as $wi_utm_k => $wi_utm_v ) {
			$post_input[ $wi_utm_k ] = $wi_utm_v;
		}
		// #A1UTMSRC: mark a referrer-derived source so wi_add_lead_auto_reg_core() never lets it
		// overwrite an already stored utm_source on a re-registration.
		if ( $wi_utm_source_derived ) {
			$post_input['wi_utm_source_derived'] = true;
		}
		$result = wi_add_lead_auto_reg_core( $post_input );
		if ( ! empty( $result['success'] ) && ! empty( $result['lid'] ) ) {
			$target = function_exists( 'wi_url_thankyou_confirmed' )
				? wi_url_thankyou_confirmed( $webinar_data, (string) $result['lid'] )
				: add_query_arg( 'lid', $result['lid'], $thank_you_page_url );
			// Stufe B: carry the tab handle so the TY stays tab-bound (Satz 1), not browser-wide.
			if ( ! empty( $result['wi_ptab'] ) ) {
				$target = add_query_arg( 'wi_ptab', $result['wi_ptab'], $target );
			}
			wp_safe_redirect( $target );
			exit;
		}
	}
}

$login = $login_enabled ? 'true' : false;

// No-JS / JS-broken fallback for the LIVE 1-click (see the branch comment above): the very same
// request again, this time with ?wi_ar_server=1 so the server branch does the registration
// (then with the site timezone — honest best effort without a browser). Built from the current
// request so register-now/login/e/n survive; the marker itself never travels on.
//
// Armed ONLY on the normal render, never on the marker render itself. The marker request already
// carries ?wi_ar_server=1 in REQUEST_URI, so without this guard an unregistrable server route
// (draft campaign, empty/invalid e) would render the same page again — and the safety timer would
// reload it on every pass, forever (Prüfer-Fund 1, 2026-09-30).
$wi_ar_server_url = '';
if ( ! $wi_is_auto_webinar && $login_enabled && '' !== (string) $webinar_id && ! isset( $_GET['wi_ar_server'] ) ) {
	// Prefer the site's own scheme/host over raw $_SERVER: behind an SSL-terminating proxy only
	// X-Forwarded-Proto says "https", and a plain-http fallback URL would carry the recipient's
	// address in the clear (Prüfer-Fund, 2026-09-30).
	$wi_ar_base = home_url( '/' );
	$wi_ar_path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : '';
	$wi_ar_qs   = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_QUERY ) : '';
	$wi_ar_server_url = $wi_ar_base;
	if ( '' !== $wi_ar_path ) {
		$wi_ar_server_url = set_url_scheme( trailingslashit( $wi_ar_base ) . ltrim( $wi_ar_path, '/' ), is_ssl() ? 'https' : ( is_string( wp_parse_url( $wi_ar_base, PHP_URL_SCHEME ) ) ? (string) wp_parse_url( $wi_ar_base, PHP_URL_SCHEME ) : 'https' ) );
	}
	$wi_ar_args = array();
	if ( '' !== $wi_ar_qs ) {
		parse_str( $wi_ar_qs, $wi_ar_args );
	}
	if ( ! is_array( $wi_ar_args ) ) {
		$wi_ar_args = array();
	}
	$wi_ar_args['wi_ar_server'] = '1';
	$wi_ar_server_url = add_query_arg( $wi_ar_args, $wi_ar_server_url );
}

?><!doctype html>
<html <?php echo WebinarignitionManager::webinarignition_get_chrome_language_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helper escapes the tag itself. ?>>
<head>
	<meta charset="UTF-8">
	<title><?php echo esc_html( $webinar_data->webinarURLName2 ); ?></title>
	<?php wp_head(); ?>
</head>
<body
	id="auto-register"
	style="text-align: center;"
	data-webinar-id="<?php echo absint( $webinar_id ); ?>"
	data-name="<?php echo esc_attr( $name ); ?>"
	data-lname="<?php echo esc_attr( $last_name ); ?>"
	data-salutation="<?php echo esc_attr( $salutation ); ?>"
	data-reason="<?php echo esc_attr( $reason ); ?>"
	data-email="<?php echo esc_attr( $email ); ?>"
	data-ip="<?php echo esc_attr( $ip ); ?>"
	data-thank-you-page-url="<?php echo esc_url( $thank_you_page_url ); ?>"
	data-reg-you-page-url="<?php echo esc_url( $reg_page_url ); ?>"
	data-webinar-type="<?php echo webinarignition_is_auto( $webinar_data ) ? 'evergreen' : 'live'; ?>"
	data-email-verification-setting="<?php echo esc_html( $webinar_data->email_verification ); ?>"
	data-email-verification-enabled="<?php echo wp_json_encode( filter_var( get_option( 'webinarignition_email_verification', 0 ), FILTER_VALIDATE_BOOLEAN ) ); ?>"
	data-plain-email="<?php echo esc_attr( $plain_email ); ?>"
	data-auto-login-enabeled ="<?php echo esc_attr( $login ); ?>"
	data-webinar-status="<?php echo esc_attr( $webinar_status ); ?>"
	<?php if ( '' !== $wi_ar_server_url ) : ?>data-wi-ar-server-url="<?php echo esc_url( $wi_ar_server_url ); ?>"<?php endif; ?>
>
<?php
$webinarignition_enable_honeypot_field        = absint(get_option('webinarignition_enable_honeypot_field', 1));
$webinarignition_enable_honeypot_field        = $webinarignition_enable_honeypot_field == 1 ? true : false;
if ( $webinarignition_enable_honeypot_field ) {
	?>
	<span style="display:none;">
		<input type="text" id="full_name_pot" class="full_name_pot" name="full_name" value="" autocomplete="off" >
	</span>
	<?php
}
if ( function_exists( 'wi_turnstile_render_widget' ) ) {
	wi_turnstile_render_widget( 'wi_turnstile_widget_ar' );
} ?>
<div class="informationBox">
	<h2 style="margin-bottom: 15px; padding-bottom: 15px; border-bottom: 1px dashed #b3b3b3;"><?php echo esc_html( $webinar_data->webinarURLName2 ); ?></h2>
	<h4 style="font-weight:normal;"><?php echo esc_html( $webinar_data->webinar_host ); ?></h4>
</div>

<div class="loaderBox">
	<i class="fa fa-spinner fa-spin fa-4x"></i>
</div>
<?php if ( '' !== $wi_ar_server_url ) : ?>
<noscript>
	<div class="informationBox" style="margin-top:20px;">
		<p><?php echo esc_html__( 'Your browser did not run the automatic sign-up. Continue here — one click:', 'webinar-ignition' ); ?></p>
		<p><a class="wiButton wiButton-block wiButton-primary" href="<?php echo esc_url( $wi_ar_server_url ); ?>"><?php echo esc_html__( 'Register me now', 'webinar-ignition' ); ?></a></p>
	</div>
</noscript>
<script>
/* Safety net for the live 1-click (2026-09-30): the normal path registers via
   assets/webinarignition-auto-register.js with the real browser timezone. Only the browser knows
   that zone, so the server no longer registers blind. This net makes sure a registration is still
   never lost:
     - __wiArDone: set by the script on a SUCCESSFUL registration (it then navigates away).
     - __wiArFailed: set by the script when its AJAX call errors or the server says success:0.
   Behaviour: if the script never started (blocked / stripped asset) we step in after 12 s; if it
   started but failed we step in right away. While it is running and pending, nothing happens, so a
   running registration is never doubled. The marker render itself arms nothing (see PHP above), so
   this can never loop. */
(function () {
	if (window.__wiArSafetyNet) { return; }
	window.__wiArSafetyNet = true;
	var url = <?php echo wp_json_encode( $wi_ar_server_url ); ?>;
	var go = function () { window.location.href = url; };
	// Immediate fallback for a reported failure (the script ran but registration did not happen).
	window.__wiArNow = go;
	window.setTimeout(function () {
		if (window.__wiArDone) { return; }
		if (window.__wiArFailed) { go(); return; }
		if (window.__wiArScriptRan) { return; }
		go();
	}, 12000);
}());
</script>
<?php endif; ?>
<div class="autoRegisterfalse" style="display:none; margin-top:20px;">
	<?php isset( $_GET['login'] ) ? $_GET['login'] : false; //phpcs:ignore ?>
</div>


<!-- AR OPTIN INTEGRATION -->
<div class="arintegration" style="display:none;">
	<?php if ( file_exists( WEBINARIGNITION_PATH . 'inc/lp/ar_form.php' ) ) { require WEBINARIGNITION_PATH . 'inc/lp/ar_form.php'; } ?>
</div>
</body>
</html>
<?php wp_footer(  );
exit();
?>
