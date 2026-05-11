<?php
/**
 * Live webinar session watch limits (admin countdown + timeover tracking).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Freemius / legacy plan slug for watch-limit rules (same source as 100ms gate where possible).
 *
 * @return string
 */
function wi_live_watch_plan_slug() {
	if ( function_exists( 'wi_100ms_freemius_plan_slug' ) ) {
		return wi_100ms_freemius_plan_slug();
	}
	if ( ! function_exists( 'webinarignition_fs' ) || ! webinarignition_fs()->is__premium_only() || ! class_exists( 'WebinarignitionLicense' ) ) {
		return '';
	}
	$level = WebinarignitionLicense::webinarignition_get_license_level();
	if ( ! is_object( $level ) ) {
		return '';
	}
	if ( ! empty( $level->name ) ) {
		return (string) $level->name;
	}
	if ( ! empty( $level->slug ) && 'free' !== $level->slug ) {
		return (string) $level->slug;
	}
	return '';
}

/**
 * Max watch seconds for live session limits (Essential = 5 min, Ultimate = 40 min, Unlimited Plus = no cap).
 *
 * @return int 0 when no limit applies.
 */
function wi_live_watch_limit_seconds() {
	if ( ! function_exists( 'webinarignition_fs' ) || ! webinarignition_fs()->is__premium_only() ) {
		return 0;
	}
	$slug = wi_live_watch_plan_slug();
	// Ultimate Unlimited Plus / Plus VIP: unlimited conferencing (no WI-side cap).
	if ( in_array( $slug, array( 'ultimate_powerup_tier3a', 'ultimate_powerup_tier4a' ), true ) ) {
		return 0;
	}
	if ( 'ultimate_powerup_tier1a' === $slug ) {
		return 5 * MINUTE_IN_SECONDS;
	}
	$ultimate_family = array(
		'ultimate_powerup',
		'ultimate_powerup_tier2a',
	);
	if ( in_array( $slug, $ultimate_family, true ) ) {
		return 40 * MINUTE_IN_SECONDS;
	}
	// Legacy WI.com row (slug on object, no Freemius plan name).
	if ( class_exists( 'WebinarignitionLicense' ) ) {
		$level = WebinarignitionLicense::webinarignition_get_license_level();
		if ( is_object( $level ) && ! empty( $level->is_premium ) && 'free' !== ( $level->switch ?? 'free' ) ) {
			$legacy = (string) ( $level->slug ?? '' );
			if ( 'ultimate_powerup_tier1a' === $legacy ) {
				return 5 * MINUTE_IN_SECONDS;
			}
			if ( 'onetimepro' === $legacy || '' === $legacy ) {
				return 0;
			}
			if ( in_array( $legacy, array( 'ultimate_powerup_tier3a', 'ultimate_powerup_tier4a' ), true ) ) {
				return 0;
			}
			if ( 'free' !== $legacy ) {
				return 40 * MINUTE_IN_SECONDS;
			}
		}
	}
	return 0;
}

/**
 * Watch limit after optional Helper plugin override (short 5-minute cap for QA).
 *
 * @return int
 */
function wi_live_watch_limit_effective_seconds() {
	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	if ( is_plugin_active( 'webinar-ignition-helper/webinar-ignition-helper.php' ) ) {
		return 300;
	}
	return wi_live_watch_limit_seconds();
}

/**
 * Load the live-room countdown partial (circle timer markup + script localize).
 *
 * @return bool
 */
function wi_live_admin_countdown_partial_enabled() {
	return wi_live_watch_limit_seconds() > 0;
}

/**
 * Cookie name for anonymous global 100ms watch budget (one pool per browser).
 *
 * @return string
 */
function wi_live_watch_visitor_cookie_name() {
	return 'wi_vwatch';
}

/**
 * Issue anonymous visitor cookie once per browser (must run before HTML output; do not set from templates).
 *
 * @return void
 */
function wi_live_watch_maybe_issue_visitor_cookie() {
	if ( wp_doing_ajax() || wp_doing_cron() ) {
		return;
	}
	if ( is_user_logged_in() ) {
		return;
	}
	// Only on webinar-style front requests (avoid setting cookies on every blog page).
	if ( ! isset( $_GET['live'] ) && ! isset( $_GET['webinar'] ) ) {
		return;
	}
	$name = wi_live_watch_visitor_cookie_name();
	if ( ! empty( $_COOKIE[ $name ] ) ) {
		return;
	}
	if ( headers_sent() ) {
		return;
	}
	$tok  = bin2hex( random_bytes( 16 ) );
	$exp  = time() + YEAR_IN_SECONDS;
	$path = ( defined( 'COOKIEPATH' ) && COOKIEPATH ) ? COOKIEPATH : '/';
	$dom  = defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '';
	setcookie( $name, $tok, $exp, $path, $dom, is_ssl(), true );
	$_COOKIE[ $name ] = $tok;
}

