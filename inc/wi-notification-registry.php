<?php
/**
 * WI Notification Registry — slot definitions, column maps, DST-safe helpers.
 *
 * This file is the single source of truth for notification-slot metadata.
 * It does NOT send emails. Sending stays in schedule_email_auto.php (EG)
 * and wi-mail-notification-schedule.php / wi-mail-batch-scheduler.php (Live).
 *
 * Usage:
 *   $slots    = wi_notif_registry();               // all 5 slot definitions
 *   $slot     = wi_notif_registry_slot( 2 );       // slot #2 (1 hour before)
 *   $col_date = wi_notif_registry_eg_date_col(2);  // 'date_1_hour_before'
 *   $col_chk  = wi_notif_registry_eg_check_col(2); // 'date_1_hour_before_check'
 *   $live_key = wi_notif_registry_live_status_key(2); // 'email_notiff_status_2'
 *
 * DST helpers:
 *   $dt = wi_notif_dst_safe_create( '2026-03-29 02:30', 'Europe/Berlin' );
 *   wi_notif_validate_lead_tz( $tz_string ); // returns normalized IANA or 'UTC'
 *
 * @package WebinarIgnition
 * @since   4.12.67
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns all 5 notification slot definitions.
 *
 * Each entry:
 *  'num'             int    Slot number 1-5 (canonical, never changes)
 *  'key'             string Short key (matches wi_mail_notif_slot_key())
 *  'label'           string Human-readable label (translatable)
 *  'dir'             string 'before'|'after'|'at'
 *  'default_val'     int    Default offset value
 *  'default_unit'    string 'day'|'hour'|'min'
 *  'burst'           bool   true = time-critical slot (burst sending, no spread)
 *  'eg_date_col'     string Column in wp_webinarignition_leads_evergreen for scheduled time
 *  'eg_check_col'    string Column for sent/skipped flag
 *  'live_status_key' string Property on campaign object for live-webinar status
 *
 * @return array<int,array<string,mixed>>
 */
function wi_notif_registry() {
	static $registry = null;
	if ( null !== $registry ) {
		return $registry;
	}
	$registry = array(
		1 => array(
			'num'              => 1,
			'key'              => 'daybefore',
			'label'            => __( '1 Day Before', 'webinar-ignition' ),
			'dir'              => 'before',
			'default_val'      => 1,
			'default_unit'     => 'day',
			'burst'            => false,
			'eg_date_col'      => 'date_1_day_before',
			'eg_check_col'     => 'date_1_day_before_check',
			'live_status_key'  => 'email_notiff_status_1',
		),
		2 => array(
			'num'              => 2,
			'key'              => 'hourbefore',
			'label'            => __( '1 Hour Before', 'webinar-ignition' ),
			'dir'              => 'before',
			'default_val'      => 1,
			'default_unit'     => 'hour',
			'burst'            => false,
			'eg_date_col'      => 'date_1_hour_before',
			'eg_check_col'     => 'date_1_hour_before_check',
			'live_status_key'  => 'email_notiff_status_2',
		),
		3 => array(
			'num'              => 3,
			'key'              => 'live',
			'label'            => __( 'At Live Start', 'webinar-ignition' ),
			'dir'              => 'at',
			'default_val'      => 0,
			'default_unit'     => 'min',
			'burst'            => true,
			'eg_date_col'      => 'date_picked_and_live',
			'eg_check_col'     => 'date_picked_and_live_check',
			'live_status_key'  => 'email_notiff_status_3',
		),
		4 => array(
			'num'              => 4,
			'key'              => 'hourafter',
			'label'            => __( 'After Live', 'webinar-ignition' ),
			'dir'              => 'after',
			'default_val'      => 1,
			'default_unit'     => 'hour',
			'burst'            => false,
			'eg_date_col'      => 'date_after_live',
			'eg_check_col'     => 'date_after_live_check',
			'live_status_key'  => 'email_notiff_status_4',
		),
		5 => array(
			'num'              => 5,
			'key'              => 'dayafter',
			'label'            => __( '1 Day After', 'webinar-ignition' ),
			'dir'              => 'after',
			'default_val'      => 1,
			'default_unit'     => 'day',
			'burst'            => false,
			'eg_date_col'      => 'date_1_day_after',
			'eg_check_col'     => 'date_1_day_after_check',
			'live_status_key'  => 'email_notiff_status_5',
		),
	);
	return $registry;
}

/**
 * Get a single slot definition by number.
 *
 * @param int $num Slot number 1-5.
 * @return array|null Slot definition or null if not found.
 */
function wi_notif_registry_slot( $num ) {
	$r   = wi_notif_registry();
	$num = (int) $num;
	return isset( $r[ $num ] ) ? $r[ $num ] : null;
}

/**
 * Evergreen lead column for scheduled send time.
 *
 * @param int $num Slot number 1-5.
 * @return string Column name or empty string.
 */
function wi_notif_registry_eg_date_col( $num ) {
	$slot = wi_notif_registry_slot( $num );
	return $slot ? (string) $slot['eg_date_col'] : '';
}

/**
 * Evergreen lead column for sent/skipped flag.
 *
 * @param int $num Slot number 1-5.
 * @return string Column name or empty string.
 */
function wi_notif_registry_eg_check_col( $num ) {
	$slot = wi_notif_registry_slot( $num );
	return $slot ? (string) $slot['eg_check_col'] : '';
}

