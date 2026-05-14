<?php
/**
 * WebinarIgnition Preflight Check — Option B (pragmatic check + visual Readiness-Tacho).
 *
 * Runs lightweight diagnostics:
 * - Email send rate (single test send measurement)
 * - Registered participant count vs. expected
 * - Server capacity vs. expected polling load
 * - Node relay reachability
 * - Auto-disables 15-min reminder when rate is insufficient
 *
 * Results available via AJAX for admin dashboard widget.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option key: site-wide mail speed benchmark (one test send, reused for all live webinars). */
const WI_PREFLIGHT_MAIL_BENCHMARK_OPTION = 'wi_preflight_mail_benchmark';

/**
 * Build a fingerprint of mail-related WordPress configuration (admin email, mail plugins, known SMTP options).
 *
 * @return string MD5 hash; changes when SMTP stack likely changed.
 */
function wi_preflight_mail_fingerprint() {
	$components = array(
		'admin_email' => (string) get_option( 'admin_email' ),
	);

	$active = get_option( 'active_plugins', array() );
	if ( is_array( $active ) ) {
		$mail_plugins = array();
		foreach ( $active as $plugin_file ) {
			$lower = strtolower( (string) $plugin_file );
			if ( preg_match( '/(smtp|postman|mail|fluent|sendgrid|mailgun|ses|wp-mail|amazon|sparkpost|mailpoet|newsletter|yaymail|woocommerce)/i', $lower ) ) {
				$mail_plugins[] = $plugin_file;
			}
		}
		sort( $mail_plugins );
		$components['mail_plugins'] = $mail_plugins;
	}

	$smtp_option_keys = array(
		'wp_mail_smtp',
		'postman_options',
		'swpsmtp_options',
		'fluentmail-settings',
		'mail_bank_mail',
		'yaysmtp',
	);

	foreach ( $smtp_option_keys as $opt_key ) {
		$val = get_option( $opt_key, null );
		if ( null !== $val ) {
			$components[ 'opt_' . $opt_key ] = md5( wp_json_encode( $val ) );
		}
	}

	$hash = md5( wp_json_encode( $components ) );

	return (string) apply_filters( 'wi_preflight_mail_fingerprint', $hash, $components );
}

/**
 * @return array{measured_at:int,last_checked_human:string}
 */
function wi_preflight_mail_benchmark_ui_meta() {
	$measured_at = 0;
	$raw         = get_option( WI_PREFLIGHT_MAIL_BENCHMARK_OPTION, array() );
	if ( is_array( $raw ) && ! empty( $raw['measured_at'] ) ) {
		$measured_at = absint( $raw['measured_at'] );
	}

	if ( $measured_at < 1 ) {
		return array(
			'measured_at'        => 0,
			'last_checked_human' => __( 'Email speed not measured yet — click Refresh to run a one-time test (sends one email to the site admin).', 'webinar-ignition' ),
		);
	}

	$last_checked_human = sprintf(
		/* translators: %s: human-readable time span from human_time_diff() (follows the site/user locale). */
		__( 'Last checked %s ago.', 'webinar-ignition' ),
		human_time_diff( $measured_at, time() )
	);

	return array(
		'measured_at'        => $measured_at,
		'last_checked_human' => $last_checked_human,
	);
}

/**
 * Persist site-wide mail benchmark after a real measurement.
 *
 * @param float  $rate         Emails per second.
 * @param string $fingerprint Fingerprint at measure time.
 * @param int    $measured_at Unix timestamp.
 * @param bool   $send_ok     Whether wp_mail reported success.
 */
function wi_preflight_store_mail_benchmark( $rate, $fingerprint, $measured_at, $send_ok ) {
	update_option(
		WI_PREFLIGHT_MAIL_BENCHMARK_OPTION,
		array(
			'version'     => 1,
			'rate'        => (float) $rate,
			'fingerprint' => (string) $fingerprint,
			'measured_at' => (int) $measured_at,
			'send_ok'     => (bool) $send_ok,
		),
		false
	);
}

/**
 * Run preflight diagnostics for a specific webinar.
 *
 * @param int  $webinar_id Webinar campaign ID.
 * @param bool $force      Skip transient cache.
 * @return array<string,mixed>
 */
