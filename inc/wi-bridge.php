<?php
/**
 * WI Bridge (Strang A): the shared secret, the CTA token and the two signed endpoints
 * that carry a sale from the WooCommerce shop (S) back to the campaign dashboard (W).
 * S and W are whatever pair a site configured (WI_BRIDGE_SHOP_URL / WI_BRIDGE_LIVE_URL, the
 * matching options, or the two `wi_bridge_origin_*` filters). The vendor's own pair
 * (S = demo.webinarignition.com, W = webinarignition.com) is the example these endpoints were
 * built for — never a fallback: an unconfigured side stays ''.
 *
 * Why a bridge at all: W and S are different servers with different wp_salt, so the
 * house-signature used by inc/wi-funnel-purchase.php (hash_hmac over wp_salt('auth'))
 * cannot be verified across the boundary. The bridge uses ONE shared secret
 * (`WI_BRIDGE_SECRET` in the wp-config.php of both sites) — same pattern, different key.
 *
 * Everything here degrades silently: without a secret `wi_bridge_is_connected()` is false,
 * `wi_bridge_token_build()` returns '' and the CTA placeholder stays empty. Without a
 * configured origin there is no endpoint URL at all, and a send answers 'not_connected'
 * instead of posting somewhere. A missing bridge must never break a page, a checkout or a
 * purchase — and it must never point at a host nobody named.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Body-ts tolerance in seconds. Older/newer than this is not processed (the sender re-signs
 * every attempt, so a queued retry never carries a stale stamp).
 *
 * @return int
 */
function wi_bridge_max_skew() {
	return (int) apply_filters( 'wi_bridge_max_skew', 300 );
}

/**
 * The shared secret. Constant first (set in wp-config.php on both sites); an option is the
 * fallback so the later P-A0 pairing code can replace the constant without a deploy.
 *
 * @return string
 */
function wi_bridge_secret() {
	if ( defined( 'WI_BRIDGE_SECRET' ) && '' !== trim( (string) WI_BRIDGE_SECRET ) ) {
		return trim( (string) WI_BRIDGE_SECRET );
	}
	$stored = get_option( 'wi_bridge_secret', '' );
	return is_string( $stored ) ? trim( $stored ) : '';
}

/**
 * True when the bridge has a secret on this site. False on Thursday before the deploy,
 * true after — the single switch everything else hangs off.
 *
 * @return bool
 */
function wi_bridge_is_connected() {
	return '' !== wi_bridge_secret();
}

/**
 * Log one bridge event to error_log. No extra action (Pruefer FUND 5, "kein toter Code"): the
 * log line is the trace, and the shop's visible admin line is built by
 * wi_bridge_outbound_admin_notice(). Lives here because BOTH sides log (W: a 0-euro order that
 * is deliberately not counted; S: a queued call that was given up on).
 *
 * @param string $message Message.
 * @param array  $context Extra context.
 * @return void
 */
