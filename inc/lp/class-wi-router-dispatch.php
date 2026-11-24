<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WI_ROUTER_DISPATCH_ENABLED' ) ) {
	define( 'WI_ROUTER_DISPATCH_ENABLED', true );
}

/**
 * P18 — engine-aware render-path resolver (HC funnel vs GB native vs passthrough).
 */

if ( ! function_exists( 'wi_resolve_render_path' ) ) {
	/**
	 * @param int $post_id     Current WP post ID (0 = unknown).
	 * @param int $campaign_id Campaign ID (0 = derive from post).
	 * @return string gb_native|hc_funnel|hc_shell|builder|passthrough
	 */
	function wi_resolve_render_path( $post_id = 0, $campaign_id = 0 ) {
		static $cache = array();

		if ( defined( 'WI_ROUTER_DISPATCH_ENABLED' ) && ! WI_ROUTER_DISPATCH_ENABLED ) {
			return 'passthrough';
		}

		$post_id     = absint( $post_id );
		$campaign_id = absint( $campaign_id );

		if ( $post_id <= 0 && isset( $GLOBALS['post'] ) && $GLOBALS['post'] instanceof WP_Post ) {
			$post_id = (int) $GLOBALS['post']->ID;
		}

		$key = $post_id . ':' . $campaign_id;
		if ( isset( $cache[ $key ] ) ) {
			return $cache[ $key ];
		}

		if ( function_exists( 'webinarignition_is_builder_editor_request' ) && webinarignition_is_builder_editor_request() ) {
			$cache[ $key ] = 'builder';
			return 'builder';
		}

		if ( $campaign_id <= 0 && $post_id > 0 && function_exists( 'wi_resolve_webinar_id_from_post_id' ) ) {
			$derived = wi_resolve_webinar_id_from_post_id( $post_id );
			if ( ! empty( $derived ) ) {
				$campaign_id = (int) $derived;
			}
		}

		// HC off (WI_ENABLE_HC_LEGACY=false) for an HC campaign: never report an HC path — the
		// caller falls through to the GB/theme pipeline. GB campaigns are untouched.
		if ( $campaign_id > 0 && function_exists( 'wi_is_hc' ) && wi_is_hc( $campaign_id )
			&& ! ( function_exists( 'wi_hc_legacy_blocked' ) && wi_hc_legacy_blocked( $campaign_id ) ) ) {
			if ( isset( $_GET['thankyou'] ) || isset( $_GET['confirmed'] ) || isset( $_GET['live'] ) || isset( $_GET['webinar'] ) || isset( $_GET['replay'] ) || ( ! empty( $_GET['wi_state'] ) && in_array( sanitize_key( wp_unslash( (string) $_GET['wi_state'] ) ), array( 'live', 'replay', 'thankyou' ), true ) ) ) {
				$cache[ $key ] = 'hc_funnel';
				return 'hc_funnel';
			}
			$cache[ $key ] = 'hc_shell';
			return 'hc_shell';
		}

		if ( $campaign_id > 0 && function_exists( 'wi_is_gb' ) && wi_is_gb( $campaign_id ) ) {
			$cache[ $key ] = 'gb_native';
			return 'gb_native';
		}

		$cache[ $key ] = 'passthrough';
		return 'passthrough';
	}
}

if ( ! function_exists( 'wi_get_render_path' ) ) {
	/**
	 * Cached render path for current (or given) post/campaign.
	 *
	 * @param int $post_id     WP post ID (0 = queried object).
	 * @param int $campaign_id Campaign ID (0 = derive).
	 * @return string
	 */
	function wi_get_render_path( $post_id = 0, $campaign_id = 0 ) {
		$post_id     = absint( $post_id );
		$campaign_id = absint( $campaign_id );
		if ( $post_id <= 0 ) {
			$post_id = (int) get_queried_object_id();
		}
		if ( ! empty( $GLOBALS['wi_render_path'] ) && is_string( $GLOBALS['wi_render_path'] )
			&& $post_id === (int) get_queried_object_id() && $campaign_id <= 0 ) {
			return (string) $GLOBALS['wi_render_path'];
		}
		$path = wi_resolve_render_path( $post_id, $campaign_id );
		if ( $post_id === (int) get_queried_object_id() || $post_id <= 0 ) {
			$GLOBALS['wi_render_path'] = $path;
		}
		return $path;
	}
}

if ( ! function_exists( 'wi_router_resolve_campaign_id_for_post' ) ) {
	/**
	 * Resolve campaign id from page meta / TY helpers.
	 *
	 * @param int $post_id Page ID.
	 * @return int
	 */
	function wi_router_resolve_campaign_id_for_post( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id <= 0 ) {
			return 0;
		}
		$meta = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
		if ( is_array( $meta ) ) {
			$meta = reset( $meta );
		}
		$meta = is_scalar( $meta ) ? trim( (string) $meta ) : '';
		if ( '' !== $meta && is_numeric( $meta ) ) {
			return (int) $meta;
		}
		if ( function_exists( 'wi_ty_resolve_campaign_id_for_post' ) ) {
			return (int) wi_ty_resolve_campaign_id_for_post( $post_id );
		}
		if ( function_exists( 'wi_lookup_campaign_id_for_registration_page' ) ) {
			return (int) wi_lookup_campaign_id_for_registration_page( $post_id );
		}
		return 0;
	}
}

