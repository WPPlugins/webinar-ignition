<?php
/**
 * Keep WordPress from swapping emoji characters for images from an external CDN.
 *
 * WordPress ships a script that walks the DOM and replaces emoji characters with
 * <img> tags served from a CDN. On WordPress 7.1 the SVG base URL is built without
 * the "svg/" path segment, so every one of those images is a 404 and browsers paint
 * a broken-image box beside the alt text — two icons where one was intended.
 *
 * We deliberately do NOT repair that URL. Repairing means guessing how core will fix
 * it later, and a wrong guess ships to every install. Removing the rewrite cannot rot:
 * the result is native OS emoji, which is the same state WordPress itself produces on
 * any machine whose browser supports the full emoji set (see wp-emoji.js, the early
 * return on `settings.supports.everything`).
 *
 * Three scopes:
 * - Always: WebinarIgnition's own admin screens. Our UI carries no emoji characters at
 *   all any more (see inc/wi-icons.php); this covers what we don't author — webinar
 *   titles, translations, chat threads.
 * - Opt-in only: the whole site. Off by default, because changing how other plugins
 *   render is not ours to decide.
 * - WebinarIgnition frontend pages (registration, thank-you, live/replay room) when the
 *   AI copy switch is on: keep the emoji the assistant wrote as native glyphs instead of
 *   letting WordPress' client-side loader turn them into (broken, on WP 7.1) CDN images.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_emoji_images_disabled_sitewide' ) ) {
	/**
	 * Whether the site owner asked us to drop emoji images everywhere.
	 *
	 * Rendering switch only: it stops WordPress swapping emoji characters for external
	 * CDN images site-wide. It does NOT control whether the AI assistant may write emoji
	 * into participant-facing copy — that is wi_agent_emojis_enabled() (default on).
	 *
	 * @return bool
	 */
	function wi_emoji_images_disabled_sitewide() {
		if ( defined( 'WI_DISABLE_EMOJI_IMAGES' ) ) {
			return (bool) WI_DISABLE_EMOJI_IMAGES;
		}

		return 'on' === get_option( 'wi_disable_emoji_images', '' );
	}
}

if ( ! function_exists( 'wi_agent_emojis_enabled' ) ) {
	/**
	 * Whether the AI assistant may write emoji into participant-facing copy.
	 *
	 * Content switch only: webinar titles, emails, landing pages and CTAs. Separate from
	 * wi_emoji_images_disabled_sitewide(), which controls how WordPress renders emoji
	 * images site-wide.
	 *
	 * Default is ON: an option that was never saved means "emoji allowed", so the
	 * assistant keeps its current behaviour until the host switches it off.
	 *
	 * @return bool
	 */
	function wi_agent_emojis_enabled() {
		if ( defined( 'WI_AGENT_EMOJIS_ENABLED' ) ) {
			return (bool) WI_AGENT_EMOJIS_ENABLED;
		}

		return 'on' === get_option( 'wi_agent_emojis_enabled', 'on' );
	}
}

if ( ! function_exists( 'wi_emoji_drop_detection_script' ) ) {
	/**
	 * Drop the DOM rewriter. Without it no emoji image is ever requested and the
	 * characters stay native glyphs.
	 *
	 * @return void
	 */
	function wi_emoji_drop_detection_script() {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'embed_head', 'print_emoji_detection_script' );
	}
}

if ( ! function_exists( 'wi_emoji_is_wi_admin_screen' ) ) {
	/**
	 * Are we on a WebinarIgnition admin screen — including the Freemius opt-in, which
	 * renders under our own menu slug and can also appear on the plugins list?
	 *
	 * Runs on admin_enqueue_scripts, i.e. before admin_print_scripts, so removing the
	 * action there still takes effect.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return bool
	 */
	function wi_emoji_is_wi_admin_screen( $hook_suffix = '' ) {
		$hook_suffix = (string) $hook_suffix;
		if ( false !== strpos( $hook_suffix, 'webinarignition' ) || false !== strpos( $hook_suffix, 'webinar-ignition' ) ) {
			return true;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 0 === strpos( $page, 'webinarignition' ) || 0 === strpos( $page, 'webinar-ignition' ) ) {
			return true;
		}

		if ( function_exists( 'get_current_screen' ) ) {
			$screen = get_current_screen();
			if ( $screen instanceof WP_Screen && false !== strpos( (string) $screen->id, 'webinarignition' ) ) {
				return true;
			}

			// The opt-in can surface as a pointer on the plugins list right after activation.
			if (
				$screen instanceof WP_Screen
				&& 'plugins' === $screen->base
				&& function_exists( 'webinarignition_fs' )
			) {
				$fs = webinarignition_fs();
				if ( is_object( $fs ) && method_exists( $fs, 'is_activation_mode' ) && $fs->is_activation_mode() ) {
					return true;
				}
			}
		}

		return false;
	}
}