function wi_bridge_log_error( $message, $context = array() ) {
	$message = (string) $message;
	$line    = 'WebinarIgnition bridge: ' . $message;
	if ( ! empty( $context ) ) {
		$json = wp_json_encode( $context );
		if ( is_string( $json ) ) {
			$line .= ' ' . $json;
		}
	}
	error_log( $line ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the point of this function.
}

/**
 * Shop origin (S). Constant first, then option, then the `wi_bridge_origin_shop` filter — and
 * '' when none of them answers.
 *
 * There is deliberately NO shipped default: a site that only sets the shared secret must not
 * silently hand a third-party domain (ours) a place in its `frame-ancestors` allow-list or in
 * its accepted referers. Fail-closed: unconfigured = nothing is released. Pair a shop by
 * setting WI_BRIDGE_SHOP_URL (or the `wi_bridge_shop_url` option).
 *
 * @return string Origin without trailing slash, or '' when nothing is configured.
 */
function wi_bridge_origin_shop() {
	$url = defined( 'WI_BRIDGE_SHOP_URL' ) ? (string) WI_BRIDGE_SHOP_URL : '';
	if ( '' === trim( $url ) ) {
		$url = (string) get_option( 'wi_bridge_shop_url', '' );
	}
	return untrailingslashit( trim( (string) apply_filters( 'wi_bridge_origin_shop', $url ) ) );
}

/**
 * Live origin (W). See wi_bridge_origin_shop(): '' when nothing is configured, never a default.
 *
 * @return string Origin without trailing slash, or '' when nothing is configured.
 */
function wi_bridge_origin_live() {
	$url = defined( 'WI_BRIDGE_LIVE_URL' ) ? (string) WI_BRIDGE_LIVE_URL : '';
	if ( '' === trim( $url ) ) {
		$url = (string) get_option( 'wi_bridge_live_url', '' );
	}
	return untrailingslashit( trim( (string) apply_filters( 'wi_bridge_origin_live', $url ) ) );
}

/**
 * Endpoint URL for one side of the bridge.
 *
 * '' when that side has no configured origin (see wi_bridge_origin_shop()): a bare
 * '/wp-json/wi-bridge/v1/in' would be posted as a relative URL.
 *
 * @param string $side 'in' (S receives W) or 'sale' (W receives S).
 * @return string Endpoint URL, or '' when that side is unconfigured.
 */
function wi_bridge_endpoint( $side ) {
	$origin = ( 'sale' === $side ) ? wi_bridge_origin_live() : wi_bridge_origin_shop();
	if ( '' === $origin ) {
		return '';
	}
	return $origin . ( 'sale' === $side ? '/wp-json/wi-bridge/v1/sale' : '/wp-json/wi-bridge/v1/in' );
}

/**
 * Which endpoint an action travels to.
 *
 * `/sale` is the S -> W direction and carries both money actions (record_sale, refund_sale);
 * everything else (ping, create_coupon) travels W -> S on `/in`.
 *
 * @param string $action Bridge action.
 * @return string
 */
function wi_bridge_endpoint_for_action( $action ) {
	return in_array( (string) $action, array( 'record_sale', 'refund_sale' ), true )
		? wi_bridge_endpoint( 'sale' )
		: wi_bridge_endpoint( 'in' );
}

/**
 * Timeout in seconds for a SYNCHRONOUS call (contract 3b: the admin waits for the answer).
 *
 * @return int
 */
function wi_bridge_sync_timeout() {
	return max( 2, (int) apply_filters( 'wi_bridge_sync_timeout', 8 ) );
}

/**
 * Timeout in seconds for one queued delivery (never on a customer's request path).
 *
 * @return int
 */
function wi_bridge_queue_timeout() {
	return max( 5, (int) apply_filters( 'wi_bridge_queue_timeout', 15 ) );
}

/**
 * Canonical, bounded order id, used on BOTH sides for the idempotency key.
 *
 * The key ends up in an option name (191-char limit) and in the sale row. A plain right-side
 * truncation would silently map two long, distinct order ids onto the same key — the second
 * sale would look like a duplicate and never be counted (= a lost purchase, the same failure
 * class as the queue lost update). Anything longer than 40 chars is therefore folded through
 * md5 (still deterministic, so a retry keeps hitting the same key) instead of cut.
 *
 * @param string $order_id Raw order id.
 * @return string
 */
function wi_bridge_sanitize_order_id( $order_id ) {
	$order_id = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $order_id );
	if ( '' === $order_id ) {
		return '';
	}
	if ( strlen( $order_id ) > 40 ) {
		return 'h' . substr( md5( $order_id ), 0, 32 );
	}
	return $order_id;
}

/* -----------------------------------------------------------------------------------------
 * Token: base64url(json{c,l,x}).hex(hmac_sha256(payload_b64, secret))[0:32]
 * -------------------------------------------------------------------------------------- */

/**
 * Unix time a freshly built token is valid until: campaign end + 72 h.
 *
 * A live fixed-date campaign has a real planned end (same source as the room auto-close);
 * evergreen campaigns have none, so they get a generous fixed window. In every case the
 * token stays valid for at least 72 h from now, so one just written into a CTA page works.
 *
 * @param int $campaign_id Campaign id.
 * @return int
 */
function wi_bridge_token_expiry( $campaign_id ) {
	static $cache = array();
	$campaign_id  = absint( $campaign_id );
	if ( isset( $cache[ $campaign_id ] ) ) {
		return $cache[ $campaign_id ];
	}
	$end = 0;
	if ( $campaign_id > 0 && function_exists( 'wi_auto_close_live_end_unix' ) ) {
		$webinar = get_option( 'webinarignition_campaign_' . $campaign_id );
		if ( is_object( $webinar ) ) {
			$end = (int) wi_auto_close_live_end_unix( $webinar );
		}
	}
	if ( $end > 0 ) {
		$cache[ $campaign_id ] = max( $end, time() ) + ( 72 * HOUR_IN_SECONDS );
	} else {
		$cache[ $campaign_id ] = time() + ( 30 * DAY_IN_SECONDS );
	}
	return $cache[ $campaign_id ];
}

