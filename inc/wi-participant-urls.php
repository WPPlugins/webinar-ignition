<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * P18 — canonical participant URL builders (single source for TY / Live / Reg).
 */

if ( ! function_exists( 'wi_ensure_participant_url_builders_loaded' ) ) {
	/**
	 * Load join/TY URL implementations for mail/cron/admin-ajax (not frontend-only).
	 *
	 * @return void
	 */
	function wi_ensure_participant_url_builders_loaded() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		if ( function_exists( 'wi_ty_build_live_join_url' ) && function_exists( 'webinarignition_get_thankyou_confirmed_url' ) ) {
			return;
		}
		if ( ! defined( 'WEBINARIGNITION_PATH' ) ) {
			return;
		}
		$file = WEBINARIGNITION_PATH . 'inc/wi-participant-url-builders.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}

if ( ! function_exists( 'wi_ty_current_request_url' ) ) {
	/**
	 * Canonical absolute URL for the current request.
	 *
	 * Built from scheme + HTTP_HOST + REQUEST_URI (same pattern as
	 * wi_console_get_requested_return_url()) — NOT home_url( REQUEST_URI ).
	 * On a subdirectory install (WordPress living in e.g. /wp/), REQUEST_URI
	 * already contains that prefix, so home_url() would prepend it a second
	 * time and the result would never match a permalink built via
	 * get_permalink(). That silently disabled every loop guard using this
	 * helper on such installs (measured on Apache/Byethost 2026-07-30 —
	 * home_url() = https://…/wp, so home_url(REQUEST_URI) produced …/wp/wp/…
	 * and a self-redirecting room URL looped until the browser gave up).
	 *
	 * @return string
	 */
	function wi_ty_current_request_url() {
		if ( ! isset( $_SERVER['REQUEST_URI'] ) || ! isset( $_SERVER['HTTP_HOST'] ) ) {
			return '';
		}
		$scheme = is_ssl() ? 'https://' : 'http://';
		$host   = sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) );
		$uri    = wp_unslash( $_SERVER['REQUEST_URI'] );
		if ( '' === $host ) {
			return '';
		}
		return untrailingslashit( $scheme . $host . $uri );
	}
}

if ( ! function_exists( 'wi_request_is_builder_frame' ) ) {
	/**
	 * True while the host loads this page inside a builder's own editor frame.
	 *
	 * One name for every builder, so a participant redirect can never be written against a
	 * single builder again (2026-11-11, Michael / OptimizePress, thank-you page).
	 *
	 * Since 2026-11-16 the flag alone is not the answer: it is a query string, not a login.
	 * A frame counts only when the requester may edit the page in the frame
	 * (`wi_user_can_bypass_wi_funnel_guest_redirects`). A guest with `?op3editor=1` is
	 * redirected like every guest, and the builder's own canvas keeps working because the
	 * builder's browser carries the editor's session (E6.3, E6.10).
	 *
	 * @return bool
	 */
	function wi_request_is_builder_frame() {
		$wi_is_frame = function_exists( 'webinarignition_is_builder_editor_request' )
			? (bool) webinarignition_is_builder_editor_request()
			: ( function_exists( 'wi_is_optimizepress_builder_request' ) && (bool) wi_is_optimizepress_builder_request() );
		if ( ! $wi_is_frame ) {
			return false;
		}
		if ( ! function_exists( 'wi_user_can_bypass_wi_funnel_guest_redirects' ) ) {
			return false;
		}
		return (bool) wi_user_can_bypass_wi_funnel_guest_redirects( (int) get_queried_object_id() );
	}
}

/**
 * Remember a redirect that was not sent, so the host can see why his page stayed.
 *
 * The funnel is the one place that suppresses a participant redirect for a host, so it is
 * the one place that can name the reason. Nothing is printed here: the notice reads this
 * list at `wp_footer` (same request). Defined without a guard on purpose: this file is loaded
 * through `*_once` only, and the plan counts exactly two occurrences of this name here.
 *
 * @param string $target Absolute URL that was not requested.
 * @param string $reason Reason code: page_edited, master_switch_live, other_thankyou_page, room.
 * @return void
 */
function wi_ty_suppressed_redirect( $target, $reason ) {
	if ( ! isset( $GLOBALS['wi_ty_held_redirects'] ) || ! is_array( $GLOBALS['wi_ty_held_redirects'] ) ) {
		$GLOBALS['wi_ty_held_redirects'] = array();
	}
	$GLOBALS['wi_ty_held_redirects'][] = array(
		'target' => (string) $target,
		'reason' => (string) $reason,
	);
}

