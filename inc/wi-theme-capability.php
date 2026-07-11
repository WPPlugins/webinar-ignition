<?php
/**
 * Three-category theme rendering policy (A088): FSE vs classic+Gutenberg vs classic without GB.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_theme_can_render_gb_content' ) ) {
	/**
	 * Classify how the active theme can render block / Gutenberg-shaped WI content.
	 *
	 * @return string One of: 'fse' | 'classic_gb' | 'classic_no_gb'.
	 */
	function wi_theme_can_render_gb_content() {
		static $cached = null;
		if ( null !== $cached ) {
			return $cached;
		}
		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			$cached = 'fse';
			return $cached;
		}
		if ( function_exists( 'wp_theme_has_theme_json' ) && call_user_func( 'wp_theme_has_theme_json' ) ) {
			$cached = 'classic_gb';
			return $cached;
		}
		if ( current_theme_supports( 'wp-block-styles' ) ) {
			$cached = 'classic_gb';
			return $cached;
		}
		$cached = 'classic_no_gb';
		return $cached;
	}
}

if ( ! function_exists( 'wi_campaign_data_has_gb_registration_slots' ) ) {
	/**
	 * True when a campaign payload carries real WI-generated Gutenberg registration slots.
	 *
	 * 4.07.68 separated old HC funnels from generated GB registration pages by structure:
	 * GB imports/creates carry custom_registration_pages with block/shortcode content, while
	 * HC/custom-SC pages may only be listed in custom_registration_page.
	 *
	 * @param mixed $data Campaign object or array.
	 * @return bool
	 */
	function wi_campaign_data_has_gb_registration_slots( $data ) {
		if ( is_array( $data ) ) {
			$data = json_decode( wp_json_encode( $data ), false );
		}
		if ( ! is_object( $data ) || empty( $data->custom_registration_pages ) ) {
			return false;
		}

		foreach ( (array) $data->custom_registration_pages as $slot ) {
			$slot = is_object( $slot ) ? (array) $slot : (array) $slot;
			if ( empty( $slot ) ) {
				continue;
			}
			$content = isset( $slot['content'] ) ? (string) $slot['content'] : '';
			$decoded = '' !== $content ? json_decode( $content, true ) : null;
			if ( is_string( $decoded ) ) {
				$content = $decoded;
			}
			if ( false !== stripos( $content, '[wi_webinar_block' ) || false !== stripos( $content, '<!-- wp:' ) ) {
				return true;
			}
			if ( ! empty( $slot['page_id'] ) ) {
				$page_content = (string) get_post_field( 'post_content', (int) $slot['page_id'], 'raw' );
				if ( false !== stripos( $page_content, '[wi_webinar_block' ) || ( function_exists( 'has_blocks' ) && has_blocks( $page_content ) ) ) {
					return true;
				}
			}
		}

		return false;
	}
}

if ( ! function_exists( 'wi_classify_campaign_type_from_data' ) ) {
	/**
	 * Classify HC vs GB from campaign payload (no option load).
	 *
	 * Prefer `campaign_type` when set on the object (create/import/clone paths).
	 * Otherwise same heuristics as legacy `wi_classify_campaign_type()`.
	 *
	 * @param int   $campaign_id Campaign id (for storage-post meta lookup).
	 * @param mixed $data        Campaign object or array (may be null).
	 * @return string 'hc'|'gb'
	 */
	function wi_classify_campaign_type_from_data( $campaign_id, $data ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return 'hc';
		}
		if ( is_array( $data ) ) {
			$data = json_decode( wp_json_encode( $data ), false );
		}
		if ( is_object( $data ) && isset( $data->campaign_type ) ) {
			$ct = (string) $data->campaign_type;
			if ( 'hc' === $ct || 'gb' === $ct ) {
				return $ct;
			}
		}
		if ( is_object( $data ) && isset( $data->wi_detection ) ) {
			$det = is_object( $data->wi_detection ) ? (array) $data->wi_detection : (array) $data->wi_detection;
			foreach ( array( 'campaign_type', 'family' ) as $key ) {
				if ( ! empty( $det[ $key ] ) && in_array( (string) $det[ $key ], array( 'hc', 'gb' ), true ) ) {
					return (string) $det[ $key ];
				}
			}
		}
		if ( is_object( $data ) && isset( $data->wi_page_mode ) ) {
			$page_mode = (string) $data->wi_page_mode;
			if ( 'gutenberg' === $page_mode ) {
				return 'gb';
			}
			if ( 'legacy' === $page_mode ) {
				return 'hc';
			}
		}
		if ( is_object( $data ) && isset( $data->fe_template ) && 'gb' === (string) $data->fe_template ) {
			return 'gb';
		}
		if ( wi_campaign_data_has_gb_registration_slots( $data ) ) {
			return 'gb';
		}
		if ( function_exists( 'wi_resolve_page_mode_storage_post_id' ) ) {
			$storage_id = (int) wi_resolve_page_mode_storage_post_id( $campaign_id );
			if ( $storage_id > 0 && 'gutenberg' === (string) get_post_meta( $storage_id, '_wi_page_mode', true ) ) {
				return 'gb';
			}
		}
		if ( function_exists( 'wi_campaign_registration_linked_page_ids' ) && is_object( $data ) ) {
			foreach ( wi_campaign_registration_linked_page_ids( $data ) as $pid ) {
				$pid = (int) $pid;
				if ( $pid <= 0 ) {
					continue;
				}
				if ( '1' === (string) get_post_meta( $pid, '_wi_created_by_wi', true ) ) {
					return 'gb';
				}
			}
		}
		return 'hc';
	}
}

