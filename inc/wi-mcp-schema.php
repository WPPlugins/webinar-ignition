<?php
/**
 * Capability Kernel tool arg → JSON Schema helpers (#A1249 P0).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parse a kernel arg description string into a JSON Schema property.
 *
 * @param string $arg_name Arg key.
 * @param mixed  $arg_desc String "type — desc" or structured array with type/description.
 * @return array<string, mixed>
 */
function wi_capability_arg_to_schema_property( $arg_name, $arg_desc ) {
	if ( is_array( $arg_desc ) ) {
		$type = isset( $arg_desc['type'] ) ? $arg_desc['type'] : 'string';
		$desc = isset( $arg_desc['description'] ) ? (string) $arg_desc['description'] : '';
		// ChatGPT-Schema-Haertung (2026-09-13): ein TYPE-ARRAY (z. B. page_id => [integer,
		// string]) wurde hier per (string) zu "Array" gecastet — PHP-Warnung und die Union
		// kippte still auf "string". Eine bestehende Union wird jetzt unveraendert
		// durchgereicht (kein anyOf: gleiche Aussage, aber flacher und client-vertraeglicher).
		$prop = array(
			'type'        => is_array( $type ) ? array_values( $type ) : wi_capability_normalize_schema_type( (string) $type ),
			'description' => $desc,
		);
		if ( ! empty( $arg_desc['enum'] ) && is_array( $arg_desc['enum'] ) ) {
			$prop['enum'] = array_values( $arg_desc['enum'] );
		}
		// ChatGPT-Schema-Haertung (2026-09-13): die Gruppen-Schemas des Kernels lehnen
		// unbekannte Keys ohnehin ab (unknown_keys -> invalid_value). additionalProperties:false
		// traegt dieselbe Ablehnung in den JSON-Schema-Vertrag, damit ein strikter Client sie
		// schon vor dem Aufruf durchsetzt. Wir setzen es nur, wo der Writer es auch tut.
		if ( array_key_exists( 'additionalProperties', $arg_desc ) ) {
			$prop['additionalProperties'] = (bool) $arg_desc['additionalProperties'];
		}
		// Nested object properties: a structured arg can spell out its sub-fields so the
		// client sees exact field names instead of having to parse a description string.
		if ( ! empty( $arg_desc['properties'] ) && is_array( $arg_desc['properties'] ) ) {
			$prop['properties'] = array();
			foreach ( $arg_desc['properties'] as $sub_name => $sub_desc ) {
				$prop['properties'][ (string) $sub_name ] = wi_capability_arg_to_schema_property( (string) $sub_name, $sub_desc );
			}
		}
		// Array item schema: "type" => "array" + "items" describes what each element looks like.
		if ( ! empty( $arg_desc['items'] ) && is_array( $arg_desc['items'] ) ) {
			$prop['items'] = wi_capability_arg_to_schema_property( 'items', $arg_desc['items'] );
		}
		return $prop;
	}

	$raw  = trim( (string) $arg_desc );
	$type = 'string';
	$desc = $raw;

	if ( preg_match( '/^([a-z]+(?:\|[a-z]+)*)\s*(?:—|-)\s*(.+)$/u', $raw, $m ) ) {
		$type = (string) $m[1];
		$desc = trim( (string) $m[2] );
	} elseif ( preg_match( '/^([a-z]+(?:\|[a-z]+)*)\s*$/', $raw, $m ) ) {
		$type = (string) $m[1];
		$desc = $arg_name;
	}

	$prop = array(
		'type'        => wi_capability_normalize_schema_type( $type ),
		'description' => $desc,
	);

	if ( false !== strpos( $type, '|' ) ) {
		$prop['enum'] = array_map( 'trim', explode( '|', $type ) );
		unset( $prop['type'] );
	}

	if ( 'id' === $arg_name && isset( $prop['type'] ) && 'string' === $prop['type'] ) {
		$prop['description'] = $desc;
	}

	return $prop;
}

/**
 * Map kernel type tokens to JSON Schema types.
 *
 * @param string $type Raw type token(s).
 * @return string
 */
