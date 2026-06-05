<?php
/**
 * Gutenberg "webinar over" page for live GB campaigns: theme render + master-switch realtime.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_live_over_applies' ) ) {
	/**
	 * Live fixed-date GB/HCR campaigns use the editable closed WP page (not legacy closed.php).
	 *
	 * @param object|null $webinar_data Campaign object.
	 * @return bool
	 */
	function wi_live_over_applies( $webinar_data ) {
		if ( ! is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
			return false;
		}
		if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ) {
			return false;
		}
		if ( function_exists( 'wi_is_hc' ) && wi_is_hc( (int) $webinar_data->id ) ) {
			return false;
		}
		return function_exists( 'wi_is_gb' ) && wi_is_gb( (int) $webinar_data->id );
	}
}

if ( ! function_exists( 'wi_live_over_resolve_campaign_id_for_post' ) ) {
	/**
	 * @param int $post_id Page id.
	 * @return int
	 */
	function wi_live_over_resolve_campaign_id_for_post( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return 0;
		}
		$cid = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
		if ( ! $cid ) {
			$cid = (int) get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true );
		}
		return $cid;
	}
}

if ( ! function_exists( 'wi_live_over_is_closed_wp_page' ) ) {
	/**
	 * @param int $post_id     Page id.
	 * @param int $campaign_id Optional campaign id.
	 * @return bool
	 */
	function wi_live_over_is_closed_wp_page( $post_id, $campaign_id = 0 ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return false;
		}
		if ( 'yes' === (string) get_post_meta( $post_id, 'webinarignition_live_over_closed_page', true ) ) {
			return true;
		}
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			$campaign_id = wi_live_over_resolve_campaign_id_for_post( $post_id );
		}
		if ( $campaign_id <= 0 || ! class_exists( 'WebinarignitionManager' ) ) {
			return false;
		}
		$wd = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		return is_object( $wd ) && ! empty( $wd->custom_closed_page ) && (int) $wd->custom_closed_page === $post_id;
	}
}

if ( ! function_exists( 'wi_live_over_post_has_content' ) ) {
	/**
	 * @param int $post_id Page id.
	 * @return bool
	 */
	function wi_live_over_post_has_content( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return false;
		}
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return false;
		}
		$raw = (string) $post->post_content;
		if ( function_exists( 'has_blocks' ) && has_blocks( $raw ) ) {
			return true;
		}
		if ( false !== strpos( $raw, '[webinarignition_footer]' ) ) {
			return true;
		}
		return '' !== trim( wp_strip_all_tags( $raw ) );
	}
}

if ( ! function_exists( 'wi_live_over_native_enqueue_assets' ) ) {
	/**
	 * @return void
	 */
	function wi_live_over_native_enqueue_assets() {
		if ( ! is_singular( 'page' ) ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id <= 0 || ! wi_live_over_is_closed_wp_page( $post_id ) ) {
			return;
		}
		$cid = wi_live_over_resolve_campaign_id_for_post( $post_id );
		if ( $cid <= 0 || ! class_exists( 'WebinarignitionManager' ) ) {
			return;
		}
		$wd = WebinarignitionManager::webinarignition_get_webinar_data( $cid );
		if ( ! is_object( $wd ) || ! wi_live_over_applies( $wd ) ) {
			return;
		}
		if ( ! wi_live_over_post_has_content( $post_id ) ) {
			return;
		}
		$assets = WEBINARIGNITION_URL . 'inc/lp/';
		if ( ! wp_style_is( 'wi-live-over', 'registered' ) ) {
			wp_register_style(
				'wi-live-over',
				$assets . 'css/wi-live-over.css',
				array(),
				defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1'
			);
		}
		wp_enqueue_style( 'wi-live-over' );
		if ( ! wp_script_is( 'socket-io', 'registered' ) ) {
			wp_register_script( 'socket-io', WEBINARIGNITION_URL . 'assets/socket.io.min.js', array(), null, true );
		}
		if ( ! wp_script_is( 'wi-master-switch-participant', 'registered' ) ) {
			wp_register_script(
				'wi-master-switch-participant',
				WEBINARIGNITION_URL . 'assets/wi-master-switch-participant.js',
				array( 'jquery', 'socket-io' ),
				defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1',
				true
			);
		}
		wp_enqueue_script( 'wi-master-switch-participant' );
		$lead_id = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( function_exists( 'webinarignition_resolve_public_lid_for_urls' ) ) {
			$lead_id = webinarignition_resolve_public_lid_for_urls( $lead_id );
		}
		if ( ! function_exists( 'webinarignition_master_switch_realtime_data' ) ) {
			return;
		}
		wp_localize_script(
			'wi-master-switch-participant',
			'WEBINARIGNITION',
			webinarignition_master_switch_realtime_data( $wd, $lead_id, 'closed' )
		);
	}
}

