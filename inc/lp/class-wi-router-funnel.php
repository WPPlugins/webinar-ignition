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
		if ( WebinarignitionManager::webinarignition_url_is_preview_page() ) {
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
		} elseif ( 'replay' === $webinar_status ) {
			if ( WebinarignitionManager::webinarignition_url_is_preview_page() ) {
				set_query_var( 'webinarignition_page', 'preview-replay' );
			}
			webinarignition_display_replay_page( $webinar_data, $webinar_id );
		} elseif ( 'live' === $webinar_status ) {
			if ( isset( $lead->lead_status ) && 'attending' === $lead->lead_status && ! empty( $webinar_data->limit_lead_visit ) && 'enabled' === $webinar_data->limit_lead_visit ) {
				set_query_var( 'webinarignition_page', 'closed' );
				webinarignition_display_webinar_attending_page( $webinar_data, $webinar_id );
			} else {
				set_query_var( 'webinarignition_page', 'webinar' );
				webinarignition_do_late_lockout_redirect( $webinar_data );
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
