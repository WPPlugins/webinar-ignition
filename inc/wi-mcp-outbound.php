<?php
/**
 * WebinarIgnition — outbound MCP channel (site behind a bot wall).
 *
 * Some hosts never answer `/wp-json/...` from the open internet: a JS bot wall
 * (testcookie-nginx-module on Byethost, for example), maintenance mode, or a WAF gate.
 * The one direction that always works is the site's own outgoing request — it leaves from
 * inside the wall. So this file lets the site register itself with the connector and then
 * poll the connector for commands:
 *
 *   POST <connector>/outbound/register   {site_url, plugin_version}   -> channel_token
 *   GET  <connector>/outbound/poll?wait=20                            -> a JSON-RPC request
 *   POST <connector>/outbound/result     {id, result}                 -> the reply
 *
 * The channel token rides in an `Authorization: Bearer <token>` header — never in a URL and
 * never in a body. A URL ends up in proxy logs, browser history and referrers; a header does
 * not. The connector still accepts the old query/body form for one release so already
 * deployed plugins keep working, but this file only ever sends the header now.
 *
 * The command is executed through the exact same JSON-RPC handler as the inbound endpoint
 * (`wi_mcp_server_dispatch()`, inc/wi-mcp-server.php). Nothing inbound is ever needed.
 *
 * Two ways to keep the poll alive:
 *   * admin-ajax long-poll while the host has this page open (fast, interactive), and
 *   * a recurring WP-Cron event every minute as the fallback when no admin is watching.
 *
 * Security: the channel token is a bearer secret. Both AJAX actions are gated on
 * `manage_options` and a nonce, and the token is never printed into any page or response.
 * The stored `user_id` is the administrator who connected — commands run as that account,
 * which is what the ability permission callbacks check.
 *
 * Reversible: "Disconnect" clears the option and the cron event. Nothing else is touched.
 *
 * PHP 7.4 compatible.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Option that holds the channel: token, user, server, timestamps. One row, one channel.
 */
if ( ! defined( 'WI_MCP_OUTBOUND_OPTION' ) ) {
	define( 'WI_MCP_OUTBOUND_OPTION', 'wi_mcp_outbound_channel' );
}

/**
 * Whether a connector base URL is safe to call: HTTPS, and a host on the public internet.
 *
 * The connector URL is site configuration (constant, option or filter), and the site's
 * poller then makes outgoing requests to whatever stands there. Pointed at a private
 * address it would quietly become a request into the local network or a cloud metadata
 * endpoint — a server-side request forgery. So the value is checked before every call
 * and anything that does not pass falls back to the built-in default.
 *
 * Rejected: any non-HTTPS scheme; loopback (127.0.0.0/8, ::1), private (10/8, 172.16/12,
 * 192.168/16, fc00::/7), link-local/metadata (169.254/16, fe80::/10, 169.254.169.254),
 * unspecified (0.0.0.0, ::) and reserved ranges; the obvious local names
 * (localhost, *.localhost, *.local, *.internal); and anything that is neither a globally
 * routable IP nor a plausible DNS name — so 127.1 or 0x7f.1 cannot slip through as a
 * "name". A filter or constant cannot bypass this — it is validated like every other source.
 * Not covered: a public hostname whose DNS later resolves to a private address (DNS
 * rebinding); resolving on every poll is not worth it here, the configured value is site
 * configuration, not attacker input.
 *
 * @param string $url Candidate base URL.
 * @return bool True when the URL may be called.
 */
function wi_mcp_outbound_url_is_safe( $url ) {
	$url = trim( (string) $url );
	if ( '' === $url || ! preg_match( '#^https://#i', $url ) ) {
		return false;
	}

	$parts = wp_parse_url( $url );
	if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
		return false;
	}

	// A host "[::1]" keeps its brackets from wp_parse_url(); strip them for the checks.
	$host = strtolower( trim( (string) $parts['host'], '[]' ) );
	if ( '' === $host ) {
		return false;
	}

	// Obvious local names, before any DNS lookup.
	if ( 'localhost' === $host || preg_match( '/\.(localhost|local|internal)$/', $host ) ) {
		return false;
	}

	// A literal IP address: only globally routable addresses pass. The flags exclude
	// private and reserved ranges, which covers 127/8, ::1, 10/8, 172.16/12, 192.168/16,
	// 169.254/16, 0.0.0.0 and the metadata address 169.254.169.254.
	if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
		return false !== filter_var(
			$host,
			FILTER_VALIDATE_IP,
			FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
		);
	}

	// Not an IP as PHP knows it, but not a plausible DNS name either: odd forms like
	// 127.1, 0x7f.1 or a bare single label are the classic way to smuggle a local address
	// past a check. A public host needs labels in LDH form, at least one dot, and a final
	// label that starts with a letter (a TLD is never all-numeric; punycode still passes).
	$labels = explode( '.', $host );
	foreach ( $labels as $label ) {
		if ( '' === $label || ! preg_match( '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/', $label ) ) {
			return false;
		}
	}
	$last = end( $labels );
	if ( count( $labels ) < 2 || ! preg_match( '/^[a-z][a-z0-9-]*$/', (string) $last ) ) {
		return false;
	}

	return true;
}

/**
 * The connector this site talks to.
 *
 * Default is the hosted connector. A custom/staging server overrides it with the constant,
 * the option or the filter — exactly like the realtime relay base URL is overridden today.
 * Every source passes wi_mcp_outbound_url_is_safe(); an unsafe value falls back to the
 * default instead of being called (see that function for what is refused).
 *
 * @return string Base URL without trailing slash.
 */
function wi_mcp_outbound_server_url() {
	$default = 'https://mcp.webinarignition.com';

	if ( defined( 'WI_MCP_OUTBOUND_SERVER_URL' ) && '' !== WI_MCP_OUTBOUND_SERVER_URL ) {
		$candidate = (string) WI_MCP_OUTBOUND_SERVER_URL;
		return wi_mcp_outbound_url_is_safe( $candidate ) ? rtrim( $candidate, '/' ) : $default;
	}

	$option = get_option( 'wi_mcp_outbound_server_url', '' );
	if ( is_string( $option ) && '' !== trim( $option ) ) {
		$candidate = esc_url_raw( trim( $option ) );
		return wi_mcp_outbound_url_is_safe( $candidate ) ? rtrim( $candidate, '/' ) : $default;
	}

	$candidate = (string) apply_filters( 'wi_mcp_outbound_server_url', $default );
	return wi_mcp_outbound_url_is_safe( $candidate ) ? rtrim( $candidate, '/' ) : $default;
}

