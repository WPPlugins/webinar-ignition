<?php
/**
 * Minimal Node.js realtime helpers (CTA notify URL, Q&A tick — no PII in payloads).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Default WI public relay base (no trailing slash). Override via option or filter.
 *
 * @return string
 */
function wi_node_service_default_base_url() {
	return 'https://rt.webinarignition.com';
}

/**
 * Shared WI Node relay API key (all installs — Free + Premium). Used when no site-specific override is set.
 *
 * @return string
 */
function wi_node_default_api_key() {
	$key = '6c8db40a5a81037bd5f6d55ee39b5fc89fed3e9f72f4159c523ea648737d3102';
	return (string) apply_filters( 'wi_node_default_api_key', $key );
}

/**
 * Public socket token shipped with every install — separate from the real server secret.
 * Used only for browser Socket.IO auth; never a credential for server-to-server routes.
 *
 * @return string
 */
function wi_node_default_socket_key() {
	$key = '6e49a201c86e11e7c54352ba805204fcb05085250b6569adaec4ea35e943ba5a';
	return (string) apply_filters( 'wi_node_default_socket_key', $key );
}

/**
 * Base URL for Node relay (no trailing slash).
 *
 * @return string
 */
function wi_node_get_base_url() {
	$url = get_option( 'webinarignition_node_service_base_url', '' );
	if ( is_string( $url ) ) {
		$url = trim( $url );
	}
	if ( '' !== $url ) {
		return rtrim( esc_url_raw( $url ), '/' );
	}

	return rtrim( (string) apply_filters( 'wi_node_service_default_base_url', wi_node_service_default_base_url() ), '/' );
}

/**
 * Full URL for legacy CTA broadcast endpoint.
 *
 * @return string
 */
function wi_node_get_cta_updated_url() {
	return wi_node_get_base_url() . '/cta-updated';
}

/**
 * Full URL for generic WI signal (e.g. questions_refresh). Node must implement /wi-signal.
 *
 * Override via filter when your relay uses a different path until Fly is redeployed.
 *
 * @return string
 */
function wi_node_get_wi_signal_url() {
	$url = wi_node_get_base_url() . '/wi-signal';

	return (string) apply_filters( 'wi_node_wi_signal_url', $url );
}

/**
 * API key for Node relay authentication. Set via WP option or constant.
 * Default: the dedicated server secret (wi_node_default_api_key()) — stock installs without an
 * option/constant now automatically send the real secret (Security-Option-B Stufe 2).
 *
 * @return string
 */
function wi_node_get_api_key() {
	if ( defined( 'WI_NODE_API_KEY' ) && '' !== WI_NODE_API_KEY ) {
		return WI_NODE_API_KEY;
	}
	$key = get_option( 'webinarignition_node_api_key', '' );
	$key = is_string( $key ) ? trim( $key ) : '';
	// Self-heal: a stored copy of the OLD shared default is not a real override — it would
	// keep this install on the legacy key that the relay stops accepting after the deadline.
	// Ignore it so the dedicated server secret is used automatically. Real custom keys differ
	// from the old default and stay untouched.
	if ( '' !== $key && $key === wi_node_default_socket_key() ) {
		// A stored copy of the OLD shared default is not a real override — the old path is
		// retired. Remove it from the database so the install permanently uses the dedicated
		// server secret. Real custom keys differ from the old default and stay untouched.
		delete_option( 'webinarignition_node_api_key' );
		$key = '';
	}
	if ( '' === $key ) {
		$key = wi_node_default_api_key();
	}
	return $key;
}

/**
 * Base headers for WP → Node JSON POST calls (Content-Type + API key) — NO licence token.
 *
 * Deliberately token-free: the realtime licence token is scoped `realtime` and the AI relay
 * rejects it with 401 `token_wrong_scope` on every AI endpoint (`/wi-ai/chat`, `/wi-ai/quota`,
 * `/v1/agent-learn`, `/v1/feedback`). AI callers therefore use this base and add their own
 * `wi_ai_relay_auth_headers()`; realtime callers use `wi_node_realtime_json_headers()`.
 * (Prüfer-Befund HOCH 1, 2026-09-12: the token used to be attached here for ALL calls and
 * broke the host AI chat / learn book whenever the AI issuer option was empty.)
 *
 * @return array<string,string>
 */
function wi_node_json_headers() {
	$headers = array( 'Content-Type' => 'application/json' );
	$key     = wi_node_get_api_key();
	if ( '' !== $key ) {
		$headers['X-WI-API-Key'] = $key;
	}
	// Einordnung beim Relay (Teil 1d): welche Fassung laeuft und welche Bauart installiert ist.
	// Beides nur zur Einordnung, nie ein Beweis: ein Client kann jede Kopfzeile behaupten.
	// Die Bauart kommt aus dem einen Wrapper, damit unsere Logik is_premium() nicht selbst ruft.
	if ( defined( 'WEBINARIGNITION_VERSION' ) && '' !== (string) WEBINARIGNITION_VERSION ) {
		$headers['X-WI-Plugin-Version'] = (string) WEBINARIGNITION_VERSION;
	}
	$premium_build = function_exists( 'wi_ai_relay_premium_build' ) ? wi_ai_relay_premium_build() : false;
	$headers['X-WI-Premium-Build'] = $premium_build ? '1' : '0';
	return $headers;
}

/**
 * Headers for realtime-relay calls (WP → Node) — base headers plus the short-lived,
 * site-bound `realtime` licence token. This is the real gate (Stufe 3): the key is embedded
 * in every install, the token is not. Only ever attach this to the realtime relay
 * (`wi_node_get_base_url()`); never to the AI relay (see `wi_node_json_headers()`).
 *
 * @return array<string,string>
 */
function wi_node_realtime_json_headers() {
	$headers = wi_node_json_headers();
	if ( function_exists( 'wi_node_license_token_get' ) ) {
		$token = wi_node_license_token_get();
		if ( '' !== $token ) {
			$headers['Authorization']      = 'Bearer ' . $token;
			$headers['X-WI-Token-Version'] = '1';
		}
	}
	return $headers;
}

/**
 * Socket token for browser Socket.IO auth (shared with Node).
 * Separate public token (wi_node_default_socket_key()) — never the server secret.
 *
 * @return string
 */
function wi_node_get_socket_token() {
	if ( defined( 'WI_NODE_SOCKET_TOKEN' ) && '' !== WI_NODE_SOCKET_TOKEN ) {
		return WI_NODE_SOCKET_TOKEN;
	}
	return wi_node_default_socket_key();
}

/**
 * Token issuer for the realtime licence gate — the AI relay's `POST /wi-ai/token`.
 *
 * Deliberately its own option/filter (separate from the AI chat gate
 * `webinarignition_ai_token_issuer_url`) so realtime can be secured without switching
 * AI chat over to tokens, and vice versa. Default: the WI AI relay.
 *
 * @return string Base URL, no trailing slash.
 */
function wi_node_license_issuer_url() {
	$url = get_option( 'webinarignition_node_license_issuer_url', '' );
	$url = is_string( $url ) ? trim( $url ) : '';
	if ( '' === $url ) {
		$url = 'https://wi-node-ai-relay.fly.dev';
	}
	return (string) apply_filters( 'wi_node_license_issuer_url', rtrim( esc_url_raw( $url ), '/' ) );
}

/**
 * Short-lived, site-bound licence token for the realtime relay (cached ~1 h).
 *
 * Paid installs send their Freemius licence key; free installs send the Freemius
 * installation id — the issuer verifies the install server-side either way. The
 * returned token is scoped `realtime` and never unlocks the AI budget. On issuer
 * failure the last still-valid token is kept (offline grace) and failures are
 * negative-cached 5 min so a cold issuer never hammers the relay.
 *
 * The body also reports the BUILD (`premium_build`, Teil 1d): a premium build without a
 * verified licence key then receives `realtime` alone instead of `realtime ai`, so the live
 * room keeps running and the AI path stays closed (token/issuer.js: premiumBuildGate).
 *
 * @param bool $force_refresh Skip cache and fetch fresh.
 * @return string Token, or '' when unavailable.
 */
function wi_node_license_token_get( $force_refresh = false ) {
	$cached = get_transient( 'wi_node_license_token' );
	if ( ! $force_refresh && is_array( $cached ) ) {
		if ( ! empty( $cached['token'] ) && ! empty( $cached['exp'] ) && time() < ( (int) $cached['exp'] - 60 ) ) {
			return (string) $cached['token'];
		}
		if ( ! empty( $cached['fail_until'] ) && time() < (int) $cached['fail_until'] ) {
			if ( ! empty( $cached['token'] ) && ! empty( $cached['exp'] ) && time() < (int) $cached['exp'] ) {
				return (string) $cached['token'];
			}
			return '';
		}
	}

	$site_key = function_exists( 'wi_node_get_site_key' ) ? wi_node_get_site_key() : '';
	if ( '' === (string) $site_key ) {
		return '';
	}

	$body = array(
		'site_url'       => untrailingslashit( (string) home_url() ),
		'site_key'       => $site_key,
		'scope'          => 'realtime',
		'plugin_version' => defined( 'WEBINARIGNITION_VERSION' ) ? (string) WEBINARIGNITION_VERSION : '',
		// Bauart, nicht Lizenz (Teil 1d, Gegenpruefung 07.11.2026): ohne diese Meldung sieht
		// der Aussteller keine Premium-Bauart und gibt `realtime ai` aus. Dieses Token steht
		// in Teilnehmer-Seiten und oeffnet damit den KI-Weg. Mit der Meldung bekommt eine
		// Premium-Bauart ohne geprueften Lizenzschluessel nur `realtime`, der Live-Raum
		// laeuft weiter (token/issuer.js: premiumBuildGate).
		'premium_build'  => function_exists( 'wi_ai_relay_premium_build' ) ? wi_ai_relay_premium_build() : false,
	);

	// Multisite parity (Prüfer-Befund M1): wi_node_get_site_key() appends ':' . blog_id.
	// The issuer must derive exactly the same value, so the blog id travels along — it is
	// appended to the Freemius-verified site_url on the relay side and can never point a
	// licence at a different site.
	if ( is_multisite() ) {
		$body['blog_id'] = (int) get_current_blog_id();
	}

	if ( function_exists( 'wi_ai_relay_license_key' ) ) {
		$license_key = (string) wi_ai_relay_license_key();
		if ( '' !== $license_key ) {
			$body['license_key'] = $license_key;
		}
	}
	if ( function_exists( 'wi_ai_relay_install_id' ) ) {
		$install_id = (int) wi_ai_relay_install_id();
		if ( $install_id > 0 ) {
			$body['install_id'] = $install_id;
		}
	}

	// Nothing the issuer could verify against — do not waste a round-trip.
	if ( empty( $body['license_key'] ) && empty( $body['install_id'] ) ) {
		return '';
	}

	$response = wp_remote_post(
		wi_node_license_issuer_url() . '/wi-ai/token',
		array(
			'timeout' => 5,
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( $body ),
		)
	);

	$grace = array();
	if ( is_array( $cached ) && ! empty( $cached['token'] ) && ! empty( $cached['exp'] ) && time() < (int) $cached['exp'] ) {
		$grace = array(
			'token' => (string) $cached['token'],
			'exp'   => (int) $cached['exp'],
		);
	}

	if ( is_wp_error( $response ) ) {
		set_transient(
			'wi_node_license_token',
			array_merge( $grace, array( 'fail_until' => time() + 5 * MINUTE_IN_SECONDS, 'error' => 'issuer_unreachable' ) ),
			5 * MINUTE_IN_SECONDS
		);
		return isset( $grace['token'] ) ? $grace['token'] : '';
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );

	if ( 200 === $code && is_array( $data ) && ! empty( $data['ok'] ) && ! empty( $data['token'] ) ) {
		$exp = isset( $data['exp'] ) ? (int) $data['exp'] : ( time() + HOUR_IN_SECONDS );
		$ttl = max( MINUTE_IN_SECONDS, $exp - time() - MINUTE_IN_SECONDS );
		set_transient(
			'wi_node_license_token',
			array(
				'token' => (string) $data['token'],
				'exp'   => $exp,
				'plan'  => isset( $data['plan'] ) ? sanitize_key( (string) $data['plan'] ) : '',
				'scope' => isset( $data['scope'] ) ? sanitize_key( (string) $data['scope'] ) : 'realtime',
			),
			$ttl
		);
		return (string) $data['token'];
	}

	$error = is_array( $data ) && ! empty( $data['error'] ) ? sanitize_key( (string) $data['error'] ) : 'issuer_http_' . $code;
	// A 401 is an authoritative rejection (no licence, no valid install) — drop grace.
	$is_license_reject = ( 401 === $code );
	set_transient(
		'wi_node_license_token',
		array_merge(
			$is_license_reject ? array() : $grace,
			array( 'fail_until' => time() + 5 * MINUTE_IN_SECONDS, 'error' => $error )
		),
		5 * MINUTE_IN_SECONDS
	);
	return ( ! $is_license_reject && isset( $grace['token'] ) ) ? $grace['token'] : '';
}

