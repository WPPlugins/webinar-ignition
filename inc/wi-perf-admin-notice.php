<?php
/**
 * WI Performance Admin Notice — one-time dismissible reminder for site admins.
 *
 * Shown once per admin user when known performance-heavy external plugins
 * are detected active alongside WebinarIgnition. Covers:
 *   - Jetpack Boost Cloud-CSS (adds 1–2 synchronous HTTP calls per page render)
 *   - Premio (go.premio.io health-check on admin_init)
 *   - website-llms-txt (AI-crawler indexing that can stampede WI pages)
 *
 * Dismiss: sets user-meta `wi_perf_notice_dismissed` = 1.
 *
 * @package WebinarIgnition
 * @since   4.12.123
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_perf_admin_notice_maybe_show' ) ) {

	function wi_perf_admin_notice_maybe_show() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// Handle dismiss action.
		if ( isset( $_GET['wi_perf_notice_dismiss'] ) && check_admin_referer( 'wi_perf_notice_dismiss' ) ) {
			update_user_meta( get_current_user_id(), 'wi_perf_notice_dismissed', 1 );
			wp_safe_redirect( remove_query_arg( array( 'wi_perf_notice_dismiss', '_wpnonce' ) ) );
			exit;
		}

		if ( get_user_meta( get_current_user_id(), 'wi_perf_notice_dismissed', true ) ) {
			return;
		}

		$issues = array();

		// Jetpack Boost Cloud-CSS.
		if ( get_option( 'jetpack_boost_status_cloud-css', '0' ) ) {
			$issues[] = sprintf(
				/* translators: %s: link to Jetpack Boost settings */
				__( '<strong>Jetpack Boost — Cloud CSS</strong> is enabled and adds ~1–2 synchronous HTTP calls per page load. <a href="%s">Disable Cloud CSS in Jetpack Boost settings</a> to reclaim 1–2 s per page.', 'webinar-ignition' ),
				esc_url( admin_url( 'admin.php?page=jetpack-boost' ) )
			);
		}

		// website-llms-txt — can cause AI-bot stampedes on WI pages.
		if ( is_plugin_active( 'website-llms-txt/website-llms-txt.php' ) ) {
			$issues[] = __( '<strong>website-llms-txt</strong> is active. AI crawlers (LLMS-Generator) can hit WI webinar pages every few seconds. Consider deactivating it or excluding your webinar slugs in its settings.', 'webinar-ignition' );
		}

		if ( empty( $issues ) ) {
			return;
		}

		$dismiss_url = wp_nonce_url( add_query_arg( 'wi_perf_notice_dismiss', '1' ), 'wi_perf_notice_dismiss' );
		echo '<div class="notice notice-warning is-dismissible" style="padding-bottom:8px">';
		echo '<p><strong>' . esc_html__( 'WebinarIgnition — Performance Tip', 'webinar-ignition' ) . '</strong></p>';
		echo '<ul style="list-style:disc;padding-left:1.5em;margin:0">';
		foreach ( $issues as $issue ) {
			echo '<li style="margin-bottom:4px">' . wp_kses_post( $issue ) . '</li>';
		}
		echo '</ul>';
		echo '<p><a href="' . esc_url( $dismiss_url ) . '">' . esc_html__( 'Dismiss this notice', 'webinar-ignition' ) . '</a></p>';
		echo '</div>';
	}

	add_action( 'admin_notices', 'wi_perf_admin_notice_maybe_show' );
}