function wi_preflight_compute( $webinar_id, $force = false ) {
	$wid = absint( $webinar_id );
	if ( $wid < 1 ) {
		$meta = wi_preflight_mail_benchmark_ui_meta();
		return array(
			'overall'                           => 'red',
			'items'                             => array(),
			'score'                             => 0,
			'ts'                                => time(),
			'mail_benchmark_measured_at'        => $meta['measured_at'],
			'mail_benchmark_last_checked_human' => $meta['last_checked_human'],
		);
	}

	$cache_key = 'wi_preflight_' . $wid;
	if ( ! $force ) {
		$cached = get_transient( $cache_key );
		if ( false !== $cached && is_array( $cached ) ) {
			$meta = wi_preflight_mail_benchmark_ui_meta();
			$cached['mail_benchmark_measured_at']        = $meta['measured_at'];
			$cached['mail_benchmark_last_checked_human'] = $meta['last_checked_human'];
			return $cached;
		}
	}

	$items = array();
	$webinar_data = null;
	if ( class_exists( 'WebinarignitionManager' ) ) {
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $wid );
	}

	$participants = wi_preflight_get_participant_count( $wid );
	$items[] = wi_preflight_item_participants( $participants );

	$email_rate = wi_preflight_estimate_email_rate( (bool) $force );
	$items[] = wi_preflight_item_email_rate( $email_rate, $participants );

	$items[] = wi_preflight_item_15min_reminder( $email_rate, $participants, $wid, $webinar_data );

	$items[] = wi_preflight_item_node_health();

	$items[] = wi_preflight_item_server_capacity( $participants );

	$items[] = wi_preflight_item_historical( $wid, $participants );

	$score = wi_preflight_score( $items );
	$overall = $score >= 80 ? 'green' : ( $score >= 50 ? 'yellow' : 'red' );

	$meta = wi_preflight_mail_benchmark_ui_meta();

	$result = array(
		'overall'                           => $overall,
		'items'                             => $items,
		'score'                             => $score,
		'ts'                                => time(),
		'mail_benchmark_measured_at'        => $meta['measured_at'],
		'mail_benchmark_last_checked_human' => $meta['last_checked_human'],
	);

	set_transient( $cache_key, $result, 5 * MINUTE_IN_SECONDS );
	return $result;
}

function wi_preflight_get_participant_count( $webinar_id ) {
	global $wpdb;
	$table = $wpdb->prefix . 'webinarignition_leads';
	return (int) $wpdb->get_var( $wpdb->prepare(
		"SELECT COUNT(*) FROM {$table} WHERE app_id = %d",
		$webinar_id
	) );
}

function wi_preflight_item_participants( $count ) {
	$status = 'green';
	$msg    = sprintf( __( '%d registered participants', 'webinar-ignition' ), $count );
	if ( $count > 600 ) {
		$status = 'yellow';
		$msg   .= ' — ' . __( 'high load expected, ensure Node relay is active', 'webinar-ignition' );
	}
	if ( $count > 1000 ) {
		$status = 'red';
		$msg   .= ' — ' . __( 'consider scaling server or using CDN/cache', 'webinar-ignition' );
	}
	return array( 'key' => 'participants', 'status' => $status, 'message' => $msg, 'value' => $count );
}

/**
 * Site-wide email send rate (emails/sec) from one benchmark send, reused for all webinars until config changes or force.
 *
 * @param bool $force When true, send a new test email and overwrite the stored benchmark (e.g. Readiness Refresh).
 * @return float
 */
function wi_preflight_estimate_email_rate( $force = false ) {
	$fp_now = wi_preflight_mail_fingerprint();

	// One-time migration from legacy 10-minute transient (avoid duplicate test mail if benchmark already stored).
	$legacy = get_transient( 'wi_preflight_email_rate' );
	if ( false !== $legacy ) {
		delete_transient( 'wi_preflight_email_rate' );
		$existing = get_option( WI_PREFLIGHT_MAIL_BENCHMARK_OPTION, array() );
		if ( ! is_array( $existing ) || ! isset( $existing['measured_at'] ) ) {
			wi_preflight_store_mail_benchmark( (float) $legacy, $fp_now, time(), (float) $legacy > 0 );
		}
	}

	$bench = get_option( WI_PREFLIGHT_MAIL_BENCHMARK_OPTION, array() );
	if ( ! $force && is_array( $bench ) && isset( $bench['rate'] ) && isset( $bench['fingerprint'] )
		&& (string) $bench['fingerprint'] === $fp_now ) {
		return (float) $bench['rate'];
	}

	$start = microtime( true );
	$sent  = wp_mail(
		get_option( 'admin_email' ),
		'[WI Preflight] Email Rate Test — ' . gmdate( 'Y-m-d H:i:s' ),
		__( 'This is an automated test email from WebinarIgnition Preflight Check to measure your email sending speed. You can safely ignore this message.', 'webinar-ignition' )
	);
	$elapsed = microtime( true ) - $start;

	if ( ! $sent || $elapsed < 0.001 ) {
		wi_preflight_store_mail_benchmark( 0.0, $fp_now, time(), false );
		return 0.0;
	}

	$rate = 1.0 / $elapsed;
	wi_preflight_store_mail_benchmark( $rate, $fp_now, time(), true );
	return $rate;
}

