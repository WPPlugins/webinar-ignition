<?php
/**
 * WebinarIgnition MCP server + manifest (#A1121, #A1249).
 *
 * JSON-RPC 2.0 over POST wi/v1/agent/mcp (Streamable HTTP).
 * Tools map to WI_Capability_Kernel::invoke().
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/wi-mcp-schema.php';

/** MCP protocol version we speak. */
const WI_MCP_PROTOCOL_VERSION = '2024-11-05';

/**
 * Whether this plugin's own MCP route is served (#A2144, Tobias 2026-08-23).
 *
 * OFF by default since 4.18.95. Reasoning, so nobody flips this back without knowing:
 *
 * WordPress Core 6.9 shipped the Abilities API, and the canonical WordPress/mcp-adapter
 * turns registered abilities into MCP tools. WebinarIgnition registers there now
 * (inc/wi-abilities.php), so this route is a second door into the same room.
 *
 * It has no internal caller: the AI wizard in wp-admin calls WI_Capability_Kernel::invoke()
 * directly, never through here. A public route that can execute the kernel's tools and
 * that nobody calls is not neutral — it is attack surface. Two security holes were found
 * in exactly this area on 2026-08-03.
 *
 * It is kept, not deleted, because sites older than WordPress 6.9 have no Abilities API
 * and this is their only external path. They switch it on deliberately:
 *
 *   define( 'WI_MCP_LEGACY_ROUTE', true );          // wp-config.php
 *   add_filter( 'wi_mcp_legacy_route_enabled', '__return_true' );
 *
 * The route stays frozen at protocol 2024-11-05. New work goes into abilities.
 *
 * @return bool
 */
function wi_mcp_legacy_route_enabled() {
	$enabled = defined( 'WI_MCP_LEGACY_ROUTE' ) && WI_MCP_LEGACY_ROUTE;

	/**
	 * Filter whether the legacy wi/v1/agent/mcp route is registered.
	 *
	 * @param bool $enabled Default false.
	 */
	return (bool) apply_filters( 'wi_mcp_legacy_route_enabled', $enabled );
}

/**
 * Register MCP REST routes.
 */
