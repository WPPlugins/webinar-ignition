<?php
/**
 * Canonical WI table schemas for dbDelta (frozen utf8 charset).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WI_SCHEMA_VERSION' ) ) {
	define( 'WI_SCHEMA_VERSION', 28 );
}

/**
 * Frozen table suffix for legacy utf8 WI core tables (not $wpdb->get_charset_collate()).
 *
 * @return string
 */
function wi_schema_registry_table_suffix() {
	return 'ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci';
}

/**
 * webinarignition_questions_new is legacy read-only on old installs; never create via registry.
 */
function wi_schema_registry_questions_new_excluded_note() {
	// Intentionally excluded: compat-only reads in callback2 / QA — do not dbDelta-create.
}

/**
 * @return array<string, string> Logical key => full CREATE TABLE SQL for dbDelta.
 */
function wi_schema_registry_sql_map() {
	global $wpdb;
	$prefix = $wpdb->prefix;
	$suffix = wi_schema_registry_table_suffix();

	$mail_cols = "
                  email_status varchar(32) NOT NULL DEFAULT '',
                  email_last_mail_type varchar(64) NOT NULL DEFAULT '',
                  email_bounced tinyint(1) NOT NULL DEFAULT 0,
                  email_bounce_kind varchar(16) NOT NULL DEFAULT '',
                  email_attempts smallint unsigned NOT NULL DEFAULT 0,
                  email_next_attempt_at datetime DEFAULT NULL,
                  email_sent_at datetime DEFAULT NULL,
                  email_last_error text,
                  email_bounced_at datetime DEFAULT NULL";

	return array(
		'webinarignition'              => 'CREATE TABLE ' . $prefix . 'webinarignition (
                    ID int(100) unsigned NOT NULL AUTO_INCREMENT,
                    created varchar(30) DEFAULT NULL,
                    appname varchar(200) DEFAULT NULL,
                    camtype varchar(20) DEFAULT NULL,
                    total_lp varchar(200) DEFAULT NULL,
                    total_ty varchar(200) DEFAULT NULL,
                    total_live varchar(200) DEFAULT NULL,
                    total_replay varchar(200) DEFAULT NULL,
                    total_views int(11) unsigned NOT NULL DEFAULT 0,
                    postID varchar(10) DEFAULT NULL,
                    UNIQUE KEY id (ID)
                 ) ' . $suffix . ' AUTO_INCREMENT=1;',
		'webinarignition_leads'        => 'CREATE TABLE ' . $prefix . 'webinarignition_leads (
                  ID int(100) unsigned NOT NULL AUTO_INCREMENT,
                  app_id varchar(20) DEFAULT NULL,
                  name varchar(200) DEFAULT NULL,
                  email varchar(200) DEFAULT NULL,
                  phone varchar(200) DEFAULT NULL,
                  skype varchar(200) DEFAULT NULL,
                  lead_status varchar(50) DEFAULT NULL,
                  event varchar(50) DEFAULT NULL,
                  replay varchar(50) DEFAULT NULL,
                  trk1 varchar(50) DEFAULT NULL,
                  trk2 varchar(50) DEFAULT NULL,
                  trk3 varchar(50) DEFAULT NULL,
                  trk4 varchar(50) DEFAULT NULL,
                  trk5 varchar(50) DEFAULT NULL,
                  trk6 varchar(50) DEFAULT NULL,
                  trk7 varchar(50) DEFAULT NULL,
                  trk8 varchar(50) DEFAULT NULL,
                  trk9 varchar(50) DEFAULT NULL,
                  utm_source varchar(255) DEFAULT NULL,
                  utm_medium varchar(255) DEFAULT NULL,
                  utm_campaign varchar(255) DEFAULT NULL,
                  utm_term varchar(255) DEFAULT NULL,
                  utm_content varchar(255) DEFAULT NULL,
                  lead_browser_and_os varchar(256) DEFAULT NULL,
                  gdpr_data varchar(256) DEFAULT NULL,
                  created varchar(200) DEFAULT NULL,
                  hash_ID varchar(40) DEFAULT NULL,
                  lead_timezone varchar(50) DEFAULT NULL,
                  ar_delivered tinyint(1) NOT NULL DEFAULT 0,' . $mail_cols . ',
                  UNIQUE KEY id (ID),
                  KEY wi_app_email (app_id, email),
                  KEY wi_hash_id (hash_ID)
                  ) ' . $suffix . ' AUTO_INCREMENT=1;',
		'webinarignition_leads_evergreen' => 'CREATE TABLE ' . $prefix . 'webinarignition_leads_evergreen (
                  ID int(100) unsigned NOT NULL AUTO_INCREMENT,
                  app_id varchar(20) DEFAULT NULL,
                  name varchar(200) DEFAULT NULL,
                  email varchar(200) DEFAULT NULL,
                  phone varchar(200) DEFAULT NULL,
                  skype varchar(200) DEFAULT NULL,
                  created varchar(200) DEFAULT NULL,
                  date_picked_and_live varchar(50) DEFAULT NULL,
                  date_picked_and_live_check varchar(50) DEFAULT NULL,
                  date_1_day_before varchar(50) DEFAULT NULL,
                  date_1_day_before_check varchar(50) DEFAULT NULL,
                  date_1_hour_before varchar(50) DEFAULT NULL,
                  date_1_hour_before_check varchar(50) DEFAULT NULL,
                  date_after_live varchar(50) DEFAULT NULL,
                  date_after_live_check varchar(50) DEFAULT NULL,
                  date_1_day_after varchar(50) DEFAULT NULL,
                  date_picked_and_live_gmt varchar(50) DEFAULT NULL,
                  date_1_day_before_gmt varchar(50) DEFAULT NULL,
                  date_1_hour_before_gmt varchar(50) DEFAULT NULL,
                  date_after_live_gmt varchar(50) DEFAULT NULL,
                  date_1_day_after_gmt varchar(50) DEFAULT NULL,
                  date_1_day_after_check varchar(50) DEFAULT NULL,
                  lead_timezone varchar(50) DEFAULT NULL,
                  lead_status varchar(50) DEFAULT NULL,
                  event varchar(50) DEFAULT NULL,
                  replay varchar(50) DEFAULT NULL,
                  trk1 varchar(50) DEFAULT NULL,
                  trk2 varchar(50) DEFAULT NULL,
                  trk3 varchar(50) DEFAULT NULL,
                  trk4 varchar(50) DEFAULT NULL,
                  trk5 varchar(50) DEFAULT NULL,
                  trk6 varchar(50) DEFAULT NULL,
                  trk7 varchar(50) DEFAULT NULL,
                  trk8 varchar(50) DEFAULT NULL,
                  trk9 varchar(50) DEFAULT NULL,
                  utm_source varchar(255) DEFAULT NULL,
                  utm_medium varchar(255) DEFAULT NULL,
                  utm_campaign varchar(255) DEFAULT NULL,
                  utm_term varchar(255) DEFAULT NULL,
                  utm_content varchar(255) DEFAULT NULL,
                  lead_browser_and_os varchar(256) DEFAULT NULL,
                  gdpr_data varchar(256) DEFAULT NULL,
                  hash_ID varchar(40) DEFAULT NULL,
                  ar_delivered tinyint(1) NOT NULL DEFAULT 0,' . $mail_cols . ',
                  UNIQUE KEY id (ID),
                  KEY wi_app_email (app_id, email),
                  KEY wi_hash_id (hash_ID)
                  ) ' . $suffix . ' AUTO_INCREMENT=1;',
		'webinarignition_questions'    => 'CREATE TABLE ' . $prefix . 'webinarignition_questions (
                  ID int(100) unsigned NOT NULL AUTO_INCREMENT,
                  app_id varchar(20) DEFAULT NULL,
                  name varchar(100) DEFAULT NULL,
                  email varchar(100) DEFAULT NULL,
                  question longtext,
                  status varchar(200) DEFAULT NULL,
                  attr1 varchar(50) DEFAULT NULL,
                  attr2 varchar(50) DEFAULT NULL,
                  attr3 varchar(50) DEFAULT NULL,
                  attr4 varchar(50) DEFAULT NULL,
                  attr5 varchar(50) DEFAULT NULL,
                  answer text,
                  answer_text mediumtext,
                  webinarTime text,
                  created varchar(200) DEFAULT NULL,
                  parent_id bigint(20) DEFAULT NULL,
                  type varchar(30) NOT NULL DEFAULT \'\',
                  UNIQUE KEY id (ID),
                  KEY wi_app_email (app_id, email),
                  KEY wi_app_status (app_id, status),
                  KEY wi_parent_id (parent_id)
                  ) ' . $suffix . ' AUTO_INCREMENT=1;',
		'webinarignition_wi'           => 'CREATE TABLE ' . $prefix . 'webinarignition_wi (
                  ID int(100) unsigned NOT NULL AUTO_INCREMENT,
                  keyused varchar(150) DEFAULT NULL,
                  switch varchar(150) DEFAULT NULL,
                  UNIQUE KEY id (ID)
                  ) ' . $suffix . ' AUTO_INCREMENT=1;',
		'webinarignition_users_online' => 'CREATE TABLE ' . $prefix . 'webinarignition_users_online (
                  ID int(100) unsigned NOT NULL AUTO_INCREMENT,
                  app_id varchar(150) DEFAULT NULL,
                  dt timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  IP varchar(150) DEFAULT NULL,
                  lead_id bigint(20) DEFAULT NULL,
                  UNIQUE KEY id (ID),
                  KEY wi_app_id (app_id),
                  KEY wi_lead_id (lead_id)
                  ) ' . $suffix . ' AUTO_INCREMENT=1;',
		'wi_logs'                      => 'CREATE TABLE ' . $prefix . 'wi_logs (
                  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                  campaign_id bigint(20) unsigned DEFAULT NULL,
                  date timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                  type tinyint(4) DEFAULT NULL,
                  message text NOT NULL,
                  PRIMARY KEY  (id),
                  KEY campaign_type_date (campaign_id, type, date)
                  ) ENGINE=InnoDB DEFAULT CHARSET=utf8;',
		'webinarignition_verification' => 'CREATE TABLE ' . $prefix . 'webinarignition_verification (
                  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                  email varchar(150) DEFAULT NULL,
                  code int(100) DEFAULT NULL,
                  verified tinyint(4) DEFAULT NULL,
                  token varchar(150) DEFAULT NULL,
                  PRIMARY KEY  (id)
                  ) ENGINE=InnoDB DEFAULT CHARSET=utf8;',
		'webinarignition_webhooks'     => 'CREATE TABLE ' . $prefix . 'webinarignition_webhooks (
                  id int(11) NOT NULL AUTO_INCREMENT,
                  name varchar(255) DEFAULT NULL,
                  `trigger` varchar(255) NOT NULL,
                  integration varchar(255) DEFAULT \'default\',
                  url text NOT NULL,
                  request_method tinyint(1) DEFAULT 0,
                  request_format tinyint(1) DEFAULT 0,
                  secret text,
                  is_active tinyint(1) DEFAULT 0,
                  conditions text,
                  modified datetime DEFAULT NULL,
                  mirror_url text,
                  mirror_expires_gmt datetime DEFAULT NULL,
                  PRIMARY KEY  (id)
                  ) ENGINE=InnoDB DEFAULT CHARSET=utf8;',
		'wi_funnel_daily'              => 'CREATE TABLE ' . $prefix . 'wi_funnel_daily (
                  webinar_id bigint(20) unsigned NOT NULL,
                  page_id bigint(20) unsigned NOT NULL DEFAULT 0,
                  step varchar(32) NOT NULL,
                  day date NOT NULL,
                  count bigint(20) unsigned NOT NULL DEFAULT 0,
                  is_admin_test tinyint(1) NOT NULL DEFAULT 0,
                  utm_key varchar(255) NOT NULL DEFAULT \'\',
                  PRIMARY KEY  (webinar_id, step, day, page_id, is_admin_test, utm_key)
                  ) ' . $suffix . ';',
		'wi_visitor_touch'            => 'CREATE TABLE ' . $prefix . 'wi_visitor_touch (
                  vhash char(64) NOT NULL,
                  webinar_id bigint(20) unsigned NOT NULL,
                  visitor_id varchar(64) DEFAULT NULL,
                  lead_id bigint(20) unsigned DEFAULT NULL,
                  last_seen datetime DEFAULT NULL,
                  UNIQUE KEY vhash_webinar (vhash, webinar_id),
                  KEY wi_ft_webinar (webinar_id)
                  ) ' . $suffix . ';',
		'wi_short_links'              => 'CREATE TABLE ' . $prefix . 'wi_short_links (
                  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                  campaign_id bigint(20) unsigned NOT NULL,
                  code varchar(32) NOT NULL,
                  word varchar(32) NOT NULL DEFAULT \'\',
                  target_url text DEFAULT NULL,
                  utm_source varchar(255) DEFAULT NULL,
                  utm_medium varchar(255) DEFAULT NULL,
                  utm_campaign varchar(255) DEFAULT NULL,
                  utm_term varchar(255) DEFAULT NULL,
                  utm_content varchar(255) DEFAULT NULL,
                  channel varchar(32) NOT NULL DEFAULT \'\',
                  clicks bigint(20) unsigned NOT NULL DEFAULT 0,
                  created_at datetime DEFAULT NULL,
                  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
                  PRIMARY KEY  (id),
                  UNIQUE KEY code (code),
                  KEY campaign_id (campaign_id)
                  ) ' . $suffix . ';',
	);
}

