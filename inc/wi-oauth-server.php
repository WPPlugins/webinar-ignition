<?php
/**
 * WebinarIgnition — OAuth 2.1 authorization server (P1a).
 *
 * Turns this WordPress site into its own authorization server, so an MCP client
 * (Claude, ChatGPT, Cursor) can connect to it the way the MCP authorization
 * specification 2025-06-18 requires: discover the metadata, register itself,
 * send the host through a browser login and consent screen, and end up with a
 * short-lived bearer token that belongs to one real WordPress user.
 *
 * Endpoints, all in the wi-mcp/v1 REST namespace:
 *
 *   POST /wp-json/wi-mcp/v1/register    RFC 7591 dynamic client registration
 *   GET  /wp-json/wi-mcp/v1/authorize   login + consent, hands out a code
 *   POST /wp-json/wi-mcp/v1/authorize   the consent form posts back here
 *   POST /wp-json/wi-mcp/v1/token       authorization_code + refresh_token
 *   POST /wp-json/wi-mcp/v1/revoke      RFC 7009
 *
 * Plus two discovery documents that have to sit on the site root, where the REST
 * API cannot reach:
 *
 *   /.well-known/oauth-protected-resource   RFC 9728
 *   /.well-known/oauth-authorization-server RFC 8414
 *
 * The consent screen and the authorize handler live in inc/wi-oauth-consent.php;
 * storage lives in inc/wi-oauth-store.php. This file is the protocol.
 *
 * Deliberately independent of the Abilities API: an authorization server that
 * only works on WordPress 6.9+ would lock out the sites that need it most. The
 * only hard requirement here is WordPress 6.1.
 *
 * PHP 7.4 compatible.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST namespace shared by the OAuth endpoints and the MCP endpoint.
 *
 * Defined before the two requires below, because both of them build URLs from
 * it — the consent screen at render time, the store never.
 */
if ( ! defined( 'WI_MCP_REST_NAMESPACE' ) ) {
	define( 'WI_MCP_REST_NAMESPACE', 'wi-mcp/v1' );
}

require_once __DIR__ . '/wi-oauth-store.php';
require_once __DIR__ . '/wi-oauth-consent.php';

/**
 * Is the OAuth surface served on this site?
 *
 * On by default — a connector nobody can log in to is a connector nobody uses.
 * A host who wants it gone sets one constant.
 *
 * @return bool
 */
function wi_oauth_enabled() {
	$enabled = true;
	if ( defined( 'WI_MCP_OAUTH_DISABLE' ) && WI_MCP_OAUTH_DISABLE ) {
		$enabled = false;
	}

	/**
	 * Filter whether the built-in OAuth authorization server is available.
	 *
	 * @param bool $enabled Default true.
	 */
	return (bool) apply_filters( 'wi_oauth_enabled', $enabled );
}

/**
 * The issuer identifier: the site root, no trailing slash.
 *
 * @return string
 */
function wi_oauth_issuer() {
	return untrailingslashit( site_url() );
}

/**
 * The canonical MCP endpoint URL — the audience every token is bound to.
 *
 * RFC 8707 calls this the resource. A token issued for this string is worthless
 * anywhere else, which is the whole point: a client that talks to five MCP
 * servers cannot hand this site's token to one of the other four.
 *
 * @return string
 */
function wi_oauth_resource_url() {
	return rest_url( WI_MCP_REST_NAMESPACE . '/mcp' );
}

/**
 * The scopes this server understands.
 *
 * @return array<int,string>
 */
function wi_oauth_supported_scopes() {
	// webinars:switch-unattended is the standing-confirmation scope from #C: it
	// lets the AI switch a webinar live / the room phase without asking for a
	// confirm:true on every call. It must never be granted by default — see
	// wi_oauth_default_scope() — because defaulting to it would hand the
	// always-allow permission to any client that asks for nothing.
	return array( 'webinars:read', 'webinars:write', 'webinars:switch-unattended' );
}

/**
 * Scope string granted when a client asks for nothing in particular.
 *
 * The standing-confirmation scope is deliberately NOT included: a client that
 * requests no scope gets the ordinary read/write set and nothing more. The
 * default is "ask each time", never "always allow".
 *
 * @return string
 */
function wi_oauth_default_scope() {
	return 'webinars:read webinars:write';
}

/**
 * Keep only the scopes we actually know.
 *
 * Unknown scopes are dropped rather than refused, as OAuth allows, so a client
 * that asks for something from another product still gets a usable token.
 *
 * @param string $requested Space-separated scope string.
 * @return string
 */
function wi_oauth_filter_scope( $requested ) {
	$requested = trim( (string) $requested );
	if ( '' === $requested ) {
		return wi_oauth_default_scope();
	}

	$known = wi_oauth_supported_scopes();
	$kept  = array();
	foreach ( preg_split( '/\s+/', $requested ) as $one ) {
		if ( in_array( $one, $known, true ) ) {
			$kept[] = $one;
		}
	}

	return empty( $kept ) ? wi_oauth_default_scope() : implode( ' ', $kept );
}

/**
 * A human sentence per scope, for the consent screen.
 *
 * @param string $scope Single scope.
 * @return string
 */
function wi_oauth_scope_label( $scope ) {
	$labels = array(
		'webinars:read'               => __( 'See your webinars and their numbers: settings, registrations, and who has signed up.', 'webinar-ignition' ),
		'webinars:write'              => __( 'Create and change webinars: build the campaign with its registration page and the whole email flow, and send test and preview emails to you.', 'webinar-ignition' ),
		// #C: the standing-confirmation scope. Not shown in the "What it will be
		// able to do" list (wi-oauth-consent.php leaves it out there) — it is
		// offered as its own opt-in checkbox instead, so the host decides it.
		'webinars:switch-unattended' => __( 'Publish webinars and switch the live room without asking you each time.', 'webinar-ignition' ),
	);

	return isset( $labels[ $scope ] ) ? $labels[ $scope ] : $scope;
}

