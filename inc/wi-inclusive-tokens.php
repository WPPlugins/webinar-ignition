<?php
/**
 * WebinarIgnition Inclusive Tokens (P1b · #A1123).
 *
 * A generous, plan-based allowance of AI "compute units" bundled with the
 * license so users can try agentic generation without wiring up their own
 * provider key. When the allowance is spent, callers fall back to BYOK.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Active plan slug for the allowance lookup.
 *
 * Canonical source is wi_100ms_freemius_plan_slug() (license level name, e.g.
 * "ultimate_powerup_tier3a"), with the Freemius plan name as fallback. A premium
 * trial counts as Plus — see docs/wi-license-plan-matrix.md.
 *
 * @return string
 */
function wi_inclusive_tokens_plan_slug() {
	if ( function_exists( 'wi_license_is_freemius_trial' ) && wi_license_is_freemius_trial() ) {
		return 'ultimate_powerup_tier3a';
	}

	$slug = '';
	if ( function_exists( 'wi_100ms_freemius_plan_slug' ) ) {
		$slug = sanitize_key( (string) wi_100ms_freemius_plan_slug() );
	}
	if ( '' === $slug && function_exists( 'webinarignition_fs' ) ) {
		$fs = webinarignition_fs();
		if ( is_object( $fs ) && method_exists( $fs, 'get_plan_name' ) ) {
			$maybe = $fs->get_plan_name();
			if ( is_string( $maybe ) && '' !== $maybe ) {
				$slug = sanitize_key( $maybe );
			}
		}
	}

	return '' === $slug ? 'free' : $slug;
}

/**
 * Compute units per plan slug.
 *
 * Keys are the real Freemius slugs (docs/wi-license-plan-matrix.md). The short
 * aliases stay so existing filters and older stored names keep resolving.
 *
 * @return int[]
 */
function wi_inclusive_tokens_plan_budgets() {
	// Aus der Tabelle: inc/wi-plan-matrix.php, Spalte tokens. Die Zahlen standen hier und die
	// Grenzen woanders — dieselbe Trennung, an der schon einmal zwei Wahrheiten entstanden.
	if ( ! function_exists( 'wi_plan_matrix' ) ) {
		return array( 'free' => 50000 );
	}
	$out = array();
	foreach ( wi_plan_matrix() as $slug => $row ) {
		if ( ! empty( $row['tokens'] ) ) {
			$out[ $slug ] = (int) $row['tokens'];
		}
	}
	return $out;
}


/**
 * Compute units for one plan slug.
 *
 * @param string $slug Plan slug.
 * @return int
 */
function wi_inclusive_tokens_budget_for_plan( $slug ) {
	$slug    = sanitize_key( (string) $slug );
	$budgets = wi_inclusive_tokens_plan_budgets();

	if ( isset( $budgets[ $slug ] ) ) {
		return (int) $budgets[ $slug ];
	}

	// Keeps resolving when only the product prefix of a plan slug changes.
	$short = (string) preg_replace( '/^ultimate_powerup_/', '', $slug );
	if ( '' !== $short && isset( $budgets[ $short ] ) ) {
		return (int) $budgets[ $short ];
	}

	return (int) $budgets['free'];
}

/**
 * Compute-unit budget for the active plan.
 *
 * @return int
 */
function wi_inclusive_tokens_budget() {
	// #A1134: unlimited-feeling staging credits so agent smoke tests never hit the
	// soft-stop on Tobias's approved test hosts.
	if ( function_exists( 'wi_webinar_sandbox_is_smoke_site' ) && wi_webinar_sandbox_is_smoke_site() ) {
		return (int) apply_filters( 'wi_inclusive_token_budget', 100000000, 'smoke_site' );
	}

	$slug   = wi_inclusive_tokens_plan_slug();
	$budget = wi_inclusive_tokens_budget_for_plan( $slug );

	/**
	 * Filter the inclusive-token budget for the active plan.
	 *
	 * @param int    $budget Compute units.
	 * @param string $slug   Plan slug.
	 */
	return (int) apply_filters( 'wi_inclusive_token_budget', $budget, $slug );
}

/**
 * Units already spent this billing window.
 *
 * @return int
 */
function wi_inclusive_tokens_used() {
	return max( 0, (int) get_option( 'wi_inclusive_tokens_used', 0 ) );
}

/**
 * Remaining units.
 *
 * @return int
 */
function wi_inclusive_tokens_remaining() {
	return max( 0, wi_inclusive_tokens_budget() - wi_inclusive_tokens_used() );
}

/**
 * Whether $units can be spent right now.
 *
 * @param int $units Units requested.
 * @return bool
 */
