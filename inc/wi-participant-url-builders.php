<?php
/**
 * Participant URL builders — always loadable (mail / cron / admin-ajax / frontend).
 *
 * #A1136: Keep out of frontend-only includes. AS mail runs as admin-ajax where
 * wi-frontend-functions.php (and its hooks) must not be loaded wholesale.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_build_room_query_args' ) ) {
	/**
	 * Clean room query args for join / preview URLs.
	 *
	 * @param int    $campaign_id Campaign id.
	 * @param string $state       live|replay.
	 * @param string $lid         Lead token.
	 * @param bool   $preview     Admin preview.
	 * @return array
	 */
	function wi_build_room_query_args( $campaign_id, $state = 'live', $lid = '', $preview = false ) {
		$campaign_id = (int) $campaign_id;
		$state       = in_array( (string) $state, array( 'live', 'replay' ), true ) ? (string) $state : 'live';
		$args        = array();
		if ( $campaign_id > 0 ) {
			$args['wi_id'] = $campaign_id;
		}
		$args['wi_state'] = $state;
		$args['lid']      = (string) $lid;
		if ( $preview ) {
			$args['preview'] = 'true';
		}
		return $args;
	}
}

if ( ! function_exists( 'webinarignition_resolve_public_lid_for_urls' ) ) {
	/**
	 * Prefer public lead hash from the request over numeric DB ids (TY + master switch URLs).
	 *
	 * @param string $lead_id Lead id/hash passed from caller context.
	 * @return string
	 */
	function webinarignition_resolve_public_lid_for_urls( $lead_id = '' ) {
		$from_get = '';
		if ( isset( $_GET['lid'] ) ) {
			$from_get = sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) );
		}
		$passed = sanitize_text_field( (string) $lead_id );

		if ( '' !== $from_get && ! ctype_digit( $from_get ) ) {
			return $from_get;
		}
		if ( '' !== $passed && ! ctype_digit( $passed ) ) {
			return $passed;
		}
		if ( '' !== $from_get ) {
			return $from_get;
		}

		return $passed;
	}
}

if ( ! function_exists( 'wi_ty_build_live_join_url' ) ) {
	/**
	 * Canonical join live/replay URL for mail, TY countdown, and redirects.
	 *
	 * @param object $webinar_data Row from webinarignition table.
	 * @param string $lead_id      Lead id / hash.
	 * @param string $watch_type   live|replay.
	 * @return string URL or empty string.
	 */
	function wi_ty_build_live_join_url( $webinar_data, $lead_id, $watch_type = 'live' ) {
		if ( ! is_object( $webinar_data ) ) {
			return '';
		}
		$lead_id = trim( sanitize_text_field( (string) $lead_id ) );
		if ( '' === $lead_id || ! class_exists( 'WebinarignitionManager' ) ) {
			return '';
		}
		if ( isset( $webinar_data->ty_webinar_url ) && 'custom' === (string) $webinar_data->ty_webinar_url && ! empty( $webinar_data->ty_werbinar_custom_url ) ) {
			// C-1: never let a tab handle leak into a link a participant forwards.
			$_wi_custom = esc_url_raw( (string) $webinar_data->ty_werbinar_custom_url );
			return function_exists( 'wi_participant_strip_tab_token' ) ? wi_participant_strip_tab_token( $_wi_custom ) : $_wi_custom;
		}
		$room = function_exists( 'wi_resolve_webinar_room_base_url' )
			? wi_resolve_webinar_room_base_url( $webinar_data )
			: WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' );
		if ( empty( $room ) ) {
			return '';
		}
		$watch_type  = in_array( (string) $watch_type, array( 'live', 'replay' ), true ) ? (string) $watch_type : 'live';
		$campaign_id = ! empty( $webinar_data->id ) ? (int) $webinar_data->id : 0;
		if ( function_exists( 'wi_build_room_query_args' ) ) {
			$room = add_query_arg( wi_build_room_query_args( $campaign_id, $watch_type, $lead_id, false ), $room );
		} elseif ( 'replay' === $watch_type ) {
			// WI_LEGACY_ROOM_QUERY: accepted until WI_LEGACY_ROOM_QUERY_UNTIL — delete after.
			$room = add_query_arg(
				array(
					'replay'  => '',
					'webinar' => '',
					'lid'     => $lead_id,
				),
				$room
			);
		} else {
			// WI_LEGACY_ROOM_QUERY: accepted until WI_LEGACY_ROOM_QUERY_UNTIL — delete after.
			$room = add_query_arg(
				array(
					'live'       => '1',
					'webinar'    => '1',
					'lid'        => $lead_id,
					'watch_type' => 'live',
				),
				$room
			);
		}
		if ( WebinarignitionManager::webinarignition_is_paid_webinar( $webinar_data ) && ! empty( $webinar_data->paid_code ) ) {
			$room = add_query_arg( md5( (string) $webinar_data->paid_code ), '', $room );
		}
		// C-1: the join/room link must never carry the tab handle (?wi_ptab) — otherwise the room
		// would be entered tab-bound instead of becoming browser-wide (Stufe C), and a forwarded
		// link would carry the handle.
		return function_exists( 'wi_participant_strip_tab_token' ) ? wi_participant_strip_tab_token( $room ) : $room;
	}
}

