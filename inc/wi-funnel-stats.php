<?php
/**
 * P102 Funnel stats (Arch B): daily event aggregates + campaign-scoped unique dedupe.
 *
 * Stores per-day counts in {prefix}wi_funnel_daily and last-touch/unique dedupe in
 * {prefix}wi_visitor_touch. Chart primary metric is reg_unique; post-registration stages
 * are merged with authoritative lead-table counts as ground truth.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @return string Daily aggregate table name.
 */
function wi_funnel_daily_table() {
	global $wpdb;
	return $wpdb->prefix . 'wi_funnel_daily';
}

/**
 * @return string Visitor-touch dedupe table name.
 */
function wi_funnel_touch_table() {
	global $wpdb;
	return $wpdb->prefix . 'wi_visitor_touch';
}

/**
 * Ordered funnel stages for the v1 chart.
 *
 * @return array<string> Step keys in display order.
 */
function wi_funnel_steps() {
	return array(
		'reg_unique',
		'reg_unique_anon',
		'registered',
		'calendar_added',
		'mail',
		'live',
		'watch_ok',
		// #funnel-offer (2026-09-14): the offer was actually SHOWN to the participant. This step was
		// always recorded (wi-funnel-events.js posts it, staging had 180 events) but never listed,
		// so it existed in the table and nowhere in the chart — the funnel went blind between
		// "watched enough" and "clicked the offer", which is exactly the step a host must see to
		// judge whether the offer itself or only the timing is the problem. Additive only: the same
		// daily rows, now visible.
		'cta_impression',
		'cta_click',
		// Human-only twin of "cta_click": at most ONE click per participant and campaign, and
		// only after a real interaction (see inc/wi-human-clicks.php). The old row keeps
		// counting exactly as before — the two numbers stand side by side on purpose, so the
		// gap between "someone knocked" and "a person meant it" is visible instead of guessed.
		'cta_click_human',
		'offer_view',
		'replay',
		'purchased',
	);
}

/**
 * Display labels for the funnel stages — the one source for the server render (chart partial)
 * and the AJAX refresh catalog, so the two can never drift apart again.
 *
 * @return array<string,string> Step key => translated label, in display order.
 */
function wi_funnel_stage_labels() {
	return array(
		'reg_unique'      => __( 'Unique visitors', 'webinar-ignition' ),
		'reg_unique_anon' => __( 'Counted anonymously (per day)', 'webinar-ignition' ),
		'registered'      => __( 'Registered', 'webinar-ignition' ),
		'calendar_added'  => __( 'Calendar added', 'webinar-ignition' ),
		'mail'            => __( 'Confirmation email', 'webinar-ignition' ),
		'live'            => __( 'Attended live', 'webinar-ignition' ),
		'watch_ok'        => __( 'Watched enough', 'webinar-ignition' ),
		'cta_impression'  => __( 'Offer shown', 'webinar-ignition' ),
		'cta_click'       => __( 'Offer CTA click', 'webinar-ignition' ),
		'cta_click_human' => __( 'Offer CTA click (people only)', 'webinar-ignition' ),
		'offer_view'      => __( 'Offer page view', 'webinar-ignition' ),
		'replay'          => __( 'Watched replay', 'webinar-ignition' ),
		'purchased'       => __( 'Purchased', 'webinar-ignition' ),
	);
}

/**
 * Whether wi_funnel_daily carries the utm_key dimension (added #A1UTMF).
 *
 * @return bool
 */
function wi_funnel_daily_has_utm_col() {
	static $has = null;
	if ( null !== $has ) {
		return $has;
	}
	global $wpdb;
	$table = wi_funnel_daily_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$col  = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM `{$table}` LIKE %s", 'utm_key' ) );
	$has  = ! empty( $col );
	return $has;
}

/**
 * Normalize a set of raw UTM values into the single per-event utm_key string.
 *
 * Lowercased, trimmed, kept to [a-z0-9 _.-] (nothing that could confuse a LIKE filter),
 * values joined with a space. Empty input → '' (the unfiltered "all" bucket).
 *
 * @param array|string $values Raw values (array of strings, or one string).
 * @return string
 */
function wi_funnel_utm_key_normalize( $values ) {
	if ( ! is_array( $values ) ) {
		$values = array( (string) $values );
	}
	$parts = array();
	foreach ( $values as $v ) {
		if ( ! is_string( $v ) ) {
			continue;
		}
		$v = strtolower( trim( $v ) );
		$v = preg_replace( '/[^a-z0-9_.\-\s]/', '', $v );
		$v = preg_replace( '/\s+/', ' ', $v );
		if ( '' !== $v ) {
			$parts[] = $v;
		}
	}
	$key = implode( ' ', array_values( array_unique( $parts ) ) );
	return substr( $key, 0, 255 );
}

/**
 * Parse the per-campaign UTM cookie (wi_utm_<campaign>) into canonical utm_* columns.
 *
 * Modern format is keyed (utm_source=…&utm_medium=…), so the values can be mapped back onto
 * the right columns. Legacy cookies (plain space-joined values, no '=' keys) cannot be mapped
 * to columns and return an empty map (the funnel bump still consumes them as raw tokens).
 *
 * @param int $webinar_id Campaign ID.
 * @return array<string,string> Canonical utm_* column => value.
 */
function wi_funnel_utm_cookie_map( $webinar_id ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id < 1 ) {
		return array();
	}
	$cookie_key = 'wi_utm_' . $webinar_id;
	if ( empty( $_COOKIE[ $cookie_key ] ) || ! is_string( $_COOKIE[ $cookie_key ] ) ) {
		return array();
	}
	$parsed = array();
	parse_str( (string) wp_unslash( $_COOKIE[ $cookie_key ] ), $parsed );
	if ( ! is_array( $parsed ) || empty( $parsed ) ) {
		return array();
	}
	$utm_keys = array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' );
	$has_keyed = false;
	foreach ( $utm_keys as $k ) {
		if ( array_key_exists( $k, $parsed ) ) {
			$has_keyed = true;
			break;
		}
	}
	if ( ! $has_keyed ) {
		return array(); // Legacy format — no key mapping available.
	}
	$out = array();
	foreach ( $utm_keys as $k ) {
		$v = ( isset( $parsed[ $k ] ) && is_string( $parsed[ $k ] ) ) ? trim( sanitize_text_field( $parsed[ $k ] ) ) : '';
		if ( '' !== $v ) {
			$out[ $k ] = $v;
		}
	}
	return $out;
}

/**
 * Curated referrer-host → utm_source map (Pareto: the networks/mail/search a webinar
 * visitor actually arrives from, not a full domain database).
 *
 * Matching is host-boundary only: an entry applies when the host is exactly the entry or
 * ends with "." . entry. So "facebook.com" covers "m.facebook.com" but NOT
 * "facebook.com.evil.com"; there are no free prefix/suffix patterns, so "outlook.evil.com"
 * and "google.evil.com" are not sources. Order matters: webmail entries precede search so
 * mail.yahoo.com becomes "email", not "yahoo", and mail.google.com (before google.com).
 *
 * @return array<string,string> Domain => source token.
 */
function wi_source_referrer_map() {
	return array(
		// Webmail web interfaces → email.
		'mail.google.com'    => 'email',
		'gmail.com'          => 'email',
		'outlook.com'        => 'email',
		'outlook.live.com'   => 'email',
		'outlook.office.com' => 'email',
		'live.com'           => 'email',
		'mail.yahoo.com'     => 'email',
		'mail.aol.com'       => 'email',
		'web.de'             => 'email',
		'gmx.de'             => 'email',
		'gmx.net'            => 'email',
		't-online.de'        => 'email',
		// Social networks.
		'facebook.com'       => 'facebook',
		'fb.com'             => 'facebook',
		'instagram.com'      => 'instagram',
		'linkedin.com'       => 'linkedin',
		'lnkd.in'            => 'linkedin',
		'youtube.com'        => 'youtube',
		'youtu.be'           => 'youtube',
		'tiktok.com'         => 'tiktok',
		'twitter.com'        => 'twitter',
		'x.com'              => 'twitter',
		't.co'               => 'twitter',
		'pinterest.com'      => 'pinterest',
		'reddit.com'         => 'reddit',
		'wa.me'              => 'whatsapp',
		't.me'               => 'telegram',
		'threads.net'        => 'threads',
		'snapchat.com'       => 'snapchat',
		'xing.com'           => 'xing',
		// Search engines.
		'bing.com'           => 'bing',
		'duckduckgo.com'     => 'duckduckgo',
		'yahoo.com'          => 'yahoo',
		'ecosia.org'         => 'ecosia',
		// Google country domains — curated, so google.evil.com can never match.
		'google.com'         => 'google',
		'google.de'          => 'google',
		'google.at'          => 'google',
		'google.ch'          => 'google',
		'google.co.uk'       => 'google',
		'google.fr'          => 'google',
		'google.es'          => 'google',
		'google.it'          => 'google',
		'google.nl'          => 'google',
		'google.be'          => 'google',
		'google.ca'          => 'google',
		'google.com.au'      => 'google',
		'google.co.in'       => 'google',
		'google.com.br'      => 'google',
		'google.co.jp'       => 'google',
		'google.ru'          => 'google',
		'google.pl'          => 'google',
		'google.se'          => 'google',
		'google.dk'          => 'google',
		'google.no'          => 'google',
		'google.fi'          => 'google',
		'google.pt'          => 'google',
		'google.gr'          => 'google',
		'google.cz'          => 'google',
		'google.ie'          => 'google',
		'google.co.za'       => 'google',
		'google.com.mx'      => 'google',
		'google.com.tr'      => 'google',
		'google.ro'          => 'google',
		'google.hu'          => 'google',
	);
}

/**
 * Derive a single utm_source value from a referrer URL's host.
 *
 * Used when neither the URL nor the per-campaign cookie carries a utm_source: facebook.com
 * becomes "facebook", mail.google.com becomes "email". An unknown external host is returned
 * bare (without a leading "www."), sanitized and capped at the 255-char lead column. A
 * referrer from this site (or its www./non-www. variant), an empty or unparseable URL
 * returns '' — there is nothing to attribute.
 *
 * Only utm_source is derived; utm_medium is never invented.
 *
 * @param string $referrer_url Raw referrer URL (e.g. $_SERVER['HTTP_REFERER']).
 * @return string Lowercased source token, or '' when none applies.
 */
function wi_source_from_referrer( $referrer_url ) {
	$referrer_url = is_string( $referrer_url ) ? trim( $referrer_url ) : '';
	if ( '' === $referrer_url ) {
		return '';
	}
	$host = wp_parse_url( $referrer_url, PHP_URL_HOST );
	if ( ! is_string( $host ) || '' === $host ) {
		return '';
	}
	$host = strtolower( trim( $host, '.' ) );
	$host = ( 0 === strpos( $host, 'www.' ) ) ? substr( $host, 4 ) : $host;
	if ( '' === $host ) {
		return '';
	}

	// Same site (or a www./non-www. variant of it) → internal navigation, not a source.
	$site_urls = array( home_url() );
	if ( ! empty( $_SERVER['HTTP_HOST'] ) ) {
		$site_urls[] = ( is_ssl() ? 'https://' : 'http://' ) . (string) wp_unslash( $_SERVER['HTTP_HOST'] );
	}
	foreach ( $site_urls as $wi_site_url ) {
		$wi_site_host = wp_parse_url( (string) $wi_site_url, PHP_URL_HOST );
		if ( ! is_string( $wi_site_host ) || '' === $wi_site_host ) {
			continue;
		}
		$wi_site_host = strtolower( trim( $wi_site_host, '.' ) );
		$wi_site_host = ( 0 === strpos( $wi_site_host, 'www.' ) ) ? substr( $wi_site_host, 4 ) : $wi_site_host;
		if ( '' !== $wi_site_host && $host === $wi_site_host ) {
			return '';
		}
	}

	foreach ( wi_source_referrer_map() as $wi_ref_domain => $wi_ref_source ) {
		$wi_ref_domain = strtolower( (string) $wi_ref_domain );
		$wi_ref_suffix = '.' . $wi_ref_domain;
		if ( $host === $wi_ref_domain || ( strlen( $host ) > strlen( $wi_ref_suffix ) && substr( $host, -strlen( $wi_ref_suffix ) ) === $wi_ref_suffix ) ) {
			return $wi_ref_source;
		}
	}

	return substr( sanitize_text_field( $host ), 0, 255 );
}

/**
 * Whether the current request asks for Do Not Track (DNT: 1 / yes).
 *
 * Honoured for the referrer-DERIVED utm_source only. A real URL/POST UTM the visitor
 * sent with the registration stays untouched.
 *
 * @return bool
 */
function wi_funnel_dnt_requested() {
	if ( empty( $_SERVER['HTTP_DNT'] ) ) {
		return false;
	}
	$dnt = strtolower( trim( (string) wp_unslash( $_SERVER['HTTP_DNT'] ) ) );
	return ( '1' === $dnt || 'yes' === $dnt );
}

/**
 * Resolve the UTM key for the current funnel event request.
 *
 * Precedence: explicit utm_* request fields → per-campaign client cookie
 * (wi_utm_<campaign>, set by the funnel beacon from the page URL) → ''.
 * Cookie attribution is what keeps UTM on events after the registration page
 * (room joins, CTA clicks, replay…) where the URL no longer carries the parameters.
 *
 * @param int $webinar_id Campaign ID.
 * @return string
 */
