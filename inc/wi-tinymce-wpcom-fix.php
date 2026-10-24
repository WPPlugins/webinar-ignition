<?php
/**
 * Force WordPress core TinyMCE assets when a cache/minify layer relocates them.
 *
 * Covered broken bases:
 *  - WordPress.com / Jetpack `_jb_static` (originally the only case).
 *  - WP-Optimize `wpo-minify` (and Autoptimize), on any host — measured 2026-10-06.
 *
 * @package Webinar_Ignition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * True on WordPress.com / wpcomstaging hosts.
 */
function wi_editor_host_is_wpcom() {
	if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
		return true;
	}
	if ( function_exists( 'wpcom_site_has_feature' ) || function_exists( 'wpcom_vip_load_plugin' ) ) {
		return true;
	}
	$host = isset( $_SERVER['HTTP_HOST'] ) ? strtolower( (string) wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
	if ( '' !== $host && ( false !== strpos( $host, '.wpcomstaging.com' ) || false !== strpos( $host, '.wordpress.com' ) ) ) {
		return true;
	}
	return (bool) apply_filters( 'wi_editor_host_is_wpcom', false );
}

/**
 * Core TinyMCE plugin slugs shipped inside wp-includes/js/tinymce/plugins.
 *
 * @return string[]
 */
function wi_tinymce_wpcom_core_plugin_slugs() {
	return array(
		'charmap', 'colorpicker', 'compat3x', 'directionality', 'fullscreen', 'hr', 'image', 'lists',
		'media', 'paste', 'tabfocus', 'textcolor', 'wordpress', 'wpautoresize', 'wpdialogs', 'wpeditimage',
		'wpemoji', 'wpgallery', 'wplink', 'wptextpattern', 'wpview',
	);
}

/**
 * Core TMCE plugin slug => core URL (array form, for merging).
 *
 * @return array
 */
function wi_tinymce_wpcom_core_external_plugins() {
	$external = array();
	foreach ( wi_tinymce_wpcom_core_plugin_slugs() as $slug ) {
		$external[ $slug ] = includes_url( 'js/tinymce/plugins/' . $slug . '/plugin.js' );
	}
	return $external;
}

/**
 * Core TMCE plugin map as a JSON object (kept for the inline script).
 *
 * @return string
 */
function wi_tinymce_wpcom_core_external_plugins_json() {
	return wp_json_encode( wi_tinymce_wpcom_core_external_plugins() );
}

/**
 * Rewrite a cache-prefixed TinyMCE asset URL to wp-includes.
 *
 * Two measured broken bases (both exist, neither is host-specific in itself):
 *  - WordPress.com / Jetpack / Autoptimize: `/_jb_static/...`
 *  - WP-Optimize minify/merge: `/wp-content/cache/wpo-minify/<hash>/assets/...`
 *    Measured 2026-10-06 on lebedeinenlebenstraum.com: `tinymce.baseURL` pointed at the
 *    wpo-minify base, which has no `themes/` directory — `themes/modern/theme.min.js`
 *    returned 404 and `wp.editor.initialize()` aborted silently.
 *
 * The match is deliberately TIGHT. This function also runs on `script_loader_src` /
 * `style_loader_src` (every script/style), so a loose `/themes/` or `/plugins/` match would
 * turn a foreign cache-prefixed theme/plugin asset into a TinyMCE URL (pruefer finding
 * 2026-10-06). Therefore:
 *  - an explicit `/tinymce/` segment in the URL is mapped directly, and
 *  - the WP-Optimize form — which has NO `tinymce` segment, because TinyMCE derives its base
 *    from the bundle dir (`.../cache/wpo-minify/<hash>/assets`) — only matches when the path
 *    carries a KNOWN TinyMCE theme/skin/plugin slug, and
 *  - the last-resort branch maps only a cache-RELATIVE remainder that is itself a known
 *    TinyMCE path; a remainder already containing `wp-includes/` is left untouched so no
 *    double prefix can form (`wp-includes/js/wp-includes/js/...`).
 * Everything else is returned untouched.
 *
 * @param string $src Asset URL.
 * @return string
 */
