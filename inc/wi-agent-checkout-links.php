<?php
/**
 * WI Agent — Checkout link knowledge + probe layer (#P122).
 *
 * Before WI promises anything about a host's checkout link, it must know four things:
 * is this actually a checkout link and from which provider, can the URL be embedded in
 * an iframe (X-Frame-Options / CSP frame-ancestors), does the provider document a way to
 * prefill name/e-mail via URL parameters, and does the current licence allow prefilling
 * (Plus). This file owns that knowledge and the live embeddability probe; callers
 * (inc/wi-agent-chat.php, inc/wi-capability-kernel.php) only ever ask it — never guess or
 * append parameters on their own.
 *
 * Provider table keys 'digistore', 'woo' and 'url' intentionally match the long-standing
 * commerce-frame provider enum used elsewhere (WI_Capability_Kernel::sanitize_commerce_frame())
 * so wi_agent_checkout_build_url() resolves correctly when called with that same tag.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_agent_checkout_provider_table' ) ) {
	/**
	 * Known checkout / booking providers: how to recognise them, whether they are a paid
	 * checkout at all, and — only where a vendor documents it — which URL parameters
	 * prefill the buyer's name/e-mail. An empty 'prefill' array is a correct, honest
	 * answer ("this provider does not document that") — never guessed.
	 *
	 * @return array<string,array{
	 *   label:string,
	 *   hosts:string[],
	 *   is_checkout:bool,
	 *   prefill:array<string,string>,
	 *   prefill_doc:string,
	 *   embeddable:string
	 * }>
	 */
	function wi_agent_checkout_provider_table() {
		static $table = null;
		if ( null !== $table ) {
			return $table;
		}

		$table = array(
			// Legacy commerce-frame tag 'digistore' (WI_Capability_Kernel) — keep this key.
			'digistore'           => array(
				'label'       => 'Digistore24',
				'hosts'       => array( 'digistore24.com', 'checkout-ds24.com', 'digistore.com' ),
				'is_checkout' => true,
				'prefill'     => array(
					'email'      => 'email',
					'first_name' => 'first_name',
					'last_name'  => 'last_name',
				),
				// source: https://help.digistore24.com/hc/en-us/articles/23640618463633-Pre-fill-order-form-with-GET-parameters
				'prefill_doc' => 'https://help.digistore24.com/hc/en-us/articles/23640618463633-Pre-fill-order-form-with-GET-parameters',
				'embeddable'  => 'unknown',
			),
			'freemius'            => array(
				'label'       => 'Freemius Checkout',
				'hosts'       => array( 'checkout.freemius.com' ),
				'is_checkout' => true,
				'prefill'     => array(
					'email'      => 'user_email',
					'first_name' => 'user_firstname',
					'last_name'  => 'user_lastname',
				),
				// source: https://freemius.com/help/documentation/checkout/integration/freemius-checkout-buy-button/
				'prefill_doc' => 'https://freemius.com/help/documentation/checkout/integration/freemius-checkout-buy-button/',
				'embeddable'  => 'unknown',
			),
			'stripe_payment_link' => array(
				'label'       => 'Stripe Payment Link',
				'hosts'       => array( 'buy.stripe.com' ),
				'is_checkout' => true,
				'prefill'     => array(
					'email' => 'prefilled_email',
				),
				// source: https://docs.stripe.com/payment-links/url-parameters
				'prefill_doc' => 'https://docs.stripe.com/payment-links/url-parameters',
				'embeddable'  => 'unknown',
			),
			'calendly'            => array(
				'label'       => 'Calendly',
				'hosts'       => array( 'calendly.com' ),
				'is_checkout' => false,
				'prefill'     => array(
					'email'      => 'email',
					'first_name' => 'first_name',
					'last_name'  => 'last_name',
					'full_name'  => 'name',
				),
				// source: https://calendly.com/help/how-to-pre-fill-invitee-information-in-your-calendly-link
				'prefill_doc' => 'https://calendly.com/help/how-to-pre-fill-invitee-information-in-your-calendly-link',
				'embeddable'  => 'unknown',
			),
			'copecart'            => array(
				'label'       => 'CopeCart',
				'hosts'       => array( 'copecart.com' ),
				'is_checkout' => true,
				'prefill'     => array(), // not verified — no documented prefill params found.
				'prefill_doc' => '',
				'embeddable'  => 'unknown',
			),
			'elopage'             => array(
				'label'       => 'elopage',
				'hosts'       => array( 'elopage.com' ),
				'is_checkout' => true,
				'prefill'     => array(), // not verified — no documented prefill params found.
				'prefill_doc' => '',
				'embeddable'  => 'unknown',
			),
			'thrivecart'          => array(
				'label'       => 'ThriveCart',
				'hosts'       => array( 'thrivecart.com' ),
				'is_checkout' => true,
				'prefill'     => array(), // not verified — no documented prefill params found.
				'prefill_doc' => '',
				'embeddable'  => 'unknown',
			),
			'paypal'              => array(
				'label'       => 'PayPal',
				'hosts'       => array( 'paypal.com', 'paypal.me' ),
				'is_checkout' => true,
				'prefill'     => array(), // not verified — no documented prefill params found.
				'prefill_doc' => '',
				'embeddable'  => 'unknown',
			),
			// Legacy commerce-frame tag 'woo' — WooCommerce checkout lives on the host's own
			// domain, so it is never matched by host detection (empty 'hosts'); this key only
			// exists so wi_agent_checkout_build_url( $url, 'woo', … ) resolves to "no params".
			'woo'                 => array(
				'label'       => 'WooCommerce',
				'hosts'       => array(),
				'is_checkout' => true,
				'prefill'     => array(), // depends entirely on the host's own site/extensions.
				'prefill_doc' => '',
				'embeddable'  => 'unknown',
			),
			// Legacy commerce-frame tag 'url' — host gave a link with no recognised provider.
			// Never matched by host detection; exists only so build_url() has a safe,
			// never-add-params resolution path for this tag.
			'url'                 => array(
				'label'       => 'Unrecognised link',
				'hosts'       => array(),
				'is_checkout' => false,
				'prefill'     => array(),
				'prefill_doc' => '',
				'embeddable'  => 'unknown',
			),
		);

		return $table;
	}
}

