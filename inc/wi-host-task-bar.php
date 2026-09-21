<?php
/**
 * Host-only "what's next" task strip (P136 #0l): a small, dismissible bar shown on every
 * WebinarIgnition-rendered frontend surface (registration, thank-you, webinar room, ended)
 * that lists up to three open setup tasks for the current campaign, each linking straight to
 * the admin screen that fixes it. Reuses WI_Capability_Kernel::open_tasks_for_campaign() -
 * the same source the chat agent's "More impulses" picker already uses - instead of building
 * a second list.
 *
 * Host-only, never participant-visible: is_user_logged_in() + manage_options (the WI dashboard
 * capability) plus the funnel guest-bypass check
 * already used across the plugin (wi_user_can_bypass_wi_funnel_guest_redirects()) gate every
 * output path, including the asset enqueue, so a logged-out visitor gets zero markup and zero
 * enqueued CSS/JS.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_host_task_bar_is_staging_enabled' ) ) {
	/**
	 * Staging-only gate (Tobias 2026-09-13): the strip's deep links are still wrong for the
	 * call-to-action on live/evergreen campaigns, so it must not reach customer production
	 * yet. Visible only on the approved smoke/staging hosts (CW staging first of all) until
	 * the links are corrected and it is released on purpose. Overridable with the
	 * WI_HOST_TASK_BAR_ENABLED constant or the wi_host_task_bar_enabled filter.
	 *
	 * @return bool
	 */
	function wi_host_task_bar_is_staging_enabled() {
		if ( defined( 'WI_HOST_TASK_BAR_ENABLED' ) ) {
			return (bool) apply_filters( 'wi_host_task_bar_enabled', (bool) WI_HOST_TASK_BAR_ENABLED );
		}
		$enabled = function_exists( 'wi_webinar_sandbox_is_smoke_site' ) && wi_webinar_sandbox_is_smoke_site();
		return (bool) apply_filters( 'wi_host_task_bar_enabled', $enabled );
	}
}

if ( ! function_exists( 'wi_host_task_bar_resolve_campaign_id' ) ) {
	/**
	 * Same campaign-id resolution chain as wi_maybe_enqueue_live_host_cta_for_sc_live_room()
	 * (inc/wi-frontend-functions.php): query var first, then the two known campaign post-meta
	 * keys, then a [wi_webinar_block id=...] shortcode match in post_content (and the WPBakery
	 * raw content copy, since that builder stores its own copy of the shortcode string).
	 *
	 * @param int $post_id Queried post id (0 when unknown).
	 * @return int
	 */
	function wi_host_task_bar_resolve_campaign_id( $post_id ) {
		$post_id    = (int) $post_id;
		$webinar_id = absint( get_query_var( 'webinar_id' ) );
		if ( $webinar_id < 1 && $post_id > 0 ) {
			$webinar_id = absint( get_post_meta( $post_id, '_wi_high_capacity_gb_campaign_id', true ) );
		}
		if ( $webinar_id < 1 && $post_id > 0 ) {
			$webinar_id = absint( get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true ) );
		}
		if ( $webinar_id < 1 && $post_id > 0 ) {
			$post = get_post( $post_id );
			if ( $post instanceof WP_Post ) {
				$content = (string) $post->post_content;
				if ( '' !== $content && preg_match( '/\[wi_webinar_block[^\]]*?\bid\s*=\s*["\']?(\d+)/i', $content, $matches ) ) {
					$webinar_id = absint( $matches[1] );
				}
				if ( $webinar_id < 1 ) {
					$vc_raw = (string) get_post_meta( $post_id, '_wpb_post_content', true );
					if ( '' !== $vc_raw && preg_match( '/\[wi_webinar_block[^\]]*?\bid\s*=\s*["\']?(\d+)/i', $vc_raw, $matches ) ) {
						$webinar_id = absint( $matches[1] );
					}
				}
			}
		}
		return $webinar_id;
	}
}