function wi_tinymce_wpcom_rewrite_asset_url( $src ) {
	if ( ! is_string( $src ) ) {
		return $src;
	}
	$has_jb_static = false !== strpos( $src, '_jb_static' );
	$has_wpo       = false !== strpos( $src, 'wpo-minify' );
	if ( ! $has_jb_static && ! $has_wpo ) {
		return $src;
	}

	// 1. Explicit TinyMCE segment anywhere in the path.
	if ( preg_match( '#/tinymce/themes/([^/]+)/([^?]+)#', $src, $theme_m ) ) {
		return includes_url( 'js/tinymce/themes/' . $theme_m[1] . '/' . $theme_m[2] );
	}
	if ( preg_match( '#/tinymce/plugins/([^/]+)/([^?]+)#', $src, $plugin_m ) ) {
		return includes_url( 'js/tinymce/plugins/' . $plugin_m[1] . '/' . $plugin_m[2] );
	}
	if ( preg_match( '#/tinymce/skins/([^/]+)/([^?]+)#', $src, $skin_m ) ) {
		return includes_url( 'js/tinymce/skins/' . $skin_m[1] . '/' . $skin_m[2] );
	}
	// WP.com may serve /_jb_static/<ver>/tinymce/... without the leading /tinymce/themes form.
	if ( preg_match( '#/_jb_static/[^/]+/([^?]+)#', $src, $matches ) ) {
		$path = $matches[1];
		if ( false !== strpos( $path, 'tinymce/' ) ) {
			$rel = substr( $path, strpos( $path, 'tinymce/' ) );
			return includes_url( 'js/' . $rel );
		}
	}

	// 2. Cache base WITHOUT a `tinymce` segment (WP-Optimize). Only known TinyMCE slugs.
	if ( preg_match( '#/themes/([^/]+)/([^?]+)#', $src, $theme_m ) && in_array( $theme_m[1], array( 'modern', 'inlite' ), true ) ) {
		return includes_url( 'js/tinymce/themes/' . $theme_m[1] . '/' . $theme_m[2] );
	}
	if ( preg_match( '#/skins/([^/]+)/([^?]+)#', $src, $skin_m ) && in_array( $skin_m[1], array( 'lightgray', 'wordpress' ), true ) ) {
		return includes_url( 'js/tinymce/skins/' . $skin_m[1] . '/' . $skin_m[2] );
	}
	if ( preg_match( '#/plugins/([^/]+)/([^?]+)#', $src, $plugin_m ) && in_array( $plugin_m[1], wi_tinymce_wpcom_core_plugin_slugs(), true ) ) {
		return includes_url( 'js/tinymce/plugins/' . $plugin_m[1] . '/' . $plugin_m[2] );
	}

	// 3. Last resort: a cache-prefixed path that names a TinyMCE core asset but did not match a
	//    more specific branch above (typically `.../assets/tinymce/tinymce.min.js`). This branch
	//    is anchored as strictly as the others — only a cache-RELATIVE remainder is mapped, and
	//    only when it is a KNOWN TinyMCE path. A remainder that already carries `wp-includes/`
	//    is left untouched: mapping it would double the prefix
	//    (`includes_url('js/')` + `wp-includes/js/...` = `wp-includes/js/wp-includes/js/...`).
	$rel = null;
	if ( preg_match( '#^https?://[^/]+/_jb_static/[^/]+/(.+)$#', $src, $rel_m ) ) {
		$rel = $rel_m[1];
	} elseif ( preg_match( '#^https?://[^/]+/wp-content/cache/wpo-minify/[^/]+/assets/(.+)$#', $src, $rel_m ) ) {
		$rel = $rel_m[1];
	}
	if ( null !== $rel && false === strpos( $rel, 'wp-includes/' ) ) {
		if ( preg_match( '#^tinymce/([^?]+)$#', $rel, $rel_t ) ) {
			return includes_url( 'js/tinymce/' . $rel_t[1] );
		}
		if ( preg_match( '#^themes/(modern|inlite)/([^?]+)$#', $rel, $rel_th ) ) {
			return includes_url( 'js/tinymce/themes/' . $rel_th[1] . '/' . $rel_th[2] );
		}
		if ( preg_match( '#^skins/(lightgray|wordpress)/([^?]+)$#', $rel, $rel_sk ) ) {
			return includes_url( 'js/tinymce/skins/' . $rel_sk[1] . '/' . $rel_sk[2] );
		}
		if ( preg_match( '#^plugins/([^/]+)/([^?]+)$#', $rel, $rel_pl ) && in_array( $rel_pl[1], wi_tinymce_wpcom_core_plugin_slugs(), true ) ) {
			return includes_url( 'js/tinymce/plugins/' . $rel_pl[1] . '/' . $rel_pl[2] );
		}
	}
	return $src;
}