if ( ! function_exists( 'wi_agent_checkout_detect_provider' ) ) {
	/**
	 * Identify the provider behind a URL by its host, using wi_agent_checkout_provider_table().
	 *
	 * @param string $url URL to inspect.
	 * @return array|null Provider table row plus 'slug', or null when no known host matches.
	 */
	function wi_agent_checkout_detect_provider( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return null;
		}
		$parts = wp_parse_url( $url );
		$host  = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
		if ( '' === $host ) {
			return null;
		}
		foreach ( wi_agent_checkout_provider_table() as $slug => $row ) {
			if ( empty( $row['hosts'] ) || ! is_array( $row['hosts'] ) ) {
				continue;
			}
			foreach ( $row['hosts'] as $needle ) {
				$needle = strtolower( (string) $needle );
				if ( '' !== $needle && false !== strpos( $host, $needle ) ) {
					$row['slug'] = (string) $slug;
					return $row;
				}
			}
		}
		return null;
	}
}

if ( ! function_exists( 'wi_agent_checkout_looks_like_checkout_url' ) ) {
	/**
	 * Cheap, no-HTTP check: does this look like a checkout (or at least a commerce) link?
	 * Known providers answer from the table; unknown hosts fall back to a weak keyword scan
	 * so the agent still asks the live embeddability question, but never claims to *know*
	 * the provider when it does not.
	 *
	 * @param string $url URL to inspect.
	 * @return bool
	 */
	function wi_agent_checkout_looks_like_checkout_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return false;
		}
		$row = wi_agent_checkout_detect_provider( $url );
		if ( is_array( $row ) ) {
			return ! empty( $row['is_checkout'] );
		}
		$parts = wp_parse_url( $url );
		$host  = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
		$path  = isset( $parts['path'] ) ? strtolower( (string) $parts['path'] ) : '';
		if ( '' === $host ) {
			return false;
		}
		foreach ( array( 'checkout', 'buy', 'cart', 'order', 'payment' ) as $signal ) {
			if ( false !== strpos( $host, $signal ) || false !== strpos( $path, $signal ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_agent_checkout_prefill_allowed' ) ) {
	/**
	 * Licence gate: prefilling checkout URLs with the participant's name/e-mail is a Plus
	 * feature (same helper as unlimited 100ms — Plus, Plus VIP, trial). Missing helper (e.g.
	 * an unexpected build) means "promise nothing".
	 *
	 * @return bool
	 */
	function wi_agent_checkout_prefill_allowed() {
		if ( ! function_exists( 'wi_license_has_unlimited_100ms' ) ) {
			return false;
		}
		return (bool) wi_license_has_unlimited_100ms();
	}
}

if ( ! function_exists( 'wi_agent_checkout_probe_embeddable' ) ) {
	/**
	 * Live check whether a URL can be framed: reads X-Frame-Options and the CSP
	 * frame-ancestors directive from a real HTTP response. Same SSRF guard pattern as
	 * wi_agent_fetch_url_text() in inc/wi-agent-chat.php. Result is cached per host so a
	 * chat turn never triggers a fresh outbound request for a URL already checked.
	 *
	 * Vendor-documented fallbacks (provider table 'embeddable') are applied by
	 * wi_agent_checkout_analyze(), not here — this function only reports what the live
	 * response actually said.
	 *
	 * @param string $url URL to probe.
	 * @return array{state:string,reason:string,checked:bool} state is 'yes'|'no'|'unknown'.
	 */
	function wi_agent_checkout_probe_embeddable( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url || ! function_exists( 'wp_http_validate_url' ) ) {
			return array( 'state' => 'unknown', 'reason' => 'no URL to check', 'checked' => false );
		}
		$parts  = wp_parse_url( $url );
		$scheme = isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return array( 'state' => 'unknown', 'reason' => 'not an http(s) URL', 'checked' => false );
		}
		$host = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
		if ( '' === $host || 'localhost' === $host || false !== strpos( $host, '.local' ) ) {
			return array( 'state' => 'unknown', 'reason' => 'blocked host', 'checked' => false );
		}
		// Reject literal private / loopback / link-local addresses outright.
		if ( filter_var( $host, FILTER_VALIDATE_IP ) && ! filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return array( 'state' => 'unknown', 'reason' => 'blocked host', 'checked' => false );
		}
		// wp_http_validate_url blocks loopback/private hosts by resolving them.
		if ( ! wp_http_validate_url( $url ) ) {
			return array( 'state' => 'unknown', 'reason' => 'blocked host', 'checked' => false );
		}

		$cache_key = 'wi_ck_frame_' . md5( $host );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && isset( $cached['state'] ) ) {
			return $cached;
		}

		$args = array(
			'timeout'     => 8,
			'redirection' => 3,
			'user-agent'  => 'WebinarIgnition-Agent/1.0 (+checks whether a checkout page allows framing)',
		);

		$res      = wp_safe_remote_head( $url, $args );
		$head_xfo = is_wp_error( $res ) ? '' : trim( (string) wp_remote_retrieve_header( $res, 'x-frame-options' ) );
		$head_csp = is_wp_error( $res ) ? '' : trim( (string) wp_remote_retrieve_header( $res, 'content-security-policy' ) );
		if ( is_wp_error( $res ) || ( '' === $head_xfo && '' === $head_csp ) ) {
			// Some hosts do not answer HEAD at all, and others answer it without the framing
			// headers they do send on a real GET (a bare 405 carries no CSP). Retry once with a
			// capped GET so "no header" is a measured fact, not an artefact of the method used.
			$get = wp_safe_remote_get( $url, array_merge( $args, array( 'limit_response_size' => 65536 ) ) );
			if ( ! is_wp_error( $get ) ) {
				$res = $get;
			}
		}
		if ( is_wp_error( $res ) ) {
			$result = array( 'state' => 'unknown', 'reason' => 'page did not answer', 'checked' => true );
			set_transient( $cache_key, $result, 10 * MINUTE_IN_SECONDS );
			return $result;
		}
		// A framing header is a real answer even on a non-2xx response (e.g. a checkout
		// page that 404s a made-up product id can still send its real CSP/X-Frame-Options).
		// Do not discard headers just because the status code is not success.

		$xfo = strtolower( trim( (string) wp_remote_retrieve_header( $res, 'x-frame-options' ) ) );
		if ( '' !== $xfo ) {
			if ( false !== strpos( $xfo, 'allowall' ) ) {
				$result = array( 'state' => 'yes', 'reason' => 'X-Frame-Options: ' . $xfo, 'checked' => true );
				set_transient( $cache_key, $result, 12 * HOUR_IN_SECONDS );
				return $result;
			}
			if ( false !== strpos( $xfo, 'deny' ) || false !== strpos( $xfo, 'sameorigin' ) ) {
				$result = array( 'state' => 'no', 'reason' => 'X-Frame-Options: ' . $xfo, 'checked' => true );
				set_transient( $cache_key, $result, 12 * HOUR_IN_SECONDS );
				return $result;
			}
			// Unrecognised X-Frame-Options value — fall through to the CSP check below.
		}

		$csp = (string) wp_remote_retrieve_header( $res, 'content-security-policy' );
		if ( '' !== $csp && preg_match( '/frame-ancestors\s*([^;]*)/i', $csp, $m ) ) {
			$directive = strtolower( trim( (string) $m[1] ) );
			if ( '' !== $directive ) {
				if ( false !== strpos( $directive, 'none' ) ) {
					$result = array( 'state' => 'no', 'reason' => 'CSP frame-ancestors: ' . $directive, 'checked' => true );
				} elseif ( false !== strpos( $directive, '*' ) ) {
					$result = array( 'state' => 'yes', 'reason' => 'CSP frame-ancestors: ' . $directive, 'checked' => true );
				} else {
					$result = array( 'state' => 'no', 'reason' => 'CSP frame-ancestors does not list our origin: ' . $directive, 'checked' => true );
				}
				set_transient( $cache_key, $result, 12 * HOUR_IN_SECONDS );
				return $result;
			}
		}

		$result = array( 'state' => 'unknown', 'reason' => 'no framing headers present', 'checked' => true );
		set_transient( $cache_key, $result, 12 * HOUR_IN_SECONDS );
		return $result;
	}
}

