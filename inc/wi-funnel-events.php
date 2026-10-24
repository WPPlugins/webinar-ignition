<?php
/**
 * P102 Funnel middle events (P1b): calendar_added, cta_click, offer_view, watch_ok + ITM-parity lead meta.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Extend chart stages with middle must-haves (kept after core steps for display merge).
 *
 * @return array<string>
 */
function wi_funnel_middle_steps() {
	return array( 'calendar_added', 'cta_click', 'cta_impression', 'offer_view', 'joined', 'exited', 'half_viewed', 'cta_seen' );
}

/**
 * Persist ITM-parity flag on a lead (transfer source for P2).
 *
 * @param int    $lead_id    Lead ID.
 * @param int    $webinar_id Campaign ID.
 * @param string $key        Meta key without prefix (joined|exited|half_viewed|cta_seen|online_secs).
 * @param mixed  $value      Value.
 * @return void
 */
function wi_funnel_itm_lead_flag( $lead_id, $webinar_id, $key, $value = 1 ) {
	$lead_id    = absint( $lead_id );
	$webinar_id = absint( $webinar_id );
	$key        = sanitize_key( $key );
	if ( ! $lead_id || ! $webinar_id || '' === $key ) {
		return;
	}
	if ( class_exists( 'WebinarignitionLeadsManager' ) && method_exists( 'WebinarignitionLeadsManager', 'webinarignition_update_lead_meta' ) ) {
		$camtype = 'live';
		$wdata   = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id ) : null;
		if ( $wdata && function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $wdata ) ) {
			$camtype = 'evergreen';
		}
		WebinarignitionLeadsManager::webinarignition_update_lead_meta( $lead_id, 'wi_funnel_' . $key, $value, $camtype );
	}
	/**
	 * ITM / external transfer hook — WI owns the fact; listeners only forward.
	 *
	 * @param int    $lead_id    Lead ID.
	 * @param int    $webinar_id Campaign ID.
	 * @param string $key        Flag key.
	 * @param mixed  $value      Value.
	 */
	do_action( 'wi_funnel_itm_transfer', $lead_id, $webinar_id, $key, $value );
}

/**
 * Store honest watch/presence seconds on a lead, keeping the max (monotonic floor).
 *
 * @param int $lead_id     Lead ID.
 * @param int $webinar_id  Campaign ID.
 * @param int $online_secs Seconds reported this beat.
 * @return void
 */
function wi_funnel_itm_store_online_secs( $lead_id, $webinar_id, $online_secs ) {
	$lead_id     = absint( $lead_id );
	$webinar_id  = absint( $webinar_id );
	$online_secs = absint( $online_secs );
	if ( ! $lead_id || ! $webinar_id || $online_secs < 1 ) {
		return;
	}
	if ( ! class_exists( 'WebinarignitionLeadsManager' ) || ! method_exists( 'WebinarignitionLeadsManager', 'webinarignition_get_lead_meta' ) ) {
		return;
	}
	$camtype = 'live';
	$wdata   = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id ) : null;
	if ( $wdata && function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $wdata ) ) {
		$camtype = 'evergreen';
	}
	$existing = WebinarignitionLeadsManager::webinarignition_get_lead_meta( $lead_id, 'wi_funnel_online_secs', $camtype );
	$prev     = 0;
	if ( is_array( $existing ) && isset( $existing['meta_value'] ) ) {
		$prev = (int) $existing['meta_value'];
	} elseif ( is_numeric( $existing ) ) {
		$prev = (int) $existing;
	}
	if ( $online_secs <= $prev ) {
		return;
	}
	// Route through the ITM flag helper so external transfer listeners fire with the fresh value.
	wi_funnel_itm_lead_flag( $lead_id, $webinar_id, 'online_secs', $online_secs );
}

/**
 * AJAX: bump a middle funnel step (cta_click / cta_impression / watch_ok / offer_view).
 *
 * @return void
 */