if ( ! function_exists( 'wi_ty_safe_redirect_if_different' ) ) {
	/**
	 * wp_safe_redirect only when target differs from current request (loop guard).
	 *
	 * Every participant redirect in the registration / thank-you / live flow goes through here,
	 * so the one decision about who is a host lives here once instead of in every caller
	 * (E6.4). A suppressed redirect is recorded for the notice instead of being swallowed.
	 *
	 * @param string $target Absolute URL.
	 * @param int    $status HTTP status code.
	 * @return bool True when redirect was sent.
	 */
	function wi_ty_safe_redirect_if_different( $target, $status = 302 ) {
		// One decision for the whole funnel: the host of this page is not a participant, so no
		// redirect and no exit. It covers the editor frame as well, because the frame check asks
		// the same question. The held redirect is recorded for the notice.
		$wi_funnel_post_id = (int) get_queried_object_id();
		if ( $wi_funnel_post_id > 0
			&& function_exists( 'wi_user_can_bypass_wi_funnel_guest_redirects' )
			&& wi_user_can_bypass_wi_funnel_guest_redirects( $wi_funnel_post_id ) ) {
			wi_ty_suppressed_redirect( $target, 'page_edited' );
			return false;
		}
		$target = untrailingslashit( (string) $target );
		if ( '' === $target ) {
			return false;
		}
		$current = wi_ty_current_request_url();
		if ( '' !== $current && $current === $target ) {
			return false;
		}
		wp_safe_redirect( $target, $status, 'WebinarIgnition' );
		exit;
	}
}

if ( ! function_exists( 'wi_url_thankyou_confirmed' ) ) {
	/**
	 * Full TY URL with lid (+ optional code) for emails, auto-reg redirect, renotification.
	 *
	 * @param object|array $webinar_data Campaign row.
	 * @param string       $lead_id      Lead hash.
	 * @param string       $code         Optional confirmation code.
	 * @return string
	 */
	function wi_url_thankyou_confirmed( $webinar_data, $lead_id = '', $code = '' ) {
		wi_ensure_participant_url_builders_loaded();
		if ( function_exists( 'webinarignition_get_thankyou_confirmed_url' ) ) {
			return webinarignition_get_thankyou_confirmed_url( $webinar_data, $lead_id );
		}
		return '';
	}
}

if ( ! function_exists( 'wi_url_thankyou_base_for_auto_register' ) ) {
	/**
	 * TY base URL (no lid) for register-now JS + auto-reg redirect — engine-aware, never Reg SC page.
	 *
	 * @param object $webinar_data Campaign row.
	 * @return string Absolute URL with initial query flag only.
	 */
	function wi_url_thankyou_base_for_auto_register( $webinar_data ) {
		if ( ! is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
			return '';
		}

		if ( isset( $webinar_data->custom_ty_url_state ) && 'show' === $webinar_data->custom_ty_url_state && ! empty( $webinar_data->custom_ty_url ) ) {
			return esc_url_raw( $webinar_data->custom_ty_url );
		}

		$campaign_id = (int) $webinar_data->id;
		$base        = '';
		if ( class_exists( 'WebinarignitionManager' ) ) {
			$base = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'thank_you' );
		}
		if ( '' === (string) $base ) {
			return '';
		}

		$is_hc = function_exists( 'wi_is_hc' ) && wi_is_hc( $campaign_id );

		if ( $is_hc ) {
			$query_flag = 'thankyou';
		} else {
			$query_flag = 'confirmed';
		}

		$url = $base;
		$url = add_query_arg( $query_flag, '', $url );

		if ( isset( $webinar_data->paid_status ) && 'paid' === $webinar_data->paid_status && ! empty( $webinar_data->paid_code ) ) {
			$url = add_query_arg( sanitize_text_field( $webinar_data->paid_code ), '', $url );
		}

		return esc_url_raw( $url );
	}
}

if ( ! function_exists( 'wi_url_live_join' ) ) {
	/**
	 * Live-room join URL for a lead.
	 *
	 * @param object $webinar_data Campaign row.
	 * @param string $lead_id      Lead hash.
	 * @param string $watch_type   live|replay.
	 * @return string
	 */
	function wi_url_live_join( $webinar_data, $lead_id = '', $watch_type = 'live' ) {
		wi_ensure_participant_url_builders_loaded();
		if ( function_exists( 'wi_ty_build_live_join_url' ) ) {
			return wi_ty_build_live_join_url( $webinar_data, $lead_id, $watch_type );
		}
		return '';
	}
}