function wi_preflight_item_email_rate( $rate, $participants ) {
	if ( $rate <= 0 ) {
		return array(
			'key'     => 'email_rate',
			'status'  => 'red',
			'message' => __( 'Email sending failed — check SMTP configuration', 'webinar-ignition' ),
			'value'   => 0,
		);
	}

	$time_for_all = $participants > 0 ? $participants / $rate : 0;
	$status = 'green';
	$msg = sprintf(
		__( '%.1f emails/sec — all %d participants notified in ~%s', 'webinar-ignition' ),
		$rate,
		$participants,
		wi_preflight_format_duration( $time_for_all )
	);

	if ( $time_for_all > 600 ) {
		$status = 'yellow';
		$msg .= ' — ' . __( 'consider a faster mail service for large audiences', 'webinar-ignition' );
	}
	if ( $time_for_all > 900 ) {
		$status = 'red';
		$msg .= ' — ' . __( 'recommend MailHawk, Postmark, or Amazon SES', 'webinar-ignition' );
	}

	return array( 'key' => 'email_rate', 'status' => $status, 'message' => $msg, 'value' => round( $rate, 2 ) );
}

function wi_preflight_item_15min_reminder( $email_rate, $participants, $webinar_id, $webinar_data ) {
	$enabled = is_object( $webinar_data ) && property_exists( $webinar_data, 'email_notiff_3' )
		&& 'on' === (string) $webinar_data->email_notiff_3;

	if ( ! $enabled ) {
		return array(
			'key'     => '15min_reminder',
			'status'  => 'green',
			'message' => __( '15-min reminder is disabled — no timing concern', 'webinar-ignition' ),
			'value'   => 'off',
		);
	}

	if ( $email_rate <= 0 ) {
		return array(
			'key'     => '15min_reminder',
			'status'  => 'red',
			'message' => __( '15-min reminder enabled but email sending is broken', 'webinar-ignition' ),
			'value'   => 'broken',
		);
	}

	$time_needed = $participants > 0 ? $participants / $email_rate : 0;
	$fits = $time_needed <= 840;

	if ( $fits ) {
		return array(
			'key'     => '15min_reminder',
			'status'  => 'green',
			'message' => sprintf(
				__( '15-min reminder: all %d emails sent in ~%s — fits within window', 'webinar-ignition' ),
				$participants,
				wi_preflight_format_duration( $time_needed )
			),
			'value'   => 'ok',
		);
	}

	if ( apply_filters( 'wi_preflight_auto_disable_15min', true ) ) {
		$campaign = get_option( 'webinarignition_campaign_' . $webinar_id );
		if ( is_object( $campaign ) ) {
			$campaign->email_notiff_3 = 'off';
			update_option( 'webinarignition_campaign_' . $webinar_id, $campaign );
		}
	}

	return array(
		'key'     => '15min_reminder',
		'status'  => 'red',
		'message' => sprintf(
			__( '15-min reminder auto-disabled: sending %d emails would take ~%s (exceeds 14-min window). Use MailHawk/Postmark/SES for faster delivery.', 'webinar-ignition' ),
			$participants,
			wi_preflight_format_duration( $time_needed )
		),
		'value'   => 'auto_disabled',
		'action'  => __( 'Switch to a mass-mail service like MailHawk, Postmark, or Amazon SES for reliable delivery at scale.', 'webinar-ignition' ),
	);
}

