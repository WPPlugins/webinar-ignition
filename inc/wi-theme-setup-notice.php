<?php
/**
 * Admin-only frontend setup notice for WebinarIgnition registration / thank-you pages.
 *
 * Some themes present a WI page in a way that hurts the "set up in 5 minutes" flow:
 *   (A) Classic themes with NO navigation menu assigned fall back to wp_page_menu(),
 *       which auto-lists every published page in the header (huge, unusable list — e.g. Divi, Blocksy).
 *   (B) The WI registration page is rendered inside a blog/sidebar layout (e.g. Thrive default),
 *       squeezing the opt-in and adding a featured-image placeholder + post meta.
 *
 * This surfaces a notice ONLY to logged-in administrators, directly on the frontend WI page.
 * Participants never see it (One-World: admin-only chrome, like the QA bar). The admin can:
 *   - hide the theme's auto page-list on WI pages with one click (WI-native, reversible), or
 *   - jump to the correct WordPress setup screen (Menus / page template), or
 *   - skip (dismissed per admin, per issue).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Option: '1' when the admin chose to hide the theme's fallback page-list on WI pages.
 */
if ( ! function_exists( 'wi_theme_setup_hide_pagelist_enabled' ) ) {
	function wi_theme_setup_hide_pagelist_enabled() {
		return '1' === (string) get_option( 'wi_hide_theme_pagelist_on_wi', '' );
	}
}

/**
 * Return the current front-end post ID if it is a WI-served page (contains a linkable WI shortcode), else 0.
 */
if ( ! function_exists( 'wi_theme_setup_current_wi_post_id' ) ) {
	function wi_theme_setup_current_wi_post_id() {
		if ( is_admin() || ! is_singular() ) {
			return 0;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id <= 0 || ! function_exists( 'wi_post_has_linkable_wi_shortcode_for_notice' ) ) {
			return 0;
		}
		return wi_post_has_linkable_wi_shortcode_for_notice( $post_id ) ? $post_id : 0;
	}
}

/**
 * Detect the "auto page-list dump" risk: classic theme, nav locations registered, but none assigned.
 * Block themes use the Navigation block (no wp_page_menu fallback) → not at risk.
 */
if ( ! function_exists( 'wi_theme_setup_no_menu_dump_risk' ) ) {
	function wi_theme_setup_no_menu_dump_risk() {
		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			return false;
		}
		$locations = get_registered_nav_menus();
		if ( empty( $locations ) ) {
			return false;
		}
		foreach ( array_keys( $locations ) as $loc ) {
			if ( has_nav_menu( $loc ) ) {
				return false;
			}
		}
		return true;
	}
}

/**
 * Detect the "blog / sidebar layout" risk: classic theme rendering an active sidebar on this page.
 */
if ( ! function_exists( 'wi_theme_setup_sidebar_layout_risk' ) ) {
	function wi_theme_setup_sidebar_layout_risk() {
		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			return false;
		}
		foreach ( array( 'sidebar-1', 'sidebar', 'primary-sidebar', 'blog-sidebar' ) as $sb ) {
			if ( is_active_sidebar( $sb ) ) {
				return true;
			}
		}
		return false;
	}
}

/**
 * Suppress the theme's fallback page-list on WI pages when the admin enabled it.
 *
 * Themes render the "no menu assigned" fallback either via wp_page_menu() (wraps wp_list_pages)
 * or by calling wp_list_pages() directly into their own <ul> (e.g. Divi's #top-menu).
 * Both are only invoked as a fallback when no menu is assigned, so emptying them on WI pages
 * (only when the admin opted in) cannot hide a real, assigned navigation menu.
 */
if ( ! function_exists( 'wi_theme_setup_filter_page_menu' ) ) {
	function wi_theme_setup_filter_page_menu( $html ) {
		if ( ! wi_theme_setup_hide_pagelist_enabled() ) {
			return $html;
		}
		if ( wi_theme_setup_current_wi_post_id() <= 0 ) {
			return $html;
		}
		if ( ! wi_theme_setup_no_menu_dump_risk() ) {
			return $html; // a real menu is assigned → do not touch legitimate wp_list_pages output.
		}
		return '';
	}
	add_filter( 'wp_page_menu', 'wi_theme_setup_filter_page_menu', 20 );
	add_filter( 'wp_list_pages', 'wi_theme_setup_filter_page_menu', 20 );
}

