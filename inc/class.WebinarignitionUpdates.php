<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
/**
 * Class WebinarignitionUpdates
 */

class WebinarignitionUpdates {
	public static function webinarignition_check_updates() {
		$is_ajax = defined( 'DOING_AJAX' ) && DOING_AJAX;

		if ( $is_ajax ) {
			return;
		}
		if ( empty( get_option( 'webinarignition_installer_version' ) ) ) {
			return;
		}

		$webinarignition_2_2_0_update = get_option( 'webinarignition_2_2_0_update' );
		if ( empty( $webinarignition_2_2_0_update ) ) {
			self::webinarignition_check_2_2_0_update();
		}

		$webinarignition_2_3_0_update = get_option( 'webinarignition_2_3_0_update' );
		if ( empty( $webinarignition_2_3_0_update ) ) {
			self::webinarignition_check_2_3_0_update();
		}

		$webinarignition_2_2_17_update = get_option( 'webinarignition_2_2_17_update' );
		if ( empty( $webinarignition_2_2_17_update ) ) {
			self::webinarignition_check_2_2_17_update();
		}

		$webinarignition_2_4_4_update = get_option( 'webinarignition_2_4_4_update' );
		if ( empty( $webinarignition_2_4_4_update ) ) {
			self::webinarignition_check_2_4_4_update();
		}

		$webinarignition_2_5_0_update = get_option( 'webinarignition_2_5_0_update' );
		if ( empty( $webinarignition_2_5_0_update ) ) {
			self::webinarignition_check_2_5_0_update();
		}

		$webinarignition_2_6_5_update = get_option( 'webinarignition_2_6_5_update' );
		if ( empty( $webinarignition_2_6_5_update ) ) {
			self::webinarignition_check_2_6_5_update();
		}

		$webinarignition_2_6_8_update = get_option( 'webinarignition_2_6_8_update' );
		if ( empty( $webinarignition_2_6_8_update ) ) {
			self::webinarignition_check_2_6_8_update();
		}

		$webinarignition_2_9_0_update = get_option( 'webinarignition_2_9_0_update' );
		if ( empty( $webinarignition_2_9_0_update ) ) {
			self::webinarignition_check_2_9_0_update();
		}

		if ( ! defined( 'WEBINAR_IGNITION_DISABLE_WEBHOOKS' ) || WEBINAR_IGNITION_DISABLE_WEBHOOKS === false ) {
			self::webinarignition_setupWebhooks();
		}

		$webinarignition_2_12_0_update = get_option( 'webinarignition_2_12_0_update' );
		if ( empty( $webinarignition_2_12_0_update ) ) {
			self::webinarignition_check_2_12_0_update();
		}

		// 4.08.11 — add hot-path indexes for Q&A chat polling and lead lookups.
		// Without these every chat refresh does a full table scan of
		// wp_webinarignition_questions and wp_webinarignition_leads, which makes
		// webinar rooms unusable well before 600 concurrent viewers are reached.
		$webinarignition_4_08_11_update = get_option( 'webinarignition_4_08_11_update' );
		if ( empty( $webinarignition_4_08_11_update ) ) {
			self::webinarignition_check_4_08_11_update();
		}

		// 4.10.16 — backfill empty lp_optin_privacy_policy for live campaigns when WP privacy URL exists.
		$webinarignition_4_10_16_update = get_option( 'webinarignition_4_10_16_update' );
		if ( empty( $webinarignition_4_10_16_update ) ) {
			self::webinarignition_check_4_10_16_update();
		}

		// 4.10.17 — backfill empty lp_optin_privacy_policy for evergreen (auto) campaigns when WP privacy URL exists.
		$webinarignition_4_10_17_update = get_option( 'webinarignition_4_10_17_update' );
		if ( empty( $webinarignition_4_10_17_update ) ) {
			self::webinarignition_check_4_10_17_update();
		}

		// 4.20.81 — lift a bare language slug in a campaign's webinar_lang to its locale form
		// (en → en_US, de → de_DE) so switch_to_locale() actually takes effect on participant pages.
		$webinarignition_4_20_81_update = get_option( 'webinarignition_4_20_81_update' );
		if ( empty( $webinarignition_4_20_81_update ) ) {
			self::webinarignition_check_4_20_81_update();
		}
	}
	private static function webinarignition_check_2_2_0_update() {
	}

