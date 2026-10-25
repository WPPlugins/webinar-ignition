<?php
/**
 * Native (theme) thank-you rendering for Gutenberg-mode campaigns: shortcodes + helpers.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_ty_native_should_use_gutenberg_shell' ) ) {
	/**
	 * True when thank-you would use the GB shell (not legacy HC only).
	 *
	 * @param int $webinar_id Campaign id.
	 * @return bool
	 */
	function wi_ty_native_should_use_gutenberg_shell( $webinar_id ) {
		$webinar_id = (int) $webinar_id;
		if ( $webinar_id <= 0 ) {
			return false;
		}
		$shell_mode = function_exists( 'wi_get_thankyou_shell_page_mode' )
			? wi_get_thankyou_shell_page_mode( $webinar_id )
			: ( function_exists( 'wi_get_page_mode' ) ? wi_get_page_mode( $webinar_id ) : 'legacy' );

		return ( 'gutenberg' === $shell_mode )
			|| ( function_exists( 'wi_is_gb_sc_mode' ) && wi_is_gb_sc_mode( $shell_mode ) );
	}
}


if ( ! function_exists( 'wi_ty_native_is_confirmed_ty_request' ) ) {
	/**
	 * True when the visitor hit a thank-you deep-link (?confirmed|?thankyou + resolvable ?lid=) on the frontend.
	 * Used to load TY countdown/grid assets in the theme even when the GB-shell heuristics are off (HC campaigns).
	 *
	 * @return bool
	 */
	function wi_ty_native_is_confirmed_ty_request() {
		if ( is_admin() ) {
			return false;
		}
		if ( ! isset( $_GET['lid'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}
		$lid = trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $lid || 0 === strcasecmp( $lid, '[lead_id]' ) ) {
			return false;
		}
		// TY deep links from email/bookmarks often use `code=` (possibly empty) without `confirmed`.
		// Callers gate this behind dedicated TY pages + valid `lid`.
		return isset( $_GET['confirmed'] )
			|| isset( $_GET['thankyou'] )
			|| array_key_exists( 'code', $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}
}

if ( ! function_exists( 'wi_ty_native_post_has_content' ) ) {
	/**
	 * Whether the dedicated TY page has editor content or TY shortcodes (not an empty shell).
	 *
	 * @param int $post_id Page id.
	 * @return bool
	 */
	function wi_ty_native_post_has_content( $post_id ) {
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
		if ( false !== strpos( $raw, '[webinarignition_ty_' ) ) {
			return true;
		}
		return '' !== trim( wp_strip_all_tags( $raw ) );
	}
}

if ( ! function_exists( 'wi_ty_native_try_handoff_to_theme' ) ) {
	/**
	 * Use native WP theme template instead of standalone thank-you PHP shell.
	 *
	 * @param int    $webinar_id   Campaign id.
	 * @param object $webinar_data Webinar data object.
	 * @return bool True when theme should render the page.
	 */
	function wi_ty_native_try_handoff_to_theme( $webinar_id, $webinar_data ) {
		if ( ! is_singular() ) {
			return false;
		}
		$post_id = (int) get_queried_object_id();
		$is_ty_page = $post_id > 0 && function_exists( 'wi_post_is_thankyou_surface' ) && wi_post_is_thankyou_surface( $post_id, $webinar_data );
		$_wi_ty_prev = isset( $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $is_ty_page && $_wi_ty_prev && $post_id > 0 && function_exists( 'wi_is_gb' ) && wi_is_gb( (int) $webinar_id ) && wi_ty_native_should_use_gutenberg_shell( (int) $webinar_id ) && wi_ty_native_post_has_content( $post_id ) ) {
			$is_ty_page = true;
		}
		if ( $post_id <= 0 || ! $is_ty_page ) {
			return false;
		}
		if ( ! wi_ty_native_should_use_gutenberg_shell( $webinar_id ) ) {
			return false;
		}
		if ( ! wi_ty_native_post_has_content( $post_id ) ) {
			return false;
		}
		if ( function_exists( 'wi_mark_lead_confirmed_once' ) ) {
			wi_mark_lead_confirmed_once( $webinar_data );
		}
		return true;
	}
}

if ( ! function_exists( 'wi_mark_lead_confirmed_once' ) ) {
	/**
	 * Fire lead-confirmed action once per lead (same as standalone TY shells).
	 *
	 * @param object|null $webinar_data Webinar data.
	 * @return void
	 */
	function wi_mark_lead_confirmed_once( $webinar_data ) {
		if ( empty( $webinar_data ) || ! is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
			return;
		}
		if ( class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_url_is_preview_page() ) {
			return;
		}
		$lid = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $lid || '[lead_id]' === $lid ) {
			return;
		}
		if ( ! function_exists( 'webinarignition_get_lead_info' ) ) {
			return;
		}
		// Hash-gate: $lid is the request ?lid — resolve through the ONE guarded resolver so a
		// numeric id cannot mark/notify a stranger as confirmed (host preview exempt).
		$lead_info = function_exists( 'wi_resolve_participant_lead' )
			? wi_resolve_participant_lead( $lid, $webinar_data, false )
			: webinarignition_get_lead_info( $lid, $webinar_data, false );
		if ( empty( $lead_info ) || empty( $lead_info->ID ) ) {
			return;
		}
		if ( get_option( 'webinarignition_lead_confirmed_' . $lead_info->ID ) ) {
			return;
		}
		$webinar_to_map   = get_option( 'wp2leads_itm_webinarignition_webinar_to_map', array() );
		$wi_ty_wb_key     = absint( $webinar_data->id );
		$wi_ty_wp2_mapped = is_array( $webinar_to_map ) && ( ! empty( $webinar_to_map[ $wi_ty_wb_key ] ) || ! empty( $webinar_to_map[ (string) $wi_ty_wb_key ] ) );
		if ( ! $wi_ty_wp2_mapped ) {
			return;
		}
		do_action( 'webinarignition_wp2leads_lead_confirmed', $lead_info->ID, $webinar_data->id );
	}
}

if ( ! function_exists( 'wi_ty_native_resolve_webinar_data' ) ) {
	/**
	 * Resolve webinar object for TY shortcodes (atts id or current page meta).
	 *
	 * @param array $atts Shortcode attributes.
	 * @return object|null
	 */
	function wi_ty_native_resolve_webinar_data( $atts ) {
		$atts = shortcode_atts(
			array( 'id' => 0 ),
			is_array( $atts ) ? $atts : array(),
			'webinarignition_ty'
		);
		$cid = absint( $atts['id'] );
		if ( ! $cid && is_singular() ) {
			$qid = (int) get_queried_object_id();
			$cid = (int) get_post_meta( $qid, 'webinarignitionx_webinar_id', true );
			if ( ! $cid ) {
				$cid = (int) get_post_meta( $qid, 'webinarignitionx_meta_box_select', true );
			}
		}
		if ( ! $cid || ! class_exists( 'WebinarignitionManager' ) ) {
			return null;
		}
		return WebinarignitionManager::webinarignition_get_webinar_data( $cid );
	}
}

if ( ! function_exists( 'wi_ty_native_ensure_globals' ) ) {
	/**
	 * Reset TY/global template vars when the campaign id changes (idempotent per request).
	 *
	 * @param object $webinar_data Webinar data.
	 * @return void
	 */
	function wi_ty_native_ensure_globals( $webinar_data ) {
		global $webinarignition_global_templates_vars, $webinarignition_ty_templates_vars;
		/*
		 * 2026-10-21 (Michael / OptimizePress): a TY shortcode can render on a page that the
		 * page-level TY enqueue does not recognise (not the campaign's registered custom TY,
		 * no dedicated template). Then nothing enqueued the thank-you bundle: the countdown
		 * came out as raw text ("6 / Tage / 3 / Stunden") and the ticket lost its layout.
		 * Rule: the shortcode carries its own styles, once per request.
		 */
		static $wi_ty_sc_assets_done = false;
		if ( ! $wi_ty_sc_assets_done ) {
			$wi_ty_sc_assets_done = true;
			if ( class_exists( 'WebinarignitionPowerupsShortcodes' ) && method_exists( 'WebinarignitionPowerupsShortcodes', 'webinarignition_enqueue_thankyou_page_script' ) ) {
				WebinarignitionPowerupsShortcodes::webinarignition_enqueue_thankyou_page_script( $webinar_data );
			}
		}
		$cid = isset( $webinar_data->id ) ? (int) $webinar_data->id : 0;
		$current = isset( $webinarignition_global_templates_vars['webinar_id'] )
			? (int) $webinarignition_global_templates_vars['webinar_id']
			: 0;
		if ( $current === $cid && ! empty( $webinarignition_ty_templates_vars ) ) {
			return;
		}
		$webinarignition_global_templates_vars = array();
		$webinarignition_ty_templates_vars       = array();
		if ( function_exists( 'webinarignition_get_global_templates_vars' ) ) {
			webinarignition_get_global_templates_vars( $webinar_data );
		}
		if ( function_exists( 'webinarignition_get_ty_templates_vars' ) ) {
			webinarignition_get_ty_templates_vars( $webinar_data );
		}
	}
}

if ( ! function_exists( 'wi_ty_native_enqueue_assets' ) ) {
	/**
	 * Enqueue TY CSS/JS when the dedicated TY page renders in the theme (native).
	 *
	 * @return void
	 */
	function wi_ty_native_enqueue_assets() {
		if ( ! is_singular( 'page' ) ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id <= 0 ) {
			return;
		}
		$dedicated_ty = function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( $post_id );
		$cid = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
		if ( ! $cid ) {
			$cid = (int) get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true );
		}
		if ( ! $cid && function_exists( 'wi_ty_resolve_campaign_id_for_post' ) ) {
			$cid = wi_ty_resolve_campaign_id_for_post( $post_id );
		}
		$custom_ty_slot = false;
		if ( ! $dedicated_ty && $cid > 0 && class_exists( 'WebinarignitionManager' ) ) {
			$_wi_ty_wd = WebinarignitionManager::webinarignition_get_webinar_data( $cid );
			$custom_ty_slot = is_object( $_wi_ty_wd ) && ! empty( $_wi_ty_wd->custom_thankyou_page ) && (int) $_wi_ty_wd->custom_thankyou_page === $post_id;
		}
		$admin_ty_preview_surface = function_exists( 'wi_ty_post_is_admin_preview_surface' )
			? (int) wi_ty_post_is_admin_preview_surface( $post_id )
			: 0;
		if ( $admin_ty_preview_surface > 0 ) {
			$cid = $admin_ty_preview_surface;
		}
		if ( ! $dedicated_ty && ! $custom_ty_slot && $admin_ty_preview_surface <= 0 ) {
			return;
		}
		$wi_ty_public = function_exists( 'wi_ty_native_is_confirmed_ty_request' ) && wi_ty_native_is_confirmed_ty_request();
		$wi_ty_shell  = $cid && wi_ty_native_should_use_gutenberg_shell( $cid ) && wi_ty_native_post_has_content( $post_id );
		$wi_ty_admin_preview = $admin_ty_preview_surface > 0
			&& class_exists( 'WebinarignitionManager' )
			&& WebinarignitionManager::webinarignition_url_is_preview_page();
		if ( ! $cid || ( ! $wi_ty_public && ! $wi_ty_shell && ! $wi_ty_admin_preview ) ) {
			return;
		}
		if ( ! class_exists( 'WebinarignitionManager' ) ) {
			return;
		}
		$wd = WebinarignitionManager::webinarignition_get_webinar_data( $cid );
		if ( empty( $wd ) || ! is_object( $wd ) ) {
			return;
		}
		wi_ty_native_ensure_globals( $wd );
		if ( class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_url_is_preview_page() ) {
			set_query_var( 'webinarignition_page', 'preview_auto_thankyou' );
		}
		if ( class_exists( 'WebinarignitionPowerupsShortcodes' ) && method_exists( 'WebinarignitionPowerupsShortcodes', 'webinarignition_enqueue_thankyou_page_script' ) ) {
			if ( ! function_exists( 'wi_ty_should_use_light_bundle_only' ) || ! wi_ty_should_use_light_bundle_only() ) {
				WebinarignitionPowerupsShortcodes::webinarignition_enqueue_thankyou_page_script( $wd );
			}
		}
		$assets = WEBINARIGNITION_URL . 'inc/lp/';
		if ( ! wp_style_is( 'webinarignition_ty_gutenberg', 'registered' ) ) {
			wp_register_style(
				'webinarignition_ty_gutenberg',
				$assets . 'css/ty-gutenberg.css',
				array(),
				defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1'
			);
		}
		if ( ! wp_style_is( 'webinarignition_ty_countdown_grid', 'registered' ) ) {
			$wi_ty_cd_grid_deps = array( 'webinarignition_ty_gutenberg' );
			if ( wp_style_is( 'webinarignition_countdown_ty', 'registered' ) ) {
				$wi_ty_cd_grid_deps[] = 'webinarignition_countdown_ty';
			}
			wp_register_style(
				'webinarignition_ty_countdown_grid',
				$assets . 'css/ty-countdown-grid.css',
				$wi_ty_cd_grid_deps,
				defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1'
			);
		}
		wp_enqueue_style( 'webinarignition_ty_gutenberg' );
		wp_enqueue_style( 'webinarignition_ty_countdown_grid' );
	}
}
add_action( 'wp_enqueue_scripts', 'wi_ty_native_enqueue_assets', 25 );