function wi_inclusive_tokens_can_spend( $units ) {
	$units = max( 0, (int) $units );

	// NUR ZAEHLEN, NIE BLOCKIEREN (Tobias 2026-12-03, wörtlich: „limit nur zahlen nie blokieren").
	//
	// Der Zähler bleibt, wie er ist: verbraucht, Budget und Rest stehen weiter über
	// wi_inclusive_tokens_used()/budget()/remaining() für die Anzeige bereit. Er darf nur
	// nichts mehr ANHALTEN. Vorher hing an dieser einen Zeile der ganze Schreibweg: der
	// Struktur-Planer antwortete `planner_unavailable` („Inclusive token budget exhausted"),
	// der Bau kam nicht los, und der Gastgeber sah „That didn't go through", obwohl sein
	// Kontingent nur eine Zahl auf einem Bildschirm ist.
	//
	// Wer das Limit später doch scharf stellen will, hängt einen Filter ein:
	//   add_filter( 'wi_inclusive_tokens_enforce', '__return_true' );
	$enforce = (bool) apply_filters( 'wi_inclusive_tokens_enforce', false );
	if ( ! $enforce ) {
		return true;
	}

	return wi_inclusive_tokens_remaining() >= $units;
}

/**
 * Spend $units (clamped to zero floor). Returns the new used total.
 *
 * @param int $units Units to spend.
 * @return int
 */
function wi_inclusive_tokens_spend( $units ) {
	$units = max( 0, (int) $units );
	$used  = wi_inclusive_tokens_used() + $units;
	update_option( 'wi_inclusive_tokens_used', $used, false );
	return $used;
}

/**
 * Soft-stop message shown when the allowance is exhausted.
 *
 * @return string
 */
function wi_inclusive_tokens_soft_stop_message() {
	$connectors = admin_url( 'options-connectors.php' );
	$msg        = function_exists( 'wi_i18n_admin_ui' )
		? _x( 'Your inclusive AI allowance is used up for now. Add your own key under Settings → Connectors (Anthropic / Claude) to keep generating.' , 'admin_ui', 'webinar-ignition')
		: 'Your inclusive AI allowance is used up for now. Add your own key under Settings → Connectors (Anthropic / Claude) to keep generating.';
	/**
	 * Filter the soft-stop message when inclusive units are exhausted.
	 *
	 * @param string $msg        Message.
	 * @param string $connectors Connectors admin URL.
	 */
	return (string) apply_filters( 'wi_inclusive_tokens_soft_stop_message', $msg, $connectors );
}

/**
 * Sync optional Node quota snapshot for admin display (meter phase; enforce off on server).
 *
 * @param array<string,mixed> $quota Quota block from Node /wi-ai/chat response.
 */
function wi_inclusive_tokens_apply_node_quota( $quota ) {
	if ( ! is_array( $quota ) ) {
		return;
	}
	$snapshot = array(
		'charged_units' => isset( $quota['charged_units'] ) ? (int) $quota['charged_units'] : 0,
		'used'          => isset( $quota['used'] ) ? (int) $quota['used'] : 0,
		'remaining'     => array_key_exists( 'remaining', $quota ) && null !== $quota['remaining'] ? (int) $quota['remaining'] : null,
		'budget'        => array_key_exists( 'budget', $quota ) && null !== $quota['budget'] ? (int) $quota['budget'] : null,
		'enforce'       => ! empty( $quota['enforce'] ),
		'site_key'      => isset( $quota['site_key'] ) ? sanitize_text_field( (string) $quota['site_key'] ) : '',
		'at'            => time(),
	);
	set_transient( 'wi_node_quota_snapshot_v1', $snapshot, 10 * MINUTE_IN_SECONDS );
	if ( isset( $quota['used'] ) ) {
		update_option( 'wi_inclusive_tokens_node_used', max( 0, (int) $quota['used'] ), false );
	}
}

/**
 * Remaining units preferring fresh Node snapshot when enforce is on (future); else local budget.
 *
 * @return int
 */
function wi_inclusive_tokens_remaining_display() {
	$snap = get_transient( 'wi_node_quota_snapshot_v1' );
	if ( is_array( $snap ) && ! empty( $snap['enforce'] ) && null !== $snap['remaining'] ) {
		return max( 0, (int) $snap['remaining'] );
	}
	return wi_inclusive_tokens_remaining();
}

/**
 * Show inclusive quota line on KI-Agent only when Node enforcement is active (Phase 2).
 *
 * @return bool
 */