if ( ! function_exists( 'wi_classify_campaign_type' ) ) {
	/**
	 * HC-by-default classifier: 'gb' only with explicit GB signals, otherwise 'hc'.
	 *
	 * GB signals (any one is enough):
	 *  - Campaign JSON field `campaign_type` === 'hc'|'gb' (authoritative when set)
	 *  - Campaign option `fe_template` === 'gb'
	 *  - Storage post `_wi_page_mode` === 'gutenberg'
	 *  - Real GB registration slots / explicit GB page mode
	 *  - Any linked registration page flagged as WI-created (`_wi_created_by_wi === '1'`)
	 *
	 * Custom pages in `custom_registration_pages[]` alone are not GB (HC funnels can use them).
	 *
	 * @param int $campaign_id Campaign id.
	 * @return string 'hc'|'gb'
	 */
	function wi_classify_campaign_type( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return 'hc';
		}
		$data = get_option( 'webinarignition_campaign_' . $campaign_id );
		return wi_classify_campaign_type_from_data( $campaign_id, $data );
	}
}

if ( ! function_exists( 'wi_set_campaign_type' ) ) {
	/**
	 * Persist the classified campaign type for future requests.
	 *
	 * @param int    $campaign_id Campaign id.
	 * @param string $type        'hc' or 'gb'.
	 * @return void
	 */
	function wi_set_campaign_type( $campaign_id, $type ) {
		$campaign_id = (int) $campaign_id;
		$type        = ( 'gb' === $type ) ? 'gb' : 'hc';
		if ( $campaign_id <= 0 ) {
			return;
		}
		update_option( 'wi_campaign_type_' . $campaign_id, $type, false );
		// Bust per-request cache so wi_get_campaign_type() sees fresh value after mid-request saves.
		$wi_ct_cache_key = 'wi_campaign_type_request_cache_v1';
		if ( isset( $GLOBALS[ $wi_ct_cache_key ] ) && is_array( $GLOBALS[ $wi_ct_cache_key ] ) && array_key_exists( $campaign_id, $GLOBALS[ $wi_ct_cache_key ] ) ) {
			unset( $GLOBALS[ $wi_ct_cache_key ][ $campaign_id ] );
		}
		// Mirror into campaign JSON for export/import and self-heal when the separate option is missing.
		$opt_name = 'webinarignition_campaign_' . $campaign_id;
		$data     = get_option( $opt_name );
		if ( is_array( $data ) ) {
			$data = json_decode( wp_json_encode( $data ), false );
		}
		if ( ! is_object( $data ) ) {
			return;
		}
		$existing = isset( $data->campaign_type ) ? (string) $data->campaign_type : '';
		if ( $existing === $type ) {
			return;
		}
		$data->campaign_type = $type;
		update_option( $opt_name, $data, false );
	}
}

