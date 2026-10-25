<?php
/**
 * WebinarIgnition — MCP resource server (P1a).
 *
 * POST /wp-json/wi-mcp/v1/mcp — JSON-RPC 2.0 over Streamable HTTP, protocol
 * version 2025-06-18, authenticated with an OAuth bearer token issued by this
 * same site (inc/wi-oauth-server.php).
 *
 * This is a second door next to inc/wi-mcp-adapter.php, and that is deliberate,
 * not an oversight. The old route speaks 2024-11-05, authenticates with a
 * WordPress Application Password, and has been off by default since 4.18.95
 * (#A2144). It stays exactly as it is — frozen, untouched, still available to
 * anyone who switches it on. Everything new lives here.
 *
 * Where the tools come from, in order:
 *
 *   1. Registered WordPress abilities (Core 6.9+) named webinarignition/* with
 *      meta.public === true. This is the canonical list: one place declares what
 *      WebinarIgnition can do, and both the WordPress mcp-adapter and this
 *      endpoint read it. No second catalogue to keep in sync.
 *   2. Where the Abilities API does not exist, the Capability Kernel registry.
 *      Roughly a quarter of live sites run cores older than 6.9, and an endpoint
 *      that answers "no tools" on those would be useless precisely where the
 *      built-in alternative is missing.
 *
 * Two locks, same as the adapter: the bearer token gets the caller in, and every
 * ability's own permission_callback plus the kernel's manage_options and scope
 * checks decide what they may actually run.
 *
 * PHP 7.4 compatible.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/wi-oauth-server.php';

/**
 * The MCP protocol version this endpoint speaks.
 */
if ( ! defined( 'WI_MCP_SERVER_PROTOCOL_VERSION' ) ) {
	define( 'WI_MCP_SERVER_PROTOCOL_VERSION', '2025-06-18' );
}

/**
 * The ability namespace whose entries are offered as MCP tools.
 */
if ( ! defined( 'WI_MCP_ABILITY_PREFIX' ) ) {
	define( 'WI_MCP_ABILITY_PREFIX', 'webinarignition/' );
}

/**
 * Is the MCP endpoint served on this site?
 *
 * ON by default, unlike the legacy route. Tobias decided that explicitly: the
 * point of this work is that a host can connect their AI client and build a
 * webinar without walking into wp-admin, and an endpoint that has to be switched
 * on in wp-config first is an endpoint nobody finds.
 *
 * A host who wants it gone has one constant and one filter, the same shape as
 * wi_mcp_legacy_route_enabled():
 *
 *   define( 'WI_MCP_SERVER_DISABLE', true );          // wp-config.php
 *   add_filter( 'wi_mcp_server_enabled', '__return_false' );
 *
 * @return bool
 */
function wi_mcp_server_enabled() {
	$enabled = true;
	if ( defined( 'WI_MCP_SERVER_DISABLE' ) && WI_MCP_SERVER_DISABLE ) {
		$enabled = false;
	}

	/**
	 * Filter whether the wi-mcp/v1/mcp endpoint is registered.
	 *
	 * @param bool $enabled Default true.
	 */
	return (bool) apply_filters( 'wi_mcp_server_enabled', $enabled );
}

/**
 * Register the MCP endpoint.
 *
 * @return void
 */
function wi_mcp_server_register_route() {
	if ( ! wi_mcp_server_enabled() ) {
		return;
	}

	register_rest_route(
		WI_MCP_REST_NAMESPACE,
		'/mcp',
		array(
			'methods'             => 'POST',
			'callback'            => 'wi_mcp_server_handle',
			'permission_callback' => 'wi_mcp_server_permission',
		)
	);
}
add_action( 'rest_api_init', 'wi_mcp_server_register_route' );

/**
 * Lock one: a valid bearer token issued by this site, for this endpoint.
 *
 * wi_oauth_authenticate_bearer() also sets the current WordPress user, so every
 * current_user_can() further down is a real check against a real account.
 *
 * @return true|WP_Error
 */
function wi_mcp_server_permission() {
	return wi_oauth_authenticate_bearer();
}

/* -------------------------------------------------------------------------
 * Tool catalogue
 * ---------------------------------------------------------------------- */

/**
 * A tool name MCP clients accept.
 *
 * Ability names carry a slash (webinarignition/list-webinars) and MCP clients
 * commonly restrict tool names to letters, digits, underscore and hyphen —
 * Claude rejects the slash outright. Underscores throughout, and
 * wi_mcp_server_ability_for_tool() maps back, so the ability register stays the
 * single source of truth and the client still gets a name it can use.
 *
 * @param string $ability_name Ability name.
 * @return string
 */
