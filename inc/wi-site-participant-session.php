<?php
/**
 * WebinarIgnition — Site-wide participant identity (wi_psn cookie).
 *
 * Remembers name/email across all WI pages after any registration, without
 * creating WordPress subscriber accounts. Per-campaign wi_wcx_* cookies remain
 * for room access; wi_psn is identity + grid/reg prefill only.
 *
 * @package WebinarIgnition
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WI_SITE_PARTICIPANT_COOKIE_NAME' ) ) {
	define( 'WI_SITE_PARTICIPANT_COOKIE_NAME', 'wi_psn' );
}

if ( ! defined( 'WI_SITE_PARTICIPANT_TTL' ) ) {
	define( 'WI_SITE_PARTICIPANT_TTL', 30 * DAY_IN_SECONDS );
}

if ( ! function_exists( 'wi_site_participant_session_enabled' ) ) {
	/**
	 * Site-wide participant session is always on; filter for dev override only.
	 *
	 * @return bool
	 */
	function wi_site_participant_session_enabled() {
		return (bool) apply_filters( 'webinarignition_site_participant_session', true );
	}
}

if ( ! function_exists( 'wi_site_participant_key' ) ) {
	/**
	 * HMAC secret for wi_psn (distinct salt from wi_wcx).
	 *
	 * @return string
	 */
	function wi_site_participant_key() {
		if ( function_exists( 'wi_webinar_cookie_key' ) ) {
			return hash( 'sha256', 'wi-site-participant|' . wi_webinar_cookie_key() );
		}
		return hash( 'sha256', 'wi-site-participant|' . wp_salt( 'auth' ) );
	}
}

if ( ! function_exists( 'wi_site_participant_pack' ) ) {
	/**
	 * @param string $email        Participant email.
	 * @param string $display_name Display name.
	 * @param int    $exp          Expiry unix timestamp.
	 * @return string
	 */
	function wi_site_participant_pack( $email, $display_name, $exp ) {
		$email        = sanitize_email( (string) $email );
		$display_name = sanitize_text_field( (string) $display_name );
		$name_b64     = rtrim( strtr( base64_encode( $display_name ), '+/', '-_' ), '=' );
		$body         = $email . '|' . $name_b64 . '|' . (int) $exp;
		$sig          = hash_hmac( 'sha256', $body, wi_site_participant_key() );
		return $body . '.' . $sig;
	}
}

if ( ! function_exists( 'wi_site_participant_unpack' ) ) {
	/**
	 * @param string $raw Cookie value.
	 * @return array|false
	 */
	function wi_site_participant_unpack( $raw ) {
		if ( ! is_string( $raw ) ) {
			return false;
		}
		// The signature is separated by the LAST dot, not the first: the body starts with
		// the e-mail address, and every real address contains a dot ("name@example.com").
		// Splitting at the first dot (the old code) cut the address in half, so the HMAC
		// never matched and the cookie was unreadable for every real participant. The HMAC
		// itself is hex, so it holds no dot and the last one is always the separator.
		$pos = strrpos( $raw, '.' );
		if ( false === $pos ) {
			return false;
		}
		$body               = substr( $raw, 0, $pos );
		$sig                = substr( $raw, $pos + 1 );
		$expected           = hash_hmac( 'sha256', $body, wi_site_participant_key() );
		if ( ! hash_equals( $expected, (string) $sig ) ) {
			return false;
		}
		$parts = explode( '|', $body, 3 );
		if ( 3 !== count( $parts ) ) {
			return false;
		}
		$exp = (int) $parts[2];
		if ( $exp < time() ) {
			return false;
		}
		$email = sanitize_email( (string) $parts[0] );
		if ( '' === $email || ! is_email( $email ) ) {
			return false;
		}
		$name_raw = base64_decode( strtr( $parts[1], '-_', '+/' ), true );
		$name     = false !== $name_raw ? sanitize_text_field( (string) $name_raw ) : '';
		$chunks   = preg_split( '/\s+/', $name, 2 );
		return array(
			'email'        => $email,
			'display_name' => $name,
			'first_name'   => isset( $chunks[0] ) ? $chunks[0] : '',
			'last_name'    => isset( $chunks[1] ) ? $chunks[1] : '',
			'exp'          => $exp,
		);
	}
}

