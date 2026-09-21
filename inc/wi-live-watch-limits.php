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
	if ( function_exists( 'wi_license_is_freemius_trial' ) && wi_license_is_freemius_trial() ) {
		return 0;
	}
	// Aus der Tabelle: inc/wi-plan-matrix.php. Zwei Spalten, weil 0 Sekunden zweierlei heissen
	// kann — "kein Deckel" bei einem Plan, der 100ms hat, und "gar kein 100ms" bei einem, der
	// es nicht hat. Nach aussen bleibt es wie bisher eine einzige Zahl: 0 = kein Deckel.
	$slug = wi_plan_slug();
	if ( ! wi_plan_can( 'hms_available', $slug ) ) {
		return 0;
	}
	return wi_plan_value( 'hms_seconds', $slug );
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
 * ── The attendee watch budget was removed on 23.08.2026 ──────────────────────────
 *
 * It counted seconds per attendee ($lead_id) and, on an Essential site, threw the
 * ATTENDEE out of the room after five minutes and locked them out for two hours.
 * That punished the wrong person: the visitor never bought anything, the host did.
 * The plan limit now runs as a room clock on the host side — see
 * wi_live_room_time_limit_seconds() and the auto-close lock further down.
 *
 * These functions stay behind as no-ops on purpose. Every call site is wrapped in
 * function_exists(), and several of them fall back to reading the old
 * wi_lead_watch_time_<lead> option directly when the function is gone — so deleting
 * them outright would leave any site that still carries those rows blocking its
 * attendees. Returning zero here is what actually switches the budget off, everywhere,
 * including on old data.
 */
function wi_live_watch_get_used_seconds( $lead_id, $is_global_hms = false ) {
	return 0;
}

function wi_live_watch_lead_counter_reset_if_new_day( $lead_id, $is_global_hms = false ) {
}

function wi_live_watch_lead_touch_page_session( $lead_id, $is_global_hms = false ) {
}

function wi_live_watch_lead_cooldown_expires_at( $lead_id, $is_global_hms = false ) {
	return 0;
}

function wi_live_watch_lead_cooldown_remaining_seconds( $lead_id, $is_global_hms = false ) {
	return 0;
}

function wi_live_watch_lead_start_cooldown( $lead_id, $seconds = 3600, $is_global_hms = false ) {
}

function wi_live_watch_lead_should_hide_video_room( $lead_id, $is_global_hms = false ) {
	return false;
}

/**
 * Human-readable cap for host-facing copy (matches wi_live_watch_limit_effective_seconds).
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
 * The room heartbeat keeps answering so a page that was already open when this shipped
 * does not sit there retrying — but it counts nothing and blocks nobody.
 */
function wi_live_watch_ajax_heartbeat() {
	$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
	if ( ! wp_verify_nonce( $nonce, 'wi_live_watch_heartbeat' ) ) {
		wp_send_json_error( array( 'message' => 'nonce' ), 403 );
	}
	wp_send_json_success(
		array(
			'remaining' => 0,
			'used'      => 0,
			'blocked'   => false,
			'cooldown'  => 0,
		)
	);
}

/**
 * Same for the end-of-session ping: acknowledged, no cooldown started.
 */
function wi_live_watch_ajax_finalize() {
	$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
	if ( ! wp_verify_nonce( $nonce, 'wi_live_watch_finalize' ) ) {
		wp_send_json_error( array( 'message' => 'nonce' ), 403 );
	}
	wp_send_json_success( array( 'cooldown' => 0 ) );
}


