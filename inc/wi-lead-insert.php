<?php
/**
 * #A1027 — Owned lead-insert APIs (evergreen + live).
 *
 * Single place that inserts lead rows so every registration entry point shares
 * the same guarantees:
 *   - evergreen: migration 21 (GMT columns) runs before the insert,
 *   - the insert is guarded (no silent success on insert_id < 1),
 *   - the hash_ID is generated + stored the same way,
 *   - the confirmed option is seeded.
 *
 * Callers keep their own row/meta building; this only owns the insert mechanics.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_leads_live_has_timezone_column' ) ) {
	/**
	 * Whether wp_*_webinarignition_leads has the lead_timezone column (cached per request).
	 *
	 * Same answer as the twin in inc/migrations.php, but defined HERE on purpose: migrations.php
	 * returns early on a set 'wi_migrations_checkpoint' transient (line ~11), so its copy of this
	 * helper is not defined on those requests — and every caller that guarded on it then silently
	 * skipped writing lead_timezone (measured 2026-09-30 on Cloudways QA: all live leads had
	 * lead_timezone = NULL). This file is loaded unconditionally, so the answer is always available.
	 */
	function wi_leads_live_has_timezone_column() {
		static $has = null;
		if ( null !== $has ) {
			return $has;
		}
		global $wpdb;
		$table = $wpdb->prefix . 'webinarignition_leads';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$col = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE table_schema = DATABASE() AND table_name = %s AND column_name = 'lead_timezone'",
				$table
			)
		);
		$has = ! empty( $col );
		return $has;
	}
}

if ( ! function_exists( 'wi_normalize_phone_e164' ) ) {
	/**
	 * Server-side phone fallback normalisation (CRM/WhatsApp-clean storage).
	 *
	 * With intl-tel-input v29 (2026-09-07) the registration JS already sends E.164
	 * (e.g. "+491512345678"). This helper is the conservative no-JS / legacy fallback:
	 * it only rewrites numbers that ALREADY carry an explicit international dial code
	 * ('+' prefix) by stripping layout characters — it never guesses a country code,
	 * so a plain national number (e.g. "0151 1234567") passes through untouched rather
	 * than being silently stored under the wrong dial code.
	 *
	 * @param mixed $phone Raw phone value from a lead-submission input.
	 * @return string
	 */
	function wi_normalize_phone_e164( $phone ) {
		$phone = trim( (string) $phone );
		if ( '' === $phone || 0 !== strpos( $phone, '+' ) ) {
			return $phone;
		}
		$digits = preg_replace( '/[^0-9]/', '', $phone );
		$e164   = '+' . $digits;
		// E.164: 1–15 digits after '+', first digit non-zero (country code 1-9).
		return ( preg_match( '/^\+[1-9][0-9]{6,14}$/', $e164 ) ) ? $e164 : $phone;
	}
}

