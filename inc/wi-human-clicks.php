<?php
/**
 * Human-only click counting — a stricter SECOND counter beside the existing one.
 *
 * Why this exists
 * ---------------
 * The existing counter (wi_funnel_daily step "cta_click", fed by assets/wi-funnel-events.js)
 * counts every anonymous POST that arrives. Measured on the demo 2026-09-30, campaign 15:
 * 30 "cta_click" against 131 "cta_impression" — about 23 %, a rate no real room reaches.
 * Three things make that number unusable as "the participant liked the offer":
 *
 *   1. Bots. In 7 days the mail click path /gh/c/ took 214 blocked and 26 through requests,
 *      mostly with self-declared scanner user agents (curl, python-requests, MailTester,
 *      MSIE 8, Gecko/20021204). The Cloudflare challenge on that path was removed on
 *      2026-09-30 so the link works everywhere — those requests now reach WordPress.
 *   2. Three buttons, one opinion. Each offer pane carries its own cta_index, and the old
 *      dedupe key is built from that index — so one human who taps all three buttons is
 *      counted three times.
 *   3. Reloads and prefetches. The old dedupe only lasts 30 seconds, then the same click
 *      counts again.
 *
 * What this file adds
 * -------------------
 * A NEW step "cta_click_human" beside the old one. Nothing of the old counting is changed,
 * removed or renamed: both numbers can be compared side by side.
 *
 * A click is counted as human only when all of these hold:
 *   - Proof of interaction: the browser first reports a trusted gesture (isTrusted) at least
 *     1.2 s after the page started, and exchanges it for a proof mark. A page that is only
 *     fetched is never a click.
 *   - Minimum time: the signed page token must be at least 1 s old when the proof is claimed
 *     (a click that cannot follow a human reading the page).
 *   - The visitor never touched the honeypot: an invisible link that only a link walker follows.
 *   - The user agent is not an obvious non-browser client. The UA is READ, never faked — a test
 *     that fakes its own UA measures its own lie (link proof, 2026-09-30).
 *   - One click per participant and campaign: the FIRST click wins, so three buttons give one
 *     answer, and a reload or a double click adds nothing.
 *
 * Honest limit (must be said, not hidden): this does not *prove* a human. It excludes the
 * cheap machines — link walkers, blind POSTs, curl/python. A bot that renders the page and
 * drives a real browser can still pass. The number therefore means "not recognised as a
 * machine, and behaved like one person" — never "proven buyer".
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The funnel step this file writes. Deliberately a NEW key: the old "cta_click" row stays.
 *
 * @return string
 */
function wi_human_click_step() {
	return 'cta_click_human';
}

/**
 * Minimum seconds between page render and human proof (server side).
 *
 * @return int
 */
function wi_human_click_min_seconds() {
	return 1;
}

/**
 * Obvious non-browser clients. Read, never faked.
 *
 * Deliberately narrow: only clients that name themselves. Anything unclear stays "not a bot",
 * so a real visitor is never swallowed by an over-eager filter. The bot test runs FIRST in the
 * caller, because a crawler that claims to be Chrome must not slip through the browser branch.
 *
 * @return string
 */
function wi_human_click_bot_pattern() {
	return '/curl\/|wget\/|python-requests|python\/|aiohttp|httpx|scrapy|libwww-perl|go-http-client|node-fetch|okhttp|axios|java\/|headlesschrome|phantomjs|mailtester|gecko\/2002|msie [6-8]\./i';
}

/**
 * Visitor fingerprint for this request — same shape the funnel already uses elsewhere:
 * IP address and user agent, hashed, nothing stored in the clear.
 *
 * @return string 32-character md5.
 */
function wi_human_click_visitor_key() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	return md5( $ip . '|' . $ua );
}

/**
 * Transient key that marks one fingerprint as a machine for a day.
 *
 * @return string
 */
function wi_human_click_marked_bot_key() {
	return 'wi_hc_bot_' . wi_human_click_visitor_key();
}

/**
 * Is this request an obvious machine?
 *
 * @return bool
 */
