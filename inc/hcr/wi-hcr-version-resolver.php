<?php
/**
 * HCR Room Version Resolver
 *
 * Priority: 1) QA URL override (admin only), 2) per-webinar meta, 3) global option, 4) default 'legacy' (HCR new-renderer in beta).
 *
 * @package WebinarIgnition\HCR
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_hcr_resolve_room_version' ) ) {
	function wi_hcr_resolve_room_version( $post_id = 0, $webinar_id = 0 ) {
		// 1. QA override — only for admins.
		if ( current_user_can( 'manage_options' ) && isset( $_GET['wi_hcr_force'] ) ) {
			$force = sanitize_key( wp_unslash( $_GET['wi_hcr_force'] ) );
			if ( in_array( $force, array( 'new', 'legacy' ), true ) ) {
				return $force;
			}
		}
		// 2. Per-webinar meta.
		if ( $post_id > 0 ) {
			$per_page = sanitize_key( (string) get_post_meta( $post_id, '_wi_hcr_room_version', true ) );
			if ( in_array( $per_page, array( 'new', 'legacy' ), true ) ) {
				return $per_page;
			}
		}
		// 3. Global option.
		$global = sanitize_key( (string) get_option( 'webinarignition_hcr_room_version', 'legacy' ) );
		if ( in_array( $global, array( 'new', 'legacy' ), true ) ) {
			return $global;
		}
		return 'legacy';
	}
}

if ( ! function_exists( 'wi_hcr_is_new_room' ) ) {
	function wi_hcr_is_new_room() {
		static $resolved = null;
		if ( null !== $resolved ) {
			return $resolved;
		}
		$post_id    = (int) get_the_ID();
		$webinar_id = (int) get_post_meta( $post_id, '_wi_high_capacity_gb_campaign_id', true );
		$resolved   = ( 'new' === wi_hcr_resolve_room_version( $post_id, $webinar_id ) );
		return $resolved;
	}
}