/**
 * Stable bucket id for global 100ms quota: logged-in user id, else first-party cookie token (see init hook).
 *
 * @return string Empty only before init could set cookie (then quota_meta falls back to lid suffix).
 */
function wi_live_watch_global_bucket_key() {
	if ( is_user_logged_in() ) {
		return 'u' . (int) get_current_user_id();
	}
	$name = wi_live_watch_visitor_cookie_name();
	$raw  = isset( $_COOKIE[ $name ] ) ? wp_unslash( $_COOKIE[ $name ] ) : '';
	$tok  = sanitize_key( (string) $raw );
	if ( strlen( $tok ) < 16 ) {
		return '';
	}
	return 'c' . $tok;
}

/**
 * Option keys for daily watch quota (per-lead legacy vs global 100ms bucket).
 *
 * @param string $lead_id Lead hash from ?lid= (still required for nonce scope).
 * @param bool   $is_global_hms True when 100ms live/replay uses site-wide daily pool.
 * @return array<string,string>|null
 */
function wi_live_watch_quota_meta( $lead_id, $is_global_hms ) {
	$lead_s = sanitize_key( (string) $lead_id );
	if ( $is_global_hms ) {
		$bucket = wi_live_watch_global_bucket_key();
		if ( '' === $bucket ) {
			if ( '' === $lead_s ) {
				return null;
			}
			$bucket = $lead_s;
		}
		return array(
			'time'    => 'wi_hmsg_watch_time_' . $bucket,
			'day'     => 'wi_hmsg_watch_day_' . $bucket,
			'last_hb' => 'wi_hmsg_last_hb_' . $bucket,
			'anchor'  => 'wi_hmsg_anchor_' . $bucket,
			'cooldn'  => 'wi_hmsg_cooldown_' . $bucket,
		);
	}
	if ( '' === $lead_s ) {
		return null;
	}
	return array(
		'time'    => 'wi_lead_watch_time_' . $lead_s,
		'day'     => 'wi_lead_watch_day_' . $lead_s,
		'last_hb' => 'wi_lead_last_hb_ts_' . $lead_s,
		'anchor'  => 'wi_lead_watch_session_anchor_' . $lead_s,
		'cooldn'  => 'wi_lead_live_cooldown_until_' . $lead_s,
	);
}

/**
 * Seconds already consumed today for this quota bucket.
 *
 * @param string $lead_id Lead hash from ?lid=.
 * @param bool   $is_global_hms Global 100ms pool when true.
 * @return int
 */
function wi_live_watch_get_used_seconds( $lead_id, $is_global_hms = false ) {
	$keys = wi_live_watch_quota_meta( $lead_id, $is_global_hms );
	return $keys ? (int) get_option( $keys['time'], 0 ) : 0;
}

/**
 * Reset watch accumulator when the calendar day changes (site timezone).
 *
 * @param string $lead_id Lead hash from ?lid=.
 * @param bool   $is_global_hms Use global 100ms bucket when true.
 * @return void
 */
function wi_live_watch_lead_counter_reset_if_new_day( $lead_id, $is_global_hms = false ) {
	$keys = wi_live_watch_quota_meta( $lead_id, $is_global_hms );
	if ( null === $keys ) {
		return;
	}
	$today  = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d' ) : gmdate( 'Y-m-d' );
	$stored = (string) get_option( $keys['day'], '' );
	if ( $stored !== $today ) {
		update_option( $keys['time'], 0, false );
		update_option( $keys['day'], $today, false );
		delete_option( $keys['last_hb'] );
		delete_option( $keys['anchor'] );
	}
}

/**
 * Call when rendering the live-room countdown partial so accrued time matches a new browser load.
 *
 * @param string $lead_id Lead hash from ?lid=.
 * @param bool   $is_global_hms Global 100ms pool when true.
 * @return void
 */
function wi_live_watch_lead_touch_page_session( $lead_id, $is_global_hms = false ) {
	$keys = wi_live_watch_quota_meta( $lead_id, $is_global_hms );
	if ( null === $keys ) {
		return;
	}
	delete_option( $keys['last_hb'] );
	update_option( $keys['anchor'], time(), false );
}

/**
 * Human-readable cap for timeout / "webinar closed" copy (matches wi_live_watch_limit_effective_seconds).
 *
 * @return string
 */
function wi_live_watch_limit_display_string() {
	$watch_sec = function_exists( 'wi_live_watch_limit_effective_seconds' ) ? (int) wi_live_watch_limit_effective_seconds() : 0;
	if ( $watch_sec <= 0 ) {
		return __( 'your plan allowance', 'webinar-ignition' );
	}
	$mins = max( 1, (int) round( $watch_sec / MINUTE_IN_SECONDS ) );
	return sprintf(
		/* translators: %d: number of minutes */
		_n( '%d minute', '%d minutes', $mins, 'webinar-ignition' ),
		$mins
	);
}