/**
 * Cached-only variant (no network round-trip) for callers that must not block render.
 *
 * @return string
 */
function wi_node_license_token_cached() {
	$cached = get_transient( 'wi_node_license_token' );
	if ( is_array( $cached ) && ! empty( $cached['token'] ) && ! empty( $cached['exp'] ) && time() < (int) $cached['exp'] ) {
		return (string) $cached['token'];
	}
	return '';
}

/**
 * Rate-limit the anonymous token refresh (Prüfer-Befund M2). The token itself is already
 * public (it is printed into every participant page), so this is flood protection for the
 * issuer path, not secrecy. The limit is deliberately generous: a single NAT/office IP can
 * carry hundreds of participant tabs (measured premise: ~600 participants behind one IP),
 * and the endpoint serves a cached token. Filterable for hosts with even larger ranges.
 *
 * @return bool True = too many requests from this IP.
 */
function wi_node_realtime_token_rate_limited() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '';
	if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
		$ip = 'unknown';
	}
	$max = (int) apply_filters( 'wi_node_realtime_token_rate_max', 600 );
	if ( $max < 1 ) {
		return false;
	}
	$key    = 'wi_rt_token_rl_' . md5( $ip );
	$now    = time();
	$bucket = get_transient( $key );
	if ( ! is_array( $bucket ) || ! isset( $bucket['start'], $bucket['count'] ) || ( $now - (int) $bucket['start'] ) >= 60 ) {
		$bucket = array(
			'start' => $now,
			'count' => 0,
		);
	}
	$bucket['count'] = (int) $bucket['count'] + 1;
	set_transient( $key, $bucket, 120 );
	return $bucket['count'] > $max;
}

/**
 * Permission check for the public realtime-token refresh (Prüfer-Befund M2).
 *
 * A participant page calls this same-origin (credentials: same-origin) and a same-origin
 * GET sends no Origin header — so an empty Origin is allowed. A foreign Origin must NOT
 * read a valid, site-bound token via reflected CORS credentials; it is rejected. No nonce
 * is used on purpose: the participant page has no logged-in session and a nonce would
 * break the anonymous refresh it depends on.
 *
 * @return true|\WP_Error
 */
function wi_node_realtime_token_permission() {
	$origin = function_exists( 'get_http_origin' ) ? get_http_origin() : '';
	if ( $origin ) {
		$origin_host = wp_parse_url( $origin, PHP_URL_HOST );
		$home_host   = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( $origin_host && $home_host && strtolower( (string) $origin_host ) !== strtolower( (string) $home_host ) ) {
			return new WP_Error( 'wi_token_foreign_origin', __( 'Forbidden.', 'webinar-ignition' ), array( 'status' => 403 ) );
		}
	}
	if ( wi_node_realtime_token_rate_limited() ) {
		return new WP_Error( 'wi_token_rate_limited', __( 'Too many requests. Please try again shortly.', 'webinar-ignition' ), array( 'status' => 429 ) );
	}
	return true;
}

/**
 * Strip the reflected CORS credentials for the token route (Prüfer-Befund M2). WordPress
 * REST reflects ANY Origin with `Access-Control-Allow-Credentials: true`; for this route
 * that would let a foreign script read the token. Same-origin fetches do not need CORS
 * headers at all, so removing them changes nothing legitimate.
 *
 * @param bool             $served  Whether the request has already been served.
 * @param \WP_HTTP_Response $result  Response.
 * @param \WP_REST_Request  $request Request.
 * @param \WP_REST_Server   $server  Server.
 * @return bool
 */
function wi_node_realtime_token_strip_cors( $served, $result, $request, $server ) {
	if ( ! $request instanceof WP_REST_Request || '/wi/v1/realtime-token' !== $request->get_route() ) {
		return $served;
	}
	header_remove( 'Access-Control-Allow-Origin' );
	header_remove( 'Access-Control-Allow-Credentials' );
	header_remove( 'Access-Control-Allow-Headers' );
	return $served;
}
add_filter( 'rest_pre_serve_request', 'wi_node_realtime_token_strip_cors', 20, 4 );

/**
 * Public refresh endpoint for the realtime licence token (Prüfer-Befund MITTEL 5).
 *
 * A participant tab can stay open for days (evergreen / countdown). The token embedded at
 * render time expires after ~1 h, so a socket that reconnects after the handshake grace
 * would be refused once the licence gate is required. This endpoint returns the
 * server-cached, currently valid token so the browser can refresh before reconnecting.
 *
 * The token is scoped `realtime` (never the AI budget), site-bound, and served from the
 * ~1 h transient. It is NOT treated as a secret: it is printed into every participant page.
 * M2 hardening only stops foreign origins (CORS credential reflect) and floods.
 */
function wi_node_register_realtime_token_route() {
	register_rest_route(
		'wi/v1',
		'/realtime-token',
		array(
			'methods'             => 'GET',
			'permission_callback' => 'wi_node_realtime_token_permission',
			'callback'            => function () {
				$token    = function_exists( 'wi_node_license_token_get' ) ? (string) wi_node_license_token_get() : '';
				$response = new WP_REST_Response(
					array(
						'ok'    => ( '' !== $token ),
						'token' => $token,
					),
					200
				);
				// Never cache a credential in a shared cache/CDN.
				$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
				return $response;
			},
		)
	);
}
add_action( 'rest_api_init', 'wi_node_register_realtime_token_route' );

/**
 * Browser-side token refresh (Prüfer-Befund MITTEL 5): Socket.IO `auth` becomes a function
 * that reads the latest token, so every (re)connect re-reads it. A lightweight refresher
 * fetches a fresh token from /wp-json/wi/v1/realtime-token every 20 minutes and when the tab
 * becomes visible again. Wrapping window.io keeps the change in one place instead of touching
 * every frontend socket.
 */
function wi_node_inline_realtime_auth() {
	if ( is_admin() ) {
		return;
	}
	if ( ! function_exists( 'wp_script_is' ) || ! wp_script_is( 'socket-io', 'enqueued' ) ) {
		return;
	}
	$refresh_url = esc_url_raw( rest_url( 'wi/v1/realtime-token' ) );
	$js          = <<<'JS'
(function(){
	if (window.WI_NODE_AUTH && window.WI_NODE_AUTH.ready) { return; }
	var AUTH = window.WI_NODE_AUTH = window.WI_NODE_AUTH || { token: '', license_token: '', ready: true };
	function pick(keys){
		var objs = [window.WEBINARIGNITION, window.WI_PROMPTER, window.WI_INTERACTIVE];
		for (var i = 0; i < objs.length; i++) {
			var o = objs[i];
			if (!o) { continue; }
			for (var j = 0; j < keys.length; j++) {
				if (o[keys[j]]) { return String(o[keys[j]]); }
			}
		}
		return '';
	}
	if (!AUTH.token) { AUTH.token = pick(['node_socket_token', 'socket_token', 'nodeSocketToken']); }
	if (!AUTH.license_token) { AUTH.license_token = pick(['node_license_token', 'license_token', 'nodeLicenseToken']); }

	var url = '__WI_REFRESH_URL__';
	var busy = false;
	function refresh(){
		if (busy || !url || !window.fetch) { return; }
		busy = true;
		fetch(url, { credentials: 'same-origin' })
			.then(function(r){ return r.json(); })
			.then(function(d){ if (d && d.token) { AUTH.license_token = String(d.token); } })
			.catch(function(){})
			.then(function(){ busy = false; });
	}
	// The embedded token may already be near expiry → refresh soon after load, then periodically.
	setTimeout(refresh, 60000);
	setInterval(refresh, 20 * 60 * 1000);
	document.addEventListener('visibilitychange', function(){ if (!document.hidden) { refresh(); } });

	function wrapAuth(staticAuth){
		return function(cb){
			var a = (staticAuth && typeof staticAuth === 'object') ? staticAuth : {};
			var token = a.token || AUTH.token || '';
			var lic = AUTH.license_token || a.license_token || '';
			var out = {};
			if (token) { out.token = token; }
			if (lic) { out.license_token = lic; }
			if (typeof cb === 'function') { cb(out); }
		};
	}
	function install(){
		var lib = window.io;
		if (typeof lib !== 'function' || lib.__wiAuthWrapped) { return; }
		var wrapped = function(url, opts){
			opts = opts || {};
			opts.auth = wrapAuth(opts.auth);
			return lib(url, opts);
		};
		for (var k in lib) { if (Object.prototype.hasOwnProperty.call(lib, k)) { wrapped[k] = lib[k]; } }
		if (!wrapped.connect) { wrapped.connect = wrapped; }
		wrapped.__wiAuthWrapped = true;
		window.io = wrapped;
	}
	install();
	if (!window.io || !window.io.__wiAuthWrapped) {
		var t = setInterval(function(){ install(); if (window.io && window.io.__wiAuthWrapped) { clearInterval(t); } }, 50);
		setTimeout(function(){ clearInterval(t); }, 3000);
	}
})();
JS;
	$js          = str_replace( '__WI_REFRESH_URL__', $refresh_url, $js );
	wp_add_inline_script( 'socket-io', $js, 'after' );
}
add_action( 'wp_footer', 'wi_node_inline_realtime_auth', 1 );

// The announced end of the legacy-key transition. The relay ACCEPTS the old shared key while
// this window is open (Tobias 2026-09-12, AGENTS §45), so pre-4.19.66 installs keep receiving
// their realtime ticks (CTA, master switch, Q&A, 100ms). The relay's cutoff is CONDITIONAL: it
// only bites when a release arms it (WI_LEGACY_KEY_CUTOFF_ARMED=1 on the Node services) — the
// date below is what then applies. If the update for old installs is not out yet, move the
// date instead of arming it. Keep in step with nodejs/config/legacyCutoff.js and
// wi-node-ai-relay/src/token/cutoff.js.
//
// HARD DEPENDENCY (§45): arming the cutoff is ONLY permissible once a Freemius release that
// ships the update for pre-4.19.66 installs is actually out BEFORE this date. If no such
// release has shipped by 2026-11-06, WI_LEGACY_KEY_CUTOFF_ARMED must be set to 0 on BOTH Node
// services (nodejs-small-wildflower-8030 and wi-node-ai-relay) — otherwise old installs that
// never got the update are cut off, which violates AGENTS §45.
if ( ! defined( 'WI_NODE_LEGACY_KEY_DEADLINE' ) ) {
	define( 'WI_NODE_LEGACY_KEY_DEADLINE', '2026-11-06' );
}

