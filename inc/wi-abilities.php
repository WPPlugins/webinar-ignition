<?php
/**
 * WebinarIgnition — WordPress Abilities API registration (P178 / P1).
 *
 * WordPress Core 6.9 shipped the Abilities API: a plugin declares what it can do,
 * Core keeps the register, and the canonical WordPress/mcp-adapter turns those
 * entries into MCP tools for any AI client. We do not build a second interface
 * next to the one that landed in Core — we register here.
 *
 * Every ability delegates to WI_Capability_Kernel::invoke(), the single audited
 * choke-point the AI wizard and the existing wi/v1/agent/mcp route already use.
 * The kernel checks manage_options plus a per-tool scope on its own; the
 * permission_callback below is the third lock, not the only one.
 *
 * What an AI may do in the host's name is Tobias' decision, not the builder's.
 * Decided 2026-08-23: an AI acting through a site administrator's credentials IS
 * that administrator — anything the host can click in wp-admin, the AI may trigger,
 * because the alternative is that the host has to walk into the backend and the whole
 * five-minute setup stalls there. So the mail checks and the template previews are
 * offered, not withheld.
 *
 * The one thing an AI does that a host never does is repeat. A host clicks "measure
 * again" once; a looping agent clicks it two hundred times, and every one of those is
 * a real email out of the host's mailbox. The rate floors below exist for exactly that
 * difference. They sit here, on the AI path, and NOT in the kernel — the wp-admin
 * buttons keep working exactly as before.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rate floor — calls a tool may make per site inside a rolling window.
 *
 * Counts calls per site in a rolling window. Not a security control — the caller is
 * already a verified administrator — but a brake on the one failure mode a human
 * never produces: an agent retrying in a loop and emptying the host's send quota.
 *
 * The refusal is written for the AI to read out loud, so the host hears "wait two
 * minutes", not an error code.
 *
 * Deliberately declared ABOVE the Core-6.9 / kernel guards below (F4, Prüfer
 * 2026-09-12): a second door — the generic invoke branch of the chat agent
 * (inc/wi-agent-chat.php) — needs the same brake, and on cores without the
 * Abilities API the guards would otherwise return before this ever existed.
 *
 * @param string $bucket    Short key identifying what is being limited.
 * @param int    $max_calls Calls allowed inside the window.
 * @param int    $window    Window length in seconds.
 * @param string $refusal   Sentence handed back when the floor is hit.
 * @return true|array True when allowed, else a kernel-shaped error array.
 */
function wi_abilities_rate_floor( $bucket, $max_calls, $window, $refusal ) {
	$key    = 'wi_ability_floor_' . $bucket;
	$calls  = get_transient( $key );
	$calls  = is_array( $calls ) ? $calls : array();
	$cutoff = time() - $window;

	foreach ( $calls as $i => $stamp ) {
		if ( (int) $stamp < $cutoff ) {
			unset( $calls[ $i ] );
		}
	}
	$calls = array_values( $calls );

	if ( count( $calls ) >= $max_calls ) {
		return array(
			'ok'    => false,
			'error' => $refusal,
			'code'  => 'rate_limited',
		);
	}

	$calls[] = time();
	set_transient( $key, $calls, $window );

	return true;
}

/**
 * DREI TUEREN, EINE QUELLE (Tobias 2026-09-12): welches Modul der gemeinsamen Modul-Bibliothek
 * (Relay-Pack modules{}, dieselbe Map, die Mini UND Studio lesen) gehoert zu diesem Werkzeug?
 *
 * Eine schlanke, deterministische Zuordnung — nur die Werkzeuge, deren Sachgebiet das Modul
 * abdeckt. Kein neues Tool, keine neue Schnittstelle (§19); die Map selbst bleibt die eine Quelle.
 * Absichtlich klein: das editor-emails-Modul ist 6,7 KB, und die Werkzeugliste geht an jeden
 * MCP-Client — darum nur die Kern-Werkzeuge je Modul (lesen + der Haupt-Schreibweg).
 *
 * Deliberately declared ABOVE the Core-6.9 / kernel guards below (wie wi_abilities_rate_floor(),
 * F4/F5-Prueferbefund): so existiert die Funktion auch auf Cores ohne Abilities API, wo
 * wi_mcp_server_kernel_catalog() (inc/wi-mcp-server.php) sie fuer den Fallback-Katalog nutzt.
 *
 * @param string $name Kernel-Tool-Name (z. B. 'wi_list_webhooks').
 * @return string[] Modul-Slugs (leer, wenn das Werkzeug kein Modul traegt).
 */