function wi_funnel_request_utm_key( $webinar_id ) {
	$webinar_id = absint( $webinar_id );
	$values     = array();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
	foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ) as $k ) {
		if ( isset( $_REQUEST[ $k ] ) && is_string( $_REQUEST[ $k ] ) ) {
			$values[] = sanitize_text_field( wp_unslash( $_REQUEST[ $k ] ) );
		}
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	if ( empty( $values ) && $webinar_id > 0 ) {
		if ( function_exists( 'wi_funnel_utm_cookie_map' ) ) {
			$utm_map = wi_funnel_utm_cookie_map( $webinar_id );
			if ( ! empty( $utm_map ) ) {
				$values = array_values( $utm_map );
			}
		}
	}
	if ( empty( $values ) && $webinar_id > 0 ) {
		// Legacy cookie fallback: plain space-joined values (cannot map to columns, but fine
		// for the funnel's utm_key bucketing).
		$cookie_key = 'wi_utm_' . $webinar_id;
		if ( isset( $_COOKIE[ $cookie_key ] ) && is_string( $_COOKIE[ $cookie_key ] ) ) {
			$values[] = wp_unslash( $_COOKIE[ $cookie_key ] );
		}
	}
	// #A1UTMSRC: no request/cookie UTM → derive the same source the lead row gets from the
	// referrer host, so the "registered" event lands in the same utm_key dimension as the lead.
	// Only the dimension changes — total counts are unaffected. DNT suppresses the derivation.
	if ( empty( $values ) && isset( $_SERVER['HTTP_REFERER'] ) && function_exists( 'wi_source_from_referrer' ) && ! wi_funnel_dnt_requested() ) {
		$wi_ref_source = wi_source_from_referrer( (string) wp_unslash( $_SERVER['HTTP_REFERER'] ) );
		if ( '' !== $wi_ref_source ) {
			$values[] = $wi_ref_source;
		}
	}
	if ( empty( $values ) ) {
		return '';
	}
	return wi_funnel_utm_key_normalize( $values );
}

/**
 * AND filter SQL over the lead-table utm_* columns.
 *
 * Chips carry exact stored values, so every token is an EQUALITY match per column
 * (case-insensitive via the utf8_general_ci collation) — a value "mail" never pulls in
 * "email" or "gmail", as a plain LIKE-substring would. Empty tokens → ''.
 *
 * @param string[] $tokens Lowercased filter tokens.
 * @return array{0:string,1:array<int,string>} SQL fragment + prepare args.
 */
function wi_funnel_utm_leads_condition( $tokens ) {
	$tokens = array_values( array_filter( array_map( 'strval', (array) $tokens ), 'strlen' ) );
	if ( empty( $tokens ) ) {
		return array( '', array() );
	}
	global $wpdb;
	$sql  = '';
	$args = array();
	foreach ( $tokens as $tok ) {
		$tok = strtolower( trim( (string) $tok ) );
		if ( '' === $tok ) {
			continue;
		}
		$sql .= ( '' === $sql ) ? ' AND (' : ' AND (';
		$sql .= 'utm_source = %s OR utm_medium = %s OR utm_campaign = %s OR utm_term = %s OR utm_content = %s)';
		for ( $i = 0; $i < 5; $i++ ) {
			$args[] = $tok;
		}
	}
	return array( $sql, $args );
}

/**
 * AND filter SQL over the daily table's single utm_key column.
 *
 * utm_key is the space-joined, lowercased value list of one event, so a token must match a
 * whole value inside it (space-padded LIKE) — not a random substring ("mail" ≠ "email").
 *
 * @param string[] $tokens Lowercased filter tokens.
 * @return array{0:string,1:array<int,string>} SQL fragment + prepare args.
 */
function wi_funnel_utm_daily_condition( $tokens ) {
	if ( ! wi_funnel_daily_has_utm_col() ) {
		return array( '', array() );
	}
	$tokens = array_values( array_filter( array_map( 'strval', (array) $tokens ), 'strlen' ) );
	if ( empty( $tokens ) ) {
		return array( '', array() );
	}
	global $wpdb;
	$sql  = '';
	$args = array();
	foreach ( $tokens as $tok ) {
		$tok = strtolower( trim( (string) $tok ) );
		if ( '' === $tok ) {
			continue;
		}
		$like = '% ' . $wpdb->esc_like( $tok ) . ' %';
		$sql .= ( '' === $sql ) ? ' AND ' : ' AND ';
		$sql .= "CONCAT(' ', utm_key, ' ') LIKE %s";
		$args[] = $like;
	}
	return array( $sql, $args );
}

/**
 * Atomically increment a per-day step counter.
 *
 * @param int         $webinar_id     Campaign ID.
 * @param string      $step           Step key (sanitized to [a-z0-9_], max 32).
 * @param int         $page_id        Optional page ID bucket (0 = campaign-level).
 * @param string|null $day            Optional YYYY-MM-DD (defaults to today, site time).
 * @param bool|null   $is_admin_test  Force admin-test bucket; null = auto-detect via seed match.
 * @param string|null $utm_key        Pre-normalized UTM key; null = resolve from request/cookie.
 * @return int|false Rows affected or false on failure.
 */
function wi_funnel_bump( $webinar_id, $step, $page_id = 0, $day = null, $is_admin_test = null, $utm_key = null ) {
	global $wpdb;

	$webinar_id = absint( $webinar_id );
	$page_id    = absint( $page_id );
	$step       = substr( sanitize_key( $step ), 0, 32 );

	if ( ! $webinar_id || '' === $step ) {
		return false;
	}

	// A bump changes a funnel number: drop the request cache so the next read recomputes.
	if ( function_exists( 'wi_funnel_cache_flush' ) ) {
		wi_funnel_cache_flush();
	}

	if ( null === $day ) {
		$day = current_time( 'Y-m-d' );
	}

	$admin = 0;
	if ( null === $is_admin_test ) {
		$admin = ( function_exists( 'wi_funnel_request_is_admin_test' ) && wi_funnel_request_is_admin_test() ) ? 1 : 0;
	} else {
		$admin = $is_admin_test ? 1 : 0;
	}

	if ( null === $utm_key && function_exists( 'wi_funnel_request_utm_key' ) ) {
		$utm_key = wi_funnel_request_utm_key( $webinar_id );
	}
	$utm_key = is_string( $utm_key ) ? substr( $utm_key, 0, 255 ) : '';

	// #A1UTMCOOKIE: persist the campaign UTM for this browser for 30 days. The GDPR notice and
	// wi_funnel_request_utm_key() both describe this cookie as "set by the funnel beacon", but
	// nothing ever wrote it — so form POSTs, lead inserts and the registered event had no way
	// to attribute a source the visitor carried in the page URL. Every beacon that learns an
	// explicit utm_* now stores it (first party, path /, SameSite=Lax, 30 days).
	if ( '' !== $utm_key && ! headers_sent() ) {
		$wi_utm_cookie_key = 'wi_utm_' . $webinar_id;
		$wi_utm_map        = function_exists( 'wi_lead_utm_columns_from_request' )
			? wi_lead_utm_columns_from_request( array_merge( (array) $_GET, (array) $_POST ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			: array();
		if ( ! empty( $wi_utm_map ) ) {
			$wi_utm_cookie_val = http_build_query( $wi_utm_map );
			if ( (string) ( isset( $_COOKIE[ $wi_utm_cookie_key ] ) ? wp_unslash( $_COOKIE[ $wi_utm_cookie_key ] ) : '' ) !== $wi_utm_cookie_val ) {
				setcookie(
					$wi_utm_cookie_key,
					$wi_utm_cookie_val,
					array(
						'expires'  => time() + ( 30 * DAY_IN_SECONDS ),
						'path'     => '/',
						'samesite' => 'Lax',
					)
				);
			}
		}
	}

	$table     = wi_funnel_daily_table();
	$has_admin = function_exists( 'wi_funnel_daily_has_admin_test_col' ) && wi_funnel_daily_has_admin_test_col();
	$has_utm   = function_exists( 'wi_funnel_daily_has_utm_col' ) && wi_funnel_daily_has_utm_col();

	if ( $has_admin && $has_utm ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO `{$table}` (webinar_id, page_id, step, day, count, is_admin_test, utm_key) VALUES (%d, %d, %s, %s, 1, %d, %s)
				 ON DUPLICATE KEY UPDATE count = count + 1",
				$webinar_id,
				$page_id,
				$step,
				$day,
				$admin,
				$utm_key
			)
		);
	}

	if ( $has_admin ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO `{$table}` (webinar_id, page_id, step, day, count, is_admin_test) VALUES (%d, %d, %s, %s, 1, %d)
				 ON DUPLICATE KEY UPDATE count = count + 1",
				$webinar_id,
				$page_id,
				$step,
				$day,
				$admin
			)
		);
	}

	if ( $has_utm ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO `{$table}` (webinar_id, page_id, step, day, count, utm_key) VALUES (%d, %d, %s, %s, 1, %s)
				 ON DUPLICATE KEY UPDATE count = count + 1",
				$webinar_id,
				$page_id,
				$step,
				$day,
				$utm_key
			)
		);
	}

	// Legacy schema (pre #A1203): single bucket.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return $wpdb->query(
		$wpdb->prepare(
			"INSERT INTO `{$table}` (webinar_id, page_id, step, day, count) VALUES (%d, %d, %s, %s, 1)
			 ON DUPLICATE KEY UPDATE count = count + 1",
			$webinar_id,
			$page_id,
			$step,
			$day
		)
	);
}

/**
 * Get (creating once) the campaign-static hashing secret. Salt is campaign-static, NOT daily,
 * so cookieless visitors dedupe consistently across the campaign lifetime.
 *
 * @param int $webinar_id Campaign ID.
 * @return string Secret string.
 */
function wi_funnel_campaign_secret( $webinar_id ) {
	$webinar_id = absint( $webinar_id );
	$key        = 'wi_funnel_campaign_secret_' . $webinar_id;
	$secret     = get_option( $key );

	if ( empty( $secret ) ) {
		$secret = wp_generate_password( 40, false, false );
		update_option( $key, $secret, false );
	}

	return (string) $secret;
}

/**
 * Campaign-scoped cookieless fingerprint (fallback dedupe key).
 *
 * @param int $webinar_id Campaign ID.
 * @return string sha256 hex (64 chars).
 */
function wi_funnel_vhash( $webinar_id ) {
	$webinar_id = absint( $webinar_id );
	$ip         = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$ua         = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

	return hash( 'sha256', wi_funnel_campaign_secret( $webinar_id ) . '|' . $ip . '|' . $ua . '|' . $webinar_id );
}

/**
 * Daily-rotating salt for the anonymous visitor hash.
 *
 * Deliberately its own option (never WP auth salts) so rotating it can never log users out or
 * invalidate nonces. Same pattern as WP Statistics' wp_statistics_daily_salt.
 *
 * @return string
 */
function wi_funnel_daily_salt() {
	$today = current_time( 'Y-m-d' );
	$opt   = get_option( 'wi_funnel_daily_salt' );
	if ( ! is_array( $opt ) || empty( $opt['date'] ) || empty( $opt['salt'] ) || $opt['date'] !== $today ) {
		$opt = array(
			'date' => $today,
			'salt' => hash( 'sha256', wp_generate_password( 64, true, true ) ),
		);
		update_option( 'wi_funnel_daily_salt', $opt, false );
	}
	return (string) $opt['salt'];
}

/**
 * Anonymous, per-day visitor hash used for statistics-anonymous reach.
 *
 * @param int $webinar_id Campaign ID.
 * @return string sha256 hex (64 chars).
 */
function wi_funnel_anon_hash( $webinar_id ) {
	$webinar_id = absint( $webinar_id );
	$ip         = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$ua         = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

	return hash( 'sha256', wi_funnel_daily_salt() . '|' . $ip . '|' . $ua . '|' . $webinar_id );
}

/**
 * Anonymous reach (statistics-anonymous): raw view always; one reg_unique_anon per 24h.
 *
 * No persistent visitor row — the unique is deduped by a 24h transient keyed on the daily
 * anon hash, in its own step so the full reg_unique path stays untouched.
 *
 * @param int $webinar_id Campaign ID.
 * @param int $page_id    Optional page ID bucket.
 * @return string anon hash used.
 */
function wi_funnel_reg_anon_beacon( $webinar_id, $page_id = 0 ) {
	$webinar_id = absint( $webinar_id );
	$page_id    = absint( $page_id );
	if ( ! $webinar_id ) {
		return '';
	}

	wi_funnel_bump( $webinar_id, 'reg_view', $page_id );

	$hash = wi_funnel_anon_hash( $webinar_id );
	$key  = 'wi_anon_' . $hash;
	if ( ! get_transient( $key ) ) {
		set_transient( $key, 1, DAY_IN_SECONDS );
		wi_funnel_bump( $webinar_id, 'reg_unique_anon', $page_id );
	}

	return $hash;
}

/**
 * Registration-page reach beacon: raw view always; unique reach once per campaign visitor.
 *
 * Cookie-free: uniqueness rides entirely on the campaign-scoped vhash (never stored in the
 * browser for analytics). The touch table's UNIQUE(vhash, webinar_id) makes the unique bump
 * idempotent; visitor_id mirrors the vhash so the column stays usable.
 *
 * @param int $webinar_id Campaign ID.
 * @param int $page_id    Optional page ID bucket.
 * @return string|false vhash used, or false on invalid input.
 */
