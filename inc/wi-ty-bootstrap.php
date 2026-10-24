<?php
/**
 * Confirmed thank-you page bootstrap (GB shell + custom_thankyou_page).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


if ( ! function_exists( 'wi_get_custom_thankyou_reverse_map' ) ) {
	/**
	 * Reverse map [thankyou_post_id => campaign_id] for custom_thankyou_page slots.
	 *
	 * Cached per request (static) and across requests via the WP object cache
	 * (group "wi_ty_map"). Invalidated whenever a webinarignition_campaign_* option
	 * changes: wi_invalidate_custom_thankyou_reverse_map_cache() lives in the always-loaded
	 * wi-live-over-native.php, deletes the object cache and bumps $GLOBALS['wi_ty_reverse_map_version'].
	 *
	 * @return array<int,int>
	 */
	function wi_get_custom_thankyou_reverse_map() {
		static $map         = null;
		static $map_version = null;
		$current_version = isset( $GLOBALS['wi_ty_reverse_map_version'] ) ? (int) $GLOBALS['wi_ty_reverse_map_version'] : 0;
		if ( null !== $map && $map_version === $current_version ) {
			return $map;
		}
		$map_version = $current_version;
		$cache_key   = 'wi_custom_thankyou_reverse_map';
		$cached      = wp_cache_get( $cache_key, 'wi_ty_map' );
		if ( is_array( $cached ) ) {
			$map = $cached;
			return $map;
		}
		// #A1133 P1: build reverse map once per request (was LIKE+loop per permalink).
		$map = array();
		global $wpdb;
		$rows = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'webinarignition_campaign_%'"
		);
		foreach ( (array) $rows as $option_name ) {
			$data = get_option( $option_name );
			if ( is_array( $data ) ) {
				$data = json_decode( wp_json_encode( $data ), false );
			}
			if ( ! is_object( $data ) || empty( $data->custom_thankyou_page ) ) {
				continue;
			}
			$ty_id = (int) $data->custom_thankyou_page;
			if ( $ty_id <= 0 || isset( $map[ $ty_id ] ) ) {
				continue;
			}
			$map[ $ty_id ] = isset( $data->id ) ? (int) $data->id : (int) str_replace( 'webinarignition_campaign_', '', $option_name );
		}
		wp_cache_set( $cache_key, $map, 'wi_ty_map', HOUR_IN_SECONDS );
		return $map;
	}
}

if ( ! function_exists( 'wi_lookup_campaign_id_for_custom_thankyou_page' ) ) {
	/**
	 * Campaign id that lists this page as custom_thankyou_page.
	 *
	 * @param int $post_id Page ID.
	 * @return int
	 */
	function wi_lookup_campaign_id_for_custom_thankyou_page( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return 0;
		}
		$map = wi_get_custom_thankyou_reverse_map();
		return isset( $map[ $post_id ] ) ? (int) $map[ $post_id ] : 0;
	}
}

if ( ! function_exists( 'wi_sync_webinar_id_meta_for_linked_custom_thankyou_page' ) ) {
	/**
	 * Set webinarignitionx_webinar_id when this page is a campaign custom TY slot.
	 *
	 * @param int $post_id Page ID.
	 * @return void
	 */
	function wi_sync_webinar_id_meta_for_linked_custom_thankyou_page( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 || get_post_type( $post_id ) !== 'page' ) {
			return;
		}
		if ( '' !== (string) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true ) ) {
			return;
		}
		$cid = wi_lookup_campaign_id_for_custom_thankyou_page( $post_id );
		if ( $cid <= 0 ) {
			return;
		}
		update_post_meta( $post_id, 'webinarignitionx_webinar_id', $cid );
		clean_post_cache( $post_id );
	}
}

