<?php
/**
 * WebinarIgnition Template Manager
 * 
 * Handles creation and management of custom page templates for registration pages
 * 
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * True when the theme saved in options (storefront) is a WordPress block theme.
 *
 * @return bool
 */
if ( ! function_exists( 'webinarignition_storefront_theme_is_block_theme' ) ) {
	function webinarignition_storefront_theme_is_block_theme() {
		$slug = get_option( 'stylesheet' );
		if ( ! is_string( $slug ) || '' === $slug ) {
			return false;
		}
		$theme = wp_get_theme( $slug );
		if ( ! $theme->exists() ) {
			return false;
		}

		return (bool) $theme->is_block_theme();
	}
}

/**
 * True when WI registration / thank-you funnel pages should render in the active storefront theme
 * (native block templates, Customizer, theme.json) — no TT25 swap and no WI standalone PHP shell.
 * Blocksy in classic mode is not is_block_theme() but is Gutenberg-first; Hello/Elementor stays on TT25 shell.
 *
 * @return bool
 */
if ( ! function_exists( 'webinarignition_storefront_renders_wi_funnel_in_native_theme' ) ) {
	function webinarignition_storefront_renders_wi_funnel_in_native_theme() {
		if ( webinarignition_storefront_theme_is_block_theme() ) {
			return true;
		}
		$stylesheet = get_option( 'stylesheet' );
		$template   = get_option( 'template' );
		$stylesheet = is_string( $stylesheet ) ? strtolower( sanitize_key( $stylesheet ) ) : '';
		$template   = is_string( $template ) ? strtolower( sanitize_key( $template ) ) : '';
		foreach ( array( $stylesheet, $template ) as $s ) {
			if ( '' === $s ) {
				continue;
			}
			if ( 0 === strpos( $s, 'blocksy' ) ) {
				return true;
			}
		}
		$extra = apply_filters( 'webinarignition_native_wi_funnel_theme_slugs', array() );
		foreach ( (array) $extra as $ex ) {
			$e = strtolower( sanitize_key( (string) $ex ) );
			if ( '' !== $e && ( $e === $stylesheet || $e === $template ) ) {
				return true;
			}
		}

		return false;
	}
}

/**
 * Default block markup for page-webinar-registration (file + DB wp_template).
 *
 * When the page body uses a two-column “video | form” row (often `.wi-register-page-wrapper`),
 * Site Editor: use the **same** horizontal padding on **both** columns (e.g. preset `spacing--40`) so the
 * green card gutter left of the video matches the gutter right of the form. Plugin CSS (#A095) enforces
 * the same inset when the row has `#signup` + video or `.wi-register-page-wrapper` + `.wi-sc-hosted` columns.
 *
 * @return string
 */