/**
 * URL-safe base64 (RFC 4648 §5, no padding).
 *
 * @param string $raw Raw bytes.
 * @return string
 */
function wi_bridge_b64url_encode( $raw ) {
	return rtrim( strtr( base64_encode( (string) $raw ), '+/', '-_' ), '=' );
}

/**
 * Reverse of wi_bridge_b64url_encode(). '' on invalid input.
 *
 * @param string $b64 Base64url string.
 * @return string
 */
function wi_bridge_b64url_decode( $b64 ) {
	$b64 = (string) $b64;
	if ( '' === $b64 ) {
		return '';
	}
	$padded = strtr( $b64, '-_', '+/' );
	$pad    = strlen( $padded ) % 4;
	if ( 0 !== $pad ) {
		$padded .= str_repeat( '=', 4 - $pad );
	}
	$decoded = base64_decode( $padded, true );
	return is_string( $decoded ) ? $decoded : '';
}

/**
 * Build the CTA token for one campaign + lead. '' when the bridge is not connected, the
 * campaign is unknown or the lead hash is empty — the caller writes the empty string, never
 * a raw token.
 *
 * @param int    $campaign_id Campaign id.
 * @param string $lead_hash   Lead hash_ID.
 * @param int|null $exp       Optional explicit expiry (unix). Default: campaign end + 72 h.
 * @return string
 */
function wi_bridge_token_build( $campaign_id, $lead_hash, $exp = null ) {
	$campaign_id = absint( $campaign_id );
	$lead_hash   = preg_replace( '/[^A-Za-z0-9]/', '', (string) $lead_hash );
	$secret      = wi_bridge_secret();
	if ( $campaign_id < 1 || '' === $lead_hash || '' === $secret ) {
		return '';
	}
	if ( null === $exp ) {
		$exp = wi_bridge_token_expiry( $campaign_id );
	}
	$payload = wp_json_encode(
		array(
			'c' => $campaign_id,
			'l' => $lead_hash,
			'x' => (int) $exp,
		)
	);
	if ( false === $payload ) {
		return '';
	}
	$b64 = wi_bridge_b64url_encode( $payload );
	return $b64 . '.' . substr( hash_hmac( 'sha256', $b64, $secret ), 0, 32 );
}

/**
 * Verify a token. Returns the claims on success, null on anything else (bad shape, bad
 * signature, expired). Uses hash_equals, so a wrong signature costs the same as a right one.
 *
 * @param string $raw Token from ?wi_at=.
 * @return array{c:int,l:string,x:int}|null
 */
function wi_bridge_token_verify( $raw ) {
	$raw = trim( (string) $raw );
	if ( '' === $raw || false === strpos( $raw, '.' ) ) {
		return null;
	}
	$parts = explode( '.', $raw );
	if ( 2 !== count( $parts ) ) {
		return null;
	}
	$b64  = $parts[0];
	$sig  = strtolower( $parts[1] );
	$key  = wi_bridge_secret();
	if ( '' === $key || strlen( $sig ) !== 32 ) {
		return null;
	}
	$calc = substr( hash_hmac( 'sha256', $b64, $key ), 0, 32 );
	if ( ! hash_equals( $calc, $sig ) ) {
		return null;
	}
	$json = wi_bridge_b64url_decode( $b64 );
	if ( '' === $json ) {
		return null;
	}
	$data = json_decode( $json, true );
	if ( ! is_array( $data ) || empty( $data['c'] ) || empty( $data['x'] ) ) {
		return null;
	}
	$exp = (int) $data['x'];
	if ( $exp < time() ) {
		return null;
	}
	return array(
		'c' => (int) $data['c'],
		'l' => isset( $data['l'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) $data['l'] ) : '',
		'x' => $exp,
	);
}

/* -----------------------------------------------------------------------------------------
 * Signing + HTTP
 * -------------------------------------------------------------------------------------- */

/**
 * The signature header value for a raw body.
 *
 * @param string $body Raw JSON body.
 * @return string 'sha256=<hex>' or '' without a secret.
 */
function wi_bridge_signature( $body ) {
	$key = wi_bridge_secret();
	if ( '' === $key ) {
		return '';
	}
	return 'sha256=' . hash_hmac( 'sha256', (string) $body, $key );
}