function wi_mcp_server_tool_name( $ability_name ) {
	return str_replace( array( '/', '-', '.' ), '_', (string) $ability_name );
}

/**
 * Every WebinarIgnition ability that is meant to be public.
 *
 * @return array<string,object> Ability name => WP_Ability.
 */
function wi_mcp_server_public_abilities() {
	if ( ! function_exists( 'wp_get_abilities' ) ) {
		return array();
	}

	$out = array();
	foreach ( wp_get_abilities() as $key => $ability ) {
		if ( ! is_object( $ability ) || ! method_exists( $ability, 'get_meta' ) || ! method_exists( $ability, 'get_name' ) ) {
			continue;
		}

		// The name comes from the object, not from the array key. The registry
		// is documented as keyed by name, but reading it from the ability is
		// true either way and costs nothing.
		$name = (string) $ability->get_name();
		if ( '' === $name ) {
			$name = (string) $key;
		}

		if ( 0 !== strpos( $name, WI_MCP_ABILITY_PREFIX ) ) {
			continue;
		}

		$meta = $ability->get_meta();
		$meta = is_array( $meta ) ? $meta : array();

		// Opt-in, strictly. An ability without meta.public stays internal, so a
		// future ability is never exposed to the internet by forgetting a flag.
		if ( ! isset( $meta['public'] ) || true !== $meta['public'] ) {
			continue;
		}

		$out[ $name ] = $ability;
	}

	return $out;
}

/**
 * Keep a tool description inside the host clients' hard limit.
 *
 * OpenAI/ChatGPT rejects the WHOLE connector with HTTP 400 when a single description in
 * tools/list is longer than 1024 bytes. Many kernel descriptions (plus the shared module
 * block the abilities door appends) are far longer, so every catalogue entry passes through
 * here. The budget is measured in BYTES, not characters: the host limit is bytes, and a
 * multi-byte umlaut would otherwise slip past a character count. The cut prefers a paragraph
 * break, then a sentence end, then a word break — all ASCII — so it never lands inside a
 * multi-byte character and the result stays valid UTF-8.
 *
 * @param string $text Description as produced by the ability/kernel.
 * @param int    $max  Byte limit; defaults to the 1024 that broke the connector.
 * @return string Unchanged when already short enough, otherwise shortened with a marker.
 */
function wi_mcp_server_trim_description( $text, $max = 1024 ) {
	$text = (string) $text;
	$max  = (int) $max;
	if ( $max < 1 || '' === $text || strlen( $text ) <= $max ) {
		return $text;
	}

	$marker = "\n\n… (shortened for the tool list)";
	$budget = $max - strlen( $marker );
	if ( $budget < 1 ) {
		$budget = 1;
	}

	$cut = substr( $text, 0, $budget );

	// Last paragraph break first, then the last full sentence, then a word break. If a
	// boundary sits too close to the start it would throw away most of the text, so fall
	// back to the word break instead.
	$end = 0;
	$nl  = strrpos( $cut, "\n" );
	if ( false !== $nl ) {
		$end = max( $end, $nl );
	}
	foreach ( array( '. ', '! ', '? ' ) as $sep ) {
		$pos = strrpos( $cut, $sep );
		if ( false !== $pos ) {
			$end = max( $end, $pos + 1 );
		}
	}
	if ( $end < (int) ( $budget * 0.5 ) ) {
		$sp  = strrpos( $cut, ' ' );
		$end = ( false !== $sp ) ? $sp : $budget;
	}

	$piece = rtrim( substr( $cut, 0, $end ) );
	if ( '' === $piece ) {
		$piece = rtrim( $cut );
	}

	return $piece . $marker;
}

/**
 * The tools/list payload.
 *
 * @return array<int,array<string,mixed>>
 */
