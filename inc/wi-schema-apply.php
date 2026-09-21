<?php
/**
 * Version-gated dbDelta apply for WI schema registry.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_schema_apply_all' ) ) {
	/**
	 * Apply all registry table definitions (idempotent). O(1) return when schema version current.
	 *
	 * @param bool $force Skip version gate (activation hook).
	 * @return void
	 */
	function wi_schema_apply_all( $force = false ) {
		if ( ! $force && (int) get_option( 'webinarignition_schema_version', 0 ) >= WI_SCHEMA_VERSION ) {
			return;
		}

		if ( ! function_exists( 'wi_schema_registry_sql_map' ) ) {
			require_once WEBINARIGNITION_PATH . 'inc/wi-schema-registry.php';
		}

		global $wpdb;
		$wpdb->hide_errors();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		foreach ( wi_schema_registry_sql_map() as $sql ) {
			dbDelta( $sql );
		}

		if ( function_exists( 'wi_schema_apply_evergreen_slot_indexes' ) ) {
			wi_schema_apply_evergreen_slot_indexes();
		}
		if ( function_exists( 'wi_schema_apply_funnel_admin_test_column' ) ) {
			wi_schema_apply_funnel_admin_test_column();
		}
		if ( function_exists( 'wi_schema_apply_funnel_utm_key' ) ) {
			wi_schema_apply_funnel_utm_key();
		}
		if ( function_exists( 'wi_schema_apply_evergreen_ar_delivered_column' ) ) {
			wi_schema_apply_evergreen_ar_delivered_column();
		}
		if ( function_exists( 'wi_schema_apply_lead_utm_columns' ) ) {
			wi_schema_apply_lead_utm_columns();
		}

		$identity_file = WEBINARIGNITION_PATH . 'inc/wi-lead-identity-migration.php';
		if ( is_readable( $identity_file ) ) {
			require_once $identity_file;
		}
		if ( function_exists( 'wi_lead_identity_create_hash_alias_table' ) ) {
			wi_lead_identity_create_hash_alias_table();
		}

		if ( ! class_exists( 'WebinarignitionLeadsManager' ) ) {
			$leads_mgr = WEBINARIGNITION_PATH . 'inc/class.WebinarignitionLeadsManager.php';
			if ( is_readable( $leads_mgr ) ) {
				require_once $leads_mgr;
			}
		}
		if ( class_exists( 'WebinarignitionLeadsManager' ) ) {
			WebinarignitionLeadsManager::webinarignition_create_meta_tables();
		}

		update_option( 'webinarignition_schema_version', WI_SCHEMA_VERSION, false );
		update_option( 'wi_lead_mail_columns_v1', 1, false );
		update_option( 'wi_live_lead_timezone_column_v1', 1, false );
		update_option( 'wi_eg_lead_gmt_columns_v1', 1, false );

		if ( (int) get_option( 'webinarignition_db_version' ) < WI_SCHEMA_VERSION ) {
			update_option( 'webinarignition_db_version', WI_SCHEMA_VERSION );
		}
	}
}

add_action( 'init', 'wi_schema_apply_all', 0 );