if ( ! function_exists( 'wi_ty_native_body_class' ) ) {
	/**
	 * Add body classes so TY CSS matches standalone GB shell.
	 *
	 * @param string[] $classes Body classes.
	 * @return string[]
	 */
	function wi_ty_native_body_class( $classes ) {
		if ( ! is_singular( 'page' ) ) {
			return $classes;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id <= 0 ) {
			return $classes;
		}

		$cid = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
		if ( ! $cid ) {
			$cid = (int) get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true );
		}
		if ( ! $cid && function_exists( 'wi_ty_resolve_campaign_id_for_post' ) ) {
			$cid = (int) wi_ty_resolve_campaign_id_for_post( $post_id );
		}
		if ( ! $cid && function_exists( 'wi_ty_post_is_admin_preview_surface' ) ) {
			$cid = (int) wi_ty_post_is_admin_preview_surface( $post_id );
		}

		$wi_ty_public = function_exists( 'wi_ty_native_is_confirmed_ty_request' ) && wi_ty_native_is_confirmed_ty_request();
		$wi_ty_shell  = $cid
			&& function_exists( 'wi_ty_native_should_use_gutenberg_shell' )
			&& wi_ty_native_should_use_gutenberg_shell( $cid )
			&& function_exists( 'wi_ty_native_post_has_content' )
			&& wi_ty_native_post_has_content( $post_id );

		$dedicated_ty = function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( $post_id );
		$native_ty    = function_exists( 'webinarignition_wi_page_use_native_theme_assets' ) && webinarignition_wi_page_use_native_theme_assets();

		$apply_ty_gb_classes = false;
		if ( $dedicated_ty ) {
			// Dedicated thank-you WP page: unchanged — require deep-link or GB shell with content.
			if ( $cid && ( $wi_ty_public || $wi_ty_shell ) ) {
				$apply_ty_gb_classes = true;
			}
		} elseif ( $cid && class_exists( 'WebinarignitionManager' ) ) {
			// Custom thank-you page (no webinarignition_thank_you_page meta): classic themes are not FSE,
			// so $native_ty is false — still mirror TY asset load / body classes for WPBakery + ty-gutenberg.css.
			// in webinarignition_thank_you_page_scripts so ty-gutenberg.css selectors apply.
			$wd = WebinarignitionManager::webinarignition_get_webinar_data( $cid );
			if ( is_object( $wd ) && ! empty( $wd->custom_thankyou_page ) && (int) $wd->custom_thankyou_page === $post_id ) {
				$apply_ty_gb_classes = true;
			}
			if (
				! $apply_ty_gb_classes
				&& function_exists( 'wi_ty_post_is_admin_preview_surface' )
				&& (int) wi_ty_post_is_admin_preview_surface( $post_id ) === (int) $cid
				&& class_exists( 'WebinarignitionManager' )
				&& WebinarignitionManager::webinarignition_url_is_preview_page()
			) {
				$apply_ty_gb_classes = true;
			}
		}
		if ( ! $apply_ty_gb_classes && $wi_ty_public && wi_ty_native_post_has_content( $post_id ) ) {
			$post = get_post( $post_id );
			$raw  = ( $post instanceof WP_Post ) ? (string) $post->post_content : '';
			if ( false !== strpos( $raw, '[webinarignition_ty_' ) ) {
				$apply_ty_gb_classes = true;
			}
		}

		if ( ! $apply_ty_gb_classes ) {
			return $classes;
		}

		$cat = function_exists( 'wi_theme_can_render_gb_content' ) ? wi_theme_can_render_gb_content() : 'classic_no_gb';

		$classes[] = 'wi-ty-native';
		$classes[] = 'wi-ty-gb-page';
		$classes[] = 'page-thankyou_cp';

		// WI landing-style body class + footer-hide CSS only on classic_no_gb + explicit WI registration template.
		if ( 'classic_no_gb' === $cat ) {
			$page_tpl = (string) get_post_meta( $post_id, '_wp_page_template', true );
			if ( '' === $page_tpl && function_exists( 'get_page_template_slug' ) ) {
				$page_tpl = (string) get_page_template_slug( $post_id );
			}
			if ( '' !== $page_tpl && false !== strpos( $page_tpl, 'page-webinar-registration' ) ) {
				$classes[] = 'wi-wb-registration-landing';
			}
		}

		if ( class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_url_is_preview_page() ) {
			$classes[] = 'wi-ty-preview';
			$classes[] = 'thankyou_cp_preview';
		}
		return $classes;
	}
}
add_filter( 'body_class', 'wi_ty_native_body_class', 18 );