if ( ! function_exists( 'wi_url_registration' ) ) {
	/**
	 * Registration landing URL for a campaign.
	 *
	 * @param object $webinar_data Campaign row.
	 * @return string
	 */
	function wi_url_registration( $webinar_data ) {
		if ( ! is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
			return '';
		}
		if ( class_exists( 'WebinarignitionManager' ) ) {
			return esc_url_raw( WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'registration' ) );
		}
		return '';
	}
}

if ( ! function_exists( 'wi_page_role' ) ) {
	/**
	 * Canonical role of a WI-linked page — the one place every resolver should ask
	 * "what is this page for" instead of guessing from its own local rules.
	 *
	 * Reads, in this order, stopping at the first match:
	 *   1. _wi_primary_surface (reg|ty) — the explicit lock the builder panel already writes.
	 *   2. webinarignition_thank_you_page, read tolerant of both write styles ('yes' and
	 *      legacy int/string '1') — see class-wi-save-scanner.php for the same tolerant read.
	 *   3. Campaign role fields (custom_thankyou_page / custom_closed_page /
	 *      live-over-closed meta / custom_webinar_page).
	 *   4. Shortcode content — ty_* vs reg_* block markers.
	 *
	 * No match at all is reported as 'unknown' — callers must never treat 'unknown' as a
	 * registration page just because nothing else matched either.
	 *
	 * @param int  $page_id                    Page ID.
	 * @param bool $ignore_primary_surface_lock Skip step 1 — used by the one-time migration
	 *                                          (inc/cli/wi-role-migration-cli.php) to work out
	 *                                          what the lock *should* say before writing it.
	 * @return string One of registration|thankyou|room|closed|unknown.
	 */
	function wi_page_role( $page_id, $ignore_primary_surface_lock = false ) {
		$page_id = absint( $page_id );
		if ( $page_id <= 0 || 'page' !== get_post_type( $page_id ) ) {
			return 'unknown';
		}

		// 1) Explicit lock (builder panel / AI publish path).
		if ( ! $ignore_primary_surface_lock ) {
			$primary = sanitize_key( (string) get_post_meta( $page_id, '_wi_primary_surface', true ) );
			if ( 'reg' === $primary ) {
				return 'registration';
			}
			if ( 'ty' === $primary ) {
				return 'thankyou';
			}
		}

		// 2) Dedicated TY meta — tolerant of 'yes' and legacy 1 / '1'.
		$ty_meta = get_post_meta( $page_id, 'webinarignition_thank_you_page', true );
		if ( 'yes' === (string) $ty_meta || '1' === (string) $ty_meta || 1 === (int) $ty_meta ) {
			return 'thankyou';
		}

		// 3) Campaign role fields.
		$campaign_id = (int) get_post_meta( $page_id, 'webinarignitionx_webinar_id', true );
		if ( $campaign_id <= 0 ) {
			$campaign_id = (int) get_post_meta( $page_id, 'webinarignitionx_meta_box_select', true );
		}
		if ( $campaign_id > 0 && class_exists( 'WebinarignitionManager' ) ) {
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
			if ( is_object( $webinar_data ) ) {
				if ( ! empty( $webinar_data->custom_thankyou_page ) && (int) $webinar_data->custom_thankyou_page === $page_id ) {
					return 'thankyou';
				}
				if ( 'yes' === (string) get_post_meta( $page_id, 'webinarignition_live_over_closed_page', true )
					|| ( ! empty( $webinar_data->custom_closed_page ) && (int) $webinar_data->custom_closed_page === $page_id ) ) {
					return 'closed';
				}
				if ( ! empty( $webinar_data->custom_webinar_page ) && (int) $webinar_data->custom_webinar_page === $page_id ) {
					return 'room';
				}
			}
		}

		// 4) Shortcode content — ty_* vs reg_* block markers.
		if ( function_exists( 'wi_builder_panel_content_has_surface_shortcodes' ) ) {
			if ( wi_builder_panel_content_has_surface_shortcodes( $page_id, 'ty' ) ) {
				return 'thankyou';
			}
			if ( wi_builder_panel_content_has_surface_shortcodes( $page_id, 'reg' ) ) {
				return 'registration';
			}
		} else {
			$content = (string) get_post_field( 'post_content', $page_id, 'raw' );
			if ( function_exists( 'wi_normalize_shortcode_quotes' ) ) {
				$content = wi_normalize_shortcode_quotes( $content ); // #Builder-Escape.
			}
			if ( '' !== $content ) {
				if ( preg_match( '/\[\s*webinarignition_ty_[a-z0-9_]+\b/i', $content )
					|| preg_match( '/\[\s*wi_webinar_block\b[^\]]*\bblock=\\\\?["\']ty_/is', $content ) ) {
					return 'thankyou';
				}
				if ( preg_match( '/\[\s*wi_webinar_block\b[^\]]*\bblock=\\\\?["\']reg_/is', $content ) ) {
					return 'registration';
				}
			}
		}

		return 'unknown';
	}
}