if ( ! function_exists( 'wi_emoji_guard_admin' ) ) {
	/**
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	function wi_emoji_guard_admin( $hook_suffix = '' ) {
		if ( wi_emoji_images_disabled_sitewide() || wi_emoji_is_wi_admin_screen( $hook_suffix ) ) {
			wi_emoji_drop_detection_script();
		}
	}
}
add_action( 'admin_enqueue_scripts', 'wi_emoji_guard_admin', 1 );

if ( ! function_exists( 'wi_emoji_guard_sitewide' ) ) {
	/**
	 * Site-wide removal — only when the site owner switched it on. Also covers feeds
	 * and HTML mail, where a 404 image is even less recoverable than on screen.
	 *
	 * @return void
	 */
	function wi_emoji_guard_sitewide() {
		if ( ! wi_emoji_images_disabled_sitewide() ) {
			return;
		}

		wi_emoji_drop_detection_script();

		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_action( 'wp_print_styles', 'wp_enqueue_emoji_styles' );
		remove_action( 'admin_print_styles', 'wp_enqueue_emoji_styles' );

		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );

		add_filter( 'tiny_mce_plugins', 'wi_emoji_strip_tinymce_plugin' );
	}
}
add_action( 'init', 'wi_emoji_guard_sitewide', 1 );

if ( ! function_exists( 'wi_emoji_guard_frontend' ) ) {
	/**
	 * On WebinarIgnition frontend pages keep AI-authored emoji as native glyphs.
	 *
	 * WI-owned frontend surfaces (registration, thank-you, live/replay room) render
	 * through the_content. When the AI content switch is on, the emoji it wrote into
	 * titles/landing copy would otherwise be rewritten into external CDN images by
	 * WordPress' client-side emoji loader — which on WordPress 7.1 points at a missing
	 * resource and paints a broken image. Dropping the detection script keeps the
	 * characters as native device glyphs instead.
	 *
	 * Narrow by design: only WI pages, only when emoji are allowed to be generated, and
	 * never a duplicate when the site-wide rendering switch already dropped the rewriter
	 * for the whole request.
	 *
	 * @return void
	 */
	function wi_emoji_guard_frontend() {
		if ( ! function_exists( 'wi_is_wi_page' ) || ! wi_is_wi_page() ) {
			return;
		}
		if ( ! wi_agent_emojis_enabled() ) {
			return;
		}
		// The site-wide switch already removed the detection script at init (prio 1).
		if ( wi_emoji_images_disabled_sitewide() ) {
			return;
		}

		wi_emoji_drop_detection_script();
	}
}
// Priority 20: after the WI router (webinarignition_template_redirect, default priority 10)
// has set the 'webinarignition_page' query var, so wi_is_wi_page() answers from that var
// instead of the WI_ASSET_NEEDED fallback — and still before wp_head fires in the template.
add_action( 'template_redirect', 'wi_emoji_guard_frontend', 20 );

if ( ! function_exists( 'wi_emoji_strip_tinymce_plugin' ) ) {
	/**
	 * Keep the classic editor from putting the rewriter back.
	 *
	 * @param array $plugins Registered TinyMCE plugins.
	 * @return array
	 */
	function wi_emoji_strip_tinymce_plugin( $plugins ) {
		if ( ! is_array( $plugins ) ) {
			return $plugins;
		}

		return array_diff( $plugins, array( 'wpemoji' ) );
	}
}

if ( ! function_exists( 'wi_strip_emoji' ) ) {
	/**
	 * Remove emoji characters from a string that is about to be printed.
	 *
	 * Used for strings whose emoji sits *inside* the translatable text. Changing such a
	 * msgid would orphan the existing translation in all 25 bundled languages and drop
	 * the user back to English, so the source string stays as it is and the emoji is
	 * dropped on the way out instead. This also catches emoji a translator adds later.
	 *
	 * Deliberately narrow: it strips the pictographic blocks and the characters we know
	 * WordPress rewrites, and leaves plain typographic marks such as ✓, ✗ and ➜ alone.
	 *
	 * @param string $text Text to clean.
	 * @return string
	 */
	function wi_strip_emoji( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return '';
		}

		$pattern = '/['
			. '\x{1F000}-\x{1FAFF}'   // Pictographs, symbols, supplemental blocks.
			. '\x{2705}\x{2714}\x{274C}\x{274E}' // Check mark button, heavy check, cross mark.
			. '\x{26A0}\x{26A1}\x{2B50}\x{2B55}' // Warning, high voltage, star, hollow circle.
			. '\x{23F0}-\x{23F3}'     // Alarm clock, timers, hourglass.
			. '\x{2728}\x{270F}\x{2139}\x{25B6}\x{27A1}' // Sparkles, pencil, info, play, right arrow.
			. '\x{FE0F}\x{FE0E}'      // Variation selectors.
			. '\x{200D}'              // Zero-width joiner.
			. '\x{20E3}'              // Combining enclosing keycap.
			. '\x{1F3FB}-\x{1F3FF}'   // Skin tone modifiers.
			. ']/u';

		$clean = preg_replace( $pattern, '', $text );
		if ( null === $clean || $clean === $text ) {
			// Nothing removed — hand the string back untouched, including its whitespace.
			return $text;
		}

		// Close only the gap the removed character left behind.
		$clean = preg_replace( '/\x{00A0}| {2,}/u', ' ', $clean );

		return trim( (string) $clean );
	}
}

if ( ! function_exists( 'wi_emoji_exclude_class' ) ) {
	/**
	 * Class that makes the WordPress emoji parser skip a subtree, for the rare screen
	 * we cannot reach with the hook above (wp-emoji.js checks for it by name).
	 *
	 * @return string
	 */
	function wi_emoji_exclude_class() {
		return 'wp-exclude-emoji';
	}
}