if ( ! function_exists( 'wi_insert_evergreen_lead' ) ) {
	/**
	 * Insert a prepared evergreen lead row and return a normalized result.
	 *
	 * @param array $args {
	 *     @type array      $row        Fully built column => value map for the insert.
	 *     @type int|string $webinar_id Campaign id (used for the hash). Defaults to row['app_id'].
	 *     @type string     $email      Registrant email (used for the hash). Defaults to row['email'].
	 *     @type string     $instant    'yes'|'no' — passed through for the caller's redirect decision.
	 * }
	 * @return array success, lead_id, lid, hash_ID, instant, redirect, error
	 */
	function wi_insert_evergreen_lead( array $args ) {
		global $wpdb;

		$row        = ( isset( $args['row'] ) && is_array( $args['row'] ) ) ? $args['row'] : array();
		$webinar_id = isset( $args['webinar_id'] ) ? $args['webinar_id'] : ( isset( $row['app_id'] ) ? $row['app_id'] : '' );
		$email      = isset( $args['email'] ) ? $args['email'] : ( isset( $row['email'] ) ? $row['email'] : '' );
		$instant    = isset( $args['instant'] ) ? (string) $args['instant'] : 'no';

		$fail = array(
			'success'  => 0,
			'lead_id'  => 0,
			'lid'      => '',
			'hash_ID'  => '',
			'instant'  => $instant,
			'redirect' => '',
			'error'    => __( 'We could not save your registration. Please try again.', 'webinar-ignition' ),
		);

		if ( empty( $row ) || '' === (string) $email ) {
			return $fail;
		}

		$table_db_name = $wpdb->prefix . 'webinarignition_leads_evergreen';

		if ( function_exists( 'wi_migration_21_eg_lead_gmt_columns' ) ) {
			wi_migration_21_eg_lead_gmt_columns();
		}

		$wpdb->hide_errors();
		$insert_ok = $wpdb->insert( $table_db_name, $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$lead_id   = (int) $wpdb->insert_id;

		if ( false === $insert_ok || $lead_id < 1 ) {
			return $fail;
		}

		$hash_id = sha1( $webinar_id . $email . $lead_id );
		update_option( 'webinarignition_lead_confirmed_' . $lead_id, false );
		$wpdb->query( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"UPDATE $table_db_name SET hash_ID = %s WHERE ID = %d",
			$hash_id,
			$lead_id
		) );

		$lid = ( function_exists( 'wi_is_lead_id_protected' ) && wi_is_lead_id_protected() ) ? $hash_id : $lead_id;

		return array(
			'success'  => 1,
			'lead_id'  => $lead_id,
			'lid'      => $lid,
			'hash_ID'  => $hash_id,
			'instant'  => $instant,
			'redirect' => '',
			'error'    => '',
		);
	}
}

if ( ! function_exists( 'wi_insert_live_lead' ) ) {
	/**
	 * Insert a prepared live lead row and return a normalized result.
	 *
	 * @param array $args {
	 *     @type array      $row        Fully built column => value map for the insert.
	 *     @type int|string $webinar_id Campaign id (used for the hash). Defaults to row['app_id'].
	 *     @type string     $email      Registrant email (used for the hash). Defaults to row['email'].
	 * }
	 * @return array success, lead_id, lid, hash_ID, error
	 */
	function wi_insert_live_lead( array $args ) {
		global $wpdb;

		$row        = ( isset( $args['row'] ) && is_array( $args['row'] ) ) ? $args['row'] : array();
		$webinar_id = isset( $args['webinar_id'] ) ? $args['webinar_id'] : ( isset( $row['app_id'] ) ? $row['app_id'] : '' );
		$email      = isset( $args['email'] ) ? $args['email'] : ( isset( $row['email'] ) ? $row['email'] : '' );

		$fail = array(
			'success' => 0,
			'lead_id' => 0,
			'lid'     => '',
			'hash_ID' => '',
			'error'   => __( 'We could not save your registration. Please try again.', 'webinar-ignition' ),
		);

		if ( empty( $row ) || '' === (string) $email ) {
			return $fail;
		}

		$table_db_name = $wpdb->prefix . 'webinarignition_leads';

		$wpdb->hide_errors();
		$insert_ok = $wpdb->insert( $table_db_name, $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$lead_id   = (int) $wpdb->insert_id;

		if ( false === $insert_ok || $lead_id < 1 ) {
			return $fail;
		}

		$hash_id = sha1( $webinar_id . $email . $lead_id );
		update_option( 'webinarignition_lead_confirmed_' . $lead_id, false );
		$wpdb->query( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"UPDATE $table_db_name SET hash_ID = %s WHERE ID = %d",
			$hash_id,
			$lead_id
		) );

		$lid = ( function_exists( 'wi_is_lead_id_protected' ) && wi_is_lead_id_protected() ) ? $hash_id : $lead_id;

		return array(
			'success' => 1,
			'lead_id' => $lead_id,
			'lid'     => $lid,
			'hash_ID' => $hash_id,
			'error'   => '',
		);
	}
}