/**
 * ── The room clock ───────────────────────────────────────────────────────────────
 *
 * The plan limit that used to sit on the attendee now sits where the cost actually is:
 * on the broadcast. ULTIMATE Essential may send for 45 minutes per broadcast (Freemius
 * feature 15388); every other paid plan is uncapped.
 *
 * It runs on the server, not in a browser tab. The master switch is the only thing that
 * moves it:
 *
 *   → live       the clock runs
 *   → countdown  it pauses, and keeps what it has (the host stepped out, not finished)
 *   → replay     same as countdown — a replay is not a broadcast
 *   → closed     the broadcast is over; the next one starts with a full 45 again
 *
 * Time is never banked. That gives the simple sentence a host can hold on to:
 * one 45-minute webinar every two hours.
 *
 * @return int Seconds per broadcast, 0 when this plan has no room-time limit.
 */
function wi_live_room_time_limit_seconds() {
	$seconds = 0;

	if ( function_exists( 'webinarignition_fs' ) && webinarignition_fs()->is__premium_only()
		&& ! ( function_exists( 'wi_license_is_freemius_trial' ) && wi_license_is_freemius_trial() ) ) {
		// Aus der Tabelle: Spalte room_seconds. Die 45 Minuten stehen dort einmal, mit der
		// Freemius-Feature-Nummer daneben — nicht mehr hier und dort in zwei Fassungen.
		$seconds = wi_plan_value( 'room_seconds' );
	}

	/**
	 * The filter sits at the END, past every early exit, so a staging site that is not on
	 * Essential can still be made to behave like one. A filter that only fires when the
	 * limit already applies cannot be used to test the limit — which is exactly how the
	 * first version of this went untested.
	 *
	 * @param int $seconds Room time per broadcast, 0 for no limit.
	 */
	return max( 0, (int) apply_filters( 'wi_live_room_time_limit_seconds', $seconds ) );
}

/**
 * Evergreen has no master switch to hang a clock on — every visitor starts their own
 * session — so the limit is applied to the length of the session itself.
 *
 * This runs in the PREVIEW as well, on purpose: a host who builds a 90-minute evergreen
 * webinar should see it stop at 45 while building it, not find out from the first real
 * attendee. The attendee is told nothing; for them the webinar is simply over.
 *
 * @param object $webinar_data Campaign object.
 * @return int Effective session length in MINUTES (0 when none is configured).
 */
function wi_live_room_evergreen_length_minutes( $webinar_data ) {
	$minutes = ( is_object( $webinar_data ) && ! empty( $webinar_data->auto_video_length ) )
		? (int) $webinar_data->auto_video_length
		: 0;
	if ( $minutes < 1 ) {
		return 0;
	}
	$cap = wi_live_room_time_limit_seconds();
	if ( $cap < 1 ) {
		return $minutes;
	}
	return min( $minutes, (int) floor( $cap / MINUTE_IN_SECONDS ) );
}

/**
 * @param int $campaign_id Webinar campaign id.
 * @return string
 */
function wi_live_room_clock_option_name( $campaign_id ) {
	return 'wi_live_room_clock_' . absint( $campaign_id );
}

/**
 * @param int $campaign_id Webinar campaign id.
 * @return array{accrued:int,started_at:int}
 */
function wi_live_room_clock_get( $campaign_id ) {
	$raw = get_option( wi_live_room_clock_option_name( $campaign_id ), array() );
	return array(
		'accrued'    => isset( $raw['accrued'] ) ? max( 0, (int) $raw['accrued'] ) : 0,
		'started_at' => isset( $raw['started_at'] ) ? max( 0, (int) $raw['started_at'] ) : 0,
	);
}

/**
 * Seconds this broadcast has used, including the stretch currently running.
 *
 * @param int $campaign_id Webinar campaign id.
 * @return int
 */
function wi_live_room_clock_used_seconds( $campaign_id ) {
	$clock = wi_live_room_clock_get( $campaign_id );
	$used  = $clock['accrued'];
	if ( $clock['started_at'] > 0 ) {
		$used += max( 0, time() - $clock['started_at'] );
	}
	return $used;
}

/**
 * @param int $campaign_id Webinar campaign id.
 * @return int Seconds left, 0 when spent. PHP_INT_MAX would be misleading, so an
 *             uncapped plan returns 0 as well — check the limit first.
 */