/**
 * The stored channel, or an empty array.
 *
 * @return array<string,mixed>
 */
function wi_mcp_outbound_get_channel() {
	$channel = get_option( WI_MCP_OUTBOUND_OPTION, array() );
	return is_array( $channel ) ? $channel : array();
}

/**
 * Whether a token is stored. Deliberately does not care whether it still works — the
 * connector answers 401 when it does not, and the poller then heals itself.
 *
 * @return bool
 */
function wi_mcp_outbound_is_connected() {
	$channel = wi_mcp_outbound_get_channel();
	return ! empty( $channel['token'] );
}

/**
 * Whether the channel is switched on right now.
 *
 * The connection stays until the admin turns it off in WordPress or deactivates the plugin —
 * this is that switch. A channel saved before the flag existed carries a token and no flag:
 * it counts as on, so an upgrade never silently silences a running connection.
 *
 * @return bool
 */
function wi_mcp_outbound_is_enabled() {
	$channel = wi_mcp_outbound_get_channel();
	if ( empty( $channel['token'] ) ) {
		return false;
	}
	return array_key_exists( 'enabled', $channel ) ? (bool) $channel['enabled'] : true;
}

/**
 * The connection state, safe to hand to a page or an AI agent. Never contains the token.
 *
 * @return array{connected:bool,enabled:bool,server:string,site:string,last_seen:int,last_command:int,registered_at:int}
 */
function wi_mcp_outbound_state() {
	$channel = wi_mcp_outbound_get_channel();
	return array(
		'connected'     => ! empty( $channel['token'] ),
		'enabled'       => wi_mcp_outbound_is_enabled(),
		'server'        => wi_mcp_outbound_server_url(),
		'site'          => (string) home_url( '/' ),
		'last_seen'     => isset( $channel['last_seen'] ) ? (int) $channel['last_seen'] : 0,
		'last_command'  => isset( $channel['last_command'] ) ? (int) $channel['last_command'] : 0,
		'registered_at' => isset( $channel['registered_at'] ) ? (int) $channel['registered_at'] : 0,
	);
}

/**
 * Human sentence for the state, used where PHP renders it before the script takes over.
 *
 * @param array<string,mixed> $state From wi_mcp_outbound_state().
 * @return string
 */
function wi_mcp_outbound_state_label( array $state ) {
	if ( empty( $state['connected'] ) ) {
		return __( 'Not connected', 'webinar-ignition' );
	}
	return ! empty( $state['enabled'] )
		? __( 'Connected (outbound)', 'webinar-ignition' )
		: __( 'Connected — paused', 'webinar-ignition' );
}

/**
 * Store the channel.
 *
 * @param array<string,mixed> $channel Channel row.
 * @return void
 */
function wi_mcp_outbound_save_channel( array $channel ) {
	update_option( WI_MCP_OUTBOUND_OPTION, $channel, false );
}

/**
 * Clear the channel and stop the cron poller. The connector keeps its side until the token
 * is swept; a fresh connect replaces it.
 *
 * @return void
 */
function wi_mcp_outbound_clear_channel() {
	delete_option( WI_MCP_OUTBOUND_OPTION );
	delete_transient( 'wi_mcp_outbound_reregister_guard' );
	wi_mcp_outbound_unschedule_cron();
}

/**
 * Write back only the fields one call owns, merged into the channel exactly as it is stored
 * at that moment.
 *
 * Every writer re-reads the option and keeps what it does not own. A long poll must never
 * carry a whole snapshot back: Disable, Disconnect and a fresh Connect could all land while
 * one HTTP call is in flight, and the stale snapshot would silently undo them.
 *
 * Rewriting the token is intentional — it is the caller's own identity and the exact value
 * must be signed back — but only as the current value, never from an old snapshot.
 *
 * If the channel was cleared (Disconnect, deactivation) or switched off (Disable) while the
 * call was in flight, nothing is written: Disable and Disconnect win, deterministically.
 *
 * @param string               $owned_token  The token the caller was acting with; '' for a fresh register.
 * @param array<string,mixed>  $fields       Only the fields this call owns.
 * @return array<string,mixed>|null The stored channel after the merge, or null when bailed out.
 */
function wi_mcp_outbound_persist_owned( $owned_token, array $fields ) {
	$current = wi_mcp_outbound_get_channel();
	$create  = ( '' === (string) $owned_token ); // a fresh register: there is no token to own yet

	if ( $create ) {
		// Creating a channel is only lawful while none exists. A token that appeared in the
		// meantime means someone else connected or the state was restored — never race it.
		if ( ! empty( $current['token'] ) ) {
			return null;
		}
	} else {
		if ( empty( $current['token'] ) || (string) $current['token'] !== (string) $owned_token ) {
			return null; // cleared or replaced meanwhile: never resurrect, never overwrite.
		}
	}

	$enabled = array_key_exists( 'enabled', $current ) ? (bool) $current['enabled'] : true;
	if ( ! $enabled ) {
		return null; // switched off meanwhile: never re-enable.
	}

	foreach ( $fields as $key => $value ) {
		$current[ $key ] = $value;
	}

	wi_mcp_outbound_save_channel( $current );

	return $current;
}

/* -------------------------------------------------------------------------
 * Talking to the connector (never blocking a page load)
 * ---------------------------------------------------------------------- */

/**
 * One HTTP call to the connector.
 *
 * @param string            $method HTTP verb.
 * @param string            $path   Path beginning with "/".
 * @param array|string|null $body   JSON body for POST, query array for GET.
 * @param int               $timeout Seconds.
 * @param string            $token  Channel token; sent as `Authorization: Bearer`, never in the URL.
 * @return array|WP_Error Decoded body or error.
 */