if ( ! function_exists( 'wi_site_participant_set' ) ) {
	/**
	 * Issue or refresh the site-wide participant identity cookie.
	 *
	 * @param string $email        Email.
	 * @param string $display_name Display name.
	 * @return bool
	 */
	function wi_site_participant_set( $email, $display_name ) {
		if ( ! wi_site_participant_session_enabled() ) {
			return false;
		}
		$email = sanitize_email( (string) $email );
		if ( '' === $email || ! is_email( $email ) ) {
			return false;
		}
		if ( headers_sent() ) {
			return false;
		}
		$exp    = time() + (int) apply_filters( 'webinarignition_site_participant_cookie_ttl', WI_SITE_PARTICIPANT_TTL, $email );
		$value  = wi_site_participant_pack( $email, $display_name, $exp );
		$name   = WI_SITE_PARTICIPANT_COOKIE_NAME;
		$secure = is_ssl();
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
		$_COOKIE[ $name ] = $value;
		return true;
	}
}

if ( ! function_exists( 'wi_site_participant_clear' ) ) {
	/**
	 * Clear site participant cookie.
	 *
	 * @return void
	 */
	function wi_site_participant_clear() {
		if ( headers_sent() ) {
			return;
		}
		$name = WI_SITE_PARTICIPANT_COOKIE_NAME;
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

if ( ! function_exists( 'wi_site_participant_get' ) ) {
	/**
	 * @return array|null Keys: email, display_name, first_name, last_name.
	 */
	function wi_site_participant_get() {
		if ( ! wi_site_participant_session_enabled() ) {
			return null;
		}
		$raw = isset( $_COOKIE[ WI_SITE_PARTICIPANT_COOKIE_NAME ] ) ? (string) $_COOKIE[ WI_SITE_PARTICIPANT_COOKIE_NAME ] : '';
		if ( '' === $raw ) {
			return null;
		}
		$data = wi_site_participant_unpack( $raw );
		if ( ! is_array( $data ) ) {
			return null;
		}
		unset( $data['exp'] );
		return $data;
	}
}

if ( ! function_exists( 'wi_site_participant_refresh' ) ) {
	/**
	 * Sliding expiry: re-issue the site participant cookie with a fresh 30-day window.
	 *
	 * Called whenever an existing identity is read on an active visit (grid, registration,
	 * identity lookup). Without this the cookie is fixed at registration time, so a
	 * participant who keeps browsing is silently forgotten after 30 days and the grid
	 * shows "Register" again. Only refreshes an identity that is already there — it never
	 * creates one for a stranger.
	 *
	 * @return bool True when the cookie was re-issued.
	 */
	function wi_site_participant_refresh() {
		static $done = false;
		if ( $done || headers_sent() ) {
			return false;
		}
		$identity = wi_site_participant_get();
		if ( ! is_array( $identity ) || empty( $identity['email'] ) ) {
			return false;
		}
		$done = true;
		return wi_site_participant_set(
			$identity['email'],
			isset( $identity['display_name'] ) ? $identity['display_name'] : ''
		);
	}
}

if ( ! function_exists( 'wi_participant_identity_from_wp_user' ) ) {
	/**
	 * Logged-in WP user as participant identity when no real TN session.
	 *
	 * @param object|null $webinar_data Campaign row.
	 * @return array|null
	 */
	function wi_participant_identity_from_wp_user( $webinar_data = null ) {
		if ( ! is_user_logged_in() ) {
			return null;
		}
		if ( function_exists( 'wi_has_real_participant_session' ) && wi_has_real_participant_session( $webinar_data ) ) {
			return null;
		}
		if ( ! function_exists( 'wi_synthetic_lead_from_current_wp_user' ) ) {
			return null;
		}
		$lead = wi_synthetic_lead_from_current_wp_user();
		if ( ! is_object( $lead ) || empty( $lead->email ) || ! is_email( $lead->email ) ) {
			return null;
		}
		return array(
			'email'        => sanitize_email( (string) $lead->email ),
			'display_name' => isset( $lead->name ) ? sanitize_text_field( (string) $lead->name ) : '',
			'first_name'   => '',
			'last_name'    => '',
		);
	}
}

if ( ! function_exists( 'wi_participant_identity_get' ) ) {
	/**
	 * Best site-wide identity: wi_psn cookie, then logged-in WP profile.
	 *
	 * @param object|null $webinar_data Campaign row for TN-session guard.
	 * @return array|null
	 */
	function wi_participant_identity_get( $webinar_data = null ) {
		$site = wi_site_participant_get();
		if ( is_array( $site ) && ! empty( $site['email'] ) ) {
			// Active participant recognized — slide the 30-day window forward so he is
			// never forgotten while he keeps using the grid / registration pages.
			if ( function_exists( 'wi_site_participant_refresh' ) ) {
				wi_site_participant_refresh();
			}
			$identity = $site;
		} else {
			$identity = wi_participant_identity_from_wp_user( $webinar_data );
		}
		if ( ! is_array( $identity ) || empty( $identity['email'] ) ) {
			return null;
		}
		return apply_filters( 'webinarignition_grid_participant_identity', $identity, $webinar_data );
	}
}

if ( ! function_exists( 'wi_participant_lead_for_webinar' ) ) {
	/**
	 * Lead row for a campaign when site identity email is registered there.
	 *
	 * @param object|null $webinar_data Campaign row.
	 * @return object|null
	 */
	function wi_participant_lead_for_webinar( $webinar_data ) {
		if ( ! is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
			return null;
		}
		$identity = wi_participant_identity_get( $webinar_data );
		if ( ! is_array( $identity ) || empty( $identity['email'] ) ) {
			return null;
		}
		if ( function_exists( 'wi_lead_identity_find_lead_by_email_for_campaign' ) ) {
			$found = wi_lead_identity_find_lead_by_email_for_campaign( absint( $webinar_data->id ), $identity['email'] );
			if ( is_array( $found ) && ! empty( $found['row'] ) && is_object( $found['row'] ) ) {
				return $found['row'];
			}
		}
		global $wpdb;
		$app_id = absint( $webinar_data->id );
		$email  = sanitize_email( $identity['email'] );
		$table  = ( isset( $webinar_data->webinar_date ) && 'AUTO' === strtoupper( (string) $webinar_data->webinar_date ) )
			? $wpdb->prefix . 'webinarignition_leads_evergreen'
			: $wpdb->prefix . 'webinarignition_leads';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM `{$table}` WHERE app_id = %d AND LOWER(email) = LOWER(%s) LIMIT 1",
				$app_id,
				$email
			)
		);
		return is_object( $row ) ? $row : null;
	}
}

