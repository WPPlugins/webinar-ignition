<?php
/**
 * WP-CLI diagnostic: WebinarIgnition page / builder ownership report.
 *
 * Thin read-only wrapper around webinarignition_gb_builder_compat_report() —
 * the detection logic lives in inc/wi-builder-context.php, nothing is reimplemented here.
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
 * Print the builder-ownership report for one or all WebinarIgnition pages.
 */
class WI_CLI_Builder_Report_Command {

	/**
	 * Print the builder / WI-template-ownership report for one page or all WI pages.
	 *
	 * ## OPTIONS
	 *
	 * [<post_id>]
	 * : Only report this post. Without it, every WebinarIgnition page is reported.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wi builder-report
	 *     wp wi builder-report 42
	 *
	 * @param array $args Positional args.
	 */
	public function __invoke( $args ) {
		if ( ! function_exists( 'webinarignition_gb_builder_compat_report' ) ) {
			\WP_CLI::error( 'webinarignition_gb_builder_compat_report() is not available.' );
		}

		$ids = array();

		if ( ! empty( $args[0] ) ) {
			$id = (int) $args[0];
			if ( $id < 1 ) {
				\WP_CLI::error( 'Invalid post ID: ' . $args[0] );
			}
			$ids = array( $id );
		} else {
			$ids = $this->wi_page_ids();
		}

		if ( empty( $ids ) ) {
			\WP_CLI::success( 'No WebinarIgnition pages found.' );
			return;
		}

		$rows = array();
		foreach ( $ids as $id ) {
			$id     = (int) $id;
			$report = webinarignition_gb_builder_compat_report( $id );

			$rows[] = array(
				'post_id'              => $id,
				'title'                => get_the_title( $id ),
				'wi_funnel_page'       => $report['is_wi_funnel_page'] ? 'yes' : 'no',
				'wi_template_active'   => $report['wi_template_active'] ? 'yes' : 'no',
				'builder_class'        => isset( $report['builder_class'] ) ? $report['builder_class'] : $this->legacy_class( $report ),
				'gutenberg_content'    => $report['content_is_gutenberg'] ? 'yes' : 'no',
				'full_page_builder'    => '' === $report['full_page_builder_meta'] ? 'none' : $report['full_page_builder_meta'],
				'builder_namespaces'   => empty( $report['content_builder_namespaces'] ) ? 'none' : implode( ',', $report['content_builder_namespaces'] ),
				'site_builder_theme'   => ! empty( $report['site_builder']['is_site_builder'] ) && ! empty( $report['site_builder']['companion_theme'] ) ? $report['site_builder']['companion_theme'] : ( ! empty( $report['site_builder']['is_site_builder'] ) && ! empty( $report['site_builder']['theme'] ) ? $report['site_builder']['theme'] : 'none' ),
				'wi_signature'         => null === $report['content_has_wi_signature'] ? 'n/a' : ( $report['content_has_wi_signature'] ? 'yes' : 'no' ),
				'risk'                 => $this->risk( $report ),
				'warning'              => empty( $report['site_builder_warning'] ) ? '' : $report['site_builder_warning'],
			);
		}

		\WP_CLI\Utils\format_items(
			'table',
			$rows,
			array( 'post_id', 'title', 'wi_funnel_page', 'wi_template_active', 'builder_class', 'gutenberg_content', 'full_page_builder', 'builder_namespaces', 'site_builder_theme', 'wi_signature', 'risk', 'warning' )
		);

		\WP_CLI::success( sprintf( 'Reported %d page(s).', count( $rows ) ) );
	}

	/**
	 * Presentation-only risk label derived from the report fields (no new detection logic).
	 *
	 * @param array<string,mixed> $report Result of webinarignition_gb_builder_compat_report().
	 * @return string
	 */
	private function risk( $report ) {
		if ( '' !== $report['full_page_builder_meta'] ) {
			return 'high';
		}
		if ( $report['content_is_gutenberg'] && ! $report['wi_template_active'] ) {
			return 'medium';
		}
		return 'low';
	}

	/**
	 * Fallback classification when the report predates the builder_class key.
	 *
	 * @param array<string,mixed> $report Result of webinarignition_gb_builder_compat_report().
	 * @return string
	 */
	private function legacy_class( $report ) {
		if ( '' !== $report['full_page_builder_meta'] ) {
			return 'full_page';
		}
		if ( $report['content_is_gutenberg'] || ! empty( $report['content_builder_namespaces'] ) ) {
			return 'block';
		}
		return 'none';
	}

	/**
	 * IDs of all WebinarIgnition pages (registration or thank-you pages).
	 *
	 * @return int[]
	 */
	private function wi_page_ids() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			"SELECT DISTINCT p.ID
			FROM {$wpdb->posts} p
			WHERE p.post_type = 'page'
			AND p.post_status != 'trash'
			AND EXISTS (
				SELECT 1 FROM {$wpdb->postmeta} m
				WHERE m.post_id = p.ID
				AND (
					( m.meta_key = 'webinarignitionx_webinar_id' AND m.meta_value != '' )
					OR ( m.meta_key = 'webinarignition_thank_you_page' AND m.meta_value = 'yes' )
				)
			)"
		);

		return array_map( 'intval', (array) $ids );
	}
}

\WP_CLI::add_command( 'wi builder-report', 'WI_CLI_Builder_Report_Command' );
