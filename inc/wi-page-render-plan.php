<?php
/**
 * Page render plan — one deciding resolver for "who renders this WI page".
 *
 * Stufe 1 (2026-09-13): this file only bundles decisions that already exist elsewhere. It
 * changes no output and decides only — the resolver itself writes nothing. The existing readers
 * it calls may cache or persist on their own side: e.g. wi_get_campaign_type() can store
 * wi_campaign_type_{id} on first classification, and wi_page_role() can heal legacy meta data.
 * Callers consume the plan fields instead of repeating the same computation.
 * Three pipelines: legacy_hc | blocks | builder.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_enable_hc_legacy' ) ) {
	/**
	 * Whether the legacy HC (HardCoded) rendering pipeline stays enabled.
	 *
	 * Default true. A site can turn it off with the WI_ENABLE_HC_LEGACY constant or the
	 * wi_enable_hc_legacy filter. Only decides *who* renders — not what a participant sees.
	 *
	 * @return bool
	 */
	function wi_enable_hc_legacy() {
		$enabled = true;
		if ( defined( 'WI_ENABLE_HC_LEGACY' ) ) {
			$enabled = (bool) WI_ENABLE_HC_LEGACY;
		}
		return (bool) apply_filters( 'wi_enable_hc_legacy', $enabled );
	}
}

if ( ! function_exists( 'wi_hc_legacy_blocked' ) ) {
	/**
	 * True when the legacy HC pipeline is switched off for an HC-typed campaign.
	 *
	 * The flag alone is not enough to decide: GB campaigns share several paths with HC (live
	 * room, thank-you asset bundle), so blocking must never hit them. This asks both questions,
	 * so a caller bails out only for a real HC campaign. At flag=true it is always false —
	 * existing sites are byte-for-byte unchanged.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return bool
	 */
	function wi_hc_legacy_blocked( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return false;
		}
		if ( wi_enable_hc_legacy() ) {
			return false;
		}
		return function_exists( 'wi_campaign_uses_hc_bootstrap' ) && wi_campaign_uses_hc_bootstrap( $campaign_id );
	}
}

if ( ! function_exists( 'wi_hc_legacy_should_render' ) ) {
	/**
	 * True only when the legacy HC special path may render for this campaign.
	 *
	 * The one truth behind body AND asset gate: an HC-typed campaign with the legacy pipeline
	 * still on.
	 *   flag on   → HC campaigns only; a GB campaign never gets the HC body or its asset bundle,
	 *   flag off  → never (the existing flag semantics, unchanged),
	 *   unknown/unresolvable campaign id → never.
	 *
	 * The earlier question (wi_hc_legacy_blocked) asked only the flag, so on flag-on a GB page
	 * fell into the legacy body while the asset gate already knew it was GB — a half state.
	 * Callers now read: "! wi_hc_legacy_should_render() ⇒ skip the legacy body/assets".
	 *
	 * @param int $campaign_id Campaign id.
	 * @return bool
	 */
	function wi_hc_legacy_should_render( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return false;
		}
		if ( ! function_exists( 'wi_campaign_uses_hc_bootstrap' ) || ! wi_campaign_uses_hc_bootstrap( $campaign_id ) ) {
			return false;
		}
		return ! wi_hc_legacy_blocked( $campaign_id );
	}
}

if ( ! function_exists( 'wi_page_render_plan_resolve_campaign_id' ) ) {
	/**
	 * Resolve the campaign id for a page exactly the way webinarignition_template_include() does:
	 * webinarignitionx_webinar_id (array-tolerant) → webinarignition_webinar_id → option lookup.
	 *
	 * Read-only: unlike the template_include path this never writes the resolved meta back.
	 *
	 * @param int $post_id Page ID.
	 * @return int Campaign id, 0 when none can be resolved.
	 */
	function wi_page_render_plan_resolve_campaign_id( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return 0;
		}

		$raw = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
		if ( is_array( $raw ) ) {
			$raw = reset( $raw );
		}
		$raw = is_scalar( $raw ) ? trim( (string) $raw ) : '';
		if ( '' === $raw ) {
			$alt = get_post_meta( $post_id, 'webinarignition_webinar_id', true );
			$raw = is_scalar( $alt ) ? trim( (string) $alt ) : '';
		}

		if ( '' === $raw ) {
			// Same fallback the router uses: only when no meta id was stored at all.
			if ( function_exists( 'wi_lookup_campaign_id_for_registration_page' ) ) {
				return (int) wi_lookup_campaign_id_for_registration_page( $post_id );
			}
			return 0;
		}

		$int = filter_var( $raw, FILTER_VALIDATE_INT );
		if ( false !== $int && $int > 0 ) {
			return (int) $int;
		}
		if ( class_exists( 'WebinarignitionManager' ) ) {
			$protected = WebinarignitionManager::webinarignition_is_webinar_id_protected( $raw );
			if ( ! empty( $protected ) ) {
				return (int) $protected;
			}
		}

		return 0;
	}
}

