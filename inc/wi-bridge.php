<?php
/**
 * WI Bridge (Strang A): the shared secret, the CTA token and the two signed endpoints
 * that carry a sale from the WooCommerce shop (S) back to the campaign dashboard (W).
 * S and W are whatever pair a site configured (WI_BRIDGE_SHOP_URL / WI_BRIDGE_LIVE_URL, the
 * matching options, or the two `wi_bridge_origin_*` filters). The vendor's own pair
 * (S = demo.webinarignition.com, W = webinarignition.com) is the example these endpoints were
 * built for — never a fallback: an unconfigured side stays ''.
 *
 * Why a bridge at all: W and S are different servers with different wp_salt, so the
 * house-signature used by inc/wi-funnel-purchase.php (hash_hmac over wp_salt('auth'))
 * cannot be verified across the boundary. The bridge uses ONE shared secret
 * (`WI_BRIDGE_SECRET` in the wp-config.php of both sites) — same pattern, different key.
 *
 * Everything here degrades silently: without a secret `wi_bridge_is_connected()` is false,
 * `wi_bridge_token_build()` returns '' and the CTA placeholder stays empty. Without a
 * configured origin there is no endpoint URL at all, and a send answers 'not_connected'
 * instead of posting somewhere. A missing bridge must never break a page, a checkout or a
 * purchase — and it must never point at a host nobody named.
 *
 * The identity of a side is its ADDRESS, not only its host: two rooms can live on ONE host
 * (`https://host/a` next to `https://host/b`), and each serves its REST route under its own path.
 * The path base therefore travels beside the origin — in the token (`o` + `b`), in the `to` claim
 * and on the order (`_wi_at_origin` + `_wi_at_base`) — while the CSP/Referer lists keep naming
 * hosts only. A path-less pair is untouched by this: same URL, same body bytes.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Body-ts tolerance in seconds. Older/newer than this is not processed (the sender re-signs
 * every attempt, so a queued retry never carries a stale stamp).
 *
 * @return int
 */
function wi_bridge_max_skew() {
	return (int) apply_filters( 'wi_bridge_max_skew', 300 );
}

/**
 * The shared secret. Constant first (set in wp-config.php on both sites); an option is the
 * fallback so the later P-A0 pairing code can replace the constant without a deploy.
 *
 * @return string
 */
function wi_bridge_secret() {
	if ( defined( 'WI_BRIDGE_SECRET' ) && '' !== trim( (string) WI_BRIDGE_SECRET ) ) {
		return trim( (string) WI_BRIDGE_SECRET );
	}
	$stored = get_option( 'wi_bridge_secret', '' );
	return is_string( $stored ) ? trim( $stored ) : '';
}

/**
 * True when the bridge has a secret on this site. False on Thursday before the deploy,
 * true after — the single switch everything else hangs off.
 *
 * @return bool
 */
function wi_bridge_is_connected() {
	return '' !== wi_bridge_secret();
}

/**
 * Log one bridge event to error_log. No extra action (Pruefer FUND 5, "kein toter Code"): the
 * log line is the trace, and the shop's visible admin line is built by
 * wi_bridge_outbound_admin_notice(). Lives here because BOTH sides log (W: a 0-euro order that
 * is deliberately not counted; S: a queued call that was given up on).
 *
 * @param string $message Message.
 * @param array  $context Extra context.
 * @return void
 */
