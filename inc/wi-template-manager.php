<?php

/**
 * WebinarIgnition Template Manager
 * 
 * Handles creation and management of custom page templates for registration pages
 * 
 * @package WebinarIgnition
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
    // Exit if accessed directly
}
/**
 * True when the theme saved in options (storefront) is a WordPress block theme.
 *
 * @return bool
 */
if ( !function_exists( 'webinarignition_storefront_theme_is_block_theme' ) ) {
    function webinarignition_storefront_theme_is_block_theme() {
        $slug = get_option( 'stylesheet' );
        if ( !is_string( $slug ) || '' === $slug ) {
            return false;
        }
        $theme = wp_get_theme( $slug );
        if ( !$theme->exists() ) {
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
if ( !function_exists( 'webinarignition_storefront_renders_wi_funnel_in_native_theme' ) ) {
    function webinarignition_storefront_renders_wi_funnel_in_native_theme() {
        if ( webinarignition_storefront_theme_is_block_theme() ) {
            return true;
        }
        $stylesheet = get_option( 'stylesheet' );
        $template = get_option( 'template' );
        $stylesheet = ( is_string( $stylesheet ) ? strtolower( sanitize_key( $stylesheet ) ) : '' );
        $template = ( is_string( $template ) ? strtolower( sanitize_key( $template ) ) : '' );
        foreach ( array($stylesheet, $template) as $s ) {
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
            if ( '' !== $e && ($e === $stylesheet || $e === $template) ) {
                return true;
            }
        }
        return false;
    }

}
/**
 * Wide width of the active theme (TT5: 1340px). The WI registration template sets this value as
 * BOTH contentSize and wideSize, so the editor's "None" is labelled "Max 1340px wide" and
 * rows/columns/text start out wide. Text measure is the theme's own; no CSS width mechanic.
 *
 * wp_get_global_settings( array( 'layout', 'wideSize' ) ) returns the whole settings array on
 * themes without a wideSize — hence the is_string() guard (that shape caused the earlier array bug).
 *
 * @return string A CSS length ("1340px"); falls back to the WordPress default wideSize.
 */
if ( !function_exists( 'wi_get_theme_wide_size' ) ) {
    function wi_get_theme_wide_size() {
        $wide = '';
        if ( function_exists( 'wp_get_global_settings' ) ) {
            $candidate = wp_get_global_settings( array('layout', 'wideSize') );
            if ( is_string( $candidate ) ) {
                $wide = trim( $candidate );
            }
        }
        if ( '' === $wide && class_exists( 'WP_Theme_JSON_Resolver' ) ) {
            $data = WP_Theme_JSON_Resolver::get_theme_data();
            if ( $data && is_callable( array($data, 'get_settings') ) ) {
                $settings = $data->get_settings();
                $wide = ( isset( $settings['layout']['wideSize'] ) ? trim( (string) $settings['layout']['wideSize'] ) : '' );
            }
        }
        if ( '' === $wide || !preg_match( '~^\\d*\\.?\\d+(px|rem|em|vw|%|ch)$~', $wide ) ) {
            $wide = '1340px';
        }
        return $wide;
    }

}
/**
 * Default block markup for page-webinar-registration (file + DB wp_template).
 *
 * Two layout nodes (main shell, post-content) are seeded as bare {"type":"constrained"} and then
 * rewritten to the theme's wide pair (contentSize = wideSize = theme wideSize) — so Gutenberg "None"
 * already means the wide landing width. The footer group stays layout "default", exactly as it is in
 * the stored template, so seed and repair agree on the same three nodes.
 *
 * When the page body uses a two-column “video | form” row (often `.wi-register-page-wrapper`),
 * Site Editor: use the **same** horizontal padding on **both** columns (e.g. preset `spacing--40`) so the
 * green card gutter left of the video matches the gutter right of the form. Plugin CSS (#A095) enforces
 * the same inset when the row has `#signup` + video or `.wi-register-page-wrapper` + `.wi-sc-hosted` columns.
 *
 * @return string
 */
function webinarignition_get_block_page_webinar_registration_markup() {
    $markup = '<!-- wp:group {"tagName":"main","style":{"spacing":{"margin":{"top":"0"},"padding":{"right":"var:preset|spacing|30","left":"var:preset|spacing|30"}}},"layout":{"type":"constrained"}} -->
<main class="wp-block-group" style="margin-top:0;padding-right:var(--wp--preset--spacing--30);padding-left:var(--wp--preset--spacing--30)"><!-- wp:post-content {"align":"full","style":{"spacing":{"blockGap":"0","padding":{"top":"0","bottom":"var:preset|spacing|30"}}},"layout":{"type":"constrained"}} /-->
<!-- wp:group {"style":{"spacing":{"padding":{"top":"0","bottom":"var:preset|spacing|30"}}},"layout":{"type":"default"}} -->
<div class="wp-block-group" style="padding-top:0;padding-bottom:var(--wp--preset--spacing--30)"><!-- wp:shortcode -->
[webinarignition_footer]
<!-- /wp:shortcode --></div>
<!-- /wp:group --></main>
<!-- /wp:group -->';
    // Layout: contentSize = wideSize = theme wideSize (TT5 1340px) on the two constrained nodes above
    // (main shell + post-content). The footer group above stays "default" — same as the stored template.
    $wide = wi_get_theme_wide_size();
    $layout = '{"type":"constrained","contentSize":"' . $wide . '","wideSize":"' . $wide . '"}';
    return str_replace( '{"type":"constrained"}', $layout, $markup );
}

/**
 * Default block markup for a dedicated thank-you page — same method as the registration templates:
 * textfree inline shortcodes for dynamic data (join link, date/time, host, session, countdown, calendar
 * buttons), plain editable Gutenberg text for headline/greeting/hints. Function stays in the shortcode,
 * words are directly editable in the block editor.
 *
 * Existing [webinarignition_ty_all] pages are untouched — this markup only seeds brand-new empty TY pages
 * (see wi_ty_ensure_default_gutenberg_thankyou_content()).
 *
 * @return string
 */
function webinarignition_get_ty_default_page_markup() {
    /*
     * Footer lives in the shared FSE template (page-webinar-registration) after post content.
     * Including [webinarignition_footer] here duplicated the global footer on native TY pages.
     */
    return '<!-- wp:group {"tagName":"main","style":{"spacing":{"margin":{"top":"0"},"padding":{"right":"var:preset|spacing|30","left":"var:preset|spacing|30"}}},"layout":{"type":"constrained"}} -->
<main class="wp-block-group" style="margin-top:0;padding-right:var(--wp--preset--spacing--30);padding-left:var(--wp--preset--spacing--30)">

<!-- wp:shortcode -->
[webinarignition_ty_banner]
<!-- /wp:shortcode -->

<!-- wp:heading {"level":2} -->
<h2 class="wp-block-heading">[wi_label key="registered"]</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>[wi_label key="everything"]</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p><strong>[wi_label key="session"]</strong> [webinarignition_ty_ticket_webinar_inline]</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p><strong>[wi_label key="date"]</strong> [webinarignition_ty_date_time_inline] ([webinarignition_ty_timezone_inline])</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p><strong>[wi_label key="host"]</strong> [webinarignition_ty_ticket_host_inline]</p>
<!-- /wp:paragraph -->

<!-- wp:shortcode -->
[webinarignition_ty_countdown_compact]
<!-- /wp:shortcode -->

<!-- wp:shortcode -->
[webinarignition_ty_preview_notice]
<!-- /wp:shortcode -->

<!-- wp:shortcode -->
[webinarignition_ty_message_area]
<!-- /wp:shortcode -->

<!-- wp:paragraph -->
<p>[wi_label key="join_link"] [webinarignition_ty_webinar_url_inline]</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p>[wi_label key="bookmark"]</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p>[wi_label key="calendar_hint"]</p>
<!-- /wp:paragraph -->

<!-- wp:shortcode -->
[webinarignition_ty_calendar_google_inline] [webinarignition_ty_calendar_outlook_inline]
<!-- /wp:shortcode -->

<!-- wp:shortcode -->
[webinarignition_ty_sms_reminder_compact]
<!-- /wp:shortcode -->

<!-- wp:shortcode -->
[webinarignition_ty_share_gift_compact]
<!-- /wp:shortcode -->

</main>
<!-- /wp:group -->';
}

if ( !function_exists( 'wi_ty_ensure_default_gutenberg_thankyou_content' ) ) {
    /**
     * Seed default block markup on a new empty thank-you page (GB thank-you shell, not legacy HC-only).
     * Safe to call from admin AJAX (wi-router is loaded before this file).
     *
     * @param int $page_id     WordPress page id.
     * @param int $campaign_id WebinarIgnition campaign id.
     * @return void
     */
    function wi_ty_ensure_default_gutenberg_thankyou_content(  $page_id, $campaign_id  ) {
        $page_id = (int) $page_id;
        $campaign_id = (int) $campaign_id;
        if ( $page_id <= 0 || $campaign_id <= 0 ) {
            return;
        }
        if ( !function_exists( 'wi_get_thankyou_shell_page_mode' ) ) {
            return;
        }
        $shell_mode = wi_get_thankyou_shell_page_mode( $campaign_id );
        $use_gb_ty = 'gutenberg' === $shell_mode || function_exists( 'wi_is_gb_sc_mode' ) && wi_is_gb_sc_mode( $shell_mode );
        if ( !$use_gb_ty ) {
            return;
        }
        $post = get_post( $page_id );
        if ( !$post instanceof WP_Post ) {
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
        wp_update_post( array(
            'ID'           => $page_id,
            'post_content' => webinarignition_get_ty_default_page_markup(),
        ) );
    }

}
if ( !function_exists( 'wi_live_over_get_grid_settings_admin_url' ) ) {
    /**
     * Admin URL for Grid settings (premium plus: wig-shortcode; otherwise upsell page).
     * Same license/menu rules as inc/block-editor-theme-override.php wi_grid FAB gear link.
     *
     * @return string
     */
    function wi_live_over_get_grid_settings_admin_url() {
        $has_grid = false;
        if ( function_exists( 'webinarignition_fs' ) ) {
        }
        return admin_url( ( $has_grid ? 'admin.php?page=wig-shortcode' : 'admin.php?page=webinarignition_grid' ) );
    }

}
if ( !function_exists( 'wi_live_over_get_published_webinar_ids_for_admin_grid' ) ) {
    /**
     * Comma-separated published campaign IDs for admin-only sample grid on closed pages.
     *
     * @param int $limit Max IDs.
     * @return string e.g. "7,8" or empty.
     */
    function wi_live_over_get_published_webinar_ids_for_admin_grid(  $limit = 3  ) {
        global $wpdb;
        static $memo = array();
        $limit = max( 1, min( 3, (int) $limit ) );
        if ( isset( $memo[$limit] ) ) {
            return $memo[$limit];
        }
        if ( !class_exists( 'WebinarignitionManager' ) ) {
            $memo[$limit] = '';
            return '';
        }
        $table = $wpdb->prefix . 'webinarignition';
        // Cap candidates: seed only needs a few published IDs, not a full table scan each call.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $candidates = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$table} ORDER BY ID DESC LIMIT %d", max( 20, $limit * 10 ) ) );
        if ( empty( $candidates ) || !is_array( $candidates ) ) {
            $memo[$limit] = '';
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
        $memo[$limit] = implode( ',', $published );
        return $memo[$limit];
    }

}
if ( !function_exists( 'wi_live_over_get_default_page_markup' ) ) {
    /**
     * Default Gutenberg blocks for the live "webinar over" page (English source — Loco / webinar_lang at seed).
     *
     * @return string Block markup for post_content.
     */
    function wi_live_over_get_default_page_markup() {
        $heading = esc_html__( 'Webinar is over', 'webinar-ignition' );
        $home_label = esc_html__( 'Home', 'webinar-ignition' );
        $home_url = esc_url( home_url( '/' ) );
        $ideas_title = esc_html__( 'Ideas for this page:', 'webinar-ignition' );
        $idea_reg = esc_html__( 'Show next registration form with video. So with one click they can register.', 'webinar-ignition' );
        $idea_grid = esc_html__( 'Show webinars in Grid view', 'webinar-ignition' );
        $grid_ids = ( function_exists( 'wi_live_over_get_published_webinar_ids_for_admin_grid' ) ? wi_live_over_get_published_webinar_ids_for_admin_grid( 3 ) : '' );
        $grid_block = '';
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
<div class="wp-block-group wi-live-over-body"><!-- wp:buttons {"className":"wi-live-over-home","layout":{"type":"flex","justifyContent":"center"}} -->
<div class="wp-block-buttons wi-live-over-home"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . $home_url . '">' . $home_label . '</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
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
if ( !function_exists( 'wi_live_over_get_closed_page_template_name' ) ) {
    /**
     * FSE template for native closed pages (same shell as registration / thank-you).
     *
     * @return string
     */
    function wi_live_over_get_closed_page_template_name() {
        return ( function_exists( 'webinarignition_get_registration_template_name' ) ? webinarignition_get_registration_template_name() : 'twentytwentyfive//page-webinar-registration' );
    }

}
if ( !function_exists( 'wi_live_over_closed_page_needs_default_content' ) ) {
    /**
     * @param int $page_id Page id.
     * @return bool
     */
    function wi_live_over_closed_page_needs_default_content(  $page_id  ) {
        $page_id = (int) $page_id;
        if ( $page_id <= 0 ) {
            return false;
        }
        $post = get_post( $page_id );
        if ( !$post instanceof WP_Post ) {
            return false;
        }
        $raw = (string) $post->post_content;
        if ( function_exists( 'has_blocks' ) && has_blocks( $raw ) ) {
            return false;
        }
        return '' === trim( wp_strip_all_tags( $raw ) );
    }

}
if ( !function_exists( 'wi_live_over_page_has_legacy_admin_hint' ) ) {
    /**
     * True when the page still has the first default admin-hint copy (v1 seed).
     *
     * @param int $page_id Page id.
     * @return bool
     */
    function wi_live_over_page_has_legacy_admin_hint(  $page_id  ) {
        $post = get_post( (int) $page_id );
        if ( !$post instanceof WP_Post ) {
            return false;
        }
        return false !== strpos( (string) $post->post_content, 'Admin only (hidden from participants)' );
    }

}
if ( !function_exists( 'wi_live_over_admin_grid_needs_wide_layout' ) ) {
    /**
     * @param int $page_id Page id.
     * @return bool
     */
    function wi_live_over_admin_grid_needs_wide_layout(  $page_id  ) {
        $raw = (string) get_post_field( 'post_content', (int) $page_id );
        return false !== strpos( $raw, 'admin_only' ) && false !== strpos( $raw, 'breakout="0"' );
    }

}
if ( !function_exists( 'wi_live_over_admin_grid_has_too_many_ids' ) ) {
    /**
     * @param int $page_id Page id.
     * @return bool
     */
    function wi_live_over_admin_grid_has_too_many_ids(  $page_id  ) {
        $raw = (string) get_post_field( 'post_content', (int) $page_id );
        if ( !preg_match( '/\\[\\s*wi_grid[^\\]]*\\bids\\s*=\\s*["\']([^"\']+)/i', $raw, $m ) ) {
            return false;
        }
        $ids = array_filter( array_map( 'trim', explode( ',', $m[1] ) ) );
        return count( $ids ) > 3;
    }

}
if ( !function_exists( 'wi_live_over_page_needs_v6_admin_layout' ) ) {
    /**
     * True when closed page still has placeholder grid, old copy order, or no admin-only grid.
     *
     * @param int $page_id Page id.
     * @return bool
     */
    function wi_live_over_page_needs_v6_admin_layout(  $page_id  ) {
        $post = get_post( (int) $page_id );
        if ( !$post instanceof WP_Post ) {
            return false;
        }
        $raw = (string) $post->post_content;
        if ( preg_match( '/\\[\\s*wi_grid[^\\]]*\\bplaceholder\\s*=\\s*["\']?(?:1|true|yes)["\']?/i', $raw ) ) {
            return true;
        }
        if ( false !== strpos( $raw, 'show webinars in' ) ) {
            return true;
        }
        if ( false === strpos( $raw, 'wi-live-over-admin-only' ) ) {
            return true;
        }
        if ( !preg_match( '/\\[\\s*wi_grid[^\\]]*\\badmin_only\\s*=\\s*["\']?(?:1|true|yes)["\']?/i', $raw ) ) {
            return true;
        }
        if ( false !== preg_match( '/<li>[^<]*Show next registration form[^<]*<\\/li>\\s*<li>[^<]*(?:show|Show) webinars in/i', $raw ) ) {
            return false;
        }
        if ( false !== preg_match( '/<li>[^<]*(?:show|Show) webinars in[^<]*<\\/li>\\s*<li>[^<]*Show next registration form/i', $raw ) ) {
            return true;
        }
        return false;
    }

}
if ( !function_exists( 'wi_live_over_page_needs_v7_wide_align' ) ) {
    /**
     * True when admin-only block is still narrow (no theme wide / alignwide).
     *
     * @param int $page_id Page id.
     * @return bool
     */
    function wi_live_over_page_needs_v7_wide_align(  $page_id  ) {
        $raw = (string) get_post_field( 'post_content', (int) $page_id );
        if ( false === strpos( $raw, 'wi-live-over-admin-only' ) ) {
            return false;
        }
        if ( false !== strpos( $raw, 'alignwide wi-live-over-admin-only' ) ) {
            return false;
        }
        if ( preg_match( '/"className"\\s*:\\s*"wi-live-over-admin-only"[^}]*"align"\\s*:\\s*"wide"/', $raw ) ) {
            return false;
        }
        if ( preg_match( '/"align"\\s*:\\s*"wide"[^}]*"className"\\s*:\\s*"wi-live-over-admin-only"/', $raw ) ) {
            return false;
        }
        return true;
    }

}
if ( !function_exists( 'wi_live_over_page_needs_v8_home_button' ) ) {
    /**
     * True when closed page has the body group, no Home button yet, and the body group is still empty.
     *
     * @param int $page_id Page id.
     * @return bool
     */
    function wi_live_over_page_needs_v8_home_button(  $page_id  ) {
        $raw = (string) get_post_field( 'post_content', (int) $page_id );
        if ( false === strpos( $raw, 'wi-live-over-body' ) ) {
            return false;
        }
        if ( false !== strpos( $raw, 'wi-live-over-home' ) ) {
            return false;
        }
        return (bool) preg_match( '/<div class="wp-block-group wi-live-over-body">\\s*<\\/div>/', $raw );
    }

}
if ( !function_exists( 'wi_live_over_page_needs_grid_link_refresh' ) ) {
    /**
     * True when factory list still has placeholder copy or no Grid settings admin link.
     *
     * @param int $page_id Page id.
     * @return bool
     */
    function wi_live_over_page_needs_grid_link_refresh(  $page_id  ) {
        $post = get_post( (int) $page_id );
        if ( !$post instanceof WP_Post ) {
            return false;
        }
        $raw = (string) $post->post_content;
        if ( false !== strpos( $raw, 'blank link to menu item' ) ) {
            return true;
        }
        // Modern default (v7+) ships wi_grid shortcode without Grid settings admin href.
        // Requiring page=wig-shortcode / webinarignition_grid rewrote the page on every editor load.
        if ( false !== strpos( $raw, 'wi-live-over-shell' ) || false !== strpos( $raw, '[wi_grid' ) ) {
            return false;
        }
        if ( false === strpos( $raw, 'wi-live-over-admin-only' ) ) {
            return false;
        }
        $has_grid_href = false !== strpos( $raw, 'page=wig-shortcode' ) || false !== strpos( $raw, 'page=webinarignition_grid' );
        if ( !$has_grid_href ) {
            return true;
        }
        if ( false !== strpos( $raw, '>Grid view</a>' ) && false === strpos( $raw, 'target="_blank"' ) ) {
            return true;
        }
        return false;
    }

}
if ( !function_exists( 'wi_live_over_page_has_footer_shortcode_in_content' ) ) {
    /**
     * True when post_content still embeds [webinarignition_footer] (duplicate of template footer).
     *
     * @param int $page_id Page id.
     * @return bool
     */
    function wi_live_over_page_has_footer_shortcode_in_content(  $page_id  ) {
        $post = get_post( (int) $page_id );
        if ( !$post instanceof WP_Post ) {
            return false;
        }
        return false !== strpos( (string) $post->post_content, '[webinarignition_footer]' );
    }

}
if ( !function_exists( 'wi_live_over_strip_footer_from_post_content' ) ) {
    /**
     * Remove in-page [webinarignition_footer] — canonical footer is in page-webinar-registration template only.
     *
     * @param string $content post_content.
     * @return string
     */
    function wi_live_over_strip_footer_from_post_content(  $content  ) {
        $content = (string) $content;
        if ( '' === $content || false === strpos( $content, 'webinarignition_footer' ) ) {
            return $content;
        }
        $content = preg_replace( '/<!--\\s*wp:shortcode\\s*[^>]*-->\\s*\\[\\s*webinarignition_footer[^\\]]*\\]\\s*<!--\\s*\\/wp:shortcode\\s*-->/is', '', $content );
        $content = preg_replace( '/\\[\\s*webinarignition_footer[^\\]]*\\]/i', '', $content );
        return trim( $content );
    }

}
if ( !function_exists( 'wi_live_over_seed_closed_page_defaults_once' ) ) {
    /**
     * Seed translatable default content + page template once; never overwrite admin edits.
     *
     * @param int    $page_id      Page id.
     * @param int    $campaign_id  Campaign id.
     * @param object $webinar_data Webinar object.
     * @return void
     */
    function wi_live_over_seed_closed_page_defaults_once(  $page_id, $campaign_id, $webinar_data  ) {
        $page_id = (int) $page_id;
        $campaign_id = (int) $campaign_id;
        if ( $page_id <= 0 || $campaign_id <= 0 || !is_object( $webinar_data ) ) {
            return;
        }
        $defaults_ver = (int) get_post_meta( $page_id, 'webinarignition_live_over_defaults_version', true );
        $legacy_hint = function_exists( 'wi_live_over_page_has_legacy_admin_hint' ) && wi_live_over_page_has_legacy_admin_hint( $page_id );
        $footer_in_page = function_exists( 'wi_live_over_page_has_footer_shortcode_in_content' ) && wi_live_over_page_has_footer_shortcode_in_content( $page_id );
        $grid_refresh = function_exists( 'wi_live_over_page_needs_grid_link_refresh' ) && wi_live_over_page_needs_grid_link_refresh( $page_id );
        $layout_refresh = function_exists( 'wi_live_over_page_needs_v6_admin_layout' ) && wi_live_over_page_needs_v6_admin_layout( $page_id ) || function_exists( 'wi_live_over_admin_grid_has_too_many_ids' ) && wi_live_over_admin_grid_has_too_many_ids( $page_id ) || function_exists( 'wi_live_over_admin_grid_needs_wide_layout' ) && wi_live_over_admin_grid_needs_wide_layout( $page_id ) || function_exists( 'wi_live_over_page_needs_v7_wide_align' ) && wi_live_over_page_needs_v7_wide_align( $page_id ) || function_exists( 'wi_live_over_page_needs_v8_home_button' ) && wi_live_over_page_needs_v8_home_button( $page_id );
        if ( 'yes' === (string) get_post_meta( $page_id, 'webinarignition_live_over_defaults_seeded', true ) && $defaults_ver >= 8 && !$legacy_hint && !$footer_in_page && !$grid_refresh && !$layout_refresh ) {
            return;
        }
        if ( class_exists( 'WebinarignitionManager' ) && method_exists( 'WebinarignitionManager', 'webinarignition_set_locale' ) ) {
            WebinarignitionManager::webinarignition_set_locale( $webinar_data );
        }
        $update = array(
            'ID' => $page_id,
        );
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
        if ( class_exists( 'WebinarIgnition_Theme_Manager' ) && is_callable( array('WebinarIgnition_Theme_Manager', 'ensure_template_in_db') ) ) {
            WebinarIgnition_Theme_Manager::ensure_template_in_db();
        }
        update_post_meta( $page_id, 'webinarignition_live_over_defaults_seeded', 'yes' );
        update_post_meta( $page_id, 'webinarignition_live_over_defaults_version', '8' );
    }

}
if ( !function_exists( 'wi_live_over_persist_closed_page_id' ) ) {
    /**
     * @param int $campaign_id Campaign id.
     * @param int $page_id     Closed page id.
     * @return void
     */
    function wi_live_over_persist_closed_page_id(  $campaign_id, $page_id  ) {
        $campaign_id = absint( $campaign_id );
        $page_id = absint( $page_id );
        if ( $campaign_id < 1 || $page_id < 1 ) {
            return;
        }
        $opt = get_option( 'webinarignition_campaign_' . $campaign_id );
        if ( !is_object( $opt ) ) {
            return;
        }
        if ( !empty( $opt->custom_closed_page ) && (int) $opt->custom_closed_page === $page_id ) {
            return;
        }
        $opt->custom_closed_page = (string) $page_id;
        update_option( 'webinarignition_campaign_' . $campaign_id, $opt );
    }

}
if ( !function_exists( 'wi_live_over_ensure_default_gutenberg_closed_content' ) ) {
    /**
     * @deprecated 4.11.95 Use wi_live_over_seed_closed_page_defaults_once().
     * @param int $page_id     Page id.
     * @param int $campaign_id Campaign id.
     * @return void
     */
    function wi_live_over_ensure_default_gutenberg_closed_content(  $page_id, $campaign_id  ) {
        $wd = ( class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id ) : null );
        if ( is_object( $wd ) && function_exists( 'wi_live_over_seed_closed_page_defaults_once' ) ) {
            wi_live_over_seed_closed_page_defaults_once( (int) $page_id, (int) $campaign_id, $wd );
        }
    }

}
if ( !function_exists( 'wi_live_over_ensure_closed_wp_page' ) ) {
    /**
     * Create or link the Gutenberg closed page. Default content/template seeded once only.
     *
     * @param int         $campaign_id  Campaign id.
     * @param object|null $webinar_data Optional webinar object.
     * @return int Page id or 0.
     */
    function wi_live_over_ensure_closed_wp_page(  $campaign_id, $webinar_data = null  ) {
        $campaign_id = absint( $campaign_id );
        if ( $campaign_id < 1 ) {
            return 0;
        }
        if ( !is_object( $webinar_data ) && class_exists( 'WebinarignitionManager' ) ) {
            $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
        }
        if ( !is_object( $webinar_data ) || !function_exists( 'wi_live_over_applies' ) || !wi_live_over_applies( $webinar_data ) ) {
            return 0;
        }
        $page_id = ( !empty( $webinar_data->custom_closed_page ) ? absint( $webinar_data->custom_closed_page ) : 0 );
        if ( $page_id > 0 && 'page' !== get_post_type( $page_id ) ) {
            $page_id = 0;
        }
        if ( $page_id <= 0 ) {
            $existing_closed = get_posts( array(
                'post_type'              => 'page',
                'post_status'            => array('publish', 'draft', 'private'),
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
            ) );
            if ( !empty( $existing_closed[0] ) ) {
                $page_id = (int) $existing_closed[0];
            }
        }
        $is_new = $page_id <= 0;
        if ( $is_new ) {
            if ( class_exists( 'WebinarignitionManager' ) && method_exists( 'WebinarignitionManager', 'webinarignition_set_locale' ) ) {
                WebinarignitionManager::webinarignition_set_locale( $webinar_data );
            }
            $title = '';
            foreach ( array(
                'webinarURLName2',
                'appname',
                'webinar_title',
                'webinar_desc'
            ) as $wi_title_key ) {
                if ( !empty( $webinar_data->{$wi_title_key} ) && is_scalar( $webinar_data->{$wi_title_key} ) ) {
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
            $result = wp_insert_post( array(
                'post_type'    => 'page',
                'post_status'  => 'publish',
                'post_title'   => $page_title,
                'post_name'    => sanitize_title( $title . '-webinar-closed' ),
                'post_content' => wi_live_over_get_default_page_markup(),
                'post_author'  => ( get_current_user_id() ? get_current_user_id() : 1 ),
            ), true );
            if ( is_wp_error( $result ) || empty( $result ) ) {
                return 0;
            }
            $page_id = absint( $result );
        }
        update_post_meta( $page_id, 'webinarignitionx_meta_box_select', $campaign_id );
        update_post_meta( $page_id, 'webinarignitionx_webinar_id', $campaign_id );
        update_post_meta( $page_id, 'webinarignition_live_over_closed_page', 'yes' );
        if ( !get_post_meta( $page_id, '_wi_created_by_wi', true ) ) {
            update_post_meta( $page_id, '_wi_created_by_wi', '1' );
        }
        if ( function_exists( 'wi_get_page_mode' ) ) {
            $_wi_lo_pm = wi_get_page_mode( $campaign_id );
            if ( in_array( (string) $_wi_lo_pm, array('gutenberg', 'gb_sc_custom', 'gb_high_capacity'), true ) ) {
                update_post_meta( $page_id, '_wi_page_mode', (string) $_wi_lo_pm );
            } elseif ( !get_post_meta( $page_id, '_wi_page_mode', true ) ) {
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
    $theme = wp_get_theme();
    $theme_dir = $theme->get_stylesheet_directory();
    $is_block_theme = wp_is_block_theme();
    $expected = ( $is_block_theme ? $theme_dir . '/templates/page-webinar-registration.html' : $theme_dir . '/page-webinar-registration.php' );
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
    if ( $is_block_theme && !file_exists( $template_dir ) ) {
        wp_mkdir_p( $template_dir );
    }
    // Template content for block themes (HTML file)
    $block_template_content = webinarignition_get_block_page_webinar_registration_markup();
    // Template content for classic themes (PHP file)
    $classic_template_content = '<?php
/**
 * Template Name: Landing Page & Webinar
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
    $content = ( $is_block_theme ? $block_template_content : $classic_template_content );
    // Check if file already exists and is the same
    if ( file_exists( $template_file ) ) {
        $existing_content = file_get_contents( $template_file );
        if ( $existing_content === $content ) {
            // Mark template as created in database since file already exists
            update_option( 'webinarignition_registration_template_file_created', true );
            return true;
            // Already exists and is correct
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
 * Canonical webinar slug used for live/replay join (main campaign post or custom_webinar_page).
 *
 * @param int $post_id    Page ID.
 * @param int $webinar_id Campaign id when already known.
 * @return bool
 */
function webinarignition_post_is_canonical_webinar_room_page(  $post_id, $webinar_id = 0  ) {
    $post_id = (int) $post_id;
    if ( $post_id < 1 ) {
        return false;
    }
    if ( get_post_meta( $post_id, 'webinarignition_thank_you_page', true ) ) {
        return false;
    }
    if ( $webinar_id < 1 ) {
        $webinar_id = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
        if ( $webinar_id < 1 ) {
            $webinar_id = (int) get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true );
        }
    }
    if ( $webinar_id < 1 || !class_exists( 'WebinarignitionManager' ) ) {
        return false;
    }
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
    if ( !is_object( $webinar_data ) ) {
        return false;
    }
    $webinar_post_id = (int) WebinarignitionManager::webinarignition_get_webinar_post_id( $webinar_id );
    $wi_webinar_page_id = (int) WebinarignitionManager::webinarignition_get_webinar_page_id( $webinar_data, 'webinar' );
    if ( $wi_webinar_page_id < 1 ) {
        $wi_webinar_page_id = $webinar_post_id;
    }
    return $post_id === $webinar_post_id || $post_id === $wi_webinar_page_id;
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
        if ( !$stylesheet ) {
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
function webinarignition_is_legacy_unprefixed_wi_registration_template(  $current_template  ) {
    if ( !is_string( $current_template ) || '' === $current_template ) {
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
function webinarignition_set_registration_page_template(  $page_id  ) {
    $template_name = webinarignition_get_registration_template_name();
    $result = update_post_meta( $page_id, '_wp_page_template', $template_name );
    // The WI landing template is applied exactly ONCE. From here on the admin owns
    // `_wp_page_template` — including "Default template" / empty — and the auto-fill
    // never touches this page again (see the gate in the ensure function below).
    update_post_meta( $page_id, '_wi_landing_template_applied', '1' );
    if ( $result && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
        error_log( "WebinarIgnition: Set template '{$template_name}' for page {$page_id}" );
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
    }
    return $result !== false;
}

/**
 * Ensure registration pages have the correct template set
 * 
 * @param int $post_id The post ID
 * @param WP_Post $post The post object
 */
function webinarignition_ensure_registration_template(  $post_id, $post = null  ) {
    // Skip autosaves and revisions
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
        return;
    }
    if ( wp_is_post_revision( $post_id ) ) {
        return;
    }
    // Get the post if not provided
    if ( !$post ) {
        $post = get_post( $post_id );
    }
    if ( !$post || $post->post_type !== 'page' ) {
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
    if ( function_exists( 'webinarignition_post_built_with_layout_builder' ) && webinarignition_post_built_with_layout_builder( $post_id ) ) {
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
        $target_template = webinarignition_get_registration_template_name();
        $wrong_prefixed = $current_template !== $target_template && preg_match( '/^[^\\/]+\\/\\/page-webinar-registration$/', $current_template );
        $classic_gb_php = $current_template !== $target_template && function_exists( 'wi_theme_can_render_gb_content' ) && 'classic_gb' === wi_theme_can_render_gb_content() && 'page-webinar-registration.php' === $current_template;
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
 * Fill in the WI landing template when a WI funnel page is saved without one.
 *
 * The wizard creators in callback2.php write `_wp_page_template` themselves; a page inserted by
 * another path (agent/Studio, import, manual attach) can keep an empty / "default" meta, so the
 * page editor shows "Default template" and the page renders with the theme shell. This is the
 * central net for those paths: a WI registration / thank-you / closed page (it carries
 * `webinarignitionx_webinar_id`) that is saved without a template gets the canonical WI landing
 * template.
 *
 * Safety (hart): an empty / "default" meta is the ONLY thing that is ever filled. A template the
 * admin deliberately picked (theme template, Elementor Canvas, …) is never touched. Pages that own
 * their layout on purpose are skipped: real third-party page builders
 * (wi_post_uses_real_third_party_builder()) and high-capacity room pages. A hand-built WI shortcode
 * page (including one carrying `_wi_page_mode = gb_sc_custom` / `webinarignition_has_sc_page`) is NOT
 * a builder page and DOES get the landing template (Weg A, Tobias 2026-09-27).
 *
 * @param int          $post_id Page id.
 * @param WP_Post|null $post    Page object.
 * @return void
 */
function webinarignition_ensure_default_landing_template_on_wi_page(  $post_id, $post = null  ) {
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
        return;
    }
    if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
        return;
    }
    if ( !$post instanceof WP_Post ) {
        $post = get_post( $post_id );
    }
    if ( !$post instanceof WP_Post || 'page' !== $post->post_type ) {
        return;
    }
    $post_id = (int) $post->ID;
    // Only WI funnel pages.
    $webinar_id = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
    if ( $webinar_id < 1 ) {
        return;
    }
    $current_template = (string) get_post_meta( $post_id, '_wp_page_template', true );
    // Migration for pages that already carry the WI landing template from before the applied-once
    // flag existed: mark them applied now, so a later admin choice is never overridden. One-time per
    // page; the WI template is never re-assigned here.
    if ( '' !== $current_template && function_exists( 'webinarignition_is_wi_registration_page_template_meta_value' ) && webinarignition_is_wi_registration_page_template_meta_value( $current_template ) ) {
        update_post_meta( $post_id, '_wi_landing_template_applied', '1' );
        return;
    }
    // Only fill in what is missing — a deliberate admin choice is never overwritten.
    if ( '' !== $current_template && 'default' !== $current_template ) {
        return;
    }
    // High-capacity WI room owns its own template.
    if ( '1' === (string) get_post_meta( $post_id, '_wi_high_capacity_gb_room', true ) ) {
        return;
    }
    // Only a REAL third-party page builder (Elementor, Divi, Oxygen, Thrive, …) owns the layout.
    // wi_post_uses_real_third_party_builder() deliberately ignores the `gb_sc_custom` /
    // `webinarignition_has_sc_page` flags and the "has WI shortcode & not WI-created" heuristic, so a
    // hand-built WI shortcode page still gets the landing template by default (Tobias 2026-09-13:
    // every registration / thank-you / webinar-ended page starts as a landing page; the admin may
    // change it).
    if ( function_exists( 'wi_post_uses_real_third_party_builder' ) && wi_post_uses_real_third_party_builder( $post_id ) ) {
        return;
    }
    if ( function_exists( 'webinarignition_set_registration_page_template' ) ) {
        webinarignition_set_registration_page_template( $post_id );
        // Mark applied here as well, so the once-only guarantee holds independent of the callee.
        update_post_meta( $post_id, '_wi_landing_template_applied', '1' );
    }
}

add_action(
    'save_post_page',
    'webinarignition_ensure_default_landing_template_on_wi_page',
    20,
    2
);
if ( !function_exists( 'webinarignition_rest_ensure_default_landing_template' ) ) {
    /**
     * REST save wrapper: WP_REST_Posts_Controller::handle_template() runs AFTER wp_update_post(),
     * so a REST save with an empty template would otherwise delete the meta that save_post_page just
     * set. This runs on rest_after_insert_page (after handle_template) and re-fills empty / "default".
     *
     * @param WP_Post         $post     Saved post.
     * @param WP_REST_Request $request  Request.
     * @param bool            $creating True on create.
     * @return void
     */
    function webinarignition_rest_ensure_default_landing_template(  $post, $request = null, $creating = false  ) {
        if ( $post instanceof WP_Post ) {
            webinarignition_ensure_default_landing_template_on_wi_page( (int) $post->ID, $post );
        }
    }

}
add_action(
    'rest_after_insert_page',
    'webinarignition_rest_ensure_default_landing_template',
    20,
    3
);
if ( !function_exists( 'webinarignition_keep_applied_landing_template' ) ) {
    /**
     * Hält eine einmal angewandte WI-Landing-Vorlage gegen stilles Leeren (Tobias 2026-09-14):
     * Der Block-Editor sendet beim Speichern gelegentlich template:"" und WP-Core loescht dann
     * _wp_page_template -> die Seite faellt auf "Standardseite" zurueck. Ist die Applied-Marke
     * gesetzt, wird die Vorlage nach einem Save wiederhergestellt. Ein bewusstes Zuruecksetzen
     * ueber das WI-Panel loescht die Marke (wi_builder_panel_restore_pre_landing_template).
     *
     * @param int|WP_Post $post Post-ID oder Objekt.
     * @return void
     */
    function webinarignition_keep_applied_landing_template(  $post  ) {
        $post_id = ( $post instanceof WP_Post ? (int) $post->ID : absint( $post ) );
        if ( $post_id < 1 || 'page' !== get_post_type( $post_id ) ) {
            return;
        }
        // Builder-/Hochkapazitaets-Seiten gehoeren dem Builder bzw. dem HC-Raum — nie uebersteuern.
        if ( '1' === (string) get_post_meta( $post_id, '_wi_high_capacity_gb_room', true ) ) {
            return;
        }
        if ( function_exists( 'wi_post_uses_real_third_party_builder' ) && wi_post_uses_real_third_party_builder( $post_id ) ) {
            return;
        }
        if ( '1' !== (string) get_post_meta( $post_id, '_wi_landing_template_applied', true ) ) {
            return;
        }
        $current = (string) get_post_meta( $post_id, '_wp_page_template', true );
        if ( '' !== $current && 'default' !== $current ) {
            // Eine bewusst gesetzte, NICHT-WI-Vorlage (z. B. Classic-Editor oder direkter Meta-Write)
            // entwaffnet den Schutz, damit er nicht gegen die ausdrueckliche Wahl arbeitet.
            if ( function_exists( 'webinarignition_is_wi_registration_page_template_meta_value' ) && !webinarignition_is_wi_registration_page_template_meta_value( $current ) ) {
                delete_post_meta( $post_id, '_wi_landing_template_applied' );
            }
            return;
        }
        if ( !function_exists( 'webinarignition_get_registration_template_name' ) ) {
            return;
        }
        $restore = (string) webinarignition_get_registration_template_name();
        if ( '' === $restore ) {
            return;
        }
        update_post_meta( $post_id, '_wp_page_template', $restore );
    }

}
add_action(
    'rest_after_insert_page',
    'webinarignition_keep_applied_landing_template',
    30,
    1
);
add_action(
    'save_post_page',
    'webinarignition_keep_applied_landing_template',
    30,
    1
);
if ( !function_exists( 'webinarignition_auto_landing_on_webinar_id_meta' ) ) {
    /**
     * Whenever a page is linked to a campaign (webinarignitionx_webinar_id is written), make sure it
     * starts as a WI landing page. This is the general net for every creation/link path (Studio agent,
     * MCP/CPU kernel, import, manual link) — no per-path code needed. An admin-chosen template is never
     * touched: the fallback only fills empty / "default".
     *
     * @param int    $meta_id    Meta row id.
     * @param int    $object_id  Post id.
     * @param string $meta_key   Meta key.
     * @param mixed  $meta_value Meta value.
     * @return void
     */
    function webinarignition_auto_landing_on_webinar_id_meta(
        $meta_id,
        $object_id,
        $meta_key,
        $meta_value
    ) {
        unset($meta_id, $meta_value);
        if ( 'webinarignitionx_webinar_id' !== (string) $meta_key ) {
            return;
        }
        $object_id = (int) $object_id;
        if ( $object_id < 1 || 'page' !== get_post_type( $object_id ) ) {
            return;
        }
        webinarignition_ensure_default_landing_template_on_wi_page( $object_id );
    }

}
add_action(
    'added_post_meta',
    'webinarignition_auto_landing_on_webinar_id_meta',
    10,
    4
);
add_action(
    'updated_post_meta',
    'webinarignition_auto_landing_on_webinar_id_meta',
    10,
    4
);
/**
 * Filter to set default template when loading registration pages in editor
 * 
 * @param string $template The current template
 * @param int $post_id The post ID
 * @return string The template to use
 */
function webinarignition_default_template_for_registration(  $template, $post_id  ) {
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
    // Same check as webinarignition_post_built_with_layout_builder(), read from the render plan.
    // When the resolver file is missing, $plan stays null and the original inline check runs.
    $plan = ( function_exists( 'wi_page_render_plan' ) ? wi_page_render_plan( (int) $post_id ) : null );
    $plan_builder_any = ( is_array( $plan ) ? !empty( $plan['builder_any'] ) : function_exists( 'webinarignition_post_built_with_layout_builder' ) && webinarignition_post_built_with_layout_builder( $post_id ) );
    if ( $plan_builder_any ) {
        return $template;
    }
    if ( webinarignition_storefront_renders_wi_funnel_in_native_theme() ) {
        $current_template = (string) get_post_meta( $post_id, '_wp_page_template', true );
        $target_template = webinarignition_get_registration_template_name();
        $wrong_prefixed = $current_template !== $target_template && preg_match( '/^[^\\/]+\\/\\/page-webinar-registration$/', $current_template );
        $classic_gb_php = $current_template !== $target_template && function_exists( 'wi_theme_can_render_gb_content' ) && 'classic_gb' === wi_theme_can_render_gb_content() && 'page-webinar-registration.php' === $current_template;
        if ( $wrong_prefixed || $classic_gb_php ) {
            webinarignition_set_registration_page_template( $post_id );
            return $target_template;
        }
        return $template;
    }
    // Get current template
    $current_template = get_post_meta( $post_id, '_wp_page_template', true );
    $target_template = webinarignition_get_registration_template_name();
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
function webinarignition_add_template_to_list(  $templates, $theme = null, $post = null  ) {
    $is_editor_context = is_admin() || defined( 'REST_REQUEST' ) && REST_REQUEST;
    if ( !$is_editor_context ) {
        return $templates;
    }
    $post_id = 0;
    if ( $post instanceof WP_Post ) {
        $post_id = (int) $post->ID;
    }
    if ( !$post_id && isset( $_GET['post'] ) ) {
        $post_id = (int) $_GET['post'];
    } elseif ( !$post_id && isset( $_POST['post_ID'] ) ) {
        $post_id = (int) $_POST['post_ID'];
    }
    if ( !$post_id && !empty( $_SERVER['HTTP_REFERER'] ) ) {
        parse_str( (string) wp_parse_url( (string) $_SERVER['HTTP_REFERER'], PHP_URL_QUERY ), $referer_query );
        if ( !empty( $referer_query['post'] ) ) {
            $post_id = (int) $referer_query['post'];
        }
    }
    if ( !$post_id ) {
        return $templates;
    }
    // Linked funnel pages, or wizard/SC pages before attach (so Gutenberg can save the WI template).
    $webinar_id = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
    $wizard_or_sc = '' !== (string) get_post_meta( $post_id, '_wi_page_builder_editor_choice', true ) || '1' === (string) get_post_meta( $post_id, '_wi_standalone_registration_wizard', true ) || '' !== (string) get_post_meta( $post_id, '_wi_page_mode', true );
    if ( empty( $webinar_id ) && !$wizard_or_sc ) {
        return $templates;
    }
    if ( function_exists( 'webinarignition_page_template_offer_denied_for_active_theme' ) && webinarignition_page_template_offer_denied_for_active_theme() ) {
        return $templates;
    }
    // Always inject the canonical slug for WI pages (classic_gb included). Gutenberg hides the
    // Page → Template control when availableTemplates is empty (#A1132). Duplicate labels from a
    // theme PHP file header + this injection are collapsed by
    // webinarignition_block_editor_dedupe_registration_templates (block_editor_settings_all).
    $template_name = webinarignition_get_registration_template_name();
    $template_label = __( 'Landing Page & Webinar', 'webinar-ignition' );
    $templates[$template_name] = $template_label;
    return $templates;
}

/**
 * True when theme_page_templates is consulted for a page save / REST validation (#A1131).
 *
 * @return bool
 */
function webinarignition_is_theme_page_templates_save_context() {
    if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
        return true;
    }
    $bt = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 24 );
    foreach ( $bt as $frame ) {
        $fn = ( isset( $frame['function'] ) ? (string) $frame['function'] : '' );
        if ( 'wp_insert_post' === $fn || 'wp_update_post' === $fn || 'edit_post' === $fn ) {
            return true;
        }
    }
    return false;
}

/**
 * True when a custom wp_template "page-webinar-registration" exists for the active stylesheet.
 *
 * @param string $stylesheet Optional theme stylesheet. Empty = current.
 * @return bool
 */
function webinarignition_has_custom_registration_wp_template(  $stylesheet = ''  ) {
    $stylesheet = ( is_string( $stylesheet ) ? trim( $stylesheet ) : '' );
    if ( '' === $stylesheet ) {
        $stylesheet = (string) get_stylesheet();
    }
    if ( '' === $stylesheet ) {
        return false;
    }
    $existing = get_posts( array(
        'post_type'      => 'wp_template',
        'post_status'    => 'publish',
        'name'           => 'page-webinar-registration',
        'tax_query'      => array(array(
            'taxonomy' => 'wp_theme',
            'field'    => 'name',
            'terms'    => $stylesheet,
        )),
        'posts_per_page' => 1,
        'fields'         => 'ids',
    ) );
    return !empty( $existing );
}

// Hook into page save to ensure template is set
wi_register_save_surface( array(
    'surfaces' => array('funnel', 'reg', 'ty'),
    'priority' => 20,
    'callback' => 'webinarignition_ensure_registration_template',
) );
// Filter template selection for registration pages
add_filter(
    'page_template',
    'webinarignition_default_template_for_registration',
    10,
    2
);
// Add our template to the available templates list
add_filter(
    'theme_page_templates',
    'webinarignition_add_template_to_list',
    10,
    3
);
/**
 * REST-Guard: normalize WI registration template aliases to the canonical _wp_page_template.
 *
 * classic_gb: add_template_to_list always injects the canonical slug; block_editor dedupe keeps
 * one picker label (#A1132). This hook maps bare/legacy aliases → canonical after a successful save.
 *
 * @param WP_Post         $post    Inserted/updated page.
 * @param WP_REST_Request $request Request object.
 * @return void
 */
function webinarignition_rest_guard_registration_template(  $post, $request  ) {
    if ( !$post instanceof WP_Post || 'page' !== $post->post_type ) {
        return;
    }
    $requested = '';
    if ( $request instanceof WP_REST_Request && isset( $request['template'] ) ) {
        $requested = (string) $request['template'];
    }
    if ( '' === $requested || 'default' === $requested ) {
        return;
    }
    // A deliberately chosen, non-WI template wipes the applied mark, so the once-only landing
    // guard does not fight the admin's explicit choice (Tobias 2026-09-14).
    if ( '' !== $requested && 'default' !== $requested && function_exists( 'webinarignition_is_wi_registration_page_template_meta_value' ) && !webinarignition_is_wi_registration_page_template_meta_value( $requested ) ) {
        delete_post_meta( (int) $post->ID, '_wi_landing_template_applied' );
    }
    // Only act on our own registration-template aliases (bare slug, templates/*.html, .php or any
    // stylesheet//page-webinar-registration); leave every other page template untouched.
    if ( !function_exists( 'webinarignition_is_wi_registration_page_template_meta_value' ) || !webinarignition_is_wi_registration_page_template_meta_value( $requested ) ) {
        return;
    }
    $canonical = webinarignition_get_registration_template_name();
    if ( !is_string( $canonical ) || '' === $canonical ) {
        return;
    }
    if ( (string) get_post_meta( (int) $post->ID, '_wp_page_template', true ) !== $canonical ) {
        update_post_meta( (int) $post->ID, '_wp_page_template', $canonical );
    }
    update_post_meta( (int) $post->ID, '_wi_landing_template_applied', '1' );
}

add_action(
    'rest_after_insert_page',
    'webinarignition_rest_guard_registration_template',
    10,
    2
);
/**
 * REST pre-dispatch: normalize WI registration template aliases to the canonical slug
 * BEFORE WP_REST_Posts_Controller::check_template() validates them.
 *
 * The block editor Template control merges theme_page_templates with the wp_template entity
 * list. On classic_gb themes the entity slug is the bare "page-webinar-registration" while the
 * canonical theme_page_templates slug is "<stylesheet>//page-webinar-registration"; without this
 * mapping the bare entity slug is rejected with "Invalid parameter(s): template" before the
 * rest_after_insert guard can normalize it.
 *
 * @param mixed           $result  Pre-dispatch result (null = continue).
 * @param WP_REST_Server  $server  Server instance.
 * @param WP_REST_Request $request Request object.
 * @return mixed
 */
function webinarignition_rest_pre_dispatch_normalize_registration_template(  $result, $server, $request  ) {
    if ( null !== $result || !$request instanceof WP_REST_Request ) {
        return $result;
    }
    $method = strtoupper( (string) $request->get_method() );
    if ( !in_array( $method, array('POST', 'PUT', 'PATCH'), true ) ) {
        return $result;
    }
    $route = (string) $request->get_route();
    if ( !preg_match( '#^/wp/v2/pages(?:/\\d+)?$#', $route ) ) {
        return $result;
    }
    $template = $request->get_param( 'template' );
    if ( !is_string( $template ) || '' === $template || 'default' === $template ) {
        return $result;
    }
    if ( !function_exists( 'webinarignition_is_wi_registration_page_template_meta_value' ) || !function_exists( 'webinarignition_get_registration_template_name' ) || !webinarignition_is_wi_registration_page_template_meta_value( $template ) ) {
        return $result;
    }
    $canonical = webinarignition_get_registration_template_name();
    if ( is_string( $canonical ) && '' !== $canonical && $template !== $canonical ) {
        $request->set_param( 'template', $canonical );
    }
    return $result;
}

add_filter(
    'rest_pre_dispatch',
    'webinarignition_rest_pre_dispatch_normalize_registration_template',
    10,
    3
);
/**
 * Drop the WI wp_template entity from the page-editor template picker response.
 *
 * The block editor Template control merges getEditorSettings().availableTemplates (which already
 * carries the canonical WI landing template via theme_page_templates) with the wp_template entity
 * list. The entity uses the bare slug "page-webinar-registration", which is not stable on classic
 * themes, so it shows a second, non-working "Landing Page & Webinar" entry. Remove only that entity
 * from the page-editor list; the Site Editor (post_type=wp_template) and the frontend keep it.
 *
 * Block themes (FSE/TT25) are excluded: their page-editor template picker reads EXACTLY this
 * wp_template list and ignores availableTemplates, so dropping the entity there removed the only
 * "Landing Page & Webinar" entry (measured on befreiedeinpotential.com, 2026-09-13: picker showed
 * only the theme's page template). On classic / classic_gb themes the merge still needs the dedupe.
 *
 * @param WP_REST_Response $result  Response.
 * @param WP_REST_Server   $server  Server.
 * @param WP_REST_Request  $request Request.
 * @return WP_REST_Response
 */
function webinarignition_rest_filter_page_editor_templates(  $result, $server, $request  ) {
    if ( !$request instanceof WP_REST_Request || !$result instanceof WP_REST_Response ) {
        return $result;
    }
    if ( 'GET' !== strtoupper( (string) $request->get_method() ) ) {
        return $result;
    }
    if ( '/wp/v2/templates' !== (string) $request->get_route() ) {
        return $result;
    }
    if ( 'page' !== (string) $request->get_param( 'post_type' ) ) {
        return $result;
    }
    if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
        // Block themes: the "Choose a template" grid reads this list in order and hides the template
        // that is currently set. Move the WI landing template to the 3rd slot so it sits in the first
        // row instead of at the very end (Tobias 2026-09-14: a landing-page template is always useful).
        $data = $result->get_data();
        if ( is_array( $data ) ) {
            $result->set_data( webinarignition_move_template_to_position( array_values( $data ), 'page-webinar-registration', 2 ) );
        }
        return $result;
    }
    $data = $result->get_data();
    if ( !is_array( $data ) ) {
        return $result;
    }
    $filtered = array();
    foreach ( $data as $item ) {
        $slug = ( is_array( $item ) && isset( $item['slug'] ) ? (string) $item['slug'] : '' );
        if ( 'page-webinar-registration' === $slug ) {
            continue;
        }
        $filtered[] = $item;
    }
    if ( count( $filtered ) !== count( $data ) ) {
        $result->set_data( array_values( $filtered ) );
    }
    return $result;
}

add_filter(
    'rest_post_dispatch',
    'webinarignition_rest_filter_page_editor_templates',
    10,
    3
);
if ( !function_exists( 'webinarignition_move_template_to_position' ) ) {
    /**
     * Move one template entry (matched by REST `slug`) to a 0-based position, keeping the rest order.
     *
     * @param array  $items    Template items (each an array with a `slug`).
     * @param string $slug     Slug to move.
     * @param int    $position Target 0-based index.
     * @return array
     */
    function webinarignition_move_template_to_position(  $items, $slug, $position  ) {
        if ( !is_array( $items ) || empty( $items ) ) {
            return $items;
        }
        $position = max( 0, (int) $position );
        $found = null;
        $rest = array();
        foreach ( $items as $item ) {
            $item_slug = ( is_array( $item ) && isset( $item['slug'] ) ? (string) $item['slug'] : '' );
            if ( null === $found && $item_slug === (string) $slug ) {
                $found = $item;
                continue;
            }
            $rest[] = $item;
        }
        if ( null === $found ) {
            return $items;
        }
        $position = min( $position, count( $rest ) );
        array_splice(
            $rest,
            $position,
            0,
            array($found)
        );
        return $rest;
    }

}
/**
 * Collapse duplicate WI landing template picker entries (e.g. DE "Landingpage & Webinar" vs EN
 * "Landing Page & Webinar") into one canonical slug + label (#A1131).
 *
 * @param array $settings Block editor settings.
 * @return array
 */
function webinarignition_block_editor_dedupe_registration_templates(  $settings  ) {
    if ( !is_array( $settings ) || empty( $settings['availableTemplates'] ) || !is_array( $settings['availableTemplates'] ) ) {
        return $settings;
    }
    if ( !function_exists( 'webinarignition_get_registration_template_name' ) || !function_exists( 'webinarignition_is_wi_registration_page_template_meta_value' ) ) {
        return $settings;
    }
    $canonical = webinarignition_get_registration_template_name();
    if ( !is_string( $canonical ) || '' === $canonical ) {
        return $settings;
    }
    $label = __( 'Landing Page & Webinar', 'webinar-ignition' );
    $found = false;
    foreach ( $settings['availableTemplates'] as $slug => $title ) {
        $slug_s = (string) $slug;
        $title_s = ( is_string( $title ) ? $title : '' );
        $is_wi = webinarignition_is_wi_registration_page_template_meta_value( $slug_s );
        $is_dup_title = (bool) preg_match( '/landing\\s*page\\s*&\\s*webinar/i', $title_s ) || (bool) preg_match( '/landingpage\\s*&\\s*webinar/i', $title_s );
        if ( $is_wi || $is_dup_title ) {
            unset($settings['availableTemplates'][$slug]);
            $found = true;
        }
    }
    if ( $found ) {
        $settings['availableTemplates'][$canonical] = $label;
    }
    return $settings;
}

add_filter( 'block_editor_settings_all', 'webinarignition_block_editor_dedupe_registration_templates', 100 );
/**
 * True when this page should get WI landing chrome fixes (body class + header/footer cleanup).
 *
 * Primary trigger: WI landing page template slug (template-as-switch), including classic_gb
 * themes such as Blocksy. gb_sc_custom without that template keeps native site chrome.
 * Fallback (#A1128 P4): `_wi_landing_chrome_on` when Apply succeeded but theme dropped the slug.
 *
 * @param int $post_id Page ID.
 * @return bool
 */
function webinarignition_is_fse_wi_landing_context(  $post_id  ) {
    $post_id = (int) $post_id;
    if ( $post_id <= 0 ) {
        return false;
    }
    // Legacy HCR room pages: not WI registration landing shell.
    if ( '1' === (string) get_post_meta( $post_id, '_wi_high_capacity_gb_room', true ) ) {
        return false;
    }
    if ( false !== strpos( (string) get_page_template_slug( $post_id ), 'page-high-capacity-wi-room' ) ) {
        return false;
    }
    $tpl = (string) get_page_template_slug( $post_id );
    if ( '' === $tpl ) {
        $tpl = (string) get_post_meta( $post_id, '_wp_page_template', true );
    }
    $has_wi_template = ( function_exists( 'webinarignition_is_wi_registration_page_template_meta_value' ) ? webinarignition_is_wi_registration_page_template_meta_value( $tpl ) : $tpl !== '' && false !== strpos( $tpl, 'page-webinar-registration' ) );
    if ( $has_wi_template ) {
        return true;
    }
    // Soft fallback when Blocksy/Site Editor drops the landing template after Apply.
    return '1' === (string) get_post_meta( $post_id, '_wi_landing_chrome_on', true );
}

/**
 * Body class for FSE registration landings (scoped CSS: hide theme site title / default post title).
 *
 * @param string[] $classes Body classes.
 * @return string[]
 */
function webinarignition_registration_landing_body_class(  $classes  ) {
    if ( !is_singular( 'page' ) ) {
        return $classes;
    }
    $post_id = get_queried_object_id();
    if ( $post_id <= 0 ) {
        return $classes;
    }
    if ( !webinarignition_is_fse_wi_landing_context( $post_id ) ) {
        return $classes;
    }
    $classes[] = 'wi-wb-registration-landing';
    // Classic/hybrid themes hide theme chrome via CSS; WI append footer must stay visible (FSE prints footer in template).
    if ( !function_exists( 'wp_is_block_theme' ) || !wp_is_block_theme() ) {
        $classes[] = 'wi-landing-css-chrome';
    }
    return $classes;
}

add_filter( 'body_class', 'webinarignition_registration_landing_body_class', 20 );
/**
 * On WI landing template pages, strip theme header/footer chrome (FSE + classic_gb / Blocksy).
 */
function webinarignition_registration_landing_hide_theme_header_noise() {
    if ( is_admin() || !is_singular( 'page' ) ) {
        return;
    }
    $post_id = get_queried_object_id();
    if ( $post_id <= 0 ) {
        return;
    }
    if ( !webinarignition_is_fse_wi_landing_context( $post_id ) ) {
        return;
    }
    // Template fix is meta `stylesheet//page-webinar-registration` (+ wi-template-manager always loaded).
    // Cosmetic: remove domain header; visually skip duplicate WP page title (marketing H1 is in content)
    // using sr-only clipping so no blank band remains (display:none kept layout gap on some themes).
    $css = '
.wi-wb-registration-landing .wp-block-site-title,
.wi-wb-registration-landing .wp-block-site-tagline{display:none!important}
.wi-wb-registration-landing .wp-site-blocks{padding-top:0!important}
.wi-wb-registration-landing main.wp-block-group{margin-top:0!important;padding-top:var(--wp--preset--spacing--30,1.875rem)!important}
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
.wi-wb-registration-landing .wi-webinarignition-footer.wi-registration-global-footer a{color:inherit!important;text-decoration:none!important;text-underline-offset:.12em;white-space:normal!important}
.wi-wb-registration-landing .wi-webinarignition-footer.wi-registration-global-footer a:hover,.wi-wb-registration-landing .wi-webinarignition-footer.wi-registration-global-footer a:focus-visible{text-decoration:underline!important}
/* Landing vertical layout (sticky footer, min viewport height). Deliberately NOT applied to the
   thank-you pages (wi-ty-native / page-thankyou_cp): there the same display:flex on the post
   content turned the alignfull child into a flex item that shrank to content width on mobile
   (measured 390→140→100→60px, #5291). TY keeps the normal theme block layout. */
body.wi-wb-registration-landing:not(.wi-ty-native):not(.page-thankyou_cp) .wp-site-blocks{display:flex!important;flex-direction:column!important;min-height:100dvh;min-height:100vh}
body.wi-wb-registration-landing:not(.wi-ty-native):not(.page-thankyou_cp) main.wp-block-group{flex:1 1 auto;display:flex!important;flex-direction:column!important;min-height:unset!important}
body.wi-wb-registration-landing:not(.wi-ty-native):not(.page-thankyou_cp) .entry-content.wp-block-post-content,body.wi-wb-registration-landing:not(.wi-ty-native):not(.page-thankyou_cp) .wp-block-post-content{flex:1 1 auto;display:flex!important;flex-direction:column!important;min-height:unset!important}
/* Fix (Tobias 2026-09-25): the flex column above turned every CONSTRAINED child that
   carries the theme auto inline margins into a shrink-to-fit flex item (auto margins
   disable align-items:stretch). A Gutenberg Columns/Group child collapsed to min-content
   (measured 50px wide, columns 0px), so the WI shortcodes inside rendered one-word-wide and
   a page built with the shortcodes nested in Group/Row/Columns showed almost nothing.
   width:100% (capped by the theme own max-width) restores the normal constrained width.
   alignfull/alignwide keep their own width rules. */
body.wi-wb-registration-landing:not(.wi-ty-native):not(.page-thankyou_cp) .wp-block-post-content>:where(:not(.alignfull):not(.alignwide):not(.alignleft):not(.alignright):not(.aligncenter)){width:100%!important}
/* #SC-Breite (Tobias 2026-09-25): the WI registration block renders its OWN two-column
   layout (video | form) and needs room to show. On a landing page it gets the theme WIDE
   width — unless it sits inside a Gutenberg Column/Row, where the column width governs
   (so a deliberate 2/3/4-column row is respected, not broken). */
body.wi-wb-registration-landing:not(.wi-ty-native):not(.page-thankyou_cp) .wp-block-post-content .wi-sc-hosted{width:100%;max-width:min(100%,var(--wp--style--global--wide-size,1340px));margin-left:auto;margin-right:auto;box-sizing:border-box}
body.wi-wb-registration-landing:not(.wi-ty-native):not(.page-thankyou_cp) .wp-block-post-content .wp-block-column .wi-sc-hosted{max-width:100%;margin-left:0;margin-right:0}
/* #A1201 (2026-09-27, now a redundant safety net): the WI landing template carries contentSize == wideSize
   (theme wideSize), so Gutenberg "None" and "Wide" already resolve to the SAME wide value there. This rule
   only re-asserts that width for alignwide; it changes nothing for None. Kept as a guard for older stored
   templates that still have contentSize = theme content-size. */
.wi-wb-registration-landing .wp-block-post-content.is-layout-constrained>.alignwide{
width:min(100%,var(--wp--style--global--wide-size,1340px))!important;
max-width:min(100%,var(--wp--style--global--wide-size,1340px))!important;
box-sizing:border-box
}
.wi-wb-registration-landing main>.wp-block-group:last-child{margin-top:auto!important}
body.wi-live-over-page .entry-content .wi-webinarignition-footer,body.wi-live-over-page .wp-block-post-content .wi-webinarignition-footer,body.wi-live-over-page .entry-content>.wp-block-shortcode,body.wi-live-over-page .wp-block-post-content>.wp-block-shortcode{display:none!important}
/* Public view: wp_enqueue_editor/media must not surface admin link/media chrome on funnel landings. */
body.wi-wb-registration-landing #wp-link-wrap,body.wi-wb-registration-landing #wp-link-backdrop,
body.wi-wb-registration-landing .media-modal,body.wi-wb-registration-landing .media-modal-backdrop,
body.wi-wb-registration-landing .mce-fullscreen{position:fixed!important;left:-9999px!important;top:auto!important;width:1px!important;height:1px!important;overflow:hidden!important;clip:rect(0,0,0,0)!important;clip-path:inset(50%)!important;opacity:0!important;pointer-events:none!important}
/* classic_gb / Blocksy: hide theme header + theme footer when Landing Page & Webinar template is active. */
/* Builder/theme chrome on every active theme (hello-elementor, OceanWP, Astra, GeneratePress, Kadence, Storefront, Divi, Bricks, Thrive Theme Builder, Neve, ColorMag). */
body.wi-wb-registration-landing header#header,
body.wi-wb-registration-landing header.ct-header,
body.wi-wb-registration-landing .ct-header,
body.wi-wb-registration-landing [data-header*="type"],
body.wi-wb-registration-landing footer#footer,
body.wi-wb-registration-landing footer.ct-footer,
body.wi-wb-registration-landing .ct-footer,
body.wi-wb-registration-landing #site-header,
body.wi-wb-registration-landing #site-footer,
body.wi-wb-registration-landing .site-header,
body.wi-wb-registration-landing .site-footer,
body.wi-wb-registration-landing #masthead,
body.wi-wb-registration-landing #colophon,
body.wi-wb-registration-landing #top-bar-wrap,
body.wi-wb-registration-landing #main-header,
body.wi-wb-registration-landing #main-footer,
body.wi-wb-registration-landing .et-l--header,
body.wi-wb-registration-landing .et-l--footer,
body.wi-wb-registration-landing #brx-header,
body.wi-wb-registration-landing #brx-footer,
body.wi-wb-registration-landing .thrive-header,
body.wi-wb-registration-landing .thrive-footer,
body.wi-wb-registration-landing #thrive-header,
body.wi-wb-registration-landing #thrive-footer,
body.wi-wb-registration-landing .nv-header,
body.wi-wb-registration-landing .nv-footer,
body.wi-wb-registration-landing .cm-header,
body.wi-wb-registration-landing .cm-footer,
body.wi-wb-registration-landing > header:not(.entry-header):not(.page-header),
body.wi-wb-registration-landing > footer,
body.wi-ty-native.wi-wb-registration-landing header#header,
body.wi-ty-native.wi-wb-registration-landing header.ct-header,
body.wi-ty-native.wi-wb-registration-landing .ct-header,
body.wi-ty-native.wi-wb-registration-landing footer#footer,
body.wi-ty-native.wi-wb-registration-landing footer.ct-footer,
body.wi-ty-native.wi-wb-registration-landing #site-header,
body.wi-ty-native.wi-wb-registration-landing #site-footer,
body.wi-ty-native.wi-wb-registration-landing .site-header,
body.wi-ty-native.wi-wb-registration-landing .site-footer,
body.wi-ty-native.wi-wb-registration-landing #masthead,
body.wi-ty-native.wi-wb-registration-landing #colophon,
body.wi-ty-native.wi-wb-registration-landing #top-bar-wrap,
body.wi-ty-native.wi-wb-registration-landing #main-header,
body.wi-ty-native.wi-wb-registration-landing #main-footer,
body.wi-ty-native.wi-wb-registration-landing .et-l--header,
body.wi-ty-native.wi-wb-registration-landing .et-l--footer,
body.wi-ty-native.wi-wb-registration-landing #brx-header,
body.wi-ty-native.wi-wb-registration-landing #brx-footer,
body.wi-ty-native.wi-wb-registration-landing .thrive-header,
body.wi-ty-native.wi-wb-registration-landing .thrive-footer,
body.wi-ty-native.wi-wb-registration-landing #thrive-header,
body.wi-ty-native.wi-wb-registration-landing #thrive-footer,
body.wi-ty-native.wi-wb-registration-landing .nv-header,
body.wi-ty-native.wi-wb-registration-landing .nv-footer,
body.wi-ty-native.wi-wb-registration-landing .cm-header,
body.wi-ty-native.wi-wb-registration-landing .cm-footer,
body.wi-ty-native.wi-wb-registration-landing > header:not(.entry-header):not(.page-header),
body.wi-ty-native.wi-wb-registration-landing > footer,
body.wi-ty-native.wi-wb-registration-landing .ct-footer{display:none!important;visibility:hidden!important;height:0!important;overflow:hidden!important;margin:0!important;padding:0!important;border:0!important}
/* Blocksy classic_gb: page title band (hero/entry-header) duplicates marketing H1 in content. */
body.wi-wb-registration-landing .hero-section,
body.wi-wb-registration-landing header.entry-header,
body.wi-wb-registration-landing .entry-header .page-title,
body.wi-ty-native.wi-wb-registration-landing .hero-section,
body.wi-ty-native.wi-wb-registration-landing header.entry-header,
body.wi-ty-native.wi-wb-registration-landing .entry-header .page-title{display:none!important;visibility:hidden!important;height:0!important;overflow:hidden!important;margin:0!important;padding:0!important;border:0!important}
';
    /*
     * Oxygen Builder replaces the WordPress theme entirely, so the Landing Page & Webinar template
     * cannot strip the global header/footer — only CSS can. Measured on a live Oxygen 4.9 site
     * (2026-08-05), body children in order: <header class="oxy-header-wrapper … oxy-header">,
     * <div class="ct-inner-content"> (page content), <section class="ct-section"> (footer).
     * Oxygen ships no footer wrapper class, so the footer is addressed structurally — and only as
     * a direct body sibling, so a template that nests Inner Content deeper simply keeps its footer
     * instead of losing content. Gate: never touch a page the host built in Oxygen/Breakdance himself
     * (own ct_builder_* / breakdance document meta); the SC-link variant is used on purpose because
     * webinarignition_post_built_with_layout_builder() is already true for every gb_sc_custom page.
     */
    if ( function_exists( 'webinarignition_post_built_with_layout_builder_excluding_sc_link_meta' ) && !webinarignition_post_built_with_layout_builder_excluding_sc_link_meta( $post_id ) ) {
        $css .= '
body.wi-wb-registration-landing header.oxy-header-wrapper,
body.wi-wb-registration-landing .oxy-header-wrapper,
body.wi-wb-registration-landing header.oxy-header{display:none!important;visibility:hidden!important;height:0!important;overflow:hidden!important;margin:0!important;padding:0!important;border:0!important}
body.wi-wb-registration-landing > .ct-inner-content ~ .ct-section{display:none!important;visibility:hidden!important;height:0!important;overflow:hidden!important;margin:0!important;padding:0!important;border:0!important}
';
    }
    $wi_campaign_id = absint( get_post_meta( $post_id, 'webinarignitionx_webinar_id', true ) );
    if ( !$wi_campaign_id ) {
        $wi_campaign_id = absint( get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true ) );
    }
    // Native GB thank-you: FSE themes still render their template-part footer under post content — hide it so only [webinarignition_footer] shows.
    if ( $wi_campaign_id > 0 && function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( $post_id ) && function_exists( 'wi_ty_native_should_use_gutenberg_shell' ) && function_exists( 'wi_ty_native_post_has_content' ) && wi_ty_native_should_use_gutenberg_shell( $wi_campaign_id ) && wi_ty_native_post_has_content( $post_id ) ) {
        // Last top-level block in .wp-site-blocks is almost always the theme footer (TT5: template-part after <main>).
        $css .= '
body.wi-ty-native .wp-site-blocks > footer.wp-block-template-part,
body.wi-ty-native .wp-site-blocks > footer,
body.wi-ty-native .wp-site-blocks > .wp-block-template-part:last-child,
body.wi-ty-native .wp-site-blocks > *:last-child:not(main){display:none!important}
';
    }
    /* Opt-in / link CTAs: colours come from Site Editor bridge (same --wi-fse-cta-* as gb_sc_custom / wi_sc_form) + webinar-modern.css — do not hardcode legacy green here. */
    wp_register_style(
        'wi-reg-landing-cleanup',
        false,
        array(),
        WEBINARIGNITION_VERSION
    );
    wp_enqueue_style( 'wi-reg-landing-cleanup' );
    wp_add_inline_style( 'wi-reg-landing-cleanup', $css );
}

add_action( 'wp_enqueue_scripts', 'webinarignition_registration_landing_hide_theme_header_noise', 100 );
/**
 * classic_gb (e.g. Blocksy): Landing Page & Webinar sets _wp_page_template but the theme still
 * renders a classic shell. Theme header/footer are CSS-hidden; the FSE template slot that prints
 * [webinarignition_footer] never runs. Append the minimal WI footer after post content.
 *
 * Block themes keep the footer in page-webinar-registration markup (no append).
 *
 * @param string $content Post content HTML.
 * @return string
 */
function webinarignition_append_landing_footer_if_missing(  $content  ) {
    if ( is_admin() || !is_singular( 'page' ) || !in_the_loop() || !is_main_query() ) {
        return $content;
    }
    static $wi_landing_footer_appended = false;
    if ( $wi_landing_footer_appended ) {
        return $content;
    }
    $post_id = (int) get_queried_object_id();
    if ( $post_id <= 0 || !webinarignition_is_fse_wi_landing_context( $post_id ) ) {
        return $content;
    }
    if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
        return $content;
    }
    if ( preg_match( '/\\[\\s*webinarignition_footer(?:\\s+[^\\]]*)?\\]/i', (string) $content ) || false !== strpos( (string) $content, 'wi-webinarignition-footer' ) ) {
        return $content;
    }
    $wi_landing_footer_appended = true;
    $footer_html = do_shortcode( '[webinarignition_footer]' );
    if ( '' === trim( (string) $footer_html ) ) {
        return $content;
    }
    return $content . '<div class="wi-landing-footer-append alignfull">' . $footer_html . '</div>';
}

add_filter( 'the_content', 'webinarignition_append_landing_footer_if_missing', 25 );
/**
 * Whether the block / site editor canvas should get WI landing top-spacing fixes (matches frontend cleanup).
 *
 * @param mixed $editor_context WP_Block_Editor_Context or similar.
 * @return bool
 */
function webinarignition_registration_landing_editor_canvas_needs_top_fix(  $editor_context  ) {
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
    if ( is_admin() && !empty( $_GET['postType'] ) && !empty( $_GET['postId'] ) ) {
        $pt = sanitize_key( wp_unslash( $_GET['postType'] ) );
        $raw = ( isset( $_GET['postId'] ) ? wp_unslash( $_GET['postId'] ) : '' );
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
function webinarignition_registration_landing_block_editor_settings_styles(  $settings, $editor_context  ) {
    if ( !is_array( $settings ) ) {
        return $settings;
    }
    if ( !webinarignition_registration_landing_editor_canvas_needs_top_fix( $editor_context ) ) {
        return $settings;
    }
    // Layout only — no hardcoded text colors (FSE style variations).
    $css = '
.editor-styles-wrapper .wp-site-blocks{padding-top:0!important}
.editor-styles-wrapper main.wp-block-group{margin-top:0!important;padding-top:var(--wp--preset--spacing--30,1.875rem)!important}
.editor-styles-wrapper main .entry-content.wp-block-post-content,
.editor-styles-wrapper main .wp-block-post-content.entry-content,
.editor-styles-wrapper main .wp-block-post-content{padding-top:0!important}
.editor-styles-wrapper :where(.wp-site-blocks) > :first-child{margin-block-start:0!important}
';
    if ( !isset( $settings['styles'] ) || !is_array( $settings['styles'] ) ) {
        $settings['styles'] = array();
    }
    $settings['styles'][] = array(
        'css' => $css,
    );
    return $settings;
}

add_filter(
    'block_editor_settings_all',
    'webinarignition_registration_landing_block_editor_settings_styles',
    25,
    2
);
/**
 * Fix footer group block JSON: "layout" was wrongly nested inside "spacing", so the shortcode block never parsed.
 * Updates DB wp_template for active theme and the theme file if present.
 */
function webinarignition_repair_registration_footer_template_json() {
    $bad = '"padding":{"top":"0","bottom":"var:preset|spacing|30"}},"layout":{"type":"constrained"}}';
    $good = '"padding":{"top":"0","bottom":"var:preset|spacing|30"}}},"layout":{"type":"constrained"}}';
    $theme = get_stylesheet();
    if ( $theme ) {
        $posts = get_posts( array(
            'post_type'      => 'wp_template',
            'post_status'    => array('publish', 'draft'),
            'name'           => 'page-webinar-registration',
            'tax_query'      => array(array(
                'taxonomy' => 'wp_theme',
                'field'    => 'name',
                'terms'    => $theme,
            )),
            'posts_per_page' => 5,
        ) );
        foreach ( $posts as $post ) {
            if ( strpos( (string) $post->post_content, $bad ) === false ) {
                continue;
            }
            wp_update_post( array(
                'ID'           => $post->ID,
                'post_content' => str_replace( $bad, $good, $post->post_content ),
            ) );
        }
    }
    if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
        $path = get_stylesheet_directory() . '/templates/page-webinar-registration.html';
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- One-time block-theme template repair under active stylesheet.
        if ( is_readable( $path ) && is_writable( $path ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents
            $raw = file_get_contents( $path );
            if ( is_string( $raw ) && strpos( $raw, $bad ) !== false ) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
                file_put_contents( $path, str_replace( $bad, $good, $raw ) );
            }
        }
    }
}

/**
 * Rewrite the layout of the WI landing template's OWN template blocks — parsed, not string-matched.
 *
 * Written: a node counts as "unmeasured constrained" when its layout type is "constrained" AND it carries
 * neither contentSize nor wideSize (either order) — that is the state our seed and the stored template are in.
 *
 * Touched:
 *  - every core/post-content block in the template tree. In the stored template it sits one level BELOW
 *    the main group (the main group wraps post-content and the footer group — measured, see the depth
 *    walk in the proof), so a top-level-only walk would never reach it. A template never contains page
 *    content: post-content is self-closing there, so its inner blocks are not part of this tree.
 *  - top-level core/group blocks with that unmeasured constrained layout — that is the main shell.
 *
 * Never touched: any node that already carries its own contentSize or wideSize (the Site Editor host's
 * value, and equally our own wide pair — hence repeat runs are no-ops), the footer group
 * (layout "default"), nested groups, and every other block.
 *
 * @param string $content Template markup (wp_template post_content or theme template file).
 * @param array  $layout  Layout attribute to apply, e.g. array( 'type' => 'constrained', 'contentSize' => '1340px', 'wideSize' => '1340px' ).
 * @return string Rewritten markup, or $content unchanged when nothing needs rewriting.
 */
if ( !function_exists( 'wi_repair_registration_template_layout' ) ) {
    function wi_repair_registration_template_layout(  $content, $layout  ) {
        $content = (string) $content;
        if ( '' === $content || !is_array( $layout ) || !function_exists( 'parse_blocks' ) || !function_exists( 'serialize_blocks' ) ) {
            return $content;
        }
        $blocks = parse_blocks( $content );
        $changed = false;
        /**
         * @param array $list       Block list (by reference so rewritten attrs stick).
         * @param bool  $top_level  True for the template's outermost block list.
         */
        $repair = function ( &$list, $top_level ) use(&$repair, &$changed, $layout) {
            foreach ( $list as &$block ) {
                if ( !is_array( $block ) || empty( $block['blockName'] ) ) {
                    continue;
                    // freeform whitespace between blocks
                }
                $name = $block['blockName'];
                $attrs = ( isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array() );
                $current = ( isset( $attrs['layout'] ) && is_array( $attrs['layout'] ) ? $attrs['layout'] : array() );
                // The host's own measure wins: never overwrite an explicitly set contentSize/wideSize.
                $has_own_measure = isset( $current['contentSize'] ) && '' !== (string) $current['contentSize'] || isset( $current['wideSize'] ) && '' !== (string) $current['wideSize'];
                $is_target = 'core/post-content' === $name || $top_level && 'core/group' === $name;
                if ( $is_target && !$has_own_measure && isset( $current['type'] ) && 'constrained' === $current['type'] ) {
                    $attrs['layout'] = $layout;
                    $block['attrs'] = $attrs;
                    $changed = true;
                }
                if ( !empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
                    $repair( $block['innerBlocks'], false );
                }
            }
            unset($block);
        };
        $repair( $blocks, true );
        return ( $changed ? serialize_blocks( $blocks ) : $content );
    }

}
/**
 * Set the theme-wide layout on the Landing template: contentSize = wideSize = theme wideSize (TT5 1340px).
 * Gutenberg "None" on a WI landing therefore already is the wide width; no CSS width mechanic fills alignwide.
 * Updates DB wp_template for the active theme and the theme file if present.
 *
 * Robust against older stored variants (different padding, footer group with layout "default"):
 * the template is parsed and its own template blocks are rewritten by block type, not by exact strings.
 * Only unmeasured constrained nodes are written (main shell + post-content); the footer group stays
 * "default" and a contentSize/wideSize the host set by hand is never overwritten — not even on the next
 * plugin update, because a node carrying its own measure is left alone (see the helper).
 */
function webinarignition_repair_registration_landing_content_width() {
    $layout = array(
        'type'        => 'constrained',
        'contentSize' => wi_get_theme_wide_size(),
        'wideSize'    => wi_get_theme_wide_size(),
    );
    $theme = get_stylesheet();
    if ( $theme ) {
        $posts = get_posts( array(
            'post_type'      => 'wp_template',
            'post_status'    => array('publish', 'draft'),
            'name'           => 'page-webinar-registration',
            'tax_query'      => array(array(
                'taxonomy' => 'wp_theme',
                'field'    => 'name',
                'terms'    => $theme,
            )),
            'posts_per_page' => 5,
        ) );
        foreach ( $posts as $post ) {
            $raw = (string) $post->post_content;
            if ( $raw === '' ) {
                continue;
            }
            $updated = wi_repair_registration_template_layout( $raw, $layout );
            if ( $updated === $raw ) {
                continue;
            }
            wp_update_post( array(
                'ID'           => $post->ID,
                'post_content' => $updated,
            ) );
        }
    }
    if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
        $path = get_stylesheet_directory() . '/templates/page-webinar-registration.html';
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- One-time block-theme template repair under active stylesheet.
        if ( is_readable( $path ) && is_writable( $path ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents
            $raw = file_get_contents( $path );
            if ( is_string( $raw ) && $raw !== '' ) {
                $updated = wi_repair_registration_template_layout( $raw, $layout );
                if ( $updated !== $raw ) {
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
                    file_put_contents( $path, $updated );
                }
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
        $posts = get_posts( array(
            'post_type'      => 'wp_template',
            'post_status'    => array('publish', 'draft'),
            'name'           => 'page-webinar-registration',
            'tax_query'      => array(array(
                'taxonomy' => 'wp_theme',
                'field'    => 'name',
                'terms'    => $theme,
            )),
            'posts_per_page' => 5,
        ) );
        foreach ( $posts as $post ) {
            $raw = (string) $post->post_content;
            if ( $raw === '' ) {
                continue;
            }
            $new = str_replace( array(
                ',"dimensions":{"minHeight":"97vh"}',
                ',"dimensions":{"minHeight":"100vh"}',
                'style="min-height:100vh;margin-top:0;',
                ' style="min-height:100vh;margin-top:0;'
            ), array(
                '',
                '',
                'style="margin-top:0;',
                ' style="margin-top:0;'
            ), $raw );
            if ( $new !== $raw ) {
                wp_update_post( array(
                    'ID'           => $post->ID,
                    'post_content' => $new,
                ) );
            }
        }
    }
    if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
        $path = get_stylesheet_directory() . '/templates/page-webinar-registration.html';
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- One-time block-theme template repair under active stylesheet.
        if ( is_readable( $path ) && is_writable( $path ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents
            $raw = file_get_contents( $path );
            if ( is_string( $raw ) && $raw !== '' ) {
                $new = str_replace( array(
                    ',"dimensions":{"minHeight":"97vh"}',
                    ',"dimensions":{"minHeight":"100vh"}',
                    'style="min-height:100vh;margin-top:0;',
                    ' style="min-height:100vh;margin-top:0;'
                ), array(
                    '',
                    '',
                    'style="margin-top:0;',
                    ' style="margin-top:0;'
                ), $raw );
                if ( $new !== $raw ) {
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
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
function webinarignition_registration_page_template_meta_needs_fix(  $current  ) {
    $current = (string) $current;
    $target = webinarignition_get_registration_template_name();
    if ( function_exists( 'webinarignition_page_template_offer_denied_for_active_theme' ) && webinarignition_page_template_offer_denied_for_active_theme() ) {
        if ( '' === $current || 'default' === $current ) {
            return false;
        }
        if ( function_exists( 'webinarignition_is_wi_registration_page_template_meta_value' ) && webinarignition_is_wi_registration_page_template_meta_value( $current ) ) {
            return false;
        }
        if ( $current !== $target && preg_match( '/^[^\\/]+\\/\\/page-webinar-registration$/', $current ) ) {
            return false;
        }
        // Do not auto-upgrade generic theme//page (or any other template) toward WI on denylisted themes.
        if ( '' !== $current && preg_match( '/^[^\\/]+\\/\\/page$/', $current ) ) {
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
    if ( '' !== $current && preg_match( '/^[^\\/]+\\/\\/page$/', $current ) ) {
        return false;
    }
    // Older WI builds stored stylesheet//page-webinar-registration; normalize to canonical slug.
    if ( $current !== $target && preg_match( '/^[^\\/]+\\/\\/page-webinar-registration$/', $current ) ) {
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
    if ( is_admin() || !is_singular( 'page' ) ) {
        return;
    }
    if ( !function_exists( 'wp_is_block_theme' ) || !wp_is_block_theme() ) {
        return;
    }
    $post_id = get_queried_object_id();
    if ( $post_id <= 0 ) {
        return;
    }
    if ( '1' === (string) get_post_meta( $post_id, '_wi_high_capacity_gb_room', true ) ) {
        return;
    }
    $is_wi_landing = (bool) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true ) || (bool) get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true ) || (bool) get_post_meta( $post_id, 'webinarignition_has_sc_page', true ) || function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( $post_id );
    if ( !$is_wi_landing ) {
        return;
    }
    // gb_sc_custom pages: the admin controls the template. Never auto-assign or reset here.
    // inject_registration_template() bypasses WI template injection when template = 'default',
    // so native rendering is preserved unless the admin explicitly chose a template.
    // Exception: dedicated thank-you pages always use the shared WI FSE template when meta needs fix.
    if ( function_exists( 'wi_get_page_mode_for_post' ) && function_exists( 'wi_is_gb_sc_mode' ) && function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) ) {
        $_campaign_id = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
        if ( !wi_is_wi_dedicated_thank_you_wp_page( $post_id ) && wi_is_gb_sc_mode( wi_get_page_mode_for_post( $post_id, $_campaign_id ) ) ) {
            return;
        }
    }
    $current = (string) get_post_meta( $post_id, '_wp_page_template', true );
    if ( !webinarignition_registration_page_template_meta_needs_fix( $current ) ) {
        return;
    }
    $tpl_file = get_stylesheet_directory() . '/templates/page-webinar-registration.html';
    if ( !file_exists( $tpl_file ) && function_exists( 'webinarignition_create_registration_template' ) ) {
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
    if ( !$theme || !function_exists( 'wp_is_block_theme' ) || !wp_is_block_theme() ) {
        return;
    }
    $expected = webinarignition_get_block_page_webinar_registration_markup();
    $posts = get_posts( array(
        'post_type'      => 'wp_template',
        'post_status'    => array('publish', 'draft'),
        'name'           => 'page-webinar-registration',
        'tax_query'      => array(array(
            'taxonomy' => 'wp_theme',
            'field'    => 'name',
            'terms'    => $theme,
        )),
        'posts_per_page' => 10,
    ) );
    foreach ( $posts as $post ) {
        $raw = (string) $post->post_content;
        if ( $raw !== '' && strpos( $raw, '[webinarignition_footer]' ) !== false ) {
            continue;
        }
        wp_update_post( array(
            'ID'           => $post->ID,
            'post_content' => $expected,
        ) );
    }
}

/**
 * Option key for frontend registration template repairs.
 *
 * @return string
 */
function webinarignition_registration_template_frontend_repair_option_key() {
    $theme = ( function_exists( 'get_stylesheet' ) ? (string) get_stylesheet() : '' );
    return 'wi_reg_tpl_frontend_repaired_' . md5( $theme );
}

/**
 * Once per theme/version on WI-managed pages: fix broken footer block JSON in template (DB + file).
 */
function webinarignition_repair_footer_template_json_on_wi_landing() {
    if ( is_admin() || !is_singular( 'page' ) ) {
        return;
    }
    if ( !function_exists( 'wp_is_block_theme' ) || !wp_is_block_theme() ) {
        return;
    }
    $repair_version = ( defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1' );
    $repair_key = webinarignition_registration_template_frontend_repair_option_key();
    if ( (string) get_option( $repair_key, '' ) === (string) $repair_version ) {
        return;
    }
    $post_id = get_queried_object_id();
    if ( $post_id <= 0 ) {
        return;
    }
    $is_wi_landing = (bool) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true ) || (bool) get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true ) || (bool) get_post_meta( $post_id, 'webinarignition_has_sc_page', true ) || function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( $post_id );
    $page_tpl = (string) get_post_meta( $post_id, '_wp_page_template', true );
    $uses_wi_landing_tpl = '' !== $page_tpl && false !== strpos( $page_tpl, 'page-webinar-registration' );
    if ( !$is_wi_landing && !$uses_wi_landing_tpl ) {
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
    webinarignition_repair_registration_landing_content_width();
    update_option( $repair_key, $repair_version, false );
}

if ( !function_exists( 'wi_live_over_filter_insert_post_data_strip_footer' ) ) {
    /**
     * @param array $data    Slashed post data.
     * @param array $postarr Raw post array.
     * @return array
     */
    function wi_live_over_filter_insert_post_data_strip_footer(  $data, $postarr  ) {
        if ( empty( $data['post_type'] ) || 'page' !== $data['post_type'] ) {
            return $data;
        }
        $post_id = ( isset( $postarr['ID'] ) ? (int) $postarr['ID'] : 0 );
        if ( $post_id <= 0 || !function_exists( 'wi_live_over_is_closed_wp_page' ) || !wi_live_over_is_closed_wp_page( $post_id ) ) {
            return $data;
        }
        if ( function_exists( 'wi_live_over_strip_footer_from_post_content' ) ) {
            $data['post_content'] = wi_live_over_strip_footer_from_post_content( $data['post_content'] );
        }
        return $data;
    }

}
add_filter(
    'wp_insert_post_data',
    'wi_live_over_filter_insert_post_data_strip_footer',
    20,
    2
);
if ( !function_exists( 'wi_live_over_strip_footer_when_opening_page_editor' ) ) {
    /**
     * @return void
     */
    function wi_live_over_strip_footer_when_opening_page_editor() {
        if ( !is_admin() || !function_exists( 'get_current_screen' ) ) {
            return;
        }
        $screen = get_current_screen();
        if ( !$screen || 'page' !== $screen->post_type || 'post' !== $screen->base ) {
            return;
        }
        $post_id = ( isset( $_GET['post'] ) ? (int) $_GET['post'] : 0 );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( $post_id <= 0 || !function_exists( 'wi_live_over_is_closed_wp_page' ) || !wi_live_over_is_closed_wp_page( $post_id ) ) {
            return;
        }
        if ( !function_exists( 'wi_live_over_page_has_footer_shortcode_in_content' ) || !wi_live_over_page_has_footer_shortcode_in_content( $post_id ) ) {
            return;
        }
        if ( !current_user_can( 'edit_page', $post_id ) ) {
            return;
        }
        $stripped = wi_live_over_strip_footer_from_post_content( (string) get_post_field( 'post_content', $post_id ) );
        wp_update_post( array(
            'ID'           => $post_id,
            'post_content' => $stripped,
        ) );
    }

}
add_action( 'load-post.php', 'wi_live_over_strip_footer_when_opening_page_editor', 5 );
if ( !function_exists( 'webinarignition_https_template_asset_urls' ) ) {
    /**
     * Existing block pages can contain absolute HTTP URLs copied from older template markup.
     * Keep the repair render-only and scoped to WI template assets to avoid touching user content.
     *
     * @param string $content Page content.
     * @return string
     */
    function webinarignition_https_template_asset_urls(  $content  ) {
        if ( '' === $content || false === strpos( $content, '/templates/template_assets/' ) ) {
            return $content;
        }
        if ( 'https' !== wp_parse_url( home_url( '/' ), PHP_URL_SCHEME ) && !is_ssl() ) {
            return $content;
        }
        $host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
        if ( empty( $host ) ) {
            return $content;
        }
        $pattern = '#http://(' . preg_quote( $host, '#' ) . ')(/wp-content/plugins/(?:webinarignition-premium|webinar-ignition|webinarignition)/templates/template_assets/[^\\s"\'<>]+)#i';
        return preg_replace( $pattern, 'https://$1$2', $content );
    }

}
add_filter( 'the_content', 'webinarignition_https_template_asset_urls', 8 );
add_action( 'wp', 'webinarignition_repair_footer_template_json_on_wi_landing', -1 );
/**
 * Once-only stock backfill: give EXISTING WI funnel pages the WI landing template.
 *
 * Why: the save-time net (webinarignition_ensure_default_landing_template_on_wi_page() plus the
 * `webinarignitionx_webinar_id` meta hook) only reaches pages created, edited or linked AFTER it
 * shipped. A funnel page that already existed before — inserted by an older build, an import or a
 * manual attach — can still sit on an empty / "default" `_wp_page_template` and render with the bare
 * theme shell instead of the WI landing layout. This migration closes that gap for the STOCK.
 *
 * Per page EVERY guard below must hold; otherwise the page is left alone:
 *  - it is a `page` linked to a campaign — `webinarignitionx_webinar_id` or the legacy
 *    `webinarignition_webinar_id`, neither empty nor '0' (a real WI funnel page);
 *  - `_wp_page_template` is empty / "default" / missing — a deliberately picked template
 *    (theme template, Elementor Canvas, …) is NEVER touched;
 *  - it is not a high-capacity room page: neither the legacy `_wi_high_capacity_gb_room` marker, nor
 *    an HC campaign (wi_campaign_is_hc()), nor `_wi_page_mode = gb_high_capacity`;
 *  - no REAL third-party layout builder owns the page (wi_post_uses_real_third_party_builder(), built
 *    on webinarignition_page_full_page_builder_meta() and additionally knowing Avada/Fusion,
 *    Cornerstone and Brizy); the fuzzy "has WI shortcode & not WI-created" / gb_sc_custom signals
 *    never exclude a page;
 *  - the active theme does not deny the WI template offer;
 *  - the page actually carries WI markup ("ohne jedes WI-Markup = keine WI-Seite"): either the
 *    Theme_Manager finds WI shortcodes/blocks in post content or builder storage, or the raw post
 *    content carries the `wp:webinarignition/` block signature / a WI shortcode
 *    (`[wi_webinar_block]`, `[wi_grid]`, `[webinarignition_…]`).
 *
 * Once-only: gated by the option `wi_landing_template_backfill_v3` (set to '1' after a full pass;
 * v1/v2 already ran on staging — v1 blocked the hand-built WI pages, v2 knew no WPBakery/Avada/
 * Cornerstone/Brizy and no HC-campaign guard). Runs only in wp-admin for `manage_options` users and
 * not on AJAX requests; `$force = true` re-runs it. It writes through
 * webinarignition_set_registration_page_template(), which also sets `_wi_landing_template_applied` —
 * the admin keeps the last word afterwards: they may pick any other page template later and neither
 * this backfill nor the save-time net forces the WI template back (reversible).
 *
 * @package WebinarIgnition
 */
if ( !defined( 'WI_LANDING_TEMPLATE_BACKFILL_FLAG' ) ) {
    define( 'WI_LANDING_TEMPLATE_BACKFILL_FLAG', 'wi_landing_template_backfill_v3' );
}
if ( !function_exists( 'wi_post_uses_real_third_party_builder' ) ) {
    /**
     * True only when a REAL third-party page builder owns this page's layout.
     *
     * Built on webinarignition_page_full_page_builder_meta() — the project's newer META view, which
     * already knows Elementor, Divi, Thrive, Beaver, Oxygen, Breakdance, Bricks, WPBakery
     * (`_wpb_vc_js_status`) and OptimizePress 2+3. On top of that this adds the builders the view does
     * not cover yet (Avada/Fusion, Cornerstone, Brizy) so a real builder page is never mistaken for a
     * hand-built WI page.
     *
     * Deliberately WITHOUT the two fuzzy signals of
     * webinarignition_post_built_with_layout_builder_excluding_sc_link_meta():
     *  - `_wi_page_mode = gb_sc_custom` / `webinarignition_has_sc_page = 1` (flags of a linked Custom SC
     *    registration page, not a builder), and
     *  - "has a `[wi_webinar_block]` shortcode and is not `_wi_created_by_wi`" — a heuristic that
     *    mislabelled every hand-built WI shortcode page as builder-owned.
     * Read-only — no meta is written.
     *
     * @param int $post_id Post ID.
     * @return bool
     */
    function wi_post_uses_real_third_party_builder(  $post_id  ) {
        $post_id = (int) $post_id;
        if ( $post_id < 1 ) {
            return false;
        }
        if ( function_exists( 'webinarignition_page_full_page_builder_meta' ) && '' !== (string) webinarignition_page_full_page_builder_meta( $post_id ) ) {
            return true;
        }
        // WPBakery (belt for builds that predate the meta view above).
        $vc_status = (string) get_post_meta( $post_id, '_wpb_vc_js_status', true );
        if ( 'true' === $vc_status || '1' === $vc_status ) {
            return true;
        }
        // Avada / Fusion Builder: `fusion_builder_status = active` is the documented per-page flag.
        foreach ( array('fusion_builder_status', '_fusion_builder_status') as $fusion_key ) {
            if ( 'active' === strtolower( trim( (string) get_post_meta( $post_id, $fusion_key, true ) ) ) ) {
                return true;
            }
        }
        // Cornerstone (X / Pro theme): the layout tree lives in `_cornerstone_data`.
        foreach ( array('_cornerstone_data', '_cornerstone_content') as $cs_key ) {
            $cs = get_post_meta( $post_id, $cs_key, true );
            if ( is_array( $cs ) ) {
                if ( !empty( $cs ) ) {
                    return true;
                }
                continue;
            }
            $cs = trim( (string) $cs );
            if ( '' !== $cs && '[]' !== $cs && '{}' !== $cs ) {
                return true;
            }
        }
        // Brizy: per-page uid (compiled layout data lives next to it).
        foreach ( array('brizy_post_uid', '_brizy_post_uid') as $brizy_key ) {
            $bz = get_post_meta( $post_id, $brizy_key, true );
            if ( ( is_string( $bz ) ? '' !== trim( $bz ) : !empty( $bz ) ) ) {
                return true;
            }
        }
        return false;
    }

}
if ( !function_exists( 'wi_landing_template_backfill_eligible' ) ) {
    /**
     * Whether the stock backfill may give this page the WI landing template.
     *
     * Read-only for post meta — nothing is written here. (The HC check calls wi_campaign_is_hc(),
     * which may refresh the persisted campaign-type OPTION when a genuine re-classification is due;
     * it never writes post meta.) See the block comment above for the full guard list.
     *
     * @param int $post_id Page id.
     * @return bool
     */
    function wi_landing_template_backfill_eligible(  $post_id  ) {
        $post_id = (int) $post_id;
        if ( $post_id < 1 ) {
            return false;
        }
        // 1. A real WI funnel page: a `page` linked to a campaign — either the current
        //    `webinarignitionx_webinar_id` or the legacy `webinarignition_webinar_id`, and neither
        //    empty nor '0'. This is the ONLY place the campaign binding is established: the candidate
        //    query no longer carries it in SQL (that nested OR was the staging performance killer).
        if ( 'page' !== get_post_type( $post_id ) ) {
            return false;
        }
        $campaign_id = 0;
        foreach ( array('webinarignitionx_webinar_id', 'webinarignition_webinar_id') as $id_key ) {
            $candidate = (int) get_post_meta( $post_id, $id_key, true );
            if ( $candidate > 0 ) {
                $campaign_id = $candidate;
                break;
            }
        }
        if ( $campaign_id < 1 ) {
            return false;
        }
        // 2. No deliberate template choice — only empty / "default" / missing is filled.
        $current_template = (string) get_post_meta( $post_id, '_wp_page_template', true );
        if ( '' !== $current_template && 'default' !== $current_template ) {
            return false;
        }
        // 3. A high-capacity room page owns its own template.
        if ( '1' === (string) get_post_meta( $post_id, '_wi_high_capacity_gb_room', true ) ) {
            return false;
        }
        // 3b. HC campaign: `_wi_high_capacity_gb_room` no longer has a writer, so the campaign's
        //     persisted HC type (or the page mode) is the current truth for "this is a room page".
        if ( function_exists( 'wi_campaign_is_hc' ) && wi_campaign_is_hc( $campaign_id ) ) {
            return false;
        }
        if ( 'gb_high_capacity' === (string) get_post_meta( $post_id, '_wi_page_mode', true ) ) {
            return false;
        }
        // 4. A REAL third-party layout builder owns the layout. The fuzzy "has WI shortcode &
        //    not WI-created" and gb_sc_custom / has_sc_page signals are deliberately ignored here —
        //    those are exactly the hand-built WI shortcode pages this stock backfill is meant to reach.
        if ( function_exists( 'wi_post_uses_real_third_party_builder' ) && wi_post_uses_real_third_party_builder( $post_id ) ) {
            return false;
        }
        // 5. The active theme denies the WI template offer.
        if ( function_exists( 'webinarignition_page_template_offer_denied_for_active_theme' ) && webinarignition_page_template_offer_denied_for_active_theme() ) {
            return false;
        }
        // 6. Only pages that actually carry WI markup are WI pages. The Theme_Manager also scans
        //    builder storage (Elementor JSON, Thrive meta, …); the raw-content path uses the project
        //    signature helper (`wp:webinarignition/`, `[webinarignition…]`, `[wi_webinar_block]`) plus
        //    the `[wi_grid]` shortcode it does not cover.
        $has_wi_markup = false;
        if ( class_exists( 'WebinarIgnition_Theme_Manager' ) && is_callable( array('WebinarIgnition_Theme_Manager', 'post_has_wi_shortcode_markup') ) ) {
            $has_wi_markup = (bool) WebinarIgnition_Theme_Manager::post_has_wi_shortcode_markup( $post_id );
        }
        if ( !$has_wi_markup ) {
            $raw_content = (string) get_post_field( 'post_content', $post_id, 'raw' );
            if ( '' !== $raw_content ) {
                $has_wi_markup = function_exists( 'wi_gb_content_has_wi_signature' ) && wi_gb_content_has_wi_signature( $raw_content ) || false !== stripos( $raw_content, 'wp:webinarignition/' ) || (bool) preg_match( '/\\[\\s*(wi_webinar_block|wi_grid)\\b/i', $raw_content ) || (bool) preg_match( '/\\[\\s*webinarignition[a-z0-9_]*/i', $raw_content );
            }
        }
        if ( !$has_wi_markup ) {
            return false;
        }
        return true;
    }

}
if ( !function_exists( 'wi_landing_template_backfill_run' ) ) {
    /**
     * Run the once-only landing-template backfill over existing WI pages.
     *
     * SQL candidates: every published page without a deliberate `_wp_page_template` (missing, '' or
     * 'default') — deliberately minimal, see the comment at the query. The campaign binding plus the
     * builder / HC / theme / WI-markup guards are applied per page in PHP by
     * wi_landing_template_backfill_eligible().
     *
     * @param bool $force Skip the option-flag guard (re-run).
     * @return int Number of pages that received the WI landing template.
     */
    function wi_landing_template_backfill_run(  $force = false  ) {
        if ( !is_admin() || defined( 'DOING_AJAX' ) && DOING_AJAX ) {
            return 0;
        }
        if ( !current_user_can( 'manage_options' ) ) {
            return 0;
        }
        if ( !$force && get_option( WI_LANDING_TEMPLATE_BACKFILL_FLAG ) ) {
            return 0;
        }
        if ( !function_exists( 'webinarignition_set_registration_page_template' ) ) {
            // Flag stays unset so a later admin request re-runs once the writer is available.
            return 0;
        }
        // Candidates: the LIGHTEST possible SQL — all published pages that carry no deliberate
        // `_wp_page_template` (missing, '' or 'default'). The campaign binding is NOT part of the
        // query: the nested OR over the two campaign keys with EXISTS + NOT IN ('' / '0') exploded
        // into five postmeta joins and blew the admin request timeout (measured on staging: a
        // `wp eval` run hit its 240s limit, so the flag was never set). The WI-page / builder / HC /
        // markup decision now happens in PHP, in wi_landing_template_backfill_eligible() — the single
        // place that establishes the campaign binding.
        $page_ids = get_posts( array(
            'post_type'      => 'page',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'meta_query'     => array(
                'relation' => 'OR',
                array(
                    'key'     => '_wp_page_template',
                    'compare' => 'NOT EXISTS',
                ),
                array(
                    'key'     => '_wp_page_template',
                    'value'   => array('', 'default'),
                    'compare' => 'IN',
                ),
            ),
        ) );
        // Cheap insurance against duplicate IDs; with the single-key query there is nothing to
        // de-duplicate in practice.
        $page_ids = array_values( array_unique( array_map( 'intval', (array) $page_ids ) ) );
        $applied = 0;
        foreach ( $page_ids as $page_id ) {
            if ( $page_id < 1 ) {
                continue;
            }
            if ( !wi_landing_template_backfill_eligible( $page_id ) ) {
                continue;
            }
            webinarignition_set_registration_page_template( $page_id );
            $applied++;
        }
        update_option( WI_LANDING_TEMPLATE_BACKFILL_FLAG, '1', false );
        return $applied;
    }

}
add_action( 'admin_init', 'wi_landing_template_backfill_run', 26 );