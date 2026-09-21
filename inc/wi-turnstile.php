<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * Cloudflare Turnstile — one shared switch for WebinarIgnition surfaces that take anonymous
 * input from the open internet (today: registration). Tobias 2026-07-31: "dieselben
 * Schluessel und dieselbe Einstellung ... ein Ort zum Einschalten, wirkt ueberall" — the two
 * keys live under General Settings (admin/views/tabs/general.php) and are read here by every
 * caller, the same shape as Groundhogg's own Turnstile fields under
 * admin.php?page=gh_settings&tab=integrations.
 *
 * Hard rule (Tobias 2026-07-31, verbatim): "Faellt der Pruefdienst aus, darf die Anmeldung
 * nicht scheitern." A visitor is NEVER blocked because Cloudflare is unreachable, slow, or
 * answers with something unreadable — only a genuine "success: false" answer FROM Cloudflare
 * blocks the submission. Every outage is still recorded locally (wi_turnstile_note_outage()),
 * so an admin can see it happened without needing server log access.
 *
 * Off by default: without both keys set, wi_turnstile_configured() is false, no widget is
 * printed, no script is loaded, and wi_turnstile_verify() is a no-op that always passes —
 * identical to how the page behaved before this file existed.
 */

/**
 * @return string Public site key (safe to print into the page).
 */
function wi_turnstile_site_key() {
	return (string) apply_filters( 'wi_turnstile_site_key', (string) get_option( 'webinarignition_turnstile_site_key', '' ) );
}

/**
 * @return string Secret key (server-side only, never printed).
 */
function wi_turnstile_secret_key() {
	return (string) apply_filters( 'wi_turnstile_secret_key', (string) get_option( 'webinarignition_turnstile_secret_key', '' ) );
}

/**
 * @return bool Whether both keys are set — the single "is this switched on" check everywhere.
 */
function wi_turnstile_configured() {
	return '' !== wi_turnstile_site_key() && '' !== wi_turnstile_secret_key();
}

/**
 * Verify a Turnstile token server-side. Fails OPEN (returns true, lets the submission through)
 * whenever the check itself could not be completed — missing keys, missing token, network
 * error, bad HTTP status, or an answer that cannot be parsed. Only blocks on a real
 * "success": false from Cloudflare.
 *
 * @param string $token Token from the client ('cf-turnstile-response' widget field).
 * @return bool
 */
function wi_turnstile_verify( $token ) {
	if ( ! wi_turnstile_configured() ) {
		return true;
	}
	$token = (string) $token;
	if ( '' === $token ) {
		// No token at all (script blocked by an ad-/privacy-blocker, very old browser, or a
		// bot that skips the widget entirely) — real visitors must not be locked out for
		// this, so let it through.
		//
		// Measured 2026-07-31, correcting an earlier claim here that a honeypot and rate
		// limits stay as backstop on this path — they do not: the honeypot (name="full_name")
		// is enforced server-side only in webinarignition_register_fallback_callback() (the
		// no-JS admin_post path). On the three AJAX lead endpoints that call this function it
		// is a client-side abort only; its value reaches the server inside
		// wiRegForm['full_name'] and is overwritten in callback.php rather than checked. The
		// only rate limit in callback.php guards the fresh-nonce endpoint, not lead
		// submission. So a bot that posts straight to admin-ajax and omits the field is not
		// blocked by anything here. Whether to reject empty tokens is a product decision
		// (bot blocking vs. losing real registrations behind blocked scripts) and is open in
		// plans/HAUSAUFGABE.md — do not tighten this without that answer.
		return true;
	}
	$ip       = isset( $_SERVER['REMOTE_ADDR'] ) ? preg_replace( '/[^0-9a-fA-F:.]/', '', wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$response = wp_remote_post(
		'https://challenges.cloudflare.com/turnstile/v0/siteverify',
		array(
			'timeout' => 8,
			'body'    => array(
				'secret'   => wi_turnstile_secret_key(),
				'response' => $token,
				'remoteip' => $ip,
			),
		)
	);
	if ( is_wp_error( $response ) ) {
		wi_turnstile_note_outage( 'network_error: ' . $response->get_error_message() );
		return true;
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	if ( $code < 200 || $code >= 300 ) {
		wi_turnstile_note_outage( 'http_status: ' . $code );
		return true;
	}
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( ! is_array( $data ) ) {
		wi_turnstile_note_outage( 'unparsable_response' );
		return true;
	}
	return ! empty( $data['success'] );
}

/**
 * Local-only record of a Turnstile outage (service unreachable / bad answer) — never leaves
 * this site. Keeps a rolling count + last detail in an option so an admin can see "did this
 * actually happen" without server log access.
 *
 * @param string $detail Short machine reason (network_error/http_status/unparsable_response).
 */
function wi_turnstile_note_outage( $detail ) {
	$detail = sanitize_text_field( (string) $detail );
	error_log( 'WebinarIgnition: Turnstile check unavailable, submission allowed through (' . $detail . ')' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	$count = (int) get_option( 'webinarignition_turnstile_outage_count', 0 );
	update_option(
		'webinarignition_turnstile_outage_last',
		array(
			'time'   => time(),
			'detail' => $detail,
		),
		false
	);
	update_option( 'webinarignition_turnstile_outage_count', $count + 1, false );
}

/**
 * Print the invisible Turnstile widget + the Cloudflare script tag once per page. No-op
 * when not configured, so existing pages render byte-identical to before.
 *
 * @param string $field_id DOM id for the widget mount point (kept unique per form on the page).
 */
function wi_turnstile_render_widget( $field_id = 'wi_turnstile_widget' ) {
	if ( ! wi_turnstile_configured() ) {
		return;
	}
	static $script_printed = false;
	printf(
		'<div id="%1$s" class="cf-turnstile wi-turnstile-widget" data-sitekey="%2$s" data-size="invisible" data-callback="wiTurnstileOnToken" data-error-callback="wiTurnstileOnError" style="display:none;"></div>',
		esc_attr( $field_id ),
		esc_attr( wi_turnstile_site_key() )
	);
	if ( ! $script_printed ) {
		$script_printed = true;
		echo '<script>window.wiTurnstileToken="";function wiTurnstileOnToken(t){window.wiTurnstileToken=t||"";}function wiTurnstileOnError(){window.wiTurnstileToken="";}</script>';
		echo '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>';
	}
}