function wi_mcp_server_tool_catalog() {
	$abilities = wi_mcp_server_public_abilities();

	if ( ! empty( $abilities ) ) {
		$tools = array();
		foreach ( $abilities as $name => $ability ) {
			$meta        = is_array( $ability->get_meta() ) ? $ability->get_meta() : array();
			$annotations = isset( $meta['annotations'] ) && is_array( $meta['annotations'] ) ? $meta['annotations'] : array();

			$input = $ability->get_input_schema();
			if ( ! is_array( $input ) || empty( $input ) ) {
				$input = array(
					'type'       => 'object',
					'properties' => array(),
				);
			}

			$tools[] = array(
				'name'        => wi_mcp_server_tool_name( $name ),
				'title'       => (string) $ability->get_label(),
				'description' => wi_mcp_server_trim_description( (string) $ability->get_description() ),
				'inputSchema' => $input,
				'annotations' => array(
					'title' => (string) $ability->get_label(),
					// Carried over from the ability, not guessed. A writing tool
					// marked read-only would rob the host of the confirmation
					// prompt their client would otherwise show.
					'readOnlyHint'      => ! empty( $annotations['readonly'] ),
					'destructiveHint'   => ! empty( $annotations['destructive'] ),
					'idempotentHint'    => ! empty( $annotations['idempotent'] ),
					'openWorldHint'     => false,
				),
			);
		}

		return $tools;
	}

	return wi_mcp_server_kernel_catalog();
}

/**
 * Fallback catalogue for cores without the Abilities API.
 *
 * @return array<int,array<string,mixed>>
 */
function wi_mcp_server_kernel_catalog() {
	if ( ! class_exists( 'WI_Capability_Kernel' ) ) {
		return array();
	}

	// The schema helper lives in wi-mcp-schema.php, which the frozen legacy
	// adapter pulls in. That adapter is off by default, so on a site where it
	// never loads the helper would be missing here.
	if ( ! function_exists( 'wi_capability_build_tool_input_schema' ) && is_readable( __DIR__ . '/wi-mcp-schema.php' ) ) {
		require_once __DIR__ . '/wi-mcp-schema.php';
	}

	if ( ! function_exists( 'wi_capability_build_tool_input_schema' ) ) {
		return array();
	}

	WI_Capability_Kernel::boot();

	$tools = array();
	foreach ( WI_Capability_Kernel::list_tools() as $tool ) {
		// EIN KERNEL, DREI TUEREN (Tobias 2026-09-12): derselbe Filter wie ability_catalog().
		// list_tools() liefert AUCH die 'internal'-Makros (wi_preview_plan/wi_apply_plan/
		// wi_quick_create/wi_agent_pending_texts); ohne diesen Skip wuerde der Abilities-lose
		// Fallback sie als eigenstaendige MCP-Tools ausliefern. Die interne Orchestrierung gehoert
		// auf keine Tuer.
		if ( 'internal' === (string) ( isset( $tool['surface'] ) ? $tool['surface'] : '' ) ) {
			continue;
		}
		$read = ( isset( $tool['scope'] ) && 'read' === $tool['scope'] );

		$tools[] = array(
			'name'        => (string) $tool['name'],
			'title'       => (string) $tool['name'],
			// DREI TUEREN, EINE QUELLE (Tobias 2026-09-12): derselbe additive Modul-Baustein wie
			// in wi-abilities.php — auf Cores ohne Abilities API ist DIESER Katalog die MCP-Tuer.
			// Fehlt der Relay, bleibt die Beschreibung Byte fuer Byte wie vorher.
			'description' => wi_mcp_server_trim_description(
				function_exists( 'wi_abilities_description_with_modules' )
					? wi_abilities_description_with_modules( (string) $tool['description'], (string) $tool['name'] )
					: (string) $tool['description']
			),
			'inputSchema' => wi_capability_build_tool_input_schema( $tool ),
			'annotations' => array(
				'readOnlyHint'    => $read,
				'destructiveHint' => false,
				'idempotentHint'  => $read,
				'openWorldHint'   => false,
			),
		);
	}

	return $tools;
}

/**
 * Which ability does this MCP tool name mean?
 *
 * @param string $tool_name Name as the client sent it.
 * @return string Ability name, or '' when unknown.
 */
function wi_mcp_server_ability_for_tool( $tool_name ) {
	$tool_name = (string) $tool_name;

	foreach ( array_keys( wi_mcp_server_public_abilities() ) as $name ) {
		if ( hash_equals( wi_mcp_server_tool_name( $name ), $tool_name ) ) {
			return (string) $name;
		}
	}

	return '';
}

/**
 * Is this tool the one that builds a webinar on the site? (2026-10-25)
 *
 * Used to arm the split build for this single call: over an MCP door the create answers
 * after the campaign and builds its pages in the background, everywhere else it stays
 * synchronous. One predicate so both doors (ability and kernel fallback) answer the same.
 *
 * @param string $tool_name Tool name as the client sent it, or an ability name.
 * @return bool
 */
