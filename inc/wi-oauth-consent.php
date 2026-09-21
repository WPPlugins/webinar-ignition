<?php
/**
 * WebinarIgnition — OAuth authorize endpoint and consent screen (P1a).
 *
 * This is the only part of the OAuth flow a person ever looks at, so it is the
 * only part written for a person. The host arrives here from their AI client,
 * logs in with the WordPress account they already have, and reads one screen
 * that says which app is asking and what it will be able to do. Two buttons,
 * plain words, no OAuth vocabulary.
 *
 * Nothing is issued before that click. Registering a client (RFC 7591) is open
 * to the internet and grants nothing; this screen is where access is actually
 * granted, and it takes a logged-in administrator to grant it.
 *
 * Two things here look like details and are not:
 *
 * 1. When the client_id or the redirect address is wrong, the error is shown ON
 *    THIS PAGE and never redirected. A server that redirects errors to an
 *    unverified address is an open redirector, and that is exactly how
 *    authorization codes get delivered to the wrong place.
 *
 * 2. The request is caught on parse_request, before the REST server runs, even
 *    though the endpoint is also registered as a REST route. That is not
 *    decoration: WordPress deliberately drops cookie authentication on a REST
 *    request that carries no _wpnonce (rest_cookie_check_errors() calls
 *    wp_set_current_user( 0 )). An MCP client sending the host to this URL has
 *    no WordPress nonce and cannot have one, so the logged-in administrator
 *    would look logged out, be sent to wp-login.php, come back, look logged out
 *    again — a redirect loop with no way out. Handling the request one hook
 *    earlier keeps the browser session intact. CSRF on the consent POST is
 *    covered by this plugin's own nonce, checked below.
 *
 * PHP 7.4 compatible.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Nonce action for the consent form.
 *
 * @param string $client_id Client id.
 * @return string
 */
function wi_oauth_consent_nonce_action( $client_id ) {
	return 'wi_oauth_consent_' . (string) $client_id;
}

/**
 * The parameters the authorize endpoint carries, in a fixed order.
 *
 * @return array<int,string>
 */
function wi_oauth_authorize_param_keys() {
	return array(
		'client_id',
		'redirect_uri',
		'response_type',
		'state',
		'scope',
		'code_challenge',
		'code_challenge_method',
		'resource',
	);
}

/**
 * Rebuild the authorize URL from a set of parameters.
 *
 * Used for the login round-trip, so nothing the client sent is lost while the
 * host types their password.
 *
 * @param array<string,string> $params Parameters.
 * @return string
 */
function wi_oauth_authorize_url( array $params ) {
	$query = array();
	foreach ( wi_oauth_authorize_param_keys() as $key ) {
		if ( isset( $params[ $key ] ) && '' !== (string) $params[ $key ] ) {
			$query[ $key ] = (string) $params[ $key ];
		}
	}

	return add_query_arg( $query, rest_url( WI_MCP_REST_NAMESPACE . '/authorize' ) );
}

/**
 * Is this request asking for the authorize endpoint?
 *
 * Recognises both shapes of the REST address: the pretty
 * /wp-json/wi-mcp/v1/authorize and the ?rest_route= form a site with plain
 * permalinks produces. Subdirectory installs are handled, because the expected
 * path is taken from rest_url() rather than assumed.
 *
 * @return bool
 */
function wi_oauth_request_is_authorize() {
	// Cheap gate first. This function runs on every single front-end request,
	// including the live room with hundreds of participants in it, so it must
	// cost one strpos and not a URL build.
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
	if ( '' === $uri || false === strpos( $uri, 'wi-mcp' ) ) {
		return false;
	}

	$route = '/' . WI_MCP_REST_NAMESPACE . '/authorize';

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( isset( $_GET['rest_route'] ) ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$asked = untrailingslashit( (string) wp_unslash( $_GET['rest_route'] ) );
		if ( $asked === $route ) {
			return true;
		}
	}

	if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
		return false;
	}

	$expected = (string) wp_parse_url( rest_url( WI_MCP_REST_NAMESPACE . '/authorize' ), PHP_URL_PATH );
	if ( '' === $expected || false === strpos( $expected, WI_MCP_REST_NAMESPACE ) ) {
		// Plain permalinks: rest_url() has no path to compare, and the
		// ?rest_route= check above is the one that applies.
		return false;
	}

	$path = (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH );

	return untrailingslashit( $path ) === untrailingslashit( $expected );
}

