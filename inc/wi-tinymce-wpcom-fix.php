<?php
/**
 * Force WordPress core TinyMCE assets on WP.com when Jetpack _jb_static CDN 404s.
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
 * Rewrite broken _jb_static TinyMCE URLs to wp-includes.
 *
 * @param string $src Asset URL.
 * @return string
 */
function wi_tinymce_wpcom_rewrite_asset_url( $src ) {
	if ( ! is_string( $src ) || false === strpos( $src, '_jb_static' ) ) {
		return $src;
	}
	// WP.com may serve /_jb_static/themes/... without a hash segment (404 on console).
	if ( preg_match( '#/themes/([^/]+)/([^?]+)#', $src, $theme_m ) ) {
		return includes_url( 'js/tinymce/themes/' . $theme_m[1] . '/' . $theme_m[2] );
	}
	if ( preg_match( '#/plugins/([^/]+)/([^?]+)#', $src, $plugin_m ) ) {
		return includes_url( 'js/tinymce/plugins/' . $plugin_m[1] . '/' . $plugin_m[2] );
	}
	if ( preg_match( '#/skins/([^/]+)/([^?]+)#', $src, $skin_m ) ) {
		return includes_url( 'js/tinymce/skins/' . $skin_m[1] . '/' . $skin_m[2] );
	}
	if ( preg_match( '#/_jb_static/[^/]+/([^?]+)#', $src, $matches ) ) {
		$path = $matches[1];
		if ( false !== strpos( $path, 'tinymce/' ) ) {
			$rel = substr( $path, strpos( $path, 'tinymce/' ) );
			return includes_url( 'js/' . $rel );
		}
	}
	if ( false !== strpos( $src, 'tinymce' ) ) {
		return preg_replace( '#https?://[^/]+/_jb_static/[^/]*/#', includes_url( 'js/' ), $src );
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

function wi_tinymce_wpcom_core_external_plugins_json() {
	$slugs = array(
		'charmap', 'colorpicker', 'compat3x', 'directionality', 'fullscreen', 'hr', 'image', 'lists',
		'media', 'paste', 'tabfocus', 'textcolor', 'wordpress', 'wpautoresize', 'wpdialogs', 'wpeditimage',
		'wpemoji', 'wpgallery', 'wplink', 'wptextpattern', 'wpview',
	);
	$external = array();
	foreach ( $slugs as $slug ) {
		$external[ $slug ] = includes_url( 'js/tinymce/plugins/' . $slug . '/plugin.js' );
	}
	return wp_json_encode( $external );
}

/**
 * Point TinyMCE skin/theme at core paths.
 *
 * @param array $init TinyMCE init.
 * @return array
 */
function wi_tinymce_wpcom_before_init( $init ) {
	$init['skin']              = 'lightgray';
	$init['skin_url']          = includes_url( 'js/tinymce/skins/lightgray' );
	$init['theme_url']         = includes_url( 'js/tinymce/themes/modern' );
	$init['external_plugins']  = wi_tinymce_wpcom_core_external_plugins_json();
	return $init;
}

/**
 * Rewrite external TinyMCE plugin URLs registered via mce_external_plugins.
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
		if ( false !== strpos( $fixed, '_jb_static' ) ) {
			$fixed = includes_url( 'js/tinymce/plugins/' . $slug . '/plugin.js' );
		}
		$plugins[ $slug ] = $fixed;
	}
	return $plugins;
}

/**
 * Force core TinyMCE baseURL before wp.editor initializes (WP.com _jb_static plugins 404).
 */
function wi_tinymce_wpcom_patch_preinit_script() {
	if ( ! wi_editor_host_should_apply_wpcom_tinymce_fix() ) {
		return;
	}
	$base  = includes_url( 'js/tinymce' );
	$skin  = includes_url( 'js/tinymce/skins/lightgray' );
	$theme = includes_url( 'js/tinymce/themes/modern' );
	$ext   = wi_tinymce_wpcom_core_external_plugins_json();
	?>
	<script>
	(function(){
		var base=<?php echo wp_json_encode( $base ); ?>,skin=<?php echo wp_json_encode( $skin ); ?>,theme=<?php echo wp_json_encode( $theme ); ?>,ext=<?php echo $ext; ?>;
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
					s.external_plugins=ext;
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
 * True when WP.com TinyMCE rewrite filters should run (wp-admin or live console).
 */
function wi_editor_host_should_apply_wpcom_tinymce_fix() {
	if ( ! wi_editor_host_is_wpcom() ) {
		return false;
	}
	if ( is_admin() ) {
		return true;
	}
	// Live console is front-end — was missing before P39b, caused theme.js 404.
	// #A2134: canonical detector, the pretty URL /wi-console/<id>/ carries no ?console.
	if ( function_exists( 'wi_console_is_request' ) ? wi_console_is_request() : isset( $_GET['console'] ) ) {
		return true;
	}
	return (bool) apply_filters( 'wi_editor_host_apply_wpcom_tinymce_fix', false );
}

/**
 * Register WP.com TinyMCE asset filters (wp-admin + live console).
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
}
add_action( 'init', 'wi_tinymce_wpcom_fix_bootstrap', 1 );