function wi_mcp_outbound_request( $method, $path, $body = null, $timeout = 20, $token = '' ) {
	$base = wi_mcp_outbound_server_url();
	if ( '' === $base ) {
		return new WP_Error( 'wi_mcp_outbound_no_server', __( 'No channel server is configured.', 'webinar-ignition' ) );
	}

	$url     = $base . $path;
	$headers = array( 'Accept' => 'application/json' );

	if ( '' !== (string) $token ) {
		$headers['Authorization'] = 'Bearer ' . (string) $token;
	}

	// Belt and braces: the token travels in the Authorization header only. Even if a caller
	// passes it in $body, never let it reach a URL or a body again.
	if ( is_array( $body ) && isset( $body['token'] ) ) {
		unset( $body['token'] );
	}

	// No redirects, on purpose: WordPress (Requests) re-sends the original headers when it
	// follows a 3xx, and it does NOT strip Authorization on a cross-host hop (verified in
	// WP_Http/Requests). A redirect could therefore hand the bearer token to whatever host
	// the Location names. The connector's three routes never redirect, so refusing to
	// follow one costs nothing and closes that door.
	if ( 'GET' === strtoupper( $method ) ) {
		if ( is_array( $body ) && ! empty( $body ) ) {
			$url = add_query_arg( array_map( 'rawurlencode', $body ), $url );
		}
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => max( 1, (int) $timeout ),
				'redirection' => 0,
				'headers'     => $headers,
			)
		);
	} else {
		$headers['Content-Type'] = 'application/json';
		$response                = wp_remote_post(
			$url,
			array(
				'timeout'     => max( 1, (int) $timeout ),
				'redirection' => 0,
				'headers'     => $headers,
				'body'        => wp_json_encode( is_array( $body ) ? $body : array() ),
			)
		);
	}

	if ( is_wp_error( $response ) ) {
		return $response;
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	$raw  = wp_remote_retrieve_body( $response );
	$data = '' === $raw ? null : json_decode( $raw, true );

	return array(
		'code' => $code,
		'data' => is_array( $data ) ? $data : null,
	);
}

/**
 * Register this site and store the returned token.
 *
 * @param bool $force True for an explicit Connect/Enable (the admin asked for this, so it may
 *                    create or replace a channel). False for a self-heal after a 401/404, which
 *                    must never re-connect or re-enable a channel the admin switched off.
 * @return array|WP_Error { site, poll_interval_seconds, registered_at } or error.
 */
function wi_mcp_outbound_register( $force = true ) {
	$existing = wi_mcp_outbound_get_channel();

	// A heal runs after a poll that failed, so it can execute while the admin is disabling or
	// disconnecting. The admin's switch wins: never re-connect, never put a token back.
	if ( ! $force ) {
		$enabled = array_key_exists( 'enabled', $existing ) ? (bool) $existing['enabled'] : true;
		if ( empty( $existing['token'] ) || ! $enabled ) {
			return new WP_Error(
				'wi_mcp_outbound_disabled',
				__( 'The channel is switched off. Enable it to reconnect.', 'webinar-ignition' )
			);
		}
	}

	$site_url = home_url( '/' );
	$version  = defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '';

	$result = wi_mcp_outbound_request(
		'POST',
		'/outbound/register',
		array(
			'site_url'       => $site_url,
			'plugin_version' => $version,
		),
		20
	);

	if ( is_wp_error( $result ) ) {
		return $result;
	}
	if ( 200 !== $result['code'] || ! is_array( $result['data'] ) || empty( $result['data']['token'] ) ) {
		$message = is_array( $result['data'] ) && ! empty( $result['data']['error'] )
			? (string) $result['data']['error']
			: __( 'The channel server did not hand out a token.', 'webinar-ignition' );
		return new WP_Error( 'wi_mcp_outbound_register_failed', $message );
	}

	// Keep the administrator who connected. A self-heal register runs from WP-Cron, where
	// nobody is logged in — without this the channel would lose its account and every
	// ability (which checks manage_options on the current user) would refuse.
	$user_id = get_current_user_id();
	if ( $user_id < 1 && ! empty( $existing['user_id'] ) ) {
		$user_id = (int) $existing['user_id'];
	}

	// Write the registration through the merge: a Disable or Disconnect that lands while the
	// register call is on the wire wins, and the fresh token is then not stored either.
	// A heal owns the token that was already stored; an explicit Connect owns none (create).
	$owned_token = isset( $existing['token'] ) ? (string) $existing['token'] : '';

	$stored = wi_mcp_outbound_persist_owned(
		$owned_token,
		array(
			'token'          => (string) $result['data']['token'],
			'server_url'     => wi_mcp_outbound_server_url(),
			'site_url'       => esc_url_raw( $site_url ),
			'plugin_version' => (string) $version,
			'registered_at'  => time(),
			'user_id'        => $user_id,
			'enabled'        => true,
			'last_seen'      => isset( $existing['last_seen'] ) ? (int) $existing['last_seen'] : 0,
			'last_command'   => isset( $existing['last_command'] ) ? (int) $existing['last_command'] : 0,
		)
	);

	if ( null === $stored ) {
		return new WP_Error(
			'wi_mcp_outbound_disabled',
			__( 'The connection changed while it was being set up; nothing was changed. Try again.', 'webinar-ignition' )
		);
	}

	wi_mcp_outbound_schedule_cron();

	return array(
		'site'                 => $site_url,
		'server'               => wi_mcp_outbound_server_url(),
		'poll_interval_seconds' => isset( $result['data']['poll_interval_seconds'] ) ? (int) $result['data']['poll_interval_seconds'] : 10,
		'registered_at'        => isset( $stored['registered_at'] ) ? (int) $stored['registered_at'] : time(),
	);
}

/**
 * The channel server no longer knows this token (it restarted, was redeployed, or swept the
 * channel). Register once more with the stored identity and hand the result back.
 *
 * Guarded by a short transient: a server that is down, or that keeps refusing, must not turn
 * every poll into a register call. After the window one fresh attempt is allowed again.
 *
 * @return array|WP_Error Register result, or an error when healing is throttled or failed.
 */
function wi_mcp_outbound_heal_channel() {
	if ( get_transient( 'wi_mcp_outbound_reregister_guard' ) ) {
		return new WP_Error(
			'wi_mcp_outbound_heal_throttled',
			__( 'The channel server still does not know this connection. Reconnecting was tried a moment ago and will be tried again shortly.', 'webinar-ignition' )
		);
	}

	// Brake first, then try — so even a fatal in the attempt cannot open a loop.
	set_transient( 'wi_mcp_outbound_reregister_guard', time(), MINUTE_IN_SECONDS );

	// A heal never re-enables: if the admin disabled or disconnected in the meantime, that wins.
	return wi_mcp_outbound_register( false );
}

/**
 * Ask the connector for one request.
 *
 * @param int $wait Seconds the connector may hold the call open (0..20).
 * @return array|null|WP_Error {id, payload}, null when idle, error on failure.
 */
