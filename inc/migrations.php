<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

if ( empty( get_option( 'webinarignition_installer_version' ) ) ) {
	return;
}

global $wpdb;

// CHECK DB VERSION AND RUN MIGRATIONS
$webinarignition_db_version = get_option( 'webinarignition_db_version' );
$webinarignition_db_version = ! empty( $webinarignition_db_version ) ? $webinarignition_db_version : 0;


if ( $webinarignition_db_version < 9 ) {
	// add os/browser columns (live)
	$table_name = $wpdb->prefix . 'webinarignition_leads';
	$row = $wpdb->get_results( $wpdb->prepare(
		"SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE table_name = %s AND column_name = %s",
		$table_name,
		'gdpr_data'
	) );// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( empty( $row ) ) {
		$wpdb->query( "ALTER TABLE {$table_name} ADD COLUMN gdpr_data VARCHAR(256) DEFAULT NULL, ADD COLUMN event varchar(50), ADD COLUMN replay varchar(50),  ADD COLUMN trk1 varchar(50),ADD COLUMN trk2 varchar(50),ADD COLUMN trk3 varchar(50),ADD COLUMN trk4 varchar(50),ADD COLUMN trk5 varchar(50),ADD COLUMN trk6 varchar(50),ADD COLUMN trk7 varchar(50),ADD COLUMN trk8 varchar(50),ADD COLUMN trk9 varchar(50),ADD COLUMN lead_browser_and_os varchar(256)" );
	}


	$table_name = $wpdb->prefix . 'webinarignition_wi';
	$table_exists = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table_name ) );

	if ( empty( $table_exists ) ) {
		$sql = 'CREATE TABLE ' . $table_name . ' (
		ID INTEGER(100) UNSIGNED AUTO_INCREMENT,
		keyused varchar(150),
		switch varchar(150),
		UNIQUE KEY id (id)
		)ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci AUTO_INCREMENT=1;';
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}


	$table_name = $wpdb->prefix . 'webinarignition_leads_evergreen';

	$table_exists = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table_name ) );

	if ( empty( $table_exists ) ) {
		$sql = 'CREATE TABLE ' . $table_name . ' (
              ID INTEGER(100) UNSIGNED AUTO_INCREMENT,
              app_id varchar(20),
              name varchar(200),
              email varchar(200),
              phone varchar(200),
              skype varchar(200),
              created varchar(200),
              date_picked_and_live varchar(50),
              date_picked_and_live_check varchar(50),
              date_1_day_before varchar(50),
              date_1_day_before_check varchar(50),
              date_1_hour_before varchar(50),
              date_1_hour_before_check varchar(50),
              date_after_live varchar(50),
              date_after_live_check varchar(50),
              date_1_day_after varchar(50),
              date_1_day_after_check varchar(50),
              lead_timezone varchar(50),
              lead_status varchar(50),
              event varchar(50),
              replay varchar(50),
              trk1 varchar(50),
              trk2 varchar(50),
              trk3 varchar(50),
              trk4 varchar(50),
              trk5 varchar(50),
              trk6 varchar(50),
              trk7 varchar(50),
              trk8 varchar(50),
              trk9 varchar(50),
              lead_browser_and_os varchar(256),
              gdpr_data VARCHAR(256) DEFAULT NULL,
              UNIQUE KEY id (id)
              )ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci AUTO_INCREMENT=1;';
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( $sql );
	} else {
		// add os/browser columns (evergreen)
		$row = $wpdb->get_results( $wpdb->prepare(
			"SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE table_name = %s AND column_name = %s",
			$table_name,
			'gdpr_data'
		) );
		if ( empty( $row ) ) {
			$wpdb->query( "ALTER TABLE {$table_name} ADD COLUMN gdpr_data VARCHAR(256) DEFAULT NULL, ADD COLUMN event varchar(50), ADD COLUMN replay varchar(50),  ADD COLUMN trk1 varchar(50),ADD COLUMN trk2 varchar(50),ADD COLUMN trk3 varchar(50),ADD COLUMN trk4 varchar(50),ADD COLUMN trk5 varchar(50),ADD COLUMN trk6 varchar(50),ADD COLUMN trk7 varchar(50),ADD COLUMN trk8 varchar(50),ADD COLUMN trk9 varchar(50),ADD COLUMN lead_browser_and_os varchar(256)" );
		}
	}//end if



	// if this is an upgrade from old, legacy, version then add these columns. DB version in legacy == 5
	$table_name = $wpdb->prefix . 'webinarignition_questions';
	$row = $wpdb->get_results( $wpdb->prepare(
		"SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE table_name = %s AND column_name = %s",
		$table_name,
		'name'
	) );
	if ( empty( $row ) ) {
		$wpdb->query( "ALTER TABLE {$table_name} ADD COLUMN name VARCHAR(100) DEFAULT NULL, ADD COLUMN email varchar(100), ADD COLUMN attr1 varchar(50),ADD COLUMN attr2 varchar(50),ADD COLUMN attr3 varchar(50),ADD COLUMN attr4 varchar(50),ADD COLUMN attr5 varchar(50),ADD COLUMN answer TEXT NULL,ADD COLUMN webinarTime " );
	}



	// update old webinars with correct url of wi logo
	$table_name = $wpdb->prefix . 'webinarignition';
	$lst = $wpdb->get_results( $wpdb->prepare( "SELECT id, camtype FROM $table_name" ) );// phpcs:ignore WordPress.DB.DirectDatabaseQuery

	if ( ! empty( $lst ) ) {

		foreach ( $lst as $cmp ) {
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $cmp->id );
			if($webinar_data){
				$webinar_data->email_notiff_body_1 = str_replace( '//images/wi-logo.png', '/images/wi-logo.png', $webinar_data->email_notiff_body_1 );
				$webinar_data->email_notiff_body_2 = str_replace( '//images/wi-logo.png', '/images/wi-logo.png', $webinar_data->email_notiff_body_2 );
				$webinar_data->email_notiff_body_3 = str_replace( '//images/wi-logo.png', '/images/wi-logo.png', $webinar_data->email_notiff_body_3 );
				$webinar_data->email_notiff_body_4 = str_replace( '//images/wi-logo.png', '/images/wi-logo.png', $webinar_data->email_notiff_body_4 );
				$webinar_data->email_notiff_body_5 = str_replace( '//images/wi-logo.png', '/images/wi-logo.png', $webinar_data->email_notiff_body_5 );
				$webinar_data->email_signup_body   = str_replace( '//images/wi-logo.png', '/images/wi-logo.png', $webinar_data->email_signup_body );
	
	
				$webinar_data->email_notiff_body_1 = str_replace( 'webinarignition/images/wi-logo.png', 'webinar-ignition/images/wi-logo.png', $webinar_data->email_notiff_body_1 );
				$webinar_data->email_notiff_body_2 = str_replace( 'webinarignition/images/wi-logo.png', 'webinar-ignition/images/wi-logo.png', $webinar_data->email_notiff_body_2 );
				$webinar_data->email_notiff_body_3 = str_replace( 'webinarignition/images/wi-logo.png', 'webinar-ignition/images/wi-logo.png', $webinar_data->email_notiff_body_3 );
				$webinar_data->email_notiff_body_4 = str_replace( 'webinarignition/images/wi-logo.png', 'webinar-ignition/images/wi-logo.png', $webinar_data->email_notiff_body_4 );
				$webinar_data->email_notiff_body_5 = str_replace( 'webinarignition/images/wi-logo.png', 'webinar-ignition/images/wi-logo.png', $webinar_data->email_notiff_body_5 );
				$webinar_data->email_signup_body   = str_replace( 'webinarignition/images/wi-logo.png', 'webinar-ignition/images/wi-logo.png', $webinar_data->email_signup_body );
	
				update_option( 'webinarignition_campaign_' . $cmp->id, $webinar_data );
			}

		}//end foreach
	}//end if

	update_option( 'webinarignition_db_version', WEBINARIGNITION_DB_VERSION );

}//end if

