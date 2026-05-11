<?php
/**
 * WebinarIgnition — Short-lived webinar access cookie.
 *
 * Provides an OPT-IN alternative to the "create WP subscriber + wp_set_auth_cookie()"
 * auto-login path in inc/Functions/extra_functions.php:webinarignition_auto_login_cb().
 *
 * WHY: The legacy flow has two downsides documented in docs/pre-release-autoqa-run.md:
 *   1. Every public registrant gets a WP user account — bloats wp_users + privacy overhead.
 *   2. In the SAME browser an admin session can be hijacked by a visitor registration
 *      (auto-login fires wp_set_auth_cookie on the public side).
 *
 * WHAT: This file adds a signed, HttpOnly, short-lived cookie that ONLY carries the
 * lead_id + webinar_id of the current registrant. Access to the webinar page itself
 * is still gated by the `?lid=<hash>` URL parameter — the cookie is only used to
 * populate display data (name / email) for video SDK / CTA integrations that
 * previously relied on wp_get_current_user(). Nothing in this file changes
 * `is_user_logged_in()` / capability checks.
 *
 * GDPR: The cookie is a strictly functional session token (not tracking); it stores
 * only IDs + a MAC signature, expires in 24h, and is cleared on lead-logout. Under
 * GDPR/ePrivacy such cookies are exempt from prior consent (Art. 5(3) ePrivacy).
 *
 * @package WebinarIgnition
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WI_WEBINAR_COOKIE_TTL' ) ) {
	// 24h — long enough to survive a broadcast, short enough that theft is low-risk.
	define( 'WI_WEBINAR_COOKIE_TTL', 24 * HOUR_IN_SECONDS );
}

if ( ! defined( 'WI_WEBINAR_COOKIE_NAME' ) ) {
	define( 'WI_WEBINAR_COOKIE_NAME', 'wi_wcx' );
}

if ( ! function_exists( 'wi_webinar_cookie_is_enabled' ) ) {
	/**
	 * Is the cookie-based participant session enabled for this install?
	 *
	 * Default ON — recommended. Disable only if a downstream integration *requires*
	 * that each registrant becomes a real WP subscriber (legacy behavior). Override
	 * via Settings → General or the `webinarignition_use_webinar_cookie` filter.
	 *
	 * @return bool
	 */
	function wi_webinar_cookie_is_enabled() {
		$opt = absint( get_option( 'webinarignition_use_webinar_cookie', 1 ) );
		return (bool) apply_filters( 'webinarignition_use_webinar_cookie', 1 === $opt );
	}
}

if ( ! function_exists( 'wi_webinar_cookie_key' ) ) {
	/**
	 * Returns the HMAC secret used to sign the cookie payload.
	 *
	 * Derived from WP_AUTH_KEY / NONCE_KEY so rotation of those constants invalidates
	 * existing webinar-access cookies (matches WP session behavior on key rollover).
	 *
	 * @return string
	 */
	function wi_webinar_cookie_key() {
		$salt = defined( 'WP_AUTH_KEY' ) ? WP_AUTH_KEY : '';
		$salt .= defined( 'NONCE_KEY' ) ? NONCE_KEY : '';
		if ( '' === $salt ) {
			// Fallback: WP auto-generated secret from wp_salt(). Still deterministic
			// per-install and rotates when the admin rotates salts.
			$salt = wp_salt( 'auth' ) . wp_salt( 'nonce' );
		}
		return hash( 'sha256', 'wi-webinar-access|' . $salt );
	}
}

if ( ! function_exists( 'wi_webinar_cookie_pack' ) ) {
	/**
	 * Encode + MAC-sign a participant payload.
	 *
	 * Payload format: base64url( lead_id . '|' . webinar_id . '|' . exp ) . '.' . hmac
	 *
	 * @param int $lead_id    Lead primary key.
	 * @param int $webinar_id Webinar/campaign id.
	 * @param int $exp        Unix timestamp when the cookie expires.
	 * @return string
	 */
	function wi_webinar_cookie_pack( $lead_id, $webinar_id, $exp ) {
		$body = (int) $lead_id . '|' . (int) $webinar_id . '|' . (int) $exp;
		$body = rtrim( strtr( base64_encode( $body ), '+/', '-_' ), '=' );
		$sig  = hash_hmac( 'sha256', $body, wi_webinar_cookie_key() );
		return $body . '.' . $sig;
	}
}