function wi_live_room_clock_remaining_seconds( $campaign_id ) {
	$cap = wi_live_room_time_limit_seconds();
	if ( $cap < 1 ) {
		return 0;
	}
	return max( 0, $cap - wi_live_room_clock_used_seconds( $campaign_id ) );
}

/**
 * Move the clock when the master switch moves. Call AFTER the new status is saved.
 *
 * @param int    $campaign_id Webinar campaign id.
 * @param string $new_switch New status.
 * @param string $old_switch Previous status.
 * @return void
 */
function wi_live_room_clock_on_switch( $campaign_id, $new_switch, $old_switch ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return;
	}
	$cap = wi_live_room_time_limit_seconds();
	if ( $cap < 1 ) {
		return;
	}
	$new_switch = (string) $new_switch;
	$old_switch = (string) $old_switch;
	if ( $new_switch === $old_switch ) {
		return;
	}
	$option = wi_live_room_clock_option_name( $campaign_id );
	$clock  = wi_live_room_clock_get( $campaign_id );

	// Leaving live: bank what ran, stop the timer, drop the pending auto-close.
	if ( 'live' === $old_switch && $clock['started_at'] > 0 ) {
		$clock['accrued']   += max( 0, time() - $clock['started_at'] );
		$clock['started_at'] = 0;
	}
	wp_clear_scheduled_hook( 'wi_live_room_clock_timeout', array( $campaign_id ) );

	// A closed webinar is a finished broadcast — the next one starts with the full budget.
	if ( 'closed' === $new_switch ) {
		delete_option( $option );
		return;
	}

	if ( 'live' === $new_switch ) {
		$remaining = max( 0, $cap - $clock['accrued'] );
		if ( $remaining < 1 ) {
			// Nothing left in this broadcast: end it rather than opening an empty room.
			wi_live_room_clock_auto_close( $campaign_id );
			return;
		}
		$clock['started_at'] = time();
		update_option( $option, $clock, false );
		wp_schedule_single_event( time() + $remaining, 'wi_live_room_clock_timeout', array( $campaign_id ) );
		return;
	}

	update_option( $option, $clock, false );
}

/**
 * The budget ran out: close the room and start the two-hour site-wide cooldown.
 *
 * The attendee is told nothing about why — for them the webinar is simply over. The host
 * gets the explanation in wp-admin (wi_live_watch_limit_render_admin_tab_notice_if_needed).
 *
 * @param int $campaign_id Webinar campaign id.
 * @return void
 */
function wi_live_room_clock_auto_close( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
		return;
	}
	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
	if ( ! is_object( $webinar_data ) ) {
		return;
	}
	if ( 'live' !== (string) ( $webinar_data->webinar_switch ?? '' ) ) {
		return;
	}
	$webinar_data->webinar_switch = 'closed';
	update_option( 'webinarignition_campaign_' . $campaign_id, $webinar_data );
	delete_option( wi_live_room_clock_option_name( $campaign_id ) );
	wi_live_watch_limit_set_auto_close_lock( $campaign_id );

	// Move the people who are in the room right now, instead of leaving them on a dead page.
	if ( function_exists( 'wi_node_push_master_switch_signal' ) ) {
		wi_node_push_master_switch_signal( $campaign_id, 'closed' );
	}
	wi_webinar_broadcast_status_to_node( (string) $campaign_id, 'closed', $webinar_data );
}
add_action( 'wi_live_room_clock_timeout', 'wi_live_room_clock_auto_close' );

/**
 * Option key: Unix timestamp until reopening from "closed" is allowed (after watch-limit auto-close).
 *
 * @param int $campaign_id Webinar campaign id.
 * @return string
 */
function wi_live_watch_limit_min_closed_option_name( $campaign_id ) {
	return 'wi_live_watch_min_closed_until_' . absint( $campaign_id );
}

/**
 * Site-wide reopen lock option (blocks go-live on every campaign while a watch-cap auto-close is cooling down).
 *
 * @return string
 */
