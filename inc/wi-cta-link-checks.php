<?php
/**
 * WI — CTA links: ONE service per domain, checked when an admin pastes the link (#link-check).
 *
 * Tobias 2026-09-29, two parts in his own words:
 *
 *  1. "Dadurch, dass wir jetzt zu viele Sachen machen mit nur einer URL, muss darunter alles
 *     conditional sein. Jeder Schritt." — A link is NOT a service of its own: two addresses on the
 *     same domain are ONE service (`checkout.stripe.com/abc` and `checkout.stripe.com/xyz`).
 *     Everything downstream (does it answer? may it be framed? can it prefill?) is therefore asked
 *     and stored ONCE PER DOMAIN — never once per link, and never as a running total of links.
 *
 *  2. "Nicht jedes Mal, wenn der Teilnehmer den Link benutzt. Sondern jedes Mal, wenn ein Admin
 *     einen neuen Link einfügt ins Backend des CTAs. Das ist das Erste, was man macht." — The check
 *     runs at INSERT time, from the console panel. It writes one row per domain into a list
 *     (domain, timestamp, result) so a host can look again without a fresh request, and where the
 *     address cannot carry the offer it hands him ONE sentence he can forward to his host.
 *
 *  3. "Mach es so in einem iFrame, dass man sehen kann, ob die Parameter ausgefüllt sind." — the
 *     prefill PREVIEW: the host's own link, test data appended, shown in a frame so HE confirms
 *     whether the fields fill. Which parameters are appended: the provider table
 *     (wi_agent_checkout_provider_table()) where a vendor documents it — and where nothing is
 *     documented, NOTHING is assumed: every parameter name WI itself already uses for registration
 *     data is tried, one at a time, and each try is a clickable address.
 *
 *     STANDARD, festgehalten 2026-09-30 (Tobias: "Senden und mit Screenshots gefüllte Felder
 *     belegen. Notieren und immer bei iframes so machen. Ich fühle, es geht nur optisch."):
 *     EIN Prefill-Parameter gilt erst als belegt, wenn ein Bild zeigt, dass das Feld IM ECHTEN
 *     RAHMEN gefüllt ist — die Adresse allein belegt nur, was gesendet wurde. Deshalb steht das
 *     Wort der Anrede im Test-Formular (unten: wi_cta_link_prefill_salutation_value()) und nicht
 *     nur im Satz daneben; deshalb zählt auch ein negatives Ergebnis als Ergebnis. Gemessen und
 *     belegt: plans/abnahme-beweise/2026-09-30-anrede-prefill/ · Wissens-Eintrag
 *     checkout-prefill-proof.
 *
 * Reuse, never a second opinion: provider detection and embeddability come from
 * inc/wi-agent-checkout-links.php (wi_agent_checkout_detect_provider(), wi_agent_checkout_analyze(),
 * wi_agent_checkout_probe_embeddable()) — the same functions the agent asks. What was missing and
 * lives here: a liveness answer, the domain-level record, the list, and the prefill preview.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option key: one row per domain, the last check result. */
const WI_CTA_LINK_CHECKS_OPTION = 'wi_cta_link_checks';

/** How many domains the list keeps (oldest fall out — a list, not a log). */
const WI_CTA_LINK_CHECKS_MAX = 50;

/** How many single-parameter tries the prefill preview offers (keeps the UI readable). */
const WI_CTA_LINK_PREFILL_MAX_TRIES = 40;

if ( ! function_exists( 'wi_cta_link_normalize_url' ) ) {
	/**
	 * Make a typed address one the probe can read. ONE implementation — the write path
	 * (WI_Capability_Kernel::commerce_normalize_url(), which wi_woo_cta_coupon_analyze_url()
	 * delegates to) is asked first, so analysis and write can never disagree about a scheme.
	 *
	 * @param string $url Raw value from a field.
	 * @return string
	 */
	function wi_cta_link_normalize_url( $url ) {
		if ( function_exists( 'wi_woo_cta_coupon_analyze_url' ) ) {
			return (string) wi_woo_cta_coupon_analyze_url( $url );
		}
		if ( class_exists( 'WI_Capability_Kernel' ) && method_exists( 'WI_Capability_Kernel', 'commerce_normalize_url' ) ) {
			return (string) WI_Capability_Kernel::commerce_normalize_url( $url );
		}
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		if ( ! preg_match( '#^[a-z][a-z0-9+.\-]*://#i', $url ) && false !== strpos( $url, '.' ) ) {
			$url = 'https://' . ltrim( $url, '/' );
		}
		return function_exists( 'esc_url_raw' ) ? (string) esc_url_raw( $url ) : $url;
	}
}

if ( ! function_exists( 'wi_cta_link_service_key' ) ) {
	/**
	 * THE domain reduction: the service key of an address — host incl. subdomain, lower case,
	 * without scheme, path, query or fragment. `https://checkout.stripe.com/pay/abc?x=1` and
	 * `http://checkout.stripe.com/other` both answer `checkout.stripe.com`.
	 *
	 * A non-default port stays part of the key (a staging shop on :8080 is a different service),
	 * 80/443 do not (they are the same service as the bare host).
	 *
	 * @param string $url URL (raw or normalized).
	 * @return string '' when there is no host to key on.
	 */
	function wi_cta_link_service_key( $url ) {
		$url = wi_cta_link_normalize_url( $url );
		if ( '' === $url || ! function_exists( 'wp_parse_url' ) ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) ) {
			return '';
		}
		$host = strtolower( trim( (string) $parts['host'], '.' ) );
		if ( '' === $host ) {
			return '';
		}
		if ( ! empty( $parts['port'] ) ) {
			$port = (int) $parts['port'];
			if ( 80 !== $port && 443 !== $port ) {
				$host .= ':' . $port;
			}
		}
		return $host;
	}
}

if ( ! function_exists( 'wi_cta_link_host_of' ) ) {
	/**
	 * The host of an address, without port — for naming a service in a sentence.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	function wi_cta_link_host_of( $url ) {
		$key = wi_cta_link_service_key( $url );
		if ( '' === $key ) {
			return '';
		}
		$host = preg_replace( '/:\d+$/', '', $key );
		return is_string( $host ) ? (string) $host : '';
	}
}

if ( ! function_exists( 'wi_cta_link_target_allowed' ) ) {
	/**
	 * SSRF guard for an outbound probe — same shape as wi_agent_checkout_probe_embeddable():
	 * only http(s), never loopback / private / link-local, and wp_http_validate_url() has the
	 * last word (it resolves the host).
	 *
	 * @param string $url Normalized URL.
	 * @return bool
	 */
	function wi_cta_link_target_allowed( $url ) {
		$url = (string) $url;
		if ( '' === $url || ! function_exists( 'wp_parse_url' ) ) {
			return false;
		}
		$parts  = wp_parse_url( $url );
		$scheme = isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return false;
		}
		$host = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
		if ( '' === $host || 'localhost' === $host || false !== strpos( $host, '.local' ) ) {
			return false;
		}
		if ( function_exists( 'filter_var' ) && filter_var( $host, FILTER_VALIDATE_IP )
			&& ! filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return false;
		}
		if ( function_exists( 'wp_http_validate_url' ) && ! wp_http_validate_url( $url ) ) {
			return false;
		}
		return true;
	}
}