if ( ! function_exists( 'wi_host_task_bar_task_url' ) ) {
	/**
	 * Where a single open-task id sends the host - reuses the same admin.php?wi_tab=...&wi_section=...
	 * deep-link pattern as the setup checklist (wi_setup_checklist_get_items() in
	 * inc/wi-admin-zero-tech.php), so clicking a task opens the exact panel that fixes it.
	 *
	 * @param string $task_id      Task id from WI_Capability_Kernel::open_tasks_for_campaign().
	 * @param int    $webinar_id   Campaign id.
	 * @param object $webinar_data Campaign row object (optional; only the cta task needs it to
	 *                             branch live vs evergreen).
	 * @return string
	 */
	function wi_host_task_bar_task_url( $task_id, $webinar_id, $webinar_data = null ) {
		$webinar_id = absint( $webinar_id );
		$base       = admin_url( 'admin.php?page=webinarignition-dashboard&id=' . $webinar_id );
		switch ( $task_id ) {
			case 'reg_video':
				// Registration teaser video lives in tab3's "we_edit_lp_cta_area" section
				// (lp_cta_video_url / lp_cta_video_code fields).
				return $base . '&wi_tab=tab3&wi_section=we_edit_lp_cta_area';
			case 'room_video':
			case '100ms_token':
				// Room video and the 100ms management-token settings both live inside tab2's
				// "we_edit_webinar_video" section (UI/app/parts/tab2-100-ms-settings.php).
				return $base . '&wi_tab=tab2&wi_section=we_edit_webinar_video';
			case '100ms_license':
				// Freemius upgrade URL when available (matches the admin watch-orb upgrade
				// link); public pricing page otherwise.
				if ( function_exists( 'wi_premium_live_admin_watch_upgrade_url' ) ) {
					$upgrade = (string) wi_premium_live_admin_watch_upgrade_url();
					if ( '' !== $upgrade ) {
						return $upgrade;
					}
				}
				return 'https://webinarignition.com/#pricing';
			case 'mails':
				return $base . '&wi_tab=tab8&wi_section=we_edit_email_signup';
			case 'cta':
				// Live vs evergreen (Tobias 2026-09-13 "CTA live evergreen"): the CTA editing
				// surface differs by format. On an EVERGREEN the offer lives in tab2's "Auto
				// Webinar Actions" section (we_edit_auto_actions, the Main CTA + Zusatz-CTAs
				// behind "Call-To-Actions Settings", UI/app/tab2.php). On a LIVE campaign the
				// same section id renders as "Live Webinar Actions" which only holds time-tags
				// and latecomer settings - the actual live-room CTA (live_ctas) is edited in
				// the Live Console's On-Air tab (wi_get_console_url( $id, 'ctas' ), inc/lp/
				// console/air.php + assets/webinarignition-live-cta-manager.js). So a live
				// campaign deep-links into the console, an evergreen into the editor section.
				if ( is_object( $webinar_data ) && function_exists( 'webinarignition_is_auto' ) && ! webinarignition_is_auto( $webinar_data ) && function_exists( 'wi_get_console_url' ) ) {
					$console_url = (string) wi_get_console_url( $webinar_data, 'ctas' );
					if ( '' !== $console_url ) {
						return $console_url;
					}
				}
				// Evergreen (and any fallback when the console is unavailable): the CTA /
				// commerce settings live in tab2's "we_edit_auto_actions" section.
				return $base . '&wi_tab=tab2&wi_section=we_edit_auto_actions';
			default:
				return $base;
		}
	}
}