/**
 * Verify the X-WI-Signature header against the raw body.
 *
 * @param string $body   Raw JSON body.
 * @param string $header Header value (with or without the 'sha256=' prefix).
 * @return bool
 */
function wi_bridge_verify_signature( $body, $header ) {
	$key = wi_bridge_secret();
	if ( '' === $key ) {
		return false;
	}
	$header = strtolower( trim( (string) $header ) );
	if ( '' === $header ) {
		return false;
	}
	if ( 0 === strpos( $header, 'sha256=' ) ) {
		$header = substr( $header, 7 );
	}
	if ( 64 !== strlen( $header ) || ! ctype_xdigit( $header ) ) {
		return false;
	}
	return hash_equals( hash_hmac( 'sha256', (string) $body, $key ), $header );
}

/**
 * Whether a body time stamp is inside the acceptance window.
 *
 * @param mixed $ts Unix seconds from the body.
 * @return bool
 */
function wi_bridge_ts_is_fresh( $ts ) {
	$ts = (int) $ts;
	if ( $ts < 1 ) {
		return false;
	}
	return abs( time() - $ts ) <= wi_bridge_max_skew();
}

/**
 * Prepare the signed body for one action. The time stamp is always freshly set here, so a
 * retry never replays a stale one.
 *
 * @param string $action Bridge action.
 * @param array  $payload Action payload.
 * @return array{body:string,url:string}|null Null without a secret OR when the target side has no
 *                                            configured origin (no URL to send to).
 */
function wi_bridge_prepare_request( $action, $payload ) {
	$key = wi_bridge_secret();
	if ( '' === $key ) {
		return null;
	}
	$body = is_array( $payload ) ? $payload : array();
	$body = array_merge( $body, array( 'action' => (string) $action, 'ts' => time() ) );
	$json = wp_json_encode( $body );
	if ( false === $json ) {
		return null;
	}
	$url = wi_bridge_endpoint_for_action( $action );
	if ( '' === $url ) {
		// The counterpart is not configured (fail-closed): null makes wi_bridge_post_signed() and
		// wi_bridge_send() answer 'not_connected' instead of posting a host-less relative URL.
		return null;
	}
	return array(
		'body' => $json,
		'url'  => $url,
	);
}

/**
 * Send one bridge action. Shape is fixed by contract 3b:
 * array{ok:bool, handled:bool, result:mixed, error:string}.
 *
 * - `record_sale` / `refund_sale` are QUEUED and return immediately (`result` = 'queued'):
 *   they run inside a customer's purchase or a shop admin action and must never wait on
 *   another server (see inc/wi-bridge-shop.php).
 * - `create_coupon` / `ping` run SYNCHRONOUSLY with a short timeout and hand the shop's answer
 *   back: "sent" is not "created" — the caller must read `handled`/`ok` and show it.
 *
 * @param string $action  Bridge action.
 * @param array  $payload Payload.
 * @return array{ok:bool,handled:bool,result:mixed,error:string}
 */
function wi_bridge_send( $action, $payload ) {
	$out    = array(
		'ok'      => false,
		'handled' => false,
		'result'  => null,
		'error'   => '',
	);
	$action = (string) $action;
	$payload = is_array( $payload ) ? $payload : array();

	if ( ! wi_bridge_is_connected() ) {
		$out['error'] = 'not_connected';
		return $out;
	}

	if ( in_array( $action, array( 'record_sale', 'refund_sale' ), true ) ) {
		if ( ! function_exists( 'wi_bridge_outbound_enqueue' ) ) {
			$out['error'] = 'no_queue';
			return $out;
		}
		$refund_key = ( 'refund_sale' === $action && ! empty( $payload['refund_id'] ) )
			? wi_bridge_sanitize_order_id( $payload['refund_id'] )
			: '';
		$key        = ( 'refund_sale' === $action ? 'refund_' : 'order_' )
			. ( isset( $payload['order_id'] ) ? wi_bridge_sanitize_order_id( $payload['order_id'] ) : '' )
			. ( '' !== $refund_key ? '_' . $refund_key : '' );
		$queued     = wi_bridge_outbound_enqueue( $action, $payload, $key );
		$out['ok']     = (bool) $queued;
		$out['result'] = $queued ? 'queued' : null;
		if ( ! $queued ) {
			$out['error'] = 'enqueue_failed';
		}
		return $out;
	}

	$res = wi_bridge_post_signed( $action, $payload, wi_bridge_sync_timeout() );

	$out['ok'] = ! empty( $res['ok'] );
	if ( is_array( $res['response'] ) ) {
		$out['handled'] = ! empty( $res['response']['handled'] );
		$out['result']  = array_key_exists( 'result', $res['response'] ) ? $res['response']['result'] : null;
		if ( ! $out['ok'] && '' === (string) $res['error'] && ! empty( $res['response']['error'] ) ) {
			$out['error'] = (string) $res['response']['error'];
		}
	}
	$out['error'] = '' !== (string) $res['error'] ? (string) $res['error'] : $out['error'];
	if ( ! $out['ok'] && '' === $out['error'] ) {
		$out['error'] = 'http_' . (int) $res['code'];
	}
	return $out;
}

