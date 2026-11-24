<?php
/**
 * Participant access: valid lead context vs host/admin preview bypass.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_participant_lid_is_placeholder' ) ) {
	/**
	 * True when lid query is empty or a template/host placeholder, not a real lead hash.
	 *
	 * @param string $lid_raw Raw lid from request.
	 * @return bool
	 */
	function wi_participant_lid_is_placeholder( $lid_raw ) {
		$lid_norm = trim( rawurldecode( (string) $lid_raw ) );
		if ( '' === $lid_norm ) {
			return true;
		}
		if ( 0 === strcasecmp( $lid_norm, '[lead_id]' ) ) {
			return true;
		}
		if ( '11111' === $lid_norm ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_participant_request_is_host_preview' ) ) {
	/**
	 * Logged-in host/editor preview (not a guest hitting ?preview=true).
	 *
	 * @param int $post_id Current page ID.
	 * @return bool
	 */
	function wi_participant_request_is_host_preview( $post_id = 0 ) {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		if ( class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_url_is_preview_page() ) {
			return true;
		}
		if ( isset( $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) ) && current_user_can( 'edit_posts' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}
		$lid_raw = isset( $_GET['lid'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '11111' === $lid_raw && function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active() ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_participant_has_valid_access' ) ) {
	/**
	 * True when the visitor may view a non-registration participant surface.
	 *
	 * @param int         $campaign_id  Webinar campaign ID.
	 * @param object|null $webinar_data Optional webinar object.
	 * @param int         $post_id      Current page ID.
	 * @return bool
	 */
	function wi_participant_has_valid_access( $campaign_id, $webinar_data = null, $post_id = 0 ) {
		$campaign_id = (int) $campaign_id;
		$post_id     = (int) $post_id;
		if ( $post_id <= 0 ) {
			$post_id = (int) get_queried_object_id();
		}
		if ( wi_participant_request_is_host_preview( $post_id ) ) {
			return true;
		}
		if ( $campaign_id <= 0 ) {
			return false;
		}
		if ( null === $webinar_data && class_exists( 'WebinarignitionManager' ) ) {
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		}
		$lid_raw = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// Explicit non-placeholder lid in the URL is authoritative: resolve in DB or deny.
		// Do not fall through to the access cookie (that "healed" tampered lids after a prior visit).
		if ( ! wi_participant_lid_is_placeholder( $lid_raw ) ) {
			if ( ! is_object( $webinar_data ) ) {
				return false;
			}
			// Hash-gate: a personal link carries a 40-hex hash. A numeric/foreign ?lid must DENY
			// here (null) and never fall through to the access cookie. Use the ONE central
			// resolver so the numeric gate and the host guard both apply; it returns null for a
			// numeric lid outside a host preview and for an unknown hash (allow_synthetic=false).
			// The participant's OWN numeric id echoed from their own signed cookie stays allowed.
			if ( ctype_digit( (string) $lid_raw )
				&& function_exists( 'wi_lid_matches_current_participant_cookie' )
				&& wi_lid_matches_current_participant_cookie( $lid_raw ) ) {
				return true;
			}
			if ( function_exists( 'wi_resolve_participant_lead' ) ) {
				$lead = wi_resolve_participant_lead( $lid_raw, $webinar_data, false );
			} elseif ( function_exists( 'webinarignition_get_lead_info' ) ) {
				$lead = webinarignition_get_lead_info( $lid_raw, $webinar_data, false );
			} else {
				return false;
			}
			return ( ! empty( $lead ) && is_object( $lead ) );
		}
		if ( function_exists( 'wi_webinar_cookie_get_participant' ) ) {
			$cp = wi_webinar_cookie_get_participant( $campaign_id );
			if ( ! empty( $cp ) && ! empty( $cp->ID ) ) {
				return true;
			}
		}
		if ( '11111' === trim( $lid_raw ) && is_object( $webinar_data ) && function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active( $webinar_data ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_request_is_participant_room_join' ) ) {
	/**
	 * True when the request is a live/replay room join (not TY/registration).
	 *
	 * @return bool
	 */
	function wi_request_is_participant_room_join() {
		if ( isset( $_GET['confirmed'] ) || isset( $_GET['thankyou'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}
		if ( function_exists( 'wi_request_live_webinar_query_flags_active' ) && wi_request_live_webinar_query_flags_active() ) {
			return true;
		}
		if ( isset( $_GET['replay'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}
		if ( isset( $_GET['watch_type'] ) && is_scalar( $_GET['watch_type'] ) && 'replay' === sanitize_text_field( wp_unslash( (string) $_GET['watch_type'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_participant_live_join_requires_valid_access' ) ) {
	/**
	 * True when a live/replay join request lacks a valid participant (or host preview) context.
	 *
	 * @param int         $campaign_id  Webinar campaign ID.
	 * @param object|null $webinar_data Optional webinar object.
	 * @param int         $post_id      Current page ID.
	 * @return bool
	 */
	function wi_participant_live_join_requires_valid_access( $campaign_id, $webinar_data = null, $post_id = 0 ) {
		if ( ! function_exists( 'wi_request_is_participant_room_join' ) || ! wi_request_is_participant_room_join() ) {
			return false;
		}
		return ! wi_participant_has_valid_access( $campaign_id, $webinar_data, $post_id );
	}
}

if ( ! function_exists( 'wi_maybe_redirect_guest_unauthorized_live_join' ) ) {
	/**
	 * Redirect guests with invalid/missing lid away from live/replay room to registration.
	 *
	 * Registered at priority -1 so it runs before standalone Modern Room (priority 0).
	 *
	 * @param object|null $webinar_data Optional campaign row (resolved from page when null).
	 * @param int         $post_id      Optional current page ID.
	 * @return void
	 */
	function wi_maybe_redirect_guest_unauthorized_live_join( $webinar_data = null, $post_id = 0 ) {
		if ( is_admin() ) {
			return;
		}
		if ( ! function_exists( 'wi_request_is_participant_room_join' ) || ! wi_request_is_participant_room_join() ) {
			return;
		}
		$post_id = (int) $post_id;
		if ( $post_id < 1 ) {
			$post_id = (int) get_queried_object_id();
		}
		if ( $post_id < 1 && function_exists( 'wi_resolve_live_join_flow_post_id' ) ) {
			$post_id = (int) wi_resolve_live_join_flow_post_id();
		}
		if ( $post_id < 1 ) {
			return;
		}
		if ( function_exists( 'wi_participant_request_is_host_preview' ) && wi_participant_request_is_host_preview( $post_id ) ) {
			return;
		}
		$campaign_id = 0;
		if ( is_object( $webinar_data ) && ! empty( $webinar_data->id ) ) {
			$campaign_id = (int) $webinar_data->id;
		}
		if ( $campaign_id < 1 ) {
			$campaign_id = absint( get_post_meta( $post_id, 'webinarignitionx_webinar_id', true ) );
		}
		if ( $campaign_id < 1 ) {
			$campaign_id = absint( get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true ) );
		}
		if ( $campaign_id < 1 && function_exists( 'wi_lookup_campaign_id_for_registration_page' ) ) {
			$campaign_id = (int) wi_lookup_campaign_id_for_registration_page( $post_id );
		}
		if ( $campaign_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return;
		}
		if ( ! is_object( $webinar_data ) ) {
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		}
		if ( ! is_object( $webinar_data ) ) {
			return;
		}
		if ( function_exists( 'wi_post_is_wi_registration_page' ) && wi_post_is_wi_registration_page( $post_id, $webinar_data ) && function_exists( 'wi_resolve_webinar_room_base_url' ) && isset( $_SERVER['REQUEST_URI'] ) ) {
			$_wi_room_base = wi_resolve_webinar_room_base_url( $webinar_data, $post_id );
			if ( '' !== (string) $_wi_room_base ) {
				$_wi_room_path = untrailingslashit( (string) wp_parse_url( $_wi_room_base, PHP_URL_PATH ) );
				$_wi_cur_path  = untrailingslashit( (string) wp_parse_url( home_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) );
				if ( $_wi_room_path !== $_wi_cur_path ) {
					return;
				}
			}
		}
		// #A1041 Draft mail pause: soft-redirect valid-lid joins away from the room while unpublished.
		// Host/editor preview already bypassed above (wi_participant_request_is_host_preview).
		$wi_is_draft = function_exists( 'wi_campaign_is_draft' ) && wi_campaign_is_draft( $webinar_data );
		if ( ! $wi_is_draft && ! wi_participant_live_join_requires_valid_access( $campaign_id, $webinar_data, $post_id ) ) {
			return;
		}
		$reg_url = '';
		if ( function_exists( 'wi_get_campaign_registration_page_id' ) ) {
			$reg_pid = (int) wi_get_campaign_registration_page_id( $campaign_id );
			if ( $reg_pid > 0 ) {
				$reg_url = get_permalink( $reg_pid );
			}
		}
		if ( empty( $reg_url ) ) {
			$reg_url = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'registration' );
		}
		if ( empty( $reg_url ) ) {
			return;
		}
		if ( isset( $_SERVER['REQUEST_URI'] ) ) {
			$_wi_reg_path = untrailingslashit( (string) wp_parse_url( $reg_url, PHP_URL_PATH ) );
			$_wi_cur_path = untrailingslashit( (string) wp_parse_url( home_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) );
			if ( $_wi_reg_path === $_wi_cur_path ) {
				return;
			}
		}
		if ( $wi_is_draft ) {
			$reg_url = add_query_arg( 'wi_draft', '1', $reg_url );
		}
		// Own exception for the host: the room stays open for him even without a lead hash,
		// because he is the one who has to see and edit it (G6). Participants are unchanged.
		if ( function_exists( 'wi_user_can_bypass_wi_funnel_guest_redirects' )
			&& wi_user_can_bypass_wi_funnel_guest_redirects( (int) get_queried_object_id() ) ) {
			if ( function_exists( 'wi_ty_suppressed_redirect' ) ) {
				wi_ty_suppressed_redirect( $reg_url, 'room' );
			}
			return;
		}
		if ( function_exists( 'wi_send_participant_nocache_headers' ) ) {
			wi_send_participant_nocache_headers();
		} else {
			nocache_headers();
		}
		wp_safe_redirect( esc_url_raw( $reg_url ) );
		exit;
	}
}
if ( ! function_exists( 'wi_participant_room_join_force_nocache' ) ) {
	/**
	 * Emit no-cache headers early on live/replay joins so OpenLiteSpeed never stores room HTML.
	 *
	 * @return void
	 */
	function wi_participant_room_join_force_nocache() {
		if ( is_admin() ) {
			return;
		}
		if ( ! function_exists( 'wi_request_is_participant_room_join' ) || ! wi_request_is_participant_room_join() ) {
			return;
		}
		if ( function_exists( 'wi_send_participant_nocache_headers' ) ) {
			wi_send_participant_nocache_headers();
		}
	}
}
add_action( 'template_redirect', 'wi_participant_room_join_force_nocache', -2 );
add_action( 'template_redirect', 'wi_maybe_redirect_guest_unauthorized_live_join', -1 );
