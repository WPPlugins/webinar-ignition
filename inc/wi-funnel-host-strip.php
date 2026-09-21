<?php
/**
 * P102 Funnel P3: optional host live strip (admin bar) — registered / live / purchased today.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin-bar strip for hosts on WI admin screens.
 *
 * @param WP_Admin_Bar $bar Admin bar.
 * @return void
 */
function wi_funnel_host_strip_admin_bar( $bar ) {
	if ( ! is_admin() || ! current_user_can( 'manage_options' ) || ! function_exists( 'wi_funnel_counts' ) ) {
		return;
	}
	$wid = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( $wid < 1 || false === strpos( $page, 'webinarignition' ) ) {
		return;
	}
	$c = wi_funnel_counts( $wid );
	$wi_reg        = (int) ( $c['registered'] ?? 0 );
	$wi_unique     = (int) ( $c['reg_unique'] ?? 0 );
	// Consent-gated visitor counting can be a lower bound — say so instead of pretending exact.
	$wi_incomplete = function_exists( 'wi_funnel_reg_unique_incomplete' ) && wi_funnel_reg_unique_incomplete( $wid, $wi_reg );
	$wi_unique_txt = $wi_incomplete ? ( '≥ ' . number_format_i18n( $wi_reg ) ) : number_format_i18n( $wi_unique );
	$label = sprintf(
		/* translators: 1: unique 2: registered 3: purchased */
		__( 'Funnel: %1$s unique · %2$s reg · %3$s bought', 'webinar-ignition' ),
		$wi_unique_txt,
		number_format_i18n( $wi_reg ),
		number_format_i18n( (int) ( $c['purchased'] ?? 0 ) )
	);
	$bar->add_node(
		array(
			'id'    => 'wi-funnel-host-strip',
			'title' => esc_html( $label ),
			'href'  => admin_url( 'admin.php?page=webinarignition-dashboard&id=' . $wid ),
			'meta'  => array( 'class' => 'wi-funnel-host-strip' ),
		)
	);
}
add_action( 'admin_bar_menu', 'wi_funnel_host_strip_admin_bar', 100 );