/**
 * The first language tag the browser asks for, in WordPress locale form (es-MX -> es_MX),
 * or '' when no usable header is present.
 *
 * @return string
 */
function wi_oauth_accept_language_first() {
	$header = isset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ? (string) wp_unslash( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) : '';
	if ( '' === $header ) {
		return '';
	}

	$best   = '';
	$best_q = -1.0;
	foreach ( explode( ',', $header ) as $part ) {
		$part = trim( $part );
		if ( '' === $part ) {
			continue;
		}
		$q = 1.0;
		if ( preg_match( '/;q=([0-9.]+)/i', $part, $m ) ) {
			$q = (float) $m[1];
		}
		if ( $q <= $best_q ) {
			continue;
		}
		$lang = trim( (string) preg_replace( '/;.*/', '', $part ) );
		if ( preg_match( '/^([a-z]{2,3})(?:[-_]([a-z]{2,4}))?$/i', $lang, $m ) ) {
			$best_q = $q;
			// Normalise to WP form: language lower, region upper, underscore between. Without
			// this an es-MX browser is resolved to the es_ES fallback, because the shipped
			// file is named es_MX and sanitize_locale_name() keeps the hyphen.
			$best = isset( $m[2] ) && '' !== $m[2]
				? strtolower( $m[1] ) . '_' . strtoupper( $m[2] )
				: strtolower( $m[1] );
		}
	}

	return $best;
}

/**
 * The locale chosen for the consent page by wi_oauth_apply_browser_language(), '' = site default.
 *
 * @return string
 */
function wi_oauth_page_locale() {
	return isset( $GLOBALS['wi_oauth_page_locale'] ) ? (string) $GLOBALS['wi_oauth_page_locale'] : '';
}

/**
 * BCP-47 language attributes for the chosen locale, plus RTL for right-to-left scripts.
 *
 * WordPress's own switch_to_locale() only works for locales whose core language is
 * installed on the site, and get_language_attributes() reads the site locale — neither is
 * reliable here (measured 03.09.2026: de_DE installed, fr_FR not; the German host's site is
 * en_US). This page carries no core strings, so the language attribute is built from the
 * locale whose MO we actually loaded.
 *
 * @param string $locale Locale like de_DE or ur.
 * @return string
 */
function wi_oauth_language_attributes( $locale ) {
	$locale = (string) $locale;
	if ( '' === $locale ) {
		return get_language_attributes();
	}
	$attrs = 'lang="' . esc_attr( strtolower( str_replace( '_', '-', $locale ) ) ) . '"';
	if ( 0 === strpos( strtolower( $locale ), 'ur' ) ) {
		$attrs .= ' dir="rtl"';
	}
	return $attrs;
}

/**
 * The consent screen should speak the language of the person looking at it, not
 * the site's configured language. The host arrives here from their AI chat in
 * their own language, and their WordPress may be configured in a language they do
 * not read (measured 03.09.2026: staging site en_US, German host — the whole
 * consent screen read English although every translation was shipped).
 *
 * Rules, so the site's own choice is never overruled for no reason:
 *  - English browsers: en_US is the source language of every string, so there is
 *    nothing to switch to — the site's English already is the answer.
 *  - Site locale shares the browser's base language AND has a shipped WI file
 *    (de_DE site / de browser, de_DE_formal site / de browser, es_MX site / es
 *    browser): keep the site's exact variant and register.
 *  - Otherwise: switch to the best shipped locale for the browser's language.
 *
 * The request ends in a redirect or exit on every path after this runs, so nothing
 * loaded here ever needs restoring.
 *
 * @return void
 */