/**
 * Blocking signed call; returns the receiver's answer so a caller can retry (or, for a
 * synchronous call, report it).
 *
 * @param string   $action  Bridge action.
 * @param array    $payload Payload.
 * @param int|null $timeout Seconds; null = queue timeout.
 * @return array{ok:bool,code:int,response:array|null,error:string}
 */
function wi_bridge_post_signed( $action, $payload, $timeout = null ) {
	$out      = array(
		'ok'       => false,
		'code'     => 0,
		'response' => null,
		'error'    => '',
	);
	$timeout  = ( null === $timeout ) ? wi_bridge_queue_timeout() : max( 2, (int) $timeout );
	$prepared = wi_bridge_prepare_request( $action, $payload );
	if ( null === $prepared ) {
		$out['error'] = 'not_connected';
		return $out;
	}
	$response = wp_remote_post(
		$prepared['url'],
		array(
			'timeout'  => $timeout,
			'blocking' => true,
			'headers'  => array(
				'Content-Type'   => 'application/json',
				'X-WI-Signature' => wi_bridge_signature( $prepared['body'] ),
			),
			'body'     => $prepared['body'],
		)
	);
	if ( is_wp_error( $response ) ) {
		$out['error'] = (string) $response->get_error_message();
		return $out;
	}
	$out['code'] = (int) wp_remote_retrieve_response_code( $response );
	$decoded     = json_decode( (string) wp_remote_retrieve_body( $response ), true );
	if ( is_array( $decoded ) ) {
		$out['response'] = $decoded;
	}
	$out['ok'] = ( $out['code'] >= 200 && $out['code'] < 300 )
		&& ( ! is_array( $decoded ) || ! isset( $decoded['ok'] ) || ! empty( $decoded['ok'] ) );
	return $out;
}

/* -----------------------------------------------------------------------------------------
 * Endpoints (namespace wi-bridge/v1)
 * -------------------------------------------------------------------------------------- */

/**
 * Uniform JSON answer. Always HTTP 200 by contract, so the other side never loops on 4xx/5xx;
 * the body carries ok + an error code instead.
 *
 * @param array $data Payload.
 * @return WP_REST_Response
 */
function wi_bridge_json_response( $data ) {
	if ( ! is_array( $data ) ) {
		$data = array();
	}
	if ( ! isset( $data['ok'] ) ) {
		$data['ok'] = false;
	}
	if ( ! class_exists( 'WP_REST_Response' ) ) {
		return $data;
	}
	return new WP_REST_Response( $data, 200 );
}

/**
 * Shared gate for both endpoints: signature over the raw body + fresh time stamp.
 *
 * @param WP_REST_Request $request Request.
 * @param string          $action  Expected action.
 * @return array{ok:bool,error:string,data:array}
 */
function wi_bridge_accept( $request, $action ) {
	$body = method_exists( $request, 'get_body' ) ? (string) $request->get_body() : '';
	$sig  = method_exists( $request, 'get_header' ) ? (string) $request->get_header( 'x-wi-signature' ) : '';
	if ( ! wi_bridge_is_connected() ) {
		return array( 'ok' => false, 'error' => 'not_connected', 'data' => array() );
	}
	if ( ! wi_bridge_verify_signature( $body, $sig ) ) {
		return array( 'ok' => false, 'error' => 'bad_signature', 'data' => array() );
	}
	$data = json_decode( $body, true );
	if ( ! is_array( $data ) ) {
		return array( 'ok' => false, 'error' => 'bad_body', 'data' => array() );
	}
	if ( ! wi_bridge_ts_is_fresh( isset( $data['ts'] ) ? $data['ts'] : 0 ) ) {
		return array( 'ok' => false, 'error' => 'stale_ts', 'data' => $data );
	}
	$got = isset( $data['action'] ) ? sanitize_key( (string) $data['action'] ) : '';
	if ( '' !== $action && $got !== $action ) {
		return array( 'ok' => false, 'error' => 'wrong_action', 'data' => $data );
	}
	return array( 'ok' => true, 'error' => '', 'data' => $data );
}