if ( ! function_exists( 'wi_page_is_campaign_main_page' ) ) {
	/**
	 * Whether this page is a campaign's own main container page.
	 *
	 * The main page is created together with the campaign and holds the campaign title. On HC it
	 * *is* the landing page the router renders; on GB it is only the container — a page that can
	 * sit in custom_registration_page (and even carry _wi_primary_surface='reg') without being a
	 * registration surface at all. Measured on wp2leads.com campaign 27 (gb): main page 2250,
	 * content = title only (28 chars), no shortcode, _wp_page_template='', _wi_page_mode='none',
	 * listed in custom_registration_page=[2255,2250] and therefore warned as "no shortcode".
	 *
	 * Read-only and deliberately campaign-type agnostic: HC callers keep their main page because
	 * it is a real surface, GB callers filter it out.
	 *
	 * Two sources, because both write paths exist in the wild:
	 *   1. WebinarignitionManager::webinarignition_get_webinar_post_id() (campaign table).
	 *   2. Option 'wi_webinar_post_id_<id>' — written by class-webinarignition.php and the
	 *      page-repair migration, not necessarily in sync with the table.
	 *
	 * @param int $post_id     Page post ID.
	 * @param int $campaign_id WebinarIgnition campaign id.
	 * @return bool
	 */
	function wi_page_is_campaign_main_page( $post_id, $campaign_id ) {
		$post_id     = absint( $post_id );
		$campaign_id = absint( $campaign_id );
		if ( $post_id < 1 || $campaign_id < 1 ) {
			return false;
		}
		if ( class_exists( 'WebinarignitionManager' )
			&& is_callable( array( 'WebinarignitionManager', 'webinarignition_get_webinar_post_id' ) )
			&& (int) WebinarignitionManager::webinarignition_get_webinar_post_id( $campaign_id ) === $post_id ) {
			return true;
		}
		return (int) get_option( 'wi_webinar_post_id_' . $campaign_id, 0 ) === $post_id;
	}
}

if ( ! function_exists( 'wi_page_role_blocks_registration_use' ) ) {
	/**
	 * Whether this page must never be handed out or stored as a registration page.
	 *
	 * One shared answer for every guard on the registration side, so the four places that ask
	 * cannot drift apart. Deliberately as narrow as the guards that already exist:
	 *
	 *   - Only a *positive* thankyou/closed answer blocks. 'unknown' means "nothing found" and
	 *     must never have a consequence; 'room' and 'registration' pass untouched.
	 *   - A page carrying both reg_* and ty_* shortcodes is a mixed page. wi_page_role() reports
	 *     'thankyou' for those because step 4 tests ty first, so a tie is let through here
	 *     instead of being blocked on the strength of an ordering detail.
	 *   - The _wi_primary_surface lock is skipped by default. Both writers of that lock used to
	 *     set 'reg' on thank-you pages without asking first, so trusting it here would wave
	 *     through exactly the pages this guard exists for.
	 *
	 * @param int  $page_id                     Page ID.
	 * @param bool $ignore_primary_surface_lock Skip the _wi_primary_surface lock (default true).
	 * @return bool True only when the page is provably a thank-you or ended page.
	 */
	function wi_page_role_blocks_registration_use( $page_id, $ignore_primary_surface_lock = true ) {
		$page_id = absint( $page_id );
		if ( $page_id < 1 || ! function_exists( 'wi_page_role' ) ) {
			return false;
		}
		$role = (string) wi_page_role( $page_id, (bool) $ignore_primary_surface_lock );
		if ( 'thankyou' !== $role && 'closed' !== $role ) {
			return false;
		}
		if ( function_exists( 'wi_builder_panel_content_has_surface_shortcodes' )
			&& wi_builder_panel_content_has_surface_shortcodes( $page_id, 'ty' )
			&& wi_builder_panel_content_has_surface_shortcodes( $page_id, 'reg' ) ) {
			return false;
		}
		return true;
	}
}

