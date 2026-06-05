<?php
/**
 * Lead identity DB layer (Schicht B): backfill empty name/email + legacy hash aliases.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WI_LEAD_DISPLAY_BACKFILL_FLAG' ) ) {
	define( 'WI_LEAD_DISPLAY_BACKFILL_FLAG', 'webinarignition_lead_display_backfill_v1' );
}

if ( ! defined( 'WI_LEAD_HASH_ALIAS_BACKFILL_FLAG' ) ) {
	define( 'WI_LEAD_HASH_ALIAS_BACKFILL_FLAG', 'wi_lead_hash_alias_backfill_v1' );
}

if ( ! defined( 'WI_LEAD_IDENTITY_BATCH_SIZE' ) ) {
	define( 'WI_LEAD_IDENTITY_BATCH_SIZE', 300 );
}

if ( ! function_exists( 'wi_lead_identity_hash_alias_table_name' ) ) {
	/**
	 * @return string
	 */
	function wi_lead_identity_hash_alias_table_name() {
		global $wpdb;
		return $wpdb->prefix . 'wi_lead_hash_alias';
	}
}

if ( ! function_exists( 'wi_lead_identity_create_hash_alias_table' ) ) {
	/**
	 * Create alias table (dbDelta-safe).
	 *
	 * @return void
	 */
	function wi_lead_identity_create_hash_alias_table() {
		global $wpdb;
		$table_name = wi_lead_identity_hash_alias_table_name();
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
}

if ( ! function_exists( 'wi_lead_hash_alias_lookup_lead_row' ) ) {
	/**
	 * Resolve lead row by legacy hash alias.
	 *
	 * @param string $hash_alias   40-char hash from URL.
	 * @param int    $webinar_id   Campaign id.
	 * @param bool   $is_evergreen Evergreen leads table.
	 * @return object|null
	 */
	function wi_lead_hash_alias_lookup_lead_row( $hash_alias, $webinar_id, $is_evergreen = false ) {
		global $wpdb;
		$hash_alias = strtolower( trim( (string) $hash_alias ) );
		$webinar_id = absint( $webinar_id );
		if ( 40 !== strlen( $hash_alias ) || $webinar_id < 1 ) {
			return null;
		}
		$alias_table = wi_lead_identity_hash_alias_table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $alias_table ) ) !== $alias_table ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$alias_row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT lead_id FROM `{$alias_table}` WHERE app_id = %d AND hash_alias = %s LIMIT 1",
				$webinar_id,
				$hash_alias
			),
			OBJECT
		);
		if ( ! is_object( $alias_row ) || empty( $alias_row->lead_id ) ) {
			return null;
		}
		$lead_table = $wpdb->prefix . ( $is_evergreen ? 'webinarignition_leads_evergreen' : 'webinarignition_leads' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM `{$lead_table}` WHERE ID = %d AND app_id = %d LIMIT 1",
				absint( $alias_row->lead_id ),
				$webinar_id
			),
			OBJECT
		);
	}
}

if ( ! function_exists( 'wi_lead_identity_leads_table_name' ) ) {
	/**
	 * @param bool $evergreen Evergreen table.
	 * @return string
	 */
	function wi_lead_identity_leads_table_name( $evergreen = false ) {
		global $wpdb;
		return $wpdb->prefix . ( $evergreen ? 'webinarignition_leads_evergreen' : 'webinarignition_leads' );
	}
}

