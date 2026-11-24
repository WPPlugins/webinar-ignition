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
		$post_id     = (int) $post_id;
		$campaign_id = (int) $campaign_id;
		if ( $post_id <= 0 ) {
			return false;
		}
		// #A1133 P1: memo per post (page_link filter fires often in editor). Kept in $GLOBALS, not a
		// function-local static, so wi_live_over_flush_closed_page_memo() below can clear it when
		// the campaign's custom_closed_page changes — a save + read in the same request must see
		// the new value, the same guarantee WebinarignitionManager gives its own campaign-data cache.
		if ( ! isset( $GLOBALS['wi_live_over_closed_page_memo'] ) ) {
			$GLOBALS['wi_live_over_closed_page_memo'] = array();
		}
		$memo     =& $GLOBALS['wi_live_over_closed_page_memo'];
		$memo_key = $post_id . '|' . $campaign_id;
		if ( array_key_exists( $memo_key, $memo ) ) {
			return (bool) $memo[ $memo_key ];
		}
		if ( 'yes' === (string) get_post_meta( $post_id, 'webinarignition_live_over_closed_page', true ) ) {
			$memo[ $memo_key ] = true;
			return true;
		}
		if ( $campaign_id <= 0 ) {
			$campaign_id = wi_live_over_resolve_campaign_id_for_post( $post_id );
		}
		if ( $campaign_id <= 0 || ! class_exists( 'WebinarignitionManager' ) ) {
			$memo[ $memo_key ] = false;
			return false;
		}
		$wd     = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		$result = is_object( $wd ) && ! empty( $wd->custom_closed_page ) && (int) $wd->custom_closed_page === $post_id;
		$memo[ $memo_key ] = $result;
		return $result;
	}
}

if ( ! function_exists( 'wi_live_over_flush_closed_page_memo' ) ) {
	/**
	 * Clear wi_live_over_is_closed_wp_page()'s request memo when the matching campaign option is
	 * written — mirrors WebinarignitionManager::webinarignition_flush_webinar_data_cache().
	 *
	 * @param string $option_name Option name from the triggering hook.
	 * @return void
	 */
	function wi_live_over_flush_closed_page_memo( $option_name ) {
		$option_name = (string) $option_name;
		if ( 0 !== strpos( $option_name, 'webinarignition_campaign_' ) || empty( $GLOBALS['wi_live_over_closed_page_memo'] ) ) {
			return;
		}
		$id     = substr( $option_name, strlen( 'webinarignition_campaign_' ) );
		$prefix = '|' . $id;
		foreach ( array_keys( $GLOBALS['wi_live_over_closed_page_memo'] ) as $memo_key ) {
			if ( substr( (string) $memo_key, -strlen( $prefix ) ) === $prefix ) {
				unset( $GLOBALS['wi_live_over_closed_page_memo'][ $memo_key ] );
			}
		}
	}
}
add_action( 'updated_option', 'wi_live_over_flush_closed_page_memo' );
add_action( 'added_option', 'wi_live_over_flush_closed_page_memo' );
add_action( 'deleted_option', 'wi_live_over_flush_closed_page_memo' );

