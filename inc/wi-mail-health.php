<?php
/**
 * WebinarIgnition — Mail sendability health.
 *
 * Detects whether this server can actually send email. wp_mail() returning true
 * is not proof (e.g. Cloudways accepts via mail() then silently drops). We combine:
 *   1. wp_mail_failed hook   — hard mail errors (mail() disabled, transport refused).
 *   2. Timing heuristic       — mail() returning in <1ms = local queue (unreliable).
 *   3. Manual round-trip      — admin confirms "I received the email" => verified.
 *   4. Staging detection      — demo/staging is informational (yellow), not an alarm.
 *
 * We deliberately do NOT inspect or name mail plugins / SMTP transports: too many
 * differently-named tools (SureMail, FluentSMTP, Groundhogg, AWS SES, MailHawk, …)
 * send mail without classic SMTP. Timing + confirmed round-trip cover all of them.
 *
 * No registration blocking. Diagnostics + warning only.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WI_MAIL_HEALTH_OPTION', 'wi_mail_send_health' );

/** Seconds to wait for admin to confirm test mail receipt. */
if ( ! defined( 'WI_MAIL_HEALTH_CONFIRM_SECONDS' ) ) {
	define( 'WI_MAIL_HEALTH_CONFIRM_SECONDS', 60 );
}

/**
 * Read the stored mail-health state with safe defaults.
 *
 * @return array<string,mixed>
 */
function wi_mail_health_get() {
	$defaults = array(
		'last_error'              => '',
		'error_ts'                => 0,
		'last_success_ts'         => 0,
		'last_recipient_error'    => '',
		'last_recipient_error_ts' => 0,
		'heuristic_ok'          => false,
		'last_send_ms'          => -1.0,
		'transport_hint'        => 'unknown',
		'test_requested'        => false,
		'test_sent_at'          => 0,
		'verified'              => false,
		'verified_ts'           => 0,
		'fingerprint'           => '',
		'identity_fingerprint'  => '',
		'infra_fingerprint'     => '',
		'needs_retest'          => false,
		'needs_retest_reason'   => '',
		'effective_from_email'  => '',
		'effective_from_name'   => '',
	);
	$stored = get_option( WI_MAIL_HEALTH_OPTION, array() );
	if ( ! is_array( $stored ) ) {
		$stored = array();
	}
	return array_merge( $defaults, $stored );
}

/**
 * Merge a patch into the stored state (autoload off).
 *
 * @param array<string,mixed> $patch Keys to overwrite.
 * @return void
 */
function wi_mail_health_set( $patch ) {
	if ( ! is_array( $patch ) ) {
		return;
	}
	$state = wi_mail_health_get();
	foreach ( $patch as $key => $value ) {
		$state[ $key ] = $value;
	}
	update_option( WI_MAIL_HEALTH_OPTION, $state, false );
}


/**
 * Confirm-timeout window (seconds) for manual test mail receipt.
 *
 * @return int
 */
function wi_mail_health_confirm_seconds() {
	$seconds = (int) WI_MAIL_HEALTH_CONFIRM_SECONDS;
	$seconds = (int) apply_filters( 'wi_mail_health_confirm_seconds', $seconds );
	return max( 15, min( 300, $seconds ) );
}

/**
 * Meta for preflight AJAX (countdown resume after reload).
 *
 * @return array{mail_test_confirm_seconds:int,mail_test_pending_seconds:int}
 */
function wi_mail_health_confirm_meta() {
	$state   = wi_mail_health_get();
	$confirm = wi_mail_health_confirm_seconds();
	$pending = 0;
	if ( ! empty( $state['test_requested'] ) ) {
		$sent_at = isset( $state['test_sent_at'] ) ? (int) $state['test_sent_at'] : 0;
		if ( $sent_at > 0 ) {
			$pending = max( 0, $confirm - ( time() - $sent_at ) );
		} else {
			$pending = $confirm;
		}
	}
	return array(
		'mail_test_confirm_seconds' => $confirm,
		'mail_test_pending_seconds' => $pending,
	);
}

/**
 * Mark mail delivery as failed for Readiness (clears verified, records error).
 *
 * @param string $message Sanitized failure reason for admins.
 * @return void
 */