if ( ! function_exists( 'wi_cta_link_host_resolves' ) ) {
	/**
	 * Does the domain name resolve at all? An address whose name does not exist cannot be reached
	 * by a participant either — that is a dead address, not a "we could not look" (Tobias: "Lebt
	 * der Endpunkt? (echte Seite vs 404/Fehlerseite)"). A=IPv4, AAAA=IPv6, so an IPv6-only host is
	 * not called dead by mistake.
	 *
	 * @param string $host Host name (no port).
	 * @return bool
	 */
	function wi_cta_link_host_resolves( $host ) {
		$host = strtolower( trim( (string) $host, '.' ) );
		if ( '' === $host ) {
			return false;
		}
		if ( function_exists( 'filter_var' ) && filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return true;
		}
		if ( function_exists( 'gethostbyname' ) ) {
			$ip = gethostbyname( $host );
			if ( is_string( $ip ) && '' !== $ip && $ip !== $host && filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				return true;
			}
		}
		if ( function_exists( 'dns_get_record' ) ) {
			$records = @dns_get_record( $host, DNS_A | DNS_AAAA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing DNS record is the answer we are asking for.
			if ( is_array( $records ) && ! empty( $records ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_cta_link_probe_liveness' ) ) {
	/**
	 * Does the endpoint still live? (Tobias: "Lebt der Endpunkt? (echte Seite vs 404/Fehlerseite)")
	 *
	 * One HEAD, and — because some hosts answer HEAD with 405 or not at all — one capped GET
	 * before anything is called dead, so "no answer" is a measured fact and not an artefact of
	 * the method. A framing header is read elsewhere (wi_agent_checkout_probe_embeddable()); this
	 * function only reports whether a page answers at all, and is cached per DOMAIN.
	 *
	 * @param string $url URL to probe.
	 * @return array{state:string,code:int,reason:string,checked:bool} state: alive|dead|unknown.
	 */
	function wi_cta_link_probe_liveness( $url ) {
		$unknown = array( 'state' => 'unknown', 'code' => 0, 'reason' => 'not checked', 'checked' => false );

		$url = wi_cta_link_normalize_url( $url );
		if ( '' === $url || ! function_exists( 'wp_safe_remote_head' ) ) {
			return $unknown;
		}
		$service = wi_cta_link_service_key( $url );
		if ( '' === $service ) {
			return $unknown;
		}
		if ( ! wi_cta_link_target_allowed( $url ) ) {
			// The guard refused it: a loopback/private name, or a port the safe request will not
			// touch. Being cautious is OUR reason, so the host must not read "your page is dead" —
			// and for a public name that simply does not exist, the honest answer IS "dead".
			if ( ! wi_cta_link_host_resolves( wi_cta_link_host_of( $url ) ) ) {
				$result = array(
					'state'   => 'dead',
					'code'    => 0,
					'reason'  => __( 'the domain does not resolve — this address does not exist (anymore)', 'webinar-ignition' ),
					'checked' => true,
				);
				set_transient( 'wi_cta_alive_' . md5( $service ), $result, 2 * HOUR_IN_SECONDS );
				return $result;
			}
			return array( 'state' => 'unknown', 'code' => 0, 'reason' => __( 'this address cannot be checked from here', 'webinar-ignition' ), 'checked' => true );
		}
		$cache_key = 'wi_cta_alive_' . md5( $service );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && isset( $cached['state'] ) ) {
			return $cached;
		}

		$args = array(
			'timeout'     => 8,
			'redirection' => 5,
			'user-agent'  => 'WebinarIgnition/1.0 (+checks whether an offer link still answers)',
			// A real CTA click comes from OUR page; without the referrer this measures a request
			// that never happens (same reasoning as the embeddability probe).
			'headers'     => array( 'Referer' => function_exists( 'home_url' ) ? home_url( '/' ) : '' ),
		);

		$res  = wp_safe_remote_head( $url, $args );
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		// A 404/410 is confirmed with a second, real GET before anything is called dead
		// (Tobias 2026-09-30: "A) und link ohne iframe direct im Browser prüfen"). Reason: measured
		// that day — the panel reported "answers with HTTP 404 — this page no longer exists" for a
		// Digistore24 order form that answers 200 in the browser, and ten direct probes (HEAD *and*
		// GET) right afterwards all said 200. A bot-protection hiccup must not become a sentence the
		// host reads about his own working checkout — and because the answer is cached per DOMAIN,
		// one such 404 would hide the preview of every link of that provider for two hours.
		if ( 0 === $code || 405 === $code || 501 === $code || 404 === $code || 410 === $code ) {
			$get = wp_safe_remote_get( $url, array_merge( $args, array( 'limit_response_size' => 51200 ) ) );
			if ( ! is_wp_error( $get ) ) {
				$code = (int) wp_remote_retrieve_response_code( $get );
			}
		}

		if ( 0 === $code ) {
			$result = array(
				'state'   => 'dead',
				'code'    => 0,
				'reason'  => __( 'does not answer at all', 'webinar-ignition' ),
				'checked' => true,
			);
			set_transient( $cache_key, $result, 2 * HOUR_IN_SECONDS );
			return $result;
		}
		if ( 404 === $code || 410 === $code ) {
			$result = array(
				'state'   => 'dead',
				'code'    => $code,
				/* translators: %d: HTTP status code */
				'reason'  => sprintf( __( 'answers with HTTP %d — this page no longer exists', 'webinar-ignition' ), $code ),
				'checked' => true,
			);
			set_transient( $cache_key, $result, 2 * HOUR_IN_SECONDS );
			return $result;
		}
		if ( $code >= 500 ) {
			$result = array(
				'state'   => 'unknown',
				'code'    => $code,
				/* translators: %d: HTTP status code */
				'reason'  => sprintf( __( 'answers with HTTP %d — the server is having trouble right now', 'webinar-ignition' ), $code ),
				'checked' => true,
			);
			// A 5xx is often over in minutes — retry sooner than an honest answer.
			set_transient( $cache_key, $result, 30 * MINUTE_IN_SECONDS );
			return $result;
		}
		$result = array(
			'state'   => 'alive',
			'code'    => $code,
			/* translators: %d: HTTP status code */
			'reason'  => sprintf( __( 'answers with HTTP %d', 'webinar-ignition' ), $code ),
			'checked' => true,
		);
		set_transient( $cache_key, $result, 12 * HOUR_IN_SECONDS );
		return $result;
	}
}

if ( ! function_exists( 'wi_cta_link_probe_embeddable' ) ) {
	/**
	 * May the address be shown in a frame? TWO sources, and the LIVE one wins.
	 *
	 *  1. The live probe (inc/wi-agent-checkout-links.php, cached per host): it reads
	 *     X-Frame-Options and the CSP frame-ancestors directive from a real answer. A live
	 *     'no' or 'yes' is the current finding and is returned unchanged — never overruled.
	 *  2. Only when the live probe says 'unknown' (nothing to read, e.g. "no framing headers
	 *     present") the PROVIDER TABLE (wi_agent_checkout_detect_provider) is asked as the
	 *     second source. This is the gap the Prüfer found (2026-10-02): elopage answers without
	 *     framing headers, so the live probe said 'unknown' and the host read "embedding not
	 *     confirmed" — although it was MEASURED on 2026-10-01 that the purchase cannot be
	 *     completed in a frame (session cookie p_user-session-id without SameSite=None; Secure).
	 *     The table already carries that measured 'no', so the same finding now reaches the
	 *     console.
	 *
	 * A table 'no' becomes 'no' WITH the table's own measured sentence (emb_reason). A table
	 * 'yes' is deliberately NOT promoted to 'yes': only a LIVE-proven 'yes' may recommend a
	 * frame (see wi_agent_checkout_analyze(), "Only a PROVEN 'yes' earns an iframe"). A vendor
	 * table entry is a claim about a provider, not a measurement of THIS address, so it can
	 * never justify putting the buyer in a frame — an unproven frame stays 'unknown' and keeps
	 * the button fallback. Missing provider row / table 'unknown' → 'unknown', exactly as before.
	 *
	 * @param string $url URL to probe.
	 * @return array{state:string,reason:string,checked:bool,source:string} source: live|provider_table.
	 */
	function wi_cta_link_probe_embeddable( $url ) {
		$probe = array( 'state' => 'unknown', 'reason' => 'not checked', 'checked' => false );
		if ( function_exists( 'wi_agent_checkout_probe_embeddable' ) ) {
			$live = wi_agent_checkout_probe_embeddable( $url );
			if ( is_array( $live ) && isset( $live['state'] ) ) {
				$probe = $live;
			}
		}
		$probe['source'] = 'live';

		// The live answer is the current finding — a 'no' (the address forbids the frame) and a
		// 'yes' both stay exactly what they are. Only "we could not see anything live" lets the
		// provider table speak.
		if ( 'unknown' !== (string) $probe['state'] ) {
			return $probe;
		}
		if ( ! function_exists( 'wi_agent_checkout_detect_provider' ) ) {
			return $probe;
		}
		$row = wi_agent_checkout_detect_provider( $url );
		if ( ! is_array( $row ) || ! isset( $row['embeddable'] ) || 'no' !== (string) $row['embeddable'] ) {
			return $probe;
		}

		// A measured reason is used verbatim (elopage names the session cookie); where the row
		// carries none, the same wording wi_agent_checkout_analyze() uses is kept.
		$reason = isset( $row['emb_reason'] ) ? trim( (string) $row['emb_reason'] ) : '';
		if ( '' === $reason ) {
			$label  = isset( $row['label'] ) ? (string) $row['label'] : '';
			$reason = trim( 'not confirmed live; ' . $label . ' ' . __( 'documentation says no', 'webinar-ignition' ) );
		}
		return array(
			'state'   => 'no',
			'reason'  => $reason,
			'checked' => true,
			'source'  => 'provider_table',
		);
	}
}

if ( ! function_exists( 'wi_cta_link_provider_of' ) ) {
	/**
	 * Which provider sits behind the address — from the shared provider table, never guessed.
	 *
	 * @param string $url URL.
	 * @return array{slug:string,label:string,is_checkout:bool,known:bool}
	 */
	function wi_cta_link_provider_of( $url ) {
		$out = array( 'slug' => '', 'label' => '', 'is_checkout' => false, 'known' => false );
		if ( ! function_exists( 'wi_agent_checkout_detect_provider' ) ) {
			return $out;
		}
		$row = wi_agent_checkout_detect_provider( $url );
		if ( ! is_array( $row ) ) {
			return $out;
		}
		$out['slug']        = isset( $row['slug'] ) ? (string) $row['slug'] : '';
		$out['label']       = isset( $row['label'] ) ? (string) $row['label'] : '';
		$out['is_checkout'] = ! empty( $row['is_checkout'] );
		$out['known']       = ( '' !== $out['slug'] );
		return $out;
	}
}

if ( ! function_exists( 'wi_cta_link_host_sentence' ) ) {
	/**
	 * THE one sentence a host can forward (Tobias: "Kein technisches Rauschen"). Plain words,
	 * no header names beyond what a host may quote, and only where there is something wrong.
	 *
	 * @param array $record Record from wi_cta_link_check_record().
	 * @return string '' when the address is fine.
	 */
	function wi_cta_link_host_sentence( $record ) {
		if ( ! is_array( $record ) || empty( $record['service'] ) ) {
			return '';
		}
		$service = (string) $record['service'];
		$url     = isset( $record['url'] ) ? (string) $record['url'] : '';
		$reason  = '';
		if ( ! empty( $record['alive_reason'] ) ) {
			$reason = (string) $record['alive_reason'];
		}

		if ( isset( $record['result'] ) && 'dead' === $record['result'] ) {
			return sprintf(
				/* translators: 1: domain, 2: what the check measured, 3: the address that was checked */
				__( 'The offer link %1$s does not work (%2$s). Please send this line to your host: "The page %3$s does not answer — please check whether it still exists and is reachable from the internet."', 'webinar-ignition' ),
				$service,
				$reason,
				$url
			);
		}
		if ( isset( $record['result'] ) && 'error' === $record['result'] ) {
			return sprintf(
				/* translators: 1: domain, 2: what the check measured, 3: the address that was checked */
				__( 'The offer link %1$s answers with an error right now (%2$s). Please send this line to your host: "The page %3$s returns a server error — please check it."', 'webinar-ignition' ),
				$service,
				$reason,
				$url
			);
		}
		if ( isset( $record['result'] ) && 'unchecked' === $record['result'] ) {
			return sprintf(
				/* translators: 1: domain, 2: the address that was checked */
				__( 'This address could not be checked from your website: %1$s. That is not proof of a fault — open the address once yourself and see whether it shows your offer.', 'webinar-ignition' ),
				$url
			);
		}
		if ( isset( $record['result'] ) && 'no_frame' === $record['result']
			&& isset( $record['embeddable_source'] ) && 'provider_table' === $record['embeddable_source'] ) {
			// The MEASURED case: the page itself would render, but the purchase cannot be
			// completed in a frame (elopage: session cookie without SameSite=None; Secure).
			// The live-framing sentence above would name the wrong cause, so this case gets its
			// own sentence — same outcome (button), but the truth about why.
			return sprintf(
				/* translators: 1: domain, 2: our own domain, 3: the address that was checked */
				__( 'This checkout works in a new tab, but it cannot be completed inside the webinar: %1$s (the provider\'s session cookie does not survive the frame). Please send this line to your host: "When %3$s is embedded in a frame for %2$s, its session cookie must be sent (SameSite=None; Secure)." Until then the offer appears as a button.', 'webinar-ignition' ),
				$service,
				(string) wp_parse_url( home_url(), PHP_URL_HOST ),
				$url
			);
		}
		if ( isset( $record['result'] ) && 'no_frame' === $record['result'] ) {
			return sprintf(
				/* translators: 1: domain, 2: our own domain, 3: what the check measured */
				__( 'This page does not allow being shown inside another site: %1$s. Please send this line to your host: "The page must allow being embedded in a frame for %2$s (%3$s)." Until then the offer appears as a button.', 'webinar-ignition' ),
				$service,
				(string) wp_parse_url( home_url(), PHP_URL_HOST ),
				isset( $record['embeddable_reason'] ) ? (string) $record['embeddable_reason'] : ''
			);
		}
		return '';
	}
}

if ( ! function_exists( 'wi_cta_link_check_record' ) ) {
	/**
	 * The full answer for ONE address, stored under its DOMAIN.
	 *
	 * Everything the host needs in a single call, in the order he asks it: does it answer (and with
	 * what), may it be framed, which provider is it, what does that mean for the offer, when was it
	 * checked. Nothing is guessed: an unproven frame stays 'unproven' and keeps the button fallback
	 * the builder already uses (see wi_agent_checkout_analyze()).
	 *
	 * @param string $url     The address the host pasted.
	 * @param array  $context Optional: route, campaign_id, source.
	 * @return array The record (also written into the list). 'ok' false when there is nothing to check.
	 */
	function wi_cta_link_check_record( $url, $context = array() ) {
		$raw     = trim( (string) $url );
		$url     = wi_cta_link_normalize_url( $raw );
		$service = wi_cta_link_service_key( $url );
		$now     = time();

		if ( '' === $service ) {
			return array(
				'ok'      => false,
				'service' => '',
				'url'     => $url,
				'reason'  => __( 'That is not an address with a domain name — there is nothing to check.', 'webinar-ignition' ),
			);
		}

		$live = wi_cta_link_probe_liveness( $url );
		$emb  = wi_cta_link_probe_embeddable( $url );
		$prov = wi_cta_link_provider_of( $url );

		$alive_state = isset( $live['state'] ) ? (string) $live['state'] : 'unknown';
		$emb_state   = isset( $emb['state'] ) ? (string) $emb['state'] : 'unknown';

		if ( 'alive' !== $alive_state ) {
			if ( 'unknown' === $alive_state ) {
				// A 5xx is the server saying something is wrong; no code at all means we could not
				// look (our own caution or a network hiccup) — that must never read as a fault of
				// the host's page.
				$result = ( (int) $live['code'] >= 500 ) ? 'error' : 'unchecked';
			} else {
				$result = 'dead';
			}
		} elseif ( 'no' === $emb_state ) {
			$result = 'no_frame';
		} elseif ( 'yes' === $emb_state ) {
			$result = 'ok';
		} else {
			$result = 'unproven';
		}

		$context = is_array( $context ) ? $context : array();

		$record = array(
			'ok'                => true,
			'service'           => $service,
			'host'              => wi_cta_link_host_of( $url ),
			'url'               => $url,
			'provider'          => $prov['slug'],
			'provider_label'    => $prov['label'],
			'is_checkout'       => (bool) $prov['is_checkout'],
			'known_provider'    => (bool) $prov['known'],
			'result'            => $result,
			'alive'             => $alive_state,
			'http_code'         => isset( $live['code'] ) ? (int) $live['code'] : 0,
			'alive_reason'      => isset( $live['reason'] ) ? (string) $live['reason'] : '',
			'embeddable'        => $emb_state,
			'embeddable_reason' => isset( $emb['reason'] ) ? (string) $emb['reason'] : '',
			// Which source decided the framing answer: 'live' (the address itself answered with
			// its headers) or 'provider_table' (a measured table entry, e.g. elopage's session
			// cookie). The console needs this to tell the host the REAL reason — "the address
			// forbids the frame" and "the purchase cannot be completed in a frame" are both 'no'
			// but must never be swapped (Prüfer-Fund 2026-10-02).
			'embeddable_source' => isset( $emb['source'] ) ? (string) $emb['source'] : 'live',
			'checked_at'        => $now,
			'route'             => isset( $context['route'] ) ? sanitize_key( (string) $context['route'] ) : '',
			'campaign'          => isset( $context['campaign_id'] ) ? absint( $context['campaign_id'] ) : 0,
			'source'            => isset( $context['source'] ) ? sanitize_key( (string) $context['source'] ) : '',
		);
		$record['host_sentence'] = wi_cta_link_host_sentence( $record );

		wi_cta_link_check_store( $record );

		return $record;
	}
}

if ( ! function_exists( 'wi_cta_link_check_store' ) ) {
	/**
	 * Write the record into the list — ONE row per domain. Two addresses of the same domain keep
	 * one row: the row remembers both addresses (so "checked once, two links" stays visible) and
	 * carries the newest result with its own timestamp.
	 *
	 * @param array $record Record from wi_cta_link_check_record().
	 * @return array The stored row.
	 */
	function wi_cta_link_check_store( $record ) {
		if ( ! is_array( $record ) || empty( $record['service'] ) ) {
			return array();
		}
		$service = (string) $record['service'];
		$list    = wi_cta_link_checks_option();

		$existing = isset( $list['services'][ $service ] ) && is_array( $list['services'][ $service ] )
			? $list['services'][ $service ]
			: array();
		$urls = isset( $existing['urls'] ) && is_array( $existing['urls'] ) ? $existing['urls'] : array();
		if ( ! empty( $record['url'] ) ) {
			// Newest first, capped — the row is a short memory of which links were seen on this
			// domain, not an archive.
			$urls = array( (string) $record['url'] => (int) $record['checked_at'] ) + $urls;
			if ( count( $urls ) > 10 ) {
				$urls = array_slice( $urls, 0, 10, true );
			}
		}
		$record['urls'] = $urls;

		$list['services'][ $service ] = $record;

		// Drop the oldest rows when the list grows past its cap (a list, not a log).
		if ( count( $list['services'] ) > WI_CTA_LINK_CHECKS_MAX ) {
			uasort(
				$list['services'],
				static function ( $a, $b ) {
					$a_ts = isset( $a['checked_at'] ) ? (int) $a['checked_at'] : 0;
					$b_ts = isset( $b['checked_at'] ) ? (int) $b['checked_at'] : 0;
					return $b_ts - $a_ts;
				}
			);
			$list['services'] = array_slice( $list['services'], 0, WI_CTA_LINK_CHECKS_MAX, true );
		}

		update_option( WI_CTA_LINK_CHECKS_OPTION, $list, false );

		return $record;
	}
}

if ( ! function_exists( 'wi_cta_link_checks_option' ) ) {
	/**
	 * The raw option behind the list.
	 *
	 * @return array{version:int,services:array}
	 */
	function wi_cta_link_checks_option() {
		$raw = get_option( WI_CTA_LINK_CHECKS_OPTION, array() );
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}
		if ( ! isset( $raw['services'] ) || ! is_array( $raw['services'] ) ) {
			$raw['services'] = array();
		}
		$raw['version'] = isset( $raw['version'] ) ? (int) $raw['version'] : 1;
		return $raw;
	}
}

if ( ! function_exists( 'wi_cta_link_checks_list' ) ) {
	/**
	 * The list as the console shows it: newest check first.
	 *
	 * @return array<int,array> Rows, each carrying its own 'service'.
	 */
	function wi_cta_link_checks_list() {
		$list = wi_cta_link_checks_option();
		$rows = array();
		foreach ( $list['services'] as $service => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$row['service'] = isset( $row['service'] ) && '' !== (string) $row['service'] ? (string) $row['service'] : (string) $service;
			$rows[]         = $row;
		}
		usort(
			$rows,
			static function ( $a, $b ) {
				$a_ts = isset( $a['checked_at'] ) ? (int) $a['checked_at'] : 0;
				$b_ts = isset( $b['checked_at'] ) ? (int) $b['checked_at'] : 0;
				return $b_ts - $a_ts;
			}
		);
		return $rows;
	}
}

if ( ! function_exists( 'wi_cta_link_checked_at_label' ) ) {
	/**
	 * When was it checked, in words (and with the exact time, so a host can trust it).
	 *
	 * @param array $record Record.
	 * @return string
	 */
	function wi_cta_link_checked_at_label( $record ) {
		$ts = is_array( $record ) && ! empty( $record['checked_at'] ) ? (int) $record['checked_at'] : 0;
		if ( $ts < 1 ) {
			return '';
		}
		$exact = function_exists( 'date_i18n' ) ? date_i18n( 'Y-m-d H:i', $ts ) : gmdate( 'Y-m-d H:i', $ts );
		$ago   = function_exists( 'human_time_diff' )
			/* translators: %s: human readable time difference */
			? sprintf( __( '%s ago', 'webinar-ignition' ), human_time_diff( $ts, time() ) )
			: '';
		return trim( $exact . ( '' !== $ago ? ' (' . $ago . ')' : '' ) );
	}
}

// ───────────────────────────────────────────────────────────────────────────────
// PREFILL PREVIEW — the host's own link, test data in it, shown in a frame.
// ───────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_cta_link_prefill_test_values' ) ) {
	/**
	 * The test identity that goes into the preview. Deliberately a reserved, public example
	 * domain: a preview must never look like a real customer's registration, and no real
	 * participant data is ever read for it.
	 *
	 * The SALUTATION is the one value that is NOT fixed here, because the word depends on the
	 * campaign (order-form language and the host's answer): wi_cta_link_prefill_plan() adds it
	 * with wi_cta_link_prefill_salutation_value(). A fixed word here would preview a checkout
	 * the host's participants never get.
	 *
	 * @return array
	 */
	function wi_cta_link_prefill_test_values() {
		return array(
			'email'      => 'wi.testkunde@example.com',
			'first_name' => 'Alex',
			'last_name'  => 'Testkunde',
			'full_name'  => 'Alex Testkunde',
			'phone'      => '+4915100000000',
		);
	}
}

if ( ! function_exists( 'wi_cta_link_prefill_param_candidates' ) ) {
	/**
	 * Every parameter name WI itself already accepts for registration data — NOT a guess about a
	 * provider. The list is WI's own long-standing set (see wi_apply_cta_lead_map_to_string() and
	 * wi_cta_replace_bare_url_placeholders() in inc/callback.php: email=EMAIL, name=FIRSTNAME,
	 * lastname=LASTNAME, user_email=EMAIL, user_firstname=FIRSTNAME, user_lastname=LASTNAME, …),
	 * plus the common spellings of the same field. Where a vendor documents nothing, these are
	 * TRIED ONE AT A TIME and the result is shown — assumed is nothing.
	 *
	 * First field wins a name (see wi_cta_link_prefill_plan()) — 'name' means first name in WI's
	 * own convention, so it is not handed to 'full_name' as well.
	 *
	 * @return array<string,array{label:string,params:string[]}>
	 */
	function wi_cta_link_prefill_param_candidates() {
		return array(
			'email'      => array(
				'label'  => __( 'E-mail', 'webinar-ignition' ),
				'params' => array( 'email', 'e', 'user_email', 'prefilled_email', 'e_mail', 'mail', 'customer_email', 'buyer_email', 'payer_email' ),
			),
			'first_name' => array(
				'label'  => __( 'First name', 'webinar-ignition' ),
				'params' => array( 'first_name', 'firstname', 'name', 'n', 'user_firstname', 'fname', 'vorname', 'given_name' ),
			),
			'last_name'  => array(
				'label'  => __( 'Last name', 'webinar-ignition' ),
				'params' => array( 'last_name', 'lastname', 'user_lastname', 'lname', 'nachname', 'surname', 'family_name' ),
			),
			'full_name'  => array(
				'label'  => __( 'Full name', 'webinar-ignition' ),
				'params' => array( 'full_name', 'fullname', 'kunde' ),
			),
			// The phone WI holds from the registration form ({PHONENUM}). Added 2026-09-30 so the
			// preview shows the same thing the delivered CTA now does: Digistore24 documents
			// `phone_no` and ThriveCart `customer_contactno`, and where nothing is documented the
			// names are still only TRIED one at a time and the result is shown.
			'phone'      => array(
				'label'  => __( 'Phone', 'webinar-ignition' ),
				'params' => array( 'phone', 'phone_no', 'telephone', 'tel', 'customer_contactno', 'contactno', 'telefon' ),
			),
		);
	}
}

if ( ! function_exists( 'wi_cta_link_prefill_documented_map' ) ) {
	/**
	 * The provider's OWN documented parameters, straight from the shared provider table — the
	 * only place a parameter is "belegt". Empty means: nothing is documented for this provider.
	 *
	 * @param string $url URL (or any address of the provider).
	 * @return array<string,string> canonical field => parameter name ('' = none)
	 */
	function wi_cta_link_prefill_documented_map( $url ) {
		if ( ! function_exists( 'wi_agent_checkout_detect_provider' ) ) {
			return array();
		}
		$row = wi_agent_checkout_detect_provider( $url );
		if ( ! is_array( $row ) || empty( $row['prefill'] ) || ! is_array( $row['prefill'] ) ) {
			return array();
		}
		$map = array();
		foreach ( $row['prefill'] as $canonical => $param ) {
			$param = (string) $param;
			if ( '' !== $param ) {
				$map[ (string) $canonical ] = $param;
			}
		}
		return $map;
	}
}

if ( ! function_exists( 'wi_cta_link_prefill_append' ) ) {
	/**
	 * Put parameters (with REAL test values) onto a URL for the preview only. Values are
	 * percent-encoded, the fragment survives, and an existing parameter of the query is NOT
	 * overwritten — the preview then shows the address as the host wrote it, plus what is new.
	 *
	 * Deliberately NOT wi_agent_checkout_build_url(): that one writes {PLACEHOLDERS} for a real
	 * CTA and must never write a test value into a live link. This one is preview-only.
	 *
	 * @param string $url    Address.
	 * @param array  $params parameter name => raw value.
	 * @return string
	 */
	function wi_cta_link_prefill_append( $url, $params ) {
		$url = trim( (string) $url );
		if ( '' === $url || ! is_array( $params ) || empty( $params ) ) {
			return $url;
		}

		$fragment = '';
		$hash_pos = strpos( $url, '#' );
		if ( false !== $hash_pos ) {
			$fragment = substr( $url, $hash_pos );
			$url      = substr( $url, 0, $hash_pos );
		}

		$existing  = array();
		$q_pos     = strpos( $url, '?' );
		$has_query = ( false !== $q_pos );
		if ( $has_query && function_exists( 'wp_parse_str' ) ) {
			wp_parse_str( substr( $url, $q_pos + 1 ), $existing );
		}

		$additions = array();
		foreach ( $params as $key => $value ) {
			$key = (string) $key;
			// Same "never duplicate" rule as wi_agent_checkout_build_url(), bracketed vendor names included.
			$already = function_exists( 'wi_agent_checkout_param_present' )
				? wi_agent_checkout_param_present( $key, $existing )
				: array_key_exists( $key, $existing );
			if ( '' === $key || $already ) {
				continue;
			}
			$additions[] = rawurlencode( $key ) . '=' . rawurlencode( (string) $value );
		}
		if ( empty( $additions ) ) {
			return $url . $fragment;
		}

		if ( ! $has_query ) {
			$glue = '?';
		} elseif ( '?' === substr( $url, -1 ) || '&' === substr( $url, -1 ) ) {
			$glue = '';
		} else {
			$glue = '&';
		}

		return $url . $glue . implode( '&', $additions ) . $fragment;
	}
}

if ( ! function_exists( 'wi_cta_link_prefill_salutation_value' ) ) {
	/**
	 * The salutation WORD the preview has to try — or '' when the preview must append none.
	 *
	 * Why this exists (Tobias 2026-09-30, "es geht nur optisch"): a value the preview never
	 * sends can never be seen in the frame, and then the panel says "the checkout gets Herr"
	 * next to a frame that shows an empty Anrede field. The frame is the proof — so the word
	 * that really goes out for THIS campaign belongs in the test address.
	 *
	 * The order is the delivery's own order of truth, so the preview can never tell a
	 * different story than the participant's checkout:
	 *   1. What this campaign really sends (the report read its own registrations).
	 *   2. The host's answer for this campaign ('none' = nothing, and then nothing is previewed
	 *      either — an honest empty frame beats a promise).
	 *   3. The mapper's own default for a plain "Herr"/"Mr" registration — the test identity is
	 *      male ("Alex"), so the male word is what it would really get.
	 * An order-form language the provider does not document answers '' at every step (see
	 * inc/wi-checkout-salutation.php) — the preview then appends nothing, exactly like the
	 * delivered link.
	 *
	 * @param array $report Result of wi_cta_link_salutation_report().
	 * @return string
	 */
	function wi_cta_link_prefill_salutation_value( $report ) {
		if ( ! is_array( $report ) || empty( $report['supported'] ) ) {
			return '';
		}
		if ( ! empty( $report['value'] ) ) {
			return (string) $report['value'];
		}
		$choice = isset( $report['choice'] ) ? strtolower( trim( (string) $report['choice'] ) ) : '';
		if ( 'none' === $choice ) {
			return '';
		}
		if ( '' === $choice ) {
			$choice = 'male';
		}
		$language = isset( $report['language_raw'] ) ? (string) $report['language_raw'] : '';
		if ( ! function_exists( 'wi_checkout_salutation_choice_value' ) ) {
			return '';
		}
		return (string) wi_checkout_salutation_choice_value( $choice, $language );
	}
}

if ( ! function_exists( 'wi_cta_link_prefill_plan' ) ) {
	/**
	 * WHICH parameters the preview appends, and on what basis:
	 *
	 *  - 'documented'   the provider table names them for this host (wi_agent_checkout_provider_table()).
	 *                   That is the only case WI *knows*.
	 *  - 'wi_convention' nothing is documented, so WI does NOT assume: the names WI itself already
	 *                   uses for registration data are tried — first as the three WI uses in its own
	 *                   examples (email / name / lastname), then EVERY single candidate one at a
	 *                   time, each as its own address, so the host sees which name fills the field.
	 *
	 * @param string $url Address the host pasted.
	 * @param int    $campaign_id Campaign id (for the salutation the host decides on).
	 * @return array{ok:bool,source:string,url:string,params:array,tries:array,all_url:string}
	 */
	function wi_cta_link_prefill_plan( $url, $campaign_id = 0 ) {
		$url = wi_cta_link_normalize_url( $url );
		$out = array(
			'ok'        => false,
			'source'    => '',
			'url'       => '',
			'params'    => array(),
			'tries'     => array(),
			'all_url'   => '',
			'test'      => array(),
			// #salutation (2026-09-30): which value the checkout gets for the salutation, and
			// the question the host answers where the free text cannot be translated. Absent
			// (= 'supported' => false) for every provider that documents no such field.
			'salutation' => array( 'supported' => false ),
		);
		if ( '' === $url || '' === wi_cta_link_service_key( $url ) ) {
			return $out;
		}
		$out['ok']         = true;
		$out['test']       = wi_cta_link_prefill_test_values();
		$out['salutation'] = wi_cta_link_salutation_report( $url, (int) $campaign_id );

		// #salutation-preview (2026-09-30): the salutation goes INTO the test address, with the
		// word this campaign really sends. Without it the frame could never show the Anrede —
		// and a prefill the frame cannot show counts as unproven (Tobias: "es geht nur optisch").
		$wi_preview_salutation = wi_cta_link_prefill_salutation_value( $out['salutation'] );
		if ( '' !== $wi_preview_salutation ) {
			$out['test']['salutation'] = $wi_preview_salutation;
		}

		$test      = $out['test'];
		$canonical = wi_cta_link_prefill_param_candidates();
		$documented = wi_cta_link_prefill_documented_map( $url );

		if ( ! empty( $documented ) ) {
			$params = array();
			foreach ( $documented as $field => $param ) {
				if ( ! isset( $test[ $field ] ) ) {
					continue;
				}
				$params[ (string) $param ] = (string) $test[ $field ];
			}
			$out['source']  = 'documented';
			$out['params']  = $params;
			$out['url']     = wi_cta_link_prefill_append( $url, $params );
			$out['all_url'] = $out['url'];
			return $out;
		}

		// Nothing documented: WI's own three names for the first look …
		$wi_names = array();
		foreach ( array( 'email', 'first_name', 'last_name' ) as $field ) {
			if ( ! isset( $canonical[ $field ]['params'][0], $test[ $field ] ) ) {
				continue;
			}
			$wi_names[ (string) $canonical[ $field ]['params'][0] ] = (string) $test[ $field ];
		}
		$out['source']  = 'wi_convention';
		$out['params']  = $wi_names;
		$out['url']     = wi_cta_link_prefill_append( $url, $wi_names );

		// … and then every single candidate, one per address, so nothing stays untried.
		$tries = array();
		foreach ( $canonical as $field => $meta ) {
			if ( ! isset( $test[ $field ] ) ) {
				continue;
			}
			foreach ( $meta['params'] as $param ) {
				if ( count( $tries ) >= WI_CTA_LINK_PREFILL_MAX_TRIES ) {
					break 2;
				}
				$tries[] = array(
					'field' => (string) $field,
					'label' => (string) $meta['label'],
					'param' => (string) $param,
					'value' => (string) $test[ $field ],
					'url'   => wi_cta_link_prefill_append( $url, array( (string) $param => (string) $test[ $field ] ) ),
				);
			}
		}
		$out['tries'] = $tries;

		$all = array();
		foreach ( $canonical as $field => $meta ) {
			if ( ! isset( $test[ $field ] ) ) {
				continue;
			}
			foreach ( $meta['params'] as $param ) {
				if ( ! isset( $all[ $param ] ) ) {
					$all[ (string) $param ] = (string) $test[ $field ];
				}
			}
		}
		$out['all_url'] = wi_cta_link_prefill_append( $url, $all );

		return $out;
	}
}

// ───────────────────────────────────────────────────────────────────────────────
// The campaign's own offer links — the pre-flight reads them from here, not from a guess.
// ───────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_cta_link_salutation_example' ) ) {
	/**
	 * The salutation as it really stands in this campaign's registrations — for the host's
	 * question ("this entry is …"), so the question is about his own form and his own people,
	 * never about an invented sample.
	 *
	 * WHICH entry: the newest one that the checkout CANNOT translate (that is the one needing
	 * his decision) — and when every entry is translatable, the newest entry of all, so the
	 * console still says what will really happen. Both are real registrations of this campaign;
	 * nothing is made up. '' when no registration carries a salutation at all.
	 *
	 * Read-only, bounded (the newest 50 registration forms of this campaign), and it never
	 * leaves the console: the value is shown to the admin who owns it.
	 *
	 * @param int    $campaign_id Campaign id.
	 * @param string $language    Campaign language (decides what counts as translatable).
	 * @return string
	 */
	function wi_cta_link_salutation_example( $campaign_id, $language = '' ) {
		global $wpdb;
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id < 1 || ! is_object( $wpdb ) ) {
			return '';
		}
		// Read the salutation the campaign's registrations really carry. The registration form
		// lives in the lead meta as `wiRegForm` (or `wiRegForm_<campaign>`); a value that cannot
		// be read at all simply contributes nothing — never a guess.
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT lm.meta_value FROM {$wpdb->prefix}webinarignition_leadmeta lm"
				. " INNER JOIN {$wpdb->prefix}webinarignition_leads l ON l.ID = lm.lead_id"
				. ' WHERE l.app_id = %s AND lm.meta_key LIKE %s ORDER BY l.ID DESC LIMIT 50',
				(string) $campaign_id,
				'wiRegForm%'
			)
		);
		if ( ! is_array( $rows ) ) {
			return '';
		}
		$newest = '';
		foreach ( $rows as $value ) {
			$data = maybe_unserialize( $value );
			if ( ! is_array( $data ) ) {
				$data = json_decode( (string) $value, true );
			}
			if ( ! is_array( $data ) || ! isset( $data['optSalutation'] ) ) {
				continue;
			}
			$salutation = $data['optSalutation'];
			if ( is_array( $salutation ) && isset( $salutation['value'] ) ) {
				$salutation = $salutation['value'];
			}
			if ( ! is_scalar( $salutation ) ) {
				continue;
			}
			$salutation = trim( (string) $salutation );
			if ( '' === $salutation ) {
				continue;
			}
			if ( '' === $newest ) {
				$newest = $salutation;
			}
			// The newest entry that needs the host's decision wins — that is what the question
			// is about. Everything else is already translated by the mapper itself.
			if ( function_exists( 'wi_checkout_salutation_resolve' ) ) {
				$report = wi_checkout_salutation_resolve( $salutation, $language, '' );
				if ( isset( $report['state'] ) && 'question' === $report['state'] ) {
					return $salutation;
				}
			}
		}
		return $newest;
	}
}

