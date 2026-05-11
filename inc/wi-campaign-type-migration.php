<?php
/**
 * WebinarIgnition campaign type migration.
 *
 * HC-by-default policy: every campaign gets a persisted `wi_campaign_type_{id}` option
 * (`hc`|`gb`). Linked registration pages get `_wi_page_mode` normalized once so
 * HC campaigns render the standalone Bootstrap shell and GB campaigns render native
 * blocks, without requiring admins to re-save each campaign.
 *
 * Idempotent. Gated by the option flag `wi_campaign_type_reclassified_v1`.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WI_CAMPAIGN_TYPE_MIGRATION_FLAG' ) ) {
	define( 'WI_CAMPAIGN_TYPE_MIGRATION_FLAG', 'wi_campaign_type_reclassified_v1' );
}

if ( ! defined( 'WI_CAMPAIGN_TYPE_AUTO_CLASSIFIED_V2_FLAG' ) ) {
	define( 'WI_CAMPAIGN_TYPE_AUTO_CLASSIFIED_V2_FLAG', 'wi_campaign_type_auto_classified_v2' );
}

if ( ! defined( 'WI_PROTECTED_LEAD_ID_ENFORCED_FLAG' ) ) {
	define( 'WI_PROTECTED_LEAD_ID_ENFORCED_FLAG', 'wi_protected_lead_id_enforced_v1' );
}

if ( ! defined( 'WI_PROTECTED_WEBINAR_ID_ENFORCED_FLAG' ) ) {
	define( 'WI_PROTECTED_WEBINAR_ID_ENFORCED_FLAG', 'wi_protected_webinar_id_enforced_v1' );
}

if ( ! function_exists( 'wi_protected_lead_id_enforce_run' ) ) {
	/**
	 * Force `protected_lead_id` and `protected_webinar_id` to `protected` on every campaign.
	 *
	 * Sites that already ran the lead-only migration get a second pass when the webinar flag
	 * is not set yet. Idempotent.
	 *
	 * @param bool $force When true, skip the flag guards.
	 * @return int Number of campaign rows written.
	 */
	function wi_protected_lead_id_enforce_run( $force = false ) {
		$lead_done = ! $force && get_option( WI_PROTECTED_LEAD_ID_ENFORCED_FLAG );
		$web_done  = ! $force && get_option( WI_PROTECTED_WEBINAR_ID_ENFORCED_FLAG );
		if ( $lead_done && $web_done ) {
			return 0;
		}
		global $wpdb;
		$rows = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'webinarignition_campaign_%'"
		);
		$updated = 0;
		foreach ( $rows as $option_name ) {
			$data = get_option( $option_name );
			if ( is_array( $data ) ) {
				$data = json_decode( wp_json_encode( $data ), false );
			}
			if ( ! is_object( $data ) ) {
				continue;
			}
			$dirty = false;
			if ( ! $lead_done ) {
				$current_lead = isset( $data->protected_lead_id ) ? (string) $data->protected_lead_id : '';
				if ( 'protected' !== $current_lead ) {
					$data->protected_lead_id = 'protected';
					$dirty                   = true;
				}
			}
			if ( ! $web_done ) {
				$current_web = isset( $data->protected_webinar_id ) ? (string) $data->protected_webinar_id : '';
				if ( 'protected' !== $current_web ) {
					$data->protected_webinar_id = 'protected';
					$dirty                      = true;
				}
			}
			if ( $dirty ) {
				update_option( $option_name, $data, false );
				$updated++;
			}
		}
		if ( ! $lead_done ) {
			update_option( WI_PROTECTED_LEAD_ID_ENFORCED_FLAG, time(), false );
		}
		if ( ! $web_done ) {
			update_option( WI_PROTECTED_WEBINAR_ID_ENFORCED_FLAG, time(), false );
		}
		if ( function_exists( 'wp_cache_flush' ) ) {
			wp_cache_flush();
		}
		return $updated;
	}
}

