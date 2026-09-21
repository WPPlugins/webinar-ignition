<?php
/**
 * SureMail async bounce bridge — maps failed/blocked SureMail logs to WI lead rows.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @return bool
 */
function wi_mail_suremail_plugin_active() {
	if ( function_exists( 'wi_preflight_suremail_is_active' ) ) {
		return wi_preflight_suremail_is_active();
	}
	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	return is_plugin_active( 'suremails/suremails.php' ) || is_plugin_active( 'suremails/wp-suremails.php' );
}

/**
 * @return string
 */
function wi_mail_suremail_log_table_name() {
	global $wpdb;
	return $wpdb->prefix . 'suremails_email_log';
}

/**
 * Flatten SureMail response column to searchable text.
 *
 * @param mixed $response Serialized / JSON response payload.
 * @return string
 */
function wi_mail_suremail_response_text( $response ) {
	if ( is_string( $response ) ) {
		$trim = trim( $response );
		if ( '' === $trim ) {
			return '';
		}
		$decoded = maybe_unserialize( $trim );
		if ( is_array( $decoded ) ) {
			$response = $decoded;
		} else {
			return $trim;
		}
	}
	if ( ! is_array( $response ) ) {
		return is_scalar( $response ) ? (string) $response : '';
	}
	$parts = array();
	foreach ( $response as $item ) {
		if ( is_string( $item ) ) {
			$parts[] = $item;
			continue;
		}
		if ( is_array( $item ) ) {
			foreach ( array( 'message', 'response', 'error', 'body' ) as $key ) {
				if ( ! empty( $item[ $key ] ) && is_string( $item[ $key ] ) ) {
					$parts[] = $item[ $key ];
				}
			}
		}
	}
	return implode( ' ', $parts );
}

/**
 * Record recent SureMail failure for preflight heuristics.
 *
 * @param string $email Recipient.
 * @param string $error Error text.
 */
function wi_mail_record_suremail_failure_signal( $email, $error ) {
	$events = get_option( 'wi_mail_suremail_recent_failure_signals', array() );
	if ( ! is_array( $events ) ) {
		$events = array();
	}
	$events[] = array(
		'ts'    => time(),
		'email' => wi_mail_normalize_email( $email ),
		'error' => wi_mail_sanitize_error( $error ),
	);
	$cutoff = time() - DAY_IN_SECONDS;
	$events = array_values( array_filter( $events, function ( $event ) use ( $cutoff ) {
		return is_array( $event ) && ! empty( $event['ts'] ) && (int) $event['ts'] >= $cutoff;
	} ) );
	if ( count( $events ) > 50 ) {
		$events = array_slice( $events, -50 );
	}
	update_option( 'wi_mail_suremail_recent_failure_signals', $events, false );
}

/**
 * Apply bounce for a SureMail log row.
 *
 * @param array<string,mixed> $log_data Log payload.
 * @param string              $source   Hook label.
 * @return int
 */
function wi_mail_process_suremail_log_bounce( $log_data, $source = 'suremail' ) {
	if ( ! is_array( $log_data ) ) {
		return 0;
	}

	$status = isset( $log_data['status'] ) ? strtolower( (string) $log_data['status'] ) : '';
	if ( ! in_array( $status, array( 'failed', 'blocked' ), true ) ) {
		return 0;
	}

	$response = wi_mail_suremail_response_text( isset( $log_data['response'] ) ? $log_data['response'] : '' );
	$message  = $response;
	if ( '' === $message && ! empty( $log_data['subject'] ) ) {
		$message = (string) $log_data['subject'];
	}
	if ( '' === $message ) {
		$message = 'SureMail ' . $status;
	}

	$kind     = wi_mail_classify_smtp_error( $message );
	$updated  = 0;
	$targets  = wi_mail_extract_recipients_from_mail_data( $log_data );
	if ( empty( $targets ) && ! empty( $log_data['email_to'] ) ) {
		$targets = wi_mail_extract_recipients_from_mail_data( array( 'email_to' => $log_data['email_to'] ) );
	}

	foreach ( $targets as $email ) {
		wi_mail_record_suremail_failure_signal( $email, $message );
		$updated += wi_mail_mark_bounce_by_email(
			$email,
			$kind,
			$message,
			array( 'mail_type' => sanitize_key( $source ) )
		);
	}

	return $updated;
}

/**
 * @param array<string,mixed> $log_data SureMail log row.
 * @param int                 $log_id   Log ID.
 */
function wi_mail_on_suremail_after_send_mail( $log_data, $log_id ) {
	unset( $log_id );
	if ( ! wi_mail_suremail_plugin_active() ) {
		return;
	}
	wi_mail_process_suremail_log_bounce( $log_data, 'suremail_after_send' );
}

/**
 * @param array<string,mixed> $mail_data Blocked mail payload.
 */
function wi_mail_on_suremail_mail_blocked( $mail_data ) {
	if ( ! wi_mail_suremail_plugin_active() ) {
		return;
	}
	if ( ! is_array( $mail_data ) ) {
		return;
	}
	$mail_data['status'] = 'blocked';
	wi_mail_process_suremail_log_bounce( $mail_data, 'suremail_blocked' );
}

/**
 * Cron fallback: sync failed SureMail logs since last cursor.
 */
function wi_cron_sync_suremail_bounces() {
	if ( ! wi_mail_suremail_plugin_active() ) {
		return;
	}

	global $wpdb;
	$table = wi_mail_suremail_log_table_name();
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
		return;
	}

	$cursor  = max( 0, (int) get_option( 'wi_mail_suremail_bounce_sync_cursor', 0 ) );
	$max_id  = $cursor;
	$updated = 0;

	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, email_to, status, response, subject FROM {$table} WHERE id > %d AND status IN ('failed','blocked') ORDER BY id ASC LIMIT 200",
			$cursor
		),
		ARRAY_A
	);

	if ( empty( $rows ) ) {
		update_option( 'wi_mail_suremail_bounce_last_sync', time(), false );
		return;
	}

	foreach ( $rows as $row ) {
		$max_id = max( $max_id, (int) $row['id'] );
		$updated += wi_mail_process_suremail_log_bounce( $row, 'suremail_cron' );
	}

	update_option( 'wi_mail_suremail_bounce_sync_cursor', $max_id, false );
	update_option( 'wi_mail_suremail_bounce_last_sync', time(), false );

	if ( $updated > 0 && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		error_log( '[WI_MAIL_SUREMAIL] cron synced ' . $updated . ' bounce(s), cursor=' . $max_id );
	}
}

/**
 * Register SureMail hooks and cron schedule.
 */
function wi_mail_suremail_bounce_bootstrap() {
	if ( ! wi_mail_suremail_plugin_active() ) {
		return;
	}

	add_action( 'suremails_after_send_mail', 'wi_mail_on_suremail_after_send_mail', 20, 2 );
	add_action( 'suremails_mail_blocked', 'wi_mail_on_suremail_mail_blocked', 20, 1 );

	if ( ! wp_next_scheduled( 'wi_cron_sync_suremail_bounces' ) ) {
		wp_schedule_event( time() + 120, 'five_minutes', 'wi_cron_sync_suremail_bounces' );
	}
}

add_action( 'init', 'wi_mail_suremail_bounce_bootstrap', 20 );
add_action( 'wi_cron_sync_suremail_bounces', 'wi_cron_sync_suremail_bounces' );