if ( ! function_exists( 'wi_get_campaign_type' ) ) {
	/**
	 * Read persisted campaign type; classify + persist on first call.
	 * Once set, the type never auto-flips. Upgrade runs a one-time full re-classification.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return string 'hc'|'gb'
	 */
	function wi_get_campaign_type( $campaign_id ) {
		$wi_ct_cache_key = 'wi_campaign_type_request_cache_v1';
		if ( ! isset( $GLOBALS[ $wi_ct_cache_key ] ) || ! is_array( $GLOBALS[ $wi_ct_cache_key ] ) ) {
			$GLOBALS[ $wi_ct_cache_key ] = array();
		}
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return 'hc';
		}
		if ( isset( $GLOBALS[ $wi_ct_cache_key ][ $campaign_id ] ) ) {
			return $GLOBALS[ $wi_ct_cache_key ][ $campaign_id ];
		}
		$stored = get_option( 'wi_campaign_type_' . $campaign_id, '' );
		if ( 'hc' === $stored || 'gb' === $stored ) {
			$classified = wi_classify_campaign_type( $campaign_id );
			if ( $classified !== $stored ) {
				$data = get_option( 'webinarignition_campaign_' . $campaign_id );
				if ( is_array( $data ) ) {
					$data = json_decode( wp_json_encode( $data ), false );
				}
				$has_export_marker = is_object( $data ) && ( isset( $data->campaign_type ) || isset( $data->wi_detection ) || isset( $data->wi_page_mode ) );
				$has_gb_slots      = wi_campaign_data_has_gb_registration_slots( $data );
				if ( $has_export_marker || $has_gb_slots || ( 'gb' === $stored && 'hc' === $classified ) ) {
					wi_set_campaign_type( $campaign_id, $classified );
					$GLOBALS[ $wi_ct_cache_key ][ $campaign_id ] = $classified;
					return $classified;
				}
			}
			$GLOBALS[ $wi_ct_cache_key ][ $campaign_id ] = $stored;
			return $stored;
		}
		$type = wi_classify_campaign_type( $campaign_id );
		wi_set_campaign_type( $campaign_id, $type );
		$GLOBALS[ $wi_ct_cache_key ][ $campaign_id ] = $type;
		return $type;
	}
}

if ( ! function_exists( 'wi_campaign_type_sync_after_campaign_save' ) ) {
	/**
	 * Persist `wi_campaign_type_{id}` only when not set yet (first save / new campaign).
	 * Does not overwrite an existing `hc`|`gb` — matches `wi_get_campaign_type()` and avoids
	 * flipping legacy HC on every settings save.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return void
	 */
	function wi_campaign_type_sync_after_campaign_save( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 || ! function_exists( 'wi_classify_campaign_type' ) || ! function_exists( 'wi_set_campaign_type' ) ) {
			return;
		}
		$stored = get_option( 'wi_campaign_type_' . $campaign_id, '' );
		if ( 'hc' === $stored || 'gb' === $stored ) {
			return;
		}
		wi_set_campaign_type( $campaign_id, wi_classify_campaign_type( $campaign_id ) );
	}
}

if ( ! function_exists( 'wi_campaign_uses_hc_bootstrap' ) ) {
	/**
	 * True when the campaign uses the legacy HC Bootstrap funnel.
	 *
	 * Reads the persisted campaign type (HC-by-default policy).
	 *
	 * @param int $webinar_id Campaign id.
	 * @return bool
	 */
	function wi_campaign_uses_hc_bootstrap( $webinar_id ) {
		$webinar_id = (int) $webinar_id;
		if ( $webinar_id <= 0 ) {
			return false;
		}
		return 'hc' === wi_get_campaign_type( $webinar_id );
	}
}

if ( ! function_exists( 'wi_campaign_is_hc' ) ) {
	/**
	 * Alias kept for compatibility: same semantic as wi_campaign_uses_hc_bootstrap.
	 * Used by admin notice / missing-shortcode warnings.
	 *
	 * @param int $campaign_id WebinarIgnition campaign id.
	 * @return bool
	 */
	function wi_campaign_is_hc( $campaign_id ) {
		return wi_campaign_uses_hc_bootstrap( (int) $campaign_id );
	}
}