if ( ! function_exists( 'wi_lead_identity_backfill_display_batch' ) ) {
	/**
	 * B1: backfill empty email/name from wiRegForm meta.
	 *
	 * @param bool $evergreen Target evergreen table.
	 * @return int Rows updated this batch (0 if idle).
	 */
	function wi_lead_identity_backfill_display_batch( $evergreen = false ) {
		global $wpdb;
		if ( ! class_exists( 'WebinarignitionManager' ) || ! class_exists( 'WebinarignitionLeadsManager' ) ) {
			return 0;
		}
		$offset_key = $evergreen ? 'wi_lead_display_backfill_evergreen_offset' : 'wi_lead_display_backfill_live_offset';
		$offset     = absint( get_option( $offset_key, 0 ) );
		$table      = wi_lead_identity_leads_table_name( $evergreen );
		$limit      = (int) WI_LEAD_IDENTITY_BATCH_SIZE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, app_id, name, email FROM `{$table}` WHERE (email = '' OR email IS NULL OR name = '' OR name IS NULL) ORDER BY ID ASC LIMIT %d OFFSET %d",
				$limit,
				$offset
			),
			OBJECT
		);
		if ( empty( $rows ) ) {
			return 0;
		}
		$updated = 0;
		foreach ( $rows as $row ) {
			$webinar_id   = absint( $row->app_id );
			$webinar_data = $webinar_id > 0 ? WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id ) : null;
			if ( ! is_object( $webinar_data ) ) {
				continue;
			}
			$patch = array();
			$email = ! empty( $row->email ) ? sanitize_email( (string) $row->email ) : '';
			if ( '' === $email && function_exists( 'wi_lead_resolve_email' ) ) {
				$email = wi_lead_resolve_email( $row, $webinar_data );
				if ( '' !== $email ) {
					$patch['email'] = $email;
				}
			}
			$name = ! empty( $row->name ) ? trim( (string) $row->name ) : '';
			if ( '' === $name && function_exists( 'wi_lead_regform_display_name' ) ) {
				$name = wi_lead_regform_display_name( $row, $webinar_data );
				if ( '' !== $name ) {
					$patch['name'] = $name;
				}
			}
			if ( ! empty( $patch ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update( $table, $patch, array( 'ID' => absint( $row->ID ) ), array( '%s', '%s' ), array( '%d' ) );
				$updated++;
			}
		}
		update_option( $offset_key, $offset + $limit, false );
		return $updated;
	}
}

if ( ! function_exists( 'wi_lead_identity_backfill_hash_alias_batch' ) ) {
	/**
	 * B2: insert legacy SHA1(app_id, email) aliases (INSERT IGNORE).
	 *
	 * @param bool $evergreen Target evergreen table.
	 * @return int Rows inserted this batch.
	 */
	function wi_lead_identity_backfill_hash_alias_batch( $evergreen = false ) {
		global $wpdb;
		$alias_table = wi_lead_identity_hash_alias_table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $alias_table ) ) !== $alias_table ) {
			return 0;
		}
		$lead_table = wi_lead_identity_leads_table_name( $evergreen );
		$limit      = (int) WI_LEAD_IDENTITY_BATCH_SIZE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO `{$alias_table}` (app_id, lead_id, hash_alias, alias_type)
				SELECT l.app_id, l.ID, LOWER(SHA1(CONCAT(l.app_id, l.email))), %s
				FROM `{$lead_table}` l
				WHERE l.email IS NOT NULL AND l.email != ''
				AND l.hash_ID IS NOT NULL AND l.hash_ID != ''
				AND LOWER(SHA1(CONCAT(l.app_id, l.email))) != LOWER(l.hash_ID)
				AND NOT EXISTS (
					SELECT 1 FROM `{$alias_table}` a
					WHERE a.app_id = l.app_id AND a.lead_id = l.ID
					AND a.hash_alias = LOWER(SHA1(CONCAT(l.app_id, l.email)))
				)
				ORDER BY l.ID ASC
				LIMIT %d",
				'legacy_sha1_app_email',
				$limit
			)
		);
		if ( false === $inserted ) {
			return 0;
		}
		return (int) $inserted;
	}
}

if ( ! function_exists( 'wi_lead_identity_backfill_display_is_done' ) ) {
	/**
	 * @param bool $evergreen Table.
	 * @return bool
	 */
	function wi_lead_identity_backfill_display_is_done( $evergreen = false ) {
		global $wpdb;
		$table = wi_lead_identity_leads_table_name( $evergreen );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$remaining = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM `{$table}` WHERE email = '' OR email IS NULL OR name = '' OR name IS NULL"
		);
		return $remaining < 1;
	}
}