function wi_human_click_is_bot() {
	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? trim( (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	if ( '' === $ua || 'Mozilla/5.0' === $ua ) {
		return true; // no UA at all, or the bare stub a scanner sends
	}
	if ( preg_match( wi_human_click_bot_pattern(), $ua ) ) {
		return true;
	}
	// The honeypot was walked by this fingerprint → it is not a human.
	return (bool) get_transient( wi_human_click_marked_bot_key() );
}

/**
 * The honeypot: an invisible link, and the only thing a link walker reliably does.
 *
 * A human cannot see it, tap it or tab to it (aria-hidden, tabindex -1, clipped off-screen).
 * A scanner that reads markup and follows every href lands on it. Whoever lands on it is
 * marked for a day, so every later click from that fingerprint stays out of the new counter.
 * This is the classic honeypot; it costs one hidden <a> and one 204 response.
 *
 * @return void
 */
function wi_human_click_maybe_honeypot_hit() {
	if ( empty( $_GET['wi_hc_pot'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	set_transient( wi_human_click_marked_bot_key(), 1, DAY_IN_SECONDS );
	nocache_headers();
	status_header( 204 );
	exit;
}
// Called at file scope, NOT on an init hook: this file is included from init priority 1
// (webinarignition.php → add_action('init', 'webinar_ignition', 1)), so a hook registered here
// for init priority 0 would be added after init had already run and would never fire. The check
// itself is one empty() on a query argument.
wi_human_click_maybe_honeypot_hit();

/**
 * Signed page token. Stateless by design: an HMAC over campaign and issue time, signed with
 * the site salt, so nothing is stored and a cache flush cannot lose it.
 *
 * @param int $webinar_id Campaign ID.
 * @return string
 */
function wi_human_click_page_token( $webinar_id ) {
	$webinar_id = absint( $webinar_id );
	$issued     = time();
	$sig        = hash_hmac( 'sha256', $webinar_id . '|' . $issued, wp_salt( 'wi_human_click' ) );
	return $issued . '.' . substr( $sig, 0, 32 );
}

/**
 * Verify a page token: correct signature, old enough to follow a human read, not stale.
 *
 * @param string $token      Token printed into the page.
 * @param int    $webinar_id Campaign ID.
 * @return bool
 */
function wi_human_click_token_valid( $token, $webinar_id ) {
	$webinar_id = absint( $webinar_id );
	$token      = (string) $token;
	if ( '' === $token || false === strpos( $token, '.' ) ) {
		return false;
	}
	$parts = explode( '.', $token, 2 );
	$issued = absint( $parts[0] );
	$sig    = isset( $parts[1] ) ? (string) $parts[1] : '';
	if ( $issued < 1 || strlen( $sig ) < 16 ) {
		return false;
	}
	$age = time() - $issued;
	if ( $age < wi_human_click_min_seconds() ) {
		return false; // faster than a human can read → not a human
	}
	if ( $age > 6 * HOUR_IN_SECONDS ) {
		return false;
	}
	$expect = substr( hash_hmac( 'sha256', $webinar_id . '|' . $issued, wp_salt( 'wi_human_click' ) ), 0, 32 );
	return hash_equals( $expect, $sig );
}

/**
 * Proof transient key: one fingerprint, one campaign.
 *
 * @param int $webinar_id Campaign ID.
 * @return string
 */
function wi_human_click_proof_key( $webinar_id ) {
	return 'wi_hc_ok_' . absint( $webinar_id ) . '_' . wi_human_click_visitor_key();
}

/**
 * Has this fingerprint exchanged a valid page token for a proof in the last hour?
 *
 * @param int $webinar_id Campaign ID.
 * @return bool
 */
function wi_human_click_has_proof( $webinar_id ) {
	return (bool) get_transient( wi_human_click_proof_key( $webinar_id ) );
}

/**
 * AJAX: exchange a valid page token for a proof mark.
 *
 * A bare POST without a rendered page cannot do this: the token is signed, and it must be old
 * enough that a human could have looked at the page.
 *
 * @return void
 */
function wi_human_click_proof_ajax() {
	$webinar_id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$token      = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

	if ( $webinar_id < 1 || ! wi_human_click_token_valid( $token, $webinar_id ) || wi_human_click_is_bot() ) {
		wp_send_json_error( array( 'message' => 'not_human' ), 403 );
	}
	set_transient( wi_human_click_proof_key( $webinar_id ), 1, HOUR_IN_SECONDS );
	wp_send_json_success( array( 'human' => true ) );
}
add_action( 'wp_ajax_nopriv_wi_human_proof', 'wi_human_click_proof_ajax' );
add_action( 'wp_ajax_wi_human_proof', 'wi_human_click_proof_ajax' );

/**
 * AJAX: count ONE human click per participant and campaign. The FIRST click wins.
 *
 * @return void
 */
function wi_human_click_ajax() {
	$webinar_id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$lead_raw   = isset( $_POST['lead'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['lead'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$token      = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$cta_index  = isset( $_POST['cta_index'] ) ? substr( sanitize_key( wp_unslash( (string) $_POST['cta_index'] ) ), 0, 16 ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

	if ( $webinar_id < 1 ) {
		wp_send_json_error( array( 'message' => 'bad_request' ), 400 );
	}
	// The proof must exist AND the token must still be sound — a replayed payload with an old
	// token is refused as soon as the token's window has passed.
	if ( ! wi_human_click_has_proof( $webinar_id ) || ! wi_human_click_token_valid( $token, $webinar_id ) ) {
		wp_send_json_error( array( 'message' => 'no_proof' ), 403 );
	}
	$counted = wi_human_click_count( $webinar_id, $lead_raw );
	wp_send_json_success(
		array(
			'counted'   => (bool) $counted,
			'cta_index' => $cta_index,
		)
	);
}
add_action( 'wp_ajax_nopriv_wi_human_click', 'wi_human_click_ajax' );
add_action( 'wp_ajax_wi_human_click', 'wi_human_click_ajax' );

/**
 * Count the click once — the FIRST one wins, whatever button it came from.
 *
 * @param int    $webinar_id Campaign ID.
 * @param string $lead_raw   Lead identifier the room posted (hash_ID / lid / numeric ID).
 * @return bool True when this click was counted.
 */
function wi_human_click_count( $webinar_id, $lead_raw = '' ) {
	$webinar_id = absint( $webinar_id );
	$step       = wi_human_click_step();
	if ( $webinar_id < 1 || '' === $step ) {
		return false;
	}
	if ( wi_human_click_is_bot() || ! wi_human_click_has_proof( $webinar_id ) ) {
		return false;
	}

	// One answer per participant. A known lead stays a known lead; without one the fingerprint
	// stands in for the person. The show window is part of the key, so the next show of the
	// same campaign is a fresh answer instead of a silently blocked one.
	$scope = ( '' !== (string) $lead_raw ) ? 'l' . md5( (string) $lead_raw ) : 'v' . wi_human_click_visitor_key();
	$show  = function_exists( 'wi_funnel_window_start_day' ) ? (string) wi_funnel_window_start_day( $webinar_id ) : '';
	$mark  = 'wi_hc1_' . $webinar_id . '_' . md5( $scope . '|' . $show ) . '_' . $step;

	if ( wi_durable_mark_get( $mark ) ) {
		return false; // second button, reload or double click — the answer is already in
	}
	// A durable mark, not a transient: this guard is the whole point of the new number, and a
	// cache flush must not turn it back into the counter it was meant to replace (#A1451).
	wi_durable_mark_set( $mark, 1, 90 * DAY_IN_SECONDS );

	if ( function_exists( 'wi_funnel_bump' ) ) {
		wi_funnel_bump( $webinar_id, $step );
	}
	/**
	 * One human click was counted.
	 *
	 * @param int $webinar_id Campaign ID.
	 * @param int $lead_raw   Lead identifier as posted.
	 */
	do_action( 'wi_human_click_counted', $webinar_id, $lead_raw );
	return true;
}

/**
 * Arm the honeypot for this request. Called from the room enqueue path.
 *
 * @return void
 */
function wi_human_click_arm_honeypot() {
	$GLOBALS['wi_hc_pot_armed'] = true;
}

/**
 * Print the invisible honeypot link. Only when a room armed it.
 *
 * @return void
 */
function wi_human_click_print_honeypot() {
	if ( empty( $GLOBALS['wi_hc_pot_armed'] ) ) {
		return;
	}
	$url = add_query_arg( 'wi_hc_pot', '1', home_url( '/' ) );
	echo '<a class="wi-hc-pot" href="' . esc_url( $url ) . '" aria-hidden="true" tabindex="-1" rel="nofollow noindex"'
		. ' style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap">'
		. esc_html__( 'More information', 'webinar-ignition' ) . '</a>';
}
add_action( 'wp_footer', 'wi_human_click_print_honeypot', 99 );