function wi_bridge_log_error( $message, $context = array() ) {
	$message = (string) $message;
	$line    = 'WebinarIgnition bridge: ' . $message;
	if ( ! empty( $context ) ) {
		$json = wp_json_encode( $context );
		if ( is_string( $json ) ) {
			$line .= ' ' . $json;
		}
	}
	error_log( $line ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the point of this function.
}

/**
 * Shop origin (S). Constant first, then option, then the `wi_bridge_origin_shop` filter — and
 * '' when none of them answers.
 *
 * There is deliberately NO shipped default: a site that only sets the shared secret must not
 * silently hand a third-party domain (ours) a place in its `frame-ancestors` allow-list or in
 * its accepted referers. Fail-closed: unconfigured = nothing is released. Pair a shop by
 * setting WI_BRIDGE_SHOP_URL (or the `wi_bridge_shop_url` option).
 *
 * @return string Origin without trailing slash, or '' when nothing is configured.
 */
function wi_bridge_origin_shop() {
	$url = defined( 'WI_BRIDGE_SHOP_URL' ) ? (string) WI_BRIDGE_SHOP_URL : '';
	if ( '' === trim( $url ) ) {
		$url = (string) get_option( 'wi_bridge_shop_url', '' );
	}
	return untrailingslashit( trim( (string) apply_filters( 'wi_bridge_origin_shop', $url ) ) );
}

/**
 * Live origin (W). See wi_bridge_origin_shop(): '' when nothing is configured, never a default.
 *
 * @return string Origin without trailing slash, or '' when nothing is configured.
 */
function wi_bridge_origin_live() {
	$url = defined( 'WI_BRIDGE_LIVE_URL' ) ? (string) WI_BRIDGE_LIVE_URL : '';
	if ( '' === trim( $url ) ) {
		$url = (string) get_option( 'wi_bridge_live_url', '' );
	}
	return untrailingslashit( trim( (string) apply_filters( 'wi_bridge_origin_live', $url ) ) );
}

/**
 * One candidate turned into a canonical ORIGIN: `https://host[:port]`, lower-cased, without
 * path, query or fragment. '' when the candidate is not a usable https origin.
 *
 * Why so strict: an origin in `frame-ancestors` and a target for a signed sale have to name a
 * HOST, not a page. A value carrying a path would look like it opens one page while opening the
 * whole host, and `http://…` may neither be framed from an https room nor receive a signed post.
 * A bare host ("webinarignition.com") is refused as well: it names no scheme, so nothing may
 * pick one for it (fail-closed, same intent as wi_bridge_origin_shop()).
 *
 * The PATH is dropped here on purpose — an origin has none. A caller that needs the configured
 * ADDRESS back (a WordPress install in a sub-folder serves its REST route under that sub-folder,
 * Pruefer FUND 1) reads the untouched candidate instead: wi_bridge_live_target_resolution().
 *
 * @param mixed $candidate Raw value (URL or origin).
 * @return string Canonical origin, or ''.
 */
function wi_bridge_normalize_origin( $candidate ) {
	if ( ! is_scalar( $candidate ) ) {
		return '';
	}
	$candidate = trim( (string) $candidate );
	if ( '' === $candidate || false === strpos( $candidate, '://' ) ) {
		return '';
	}
	$scheme = wp_parse_url( $candidate, PHP_URL_SCHEME );
	$host   = wp_parse_url( $candidate, PHP_URL_HOST );
	if ( ! is_string( $scheme ) || 'https' !== strtolower( $scheme ) ) {
		return '';
	}
	if ( ! is_string( $host ) || '' === $host || false !== strpos( $host, ' ' ) ) {
		return '';
	}
	$port = wp_parse_url( $candidate, PHP_URL_PORT );
	$out  = 'https://' . strtolower( $host );
	if ( is_int( $port ) && $port > 0 && 443 !== $port ) {
		$out .= ':' . $port;
	}
	return $out;
}

/**
 * One path turned into the PATH BASE of an address: '' (root) or '/segment[/segment…]'.
 *
 * The path base is everything an address carries between its origin and a route: `https://host`
 * -> '', `https://host/subdir` -> '/subdir'. Trailing slashes, query and fragment are cut off.
 *
 * Why this exists: the identity of a room is its ADDRESS, not only its host. Two webinar pages can
 * live on ONE host (`https://host/a` next to `https://host/b`), and each serves its REST route
 * under its own path — so the path has to travel beside the origin (the token's `b`, the `to` claim,
 * the order meta) instead of being cut off with the origin. `frame-ancestors` and the Referer list
 * keep naming hosts only (see wi_bridge_origins_live()), so those two never read this.
 *
 * Why so strict: a base is appended to a host this site accepted, so it must not be able to point
 * anywhere but at that host. A traversal (`..`, and the encoded `%2e`), a backslash, a space or any
 * character outside the URL path set is refused — a caller then keeps the origin (or, on the money
 * path, the configured pair) instead of building a URL out of junk.
 *
 * @param mixed $candidate Path, path base or a full URL.
 * @return string|null '' (root) or '/subdir' (base) — null when the value is NOT usable as one
 *                     (the caller must tell "root" and "junk" apart).
 */
function wi_bridge_normalize_path_base( $candidate ) {
	if ( ! is_scalar( $candidate ) ) {
		return null;
	}
	$path = trim( (string) $candidate );
	if ( '' === $path ) {
		return '';
	}
	if ( false !== strpos( $path, '://' ) ) {
		$from_url = wp_parse_url( $path, PHP_URL_PATH );
		$path     = is_string( $from_url ) ? $from_url : '';
	} else {
		$path = substr( $path, 0, (int) strcspn( $path, '?#' ) );
	}
	if ( '' === $path ) {
		return '';
	}
	if ( false !== strpos( $path, '..' ) || false !== stripos( $path, '%2e' ) ) {
		return null;
	}
	if ( ! preg_match( '#^(/[A-Za-z0-9\-._~%!$&\'()*+,;=:@]*)+$#', $path ) ) {
		return null;
	}
	$path = untrailingslashit( '/' . ltrim( $path, '/' ) );
	return ( '' === $path || '/' === $path ) ? '' : $path;
}

/**
 * The PATH BASE of this site's own address: '' for an install at the root, '/subdir' for one in a
 * sub-folder. It is the second half of this side's identity (the token's `o` is the host, `b` the
 * path) and it is what lets two rooms on ONE host tell their sales apart.
 *
 * Deliberately NOT baked into wi_bridge_own_origin(): an origin has no path, and the CSP/Referer
 * lists must keep naming hosts only.
 *
 * @return string '' or '/subdir'.
 */
function wi_bridge_own_base() {
	if ( ! function_exists( 'home_url' ) ) {
		return '';
	}
	$base = wi_bridge_normalize_path_base( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
	return is_string( $base ) ? $base : '';
}

/**
 * This site's OWN origin — the one address that identifies the side we are on.
 *
 * It is the token's `o` claim (the webinar side names itself, so the shop knows where the sale
 * belongs) and it is the address a sale must name to be accepted here. '' when this site is not
 * served over https — then nothing is claimed and the shop keeps its configured pair
 * (fail-closed, never a guessed http origin).
 *
 * @return string Canonical origin, or ''.
 */
function wi_bridge_own_origin() {
	return function_exists( 'home_url' ) ? wi_bridge_normalize_origin( home_url() ) : '';
}

/**
 * The `www.` twin of one address: `https://host/subdir` -> `https://www.host/subdir`, and back.
 *
 * Only the HOST is touched (the path base travels along unchanged). WordPress sites are reached
 * under both names, and a shop paired with one of them must not be refused by the other. A host
 * that has no `www.` twin is still mapped to its `www.` name — a name is a name, this only widens
 * the accept-list of hosts that are already this site's own.
 *
 * @param string $address Canonical address (origin + optional base).
 * @return string The other name, or '' when the input is not a usable https address.
 */
function wi_bridge_www_alias( $address ) {
	$origin = wi_bridge_normalize_origin( $address );
	if ( '' === $origin ) {
		return '';
	}
	$base = wi_bridge_normalize_path_base( $address );
	if ( ! is_string( $base ) ) {
		return '';
	}
	$host = strtolower( (string) wp_parse_url( $origin, PHP_URL_HOST ) );
	if ( '' === $host ) {
		return '';
	}
	$port = wp_parse_url( $origin, PHP_URL_PORT );
	$tail = ( is_int( $port ) && $port > 0 && 443 !== $port ) ? ':' . $port : '';
	$host = ( 0 === strpos( $host, 'www.' ) ) ? substr( $host, 4 ) : 'www.' . $host;
	if ( '' === $host ) {
		return '';
	}
	return 'https://' . $host . $tail . $base;
}

/**
 * Every ADDRESS this site may legitimately be addressed as — the names an arriving sale may carry.
 *
 * Why a SET and not home_url() alone (Pruefer FUND 2, 14.10.2026): the recipient check compared
 * `to` against home_url() only, so a message to a `www.` alias, to a proxy/port address
 * (`https://<host>:8443`) or to a staging name was refused with `wrong_recipient` although it had
 * demonstrably reached THIS installation — the shop retried five times, kept a `failed` entry and
 * the room saw nothing, while the previous build (which had no such check) had counted the sale.
 * The set is exactly
 *   - this site's own address (home_url(): origin + path base),
 *   - site_url()'s address (WordPress keeps home_url and site_url apart; either one may be the
 *     address a shop was paired with),
 *   - the `www.` alias of those two hosts, each with the same path base.
 *
 * NEITHER `X-Forwarded-Host` NOR the request's own `Host` header is a source any more
 * (#Prüfer-Fund 1, 15.10.2026). Both are written by the CALLER: a body with a valid signature
 * could name its own recipient (`to=https://fremd.example` + `Host: fremd.example` was accepted and
 * counted in THIS dashboard — measured in both the old and the new build). What a proxy alias
 * really needs is configured on the sender's side (`WI_BRIDGE_LIVE_URL`/`…_URLS`) — a third name
 * must never be believed just because a message claims it.
 *
 * The case the request header used to cover — a proxy that drops the port (`Host: <host>:8443`
 * arrives at PHP as `Host: <host>`) — needs no source of its own: wi_bridge_to_is_own() compares
 * HOSTS, never ports, so the port alias matches the configured address anyway (measured).
 *
 * An empty array means this site cannot name itself over https at all. The caller then keeps
 * today's lenient behaviour (see wi_bridge_rest_sale()) instead of refusing every signed sale.
 *
 * @param mixed $request Kept for callers of the old signature; deliberately UNUSED (see above).
 * @return string[] Canonical addresses, in the order above, deduplicated.
 */
function wi_bridge_own_addresses( $request = null ) {
	unset( $request ); // #Prüfer-Fund 1: the request's own Host header is no longer a source.
	$out = array();
	$own = wi_bridge_own_origin();
	if ( '' !== $own ) {
		$out[] = $own . wi_bridge_own_base();
	}
	if ( function_exists( 'site_url' ) ) {
		$site = wi_bridge_normalize_origin( site_url() );
		if ( '' !== $site ) {
			$base  = wi_bridge_normalize_path_base( (string) wp_parse_url( site_url(), PHP_URL_PATH ) );
			$out[] = $site . ( is_string( $base ) ? $base : '' );
		}
	}
	// Reading $out here copies it: the aliases are added for the two own addresses only, not for
	// one another (a `www.www.` name must never appear).
	foreach ( $out as $address ) {
		$alias = wi_bridge_www_alias( $address );
		if ( '' !== $alias ) {
			$out[] = $alias;
		}
	}

	return array_values( array_unique( $out ) );
}

/**
 * The ORIGINS of wi_bridge_own_addresses() — the same set, host only.
 *
 * For callers that need a name and not a route: the `wrong_recipient` log line names them, and
 * `site_url()`/`www.` aliases keep a message from being refused for a reason that is not one.
 *
 * @param mixed $request Optional WP_REST_Request of the arriving call (its Host header counts).
 * @return string[] Canonical origins, deduplicated.
 */
function wi_bridge_own_origins( $request = null ) {
	$out = array();
	foreach ( wi_bridge_own_addresses( $request ) as $address ) {
		$origin = wi_bridge_normalize_origin( $address );
		if ( '' !== $origin && ! in_array( $origin, $out, true ) ) {
			$out[] = $origin;
		}
	}
	return $out;
}

/**
 * Is one `to` claim addressed to THIS site?
 *
 * Pruefer FUND 2: the comparison is a HOST comparison, not an origin (host+port) one. A port names
 * a listener, not a chamber, and it is exactly the part a proxy in front of WordPress is free to
 * drop: on the Cloudways pair a signed sale addressed to `https://<host>:8443` arrives with
 * `to = …:8443` while PHP only ever sees `Host: <host>` — an origin comparison would refuse a
 * message that demonstrably reached THIS installation, and the purchase would die after five
 * retries. The names (own address, site_url(), their `www.` aliases, the arriving `Host`) still
 * have to match the `to` HOST exactly: a FOREIGN host — the room the sale does not belong to, which
 * is the case this check exists for — stays refused.
 *
 * The PATH decides which chamber of that host is meant, and only when the sender names one:
 *   - `to` without a path (`https://host`) names the host, nothing more. That is what every sender
 *     wrote before the path base existed, so it keeps today's host rule and is accepted here.
 *     Two rooms on one host cannot be told apart by such a claim — the shop has to send the base
 *     for that (see wi_bridge_prepare_request()), and this lenient branch is what keeps an OLDER
 *     shop working.
 *   - `to` with a path (`https://host/subdir`) names one chamber of that host and has to name OURS
 *     (the path base of this site). A path that is not usable (junk, traversal) matches nothing.
 *
 * '' means "no usable `to`" and is never a match — the caller treats a missing target separately
 * (Pruefer FUND 4: counted, logged, never silent).
 *
 * @param mixed $to      The `to` claim of the signed body (address).
 * @param mixed $request Optional WP_REST_Request of the arriving call.
 * @return bool
 */
function wi_bridge_to_is_own( $to, $request = null ) {
	if ( ! is_scalar( $to ) ) {
		return false;
	}
	$raw       = trim( (string) $to );
	$to_origin = wi_bridge_normalize_origin( $raw );
	if ( '' === $to_origin ) {
		return false;
	}
	$to_host = strtolower( (string) wp_parse_url( $to_origin, PHP_URL_HOST ) );
	if ( '' === $to_host ) {
		return false;
	}
	$to_base = wi_bridge_normalize_path_base( $raw );
	if ( null === $to_base ) {
		return false; // Unusable path in `to`: never a match, never silently read as "root".
	}

	foreach ( wi_bridge_own_addresses( $request ) as $mine ) {
		$mine_origin = wi_bridge_normalize_origin( $mine );
		if ( '' === $mine_origin ) {
			continue;
		}
		if ( $to_host !== strtolower( (string) wp_parse_url( $mine_origin, PHP_URL_HOST ) ) ) {
			continue;
		}
		if ( '' === $to_base ) {
			return true;
		}
		$mine_base = wi_bridge_normalize_path_base( $mine );
		if ( is_string( $mine_base ) && $mine_base === $to_base ) {
			return true;
		}
	}
	return false;
}

/**
 * The raw candidates of wi_bridge_origins_live(), in configuration order.
 *
 * Split out of wi_bridge_origins_live() so the LIST of canonical origins (the CSP/Referer
 * allow-list) and the ADDRESSES behind each of them (wi_bridge_live_bases_by_origin(), which keeps
 * a sub-folder path) come from ONE source and can never drift apart.
 *
 * Three sources, in this order:
 *   a) the classic single address (WI_BRIDGE_LIVE_URL / the `wi_bridge_live_url` option, read
 *      through wi_bridge_origin_live() so its filter runs exactly once);
 *   b) WI_BRIDGE_LIVE_URLS / the `wi_bridge_live_urls` option: several addresses, separated by
 *      whitespace or commas;
 *   c) the `wi_bridge_origins_live` filter (an array of candidates).
 *
 * Values are handed through UNTOUCHED (trimmed only): a caller that needs an origin normalises it,
 * a caller that needs the address as configured keeps the path.
 *
 * The candidates are collected on EVERY call (no request-wide cache), so the `wi_bridge_origins_live`
 * filter runs once per lookup — twice for one delivered sale, which needs the list (acceptance) and
 * the configured form (URL) — and a site that hooks it sees exactly the calls that happened.
 *
 * @return string[] Raw candidates.
 */
function wi_bridge_origin_candidates_live() {
	// (a) The classic single address, through its own function so the old filter stays the only one.
	$candidates = array( wi_bridge_origin_live() );

	// (b) The extra list: constant first, option second (same order as the single address).
	$extra = defined( 'WI_BRIDGE_LIVE_URLS' ) ? (string) WI_BRIDGE_LIVE_URLS : '';
	if ( '' === trim( $extra ) ) {
		$extra = (string) get_option( 'wi_bridge_live_urls', '' );
	}
	if ( '' !== trim( (string) $extra ) ) {
		$pieces = preg_split( '/[\s,]+/', (string) $extra );
		if ( is_array( $pieces ) ) {
			foreach ( $pieces as $piece ) {
				$candidates[] = $piece;
			}
		}
	}

	/**
	 * Filter the full list of webinar origins this shop accepts.
	 *
	 * Entries are candidates (URLs, origins or bare hosts) — they run through the same
	 * normalisation as the configured ones. Adding a foreign origin here really does open the
	 * shop to it: only ever name a site that embeds the CTA.
	 *
	 * @param string[] $candidates Raw candidates.
	 */
	return (array) apply_filters( 'wi_bridge_origins_live', $candidates );
}

/**
 * The PATH BASES configured per accepted origin: origin => distinct bases, in configuration order.
 *
 * Read from the SAME candidates as wi_bridge_origins_live(), so the allow-list, the addresses and
 * this view can never drift apart. '' stands for the root — an entry that names the origin and
 * nothing else.
 *
 * @param string[]|null $candidates Optional candidates a caller already collected; null reads them
 *                                  from wi_bridge_origin_candidates_live().
 * @return array<string,string[]> origin => distinct path bases (one entry per configured origin).
 */
function wi_bridge_live_bases_by_origin( $candidates = null ) {
	if ( null === $candidates ) {
		$candidates = wi_bridge_origin_candidates_live();
	}
	$out = array();
	foreach ( (array) $candidates as $candidate ) {
		if ( ! is_scalar( $candidate ) ) {
			continue;
		}
		$candidate = trim( (string) $candidate );
		if ( '' === $candidate ) {
			continue;
		}
		$origin = wi_bridge_normalize_origin( $candidate );
		if ( '' === $origin ) {
			continue;
		}
		$base = wi_bridge_normalize_path_base( $candidate );
		if ( ! is_string( $base ) ) {
			// #Prüfer-Fund 3 (15.10.2026): a JUNK path (umlaut, `%zz`, `..`) used to become '' —
			// i.e. silently the root of that host. That is a silent chamber change: an install that
			// really lives under such a path stops being reachable at its real address and the sale
			// would be delivered to whatever sits at the root. The entry is therefore DROPPED: the
			// caller falls back to its configured pair (the visible old behaviour) and the shop
			// warns about the unlisted target as before. "Junk = root" must never be silent.
			wi_bridge_log_error(
				'configured webinar address has an unusable path and was ignored',
				array( 'address' => $candidate )
			);
			continue;
		}
		$out[ $origin ][] = $base;
	}
	foreach ( $out as $origin => $bases ) {
		$out[ $origin ] = array_values( array_unique( $bases ) );
	}
	return $out;
}

/**
 * One log line when two configured entries name the SAME host with different paths.
 *
 * Such a pair is not automatically wrong — it IS the "two webinar pages on one host" setup — but
 * it is also the shape in which a target can become ambiguous: a token without a path base cannot
 * say which of the two rooms it belongs to, and before this line that happened in total silence
 * (the sale travelled to "the first entry with a path").
 *
 * Throttled to one line per hour: the list is read on every page load and every delivery, and a
 * log that repeats itself is a log nobody reads. Says nothing at all while the configuration is
 * unambiguous.
 *
 * @param string[]|null $candidates Optional candidates (see wi_bridge_live_bases_by_origin()).
 * @return void
 */
function wi_bridge_live_ambiguity_report( $candidates = null ) {
	/* #Prüfer-Fund 5 (15.10.2026): the report used to read the RAW candidates, so a site that
	 * configures two same-host entries that are BOTH dropped for itself (its own host) still logged
	 * "two configured webinar addresses share one host" once an hour — noise about a configuration
	 * that is not in effect. It now runs over the FILTERED list (own host dropped, cap applied),
	 * i.e. exactly the set that really decides a delivery. */
	if ( null === $candidates ) {
		$candidates = wi_bridge_origins_live();
	}
	$ambiguous = array();
	foreach ( wi_bridge_live_bases_by_origin( $candidates ) as $origin => $bases ) {
		if ( count( $bases ) > 1 ) {
			$ambiguous[ $origin ] = $bases;
		}
	}
	if ( empty( $ambiguous ) ) {
		return;
	}
	$key = 'wi_bridge_path_warn_' . md5( (string) wp_json_encode( $ambiguous ) );
	if ( get_transient( $key ) ) {
		return;
	}
	set_transient( $key, 1, HOUR_IN_SECONDS );
	wi_bridge_log_error(
		'two configured webinar addresses share one host with different paths',
		array( 'by_origin' => $ambiguous )
	);
}

/**
 * The one call a host's request makes: run the report over the list that really decides.
 *
 * Kept as its own reader so the allow-list function stays free of a side effect (#Prüfer-Fund 5:
 * the log used to hang off every list read, including reads that had nothing to do with an
 * order).
 *
 * @return void
 */
function wi_bridge_live_ambiguity_check() {
	wi_bridge_live_ambiguity_report( wi_bridge_origins_live() );
}

/**
 * Every webinar origin this shop accepts — the LIST, not the one address.
 *
 * The candidates come from wi_bridge_origin_candidates_live() (classic single address first, then
 * the WI_BRIDGE_LIVE_URLS list, then the `wi_bridge_origins_live` filter) — one source shared with
 * wi_bridge_live_bases_by_origin(), so the list and the addresses cannot drift apart.
 *
 * Rules, all fail-closed: https only, origin without path/query (wi_bridge_normalize_origin()),
 * deduplicated, this shop's OWN host dropped (it reaches itself through the CSP's `'self'` and
 * must never enter the Referer list — see inc/wi-iframe-checkout.php), and capped by
 * `wi_bridge_max_origins` (default 5). An empty list is exactly today's unconfigured state:
 * nothing is released.
 *
 * The PATH an entry may carry stays out of this list and lives in the addresses instead
 * (wi_bridge_live_bases_by_origin()): `frame-ancestors` names origins, and a path there would look
 * like it opens one page while opening the whole host. Two entries of one host therefore collapse
 * into ONE entry here — deliberately, because both rooms may frame the shop.
 *
 * @return string[] Canonical origins in configuration order, at most wi_bridge_max_origins.
 */
function wi_bridge_origins_live() {
	$max = (int) apply_filters( 'wi_bridge_max_origins', 5 );
	if ( $max < 1 ) {
		$max = 1;
	}
	$self_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );

	// One source for candidates, the configured list (a/b/c) — see wi_bridge_origin_candidates_live().
	$candidates = wi_bridge_origin_candidates_live();

	$out = array();
	foreach ( $candidates as $candidate ) {
		if ( ! is_scalar( $candidate ) ) {
			continue;
		}
		$candidate = trim( (string) $candidate );
		if ( '' === $candidate ) {
			continue;
		}
		$origin = wi_bridge_normalize_origin( $candidate );
		if ( '' === $origin ) {
			/* #PRUEF-3 (Prüfer 14.10.2026): this branch used to pass ANY value through
			 * (untrailingslashit($candidate)) — that put `*`, a bare host, an `http://` address and
			 * plain junk into the shop's `frame-ancestors` AND into the Referer list, i.e. exactly
			 * the hole this file exists to close ("Still never `*`" — file header). A value that is
			 * not a clean https origin is therefore DROPPED, not kept: the classic single address
			 * (source a) reaches this point as a clean origin in every shipped configuration, and a
			 * misspelled entry must fail closed, not open the shop. */
			continue;
		}
		$host = strtolower( (string) wp_parse_url( $origin, PHP_URL_HOST ) );
		if ( '' !== $self_host && '' !== $host && $host === $self_host ) {
			continue; // own host: it belongs to the CSP's `'self'`, never to the Referer list.
		}
		if ( in_array( $origin, $out, true ) ) {
			continue;
		}
		$out[] = $origin;
		if ( count( $out ) >= $max ) {
			break;
		}
	}

	return $out;
}

/**
 * Is this origin an accepted target for a SALE that travels home?
 *
 * The shop's accepted set is wi_bridge_origins_live() — the same webinar origins that may frame
 * it. An origin the shop never agreed to is not a target; the caller then keeps its configured
 * pair, i.e. exactly today's behaviour.
 *
 * @param mixed $origin Candidate origin (or URL).
 * @return string Canonical origin when accepted, '' otherwise.
 */
function wi_bridge_origin_is_accepted_live( $origin ) {
	$origin = wi_bridge_normalize_origin( $origin );
	if ( '' === $origin ) {
		return '';
	}
	return in_array( $origin, wi_bridge_origins_live(), true ) ? $origin : '';
}

/**
 * The ADDRESS one accepted origin has to be reached at — the entry of the list that fits the path
 * base the sender named.
 *
 * Why this exists (Pruefer FUND 1, 14.10.2026): wi_bridge_origins_live() hands out canonical
 * ORIGINS (no path — right for `frame-ancestors`), and the sale URL used to be rebuilt from that
 * origin. On an install sitting at `https://room.example/subdir` the shop then posted to
 * `https://room.example/wp-json/wi-bridge/v1/sale`, which is not a route on that site: 404, five
 * attempts, `status=failed` — the purchase never arrived in the dashboard.
 *
 * Why a LOOKUP by base and not "the first entry carrying a path" (P1/P3 dieser Runde, 14.10.2026):
 * since two rooms may share one host, "the first path" is not necessarily THIS room's address, and
 * one room could silently be moved onto a neighbour's path. The address may only come from an entry
 * that fits the base the sender named (the token's `b`, kept on the order):
 *   - $base names an address of that host -> exactly that address. This is the case "two rooms on
 *     one host": both claim the same origin, and only the base says which one is meant.
 *   - $base names one and the list has no such entry -> NO address. Not the entry with another
 *     path either: a room whose address is not listed is not addressed by guessing.
 *   - no $base (an older sender, or a room at the root) -> the address the host is configured with
 *     while there is exactly ONE of them. A path-less pair answers with the origin itself, i.e. the
 *     byte-identical URL a sale had before this change.
 *   - no $base and several addresses on that host -> NO address either: which of them is meant is
 *     genuinely open, and the caller then keeps its configured pair.
 *
 * A candidate that normalises to the same origin but was dropped from the list (own host, cap) is
 * not visible here, so an origin the list does not really carry answers with no address.
 *
 * @param string $origin Accepted origin (from wi_bridge_origin_is_accepted_live()).
 * @param string $base   Path base the sender named ('' = none).
 * @return array{address:string,bases:string[],ambiguous:bool} '' address when no entry settles the
 *         question; ambiguous true when entries exist but none fits the named base.
 */
function wi_bridge_live_target_resolution( $origin, $base = '' ) {
	$out    = array(
		'address'   => '',
		'bases'     => array(),
		'ambiguous' => false,
	);
	$origin = wi_bridge_normalize_origin( (string) $origin );
	if ( '' === $origin ) {
		return $out;
	}
	$base = wi_bridge_normalize_path_base( $base );
	if ( ! is_string( $base ) ) {
		$base = '';
	}
	$by_origin = wi_bridge_live_bases_by_origin();
	if ( empty( $by_origin[ $origin ] ) ) {
		return $out;
	}
	$bases        = $by_origin[ $origin ];
	$out['bases'] = $bases;
	if ( '' !== $base ) {
		if ( in_array( $base, $bases, true ) ) {
			$out['address'] = $origin . $base;
			return $out;
		}
		$out['ambiguous'] = true;
		return $out;
	}
	if ( 1 === count( $bases ) ) {
		$out['address'] = $origin . $bases[0];
		return $out;
	}
	$out['ambiguous'] = true;
	return $out;
}

/**
 * Where one sale travels — and which path base it is addressed to.
 *
 * Returns a URL only when the target is accepted AND its address is unambiguous. '' URL means the
 * caller keeps its configured pair: either this shop never accepted the target (nothing is
 * reported here — wi_bridge_shop_warn_unlisted_target() already named that case where the order
 * was queued) or several configured paths leave the address open. The second case is reported here
 * (log line + `ambiguous` counter, once per order) because the money would otherwise travel
 * silently to whichever room the configured pair belongs to.
 *
 * @param string $target      Candidate origin (the token's `o`, kept on the order).
 * @param string $target_base Path base the sender named (the token's `b`; '' = none).
 * @param string $order_id    Order this call belongs to (for the once-per-purchase counter).
 * @return array{url:string,base:string,ambiguous:bool} base = path base of the returned address.
 */
function wi_bridge_sale_target_resolve( $target, $target_base = '', $order_id = '' ) {
	$out      = array(
		'url'       => '',
		'base'      => '',
		'ambiguous' => false,
	);
	$accepted = wi_bridge_origin_is_accepted_live( $target );
	if ( '' === $accepted ) {
		return $out;
	}
	$resolution = wi_bridge_live_target_resolution( $accepted, $target_base );
	if ( '' === $resolution['address'] ) {
		if ( ! empty( $resolution['ambiguous'] ) ) {
			$out['ambiguous'] = true;
			wi_bridge_log_error(
				'sale target is ambiguous: the configured entries name one host with different paths',
				array(
					'target'      => $accepted,
					'bases'       => $resolution['bases'],
					'stated_base' => (string) $target_base,
					'order_id'    => (string) $order_id,
				)
			);
			if ( function_exists( 'wi_bridge_route_warning_bump' ) ) {
				wi_bridge_route_warning_bump( 'ambiguous', (string) $target, (string) $order_id );
			}
		}
		return $out;
	}

	/* #Prüfer-Fund 2 (15.10.2026): a sender that names NO base (an older room, or a room without a
	 * sub-folder) and a list whose only entry for that host HAS a base — the delivery would land in
	 * the neighbour's path without a word. That is the shape the guaranteed "a target only ever
	 * comes from an entry whose path belongs to the stated base" was written for. Delivered (the
	 * old behaviour, a real room may still be reached there) but SAID: one log line and one count,
	 * once per purchase, so the guess is never silent again. */
	$stated = wi_bridge_normalize_path_base( (string) $target_base );
	$stated = is_string( $stated ) ? $stated : '';
	// #Eigener Fund (15.10.2026, im Erstattungs-Test gemessen): `$resolution` trägt `base` NUR im
	// Erfolgszweig — hier fehlte der Schutz und PHP warf „Undefined array key base" in den Log des
	// Geldpfads. Der Wert wird aus der gefundenen Adresse gelesen, wenn die Auflösung ihn nicht
	// mitliefert; das ist dieselbe eine Quelle (die Adresse), nur ohne Annahme über ihre Form.
	$got = isset( $resolution['base'] ) ? (string) $resolution['base'] : '';
	if ( '' === $got && '' !== (string) $resolution['address'] ) {
		$derived = wi_bridge_normalize_path_base( (string) $resolution['address'] );
		$got     = is_string( $derived ) ? $derived : '';
	}
	if ( '' === (string) $target_base && '' !== $got ) {
		wi_bridge_log_error(
			'sale target named no path base and was addressed to the only configured path of that host',
			array(
				'target'   => $accepted,
				'used'     => $got,
				'order_id' => (string) $order_id,
			)
		);
		if ( function_exists( 'wi_bridge_route_warning_bump' ) ) {
			wi_bridge_route_warning_bump( 'ambiguous', (string) $target, (string) $order_id );
		}
	}

	$out['url']  = $resolution['address'] . '/wp-json/wi-bridge/v1/sale';
	$out['base'] = $got;
	return $out;
}

/**
 * Where a sale for one named target travels — or '' when this shop must not send it to the
 * target's own address (never accepted, or not addressable without guessing — see
 * wi_bridge_sale_target_resolve()).
 *
 * The address-only view of wi_bridge_sale_target_resolve(), and deliberately kept beside it: a
 * caller that only wants the URL should not have to unwrap an array for it. The delivery path
 * itself uses the resolve function, because it needs the path base that belongs to the address as
 * well.
 *
 * #Prüfer-Fund 6 (15.10.2026): this is a PUBLIC reader, not dead code — the docblock used to claim
 * the FUND-1 proof tooling of the previous round calls it, which it does not. What really keeps it
 * is the next reader (a test, a diagnostic, a future caller that only wants the address); a comment
 * that names a caller who does not exist is the kind of claim this product must not make.
 *
 * Pruefer FUND 1: the HOST still has to be one this shop opened (wi_bridge_origin_is_accepted_live()
 * compares canonical origins, i.e. host + port, never a path), but the URL is built from the
 * configured ADDRESS of that site, so an install in a sub-folder receives its own route instead of
 * a 404.
 *
 * @param string $target      Candidate origin (the token's `o`, kept on the order).
 * @param string $target_base Path base the sender named (the token's `b`; '' = none).
 * @param string $order_id    Order this call belongs to (for the once-per-purchase counter).
 * @return string Sale endpoint URL, or '' (the caller keeps its configured pair).
 */
function wi_bridge_sale_url_for_target( $target, $target_base = '', $order_id = '' ) {
	$resolution = wi_bridge_sale_target_resolve( $target, $target_base, $order_id );
	return (string) $resolution['url'];
}

/**
 * The path base of one side's CONFIGURED address: '' for a pair at the root, '/subdir' for one
 * configured in a sub-folder.
 *
 * The configured endpoint URL carries the REST route, so its base cannot be read off the finished
 * URL — it is read from the address the owner wrote (wi_bridge_origin_live()/wi_bridge_origin_shop()
 * return addresses, not bare origins).
 *
 * @param string $side 'in' (S receives W) or 'sale' (W receives S).
 * @return string '' or '/subdir'.
 */
function wi_bridge_endpoint_path_base( $side ) {
	$origin = ( 'sale' === $side ) ? wi_bridge_origin_live() : wi_bridge_origin_shop();
	$base   = wi_bridge_normalize_path_base( $origin );
	return is_string( $base ) ? $base : '';
}

/**
 * The version this site runs — the plugin header's value, read from the constant the plugin
 * defines for exactly that purpose. Used by the ping answer so the webinar side can print
 * "your version · shop version · matches/does not match" instead of the false "Connected" that
 * only ever meant "a secret is set".
 *
 * @return string Version string, or '' when unknown.
 */
function wi_bridge_site_version() {
	if ( defined( 'WEBINARIGNITION_VERSION' ) && '' !== trim( (string) WEBINARIGNITION_VERSION ) ) {
		return trim( (string) WEBINARIGNITION_VERSION );
	}
	return '';
}

/**
 * A form-encoded body for one bridge action (shared by the `ping` box read below).
 *
 * @param string $action Action name.
 * @return string Body, or '' when the action is unknown.
 */
function wi_bridge_signed_body( $action ) {
	$action = sanitize_key( (string) $action );
	if ( '' === $action ) {
		return '';
	}
	$payload = array( 'action' => $action, 'ts' => time() );
	$body    = http_build_query( $payload, '', '&' );
	$secret  = wi_bridge_secret();
	if ( '' === $secret ) {
		return '';
	}
	return $body . '&sig=' . hash_hmac( 'sha256', $body, $secret );
}

/**
 * Ask the paired shop for its side of the truth, in ONE signed ping (#Fix 14, 14.10.2026).
 *
 * Why this and not the false "Connected": `wi_bridge_is_connected()` only ever meant "a secret
 * is set on this site" — with two different secrets on the two sides it still said Connected,
 * and the host learned about it only when a voucher failed with a signature error (measured on
 * the LIVE pair, 14.10.2026: `bad_signature` while the panel showed "Connected").
 *
 * The answer carries the shop's own version and its origin, so the console can say
 * "your version · shop version · matches / does not match" and the host knows whose turn it is
 * to update. It travels through wi_bridge_send() — the ONE transport — so it is signed and
 * timestamped like every other call, and it is never called on a participant's path.
 *
 * @param int $ttl Cache lifetime in seconds (default 5 minutes).
 * @return array{ok:bool,origin:string,version:string,shop_version:string,reason:string,checked_at:int}
 */
function wi_bridge_shop_box_read( $ttl = 300 ) {
	$empty = array(
		'ok'            => false,
		'origin'        => '',
		'version'       => wi_bridge_site_version(),
		'shop_version'  => '',
		'reason'        => '',
		'checked_at'    => 0,
	);

	// A shop that is not configured at all has nothing to answer — no call, honest sentence.
	if ( ! function_exists( 'wi_bridge_endpoint' ) || '' === (string) wi_bridge_endpoint( 'in' ) ) {
		$empty['reason'] = 'no_shop_configured';
		return $empty;
	}
	if ( '' === wi_bridge_secret() ) {
		$empty['reason'] = 'no_secret';
		return $empty;
	}

	$ttl  = max( 30, (int) $ttl );
	$key  = 'wi_bridge_box_' . md5( (string) wi_bridge_endpoint( 'in' ) . '|' . wi_bridge_site_version() );
	$box  = get_transient( $key );
	if ( is_array( $box ) && isset( $box['checked_at'] ) ) {
		return $box;
	}

	$answer = wi_bridge_send( 'ping' );
	$box    = $empty;

	$result = ( is_array( $answer ) && isset( $answer['result'] ) && is_array( $answer['result'] ) ) ? $answer['result'] : array();
	$box['ok']           = ! empty( $answer['ok'] );
	$box['reason']       = $box['ok'] ? '' : ( is_array( $answer ) && ! empty( $answer['error'] ) ? (string) $answer['error'] : 'unreachable' );
	// #Fix14: wi_bridge_send() carries the two ping fields as SCALARS beside `result` (the ping
	// answer has no `result` key) — read both shapes so neither transport change breaks this.
	$box['origin']       = isset( $result['shop_origin'] ) ? (string) $result['shop_origin'] : ( is_array( $answer ) && isset( $answer['shop_origin'] ) ? (string) $answer['shop_origin'] : '' );
	$box['shop_version'] = isset( $result['shop_version'] ) ? (string) $result['shop_version'] : ( is_array( $answer ) && isset( $answer['shop_version'] ) ? (string) $answer['shop_version'] : '' );
	$box['checked_at']   = time();

	set_transient( $key, $box, $ttl );

	return $box;
}

/**
 * Compare this site's version with the shop's — the ONE rule for "does that fit?".
 *
 * Delfault rule: the major.minor lines must be equal and the shop must not be OLDER than this
 * side. A shop that reports no version at all (an older build without the ping answer) is not
 * called "wrong": it reads as "the shop could not say which version it runs — update it there",
 * which is exactly the next step for the host.
 *
 * @param string $mine Version here.
 * @param string $theirs Version reported by the shop ('' = not reported).
 * @return array{state:string,advice:string} state: fits | older | newer | unknown.
 */
function wi_bridge_version_fit( $mine, $theirs ) {
	$mine   = trim( (string) $mine );
	$theirs = trim( (string) $theirs );
	$out    = array( 'state' => 'unknown', 'advice' => '' );

	if ( '' === $theirs ) {
		$out['advice'] = __( 'The shop could not say which version it runs — update WebinarIgnition on the shop.', 'webinar-ignition' );
		return $out;
	}
	if ( '' === $mine ) {
		return $out;
	}
	if ( $mine === $theirs ) {
		$out['state']  = 'fits';
		$out['advice'] = __( 'Both sides run the same version.', 'webinar-ignition' );
		return $out;
	}

	$cut = static function ( $v ) {
		$v = preg_replace( '/[^0-9.].*$/', '', (string) $v );
		$p = array_pad( array_map( 'intval', explode( '.', (string) $v ) ), 3, 0 );
		return $p;
	};
	$a = $cut( $mine );
	$b = $cut( $theirs );

	if ( $b[0] === $a[0] && $b[1] === $a[1] ) {
		$out['state']  = 'fits';
		$out['advice'] = __( 'Same main version on both sides.', 'webinar-ignition' );
		return $out;
	}
	if ( version_compare( $theirs, $mine, '<' ) ) {
		$out['state']  = 'older';
		$out['advice'] = __( 'The shop runs an older version — update WebinarIgnition on the shop.', 'webinar-ignition' );
		return $out;
	}
	$out['state']  = 'newer';
	$out['advice'] = __( 'The shop runs a newer version — update WebinarIgnition here.', 'webinar-ignition' );
	return $out;
}

/**
 * Endpoint URL for one side of the bridge.
 *
 * '' when that side has no configured origin (see wi_bridge_origin_shop()): a bare
 * '/wp-json/wi-bridge/v1/in' would be posted as a relative URL.
 *
 * @param string $side 'in' (S receives W) or 'sale' (W receives S).
 * @return string Endpoint URL, or '' when that side is unconfigured.
 */
function wi_bridge_endpoint( $side ) {
	$origin = ( 'sale' === $side ) ? wi_bridge_origin_live() : wi_bridge_origin_shop();
	if ( '' === $origin ) {
		return '';
	}
	return $origin . ( 'sale' === $side ? '/wp-json/wi-bridge/v1/sale' : '/wp-json/wi-bridge/v1/in' );
}

/**
 * Which endpoint an action travels to.
 *
 * `/sale` is the S -> W direction and carries both money actions (record_sale, refund_sale);
 * everything else (ping, create_coupon) travels W -> S on `/in`.
 *
 * @param string $action Bridge action.
 * @return string
 */
function wi_bridge_endpoint_for_action( $action ) {
	return in_array( (string) $action, array( 'record_sale', 'refund_sale' ), true )
		? wi_bridge_endpoint( 'sale' )
		: wi_bridge_endpoint( 'in' );
}

/**
 * Timeout in seconds for a SYNCHRONOUS call (contract 3b: the admin waits for the answer).
 *
 * @return int
 */
function wi_bridge_sync_timeout() {
	return max( 2, (int) apply_filters( 'wi_bridge_sync_timeout', 8 ) );
}

/**
 * Timeout in seconds for one queued delivery (never on a customer's request path).
 *
 * @return int
 */
function wi_bridge_queue_timeout() {
	return max( 5, (int) apply_filters( 'wi_bridge_queue_timeout', 15 ) );
}

/**
 * Canonical, bounded order id, used on BOTH sides for the idempotency key.
 *
 * The key ends up in an option name (191-char limit) and in the sale row. A plain right-side
 * truncation would silently map two long, distinct order ids onto the same key — the second
 * sale would look like a duplicate and never be counted (= a lost purchase, the same failure
 * class as the queue lost update). Anything longer than 40 chars is therefore folded through
 * md5 (still deterministic, so a retry keeps hitting the same key) instead of cut.
 *
 * @param string $order_id Raw order id.
 * @return string
 */
function wi_bridge_sanitize_order_id( $order_id ) {
	$order_id = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $order_id );
	if ( '' === $order_id ) {
		return '';
	}
	if ( strlen( $order_id ) > 40 ) {
		return 'h' . substr( md5( $order_id ), 0, 32 );
	}
	return $order_id;
}