function webinarignition_get_block_page_webinar_registration_markup() {
	return '<!-- wp:group {"tagName":"main","style":{"spacing":{"margin":{"top":"0"},"padding":{"right":"var:preset|spacing|30","left":"var:preset|spacing|30"}}},"layout":{"type":"constrained"}} -->
<main class="wp-block-group" style="margin-top:0;padding-right:var(--wp--preset--spacing--30);padding-left:var(--wp--preset--spacing--30)"><!-- wp:post-content {"align":"full","style":{"spacing":{"blockGap":"0","padding":{"top":"0","bottom":"var:preset|spacing|30"}}},"layout":{"type":"constrained"}} /-->
<!-- wp:group {"style":{"spacing":{"padding":{"top":"0","bottom":"var:preset|spacing|30"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group" style="padding-top:0;padding-bottom:var(--wp--preset--spacing--30)"><!-- wp:shortcode -->
[webinarignition_footer]
<!-- /wp:shortcode --></div>
<!-- /wp:group --></main>
<!-- /wp:group -->';
}

/**
 * Default block markup for a dedicated thank-you page (native theme + TY shortcodes).
 *
 * @return string
 */
function webinarignition_get_ty_default_page_markup() {
	/*
	 * Footer lives in the shared FSE template (page-webinar-registration) after post content.
	 * Including [webinarignition_footer] here duplicated the global footer on native TY pages.
	 */
	return '<!-- wp:group {"tagName":"main","style":{"spacing":{"margin":{"top":"0"},"padding":{"right":"var:preset|spacing|30","left":"var:preset|spacing|30"}}},"layout":{"type":"constrained"}} -->
<main class="wp-block-group" style="margin-top:0;padding-right:var(--wp--preset--spacing--30);padding-left:var(--wp--preset--spacing--30)"><!-- wp:shortcode -->
[webinarignition_ty_all]
<!-- /wp:shortcode --></main>
<!-- /wp:group -->';
}

if ( ! function_exists( 'wi_ty_ensure_default_gutenberg_thankyou_content' ) ) {
	/**
	 * Seed default block markup on a new empty thank-you page (GB thank-you shell, not legacy HC-only).
	 * Safe to call from admin AJAX (wi-router is loaded before this file).
	 *
	 * @param int $page_id     WordPress page id.
	 * @param int $campaign_id WebinarIgnition campaign id.
	 * @return void
	 */
	function wi_ty_ensure_default_gutenberg_thankyou_content( $page_id, $campaign_id ) {
		$page_id     = (int) $page_id;
		$campaign_id = (int) $campaign_id;
		if ( $page_id <= 0 || $campaign_id <= 0 ) {
			return;
		}
		if ( ! function_exists( 'wi_get_thankyou_shell_page_mode' ) ) {
			return;
		}
		$shell_mode = wi_get_thankyou_shell_page_mode( $campaign_id );
		$use_gb_ty  = ( 'gutenberg' === $shell_mode )
			|| ( function_exists( 'wi_is_gb_sc_mode' ) && wi_is_gb_sc_mode( $shell_mode ) );
		if ( ! $use_gb_ty ) {
			return;
		}
		$post = get_post( $page_id );
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		$raw = (string) $post->post_content;
		if ( false !== strpos( $raw, '[webinarignition_ty_' ) ) {
			return;
		}
		if ( function_exists( 'has_blocks' ) && has_blocks( $raw ) ) {
			return;
		}
		if ( '' !== trim( wp_strip_all_tags( $raw ) ) ) {
			return;
		}
		wp_update_post(
			array(
				'ID'           => $page_id,
				'post_content' => webinarignition_get_ty_default_page_markup(),
			)
		);
	}
}
if ( ! function_exists( 'wi_live_over_get_grid_settings_admin_url' ) ) {
	/**
	 * Admin URL for Grid settings (premium plus: wig-shortcode; otherwise upsell page).
	 * Same license/menu rules as inc/block-editor-theme-override.php wi_grid FAB gear link.
	 *
	 * @return string
	 */
	function wi_live_over_get_grid_settings_admin_url() {
		$has_grid = false;
		if ( function_exists( 'webinarignition_fs' ) && webinarignition_fs()->is__premium_only() ) {
			if ( webinarignition_fs()->is_trial() ) {
				$has_grid = true;
			} elseif ( webinarignition_fs()->can_use_premium_code() ) {
				if ( ! class_exists( 'WebinarignitionLicense' ) ) {
					include_once WEBINARIGNITION_PATH . 'inc/class.WebinarignitionLicense.php';
				}
				$status   = WebinarignitionLicense::webinarignition_get_license_level();
				$has_grid = $status && 'ultimate_powerup' !== $status->name;
			}
		}
		return admin_url( $has_grid ? 'admin.php?page=wig-shortcode' : 'admin.php?page=webinarignition_grid' );
	}
}


if ( ! function_exists( 'wi_live_over_get_published_webinar_ids_for_admin_grid' ) ) {
	/**
	 * Comma-separated published campaign IDs for admin-only sample grid on closed pages.
	 *
	 * @param int $limit Max IDs.
	 * @return string e.g. "7,8" or empty.
	 */
	function wi_live_over_get_published_webinar_ids_for_admin_grid( $limit = 3 ) {
		global $wpdb;
		$limit = max( 1, min( 3, (int) $limit ) );
		if ( ! class_exists( 'WebinarignitionManager' ) ) {
			return '';
		}
		$table = $wpdb->prefix . 'webinarignition';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$candidates = $wpdb->get_col( "SELECT ID FROM {$table} ORDER BY ID DESC" );
		if ( empty( $candidates ) || ! is_array( $candidates ) ) {
			return '';
		}
		$published = array();
		foreach ( $candidates as $campaign_id ) {
			if ( count( $published ) >= $limit ) {
				break;
			}
			$campaign_id = (int) $campaign_id;
			if ( $campaign_id <= 0 ) {
				continue;
			}
			$wd = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
			if ( is_object( $wd ) && isset( $wd->webinar_status ) && 'published' === (string) $wd->webinar_status ) {
				$published[] = $campaign_id;
			}
		}
		return implode( ',', $published );
	}
}

if ( ! function_exists( 'wi_live_over_get_default_page_markup' ) ) {
	/**
	 * Default Gutenberg blocks for the live "webinar over" page (English source — Loco / webinar_lang at seed).
	 *
	 * @return string Block markup for post_content.
	 */
	function wi_live_over_get_default_page_markup() {
		$heading     = esc_html__( 'Webinar is over', 'webinar-ignition' );
		$ideas_title = esc_html__( 'Ideas for this page:', 'webinar-ignition' );
		$idea_reg    = esc_html__(
			'Show next registration form with video. So with one click they can register.',
			'webinar-ignition'
		);
		$idea_grid   = esc_html__( 'Show webinars in Grid view', 'webinar-ignition' );
		$grid_ids    = function_exists( 'wi_live_over_get_published_webinar_ids_for_admin_grid' )
			? wi_live_over_get_published_webinar_ids_for_admin_grid( 3 )
			: '';
		$grid_block  = '';
		if ( '' !== $grid_ids ) {
			$grid_block = '<!-- wp:shortcode -->
[wi_grid ids="' . esc_attr( $grid_ids ) . '" breakout="1" admin_only="1"]
<!-- /wp:shortcode -->';
		}

		return '<!-- wp:group {"className":"wi-live-over-shell","style":{"spacing":{"padding":{"top":"var:preset|spacing|40","bottom":"var:preset|spacing|40","left":"var:preset|spacing|30","right":"var:preset|spacing|30"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group wi-live-over-shell"><!-- wp:heading {"textAlign":"center","level":1} -->
<h1 class="wp-block-heading has-text-align-center">' . $heading . '</h1>
<!-- /wp:heading -->

<!-- wp:group {"className":"wi-live-over-body","layout":{"type":"constrained"}} -->
<div class="wp-block-group wi-live-over-body"></div>
<!-- /wp:group -->

<!-- wp:group {"align":"wide","className":"wi-live-over-admin-only","layout":{"type":"default"}} -->
<div class="wp-block-group alignwide wi-live-over-admin-only"><!-- wp:paragraph -->
<p><strong>' . esc_html__( 'Admin only:', 'webinar-ignition' ) . '</strong></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p>' . $ideas_title . '</p>
<!-- /wp:paragraph -->

<!-- wp:list {"ordered":false} -->
<ul class="wp-block-list"><li>' . $idea_reg . '</li><li>' . $idea_grid . '</li></ul>
<!-- /wp:list -->
' . $grid_block . '</div>
<!-- /wp:group --></div>
<!-- /wp:group -->';
	}
}

if ( ! function_exists( 'wi_live_over_get_closed_page_template_name' ) ) {
	/**
	 * FSE template for native closed pages (same shell as registration / thank-you).
	 *
	 * @return string
	 */
	function wi_live_over_get_closed_page_template_name() {
		return function_exists( 'webinarignition_get_registration_template_name' )
			? webinarignition_get_registration_template_name()
			: 'twentytwentyfive//page-webinar-registration';
	}
}

if ( ! function_exists( 'wi_live_over_closed_page_needs_default_content' ) ) {
	/**
	 * @param int $page_id Page id.
	 * @return bool
	 */
	function wi_live_over_closed_page_needs_default_content( $page_id ) {
		$page_id = (int) $page_id;
		if ( $page_id <= 0 ) {
			return false;
		}
		$post = get_post( $page_id );
		if ( ! $post instanceof WP_Post ) {
			return false;
		}
		$raw = (string) $post->post_content;
		if ( function_exists( 'has_blocks' ) && has_blocks( $raw ) ) {
			return false;
		}
		return '' === trim( wp_strip_all_tags( $raw ) );
	}
}

if ( ! function_exists( 'wi_live_over_page_has_legacy_admin_hint' ) ) {
	/**
	 * True when the page still has the first default admin-hint copy (v1 seed).
	 *
	 * @param int $page_id Page id.
	 * @return bool
	 */
	function wi_live_over_page_has_legacy_admin_hint( $page_id ) {
		$post = get_post( (int) $page_id );
		if ( ! $post instanceof WP_Post ) {
			return false;
		}
		return false !== strpos( (string) $post->post_content, 'Admin only (hidden from participants)' );
	}
}






if ( ! function_exists( 'wi_live_over_admin_grid_needs_wide_layout' ) ) {
	/**
	 * @param int $page_id Page id.
	 * @return bool
	 */
	function wi_live_over_admin_grid_needs_wide_layout( $page_id ) {
		$raw = (string) get_post_field( 'post_content', (int) $page_id );
		return false !== strpos( $raw, 'admin_only' ) && false !== strpos( $raw, 'breakout="0"' );
	}
}

if ( ! function_exists( 'wi_live_over_admin_grid_has_too_many_ids' ) ) {
	/**
	 * @param int $page_id Page id.
	 * @return bool
	 */
	function wi_live_over_admin_grid_has_too_many_ids( $page_id ) {
		$raw = (string) get_post_field( 'post_content', (int) $page_id );
		if ( ! preg_match( '/\[\s*wi_grid[^\]]*\bids\s*=\s*["\']([^"\']+)/i', $raw, $m ) ) {
			return false;
		}
		$ids = array_filter( array_map( 'trim', explode( ',', $m[1] ) ) );
		return count( $ids ) > 3;
	}
}

if ( ! function_exists( 'wi_live_over_page_needs_v6_admin_layout' ) ) {
	/**
	 * True when closed page still has placeholder grid, old copy order, or no admin-only grid.
	 *
	 * @param int $page_id Page id.
	 * @return bool
	 */
	function wi_live_over_page_needs_v6_admin_layout( $page_id ) {
		$post = get_post( (int) $page_id );
		if ( ! $post instanceof WP_Post ) {
			return false;
		}
		$raw = (string) $post->post_content;
		if ( preg_match( '/\[\s*wi_grid[^\]]*\bplaceholder\s*=\s*["\']?(?:1|true|yes)["\']?/i', $raw ) ) {
			return true;
		}
		if ( false !== strpos( $raw, 'show webinars in' ) ) {
			return true;
		}
		if ( false === strpos( $raw, 'wi-live-over-admin-only' ) ) {
			return true;
		}
		if ( ! preg_match( '/\[\s*wi_grid[^\]]*\badmin_only\s*=\s*["\']?(?:1|true|yes)["\']?/i', $raw ) ) {
			return true;
		}
		if ( false !== preg_match( '/<li>[^<]*Show next registration form[^<]*<\/li>\s*<li>[^<]*(?:show|Show) webinars in/i', $raw ) ) {
			return false;
		}
		if ( false !== preg_match( '/<li>[^<]*(?:show|Show) webinars in[^<]*<\/li>\s*<li>[^<]*Show next registration form/i', $raw ) ) {
			return true;
		}
		return false;
	}
}


if ( ! function_exists( 'wi_live_over_page_needs_v7_wide_align' ) ) {
	/**
	 * True when admin-only block is still narrow (no theme wide / alignwide).
	 *
	 * @param int $page_id Page id.
	 * @return bool
	 */
	function wi_live_over_page_needs_v7_wide_align( $page_id ) {
		$raw = (string) get_post_field( 'post_content', (int) $page_id );
		if ( false === strpos( $raw, 'wi-live-over-admin-only' ) ) {
			return false;
		}
		if ( false !== strpos( $raw, 'alignwide wi-live-over-admin-only' ) ) {
			return false;
		}
		if ( preg_match( '/"className"\s*:\s*"wi-live-over-admin-only"[^}]*"align"\s*:\s*"wide"/', $raw ) ) {
			return false;
		}
		if ( preg_match( '/"align"\s*:\s*"wide"[^}]*"className"\s*:\s*"wi-live-over-admin-only"/', $raw ) ) {
			return false;
		}
		return true;
	}
}

if ( ! function_exists( 'wi_live_over_page_needs_grid_link_refresh' ) ) {
	/**
	 * True when factory list still has placeholder copy or no Grid settings admin link.
	 *
	 * @param int $page_id Page id.
	 * @return bool
	 */
	function wi_live_over_page_needs_grid_link_refresh( $page_id ) {
		$post = get_post( (int) $page_id );
		if ( ! $post instanceof WP_Post ) {
			return false;
		}
		$raw = (string) $post->post_content;
		if ( false !== strpos( $raw, 'blank link to menu item' ) ) {
			return true;
		}
		if ( false === strpos( $raw, 'wi-live-over-admin-only' ) ) {
			return false;
		}
		$has_grid_href = ( false !== strpos( $raw, 'page=wig-shortcode' ) || false !== strpos( $raw, 'page=webinarignition_grid' ) );
		if ( ! $has_grid_href ) {
			return true;
		}
		if ( false !== strpos( $raw, '>Grid view</a>' ) && false === strpos( $raw, 'target="_blank"' ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_live_over_page_has_footer_shortcode_in_content' ) ) {
	/**
	 * True when post_content still embeds [webinarignition_footer] (duplicate of template footer).
	 *
	 * @param int $page_id Page id.
	 * @return bool
	 */
	function wi_live_over_page_has_footer_shortcode_in_content( $page_id ) {
		$post = get_post( (int) $page_id );
		if ( ! $post instanceof WP_Post ) {
			return false;
		}
		return false !== strpos( (string) $post->post_content, '[webinarignition_footer]' );
	}
}


if ( ! function_exists( 'wi_live_over_strip_footer_from_post_content' ) ) {
	/**
	 * Remove in-page [webinarignition_footer] — canonical footer is in page-webinar-registration template only.
	 *
	 * @param string $content post_content.
	 * @return string
	 */
	function wi_live_over_strip_footer_from_post_content( $content ) {
		$content = (string) $content;
		if ( '' === $content || false === strpos( $content, 'webinarignition_footer' ) ) {
			return $content;
		}
		$content = preg_replace( '/<!--\s*wp:shortcode\s*[^>]*-->\s*\[\s*webinarignition_footer[^\]]*\]\s*<!--\s*\/wp:shortcode\s*-->/is', '', $content );
		$content = preg_replace( '/\[\s*webinarignition_footer[^\]]*\]/i', '', $content );
		return trim( $content );
	}
}

if ( ! function_exists( 'wi_live_over_seed_closed_page_defaults_once' ) ) {
	/**
	 * Seed translatable default content + page template once; never overwrite admin edits.
	 *
	 * @param int    $page_id      Page id.
	 * @param int    $campaign_id  Campaign id.
	 * @param object $webinar_data Webinar object.
	 * @return void
	 */
	function wi_live_over_seed_closed_page_defaults_once( $page_id, $campaign_id, $webinar_data ) {
		$page_id     = (int) $page_id;
		$campaign_id = (int) $campaign_id;
		if ( $page_id <= 0 || $campaign_id <= 0 || ! is_object( $webinar_data ) ) {
			return;
		}
		$defaults_ver = (int) get_post_meta( $page_id, 'webinarignition_live_over_defaults_version', true );
		$legacy_hint  = function_exists( 'wi_live_over_page_has_legacy_admin_hint' ) && wi_live_over_page_has_legacy_admin_hint( $page_id );
		$footer_in_page = function_exists( 'wi_live_over_page_has_footer_shortcode_in_content' ) && wi_live_over_page_has_footer_shortcode_in_content( $page_id );
		$grid_refresh   = function_exists( 'wi_live_over_page_needs_grid_link_refresh' ) && wi_live_over_page_needs_grid_link_refresh( $page_id );
		$layout_refresh = ( function_exists( 'wi_live_over_page_needs_v6_admin_layout' ) && wi_live_over_page_needs_v6_admin_layout( $page_id ) )
			|| ( function_exists( 'wi_live_over_admin_grid_has_too_many_ids' ) && wi_live_over_admin_grid_has_too_many_ids( $page_id ) )
			|| ( function_exists( 'wi_live_over_admin_grid_needs_wide_layout' ) && wi_live_over_admin_grid_needs_wide_layout( $page_id ) )
			|| ( function_exists( 'wi_live_over_page_needs_v7_wide_align' ) && wi_live_over_page_needs_v7_wide_align( $page_id ) );
		if ( 'yes' === (string) get_post_meta( $page_id, 'webinarignition_live_over_defaults_seeded', true ) && $defaults_ver >= 7 && ! $legacy_hint && ! $footer_in_page && ! $grid_refresh && ! $layout_refresh ) {
			return;
		}
		if ( class_exists( 'WebinarignitionManager' ) && method_exists( 'WebinarignitionManager', 'webinarignition_set_locale' ) ) {
			WebinarignitionManager::webinarignition_set_locale( $webinar_data );
		}
		$update = array( 'ID' => $page_id );
		if ( wi_live_over_closed_page_needs_default_content( $page_id ) || $legacy_hint || $defaults_ver < 7 || $grid_refresh || $layout_refresh ) {
			$update['post_content'] = wi_live_over_get_default_page_markup();
		} elseif ( $footer_in_page && function_exists( 'wi_live_over_strip_footer_from_post_content' ) ) {
			$update['post_content'] = wi_live_over_strip_footer_from_post_content( (string) get_post_field( 'post_content', $page_id ) );
		}
		if ( count( $update ) > 1 ) {
			wp_update_post( $update );
		}
		$tpl = (string) get_post_meta( $page_id, '_wp_page_template', true );
		if ( '' === $tpl || 'default' === $tpl ) {
			update_post_meta( $page_id, '_wp_page_template', wi_live_over_get_closed_page_template_name() );
		}
		if ( class_exists( 'WebinarIgnition_Theme_Manager' ) && is_callable( array( 'WebinarIgnition_Theme_Manager', 'ensure_template_in_db' ) ) ) {
			WebinarIgnition_Theme_Manager::ensure_template_in_db();
		}
		update_post_meta( $page_id, 'webinarignition_live_over_defaults_seeded', 'yes' );
		update_post_meta( $page_id, 'webinarignition_live_over_defaults_version', '7' );
	}
}


if ( ! function_exists( 'wi_live_over_persist_closed_page_id' ) ) {
	/**
	 * @param int $campaign_id Campaign id.
	 * @param int $page_id     Closed page id.
	 * @return void
	 */
	function wi_live_over_persist_closed_page_id( $campaign_id, $page_id ) {
		$campaign_id = absint( $campaign_id );
		$page_id     = absint( $page_id );
		if ( $campaign_id < 1 || $page_id < 1 ) {
			return;
		}
		$opt = get_option( 'webinarignition_campaign_' . $campaign_id );
		if ( ! is_object( $opt ) ) {
			return;
		}
		if ( ! empty( $opt->custom_closed_page ) && (int) $opt->custom_closed_page === $page_id ) {
			return;
		}
		$opt->custom_closed_page = (string) $page_id;
		update_option( 'webinarignition_campaign_' . $campaign_id, $opt );
	}
}

if ( ! function_exists( 'wi_live_over_ensure_default_gutenberg_closed_content' ) ) {
	/**
	 * @deprecated 4.11.95 Use wi_live_over_seed_closed_page_defaults_once().
	 * @param int $page_id     Page id.
	 * @param int $campaign_id Campaign id.
	 * @return void
	 */
	function wi_live_over_ensure_default_gutenberg_closed_content( $page_id, $campaign_id ) {
		$wd = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id ) : null;
		if ( is_object( $wd ) && function_exists( 'wi_live_over_seed_closed_page_defaults_once' ) ) {
			wi_live_over_seed_closed_page_defaults_once( (int) $page_id, (int) $campaign_id, $wd );
		}
	}
}

if ( ! function_exists( 'wi_live_over_ensure_closed_wp_page' ) ) {
	/**
	 * Create or link the Gutenberg closed page. Default content/template seeded once only.
	 *
	 * @param int         $campaign_id  Campaign id.
	 * @param object|null $webinar_data Optional webinar object.
	 * @return int Page id or 0.
	 */
	function wi_live_over_ensure_closed_wp_page( $campaign_id, $webinar_data = null ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return 0;
		}
		if ( ! is_object( $webinar_data ) && class_exists( 'WebinarignitionManager' ) ) {
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		}
		if ( ! is_object( $webinar_data ) || ! function_exists( 'wi_live_over_applies' ) || ! wi_live_over_applies( $webinar_data ) ) {
			return 0;
		}
		$page_id = ! empty( $webinar_data->custom_closed_page ) ? absint( $webinar_data->custom_closed_page ) : 0;
		if ( $page_id > 0 && 'page' !== get_post_type( $page_id ) ) {
			$page_id = 0;
		}
		if ( $page_id <= 0 ) {
			$existing_closed = get_posts(
				array(
					'post_type'              => 'page',
					'post_status'            => array( 'publish', 'draft', 'private' ),
					'posts_per_page'         => 1,
					'orderby'                => 'date',
					'order'                  => 'ASC',
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'meta_query'             => array(
						'relation' => 'AND',
						array(
							'key'   => 'webinarignition_live_over_closed_page',
							'value' => 'yes',
						),
						array(
							'key'   => 'webinarignitionx_webinar_id',
							'value' => (string) $campaign_id,
						),
					),
				)
			);
			if ( ! empty( $existing_closed[0] ) ) {
				$page_id = (int) $existing_closed[0];
			}
		}
		$is_new = ( $page_id <= 0 );
		if ( $is_new ) {
			if ( class_exists( 'WebinarignitionManager' ) && method_exists( 'WebinarignitionManager', 'webinarignition_set_locale' ) ) {
				WebinarignitionManager::webinarignition_set_locale( $webinar_data );
			}
			$title = '';
			foreach ( array( 'webinarURLName2', 'appname', 'webinar_title', 'webinar_desc' ) as $wi_title_key ) {
				if ( ! empty( $webinar_data->{$wi_title_key} ) && is_scalar( $webinar_data->{$wi_title_key} ) ) {
					$title = sanitize_text_field( (string) $webinar_data->{$wi_title_key} );
					break;
				}
			}
			if ( '' === $title ) {
				$title = sprintf(
					/* translators: %d: webinar campaign id */
					__( 'Webinar %d', 'webinar-ignition' ),
					$campaign_id
				);
			}
			$page_title = $title . ' ' . __( 'Closed', 'webinar-ignition' );
			$result     = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => $page_title,
					'post_name'    => sanitize_title( $title . '-webinar-closed' ),
					'post_content' => wi_live_over_get_default_page_markup(),
					'post_author'  => get_current_user_id() ? get_current_user_id() : 1,
				),
				true
			);
			if ( is_wp_error( $result ) || empty( $result ) ) {
				return 0;
			}
			$page_id = absint( $result );
		}
		update_post_meta( $page_id, 'webinarignitionx_meta_box_select', $campaign_id );
		update_post_meta( $page_id, 'webinarignitionx_webinar_id', $campaign_id );
		update_post_meta( $page_id, 'webinarignition_live_over_closed_page', 'yes' );
		if ( ! get_post_meta( $page_id, '_wi_created_by_wi', true ) ) {
			update_post_meta( $page_id, '_wi_created_by_wi', '1' );
		}
		if ( function_exists( 'wi_get_page_mode' ) ) {
			$_wi_lo_pm = wi_get_page_mode( $campaign_id );
			if ( in_array( (string) $_wi_lo_pm, array( 'gutenberg', 'gb_sc_custom', 'gb_high_capacity' ), true ) ) {
				update_post_meta( $page_id, '_wi_page_mode', (string) $_wi_lo_pm );
			} elseif ( ! get_post_meta( $page_id, '_wi_page_mode', true ) ) {
				update_post_meta( $page_id, '_wi_page_mode', 'gutenberg' );
			}
		}
		wi_live_over_seed_closed_page_defaults_once( $page_id, $campaign_id, $webinar_data );
		wi_live_over_persist_closed_page_id( $campaign_id, $page_id );
		return $page_id;
	}
}



/**
 * Create the custom registration page template file
 * 
 * @return bool True on success, false on failure
 */
function webinarignition_create_registration_template() {
	$theme          = wp_get_theme();
	$theme_dir      = $theme->get_stylesheet_directory();
	$is_block_theme = wp_is_block_theme();
	$expected       = $is_block_theme
		? $theme_dir . '/templates/page-webinar-registration.html'
		: $theme_dir . '/page-webinar-registration.php';

	// Theme switch: option may be set from a previous theme while this theme has no file yet.
	if ( get_option( 'webinarignition_registration_template_file_created' ) && file_exists( $expected ) ) {
		return true;
	}

	if ( $is_block_theme ) {
		$template_dir = $theme_dir . '/templates';
		$template_file = $template_dir . '/page-webinar-registration.html';
	} else {
		$template_dir = $theme_dir;
		$template_file = $template_dir . '/page-webinar-registration.php';
	}
	
	// Create templates directory if it doesn't exist (for block themes)
	if ( $is_block_theme && ! file_exists( $template_dir ) ) {
		wp_mkdir_p( $template_dir );
	}
	
	// Template content for block themes (HTML file)
	$block_template_content = webinarignition_get_block_page_webinar_registration_markup();
	
	// Template content for classic themes (PHP file)
	$classic_template_content = '<?php
/**
 * Template Name: Webinar Registration Page Template
 * 
 * Custom page template for webinar registration pages
 * 
 * @package WebinarIgnition
 */

if ( ! defined( \'ABSPATH\' ) ) {
	exit; // Exit if accessed directly
}

get_header();
?>

<!-- wp:group {"tagName":"main","style":{"spacing":{"margin":{"top":"0"},"padding":{"right":"var:preset|spacing|30","left":"var:preset|spacing|30"}}},"layout":{"type":"constrained"}} -->
<main class="wp-block-group" style="margin-top:0;padding-right:var(--wp--preset--spacing--30);padding-left:var(--wp--preset--spacing--30)"><!-- wp:post-content {"align":"full","style":{"spacing":{"blockGap":"0","padding":{"top":"0","bottom":"var:preset|spacing|30"}}},"layout":{"type":"constrained"}} /-->
<?php
	while ( have_posts() ) :
		the_post();
		the_content();
	endwhile;
	?>
<!-- wp:group {"style":{"spacing":{"padding":{"top":"0","bottom":"var:preset|spacing|30"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group" style="padding-top:0;padding-bottom:var(--wp--preset--spacing--30)"><!-- wp:shortcode -->
[webinarignition_footer]
<!-- /wp:shortcode --></div>
<!-- /wp:group -->
</main>
<!-- /wp:group -->

<?php
get_footer();
';
	
	// Write the template file
	$content = $is_block_theme ? $block_template_content : $classic_template_content;
	
	// Check if file already exists and is the same
	if ( file_exists( $template_file ) ) {
		$existing_content = file_get_contents( $template_file );
		if ( $existing_content === $content ) {
			// Mark template as created in database since file already exists
			update_option( 'webinarignition_registration_template_file_created', true );
			return true; // Already exists and is correct
		}
	}
	
	// Write the file
	$result = file_put_contents( $template_file, $content );
	
	if ( $result === false ) {
		return false;
	}
	
	// Mark template as created in database
	update_option( 'webinarignition_registration_template_file_created', true );
	
	return true;
}

/**
 * Default block markup for page-high-capacity-wi-room (theme file + wp_template sibling to registration template).
 *
 * Post content owns headings, WI shortcodes, and `[webinarignition_footer]`; the template wraps `post-content` only.
 *
 * @return string
 */
function webinarignition_get_high_capacity_gb_room_template_markup() {
	return '<!-- wp:group {"tagName":"main","style":{"spacing":{"margin":{"top":"0"},"padding":{"right":"var:preset|spacing|30","left":"var:preset|spacing|30"}}},"layout":{"type":"constrained"}} -->
<main class="wp-block-group" style="margin-top:0;padding-right:var(--wp--preset--spacing--30);padding-left:var(--wp--preset--spacing--30)"><!-- wp:post-content {"align":"full","style":{"spacing":{"blockGap":"0","padding":{"top":"0","bottom":"var:preset|spacing|30"}}},"layout":{"type":"constrained"}} /-->
</main>
<!-- /wp:group -->';
}

/**
 * Create the High-Capacity GB live-room page template in the active theme (block HTML or classic PHP).
 *
 * @return bool True on success or existing correct file.
 */
function webinarignition_create_high_capacity_gb_room_template() {
	$theme          = wp_get_theme();
	$theme_dir      = $theme->get_stylesheet_directory();
	$is_block_theme = wp_is_block_theme();

	// Theme switch: recreate when missing on disk after flag was set earlier.
	if ( $is_block_theme ) {
		$template_dir  = $theme_dir . '/templates';
		$template_file = $template_dir . '/page-high-capacity-wi-room.html';
		$expected      = $template_file;
	} else {
		$template_dir  = $theme_dir;
		$template_file = $template_dir . '/page-high-capacity-wi-room.php';
		$expected      = $template_file;
	}

	if ( file_exists( $expected ) ) {
		update_option( 'webinarignition_hc_gb_room_tpl_file_created', true );
		return true;
	}

	if ( function_exists( 'webinarignition_page_template_offer_denied_for_active_theme' ) && webinarignition_page_template_offer_denied_for_active_theme() ) {
		return false;
	}

	if ( $is_block_theme && ! file_exists( $template_dir ) ) {
		wp_mkdir_p( $template_dir );
	}

	$block_template_content = function_exists( 'webinarignition_get_high_capacity_gb_room_template_markup' )
		? webinarignition_get_high_capacity_gb_room_template_markup()
		: '<!-- wp:post-content /-->';

	$classic_template_content = "<?php\n/**\n * Template Name: WebinarIgnition HCR Room\n * Template Post Type: page\n *\n * Minimal shell for WI HCR Gutenberg/live room pages — header/footer stay theme-owned.\n *\n * @package WebinarIgnition\n */\n\nif ( ! defined( \'ABSPATH\' ) ) {\n\texit;\n}\n\nget_header();\n?>\n<main id=\"wi-high-capacity-wi-room\" class=\"wi-high-capacity-wi-room\">\n<?php\nif ( have_posts() ) {\n\twhile ( have_posts() ) {\n\t\tthe_post();\n\t\tthe_content();\n\t}\n}\n?>\n</main>\n<?php\nget_footer();\n";

	$content      = $is_block_theme ? $block_template_content : $classic_template_content;
	$file_written = false;
	if ( is_writable( $template_dir ) || ( ! file_exists( $template_dir ) && wp_mkdir_p( $template_dir ) ) ) {
		if ( false !== file_put_contents( $template_file, $content ) ) {
			$file_written = true;
		}
	}

	if ( $file_written ) {
		update_option( 'webinarignition_hc_gb_room_tpl_file_created', true );
		return true;
	}

	return false;
}

/**
 * _wp_page_template meta value for the High-Capacity WI room shell.
 *
 * @return string Template slug basename or stylesheet-prefixed classic_gb slug / .php variant.
 */
function webinarignition_get_high_capacity_gb_room_template_name() {
	if ( wp_is_block_theme() ) {
		return 'page-high-capacity-wi-room';
	}
	if ( function_exists( 'wi_theme_can_render_gb_content' ) && 'classic_gb' === wi_theme_can_render_gb_content() ) {
		$stylesheet = get_stylesheet();
		if ( ! $stylesheet ) {
			$stylesheet = get_template();
		}
		return $stylesheet . '//page-high-capacity-wi-room';
	}
	return 'page-high-capacity-wi-room.php';
}

/**
 * Assign the HC GB room WI template meta when the theme allows it.
 *
 * @param int $page_id Page ID.
 * @return bool Meta updated successfully.
 */
function webinarignition_set_high_capacity_gb_room_page_template( $page_id ) {
	$page_id = (int) $page_id;
	if ( $page_id <= 0 ) {
		return false;
	}
	if ( function_exists( 'webinarignition_page_template_offer_denied_for_active_theme' ) && webinarignition_page_template_offer_denied_for_active_theme() ) {
		return false;
	}
	return (bool) update_post_meta( $page_id, '_wp_page_template', webinarignition_get_high_capacity_gb_room_template_name() );
}



/**
 * Get the template file path/name for use in _wp_page_template meta
 * 
 * @return string Template file path
 */
function webinarignition_get_registration_template_name() {
	$is_block_theme = wp_is_block_theme();

	if ( $is_block_theme ) {
		// Block themes: canonical _wp_page_template / REST `template` slug is the file basename
		// (e.g. page-webinar-registration), not stylesheet//slug. The prefixed form duplicates the
		// theme-file entry in theme_page_templates and the Site Editor sidebar can fall back to "Pages".
		return 'page-webinar-registration';
	}

	// Hybrid “classic + Gutenberg” themes (Blocksy, Kadence, …): same stylesheet//slug meta as FSE for
	// wp_template resolution — using .php here causes the Site Editor to drop the choice after reload (“Pages”).
	if ( function_exists( 'wi_theme_can_render_gb_content' ) && 'classic_gb' === wi_theme_can_render_gb_content() ) {
		$stylesheet = get_stylesheet();
		if ( ! $stylesheet ) {
			$stylesheet = get_template();
		}
		return $stylesheet . '//page-webinar-registration';
	}

	// Classic themes without block template stack: PHP file in theme root.
	return 'page-webinar-registration.php';
}

/**
 * True when _wp_page_template is our WI registration template but stored in legacy unprefixed form.
 *
 * @param string $current_template Meta value.
 * @return bool
 */
function webinarignition_is_legacy_unprefixed_wi_registration_template( $current_template ) {
	if ( ! is_string( $current_template ) || '' === $current_template ) {
		return false;
	}
	if ( false !== strpos( $current_template, '//' ) ) {
		return false;
	}
	return 'page-webinar-registration' === $current_template || 'templates/page-webinar-registration.html' === $current_template;
}

/**
 * Set the custom template for a registration page
 * 
 * @param int $page_id The page ID
 * @return bool True on success, false on failure
 */
function webinarignition_set_registration_page_template( $page_id ) {
	$template_name = webinarignition_get_registration_template_name();
	$result = update_post_meta( $page_id, '_wp_page_template', $template_name );
	
	if ( $result ) {
		error_log( "WebinarIgnition: Set template '{$template_name}' for page {$page_id}" );
	}
	
	return $result !== false;
}

/**
 * Ensure registration pages have the correct template set
 * 
 * @param int $post_id The post ID
 * @param WP_Post $post The post object
 */
function webinarignition_ensure_registration_template( $post_id, $post = null ) {
	// Skip autosaves and revisions
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	
	if ( wp_is_post_revision( $post_id ) ) {
		return;
	}
	
	// Get the post if not provided
	if ( ! $post ) {
		$post = get_post( $post_id );
	}
	
	if ( ! $post || $post->post_type !== 'page' ) {
		return;
	}
	
	// Check if this is a registration page or Thank You page
	$webinar_id = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
	$is_thank_you_page = get_post_meta( $post_id, 'webinarignition_thank_you_page', true );
	
	if ( empty( $webinar_id ) ) {
		return;
	}

	// High-capacity WI room owns its own `_wp_page_template` — never force the registration TY template stack.
	if ( '1' === (string) get_post_meta( $post_id, '_wi_high_capacity_gb_room', true ) ) {
		return;
	}

	// Third-party page builder takeover (Thrive Architect, OptimizePress, Elementor, Divi,
	// Beaver, Bricks): the builder owns the layout. Never assign the WI registration template
	// on save. If the admin explicitly chose a WI template, preserve that WordPress setting.
	if ( function_exists( 'webinarignition_post_built_with_layout_builder' )
		&& webinarignition_post_built_with_layout_builder( $post_id ) ) {
		return;
	}

	// gb_sc_custom pages render natively — never assign the WI registration template on save.
	if ( function_exists( 'wi_get_page_mode_for_post' ) && function_exists( 'wi_is_gb_sc_mode' ) ) {
		if ( wi_is_gb_sc_mode( wi_get_page_mode_for_post( $post_id, (int) $webinar_id ) ) ) {
			return;
		}
	}

	// Hybrid storefront: do not force-assign Default -> WI here, but DO fix a stale
	// other-theme//page-webinar-registration meta (e.g. after switching from TT25) or WP drops template to “Pages”.
	if ( webinarignition_storefront_renders_wi_funnel_in_native_theme() ) {
		$current_template = (string) get_post_meta( $post_id, '_wp_page_template', true );
		$target_template  = webinarignition_get_registration_template_name();
		$wrong_prefixed   = ( $current_template !== $target_template
			&& preg_match( '/^[^\/]+\/\/page-webinar-registration$/', $current_template ) );
		$classic_gb_php   = ( $current_template !== $target_template
			&& function_exists( 'wi_theme_can_render_gb_content' )
			&& 'classic_gb' === wi_theme_can_render_gb_content()
			&& 'page-webinar-registration.php' === $current_template );
		if ( $wrong_prefixed || $classic_gb_php ) {
			webinarignition_set_registration_page_template( $post_id );
		}
		return;
	}
	
	// Get current template
	$current_template = get_post_meta( $post_id, '_wp_page_template', true );

	// Normalize only stale values that were already an explicit WI template choice.
	if ( webinarignition_registration_page_template_meta_needs_fix( $current_template ) ) {
		webinarignition_set_registration_page_template( $post_id );
	}
}

/**
 * Filter to set default template when loading registration pages in editor
 * 
 * @param string $template The current template
 * @param int $post_id The post ID
 * @return string The template to use
 */
function webinarignition_default_template_for_registration( $template, $post_id ) {
	// Check if this is a registration page or Thank You page
	$webinar_id = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
	$is_thank_you_page = get_post_meta( $post_id, 'webinarignition_thank_you_page', true );
	
	if ( empty( $webinar_id ) ) {
		return $template;
	}

	if ( '1' === (string) get_post_meta( $post_id, '_wi_high_capacity_gb_room', true ) ) {
		return $template;
	}

	if ( function_exists( 'webinarignition_page_template_offer_denied_for_active_theme' ) && webinarignition_page_template_offer_denied_for_active_theme() ) {
		return $template;
	}

	// Builder takeover (Thrive, OP, Elementor, Divi, Beaver, Bricks): let WP pick whatever
	// template the builder / theme has configured; do not upgrade to the WI registration template.
	if ( function_exists( 'webinarignition_post_built_with_layout_builder' )
		&& webinarignition_post_built_with_layout_builder( $post_id ) ) {
		return $template;
	}

	if ( webinarignition_storefront_renders_wi_funnel_in_native_theme() ) {
		$current_template = (string) get_post_meta( $post_id, '_wp_page_template', true );
		$target_template    = webinarignition_get_registration_template_name();
		$wrong_prefixed     = ( $current_template !== $target_template
			&& preg_match( '/^[^\/]+\/\/page-webinar-registration$/', $current_template ) );
		$classic_gb_php     = ( $current_template !== $target_template
			&& function_exists( 'wi_theme_can_render_gb_content' )
			&& 'classic_gb' === wi_theme_can_render_gb_content()
			&& 'page-webinar-registration.php' === $current_template );
		if ( $wrong_prefixed || $classic_gb_php ) {
			webinarignition_set_registration_page_template( $post_id );
			return $target_template;
		}
		return $template;
	}
	
	// Get current template
	$current_template = get_post_meta( $post_id, '_wp_page_template', true );
	$target_template  = webinarignition_get_registration_template_name();

	if ( webinarignition_registration_page_template_meta_needs_fix( $current_template ) ) {
		webinarignition_set_registration_page_template( $post_id );
		return $target_template;
	}

	return $template;
}

/**
 * Filter available page templates to include our custom template
 *
 * Block/REST saves validate `template` against this list. `is_admin()` is false on REST
 * requests, so we must also run during REST_REQUEST. Post ID comes from the $post argument
 * (WP 4.7+) and fallbacks for classic post.php / referer.
 *
 * @param string[]     $templates Array of page templates.
 * @param WP_Theme|null $theme    Theme object (optional).
 * @param WP_Post|null  $post     Post being edited (optional).
 * @return string[]
 */
function webinarignition_add_template_to_list( $templates, $theme = null, $post = null ) {
	$is_editor_context = is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST );
	if ( ! $is_editor_context ) {
		return $templates;
	}

	$post_id = 0;
	if ( $post instanceof WP_Post ) {
		$post_id = (int) $post->ID;
	}
	if ( ! $post_id && isset( $_GET['post'] ) ) {
		$post_id = (int) $_GET['post'];
	} elseif ( ! $post_id && isset( $_POST['post_ID'] ) ) {
		$post_id = (int) $_POST['post_ID'];
	}
	if ( ! $post_id && ! empty( $_SERVER['HTTP_REFERER'] ) ) {
		parse_str( (string) wp_parse_url( (string) $_SERVER['HTTP_REFERER'], PHP_URL_QUERY ), $referer_query );
		if ( ! empty( $referer_query['post'] ) ) {
			$post_id = (int) $referer_query['post'];
		}
	}

	if ( ! $post_id ) {
		return $templates;
	}
	
	// Check if this is a registration page or Thank You page
	$webinar_id = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
	$is_thank_you_page = get_post_meta( $post_id, 'webinarignition_thank_you_page', true );
	if ( empty( $webinar_id ) ) {
		return $templates;
	}

	if ( '1' === (string) get_post_meta( $post_id, '_wi_high_capacity_gb_room', true ) ) {
		if ( function_exists( 'webinarignition_page_template_offer_denied_for_active_theme' ) && webinarignition_page_template_offer_denied_for_active_theme() ) {
			return $templates;
		}
		$templates[ webinarignition_get_high_capacity_gb_room_template_name() ] = __( 'WebinarIgnition HCR Room', 'webinar-ignition' );
		return $templates;
	}

	if ( function_exists( 'webinarignition_page_template_offer_denied_for_active_theme' ) && webinarignition_page_template_offer_denied_for_active_theme() ) {
		return $templates;
	}
	
	$template_name = webinarignition_get_registration_template_name();
	$template_label = $is_thank_you_page 
		? __( 'Webinar Thank You Page Template', 'webinar-ignition' )
		: __( 'Webinar Registration Page Template', 'webinar-ignition' );
	$templates[ $template_name ] = $template_label;
	
	return $templates;
}

// Hook into page save to ensure template is set
add_action( 'save_post_page', 'webinarignition_ensure_registration_template', 20, 2 );

// Filter template selection for registration pages
add_filter( 'page_template', 'webinarignition_default_template_for_registration', 10, 2 );

// Add our template to the available templates list
add_filter( 'theme_page_templates', 'webinarignition_add_template_to_list', 10, 3 );

/**
 * True when this page should get WI block-theme landing fixes (body class + spacing/header cleanup).
 *
 * gb_sc_custom pages are intentionally excluded: admins who link an existing page as a
 * registration fallback (or embed a WI shortcode) want native theme rendering — theme
 * header/footer, theme styles — with only the shortcode rendering inline. Forcing the
 * WI landing body class + cleanup CSS on those pages turned them into full WI landings
 * with no site header. The only exception is when the admin explicitly picked WI's own
 * "Webinar Registration" page template, which by design ships no header template part.
 *
 * @param int $post_id Page ID.
 * @return bool
 */
function webinarignition_is_fse_wi_landing_context( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id <= 0 ) {
		return false;
	}
	if ( ! wp_is_block_theme() ) {
		return false;
	}
	// High-capacity WI room pages use their own WI template slug — not registration landing shell.
	if ( '1' === (string) get_post_meta( $post_id, '_wi_high_capacity_gb_room', true ) ) {
		return false;
	}

	// Dedicated TY + modern (non-HC) shell: theme-native TY — do not apply WI landing body/CSS.
	if ( function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( $post_id ) ) {
		$cid = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
		if ( $cid > 0 && function_exists( 'wi_ty_native_should_use_gutenberg_shell' ) && wi_ty_native_should_use_gutenberg_shell( $cid ) ) {
			if ( function_exists( 'wi_campaign_uses_hc_bootstrap' ) && ! wi_campaign_uses_hc_bootstrap( $cid ) ) {
				return false;
			}
		}
	}

	$tpl = (string) get_page_template_slug( $post_id );
	$has_wi_template = ( $tpl !== '' && false !== strpos( $tpl, 'page-webinar-registration' ) );

	return $has_wi_template;
}

/**
 * Body class for FSE registration landings (scoped CSS: hide theme site title / default post title).
 *
 * @param string[] $classes Body classes.
 * @return string[]
 */
function webinarignition_registration_landing_body_class( $classes ) {
	if ( ! is_singular( 'page' ) ) {
		return $classes;
	}
	$post_id = get_queried_object_id();
	if ( $post_id <= 0 ) {
		return $classes;
	}
	if ( ! webinarignition_is_fse_wi_landing_context( $post_id ) ) {
		return $classes;
	}
	$classes[] = 'wi-wb-registration-landing';
	return $classes;
}
add_filter( 'body_class', 'webinarignition_registration_landing_body_class', 20 );

/**
 * On block themes, strip header noise so the WI landing starts with post content (hero), not site URL / page title.
 */
function webinarignition_registration_landing_hide_theme_header_noise() {
	if ( is_admin() || ! is_singular( 'page' ) ) {
		return;
	}
	if ( ! wp_is_block_theme() ) {
		return;
	}
	$post_id = get_queried_object_id();
	if ( $post_id <= 0 ) {
		return;
	}
	if ( ! webinarignition_is_fse_wi_landing_context( $post_id ) ) {
		return;
	}
	// Template fix is meta `stylesheet//page-webinar-registration` (+ wi-template-manager always loaded).
	// Cosmetic: remove domain header; visually skip duplicate WP page title (marketing H1 is in content)
	// using sr-only clipping so no blank band remains (display:none kept layout gap on some themes).
	$css = '
.wi-wb-registration-landing .wp-block-site-title,
.wi-wb-registration-landing .wp-block-site-tagline{display:none!important}
.wi-wb-registration-landing .wp-site-blocks{padding-top:0!important}
.wi-wb-registration-landing main.wp-block-group{margin-top:0!important}
.wi-wb-registration-landing main .entry-content.wp-block-post-content,
.wi-wb-registration-landing main .wp-block-post-content.entry-content,
.wi-wb-registration-landing main .wp-block-post-content{padding-top:0!important}
.wi-wb-registration-landing main > .wp-block-post-title:first-child,
.wi-wb-registration-landing .wp-block-group.alignfull > .wp-block-post-title:first-child{
  position:absolute!important;width:1px!important;height:1px!important;padding:0!important;margin:-1px!important;
  overflow:hidden!important;clip:rect(0,0,0,0)!important;clip-path:inset(50%)!important;border:0!important;white-space:nowrap!important;
}
/* Reg SC footer: full width, wrap on mobile so long legal strings do not force horizontal scroll. Shortcode now ships its own inline CSS — these rules keep the landing template in sync + handle !important cascade vs. theme blocks. */
.wi-wb-registration-landing .wi-webinarignition-footer.wi-registration-global-footer{display:block!important;text-align:center;font-size:clamp(12px,2.2vw,15px);padding:1rem 1.25rem 2.5rem;line-height:1.5;box-sizing:border-box;white-space:normal!important;overflow-wrap:anywhere;word-break:normal;width:100%;max-width:100%;overflow-x:visible!important}
.wi-wb-registration-landing .wi-webinarignition-footer.wi-registration-global-footer.alignfull{width:100vw!important;max-width:100vw!important;position:relative!important;left:50%!important;right:auto!important;margin-left:-50vw!important;margin-right:-50vw!important}
@media (max-width:781px){
.wi-wb-registration-landing .wi-webinarignition-footer.wi-registration-global-footer.alignfull{width:100%!important;max-width:100%!important;position:static!important;left:auto!important;right:auto!important;margin-left:auto!important;margin-right:auto!important}
}
/* Footer SC + main content: never hardcode text/link color here — TT5 style variations invert light/dark; inherit theme foreground like native blocks. */
.wi-wb-registration-landing .wi-webinarignition-footer.wi-registration-global-footer a{color:inherit!important;text-decoration:underline;text-underline-offset:.12em;white-space:normal!important}
.wi-wb-registration-landing .wp-site-blocks{display:flex!important;flex-direction:column!important;min-height:100dvh;min-height:100vh}
.wi-wb-registration-landing main.wp-block-group{flex:1 1 auto;display:flex!important;flex-direction:column!important;min-height:unset!important}
.wi-wb-registration-landing .entry-content.wp-block-post-content,.wi-wb-registration-landing .wp-block-post-content{flex:1 1 auto;display:flex!important;flex-direction:column!important;min-height:unset!important}
.wi-wb-registration-landing main>.wp-block-group:last-child{margin-top:auto!important}
body.wi-live-over-page .entry-content .wi-webinarignition-footer,body.wi-live-over-page .wp-block-post-content .wi-webinarignition-footer,body.wi-live-over-page .entry-content>.wp-block-shortcode,body.wi-live-over-page .wp-block-post-content>.wp-block-shortcode{display:none!important}
/* Public view: wp_enqueue_editor/media must not surface admin link/media chrome on funnel landings. */
body.wi-wb-registration-landing #wp-link-wrap,body.wi-wb-registration-landing #wp-link-backdrop,
body.wi-wb-registration-landing .media-modal,body.wi-wb-registration-landing .media-modal-backdrop,
body.wi-wb-registration-landing .mce-fullscreen{position:fixed!important;left:-9999px!important;top:auto!important;width:1px!important;height:1px!important;overflow:hidden!important;clip:rect(0,0,0,0)!important;clip-path:inset(50%)!important;opacity:0!important;pointer-events:none!important}
';

	$wi_campaign_id = absint( get_post_meta( $post_id, 'webinarignitionx_webinar_id', true ) );
	if ( ! $wi_campaign_id ) {
		$wi_campaign_id = absint( get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true ) );
	}
	// Native GB thank-you: FSE themes still render their template-part footer under post content — hide it so only [webinarignition_footer] shows.
	if (
		$wi_campaign_id > 0
		&& function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' )
		&& wi_is_wi_dedicated_thank_you_wp_page( $post_id )
		&& function_exists( 'wi_ty_native_should_use_gutenberg_shell' )
		&& function_exists( 'wi_ty_native_post_has_content' )
		&& wi_ty_native_should_use_gutenberg_shell( $wi_campaign_id )
		&& wi_ty_native_post_has_content( $post_id )
	) {
		// Last top-level block in .wp-site-blocks is almost always the theme footer (TT5: template-part after <main>).
		$css .= '
body.wi-ty-native .wp-site-blocks > footer.wp-block-template-part,
body.wi-ty-native .wp-site-blocks > footer,
body.wi-ty-native .wp-site-blocks > .wp-block-template-part:last-child,
body.wi-ty-native .wp-site-blocks > *:last-child:not(main){display:none!important}
';
	}

	/* Opt-in / link CTAs: colours come from Site Editor bridge (same --wi-fse-cta-* as gb_sc_custom / wi_sc_form) + webinar-modern.css — do not hardcode legacy green here. */

	wp_register_style( 'wi-reg-landing-cleanup', false, array(), WEBINARIGNITION_VERSION );
	wp_enqueue_style( 'wi-reg-landing-cleanup' );
	wp_add_inline_style( 'wi-reg-landing-cleanup', $css );
}
add_action( 'wp_enqueue_scripts', 'webinarignition_registration_landing_hide_theme_header_noise', 100 );

/**
 * Whether the block / site editor canvas should get WI landing top-spacing fixes (matches frontend cleanup).
 *
 * @param mixed $editor_context WP_Block_Editor_Context or similar.
 * @return bool
 */
function webinarignition_registration_landing_editor_canvas_needs_top_fix( $editor_context ) {
	if ( is_object( $editor_context ) && isset( $editor_context->post ) && $editor_context->post instanceof WP_Post ) {
		$p = $editor_context->post;
		if ( 'page' === $p->post_type && webinarignition_is_fse_wi_landing_context( (int) $p->ID ) ) {
			return true;
		}
		if ( 'wp_template' === $p->post_type && 'page-webinar-registration' === $p->post_name ) {
			return true;
		}
	}
	// Site Editor URL: postType=wp_template&postId=stylesheet//page-webinar-registration
	if ( is_admin() && ! empty( $_GET['postType'] ) && ! empty( $_GET['postId'] ) ) {
		$pt = sanitize_key( wp_unslash( $_GET['postType'] ) );
		$raw = isset( $_GET['postId'] ) ? wp_unslash( $_GET['postId'] ) : '';
		if ( 'wp_template' === $pt && is_string( $raw ) && false !== strpos( $raw, 'page-webinar-registration' ) ) {
			return true;
		}
		if ( 'page' === $pt ) {
			$pid = (int) $raw;
			if ( $pid && webinarignition_is_fse_wi_landing_context( $pid ) ) {
				return true;
			}
		}
	}

	return false;
}

/**
 * Block + Site Editor canvas (iframe): remove top gap in template/page preview — frontend uses wi-reg-landing-cleanup only when ! is_admin().
 *
 * @param array $settings Editor settings.
 * @param mixed $editor_context Context object.
 * @return array
 */
function webinarignition_registration_landing_block_editor_settings_styles( $settings, $editor_context ) {
	if ( ! is_array( $settings ) ) {
		return $settings;
	}
	if ( ! webinarignition_registration_landing_editor_canvas_needs_top_fix( $editor_context ) ) {
		return $settings;
	}
	// Layout only — no hardcoded text colors (FSE style variations).
	$css = '
.editor-styles-wrapper .wp-site-blocks{padding-top:0!important}
.editor-styles-wrapper main.wp-block-group{margin-top:0!important}
.editor-styles-wrapper main .entry-content.wp-block-post-content,
.editor-styles-wrapper main .wp-block-post-content.entry-content,
.editor-styles-wrapper main .wp-block-post-content{padding-top:0!important}
.editor-styles-wrapper :where(.wp-site-blocks) > :first-child{margin-block-start:0!important}
';
	if ( ! isset( $settings['styles'] ) || ! is_array( $settings['styles'] ) ) {
		$settings['styles'] = array();
	}
	$settings['styles'][] = array( 'css' => $css );

	return $settings;
}
add_filter( 'block_editor_settings_all', 'webinarignition_registration_landing_block_editor_settings_styles', 25, 2 );

/**
 * Fix footer group block JSON: "layout" was wrongly nested inside "spacing", so the shortcode block never parsed.
 * Updates DB wp_template for active theme and the theme file if present.
 */
function webinarignition_repair_registration_footer_template_json() {
	$bad  = '"padding":{"top":"0","bottom":"var:preset|spacing|30"}},"layout":{"type":"constrained"}}';
	$good = '"padding":{"top":"0","bottom":"var:preset|spacing|30"}}},"layout":{"type":"constrained"}}';

	$theme = get_stylesheet();
	if ( $theme ) {
		$posts = get_posts(
			array(
				'post_type'      => 'wp_template',
				'post_status'    => array( 'publish', 'draft' ),
				'name'           => 'page-webinar-registration',
				'tax_query'      => array(
					array(
						'taxonomy' => 'wp_theme',
						'field'    => 'name',
						'terms'    => $theme,
					),
				),
				'posts_per_page' => 5,
			)
		);
		foreach ( $posts as $post ) {
			if ( strpos( (string) $post->post_content, $bad ) === false ) {
				continue;
			}
			wp_update_post(
				array(
					'ID'           => $post->ID,
					'post_content' => str_replace( $bad, $good, $post->post_content ),
				)
			);
		}
	}

	if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
		$path = get_stylesheet_directory() . '/templates/page-webinar-registration.html';
		if ( is_readable( $path ) && is_writable( $path ) ) {
			$raw = file_get_contents( $path );
			if ( is_string( $raw ) && strpos( $raw, $bad ) !== false ) {
				file_put_contents( $path, str_replace( $bad, $good, $raw ) );
			}
		}
	}
}

/**
 * Drop forced 100vh/97vh min-heights from stored registration templates so the footer sits naturally after content.
 */
function webinarignition_repair_registration_template_min_heights() {
	$theme = get_stylesheet();
	if ( $theme ) {
		$posts = get_posts(
			array(
				'post_type'      => 'wp_template',
				'post_status'    => array( 'publish', 'draft' ),
				'name'           => 'page-webinar-registration',
				'tax_query'      => array(
					array(
						'taxonomy' => 'wp_theme',
						'field'    => 'name',
						'terms'    => $theme,
					),
				),
				'posts_per_page' => 5,
			)
		);
		foreach ( $posts as $post ) {
			$raw = (string) $post->post_content;
			if ( $raw === '' ) {
				continue;
			}
			$new = str_replace(
				array( ',"dimensions":{"minHeight":"97vh"}', ',"dimensions":{"minHeight":"100vh"}', 'style="min-height:100vh;margin-top:0;', ' style="min-height:100vh;margin-top:0;' ),
				array( '', '', 'style="margin-top:0;', ' style="margin-top:0;' ),
				$raw
			);
			if ( $new !== $raw ) {
				wp_update_post(
					array(
						'ID'           => $post->ID,
						'post_content' => $new,
					)
				);
			}
		}
	}

	if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
		$path = get_stylesheet_directory() . '/templates/page-webinar-registration.html';
		if ( is_readable( $path ) && is_writable( $path ) ) {
			$raw = file_get_contents( $path );
			if ( is_string( $raw ) && $raw !== '' ) {
				$new = str_replace(
					array( ',"dimensions":{"minHeight":"97vh"}', ',"dimensions":{"minHeight":"100vh"}', 'style="min-height:100vh;margin-top:0;', ' style="min-height:100vh;margin-top:0;' ),
					array( '', '', 'style="margin-top:0;', ' style="margin-top:0;' ),
					$raw
				);
				if ( $new !== $raw ) {
					file_put_contents( $path, $new );
				}
			}
		}
	}
}

/**
 * Whether _wp_page_template should be normalized to webinarignition_get_registration_template_name().
 *
 * This must not turn empty/default/theme page templates into WI templates. The page editor
 * is the source of truth; only old/stale WI template values should be normalized.
 *
 * @param string $current Raw post meta value.
 * @return bool
 */
function webinarignition_registration_page_template_meta_needs_fix( $current ) {
	$current = (string) $current;
	$target  = webinarignition_get_registration_template_name();
	if ( function_exists( 'webinarignition_page_template_offer_denied_for_active_theme' ) && webinarignition_page_template_offer_denied_for_active_theme() ) {
		if ( '' === $current || 'default' === $current ) {
			return false;
		}
		if ( function_exists( 'webinarignition_is_wi_registration_page_template_meta_value' )
			&& webinarignition_is_wi_registration_page_template_meta_value( $current ) ) {
			return false;
		}
		if ( $current !== $target && preg_match( '/^[^\/]+\/\/page-webinar-registration$/', $current ) ) {
			return false;
		}
		// Do not auto-upgrade generic theme//page (or any other template) toward WI on denylisted themes.
		if ( '' !== $current && preg_match( '/^[^\/]+\/\/page$/', $current ) ) {
			return false;
		}

		return false;
	}
	if ( $current === $target ) {
		return false;
	}
	if ( webinarignition_is_legacy_unprefixed_wi_registration_template( $current ) ) {
		return true;
	}
	if ( '' === $current || 'default' === $current ) {
		return false;
	}
	// Default FSE page template (full theme header/footer), e.g. twentytwentyfive//page.
	if ( '' !== $current && preg_match( '/^[^\/]+\/\/page$/', $current ) ) {
		return false;
	}
	// Older WI builds stored stylesheet//page-webinar-registration; normalize to canonical slug.
	if ( $current !== $target && preg_match( '/^[^\/]+\/\/page-webinar-registration$/', $current ) ) {
		return true;
	}
	// classic_gb historically got page-webinar-registration.php from get_registration_template_name(); the block editor expects stylesheet//slug.
	if ( $current !== $target && function_exists( 'wi_theme_can_render_gb_content' ) && 'classic_gb' === wi_theme_can_render_gb_content() ) {
		if ( 'page-webinar-registration.php' === $current ) {
			return true;
		}
	}
	return false;
}

/**
 * Normalize _wp_page_template for WI registration/TY pages only when the stored value is an
 * old/stale WI template slug. Never auto-select WI over the admin's saved page template.
 */
function webinarignition_migrate_registration_template_meta_on_view() {
	if ( is_admin() || ! is_singular( 'page' ) ) {
		return;
	}
	if ( ! function_exists( 'wp_is_block_theme' ) || ! wp_is_block_theme() ) {
		return;
	}
	$post_id = get_queried_object_id();
	if ( $post_id <= 0 ) {
		return;
	}
	if ( '1' === (string) get_post_meta( $post_id, '_wi_high_capacity_gb_room', true ) ) {
		return;
	}
	$is_wi_landing = (bool) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true )
		|| (bool) get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true )
		|| (bool) get_post_meta( $post_id, 'webinarignition_has_sc_page', true )
		|| ( function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( $post_id ) );
	if ( ! $is_wi_landing ) {
		return;
	}

	// gb_sc_custom pages: the admin controls the template. Never auto-assign or reset here.
	// inject_registration_template() bypasses WI template injection when template = 'default',
	// so native rendering is preserved unless the admin explicitly chose a template.
	// Exception: dedicated thank-you pages always use the shared WI FSE template when meta needs fix.
	if ( function_exists( 'wi_get_page_mode_for_post' ) && function_exists( 'wi_is_gb_sc_mode' ) && function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) ) {
		$_campaign_id = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
		if ( ! wi_is_wi_dedicated_thank_you_wp_page( $post_id ) && wi_is_gb_sc_mode( wi_get_page_mode_for_post( $post_id, $_campaign_id ) ) ) {
			return;
		}
	}

	$current = (string) get_post_meta( $post_id, '_wp_page_template', true );
	if ( ! webinarignition_registration_page_template_meta_needs_fix( $current ) ) {
		return;
	}

	$tpl_file = get_stylesheet_directory() . '/templates/page-webinar-registration.html';
	if ( ! file_exists( $tpl_file ) && function_exists( 'webinarignition_create_registration_template' ) ) {
		webinarignition_create_registration_template();
	}

	webinarignition_set_registration_page_template( $post_id );
}
add_action( 'wp', 'webinarignition_migrate_registration_template_meta_on_view', 0 );