if ( ! function_exists( 'wi_agent_checkout_build_url' ) ) {
	/**
	 * Append the provider's documented prefill parameters (WI placeholders, not real
	 * values) to a checkout URL — or return it unchanged. Never overwrites or duplicates a
	 * parameter the host already put in the URL himself, never invents a parameter name for
	 * an unknown/undocumented provider, and never runs the result through esc_url() (that
	 * would strip the {…} placeholders).
	 *
	 * @param string $url           Original checkout URL.
	 * @param string $provider_slug Provider table key (see wi_agent_checkout_provider_table()).
	 * @param bool   $with_prefill  Whether to add prefill parameters at all.
	 * @return string
	 */
	function wi_agent_checkout_build_url( $url, $provider_slug, $with_prefill ) {
		$url = trim( (string) $url );
		if ( '' === $url || ! $with_prefill ) {
			return $url;
		}
		$table = wi_agent_checkout_provider_table();
		if ( ! isset( $table[ $provider_slug ]['prefill'] ) || empty( $table[ $provider_slug ]['prefill'] ) ) {
			return $url;
		}
		$prefill_map = $table[ $provider_slug ]['prefill'];

		$placeholders = array(
			'email'      => '{EMAIL}',
			'first_name' => '{FIRSTNAME}',
			'last_name'  => '{LASTNAME}',
			'full_name'  => '{FULLNAME}',
		);

		$fragment = '';
		$hash_pos = strpos( $url, '#' );
		if ( false !== $hash_pos ) {
			$fragment = substr( $url, $hash_pos );
			$url      = substr( $url, 0, $hash_pos );
		}

		$existing = array();
		$q_pos    = strpos( $url, '?' );
		if ( false !== $q_pos ) {
			wp_parse_str( substr( $url, $q_pos + 1 ), $existing );
		}

		$additions = array();
		foreach ( $prefill_map as $canonical => $provider_param ) {
			if ( ! isset( $placeholders[ $canonical ] ) ) {
				continue;
			}
			$provider_param = (string) $provider_param;
			// Host already has this exact param (his own value, or his own placeholder) — never overwrite, never duplicate.
			if ( '' === $provider_param || array_key_exists( $provider_param, $existing ) ) {
				continue;
			}
			$additions[] = rawurlencode( $provider_param ) . '=' . $placeholders[ $canonical ];
		}

		if ( empty( $additions ) ) {
			return $url . $fragment;
		}

		if ( false === $q_pos ) {
			$glue = '?';
		} elseif ( '?' === substr( $url, -1 ) || '&' === substr( $url, -1 ) ) {
			$glue = '';
		} else {
			$glue = '&';
		}

		return $url . $glue . implode( '&', $additions ) . $fragment;
	}
}