/* -----------------------------------------------------------------------------------------
 * Token: base64url(json{c,l,x}).hex(hmac_sha256(payload_b64, secret))[0:32]
 * -------------------------------------------------------------------------------------- */

/**
 * Unix time a freshly built token is valid until: campaign end + 72 h.
 *
 * A live fixed-date campaign has a real planned end (same source as the room auto-close);
 * evergreen campaigns have none, so they get a generous fixed window. In every case the
 * token stays valid for at least 72 h from now, so one just written into a CTA page works.
 *
 * @param int $campaign_id Campaign id.
 * @return int
 */
function wi_bridge_token_expiry( $campaign_id ) {
	static $cache = array();
	$campaign_id  = absint( $campaign_id );
	if ( isset( $cache[ $campaign_id ] ) ) {
		return $cache[ $campaign_id ];
	}
	$end = 0;
	if ( $campaign_id > 0 && function_exists( 'wi_auto_close_live_end_unix' ) ) {
		$webinar = get_option( 'webinarignition_campaign_' . $campaign_id );
		if ( is_object( $webinar ) ) {
			$end = (int) wi_auto_close_live_end_unix( $webinar );
		}
	}
	if ( $end > 0 ) {
		$cache[ $campaign_id ] = max( $end, time() ) + ( 72 * HOUR_IN_SECONDS );
	} else {
		$cache[ $campaign_id ] = time() + ( 30 * DAY_IN_SECONDS );
	}
	return $cache[ $campaign_id ];
}

