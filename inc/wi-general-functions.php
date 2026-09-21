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
	 * 5) Title/slug contains an imprint keyword — catches combined pages such as
	 *    "Impressum & Datenschutz", which match neither an exact title nor a fixed slug.
	 *
	 * Result is cached per request and per locale (emails switch locale per campaign).
	 *
	 * @return WP_Post|null Published page, or null.
	 */
	function wi_get_imprint_page() {
		static $cache = array();

		$cache_key = (string) get_locale();
		if ( array_key_exists( $cache_key, $cache ) ) {
			return $cache[ $cache_key ];
		}

		$cache[ $cache_key ] = wi_resolve_imprint_page();

		return $cache[ $cache_key ];
	}
}

if ( ! function_exists( 'wi_resolve_imprint_page' ) ) {
	/**
	 * Uncached lookup behind wi_get_imprint_page().
	 *
	 * @return WP_Post|null Published page, or null.
	 */
	function wi_resolve_imprint_page() {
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

		return wi_find_page_by_legal_keyword( wi_legal_keywords( 'imprint' ) );
	}
}

if ( ! function_exists( 'wi_legal_keywords' ) ) {
	/**
	 * Words that mark a page as imprint or as privacy policy, across the locales WI ships.
	 *
	 * @param string $kind 'imprint' or 'privacy'.
	 * @return string[] Lowercase keywords.
	 */
	function wi_legal_keywords( $kind ) {
		$imprint = array( 'impressum', 'imprint', 'legal notice', 'legal-notice', 'mentions legales', 'mentions-legales', 'mentions légales', 'aviso legal', 'note legali', 'colofon' );
		$privacy = array( 'datenschutz', 'privacy', 'privacidad', 'privacy policy', 'politique de confidentialite', 'politique de confidentialité', 'privacybeleid', 'informativa privacy' );

		$keywords = 'privacy' === $kind ? $privacy : $imprint;

		/**
		 * Filter the keywords used to recognise a legal page by title, slug or content.
		 *
		 * @param string[] $keywords Lowercase keywords.
		 * @param string   $kind     'imprint' or 'privacy'.
		 */
		$keywords = apply_filters( 'wi_legal_keywords', $keywords, $kind );

		return is_array( $keywords ) ? $keywords : array();
	}
}

if ( ! function_exists( 'wi_find_page_by_legal_keyword' ) ) {
	/**
	 * Published page whose title or slug contains one of the keywords.
	 *
	 * Deliberately title/slug only — searching the body would match every blog post that merely
	 * mentions the word. Shortest title wins, so "Impressum" beats "Impressum, AGB und Widerruf".
	 *
	 * @param string[] $keywords Lowercase keywords.
	 * @return WP_Post|null
	 */
	function wi_find_page_by_legal_keyword( $keywords ) {
		global $wpdb;

		if ( ! is_array( $keywords ) || empty( $keywords ) || ! isset( $wpdb ) ) {
			return null;
		}

		$conditions = array();
		$values     = array();
		foreach ( $keywords as $keyword ) {
			if ( ! is_string( $keyword ) || '' === trim( $keyword ) ) {
				continue;
			}
			$like         = '%' . $wpdb->esc_like( trim( $keyword ) ) . '%';
			$conditions[] = '( post_title LIKE %s OR post_name LIKE %s )';
			$values[]     = $like;
			$values[]     = $like;
		}

		if ( empty( $conditions ) ) {
			return null;
		}

		$sql = "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND ( "
			. implode( ' OR ', $conditions )
			. ' ) ORDER BY CHAR_LENGTH( post_title ) ASC, ID ASC LIMIT 1';

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- placeholders are built above and passed through prepare(); result is cached per request in wi_get_imprint_page().
		$page_id = (int) $wpdb->get_var( $wpdb->prepare( $sql, $values ) );

		if ( $page_id <= 0 ) {
			return null;
		}

		$page = get_post( $page_id );

		return $page instanceof WP_Post ? $page : null;
	}
}