function wi_mcp_server_is_build_ability( $tool_name ) {
	$flat = wi_mcp_server_tool_name( $tool_name );
	return 'webinarignition_create_webinar' === $flat || 'wi_create_webinar' === $flat;
}

/* -------------------------------------------------------------------------
 * JSON-RPC
 * ---------------------------------------------------------------------- */

/**
 * Endpoint entry point.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function wi_mcp_server_handle( WP_REST_Request $request ) {
	$message = $request->get_json_params();

	if ( ! is_array( $message ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$raw = file_get_contents( 'php://input' );
		if ( is_string( $raw ) && '' !== trim( $raw ) ) {
			$message = json_decode( $raw, true );
		}
	}

	return wi_mcp_server_handle_message( $message );
}

/**
 * The one rule both transports use: which channel value may be written down.
 *
 * Prüfbericht 2026-10-24. Der Connector schickt `wi_channel` mit jeder Anfrage, und die Site
 * merkt sich den ERSTEN Wert dauerhaft (siehe wi_mcp_server_handle_message()). Die
 * Verbindungsadresse der Landingpage lautet `https://mcp.webinarignition.com?src=site-<vid>`;
 * `<vid>` ist eine Zufallskennung JE BESUCH und dient unserer eigenen Statistik. Kam ein
 * Gastgeber ueber die Website, war `site-a1b2c3…` der erste Wert, den die Site je sah, und
 * damit fuer immer ihr Kanal. Die Kette Kanal → Site → Einkauf zeigte dann auf eine Kennung,
 * die niemand lesen kann, statt auf `chatgpt` oder `claude`.
 *
 * Deshalb wird hier entschieden, was ein Kanal IST: nicht leer, ohne das Praefix `site-` und
 * hoechstens 32 Zeichen (so lang wie die Spalte, die den Wert spaeter traegt). Alles andere
 * ergibt '' und die Site speichert nichts. "Unbekannt" ist wahr, ein falscher Kanal ist es
 * nicht.
 *
 * @param mixed $value Rohwert aus `wi_channel`.
 * @return string Brauchbarer Kanal, oder '' wenn keiner.
 */
function wi_mcp_server_usable_channel( $value ) {
	$channel = sanitize_key( (string) $value );

	if ( '' === $channel || strlen( $channel ) > 32 ) {
		return '';
	}
	if ( 0 === strpos( $channel, 'site-' ) ) {
		return '';
	}

	return $channel;
}

/**
 * A JSON-RPC message run without HTTP — the same handler the endpoint uses.
 *
 * The outbound channel (inc/wi-mcp-outbound.php) receives requests the site polls for and
 * runs them here, so both doors execute exactly the same code. A request that arrives over
 * HTTP still goes through the bearer lock in wi_mcp_server_permission(); the outbound path
 * has its own lock (the channel token plus manage_options on the admin-ajax action).
 *
 * @param mixed $message Decoded JSON-RPC message, or anything else.
 * @return WP_REST_Response
 */
