<?php
/**
 * Participant page freshness: one generation number per campaign and surface, an ETag built
 * from it, per-state cacheability, and a page cache of our own in the object cache.
 *
 * Why this file exists (measured 2026-11-08 on the QA site):
 *
 * - The anonymous registration page carried NO cache-control, NO etag and NO age. It was built
 *   in PHP on every single visit: 2.5 s time to first byte, of which ~1.55 s is PHP (0.60 s
 *   before plugins_loaded, 0.62 s until template_redirect, ~0.35 s rendering) and ~1.0 s network.
 *   Nothing was stale in the database; the page simply was never stored anywhere.
 * - The reverse case was just as bad: inc/lp/js/registration-page.js sat on the server with an
 *   old md5 while the repo had a new one, and its URL still said ?ver=4.27.1, so a browser that
 *   had it kept it (twice in one day, 2026-11-08). The version came from the plugin version, and
 *   in dev mode from the file's mtime. Neither changes when a file changes without a version bump.
 *
 * What is built here, in the order Tobias decided it (2026-11-08):
 *
 * 1. A generation number per campaign and surface (wi_gen_<id>_<surface>), increased by every
 *    write path that visibly changes a page. Everything else keys off it, so a write can never
 *    leave a readable old copy behind.
 * 2. Cacheability per STATE, not per surface: a clean anonymous registration page is
 *    `public, max-age=60, stale-while-revalidate=600` with an ETag built from the generation.
 *    Thank-you page, countdown, room, evergreen, ?lid, Stripe return and previews stay
 *    `private, no-store`, because with 60 s a countdown-to-live switch would come too late and
 *    the audience would be locked out at the start.
 * 3. Targeted purge of exactly that campaign's pages, never a full purge.
 * 4. A page cache of our own in the object cache (Redis). The key carries campaign, surface,
 *    generation and language, so a key written before a change is never read again.
 * 5. Build stamps per deploy and the deploy check live in wi-asset-version.php and
 *    scripts/sync-cloudways-staging.sh, because they belong to delivery, not to rendering.
 *
 * Hard rule: this file never caches a response that could carry a participant's own data. The
 * gate is the house's own detector (wi_is_participant_cache_bypass_request()), which already
 * refuses ?lid, ?e, ?wi_ptab, participant cookies, ?confirmed, ?live, ?wi_state, Stripe returns
 * and console requests. On top of it: no logged-in user, no preview, no admin, no POST.
 *
 * @package Webinar_Ignition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ─────────────────────────────────────────────────────────────────────────────
// 1. The generation number
// ─────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_fresh_surfaces' ) ) {
	/**
	 * The surfaces a generation is kept for.
	 *
	 * 'reg' and 'thankyou' are participant pages, 'room' and 'replay' are the live room and the
	 * replay. They are separate numbers on purpose: moving the term changes the room and the
	 * registration page, but repainting the form must not throw the room out of a viewer's tab.
	 *
	 * @return string[]
	 */
	function wi_fresh_surfaces() {
		return array( 'reg', 'thankyou', 'room', 'replay' );
	}
}

if ( ! function_exists( 'wi_fresh_gen' ) ) {
	/**
	 * Current generation of one campaign surface.
	 *
	 * Stored as its own non-autoloaded option, so it costs nothing on unrelated requests and
	 * survives an object cache flush (a flush must never resurrect an old page).
	 *
	 * @param int    $campaign_id Campaign id.
	 * @param string $surface     One of wi_fresh_surfaces().
	 * @return int Always at least 1.
	 */
	function wi_fresh_gen( $campaign_id, $surface ) {
		$campaign_id = absint( $campaign_id );
		$surface     = sanitize_key( (string) $surface );
		if ( $campaign_id < 1 || '' === $surface ) {
			return 1;
		}
		$gen = (int) get_option( 'wi_gen_' . $campaign_id . '_' . $surface, 1 );
		return $gen > 0 ? $gen : 1;
	}
}

