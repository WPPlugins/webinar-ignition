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
		$query = new WP_Query(
			array(
				'post_type'              => 'page',
				'title'                  => $title,
				'post_status'            => 'publish',
				'posts_per_page'         => 1,
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false,
			)
		);
		if ( ! empty( $query->post ) && $query->post instanceof WP_Post ) {
			return $query->post;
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

if ( ! function_exists( 'wi_normalize_cta_smart_quotes' ) ) {
	/**
	 * Replace curly/smart quotes in CTA HTML so [advanced_iframe] attrs parse correctly.
	 *
	 * @param string $html CTA HTML or shortcode string.
	 * @return string
	 */
	function wi_normalize_cta_smart_quotes( $html ) {
		if ( ! is_string( $html ) || '' === $html ) {
			return $html;
		}
		return str_replace(
			array( "\xe2\x80\x9c", "\xe2\x80\x9d", "\xe2\x80\x98", "\xe2\x80\x99" ),
			array( '"', '"', "'", "'" ),
			$html
		);
	}
}

if ( ! function_exists( 'wi_cta_content_should_skip_wpautop' ) ) {
	/**
	 * wpautop breaks [advanced_iframe] shortcodes and Freemius checkout embeds in CTA tabs.
	 *
	 * @param string $html CTA HTML before autop.
	 * @return bool
	 */
	function wi_cta_content_should_skip_wpautop( $html ) {
		if ( ! is_string( $html ) || '' === $html ) {
			return false;
		}
		if ( preg_match( '/\[advanced_iframe\b/i', $html ) ) {
			return true;
		}
		if ( preg_match( '/<iframe[^>]*src\s*=\s*[\'"]https:\/\/checkout\.freemius\.com\//i', $html ) ) {
			return true;
		}
		if ( preg_match( '/\[advanced_iframe[^>]*src=[\'"]https:\/\/checkout\.freemius\.com\//i', $html ) ) {
			return true;
		}
		if ( preg_match( '/<(p|div|h[1-6]|ul|ol|li|table|blockquote|figure|span|br)[\s>\/]/i', $html ) ) {
			return true;
		}
		// TinyMCE / Code tab HTML: never run wpautop again (preserves paragraphs and line breaks).
		return (bool) preg_match( '/<[a-z][a-z0-9]*[\s>\/]/i', $html );
	}
}


if ( ! function_exists( 'wi_cta_normalize_tawk_embed_markup' ) ) {
	/**
	 * TN sidebar CTAs: raw Tawk <script> does not run via jQuery .html(); use Advanced iFrame shortcode.
	 *
	 * @param string $html CTA HTML from console.
	 * @return string
	 */
	function wi_cta_normalize_tawk_embed_markup( $html ) {
		if ( ! is_string( $html ) || '' === $html ) {
			return $html;
		}
		if ( false === stripos( $html, 'tawk' ) ) {
			return $html;
		}
		$html = preg_replace( '/\.setAttribute\s*\(\s*[\'\"]crossorigin[\'\"]\s*,\s*[\'\"]\*[\'\"]\s*\)\s*;?/i', '', $html );
		$prop = '';
		$wid  = '';
		if ( preg_match( '/embed\.tawk\.to\/([a-f0-9]+)\/([a-z0-9]+)/i', $html, $m ) ) {
			$prop = $m[1];
			$wid  = $m[2];
		} elseif ( preg_match( '/tawk\.to\/chat\/([a-f0-9]+)\/([a-z0-9]+)/i', $html, $m ) ) {
			$prop = $m[1];
			$wid  = $m[2];
		}
		if ( '' === $prop || '' === $wid ) {
			return $html;
		}
		$canonical = '[advanced_iframe src="https://tawk.to/chat/' . $prop . '/' . $wid . '" width="100%" height="100%" transparency="true" use_shortcode_attributes_only="true" scrolling="auto"]';
		if ( preg_match( '/<script|createElement\s*\(\s*[\'\"]script|\[advanced_iframe/i', $html ) ) {
			return $canonical;
		}
		return $html;
	}
}

if ( ! function_exists( 'wi_cta_needs_advanced_iframe_wrapper' ) ) {
	/**
	 * Auto-wrap only when embed/iframe content needs Advanced iFrame isolation — not plain TinyMCE text.
	 *
	 * @param string $html CTA HTML.
	 * @return bool
	 */
	function wi_cta_needs_advanced_iframe_wrapper( $html ) {
		if ( ! is_string( $html ) || '' === trim( $html ) ) {
			return false;
		}
		if ( preg_match( '/\[advanced_iframe\b/i', $html ) ) {
			return false;
		}
		if ( preg_match( '/<iframe\b/i', $html ) ) {
			return true;
		}
		if ( preg_match( '/\[amelia/i', $html ) ) {
			return true;
		}
		if ( preg_match( '/<(embed|object)\b/i', $html ) ) {
			return true;
		}
		return (bool) preg_match( '/(youtube\.com|youtu\.be|vimeo\.com|wistia\.|calendly\.com|checkout\.freemius\.com|tawk\.to|embed\.tawk\.to)/i', $html );
	}
}

if ( ! function_exists( 'wi_is_advanced_iframe_cta_embed_page' ) ) {
	/**
	 * Advanced iFrame temp page created for live CTA isolation (src=page).
	 *
	 * @param int $post_id Optional post ID.
	 * @return bool
	 */
	function wi_is_advanced_iframe_cta_embed_page( $post_id = 0 ) {
		$post_id = absint( $post_id );
		if ( $post_id <= 0 ) {
			$post_id = (int) get_queried_object_id();
		}
		if ( $post_id <= 0 && is_singular() ) {
			$post_id = (int) get_the_ID();
		}
		if ( $post_id <= 0 ) {
			return false;
		}
		if ( 'ai_content_page' === get_post_type( $post_id ) ) {
			return true;
		}
		$slug = (string) get_post_field( 'post_name', $post_id );
		return ( '' !== $slug && 0 === strpos( $slug, 'iframe-wi-cta-' ) );
	}
}

if ( ! function_exists( 'wi_live_cta_shortcode_render_depth' ) ) {
	function wi_live_cta_shortcode_render_depth( $delta = 0 ) {
		static $depth = 0;
		if ( $delta > 0 ) {
			$depth += (int) $delta;
		} elseif ( $delta < 0 && $depth > 0 ) {
			$depth += (int) $delta;
		}
		return $depth;
	}

	function wi_live_cta_shortcode_render_push() {
		wi_live_cta_shortcode_render_depth( 1 );
	}

	function wi_live_cta_shortcode_render_pop() {
		wi_live_cta_shortcode_render_depth( -1 );
	}

	function wi_live_cta_shortcode_render_active() {
		return wi_live_cta_shortcode_render_depth() > 0;
	}
}

if ( ! function_exists( 'wi_should_allow_hc_webinar_block_shortcode' ) ) {
	/**
	 * HC campaigns normally hide [wi_webinar_block] except on explicit SC custom pages
	 * or live CTA iframe embed surfaces.
	 *
	 * @param int $post_id Frontend post ID.
	 * @return bool
	 */
	function wi_should_allow_hc_webinar_block_shortcode( $post_id = 0 ) {
		$post_id = absint( $post_id );
		if ( $post_id <= 0 && is_singular() ) {
			$post_id = (int) get_the_ID();
		}
		if ( $post_id > 0 ) {
			$mode = (string) get_post_meta( $post_id, '_wi_page_mode', true );
			if ( in_array( $mode, array( 'gb_sc_custom', 'hc_sc_custom' ), true ) ) {
				return true;
			}
		}
		if ( function_exists( 'wi_is_advanced_iframe_cta_embed_page' ) && wi_is_advanced_iframe_cta_embed_page( $post_id ) ) {
			return true;
		}
		return function_exists( 'wi_live_cta_shortcode_render_active' ) && wi_live_cta_shortcode_render_active();
	}
}

if ( ! function_exists( 'wi_enqueue_advanced_iframe_parent_assets' ) ) {
	/**
	 * Ensure Advanced iFrame parent JS (aiProcessMessage) loads on live CTA pages.
	 * Poll/AJAX-expanded CTAs do not trigger the plugin's post-content shortcode enqueue.
	 *
	 * @return void
	 */
	function wi_enqueue_advanced_iframe_parent_assets() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$ai_main = 'advanced-iframe/advanced-iframe.php';
		$ai_pro  = 'advanced-iframe-pro/advanced-iframe-pro.php';
		if ( ! is_plugin_active( $ai_main ) && ! is_plugin_active( $ai_pro ) ) {
			return;
		}
		$plugin_rel = is_plugin_active( $ai_main ) ? $ai_main : $ai_pro;
		$options    = get_option( 'advancediFrameAdminOptions', array() );
		$version    = ! empty( $options['version_counter'] ) ? $options['version_counter'] : '1';
		$dep        = ( ! empty( $options['load_jquery'] ) && 'true' === $options['load_jquery'] ) ? array( 'jquery' ) : array();
		$footer     = ( ! empty( $options['include_scripts_in_footer'] ) && 'true' === $options['include_scripts_in_footer'] );
		if ( ! wp_script_is( 'ai-js', 'registered' ) ) {
			wp_register_script( 'ai-js', plugins_url( 'js/ai.min.js', $plugin_rel ), $dep, $version, $footer );
			wp_localize_script(
				'ai-js',
				'MyAjax',
				array(
					'ajaxurl'  => admin_url( 'admin-ajax.php' ),
					'security' => wp_create_nonce( 'aip-parameter-nonce' ),
				)
			);
		}
		wp_enqueue_script( 'ai-js' );
		if ( ! wp_script_is( 'ai-external-js', 'registered' ) ) {
			wp_register_script( 'ai-external-js', plugins_url( 'js/ai_external.js', $plugin_rel ), array_merge( $dep, array( 'ai-js' ) ), $version, false );
		}
		wp_enqueue_script( 'ai-external-js' );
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
			'resize_on_ajax'               => '400',
			'resize_on_ajax_jquery'        => 'true',
			'resize_min_height'            => '200',
			'width'                        => '100%',
			'content_id'                   => '',
			'content_styles'               => '',
			'parent_content_css'           => '.timedUnderArea { padding: 0; }',
			'iframe_content_id'            => 'body',
			'iframe_content_styles'        => 'background-color: white',
			'iframe_content_css'           => '',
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
		if ( ! empty( $cta_aiframe_defaults['iframe_content_css'] ) ) {
			$cta_aiframe_final_sc .= '<style>' . $cta_aiframe_defaults['iframe_content_css'] . '</style>';
		}
		// $cta_aiframe_final_sc = '[advanced_iframe use_shortcode_attributes_only="true" src="page" width="300" height="300" id="'. $aiframe_id . '" onload_resize="true" onload_scroll_top="iframe" hide_page_until_loaded="true" iframe_content_id="body" iframe_content_styles="background-color: rgba(255, 255, 255, 0.00);" iframe_hide_elements="header,nav,aside,footer,#wpadminbar"]';

		return $cta_aiframe_final_sc;
	}
}//end if