function wi_mail_health_mark_delivery_failed( $message ) {
	$message = sanitize_text_field( (string) $message );
	if ( '' === $message ) {
		$message = __( 'Mail delivery could not be verified.', 'webinar-ignition' );
	}
	if ( strlen( $message ) > 500 ) {
		$message = substr( $message, 0, 500 ) . '…';
	}
	wi_mail_health_set(
		array(
			'verified'       => false,
			'test_requested' => false,
			'test_sent_at'   => 0,
			'last_error'     => $message,
			'error_ts'       => time(),
		)
	);
	wi_mail_health_record_send_result( false );
	wi_mail_health_purge_preflight_cache();
}

/**
 * Fingerprint of mail addresses (from email / Reply-To). From name changes do not invalidate.
 *
 * @return string
 */
function wi_mail_health_fingerprint() {
	return wi_mail_health_identity_fingerprint();
}

/**
 * Identity fingerprint: effective From email only (matches "Currently sending as").
 *
 * @return string
 */
function wi_mail_health_identity_fingerprint() {
	if ( function_exists( 'wi_mail_identity_fingerprint' ) ) {
		return wi_mail_identity_fingerprint();
	}
	$effective = function_exists( 'wi_mail_resolve_effective_from' ) ? wi_mail_resolve_effective_from() : array( 'email' => '' );
	$email = sanitize_email( (string) ( $effective['email'] ?? '' ) );
	return md5( strtolower( $email ) );
}

/**
 * Fire wi_mail_effective_from_drift once per request when effective From email drifted.
 *
 * @return void
 */
function wi_mail_health_maybe_fire_from_drift() {
	static $wi_mail_from_drift_fired = false;
	if ( $wi_mail_from_drift_fired ) {
		return;
	}
	$wi_mail_from_drift_fired = true;
	do_action( 'wi_mail_effective_from_drift' );
}

/**
 * Infrastructure fingerprint: SMTP plugins + mail-related options.
 *
 * @return string
 */
function wi_mail_health_infra_fingerprint() {
	if ( function_exists( 'wi_preflight_mail_fingerprint' ) ) {
		return (string) wi_preflight_mail_fingerprint();
	}
	return md5( (string) get_option( 'admin_email', '' ) );
}

/**
 * Option keys that affect mail infrastructure (SMTP plugin settings).
 *
 * @return string[]
 */
function wi_mail_health_smtp_option_keys() {
	return array(
		'wp_mail_smtp',
		'postman_options',
		'swpsmtp_options',
		'suremails_settings',
		'suremails_connections',
		'fluentmail-settings',
		'mail_bank_mail',
		'yaysmtp',
	);
}

/**
 * Mark verified mail state stale after SMTP / plugin infrastructure change.
 *
 * @return void
 */
function wi_mail_health_mark_infra_stale() {
	$state = wi_mail_health_get();
	if ( empty( $state['verified'] ) ) {
		return;
	}
	wi_mail_health_set(
		array(
			'needs_retest'        => true,
			'needs_retest_reason' => 'infra',
		)
	);
	wi_mail_health_purge_preflight_cache();
}

/**
 * Mark verified mail state stale after from email / Reply-To change.
 *
 * @return void
 */
function wi_mail_health_mark_identity_stale() {
	$state = wi_mail_health_get();
	if ( empty( $state['verified'] ) ) {
		return;
	}
	wi_mail_health_set(
		array(
			'needs_retest'        => true,
			'needs_retest_reason' => 'identity',
		)
	);
	wi_mail_health_purge_preflight_cache();
}

/**
 * @param string $plugin Plugin basename.
 * @return void
 */
function wi_mail_health_on_mail_plugin_change( $plugin ) {
	$lower = strtolower( (string) $plugin );
	if ( ! preg_match( '/(smtp|postman|mail|fluent|sendgrid|mailgun|ses|wp-mail|amazon|sparkpost|mailpoet|newsletter|yaymail|woocommerce|suremail)/i', $lower ) ) {
		return;
	}
	wi_mail_health_mark_infra_stale();
}

/**
 * Recipient patterns that only ever receive WI's own diagnostic / smoke-test mail
 * (multi-server matrix, internal preflight tests) — never real participants or leads.
 *
 * @return string[] PCRE patterns (with delimiters).
 */
function wi_mail_health_diagnostic_recipient_patterns() {
	return (array) apply_filters(
		'wi_mail_health_diagnostic_recipient_patterns',
		array(
			'/wi-smoke/i',
			'/litespeed-matrix/i',
			'/@webinarignition\.com$/i',
		)
	);
}