/**
 * #A1UTM: add utm_source/medium/campaign/term/content columns to both lead tables.
 *
 * dbDelta picks the columns up from the registry definitions on the next schema run,
 * but an explicit guarded ALTER is the same pattern the other lead-table columns use —
 * it cannot hurt (column exists → skip) and it guarantees the columns on installs where
 * a dbDelta run was interrupted or skipped.
 *
 * @return void
 */
function wi_schema_apply_lead_utm_columns() {
	if ( get_option( 'wi_lead_utm_columns_v1' ) ) {
		return;
	}
	global $wpdb;
	$utm_cols = array(
		'utm_source'  => 'varchar(255)',
		'utm_medium'  => 'varchar(255)',
		'utm_campaign' => 'varchar(255)',
		'utm_term'    => 'varchar(255)',
		'utm_content' => 'varchar(255)',
	);
	foreach ( array( 'webinarignition_leads', 'webinarignition_leads_evergreen' ) as $table_key ) {
		$table = $wpdb->prefix . $table_key;
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			continue;
		}
		foreach ( $utm_cols as $utm_col => $utm_type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$existing = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM `{$table}` LIKE %s", $utm_col ) );
			if ( empty( $existing ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN `{$utm_col}` {$utm_type} DEFAULT NULL" );
			}
		}
	}
	// Post-check: only mark done once every column is provably there — a silent ALTER failure
	// must keep the migration open, otherwise every later registration would die on an
	// "unknown column" (the inserts carry the utm_* keys unconditionally).
	$wi_utm_all_present = true;
	foreach ( array( 'webinarignition_leads', 'webinarignition_leads_evergreen' ) as $table_key ) {
		$table = $wpdb->prefix . $table_key;
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			continue;
		}
		foreach ( $utm_cols as $utm_col => $utm_type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$existing = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM `{$table}` LIKE %s", $utm_col ) );
			if ( empty( $existing ) ) {
				$wi_utm_all_present = false;
			}
		}
	}
	if ( $wi_utm_all_present ) {
		update_option( 'wi_lead_utm_columns_v1', 1, false );
	}
}

