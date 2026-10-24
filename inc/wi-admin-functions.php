<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

add_action( 'load-toplevel_page_webinarignition-dashboard', 'wi_arm_admin_webinar_dashboard_locale', 1 );
add_filter( 'plugin_locale', array( 'WebinarignitionManager', 'webinarignition_filter_admin_dashboard_plugin_locale' ), 100, 2 );

function wi_arm_admin_webinar_dashboard_locale() {
	if ( empty( $_GET['id'] ) || ! class_exists( 'WebinarignitionManager' ) ) {
		return;
	}
	$id = absint( $_GET['id'] );
	if ( $id < 1 ) {
		return;
	}
	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $id );
	if ( ! empty( $webinar_data ) ) {
		WebinarignitionManager::webinarignition_arm_admin_dashboard_locale( $webinar_data );
	}
}

add_action( 'admin_enqueue_scripts', 'webinarignition_enqueue_admin_scripts', 5 );

/*
 * WP chrome ceiling (Tobias 2026-09-27) — ONE file, ONE place to enqueue it:
 * css/wi-wp-chrome-ceiling.css holds the decision, the two chrome rules and the single allowed
 * exit for the host room teleprompter. Kept here (and not in a WI-screen-only branch) because
 * WI lifts page-level elements above WP's chrome in places that are NOT WI screens: the
 * frontend builder panel (1000009) and the frontend edit pencil (#wi-fea-fab, 999910). Two
 * rules, no assets of their own — they are safe on every screen.
 */
if ( ! function_exists( 'wi_wp_chrome_ceiling_style_url' ) ) {
	function wi_wp_chrome_ceiling_style_url() {
		return WEBINARIGNITION_URL . 'css/wi-wp-chrome-ceiling.css';
	}
}

if ( ! function_exists( 'wi_enqueue_wp_chrome_ceiling_frontend' ) ) {
	/**
	 * Frontend: only where WordPress actually shows its bar (logged-in with the bar on).
	 * Without a bar there is nothing to keep above WI content, so no CSS is shipped.
	 */
	function wi_enqueue_wp_chrome_ceiling_frontend() {
		if ( ! function_exists( 'is_admin_bar_showing' ) || ! is_admin_bar_showing() ) {
			return;
		}
		wp_enqueue_style(
			'wi-wp-chrome-ceiling',
			wi_wp_chrome_ceiling_style_url(),
			array(),
			wi_fingerprint_asset_version( 'css/wi-wp-chrome-ceiling.css' )
		);
	}
	add_action( 'wp_enqueue_scripts', 'wi_enqueue_wp_chrome_ceiling_frontend', 1 );
}

/**
 * Strip comments + whitespace from a JS file for inline embedding.
 * The source file (inc/js/wi-luxon-locale-patch.js) is the canonical single
 * source of truth; the build preflight (scripts/wi-syntax-check.sh) verifies
 * that the minified output of this function matches a known hash.
 */
if ( ! function_exists( 'webinarignition_minify_js' ) ) {
	function webinarignition_minify_js( $path ) {
		if ( ! is_readable( $path ) ) {
			return '';
		}
		$src = file_get_contents( $path );
		// Strip // line comments. The (?<!:) keeps "https://…" inside a string intact —
		// without it the URL is cut at the slashes and the string literal is left unterminated.
		$src = preg_replace( '#(?<!:)//.*$#m', '', $src );
		// Collapse runs of whitespace (tabs, newlines, spaces) into a single space.
		$src = preg_replace( '/\s+/', ' ', $src );
		// Trim leading/trailing whitespace around brackets and parens. The slash inside the
		// class MUST stay escaped: unescaped it closes the pattern, preg_replace returns null,
		// and this function silently hands back an empty script.
		$src = preg_replace( '/\s*([{}();,!=+\-*\/])\s*/', '$1', $src );
		return trim( $src );
	}
}