if ( ! function_exists( 'wi_fresh_bump' ) ) {
	/**
	 * Say that a campaign changed: increase its generations and purge its pages.
	 *
	 * Called AFTER a confirmed write, never before and never on a failed one. The order matters:
	 * the generation goes up first, so a purge that fails still leaves every later request with a
	 * key nobody wrote, and the page cache of the server (Breeze/Varnish) is emptied after it.
	 *
	 * @param int      $campaign_id Campaign id.
	 * @param string[] $surfaces    Which surfaces changed; empty means all of them.
	 * @param string   $reason      Short word for logs and for the measuring script.
	 * @return int[] The new generations, keyed by surface.
	 */
	function wi_fresh_bump( $campaign_id, $surfaces = array(), $reason = '' ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return array();
		}
		$surfaces = is_array( $surfaces ) && ! empty( $surfaces ) ? $surfaces : wi_fresh_surfaces();
		$new      = array();
		foreach ( $surfaces as $surface ) {
			$surface = sanitize_key( (string) $surface );
			if ( '' === $surface ) {
				continue;
			}
			$next = wi_fresh_gen( $campaign_id, $surface ) + 1;
			update_option( 'wi_gen_' . $campaign_id . '_' . $surface, $next, false );
			$new[ $surface ] = $next;
		}

		// The page cache of the server: exactly this campaign's pages.
		if ( function_exists( 'wi_purge_campaign_page_cache' ) ) {
			wi_purge_campaign_page_cache( $campaign_id );
		} else {
			wi_fresh_purge_urls( wi_fresh_campaign_urls( $campaign_id ) );
		}

		/**
		 * Fires after a campaign's participant pages were declared changed.
		 *
		 * @param int      $campaign_id Campaign id.
		 * @param string[] $surfaces    Surfaces whose generation went up.
		 * @param string   $reason      Short word, e.g. "webinar_saved" or "page_saved".
		 */
		do_action( 'wi_fresh_bumped', $campaign_id, $surfaces, (string) $reason );

		return $new;
	}
}

if ( ! function_exists( 'wi_fresh_campaign_urls' ) ) {
	/**
	 * The campaign's own participant URLs (registration and thank-you pages).
	 *
	 * Used for the purge, so it must work in every context, including a wp-cli run where the
	 * frontend includes (and the page resolver that lives in them) are not loaded. The house
	 * helper is preferred when it is there; otherwise the campaign's own fields are read.
	 *
	 * External thank-you redirects are somebody else's site and are never touched.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return string[]
	 */
	function wi_fresh_campaign_urls( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return array();
		}
		if ( function_exists( 'wi_campaign_public_urls' ) ) {
			$urls = wi_campaign_public_urls( $campaign_id );
			if ( is_array( $urls ) && ! empty( $urls ) ) {
				return array_values( array_unique( $urls ) );
			}
		}

		$urls = array();
		$data = get_option( 'webinarignition_campaign_' . $campaign_id );
		if ( is_array( $data ) ) {
			$data = json_decode( wp_json_encode( $data ), false );
		}
		if ( ! is_object( $data ) ) {
			return array();
		}

		if ( ! empty( $data->webinar_permalink ) ) {
			$urls[] = (string) $data->webinar_permalink;
		}

		$page_ids = array();
		if ( ! empty( $data->default_registration_page ) ) {
			$page_ids[] = absint( $data->default_registration_page );
		}
		if ( ! empty( $data->custom_registration_page ) ) {
			foreach ( (array) $data->custom_registration_page as $page_id ) {
				$page_ids[] = absint( $page_id );
			}
		}
		if ( ! empty( $data->custom_registration_pages ) ) {
			$slots = is_object( $data->custom_registration_pages )
				? get_object_vars( $data->custom_registration_pages )
				: (array) $data->custom_registration_pages;
			foreach ( $slots as $slot ) {
				if ( is_object( $slot ) && ! empty( $slot->page_id ) ) {
					$page_ids[] = absint( $slot->page_id );
				} elseif ( is_array( $slot ) && ! empty( $slot['page_id'] ) ) {
					$page_ids[] = absint( $slot['page_id'] );
				}
			}
		}
		if ( ! empty( $data->custom_thankyou_page ) ) {
			$page_ids[] = absint( $data->custom_thankyou_page );
		}

		foreach ( array_unique( array_filter( $page_ids ) ) as $page_id ) {
			$permalink = get_permalink( $page_id );
			if ( is_string( $permalink ) && '' !== $permalink ) {
				$urls[] = $permalink;
			}
		}

		return array_values( array_unique( array_filter( $urls ) ) );
	}
}

