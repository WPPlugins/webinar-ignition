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

		$lead = function_exists( 'wi_lead_lookup_canonical' )
			? wi_lead_lookup_canonical( (string) $payload['lead_id'], $webinar_data, true )
			: null;

		if ( empty( $lead ) ) {
			return null;
		}

		$full_name = isset( $lead->name ) ? trim( (string) $lead->name ) : '';
		if ( function_exists( 'wi_lead_regform_display_name' ) ) {
			$wi_cookie_regform_name = wi_lead_regform_display_name( $lead, $webinar_data );
			if ( '' !== $wi_cookie_regform_name ) {
				$full_name = $wi_cookie_regform_name;
			}
		}
		if ( function_exists( 'wi_lead_resolve_email' ) ) {
			$wi_cookie_email = wi_lead_resolve_email( $lead, $webinar_data );
			if ( '' !== $wi_cookie_email ) {
				$lead->email = $wi_cookie_email;
			}
		}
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
		$wi_wd = null;
		if ( $webinar_id > 0 && class_exists( 'WebinarignitionManager' ) ) {
			$wi_wd = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		}
		if ( function_exists( 'wi_live_room_host_identity' ) ) {
			$wi_host_lead = wi_live_room_host_identity( $wi_wd );
			if ( is_object( $wi_host_lead ) ) {
				$wi_host_name  = isset( $wi_host_lead->name ) ? trim( (string) $wi_host_lead->name ) : '';
				$wi_host_email = isset( $wi_host_lead->email ) ? sanitize_email( (string) $wi_host_lead->email ) : '';
				$wi_host_parts = preg_split( '/\s+/', $wi_host_name, 2 );
				$p               = new stdClass();
				$p->ID           = 0;
				$p->display_name = $wi_host_name;
				$p->user_login   = $wi_host_email;
				$p->user_email   = $wi_host_email;
				$p->first_name   = isset( $wi_host_parts[0] ) ? $wi_host_parts[0] : '';
				$p->last_name    = isset( $wi_host_parts[1] ) ? $wi_host_parts[1] : '';
				$p->is_wi_host_preview = true;
				return $p;
			}
		}
		$wi_lid_get = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) : '';
		$wi_has_lid = function_exists( 'wi_qa_lid_hash_is_valid' ) && wi_qa_lid_hash_is_valid( $wi_lid_get );
		if ( ( ! $lead || ( empty( $lead->name ) && empty( $lead->email ) ) ) && $wi_has_lid && is_object( $wi_wd ) && function_exists( 'wi_resolve_participant_lead' ) ) {
			$wi_resolved = wi_resolve_participant_lead( $wi_lid_get, $wi_wd, true );
			if ( is_object( $wi_resolved ) ) {
				$lead = $wi_resolved;
			}
		}

		$wi_build_lead_participant = static function ( $lead_row, $webinar_data ) {
			if ( ! is_object( $lead_row ) || ( empty( $lead_row->name ) && empty( $lead_row->email ) ) ) {
				return null;
			}
			$full_name = isset( $lead_row->name ) ? trim( (string) $lead_row->name ) : '';
			if ( '' === $full_name && is_object( $webinar_data ) && function_exists( 'wi_lead_regform_display_name' ) ) {
				$full_name = wi_lead_regform_display_name( $lead_row, $webinar_data );
			}
			$wi_email = isset( $lead_row->email ) ? (string) $lead_row->email : '';
			if ( function_exists( 'wi_lead_resolve_email' ) && is_object( $webinar_data ) ) {
				$resolved_email = wi_lead_resolve_email( $lead_row, $webinar_data );
				if ( '' !== $resolved_email ) {
					$wi_email = $resolved_email;
				}
			}
			if ( function_exists( 'wi_qa_is_synthetic_attendee_email' ) && wi_qa_is_synthetic_attendee_email( $wi_email ) ) {
				$wi_email = '';
			}
			$parts = preg_split( '/\s+/', $full_name, 2 );
			$first = isset( $parts[0] ) ? $parts[0] : '';
			$last  = isset( $parts[1] ) ? $parts[1] : '';
			$p               = new stdClass();
			$p->ID           = isset( $lead_row->ID ) ? (int) $lead_row->ID : 0;
			$p->display_name = $full_name;
			$p->user_login   = $wi_email;
			$p->user_email   = $wi_email;
			$p->first_name   = $first;
			$p->last_name    = $last;
			$p->is_wi_lead   = true;
			return $p;
		};

		if ( $wi_has_lid && ! ( function_exists( 'wi_current_user_can_live_host_controls' ) && wi_current_user_can_live_host_controls() ) ) {
			if ( is_object( $wi_wd ) && function_exists( 'wi_resolve_participant_lead' ) ) {
				$wi_session_lead = wi_resolve_participant_lead( $wi_lid_get, $wi_wd, true );
				if ( is_object( $wi_session_lead ) ) {
					$lead = $wi_session_lead;
				}
			}
			$wi_from_lid = $wi_build_lead_participant( $lead, $wi_wd );
			if ( is_object( $wi_from_lid ) && ( ! empty( $wi_from_lid->display_name ) || ! empty( $wi_from_lid->user_email ) ) ) {
				return $wi_from_lid;
			}
		}

		if ( ! ( function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active( $wi_wd ) ) ) {
			$cookie_participant = wi_webinar_cookie_get_participant( $webinar_id );
			if ( $cookie_participant ) {
				return $cookie_participant;
			}
		}

		$wi_from_lead = $wi_build_lead_participant( $lead, $wi_wd );
		if ( is_object( $wi_from_lead ) ) {
			return $wi_from_lead;
		}

		$wp_user = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
		if ( $wp_user && ! empty( $wp_user->ID ) && ! empty( $wp_user->user_email ) ) {
			return $wp_user;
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