function wi_oauth_apply_browser_language() {
	static $applied = false;
	if ( $applied ) {
		return;
	}
	$applied = true;

	if ( ! class_exists( 'WebinarignitionManager' ) ) {
		return;
	}

	$browser = wi_oauth_accept_language_first();
	if ( '' === $browser ) {
		return;
	}
	$browser_lang = strtolower( substr( $browser, 0, 2 ) );
	if ( 'en' === $browser_lang ) {
		return;
	}

	$target       = $browser;
	$site_locale  = (string) ( function_exists( 'determine_locale' ) ? determine_locale() : get_locale() );
	if ( $browser_lang === strtolower( substr( $site_locale, 0, 2 ) ) && '' !== WebinarignitionManager::webinarignition_get_mofile_for_locale( $site_locale ) ) {
		// The site already speaks the browser's base language with its own WI file —
		// honour its variant (de_DE_formal stays "Sie", es_MX stays Mexican).
		$target = $site_locale;
	}

	// Load the plugin's MO for that locale directly. switch_to_locale() is not used: it
	// refuses any locale whose core language is not installed on the site, and the page
	// carries no core strings anyway — the MO load is what translates every word on it.
	$loaded = WebinarignitionManager::webinarignition_load_participant_textdomain( $target );
	if ( '' !== $loaded ) {
		$GLOBALS['wi_oauth_page_locale'] = $loaded;
	}
}

/**
 * Catch the authorize request before the REST server touches the session.
 *
 * @return void
 */
function wi_oauth_maybe_serve_authorize() {
	if ( ! wi_oauth_enabled() || ! wi_oauth_request_is_authorize() ) {
		return;
	}

	wi_oauth_apply_browser_language();

	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
	if ( 'GET' !== $method && 'POST' !== $method ) {
		wi_oauth_render_error(
			__( 'That address expects a different kind of request', 'webinar-ignition' ),
			__( 'The sign-in page answers normal browser requests only.', 'webinar-ignition' ),
			405
		);
	}

	// Nonce verification happens inside wi_oauth_authorize_decide(), on the one
	// request that changes anything. The GET only renders.
	// phpcs:disable WordPress.Security.NonceVerification
	$input = array();
	if ( is_array( $_GET ) ) {
		$input = wp_unslash( $_GET );
	}
	if ( 'POST' === $method && is_array( $_POST ) ) {
		$input = array_merge( $input, wp_unslash( $_POST ) );
	}
	// phpcs:enable WordPress.Security.NonceVerification

	wi_oauth_authorize_flow( $method, is_array( $input ) ? $input : array() );
}
add_action( 'parse_request', 'wi_oauth_maybe_serve_authorize', 0 );

/**
 * REST callback for the same endpoint.
 *
 * The hook above normally gets there first. This stays as the floor for a setup
 * where the request reaches the REST server by some route the path check did not
 * recognise — and because a registered route is what makes the endpoint show up
 * in /wp-json/ and behave like the rest of the namespace.
 *
 * @param WP_REST_Request $request Request.
 * @return void Always ends the request.
 */
function wi_oauth_handle_authorize( WP_REST_Request $request ) {
	wi_oauth_apply_browser_language();

	$input = array();
	foreach ( wi_oauth_authorize_param_keys() as $key ) {
		$input[ $key ] = $request->get_param( $key );
	}
	$input['wi_oauth_nonce']    = $request->get_param( 'wi_oauth_nonce' );
	$input['wi_oauth_decision'] = $request->get_param( 'wi_oauth_decision' );
	// #C standing-confirmation checkbox; read explicitly so the REST fallback
	// route behaves the same as the parse_request path (which merges all POST).
	$input['wi_oauth_standing_confirm'] = $request->get_param( 'wi_oauth_standing_confirm' );

	// The REST server has already run wp_set_current_user( 0 ) on a
	// cookie-authenticated request without a nonce. Read the login cookie
	// directly to find out who is really sitting in front of this browser.
	if ( ! is_user_logged_in() ) {
		$cookie_user = wp_validate_auth_cookie( '', 'logged_in' );
		if ( $cookie_user ) {
			wp_set_current_user( (int) $cookie_user );
		}
	}

	wi_oauth_authorize_flow( $request->get_method(), $input );
}

/**
 * Send the host back to the client with a result.
 *
 * wp_redirect(), not wp_safe_redirect(): the target is a third-party app by
 * definition, so the allowed-hosts list would block every legitimate connection.
 * The protection is stronger than that list — this function is only ever reached
 * with a redirect_uri that matched a registered value byte for byte.
 *
 * @param string               $redirect_uri Verified redirect address.
 * @param array<string,string> $args         Query arguments to append.
 * @return void
 */