function webinarignition_enqueue_admin_scripts( $hook ) {
	// WP chrome ceiling FIRST, before every stand-down guard: wp-admin, all screens (Tobias
	// 2026-09-27). Deliberately not inside the WI-screen branch below — see the note at the hook.
	wp_enqueue_style(
		'wi-wp-chrome-ceiling',
		wi_wp_chrome_ceiling_style_url(),
		array(),
		wi_fingerprint_asset_version( 'css/wi-wp-chrome-ceiling.css' )
	);

	// Farbschema „WebinarIgnition" (Tobias 2026-10-05).
	//
	// Vorher lag hier ein globaler <style>-Block, der ALLE neun WP-Schemata
	// (fresh/blue/midnight/ocean/…) per !important auf Orange zog: auf jedem Screen,
	// unabhaengig davon, was der Nutzer im Profil gewaehlt hatte. Das war nicht
	// abwaehlbar — und genau das war der Fehler.
	//
	// Jetzt zwei klar getrennte Wege:
	//   INNEN (WI-Schirme)  -> Brand-Farben sofort, ueber body.wi-admin-screen
	//                          (Body-Class aus inc/menu.php) + css/wi-admin-wp-modern.css
	//   AUSSEN (fremde Screens) -> nur, wenn der Nutzer dieses Schema im Profil waehlt
	//
	// Das Schema wird als echtes WordPress-Farbschema registriert: es erscheint im
	// Profil neben Default/Fresh/Midnight, mit Haekchen, und laesst sich jederzeit
	// wieder abwaehlen. Dann greift wieder das WP-Schema des Nutzers.

	// Kachel-Vorschau im Profil (die drei Farbbalken). Ohne diese Registrierung
	// kennt der Profil-Waehler das Schema nicht und zeigt es gar nicht erst an.
	wp_admin_css_color(
		'webinarignition',
		__( 'WebinarIgnition', 'webinar-ignition' ),
		WEBINARIGNITION_URL . 'css/wi-admin-wp-modern.css',
		array( '#e64f1d', '#1d2327', '#ba3f17' ),
		array( 'base' => '#f0f0f0', 'focus' => '#ba3f17', 'current' => '#e64f1d' )
	);

	// Zusaetzlich auf UNSEREN Seiten laden (Tobias 2026-10-05): dort gelten die
	// Brand-Farben sofort, ohne dass jemand das Profil-Schema waehlt. Der Stand-down
	// unten sorgt dafuer, dass das NICHT in fremdes wp-admin leakt.
	add_action(
		'admin_enqueue_scripts',
		static function () {
			if ( function_exists( 'webinarignition_admin_should_stand_down' )
				&& webinarignition_admin_should_stand_down() ) {
				return;
			}
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( ! $screen instanceof WP_Screen || false === strpos( (string) $screen->id, 'webinarignition' ) ) {
				return;
			}
			wp_enqueue_style(
				'wi-admin-brand',
				WEBINARIGNITION_URL . 'css/wi-admin-wp-modern.css',
				array(),
				wi_fingerprint_asset_version( 'css/wi-admin-wp-modern.css' )
			);
		},
		99999
	);

	// Stand down on non-WI admin screens + third-party editors (Thrive Architect, Elementor, Divi…).
	// Prevents WI notice CSS/JS from leaking into every wp-admin page.
	if ( function_exists( 'webinarignition_admin_should_stand_down' )
		&& webinarignition_admin_should_stand_down() ) {
		return;
	}

	wp_enqueue_style( 'wi-notice-assets', WEBINARIGNITION_URL . 'css/notices-style.css', false, WEBINARIGNITION_VERSION, 'all' );

	wp_enqueue_script( 'webinarignition-admin-notice-js', WEBINARIGNITION_URL . 'inc/js/admin-notice.js', array( 'jquery' ), WEBINARIGNITION_VERSION, true );
	wp_localize_script( 'webinarignition-admin-notice-js', 'wi_notice_var', array(
		'ajaxurl' => admin_url( 'admin-ajax.php' ),
		'nonce'   => wp_create_nonce( 'webinarignition-notice' ),
	));

	$assets         = WEBINARIGNITION_URL . 'inc/lp/';
	$current_screen = get_current_screen();
	$webinar_data   = null;

	// Media, editor, locale: only on WebinarIgnition admin screens (#A127 wp-admin perf).
	if ( ! $current_screen instanceof WP_Screen || strpos( $current_screen->id, 'webinarignition' ) === false ) {
		return;
	}

	if (
		( $current_screen->base === 'webinarignition_page_webinarignition_settings' ) ||
		( $current_screen->base === 'webinarignition_page_webinarignition_welcome' ) ||
		( $current_screen->base === 'webinarignition_page_webinarignition_grid' ) ||
		( $current_screen->base === 'webinarignition_page_webinarignition_changelog' )
	) :
			wp_enqueue_style( 'webinarignition-admin', WEBINARIGNITION_URL . 'css/webinarignition-admin.css', array(), '2.2.9' );
	endif;

	$wi_use_lite_editor = function_exists( 'wi_editor_host_prefers_lite' ) && wi_editor_host_prefers_lite();
	$wi_dashboard_has_id = ( 'toplevel_page_webinarignition-dashboard' === $current_screen->base && ! empty( $_GET['id'] ) );
	$wi_dashboard_without_editor_stack = (
		'toplevel_page_webinarignition-dashboard' === $current_screen->base
		&& ( $wi_use_lite_editor || ( ! isset( $_GET['wi_editor'] ) || '1' !== sanitize_text_field( wp_unslash( $_GET['wi_editor'] ) ) ) )
	);
	if ( ! $wi_dashboard_without_editor_stack || $wi_use_lite_editor || $wi_dashboard_has_id || isset( $_GET['create'] ) ) {
		wp_enqueue_media();
	}

	if ( isset( $_GET['id'] ) ) {
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $_GET['id'] );
		if ( ! empty( $webinar_data ) && class_exists( 'WebinarignitionManager' ) ) {
			WebinarignitionManager::webinarignition_arm_admin_dashboard_locale( $webinar_data );
		}
	}

	if ( $current_screen->base === 'toplevel_page_webinarignition-dashboard' ) :
		// <head> css
		// #A302 perf: keep the font non-render-blocking (media=print + onload swap, see
		// webinarignition_async_wi_font) with font-display:swap, so admin text paints immediately
		// with the system fallback instead of waiting for the font.
		// Source Sans Pro now ships with the plugin (font/source-sans-pro/) instead of coming from
		// fonts.googleapis.com — no third-party request from the admin, and the font still arrives
		// when the CDN is blocked or the site is offline.
		wp_enqueue_style( 'wi-fonts', WEBINARIGNITION_URL . 'css/wi-fonts.css', array(), wi_fingerprint_asset_version( 'css/wi-fonts.css' ) );
		wp_enqueue_style( 'webinarignition-admin', WEBINARIGNITION_URL . 'css/webinarignition-admin.css', array(), wi_fingerprint_asset_version( 'css/webinarignition-admin.css' ) );
		$wi_tab = isset( $_GET['wi_tab'] ) ? sanitize_key( wp_unslash( $_GET['wi_tab'] ) ) : '';
		$wi_needs_color_picker = (
			isset( $_GET['create'] )
			|| $wi_dashboard_has_id
			|| in_array( $wi_tab, array( 'tab2', 'tab6' ), true )
			|| ( isset( $_GET['wi_editor'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['wi_editor'] ) ) )
		);
		if ( $wi_needs_color_picker ) {
			wp_enqueue_script( 'wp-color-picker' );
			wp_enqueue_style( 'wp-color-picker' );
		}
		if ( ! $wi_dashboard_without_editor_stack ) {
			wp_enqueue_editor();
		}
		if ( $wi_use_lite_editor && 'toplevel_page_webinarignition-dashboard' !== $current_screen->base ) {
			if ( function_exists( 'wi_enqueue_shared_editor' ) ) {
				wi_enqueue_shared_editor();
			}
		}
		// #PERF: replace Moment.js (401 KB) with Luxon (70 KB) for date/time formatting.
		// Luxon is already bundled for the frontend at inc/lp/js/luxon.min.js.
		// A lightweight compat shim (inc/js/wi-moment-compat.js) wraps luxon.DateTime
		// to provide the subset of moment() API used by the admin dashboard JS.
		wp_enqueue_script( 'webinarignition_luxon_js', WEBINARIGNITION_URL . 'inc/lp/js/luxon.min.js', array(), WEBINARIGNITION_VERSION, true );
		// Inline patch: normalize WordPress locale (en_US, de_DE) to BCP 47 (en-US, de-DE)
		// right after luxon loads and before any script uses it. Catches ALL callers,
		// including code that bypasses the moment compat shim.
		// Source of truth: inc/js/wi-luxon-locale-patch.js — the build preflight verifies
		// that the minified content below matches that file (scripts/wi-syntax-check.sh).
		wp_add_inline_script( 'webinarignition_luxon_js',
			webinarignition_minify_js( __DIR__ . '/../inc/js/wi-luxon-locale-patch.js' )
		);
		wp_enqueue_script( 'wi-moment-compat', WEBINARIGNITION_URL . 'inc/js/wi-moment-compat.js', array( 'webinarignition_luxon_js' ), WEBINARIGNITION_VERSION, true );
		// Enqueueing custom JavaScript for admin functionality

		$privacy_policy_link    = get_privacy_policy_url();
		$privacy_policy         = '<a href="' . $privacy_policy_link . '" target="_blank">' . __( 'Privacy Policy', 'webinar-ignition' ) . '</a>';

		

	endif;

	if ( ! empty( $webinar_data ) && class_exists( 'WebinarignitionManager' ) && '' === WebinarignitionManager::webinarignition_get_forced_admin_dashboard_locale() ) {
		WebinarignitionManager::webinarignition_restore_locale( $webinar_data );
	}
}

