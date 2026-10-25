<?php
/**
 * WI — a checkout on ANOTHER domain, bought from inside a WI live room.
 *
 * Origin of this file: the demo carried a hand-made plugin `wi-iframe-checkout` (1.0.0) that
 * did the two things a WooCommerce checkout needs before it can be bought from a WI room that
 * lives on a different domain — W frames S (W = webinarignition.com, S = the shop, e.g.
 * demo.webinarignition.com; the pair is described in inc/wi-bridge.php):
 *
 *   1. it removed the frame headers, so the shop's checkout page may be shown inside the CTA
 *      iFrame at all, and
 *   2. it forced `SameSite=None; Secure` on the WooCommerce cookies, so the cart survives the
 *      cross-site frame instead of arriving empty.
 *
 * That plugin did both GLOBALLY — every single response of the shop lost its clickjacking
 * protection, forever, for everybody. This file rebuilds the same two effects for the one
 * request that actually needs them: a request that provably comes from the WI site the shop
 * is PAIRED with (Strang A bridge, inc/wi-bridge.php). Every other request on the shop — the
 * whole rest of the internet included — keeps exactly the headers and cookies it has today.
 *
 * The gate (wi_iframe_checkout_context()) is the whole point of this file, so it is narrow on
 * purpose. It opens on any one of these, each of them its own verified proof:
 *
 *   - `?wi_at=` carries a token signed with the shared secret. Only a WI CTA can build such a
 *     URL (WI_Capability_Kernel::commerce_offer_url() → wi_agent_checkout_token_param()), and
 *     a stranger who copies the link cannot mint one. This needs the secret, not a configured
 *     pair: #CTA-zwei Teil 3 (2026-10-02) therefore tries it BEFORE the bridge-connection test,
 *     so a webinar origin still opens the frame on a shop whose bridge is not paired.
 *   - the verified token already sits in the WooCommerce session (inc/wi-bridge-shop.php kept
 *     it there) — the buyer walking deeper into the shop without the parameter in the URL. Same
 *     proof as the token above, same "no secret, no hit" fail-closed.
 *   - the request's own `Referer` is one of the paired WI sites — and ONLY those. A browser sets
 *     that header itself: the page that embeds the iFrame is the WI room, so the frame request
 *     carries the WI origin. Somebody framing the shop from his own domain cannot make the
 *     browser claim otherwise. One shop may serve SEVERAL webinar pages (wi_bridge_origins_live()),
 *     and each extension opens exactly that one origin — never `*`, never this shop's own host. The shop's OWN host never counts here: the browser sends its own
 *     Referer on every internal navigation, so accepting it would relax headers and cookies on
 *     every page of the shop again — the very bug this file ends. The Referer test therefore
 *     reads wi_iframe_checkout_parent_hosts(), which is deliberately NOT the CSP list; without a
 *     configured paired site that list is empty and the test cannot match at all (fail-closed).
 *     This is the only way in that requires a CONNECTED bridge (the paired origin is unknown
 *     otherwise), so it stays gated behind wi_bridge_is_connected().
 *
 * A proof has to survive the buyer's own clicks, or it is worth nothing: the first page the CTA
 * opens carries the token, but WooCommerce's "Add to cart" form posts to the bare product
 * permalink and drops every query argument. That POST was therefore no longer gated, its cookies
 * came without `SameSite=None`, the browser refused to store them in the cross-site iFrame and the
 * cart was empty on the next page — measured 2026-10-15, see
 * wi_iframe_checkout_keep_token_in_form(), which keeps the token on that form action.
 *
 * What the relaxation looks like (deliberately NOT "remove the protection"):
 *
 *   - `X-Frame-Options` is removed, because that header cannot name an allowed origin any more
 *     (ALLOW-FROM is dead in every current browser). The permission itself is expressed in
 *     `Content-Security-Policy: frame-ancestors 'self' https://<paired WI site>` — an explicit
 *     allow-list, never `*`. Browsers that understand `frame-ancestors` ignore
 *     `X-Frame-Options`, so both have to be touched; a security plugin's OTHER directives are
 *     preserved, only `frame-ancestors` is rewritten.
 *   - On a page that sends no framing header at all, adding `frame-ancestors 'self' …` is
 *     STRICTER than what was there before — this file never widens anything silently.
 *   - The relaxed response is marked `Cache-Control: private, no-store`, so a page cache can
 *     never hand the relaxed variant (or the strict one) to the wrong visitor.
 *   - Admin, login and the OAuth consent screen are NOT touched. The demo plugin also removed
 *     the headers on `admin_init`/`login_init`; nothing about a cross-site checkout needs the
 *     WordPress admin to be frameable, so that part is deliberately not reproduced.
 *
 * Everything degrades silently (house style): no bridge, no token, no WooCommerce, no HTTPS →
 * no relaxation, and the shop behaves as before. The file is idempotent: it does nothing twice
 * when the old `wi-iframe-checkout` plugin is still active (its `woocommerce_set_cookie_enabled`
 * handler removes the cookie before WooCommerce ever reaches `woocommerce_set_cookie_options`,
 * and it has already taken the frame headers off the response).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_iframe_checkout_allowed_origins' ) ) {
	/**
	 * The origins that may frame the shop while a WI CTA drives the request.
	 *
	 * `'self'` keeps today's same-origin behaviour (a host-authored CTA on the shop's own room
	 * does exactly that on the demo). After that comes the WHOLE list of paired webinar origins
	 * (wi_bridge_origins_live()): one shop may serve several webinar pages, and each entry is one
	 * origin its owner agreed to. Still never `*`: the shop stays unframeable for everybody else,
	 * and the list is capped (wi_bridge_max_origins, default 5).
	 *
	 * This is the CSP allow-list, NOT the Referer allow-list: `'self'` may frame itself (harmless,
	 * and the browser needs that entry), but it must never satisfy the Referer test — see
	 * wi_iframe_checkout_parent_hosts(), which is built from this list WITHOUT `'self'`. The two
	 * stay separate on purpose and must not be merged back into one function.
	 *
	 * @return string[] CSP source expressions.
	 */
	function wi_iframe_checkout_allowed_origins() {
		$origins = array( "'self'" );
		if ( function_exists( 'wi_bridge_origins_live' ) ) {
			foreach ( (array) wi_bridge_origins_live() as $live ) {
				$live = trim( (string) $live );
				if ( '' !== $live ) {
					$origins[] = $live;
				}
			}
		} elseif ( function_exists( 'wi_bridge_origin_live' ) ) {
			// Older wi-bridge.php without the list: the single address, exactly as before.
			$live = trim( (string) wi_bridge_origin_live() );
			if ( '' !== $live ) {
				$origins[] = $live;
			}
		}

		$origins = array_map( 'trim', (array) $origins );
		$origins = array_values( array_filter( $origins, 'strlen' ) );
		$origins = array_values( array_unique( $origins ) );

		/**
		 * Filter the origins allowed to frame a WI-driven checkout.
		 *
		 * Entries are CSP source expressions: `'self'` or an origin such as
		 * `https://webinarignition.com`. Adding a third-party origin here genuinely opens the
		 * shop up to it — only do that when that site really is the one embedding the CTA.
		 *
		 * @param string[] $origins Allowed origins.
		 */
		return (array) apply_filters( 'wi_iframe_checkout_allowed_origins', $origins );
	}
}