if ( ! function_exists( 'wi_lead_identity_backfill_hash_alias_is_done' ) ) {
	/**
	 * @param bool $evergreen Table.
	 * @return bool
	 */
	function wi_lead_identity_backfill_hash_alias_is_done( $evergreen = false ) {
		global $wpdb;
		$alias_table = wi_lead_identity_hash_alias_table_name();
		$lead_table  = wi_lead_identity_leads_table_name( $evergreen );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$remaining = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM `{$lead_table}` l
			WHERE l.email IS NOT NULL AND l.email != ''
			AND l.hash_ID IS NOT NULL AND l.hash_ID != ''
			AND LOWER(SHA1(CONCAT(l.app_id, l.email))) != LOWER(l.hash_ID)
			AND NOT EXISTS (
				SELECT 1 FROM `{$alias_table}` a
				WHERE a.app_id = l.app_id AND a.lead_id = l.ID
				AND a.hash_alias = LOWER(SHA1(CONCAT(l.app_id, l.email)))
			)"
		);
		return $remaining < 1;
	}
}

if ( ! function_exists( 'wi_lead_identity_migration_run_tick' ) ) {
	/**
	 * One admin request: one batch per phase.
	 *
	 * @param bool $force Skip completion flags.
	 * @return array{phase:string,done:bool}
	 */
	function wi_lead_identity_migration_run_tick( $force = false ) {
		if ( ! $force && get_option( WI_LEAD_DISPLAY_BACKFILL_FLAG ) && get_option( WI_LEAD_HASH_ALIAS_BACKFILL_FLAG ) ) {
			return array(
				'phase' => 'complete',
				'done'  => true,
			);
		}
		if ( ! get_option( WI_LEAD_DISPLAY_BACKFILL_FLAG ) || $force ) {
			if ( ! wi_lead_identity_backfill_display_is_done( false ) ) {
				wi_lead_identity_backfill_display_batch( false );
				return array(
					'phase' => 'display_live',
					'done'  => false,
				);
			}
			if ( ! wi_lead_identity_backfill_display_is_done( true ) ) {
				wi_lead_identity_backfill_display_batch( true );
				return array(
					'phase' => 'display_evergreen',
					'done'  => false,
				);
			}
			update_option( WI_LEAD_DISPLAY_BACKFILL_FLAG, time(), false );
		}
		if ( ! get_option( WI_LEAD_HASH_ALIAS_BACKFILL_FLAG ) || $force ) {
			if ( ! wi_lead_identity_backfill_hash_alias_is_done( false ) ) {
				wi_lead_identity_backfill_hash_alias_batch( false );
				return array(
					'phase' => 'alias_live',
					'done'  => false,
				);
			}
			if ( ! wi_lead_identity_backfill_hash_alias_is_done( true ) ) {
				wi_lead_identity_backfill_hash_alias_batch( true );
				return array(
					'phase' => 'alias_evergreen',
					'done'  => false,
				);
			}
			update_option( WI_LEAD_HASH_ALIAS_BACKFILL_FLAG, time(), false );
		}
		return array(
			'phase' => 'complete',
			'done'  => true,
		);
	}
}

if ( ! function_exists( 'wi_lead_identity_migration_admin_tick' ) ) {
	/**
	 * Batched migration on wp-admin (manage_options).
	 *
	 * @return void
	 */
	function wi_lead_identity_migration_admin_tick() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
			return;
		}
		if ( get_option( WI_LEAD_DISPLAY_BACKFILL_FLAG ) && get_option( WI_LEAD_HASH_ALIAS_BACKFILL_FLAG ) ) {
			return;
		}
		wi_lead_identity_migration_run_tick();
	}
	add_action( 'admin_init', 'wi_lead_identity_migration_admin_tick', 22 );
}