/**
 * @param string $lead_id Lead hash.
 * @param bool   $is_global_hms Global 100ms pool when true.
 * @return int Unix timestamp when cooldown ends, 0 if none.
 */
function wi_live_watch_lead_cooldown_expires_at( $lead_id, $is_global_hms = false ) {
	$keys = wi_live_watch_quota_meta( $lead_id, $is_global_hms );
	if ( null === $keys ) {
		return 0;
	}
	return (int) get_option( $keys['cooldn'], 0 );
}

/**
 * @param string $lead_id Lead hash.
 * @param bool   $is_global_hms Global 100ms pool when true.
 * @return int Seconds remaining in cooldown, 0 if none / expired.
 */
function wi_live_watch_lead_cooldown_remaining_seconds( $lead_id, $is_global_hms = false ) {
	$keys = wi_live_watch_quota_meta( $lead_id, $is_global_hms );
	if ( null === $keys ) {
		return 0;
	}
	$until = (int) get_option( $keys['cooldn'], 0 );
	if ( $until <= 0 ) {
		return 0;
	}
	if ( $until <= time() ) {
		delete_option( $keys['cooldn'] );
		return 0;
	}
	return max( 0, $until - time() );
}

/**
 * Start 1-hour lockout after the teaser session hits the plan cap (called from AJAX / finalize).
 *
 * @param string $lead_id Lead hash.
 * @param int    $seconds Cooldown length (default 1 hour).
 * @param bool   $is_global_hms Global 100ms pool when true.
 * @return void
 */
function wi_live_watch_lead_start_cooldown( $lead_id, $seconds = 3600, $is_global_hms = false ) {
	$keys = wi_live_watch_quota_meta( $lead_id, $is_global_hms );
	if ( null === $keys ) {
		return;
	}
	update_option( $keys['cooldn'], time() + max( 60, absint( $seconds ) ), false );
}

/**
 * Block live / replay room (daily cap reached, or still inside post-cap cooldown window).
 *
 * @param string $lead_id Lead hash from ?lid=.
 * @param bool   $is_global_hms Global 100ms pool across all 100ms webinars for this browser/user.
 * @return bool
 */
function wi_live_watch_lead_should_hide_video_room( $lead_id, $is_global_hms = false ) {
	if ( ! function_exists( 'webinarignition_fs' ) || ! webinarignition_fs()->is__premium_only() ) {
		return false;
	}
	// Hosts / editors always see the room for setup and preview (budget still applies to attendees).
	if ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
		return false;
	}
	$lead_id = sanitize_key( (string) $lead_id );
	if ( '' === $lead_id ) {
		return false;
	}
	$cap = (int) wi_live_watch_limit_effective_seconds();
	if ( $cap <= 0 ) {
		return false;
	}
	if ( function_exists( 'wi_live_watch_lead_counter_reset_if_new_day' ) ) {
		wi_live_watch_lead_counter_reset_if_new_day( $lead_id, $is_global_hms );
	}
	$keys = wi_live_watch_quota_meta( $lead_id, $is_global_hms );
	if ( null === $keys ) {
		return false;
	}
	$used = (int) get_option( $keys['time'], 0 );
	if ( $used >= $cap ) {
		return true;
	}
	return wi_live_watch_lead_cooldown_remaining_seconds( $lead_id, $is_global_hms ) > 0;
}

/**
 * AJAX: persist live watch seconds while the room is open (100ms has no HTML5 timeupdate).
 */