function wi_preflight_item_node_health() {
	if ( ! function_exists( 'wi_node_get_base_url' ) || ! function_exists( 'wi_node_third_party_enabled' ) ) {
		return array(
			'key'     => 'node_relay',
			'status'  => 'yellow',
			'message' => __( 'Node relay module not loaded', 'webinar-ignition' ),
			'value'   => 'missing',
		);
	}

	if ( ! wi_node_third_party_enabled() ) {
		return array(
			'key'     => 'node_relay',
			'status'  => 'yellow',
			'message' => __( 'Node relay disabled — WordPress polling only (higher server load at scale)', 'webinar-ignition' ),
			'value'   => 'disabled',
		);
	}

	$health_url = wi_node_get_base_url() . '/health';
	$response = wp_remote_get( $health_url, array( 'timeout' => 5 ) );

	if ( is_wp_error( $response ) ) {
		return array(
			'key'     => 'node_relay',
			'status'  => 'red',
			'message' => sprintf( __( 'Node relay unreachable: %s', 'webinar-ignition' ), $response->get_error_message() ),
			'value'   => 'unreachable',
		);
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	if ( 200 !== $code ) {
		return array(
			'key'     => 'node_relay',
			'status'  => 'red',
			'message' => sprintf( __( 'Node relay returned HTTP %d', 'webinar-ignition' ), $code ),
			'value'   => 'error',
		);
	}

	return array(
		'key'     => 'node_relay',
		'status'  => 'green',
		'message' => __( 'Node relay is healthy — real-time updates active', 'webinar-ignition' ),
		'value'   => 'ok',
	);
}

function wi_preflight_item_server_capacity( $participants ) {
	$server_rps = (int) apply_filters( 'wi_server_capacity_rps', 5 );
	$needed_rps = $participants > 0 ? $participants / 30.0 : 0;

	if ( function_exists( 'wi_node_third_party_enabled' ) && wi_node_third_party_enabled() ) {
		return array(
			'key'     => 'server_capacity',
			'status'  => 'green',
			'message' => sprintf(
				__( 'With Node relay active: near-zero WP polling load for %d participants', 'webinar-ignition' ),
				$participants
			),
			'value'   => 'node_active',
		);
	}

	$status = 'green';
	$msg = sprintf(
		__( 'Server capacity: ~%d req/s, needed for %d participants: ~%.1f req/s', 'webinar-ignition' ),
		$server_rps,
		$participants,
		$needed_rps
	);

	if ( $needed_rps > $server_rps * 0.7 ) {
		$status = 'yellow';
		$msg .= ' — ' . __( 'approaching server limit', 'webinar-ignition' );
	}
	if ( $needed_rps > $server_rps ) {
		$status = 'red';
		$msg .= ' — ' . __( 'server will be overloaded, enable Node relay or upgrade server', 'webinar-ignition' );
	}

	return array( 'key' => 'server_capacity', 'status' => $status, 'message' => $msg, 'value' => round( $needed_rps, 1 ) );
}

function wi_preflight_item_historical( $webinar_id, $current_participants ) {
	$history = get_option( 'wi_preflight_history', array() );
	if ( empty( $history ) || ! is_array( $history ) ) {
		return array(
			'key'     => 'historical',
			'status'  => 'green',
			'message' => __( 'First webinar checked — no historical comparison yet', 'webinar-ignition' ),
			'value'   => 'first_run',
		);
	}

	$last = end( $history );
	$last_count = isset( $last['participants'] ) ? (int) $last['participants'] : 0;
	$last_ok    = isset( $last['overall'] ) && 'green' === $last['overall'];

	$msg = sprintf(
		__( 'Last webinar: %d participants (%s). Current: %d participants.', 'webinar-ignition' ),
		$last_count,
		$last_ok ? __( 'all green', 'webinar-ignition' ) : __( 'had issues', 'webinar-ignition' ),
		$current_participants
	);

	$status = 'green';
	if ( $current_participants > $last_count * 1.5 && ! $last_ok ) {
		$status = 'yellow';
		$msg .= ' — ' . __( 'significant growth since last checked webinar', 'webinar-ignition' );
	}

	return array( 'key' => 'historical', 'status' => $status, 'message' => $msg, 'value' => $last_count );
}

function wi_preflight_save_history( $webinar_id, $result ) {
	$history = get_option( 'wi_preflight_history', array() );
	if ( ! is_array( $history ) ) {
		$history = array();
	}
	$history[] = array(
		'webinar_id'   => absint( $webinar_id ),
		'participants' => isset( $result['items'][0]['value'] ) ? $result['items'][0]['value'] : 0,
		'overall'      => $result['overall'],
		'score'        => $result['score'],
		'ts'           => time(),
	);
	if ( count( $history ) > 20 ) {
		$history = array_slice( $history, -20 );
	}
	update_option( 'wi_preflight_history', $history, false );
}

function wi_preflight_score( $items ) {
	if ( empty( $items ) ) {
		return 100;
	}
	$total  = 0;
	$points = 0;
	foreach ( $items as $item ) {
		$total += 100;
		switch ( $item['status'] ) {
			case 'green':
				$points += 100;
				break;
			case 'yellow':
				$points += 50;
				break;
			default:
				$points += 0;
				break;
		}
	}
	return $total > 0 ? (int) round( $points / $total * 100 ) : 0;
}

function wi_preflight_format_duration( $seconds ) {
	$seconds = abs( $seconds );
	if ( $seconds < 60 ) {
		return sprintf( __( '%d sec', 'webinar-ignition' ), (int) $seconds );
	}
	$minutes = floor( $seconds / 60 );
	$secs    = (int) ( $seconds - $minutes * 60 );
	if ( $minutes < 60 ) {
		return sprintf( __( '%d min %d sec', 'webinar-ignition' ), $minutes, $secs );
	}
	$hours = floor( $minutes / 60 );
	$mins  = (int) ( $minutes - $hours * 60 );
	return sprintf( __( '%d h %d min', 'webinar-ignition' ), $hours, $mins );
}

function wi_ajax_preflight_check_callback() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
	}
	if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'webinarignition_ajax_nonce' ) ) {
		wp_send_json_error( array( 'message' => 'Invalid security token' ), 403 );
	}

	$webinar_id = isset( $_POST['webinar_id'] ) ? absint( wp_unslash( $_POST['webinar_id'] ) ) : 0;
	if ( $webinar_id < 1 ) {
		wp_send_json_error( array( 'message' => 'Missing webinar_id' ), 400 );
	}

	$force  = ! empty( $_POST['force'] );
	$result = wi_preflight_compute( $webinar_id, $force );
	wi_preflight_save_history( $webinar_id, $result );

	wp_send_json_success( $result );
}
add_action( 'wp_ajax_wi_preflight_check', 'wi_ajax_preflight_check_callback' );