if ( ! function_exists( 'wi_get_admin_general_settings_url' ) ) {
	/**
	 * Kanonische WebinarIgnition Allgemein-Einstellungen (wp-admin submenu slug: webinarignition_settings).
	 *
	 * @return string
	 */
	function wi_get_admin_general_settings_url() {
		return admin_url( 'admin.php?page=webinarignition_settings&tab=general' );
	}
}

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
		if ( $webinar_id < 1 ) {
			return 0;
		}
		$page_id = function_exists( 'wi_get_default_registration_page_id_for_campaign' )
			? wi_get_default_registration_page_id_for_campaign( $webinar_id )
			: 0;
		if ( $page_id < 1 && function_exists( 'wi_get_any_registration_page_id_for_campaign' ) ) {
			$page_id = wi_get_any_registration_page_id_for_campaign( $webinar_id );
		}
		$page_id = absint( $page_id );
		if ( $page_id < 1 ) {
			return 0;
		}
		$post = get_post( $page_id );
		if ( ! $post || 'page' !== $post->post_type ) {
			return 0;
		}
		if ( ! in_array( $post->post_status, array( 'publish', 'draft', 'private' ), true ) ) {
			return 0;
		}

		return $page_id;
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
			return WebinarIgnition_Theme_Manager::get_wi_site_editor_post_entity_url_with_styles_sidebar( $page_id );
		}

		return add_query_arg(
			array(
				'postType'       => 'page',
				'postId'         => (string) $page_id,
				'canvas'         => 'edit',
				'wi_open_styles' => '1',
			),
			admin_url( 'site-editor.php' )
		);
	}
}