/**
 * URL-safe base64 (RFC 4648 §5, no padding).
 *
 * @param string $raw Raw bytes.
 * @return string
 */
function wi_bridge_b64url_encode( $raw ) {
	return rtrim( strtr( base64_encode( (string) $raw ), '+/', '-_' ), '=' );
}

/**
 * Reverse of wi_bridge_b64url_encode(). '' on invalid input.
 *
 * @param string $b64 Base64url string.
 * @return string
 */
function wi_bridge_b64url_decode( $b64 ) {
	$b64 = (string) $b64;
	if ( '' === $b64 ) {
		return '';
	}
	$padded = strtr( $b64, '-_', '+/' );
	$pad    = strlen( $padded ) % 4;
	if ( 0 !== $pad ) {
		$padded .= str_repeat( '=', 4 - $pad );
	}
	$decoded = base64_decode( $padded, true );
	return is_string( $decoded ) ? $decoded : '';
}

/**
 * Build the CTA token for one campaign + lead. '' when the bridge is not connected, the
 * campaign is unknown or the lead hash is empty — the caller writes the empty string, never
 * a raw token.
 *
 * @param int    $campaign_id Campaign id.
 * @param string $lead_hash   Lead hash_ID.
 * @param int|null $exp       Optional explicit expiry (unix). Default: campaign end + 72 h.
 * @return string
 */