if ( ! function_exists( 'wi_cta_link_salutation_report' ) ) {
	/**
	 * WHAT THE CHECKOUT WILL DO WITH THE SALUTATION — and what the host still has to decide.
	 *
	 * Only a provider whose own documentation names a salutation parameter is reported at all
	 * (today: Digistore24 → `salutation`; see the provider table in
	 * inc/wi-agent-checkout-links.php). Every other provider answers `supported: false` and the
	 * console says nothing about a field that does not exist there — nothing is appended to a
	 * provider that documents none, and no sentence is spent on it either.
	 *
	 * The mapping itself (onto the checkout's own value M/F, and the honest EMPTY when a value cannot
	 * be translated) lives in inc/wi-checkout-salutation.php — the same file the delivery uses,
	 * so the console and the participant's order form can never tell two different stories.
	 *
	 * @param string $url         The checkout address the host pasted.
	 * @param int    $campaign_id Campaign id.
	 * @return array
	 */
	function wi_cta_link_salutation_report( $url, $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		$out         = array(
			'supported'    => false,
			'param'        => '',
			'provider'     => '',
			'language'     => '',
			'language_raw' => '',
			'example'      => '',
			'choice'       => '',
			'state'        => 'unsupported',
			'reason'       => 'unsupported',
			'value'        => '',
			'question'     => '',
			'choices'      => array(),
			'doc'          => '',
		);
		if ( ! function_exists( 'wi_agent_checkout_detect_provider' ) || ! function_exists( 'wi_checkout_salutation_resolve' ) ) {
			return $out;
		}
		$row = wi_agent_checkout_detect_provider( $url );
		if ( ! is_array( $row ) || empty( $row['prefill']['salutation'] ) ) {
			return $out;
		}

		$language = '';
		if ( $campaign_id > 0 && class_exists( 'WebinarignitionManager' )
			&& method_exists( 'WebinarignitionManager', 'webinarignition_get_webinar_data' ) ) {
			$campaign = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
			if ( is_object( $campaign ) && ! empty( $campaign->webinar_lang ) ) {
				$language = (string) $campaign->webinar_lang;
			}
		}

		$example = ( $campaign_id > 0 ) ? wi_cta_link_salutation_example( $campaign_id, $language ) : '';
		$choice  = ( $campaign_id > 0 && function_exists( 'wi_checkout_salutation_choice_get' ) )
			? wi_checkout_salutation_choice_get( $campaign_id )
			: '';
		$report  = wi_checkout_salutation_resolve( $example, $language, $choice );

		$out['supported']    = true;
		$out['param']        = (string) $row['prefill']['salutation'];
		$out['provider']     = isset( $row['label'] ) ? (string) $row['label'] : '';
		$out['language']     = isset( $report['language'] ) ? (string) $report['language'] : '';
		$out['language_raw'] = $language;
		$out['example']      = $example;
		$out['choice']       = $choice;
		$out['value']        = isset( $report['value'] ) ? (string) $report['value'] : '';
		$out['question']     = isset( $report['question'] ) ? (string) $report['question'] : '';
		$out['choices']      = ( isset( $report['choices'] ) && is_array( $report['choices'] ) ) ? $report['choices'] : array();
		$out['doc']          = isset( $row['prefill_doc'] ) ? (string) $row['prefill_doc'] : '';
		$out['reason']       = isset( $report['reason'] ) ? (string) $report['reason'] : 'unknown';
		$out['state']        = isset( $report['state'] ) ? (string) $report['state'] : 'empty';

		// No registration carries one (yet): say the RULE and offer the same choice, so the host
		// can answer before the first participant arrives — instead of a question about nothing.
		if ( 'empty' === $out['state'] ) {
			$out['state']    = 'no_example';
			$out['question'] = __( 'Your form lets the salutation be typed freely, and the checkout knows only Herr/Mr and Frau/Ms. WebinarIgnition translates "Herr"/"Frau" by itself — anything else stays empty unless you say what should stand there.', 'webinar-ignition' );
			$out['choices']  = array(
				'male'   => __( 'Herr / Mr', 'webinar-ignition' ),
				'female' => __( 'Frau / Ms', 'webinar-ignition' ),
				'none'   => __( 'Nothing — leave the field to the buyer', 'webinar-ignition' ),
			);
		}

		return $out;
	}
}

