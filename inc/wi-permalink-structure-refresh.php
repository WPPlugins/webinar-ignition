<?php
/**
 * Refresh stored webinar_permalink after permalink_structure changes.
 *
 * Canonical builders already resolve live via page ID + get_permalink().
 * Some mail/webhook callers still read the stored webinar_permalink string;
 * refresh it when an admin changes Settings → Permalinks.
 *
 * Non-ASCII page slugs are supported. On IIS, wi-iis-request-uri.php restores
 * REQUEST_URI from UNENCODED_URL so Unicode pretty permalinks resolve.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_refresh_all_campaign_webinar_permalinks' ) ) {
	/**
	 * Recompute webinar_permalink for every campaign option row.
	 *
	 * @return array{refreshed:int,skipped:int,errors:int}
	 */
	function wi_refresh_all_campaign_webinar_permalinks() {
		$stats = array(
			'refreshed' => 0,
			'skipped'   => 0,
			'errors'    => 0,
		);

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_col(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'webinarignition_campaign_%'"
		);

		if ( empty( $rows ) || ! is_array( $rows ) ) {
			return $stats;
		}

		foreach ( $rows as $option_name ) {
			if ( ! is_string( $option_name ) || ! preg_match( '/^webinarignition_campaign_\d+$/', $option_name ) ) {
				$stats['skipped']++;
				continue;
			}

			$data = get_option( $option_name );
			if ( is_array( $data ) ) {
				$data = json_decode( wp_json_encode( $data ), false );
			}
			if ( ! is_object( $data ) ) {
				$stats['skipped']++;
				continue;
			}

			$new_url = '';
			if ( function_exists( 'wi_resolve_webinar_room_base_url' ) ) {
				$new_url = (string) wi_resolve_webinar_room_base_url( $data );
			}
			if ( '' === $new_url && class_exists( 'WebinarignitionManager' ) ) {
				$new_url = (string) WebinarignitionManager::webinarignition_get_permalink( $data, 'registration' );
			}
			if ( '' === $new_url && ! empty( $data->postID ) ) {
				$page_id = absint( $data->postID );
				if ( $page_id > 0 ) {
					$plink = get_permalink( $page_id );
					if ( is_string( $plink ) && '' !== $plink ) {
						$new_url = $plink;
					}
				}
			}

			if ( '' === $new_url ) {
				$stats['skipped']++;
				continue;
			}

			if ( class_exists( 'WebinarignitionManager' ) && method_exists( 'WebinarignitionManager', 'wi_ensure_absolute_email_url' ) ) {
				$new_url = WebinarignitionManager::wi_ensure_absolute_email_url( $new_url );
			}

			$old_url = isset( $data->webinar_permalink ) ? (string) $data->webinar_permalink : '';
			if ( untrailingslashit( $old_url ) === untrailingslashit( $new_url ) ) {
				$stats['skipped']++;
				continue;
			}

			$data->webinar_permalink = $new_url;
			$updated                   = update_option( $option_name, $data, false );
			if ( false === $updated && $old_url !== $new_url ) {
				// update_option returns false when value unchanged after normalize; count as skip.
				$stats['skipped']++;
				continue;
			}
			$stats['refreshed']++;
		}

		return $stats;
	}
}

if ( ! function_exists( 'wi_on_permalink_structure_updated' ) ) {
	/**
	 * Callback for update_option_permalink_structure.
	 *
	 * @param mixed $old_value Previous structure.
	 * @param mixed $value     New structure.
	 * @return void
	 */
	function wi_on_permalink_structure_updated( $old_value, $value ) {
		unset( $old_value, $value );
		if ( ! function_exists( 'wi_refresh_all_campaign_webinar_permalinks' ) ) {
			return;
		}
		wi_refresh_all_campaign_webinar_permalinks();
	}
	add_action( 'update_option_permalink_structure', 'wi_on_permalink_structure_updated', 20, 2 );
}