function wi_bridge_token_build( $campaign_id, $lead_hash, $exp = null ) {
	$campaign_id = absint( $campaign_id );
	$lead_hash   = preg_replace( '/[^A-Za-z0-9]/', '', (string) $lead_hash );
	$secret      = wi_bridge_secret();
	if ( $campaign_id < 1 || '' === $lead_hash || '' === $secret ) {
		return '';
	}
	if ( null === $exp ) {
		$exp = wi_bridge_token_expiry( $campaign_id );
	}
	// `o` = the origin of THIS (webinar) side. The shop reads it out of the token and sends the
	// sale back THERE — that is how "one shop, several webinar pages" carries the money to the
	// room that really sold it. Without an https origin of our own the claim is left out entirely,
	// so the token keeps the byte-identical shape an older shop already verifies.
	//
	// `b` = the PATH BASE of that same address ('/subdir'), and it is what makes two rooms on ONE
	// host tell their sales apart: both would claim the same `o`, and only the path says which of
	// them the order came from. Written only when there IS one — a root install adds no field and
	// keeps the token byte-identical to the one an older shop already knows.
	$claims = array(
		'c' => $campaign_id,
		'l' => $lead_hash,
		'x' => (int) $exp,
	);
	$own = wi_bridge_own_origin();
	if ( '' !== $own ) {
		$claims['o'] = $own;
		$own_base    = wi_bridge_own_base();
		if ( '' !== $own_base ) {
			$claims['b'] = $own_base;
		}
	}
	$payload = wp_json_encode( $claims );
	if ( false === $payload ) {
		return '';
	}
	$b64 = wi_bridge_b64url_encode( $payload );
	return $b64 . '.' . substr( hash_hmac( 'sha256', $b64, $secret ), 0, 32 );
}

/**
 * Verify a token. Returns the claims on success, null on anything else (bad shape, bad
 * signature, expired). Uses hash_equals, so a wrong signature costs the same as a right one.
 *
 * @param string $raw Token from ?wi_at=.
 * @return array{c:int,l:string,x:int,o?:string,b?:string}|null
 */
function wi_bridge_token_verify( $raw ) {
	$raw = trim( (string) $raw );
	if ( '' === $raw || false === strpos( $raw, '.' ) ) {
		return null;
	}
	$parts = explode( '.', $raw );
	if ( 2 !== count( $parts ) ) {
		return null;
	}
	$b64  = $parts[0];
	$sig  = strtolower( $parts[1] );
	$key  = wi_bridge_secret();
	if ( '' === $key || strlen( $sig ) !== 32 ) {
		return null;
	}
	$calc = substr( hash_hmac( 'sha256', $b64, $key ), 0, 32 );
	if ( ! hash_equals( $calc, $sig ) ) {
		return null;
	}
	$json = wi_bridge_b64url_decode( $b64 );
	if ( '' === $json ) {
		return null;
	}
	$data = json_decode( $json, true );
	if ( ! is_array( $data ) || empty( $data['c'] ) || empty( $data['x'] ) ) {
		return null;
	}
	$exp = (int) $data['x'];
	if ( $exp < time() ) {
		return null;
	}
	$out = array(
		'c' => (int) $data['c'],
		'l' => isset( $data['l'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) $data['l'] ) : '',
		'x' => $exp,
	);
	// `o`: the origin the token was written for. Only a VALID origin is handed out (https, host,
	// no query); a claim the token does not carry at all, or one that is not an origin, falls back
	// to the configured live address — exactly what an older shop assumed. Old tokens and old
	// pairings therefore keep working (Grundregel 6).
	$origin = isset( $data['o'] ) ? wi_bridge_normalize_origin( (string) $data['o'] ) : '';
	if ( '' === $origin ) {
		$origin = wi_bridge_origin_live();
	}
	if ( '' !== $origin ) {
		$out['o'] = $origin;
	}
	// `b`: the path base of that address, when the token carries one. Not invented here: a token
	// without it keeps the rule the shop applies to a token without it (the entry of the list that
	// the origin is configured with). Only a value that is really usable as a path base survives
	// (wi_bridge_normalize_path_base()); junk is dropped, and with it the claim.
	$base = isset( $data['b'] ) ? wi_bridge_normalize_path_base( (string) $data['b'] ) : null;
	if ( is_string( $base ) && '' !== $base ) {
		$out['b'] = $base;
	}
	return $out;
}