/**
 * @param string $src Script URL.
 * @return string
 */
function wi_tinymce_wpcom_script_loader_src( $src ) {
	return wi_tinymce_wpcom_rewrite_asset_url( $src );
}

/**
 * @param string $src Style URL.
 * @return string
 */
function wi_tinymce_wpcom_style_loader_src( $src ) {
	return wi_tinymce_wpcom_rewrite_asset_url( $src );
}

/**
 * Decode an external-plugin map coming from WordPress (array or JSON string).
 *
 * @param array|string $existing Map as array, or as the JSON string WordPress stores.
 * @return array
 */
function wi_tinymce_wpcom_decode_external_plugins( $existing ) {
	if ( is_string( $existing ) && '' !== $existing ) {
		$decoded = json_decode( $existing, true );
		return is_array( $decoded ) ? $decoded : array();
	}
	return is_array( $existing ) ? $existing : array();
}

/**
 * The external-plugin map this site actually registered for TinyMCE in this request.
 *
 * WordPress builds the per-editor `external_plugins` ONLY for the first editor it parses
 * (`if ( empty( self::$first_init ) )`). If that first editor is a teeny editor, the branch
 * that applies `mce_external_plugins` is skipped and EVERY later editor on the page gets no
 * external_plugins — the plugin scripts are then never loaded and the toolbar buttons
 * (`custom_dropdown`, `trustindex`) stay dead. Measured 2026-10-06 on
 * admin.php?page=webinarignition_settings&tab=general: `webinarignition_footer_text` is a
 * teeny editor and registered first, so `mce_external_plugins` was never applied at all.
 *
 * @return array
 */
function wi_tinymce_wpcom_registered_external_plugins() {
	$plugins = apply_filters( 'mce_external_plugins', array() );
	if ( ! is_array( $plugins ) ) {
		return array();
	}
	$out = array();
	foreach ( $plugins as $slug => $url ) {
		if ( is_string( $url ) ) {
			// WP core normalises the scheme inside the first-init branch; we bypass it on the
			// teeny path, so do it here (e.g. trustindex registers an http URL).
			$url = function_exists( 'set_url_scheme' ) ? set_url_scheme( $url ) : $url;
		}
		$out[ $slug ] = $url;
	}
	return $out;
}

/**
 * Core slugs plus every registered external plugin (core slugs win on conflicts).
 *
 * @return array
 */
function wi_tinymce_wpcom_full_external_plugins() {
	$out = wi_tinymce_wpcom_registered_external_plugins();
	foreach ( wi_tinymce_wpcom_core_external_plugins() as $slug => $url ) {
		if ( ! array_key_exists( $slug, $out ) ) {
			$out[ $slug ] = $url;
		}
	}
	return $out;
}

/**
 * Full external-plugin map as a JSON object (for the inline script).
 *
 * @return string
 */
function wi_tinymce_wpcom_full_external_plugins_json() {
	return wp_json_encode( wi_tinymce_wpcom_full_external_plugins() );
}