function wi_mcp_outbound_poll_once( $wait = 20 ) {
	$channel = wi_mcp_outbound_get_channel();
	if ( empty( $channel['token'] ) || ! wi_mcp_outbound_is_enabled() ) {
		return new WP_Error( 'wi_mcp_outbound_not_connected', __( 'This site is not connected over the outbound channel.', 'webinar-ignition' ) );
	}
	$token = (string) $channel['token'];

	$wait = max( 0, min( 20, (int) $wait ) );
	$out  = wi_mcp_outbound_request(
		'GET',
		'/outbound/poll',
		array(
			'wait' => $wait,
		),
		$wait + 10,
		$token
	);

	// The connector forgot this channel (restart, deploy, sweep). Register again with the
	// stored identity and retry once — the connection heals with no admin action.
	if ( ! is_wp_error( $out ) && ( 401 === $out['code'] || 404 === $out['code'] ) ) {
		$healed = wi_mcp_outbound_heal_channel();
		if ( is_wp_error( $healed ) ) {
			return new WP_Error( 'wi_mcp_outbound_unknown_channel', $healed->get_error_message() );
		}
		$channel = wi_mcp_outbound_get_channel();
		if ( empty( $channel['token'] ) ) {
			// Disconnected while healing — the admin's Disconnect wins.
			return new WP_Error(
				'wi_mcp_outbound_unknown_channel',
				__( 'The channel server does not know this connection any more. It will try to reconnect on the next check.', 'webinar-ignition' )
			);
		}
		$token = (string) $channel['token'];
		$out   = wi_mcp_outbound_request(
			'GET',
			'/outbound/poll',
			array(
				'wait' => $wait,
			),
			$wait + 10,
			$token
		);
	}

	if ( is_wp_error( $out ) ) {
		return $out;
	}
	if ( 204 === $out['code'] ) {
		// An idle poll is still a sign of life — record it so "last seen" is real. Only the
		// fields this poll owns are written back, so a Disable/Disconnect that landed while
		// the HTTP call was in flight is not undone.
		wi_mcp_outbound_persist_owned( $token, array( 'last_seen' => time() ) );
		return null;
	}
	if ( 401 === $out['code'] || 404 === $out['code'] ) {
		return new WP_Error(
			'wi_mcp_outbound_unknown_channel',
			__( 'The channel server does not know this connection any more. It will try to reconnect on the next check.', 'webinar-ignition' )
		);
	}
	if ( 200 !== $out['code'] || ! is_array( $out['data'] ) || empty( $out['data']['id'] ) || ! isset( $out['data']['payload'] ) ) {
		return new WP_Error( 'wi_mcp_outbound_poll_failed', __( 'The channel server did not answer as expected.', 'webinar-ignition' ) );
	}

	// Same merge as above: a command was served, but the admin's switch still wins.
	wi_mcp_outbound_persist_owned(
		$token,
		array(
			'last_seen'    => time(),
			'last_command' => time(),
		)
	);

	return array(
		'id'      => (string) $out['data']['id'],
		'payload' => is_array( $out['data']['payload'] ) ? $out['data']['payload'] : array(),
	);
}

/**
 * Send a finished request back to the connector.
 *
 * @param string $id     Request id from poll().
 * @param array  $result JSON-RPC reply.
 * @return bool
 */
function wi_mcp_outbound_submit_result( $id, array $result ) {
	$channel = wi_mcp_outbound_get_channel();
	if ( empty( $channel['token'] ) ) {
		return false;
	}

	$payload = array(
		'id'     => (string) $id,
		'result' => $result,
	);

	$out = wi_mcp_outbound_request( 'POST', '/outbound/result', $payload, 20, (string) $channel['token'] );

	// Same self-heal as the poll: if the connector no longer knows the channel, register
	// again and post the answer once more under the fresh token.
	if ( ! is_wp_error( $out ) && ( 401 === $out['code'] || 404 === $out['code'] ) ) {
		$healed = wi_mcp_outbound_heal_channel();
		if ( is_wp_error( $healed ) ) {
			return false;
		}
		$channel = wi_mcp_outbound_get_channel();
		$out     = wi_mcp_outbound_request( 'POST', '/outbound/result', $payload, 20, (string) $channel['token'] );
	}

	return ! is_wp_error( $out ) && 200 === $out['code'];
}

/**
 * Run one command through the same JSON-RPC handler the inbound endpoint uses.
 *
 * The stored administrator is set as the current user first: cron has no logged-in user,
 * and every ability checks `manage_options` on the current user. Without this the same
 * call that works over HTTP would be refused when it arrives over the channel.
 *
 * @param array<string,mixed> $message JSON-RPC request.
 * @return array<string,mixed> JSON-RPC reply.
 */
function wi_mcp_outbound_execute( array $message ) {
	$channel = wi_mcp_outbound_get_channel();
	$user_id = isset( $channel['user_id'] ) ? (int) $channel['user_id'] : 0;

	if ( $user_id > 0 && get_userdata( $user_id ) ) {
		wp_set_current_user( $user_id );
	}

	if ( ! function_exists( 'wi_mcp_server_dispatch' ) ) {
		return array(
			'jsonrpc' => '2.0',
			'id'      => isset( $message['id'] ) ? $message['id'] : null,
			'error'   => array(
				'code'    => -32603,
				'message' => __( 'The webinar engine is not available on this site right now.', 'webinar-ignition' ),
			),
		);
	}

	// Derselbe Kanal-Waechter wie auf dem HTTP-Weg (Prüfbericht 2026-10-24).
	//
	// Der ausgehende Weg bekommt die Anfrage vom Connector, also kommt `wi_channel` hier
	// genauso an wie ueber wi-mcp/v1. Behandelt wird er an dieser Stelle, weil hier aus dem
	// ausgehenden Weg ein Aufruf wird: ein Wert, der kein Kanal ist (`site-<vid>` von der
	// Landingpage, Tippfehler, leer), wird auf '' gesetzt, bevor irgendetwas ihn sieht. Die
	// Site merkt sich nur den ersten Kanal und behaelt ihn fuer immer, deshalb darf ein
	// unbrauchbarer Wert gar nicht erst in die Naehe von wi_mcp_channel kommen.
	//
	// Die Regel selbst steht genau einmal in wi_mcp_server_usable_channel() (wi-mcp-server.php,
	// dort geladen vor dieser Datei), damit beide Tueren nicht auseinanderlaufen.
	if ( array_key_exists( 'wi_channel', $message ) ) {
		$message['wi_channel'] = wi_mcp_server_usable_channel( $message['wi_channel'] );
	}

	return wi_mcp_server_dispatch( $message );
}

/* -------------------------------------------------------------------------
 * Poller: WP-Cron every minute (fallback) + admin-ajax long-poll (fast)
 * ---------------------------------------------------------------------- */