function wi_inclusive_tokens_show_admin_quota_ui() {
	$snap = get_transient( 'wi_node_quota_snapshot_v1' );
	if ( is_array( $snap ) && ! empty( $snap['enforce'] ) ) {
		return true;
	}
	return (bool) apply_filters( 'wi_inclusive_tokens_show_admin_quota_ui', false );
}

/**
 * Bundled Inclusive Perplexity key removed from ship-set (2026-07-21): Perplexity runs on WI Node relay only.
 * Filter `wi_ai_inclusive_api_key` or env WI_PERPLEXITY_API_KEY for local dev override only.
 */
function wi_ai_ensure_bundled_perplexity_constant() {
	if ( ! defined( 'WI_PERPLEXITY_API_KEY' ) ) {
		define( 'WI_PERPLEXITY_API_KEY', '' );
	}
}

/**
 * Bundled Inclusive Perplexity key (constant / filter / env), same path as pre-P102 wizard.
 *
 * @return string Raw or base64-encoded key, empty if none.
 */
function wi_ai_inclusive_perplexity_raw_key() {
	wi_ai_ensure_bundled_perplexity_constant();
	$inclusive_key = (string) apply_filters( 'wi_ai_inclusive_api_key', '' );
	if ( '' === $inclusive_key && defined( 'WI_PERPLEXITY_API_KEY' ) ) {
		$inclusive_key = (string) WI_PERPLEXITY_API_KEY;
	}
	if ( '' === $inclusive_key ) {
		$inclusive_key = (string) getenv( 'WI_PERPLEXITY_API_KEY' );
	}
	return $inclusive_key;
}

/**
 * Resolve which AI provider key to use.
 *
 * Product rule (#A1129): Perplexity (bundled) is the default wizard path.
 * Claude / WP Connectors is opt-in only (option/filter `wi_ai_provider` = claude),
 * or a fallback when Inclusive allowance is exhausted.
 *
 * @return array{provider:string,key:string,source:string,ready:bool}
 */
function wi_ai_resolve_credentials() {
	wi_ai_ensure_bundled_perplexity_constant();

	$want = sanitize_key( (string) get_option( 'wi_ai_provider', 'perplexity' ) );
	$want = sanitize_key( (string) apply_filters( 'wi_ai_provider', $want ) );
	if ( '' === $want ) {
		$want = 'perplexity';
	}

	$want_claude = in_array( $want, array( 'claude', 'anthropic' ), true );

	if ( function_exists( 'wi_ai_node_relay_enabled' ) && wi_ai_node_relay_enabled() ) {
		$health = wi_ai_node_relay_health();
		if ( ! empty( $health['available'] ) ) {
			if ( $want_claude ) {
				$anthropic = wi_ai_get_wp_connector_api_key( 'anthropic' );
				if ( '' !== $anthropic ) {
					return array(
						'provider' => 'claude',
						'key'      => $anthropic,
						'source'   => 'connectors',
						'ready'    => true,
					);
				}
			}
			return array(
				'provider' => 'perplexity',
				'key'      => '',
				'source'   => 'node_relay',
				'ready'    => true,
			);
		}
	}

	// Explicit Claude opt-in via WP Connectors (only when host asks for it).
	if ( $want_claude ) {
		$anthropic = wi_ai_get_wp_connector_api_key( 'anthropic' );
		if ( '' !== $anthropic ) {
			return array(
				'provider' => 'claude',
				'key'      => $anthropic,
				'source'   => 'connectors',
				'ready'    => true,
			);
		}
	}

	$inclusive_key = wi_ai_inclusive_perplexity_raw_key();
	$remaining     = function_exists( 'wi_inclusive_tokens_remaining' ) ? wi_inclusive_tokens_remaining() : 1;

	// Optional BYOK / env Perplexity when relay is down (no bundled ship-set key).
	if ( '' !== $inclusive_key && $remaining > 0 ) {
		return array(
			'provider' => 'perplexity',
			'key'      => wi_ai_maybe_decode_key( $inclusive_key ),
			'source'   => 'inclusive',
			'ready'    => true,
		);
	}

	// Allowance empty (or no bundled key): optional Claude BYOK, then other option/env keys.
	$anthropic = wi_ai_get_wp_connector_api_key( 'anthropic' );
	if ( '' !== $anthropic ) {
		return array(
			'provider' => 'claude',
			'key'      => $anthropic,
			'source'   => 'connectors',
			'ready'    => true,
		);
	}

	$raw_key = (string) apply_filters( 'wi_ai_provider_api_key', '' );
	if ( '' === $raw_key ) {
		$raw_key = (string) get_option( 'wi_ai_provider_api_key', '' );
	}
	if ( '' === $raw_key ) {
		$raw_key = (string) getenv( 'WI_AI_PROVIDER_API_KEY' );
	}
	if ( '' !== $raw_key ) {
		$provider = $want_claude ? 'claude' : 'perplexity';
		return array(
			'provider' => $provider,
			'key'      => wi_ai_maybe_decode_key( $raw_key ),
			'source'   => 'option',
			'ready'    => true,
		);
	}

	return array(
		'provider' => '',
		'key'      => '',
		'source'   => 'none',
		'ready'    => false,
	);
}

