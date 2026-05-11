<?php
/**
 * WP-CLI helpers for WebinarIgnition page mode (_wi_page_mode).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

/**
 * One-off cleanup: thank-you pages must not carry _wi_page_mode (legacy bug: TY meta leaked into wi_get_page_mode).
 */
class WI_CLI_Page_Mode_Command {

	/**
	 * Remove _wi_page_mode from all WebinarIgnition thank-you pages.
	 *
	 * @subcommand cleanup-thank-you
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : List affected posts without deleting meta.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wi page-mode cleanup-thank-you --dry-run
	 *     wp wi page-mode cleanup-thank-you
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 */
	public function cleanup_thank_you( $args, $assoc_args ) {
		$dry = ! empty( $assoc_args['dry-run'] );

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			"SELECT p.ID
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} m_ty ON m_ty.post_id = p.ID AND m_ty.meta_key = 'webinarignition_thank_you_page' AND m_ty.meta_value = 'yes'
			INNER JOIN {$wpdb->postmeta} m_mode ON m_mode.post_id = p.ID AND m_mode.meta_key = '_wi_page_mode'
			WHERE p.post_type = 'page'
			AND p.post_status != 'trash'"
		);

		if ( empty( $ids ) ) {
			\WP_CLI::success( 'No thank-you pages with _wi_page_mode found.' );
			return;
		}

		\WP_CLI::log( sprintf( 'Found %d page(s).', count( $ids ) ) );

		foreach ( $ids as $id ) {
			$id  = (int) $id;
			$val = get_post_meta( $id, '_wi_page_mode', true );
			$tit = get_the_title( $id );
			if ( $dry ) {
				\WP_CLI::log( sprintf( '[dry-run] post %d (%s) _wi_page_mode=%s', $id, $tit, $val ) );
			} else {
				delete_post_meta( $id, '_wi_page_mode' );
				\WP_CLI::log( sprintf( 'Removed _wi_page_mode from post %d (%s)', $id, $tit ) );
			}
		}

		if ( $dry ) {
			\WP_CLI::success( 'Dry run complete. Run without --dry-run to apply.' );
		} else {
			\WP_CLI::success( 'Cleanup complete.' );
		}
	}
}

\WP_CLI::add_command( 'wi page-mode', 'WI_CLI_Page_Mode_Command' );