	/**
	 * Prepare DB for protected ids
	 */
	private static function webinarignition_check_2_2_17_update() {
		global $wpdb;

		$table_name = $wpdb->prefix . 'webinarignition_leads';
		if ( self::webinarignition_is_db_column_exist( $table_name, 'hash_ID' ) === false ) {
			$column_name = 'hash_ID';

			// Check if the column already exists
			$column_exists = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*)
					 FROM INFORMATION_SCHEMA.COLUMNS
					 WHERE TABLE_NAME = %s AND COLUMN_NAME = %s",
					$table_name,
					$column_name
				)
			);
			
			if (!$column_exists) {
				// Add the column only if it doesn't exist
				$wpdb->query("ALTER TABLE {$table_name} ADD COLUMN `{$column_name}` VARCHAR(40) DEFAULT NULL");
			}
		}
		
		// B2 (2026-11-24): only fill an empty hash. A row that already has one keeps it, so this
		// migration can never turn a random participant token back into a recomputable hash.
		$leads = $wpdb->get_results( "SELECT ID, app_id, email FROM {$table_name} WHERE hash_ID IS NULL OR hash_ID = ''", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! empty( $leads ) ) {
			foreach ( $leads as $lead ) {
				$lead_hashed_id = sha1( $lead['app_id'] . $lead['email'] );
				$wpdb->query( $wpdb->prepare(
					"UPDATE $table_name SET hash_ID = %s WHERE ID = %d",
					$lead_hashed_id,
					$lead['ID']
				) );
			}
		}

		$table_name = $wpdb->prefix . 'webinarignition_leads_evergreen';
		if ( self::webinarignition_is_db_column_exist( $table_name, 'hash_ID' ) === false ) {
			$column_name = 'hash_ID';

			// Check if the column already exists
			$column_exists = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*)
					 FROM INFORMATION_SCHEMA.COLUMNS
					 WHERE TABLE_NAME = %s AND COLUMN_NAME = %s",
					$table_name,
					$column_name
				)
			);
			
			if (!$column_exists) {
				// Add the column only if it doesn't exist
				$wpdb->query("ALTER TABLE {$table_name} ADD COLUMN `{$column_name}` VARCHAR(40) DEFAULT NULL");
			}
		}

		
		// B2 (2026-11-24): only fill an empty hash. A row that already has one keeps it, so this
		// migration can never turn a random participant token back into a recomputable hash.
		$leads = $wpdb->get_results( "SELECT ID, app_id, email FROM {$table_name} WHERE hash_ID IS NULL OR hash_ID = ''", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( ! empty( $leads ) ) {
			foreach ( $leads as $lead ) {
				$lead_hashed_id = sha1( $lead['app_id'] . $lead['email'] );
				$wpdb->update( $table_name, array( 'hash_ID' => $lead_hashed_id ), array( 'ID' => $lead['ID'] ) );
			}
		}

		
		$webinars = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->options} WHERE option_name LIKE %s", 'webinarignition_campaign_%' ), ARRAY_A );
		$map = array();
		$map_rev = array();

		if ( ! empty( $webinars ) ) {
			foreach ( $webinars as $webinar ) {
				$webinar_campaign = $webinar['option_name'];
				$webinar_campaign_array = explode( '_', $webinar_campaign );
				$webinar_id_by_campaign = $webinar_campaign_array[2];
				$webinar_settings_string = $webinar['option_id'] . $webinar['option_value'];
				$webinar_hashed_id = sha1( $webinar_settings_string );
				$map[ $webinar_hashed_id ] = $webinar_id_by_campaign;
				$map_rev[ $webinar_id_by_campaign ] = $webinar_hashed_id;
			}

			update_option( 'webinarignition_map_campaign_hash_to_id', $map );
			update_option( 'webinarignition_map_campaign_id_to_hash', $map_rev );
		}

		update_option( 'webinarignition_2_2_17_update', 1 );
	}

	/**
	 * Update all webinars without IDs
	 */
	private static function webinarignition_check_2_3_0_update() {
		global $wpdb;

		
		$webinars = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->options} WHERE option_name LIKE %s", 'webinarignition_campaign_%' ), ARRAY_A );

		if ( ! empty( $webinars ) ) {
			foreach ( $webinars as $webinar ) {
				if ( ! empty( $webinar['option_value'] ) ) {
					$webinar_settings = maybe_unserialize( $webinar['option_value'] );
					$webinar_campaign = $webinar['option_name'];
					$webinar_id = ! empty( $webinar_settings->id ) ? $webinar_settings->id : '';
					$webinar_campaign_array = explode( '_', $webinar_campaign );
					$webinar_id_by_campaign = $webinar_campaign_array[2];

					if ( empty( $webinar_id ) || $webinar_id_by_campaign !== $webinar_id ) {
						$webinar_settings->id = (string) $webinar_id_by_campaign;

						update_option( 'webinarignition_campaign_' . $webinar_id_by_campaign, $webinar_settings );
					}
				}
			}
		}

		update_option( 'webinarignition_2_3_0_update', 1 );
	}

	/**
	 * Create leads metatables
	 */
	private static function webinarignition_check_2_4_4_update() {
		if ( ! class_exists( 'WebinarignitionLeadsManager' ) ) {
			include_once WEBINARIGNITION_PATH . 'inc/class.WebinarignitionLeadsManager.php';
		}

		WebinarignitionLeadsManager::webinarignition_create_meta_tables();

		update_option( 'webinarignition_2_4_4_update', 1 );
	}

	private static function webinarignition_check_2_5_0_update() {
		if ( defined( 'WI_SCHEMA_VERSION' ) && (int) get_option( 'webinarignition_schema_version', 0 ) >= WI_SCHEMA_VERSION ) {
			update_option( 'webinarignition_2_5_0_update', 1 );
			return;
		}
		global $wpdb;
		$table_name          = $wpdb->prefix . 'webinarignition_questions';
		if ( self::webinarignition_is_db_column_exist( $table_name, 'parent_id' ) === false ) {
			$column_name = 'parent_id';

			// Check if the column already exists
			$column_exists = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*)
					 FROM INFORMATION_SCHEMA.COLUMNS
					 WHERE TABLE_NAME = %s AND COLUMN_NAME = %s",
					$table_name,
					$column_name
				)
			);
			
			if (!$column_exists) {
				// Add the column only if it doesn't exist
				$wpdb->query("ALTER TABLE {$table_name} ADD COLUMN `{$column_name}` BIGINT DEFAULT NULL");
			}
		}

		if ( self::webinarignition_is_db_column_exist( $table_name, 'type' ) === false ) {
			$column_name = 'type';

			// Check if the column already exists
			$column_exists = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*)
					 FROM INFORMATION_SCHEMA.COLUMNS
					 WHERE TABLE_NAME = %s AND COLUMN_NAME = %s",
					$table_name,
					$column_name
				)
			);
			
			if (!$column_exists) {
				// Add the column only if it doesn't exist
				$wpdb->query("ALTER TABLE {$table_name} ADD COLUMN `{$column_name}` VARCHAR(30) NOT NULL DEFAULT ''");
			}
		}

		update_option( 'webinarignition_2_5_0_update', 1 );
	}

	private static function webinarignition_check_2_6_5_update() {
		if ( defined( 'WI_SCHEMA_VERSION' ) && (int) get_option( 'webinarignition_schema_version', 0 ) >= WI_SCHEMA_VERSION ) {
			update_option( 'webinarignition_2_6_5_update', 1 );
			return;
		}
		global $wpdb;
		$table_name          = $wpdb->prefix . 'webinarignition_users_online';

		if ( self::webinarignition_is_db_column_exist( $table_name, 'lead_id' ) === false ) {
			$column_name = 'lead_id';

			// Check if the column already exists
			$column_exists = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COLUMN_NAME
					 FROM INFORMATION_SCHEMA.COLUMNS
					 WHERE TABLE_NAME = %s
					 AND COLUMN_NAME = %s",
					$table_name,
					$column_name
				)
			);
			
			if (!$column_exists) {
				// Add the column if it doesn't exist
				$wpdb->query("
					ALTER TABLE `{$table_name}` 
					ADD COLUMN `{$column_name}` BIGINT NOT NULL;
				");
			}
		}

		update_option( 'webinarignition_2_6_5_update', 1 );
	}

	private static function webinarignition_check_2_6_8_update() {
		if ( defined( 'WI_SCHEMA_VERSION' ) && (int) get_option( 'webinarignition_schema_version', 0 ) >= WI_SCHEMA_VERSION ) {
			update_option( 'webinarignition_2_6_8_update', 1 );
			return;
		}
		global $wpdb;
		$table_name          = $wpdb->prefix . 'webinarignition_questions';

		if ( self::webinarignition_is_db_column_exist( $table_name, 'answer_text' ) === false ) {
			$column_name = 'answer_text';

			// Check if the column already exists
			$column_exists = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COLUMN_NAME 
					 FROM INFORMATION_SCHEMA.COLUMNS 
					 WHERE TABLE_NAME = %s 
					 AND COLUMN_NAME = %s 
					 AND TABLE_SCHEMA = DATABASE()", 
					$table_name, 
					$column_name
				)
			);
			
			// Add the column only if it doesn't exist
			if (is_null($column_exists)) {
				$wpdb->query("ALTER TABLE {$table_name} ADD COLUMN {$column_name} MEDIUMTEXT NULL AFTER answer");
			}
		}

		update_option( 'webinarignition_2_6_8_update', 1 );
	}

	private static function webinarignition_is_db_column_exist( $table_name, $column_name ) {
		global $wpdb;
		$row = $wpdb->get_results( $wpdb->prepare( "SHOW COLUMNS FROM `{$table_name}` LIKE %s", $column_name ) );

		return ( ! empty( $row ) );
	}

	/**
	 * Set site language where webinar language is missing
	 */
	private static function webinarignition_check_2_9_0_update() {
		global $wpdb;

		
		$webinars = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->options} WHERE option_name LIKE %s", 'webinarignition_campaign_%' ), ARRAY_A );

		if ( ! empty( $webinars ) ) {
			foreach ( $webinars as $webinar ) {
				if ( ! empty( $webinar['option_value'] ) ) {
					$webinar_settings = maybe_unserialize( $webinar['option_value'] );
					$webinar_campaign = $webinar['option_name'];
					$webinar_id = ! empty( $webinar_settings->id ) ? absint( $webinar_settings->id ) : 0;
					$webinar_campaign_array = explode( '_', $webinar_campaign );
					$webinar_campaign_id = absint( $webinar_campaign_array[2] );

					if ( ! empty( $webinar_id ) || $webinar_campaign_id === $webinar_id ) {
						if ( ! isset( $webinar_settings->webinar_lang ) || empty( $webinar_settings->webinar_lang ) ) {
							$webinar_settings->webinar_lang = get_locale();
							add_option( "webinarignition_lang_auto_set_{$webinar_id}", true );
						}

						update_option( 'webinarignition_campaign_' . $webinar_campaign_id, $webinar_settings );
					}
				}
			}
		}

		/**
		 * Re-run following updates to be sure all new columns are there, which might be missing due to invalid queries in previous versions
		 */
		self::webinarignition_check_2_2_17_update();
		self::webinarignition_check_2_5_0_update();
		self::webinarignition_check_2_6_5_update();
		self::webinarignition_check_2_6_8_update();

		update_option( 'webinarignition_2_9_0_update', 1 );
	}

	public static function webinarignition_setupWebhooks() {
		if ( function_exists( 'wi_schema_apply_all' ) ) {
			wi_schema_apply_all();
		}
	}

	private static function webinarignition_check_2_12_0_update() {

		if ( defined( 'WI_SCHEMA_VERSION' ) && (int) get_option( 'webinarignition_schema_version', 0 ) >= WI_SCHEMA_VERSION ) {
			update_option( 'webinarignition_2_12_0_update', 1 );
			return;
		}
		global $wpdb;
		$table_name = $wpdb->prefix . 'webinarignition_leads';

		if ( self::webinarignition_is_db_column_exist( $table_name, 'lead_status' ) === false ) {
			$column_name = 'lead_status';
			$after_column = 'skype';
			
			// Check if the table and columns exist
			$table_columns = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT COLUMN_NAME
					 FROM INFORMATION_SCHEMA.COLUMNS
					 WHERE TABLE_NAME = %s",
					$table_name
				)
			);
			
			$column_exists = false;
			$after_column_exists = false;
			
			if ($table_columns) {
				foreach ($table_columns as $column) {
					if (property_exists($column, 'COLUMN_NAME') && $column->COLUMN_NAME === $column_name) {
						$column_exists = true;
					}
					if (property_exists($column, 'COLUMN_NAME') && $column->COLUMN_NAME === $after_column) {
						$after_column_exists = true;
					}
				}
			}
			
			if (!$column_exists && $after_column_exists) {
				// Add the column only if it doesn't exist and the 'after' column exists
				$wpdb->query("
					ALTER TABLE `{$table_name}` 
					ADD COLUMN `{$column_name}` VARCHAR(50) NULL 
					AFTER `{$after_column}`;
				");
			}
		}

		update_option( 'webinarignition_2_12_0_update', 1 );
	}

	/**
	 * 4.08.11 — add composite indexes to hot tables.
	 *
	 * The webinar room fires `webinarignition_refresh_chat_messages` every
	 * 2 seconds per viewer. Each request runs `WHERE app_id=%d AND email=%s`
	 * on `wp_webinarignition_questions` — with no index that is a full table
	 * scan. At 600 concurrent viewers that is 300 RPS × full scans and the
	 * MySQL connection pool melts long before we get there. Same story for
	 * `wp_webinarignition_leads` which is hit on every page load.
	 */
	private static function webinarignition_check_4_08_11_update() {
		if ( defined( 'WI_SCHEMA_VERSION' ) && (int) get_option( 'webinarignition_schema_version', 0 ) >= WI_SCHEMA_VERSION ) {
			update_option( 'webinarignition_4_08_11_update', 1 );
			return;
		}
		global $wpdb;

		$tables_indexes = array(
			$wpdb->prefix . 'webinarignition_questions'     => array(
				'wi_app_email'  => '(`app_id`, `email`)',
				'wi_app_status' => '(`app_id`, `status`)',
				'wi_parent_id'  => '(`parent_id`)',
			),
			$wpdb->prefix . 'webinarignition_questions_new' => array(
				'wi_app_email'  => '(`app_id`, `email`)',
				'wi_app_status' => '(`app_id`, `status`)',
			),
			$wpdb->prefix . 'webinarignition_leads'         => array(
				'wi_app_email'  => '(`app_id`, `email`)',
				'wi_hash_id'    => '(`hash_ID`)',
			),
			$wpdb->prefix . 'webinarignition_leads_evergreen' => array(
				'wi_app_email'  => '(`app_id`, `email`)',
				'wi_hash_id'    => '(`hash_ID`)',
			),
			$wpdb->prefix . 'webinarignition_users_online'  => array(
				'wi_app_id'  => '(`app_id`)',
				'wi_lead_id' => '(`lead_id`)',
			),
		);

		foreach ( $tables_indexes as $table => $indexes ) {
			$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
			if ( $exists !== $table ) {
				continue;
			}

			$existing = $wpdb->get_results( "SHOW INDEX FROM `{$table}`", ARRAY_A );// phpcs:ignore WordPress.DB
			$have = array();
			if ( ! empty( $existing ) ) {
				foreach ( $existing as $row ) {
					if ( ! empty( $row['Key_name'] ) ) {
						$have[ $row['Key_name'] ] = true;
					}
				}
			}

			foreach ( $indexes as $idx_name => $cols ) {
				if ( isset( $have[ $idx_name ] ) ) {
					continue;
				}
				$wpdb->query( "ALTER TABLE `{$table}` ADD INDEX `{$idx_name}` {$cols}" );// phpcs:ignore WordPress.DB
			}
		}

		update_option( 'webinarignition_4_08_11_update', 1 );
	}

	/**
	 * One-time: set lp_optin_privacy_policy for live (non-evergreen) webinars when the field is empty.
	 * Uses WP privacy URL when set; otherwise a filterable placeholder URL (see wi_get_default_lp_optin_privacy_policy_html).
	 */
	private static function webinarignition_check_4_10_16_update() {
		global $wpdb;

		if ( ! function_exists( 'webinarignition_is_auto' ) || ! function_exists( 'wi_get_default_lp_optin_privacy_policy_html' ) ) {
			update_option( 'webinarignition_4_10_16_update', 1 );
			return;
		}

		$html = wi_get_default_lp_optin_privacy_policy_html();
		$table = $wpdb->prefix . 'webinarignition';
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		if ( $exists !== $table ) {
			update_option( 'webinarignition_4_10_16_update', 1 );
			return;
		}

		$ids = $wpdb->get_col( "SELECT ID FROM `{$table}`" );// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! empty( $ids ) && is_array( $ids ) && '' !== $html ) {
			foreach ( $ids as $campaign_id ) {
				$campaign_id = absint( $campaign_id );
				if ( $campaign_id < 1 ) {
					continue;
				}
				$w = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
				if ( ! is_object( $w ) ) {
					continue;
				}
				if ( webinarignition_is_auto( $w ) ) {
					continue;
				}
				$existing = isset( $w->lp_optin_privacy_policy ) ? trim( (string) $w->lp_optin_privacy_policy ) : '';
				if ( '' !== $existing ) {
					continue;
				}
				$w->lp_optin_privacy_policy = $html;
				update_option( 'webinarignition_campaign_' . $campaign_id, $w );
			}
		}

		update_option( 'webinarignition_4_10_16_update', 1 );
	}

	/**
	 * One-time: set lp_optin_privacy_policy for evergreen (auto) webinars when the field is empty.
	 * Uses WP privacy URL when set; otherwise a filterable placeholder URL (see wi_get_default_lp_optin_privacy_policy_html).
	 */
	private static function webinarignition_check_4_10_17_update() {
		global $wpdb;

		if ( ! function_exists( 'webinarignition_is_auto' ) || ! function_exists( 'wi_get_default_lp_optin_privacy_policy_html' ) ) {
			update_option( 'webinarignition_4_10_17_update', 1 );
			return;
		}

		$html = wi_get_default_lp_optin_privacy_policy_html();
		$table = $wpdb->prefix . 'webinarignition';
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		if ( $exists !== $table ) {
			update_option( 'webinarignition_4_10_17_update', 1 );
			return;
		}

		$ids = $wpdb->get_col( "SELECT ID FROM `{$table}`" );// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! empty( $ids ) && is_array( $ids ) && '' !== $html ) {
			foreach ( $ids as $campaign_id ) {
				$campaign_id = absint( $campaign_id );
				if ( $campaign_id < 1 ) {
					continue;
				}
				$w = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
				if ( ! is_object( $w ) ) {
					continue;
				}
				if ( ! webinarignition_is_auto( $w ) ) {
					continue;
				}
				$existing = isset( $w->lp_optin_privacy_policy ) ? trim( (string) $w->lp_optin_privacy_policy ) : '';
				if ( '' !== $existing ) {
					continue;
				}
				$w->lp_optin_privacy_policy = $html;
				update_option( 'webinarignition_campaign_' . $campaign_id, $w );
			}
		}

		update_option( 'webinarignition_4_10_17_update', 1 );
	}

	/**
	 * One-time, idempotent: lift a bare language slug in a campaign's webinar_lang to its locale
	 * form (en → en_US, de → de_DE …).
	 *
	 * Root cause (measured live 2026-10-03): a campaign stored webinar_lang='en'. WordPress has no
	 * locale 'en', so switch_to_locale('en') returned false and the participant page silently
	 * mixed English template strings with German campaign text. New writes already go through
	 * WebinarignitionManager::webinarignition_normalize_language_slug(); this migration repairs
	 * campaigns created before that. Only the language field is touched, and only a bare slug — a
	 * locale that already carries a region (de_DE, es_MX …) and a value the plugin ships as a bare
	 * slug on purpose (ja, el, hr, uk, ur …) stay exactly as they are. Title, buttons and every
	 * other content field are never read and never written.
	 */
	private static function webinarignition_check_4_20_81_update() {
		global $wpdb;

		if ( ! class_exists( 'WebinarignitionManager' )
			|| ! is_callable( array( 'WebinarignitionManager', 'webinarignition_normalize_language_slug' ) ) ) {
			update_option( 'webinarignition_4_20_81_update', 1 );
			return;
		}

		$table  = $wpdb->prefix . 'webinarignition';
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		if ( $exists !== $table ) {
			update_option( 'webinarignition_4_20_81_update', 1 );
			return;
		}

		$ids = $wpdb->get_col( "SELECT ID FROM `{$table}`" );// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! empty( $ids ) && is_array( $ids ) ) {
			foreach ( $ids as $campaign_id ) {
				$campaign_id = absint( $campaign_id );
				if ( $campaign_id < 1 ) {
					continue;
				}
				$w = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
				if ( ! is_object( $w ) ) {
					continue;
				}
				$stored = isset( $w->webinar_lang ) ? trim( (string) $w->webinar_lang ) : '';
				if ( '' === $stored ) {
					continue;
				}
				// Nur blosse Slugs anfassen: eine vorhandene Locale (mit '_') bleibt unverändert.
				if ( false !== strpos( $stored, '_' ) ) {
					continue;
				}
				$normalized = WebinarignitionManager::webinarignition_normalize_language_slug( $stored );
				if ( '' === $normalized || $normalized === $stored ) {
					continue; // z. B. 'ja' — WI liefert diesen Slug absichtlich so aus.
				}
				$w->webinar_lang = $normalized;
				update_option( 'webinarignition_campaign_' . $campaign_id, $w );
			}
		}

		update_option( 'webinarignition_4_20_81_update', 1 );
	}
}