if ( ! function_exists( 'wi_invalidate_custom_thankyou_reverse_map_cache' ) ) {
	/**
	 * Drop the custom-thankyou reverse-map cache when a campaign option changes.
	 *
	 * Lives here (an always-loaded file), NOT in wi-ty-bootstrap.php: that file is only
	 * included on the frontend, but campaign options are saved in wp-admin / admin-ajax /
	 * cron. Without this, a freshly linked custom_thankyou_page would still look like a
	 * normal page for up to an hour, which could let participant PII into a shared cache.
	 *
	 * @param string $option_name Option name from the triggering hook.
	 * @return void
	 */
	function wi_invalidate_custom_thankyou_reverse_map_cache( $option_name ) {
		if ( ! is_string( $option_name ) || 0 !== strpos( $option_name, 'webinarignition_campaign_' ) ) {
			return;
		}
		wp_cache_delete( 'wi_custom_thankyou_reverse_map', 'wi_ty_map' );
		// Bump the per-request version so a map already built in this same request
		// (static $map in wi_get_custom_thankyou_reverse_map) is rebuilt, not served stale.
		$GLOBALS['wi_ty_reverse_map_version'] = ( isset( $GLOBALS['wi_ty_reverse_map_version'] ) ? (int) $GLOBALS['wi_ty_reverse_map_version'] : 0 ) + 1;
	}
}
add_action( 'updated_option', 'wi_invalidate_custom_thankyou_reverse_map_cache' );
add_action( 'added_option', 'wi_invalidate_custom_thankyou_reverse_map_cache' );
add_action( 'deleted_option', 'wi_invalidate_custom_thankyou_reverse_map_cache' );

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
		// Breakdance / thin registration templates often omit enqueued stylesheet <link> tags.
		add_action( 'wp_head', 'wi_live_over_print_stylesheet_fallback', 99 );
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