/**
 * S receives W: ping / create_coupon. The coupon itself belongs to Strang B
 * (inc/wi-woo-cta-coupon.php) — this handler only verifies and dispatches.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function wi_bridge_rest_in( $request ) {
	// Empty expected action: this endpoint hosts several actions, the body names the one.
	$accepted = wi_bridge_accept( $request, '' );
	if ( empty( $accepted['ok'] ) ) {
		return wi_bridge_json_response( array( 'ok' => false, 'error' => $accepted['error'] ) );
	}
	$data   = $accepted['data'];
	$action = isset( $data['action'] ) ? sanitize_key( (string) $data['action'] ) : '';
	if ( '' === $action ) {
		return wi_bridge_json_response( array( 'ok' => false, 'error' => 'missing_action' ) );
	}
	if ( 'ping' === $action ) {
		return wi_bridge_json_response( array( 'ok' => true, 'action' => $action, 'handled' => true, 'pong' => time() ) );
	}

	/**
	 * Any other action arriving at S. Strang B hooks 'wi_bridge_receive_create_coupon'.
	 *
	 * The action runs through apply_filters() on the same tag, so a receiver that RETURNS a
	 * result (registered with add_filter OR add_action — both live in the same hook table)
	 * fills $result. Without a registered receiver, or without a result, `handled` stays false
	 * (Pruefer FUND 4): the answer must not claim work that nobody did.
	 */
	$has_receiver = function_exists( 'has_action' ) ? has_action( 'wi_bridge_receive_' . $action ) : false;
	$result       = null;

	do_action( 'wi_bridge_before_receive', $action, $data );
	if ( false !== $has_receiver ) {
		$result = apply_filters( 'wi_bridge_receive_' . $action, null, $data, $request );
	}
	do_action( 'wi_bridge_receive', $action, $data, $result );

	$handled = ( false !== $has_receiver ) && null !== $result;

	return wi_bridge_json_response(
		array(
			'ok'      => true,
			'action'  => $action,
			'handled' => $handled,
			'result'  => is_array( $result ) ? $result : ( null === $result ? null : array( 'value' => $result ) ),
		)
	);
}

/**
 * W receives S. One endpoint, two money actions: `record_sale` and `refund_sale`.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function wi_bridge_rest_sale( $request ) {
	// Empty expected action: this endpoint hosts both S -> W actions, the body names the one.
	$accepted = wi_bridge_accept( $request, '' );
	if ( empty( $accepted['ok'] ) ) {
		return wi_bridge_json_response( array( 'ok' => false, 'error' => $accepted['error'] ) );
	}
	$data   = $accepted['data'];
	$action = isset( $data['action'] ) ? sanitize_key( (string) $data['action'] ) : '';
	if ( 'record_sale' === $action ) {
		return wi_bridge_rest_record_sale( $data );
	}
	if ( 'refund_sale' === $action ) {
		return wi_bridge_rest_refund_sale( $data );
	}
	return wi_bridge_json_response( array( 'ok' => false, 'error' => 'unsupported_action' ) );
}

/**
 * record_sale: stores the amount (idempotent per order_id), resolves the lead from the token's
 * lead hash and marks it purchased. A duplicate delivery never counts twice.
 *
 * Contract 5: only PAID sales count. `total <= 0` (a 100 % coupon, for example) is not a
 * purchase — it is only logged: no row, no sum, and the lead is NOT marked as bought, so the
 * money line and the funnel's "bought" step can never contradict each other.
 *
 * @param array $data Verified payload.
 * @return WP_REST_Response
 */