/**
 * Whether a "recipients failed" mail error only names known diagnostic test
 * addresses. A bounce for a fake smoke-test inbox is not proof that the mail
 * system is broken for real participants.
 *
 * @param string $message Raw error message from wp_mail_failed.
 * @return bool
 */
function wi_mail_health_is_diagnostic_recipient_failure( $message ) {
	$message = (string) $message;
	if ( '' === $message || ! preg_match( '/recipients?\s+failed|recipient\s+address\s+rejected/i', $message ) ) {
		return false;
	}
	if ( ! preg_match_all( '/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i', $message, $matches ) ) {
		return false;
	}
	$patterns = wi_mail_health_diagnostic_recipient_patterns();
	foreach ( $matches[0] as $email ) {
		$is_diagnostic = false;
		foreach ( $patterns as $pattern ) {
			if ( preg_match( $pattern, $email ) ) {
				$is_diagnostic = true;
				break;
			}
		}
		if ( ! $is_diagnostic ) {
			return false;
		}
	}
	return true;
}

/**
 * Note a recipient-only failure (diagnostic address) without blocking Readiness.
 *
 * @param string $message Sanitized failure reason.
 * @return void
 */
function wi_mail_health_note_recipient_failure( $message ) {
	wi_mail_health_set(
		array(
			'last_recipient_error'    => $message,
			'last_recipient_error_ts' => time(),
		)
	);
}

/**
 * wp_mail_failed handler — records the last hard mail error, unless it only
 * affects a known diagnostic recipient (WI's own smoke-test addresses).
 *
 * @param WP_Error $error Error from wp_mail.
 * @return void
 */
function wi_mail_health_on_failed( $error ) {
	$message = $error instanceof WP_Error ? $error->get_error_message() : (string) $error;
	$message = trim( $message );
	if ( '' === $message ) {
		$message = __( 'Unknown mail error', 'webinar-ignition' );
	}
	if ( strlen( $message ) > 300 ) {
		$message = substr( $message, 0, 300 ) . '…';
	}

	if ( wi_mail_health_is_diagnostic_recipient_failure( $message ) ) {
		wi_mail_health_note_recipient_failure( $message );
		return;
	}

	wi_mail_health_set(
		array(
			'last_error' => $message,
			'error_ts'   => time(),
		)
	);
}
add_action( 'wp_mail_failed', 'wi_mail_health_on_failed', 20, 1 );

/**
 * wp_mail_succeeded handler (WP 5.9+) — clears a stale hard error once any
 * mail actually goes out, and stamps last_success_ts (plugin-agnostic: fires
 * for every wp_mail() call regardless of which wrapper/SMTP plugin sent it).
 *
 * @return void
 */
function wi_mail_health_on_succeeded() {
	wi_mail_health_record_send_result( true );
}
add_action( 'wp_mail_succeeded', 'wi_mail_health_on_succeeded', 20, 0 );

/**
 * Clear a previously recorded hard error (e.g. after a successful manual test).
 *
 * @return void
 */
function wi_mail_health_clear_error() {
	wi_mail_health_set(
		array(
			'last_error' => '',
			'error_ts'   => 0,
		)
	);
}

/**
 * Is this a staging / development / local environment?
 *
 * @return bool
 */
function wi_mail_health_is_staging_like() {
	if ( function_exists( 'wp_get_environment_type' ) ) {
		$env = wp_get_environment_type();
		if ( in_array( $env, array( 'staging', 'development', 'local' ), true ) ) {
			return true;
		}
	}
	$host = isset( $_SERVER['HTTP_HOST'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) ) : '';
	if ( '' === $host ) {
		return false;
	}
	$needles = array( 'taste-wp.com', 'localhost', '.local', 'staging.', 'dev.', 'test.', '.test', 'cloudwaysapps.com' );
	foreach ( $needles as $needle ) {
		if ( false !== strpos( $host, $needle ) ) {
			return true;
		}
	}
	return (bool) apply_filters( 'wi_mail_health_is_staging_like', false, $host );
}

/**
 * Record the duration of a deliberate mail send and derive a transport hint.
 * <1ms => local mail() queue (often silently dropped). >=50ms => real network roundtrip.
 *
 * @param float $elapsed_seconds Send duration.
 * @return void
 */