/**
 * Merge external TinyMCE plugin maps — never replace.
 *
 * WordPress core builds `external_plugins` from `apply_filters( 'mce_external_plugins', ... )`,
 * so it already holds WebinarIgnition's own `custom_dropdown` (the merge-tag/placeholder
 * button, registered in webinarignition.php:register_custom_editor_plugin()) and any
 * third-party one (e.g. `trustindex`). Replacing that map dropped them from the editor
 * (measured 2026-10-06 on admin.php?page=webinarignition_settings&tab=general: toolbar had
 * `custom_dropdown` and `trustindex`, but external_plugins only the 21 core slugs).
 *
 * Rules: keep every existing entry; repair only cache-prefixed CORE slugs to their core path;
 * add core slugs where missing. Returns a plain array — the caller JSON-encodes it because
 * `tiny_mce_before_init` consumers (WP's _parse_init) need a JSON string.
 *
 * @param array|string $existing Existing map (array, or JSON string from an earlier pass).
 * @return array
 */
function wi_tinymce_wpcom_merge_external_plugins( $existing ) {
	$existing = wi_tinymce_wpcom_decode_external_plugins( $existing );

	$out = array();
	foreach ( $existing as $slug => $url ) {
		if ( ! is_string( $url ) ) {
			$out[ $slug ] = $url;
			continue;
		}
		$fixed = wi_tinymce_wpcom_rewrite_asset_url( $url );
		if (
			( false !== strpos( $fixed, '_jb_static' ) || false !== strpos( $fixed, 'wpo-minify' ) )
			&& in_array( $slug, wi_tinymce_wpcom_core_plugin_slugs(), true )
		) {
			// Still cache-prefixed and it is a core plugin -> safe core path.
			$fixed = includes_url( 'js/tinymce/plugins/' . $slug . '/plugin.js' );
		}
		$out[ $slug ] = $fixed;
	}

	foreach ( wi_tinymce_wpcom_core_external_plugins() as $slug => $url ) {
		if ( ! array_key_exists( $slug, $out ) ) {
			$out[ $slug ] = $url;
		}
	}

	return $out;
}

/**
 * Point TinyMCE skin/theme at core paths and merge (not replace) external_plugins.
 *
 * `theme_url` must be the theme FILE, not its folder: TinyMCE loads `theme_url` verbatim
 * (`theme_url ? load(theme_url) : load(baseURL + "themes/" + name + "/theme" + suffix + ".js")`,
 * read from the shipped tinymce.min.js). A folder URL is requested as-is and 403s. Measured
 * 2026-10-06 on lebedeinenlebenstraum.com: `.../themes/modern/?wp-mce-49110-20250317` → 403.
 *
 * @param array $init TinyMCE init.
 * @return array
 */
function wi_tinymce_wpcom_before_init( $init ) {
	$suffix            = ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) ? '' : '.min';
	$init['skin']      = 'lightgray';
	$init['skin_url']  = includes_url( 'js/tinymce/skins/lightgray' );
	$init['theme_url'] = includes_url( 'js/tinymce/themes/modern/theme' . $suffix . '.js' );

	// Merge, never replace: keep custom_dropdown / trustindex / any other external plugin.
	// Must be a JSON *string*: WordPress' _parse_init() prints a raw string starting with
	// `{` as the object literal, but turns a PHP array into the literal "Array" (measured
	// 2026-10-06 -> `external_plugins:"Array"` in mceInit). WP core itself stores
	// `wp_json_encode( $mce_external_plugins )`, so we do the same.
	$existing = isset( $init['external_plugins'] ) ? $init['external_plugins'] : array();
	$existing = wi_tinymce_wpcom_decode_external_plugins( $existing );
	if ( empty( $existing ) ) {
		// WordPress left it empty — e.g. the page's first editor was a teeny editor, so the
		// `mce_external_plugins` branch never ran and no editor got an external_plugins map.
		// Pull what this site registered so TinyMCE loads custom_dropdown / trustindex.
		$existing = wi_tinymce_wpcom_registered_external_plugins();
	}
	$init['external_plugins'] = wp_json_encode( wi_tinymce_wpcom_merge_external_plugins( $existing ) );

	return $init;
}