/**
 * #A1203: add is_admin_test to wi_funnel_daily + widen PRIMARY KEY (dbDelta cannot rebuild PK safely).
 *
 * @return void
 */
function wi_schema_apply_funnel_admin_test_column() {
	if ( get_option( 'wi_funnel_daily_admin_test_v1' ) ) {
		return;
	}
	global $wpdb;
	$table = $wpdb->prefix . 'wi_funnel_daily';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
		update_option( 'wi_funnel_daily_admin_test_v1', 1, false );
		return;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$col = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM `{$table}` LIKE %s", 'is_admin_test' ) );
	if ( empty( $col ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN is_admin_test tinyint(1) NOT NULL DEFAULT 0" );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$pk_cols = $wpdb->get_results( "SHOW INDEX FROM `{$table}` WHERE Key_name = 'PRIMARY'", ARRAY_A );
	$pk_names = array();
	if ( is_array( $pk_cols ) ) {
		foreach ( $pk_cols as $idx ) {
			if ( ! empty( $idx['Column_name'] ) ) {
				$pk_names[] = (string) $idx['Column_name'];
			}
		}
	}
	if ( ! in_array( 'is_admin_test', $pk_names, true ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			"ALTER TABLE `{$table}` DROP PRIMARY KEY, ADD PRIMARY KEY (webinar_id, step, day, page_id, is_admin_test)"
		);
	}
	update_option( 'wi_funnel_daily_admin_test_v1', 1, false );
}

/**
 * #A1UTMF: add the utm_key dimension to wi_funnel_daily (per-step/day UTM buckets).
 *
 * UTM-filtered funnel analytics split beacon-driven steps (unique visitors, calendar,
 * CTA/offer…) per normalized UTM string. dbDelta adds the column; the PRIMARY KEY cannot
 * be changed by dbDelta, so it is rebuilt here to include utm_key (same pattern as the
 * is_admin_test widening above). Old rows land in the '' bucket and stay unfiltered.
 *
 * @return void
 */
function wi_schema_apply_funnel_utm_key() {
	if ( get_option( 'wi_funnel_daily_utm_key_v1' ) ) {
		return;
	}
	global $wpdb;
	$table = $wpdb->prefix . 'wi_funnel_daily';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
		update_option( 'wi_funnel_daily_utm_key_v1', 1, false );
		return;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$col = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM `{$table}` LIKE %s", 'utm_key' ) );
	if ( empty( $col ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN utm_key varchar(255) NOT NULL DEFAULT ''" );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$pk_cols = $wpdb->get_results( "SHOW INDEX FROM `{$table}` WHERE Key_name = 'PRIMARY'", ARRAY_A );
	$pk_names = array();
	if ( is_array( $pk_cols ) ) {
		foreach ( $pk_cols as $idx ) {
			if ( ! empty( $idx['Column_name'] ) ) {
				$pk_names[] = (string) $idx['Column_name'];
			}
		}
	}
	if ( ! in_array( 'utm_key', $pk_names, true ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			"ALTER TABLE `{$table}` DROP PRIMARY KEY, ADD PRIMARY KEY (webinar_id, step, day, page_id, is_admin_test, utm_key)"
		);
	}
	// Post-check: only mark done once the column AND the widened PK are provably there — a silent
	// ALTER failure must keep the migration open, otherwise utm buckets would collapse into one row.
	$col_ok = ! empty( $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM `{$table}` LIKE %s", 'utm_key' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$pk2       = $wpdb->get_results( "SHOW INDEX FROM `{$table}` WHERE Key_name = 'PRIMARY'", ARRAY_A );
	$pk2_names = array();
	if ( is_array( $pk2 ) ) {
		foreach ( $pk2 as $idx2 ) {
			if ( ! empty( $idx2['Column_name'] ) ) {
				$pk2_names[] = (string) $idx2['Column_name'];
			}
		}
	}
	if ( $col_ok && in_array( 'utm_key', $pk2_names, true ) ) {
		update_option( 'wi_funnel_daily_utm_key_v1', 1, false );
	}
}

/**
 * #A1362: add ar_delivered to the evergreen leads table (the live table has had it since #A1008).
 *
 * The funnel readers query this column on whichever leads table the campaign uses, so on evergreen
 * campaigns the whole query failed — in wi_funnel_counts_batch() that is one query for all evergreen
 * campaigns at once, which lost registered/live/replay/purchased too, not just the mail step.
 *
 * @return void
 */
function wi_schema_apply_evergreen_ar_delivered_column() {
	if ( get_option( 'wi_eg_lead_ar_delivered_v1' ) ) {
		return;
	}
	global $wpdb;
	$table = $wpdb->prefix . 'webinarignition_leads_evergreen';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
		update_option( 'wi_eg_lead_ar_delivered_v1', 1, false );
		return;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$col = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM `{$table}` LIKE %s", 'ar_delivered' ) );
	if ( empty( $col ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN ar_delivered tinyint(1) NOT NULL DEFAULT 0" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$col = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM `{$table}` LIKE %s", 'ar_delivered' ) );
	}
	if ( ! empty( $col ) ) {
		update_option( 'wi_eg_lead_ar_delivered_v1', 1, false );
	}
}

/**
 * Evergreen notification slot indexes (prefix lengths) — dbDelta cannot express these; ALTER after dbDelta.
 */
function wi_schema_apply_evergreen_slot_indexes() {
	if ( get_option( 'wi_notif_slot_indexes_v1' ) ) {
		return;
	}
	global $wpdb;
	$table = $wpdb->prefix . 'webinarignition_leads_evergreen';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
		return;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$existing_index_names = $wpdb->get_col( "SHOW INDEX FROM `{$table}`", 2 );
	$add_index            = function( $index_name, $cols ) use ( $wpdb, $table, $existing_index_names ) {
		if ( ! in_array( $index_name, $existing_index_names, true ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( "ALTER TABLE `{$table}` ADD INDEX `{$index_name}` ({$cols})" );
		}
	};
	$add_index( 'wi_eg_slot1', 'app_id, date_1_day_before_check(20), date_1_day_before(16)' );
	$add_index( 'wi_eg_slot2', 'app_id, date_1_hour_before_check(20), date_1_hour_before(16)' );
	$add_index( 'wi_eg_slot3', 'app_id, date_picked_and_live_check(20), date_picked_and_live(16)' );
	$add_index( 'wi_eg_slot4', 'app_id, date_after_live_check(20), date_after_live(16)' );
	$add_index( 'wi_eg_slot5', 'app_id, date_1_day_after_check(20), date_1_day_after(16)' );
	update_option( 'wi_notif_slot_indexes_v1', 1, false );
}