// #A302 perf: make the WI admin font + admin CSS non-render-blocking. Loading it as media="print" and
// swapping to media="all" on load keeps the font & CSS off the critical rendering path so they no longer
// delay first paint of the dashboard editor. The skeleton layout is inlined via admin_head instead.
if ( ! function_exists( 'webinarignition_async_wi_font' ) ) {
	function webinarignition_async_wi_font( $tag, $handle, $href, $media ) {
		// 'google-font' stays in the list for third parties that still enqueue under the old
		// handle; WebinarIgnition itself now ships the font locally as 'wi-fonts'.
		if ( ! in_array( $handle, array( 'wi-fonts', 'google-font', 'webinarignition-admin' ), true ) ) {
			return $tag;
		}
		return str_replace( "media='all'", "media='print' onload=\"this.media='all'\"", $tag );
	}
	add_filter( 'style_loader_tag', 'webinarignition_async_wi_font', 10, 4 );
}

if ( ! function_exists( 'webinarignition_async_google_font' ) ) {
	/**
	 * Kept so anything that still calls the old name keeps working.
	 *
	 * @deprecated Use webinarignition_async_wi_font().
	 *
	 * @param string $tag    Stylesheet tag.
	 * @param string $handle Style handle.
	 * @param string $href   Stylesheet URL.
	 * @param string $media  Media attribute.
	 * @return string
	 */
	function webinarignition_async_google_font( $tag, $handle, $href, $media ) {
		return webinarignition_async_wi_font( $tag, $handle, $href, $media );
	}
}

