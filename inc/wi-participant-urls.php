<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * P18 — canonical participant URL builders (single source for TY / Live / Reg).
 */


if ( ! function_exists( 'wi_ty_current_request_url' ) ) {
	/**
	 * Canonical absolute URL for the current request (WP home_url + REQUEST_URI).
	 *
	 * @return string
	 */
	function wi_ty_current_request_url() {
		if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return '';
		}
		return untrailingslashit( home_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ) );
	}
}

if ( ! function_exists( 'wi_ty_safe_redirect_if_different' ) ) {
	/**
	 * wp_safe_redirect only when target differs from current request (loop guard).
	 *
	 * @param string $target Absolute URL.
	 * @param int    $status HTTP status code.
	 * @return bool True when redirect was sent.
	 */
	function wi_ty_safe_redirect_if_different( $target, $status = 302 ) {
		$target = untrailingslashit( (string) $target );
		if ( '' === $target ) {
			return false;
		}
		$current = wi_ty_current_request_url();
		if ( '' !== $current && $current === $target ) {
			return false;
		}
		wp_safe_redirect( $target, $status, 'WebinarIgnition' );
		exit;
	}
}

if ( ! function_exists( 'wi_url_thankyou_confirmed' ) ) {
	/**
	 * Full TY URL with lid (+ optional code) for emails, auto-reg redirect, renotification.
	 *
	 * @param object|array $webinar_data Campaign row.
	 * @param string       $lead_id      Lead hash.
	 * @param string       $code         Optional confirmation code.
	 * @return string
	 */
	function wi_url_thankyou_confirmed( $webinar_data, $lead_id = '', $code = '' ) {
		if ( function_exists( 'webinarignition_get_thankyou_confirmed_url' ) ) {
			return webinarignition_get_thankyou_confirmed_url( $webinar_data, $lead_id );
		}
		return '';
	}
}

if ( ! function_exists( 'wi_url_thankyou_base_for_auto_register' ) ) {
	/**
	 * TY base URL (no lid) for register-now JS + auto-reg redirect — engine-aware, never Reg SC page.
	 *
	 * @param object $webinar_data Campaign row.
	 * @return string Absolute URL with initial query flag only.
	 */
	function wi_url_thankyou_base_for_auto_register( $webinar_data ) {
		if ( ! is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
			return '';
		}

		if ( isset( $webinar_data->custom_ty_url_state ) && 'show' === $webinar_data->custom_ty_url_state && ! empty( $webinar_data->custom_ty_url ) ) {
			return esc_url_raw( $webinar_data->custom_ty_url );
		}

		$campaign_id = (int) $webinar_data->id;
		$base        = '';
		if ( class_exists( 'WebinarignitionManager' ) ) {
			$base = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'thank_you' );
		}
		if ( '' === (string) $base ) {
			return '';
		}

		$is_hc = function_exists( 'wi_is_hc' ) && wi_is_hc( $campaign_id );

		if ( $is_hc ) {
			$query_flag = 'thankyou';
		} else {
			$query_flag = 'confirmed';
		}

		$url = $base;
		$url = add_query_arg( $query_flag, '', $url );

		if ( isset( $webinar_data->paid_status ) && 'paid' === $webinar_data->paid_status && ! empty( $webinar_data->paid_code ) ) {
			$url = add_query_arg( sanitize_text_field( $webinar_data->paid_code ), '', $url );
		}

		return esc_url_raw( $url );
	}
}

if ( ! function_exists( 'wi_url_live_join' ) ) {
	/**
	 * Live-room join URL for a lead.
	 *
	 * @param object $webinar_data Campaign row.
	 * @param string $lead_id      Lead hash.
	 * @param string $watch_type   live|replay.
	 * @return string
	 */
	function wi_url_live_join( $webinar_data, $lead_id = '', $watch_type = 'live' ) {
		if ( function_exists( 'wi_ty_build_live_join_url' ) ) {
			return wi_ty_build_live_join_url( $webinar_data, $lead_id, $watch_type );
		}
		return '';
	}
}

if ( ! function_exists( 'wi_url_registration' ) ) {
	/**
	 * Registration landing URL for a campaign.
	 *
	 * @param object $webinar_data Campaign row.
	 * @return string
	 */
	function wi_url_registration( $webinar_data ) {
		if ( ! is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
			return '';
		}
		if ( class_exists( 'WebinarignitionManager' ) ) {
			return esc_url_raw( WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'registration' ) );
		}
		return '';
	}
}
