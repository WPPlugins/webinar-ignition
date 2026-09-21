<?php
/**
 * Sprachmagier model matrix (PHP mirror of wi-dev/local/node-ai-relay).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Active Freemius plan slug for AI routing.
 *
 * @return string
 */
function wi_ai_freemius_plan_slug() {
	$slug = 'free';
	if ( function_exists( 'webinarignition_fs' ) ) {
		$fs = webinarignition_fs();
		if ( is_object( $fs ) && method_exists( $fs, 'get_plan_name' ) ) {
			$maybe = $fs->get_plan_name();
			if ( is_string( $maybe ) && '' !== $maybe ) {
				$slug = sanitize_key( $maybe );
			}
		}
	}
	return (string) apply_filters( 'wi_ai_freemius_plan_slug', $slug );
}

/**
 * Plan tier 0–3 for matrix (see WI-SPRACHMAGIER-MODEL-MATRIX.md).
 *
 * @param string $plan_slug Optional slug; default active plan.
 * @return int
 */
function wi_ai_plan_tier( $plan_slug = '' ) {
	if ( '' === $plan_slug ) {
		// Freemius get_plan_name() reflects the site's base plan_id, not the
		// trial plan_id — during an unpaid trial that resolves to "free" even
		// though the account has an active Plus/Plus VIP trial. Same product
		// matrix rule as wi_license_is_freemius_trial() callers elsewhere
		// (trial == ultimate_powerup_tier3a equivalent). #A1350
		if ( function_exists( 'wi_license_is_freemius_trial' ) && wi_license_is_freemius_trial() ) {
			return 3;
		}
		$plan_slug = wi_ai_freemius_plan_slug();
	}
	$slug = sanitize_key( (string) $plan_slug );
	if ( '' === $slug || 'free' === $slug ) {
		return 0;
	}
	// Aus der Tabelle: inc/wi-plan-matrix.php, Spalte ai_tier (3 = Plus/VIP, 2 = Unlimited,
	// 1 = Essential, 0 = Free). Die Slug-Listen hier waren die vierte Kopie derselben Ordnung.
	if ( function_exists( 'wi_plan_value' ) ) {
		return (int) wi_plan_value( 'ai_tier', $slug );
	}
	return 0;
}

/**
 * Latest Anthropic model id per class (bump here when Anthropic ships; filter override ok).
 *
 * @return string
 */
function wi_ai_anthropic_model_sonnet() {
	return (string) apply_filters( 'wi_ai_anthropic_model_sonnet', 'claude-sonnet-5' );
}

/**
 * @return string
 */
function wi_ai_anthropic_model_opus() {
	// Tobias 2026-08-29: claude-opus-4-8 war fuer diese Copy schlechter UND teurer
	// als Sonnet 5. Die "Opus-Klasse" der Matrix wird deshalb auf Sonnet 5 gesetzt,
	// bis ein Modell sie messbar schlaegt. Der Funktionsname bleibt (ueberall als
	// $opus referenziert), damit kein Aufrufer bricht — nur die ID ist neu.
	return (string) apply_filters( 'wi_ai_anthropic_model_opus', 'claude-sonnet-5' );
}

/**
 * @return string
 */
function wi_ai_anthropic_model_fable() {
	return (string) apply_filters( 'wi_ai_anthropic_model_fable', 'claude-fable-5' );
}

/**
 * Resolve provider + model for an AI task.
 *
 * @param string $task      Task key (agent_plan, webinar_content, …).
 * @param string $plan_slug Freemius slug; empty = active plan.
 * @return array{provider:string,model:string,tier:int}
 */
function wi_ai_model_route_for_task( $task, $plan_slug = '' ) {
	$t    = sanitize_key( (string) $task );
	$tier = wi_ai_plan_tier( $plan_slug );
	$plus = $tier >= 3;

	$sonnet = wi_ai_anthropic_model_sonnet();
	$opus   = wi_ai_anthropic_model_opus();
	$fable  = wi_ai_anthropic_model_fable();

	if ( 'premium_regenerate' === $t ) {
		$route = array(
			'provider' => 'anthropic',
			'model'    => wi_ai_is_plus_vip_tier( $plan_slug ) ? $fable : $sonnet,
			'tier'     => $tier,
		);
		return (array) apply_filters( 'wi_ai_model_for_task', $route, $t, $plan_slug );
	}

	if ( 'agent_structures' === $t ) {
		$route = array(
			'provider' => 'anthropic',
			'model'    => $sonnet,
			'tier'     => $tier,
		);
		return (array) apply_filters( 'wi_ai_model_for_task', $route, $t, $plan_slug );
	}

	if ( in_array( $t, array( 'host_harvest_select', 'web_research' ), true ) ) {
		$route = array(
			'provider' => 'perplexity',
			'model'    => 'sonar-pro',
			'tier'     => $tier,
		);
		return (array) apply_filters( 'wi_ai_model_for_task', $route, $t, $plan_slug );
	}

	$copy_tasks = array( 'audience_brief', 'webinar_content', 'landing_page', 'journey_regenerate' );
	if ( in_array( $t, $copy_tasks, true ) && $plus ) {
		$route = array(
			'provider' => 'anthropic',
			'model'    => wi_ai_is_plus_vip_tier( $plan_slug ) ? $fable : $opus,
			'tier'     => $tier,
		);
		return (array) apply_filters( 'wi_ai_model_for_task', $route, $t, $plan_slug );
	}

	$route = array(
		'provider' => 'anthropic',
		'model'    => $sonnet,
		'tier'     => $tier,
	);
	return (array) apply_filters( 'wi_ai_model_for_task', $route, $t, $plan_slug );
}