function wi_mail_health_record_send_timing( $elapsed_seconds ) {
	$elapsed = (float) $elapsed_seconds;
	if ( $elapsed < 0.001 ) {
		$hint = 'local_queue';
	} elseif ( $elapsed >= 0.05 ) {
		$hint = 'network';
	} else {
		$hint = 'unknown';
	}
	wi_mail_health_set(
		array(
			'last_send_ms'   => $elapsed,
			'transport_hint' => $hint,
		)
	);
}


/**
 * Track consecutive wp_mail() failures for preflight health (Layer 2).
 *
 * @param bool $ok Whether wp_mail() returned true.
 * @return void
 */
function wi_mail_health_record_send_result( $ok ) {
	if ( $ok ) {
		if ( false !== get_transient( 'wi_mail_consec_fail' ) ) {
			delete_transient( 'wi_mail_consec_fail' );
		}
		$state = wi_mail_health_get();
		if ( '' !== $state['last_error'] ) {
			wi_mail_health_set(
				array(
					'last_error'      => '',
					'error_ts'        => 0,
					'last_success_ts' => time(),
				)
			);
			wi_mail_health_purge_preflight_cache();
		}
		return;
	}

	$count = (int) get_transient( 'wi_mail_consec_fail' );
	$count++;
	set_transient( 'wi_mail_consec_fail', $count, HOUR_IN_SECONDS );

	if ( $count >= 3 ) {
		wi_mail_health_set(
			array(
				'last_error' => __( '3 consecutive mail sends failed', 'webinar-ignition' ),
			)
		);
		if ( function_exists( 'wi_mail_health_purge_preflight_cache' ) ) {
			wi_mail_health_purge_preflight_cache();
		}
	}
}

/**
 * Resolve the overall mail-sendability status for the preflight UI.
 *
 * Order: staging -> wp_mail_failed (overrides) -> timing -> transport -> round-trip.
 *
 * @return array{status:string,text:string,grayed:bool,heuristic_ok:bool,key:string}
 */