/* -----------------------------------------------------------------------------------------
 * Signing + HTTP
 * -------------------------------------------------------------------------------------- */

/**
 * The signature header value for a raw body.
 *
 * @param string $body Raw JSON body.
 * @return string 'sha256=<hex>' or '' without a secret.
 */
function wi_bridge_signature( $body ) {
	$key = wi_bridge_secret();
	if ( '' === $key ) {
		return '';
	}
	return 'sha256=' . hash_hmac( 'sha256', (string) $body, $key );
}

/**
 * Verify the X-WI-Signature header against the raw body.
 *
 * @param string $body   Raw JSON body.
 * @param string $header Header value (with or without the 'sha256=' prefix).
 * @return bool
 */
function wi_bridge_verify_signature( $body, $header ) {
	$key = wi_bridge_secret();
	if ( '' === $key ) {
		return false;
	}
	$header = strtolower( trim( (string) $header ) );
	if ( '' === $header ) {
		return false;
	}
	if ( 0 === strpos( $header, 'sha256=' ) ) {
		$header = substr( $header, 7 );
	}
	if ( 64 !== strlen( $header ) || ! ctype_xdigit( $header ) ) {
		return false;
	}
	return hash_equals( hash_hmac( 'sha256', (string) $body, $key ), $header );
}

/**
 * Whether a body time stamp is inside the acceptance window.
 *
 * @param mixed $ts Unix seconds from the body.
 * @return bool
 */
function wi_bridge_ts_is_fresh( $ts ) {
	$ts = (int) $ts;
	if ( $ts < 1 ) {
		return false;
	}
	return abs( time() - $ts ) <= wi_bridge_max_skew();
}

/**
 * Prepare the signed body for one action. The time stamp is always freshly set here, so a
 * retry never replays a stale one.
 *
 * @param string $action Bridge action.
 * @param array  $payload Action payload.
 * @param string $target Optional webinar origin a SALE should travel to (the token's `o`, kept on
 *                       the order). Only an origin this shop accepted may receive the sale; the
 *                       URL for it keeps the configured sub-folder (wi_bridge_sale_target_resolve()).
 * @param string $target_base Optional path base the sender named for that origin (the token's `b`;
 *                       '' = none). It picks WHICH address of that origin the sale goes to when the
 *                       shop has more than one configured.
 * @return array{body:string,url:string}|null Null without a secret OR when the target side has no
 *                                            configured origin (no URL to send to).
 */
function wi_bridge_prepare_request( $action, $payload, $target = '', $target_base = '' ) {
	$key = wi_bridge_secret();
	if ( '' === $key ) {
		return null;
	}
	$body = is_array( $payload ) ? $payload : array();
	$body = array_merge( $body, array( 'action' => (string) $action, 'ts' => time() ) );

	// Where this call goes. A SALE may name its own webinar origin (the token's `o`, kept on the
	// order): that is the point of "one shop, several webinar pages" — the money travels home to
	// the room that sold, not to whatever single address is configured. Only an origin the shop
	// accepted (wi_bridge_sale_target_resolve()) counts as a target; anything else — and an origin
	// whose address is not settled by the named base — falls back to the configured pair, i.e.
	// exactly today's behaviour.
	//
	// The URL is built from the accepted site's CONFIGURED address, never from the bare origin
	// (Pruefer FUND 1): a room in a sub-folder has its REST route under that sub-folder, and a
	// path-less URL there is a 404 that costs five retries and the purchase.
	//
	// $to_base is the path base of the URL that was chosen; it travels into `to` below so the
	// receiver can tell two rooms on one host apart. The fallback (configured pair) carries the
	// route, so its base is read from the configured address itself.
	$url     = '';
	$to_base = '';
	if ( '' !== (string) $target && in_array( (string) $action, array( 'record_sale', 'refund_sale' ), true ) ) {
		$resolved = wi_bridge_sale_target_resolve(
			$target,
			$target_base,
			isset( $payload['order_id'] ) ? (string) $payload['order_id'] : ''
		);
		$url      = (string) $resolved['url'];
		$to_base  = (string) $resolved['base'];
	}
	if ( '' === $url ) {
		$url = wi_bridge_endpoint_for_action( $action );
		if ( '' === $url ) {
			// The counterpart is not configured (fail-closed): null makes wi_bridge_post_signed() and
			// wi_bridge_send() answer 'not_connected' instead of posting a host-less relative URL.
			return null;
		}
		$to_base = wi_bridge_endpoint_path_base(
			in_array( (string) $action, array( 'record_sale', 'refund_sale' ), true ) ? 'sale' : 'in'
		);
	}

	// `to` names the RECIPIENT of this signed body, so the receiver can refuse a message that was
	// addressed to somebody else (wi_bridge_rest_sale). It has to be set here — before signing —
	// because the receiver verifies the signature over exactly these bytes. The value is the
	// ADDRESS of the URL (origin, plus the path base when there is one — a sub-folder install is a
	// different chamber, and two of them may share one host). A path-less pair keeps the exact
	// `to` byte it had before this change.
	$to = wi_bridge_normalize_origin( $url );
	if ( '' !== $to ) {
		$body['to'] = $to . $to_base;
	}

	$json = wp_json_encode( $body );
	if ( false === $json ) {
		return null;
	}
	return array(
		'body' => $json,
		'url'  => $url,
	);
}

/**
 * Send one bridge action. Shape is fixed by contract 3b:
 * array{ok:bool, handled:bool, result:mixed, error:string}.
 *
 * - `record_sale` / `refund_sale` are QUEUED and return immediately (`result` = 'queued'):
 *   they run inside a customer's purchase or a shop admin action and must never wait on
 *   another server (see inc/wi-bridge-shop.php).
 * - `create_coupon` / `ping` run SYNCHRONOUSLY with a short timeout and hand the shop's answer
 *   back: "sent" is not "created" — the caller must read `handled`/`ok` and show it.
 *
 * #Fix14-shop-version (Tobias 2026-10-14): the shop's `ping` answer has carried `shop_version`
 * and `shop_origin` for a while (see wi_bridge_rest_in()) — but this function dropped them, so
 * the console could never print them and the host read the useless "Connected". They are passed
 * through here now, as two ADDITIONAL fields. Nothing about the existing four keys changes: a
 * caller that only ever read `handled`/`result` sees byte-identical values, and an older shop
 * that answers without those fields leaves both '' (the console says so in one sentence instead
 * of showing an empty line).
 *
 * @param string $action  Bridge action.
 * @param array  $payload Payload. Defaults to an empty array: `ping` carries no payload, and
 *                        its one caller (wi_bridge_shop_box_read(), #Fix14) says so by leaving
 *                        it out. Without the default that call is a fatal ArgumentCountError.
 * @return array{ok:bool,handled:bool,result:mixed,error:string,shop_version:string,shop_origin:string}
 */
function wi_bridge_send( $action, $payload = array() ) {
	$out    = array(
		'ok'      => false,
		'handled' => false,
		'result'  => null,
		'error'   => '',
		// #Fix14: filled from the ping answer only ('' everywhere else) — see the docblock above.
		'shop_version' => '',
		'shop_origin'  => '',
	);
	$action = (string) $action;
	$payload = is_array( $payload ) ? $payload : array();

	if ( ! wi_bridge_is_connected() ) {
		$out['error'] = 'not_connected';
		return $out;
	}

	if ( in_array( $action, array( 'record_sale', 'refund_sale' ), true ) ) {
		if ( ! function_exists( 'wi_bridge_outbound_enqueue' ) ) {
			$out['error'] = 'no_queue';
			return $out;
		}
		$refund_key = ( 'refund_sale' === $action && ! empty( $payload['refund_id'] ) )
			? wi_bridge_sanitize_order_id( $payload['refund_id'] )
			: '';
		$key        = ( 'refund_sale' === $action ? 'refund_' : 'order_' )
			. ( isset( $payload['order_id'] ) ? wi_bridge_sanitize_order_id( $payload['order_id'] ) : '' )
			. ( '' !== $refund_key ? '_' . $refund_key : '' );
		$target     = isset( $payload['origin'] ) ? (string) $payload['origin'] : '';
		$queued     = wi_bridge_outbound_enqueue( $action, $payload, $key, $target );
		$out['ok']     = (bool) $queued;
		$out['result'] = $queued ? 'queued' : null;
		if ( ! $queued ) {
			$out['error'] = 'enqueue_failed';
		}
		return $out;
	}

	$res = wi_bridge_post_signed( $action, $payload, wi_bridge_sync_timeout() );

	$out['ok'] = ! empty( $res['ok'] );
	if ( is_array( $res['response'] ) ) {
		$out['handled'] = ! empty( $res['response']['handled'] );
		$out['result']  = array_key_exists( 'result', $res['response'] ) ? $res['response']['result'] : null;
		// #Fix14: the two version fields the ping answer carries (see the docblock). Scalar only —
		// a broken/foreign answer must never put anything but a plain string into the console.
		$out['shop_version'] = ( isset( $res['response']['shop_version'] ) && is_scalar( $res['response']['shop_version'] ) )
			? trim( (string) $res['response']['shop_version'] )
			: '';
		$out['shop_origin']  = ( isset( $res['response']['shop_origin'] ) && is_scalar( $res['response']['shop_origin'] ) )
			? trim( (string) $res['response']['shop_origin'] )
			: '';
		if ( ! $out['ok'] && '' === (string) $res['error'] && ! empty( $res['response']['error'] ) ) {
			$out['error'] = (string) $res['response']['error'];
		}
	}
	$out['error'] = '' !== (string) $res['error'] ? (string) $res['error'] : $out['error'];
	if ( ! $out['ok'] && '' === $out['error'] ) {
		$out['error'] = 'http_' . (int) $res['code'];
	}
	return $out;
}