function wi_live_watch_limit_global_reopen_option_name() {
	return 'wi_live_watch_global_reopen_until';
}

/**
 * @param int $campaign_id Webinar campaign id.
 * @return int Unix timestamp (0 if none).
 */
function wi_live_watch_limit_get_min_closed_until( $campaign_id ) {
	return (int) get_option( wi_live_watch_limit_min_closed_option_name( $campaign_id ), 0 );
}

/**
 * @return int Unix timestamp (0 if none).
 */
function wi_live_watch_limit_get_global_reopen_until() {
	return (int) get_option( wi_live_watch_limit_global_reopen_option_name(), 0 );
}

/**
 * After auto-close from watch limit, block switching away from "closed" until this time.
 * Also sets a site-wide go-live lock so other webinars cannot start live during the cooldown.
 *
 * @param int $campaign_id Webinar campaign id.
 * @return void
 */
function wi_live_watch_limit_set_auto_close_lock( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return;
	}
	$until = time() + 2 * HOUR_IN_SECONDS;
	update_option( wi_live_watch_limit_min_closed_option_name( $campaign_id ), $until, false );
	update_option( 'wi_live_watch_auto_closed_at_' . $campaign_id, time(), false );
	$global_until = wi_live_watch_limit_get_global_reopen_until();
	if ( $until > $global_until ) {
		update_option( wi_live_watch_limit_global_reopen_option_name(), $until, false );
	}
}

/**
 * Whether the current license applies a live watch cap (Plus / Plus VIP = no cap).
 *
 * @return bool
 */
function wi_live_watch_limit_site_has_watch_cap() {
	return (int) wi_live_watch_limit_seconds() > 0 || (int) wi_live_room_time_limit_seconds() > 0;
}

/**
 * Remove auto-close reopen lock for a campaign (e.g. after upgrade to unlimited).
 *
 * @param int $campaign_id Webinar campaign id.
 * @return void
 */
function wi_live_watch_limit_clear_auto_close_lock( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return;
	}
	delete_option( wi_live_watch_limit_min_closed_option_name( $campaign_id ) );
	delete_option( 'wi_live_watch_auto_closed_at_' . $campaign_id );
}

/**
 * Clear the site-wide go-live cooldown (e.g. after upgrade to unlimited live time).
 *
 * @return void
 */
function wi_live_watch_limit_clear_global_reopen_lock() {
	delete_option( wi_live_watch_limit_global_reopen_option_name() );
}

/**
 * True while site-wide go-live is blocked (min 2 hours after any watch-limit auto-close).
 *
 * @return bool
 */
function wi_live_watch_limit_is_globally_locked() {
	if ( ! wi_live_watch_limit_site_has_watch_cap() ) {
		wi_live_watch_limit_clear_global_reopen_lock();
		return false;
	}
	return wi_live_watch_limit_get_global_reopen_until() > time();
}

/**
 * True while reopen is blocked for this campaign (min 2 hours after auto-close).
 *
 * @param int $campaign_id Webinar campaign id.
 * @return bool
 */
function wi_live_watch_limit_is_reopen_blocked( $campaign_id ) {
	if ( ! wi_live_watch_limit_site_has_watch_cap() ) {
		wi_live_watch_limit_clear_auto_close_lock( $campaign_id );
		wi_live_watch_limit_clear_global_reopen_lock();
		return false;
	}
	$until = wi_live_watch_limit_get_min_closed_until( absint( $campaign_id ) );
	return $until > time();
}

/**
 * Localized datetime string for a Unix until-timestamp.
 *
 * @param int $until Unix timestamp.
 * @return string
 */
function wi_live_watch_limit_format_until( $until ) {
	$until = (int) $until;
	if ( $until < 1 ) {
		return '';
	}
	if ( function_exists( 'wp_date' ) ) {
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $until );
	}
	return (string) gmdate( 'Y-m-d H:i', $until );
}