function wi_funnel_reg_unique_beacon( $webinar_id, $page_id = 0 ) {
	global $wpdb;

	$webinar_id = absint( $webinar_id );
	$page_id    = absint( $page_id );
	if ( ! $webinar_id ) {
		return false;
	}

	// Always count a raw registration-page view.
	wi_funnel_bump( $webinar_id, 'reg_view', $page_id );

	// No visitor cookie: nothing analytics-related persists in the browser.
	$vhash      = wi_funnel_vhash( $webinar_id );
	$visitor_id = $vhash;
	$table      = wi_funnel_touch_table();
	$now        = current_time( 'mysql' );

	// INSERT IGNORE against UNIQUE(vhash, webinar_id): only the first touch counts as unique.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$inserted = $wpdb->query(
		$wpdb->prepare(
			"INSERT IGNORE INTO `{$table}` (vhash, webinar_id, visitor_id, last_seen) VALUES (%s, %d, %s, %s)",
			$vhash,
			$webinar_id,
			$visitor_id,
			$now
		)
	);

	if ( $inserted ) {
		wi_funnel_bump( $webinar_id, 'reg_unique', $page_id );
	} else {
		// Returning visitor: refresh last-touch only.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE `{$table}` SET last_seen = %s WHERE vhash = %s AND webinar_id = %d",
				$now,
				$vhash,
				$webinar_id
			)
		);
	}

	wi_funnel_touch_last( $webinar_id, $vhash, null );

	return $vhash;
}

/**
 * Whether the lifetime reg_unique for a campaign is only a LOWER BOUND.
 *
 * Visitor counting is consent-gated (no JS, ad blocker, denied consent ⇒ not counted), while
 * registrations come from the lead table and are exact. A raw reg_unique below registered means
 * the visitor number is incomplete — callers must not present it as an exact value.
 *
 * @param int $webinar_id Campaign ID.
 * @param int $registered Exact registered count (lead table).
 * @return bool
 */
function wi_funnel_reg_unique_incomplete( $webinar_id, $registered ) {
	global $wpdb;

	$webinar_id = absint( $webinar_id );
	$registered = (int) $registered;
	if ( $webinar_id < 1 || $registered < 1 ) {
		return false;
	}

	// One query per campaign and request is enough: the list asks this once per rendered row.
	// Der Cache haelt unter diesem Schluessel die rohe Besucherzahl der Kampagne, also eine
	// ganze Zahl aus SUM(count), und nie ein Array. Die 0 ist ein echter Wert (keine Besucher).
	$cache_key = function_exists( 'wi_funnel_cache_key' ) ? wi_funnel_cache_key( 'reg_unique_raw', $webinar_id ) : '';
	if ( $cache_key ) {
		$raw = wi_funnel_cache_get( $cache_key );
		if ( null === $raw ) {
			$raw = false;
		} elseif ( false !== $raw ) {
			return (int) $raw < $registered;
		}
	}

	$daily = wi_funnel_daily_table();
	$admin = ( function_exists( 'wi_funnel_daily_has_admin_test_col' ) && wi_funnel_daily_has_admin_test_col() ) ? ' AND is_admin_test = 0' : '';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$raw = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(count),0) FROM `{$daily}` WHERE webinar_id = %d AND step = %s{$admin}", $webinar_id, 'reg_unique' ) );
	if ( $cache_key ) {
		wi_funnel_cache_get( $cache_key, $raw );
	}

	return $raw < $registered;
}

/**
 * Host-facing note shown wherever the visitor count is only a lower bound.
 *
 * @return string
 */
function wi_funnel_visitors_incomplete_note() {
	return __( 'Visitor counting is incomplete (consent, JavaScript, or data retention) — registrations are exact.', 'webinar-ignition' );
}

/**
 * How long analytics rows are kept. Filterable so a host can shorten or extend it.
 *
 * @return int Days.
 */
function wi_funnel_retention_days() {
	$days = (int) apply_filters( 'wi_funnel_retention_days', 400 );
	return max( 1, $days );
}

/**
 * Delete analytics rows older than the retention window.
 *
 * Only wi_visitor_touch and wi_funnel_daily are touched — never leads, campaigns or mails.
 * last_seen / day are stored in site time, so the cutoff is built with wp_date().
 *
 * @return array{touch:int,daily:int,cutoff:string} Deleted row counts and the cutoff.
 */
function wi_funnel_cleanup_old_data() {
	global $wpdb;

	$days        = wi_funnel_retention_days();
	$cutoff_time = wp_date( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
	$cutoff_day  = wp_date( 'Y-m-d', time() - $days * DAY_IN_SECONDS );

	$touch_table = wi_funnel_touch_table();
	$daily_table = wi_funnel_daily_table();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$touch_deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM `{$touch_table}` WHERE last_seen IS NOT NULL AND last_seen < %s", $cutoff_time ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$daily_deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM `{$daily_table}` WHERE day < %s", $cutoff_day ) );

	return array(
		'touch'  => (int) $touch_deleted,
		'daily'  => (int) $daily_deleted,
		'cutoff' => $cutoff_time,
	);
}

/**
 * Schedule the daily retention cleanup once (idempotent — safe to call on every request).
 *
 * @return void
 */
function wi_funnel_schedule_retention_cleanup() {
	if ( ! wp_next_scheduled( 'wi_funnel_retention_cleanup' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'wi_funnel_retention_cleanup' );
	}
}

add_action( 'wi_funnel_retention_cleanup', 'wi_funnel_cleanup_old_data' );
add_action( 'init', 'wi_funnel_schedule_retention_cleanup', 20 );

/**
 * Upsert last-touch for a visitor and (optionally) link a lead. Also drops a best-effort
 * wi_vl_{id} lead-link cookie so later stages can re-associate the visitor.
 *
 * @param int      $webinar_id Campaign ID.
 * @param string   $vhash      64-char sha256 fingerprint.
 * @param int|null $lead_id    Optional lead ID to link.
 * @return bool
 */
function wi_funnel_touch_last( $webinar_id, $vhash, $lead_id = null ) {
	global $wpdb;

	$webinar_id = absint( $webinar_id );
	$vhash      = preg_replace( '/[^a-f0-9]/', '', (string) $vhash );
	if ( ! $webinar_id || 64 !== strlen( $vhash ) ) {
		return false;
	}

	$table = wi_funnel_touch_table();
	$now   = current_time( 'mysql' );

	$data    = array( 'last_seen' => $now );
	$formats = array( '%s' );
	if ( null !== $lead_id ) {
		$data['lead_id'] = absint( $lead_id );
		$formats[]       = '%d';
	}

	$updated = $wpdb->update(
		$table,
		$data,
		array(
			'vhash'      => $vhash,
			'webinar_id' => $webinar_id,
		),
		$formats,
		array( '%s', '%d' )
	);

	if ( ! $updated ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO `{$table}` (vhash, webinar_id, lead_id, last_seen) VALUES (%s, %d, %s, %s)",
				$vhash,
				$webinar_id,
				( null !== $lead_id ) ? absint( $lead_id ) : null,
				$now
			)
		);
	}

	if ( ! headers_sent() ) {
		if ( null !== $lead_id ) {
			setcookie(
				'wi_vl_' . $webinar_id,
				(string) absint( $lead_id ),
				array(
					'expires'  => time() + YEAR_IN_SECONDS,
					'path'     => '/',
					'samesite' => 'Lax',
				)
			);
		}
		// Site-wide last-touch (shared purchase pixel): last webinar visited wins.
		setcookie(
			'wi_vl',
			$webinar_id . '.' . ( null !== $lead_id ? absint( $lead_id ) : 0 ) . '.' . time(),
			array(
				'expires'  => time() + ( 30 * DAY_IN_SECONDS ),
				'path'     => '/',
				'samesite' => 'Lax',
			)
		);
	}

	return true;
}

/**
 * Current live schedule fingerprint for a campaign (delegates to the mail helper).
 *
 * @param int $webinar_id Campaign ID.
 * @return string Fingerprint, or '' when unavailable.
 */
function wi_funnel_show_fingerprint( $webinar_id ) {
	$webinar_id = absint( $webinar_id );
	if ( ! $webinar_id || ! class_exists( 'WebinarignitionManager' ) || ! function_exists( 'wi_mail_live_schedule_fingerprint' ) ) {
		return '';
	}
	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
	return is_object( $webinar_data ) ? (string) wi_mail_live_schedule_fingerprint( $webinar_data ) : '';
}

/**
 * Option key for the "this show" / since-schedule-change window marker.
 *
 * @param int $id Campaign ID.
 * @return string
 */
function wi_funnel_window_start_option_key( $id ) {
	return 'wi_funnel_window_' . absint( $id );
}

/**
 * @param int $webinar_id Campaign ID.
 * @return array{fp:string,started_at:string,started_at_ts:int} Window meta (empty strings/0 when none).
 */
function wi_funnel_window_meta( $webinar_id ) {
	$row = get_option( wi_funnel_window_start_option_key( $webinar_id ) );
	$out = array(
		'fp'            => '',
		'started_at'    => '',
		'started_at_ts' => 0,
	);
	if ( ! is_array( $row ) ) {
		return $out;
	}
	$out['fp']         = isset( $row['fp'] ) ? (string) $row['fp'] : '';
	$out['started_at'] = ! empty( $row['started_at'] ) ? (string) $row['started_at'] : '';
	$out['started_at_ts'] = ! empty( $row['started_at_ts'] ) ? (int) $row['started_at_ts'] : 0;
	if ( $out['started_at_ts'] < 1 && '' !== $out['started_at'] ) {
		$ts = strtotime( $out['started_at'] . ' 00:00:00' );
		$out['started_at_ts'] = $ts ? (int) $ts : 0;
	}
	return $out;
}

/**
 * @param int $webinar_id Campaign ID.
 * @return string Window start day (Y-m-d), or '' when no window has been opened.
 */
function wi_funnel_window_start_day( $webinar_id ) {
	$meta = wi_funnel_window_meta( $webinar_id );
	return $meta['started_at'];
}

/**
 * Human date for the current this-show window (empty when none).
 *
 * @param int $webinar_id Campaign ID.
 * @return string Localized date or ''.
 */
function wi_funnel_window_started_label( $webinar_id ) {
	$meta = wi_funnel_window_meta( $webinar_id );
	if ( $meta['started_at_ts'] > 0 ) {
		return date_i18n( get_option( 'date_format', 'Y-m-d' ), $meta['started_at_ts'] );
	}
	if ( '' !== $meta['started_at'] ) {
		return $meta['started_at'];
	}
	return '';
}

/**
 * Open a fresh this-show window. Default: only when the live schedule fingerprint changes.
 * Pass $force true for a manual Settings reset. NEVER zeroes wi_funnel_daily / lifetime.
 *
 * @param int  $webinar_id Campaign ID.
 * @param bool $force      Force a new window even if the fingerprint is unchanged.
 * @return bool True when a new window was opened.
 */
function wi_funnel_open_show_window( $webinar_id, $force = false ) {
	$webinar_id = absint( $webinar_id );
	if ( ! $webinar_id ) {
		return false;
	}
	$fp  = wi_funnel_show_fingerprint( $webinar_id );
	$key = wi_funnel_window_start_option_key( $webinar_id );
	$cur = get_option( $key );
	if ( ! $force && is_array( $cur ) && isset( $cur['fp'] ) && '' !== (string) $fp && (string) $cur['fp'] === (string) $fp ) {
		return false;
	}
	$now_ts = time();
	// Manual reset: keep schedule fp but stamp a unique marker so force is always a real new window.
	$store_fp = (string) $fp;
	if ( $force ) {
		$store_fp = $store_fp . '|reset|' . $now_ts;
	}
	update_option(
		$key,
		array(
			'fp'            => $store_fp,
			'started_at'    => wp_date( 'Y-m-d', $now_ts ),
			'started_at_ts' => $now_ts,
		),
		false
	);
	return true;
}

/**
 * Admin AJAX: reset this-show funnel window (lifetime untouched).
 *
 * @return void
 */
function wi_funnel_reset_window_ajax() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'edit_posts' ) ) {
		wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
	}
	check_ajax_referer( 'wi_funnel_reset_window', 'nonce' );
	$webinar_id = isset( $_POST['webinar_id'] ) ? absint( $_POST['webinar_id'] ) : 0;
	if ( $webinar_id < 1 ) {
		wp_send_json_error( array( 'message' => 'bad_id' ), 400 );
	}
	wi_funnel_open_show_window( $webinar_id, true );
	$label = wi_funnel_window_started_label( $webinar_id );
	$counts = wi_funnel_counts( $webinar_id, 'window' );
	wp_send_json_success(
		array(
			'started_label' => $label,
			'counts'        => $counts,
		)
	);
}
add_action( 'wp_ajax_wi_funnel_reset_window', 'wi_funnel_reset_window_ajax' );

/**
 * Option key: after an explicit lifetime wipe, skip lead-table merge for this campaign.
 *
 * @param int $id Campaign ID.
 * @return string
 */
function wi_funnel_lifetime_cleared_option_key( $id ) {
	return 'wi_funnel_lifetime_cleared_' . absint( $id );
}

/**
 * @param int $webinar_id Campaign ID.
 * @return bool True when Lifetime was manually wiped (lead merge suppressed).
 */
function wi_funnel_lifetime_was_cleared( $webinar_id ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id < 1 ) {
		return false;
	}
	$raw = get_option( wi_funnel_lifetime_cleared_option_key( $webinar_id ), '' );
	return ( '' !== (string) $raw && (int) $raw > 0 );
}

