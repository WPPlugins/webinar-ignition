<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

// #PERF: single transient to skip all migration checks on admin page loads when
// no migrations are pending. Cleared whenever WEBINARIGNITION_DB_VERSION changes.
add_action( 'update_option_webinarignition_db_version', function () {
	delete_transient( 'wi_migrations_checkpoint' );
} );

if ( get_transient( 'wi_migrations_checkpoint' ) ) {
	return;
}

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
	$lst = $wpdb->get_results( "SELECT id, camtype FROM {$table_name}" );// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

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
		if ( function_exists( 'wi_schema_apply_all' ) ) {
			wi_schema_apply_all();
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
		if ( function_exists( 'wi_schema_apply_all' ) ) {
			wi_schema_apply_all();
		}
	}
}


if ( $webinarignition_db_version < 18 ) {
	$wi_identity_file = defined( 'WEBINARIGNITION_PATH' ) ? WEBINARIGNITION_PATH . 'inc/wi-lead-identity-migration.php' : '';
	if ( $wi_identity_file && is_readable( $wi_identity_file ) ) {
		require_once $wi_identity_file;
	}
	if ( function_exists( 'wi_lead_identity_create_hash_alias_table' ) ) {
		wi_lead_identity_create_hash_alias_table();
	}
	update_option( 'webinarignition_db_version', 18 );
}