function wi_mail_health_resolve() {
	$state = wi_mail_health_get();

	// Self-heal: errors stored before diagnostic-recipient classification existed.
	if ( ! empty( $state['last_error'] ) && wi_mail_health_is_diagnostic_recipient_failure( $state['last_error'] ) ) {
		wi_mail_health_note_recipient_failure( $state['last_error'] );
		wi_mail_health_set(
			array(
				'last_error' => '',
				'error_ts'   => 0,
			)
		);
		$state = wi_mail_health_get();
	}

	// Superseded: error is >24h old, no wp_mail_succeeded fired since (e.g. an SMTP
	// plugin's own retry queue resent it outside wp_mail()), but its own delivery log
	// shows no fresh failures either — treat the stale error as resolved.
	if ( ! empty( $state['last_error'] ) && ( time() - (int) $state['error_ts'] ) > DAY_IN_SECONDS ) {
		if ( empty( wi_mail_health_recent_delivery_failures() ) ) {
			wi_mail_health_set(
				array(
					'last_error' => '',
					'error_ts'   => 0,
				)
			);
			$state = wi_mail_health_get();
		}
	}

	$staging = wi_mail_health_is_staging_like();

	// 2. Hard error overrides everything.
	if ( ! empty( $state['last_error'] ) ) {
		return array(
			'status'       => 'red',
			'text'         => sprintf(
				/* translators: %s: last mail error message */
				__( 'A mail error was detected: %s', 'webinar-ignition' ),
				$state['last_error']
			),
			'grayed'       => true,
			'heuristic_ok' => false,
			'key'          => 'mail_failed',
		);
	}

	// Benchmark refresh failed (live only) — do not show verified while send_ok is false.
	if ( ! $staging && defined( 'WI_PREFLIGHT_MAIL_BENCHMARK_OPTION' ) ) {
		$bench = get_option( WI_PREFLIGHT_MAIL_BENCHMARK_OPTION, array() );
		if ( is_array( $bench ) && ! empty( $bench['measured_at'] ) && isset( $bench['send_ok'] ) && false === $bench['send_ok'] ) {
			return array(
				'status'       => 'red',
				'text'         => __( 'Mail sending failed on the last Readiness refresh — your server could not send the benchmark test email. Install SureMail (or another SMTP plugin) and connect real SMTP before webinar reminders go out.', 'webinar-ignition' ),
				'grayed'       => true,
				'heuristic_ok' => false,
				'key'          => 'benchmark_failed',
			);
		}
	}

	$confirm_secs = wi_mail_health_confirm_seconds();

	// Confirm timeout: test sent but not confirmed within the window.
	if ( ! empty( $state['test_requested'] ) ) {
		$sent_at = isset( $state['test_sent_at'] ) ? (int) $state['test_sent_at'] : 0;
		if ( $sent_at > 0 && ( time() - $sent_at ) > $confirm_secs ) {
			wi_mail_health_mark_delivery_failed(
				__( 'Test mail sent — no confirmation received. Click "I received the mail" to verify, or run the test again.', 'webinar-ignition' )
			);
			return array(
				'status'       => 'red',
				'text'         => __( 'Test mail sent — did you receive it? Click "I received the mail" to confirm, or run the test again.', 'webinar-ignition' ),
				'grayed'       => true,
				'heuristic_ok' => false,
				'key'          => 'confirm_timeout',
			);
		}
		$left = $sent_at > 0 ? max( 0, $confirm_secs - ( time() - $sent_at ) ) : $confirm_secs;
		return array(
			'status'       => 'red',
			'text'         => sprintf(
				/* translators: %d: seconds left to confirm */
				__( 'Test mail sent — confirm you received it within %d seconds.', 'webinar-ignition' ),
				$left
			),
			'grayed'       => true,
			'heuristic_ok' => false,
			'key'          => 'awaiting_confirm',
		);
	}

	// Timing-downgrade: verified but transport now looks like local queue → plugin may have been deactivated.
	if ( $state['verified'] && 'local_queue' === $state['transport_hint'] ) {
		return array(
			'status'       => 'yellow',
			'text'         => __( 'Mail delivery may have changed — the server responded instantly (no network SMTP detected). Please re-test.', 'webinar-ignition' ),
			'grayed'       => false,
			'heuristic_ok' => false,
			'key'          => 'needs_retest_timing',
		);
	}

	// Admin-confirmed round-trip — yellow only when the effective From email actually
	// changed, or when SMTP/plugin infra changed. These get separate messaging: an
	// infra-only change (e.g. FluentSMTP settings screen re-saved) does not invalidate
	// the spam-score signature, so it must not fire wi_mail_effective_from_drift.
	if ( $state['verified'] ) {
		$effective     = function_exists( 'wi_mail_resolve_effective_from' ) ? wi_mail_resolve_effective_from() : array( 'email' => '', 'name' => '', 'reply_to' => '' );
		$current_email = strtolower( sanitize_email( (string) $effective['email'] ) );
		$stored_email  = strtolower( sanitize_email( (string) $state['effective_from_email'] ) );

		if ( '' === $stored_email && '' !== $current_email ) {
			wi_mail_health_set(
				array(
					'effective_from_email' => $current_email,
					'identity_fingerprint' => wi_mail_health_identity_fingerprint(),
				)
			);
			$state        = wi_mail_health_get();
			$stored_email = $current_email;
		}

		$identity_drift = ( '' !== $stored_email && '' !== $current_email && $stored_email !== $current_email );

		if ( $identity_drift ) {
			wi_mail_health_maybe_fire_from_drift();
			wi_mail_health_set(
				array(
					'needs_retest'        => false,
					'needs_retest_reason' => '',
				)
			);
			return array(
				'status'       => 'yellow',
				'text'         => __( 'Sender email changed since your last confirmed test — click Test mail sending to verify delivery.', 'webinar-ignition' ),
				'grayed'       => false,
				'heuristic_ok' => false,
				'key'          => 'needs_retest_from_changed',
			);
		}

		if ( ! empty( $state['needs_retest'] ) ) {
			$reason = (string) ( $state['needs_retest_reason'] ?? '' );
			if ( 'infra' === $reason ) {
				return array(
					'status'       => 'yellow',
					'text'         => __( 'SMTP/mail plugin settings changed — a delivery re-test is recommended. Your spam score stays valid since the sender email did not change.', 'webinar-ignition' ),
					'grayed'       => false,
					'heuristic_ok' => false,
					'key'          => 'needs_retest_infra',
				);
			}
			// Reason was 'identity' but the email actually matches (e.g. a reverted change) — clear the stale flag.
			wi_mail_health_set(
				array(
					'needs_retest'        => false,
					'needs_retest_reason' => '',
				)
			);
		}

		$text = __( 'Mail sending is verified — a test email was received and confirmed.', 'webinar-ignition' );
		if ( ! empty( $state['verified_ts'] ) ) {
			$text .= ' ' . sprintf(
				/* translators: %s: human-readable time span from human_time_diff(). */
				__( 'Last confirmed %s ago.', 'webinar-ignition' ),
				WebinarignitionManager::webinarignition_human_time_diff( (int) $state['verified_ts'], time() )
			);
		}
		$text .= ' ' . __( 'Re-test only when the from email address changes.', 'webinar-ignition' );

		return array(
			'status'       => 'green',
			'text'         => $text,
			'grayed'       => false,
			'heuristic_ok' => true,
			'key'          => 'verified',
		);
	}

	// Not verified yet. Staging is informational (yellow); live is a warning (red).
	if ( $staging ) {
		return array(
			'status'       => 'yellow',
			'text'         => __( 'Staging/demo environment - email delivery is often not available here. Click "Test mail sending" and confirm receipt to verify.', 'webinar-ignition' ),
			'grayed'       => false,
			'heuristic_ok' => false,
			'key'          => 'staging_unverified',
		);
	}

	$msg = __( 'Mail sending is not verified. Your host may not deliver wp_mail() messages — install SureMail (or another SMTP plugin), then click "Test mail sending" and confirm receipt.', 'webinar-ignition' );
	if ( 'local_queue' === $state['transport_hint'] ) {
		$msg = __( 'Mail delivery looks unreliable — the server accepted the message instantly, which usually means it was queued locally and may be dropped. Install SureMail (or another SMTP plugin) and confirm receipt with the test below.', 'webinar-ignition' );
	}
	return array(
		'status'       => 'red',
		'text'         => $msg,
		'grayed'       => true,
		'heuristic_ok' => false,
		'key'          => 'needs_test',
	);
}

