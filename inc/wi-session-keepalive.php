<?php
/**
 * WebinarIgnition — Keep the host's WordPress login alive while a host surface is open.
 *
 * A host logs into WordPress days before a live webinar. WordPress only re-issues the
 * login cookie on wp-admin requests; on the front-end room and the /wi-console/ route
 * the cookie simply runs out, so the host is silently dropped to the participant /
 * registration view in the middle of his own webinar — with no warning.
 *
 * The existing admin-presence beat (assets/wi-admin-presence.js -> REST
 * /wi/v1/admin-presence) already fires every 60 s on exactly those two surfaces and only
 * for logged-in hosts (wi_user_can_access_live_console). The same beat therefore re-issues
 * the login cookie. The host's own "Remember Me" choice is preserved (read from the cookie
 * that is actually in the browser) and the existing session token is reused, so no extra
 * session rows are created and no other browser of the same host is signed out.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_session_keepalive_touch' ) ) {
	/**
	 * Re-issue the current user's login cookie, extending its lifetime.
	 *
	 * Safe to call on any request that has not sent headers yet. No-op for guests.
	 *
	 * @return bool True when a cookie was written.
	 */
	function wi_session_keepalive_touch() {
		static $done = false;
		if ( $done ) {
			return false;
		}
		if ( ! is_user_logged_in() || headers_sent() ) {
			return false;
		}

		$user_id = (int) get_current_user_id();
		if ( $user_id < 1 ) {
			return false;
		}

		$token = wp_get_session_token();
		if ( '' === $token ) {
			return false;
		}

		$done = true;

		// Preserve the host's own choice: a "Remember Me" cookie lives 14 days, a plain
		// one 2 days. Read it off the cookie that is really in the browser — and compare
		// against the filtered plain length, so a site that changes the lifetime is
		// honoured and a host who ticked the box is never silently downgraded.
		$plain_length = (int) apply_filters( 'auth_cookie_expiration', 2 * DAY_IN_SECONDS, $user_id, false );
		$remember     = false;
		$parsed       = wp_parse_auth_cookie( '', 'logged_in' );
		if ( is_array( $parsed ) && ! empty( $parsed['expiration'] ) ) {
			$remember = ( (int) $parsed['expiration'] - time() ) > $plain_length;
		}

		// Extend the SERVER-side session too. wp_set_auth_cookie() with an existing token
		// only rewrites the browser cookie; the stored session_tokens row keeps its old
		// expiration and WP drops the host at the original time regardless. Same formula
		// as core, so cookie and stored session stay in step.
		$expiration = time() + (int) apply_filters(
			'auth_cookie_expiration',
			$remember ? 14 * DAY_IN_SECONDS : 2 * DAY_IN_SECONDS,
			$user_id,
			$remember
		);
		$manager = WP_Session_Tokens::get_instance( $user_id );
		$session = $manager->get( $token );
		if ( is_array( $session ) ) {
			$session['expiration'] = $expiration;
			$manager->update( $token, $session );
		}

		wp_set_auth_cookie( $user_id, $remember, is_ssl(), $token );

		return true;
	}
}

if ( ! function_exists( 'wi_session_keepalive_maybe_touch' ) ) {
	/**
	 * Extend the login of a host-capable user on ANY front-end page.
	 *
	 * The whole funnel matters, not just the room: registration, thank-you, live room,
	 * replay, closed/ended, timeover and the console all render on the front end, and
	 * WordPress refreshes the login cookie on none of them. Rather than patching every
	 * template, one early hook covers them all — and it also fires while the host waits
	 * on the registration/thank-you page before the room opens.
	 *
	 * Runs on `wp` (after auth, before any output) and only for users who could host a
	 * webinar somewhere: admins and the WebinarIgnition host/support/admin roles. A
	 * participant or a plain subscriber is never touched.
	 *
	 * @return void
	 */
	function wi_session_keepalive_maybe_touch() {
		if ( is_admin() || ! is_user_logged_in() || headers_sent() ) {
			return;
		}

		$user = wp_get_current_user();
		if ( ! $user || ! $user->exists() ) {
			return;
		}

		$roles    = (array) $user->roles;
		$can_host = user_can( $user, 'manage_options' )
			|| array_intersect( array( 'webinarignition_host', 'webinarignition_support', 'webinarignition_admin' ), $roles );

		if ( ! $can_host ) {
			return;
		}

		wi_session_keepalive_touch();
	}

	add_action( 'wp', 'wi_session_keepalive_maybe_touch', 1 );
}

if ( ! function_exists( 'wi_session_keepalive_login_hint' ) ) {
	/**
	 * On the login screen, remind a host coming from the WebinarIgnition console to tick
	 * "Remember Me" — so the next session outlives the webinar.
	 *
	 * Only shown when the login was triggered by the host console (redirect_to carries
	 * the /wi-console/ route). A plain wp-admin login, a lost-password screen or a
	 * participant bounced through a registration URL is left untouched — the hint is
	 * meant for the host, not for a visitor.
	 *
	 * @param string $message Existing login message HTML.
	 * @return string
	 */
	function wi_session_keepalive_login_hint( $message ) {
		$redirect = '';
		if ( isset( $_REQUEST['redirect_to'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$redirect = esc_url_raw( wp_unslash( (string) $_REQUEST['redirect_to'] ) );
		}
		if ( '' === $redirect || false === strpos( $redirect, 'wi-console' ) ) {
			return $message;
		}

		$hint = '<p class="message">'
			. esc_html__( 'Tip: Tick the Remember Me box so your live webinar does not sign you out.', 'webinar-ignition' )
			. '</p>';

		return $message . $hint;
	}

	add_filter( 'login_message', 'wi_session_keepalive_login_hint' );
}
