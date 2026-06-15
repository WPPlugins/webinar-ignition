<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * P18 — canonical participant URL builders (single source for TY / Live / Reg).
 */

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
			return webinarignition_get_thankyou_confirmed_url( $webinar_data, $lead_id, $code );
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

		$path = wp_parse_url( $base, PHP_URL_PATH );
		if ( ! is_string( $path ) || '' === $path ) {
			return esc_url_raw( $base );
		}

		$is_live = ( isset( $webinar_data->webinar_switch ) && 'live' === $webinar_data->webinar_switch );
		$is_auto = function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data );
		$is_hc   = function_exists( 'wi_is_hc' ) && wi_is_hc( $campaign_id );

		if ( $is_live && ! $is_auto ) {
			$query_flag = 'live';
		} elseif ( $is_hc ) {
			$query_flag = 'thankyou';
		} else {
			$query_flag = 'confirmed';
		}

		$url = home_url( $path );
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