/**
 * Host-facing message when go-live is blocked by the watch-limit cooldown.
 *
 * @param int $until Unix timestamp when live may start again.
 * @return string Escaped message (may include HTML link).
 */
function wi_live_watch_limit_blocked_go_live_message( $until = 0 ) {
	$until = (int) $until;
	if ( $until < 1 ) {
		$until = wi_live_watch_limit_get_global_reopen_until();
	}
	$when = wi_live_watch_limit_format_until( $until );
	$upgrade = '';
	if ( function_exists( 'wi_premium_live_admin_watch_upgrade_url' ) ) {
		$upgrade = (string) wi_premium_live_admin_watch_upgrade_url();
	}
	if ( '' === $upgrade && defined( 'WEBINARIGNITION_UPGRADE_LINK' ) ) {
		$upgrade = (string) WEBINARIGNITION_UPGRADE_LINK;
	}
	$msg = sprintf(
		/* translators: %s: localized date/time when live sessions may start again. */
		esc_html__( '100ms live limit reached. Starting a new 100ms live session stays locked until %s. YouTube and other embeds stay available.', 'webinar-ignition' ),
		esc_html( $when )
	);
	if ( '' !== $upgrade ) {
		$msg .= ' <a href="' . esc_url( $upgrade ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Upgrade to skip the wait and go live now', 'webinar-ignition' ) . '</a>';
	}
	return $msg;
}

/**
 * Plain-text variant for AJAX error payloads (no HTML).
 *
 * @param int $until Unix timestamp when live may start again.
 * @return string
 */
function wi_live_watch_limit_blocked_go_live_message_plain( $until = 0 ) {
	return wp_strip_all_tags( wi_live_watch_limit_blocked_go_live_message( $until ) );
}

/**
 * HTML notice for dashboard when reopen is temporarily blocked.
 *
 * @param int      $campaign_id Webinar campaign id.
 * @param object|null $webinar_data Campaign object.
 * @return string
 */
function wi_live_watch_limit_render_admin_tab_notice_if_needed( $campaign_id, $webinar_data ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 || ! is_object( $webinar_data ) ) {
		return '';
	}
	if ( ! wi_live_watch_limit_site_has_watch_cap() ) {
		return '';
	}
	// On a plan with a room clock the limit is about broadcasting, so every campaign is
	// affected. Without one it is the 100ms cap, and only 100ms campaigns see the notice.
	if ( wi_live_room_time_limit_seconds() < 1
		&& ( ! function_exists( 'wi_webinar_uses_100ms_video_integration' ) || ! wi_webinar_uses_100ms_video_integration( $webinar_data ) ) ) {
		return '';
	}

	$global_locked = wi_live_watch_limit_is_globally_locked();
	$camp_locked   = wi_live_watch_limit_is_reopen_blocked( $campaign_id );
	$is_closed     = ( 'closed' === (string) ( $webinar_data->webinar_switch ?? '' ) );

	if ( ! $global_locked && ! ( $camp_locked && $is_closed ) ) {
		return '';
	}

	$until = $global_locked ? wi_live_watch_limit_get_global_reopen_until() : wi_live_watch_limit_get_min_closed_until( $campaign_id );
	$when  = wi_live_watch_limit_format_until( $until );
	$upgrade = '';
	if ( function_exists( 'wi_premium_live_admin_watch_upgrade_url' ) ) {
		$upgrade = (string) wi_premium_live_admin_watch_upgrade_url();
	}
	if ( '' === $upgrade && defined( 'WEBINARIGNITION_UPGRADE_LINK' ) ) {
		$upgrade = (string) WEBINARIGNITION_UPGRADE_LINK;
	}

	if ( $global_locked ) {
		$msg = sprintf(
			/* translators: %s: localized date/time when live sessions may start again. */
			esc_html__( 'This account hit its 100ms live watch limit. Starting a new 100ms live session is locked until %s. YouTube and other embeds are not affected.', 'webinar-ignition' ),
			esc_html( $when )
		);
	} else {
		$msg = sprintf(
			/* translators: %s: localized date/time when the host may reopen the webinar. */
			esc_html__( 'This webinar was ended automatically after the live watch limit reached zero. It stays closed for at least two hours. You can change the status again after %s.', 'webinar-ignition' ),
			esc_html( $when )
		);
	}
	if ( '' !== $upgrade ) {
		$msg .= ' <a href="' . esc_url( $upgrade ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Upgrade to skip the wait and go live now', 'webinar-ignition' ) . '</a>';
	}
	return '<div class="notice notice-warning wi-live-watch-reopen-notice" style="margin:8px 0 14px;padding:12px 14px;border-left:4px solid #d63638;"><p style="margin:0;">' . $msg . '</p></div>';
}

/**
 * Notify Node CTA service that webinar status changed (shared with master switch AJAX).
 *
 * @param string               $webinar_id Campaign id as string.
 * @param string               $webinar_switch New status slug.
 * @param object               $webinar_data Campaign object.
 * @return array{ ok: bool, error: string }
 */
function wi_webinar_broadcast_status_to_node( $webinar_id, $webinar_switch, $webinar_data ) {
	$node_ok  = true;
	$node_err = '';
	if ( ! is_object( $webinar_data ) ) {
		return array( 'ok' => false, 'error' => 'no_webinar' );
	}
	$notification_service_url = function_exists( 'wi_node_get_cta_updated_url' ) ? wi_node_get_cta_updated_url() : 'https://rt.webinarignition.com/cta-updated';
	$data                       = function_exists( 'wi_node_cta_broadcast_body' )
		? wi_node_cta_broadcast_body(
			$webinar_id,
			array(
				'action'                => 'webinar_status_updated',
				'kind'                  => 'webinar_status_updated',
				'webinar_switch_status' => $webinar_switch,
				'title'                 => $webinar_data->webinarURLName2,
			)
		)
		: array(
			'id'                    => 'webinarID-' . $webinar_id,
			'webinar_id'            => (string) $webinar_id,
			'site'                  => site_url(),
			'action'                => 'webinar_status_updated',
			'kind'                  => 'webinar_status_updated',
			'webinar_switch_status' => $webinar_switch,
			'title'                 => $webinar_data->webinarURLName2,
			'timestamp'             => current_time( 'c' ),
		);
	$response = function_exists( 'wi_node_wp_remote_post_json_logged' )
		? wi_node_wp_remote_post_json_logged(
			$notification_service_url,
			array(
				'method'  => 'POST',
				'headers' => wi_node_realtime_json_headers(),
				'body'    => wp_json_encode( $data ),
				'timeout' => 15,
			)
		)
		: wp_remote_post(
			$notification_service_url,
			array(
				'method'  => 'POST',
				'headers' => wi_node_realtime_json_headers(),
				'body'    => wp_json_encode( $data ),
				'timeout' => 15,
			)
		);
	if ( is_wp_error( $response ) ) {
		$node_ok  = false;
		$node_err = $response->get_error_message();
	} else {
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			$node_ok  = false;
			$node_err = 'Notification HTTP ' . $code;
		}
	}
	return array( 'ok' => $node_ok, 'error' => $node_err );
}

// The wi_vwatch visitor cookie went with the attendee budget: it existed only to give an
// anonymous browser a quota bucket. No quota, no cookie — one less thing set on a visitor.
add_action( 'wp_ajax_wi_live_watch_heartbeat', 'wi_live_watch_ajax_heartbeat' );
add_action( 'wp_ajax_nopriv_wi_live_watch_heartbeat', 'wi_live_watch_ajax_heartbeat' );
add_action( 'wp_ajax_wi_live_watch_finalize', 'wi_live_watch_ajax_finalize' );
add_action( 'wp_ajax_nopriv_wi_live_watch_finalize', 'wi_live_watch_ajax_finalize' );