if ( ! function_exists( 'wi_fresh_purge_urls' ) ) {
	/**
	 * Purge a list of URLs in whatever page cache answers, per URL where it can.
	 *
	 * @param string[] $urls Absolute URLs.
	 * @return bool True when at least one purge ran.
	 */
	function wi_fresh_purge_urls( $urls ) {
		$urls = is_array( $urls ) ? array_values( array_filter( $urls ) ) : array();
		if ( empty( $urls ) ) {
			return false;
		}
		$purged = false;

		// Breeze on Cloudways: the disk cache and Varnish are two stores, both take a URL list.
		if ( function_exists( 'breeze_purge_local_cache_for_urls' ) && function_exists( 'breeze_get_cache_base_path' ) ) {
			breeze_purge_local_cache_for_urls( $urls, breeze_get_cache_base_path() );
			$purged = true;
		}

		foreach ( $urls as $url ) {
			$page_id = url_to_postid( $url );
			if ( $page_id > 0 ) {
				// Breeze, Varnish and everything that listens to the WordPress action.
				do_action( 'purge_post_cache', $page_id );
				$purged = true;
			}
		}

		if ( class_exists( 'Breeze_PurgeCache' ) && is_callable( array( 'Breeze_PurgeCache', 'purge_varnish_urls' ) ) ) {
			Breeze_PurgeCache::purge_varnish_urls( $urls );
			$purged = true;
		}
		if ( has_action( 'litespeed_purge_url' ) ) {
			foreach ( $urls as $url ) {
				do_action( 'litespeed_purge_url', $url );
			}
			$purged = true;
		}
		if ( function_exists( 'rocket_clean_files' ) ) {
			rocket_clean_files( $urls );
			$purged = true;
		}

		return $purged;
	}
}

// ─────────────────────────────────────────────────────────────────────────────
// 2. What this request is
// ─────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_fresh_locale' ) ) {
	/**
	 * The language this response is in, as a value for the ETag and the cache key.
	 *
	 * @return string e.g. "en_US".
	 */
	function wi_fresh_locale() {
		$lang = function_exists( 'determine_locale' ) ? (string) determine_locale() : (string) get_locale();
		$lang = preg_replace( '/[^A-Za-z0-9_]/', '', $lang );
		return '' !== $lang ? $lang : 'en';
	}
}

if ( ! function_exists( 'wi_fresh_request_context' ) ) {
	/**
	 * Decide what this request may do: be shared, be private, or not be touched at all.
	 *
	 * Returns:
	 *   array( 'state' => 'public',  'campaign' => 99571, 'surface' => 'reg' )
	 *   array( 'state' => 'private' )            never store, never share
	 *   array( 'state' => 'none' )               not a WI participant page, hands off
	 *
	 * @return array{state:string,campaign?:int,surface?:string}
	 */
	function wi_fresh_request_context() {
		static $cache = null;
		if ( is_array( $cache ) ) {
			return $cache;
		}

		$none    = array( 'state' => 'none' );
		$private = array( 'state' => 'private' );

		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			$cache = $none;
			return $cache;
		}
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'GET' !== (string) $_SERVER['REQUEST_METHOD'] ) {
			$cache = $private;
			return $cache;
		}
		if ( is_user_logged_in() ) {
			$cache = $private;
			return $cache;
		}
		if ( function_exists( 'wi_console_is_request' ) && wi_console_is_request() ) {
			$cache = $private;
			return $cache;
		}
		if ( ! empty( $_GET['preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$cache = $private;
			return $cache;
		}

		// The house detector: any participant-bearing state (lid, prefill, cookies, TY, room,
		// Stripe return, console) is never shareable. This is the one gate that matters.
		if ( function_exists( 'wi_is_participant_cache_bypass_request' ) && wi_is_participant_cache_bypass_request() ) {
			$cache = $private;
			return $cache;
		}

		if ( is_404() || is_search() || is_feed() || is_preview() ) {
			$cache = $none;
			return $cache;
		}

		// Which campaign owns this page? The registration page is the only shareable one.
		if ( ! is_singular( 'page' ) || ! function_exists( 'wi_lookup_campaign_id_for_registration_page' ) ) {
			$cache = $none;
			return $cache;
		}
		$campaign_id = (int) wi_lookup_campaign_id_for_registration_page( (int) get_queried_object_id() );
		if ( $campaign_id < 1 ) {
			$cache = $none;
			return $cache;
		}

		// A custom thank-you page is never shareable, even without ?lid.
		if ( function_exists( 'wi_lookup_campaign_id_for_custom_thankyou_page' ) ) {
			$ty = (int) wi_lookup_campaign_id_for_custom_thankyou_page( (int) get_queried_object_id() );
			if ( $ty > 0 ) {
				$cache = $private;
				return $cache;
			}
		}

		$cache = array(
			'state'    => 'public',
			'campaign' => $campaign_id,
			'surface'  => 'reg',
		);
		return $cache;
	}
}