/**
 * First plugin version that authenticates to the relay with the dedicated server secret
 * (wi_node_default_api_key). Everything below still sends the legacy shared key.
 */
if ( ! defined( 'WI_NODE_SERVER_SECRET_VERSION' ) ) {
	define( 'WI_NODE_SERVER_SECRET_VERSION', '4.19.66' );
}

/**
 * Handle the notice dismiss on admin_init (before headers are sent). Setting the user-meta
 * flag here keeps the later admin_notices hook purely read/render — no redirect, no exit there.
 */
function wi_node_legacy_key_deadline_dismiss() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( ! isset( $_GET['wi_node_relay_notice_dismiss'] ) ) {
		return;
	}
	check_admin_referer( 'wi_node_relay_notice_dismiss' );
	update_user_meta( get_current_user_id(), 'wi_node_relay_notice_dismissed', 1 );
	wp_safe_redirect( remove_query_arg( array( 'wi_node_relay_notice_dismiss', '_wpnonce' ) ) );
	exit;
}

/**
 * One-line admin notice (manage_options): the realtime relay is moving to a dedicated server
 * secret. An install that still sends the old shared key KEEPS WORKING through the transition
 * window (Tobias 2026-09-12, AGENTS §45) — the notice therefore names the deadline and the
 * update, instead of claiming the install is already cut off (that was Prüfer-Befund N2's text;
 * it described a hard rejection that §45 forbids).
 * Render-only — dismissal is handled on admin_init (wi_node_legacy_key_deadline_dismiss).
 */
function wi_node_legacy_key_deadline_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( ! function_exists( 'wi_node_third_party_enabled' ) || ! wi_node_third_party_enabled() ) {
		return;
	}
	if ( get_user_meta( get_current_user_id(), 'wi_node_relay_notice_dismissed', true ) ) {
		return;
	}

	// Conditional on purpose: only warn while the install still authenticates with the
	// legacy shared key. An install that already runs a version sending the dedicated
	// server secret (and therefore already holds the new key) has nothing to update for.
	$wi_current_version = defined( 'WEBINARIGNITION_VERSION' ) ? (string) WEBINARIGNITION_VERSION : '';
	$wi_version_is_new  = ( '' !== $wi_current_version && version_compare( $wi_current_version, WI_NODE_SERVER_SECRET_VERSION, '>=' ) );
	$wi_uses_new_secret = ( wi_node_get_api_key() === wi_node_default_api_key() );
	if ( $wi_version_is_new && $wi_uses_new_secret ) {
		return;
	}

	$dismiss_url = wp_nonce_url( add_query_arg( 'wi_node_relay_notice_dismiss', '1' ), 'wi_node_relay_notice_dismiss' );
	echo '<div class="notice notice-warning is-dismissible" style="padding-bottom:8px">';
	echo '<p>' . esc_html( sprintf(
		/* translators: %1$s: deadline date, %2$s: minimum plugin version that sends the new key, %3$s: installed plugin version */
		__( 'WebinarIgnition: relay security upgrade — the realtime relay is moving to a dedicated server secret. This site still authenticates with the old shared key; realtime features (live updates, Q&A) keep working for now, but will need an update by %1$s. Please update to version %2$s or newer. Installed version: %3$s.', 'webinar-ignition' ),
		WI_NODE_LEGACY_KEY_DEADLINE,
		WI_NODE_SERVER_SECRET_VERSION,
		( '' !== $wi_current_version ? $wi_current_version : '?' )
	) ) . ' <a href="' . esc_url( $dismiss_url ) . '">' . esc_html__( 'Dismiss', 'webinar-ignition' ) . '</a></p>';
	echo '</div>';
}
add_action( 'admin_init', 'wi_node_legacy_key_deadline_dismiss' );
add_action( 'admin_notices', 'wi_node_legacy_key_deadline_notice', 20 );

/**
 * Stable per-WP-install key for Node relay room isolation (cloned sites / same webinar id).
 *
 * @return string Alphanumeric site key (max 32 chars).
 */
function wi_node_get_site_key() {
	$home = untrailingslashit( strtolower( (string) home_url() ) );
	if ( is_multisite() ) {
		$home .= ':' . (int) get_current_blog_id();
	}
	$key = substr( hash( 'sha256', $home ), 0, 16 );
	return (string) apply_filters( 'wi_node_site_key', $key );
}


/**
 * JSON body for /cta-updated (includes webinar_id for room-scoped clients).
 *
 * @param int                  $webinar_id Webinar id.
 * @param array<string,mixed> $extra      Extra keys (action, title, …).
 * @return array<string,mixed>
 */

/**
 * Compute a single global hash for a webinar that changes only on admin actions.
 * Covers: CTA states, master switch, Q&A visibility, language switch.
 * Used by Node relay (in-memory cache) and WP fallback endpoint.
 *
 * @param int $webinar_id
 * @return string MD5 hash (32 chars)
 */
function wi_compute_global_hash( $webinar_id ) {
	$wid = absint( $webinar_id );
	$data = get_option( 'webinarignition_campaign_' . $wid );
	$arr  = is_object( $data ) ? (array) $data : (array) $data;

	$hash_input = wp_json_encode( array(
		isset( $arr['live_ctas'] )      ? $arr['live_ctas']      : array(),
		isset( $arr['webinar_switch'] ) ? $arr['webinar_switch'] : '',
		get_option( 'webinarignition_live_qa_visible_' . $wid, '' ),
		get_option( 'webinarignition_100ms_language_switch_visible_' . $wid, '' ),
	) );

	return md5( $hash_input );
}

function wi_node_cta_broadcast_body( $webinar_id, $extra = array() ) {
	$wid = absint( $webinar_id );
	wi_invalidate_global_hash_cache( $wid );
	return array_merge(
		array(
			'id'         => 'webinarID-' . $wid,
			'webinar_id' => (string) $wid,
			// Must match the site the licence token was issued for. The token issuer signs
			// `site` from home_url() (see wi_node_license_token_get()); the relay compares
			// this field against that claim. site_url() differs from home_url() on subfolder
			// installs and produced a spurious site_mismatch 401 (Prüfer-Befund MITTEL 4).
			'site'       => home_url(),
			'site_key'   => wi_node_get_site_key(),
			'timestamp'  => current_time( 'c' ),
			'hash'       => wi_compute_global_hash( $wid ),
		),
		$extra
	);
}

/**
 * Whether global third-party realtime is enabled.
 *
 * @return bool
 */
function wi_node_third_party_enabled() {
	return 1 === (int) get_option( 'webinarignition_enable_third_party_server', 1 );
}

/**
 * Whether the interactive webinar experience (script-position CTA triggers, participant votes,
 * segment engagement) is enabled.
 *
 * Gated to staging on purpose: this is released/tested in parallel and must not run on live
 * installs. Active when the WI_INTERACTIVE_WEBINAR_ENABLED constant is explicitly set to true
 * OR WordPress reports environment type "staging". No host-name heuristics — .cloudwaysapps.com
 * also serves production installs.
 *
 * @return bool
 */
function wi_interactive_webinar_enabled() {
	if ( defined( 'WI_INTERACTIVE_WEBINAR_ENABLED' ) && WI_INTERACTIVE_WEBINAR_ENABLED ) {
		return (bool) apply_filters( 'wi_interactive_webinar_enabled', true );
	}
	if ( function_exists( 'wp_get_environment_type' ) ) {
		if ( 'staging' === (string) wp_get_environment_type() ) {
			return (bool) apply_filters( 'wi_interactive_webinar_enabled', true );
		}
	}
	return (bool) apply_filters( 'wi_interactive_webinar_enabled', false );
}

/**
 * Whether the HOST teleprompter (WP-admin console tab + room strip) is available.
 *
 * RELEASED (Tobias 2026-10-09): der Teleprompter ist jetzt auf ALLEN Installationen an — Staging,
 * Live, Kundenseiten. Es gibt KEINE Domain-/Umgebungs-Beschränkung mehr; die frühere Bindung an
 * WI_HOST_TELEPROMPTER_ENABLED / Staging ist entfernt. Grund: er funktioniert (Text + Scroll),
 * also wird er ausgeliefert.
 *
 * Er ist NUR die Host-Fläche (Skript, Beats, Mikrofon, Mitlaufen) — der TEILNEHMER-Overlay bleibt
 * an seinem eigenen Schalter (wi_interactive_webinar_enabled) und ist weiterhin nicht an. Für
 * Teilnehmer ändert sich also nichts.
 *
 * Abschalten kann eine Installation weiterhin: Filter 'wi_host_teleprompter_enabled' auf false.
 *
 * @return bool
 */
function wi_host_teleprompter_enabled() {
	// Alt-Konstante bleibt wirksam, aber nur noch zum ABSCHALTEN (falls je gesetzt).
	if ( defined( 'WI_HOST_TELEPROMPTER_ENABLED' ) && ! WI_HOST_TELEPROMPTER_ENABLED ) {
		return (bool) apply_filters( 'wi_host_teleprompter_enabled', false );
	}
	return (bool) apply_filters( 'wi_host_teleprompter_enabled', true );
}

/**
 * Shared preparation for the interactive prompter: builds the launch-kit teleprompter script +
 * optional animated slides, registers/enqueues the shared console assets and injects the
 * window.WI_PROMPTER data. Used by both the live console tab and the compact room strip.
 *
 * Returns null when the interactive webinar gate is off, otherwise the data array (which the
 * caller needs for the markup translations / initial script).
 *
 * @param object $webinar_data Webinar campaign object.
 * @return array|null
 */
