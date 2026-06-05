<?php
/**
 * Lead-level mail delivery status, bounce classification, and wp_mail_failed handling.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** @var array<string,mixed>|null */
$GLOBALS['wi_mail_send_context'] = null;

/**
 * Soft-bounce retry gap in seconds (default 15 minutes).
 *
 * @return int
 */
function wi_mail_soft_retry_interval_sec() {
	return max( 60, (int) apply_filters( 'wi_mail_soft_retry_interval_sec', 900 ) );
}

/**
 * Max send attempts for soft / unknown bounces before marking lead as bounced.
 *
 * @return int
 */
function wi_mail_soft_max_attempts() {
	return max( 1, (int) apply_filters( 'wi_mail_soft_max_attempts', 3 ) );
}

/**
 * @param string $lead_table `live` or `evergreen`.
 * @return string Full table name.
 */
function wi_mail_lead_table_name( $lead_table ) {
	global $wpdb;

	if ( 'evergreen' === sanitize_key( (string) $lead_table ) ) {
		return $wpdb->prefix . 'webinarignition_leads_evergreen';
	}

	return $wpdb->prefix . 'webinarignition_leads';
}

/**
 * @param string $table_name Full table name.
 * @param string $column_name Column name.
 * @return bool
 */
function wi_mail_db_column_exists( $table_name, $column_name ) {
	global $wpdb;

	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$row = $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM `' . $table_name . '` LIKE %s', $column_name ) );

	return ! empty( $row );
}

/**
 * Whether lead mail columns exist on a table (migration 17 applied).
 *
 * @param string $table_name Full table name.
 * @return bool
 */
function wi_mail_lead_columns_ready( $table_name ) {
	return wi_mail_db_column_exists( $table_name, 'email_bounced' );
}

/**
 * Set context for the next wp_mail() so wp_mail_failed can update the lead row.
 *
 * @param int    $lead_id    Lead primary key.
 * @param string $lead_table `live` or `evergreen`.
 * @param string $mail_type  Short label (e.g. registration, reminder_3).
 */
function wi_mail_track_send( $lead_id, $lead_table, $mail_type = '' ) {
	$GLOBALS['wi_mail_send_context'] = array(
		'lead_id'    => absint( $lead_id ),
		'lead_table' => sanitize_key( (string) $lead_table ),
		'mail_type'  => sanitize_key( (string) $mail_type ),
	);
}

/**
 * Clear send context after wp_mail completes.
 */
function wi_mail_clear_send_context() {
	$GLOBALS['wi_mail_send_context'] = null;
}

/**
 * @param string $message Error text from PHPMailer / wp_mail_failed.
 * @return string hard|soft|unknown
 */
function wi_mail_classify_smtp_error( $message ) {
	$message = strtolower( (string) $message );

	if ( '' === $message ) {
		return 'unknown';
	}

	$hard_patterns = array(
		'550', '551', '552', '553', '554',
		'user unknown', 'unknown user', 'no such user',
		'mailbox not found', 'mailbox unavailable',
		'invalid recipient', 'recipient address rejected',
		'address rejected', 'does not exist', 'not a valid',
		'undeliverable', 'permanently rejected', 'disabled', 'blacklist',
	);

	foreach ( $hard_patterns as $pattern ) {
		if ( false !== strpos( $message, $pattern ) ) {
			return 'hard';
		}
	}

	$soft_patterns = array(
		'421', '450', '451', '452',
		'temporarily', 'temporary', 'try again',
		'rate limit', 'throttl', 'greylist',
		'connection timed out', 'timeout', 'deferred',
	);

	foreach ( $soft_patterns as $pattern ) {
		if ( false !== strpos( $message, $pattern ) ) {
			return 'soft';
		}
	}

	return 'unknown';
}

/**
 * Sanitize error text for DB storage.
 *
 * @param string $error Raw error.
 * @return string
 */
function wi_mail_sanitize_error( $error ) {
	$error = wp_strip_all_tags( (string) $error );
	$error = preg_replace( '/\s+/', ' ', $error );

	if ( strlen( $error ) > 500 ) {
		$error = substr( $error, 0, 497 ) . '...';
	}

	return $error;
}

/**
 * Whether WI should attempt to email this lead (bounce guard).
 *
 * @param object|array|null $lead Lead row.
 * @return bool
 */
function wi_mail_should_send_to_lead( $lead ) {
	if ( empty( $lead ) ) {
		return true;
	}

	$row = is_array( $lead ) ? (object) $lead : $lead;

	if ( isset( $row->email_bounced ) && (int) $row->email_bounced === 1 ) {
		return false;
	}

	if ( ! empty( $row->email_next_attempt_at ) ) {
		$next = strtotime( (string) $row->email_next_attempt_at );
		if ( $next && $next > time() ) {
			return false;
		}
	}

	if ( ! empty( $row->email ) && ! is_email( (string) $row->email ) ) {
		return false;
	}

	return (bool) apply_filters( 'wi_mail_should_send_to_lead', true, $lead );
}

/**
 * Persist send outcome on the lead row.
 *
 * @param int    $lead_id    Lead ID.
 * @param string $lead_table `live` or `evergreen`.
 * @param bool   $success    wp_mail result.
 * @param string $mail_type  Mail type label.
 * @param string $error      Error message when failed.
 */