/* -------------------------------------------------------------------------
 * Discovery documents on the site root
 * ---------------------------------------------------------------------- */

/**
 * The two well-known paths we answer, without the leading slash.
 *
 * @return array<int,string>
 */
function wi_oauth_wellknown_paths() {
	return array(
		'.well-known/oauth-protected-resource',
		'.well-known/oauth-authorization-server',
	);
}

/**
 * Serve a well-known document when the request asks for one.
 *
 * Hooked to parse_request rather than solved with a rewrite rule, and that is on
 * purpose: a rewrite rule only exists after a successful flush, and there are
 * plenty of sites where a flush never lands (read-only .htaccess, plain
 * permalinks, aggressive caching). This check reads the request path itself, so
 * it works on every site whose web server routes unknown paths into WordPress —
 * which is what the standard WordPress rewrite block does.
 *
 * The path is matched against the site's own path prefix, so a WordPress in a
 * subdirectory answers under its own root and not under the domain root, where
 * it has no business.
 *
 * @return void
 */
function wi_oauth_maybe_serve_wellknown() {
	if ( ! wi_oauth_enabled() || ! isset( $_SERVER['REQUEST_URI'] ) ) {
		return;
	}

	// Cheap gate first: this runs on every front-end request, including the live
	// room, so the common case has to cost one strpos.
	$uri = (string) wp_unslash( $_SERVER['REQUEST_URI'] );
	if ( false === strpos( $uri, '.well-known' ) ) {
		return;
	}

	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
	$path = trim( $path, '/' );
	if ( '' === $path || 0 !== strpos( $path, '.well-known' ) ) {
		// Fast exit for the 99.99 % of requests that are something else. A
		// site in a subdirectory is handled right below.
		$home = trim( (string) wp_parse_url( site_url(), PHP_URL_PATH ), '/' );
		if ( '' === $home || 0 !== strpos( $path, $home . '/.well-known' ) ) {
			return;
		}
		$path = ltrim( substr( $path, strlen( $home ) ), '/' );
	}

	foreach ( wi_oauth_wellknown_paths() as $known ) {
		// An exact match, or the path-inserted form the MCP spec allows
		// (/.well-known/oauth-protected-resource/wp-json/wi-mcp/v1/mcp).
		if ( $path !== $known && 0 !== strpos( $path, $known . '/' ) ) {
			continue;
		}

		if ( '.well-known/oauth-protected-resource' === $known ) {
			wi_oauth_send_json( wi_oauth_protected_resource_metadata() );
		}
		wi_oauth_send_json( wi_oauth_authorization_server_metadata() );
	}
}
add_action( 'parse_request', 'wi_oauth_maybe_serve_wellknown', 0 );

/**
 * RFC 9728 — what this protected resource is and who vouches for it.
 *
 * @return array<string,mixed>
 */
function wi_oauth_protected_resource_metadata() {
	return array(
		'resource'                              => wi_oauth_resource_url(),
		'authorization_servers'                 => array( wi_oauth_issuer() ),
		'scopes_supported'                      => wi_oauth_supported_scopes(),
		'bearer_methods_supported'              => array( 'header' ),
		'resource_name'                         => __( 'WebinarIgnition', 'webinar-ignition' ),
		'resource_documentation'                => 'https://webinarignition.com/',
		'authorization_details_types_supported' => array(),
		// Deliberately no software version here: a public, unauthenticated
		// fingerprint of the exact build is a target aid (RFC 9728 §7.5).
		// The client reads the version from serverInfo.version in the
		// initialize response instead (wi_mcp_server_initialize()), behind the token.
	);
}

/**
 * RFC 8414 — where the endpoints are and what they accept.
 *
 * @return array<string,mixed>
 */
function wi_oauth_authorization_server_metadata() {
	$base = rest_url( WI_MCP_REST_NAMESPACE );

	return array(
		'issuer'                                => wi_oauth_issuer(),
		'authorization_endpoint'                => $base . '/authorize',
		'token_endpoint'                        => $base . '/token',
		'registration_endpoint'                 => $base . '/register',
		'revocation_endpoint'                   => $base . '/revoke',
		'response_types_supported'              => array( 'code' ),
		'response_modes_supported'              => array( 'query' ),
		'grant_types_supported'                 => array( 'authorization_code', 'refresh_token' ),
		'code_challenge_methods_supported'      => array( 'S256' ),
		'token_endpoint_auth_methods_supported' => array( 'none', 'client_secret_basic', 'client_secret_post' ),
		'revocation_endpoint_auth_methods_supported' => array( 'none', 'client_secret_basic', 'client_secret_post' ),
		'scopes_supported'                      => wi_oauth_supported_scopes(),
		'service_documentation'                 => 'https://webinarignition.com/',
		'resource_indicators_supported'         => true,
	);
}

/**
 * Send a JSON document and stop. Used only by the well-known handler.
 *
 * @param array<string,mixed> $data   Payload.
 * @param int                 $status HTTP status.
 * @return void
 */
function wi_oauth_send_json( array $data, $status = 200 ) {
	if ( ! headers_sent() ) {
		status_header( (int) $status );
		header( 'Content-Type: application/json; charset=utf-8' );
		// Discovery documents are public and stable enough to cache for an
		// hour, and an MCP client fetches them on every connect.
		header( 'Cache-Control: public, max-age=3600' );
		// A client and its authorization server are different origins.
		header( 'Access-Control-Allow-Origin: *' );
	}
	echo wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	exit;
}

/* -------------------------------------------------------------------------
 * Routes
 * ---------------------------------------------------------------------- */

/**
 * Register the four OAuth endpoints.
 *
 * @return void
 */
