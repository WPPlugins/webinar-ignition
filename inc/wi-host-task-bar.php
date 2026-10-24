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

if ( ! function_exists( 'wi_host_task_bar_is_enabled' ) ) {
	/**
	 * Master switch for the strip. Released to every host on 2026-09-30 (Tobias): the
	 * call-to-action deep link was corrected (4.19.494) and the layout was reviewed on staging
	 * with the host, so the old smoke-host-only gate is gone. The strip stays host-only anyway
	 * (is_user_logged_in() + manage_options below), so participants never see it. Still
	 * overridable: set the WI_HOST_TASK_BAR_ENABLED constant or the wi_host_task_bar_enabled
	 * filter to false to switch it off again.
	 *
	 * @return bool
	 */
	function wi_host_task_bar_is_enabled() {
		if ( defined( 'WI_HOST_TASK_BAR_ENABLED' ) ) {
			return (bool) apply_filters( 'wi_host_task_bar_enabled', (bool) WI_HOST_TASK_BAR_ENABLED );
		}
		return (bool) apply_filters( 'wi_host_task_bar_enabled', true );
	}
}

if ( ! function_exists( 'wi_wi_shortcode_campaign_id' ) ) {
	/**
	 * Campaign id from a [wi_webinar_block id=...] shortcode — tolerant against builder-escaped
	 * quotes because it decodes them first through the ONE shared source
	 * {@see wi_normalize_shortcode_quotes()} (inc/wi-builder-context.php): JSON-unicode (\u0022
	 * \u0027), backslash-escaped (\" \'), HTML entities (&quot; &apos; &#34; &#39; &#x22; &#x27;)
	 * and the plain form all collapse to a plain quote before matching. #Builder-Escape
	 * (Fremd-Fund 2026-09-27): the old regex demanded a literal quote, so an escaped page
	 * resolved to campaign 0 (no mini, no task strip, no host CTA bar). Unchanged in scope:
	 * ONLY wi_webinar_block with a numeric id.
	 *
	 * @param string $text Raw post_content or a builder meta copy.
	 * @return int Campaign id, or 0 when nothing matches.
	 */
	function wi_wi_shortcode_campaign_id( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return 0;
		}
		// #Builder-Escape: decode every builder quote form once via the shared normalizer
		// (inc/wi-builder-context.php, always loaded), then match with one plain id regex.
		if ( function_exists( 'wi_normalize_shortcode_quotes' ) ) {
			$text = wi_normalize_shortcode_quotes( $text );
		}
		return preg_match( '/\[wi_webinar_block[^\]]*?\bid\s*=\s*["\']?(\d+)/i', $text, $m ) ? absint( $m[1] ) : 0;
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
				// #Builder-Escape (Fremd-Fund 2026-09-27): Kubio/Gutenberg speichern den Shortcode
				// JSON-escaped ("id=\u0022238\u0022"), WPBakery/Elementor teils als \" bzw. &quot;/
				// &#34;/&apos;/&#39;. Die alte Regex verlangte ein echtes Quote -> kein Treffer ->
				// Kampagne 0 -> weder Mini noch Aufgabenleiste. Die tolerante Regex lebt jetzt EIN
				// Mal in wi_wi_shortcode_campaign_id(), das beide Aufrufer nutzen; sonst unveraendert:
				// NUR wi_webinar_block mit numerischem id (keine fremden Zahlen).
				$content = (string) $post->post_content;
				if ( '' !== $content ) {
					$matched = wi_wi_shortcode_campaign_id( $content );
					if ( $matched > 0 ) {
						$webinar_id = $matched;
					}
				}
				if ( $webinar_id < 1 ) {
					$vc_raw = (string) get_post_meta( $post_id, '_wpb_post_content', true );
					if ( '' !== $vc_raw ) {
						$matched = wi_wi_shortcode_campaign_id( $vc_raw );
						if ( $matched > 0 ) {
							$webinar_id = $matched;
						}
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

if ( ! function_exists( 'wi_host_task_bar_surface_task_ids' ) ) {
	/**
	 * Which open-task ids belong to a participant surface. Tobias 2026-09-24 "page first": the strip
	 * shows a surface-local row ("On this page") above the campaign-wide row ("Your next step"), so a
	 * task that fixes the page the host is looking at beats the general briefing. Only ids that
	 * open_tasks_for_campaign() can emit are mapped; anything unknown stays campaign-wide.
	 *
	 * @param string $surface registration | thankyou | webinar.
	 * @return string[]
	 */
	function wi_host_task_bar_surface_task_ids( $surface ) {
		$map = array(
			// Registration-page teaser video (lp_cta_video_*).
			'registration' => array( 'reg_video' ),
			// The thank-you page has no open-task source of its own today.
			'thankyou'     => array(),
			// Only the room VIDEO is genuinely room-local. The 100ms items are NOT: their deep
			// link points into admin tab2/we_edit_webinar_video or the Freemius pricing page, so
			// they belong to the campaign-wide row, not to "On this page" (Prüfer 2026-09-24).
			'webinar'      => array( 'room_video' ),
		);
		$surface = (string) $surface;
		return isset( $map[ $surface ] ) ? $map[ $surface ] : array();
	}
}

if ( ! function_exists( 'wi_host_task_bar_example_text' ) ) {
	/**
	 * The example instruction a pill drops into the Mini agent's input (never sent automatically).
	 * task.msg from the Studio's facts.tasks is NOT reachable here (see collect docblock), so this is
	 * a small, localized host-language map (§35) keyed by the same open-task ids. Unknown ids fall
	 * back to the Studio's own generic phrasing so a new task never arrives without a usable text.
	 *
	 * @param string $task_id    Task id from open_tasks_for_campaign().
	 * @param string $label      Already-translated label (fallback text source).
	 * @return string
	 */
	function wi_host_task_bar_example_text( $task_id, $label ) {
		$map = array(
			'reg_video'     => __( 'Add a short video to the registration page that gets people excited to join.', 'webinar-ignition' ),
			'mails'         => __( 'Write the confirmation and reminder emails for this webinar: two before and one after, in the tone of my topic.', 'webinar-ignition' ),
			'room_video'    => __( 'Set up the video for the webinar room so the replay plays.', 'webinar-ignition' ),
			'100ms_license' => __( 'Help me activate the studio (100ms) so I can stream this webinar live.', 'webinar-ignition' ),
			'100ms_token'   => __( 'Set up 100ms for this webinar so the live room works.', 'webinar-ignition' ),
			'cta'           => __( 'Set up a call to action for this webinar and place it at the right moment.', 'webinar-ignition' ),
		);
		$task_id = (string) $task_id;
		if ( isset( $map[ $task_id ] ) ) {
			return (string) $map[ $task_id ];
		}
		/* translators: %s: open task label. Mirrors the Studio fallback phrasing. */
		return sprintf( __( 'Let’s do this task now: %s', 'webinar-ignition' ), (string) $label );
	}
}

if ( ! function_exists( 'wi_host_task_bar_make_pill' ) ) {
	/**
	 * Normalise one pill: id / label / deep-link url / example text / tone.
	 *
	 * @param string      $id    Task id.
	 * @param string      $label Translated label.
	 * @param string      $url   Deep-link fallback (wi_host_task_bar_task_url).
	 * @param string|null $text  Example instruction; null = derive from the id/label map.
	 * @return array
	 */
	function wi_host_task_bar_make_pill( $id, $label, $url, $text = null ) {
		return array(
			'id'    => (string) $id,
			'label' => (string) $label,
			'url'   => (string) $url,
			'text'  => ( null === $text ) ? wi_host_task_bar_example_text( $id, $label ) : (string) $text,
			'tone'  => '',
		);
	}
}

if ( ! function_exists( 'wi_host_task_bar_collect_tasks' ) ) {
	/**
	 * Decide whether this request gets the strip and which tasks it shows. Pure decision, no
	 * output and no enqueue, so it can run early (wp_enqueue_scripts) while the markup is still
	 * printed late (wp_footer).
	 *
	 * Two groups (Tobias 2026-09-24):
	 *   page - open tasks whose id belongs to the surface the host is on (page first).
	 *   next - campaign-wide open essentials (briefing/mails first), then the rest.
	 *
	 * facts.tasks is NOT reachable from here: the frontend Mini agent (surface 'fea') sends only
	 * {existing_webinar_id, page_url, surface} as facts (assets/wi-frontend-edit-agent.js
	 * feaTurnFacts(), ~line 621) and the chat REST handler takes $facts straight from the request
	 * (inc/wi-agent-chat.php, POST /agent/chat callback, ~line 12000) - the campaign's stored
	 * facts.tasks live in the separate Studio session and never travel on a fea turn. Both groups
	 * are therefore fed from open_tasks_for_campaign(), no blind flight on state the agent cannot see.
	 *
	 * NO remote calls on this path (Prüfer 2026-09-24): the strip runs on every host page view, so
	 * it must never touch preflight readiness (Node-health wp_remote_get, Freemius version) - that
	 * data is loaded asynchronously by the Studio only. One source, cheap: open_tasks_for_campaign().
	 *
	 * @return array Empty when the strip must not show; otherwise webinar_id / surface / page / next.
	 */
	function wi_host_task_bar_collect_tasks() {
		// Released to every host 2026-09-30 (Tobias); false via the constant/filter switches it off.
		if ( ! wi_host_task_bar_is_enabled() ) {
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
		$essentials = array();
		foreach ( $open_tasks as $task ) {
			if ( ! is_array( $task ) || empty( $task['id'] ) || empty( $task['label'] ) ) {
				continue;
			}
			if ( in_array( $task['id'], $polish_ids, true ) ) {
				continue;
			}
			$essentials[] = wi_host_task_bar_make_pill(
				(string) $task['id'],
				(string) $task['label'],
				wi_host_task_bar_task_url( (string) $task['id'], $webinar_id, $webinar_data )
			);
		}
		if ( empty( $essentials ) ) {
			return array();
		}

		// Which surface is the host on? Same resolution the Mini agent itself uses (one source),
		// guarded so an older include order can never fatal here.
		$surface = function_exists( 'wi_frontend_edit_agent_surface' )
			? (string) wi_frontend_edit_agent_surface( $webinar_id, $post_id )
			: 'registration';
		$surface_ids = wi_host_task_bar_surface_task_ids( $surface );

		$page_tasks = array();
		$next_tasks = array();
		foreach ( $essentials as $pill ) {
			if ( in_array( $pill['id'], $surface_ids, true ) ) {
				$page_tasks[] = $pill;
			} else {
				$next_tasks[] = $pill;
			}
		}
		// Page first, but never let one surface swallow the whole strip.
		$page_tasks = array_slice( $page_tasks, 0, 3 );

		// Briefing (mails) green-first: the confirmation/reminder emails are the recommended next
		// step, so they lead the campaign-wide row; the remaining essentials keep their urgency
		// order from open_tasks_for_campaign().
		$briefing = null;
		$rest     = array();
		foreach ( $next_tasks as $pill ) {
			if ( 'mails' === $pill['id'] ) {
				$briefing = $pill;
			} else {
				$rest[] = $pill;
			}
		}
		$next_tasks = ( null !== $briefing ) ? array_merge( array( $briefing ), $rest ) : $rest;
		// "Briefing (mails) green first" (Tobias 2026-09-24): the emails task leads the row AND
		// carries the positive/green tone - it is the recommended next step, not a warning.
		foreach ( $next_tasks as $i => $pill ) {
			if ( 'mails' === $pill['id'] ) {
				$next_tasks[ $i ]['tone'] = 'briefing';
			}
		}

		$next_tasks = array_slice( $next_tasks, 0, 6 );

		if ( empty( $page_tasks ) && empty( $next_tasks ) ) {
			return array();
		}
		return array(
			'webinar_id' => $webinar_id,
			'surface'    => $surface,
			'page'       => $page_tasks,
			'next'       => $next_tasks,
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
		if ( empty( $resolved['page'] ) && empty( $resolved['next'] ) ) {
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
		$ids = array_merge(
			! empty( $resolved['page'] ) ? wp_list_pluck( $resolved['page'], 'id' ) : array(),
			! empty( $resolved['next'] ) ? wp_list_pluck( $resolved['next'], 'id' ) : array()
		);
		wp_localize_script(
			'wi-host-task-bar',
			'wiHostTaskBarData',
			array(
				// Session-only COLLAPSE (Tobias 2026-09-24: no more silent dismissal): remembering
				// the collapsed state keeps the strip out of the way, but the small toggle icon by
				// the Mini agent can always bring the pills back. Scoped to this webinar + this exact
				// pill list, so it reappears open on the next visit (or immediately if the list
				// changes) while work is still open.
				'collapseKey' => 'wi_host_task_bar_collapsed_' . $resolved['webinar_id'] . '_' . md5( wp_json_encode( $ids ) ),
				'i18n'        => array(
					'hide'   => __( 'Hide setup tips', 'webinar-ignition' ),
					'show'   => __( 'Show setup tips', 'webinar-ignition' ),
					'label'  => __( 'Setup tips for this webinar', 'webinar-ignition' ),
				),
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
		$page     = ( isset( $resolved['page'] ) && is_array( $resolved['page'] ) ) ? $resolved['page'] : array();
		$next     = ( isset( $resolved['next'] ) && is_array( $resolved['next'] ) ) ? $resolved['next'] : array();
		if ( empty( $page ) && empty( $next ) ) {
			return;
		}

		// Host-only chrome: its aria labels follow the WP user locale (§35).
		$wi_task_bar_render_restore = function_exists( 'wi_room_host_locale_enter' ) ? wi_room_host_locale_enter() : null;
		$aria   = __( 'Open setup tasks for this webinar', 'webinar-ignition' );
		$legend = array(
			'page' => __( 'On this page', 'webinar-ignition' ),
			'next' => __( 'Your next step', 'webinar-ignition' ),
		);

		$render_group = function ( $group, $pills ) use ( $legend ) {
			if ( empty( $pills ) ) {
				return;
			}
			echo '<div class="wi-host-task-bar__row" data-group="' . esc_attr( $group ) . '">';
			echo '<span class="wi-host-task-bar__legend">' . esc_html( $legend[ $group ] ) . '</span>';
			echo '<ul class="wi-host-task-bar__pills">';
			foreach ( $pills as $pill ) {
				$cls = 'wi-host-task-bar__pill';
				if ( ! empty( $pill['tone'] ) ) {
					$cls .= ' is-' . sanitize_html_class( (string) $pill['tone'] );
				}
				// The <a href> is the real fallback (Regel 6): no JS or no Mini agent on the page =>
				// the host still reaches the exact settings screen. With the Mini present, the JS
				// intercepts the click and only pre-fills the input (never sends).
				echo '<li class="wi-host-task-bar__item">';
				echo '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $pill['url'] ) . '"'
					. ' data-text="' . esc_attr( $pill['text'] ) . '"'
					. ' title="' . esc_attr( $pill['text'] ) . '">'
					. esc_html( $pill['label'] ) . '</a>';
				echo '</li>';
			}
			echo '</ul></div>';
		};

		echo '<div id="wi-host-task-bar" class="wi-host-task-bar" role="complementary" aria-label="' . esc_attr( $aria ) . '" hidden>';
		echo '<div class="wi-host-task-bar__rows">';
		$render_group( 'page', $page );
		$render_group( 'next', $next );
		echo '</div>';
		// Collapse (not dismiss): collapses to the small toggle icon by the Mini agent, which can
		// bring the pills right back - the state is only remembered for this browser tab session.
		echo '<button type="button" class="wi-host-task-bar__collapse" aria-label="' . esc_attr__( 'Hide setup tips', 'webinar-ignition' ) . '" title="' . esc_attr__( 'Hide setup tips', 'webinar-ignition' ) . '"><span aria-hidden="true">&#9660;</span></button>';
		echo '</div>';
		// The collapsed stand-in: a small icon near the Mini agent (window.wiFea global). Rendered
		// here so it exists even before the JS decides the initial collapsed/open state.
		echo '<button type="button" id="wi-host-task-bar-toggle" class="wi-host-task-bar-toggle" aria-label="' . esc_attr__( 'Show setup tips', 'webinar-ignition' ) . '" title="' . esc_attr__( 'Show setup tips', 'webinar-ignition' ) . '" hidden><span aria-hidden="true">&#9776;</span></button>';
		if ( is_callable( $wi_task_bar_render_restore ) ) {
			call_user_func( $wi_task_bar_render_restore );
		}
	}
}
add_action( 'wp_footer', 'wi_host_task_bar_render', 99 );