function wi_interactive_prompter_prepare( $webinar_data ) {
	if ( ! function_exists( 'wi_host_teleprompter_enabled' ) || ! wi_host_teleprompter_enabled() ) {
		return null;
	}

	$wi_prompter_initial_script = '';
	$wi_prompter_slides         = array();
	$wi_prompter_kit            = function_exists( 'wi_launch_kit_get' ) ? wi_launch_kit_get( $webinar_data->id ) : null;
	// FORMAT-KOPPLUNG (Prüfer-Fund 2026-10-06): Der Block unten baut denselben Skript-String wie
	// WI_Capability_Kernel::prompter_script_from_kit() (tool_get_prompter/tool_generate_prompter).
	// Beide Stellen müssen zusammen geändert werden — sonst zeigen Prompter und Agent-Tools
	// unterschiedliche Texte. Heute liefern sie dasselbe Ergebnis.
	if ( is_array( $wi_prompter_kit ) && ! empty( $wi_prompter_kit['teleprompter'] ) ) {
		$wi_tele  = $wi_prompter_kit['teleprompter'];
		$wi_parts = array();
		if ( ! empty( $wi_tele['opening'] ) ) {
			$wi_parts[] = (string) $wi_tele['opening'];
		}
		if ( ! empty( $wi_tele['sections'] ) && is_array( $wi_tele['sections'] ) ) {
			foreach ( $wi_tele['sections'] as $wi_sec ) {
				if ( empty( $wi_sec['script'] ) ) {
					continue;
				}
				if ( ! empty( $wi_sec['minute'] ) ) {
					$wi_parts[] = "\n[" . $wi_sec['minute'] . '] ' . ( ! empty( $wi_sec['heading'] ) ? $wi_sec['heading'] : '' ) . "\n";
				}
				$wi_parts[] = (string) $wi_sec['script'];
			}
		}
		if ( $wi_parts ) {
			$wi_prompter_initial_script = implode( "\n\n", $wi_parts );
		}
	}
	// The generated slide visuals live at the kit's top level (`wi_launch_kit_parse()` stores
	// `$kit['slides']`). Reading them from `teleprompter.slides` found nothing, so every SLIDE
	// beat fell back to the generic card and the host never saw the AI-drawn slide.
	if ( is_array( $wi_prompter_kit ) && ! empty( $wi_prompter_kit['slides'] ) && is_array( $wi_prompter_kit['slides'] ) ) {
		foreach ( $wi_prompter_kit['slides'] as $wi_name => $wi_html ) {
			if ( is_string( $wi_html ) && '' !== trim( $wi_html ) ) {
				$wi_prompter_slides[ (string) $wi_name ] = (string) $wi_html;
			}
		}
	}

	if ( ! wp_style_is( 'wi-interactive-console', 'registered' ) ) {
		wp_register_style(
			'wi-interactive-console',
			WEBINARIGNITION_URL . 'assets/wi-interactive-console.css',
			array(),
			// Fingerprint statt statischer Version (Tobias 2026-10-06): die Datei wurde
			// mehrfach geaendert, der Browser hielt sie aber unter der unveraenderten
			// ?ver=<plugin-version> bis zu 1 Jahr im Cache. Mit dem mtime-Fingerprint
			// holt er nach jeder Aenderung neu.
			function_exists( 'wi_fingerprint_asset_version' )
				? wi_fingerprint_asset_version( 'assets/wi-interactive-console.css' )
				: ( defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1' )
		);
	}
	wp_enqueue_style( 'wi-interactive-console' );

	if ( ! wp_script_is( 'socket-io', 'registered' ) ) {
		wp_register_script( 'socket-io', WEBINARIGNITION_URL . 'assets/socket.io.min.js', array(), null, true );
	}
	$wi_interactive_console_deps = array( 'jquery', 'socket-io' );
	// S3 (Plan spracheingabe.md): das gemeinsame Modul entscheidet VOR dem Klick, ob die
	// Sprachausloeser hier gehen, und nennt sonst den Grund.
	if ( function_exists( 'wi_voice_input_enqueue' ) ) {
		$wi_interactive_console_deps[] = wi_voice_input_enqueue();
	}
	if ( ! wp_script_is( 'wi-interactive-console', 'registered' ) ) {
		wp_register_script(
			'wi-interactive-console',
			WEBINARIGNITION_URL . 'assets/wi-interactive-console.js',
			$wi_interactive_console_deps,
			function_exists( 'wi_fingerprint_asset_version' )
				? wi_fingerprint_asset_version( 'assets/wi-interactive-console.js' )
				: ( defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1' ),
			true
		);
	}
	wp_enqueue_script( 'wi-interactive-console' );

	$_wi_prompter_data = array(
		'webinar_id'           => (int) $webinar_data->id,
		'ajaxurl'              => admin_url( 'admin-ajax.php' ),
		'trigger_nonce'        => wp_create_nonce( 'webinarignition_interactive_trigger' ),
		'node_socket_base_url' => function_exists( 'wi_node_get_base_url' ) ? esc_url_raw( trailingslashit( wi_node_get_base_url() ) ) : '',
		'node_socket_token'    => function_exists( 'wi_node_get_socket_token' ) ? wi_node_get_socket_token() : '',
		'node_license_token'   => function_exists( 'wi_node_license_token_get' ) ? wi_node_license_token_get() : '',
		'site_key'             => function_exists( 'wi_node_get_site_key' ) ? wi_node_get_site_key() : '',
		'cta_updated_url'      => function_exists( 'wi_node_get_cta_updated_url' ) ? esc_url_raw( wi_node_get_cta_updated_url() ) : '',
		'wi_signal_url'        => function_exists( 'wi_node_get_wi_signal_url' ) ? esc_url_raw( wi_node_get_wi_signal_url() ) : '',
		'engagement_url'       => function_exists( 'wi_node_get_base_url' ) ? esc_url_raw( trailingslashit( wi_node_get_base_url() ) . 'v1/engagement' ) : '',
		'initial_script'       => $wi_prompter_initial_script,
		'slides'               => $wi_prompter_slides,
		'lang'                 => function_exists( 'determine_locale' ) ? esc_attr( determine_locale() ) : 'en-US',
		// Sprache des WEBINARS (nicht des Admins) — der Standard für die Spracherkennung
		// (Tobias 2026-10-07: ein deutsches Webinar wurde auf Englisch erkannt, weil "Automatisch"
		// auf die Admin-Sprache zurückfiel). 2-Buchstaben-Code, z. B. "de".
		'webinar_lang'         => esc_attr( strtolower( substr( (string) ( isset( $webinar_data->webinar_lang ) ? $webinar_data->webinar_lang : '' ), 0, 2 ) ) ),
		'beats_hint'           => esc_html__( 'Live dots show room interest per beat — a bigger, hotter dot means more participants hovered or clicked that slide. Low dots = talk through quickly; hot dots = go deeper. Arrow keys: ←/→ jump beats, ↑/↓ scroll the script.', 'webinar-ignition' ),
		'skip_hint'            => esc_html__( 'Sections with low engagement are dimmed automatically. Use the Skip button to leave them quickly.', 'webinar-ignition' ),
		'rate_output_url'      => esc_url_raw( rest_url( 'wi/v1/agent/rate-output' ) ),
		'rate_nonce'           => wp_create_nonce( 'wp_rest' ),
		'admin_presence_url'   => esc_url_raw( rest_url( 'wi/v1/admin-presence' ) ),
		// Erkennungs-Log (Tobias 2026-10-07): der Prompter schickt die wörtlich erkannten Sätze hierher,
		// damit wir echte Erkennungsdaten haben. Reines Protokollieren, keine Wirkung auf die Anzeige.
		'stt_log_url'          => esc_url_raw( rest_url( 'wi/v1/prompter-stt-log' ) ),
		'admin_presence_nonce' => wp_create_nonce( 'wp_rest' ),
		// Icon markup from the plugin's own SVG set — no emoji characters, so nothing here
		// is ever swapped for an image fetched from an external CDN.
		'icons'                => function_exists( 'wi_icon_js_map' ) ? wi_icon_js_map( array( 'mic', 'circle-pause' ) ) : array(),
		'translations'         => array(
			// S3 (Plan spracheingabe.md): Grund und Handgriff je Ursache, dieselbe Quelle wie im
			// Studio und im Mini-Agenten (inc/wi-voice-input.php).
			'voice_hints'    => function_exists( 'wi_voice_input_hint_strings' ) ? wi_voice_input_hint_strings() : array(),
			'load_kit'       => esc_html__( 'Load launch kit script', 'webinar-ignition' ),
			'fire_line'      => /* translators: Prompter toggle — a script line at which a trigger fires. Not a line of fire. */ esc_html__( 'Fire line', 'webinar-ignition' ),
			'word_mark'      => /* translators: Prompter toggle — paint the words the speech recognition already heard. */ esc_html__( 'Words', 'webinar-ignition' ),
			'fire'           => esc_html__( 'Trigger', 'webinar-ignition' ),
			'fire_again'     => esc_html__( 'Trigger again', 'webinar-ignition' ),
			'fired'          => esc_html__( 'Triggered', 'webinar-ignition' ),
			'live_feed'      => esc_html__( 'Live engagement', 'webinar-ignition' ),
			'no_beats'       => esc_html__( 'No trigger markers found in the script.', 'webinar-ignition' ),
			'script_label'   => esc_html__( 'Teleprompter script', 'webinar-ignition' ),
			'beats_label'    => esc_html__( 'Beats', 'webinar-ignition' ),
			'edit'           => esc_html__( 'Edit', 'webinar-ignition' ),
			'read'           => esc_html__( 'Read', 'webinar-ignition' ),
			'paste_hint'     => esc_html__( 'Paste the teleprompter script here. Marker lines like [TRIGGER:POLL "…"], [TRIGGER:SLIDE "…"] and [TRIGGER:SKIP "…"] become live beats. Slides fire an embedded, animated html to participants; SKIP marks a section to leave quickly.', 'webinar-ignition' ),
			'active_hint'    => esc_html__( 'The prompters of this room were listening — your triggers are being fired to the webinar in real time.', 'webinar-ignition' ),
			'stt_on'         => esc_html__( 'Sprachauslöser starten', 'webinar-ignition' ),
			'stt_off'        => esc_html__( 'Voice triggers are on. Say a slide name to fire it.', 'webinar-ignition' ),
			'stt_lang'       => esc_html__( 'Sprache', 'webinar-ignition' ),
			'stt_auto'       => esc_html__( 'Automatisch', 'webinar-ignition' ),
			'stt_de'         => esc_html__( 'Deutsch', 'webinar-ignition' ),
			'stt_en'         => esc_html__( 'English', 'webinar-ignition' ),
			'stt_starting'   => esc_html__( 'Mikrofon wird gestartet…', 'webinar-ignition' ),
			'stt_listening'  => esc_html__( 'Höre zu…', 'webinar-ignition' ),
			'stt_paused'     => esc_html__( 'Pause — warte auf Sprache…', 'webinar-ignition' ),
			// MIC BUTTON (Tobias 2026-11-07): the icon alone looked red and active while the mic
			// was off, so nobody could tell what the button does or which state it is in. The
			// button now carries this short label next to a state-dependent icon.
			'mic_off'        => esc_html__( 'Mic off', 'webinar-ignition' ),
			'mic_on'         => esc_html__( 'Mic on', 'webinar-ignition' ),
			'mic_starting'   => esc_html__( 'Starting...', 'webinar-ignition' ),
			'mic_blocked'    => esc_html__( 'Mic blocked', 'webinar-ignition' ),
			'browser_notice' => esc_html__( 'Firing slides by speaking their name needs the browser\'s speech service. This browser did not provide it here. Clicking the overlay, firing beats by hand and sending answers all work.', 'webinar-ignition' ),
			'skip_btn'       => esc_html__( 'Skip', 'webinar-ignition' ),
			'skipped'        => esc_html__( 'Skipped', 'webinar-ignition' ),
			'next'           => esc_html__( 'Next', 'webinar-ignition' ),
			'prev'           => esc_html__( 'Prev', 'webinar-ignition' ),
			'rating_me'      => esc_html__( 'Rate output', 'webinar-ignition' ),
			'rating_what'    => esc_html__( 'What was wrong? (e.g. too much text)', 'webinar-ignition' ),
			'rating_sent'    => esc_html__( 'Thanks — the next build will avoid that.', 'webinar-ignition' ),
		),
	);
	wp_add_inline_script(
		'wi-interactive-console',
		'(function(){
			var __wiPrompter = ' . wp_json_encode( $_wi_prompter_data ) . ';
			window.WI_PROMPTER = Object.assign( {}, window.WI_PROMPTER || {}, __wiPrompter );
		})();',
		'before'
	);

	return $_wi_prompter_data;
}

/**
 * REST: das Tracking-Log des Prompters (Tobias 2026-10-07, erweitert 2026-10-08).
 *
 * WARUM: Bis heute wurde die Spracherkennung ohne echte Daten gebaut. Zwei Dinge werden jetzt je
 * Kampagne in einem kleinen Ringpuffer festgehalten (jeweils max. 300 Einträge):
 *   1. "lines"  — was das Web Speech WÖRTLICH gehört hat (auch Zwischenergebnisse),
 *   2. "follow" — wie der Prompter darauf reagierte: Trefferlauf, Cursor vorher/nachher,
 *      Fortschritt, das getroffene Wort und die Zeile.
 * Nur so lässt sich nebeneinanderlegen, ob der Gastgeber falsch liest oder das Mitlaufen hängt
 * (Tobias 2026-10-08: "was ich sage UND wie dein Scrollen ist"). Reines Protokollieren, keine
 * Wirkung auf die Anzeige; nur Host/Admin.
 */