function wi_mcp_server_handle_message( $message ) {
	if ( ! is_array( $message ) ) {
		return wi_mcp_server_error(
			null,
			-32700,
			__( 'This request could not be read as JSON.', 'webinar-ignition' )
		);
	}

	// Kanal-Herkunft (Etappe 10, 2026-10-24).
	//
	// Der Connector (mcp.webinarignition.com) haengt an JEDE Anfrage `wi_channel` — den Kanal,
	// ueber den der Gastgeber gekommen ist (`?src=chatgpt`, `claude`, `smithery`, …). Bis heute
	// kannte diesen Wert nur die Statistik des Connectors; die Site erfuhr ihn nie, und im
	// Groundhogg-Feld `lead_source` stand deshalb hoechstens csv, Portal oder Email, nie der
	// Kanal. Hier wird er zum ersten Mal greifbar: der ERSTE Aufruf mit einem Wert wird
	// gemerkt, spaetere ueberschreiben ihn nicht (der Gastgeber bleibt der Kanal, ueber den er
	// wirklich kam), und ein zweiter Kanal kann den ersten nicht mehr verdraengen.
	//
	// Bewusst billig: ein Options-Lookup (autoload=false, zwischengespeichert), kein
	// Schreibvorgang pro Aufruf, keine neue Tabelle, kein Personenbezug. Leer heisst
	// nichts speichern — eine Site, die nie ueber den Connector erreicht wurde, behaelt keinen
	// erfundenen Kanal. Der Wert geht spaeter in wi-usage-insights.php / -session.php mit.
	//
	// Prüfbericht 2026-10-24: gespeichert wird nur ein Wert, der ein Kanal IST. Die
	// Landingpage gibt `?src=site-<vid>` aus (Zufallskennung je Besuch, fuer unsere eigene
	// Statistik). Ohne diese Sperre war das der erste Wert, den die Site je sah, und sie
	// behielt ihn dauerhaft (`site-a1b2c3…` statt `chatgpt`). Weil ausschliesslich der ERSTE
	// Wert zaehlt, ist ein falscher erster Wert nicht mehr zu korrigieren; deshalb steht die
	// Pruefung (wi_mcp_server_usable_channel) VOR dem Speichern und nicht danach.
	if ( ! empty( $message['wi_channel'] ) ) {
		$wi_incoming_channel = wi_mcp_server_usable_channel( $message['wi_channel'] );
		if ( '' !== $wi_incoming_channel && '' === (string) get_option( 'wi_mcp_channel', '' ) ) {
			update_option( 'wi_mcp_channel', $wi_incoming_channel, false );
		}
	}

	// MCP 2025-06-18 dropped JSON-RPC batching. A client that still sends an
	// array is told plainly rather than getting half an answer.
	if ( ! isset( $message['jsonrpc'] ) && ! isset( $message['method'] ) && isset( $message[0] ) ) {
		return wi_mcp_server_error(
			null,
			-32600,
			__( 'This server speaks MCP 2025-06-18, which sends one message per request. Please send the messages one after another.', 'webinar-ignition' )
		);
	}

	if ( ! isset( $message['jsonrpc'] ) || '2.0' !== (string) $message['jsonrpc'] ) {
		return wi_mcp_server_error(
			isset( $message['id'] ) ? $message['id'] : null,
			-32600,
			__( 'This request is not a JSON-RPC 2.0 message.', 'webinar-ignition' )
		);
	}

	$method = isset( $message['method'] ) ? (string) $message['method'] : '';
	$params = isset( $message['params'] ) && is_array( $message['params'] ) ? $message['params'] : array();
	$has_id = array_key_exists( 'id', $message );
	$id     = $has_id ? $message['id'] : null;

	// A notification carries no id and gets no body — including
	// notifications/initialized, which every client sends once.
	if ( ! $has_id ) {
		return new WP_REST_Response( null, 202 );
	}

	if ( '' === $method ) {
		return wi_mcp_server_error(
			$id,
			-32600,
			__( 'This request did not say what it wants to do.', 'webinar-ignition' )
		);
	}

	switch ( $method ) {
		case 'initialize':
			return wi_mcp_server_result( $id, wi_mcp_server_initialize( $params ) );

		case 'ping':
			// MCP-Smoke-Test (2026-09-13): ein leeres PHP-Array kodiert als [] und ist damit
			// kein gueltiges JSON-RPC-Result-Objekt. (object) erzwingt {} — protokollkonform.
			return wi_mcp_server_result( $id, (object) array() );

		case 'tools/list':
			return wi_mcp_server_result( $id, array( 'tools' => wi_mcp_server_tool_catalog() ) );

		case 'tools/call':
			return wi_mcp_server_tools_call( $id, $params );
	}

	return wi_mcp_server_error(
		$id,
		-32601,
		sprintf(
			/* translators: %s: JSON-RPC method name */
			__( 'This server does not know the request "%s". It offers initialize, tools/list, tools/call and ping.', 'webinar-ignition' ),
			$method
		)
	);
}

/**
 * Run one JSON-RPC message and return the plain reply array.
 *
 * Used by the outbound channel, which has no WP_REST_Request to hand in. The reply is the
 * JSON-RPC envelope itself ({jsonrpc, id, result|error}), exactly what a client would have
 * received over HTTP — one execution path, two transports.
 *
 * @param array<string,mixed> $message Decoded JSON-RPC message.
 * @return array<string,mixed>
 */
function wi_mcp_server_dispatch( array $message ) {
	$response = wi_mcp_server_handle_message( $message );

	if ( is_object( $response ) && method_exists( $response, 'get_data' ) ) {
		$data = $response->get_data();
		if ( is_array( $data ) ) {
			return $data;
		}
	}

	return array(
		'jsonrpc' => '2.0',
		'id'      => isset( $message['id'] ) ? $message['id'] : null,
		'error'   => array(
			'code'    => -32603,
			'message' => __( 'The webinar engine could not answer that request.', 'webinar-ignition' ),
		),
	);
}