// ─────────────────────────────────────────────────────────────────────────────
// 3. ETag, cache-control, and our own page cache
// ─────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_fresh_page_signature' ) ) {
	/**
	 * A short fingerprint of the page's own stored content.
	 *
	 * The generation covers every write that goes through a hook. This covers the page text
	 * itself, which is the most common visible change (colours, layout, a paragraph) and the one
	 * where a page can be listed by more than one campaign. Two independent facts, so a content
	 * change never depends on a hook having fired for the right campaign.
	 *
	 * @return string 8 hex digits, or '' when this is not a singular page.
	 */
	function wi_fresh_page_signature() {
		static $memo = null;
		if ( is_string( $memo ) ) {
			return $memo;
		}
		$memo = '';
		if ( ! function_exists( 'get_queried_object_id' ) ) {
			return $memo;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id < 1 ) {
			return $memo;
		}
		$post = get_post( $post_id );
		if ( ! is_object( $post ) || ! isset( $post->post_content ) ) {
			return $memo;
		}
		$memo = substr( md5( (string) $post->post_content ), 0, 8 );
		return $memo;
	}
}

if ( ! function_exists( 'wi_fresh_etag' ) ) {
	/**
	 * The validator for this response: campaign, surface, generation, page content, language.
	 *
	 * No Last-Modified, on purpose: it has one-second resolution, and a change inside the same
	 * second would be invisible to it. The generation and the content hash are exact.
	 *
	 * @param int    $campaign_id Campaign id.
	 * @param string $surface     Surface key.
	 * @return string Quoted ETag value.
	 */
	function wi_fresh_etag( $campaign_id, $surface ) {
		$signature = wi_fresh_page_signature();
		return '"wi-' . absint( $campaign_id ) . '-' . sanitize_key( (string) $surface )
			. '-' . wi_fresh_gen( $campaign_id, $surface )
			. ( '' !== $signature ? '-' . $signature : '' )
			. '-' . wi_fresh_locale() . '"';
	}
}

if ( ! function_exists( 'wi_fresh_cache_key' ) ) {
	/**
	 * Object-cache key for one rendered page.
	 *
	 * @param int    $campaign_id Campaign id.
	 * @param string $surface     Surface key.
	 * @return string
	 */
	function wi_fresh_cache_key( $campaign_id, $surface ) {
		return 'page:' . absint( $campaign_id ) . ':' . sanitize_key( (string) $surface )
			. ':' . wi_fresh_gen( $campaign_id, $surface )
			. ':' . ( wi_fresh_page_signature() ?: 'x' )
			. ':' . wi_fresh_locale();
	}
}

if ( ! function_exists( 'wi_fresh_send_headers' ) ) {
	/**
	 * Set the headers for the state this request is in.
	 *
	 * @param array $context Result of wi_fresh_request_context().
	 * @return void
	 */
	function wi_fresh_send_headers( $context ) {
		if ( headers_sent() ) {
			return;
		}
		if ( 'public' === $context['state'] ) {
			header( 'Cache-Control: public, max-age=60, stale-while-revalidate=600', true );
			header( 'ETag: ' . wi_fresh_etag( $context['campaign'], $context['surface'] ), true );
			header( 'Vary: Accept-Language', false );
			return;
		}
		if ( 'private' === $context['state'] ) {
			// Participant-bearing state: nothing may keep a copy. This is also what the existing
			// bypass layer sends; repeating it here keeps one place that knows both states.
			header( 'Cache-Control: no-cache, no-store, must-revalidate, max-age=0, private', true );
			header_remove( 'ETag' );
			header_remove( 'Last-Modified' );
		}
	}
}