function wi_prompter_stt_log_register() {
	register_rest_route(
		'wi/v1',
		'/prompter-stt-log',
		array(
			'methods'             => 'POST',
			'permission_callback' => function () {
				return current_user_can( 'manage_options' );
			},
			'callback'            => function ( WP_REST_Request $req ) {
				$webinar_id = absint( $req->get_param( 'webinar_id' ) );
				$lines      = $req->get_param( 'lines' );
				$follow     = $req->get_param( 'follow' );
				$now        = current_time( 'mysql' );
				$stored     = 0;

				$key = 'wi_prompter_stt_log_' . ( $webinar_id > 0 ? $webinar_id : 'x' );

				// 1) Gehörtes (wörtliche Erkennung).
				if ( is_array( $lines ) && $lines ) {
					$clean = array();
					foreach ( $lines as $line ) {
						$line = trim( wp_strip_all_tags( (string) $line ) );
						if ( '' === $line ) {
							continue;
						}
						$clean[] = array( 't' => $now, 'text' => mb_substr( $line, 0, 300 ) );
					}
					if ( $clean ) {
						$store = get_option( $key );
						if ( ! is_array( $store ) ) {
							$store = array();
						}
						$store = array_merge( $store, $clean );
						if ( count( $store ) > 300 ) {
							$store = array_slice( $store, -300 );
						}
						update_option( $key, $store, false );
						$stored += count( $clean );
					}
				}

				// 2) Mitlaufen (wie der Prompter auf das Gehörte reagierte).
				if ( is_array( $follow ) && $follow ) {
					$fkey  = 'wi_prompter_follow_log_' . ( $webinar_id > 0 ? $webinar_id : 'x' );
					$fstore = get_option( $fkey );
					if ( ! is_array( $fstore ) ) {
						$fstore = array();
					}
					foreach ( $follow as $row ) {
						$raw = is_string( $row ) ? $row : wp_json_encode( $row );
						if ( '' === trim( (string) $raw ) ) {
							continue;
						}
						$fstore[] = array( 't' => $now, 'json' => mb_substr( (string) $raw, 0, 500 ) );
					}
					if ( count( $fstore ) > 300 ) {
						$fstore = array_slice( $fstore, -300 );
					}
					update_option( $fkey, $fstore, false );
					$stored += count( $follow );
				}

				return rest_ensure_response( array( 'ok' => true, 'stored' => $stored ) );
			},
		)
	);

	// Lesen (Tobias 2026-10-08): die gesammelten Spuren wieder ausgeben, damit man sie nebeneinander
	// legen kann — gehört vs. gescrollt. Nur Host/Admin.
	register_rest_route(
		'wi/v1',
		'/prompter-stt-log',
		array(
			'methods'             => 'GET',
			'permission_callback' => function () {
				return current_user_can( 'manage_options' );
			},
			'callback'            => function ( WP_REST_Request $req ) {
				$webinar_id = absint( $req->get_param( 'id' ) );
				$key        = 'wi_prompter_stt_log_' . ( $webinar_id > 0 ? $webinar_id : 'x' );
				$fkey       = 'wi_prompter_follow_log_' . ( $webinar_id > 0 ? $webinar_id : 'x' );
				$heard      = get_option( $key );
				$follow     = get_option( $fkey );
				if ( ! is_array( $heard ) ) {
					$heard = array();
				}
				$decoded = array();
				if ( is_array( $follow ) ) {
					foreach ( $follow as $row ) {
						$d = isset( $row['json'] ) ? json_decode( (string) $row['json'], true ) : null;
						$decoded[] = is_array( $d ) ? array_merge( array( 't' => isset( $row['t'] ) ? $row['t'] : '' ), $d ) : $row;
					}
				}
				return rest_ensure_response(
					array(
						'ok'     => true,
						'heard'  => $heard,
						'follow' => $decoded,
					)
				);
			},
		)
	);
}
add_action( 'rest_api_init', 'wi_prompter_stt_log_register' );

/**
 * Canonical Web Speech dictation-language list, shared by the KI-Agent dropdown
 * (wi_agent_mic_lang_choices()) and the interactive Prompter dropdown — so both surfaces
 * always offer the same set, straight from one source instead of drifting apart.
 *
 * @return array<string,string> 2-letter code => translated label
 */
function wi_mic_speech_lang_choices() {
	return array(
		'af' => __( 'Afrikaans', 'webinar-ignition' ),
		'ar' => __( 'Arabic', 'webinar-ignition' ),
		'bg' => __( 'Bulgarian', 'webinar-ignition' ),
		'ca' => __( 'Catalan', 'webinar-ignition' ),
		'cs' => __( 'Czech', 'webinar-ignition' ),
		'da' => __( 'Danish', 'webinar-ignition' ),
		'de' => __( 'German', 'webinar-ignition' ),
		'el' => __( 'Greek', 'webinar-ignition' ),
		'en' => __( 'English', 'webinar-ignition' ),
		'es' => __( 'Spanish', 'webinar-ignition' ),
		'fi' => __( 'Finnish', 'webinar-ignition' ),
		'fr' => __( 'French', 'webinar-ignition' ),
		'he' => __( 'Hebrew', 'webinar-ignition' ),
		'hi' => __( 'Hindi', 'webinar-ignition' ),
		'hr' => __( 'Croatian', 'webinar-ignition' ),
		'hu' => __( 'Hungarian', 'webinar-ignition' ),
		'id' => __( 'Indonesian', 'webinar-ignition' ),
		'it' => __( 'Italian', 'webinar-ignition' ),
		'ja' => __( 'Japanese', 'webinar-ignition' ),
		'ko' => __( 'Korean', 'webinar-ignition' ),
		'nb' => __( 'Norwegian', 'webinar-ignition' ),
		'nl' => __( 'Dutch', 'webinar-ignition' ),
		'pl' => __( 'Polish', 'webinar-ignition' ),
		'pt' => __( 'Portuguese', 'webinar-ignition' ),
		'ro' => /* translators: Language name (Romanian) in the list of supported languages. */ __( 'Romanian', 'webinar-ignition' ),
		'ru' => __( 'Russian', 'webinar-ignition' ),
		'sk' => __( 'Slovak', 'webinar-ignition' ),
		'sv' => __( 'Swedish', 'webinar-ignition' ),
		'th' => __( 'Thai', 'webinar-ignition' ),
		'tr' => __( 'Turkish', 'webinar-ignition' ),
		'uk' => __( 'Ukrainian', 'webinar-ignition' ),
		'ur' => __( 'Urdu', 'webinar-ignition' ),
		'vi' => __( 'Vietnamese', 'webinar-ignition' ),
		'zh' => __( 'Chinese', 'webinar-ignition' ),
	);
}

/**
 * Whether to POST a minimal tick after Q&A changes (no question text / lead ids).
 *
 * @return bool
 */
function wi_node_push_questions_enabled() {
	return 1 === (int) get_option( 'webinarignition_node_push_questions', 1 );
}

/**
 * Hash a lead email for relay targeting without sending the email through Node.
 *
 * @param string $email Lead email address.
 * @return string
 */
function wi_node_get_lead_hash( $email ) {
	$email = sanitize_email( strtolower( trim( (string) $email ) ) );
	if ( '' === $email ) {
		return '';
	}
	return hash( 'sha256', $email );
}

/**
 * Notify Node to nudge browsers to refetch Q&A via WordPress only (payload: webinar id + kind).
 *
 * @param int                  $webinar_id Webinar campaign id.
 * @param array<string,mixed> $extra      Optional non-PII scoping data.
 */
function wi_node_push_questions_signal( $webinar_id, $extra = array() ) {
	if ( ! wi_node_third_party_enabled() || ! wi_node_push_questions_enabled() ) {
		return;
	}
	$wid = absint( $webinar_id );
	if ( $wid < 1 ) {
		return;
	}

	$payload = array_merge(
		array(
			'kind'       => 'questions_refresh',
			'webinar_id' => (string) $wid,
			'site_key'   => wi_node_get_site_key(),
			'ts'         => time(),
		),
		is_array( $extra ) ? $extra : array()
	);
	$body = wp_json_encode( $payload );

	$request_args = array(
		'method'      => 'POST',
		'headers'     => wi_node_realtime_json_headers(),
		'body'        => $body,
		'timeout'     => 3,
		'blocking'    => false,
		'data_format' => 'body',
	);
	$response = wp_remote_post( wi_node_get_wi_signal_url(), $request_args );
	if ( is_wp_error( $response ) ) {
		wp_remote_post( wi_node_get_wi_signal_url(), $request_args );
	}
	wi_node_record_questions_outbound_tick();
}

/**
 * Notify Node that the live Q&A/chat tab visibility changed.
 *
 * Uses the existing /wi-signal questions_refresh socket event so browsers refetch/update
 * via WordPress and no chat text or lead identifiers are sent through Node.
 *
 * @param int  $webinar_id Webinar campaign id.
 * @param bool $visible    Whether the live Q&A tab should be visible.
 * @return true|\WP_Error
 */
