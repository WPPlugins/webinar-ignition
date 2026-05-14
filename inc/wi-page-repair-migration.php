<?php
/**
 * WebinarIgnition — one-time page repair migration.
 *
 * Detects webinars whose WordPress page was never created (postID = 0) due to
 * the $maintitle bug and creates the missing main container page + HC room page.
 *
 * Registration pages and TY pages are created by the wizard independently
 * of the main page and are NOT touched here.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WI_PAGE_REPAIR_MIGRATION_FLAG' ) ) {
	define( 'WI_PAGE_REPAIR_MIGRATION_FLAG', 'wi_page_repair_migration_done_v1' );
}

if ( ! function_exists( 'wi_page_repair_migration_run' ) ) {
	/**
	 * Find every campaign row with postID = 0 and create the missing pages.
	 *
	 * @param bool $force Skip the option-flag guard.
	 * @return array{repaired:int,skipped:int,errors:int}
	 */
	function wi_page_repair_migration_run( $force = false ) {
		$stats = array(
			'repaired' => 0,
			'skipped'  => 0,
			'errors'   => 0,
		);

		if ( ! $force && get_option( WI_PAGE_REPAIR_MIGRATION_FLAG ) ) {
			return $stats;
		}

		global $wpdb;
		$table = $wpdb->prefix . 'webinarignition';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$broken = $wpdb->get_results(
			"SELECT id, appname FROM {$table} WHERE postID = 0 OR postID IS NULL"
		);

		if ( empty( $broken ) ) {
			update_option( WI_PAGE_REPAIR_MIGRATION_FLAG, time(), false );
			return $stats;
		}

		foreach ( $broken as $row ) {
			$campaign_id = absint( $row->id );
			if ( $campaign_id < 1 ) {
				$stats['skipped']++;
				continue;
			}

			$title = ! empty( $row->appname ) ? sanitize_text_field( $row->appname ) : '';
			if ( '' === $title ) {
				$campaign_option = get_option( 'webinarignition_campaign_' . $campaign_id );
				if ( is_object( $campaign_option ) ) {
					foreach ( array( 'webinarURLName2', 'appname', 'webinar_title' ) as $key ) {
						if ( ! empty( $campaign_option->{$key} ) && is_scalar( $campaign_option->{$key} ) ) {
							$title = sanitize_text_field( (string) $campaign_option->{$key} );
							break;
						}
					}
				}
			}
			if ( '' === $title ) {
				$title = sprintf( 'Webinar %d', $campaign_id );
			}

			// --- 1. Create main container page ---
			$page_id = wp_insert_post( array(
				'post_title'   => $title,
				'post_type'    => 'page',
				'post_content' => $title,
				'post_status'  => 'publish',
				'post_author'  => get_current_user_id(),
			), true );

			if ( is_wp_error( $page_id ) || empty( $page_id ) ) {
				$stats['errors']++;
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$table,
				array( 'postID' => $page_id ),
				array( 'id' => $campaign_id ),
				array( '%d' ),
				array( '%d' )
			);

			update_post_meta( $page_id, 'webinarignitionx_meta_box_select', $campaign_id );
			update_post_meta( $page_id, 'webinarignitionx_webinar_id', $campaign_id );
			update_option( 'wi_webinar_post_id_' . $campaign_id, $page_id, false );

			$wi_tpl = function_exists( 'webinarignition_get_registration_template_name' )
				? webinarignition_get_registration_template_name()
				: 'page-webinar-registration';
			update_post_meta( $page_id, '_wp_page_template', $wi_tpl );

			// --- 2. Sync postID + permalink in campaign option ---
			$option_name = 'webinarignition_campaign_' . $campaign_id;
			$option_data = get_option( $option_name );
			if ( is_array( $option_data ) ) {
				$option_data = json_decode( wp_json_encode( $option_data ), false );
			}

			if ( is_object( $option_data ) ) {
				$option_data->postID = (string) $page_id;
			}

			// --- 3. Create HC room page ONLY if webinar_template is gb_high_capacity ---
			$wi_mig_tpl = is_object( $option_data ) && isset( $option_data->webinar_template )
				? sanitize_key( (string) $option_data->webinar_template )
				: '';

			$has_room = is_object( $option_data )
				&& ! empty( $option_data->custom_webinar_page )
				&& get_post( absint( $option_data->custom_webinar_page ) );

			if ( 'gb_high_capacity' === $wi_mig_tpl && ! $has_room && function_exists( 'wi_ensure_high_capacity_gb_room_page' ) ) {
				$webinar_obj = class_exists( 'WebinarignitionManager' )
					? WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id )
					: null;
				if ( is_object( $webinar_obj ) ) {
					$room_id = wi_ensure_high_capacity_gb_room_page( $campaign_id, $webinar_obj );
					if ( $room_id > 0 ) {
						$option_data = get_option( $option_name );
						if ( is_array( $option_data ) ) {
							$option_data = json_decode( wp_json_encode( $option_data ), false );
						}
						if ( is_object( $option_data ) ) {
							$option_data->custom_webinar_page = (string) $room_id;
							$option_data->postID = (string) $page_id;
						}
					}
				}
			}

			// --- 4. Update permalink in campaign option ---
			if ( is_object( $option_data ) ) {
				$option_data->webinar_permalink = get_permalink( $page_id );
				update_option( $option_name, $option_data, false );
			}

			$stats['repaired']++;
		}

		update_option( WI_PAGE_REPAIR_MIGRATION_FLAG, time(), false );

		if ( function_exists( 'wp_cache_flush' ) ) {
			wp_cache_flush();
		}

		return $stats;
	}
}

if ( ! function_exists( 'wi_page_repair_migration_auto_run' ) ) {
	/**
	 * Run the page-repair migration once on admin_init.
	 *
	 * @return void
	 */
	function wi_page_repair_migration_auto_run() {
		if ( ! is_admin() ) {
			return;
		}
		if ( get_option( WI_PAGE_REPAIR_MIGRATION_FLAG ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wi_page_repair_migration_run();
	}
	add_action( 'admin_init', 'wi_page_repair_migration_auto_run', 26 );
}