if ( ! function_exists( 'wi_live_over_maybe_migrate_markup_v3_on_view' ) ) {
	/**
	 * One-time v3: drop in-page footer shortcode (template owns footer); refresh default shell markup.
	 *
	 * @return void
	 */
	function wi_live_over_maybe_migrate_markup_v3_on_view() {
		if ( is_admin() || ! is_singular( 'page' ) ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id <= 0 || ! wi_live_over_is_closed_wp_page( $post_id ) ) {
			return;
		}
		$defaults_ver = (int) get_post_meta( $post_id, 'webinarignition_live_over_defaults_version', true );
		$footer_in_page = function_exists( 'wi_live_over_page_has_footer_shortcode_in_content' )
			&& wi_live_over_page_has_footer_shortcode_in_content( $post_id );
		$layout_refresh = function_exists( 'wi_live_over_page_needs_v6_admin_layout' )
			&& wi_live_over_page_needs_v6_admin_layout( $post_id );
		if ( $defaults_ver >= 6 && ! $footer_in_page && ! $layout_refresh ) {
			return;
		}
		if ( $footer_in_page && ! $layout_refresh && $defaults_ver >= 3 && function_exists( 'wi_live_over_strip_footer_from_post_content' ) ) {
			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => wi_live_over_strip_footer_from_post_content( (string) get_post_field( 'post_content', $post_id ) ),
				)
			);
			return;
		}
		$cid = wi_live_over_resolve_campaign_id_for_post( $post_id );
		if ( $cid <= 0 || ! class_exists( 'WebinarignitionManager' ) ) {
			return;
		}
		$wd = WebinarignitionManager::webinarignition_get_webinar_data( $cid );
		if ( ! is_object( $wd ) || ! function_exists( 'wi_live_over_seed_closed_page_defaults_once' ) ) {
			return;
		}
		wi_live_over_seed_closed_page_defaults_once( $post_id, $cid, $wd );
	}
}
add_action( 'wp', 'wi_live_over_maybe_migrate_markup_v3_on_view', 5 );

add_action( 'wp_enqueue_scripts', 'wi_live_over_native_enqueue_assets', 26 );

if ( ! function_exists( 'wi_live_over_native_body_class' ) ) {
	/**
	 * @param string[] $classes Body classes.
	 * @return string[]
	 */
	function wi_live_over_native_body_class( $classes ) {
		if ( ! is_singular( 'page' ) ) {
			return $classes;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id <= 0 || ! wi_live_over_is_closed_wp_page( $post_id ) ) {
			return $classes;
		}
		$classes[] = 'wi-live-over-page';
		if ( current_user_can( 'edit_posts' ) ) {
			$classes[] = 'wi-live-over-can-see-admin-hints';
		}
		return $classes;
	}
}