function wi_capability_normalize_schema_type( $type ) {
	$type = strtolower( trim( (string) $type ) );
	if ( false !== strpos( $type, '|' ) ) {
		$type = trim( explode( '|', $type )[0] );
	}
	$map = array(
		'int'     => 'integer',
		'integer' => 'integer',
		'bool'    => 'boolean',
		'boolean' => 'boolean',
		'object'  => 'object',
		'array'   => 'array',
		'number'  => 'number',
		'float'   => 'number',
	);
	return isset( $map[ $type ] ) ? $map[ $type ] : 'string';
}

/**
 * Build inputSchema for one kernel tool row from list_tools().
 *
 * @param array<string, mixed> $tool Tool row (name, args, …).
 * @return array<string, mixed>
 */
function wi_capability_build_tool_input_schema( array $tool ) {
	$properties = array();
	$required   = array();
	$args       = isset( $tool['args'] ) && is_array( $tool['args'] ) ? $tool['args'] : array();

	foreach ( $args as $arg_name => $arg_desc ) {
		$properties[ (string) $arg_name ] = wi_capability_arg_to_schema_property( $arg_name, $arg_desc );
		if ( is_string( $arg_desc ) && false !== stripos( $arg_desc, '(required)' ) ) {
			$required[] = (string) $arg_name;
		}
	}

	$schema = array(
		'type'       => 'object',
		'properties' => $properties,
	);
	if ( ! empty( $required ) ) {
		$schema['required'] = $required;
	}
	return $schema;
}

/**
 * Build MCP tool list entries from the kernel catalog.
 *
 * @return array<int, array<string, mixed>>
 */
function wi_capability_mcp_tool_catalog() {
	$tools = array();
	foreach ( WI_Capability_Kernel::list_tools() as $tool ) {
		// F5 (Prüfer 2026-09-12): derselbe Filter wie ability_catalog()/wi_mcp_server_kernel_catalog().
		// list_tools() liefert AUCH die 'internal'-Makros (wi_preview_plan/wi_apply_plan/
		// wi_quick_create/wi_agent_pending_texts); dieser Alt-Adapter hat sie vorher als
		// eigenstaendige MCP-Tools ausgeliefert. Die interne Orchestrierung gehoert auf keine Tuer.
		if ( 'internal' === (string) ( isset( $tool['surface'] ) ? $tool['surface'] : '' ) ) {
			continue;
		}
		$tools[] = array(
			'name'        => $tool['name'],
			'description' => $tool['description'],
			'inputSchema' => wi_capability_build_tool_input_schema( $tool ),
			'annotations' => array(
				'scope'        => $tool['scope'],
				'readOnlyHint' => ( 'read' === $tool['scope'] ),
				'needsConfirm' => ! empty( $tool['needs_confirm'] ),
			),
		);
	}
	return $tools;
}

/**
 * Enrich GET /agent/tools with JSON Schema (P0, no REST file edit).
 *
 * @param WP_REST_Response|WP_HTTP_Response|WP_Error|mixed $response Response.
 * @param WP_REST_Server                                   $server Server.
 * @param WP_REST_Request                                  $request Request.
 * @return mixed
 */
function wi_capability_rest_tools_add_input_schema( $response, $server, $request ) {
	if ( ! $request instanceof WP_REST_Request || ! $response instanceof WP_REST_Response ) {
		return $response;
	}
	if ( '/wi/v1/agent/tools' !== $request->get_route() || 'GET' !== $request->get_method() ) {
		return $response;
	}
	$data = $response->get_data();
	if ( empty( $data['tools'] ) || ! is_array( $data['tools'] ) ) {
		return $response;
	}
	foreach ( $data['tools'] as $idx => $tool ) {
		if ( ! is_array( $tool ) ) {
			continue;
		}
		$data['tools'][ $idx ]['inputSchema'] = wi_capability_build_tool_input_schema( $tool );
	}
	$response->set_data( $data );
	return $response;
}
add_filter( 'rest_post_dispatch', 'wi_capability_rest_tools_add_input_schema', 10, 3 );