// Migration 19: Index on (app_id, date_*_check) columns for indexed slot queries.
// Allows schedule_email_auto.php to load only due leads instead of SELECT * all leads.
if ( ! function_exists( 'wi_migration_19_notif_slot_indexes' ) ) {
	function wi_migration_19_notif_slot_indexes() {
		if ( function_exists( 'wi_schema_apply_all' ) ) {
			wi_schema_apply_all();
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

// Migration 21: GMT variants of evergreen lead reminder date columns (callback.php inserts these; missing columns fail the AJAX registration insert).
add_action( 'init', 'wi_migration_21_eg_lead_gmt_columns', 1 );

if ( ! function_exists( 'wi_eg_leads_gmt_columns_ready' ) ) {
	/**
	 * Whether wp_*_webinarignition_leads_evergreen has the GMT date columns (migration 21 applied).
	 *
	 * @param string $table Full table name.
	 * @return bool
	 */
	function wi_eg_leads_gmt_columns_ready( $table ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$row = $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM `' . $table . '` LIKE %s', 'date_picked_and_live_gmt' ) );
		return ! empty( $row );
	}
}

if ( ! function_exists( 'wi_migration_21_eg_lead_gmt_columns' ) ) {
	function wi_migration_21_eg_lead_gmt_columns() {
		if ( function_exists( 'wi_schema_apply_all' ) ) {
			wi_schema_apply_all();
		}
	}
}

// Migration 22: KI / AI-created webinars — Privacy checkbox visibility default EU/EEA/UK/CH (not Always save-trap).
// Done-flag (not only db_version) so a skipped/raced bump cannot leave AI campaigns on always/empty.
if ( $webinarignition_db_version < 22 || ! get_option( 'webinarignition_mig_22_ai_gdpr_done' ) ) {
	add_action( 'init', 'wi_migration_22_ai_gdpr_field_visibility_eu_default', 1 );
}

if ( ! function_exists( 'wi_migration_22_campaign_is_ai_created' ) ) {
	/**
	 * Whether a campaign object is AI-created (explicit marker or legacy template_3 heuristic).
	 *
	 * @param object $data Campaign settings object.
	 * @return bool
	 */
	function wi_migration_22_campaign_is_ai_created( $data ) {
		if ( ! is_object( $data ) ) {
			return false;
		}
		$created_by = isset( $data->webinar_created_by ) ? strtolower( (string) $data->webinar_created_by ) : '';
		if ( 'ai' === $created_by ) {
			return true;
		}
		if ( empty( $data->custom_registration_pages ) ) {
			return false;
		}
		$pages_json = wp_json_encode( $data->custom_registration_pages );
		return ( is_string( $pages_json )
			&& false !== strpos( $pages_json, 'template_3' )
			&& false !== strpos( $pages_json, 'picsum.photos' )
			&& false !== strpos( $pages_json, 'wi_webinar_block' ) );
	}
}

if ( ! function_exists( 'wi_migration_22_ai_gdpr_field_visibility_eu_default' ) ) {
	/**
	 * For AI webinars: empty / invalid / always → eu_only. Preserves explicit never.
	 */
	function wi_migration_22_ai_gdpr_field_visibility_eu_default() {
		if ( get_option( 'webinarignition_mig_22_ai_gdpr_done' ) ) {
			if ( (int) get_option( 'webinarignition_db_version' ) < 22 ) {
				update_option( 'webinarignition_db_version', 22 );
			}
			return;
		}
		global $wpdb;
		$rows = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'webinarignition_campaign_%'"
		);
		foreach ( $rows as $option_name ) {
			$data = get_option( $option_name, false );
			if ( ! wi_migration_22_campaign_is_ai_created( $data ) ) {
				continue;
			}
			$cur = isset( $data->gdpr_field_visibility ) ? sanitize_key( (string) $data->gdpr_field_visibility ) : '';
			if ( 'never' === $cur || 'eu_only' === $cur ) {
				continue;
			}
			if ( '' === $cur || 'always' === $cur || ! in_array( $cur, array( 'always', 'eu_only', 'never' ), true ) ) {
				$data->gdpr_field_visibility = 'eu_only';
				update_option( $option_name, $data );
			}
		}
		update_option( 'webinarignition_mig_22_ai_gdpr_done', 1 );
		update_option( 'webinarignition_db_version', 22 );
	}
}

if ( isset( $webinarignition_db_version ) && ( $webinarignition_db_version < 22 || ! get_option( 'webinarignition_mig_22_ai_gdpr_done' ) ) && did_action( 'init' ) ) {
	wi_migration_22_ai_gdpr_field_visibility_eu_default();
}

/**
 * Take the campaign records that are already in the database out of the autoload set.
 *
 * The filter in inc/Functions/extra_functions.php only covers records created from now on.
 * Everything created before it keeps the autoload value WordPress picked while the row was still
 * empty — see the note there. On this staging that was 68 records and 5.77 MB carried into memory
 * on every request, admin and participant alike.
 *
 * Deliberately not gated on $webinarignition_db_version: that counter is kept at WI_SCHEMA_VERSION
 * by inc/wi-schema-apply.php, so an install that already reached it would skip a version-gated
 * step entirely. Its own flag is set even when nothing had to change, so this runs once and then
 * costs a single cached option read.
 */
if ( ! get_option( 'webinarignition_mig_campaign_autoload_done' ) ) {
	if ( function_exists( 'wp_set_options_autoload' ) ) {
		$wi_autoloaded_campaigns = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'webinarignition_campaign_%' AND autoload IN ( 'yes', 'on', 'auto', 'auto-on' )"
		);
		if ( ! empty( $wi_autoloaded_campaigns ) ) {
			wp_set_options_autoload( $wi_autoloaded_campaigns, false );
		}
		update_option( 'webinarignition_mig_campaign_autoload_done', 1 );
	}
}

/**
 * The same, one row per registrant: take the confirmation flags out of the autoload set.
 *
 * `webinarignition_lead_confirmed_<lead id>` grows by one autoloaded row per registration and is
 * never removed, so an established site carries the whole set into memory on every request. On
 * this staging that was 748 rows — 40% of all autoloaded options, 26 KB per request — of which
 * 174 belonged to registrants who no longer exist.
 *
 * The filter in inc/Functions/extra_functions.php only covers flags written from now on; this
 * corrects the rows that are already there. Same reasoning as the campaign migration above for
 * why it carries its own flag instead of a $webinarignition_db_version gate.
 */
if ( ! get_option( 'webinarignition_mig_lead_confirmed_autoload_done' ) ) {
	if ( function_exists( 'wp_set_options_autoload' ) ) {
		$wi_autoloaded_lead_flags = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'webinarignition_lead_confirmed_%' AND autoload IN ( 'yes', 'on', 'auto', 'auto-on' )"
		);
		if ( ! empty( $wi_autoloaded_lead_flags ) ) {
			wp_set_options_autoload( $wi_autoloaded_lead_flags, false );
		}
		update_option( 'webinarignition_mig_lead_confirmed_autoload_done', 1 );
	}
}