/**
 * #A1370: which of these campaigns had Lifetime wiped — in one query.
 *
 * The flag is stored with autoload off, so asking wi_funnel_lifetime_was_cleared() per row costs
 * one query per row, and the dashboard list holds every campaign the host owns. The batch reader
 * owes the list the same rule as wi_funnel_counts(), but must not pay 194 queries for it.
 *
 * @param array<int,int> $ids Campaign IDs.
 * @return array<int,bool> campaign_id => cleared.
 */
function wi_funnel_lifetime_cleared_bulk( $ids ) {
	global $wpdb;

	$out = array();
	$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
	if ( empty( $ids ) ) {
		return $out;
	}

	$keys = array();
	foreach ( $ids as $id ) {
		$out[ $id ] = false;
		$keys[ wi_funnel_lifetime_cleared_option_key( $id ) ] = $id;
	}

	$placeholders = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
	$rows = $wpdb->get_results(
		$wpdb->prepare( "SELECT option_name, option_value FROM `{$wpdb->options}` WHERE option_name IN ({$placeholders})", array_keys( $keys ) ),
		ARRAY_A
	);
	if ( $rows ) {
		foreach ( $rows as $r ) {
			$name = (string) $r['option_name'];
			if ( isset( $keys[ $name ] ) && '' !== (string) $r['option_value'] && (int) $r['option_value'] > 0 ) {
				$out[ $keys[ $name ] ] = true;
			}
		}
	}

	return $out;
}

/**
 * Wipe campaign-scoped funnel event stats (daily + visitor touch) and reopen this-show window.
 * Never deletes leads, campaign secret, or site-wide options. Sets a cleared flag so Lifetime
 * chart no longer merges historical lead-table ground truth (events only after wipe).
 *
 * @param int $webinar_id Campaign ID.
 * @return bool
 */
function wi_funnel_reset_lifetime_stats( $webinar_id ) {
	global $wpdb;

	$webinar_id = absint( $webinar_id );
	if ( $webinar_id < 1 ) {
		return false;
	}

	$daily = wi_funnel_daily_table();
	$touch = wi_funnel_touch_table();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( $wpdb->prepare( "DELETE FROM `{$daily}` WHERE webinar_id = %d", $webinar_id ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( $wpdb->prepare( "DELETE FROM `{$touch}` WHERE webinar_id = %d", $webinar_id ) );

	// Die Zeilen sind weg, also darf auch der Antwort-Cache dieses Requests die alten Zahlen nicht mehr liefern.
	if ( function_exists( 'wi_funnel_cache_flush' ) ) {
		wi_funnel_cache_flush();
	}

	update_option( wi_funnel_lifetime_cleared_option_key( $webinar_id ), (string) time(), false );
	wi_funnel_open_show_window( $webinar_id, true );

	return true;
}

/**
 * Admin AJAX: wipe lifetime funnel stats for one campaign (destructive to analytics only).
 *
 * @return void
 */
function wi_funnel_reset_lifetime_ajax() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'edit_posts' ) ) {
		wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
	}
	check_ajax_referer( 'wi_funnel_reset_lifetime', 'nonce' );
	$webinar_id = isset( $_POST['webinar_id'] ) ? absint( $_POST['webinar_id'] ) : 0;
	if ( $webinar_id < 1 ) {
		wp_send_json_error( array( 'message' => 'bad_id' ), 400 );
	}
	wi_funnel_reset_lifetime_stats( $webinar_id );
	$label = wi_funnel_window_started_label( $webinar_id );
	wp_send_json_success(
		array(
			'started_label' => $label,
			'counts'        => wi_funnel_counts( $webinar_id, 'lifetime' ),
			'window_counts' => wi_funnel_counts( $webinar_id, 'window' ),
		)
	);
}
add_action( 'wp_ajax_wi_funnel_reset_lifetime', 'wi_funnel_reset_lifetime_ajax' );

/**
 * Admin AJAX: refresh funnel counts for Tab1 chart (no full page reload).
 *
 * @return void
 */
function wi_funnel_refresh_counts_ajax() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'edit_posts' ) ) {
		wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
	}
	check_ajax_referer( 'wi_funnel_refresh_counts', 'nonce' );
	$webinar_id = isset( $_POST['webinar_id'] ) ? absint( $_POST['webinar_id'] ) : 0;
	if ( $webinar_id < 1 ) {
		wp_send_json_error( array( 'message' => 'bad_id' ), 400 );
	}

	// #A1UTMF: optional UTM filter tokens (AND). Single 'utm' or repeated 'utm[]' entries.
	$utm_tokens = array();
	if ( isset( $_POST['utm'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$raw_utm = wp_unslash( $_POST['utm'] );
		foreach ( (array) $raw_utm as $raw_tok ) {
			if ( is_string( $raw_tok ) ) {
				$tok = trim( strtolower( $raw_tok ) );
				if ( '' !== $tok && ! in_array( $tok, $utm_tokens, true ) ) {
					$utm_tokens[] = substr( $tok, 0, 64 );
				}
			}
		}
	}

	$lifetime = wi_funnel_counts( $webinar_id, 'lifetime', $utm_tokens );
	$window   = wi_funnel_counts( $webinar_id, 'window', $utm_tokens );
	$admin_lt = function_exists( 'wi_funnel_counts_admin_test' )
		? wi_funnel_counts_admin_test( $webinar_id, 'lifetime', $utm_tokens )
		: array_fill_keys( wi_funnel_steps(), 0 );
	$admin_w  = function_exists( 'wi_funnel_counts_admin_test' )
		? wi_funnel_counts_admin_test( $webinar_id, 'window', $utm_tokens )
		: array_fill_keys( wi_funnel_steps(), 0 );

	$stages = wi_funnel_stage_labels();

	$window_started = function_exists( 'wi_funnel_window_started_label' )
		? wi_funnel_window_started_label( $webinar_id )
		: '';
	$window_btn     = __( 'This show', 'webinar-ignition' );
	if ( '' !== $window_started ) {
		$window_btn = sprintf(
			/* translators: %s: date when current show window started */
			__( 'This show (since %s)', 'webinar-ignition' ),
			$window_started
		);
	}

	$wi_lt_incomplete = wi_funnel_reg_unique_incomplete( $webinar_id, (int) ( $lifetime['registered'] ?? 0 ) );
	$wi_lt_unique_txt = $wi_lt_incomplete
		? ( '≥ ' . number_format_i18n( (int) ( $lifetime['reg_unique'] ?? 0 ) ) )
		: number_format_i18n( (int) ( $lifetime['reg_unique'] ?? 0 ) );
	$sub = sprintf(
		/* translators: 1: unique 2: registered 3: purchased */
		__( '%1$s unique · %2$s reg · %3$s bought', 'webinar-ignition' ),
		$wi_lt_unique_txt,
		number_format_i18n( (int) ( $lifetime['registered'] ?? 0 ) ),
		number_format_i18n( (int) ( $lifetime['purchased'] ?? 0 ) )
	);

	$utm_filters = function_exists( 'wi_funnel_utm_values' ) ? wi_funnel_utm_values( $webinar_id ) : array();

	wp_send_json_success(
		array(
			'counts'              => $lifetime,
			'window_counts'       => $window,
			'admin_counts'        => $admin_lt,
			'admin_window_counts' => $admin_w,
			'stages'              => $stages,
			'sub'                 => $sub,
			'visitors_incomplete' => $wi_lt_incomplete,
			'visitors_note'       => $wi_lt_incomplete && function_exists( 'wi_funnel_visitors_incomplete_note' ) ? wi_funnel_visitors_incomplete_note() : '',
			'window_btn'          => $window_btn,
			'window_started'      => $window_started,
			'show_admin_overlay'  => ( ! empty( $utm_tokens ) ) ? false : ( function_exists( 'wi_funnel_admin_test_counts_nonzero' ) && wi_funnel_admin_test_counts_nonzero( $admin_lt ) ),
			'utm_filters'         => array_values( $utm_filters ),
			'utm_active'          => $utm_tokens,
		)
	);
}
add_action( 'wp_ajax_wi_funnel_refresh_counts', 'wi_funnel_refresh_counts_ajax' );

/**
 * Real (non-admin) registration → funnel registered event (window + lifetime daily).
 *
 * @param int   $webinar_id Campaign ID.
 * @param mixed $lead_id    Lead ID.
 * @param mixed $lead_info  Unused.
 * @return void
 */
function wi_funnel_on_lead_added_registered( $webinar_id, $lead_id, $lead_info = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
	$webinar_id = absint( $webinar_id );
	$lead_id    = absint( $lead_id );
	if ( $webinar_id < 1 || $lead_id < 1 || ! function_exists( 'wi_funnel_bump' ) ) {
		return;
	}
	// Admin/self-test path bumps into the admin bucket separately (#A1203).
	if ( function_exists( 'wi_funnel_request_is_admin_test' ) && wi_funnel_request_is_admin_test() ) {
		return;
	}

	// #A1UTMLEAD: the lead row already carries the UTMs captured at registration. Prefer them
	// over the request/cookie chain — a form POST, an async queue or a server-side registration
	// has no UTM in its own request, and then the opt-in would never match the UTM filter.
	// Campaigns live in the options table (webinarignition_campaign_<id>), so use the plugin's
	// own loader — wi_lead_async_utm_columns() reads the live or evergreen leads table from it.
	$utm_key = null;
	if ( function_exists( 'wi_lead_async_utm_columns' ) && function_exists( 'wi_funnel_utm_key_normalize' ) ) {
		$wi_campaign = null;
		if ( class_exists( 'WebinarignitionManager' ) && method_exists( 'WebinarignitionManager', 'webinarignition_get_webinar_data' ) ) {
			$wi_campaign = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		} elseif ( function_exists( 'webinarignition_get_webinar_data' ) ) {
			$wi_campaign = webinarignition_get_webinar_data( $webinar_id );
		}
		$wi_utm_cols = is_object( $wi_campaign ) ? wi_lead_async_utm_columns( $wi_campaign, $lead_id ) : array();
		if ( ! empty( $wi_utm_cols ) ) {
			$wi_utm_key = wi_funnel_utm_key_normalize( array_values( $wi_utm_cols ) );
			if ( '' !== $wi_utm_key ) {
				$utm_key = $wi_utm_key;
			}
		}
	}

	wi_funnel_bump( $webinar_id, 'registered', 0, null, null, $utm_key );
}
add_action( 'webinarignition_lead_added', 'wi_funnel_on_lead_added_registered', 25, 3 );

/**
 * #A1362: whether a leads table carries ar_delivered (the mail step's only source).
 *
 * Older installs have it on the live table but not on the evergreen one, and one unknown column
 * fails the whole query it sits in — which in the batch reader is every evergreen campaign at once.
 * Asking once per table per request is cheaper than losing four correct numbers.
 *
 * @param string $table Fully prefixed leads table name.
 * @return bool
 */
function wi_funnel_leads_has_ar_delivered_col( $table ) {
	static $cache = array();
	$table = (string) $table;
	if ( isset( $cache[ $table ] ) ) {
		return $cache[ $table ];
	}
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$col             = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM `{$table}` LIKE %s", 'ar_delivered' ) );
	$cache[ $table ] = ! empty( $col );
	return $cache[ $table ];
}

/**
 * Request cache for the funnel count readers.
 *
 * Measured 2026-11-09 on staging: one render of the webinar list (admin.php?page=
 * webinarignition-dashboard) cost 3.213 to 4.020 queries, 3.299 of them from this file:
 * 276 x "SELECT step, SUM(count) ... GROUP BY step" and ~1.000 x "COUNT(*) FROM
 * wp_webinarignition_leads WHERE app_id = ...". The same campaign was counted again for
 * every list tab and every chart block, each time with identical SQL. None of that data can
 * change inside one request (the writers, wi_funnel_bump() and the lead writers, flush this
 * cache), so the second call must not query again.
 *
 * @param string     $key Cache key, built by wi_funnel_cache_key().
 * @param array|null $set Value to store; null only reads.
 * @return array|null Stored value, or null when nothing is cached.
 */
function wi_funnel_cache_get( $key, $set = null ) {
	global $wi_funnel_cache;
	if ( null !== $set ) {
		if ( ! is_array( $wi_funnel_cache ) ) {
			$wi_funnel_cache = array();
		}
		$wi_funnel_cache[ (string) $key ] = $set;
		return $set;
	}
	return ( is_array( $wi_funnel_cache ) && isset( $wi_funnel_cache[ (string) $key ] ) )
		? $wi_funnel_cache[ (string) $key ]
		: null;
}

/**
 * Build the request cache key for one counts set.
 *
 * @param string   $reader    Reader name (counts, counts_admin, insight, admin_leads).
 * @param int      $webinar_id Campaign id.
 * @param string   $mode      Mode or camtype.
 * @param string[] $utm_tokens UTM filter tokens.
 * @return string
 */
function wi_funnel_cache_key( $reader, $webinar_id, $mode = '', $utm_tokens = array() ) {
	$tokens = array_values( array_map( 'strval', (array) $utm_tokens ) );
	sort( $tokens );
	return (string) $reader . '|' . absint( $webinar_id ) . '|' . (string) $mode . '|' . implode( ',', $tokens );
}

/**
 * Drop the request cache. Called by every writer that changes a funnel number, so a read
 * after a write in the same request is never served stale.
 *
 * @return void
 */
function wi_funnel_cache_flush() {
	$GLOBALS['wi_funnel_cache'] = array();
}

/**
 * Merged funnel counts by step: event aggregates plus lead-table ground truth.
 *
 * Post-registration stages take the max of event counts and authoritative lead counts, so the
 * chart stays correct on installs that predate event tracking.
 *
 * @param int      $webinar_id Campaign ID.
 * @param string   $mode       'lifetime' (default) or 'window' (daily sums since last move only).
 * @param string[] $utm_tokens Optional UTM filter tokens (AND). Empty = unfiltered totals.
 * @return array<string,int> step => count.
 */
function wi_funnel_counts( $webinar_id, $mode = 'lifetime', $utm_tokens = array() ) {
	$key  = wi_funnel_cache_key( 'counts', $webinar_id, $mode, $utm_tokens );
	$hits = wi_funnel_cache_get( $key );
	if ( null !== $hits ) {
		return $hits;
	}
	return wi_funnel_cache_get( $key, wi_funnel_counts_uncached( $webinar_id, $mode, $utm_tokens ) );
}

/**
 * Uncached body of wi_funnel_counts(). Never call directly: it costs up to seven queries.
 *
 * @param int      $webinar_id Campaign ID.
 * @param string   $mode       'lifetime' or 'window'.
 * @param string[] $utm_tokens Optional UTM filter tokens.
 * @return array<string,int>
 */
function wi_funnel_counts_uncached( $webinar_id, $mode = 'lifetime', $utm_tokens = array() ) {
	global $wpdb;

	$webinar_id = absint( $webinar_id );
	$counts     = array_fill_keys( wi_funnel_steps(), 0 );
	if ( ! $webinar_id ) {
		return $counts;
	}

	// Normalize filter tokens ('' filter ⇒ the caller wants totals, no utm condition).
	$utm_tokens = array_values( array_filter( array_map( 'strval', (array) $utm_tokens ), 'strlen' ) );
	$utm_tokens = array_map( function ( $t ) {
		return substr( wi_funnel_utm_key_normalize( $t ), 0, 64 );
	}, $utm_tokens );
	$utm_tokens = array_values( array_filter( $utm_tokens, 'strlen' ) );

	$daily        = wi_funnel_daily_table();
	$is_window    = ( 'window' === $mode );
	$window_start = $is_window ? wi_funnel_window_start_day( $webinar_id ) : '';

	// This-show mode with no window yet: show zeros (do not fall back to lifetime daily sums).
	if ( $is_window && '' === $window_start ) {
		return $counts;
	}

	$admin_filter = ( function_exists( 'wi_funnel_daily_has_admin_test_col' ) && wi_funnel_daily_has_admin_test_col() )
		? ' AND is_admin_test = 0'
		: '';
	list( $utm_daily_sql, $utm_daily_args ) = wi_funnel_utm_daily_condition( $utm_tokens );

	if ( $is_window ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql  = "SELECT step, SUM(count) AS c FROM `{$daily}` WHERE webinar_id = %d AND day >= %s{$admin_filter}{$utm_daily_sql} GROUP BY step";
		$args = array_merge( array( $webinar_id, $window_start ), $utm_daily_args );
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );
	} else {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql  = "SELECT step, SUM(count) AS c FROM `{$daily}` WHERE webinar_id = %d{$admin_filter}{$utm_daily_sql} GROUP BY step";
		$args = array_merge( array( $webinar_id ), $utm_daily_args );
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );
	}
	if ( $rows ) {
		foreach ( $rows as $r ) {
			if ( isset( $counts[ $r['step'] ] ) ) {
				$counts[ $r['step'] ] = (int) $r['c'];
			}
		}
	}

	// Window mode: pure event aggregates since the current schedule window opened. Do NOT merge
	// lifetime lead-table counts (event=Yes etc.) — that would swamp the window with history (P0 trap).
	if ( $is_window ) {
		if ( $counts['reg_unique'] < $counts['registered'] ) {
			$counts['reg_unique'] = $counts['registered'];
		}
		if ( 0 === $counts['watch_ok'] ) {
			$counts['watch_ok'] = $counts['live'];
		}
		return $counts;
	}

	// After explicit Lifetime Reset: events only (no historical lead merge). Leads stay in CRM.
	if ( wi_funnel_lifetime_was_cleared( $webinar_id ) ) {
		if ( $counts['reg_unique'] < $counts['registered'] ) {
			$counts['reg_unique'] = $counts['registered'];
		}
		if ( 0 === $counts['watch_ok'] ) {
			$counts['watch_ok'] = $counts['live'];
		}
		return $counts;
	}

	// Authoritative lead-table counts (ground truth for post-registration stages).
	$webinar     = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id ) : null;
	$leads_table = ( $webinar && function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar ) )
		? $wpdb->prefix . 'webinarignition_leads_evergreen'
		: $wpdb->prefix . 'webinarignition_leads';

	list( $utm_lead_sql, $utm_lead_args ) = wi_funnel_utm_leads_condition( $utm_tokens );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table names from $wpdb->prefix, the IN list is built from %d placeholders
	$sql_reg        = "SELECT COUNT(*) FROM `{$leads_table}` WHERE app_id = %d AND email_bounced = 0{$utm_lead_sql}";
	$lead_registered = (int) $wpdb->get_var( $wpdb->prepare( $sql_reg, array_merge( array( $webinar_id ), $utm_lead_args ) ) );

	$lead_mail = 0;
	if ( wi_funnel_leads_has_ar_delivered_col( $leads_table ) ) {
		$sql_mail = "SELECT COUNT(*) FROM `{$leads_table}` WHERE app_id = %d AND ar_delivered = 1 AND email_bounced = 0{$utm_lead_sql}";
		$lead_mail = (int) $wpdb->get_var( $wpdb->prepare( $sql_mail, array_merge( array( $webinar_id ), $utm_lead_args ) ) );
	}
	$sql_live    = "SELECT COUNT(*) FROM `{$leads_table}` WHERE app_id = %d AND LOWER(event) = 'yes' AND email_bounced = 0{$utm_lead_sql}";
	$lead_live   = (int) $wpdb->get_var( $wpdb->prepare( $sql_live, array_merge( array( $webinar_id ), $utm_lead_args ) ) );
	$sql_replay  = "SELECT COUNT(*) FROM `{$leads_table}` WHERE app_id = %d AND LOWER(replay) = 'yes' AND email_bounced = 0{$utm_lead_sql}";
	$lead_replay = (int) $wpdb->get_var( $wpdb->prepare( $sql_replay, array_merge( array( $webinar_id ), $utm_lead_args ) ) );
	$sql_pur     = "SELECT COUNT(*) FROM `{$leads_table}` WHERE app_id = %d AND LOWER(trk2) = 'yes' AND email_bounced = 0{$utm_lead_sql}";
	$lead_purchased = (int) $wpdb->get_var( $wpdb->prepare( $sql_pur, array_merge( array( $webinar_id ), $utm_lead_args ) ) );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

	// Soft-exclude leads tagged as admin/self-test from Lifetime KPI merge (#A1203).
	// Only for the unfiltered totals: admin-test seeds carry no UTM, so under a UTM filter
	// they are simply not part of the matching rows to begin with.
	$admin_leads = 0;
	if ( empty( $utm_tokens ) && function_exists( 'wi_funnel_admin_test_lead_count' ) ) {
		$camtype_for_meta = ( $webinar && function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar ) ) ? 'evergreen' : 'live';
		$admin_leads      = wi_funnel_admin_test_lead_count( $webinar_id, $camtype_for_meta );
		if ( $admin_leads > 0 ) {
			$lead_registered = max( 0, $lead_registered - $admin_leads );
		}
	}

	// Lead-table ground truth overrides daily aggregates (bounce-filtered).
	$counts['registered'] = $lead_registered;
	$counts['mail']       = $lead_mail;
	$counts['live']       = $lead_live;
	$counts['replay']     = $lead_replay;
	$counts['purchased']  = $lead_purchased;

	// A unique-reach floor: registrations imply at least that many unique visitors.
	if ( $counts['reg_unique'] < $counts['registered'] ) {
		$counts['reg_unique'] = $counts['registered'];
	}

	// watch_ok has no dedicated writer yet (stub): approximate to live attendance.
	if ( 0 === $counts['watch_ok'] ) {
		$counts['watch_ok'] = $counts['live'];
	}

	// #A1203fix. Lead rows and visitor rows come from different writers and are counted in
	// different units, so the self-test *lead* count must never be subtracted from the visitor
	// series: `registered` is the number of lead rows, `reg_unique` is a deduplicated visitor
	// count whose own reader already restricts to is_admin_test = 0. Subtracting leads would
	// double-count the exclusion and make "Unique visitors" wrong — and, through the floor above,
	// pin it to exactly `registered`. Visitor rows are cleaned where they live: flagged rows by
	// is_admin_test = 0, mis-bucketed legacy rows via wi_funnel_purge_admin_test_days().

	return $counts;
}