if ( ! function_exists( 'wi_live_over_print_stylesheet_fallback' ) ) {
	/**
	 * Inline closed-page CSS when the theme strips enqueued stylesheet links from wp_head.
	 *
	 * @return void
	 */
	function wi_live_over_print_stylesheet_fallback() {
		if ( ! is_singular( 'page' ) ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id <= 0 || ! function_exists( 'wi_live_over_is_closed_wp_page' ) || ! wi_live_over_is_closed_wp_page( $post_id ) ) {
			return;
		}
		$path = WEBINARIGNITION_PATH . 'inc/lp/css/wi-live-over.css';
		if ( ! is_readable( $path ) ) {
			return;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin CSS file.
		$css = file_get_contents( $path );
		if ( ! is_string( $css ) || '' === trim( $css ) ) {
			return;
		}
		$ver = defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1';
		echo '<style id="wi-live-over-css" data-ver="' . esc_attr( $ver ) . '">' . $css . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static plugin CSS.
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
		$layout_refresh = ( function_exists( 'wi_live_over_page_needs_v6_admin_layout' )
				&& wi_live_over_page_needs_v6_admin_layout( $post_id ) )
			|| ( function_exists( 'wi_live_over_page_needs_v8_home_button' )
				&& wi_live_over_page_needs_v8_home_button( $post_id ) );
		if ( $defaults_ver >= 8 && ! $footer_in_page && ! $layout_refresh ) {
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

if ( ! function_exists( 'wi_live_over_replace_participant_placeholders' ) ) {
	/**
	 * Replace runtime placeholders in a closed/live-over page's own content before shortcodes render.
	 *
	 * The host's "webinar over" page may carry a link with parameters ({FIRSTNAME}, {EMAIL},
	 * {PHONENUM}, …) inside a shortcode such as [advanced_iframe]. That content is not a WI CTA
	 * template, so nothing replaced the tokens: the shortcode then stripped the braces and the
	 * embedded form (Calendly, checkout, CRM) showed the raw token in its fields. This filter runs
	 * before do_shortcode (priority 11) and fills the tokens: host preview uses the WP profile,
	 * a real visitor uses the registrant from ?lid= / the access cookie.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	function wi_live_over_replace_participant_placeholders( $content ) {
		if ( is_admin() || ! is_singular( 'page' ) || ! is_string( $content ) || '' === $content ) {
			return $content;
		}
		if ( false === strpos( $content, '{' ) ) {
			return $content;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id <= 0 || ! function_exists( 'wi_live_over_is_closed_wp_page' ) || ! wi_live_over_is_closed_wp_page( $post_id ) ) {
			return $content;
		}
		$campaign_id = function_exists( 'wi_live_over_resolve_campaign_id_for_post' ) ? (int) wi_live_over_resolve_campaign_id_for_post( $post_id ) : 0;
		if ( $campaign_id <= 0 || ! class_exists( 'WebinarignitionManager' ) || ! function_exists( 'wi_cta_get_placeholder_replacements' ) ) {
			return $content;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! is_object( $webinar_data ) ) {
			return $content;
		}
		$lead = null;
		if ( function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active( $webinar_data ) && function_exists( 'wi_live_room_host_identity' ) ) {
			$lead = wi_live_room_host_identity( $webinar_data );
		}
		if ( ! is_object( $lead ) && function_exists( 'wi_lead_row_from_participant_session' ) ) {
			$lead = wi_lead_row_from_participant_session( $webinar_data );
		}
		// No resolvable lead is fine: pass null so the lead tokens come back empty — a raw
		// {FIRSTNAME} in an embedded form is worse than an empty field. Campaign tokens
		// ({TITLE}, {DATE}, {HOST}, {WEBINARURL}) still fill from the campaign itself.
		$lead_meta = ( is_object( $lead ) && function_exists( 'wi_cta_load_lead_regform_meta' ) ) ? wi_cta_load_lead_regform_meta( $lead, $webinar_data ) : array();
		$ctx       = wi_cta_get_placeholder_replacements( $webinar_data, $lead, $lead_meta );
		if ( empty( $ctx['replacements'] ) || ! is_array( $ctx['replacements'] ) ) {
			return $content;
		}
		// Bare URL parameters first (name=FIRSTNAME, phone=PHONENUM, …) while the token is still
		// there — the editor examples use both the bare and the {TOKEN} form.
		$wi_raw_values = array();
		foreach ( $ctx['replacements'] as $wi_token => $wi_value ) {
			if ( 0 === strpos( (string) $wi_token, '{' ) ) {
				$wi_raw_values[ $wi_token ] = html_entity_decode( (string) $wi_value, ENT_QUOTES, 'UTF-8' );
			}
		}
		if ( function_exists( 'wi_cta_replace_bare_url_placeholders' ) ) {
			$content = wi_cta_replace_bare_url_placeholders( $content, $wi_raw_values );
		}
		// Tokens inside a quoted attribute sit in a URL: percent-encode the value, so a "+" in an
		// e-mail or an "&" in a name does not break the link. Both the HTML form (src="…") and
		// the block-editor JSON form ("src":"…") are covered — the closed page carries its link
		// as a block attribute (wp:ai/ai-block). The remaining tokens (visible text) keep the
		// normal HTML-escaped values. {WEBINARURL} is already a full URL and stays untouched
		// here (the final strtr inserts it as-is).
		$url_replacements = array();
		foreach ( $wi_raw_values as $wi_token => $wi_value ) {
			if ( '{WEBINARURL}' === $wi_token ) {
				continue;
			}
			$url_replacements[ $wi_token ] = rawurlencode( (string) $wi_value );
		}
		$wi_attr_names = 'src|href|action|url|link|linkUrl|data-[a-z0-9_-]+';
		$encoded       = preg_replace_callback(
			'/((?:\b(?:' . $wi_attr_names . ')\s*=\s*)|(?:"(?:' . $wi_attr_names . ')"\s*:\s*))(["\'])(.*?)\2/is',
			static function ( $matches ) use ( $url_replacements ) {
				return $matches[1] . $matches[2] . strtr( $matches[3], $url_replacements ) . $matches[2];
			},
			$content
		);
		if ( is_string( $encoded ) ) {
			$content = $encoded;
		}
		return strtr( $content, $ctx['replacements'] );
	}
}
// Priority 8: BEFORE do_blocks (priority 9, added by core) — the closed page keeps its link in a
// block attribute, so the tokens must be gone before the block renders (esc_url would strip the
// braces and leave the bare token in the embedded form).
add_filter( 'the_content', 'wi_live_over_replace_participant_placeholders', 8 );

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
		// An editor canvas shows the page itself. A closed campaign page must not be swapped for
		// the minimal participant shell inside the builder, or the host cannot edit it
		// (2026-11-16, E6.9). The decision is the same one that picks the canvas template.
		if ( function_exists( 'webinarignition_builder_editor_canvas_for_post' )
			&& is_array( webinarignition_builder_editor_canvas_for_post( $post_id ) ) ) {
			return $template;
		}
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