/**
 * The asset page index: out of the autoload set, and without the pages that no longer exist.
 *
 * `wi_asset_page_index` maps post id → {mode, tags} and is read on every frontend request, but
 * only ever for the one page being viewed. It was stored with autoload on, so it also rode along
 * on admin, admin-ajax, cron, REST and WP-CLI requests, where nothing reads it. Measured on this
 * staging: 135 KB, 27% of the whole autoload payload. Frontend cost is a wash (the separate read
 * costs what the smaller alloptions saves); every other request saves the full 135 KB.
 *
 * Second half: until WI_Asset_Gate::remove_index_for_post() nothing dropped an entry when a page
 * was permanently deleted, so 442 of 1360 entries here pointed at posts that no longer existed.
 * The hook covers deletions from now on; this clears what is already there.
 *
 * Same reasoning as the two migrations above for why it carries its own flag.
 */
if ( ! get_option( 'webinarignition_mig_asset_index_autoload_done' ) ) {
	if ( function_exists( 'wp_set_options_autoload' ) ) {
		wp_set_options_autoload( array( 'wi_asset_page_index' ), false );

		$wi_asset_index = get_option( 'wi_asset_page_index', array() );
		if ( is_array( $wi_asset_index ) && ! empty( $wi_asset_index ) ) {
			$wi_asset_index_ids = array_values( array_filter( array_map( 'intval', array_keys( $wi_asset_index ) ) ) );
			if ( ! empty( $wi_asset_index_ids ) ) {
				$wi_asset_index_live = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
					"SELECT ID FROM {$wpdb->posts} WHERE ID IN (" . implode( ',', $wi_asset_index_ids ) . ')'
				);
				$wi_asset_index_live = array_flip( array_map( 'intval', (array) $wi_asset_index_live ) );

				$wi_asset_index_kept = array();
				foreach ( $wi_asset_index as $wi_asset_index_key => $wi_asset_index_row ) {
					if ( isset( $wi_asset_index_live[ (int) $wi_asset_index_key ] ) ) {
						$wi_asset_index_kept[ $wi_asset_index_key ] = $wi_asset_index_row;
					}
				}

				if ( count( $wi_asset_index_kept ) !== count( $wi_asset_index ) ) {
					update_option( 'wi_asset_page_index', $wi_asset_index_kept, false );
					if ( class_exists( 'WI_Asset_Gate' ) ) {
						WI_Asset_Gate::bust_cache();
					}
				}
			}
		}

		update_option( 'webinarignition_mig_asset_index_autoload_done', 1 );
	}
}

/**
 * The campaign records under the pre-`webinarignition_campaign_` name: out of the autoload set.
 *
 * `webinarignition_webinar_<id>` is a whole campaign record written by a plugin version older than
 * this repository. Nothing in the current code reads or writes it — the only live option name that
 * starts the same way is `webinarignition_webinar_<id>_updated_after_popup`, which is a different
 * row. The record was left behind when campaigns moved to `webinarignition_campaign_<id>`, and it
 * kept the autoload value from back then, so every request on an upgraded site still carries a
 * second, stale copy of the campaign. Measured on this staging: 34 KB for a single leftover.
 *
 * Only the autoload flag is changed. The rows stay: throwing away a copy of a campaign is a bigger
 * decision than this, and once it is out of the autoload set it costs nothing per request.
 *
 * The REGEXP is deliberate — a LIKE would also catch `..._status_<id>` and `..._updated_after_popup`.
 * Same reasoning as the migrations above for why this carries its own flag instead of a version gate.
 */