/**
 * Totals across many webinars, summed from both lead tables (Tobias 2026-11-09).
 *
 * WHY: no door could answer "how many registrations do I have in total". Every read tool covers
 * ONE webinar and the comparison stops at its own limit, so the model had to add rows up by hand
 * and got the sum wrong. This function answers the sum itself, in ONE query per table, for every
 * campaign of the host or for a named list.
 *
 * House rule (the same one the dashboard, the CSV export and the funnel use): a row whose address
 * bounced is not a registration. Live and evergreen leads sit in two tables, so both are counted
 * and each table is reported on its own under by_table. Campaigns and unique addresses come from
 * the UNION of both tables, never from a sum, because one campaign or one address can sit in both.
 *
 * @param int[] $ids Campaign ids to sum. Empty (default) = every campaign of the host.
 * @return array<string,mixed> Sums, the exactness flag, the per-table breakdown and the note.
 */
function wi_funnel_totals( $ids = array() ) {
	global $wpdb;

	$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
	$ids = array_slice( $ids, 0, 200 );

	$tables = array(
		'live'      => $wpdb->prefix . 'webinarignition_leads',
		'evergreen' => $wpdb->prefix . 'webinarignition_leads_evergreen',
	);
	$campaign_table = $wpdb->prefix . 'webinarignition';
	$has_in         = ! empty( $ids );
	$in_sql         = $has_in ? ' AND app_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')' : '';

	$by_table = array();
	$sums     = array(
		'rows_all'              => 0,
		'registered'            => 0,
		'attended'              => 0,
		'replay'                => 0,
		'purchased'             => 0,
		'bounced'               => 0,
		'rows_without_campaign' => 0,
	);

	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table names from $wpdb->prefix, the IN list is built from %d placeholders
	foreach ( $tables as $key => $table ) {
		// Self-test leads (leads the host created himself while testing) are NOT registrations:
		// the dashboard tile, the funnel counts and #A1203 all exclude them. Without the same
		// exclusion here, the sum and one campaign's own number disagreed (measured 2026-11-09:
		// 1020 against the dashboard's 931). LEFT JOIN on the meta key plus COUNT(DISTINCT l.ID)
		// excludes them exactly and cannot double count a lead with several meta rows.
		$meta_table = ( 'evergreen' === $key )
			? $wpdb->prefix . 'webinarignition_lead_evergreenmeta'
			: $wpdb->prefix . 'webinarignition_leadmeta';
		$has_meta   = ( null !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $meta_table ) ) );
		$join_sql   = $has_meta
			? " LEFT JOIN `{$meta_table}` m ON m.lead_id = l.ID AND m.meta_key = 'wi_funnel_is_admin_test' AND m.meta_value = '1'"
			: '';
		$not_admin  = $has_meta ? ' AND m.lead_id IS NULL' : '';
		$sql        = "SELECT
				COUNT(DISTINCT l.ID) AS rows_all,
				COUNT(DISTINCT CASE WHEN COALESCE(l.email_bounced,0)=0{$not_admin} THEN l.ID END) AS registered,
				COUNT(DISTINCT CASE WHEN COALESCE(l.email_bounced,0)=0 AND LOWER(l.event)='yes' THEN l.ID END) AS attended,
				COUNT(DISTINCT CASE WHEN COALESCE(l.email_bounced,0)=0 AND LOWER(l.replay)='yes' THEN l.ID END) AS replay,
				COUNT(DISTINCT CASE WHEN COALESCE(l.email_bounced,0)=0 AND LOWER(l.trk2)='yes' THEN l.ID END) AS purchased,
				COUNT(DISTINCT CASE WHEN COALESCE(l.email_bounced,0)=0 THEN l.app_id END) AS campaigns,
				COUNT(DISTINCT CASE WHEN COALESCE(l.email_bounced,0)=0 THEN l.email END) AS unique_emails,
				COUNT(DISTINCT CASE WHEN COALESCE(l.email_bounced,0)=1 THEN l.ID END) AS bounced
			FROM `{$table}` l{$join_sql} WHERE 1=1{$in_sql}";
		$row = $has_in ? $wpdb->get_row( $wpdb->prepare( $sql, $ids ), ARRAY_A ) : $wpdb->get_row( $sql, ARRAY_A );
		$row = is_array( $row ) ? $row : array();

		$entry = array(
			'rows_all'              => (int) ( isset( $row['rows_all'] ) ? $row['rows_all'] : 0 ),
			'registered'            => (int) ( isset( $row['registered'] ) ? $row['registered'] : 0 ),
			'attended'              => (int) ( isset( $row['attended'] ) ? $row['attended'] : 0 ),
			'replay'                => (int) ( isset( $row['replay'] ) ? $row['replay'] : 0 ),
			'purchased'             => (int) ( isset( $row['purchased'] ) ? $row['purchased'] : 0 ),
			'campaigns'             => (int) ( isset( $row['campaigns'] ) ? $row['campaigns'] : 0 ),
			'unique_emails'         => (int) ( isset( $row['unique_emails'] ) ? $row['unique_emails'] : 0 ),
			'bounced'               => (int) ( isset( $row['bounced'] ) ? $row['bounced'] : 0 ),
			'rows_without_campaign' => 0,
		);

		// Rows that point at a campaign which no longer exists: a data-health figure over the
		// whole table, so it stays readable even when a list of ids was named.
		$sql_orphan = "SELECT COUNT(*) FROM `{$table}` WHERE app_id NOT IN (SELECT ID FROM `{$campaign_table}`)";
		$entry['rows_without_campaign'] = (int) $wpdb->get_var( $sql_orphan );

		$by_table[ $key ] = $entry;
		foreach ( $sums as $sum_key => $sum_value ) {
			$sums[ $sum_key ] = $sum_value + (int) $entry[ $sum_key ];
		}
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

	// Distinct addresses over BOTH tables: UNION ALL, then one count, so an address that
	// registered for a live and an evergreen webinar is counted once.
	$unique_exact  = true;
	$unique_emails = 0;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table names from $wpdb->prefix, the IN list is built from %d placeholders
	$sql_union = "SELECT COUNT(DISTINCT email) FROM (
			SELECT email FROM `{$tables['live']}` WHERE COALESCE(email_bounced,0)=0{$in_sql}
			UNION ALL
			SELECT email FROM `{$tables['evergreen']}` WHERE COALESCE(email_bounced,0)=0{$in_sql}
		) t";
	$union_val = $has_in ? $wpdb->get_var( $wpdb->prepare( $sql_union, array_merge( $ids, $ids ) ) ) : $wpdb->get_var( $sql_union );
	if ( null === $union_val ) {
		// The union failed: report the sum of the two per-table values and say it is not exact.
		$unique_exact  = false;
		$unique_emails = (int) $by_table['live']['unique_emails'] + (int) $by_table['evergreen']['unique_emails'];
	} else {
		$unique_emails = (int) $union_val;
	}

	// Distinct campaigns over BOTH tables. Never the sum of the two per-table values: one
	// campaign can carry live and evergreen leads at the same time.
	$sql_campaigns = "SELECT COUNT(DISTINCT app_id) FROM (
			SELECT app_id FROM `{$tables['live']}` WHERE COALESCE(email_bounced,0)=0{$in_sql}
			UNION
			SELECT app_id FROM `{$tables['evergreen']}` WHERE COALESCE(email_bounced,0)=0{$in_sql}
		) t";
	$campaigns_val = $has_in ? $wpdb->get_var( $wpdb->prepare( $sql_campaigns, array_merge( $ids, $ids ) ) ) : $wpdb->get_var( $sql_campaigns );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	$campaigns = ( null === $campaigns_val )
		? max( (int) $by_table['live']['campaigns'], (int) $by_table['evergreen']['campaigns'] )
		: (int) $campaigns_val;

	return array(
		'range'                 => ( $has_in ? 'selected' : 'all' ),
		'webinar_ids'           => $ids,
		'registered'            => (int) $sums['registered'],
		'attended'              => (int) $sums['attended'],
		'replay'                => (int) $sums['replay'],
		'purchased'             => (int) $sums['purchased'],
		'unique_emails'         => (int) $unique_emails,
		'unique_emails_exact'   => (bool) $unique_exact,
		'campaigns'             => (int) $campaigns,
		'rows_all'              => (int) $sums['rows_all'],
		'bounced'               => (int) $sums['bounced'],
		'rows_without_campaign' => (int) $sums['rows_without_campaign'],
		'by_table'              => $by_table,
		'note'                  => 'Counts follow the house rule used by the dashboard, the CSV export and the funnel: an address that bounced is not a registration, and a lead the host created himself as a self test is not one either. Both lead tables are counted (live and evergreen) and each table is shown on its own. One known difference to a single campaign screen: when a campaign was switched from live to evergreen, its old registrations stay in the other list. The total counts them, that campaign screen reads its current list only.',
	);
}