/**
 * Site Editor can save a minimal wp_template (e.g. only post-content) that overrides the theme file and drops the footer shortcode.
 */
function webinarignition_repair_wp_template_registration_footer_in_db() {
	$theme = get_stylesheet();
	if ( ! $theme || ! function_exists( 'wp_is_block_theme' ) || ! wp_is_block_theme() ) {
		return;
	}
	$expected = webinarignition_get_block_page_webinar_registration_markup();
	$posts    = get_posts(
		array(
			'post_type'      => 'wp_template',
			'post_status'    => array( 'publish', 'draft' ),
			'name'           => 'page-webinar-registration',
			'tax_query'      => array(
				array(
					'taxonomy' => 'wp_theme',
					'field'    => 'name',
					'terms'    => $theme,
				),
			),
			'posts_per_page' => 10,
		)
	);
	foreach ( $posts as $post ) {
		$raw = (string) $post->post_content;
		if ( $raw !== '' && strpos( $raw, '[webinarignition_footer]' ) !== false ) {
			continue;
		}
		wp_update_post(
			array(
				'ID'           => $post->ID,
				'post_content' => $expected,
			)
		);
	}
}

/**
 * Option key for frontend registration template repairs.
 *
 * @return string
 */
function webinarignition_registration_template_frontend_repair_option_key() {
	$theme = function_exists( 'get_stylesheet' ) ? (string) get_stylesheet() : '';
	return 'wi_reg_tpl_frontend_repaired_' . md5( $theme );
}

