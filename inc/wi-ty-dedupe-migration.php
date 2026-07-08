<?php
/**
 * One-time dedupe: trash duplicate Thank You and Live-over Closed pages per campaign.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WI_TY_DEDUPE_MIGRATION_FLAG' ) ) {
	define( 'WI_TY_DEDUPE_MIGRATION_FLAG', 'wi_ty_duplicate_pages_cleaned_v1' );
}

if ( ! function_exists( 'wi_ty_dedupe_find_post_ids_by_meta' ) ) {
	/**
	 * @param string $meta_key Meta key.
	 * @param int    $campaign_id Campaign id.
	 * @return int[]
	 */
	function wi_ty_dedupe_find_post_ids_by_meta( $meta_key, $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id < 1 || '' === (string) $meta_key ) {
			return array();
		}
		$q = new WP_Query(
			array(
				'post_type'              => 'page',
				'post_status'            => array( 'publish', 'draft', 'private' ),
				'posts_per_page'         => 200,
				'orderby'                => 'date',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'meta_query'             => array(
					'relation' => 'AND',
					array(
						'key'   => $meta_key,
						'value' => array( 'yes', '1', 1 ),
					),
					array(
						'key'   => 'webinarignitionx_webinar_id',
						'value' => (string) $campaign_id,
					),
				),
			)
		);
		$ids = array();
		if ( ! empty( $q->posts ) && is_array( $q->posts ) ) {
			foreach ( $q->posts as $pid ) {
				$pid = (int) $pid;
				if ( $pid > 0 ) {
					$ids[] = $pid;
				}
			}
		}
		return $ids;
	}
}

if ( ! function_exists( 'wi_ty_dedupe_trash_extras_for_campaign' ) ) {
	/**
	 * @param int   $campaign_id Campaign id.
	 * @param int   $keep_id Page to keep.
	 * @param int[] $candidate_ids All candidate page ids.
	 * @return int Trashed count.
	 */
	function wi_ty_dedupe_trash_extras_for_campaign( $campaign_id, $keep_id, $candidate_ids ) {
		$keep_id = (int) $keep_id;
		$trashed = 0;
		foreach ( (array) $candidate_ids as $pid ) {
			$pid = (int) $pid;
			if ( $pid <= 0 || $pid === $keep_id ) {
				continue;
			}
			if ( wp_trash_post( $pid ) ) {
				$trashed++;
			}
		}
		return $trashed;
	}
}

if ( ! function_exists( 'wi_ty_dedupe_migration_run' ) ) {
	/**
	 * @param bool $force Skip flag.
	 * @return array{ty_trashed:int,closed_trashed:int,campaigns:int}
	 */
	function wi_ty_dedupe_migration_run( $force = false ) {
		$stats = array(
			'ty_trashed'     => 0,
			'closed_trashed' => 0,
			'campaigns'      => 0,
		);
		if ( ! $force && get_option( WI_TY_DEDUPE_MIGRATION_FLAG ) ) {
			return $stats;
		}
		global $wpdb;
		$table = $wpdb->prefix . 'webinarignition';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_col( "SELECT id FROM {$table}" );
		if ( empty( $rows ) ) {
			update_option( WI_TY_DEDUPE_MIGRATION_FLAG, time(), false );
			return $stats;
		}
		foreach ( $rows as $campaign_id ) {
			$campaign_id = (int) $campaign_id;
			if ( $campaign_id < 1 ) {
				continue;
			}
			$option_key = 'webinarignition_campaign_' . $campaign_id;
			$stored     = get_option( $option_key );
			if ( ! is_object( $stored ) ) {
				continue;
			}
			$stats['campaigns']++;
			$linked_ty     = ! empty( $stored->custom_thankyou_page ) ? (int) $stored->custom_thankyou_page : 0;
			$linked_closed = ! empty( $stored->custom_closed_page ) ? (int) $stored->custom_closed_page : 0;
			$ty_ids        = wi_ty_dedupe_find_post_ids_by_meta( 'webinarignition_thank_you_page', $campaign_id );
			if ( ! empty( $ty_ids ) ) {
				$keep_ty = $linked_ty > 0 && in_array( $linked_ty, $ty_ids, true ) ? $linked_ty : (int) $ty_ids[0];
				if ( $linked_ty > 0 && $linked_closed > 0 && $linked_ty === $linked_closed ) {
					$keep_ty = function_exists( 'wi_get_campaign_default_thankyou_page_id' )
						? (int) wi_get_campaign_default_thankyou_page_id( $campaign_id )
						: 0;
					if ( $keep_ty <= 0 || ! in_array( $keep_ty, $ty_ids, true ) ) {
						$keep_ty = (int) $ty_ids[0];
					}
				}
				$stats['ty_trashed'] += wi_ty_dedupe_trash_extras_for_campaign( $campaign_id, $keep_ty, $ty_ids );
				$stored->custom_thankyou_page = (string) $keep_ty;
			}
			$closed_ids = wi_ty_dedupe_find_post_ids_by_meta( 'webinarignition_live_over_closed_page', $campaign_id );
			if ( ! empty( $closed_ids ) ) {
				$keep_closed = $linked_closed > 0 && in_array( $linked_closed, $closed_ids, true ) ? $linked_closed : (int) $closed_ids[0];
				$stats['closed_trashed'] += wi_ty_dedupe_trash_extras_for_campaign( $campaign_id, $keep_closed, $closed_ids );
				$stored->custom_closed_page = (string) $keep_closed;
			}
			update_option( $option_key, $stored );
		}
		update_option( WI_TY_DEDUPE_MIGRATION_FLAG, time(), false );
		return $stats;
	}
}

if ( ! function_exists( 'wi_ty_dedupe_migration_auto_run' ) ) {
	/**
	 * @return void
	 */
	function wi_ty_dedupe_migration_auto_run() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$stats = wi_ty_dedupe_migration_run( false );
		if ( $stats['ty_trashed'] < 1 && $stats['closed_trashed'] < 1 ) {
			return;
		}
		set_transient(
			'wi_ty_dedupe_admin_notice',
			$stats,
			DAY_IN_SECONDS
		);
	}
}
add_action( 'admin_init', 'wi_ty_dedupe_migration_auto_run', 6 );

if ( ! function_exists( 'wi_ty_dedupe_admin_notice' ) ) {
	/**
	 * @return void
	 */
	function wi_ty_dedupe_admin_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$stats = get_transient( 'wi_ty_dedupe_admin_notice' );
		if ( ! is_array( $stats ) ) {
			return;
		}
		delete_transient( 'wi_ty_dedupe_admin_notice' );
		$ty     = isset( $stats['ty_trashed'] ) ? (int) $stats['ty_trashed'] : 0;
		$closed = isset( $stats['closed_trashed'] ) ? (int) $stats['closed_trashed'] : 0;
		if ( $ty < 1 && $closed < 1 ) {
			return;
		}
		$trash_url = admin_url( 'edit.php?post_status=trash&post_type=page' );
		echo '<div class="notice notice-warning is-dismissible"><p>';
		printf(
			/* translators: 1: TY count, 2: closed count */
			esc_html__( 'WebinarIgnition: Moved %1$d duplicate Thank You and %2$d duplicate Closed pages to Trash.', 'webinar-ignition' ),
			(int) $ty,
			(int) $closed
		);
		echo ' <a href="' . esc_url( $trash_url ) . '">' . esc_html__( 'View trash', 'webinar-ignition' ) . '</a>';
		echo '</p></div>';
	}
}
add_action( 'admin_notices', 'wi_ty_dedupe_admin_notice' );