if ( ! get_option( 'webinarignition_mig_legacy_webinar_autoload_done' ) ) {
	if ( function_exists( 'wp_set_options_autoload' ) ) {
		$wi_legacy_webinar_opts = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT option_name FROM {$wpdb->options}
			 WHERE option_name REGEXP '^webinarignition_webinar_[0-9]+$'
			 AND autoload IN ( 'yes', 'on', 'auto', 'auto-on' )"
		);
		if ( ! empty( $wi_legacy_webinar_opts ) ) {
			wp_set_options_autoload( $wi_legacy_webinar_opts, false );
		}
		update_option( 'webinarignition_mig_legacy_webinar_autoload_done', 1 );
	}
}

/**
 * The frontend path cache: drop the paths that no longer belong to a published WI page.
 *
 * `webinarignition_frontend_paths` decides whether a URL gets the WI theme override, and it is read
 * on every frontend request — it stays in the autoload set for that reason. What was wrong is that
 * nothing ever took a path back out: `update_webinar_paths_cache()` did not check post status, so a
 * WI page returned to draft stayed listed, and there was no hook on trashing at all. A visitor
 * hitting such a URL gets a 404 that WI still dresses as a WI page. Measured on this staging: 81 of
 * 952 paths, 64 of them for pages that were deleted years ago.
 *
 * Both gaps are closed in inc/block-editor-theme-override.php; this clears what is already there by
 * letting the builder write the list from scratch — the same query that defines what belongs in it.
 *
 * Dropping the built-marker is all it takes: build_frontend_paths_cache() already runs on `init`
 * and rebuilds whenever that marker is missing. Calling the rebuild from here would not work —
 * migrations.php is included from the plugin constructor, long before `init`.
 */
if ( ! get_option( 'webinarignition_mig_frontend_paths_pruned' ) ) {
	delete_option( 'webinarignition_paths_cache_built_v1' );
	update_option( 'webinarignition_mig_frontend_paths_pruned', 1 );
}

// #PERF: set transient so next admin page load skips all migration checks (unless version changed).
$wi_checkpoint_ttl = 24 * HOUR_IN_SECONDS;
set_transient( 'wi_migrations_checkpoint', 1, $wi_checkpoint_ttl );

/**
 * Remove legacy shared `event.ics` calendar attachments (once).
 *
 * Before wi_ics_attachment_path() (2026-07-31) every registration overwrote the same
 * `event.ics` inside the uploads month folder, and that file carried the LAST person's
 * personal join URL with their lead hash at a guessable address. The per-lead names
 * (`wi-event-<token>.ics`) are cleaned up after every request; the old shared files are
 * not, because nothing ever deleted them. This runs once and removes only files that
 * match the legacy fixed name exactly, so a participant's personal link stops sitting at
 * rest in uploads on upgraded installs. Nothing else is touched.
 *
 * #J10 / 59-1 (Tobias A, 2026-08-30).
 */
if ( ! get_option( 'webinarignition_mig_legacy_event_ics_done' ) ) {
	$wi_ics_uploads = wp_upload_dir();
	$wi_ics_root    = trailingslashit( (string) $wi_ics_uploads['basedir'] );
	$wi_ics_removed = 0;
	if ( is_dir( $wi_ics_root ) ) {
		$wi_ics_months = glob( $wi_ics_root . '????/??', GLOB_ONLYDIR );
		foreach ( (array) $wi_ics_months as $wi_ics_month ) {
			$wi_ics_file = trailingslashit( $wi_ics_month ) . 'event.ics';
			if ( is_file( $wi_ics_file ) ) {
				wp_delete_file( $wi_ics_file );
				$wi_ics_removed++;
			}
		}
	}
	if ( function_exists( 'WebinarIgnition_Logs' ) && method_exists( 'WebinarIgnition_Logs', 'add' ) ) {
		WebinarIgnition_Logs::add(
			sprintf(
				/* translators: %d: number of removed legacy calendar files */
				__( 'Legacy calendar files removed: %d', 'webinar-ignition' ),
				$wi_ics_removed
			),
			0,
			'notice'
		);
	}
	update_option( 'webinarignition_mig_legacy_event_ics_done', 1 );
}