// #PERF: add defer to all WI admin footer scripts since they all gate DOM behind
// DOMContentLoaded/ready. Inline localize scripts remain synchronous and execute
// before the deferred external script, so localizations are available when it runs.
add_filter( 'script_loader_tag', 'webinarignition_defer_scripts', 10, 3 );
if ( ! function_exists( 'webinarignition_defer_scripts' ) ) {
	function webinarignition_defer_scripts( $tag, $handle, $src ) {
		if ( is_admin() && ( strpos( $handle, 'webinarignition' ) === 0 || strpos( $handle, 'wi-moment' ) === 0 || strpos( $handle, 'wi-rich' ) === 0 ) ) {
			if ( strpos( $tag, ' defer' ) === false && strpos( $tag, ' async' ) === false ) {
				$tag = str_replace( ' src=', ' defer src=', $tag );
			}
		}
		return $tag;
	}
}

// #PERF: On the dashboard page, replace the 636 KB webinarignition-admin-two with a tiny
// lazy-loader that fetches it after first paint (requestIdleCallback) or on first non-tab1 click.
// Tab1 (Overview) is mostly static — it does not need the heavy JS until the user switches tabs.
add_action( 'admin_enqueue_scripts', 'webinarignition_maybe_lazy_admin_two', 999 );
if ( ! function_exists( 'webinarignition_maybe_lazy_admin_two' ) ) {
	function webinarignition_maybe_lazy_admin_two() {
		$screen = get_current_screen();
		if ( ! $screen instanceof WP_Screen || 'toplevel_page_webinarignition-dashboard' !== $screen->base ) {
			return;
		}
		if ( ! wp_script_is( 'webinarignition-admin-two', 'enqueued' ) ) {
			return;
		}
		$base_url   = defined( 'WEBINARIGNITION_URL' ) ? WEBINARIGNITION_URL : plugin_dir_url( __FILE__ );
		$src_two    = $base_url . 'inc/js/webinarignition-admin.js';
		$src_custom = $base_url . 'inc/js/webinarignition-admin-custom.js';
		wp_dequeue_script( 'webinarignition-admin-two' );
		wp_dequeue_script( 'webinarignition-admin-custom-js' );
		add_action(
			'admin_footer',
			function () use ( $src_two, $src_custom ) {
				?>
<script id="wi-lazy-two-boot">
(function(){if(window.wiAdminTwoLoaded)return;
var srcTwo=<?php echo wp_json_encode( $src_two ); ?>;
var srcCus=<?php echo wp_json_encode( $src_custom ); ?>;
 function loadTwo(){if(window.wiAdminTwoLoaded)return;window.wiAdminTwoLoaded=1;
 var s=document.createElement("script");s.defer=!0;s.src=srcTwo;s.async=!1;
 s.onload=function(){if(!srcCus)return;var c=document.createElement("script");c.defer=!0;c.src=srcCus;c.async=!1;document.body.appendChild(c)};
 document.body.appendChild(s)}
window.requestIdleCallback?requestIdleCallback(loadTwo,{timeout:2000}):setTimeout(loadTwo,2000);
document.addEventListener("click",function(e){
var item=e.target.closest?e.target.closest(".editNav .editItem"):null;
if(item&&item.getAttribute("tab")&&"tab1"!==item.getAttribute("tab"))loadTwo()
},!0)})();
</script>
				<?php
			},
			999
		);
	}
}