if ( ! function_exists( 'wi_lead_identity_find_lead_by_email_for_campaign' ) ) {
	/**
	 * Find lead row by column email or wiRegForm optEmail (live + evergreen).
	 *
	 * @param int    $app_id Campaign id.
	 * @param string $email  Registrant email.
	 * @return array{row:object|null,evergreen:bool}
	 */
	function wi_lead_identity_find_lead_by_email_for_campaign( $app_id, $email ) {
		global $wpdb;
		$app_id = absint( $app_id );
		$email  = sanitize_email( (string) $email );
		if ( $app_id < 1 || '' === $email ) {
			return array(
				'row'       => null,
				'evergreen' => false,
			);
		}
		foreach ( array( false, true ) as $evergreen ) {
			$table = wi_lead_identity_leads_table_name( $evergreen );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM `{$table}` WHERE app_id = %d AND LOWER(email) = LOWER(%s) LIMIT 1",
					$app_id,
					$email
				),
				OBJECT
			);
			if ( is_object( $row ) && ! empty( $row->ID ) ) {
				return array(
					'row'       => $row,
					'evergreen' => $evergreen,
				);
			}
			$meta_table = $wpdb->prefix . ( $evergreen ? 'webinarignition_lead_evergreenmeta' : 'webinarignition_leadmeta' );
			$like       = '%' . $wpdb->esc_like( $email ) . '%';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$meta_row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT lead_id FROM `{$meta_table}` WHERE meta_key LIKE %s AND meta_value LIKE %s LIMIT 1",
					'wiRegForm%',
					$like
				),
				OBJECT
			);
			if ( is_object( $meta_row ) && ! empty( $meta_row->lead_id ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$row = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT * FROM `{$table}` WHERE ID = %d AND app_id = %d LIMIT 1",
						absint( $meta_row->lead_id ),
						$app_id
					),
					OBJECT
				);
				if ( is_object( $row ) ) {
					return array(
						'row'       => $row,
						'evergreen' => $evergreen,
					);
				}
			}
		}
		return array(
			'row'       => null,
			'evergreen' => false,
		);
	}
}

if ( ! function_exists( 'wi_lead_identity_find_lead_by_hash_for_campaign' ) ) {
	/**
	 * @param int    $app_id Campaign id.
	 * @param string $hash   hash_ID.
	 * @return array{row:object|null,evergreen:bool}
	 */
	function wi_lead_identity_find_lead_by_hash_for_campaign( $app_id, $hash ) {
		global $wpdb;
		$app_id = absint( $app_id );
		$hash   = strtolower( trim( (string) $hash ) );
		if ( $app_id < 1 || 40 !== strlen( $hash ) ) {
			return array(
				'row'       => null,
				'evergreen' => false,
			);
		}
		foreach ( array( false, true ) as $evergreen ) {
			$table = wi_lead_identity_leads_table_name( $evergreen );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM `{$table}` WHERE app_id = %d AND hash_ID = %s LIMIT 1",
					$app_id,
					$hash
				),
				OBJECT
			);
			if ( is_object( $row ) && ! empty( $row->ID ) ) {
				return array(
					'row'       => $row,
					'evergreen' => $evergreen,
				);
			}
		}
		return array(
			'row'       => null,
			'evergreen' => false,
		);
	}
}