function wi_mcp_register_routes() {
	if ( ! function_exists( 'wi_agent_is_enabled' ) || ! wi_agent_is_enabled() ) {
		return;
	}

	if ( ! wi_mcp_legacy_route_enabled() ) {
		// Legacy-Route AUS (Standard): statt eines stillen 404 einen klaren Hinweis auf den
		// kanonischen Weg zurückgeben — mcp.webinarignition.com bzw. die Abilities-API (WP 6.9+).
		// Kein Kernel-Zugriff, keine Daten — nur eine statische "umgezogen"-Antwort.
		register_rest_route(
			'wi/v1',
			'/agent/mcp',
			array(
				'methods'             => array( 'GET', 'POST' ),
				'callback'            => 'wi_mcp_moved_hint',
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'wi/v1',
			'/agent/mcp/manifest',
			array(
				'methods'             => 'GET',
				'callback'            => 'wi_mcp_moved_hint',
				'permission_callback' => '__return_true',
			)
		);
		return;
	}

	register_rest_route(
		'wi/v1',
		'/agent/mcp/manifest',
		array(
			'methods'             => 'GET',
			'callback'            => 'wi_mcp_manifest',
			'permission_callback' => 'wi_agent_rest_permission',
		)
	);

	register_rest_route(
		'wi/v1',
		'/agent/mcp',
		array(
			'methods'             => 'POST',
			'callback'            => 'wi_mcp_json_rpc',
			'permission_callback' => 'wi_agent_rest_permission',
		)
	);
}
add_action( 'rest_api_init', 'wi_mcp_register_routes' );

/**
 * "Umgezogen"-Hinweis für die abgeschaltete Legacy-MCP-Route.
 *
 * @return WP_REST_Response
 */
function wi_mcp_moved_hint() {
	return rest_ensure_response(
		array(
			'moved'     => true,
			// MCP-Smoke-Test (2026-09-13): Tuer-Meldungen folgen der Site-Sprache (wie die
			// Ability-/Kernel-Meldungen), statt hart Englisch zu bleiben.
			'hint'      => __( 'The WebinarIgnition MCP connector moved. Connect your AI to https://mcp.webinarignition.com instead. On WordPress 6.9+ the plugin also registers its capabilities through the Abilities API — the canonical WordPress/mcp-adapter exposes them automatically.', 'webinar-ignition' ),
			'mcpUrl'    => 'https://mcp.webinarignition.com',
			'abilities' => true,
		)
	);
}

/**
 * Legacy manifest (discovery); prefer POST /agent/mcp tools/list.
 *
 * @return WP_REST_Response
 */
function wi_mcp_manifest() {
	WI_Capability_Kernel::boot();
	$tools = wi_capability_mcp_tool_catalog();

	return rest_ensure_response(
		array(
			'name'        => 'webinarignition',
			'version'     => defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1.0.0',
			'description' => __( 'WebinarIgnition Capability Kernel. Full MCP: POST wi/v1/agent/mcp (JSON-RPC). Direct HTTP: POST wi/v1/agent/invoke.', 'webinar-ignition' ),
			'protocol'    => WI_MCP_PROTOCOL_VERSION,
			'mcpUrl'      => esc_url_raw( rest_url( 'wi/v1/agent/mcp' ) ),
			'invokeUrl'   => esc_url_raw( rest_url( 'wi/v1/agent/invoke' ) ),
			'auth'        => array(
				'type'        => 'basic',
				'description' => __( 'WordPress Application Password for a manage_options user.', 'webinar-ignition' ),
			),
			'tools'       => $tools,
		)
	);
}

/**
 * JSON-RPC entry (single object or batch array).
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function wi_mcp_json_rpc( WP_REST_Request $request ) {
	// P9 (Tobias 2026-08-29): hier stand dieselbe Einwilligungs-Sperre wie im
	// wp-admin-Weg — und genau das war das Problem. Wer den Assistenten ueber
	// seine eigene KI ansprach, lief gegen ein 403 fuer ein Haekchen, das er nur
	// im Backend setzen konnte. Der Aufruf bleibt stehen (er meldet jetzt immer
	// true), damit ein spaeteres Tor wieder EINEN Ort hat und nicht zwei.
	$gate = wi_agent_require_learn_consent();
	if ( is_wp_error( $gate ) ) {
		return $gate;
	}

	$params = $request->get_json_params();
	if ( null === $params ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$raw = file_get_contents( 'php://input' );
		if ( is_string( $raw ) && '' !== trim( $raw ) ) {
			$params = json_decode( $raw, true );
		}
	}

	if ( ! is_array( $params ) ) {
		return wi_mcp_json_rpc_error_response( null, -32700, __( 'Parse error', 'webinar-ignition' ) );
	}

	if ( wi_mcp_is_assoc_rpc( $params ) ) {
		return wi_mcp_dispatch_rpc( $params );
	}

	$responses = array();
	foreach ( $params as $msg ) {
		if ( ! is_array( $msg ) ) {
			$responses[] = wi_mcp_rpc_error( null, -32600, __( 'Invalid Request', 'webinar-ignition' ) );
			continue;
		}
		$one = wi_mcp_dispatch_rpc( $msg, true );
		if ( null !== $one ) {
			$responses[] = $one;
		}
	}
	return rest_ensure_response( $responses );
}

/**
 * @param array<string,mixed> $msg RPC message.
 * @param bool                $batch Return array item instead of response.
 * @return array<string,mixed>|WP_REST_Response|null
 */
function wi_mcp_dispatch_rpc( array $msg, $batch = false ) {
	if ( empty( $msg['jsonrpc'] ) || '2.0' !== (string) $msg['jsonrpc'] ) {
		$err = wi_mcp_rpc_error( isset( $msg['id'] ) ? $msg['id'] : null, -32600, __( 'Invalid Request', 'webinar-ignition' ) );
		return $batch ? $err : wi_mcp_json_rpc_error_response( isset( $msg['id'] ) ? $msg['id'] : null, -32600, __( 'Invalid Request', 'webinar-ignition' ) );
	}

	$method = isset( $msg['method'] ) ? (string) $msg['method'] : '';
	$id     = array_key_exists( 'id', $msg ) ? $msg['id'] : null;
	$params = isset( $msg['params'] ) && is_array( $msg['params'] ) ? $msg['params'] : array();

	// Notifications (no id) — no response body.
	if ( null === $id && '' !== $method ) {
		return null;
	}

	if ( '' === $method ) {
		$err = wi_mcp_rpc_error( $id, -32600, __( 'Invalid Request', 'webinar-ignition' ) );
		return $batch ? $err : wi_mcp_json_rpc_error_response( $id, -32600, __( 'Invalid Request', 'webinar-ignition' ) );
	}

	switch ( $method ) {
		case 'initialize':
			$result = wi_mcp_handle_initialize( $params );
			break;
		case 'ping':
			// MCP-Smoke-Test (2026-09-13): leeres PHP-Array -> [] im JSON; (object) -> {}.
			$result = (object) array();
			break;
		case 'tools/list':
			$result = array( 'tools' => wi_capability_mcp_tool_catalog() );
			break;
		case 'tools/call':
			$result = wi_mcp_handle_tools_call( $params );
			if ( is_wp_error( $result ) ) {
				$err = wi_mcp_rpc_error( $id, -32000, $result->get_error_message() );
				return $batch ? $err : wi_mcp_json_rpc_error_response( $id, -32000, $result->get_error_message() );
			}
			break;
		default:
			$err = wi_mcp_rpc_error( $id, -32601, sprintf( __( 'Method not found: %s', 'webinar-ignition' ), $method ) );
			return $batch ? $err : wi_mcp_json_rpc_error_response( $id, -32601, sprintf( __( 'Method not found: %s', 'webinar-ignition' ), $method ) );
	}

	$ok = wi_mcp_rpc_result( $id, $result );
	return $batch ? $ok : rest_ensure_response( $ok );
}

/**
 * Katalog-Stempel für den MCP (Tobias 2026-08-31): damit eine KI, die sich die Tool-Beschreibungen
 * gemerkt hat, erkennt, WANN sich der Katalog geändert hat und ihn neu einliest — das Analogon zum
 * `?ver=<filemtime>`-Cache-Busting der JS-Dateien im Plugin.
 *
 * @return array{fingerprint:string,version:string,updated_at:string}
 */
function wi_mcp_catalog_stamp() {
	$hash_input = '';
	if ( class_exists( 'WI_Capability_Kernel' ) ) {
		foreach ( WI_Capability_Kernel::list_tools() as $tool ) {
			$hash_input .= ( isset( $tool['name'] ) ? $tool['name'] : '' ) . "\n"
				. ( isset( $tool['description'] ) ? $tool['description'] : '' ) . "\n"
				. wp_json_encode( isset( $tool['args'] ) ? $tool['args'] : array() ) . "\n";
		}
	}
	// Fingerprint ändert sich NUR, wenn sich der Katalog (Namen/Beschreibungen/Args) ändert —
	// das ist das eigentliche „neu einlesen"-Signal, nicht die Plugin-Version.
	$mtime = file_exists( WEBINARIGNITION_PATH . 'inc/wi-capability-kernel.php' )
		? filemtime( WEBINARIGNITION_PATH . 'inc/wi-capability-kernel.php' )
		: time();
	return array(
		'fingerprint' => md5( $hash_input ),
		'version'     => defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1.0.0',
		'updated_at'  => gmdate( 'c', $mtime ),
	);
}

/**
 * @param array<string,mixed> $params Init params.
 * @return array<string,mixed>
 */
function wi_mcp_handle_initialize( array $params ) {
	$client_version = isset( $params['protocolVersion'] ) ? (string) $params['protocolVersion'] : '';
	if ( '' !== $client_version && WI_MCP_PROTOCOL_VERSION !== $client_version ) {
		// Accept client version when close; report ours as canonical.
	}

	return array(
		'protocolVersion' => WI_MCP_PROTOCOL_VERSION,
		'capabilities'    => array(
			'tools' => array(
				'listChanged' => false,
			),
		),
		'serverInfo'      => array(
			'name'    => 'webinarignition',
			'version' => defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1.0.0',
		),
		// Katalog-Versionierung: Fingerprint (ändert sich nur bei Katalog-Änderung) + Version +
		// UTC-Zeitstempel. Die KI soll bei neuem Fingerprint die Tool-Beschreibungen neu einlesen.
		'catalog'         => wi_mcp_catalog_stamp(),
		// Changelog/Conventions-Hinweis (Report-Befund #2): damit eine KI, die sich einen alten
		// Feldnamen gemerkt hat, beim Wiederverbinden merkt, dass sich die Konvention geändert
		// hat. Kurz halten — ein Satz, der sich nur bei echten Umbenennungen ändert.
		'notes'           => 'Convention (2026-08-31): live-room CTAs are created/edited with the "cta" field on configure/improve-webinar (sub-key "response" = body, "content" is an alias); "commerce" is only the checkout-iframe preset. Email texts+timing via "mail_edits". Embedded/YouTube video via "video_source". Convention (2026-10-14): a DATE/TIME change goes through wi_configure_webinar (start_date/start_time/start_timezone) — never through wi_improve_webinar, which re-writes the journey copy; the answer names every place the changed fact shows ("affected_places_line"). Re-writing texts is a choice, not a side effect: wi_regenerate_texts takes the checklist (registration, mails; "all" = both) and writes NOTHING without confirm:true. The thank-you page, the webinar title and the room text are campaign fields (wi_update_settings thankyou_headline/thankyou_subheadline/title, wi_configure_webinar ty_settings/webinar_info_settings), not checklist parts. The thank-you page\'s fixed date text is checked with wi_check_thankyou_date and repaired with wi_sync_thankyou_date (confirm:true). One note line of the conversation ledger is replaced or struck with wi_replace_text target "notes" (empty value deletes it; without a ledger the call refuses).',
		'instructions'    => 'Use tools/call for each capability. Writes with scope control need human confirmation in the host. Auth: WordPress Application Password (Basic).',
	);
}

/**
 * @param array<string,mixed> $params tools/call params.
 * @return array<string,mixed>|WP_Error
 */
function wi_mcp_handle_tools_call( array $params ) {
	$name = isset( $params['name'] ) ? sanitize_key( (string) $params['name'] ) : '';
	if ( '' === $name ) {
		return new WP_Error( 'wi_mcp_tool', 'tools/call requires name.' );
	}

	$arguments = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : array();

	WI_Capability_Kernel::boot();

	// #internal-door (Tobias 2026-09-13): an internal orchestrator tool (wi_preview_plan,
	// wi_apply_plan, wi_quick_create, wi_agent_pending_texts) is hidden from tools/list, so it
	// must not be callable by name either — otherwise a client that guesses the name reaches the
	// orchestration the catalog deliberately keeps off this door. Same "Unknown tool" answer as a
	// name that does not exist, so this door never advertises what it hides. The REST /invoke door
	// stays open for the Mini-Agent on purpose.
	if ( method_exists( 'WI_Capability_Kernel', 'is_internal_tool' ) && WI_Capability_Kernel::is_internal_tool( $name ) ) {
		return new WP_Error( 'wi_mcp_tool', sprintf( 'Unknown tool: %s', $name ) );
	}

	// #Axxx (2026-08-03, security audit): needs_confirm enforcement lives in
	// WI_Capability_Kernel::invoke() — one choke-point, not this adapter as well.

	// KEIN BAU OHNE JA — AUCH HIER (P10, Tobias 2026-08-29: "eine Wahrheit").
	//
	// Bisher war das Tor bewusst nur im wp-admin-Weg scharf, mit der Begruendung, ein
	// aeusserer Client koenne keine Textvorschau zeigen. Das stimmt nicht: der Halt gibt
	// die geschriebenen Texte samt Kennung zurueck (`texts_approval_required`), der
	// Client zeigt sie dem Gastgeber wie jede andere Antwort, und dessen Ja reist als
	// `approved_texts` zurueck. Genau dafuer ist die Kennung gebaut.
	//
	// Ohne das Tor gab es zwei Wahrheiten: derselbe Gastgeber sah seine Texte, wenn er
	// im Backend baute, und bekam ein fertiges Webinar ohne Rueckfrage, wenn er dieselbe
	// Sache ueber seine eigene KI baute. Ein Werkzeug, das je nach Tuer anders handelt,
	// ist kein Werkzeug, dem man traut.
	WI_Capability_Kernel::set_require_text_approval( true );
	// Split build (2026-10-25): same arming as the site's own MCP door, so a client that
	// arrives through WordPress's MCP adapter waits seconds instead of a minute too.
	$wi_defer_build = function_exists( 'wi_mcp_server_is_build_ability' ) && wi_mcp_server_is_build_ability( $name );
	if ( $wi_defer_build ) {
		WI_Capability_Kernel::set_defer_build( true );
	}
	$result = WI_Capability_Kernel::invoke( $name, $arguments );
	if ( $wi_defer_build ) {
		WI_Capability_Kernel::set_defer_build( false );
	}
	WI_Capability_Kernel::set_require_text_approval( false );

	if ( function_exists( 'wi_agent_learn_emit' ) ) {
		// #A1342: same gap the apply funnel had, found while checking every emitter instead of only
		// the reported one. A tool call from an outside client (Claude Desktop, ChatGPT) that fails
		// recorded "mcp_invoke_error" and nothing else — the reason the kernel returned was thrown
		// away one line before it was needed. Only set on failure, same contract as #0j2.
		// E-095: an outside client can run into the same held create as the in-plugin routes — no
		// presenter name is known yet, so #A1512 asks instead of building. Same reading and same
		// marker as the two emitters in inc/wi-agent-rest.php, guarded like every other helper
		// borrowed from that file here.
		$mcp_held  = function_exists( 'wi_agent_learn_held_for_host_name' ) && wi_agent_learn_held_for_host_name( $result );
		$mcp_extra = array(
			'tools'   => array( $name ),
			'summary' => ! empty( $result['ok'] ) ? 'mcp_invoke_ok' : ( $mcp_held ? 'held_for_host_name' : 'mcp_invoke_error' ),
		);
		if ( empty( $result['ok'] ) && ! $mcp_held ) {
			// #A1343: shared reading — a step that threw names itself in debug_reason.
			$mcp_reason = function_exists( 'wi_agent_learn_reason_from_result' ) ? wi_agent_learn_reason_from_result( $result ) : '';
			if ( '' === $mcp_reason && is_array( $result ) && ! empty( $result['code'] ) ) {
				$mcp_reason = (string) $result['code'];
			}
			$mcp_extra['error_code'] = ( '' !== $mcp_reason ) ? $mcp_reason : 'unknown';
			// E-003 continuation: an outside client (Claude Desktop, ChatGPT) is the one caller we
			// can never ask what it was doing, so the context has to travel with the failure. Same
			// helpers and same allow-list as the in-plugin build routes.
			if ( function_exists( 'wi_agent_learn_attach_error_context' ) && function_exists( 'wi_agent_error_report_facts_from_plan' ) ) {
				$mcp_plan  = ( isset( $arguments['plan'] ) && is_array( $arguments['plan'] ) ) ? $arguments['plan'] : array( 'steps' => array( array( 'args' => is_array( $arguments ) ? $arguments : array() ) ) );
				$mcp_extra = wi_agent_learn_attach_error_context( $mcp_extra, wi_agent_error_report_facts_from_plan( $mcp_plan ) );
			}
		}
		wi_agent_learn_emit( 'agent_mcp_invoke', $mcp_extra );
	}

	$text = wp_json_encode( $result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	if ( ! is_string( $text ) ) {
		$text = '{}';
	}

	return array(
		'content' => array(
			array(
				'type' => 'text',
				'text' => $text,
			),
		),
		'isError' => empty( $result['ok'] ),
	);
}

/**
 * @param mixed  $id    Request id.
 * @param mixed  $result Result payload.
 * @return array<string,mixed>
 */
function wi_mcp_rpc_result( $id, $result ) {
	return array(
		'jsonrpc' => '2.0',
		'id'      => $id,
		'result'  => $result,
	);
}

/**
 * @param mixed  $id      Request id.
 * @param int    $code    Error code.
 * @param string $message Message.
 * @return array<string,mixed>
 */
function wi_mcp_rpc_error( $id, $code, $message ) {
	return array(
		'jsonrpc' => '2.0',
		'id'      => $id,
		'error'   => array(
			'code'    => (int) $code,
			'message' => (string) $message,
		),
	);
}

/**
 * @param mixed  $id      Request id.
 * @param int    $code    Error code.
 * @param string $message Message.
 * @return WP_REST_Response
 */
function wi_mcp_json_rpc_error_response( $id, $code, $message ) {
	return rest_ensure_response( wi_mcp_rpc_error( $id, $code, $message ) );
}

/**
 * @param array<mixed> $arr RPC batch candidate.
 * @return bool
 */
function wi_mcp_is_assoc_rpc( array $arr ) {
	return isset( $arr['jsonrpc'] ) || isset( $arr['method'] );
}