/**
 * Live-webinar campaign-object property key for notification status.
 *
 * @param int $num Slot number 1-5.
 * @return string Property key or empty string.
 */
function wi_notif_registry_live_status_key( $num ) {
	$slot = wi_notif_registry_slot( $num );
	return $slot ? (string) $slot['live_status_key'] : '';
}

// --- DST-Safe Helpers ---------------------------------------------------------

/**
 * Create a DateTimeImmutable from a 'Y-m-d H:i' wall-clock string in a given
 * timezone, with DST-gap hardening.
 *
 * When a wall-clock time falls into a DST gap (e.g. 02:30 Europe/Berlin on
 * 2026-03-29 which does not exist), PHP silently adjusts the time. This helper
 * detects the adjustment and keeps the post-gap value PHP chose, logging a
 * debug notice so the host can see it happened.
 *
 * @param string $wall_clock 'Y-m-d H:i' or 'Y-m-d H:i:s' in the given TZ.
 * @param string $iana_tz    IANA timezone string (e.g. 'Europe/Berlin').
 * @return DateTimeImmutable|false DateTimeImmutable on success, false when $wall_clock is not a readable date/time (caller must check).
 */
function wi_notif_dst_safe_create( $wall_clock, $iana_tz ) {
	$wall_clock = trim( (string) $wall_clock );
	$iana_tz    = wi_notif_validate_lead_tz( $iana_tz );

	try {
		$dtz = new DateTimeZone( $iana_tz );
	} catch ( Exception $e ) {
		$dtz = new DateTimeZone( 'UTC' );
	}

	// Try strict format first.
	$dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $wall_clock, $dtz );
	if ( ! $dt instanceof DateTimeImmutable ) {
		$dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $wall_clock, $dtz );
	}
	if ( ! $dt instanceof DateTimeImmutable ) {
		try {
			$dt = new DateTimeImmutable( $wall_clock, $dtz );
		} catch ( Exception $e ) {
			return false; // Unreadable wall-clock value (e.g. an unresolved date placeholder) — caller must reject cleanly instead of crashing.
		}
	}

	// DST-gap detection: PHP adjusts time silently when a wall-clock time does
	// not exist. Detect by comparing requested HH:MM to actual output.
	if ( strlen( $wall_clock ) >= 16 ) {
		$input_hhmm  = substr( $wall_clock, 11, 5 );
		$actual_hhmm = $dt->format( 'H:i' );
		if ( $input_hhmm !== $actual_hhmm ) {
			error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				sprintf(
					'[WI Notification Registry] DST gap: requested %s %s, adjusted to %s. TZ: %s',
					$wall_clock,
					$iana_tz,
					$dt->format( 'Y-m-d H:i' ),
					$iana_tz
				)
			);
		}
	}

	return $dt;
}

/**
 * Validate and normalize a timezone string to IANA format.
 *
 * Delegates to WiEventSchedule::normalize_tz() when available.
 * Falls back to 'UTC' for invalid strings.
 *
 * @param string $tz_raw Raw timezone string from lead or webinar data.
 * @return string Valid IANA timezone string (fallback: 'UTC').
 */
function wi_notif_validate_lead_tz( $tz_raw ) {
	$tz_raw = trim( (string) $tz_raw );

	if ( '' === $tz_raw ) {
		return 'UTC';
	}

	if ( class_exists( 'WiEventSchedule' ) ) {
		$normalized = WiEventSchedule::normalize_tz( $tz_raw );
		if ( '' !== $normalized ) {
			try {
				new DateTimeZone( $normalized );
				return $normalized;
			} catch ( Exception $e ) {
				// Fall through to direct validation.
			}
		}
	}

	try {
		new DateTimeZone( $tz_raw );
		return $tz_raw;
	} catch ( Exception $e ) {
		return 'UTC';
	}
}

/**
 * Build all 5 reminder DateTimeImmutable objects from a live-start DateTime.
 *
 * Evergreen analogue of WiEventSchedule::build_notification_times().
 * Uses wi_mail_notif_slot_datetime() (offset/manual-aware) when available,
 * otherwise falls back to the registry default offsets.
 *
 * @param DateTimeImmutable $dt_live      Anchor: webinar live-start in any TZ.
 * @param int               $duration     Webinar duration in minutes.
 * @param object|null       $webinar_data Campaign data object (for custom offsets).
 * @return array<int,DateTimeImmutable> Keys 1-5.
 */
function wi_notif_registry_build_reminder_dts( DateTimeImmutable $dt_live, $duration, $webinar_data = null ) {
	$duration = max( 1, (int) $duration );
	$result   = array();

	if ( function_exists( 'wi_mail_notif_slot_datetime' ) && $webinar_data ) {
		for ( $num = 1; $num <= 5; $num++ ) {
			$result[ $num ] = wi_mail_notif_slot_datetime( $dt_live, $num, $duration, $webinar_data );
		}
		return $result;
	}

	// Fallback: hard-coded offsets matching registry defaults.
	$result[1] = $dt_live->modify( '-1 day' );
	$result[2] = $dt_live->modify( '-1 hour' );
	$result[3] = $dt_live;
	$result[4] = $dt_live->modify( '+' . ( $duration + 60 ) . ' minutes' );
	$result[5] = $dt_live->modify( '+1 day' );

	return $result;
}