/**
 * Blocking signed call; returns the receiver's answer so a caller can retry (or, for a
 * synchronous call, report it).
 *
 * @param string   $action  Bridge action.
 * @param array    $payload Payload.
 * @param int|null $timeout Seconds; null = queue timeout.
 * @param string   $target  Optional webinar origin a SALE travels to (see wi_bridge_prepare_request()).
 * @param string   $target_base Optional path base of that origin (the token's `b`; '' = none).
 * @return array{ok:bool,code:int,response:array|null,error:string}
 */
function wi_bridge_post_signed( $action, $payload, $timeout = null, $target = '', $target_base = '' ) {
	$out      = array(
		'ok'       => false,
		'code'     => 0,
		'response' => null,
		'error'    => '',
	);
	$timeout  = ( null === $timeout ) ? wi_bridge_queue_timeout() : max( 2, (int) $timeout );
	$prepared = wi_bridge_prepare_request( $action, $payload, $target, $target_base );
	if ( null === $prepared ) {
		$out['error'] = 'not_connected';
		return $out;
	}
	$response = wp_remote_post(
		$prepared['url'],
		array(
			'timeout'  => $timeout,
			'blocking' => true,
			'headers'  => array(
				'Content-Type'   => 'application/json',
				'X-WI-Signature' => wi_bridge_signature( $prepared['body'] ),
			),
			'body'     => $prepared['body'],
		)
	);
	if ( is_wp_error( $response ) ) {
		$out['error'] = (string) $response->get_error_message();
		return $out;
	}
	$out['code'] = (int) wp_remote_retrieve_response_code( $response );
	$decoded     = json_decode( (string) wp_remote_retrieve_body( $response ), true );
	if ( is_array( $decoded ) ) {
		$out['response'] = $decoded;
	}
	$out['ok'] = ( $out['code'] >= 200 && $out['code'] < 300 )
		&& ( ! is_array( $decoded ) || ! isset( $decoded['ok'] ) || ! empty( $decoded['ok'] ) );
	return $out;
}

/* -----------------------------------------------------------------------------------------
 * Endpoints (namespace wi-bridge/v1)
 * -------------------------------------------------------------------------------------- */

/**
 * Uniform JSON answer. Always HTTP 200 by contract, so the other side never loops on 4xx/5xx;
 * the body carries ok + an error code instead.
 *
 * @param array $data Payload.
 * @return WP_REST_Response
 */
function wi_bridge_json_response( $data ) {
	if ( ! is_array( $data ) ) {
		$data = array();
	}
	if ( ! isset( $data['ok'] ) ) {
		$data['ok'] = false;
	}
	if ( ! class_exists( 'WP_REST_Response' ) ) {
		return $data;
	}
	return new WP_REST_Response( $data, 200 );
}

/**
 * Shared gate for both endpoints: signature over the raw body + fresh time stamp.
 *
 * @param WP_REST_Request $request Request.
 * @param string          $action  Expected action.
 * @return array{ok:bool,error:string,data:array}
 */
function wi_bridge_accept( $request, $action ) {
	$body = method_exists( $request, 'get_body' ) ? (string) $request->get_body() : '';
	$sig  = method_exists( $request, 'get_header' ) ? (string) $request->get_header( 'x-wi-signature' ) : '';
	if ( ! wi_bridge_is_connected() ) {
		return array( 'ok' => false, 'error' => 'not_connected', 'data' => array() );
	}
	if ( ! wi_bridge_verify_signature( $body, $sig ) ) {
		return array( 'ok' => false, 'error' => 'bad_signature', 'data' => array() );
	}
	$data = json_decode( $body, true );
	if ( ! is_array( $data ) ) {
		return array( 'ok' => false, 'error' => 'bad_body', 'data' => array() );
	}
	if ( ! wi_bridge_ts_is_fresh( isset( $data['ts'] ) ? $data['ts'] : 0 ) ) {
		return array( 'ok' => false, 'error' => 'stale_ts', 'data' => $data );
	}
	$got = isset( $data['action'] ) ? sanitize_key( (string) $data['action'] ) : '';
	if ( '' !== $action && $got !== $action ) {
		return array( 'ok' => false, 'error' => 'wrong_action', 'data' => $data );
	}
	return array( 'ok' => true, 'error' => '', 'data' => $data );
}

/**
 * S receives W: ping / create_coupon. The coupon itself belongs to Strang B
 * (inc/wi-woo-cta-coupon.php) — this handler only verifies and dispatches.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function wi_bridge_rest_in( $request ) {
	// Empty expected action: this endpoint hosts several actions, the body names the one.
	$accepted = wi_bridge_accept( $request, '' );
	if ( empty( $accepted['ok'] ) ) {
		return wi_bridge_json_response( array( 'ok' => false, 'error' => $accepted['error'] ) );
	}
	$data   = $accepted['data'];
	$action = isset( $data['action'] ) ? sanitize_key( (string) $data['action'] ) : '';
	if ( '' === $action ) {
		return wi_bridge_json_response( array( 'ok' => false, 'error' => 'missing_action' ) );
	}
	if ( 'ping' === $action ) {
		return wi_bridge_json_response(
			array(
				'ok'           => true,
				'action'       => $action,
				'handled'      => true,
				'pong'         => time(),
				// The shop names the version it RUNS and its own origin, so the webinar side can
				// print "your version · shop version · matches / does not match" instead of the
				// false "Connected" that only ever meant "a secret is set".
				'shop_version' => wi_bridge_site_version(),
				'shop_origin'  => wi_bridge_own_origin(),
			)
		);
	}

	/**
	 * Any other action arriving at S. Strang B hooks 'wi_bridge_receive_create_coupon'.
	 *
	 * The action runs through apply_filters() on the same tag, so a receiver that RETURNS a
	 * result (registered with add_filter OR add_action — both live in the same hook table)
	 * fills $result. Without a registered receiver, or without a result, `handled` stays false
	 * (Pruefer FUND 4): the answer must not claim work that nobody did.
	 */
	$has_receiver = function_exists( 'has_action' ) ? has_action( 'wi_bridge_receive_' . $action ) : false;
	$result       = null;

	do_action( 'wi_bridge_before_receive', $action, $data );
	if ( false !== $has_receiver ) {
		$result = apply_filters( 'wi_bridge_receive_' . $action, null, $data, $request );
	}
	do_action( 'wi_bridge_receive', $action, $data, $result );

	$handled = ( false !== $has_receiver ) && null !== $result;

	return wi_bridge_json_response(
		array(
			'ok'      => true,
			'action'  => $action,
			'handled' => $handled,
			'result'  => is_array( $result ) ? $result : ( null === $result ? null : array( 'value' => $result ) ),
		)
	);
}

/**
 * W receives S. One endpoint, two money actions: `record_sale` and `refund_sale`.
 *
 * Before either action runs, the `to` claim of the signed body is held against
 * wi_bridge_own_addresses() — a message addressed to a site that is NOT this one is refused with
 * `wrong_recipient` and never counted here. A `to` that is missing or unusable is accepted and
 * counted exactly as before (an older sender must not lose its sale), but logged and counted as a
 * routing warning so it cannot pass unnoticed (Pruefer FUND 4).
 *
 * The fields this endpoint cannot record (no campaign, no order id) are checked BEFORE any counter
 * moves (Pruefer FUND 4, 14.10.2026): a body that is refused with `missing_fields` was never a
 * sale, and it must not raise a "sale arrived without a target address" line either. The two
 * handlers keep their own check as well — nothing about their answer changes.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function wi_bridge_rest_sale( $request ) {
	// Empty expected action: this endpoint hosts both S -> W actions, the body names the one.
	$accepted = wi_bridge_accept( $request, '' );
	if ( empty( $accepted['ok'] ) ) {
		return wi_bridge_json_response( array( 'ok' => false, 'error' => $accepted['error'] ) );
	}
	$data   = $accepted['data'];
	$action = isset( $data['action'] ) ? sanitize_key( (string) $data['action'] ) : '';

	// Both money actions record against a campaign and an order — the same two fields the handlers
	// read (wi_bridge_rest_record_sale() / wi_bridge_rest_refund_sale()). Anything else this
	// endpoint can answer is 'unsupported_action', answered before the fields, exactly as before.
	if ( ! in_array( $action, array( 'record_sale', 'refund_sale' ), true ) ) {
		return wi_bridge_json_response( array( 'ok' => false, 'error' => 'unsupported_action' ) );
	}
	if ( ( isset( $data['campaign_id'] ) ? absint( $data['campaign_id'] ) : 0 ) < 1
		|| '' === ( isset( $data['order_id'] ) ? wi_bridge_sanitize_order_id( $data['order_id'] ) : '' ) ) {
		return wi_bridge_json_response( array( 'ok' => false, 'error' => 'missing_fields' ) );
	}

	// Every signed body names its RECIPIENT (`to`, set by wi_bridge_prepare_request() before
	// signing). A message addressed to another site must never be counted in this dashboard: a
	// shop that keeps an old configured pair next to a newer one could otherwise report a sale to
	// the wrong room.
	//
	// The accepted set is wi_bridge_own_addresses(): this site's own address (origin + path base),
	// site_url()'s address, their `www.` aliases and the name THIS request was delivered as (the
	// `Host` header, as a bare origin). `X-Forwarded-Host` is deliberately not a source any more
	// (P2 dieser Runde): it is a header the caller sends, so a body could name its own recipient.
	// The comparison itself is wi_bridge_to_is_own() — a HOST comparison, because a proxy may drop
	// the port a shop addressed (Pruefer FUND 2, 14.10.2026): comparing against home_url() alone
	// refused every `www.` alias, every named port and every staging name that really reaches THIS
	// installation, and the sale then died after five retries. A FOREIGN host — the room the sale
	// does not belong to — is still refused.
	//
	// A MISSING or unusable `to` is deliberately NOT refused (Pruefer FUND 4): an older sender
	// without the field keeps counting exactly as before, but it is never silent any more — it is
	// logged and counted (wi_bridge_route_warning_bump), so the one case that used to pass without
	// a trace now leaves one.
	$raw_to = isset( $data['to'] ) && is_scalar( $data['to'] ) ? trim( (string) $data['to'] ) : '';
	$to     = ( '' === $raw_to ) ? '' : wi_bridge_normalize_origin( $raw_to );

	if ( '' === $to ) {
		wi_bridge_log_error(
			'sale without a valid target',
			array(
				'action' => $action,
				'to'     => $raw_to,
				'reason' => ( '' === $raw_to ) ? 'missing' : 'unusable',
			)
		);
		if ( function_exists( 'wi_bridge_route_warning_bump' ) ) {
			wi_bridge_route_warning_bump(
				'no_target',
				$raw_to,
				isset( $data['order_id'] ) ? (string) $data['order_id'] : ''
			);
		}
	} else {
		// wi_bridge_to_is_own() gets the RAW claim: it needs the path to tell two rooms on one host
		// apart, and wi_bridge_normalize_origin() (used above only to answer "is there a usable
		// target at all?") drops exactly that path.
		$mine = wi_bridge_own_origins( $request );
		if ( ! empty( $mine ) && ! wi_bridge_to_is_own( $raw_to, $request ) ) {
			wi_bridge_log_error(
				'sale addressed to another site refused',
				array(
					'to'       => $raw_to,
					'accepted' => implode( ', ', $mine ),
				)
			);
			return wi_bridge_json_response( array( 'ok' => false, 'error' => 'wrong_recipient' ) );
		}
	}

	if ( 'record_sale' === $action ) {
		return wi_bridge_rest_record_sale( $data );
	}
	// The only other action that reaches this point (see the early check above).
	return wi_bridge_rest_refund_sale( $data );
}

/**
 * record_sale: stores the amount (idempotent per order_id), resolves the lead from the token's
 * lead hash and marks it purchased. A duplicate delivery never counts twice.
 *
 * Contract 5: only PAID sales count. `total <= 0` (a 100 % coupon, for example) is not a
 * purchase — it is only logged: no row, no sum, and the lead is NOT marked as bought, so the
 * money line and the funnel's "bought" step can never contradict each other.
 *
 * @param array $data Verified payload.
 * @return WP_REST_Response
 */