/**
 * initialize
 *
 * @param array<string,mixed> $params Client params.
 * @return array<string,mixed>
 */
function wi_mcp_server_initialize( array $params ) {
	unset( $params );

	return array(
		'protocolVersion' => WI_MCP_SERVER_PROTOCOL_VERSION,
		'capabilities'    => array(
			'tools' => array(
				'listChanged' => false,
			),
		),
		'serverInfo'      => array(
			'name'    => 'webinarignition',
			'title'   => 'WebinarIgnition',
			'version' => defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1.0.0',
		),
		'instructions'    => __( 'Webinars on this WordPress site. Use tools/list to see what is available, then tools/call. Everything runs as the WordPress administrator who approved this connection, so anything they could click, you can do. Ask the host where they are before setting a webinar time, and never invent the name of the person presenting.', 'webinar-ignition' ),
	);
}

/**
 * tools/call
 *
 * @param mixed               $id     Request id.
 * @param array<string,mixed> $params Call params.
 * @return WP_REST_Response
 */
function wi_mcp_server_tools_call( $id, array $params ) {
	$name = isset( $params['name'] ) ? (string) $params['name'] : '';
	if ( '' === $name ) {
		return wi_mcp_server_error(
			$id,
			-32602,
			__( 'This call did not name a tool. Ask for tools/list to see what is available.', 'webinar-ignition' )
		);
	}

	$arguments = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : array();

	$ability_name = wi_mcp_server_ability_for_tool( $name );

	if ( '' !== $ability_name ) {
		return wi_mcp_server_call_ability( $id, $ability_name, $arguments );
	}

	// No such ability. Only reach for the kernel when the Abilities API is not
	// there at all — otherwise an ability deliberately kept internal could be
	// reached through its kernel tool name, which would make meta.public
	// meaningless.
	if ( ! function_exists( 'wp_get_abilities' ) ) {
		return wi_mcp_server_call_kernel( $id, $name, $arguments );
	}

	return wi_mcp_server_error(
		$id,
		-32602,
		sprintf(
			/* translators: %s: tool name the client asked for */
			__( 'There is no tool called "%s" on this site. Ask for tools/list to see the current list.', 'webinar-ignition' ),
			$name
		)
	);
}

/**
 * Run one ability and wrap the answer as MCP content.
 *
 * @param mixed               $id           Request id.
 * @param string              $ability_name Ability name.
 * @param array<string,mixed> $arguments    Input.
 * @return WP_REST_Response
 */
function wi_mcp_server_call_ability( $id, $ability_name, array $arguments ) {
	// WP < 6.9 has no Abilities API. Guard before the call, or an older site
	// fatals with "undefined function" instead of answering as a sentence.
	if ( ! function_exists( 'wp_get_ability' ) ) {
		return wi_mcp_server_error(
			$id,
			-32602,
			__( "This site's WordPress version does not provide the Abilities API (6.9+).", 'webinar-ignition' )
		);
	}

	$ability = wp_get_ability( $ability_name );
	if ( ! is_object( $ability ) ) {
		return wi_mcp_server_error(
			$id,
			-32602,
			__( 'That tool is no longer available on this site.', 'webinar-ignition' )
		);
	}

	// Lock two. The ability checks permissions itself inside execute(), and the
	// kernel behind it checks manage_options and the per-tool scope again. This
	// call is here so a refusal comes back as a sentence instead of a null.
	$allowed = $ability->check_permissions( $arguments );
	if ( true !== $allowed ) {
		$why = is_wp_error( $allowed )
			? $allowed->get_error_message()
			: __( 'The account behind this connection is not allowed to use that tool.', 'webinar-ignition' );

		return wi_mcp_server_tool_failure( $id, $why );
	}

	// Geteilter Bau (2026-10-25): ein Chat wartet nicht 46 Sekunden. Ueber diese Tuer darf
	// das Anlegen nach der Kampagne antworten und die Seiten im Hintergrund bauen; der
	// Gastgeber sieht eine Fortschrittskarte (wi_get_build_status). Andere Tueren (wp-admin,
	// Mini) bleiben unveraendert synchron, weil dort eine fertige Kampagne erwartet wird.
	$wi_defer_build = wi_mcp_server_is_build_ability( $ability_name );
	if ( $wi_defer_build && method_exists( 'WI_Capability_Kernel', 'set_defer_build' ) ) {
		WI_Capability_Kernel::set_defer_build( true );
	}

	$result = $ability->execute( $arguments );

	if ( $wi_defer_build && method_exists( 'WI_Capability_Kernel', 'set_defer_build' ) ) {
		WI_Capability_Kernel::set_defer_build( false );
	}

	if ( is_wp_error( $result ) ) {
		return wi_mcp_server_tool_failure( $id, $result->get_error_message() );
	}
	if ( null === $result ) {
		return wi_mcp_server_tool_failure(
			$id,
			__( 'That tool did not run. Either the account behind this connection may not use it, or the values sent with it did not fit.', 'webinar-ignition' )
		);
	}

	// Verifikations-Schleife (Tobias 2026-09-03): dieselbe ehrliche Semantik wie der
	// Chat-Pfad. Ein tool, das ok:false sagt (refused/forbidden/kein Schreibrecht) ist
	// ein Fehlschlag — kein Erfolg. Und ein Write-Tool, das "ok" meldet, aber gar nichts
	// geaendert hat (unchanged), darf dem Host nicht als "erledigt" verka uft werden.
	if ( wi_mcp_server_result_is_failure( $result ) ) {
		$why = is_array( $result ) && isset( $result['error'] ) && is_string( $result['error'] ) && '' !== $result['error']
			? $result['error']
			: __( 'That tool could not finish.', 'webinar-ignition' );

		return wi_mcp_server_tool_failure( $id, $why, $result );
	}
	if ( wi_mcp_server_result_reports_no_change( $result ) ) {
		return wi_mcp_server_tool_failure(
			$id,
			wi_mcp_server_nothing_changed_message(),
			$result
		);
	}

	return wi_mcp_server_tool_success( $id, $result );
}