function wi_preflight_enabled() {
	return (bool) apply_filters( 'wi_preflight_enabled', true );
}

/**
 * Calculate optimal email send timing based on participant count and email rate.
 *
 * @param int $webinar_id Webinar campaign ID.
 * @return array{minutes_before:int,mode:string,time_needed_sec:float,rate:float,participants:int}
 */
function wi_preflight_adaptive_email_timing( $webinar_id ) {
	$wid = absint( $webinar_id );
	$participants = wi_preflight_get_participant_count( $wid );
	$rate = wi_preflight_estimate_email_rate();

	if ( $rate <= 0 ) {
		return array(
			'minutes_before' => 5,
			'mode'           => 'broken',
			'time_needed_sec' => 0,
			'rate'           => 0,
			'participants'   => $participants,
		);
	}

	$time_needed = $participants > 0 ? $participants / $rate : 0;

	// 4 min = comfortable buffer within a 5-min window
	if ( $time_needed <= 240 ) {
		return array(
			'minutes_before'  => 5,
			'mode'            => 'fast',
			'time_needed_sec' => $time_needed,
			'rate'            => $rate,
			'participants'    => $participants,
		);
	}

	return array(
		'minutes_before'  => 15,
		'mode'            => 'early',
		'time_needed_sec' => $time_needed,
		'rate'            => $rate,
		'participants'    => $participants,
	);
}

/**
 * Filter: adjust the live notification email send offset based on measured capacity.
 * Hooks into the scheduling logic to shift notification #3 earlier when needed.
 *
 * @param int $minutes_before Default minutes before webinar start.
 * @param int $webinar_id     Webinar campaign ID.
 * @return int Adjusted minutes.
 */
function wi_preflight_filter_live_email_offset( $minutes_before, $webinar_id ) {
	if ( ! wi_preflight_enabled() ) {
		return $minutes_before;
	}
	$timing = wi_preflight_adaptive_email_timing( $webinar_id );
	return $timing['minutes_before'];
}
add_filter( 'wi_live_email_minutes_before', 'wi_preflight_filter_live_email_offset', 10, 2 );

/**
 * Return the adaptive send offset in seconds for the live email (notification #3).
 * Used by schedule_email_live.php cron trigger.
 *
 * - Fast mail (all sent in <=4 min): 300 sec (5 min) — traditional behaviour
 * - Slow mail (needs >4 min):        900 sec (15 min) — early start so everyone gets the mail before go-live
 *
 * @param int $webinar_id Webinar campaign ID.
 * @return int Offset in seconds (300 or 900).
 */
function wi_live_email_adaptive_offset_sec( $webinar_id ) {
	if ( ! wi_preflight_enabled() ) {
		return 300;
	}
	$timing = wi_preflight_adaptive_email_timing( absint( $webinar_id ) );
	return $timing['minutes_before'] * 60;
}
