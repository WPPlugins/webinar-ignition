<?php
/**
 * Admin / editor notice when a page contains WI shortcodes but is not linked on any campaign (A088).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueue block editor script that shows a dismissible core notice when the page is unlinked.
 */
function wi_sc_admin_notice_enqueue_block_editor() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'page' !== $screen->post_type || 'post' !== $screen->base ) {
		return;
	}
	$post_id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( $post_id <= 0 ) {
		return;
	}
	if ( ! current_user_can( 'edit_page', $post_id ) ) {
		return;
	}
	if ( ! function_exists( 'wi_post_has_linkable_wi_shortcode_for_notice' ) || ! wi_post_has_linkable_wi_shortcode_for_notice( $post_id ) ) {
		return;
	}
	$raw      = (string) get_post_field( 'post_content', $post_id );
	$from_sc  = function_exists( 'wi_collect_campaign_ids_from_post_content' ) ? wi_collect_campaign_ids_from_post_content( $raw ) : array();
	$linked   = function_exists( 'wi_post_is_linked_wi_campaign_page' ) && wi_post_is_linked_wi_campaign_page( $post_id, $from_sc );
	if ( $linked ) {
		return;
	}

	$message = __( 'This page contains WebinarIgnition shortcodes but is not linked as a registration or thank-you page on the campaign. Open the live page while logged in and use Link to campaign in the blue WebinarIgnition box above the form, or select this page in WebinarIgnition for the campaign under the shortcode registration list.', 'webinar-ignition' );

	wp_add_inline_script(
		'wp-edit-post',
		sprintf(
			'wp.domReady(function(){if(!wp.data||!wp.data.dispatch)return;wp.data.dispatch("core/notices").createNotice("warning",%s,{isDismissible:true,id:"wi-sc-unlinked-notice"});});',
			wp_json_encode( $message )
		),
		'after'
	);
}
add_action( 'enqueue_block_editor_assets', 'wi_sc_admin_notice_enqueue_block_editor', 30 );

/**
 * Optional frontend banner for administrators on unlinked SC pages (debug aid).
 */
function wi_sc_admin_notice_frontend_banner() {
	if ( is_admin() || ! is_singular( 'page' ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$post_id = (int) get_queried_object_id();
	if ( $post_id <= 0 || ! function_exists( 'wi_post_has_linkable_wi_shortcode_for_notice' ) || ! wi_post_has_linkable_wi_shortcode_for_notice( $post_id ) ) {
		return;
	}
	$raw     = (string) get_post_field( 'post_content', $post_id );
	$from_sc = function_exists( 'wi_collect_campaign_ids_from_post_content' ) ? wi_collect_campaign_ids_from_post_content( $raw ) : array();
	if ( function_exists( 'wi_post_is_linked_wi_campaign_page' ) && wi_post_is_linked_wi_campaign_page( $post_id, $from_sc ) ) {
		return;
	}
	echo '<div class="wi-sc-unlinked-admin-notice" style="position:fixed;bottom:0;left:0;right:0;z-index:var(--wi-z-notice,99900);background:#b45309;color:#fff;padding:10px 16px;font-size:14px;text-align:center;">'
		. esc_html__( 'WebinarIgnition: This page has WI shortcodes but is not linked on the campaign dashboard.', 'webinar-ignition' )
		. '</div>';
}
add_action( 'wp_footer', 'wi_sc_admin_notice_frontend_banner', 5 );