if ( ! $webinarignition_db_version || $webinarignition_db_version < 12 ) {

	// $table_name = $wpdb->prefix . 'webinarignition_questions';
	// $wpdb->query( "ALTER TABLE {$table_name} MODIFY attr6 TEXT NULL" );
	// $wpdb->query( "ALTER TABLE {$table_name} CHANGE COLUMN attr6 answer TEXT" );

	// $wpdb->query( "ALTER TABLE {$table_name} MODIFY attr7 varchar NULL" );
	// $wpdb->query( "ALTER TABLE {$table_name} CHANGE COLUMN attr7 webinarTime varchar(50)" );

	update_option( 'webinarignition_db_version', WEBINARIGNITION_DB_VERSION );

}

if ( ! $webinarignition_db_version || $webinarignition_db_version < 16 ) {
	$table_name = $wpdb->prefix . 'webinarignition_verification';

	if ( $wpdb->get_var( "show tables like '$table_name'" ) !== $table_name ) {
		$sql = "CREATE TABLE $table_name (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		email varchar(150)  DEFAULT NULL,
		code INTEGER(100) DEFAULT NULL,  
		verified tinyint(4) DEFAULT NULL,  
		token varchar(150) DEFAULT NULL,
		PRIMARY KEY  (`id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( $sql );
	}

	update_option( 'webinarignition_db_version', WEBINARIGNITION_DB_VERSION );
}

add_action( 'init', 'wi_mail_legacy_from_identity_init_migration', 20 );

/**
 * Persist legacy smtp_* sender into email_templates_* (v1 + v2 one-time).
 */
function wi_mail_legacy_from_identity_init_migration() {
	if ( function_exists( 'wi_mail_migrate_legacy_from_identity_once' ) ) {
		wi_mail_migrate_legacy_from_identity_once();
	}
}

// Migration 13: auto-classify existing registration pages as gutenberg (WI-created) or gb_sc_custom (admin-linked).
// Runs on 'init' priority 1 so all plugin files (including wi-page-mode-admin.php) are loaded.
if ( $webinarignition_db_version < 13 ) {
	add_action( 'init', 'wi_migration_13_auto_classify', 1 );
}

// Migration 14: content-aware reclassification + initial unlinked SC page index.
// Must run AFTER Migration 13 (both at init:1 — 13 bumps DB to 13 first, then 14 runs).
if ( $webinarignition_db_version < 14 ) {
	add_action( 'init', 'wi_migration_14_scan_and_fix', 1 );
}

if ( ! function_exists( 'wi_migration_13_auto_classify' ) ) {
	function wi_migration_13_auto_classify() {
		if ( (int) get_option( 'webinarignition_db_version' ) >= 13 ) {
			return;
		}
		if ( function_exists( 'wi_auto_classify_registration_pages' ) ) {
			global $wpdb;
			$rows = $wpdb->get_col(// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'webinarignition_campaign_%'"
			);
			foreach ( $rows as $option_name ) {
				$cid = (int) str_replace( 'webinarignition_campaign_', '', $option_name );
				if ( $cid > 0 ) {
					wi_auto_classify_registration_pages( $cid );
				}
			}
		}
		update_option( 'webinarignition_db_version', 13 );
	}
}



if ( ! function_exists( 'wi_migration_14_scan_and_fix' ) ) {
	/**
	 * Fix pages mis-classified as 'gutenberg' by Migration 13 and build the initial unlinked SC index.
	 *
	 * A page is mis-classified when it is NOT truly WI-created (no _wi_created_by_wi, not a wizard
	 * slot, no webinarignition_registration_page_number) but contains a [wi_webinar_block block="reg_…"
	 * or "ty_…"] shortcode.  Those pages should be 'gb_sc_custom' — WI steps aside, the shortcode
	 * handles rendering, the active theme provides the layout.
	 */
	function wi_migration_14_scan_and_fix() {
		if ( (int) get_option( 'webinarignition_db_version' ) >= 14 ) {
			return;
		}

		// Collect wizard-slot IDs across all campaigns.
		$wizard_ids = function_exists( 'wi_collect_all_wizard_created_page_ids' )
			? wi_collect_all_wizard_created_page_ids()
			: array();

		// Fix mis-classified pages: 'gutenberg' but not truly WI-created AND has reg/ty shortcode.
		global $wpdb;
		$page_ids = $wpdb->get_col( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT DISTINCT pm.post_id
			   FROM {$wpdb->postmeta} pm
			   JOIN {$wpdb->posts}    p ON p.ID = pm.post_id
			  WHERE pm.meta_key   = %s
			    AND pm.meta_value = %s
			    AND p.post_type   = %s",
			'_wi_page_mode',
			'gutenberg',
			'page'
		) );
		foreach ( $page_ids as $raw_pid ) {
			$pid = (int) $raw_pid;
			if ( function_exists( 'wi_page_is_truly_wi_created' ) && wi_page_is_truly_wi_created( $pid, $wizard_ids ) ) {
				continue; // WI wizard created this page — keep gutenberg.
			}
			$content = get_post_field( 'post_content', $pid );
			if ( preg_match( '/\[wi_webinar_block\b[^\]]*\bblock=["\'](?:reg_|ty_)/', $content ) ) {
				update_post_meta( $pid, '_wi_page_mode', 'gb_sc_custom' );
			}
		}

		// Build the initial unlinked SC pages index (runs once; save_post keeps it current afterwards).
		if ( function_exists( 'wi_rescan_all_pages_for_unlinked_shortcodes' ) ) {
			wi_rescan_all_pages_for_unlinked_shortcodes();
		}

		update_option( 'webinarignition_db_version', 14 );
	}
}

// Migration 15: one-time — set Privacy Policy checkbox visibility to EU/EEA/UK/CH for campaigns that still used legacy "always" or had no explicit value.
if ( $webinarignition_db_version < 15 ) {
	add_action( 'init', 'wi_migration_15_gdpr_field_visibility_eu_default', 1 );
}

if ( ! function_exists( 'wi_migration_15_gdpr_field_visibility_eu_default' ) ) {
	/**
	 * Move existing webinars off implicit "always" to "eu_only". Preserves explicit "never" and "eu_only".
	 */
	function wi_migration_15_gdpr_field_visibility_eu_default() {
		if ( (int) get_option( 'webinarignition_db_version' ) >= 15 ) {
			return;
		}
		global $wpdb;
		$rows = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'webinarignition_campaign_%'"
		);
		foreach ( $rows as $option_name ) {
			$data = get_option( $option_name, false );
			if ( ! is_object( $data ) ) {
				continue;
			}
			$cur = isset( $data->gdpr_field_visibility ) ? sanitize_key( (string) $data->gdpr_field_visibility ) : '';
			if ( '' === $cur || 'always' === $cur || ! in_array( $cur, array( 'always', 'eu_only', 'never' ), true ) ) {
				$data->gdpr_field_visibility = 'eu_only';
				update_option( $option_name, $data );
			}
		}
		update_option( 'webinarignition_db_version', 15 );
	}
}

// Migration 17: per-lead mail delivery / bounce columns on live + evergreen lead tables.
add_action( 'init', 'wi_migration_17_lead_mail_columns', 1 );

if ( ! function_exists( 'wi_migration_17_lead_mail_columns' ) ) {
	/**
	 * Add email_status / bounce tracking columns to lead tables (Phase 1 mail foundation).
	 */
	function wi_migration_17_lead_mail_columns() {
		global $wpdb;

		if ( ! function_exists( 'wi_migration_17_add_mail_columns_to_table' ) ) {
			$bounce_file = defined( 'WEBINARIGNITION_PATH' ) ? WEBINARIGNITION_PATH . 'inc/wi-mail-bounce.php' : '';
			if ( $bounce_file && is_readable( $bounce_file ) ) {
				require_once $bounce_file;
			}
		}

		if ( ! function_exists( 'wi_migration_17_add_mail_columns_to_table' ) ) {
			return;
		}

		global $wpdb;
		$live_table = $wpdb->prefix . 'webinarignition_leads';
		if ( function_exists( 'wi_mail_lead_columns_ready' ) && wi_mail_lead_columns_ready( $live_table ) ) {
			update_option( 'wi_lead_mail_columns_v1', 1, false );
			return;
		}

		wi_migration_17_add_mail_columns_to_table( $live_table );
		wi_migration_17_add_mail_columns_to_table( $wpdb->prefix . 'webinarignition_leads_evergreen' );

		update_option( 'wi_lead_mail_columns_v1', 1, false );
		if ( (int) get_option( 'webinarignition_db_version' ) < 17 ) {
			update_option( 'webinarignition_db_version', 17 );
		}
	}
}


// Migration 18: lead_timezone on live leads table (staging/legacy DBs created before column existed).
add_action( 'init', 'wi_migration_18_live_lead_timezone_column', 1 );

if ( ! function_exists( 'wi_leads_live_has_timezone_column' ) ) {
	/**
	 * Whether wp_*_webinarignition_leads has lead_timezone (cached per request).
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

if ( ! function_exists( 'wi_migration_18_live_lead_timezone_column' ) ) {
	function wi_migration_18_live_lead_timezone_column() {
		if ( get_option( 'wi_live_lead_timezone_column_v1' ) ) {
			return;
		}
		global $wpdb;
		$table = $wpdb->prefix . 'webinarignition_leads';
		if ( ! wi_leads_live_has_timezone_column() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN lead_timezone varchar(50) DEFAULT NULL" );
		}
		update_option( 'wi_live_lead_timezone_column_v1', 1, false );
		if ( (int) get_option( 'webinarignition_db_version' ) < 18 ) {
			update_option( 'webinarignition_db_version', 18 );
		}
	}
}


if ( $webinarignition_db_version < 18 ) {
	if ( function_exists( 'wi_lead_identity_create_hash_alias_table' ) ) {
		wi_lead_identity_create_hash_alias_table();
	} else {
		$table_name = $wpdb->prefix . 'wi_lead_hash_alias';
		$charset    = $wpdb->get_charset_collate();
		$sql        = "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			app_id bigint(20) unsigned NOT NULL,
			lead_id bigint(20) unsigned NOT NULL,
			hash_alias char(40) NOT NULL,
			alias_type varchar(32) NOT NULL DEFAULT 'legacy_sha1_app_email',
			created datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY app_hash (app_id,hash_alias),
			KEY app_lead (app_id,lead_id)
		) {$charset};";
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}
	update_option( 'webinarignition_db_version', 18 );
}

// Migration 19: Index on (app_id, date_*_check) columns for indexed slot queries.
// Allows schedule_email_auto.php to load only due leads instead of SELECT * all leads.
if ( ! function_exists( 'wi_migration_19_notif_slot_indexes' ) ) {
	function wi_migration_19_notif_slot_indexes() {
		if ( get_option( 'wi_notif_slot_indexes_v1' ) ) {
			return;
		}
		global $wpdb;
		$table = $wpdb->prefix . 'webinarignition_leads_evergreen';

		// Helper: add index only when it does not already exist.
		$existing_index_names = $wpdb->get_col( "SHOW INDEX FROM `{$table}`", 2 ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$add_index = function( $index_name, $cols ) use ( $wpdb, $table, $existing_index_names ) {
			if ( ! in_array( $index_name, $existing_index_names, true ) ) {
				$wpdb->query( "ALTER TABLE `{$table}` ADD INDEX `{$index_name}` ({$cols})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		};

		$add_index( 'wi_eg_slot1', 'app_id, date_1_day_before_check(20), date_1_day_before(16)' );
		$add_index( 'wi_eg_slot2', 'app_id, date_1_hour_before_check(20), date_1_hour_before(16)' );
		$add_index( 'wi_eg_slot3', 'app_id, date_picked_and_live_check(20), date_picked_and_live(16)' );
		$add_index( 'wi_eg_slot4', 'app_id, date_after_live_check(20), date_after_live(16)' );
		$add_index( 'wi_eg_slot5', 'app_id, date_1_day_after_check(20), date_1_day_after(16)' );

		update_option( 'wi_notif_slot_indexes_v1', 1, false );
		if ( (int) get_option( 'webinarignition_db_version' ) < 19 ) {
			update_option( 'webinarignition_db_version', 19 );
		}
	}
}

if ( $webinarignition_db_version < 19 ) {
	wi_migration_19_notif_slot_indexes();
}

// Migration 20: Register AS-cleanup cron for failed EG notification jobs.
if ( ! function_exists( 'wi_migration_20_notif_eg_cleanup_cron' ) ) {
	function wi_migration_20_notif_eg_cleanup_cron() {
		if ( get_option( 'wi_notif_eg_cleanup_cron_v1' ) ) {
			return;
		}
		if ( ! wp_next_scheduled( 'wi_notif_eg_cleanup_failed' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'wi_notif_eg_cleanup_failed' );
		}
		update_option( 'wi_notif_eg_cleanup_cron_v1', 1, false );
		if ( (int) get_option( 'webinarignition_db_version' ) < 20 ) {
			update_option( 'webinarignition_db_version', 20 );
		}
	}
}

if ( ! function_exists( 'wi_notif_eg_cleanup_failed_handler' ) ) {
	/**
	 * Daily cleanup: purge AS failed jobs older than 7 days for EG notification group.
	 */
	function wi_notif_eg_cleanup_failed_handler() {
		if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
			return;
		}
		$failed = as_get_scheduled_actions(
			array(
				'group'    => 'webinar-ignition-notif',
				'status'   => \ActionScheduler_Store::STATUS_FAILED,
				'per_page' => 50,
				'date'     => gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ),
				'date_compare' => '<',
			),
			'ids'
		);
		if ( ! empty( $failed ) && function_exists( 'as_delete_scheduled_action' ) ) {
			foreach ( $failed as $action_id ) {
				as_delete_scheduled_action( (int) $action_id );
			}
		}
	}
}
add_action( 'wi_notif_eg_cleanup_failed', 'wi_notif_eg_cleanup_failed_handler' );

if ( $webinarignition_db_version < 20 ) {
	wi_migration_20_notif_eg_cleanup_cron();
}