/**
 * Registered, attended, replay and purchased per campaign, both lead tables merged.
 *
 * One GROUP BY query per table, never one query per campaign. Same bounce rule and the same
 * expressions as wi_funnel_totals(), so a row in a list and the sum over that list can never
 * disagree. Used by wi_list_webinars and by wi_funnel_stats (per_webinar).
 *
 * @param int[] $ids Campaign ids to read. Empty (default) = every campaign.
 * @return array<int,array<string,int>> Campaign id => registered/attended/replay/purchased.
 */
function wi_funnel_counts_by_campaign( $ids = array() ) {
	global $wpdb;

	$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
	// 2000, not 200: wi_list_webinars can answer a page of up to 2000 campaigns, and every row
	// must carry its numbers. The IN list stays one prepared query per table.
	$ids = array_slice( $ids, 0, 2000 );

	$tables = array(
		'live'      => $wpdb->prefix . 'webinarignition_leads',
		'evergreen' => $wpdb->prefix . 'webinarignition_leads_evergreen',
	);
	$has_in = ! empty( $ids );
	$in_sql = $has_in ? ' AND app_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')' : '';

	$out = array();
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table names from $wpdb->prefix, the IN list is built from %d placeholders
	foreach ( $tables as $key => $table ) {
		$sql = "SELECT app_id,
				COALESCE(SUM(COALESCE(email_bounced,0)=0),0) AS registered,
				COALESCE(SUM(COALESCE(email_bounced,0)=0 AND LOWER(event)='yes'),0) AS attended,
				COALESCE(SUM(COALESCE(email_bounced,0)=0 AND LOWER(replay)='yes'),0) AS replay,
				COALESCE(SUM(COALESCE(email_bounced,0)=0 AND LOWER(trk2)='yes'),0) AS purchased
			FROM `{$table}` WHERE COALESCE(email_bounced,0)=0{$in_sql} GROUP BY app_id";
		$rows = $has_in ? $wpdb->get_results( $wpdb->prepare( $sql, $ids ), ARRAY_A ) : $wpdb->get_results( $sql, ARRAY_A );
		if ( ! is_array( $rows ) ) {
			continue;
		}
		// Self-test leads are not registrations, the same rule as wi_funnel_counts() and the
		// dashboard tile (#A1203). One bulk query per table, never one per campaign.
		$table_ids   = array();
		foreach ( $rows as $row ) {
			$table_ids[] = isset( $row['app_id'] ) ? absint( $row['app_id'] ) : 0;
		}
		$admin_tests = ( function_exists( 'wi_funnel_admin_test_lead_count_bulk' ) && ! empty( $table_ids ) )
			? wi_funnel_admin_test_lead_count_bulk( $table_ids, $key )
			: array();
		foreach ( $rows as $row ) {
			$campaign_id = isset( $row['app_id'] ) ? absint( $row['app_id'] ) : 0;
			if ( $campaign_id < 1 ) {
				continue;
			}
			if ( ! isset( $out[ $campaign_id ] ) ) {
				$out[ $campaign_id ] = array(
					'registered' => 0,
					'attended'   => 0,
					'replay'     => 0,
					'purchased'  => 0,
				);
			}
			$registered = (int) ( isset( $row['registered'] ) ? $row['registered'] : 0 );
			if ( ! empty( $admin_tests[ $campaign_id ] ) ) {
				$registered = max( 0, $registered - (int) $admin_tests[ $campaign_id ] );
			}
			$out[ $campaign_id ]['registered'] += $registered;
			$out[ $campaign_id ]['attended']   += (int) ( isset( $row['attended'] ) ? $row['attended'] : 0 );
			$out[ $campaign_id ]['replay']     += (int) ( isset( $row['replay'] ) ? $row['replay'] : 0 );
			$out[ $campaign_id ]['purchased']  += (int) ( isset( $row['purchased'] ) ? $row['purchased'] : 0 );
		}
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

	return $out;
}

/**
 * Distinct UTM values present on a campaign's leads (the clickable filter chips).
 *
 * Values are collected across all five utm_* columns. No filter semantics are applied —
 * the chip list is the same whether or not a filter is active, so the host can always add
 * another chip. Capped to keep the DOM small.
 *
 * @param int $webinar_id Campaign ID.
 * @return string[] Distinct values (raw, trimmed, as stored), newest-ish order.
 */
function wi_funnel_utm_values( $webinar_id ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id < 1 ) {
		return array();
	}
	$webinar     = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id ) : null;
	if ( ! $webinar ) {
		return array();
	}
	global $wpdb;
	$leads_table = ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar ) )
		? $wpdb->prefix . 'webinarignition_leads_evergreen'
		: $wpdb->prefix . 'webinarignition_leads';
	$cols = array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' );

	$out      = array();
	$seen     = array();
	$patterns = array();
	foreach ( $cols as $col ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$existing = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM `{$leads_table}` LIKE %s", $col ) );
		if ( empty( $existing ) ) {
			continue;
		}
		$patterns[] = "`{$col}`";
	}
	if ( empty( $patterns ) ) {
		return array();
	}
	$select = implode( ', ', $patterns );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT {$select} FROM `{$leads_table}` WHERE app_id = %d AND email_bounced = 0 ORDER BY ID DESC LIMIT 1500",
			$webinar_id
		),
		ARRAY_A
	);
	if ( $rows ) {
		foreach ( $rows as $row ) {
			foreach ( $cols as $col ) {
				if ( ! array_key_exists( $col, $row ) ) {
					continue;
				}
				$v = is_string( $row[ $col ] ) ? trim( $row[ $col ] ) : '';
				if ( '' === $v ) {
					continue;
				}
				$vk = strtolower( $v );
				if ( isset( $seen[ $vk ] ) ) {
					continue;
				}
				$seen[ $vk ] = true;
				$out[]       = $v;
				if ( count( $out ) >= 300 ) {
					return $out;
				}
			}
		}
	}
	return $out;
}

/**
 * Batch funnel counts for many campaigns (dashboard list). Same merge rules as wi_funnel_counts().
 *
 * @param array<int,string> $campaign_tables Map campaign_id => 'live'|'evergreen'.
 * @return array<int,array<string,int>> campaign_id => step => count.
 */
