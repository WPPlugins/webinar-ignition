<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * P18/P17 — GB native router (theme / block TY surfaces).
 */

if ( ! function_exists( 'wi_router_gb_try_prepare_confirmed_ty' ) ) {
	function wi_router_gb_try_prepare_confirmed_ty( $webinar_data, $campaign_id, $template ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 || ! is_object( $webinar_data ) ) {
			return array(
				'handled'  => false,
				'template' => (string) $template,
			);
		}
		if ( ! function_exists( 'wi_is_gb' ) || ! wi_is_gb( $campaign_id ) ) {
			return array(
				'handled'  => false,
				'template' => (string) $template,
			);
		}
		if ( ! function_exists( 'wi_ty_is_confirmed_request' ) || ! wi_ty_is_confirmed_request() ) {
			return array(
				'handled'  => false,
				'template' => (string) $template,
			);
		}

		set_query_var( 'webinarignition_page', 'thank_you' );
		set_query_var( 'webinar_data', $webinar_data );
		set_query_var( 'webinar_id', $campaign_id );
		set_query_var( 'wi_webinar_id', $campaign_id );

		if ( function_exists( 'wi_ty_redirect_to_canonical_page_if_needed' ) ) {
			wi_ty_redirect_to_canonical_page_if_needed( $webinar_data, $campaign_id );
		}
		if ( function_exists( 'wi_mark_lead_confirmed_once' ) ) {
			wi_mark_lead_confirmed_once( $webinar_data );
		}
		if ( function_exists( 'wi_ty_redirect_confirmed_to_live_room_if_master_live' ) ) {
			wi_ty_redirect_confirmed_to_live_room_if_master_live();
		}

		return array(
			'handled'  => true,
			'template' => (string) $template,
		);
	}
}

if ( ! function_exists( 'wi_router_gb_try_closed_page_passthrough' ) ) {
	function wi_router_gb_try_closed_page_passthrough( $template, $post, $webinar_data, $webinar_id ) {
		if ( ! ( $post instanceof WP_Post ) || empty( $webinar_id ) || ! is_object( $webinar_data ) ) {
			return array( 'handled' => false, 'template' => $template );
		}
		if ( ! function_exists( 'wi_is_gb' ) || ! wi_is_gb( (int) $webinar_id ) ) {
			return array( 'handled' => false, 'template' => $template );
		}
		if (
			( function_exists( 'wi_request_live_webinar_query_flags_active' ) && ! wi_request_live_webinar_query_flags_active() )
			|| ( ! function_exists( 'wi_request_live_webinar_query_flags_active' ) && ! isset( $_GET['live'], $_GET['webinar'] ) ) // WI_LEGACY_ROOM_QUERY
		) {
			return array( 'handled' => false, 'template' => $template );
		}
		if ( ! isset( $webinar_data->webinar_switch ) || 'closed' !== (string) $webinar_data->webinar_switch ) {
			return array( 'handled' => false, 'template' => $template );
		}
		set_query_var( 'webinar_data', $webinar_data );
		set_query_var( 'webinar_id', $webinar_id );
		set_query_var( 'webinarignition_page', 'closed' );
		if ( function_exists( 'wi_user_can_bypass_wi_funnel_guest_redirects' ) && wi_user_can_bypass_wi_funnel_guest_redirects( (int) $post->ID ) ) {
			return array( 'handled' => true, 'template' => $template );
		}
		$_wi_lo_lid = isset( $_GET['lid'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) ) : '';
		if ( '' !== $_wi_lo_lid && '[lead_id]' !== strtolower( $_wi_lo_lid ) ) {
			return array( 'handled' => true, 'template' => $template );
		}
		$_wi_lo_pm = function_exists( 'wi_get_page_mode_for_post' ) ? wi_get_page_mode_for_post( (int) $post->ID, (int) $webinar_id ) : 'legacy';
		if ( 'gutenberg' === (string) $_wi_lo_pm || ( function_exists( 'wi_is_gb_sc_mode' ) && wi_is_gb_sc_mode( $_wi_lo_pm ) ) ) {
			return array( 'handled' => true, 'template' => $template );
		}
		return array( 'handled' => false, 'template' => $template );
	}
}