if ( ! function_exists( 'wi_participant_grid_register_url' ) ) {
	/**
	 * One-click registration URL for grid CTA when identity is known.
	 *
	 * @param object      $webinar_data Campaign row.
	 * @param array|null  $identity     Optional identity array.
	 * @return string
	 */
	function wi_participant_grid_register_url( $webinar_data, $identity = null ) {
		if ( ! is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
			return '';
		}
		if ( ! is_array( $identity ) ) {
			$identity = wi_participant_identity_get( $webinar_data );
		}
		// Canonical resolver (status check, reachability, funnel slots, role check) instead of
		// a local postID fallback — the local fallback used to hand out whatever page was
		// created first for the campaign, thank-you page included, once default_registration_page
		// was unset or pointed at a non-page.
		$reg_url = function_exists( 'wi_url_registration' ) ? wi_url_registration( $webinar_data ) : '';
		if ( ! is_array( $identity ) || empty( $identity['email'] ) ) {
			return (string) $reg_url;
		}
		$args = array(
			'register-now' => '',
			'login'          => 'true',
			'e'              => $identity['email'],
			'readonly'       => 'true',
		);
		if ( ! empty( $identity['display_name'] ) ) {
			$args['n'] = $identity['display_name'];
		}
		return add_query_arg( $args, $reg_url );
	}
}