if ( ! function_exists( 'wi_cta_link_campaign_urls' ) ) {
	/**
	 * Every address this campaign really offers with: the commerce preset the CTA writer stored,
	 * each CTA slot's button link, and every http(s) address inside a slot's HTML (an embedded
	 * checkout / booking form). Normalized, de-duplicated by DOMAIN (a link is not a service),
	 * our own site dropped (it cannot be dead or un-framable for ourselves in a way this would
	 * help), and capped so one pre-flight run stays bounded.
	 *
	 * @param object $webinar_data Campaign.
	 * @param int    $max          Maximum number of domains to hand back.
	 * @return string[] One representative address per domain.
	 */
	function wi_cta_link_campaign_urls( $webinar_data, $max = 5 ) {
		$raw = array();

		if ( is_object( $webinar_data ) && ! empty( $webinar_data->wi_commerce_url ) ) {
			$raw[] = (string) $webinar_data->wi_commerce_url;
		}
		if ( is_object( $webinar_data ) && ! empty( $webinar_data->live_ctas ) && is_array( $webinar_data->live_ctas ) ) {
			foreach ( $webinar_data->live_ctas as $slot ) {
				if ( ! is_array( $slot ) ) {
					continue;
				}
				if ( ! empty( $slot['button_url'] ) ) {
					$raw[] = (string) $slot['button_url'];
				}
				foreach ( array( 'response', 'showHTML' ) as $field ) {
					if ( empty( $slot[ $field ] ) ) {
						continue;
					}
					$matches = array();
					if ( preg_match_all( '#https?://[^\s"\'<>\)\]]+#i', (string) $slot[ $field ], $matches ) && ! empty( $matches[0] ) ) {
						foreach ( $matches[0] as $found ) {
							$raw[] = (string) $found;
						}
					}
				}
			}
		}

		$own_host = function_exists( 'wp_parse_url' ) ? strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) : '';
		$by_domain = array();
		foreach ( $raw as $candidate ) {
			$candidate = wi_cta_link_normalize_url( rtrim( (string) $candidate, '.,;:!?)' ) );
			$service   = wi_cta_link_service_key( $candidate );
			if ( '' === $service ) {
				continue;
			}
			if ( '' !== $own_host && ( $service === $own_host || wi_cta_link_host_of( $candidate ) === $own_host ) ) {
				continue;
			}
			if ( isset( $by_domain[ $service ] ) ) {
				continue;
			}
			$by_domain[ $service ] = $candidate;
		}

		return array_slice( array_values( $by_domain ), 0, max( 1, (int) $max ) );
	}
}

