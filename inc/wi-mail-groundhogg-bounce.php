<?php
/**
 * Groundhogg bounce bridge — syncs Groundhogg negative contact statuses to WI lead rows.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @return bool
 */
function wi_mail_groundhogg_active() {
	if ( function_exists( 'Groundhogg\\get_contactdata' ) || class_exists( 'Groundhogg\\Contact' ) ) {
		return true;
	}
	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	return is_plugin_active( 'groundhogg/groundhogg.php' );
}

/**
 * Groundhogg optin_status values that count as negative (bounce-worthy).
 *
 * @return int[]
 */
function wi_mail_groundhogg_negative_statuses() {
	static $statuses = null;
	if ( null === $statuses ) {
		if ( class_exists( 'Groundhogg\\Preferences' ) ) {
			$statuses = array(
				Groundhogg\Preferences::HARD_BOUNCE,
				Groundhogg\Preferences::SPAM,
				Groundhogg\Preferences::COMPLAINED,
				Groundhogg\Preferences::BLOCKED,
				Groundhogg\Preferences::UNSUBSCRIBED,
			);
		} else {
			$statuses = array( 3, 6, 7, 8, 9 );
		}
	}
	return $statuses;
}

/**
 * Map Groundhogg optin_status to a label string.
 *
 * @param int $status
 * @return string
 */
function wi_mail_groundhogg_status_label( $status ) {
	$labels = array(
		1 => 'Unconfirmed',
		2 => 'Confirmed',
		3 => 'Unsubscribed',
		4 => 'Weekly',
		5 => 'Monthly',
		6 => 'Hard bounce',
		7 => 'Spam',
		8 => 'Complained',
		9 => 'Blocked',
	);
	return isset( $labels[ $status ] ) ? $labels[ $status ] : 'Unknown (' . $status . ')';
}

/**
 * Sync a single Groundhogg contact email to WI leads as bounced.
 *
 * @param string $email
 * @param int    $gh_status Groundhogg optin_status.
 * @param string $source    Source label for mail_type.
 * @return int Rows updated.
 */
function wi_mail_groundhogg_sync_contact( $email, $gh_status, $source = 'groundhogg_hook' ) {
	$email = wi_mail_normalize_email( $email );
	if ( '' === $email ) {
		return 0;
	}
	$label  = wi_mail_groundhogg_status_label( $gh_status );
	$error  = sprintf( 'Groundhogg: %s', $label );
	return wi_mail_mark_bounce_by_email(
		$email,
		'hard',
		$error,
		array( 'mail_type' => sanitize_key( $source ) )
	);
}

/**
 * Hook handler: groundhogg/contact/preferences/updated
 *
 * @param int                      $contact_id
 * @param int                      $new_preference
 * @param int                      $old_preference
 * @param Groundhogg\Contact|null  $contact
 */
function wi_mail_on_groundhogg_preferences_updated( $contact_id, $new_preference, $old_preference, $contact ) {
	if ( ! wi_mail_groundhogg_active() ) {
		return;
	}
	$negative = wi_mail_groundhogg_negative_statuses();
	if ( ! in_array( $new_preference, $negative, true ) ) {
		return;
	}
	if ( ! $contact instanceof \Groundhogg\Contact ) {
		$contact = \Groundhogg\get_contactdata( $contact_id );
	}
	if ( ! $contact || ! $contact->exists() ) {
		return;
	}
	wi_mail_groundhogg_sync_contact( $contact->get_email(), $new_preference, 'groundhogg_hook' );
}

/**
 * Cron: bulk sync all Groundhogg contacts with negative status since last cursor.
 */
function wi_cron_sync_groundhogg_bounces() {
	if ( ! wi_mail_groundhogg_active() ) {
		return;
	}

	global $wpdb;
	$table = $wpdb->prefix . 'gh_contacts';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
		return;
	}

	$negative = wi_mail_groundhogg_negative_statuses();
	if ( empty( $negative ) ) {
		return;
	}

	$placeholders = implode( ',', array_fill( 0, count( $negative ), '%d' ) );
	$cursor       = max( 0, (int) get_option( 'wi_mail_groundhogg_bounce_sync_cursor', 0 ) );
	$max_id       = $cursor;
	$updated      = 0;

	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, email, optin_status FROM {$table} WHERE id > %d AND optin_status IN ({$placeholders}) ORDER BY id ASC LIMIT 200",
			array_merge( array( $cursor ), $negative )
		),
		ARRAY_A
	);

	if ( empty( $rows ) ) {
		update_option( 'wi_mail_groundhogg_bounce_last_sync', time(), false );
		return 0;
	}

	foreach ( $rows as $row ) {
		$max_id = max( $max_id, (int) $row['id'] );
		$updated += wi_mail_groundhogg_sync_contact(
			(string) $row['email'],
			(int) $row['optin_status'],
			'groundhogg_cron'
		);
	}

	update_option( 'wi_mail_groundhogg_bounce_sync_cursor', $max_id, false );
	update_option( 'wi_mail_groundhogg_bounce_last_sync', time(), false );

	return $updated;

	if ( $updated > 0 && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		error_log( '[WI_MAIL_GROUNDHOGG] cron synced ' . $updated . ' bounce(s), cursor=' . $max_id );
	}
}

/**
 * Register Groundhogg hooks and cron schedule.
 */
function wi_mail_groundhogg_bounce_bootstrap() {
	if ( ! wi_mail_groundhogg_active() ) {
		return;
	}

	add_action(
		'groundhogg/contact/preferences/updated',
		'wi_mail_on_groundhogg_preferences_updated',
		20,
		4
	);

	if ( ! wp_next_scheduled( 'wi_cron_sync_groundhogg_bounces' ) ) {
		wp_schedule_event( time() + 180, 'five_minutes', 'wi_cron_sync_groundhogg_bounces' );
	}
}

add_action( 'init', 'wi_mail_groundhogg_bounce_bootstrap', 25 );
add_action( 'wi_cron_sync_groundhogg_bounces', 'wi_cron_sync_groundhogg_bounces' );