function wi_funnel_counts_batch( $campaign_tables ) {
	global $wpdb;

	$out = array();
	if ( ! is_array( $campaign_tables ) || empty( $campaign_tables ) ) {
		return $out;
	}

	$ids = array();
	foreach ( $campaign_tables as $cid => $table_kind ) {
		$cid = absint( $cid );
		if ( $cid < 1 ) {
			continue;
		}
		$ids[]         = $cid;
		$out[ $cid ] = array_fill_keys( wi_funnel_steps(), 0 );
	}
	$ids = array_values( array_unique( $ids ) );
	if ( empty( $ids ) ) {
		return $out;
	}

	$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
	$daily        = wi_funnel_daily_table();

	$admin_filter = ( function_exists( 'wi_funnel_daily_has_admin_test_col' ) && wi_funnel_daily_has_admin_test_col() )
		? ' AND is_admin_test = 0'
		: '';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
	$daily_rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT webinar_id, step, SUM(count) AS c FROM `{$daily}` WHERE webinar_id IN ({$placeholders}){$admin_filter} GROUP BY webinar_id, step",
			$ids
		),
		ARRAY_A
	);
	if ( $daily_rows ) {
		foreach ( $daily_rows as $r ) {
			$wid = absint( $r['webinar_id'] );
			if ( isset( $out[ $wid ][ $r['step'] ] ) ) {
				$out[ $wid ][ $r['step'] ] = (int) $r['c'];
			}
		}
	}

	$by_table = array(
		'live'      => array(),
		'evergreen' => array(),
	);
	foreach ( $campaign_tables as $cid => $kind ) {
		$cid = absint( $cid );
		if ( $cid < 1 || ! isset( $out[ $cid ] ) ) {
			continue;
		}
		$bucket = ( 'evergreen' === $kind ) ? 'evergreen' : 'live';
		$by_table[ $bucket ][] = $cid;
	}

	$table_map = array(
		'live'      => $wpdb->prefix . 'webinarignition_leads',
		'evergreen' => $wpdb->prefix . 'webinarignition_leads_evergreen',
	);

	// #A1370: the two rules wi_funnel_counts() applies before merging leads, in bulk (one query each).
	$cleared = wi_funnel_lifetime_cleared_bulk( $ids );

	// #A1203fix: self-test lead counts per campaign, summed across BOTH lead tables (live +
	// evergreen). Kept outside the loop — inside it, the second kind would overwrite the first
	// and the evergreen self-test leads would silently survive the `registered` reduction below.
	$admin_leads = array();
	if ( function_exists( 'wi_funnel_admin_test_lead_count_bulk' ) ) {
		foreach ( $table_map as $kind_for_admin => $unused_leads_table ) { // phpcs:ignore Generic.CodeAnalysis.UnusedVariable
			$kind_ids = array_values( array_unique( array_map( 'absint', $by_table[ $kind_for_admin ] ) ) );
			if ( empty( $kind_ids ) ) {
				continue;
			}
			foreach ( wi_funnel_admin_test_lead_count_bulk( $kind_ids, $kind_for_admin ) as $kind_wid => $kind_count ) {
				$kind_wid                 = absint( $kind_wid );
				$admin_leads[ $kind_wid ] = ( $admin_leads[ $kind_wid ] ?? 0 ) + (int) $kind_count;
			}
		}
	}

	foreach ( $table_map as $kind => $leads_table ) {
		$bucket_ids = array_values( array_unique( array_map( 'absint', $by_table[ $kind ] ) ) );
		if ( empty( $bucket_ids ) ) {
			continue;
		}
		$ph = implode( ',', array_fill( 0, count( $bucket_ids ), '%d' ) );
		// #A1362: one missing column must not fail the whole bucket's query (evergreen predates ar_delivered).
		$mail_expr = wi_funnel_leads_has_ar_delivered_col( $leads_table )
			? 'SUM(CASE WHEN ar_delivered = 1 THEN 1 ELSE 0 END)'
			: '0';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$lead_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT app_id,
					COUNT(*) AS registered,
					{$mail_expr} AS mail,
					SUM(CASE WHEN LOWER(event) = 'yes' THEN 1 ELSE 0 END) AS live_yes,
					SUM(CASE WHEN LOWER(replay) = 'yes' THEN 1 ELSE 0 END) AS replay_yes,
					SUM(CASE WHEN LOWER(trk2) = 'yes' THEN 1 ELSE 0 END) AS purchased
				FROM `{$leads_table}` WHERE app_id IN ({$ph}) AND email_bounced = 0 GROUP BY app_id",
				$bucket_ids
			),
			ARRAY_A
		);
		if ( ! $lead_rows ) {
			continue;
		}
		foreach ( $lead_rows as $lr ) {
			$wid = absint( $lr['app_id'] );
			if ( ! isset( $out[ $wid ] ) ) {
				continue;
			}
			// After an explicit Lifetime Reset: events only, no historical lead merge — leads stay in CRM.
			if ( ! empty( $cleared[ $wid ] ) ) {
				continue;
			}
			$lead_registered = (int) $lr['registered'];
			// Soft-exclude leads tagged as admin/self-test from the Lifetime KPI merge (#A1203).
			if ( ! empty( $admin_leads[ $wid ] ) ) {
				$lead_registered = max( 0, $lead_registered - (int) $admin_leads[ $wid ] );
			}
			$out[ $wid ]['registered'] = max( $out[ $wid ]['registered'], $lead_registered );
			$out[ $wid ]['mail']       = max( $out[ $wid ]['mail'], (int) $lr['mail'] );
			$out[ $wid ]['live']       = max( $out[ $wid ]['live'], (int) $lr['live_yes'] );
			$out[ $wid ]['replay']     = max( $out[ $wid ]['replay'], (int) $lr['replay_yes'] );
			$out[ $wid ]['purchased']  = max( $out[ $wid ]['purchased'], (int) $lr['purchased'] );
		}
	}

	foreach ( $out as $wid => $counts ) {
		// Raw grouped daily reg_unique (already fetched above) vs exact registered: record
		// incompleteness here, before the legacy clamp raises reg_unique. No extra query.
		$out[ $wid ]['visitors_incomplete'] = ( (int) $counts['reg_unique'] < (int) $counts['registered'] );
		if ( $counts['reg_unique'] < $counts['registered'] ) {
			$out[ $wid ]['reg_unique'] = $counts['registered'];
		}
		if ( 0 === $out[ $wid ]['watch_ok'] ) {
			$out[ $wid ]['watch_ok'] = $out[ $wid ]['live'];
		}
	}

	return $out;
}

/**
 * Collect and enqueue the registration-page reach beacon for one campaign.
 *
 * Both registration paths call this: HC/legacy (class-frontend-scripts.php) and GB/shortcode
 * (class.WebinarignitionPowerupsShortcodes.php). A page can carry several reg_* blocks for
 * different campaigns, so every distinct campaign id is collected and pushed to
 * window.WI_FUNNEL_BEACON_IDS; the script itself is enqueued exactly once. The beacon then
 * fires one request per campaign (distinct, never doubled for the same campaign).
 *
 * @param int $webinar_id Campaign id seen on this request.
 * @return void
 */
function wi_funnel_enqueue_beacon( $webinar_id ) {
	static $wi_beacon_ids = array();

	$webinar_id = absint( $webinar_id );
	if ( $webinar_id < 1 || ! function_exists( 'wp_enqueue_script' ) ) {
		return;
	}
	if ( isset( $wi_beacon_ids[ $webinar_id ] ) ) {
		return;
	}
	$wi_beacon_ids[ $webinar_id ] = true;

	if ( ! wp_script_is( 'wi-consent', 'registered' ) ) {
		wp_register_script( 'wi-consent', WEBINARIGNITION_URL . 'assets/wi-consent.js', array(), WEBINARIGNITION_VERSION, true );
	}
	wp_enqueue_script( 'wi-consent' );

	if ( ! wp_script_is( 'wi-funnel-beacon', 'enqueued' ) && ! wp_script_is( 'wi-funnel-beacon', 'done' ) ) {
		wp_enqueue_script(
			'wi-funnel-beacon',
			WEBINARIGNITION_URL . 'assets/wi-funnel-beacon.js',
			array( 'wi-consent' ),
			WEBINARIGNITION_VERSION,
			true
		);
		wp_localize_script(
			'wi-funnel-beacon',
			'WI_FUNNEL_BEACON',
			array(
				'ajax_url'   => admin_url( 'admin-ajax.php' ),
				'webinar_id' => $webinar_id,
				'page_id'    => 0,
				// #A1UTMSRC: the one curated host→source map, mirrored in the beacon so it can
				// derive a utm_source from document.referrer without duplicating the list.
				'source_map' => function_exists( 'wi_source_referrer_map' ) ? wi_source_referrer_map() : array(),
			)
		);
	}

	// One push per reg block: order/count-independent, appended before the beacon script.
	wp_add_inline_script(
		'wi-funnel-beacon',
		'window.WI_FUNNEL_BEACON_IDS = window.WI_FUNNEL_BEACON_IDS || []; window.WI_FUNNEL_BEACON_IDS.push(' . (int) $webinar_id . ');',
		'before'
	);
}

/**
 * Public beacon endpoint. No admin nonce (cache-friendly); lightly rate-limited per IP+campaign.
 *
 * @return void
 */
function wi_funnel_beacon_ajax() {
	$webinar_id = isset( $_REQUEST['id'] ) ? absint( $_REQUEST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! $webinar_id ) {
		wp_send_json_success( array( 'ok' => false ) );
	}

	$page_id = isset( $_REQUEST['page_id'] ) ? absint( $_REQUEST['page_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
	$is_anon = ! empty( $_REQUEST['anon'] ); // phpcs:ignore WordPress.Security.NonceVerification

	// Light rate-limit: at most one beacon per visitor+campaign per 5s.
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$rl = 'wi_fb_' . md5( $ip . '|' . $webinar_id );
	if ( get_transient( $rl ) ) {
		wp_send_json_success( array( 'ok' => true, 'rl' => 1 ) );
	}
	set_transient( $rl, 1, 5 );

	if ( $is_anon ) {
		wi_funnel_reg_anon_beacon( $webinar_id, $page_id );
	} else {
		wi_funnel_reg_unique_beacon( $webinar_id, $page_id );
	}
	wp_send_json_success( array( 'ok' => true ) );
}
add_action( 'wp_ajax_nopriv_wi_funnel_beacon', 'wi_funnel_beacon_ajax' );
add_action( 'wp_ajax_wi_funnel_beacon', 'wi_funnel_beacon_ajax' );

/**
 * Resolve a dashboard preset to inclusive YYYY-MM-DD bounds (site timezone).
 * Lifetime is capped at 366 days for chart scale (600-TN / Carmack).
 *
 * @param string $preset 7|30|90|lifetime.
 * @return array{from:string,to:string,preset:string}
 */
function wi_funnel_resolve_range( $preset ) {
	$preset = sanitize_key( (string) $preset );
	if ( ! in_array( $preset, array( '7', '30', '90', 'lifetime' ), true ) ) {
		$preset = '30';
	}
	$to_ts = (int) current_time( 'timestamp' );
	$to    = gmdate( 'Y-m-d', $to_ts );
	if ( 'lifetime' === $preset ) {
		global $wpdb;
		$daily = wi_funnel_daily_table();
		$from  = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$min = $wpdb->get_var( "SELECT MIN(day) FROM `{$daily}`" );
		if ( is_string( $min ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $min ) ) {
			$from = $min;
		}
		$cap = gmdate( 'Y-m-d', $to_ts - ( 365 * DAY_IN_SECONDS ) );
		if ( '' === $from || $from < $cap ) {
			$from = $cap;
		}
		return array(
			'from'   => $from,
			'to'     => $to,
			'preset' => 'lifetime',
		);
	}
	$days = (int) $preset;
	$from = gmdate( 'Y-m-d', $to_ts - ( ( $days - 1 ) * DAY_IN_SECONDS ) );
	return array(
		'from'   => $from,
		'to'     => $to,
		'preset' => (string) $days,
	);
}

/**
 * Daily series from wi_funnel_daily (SUM by day). Site-wide when $webinar_id is 0.
 * Main series uses is_admin_test=0 unless $is_admin_test=1.
 *
 * @param string            $from          YYYY-MM-DD inclusive.
 * @param string            $to            YYYY-MM-DD inclusive.
 * @param array<int,string> $steps         Step keys (default registered, live, purchased).
 * @param int               $is_admin_test 0 = real visitors, 1 = admin/self-test overlay.
 * @param int               $webinar_id    0 = all campaigns; >0 = one campaign (Tab1 reuse).
 * @return array{days:array<int,string>,series:array<string,array<int,int>>}
 */
function wi_funnel_site_series( $from, $to, $steps = null, $is_admin_test = 0, $webinar_id = 0, $utm_tokens = array() ) {
	global $wpdb;

	$from       = is_string( $from ) ? $from : '';
	$to         = is_string( $to ) ? $to : '';
	$webinar_id = absint( $webinar_id );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) || $from > $to ) {
		return array(
			'days'   => array(),
			'series' => array(),
		);
	}

	if ( ! is_array( $steps ) || empty( $steps ) ) {
		$steps = array( 'registered', 'live', 'purchased' );
	}
	$steps = array_values(
		array_filter(
			array_map(
				static function ( $s ) {
					return substr( sanitize_key( (string) $s ), 0, 32 );
				},
				$steps
			)
		)
	);
	if ( empty( $steps ) ) {
		return array(
			'days'   => array(),
			'series' => array(),
		);
	}

	// Cap span at 400 days (defensive).
	$from_ts = strtotime( $from . ' 00:00:00' );
	$to_ts   = strtotime( $to . ' 00:00:00' );
	if ( false === $from_ts || false === $to_ts ) {
		return array(
			'days'   => array(),
			'series' => array(),
		);
	}
	if ( ( $to_ts - $from_ts ) > ( 400 * DAY_IN_SECONDS ) ) {
		$from    = gmdate( 'Y-m-d', $to_ts - ( 400 * DAY_IN_SECONDS ) );
		$from_ts = strtotime( $from . ' 00:00:00' );
	}

	$days = array();
	for ( $t = $from_ts; $t <= $to_ts; $t += DAY_IN_SECONDS ) {
		$days[] = gmdate( 'Y-m-d', $t );
	}

	$series = array();
	foreach ( $steps as $step ) {
		$series[ $step ] = array_fill( 0, count( $days ), 0 );
	}
	$day_index = array_flip( $days );

	$daily = wi_funnel_daily_table();
	$admin = (int) $is_admin_test ? 1 : 0;
	$ph    = implode( ',', array_fill( 0, count( $steps ), '%s' ) );

	// #A1UTMF: optional UTM filter tokens (AND over the utm_key dimension).
	$utm_tokens = array_values( array_filter( array_map( 'strval', (array) $utm_tokens ), 'strlen' ) );
	list( $utm_sql, $utm_args ) = wi_funnel_utm_daily_condition( $utm_tokens );

	$wid_sql = '';
	$args    = array( $from, $to );
	if ( $webinar_id > 0 ) {
		$wid_sql = ' AND webinar_id = %d';
		$args[]  = $webinar_id;
	}
	$args = array_merge( $args, $utm_args, $steps );

	$has_admin_col = ( function_exists( 'wi_funnel_daily_has_admin_test_col' ) && wi_funnel_daily_has_admin_test_col() );
	if ( $has_admin_col ) {
		$args[] = $admin;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$sql  = "SELECT day, step, SUM(count) AS c FROM `{$daily}`
			 WHERE day BETWEEN %s AND %s{$wid_sql}{$utm_sql} AND step IN ({$ph}) AND is_admin_test = %d
			 GROUP BY day, step ORDER BY day ASC";
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ), ARRAY_A );
	} else {
		if ( 1 === $admin ) {
			return array(
				'days'   => $days,
				'series' => $series,
			);
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$sql  = "SELECT day, step, SUM(count) AS c FROM `{$daily}`
			 WHERE day BETWEEN %s AND %s{$wid_sql}{$utm_sql} AND step IN ({$ph})
			 GROUP BY day, step ORDER BY day ASC";
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ), ARRAY_A );
	}

	if ( is_array( $rows ) ) {
		foreach ( $rows as $r ) {
			$d = (string) $r['day'];
			$s = (string) $r['step'];
			if ( ! isset( $day_index[ $d ] ) || ! isset( $series[ $s ] ) ) {
				continue;
			}
			$series[ $s ][ $day_index[ $d ] ] = (int) $r['c'];
		}
	}

	return array(
		'days'   => $days,
		'series' => $series,
	);
}