if ( ! function_exists( 'wi_router_maybe_redirect_surface_mismatch' ) ) {
	/**
	 * Redirect TY hits away from wrong surface (Reg page, cross-engine slug).
	 *
	 * @return void
	 */
	function wi_router_maybe_redirect_surface_mismatch() {
		if ( is_admin() || ! is_singular( 'page' ) ) {
			return;
		}
		if ( class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_url_is_preview_page() ) {
			return;
		}
		if ( ! function_exists( 'wi_ty_is_confirmed_request' ) || ! wi_ty_is_confirmed_request() ) {
			return;
		}
		if ( function_exists( 'wi_request_live_webinar_query_flags_active' ) && wi_request_live_webinar_query_flags_active() ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id <= 0 || ! class_exists( 'WebinarignitionManager' ) ) {
			return;
		}
		$campaign_id = wi_router_resolve_campaign_id_for_post( $post_id );
		if ( $campaign_id <= 0 ) {
			return;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! is_object( $webinar_data ) ) {
			return;
		}
		$path = wi_get_render_path( $post_id, $campaign_id );
		if ( function_exists( 'wi_page_id_is_registration_surface' ) && wi_page_id_is_registration_surface( $post_id, $webinar_data ) ) {
			if ( function_exists( 'wi_ty_redirect_to_canonical_page_if_needed' ) ) {
				wi_ty_redirect_to_canonical_page_if_needed( $webinar_data, $campaign_id );
			}
			if ( function_exists( 'wi_ty_redirect_to_admin_custom_thankyou_if_needed' ) ) {
				wi_ty_redirect_to_admin_custom_thankyou_if_needed( $webinar_data, $campaign_id );
			}
		}
		if ( 'hc_funnel' === $path && function_exists( 'wi_post_is_thankyou_surface' ) && ! wi_post_is_thankyou_surface( $post_id, $webinar_data )
			&& function_exists( 'webinarignition_get_thankyou_confirmed_url' ) ) {
			$lid = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$target = webinarignition_get_thankyou_confirmed_url( $webinar_data, $lid );
			if ( '' !== (string) $target && isset( $_SERVER['REQUEST_URI'] ) ) {
				$_wi_req = home_url( wp_unslash( $_SERVER['REQUEST_URI'] ) );
				if ( untrailingslashit( (string) $_wi_req ) !== untrailingslashit( (string) $target ) ) {
					// Through the one funnel: a host who edits this page keeps it (E6.4).
					if ( function_exists( 'wi_ty_safe_redirect_if_different' ) ) {
						wi_ty_safe_redirect_if_different( $target );
						return;
					}
					wp_safe_redirect( $target );
					exit;
				}
			}
		}
	}
}

if ( ! function_exists( 'wi_router_try_handle_confirmed_ty' ) ) {
	/**
	 * Engine-aware confirmed TY dispatch (HC funnel vs GB native).
	 *
	 * @param object $webinar_data Campaign row.
	 * @param int    $campaign_id  Campaign id.
	 * @param string $template     Incoming template path.
	 * @return array{handled:bool,template:string}
	 */
	function wi_router_try_handle_confirmed_ty( $webinar_data, $campaign_id, $template ) {
		$path = wi_get_render_path( 0, (int) $campaign_id );
		if ( 'hc_funnel' === $path && function_exists( 'wi_router_hc_try_render_confirmed_ty' ) ) {
			return wi_router_hc_try_render_confirmed_ty( $webinar_data, $campaign_id, $template );
		}
		if ( 'gb_native' === $path && function_exists( 'wi_router_gb_try_prepare_confirmed_ty' ) ) {
			return wi_router_gb_try_prepare_confirmed_ty( $webinar_data, $campaign_id, $template );
		}
		return array(
			'handled'  => false,
			'template' => (string) $template,
		);
	}
}

if ( ! function_exists( 'wi_router_filter_template' ) ) {
	/**
	 * Early webinarignition_template filter — HC/GB confirmed TY before legacy funnel.
	 *
	 * @param string $template     Template path.
	 * @param object $webinar_data Campaign data.
	 * @return string
	 */
	function wi_router_filter_template( $template, $webinar_data ) {
		if ( ! empty( $GLOBALS['wi_router_template_handled'] ) ) {
			return $template;
		}
		if ( ! is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
			return $template;
		}
		if ( ! function_exists( 'wi_ty_is_confirmed_request' ) || ! wi_ty_is_confirmed_request() ) {
			return $template;
		}
		$campaign_id = (int) $webinar_data->id;
		$_wi_router  = wi_router_try_handle_confirmed_ty( $webinar_data, $campaign_id, $template );
		if ( empty( $_wi_router['handled'] ) ) {
			return $template;
		}
		$GLOBALS['wi_router_template_handled'] = true;
		return (string) $_wi_router['template'];
	}
}

if ( ! function_exists( 'wi_router_bootstrap_hooks' ) ) {
	add_action(
		'template_redirect',
		function () {
			if ( is_admin() ) {
				return;
			}
			$post_id = get_queried_object_id();
			$campaign_id = wi_router_resolve_campaign_id_for_post( $post_id );
			$GLOBALS['wi_render_path'] = wi_resolve_render_path( $post_id, $campaign_id );
			wi_router_maybe_redirect_surface_mismatch();
		},
		2
	);
	add_filter( 'webinarignition_template', 'wi_router_filter_template', 5, 2 );
}