/**
 * Once per theme/version on WI-managed pages: fix broken footer block JSON in template (DB + file).
 */
function webinarignition_repair_footer_template_json_on_wi_landing() {
	if ( is_admin() || ! is_singular( 'page' ) ) {
		return;
	}
	if ( ! function_exists( 'wp_is_block_theme' ) || ! wp_is_block_theme() ) {
		return;
	}

	$repair_version = defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1';
	$repair_key     = webinarignition_registration_template_frontend_repair_option_key();
	if ( (string) get_option( $repair_key, '' ) === (string) $repair_version ) {
		return;
	}

	$post_id = get_queried_object_id();
	if ( $post_id <= 0 ) {
		return;
	}
	$is_wi_landing = (bool) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true )
		|| (bool) get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true )
		|| (bool) get_post_meta( $post_id, 'webinarignition_has_sc_page', true )
		|| ( function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( $post_id ) );
	if ( ! $is_wi_landing ) {
		return;
	}
	static $wi_footer_tpl_repaired = false;
	if ( $wi_footer_tpl_repaired ) {
		return;
	}
	$wi_footer_tpl_repaired = true;
	webinarignition_repair_wp_template_registration_footer_in_db();
	webinarignition_repair_registration_footer_template_json();
	webinarignition_repair_registration_template_min_heights();
	update_option( $repair_key, $repair_version, false );
}