function wi_abilities_modules_for_tool( $name ) {
	$map = array(
		'wi_list_webhooks'            => array( 'settings-webhooks' ),
		'wi_upsert_webhook'           => array( 'settings-webhooks' ),
		'wi_delete_webhook'           => array( 'settings-webhooks' ),
		'wi_send_test_webhook'        => array( 'settings-webhooks' ),
		'wi_get_webhook_mirror_token' => array( 'settings-webhooks' ),
		'wi_read_webhook_history'     => array( 'settings-webhooks' ),
		'wi_update_global_settings'   => array( 'settings-general', 'settings-email-templates' ),
		'wi_get_emails'               => array( 'editor-emails' ),
		'wi_send_test_email'          => array( 'editor-emails' ),
		'wi_100ms_status'             => array( 'editor-100ms' ),
		'wi_configure_100ms'          => array( 'editor-100ms' ),
		'wi_status'                   => array( 'console' ),
		'wi_room_switch'              => array( 'console' ),
	);
	$name = (string) $name;
	return isset( $map[ $name ] ) ? $map[ $name ] : array();
}

/**
 * DREI TUEREN, EINE QUELLE (Tobias 2026-09-12): eine MCP-Tool-Beschreibung additiv um die
 * gemeinsamen Modul-Bausteine erweitern — die MCP-Tuer soll dieselbe Modul-Bibliothek kennen
 * wie Mini und Studio. Rein additiv: liefert der Relay das Modul nicht (offline/aelterer Stand),
 * bleibt die Beschreibung Byte fuer Byte wie heute.
 *
 * @param string $description Ursprungs-Beschreibung aus dem Kernel-Katalog.
 * @param string $name        Kernel-Tool-Name.
 * @return string Beschreibung, ggf. mit den Modul-Bausteinen.
 */
function wi_abilities_description_with_modules( $description, $name ) {
	$description = (string) $description;
	$slugs       = wi_abilities_modules_for_tool( $name );
	if ( empty( $slugs ) || ! function_exists( 'wi_agent_module_library_block' ) ) {
		return $description;
	}
	foreach ( $slugs as $slug ) {
		$block = wi_agent_module_library_block( $slug, 'mcp' );
		if ( '' !== $block ) {
			$description .= "\n\n" . $block;
		}
	}
	return $description;
}

/**
 * Guard 1 — the Abilities API is Core 6.9+. Roughly a quarter of live sites are
 * older than that, and on those wp_register_ability() simply does not exist.
 * Returning early keeps this file a no-op there instead of a fatal.
 *
 * Guard 2 — no kernel, no abilities. The kernel is what actually does the work;
 * registering entries that cannot execute would advertise a broken tool.
 */
if ( ! function_exists( 'wp_register_ability' ) || ! function_exists( 'wp_register_ability_category' ) ) {
	return;
}

if ( ! class_exists( 'WI_Capability_Kernel' ) ) {
	return;
}

/**
 * The categories WebinarIgnition abilities live in.
 *
 * 'webinars' stays the home of every existing tool. The new read-only discovery/report tools
 * (#read-tools, 2026-09-16) get their own categories so a client can group them without moving
 * any existing slug — backward compatible by construction (wi_abilities_category_for_tool()
 * defaults to 'webinars').
 */
function wi_abilities_register_category() {
	$categories = array(
		'webinars' => array(
			'label'       => __( 'Webinars', 'webinar-ignition' ),
			'description' => __( 'Create and run webinars with WebinarIgnition.', 'webinar-ignition' ),
		),
		'settings' => array(
			'label'       => __( 'Settings', 'webinar-ignition' ),
			'description' => __( 'Discover and read webinar settings with WebinarIgnition.', 'webinar-ignition' ),
		),
		'console'  => array(
			'label'       => __( 'Reports & Console', 'webinar-ignition' ),
			'description' => __( 'Read reports and the webinar console state with WebinarIgnition.', 'webinar-ignition' ),
		),
	);
	foreach ( $categories as $slug => $args ) {
		wp_register_ability_category( $slug, $args );
	}
}
add_action( 'wp_abilities_api_categories_init', 'wi_abilities_register_category' );

/**
 * #read-tools (2026-09-16): which ability category a kernel tool belongs to.
 *
 * Only the new read-only tools are mapped to the new categories; every other (existing) tool
 * keeps the 'webinars' category unchanged, so no already-connected client sees a moved slug.
 *
 * @param string $name Kernel-Tool-Name (z. B. 'wi_get_reports').
 * @return string Ability category slug.
 */
