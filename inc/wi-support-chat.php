<?php
/**
 * Tawk.to support chat: only for logged-in admins on WI admin screens and WI frontend flows.
 * Participants never load this script. User can hide for 24h or forever (cookie).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_is_wi_page' ) ) {
	/**
	 * True when the current frontend request is a WI-owned surface (registration, TY, room, etc.).
	 *
	 * @return bool
	 */
	function wi_is_wi_page() {
		if ( '' !== (string) get_query_var( 'webinarignition_page' ) ) {
			return true;
		}
		if ( defined( 'WI_ASSET_NEEDED' ) && WI_ASSET_NEEDED ) {
			return true;
		}
		if ( isset( $_GET['confirmed'] ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_tawk_is_hidden_by_user' ) ) {
	/**
	 * Cookie set by the hide pill (24h or forever).
	 *
	 * @return bool
	 */
	function wi_tawk_is_hidden_by_user() {
		if ( empty( $_COOKIE['wi_tawk_hide'] ) ) {
			return false;
		}
		$val = sanitize_key( wp_unslash( (string) $_COOKIE['wi_tawk_hide'] ) );
		return ( '24h' === $val || 'forever' === $val );
	}
}

if ( ! function_exists( 'wi_load_tawkto_support' ) ) {
	/**
	 * Print Tawk.to embed + hide pill for focus mode (admin-only).
	 *
	 * @return void
	 */
	function wi_load_tawkto_support() {
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( is_admin() ) {
			$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
			if ( false === strpos( $page, 'webinarignition' ) ) {
				return;
			}
		} elseif ( ! wi_is_wi_page() ) {
			return;
		}

		if ( wi_tawk_is_hidden_by_user() ) {
			return;
		}

		$embed_url = 'https://embed.tawk.to/60041d64a9a34e36b96d49b5/1es8166a2';

		$label_toggle  = esc_html__( 'Webinar Support-Chat ausblenden', 'webinar-ignition' );
		$label_24h     = esc_html__( 'Für 24 Stunden', 'webinar-ignition' );
		$label_forever = esc_html__( 'Für immer', 'webinar-ignition' );

		echo '<!-- WI Tawk.to (admin-only) -->' . "\n";
		echo '<script type="text/javascript">' . "\n";
		echo 'var Tawk_API=Tawk_API||{}, Tawk_LoadStart=new Date();' . "\n";
		echo '(function(){' . "\n";
		echo 'var s1=document.createElement("script"),s0=document.getElementsByTagName("script")[0];' . "\n";
		echo 's1.async=true;' . "\n";
		echo 's1.src=' . wp_json_encode( $embed_url, JSON_UNESCAPED_SLASHES ) . ';' . "\n";
		echo 's1.charset="UTF-8";' . "\n";
		echo 's1.setAttribute("crossorigin","*");' . "\n";
		echo 's0.parentNode.insertBefore(s1,s0);' . "\n";
		echo '})();' . "\n";
		echo '</script>' . "\n";

		echo '<div id="wi-tawk-hide" class="wi-tawk-hide-pill" style="position:fixed;z-index:2147483646;right:12px;font:13px/1.35 -apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif">';
		echo '<button type="button" class="wi-tawk-hide-toggle" data-wi-tawk-toggle style="background:#fff;border:1px solid #c3c4c7;border-radius:999px;padding:6px 12px;cursor:pointer;box-shadow:0 1px 4px rgba(0,0,0,.08);color:#1d2327">' . $label_toggle . ' <span aria-hidden="true">▾</span></button>';
		echo '<div data-wi-tawk-menu hidden class="wi-tawk-hide-menu" style="margin-top:6px;background:#fff;border:1px solid #c3c4c7;border-radius:8px;box-shadow:0 4px 14px rgba(0,0,0,.12);padding:4px;display:none;flex-direction:column;min-width:180px">';
		echo '<button type="button" data-wi-tawk-hide="24h" class="wi-tawk-hide-opt" style="text-align:left;background:transparent;border:0;padding:9px 12px;cursor:pointer;border-radius:6px;color:#1d2327;width:100%">' . $label_24h . '</button>';
		echo '<button type="button" data-wi-tawk-hide="forever" class="wi-tawk-hide-opt" style="text-align:left;background:transparent;border:0;padding:9px 12px;cursor:pointer;border-radius:6px;color:#1d2327;width:100%">' . $label_forever . '</button>';
		echo '</div></div>' . "\n";
		echo '<style>.wi-tawk-hide-opt:hover{background:#f0f0f1!important}.wi-tawk-hide-pill{top:12px} body.admin-bar .wi-tawk-hide-pill,body.wp-admin .wi-tawk-hide-pill{top:calc(32px + 1cm)}</style>' . "\n";
		echo '<script type="text/javascript">' . "\n";
		echo '(function(){' . "\n";
		echo 'var root=document.getElementById("wi-tawk-hide");' . "\n";
		echo 'if(!root)return;' . "\n";
		echo 'var menu=root.querySelector("[data-wi-tawk-menu]");' . "\n";
		echo 'var toggle=root.querySelector("[data-wi-tawk-toggle]");' . "\n";
		echo 'if(toggle&&menu){toggle.addEventListener("click",function(e){e.preventDefault();var open=menu.hasAttribute("hidden");if(open){menu.removeAttribute("hidden");menu.style.display="flex";}else{menu.setAttribute("hidden","hidden");menu.style.display="none";}});}' . "\n";
		echo 'function wiTawkApplyHide(mode){' . "\n";
		echo 'var maxAge=(mode==="forever")?(60*60*24*3650):(60*60*24);' . "\n";
		echo 'document.cookie="wi_tawk_hide="+encodeURIComponent(mode)+";path=/;max-age="+maxAge+";SameSite=Lax"+(window.location&&window.location.protocol==="https:"?";Secure":"");' . "\n";
		echo 'try{' . "\n";
		echo 'if(window.Tawk_API&&typeof Tawk_API.hideWidget==="function"){Tawk_API.hideWidget();}' . "\n";
		echo 'else{' . "\n";
		echo 'var prev=(window.Tawk_API&&Tawk_API.onLoad)?Tawk_API.onLoad:null;' . "\n";
		echo 'window.Tawk_API=window.Tawk_API||{};' . "\n";
		echo 'Tawk_API.onLoad=function(){if(typeof prev==="function"){try{prev();}catch(e1){}}try{if(Tawk_API&&typeof Tawk_API.hideWidget==="function"){Tawk_API.hideWidget();}}catch(e2){}};' . "\n";
		echo '}' . "\n";
		echo '}catch(e3){}' . "\n";
		echo 'if(root.parentNode){root.parentNode.removeChild(root);}' . "\n";
		echo '}' . "\n";
		echo 'root.querySelectorAll("[data-wi-tawk-hide]").forEach(function(b){' . "\n";
		echo 'b.addEventListener("click",function(e){e.preventDefault();var m=b.getAttribute("data-wi-tawk-hide");if(m==="24h"||m==="forever"){wiTawkApplyHide(m);}});' . "\n";
		echo '});' . "\n";
		echo '})();' . "\n";
		echo '</script>' . "\n";
	}

	add_action( 'wp_footer', 'wi_load_tawkto_support', 99 );
	add_action( 'admin_footer', 'wi_load_tawkto_support', 99 );
}