if ( ! function_exists( 'wi_post_has_wi_shortcode_for_notice' ) ) {
	/**
	 * Whether post content references WI registration/TY/grid shortcodes (rough scan for admin notice).
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	function wi_post_has_wi_shortcode_for_notice( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return false;
		}
		$raw = (string) get_post_field( 'post_content', $post_id );
		if ( '' === $raw ) {
			return false;
		}
		if ( preg_match( '/\[\s*wi_webinar_block\b/i', $raw ) ) {
			return true;
		}
		if ( preg_match( '/\[\s*webinarignition(?:_ty_[a-z0-9_]+)?\b/i', $raw ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_sc_block_triggers_link_campaign_hint' ) ) {
	/**
	 * Blocks that show the live "Link to campaign" admin hint (actionable for hosts).
	 *
	 * @param string $block wi_webinar_block block key.
	 * @return bool
	 */
	function wi_sc_block_triggers_link_campaign_hint( $block ) {
		$block = sanitize_key( (string) $block );
		return in_array( $block, array( 'reg_optin_section', 'reg_optin_form', 'reg_optin_form_compact', 'ty_countdown' ), true );
	}
}

if ( ! function_exists( 'wi_post_content_has_linkable_wi_shortcode' ) ) {
	/**
	 * Whether markup contains registration-form or TY countdown shortcodes (link-campaign actionable).
	 *
	 * @param string $raw Post or builder markup.
	 * @return bool
	 */
	function wi_post_content_has_linkable_wi_shortcode( $raw ) {
		$raw = (string) $raw;
		if ( '' === $raw ) {
			return false;
		}
		if ( preg_match( '/\[\s*webinarignition_ty_countdown\b/i', $raw ) ) {
			return true;
		}
		if ( preg_match( '/\[\s*wi_webinar_block\b.*?\bblock=["\'](?:reg_optin_section|reg_optin_form|reg_optin_form_compact|ty_countdown)["\']/is', $raw ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_post_has_linkable_wi_shortcode_for_notice' ) ) {
	/**
	 * Editor/frontend notice: only when hosts can use Link to campaign on the live page.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	function wi_post_has_linkable_wi_shortcode_for_notice( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return false;
		}
		$chunks = array( (string) get_post_field( 'post_content', $post_id ) );
		if ( class_exists( 'WebinarIgnition_Theme_Manager' ) && is_callable( array( 'WebinarIgnition_Theme_Manager', 'collect_markup_source_strings' ) ) ) {
			$extra = WebinarIgnition_Theme_Manager::collect_markup_source_strings( $post_id );
			if ( is_array( $extra ) && ! empty( $extra ) ) {
				$chunks = array_merge( $chunks, $extra );
			}
		}
		foreach ( $chunks as $blob ) {
			if ( wi_post_content_has_linkable_wi_shortcode( $blob ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_campaign_data_collect_linked_page_ids' ) ) {
	/**
	 * All WordPress page IDs explicitly tied to a campaign funnel (registration, TY, live room, countdown, etc.).
	 *
	 * @param object $data webinarignition_campaign_* option object.
	 * @return int[]
	 */
	function wi_campaign_data_collect_linked_page_ids( $data ) {
		$ids = array();
		if ( is_array( $data ) ) {
			$data = json_decode( wp_json_encode( $data ), false );
		}
		if ( ! is_object( $data ) ) {
			return $ids;
		}
		$single_fields = array(
			'custom_thankyou_page',
			'default_registration_page',
			'custom_webinar_page',
			'custom_countdown_page',
			'custom_closed_page',
			'custom_replay_page',
		);
		foreach ( $single_fields as $field ) {
			if ( ! empty( $data->$field ) ) {
				$p = (int) $data->$field;
				if ( $p > 0 ) {
					$ids[] = $p;
				}
			}
		}
		if ( ! empty( $data->custom_registration_page ) ) {
			foreach ( (array) $data->custom_registration_page as $pid ) {
				$p = (int) $pid;
				if ( $p > 0 ) {
					$ids[] = $p;
				}
			}
		}
		if ( ! empty( $data->custom_registration_pages ) ) {
			foreach ( (array) $data->custom_registration_pages as $slot ) {
				$slot = (array) $slot;
				if ( ! empty( $slot['page_id'] ) ) {
					$p = (int) $slot['page_id'];
					if ( $p > 0 ) {
						$ids[] = $p;
					}
				}
			}
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}
}

if ( ! function_exists( 'wi_campaign_registration_linked_page_ids' ) ) {
	/**
	 * WordPress page IDs used only as registration targets (default + custom slots).
	 * Excludes thank-you, webinar room, countdown, replay, etc. — use for meta sync and fallback SC checks.
	 *
	 * @param object $data webinarignition_campaign_* option object.
	 * @return int[]
	 */
	function wi_campaign_registration_linked_page_ids( $data ) {
		$ids = array();
		if ( is_array( $data ) ) {
			$data = json_decode( wp_json_encode( $data ), false );
		}
		if ( ! is_object( $data ) ) {
			return $ids;
		}
		if ( ! empty( $data->default_registration_page ) ) {
			$p = (int) $data->default_registration_page;
			if ( $p > 0 ) {
				$ids[] = $p;
			}
		}
		if ( ! empty( $data->custom_registration_page ) ) {
			foreach ( (array) $data->custom_registration_page as $pid ) {
				$p = (int) $pid;
				if ( $p > 0 ) {
					$ids[] = $p;
				}
			}
		}
		if ( ! empty( $data->custom_registration_pages ) ) {
			foreach ( (array) $data->custom_registration_pages as $slot ) {
				$slot = (array) $slot;
				if ( ! empty( $slot['page_id'] ) ) {
					$p = (int) $slot['page_id'];
					if ( $p > 0 ) {
						$ids[] = $p;
					}
				}
			}
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}
}

if ( ! function_exists( 'wi_campaign_gb_generated_registration_page_ids' ) ) {
	/**
	 * Registration pages that belong to WI-generated GB slots for this campaign.
	 *
	 * @param mixed $data Campaign object or array.
	 * @return int[]
	 */
	function wi_campaign_gb_generated_registration_page_ids( $data ) {
		if ( is_array( $data ) ) {
			$data = json_decode( wp_json_encode( $data ), false );
		}
		if ( ! is_object( $data ) || empty( $data->custom_registration_pages ) ) {
			return array();
		}
		$ids = array();
		foreach ( (array) $data->custom_registration_pages as $slot ) {
			$slot = is_object( $slot ) ? (array) $slot : (array) $slot;
			if ( ! empty( $slot['page_id'] ) ) {
				$ids[] = (int) $slot['page_id'];
			}
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}
}

if ( ! function_exists( 'wi_admin_registration_page_type_label' ) ) {
	/**
	 * Support-facing label for a registration page's origin/mode.
	 *
	 * @param int $page_id     Page ID.
	 * @param int $campaign_id Campaign ID.
	 * @return string
	 */
	function wi_admin_registration_page_type_label( $page_id, $campaign_id ) {
		$page_id     = (int) $page_id;
		$campaign_id = (int) $campaign_id;
		if ( $page_id <= 0 || $campaign_id <= 0 ) {
			return __( 'HC', 'webinar-ignition' );
		}

		$data             = get_option( 'webinarignition_campaign_' . $campaign_id );
		$gb_generated_ids = wi_campaign_gb_generated_registration_page_ids( $data );
		$is_gb_generated  = in_array( $page_id, $gb_generated_ids, true )
			|| '1' === (string) get_post_meta( $page_id, '_wi_created_by_wi', true );

		if ( $is_gb_generated ) {
			return __( 'GB', 'webinar-ignition' );
		}

		$mode       = metadata_exists( 'post', $page_id, '_wi_page_mode' ) ? (string) get_post_meta( $page_id, '_wi_page_mode', true ) : '';
		$raw        = (string) get_post_field( 'post_content', $page_id, 'raw' );
		$has_wi_sc  = false !== stripos( $raw, '[wi_webinar_block' );
		$is_builder = function_exists( 'webinarignition_post_built_with_layout_builder' ) && webinarignition_post_built_with_layout_builder( $page_id );

		if ( 'gb_sc_custom' === $mode || ( $has_wi_sc && ! $is_gb_generated ) || $is_builder ) {
			return __( 'Custom SC', 'webinar-ignition' );
		}

		if ( 'gutenberg' === $mode ) {
			return __( 'GB', 'webinar-ignition' );
		}

		return __( 'HC', 'webinar-ignition' );
	}
}


if ( ! function_exists( 'wi_campaign_hcr_room_descriptor' ) ) {
	/**
	 * Find the HCR page for a campaign and resolve the renderer version.
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return array{ has_hcr: bool, page_id: int, renderer: string }
	 */
	function wi_campaign_hcr_room_descriptor( $campaign_id ) {
		return array( 'has_hcr' => false, 'page_id' => 0, 'renderer' => 'legacy' );
	}
}

if ( ! function_exists( 'wi_admin_campaign_type_badge_label' ) ) {
	/**
	 * Support-facing campaign family label for dashboard rows.
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return string
	 */
	function wi_admin_campaign_type_badge_label( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return __( 'HC', 'webinar-ignition' );
		}
		$type = function_exists( 'wi_get_campaign_type' ) ? wi_get_campaign_type( $campaign_id ) : 'hc';
		$data = get_option( 'webinarignition_campaign_' . $campaign_id );

		// Detect Custom-SC pages (linked but not WI-generated).
		$has_custom_sc = false;
		if ( is_object( $data ) ) {
			$gb_generated_ids = wi_campaign_gb_generated_registration_page_ids( $data );
			foreach ( wi_campaign_registration_linked_page_ids( $data ) as $pid ) {
				$pid = (int) $pid;
				if ( $pid <= 0 || in_array( $pid, $gb_generated_ids, true ) ) {
					continue;
				}
				if ( __( 'Custom SC', 'webinar-ignition' ) === wi_admin_registration_page_type_label( $pid, $campaign_id ) ) {
					$has_custom_sc = true;
					break;
				}
			}
		}

		$custom_sc_suffix = $has_custom_sc ? ' + ' . __( 'Custom SC', 'webinar-ignition' ) : '';

		if ( 'gb' === $type ) {
			return __( 'GB', 'webinar-ignition' ) . $custom_sc_suffix;
		}

		// HC campaign (Auslaufmodell — no HCR).
		return __( 'HC', 'webinar-ignition' ) . $custom_sc_suffix;
	}
}

if ( ! function_exists( 'wi_campaign_data_links_post_id' ) ) {
	/**
	 * @param object $data Campaign option object.
	 * @param int    $post_id Page ID.
	 * @return bool
	 */
	function wi_campaign_data_links_post_id( $data, $post_id ) {
		return in_array( (int) $post_id, wi_campaign_data_collect_linked_page_ids( $data ), true );
	}
}

if ( ! function_exists( 'wi_lookup_campaign_id_for_registration_page' ) ) {
	/**
	 * Find the campaign id that lists this page as a registration target (default or custom slots).
	 *
	 * @param int $post_id Page ID.
	 * @return int 0 if not listed.
	 */
	function wi_lookup_campaign_id_for_registration_page( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return 0;
		}
		global $wpdb;
		$rows = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'webinarignition_campaign_%'"
		);
		foreach ( $rows as $option_name ) {
			$data = get_option( $option_name );
			if ( is_array( $data ) ) {
				$data = json_decode( wp_json_encode( $data ), false );
			}
			if ( ! is_object( $data ) ) {
				continue;
			}
			$cid = isset( $data->id ) ? (int) $data->id : (int) str_replace( 'webinarignition_campaign_', '', $option_name );
			if ( $cid <= 0 ) {
				continue;
			}
			$reg_ids = function_exists( 'wi_campaign_registration_linked_page_ids' )
				? wi_campaign_registration_linked_page_ids( $data )
				: array();
			if ( in_array( $post_id, $reg_ids, true ) ) {
				return $cid;
			}
		}
		return 0;
	}
}

if ( ! function_exists( 'wi_sync_webinar_id_meta_for_linked_registration_page' ) ) {
	/**
	 * If a Page is listed on a campaign as registration (default, custom_registration_page[], or
	 * custom_registration_pages[] slots) but is missing webinarignitionx_webinar_id, set it once so
	 * template_include and orphan guards work.
	 * Mirrors wi_auto_classify_registration_pages() meta write for sites that never re-saved the campaign.
	 *
	 * @param int $post_id Singular page ID.
	 * @return void
	 */
	function wi_sync_webinar_id_meta_for_linked_registration_page( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 || get_post_type( $post_id ) !== 'page' ) {
			return;
		}
		if ( '' !== (string) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true ) ) {
			return;
		}
		$ty = get_post_meta( $post_id, 'webinarignition_thank_you_page', true );
		if ( 'yes' === (string) $ty || '1' === (string) $ty || 1 === (int) $ty ) {
			return;
		}
		$cid = function_exists( 'wi_lookup_campaign_id_for_registration_page' )
			? wi_lookup_campaign_id_for_registration_page( $post_id )
			: 0;
		if ( $cid <= 0 ) {
			return;
		}
		update_post_meta( $post_id, 'webinarignitionx_webinar_id', $cid );
		clean_post_cache( $post_id );
		if ( function_exists( 'wi_auto_classify_registration_pages' ) ) {
			wi_auto_classify_registration_pages( $cid );
		}
		if ( function_exists( 'wi_invalidate_fallback_no_sc_cache' ) ) {
			wi_invalidate_fallback_no_sc_cache();
		} else {
			delete_transient( 'wi_fallback_pages_no_sc' );
		}
	}
}

if ( ! function_exists( 'wi_post_is_linked_wi_campaign_page' ) ) {
	/**
	 * True if this page is registered on a campaign (registration, TY, custom live room, countdown, replay, wizard slots, …).
	 *
	 * @param int   $post_id    Page ID.
	 * @param int[] $candidates Campaign IDs referenced in content (e.g. from wi_webinar_block).
	 * @return bool
	 */
	function wi_post_is_linked_wi_campaign_page( $post_id, array $candidates = array() ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return false;
		}
		$gb_room_cid = (int) get_post_meta( $post_id, '_wi_gb_modern_room_edit_page', true );
		if ( $gb_room_cid > 0 && ( empty( $candidates ) || in_array( $gb_room_cid, $candidates, true ) ) ) {
			return true;
		}
		if ( '1' === (string) get_post_meta( $post_id, '_wi_high_capacity_gb_room', true ) ) {
			$hcr_cid = (int) get_post_meta( $post_id, '_wi_high_capacity_gb_campaign_id', true );
			if ( $hcr_cid < 1 ) {
				$hcr_cid = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
			}
			if ( $hcr_cid > 0 && ( empty( $candidates ) || in_array( $hcr_cid, $candidates, true ) ) ) {
				return true;
			}
		}
		global $wpdb;
		$rows = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'webinarignition_campaign_%'"
		);
		foreach ( $rows as $option_name ) {
			$data = get_option( $option_name );
			if ( is_array( $data ) ) {
				$data = json_decode( wp_json_encode( $data ), false );
			}
			if ( ! is_object( $data ) ) {
				continue;
			}
			$cid = isset( $data->id ) ? (int) $data->id : (int) str_replace( 'webinarignition_campaign_', '', $option_name );
			if ( ! empty( $candidates ) && ! in_array( $cid, $candidates, true ) ) {
				continue;
			}
			if ( wi_campaign_data_links_post_id( $data, $post_id ) ) {
				return true;
			}
			if ( function_exists( 'wi_post_is_linked_thankyou_for_campaign' ) && wi_post_is_linked_thankyou_for_campaign( $post_id, $data ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_collect_campaign_ids_from_post_content' ) ) {
	/**
	 * Campaign IDs referenced by [wi_webinar_block id="…"] in content.
	 *
	 * @param string $raw post_content.
	 * @return int[]
	 */
	function wi_collect_campaign_ids_from_post_content( $raw ) {
		$raw = (string) $raw;
		$ids = array();
		if ( preg_match_all( '/\[wi_webinar_block\b([^\]]+)\]/', $raw, $matches ) ) {
			foreach ( $matches[1] as $attrs ) {
				if ( preg_match( '/\bid=["\']?(\d+)["\']?/i', $attrs, $m ) ) {
					$ids[] = (int) $m[1];
				}
			}
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}
}

if ( ! function_exists( 'webinarignition_stylesheet_slug_matches_theme_token' ) ) {
	/**
	 * @param string $haystack Lowercase sanitize_key stylesheet or template slug.
	 * @param string $needle   Lowercase theme token (e.g. astra, hello-elementor).
	 * @return bool
	 */
	function webinarignition_stylesheet_slug_matches_theme_token( $haystack, $needle ) {
		$haystack = (string) $haystack;
		$needle   = (string) $needle;
		if ( '' === $haystack || '' === $needle ) {
			return false;
		}
		if ( $haystack === $needle ) {
			return true;
		}
		// Child themes: astra-child, hello-elementor-child, …
		if ( strlen( $haystack ) > strlen( $needle ) && 0 === strpos( $haystack, $needle . '-' ) ) {
			return true;
		}

		return false;
	}
}

if ( ! function_exists( 'webinarignition_is_wi_registration_page_template_meta_value' ) ) {
	/**
	 * True when _wp_page_template points at WI's registration / shared funnel page template.
	 *
	 * @param mixed $value Post meta raw value.
	 * @return bool
	 */
	function webinarignition_is_wi_registration_page_template_meta_value( $value ) {
		$value = (string) $value;
		if ( '' === $value || 'default' === $value ) {
			return false;
		}
		if ( 'page-webinar-registration.php' === $value ) {
			return true;
		}
		if ( 'page-webinar-registration' === $value || 'templates/page-webinar-registration.html' === $value ) {
			return true;
		}
		if ( preg_match( '/^[^\/]+\/\/page-webinar-registration$/', $value ) ) {
			return true;
		}

		return false !== strpos( $value, 'page-webinar-registration' );
	}
}

if ( ! function_exists( 'webinarignition_get_page_template_offer_denylist_tokens' ) ) {
	/**
	 * Theme slug tokens for which WI should not push Site Editor / page-template affordances that assume native TT25.
	 *
	 * @return string[]
	 */
	function webinarignition_get_page_template_offer_denylist_tokens() {
		return apply_filters(
			'webinarignition_page_template_offer_denylist',
			array(
				'astra',
				'hello-elementor',
				'oceanwp',
				'neve',
				'generatepress',
				'colormag',
				'customify',
			)
		);
	}
}

if ( ! function_exists( 'webinarignition_wi_site_editor_canvas_fab_disabled_for_storefront_theme' ) ) {
	/**
	 * True when the site's saved stylesheet/template (DB, not runtime TT25 filters) matches the page-template denylist.
	 * Used to hide the Site Editor “eye” FAB: the canvas URL targets TT25 while the storefront is Astra etc., which
	 * yields “You attempted to edit an item that doesn't exist” in wp-admin.
	 *
	 * @return bool
	 */
	function webinarignition_wi_site_editor_canvas_fab_disabled_for_storefront_theme() {
		global $wpdb;
		if ( ! is_object( $wpdb ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- bypass filtered get_stylesheet() during TT25 bridge.
		$raw_ss = strtolower( sanitize_key( (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", 'stylesheet' ) ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$raw_tpl = strtolower( sanitize_key( (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", 'template' ) ) ) );

		foreach ( (array) webinarignition_get_page_template_offer_denylist_tokens() as $token ) {
			$token = strtolower( sanitize_key( (string) $token ) );
			if ( '' === $token ) {
				continue;
			}
			foreach ( array( $raw_ss, $raw_tpl ) as $s ) {
				if ( webinarignition_stylesheet_slug_matches_theme_token( $s, $token ) ) {
					return true;
				}
			}
		}

		return false;
	}
}

if ( ! function_exists( 'webinarignition_page_template_offer_denied_for_active_theme' ) ) {
	/**
	 * Themes where the WI “Webinar Registration” page template must not appear in the Page template UI.
	 * The file is often unusable or confusing with page-builder-first / classic shells; the funnel can still
	 * use plugin template + TT25 swap on the frontend for classic_no_gb.
	 *
	 * Block themes always return false (denylist does not apply).
	 *
	 * @return bool True = do not register the template in theme_page_templates / do not auto-assign meta.
	 */
	function webinarignition_page_template_offer_denied_for_active_theme() {
		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			return false;
		}
		$stylesheet = strtolower( sanitize_key( (string) get_stylesheet() ) );
		$template   = strtolower( sanitize_key( (string) get_template() ) );
		$deny       = webinarignition_get_page_template_offer_denylist_tokens();
		foreach ( (array) $deny as $token ) {
			$token = strtolower( sanitize_key( (string) $token ) );
			if ( '' === $token ) {
				continue;
			}
			foreach ( array( $stylesheet, $template ) as $s ) {
				if ( webinarignition_stylesheet_slug_matches_theme_token( $s, $token ) ) {
					return true;
				}
			}
		}

		return false;
	}
}