// ───────────────────────────────────────────────────────────────────────────────
// AJAX — the panel's "check THIS address now" (runs at insert time, not at click time).
// ───────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_cta_link_check_ajax_guard' ) ) {
	/**
	 * Same gate as the console panel it serves: an administrator with the console nonce. Reuses
	 * the panel's guard where it exists so there is exactly one rule.
	 *
	 * @return void
	 */
	function wi_cta_link_check_ajax_guard() {
		if ( function_exists( 'wi_woo_cta_coupon_ajax_guard' ) ) {
			wi_woo_cta_coupon_ajax_guard();
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
		}
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['nonce'] ) ) : '';
		if ( ! function_exists( 'wp_verify_nonce' ) || ! wp_verify_nonce( $nonce, 'webinarignition_ajax_nonce' ) ) {
			wp_send_json_error( array( 'message' => 'Invalid security token' ), 403 );
		}
	}
}

if ( ! function_exists( 'wi_cta_link_probe_is_woo' ) ) {
	/**
	 * Läuft auf dieser Adresse WooCommerce? — 'yes' | 'no' | 'unknown'.
	 *
	 * Warum nicht die Anbieter-Tabelle: die kennt NAMHAFTE Anbieter (Digistore, Freemius, Stripe …)
	 * und erkennt einen gewöhnlichen WooCommerce-Shop NICHT. Gemessen 2026-10-17:
	 * `wi_agent_checkout_detect_provider('https://demo.webinarignition.com/checkout/?add-to-cart=296')`
	 * liefert NULL — der Demo-Shop ist ein ganz normaler WooCommerce-Shop ohne Marken-Eintrag.
	 * Deshalb wird hier die Seite selbst angesehen (ein GET, 8 s, dieselbe SSRF-Prüfung wie die
	 * Lebendigkeits-Prüfung) und nach den Spuren gesucht, die WooCommerce auf jeder Seite
	 * hinterlässt: die Body-Klasse `woocommerce`, die Plugin-Pfade, `wc-block-`, die Warenkorb-
	 * Adressen. Kein Marker, keine Antwort — dann 'unknown' und nicht 'no': eine Seite, die uns
	 * nicht antwortet, ist kein Beweis gegen WooCommerce.
	 *
	 * Das Ergebnis liegt 2 Stunden je Host im Cache (dieselbe Dauer wie die Lebendigkeits-Prüfung):
	 * der Host tippt die Adresse, das Panel fragt mehrfach — ein Shop wird nicht bei jedem
	 * Tastendruck angesehen.
	 *
	 * @param string $url Die Adresse.
	 * @return string 'yes' oder 'no' oder 'unknown'.
	 */
	function wi_cta_link_probe_is_woo( $url ) {
		$url = wi_cta_link_normalize_url( (string) $url );
		$key = wi_cta_link_service_key( $url );
		if ( '' === $key ) {
			return 'unknown';
		}
		$cache_key = 'wi_cta_woo_' . md5( $key );
		$cached    = get_transient( $cache_key );
		if ( is_string( $cached ) && in_array( $cached, array( 'yes', 'no', 'unknown' ), true ) ) {
			return $cached;
		}
		if ( ! function_exists( 'wp_safe_remote_get' ) || ! wi_cta_link_target_allowed( $url ) ) {
			return 'unknown';
		}
		$res = wp_safe_remote_get(
			$url,
			array(
				'timeout'     => 8,
				'redirection' => 5,
				'user-agent'  => 'WebinarIgnition/1.0 (+checks which shop system an offer link uses)',
				'headers'     => array( 'Referer' => function_exists( 'home_url' ) ? home_url( '/' ) : '' ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return 'unknown'; // nicht erreichbar ist kein Nein.
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( $code < 200 || $code >= 400 ) {
			return 'unknown';
		}
		$body = strtolower( (string) wp_remote_retrieve_body( $res ) );
		if ( '' === $body ) {
			return 'unknown';
		}
		$markers = array( 'wp-content/plugins/woocommerce', 'class="woocommerce', ' woocommerce ', 'wc-block-', 'wc-ajax', 'woocommerce-page', 'wc_payment_method' );
		$state   = 'no';
		foreach ( $markers as $needle ) {
			if ( false !== strpos( $body, $needle ) ) {
				$state = 'yes';
				break;
			}
		}
		set_transient( $cache_key, $state, 2 * HOUR_IN_SECONDS );
		return $state;
	}
}

if ( ! function_exists( 'wi_cta_link_site_kind' ) ) {
	/**
	 * Was für eine Seite ist das? — die eine Antwort, mit der die Kassen-Fragen anfangen.
	 *
	 * Tobias 2026-10-17: „wo ist dein Onlineshop oder was wirst du integrieren — ach das ist ja
	 * gar kein WooCommerce, okay dann machen wir das. Ach das ist ja WooCommerce auf derselben
	 * Seite … Ach das ist ja WooCommerce auf einer anderen Seite. Das fängt alles mit der URL an.
	 * Wo ist dein Shop? … Stück für Stück, alles per Condition. Musst du nicht alles sofort
	 * anzeigen."
	 *
	 * Bis hierher hat der Host die Weggabelung SELBST gewählt (Radioknopf `wiwcc-route`), obwohl
	 * die Antwort an der Adresse hängt. Diese Funktion liest sie aus der Adresse — einmal, für
	 * jede Tür (Mini/Backend/MCP), weil sie im Kernel-Teil der Link-Prüfung steht und nicht in
	 * einer Oberfläche.
	 *
	 * Drei Antworten, und jede hat eine eigene Begründung:
	 *
	 *   own      — dieselbe Seite (oder eine Unterdomain davon). Der beste Weg: die Kasse steht
	 *              direkt im Raum (inc/wi-woo-same-page.php). Die Regel ist dieselbe wie bei
	 *              #kein-fremder-rahmen: eine Unterdomain gehört weiter zur selben Seite, weil
	 *              die Cookies derselben Seite gehören.
	 *   other    — eine ANDERE Seite, die wie WooCommerce aussieht (die Anbieter-Erkennung kennt
	 *              den Shop an seinen Adressen). Dort wird gekauft, und WI muss auch dort
	 *              installiert und mit dieser Seite gepaart sein, damit der Verkauf zurückgemeldet
	 *              werden kann — deshalb steht `wi_there` dabei.
	 *   external — alles andere: ein fremder Anbieter oder ein blanker Link (Digistore, Freemius,
	 *              Stripe, elopage …). Kein WooCommerce, keine Produktsuche auf dieser Seite.
	 *
	 * `wi_there` ist bewusst nur 'yes' oder 'unknown' und nie 'no': von hier aus kann man nicht
	 * beweisen, dass auf der anderen Seite NICHTS läuft — nur, dass die Adresse die gepaarte ist.
	 * Ein „no" wäre geraten, und geraten wird hier nicht.
	 *
	 * @param string $url Die Adresse, die der Host eingetragen hat.
	 * @return array{kind:string,host:string,woo_here:bool,same_site:bool,wi_there:string,sentence:string}
	 */
	function wi_cta_link_site_kind( $url ) {
		$out = array(
			'kind'      => 'external',
			'host'      => '',
			'woo_here'  => false,
			'same_site' => false,
			'wi_there'  => 'unknown',
			'sentence'  => '',
		);
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return $out;
		}
		$host = strtolower( (string) wi_cta_link_host_of( $url ) );
		$out['host'] = $host;

		$own_host  = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		$own_base  = preg_replace( '/^www\./', '', $own_host );
		$host_base = preg_replace( '/^www\./', '', $host );
		$same_site = ( '' !== $own_base && '' !== $host_base ) && (
			$host_base === $own_base
			|| substr( $host_base, - ( strlen( $own_base ) + 1 ) ) === '.' . $own_base
		);
		$out['same_site'] = $same_site;

		// Ist das ein WooCommerce-Shop? Erst die Anbieter-Tabelle (kennt Namens-Anbieter), dann die
		// Seite selbst (inc/wi-cta-link-checks.php, wi_cta_link_probe_is_woo()) — ein gewöhnlicher
		// WooCommerce-Shop steht in KEINER Anbieter-Tabelle, gemessen 2026-10-17 am Demo-Shop.
		$row    = function_exists( 'wi_agent_checkout_detect_provider' ) ? wi_agent_checkout_detect_provider( $url ) : null;
		$is_woo = is_array( $row ) && isset( $row['slug'] ) && 'woo' === (string) $row['slug'];
		$probe  = 'no';
		if ( ! $is_woo ) {
			$probe  = wi_cta_link_probe_is_woo( $url );
			$is_woo = ( 'yes' === $probe );
		}
		$out['woo_here'] = $same_site && $is_woo;

		if ( $same_site ) {
			$out['kind'] = 'own';
			$out['sentence'] = __( 'WooCommerce on this site — the checkout stands directly in the room.', 'webinar-ignition' );
			return $out;
		}

		// Ein NAMHAFTER Anbieter (Digistore, Freemius, Stripe, elopage …) ist die dritte Antwort und
		// braucht keine Seiten-Prüfung: die Tabelle kennt ihn, „kein WooCommerce" ist damit belegt
		// statt geraten — und ein Anbieter, der uns nicht antwortet, wird nicht zum Fragezeichen.
		if ( ! $is_woo && is_array( $row ) && ! empty( $row['slug'] ) ) {
			$out['kind']     = 'external';
			$out['provider'] = (string) $row['slug'];
			/* translators: %s: the provider's name, e.g. Digistore24. */
			$out['sentence'] = sprintf( __( '%s — an external provider; the address goes into the offer unchanged.', 'webinar-ignition' ), (string) $row['label'] );
			return $out;
		}

		if ( $is_woo ) {
			$out['kind'] = 'other';
			// Gepaart? Nur dann weiß WI, wohin der Verkauf gemeldet wird. Die Adresse der
			// gepaarten Seite steht in WI_BRIDGE_SHOP_URL bzw. der Option (inc/wi-bridge.php).
			$paired = function_exists( 'wi_bridge_origin_shop' ) ? wi_bridge_origin_shop() : '';
			if ( '' !== $paired && strtolower( (string) wp_parse_url( $paired, PHP_URL_HOST ) ) === $host ) {
				$out['wi_there'] = 'yes';
				$out['sentence'] = sprintf(
					/* translators: %s: the shop's host. */
					__( 'WooCommerce on another site (%s) — the purchase happens there, and this site is paired with it, so the sale comes back.', 'webinar-ignition' ),
					$host
				);
			} else {
				$out['sentence'] = sprintf(
					/* translators: %s: the shop's host. */
					__( 'WooCommerce on another site (%s) — the purchase happens there. WebinarIgnition has to be installed and paired on that site as well, otherwise the sale cannot be reported back.', 'webinar-ignition' ),
					$host
				);
			}
			return $out;
		}

		if ( 'unknown' === $probe ) {
			// Die Seite hat uns nicht geantwortet. „Kein WooCommerce" wäre dann geraten — also sagt
			// WI das ehrlich und lässt die Wahl beim Host (die Oberfläche setzt dann nichts selbst).
			$out['kind']     = 'unknown';
			$out['sentence'] = __( 'This address did not answer, so the shop system could not be determined. Please pick the way yourself below.', 'webinar-ignition' );
			return $out;
		}

		$out['kind']     = 'external';
		$out['sentence'] = __( 'No WooCommerce found — an external provider or a plain link (Digistore, Freemius, Stripe …).', 'webinar-ignition' );
		return $out;
	}
}

if ( ! function_exists( 'wi_cta_link_check_ajax' ) ) {
	/**
	 * AJAX: check one address (wp_ajax_wi_cta_link_check). Answers with the record, the one
	 * sentence for the host, the prefill preview plan and the refreshed list. Read-only with
	 * respect to the campaign — the only thing it writes is the check list.
	 *
	 * @return void
	 */
	function wi_cta_link_check_ajax() {
		wi_cta_link_check_ajax_guard();

		$url         = isset( $_POST['url'] ) ? trim( (string) wp_unslash( $_POST['url'] ) ) : '';
		$route       = isset( $_POST['route'] ) ? sanitize_key( wp_unslash( (string) $_POST['route'] ) ) : '';
		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( wp_unslash( (string) $_POST['campaign_id'] ) ) : 0;

		if ( '' === $url ) {
			wp_send_json_error( array( 'message' => 'Missing url' ), 400 );
		}

		// The list carries its own timestamp per row — the console shows it without a second call.
		$list = wi_cta_link_checks_list();
		foreach ( $list as $index => $row ) {
			$list[ $index ]['checked_at_label'] = wi_cta_link_checked_at_label( $row );
		}

		// #site-kind (2026-10-17): DIE Antwort, mit der die Fragen anfangen. Sie steht in BEIDEN
		// Zweigen dieser Antwort (eigene Seite und alles andere), damit die Oberfläche den Weg nie
		// selbst raten muss und nie ein „unknown" zwischen zwei Wegen stehen lässt.
		$wi_site_kind = wi_cta_link_site_kind( $url );

		// An address on THIS site is no foreign service: it is reachable for our own participants
		// by definition, and the console only offers the field for a shop/provider elsewhere. So
		// nothing is checked and nothing is written into the list — otherwise every host who opens
		// way ③ would push his own domain into a list meant for the addresses he really depends on.
		$own_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( '' !== $own_host && wi_cta_link_host_of( $url ) === $own_host ) {
			wp_send_json_success(
				array(
					'skip'          => 'own_site',
					'site_kind'     => $wi_site_kind,
					'kind'          => (string) $wi_site_kind['kind'],
					'kind_sentence' => (string) $wi_site_kind['sentence'],
					'list'          => $list,
				)
			);
		}

		$record  = wi_cta_link_check_record(
			$url,
			array(
				'route'       => $route,
				'campaign_id' => $campaign_id,
				'source'      => 'panel',
			)
		);
		$record['checked_at_label'] = wi_cta_link_checked_at_label( $record );

		// … and the list is read AFTER the check, so this very result stands in it with its time.
		$list = wi_cta_link_checks_list();
		foreach ( $list as $index => $row ) {
			$list[ $index ]['checked_at_label'] = wi_cta_link_checked_at_label( $row );
		}

		wp_send_json_success(
			array(
				'record'        => $record,
				'host_sentence' => isset( $record['host_sentence'] ) ? (string) $record['host_sentence'] : '',
				'site_kind'     => $wi_site_kind,
				'kind'          => (string) $wi_site_kind['kind'],
				'kind_sentence' => (string) $wi_site_kind['sentence'],
				'prefill'       => wi_cta_link_prefill_plan( $url, $campaign_id ),
				'list'          => $list,
			)
		);
	}
}
add_action( 'wp_ajax_wi_cta_link_check', 'wi_cta_link_check_ajax' );

// ───────────────────────────────────────────────────────────────────────────────
// AJAX — the host's own answer to the salutation question. He decides; nothing is assumed.
// ───────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_cta_link_salutation_ajax' ) ) {
	/**
	 * AJAX: store the host's answer for ONE campaign (wp_ajax_wi_cta_link_salutation).
	 *
	 * The answer is a decision about HIS form, so it is stored once per campaign
	 * (wi_checkout_salutation_choice_set()) and read back at delivery — the participant's
	 * order form then carries exactly what the host said, and nothing at all while he has not
	 * answered. Same guard as the other console handlers; the answer is the ONLY thing written.
	 *
	 * @return void
	 */
	function wi_cta_link_salutation_ajax() {
		wi_cta_link_check_ajax_guard();

		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( wp_unslash( (string) $_POST['campaign_id'] ) ) : 0;
		$url         = isset( $_POST['url'] ) ? trim( (string) wp_unslash( $_POST['url'] ) ) : '';
		$choice      = isset( $_POST['choice'] ) ? sanitize_key( wp_unslash( (string) $_POST['choice'] ) ) : '';

		if ( $campaign_id < 1 ) {
			wp_send_json_error( array( 'message' => 'Missing campaign' ), 400 );
		}
		if ( ! in_array( $choice, array( 'male', 'female', 'none', '' ), true ) ) {
			wp_send_json_error( array( 'message' => 'Unknown answer' ), 400 );
		}
		if ( ! function_exists( 'wi_checkout_salutation_choice_set' ) ) {
			wp_send_json_error( array( 'message' => 'Unavailable' ), 501 );
		}

		wi_checkout_salutation_choice_set( $campaign_id, $choice );

		wp_send_json_success(
			array(
				'choice'     => ( function_exists( 'wi_checkout_salutation_choice_get' ) ) ? wi_checkout_salutation_choice_get( $campaign_id ) : '',
				'salutation' => ( '' !== $url && function_exists( 'wi_cta_link_salutation_report' ) )
					? wi_cta_link_salutation_report( $url, $campaign_id )
					: array( 'supported' => false ),
			)
		);
	}
}
add_action( 'wp_ajax_wi_cta_link_salutation', 'wi_cta_link_salutation_ajax' );

// ───────────────────────────────────────────────────────────────────────────────
// Der Demo-Kauf-Schalter (Panel). Er schreibt EIN Feld der Kampagne — dieselbe Tür wie
// wi_cta_link_salutation_ajax: admin, Nonce, Kampagnen-ID. Die Wirkung (keine Mail, kein Umsatz)
// steckt in inc/wi-demo-purchase.php; hier wird nur umgeschaltet.
// ───────────────────────────────────────────────────────────────────────────────
if ( ! function_exists( 'wi_cta_demo_toggle_ajax' ) ) {
	/**
	 * AJAX: Demo-Kauf für EINE Kampagne an/aus (wp_ajax_wi_cta_demo_toggle).
	 *
	 * @return void
	 */
	function wi_cta_demo_toggle_ajax() {
		wi_cta_link_check_ajax_guard();
		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( wp_unslash( (string) $_POST['campaign_id'] ) ) : 0;
		$on          = isset( $_POST['on'] ) ? ( '1' === (string) wp_unslash( $_POST['on'] ) ) : false;
		if ( $campaign_id < 1 ) {
			wp_send_json_error( array( 'message' => 'Missing campaign' ), 400 );
		}
		$campaign = get_option( 'webinarignition_campaign_' . $campaign_id );
		if ( ! is_object( $campaign ) ) {
			wp_send_json_error( array( 'message' => 'Campaign not found' ), 404 );
		}
		$campaign->wi_commerce_demo = $on ? 'on' : 'off';
		update_option( 'webinarignition_campaign_' . $campaign_id, $campaign );
		// Prüfer-Fund 5 (Runde 3): melden, was WIRKLICH gespeichert ist — nicht, was gewollt war.
		$saved     = get_option( 'webinarignition_campaign_' . $campaign_id );
		$saved_val = ( is_object( $saved ) && isset( $saved->wi_commerce_demo ) ) ? (string) $saved->wi_commerce_demo : 'off';
		// Die CTA-Antworten dieser Kampagne werden gecacht; nach dem Umschalten darf kein alter
		// Stand (mit oder ohne Demo-Knopf) mehr ausgeliefert werden.
		// Prüfer-Fund 7 (2026-10-17): `wi_invalidate_cta_poll_response_cache()` löscht NUR Zeilen in
		// wp_options — die CTA-Antwort liegt aber im Objekt-Cache (Redis). Deshalb wird der Cache der
		// Antwort jetzt direkt über seinen eigenen Schlüssel geleert (dieselbe Funktion, die die
		// Auslieferung benutzt), plus der Poll-Cache des Raums.
		if ( function_exists( 'wi_get_live_ctas_shared_cache_key' ) ) {
			// Prüfer-Fund 1 (Runde 2): die Funktion verlangt ZWEI Argumente
			// ($webinar_id, $toggle_revision). Mit einem starb der Haken mit ArgumentCountError —
			// mitten nach dem Speichern, also sah der Host „Fehler", obwohl geschaltet war.
			$revision  = (int) get_option( 'webinarignition_cta_toggle_revision_' . $campaign_id, 0 );
			$cache_key = wi_get_live_ctas_shared_cache_key( $campaign_id, $revision );
			if ( is_string( $cache_key ) && '' !== $cache_key ) {
				delete_transient( $cache_key );
			}
		}
		if ( function_exists( 'wi_invalidate_cta_poll_response_cache' ) ) {
			wi_invalidate_cta_poll_response_cache( $campaign_id );
		}
		if ( function_exists( 'wi_wi_cache_delete_prefix' ) ) {
			wi_wi_cache_delete_prefix( 'wi_cta_shared_' . $campaign_id );
		}
		wp_send_json_success( array( 'demo' => $saved_val ) );
	}
}
add_action( 'wp_ajax_wi_cta_demo_toggle', 'wi_cta_demo_toggle_ajax' );