function wi_oauth_register_routes() {
	if ( ! wi_oauth_enabled() ) {
		return;
	}

	register_rest_route(
		WI_MCP_REST_NAMESPACE,
		'/register',
		array(
			'methods'             => 'POST',
			'callback'            => 'wi_oauth_handle_register',
			'permission_callback' => '__return_true',
		)
	);

	register_rest_route(
		WI_MCP_REST_NAMESPACE,
		'/authorize',
		array(
			'methods'             => array( 'GET', 'POST' ),
			'callback'            => 'wi_oauth_handle_authorize',
			'permission_callback' => '__return_true',
		)
	);

	register_rest_route(
		WI_MCP_REST_NAMESPACE,
		'/token',
		array(
			'methods'             => 'POST',
			'callback'            => 'wi_oauth_handle_token',
			'permission_callback' => '__return_true',
		)
	);

	register_rest_route(
		WI_MCP_REST_NAMESPACE,
		'/revoke',
		array(
			'methods'             => 'POST',
			'callback'            => 'wi_oauth_handle_revoke',
			'permission_callback' => '__return_true',
		)
	);

	// The same two discovery documents, reachable a second way.
	//
	// The canonical place for them is /.well-known/… at the site root, and that is what
	// wi_oauth_maybe_serve_wellknown() answers. But that path only reaches PHP when the
	// web server hands unknown paths to WordPress — with plain permalinks it usually does
	// not, and the request dies as a file-not-found before any plugin code runs. A REST
	// route has no such problem: it is reachable as ?rest_route= even with rewriting
	// switched off entirely. wi_oauth_metadata_url() below points clients here in exactly
	// that case, so discovery works on every site instead of most of them.
	register_rest_route(
		WI_MCP_REST_NAMESPACE,
		'/.well-known/oauth-protected-resource',
		array(
			'methods'             => 'GET',
			'callback'            => function () {
				return rest_ensure_response( wi_oauth_protected_resource_metadata() );
			},
			'permission_callback' => '__return_true',
		)
	);

	register_rest_route(
		WI_MCP_REST_NAMESPACE,
		'/.well-known/oauth-authorization-server',
		array(
			'methods'             => 'GET',
			'callback'            => function () {
				return rest_ensure_response( wi_oauth_authorization_server_metadata() );
			},
			'permission_callback' => '__return_true',
		)
	);
}
add_action( 'rest_api_init', 'wi_oauth_register_routes' );

/**
 * An OAuth error response: machine code plus a sentence a person can read.
 *
 * @param string $code   OAuth error code.
 * @param string $desc   Human description.
 * @param int    $status HTTP status.
 * @return WP_REST_Response
 */
function wi_oauth_error_response( $code, $desc, $status = 400 ) {
	$response = new WP_REST_Response(
		array(
			'error'             => (string) $code,
			'error_description' => (string) $desc,
		),
		(int) $status
	);
	$response->header( 'Cache-Control', 'no-store' );
	$response->header( 'Pragma', 'no-cache' );

	return $response;
}

/* -------------------------------------------------------------------------
 * Redirect URI + PKCE + audience validation
 * ---------------------------------------------------------------------- */

/**
 * Schemes a redirect URI may use.
 *
 * https everywhere, plus plain http for the loopback addresses a desktop client
 * listens on. A private-use scheme (myapp://) can be added by a host who needs
 * one, but is not offered by default — every extra scheme is another way for a
 * redirect to land somewhere nobody checked.
 *
 * @return array<int,string>
 */
function wi_oauth_allowed_redirect_schemes() {
	return (array) apply_filters( 'wi_oauth_allowed_redirect_schemes', array( 'https' ) );
}

/**
 * Is this a redirect URI we are willing to store?
 *
 * @param string $uri Candidate.
 * @return bool
 */
function wi_oauth_redirect_uri_is_acceptable( $uri ) {
	$uri = (string) $uri;
	if ( '' === $uri || strlen( $uri ) > 2000 ) {
		return false;
	}

	// A fragment in a redirect URI is forbidden by OAuth 2.1.
	if ( false !== strpos( $uri, '#' ) ) {
		return false;
	}

	$parts = wp_parse_url( $uri );
	if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
		return false;
	}

	$scheme = strtolower( (string) $parts['scheme'] );
	$host   = strtolower( (string) $parts['host'] );

	if ( 'http' === $scheme ) {
		// Loopback only. A cleartext redirect to anywhere else hands the
		// authorization code to whoever is on the wire.
		return in_array( $host, array( 'localhost', '127.0.0.1', '[::1]', '::1' ), true );
	}

	return in_array( $scheme, wi_oauth_allowed_redirect_schemes(), true );
}

/**
 * Does the presented redirect URI match one the client registered?
 *
 * Byte-for-byte comparison, no prefix rule and no wildcard. Prefix matching is
 * how authorization codes end up at attacker-controlled paths on an otherwise
 * legitimate host.
 *
 * @param array<string,mixed> $client Client row.
 * @param string              $uri    Presented URI.
 * @return bool
 */