function wi_bridge_rest_record_sale( $data ) {
	$campaign_id = isset( $data['campaign_id'] ) ? absint( $data['campaign_id'] ) : 0;
	$order_id    = isset( $data['order_id'] ) ? wi_bridge_sanitize_order_id( $data['order_id'] ) : '';
	$lead_hash   = isset( $data['lead_hash'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) $data['lead_hash'] ) : '';
	$total       = isset( $data['total'] ) ? (float) $data['total'] : 0.0;
	$currency    = isset( $data['currency'] ) ? strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', (string) $data['currency'] ), 0, 8 ) ) : '';
	// Tobias 2026-10-02: `paid` decides between the paid worth and the open bracket; `paid_only`
	// is a status change for an order already stored, carrying no amount of its own.
	$paid        = ! isset( $data['paid'] ) || ! empty( $data['paid'] );
	$paid_only   = ! empty( $data['paid_only'] );
	$coupons     = array();
	if ( isset( $data['coupon_codes'] ) && is_array( $data['coupon_codes'] ) ) {
		foreach ( $data['coupon_codes'] as $code ) {
			if ( is_scalar( $code ) ) {
				$code = sanitize_text_field( (string) $code );
				if ( '' !== $code ) {
					$coupons[] = $code;
				}
			}
		}
	}

	if ( $campaign_id < 1 || '' === $order_id ) {
		return wi_bridge_json_response( array( 'ok' => false, 'error' => 'missing_fields' ) );
	}

	// paid_only: the order was already stored as open; flip it to paid and stop. No amount, no
	// second purchase row (contract 5 stays intact).
	if ( $paid_only ) {
		$flipped     = function_exists( 'wi_bridge_sales_mark_paid' ) ? (bool) wi_bridge_sales_mark_paid( $campaign_id, $order_id ) : false;
		$lead_marked = false;
		if ( '' !== $lead_hash && function_exists( 'wi_funnel_purchase_resolve_lead' ) && function_exists( 'wi_funnel_purchase_mark_lead' ) ) {
			$match = wi_funnel_purchase_resolve_lead( $lead_hash, $campaign_id );
			if ( is_array( $match ) && ! empty( $match['lead_id'] ) ) {
				$lead_marked = (bool) wi_funnel_purchase_mark_lead( (int) $match['lead_id'], (int) $match['webinar_id'] );
			}
		}
		return wi_bridge_json_response(
			array(
				'ok'          => true,
				'paid_only'   => true,
				'flipped'     => $flipped,
				'lead_marked' => $lead_marked,
				'campaign_id' => $campaign_id,
				'order_id'    => $order_id,
			)
		);
	}

	// Contract 5: nothing was paid -> not a purchase. Logged, never counted, lead untouched.
	// Answered ok:true so the sender drops it instead of retrying a deliberate no-op.
	if ( $total <= 0 ) {
		wi_bridge_log_error(
			'unpaid order not counted (total <= 0)',
			array(
				'campaign_id' => $campaign_id,
				'order_id'    => $order_id,
				'total'       => $total,
				'currency'    => $currency,
			)
		);
		return wi_bridge_json_response(
			array(
				'ok'          => true,
				'counted'     => false,
				'reason'      => 'zero_total',
				'lead_marked' => false,
				'campaign_id' => $campaign_id,
				'order_id'    => $order_id,
			)
		);
	}

	// Without the storage the sale would be dropped silently — report a failure instead so the
	// sender keeps it in its queue and retries (the receiver never loses a purchase quietly).
	if ( ! function_exists( 'wi_bridge_sales_record' ) ) {
		return wi_bridge_json_response( array( 'ok' => false, 'error' => 'storage_missing' ) );
	}

	// Light storage first: it is the idempotency gate (one order counted once). It never throws.
	$counted = (bool) wi_bridge_sales_record( $campaign_id, $order_id, $total, $currency, $lead_hash, $coupons, $paid );

	// Lead bookkeeping runs on EVERY accepted sale — not only when the storage was new
	// (Pruefer FUND 3). The helper is idempotent itself (inc/wi-funnel-purchase.php: trk2
	// flips once, webinarignition_lead_purchased fires once), so a repeat delivery cannot
	// double-count; but a first delivery that stored the money and then failed to resolve the
	// lead would otherwise leave trk2 open and wi_funnel_bump('purchased') missing forever,
	// while the money line already counted the order.
	$lead_marked = false;
	if ( '' !== $lead_hash
		&& function_exists( 'wi_funnel_purchase_resolve_lead' )
		&& function_exists( 'wi_funnel_purchase_mark_lead' ) ) {
		$match = wi_funnel_purchase_resolve_lead( $lead_hash, $campaign_id );
		if ( is_array( $match ) && ! empty( $match['lead_id'] ) ) {
			$lead_marked = (bool) wi_funnel_purchase_mark_lead( (int) $match['lead_id'], (int) $match['webinar_id'] );
		}
	}

	return wi_bridge_json_response(
		array(
			'ok'          => true,
			'counted'     => $counted,
			'lead_marked' => $lead_marked,
			'campaign_id' => $campaign_id,
			'order_id'    => $order_id,
		)
	);
}