function wi_oauth_redirect_to_client( $redirect_uri, array $args ) {
	// Built by hand rather than with add_query_arg(): the state value comes back
	// from the client verbatim and has to arrive verbatim, and add_query_arg()
	// would re-encode what is already encoded.
	$sep = ( false === strpos( $redirect_uri, '?' ) ) ? '?' : '&';
	$url = $redirect_uri . $sep . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );

	// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
	wp_redirect( $url, 302 );
	exit;
}

/**
 * Render one standalone page for the host and stop.
 *
 * Deliberately self-contained rather than themed: this page appears mid-login
 * from an outside app, and a theme that injects a cookie banner, a popup or a
 * scroll hijack over the Allow button would break the connection with no clue
 * why. Site name and a familiar green button are enough to make it recognisable.
 *
 * @param string $title  Page title.
 * @param string $body   Already-escaped HTML body.
 * @param int    $status HTTP status.
 * @return void
 */
function wi_oauth_render_page( $title, $body, $status = 200 ) {
	if ( ! headers_sent() ) {
		status_header( (int) $status );
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Cache-Control: no-store' );
		// A consent screen inside somebody else's frame is a clickjacking
		// target: the host would click Allow without seeing what they allow.
		header( 'X-Frame-Options: DENY' );
		header( "Content-Security-Policy: frame-ancestors 'none'" );
		// Keeps the authorization code out of the Referer of anything the page
		// might load.
		header( 'Referrer-Policy: no-referrer' );
	}

	$site = get_bloginfo( 'name' );

	echo '<!DOCTYPE html><html ' . wi_oauth_language_attributes( wi_oauth_page_locale() ) . '><head>';
	echo '<meta charset="utf-8">';
	echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
	echo '<meta name="robots" content="noindex, nofollow">';
	echo '<title>' . esc_html( $title ) . ' &mdash; ' . esc_html( $site ) . '</title>';
	echo '<style>
		body{margin:0;background:#f1f3f5;color:#1d2327;font:16px/1.6 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;}
		.wi-wrap{max-width:520px;margin:0 auto;padding:48px 20px 64px;}
		.wi-card{background:#fff;border-radius:10px;padding:32px;box-shadow:0 1px 3px rgba(0,0,0,.12);}
		h1{font-size:22px;line-height:1.3;margin:0 0 12px;}
		h2{font-size:13px;text-transform:uppercase;letter-spacing:.04em;color:#646970;margin:28px 0 8px;}
		p{margin:0 0 16px;}
		ul{margin:0 0 20px;padding-left:22px;}
		li{margin-bottom:8px;}
		.wi-app{font-weight:600;}
		.wi-request{font-size:13px;color:#646970;margin:-2px 0 18px;}
		.wi-actions{display:flex;justify-content:space-between;align-items:center;gap:20px;margin-top:28px;}
		.wi-allow{font:inherit;font-weight:600;border:0;border-radius:6px;padding:12px 22px;cursor:pointer;background:#5fa426;color:#fff;flex:none;}
		.wi-allow:hover{background:#4e8a1f;}
		.wi-deny{font:inherit;background:none;border:0;padding:0;color:#646970;font-weight:400;text-decoration:underline;cursor:pointer;}
		.wi-deny:hover{color:#1d2327;}
		.wi-note{font-size:14px;color:#646970;}
		.wi-consent-option{margin-top:24px;padding:16px;background:#f6f7f7;border-radius:8px;}
		.wi-checkbox{display:flex;gap:10px;align-items:flex-start;cursor:pointer;}
		.wi-checkbox input{margin:2px 0 0;flex:none;}
		.wi-consent-option .wi-note{margin:8px 0 0;}
		.wi-foot{margin-top:24px;font-size:13px;color:#646970;text-align:center;}
		.wi-foot a{color:#2271b1;}
		code{background:#f6f7f7;padding:2px 6px;border-radius:4px;font-size:13px;word-break:break-all;}
	</style></head><body><div class="wi-wrap"><div class="wi-card">';
	echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- callers escape every value.
	echo '</div><p class="wi-foot">';
	printf(
		/* translators: %s: link to webinarignition.com */
		esc_html__( 'Webinar software by %s', 'webinar-ignition' ),
		'<a href="https://webinarignition.com/" rel="noopener">WebinarIgnition</a>'
	);
	echo '</p></div></body></html>';
	exit;
}

/**
 * Show an error the host can act on, without redirecting anywhere.
 *
 * @param string $headline One line.
 * @param string $detail   One or two sentences.
 * @param int    $status   HTTP status.
 * @return void
 */
function wi_oauth_render_error( $headline, $detail, $status = 400 ) {
	$body  = '<h1>' . esc_html( $headline ) . '</h1>';
	$body .= '<p>' . esc_html( $detail ) . '</p>';
	$body .= '<p class="wi-note">' . esc_html__( 'Nothing was changed on this site, and no access was given.', 'webinar-ignition' ) . '</p>';

	wi_oauth_render_page( $headline, $body, $status );
}

/**
 * The authorize flow itself.
 *
 * @param string             $method HTTP method.
 * @param array<string,mixed> $input Raw, unslashed request parameters.
 * @return void Always ends the request with HTML or a redirect.
 */
function wi_oauth_authorize_flow( $method, array $input ) {
	if ( ! wi_oauth_rate_floor( 'authorize', 60, 5 * MINUTE_IN_SECONDS ) ) {
		wi_oauth_render_error(
			__( 'Please try again in a few minutes', 'webinar-ignition' ),
			__( 'A lot of connection attempts came from your address in a short time, so this site is pausing for a moment.', 'webinar-ignition' ),
			429
		);
	}

	$params = array();
	foreach ( wi_oauth_authorize_param_keys() as $key ) {
		$value          = isset( $input[ $key ] ) ? $input[ $key ] : '';
		$params[ $key ] = is_scalar( $value ) ? (string) $value : '';
	}

	// ---- Step 1: the client and the redirect address -----------------------
	// Every error in this block is shown on this page. Redirecting an error to
	// an address we have not verified yet would make this an open redirector.

	if ( '' === $params['client_id'] ) {
		wi_oauth_render_error(
			__( 'This connection could not be identified', 'webinar-ignition' ),
			__( 'The app that sent you here did not say which connection it is. Please start the connection again from the app.', 'webinar-ignition' )
		);
	}

	$client = wi_oauth_get_client( $params['client_id'] );
	if ( null === $client ) {
		wi_oauth_render_error(
			__( 'This connection is not known here', 'webinar-ignition' ),
			__( 'This site has no record of the app asking for access. Please remove the connection in your app and add it again.', 'webinar-ignition' )
		);
	}

	if ( '' === $params['redirect_uri'] ) {
		wi_oauth_render_error(
			__( 'A return address is missing', 'webinar-ignition' ),
			__( 'The app did not say where to send you back to after signing in. Please start the connection again from the app.', 'webinar-ignition' )
		);
	}

	if ( ! wi_oauth_redirect_uri_registered( $client, $params['redirect_uri'] ) ) {
		wi_oauth_render_error(
			__( 'That return address does not match', 'webinar-ignition' ),
			__( 'The address the app wants you sent back to is not one it registered here. This is what stops a sign-in from being handed to somebody else, so nothing was given out.', 'webinar-ignition' )
		);
	}

	// ---- Step 2: protocol errors, reported to the client -------------------
	// The redirect address is verified now, so from here the client learns what
	// went wrong the way OAuth expects it to.

	if ( 'code' !== $params['response_type'] ) {
		wi_oauth_authorize_fail( $params, 'unsupported_response_type', 'Only response_type=code is supported.' );
	}

	if ( '' === $params['code_challenge'] ) {
		wi_oauth_authorize_fail( $params, 'invalid_request', 'A PKCE code_challenge is required.' );
	}

	// S256 or nothing. "plain" puts the verifier in the authorization request
	// itself, which defeats the whole point of PKCE, so it is refused even
	// though the older spec allowed it.
	$challenge_method = ( '' === $params['code_challenge_method'] ) ? '' : strtoupper( $params['code_challenge_method'] );
	if ( 'S256' !== $challenge_method ) {
		wi_oauth_authorize_fail( $params, 'invalid_request', 'code_challenge_method must be S256.' );
	}

	if ( ! preg_match( '/^[A-Za-z0-9\-._~]{43,128}$/', $params['code_challenge'] ) ) {
		wi_oauth_authorize_fail( $params, 'invalid_request', 'The code_challenge is not a valid S256 challenge.' );
	}

	$resource = wi_oauth_validate_resource( $params['resource'] );
	if ( is_wp_error( $resource ) ) {
		wi_oauth_authorize_fail( $params, 'invalid_target', $resource->get_error_message() );
	}
	$params['resource'] = $resource;
	$params['scope']    = wi_oauth_filter_scope( $params['scope'] );

	// ---- Step 3: who is sitting here --------------------------------------

	if ( ! is_user_logged_in() ) {
		// Back to this exact address after login, so the client's state,
		// challenge and scope survive the detour.
		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		wp_redirect( wp_login_url( wi_oauth_authorize_url( $params ) ), 302 );
		exit;
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		wi_oauth_render_error(
			__( 'This account cannot connect an app', 'webinar-ignition' ),
			__( 'Connecting an AI app to the webinars on this site needs an administrator account. You are signed in with an account that does not manage this site.', 'webinar-ignition' ),
			403
		);
	}

	// ---- Step 4: the decision ---------------------------------------------

	if ( 'POST' === strtoupper( (string) $method ) ) {
		wi_oauth_authorize_decide( $input, $client, $params );
	}

	wi_oauth_render_consent( $client, $params );
}

/**
 * Report a protocol error back to the client's verified redirect address.
 *
 * @param array<string,string> $params Authorize parameters (redirect_uri verified).
 * @param string               $error  OAuth error code.
 * @param string               $desc   Description.
 * @return void
 */
function wi_oauth_authorize_fail( array $params, $error, $desc ) {
	$args = array(
		'error'             => (string) $error,
		'error_description' => (string) $desc,
	);
	if ( '' !== $params['state'] ) {
		$args['state'] = $params['state'];
	}

	wi_oauth_redirect_to_client( $params['redirect_uri'], $args );
}

/**
 * Handle the Allow / Do not allow submission.
 *
 * @param array<string,mixed>  $input  Raw request parameters.
 * @param array<string,mixed>  $client Client row.
 * @param array<string,string> $params Validated authorize parameters.
 * @return void
 */
function wi_oauth_authorize_decide( array $input, array $client, array $params ) {
	$nonce = isset( $input['wi_oauth_nonce'] ) && is_scalar( $input['wi_oauth_nonce'] ) ? (string) $input['wi_oauth_nonce'] : '';

	if ( ! wp_verify_nonce( $nonce, wi_oauth_consent_nonce_action( $client['client_id'] ) ) ) {
		// Not a protocol error — either another site posted here, or the form
		// sat open past the nonce lifetime. Say so on this page instead of
		// sending a result anywhere.
		wi_oauth_render_error(
			__( 'That form is no longer valid', 'webinar-ignition' ),
			__( 'The page sat open for too long, or the request did not come from this site. Please start the connection again from your app.', 'webinar-ignition' ),
			403
		);
	}

	$decision = isset( $input['wi_oauth_decision'] ) && is_scalar( $input['wi_oauth_decision'] ) ? (string) $input['wi_oauth_decision'] : '';
	if ( 'allow' !== $decision ) {
		wi_oauth_authorize_fail( $params, 'access_denied', 'The site administrator did not allow this connection.' );
	}

	// #C: the standing-confirmation scope is granted ONLY when the host ticks the
	// checkbox on the consent screen. Not ticked -> it is dropped from the
	// granted scope before the code is issued, ordinary OAuth (the server grants
	// a subset of what was asked). The checkbox is unchecked by default, so the
	// default stays "ask each time".
	$granted_scope = $params['scope'];
	if ( in_array( 'webinars:switch-unattended', preg_split( '/\s+/', $granted_scope ), true ) ) {
		$standing = isset( $input['wi_oauth_standing_confirm'] );
		if ( ! $standing ) {
			$granted_scope = trim( implode( ' ', array_values( array_filter(
				preg_split( '/\s+/', $granted_scope ),
				static function ( $one ) {
					return 'webinars:switch-unattended' !== $one;
				}
			) ) ) );
		}
	}

	$code = wi_oauth_issue_code(
		array(
			'client_id'      => (string) $client['client_id'],
			'user_id'        => get_current_user_id(),
			'redirect_uri'   => $params['redirect_uri'],
			'code_challenge' => $params['code_challenge'],
			'scope'          => $granted_scope,
			'resource'       => $params['resource'],
		)
	);

	if ( is_wp_error( $code ) ) {
		wi_oauth_render_error(
			__( 'This site could not finish the connection', 'webinar-ignition' ),
			$code->get_error_message(),
			500
		);
	}

	$args = array( 'code' => $code );
	if ( '' !== $params['state'] ) {
		$args['state'] = $params['state'];
	}

	wi_oauth_redirect_to_client( $params['redirect_uri'], $args );
}

/**
 * The consent screen.
 *
 * @param array<string,mixed>  $client Client row.
 * @param array<string,string> $params Validated authorize parameters.
 * @return void
 */
function wi_oauth_render_consent( array $client, array $params ) {
	$name = trim( (string) $client['client_name'] );
	if ( '' === $name ) {
		$name = __( 'An app', 'webinar-ignition' );
	}

	// Wording Option 2 (Tobias + Melanie, 2026-09-03): the host reads why the connection
	// exists and that they stay in control, not a feature list. The request line below the
	// headline names who asks and for which site — a consent screen must never hide who is
	// asking. The German source translations are pinned to the exact wording in de_DE/de_DE_formal.
	$title = __( 'Allow the chat to connect to your website.', 'webinar-ignition' );

	$body  = '<h1>' . esc_html( $title ) . '</h1>';
	$body .= '<p class="wi-request">' . sprintf(
		/* translators: 1: app name, 2: site name */
		esc_html__( 'Requested by %1$s for %2$s.', 'webinar-ignition' ),
		'<span class="wi-app">' . esc_html( $name ) . '</span>',
		'<span class="wi-app">' . esc_html( get_bloginfo( 'name' ) ) . '</span>'
	) . '</p>';
	$body .= '<p>' . esc_html__( 'So you can build and manage your webinar from the chat.', 'webinar-ignition' ) . '</p>';
	$body .= '<p>' . esc_html__( 'It works as if you were going into the settings yourself and making the clicks. Create and adjust your webinars without knowing the software in detail.', 'webinar-ignition' ) . '</p>';
	$body .= '<p class="wi-note">' . esc_html__( 'You can end the connection any time.', 'webinar-ignition' ) . '</p>';

	$body .= '<form method="post" action="' . esc_url( rest_url( WI_MCP_REST_NAMESPACE . '/authorize' ) ) . '">';
	foreach ( wi_oauth_authorize_param_keys() as $key ) {
		if ( '' === $params[ $key ] ) {
			continue;
		}
		$body .= '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $params[ $key ] ) . '">';
	}
	$body .= '<input type="hidden" name="wi_oauth_nonce" value="' . esc_attr( wp_create_nonce( wi_oauth_consent_nonce_action( $client['client_id'] ) ) ) . '">';

	// #C: the standing-confirmation scope is offered as its own opt-in checkbox,
	// INSIDE the form so its value is submitted with Allow/Deny. Unchecked by
	// default and only rendered when the requested scope contains the scope.
	$standing_requested = in_array( 'webinars:switch-unattended', preg_split( '/\s+/', $params['scope'] ), true );
	if ( $standing_requested ) {
		$body .= '<div class="wi-consent-option">';
		$body .= '<label class="wi-checkbox">';
		$body .= '<input type="checkbox" name="wi_oauth_standing_confirm" value="1">';
		$body .= '<span>' . esc_html__( 'Allow webinar status (draft, published) and live room status (countdown, live, replay, webinar over) to be changed without asking each time.', 'webinar-ignition' ) . '</span>';
		$body .= '</label>';
		$body .= '<p class="wi-note">' . esc_html__( 'You can end the extended permission any time. You can always set the status directly yourself.', 'webinar-ignition' ) . '</p>';
		$body .= '</div>';
	}

	$body .= '<div class="wi-actions">';
	$body .= '<button type="submit" class="wi-deny" name="wi_oauth_decision" value="deny">' . esc_html__( 'Do not allow', 'webinar-ignition' ) . '</button>';
	$body .= '<button type="submit" class="wi-allow" name="wi_oauth_decision" value="allow">' . esc_html__( 'Allow', 'webinar-ignition' ) . '</button>';
	$body .= '</div></form>';

	wi_oauth_render_page( $title, $body );
}