function wi_abilities_category_for_tool( $name ) {
	$map = array(
		'wi_list_step_types'   => 'settings',
		'wi_list_settings'     => 'settings',
		'wi_list_report_types' => 'console',
		'wi_get_reports'       => 'console',
		'wi_simulate_journey'  => 'webinars',
		'wi_export_campaign'   => 'webinars',
	);
	$name = (string) $name;
	return isset( $map[ $name ] ) ? $map[ $name ] : 'webinars';
}

/**
 * Only a site administrator may reach any WebinarIgnition ability.
 *
 * @return bool
 */
function wi_abilities_permission_callback() {
	return current_user_can( 'manage_options' );
}

/**
 * Run one kernel tool on behalf of an ability.
 *
 * The kernel returns array( 'ok' => true, 'data' => … ) or
 * array( 'ok' => false, 'error' => …, 'code' => … ) — handed back unchanged so the
 * calling client sees the same shape it already sees on wi/v1/agent/mcp.
 *
 * @param string $tool  Kernel tool name.
 * @param mixed  $input Ability input (array; anything else is treated as no input).
 * @return array
 */
function wi_abilities_invoke( $tool, $input ) {
	if ( ! is_array( $input ) ) {
		$input = array();
	}

	return WI_Capability_Kernel::invoke( $tool, $input );
}

/**
 * Register one WordPress ability per kernel tool (Option C, 2026-08-31).
 *
 * The kernel is the single source of truth: ability_catalog() returns every tool with
 * its schema, annotations and rate floor, so a new kernel tool appears here (and in the
 * backend agent's tool catalog) with zero manual syncing. 'internal' tools never appear.
 */
function wi_abilities_register() {
	$catalog = class_exists( 'WI_Capability_Kernel' ) ? WI_Capability_Kernel::ability_catalog() : array();
	foreach ( $catalog as $tool ) {
		$name = isset( $tool['name'] ) ? (string) $tool['name'] : '';
		if ( '' === $name ) {
			continue;
		}
		wp_register_ability(
			$tool['slug'],
			array(
				'label'               => $tool['label'],
				// DREI TUEREN, EINE QUELLE (Tobias 2026-09-12): dasselbe Modul-Wissen wie im
				// Mini/Studio, additiv an die Werkzeug-Beschreibung — der MCP-Client liest sie,
				// nicht einen Prompt. Ohne Modul (Relay fehlt) bleibt der Text unveraendert.
				// Diese Tuer speist AUCH den WordPress/mcp-adapter, also denselben 1024-Byte-
				// Hostlimit wie wi_mcp_server_tool_catalog: erst trimmen, dann registrieren.
				'description'         => function_exists( 'wi_mcp_server_trim_description' )
					? wi_mcp_server_trim_description( wi_abilities_description_with_modules( (string) $tool['description'], $name ) )
					: wi_abilities_description_with_modules( (string) $tool['description'], $name ),
				'category'            => wi_abilities_category_for_tool( $name ),
				'input_schema'        => is_array( $tool['schema'] ) ? $tool['schema'] : array( 'type' => 'object', 'properties' => array() ),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => function ( $input ) use ( $name, $tool ) {
					$floor = ( isset( $tool['rate_floor'] ) && is_array( $tool['rate_floor'] ) ) ? $tool['rate_floor'] : null;
					if ( is_array( $floor ) && ! empty( $floor['bucket'] ) ) {
						$apply = true;
						if ( ! empty( $floor['only_field'] ) ) {
							$field  = $floor['only_field'];
							$val    = ( is_array( $input ) && isset( $input[ $field ] ) ) ? $input[ $field ] : null;
							$truthy = ! empty( $val );
							$apply  = ! empty( $floor['only_when_unset'] ) ? ( $truthy || null === $val ) : $truthy;
						}
						if ( $apply ) {
							$refusal = ! empty( $floor['refusal'] )
								? __( $floor['refusal'], 'webinar-ignition' )
								: __( 'Too many calls in a short time. Please wait a moment.', 'webinar-ignition' );
							$res = wi_abilities_rate_floor( $floor['bucket'], (int) $floor['max'], (int) $floor['window'], $refusal );
							if ( true !== $res ) {
								return $res;
							}
						}
					}
					return wi_abilities_invoke( $name, $input );
				},
				'permission_callback' => 'wi_abilities_permission_callback',
				'meta'                => array(
					'public'       => true,
					'show_in_rest' => true,
					'annotations'  => is_array( $tool['annotations'] ) ? $tool['annotations'] : array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ),
				),
			)
		);
	}
}
add_action( 'wp_abilities_api_init', 'wi_abilities_register' );