/**
 * AJAX: send a manual test email to the operator address (timing recorded).
 *
 * Recipient: wi_preflight_benchmark_recipient_email() (logged-in admin profile, else site admin_email).
 *
 * @return void
 */
function wi_ajax_preflight_mail_test_send() {
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid security token', 'webinar-ignition' ) ), 403 );
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'webinar-ignition' ) ), 403 );
	}

	$raw_to = function_exists( 'wi_preflight_benchmark_recipient_email' )
		? wi_preflight_benchmark_recipient_email()
		: (string) get_option( 'admin_email' );
	$to     = sanitize_email( $raw_to );
	if ( '' === $to ) {
		wp_send_json_error( array( 'message' => __( 'No admin email address is set.', 'webinar-ignition' ) ), 400 );
	}

	$subject = '[WI Preflight] Email Rate Test — ' . gmdate( 'Y-m-d H:i:s' );
	$body    = __( 'This is an automated test email from WebinarIgnition to verify that your server can send email. You can safely ignore this message — no action is required.', 'webinar-ignition' );
	$headers = function_exists( 'wi_mail_default_headers' )
		? wi_mail_default_headers()
		: array( 'Content-Type: text/html; charset=UTF-8' );

	$fail_msg = __( 'The test email could not be sent. Your host\'s default mail (wp_mail) is not delivering mail. Install SureMail (or another SMTP plugin) and connect real SMTP before webinar reminders can go out.', 'webinar-ignition' );

	$start   = microtime( true );
	$sent    = wp_mail( $to, $subject, $body, $headers );
	$elapsed = microtime( true ) - $start;
	wi_mail_health_record_send_timing( $elapsed );

	if ( ! $sent ) {
		wi_mail_health_mark_delivery_failed( $fail_msg );
		wp_send_json_error( array( 'message' => $fail_msg ), 200 );
	}

	wi_mail_health_set(
		array(
			'test_requested' => true,
			'test_sent_at'   => time(),
			'verified'       => false,
			'fingerprint'    => wi_mail_health_fingerprint(),
		)
	);
	wi_mail_health_purge_preflight_cache();

	wp_send_json_success(
		array(
			'sent_to' => $to,
			'message' => sprintf(
				/* translators: %s: recipient email address */
				__( 'Email sent to %s', 'webinar-ignition' ),
				$to
			),
		)
	);
}
add_action( 'wp_ajax_wi_preflight_mail_test_send', 'wi_ajax_preflight_mail_test_send' );

/**
 * Purge cached preflight results so the next load reflects fresh mail health.
 *
 * @return void
 */