if ( ! function_exists( 'wi_protected_lead_id_enforce_auto_run' ) ) {
	/**
	 * Run the enforcement once behind the version flag on admin_init.
	 *
	 * @return void
	 */
	function wi_protected_lead_id_enforce_auto_run() {
		if ( ! is_admin() ) {
			return;
		}
		if ( get_option( WI_PROTECTED_LEAD_ID_ENFORCED_FLAG ) && get_option( WI_PROTECTED_WEBINAR_ID_ENFORCED_FLAG ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wi_protected_lead_id_enforce_run();
	}
	add_action( 'admin_init', 'wi_protected_lead_id_enforce_auto_run', 21 );
}

if ( ! function_exists( 'wi_campaign_type_migration_run' ) ) {
	/**
	 * Classify every campaign, persist the result, and normalize `_wi_page_mode` on linked pages.
	 *
	 * @param bool $force When true, skip the flag guard (used by the admin button).
	 * @return array{campaigns:int,hc:int,gb:int,pages_updated:int} Stats.
	 */
	function wi_campaign_type_migration_run( $force = false ) {
		$stats = array(
			'campaigns'     => 0,
			'hc'            => 0,
			'gb'            => 0,
			'pages_updated' => 0,
		);

		if ( ! $force && get_option( WI_CAMPAIGN_TYPE_MIGRATION_FLAG ) ) {
			return $stats;
		}

		global $wpdb;
		$rows = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'webinarignition_campaign_%'"
		);
		if ( empty( $rows ) ) {
			update_option( WI_CAMPAIGN_TYPE_MIGRATION_FLAG, time(), false );
			return $stats;
		}

		foreach ( $rows as $option_name ) {
			$campaign_id = (int) str_replace( 'webinarignition_campaign_', '', $option_name );
			if ( $campaign_id <= 0 ) {
				continue;
			}
			$data = get_option( $option_name );
			if ( is_array( $data ) ) {
				$data = json_decode( wp_json_encode( $data ), false );
			}
			if ( ! is_object( $data ) ) {
				continue;
			}

			$type = function_exists( 'wi_classify_campaign_type' )
				? wi_classify_campaign_type( $campaign_id )
				: 'hc';
			if ( function_exists( 'wi_set_campaign_type' ) ) {
				wi_set_campaign_type( $campaign_id, $type );
			}

			$stats['campaigns']++;
			$stats[ $type ]++;

			$linked_pages = function_exists( 'wi_campaign_registration_linked_page_ids' )
				? wi_campaign_registration_linked_page_ids( $data )
				: array();

			$wizard_slot_ids = array();
			if ( ! empty( $data->custom_registration_pages ) ) {
				foreach ( (array) $data->custom_registration_pages as $slot ) {
					$slot = is_object( $slot ) ? (array) $slot : (array) $slot;
					if ( ! empty( $slot['page_id'] ) ) {
						$wizard_slot_ids[] = (int) $slot['page_id'];
					}
				}
			}

			foreach ( $linked_pages as $page_id ) {
				$page_id = (int) $page_id;
				if ( $page_id <= 0 || get_post_type( $page_id ) !== 'page' ) {
					continue;
				}

				$current_wid = get_post_meta( $page_id, 'webinarignitionx_webinar_id', true );
				if ( '' === (string) $current_wid ) {
					update_post_meta( $page_id, 'webinarignitionx_webinar_id', $campaign_id );
					clean_post_cache( $page_id );
					$stats['pages_updated']++;
				}

				$existing_mode = metadata_exists( 'post', $page_id, '_wi_page_mode' )
					? (string) get_post_meta( $page_id, '_wi_page_mode', true )
					: '';

				// Never touch an explicit per-page SC-custom choice by the admin.
				if ( 'gb_sc_custom' === $existing_mode && '1' === (string) get_post_meta( $page_id, 'webinarignition_has_sc_page', true ) ) {
					continue;
				}

				$is_wizard_page = in_array( $page_id, $wizard_slot_ids, true )
					|| '1' === (string) get_post_meta( $page_id, '_wi_created_by_wi', true );

				$target_mode = '';
				if ( 'hc' === $type ) {
					// HC campaign: linked reg pages render via standalone shell → legacy.
					if ( '' === $existing_mode || 'gutenberg' === $existing_mode ) {
						$target_mode = 'legacy';
					}
				} else {
					// GB campaign: wizard-slot pages use native blocks, custom-linked pages use SC.
					if ( $is_wizard_page ) {
						if ( '' === $existing_mode || 'legacy' === $existing_mode ) {
							$target_mode = 'gutenberg';
						}
					} else {
						if ( '' === $existing_mode || 'gutenberg' === $existing_mode ) {
							$target_mode = 'gb_sc_custom';
						}
					}
				}

				if ( '' !== $target_mode && $target_mode !== $existing_mode ) {
					update_post_meta( $page_id, '_wi_page_mode', $target_mode );
					clean_post_cache( $page_id );
					$stats['pages_updated']++;
				}
			}
		}

		update_option( WI_CAMPAIGN_TYPE_MIGRATION_FLAG, time(), false );

		if ( function_exists( 'wp_cache_flush' ) ) {
			wp_cache_flush();
		}
		if ( function_exists( 'do_action' ) ) {
			do_action( 'wpfc_clear_all_cache' );
		}

		return $stats;
	}
}

if ( ! function_exists( 'wi_campaign_type_migration_auto_run' ) ) {
	/**
	 * Run the migration once behind the version-flag on admin_init.
	 *
	 * @return void
	 */
	function wi_campaign_type_migration_auto_run() {
		if ( ! is_admin() ) {
			return;
		}
		if ( get_option( WI_CAMPAIGN_TYPE_MIGRATION_FLAG ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wi_campaign_type_migration_run();
	}
	add_action( 'admin_init', 'wi_campaign_type_migration_auto_run', 20 );
}

if ( ! function_exists( 'wi_campaign_type_auto_classify_v2_run' ) ) {
	/**
	 * One-time full HC/GB re-classification after upgrade (replaces the removed dashboard button).
	 *
	 * @return void
	 */
	function wi_campaign_type_auto_classify_v2_run() {
		if ( ! is_admin() ) {
			return;
		}
		if ( get_option( WI_CAMPAIGN_TYPE_AUTO_CLASSIFIED_V2_FLAG ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( function_exists( 'wi_campaign_type_migration_run' ) ) {
			wi_campaign_type_migration_run( true );
		}
		update_option( WI_CAMPAIGN_TYPE_AUTO_CLASSIFIED_V2_FLAG, time(), false );
	}
	add_action( 'admin_init', 'wi_campaign_type_auto_classify_v2_run', 22 );
}

if ( ! function_exists( 'wi_campaign_type_on_campaign_option_write' ) ) {
	/**
	 * Classify + persist the campaign type when `webinarignition_campaign_{id}` is updated.
	 * Does not hook `added_option` (create flow uses add_option with empty payload first).
	 *
	 * @param string $option     Option name.
	 * @param mixed  $old_value  Previous value (unused).
	 * @param mixed  $new_value  New option value.
	 * @return void
	 */
	function wi_campaign_type_on_campaign_option_write( $option, $old_value = null, $new_value = null ) {
		if ( ! is_string( $option ) || 0 !== strpos( $option, 'webinarignition_campaign_' ) ) {
			return;
		}
		$campaign_id = (int) substr( $option, strlen( 'webinarignition_campaign_' ) );
		if ( $campaign_id <= 0 ) {
			return;
		}
		if ( ! function_exists( 'wi_classify_campaign_type' ) || ! function_exists( 'wi_set_campaign_type' ) ) {
			return;
		}
		$payload = null !== $new_value ? $new_value : get_option( $option );
		if ( is_array( $payload ) ) {
			$payload = json_decode( wp_json_encode( $payload ), false );
		}
		if ( is_object( $payload ) && isset( $payload->campaign_type ) ) {
			$ct = (string) $payload->campaign_type;
			if ( 'hc' === $ct || 'gb' === $ct ) {
				$stored = get_option( 'wi_campaign_type_' . $campaign_id, '' );
				if ( $stored !== $ct ) {
					wi_set_campaign_type( $campaign_id, $ct );
				}
				return;
			}
		}
		$stored = get_option( 'wi_campaign_type_' . $campaign_id, '' );
		if ( 'hc' === $stored || 'gb' === $stored ) {
			return;
		}
		wi_set_campaign_type( $campaign_id, wi_classify_campaign_type( $campaign_id ) );
	}
	add_action( 'updated_option', 'wi_campaign_type_on_campaign_option_write', 20, 3 );
}

if ( ! defined( 'WI_CAMPAIGN_TYPE_AUTO_CLASSIFIED_V3_FLAG' ) ) {
	define( 'WI_CAMPAIGN_TYPE_AUTO_CLASSIFIED_V3_FLAG', 'wi_campaign_type_auto_classified_v3' );
}

if ( ! function_exists( 'wi_campaign_type_auto_classify_v3_run' ) ) {
	/**
	 * V3 one-time auto-run on first admin hit after plugin update to 4.09.0.
	 *
	 * Step 1: rename '_wi_page_mode' meta value 'high_capacity_gb' -> 'gb_high_capacity' in DB.
	 * Step 2: force re-classify all campaigns (HC vs GB) to pick up any stale options.
	 *
	 * Idempotent — gated by WI_CAMPAIGN_TYPE_AUTO_CLASSIFIED_V3_FLAG option.
	 */
	function wi_campaign_type_auto_classify_v3_run() {
		if ( ! is_admin() ) {
			return;
		}
		if ( get_option( WI_CAMPAIGN_TYPE_AUTO_CLASSIFIED_V3_FLAG ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Step 1: Rename _wi_page_mode value 'high_capacity_gb' -> 'gb_high_capacity' in postmeta.
		global $wpdb;
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"UPDATE {$wpdb->postmeta} SET meta_value = %s WHERE meta_key = '_wi_page_mode' AND meta_value = %s",
				'gb_high_capacity',
				'high_capacity_gb'
			)
		);

		// Step 2: Force re-classify every known campaign.
		if ( function_exists( 'wi_campaign_type_migration_run' ) ) {
			wi_campaign_type_migration_run( true );
		}

		update_option( WI_CAMPAIGN_TYPE_AUTO_CLASSIFIED_V3_FLAG, time(), false );
	}
	add_action( 'admin_init', 'wi_campaign_type_auto_classify_v3_run', 24 );
}