if ( ! function_exists( 'wi_live_over_filter_insert_post_data_strip_footer' ) ) {
	/**
	 * @param array $data    Slashed post data.
	 * @param array $postarr Raw post array.
	 * @return array
	 */
	function wi_live_over_filter_insert_post_data_strip_footer( $data, $postarr ) {
		if ( empty( $data['post_type'] ) || 'page' !== $data['post_type'] ) {
			return $data;
		}
		$post_id = isset( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;
		if ( $post_id <= 0 || ! function_exists( 'wi_live_over_is_closed_wp_page' ) || ! wi_live_over_is_closed_wp_page( $post_id ) ) {
			return $data;
		}
		if ( function_exists( 'wi_live_over_strip_footer_from_post_content' ) ) {
			$data['post_content'] = wi_live_over_strip_footer_from_post_content( $data['post_content'] );
		}
		return $data;
	}
}
add_filter( 'wp_insert_post_data', 'wi_live_over_filter_insert_post_data_strip_footer', 20, 2 );

if ( ! function_exists( 'wi_live_over_strip_footer_when_opening_page_editor' ) ) {
	/**
	 * @return void
	 */
	function wi_live_over_strip_footer_when_opening_page_editor() {
		if ( ! is_admin() || ! function_exists( 'get_current_screen' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'page' !== $screen->post_type || 'post' !== $screen->base ) {
			return;
		}
		$post_id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $post_id <= 0 || ! function_exists( 'wi_live_over_is_closed_wp_page' ) || ! wi_live_over_is_closed_wp_page( $post_id ) ) {
			return;
		}
		if ( ! function_exists( 'wi_live_over_page_has_footer_shortcode_in_content' )
			|| ! wi_live_over_page_has_footer_shortcode_in_content( $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_page', $post_id ) ) {
			return;
		}
		$stripped = wi_live_over_strip_footer_from_post_content( (string) get_post_field( 'post_content', $post_id ) );
		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => $stripped,
			)
		);
	}
}
add_action( 'load-post.php', 'wi_live_over_strip_footer_when_opening_page_editor', 5 );


add_action( 'wp', 'webinarignition_repair_footer_template_json_on_wi_landing', -1 );

