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
		// wi_needs_participant_js_protection() reaches this from option filters that can fire
		// before $GLOBALS['wp_query'] exists (plugins_loaded); get_query_var() would fatal there.
		if ( isset( $GLOBALS['wp_query'] ) && '' !== (string) get_query_var( 'webinarignition_page' ) ) {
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

if ( ! function_exists( 'wi_tawk_is_webinar_room_surface' ) ) {
	/**
	 * Live/replay room surfaces where the sidebar toggle sits mid-right (40vh).
	 *
	 * @return bool
	 */
	function wi_tawk_is_webinar_room_surface() {
		// Same guard as in wi_is_wi_page() above: no query object yet, no query var to read.
		$page = isset( $GLOBALS['wp_query'] ) ? (string) get_query_var( 'webinarignition_page' ) : '';
		if ( in_array( $page, array( 'webinar', 'replay_custom', 'preview-replay', 'replay_page' ), true ) ) {
			return true;
		}
		if ( isset( $_GET['watch_type'] ) ) {
			$watch = sanitize_key( wp_unslash( (string) $_GET['watch_type'] ) );
			if ( in_array( $watch, array( 'live', 'replay' ), true ) ) {
				return true;
			}
		}
		// Clean room URLs (?wi_id=..&wi_state=live|replay&lid=..) carry no ?live/?webinar pair.
		if ( ! empty( $_GET['wi_state'] ) ) {
			$state = sanitize_key( wp_unslash( (string) $_GET['wi_state'] ) );
			if ( in_array( $state, array( 'live', 'replay' ), true ) ) {
				return true;
			}
		}
		if ( isset( $_GET['live'] ) && ( isset( $_GET['webinar'] ) || isset( $_GET['webinarignition'] ) ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_tawk_room_widget_nudge_css' ) ) {
	/**
	 * Live/replay room: shift site-wide Tawk side-tab up 3cm (sidebar toggle at 40vh).
	 *
	 * @return string
	 */
	function wi_tawk_room_widget_nudge_css() {
		return 'body.webinar_page #tawk-min-container,body.webinar_page .tawk-min-container,body.webinar_page #tawk-bubble-container{top:calc(50% - 3cm)!important;transform:translateY(-50%)!important}';
	}
}

if ( ! function_exists( 'wi_maybe_add_tawk_room_widget_nudge_css' ) ) {
	/**
	 * @param string $style_handle Enqueued WI stylesheet handle.
	 * @return void
	 */
	function wi_maybe_add_tawk_room_widget_nudge_css( $style_handle ) {
		if ( ! wi_tawk_is_webinar_room_surface() ) {
			return;
		}
		wp_add_inline_style( $style_handle, wi_tawk_room_widget_nudge_css() );
	}
}

if ( ! function_exists( 'wi_print_tawk_room_widget_nudge_script' ) ) {
	/**
	 * Site-wide tawk.to plugin loads async and can override head CSS; nudge for all visitors.
	 *
	 * @return void
	 */
	function wi_print_tawk_room_widget_nudge_script() {
		if ( is_admin() || ! wi_tawk_is_webinar_room_surface() ) {
			return;
		}
		if ( wi_should_suppress_tawk_on_embed_surface() ) {
			return;
		}
		echo '<!-- WI Tawk room nudge (all visitors) -->' . "\n";
		echo '<script type="text/javascript">' . "\n";
		echo 'window.Tawk_API=window.Tawk_API||{};' . "\n";
		echo 'Tawk_API.customStyle={visibility:{desktop:{position:"cr",xOffset:0,yOffset:-113},mobile:{position:"cr",xOffset:0,yOffset:-113}}};' . "\n";
		echo 'function wiTawkNudgeRoomWidget(){var nodes=document.querySelectorAll("#tawk-min-container,.tawk-min-container,#tawk-bubble-container");for(var i=0;i<nodes.length;i++){var el=nodes[i],cs=window.getComputedStyle(el);if(cs.top&&cs.top.indexOf("50")!==-1){el.style.setProperty("top","calc(50% - 3cm)","important");el.style.setProperty("transform","translateY(-50%)","important");}else{el.style.setProperty("margin-top","-3cm","important");}}}' . "\n";
		echo 'var wiTawkPrevOnLoad=Tawk_API.onLoad;' . "\n";
		echo 'Tawk_API.onLoad=function(){if(typeof wiTawkPrevOnLoad==="function"){try{wiTawkPrevOnLoad();}catch(e0){}}try{wiTawkNudgeRoomWidget();}catch(eNudge){}};' . "\n";
		echo '[0,1200,3500,8000,15000].forEach(function(ms){window.setTimeout(function(){try{wiTawkNudgeRoomWidget();}catch(ePoll){}},ms);});' . "\n";
		echo '</script>' . "\n";
	}

	add_action( 'wp_footer', 'wi_print_tawk_room_widget_nudge_script', 5 );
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

if ( ! function_exists( 'wi_should_suppress_tawk_on_embed_surface' ) ) {
	/**
	 * Skip Tawk.to on Advanced iFrame CTA temp pages and other iframe embed loads.
	 *
	 * @return bool
	 */
	function wi_should_suppress_tawk_on_embed_surface() {
		if ( function_exists( 'wi_is_advanced_iframe_cta_embed_page' ) && wi_is_advanced_iframe_cta_embed_page() ) {
			return true;
		}
		if ( isset( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ) {
			$dest = strtolower( sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_SEC_FETCH_DEST'] ) ) );
			if ( 'iframe' === $dest ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_suppress_third_party_tawk_on_cta_embed' ) ) {
	/**
	 * Prevent the site-wide tawkto-live-chat plugin from loading inside CTA iframes.
	 *
	 * @return void
	 */
	function wi_suppress_third_party_tawk_on_cta_embed() {
		if ( ! wi_should_suppress_tawk_on_embed_surface() ) {
			return;
		}
		global $tawkto;
		if ( isset( $tawkto ) && is_object( $tawkto ) ) {
			remove_action( 'wp_footer', array( $tawkto, 'print_embed_code' ) );
		}
	}

	add_action( 'template_redirect', 'wi_suppress_third_party_tawk_on_cta_embed', 20 );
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

		if ( wi_should_suppress_tawk_on_embed_surface() ) {
			return;
		}

		$embed_url = 'https://embed.tawk.to/60041d64a9a34e36b96d49b5/1es8166a2';

		$label_toggle  = esc_html__( 'Webinar Support-Chat ausblenden', 'webinar-ignition' );
		$label_24h     = esc_html__( 'Für 24 Stunden', 'webinar-ignition' );
		$label_forever = esc_html__( 'Für immer', 'webinar-ignition' );
		$label_support = esc_html__( 'Open support', 'webinar-ignition' );

		$support_url = 'https://webinarignition.tawk.help/';

		$wi_tawk_orange       = '#ff7000';
		$wi_tawk_orange_hover = '#e56600';
		$wi_tawk_orange_text  = '#ffffff';

		$nudge_room_widget = ! is_admin() && wi_tawk_is_webinar_room_surface();

		echo '<!-- WI Tawk.to (admin-only) -->' . "\n";
		echo '<script type="text/javascript">' . "\n";
		echo 'var Tawk_API=Tawk_API||{}, Tawk_LoadStart=new Date();' . "\n";
		if ( $nudge_room_widget ) {
			echo 'Tawk_API.customStyle={visibility:{desktop:{position:"cr",xOffset:0,yOffset:-113},mobile:{position:"cr",xOffset:0,yOffset:-113}}};' . "\n";
		}
		echo '(function(){' . "\n";
		echo 'var s1=document.createElement("script"),s0=document.getElementsByTagName("script")[0];' . "\n";
		echo 's1.async=true;' . "\n";
		echo 's1.src=' . wp_json_encode( $embed_url, JSON_UNESCAPED_SLASHES ) . ';' . "\n";
		echo 's1.charset="UTF-8";' . "\n";
		echo 's0.parentNode.insertBefore(s1,s0);' . "\n";
		echo '})();' . "\n";
		echo '</script>' . "\n";

		echo '<div id="wi-tawk-hide" class="wi-tawk-hide-pill" style="position:fixed;z-index:2147483646;right:12px;font:13px/1.35 -apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif">';
		echo '<button type="button" class="wi-tawk-hide-toggle" data-wi-tawk-toggle style="background:' . esc_attr( $wi_tawk_orange ) . ';border:1px solid ' . esc_attr( $wi_tawk_orange_hover ) . ';border-radius:999px;padding:6px 12px;cursor:pointer;box-shadow:0 1px 4px rgba(0,0,0,.12);color:' . esc_attr( $wi_tawk_orange_text ) . '">' . esc_html( $label_toggle ) . ' <span aria-hidden="true">▾</span></button>';
		echo '<div data-wi-tawk-menu hidden class="wi-tawk-hide-menu" style="margin-top:6px;background:#fff;border:1px solid #c3c4c7;border-radius:8px;box-shadow:0 4px 14px rgba(0,0,0,.12);padding:4px;display:none;flex-direction:column;min-width:180px">';
		echo '<button type="button" data-wi-tawk-hide="24h" class="wi-tawk-hide-opt" style="text-align:left;background:transparent;border:0;padding:9px 12px;cursor:pointer;border-radius:6px;color:#1d2327;width:100%">' . esc_html( $label_24h ) . '</button>';
		echo '<button type="button" data-wi-tawk-hide="forever" class="wi-tawk-hide-opt" style="text-align:left;background:transparent;border:0;padding:9px 12px;cursor:pointer;border-radius:6px;color:#1d2327;width:100%">' . esc_html( $label_forever ) . '</button>';
		echo '</div>';
		echo '<a data-wi-tawk-fallback hidden href="' . esc_url( $support_url ) . '" target="_blank" rel="noopener" style="display:none;margin-top:6px;background:' . esc_attr( $wi_tawk_orange ) . ';border:1px solid ' . esc_attr( $wi_tawk_orange_hover ) . ';border-radius:999px;padding:6px 12px;box-shadow:0 1px 4px rgba(0,0,0,.12);color:' . esc_attr( $wi_tawk_orange_text ) . ';text-decoration:none">' . esc_html( $label_support ) . '</a>';
		echo '</div>' . "\n";
		echo '<style>.wi-tawk-hide-toggle:hover{background:' . esc_attr( $wi_tawk_orange_hover ) . '!important}.wi-tawk-hide-opt:hover{background:#f0f0f1!important}.wi-tawk-hide-pill{top:12px;max-width:min(320px,calc(100vw - 24px));box-sizing:border-box}.wi-tawk-hide-toggle,.wi-tawk-hide-pill a[data-wi-tawk-fallback]{max-width:100%;white-space:normal;text-align:left;box-sizing:border-box}@media (max-width:480px){.wi-tawk-hide-pill{left:12px;right:12px;max-width:none}} body.admin-bar .wi-tawk-hide-pill,body.wp-admin .wi-tawk-hide-pill{top:calc(var(--wp-admin--admin-bar--height,32px) + 1cm)}';
		// In the room the pill must not cover the overlay CTA (#A1320). It therefore sits INSIDE the
		// room header row, pinned to its top edge (top = admin-bar height, right:12): the header row
		// (46 px) is the one band that is always above the video column, and with it the CTA panel —
		// the panel is a child of #webinarContent and can never reach up into the header. That holds
		// for every video integration and every viewport, with no width guessing.
		//   - Measured 390x844: admin-bar var 57, header 57..103, floating icon cluster 88..134, CTA
		//     panel 123..323 → pill 57..87 (toggle 30 px), clear of cluster and panel.
		//   - Measured 1440x900: header 32..78, panel top 78 → pill 32..63, clear.
		// The old position (y 142) lay on the cluster and on the panel. The menu and the fallback link
		// hang out of the flow (absolute) so the pill's own footprint stays the toggle alone.
		// Only WP administrators ever see this pill.
		echo 'body#webinarignition.webinar_page #wi-tawk-hide.wi-tawk-hide-pill{top:calc(var(--wp-admin--admin-bar--height,32px) + 48px);bottom:auto;right:12px;left:auto!important;max-width:min(320px,calc(100vw - 24px))}';
		echo 'body#webinarignition.webinar_page #wi-tawk-hide.wi-tawk-hide-pill .wi-tawk-hide-toggle{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}';
		echo 'body#webinarignition.webinar_page #wi-tawk-hide.wi-tawk-hide-pill [data-wi-tawk-menu],body#webinarignition.webinar_page #wi-tawk-hide.wi-tawk-hide-pill a[data-wi-tawk-fallback]{position:absolute;top:100%;right:0;left:auto;margin:6px 0 0}';
		// The old "while the teleprompter is open, dodge to the bottom-left" rule is gone: the pill no
		// longer sits in the video band at all, so the open prompter panel cannot collide with it.
		if ( $nudge_room_widget ) {
			echo ' ' . wi_tawk_room_widget_nudge_css();
		}
		echo '</style>' . "\n";
		echo '<script type="text/javascript">' . "\n";
		echo '(function(){' . "\n";
		echo 'var root=document.getElementById("wi-tawk-hide");' . "\n";
		echo 'if(!root)return;' . "\n";
		echo 'var menu=root.querySelector("[data-wi-tawk-menu]");' . "\n";
		echo 'var toggle=root.querySelector("[data-wi-tawk-toggle]");' . "\n";
		echo 'var fallback=root.querySelector("[data-wi-tawk-fallback]");' . "\n";
		echo 'var wiTawkOrangeDefault=' . wp_json_encode( $wi_tawk_orange ) . ';' . "\n";
		echo 'var wiTawkOrangeHoverDefault=' . wp_json_encode( $wi_tawk_orange_hover ) . ';' . "\n";
		echo 'function wiTawkRgbToHex(rgb){if(!rgb||rgb.indexOf("rgb")!==0){return rgb||"";}var p=rgb.replace(/[^0-9,]/g,"").split(",");if(p.length<3){return"";}var h=function(n){var x=parseInt(n,10).toString(16);return x.length===1?"0"+x:x;};return"#"+h(p[0])+h(p[1])+h(p[2]);}' . "\n";
		echo 'function wiTawkDarkenHex(hex,amt){if(!hex||hex.charAt(0)!=="#"){return hex;}var c=hex.slice(1);if(c.length===3){c=c[0]+c[0]+c[1]+c[1]+c[2]+c[2];}var n=parseInt(c,16);if(isNaN(n)){return hex;}var r=Math.max(0,(n>>16)-amt),g=Math.max(0,((n>>8)&255)-amt),b=Math.max(0,(n&255)-amt);return"#"+((1<<24)+(r<<16)+(g<<8)+b).toString(16).slice(1);}' . "\n";
		echo 'function wiTawkApplyPillColor(bg){if(!bg){return;}var pill=root.querySelector(".wi-tawk-hide-toggle");var fb=root.querySelector("[data-wi-tawk-fallback]");var hover=wiTawkDarkenHex(bg,18)||wiTawkOrangeHoverDefault;[pill,fb].forEach(function(el){if(!el){return;}el.style.background=bg;el.style.borderColor=hover;el.style.color="#ffffff";});}' . "\n";
		echo 'function wiTawkSyncPillColor(){var selectors=["#tawk-bubble-container .tawk-button","#tawk-bubble-container",".tawk-min-container .tawk-button",".tawk-min-container",".tawk-button-circle",".tawk-button"];var bg="";for(var s=0;s<selectors.length&&!bg;s++){var nodes=document.querySelectorAll(selectors[s]);for(var i=0;i<nodes.length;i++){var cs=window.getComputedStyle(nodes[i]);var c=cs&&cs.backgroundColor?wiTawkRgbToHex(cs.backgroundColor):"";if(c&&c!=="#000000"&&c!=="#ffffff"){bg=c;break;}}}wiTawkApplyPillColor(bg||wiTawkOrangeDefault);}' . "\n";
		echo 'wiTawkSyncPillColor();window.setTimeout(wiTawkSyncPillColor,1200);window.setTimeout(wiTawkSyncPillColor,3500);' . "\n";
		echo 'var fallbackTimer=window.setTimeout(function(){if(fallback&&!(window.Tawk_API&&typeof Tawk_API.hideWidget==="function")){fallback.removeAttribute("hidden");fallback.style.display="inline-block";}},7000);' . "\n";
		echo 'window.Tawk_API=window.Tawk_API||{};' . "\n";
		echo 'var prevOnLoad=Tawk_API.onLoad;' . "\n";
		echo 'function wiTawkNudgeRoomWidget(){var nodes=document.querySelectorAll("#tawk-min-container,.tawk-min-container,#tawk-bubble-container");for(var i=0;i<nodes.length;i++){var el=nodes[i],cs=window.getComputedStyle(el);if(cs.top&&cs.top.indexOf("50")!==-1){el.style.setProperty("top","calc(50% - 3cm)","important");el.style.setProperty("transform","translateY(-50%)","important");}else{el.style.setProperty("margin-top","-3cm","important");}}}' . "\n";
		echo 'Tawk_API.onLoad=function(){if(typeof prevOnLoad==="function"){try{prevOnLoad();}catch(e0){}}if(fallbackTimer){window.clearTimeout(fallbackTimer);}if(fallback){fallback.setAttribute("hidden","hidden");fallback.style.display="none";}try{wiTawkSyncPillColor();}catch(eColor){}';
		if ( $nudge_room_widget ) {
			echo 'try{wiTawkNudgeRoomWidget();}catch(eNudge){}';
		}
		echo '};' . "\n";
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