if ( ! function_exists( 'wi_host_task_bar_collect_tasks' ) ) {
	/**
	 * Decide whether this request gets the strip and which tasks it shows. Pure decision, no
	 * output and no enqueue, so it can run early (wp_enqueue_scripts) while the markup is still
	 * printed late (wp_footer).
	 *
	 * @return array Up to three task rows (id/label/url); empty array when the strip must not show.
	 */
	function wi_host_task_bar_collect_tasks() {
		// Staging-only while the deep links are being corrected (Tobias 2026-09-13).
		if ( ! wi_host_task_bar_is_staging_enabled() ) {
			return array();
		}
		// manage_options is the capability the WI dashboard menu itself requires (inc/menu.php),
		// and every task below links straight into that dashboard. Without this check a logged-in
		// participant (subscriber) on a ?preview=true URL would pass the funnel bypass below and
		// see host setup state they can neither open nor act on. Do not relax this.
		if ( is_admin() || ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			return array();
		}
		$post_id = function_exists( 'get_queried_object_id' ) ? (int) get_queried_object_id() : 0;
		if ( ! function_exists( 'wi_user_can_bypass_wi_funnel_guest_redirects' ) || ! wi_user_can_bypass_wi_funnel_guest_redirects( $post_id ) ) {
			return array();
		}
		$webinar_id = wi_host_task_bar_resolve_campaign_id( $post_id );
		if ( $webinar_id < 1 || ! class_exists( 'WebinarignitionManager' ) || ! class_exists( 'WI_Capability_Kernel' ) ) {
			return array();
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		if ( empty( $webinar_data ) ) {
			return array();
		}
		// Host tool: the task labels are built by open_tasks_for_campaign() with __(), so read them
		// in the WP user locale, not the campaign language the room renders in (§35).
		$wi_task_bar_locale_restore = function_exists( 'wi_room_host_locale_enter' ) ? wi_room_host_locale_enter() : null;
		$open_tasks = WI_Capability_Kernel::open_tasks_for_campaign( $webinar_data, $webinar_id );
		if ( is_callable( $wi_task_bar_locale_restore ) ) {
			call_user_func( $wi_task_bar_locale_restore );
		}
		if ( ! is_array( $open_tasks ) || empty( $open_tasks ) ) {
			return array();
		}
		// "deeper" and "reg" are the two always-offered polish tasks (open_tasks_for_campaign()
		// docblock: "polish - always offered ... the caller's cue to say so"), not open work -
		// this strip only ever shows real, still-open essentials.
		$polish_ids = array( 'deeper', 'reg' );
		$tasks      = array();
		foreach ( $open_tasks as $task ) {
			if ( ! is_array( $task ) || empty( $task['id'] ) || empty( $task['label'] ) ) {
				continue;
			}
			if ( in_array( $task['id'], $polish_ids, true ) ) {
				continue;
			}
			$tasks[] = array(
				'id'    => (string) $task['id'],
				'label' => (string) $task['label'],
				'url'   => wi_host_task_bar_task_url( (string) $task['id'], $webinar_id, $webinar_data ),
			);
			if ( count( $tasks ) >= 3 ) {
				break;
			}
		}
		if ( empty( $tasks ) ) {
			return array();
		}
		return array(
			'webinar_id' => $webinar_id,
			'tasks'      => $tasks,
		);
	}
}

if ( ! function_exists( 'wi_host_task_bar_enqueue' ) ) {
	/**
	 * Decide + enqueue on wp_enqueue_scripts. This MUST NOT move back into wp_footer: WordPress
	 * prints footer scripts and styles at wp_footer priority 20, so anything enqueued from the
	 * priority-99 render callback is registered after printing and silently never loads - the
	 * markup then ships with its `hidden` attribute and no JS to remove it, leaving the strip
	 * invisible on every request (found 2026-07-28, #0l).
	 *
	 * @return void
	 */
	function wi_host_task_bar_enqueue() {
		$resolved = wi_host_task_bar_collect_tasks();
		if ( empty( $resolved['tasks'] ) ) {
			return;
		}
		$GLOBALS['wi_host_task_bar_resolved'] = $resolved;

		wp_enqueue_style(
			'wi-host-task-bar',
			WEBINARIGNITION_URL . 'assets/wi-host-task-bar.css',
			array(),
			WEBINARIGNITION_VERSION
		);
		wp_enqueue_script(
			'wi-host-task-bar',
			WEBINARIGNITION_URL . 'assets/wi-host-task-bar.js',
			array(),
			WEBINARIGNITION_VERSION,
			true
		);
		wp_localize_script(
			'wi-host-task-bar',
			'wiHostTaskBarData',
			array(
				// Session-only dismissal, scoped to this webinar + this exact task list, so the
				// strip reappears on the next visit while the tasks are still open (no
				// permanent hide) and reappears immediately if the open-task list changes.
				'dismissKey' => 'wi_host_task_bar_dismissed_' . $resolved['webinar_id'] . '_' . md5( wp_json_encode( wp_list_pluck( $resolved['tasks'], 'id' ) ) ),
			)
		);
	}
}
add_action( 'wp_enqueue_scripts', 'wi_host_task_bar_enqueue' );

if ( ! function_exists( 'wi_host_task_bar_render' ) ) {
	/**
	 * Print the host-only task strip in wp_footer. Output only - the decision and the enqueue
	 * already happened in wi_host_task_bar_enqueue(); without that stored result nothing prints,
	 * so the markup can never appear without its stylesheet and script.
	 */
	function wi_host_task_bar_render() {
		$resolved = isset( $GLOBALS['wi_host_task_bar_resolved'] ) ? $GLOBALS['wi_host_task_bar_resolved'] : array();
		if ( empty( $resolved['tasks'] ) || ! is_array( $resolved['tasks'] ) ) {
			return;
		}

		// Host-only chrome: its aria labels follow the WP user locale (§35).
		$wi_task_bar_render_restore = function_exists( 'wi_room_host_locale_enter' ) ? wi_room_host_locale_enter() : null;
		echo '<div id="wi-host-task-bar" class="wi-host-task-bar" role="complementary" aria-label="' . esc_attr__( 'Open setup tasks for this webinar', 'webinar-ignition' ) . '" hidden>';
		echo '<ul class="wi-host-task-bar__list">';
		foreach ( $resolved['tasks'] as $task ) {
			echo '<li class="wi-host-task-bar__item"><a class="wi-host-task-bar__link" href="' . esc_url( $task['url'] ) . '">' . esc_html( $task['label'] ) . '</a></li>';
		}
		echo '</ul>';
		echo '<button type="button" class="wi-host-task-bar__dismiss" aria-label="' . esc_attr__( 'Dismiss', 'webinar-ignition' ) . '">&times;</button>';
		echo '</div>';
		if ( is_callable( $wi_task_bar_render_restore ) ) {
			call_user_func( $wi_task_bar_render_restore );
		}
	}
}
add_action( 'wp_footer', 'wi_host_task_bar_render', 99 );