/**
 * Which issues (if any) should be shown to this admin on this WI page.
 *
 * @return array<string,array> keyed by issue id.
 */
if ( ! function_exists( 'wi_theme_setup_collect_issues' ) ) {
	function wi_theme_setup_collect_issues() {
		$issues = array();

		$dismissed = get_user_meta( get_current_user_id(), 'wi_theme_setup_notice_dismissed', true );
		if ( ! is_array( $dismissed ) ) {
			$dismissed = array();
		}

		if ( empty( $dismissed['pagelist'] ) && ! wi_theme_setup_hide_pagelist_enabled() && wi_theme_setup_no_menu_dump_risk() ) {
			$issues['pagelist'] = array(
				'text'        => __( 'Your theme has no navigation menu assigned, so it lists every page in the header. Only you (admin) see this notice.', 'webinar-ignition' ),
				'action_text' => __( 'Hide the page list on webinar pages', 'webinar-ignition' ),
				'link_text'   => __( 'Set up a menu', 'webinar-ignition' ),
				'link_url'    => admin_url( 'nav-menus.php' ),
			);
		}

		if ( empty( $dismissed['sidebar'] ) && wi_theme_setup_sidebar_layout_risk() ) {
			$post_id = wi_theme_setup_current_wi_post_id();
			$issues['sidebar'] = array(
				'text'        => __( 'Your theme shows this registration page inside a blog layout with a sidebar. A full-width page template converts better. Only you (admin) see this notice.', 'webinar-ignition' ),
				'action_text' => '',
				'link_text'   => __( 'Choose a full-width template', 'webinar-ignition' ),
				'link_url'    => $post_id ? get_edit_post_link( $post_id, 'url' ) : admin_url( 'edit.php?post_type=page' ),
			);
		}

		return $issues;
	}
}

/**
 * Render the admin-only frontend notice (top, fixed) on WI pages.
 */
