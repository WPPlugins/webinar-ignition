<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
if ( ! function_exists( 'wi_get_page_by_title' ) ) {
	function wi_get_page_by_title( $title = 'sample post' ) {

		$page_title = sanitize_title( $title );

		$query = new WP_Query(
			array(
				'post_type'              => 'page',
				'title'                  => $page_title,
				'post_status'            => 'all',
				'posts_per_page'         => 1,
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false,
				'orderby'                => 'post_date ID',
				'order'                  => 'ASC',
			)
		);

		if ( ! empty( $query->post ) ) {
			$page_got_by_title = $query->post;
		} else {
			$page_got_by_title = null;
		}

		return $page_got_by_title;
	}
}//end if

if ( ! function_exists( 'wi_get_publish_page_by_exact_title' ) ) {
	/**
	 * Find a published page whose post_title matches exactly (accents, locale-specific wording).
	 *
	 * @param string $title Page title as stored in WP (e.g. translated "Imprint" label from .mo).
	 * @return WP_Post|null
	 */
	function wi_get_publish_page_by_exact_title( $title ) {
		if ( ! is_string( $title ) || '' === trim( $title ) ) {
			return null;
		}
		$page = get_page_by_title( $title, OBJECT, 'page' );
		if ( $page instanceof WP_Post && 'publish' === $page->post_status ) {
			return $page;
		}
		return null;
	}
}

if ( ! function_exists( 'wi_get_imprint_page' ) ) {
	/**
	 * Resolve the legal/imprint page for {imprint} placeholders.
	 *
	 * 1) Page title = translated string for msgid "Imprint" (webinar-ignition .mo, current locale).
	 * 2) Title "Imprint" (English) if different from (1) — e.g. English title on a translated admin UI.
	 * 3) Slug from sanitize_title( translated label ) — e.g. impressum, mentions-legales.
	 * 4) Small set of legacy URL slugs (mixed-language sites), not per-language strings.
	 *
	 * @return WP_Post|null Published page, or null.
	 */
	function wi_get_imprint_page() {
		$imprint_label = __( 'Imprint', 'webinar-ignition' );
		if ( ! is_string( $imprint_label ) || '' === trim( $imprint_label ) ) {
			$imprint_label = 'Imprint';
		}

		$page = wi_get_publish_page_by_exact_title( $imprint_label );
		if ( $page instanceof WP_Post ) {
			return $page;
		}

		if ( 'Imprint' !== $imprint_label ) {
			$page = wi_get_publish_page_by_exact_title( 'Imprint' );
			if ( $page instanceof WP_Post ) {
				return $page;
			}
		}

		$slug_from_label = sanitize_title( $imprint_label );
		if ( $slug_from_label !== '' ) {
			$page = get_page_by_path( $slug_from_label, OBJECT, 'page' );
			if ( $page instanceof WP_Post && 'publish' === $page->post_status ) {
				return $page;
			}
		}

		$slugs = array(
			'impressum-imprint',
			'imprint',
			'impressum',
			'legal-notice',
			'impressum-und-datenschutz',
		);

		foreach ( $slugs as $slug ) {
			$page = get_page_by_path( $slug, OBJECT, 'page' );
			if ( $page instanceof WP_Post && 'publish' === $page->post_status ) {
				return $page;
			}
		}

		return null;
	}
}