// Inline critical-path CSS for the dashboard skeleton so the page renders immediately
// while the full 332 KB admin CSS loads asynchronously. #A302 perf.
add_action( 'admin_head', 'webinarignition_inline_critical_dashboard_css' );
if ( ! function_exists( 'webinarignition_inline_critical_dashboard_css' ) ) {
	function webinarignition_inline_critical_dashboard_css() {
		$screen = get_current_screen();
		if ( ! $screen instanceof WP_Screen || 'toplevel_page_webinarignition-dashboard' !== $screen->base ) {
			return;
		}
		?>
		<style id="wi-critical-inline">
		:root {
			--box-radius: 4px; --box-radius-md: 6px; --box-radius-xl: 10px; --box-radius-2xl: 15px;
			--wi-color-primary: #e64f1d; --wi-color-white: #fff; --wi-color-black: #000;
			--wi-bg-color: #f9f6ee; --wi-color-border-basic: #edecf2; --wi-color-black-light: #3c2f26;
			--wi-color-bone-white: #F9F6EE; --wi-color-off-white: #FAF9F6; --wi-color-light-black-bg: #363538;
			--wi-color-link: #0F52BA; --wi-color-input-gray-bg: #f0f0f1; --wi-color-input-border: #dfdfdf;
			--wi-input-shadow: 0 2px 3px rgba(0,0,0,0.05);
			--wi-filter-drop-shadow: drop-shadow(0px 1px 1px rgba(182,185,191,0.3));
			--wi-admin-box-shadow: 0 1px 2px 0 rgba(190,190,215,0.2);
			--wi-heading-font: "Roboto";
		}
		#mWrapper{font-family:"Source Sans Pro",sans-serif,"Helvectica Neue";max-width:100%;width:100%;margin:0;font-smooth:always;-webkit-font-smoothing:antialiased}
		#mLogo{width:100%;background-color:#f3ece0;background-image:none;border:0;border-bottom:1px solid rgba(230,79,29,.16);border-radius:0;position:relative;display:flex;align-items:center;justify-content:space-between;min-height:64px;padding:0 16px}
		.webinar_logo_license_cont{display:flex;gap:10px;align-items:center}
		.editTop{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;position:relative;padding:9px 16px;color:#3c2f26;background-color:#f3ece0}
		.editTop .appinfo{flex:0 0 auto}
		.editTop .appactionz{margin-left:auto}
		.editArea{background-color:var(--wi-bg-color);border-radius:0;box-shadow:none;border-bottom-right-radius:5px;border-bottom-left-radius:5px;box-shadow:0 2px 4px rgba(0,0,0,.26)}
		.editNav{background-color:#f3ece0;text-decoration:none;font-size:14px;border-radius:0;font-weight:700;background-image:none;overflow:hidden;border-bottom:1px solid #e4d7c0}
		.editItem{float:left;cursor:pointer;padding:10px 19px;font-size:12px;margin:0;text-align:center;border-right:1px dashed #3a3938;color:var(--wi-color-white)}
		.editItem:hover{background-color:#e94f1c;background-image:url(<?php echo esc_url( WEBINARIGNITION_URL . 'images/noise.png' ); ?>);color:#f3e4de;border-right:1px dashed #e94f1c}
		.editSelected{background-color:#e94f1c;background-image:url(<?php echo esc_url( WEBINARIGNITION_URL . 'images/noise.png' ); ?>);color:#f3e4de}
		.appactionz{display:flex;align-items:center;justify-content:flex-end;gap:10px}
		.webinarStatus{background-color:#f3ede0;color:#3c2f26;font-size:16px;text-decoration:none;font-weight:700;padding:10px 20px;float:left;text-shadow:1px 1px 0 rgba(0,0,0,.2)}.webinarStatusSelected{background-color:#e64f1d;color:#fff}.webinarStatus:hover{background-color:#e64f1d;color:#fff}.webinarStatusFirst{border-top-left-radius:5px;border-bottom-left-radius:5px}.webinarStatusEnd{border-top-right-radius:5px;border-bottom-right-radius:5px}
		.infoSection{margin-top:20px;background-color:#f6f6f6;border:1px dashed #ddd;border-bottom:3px solid #d3d3d3;padding:15px 20px 0;background-image:url(<?php echo esc_url( WEBINARIGNITION_URL . 'images/watermarklogo.png' ); ?>),url(<?php echo esc_url( WEBINARIGNITION_URL . 'images/noise.png' ); ?>);background-repeat:no-repeat,repeat;background-position:right -20px,top;border-radius:5px;text-shadow:1px 1px 0 #fff;flex-direction:column;gap:10px}
		</style>
		<?php
	}
}

add_action( 'admin_enqueue_scripts', 'webinarignition_dequeue_dashboard_block_ui_stack', 1000 );
function webinarignition_dequeue_dashboard_block_ui_stack() {
	$current_screen = get_current_screen();
	if (
		! $current_screen instanceof WP_Screen
		|| 'toplevel_page_webinarignition-dashboard' !== $current_screen->base
		|| ( isset( $_GET['wi_editor'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['wi_editor'] ) ) )
	) {
		return;
	}

	foreach ( array( 'wp-core-commands', 'wp-commands', 'wp-components', 'wp-notices', 'wp-core-data', 'wp-data', 'wp-element', 'react-jsx-runtime', 'react-dom', 'react' ) as $handle ) {
		wp_dequeue_script( $handle );
	}
	foreach ( array( 'wp-components', 'wp-commands' ) as $handle ) {
		wp_dequeue_style( $handle );
	}
}

add_action( 'admin_enqueue_scripts', 'webinarignition_dequeue_dashboard_advanced_iframe_stack', 1001 );
function webinarignition_dequeue_dashboard_advanced_iframe_stack() {
	$current_screen = get_current_screen();
	if (
		! $current_screen instanceof WP_Screen
		|| 'toplevel_page_webinarignition-dashboard' !== $current_screen->base
	) {
		return;
	}

	wp_dequeue_script( 'ai-js' );
	wp_dequeue_script( 'ai-external-js' );
}

// #A1130 P4: drop Blocksy / foreign theme admin assets on WI list (not editor).
add_action( 'admin_enqueue_scripts', 'webinarignition_dequeue_dashboard_foreign_theme_assets', 1002 );
function webinarignition_dequeue_dashboard_foreign_theme_assets() {
	$current_screen = get_current_screen();
	if (
		! $current_screen instanceof WP_Screen
		|| 'toplevel_page_webinarignition-dashboard' !== $current_screen->base
		|| ( isset( $_GET['id'] ) && absint( $_GET['id'] ) > 0 ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		|| ( isset( $_GET['wi_editor'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['wi_editor'] ) ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		|| isset( $_GET['create'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	) {
		return;
	}

	$patterns = array( 'blocksy', 'ct-', 'ct_dynamic', 'ext-.' );
	global $wp_scripts, $wp_styles;
	if ( $wp_scripts instanceof WP_Scripts ) {
		foreach ( array_keys( $wp_scripts->registered ) as $handle ) {
			$h = (string) $handle;
			foreach ( $patterns as $p ) {
				if ( false !== stripos( $h, $p ) ) {
					wp_dequeue_script( $handle );
					wp_deregister_script( $handle );
					break;
				}
			}
		}
	}
	if ( $wp_styles instanceof WP_Styles ) {
		foreach ( array_keys( $wp_styles->registered ) as $handle ) {
			$h = (string) $handle;
			foreach ( $patterns as $p ) {
				if ( false !== stripos( $h, $p ) ) {
					wp_dequeue_style( $handle );
					wp_deregister_style( $handle );
					break;
				}
			}
		}
	}
}



/**
 * Description why this function is used in callback2
 * Explaination: when we were serializing data and saving in db new lines that user enters in textarea (CTA Headline Copy)
 * were causing issue. and while unserialize the data were lost but solution is fixing that problem
 */
if(!function_exists(('wi_normalize_data'))){
	function wi_normalize_data($data) {
		if (is_array($data) || is_object($data)) {
			// Recursively normalize arrays and objects
			foreach ($data as $key => $value) {
				$data[$key] = wi_normalize_data($value);
			}
		} elseif (is_string($data)) {
			// Replace newlines with a placeholder
			$data = str_replace("\n", "<span style='color:white;'><span>", $data);
		}
	
		return $data;
	}
}