/**
 * Freemius Plus checkout query args (plan 23433).
 *
 * @return array<string,string>
 */
function wi_ai_plus_checkout_args() {
	return (array) apply_filters(
		'wi_ai_plus_checkout_args',
		array(
			'page'          => 'webinarignition-dashboard-pricing',
			'checkout'      => 'true',
			'plan_id'       => '23433',
			'billing_cycle' => 'annual',
			'pricing_id'    => '27772',
			'currency'      => 'auto',
		)
	);
}

/**
 * Plus checkout URL (same tab — Freemius back returns to wp-admin referer).
 *
 * @param string $context Optional marker (agent).
 * @return string
 */
function wi_ai_plus_checkout_url( $context = 'agent' ) {
	$trial = function_exists( 'wi_freemius_pricing_url_should_include_trial' ) && wi_freemius_pricing_url_should_include_trial();
	if ( function_exists( 'wi_freemius_checkout_url_for_plan_slug' ) ) {
		$url = wi_freemius_checkout_url_for_plan_slug(
			'ultimate_powerup_tier3a',
			array(
				'billing_cycle' => 'annual',
				'currency'      => 'auto',
				'checkout'      => true,
				'trial'         => false,
			)
		);
	} else {
		$args = wi_ai_plus_checkout_args();
		unset( $args['checkout'], $args['pricing_id'] );
		$url = add_query_arg( $args, admin_url( 'admin.php' ) );
	}
	if ( 'agent' === sanitize_key( (string) $context ) ) {
		$url = add_query_arg( 'wi_agent_return', '1', $url );
	}
	return (string) apply_filters( 'wi_ai_plus_checkout_url', $url, $context );
}

/**
 * Plus trial checkout URL.
 *
 * @param string $context Optional marker (agent).
 * @return string
 */
function wi_ai_plus_trial_url( $context = 'agent' ) {
	if ( function_exists( 'wi_freemius_checkout_url_for_plan_slug' ) ) {
		$url = wi_freemius_checkout_url_for_plan_slug(
			'ultimate_powerup_tier3a',
			array(
				'billing_cycle' => 'annual',
				'currency'      => 'auto',
				'checkout'      => true,
				'trial'         => true,
			)
		);
	} else {
		$args = wi_ai_plus_checkout_args();
		unset( $args['checkout'], $args['pricing_id'] );
		$args['trial'] = 'true';
		$url           = add_query_arg( $args, admin_url( 'admin.php' ) );
	}
	if ( 'agent' === sanitize_key( (string) $context ) ) {
		$url = add_query_arg( 'wi_agent_return', '1', $url );
	}
	return (string) apply_filters( 'wi_ai_plus_trial_url', $url, $context );
}

/**
 * Whether Plus free trial upsell should show (Freemius eligibility).
 *
 * @return bool
 */
function wi_ai_plus_trial_available() {
	if ( wi_ai_is_plus_copy_tier() ) {
		return false;
	}
	if ( ! function_exists( 'webinarignition_fs' ) ) {
		return false;
	}
	$fs = webinarignition_fs();
	if ( ! $fs ) {
		return false;
	}
	if ( method_exists( $fs, 'apply_filters' ) && ! $fs->apply_filters( 'show_trial', true ) ) {
		return false;
	}
	if ( method_exists( $fs, 'is_trial_utilized' ) && $fs->is_trial_utilized() ) {
		return false;
	}
	if ( method_exists( $fs, 'is_trial' ) && $fs->is_trial() ) {
		return false;
	}
	if ( method_exists( $fs, 'is_paying' ) && $fs->is_paying() ) {
		return false;
	}
	if ( method_exists( $fs, 'has_trial_plan' ) ) {
		return (bool) $fs->has_trial_plan();
	}
	return true;
}