/**
 * Rewrite external TinyMCE plugin URLs registered via mce_external_plugins.
 *
 * Only known TinyMCE slugs are rewritten; a caller's own plugin URL
 * (custom_dropdown -> webinarignition-tiny-mce.js, trustindex, ...) is left untouched.
 *
 * @param array $plugins Plugin slug => URL.
 * @return array
 */
function wi_tinymce_wpcom_mce_external_plugins( $plugins ) {
	if ( ! is_array( $plugins ) ) {
		return $plugins;
	}
	foreach ( $plugins as $slug => $url ) {
		if ( ! is_string( $url ) ) {
			continue;
		}
		$fixed = wi_tinymce_wpcom_rewrite_asset_url( $url );
		if (
			( false !== strpos( $fixed, '_jb_static' ) || false !== strpos( $fixed, 'wpo-minify' ) )
			&& in_array( $slug, wi_tinymce_wpcom_core_plugin_slugs(), true )
		) {
			$fixed = includes_url( 'js/tinymce/plugins/' . $slug . '/plugin.js' );
		}
		$plugins[ $slug ] = $fixed;
	}
	return $plugins;
}

/**
 * Force core TinyMCE baseURL before wp.editor initializes.
 *
 * Hooked two ways, because there are two very different page shapes:
 *  - `after_wp_tiny_mce`: fires when WordPress registered editor settings server-side
 *    (wp-admin). Does NOT fire on the live console — there the editors are built lazily by
 *    our JS, so `_WP_Editors::$mce_settings` is empty and `editor_js()` returns before the
 *    action (measured 2026-10-06 on lebedeinenlebenstraum.com: the action never fired, the
 *    preinit script was absent, `tinymce.baseURL` stayed on the wpo-minify path).
 *  - `wp_footer`: fires on the front-end console (the theme calls wp_footer()). This is the
 *    hook that actually reaches the console; the script is idempotent and re-checks the gate.
 *
 * The script both patches immediately and again on DOMContentLoaded, so it lands after the
 * (possibly bundled/deferred) TinyMCE core has run but before any user opens an editor.
 */
function wi_tinymce_wpcom_patch_preinit_script() {
	static $printed = false;
	if ( $printed ) {
		return;
	}
	if ( ! wi_editor_host_should_apply_wpcom_tinymce_fix() ) {
		return;
	}
	$printed = true;
	$base  = includes_url( 'js/tinymce' );
	$skin  = includes_url( 'js/tinymce/skins/lightgray' );
	// theme_url must be the theme FILE (TinyMCE loads it verbatim), not the folder — a folder
	// 403s. See wi_tinymce_wpcom_before_init().
	$suffix = ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) ? '' : '.min';
	$theme  = includes_url( 'js/tinymce/themes/modern/theme' . $suffix . '.js' );
	// Full map (core + every registered external plugin, e.g. custom_dropdown / trustindex):
	// TinyMCE loads external_plugins itself, so an editor whose mceInit has none still gets
	// its buttons back.
	$ext    = wi_tinymce_wpcom_full_external_plugins_json();
	?>
	<script>
	(function(){
		var base=<?php echo wp_json_encode( $base ); ?>,skin=<?php echo wp_json_encode( $skin ); ?>,theme=<?php echo wp_json_encode( $theme ); ?>,ext=<?php echo $ext; ?>;
		// Merge external_plugins: keep custom_dropdown / trustindex, repair cache-prefixed
		// core entries, add missing core slugs. Never replace the whole map.
		function wiMergeExternalPlugins(cur){
			var out={},k;
			if(typeof cur==='string'){try{cur=JSON.parse(cur);}catch(e){cur=null;}}
			if(cur&&typeof cur==='object'){for(k in cur){if(Object.prototype.hasOwnProperty.call(cur,k)){out[k]=cur[k];}}}
			for(k in ext){
				if(!Object.prototype.hasOwnProperty.call(ext,k)){continue;}
				var c=out[k];
				if(c===undefined){out[k]=ext[k];continue;}
				if(typeof c==='string'&&/(_jb_static|wpo-minify)/.test(c)){out[k]=ext[k];}
			}
			return out;
		}
		function wiPatchTinyMcePreInit(){
			if(!window.tinyMCEPreInit){return false;}
			tinyMCEPreInit.baseURL=base;
			if(typeof tinymce!=='undefined'&&tinymce){tinymce.baseURL=base;}
			if(!window.wiTinymceCorePaths){window.wiTinymceCorePaths={};}
			window.wiTinymceCorePaths.base_url=base;
			window.wiTinymceCorePaths.skin_url=skin;
			window.wiTinymceCorePaths.theme_url=theme;
			if(tinyMCEPreInit.mceInit){
				Object.keys(tinyMCEPreInit.mceInit).forEach(function(id){
					var s=tinyMCEPreInit.mceInit[id];
					if(!s){return;}
					s.skin_url=skin;
					s.theme_url=theme;
					s.external_plugins=wiMergeExternalPlugins(s.external_plugins);
				});
			}
			return true;
		}
		wiPatchTinyMcePreInit();
		document.addEventListener('DOMContentLoaded',wiPatchTinyMcePreInit);
	})();
	</script>
	<?php
}