if ( ! function_exists( 'wi_lead_identity_repair_hsc_leticia_hash_v2' ) ) {
	/**
	 * One-time: HSC — Leticia mail lid must resolve to her lead (app_id 5).
	 *
	 * @return void
	 */
	function wi_lead_identity_repair_hsc_leticia_hash_v2() {
		if ( get_option( 'wi_lead_identity_repair_hsc_leticia_hash_v2' ) ) {
			return;
		}
		$app_id      = 5;
		$target_hash = '219b02e4c08febfd1e721ad6fabe2f0992f37c56';
		$email       = 'leticiaferreira@sapo.pt';
		$found       = wi_lead_identity_find_lead_by_email_for_campaign( $app_id, $email );
		$leticia     = $found['row'];
		if ( ! is_object( $leticia ) || empty( $leticia->ID ) ) {
			return;
		}
		$occ_found = wi_lead_identity_find_lead_by_hash_for_campaign( $app_id, $target_hash );
		$occupant  = $occ_found['row'];
		$occ_eg    = $occ_found['evergreen'];
		$let_eg    = $found['evergreen'];
		global $wpdb;
		if ( is_object( $occupant ) && (int) $occupant->ID === (int) $leticia->ID ) {
			update_option( 'wi_lead_identity_repair_hsc_leticia_hash_v2', time(), false );
			return;
		}
		if ( is_object( $occupant ) && (int) $occupant->ID !== (int) $leticia->ID ) {
			$occ_table = wi_lead_identity_leads_table_name( $occ_eg );
			$occ_email = ! empty( $occupant->email ) ? (string) $occupant->email : '';
			$new_hash  = sha1( (string) $app_id . $occ_email . (string) $occupant->ID );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$occ_table,
				array( 'hash_ID' => $new_hash ),
				array( 'ID' => (int) $occupant->ID ),
				array( '%s' ),
				array( '%d' )
			);
		}
		$let_table = wi_lead_identity_leads_table_name( $let_eg );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$let_table,
			array( 'hash_ID' => $target_hash ),
			array( 'ID' => (int) $leticia->ID ),
			array( '%s' ),
			array( '%d' )
		);
		update_option( 'wi_lead_identity_repair_hsc_leticia_hash_v2', time(), false );
	}
	add_action( 'init', 'wi_lead_identity_repair_hsc_leticia_hash_v2', 2 );
}


if ( ! function_exists( 'wi_lead_hash_alias_upsert' ) ) {
	/**
	 * @param int    $app_id      Campaign id.
	 * @param int    $lead_id     Lead row ID.
	 * @param string $hash_alias  40-char URL hash.
	 * @param string $alias_type  Alias reason.
	 * @return void
	 */
	function wi_lead_hash_alias_upsert( $app_id, $lead_id, $hash_alias, $alias_type = 'manual_identity_repair' ) {
		global $wpdb;
		$app_id     = absint( $app_id );
		$lead_id    = absint( $lead_id );
		$hash_alias = strtolower( trim( (string) $hash_alias ) );
		if ( $app_id < 1 || $lead_id < 1 || 40 !== strlen( $hash_alias ) ) {
			return;
		}
		if ( function_exists( 'wi_lead_identity_create_hash_alias_table' ) ) {
			wi_lead_identity_create_hash_alias_table();
		}
		$table = wi_lead_identity_hash_alias_table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->replace(
			$table,
			array(
				'app_id'     => $app_id,
				'lead_id'    => $lead_id,
				'hash_alias' => $hash_alias,
				'alias_type' => sanitize_key( (string) $alias_type ),
			),
			array( '%d', '%d', '%s', '%s' )
		);
	}
}

if ( ! function_exists( 'wi_lead_identity_repair_hsc_leticia_hash_v3' ) ) {
	/**
	 * One-time: map Leticia mail lid to her lead via hash alias (Sebastian kept hash_ID row).
	 *
	 * @return void
	 */
	function wi_lead_identity_repair_hsc_leticia_hash_v3() {
		if ( get_option( 'wi_lead_identity_repair_hsc_leticia_hash_v3' ) ) {
			return;
		}
		if ( ! function_exists( 'wi_lead_identity_find_lead_by_email_for_campaign' ) || ! function_exists( 'wi_lead_hash_alias_upsert' ) ) {
			return;
		}
		$app_id      = 5;
		$target_hash = '219b02e4c08febfd1e721ad6fabe2f0992f37c56';
		$email       = 'leticiaferreira@sapo.pt';
		$found       = wi_lead_identity_find_lead_by_email_for_campaign( $app_id, $email );
		$leticia     = $found['row'];
		if ( ! is_object( $leticia ) || empty( $leticia->ID ) ) {
			return;
		}
		wi_lead_hash_alias_upsert( $app_id, (int) $leticia->ID, $target_hash, 'hsc_leticia_mail_lid' );
		update_option( 'wi_lead_identity_repair_hsc_leticia_hash_v3', time(), false );
	}
	add_action( 'init', 'wi_lead_identity_repair_hsc_leticia_hash_v3', 2 );
}