function wi_oauth_redirect_uri_registered( array $client, $uri ) {
	$uri  = (string) $uri;
	$list = isset( $client['redirect_uris'] ) && is_array( $client['redirect_uris'] ) ? $client['redirect_uris'] : array();

	foreach ( $list as $registered ) {
		if ( hash_equals( (string) $registered, $uri ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Read the resource (audience) parameter and check it is ours.
 *
 * @param mixed $requested Raw parameter — string, or array per RFC 8707.
 * @return string|WP_Error Canonical resource URL.
 */
function wi_oauth_validate_resource( $requested ) {
	$ours = wi_oauth_resource_url();

	if ( is_array( $requested ) ) {
		$requested = reset( $requested );
	}
	$requested = trim( (string) $requested );

	if ( '' === $requested ) {
		// A client that names no audience gets ours. Nothing else is on offer.
		return $ours;
	}

	// Compared without a trailing slash, because clients differ there and it
	// does not change which server is meant.
	if ( untrailingslashit( $requested ) === untrailingslashit( $ours ) ) {
		return $ours;
	}

	return new WP_Error(
		'invalid_target',
		__( 'This site can only issue access for its own WebinarIgnition connection.', 'webinar-ignition' )
	);
}

/**
 * Verify a PKCE code verifier against the stored challenge.
 *
 * S256 only. plain is refused everywhere in this server, including here, so a
 * downgrade cannot be smuggled in through a stored record.
 *
 * @param string $verifier  Presented verifier.
 * @param string $challenge Stored challenge.
 * @return bool
 */
function wi_oauth_verify_pkce( $verifier, $challenge ) {
	$verifier  = (string) $verifier;
	$challenge = (string) $challenge;

	// RFC 7636: 43–128 characters from an unreserved set.
	if ( strlen( $verifier ) < 43 || strlen( $verifier ) > 128 ) {
		return false;
	}
	if ( ! preg_match( '/^[A-Za-z0-9\-._~]+$/', $verifier ) ) {
		return false;
	}

	$computed = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' );

	return hash_equals( $challenge, $computed );
}

/* -------------------------------------------------------------------------
 * POST /register — RFC 7591
 * ---------------------------------------------------------------------- */

/**
 * Dynamic client registration.
 *
 * Open to the internet by design: that is what makes "add connector" work in an
 * MCP client without the host copying keys around. Registering a client grants
 * nothing on its own — no data is reachable until a logged-in administrator has
 * clicked Allow on the consent screen. What it does cost is a database row, so
 * the rate limit below is the actual defence here.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function wi_oauth_handle_register( WP_REST_Request $request ) {
	if ( ! wi_oauth_rate_floor( 'register', 10, HOUR_IN_SECONDS ) ) {
		return wi_oauth_error_response(
			'temporarily_unavailable',
			__( 'Several connections were already registered from this address in the last hour. Please wait a little and try again.', 'webinar-ignition' ),
			429
		);
	}

	$body = $request->get_json_params();
	if ( ! is_array( $body ) ) {
		$body = $request->get_params();
	}
	if ( ! is_array( $body ) ) {
		return wi_oauth_error_response(
			'invalid_client_metadata',
			__( 'The registration request could not be read. It has to be a JSON object.', 'webinar-ignition' )
		);
	}

	$uris  = isset( $body['redirect_uris'] ) ? $body['redirect_uris'] : array();
	$uris  = is_array( $uris ) ? $uris : array( $uris );
	$clean = array();

	foreach ( $uris as $uri ) {
		$uri = trim( (string) $uri );
		if ( ! wi_oauth_redirect_uri_is_acceptable( $uri ) ) {
			return wi_oauth_error_response(
				'invalid_redirect_uri',
				__( 'A redirect address has to use https, or http on localhost. Anything else would send the login result over an unprotected connection.', 'webinar-ignition' )
			);
		}
		$clean[] = $uri;
		if ( count( $clean ) >= 10 ) {
			break;
		}
	}

	if ( empty( $clean ) ) {
		return wi_oauth_error_response(
			'invalid_redirect_uri',
			__( 'At least one redirect address is needed so the login can hand the result back to your app.', 'webinar-ignition' )
		);
	}

	$method  = isset( $body['token_endpoint_auth_method'] ) ? sanitize_text_field( (string) $body['token_endpoint_auth_method'] ) : 'none';
	$allowed = array( 'none', 'client_secret_basic', 'client_secret_post' );
	if ( ! in_array( $method, $allowed, true ) ) {
		return wi_oauth_error_response(
			'invalid_client_metadata',
			__( 'This site supports the authentication methods none, client_secret_basic and client_secret_post.', 'webinar-ignition' )
		);
	}

	$grants = isset( $body['grant_types'] ) && is_array( $body['grant_types'] ) ? array_map( 'strval', $body['grant_types'] ) : array( 'authorization_code', 'refresh_token' );
	foreach ( $grants as $grant ) {
		if ( ! in_array( $grant, array( 'authorization_code', 'refresh_token' ), true ) ) {
			return wi_oauth_error_response(
				'invalid_client_metadata',
				__( 'This site issues access through the authorization code flow with refresh tokens. Other grant types are not available.', 'webinar-ignition' )
			);
		}
	}

	$responses = isset( $body['response_types'] ) && is_array( $body['response_types'] ) ? array_map( 'strval', $body['response_types'] ) : array( 'code' );
	foreach ( $responses as $response_type ) {
		// "code" only. The implicit flow (token in the URL fragment) is gone in
		// OAuth 2.1, and accepting it here would be the one setting that undoes
		// every other precaution in this file.
		if ( 'code' !== $response_type ) {
			return wi_oauth_error_response(
				'invalid_client_metadata',
				__( 'This site only supports the code response type. Older flows that put the token straight into the address are not offered.', 'webinar-ignition' )
			);
		}
	}
	if ( empty( $responses ) ) {
		$responses = array( 'code' );
	}

	$created = wi_oauth_create_client(
		array(
			'client_name'    => isset( $body['client_name'] ) ? sanitize_text_field( (string) $body['client_name'] ) : '',
			'redirect_uris'  => $clean,
			'grant_types'    => $grants,
			'response_types' => $responses,
			'auth_method'    => $method,
			'scope'          => wi_oauth_filter_scope( isset( $body['scope'] ) ? (string) $body['scope'] : '' ),
		)
	);

	if ( is_wp_error( $created ) ) {
		return wi_oauth_error_response( 'server_error', $created->get_error_message(), 500 );
	}

	$out = array(
		'client_id'                  => $created['client_id'],
		'client_id_issued_at'        => strtotime( $created['created_gmt'] . ' UTC' ),
		'client_name'                => $created['client_name'],
		'redirect_uris'              => $created['redirect_uris'],
		'grant_types'                => $grants,
		'response_types'             => $responses,
		'token_endpoint_auth_method' => $method,
		'scope'                      => $created['scope'],
	);

	if ( '' !== $created['raw_secret'] ) {
		// The one and only time this value leaves the server. Only its hash is
		// stored, so it cannot be shown again — not even to the host.
		$out['client_secret']            = $created['raw_secret'];
		$out['client_secret_expires_at'] = 0;
	}

	$response = new WP_REST_Response( $out, 201 );
	$response->header( 'Cache-Control', 'no-store' );

	return $response;
}

/* -------------------------------------------------------------------------
 * POST /token
 * ---------------------------------------------------------------------- */

/**
 * Identify the calling client, with its secret when it has one.
 *
 * Accepts client_secret_basic (Authorization: Basic) and client_secret_post
 * (form fields), as advertised in the metadata.
 *
 * @param WP_REST_Request $request Request.
 * @return array<string,mixed>|WP_Error Client row.
 */
function wi_oauth_authenticate_client( WP_REST_Request $request ) {
	$client_id = (string) $request->get_param( 'client_id' );
	$secret    = (string) $request->get_param( 'client_secret' );

	$header = wi_oauth_request_auth_header();
	if ( 0 === stripos( $header, 'basic ' ) ) {
		$decoded = base64_decode( substr( $header, 6 ), true );
		if ( is_string( $decoded ) && false !== strpos( $decoded, ':' ) ) {
			$split     = explode( ':', $decoded, 2 );
			$client_id = '' !== $client_id ? $client_id : rawurldecode( $split[0] );
			$secret    = rawurldecode( $split[1] );
		}
	}

	if ( '' === $client_id ) {
		return new WP_Error(
			'invalid_client',
			__( 'The request did not say which connection it belongs to.', 'webinar-ignition' )
		);
	}

	$client = wi_oauth_get_client( $client_id );
	if ( null === $client ) {
		return new WP_Error(
			'invalid_client',
			__( 'This connection is not known on this site any more. Please connect again from your app.', 'webinar-ignition' )
		);
	}

	if ( ! wi_oauth_client_is_public( $client ) && ! wi_oauth_client_secret_matches( $client, $secret ) ) {
		return new WP_Error(
			'invalid_client',
			__( 'The connection could not prove who it is.', 'webinar-ignition' )
		);
	}

	return $client;
}

/**
 * Token endpoint.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function wi_oauth_handle_token( WP_REST_Request $request ) {
	if ( ! wi_oauth_rate_floor( 'token', 60, 5 * MINUTE_IN_SECONDS ) ) {
		return wi_oauth_error_response(
			'temporarily_unavailable',
			__( 'Too many token requests came from this address in a short time. Please wait a moment and try again.', 'webinar-ignition' ),
			429
		);
	}

	$client = wi_oauth_authenticate_client( $request );
	if ( is_wp_error( $client ) ) {
		return wi_oauth_error_response( $client->get_error_code(), $client->get_error_message(), 401 );
	}

	$grant = (string) $request->get_param( 'grant_type' );

	if ( 'authorization_code' === $grant ) {
		return wi_oauth_token_from_code( $request, $client );
	}
	if ( 'refresh_token' === $grant ) {
		return wi_oauth_token_from_refresh( $request, $client );
	}

	return wi_oauth_error_response(
		'unsupported_grant_type',
		__( 'This site issues access through the authorization code flow and refresh tokens only.', 'webinar-ignition' )
	);
}

/**
 * Is this user still someone we may act as?
 *
 * A token outlives the account it was made for. A user who was deleted, or who
 * lost the administrator role since the day they clicked Allow, must not keep
 * an AI client running in their name.
 *
 * @param int $user_id User id.
 * @return bool
 */
function wi_oauth_user_still_allowed( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id <= 0 ) {
		return false;
	}

	$user = get_userdata( $user_id );
	if ( ! $user || ! $user->exists() ) {
		return false;
	}

	return user_can( $user, 'manage_options' );
}

/**
 * The token response body.
 *
 * @param array<string,mixed> $pair Result of wi_oauth_issue_token_pair().
 * @return WP_REST_Response
 */
function wi_oauth_token_response( array $pair ) {
	$response = new WP_REST_Response(
		array(
			'access_token'  => $pair['access_token'],
			'token_type'    => 'Bearer',
			'expires_in'    => (int) $pair['expires_in'],
			'refresh_token' => $pair['refresh_token'],
			'scope'         => $pair['scope'],
		),
		200
	);
	$response->header( 'Cache-Control', 'no-store' );
	$response->header( 'Pragma', 'no-cache' );

	return $response;
}

/**
 * grant_type=authorization_code
 *
 * @param WP_REST_Request     $request Request.
 * @param array<string,mixed> $client  Client row.
 * @return WP_REST_Response
 */
function wi_oauth_token_from_code( WP_REST_Request $request, array $client ) {
	$code = (string) $request->get_param( 'code' );
	if ( '' === $code ) {
		return wi_oauth_error_response(
			'invalid_request',
			__( 'The login result is missing from this request.', 'webinar-ignition' )
		);
	}

	$row = wi_oauth_consume_code( $code );
	if ( null === $row ) {
		return wi_oauth_error_response(
			'invalid_grant',
			__( 'This login has already been used or has expired. Please start the connection again.', 'webinar-ignition' )
		);
	}

	if ( ! hash_equals( (string) $row['client_id'], (string) $client['client_id'] ) ) {
		return wi_oauth_error_response(
			'invalid_grant',
			__( 'This login belongs to a different connection.', 'webinar-ignition' )
		);
	}

	$redirect = (string) $request->get_param( 'redirect_uri' );
	if ( '' === $redirect || ! hash_equals( (string) $row['redirect_uri'], $redirect ) ) {
		return wi_oauth_error_response(
			'invalid_grant',
			__( 'The redirect address does not match the one the login was started with.', 'webinar-ignition' )
		);
	}

	$verifier = (string) $request->get_param( 'code_verifier' );
	if ( '' === $verifier || ! wi_oauth_verify_pkce( $verifier, (string) $row['code_challenge'] ) ) {
		return wi_oauth_error_response(
			'invalid_grant',
			__( 'The proof that this request comes from the app that started the login is missing or wrong.', 'webinar-ignition' )
		);
	}

	if ( ! wi_oauth_user_still_allowed( (int) $row['user_id'] ) ) {
		return wi_oauth_error_response(
			'invalid_grant',
			__( 'The account that approved this connection can no longer manage this site.', 'webinar-ignition' ),
			403
		);
	}

	$resource = wi_oauth_validate_resource( $request->get_param( 'resource' ) );
	if ( is_wp_error( $resource ) ) {
		return wi_oauth_error_response( 'invalid_target', $resource->get_error_message() );
	}
	if ( '' !== (string) $row['resource'] && untrailingslashit( (string) $row['resource'] ) !== untrailingslashit( $resource ) ) {
		return wi_oauth_error_response(
			'invalid_target',
			__( 'This login was approved for a different connection target.', 'webinar-ignition' )
		);
	}

	$pair = wi_oauth_issue_token_pair(
		array(
			'client_id' => (string) $client['client_id'],
			'user_id'   => (int) $row['user_id'],
			'scope'     => (string) $row['scope'],
			'resource'  => $resource,
		)
	);
	if ( is_wp_error( $pair ) ) {
		return wi_oauth_error_response( 'server_error', $pair->get_error_message(), 500 );
	}

	return wi_oauth_token_response( $pair );
}

/**
 * grant_type=refresh_token
 *
 * Rotation is unconditional: the presented refresh token dies here and a new one
 * goes out with the response. If a refresh token that was already spent turns up
 * again, one of the two holders is not the client we gave it to and there is no
 * way to tell which — so the whole family is withdrawn and the host reconnects
 * once. That is the standard answer to a stolen refresh token, and skipping it
 * would mean a thief keeps access forever.
 *
 * @param WP_REST_Request     $request Request.
 * @param array<string,mixed> $client  Client row.
 * @return WP_REST_Response
 */
function wi_oauth_token_from_refresh( WP_REST_Request $request, array $client ) {
	$token = (string) $request->get_param( 'refresh_token' );
	if ( '' === $token ) {
		return wi_oauth_error_response(
			'invalid_request',
			__( 'The refresh token is missing from this request.', 'webinar-ignition' )
		);
	}

	$row = wi_oauth_find_token( $token, 'refresh' );
	if ( null === $row ) {
		return wi_oauth_error_response(
			'invalid_grant',
			__( 'This connection is no longer valid. Please connect again from your app.', 'webinar-ignition' )
		);
	}

	if ( ! hash_equals( (string) $row['client_id'], (string) $client['client_id'] ) ) {
		return wi_oauth_error_response(
			'invalid_grant',
			__( 'This refresh token belongs to a different connection.', 'webinar-ignition' )
		);
	}

	if ( ! empty( $row['used'] ) || ! empty( $row['revoked'] ) ) {
		wi_oauth_revoke_family( (string) $row['family_id'] );
		return wi_oauth_error_response(
			'invalid_grant',
			__( 'This refresh token was already used once, which can mean it was copied. Access for this connection has been withdrawn — please connect again from your app.', 'webinar-ignition' )
		);
	}

	if ( ! wi_oauth_token_is_live( $row ) ) {
		return wi_oauth_error_response(
			'invalid_grant',
			__( 'This connection has expired. Please connect again from your app.', 'webinar-ignition' )
		);
	}

	if ( ! wi_oauth_user_still_allowed( (int) $row['user_id'] ) ) {
		wi_oauth_revoke_family( (string) $row['family_id'] );
		return wi_oauth_error_response(
			'invalid_grant',
			__( 'The account behind this connection can no longer manage this site.', 'webinar-ignition' ),
			403
		);
	}

	$resource = wi_oauth_validate_resource( $request->get_param( 'resource' ) );
	if ( is_wp_error( $resource ) ) {
		return wi_oauth_error_response( 'invalid_target', $resource->get_error_message() );
	}
	if ( '' !== (string) $row['resource'] && untrailingslashit( (string) $row['resource'] ) !== untrailingslashit( $resource ) ) {
		return wi_oauth_error_response(
			'invalid_target',
			__( 'This connection was approved for a different target.', 'webinar-ignition' )
		);
	}

	// Scope can shrink on refresh, never grow.
	$scope = (string) $row['scope'];
	$asked = trim( (string) $request->get_param( 'scope' ) );
	if ( '' !== $asked ) {
		$granted = explode( ' ', $scope );
		$kept    = array();
		foreach ( preg_split( '/\s+/', $asked ) as $one ) {
			if ( in_array( $one, $granted, true ) ) {
				$kept[] = $one;
			}
		}
		if ( empty( $kept ) ) {
			return wi_oauth_error_response(
				'invalid_scope',
				__( 'The permissions asked for were never granted to this connection.', 'webinar-ignition' )
			);
		}
		$scope = implode( ' ', $kept );
	}

	// The refresh token is spent LAST, after everything that can legitimately fail has
	// been checked. Claiming it earlier meant a client that merely asked for the wrong
	// resource or a scope it never had lost its connection over a typo: the token was
	// already burnt, the family was not revoked, and the host had to authorise again for
	// nothing. Nothing above this line writes, so an early return costs the caller only
	// the error it asked for.
	if ( ! wi_oauth_claim_refresh_token( (int) $row['id'] ) ) {
		// Somebody else claimed the same token in the same instant.
		wi_oauth_revoke_family( (string) $row['family_id'] );
		return wi_oauth_error_response(
			'invalid_grant',
			__( 'This refresh token was used twice at once. Access for this connection has been withdrawn — please connect again from your app.', 'webinar-ignition' )
		);
	}

	$pair = wi_oauth_issue_token_pair(
		array(
			'client_id' => (string) $client['client_id'],
			'user_id'   => (int) $row['user_id'],
			'scope'     => $scope,
			'resource'  => $resource,
			'family_id' => (string) $row['family_id'],
		)
	);
	if ( is_wp_error( $pair ) ) {
		return wi_oauth_error_response( 'server_error', $pair->get_error_message(), 500 );
	}

	return wi_oauth_token_response( $pair );
}

/* -------------------------------------------------------------------------
 * POST /revoke — RFC 7009
 * ---------------------------------------------------------------------- */

/**
 * Token revocation.
 *
 * RFC 7009 answers 200 whether or not the token existed, so a caller cannot use
 * this endpoint to find out which tokens are real.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function wi_oauth_handle_revoke( WP_REST_Request $request ) {
	if ( ! wi_oauth_rate_floor( 'revoke', 60, 5 * MINUTE_IN_SECONDS ) ) {
		return wi_oauth_error_response(
			'temporarily_unavailable',
			__( 'Too many requests came from this address in a short time. Please wait a moment and try again.', 'webinar-ignition' ),
			429
		);
	}

	$client = wi_oauth_authenticate_client( $request );
	if ( is_wp_error( $client ) ) {
		return wi_oauth_error_response( $client->get_error_code(), $client->get_error_message(), 401 );
	}

	$token = (string) $request->get_param( 'token' );
	$hint  = (string) $request->get_param( 'token_type_hint' );
	$order = ( 'refresh_token' === $hint ) ? array( 'refresh', 'access' ) : array( 'access', 'refresh' );

	foreach ( $order as $type ) {
		$row = wi_oauth_find_token( $token, $type );
		if ( null === $row ) {
			continue;
		}
		if ( ! hash_equals( (string) $row['client_id'], (string) $client['client_id'] ) ) {
			// Not this client's token. Nothing happens, and we do not say so.
			break;
		}
		if ( 'refresh' === $type ) {
			// Withdrawing a refresh token takes its access tokens with it.
			wi_oauth_revoke_family( (string) $row['family_id'] );
		} else {
			wi_oauth_revoke_token_row( (int) $row['id'] );
		}
		break;
	}

	$response = new WP_REST_Response( array(), 200 );
	$response->header( 'Cache-Control', 'no-store' );

	return $response;
}

/* -------------------------------------------------------------------------
 * Bearer authentication for the MCP endpoint
 * ---------------------------------------------------------------------- */

/**
 * The raw Authorization header, wherever the server put it.
 *
 * @return string
 */
function wi_oauth_request_auth_header() {
	$keys = array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' );
	foreach ( $keys as $key ) {
		if ( ! empty( $_SERVER[ $key ] ) ) {
			return trim( (string) wp_unslash( $_SERVER[ $key ] ) );
		}
	}

	if ( function_exists( 'apache_request_headers' ) ) {
		$headers = apache_request_headers();
		if ( is_array( $headers ) ) {
			foreach ( $headers as $name => $value ) {
				if ( 'authorization' === strtolower( (string) $name ) ) {
					return trim( (string) $value );
				}
			}
		}
	}

	return '';
}

/**
 * Where a client should fetch one of the two discovery documents.
 *
 * Returns the canonical /.well-known/… address on sites with rewriting on, and the
 * REST address on sites without it. On a plain-permalink site the canonical path never
 * reaches PHP — the web server answers "no such file" first — so handing a client that
 * address would send it to a dead end and the connection would fail with nothing to go
 * on. The REST address is reachable either way.
 *
 * @param string $document oauth-protected-resource | oauth-authorization-server.
 * @return string
 */
function wi_oauth_metadata_url( $document ) {
	$document = ( 'oauth-authorization-server' === $document )
		? 'oauth-authorization-server'
		: 'oauth-protected-resource';

	if ( '' !== (string) get_option( 'permalink_structure' ) ) {
		return wi_oauth_issuer() . '/.well-known/' . $document;
	}

	return rest_url( WI_MCP_REST_NAMESPACE . '/.well-known/' . $document );
}

/**
 * The WWW-Authenticate header value a 401 has to carry.
 *
 * Without resource_metadata an MCP client has no way to find the authorization
 * server, and the connection attempt simply fails with no path forward. This is
 * the one header that makes the whole discovery chain work.
 *
 * @param string $error Machine error code.
 * @param string $desc  Human description.
 * @param string $scope The scope a 403 answer is asking for (empty = none).
 * @return string
 */
function wi_oauth_www_authenticate( $error = 'invalid_token', $desc = '', $scope = '' ) {
	$value = sprintf(
		'Bearer resource_metadata="%s"',
		wi_oauth_metadata_url( 'oauth-protected-resource' )
	);

	if ( '' !== $error ) {
		$value .= sprintf( ', error="%s"', str_replace( '"', '', $error ) );
	}
	if ( '' !== $desc ) {
		$value .= sprintf( ', error_description="%s"', str_replace( '"', '', $desc ) );
	}
	if ( '' !== $scope ) {
		// RFC 6750: the scope the request needed, so an OAuth-aware client can ask
		// the host to widen the connection instead of guessing.
		$value .= sprintf( ', scope="%s"', str_replace( '"', '', (string) $scope ) );
	}

	return $value;
}

/**
 * A 401 that tells the client where to authenticate.
 *
 * @param string $error Error code.
 * @param string $desc  Human sentence.
 * @return WP_Error
 */
function wi_oauth_unauthorized( $error, $desc ) {
	if ( ! headers_sent() ) {
		header( 'WWW-Authenticate: ' . wi_oauth_www_authenticate( $error, $desc ) );
	}

	return new WP_Error(
		'wi_oauth_' . $error,
		$desc,
		array(
			'status'      => 401,
			'oauth_error' => $error,
		)
	);
}

/**
 * Check the bearer token on an MCP request and become its owner.
 *
 * Four things have to hold: the token exists and is live, it was issued for THIS
 * server (audience), the account behind it may still manage the site, and it
 * arrived in the Authorization header. Only then does wp_set_current_user() run —
 * and from that point every current_user_can() inside the kernel and inside each
 * ability is a real check against a real user, not a pretend one.
 *
 * @return true|WP_Error
 */
function wi_oauth_authenticate_bearer() {
	// A token in the URL ends up in server logs, browser history and referrers.
	// OAuth 2.1 forbids it, and so does this server — loudly, so a client that
	// tries it gets told instead of silently falling back to "not logged in".
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( isset( $_GET['access_token'] ) || isset( $_GET['token'] ) ) {
		return new WP_Error(
			'wi_oauth_invalid_request',
			__( 'The access token must be sent in the Authorization header, never in the address. Please update the connection settings in your app.', 'webinar-ignition' ),
			array( 'status' => 400 )
		);
	}

	$header = wi_oauth_request_auth_header();
	if ( 0 !== stripos( $header, 'bearer ' ) ) {
		return wi_oauth_unauthorized(
			'invalid_request',
			__( 'This connection needs to sign in first.', 'webinar-ignition' )
		);
	}

	$token = trim( substr( $header, 7 ) );
	if ( '' === $token ) {
		return wi_oauth_unauthorized(
			'invalid_token',
			__( 'This connection needs to sign in first.', 'webinar-ignition' )
		);
	}

	$row = wi_oauth_find_token( $token, 'access' );
	if ( null === $row || ! wi_oauth_token_is_live( $row ) ) {
		return wi_oauth_unauthorized(
			'invalid_token',
			__( 'This connection has expired or was withdrawn. Please connect again from your app.', 'webinar-ignition' )
		);
	}

	// Audience. A token minted by some other MCP server, or for some other
	// endpoint, is refused here even if it is otherwise perfectly valid — and a
	// token of ours is never passed on to anybody else.
	if ( untrailingslashit( (string) $row['resource'] ) !== untrailingslashit( wi_oauth_resource_url() ) ) {
		return wi_oauth_unauthorized(
			'invalid_token',
			__( 'This access token was not issued for this site.', 'webinar-ignition' )
		);
	}

	if ( ! wi_oauth_user_still_allowed( (int) $row['user_id'] ) ) {
		return wi_oauth_unauthorized(
			'invalid_token',
			__( 'The account behind this connection can no longer manage this site.', 'webinar-ignition' )
		);
	}

	wp_set_current_user( (int) $row['user_id'] );

	$GLOBALS['wi_oauth_current_token'] = array(
		'client_id' => (string) $row['client_id'],
		'user_id'   => (int) $row['user_id'],
		'scope'     => (string) $row['scope'],
	);

	return true;
}

/**
 * The scope string of the token on the current request.
 *
 * @return string
 */
function wi_oauth_current_scope() {
	if ( isset( $GLOBALS['wi_oauth_current_token']['scope'] ) ) {
		return (string) $GLOBALS['wi_oauth_current_token']['scope'];
	}

	return '';
}

/**
 * The scopes a token carries, one entry per scope.
 *
 * Pure string work, no WordPress: the same list the consent screen writes and the
 * bearer check reads, so a caller does not have to re-split the string by hand.
 *
 * @param string $scope Space-separated scope string.
 * @return array<int,string>
 */
function wi_oauth_scope_list( $scope ) {
	$out = array();
	foreach ( preg_split( '/\s+/', trim( (string) $scope ) ) as $one ) {
		if ( '' !== $one ) {
			$out[] = $one;
		}
	}
	return $out;
}

/**
 * Whether a token scope covers an effect the host approved.
 *
 * webinars:read covers reading only. webinars:write covers both, because whoever
 * may change a webinar may also look at it (the consent screen words it that way
 * too). Nothing else is implied: an empty scope covers nothing.
 *
 * This is the ONE reading of "what may this token do". The kernel asks it, so a
 * per-tool rule can never drift from the consent screen.
 *
 * @param string $scope  Space-separated scope string of the token.
 * @param string $effect 'read' or 'write'.
 * @return bool
 */
function wi_oauth_scope_covers( $scope, $effect ) {
	$list  = wi_oauth_scope_list( $scope );
	$write = in_array( 'webinars:write', $list, true );

	if ( 'write' === $effect ) {
		return $write;
	}

	return $write || in_array( 'webinars:read', $list, true );
}

/**
 * The effect a capability scope has.
 *
 * The kernel's three scopes are about blast radius, not about reading: 'read' never
 * changes anything, while 'content' and 'control' both write. An unknown value is
 * treated as a write, so nothing gets looser than what the catalogue says.
 *
 * @param string $capability_scope read|content|control.
 * @return string 'read' or 'write'.
 */
function wi_oauth_effect_for_capability_scope( $capability_scope ) {
	return ( 'read' === (string) $capability_scope ) ? 'read' : 'write';
}

/**
 * The token scope a capability of this scope needs.
 *
 * @param string $capability_scope read|content|control.
 * @return string webinars:read or webinars:write.
 */
function wi_oauth_required_token_scope( $capability_scope ) {
	return ( 'read' === wi_oauth_effect_for_capability_scope( $capability_scope ) ) ? 'webinars:read' : 'webinars:write';
}

/**
 * Whether the current request's OAuth token carries the standing-confirmation
 * scope ("einmal fuer immer", #C).
 *
 * Returns false whenever no OAuth token is in play at all — the plugin's own
 * assistant and wp-admin carry no token, so there this is always false and the
 * per-call confirm:true requirement stays exactly as it is.
 *
 * @return bool
 */
function wi_oauth_current_request_has_standing_confirm() {
	return in_array( 'webinars:switch-unattended', wi_oauth_scope_list( wi_oauth_current_scope() ), true );
}