function wi_live_watch_ajax_heartbeat() {
	$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
	if ( ! wp_verify_nonce( $nonce, 'wi_live_watch_heartbeat' ) ) {
		wp_send_json_error( array( 'message' => 'nonce' ), 403 );
	}
	$lead_id = isset( $_POST['lead_id'] ) ? sanitize_key( (string) wp_unslash( $_POST['lead_id'] ) ) : '';
	if ( '' === $lead_id || ! webinarignition_fs()->is__premium_only() ) {
		wp_send_json_error( array( 'message' => 'lead' ), 400 );
	}
	$watch_global = isset( $_POST['watch_quota_global'] ) && (int) $_POST['watch_quota_global'] === 1;
	if ( function_exists( 'wi_live_watch_lead_counter_reset_if_new_day' ) ) {
		wi_live_watch_lead_counter_reset_if_new_day( $lead_id, $watch_global );
	}
	$keys = wi_live_watch_quota_meta( $lead_id, $watch_global );
	if ( null === $keys ) {
		wp_send_json_error( array( 'message' => 'lead' ), 400 );
	}
	$cap = (int) wi_live_watch_limit_effective_seconds();
	if ( $cap <= 0 ) {
		wp_send_json_success(
			array(
				'remaining' => 0,
				'used'      => (int) get_option( $keys['time'], 0 ),
				'blocked'   => false,
				'cooldown'  => 0,
			)
		);
	}
	if ( wi_live_watch_lead_cooldown_remaining_seconds( $lead_id, $watch_global ) > 0 ) {
		wp_send_json_success(
			array(
				'remaining' => 0,
				'used'      => (int) get_option( $keys['time'], 0 ),
				'blocked'   => true,
				'cooldown'  => wi_live_watch_lead_cooldown_remaining_seconds( $lead_id, $watch_global ),
			)
		);
	}
	$now      = time();
	$last_ts  = (int) get_option( $keys['last_hb'], 0 );
	$anchor   = (int) get_option( $keys['anchor'], 0 );
	$used     = (int) get_option( $keys['time'], 0 );

	if ( $used >= $cap ) {
		wi_live_watch_lead_start_cooldown( $lead_id, 3600, $watch_global );
		wp_send_json_success(
			array(
				'remaining' => 0,
				'used'      => $used,
				'blocked'   => true,
				'cooldown'  => wi_live_watch_lead_cooldown_remaining_seconds( $lead_id, $watch_global ),
			)
		);
	}

	// First ping after a full page load uses session anchor so "used" tracks wall time (UI counts locally).
	if ( $last_ts < 1 ) {
		if ( $anchor < 1 ) {
			$anchor = $now;
			update_option( $keys['anchor'], $anchor, false );
		}
		$delta = max( 1, min( 120, $now - $anchor ) );
	} else {
		$delta = max( 1, min( 120, $now - $last_ts ) );
	}

	update_option( $keys['last_hb'], $now, false );
	$new_used = min( $cap, $used + $delta );
	update_option( $keys['time'], $new_used, false );

	if ( $new_used >= $cap ) {
		wi_live_watch_lead_start_cooldown( $lead_id, 3600, $watch_global );
		delete_option( $keys['anchor'] );
	}

	wp_send_json_success(
		array(
			'remaining' => max( 0, $cap - $new_used ),
			'used'      => $new_used,
			'blocked'   => $new_used >= $cap,
			'cooldown'  => $new_used >= $cap ? wi_live_watch_lead_cooldown_remaining_seconds( $lead_id, $watch_global ) : 0,
		)
	);
}

/**
 * AJAX: mark session finished (cap reached) and start cooldown.
 */
function wi_live_watch_ajax_finalize() {
	$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
	if ( ! wp_verify_nonce( $nonce, 'wi_live_watch_finalize' ) ) {
		wp_send_json_error( array( 'message' => 'nonce' ), 403 );
	}
	$lead_id = isset( $_POST['lead_id'] ) ? sanitize_key( (string) wp_unslash( $_POST['lead_id'] ) ) : '';
	if ( '' === $lead_id || ! webinarignition_fs()->is__premium_only() ) {
		wp_send_json_error( array( 'message' => 'lead' ), 400 );
	}
	$watch_global = isset( $_POST['watch_quota_global'] ) && (int) $_POST['watch_quota_global'] === 1;
	if ( function_exists( 'wi_live_watch_lead_counter_reset_if_new_day' ) ) {
		wi_live_watch_lead_counter_reset_if_new_day( $lead_id, $watch_global );
	}
	$keys = wi_live_watch_quota_meta( $lead_id, $watch_global );
	if ( null === $keys ) {
		wp_send_json_error( array( 'message' => 'lead' ), 400 );
	}
	$cap = (int) wi_live_watch_limit_effective_seconds();
	if ( $cap > 0 ) {
		update_option( $keys['time'], $cap, false );
	}
	delete_option( $keys['last_hb'] );
	delete_option( $keys['anchor'] );
	wi_live_watch_lead_start_cooldown( $lead_id, 3600, $watch_global );
	wp_send_json_success(
		array(
			'cooldown' => wi_live_watch_lead_cooldown_remaining_seconds( $lead_id, $watch_global ),
		)
	);
}

add_action( 'init', 'wi_live_watch_maybe_issue_visitor_cookie', 0 );
add_action( 'wp_ajax_wi_live_watch_heartbeat', 'wi_live_watch_ajax_heartbeat' );
add_action( 'wp_ajax_nopriv_wi_live_watch_heartbeat', 'wi_live_watch_ajax_heartbeat' );
add_action( 'wp_ajax_wi_live_watch_finalize', 'wi_live_watch_ajax_finalize' );
add_action( 'wp_ajax_nopriv_wi_live_watch_finalize', 'wi_live_watch_ajax_finalize' );