function wi_mail_health_purge_preflight_cache() {
	global $wpdb;
	delete_transient( 'wi_mail_delivery_failures_24h' );
	$like = $wpdb->esc_like( '_transient_wi_preflight_' ) . '%';
	$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );
	if ( is_array( $names ) ) {
		foreach ( $names as $opt ) {
			$key = preg_replace( '/^_transient_/', '', (string) $opt );
			if ( '' !== $key ) {
				delete_transient( $key );
			}
		}
	}
}

/**
 * AJAX: admin confirms receiving the test email => verified.
 *
 * @return void
 */
function wi_ajax_preflight_mail_test_confirm() {
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid security token', 'webinar-ignition' ) ), 403 );
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'webinar-ignition' ) ), 403 );
	}

	$effective = function_exists( 'wi_mail_resolve_effective_from' ) ? wi_mail_resolve_effective_from() : array( 'email' => '', 'name' => '', 'reply_to' => '' );
	$id_fp     = wi_mail_health_identity_fingerprint();
	wi_mail_health_set(
		array(
			'verified'             => true,
			'verified_ts'          => time(),
			'test_requested'       => false,
			'test_sent_at'         => 0,
			'last_error'           => '',
			'fingerprint'          => $id_fp,
			'identity_fingerprint' => $id_fp,
			'infra_fingerprint'    => wi_mail_health_infra_fingerprint(),
			'effective_from_email' => (string) $effective['email'],
			'effective_from_name'  => (string) $effective['name'],
			'needs_retest'         => false,
			'needs_retest_reason'  => '',
		)
	);

	// Clear benchmark failure so the confirmed verified state is not immediately overridden.
	if ( defined( 'WI_PREFLIGHT_MAIL_BENCHMARK_OPTION' ) ) {
		$bench = get_option( WI_PREFLIGHT_MAIL_BENCHMARK_OPTION, array() );
		if ( is_array( $bench ) && isset( $bench['send_ok'] ) && false === $bench['send_ok'] ) {
			$bench['send_ok'] = true;
			update_option( WI_PREFLIGHT_MAIL_BENCHMARK_OPTION, $bench );
		}
	}

	wi_mail_health_purge_preflight_cache();

	wp_send_json_success(
		array(
			'message' => __( 'Mail sending verified. Thank you!', 'webinar-ignition' ),
		)
	);
}
add_action( 'wp_ajax_wi_preflight_mail_test_confirm', 'wi_ajax_preflight_mail_test_confirm' );

/**
 * Invalidate verified state only when the effective From email (Currently sending as) changes.
 *
 * @param mixed  $old_value Old option value.
 * @param mixed  $new_value New option value.
 * @param string $option    Option name.
 * @return void
 */
function wi_mail_health_on_template_option_update( $old_value, $new_value, $option ) {
	unset( $option );
	if ( (string) $old_value === (string) $new_value ) {
		return;
	}
	$state = wi_mail_health_get();
	$effective     = function_exists( 'wi_mail_resolve_effective_from' ) ? wi_mail_resolve_effective_from() : array( 'email' => '' );
	$current_email = strtolower( sanitize_email( (string) ( $effective['email'] ?? '' ) ) );
	$stored_email  = strtolower( sanitize_email( (string) ( $state['effective_from_email'] ?? '' ) ) );
	if ( '' === $stored_email || '' === $current_email || $stored_email === $current_email ) {
		return;
	}
	if ( ! empty( $state['test_requested'] ) ) {
		wi_mail_health_set(
			array(
				'test_requested' => false,
				'test_sent_at'   => 0,
			)
		);
	}
	wi_mail_health_mark_identity_stale();
}
add_action( 'update_option_webinarignition_email_templates_from_email', 'wi_mail_health_on_template_option_update', 10, 3 );


/**
 * Mark verified mail state stale when an SMTP plugin option changes. Only treated as
 * an identity change (invalidates spam score) when the effective From email itself
 * moved; otherwise it is infra-only (re-test recommended, spam score stays valid).
 *
 * @param mixed $old_value Old option value.
 * @param mixed $new_value New option value.
 * @return void
 */
function wi_mail_health_on_smtp_option_update( $old_value, $new_value ) {
	if ( $old_value === $new_value ) {
		return;
	}
	$state         = wi_mail_health_get();
	$stored_email  = strtolower( sanitize_email( (string) $state['effective_from_email'] ) );
	$effective     = function_exists( 'wi_mail_resolve_effective_from' ) ? wi_mail_resolve_effective_from() : array( 'email' => '' );
	$current_email = strtolower( sanitize_email( (string) ( $effective['email'] ?? '' ) ) );

	if ( '' !== $stored_email && '' !== $current_email && $stored_email !== $current_email ) {
		wi_mail_health_mark_identity_stale();
		return;
	}
	wi_mail_health_mark_infra_stale();
}