if ( ! function_exists( 'wi_router_gb_try_reg_ty_preview' ) ) {
	function wi_router_gb_try_reg_ty_preview( $template, $post, $webinar_data, $webinar_id ) {
		if ( ! ( $post instanceof WP_Post ) || empty( $webinar_id ) || ! is_object( $webinar_data ) ) {
			return array( 'handled' => false, 'template' => $template );
		}
		if ( ! function_exists( 'wi_is_gb' ) || ! wi_is_gb( (int) $webinar_id ) ) {
			return array( 'handled' => false, 'template' => $template );
		}
		if (
			wi_is_wi_dedicated_thank_you_wp_page( (int) $post->ID )
			|| ! function_exists( 'wi_post_is_wi_registration_page' )
			|| ! wi_post_is_wi_registration_page( (int) $post->ID, $webinar_data )
			|| ( function_exists( 'wi_request_live_webinar_query_flags_active' ) && wi_request_live_webinar_query_flags_active() )
			|| ( isset( $_GET['webinar'] ) && ! isset( $_GET['thankyou'] ) && ! isset( $_GET['confirmed'] ) )
		) {
			return array( 'handled' => false, 'template' => $template );
		}
		$_wi_reg_ty_preview = isset( $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) );
		if ( ! $_wi_reg_ty_preview && class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_url_is_preview_page() ) {
			$_wi_reg_ty_preview = true;
		}
		if ( ! $_wi_reg_ty_preview ) {
			return array( 'handled' => false, 'template' => $template );
		}
		$_wi_ty_resolved_id = function_exists( 'wi_resolve_campaign_thankyou_page_id' )
			? (int) wi_resolve_campaign_thankyou_page_id( $webinar_data )
			: ( ! empty( $webinar_data->custom_thankyou_page ) ? (int) $webinar_data->custom_thankyou_page : 0 );
		if ( $_wi_ty_resolved_id > 0 && $_wi_ty_resolved_id !== (int) $post->ID ) {
			// Own exception for the host: he keeps the registration page he edits instead of
			// being carried to the thank-you page (G6, E6.5).
			if ( function_exists( 'wi_user_can_bypass_wi_funnel_guest_redirects' )
				&& wi_user_can_bypass_wi_funnel_guest_redirects( (int) $post->ID ) ) {
				if ( function_exists( 'wi_ty_suppressed_redirect' ) ) {
					$wi_ty_preview_target = class_exists( 'WebinarignitionManager' )
						? WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'thank_you' )
						: get_permalink( $_wi_ty_resolved_id );
					wi_ty_suppressed_redirect( (string) $wi_ty_preview_target, 'other_thankyou_page' );
				}
				return array( 'handled' => false, 'template' => $template );
			}
			$_wi_ty_prev_url = class_exists( 'WebinarignitionManager' )
				? WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'thank_you' )
				: get_permalink( $_wi_ty_resolved_id );
			if ( $_wi_ty_prev_url ) {
				wp_safe_redirect(
					add_query_arg(
						array(
							'lid'     => '[lead_id]',
							'preview' => 'true',
						),
						$_wi_ty_prev_url
					)
				);
				exit;
			}
		}
		set_query_var( 'webinar_data', $webinar_data );
		set_query_var( 'webinar_id', $webinar_id );
		$_wi_reg_ty_preview_result = webinarignition_display_thank_you_page( $webinar_data, $webinar_id );
		if ( true === $_wi_reg_ty_preview_result ) {
			return array( 'handled' => true, 'template' => $template );
		}
		set_query_var( 'webinarignition_page', 'thank_you' );
		return array( 'handled' => true, 'template' => $template );
	}
}

if ( ! function_exists( 'wi_router_gb_try_inline_reg_ty' ) ) {
	function wi_router_gb_try_inline_reg_ty( $template, $post, $webinar_data, $webinar_id ) {
		if ( ! ( $post instanceof WP_Post ) || empty( $webinar_id ) || ! is_object( $webinar_data ) ) {
			return array( 'handled' => false, 'template' => $template );
		}
		if (
			wi_is_wi_dedicated_thank_you_wp_page( (int) $post->ID )
			|| ! empty( $webinar_data->custom_thankyou_page )
			|| empty( $_GET['lid'] )
			|| ! ( isset( $_GET['confirmed'] ) || isset( $_GET['thankyou'] ) )
			|| ! function_exists( 'wi_post_is_wi_registration_page' )
			|| ! wi_post_is_wi_registration_page( (int) $post->ID, $webinar_data )
			|| ( function_exists( 'wi_request_live_webinar_query_flags_active' ) && wi_request_live_webinar_query_flags_active() )
			|| (
				function_exists( 'wi_is_gb' )
				&& wi_is_gb( (int) $webinar_id )
				&& function_exists( 'wi_resolve_campaign_thankyou_page_id' )
				&& (int) wi_resolve_campaign_thankyou_page_id( $webinar_data ) > 0
			)
		) {
			return array( 'handled' => false, 'template' => $template );
		}
		$_wi_inline_ty_lid = trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) );
		if ( '' === $_wi_inline_ty_lid || '[lead_id]' === strtolower( $_wi_inline_ty_lid ) ) {
			return array( 'handled' => false, 'template' => $template );
		}
		set_query_var( 'webinar_data', $webinar_data );
		set_query_var( 'webinar_id', $webinar_id );
		$_wi_inline_ty = webinarignition_display_thank_you_page( $webinar_data, $webinar_id );
		if ( true === $_wi_inline_ty ) {
			return array( 'handled' => true, 'template' => $template );
		}
		return array( 'handled' => true, 'template' => $template );
	}
}