function wi_node_push_live_qa_visibility_signal( $webinar_id, $visible, $front = false ) {
	if ( ! wi_node_third_party_enabled() || ! wi_node_push_questions_enabled() ) {
		return new WP_Error( 'wi_node_disabled', __( 'Node relay is disabled.', 'webinar-ignition' ) );
	}
	$wid = absint( $webinar_id );
	if ( $wid < 1 ) {
		return new WP_Error( 'wi_node_invalid_webinar', __( 'Invalid webinar id.', 'webinar-ignition' ) );
	}

	$response = wp_remote_post(
		wi_node_get_wi_signal_url(),
		array(
			'method'      => 'POST',
			'headers'     => wi_node_realtime_json_headers(),
			'body'        => wp_json_encode(
				array(
					'kind'            => 'questions_refresh',
					'webinar_id'      => (string) $wid,
					'site_key'        => wi_node_get_site_key(),
					'live_qa_visible' => (bool) $visible,
					'live_qa_front'   => (bool) $front,
					'ts'              => time(),
				)
			),
			'timeout'     => 5,
			'blocking'    => true,
			'data_format' => 'body',
		)
	);

	if ( is_wp_error( $response ) ) {
		return $response;
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	if ( $code < 200 || $code >= 300 ) {
		return new WP_Error(
			'wi_node_http_error',
			sprintf(
				/* translators: %d: HTTP response code. */
				__( 'Node relay returned HTTP %d.', 'webinar-ignition' ),
				$code
			)
		);
	}

	wi_node_record_questions_outbound_tick();
	wi_node_push_live_qa_visibility_cta_compat_signal( $wid, $visible, $front );
	return true;
}

/**
 * Compatibility path: the current Fly relay reliably broadcasts /cta-updated.
 * Send the same visibility hint there so live-room tabs update without reload.
 *
 * @param int  $webinar_id Webinar campaign id.
 * @param bool $visible    Whether the live Q&A tab should be visible.
 */
function wi_node_push_live_qa_visibility_cta_compat_signal( $webinar_id, $visible, $front = false ) {
	$wid = absint( $webinar_id );
	if ( $wid < 1 ) {
		return;
	}

	wp_remote_post(
		wi_node_get_cta_updated_url(),
		array(
			'method'      => 'POST',
			'headers'     => wi_node_realtime_json_headers(),
			'body'        => wp_json_encode(
				wi_node_cta_broadcast_body(
					$wid,
					array(
						'kind'            => 'questions_refresh',
						'live_qa_visible' => (bool) $visible,
						'live_qa_front'   => (bool) $front,
					)
				)
			),
			'timeout'     => 3,
			'blocking'    => false,
			'data_format' => 'body',
		)
	);
}

/**
 * Broadcast master-switch changes through the same reliable CTA socket channel.
 *
 * @param int    $webinar_id Webinar campaign id.
 * @param string $status     countdown|live|replay|closed.
 */
function wi_node_push_master_switch_signal( $webinar_id, $status ) {
	if ( ! wi_node_third_party_enabled() ) {
		return;
	}
	$wid = absint( $webinar_id );
	$status = sanitize_key( (string) $status );
	if ( $wid < 1 || ! in_array( $status, array( 'countdown', 'live', 'replay', 'closed' ), true ) ) {
		return;
	}

	wp_remote_post(
		wi_node_get_cta_updated_url(),
		array(
			'method'      => 'POST',
			'headers'     => wi_node_realtime_json_headers(),
			'body'        => wp_json_encode(
				wi_node_cta_broadcast_body(
					$wid,
					array(
						'action'                => 'webinar_status_updated',
						'kind'                  => 'webinar_status_updated',
						'webinar_switch_status' => $status,
					)
				)
			),
			'timeout'     => 3,
			'blocking'    => false,
			'data_format' => 'body',
		)
	);
	wi_node_record_cta_outbound_tick();
}

/**
 * Record last time this site POSTed a Q&A tick to Node (for admin HUD).
 */
function wi_node_record_questions_outbound_tick() {
	update_option( 'webinarignition_node_last_questions_outbound_ts', time(), false );
}

/**
 * Record last time this site POSTed a CTA notify to Node (for admin HUD).
 */
function wi_node_record_cta_outbound_tick() {
	update_option( 'webinarignition_node_last_cta_outbound_ts', time(), false );
}

/**
 * wp_remote_post for Node JSON calls — records CTA outbound tick (attempt, not response body).
 *
 * @param string               $url  Full URL.
 * @param array<string,mixed> $args Request args.
 * @return array|\WP_Error
 */
function wi_node_wp_remote_post_json_logged( $url, $args ) {
	wi_node_record_cta_outbound_tick();
	return wp_remote_post( $url, $args );
}

/**
 * Datetime in current user's timezone preference (fallback: site timezone).
 *
 * @param int $ts Unix timestamp (GMT).
 * @return string
 */
function wi_node_format_ts_for_current_user( $ts ) {
	$ts = (int) $ts;
	if ( $ts < 1 ) {
		return '';
	}
	$tz_string = get_user_meta( get_current_user_id(), 'timezone_string', true );
	if ( ! is_string( $tz_string ) || '' === $tz_string ) {
		$tz_string = wp_timezone_string();
	}
	if ( ! is_string( $tz_string ) || '' === $tz_string ) {
		$tz_string = 'UTC';
	}
	try {
		$tz = new DateTimeZone( $tz_string );
	} catch ( Exception $e ) {
		$tz = new DateTimeZone( 'UTC' );
	}
	$fmt = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

	return wp_date( $fmt, $ts, $tz );
}


/**
 * Public health URL for the Node realtime relay.
 *
 * @return string
 */
function wi_node_get_health_url() {
	return wi_node_get_base_url() . '/health';
}

/**
 * GET Node /health with one retry on slow DNS (common on some VPS hosts).
 *
 * @param int $timeout Request timeout in seconds.
 * @return array|\WP_Error
 */
function wi_node_remote_health_get( $timeout = 5 ) {
	$timeout = max( 1, (int) $timeout );
	$args    = array(
		'timeout'     => $timeout,
		'redirection' => 1,
		'headers'     => array_merge(
			array( 'Accept' => 'application/json' ),
			wi_node_get_api_key() ? array( 'X-WI-API-Key' => wi_node_get_api_key() ) : array()
		),
	);
	$url      = wi_node_get_health_url();
	$response = wp_remote_get( $url, $args );
	if ( is_wp_error( $response ) ) {
		$msg = strtolower( $response->get_error_message() );
		if ( false !== strpos( $msg, 'resolve' ) || false !== strpos( $msg, 'curl error 28' ) ) {
			$args['timeout'] = max( 8, $timeout + 3 );
			$response        = wp_remote_get( $url, $args );
		}
	}
	return $response;
}

/**
 * Cached server-side Node health check.
 *
 * WordPress checks Node once per short TTL and passes the result to browsers. Browsers should
 * not ask WordPress repeatedly whether Node is alive; they simply use the localized decision
 * and fall back to WordPress polling if their socket cannot connect.
 *
 * @param bool $force Whether to bypass the transient cache.
 * @return array<string,mixed>
 */
function wi_node_get_cached_health_status( $force = false ) {
	$enabled = wi_node_third_party_enabled();
	$base    = wi_node_get_base_url();
	$ttl     = (int) apply_filters( 'wi_node_health_cache_ttl', 45 );
	$key     = 'wi_node_health_status_v1';

	if ( ! $enabled ) {
		return array(
			'enabled'    => false,
			'available'  => false,
			'cached'     => false,
			'checked_at' => 0,
			'http_code'  => 0,
			'ttl'        => $ttl,
			'base_url'   => esc_url_raw( $base ),
			'message'    => __( 'Realtime relay is disabled.', 'webinar-ignition' ),
		);
	}

	if ( ! $force ) {
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			$cached['cached'] = true;
			return $cached;
		}

		// A page a participant sees never waits on rt. When the 45 s answer is cold, the page
		// reports "not confirmed" and the browser takes its safe path: it fetches the CTAs from
		// WordPress at once and still opens the socket, which either connects or falls back.
		// "Confirmed" would make the browser wait 12 to 24 s for the socket before the first CTA
		// fetch (assets/webinarignition-cta-live-frontend-a312.js, startup-node-deferred), and a
		// participant must never wait for a guess. Measured 2026-11-02 on the OpenLiteSpeed VPS:
		// cold cache plus slow DNS meant a 3 s attempt plus the 8 s retry below, 11 s before the
		// first byte of a page. wp-admin, AJAX, REST and cron still measure for real and fill the
		// transient for everyone.
		if ( ! is_admin() && ! wp_doing_cron() && ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return array(
				'enabled'    => true,
				'available'  => false,
				'cached'     => false,
				'assumed'    => true,
				'checked_at' => 0,
				'http_code'  => 0,
				'ttl'        => $ttl,
				'base_url'   => esc_url_raw( $base ),
				'message'    => __( 'Not measured on this page. The browser takes the safe path.', 'webinar-ignition' ),
			);
		}
	}

	$status = array(
		'enabled'    => true,
		'available'  => false,
		'cached'     => false,
		'checked_at' => time(),
		'http_code'  => 0,
		'ttl'        => $ttl,
		'base_url'   => esc_url_raw( $base ),
		'message'    => __( 'Realtime relay did not answer yet.', 'webinar-ignition' ),
	);

	$response = wi_node_remote_health_get( 3 );

	if ( is_wp_error( $response ) ) {
		$status['message'] = $response->get_error_message();
		set_transient( $key, $status, max( 10, $ttl ) );
		return $status;
	}

	$code                = (int) wp_remote_retrieve_response_code( $response );
	$status['http_code'] = $code;
	$status['available'] = ( $code >= 200 && $code < 300 );
	$status['message']   = $status['available']
		? __( 'Realtime relay is reachable from WordPress.', 'webinar-ignition' )
		: sprintf(
			/* translators: %d: HTTP status code. */
			__( 'Realtime relay returned HTTP %d.', 'webinar-ignition' ),
			$code
		);

	set_transient( $key, $status, max( 10, $ttl ) );
	return $status;
}

/**
 * Capacity guidance for admins. Keep this conservative and tied to measured WI relay behavior.
 *
 * @return array<string,mixed>
 */

/**
 * Compute a safe WP fallback polling interval in milliseconds.
 *
 * Based on measured staging capacity (~5 rps via admin-ajax), this ensures
 * the fallback poll frequency stays within server limits even at high participant counts.
 * Node-first browsers should rarely hit this; it is the safety net.
 *
 * @param int $expected_participants 0 = use wp_options fallback (default 100).
 * @return int Interval in milliseconds (minimum 15000, capped at 300000 / 5 min).
 */
function wi_get_safe_polling_interval_ms( $expected_participants = 0 ) {
	$max_rps = (float) apply_filters( 'wi_server_max_rps', 5.0 );
	if ( $max_rps < 0.5 ) {
		$max_rps = 0.5;
	}

	$participants = absint( $expected_participants );
	if ( $participants < 1 ) {
		$participants = 100;
	}

	$interval_sec = ceil( $participants / $max_rps );
	$interval_ms  = (int) max( 15000, min( $interval_sec * 1000, 300000 ) );

	return (int) apply_filters( 'wi_safe_polling_interval_ms', $interval_ms, $participants, $max_rps );
}

function wi_node_get_capacity_guidance() {
	$health = wi_node_get_cached_health_status();
	if ( empty( $health['enabled'] ) ) {
		$tier    = __( 'WordPress polling mode', 'webinar-ignition' );
		$summary = __( 'Recommended for small rooms only. Turn on the realtime relay before large live webinars.', 'webinar-ignition' );
	} elseif ( empty( $health['available'] ) ) {
		$tier    = __( 'Relay configured, currently not reachable', 'webinar-ignition' );
		$summary = __( 'Participants will fall back to WordPress polling. Fix the relay before high-attendance webinars.', 'webinar-ignition' );
	} else {
		$tier    = __( 'Node-first live room', 'webinar-ignition' );
		$summary = __( 'Good for high-attendance rooms when browsers stay on the Node socket and WordPress polling is fallback only.', 'webinar-ignition' );
	}

	return array(
		'tier'              => $tier,
		'summary'           => $summary,
		'node_health'       => $health,
		'measured_node'     => __( 'Relay validation: 1,400 socket clients across 2 Fly machines with Redis delivered 1,400/1,400 test ticks.', 'webinar-ignition' ),
		'wordpress_warning' => __( 'WordPress admin-ajax polling every 4 seconds remains the limiting path. Use Node-first mode for 600+ rooms.', 'webinar-ignition' ),
	);
}

/**
 * Payload for live-room admin relay tooltip (manage_options only).
 *
 * @return array<string,mixed>|null
 */
function wi_node_get_relay_tip_for_js() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return null;
	}
	// Host-only tooltip: its strings read in the WP user locale, not the campaign language (§35).
	$wi_relay_tip_locale_restore = function_exists( 'wi_room_host_locale_enter' ) ? wi_room_host_locale_enter() : null;
	$tz_string = get_user_meta( get_current_user_id(), 'timezone_string', true );
	if ( ! is_string( $tz_string ) || '' === $tz_string ) {
		$tz_string = wp_timezone_string();
	}
	if ( ! is_string( $tz_string ) || '' === $tz_string ) {
		$tz_string = 'UTC';
	}
	$q_ts = (int) get_option( 'webinarignition_node_last_questions_outbound_ts', 0 );
	$c_ts = (int) get_option( 'webinarignition_node_last_cta_outbound_ts', 0 );

	$wi_relay_tip = array(
		'tz_label'                => $tz_string,
		'last_questions_outbound' => wi_node_format_ts_for_current_user( $q_ts ),
		'last_cta_outbound'       => wi_node_format_ts_for_current_user( $c_ts ),
		'node_health'             => wi_node_get_cached_health_status(),
		'capacity_guidance'       => wi_node_get_capacity_guidance(),
		'strings'                 => array(
			'tip_title'        => __( 'Realtime relay (Node)', 'webinar-ignition' ),
			'relay_path_label' => __( 'Site → Node push', 'webinar-ignition' ),
			'relay_path_node_socket' => __( 'Active (socket + HTTP tick to Node)', 'webinar-ignition' ),
			'relay_path_node_poll'   => __( 'Active (HTTP tick to Node; socket not connected)', 'webinar-ignition' ),
			'relay_path_off'         => __( 'Off (no HTTP tick to Node)', 'webinar-ignition' ),
			'connection'       => __( 'Browser connection', 'webinar-ignition' ),
			'last_wp_questions' => __( 'Last Q&A tick sent to Node (this site)', 'webinar-ignition' ),
			'last_wp_cta'      => __( 'Last CTA notify sent to Node (this site)', 'webinar-ignition' ),
			'last_inbound'     => __( 'Last push received in this tab', 'webinar-ignition' ),
			'relay_off'        => __( 'Third-party relay disabled — WordPress polling only.', 'webinar-ignition' ),
			'none'             => __( '—', 'webinar-ignition' ),
			'state_socket'     => __( 'Socket active', 'webinar-ignition' ),
			'state_polling'    => __( 'Polling (no socket)', 'webinar-ignition' ),
			'state_disconnected' => __( 'Disconnected', 'webinar-ignition' ),
			'state_connecting' => __( 'Connecting…', 'webinar-ignition' ),
			'state_reconnecting' => __( 'Reconnecting…', 'webinar-ignition' ),
			'state_failed'     => __( 'Connection failed', 'webinar-ignition' ),
			'state_other'      => __( 'Idle', 'webinar-ignition' ),
			'btn_aria'         => __( 'Relay status', 'webinar-ignition' ),
			'relay_state_ok'   => __( 'Node relay active', 'webinar-ignition' ),
			'relay_state_bad'  => __( 'Node relay problem', 'webinar-ignition' ),
			'relay_down_clear' => __( 'Node server unavailable — answers will take longer', 'webinar-ignition' ),
		),
	);
	if ( is_callable( $wi_relay_tip_locale_restore ) ) {
		call_user_func( $wi_relay_tip_locale_restore );
	}
	return $wi_relay_tip;
}