foreach ( wi_mail_health_smtp_option_keys() as $wi_smtp_opt_key ) {
	add_action( 'update_option_' . $wi_smtp_opt_key, 'wi_mail_health_on_smtp_option_update', 10, 2 );
}

/**
 * Recent mail delivery failures reported by SMTP/mail plugins (plugin-agnostic).
 * Adapters hook into the 'wi_mail_delivery_recent_failures' filter and append their
 * own log rows; diagnostic-only recipients (WI's own smoke tests) are excluded.
 *
 * @param int $hours Lookback window in hours.
 * @param int $limit Max rows per adapter.
 * @return array<int,array{recipient:string,created_at:int,source:string}>
 */
function wi_mail_health_recent_delivery_failures( $hours = 24, $limit = 5 ) {
	$hours = max( 1, (int) $hours );
	$limit = max( 1, (int) $limit );

	$cache_key = 'wi_mail_delivery_failures_24h';
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$failures = (array) apply_filters( 'wi_mail_delivery_recent_failures', array(), $hours, $limit );
	set_transient( $cache_key, $failures, 5 * MINUTE_IN_SECONDS );
	return $failures;
}

/**
 * Extract recipient email addresses from FluentSMTP's serialized `to` log column.
 *
 * @param string $raw Serialized value, e.g. serialize( array( array( 'email' => '…' ) ) ).
 * @return string[]
 */
function wi_mail_health_fluentsmtp_extract_recipients( $raw ) {
	if ( ! is_string( $raw ) || '' === $raw ) {
		return array();
	}
	$data = @unserialize( $raw, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- FluentSMTP's own log payload, not request input.
	if ( ! is_array( $data ) ) {
		return is_email( $raw ) ? array( $raw ) : array();
	}
	$emails = array();
	foreach ( $data as $entry ) {
		if ( is_array( $entry ) && ! empty( $entry['email'] ) ) {
			$emails[] = (string) $entry['email'];
		} elseif ( is_string( $entry ) && is_email( $entry ) ) {
			$emails[] = $entry;
		}
	}
	return $emails;
}

/**
 * FluentSMTP adapter for 'wi_mail_delivery_recent_failures' — reads its own failed-log
 * rows (table `{prefix}fsmpt_email_logs`) from the last $hours, skipping diagnostic
 * test recipients so real delivery problems are not masked by WI's own smoke tests.
 *
 * @param array<int,array<string,mixed>> $failures Failures collected so far.
 * @param int                            $hours    Lookback window in hours.
 * @param int                            $limit    Max rows to add.
 * @return array<int,array<string,mixed>>
 */
function wi_mail_health_fluentsmtp_recent_failures( $failures, $hours, $limit ) {
	global $wpdb;
	$table = $wpdb->prefix . 'fsmpt_email_logs';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
		return $failures;
	}

	$since = gmdate( 'Y-m-d H:i:s', time() - ( max( 1, (int) $hours ) * HOUR_IN_SECONDS ) );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix, not user input; `to`/`from` need backticks (reserved words).
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT `to`, created_at FROM `{$table}` WHERE status = 'failed' AND created_at > %s ORDER BY created_at DESC LIMIT %d",
			$since,
			max( 1, (int) $limit )
		)
	);
	if ( ! is_array( $rows ) ) {
		return $failures;
	}

	foreach ( $rows as $row ) {
		$recipients = wi_mail_health_fluentsmtp_extract_recipients( isset( $row->to ) ? (string) $row->to : '' );
		foreach ( $recipients as $recipient ) {
			if ( wi_mail_health_is_diagnostic_recipient_failure( 'recipients failed: ' . $recipient ) ) {
				continue;
			}
			$failures[] = array(
				'recipient'  => sanitize_text_field( $recipient ),
				'created_at' => strtotime( (string) $row->created_at ),
				'source'     => 'fluentsmtp',
			);
		}
	}
	return $failures;
}
add_filter( 'wi_mail_delivery_recent_failures', 'wi_mail_health_fluentsmtp_recent_failures', 10, 3 );