if ( ! function_exists( 'wi_ty_is_confirmed_request' ) ) {
	/**
	 * Visitor hit TY deep-link (?confirmed|?thankyou|?code= + valid lid).
	 *
	 * @return bool
	 */
	function wi_ty_is_confirmed_request() {
		if ( is_admin() ) {
			return false;
		}
		if ( ! isset( $_GET['lid'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}
		$lid = trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $lid || 0 === strcasecmp( $lid, '[lead_id]' ) ) {
			return false;
		}
		return isset( $_GET['confirmed'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			|| isset( $_GET['thankyou'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			|| array_key_exists( 'code', $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}
}

if ( ! function_exists( 'wi_request_is_confirmed_custom_thankyou_page' ) ) {
	/**
	 * Current request is confirmed TY on this campaign's custom_thankyou_page.
	 *
	 * @param int         $post_id       Page ID.
	 * @param object|null $webinar_data  Optional campaign object (from template_redirect).
	 * @return bool
	 */
	function wi_request_is_confirmed_custom_thankyou_page( $post_id, $webinar_data = null ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 || ! wi_ty_is_confirmed_request() ) {
			return false;
		}
		if ( is_object( $webinar_data ) && ! empty( $webinar_data->custom_thankyou_page ) ) {
			return (int) $webinar_data->custom_thankyou_page === $post_id;
		}
		$cid = wi_lookup_campaign_id_for_custom_thankyou_page( $post_id );
		return $cid > 0;
	}
}

if ( ! function_exists( 'wi_ty_resolve_campaign_id_for_post' ) ) {
	/**
	 * Resolve campaign id for a TY-related page (meta, shortcode id, custom TY reverse lookup).
	 *
	 * @param int $post_id Page ID.
	 * @return int
	 */
	function wi_ty_resolve_campaign_id_for_post( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return 0;
		}
		$cid = absint( get_post_meta( $post_id, 'webinarignitionx_webinar_id', true ) );
		if ( $cid > 0 ) {
			return $cid;
		}
		$cid = absint( get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true ) );
		if ( $cid > 0 ) {
			return $cid;
		}
		if ( function_exists( 'webinarignition_post_has_webinar_id' ) && is_singular( 'page' ) && (int) get_queried_object_id() === $post_id ) {
			$cid = (int) webinarignition_post_has_webinar_id();
			if ( $cid > 0 ) {
				return $cid;
			}
		}
		return wi_lookup_campaign_id_for_custom_thankyou_page( $post_id );
	}
}

if ( ! function_exists( 'wi_ty_should_use_light_bundle_only' ) ) {
	/**
	 * thank_you_page_scripts already enqueued the GB TY JS bundle.
	 *
	 * @return bool
	 */
	function wi_ty_should_use_light_bundle_only() {
		return wp_script_is( 'webinarignition_after_footer_js', 'enqueued' )
			|| wp_script_is( 'webinarignition_after_footer_js', 'done' );
	}
}

if ( ! function_exists( 'wi_ty_bootstrap_confirmed_query_vars' ) ) {
	/**
	 * Set query vars so thank_you_page_scripts can localize TY JS on custom TY URLs.
	 *
	 * @param int         $post_id      Page ID.
	 * @param object|null $webinar_data Campaign data when known.
	 * @return bool True when vars were set.
	 */
	function wi_ty_bootstrap_confirmed_query_vars( $post_id, $webinar_data = null ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 || ! wi_ty_is_confirmed_request() ) {
			return false;
		}
		$is_custom_ty = wi_request_is_confirmed_custom_thankyou_page( $post_id, $webinar_data );
		$is_dedicated = function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( $post_id );
		if ( ! $is_custom_ty && ! $is_dedicated ) {
			return false;
		}
		$cid = 0;
		if ( is_object( $webinar_data ) && ! empty( $webinar_data->id ) ) {
			$cid = (int) $webinar_data->id;
		}
		if ( $cid <= 0 ) {
			$cid = wi_ty_resolve_campaign_id_for_post( $post_id );
		}
		if ( $cid <= 0 || ! class_exists( 'WebinarignitionManager' ) ) {
			return false;
		}
		if ( ! is_object( $webinar_data ) ) {
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $cid );
		}
		if ( ! is_object( $webinar_data ) ) {
			return false;
		}
		set_query_var( 'webinarignition_page', 'thank_you' );
		set_query_var( 'webinar_id', $cid );
		set_query_var( 'wi_webinar_id', $cid );
		if ( ! get_query_var( 'webinar_data' ) ) {
			set_query_var( 'webinar_data', $webinar_data );
		}
		wi_sync_webinar_id_meta_for_linked_custom_thankyou_page( $post_id );
		return true;
	}
}

if ( ! function_exists( 'wi_ty_bootstrap_confirmed_query_vars_early' ) ) {
	/**
	 * Early wp_enqueue_scripts: query vars before thank_you_page_scripts (priority 56).
	 *
	 * @return void
	 */
	function wi_ty_bootstrap_confirmed_query_vars_early() {
		if ( ! is_singular( 'page' ) ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id <= 0 ) {
			return;
		}
		wi_ty_bootstrap_confirmed_query_vars( $post_id );
	}
}
add_action( 'wp_enqueue_scripts', 'wi_ty_bootstrap_confirmed_query_vars_early', 50 );