if ( ! function_exists( 'wi_theme_setup_notice_render' ) ) {
	function wi_theme_setup_notice_render() {
		if ( wi_theme_setup_current_wi_post_id() <= 0 || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$issues = wi_theme_setup_collect_issues();
		if ( empty( $issues ) ) {
			return;
		}

		$nonce    = wp_create_nonce( 'wi_theme_setup_notice' );
		$ajax_url = admin_url( 'admin-ajax.php' );
		?>
		<div id="wi-theme-setup-notice" style="position:fixed;top:var(--wp-admin--admin-bar--height,0px);left:0;right:0;z-index:2147483000;background:#1e3a2f;color:#fff;padding:12px 16px;font:14px/1.5 -apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;box-shadow:0 2px 8px rgba(0,0,0,.25);"
			data-ajax="<?php echo esc_url( $ajax_url ); ?>" data-nonce="<?php echo esc_attr( $nonce ); ?>">
			<div style="max-width:1100px;margin:0 auto;display:flex;flex-wrap:wrap;align-items:center;gap:10px 16px;">
				<strong style="flex:0 0 auto;">WebinarIgnition</strong>
				<?php foreach ( $issues as $id => $issue ) : ?>
					<div class="wi-tsn-issue" data-issue="<?php echo esc_attr( $id ); ?>" style="flex:1 1 320px;display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px;border-left:2px solid rgba(255,255,255,.25);padding-left:12px;">
						<span style="flex:1 1 240px;"><?php echo esc_html( $issue['text'] ); ?></span>
						<?php if ( 'pagelist' === $id && ! empty( $issue['action_text'] ) ) : ?>
							<button type="button" class="wi-tsn-hide-pagelist" style="cursor:pointer;background:#8bc34a;color:#12281f;border:0;border-radius:4px;padding:6px 12px;font-weight:600;"><?php echo esc_html( $issue['action_text'] ); ?></button>
						<?php endif; ?>
						<?php if ( ! empty( $issue['link_url'] ) ) : ?>
							<a href="<?php echo esc_url( $issue['link_url'] ); ?>" style="color:#cfe8b3;text-decoration:underline;"><?php echo esc_html( $issue['link_text'] ); ?></a>
						<?php endif; ?>
						<button type="button" class="wi-tsn-skip" style="cursor:pointer;background:transparent;color:#cfe8b3;border:1px solid rgba(255,255,255,.35);border-radius:4px;padding:5px 10px;"><?php echo esc_html__( 'Skip', 'webinar-ignition' ); ?></button>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<script>
		(function(){
			var box = document.getElementById('wi-theme-setup-notice');
			if(!box){return;}
			var ajax = box.getAttribute('data-ajax'), nonce = box.getAttribute('data-nonce');
			function post(action, issue, cb){
				var body = 'action=' + encodeURIComponent(action) + '&_wpnonce=' + encodeURIComponent(nonce) + (issue ? '&issue=' + encodeURIComponent(issue) : '');
				fetch(ajax, {method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:body})
					.then(function(r){return r.json();}).then(function(){ if(cb){cb();} }).catch(function(){});
			}
			box.addEventListener('click', function(e){
				var t = e.target, wrap = t.closest ? t.closest('.wi-tsn-issue') : null;
				var issue = wrap ? wrap.getAttribute('data-issue') : '';
				if(t.classList.contains('wi-tsn-hide-pagelist')){
					post('wi_theme_setup_hide_pagelist', '', function(){ location.reload(); });
				} else if(t.classList.contains('wi-tsn-skip')){
					post('wi_theme_setup_dismiss', issue, function(){
						if(wrap){ wrap.parentNode.removeChild(wrap); }
						if(!box.querySelector('.wi-tsn-issue')){ box.parentNode.removeChild(box); }
					});
				}
			});
		})();
		</script>
		<?php
	}
	add_action( 'wp_footer', 'wi_theme_setup_notice_render', 5 );
}

/**
 * AJAX: enable hiding the theme fallback page-list on WI pages.
 */
if ( ! function_exists( 'wi_theme_setup_ajax_hide_pagelist' ) ) {
	function wi_theme_setup_ajax_hide_pagelist() {
		if ( ! check_ajax_referer( 'wi_theme_setup_notice', '_wpnonce', false ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'msg' => 'denied' ), 403 );
		}
		update_option( 'wi_hide_theme_pagelist_on_wi', '1' );
		wp_send_json_success( array( 'hidden' => true ) );
	}
	add_action( 'wp_ajax_wi_theme_setup_hide_pagelist', 'wi_theme_setup_ajax_hide_pagelist' );
}

/**
 * AJAX: dismiss one issue for the current admin.
 */
if ( ! function_exists( 'wi_theme_setup_ajax_dismiss' ) ) {
	function wi_theme_setup_ajax_dismiss() {
		if ( ! check_ajax_referer( 'wi_theme_setup_notice', '_wpnonce', false ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'msg' => 'denied' ), 403 );
		}
		$issue = isset( $_POST['issue'] ) ? sanitize_key( wp_unslash( $_POST['issue'] ) ) : '';
		$allowed = array( 'pagelist', 'sidebar' );
		if ( ! in_array( $issue, $allowed, true ) ) {
			wp_send_json_error( array( 'msg' => 'bad_issue' ), 400 );
		}
		$dismissed = get_user_meta( get_current_user_id(), 'wi_theme_setup_notice_dismissed', true );
		if ( ! is_array( $dismissed ) ) {
			$dismissed = array();
		}
		$dismissed[ $issue ] = time();
		update_user_meta( get_current_user_id(), 'wi_theme_setup_notice_dismissed', $dismissed );
		wp_send_json_success( array( 'dismissed' => $issue ) );
	}
	add_action( 'wp_ajax_wi_theme_setup_dismiss', 'wi_theme_setup_ajax_dismiss' );
}