/**
 * Run one kernel tool directly (pre-6.9 cores only).
 *
 * @param mixed               $id        Request id.
 * @param string              $tool      Kernel tool name.
 * @param array<string,mixed> $arguments Input.
 * @return WP_REST_Response
 */
function wi_mcp_server_call_kernel( $id, $tool, array $arguments ) {
	if ( ! class_exists( 'WI_Capability_Kernel' ) ) {
		return wi_mcp_server_error(
			$id,
			-32603,
			__( 'The webinar engine is not available on this site right now.', 'webinar-ignition' )
		);
	}

	// #internal-door (Tobias 2026-09-13): the same guard as the legacy MCP adapter — an internal
	// orchestrator tool is hidden from tools/list and must not be reachable by name on this door
	// either (relevant on WP < 6.9, where this kernel fallback is the only path).
	if ( method_exists( 'WI_Capability_Kernel', 'is_internal_tool' ) && WI_Capability_Kernel::is_internal_tool( $tool ) ) {
		return wi_mcp_server_error(
			$id,
			-32602,
			sprintf(
				/* translators: %s: tool name the client asked for */
				__( 'There is no tool called "%s" on this site. Ask for tools/list to see the current list.', 'webinar-ignition' ),
				$tool
			)
		);
	}

	$wi_defer_build = wi_mcp_server_is_build_ability( $tool );
	if ( $wi_defer_build && method_exists( 'WI_Capability_Kernel', 'set_defer_build' ) ) {
		WI_Capability_Kernel::set_defer_build( true );
	}

	$result = WI_Capability_Kernel::invoke( sanitize_key( $tool ), $arguments );

	if ( $wi_defer_build && method_exists( 'WI_Capability_Kernel', 'set_defer_build' ) ) {
		WI_Capability_Kernel::set_defer_build( false );
	}

	// Same two honest gates as wi_mcp_server_call_ability() above.
	if ( wi_mcp_server_result_is_failure( $result ) ) {
		$why = is_array( $result ) && isset( $result['error'] ) && is_string( $result['error'] ) && '' !== $result['error']
			? $result['error']
			: __( 'That tool could not finish.', 'webinar-ignition' );

		return wi_mcp_server_tool_failure( $id, $why, $result );
	}
	if ( wi_mcp_server_result_reports_no_change( $result ) ) {
		return wi_mcp_server_tool_failure(
			$id,
			wi_mcp_server_nothing_changed_message(),
			$result
		);
	}

	return wi_mcp_server_tool_success( $id, $result );
}

/**
 * A kernel-shaped result that says "no" (ok:false).
 *
 * Read-tools that answer "problem found" still answer ok:true — only a real refusal or
 * failure carries ok:false, and that must never reach the client as a success.
 *
 * @param mixed $result Tool result.
 * @return bool
 */