if ( ! function_exists( 'webinarignition_get_cta_aiframe_sc' ) ) {
	function webinarignition_get_cta_aiframe_sc( $webinar_id, $cta_index, $cta_iframe_sc = '' ) {

		$aiframe_id = "wi-cta-{$webinar_id}-{$cta_index}";

		$cta_aiframe_defaults = array(
			'src'                          => 'page',
			'id'                           => $aiframe_id,
			'name'                         => $aiframe_id,
			'use_shortcode_attribute_only' => 'true',
			'onload_resize'                => 'true',
			'onload_scroll_top'            => 'iframe',
			'hide_page_until_loaded'       => 'true',
			'scrolling'                    => 'yes',
			// 'height'                       => '0',
			'onload_resize_delay'          => '2000',
			'width'                        => '100%',
			'content_id'                   => '',
			'content_styles'               => '',
			'parent_content_css'           => '.timedUnderArea { padding: 0; }',
			'iframe_content_id'            => 'body',
			'iframe_content_styles'        => 'background-color: white',
			'iframe_content_css'           => '',
			'iframe_hide_elements'		   => '#wpadminbar',
			'iframe_hide_elements_onload'  => 'true',
		);

		$user_defined_attrs = array();

		if ( ! empty( $cta_iframe_sc ) ) {
			$cta_iframe_sc      = str_replace( array( '[advanced_iframe', '/]', ']' ), '', $cta_iframe_sc );
			$user_defined_attrs = shortcode_parse_atts( $cta_iframe_sc );
		}

		if ( ! is_array( $user_defined_attrs ) ) {
			$user_defined_attrs = array();
		}

		if ( isset( $user_defined_attrs['iframe_content_css'] ) && ! empty( $user_defined_attrs['iframe_content_css'] ) ) {
			$cta_aiframe_defaults['iframe_content_css'] = $cta_aiframe_defaults['iframe_content_css'] . ' ' . $user_defined_attrs['iframe_content_css'];
			unset( $user_defined_attrs['iframe_content_css'] );
		}

		$cta_aiframe_attr = wp_parse_args( $user_defined_attrs, $cta_aiframe_defaults );

		$cta_aiframe_attr['src']                          = 'page';
		$cta_aiframe_attr['id']                           = $aiframe_id;
		$cta_aiframe_attr['name']                         = $aiframe_id;
		$cta_aiframe_attr['use_shortcode_attribute_only'] = 'true';

		$cta_aiframe_final_sc = '[advanced_iframe ';
		foreach ( $cta_aiframe_attr as $key => $value ) {
			$cta_aiframe_final_sc .= $key . '="' . $value . '" ';
		}

		$cta_aiframe_final_sc .= ']';
		$cta_aiframe_final_sc .= '<style>' . $cta_aiframe_defaults['iframe_content_css'] . '</style>';
		// $cta_aiframe_final_sc = '[advanced_iframe use_shortcode_attributes_only="true" src="page" width="300" height="300" id="'. $aiframe_id . '" onload_resize="true" onload_scroll_top="iframe" hide_page_until_loaded="true" iframe_content_id="body" iframe_content_styles="background-color: rgba(255, 255, 255, 0.00);" iframe_hide_elements="header,nav,aside,footer,#wpadminbar"]';

		return $cta_aiframe_final_sc;
	}
}//end if

if ( ! function_exists( 'wi_get_site_editor_global_styles_url' ) ) {
	/**
	 * Site Editor → Styles (global colours). Same path WI uses for TT25 / classic bridge.
	 *
	 * @return string
	 */
	function wi_get_site_editor_global_styles_url() {
		if ( class_exists( 'WebinarIgnition_Theme_Manager' ) ) {
			return WebinarIgnition_Theme_Manager::get_wi_site_editor_styles_url();
		}

		return admin_url( 'site-editor.php?p=' . rawurlencode( '/styles' ) );
	}
}

if ( ! function_exists( 'wi_get_latest_webinar_registration_page_id' ) ) {
	/**
	 * Newest campaign row in webinarignition table → primary registration page ID for Site Editor context.
	 *
	 * @return int 0 if none.
	 */
	function wi_get_latest_webinar_registration_page_id() {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return 0;
		}
		$table = $wpdb->prefix . 'webinarignition';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from trusted prefix.
		$webinar_id = (int) $wpdb->get_var( "SELECT ID FROM `{$table}` ORDER BY ID DESC LIMIT 1" );
		if ( $webinar_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return 0;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_record_by_id( $webinar_id, 'object' );
		if ( ! $webinar_data ) {
			return 0;
		}
		$page_id = WebinarignitionManager::webinarignition_get_webinar_page_id( $webinar_data, 'registration' );
		if ( is_array( $page_id ) ) {
			$ids     = array_filter( array_map( 'absint', $page_id ) );
			$default = isset( $webinar_data->default_registration_page ) ? absint( $webinar_data->default_registration_page ) : 0;
			if ( $default && in_array( $default, $ids, true ) ) {
				$page_id = $default;
			} elseif ( ! empty( $ids ) ) {
				$page_id = (int) reset( $ids );
			} else {
				$page_id = 0;
			}
		}
		$page_id = absint( $page_id );
		if ( $page_id && get_post_type( $page_id ) === 'page' && 'publish' === get_post_status( $page_id ) ) {
			return $page_id;
		}
		$fallback = WebinarignitionManager::webinarignition_get_webinar_post_id( $webinar_id );
		$fallback = absint( $fallback );
		if ( $fallback && get_post_type( $fallback ) === 'page' && 'publish' === get_post_status( $fallback ) ) {
			return $fallback;
		}

		return 0;
	}
}

if ( ! function_exists( 'wi_get_site_editor_latest_registration_url' ) ) {
	/**
	 * Site Editor URL editing the latest webinar registration page (canvas + post context).
	 *
	 * @return string Empty if no suitable page.
	 */
	function wi_get_site_editor_latest_registration_url() {
		$page_id = wi_get_latest_webinar_registration_page_id();
		if ( $page_id < 1 ) {
			return '';
		}
		if ( class_exists( 'WebinarIgnition_Theme_Manager' ) ) {
			return WebinarIgnition_Theme_Manager::get_wi_site_editor_post_entity_url( $page_id );
		}

		return add_query_arg(
			array(
				'postType' => 'page',
				'postId'   => (string) $page_id,
				'canvas'   => 'edit',
			),
			admin_url( 'site-editor.php' )
		);
	}
}