/**
 * Is WP-Optimize's minify module actually SWITCHED ON?
 *
 * The plugin being installed is not enough: on a site that ships WP-Optimize with minify off,
 * the fix must not run. `enabled` is WP-Optimize's master minify switch; the JS switches are
 * fallbacks for older configs.
 *
 * @return bool|null True = active, false = present but off, null = cannot tell.
 */
function wi_editor_host_wpo_minify_is_active() {
	if ( function_exists( 'wp_optimize_minify_config' ) ) {
		try {
			$config = wp_optimize_minify_config();
			if ( is_object( $config ) && method_exists( $config, 'get' ) ) {
				$enabled = $config->get( 'enabled' );
				if ( null !== $enabled ) {
					return (bool) $enabled;
				}
			}
		} catch ( \Throwable $e ) {
			// Unreadable config object -> fall through to the stored option.
			unset( $e );
		}
	}

	$config = get_option( 'wpo_minify_config' );
	if ( is_array( $config ) ) {
		foreach ( array( 'enabled', 'enable_js', 'enable_js_minification', 'enable_merging_of_js' ) as $key ) {
			if ( array_key_exists( $key, $config ) ) {
				return (bool) $config[ $key ];
			}
		}
		return null;
	}

	return null;
}

/**
 * Is Autoptimize's JS optimization actually SWITCHED ON?
 *
 * @return bool|null True = active, false = present but off, null = cannot tell.
 */
function wi_editor_host_autoptimize_is_active() {
	$js = get_option( 'autoptimize_js' );
	if ( is_string( $js ) && '' !== $js ) {
		return in_array( strtolower( $js ), array( 'on', '1', 'true' ), true );
	}
	return null;
}

/**
 * True when a JS minify/merge layer is ACTIVE and relocates TinyMCE assets.
 *
 * Detection is cheap (no disk scan) and available by `init`:
 *  - WP-Optimize loads its main class `WP_Optimize` / defines `WPO_VERSION` in the plugin boot
 *    file; `wp_optimize()` / `wp_optimize_minify_config()` are its documented globals. Only
 *    when its minify is on (see wi_editor_host_wpo_minify_is_active()) is the fix applied.
 *  - Autoptimize defines `AUTOPTIMIZE_PLUGIN_VERSION` / `autoptimize()`; only when its JS
 *    optimization is on (wi_editor_host_autoptimize_is_active()) is the fix applied.
 *
 * If the on/off state cannot be read (null) we keep the previous behaviour (true) rather than
 * risk breaking a host we cannot inspect — hosts without the plugin return false and stay
 * byte-identical. A false positive is harmless anyway: the fix only restores WP core defaults
 * (TinyMCE baseURL back to `wp-includes/js/tinymce`), and the URL rewrites now only touch URLs
 * that carry a cache prefix AND a known TinyMCE slug.
 *
 * @return bool
 */