if ( ! function_exists( 'wi_router_gb_try_main_webinar_passthrough' ) ) {
	function wi_router_gb_try_main_webinar_passthrough( $template, $post, $webinar_data, $webinar_id, $wi_webinar_page_id ) {
		if ( ! ( $post instanceof WP_Post ) || (int) $post->ID !== (int) $wi_webinar_page_id || ! is_object( $webinar_data ) ) {
			return array( 'handled' => false, 'template' => $template );
		}
		if ( ! function_exists( 'wi_get_page_mode_for_post' ) || ! function_exists( 'wi_is_gb_sc_mode' ) ) {
			return array( 'handled' => false, 'template' => $template );
		}
		$_wi_main_pm = wi_get_page_mode_for_post( (int) $post->ID, (int) $webinar_id );
		if ( 'gutenberg' !== (string) $_wi_main_pm && ! wi_is_gb_sc_mode( $_wi_main_pm ) ) {
			// mode 'none'/'' on a GB main container is an empty page: no WI shortcode, no
			// builder, nothing meant to render. The legacy HC registration fallback the caller
			// would run after handled=false is NOT a surface for it, so never fall through.
			//
			// With a registration page anywhere (stored default OR the resolver the rest of the
			// system uses): send the participant there (same shape as the gutenberg branch below).
			// Only when there is truly nothing to send them to: render nothing (handled=true) and
			// let the dashboard alarm offer the repair.
			//
			// Carve-out lifted (Tobias 2026-09-27): the earlier "def='' keeps rendering legacy"
			// exception is gone — staging 158/3364 changes with it.
			if ( function_exists( 'wi_router_gb_main_page_without_wi_surface' )
				&& wi_router_gb_main_page_without_wi_surface( (int) $post->ID, (int) $webinar_id ) ) {
				$_wi_main_target = function_exists( 'wi_router_gb_main_page_registration_target' )
					? (int) wi_router_gb_main_page_registration_target( (int) $post->ID, (int) $webinar_id, $webinar_data )
					: 0;
				// No editor/preview exception: this page has no WI surface, so there is nothing to
				// look at. Everyone — guest and logged-in host alike — goes to the registration page
				// when one exists; only truly no-target pages fall through to handled=true (alarm).
				if ( $_wi_main_target > 0 ) {
					wp_safe_redirect( get_permalink( $_wi_main_target ) );
					exit;
				}
				return array( 'handled' => true, 'template' => $template );
			}
			return array( 'handled' => false, 'template' => $template );
		}
		$_wi_def_reg = isset( $webinar_data->default_registration_page ) ? absint( $webinar_data->default_registration_page ) : 0;
		if ( $_wi_def_reg > 0 && (int) $post->ID !== $_wi_def_reg && function_exists( 'wi_user_can_bypass_wi_funnel_guest_redirects' ) && ! wi_user_can_bypass_wi_funnel_guest_redirects( (int) $post->ID ) ) {
			wp_safe_redirect( get_permalink( $_wi_def_reg ) );
			exit;
		}
		return array( 'handled' => true, 'template' => $template );
	}
}

if ( ! function_exists( 'wi_router_gb_try_template_cb_early' ) ) {
	function wi_router_gb_try_template_cb_early( $template, $webinar_data, $webinar_id, $post ) {
		if ( ! function_exists( 'wi_is_gb' ) || ! wi_is_gb( (int) $webinar_id ) ) {
			return array( 'handled' => false, 'template' => $template );
		}
		foreach ( array(
			'wi_router_gb_try_closed_page_passthrough',
			'wi_router_gb_try_reg_ty_preview',
			'wi_router_gb_try_inline_reg_ty',
		) as $_fn ) {
			if ( function_exists( $_fn ) ) {
				$_r = call_user_func( $_fn, $template, $post, $webinar_data, $webinar_id );
				if ( ! empty( $_r['handled'] ) ) {
					return $_r;
				}
			}
		}
		return array( 'handled' => false, 'template' => $template );
	}
}