/**
 * Arm the recurring cron poll when the channel is on.
 *
 * @return void
 */
function wi_mcp_outbound_schedule_cron() {
	if ( ! wi_mcp_outbound_is_enabled() ) {
		return;
	}
	if ( ! wp_next_scheduled( 'wi_mcp_outbound_cron_poll' ) ) {
		wp_schedule_single_event( time() + 60, 'wi_mcp_outbound_cron_poll' );
	}
}

/**
 * Stop the cron poller.
 *
 * @return void
 */
function wi_mcp_outbound_unschedule_cron() {
	wp_clear_scheduled_hook( 'wi_mcp_outbound_cron_poll' );
}

/**
 * Cron fallback: serve what is waiting, then re-arm. At most a few short polls, so a busy
 * site never leaves a WP-Cron request hanging.
 *
 * @return void
 */
function wi_mcp_outbound_run_cron_poll() {
	if ( ! wi_mcp_outbound_is_enabled() ) {
		return;
	}

	for ( $i = 0; $i < 3; $i++ ) {
		$item = wi_mcp_outbound_poll_once( 0 );
		if ( is_wp_error( $item ) || ! $item ) {
			break;
		}
		wi_mcp_outbound_submit_result( $item['id'], wi_mcp_outbound_execute( $item['payload'] ) );
	}

	wi_mcp_outbound_schedule_cron();
}
add_action( 'wi_mcp_outbound_cron_poll', 'wi_mcp_outbound_run_cron_poll' );

/**
 * Make sure a site that connected in an earlier request keeps its cron event.
 *
 * @return void
 */
function wi_mcp_outbound_maybe_arm_cron() {
	if ( wi_mcp_outbound_is_enabled() ) {
		wi_mcp_outbound_schedule_cron();
	}
}
add_action( 'init', 'wi_mcp_outbound_maybe_arm_cron', 20 );

/* -------------------------------------------------------------------------
 * admin-ajax — connect / disconnect / long-poll
 * ---------------------------------------------------------------------- */

/**
 * Shared guard for the three AJAX actions.
 *
 * @return array Channel row.
 */
function wi_mcp_outbound_ajax_guard() {
	check_ajax_referer( 'wi_mcp_outbound', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Only an administrator can use the channel.', 'webinar-ignition' ) ), 403 );
	}
	return wi_mcp_outbound_get_channel();
}

/**
 * "Connect outbound" — register this site and store the token.
 *
 * @return void
 */
function wi_mcp_outbound_ajax_connect() {
	wi_mcp_outbound_ajax_guard();

	$result = wi_mcp_outbound_register();
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ), 502 );
	}

	// Never the token. The browser needs the state, not the secret.
	wp_send_json_success( array( 'state' => wi_mcp_outbound_state() ) );
}
add_action( 'wp_ajax_wi_mcp_outbound_connect', 'wi_mcp_outbound_ajax_connect' );

/**
 * "Disconnect" — clear the channel and the cron event.
 *
 * @return void
 */
function wi_mcp_outbound_ajax_disconnect() {
	wi_mcp_outbound_ajax_guard();
	wi_mcp_outbound_clear_channel();
	wp_send_json_success( array( 'state' => wi_mcp_outbound_state() ) );
}
add_action( 'wp_ajax_wi_mcp_outbound_disconnect', 'wi_mcp_outbound_ajax_disconnect' );

/**
 * "Disable" — pause the connection but keep the channel. Nothing is sent and nothing is
 * polled until the admin enables it again (or disconnects).
 *
 * @return void
 */
function wi_mcp_outbound_ajax_disable() {
	wi_mcp_outbound_ajax_guard();

	$channel = wi_mcp_outbound_get_channel();
	if ( empty( $channel['token'] ) ) {
		wp_send_json_error( array( 'message' => __( 'This site is not connected over the outbound channel.', 'webinar-ignition' ) ), 400 );
	}

	// Merge-write: only the switch this action owns. A Disconnect that landed in between
	// leaves nothing to write, and the channel stays cleared.
	wi_mcp_outbound_persist_owned( (string) $channel['token'], array( 'enabled' => false ) );
	wi_mcp_outbound_unschedule_cron();

	wp_send_json_success( array( 'state' => wi_mcp_outbound_state() ) );
}
add_action( 'wp_ajax_wi_mcp_outbound_disable', 'wi_mcp_outbound_ajax_disable' );

/**
 * "Enable" — resume a paused channel, or connect one that does not exist yet.
 *
 * @return void
 */
function wi_mcp_outbound_ajax_enable() {
	wi_mcp_outbound_ajax_guard();

	$channel = wi_mcp_outbound_get_channel();
	if ( empty( $channel['token'] ) ) {
		$result = wi_mcp_outbound_register();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 502 );
		}
	} else {
		$channel['enabled'] = true;
		wi_mcp_outbound_save_channel( $channel );
		wi_mcp_outbound_schedule_cron();
	}

	wp_send_json_success( array( 'state' => wi_mcp_outbound_state() ) );
}
add_action( 'wp_ajax_wi_mcp_outbound_enable', 'wi_mcp_outbound_ajax_enable' );

/**
 * Long-poll while the admin page is open: one request per call, executed and answered
 * inside the same request. The browser loop calls this again immediately, so an idle call
 * costs one waiting request and nothing else.
 *
 * @return void
 */
function wi_mcp_outbound_ajax_poll() {
	$channel = wi_mcp_outbound_ajax_guard();
	if ( empty( $channel['token'] ) || ! wi_mcp_outbound_is_enabled() ) {
		wp_send_json_error( array( 'message' => __( 'This site is not connected over the outbound channel.', 'webinar-ignition' ) ), 400 );
	}

	$wait = isset( $_POST['wait'] ) ? max( 0, min( 20, (int) $_POST['wait'] ) ) : 20; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guarded above.
	$item = wi_mcp_outbound_poll_once( $wait );

	if ( is_wp_error( $item ) ) {
		wp_send_json_error( array( 'message' => $item->get_error_message() ), 502 );
	}
	if ( ! $item ) {
		wp_send_json_success( array( 'idle' => true ) );
	}

	$reply = wi_mcp_outbound_execute( $item['payload'] );
	$sent  = wi_mcp_outbound_submit_result( $item['id'], $reply );

	wp_send_json_success(
		array(
			'served' => (string) $item['id'],
			'sent'   => (bool) $sent,
		)
	);
}
add_action( 'wp_ajax_wi_mcp_outbound_poll', 'wi_mcp_outbound_ajax_poll' );