if ( ! function_exists( 'webinarignition_get_thankyou_confirmed_url' ) ) {
	/**
	 * Thank-you permalink with confirmed/thankyou + lid (mail + redirects).
	 *
	 * @param object $webinar_data Webinar campaign object.
	 * @param string $lead_id      Optional lid override.
	 * @return string
	 */
	function webinarignition_get_thankyou_confirmed_url( $webinar_data, $lead_id = '' ) {
		if ( ! is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
			return '';
		}
		if ( ! class_exists( 'WebinarignitionManager' ) ) {
			return '';
		}
		if ( isset( $webinar_data->custom_ty_url_state ) && 'show' === $webinar_data->custom_ty_url_state && ! empty( $webinar_data->custom_ty_url ) ) {
			$ty_url = WebinarignitionManager::wi_ensure_absolute_email_url( (string) $webinar_data->custom_ty_url );
		} elseif ( function_exists( 'wi_resolve_campaign_thankyou_page_id' ) ) {
			$_wi_ty_page = (int) wi_resolve_campaign_thankyou_page_id( $webinar_data );
			if ( $_wi_ty_page > 0 && 'page' === get_post_type( $_wi_ty_page ) ) {
				if ( function_exists( 'wi_page_id_is_registration_surface' ) && wi_page_id_is_registration_surface( $_wi_ty_page, $webinar_data ) ) {
					if ( function_exists( 'wi_ty_log_registration_surface_guard' ) ) {
						wi_ty_log_registration_surface_guard( 'get_thankyou_confirmed_url', $_wi_ty_page, (int) $webinar_data->id );
					}
					$ty_url = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'thank_you' );
				} else {
					$ty_url = get_permalink( $_wi_ty_page );
				}
			} else {
				$ty_url = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'thank_you' );
			}
		} else {
			$ty_url = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'thank_you' );
		}
		if ( '' === (string) $ty_url ) {
			return '';
		}
		$lid     = webinarignition_resolve_public_lid_for_urls( $lead_id );
		$code    = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['code'] ) ) : '';
		$webinar = isset( $_GET['webinar'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['webinar'] ) ) : '';
		$_wi_ty_flag = 'confirmed';
		if ( function_exists( 'wi_is_hc' ) && wi_is_hc( (int) $webinar_data->id ) ) {
			$_wi_ty_flag = 'thankyou';
		}
		$_wi_ty_args = array();
		if ( ! empty( $webinar_data->id ) ) {
			$_wi_ty_args['wi_id'] = (int) $webinar_data->id;
		}
		$_wi_ty_args[ $_wi_ty_flag ] = '';
		$_wi_ty_args['lid']          = $lid;
		if ( '' !== (string) $code ) {
			$_wi_ty_args['code'] = $code;
		}
		if ( '' !== (string) $webinar ) {
			// WI_LEGACY_ROOM_QUERY: accepted until WI_LEGACY_ROOM_QUERY_UNTIL — delete after.
			$_wi_ty_args['webinar'] = $webinar;
		}

		$wi_ty_url = add_query_arg( $_wi_ty_args, (string) $ty_url );
		// C-1: a TY link (mail + redirects) must never carry a tab handle.
		return function_exists( 'wi_participant_strip_tab_token' ) ? wi_participant_strip_tab_token( $wi_ty_url ) : $wi_ty_url;
	}
}