function wi_mail_mark_result( $lead_id, $lead_table, $success, $mail_type = '', $error = '' ) {
	$lead_id = absint( $lead_id );
	if ( $lead_id < 1 ) {
		return;
	}

	$table = wi_mail_lead_table_name( $lead_table );
	if ( ! wi_mail_lead_columns_ready( $table ) ) {
		return;
	}

	global $wpdb;

	$now       = current_time( 'mysql' );
	$mail_type = sanitize_key( (string) $mail_type );

	if ( $success ) {
		$wpdb->update(
			$table,
			array(
				'email_status'          => 'sent',
				'email_last_mail_type'  => $mail_type,
				'email_sent_at'         => $now,
				'email_last_error'      => '',
				'email_next_attempt_at' => null,
			),
			array( 'id' => $lead_id ),
			array( '%s', '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);
		return;
	}

	$error    = wi_mail_sanitize_error( $error );
	$kind     = wi_mail_classify_smtp_error( $error );
	$row      = $wpdb->get_row( $wpdb->prepare( "SELECT email_attempts FROM {$table} WHERE id = %d", $lead_id ) );
	$attempts = $row ? (int) $row->email_attempts : 0;
	$attempts++;

	if ( 'hard' === $kind ) {
		wi_mail_set_bounced( $lead_id, $lead_table, $kind, $error, $attempts, $mail_type );
		return;
	}

	if ( $attempts >= wi_mail_soft_max_attempts() ) {
		wi_mail_set_bounced( $lead_id, $lead_table, $kind, $error, $attempts, $mail_type );
		return;
	}

	$retry_at = gmdate( 'Y-m-d H:i:s', time() + wi_mail_soft_retry_interval_sec() );

	$wpdb->update(
		$table,
		array(
			'email_status'          => 'retry',
			'email_last_mail_type'  => $mail_type,
			'email_bounce_kind'     => $kind,
			'email_attempts'        => $attempts,
			'email_next_attempt_at' => $retry_at,
			'email_last_error'      => $error,
		),
		array( 'id' => $lead_id ),
		array( '%s', '%s', '%s', '%d', '%s', '%s' ),
		array( '%d' )
	);
}

/**
 * Mark lead as permanently bounced.
 *
 * @param int    $lead_id    Lead ID.
 * @param string $lead_table `live` or `evergreen`.
 * @param string $kind       hard|soft|unknown.
 * @param string $error      Last error message.
 * @param int    $attempts   Attempt count.
 * @param string $mail_type  Mail type label.
 */
function wi_mail_set_bounced( $lead_id, $lead_table, $kind, $error, $attempts = 1, $mail_type = '' ) {
	$lead_id = absint( $lead_id );
	if ( $lead_id < 1 ) {
		return;
	}

	$table = wi_mail_lead_table_name( $lead_table );
	if ( ! wi_mail_lead_columns_ready( $table ) ) {
		return;
	}

	global $wpdb;

	$kind = sanitize_key( (string) $kind );
	if ( ! in_array( $kind, array( 'hard', 'soft', 'unknown' ), true ) ) {
		$kind = 'unknown';
	}

	$wpdb->update(
		$table,
		array(
			'email_status'          => 'bounced',
			'email_bounced'         => 1,
			'email_bounce_kind'     => $kind,
			'email_attempts'        => max( 1, (int) $attempts ),
			'email_bounced_at'      => current_time( 'mysql' ),
			'email_last_error'      => wi_mail_sanitize_error( $error ),
			'email_last_mail_type'  => sanitize_key( (string) $mail_type ),
			'email_next_attempt_at' => null,
		),
		array( 'id' => $lead_id ),
		array( '%s', '%d', '%s', '%d', '%s', '%s', '%s', '%s' ),
		array( '%d' )
	);

	do_action( 'wi_mail_lead_bounced', $lead_id, $lead_table, $kind, $error );
}

/**
 * wp_mail_failed handler — updates lead when send context was set.
 *
 * @param WP_Error $error Error from wp_mail.
 */
function wi_mail_on_wp_mail_failed( $error ) {
	$ctx = isset( $GLOBALS['wi_mail_send_context'] ) ? $GLOBALS['wi_mail_send_context'] : null;
	if ( empty( $ctx['lead_id'] ) ) {
		return;
	}

	$message = $error instanceof WP_Error ? $error->get_error_message() : (string) $error;
	wi_mail_mark_result(
		(int) $ctx['lead_id'],
		isset( $ctx['lead_table'] ) ? (string) $ctx['lead_table'] : 'live',
		false,
		isset( $ctx['mail_type'] ) ? (string) $ctx['mail_type'] : '',
		$message
	);
}

add_action( 'wp_mail_failed', 'wi_mail_on_wp_mail_failed' );

/**
 * Add mail columns to a lead table when missing (migration 17).
 *
 * @param string $table_name Full table name.
 */
function wi_migration_17_add_mail_columns_to_table( $table_name ) {
	global $wpdb;

	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) !== $table_name ) {
		return;
	}

	$columns = array(
		'email_status'          => "VARCHAR(32) NOT NULL DEFAULT ''",
		'email_last_mail_type'  => "VARCHAR(64) NOT NULL DEFAULT ''",
		'email_bounced'         => 'TINYINT(1) NOT NULL DEFAULT 0',
		'email_bounce_kind'     => "VARCHAR(16) NOT NULL DEFAULT ''",
		'email_attempts'        => 'SMALLINT UNSIGNED NOT NULL DEFAULT 0',
		'email_next_attempt_at' => 'DATETIME NULL DEFAULT NULL',
		'email_sent_at'         => 'DATETIME NULL DEFAULT NULL',
		'email_last_error'      => 'TEXT NULL',
		'email_bounced_at'      => 'DATETIME NULL DEFAULT NULL',
	);

	foreach ( $columns as $column => $definition ) {
		if ( wi_mail_db_column_exists( $table_name, $column ) ) {
			continue;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( "ALTER TABLE `{$table_name}` ADD COLUMN `{$column}` {$definition}" );
	}
}