/* -------------------------------------------------------------------------
 * Admin page: WebinarIgnition → AI connection
 * ---------------------------------------------------------------------- */

/**
 * Register the page right after the other WebinarIgnition entries.
 *
 * @return void
 */
function wi_mcp_outbound_admin_menu() {
	// Label seit 2026-10-26 "Build with AI" (Tobias): der Bildschirm ist kein Anhang der
	// Technik mehr, sondern der Ort, an dem ein gebautes Webinar entsteht. Der Slug bleibt
	// `webinarignition_mcp_outbound`, damit kein bestehender Link bricht.
	add_submenu_page(
		'webinarignition-dashboard',
		__( 'Build with AI', 'webinar-ignition' ),
		__( 'Build with AI', 'webinar-ignition' ),
		'manage_options',
		'webinarignition_mcp_outbound',
		'wi_mcp_outbound_render_page'
	);
}
add_action( 'admin_menu', 'wi_mcp_outbound_admin_menu', 20 );

/**
 * „Don’t show again" für den KI-Hinweis im Webinar-Dashboard (2026-10-20).
 *
 * Der Hinweis selbst steht in UI/webinars-list.php. Er verschwindet dauerhaft für den
 * angemeldeten Nutzer — User-Meta, kein Cookie, damit es auf jedem Gerät gilt, sobald der
 * Nutzer dort angemeldet ist.
 *
 * @return void
 */
function wi_mcp_hint_dismiss() {
	if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'webinar-ignition' ), 403 );
	}
	check_admin_referer( 'wi_mcp_hint_dismiss' );
	update_user_meta( get_current_user_id(), 'wi_mcp_hint_dismissed', 1 );
	wp_safe_redirect( admin_url( 'admin.php?page=webinarignition-dashboard' ) );
	exit;
}
add_action( 'admin_post_wi_mcp_hint_dismiss', 'wi_mcp_hint_dismiss' );


/**
 * Human sentence for "how long ago".
 *
 * @param int $timestamp Unix time.
 * @return string
 */
function wi_mcp_outbound_ago( $timestamp ) {
	$timestamp = (int) $timestamp;
	if ( $timestamp <= 0 ) {
		return '—';
	}
	$diff = time() - $timestamp;
	if ( $diff < 5 ) {
		return __( 'just now', 'webinar-ignition' );
	}
	/* translators: %d: number of minutes */
	return sprintf( __( '%d min ago', 'webinar-ignition' ), (int) floor( $diff / 60 ) );
}

/**
 * The admin page. It carries the interactive poller; the settings section reuses the same
 * panel without the loop.
 *
 * @return void
 */