if ( ! function_exists( 'wi_iframe_checkout_parent_hosts' ) ) {
	/**
	 * Hosts that count as "the page embedding me IS the paired WI site" for the Referer test.
	 *
	 * Deliberately a DIFFERENT set from wi_iframe_checkout_allowed_origins(), and the separation
	 * is the point: that one is the CSP `frame-ancestors` allow-list, where `'self'` belongs. The
	 * Referer test must NEVER be satisfied by the shop's own host — a browser sends its own
	 * Referer on every internal navigation, so a `'self'` hit there would drop X-Frame-Options and
	 * flip the WooCommerce cookies to `SameSite=None` on every page of the shop (the exact hole
	 * this function closes). So this list is the allowed origins WITHOUT `'self'`, and any host
	 * equal to home_url()'s host is dropped even if a filter added it.
	 *
	 * Built from wi_bridge_origins_live(), so it holds EVERY paired webinar host — one entry per
	 * origin the owner opened, and only those (capped by wi_bridge_max_origins, default 5).
	 * Unconfigured (wi_bridge_origins_live() is empty when nothing is set) → the list is empty
	 * and the Referer test can never match. Fail-closed, same intent as the CSP list.
	 *
	 * @return string[] Lower-case hosts, no scheme.
	 */
	function wi_iframe_checkout_parent_hosts() {
		$self = wp_parse_url( home_url(), PHP_URL_HOST );
		$self = ( is_string( $self ) && '' !== $self ) ? strtolower( $self ) : '';

		$candidates = array();
		foreach ( wi_iframe_checkout_allowed_origins() as $origin ) {
			if ( "'self'" === $origin ) {
				continue; // own origin: belongs in frame-ancestors, never in the Referer list.
			}
			$candidates[] = $origin;
		}

		/**
		 * Filter the hosts the Referer test accepts as the counterpart WI site.
		 *
		 * Entries are hosts, not CSP expressions; a full origin works too. Adding a host here lets
		 * its pages open the gate — only name a site that really embeds the CTA. home_url()'s own
		 * host is dropped afterwards either way.
		 *
		 * @param string[] $candidates Hosts (lower-cased during normalisation below).
		 */
		$candidates = (array) apply_filters( 'wi_iframe_checkout_parent_hosts', $candidates );

		// One normalisation for both sources: host only, lower-case, no own host, no empties.
		$hosts = array();
		foreach ( $candidates as $candidate ) {
			if ( ! is_scalar( $candidate ) ) {
				continue;
			}
			$host = wp_parse_url( trim( (string) $candidate ), PHP_URL_HOST );
			if ( ! is_string( $host ) || '' === $host ) {
				continue;
			}
			$host = strtolower( $host );
			if ( '' !== $self && $host === $self ) {
				continue; // never the own host — see the docblock.
			}
			$hosts[] = $host;
		}

		return array_values( array_unique( $hosts ) );
	}
}