function wi_mcp_server_result_is_failure( $result ) {
	if ( is_wp_error( $result ) ) {
		return true;
	}
	return is_array( $result ) && empty( $result['ok'] );
}

/**
 * A write result that ran but changed nothing — same yardstick as the kernel's
 * step_result_reported_no_change() (THEMA-verifikations-schleife): a present but empty
 * improved/configured/updated/changed list, or an explicit unchanged:true flag. Unknown
 * result shapes are never invented into a no-op.
 *
 * @param mixed $result Tool result.
 * @return bool
 */
function wi_mcp_server_result_reports_no_change( $result ) {
	if ( ! is_array( $result ) || empty( $result['ok'] ) ) {
		return false;
	}
	$data = ( isset( $result['data'] ) && is_array( $result['data'] ) ) ? $result['data'] : array();
	foreach ( array( 'improved', 'configured', 'updated', 'changed' ) as $list_key ) {
		if ( array_key_exists( $list_key, $data ) ) {
			return empty( $data[ $list_key ] );
		}
	}
	if ( array_key_exists( 'unchanged', $data ) ) {
		return ! empty( $data['unchanged'] );
	}
	return false;
}

/**
 * The host-facing sentence when a requested write changed nothing.
 *
 * Same wording as the kernel's nothing_changed_message() and the frontend i18n key
 * nothingChanged (1A, Tobias 2026-09-03) — one voice across Mini-Chat, Studio and MCP.
 *
 * @return string
 */
function wi_mcp_server_nothing_changed_message() {
	return __( 'Nothing was changed. Please tell me again more precisely what you want changed.', 'webinar-ignition' );
}

/**
 * A successful tools/call result.
 *
 * @param mixed $id      Request id.
 * @param mixed $payload Whatever the tool returned.
 * @return WP_REST_Response
 */
function wi_mcp_server_tool_success( $id, $payload ) {
	$text = wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	if ( ! is_string( $text ) ) {
		$text = '{}';
	}

	return wi_mcp_server_result(
		$id,
		array(
			'content'           => array(
				array(
					'type' => 'text',
					'text' => $text,
				),
			),
			'structuredContent' => is_array( $payload ) ? $payload : array( 'value' => $payload ),
			'isError'           => false,
		)
	);
}

/**
 * A tools/call that ran and said no.
 *
 * This is an MCP tool error (isError: true), not a JSON-RPC error: the request
 * was fine, the tool simply refused or failed. The distinction matters — a
 * JSON-RPC error usually makes a client give up, while a tool error is handed to
 * the model, which can then tell the host what to do about it.
 *
 * @param mixed  $id      Request id.
 * @param string $message Sentence for the host.
 * @param mixed  $payload Optional raw result.
 * @return WP_REST_Response
 */
function wi_mcp_server_tool_failure( $id, $message, $payload = null ) {
	$content = array(
		array(
			'type' => 'text',
			'text' => (string) $message,
		),
	);

	if ( is_array( $payload ) ) {
		$json = wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( is_string( $json ) ) {
			$content[] = array(
				'type' => 'text',
				'text' => $json,
			);
		}
	}

	return wi_mcp_server_result(
		$id,
		array(
			'content' => $content,
			'isError' => true,
		)
	);
}

/**
 * A JSON-RPC result envelope.
 *
 * @param mixed $id     Request id.
 * @param mixed $result Result payload.
 * @return WP_REST_Response
 */
function wi_mcp_server_result( $id, $result ) {
	$response = new WP_REST_Response(
		array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result,
		),
		200
	);
	$response->header( 'Cache-Control', 'no-store' );
	$response->header( 'MCP-Protocol-Version', WI_MCP_SERVER_PROTOCOL_VERSION );

	return $response;
}

/**
 * A JSON-RPC error envelope.
 *
 * The code is there because the protocol needs one; the message is written for a
 * person, because it is what the host ends up hearing.
 *
 * @param mixed  $id      Request id.
 * @param int    $code    JSON-RPC error code.
 * @param string $message Sentence for the host.
 * @return WP_REST_Response
 */
function wi_mcp_server_error( $id, $code, $message ) {
	$response = new WP_REST_Response(
		array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => array(
				'code'    => (int) $code,
				'message' => (string) $message,
			),
		),
		200
	);
	$response->header( 'Cache-Control', 'no-store' );
	$response->header( 'MCP-Protocol-Version', WI_MCP_SERVER_PROTOCOL_VERSION );

	return $response;
}
