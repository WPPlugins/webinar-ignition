<?php
/**
 * Modern Room only: normalize legacy room templates and campaign HCR references.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WI_ROOM_MODERN_ONLY_V1_FLAG' ) ) {
	define( 'WI_ROOM_MODERN_ONLY_V1_FLAG', 'wi_room_modern_only_v1' );
}

if ( ! defined( 'WI_ROOM_MODERN_ONLY_V2_FLAG' ) ) {
	define( 'WI_ROOM_MODERN_ONLY_V2_FLAG', 'wi_room_modern_only_v2' );
}

if ( ! function_exists( 'wi_is_hcr_room_page' ) ) {
	/**
	 * @param int $page_id WP page id.
	 * @return bool
	 */
	function wi_is_hcr_room_page( $page_id ) {
		$page_id = absint( $page_id );
		if ( $page_id < 1 ) {
			return false;
		}
		return '1' === (string) get_post_meta( $page_id, '_wi_high_capacity_gb_room', true );
	}
}

if ( ! function_exists( 'wi_normalize_webinar_room_template' ) ) {
	/**
	 * Force modern room; strip HCR/classic campaign fields.
	 *
	 * @param object $webinar_data Campaign settings object.
	 * @return object
	 */
	function wi_normalize_webinar_room_template( $webinar_data ) {
		if ( ! is_object( $webinar_data ) ) {
			return $webinar_data;
		}
		$webinar_data->webinar_template = 'modern';
		if ( isset( $webinar_data->hcr_room_version ) ) {
			unset( $webinar_data->hcr_room_version );
		}
		foreach ( array( 'custom_webinar_page', 'high_capacity_gb_room_page' ) as $wi_page_key ) {
			if ( isset( $webinar_data->{$wi_page_key} ) ) {
				unset( $webinar_data->{$wi_page_key} );
			}
		}
		return $webinar_data;
	}
}

if ( ! function_exists( 'wi_room_modern_only_migration_run' ) ) {
	/**
	 * One-time migration on first admin hit after upgrade.
	 */
	function wi_room_modern_only_migration_run() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$wi_v2_done = (bool) get_option( WI_ROOM_MODERN_ONLY_V2_FLAG );
		if ( $wi_v2_done ) {
			return;
		}

		global $wpdb;
		$wi_option_rows = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( 'webinarignition_campaign_' ) . '%'
			)
		);
		if ( is_array( $wi_option_rows ) ) {
			foreach ( $wi_option_rows as $wi_option_name ) {
				$wi_data = get_option( $wi_option_name );
				if ( ! is_object( $wi_data ) ) {
					continue;
				}
				$wi_data = wi_normalize_webinar_room_template( $wi_data );
				update_option( $wi_option_name, $wi_data, false );
			}
		}

		delete_option( 'webinarignition_hcr_room_version' );
		if ( ! get_option( WI_ROOM_MODERN_ONLY_V1_FLAG ) ) {
			update_option( WI_ROOM_MODERN_ONLY_V1_FLAG, time(), false );
		}
		update_option( WI_ROOM_MODERN_ONLY_V2_FLAG, time(), false );
	}
	add_action( 'admin_init', 'wi_room_modern_only_migration_run', 25 );
}