if ( ! function_exists( 'wi_participant_utm_forward_args' ) ) {
	/**
	 * The incoming UTM values, ready to be carried onto another page of the same funnel.
	 *
	 * Both rescue redirects in this file set (draft registration page → default registration
	 * page) and in inc/wi-thankyou-routing.php (TY page without a lead → registration page)
	 * are *source* hops: the visitor is sent on with a bare permalink, and every UTM value
	 * that made the routing pick the page for his audience is lost on the way. Once the
	 * destination is reached, nothing remembers which audience it was — the routing cannot
	 * act and the attribution columns stay empty on a following registration. Measured
	 * 2026-09-29: this is the historic defect the routing was built around, and it exists on
	 * these two hops as well.
	 *
	 * Deliberately UTM only: these are rescues of an address that *used* to exist, not
	 * one-click links, so nothing personal (name, address, login, readonly) is carried along.
	 * The registration page must not inherit a prefill from a link nobody wrote.
	 *
	 * Values are rawurlencode()d because add_query_arg() does not encode (a "+" in a value
	 * would arrive as a space).
	 *
	 * @param array|null $request Optional request array; $_GET when omitted.
	 * @return array<string,string> Key => encoded value.
	 */
	function wi_participant_utm_forward_args( $request = null ) {
		if ( null === $request ) {
			$request = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		if ( ! is_array( $request ) ) {
			return array();
		}

		$out = array();
		foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ) as $key ) {
			if ( ! isset( $request[ $key ] ) || ! is_scalar( $request[ $key ] ) ) {
				continue;
			}
			$value = sanitize_text_field( wp_unslash( (string) $request[ $key ] ) );
			if ( '' === $value ) {
				continue;
			}
			$out[ $key ] = rawurlencode( $value );
		}

		return $out;
	}
}