if ( ! function_exists( 'wi_page_mentions_legal_keyword' ) ) {
	/**
	 * Does this page cover the other legal topic as well (combined imprint + privacy page)?
	 *
	 * Title and slug first, body last. Page builders keep their layout in post meta, so an empty
	 * body is not proof of absence — but it is also not proof of presence, and a wrong "Imprint"
	 * link is worse than a missing one.
	 *
	 * @param WP_Post|null $page     Page to inspect.
	 * @param string[]     $keywords Lowercase keywords to look for.
	 * @return bool
	 */
	function wi_page_mentions_legal_keyword( $page, $keywords ) {
		if ( ! $page instanceof WP_Post || ! is_array( $keywords ) || empty( $keywords ) ) {
			return false;
		}

		$haystack = strtolower( $page->post_title . ' ' . $page->post_name . ' ' . wp_strip_all_tags( (string) $page->post_content ) );

		foreach ( $keywords as $keyword ) {
			if ( is_string( $keyword ) && '' !== trim( $keyword ) && false !== strpos( $haystack, strtolower( trim( $keyword ) ) ) ) {
				return true;
			}
		}

		return false;
	}
}

if ( ! function_exists( 'wi_get_legal_footer_links' ) ) {
	/**
	 * Ready-to-print HTML for the {imprint} and {privacy_policy} footer placeholders.
	 *
	 * Many hosts keep imprint and privacy on ONE page. When only one of the two is found and that
	 * page demonstrably covers both topics, both placeholders point at it — so neither legally
	 * required link disappears. When it covers only its own topic, the missing link stays away
	 * rather than pointing somewhere it does not belong.
	 *
	 * When neither page exists, both placeholders resolve to an empty string instead of an anchor
	 * with an empty href.
	 *
	 * @param bool $with_rel Add rel="noopener noreferrer" (frontend). Emails pass false.
	 * @return array Keys: imprint, privacy_policy, imprint_url, privacy_policy_url.
	 */
	function wi_get_legal_footer_links( $with_rel = true ) {
		$imprint_page = wi_get_imprint_page();
		$imprint_url  = $imprint_page instanceof WP_Post ? (string) get_permalink( $imprint_page->ID ) : '';

		$privacy_url  = function_exists( 'get_privacy_policy_url' ) ? (string) get_privacy_policy_url() : '';
		$privacy_page = null;
		if ( '' !== $privacy_url ) {
			$privacy_page_id = (int) get_option( 'wp_page_for_privacy_policy' );
			$privacy_page    = $privacy_page_id > 0 ? get_post( $privacy_page_id ) : null;
		}

		// One combined page: the page that exists carries both links, but only if it really covers both.
		if ( '' === $imprint_url && '' !== $privacy_url && wi_page_mentions_legal_keyword( $privacy_page, wi_legal_keywords( 'imprint' ) ) ) {
			$imprint_url = $privacy_url;
		}
		if ( '' === $privacy_url && '' !== $imprint_url && wi_page_mentions_legal_keyword( $imprint_page, wi_legal_keywords( 'privacy' ) ) ) {
			$privacy_url = $imprint_url;
		}

		$rel = $with_rel ? ' rel="noopener noreferrer"' : '';

		$imprint_html = '' !== $imprint_url
			? '<a href="' . esc_url( $imprint_url ) . '" target="_blank"' . $rel . '>' . esc_html__( 'Imprint', 'webinar-ignition' ) . '</a>'
			: '';

		$privacy_html = '' !== $privacy_url
			? '<a href="' . esc_url( $privacy_url ) . '" target="_blank"' . $rel . '>' . esc_html__( 'Privacy Policy', 'webinar-ignition' ) . '</a>'
			: '';

		/**
		 * Filter the resolved legal footer links.
		 *
		 * @param array $links    imprint, privacy_policy, imprint_url, privacy_policy_url.
		 * @param bool  $with_rel Whether rel="noopener noreferrer" was added.
		 */
		return apply_filters(
			'wi_legal_footer_links',
			array(
				'imprint'            => $imprint_html,
				'privacy_policy'     => $privacy_html,
				'imprint_url'        => $imprint_url,
				'privacy_policy_url' => $privacy_url,
			),
			$with_rel
		);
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

if ( ! function_exists( 'webinarignition_cta_should_wrap_in_iframe' ) ) {
	/**
	 * Decide whether a CTA's content should be loaded inside an iframe.
	 *
	 * Rule: wrap when the content uses a generic WordPress shortcode (e.g.
	 * [democracy id="1"], [booking id="1"]) that has NO iframe of its own, so
	 * interactions don't reload the whole webinar room. Never double-wrap when
	 * the content already renders its own iframe ([advanced_iframe] or a raw
	 * <iframe>).
	 *
	 * @param string $content CTA body (raw, before do_shortcode).
	 * @return bool
	 */
	function webinarignition_cta_should_wrap_in_iframe( $content ) {
		if ( empty( $content ) || ! is_string( $content ) ) {
			return false;
		}

		// Self-contained iframe -> never double-wrap.
		if ( false !== strpos( $content, '[advanced_iframe' ) || false !== stripos( $content, '<iframe' ) ) {
			return false;
		}

		// Any generic WP shortcode -> needs an iframe to not reload the room.
		// The advanced_iframe shortcode is already excluded above.
		return (bool) preg_match( '/\[[a-z][a-z0-9_-]*[\s\]]/i', $content );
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

if ( ! function_exists( 'webinarignition_extract_advanced_iframe_src' ) ) {
	/**
	 * Extract src URL from an [advanced_iframe] shortcode string.
	 *
	 * @param string $content CTA HTML / shortcode.
	 * @return string Sanitized URL or empty.
	 */
	function webinarignition_extract_advanced_iframe_src( $content ) {
		$content = (string) $content;
		if ( '' === $content ) {
			return '';
		}
		if ( ! preg_match( '/\[advanced_iframe[^\]]*?\bsrc\s*=\s*(["\'])([^"\']+)\1/i', $content, $m ) ) {
			if ( ! preg_match( '/\[advanced_iframe[^\]]*?\bsrc\s*=\s*([^\s\]]+)/i', $content, $m2 ) ) {
				return '';
			}
			$raw = trim( $m2[1], "\"'" );
		} else {
			$raw = $m[2];
		}
		$raw = html_entity_decode( $raw, ENT_QUOTES, 'UTF-8' );
		if ( '' === $raw || 'page' === strtolower( $raw ) ) {
			return '';
		}
		if ( false !== strpos( $raw, '{' ) || false !== stripos( $raw, '%7B' ) ) {
			return '';
		}
		$url = esc_url_raw( $raw );
		if ( ! $url || ! preg_match( '#^https?://#i', $url ) ) {
			return '';
		}
		return $url;
	}
}

if ( ! function_exists( 'webinarignition_cta_native_iframe_fallback_html' ) ) {
	/**
	 * Participant-safe CTA when Advanced iFrame is inactive or shortcode cannot render.
	 * Prefer a native iframe + open link over an admin-only install block.
	 *
	 * @param string $content Raw CTA content containing [advanced_iframe] and/or HTML.
	 * @return string Escaped HTML.
	 */
	function webinarignition_cta_native_iframe_fallback_html( $content ) {
		$content = (string) $content;
		$src     = webinarignition_extract_advanced_iframe_src( $content );
		$rest    = trim( preg_replace( '/\[advanced_iframe[^\]]*\]/i', '', $content ) );
		$rest    = trim( preg_replace( '/<\/?p>\s*/i', '', $rest ) );
		$open    = __( 'Open offer', 'webinar-ignition' );
		$html    = '<div class="wi-cta-native-iframe-fallback">';
		if ( $src ) {
			$html .= '<iframe class="wi-cta-native-iframe" src="' . esc_url( $src ) . '" width="100%" height="100%" style="min-height:420px;width:100%;border:0;" loading="lazy" referrerpolicy="no-referrer-when-downgrade" sandbox="allow-scripts allow-same-origin allow-forms allow-popups allow-popups-to-escape-sandbox allow-top-navigation-by-user-activation" title="' . esc_attr__( 'Offer', 'webinar-ignition' ) . '"></iframe>';
			$html .= '<p class="wi-cta-native-iframe-open" style="margin:10px 0;text-align:center;"><a href="' . esc_url( $src ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $open ) . '</a></p>';
		} elseif ( $rest !== '' ) {
			$html .= wp_kses_post( $rest );
		} else {
			$html .= '<p class="wi-cta-native-iframe-open" style="margin:10px 0;text-align:center;">' . esc_html__( 'This offer could not be embedded. Ask the host to install Advanced iFrame, or open the offer link if provided.', 'webinar-ignition' ) . '</p>';
		}
		$html .= '</div>';
		return $html;
	}
}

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