function wi_editor_host_has_js_minify_plugin() {
	$has_wpo = class_exists( 'WP_Optimize' )
		|| defined( 'WPO_VERSION' )
		|| function_exists( 'wp_optimize' )
		|| function_exists( 'wp_optimize_minify_config' );
	if ( $has_wpo ) {
		$active = wi_editor_host_wpo_minify_is_active();
		return ( null === $active ) ? true : $active;
	}

	$has_autoptimize = defined( 'AUTOPTIMIZE_PLUGIN_VERSION' )
		|| class_exists( 'autoptimizeMain' )
		|| function_exists( 'autoptimize' );
	if ( $has_autoptimize ) {
		$active = wi_editor_host_autoptimize_is_active();
		return ( null === $active ) ? true : $active;
	}

	return (bool) apply_filters( 'wi_editor_host_has_js_minify_plugin', false );
}

/**
 * True when the TinyMCE rewrite filters should run.
 *
 * Surfaces: wp-admin and the live console (both build an editor). Two reasons qualify:
 *  1. WordPress.com / Jetpack `_jb_static` — unchanged behaviour.
 *  2. An ACTIVE JS minify/merge plugin on any host (WP-Optimize `wpo-minify`, Autoptimize),
 *     which moves TinyMCE under a cache path that has no `themes/` dir and silently kills the
 *     editor. Measured 2026-10-06 on lebedeinenlebenstraum.com (WP-Optimize).
 *
 * @return bool
 */
function wi_editor_host_should_apply_wpcom_tinymce_fix() {
	$is_editor_surface = is_admin()
		|| ( function_exists( 'wi_console_is_request' ) ? wi_console_is_request() : isset( $_GET['console'] ) );

	if ( $is_editor_surface && ( wi_editor_host_is_wpcom() || wi_editor_host_has_js_minify_plugin() ) ) {
		return true;
	}

	// WP.com keeps its escape hatch (filter) when no editor surface matched. Non-WP.com hosts
	// without an active minify plugin are untouched, exactly as before.
	if ( wi_editor_host_is_wpcom() ) {
		return (bool) apply_filters( 'wi_editor_host_apply_wpcom_tinymce_fix', false );
	}

	return false;
}

/**
 * Register TinyMCE asset filters (wp-admin + live console).
 *
 * Priority 20, not 1: the console detector `wi_console_is_request()` is not defined until
 * Wi's own init runs (measured 2026-10-06 on lebedeinenlebenstraum.com: at `init` priority 1
 * `function_exists('wi_console_is_request')` is false, so the gate could never be true on the
 * front-end console — the WP-Optimize fix silently never registered). Scripts are printed much
 * later (wp_head/wp_footer), so priority 20 still beats every print path.
 */
function wi_tinymce_wpcom_fix_bootstrap() {
	if ( ! wi_editor_host_should_apply_wpcom_tinymce_fix() ) {
		return;
	}
	add_filter( 'script_loader_src', 'wi_tinymce_wpcom_script_loader_src', 999 );
	add_filter( 'style_loader_src', 'wi_tinymce_wpcom_style_loader_src', 999 );
	add_filter( 'tiny_mce_before_init', 'wi_tinymce_wpcom_before_init', 999 );
	add_filter( 'mce_external_plugins', 'wi_tinymce_wpcom_mce_external_plugins', 999 );
	add_action( 'after_wp_tiny_mce', 'wi_tinymce_wpcom_patch_preinit_script', 1 );
	// The live console builds editors lazily (no server-side mce_settings), so
	// `after_wp_tiny_mce` never fires there. wp_footer always does.
	add_action( 'wp_footer', 'wi_tinymce_wpcom_patch_preinit_script', 99 );
}
add_action( 'init', 'wi_tinymce_wpcom_fix_bootstrap', 20 );