/**
 * Pass persisted live Q&A visibility to the browser so hard-refreshes do not
 * revert 100ms webinar rooms to the default hidden state.
 *
 * @param array<string,mixed> $data Localized frontend data.
 * @return array<string,mixed>
 */
function wi_node_add_live_qa_visibility_to_js( $data ) {
	if ( ! is_array( $data ) ) {
		return $data;
	}

	$webinar_id = 0;
	if ( ! empty( $data['webinar'] ) && is_array( $data['webinar'] ) && ! empty( $data['webinar']['id'] ) ) {
		$webinar_id = absint( $data['webinar']['id'] );
	} elseif ( ! empty( $data['webinar'] ) && is_object( $data['webinar'] ) && ! empty( $data['webinar']->id ) ) {
		$webinar_id = absint( $data['webinar']->id );
	} elseif ( ! empty( $data['webinar_record']['ID'] ) ) {
		$webinar_id = absint( $data['webinar_record']['ID'] );
	}

	if ( $webinar_id < 1 ) {
		return $data;
	}

	$stored = get_option( 'webinarignition_live_qa_visible_' . $webinar_id, null );
	if ( null === $stored ) {
		$data['wi_live_qa_visibility_set'] = '0';
		return $data;
	}

	$data['wi_live_qa_visibility_set'] = '1';
	$data['wi_live_qa_visible']        = ( 1 === (int) $stored ) ? '1' : '0';

	return $data;
}
add_filter( 'webinarignition_frontend_localizeable_scripts', 'wi_node_add_live_qa_visibility_to_js', 20 );

/**
 * @param array $data Question payload from webinarignition_question_asked.
 */
function wi_node_push_questions_refresh_on_question( $data ) {
	if ( empty( $data['app_id'] ) ) {
		return;
	}
	// Webinar-wide refresh: live console + all room clients. Private Q&A filtering stays client-side (lead_hash on answers).
	wi_node_push_questions_signal( (int) $data['app_id'], array() );
}
add_action( 'webinarignition_question_asked', 'wi_node_push_questions_refresh_on_question', 5 );

/**
 * AJAX: fresh relay timestamps for live-room admin tooltip (manage_options).
 */
function wi_node_ajax_relay_status_callback() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
	}
	if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'webinarignition_ajax_nonce' ) ) {
		wp_send_json_error( array( 'message' => 'Invalid security token' ), 403 );
	}
	$tip = function_exists( 'wi_node_get_relay_tip_for_js' ) ? wi_node_get_relay_tip_for_js() : null;
	wp_send_json_success(
		array(
			'tip' => $tip,
		)
	);
}
add_action( 'wp_ajax_webinarignition_wi_node_relay_status', 'wi_node_ajax_relay_status_callback' );

/**
 * AJAX: admin toggles in-room Q&A/chat visibility and broadcasts the same impulse via Node.
 */
function wi_node_ajax_live_qa_visibility_callback() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
	}
	if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'webinarignition_ajax_nonce' ) ) {
		wp_send_json_error( array( 'message' => 'Invalid security token' ), 403 );
	}

	$webinar_id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
	if ( $webinar_id < 1 ) {
		wp_send_json_error( array( 'message' => 'Invalid webinar id' ), 400 );
	}

	$visible = isset( $_POST['visible'] ) && '1' === (string) wp_unslash( $_POST['visible'] );
	$front   = isset( $_POST['front'] ) && '1' === (string) wp_unslash( $_POST['front'] );
	update_option( 'webinarignition_live_qa_visible_' . $webinar_id, $visible ? 1 : 0, false );

	$result = wi_node_push_live_qa_visibility_signal( $webinar_id, $visible, $front );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error(
			array(
				'message' => $result->get_error_message(),
			),
			502
		);
	}

	wp_send_json_success(
		array(
			'message'         => 'Live Q&A visibility updated via Node',
			'live_qa_visible' => $visible,
			'live_qa_front'   => $front,
			'tip'             => wi_node_get_relay_tip_for_js(),
		)
	);
}
add_action( 'wp_ajax_webinarignition_live_qa_visibility', 'wi_node_ajax_live_qa_visibility_callback' );

/**
 * Broadcast language-switch visibility changes through the reliable CTA socket channel.
 *
 * @param int  $webinar_id Webinar campaign id.
 * @param bool $visible    Whether the language switch should be visible.
 */
function wi_node_push_100ms_language_switch_signal( $webinar_id, $visible ) {
	$wid = absint( $webinar_id );
	if ( $wid < 1 ) {
		return;
	}

	wi_node_push_questions_signal(
		$wid,
		array(
			'wi_100ms_language_switch_visible' => (bool) $visible,
		)
	);

	wp_remote_post(
		wi_node_get_cta_updated_url(),
		array(
			'method'      => 'POST',
			'headers'     => wi_node_realtime_json_headers(),
			'body'        => wp_json_encode(
				wi_node_cta_broadcast_body(
					$wid,
					array(
						'kind'                             => 'questions_refresh',
						'wi_100ms_language_switch_visible' => (bool) $visible,
					)
				)
			),
			'timeout'     => 3,
			'blocking'    => false,
			'data_format' => 'body',
		)
	);
}

/**
 * AJAX: admin toggles 100ms language-switch visibility and resets participants to default when off.
 */
function wi_node_ajax_100ms_language_switch_callback() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
	}
	if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'webinarignition_ajax_nonce' ) ) {
		wp_send_json_error( array( 'message' => 'Invalid security token' ), 403 );
	}
	$webinar_id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
	if ( $webinar_id < 1 ) {
		wp_send_json_error( array( 'message' => 'Invalid webinar id' ), 400 );
	}
	$visible = isset( $_POST['visible'] ) && '1' === (string) wp_unslash( $_POST['visible'] );
	update_option( 'webinarignition_100ms_language_switch_visible_' . $webinar_id, $visible ? 1 : 0, false );
	wi_node_push_100ms_language_switch_signal( $webinar_id, $visible );
	wp_send_json_success(
		array(
			'message'                          => '100ms language switch updated',
			'wi_100ms_language_switch_visible' => $visible,
			'tip'                              => wi_node_get_relay_tip_for_js(),
		)
	);
}
add_action( 'wp_ajax_webinarignition_100ms_language_switch', 'wi_node_ajax_100ms_language_switch_callback' );

/**
 * AJAX: host fires an interactive trigger (CTA/poll/thumbs/slide) from the prompter console.
 * Rich payloads are forwarded to the Node relay with the API key so they can only ever
 * originate from the authenticated WP server — never directly from a browser.
 */
function wi_node_ajax_interactive_trigger_forward_callback() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'edit_published_pages' ) ) {
		wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
	}
	if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'webinarignition_interactive_trigger' ) ) {
		wp_send_json_error( array( 'message' => 'Invalid security token' ), 403 );
	}

	$webinar_id = isset( $_POST['webinar_id'] ) ? absint( wp_unslash( $_POST['webinar_id'] ) ) : 0;
	if ( $webinar_id < 1 ) {
		wp_send_json_error( array( 'message' => 'Invalid webinar id' ), 400 );
	}
	$segment = isset( $_POST['segment'] ) ? sanitize_text_field( wp_unslash( $_POST['segment'] ) ) : '';
	$id      = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : 'wi-interactive-' . $segment . '-' . time();

	$trigger_raw = isset( $_POST['trigger'] ) ? (string) wp_unslash( $_POST['trigger'] ) : '';
	$trigger     = json_decode( $trigger_raw, true );
	if ( ! is_array( $trigger ) || empty( $trigger['type'] ) ) {
		wp_send_json_error( array( 'message' => 'Invalid trigger' ), 400 );
	}
	$sanitized_trigger = array( 'type' => sanitize_key( (string) $trigger['type'] ) );
	foreach ( array( 'label', 'url', 'question', 'name' ) as $wi_field ) {
		if ( isset( $trigger[ $wi_field ] ) && is_string( $trigger[ $wi_field ] ) ) {
			$sanitized_trigger[ $wi_field ] = sanitize_text_field( $trigger[ $wi_field ] );
		}
	}
	// slide_html is host-authored launch-kit content; pass through raw.
	if ( isset( $trigger['slide_html'] ) && is_string( $trigger['slide_html'] ) ) {
		$sanitized_trigger['slide_html'] = $trigger['slide_html'];
	}

	$payload = array(
		'webinar_id' => (string) $webinar_id,
		'id'         => $id,
		'type'       => 'wi_interactive',
		'segment'    => $segment,
		'trigger'    => $sanitized_trigger,
	);

	wp_remote_post(
		wi_node_get_cta_updated_url(),
		array(
			'method'      => 'POST',
			'headers'     => wi_node_realtime_json_headers(),
			'body'        => wp_json_encode( $payload ),
			'timeout'     => 3,
			'blocking'    => false,
			'data_format' => 'body',
		)
	);

	wp_send_json_success();
}
add_action( 'wp_ajax_webinarignition_interactive_trigger_forward', 'wi_node_ajax_interactive_trigger_forward_callback' );

/**
 * Lightweight AJAX endpoint: return only the global hash for a webinar.
 * Used as WP fallback when Node relay is unreachable.
 * No nonce required (public, read-only, no PII).
 * Cached via Transient (5 min TTL, invalidated on admin actions).
 */
function wi_ajax_poll_hash_callback() {
	$webinar_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
	if ( ! $webinar_id ) {
		$webinar_id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	}
	if ( $webinar_id < 1 ) {
		wp_send_json_error( array( 'message' => 'Missing webinar id' ), 400 );
	}

	$transient_key = 'wi_global_hash_' . $webinar_id;
	$hash = get_transient( $transient_key );
	if ( false === $hash ) {
		$hash = wi_compute_global_hash( $webinar_id );
		set_transient( $transient_key, $hash, 5 * MINUTE_IN_SECONDS );
	}

	wp_send_json( array( 'hash' => $hash ) );
}
add_action( 'wp_ajax_wi_poll_hash', 'wi_ajax_poll_hash_callback' );
add_action( 'wp_ajax_nopriv_wi_poll_hash', 'wi_ajax_poll_hash_callback' );

/**
 * Invalidate the global hash transient when admin changes something.
 * Call this after any admin action that changes CTA/switch/QA/language state.
 *
 * @param int $webinar_id
 */

/**
 * Bust per-lead CTA poll transients (wi_cta_resp_{id}_*) after toggle/save.
 *
 * @param int $webinar_id Campaign id.
 */