/**
 * refund_sale: reduces one order's amount. Idempotent per REFUND (not per order), so a second
 * partial refund adds up while a repeat of the first stays a no-op.
 *
 * Payload per contract: `{campaign_id, lead_hash, order_id, refunded_total, currency, ts}`.
 * Additive key this receiver needs for that idempotency: `refund_id` (the sender's refund id).
 * Without it the key falls back to a hash of order+amount+created — a repeat still collapses,
 * but two identical partial refunds would too, so the shop always sends `refund_id`.
 *
 * The lead's `trk2` is deliberately untouched: un-buying a lead that really did pay is a
 * product decision the contract does not make (only the money line moves).
 *
 * @param array $data Verified payload.
 * @return WP_REST_Response
 */
function wi_bridge_rest_refund_sale( $data ) {
	$campaign_id = isset( $data['campaign_id'] ) ? absint( $data['campaign_id'] ) : 0;
	$order_id    = isset( $data['order_id'] ) ? wi_bridge_sanitize_order_id( $data['order_id'] ) : '';
	$lead_hash   = isset( $data['lead_hash'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) $data['lead_hash'] ) : '';
	$amount      = isset( $data['refunded_total'] ) ? (float) $data['refunded_total'] : 0.0;
	$currency    = isset( $data['currency'] ) ? strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', (string) $data['currency'] ), 0, 8 ) ) : '';
	$refund_id   = isset( $data['refund_id'] ) ? wi_bridge_sanitize_order_id( $data['refund_id'] ) : '';

	if ( $campaign_id < 1 || '' === $order_id ) {
		return wi_bridge_json_response( array( 'ok' => false, 'error' => 'missing_fields' ) );
	}
	if ( $amount <= 0 ) {
		return wi_bridge_json_response(
			array(
				'ok'          => true,
				'refunded'    => false,
				'reason'      => 'zero_refund',
				'campaign_id' => $campaign_id,
				'order_id'    => $order_id,
			)
		);
	}
	if ( ! function_exists( 'wi_bridge_refunds_record' ) ) {
		return wi_bridge_json_response( array( 'ok' => false, 'error' => 'storage_missing' ) );
	}

	$refund_key = '' !== $refund_id
		? $refund_id
		: 'auto_' . substr( md5( $order_id . '|' . $amount . '|' . ( isset( $data['refund_created'] ) ? (int) $data['refund_created'] : 0 ) ), 0, 20 );

	$stored = (bool) wi_bridge_refunds_record( $campaign_id, $order_id, $refund_key, $amount, $currency, $lead_hash );

	if ( ! $stored ) {
		// A repeat of the same refund: nothing moves, and that is the point.
		do_action( 'wi_bridge_refund_duplicate', $campaign_id, $order_id, $refund_key );
	}

	return wi_bridge_json_response(
		array(
			'ok'          => true,
			'refunded'    => $stored,
			'campaign_id' => $campaign_id,
			'order_id'    => $order_id,
			'refund_key'  => $refund_key,
			'net'         => function_exists( 'wi_bridge_sales_order_net' ) ? wi_bridge_sales_order_net( $campaign_id, $order_id ) : null,
		)
	);
}

/**
 * Register both endpoints.
 *
 * @return void
 */
function wi_bridge_register_routes() {
	if ( ! function_exists( 'register_rest_route' ) ) {
		return;
	}
	register_rest_route(
		'wi-bridge/v1',
		'/in',
		array(
			'methods'             => 'POST',
			'callback'            => 'wi_bridge_rest_in',
			'permission_callback' => '__return_true', // Signature + time stamp are the auth.
		)
	);
	register_rest_route(
		'wi-bridge/v1',
		'/sale',
		array(
			'methods'             => 'POST',
			'callback'            => 'wi_bridge_rest_sale',
			'permission_callback' => '__return_true', // Signature + time stamp are the auth.
		)
	);
}
add_action( 'rest_api_init', 'wi_bridge_register_routes' );
