<?php
/**
 * Kernel macro tools: plan / apply / quick_create (#A1249 P2).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register macro tools on the capability kernel.
 *
 * @param string $kernel_class WI_Capability_Kernel class name.
 */
function wi_agent_kernel_register_macros( $kernel_class ) {
	if ( ! class_exists( $kernel_class ) || ! method_exists( $kernel_class, 'register' ) ) {
		return;
	}

	$kernel_class::register(
		'wi_preview_plan',
		array(
			'scope'       => 'read',
			'surface'     => 'internal',
			'description' => 'Turn natural-language intent into a structured multi-step plan (no writes).',
			'args'        => array(
				'intent'  => 'string — what to create or change (required)',
				'session' => 'object — optional UI session {webinar_id, draft_title}',
			),
			'callback'    => 'wi_agent_tool_preview_plan',
		)
	);

	$kernel_class::register(
		'wi_apply_plan',
		array(
			'scope'         => 'content',
			'surface'       => 'internal',
			'description'   => 'Execute a plan from wi_preview_plan. Requires confirm:true.',
			'needs_confirm' => true,
			'args'          => array(
				'plan'    => 'object — plan with steps[] (required)',
				'confirm' => 'bool — must be true (required)',
			),
			'callback'      => 'wi_agent_tool_apply_plan',
		)
	);

	$kernel_class::register(
		'wi_quick_create',
		array(
			'scope'         => 'content',
			'surface'       => 'internal',
			'description'   => 'Macro: preview_plan then apply_plan in one call (full funnel create/configure).',
			'needs_confirm' => true,
			'args'          => array(
				'intent'  => 'string — create/configure intent (required)',
				'session' => 'object — optional UI session',
				'confirm' => 'bool — must be true (required)',
			),
			'callback'      => 'wi_agent_tool_quick_create',
		)
	);
}
add_action( 'wi_capability_kernel_register', 'wi_agent_kernel_register_macros' );

/**
 * @param array<string,mixed> $args Args.
 * @return array
 */
function wi_agent_tool_preview_plan( $args ) {
	$intent = isset( $args['intent'] ) ? (string) $args['intent'] : '';
	$session = isset( $args['session'] ) && is_array( $args['session'] ) ? $args['session'] : array();
	return WI_Capability_Kernel::preview_plan( $intent, $session );
}

/**
 * @param array<string,mixed> $args Args.
 * @return array
 */
function wi_agent_tool_apply_plan( $args ) {
	$plan    = isset( $args['plan'] ) && is_array( $args['plan'] ) ? $args['plan'] : array();
	$confirm = ! empty( $args['confirm'] );
	return WI_Capability_Kernel::apply_plan( $plan, $confirm );
}

/**
 * @param array<string,mixed> $args Args.
 * @return array
 */
function wi_agent_tool_quick_create( $args ) {
	$confirm = ! empty( $args['confirm'] );
	if ( ! $confirm ) {
		return array(
			'ok'    => false,
			'error' => 'Confirmation is required for wi_quick_create.',
			'code'  => 'needs_confirm',
		);
	}
	$intent  = isset( $args['intent'] ) ? (string) $args['intent'] : '';
	$session = isset( $args['session'] ) && is_array( $args['session'] ) ? $args['session'] : array();
	$preview = WI_Capability_Kernel::preview_plan( $intent, $session );
	if ( empty( $preview['ok'] ) ) {
		return $preview;
	}
	$plan = isset( $preview['data'] ) && is_array( $preview['data'] ) ? $preview['data'] : array();
	if ( empty( $plan['steps'] ) || ! is_array( $plan['steps'] ) ) {
		return array(
			'ok'    => false,
			'error' => 'Quick create produced no plan steps.',
			'code'  => 'empty_plan',
		);
	}
	if ( empty( $plan['intent'] ) ) {
		$plan['intent'] = $intent;
	}
	// #A1456 (E-013, 2026-08-04): this macro turns FREE TEXT into a plan and used to apply it with a
	// hardcoded apply_plan( $plan, true ) — and invoke() exempts it from the needs_confirm gate
	// (wi-capability-kernel.php). Since #A1440 apply_plan hands that consent down to every step whose
	// tool declares needs_confirm, so one call with intent "publish webinar 174" took a webinar online
	// without the host ever seeing "publish" as a step: his confirm:true meant "create this for me".
	// Measured on staging (4.17.189): the PLAN's own 'needs_confirm' flag is not a usable yardstick —
	// an ordinary create ("Create a live webinar about calm mornings") carries needs_confirm true as
	// well, because it is already set for a content step. Refusing on it would silence this macro
	// completely. The yardstick is the REGISTRY flag of the tool each step calls: exactly
	// wi_master_switch, wi_room_switch and wi_delete_webhook declare needs_confirm, wi_create_webinar
	// does not — that separates "create" (may run) from "control" (must be shown first) cleanly.
	$confirm_tools = array();
	foreach ( WI_Capability_Kernel::list_tools() as $registered_tool ) {
		if ( ! empty( $registered_tool['needs_confirm'] ) ) {
			$confirm_tools[ $registered_tool['name'] ] = true;
		}
	}
	// The two macros enforce their own confirm step upstream and never appear as a plan step.
	unset( $confirm_tools['wi_apply_plan'], $confirm_tools['wi_quick_create'] );
	$blocked        = false;
	$blocked_labels = array();
	foreach ( $plan['steps'] as $plan_step ) {
		if ( ! is_array( $plan_step ) || empty( $plan_step['tool'] )
			|| empty( $confirm_tools[ sanitize_key( (string) $plan_step['tool'] ) ] ) ) {
			continue;
		}
		$blocked = true;
		// #A1455: the host never reads an internal tool name — only the step's own label.
		if ( ! empty( $plan_step['label'] ) && is_string( $plan_step['label'] ) ) {
			$blocked_labels[] = $plan_step['label'];
		}
	}
	if ( $blocked ) {
		$blocked_labels = array_values( array_unique( $blocked_labels ) );
		return array(
			'ok'    => false,
			'error' => empty( $blocked_labels )
				? __( 'Nothing was changed. This request contains a step that needs its own confirmation. Show the host this plan and let them confirm that step before it runs.', 'webinar-ignition' )
				: sprintf(
					/* translators: %s: comma-separated list of the plan steps that need their own confirmation */
					__( 'Nothing was changed. This request contains a step that needs its own confirmation: %s. Show the host this plan and let them confirm that step before it runs.', 'webinar-ignition' ),
					implode( ', ', $blocked_labels )
				),
			'code'  => 'needs_confirm',
			'data'  => array( 'preview' => $preview ),
		);
	}
	$apply = WI_Capability_Kernel::apply_plan( $plan, true );
	if ( empty( $apply['ok'] ) ) {
		return $apply;
	}
	return array(
		'ok'   => true,
		'data' => array(
			'preview'    => $preview,
			'apply'      => $apply,
			'created_id' => isset( $apply['data']['created_id'] ) ? (int) $apply['data']['created_id'] : 0,
		),
	);
}