function wi_mcp_outbound_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Build with AI', 'webinar-ignition' ); ?></h1>

		<?php
		/* Die Einladung steht VOR der Technik (Tobias 2026-10-20: eigener Kanal, 1000+
		 * Installationen, die diesen Bildschirm sehen). Bis heute erklärte die Seite nur den
		 * Notweg („von innen nach außen") — wer hier ankam, suchte eine Verbindung und fand
		 * Technik. Jetzt steht zuerst, wozu das gut ist, und darunter die Handgriffe in
		 * Claude und ChatGPT. Die Adresse trägt ?src=plugin, damit der Kanal in
		 * /api/stats/sources messbar ist (AGENTS: jeder ausgehende Link trägt Tracking).
		 *
		 * Drei Wege, ein Ziel (Tobias 2026-10-26): MCP (ChatGPT), MCP (Claude) und der
		 * Frontend-Agent auf dieser Installation. Dazu der fertige Satz mit der EIGENEN
		 * Adresse dieses Betriebs, damit niemand sie abschreiben muss — der Grund, warum
		 * viele Installationen diesen Bildschirm sehen und dann nichts passiert.
		 */
		$wi_channel    = 'plugin';
		$wi_invite_url = 'https://mcp.webinarignition.com/?utm_source=' . $wi_channel
			. '&utm_medium=wp_admin&utm_campaign=mcp&src=' . $wi_channel;
		// Ein-Klick in Claude: der Dialog "Connector hinzufügen" öffnet sich mit Namen und
		// Adresse vorausgefüllt (claude.com/docs/connectors/building/directory-vs-custom,
		// gelesen 2026-10-19). Für ChatGPT gibt es keinen solchen Deep-Link — dort führt der
		// Knopf auf die Plugins-Seite, und die drei Schritte stehen daneben.
		$wi_claude_link = 'https://claude.ai/customize/connectors?modal=add-custom-connector'
			. '&connectorName=WebinarIgnition'
			. '&connectorUrl=' . rawurlencode( $wi_invite_url );
		// Der Frontend-Agent dieser Installation: derselbe Chat, ohne Connector, ohne Konto.
		$wi_agent_link = add_query_arg(
			array(
				'utm_source'   => $wi_channel,
				'utm_medium'   => 'wp_admin',
				'utm_campaign' => 'frontend-agent',
				'src'          => 'plugin-tobiasai',
			),
			home_url( '/ai-webinar-writer/' )
		);
		// Der fertige Satz: die Adresse dieses Betriebs steht schon drin.
		$wi_site_host  = wp_parse_url( home_url(), PHP_URL_HOST );
		$wi_ready_line = sprintf(
			/* translators: %s: the host of this site. */
			__( 'Build a webinar on my site %s: ask me for the topic, the audience and the date, then write the texts, the registration page and the room. Change nothing before I say yes.', 'webinar-ignition' ),
			$wi_site_host
		);
		?>
		<div style="max-width:760px;margin:16px 0 24px;padding:16px 18px;border:1px solid #dcdcde;border-left:4px solid #5fa426;background:#f6fbf2">
			<h2 style="margin:0 0 6px;font-size:16px"><?php esc_html_e( 'Your AI helps you build the webinar, step by step.', 'webinar-ignition' ); ?></h2>
			<p style="margin:0 0 12px">
				<?php esc_html_e( 'Claude and ChatGPT can plan your webinar with you and set it up here, in your own words, nothing to copy into a form. The third button does the same on this site, without any connector.', 'webinar-ignition' ); ?>
			</p>
			<p style="margin:0 0 12px">
				<a href="<?php echo esc_url( $wi_claude_link ); ?>" target="_blank" rel="noopener" class="button button-primary"><?php esc_html_e( 'Connect in Claude', 'webinar-ignition' ); ?></a>
				<a href="https://chatgpt.com/plugins" target="_blank" rel="noopener" class="button"><?php esc_html_e( 'Connect in ChatGPT', 'webinar-ignition' ); ?></a>
				<a href="<?php echo esc_url( $wi_agent_link ); ?>" target="_blank" rel="noopener" class="button"><?php esc_html_e( 'Start here now (Tobias AI)', 'webinar-ignition' ); ?></a>
			</p>
			<p style="margin:0 0 6px">
				<?php esc_html_e( 'Then send this sentence in the chat:', 'webinar-ignition' ); ?>
			</p>
			<p style="margin:0 0 12px">
				<code style="display:block;font-size:13px;padding:8px 10px;background:#fff;border:1px solid #dcdcde;line-height:1.5"><?php echo esc_html( $wi_ready_line ); ?></code>
			</p>
			<p style="margin:0 0 12px">
				<?php esc_html_e( 'Or paste this address into your assistant:', 'webinar-ignition' ); ?>
				<code style="font-size:13px;padding:4px 6px;background:#fff;border:1px solid #dcdcde"><?php echo esc_html( $wi_invite_url ); ?></code>
			</p>
			<ol style="margin:0 0 10px 18px;line-height:1.6">
				<li><?php esc_html_e( 'Claude: the button opens "Add custom connector" with name and address already filled in, just save.', 'webinar-ignition' ); ?></li>
				<li><?php esc_html_e( 'ChatGPT: Plugins → Add custom MCP server → name it WebinarIgnition → paste the address → authentication "No authentication" → create.', 'webinar-ignition' ); ?></li>
				<li><?php esc_html_e( 'Then tell it what you are good at. It asks the rest and helps you build the webinar, right here on your site.', 'webinar-ignition' ); ?></li>
			</ol>
			<p class="description" style="margin:0 0 8px">
				<?php esc_html_e( 'Claude asks for permission once per tool and remembers it. To stop the questions for good, set the group to "Always allow" in the connector settings; after an update the new tools ask once.', 'webinar-ignition' ); ?>
			</p>
			<p class="description" style="margin:0">
				<?php esc_html_e( 'Nothing on this site is created, changed or deleted without your OK: the first write happens only after you approve a connect link in your own browser. No password is ever sent to the AI.', 'webinar-ignition' ); ?>
			</p>
		</div>

		<p style="max-width:720px">
			<?php esc_html_e( 'When a bot wall or a firewall blocks incoming requests to /wp-json, this site can poll the connector itself instead. That is the outbound connection, and it now lives in the settings, where all the other connections are.', 'webinar-ignition' ); ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=webinarignition_settings' ) ); ?>"><?php esc_html_e( 'Open the settings', 'webinar-ignition' ); ?></a>
		</p>

		<?php
		/* Der technische Aufbau bleibt erreichbar, aber nicht mehr im Weg: das Panel steht
		 * absichtlich hier UND in den Einstellungen, damit ein bereits angefangener
		 * Outbound-Lauf nicht abbricht, wenn jemand nur den Knopf sucht. */
		?>
		<details style="max-width:760px;margin:8px 0 0">
			<summary style="cursor:pointer"><?php esc_html_e( 'Technical: connect from the inside out', 'webinar-ignition' ); ?></summary>
			<p>
				<?php esc_html_e( 'The site then polls the connector itself; nothing has to reach this site from outside.', 'webinar-ignition' ); ?>
			</p>

			<?php wi_mcp_outbound_render_panel( 'wi-mcp-outbound', true ); ?>

			<p class="description" style="max-width:720px">
				<?php esc_html_e( 'The connection stays until you disable or disconnect it, or deactivate the plugin. While this page is open it serves commands immediately. When it is closed, a WordPress scheduled task checks once a minute and reconnects by itself if the connector ever forgets this site.', 'webinar-ignition' ); ?>
			</p>
		</details>
	</div>
	<?php
}

/**
 * The named panel in the WebinarIgnition general settings: the same state and the same
 * buttons, reachable from the normal settings (Tobias 2026-09-13).
 *
 * @return void
 */
function wi_mcp_outbound_render_connection_section() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	?>
	<h4 style="margin-top:45px; margin-bottom:10px; font-weight:bold;"><?php esc_html_e( 'Connection', 'webinar-ignition' ); ?></h4>
	<p class="description" style="max-width:720px">
		<?php esc_html_e( 'The AI connector (MCP) connection for this site. It stays connected until you disable it here or deactivate the plugin — a restart of the connector no longer breaks it, the site reconnects on its own. The full view with the live poller is under WebinarIgnition → AI connection.', 'webinar-ignition' ); ?>
	</p>
	<?php wi_mcp_outbound_render_panel( 'wi-mcp-outbound-settings', false ); ?>
	<?php
}

/**
 * The shared state table + Enable/Disable/Disconnect buttons, used by both screens.
 *
 * @param string $prefix    HTML id prefix, so the same script can drive one panel per page.
 * @param bool   $with_loop Whether to run the interactive long-poll loop (full page only).
 * @return void
 */