if ( ! function_exists( 'wi_registration_page_offline_redirect' ) ) {
	/**
	 * A registration page that is no longer public must not answer with "Page not found".
	 *
	 * Turning "Active" off in the dashboard now sets the WordPress page to draft, which is what
	 * the panel's "Draft" label claimed all along. WordPress then serves that address as a 404
	 * (measured on Cloudways staging 2026-08-13: HTTP 404, title "Page not found"). Anyone who
	 * still has the old link in a mail, a post or a chat would land there.
	 *
	 * So the address is caught and the visitor is sent to the campaign's default registration
	 * page — the one page the host is not allowed to switch off (see the guard in
	 * wi_registration_pages_usage_ajax_save(), inc/wi-admin-zero-tech.php).
	 *
	 * Deliberately narrow, because a 404 handler that guesses is worse than a 404:
	 *   - only pages, only non-public ones (draft/pending), never a published page;
	 *   - only when wi_page_role() positively says "registration" — a thank-you, room or
	 *     unknown page is left alone;
	 *   - never on a preview request, so the host's own draft preview keeps working;
	 *   - never to a target that is itself not public, and never to itself.
	 *
	 * @return void
	 */
	function wi_registration_page_offline_redirect() {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		if ( ! is_404() ) {
			return;
		}
		// Host preview of a draft (?preview=true / preview_id) is a legitimate way to open this
		// page. It is not a 404 in the normal case, but never compete with it either.
		if ( isset( $_GET['preview'] ) || isset( $_GET['preview_id'] ) || isset( $_GET['p'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$query_vars = ( isset( $GLOBALS['wp_query'] ) && isset( $GLOBALS['wp_query']->query_vars ) )
			? (array) $GLOBALS['wp_query']->query_vars
			: array();

		$page = null;
		$page_id_qv = isset( $query_vars['page_id'] ) ? absint( $query_vars['page_id'] ) : 0;
		if ( $page_id_qv > 0 ) {
			$page = get_post( $page_id_qv );
		}
		if ( ! ( $page instanceof WP_Post ) ) {
			$pagename = isset( $query_vars['pagename'] ) ? (string) $query_vars['pagename'] : '';
			if ( '' === $pagename && isset( $query_vars['name'] ) ) {
				$pagename = (string) $query_vars['name'];
			}
			if ( '' === $pagename ) {
				return;
			}
			// get_page_by_path() does not filter by status, so it still finds the page whose
			// slug this used to be. That is the whole point of this handler.
			$page = get_page_by_path( $pagename, OBJECT, 'page' );
		}
		if ( ! ( $page instanceof WP_Post ) || 'page' !== $page->post_type ) {
			return;
		}
		if ( ! in_array( (string) $page->post_status, array( 'draft', 'pending' ), true ) ) {
			return;
		}

		$campaign_id = (int) get_post_meta( $page->ID, 'webinarignitionx_webinar_id', true );
		if ( $campaign_id < 1 ) {
			$campaign_id = (int) get_post_meta( $page->ID, 'webinarignitionx_meta_box_select', true );
		}
		if ( $campaign_id < 1 ) {
			return;
		}
		// Cover exactly the set the "Active" switch can take offline, no more and no less.
		// The switch works on wi_get_campaign_registration_page_posts(), and that list keeps
		// 'unknown' and 'room' on purpose (inc/wi-admin-zero-tech.php) — only a proven
		// thankyou/closed page is thrown out. Asking for 'registration' here was narrower than
		// the switch: a page whose role reads 'unknown' could be switched off and then answered
		// 404 instead of sending the visitor on. 27 published pages in 21 campaigns stood in
		// that list with role 'unknown' when this was measured on staging.
		//
		// A thank-you or ended page is still refused here — those never belong in the
		// registration list, and catching them would paper over the wrong thing. The campaign
		// meta read above is the membership test; a page without it is a real 404 and stays one.
		if ( function_exists( 'wi_page_role_blocks_registration_use' ) ) {
			if ( wi_page_role_blocks_registration_use( $page->ID ) ) {
				return;
			}
		} elseif ( 'registration' !== wi_page_role( $page->ID ) ) {
			return;
		}
		if ( ! function_exists( 'wi_get_default_registration_page_id_for_campaign' ) ) {
			return;
		}

		$target_id = (int) wi_get_default_registration_page_id_for_campaign( $campaign_id );
		if ( $target_id < 1 || $target_id === (int) $page->ID ) {
			return;
		}
		if ( in_array( (string) get_post_status( $target_id ), array( 'draft', 'pending', 'trash', 'auto-draft' ), true ) ) {
			return;
		}
		$target = get_permalink( $target_id );
		if ( ! $target ) {
			return;
		}

		// One-click registration links carry the recipient's name and address
		// (…?register-now&n=…&e=…&readonly=true&login=true — built for the host in
		// inc/wi-agent-chat.php and offered as a share field in inc/assets/class-admin-scripts.php).
		// get_permalink() has no query string, so until now the whole prefill was thrown away here
		// and the recipient met an empty form instead of being registered. Measured 2026-08-13 on
		// Cloudways staging, 4.18.69: page 2245 -> 2241, optName and optEmail both empty.
		//
		// A named list, never the whole query string. These five are exactly the keys WebinarIgnition
		// itself puts into a one-click link (measured across the repo: inc/wi-agent-chat.php,
		// inc/wi-capability-kernel.php, inc/assets/class-admin-scripts.php, inc/js/webinarignition-admin.min.js
		// and UI/app/tab1.php emit no others), and all five are read again on the registration
		// surface behind the ?register-now gate in
		// inc/lp/partials/registration_page/optin-form-generate.php (line 40) and inc/lp/auto-register.php.
		// The form also reads ln, sal, r, first and email, but no WI link builder ever writes them,
		// so they stay out — a key nobody sends is attack surface for no gain.
		//
		// Room and thank-you keys (lid, confirmed, wi_state, watch_type, live, webinar, replay) are
		// deliberately absent: wi_maybe_redirect_live_join_to_canonical_room_base() sits on
		// template_redirect at -3 and has already answered such a request long before this handler
		// runs. Measured on the same draft page — a ?live&webinar&lid hit leaves with lid,
		// wi_state and watch_type intact. Repeating them here would put a room state on a
		// registration page, which is exactly what the separated surfaces forbid.
		if ( isset( $_GET['register-now'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			// A one-click link is a real email address in a real inbox. It may only travel to a page
			// of the same campaign — never into a foreign funnel. The resolver exempts
			// default_registration_page and custom_registration_page from its own ownership test
			// (inc/lp/wi-router.php), so the question is asked again here rather than assumed.
			$wi_target_campaign = (int) get_post_meta( $target_id, 'webinarignitionx_webinar_id', true );
			if ( $wi_target_campaign < 1 ) {
				$wi_target_campaign = (int) get_post_meta( $target_id, 'webinarignitionx_meta_box_select', true );
			}
			if ( $wi_target_campaign === $campaign_id ) {
				$wi_forward = array( 'register-now' => '' );
				foreach ( array( 'n', 'e', 'readonly', 'login' ) as $wi_key ) {
					if ( ! isset( $_GET[ $wi_key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
						continue;
					}
					// ?n[]=a arrives as an array. Casting it would emit "Array to string conversion"
					// into the response body before the 302 — on a server without an output buffer
					// wp_redirect() then fails with "headers already sent" and the visitor is left on
					// the 404 instead of the registration page. Measured 2026-08-14 on staging.
					if ( ! is_scalar( $_GET[ $wi_key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
						continue;
					}
					$wi_val = sanitize_text_field( wp_unslash( (string) $_GET[ $wi_key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					if ( '' === $wi_val ) {
						continue;
					}
					// add_query_arg() does not encode (build_query() passes $urlencode = false), so a
					// plus sign in an address would arrive as a space and the address would be wrong.
					$wi_forward[ $wi_key ] = rawurlencode( $wi_val );
				}
				$target = esc_url_raw( add_query_arg( $wi_forward, $target ) );
			}
		}

		// The UTM values that picked this funnel's audience for the visitor are carried on, so
		// the page he lands on can still be routed and attributed (see
		// wi_participant_utm_forward_args() for why this was missing and what it cost).
		$wi_utm_forward = wi_participant_utm_forward_args();
		if ( ! empty( $wi_utm_forward ) ) {
			$target = esc_url_raw( add_query_arg( $wi_utm_forward, $target ) );
		}

		// 302, not 301: the host can switch the page back on at any moment, and a browser that
		// cached a permanent redirect would keep skipping it long after that.
		wi_ty_safe_redirect_if_different( $target, 302 );
	}
	add_action( 'template_redirect', 'wi_registration_page_offline_redirect', 1 );
}

if ( ! function_exists( 'wi_resolve_evergreen_redirect' ) ) {
	/**
	 * Server-side evergreen post-submit redirect hint for registration JS.
	 *
	 * @param object $webinar_data Campaign row.
	 * @return array join_url, slot_unix, redirect_target (join|ty|'').
	 */
	function wi_resolve_evergreen_redirect( $webinar_data ) {
		$out = array(
			'join_url'         => '',
			'slot_unix'        => 0,
			'redirect_target'  => '',
		);

		if ( ! is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
			return $out;
		}

		if ( function_exists( 'wi_resolve_webinar_room_base_url' ) ) {
			$out['join_url'] = esc_url_raw( wi_resolve_webinar_room_base_url( $webinar_data ) );
		} elseif ( class_exists( 'WebinarignitionManager' ) ) {
			$out['join_url'] = esc_url_raw( WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' ) );
		}

		$lp_schedule_type = isset( $webinar_data->lp_schedule_type ) ? (string) $webinar_data->lp_schedule_type : '';

		if ( ! class_exists( 'WiEventSchedule' ) ) {
			return $out;
		}

		$slot_dt = null;
		if ( 'fixed' === $lp_schedule_type ) {
			$slot_dt = WiEventSchedule::parse_fixed_evergreen_submit( $webinar_data );
		} elseif ( 'delayed' === $lp_schedule_type ) {
			$lead_tz = '';
			if ( ! empty( $webinar_data->webinar_timezone ) ) {
				$lead_tz = WiEventSchedule::normalize_tz( $webinar_data->webinar_timezone );
			}
			$slot_dt = WiEventSchedule::evergreen_authoritative_slot_for_lead( $webinar_data, $lead_tz );
		}

		if ( $slot_dt instanceof DateTimeImmutable ) {
			$out['slot_unix'] = (int) $slot_dt->getTimestamp();
			if ( function_exists( 'wi_mail_notif_is_immediate_start' ) && wi_mail_notif_is_immediate_start( $slot_dt, 5 ) ) {
				$out['redirect_target'] = 'join';
			} else {
				$out['redirect_target'] = 'ty';
			}
		}

		return $out;
	}
}