if ( ! function_exists( 'wi_page_render_plan' ) ) {
	/**
	 * The single source of truth for which pipeline renders a WI page.
	 *
	 * Stufe 1: informational only — callers keep their existing branches. Every signal comes from
	 * an already-existing reader, all guarded with function_exists(). The resolver itself writes
	 * nothing; a reader it calls may cache or persist on its own side (wi_get_campaign_type() can
	 * store wi_campaign_type_{id}, wi_page_role() can heal legacy data).
	 *
	 * @param int $post_id     WordPress page ID.
	 * @param int $campaign_id WI campaign id; resolved from post meta when <= 0.
	 * @return array{
	 *     pipeline:string, renderer:string, template:string, mode:string, campaign_type:string,
	 *     theme_category:string, role:string, is_ty:bool, has_wi_template:bool, builder:string,
	 *     builder_any:bool, builder_excluding_sc:bool, builder_outside_content:bool,
	 *     builder_yield:bool, is_room_request:bool, hc_disabled:bool, reason:string
	 * }
	 */
	function wi_page_render_plan( $post_id, $campaign_id = 0 ) {
		$post_id     = (int) $post_id;
		$campaign_id = (int) $campaign_id;

		$plan = array(
			'pipeline'                => 'blocks',
			'renderer'                => 'theme',
			'template'                => '',
			'mode'                    => '',
			'campaign_type'           => 'hc',
			'theme_category'          => 'classic_no_gb',
			'role'                    => 'unknown',
			'is_ty'                   => false,
			'has_wi_template'         => false,
			'builder'                 => '',
			'builder_any'             => false,
			'builder_excluding_sc'    => false,
			'builder_outside_content' => false,
			'builder_yield'           => false,
			'is_room_request'         => false,
			'hc_disabled'             => false,
			'reason'                  => '',
		);

		if ( $post_id <= 0 ) {
			$plan['reason'] = 'no_post';
			return $plan;
		}

		if ( $campaign_id <= 0 && function_exists( 'wi_page_render_plan_resolve_campaign_id' ) ) {
			$campaign_id = (int) wi_page_render_plan_resolve_campaign_id( $post_id );
		}

		// --- signals ---------------------------------------------------------------
		$plan['theme_category'] = function_exists( 'wi_theme_can_render_gb_content' )
			? (string) wi_theme_can_render_gb_content()
			: 'classic_no_gb';

		$plan['role'] = function_exists( 'wi_page_role' )
			? (string) wi_page_role( $post_id )
			: 'unknown';

		$plan['is_ty'] = function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' )
			? (bool) wi_is_wi_dedicated_thank_you_wp_page( $post_id )
			: false;

		if ( function_exists( 'wi_get_page_mode_for_post' ) ) {
			$plan['mode'] = (string) wi_get_page_mode_for_post( $post_id, $campaign_id );
		} elseif ( function_exists( 'wi_get_page_mode' ) ) {
			$plan['mode'] = (string) wi_get_page_mode( $campaign_id );
		}
		if ( function_exists( 'wi_hc_lp_coerce_registration_context_mode' ) ) {
			$plan['mode'] = (string) wi_hc_lp_coerce_registration_context_mode( $post_id, $campaign_id, $plan['mode'] );
		}

		$plan['campaign_type'] = function_exists( 'wi_get_campaign_type' )
			? (string) wi_get_campaign_type( $campaign_id )
			: 'hc';

		$wi_reg_tpl = (string) get_post_meta( $post_id, '_wp_page_template', true );
		if ( '' === $wi_reg_tpl && function_exists( 'get_page_template_slug' ) ) {
			$wi_reg_tpl = (string) get_page_template_slug( $post_id );
		}
		$plan['has_wi_template'] = function_exists( 'webinarignition_is_wi_registration_page_template_meta_value' )
			&& webinarignition_is_wi_registration_page_template_meta_value( $wi_reg_tpl );

		$plan['builder'] = function_exists( 'webinarignition_page_full_page_builder_meta' )
			? (string) webinarignition_page_full_page_builder_meta( $post_id )
			: '';
		$plan['builder_any'] = function_exists( 'webinarignition_post_built_with_layout_builder' )
			&& webinarignition_post_built_with_layout_builder( $post_id );
		$plan['builder_excluding_sc'] = function_exists( 'webinarignition_post_built_with_layout_builder_excluding_sc_link_meta' )
			&& webinarignition_post_built_with_layout_builder_excluding_sc_link_meta( $post_id );
		// Hybrid C: a known full-page builder slug means the layout lives outside post_content.
		$plan['builder_outside_content'] = ( '' !== $plan['builder'] );
		// Hybrid C (Stufe 2): WI yields to a builder only when its layout lives outside
		// post_content. Own field for caller clarity, identical to builder_outside_content.
		$plan['builder_yield'] = (bool) $plan['builder_outside_content'];

		$plan['is_room_request'] = function_exists( 'wi_request_live_webinar_query_flags_active' )
			&& wi_request_live_webinar_query_flags_active();

		// --- landmine guard --------------------------------------------------------
		// A page with no resolvable campaign must not inherit wi_get_campaign_type(0)='hc' or a
		// stray mode and be mistaken for a legacy HC funnel: it is a plain WP page. Bails out
		// before the HC-disabled logging too, so only real campaign pages report.
		if ( $campaign_id <= 0
			&& 'unknown' === $plan['role']
			&& false === $plan['has_wi_template']
			&& false === $plan['is_ty']
			&& false === $plan['is_room_request']
			&& false === $plan['builder_outside_content'] ) {
			$plan['pipeline'] = 'blocks';
			$plan['renderer'] = 'theme';
			$plan['reason']   = 'no_campaign';
			return $plan;
		}

		// --- pipeline --------------------------------------------------------------
		$hc_legacy_enabled = function_exists( 'wi_enable_hc_legacy' ) ? (bool) wi_enable_hc_legacy() : true;
		$is_hc_mode        = in_array( $plan['mode'], array( 'legacy', 'hc_sc_custom' ), true );

		if ( 'hc' === $plan['campaign_type'] && $is_hc_mode && $hc_legacy_enabled ) {
			$plan['pipeline'] = 'legacy_hc';
			$plan['reason']   = 'hc_legacy';
		} else {
			if ( 'hc' === $plan['campaign_type'] && $is_hc_mode && ! $hc_legacy_enabled ) {
				$plan['hc_disabled'] = true;
				$plan['reason']      = $plan['builder_outside_content'] ? 'hc_disabled_builder' : 'hc_disabled_blocks';
				// Once per request per page: make a HC page rendered without the flag visible.
				if ( ! isset( $GLOBALS['wi_page_render_plan_hc_disabled_logged'] )
					|| ! is_array( $GLOBALS['wi_page_render_plan_hc_disabled_logged'] ) ) {
					$GLOBALS['wi_page_render_plan_hc_disabled_logged'] = array();
				}
				if ( empty( $GLOBALS['wi_page_render_plan_hc_disabled_logged'][ $post_id ] ) ) {
					$GLOBALS['wi_page_render_plan_hc_disabled_logged'][ $post_id ] = true;
					if ( function_exists( 'error_log' ) ) {
						error_log(
							sprintf(
								'WebinarIgnition render plan: HC page %1$d (campaign %2$d, mode %3$s) rendered without the legacy HC pipeline (WI_ENABLE_HC_LEGACY=false).',
								$post_id,
								$campaign_id,
								$plan['mode']
							)
						);
					}
				}
			} else {
				$plan['reason'] = $plan['builder_outside_content'] ? 'builder_takeover' : 'native_blocks';
			}
			$plan['pipeline'] = $plan['builder_outside_content'] ? 'builder' : 'blocks';
		}

		// --- renderer (informational in Stufe 1) -----------------------------------
		if ( $plan['is_room_request'] && 'legacy_hc' !== $plan['pipeline'] ) {
			$plan['renderer'] = 'standalone_room';
			$plan['template'] = 'lp/webinar-modern.php';
		} elseif ( 'legacy_hc' === $plan['pipeline'] ) {
			$plan['renderer'] = 'hc_lp';
		} elseif ( 'builder' === $plan['pipeline'] ) {
			$plan['renderer'] = 'builder';
		} elseif ( in_array( $plan['theme_category'], array( 'classic_gb', 'classic_no_gb' ), true )
			&& $plan['has_wi_template']
			&& function_exists( 'webinarignition_wi_landing_should_render_reg_shell' )
			&& webinarignition_wi_landing_should_render_reg_shell( $post_id, $campaign_id ) ) {
			$plan['renderer'] = 'wi_reg_shell';
			$plan['template'] = 'templates/registration/page-webinar-registration.php';
		} else {
			$plan['renderer'] = 'theme';
		}

		return $plan;
	}
}
