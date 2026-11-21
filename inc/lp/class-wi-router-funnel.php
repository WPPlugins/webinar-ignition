<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * P17 — Legacy funnel router (countdown / TY / live / replay / closed on flow page).
 */

if ( ! function_exists( 'wi_router_funnel_handle_flow_page' ) ) {
	/**
	 * Render participant funnel branch when on canonical flow page ($wi_on_flow_page).
	 *
	 * @param object     $webinar_data   Campaign row.
	 * @param int        $webinar_id     Campaign id.
	 * @param string     $webinar_status live|countdown|replay|closed|unsubscribe|''.
	 * @param array      $input_get      Sanitized GET snapshot.
	 * @param bool       $timeover       Watch limit exceeded.
	 * @param object|null $lead          Lead row.
	 * @return void
	 */
	function wi_router_funnel_handle_flow_page( $webinar_data, $webinar_id, $webinar_status, $input_get, $timeover, $lead ) {
		// HC off for this campaign: no legacy funnel shell (countdown/TY/live/replay/closed).
		// GB campaigns are never blocked here. A modern-room live join is a native/GB surface
		// even on an HC-typed campaign, so it is explicitly exempt and keeps rendering.
		if ( function_exists( 'wi_hc_legacy_blocked' ) && wi_hc_legacy_blocked( (int) $webinar_id ) ) {
			// Same post-id resolution as the caller (wi_try_standalone_modern_room_funnel_for_post):
			// on template_redirect get_queried_object_id() can be 0 while the live-join flow page is
			// only reachable via wi_resolve_live_join_flow_post_id() — using the weaker reader here
			// would drop the exemption and hide the modern room from an HC live join at flag=false.
			$_wi_funnel_pid = function_exists( 'wi_resolve_live_join_flow_post_id' )
				? (int) wi_resolve_live_join_flow_post_id()
				: (int) get_queried_object_id();
			$_wi_funnel_modern_room = function_exists( 'wi_should_render_standalone_modern_room' )
				&& wi_should_render_standalone_modern_room( $webinar_data, (int) $webinar_id, $_wi_funnel_pid );
			if ( ! $_wi_funnel_modern_room ) {
				return;
			}
		}
		// Clean room URLs carry ?wi_state=live|replay instead of ?live&webinar. Seed the legacy snapshot
		// keys so branches below (live-room countdown, host preview) match for clean and legacy URLs.
		if ( ! empty( $_GET['wi_state'] ) ) {
			$_wi_state_fn = sanitize_key( wp_unslash( (string) $_GET['wi_state'] ) );
			if ( 'live' === $_wi_state_fn ) {
				if ( ! isset( $input_get['live'] ) ) { $input_get['live'] = '1'; }
				if ( ! isset( $input_get['webinar'] ) ) { $input_get['webinar'] = '1'; }
			} elseif ( 'replay' === $_wi_state_fn && ! isset( $input_get['replay'] ) ) {
				$input_get['replay'] = '1';
			}
		}
		$wi_is_preview_page = WebinarignitionManager::webinarignition_url_is_preview_page();
		if ( $wi_is_preview_page ) {
			$wi_status_before_preview = $webinar_status;
			if ( isset( $input_get['thankyou'] ) ) {
				$webinar_status = 'countdown';
			} elseif ( isset( $input_get['countdown'] ) ) {
				$input_get['live'] = 1;
				$webinar_status    = 'countdown';
			} elseif ( isset( $input_get['webinar'] ) ) {
				$webinar_status = 'live';
			} elseif ( isset( $input_get['replay'] ) ) {
				$webinar_status = 'replay';
			} else {
				$webinar_status = '';
			}

			// #Vorschau-B (2026-11-10, Tobias): the host preview shows what participants see.
			// A campaign whose master switch is closed gives every participant the closed page
			// (inc/lp/closed.php). The preview used to force `live` from the URL alone and opened a
			// room nobody could join, while participants read "Webinar Is Over" (measured on QA,
			// campaign 99574). The closed state now wins in the preview too, and closed.php adds one
			// calm line that names it.
			if ( 'closed' === $wi_status_before_preview && ( 'live' === $webinar_status || 'replay' === $webinar_status ) ) {
				$GLOBALS['wi_preview_participant_closed'] = true;
				$webinar_status                           = 'closed';
			}
		}
		// ONE ENTRY DECISION (2026-11-14, measured on Michael / campaign 4): a link that carries a
		// participant hash decides the surface, not the presence of the legacy ?webinar key.
		// Measured before: ?live&lid=<valid> rendered the registration form, the same link with
		// &webinar rendered the room. A registered participant was sent back to the form and
		// registered a second time with another address (lead 31 -> 135).
		// The hash counts only when it belongs to THIS campaign (allow_synthetic=false), so a
		// foreign or unknown hash keeps today's behaviour and falls through to registration.
		if ( ! $wi_is_preview_page && '' === (string) $webinar_status && isset( $input_get['live'] ) ) {
			$_wi_entry_lid = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) : '';
			if ( '' !== $_wi_entry_lid && function_exists( 'wi_resolve_participant_lead' ) ) {
				$_wi_entry_lead = wi_resolve_participant_lead( $_wi_entry_lid, $webinar_data, false );
				if ( is_object( $_wi_entry_lead ) && ! empty( $_wi_entry_lead->ID ) ) {
					$lead           = $_wi_entry_lead;
					$webinar_status = function_exists( 'wi_resolve_live_join_funnel_status' )
						? wi_resolve_live_join_funnel_status( $webinar_data, $_wi_entry_lid, $_wi_entry_lead )
						: '';
					// The resolver only reports live intent for ?wi_state=live or ?live&webinar.
					// For ?live&lid the campaign state decides, and the hash has already proven
					// that this visitor is a participant of this campaign.
					if ( '' === (string) $webinar_status ) {
						$_wi_entry_switch = property_exists( $webinar_data, 'webinar_switch' ) ? (string) $webinar_data->webinar_switch : '';
						if ( 'live' === $_wi_entry_switch ) {
							$webinar_status = 'live';
						} elseif ( 'replay' === $_wi_entry_switch ) {
							$webinar_status = 'replay';
						} elseif ( 'closed' === $_wi_entry_switch ) {
							$webinar_status = 'closed';
						} else {
							$webinar_status = 'countdown';
						}
					}
				}
			}
		}
		if ( isset( $_GET['unsubnextwebinar'] ) || isset( $_GET['unsuballwebinar'] ) ) {
			$webinar_status = 'unsubscribe';
		}
		if ( 'unsubscribe' === $webinar_status ) {
			webinarignition_display_unsubscribed_page( $webinar_data, $webinar_id );
		} elseif ( $timeover ) {
			webinarignition_display_timeover_page( $webinar_data, $webinar_id );
		} elseif ( 'countdown' === $webinar_status && isset( $input_get['live'] ) ) {
			webinarignition_display_countdown_page( $webinar_data, $webinar_id );
		} elseif ( 'countdown' === $webinar_status ) {
			if ( WebinarignitionManager::webinarignition_url_is_preview_page() ) {
				set_query_var( 'webinarignition_page', 'preview_auto_thankyou' );
				webinarignition_display_preview_auto_thankyou_page( $webinar_data, $webinar_id );
			} else {
				set_query_var( 'webinarignition_page', 'thank_you' );
				if ( function_exists( 'wi_ty_redirect_to_canonical_page_if_needed' ) ) {
					wi_ty_redirect_to_canonical_page_if_needed( $webinar_data, $webinar_id );
				}
				webinarignition_display_thank_you_page( $webinar_data, $webinar_id );
			}
		} elseif ( 'closed' === $webinar_status ) {
			webinarignition_display_closed_page( $webinar_data, $webinar_id );
		} elseif ( 'replay' === $webinar_status || 'live' === $webinar_status ) {
			$_wi_room_post_id = function_exists( 'get_queried_object_id' ) ? (int) get_queried_object_id() : 0;
			$_wi_host_room    = ( function_exists( 'wi_participant_request_is_host_preview' ) && wi_participant_request_is_host_preview( $_wi_room_post_id ) )
				|| WebinarignitionManager::webinarignition_url_is_preview_page()
				|| (
					isset( $_GET['preview'] )
					&& wp_validate_boolean( wp_unslash( $_GET['preview'] ) )
					&& function_exists( 'wi_request_live_room_intent_active' )
					&& wi_request_live_room_intent_active()
					&& function_exists( 'wi_live_room_host_preview_identity_active' )
					&& wi_live_room_host_preview_identity_active( $webinar_data )
				);
			if ( ! is_object( $lead ) && ! $_wi_host_room ) {
				if ( function_exists( 'wi_maybe_redirect_guest_unauthorized_live_join' ) ) {
					wi_maybe_redirect_guest_unauthorized_live_join( $webinar_data, $_wi_room_post_id );
				}
				$_wi_reg_url = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'registration' );
				if ( ! empty( $_wi_reg_url ) ) {
					nocache_headers();
					wp_safe_redirect( esc_url_raw( $_wi_reg_url ) );
					exit;
				}
				set_query_var( 'webinarignition_page', 'registration' );
				webinarignition_display_registration_page( $webinar_data, $webinar_id );
			} elseif ( 'replay' === $webinar_status ) {
				if ( WebinarignitionManager::webinarignition_url_is_preview_page() ) {
					set_query_var( 'webinarignition_page', 'preview-replay' );
				}
				webinarignition_display_replay_page( $webinar_data, $webinar_id );
			} elseif ( isset( $lead->lead_status ) && 'attending' === $lead->lead_status && ! empty( $webinar_data->limit_lead_visit ) && 'enabled' === $webinar_data->limit_lead_visit ) {
				set_query_var( 'webinarignition_page', 'closed' );
				webinarignition_display_webinar_attending_page( $webinar_data, $webinar_id );
			} else {
				set_query_var( 'webinarignition_page', 'webinar' );
				webinarignition_do_late_lockout_redirect( $webinar_data, ( isset( $lead ) ? $lead : null ) );
				webinarignition_display_webinar_page( $webinar_data, $webinar_id );
			}
		} elseif (
			function_exists( 'wi_ty_is_confirmed_request' )
			&& wi_ty_is_confirmed_request()
			&& function_exists( 'webinarignition_display_thank_you_page' )
		) {
			set_query_var( 'webinarignition_page', 'thank_you' );
			webinarignition_display_thank_you_page( $webinar_data, $webinar_id );
		} else {
			set_query_var( 'webinarignition_page', 'registration' );
			webinarignition_display_registration_page( $webinar_data, $webinar_id );
		}
	}
}