if ( ! function_exists( 'wi_fresh_if_none_match' ) ) {
	/**
	 * True when the browser already holds exactly this version.
	 *
	 * @param string $etag Quoted ETag.
	 * @return bool
	 */
	function wi_fresh_if_none_match( $etag ) {
		$sent = isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) ? (string) $_SERVER['HTTP_IF_NONE_MATCH'] : '';
		if ( '' === $sent ) {
			return false;
		}
		// WordPress slashes every superglobal (wp_magic_quotes()), so the quotes of an ETag arrive
		// as \" and a plain === comparison never matches (measured 2026-11-08: "*" gave 304, the
		// exact value gave 200). Unslash first, then compare.
		$sent = function_exists( 'wp_unslash' ) ? wp_unslash( $sent ) : stripslashes( $sent );
		foreach ( explode( ',', $sent ) as $candidate ) {
			$candidate = trim( $candidate );
			if ( '*' === $candidate || $candidate === $etag || 'W/' . $candidate === $etag ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_fresh_handle_response' ) ) {
	/**
	 * One place for both states: headers, a 304 when the browser is current, a served copy when
	 * we have one, and otherwise an output buffer that stores what WordPress produced.
	 *
	 * Runs on template_redirect after the house bypass layer (priority 1), so a private request
	 * already has its no-store headers before this touches anything.
	 *
	 * @return void
	 */
	function wi_fresh_handle_response() {
		if ( is_admin() ) {
			return;
		}
		$context = wi_fresh_request_context();
		if ( 'none' === $context['state'] ) {
			return;
		}

		wi_fresh_send_headers( $context );

		if ( 'private' === $context['state'] ) {
			return;
		}

		$etag = wi_fresh_etag( $context['campaign'], $context['surface'] );

		if ( wi_fresh_if_none_match( $etag ) ) {
			status_header( 304 );
			header_remove( 'Content-Type' );
			exit;
		}

		$key    = wi_fresh_cache_key( $context['campaign'], $context['surface'] );
		$cached = wp_cache_get( $key, 'wi_page_fresh' );
		if ( is_string( $cached ) && '' !== $cached ) {
			header( 'X-WI-Page-Cache: hit' );
			echo $cached; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- stored page output.
			exit;
		}

		header( 'X-WI-Page-Cache: miss' );
		ob_start( 'wi_fresh_store_buffer' );
	}
}

if ( ! function_exists( 'wi_fresh_store_buffer' ) ) {
	/**
	 * Store the finished page for the next anonymous visitor and hand it back untouched.
	 *
	 * Only a complete, successful HTML page is stored. A fragment, an error page or an empty
	 * buffer is dropped silently, because a wrong copy is worse than a slow page.
	 *
	 * @param string $buffer Page output.
	 * @param int    $phase  PHP buffer phase.
	 * @return string The same buffer.
	 */
	function wi_fresh_store_buffer( $buffer, $phase = 0 ) {
		if ( ! is_string( $buffer ) || strlen( $buffer ) < 1024 ) {
			return $buffer;
		}
		$unfinished = (bool) ( $phase & PHP_OUTPUT_HANDLER_CLEAN );
		if ( $unfinished || false === strpos( $buffer, '</html>' ) ) {
			return $buffer;
		}
		if ( http_response_code() !== 200 ) {
			return $buffer;
		}
		$context = wi_fresh_request_context();
		if ( 'public' !== $context['state'] ) {
			return $buffer;
		}
		$key = wi_fresh_cache_key( $context['campaign'], $context['surface'] );
		wp_cache_set( $key, $buffer, 'wi_page_fresh', 120 );
		return $buffer;
	}
}

// A copy is only good while the generation it was written under is current, and 120 s is a
// ceiling, not a promise: with max-age 60 in the browser this always expires behind it.
add_action( 'template_redirect', 'wi_fresh_handle_response', 4 );

// ─────────────────────────────────────────────────────────────────────────────
// 4. Every write path that changes a page says so
// ─────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_fresh_on_webinar_saved' ) ) {
	/**
	 * A campaign was saved (wp-admin form, kernel, importer, chat): every surface may have
	 * changed, the term, the CTA, the texts, the template.
	 *
	 * @param mixed $campaign     Campaign data as written.
	 * @param mixed $old_campaign Campaign data before the save.
	 * @return void
	 */
	function wi_fresh_on_webinar_saved( $campaign = null, $old_campaign = null ) {
		$campaign_id = 0;
		if ( is_object( $campaign ) && ! empty( $campaign->id ) ) {
			$campaign_id = absint( $campaign->id );
		} elseif ( is_object( $campaign ) && ! empty( $campaign->webinar_id ) ) {
			$campaign_id = absint( $campaign->webinar_id );
		}
		if ( $campaign_id < 1 ) {
			return;
		}
		wi_fresh_bump( $campaign_id, array(), 'webinar_saved' );
	}
}
add_action( 'webinar_saved', 'wi_fresh_on_webinar_saved', 20, 2 );

if ( ! function_exists( 'wi_fresh_on_page_saved' ) ) {
	/**
	 * A page that belongs to a campaign was written: the form colours, the layout, a paragraph,
	 * a new block. Found through the same lookup the render path uses, so the answer is exact.
	 *
	 * @param int     $post_id Post id.
	 * @param WP_Post $post    Post object.
	 * @return void
	 */
	function wi_fresh_on_page_saved( $post_id, $post = null ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! is_object( $post ) || 'page' !== $post->post_type ) {
			return;
		}
		if ( 'publish' !== $post->post_status && 'private' !== $post->post_status ) {
			return;
		}
		if ( ! function_exists( 'wi_lookup_campaign_id_for_registration_page' ) ) {
			return;
		}
		// The lookup memoizes per request; a save must not read its own pre-save answer.
		if ( isset( $GLOBALS['wi_reg_page_campaign_lookup_cache'] ) ) {
			unset( $GLOBALS['wi_reg_page_campaign_lookup_cache'] );
		}
		$campaign_id = (int) wi_lookup_campaign_id_for_registration_page( (int) $post_id );
		if ( $campaign_id < 1 && function_exists( 'wi_lookup_campaign_id_for_custom_thankyou_page' ) ) {
			$campaign_id = (int) wi_lookup_campaign_id_for_custom_thankyou_page( (int) $post_id );
		}
		if ( $campaign_id < 1 ) {
			return;
		}
		wi_fresh_bump( $campaign_id, array(), 'page_saved' );
	}
}
add_action( 'save_post', 'wi_fresh_on_page_saved', 20, 2 );