/**
 * Plus VIP checkout URL (tier4a — Fable conversion polish).
 *
 * @param string $context Optional marker (agent).
 * @return string
 */
function wi_ai_plus_vip_checkout_url( $context = 'agent' ) {
	if ( function_exists( 'wi_freemius_checkout_url_for_plan_slug' ) ) {
		$url = wi_freemius_checkout_url_for_plan_slug(
			'ultimate_powerup_tier4a',
			array(
				'billing_cycle' => 'annual',
				'currency'      => 'auto',
				'checkout'      => true,
				'trial'         => false,
			)
		);
	} else {
		$url = wi_ai_plus_checkout_url( $context );
	}
	if ( 'agent' === sanitize_key( (string) $context ) ) {
		$url = add_query_arg( 'wi_agent_return', '1', $url );
	}
	return (string) apply_filters( 'wi_ai_plus_vip_checkout_url', $url, $context );
}

/**
 * Whether current license gets Opus-class Sprachmagier copy.
 *
 * @return bool
 */
function wi_ai_is_plus_copy_tier() {
	return wi_ai_plan_tier() >= 3;
}

/**
 * Plus VIP (tier4a) — Fable regenerate only on this slug.
 *
 * @param string $plan_slug Optional slug; default active plan.
 * @return bool
 */
function wi_ai_is_plus_vip_tier( $plan_slug = '' ) {
	if ( '' === $plan_slug ) {
		$plan_slug = wi_ai_freemius_plan_slug();
	}
	$slug = sanitize_key( (string) $plan_slug );
	return in_array( $slug, array( 'ultimate_powerup_tier4a', 'vip', 'tier4a' ), true );
}

/**
 * Kanon pipeline: which task uses which model (orchestration map for Agent/Wizard).
 *
 * @return array<int,array<string,mixed>>
 */
function wi_ai_orchestration_pipeline() {
	$sonnet = wi_ai_anthropic_model_sonnet();
	$opus   = wi_ai_anthropic_model_opus();
	$fable  = wi_ai_anthropic_model_fable();
	return (array) apply_filters(
		'wi_ai_orchestration_pipeline',
		array(
			array(
				'stage'    => 1,
				'key'      => 'research',
				'label'    => __( 'Web research & source pick', 'webinar-ignition' ),
				'tasks'    => array( 'web_research', 'host_harvest_select' ),
				'provider' => 'perplexity',
				'model'    => 'sonar-pro',
				'plus_same' => true,
			),
			array(
				'stage'    => 2,
				'key'      => 'structures',
				'label'    => __( 'Structure & plan JSON', 'webinar-ignition' ),
				'tasks'    => array( 'agent_structures', 'agent_plan' ),
				'provider' => 'anthropic',
				'model'    => $sonnet,
				'plus_same' => true,
			),
			array(
				'stage'    => 3,
				'key'      => 'brief',
				'label'    => __( 'Audience brief', 'webinar-ignition' ),
				'tasks'    => array( 'audience_brief' ),
				'provider' => 'anthropic',
				'model'    => $sonnet,
				'model_plus' => $opus,
			),
			array(
				'stage'    => 4,
				'key'      => 'journey_copy',
				'label'    => __( 'Journey copy (mails, TY, LP)', 'webinar-ignition' ),
				'tasks'    => array( 'webinar_content', 'landing_page', 'journey_regenerate' ),
				'provider' => 'anthropic',
				'model'    => $sonnet,
				'model_plus' => $opus,
			),
			array(
				'stage'         => 5,
				'key'           => 'regenerate',
				'label'         => __( 'Rework copy for stronger conversion', 'webinar-ignition' ),
				'tasks'         => array( 'premium_regenerate' ),
				'provider'      => 'anthropic',
				'model'         => $sonnet,
				'model_vip'     => $fable,
				'plus_vip_only' => true,
			),
		)
	);
}

/**
 * Short orchestration block for Agent/Wizard system prompts (English).
 *
 * @return string
 */
function wi_ai_orchestration_prompt_block() {
	$block = 'WI MODEL ORCHESTRATION (strict): '
		. '(1) Live web facts / pick harvested sources → tasks web_research, host_harvest_select → Perplexity Sonar Pro only. '
		. '(2) Parse admin intent into JSON structures/plan → agent_structures, agent_plan → Claude Sonnet (same on Free and Plus). '
		. '(3) Sprachmagier participant copy → audience_brief, webinar_content, landing_page → Sonnet on Inclusive, Opus on Plus. '
		. 'Never use Perplexity for pure JSON structure or journey copy; never use Claude for open-web search.';
	return (string) apply_filters( 'wi_ai_orchestration_prompt_block', $block );
}