if ( ! function_exists( 'wi_live_over_render_block_hide_admin_only_for_participants' ) ) {
	/**
	 * Skip admin-only closed-page blocks for visitors (no shortcode execution inside).
	 *
	 * @param string $block_content Block HTML.
	 * @param array  $block         Block data.
	 * @return string
	 */
	function wi_live_over_render_block_hide_admin_only_for_participants( $block_content, $block ) {
		if ( ! is_array( $block ) || empty( $block['attrs']['className'] ) ) {
			return $block_content;
		}
		if ( false === strpos( (string) $block['attrs']['className'], 'wi-live-over-admin-only' ) ) {
			return $block_content;
		}
		if ( ! is_singular( 'page' ) ) {
			return $block_content;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id <= 0 || ! wi_live_over_is_closed_wp_page( $post_id ) ) {
			return $block_content;
		}
		if ( current_user_can( 'edit_posts' ) ) {
			return $block_content;
		}
		return '';
	}
}
add_filter( 'render_block', 'wi_live_over_render_block_hide_admin_only_for_participants', 10, 2 );


add_filter( 'body_class', 'wi_live_over_native_body_class', 18 );

if ( ! function_exists( 'wi_live_over_append_preview_params_to_view_link' ) ) {
	/**
	 * Gutenberg "View page" / permalink in admin: add preview lid so editors see the closed shell.
	 *
	 * @param string $permalink Page URL.
	 * @param int    $post_id   Page id.
	 * @return string
	 */
	function wi_live_over_append_preview_params_to_view_link( $permalink, $post_id ) {
		$post_id = is_object( $post_id ) ? ( isset( $post_id->ID ) ? (int) $post_id->ID : 0 ) : (int) $post_id;
		if ( $post_id <= 0 || ! function_exists( 'wi_live_over_is_closed_wp_page' ) || ! wi_live_over_is_closed_wp_page( $post_id ) ) {
			return $permalink;
		}
		if ( false !== strpos( (string) $permalink, 'preview=' ) ) {
			return $permalink;
		}
		$is_editor_context = is_admin();
		if ( ! $is_editor_context && defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			$is_editor_context = true;
		}
		if ( ! $is_editor_context ) {
			return $permalink;
		}
		return add_query_arg(
			array(
				'lid'     => '11111',
				'preview' => 'true',
			),
			$permalink
		);
	}
}
add_filter( 'page_link', 'wi_live_over_append_preview_params_to_view_link', 20, 2 );

if ( ! function_exists( 'wi_live_over_get_minimal_page_template_path' ) ) {
	/**
	 * Plugin registration shell (no theme header/sidebar) for live-over closed pages.
	 *
	 * @return string Absolute path or empty.
	 */
	function wi_live_over_get_minimal_page_template_path() {
		$path = WEBINARIGNITION_PATH . 'templates/registration/page-webinar-registration.php';
		return file_exists( $path ) ? $path : '';
	}
}

if ( ! function_exists( 'wi_live_over_filter_template_include_minimal_shell' ) ) {
	/**
	 * Classic+GB themes often ship page-webinar-registration.php with get_header() + sidebar.
	 * Closed pages must use the WI minimal shell like registration on classic_no_gb.
	 *
	 * @param string $template Resolved template path.
	 * @return string
	 */
	function wi_live_over_filter_template_include_minimal_shell( $template ) {
		if ( is_admin() || ! is_singular( 'page' ) ) {
			return $template;
		}
		if ( function_exists( 'webinarignition_is_site_editor_request' ) && webinarignition_is_site_editor_request() ) {
			return $template;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id <= 0 || ! function_exists( 'wi_live_over_is_closed_wp_page' ) || ! wi_live_over_is_closed_wp_page( $post_id ) ) {
			return $template;
		}
		$campaign_id = function_exists( 'wi_live_over_resolve_campaign_id_for_post' )
			? wi_live_over_resolve_campaign_id_for_post( $post_id )
			: 0;
		if ( $campaign_id <= 0 || ! class_exists( 'WebinarignitionManager' ) ) {
			return $template;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! is_object( $webinar_data ) || ! function_exists( 'wi_live_over_applies' ) || ! wi_live_over_applies( $webinar_data ) ) {
			return $template;
		}
		$minimal = wi_live_over_get_minimal_page_template_path();
		return '' !== $minimal ? $minimal : $template;
	}
}
add_filter( 'template_include', 'wi_live_over_filter_template_include_minimal_shell', 1000000 );