function wi_invalidate_cta_poll_response_cache( $webinar_id ) {
	global $wpdb;
	$wid = absint( $webinar_id );
	if ( $wid < 1 ) {
		return;
	}
	$like_transient = $wpdb->esc_like( '_transient_wi_cta_resp_' . $wid . '_' ) . '%';
	$like_timeout   = $wpdb->esc_like( '_transient_timeout_wi_cta_resp_' . $wid . '_' ) . '%';
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$like_transient,
			$like_timeout
		)
	);
	$like_shared = $wpdb->esc_like( '_transient_wi_cta_shared_' . $wid . '_' ) . '%';
	$like_shared_timeout = $wpdb->esc_like( '_transient_timeout_wi_cta_shared_' . $wid . '_' ) . '%';
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$like_shared,
			$like_shared_timeout
		)
	);
}

/**
 * @param int $webinar_id Campaign id.
 * @return int
 */
function wi_get_cta_toggle_revision( $webinar_id ) {
	return (int) get_option( 'webinarignition_cta_toggle_revision_' . absint( $webinar_id ), 0 );
}

function wi_invalidate_global_hash_cache( $webinar_id ) {
	$wid = absint( $webinar_id );
	delete_transient( 'wi_global_hash_' . $wid );
	if ( function_exists( 'wi_invalidate_cta_poll_response_cache' ) ) {
		wi_invalidate_cta_poll_response_cache( $wid );
	} else {
		delete_transient( 'wi_cta_resp_' . $wid );
	}
}

/**
 * Auto-invalidate the global hash transient whenever any webinar campaign option is updated.
 * Covers all admin actions in callback.php without touching individual call sites.
 */
function wi_auto_invalidate_hash_on_option_update( $option, $old, $new ) {
	if ( 0 === strpos( $option, 'webinarignition_campaign_' ) ) {
		$webinar_id = absint( str_replace( 'webinarignition_campaign_', '', $option ) );
		if ( $webinar_id > 0 ) {
			wi_invalidate_global_hash_cache( $webinar_id );
		}
	}
	if ( 0 === strpos( $option, 'webinarignition_live_qa_visible_' )
		|| 0 === strpos( $option, 'webinarignition_100ms_language_switch_visible_' ) ) {
		$parts = explode( '_', $option );
		$webinar_id = absint( end( $parts ) );
		if ( $webinar_id > 0 ) {
			wi_invalidate_global_hash_cache( $webinar_id );
		}
	}
}
add_action( 'updated_option', 'wi_auto_invalidate_hash_on_option_update', 10, 3 );

/**
 * REST endpoint: receive batched watch-time heartbeats from Node relay.
 * POST /wp-json/wi/v1/watch-heartbeat-batch
 * Body: { heartbeats: [ { webinar_id, lead_id, seconds }, ... ] }
 * Protected by shared secret (X-WI-Secret header).
 */
function wi_rest_register_heartbeat_batch() {
	register_rest_route( 'wi/v1', '/watch-heartbeat-batch', array(
		'methods'             => 'POST',
		'callback'            => 'wi_rest_heartbeat_batch_callback',
		'permission_callback' => 'wi_rest_verify_node_secret',
	) );
}
add_action( 'rest_api_init', 'wi_rest_register_heartbeat_batch' );

function wi_rest_verify_node_secret( $request ) {
	$expected = defined( 'WI_NODE_HEARTBEAT_SECRET' ) ? WI_NODE_HEARTBEAT_SECRET : '';
	if ( '' === $expected ) {
		return false;
	}
	$header = $request->get_header( 'X-WI-Secret' );
	return is_string( $header ) && hash_equals( $expected, $header );
}

function wi_rest_heartbeat_batch_callback( $request ) {
	$heartbeats = $request->get_param( 'heartbeats' );
	if ( ! is_array( $heartbeats ) || empty( $heartbeats ) ) {
		return new WP_REST_Response( array( 'ok' => false, 'error' => 'empty batch' ), 400 );
	}

	global $wpdb;
	$table = $wpdb->prefix . 'wi_watch_time';
	$updated = 0;

	foreach ( $heartbeats as $hb ) {
		$hb = (array) $hb;
		$wid     = absint( isset( $hb['webinar_id'] ) ? $hb['webinar_id'] : 0 );
		$lead_id = sanitize_text_field( isset( $hb['lead_id'] ) ? $hb['lead_id'] : '' );
		$seconds = absint( isset( $hb['seconds'] ) ? $hb['seconds'] : 0 );
		if ( $wid < 1 || '' === $lead_id || $seconds < 1 ) {
			continue;
		}

		$wpdb->query( $wpdb->prepare(
			"INSERT INTO {$table} (webinar_id, lead_id, seconds_watched, updated_at)
			 VALUES (%d, %s, %d, NOW())
			 ON DUPLICATE KEY UPDATE seconds_watched = seconds_watched + %d, updated_at = NOW()",
			$wid, $lead_id, $seconds, $seconds
		) );
		$updated++;
	}

	return new WP_REST_Response( array( 'ok' => true, 'updated' => $updated ), 200 );
}


/**
 * Live attendees in DB presence table (polling track_presence), last 60s.
 *
 * @param int $webinar_id Campaign id.
 * @return int Distinct lead rows.
 */
function wi_get_webinar_users_online_count( $webinar_id ) {
	global $wpdb;
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id < 1 ) {
		return 0;
	}
	$table_db_name = $wpdb->prefix . 'webinarignition_users_online';
	$cutoff        = gmdate( 'Y-m-d H:i:s', time() - 60 );
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM `{$table_db_name}` WHERE dt < %s",
			$cutoff
		)
	);
	// 11111 is the host-preview sentinel lead (wi_store_host_preview_lead_for_poll() and the
	// `?lid=11111` preview URL). It is the host LOOKING at the room, not an attendee, so it must not
	// inflate the count — a host alone in his own preview reads 0 here. The same exclusion already
	// exists in inc/callback.php (the "is anyone really there" check) and now also holds for the
	// console counter, which reads this function.
	$count = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(DISTINCT lead_id) FROM `{$table_db_name}` WHERE app_id = %d AND lead_id IS NOT NULL AND lead_id != 0 AND lead_id != '0' AND lead_id != 11111",
			$webinar_id
		)
	);
	return max( 0, (int) $count );
}

/**
 * REST endpoint: proxy presence count from Node relay.
 * GET /wp-json/wi/v1/presence?webinar_id=X
 * Falls back to DB count if Node is unreachable.
 */
function wi_rest_register_presence() {
	register_rest_route( 'wi/v1', '/presence', array(
		'methods'             => 'GET',
		'callback'            => 'wi_rest_presence_callback',
		'permission_callback' => '__return_true',
	) );
}
add_action( 'rest_api_init', 'wi_rest_register_presence' );

function wi_rest_presence_callback( $request ) {
	$wid = absint( $request->get_param( 'webinar_id' ) );
	if ( $wid < 1 ) {
		return new WP_REST_Response( array( 'count' => 0, 'error' => 'webinar_id required' ), 400 );
	}

	$site_key = wi_node_get_site_key();
	$transient_key = 'wi_presence_' . $site_key . '_' . $wid;
	$cached = get_transient( $transient_key );
	if ( is_array( $cached ) ) {
		$cached_count   = isset( $cached['count'] ) ? (int) $cached['count'] : 0;
		$cached_viewers = isset( $cached['viewers'] ) ? (int) $cached['viewers'] : $cached_count;
		return new WP_REST_Response( array(
			'count'      => $cached_count,
			'viewers'    => $cached_viewers,
			'source'     => 'cache',
			'webinar_id' => $wid,
		), 200 );
	}

	$node_url = wi_node_get_base_url() . '/presence?webinar_id=' . $wid . '&site_key=' . rawurlencode( $site_key );
	$response = wp_remote_get(
		$node_url,
		array(
			'timeout' => 3,
			'headers' => wi_node_realtime_json_headers(),
		)
	);

	if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		$count   = isset( $body['count'] ) ? absint( $body['count'] ) : 0;
		$viewers = isset( $body['viewers'] ) ? absint( $body['viewers'] ) : $count;
		set_transient( $transient_key, array( 'count' => (int) $count, 'viewers' => (int) $viewers ), 15 );
		$payload = array(
			'count'      => $count,
			'source'     => 'node',
			'webinar_id' => $wid,
		);
		if ( isset( $body['viewers'] ) ) {
			$payload['viewers'] = absint( $body['viewers'] );
		}
		return new WP_REST_Response( $payload, 200 );
	}

	$db_attendees = wi_get_webinar_users_online_count( $wid );
	$count        = $db_attendees;
	$viewers      = $db_attendees;
	set_transient( $transient_key, array( 'count' => (int) $count, 'viewers' => (int) $viewers ), 15 );
	return new WP_REST_Response( array(
		'count'      => $count,
		'viewers'    => $db_attendees,
		'source'     => 'db',
		'webinar_id' => $wid,
		'note'       => 'Node unreachable',
	), 200 );
}



/**
 * Phase 2f: Prefetch hint for the live room page on TY pages.
 * Helps browsers pre-load the room page so the redirect at countdown=0 feels instant.
 */
function wi_ty_prefetch_room_link() {
	if ( ! isset( $_GET['confirmed'] ) && ! isset( $_GET['thankyou'] ) ) {
		return;
	}
	$lead_id = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : '';
	if ( '' === $lead_id ) {
		return;
	}

	$webinar_id = (int) get_query_var( 'webinar_id', 0 );
	if ( $webinar_id < 1 ) {
		$post_id = get_the_ID();
		if ( $post_id > 0 ) {
			$webinar_id = function_exists( 'wi_ty_resolve_campaign_id_for_post' )
				? wi_ty_resolve_campaign_id_for_post( (int) $post_id )
				: absint( get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true ) );
		}
	}
	if ( $webinar_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
		return;
	}

	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
	if ( ! is_object( $webinar_data ) ) {
		return;
	}

	$lead = null;
	// Hash-gate: $lead_id is the request ?lid from above — resolve it through the ONE guarded
	// resolver so a numeric id never hands a stranger's row to the prefetch anchor.
	if ( function_exists( 'wi_resolve_participant_lead' ) ) {
		$lead = wi_resolve_participant_lead( $lead_id, $webinar_data, true );
	} elseif ( function_exists( 'webinarignition_get_lead_info' ) ) {
		$lead = webinarignition_get_lead_info( $lead_id, $webinar_data, true );
	}

	$anchor = null;
	if ( class_exists( 'WiEventSchedule' ) && method_exists( 'WiEventSchedule', 'ty_countdown_anchor_unix' ) ) {
		$anchor = WiEventSchedule::ty_countdown_anchor_unix( $webinar_data, $lead );
	}
	if ( ! is_array( $anchor ) || ! isset( $anchor['target'] ) ) {
		return;
	}

	$lead_seconds = (int) apply_filters( 'wi_ty_prefetch_lead_seconds', 30 * MINUTE_IN_SECONDS, $webinar_data, (string) $lead_id );
	if ( $lead_seconds < 60 ) {
		$lead_seconds = 60;
	}

	$seconds_until_start = (int) $anchor['target'] - time();
	if ( $seconds_until_start <= 0 || $seconds_until_start > $lead_seconds ) {
		return;
	}

	$room_url = function_exists( 'wi_url_live_join' )
		? wi_url_live_join( $webinar_data, $lead_id, 'live' )
		: ( function_exists( 'wi_ty_build_live_join_url' ) ? wi_ty_build_live_join_url( $webinar_data, $lead_id ) : '' );
	if ( '' === $room_url ) {
		return;
	}

	echo '<link rel="prefetch" href="' . esc_url( $room_url ) . '" as="document">' . "\n";
}
add_action( 'wp_head', 'wi_ty_prefetch_room_link', 5 );