if ( ! function_exists( 'wi_fresh_on_campaign_option' ) ) {
	/**
	 * The belt under the hooks above: any write to a campaign option is a campaign change.
	 *
	 * Not every write path fires `webinar_saved` (the kernel's own persist_and_verify, an
	 * importer, a migration script). This one sees the stored option itself, so a term, a CTA,
	 * a template switch or a template field cannot slip past the generation, whatever wrote it.
	 *
	 * The generation options are named wi_gen_*, so this cannot call itself.
	 *
	 * @param string $option Option name.
	 * @return void
	 */
	function wi_fresh_on_campaign_option( $option ) {
		if ( ! is_string( $option ) || 0 !== strpos( $option, 'webinarignition_campaign_' ) ) {
			return;
		}
		if ( ! preg_match( '/^webinarignition_campaign_(\d+)$/', $option, $m ) ) {
			return;
		}
		$campaign_id = (int) $m[1];
		if ( $campaign_id < 1 ) {
			return;
		}
		wi_fresh_bump( $campaign_id, array(), 'campaign_option' );
	}
}
add_action( 'updated_option', 'wi_fresh_on_campaign_option', 20, 1 );
add_action( 'added_option', 'wi_fresh_on_campaign_option', 20, 1 );

if ( ! function_exists( 'wi_fresh_state' ) ) {
	/**
	 * Everything this feature currently says about a campaign, for a measuring script or a
	 * host-facing diagnostic. Reads only.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return array
	 */
	function wi_fresh_state( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		$out         = array(
			'campaign' => $campaign_id,
			'gen'      => array(),
			'etag'     => array(),
			'urls'     => wi_fresh_campaign_urls( $campaign_id ),
		);
		foreach ( wi_fresh_surfaces() as $surface ) {
			$out['gen'][ $surface ]  = wi_fresh_gen( $campaign_id, $surface );
			$out['etag'][ $surface ] = wi_fresh_etag( $campaign_id, $surface );
		}
		return $out;
	}
}