function wi_mcp_outbound_render_panel( $prefix, $with_loop = false ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$prefix  = preg_replace( '/[^a-z0-9\-]/', '', strtolower( (string) $prefix ) );
	$state   = wi_mcp_outbound_state();
	$nonce   = wp_create_nonce( 'wi_mcp_outbound' );
	$ajax    = admin_url( 'admin-ajax.php' );
	$strings = array(
		'connected' => __( 'Connected (outbound)', 'webinar-ignition' ),
		'paused'    => __( 'Connected — paused', 'webinar-ignition' ),
		'off'       => __( 'Not connected', 'webinar-ignition' ),
		'justnow'   => __( 'just now', 'webinar-ignition' ),
		'failed'    => __( 'The connection could not be updated.', 'webinar-ignition' ),
	);
	$id      = static function ( $suffix ) use ( $prefix ) {
		return $prefix . '-' . $suffix;
	};
	?>
	<table class="widefat striped" style="max-width:720px;margin:16px 0">
		<tbody>
			<tr>
				<td><strong><?php esc_html_e( 'Status', 'webinar-ignition' ); ?></strong></td>
				<td id="<?php echo esc_attr( $id( 'status' ) ); ?>"><?php echo esc_html( wi_mcp_outbound_state_label( $state ) ); ?></td>
			</tr>
			<tr>
				<td><strong><?php esc_html_e( 'MCP server', 'webinar-ignition' ); ?></strong></td>
				<td><code id="<?php echo esc_attr( $id( 'server' ) ); ?>"><?php echo esc_html( $state['server'] ); ?></code></td>
			</tr>
			<tr>
				<td><strong><?php esc_html_e( 'This site', 'webinar-ignition' ); ?></strong></td>
				<td><code><?php echo esc_html( $state['site'] ); ?></code></td>
			</tr>
			<tr id="<?php echo esc_attr( $id( 'registered-row' ) ); ?>"<?php echo $state['connected'] ? '' : ' style="display:none"'; ?>>
				<td><strong><?php esc_html_e( 'Connected since', 'webinar-ignition' ); ?></strong></td>
				<td id="<?php echo esc_attr( $id( 'registered' ) ); ?>"><?php echo esc_html( wi_mcp_outbound_ago( $state['registered_at'] ) ); ?></td>
			</tr>
			<tr id="<?php echo esc_attr( $id( 'seen-row' ) ); ?>"<?php echo $state['connected'] ? '' : ' style="display:none"'; ?>>
				<td><strong><?php esc_html_e( 'Last seen', 'webinar-ignition' ); ?></strong></td>
				<td id="<?php echo esc_attr( $id( 'seen' ) ); ?>"><?php echo esc_html( wi_mcp_outbound_ago( $state['last_seen'] ) ); ?></td>
			</tr>
		</tbody>
	</table>

	<p>
		<button type="button" class="button button-primary" id="<?php echo esc_attr( $id( 'connect' ) ); ?>">
			<?php esc_html_e( 'Connect outbound', 'webinar-ignition' ); ?>
		</button>
		<button type="button" class="button button-primary" id="<?php echo esc_attr( $id( 'enable' ) ); ?>">
			<?php esc_html_e( 'Enable', 'webinar-ignition' ); ?>
		</button>
		<button type="button" class="button" id="<?php echo esc_attr( $id( 'disable' ) ); ?>">
			<?php esc_html_e( 'Disable', 'webinar-ignition' ); ?>
		</button>
		<button type="button" class="button" id="<?php echo esc_attr( $id( 'disconnect' ) ); ?>">
			<?php esc_html_e( 'Disconnect', 'webinar-ignition' ); ?>
		</button>
		<span id="<?php echo esc_attr( $id( 'note' ) ); ?>" style="margin-left:10px;color:#5c6657"></span>
	</p>

	<script>
	( function () {
		var prefix   = <?php echo wp_json_encode( $prefix ); ?>;
		var nonce    = <?php echo wp_json_encode( $nonce ); ?>;
		var ajax     = <?php echo wp_json_encode( $ajax ); ?>;
		var withLoop = <?php echo $with_loop ? 'true' : 'false'; ?>;
		var strings  = <?php echo wp_json_encode( $strings ); ?>;
		var initial  = <?php echo wp_json_encode( array( 'connected' => (bool) $state['connected'], 'enabled' => (bool) $state['enabled'], 'server' => (string) $state['server'] ) ); ?>;
		var connected = initial.connected;
		var enabled   = initial.enabled;
		var alive     = true;

		function el( s ) { return document.getElementById( prefix + '-' + s ); }
		function show( node, visible ) { if ( node ) { node.style.display = visible ? '' : 'none'; } }
		function note( text ) { var n = el( 'note' ); if ( n ) { n.textContent = text || ''; } }

		var statusEl = el( 'status' );
		var serverEl = el( 'server' );

		function apply( state ) {
			if ( state ) {
				connected = !! state.connected;
				enabled   = !! state.enabled;
				if ( serverEl && state.server ) { serverEl.textContent = state.server; }
			}
			if ( statusEl ) {
				statusEl.textContent = connected ? ( enabled ? strings.connected : strings.paused ) : strings.off;
			}
			show( el( 'connect' ), ! connected );
			show( el( 'enable' ), connected && ! enabled );
			show( el( 'disable' ), connected && enabled );
			show( el( 'disconnect' ), connected );
			show( el( 'registered-row' ), connected );
			show( el( 'seen-row' ), connected );
			if ( connected && enabled && withLoop && alive ) { loop(); }
		}

		function call( action, extra ) {
			var body = new URLSearchParams();
			body.set( 'action', action );
			body.set( 'nonce', nonce );
			if ( extra ) { Object.keys( extra ).forEach( function ( k ) { body.set( k, extra[ k ] ); } ); }
			return fetch( ajax, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString()
			} ).then( function ( r ) { return r.json(); } );
		}

		function act( action, label, markConnected ) {
			note( label );
			return call( action ).then( function ( res ) {
				if ( res && res.success ) {
					apply( res.data && res.data.state );
					if ( markConnected ) {
						var reg = el( 'registered' );
						if ( reg ) { reg.textContent = strings.justnow; }
					}
					note( '' );
					return res;
				}
				note( ( res && res.data && res.data.message ) || strings.failed );
				return res;
			} ).catch( function () { note( strings.failed ); } );
		}

		function loop() {
			if ( ! alive || ! connected || ! enabled || document.hidden ) { return; }
			call( 'wi_mcp_outbound_poll', { wait: 20 } ).then( function ( res ) {
				if ( res && res.success ) {
					if ( res.data && res.data.served ) { note( 'served ' + res.data.served ); }
					loop();
					return;
				}
				note( ( res && res.data && res.data.message ) || strings.failed );
				// A dead server: try again in a minute rather than hammering.
				setTimeout( loop, 60000 );
			} ).catch( function () { setTimeout( loop, 15000 ); } );
		}

		var connectBtn = el( 'connect' );
		var enableBtn  = el( 'enable' );
		var disableBtn = el( 'disable' );
		var offBtn     = el( 'disconnect' );

		if ( connectBtn ) { connectBtn.addEventListener( 'click', function () { act( 'wi_mcp_outbound_connect', 'connecting…', true ); } ); }
		if ( enableBtn ) { enableBtn.addEventListener( 'click', function () { act( 'wi_mcp_outbound_enable', 'enabling…', false ); } ); }
		if ( disableBtn ) { disableBtn.addEventListener( 'click', function () { act( 'wi_mcp_outbound_disable', 'disabling…', false ); } ); }
		if ( offBtn ) { offBtn.addEventListener( 'click', function () { act( 'wi_mcp_outbound_disconnect', 'disconnecting…', false ); } ); }

		document.addEventListener( 'visibilitychange', function () { if ( ! document.hidden ) { loop(); } } );
		window.addEventListener( 'beforeunload', function () { alive = false; } );

		apply( initial );
	} )();
	</script>
	<?php
}