if ( ! function_exists( 'wi_agent_checkout_analyze' ) ) {
	/**
	 * The full honest picture for one URL: provider, whether it is a checkout at all,
	 * live embeddability, documented prefill support, licence gate, which prefill params
	 * the host already covered himself, and whether an iframe or a plain button is the
	 * right call. Nothing here is guessed — unknown stays 'unknown', unsupported stays
	 * unsupported.
	 *
	 * @param string $url URL to analyze.
	 * @return array{
	 *   ok:bool, url:string, provider:string, provider_label:string,
	 *   is_checkout:bool, known:bool,
	 *   embeddable:string, embeddable_reason:string,
	 *   prefill_supported:bool, prefill_params:array, prefill_doc:string,
	 *   prefill_allowed_by_license:bool,
	 *   host_params_present:string[],
	 *   recommend:string
	 * }
	 */
	function wi_agent_checkout_analyze( $url ) {
		$url = trim( (string) $url );
		$out = array(
			'ok'                          => false,
			'url'                         => $url,
			'provider'                    => '',
			'provider_label'              => '',
			'is_checkout'                 => false,
			'known'                       => false,
			'embeddable'                  => 'unknown',
			'embeddable_reason'           => '',
			'prefill_supported'           => false,
			'prefill_params'              => array(),
			'prefill_doc'                 => '',
			'prefill_allowed_by_license'  => wi_agent_checkout_prefill_allowed(),
			'host_params_present'         => array(),
			'recommend'                   => 'button',
		);

		if ( '' === $url ) {
			return $out;
		}
		$parts = wp_parse_url( $url );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return $out;
		}
		$out['ok'] = true;

		$row = wi_agent_checkout_detect_provider( $url );
		if ( is_array( $row ) ) {
			$out['known']             = true;
			$out['provider']          = isset( $row['slug'] ) ? (string) $row['slug'] : '';
			$out['provider_label']    = isset( $row['label'] ) ? (string) $row['label'] : '';
			$out['is_checkout']       = ! empty( $row['is_checkout'] );
			$out['prefill_params']    = ( isset( $row['prefill'] ) && is_array( $row['prefill'] ) ) ? $row['prefill'] : array();
			$out['prefill_doc']       = isset( $row['prefill_doc'] ) ? (string) $row['prefill_doc'] : '';
			$out['prefill_supported'] = ! empty( $out['prefill_params'] );
		} else {
			$out['is_checkout'] = wi_agent_checkout_looks_like_checkout_url( $url );
		}

		$probe      = wi_agent_checkout_probe_embeddable( $url );
		$embeddable = isset( $probe['state'] ) ? (string) $probe['state'] : 'unknown';
		$reason     = isset( $probe['reason'] ) ? (string) $probe['reason'] : '';
		if ( 'unknown' === $embeddable && is_array( $row ) && isset( $row['embeddable'] ) && 'unknown' !== $row['embeddable'] ) {
			$embeddable = (string) $row['embeddable'];
			$reason     = 'not confirmed live; ' . $out['provider_label'] . ' documentation says ' . $embeddable;
		}
		$out['embeddable']        = $embeddable;
		$out['embeddable_reason'] = $reason;

		if ( ! empty( $out['prefill_params'] ) && ! empty( $parts['query'] ) ) {
			$existing = array();
			wp_parse_str( (string) $parts['query'], $existing );
			foreach ( $out['prefill_params'] as $canonical => $provider_param ) {
				if ( array_key_exists( (string) $provider_param, $existing ) ) {
					$out['host_params_present'][] = (string) $canonical;
				}
			}
		}

		// Only a PROVEN 'yes' earns an iframe. Measured 2026-07-29 on staging: a Stripe
		// payment link and an ordinary page both came back 'unknown' ("no framing headers
		// present" / "page did not answer") and were still recommended as an iframe —
		// which is the exact failure this whole file exists to prevent, in the plan's own
		// words: a frame that stays empty for the participant, at the moment he wants to
		// pay. 'unknown' is not permission; a plain button always renders, so an unproven
		// URL falls back to it. Nothing is taken away — the CTA still appears, as a link.
		$out['recommend'] = ( 'yes' === $out['embeddable'] ) ? 'iframe' : 'button';

		return $out;
	}
}