if ( ! function_exists( 'wi_ty_native_raw_includes_footer_shortcode' ) ) {
	/**
	 * True if post_content already declares the footer shortcode (classic, GB shortcode block, attributes, HTML-encoded brackets).
	 *
	 * @param string $raw post_content.
	 * @return bool
	 */
	function wi_ty_native_raw_includes_footer_shortcode( $raw ) {
		$raw = (string) $raw;
		if ( '' === $raw ) {
			return false;
		}
		// [webinarignition_footer] or with attributes; also inside <!-- wp:shortcode -->…<!-- /wp:shortcode -->.
		if ( preg_match( '/\[\s*webinarignition_footer(?:\s+[^\]]*)?\]/i', $raw ) ) {
			return true;
		}
		// HTML-encoded shortcode (rare migrations / paste).
		if ( preg_match( '/&#91;\s*webinarignition_footer.*?&#93;/is', $raw ) ) {
			return true;
		}
		// Block JSON / dynamic block references (no literal "[webinarignition_footer]" in post_content).
		if ( false !== stripos( $raw, 'webinarignition_footer' ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_ty_native_fse_registration_template_has_footer_slot' ) ) {
	/**
	 * True when the page uses the shared FSE "page-webinar-registration" template, which prints
	 * [webinarignition_footer] after post content — appending another footer creates duplicates.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	function wi_ty_native_fse_registration_template_has_footer_slot( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 || ! wp_is_block_theme() ) {
			return false;
		}
		$tpl = (string) get_post_meta( $post_id, '_wp_page_template', true );
		if ( '' === $tpl ) {
			return false;
		}
		// Examples: "page-webinar-registration", "twentytwentyfive//page-webinar-registration", "templates/page-webinar-registration.html".
		return false !== stripos( $tpl, 'page-webinar-registration' );
	}
}

if ( ! function_exists( 'wi_ty_native_append_footer_if_missing' ) ) {
	/**
	 * Append WI global footer shortcode when the TY page body lacks it (e.g. old content before default seed).
	 *
	 * @param string $content Post content HTML.
	 * @return string
	 */
	function wi_ty_native_append_footer_if_missing( $content ) {
		if ( is_admin() || ! is_singular( 'page' ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		static $wi_ty_footer_appended = false;
		if ( $wi_ty_footer_appended ) {
			return $content;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id <= 0 || ! function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) || ! wi_is_wi_dedicated_thank_you_wp_page( $post_id ) ) {
			return $content;
		}
		$cid = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
		if ( ! $cid ) {
			$cid = (int) get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true );
		}
		if ( ! $cid || ! function_exists( 'wi_ty_native_should_use_gutenberg_shell' ) || ! function_exists( 'wi_ty_native_post_has_content' ) ) {
			return $content;
		}
		if ( ! wi_ty_native_should_use_gutenberg_shell( $cid ) || ! wi_ty_native_post_has_content( $post_id ) ) {
			return $content;
		}
		// FSE template already outputs [webinarignition_footer] after the post — never append a second copy.
		if ( function_exists( 'wi_ty_native_fse_registration_template_has_footer_slot' ) && wi_ty_native_fse_registration_template_has_footer_slot( $post_id ) ) {
			return $content;
		}
		// Already rendered (e.g. block HTML / reusable) — avoid second minimal footer.
		if ( preg_match( '/class\s*=\s*["\'][^"\']*\bwi-webinarignition-footer\b/', $content ) ) {
			return $content;
		}
		$post_obj = get_post( $post_id );
		$raw      = ( $post_obj instanceof WP_Post ) ? (string) $post_obj->post_content : '';
		if ( wi_ty_native_raw_includes_footer_shortcode( $raw ) ) {
			return $content;
		}
		$wi_ty_footer_appended = true;
		$footer_html = '';
		if ( class_exists( 'WebinarignitionPowerupsShortcodes' ) && method_exists( 'WebinarignitionPowerupsShortcodes', 'webinar_ignition_footer_sc' ) ) {
			$footer_html = WebinarignitionPowerupsShortcodes::webinar_ignition_footer_sc();
		} elseif ( function_exists( 'do_shortcode' ) ) {
			$footer_html = do_shortcode( '[webinarignition_footer]' );
		}
		if ( '' === trim( (string) $footer_html ) ) {
			return $content;
		}
		return $content . '<div class="wi-ty-native-footer-append alignfull">' . $footer_html . '</div>';
	}
}
add_filter( 'the_content', 'wi_ty_native_append_footer_if_missing', 20 );

if ( ! function_exists( 'wi_ty_native_echo_hide_theme_footer_css' ) ) {
	/**
	 * Late-print CSS in head so it wins over theme stylesheets; avoid wp_footer (FSE may render it inside the theme footer).
	 *
	 * @return void
	 */
	function wi_ty_native_echo_hide_theme_footer_css() {
		if ( ! is_singular( 'page' ) ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id <= 0 || ! function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) || ! wi_is_wi_dedicated_thank_you_wp_page( $post_id ) ) {
			return;
		}
		$page_tpl = (string) get_post_meta( $post_id, '_wp_page_template', true );
		if ( '' === $page_tpl && function_exists( 'get_page_template_slug' ) ) {
			$page_tpl = (string) get_page_template_slug( $post_id );
		}
		$has_wi_landing = function_exists( 'webinarignition_is_wi_registration_page_template_meta_value' )
			? webinarignition_is_wi_registration_page_template_meta_value( $page_tpl )
			: ( '' !== $page_tpl && false !== strpos( $page_tpl, 'page-webinar-registration' ) );
		if ( ! $has_wi_landing ) {
			return;
		}
		echo '<style id="wi-ty-native-theme-footer-hide">';
		echo 'body.wi-ty-native .wp-site-blocks > footer.wp-block-template-part,';
		echo 'body.wi-ty-native .wp-site-blocks > footer{display:none!important;visibility:hidden!important;height:0!important;overflow:hidden!important;margin:0!important;padding:0!important;border:0!important}';
		echo 'body.wi-ty-native header#header,body.wi-ty-native header.ct-header,body.wi-ty-native .ct-header,';
		echo 'body.wi-ty-native footer#footer,body.wi-ty-native footer.ct-footer,body.wi-ty-native .ct-footer{display:none!important;visibility:hidden!important;height:0!important;overflow:hidden!important;margin:0!important;padding:0!important;border:0!important}';
		echo '</style>';
	}
}
add_action( 'wp_head', 'wi_ty_native_echo_hide_theme_footer_css', 100000 );

/**
 * Shortcode: TY headline block (same markup as GB shell).
 *
 * @param array $atts Attributes.
 * @return string
 */
function wi_sc_ty_headline( $atts ) {
	$wd = wi_ty_native_resolve_webinar_data( $atts );
	if ( ! $wd ) {
		return '';
	}
	wi_ty_native_ensure_globals( $wd );
	return (string) webinarignition_get_ty_headline( $wd, false );
}

/**
 * Preview-only notice for editors.
 *
 * @param array $atts Attributes.
 * @return string
 */
function wi_sc_ty_preview_notice( $atts ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
	if ( ! class_exists( 'WebinarignitionManager' ) || ! WebinarignitionManager::webinarignition_url_is_preview_page() ) {
		return '';
	}
	ob_start();
	?>
	<div class="wi_ty_preview_notice">
		<p>
			<?php
			esc_html_e(
				'This is just a preview. The Real Thank You Page Depends On User Submited Dates - Do a Fake Optin For Real The Experience',
				'webinar-ignition'
			);
			?>
		</p>
	</div>
	<?php
	return (string) ob_get_clean();
}

/**
 * @param array $atts Attributes.
 * @return string
 */
function wi_sc_ty_ticket_date( $atts ) {
	$wd = wi_ty_native_resolve_webinar_data( $atts );
	if ( ! $wd ) {
		return '';
	}
	wi_ty_native_ensure_globals( $wd );
	return (string) webinarignition_get_ty_ticket_date( $wd, false );
}

/**
 * @param array $atts Attributes.
 * @return string
 */
function wi_sc_ty_ticket_webinar( $atts ) {
	$wd = wi_ty_native_resolve_webinar_data( $atts );
	if ( ! $wd ) {
		return '';
	}
	wi_ty_native_ensure_globals( $wd );
	return (string) webinarignition_get_ty_ticket_webinar( $wd, false );
}

/**
 * @param array $atts Attributes.
 * @return string
 */
function wi_sc_ty_ticket_host( $atts ) {
	$wd = wi_ty_native_resolve_webinar_data( $atts );
	if ( ! $wd ) {
		return '';
	}
	wi_ty_native_ensure_globals( $wd );
	return (string) webinarignition_get_ty_ticket_host( $wd, false );
}

/**
 * @param array $atts Attributes.
 * @return string
 */
function wi_sc_ty_countdown( $atts ) {
	$wd = wi_ty_native_resolve_webinar_data( $atts );
	if ( ! $wd ) {
		return '';
	}
	wi_ty_native_ensure_globals( $wd );
	$cid     = isset( $wd->id ) ? (int) $wd->id : 0;
	$page_id = is_singular() ? (int) get_queried_object_id() : 0;
	$hint    = '';
	if ( $cid > 0 && $page_id > 0 && is_singular() && current_user_can( 'edit_posts' ) && ! is_admin()
		&& class_exists( 'WebinarignitionPowerupsShortcodes' )
		&& is_callable( array( 'WebinarignitionPowerupsShortcodes', 'wi_render_sc_admin_link_hint' ) ) ) {
		global $wi_sc_admin_hint_shown;
		if ( ! is_array( $wi_sc_admin_hint_shown ) ) {
			$wi_sc_admin_hint_shown = array();
		}
		if ( empty( $wi_sc_admin_hint_shown[ $cid ] ) ) {
			$hint = WebinarignitionPowerupsShortcodes::wi_render_sc_admin_link_hint( $cid, 'thankyou', $page_id );
			if ( $hint ) {
				$wi_sc_admin_hint_shown[ $cid ] = true;
			}
		}
	}
	ob_start();
	webinarignition_get_ty_countdown( $wd, true );
	return $hint . (string) ob_get_clean();
}

/**
 * @param array $atts Attributes.
 * @return string
 */
function wi_sc_ty_webinar_url( $atts ) {
	$wd = wi_ty_native_resolve_webinar_data( $atts );
	if ( ! $wd ) {
		return '';
	}
	wi_ty_native_ensure_globals( $wd );
	return (string) webinarignition_get_ty_webinar_url( $wd, false );
}

/**
 * Textfree function-only variants (P: TY inline SC, same pattern as reg_date_inline / reg_optin_form_compact).
 * No label/icon markup — just the dynamic value, so an admin can place editable text next to it in the editor.
 */

/**
 * Join link, plain URL only (no label, no bookmark hint).
 *
 * @param array $atts Attributes.
 * @return string
 */
function wi_sc_ty_webinar_url_inline( $atts ) {
	$wd = wi_ty_native_resolve_webinar_data( $atts );
	if ( ! $wd ) {
		return '';
	}
	wi_ty_native_ensure_globals( $wd );
	return (string) webinarignition_get_ty_webinar_url_inline( $wd, false );
}

/**
 * Session/webinar title only (no icon, no "Session:" label).
 *
 * @param array $atts Attributes.
 * @return string
 */
function wi_sc_ty_ticket_webinar_inline( $atts ) {
	$wd = wi_ty_native_resolve_webinar_data( $atts );
	if ( ! $wd ) {
		return '';
	}
	wi_ty_native_ensure_globals( $wd );
	return (string) webinarignition_get_ty_ticket_webinar_inline( $wd, false );
}

/**
 * Host name only (no icon, no "Host:" label).
 *
 * @param array $atts Attributes.
 * @return string
 */
function wi_sc_ty_ticket_host_inline( $atts ) {
	$wd = wi_ty_native_resolve_webinar_data( $atts );
	if ( ! $wd ) {
		return '';
	}
	wi_ty_native_ensure_globals( $wd );
	return (string) webinarignition_get_ty_ticket_host_inline( $wd, false );
}

/**
 * Event date + time only (no icon, no date-box markup).
 *
 * @param array $atts Attributes.
 * @return string
 */
function wi_sc_ty_date_time_inline( $atts ) {
	$wd = wi_ty_native_resolve_webinar_data( $atts );
	if ( ! $wd ) {
		return '';
	}
	wi_ty_native_ensure_globals( $wd );
	return (string) webinarignition_get_date_time_inline( $wd, false );
}

/**
 * Event date only.
 *
 * @param array $atts Attributes.
 * @return string
 */
function wi_sc_ty_date_inline( $atts ) {
	$wd = wi_ty_native_resolve_webinar_data( $atts );
	if ( ! $wd ) {
		return '';
	}
	wi_ty_native_ensure_globals( $wd );
	return (string) webinarignition_get_date_inline( $wd, false );
}

/**
 * Event time only.
 *
 * @param array $atts Attributes.
 * @return string
 */
function wi_sc_ty_time_inline( $atts ) {
	$wd = wi_ty_native_resolve_webinar_data( $atts );
	if ( ! $wd ) {
		return '';
	}
	wi_ty_native_ensure_globals( $wd );
	return (string) webinarignition_get_time_inline( $wd, false );
}

/**
 * Event timezone only.
 *
 * @param array $atts Attributes.
 * @return string
 */
function wi_sc_ty_timezone_inline( $atts ) {
	$wd = wi_ty_native_resolve_webinar_data( $atts );
	if ( ! $wd ) {
		return '';
	}
	wi_ty_native_ensure_globals( $wd );
	return (string) webinarignition_get_timezone_inline( $wd, false );
}

/**
 * Countdown + join button, without the surrounding ticket-section wrapper of [webinarignition_ty_countdown].
 *
 * @param array $atts Attributes.
 * @return string
 */
function wi_sc_ty_countdown_compact( $atts ) {
	$wd = wi_ty_native_resolve_webinar_data( $atts );
	if ( ! $wd ) {
		return '';
	}
	wi_ty_native_ensure_globals( $wd );
	ob_start();
	webinarignition_get_ty_countdown_compact( $wd, true );
	return (string) ob_get_clean();
}

/**
 * Single "Add to Google Calendar" button (no headline, no Outlook/ICS button).
 *
 * @param array $atts Attributes.
 * @return string
 */
function wi_sc_ty_calendar_google_inline( $atts ) {
	$wd = wi_ty_native_resolve_webinar_data( $atts );
	if ( ! $wd ) {
		return '';
	}
	wi_ty_native_ensure_globals( $wd );
	return (string) webinarignition_get_ty_calendar_reminder_google( $wd, false );
}

/**
 * Single "Add to Outlook / iCal" button (no headline, no Google button).
 *
 * @param array $atts Attributes.
 * @return string
 */
function wi_sc_ty_calendar_outlook_inline( $atts ) {
	$wd = wi_ty_native_resolve_webinar_data( $atts );
	if ( ! $wd ) {
		return '';
	}
	wi_ty_native_ensure_globals( $wd );
	return (string) webinarignition_get_ty_calendar_reminder_outlook( $wd, false );
}

/**
 * Share/gift block, without the "Optional: share and unlock a bonus" headline wrapper.
 * Share intro/reveal copy stays baked in (host-configured, not a fixed page text) — see task report.
 *
 * @param array $atts Attributes.
 * @return string
 */
function wi_sc_ty_share_gift_compact( $atts ) {
	$wd = wi_ty_native_resolve_webinar_data( $atts );
	if ( ! $wd ) {
		return '';
	}
	wi_ty_native_ensure_globals( $wd );
	return (string) webinarignition_get_ty_share_gift_compact( $wd, false );
}

/**
 * SMS reminder form, without the "Get a text reminder" headline wrapper.
 *
 * @param array $atts Attributes.
 * @return string
 */
function wi_sc_ty_sms_reminder_compact( $atts ) {
	$wd = wi_ty_native_resolve_webinar_data( $atts );
	if ( ! $wd ) {
		return '';
	}
	wi_ty_native_ensure_globals( $wd );
	ob_start();
	webinarignition_get_ty_sms_reminder_compact( $wd, true );
	return (string) ob_get_clean();
}

/**
 * @param array $atts Attributes.
 * @return string
 */
function wi_sc_ty_message_area( $atts ) {
	$wd = wi_ty_native_resolve_webinar_data( $atts );
	if ( ! $wd ) {
		return '';
	}
	wi_ty_native_ensure_globals( $wd );
	return (string) webinarignition_get_ty_message_area( $wd, false );
}

/**
 * @param array $atts Attributes.
 * @return string
 */
function wi_sc_ty_reminders( $atts ) {
	$wd = wi_ty_native_resolve_webinar_data( $atts );
	if ( ! $wd ) {
		return '';
	}
	wi_ty_native_ensure_globals( $wd );
	ob_start();
	webinarignition_get_ty_reminders_block( $wd, true );
	return (string) ob_get_clean();
}

/**
 * @param array $atts Attributes.
 * @return string
 */
function wi_sc_ty_share_gift( $atts ) {
	$wd = wi_ty_native_resolve_webinar_data( $atts );
	if ( ! $wd ) {
		return '';
	}
	wi_ty_native_ensure_globals( $wd );
	return (string) webinarignition_get_ty_share_gift( $wd, false );
}

/**
 * @param array $atts Attributes.
 * @return string
 */
function wi_sc_ty_banner( $atts ) {
	$wd = wi_ty_native_resolve_webinar_data( $atts );
	if ( ! $wd ) {
		return '';
	}
	wi_ty_native_ensure_globals( $wd );
	return (string) webinarignition_get_ty_banner( $wd, false );
}

/**
 * Full TY layout (inner shell only — theme supplies header/footer).
 *
 * @param array $atts Attributes.
 * @return string
 */
function wi_sc_ty_all( $atts ) {
	$wd = wi_ty_native_resolve_webinar_data( $atts );
	if ( ! $wd ) {
		return '';
	}
	wi_ty_native_ensure_globals( $wd );
	$right_mod = function_exists( 'webinarignition_wi_ty_gb_right_col_modifier_class' )
		? webinarignition_wi_ty_gb_right_col_modifier_class( $wd )
		: '';
	ob_start();
	webinarignition_get_ty_banner( $wd, true );
	?>
<div class="wi-ty-gb wi-ty-gb__shell">
	<header class="wi-ty-gb__headline-area tyheadlineArea">
		<div class="wi-ty-gb__inner wiContainer container">
			<div class="wi-ty-gb__headline-row">
				<div class="wi-ty-gb__icon" aria-hidden="true">
					<?php require WEBINARIGNITION_PATH . 'inc/lp/partials/thank_you_page/ty-check-mark-icon.php'; ?>
				</div>
				<div class="wi-ty-gb__headline-copy tyHeadlineCopy">
					<div class="optinHeadline1 wiOptinHeadline1">
						<?php
						webinarignition_display(
							$wd->ty_ticket_headline,
							__( 'Congratulations! You are signed up!', 'webinar-ignition' )
						);
						?>
					</div>
					<div class="optinHeadline2 wiOptinHeadline2">
						<?php
						webinarignition_display(
							$wd->ty_ticket_subheadline,
							__( 'Below is all the information you need for the webinar...', 'webinar-ignition' )
						);
						?>
					</div>
				</div>
			</div>
		</div>
	</header>
	<div class="wi-ty-gb__main">
		<div class="wi-ty-gb__inner wiContainer container">
			<div class="wi-ty-gb__card">
				<div class="wi-ty-gb__grid">
					<div class="wi-ty-gb__col wi-ty-gb__col--left">
						<div class="wi-ty-gb__stack ticketWrapper">
							<?php webinarignition_get_ty_ticket_webinar( $wd, true ); ?>
							<?php webinarignition_get_ty_ticket_date( $wd, true ); ?>
							<div class="ticketInfo wi-ty-gb__ticket-info">
								<div class="ticketInfoNew wi-ty-gb__ticket-info-new">
									<?php webinarignition_get_ty_ticket_host( $wd, true ); ?>
									<?php
									webinarignition_get_ty_countdown( $wd, true );
									add_filter( 'show_admin_bar', '__return_false' );
									?>
								</div>
								<?php webinarignition_get_ty_webinar_url( $wd, true ); ?>
							</div>
						</div>
					</div>
					<div class="wi-ty-gb__col wi-ty-gb__col--right<?php echo $right_mod ? ' ' . esc_attr( $right_mod ) : ''; ?>">
						<?php webinarignition_get_ty_message_area( $wd, true ); ?>
						<?php echo do_shortcode( '[webinarignition_ty_preview_notice]' ); ?>
						<?php webinarignition_get_ty_reminders_block( $wd, true ); ?>
					</div>
				</div>
				<div class="wi-ty-gb__full">
					<?php webinarignition_get_ty_share_gift( $wd, true ); ?>
				</div>
			</div>
		</div>
	</div>
</div>
	<?php
	return (string) ob_get_clean();
}

/**
 * Register public TY shortcodes (native page rendering).
 *
 * @return void
 */
function wi_ty_native_register_shortcodes() {
	add_shortcode( 'webinarignition_ty_headline', 'wi_sc_ty_headline' );
	add_shortcode( 'webinarignition_ty_preview_notice', 'wi_sc_ty_preview_notice' );
	add_shortcode( 'webinarignition_ty_ticket_date', 'wi_sc_ty_ticket_date' );
	add_shortcode( 'webinarignition_ty_ticket_webinar', 'wi_sc_ty_ticket_webinar' );
	add_shortcode( 'webinarignition_ty_ticket_host', 'wi_sc_ty_ticket_host' );
	add_shortcode( 'webinarignition_ty_countdown', 'wi_sc_ty_countdown' );
	add_shortcode( 'webinarignition_ty_webinar_url', 'wi_sc_ty_webinar_url' );
	add_shortcode( 'webinarignition_ty_message_area', 'wi_sc_ty_message_area' );
	add_shortcode( 'webinarignition_ty_reminders', 'wi_sc_ty_reminders' );
	add_shortcode( 'webinarignition_ty_share_gift', 'wi_sc_ty_share_gift' );
	add_shortcode( 'webinarignition_ty_banner', 'wi_sc_ty_banner' );
	add_shortcode( 'webinarignition_ty_all', 'wi_sc_ty_all' );

	// Textfree inline/compact variants — same pattern as reg_optin_form_compact / reg_date_inline.
	add_shortcode( 'webinarignition_ty_webinar_url_inline', 'wi_sc_ty_webinar_url_inline' );
	add_shortcode( 'webinarignition_ty_ticket_webinar_inline', 'wi_sc_ty_ticket_webinar_inline' );
	add_shortcode( 'webinarignition_ty_ticket_host_inline', 'wi_sc_ty_ticket_host_inline' );
	add_shortcode( 'webinarignition_ty_date_time_inline', 'wi_sc_ty_date_time_inline' );
	add_shortcode( 'webinarignition_ty_date_inline', 'wi_sc_ty_date_inline' );
	add_shortcode( 'webinarignition_ty_time_inline', 'wi_sc_ty_time_inline' );
	add_shortcode( 'webinarignition_ty_timezone_inline', 'wi_sc_ty_timezone_inline' );
	add_shortcode( 'webinarignition_ty_countdown_compact', 'wi_sc_ty_countdown_compact' );
	add_shortcode( 'webinarignition_ty_calendar_google_inline', 'wi_sc_ty_calendar_google_inline' );
	add_shortcode( 'webinarignition_ty_calendar_outlook_inline', 'wi_sc_ty_calendar_outlook_inline' );
	add_shortcode( 'webinarignition_ty_share_gift_compact', 'wi_sc_ty_share_gift_compact' );
	add_shortcode( 'webinarignition_ty_sms_reminder_compact', 'wi_sc_ty_sms_reminder_compact' );
}
add_action( 'init', 'wi_ty_native_register_shortcodes', 6 );