if ( ! function_exists( 'wi_iframe_checkout_context' ) ) {
	/**
	 * The gate: is THIS request one a WI CTA drives?
	 *
	 * Cheap (a query parameter, one session read, one header) and honest — every signal is
	 * verified, none is guessed. A positive answer is cached for the request; a negative one is
	 * NOT, because the WooCommerce session is only readable once `woocommerce_init` has run and
	 * the cookie filter may be reached before that.
	 *
	 * The token and the session token are tried first and do NOT require a connected bridge
	 * (#CTA-zwei Teil 3): a token that verifies is its own proof, and it needs the shared secret
	 * anyway, so an unconnected shop still opens nothing. Only the Referer signal needs the
	 * connection — and it is the narrowest of the three: only the PAIRED counterpart host counts,
	 * never this shop's own host (see wi_iframe_checkout_parent_hosts()).
	 *
	 * @return array{active:bool,via:string}
	 */
	function wi_iframe_checkout_context() {
		static $hit = null;
		if ( is_array( $hit ) ) {
			return $hit;
		}

		$connected = function_exists( 'wi_bridge_is_connected' ) && wi_bridge_is_connected();

		// 1) The signed webinar token: only a WI CTA builds it, the secret lives on both sides.
		//    Tried BEFORE the bridge-connection test (#CTA-zwei Teil 3): a token that verifies is
		//    its own proof of a webinar origin, and it needs the shared secret anyway — without
		//    one wi_bridge_token_verify() fails closed, so an unconnected shop still opens nothing.
		if ( isset( $_GET['wi_at'] ) && is_scalar( $_GET['wi_at'] ) && function_exists( 'wi_bridge_token_verify' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only token, verified right here.
			$raw    = trim( (string) wp_unslash( $_GET['wi_at'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$claims = ( '' === $raw ) ? null : wi_bridge_token_verify( $raw );
			if ( is_array( $claims ) && ! empty( $claims['c'] ) ) {
				// #email-readonly (2026-10-08): the campaign travels with the proof, so a reader
				// further down (the checkout adjustment) can ask THAT campaign what the host
				// wants — instead of guessing or locking a field he never asked to lock.
				$hit = array( 'active' => true, 'via' => 'token', 'campaign_id' => absint( $claims['c'] ) );
				return $hit;
			}
		}

		// 2) The verified token already in the session — the buyer navigates deeper (cart →
		//    checkout) without the parameter still being in the URL. Same proof as (1), but the
		//    session copy is only honoured while the bridge is STILL connected (#FUND2, Prüfer
		//    2026-10-02): the stored token is not re-verified here, so a secret the admin revoked
		//    must close this door too — otherwise an old session kept the gate open after the
		//    connection was gone (the pre-change code returned early on a disconnected bridge).
		if ( $connected && function_exists( 'wi_bridge_shop_session_token' ) && did_action( 'woocommerce_init' ) ) {
			$session = wi_bridge_shop_session_token();
			if ( is_array( $session ) && ! empty( $session['c'] ) ) {
				$hit = array( 'active' => true, 'via' => 'session' );
				return $hit;
			}
		}

		// 3) The parent frame IS the paired WI site. Set by the browser, not by the page — and
		//    this is the ONE way that needs a CONNECTED bridge: the paired site's origin is not
		//    configured otherwise, so wi_iframe_checkout_parent_hosts() is empty and the test
		//    cannot match (fail-closed). It never holds this shop's own host: our own Referer
		//    (present on every internal navigation) must not open the gate.
		if ( $connected && ! empty( $_SERVER['HTTP_REFERER'] ) ) {
			$referer = (string) $_SERVER['HTTP_REFERER']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed, never printed.
			$host    = wp_parse_url( $referer, PHP_URL_HOST );
			if ( is_string( $host ) && '' !== $host && in_array( strtolower( $host ), wi_iframe_checkout_parent_hosts(), true ) ) {
				$hit = array( 'active' => true, 'via' => 'referer' );
				return $hit;
			}
		}

		return array( 'active' => false, 'via' => '' );
	}
}

if ( ! function_exists( 'wi_iframe_checkout_is_active' ) ) {
	/**
	 * True when this request is a WI-driven one and may therefore be framed by the paired site.
	 *
	 * The three ways in are the signed token, the session token and a Referer from the PAIRED
	 * site — never this shop's own host (FUND: a self-Referer used to open the gate on every page).
	 *
	 * @return bool
	 */
	function wi_iframe_checkout_is_active() {
		$context = wi_iframe_checkout_context();
		return ! empty( $context['active'] );
	}
}

if ( ! function_exists( 'wi_iframe_checkout_is_https' ) ) {
	/**
	 * Is this shop served over HTTPS? A `SameSite=None` cookie is refused by browsers without
	 * `Secure`, and WooCommerce's own `secure` flag is not trustworthy behind a proxy — so we
	 * ask both sides.
	 *
	 * @return bool
	 */
	function wi_iframe_checkout_is_https() {
		if ( function_exists( 'is_ssl' ) && is_ssl() ) {
			return true;
		}
		$scheme = wp_parse_url( home_url(), PHP_URL_SCHEME );
		return is_string( $scheme ) && 'https' === strtolower( $scheme );
	}
}

if ( ! function_exists( 'wi_iframe_checkout_strip_frame_ancestors' ) ) {
	/**
	 * Remove ONLY the `frame-ancestors` directive from a Content-Security-Policy value and keep
	 * every other directive — a security plugin's `default-src`, `script-src` and so on must
	 * survive this untouched.
	 *
	 * @param string $value One CSP header value (without the header name).
	 * @return string Remaining directives, or '' when nothing else was in there.
	 */
	function wi_iframe_checkout_strip_frame_ancestors( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		$keep = array();
		foreach ( explode( ';', $value ) as $part ) {
			$part = trim( $part );
			if ( '' === $part || 0 === stripos( $part, 'frame-ancestors' ) ) {
				continue;
			}
			$keep[] = $part;
		}
		return implode( '; ', $keep );
	}
}

if ( ! function_exists( 'wi_iframe_checkout_frame_ancestors_value' ) ) {
	/**
	 * The `frame-ancestors` value this shop answers with on a WI-driven request.
	 *
	 * @return string
	 */
	function wi_iframe_checkout_frame_ancestors_value() {
		$origins = wi_iframe_checkout_allowed_origins();
		if ( empty( $origins ) ) {
			$origins = array( "'self'" );
		}
		$value = 'frame-ancestors ' . implode( ' ', $origins );

		/**
		 * Filter the frame-ancestors value itself (last word before it goes into the header).
		 *
		 * @param string $value CSP directive value.
		 */
		return (string) apply_filters( 'wi_iframe_checkout_frame_ancestors_value', $value );
	}
}

if ( ! function_exists( 'wi_iframe_checkout_relax_headers' ) ) {
	/**
	 * Hand the frame back to exactly wi_iframe_checkout_allowed_origins().
	 *
	 * WordPress and WooCommerce answer a checkout with `X-Frame-Options: SAMEORIGIN` AND
	 * `Content-Security-Policy: frame-ancestors 'self'` (send_frame_options_header() through
	 * WooCommerce's wc_send_frame_options_header() on template_redirect). Both have to change:
	 * browsers that understand `frame-ancestors` IGNORE `X-Frame-Options`, so replacing only one
	 * of the two would change nothing at all.
	 *
	 * X-Frame-Options cannot express "this origin, not everyone" (ALLOW-FROM is not supported
	 * anywhere any more), therefore it is removed and the permission is written as a CSP
	 * allow-list. `'self'` stays in that list, so a same-origin CTA keeps working.
	 *
	 * Runs at `template_redirect` priority 11 — after WooCommerce's own call at 10, which is the
	 * one that puts both headers there in the first place.
	 *
	 * @return void
	 */
	function wi_iframe_checkout_relax_headers() {
		if ( headers_sent() || ! wi_iframe_checkout_is_active() ) {
			return;
		}

		$kept = array();
		foreach ( headers_list() as $header ) {
			if ( 0 !== stripos( $header, 'content-security-policy:' ) ) {
				continue;
			}
			$value = substr( $header, strlen( 'content-security-policy:' ) );
			if ( preg_match( '/frame-ancestors\s*([^;]*)/i', $value, $m ) && preg_match( '/(?:^|\s)\'?none\'?(?:\s|$)/i', $m[1] ) ) {
				// Another part of the product said "never frame me" in so many words
				// (e.g. the OAuth consent screen, inc/wi-oauth-consent.php) — that answer wins
				// over this one. Keep the response exactly as it is.
				return;
			}
			$rest = wi_iframe_checkout_strip_frame_ancestors( $value );
			if ( '' !== $rest ) {
				$kept[] = $rest;
			}
		}

		header_remove( 'X-Frame-Options' );
		header_remove( 'Content-Security-Policy' );

		foreach ( $kept as $rest ) {
			header( 'Content-Security-Policy: ' . $rest, false );
		}
		header( 'Content-Security-Policy: ' . wi_iframe_checkout_frame_ancestors_value(), false );

		// This response depends on the caller's Referer/token, so it must never be reused from a
		// page cache for a different visitor. (A cached STRICT response would equally leave the
		// CTA iFrame empty — the shop may never cache a gated answer.)
		if ( ! headers_sent() ) {
			header( 'Cache-Control: private, no-store, max-age=0' );
		}
	}
}
// Late enough to run AFTER WooCommerce's wc_send_frame_options_header() (template_redirect:10).
add_action( 'template_redirect', 'wi_iframe_checkout_relax_headers', 11 );

if ( ! function_exists( 'wi_iframe_checkout_cookie_options' ) ) {
	/**
	 * WooCommerce cookies, cross-site readable — only for a WI-driven request on HTTPS.
	 *
	 * WooCommerce sets its session and cart cookies through wc_setcookie(), which runs the
	 * `woocommerce_set_cookie_options` filter. Adding `samesite => None` there keeps WooCommerce's
	 * own logic (expiry, path, domain, httponly) intact — unlike the demo plugin, which
	 * re-implemented setcookie() itself and switched WooCommerce's own setter off through
	 * `woocommerce_set_cookie_enabled`. (WooCommerce 6.7+ has this filter; older versions would
	 * need the old hack, which is not reproduced here.)
	 *
	 * `secure` is forced on, because a browser refuses `SameSite=None` without `Secure`; the
	 * caller has already checked that this shop is on HTTPS.
	 *
	 * @param array  $options Cookie options (expires/secure/path/domain/httponly).
	 * @param string $name    Cookie name — part of the filter signature, not used here.
	 * @param string $value   Cookie value — part of the filter signature, not used here.
	 * @return array
	 */
	function wi_iframe_checkout_cookie_options( $options, $name = '', $value = '' ) {
		if ( ! is_array( $options ) ) {
			return $options;
		}
		if ( headers_sent() || ! wi_iframe_checkout_is_https() || ! wi_iframe_checkout_is_active() ) {
			return $options;
		}
		$options['secure']   = true;
		$options['samesite'] = 'None';
		return $options;
	}
}
// Only fires from WooCommerce's own wc_setcookie(), so no other plugin's cookie is touched.
add_filter( 'woocommerce_set_cookie_options', 'wi_iframe_checkout_cookie_options', 10, 3 );

if ( ! function_exists( 'wi_iframe_checkout_keep_token_in_form' ) ) {
	/**
	 * Keep the webinar token on the action of WooCommerce's "Add to cart" form.
	 *
	 * The relaxation above only reaches a request that still proves it came from a webinar. The
	 * one request that ACTUALLY needs it — the POST behind "Add to cart" — had lost that proof:
	 * WooCommerce builds the form action from `$product->get_permalink()`, and a permalink carries
	 * no query arguments at all. So the POST arrived without `wi_at`, the gate stayed shut, and
	 * WooCommerce wrote its three cookies with no `SameSite` attribute.
	 *
	 * Measured on 2026-10-15 (Chrome 155, this shop, this CTA) — that is what emptied the cart:
	 *   - the POST answered with `woocommerce_items_in_cart`, `woocommerce_cart_hash` and
	 *     `wp_woocommerce_session_…`, all WITHOUT `SameSite` and therefore treated as `Lax`;
	 *   - a browser refuses to STORE a `Lax` cookie that arrives in a cross-site iFrame — Chrome
	 *     reported exactly that as `SchemefulSameSiteUnspecifiedTreatedAsLax`, and the cookie jar
	 *     held no WooCommerce cookie before or after the click;
	 *   - the next page ("Cart") was rendered without a session, hence "currently empty"; the page
	 *     after that ("Checkout") said the session had expired.
	 * With this token kept on the action the same click stored all three cookies with
	 * `SameSite=None` and the product stayed in the cart all the way to the checkout.
	 *
	 * Only a request that is ALREADY gated by its own token plants one, so no ordinary visitor of
	 * the shop ever finds a `wi_at` in a form action. An EMPTY action is deliberately left alone:
	 * such a form posts back to the current URL, which already carries the query — that is what
	 * WooCommerce's own `[add_to_cart]` shortcode relies on.
	 *
	 * @param string $action Form action WooCommerce would use (the product permalink).
	 * @return string
	 */
	function wi_iframe_checkout_keep_token_in_form( $action ) {
		$action = (string) $action;
		if ( '' === trim( $action ) || ! function_exists( 'wi_iframe_checkout_context' ) ) {
			return $action;
		}

		// Only the token way plants a token — a session- or Referer-driven request has none in the URL.
		$context = wi_iframe_checkout_context();
		$via     = ( is_array( $context ) && isset( $context['via'] ) ) ? (string) $context['via'] : '';
		if ( empty( $context['active'] ) || 'token' !== $via ) {
			return $action;
		}

		if ( ! isset( $_GET['wi_at'] ) || ! is_scalar( $_GET['wi_at'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only; the value is already in the URL that rendered this page.
			return $action;
		}
		$raw = trim( (string) wp_unslash( $_GET['wi_at'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $raw || false !== strpos( $action, 'wi_at=' ) ) {
			return $action;
		}

		return add_query_arg( 'wi_at', $raw, $action );
	}
}
// After WooCommerce's own `__return_empty_string` (shortcode form, 10): an empty action is left as it is.
add_filter( 'woocommerce_add_to_cart_form_action', 'wi_iframe_checkout_keep_token_in_form', 20 );