function wi_bridge_rest_record_sale( $data ) {
	$campaign_id = isset( $data['campaign_id'] ) ? absint( $data['campaign_id'] ) : 0;
	$order_id    = isset( $data['order_id'] ) ? wi_bridge_sanitize_order_id( $data['order_id'] ) : '';
	$lead_hash   = isset( $data['lead_hash'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) $data['lead_hash'] ) : '';
	$total       = isset( $data['total'] ) ? (float) $data['total'] : 0.0;
	$currency    = isset( $data['currency'] ) ? strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', (string) $data['currency'] ), 0, 8 ) ) : '';
	// Tobias 2026-10-02: `paid` decides between the paid worth and the open bracket; `paid_only`
	// is a status change for an order already stored, carrying no amount of its own.
	$paid        = ! isset( $data['paid'] ) || ! empty( $data['paid'] );
	$paid_only   = ! empty( $data['paid_only'] );
	$coupons     = array();
	if ( isset( $data['coupon_codes'] ) && is_array( $data['coupon_codes'] ) ) {
		foreach ( $data['coupon_codes'] as $code ) {
			if ( is_scalar( $code ) ) {
				$code = sanitize_text_field( (string) $code );
				if ( '' !== $code ) {
					$coupons[] = $code;
				}
			}
		}
	}

	if ( $campaign_id < 1 || '' === $order_id ) {
		return wi_bridge_json_response( array( 'ok' => false, 'error' => 'missing_fields' ) );
	}

	// paid_only: the order was already stored as open; flip it to paid and stop. No amount, no
	// second purchase row (contract 5 stays intact).
	if ( $paid_only ) {
		$flipped     = function_exists( 'wi_bridge_sales_mark_paid' ) ? (bool) wi_bridge_sales_mark_paid( $campaign_id, $order_id ) : false;
		$lead_marked = false;
		if ( '' !== $lead_hash && function_exists( 'wi_funnel_purchase_resolve_lead' ) && function_exists( 'wi_funnel_purchase_mark_lead' ) ) {
			$match = wi_funnel_purchase_resolve_lead( $lead_hash, $campaign_id );
			if ( is_array( $match ) && ! empty( $match['lead_id'] ) ) {
				$lead_marked = (bool) wi_funnel_purchase_mark_lead( (int) $match['lead_id'], (int) $match['webinar_id'] );
			}
		}
		return wi_bridge_json_response(
			array(
				'ok'          => true,
				'paid_only'   => true,
				'flipped'     => $flipped,
				'lead_marked' => $lead_marked,
				'campaign_id' => $campaign_id,
				'order_id'    => $order_id,
			)
		);
	}

	// Contract 5: nothing was paid -> not a purchase. Logged, never counted, lead untouched.
	// Answered ok:true so the sender drops it instead of retrying a deliberate no-op.
	if ( $total <= 0 ) {
		wi_bridge_log_error(
			'unpaid order not counted (total <= 0)',
			array(
				'campaign_id' => $campaign_id,
				'order_id'    => $order_id,
				'total'       => $total,
				'currency'    => $currency,
			)
		);
		return wi_bridge_json_response(
			array(
				'ok'          => true,
				'counted'     => false,
				'reason'      => 'zero_total',
				'lead_marked' => false,
				'campaign_id' => $campaign_id,
				'order_id'    => $order_id,
			)
		);
	}

	// Without the storage the sale would be dropped silently — report a failure instead so the
	// sender keeps it in its queue and retries (the receiver never loses a purchase quietly).
	if ( ! function_exists( 'wi_bridge_sales_record' ) ) {
		return wi_bridge_json_response( array( 'ok' => false, 'error' => 'storage_missing' ) );
	}

	// Light storage first: it is the idempotency gate (one order counted once). It never throws.
	$counted = (bool) wi_bridge_sales_record( $campaign_id, $order_id, $total, $currency, $lead_hash, $coupons, $paid, isset( $data['items'] ) ? $data['items'] : array() );

	// Lead bookkeeping runs on EVERY accepted sale — not only when the storage was new
	// (Pruefer FUND 3). The helper is idempotent itself (inc/wi-funnel-purchase.php: trk2
	// flips once, webinarignition_lead_purchased fires once), so a repeat delivery cannot
	// double-count; but a first delivery that stored the money and then failed to resolve the
	// lead would otherwise leave trk2 open and wi_funnel_bump('purchased') missing forever,
	// while the money line already counted the order.
	$lead_marked = false;
	if ( '' !== $lead_hash
		&& function_exists( 'wi_funnel_purchase_resolve_lead' )
		&& function_exists( 'wi_funnel_purchase_mark_lead' ) ) {
		$match = wi_funnel_purchase_resolve_lead( $lead_hash, $campaign_id );
		if ( is_array( $match ) && ! empty( $match['lead_id'] ) ) {
			$lead_marked = (bool) wi_funnel_purchase_mark_lead( (int) $match['lead_id'], (int) $match['webinar_id'] );
		}
	}

	return wi_bridge_json_response(
		array(
			'ok'          => true,
			'counted'     => $counted,
			'lead_marked' => $lead_marked,
			'campaign_id' => $campaign_id,
			'order_id'    => $order_id,
		)
	);
}

/**
 * refund_sale: reduces one order's amount. Idempotent per REFUND (not per order), so a second
 * partial refund adds up while a repeat of the first stays a no-op.
 *
 * Payload per contract: `{campaign_id, lead_hash, order_id, refunded_total, currency, ts}`.
 * Additive key this receiver needs for that idempotency: `refund_id` (the sender's refund id).
 * Without it the key falls back to a hash of order+amount+created — a repeat still collapses,
 * but two identical partial refunds would too, so the shop always sends `refund_id`.
 *
 * The lead's `trk2` is deliberately untouched: un-buying a lead that really did pay is a
 * product decision the contract does not make (only the money line moves).
 *
 * @param array $data Verified payload.
 * @return WP_REST_Response
 */
function wi_bridge_rest_refund_sale( $data ) {
	$campaign_id = isset( $data['campaign_id'] ) ? absint( $data['campaign_id'] ) : 0;
	$order_id    = isset( $data['order_id'] ) ? wi_bridge_sanitize_order_id( $data['order_id'] ) : '';
	$lead_hash   = isset( $data['lead_hash'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) $data['lead_hash'] ) : '';
	$amount      = isset( $data['refunded_total'] ) ? (float) $data['refunded_total'] : 0.0;
	$currency    = isset( $data['currency'] ) ? strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', (string) $data['currency'] ), 0, 8 ) ) : '';
	$refund_id   = isset( $data['refund_id'] ) ? wi_bridge_sanitize_order_id( $data['refund_id'] ) : '';

	if ( $campaign_id < 1 || '' === $order_id ) {
		return wi_bridge_json_response( array( 'ok' => false, 'error' => 'missing_fields' ) );
	}
	if ( $amount <= 0 ) {
		return wi_bridge_json_response(
			array(
				'ok'          => true,
				'refunded'    => false,
				'reason'      => 'zero_refund',
				'campaign_id' => $campaign_id,
				'order_id'    => $order_id,
			)
		);
	}
	if ( ! function_exists( 'wi_bridge_refunds_record' ) ) {
		return wi_bridge_json_response( array( 'ok' => false, 'error' => 'storage_missing' ) );
	}

	$refund_key = '' !== $refund_id
		? $refund_id
		: 'auto_' . substr( md5( $order_id . '|' . $amount . '|' . ( isset( $data['refund_created'] ) ? (int) $data['refund_created'] : 0 ) ), 0, 20 );

	$stored = (bool) wi_bridge_refunds_record( $campaign_id, $order_id, $refund_key, $amount, $currency, $lead_hash );

	if ( ! $stored ) {
		// A repeat of the same refund: nothing moves, and that is the point.
		do_action( 'wi_bridge_refund_duplicate', $campaign_id, $order_id, $refund_key );
	}

	return wi_bridge_json_response(
		array(
			'ok'          => true,
			'refunded'    => $stored,
			'campaign_id' => $campaign_id,
			'order_id'    => $order_id,
			'refund_key'  => $refund_key,
			'net'         => function_exists( 'wi_bridge_sales_order_net' ) ? wi_bridge_sales_order_net( $campaign_id, $order_id ) : null,
		)
	);
}

/**
 * Register both endpoints.
 *
 * @return void
 */
function wi_bridge_register_routes() {
	if ( ! function_exists( 'register_rest_route' ) ) {
		return;
	}
	register_rest_route(
		'wi-bridge/v1',
		'/in',
		array(
			'methods'             => 'POST',
			'callback'            => 'wi_bridge_rest_in',
			'permission_callback' => '__return_true', // Signature + time stamp are the auth.
		)
	);
	register_rest_route(
		'wi-bridge/v1',
		'/sale',
		array(
			'methods'             => 'POST',
			'callback'            => 'wi_bridge_rest_sale',
			'permission_callback' => '__return_true', // Signature + time stamp are the auth.
		)
	);
}
add_action( 'rest_api_init', 'wi_bridge_register_routes' );