function wi_funnel_event_ajax() {
	$webinar_id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$step       = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$post_lead_raw = isset( $_POST['lead'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['lead'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$lead_id       = absint( $post_lead_raw );
	// Room posts hash_ID / lid cookie as "lead"; resolve to numeric row ID for ITM meta (#A1211).
	if ( $lead_id < 1 && '' !== $post_lead_raw && $webinar_id > 0 && function_exists( 'wi_resolve_participant_lead' ) ) {
		$wdata = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id ) : null;
		$row   = wi_resolve_participant_lead( $post_lead_raw, $wdata, true );
		if ( is_object( $row ) && ! empty( $row->ID ) ) {
			$lead_id = absint( $row->ID );
		}
	}
	$allowed    = array( 'cta_click', 'cta_impression', 'watch_ok', 'offer_view', 'joined', 'exited', 'half_viewed', 'cta_seen' );
	if ( ! $webinar_id || ! in_array( $step, $allowed, true ) ) {
		wp_send_json_error( array( 'message' => 'bad_request' ), 400 );
	}
	// Normalized CTA index token (default | 0 | 1 | 2 ...); used for dedupe + per-index impression flag.
	$cta_index = isset( $_POST['cta_index'] ) ? substr( sanitize_key( wp_unslash( (string) $_POST['cta_index'] ) ), 0, 16 ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	if ( '' === $cta_index ) {
		$cta_index = 'default';
	}
	// Honest watch/presence seconds reported by the client (P1).
	$online_secs = isset( $_POST['online_secs'] ) ? absint( $_POST['online_secs'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing

	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	// CTA impression/click dedupe is per CTA index so distinct offers each count once.
	$dedupe_scope = ( 'cta_impression' === $step || 'cta_click' === $step ) ? $step . '|' . $cta_index : $step;
	$key          = 'wi_fe_' . md5( $ip . '|' . $webinar_id . '|' . $dedupe_scope );
	if ( get_transient( $key ) ) {
		wp_send_json_success( array( 'deduped' => true ) );
	}
	set_transient( $key, 1, 30 );

	if ( function_exists( 'wi_funnel_bump' ) ) {
		wi_funnel_bump( $webinar_id, $step );
		// Host preview lid=11111 skips attend DB writes; count chart "live" once for self-enter.
		$host_lid     = function_exists( 'wi_host_preview_lid' ) ? wi_host_preview_lid() : '11111';
		$preview_join = ( $host_lid === $post_lead_raw );
		if ( 'joined' === $step && $preview_join ) {
			$live_key = 'wi_live_prev_' . $webinar_id . '_' . md5( $ip . '|' . $host_lid );
			if ( ! get_transient( $live_key ) ) {
				set_transient( $live_key, 1, 60 );
				wi_funnel_bump( $webinar_id, 'live' );
			}
		}
	}
	if ( $lead_id ) {
		// Impression (not click) owns the "offer was seen" fact (#A1211a). Click is intent only.
		$map = array(
			'cta_impression' => 'cta_seen',
			'watch_ok'       => 'half_viewed',
			'joined'         => 'joined',
			'exited'         => 'exited',
			'half_viewed'    => 'half_viewed',
			'cta_seen'       => 'cta_seen',
			'cta_click'      => 'cta_click',
		);
		if ( isset( $map[ $step ] ) ) {
			wi_funnel_itm_lead_flag( $lead_id, $webinar_id, $map[ $step ], 1 );
		}
		// Per-index impression flag powers the P2 "watched but missed this offer" segment.
		if ( 'cta_impression' === $step ) {
			wi_funnel_itm_lead_flag( $lead_id, $webinar_id, 'cta_imp_' . $cta_index, 1 );
		}
		// Monotonic honest watch seconds (client floor; Node wi_watch_time may exceed it).
		if ( $online_secs > 0 && function_exists( 'wi_funnel_itm_store_online_secs' ) ) {
			wi_funnel_itm_store_online_secs( $lead_id, $webinar_id, $online_secs );
		}
		// Promote attending→attended when watch threshold is reached (30s engaged, filters bots).
		$wi_attended_threshold = 30;
		if ( $online_secs >= $wi_attended_threshold && $lead_id > 0 && in_array( $step, array( 'watch_ok', 'half_viewed', 'exited' ), true ) ) {
			$wdata = isset( $wdata ) ? $wdata : ( class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id ) : null );
			if ( $wdata && function_exists( 'webinarignition_get_lead_info' ) ) {
				$lead_row = webinarignition_get_lead_info( $lead_id, $wdata, false );
				if ( $lead_row && isset( $lead_row->lead_status ) && 'attending' === $lead_row->lead_status ) {
					webinarignition_mark_lead_status( $wdata, $lead_row, 'attended' );
					if ( function_exists( 'webinarignition_update_webinar_lead_status' ) ) {
						$wi_type = function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $wdata ) ? 'auto' : 'live';
						webinarignition_update_webinar_lead_status( $wi_type, $lead_id, false );
					}
				}
			}
		}
	}
	wp_send_json_success( array( 'ok' => true ) );
}
add_action( 'wp_ajax_nopriv_wi_funnel_event', 'wi_funnel_event_ajax' );
add_action( 'wp_ajax_wi_funnel_event', 'wi_funnel_event_ajax' );

/**
 * Calendar add → calendar_added.
 *
 * @param object $webinar_data Webinar.
 * @param int    $webinar_id   ID.
 * @return void
 */
function wi_funnel_on_calendar_export( $webinar_data, $webinar_id ) {
	$webinar_id = absint( $webinar_id );
	if ( ! $webinar_id || ! function_exists( 'wi_funnel_bump' ) ) {
		return;
	}
	$key = 'wi_cal_' . $webinar_id . '_' . md5( isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '' );
	if ( get_transient( $key ) ) {
		return;
	}
	set_transient( $key, 1, 60 );
	wi_funnel_bump( $webinar_id, 'calendar_added' );
}
add_action( 'wi_calendar_export_started', 'wi_funnel_on_calendar_export', 10, 2 );

/**
 * Resolve campaign ID for calendar export URLs (TY links often omit id=).
 *
 * @return int
 */
function wi_funnel_resolve_calendar_webinar_id() {
	$wid = 0;
	if ( isset( $_GET['id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$wid = absint( $_GET['id'] );
	}
	if ( ! $wid && isset( $_GET['webinar_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$wid = absint( $_GET['webinar_id'] );
	}
	if ( ! $wid && isset( $_GET['wi_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$wid = absint( $_GET['wi_id'] );
	}
	if ( ! $wid && function_exists( 'webinarignition_post_has_webinar_id' ) ) {
		$wid = absint( webinarignition_post_has_webinar_id() );
	}
	if ( ! $wid ) {
		$qid = function_exists( 'get_queried_object_id' ) ? (int) get_queried_object_id() : 0;
		if ( $qid > 0 ) {
			$wid = absint( get_post_meta( $qid, 'webinarignitionx_webinar_id', true ) );
			if ( ! $wid ) {
				$wid = absint( get_post_meta( $qid, 'webinarignitionx_meta_box_select', true ) );
			}
			if ( ! $wid && function_exists( 'wi_lookup_campaign_id_for_custom_thankyou_page' ) ) {
				$wid = absint( wi_lookup_campaign_id_for_custom_thankyou_page( $qid ) );
			}
		}
	}
	return $wid;
}

/**
 * Fire calendar hook from the existing early calendar redirect path.
 *
 * @param object $webinar_data Webinar.
 * @param int    $webinar_id   ID.
 * @return bool
 */
function wi_funnel_calendar_export_wrap( $webinar_data, $webinar_id ) {
	if ( class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_url_is_calendar_page() ) {
		do_action( 'wi_calendar_export_started', $webinar_data, (int) $webinar_id );
	}
	return false;
}
// Runs alongside wi_calendar_export_maybe_redirect without replacing it.
add_action( 'template_redirect', function () {
	if ( ! class_exists( 'WebinarignitionManager' ) || ! WebinarignitionManager::webinarignition_url_is_calendar_page() ) {
		return;
	}
	$wid = function_exists( 'wi_funnel_resolve_calendar_webinar_id' ) ? wi_funnel_resolve_calendar_webinar_id() : 0;
	if ( $wid ) {
		$data = WebinarignitionManager::webinarignition_get_webinar_data( $wid );
		do_action( 'wi_calendar_export_started', $data, $wid );
	}
}, 4 );

/**
 * Offer page view when landing on a mapped sale-completed page (before purchase mark).
 *
 * @return void
 */
function wi_funnel_offer_view_on_sale_page() {
	if ( is_admin() || ! is_page() || ! function_exists( 'wi_funnel_bump' ) ) {
		return;
	}
	$map = get_option( 'wi_funnel_purchase_ty_pages', array() );
	if ( ! is_array( $map ) || ! $map ) {
		return;
	}
	$page_id = (int) get_queried_object_id();
	if ( ! $page_id || ! isset( $map[ $page_id ] ) ) {
		return;
	}
	$mapped = $map[ $page_id ];
	$wids   = is_array( $mapped ) ? $mapped : array( $mapped );
	foreach ( $wids as $wid ) {
		$wid = absint( $wid );
		if ( $wid ) {
			wi_funnel_bump( $wid, 'offer_view' );
		}
	}
}
add_action( 'template_redirect', 'wi_funnel_offer_view_on_sale_page', 5 );

/**
 * Enqueue room funnel event helpers (CTA click + watch threshold). Does not modify a312 CTA core.
 *
 * @return void
 */
function wi_funnel_events_enqueue() {
	if ( is_admin() || ! defined( 'WEBINARIGNITION_URL' ) ) {
		return;
	}
	$webinar_id = 0;
	if ( isset( $GLOBALS['webinar_id'] ) ) {
		$webinar_id = absint( $GLOBALS['webinar_id'] );
	} elseif ( isset( $_GET['wi_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$webinar_id = absint( $_GET['wi_id'] );
	} elseif ( isset( $_GET['id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$webinar_id = absint( $_GET['id'] );
	}
	if ( $webinar_id < 1 && ! empty( $GLOBALS['WEBINARIGNITION'] ) && is_array( $GLOBALS['WEBINARIGNITION'] ) && ! empty( $GLOBALS['WEBINARIGNITION']['id'] ) ) {
		$webinar_id = absint( $GLOBALS['WEBINARIGNITION']['id'] );
	}
	if ( $webinar_id < 1 && function_exists( 'webinarignition_post_has_webinar_id' ) ) {
		$webinar_id = absint( webinarignition_post_has_webinar_id() );
	}
	// Only on live/replay query surfaces.
	$is_room = isset( $_GET['live'] ) || isset( $_GET['webinar'] ) || isset( $_GET['replay'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ! $is_room && function_exists( 'wi_request_is_webinar_room_frontend_surface' ) ) {
		$is_room = wi_request_is_webinar_room_frontend_surface();
	}
	if ( ! $is_room || $webinar_id < 1 ) {
		return;
	}
	wp_enqueue_script(
		'wi-funnel-events',
		WEBINARIGNITION_URL . 'assets/wi-funnel-events.js',
		array(),
		defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1',
		true
	);
	$watch_mins = 0;
	$wdata      = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id ) : null;
	if ( $wdata && ! empty( $wdata->wi_funnel_watch_mins ) ) {
		$watch_mins = max( 1, absint( $wdata->wi_funnel_watch_mins ) );
	}
	$lead_cookie = isset( $_COOKIE[ 'we-trk-' . $webinar_id ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ 'we-trk-' . $webinar_id ] ) ) : '';
	if ( '' === $lead_cookie && isset( $_GET['lid'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$lead_cookie = sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) );
	}
	if ( '' === $lead_cookie && function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active( $wdata ) && function_exists( 'wi_host_preview_lid' ) ) {
		$lead_cookie = wi_host_preview_lid();
	}
	wp_localize_script(
		'wi-funnel-events',
		'WI_FUNNEL_EVENTS',
		array(
			'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
			'webinarId' => $webinar_id,
			'leadId'    => $lead_cookie,
			'watchMs'   => $watch_mins * 60 * 1000,
			'human'     => array(
				'token' => function_exists( 'wi_human_click_page_token' ) ? wi_human_click_page_token( $webinar_id ) : '',
				'minMs' => 1200,
			),
		)
	);

	// Mensch-Zählung neben der rohen: das Gate holt den Interaktions-Nachweis, der Honeypot
	// fängt Link-Sammler. Beide sind rein zusätzlich — ohne sie zählt die alte Zeile weiter.
	if ( function_exists( 'wi_human_click_arm_honeypot' ) ) {
		wi_human_click_arm_honeypot();
		// Datei-Fingerprint im Haus-Format `<version>-<mtime>`: genau das lässt
		// wi_script_loader_src_use_plugin_header_version() (inc/assets/class-common-scripts.php)
		// stehen, weil eine geänderte Datei eine geänderte URL braucht. Gemessen am 2026-09-30
		// auf der Demo: mit unveränderter Version lieferte Cloudflare 9,8 h lang die alte
		// JS-Datei aus (`cf-cache-status: HIT`, `max-age=31536000`) — die alte Zählung lief
		// weiter, die neue kam nie an.
		$wi_hc_gate_fs  = WEBINARIGNITION_PATH . 'assets/wi-human-gate.js';
		$wi_hc_gate_ver = defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1';
		if ( is_readable( $wi_hc_gate_fs ) ) {
			$wi_hc_gate_ver .= '-' . filemtime( $wi_hc_gate_fs );
		}
		wp_enqueue_script(
			'wi-human-gate',
			WEBINARIGNITION_URL . 'assets/wi-human-gate.js',
			array( 'wi-funnel-events' ),
			$wi_hc_gate_ver,
			true
		);
	}
}
add_action( 'wp_enqueue_scripts', 'wi_funnel_events_enqueue', 40 );