if ( ! function_exists( 'wi_participant_session_issue_from_lead' ) ) {
	/**
	 * Set wi_psn (+ optional wi_wcx) after registration.
	 *
	 * @param int    $webinar_id Webinar id.
	 * @param int    $lead_id    Lead id.
	 * @param string $email      Email.
	 * @param string $name       Display name.
	 * @return void
	 */
	function wi_participant_session_issue_from_lead( $webinar_id, $lead_id, $email, $name ) {
		$webinar_id = absint( $webinar_id );
		$lead_id    = absint( $lead_id );
		$email      = sanitize_email( (string) $email );
		$name       = sanitize_text_field( (string) $name );
		if ( function_exists( 'wi_webinar_cookie_set' ) && $webinar_id > 0 && $lead_id > 0 ) {
			wi_webinar_cookie_set( $webinar_id, $lead_id );
		}
		if ( '' !== $email && is_email( $email ) ) {
			wi_site_participant_set( $email, $name );
		}
	}
}

if ( ! function_exists( 'wi_participant_session_on_webinar_cookie_issued' ) ) {
	/**
	 * Sync wi_psn when per-campaign cookie is issued.
	 *
	 * @param int $webinar_id Webinar id.
	 * @param int $lead_id    Lead id.
	 * @return void
	 */
	function wi_participant_session_on_webinar_cookie_issued( $webinar_id, $lead_id ) {
		$webinar_id = absint( $webinar_id );
		$lead_id    = absint( $lead_id );
		if ( $webinar_id < 1 || $lead_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		if ( empty( $webinar_data ) ) {
			return;
		}
		$lead = function_exists( 'wi_lead_lookup_canonical' )
			? wi_lead_lookup_canonical( (string) $lead_id, $webinar_data, true )
			: null;
		if ( ! is_object( $lead ) ) {
			return;
		}
		$email = isset( $lead->email ) ? sanitize_email( (string) $lead->email ) : '';
		$name  = isset( $lead->name ) ? sanitize_text_field( (string) $lead->name ) : '';
		if ( function_exists( 'wi_lead_resolve_email' ) ) {
			$resolved = wi_lead_resolve_email( $lead, $webinar_data );
			if ( '' !== $resolved ) {
				$email = $resolved;
			}
		}
		if ( function_exists( 'wi_lead_regform_display_name' ) ) {
			$reg_name = wi_lead_regform_display_name( $lead, $webinar_data );
			if ( '' !== $reg_name ) {
				$name = $reg_name;
			}
		}
		if ( '' !== $email && is_email( $email ) ) {
			wi_site_participant_set( $email, $name );
		}
	}
}
add_action( 'webinarignition_after_webinar_cookie_issued', 'wi_participant_session_on_webinar_cookie_issued', 10, 2 );

if ( ! function_exists( 'wi_participant_session_on_lead_added' ) ) {
	/**
	 * Set cookies when a lead is created via AJAX (before TY redirect).
	 *
	 * @param int   $webinar_id Webinar id.
	 * @param int   $lead_id    Lead id.
	 * @param array $lead_meta  Metadata.
	 * @return void
	 */
	function wi_participant_session_on_lead_added( $webinar_id, $lead_id, $lead_meta ) {
		unset( $lead_meta );
		$webinar_id = absint( $webinar_id );
		$lead_id    = absint( $lead_id );
		if ( $webinar_id < 1 || $lead_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		if ( empty( $webinar_data ) ) {
			return;
		}
		$lead = function_exists( 'wi_lead_lookup_canonical' )
			? wi_lead_lookup_canonical( (string) $lead_id, $webinar_data, true )
			: null;
		if ( ! is_object( $lead ) ) {
			return;
		}
		$email = isset( $lead->email ) ? sanitize_email( (string) $lead->email ) : '';
		$name  = isset( $lead->name ) ? sanitize_text_field( (string) $lead->name ) : '';
		wi_participant_session_issue_from_lead( $webinar_id, $lead_id, $email, $name );
	}
}
add_action( 'webinarignition_lead_added', 'wi_participant_session_on_lead_added', 20, 3 );

if ( ! function_exists( 'wi_participant_grid_bridge_enqueue' ) ) {
	/**
	 * Enqueue grid participant bridge on pages with [wi_grid].
	 *
	 * @return void
	 */
	function wi_participant_grid_bridge_enqueue() {
		if ( ! class_exists( 'WI_GRID' ) || ! defined( 'WEBINARIGNITION_URL' ) || ! defined( 'WEBINARIGNITION_VERSION' ) ) {
			return;
		}
		if ( ! is_singular() ) {
			return;
		}
		global $post;
		if ( ! $post instanceof WP_Post || false === strpos( (string) $post->post_content, 'wi_grid' ) ) {
			return;
		}
		wp_enqueue_script(
			'wi-grid-participant-bridge',
			WEBINARIGNITION_URL . 'assets/wi-grid-participant-bridge.js',
			array( 'jquery', 'wi-grid-js' ),
			WEBINARIGNITION_VERSION,
			true
		);
		wp_localize_script(
			'wi-grid-participant-bridge',
			'WI_PARTICIPANT_GRID',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'security' => wp_create_nonce( 'webinarignition_ajax_nonce' ),
				'logoutUrl' => function_exists( 'wi_site_participant_logout_url' ) ? wi_site_participant_logout_url() : '',
				'labels'   => array(
					'registered' => __( "You're Registered!", 'webinar-ignition' ),
					'register'   => __( 'Register', 'webinar-ignition' ),
					'signedInAs' => __( 'Signed in as', 'webinar-ignition' ),
					'logout'     => __( 'Not you? Sign out', 'webinar-ignition' ),
				),
			)
		);
	}
}
add_action( 'wp_enqueue_scripts', 'wi_participant_grid_bridge_enqueue', 25 );

if ( ! function_exists( 'wi_site_participant_logout_url' ) ) {
	/**
	 * Current-page "not you? sign out" link for the participant identity cookie.
	 *
	 * @return string
	 */
	function wi_site_participant_logout_url() {
		$current = home_url( add_query_arg( array() ) );
		return add_query_arg( 'wi_participant_logout', '1', $current );
	}
}

if ( ! function_exists( 'wi_site_participant_maybe_logout' ) ) {
	/**
	 * Handle ?wi_participant_logout=1: clear the site-wide identity and every
	 * per-campaign room cookie, then return to the same page, clean.
	 *
	 * A participant has no credentials and cannot "log out" like a WP user; this is
	 * the one honest way to forget him on a shared device. Clearing a functional
	 * cookie is harmless, so no nonce is required (and a nonce would break the page
	 * cache on the public grid).
	 *
	 * @return void
	 */
	function wi_site_participant_maybe_logout() {
		if ( empty( $_GET['wi_participant_logout'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( headers_sent() ) {
			return;
		}
		wi_site_participant_clear();
		if ( function_exists( 'wi_webinar_cookie_clear' ) && defined( 'WI_WEBINAR_COOKIE_NAME' ) ) {
			foreach ( array_keys( (array) $_COOKIE ) as $wi_cookie_name ) {
				$wi_cookie_name = (string) $wi_cookie_name;
				if ( 0 !== strpos( $wi_cookie_name, WI_WEBINAR_COOKIE_NAME . '_' ) ) {
					continue;
				}
				$wi_cookie_id = absint( substr( $wi_cookie_name, strlen( WI_WEBINAR_COOKIE_NAME . '_' ) ) );
				if ( $wi_cookie_id > 0 ) {
					wi_webinar_cookie_clear( $wi_cookie_id );
				}
			}
		}
		$target = remove_query_arg( 'wi_participant_logout', home_url( add_query_arg( array() ) ) );
		wp_safe_redirect( $target );
		exit;
	}
	add_action( 'template_redirect', 'wi_site_participant_maybe_logout', 0 );
}