if ( ! function_exists( 'wi_webinar_cookie_unpack' ) ) {
	/**
	 * Validate + decode a signed cookie value.
	 *
	 * Returns `false` on any tampering / expiry / malformed input.
	 *
	 * @param string $raw Cookie value.
	 * @return array|false `{ lead_id, webinar_id, exp }` or false.
	 */
	function wi_webinar_cookie_unpack( $raw ) {
		if ( ! is_string( $raw ) || false === strpos( $raw, '.' ) ) {
			return false;
		}
		list( $body, $sig ) = explode( '.', $raw, 2 );
		$expected           = hash_hmac( 'sha256', $body, wi_webinar_cookie_key() );
		if ( ! hash_equals( $expected, (string) $sig ) ) {
			return false;
		}
		$decoded = base64_decode( strtr( $body, '-_', '+/' ), true );
		if ( false === $decoded ) {
			return false;
		}
		$parts = explode( '|', $decoded );
		if ( 3 !== count( $parts ) ) {
			return false;
		}
		$exp = (int) $parts[2];
		if ( $exp < time() ) {
			return false;
		}
		return array(
			'lead_id'    => (int) $parts[0],
			'webinar_id' => (int) $parts[1],
			'exp'        => $exp,
		);
	}
}

if ( ! function_exists( 'wi_webinar_cookie_set' ) ) {
	/**
	 * Issue a signed webinar-access cookie for this visitor.
	 *
	 * Safe to call multiple times — it simply refreshes the expiry. No WP user is
	 * created and no WP auth cookie is set, so this will not overwrite an existing
	 * admin session in the same browser.
	 *
	 * @param int $webinar_id Webinar id.
	 * @param int $lead_id    Lead id from the webinar's leads table.
	 * @return bool True if the cookie header was queued (headers not yet sent).
	 */
	function wi_webinar_cookie_set( $webinar_id, $lead_id ) {
		$webinar_id = (int) $webinar_id;
		$lead_id    = (int) $lead_id;
		if ( $webinar_id <= 0 || $lead_id <= 0 ) {
			return false;
		}
		if ( headers_sent() ) {
			return false;
		}
		$exp    = time() + (int) apply_filters( 'webinarignition_cookie_ttl', WI_WEBINAR_COOKIE_TTL, $webinar_id, $lead_id );
		$value  = wi_webinar_cookie_pack( $lead_id, $webinar_id, $exp );
		$name   = WI_WEBINAR_COOKIE_NAME . '_' . $webinar_id;
		$secure = is_ssl();
		// Use PHP 7.3+ array-options form for SameSite support.
		setcookie(
			$name,
			$value,
			array(
				'expires'  => $exp,
				'path'     => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '',
				'secure'   => $secure,
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
		// Mirror into $_COOKIE so the same request can read it back (useful on redirect paths).
		$_COOKIE[ $name ] = $value;
		return true;
	}
}

if ( ! function_exists( 'wi_webinar_cookie_clear' ) ) {
	/**
	 * Clear the webinar-access cookie (e.g. on manual logout).
	 *
	 * @param int $webinar_id Webinar id.
	 * @return void
	 */
	function wi_webinar_cookie_clear( $webinar_id ) {
		$webinar_id = (int) $webinar_id;
		if ( $webinar_id <= 0 || headers_sent() ) {
			return;
		}
		$name = WI_WEBINAR_COOKIE_NAME . '_' . $webinar_id;
		setcookie(
			$name,
			'',
			array(
				'expires'  => time() - HOUR_IN_SECONDS,
				'path'     => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
		unset( $_COOKIE[ $name ] );
	}
}

if ( ! function_exists( 'wi_webinar_cookie_get_participant' ) ) {
	/**
	 * Decode the cookie (if any) and hydrate with lead name/email so views that
	 * previously used `wp_get_current_user()` can still render personalized content.
	 *
	 * Returned object is a minimal stdClass with: `ID` (lead id),
	 * `display_name`, `user_login`, `user_email`, `first_name`, `last_name`,
	 * `webinar_id`. `ID` is the LEAD id, NOT a WP user id.
	 *
	 * @param int $webinar_id Specific webinar id (default: auto-detect from all cookies).
	 * @return object|null Participant-shaped object or null when no valid cookie.
	 */
	function wi_webinar_cookie_get_participant( $webinar_id = 0 ) {
		$webinar_id = (int) $webinar_id;
		$raw        = '';

		if ( $webinar_id > 0 ) {
			$name = WI_WEBINAR_COOKIE_NAME . '_' . $webinar_id;
			$raw  = isset( $_COOKIE[ $name ] ) ? (string) $_COOKIE[ $name ] : '';
		} else {
			// No webinar id hint — scan any wi_wcx_* cookie (single-campaign pages).
			foreach ( (array) $_COOKIE as $k => $v ) {
				if ( 0 === strpos( $k, WI_WEBINAR_COOKIE_NAME . '_' ) ) {
					$raw = (string) $v;
					break;
				}
			}
		}

		if ( '' === $raw ) {
			return null;
		}
		$payload = wi_webinar_cookie_unpack( $raw );
		if ( ! $payload ) {
			return null;
		}

		// Resolve the lead row — try the webinar-specific table first (evergreen vs live
		// is chosen based on the webinar's camtype, matching the rest of the plugin).
		$webinar_data = class_exists( 'WebinarignitionManager' )
			? WebinarignitionManager::webinarignition_get_webinar_data( $payload['webinar_id'] )
			: null;

		if ( empty( $webinar_data ) ) {
			return null;
		}

		$lead = function_exists( 'webinarignition_get_lead_info' )
			? webinarignition_get_lead_info( (string) $payload['lead_id'], $webinar_data, false )
			: null;

		if ( empty( $lead ) ) {
			return null;
		}

		$full_name = isset( $lead->name ) ? trim( (string) $lead->name ) : '';
		$parts     = preg_split( '/\s+/', $full_name, 2 );
		$first     = isset( $parts[0] ) ? $parts[0] : '';
		$last      = isset( $parts[1] ) ? $parts[1] : '';

		$participant               = new stdClass();
		$participant->ID           = (int) ( isset( $lead->ID ) ? $lead->ID : $payload['lead_id'] );
		$participant->display_name = $full_name;
		$participant->user_login   = isset( $lead->email ) ? (string) $lead->email : '';
		$participant->user_email   = isset( $lead->email ) ? (string) $lead->email : '';
		$participant->first_name   = $first;
		$participant->last_name    = $last;
		$participant->webinar_id   = (int) $payload['webinar_id'];
		$participant->is_wi_cookie = true;

		return $participant;
	}
}

if ( ! function_exists( 'wi_get_display_participant' ) ) {
	/**
	 * Return the best name/email pair to inject into video SDK / chat / CTA plugins.
	 *
	 * Priority:
	 *   1. A real WP user (admin preview, site owner watching their own webinar, etc.)
	 *   2. The webinar-access cookie (cookie-mode registrants).
	 *   3. The `$lead` object provided by the caller (URL ?lid=… path) as a final fallback.
	 *
	 * This keeps parity with the legacy flow for plugins that read `wp_get_current_user()`
	 * while allowing the cookie-mode to skip creating WP subscribers for public leads.
	 *
	 * @param object|null $lead       Optional webinar lead row (with name/email).
	 * @param int         $webinar_id Optional webinar id for cookie lookup.
	 * @return object A stdClass with display_name, user_email, first_name, last_name, ID.
	 */
	function wi_get_display_participant( $lead = null, $webinar_id = 0 ) {
		$wp_user = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
		if ( $wp_user && ! empty( $wp_user->ID ) && ! empty( $wp_user->user_email ) ) {
			return $wp_user;
		}

		$cookie_participant = wi_webinar_cookie_get_participant( $webinar_id );
		if ( $cookie_participant ) {
			return $cookie_participant;
		}

		if ( $lead && ( ! empty( $lead->name ) || ! empty( $lead->email ) ) ) {
			$full_name = isset( $lead->name ) ? trim( (string) $lead->name ) : '';
			$parts     = preg_split( '/\s+/', $full_name, 2 );
			$first     = isset( $parts[0] ) ? $parts[0] : '';
			$last      = isset( $parts[1] ) ? $parts[1] : '';

			$p               = new stdClass();
			$p->ID           = isset( $lead->ID ) ? (int) $lead->ID : 0;
			$p->display_name = $full_name;
			$p->user_login   = isset( $lead->email ) ? (string) $lead->email : '';
			$p->user_email   = isset( $lead->email ) ? (string) $lead->email : '';
			$p->first_name   = $first;
			$p->last_name    = $last;
			$p->is_wi_lead   = true;
			return $p;
		}

		// No data at all — return empty stdClass with expected keys so templates don't
		// trigger PHP 8 "undefined property" warnings.
		$p               = new stdClass();
		$p->ID           = 0;
		$p->display_name = '';
		$p->user_login   = '';
		$p->user_email   = '';
		$p->first_name   = '';
		$p->last_name    = '';
		return $p;
	}
}