/**
 * KPI totals for a date range.
 *
 * 7/30/90/custom presets sum the daily event aggregates (registered / live / purchased)
 * inside [from,to] — the same numbers the sparkline shows, so REGISTRIERT/TEILGENOMMEN/
 * VERKAUFT follow the selected range. Only the "lifetime" preset merges lead ground-truth
 * site-wide (everything the lead tables hold, independent of the event window).
 *
 * @param string   $from       YYYY-MM-DD.
 * @param string   $to         YYYY-MM-DD.
 * @param string   $preset     Preset key (lifetime triggers lead merge).
 * @param string[] $utm_tokens Optional UTM filter tokens (AND).
 * @return array{unique:int,registered:int,attended:int,sold:int}
 */
function wi_funnel_site_kpis( $from, $to, $preset = '30', $utm_tokens = array() ) {
	global $wpdb;
	$utm_tokens = array_values( array_filter( array_map( 'strval', (array) $utm_tokens ), 'strlen' ) );

	// Non-lifetime: KPIs must match the shown period (same daily source as the chart).
	if ( 'lifetime' !== (string) $preset ) {
		$is_date = is_string( $from ) && is_string( $to ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) && $from <= $to;
		if ( ! $is_date ) {
			return array( 'unique' => 0, 'registered' => 0, 'attended' => 0, 'sold' => 0 );
		}
		$daily = wi_funnel_daily_table();
		list( $utm_sql, $utm_args ) = wi_funnel_utm_daily_condition( $utm_tokens );
		$admin_filter = ( function_exists( 'wi_funnel_daily_has_admin_test_col' ) && wi_funnel_daily_has_admin_test_col() )
			? ' AND is_admin_test = 0'
			: '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT step, SUM(count) AS c FROM `{$daily}` WHERE day BETWEEN %s AND %s{$admin_filter}{$utm_sql} AND step IN ('registered','live','purchased','reg_unique') GROUP BY step",
				array_merge( array( $from, $to ), $utm_args )
			),
			ARRAY_A
		);
		$uniq = 0;
		$reg  = 0;
		$att  = 0;
		$sold = 0;
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$c = (int) $r['c'];
				if ( 'reg_unique' === $r['step'] ) {
					$uniq += $c;
				} elseif ( 'registered' === $r['step'] ) {
					$reg += $c;
				} elseif ( 'live' === $r['step'] ) {
					$att += $c;
				} elseif ( 'purchased' === $r['step'] ) {
					$sold += $c;
				}
			}
		}
		return array(
			'unique'     => $uniq,
			'registered' => $reg,
			'attended'   => $att,
			'sold'       => $sold,
		);
	}

	// Lifetime: lead ground-truth (all-time) with optional UTM lead filter.
	$reg  = 0;
	$att  = 0;
	$sold = 0;

	// Visitors are bounded by time and consent: the daily aggregates only hold the events of
	// the retention window, so "unique" is summed from wi_funnel_daily inside [from,to]
	// (real visitors, same UTM filter) — while registered/attended/sold stay all-time below.
	$uniq = 0;
	if ( function_exists( 'wi_funnel_site_series' ) ) {
		$uniq_pack = wi_funnel_site_series( $from, $to, array( 'reg_unique' ), 0, 0, $utm_tokens );
		if ( isset( $uniq_pack['series']['reg_unique'] ) && is_array( $uniq_pack['series']['reg_unique'] ) ) {
			$uniq = (int) array_sum( array_map( 'intval', $uniq_pack['series']['reg_unique'] ) );
		}
	}

	list( $utm_sql, $utm_args ) = wi_funnel_utm_leads_condition( $utm_tokens );

	$wi_lead_tables = array(
		'live'      => $wpdb->prefix . 'webinarignition_leads',
		'evergreen' => $wpdb->prefix . 'webinarignition_leads_evergreen',
	);
	foreach ( $wi_lead_tables as $wi_kind => $leads_table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $leads_table ) );
		if ( ! $exists ) {
			continue;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql_reg = "SELECT COUNT(*) FROM `{$leads_table}` WHERE email_bounced = 0{$utm_sql}";
		$lead_reg = (int) $wpdb->get_var( $wpdb->prepare( $sql_reg, $utm_args ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql_live = "SELECT COUNT(*) FROM `{$leads_table}` WHERE LOWER(event) = 'yes' AND email_bounced = 0{$utm_sql}";
		$lead_live = (int) $wpdb->get_var( $wpdb->prepare( $sql_live, $utm_args ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql_sold = "SELECT COUNT(*) FROM `{$leads_table}` WHERE LOWER(trk2) = 'yes' AND email_bounced = 0{$utm_sql}";
		$lead_sold = (int) $wpdb->get_var( $wpdb->prepare( $sql_sold, $utm_args ) );

		// #A1203: admin/self-test leads are real rows in the exact lead table, so the site KPI
		// must soft-exclude them too — the same rule the per-campaign readers apply. Only for the
		// unfiltered totals: tester seeds carry no UTM, so under a UTM filter they are not part of
		// the matching rows to begin with. One bulk query per lead-table kind, never per campaign.
		if ( empty( $utm_tokens ) && function_exists( 'wi_funnel_admin_test_lead_count_bulk' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wi_ids = $wpdb->get_col( "SELECT DISTINCT app_id FROM `{$leads_table}` WHERE email_bounced = 0" );
			$wi_map = wi_funnel_admin_test_lead_count_bulk( is_array( $wi_ids ) ? $wi_ids : array(), $wi_kind );
			if ( ! empty( $wi_map ) ) {
				$lead_reg = max( 0, $lead_reg - array_sum( array_map( 'intval', $wi_map ) ) );
			}
		}

		$reg  += $lead_reg;
		$att  += $lead_live;
		$sold += $lead_sold;
	}

	// #A1203: the self-test *lead* count is excluded from the lead-table ground truth above.
	// It is deliberately NOT subtracted from the visitor series — see the note at the end of
	// wi_funnel_counts(): leads and visitors are different units from different writers.

	return array(
		'unique'     => $uniq,
		'registered' => $reg,
		'attended'   => $att,
		'sold'       => $sold,
	);
}

/**
 * Purchases recorded in the last N days (from daily aggregates).
 *
 * @param int $webinar_id Campaign ID.
 * @param int $days       Look-back window in days (default 7).
 * @return int Purchase count.
 */
function wi_funnel_recent_purchased( $webinar_id, $days = 7 ) {
	global $wpdb;

	$webinar_id = absint( $webinar_id );
	$days       = max( 1, absint( $days ) );
	if ( ! $webinar_id ) {
		return 0;
	}

	$since = gmdate( 'Y-m-d', current_time( 'timestamp' ) - ( ( $days - 1 ) * DAY_IN_SECONDS ) );
	$daily = wi_funnel_daily_table();

	$admin_filter = ( function_exists( 'wi_funnel_daily_has_admin_test_col' ) && wi_funnel_daily_has_admin_test_col() )
		? ' AND is_admin_test = 0'
		: '';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COALESCE(SUM(count), 0) FROM `{$daily}` WHERE webinar_id = %d AND step = 'purchased' AND day >= %s{$admin_filter}",
			$webinar_id,
			$since
		)
	);
}

// #A1203: admin/self-test seed + dual bucket helpers (before writers that call bump).
require_once __DIR__ . '/wi-funnel-admin-test.php';

// P1c: purchase pixel + last-touch attribution.
require_once __DIR__ . '/wi-funnel-purchase.php';

// P1b: middle events + ITM-parity writers.
require_once __DIR__ . '/wi-funnel-events.php';

// #LIVEDAY: one-time repair of the per-day "live" rows from the leads themselves (the step was
// only written by the host preview before 4.26.21). Only raises counts, never deletes.
require_once __DIR__ . '/wi-funnel-backfill.php';

// Mensch-Zählung: "cta_click_human" neben "cta_click" — Honeypot, Interaktions-Nachweis,
// Mindestzeit, eine Antwort je Teilnehmer und Kampagne. Nichts Altes wird ersetzt.
require_once __DIR__ . '/wi-human-clicks.php';

// P2: ITM transfer-only bridge.
require_once __DIR__ . '/wi-funnel-itm.php';

// P116 #A1211c: Hot-but-blind segment + Tab1 insight card + follow-up mail.
require_once __DIR__ . '/wi-funnel-hot-blind.php';

// P1d: WP dashboard funnel widget.
require_once __DIR__ . '/wi-funnel-dashboard.php';
// P12b: die KI-Trichter-Kachel — was der Assistent wirklich gebaut hat, und was
// dabei Standardtext blieb. Liest nur die lokalen Bau-Quittungen, ruft nichts ab.
require_once __DIR__ . '/wi-ai-funnel-dashboard.php';
// WP-Dashboard-Widget "WebinarIgnition Overview" — Marke, neue Webinare, Updates, Live-Links.
// Vor der Ideen-Karte geladen: gleiche 'normal'/'high'-Registrierung, so steht die Overview
// auch ohne gespeicherte Dashboard-Reihenfolge oben (frische Installation).
require_once __DIR__ . '/wi-dashboard-overview.php';
// Karte "Webinar-Idee" — Webinar-Beschreibung als Start in den KI-Agenten (WP-Dashboard).
require_once __DIR__ . '/wi-dashboard-idea.php';
// #A1DASHASYNC: unsere Dashboard-Kacheln laden erst ihre reservierte Größe, dann die Inhalte
// (sequenziell) — damit steht das Dashboard sofort, egal wie kalt der Cache ist.
require_once __DIR__ . '/wi-dashboard-async.php';

// P3: host admin-bar strip.
require_once __DIR__ . '/wi-funnel-host-strip.php';

/**
 * Welcher Schritt ist zuerst zu reparieren? (Tobias 2026-10-20)
 *
 * Kein Modell, keine Erfindung: Es gewinnt die Stufe mit dem groessten absoluten Verlust in
 * PERSONEN (from_count - to_count) — dort haengen die meisten Leute, nicht dort, wo der
 * Prozentwert am schoensten aussieht. Tie-Break ist der niedrigere Prozentwert.
 * Unter `min_sample` (Standard 20 in der Vorstufe) sagt die Antwort ehrlich "zu wenig Daten".
 *
 * @param array<string,int>    $counts Ausgabe von wi_funnel_counts().
 * @param array<string,array>  $rates  Ausgabe von WI_Capability_Kernel::funnel_stats_rates().
 * @return array<string,mixed>
 */
function wi_funnel_diagnosis( $counts, $rates ) {
	$copy = array(
		'visited_to_registered' => 'Traffic is there, the registration page is not: %1$s visitors, %2$s registrations (%3$s%%). Fix the registration page and the offer on it first, not the traffic.',
		'registered_to_attended' => 'Registrations are fine, attendance is not: %2$s of %1$s came live (%3$s%%). Work on the reminder cadence and the date, not on new traffic.',
		'attended_to_stayed'     => 'People come but leave early: %2$s of %1$s stayed long enough (%3$s%%). The first minutes of the room are the fix.',
		'stayed_to_offer_shown'  => 'People stay, but the offer never reaches them: %2$s of %1$s saw it (%3$s%%). Move the offer earlier in the room.',
		'offer_shown_to_clicked' => 'The offer is seen but not clicked: %2$s of %1$s clicked (%3$s%%). Price, wording or the button is the fix.',
		'clicked_to_purchased'   => 'They click, they do not buy: %2$s of %1$s bought (%3$s%%). The checkout inside the room is the fix.',
	);
	$best = null;
	if ( is_array( $rates ) ) {
		foreach ( $copy as $step => $unused ) {
			if ( empty( $rates[ $step ] ) || ! is_array( $rates[ $step ] ) ) {
				continue;
			}
			$r = $rates[ $step ];
			if ( empty( $r['enough_data'] ) || ! isset( $r['from_count'], $r['to_count'] ) ) {
				continue;
			}
			$loss = (int) $r['from_count'] - (int) $r['to_count'];
			if ( $loss < 1 ) {
				continue;
			}
			$percent = isset( $r['percent'] ) ? (float) $r['percent'] : 0.0;
			if ( null === $best || $loss > $best['loss'] || ( $loss === $best['loss'] && $percent < $best['percent'] ) ) {
				$best = array(
					'weakest_step' => $step,
					'from_stage'   => isset( $r['from_stage'] ) ? (string) $r['from_stage'] : '',
					'to_stage'     => isset( $r['to_stage'] ) ? (string) $r['to_stage'] : '',
					'from_count'   => (int) $r['from_count'],
					'to_count'     => (int) $r['to_count'],
					'percent'      => round( $percent, 1 ),
					'loss'         => $loss,
				);
			}
		}
	}

	if ( null === $best ) {
		return array(
			'enough_data'  => false,
			'weakest_step' => '',
			'sentence'     => 'Not enough people in the earlier steps yet — no recommendation from a handful of visitors. Wait for at least 20 in the step you want to judge.',
		);
	}

	return array(
		'enough_data'  => true,
		'weakest_step' => $best['weakest_step'],
		'from_stage'   => $best['from_stage'],
		'to_stage'     => $best['to_stage'],
		'from_count'   => $best['from_count'],
		'to_count'     => $best['to_count'],
		'percent'      => $best['percent'],
		'loss'         => $best['loss'],
		'sentence'     => sprintf(
			$copy[ $best['weakest_step'] ],
			number_format_i18n( $best['from_count'] ),
			number_format_i18n( $best['to_count'] ),
			number_format_i18n( $best['percent'], 1 )
		),
	);
}