/**
 * Read an AI provider API key from WordPress 7 Connectors (or constant/env).
 *
 * @param string $connector_id Connector id, e.g. anthropic.
 * @return string Empty when not configured.
 */
function wi_ai_get_wp_connector_api_key( $connector_id ) {
	$connector_id = sanitize_key( (string) $connector_id );
	if ( '' === $connector_id ) {
		return '';
	}

	$setting = '';
	$constant = '';
	$env_var  = '';
	if ( function_exists( 'wp_get_connector' ) ) {
		$c = wp_get_connector( $connector_id );
		if ( is_array( $c ) && isset( $c['authentication'] ) && is_array( $c['authentication'] ) ) {
			$auth     = $c['authentication'];
			$setting  = isset( $auth['setting_name'] ) ? (string) $auth['setting_name'] : '';
			$constant = isset( $auth['constant_name'] ) ? (string) $auth['constant_name'] : '';
			$env_var  = isset( $auth['env_var_name'] ) ? (string) $auth['env_var_name'] : '';
		}
	}
	if ( '' === $setting && 'anthropic' === $connector_id ) {
		$setting  = 'connectors_ai_anthropic_api_key';
		$constant = 'ANTHROPIC_API_KEY';
		$env_var  = 'ANTHROPIC_API_KEY';
	}

	if ( $constant && defined( $constant ) ) {
		$val = constant( $constant );
		if ( is_string( $val ) && '' !== $val ) {
			return wi_ai_maybe_decode_key( $val );
		}
	}
	if ( $env_var ) {
		$val = (string) getenv( $env_var );
		if ( '' !== $val ) {
			return wi_ai_maybe_decode_key( $val );
		}
	}
	if ( $setting ) {
		$val = (string) get_option( $setting, '' );
		if ( '' !== $val ) {
			return wi_ai_maybe_decode_key( $val );
		}
	}
	return '';
}

/**
 * @param string $raw_key Plain or base64-encoded key.
 * @return string
 */
function wi_ai_maybe_decode_key( $raw_key ) {
	$raw_key = (string) $raw_key;
	if ( '' === $raw_key ) {
		return '';
	}
	$decoded = base64_decode( $raw_key, true );
	if ( false === $decoded || '' === $decoded ) {
		return $raw_key;
	}
	// Prefer decoded only when it looks like a key (avoid mangling plain keys).
	if ( 0 === strpos( $decoded, 'sk-' ) || 0 === strpos( $decoded, 'pplx-' ) ) {
		return $decoded;
	}
	return $raw_key;
}

/**
 * Admin-facing status for the AI Agent screen.
 *
 * @return array{ready:bool,provider:string,source:string,label:string,connectors_url:string,inclusive_ready:bool}
 */
function wi_ai_provider_status_for_admin() {
	$creds   = wi_ai_resolve_credentials();
	$labels  = array(
		'inclusive'  => __( 'Inclusive Perplexity (WI allowance)', 'webinar-ignition' ),
		'node_relay' => __( 'WI Inclusive (Node relay)', 'webinar-ignition' ),
		'connectors' => __( 'WordPress Connectors (Anthropic / Claude)', 'webinar-ignition' ),
		'option'     => __( 'WebinarIgnition AI provider option', 'webinar-ignition' ),
		'none'       => __( 'No AI key configured', 'webinar-ignition' ),
	);
	$source  = isset( $creds['source'] ) ? $creds['source'] : 'none';
	$incl_key = function_exists( 'wi_ai_inclusive_perplexity_raw_key' ) ? wi_ai_inclusive_perplexity_raw_key() : '';
	return array(
		'ready'           => ! empty( $creds['ready'] ),
		'provider'        => isset( $creds['provider'] ) ? (string) $creds['provider'] : '',
		'source'          => $source,
		'label'           => isset( $labels[ $source ] ) ? $labels[ $source ] : $labels['none'],
		'connectors_url'  => admin_url( 'options-connectors.php' ),
		'inclusive_ready' => ( '' !== $incl_key ),
	);
}
