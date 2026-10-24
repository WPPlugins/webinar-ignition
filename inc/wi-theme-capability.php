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
	 * @param int  $campaign_id Campaign id.
	 * @param bool $persist     Whether to persist the classified type on first read.
	 *                          Default true keeps every existing caller unchanged. Read-only
	 *                          callers (e.g. the export payload used by the wi_export_campaign
	 *                          read-tool) pass false so a read never writes (§29).
	 * @return string 'hc'|'gb'
	 */
	function wi_get_campaign_type( $campaign_id, $persist = true ) {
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
				if ( $persist && ( $has_export_marker || $has_gb_slots || ( 'gb' === $stored && 'hc' === $classified ) ) ) {
					wi_set_campaign_type( $campaign_id, $classified );
					$GLOBALS[ $wi_ct_cache_key ][ $campaign_id ] = $classified;
					return $classified;
				}
			}
			$GLOBALS[ $wi_ct_cache_key ][ $campaign_id ] = $stored;
			return $stored;
		}
		$type = wi_classify_campaign_type( $campaign_id );
		// #A1361: this read used to persist unconditionally, so reading the type of a campaign that
		// does not exist CREATED a permanent option for it. That resurrected the option the delete
		// path had just removed: webinarignition_delete_campaign_callback() deletes
		// wi_campaign_type_{id} and only afterwards wp_delete_post()s the registration and thank-you
		// pages, whose hooks read the type again — so every delete left one orphan behind. Measured
		// on staging 2026-07-30: 22 wi_campaign_type_* options for ids with no row, and a real
		// delete of campaign #255 through admin-ajax removed the row, all six posts, the campaign
		// option and the hash map, yet wi_campaign_type_255 was back. Classify as before, but do not
		// write for an id that has no campaign. Existence is checked the same way #A1355 does it.
		$campaign_missing = class_exists( 'WebinarignitionManager' )
			&& ! is_object( WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id ) );
		if ( ! $campaign_missing && $persist ) {
			wi_set_campaign_type( $campaign_id, $type );
		}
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
	 * @param int  $webinar_id Campaign id.
	 * @param bool $persist    Pass-through to wi_get_campaign_type() (default true).
	 * @return bool
	 */
	function wi_campaign_uses_hc_bootstrap( $webinar_id, $persist = true ) {
		$webinar_id = (int) $webinar_id;
		if ( $webinar_id <= 0 ) {
			return false;
		}
		return 'hc' === wi_get_campaign_type( $webinar_id, $persist );
	}
}

if ( ! function_exists( 'wi_campaign_is_hc' ) ) {
	/**
	 * Alias kept for compatibility: same semantic as wi_campaign_uses_hc_bootstrap.
	 * Used by admin notice / missing-shortcode warnings.
	 *
	 * @param int  $campaign_id WebinarIgnition campaign id.
	 * @param bool $persist     Pass-through to wi_get_campaign_type() (default true).
	 * @return bool
	 */
	function wi_campaign_is_hc( $campaign_id, $persist = true ) {
		return wi_campaign_uses_hc_bootstrap( (int) $campaign_id, $persist );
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
		// #Builder-Escape: decode builder-escaped quotes first.
		if ( function_exists( 'wi_normalize_shortcode_quotes' ) ) {
			$raw = wi_normalize_shortcode_quotes( $raw );
		}
		if ( preg_match( '/\[\s*webinarignition_ty_countdown\b/i', $raw ) ) {
			return true;
		}
		if ( preg_match( '/\[\s*wi_webinar_block\b.*?\bblock=\\\\?["\'](?:reg_optin_section|reg_optin_form|reg_optin_form_compact|ty_countdown)\\\\?["\']/is', $raw ) ) {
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

		// #TEMPO-LADELAST 12: this runs from 8 call sites (asset guard, thank-you routing,
		// participant access, router dispatch, this file, wi-frontend-functions.php x2, builder
		// panel) and, unmemoized, re-ran the SQL scan over every campaign option for each one on
		// the same request. Cache per post id for the rest of the request; the cache is flushed
		// below whenever a webinarignition_campaign_* option is written so a save-then-read in the
		// same request still sees fresh data.
		if ( ! isset( $GLOBALS['wi_reg_page_campaign_lookup_cache'] ) || ! is_array( $GLOBALS['wi_reg_page_campaign_lookup_cache'] ) ) {
			$GLOBALS['wi_reg_page_campaign_lookup_cache'] = array();
		}
		if ( array_key_exists( $post_id, $GLOBALS['wi_reg_page_campaign_lookup_cache'] ) ) {
			return $GLOBALS['wi_reg_page_campaign_lookup_cache'][ $post_id ];
		}

		global $wpdb;
		$rows = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'webinarignition_campaign_%'"
		);
		$found_cid = 0;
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
				$found_cid = $cid;
				break;
			}
		}

		$GLOBALS['wi_reg_page_campaign_lookup_cache'][ $post_id ] = $found_cid;
		return $found_cid;
	}
}

if ( ! function_exists( 'wi_reg_page_campaign_lookup_cache_flush' ) ) {
	/**
	 * Invalidate the per-request wi_lookup_campaign_id_for_registration_page() cache whenever a
	 * campaign option is written, so a write-then-read within the same request sees fresh data.
	 *
	 * @param string $option_name Option name from the updated_option/added_option/deleted_option hooks.
	 * @return void
	 */
	function wi_reg_page_campaign_lookup_cache_flush( $option_name ) {
		if ( 0 === strpos( (string) $option_name, 'webinarignition_campaign_' ) ) {
			$GLOBALS['wi_reg_page_campaign_lookup_cache'] = array();
		}
	}
}
add_action( 'updated_option', 'wi_reg_page_campaign_lookup_cache_flush' );
add_action( 'added_option', 'wi_reg_page_campaign_lookup_cache_flush' );
add_action( 'deleted_option', 'wi_reg_page_campaign_lookup_cache_flush' );
add_action( 'deleted_option', 'wi_fse_maybe_restore_tt25_text_role_on_reset' );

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
			if ( function_exists( 'wi_page_is_expected_secondary_thankyou_for_campaign' ) && wi_page_is_expected_secondary_thankyou_for_campaign( $post_id, $cid ) ) {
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
		// #Builder-Escape: decode builder-escaped quotes first.
		if ( function_exists( 'wi_normalize_shortcode_quotes' ) ) {
			$raw = wi_normalize_shortcode_quotes( $raw );
		}
		if ( preg_match_all( '/\[wi_webinar_block\b([^\]]+)\]/', $raw, $matches ) ) {
			foreach ( $matches[1] as $attrs ) {
				if ( preg_match( '/\bid=\\\\?["\']?(\d+)\\\\?["\']?/i', $attrs, $m ) ) {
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
	 * Theme denylist for the WI “Webinar Registration” page template — permanently retired (always false).
	 *
	 * Tobias 2026-09-13: the GB template “Landing Page & Webinar” must be offered, selectable, savable and
	 * renderable as a landing page (no theme header/footer) on EVERY theme and in EVERY page builder. The
	 * previous behaviour returned true for page-builder-first / classic shells (hello-elementor, astra,
	 * oceanwp, neve, generatepress, colormag, customify). That broke REST saves: WP-Core
	 * WP_REST_Posts_Controller::check_template() validates against wp_get_theme()->get_page_templates(),
	 * so withholding the template from theme_page_templates made “template” an invalid REST parameter.
	 *
	 * Always false is safe: webinarignition_add_template_to_list() only injects the entry for WI funnel
	 * pages (post has webinarignitionx_webinar_id, or a wizard/SC marker: _wi_page_builder_editor_choice /
	 * _wi_standalone_registration_wizard / _wi_page_mode). A generic page never sees a confusing template.
	 *
	 * The function name and signature stay for backward compatibility (6 existing callers).
	 * The denylist tokens themselves remain for the Site Editor FAB (see
	 * webinarignition_get_page_template_offer_denylist_tokens() and
	 * webinarignition_wi_site_editor_canvas_fab_disabled_for_storefront_theme()).
	 *
	 * @return bool Always false: never deny the template offer for the active theme.
	 */
	function webinarignition_page_template_offer_denied_for_active_theme() {
		return false;
	}
}

if ( ! function_exists( 'wi_list_active_page_builders' ) ) {
	/**
	 * Active third-party page builder plugin ids. Same plugin paths as wi_site_has_third_party_page_builder()
	 * in wi-builder-context.php.
	 *
	 * @return string[] Ids like elementor, thrive, oxygen, wpbakery, beaver, divi, bricks, breakdance, optimizepress.
	 */
	function wi_list_active_page_builders() {
		static $cached = null;
		if ( null !== $cached ) {
			return $cached;
		}
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$plugins = array(
			'elementor'  => array( 'elementor/elementor.php' ),
			'divi'       => array( 'divi-builder/divi-builder.php' ),
			'wpbakery'   => array( 'js_composer/js_composer.php' ),
			'beaver'     => array( 'beaver-builder-lite-version/fl-builder.php', 'beaver-builder/fl-builder.php' ),
			'thrive'     => array( 'thrive-visual-editor/thrive-visual-editor.php' ),
			'oxygen'     => array( 'oxygen/functions.php' ),
			'breakdance' => array( 'breakdance/plugin.php' ),
			'bricks'     => array( 'bricks/bricks.php' ),
		);
		$active = array();
		foreach ( $plugins as $id => $plugin_paths ) {
			foreach ( $plugin_paths as $plugin_path ) {
				if ( is_plugin_active( $plugin_path ) ) {
					$active[] = $id;
					break;
				}
			}
		}
		// OptimizePress 3 has no fixed plugin-file slug across installs; detect via its bootstrap class.
		if ( class_exists( 'OPBuilder\Providers\BuilderBootstrap' ) ) {
			$active[] = 'optimizepress';
		}
		$cached = $active;
		return $cached;
	}
}

if ( ! function_exists( 'wi_create_preflight_capabilities' ) ) {
	/**
	 * Create-flow preflight: theme rendering mode, active builders, and recommended/grayed registration
	 * page output modes for the create UI mode picker.
	 *
	 * @return array {
	 *     @type string $theme_mode             'fse'|'classic_gb'|'classic_no_gb'.
	 *     @type bool   $template_offer_allowed Whether the GB landing page template can be offered.
	 *     @type array  $active_builders        Ids from wi_list_active_page_builders().
	 *     @type string $recommended_mode       One of wi_mode_full_gb|wi_mode_gb_landing|wi_mode_page_builder.
	 *     @type array  $grayed_modes           List of { mode, reason } for disabled modes.
	 *     @type array  $modes                  Map mode => { label, description, minutes, difficulty, recommended, disabled, reason }.
	 * }
	 */
	function wi_create_preflight_capabilities() {
		$theme_mode             = function_exists( 'wi_theme_can_render_gb_content' ) ? wi_theme_can_render_gb_content() : 'classic_no_gb';
		$template_offer_allowed = function_exists( 'webinarignition_page_template_offer_denied_for_active_theme' )
			? ! webinarignition_page_template_offer_denied_for_active_theme()
			: true;
		$active_builders = function_exists( 'wi_list_active_page_builders' ) ? wi_list_active_page_builders() : array();

		$reason_builder_active = __( 'Fine in the WordPress block editor. Do not open these WI pages in your page builder.', 'webinar-ignition' );
		$reason_no_builder     = __( 'No page builder is active on this site.', 'webinar-ignition' );
		$reason_no_landing_tpl = __( 'Your active theme does not support the Gutenberg landing template.', 'webinar-ignition' );

		// Informational notes only (#A1086): never lock modes. Host picks after reading pros/cons.
		$mode_notes = array();

		if ( ! empty( $active_builders ) ) {
			$recommended_mode = 'wi_mode_page_builder';
			$mode_notes['wi_mode_full_gb']    = $reason_builder_active;
			$mode_notes['wi_mode_gb_landing'] = $reason_builder_active;
		} else {
			// Default: landing template (no theme header/footer) when offered — fastest path to conversion (#A1096).
			$recommended_mode = $template_offer_allowed ? 'wi_mode_gb_landing' : 'wi_mode_full_gb';
			if ( ! $template_offer_allowed ) {
				$mode_notes['wi_mode_gb_landing'] = $reason_no_landing_tpl;
			}
			$mode_notes['wi_mode_page_builder'] = $reason_no_builder;
		}

		$mode_defs = array(
			'wi_mode_full_gb'      => array(
				'label'       => __( 'Full Gutenberg', 'webinar-ignition' ),
				'description' => __( 'AI and WI build your registration page with native Gutenberg blocks. Live in about 5 minutes.', 'webinar-ignition' ),
				'minutes'     => 5,
				'difficulty'  => __( 'Easy', 'webinar-ignition' ),
				'pro'         => __( 'Like WordPress\'s 5-minute install: fastest path, stay in the block editor.', 'webinar-ignition' ),
				'con'         => __( 'Do not open these WI pages in Elementor, Thrive, or other builders.', 'webinar-ignition' ),
			),
			'wi_mode_gb_landing'   => array(
				'label'       => __( 'Gutenberg landing template', 'webinar-ignition' ),
				'description' => __( 'AI content on the dedicated Webinar Registration page template. Live in about 5 minutes.', 'webinar-ignition' ),
				'minutes'     => 5,
				'difficulty'  => __( 'Easy', 'webinar-ignition' ),
				'pro'         => __( 'No theme header or footer. Fewer distractions, faster conversions. Still ~5 minutes.', 'webinar-ignition' ),
				'con'         => __( 'Same rule: edit in Gutenberg only, not in your page builder.', 'webinar-ignition' ),
			),
			'wi_mode_page_builder' => array(
				'label'       => __( 'Page builder', 'webinar-ignition' ),
				'description' => __( 'WI hands the registration page off to your active page builder. Faster if you pick a page you already have.', 'webinar-ignition' ),
				'minutes'     => 15,
				'difficulty'  => __( 'Medium', 'webinar-ignition' ),
				'pro'         => __( 'Best when you already have a landing page or prefer Elementor, Thrive, WPBakery, …', 'webinar-ignition' ),
				'con'         => __( 'More steps if you build the page from scratch (~15 min).', 'webinar-ignition' ),
			),
		);

		$modes = array();
		foreach ( $mode_defs as $mode_key => $def ) {
			$modes[ $mode_key ] = array(
				'label'       => $def['label'],
				'description' => $def['description'],
				'minutes'     => isset( $def['minutes'] ) ? (int) $def['minutes'] : 0,
				'difficulty'  => isset( $def['difficulty'] ) ? $def['difficulty'] : '',
				'pro'         => isset( $def['pro'] ) ? $def['pro'] : '',
				'con'         => isset( $def['con'] ) ? $def['con'] : '',
				'recommended' => ( $mode_key === $recommended_mode ),
				'disabled'    => false,
				'reason'      => isset( $mode_notes[ $mode_key ] ) ? $mode_notes[ $mode_key ] : '',
			);
		}

		// Backward-compatible key for older UI: notes, not locks.
		$grayed_modes = array();
		foreach ( $mode_notes as $mode_key => $reason ) {
			$grayed_modes[] = array(
				'mode'   => $mode_key,
				'reason' => $reason,
			);
		}

		return array(
			'theme_mode'             => $theme_mode,
			'template_offer_allowed' => $template_offer_allowed,
			'active_builders'        => $active_builders,
			'recommended_mode'       => $recommended_mode,
			'grayed_modes'           => $grayed_modes,
			'modes'                  => $modes,
		);
	}
}

if ( ! function_exists( 'wi_fse_get_suggested_color_roles' ) ) {
	/**
	 * Suggested colour roles for the create-flow confirm strip (#A1079).
	 * Prefers the resolved FSE bridge colours (WebinarIgnition_Theme_Manager); falls back to
	 * a direct Site Editor palette read + black/white when that bridge has no data yet.
	 *
	 * @return array{background:string,text:string,button_fill:string,button_text:string}
	 */
	function wi_fse_get_suggested_color_roles() {
		if ( class_exists( 'WebinarIgnition_Theme_Manager' ) && is_callable( array( 'WebinarIgnition_Theme_Manager', 'get_wi_color_vars_cached' ) ) ) {
			$vars = WebinarIgnition_Theme_Manager::get_wi_color_vars_cached();
			if ( is_array( $vars ) && ! empty( $vars['cta_fill'] ) ) {
				$background  = sanitize_hex_color( (string) ( $vars['surface'] ?? '' ) );
				$text        = sanitize_hex_color( (string) ( $vars['neutral'] ?? '' ) );
				$button_fill = sanitize_hex_color( (string) $vars['cta_fill'] );
				$button_text = sanitize_hex_color( (string) ( $vars['cta_text'] ?? '' ) );
				return array(
					'background'  => $background ? $background : '#ffffff',
					'text'        => $text ? $text : '#000000',
					'button_fill' => $button_fill ? $button_fill : '#000000',
					'button_text' => $button_text ? $button_text : '#ffffff',
				);
			}
		}

		$background = '';
		$text       = '';
		$button     = '';
		if ( function_exists( 'wp_get_global_settings' ) ) {
			$settings    = wp_get_global_settings();
			$slug_to_hex = array();
			// Custom (user / Site Editor / wi_update_colors writes) wins over theme,
			// exactly like WP core resolves palette colours. Old order (theme last)
			// let a theme preset hide the very custom value wi_update_colors writes.
			foreach ( array( 'default', 'theme', 'custom' ) as $origin ) {
				$pal = $settings['color']['palette'][ $origin ] ?? array();
				foreach ( (array) $pal as $item ) {
					if ( isset( $item['slug'], $item['color'] ) ) {
						$slug_to_hex[ $item['slug'] ] = (string) $item['color'];
					}
				}
			}
			foreach ( array( 'base', 'background' ) as $try ) {
				if ( ! empty( $slug_to_hex[ $try ] ) ) {
					$background = $slug_to_hex[ $try ];
					break;
				}
			}
			foreach ( array( 'contrast', 'foreground' ) as $try ) {
				if ( ! empty( $slug_to_hex[ $try ] ) ) {
					$text = $slug_to_hex[ $try ];
					break;
				}
			}
			foreach ( array( 'primary', 'accent', 'accent-1' ) as $try ) {
				if ( ! empty( $slug_to_hex[ $try ] ) ) {
					$button = $slug_to_hex[ $try ];
					break;
				}
			}
		}

		$background  = sanitize_hex_color( $background );
		$text        = sanitize_hex_color( $text );
		$button_fill = sanitize_hex_color( $button );

		return array(
			'background'  => $background ? $background : '#ffffff',
			'text'        => $text ? $text : '#000000',
			'button_fill' => $button_fill ? $button_fill : '#000000',
			'button_text' => '#ffffff',
		);
	}
}

if ( ! function_exists( 'wi_fse_get_live_editor_color_roles' ) ) {
	/**
	 * Live Site Editor colours for Create preview Before (#A1095).
	 * Never applies wi_fse_confirmed_colors so hosts still see the current theme problem.
	 *
	 * @return array{background:string,text:string,button_fill:string,button_text:string,heading?:string}
	 */
	function wi_fse_get_live_editor_color_roles() {
		$cached = get_option( 'wi_fse_active_color_vars_v1', null );
		if ( is_array( $cached ) && ! empty( $cached['cta_fill'] ) ) {
			$background  = sanitize_hex_color( (string) ( $cached['surface'] ?? '' ) );
			$text        = sanitize_hex_color( (string) ( $cached['neutral'] ?? '' ) );
			if ( ! $text ) {
				$text = sanitize_hex_color( (string) ( $cached['foreground'] ?? '' ) );
			}
			$button_fill = sanitize_hex_color( (string) $cached['cta_fill'] );
			$button_text = sanitize_hex_color( (string) ( $cached['cta_text'] ?? '' ) );
			$heading     = sanitize_hex_color( (string) ( $cached['heading_text'] ?? '' ) );
			if ( ! $heading ) {
				$heading = sanitize_hex_color( (string) ( $cached['primary'] ?? '' ) );
			}
			return array(
				'background'  => $background ? $background : '#ffffff',
				'text'        => $text ? $text : '#000000',
				'button_fill' => $button_fill ? $button_fill : '#32373c',
				'button_text' => $button_text ? $button_text : '#ffffff',
				'heading'     => $heading ? $heading : ( $text ? $text : '#000000' ),
			);
		}
		$fallback = function_exists( 'wi_fse_get_suggested_color_roles' ) ? wi_fse_get_suggested_color_roles() : array();
		$fallback['heading'] = isset( $fallback['text'] ) ? $fallback['text'] : '#000000';
		return $fallback;
	}
}

if ( ! function_exists( 'wi_fse_get_confirmed_colors' ) ) {
	/**
	 * Admin-confirmed colour roles from a prior "These are my colors" click (#A1079).
	 *
	 * @return array<string,string>|null
	 */
	function wi_fse_get_confirmed_colors() {
		$stored = get_option( 'wi_fse_confirmed_colors', null );
		if ( ! is_array( $stored ) || empty( $stored['confirmed'] ) ) {
			return null;
		}
		$roles = array();
		foreach ( array( 'background', 'text', 'button_fill', 'button_text' ) as $role ) {
			if ( empty( $stored[ $role ] ) ) {
				continue;
			}
			$hex = sanitize_hex_color( (string) $stored[ $role ] );
			if ( $hex ) {
				$roles[ $role ] = $hex;
			}
		}
		return empty( $roles ) ? null : $roles;
	}
}

if ( ! function_exists( 'wi_fse_save_confirmed_colors' ) ) {
	/**
	 * Persist admin-confirmed colour roles (#A1079).
	 *
	 * @param array $roles background/text/button_fill/button_text hex values.
	 * @return bool
	 */
	function wi_fse_save_confirmed_colors( $roles ) {
		if ( ! is_array( $roles ) ) {
			return false;
		}
		$entry   = array(
			'confirmed' => 1,
			'updated'   => time(),
		);
		$has_any = false;
		foreach ( array( 'background', 'text', 'button_fill', 'button_text' ) as $role ) {
			if ( empty( $roles[ $role ] ) ) {
				continue;
			}
			$hex = sanitize_hex_color( (string) $roles[ $role ] );
			if ( $hex ) {
				$entry[ $role ] = $hex;
				$has_any        = true;
			}
		}
		if ( ! $has_any ) {
			return false;
		}
		return (bool) update_option( 'wi_fse_confirmed_colors', $entry, false );
	}
}

if ( ! function_exists( 'wi_fse_apply_confirmed_color_overrides' ) ) {
	/**
	 * Overlay admin-confirmed colours (#A1079) onto FSE bridge colour vars
	 * (surface/neutral/cta_fill/cta_text keys from get_wi_color_vars_cached()).
	 *
	 * @param array $vars Colour vars keyed by surface/neutral/cta_fill/cta_text.
	 * @return array
	 */
	function wi_fse_apply_confirmed_color_overrides( $vars ) {
		if ( ! is_array( $vars ) ) {
			return $vars;
		}
		$confirmed = wi_fse_get_confirmed_colors();
		if ( ! is_array( $confirmed ) ) {
			return $vars;
		}
		$map = array(
			'background'  => 'surface',
			'text'        => 'neutral',
			'button_fill' => 'cta_fill',
			'button_text' => 'cta_text',
		);
		foreach ( $map as $role => $key ) {
			if ( ! empty( $confirmed[ $role ] ) ) {
				$vars[ $key ] = $confirmed[ $role ];
			}
		}
		// Die bestätigten Farben sind AUSDRÜCKLICH gewählt (der Host hat den Hex-Wert selbst
		// gesetzt) — sie müssen wie eine explizite Site-Editor-Auswahl geehrt werden, nicht vom
		// AA-Safety-Wächter still neu berechnet werden. Sonst würde z. B. weißer Button-Text auf
		// Terrakotta gegen ein hartes Schwarz getauscht, und der Agent kann die Farbe nicht setzen.
		if ( ! empty( $confirmed['button_text'] ) ) {
			$vars['cta_text_explicit'] = true;
		}
		if ( ! empty( $confirmed['text'] ) ) {
			$vars['neutral_explicit'] = true;
		}
		return $vars;
	}
}

/*
 * #Farben-global (2026-09-07, Weg B Phase 1): Ein Farb-Pack wird IMMER install-weit geschrieben
 * (Rollen-Sink + E-Mail-Optionen, unter jedem Theme). NUR wenn das aktive Theme Twenty Twenty-Five
 * ist, wird es zusaetzlich in die Custom-Palette des TT25-global-styles-Posts gespiegelt, damit
 * Site-Editor und preset-basierte Bloecke dieselben Farben zeigen. Einzelseiten-CSS wird dabei
 * nie angefasst — es wird nur erkannt und gemeldet (wi_fse_detect_reg_page_color_overrides).
 */

if ( ! function_exists( 'wi_fse_email_color_option_map' ) ) {
	/**
	 * Rollen → E-Mail-Farboptionen (#Farben-global). Derselbe Map, den der Kernel bisher in
	 * wi_update_colors trug — hier zentralisiert, damit Rollen-Sink, Palette-Spiegel und Kernel
	 * exakt dieselben Optionen schreiben (eine Quelle statt zwei).
	 *
	 * @return array<string,string[]>
	 */
	function wi_fse_email_color_option_map() {
		return array(
			'background'  => array( 'webinarignition_email_background_color', 'webinarignition_email_body_background_color' ),
			'text'        => array( 'webinarignition_email_text_color' ),
			'button_fill' => array( 'webinarignition_heading_background_color' ),
			'button_text' => array( 'webinarignition_heading_text_color' ),
		);
	}
}

if ( ! function_exists( 'wi_fse_write_email_color_options' ) ) {
	/**
	 * E-Mail-Vorlagen einfärben (#Farben-global): separate Optionen, aber dieselbe Farbwahl des
	 * Hosts — Heading-Hintergrund ist der Button in der Live-Vorschau.
	 *
	 * @param array $roles Bereits sanitized Rollen (background/text/button_fill/button_text).
	 * @return void
	 */
	function wi_fse_write_email_color_options( $roles ) {
		if ( ! is_array( $roles ) ) {
			return;
		}
		$map = function_exists( 'wi_fse_email_color_option_map' ) ? wi_fse_email_color_option_map() : array();
		foreach ( $roles as $role => $hex ) {
			if ( ! isset( $map[ $role ] ) ) {
				continue;
			}
			$clean = sanitize_hex_color( (string) $hex );
			if ( ! $clean ) {
				continue;
			}
			foreach ( $map[ $role ] as $option_key ) {
				update_option( $option_key, $clean );
			}
		}
	}
}

if ( ! function_exists( 'wi_fse_tt25_palette_is_active_theme' ) ) {
	/**
	 * Gate für den Palette-Spiegel (#Farben-global): aktiv = Twenty Twenty-Five (bzw. ein Child,
	 * dessen Parent TT25 ist). Identische Pruefung wie
	 * WebinarIgnition_Theme_Manager::is_active_theme_twenty_twenty_five(), lauffaehig auch ohne
	 * dass die Theme-Manager-Klasse in diesem Request geladen ist.
	 *
	 * @return bool
	 */
	function wi_fse_tt25_palette_is_active_theme() {
		if ( class_exists( 'WebinarIgnition_Theme_Manager' ) && is_callable( array( 'WebinarIgnition_Theme_Manager', 'is_active_theme_twenty_twenty_five' ) ) ) {
			return (bool) WebinarIgnition_Theme_Manager::is_active_theme_twenty_twenty_five();
		}
		if ( function_exists( 'wp_get_theme' ) ) {
			$theme = wp_get_theme();
			return $theme && 'twentytwentyfive' === $theme->get_template();
		}
		return false;
	}
}

if ( ! function_exists( 'wi_fse_tt25_global_styles_post' ) ) {
	/**
	 * Der wp_global_styles-Post, in dem die TT25-Custom-Palette lebt (#Farben-global).
	 *
	 * @return \WP_Post|null
	 */
	function wi_fse_tt25_global_styles_post() {
		if ( ! function_exists( 'get_posts' ) ) {
			return null;
		}
		$posts = get_posts(
			array(
				'post_type'              => 'wp_global_styles',
				'post_status'            => 'publish',
				'name'                   => 'wp-global-styles-twentytwentyfive',
				'posts_per_page'         => 1,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		return ( isset( $posts[0] ) && $posts[0] instanceof WP_Post ) ? $posts[0] : null;
	}
}

if ( ! function_exists( 'wi_fse_tt25_button_fill_target_slugs' ) ) {
	/**
	 * Welche Palette-Slugs füttern den Button (#Farben-global)? Aufloesung wie
	 * compute_active_fse_color_values()/der CSS-Bridge sie liest: zuerst der Element-Slug aus
	 * styles.elements.button.color.background ("primary" bzw. "accent-1", je nach Style-Pack),
	 * dann der Kandidaten-Slug, dessen Hex der aktuellen Button-Farbe entspricht; sonst "primary".
	 *
	 * @return string[]
	 */
	function wi_fse_tt25_button_fill_target_slugs() {
		$candidates = array( 'primary', 'contrast', 'accent', 'accent-1' );
		$fallback   = array( 'primary' );
		$token      = '';
		if ( function_exists( 'wp_get_global_styles' ) ) {
			$btn = wp_get_global_styles( array( 'elements', 'button' ) );
			if ( ! empty( $btn['color'] ) && is_array( $btn['color'] ) && ! empty( $btn['color']['background'] ) ) {
				$token = (string) $btn['color']['background'];
			}
		}
		if ( '' !== $token ) {
			$slug = '';
			if ( preg_match( '/var\(\s*--wp--preset--color--([a-z0-9_-]+)\s*\)/i', $token, $m ) ) {
				$slug = $m[1];
			} elseif ( preg_match( '/var:preset\|color\|([a-z0-9_-]+)/i', $token, $m ) ) {
				$slug = $m[1];
			}
			if ( '' !== $slug && in_array( $slug, $candidates, true ) ) {
				return array( $slug );
			}
		}
		// Kein Button-Element-Token: welcher Kandidaten-Slug traegt gerade die Button-Farbe?
		$current = '';
		if ( function_exists( 'wi_fse_get_suggested_color_roles' ) ) {
			$suggested = wi_fse_get_suggested_color_roles();
			$current   = ( is_array( $suggested ) && ! empty( $suggested['button_fill'] ) ) ? (string) $suggested['button_fill'] : '';
		}
		if ( '' !== $current && function_exists( 'wp_get_global_settings' ) ) {
			$settings = wp_get_global_settings();
			$target   = strtolower( (string) $current );
			foreach ( array( 'default', 'custom', 'theme' ) as $origin ) {
				$pal = $settings['color']['palette'][ $origin ] ?? array();
				foreach ( (array) $pal as $item ) {
					if ( empty( $item['slug'] ) || ! in_array( (string) $item['slug'], $candidates, true ) ) {
						continue;
					}
					if ( strtolower( (string) ( $item['color'] ?? '' ) ) === $target ) {
						return array( (string) $item['slug'] );
					}
				}
			}
		}
		return $fallback;
	}
}

if ( ! function_exists( 'wi_fse_pick_button_palette_slug' ) ) {
	/**
	 * Waehlt einen dedizierten, nirgends referenzierten Custom-Slug fuer die Button-Farbe
	 * (#Farben-global). Bevorzugt "wi-cta"; ist er schon mit derselben Farbe belegt, wird er
	 * wiederverwendet, ist er mit anderer Farbe belegt, wird der naechste Kandidat (wi-cta-2,
	 * wi-cta-3, …) probiert; frei -> neu. Geprueft wird gegen die gemergte Palette aller
	 * Origins (default/custom/theme) via wp_get_global_settings().
	 *
	 * @param string $hex Normalisierte Button-Hex-Farbe.
	 * @return string Gewaehlter Slug oder '' bei Fehler.
	 */
	function wi_fse_pick_button_palette_slug( $hex ) {
		$target = strtolower( (string) $hex );
		$taken  = array();
		if ( function_exists( 'wp_get_global_settings' ) ) {
			$settings = wp_get_global_settings();
			foreach ( array( 'default', 'custom', 'theme' ) as $origin ) {
				$pal = isset( $settings['color']['palette'][ $origin ] ) ? $settings['color']['palette'][ $origin ] : array();
				foreach ( (array) $pal as $item ) {
					if ( is_array( $item ) && ! empty( $item['slug'] ) ) {
						$taken[ strtolower( (string) $item['slug'] ) ] = strtolower( (string) ( $item['color'] ?? '' ) );
					}
				}
			}
		}
		$base = 'wi-cta';
		for ( $n = 1; $n <= 50; $n++ ) {
			$slug = ( 1 === $n ) ? $base : $base . '-' . $n;
			$lkey = strtolower( $slug );
			if ( ! array_key_exists( $lkey, $taken ) ) {
				return $slug; // frei -> neu anlegen.
			}
			if ( (string) $taken[ $lkey ] === $target ) {
				return $slug; // gleiche Farbe -> wiederverwenden.
			}
			// andere Farbe -> naechsten Kandidaten probieren.
		}
		return '';
	}
}

if ( ! function_exists( 'wi_fse_button_palette_display_name' ) ) {
	/**
	 * Anzeigename fuer einen dedizierten Button-Slug ("Button", "Button 2", …).
	 *
	 * @param string $slug Palette-Slug.
	 * @return string
	 */
	function wi_fse_button_palette_display_name( $slug ) {
		$slug = (string) $slug;
		if ( 0 === strpos( $slug, 'wi-cta' ) ) {
			$rest = trim( substr( $slug, strlen( 'wi-cta' ) ), '-' );
			return '' === $rest ? 'Button' : 'Button ' . (int) $rest;
		}
		return ucfirst( $slug );
	}
}

if ( ! function_exists( 'wi_fse_color_hex_to_rgb' ) ) {
	function wi_fse_color_hex_to_rgb( $hex ) {
		$hex = sanitize_hex_color( (string) $hex );
		if ( ! $hex ) {
			return array( 0, 0, 0 );
		}
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( strlen( $hex ) < 6 ) {
			return array( 0, 0, 0 );
		}
		return array(
			hexdec( substr( $hex, 0, 2 ) ),
			hexdec( substr( $hex, 2, 2 ) ),
			hexdec( substr( $hex, 4, 2 ) ),
		);
	}
}

if ( ! function_exists( 'wi_fse_color_mix' ) ) {
	function wi_fse_color_mix( $from, $to, $weight ) {
		$w = max( 0.0, min( 1.0, (float) $weight ) );
		$a = wi_fse_color_hex_to_rgb( $from );
		$b = wi_fse_color_hex_to_rgb( $to );
		return sprintf(
			'#%02x%02x%02x',
			(int) round( $a[0] + ( $b[0] - $a[0] ) * $w ),
			(int) round( $a[1] + ( $b[1] - $a[1] ) * $w ),
			(int) round( $a[2] + ( $b[2] - $a[2] ) * $w )
		);
	}
}

if ( ! function_exists( 'wi_fse_color_contrast' ) ) {
	function wi_fse_color_contrast( $a, $b ) {
		if ( function_exists( 'wi_builder_contrast_ratio' ) ) {
			return (float) wi_builder_contrast_ratio( $a, $b );
		}
		return 1.0;
	}
}

if ( ! function_exists( 'wi_fse_color_luminance' ) ) {
	function wi_fse_color_luminance( $hex ) {
		if ( function_exists( 'wi_builder_hex_relative_luminance' ) ) {
			return (float) wi_builder_hex_relative_luminance( $hex );
		}
		return 0.0;
	}
}

if ( ! function_exists( 'wi_fse_derive_offset_surface' ) ) {
	function wi_fse_derive_offset_surface( $base, $ink, $min_ratio = 4.5, $scale = 1.0 ) {
		$base = sanitize_hex_color( (string) $base );
		if ( ! $base ) {
			$base = '#ffffff';
		}
		$ink       = sanitize_hex_color( (string) $ink );
		$light_bg  = wi_fse_color_luminance( $base ) >= 0.5;
		$target    = $light_bg ? '#000000' : '#ffffff';
		$steps     = array( 0.04, 0.07, 0.1, 0.15, 0.22, 0.32, 0.45, 0.65, 1.0 );
		$scale     = max( 1.0, (float) $scale );
		$last      = $base;
		foreach ( $steps as $step ) {
			$cand = wi_fse_color_mix( $base, $target, min( 1.0, $step * $scale ) );
			$last = $cand;
			if ( ! $ink ) {
				return $cand;
			}
			if ( wi_fse_color_contrast( $cand, $ink ) >= $min_ratio ) {
				return $cand;
			}
		}
		if ( $ink ) {
			$white_ok = wi_fse_color_contrast( '#ffffff', $ink ) >= $min_ratio;
			$black_ok = wi_fse_color_contrast( '#000000', $ink ) >= $min_ratio;
			if ( $white_ok && $black_ok ) {
				return $light_bg ? '#000000' : '#ffffff';
			}
			if ( $white_ok ) {
				return '#ffffff';
			}
			if ( $black_ok ) {
				return '#000000';
			}
			return wi_fse_color_contrast( '#ffffff', $ink ) >= wi_fse_color_contrast( '#000000', $ink ) ? '#ffffff' : '#000000';
		}
		return $last;
	}
}

if ( ! function_exists( 'wi_fse_derive_muted_ink' ) ) {
	function wi_fse_derive_muted_ink( $ink, $surfaces, $min_ratio = 4.5 ) {
		$ink     = sanitize_hex_color( (string) $ink );
		$targets = array();
		foreach ( (array) $surfaces as $surface ) {
			$hex = sanitize_hex_color( (string) $surface );
			if ( $hex ) {
				$targets[] = $hex;
			}
		}
		if ( ! $ink ) {
			return '';
		}
		if ( empty( $targets ) ) {
			return $ink;
		}
		$best = $ink;
		for ( $w = 0.5; $w >= 0.02; $w -= 0.02 ) {
			$cand = wi_fse_color_mix( $ink, $targets[0], $w );
			$ok   = true;
			foreach ( $targets as $surface ) {
				if ( wi_fse_color_contrast( $cand, $surface ) < $min_ratio ) {
					$ok = false;
					break;
				}
			}
			if ( $ok ) {
				$best = $cand;
				break;
			}
		}
		return $best;
	}
}

if ( ! function_exists( 'wi_fse_resolve_semantic_color_roles' ) ) {
	function wi_fse_resolve_semantic_color_roles( $roles ) {
		if ( ! is_array( $roles ) ) {
			$roles = array();
		}
		$background  = sanitize_hex_color( (string) ( $roles['background'] ?? '' ) );
		$text        = sanitize_hex_color( (string) ( $roles['text'] ?? '' ) );
		$button_fill = sanitize_hex_color( (string) ( $roles['button_fill'] ?? '' ) );
		$button_text = sanitize_hex_color( (string) ( $roles['button_text'] ?? '' ) );

		if ( ! $background ) {
			$background = '#ffffff';
		}
		if ( ! $text ) {
			$text = wi_fse_color_luminance( $background ) >= 0.5 ? '#1d2327' : '#ffffff';
		}

		$surface     = wi_fse_derive_offset_surface( $background, $text, 4.5, 1.0 );
		$surface_alt = wi_fse_derive_offset_surface( $background, $text, 4.5, 2.0 );
		$ink_muted   = wi_fse_derive_muted_ink( $text, array( $surface, $surface_alt ), 4.5 );

		$cta_fill = $button_fill ? $button_fill : $text;
		$cta_text = $button_text;
		if ( ! $cta_text || wi_fse_color_contrast( $cta_fill, $cta_text ) < 4.5 ) {
			$black    = wi_fse_color_contrast( $cta_fill, '#000000' );
			$white    = wi_fse_color_contrast( $cta_fill, '#ffffff' );
			$cta_text = ( $white >= $black ) ? '#ffffff' : '#000000';
		}

		if ( wi_fse_color_contrast( $cta_fill, $surface ) >= 3.0 && wi_fse_color_contrast( $cta_fill, $surface_alt ) >= 3.0 ) {
			$heading = $cta_fill;
		} elseif ( wi_fse_color_contrast( $text, $surface ) >= 3.0 && wi_fse_color_contrast( $text, $surface_alt ) >= 3.0 ) {
			$heading = $text;
		} else {
			$heading = wi_fse_color_luminance( $surface ) >= 0.5 ? '#111111' : '#ffffff';
		}

		$page_ink = ( wi_fse_color_contrast( $text, $background ) >= 4.5 )
			? $text
			: ( wi_fse_color_luminance( $background ) >= 0.5 ? '#000000' : '#ffffff' );

		return array(
			'base'        => $background,
			'surface'     => $surface,
			'surface_alt' => $surface_alt,
			'contrast'    => $text,
			'page_ink'    => $page_ink,
			'ink_muted'   => $ink_muted,
			'heading'     => $heading,
			'cta_fill'    => $cta_fill,
			'cta_text'    => $cta_text,
		);
	}
}

if ( ! function_exists( 'wi_fse_bust_theme_json_cache' ) ) {
	/**
	 * Bust WordPress' cached theme.json snapshot after the palette was written.
	 *
	 * #Farb-Fund 3 (Pruefer 2026-09-20): wp_update_post() on the wp_global_styles post does NOT
	 * clean WP_Theme_JSON_Resolver's snapshot — measured on Cloudways: has_action(
	 * 'save_post_wp_global_styles', 'wp_clean_theme_json_cache' ) === false. The very next
	 * wp_get_global_settings() therefore still answers with the PRE-write palette, and
	 * get_wi_color_vars_cached() stores those stale colours under the NEW post_modified_gmt
	 * version stamp — which makes the stale entry look fresh, so it is never recomputed.
	 * Measured consequence: wi_update_colors returned an `effective` block and wi_get_colors
	 * returned colours exactly ONE write behind (three writes in a row), and a later read (T+3s,
	 * after a cache flush) still showed them — the "write → read-back → confirm" loop could
	 * never confirm the newest colours. Cleaning the snapshot here (right after the palette is
	 * saved, before anything recomputes) makes the read-back describe the write just made.
	 *
	 * @return void
	 */
	function wi_fse_bust_theme_json_cache() {
		if ( function_exists( 'wp_clean_theme_json_cache' ) ) {
			wp_clean_theme_json_cache();
		}
	}
}

if ( ! function_exists( 'wi_fse_array_get_path' ) ) {
	function wi_fse_array_get_path( $array, $path ) {
		$ref = $array;
		foreach ( (array) $path as $key ) {
			if ( ! is_array( $ref ) || ! array_key_exists( $key, $ref ) ) {
				return null;
			}
			$ref = $ref[ $key ];
		}
		return $ref;
	}
}

if ( ! function_exists( 'wi_fse_array_set_path' ) ) {
	function wi_fse_array_set_path( &$array, $path, $value ) {
		$ref =& $array;
		foreach ( (array) $path as $key ) {
			if ( ! isset( $ref[ $key ] ) || ! is_array( $ref[ $key ] ) ) {
				$ref[ $key ] = array();
			}
			$ref =& $ref[ $key ];
		}
		$ref = $value;
		unset( $ref );
		return $array;
	}
}

if ( ! function_exists( 'wi_fse_array_delete_path' ) ) {
	function wi_fse_array_delete_path( &$array, $path ) {
		$keys = array_values( (array) $path );
		if ( empty( $keys ) ) {
			return $array;
		}
		$last = array_pop( $keys );
		$ref  =& $array;
		foreach ( $keys as $key ) {
			if ( ! isset( $ref[ $key ] ) || ! is_array( $ref[ $key ] ) ) {
				unset( $ref );
				return $array;
			}
			$ref =& $ref[ $key ];
		}
		unset( $ref[ $last ] );
		unset( $ref );
		return $array;
	}
}

if ( ! function_exists( 'wi_fse_restore_tt25_text_role' ) ) {
	function wi_fse_restore_tt25_text_role() {
		if ( ! function_exists( 'wi_fse_tt25_global_styles_post' ) ) {
			return false;
		}
		$backup = get_option( 'wi_fse_tt25_text_role_backup_v1', null );
		if ( ! is_array( $backup ) || empty( $backup ) ) {
			return false;
		}
		$post = wi_fse_tt25_global_styles_post();
		if ( ! $post ) {
			return false;
		}
		$raw = json_decode( (string) $post->post_content, true );
		if ( ! is_array( $raw ) ) {
			return false;
		}
		foreach ( $backup as $dotted => $value ) {
			$path = array_values( array_filter( explode( '.', (string) $dotted ), 'strlen' ) );
			if ( empty( $path ) ) {
				continue;
			}
			if ( is_string( $value ) && '' !== $value ) {
				wi_fse_array_set_path( $raw, $path, $value );
			} else {
				wi_fse_array_delete_path( $raw, $path );
			}
		}
		$json = wp_json_encode( $raw, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( false === $json || '' === $json ) {
			return false;
		}
		$slashed = wp_slash( $json );
		json_decode( wp_unslash( $slashed ), true );
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			return false;
		}
		$updated = wp_update_post(
			array(
				'ID'           => (int) $post->ID,
				'post_content' => $slashed,
			),
			true
		);
		if ( is_wp_error( $updated ) || ! $updated ) {
			return false;
		}
		delete_option( 'wi_fse_tt25_text_role_backup_v1' );
		delete_option( 'wi_fse_active_color_vars_v1' );
		delete_option( 'wi_tt25_fse_bridge_cache_v2' );
		delete_option( 'wi_tt25_fse_bridge_cache_v3' );
		// #Farb-Fund 3 (Pruefer 2026-09-20): dieselbe Snapshot-Falle wie beim Paletten-Schreiben.
		wi_fse_bust_theme_json_cache();
		return true;
	}
}

if ( ! function_exists( 'wi_fse_maybe_restore_tt25_text_role_on_reset' ) ) {
	function wi_fse_maybe_restore_tt25_text_role_on_reset( $option_name ) {
		if ( 'wi_fse_confirmed_colors' === (string) $option_name ) {
			wi_fse_restore_tt25_text_role();
		}
	}
}

if ( ! function_exists( 'wi_fse_mirror_roles_to_tt25_palette' ) ) {
	/**
	 * Rollen in die Custom-Palette des TT25-global-styles-Posts spiegeln (#Farben-global).
	 *
	 * Defensiv gekapselt: Die Read-/Merge-/Write-Sequenz ist alles-oder-nichts. Bei jedem Fehler
	 * KEINE Datenveraenderung und eine Fehlermeldung statt Teil-Write. Alle uebrigen Daten des
	 * Posts (styles, uebrige settings, versionen) bleiben unangetastet — es wird ausschliesslich
	 * settings.color.palette.custom ersetzt/ergaenzt.
	 *
	 * @param array $roles Sanitized Rollen (background/text/button_fill, button_text hat keinen Slug).
	 * @return array{state:string,mirrored:bool,slugs:string[],roles:string[],message:string}
	 */
	function wi_fse_mirror_roles_to_tt25_palette( $roles ) {
		$out = array(
			'state'    => 'skipped',
			'mirrored' => false,
			'slugs'    => array(),
			'roles'    => array(),
			'message'  => '',
		);
		if ( ! is_array( $roles ) ) {
			$out['message'] = 'No colour roles given.';
			return $out;
		}

		// Nur in die TT25-Palette schreiben, wenn TT25 (Parent) das aktive Theme ist.
		if ( ! function_exists( 'wi_fse_tt25_palette_is_active_theme' ) || ! wi_fse_tt25_palette_is_active_theme() ) {
			$out['state']   = 'not_tt25';
			$out['message'] = 'The active theme is not Twenty Twenty-Five; the install-wide colours are set, but the site palette was left untouched.';
			return $out;
		}

		// Slug-Ziel je Rolle aufbauen (text/background gewinnen bei Slug-Kollision).
		$button_fill_hex = '';
		$button_slug     = '';
		$semantic        = function_exists( 'wi_fse_resolve_semantic_color_roles' ) ? wi_fse_resolve_semantic_color_roles( $roles ) : array();

		$slug_hex = array();
		if ( ! empty( $roles['background'] ) ) {
			$bg = sanitize_hex_color( (string) $roles['background'] );
			if ( $bg ) {
				$slug_hex['base'] = $bg;
			}
		}
		if ( ! empty( $roles['text'] ) ) {
			$fg = sanitize_hex_color( (string) $roles['text'] );
			if ( $fg ) {
				$slug_hex['contrast'] = $fg;
			}
		}
		$has_surface_roles = ! empty( $roles['background'] ) || ! empty( $roles['text'] );
		if ( $has_surface_roles ) {
			foreach ( array( 'wi-surface' => 'surface', 'wi-surface-alt' => 'surface_alt', 'wi-ink-muted' => 'ink_muted', 'wi-heading' => 'heading' ) as $slug => $key ) {
				$hex = isset( $semantic[ $key ] ) ? sanitize_hex_color( (string) $semantic[ $key ] ) : '';
				if ( $hex ) {
					$slug_hex[ $slug ] = $hex;
				}
			}
		}
		// Die Button-Farbe bekommt IMMER einen eigenen, nirgends referenzierten Custom-Slug
		// (wi-cta…), nie einen bestehenden Theme-Slug. TT25 (theme.json) kennt nur
		// base/contrast/accent-1..accent-6 mit site-weiter Bedeutung — ein Ueberschreiben
		// dieser Slugs faerbte neben dem Button ganze Site-Teile um. Deshalb: dedizierter
		// Slug + Element-Token-Umschreiben, kollateralfrei.
		if ( ! empty( $roles['button_fill'] ) ) {
			$button_fill_hex = sanitize_hex_color( (string) $roles['button_fill'] );
			if ( $button_fill_hex ) {
				$button_slug = function_exists( 'wi_fse_pick_button_palette_slug' ) ? wi_fse_pick_button_palette_slug( $button_fill_hex ) : '';
				if ( '' !== $button_slug ) {
					$slug_hex[ $button_slug ] = $button_fill_hex;
				}
			}
		}
		$slug_hex = array_filter( $slug_hex );
		if ( empty( $slug_hex ) ) {
			$out['message'] = 'No mirrorable colour roles given.';
			return $out;
		}

		$post = function_exists( 'wi_fse_tt25_global_styles_post' ) ? wi_fse_tt25_global_styles_post() : null;
		if ( ! $post ) {
			$out['state']   = 'no_tt25_post';
			$out['message'] = 'The Twenty Twenty-Five global styles entry was not found; the palette was left untouched.';
			return $out;
		}
		$raw = json_decode( (string) $post->post_content, true );
		if ( ! is_array( $raw ) ) {
			$out['state']   = 'error';
			$out['message'] = 'The Twenty Twenty-Five global styles entry could not be read; the palette was left untouched.';
			return $out;
		}

		// Merge: nur den custom-Palette-Pfad anfassen, alles andere unveraendert lassen.
		$merged = $raw;
		if ( ! isset( $merged['settings'] ) || ! is_array( $merged['settings'] ) ) {
			$merged['settings'] = array();
		}
		if ( ! isset( $merged['settings']['color'] ) || ! is_array( $merged['settings']['color'] ) ) {
			$merged['settings']['color'] = array();
		}
		if ( ! isset( $merged['settings']['color']['palette'] ) || ! is_array( $merged['settings']['color']['palette'] ) ) {
			$merged['settings']['color']['palette'] = array();
		}
		$custom = $merged['settings']['color']['palette']['custom'] ?? array();
		if ( ! is_array( $custom ) ) {
			$custom = array();
		}
		$names = array(
			'base'           => 'Base',
			'contrast'       => 'Contrast',
			'wi-surface'     => 'Surface',
			'wi-surface-alt' => 'Surface Alt',
			'wi-ink-muted'   => 'Ink Muted',
			'wi-heading'     => 'Heading',
		);

		$touched = array();
		foreach ( $slug_hex as $slug => $hex ) {
			$found = false;
			foreach ( $custom as $i => $entry ) {
				if ( is_array( $entry ) && isset( $entry['slug'] ) && (string) $entry['slug'] === $slug ) {
					$old = isset( $entry['color'] ) ? strtolower( (string) $entry['color'] ) : '';
					if ( $old !== strtolower( $hex ) ) {
						$custom[ $i ]['color'] = $hex;
						$touched[]             = $slug;
					}
					$found = true;
					break;
				}
			}
			if ( ! $found ) {
				$custom[] = array(
					'name'  => isset( $names[ $slug ] ) ? $names[ $slug ] : wi_fse_button_palette_display_name( $slug ),
					'slug'  => $slug,
					'color' => $hex,
				);
				$touched[] = $slug;
			}
		}

		// Das Button-Element-Token wird IMMER auf den eigenen Button-Slug umgeschrieben (nicht
		// nur im Kollisions-Fall). Ein expliziter Host-Wunsch "Button global einfärben"
		// übersteuert auch eine feste Direkt-Hex-Farbe am Button-Element: das Element zeigt jetzt
		// auf var(--wp--preset--color--<wi-cta-Slug>), damit die sichtbare Button-Farbe (ohne
		// Overlay) wirklich dieser Palette-Farbe folgt. Der fruehere Direkt-Hex-Sonderweg entfaellt.
		$button_token = '';
		if ( '' !== $button_slug ) {
			$button_token = 'var(--wp--preset--color--' . $button_slug . ')';
		}
		$cur_button_bg       = $merged['styles']['elements']['button']['color']['background'] ?? null;
		$button_token_change = ( '' !== $button_token && (string) $cur_button_bg !== $button_token );

		$ink_slug          = ( ! empty( $roles['text'] ) && isset( $slug_hex['contrast'] ) ) ? 'contrast' : '';
		$ink_token         = ( '' !== $ink_slug ) ? 'var(--wp--preset--color--' . $ink_slug . ')' : '';
		$text_role_changed = false;
		if ( '' !== $ink_token ) {
			$text_paths   = array(
				array( 'styles', 'color', 'text' ),
				array( 'styles', 'elements', 'text', 'color', 'text' ),
				array( 'styles', 'elements', 'body', 'color', 'text' ),
			);
			$text_backup  = get_option( 'wi_fse_tt25_text_role_backup_v1', array() );
			if ( ! is_array( $text_backup ) ) {
				$text_backup = array();
			}
			$backup_dirty = false;
			foreach ( $text_paths as $text_path ) {
				$current = wi_fse_array_get_path( $merged, $text_path );
				if ( (string) $current === $ink_token ) {
					continue;
				}
				$text_role_changed = true;
				$backup_key        = implode( '.', $text_path );
				if ( ! array_key_exists( $backup_key, $text_backup ) ) {
					$text_backup[ $backup_key ] = wi_fse_array_get_path( $raw, $text_path );
					$backup_dirty               = true;
				}
				wi_fse_array_set_path( $merged, $text_path, $ink_token );
			}
			if ( $backup_dirty ) {
				update_option( 'wi_fse_tt25_text_role_backup_v1', $text_backup, false );
			}
		}

		if ( empty( $touched ) && ! $button_token_change && ! $text_role_changed ) {
			$out['state']   = 'unchanged';
			$out['message'] = 'The TT25 palette already matches; nothing was written.';
			return $out;
		}
		$merged['settings']['color']['palette']['custom'] = array_values( $custom );

		if ( $button_token_change ) {
			if ( ! isset( $merged['styles'] ) || ! is_array( $merged['styles'] ) ) {
				$merged['styles'] = array();
			}
			if ( ! isset( $merged['styles']['elements'] ) || ! is_array( $merged['styles']['elements'] ) ) {
				$merged['styles']['elements'] = array();
			}
			if ( ! isset( $merged['styles']['elements']['button'] ) || ! is_array( $merged['styles']['elements']['button'] ) ) {
				$merged['styles']['elements']['button'] = array();
			}
			if ( ! isset( $merged['styles']['elements']['button']['color'] ) || ! is_array( $merged['styles']['elements']['button']['color'] ) ) {
				$merged['styles']['elements']['button']['color'] = array();
			}
			$merged['styles']['elements']['button']['color']['background'] = $button_token;
		}

		$json = wp_json_encode( $merged, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( false === $json || '' === $json ) {
			$out['state']   = 'error';
			$out['message'] = 'The palette could not be encoded; nothing in the palette changed.';
			return $out;
		}
		$slashed = wp_slash( $json );
		json_decode( wp_unslash( $slashed ), true );
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			$out['state']   = 'error';
			$out['message'] = 'The palette could not be saved; the encoded JSON was invalid and nothing changed.';
			return $out;
		}
		$updated = wp_update_post(
			array(
				'ID'           => (int) $post->ID,
				'post_content' => $slashed,
			),
			true
		);
		if ( is_wp_error( $updated ) || ! $updated ) {
			$reason = is_wp_error( $updated ) ? $updated->get_error_message() : '';
			$out['state']   = 'error';
			$out['message'] = ( '' !== $reason ) ? 'The palette could not be saved (' . $reason . '); nothing in the palette changed.' : 'The palette could not be saved; nothing in the palette changed.';
			return $out;
		}

		// Farb-Caches brechen — exakt wie bust_tt25_color_bridge_cache_on_save().
		delete_option( 'wi_fse_active_color_vars_v1' );
		delete_option( 'wi_tt25_fse_bridge_cache_v2' );
		delete_option( 'wi_tt25_fse_bridge_cache_v3' );
		// #Farb-Fund 3 (Pruefer 2026-09-20): ohne diesen Bust liest der frisch geleerte
		// Rollen-Cache die ALTE Palette nach und schreibt sie unter den NEUEN
		// post_modified_gmt-Stempel — der Eintrag sieht dann frisch aus und bleibt stehen.
		wi_fse_bust_theme_json_cache();
		if ( class_exists( 'WebinarIgnition_Theme_Manager' ) && is_callable( array( 'WebinarIgnition_Theme_Manager', 'bust_fse_active_color_cache' ) ) ) {
			WebinarIgnition_Theme_Manager::bust_fse_active_color_cache();
		}

		$out['state']    = 'mirrored';
		$out['mirrored'] = true;
		$out['slugs']    = array_values( array_unique( $touched ) );
		// Hinweis 6 (Pruefer 2026-09-20): die wirklich beruehrten Rollen melden (siehe die generische
		// Schwester wi_fse_write_site_colors).
		$touched_roles = array();
		foreach ( $out['slugs'] as $touched_slug ) {
			if ( 'base' === $touched_slug ) {
				$touched_roles[] = 'background';
			} elseif ( 'contrast' === $touched_slug ) {
				$touched_roles[] = 'text';
			} elseif ( '' !== $button_slug && $touched_slug === $button_slug ) {
				$touched_roles[] = 'button_fill';
			}
		}
		if ( $text_role_changed ) {
			$touched_roles[] = 'text';
		}
		$out['roles']    = array_values( array_unique( $touched_roles ) );
		$parts           = $out['slugs'];
		if ( '' !== $button_slug ) {
			$parts[] = 'button (' . $button_slug . ' -> ' . $button_fill_hex . ')';
		}
		$out['message'] = 'Mirrored into the Twenty Twenty-Five palette: ' . implode( ', ', $parts ) . '.';
		return $out;
	}
}

if ( ! function_exists( 'wi_fse_global_styles_post' ) ) {
	/**
	 * Der wp_global_styles-Post der AKTIVEN Stylesheet-Vorlage (#Farben, Tobias 2026-09-15).
	 * Generisch (kein TT25-Gate): gleiche Suche wie wi_fse_tt25_global_styles_post(), nur mit
	 * dem Namen 'wp-global-styles-' . get_option('stylesheet').
	 *
	 * #Farben-Fund 2 (Pruefer 2026-09-20): auf einem frischen Block-Theme existiert der Post erst,
	 * nachdem der Site-Editor einmal gespeichert hat. Mit $create = true wird er bei Bedarf über
	 * den WP-Kern-Weg angelegt (WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles());
	 * NIEMALS von Hand, damit Inhalt (isGlobalStylesUserThemeJSON) und wp_theme-Term korrekt sind.
	 *
	 * @param bool $create Post anlegen, wenn keiner existiert (Standard false = nur lesen).
	 * @return \WP_Post|null
	 */
	function wi_fse_global_styles_post( $create = false ) {
		if ( ! function_exists( 'get_posts' ) ) {
			return null;
		}
		$stylesheet = (string) get_option( 'stylesheet', '' );
		if ( '' === $stylesheet ) {
			return null;
		}
		$find = static function () use ( $stylesheet ) {
			$posts = get_posts(
				array(
					'post_type'              => 'wp_global_styles',
					'post_status'            => 'publish',
					'name'                   => 'wp-global-styles-' . $stylesheet,
					'posts_per_page'         => 1,
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);
			if ( isset( $posts[0] ) && $posts[0] instanceof WP_Post ) {
				return $posts[0];
			}
			// Der WP-Kern sucht über die wp_theme-Taxonomie (deckt auch Stylesheet-Namen mit
			// Sonderzeichen ab, die obige Namenssuche verfehlt).
			if ( function_exists( 'wp_get_theme' ) && class_exists( 'WP_Theme_JSON_Resolver' )
				&& is_callable( array( 'WP_Theme_JSON_Resolver', 'get_user_data_from_wp_global_styles' ) ) ) {
				$cpt = WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme(), false );
				if ( is_array( $cpt ) && ! empty( $cpt['ID'] ) ) {
					$by_id = get_post( (int) $cpt['ID'] );
					if ( $by_id instanceof WP_Post ) {
						return $by_id;
					}
				}
			}
			return null;
		};

		$post = $find();
		if ( $post instanceof WP_Post || ! $create ) {
			return $post;
		}

		// WP-Kern-Weg: legt den Post für die aktive Stylesheet-Vorlage an (korrekter Inhalt +
		// wp_theme-Term). Gibt der Kern keinen Post zurück, bleibt es beim Fallback des Aufrufers.
		if ( function_exists( 'wp_get_theme' ) && class_exists( 'WP_Theme_JSON_Resolver' )
			&& is_callable( array( 'WP_Theme_JSON_Resolver', 'get_user_data_from_wp_global_styles' ) ) ) {
			$cpt = WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme(), true );
			if ( is_array( $cpt ) && ! empty( $cpt['ID'] ) ) {
				$created = get_post( (int) $cpt['ID'] );
				if ( $created instanceof WP_Post ) {
					return $created;
				}
			}
		}
		return $find();
	}
}

if ( ! function_exists( 'wi_fse_write_site_colors' ) ) {
	/**
	 * Die Site-Editor-/FSE-Farben der AKTIVEN Stylesheet-Vorlage schreiben (#Farben, Tobias
	 * 2026-09-15). Dieselbe Merge-/Write-/Cache-Logik wie wi_fse_mirror_roles_to_tt25_palette(),
	 * aber generisch: kein TT25-Gate, Post ueber wi_fse_global_styles_post() — laeuft unter jedem
	 * Block-Theme mit wp_global_styles-Eintrag. Palette-Slugs: base<-background, contrast<-text,
	 * dedizierter wi-cta…-Slug<-button_fill; der Button bekommt
	 * styles.elements.button.color.background = var(--wp--preset--color--<slug>) und der
	 * Button-Text wird direkt (ohne Palette-Slug/Token) als
	 * styles.elements.button.color.text = <hex> geschrieben.
	 *
	 * @param array $roles Bereits sanitized Rollen (background/text/button_fill(/button_text)).
	 * @return array{state:string,mirrored:bool,slugs:array,roles:array,message:string}
	 */
	function wi_fse_write_site_colors( $roles ) {
		$out = array(
			'state'    => 'skipped',
			'mirrored' => false,
			'slugs'    => array(),
			'roles'    => array(),
			'message'  => '',
		);
		if ( ! is_array( $roles ) ) {
			$out['message'] = 'No colour roles given.';
			return $out;
		}

		// Slug-Ziel je Rolle aufbauen (text/background gewinnen bei Slug-Kollision).
		$slug_hex        = array();
		$button_fill_hex = '';
		$button_slug     = '';
		foreach ( array( 'background' => 'base', 'text' => 'contrast' ) as $role => $slug ) {
			if ( ! empty( $roles[ $role ] ) ) {
				$hex = sanitize_hex_color( (string) $roles[ $role ] );
				if ( $hex ) {
					$slug_hex[ $slug ] = $hex;
				}
			}
		}
		// Die Button-Farbe bekommt einen eigenen, nirgends referenzierten Custom-Slug (wi-cta…),
		// damit nicht ein site-weiter Theme-Slug umgefärbt wird. Er wird MIT in die Palette
		// geschrieben (anders als im TT25-Mirror), sonst zeigt das Element-Token auf einen Slug,
		// der nicht existiert und der Button bliebe ungefärbt.
		if ( ! empty( $roles['button_fill'] ) ) {
			$button_fill_hex = sanitize_hex_color( (string) $roles['button_fill'] );
			if ( $button_fill_hex ) {
				$button_slug = function_exists( 'wi_fse_pick_button_palette_slug' ) ? wi_fse_pick_button_palette_slug( $button_fill_hex ) : '';
				if ( '' !== $button_slug ) {
					$slug_hex[ $button_slug ] = $button_fill_hex;
				}
			}
		}
		$slug_hex = array_filter( $slug_hex );

		// button_text wird direkt als Element-Hex geschrieben (kein Palette-Slug/Token) und
		// darf deshalb allein kommen — ohne background/text/button_fill muss trotzdem weiter
		// gelaufen werden, damit nur der Button-Text geschrieben werden kann.
		$button_text_hex = '';
		if ( ! empty( $roles['button_text'] ) ) {
			$button_text_hex = sanitize_hex_color( (string) $roles['button_text'] );
		}

		if ( empty( $slug_hex ) && '' === $button_text_hex ) {
			$out['message'] = 'No mirrorable colour roles given.';
			return $out;
		}

		$post = function_exists( 'wi_fse_global_styles_post' ) ? wi_fse_global_styles_post( true ) : null;
		if ( ! $post ) {
			// #Farben-Fund 2 (Pruefer 2026-09-20): kein wp_global_styles-Post (frisches Block-Theme,
			// Post auch nicht anlegbar). Statt GAR NICHTS zu schreiben, auf den bestehenden
			// release-prep-Pfad zurückfallen: install-weiter Rollen-Sink + E-Mail-Optionen (wie vor
			// dem Feature). Der Rückfall schreibt nur Optionen und LÖSCHT NICHTS.
			if ( function_exists( 'wi_fse_apply_global_color_pack' ) ) {
				// #Farben-Fund 2 (Pruefer-Runde 2, 2026-09-20): Der Rollen-Sink ist EINE Option
				// mit allen vier Rollen. wi_fse_save_confirmed_colors() baut den Eintrag bei jedem
				// Lauf FRISCH und ERSETZT die Option — nur die neuen Rollen zu uebergeben wuerde
				// darum Rollen verwerfen, die vorher bestaetigt wurden (z. B. aus dem Wizard).
				// Deshalb die neuen Rollen VOR dem Fallback in den VORHANDENEN Eintrag mergen und
				// diese Menge uebergeben: alle vorhandenen Rollen (und confirmed/updated) bleiben
				// erhalten, nur die uebergebenen Rollen werden ueberschrieben. Der bestehende
				// wi_fse_apply_global_color_pack() selbst bleibt unangetastet (keine
				// Wizard-Regression); es wird nichts geloescht.
				$sink_roles = get_option( 'wi_fse_confirmed_colors', array() );
				$sink_roles = is_array( $sink_roles ) ? $sink_roles : array();
				foreach ( array( 'background', 'text', 'button_fill', 'button_text' ) as $role_key ) {
					if ( ! empty( $roles[ $role_key ] ) ) {
						$sink_roles[ $role_key ] = $roles[ $role_key ];
					}
				}
				$pack = wi_fse_apply_global_color_pack( $sink_roles, false );
				if ( is_array( $pack ) && ! empty( $pack['ok'] ) ) {
					$out['state']   = 'sink_only';
					$out['roles']   = ! empty( $pack['changed'] ) && is_array( $pack['changed'] )
						? array_values( array_map( 'strval', $pack['changed'] ) )
						: array();
					$out['message'] = 'The active theme has no Site Editor styles entry; the colours were saved install-wide instead (registration, thank-you, room, grid and the emails follow). No Site Editor file was touched.';
					return $out;
				}
				$out['state']   = 'no_block_theme';
				$out['message'] = ( is_array( $pack ) && ! empty( $pack['error'] ) )
					? (string) $pack['error']
					: 'The active theme has no Site Editor styles entry; the page colours cannot be written from here.';
				return $out;
			}
			$out['state']   = 'no_block_theme';
			$out['message'] = 'The active theme has no Site Editor styles entry; the page colours cannot be written from here.';
			return $out;
		}
		$raw = json_decode( (string) $post->post_content, true );
		if ( ! is_array( $raw ) ) {
			$out['state']   = 'error';
			$out['message'] = 'The site palette could not be read; nothing was written.';
			return $out;
		}

		// Merge: nur den custom-Palette-Pfad anfassen, alles andere unveraendert lassen.
		$merged = $raw;
		if ( ! isset( $merged['settings'] ) || ! is_array( $merged['settings'] ) ) {
			$merged['settings'] = array();
		}
		if ( ! isset( $merged['settings']['color'] ) || ! is_array( $merged['settings']['color'] ) ) {
			$merged['settings']['color'] = array();
		}
		if ( ! isset( $merged['settings']['color']['palette'] ) || ! is_array( $merged['settings']['color']['palette'] ) ) {
			$merged['settings']['color']['palette'] = array();
		}
		$custom = $merged['settings']['color']['palette']['custom'] ?? array();
		if ( ! is_array( $custom ) ) {
			$custom = array();
		}
		$names = array(
			'base'     => 'Base',
			'contrast' => 'Contrast',
		);

		$touched = array();
		foreach ( $slug_hex as $slug => $hex ) {
			$found = false;
			foreach ( $custom as $i => $entry ) {
				if ( is_array( $entry ) && isset( $entry['slug'] ) && (string) $entry['slug'] === $slug ) {
					$old = isset( $entry['color'] ) ? strtolower( (string) $entry['color'] ) : '';
					if ( $old !== strtolower( $hex ) ) {
						$custom[ $i ]['color'] = $hex;
						$touched[]             = $slug;
					}
					$found = true;
					break;
				}
			}
			if ( ! $found ) {
				$custom[] = array(
					'name'  => isset( $names[ $slug ] ) ? $names[ $slug ] : wi_fse_button_palette_display_name( $slug ),
					'slug'  => $slug,
					'color' => $hex,
				);
				$touched[] = $slug;
			}
		}

		// Das Button-Element-Token wird IMMER auf den eigenen Button-Slug umgeschrieben.
		$button_token = '';
		if ( '' !== $button_slug ) {
			$button_token = 'var(--wp--preset--color--' . $button_slug . ')';
		}
		$cur_button_bg       = $merged['styles']['elements']['button']['color']['background'] ?? null;
		$button_token_change = ( '' !== $button_token && (string) $cur_button_bg !== $button_token );
		$cur_button_text     = $merged['styles']['elements']['button']['color']['text'] ?? null;
		$button_text_change  = ( '' !== $button_text_hex && (string) $cur_button_text !== $button_text_hex );

		if ( empty( $touched ) && ! $button_token_change && ! $button_text_change ) {
			$out['state']   = 'unchanged';
			$out['message'] = 'The site palette already matches; nothing was written.';
			return $out;
		}
		$merged['settings']['color']['palette']['custom'] = array_values( $custom );

		if ( $button_token_change || $button_text_change ) {
			if ( ! isset( $merged['styles'] ) || ! is_array( $merged['styles'] ) ) {
				$merged['styles'] = array();
			}
			if ( ! isset( $merged['styles']['elements'] ) || ! is_array( $merged['styles']['elements'] ) ) {
				$merged['styles']['elements'] = array();
			}
			if ( ! isset( $merged['styles']['elements']['button'] ) || ! is_array( $merged['styles']['elements']['button'] ) ) {
				$merged['styles']['elements']['button'] = array();
			}
			if ( ! isset( $merged['styles']['elements']['button']['color'] ) || ! is_array( $merged['styles']['elements']['button']['color'] ) ) {
				$merged['styles']['elements']['button']['color'] = array();
			}
			if ( $button_token_change ) {
				$merged['styles']['elements']['button']['color']['background'] = $button_token;
			}
			if ( $button_text_change ) {
				$merged['styles']['elements']['button']['color']['text'] = $button_text_hex;
			}
		}

		$json = wp_json_encode( $merged, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( false === $json || '' === $json ) {
			$out['state']   = 'error';
			$out['message'] = 'The site palette could not be encoded; nothing was written.';
			return $out;
		}
		// #Farben (2026-09-20): JSON-Haertung wie der TT25-Spiegel — wp_update_post() slasht
		// post_content selbst, also den bereits kodierten String slashen und die Gegenprobe
		// machen, damit Anfuehrungszeichen/Backslashes das Styles-JSON nicht brechen.
		$slashed = wp_slash( $json );
		json_decode( wp_unslash( $slashed ), true );
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			$out['state']   = 'error';
			$out['message'] = 'The site palette could not be saved; the encoded JSON was invalid and nothing was written.';
			return $out;
		}
		$updated = wp_update_post(
			array(
				'ID'           => (int) $post->ID,
				'post_content' => $slashed,
			),
			true
		);
		if ( is_wp_error( $updated ) || ! $updated ) {
			$reason = is_wp_error( $updated ) ? $updated->get_error_message() : '';
			$out['state']   = 'error';
			$out['message'] = ( '' !== $reason ) ? 'The site palette could not be saved (' . $reason . '); nothing was written.' : 'The site palette could not be saved; nothing was written.';
			return $out;
		}

		// Farb-Caches brechen — exakt wie bust_tt25_color_bridge_cache_on_save().
		delete_option( 'wi_fse_active_color_vars_v1' );
		delete_option( 'wi_tt25_fse_bridge_cache_v2' );
		delete_option( 'wi_tt25_fse_bridge_cache_v3' );
		// #Farb-Fund 3 (Pruefer 2026-09-20): siehe wi_fse_bust_theme_json_cache() — ohne diesen
		// Bust meldet der Read-Back die Palette von VOR diesem Schreibvorgang.
		wi_fse_bust_theme_json_cache();
		if ( class_exists( 'WebinarIgnition_Theme_Manager' ) && is_callable( array( 'WebinarIgnition_Theme_Manager', 'bust_fse_active_color_cache' ) ) ) {
			WebinarIgnition_Theme_Manager::bust_fse_active_color_cache();
		}

		$out['state']    = 'mirrored';
		$out['mirrored'] = true;
		$out['slugs']    = array_values( array_unique( $touched ) );
		// Hinweis 6 (Pruefer 2026-09-20): die wirklich beruehrten Rollen melden, damit der Kernel
		// changed nicht aus allen angefragten Rollen ableiten muss.
		$touched_roles = array();
		foreach ( $out['slugs'] as $touched_slug ) {
			if ( 'base' === $touched_slug ) {
				$touched_roles[] = 'background';
			} elseif ( 'contrast' === $touched_slug ) {
				$touched_roles[] = 'text';
			} elseif ( '' !== $button_slug && $touched_slug === $button_slug ) {
				$touched_roles[] = 'button_fill';
			}
		}
		if ( $button_text_change && '' !== $button_text_hex ) {
			$touched_roles[] = 'button_text';
		}
		$out['roles']    = array_values( array_unique( $touched_roles ) );
		$parts           = $out['slugs'];
		if ( '' !== $button_slug ) {
			$parts[] = 'button (' . $button_slug . ' -> ' . $button_fill_hex . ')';
		}
		if ( $button_text_change && '' !== $button_text_hex ) {
			$parts[] = 'button text (' . $button_text_hex . ')';
		}
		$out['message'] = 'Mirrored into the site palette: ' . implode( ', ', $parts ) . '.';
		return $out;
	}
}

if ( ! function_exists( 'wi_fse_apply_global_color_pack' ) ) {
	/**
	 * Ein Farb-Pack global anwenden (#Farben-global, Weg B Phase 1).
	 *
	 * 1. IMMER über den bestehenden install-weiten Weg: Rollen-Sink (wi_fse_confirmed_colors)
	 *    + dieselben E-Mail-Optionen wie wi_update_colors — Reg/Danke/Raum/Grid + Mails folgen
	 *    damit unter JEDEM Theme.
	 * 2. NUR WENN $mirror_to_site_palette UND das aktive Theme TT25 ist: die Rollen zusaetzlich
	 *    in die TT25-Custom-Palette spiegeln (wi_fse_mirror_roles_to_tt25_palette).
	 *
	 * @param array $roles                  Rollen background/text/button_fill(/button_text) als Hex.
	 * @param bool  $mirror_to_site_palette Flag für Schritt 2 (default false).
	 * @return array{ok:bool,error:string,colors:array,changed:string[],mirror:array}
	 */
	function wi_fse_apply_global_color_pack( $roles, $mirror_to_site_palette = false ) {
		$result = array(
			'ok'      => false,
			'error'   => '',
			'colors'  => array(),
			'changed' => array(),
			'mirror'  => array(
				'state'    => 'skipped',
				'mirrored' => false,
				'slugs'    => array(),
				'message'  => '',
			),
		);
		if ( ! is_array( $roles ) ) {
			$result['error'] = 'At least one colour (background, text, button_fill or button_text) is required.';
			return $result;
		}
		$clean = array();
		foreach ( array( 'background', 'text', 'button_fill', 'button_text' ) as $role ) {
			if ( empty( $roles[ $role ] ) ) {
				continue;
			}
			$hex = sanitize_hex_color( (string) $roles[ $role ] );
			if ( $hex ) {
				$clean[ $role ] = $hex;
			}
		}
		if ( empty( $clean ) ) {
			$result['error'] = 'At least one colour (background, text, button_fill or button_text) is required.';
			return $result;
		}
		// 1) Install-weiter Rollen-Sink (immer, unter jedem Theme).
		if ( ! function_exists( 'wi_fse_save_confirmed_colors' ) || ! wi_fse_save_confirmed_colors( $clean ) ) {
			$result['error'] = 'Could not save the colours.';
			return $result;
		}
		// 2) E-Mail-Optionen (dieselben wie wi_update_colors heute).
		if ( function_exists( 'wi_fse_write_email_color_options' ) ) {
			wi_fse_write_email_color_options( $clean );
		}
		// 3) Optionaler FSE-Palette-Spiegel.
		if ( $mirror_to_site_palette && function_exists( 'wi_fse_mirror_roles_to_tt25_palette' ) ) {
			$result['mirror'] = wi_fse_mirror_roles_to_tt25_palette( $clean );
		}
		$result['colors']  = function_exists( 'wi_fse_get_confirmed_colors' ) ? (array) wi_fse_get_confirmed_colors() : array();
		$result['changed'] = array_values( array_keys( $clean ) );
		$result['ok']      = true;
		return $result;
	}
}

if ( ! function_exists( 'wi_fse_detect_reg_page_color_overrides' ) ) {
	/**
	 * Einzelseiten-Farb-Overrides der Registrierungs-Landing erkennen (#Farben-global, Weg B).
	 *
	 * Liest das Markup der Reg-Seite einer Kampagne über den bestehenden Scanner
	 * (wi_collect_page_markup_for_wi_color_scan + wi_extract_wi_webinar_block_*_color_from_markup)
	 * und meldet menschenlesbar, welche Farben dort pro Seite gesetzt sind. Nur lesend — es wird
	 * NIE per-Seite-CSS entfernt oder übernommen; die Übernahme bleibt Rücksprache (Gastgeber/KI).
	 *
	 * @param int $campaign_id Kampagne, deren Reg-Seite gescannt wird (0 = unbekannt).
	 * @return string[]
	 */
	function wi_fse_detect_reg_page_color_overrides( $campaign_id ) {
		$list       = array();
		$campaign_id = absint( $campaign_id );

		// Reg-Seiten-Post der Kampagne auflösen (bestehende Helfer, defensiv).
		$page_id = 0;
		if ( $campaign_id > 0 && function_exists( 'wi_get_default_registration_page_id_for_campaign' ) ) {
			$page_id = (int) wi_get_default_registration_page_id_for_campaign( $campaign_id );
		}
		if ( $page_id < 1 && $campaign_id > 0 && class_exists( 'WebinarignitionManager' ) && is_callable( array( 'WebinarignitionManager', 'webinarignition_get_webinar_data' ) ) ) {
			$wd = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
			if ( is_object( $wd ) && is_callable( array( 'WebinarignitionManager', 'webinarignition_get_webinar_page_id' ) ) ) {
				$ids = WebinarignitionManager::webinarignition_get_webinar_page_id( $wd, 'registration' );
				$ids = is_array( $ids ) ? array_filter( array_map( 'absint', $ids ) ) : ( absint( $ids ) > 0 ? array( absint( $ids ) ) : array() );
				if ( ! empty( $ids ) ) {
					$page_id = function_exists( 'wi_pick_last_campaign_registration_page_id' )
						? (int) wi_pick_last_campaign_registration_page_id( array_values( $ids ), $campaign_id )
						: (int) reset( $ids );
				}
			}
		}
		if ( $page_id < 1 || ! function_exists( 'wi_collect_page_markup_for_wi_color_scan' )
			|| ! function_exists( 'wi_extract_wi_webinar_block_background_color_from_markup' )
			|| ! function_exists( 'wi_extract_wi_webinar_block_text_color_from_markup' ) ) {
			return $list;
		}

		$blob = (string) wi_collect_page_markup_for_wi_color_scan( $page_id );
		if ( '' === $blob ) {
			return $list;
		}
		$page  = get_post( $page_id );
		$label = ( $page instanceof WP_Post ) ? get_the_title( $page ) : '#' . $page_id;
		if ( '' === (string) $label ) {
			$label = '#' . $page_id;
		}

		$effective = function_exists( 'wi_fse_get_suggested_color_roles' ) ? wi_fse_get_suggested_color_roles() : array();
		$effective = is_array( $effective ) ? $effective : array();
		$same_as   = static function ( $hex, $role ) use ( $effective ) {
			$global = isset( $effective[ $role ] ) ? (string) $effective[ $role ] : '';
			if ( '' === $global ) {
				return false;
			}
			return strtolower( (string) $hex ) === strtolower( $global );
		};

		$push = static function ( $role, $hex, $label ) use ( &$list, $same_as ) {
			$hex = trim( (string) $hex );
			if ( '' === $hex ) {
				return;
			}
			if ( $same_as( $hex, $role ) ) {
				return;
			}
			$list[] = sprintf( '%s %s is set per-page on the registration page "%s" and would hide a global colour change there.', $role, $hex, $label );
		};

		$push( 'background', wi_extract_wi_webinar_block_background_color_from_markup( $blob ), $label );
		$push( 'text', wi_extract_wi_webinar_block_text_color_from_markup( $blob ), $label );

		return $list;
	}
}

if ( ! function_exists( 'wi_fse_get_text_override_diagnostics' ) ) {
	/**
	 * P94 P1b: expose body-text ("Text") override diagnostics for the active FSE palette.
	 *
	 * Returns null unless the Site Editor "Text" colour was too low-contrast against the surface
	 * and WI repaired it. Create UI / frontend banners can call this to explain the swap.
	 *
	 * @return array{text_requested:string,text_used:string,text_contrast_ratio:float,text_override_reason:string}|null
	 */
	function wi_fse_get_text_override_diagnostics() {
		if ( ! class_exists( 'WebinarIgnition_Theme_Manager' ) ) {
			return null;
		}
		$vars = WebinarIgnition_Theme_Manager::get_wi_color_vars_cached();
		if ( is_array( $vars ) && isset( $vars['text_override'] ) && is_array( $vars['text_override'] ) ) {
			return $vars['text_override'];
		}
		return null;
	}
}

if ( ! function_exists( 'wi_builder_readable_text_color' ) ) {
	/**
	 * Pick a legible text colour (black or white) for a given fill (#A1089).
	 *
	 * @param string $hex Fill colour hex.
	 * @return string '#000000' or '#ffffff'.
	 */
	function wi_builder_readable_text_color( $hex ) {
		$hex = sanitize_hex_color( (string) $hex );
		if ( ! $hex ) {
			return '#ffffff';
		}
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$r   = hexdec( substr( $hex, 0, 2 ) );
		$g   = hexdec( substr( $hex, 2, 2 ) );
		$b   = hexdec( substr( $hex, 4, 2 ) );
		$lum = ( $r * 0.299 ) + ( $g * 0.587 ) + ( $b * 0.114 );
		return $lum > 150 ? '#000000' : '#ffffff';
	}
}

if ( ! function_exists( 'wi_builder_hex_relative_luminance' ) ) {
	/**
	 * Relative luminance 0..1 for WCAG contrast (#A1095).
	 *
	 * @param string $hex Hex colour.
	 * @return float
	 */
	function wi_builder_hex_relative_luminance( $hex ) {
		$hex = sanitize_hex_color( (string) $hex );
		if ( ! $hex ) {
			return 0.0;
		}
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$channels = array(
			hexdec( substr( $hex, 0, 2 ) ) / 255,
			hexdec( substr( $hex, 2, 2 ) ) / 255,
			hexdec( substr( $hex, 4, 2 ) ) / 255,
		);
		foreach ( $channels as $i => $c ) {
			$channels[ $i ] = ( $c <= 0.03928 ) ? ( $c / 12.92 ) : pow( ( $c + 0.055 ) / 1.055, 2.4 );
		}
		return ( 0.2126 * $channels[0] ) + ( 0.7152 * $channels[1] ) + ( 0.0722 * $channels[2] );
	}
}

if ( ! function_exists( 'wi_builder_contrast_ratio' ) ) {
	/**
	 * WCAG contrast ratio between two hex colours (#A1095).
	 *
	 * @param string $hex_a First colour.
	 * @param string $hex_b Second colour.
	 * @return float Ratio >= 1.
	 */
	function wi_builder_contrast_ratio( $hex_a, $hex_b ) {
		$l1 = wi_builder_hex_relative_luminance( $hex_a );
		$l2 = wi_builder_hex_relative_luminance( $hex_b );
		$hi = max( $l1, $l2 );
		$lo = min( $l1, $l2 );
		return ( $hi + 0.05 ) / ( $lo + 0.05 );
	}
}

if ( ! function_exists( 'wi_builder_ensure_contrast_text' ) ) {
	/**
	 * Keep text readable on a background; never invent a brand hue (#A1095).
	 *
	 * @param string $text       Candidate text hex.
	 * @param string $background Background hex.
	 * @return string
	 */
	function wi_builder_ensure_contrast_text( $text, $background ) {
		$text       = sanitize_hex_color( (string) $text );
		$background = sanitize_hex_color( (string) $background );
		if ( ! $background ) {
			$background = '#ffffff';
		}
		if ( $text && wi_builder_contrast_ratio( $text, $background ) >= 4.5 ) {
			return $text;
		}
		return wi_builder_readable_text_color( $background );
	}
}

if ( ! function_exists( 'wi_builder_first_contrasting_color' ) ) {
	/**
	 * First candidate hex that meets WCAG contrast against a background (#A1101).
	 *
	 * @param array<int,string> $candidates Candidate colours (hex or CSS tokens).
	 * @param string            $background Background hex.
	 * @param float             $min_ratio  Minimum contrast (default AA 4.5).
	 * @return string Sanitized hex or empty if none pass.
	 */
	function wi_builder_first_contrasting_color( $candidates, $background, $min_ratio = 4.5 ) {
		$background = sanitize_hex_color( (string) $background );
		if ( ! $background ) {
			$background = '#ffffff';
		}
		$min_ratio = (float) $min_ratio;
		if ( $min_ratio < 1 ) {
			$min_ratio = 4.5;
		}
		if ( ! is_array( $candidates ) ) {
			return '';
		}
		$seen = array();
		foreach ( $candidates as $raw ) {
			$hex = sanitize_hex_color( (string) $raw );
			if ( ! $hex ) {
				continue;
			}
			$key = strtolower( $hex );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			if ( wi_builder_contrast_ratio( $hex, $background ) >= $min_ratio ) {
				return $hex;
			}
		}
		return '';
	}
}

if ( ! function_exists( 'wi_builder_elementor_kit_colors_by_id' ) ) {
	/**
	 * Active Elementor kit global colours keyed by lowercase id (#A1089/#A1095).
	 * Used both for the "Site kit" packs and to resolve a page's `__globals__` colour
	 * references (e.g. `globals/colors?id=primary`) back to a concrete hex.
	 *
	 * @return array<string,string> id => hex (may be empty).
	 */
	function wi_builder_elementor_kit_colors_by_id() {
		if ( ! defined( 'ELEMENTOR_VERSION' ) && ! class_exists( '\Elementor\Plugin', false ) ) {
			return array();
		}
		$color_rows = array();
		// Prefer kit API: `_elementor_page_settings` is often empty until Site Settings is saved.
		if ( class_exists( '\Elementor\Plugin', false )
			&& isset( \Elementor\Plugin::$instance->kits_manager )
			&& is_object( \Elementor\Plugin::$instance->kits_manager )
			&& method_exists( \Elementor\Plugin::$instance->kits_manager, 'get_active_kit_for_frontend' ) ) {
			$kit_doc = \Elementor\Plugin::$instance->kits_manager->get_active_kit_for_frontend();
			if ( $kit_doc && method_exists( $kit_doc, 'get_settings_for_display' ) ) {
				foreach ( array( 'system_colors', 'custom_colors' ) as $group ) {
					$rows = $kit_doc->get_settings_for_display( $group );
					if ( is_array( $rows ) ) {
						foreach ( $rows as $color ) {
							$color_rows[] = $color;
						}
					}
				}
			}
		}
		if ( empty( $color_rows ) ) {
			$kit_id = (int) get_option( 'elementor_active_kit' );
			if ( $kit_id < 1 ) {
				return array();
			}
			$settings = get_post_meta( $kit_id, '_elementor_page_settings', true );
			if ( is_string( $settings ) && '' !== $settings ) {
				$maybe = maybe_unserialize( $settings );
				if ( is_array( $maybe ) ) {
					$settings = $maybe;
				} else {
					$json     = json_decode( $settings, true );
					$settings = is_array( $json ) ? $json : array();
				}
			}
			if ( ! is_array( $settings ) ) {
				return array();
			}
			foreach ( array( 'system_colors', 'custom_colors' ) as $group ) {
				if ( empty( $settings[ $group ] ) || ! is_array( $settings[ $group ] ) ) {
					continue;
				}
				foreach ( $settings[ $group ] as $color ) {
					$color_rows[] = $color;
				}
			}
		}
		$by_id = array();
		foreach ( $color_rows as $color ) {
			if ( ! is_array( $color ) || ! isset( $color['_id'], $color['color'] ) ) {
				continue;
			}
			$id  = strtolower( (string) $color['_id'] );
			$hex = sanitize_hex_color( (string) $color['color'] );
			if ( $hex && ! isset( $by_id[ $id ] ) ) {
				$by_id[ $id ] = $hex;
			}
		}
		return $by_id;
	}
}

if ( ! function_exists( 'wi_builder_elementor_global_id' ) ) {
	/**
	 * Parse the colour id from an Elementor `__globals__` reference (#A1095).
	 * e.g. "globals/colors?id=primary" => "primary"; "…id=1a2b3c4" => "1a2b3c4".
	 *
	 * @param mixed $ref Global reference string.
	 * @return string Lowercase id, or '' when not a colour global.
	 */
	function wi_builder_elementor_global_id( $ref ) {
		if ( ! is_string( $ref ) || '' === $ref ) {
			return '';
		}
		if ( preg_match( '/[?&]id=([a-z0-9_-]+)/i', $ref, $m ) ) {
			return strtolower( $m[1] );
		}
		return '';
	}
}

if ( ! function_exists( 'wi_builder_color_pack_elementor' ) ) {
	/**
	 * Candidate colour packs from the active Elementor kit global colours (#A1089).
	 * Elementor palettes have no background role, so background stays white; each distinct
	 * brand colour becomes its own pack so the admin can pick which one is the button.
	 * These are the *site kit* colours — they can differ from what any single page shows,
	 * so #A1095 adds page-specific packs on top via wi_builder_color_pack_elementor_page().
	 *
	 * @return array<int,array<string,string>> Up to three packs (may be empty).
	 */
	function wi_builder_color_pack_elementor() {
		$by_id = wi_builder_elementor_kit_colors_by_id();
		if ( empty( $by_id ) ) {
			return array();
		}
		$text = '';
		foreach ( array( 'text', 'secondary' ) as $k ) {
			if ( ! empty( $by_id[ $k ] ) ) {
				$text = $by_id[ $k ];
				break;
			}
		}
		$text   = $text ? $text : '#000000';
		$text   = wi_builder_ensure_contrast_text( $text, '#ffffff' );
		$labels = array(
			'primary'   => __( 'Primary', 'webinar-ignition' ),
			'accent'    => __( 'Accent', 'webinar-ignition' ),
			'secondary' => __( 'Secondary', 'webinar-ignition' ),
		);
		$packs = array();
		$seen  = array();
		foreach ( array( 'primary', 'accent', 'secondary' ) as $role_id ) {
			if ( empty( $by_id[ $role_id ] ) ) {
				continue;
			}
			$button = $by_id[ $role_id ];
			if ( isset( $seen[ $button ] ) ) {
				continue;
			}
			$seen[ $button ] = 1;
			$packs[]         = array(
				'builder'     => 'Elementor',
				'source'      => 'kit',
				/* translators: %s: Elementor kit colour role (Primary/Accent/Secondary). */
				'label'       => sprintf( __( 'Site kit: %s', 'webinar-ignition' ), $labels[ $role_id ] ),
				'background'  => '#ffffff',
				'text'        => $text,
				'button_fill' => $button,
				'button_text' => wi_builder_readable_text_color( $button ),
			);
		}
		return $packs;
	}
}

if ( ! function_exists( 'wi_builder_extract_page_colors_elementor' ) ) {
	/**
	 * Structural colour extraction from a single Elementor page's `_elementor_data` (#A1095).
	 *
	 * Kit globals ≠ what a page actually looks like, so this walks the page's own element tree
	 * and assigns colours by element semantics (not by frequency): the first solid section /
	 * container background, the first button widget's fill + text, and the first heading /
	 * text-editor colour. `__globals__` references are resolved against the active kit palette.
	 * Only concrete solid hex values are taken (gradients / rgba / CSS classes are skipped) so a
	 * wrong colour is never imported. Roles that cannot be read are simply left out — the caller
	 * decides whether the partial result is worth offering (never invent a hue).
	 *
	 * Note: Elementor "Atomic" (e-button) widgets colour via local CSS classes, not inline
	 * settings, so those pages yield no button_fill here by design.
	 *
	 * @param int $post_id Page ID to read.
	 * @return array<string,string> Any of background/text/button_fill/button_text (partial).
	 */
	function wi_builder_extract_page_colors_elementor( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return array();
		}
		if ( ! defined( 'ELEMENTOR_VERSION' ) && ! class_exists( '\Elementor\Plugin', false ) ) {
			return array();
		}
		$raw = get_post_meta( $post_id, '_elementor_data', true );
		if ( empty( $raw ) ) {
			return array();
		}
		$data = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		if ( ! is_array( $data ) ) {
			return array();
		}
		$kit   = wi_builder_elementor_kit_colors_by_id();
		$found = array();

		$resolve = function ( $settings, $globals, $key ) use ( $kit ) {
			if ( isset( $globals[ $key ] ) ) {
				$id = wi_builder_elementor_global_id( $globals[ $key ] );
				if ( '' !== $id && ! empty( $kit[ $id ] ) ) {
					return $kit[ $id ];
				}
			}
			if ( isset( $settings[ $key ] ) && is_string( $settings[ $key ] ) ) {
				return sanitize_hex_color( $settings[ $key ] );
			}
			return '';
		};

		$walk = function ( $elements ) use ( &$walk, &$found, $resolve ) {
			foreach ( (array) $elements as $el ) {
				if ( ! is_array( $el ) ) {
					continue;
				}
				$settings = ( isset( $el['settings'] ) && is_array( $el['settings'] ) ) ? $el['settings'] : array();
				$globals  = ( isset( $settings['__globals__'] ) && is_array( $settings['__globals__'] ) ) ? $settings['__globals__'] : array();
				$eltype   = isset( $el['elType'] ) ? (string) $el['elType'] : '';
				$wtype    = isset( $el['widgetType'] ) ? (string) $el['widgetType'] : '';

				// Background: first solid section / container / column background.
				if ( empty( $found['background'] ) && in_array( $eltype, array( 'section', 'container', 'column' ), true ) ) {
					$bg_type = isset( $settings['background_background'] ) ? (string) $settings['background_background'] : '';
					if ( 'classic' === $bg_type || '' === $bg_type ) {
						$bg = $resolve( $settings, $globals, 'background_color' );
						if ( $bg ) {
							$found['background'] = $bg;
						}
					}
				}

				// Button widget: fill + text.
				if ( 'button' === $wtype ) {
					if ( empty( $found['button_fill'] ) ) {
						foreach ( array( 'button_background_color', 'background_color' ) as $bk ) {
							$bf = $resolve( $settings, $globals, $bk );
							if ( $bf ) {
								$found['button_fill'] = $bf;
								break;
							}
						}
					}
					if ( empty( $found['button_text'] ) ) {
						foreach ( array( 'button_text_color', 'text_color' ) as $tk ) {
							$bt = $resolve( $settings, $globals, $tk );
							if ( $bt ) {
								$found['button_text'] = $bt;
								break;
							}
						}
					}
				}

				// Body text: first heading / text-editor colour.
				if ( empty( $found['text'] ) ) {
					if ( 'heading' === $wtype ) {
						$tc = $resolve( $settings, $globals, 'title_color' );
						if ( $tc ) {
							$found['text'] = $tc;
						}
					} elseif ( 'text-editor' === $wtype ) {
						$tc = $resolve( $settings, $globals, 'text_color' );
						if ( $tc ) {
							$found['text'] = $tc;
						}
					}
				}

				if ( ! empty( $el['elements'] ) ) {
					$walk( $el['elements'] );
				}
			}
		};
		$walk( $data );

		// Fallback: Elementor post CSS (classic saved colours often land here, not only in JSON).
		if ( empty( $found['button_fill'] ) ) {
			$upload = wp_upload_dir();
			if ( empty( $upload['error'] ) && ! empty( $upload['basedir'] ) ) {
				$css_file = trailingslashit( $upload['basedir'] ) . 'elementor/css/post-' . $post_id . '.css';
				if ( is_readable( $css_file ) ) {
					$css = (string) file_get_contents( $css_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
					if ( preg_match( '/\.elementor-button[^{]*\{[^}]*background(?:-color)?:\s*(#[0-9a-fA-F]{3,8})/i', $css, $m ) ) {
						$bf = sanitize_hex_color( $m[1] );
						if ( $bf ) {
							$found['button_fill'] = $bf;
						}
					}
					if ( empty( $found['text'] ) && preg_match( '/\.elementor-heading-title[^{]*\{[^}]*color:\s*(#[0-9a-fA-F]{3,8})/i', $css, $m2 ) ) {
						$tc = sanitize_hex_color( $m2[1] );
						if ( $tc ) {
							$found['text'] = $tc;
						}
					}
				}
			}
		}

		return $found;
	}
}

if ( ! function_exists( 'wi_builder_color_pack_elementor_page' ) ) {
	/**
	 * A single "This page" colour pack from a chosen Elementor registration page (#A1095).
	 *
	 * Requires a real page button colour: the button is the unambiguous brand signal and the
	 * whole point of the import, so with no readable button we offer nothing rather than guess
	 * (Site kit packs stay available as the secondary option). Background falls back to white and
	 * button/text fall back to a contrast-legible black/white — never an invented hue.
	 *
	 * @param int $post_id Page ID.
	 * @return array<int,array<string,string>> Zero or one pack.
	 */
	function wi_builder_color_pack_elementor_page( $post_id ) {
		$found = wi_builder_extract_page_colors_elementor( $post_id );
		if ( empty( $found['button_fill'] ) ) {
			return array();
		}
		$background  = ! empty( $found['background'] ) ? $found['background'] : '#ffffff';
		$button_fill = $found['button_fill'];
		$text        = ! empty( $found['text'] ) ? $found['text'] : '';
		$text        = wi_builder_ensure_contrast_text( $text, $background );
		$button_text = ! empty( $found['button_text'] ) ? $found['button_text'] : wi_builder_readable_text_color( $button_fill );
		$button_text = wi_builder_ensure_contrast_text( $button_text, $button_fill );

		return array(
			array(
				'builder'     => 'Elementor',
				'source'      => 'page',
				'label'       => __( 'This page', 'webinar-ignition' ),
				'background'  => $background,
				'text'        => $text,
				'button_fill' => $button_fill,
				'button_text' => $button_text,
			),
		);
	}
}

if ( ! function_exists( 'wi_builder_get_color_packs' ) ) {
	/**
	 * Up to three detected page-builder colour packs for the create-flow import helper (#A1089).
	 * Each pack has builder/label plus background/text/button_fill/button_text hex roles.
	 *
	 * Only Elementor exposes a stable, readable global-colour palette. Thrive and WPBakery keep
	 * their palettes in version-specific serialized blobs with no reliable role mapping, so they
	 * are not scraped here (importing a wrong colour is worse than importing none). The create-flow
	 * UI renders any additional packs generically, so a Thrive/WPBakery detector can slot in above
	 * once a reliable source is confirmed. FSE / Gutenberg stays the source of truth.
	 *
	 * @return array<int,array<string,string>>
	 */
	function wi_builder_get_color_packs() {
		$packs = array();
		if ( function_exists( 'wi_builder_color_pack_elementor' ) ) {
			foreach ( wi_builder_color_pack_elementor() as $pack ) {
				$packs[] = $pack;
			}
		}
		return array_slice( $packs, 0, 3 );
	}
}

if ( ! function_exists( 'wi_builder_extract_page_colors_generic' ) ) {
	/**
	 * Generic colour extraction from the rendered page HTML — fallback for non-Elementor
	 * sites (Gutenberg/classic themes, WPBakery/Thrive/Divi, tasteWP hosts) where
	 * `_elementor_data` meta does not exist (#A1073e).
	 *
	 * Strategy, ordered by reliability:
	 *  1. Gutenberg / FSE global style CSS variables: `--wp--preset--color--{role}`
	 *     (primary / secondary / accent / …) exposed by the theme's `wp_get_global_styles`.
	 *  2. Inline `<style>` blocks + any stylesheet the page links that we can fetch, looking
	 *     for the first readable solid background/button/text colour.
	 * Only concrete solid hex values are taken (gradients / rgb(…) / classes are skipped), so
	 * a wrong colour is never imported. HTTP is fetched with wp_remote_get (cURL), which works
	 * on hosts that disable allow_url_fopen / file_get_contents (tasteWP PHP security).
	 *
	 * @param int $post_id Page ID to read.
	 * @return array<string,string> Any of background/text/button_fill/button_text (partial).
	 */
	function wi_builder_extract_page_colors_generic( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return array();
		}
		$url = get_permalink( $post_id );
		if ( ! $url ) {
			return array();
		}
		$found = array();

		// 1) Gutenberg / FSE global style variables for this site/theme (no HTTP needed).
		$by_role = array(); // slug => hex palette, reused by the page-class scan below.
		if ( function_exists( 'wp_get_global_styles' ) ) {
			$global_styles = wp_get_global_styles();
			$palette       = isset( $global_styles['color']['palette'] ) ? $global_styles['color']['palette'] : array();
			if ( ! is_array( $palette ) ) {
				$palette = array();
			}
			foreach ( $palette as $group ) {
				if ( ! is_array( $group ) || empty( $group['color'] ) ) {
					continue;
				}
				foreach ( $group['color'] as $color ) {
					if ( is_array( $color ) && isset( $color['slug'], $color['color'] ) ) {
						$hex = sanitize_hex_color( (string) $color['color'] );
						if ( $hex && ! isset( $by_role[ $color['slug'] ] ) ) {
							$by_role[ $color['slug'] ] = $hex;
						}
					}
				}
			}
			$button_roles = array( 'primary', 'accent', 'tertiary', 'vivid-purple', 'theme-1', 'main' );
			foreach ( $button_roles as $role ) {
				if ( ! empty( $by_role[ $role ] ) ) {
					$found['button_fill'] = $by_role[ $role ];
					break;
				}
			}
			$text_roles = array( 'contrast', 'foreground', 'secondary', 'text', 'heading' );
			foreach ( $text_roles as $role ) {
				if ( ! empty( $by_role[ $role ] ) ) {
					$found['text'] = $by_role[ $role ];
					break;
				}
			}
			$bg_roles = array( 'base', 'background', 'white' );
			foreach ( $bg_roles as $role ) {
				if ( ! empty( $by_role[ $role ] ) ) {
					$found['background'] = $by_role[ $role ];
					break;
				}
			}
		}

		// 2) Fetch the rendered page + linked stylesheets and scan for solid colours.
		$css_blob = '';
		$body     = '';
		$response = wp_remote_get( $url, array( 'timeout' => 15, 'redirection' => 5, 'sslverify' => true ) );
		if ( ! is_wp_error( $response ) ) {
			$body = wp_remote_retrieve_body( $response );
			if ( '' !== $body ) {
				// Inline <style> blocks.
				if ( preg_match_all( '/<style[^>]*>(.*?)<\/style>/is', $body, $m ) ) {
					$css_blob .= "\n" . implode( "\n", $m[1] );
				}
				// Linked stylesheets (same-origin only).
				if ( preg_match_all( '/<link[^>]+rel=["\']stylesheet["\'][^>]*>/i', $body, $links ) ) {
					foreach ( $links[0] as $link ) {
						if ( preg_match( '/href=["\']([^"\']+)["\']/', $link, $href ) ) {
							$sheet = strtok( wp_http_validate_url( $href[1] ) ? $href[1] : '', '?' );
							if ( ! $sheet ) {
								continue;
							}
							$sheet_host = wp_parse_url( $sheet, PHP_URL_HOST );
							$page_host  = wp_parse_url( $url, PHP_URL_HOST );
							if ( $sheet_host && $page_host && $sheet_host !== $page_host ) {
								continue; // external CDN/font stylesheets are too noisy.
							}
							$css_response = wp_remote_get( $sheet, array( 'timeout' => 10, 'sslverify' => true ) );
							if ( ! is_wp_error( $css_response ) ) {
								$sheet_body = wp_remote_retrieve_body( $css_response );
								if ( '' !== $sheet_body ) {
									$css_blob .= "\n" . $sheet_body;
								}
							}
						}
					}
				}
			}
		}

		if ( '' !== $css_blob ) {
			// Gutenberg preset variables in CSS: --wp--preset--color--{role}: #hex.
			if ( empty( $found['button_fill'] ) ) {
				$roles = array( 'primary', 'accent', 'tertiary' );
				foreach ( $roles as $role ) {
					if ( preg_match( '/--wp--preset--color--' . preg_quote( $role, '/' ) . '\s*:\s*(#[0-9a-fA-F]{3,8})/', $css_blob, $mc ) ) {
						$hex = sanitize_hex_color( $mc[1] );
						if ( $hex ) {
							$found['button_fill'] = $hex;
							break;
						}
					}
				}
			}
			// Button background (any .btn / .button / a[class*=button] rule).
			if ( empty( $found['button_fill'] ) ) {
				if ( preg_match( '/\.(?:btn|button|wp-block-button__link)[^{}]*\{[^}]*background(?:-color)?:\s*(#[0-9a-fA-F]{3,8})/i', $css_blob, $mb ) ) {
					$hex = sanitize_hex_color( $mb[1] );
					if ( $hex ) {
						$found['button_fill'] = $hex;
					}
				}
			}
			// First solid body/section background.
			if ( empty( $found['background'] ) ) {
				if ( preg_match( '/body[^{}]*\{[^}]*background(?:-color)?:\s*(#[0-9a-fA-F]{3,8})/i', $css_blob, $mbg ) ) {
					$hex = sanitize_hex_color( $mbg[1] );
					if ( $hex ) {
						$found['background'] = $hex;
					}
				}
			}
		}

		// 3) Page-specific colours from the rendered HTML. FSE/Gutenberg blocks carry
		//    preset classes like `has-accent-4-color` / `has-accent-5-background-color`,
		//    which point into the SAME palette as step 1 — but they reflect THIS page's
		//    actual usage (a landing page can pick very different presets than the site
		//    front page). Count occurrences and pick the most frequent for each role, so
		//    the extracted palette follows the page, not the whole site (#A1073e).
		if ( '' !== $body && ! empty( $by_role ) ) {
			$count_bg  = array();
			$count_text = array();
			$count_fill = array();
			if ( preg_match_all( '/class="[^"]*\bhas-([a-z0-9-]+)-background-color\b[^"]*"/i', $body, $mb ) ) {
				foreach ( $mb[1] as $slug ) {
					$slug = strtolower( $slug );
					if ( isset( $by_role[ $slug ] ) ) {
						$count_bg[ $slug ] = isset( $count_bg[ $slug ] ) ? $count_bg[ $slug ] + 1 : 1;
					}
				}
			}
			if ( preg_match_all( '/class="[^"]*\bhas-([a-z0-9-]+)-color\b[^"]*"/i', $body, $mt ) ) {
				foreach ( $mt[1] as $slug ) {
					$slug = strtolower( $slug );
					if ( isset( $by_role[ $slug ] ) ) {
						$count_text[ $slug ] = isset( $count_text[ $slug ] ) ? $count_text[ $slug ] + 1 : 1;
					}
				}
			}
			// Buttons use the `.wp-block-button__link` element; count its text colour too.
			if ( preg_match_all( '/wp-block-button__link[^>]*class="[^"]*\bhas-([a-z0-9-]+)-color\b/i', $body, $mbtn ) ) {
				foreach ( $mbtn[1] as $slug ) {
					$slug = strtolower( $slug );
					if ( isset( $by_role[ $slug ] ) ) {
						$count_fill[ $slug ] = isset( $count_fill[ $slug ] ) ? $count_fill[ $slug ] + 1 : 1;
					}
				}
			}
			$top_slug = function ( $counts ) {
				$best_slug = '';
				$best_n    = 0;
				foreach ( $counts as $slug => $n ) {
					if ( $n > $best_n ) {
						$best_slug = $slug;
						$best_n    = $n;
					}
				}
				return $best_slug;
			};
			if ( empty( $found['background'] ) ) {
				$slug = $top_slug( $count_bg );
				if ( $slug ) {
					$found['background'] = $by_role[ $slug ];
				}
			}
			if ( empty( $found['text'] ) ) {
				$slug = $top_slug( $count_text );
				if ( $slug ) {
					$found['text'] = $by_role[ $slug ];
				}
			}
			// Buttons: prefer a slug used on a button; fall back to the top text slug.
			$button_slug = $top_slug( $count_fill );
			if ( ! $button_slug ) {
				$button_slug = $top_slug( $count_text );
			}
			if ( empty( $found['button_fill'] ) && $button_slug ) {
				$found['button_fill'] = $by_role[ $button_slug ];
			}
		}

		return $found;
	}
}

if ( ! function_exists( 'wi_builder_color_pack_page_generic' ) ) {
	/**
	 * A single "This page" colour pack from a non-Elementor page, built from the generic
	 * HTML/CSS extraction (#A1073e). Mirrors wi_builder_color_pack_elementor_page(): a real
	 * button colour is required; background/text/button-text fall back to legible defaults.
	 *
	 * @param int $post_id Page ID.
	 * @return array<int,array<string,string>> Zero or one pack.
	 */
	function wi_builder_color_pack_page_generic( $post_id ) {
		$found = wi_builder_extract_page_colors_generic( $post_id );
		if ( empty( $found['button_fill'] ) ) {
			return array();
		}
		$background  = ! empty( $found['background'] ) ? $found['background'] : '#ffffff';
		$button_fill = $found['button_fill'];
		$text        = ! empty( $found['text'] ) ? $found['text'] : '';
		$text        = wi_builder_ensure_contrast_text( $text, $background );
		$button_text = ! empty( $found['button_text'] ) ? $found['button_text'] : wi_builder_readable_text_color( $button_fill );
		$button_text = wi_builder_ensure_contrast_text( $button_text, $button_fill );

		return array(
			array(
				'builder'     => __( 'Page', 'webinar-ignition' ),
				'source'      => 'page',
				'label'       => __( 'This page', 'webinar-ignition' ),
				'background'  => $background,
				'text'        => $text,
				'button_fill' => $button_fill,
				'button_text' => $button_text,
			),
		);
	}
}

if ( ! function_exists( 'wi_builder_ajax_page_color_packs' ) ) {
	/**
	 * AJAX: "This page" colour pack for a chosen registration page (#A1095, #A1073e).
	 * Elementor pages use their structural element tree; every other page (Gutenberg,
	 * classic theme, WPBakery/Thrive/Divi, tasteWP hosts) falls back to generic HTML/CSS
	 * extraction. Only page-derived packs are returned here; the site-kit packs stay in
	 * their own static strip (labelled "Site kit — …") so the two sources never duplicate.
	 *
	 * @return void
	 */
	function wi_builder_ajax_page_color_packs() {
		check_ajax_referer( 'wi_fse_colors', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		if ( $post_id < 1 || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( null, 403 );
		}
		$packs = array();
		if ( function_exists( 'wi_builder_color_pack_elementor_page' ) ) {
			foreach ( wi_builder_color_pack_elementor_page( $post_id ) as $pack ) {
				$packs[] = $pack;
			}
		}
		if ( empty( $packs ) && function_exists( 'wi_builder_color_pack_page_generic' ) ) {
			foreach ( wi_builder_color_pack_page_generic( $post_id ) as $pack ) {
				$packs[] = $pack;
			}
		}
		$message = '';
		if ( empty( $packs ) ) {
			$message = __( 'We could not read solid colors from this page (no Elementor data and the rendered page had no readable solid brand color). Shrink this window, use Pick from screen on your page, or paste a hex color, and we build your set from that.', 'webinar-ignition' );
		}
		wp_send_json_success(
			array(
				'packs'   => $packs,
				'message' => $message,
			)
		);
	}
	add_action( 'wp_ajax_wi_builder_page_colors', 'wi_builder_ajax_page_color_packs' );
}

if ( ! function_exists( 'wi_builder_brand_source_urls' ) ) {
	/**
	 * Shared: resolve the current site logo / favicon (site icon) URLs so the create
	 * wizard and its AJAX handlers agree on what to sample (#A1073b/#A1073c).
	 *
	 * The icon (favicon) is served at a small size so the browser never pulls the full
	 * (e.g. 400px+) original, and so the sampled thumbnail stays small.
	 *
	 * @return array{logo_url:string,icon_url:string}
	 */
	function wi_builder_brand_source_urls() {
		$logo_id = (int) get_theme_mod( 'custom_logo' );
		if ( ! $logo_id ) {
			$logo_id = (int) get_option( 'site_logo' );
		}
		return array(
			'logo_url' => $logo_id ? (string) wp_get_attachment_image_url( $logo_id, 'medium' ) : '',
			// Small favicon version (48px) — the full site icon can be 512px+.
			'icon_url' => function_exists( 'get_site_icon_url' ) ? get_site_icon_url( 48 ) : '',
		);
	}
}

if ( ! function_exists( 'wi_builder_brand_pack_color' ) ) {
	/**
	 * Resolve a brand image (logo/favicon) to its dominant brand color and return a
	 * ready color pack. Done server-side so it works even when the image is served
	 * cross-origin (Canvas getImageData would be tainted and throw) (#A1073d).
	 *
	 * @param string $kind 'logo' or 'icon'.
	 * @return array{source:string,label:string,thumb:string,background:string,text:string,heading:string,button_fill:string,button_text:string}|null
	 */
	function wi_builder_brand_pack_color( $kind ) {
		$kind    = ( 'icon' === $kind ) ? 'icon' : 'logo';
		$urls    = wi_builder_brand_source_urls();
		$url     = 'icon' === $kind ? $urls['icon_url'] : $urls['logo_url'];
		$label   = 'icon' === $kind ? __( 'From your favicon', 'webinar-ignition' ) : __( 'From your logo', 'webinar-ignition' );
		if ( '' === $url ) {
			return null;
		}
		$attachment_id = 0;
		if ( 'icon' === $kind ) {
			$attachment_id = (int) get_option( 'site_icon' );
		} else {
			$attachment_id = (int) get_theme_mod( 'custom_logo' );
			if ( ! $attachment_id ) {
				$attachment_id = (int) get_option( 'site_logo' );
			}
		}
		$file = $attachment_id ? get_attached_file( $attachment_id ) : '';
		// Sample directly from the original attachment. We intentionally do NOT run the
		// resize through WP_Image_Editor: GD fills transparent pixels with black when
		// downsampling a palette PNG, which turns a transparent-backed favicon into a
		// near-black dominant colour. Sampling the original with alpha-aware handling
		// (composited over white) keeps the true brand colour (#A1073e).
		$fill = ( $file && is_file( $file ) ) ? wi_builder_dominant_color_from_file( $file ) : '';
		if ( '' === $fill ) {
			return null;
		}
		return array(
			'source'       => $kind,
			'label'        => $label,
			'thumb'        => $url,
			'background'   => '#ffffff',
			'text'         => '#1d2327',
			'heading'      => '#1d2327',
			'button_fill'  => $fill,
			'button_text'  => wi_contrast_text_color( $fill ),
		);
	}
}

if ( ! function_exists( 'wi_builder_dominant_color_from_file' ) ) {
	/**
	 * Dominant brand color of a local image file (all non near-white / near-black
	 * pixels, most frequent wins — no averaging/mixing).
	 *
	 * @param string $file Absolute path to a readable image.
	 * @return string Hex color, or '' on failure.
	 */
	function wi_builder_dominant_color_from_file( $file ) {
		if ( ! $file || ! is_file( $file ) || ! function_exists( 'imagecreatefromstring' ) ) {
			return '';
		}
		$data = @file_get_contents( $file );
		if ( false === $data ) {
			return '';
		}
		$im = @imagecreatefromstring( $data );
		if ( ! $im ) {
			return '';
		}
		$w = imagesx( $im );
		$h = imagesy( $im );
		if ( $w < 1 || $h < 1 ) {
			imagedestroy( $im );
			return '';
		}
		// Downscale a big icon to ~64px so counting stays fast and reliable.
		// Flatten transparency over white: GD otherwise composites transparent pixels
		// onto black when downsampling, turning a transparent-backed logo/favicon into
		// a near-black dominant colour (#A1073e).
		if ( $w > 64 || $h > 64 ) {
			$nw = 64;
			$nh = max( 1, (int) round( $h * ( $nw / $w ) ) );
			$small = imagecreatetruecolor( $nw, $nh );
			$white = imagecolorallocate( $small, 255, 255, 255 );
			imagefill( $small, 0, 0, $white );
			imagealphablending( $small, true );
			imagesavealpha( $small, false );
			imagecopyresampled( $small, $im, 0, 0, 0, 0, $nw, $nh, $w, $h );
			imagedestroy( $im );
			$im = $small;
			$w = $nw;
			$h = $nh;
		}
		$counts = array();
		for ( $y = 0; $y < $h; $y++ ) {
			for ( $x = 0; $x < $w; $x++ ) {
				$rgb = imagecolorat( $im, $x, $y );
				$r   = ( $rgb >> 16 ) & 0xFF;
				$g   = ( $rgb >> 8 ) & 0xFF;
				$b   = $rgb & 0xFF;
				$max = max( $r, $g, $b );
				$min = min( $r, $g, $b );
				$sat = $max - $min;
				// Skip near-white / near-black / greys without a real hue.
				if ( $max > 245 && $sat < 18 ) {
					continue;
				}
				if ( $max < 28 && $sat < 18 ) {
					continue;
				}
				if ( $sat < 18 ) {
					continue;
				}
				$key = ( $r >> 4 ) . ',' . ( $g >> 4 ) . ',' . ( $b >> 4 );
				if ( ! isset( $counts[ $key ] ) ) {
					$counts[ $key ] = array( 'n' => 0, 'r' => 0, 'g' => 0, 'b' => 0, 'sat' => 0 );
				}
				$counts[ $key ]['n'] += 1;
				$counts[ $key ]['r'] += $r;
				$counts[ $key ]['g'] += $g;
				$counts[ $key ]['b'] += $b;
				$counts[ $key ]['sat'] += $sat;
			}
		}
		imagedestroy( $im );
		$best_key = '';
		$best_n   = 0;
		$best_sat = 0;
		foreach ( $counts as $key => $c ) {
			if ( $c['n'] > $best_n || ( $c['n'] === $best_n && $c['sat'] > $best_sat ) ) {
				$best_n   = $c['n'];
				$best_key = $key;
				$best_sat = $c['sat'];
			}
		}
		if ( '' === $best_key ) {
			return '';
		}
		$parts = array_map( 'intval', explode( ',', $best_key ) );
		$fill  = $counts[ $best_key ];
		$avg_r = (int) round( $fill['r'] / $fill['n'] );
		$avg_g = (int) round( $fill['g'] / $fill['n'] );
		$avg_b = (int) round( $fill['b'] / $fill['n'] );
		unset( $parts );
		return sprintf( '#%02x%02x%02x', $avg_r, $avg_g, $avg_b );
	}
}

if ( ! function_exists( 'wi_contrast_text_color' ) ) {
	/**
	 * White or near-black text on a hex background (luminance threshold).
	 *
	 * @param string $hex #rrggbb.
	 * @return string '#ffffff' or '#1d2327'.
	 */
	function wi_contrast_text_color( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 6 !== strlen( $hex ) ) {
			return '#1d2327';
		}
		$r = hexdec( substr( $hex, 0, 2 ) );
		$g = hexdec( substr( $hex, 2, 2 ) );
		$b = hexdec( substr( $hex, 4, 2 ) );
		$l = 0.299 * $r + 0.587 * $g + 0.114 * $b;
		return $l > 150 ? '#1d2327' : '#ffffff';
	}
}

if ( ! function_exists( 'wi_builder_ajax_brand_color' ) ) {
	/**
	 * AJAX: build a ready color pack from the site logo or favicon, server-side.
	 * CORS-safe where the Canvas client-side sampler would fail (#A1073d).
	 *
	 * @return void
	 */
	function wi_builder_ajax_brand_color() {
		check_ajax_referer( 'wi_fse_colors', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$kind  = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
		$pack  = wi_builder_brand_pack_color( $kind );
		$urls  = wi_builder_brand_source_urls();
		if ( ! $pack ) {
			wp_send_json_error( null, 404 );
		}
		wp_send_json_success(
			array(
				'pack'    => $pack,
				'logo_url' => $urls['logo_url'],
				'icon_url' => $urls['icon_url'],
			)
		);
	}
	add_action( 'wp_ajax_wi_brand_color', 'wi_builder_ajax_brand_color' );
}

if ( ! function_exists( 'wi_builder_ajax_brand_sources' ) ) {
	/**
	 * AJAX: current brand colour source (site logo or site icon/favicon) so the create
	 * wizard can re-sample colours in place when the user returns from Appearance → Customize,
	 * without a reload and without persisting anything to the DB (#A1073b).
	 *
	 * @return void
	 */
	function wi_builder_ajax_brand_sources() {
		check_ajax_referer( 'wi_fse_colors', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$urls     = wi_builder_brand_source_urls();
		wp_send_json_success(
			array(
				'logo_url' => $urls['logo_url'],
				'icon_url' => $urls['icon_url'],
			)
		);
	}
	add_action( 'wp_ajax_wi_brand_sources', 'wi_builder_ajax_brand_sources' );
}

if ( ! function_exists( 'wi_builder_ajax_set_brand' ) ) {
	/**
	 * AJAX: set the site brand image (site logo OR site icon/favicon) straight from the
	 * create wizard, so a user is not forced to dig through Appearance → Customize
	 * (#A1073c). Logs into the normal WP settings (custom_logo theme mod / site_icon
	 * option); the wizard then re-samples the brand colours live.
	 *
	 * @return void
	 */
	function wi_builder_ajax_set_brand() {
		check_ajax_referer( 'wi_fse_colors', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$kind          = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
		$attachment_id = isset( $_POST['attachment_id'] ) ? absint( wp_unslash( $_POST['attachment_id'] ) ) : 0;
		if ( ! in_array( $kind, array( 'logo', 'icon' ), true ) || $attachment_id < 1 ) {
			wp_send_json_error( null, 400 );
		}
		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			wp_send_json_error( null, 400 );
		}
		if ( 'logo' === $kind ) {
			set_theme_mod( 'custom_logo', $attachment_id );
		} else {
			// Mirror what the Customizer does for the site icon so get_site_icon_url()
			// resolves the 512px version (and the 48px favicon) that the wizard samples.
			update_option( 'site_icon', $attachment_id );
			if ( function_exists( 'wp_generate_attachment_metadata' ) ) {
				require_once ABSPATH . 'wp-admin/includes/image.php';
				$file = get_attached_file( $attachment_id );
				if ( $file ) {
					$meta = wp_generate_attachment_metadata( $attachment_id, $file );
					if ( $meta ) {
						wp_update_attachment_metadata( $attachment_id, $meta );
					}
				}
			}
		}
		$urls = wi_builder_brand_source_urls();
		wp_send_json_success(
			array(
				'logo_url' => $urls['logo_url'],
				'icon_url' => $urls['icon_url'],
			)
		);
	}
	add_action( 'wp_ajax_wi_set_brand', 'wi_builder_ajax_set_brand' );
}

if ( ! function_exists( 'wi_fse_ajax_confirm_colors' ) ) {
	/**
	 * AJAX: persist the admin's "These are my colors" confirmation (#A1079).
	 *
	 * @return void
	 */
	function wi_fse_ajax_confirm_colors() {
		check_ajax_referer( 'wi_fse_colors', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$roles = array();
		foreach ( array( 'background', 'text', 'button_fill', 'button_text' ) as $role ) {
			if ( isset( $_POST[ $role ] ) ) {
				$roles[ $role ] = sanitize_text_field( wp_unslash( $_POST[ $role ] ) );
			}
		}
		$mirror = null;
		if ( function_exists( 'wi_fse_apply_global_color_pack' ) ) {
			$res = wi_fse_apply_global_color_pack( $roles, true );
			if ( empty( $res['ok'] ) ) {
				wp_send_json_error( null, 400 );
			}
			if ( ! empty( $res['mirror'] ) && is_array( $res['mirror'] ) ) {
				$mirror = $res['mirror'];
			}
		} elseif ( ! wi_fse_save_confirmed_colors( $roles ) ) {
			wp_send_json_error( null, 400 );
		}
		$colors  = wi_fse_get_confirmed_colors();
		$payload = is_array( $colors ) ? $colors : array();
		// #Farben-global (2026-09-13): den Spiegel-Status mitgeben, damit der Wizard/Agent ehrlich
		// sagen kann, ob die Site-Editor-Palette ("Farbuebersicht") mitgezogen wurde oder nicht.
		if ( is_array( $mirror ) ) {
			$payload['palette_mirror'] = $mirror;
		}
		wp_send_json_success( $payload );
	}
	add_action( 'wp_ajax_wi_fse_confirm_colors', 'wi_fse_ajax_confirm_colors' );
}

if ( ! function_exists( 'wi_post_is_wi_gutenberg_owned' ) ) {
	/**
	 * WI owns this page as Gutenberg content (_wi_page_mode=gutenberg).
	 * Not gb_sc_custom (those stay with the host page builder).
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	function wi_post_is_wi_gutenberg_owned( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return false;
		}
		if ( ! metadata_exists( 'post', $post_id, '_wi_page_mode' ) ) {
			return false;
		}
		return 'gutenberg' === (string) get_post_meta( $post_id, '_wi_page_mode', true );
	}
}

if ( ! function_exists( 'wi_post_should_use_block_editor' ) ) {
	/**
	 * True when a WI page must be edited in the block editor.
	 *
	 * Two cases:
	 *  - WI-owned Gutenberg page (`_wi_page_mode=gutenberg`) — the historic rule.
	 *  - Generic content-model rule (§48): any WI page (carries `_wi_page_mode` or a campaign link)
	 *    whose raw content is Gutenberg block grammar and that no known full-page builder owns.
	 *    `gb_sc_custom` pages land here: the host picked "custom SC" but built the page with
	 *    Gutenberg, so Elementor/Kubio must not push it into the classic editor or their own editor.
	 *    A real builder layout (Elementor with `_elementor_data`, Divi, Thrive, …) is respected.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	function wi_post_should_use_block_editor( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return false;
		}
		if ( function_exists( 'wi_post_is_wi_gutenberg_owned' ) && wi_post_is_wi_gutenberg_owned( $post_id ) ) {
			return true;
		}
		$is_wi_page = metadata_exists( 'post', $post_id, '_wi_page_mode' )
			|| '' !== (string) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
		if ( ! $is_wi_page ) {
			return false;
		}
		if ( function_exists( 'webinarignition_page_full_page_builder_meta' )
			&& '' !== (string) webinarignition_page_full_page_builder_meta( $post_id ) ) {
			return false;
		}
		return function_exists( 'webinarignition_page_content_is_gutenberg' )
			&& webinarignition_page_content_is_gutenberg( $post_id );
	}
}

if ( ! function_exists( 'wi_force_block_editor_for_wi_gutenberg_pages' ) ) {
	/**
	 * Keep the ~5 min Gutenberg path: force the block editor on WI Gutenberg pages.
	 *
	 * @param bool     $use  Whether to use the block editor.
	 * @param \WP_Post $post Post object.
	 * @return bool
	 */
	function wi_force_block_editor_for_wi_gutenberg_pages( $use, $post ) {
		$post_id = ( $post instanceof WP_Post ) ? (int) $post->ID : 0;
		if ( $post_id > 0 && function_exists( 'wi_post_should_use_block_editor' ) && wi_post_should_use_block_editor( $post_id ) ) {
			return true;
		}
		return $use;
	}
	add_filter( 'use_block_editor_for_post', 'wi_force_block_editor_for_wi_gutenberg_pages', 100, 2 );
}

/*
 * #A1091 Detect & Rescue for WI Gutenberg-owned pages.
 *
 * Elementor soft-disable (#A1085 elementor/utils/is_post_support +
 * elementor/frontend/is_built_with_elementor filters that returned false for WI GB pages)
 * was reverted here (locked decision 2C). We no longer suppress third-party builders; instead
 * we watch owned pages, keep a last-good snapshot, and offer a one-time restore when another
 * editor takes over. use_block_editor_for_post stays forced above.
 */

if ( ! function_exists( 'wi_gb_content_has_wi_signature' ) ) {
	/**
	 * True when block markup still carries a WebinarIgnition registration/GB signature.
	 * Used to detect when a foreign builder has stripped WI content from an owned page.
	 *
	 * @param string $content Raw post_content.
	 * @return bool
	 */
	function wi_gb_content_has_wi_signature( $content ) {
		if ( ! is_string( $content ) || '' === $content ) {
			return false;
		}
		if ( false !== stripos( $content, 'wp:webinarignition/' ) ) {
			return true;
		}
		if ( (bool) preg_match( '/\[\s*webinarignition[a-z0-9_]*/i', $content ) ) {
			return true;
		}
		if ( (bool) preg_match( '/\[\s*wi_webinar_block\b/i', $content ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_gb_content_has_block_layout_structure' ) ) {
	/**
	 * True when markup carries real Gutenberg block STRUCTURE + layout, not just a bare
	 * shortcode dropped into a page-builder widget. #A1091 general rescue-ownership rule.
	 *
	 * Requires block-grammar markup (has_blocks() / "<!-- wp:") AND either a structural
	 * container (group/columns/cover/…) or more than one block, so thin builder pages that
	 * only echo a single shortcode do not qualify.
	 *
	 * @param string $content Raw post_content.
	 * @return bool
	 */
	function wi_gb_content_has_block_layout_structure( $content ) {
		if ( ! is_string( $content ) || '' === $content ) {
			return false;
		}
		$has_blocks = ( function_exists( 'has_blocks' ) && has_blocks( $content ) )
			|| false !== strpos( $content, '<!-- wp:' );
		if ( ! $has_blocks ) {
			return false;
		}
		// A structural container is real layout on its own.
		if ( (bool) preg_match( '/<!--\s*wp:(group|columns|column|cover|row|stack|template-part|media-text|buttons)\b/i', $content ) ) {
			return true;
		}
		// Otherwise require more than a single lone block.
		return preg_match_all( '/<!--\s+wp:[a-z][a-z0-9-]*\/?[a-z0-9-]*/i', $content ) >= 2;
	}
}

if ( ! function_exists( 'wi_post_has_rescueable_gb_layout' ) ) {
	/**
	 * General Rescue-ownership gate (#A1091, locked option C): a page is rescue-eligible when WI
	 * brought Gutenberg structure + layout into it, WITH OR WITHOUT the page-webinar-registration
	 * template, and even if it was previously classified as a custom shortcode page.
	 *
	 * We deliberately do NOT gate rescue on writing `_wi_page_mode=gutenberg` at TY create
	 * ("Markierung bei Create"): an admin can change or remove the template, and GB pages are all
	 * shortcode-based (AI, default templates, extra pages), so that meta is not a reliable ownership
	 * marker. Ownership is inferred from the stored layout instead — no backfill migration required.
	 *
	 * Eligible when ANY holds:
	 *  1. Legacy explicit ownership `_wi_page_mode=gutenberg` (meta persists through a takeover).
	 *  2. A last-good WI GB snapshot already exists — stay rescuesable after a foreign builder has
	 *     stripped the current content, so save_post can still flag the takeover.
	 *  3. Stored content carries real GB block structure + a WI signature (content heuristic).
	 *
	 * NOT eligible: thin builder-only pages with just a shortcode widget and no GB block structure.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	function wi_post_has_rescueable_gb_layout( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return false;
		}
		if ( function_exists( 'wi_post_is_wi_gutenberg_owned' ) && wi_post_is_wi_gutenberg_owned( $post_id ) ) {
			return true;
		}
		if ( metadata_exists( 'post', $post_id, '_wi_gb_layout_snapshot' ) ) {
			return true;
		}
		$content = (string) get_post_field( 'post_content', $post_id, 'raw' );
		if ( '' === $content ) {
			return false;
		}
		return function_exists( 'wi_gb_content_has_wi_signature' )
			&& wi_gb_content_has_wi_signature( $content )
			&& wi_gb_content_has_block_layout_structure( $content );
	}
}

if ( ! function_exists( 'wi_gb_capture_layout_snapshot_before_overwrite' ) ) {
	/**
	 * Before a WI-owned Gutenberg page is written, keep the current (healthy) content as
	 * the last-good snapshot. Runs before the update so a takeover cannot clobber the copy.
	 *
	 * @param int   $post_id Post ID being updated.
	 * @param array $data    Sanitized post data (unused; snapshot reads the stored copy).
	 * @return void
	 */
	function wi_gb_capture_layout_snapshot_before_overwrite( $post_id, $data = array() ) {
		unset( $data );
		$post_id = (int) $post_id;
		if ( $post_id < 1 || ! function_exists( 'wi_post_has_rescueable_gb_layout' ) || ! wi_post_has_rescueable_gb_layout( $post_id ) ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		// #A1091: never overwrite a restorable last-good snapshot (damaged GB saves must not replace it).
		if ( function_exists( 'wi_gb_snapshot_is_restorable' ) && wi_gb_snapshot_is_restorable( $post_id ) ) {
			return;
		}
		$old_content = (string) get_post_field( 'post_content', $post_id, 'raw' );
		if ( ! wi_gb_content_has_wi_signature( $old_content )
			|| ! wi_gb_content_has_block_layout_structure( $old_content ) ) {
			return;
		}
		if ( function_exists( 'wi_gb_content_is_strong_snapshot' ) && ! wi_gb_content_is_strong_snapshot( $old_content ) ) {
			return;
		}
		update_post_meta( $post_id, '_wi_gb_layout_snapshot', wp_slash( $old_content ) );
	}
	add_action( 'pre_post_update', 'wi_gb_capture_layout_snapshot_before_overwrite', 10, 2 );
}

if ( ! function_exists( 'wi_gb_content_is_strong_snapshot' ) ) {
	/**
	 * Stricter check before locking a last-good snapshot (#A1091).
	 * Requires named Gutenberg blocks (not only freeform / invalid leftovers).
	 *
	 * @param string $content Raw post_content.
	 * @return bool
	 */
	function wi_gb_content_is_strong_snapshot( $content ) {
		if ( ! wi_gb_content_has_wi_signature( $content )
			|| ! wi_gb_content_has_block_layout_structure( $content ) ) {
			return false;
		}
		if ( ! function_exists( 'parse_blocks' ) ) {
			return true;
		}
		$named = 0;
		foreach ( (array) parse_blocks( $content ) as $block ) {
			if ( ! empty( $block['blockName'] ) ) {
				$named++;
			}
		}
		return $named >= 1;
	}
}

if ( ! function_exists( 'wi_gb_maybe_seed_layout_snapshot' ) ) {
	/**
	 * Seed a last-good snapshot when a rescueable page is viewed and none exists yet.
	 * Covers AI/TY pages that already have layout but never got a meta ownership tag.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	function wi_gb_maybe_seed_layout_snapshot( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 || metadata_exists( 'post', $post_id, '_wi_gb_layout_snapshot' ) ) {
			return;
		}
		if ( ! function_exists( 'wi_post_has_rescueable_gb_layout' ) || ! wi_post_has_rescueable_gb_layout( $post_id ) ) {
			return;
		}
		$content = (string) get_post_field( 'post_content', $post_id, 'raw' );
		if ( ! wi_gb_content_has_wi_signature( $content )
			|| ! wi_gb_content_has_block_layout_structure( $content ) ) {
			return;
		}
		if ( function_exists( 'wi_gb_content_is_strong_snapshot' ) && ! wi_gb_content_is_strong_snapshot( $content ) ) {
			return;
		}
		update_post_meta( $post_id, '_wi_gb_layout_snapshot', wp_slash( $content ) );
	}
}

if ( ! function_exists( 'wi_gb_mark_takeover_pending' ) ) {
	/**
	 * Flag a takeover generation for Rescue UI (#A1091).
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	function wi_gb_mark_takeover_pending( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 ) {
			return;
		}
		$prev_pending = ( '1' === (string) get_post_meta( $post_id, '_wi_gb_takeover_pending', true ) );
		update_post_meta( $post_id, '_wi_gb_takeover_pending', 1 );
		if ( ! $prev_pending ) {
			$gen = (int) get_post_meta( $post_id, '_wi_gb_takeover_gen', true );
			update_post_meta( $post_id, '_wi_gb_takeover_gen', $gen + 1 );
		}
	}
}

if ( ! function_exists( 'wi_gb_snapshot_is_restorable' ) ) {
	/**
	 * True when the stored snapshot still has WI signature + GB layout to restore.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	function wi_gb_snapshot_is_restorable( $post_id ) {
		$post_id  = (int) $post_id;
		$snapshot = (string) get_post_meta( $post_id, '_wi_gb_layout_snapshot', true );
		if ( '' === $snapshot ) {
			return false;
		}
		if ( function_exists( 'wi_gb_content_is_strong_snapshot' ) ) {
			return wi_gb_content_is_strong_snapshot( $snapshot );
		}
		return wi_gb_content_has_wi_signature( $snapshot )
			&& wi_gb_content_has_block_layout_structure( $snapshot );
	}
}

if ( ! function_exists( 'wi_gb_detect_takeover_on_save' ) ) {
	/**
	 * After save: offer Rescue when a foreign builder owns the page (frontend layout sidelined)
	 * or when GB structure / WI signature was stripped from post_content.
	 *
	 * Elementor often keeps block markup in post_content while `_elementor_edit_mode=builder`
	 * makes the live canvas empty. That still counts as layout kaputt (#A1091).
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @param bool     $update  Whether this is an update (unused).
	 * @return void
	 */
	function wi_gb_detect_takeover_on_save( $post_id, $post, $update = false ) {
		unset( $update );
		$post_id = (int) $post_id;
		if ( $post_id < 1 || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! function_exists( 'wi_post_has_rescueable_gb_layout' ) || ! wi_post_has_rescueable_gb_layout( $post_id ) ) {
			return;
		}
		$content    = ( $post instanceof WP_Post ) ? (string) $post->post_content : (string) get_post_field( 'post_content', $post_id, 'raw' );
		$has_wi     = wi_gb_content_has_wi_signature( $content );
		$has_layout = wi_gb_content_has_block_layout_structure( $content );
		$is_foreign = function_exists( 'wi_gb_post_owned_by_foreign_builder' )
			&& wi_gb_post_owned_by_foreign_builder( $post_id );

		// Healthy WI content + no foreign builder: clear sticky pending (#A1100).
		// WI signature alone is enough to clear; layout seed still prefers GB structure.
		if ( ! $is_foreign && $has_wi ) {
			if ( $has_layout && ! wi_gb_snapshot_is_restorable( $post_id ) ) {
				update_post_meta( $post_id, '_wi_gb_layout_snapshot', wp_slash( $content ) );
			}
			delete_post_meta( $post_id, '_wi_gb_takeover_pending' );
			return;
		}

		if ( ! wi_gb_snapshot_is_restorable( $post_id ) ) {
			// No snapshot yet but current content is still good: seed, then flag if foreign.
			if ( $has_wi && $has_layout && function_exists( 'wi_gb_content_is_strong_snapshot' ) && wi_gb_content_is_strong_snapshot( $content ) ) {
				update_post_meta( $post_id, '_wi_gb_layout_snapshot', wp_slash( $content ) );
			} elseif ( $has_wi && $has_layout ) {
				update_post_meta( $post_id, '_wi_gb_layout_snapshot', wp_slash( $content ) );
			}
		}
		if ( ! wi_gb_snapshot_is_restorable( $post_id ) ) {
			return;
		}
		if ( $is_foreign || ! $has_wi || ! $has_layout ) {
			wi_gb_mark_takeover_pending( $post_id );
		}
	}
	add_action( 'save_post', 'wi_gb_detect_takeover_on_save', 100, 3 );
}

if ( ! function_exists( 'wi_gb_post_owned_by_foreign_builder' ) ) {
	/**
	 * True only when a third-party page builder owns this page (#A1091).
	 * Does NOT treat gb_sc_custom / WI shortcode pages as foreign (that kept Rescue after Restore).
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	function wi_gb_post_owned_by_foreign_builder( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 ) {
			return false;
		}
		if ( function_exists( 'webinarignition_elementor_owns_layout' ) && webinarignition_elementor_owns_layout( $post_id ) ) {
			return true;
		}
		if ( 'on' === (string) get_post_meta( $post_id, '_et_pb_use_builder', true ) ) {
			return true;
		}
		if ( get_post_meta( $post_id, '_fl_builder_enabled', true ) ) {
			return true;
		}
		if ( get_post_meta( $post_id, 'tcb_editor_enabled', true ) ) {
			return true;
		}
		foreach ( array( '_tve_content', 'tve_updated_post', 'tve_landing_page' ) as $tve_key ) {
			$val = get_post_meta( $post_id, $tve_key, true );
			if ( is_string( $val ) && '' !== $val ) {
				return true;
			}
		}
		if ( 'yes' === (string) get_post_meta( $post_id, 'op3_page_builder', true ) || get_post_meta( $post_id, 'op3_is_landing_page', true ) ) {
			return true;
		}
		if ( 'Y' === (string) get_post_meta( $post_id, '_optimizepress', true ) ) {
			return true;
		}
		foreach ( array( 'ct_builder_shortcodes', 'ct_builder_json', 'ct_other_template', '_oxygen_data', '_breakdance_document', 'breakdance_document', '_breakdance_data' ) as $key ) {
			$val = get_post_meta( $post_id, $key, true );
			if ( ( is_string( $val ) && '' !== $val ) || ( is_array( $val ) && ! empty( $val ) ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_gb_sync_takeover_pending_for_ui' ) ) {
	/**
	 * When loading Rescue UI: if a foreign builder already owns a rescueable page that has a
	 * restorable snapshot, mark pending without waiting for another save (fixes existing 3426-style pages).
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	function wi_gb_sync_takeover_pending_for_ui( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 ) {
			return;
		}
		if ( function_exists( 'wi_gb_user_kept_takeover' ) && wi_gb_user_kept_takeover( $post_id ) ) {
			return;
		}
		if ( ! function_exists( 'wi_post_has_rescueable_gb_layout' ) || ! wi_post_has_rescueable_gb_layout( $post_id ) ) {
			return;
		}
		$content = (string) get_post_field( 'post_content', $post_id, 'raw' );
		$has_wi  = function_exists( 'wi_gb_content_has_wi_signature' ) && wi_gb_content_has_wi_signature( $content );
		$is_foreign = function_exists( 'wi_gb_post_owned_by_foreign_builder' )
			&& wi_gb_post_owned_by_foreign_builder( $post_id );
		// Live WI still in content and no foreign builder: heal sticky pending (#A1100).
		if ( $has_wi && ! $is_foreign ) {
			delete_post_meta( $post_id, '_wi_gb_takeover_pending' );
			return;
		}
		if ( ! function_exists( 'wi_gb_snapshot_is_restorable' ) || ! wi_gb_snapshot_is_restorable( $post_id ) ) {
			return;
		}
		if ( ! $is_foreign ) {
			return;
		}
		wi_gb_mark_takeover_pending( $post_id );
	}
}

if ( ! function_exists( 'wi_gb_user_kept_takeover' ) ) {
	/**
	 * Whether the current user chose "Keep" for this post's takeover (no more nag).
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	function wi_gb_user_kept_takeover( $post_id ) {
		$post_id = (int) $post_id;
		$user_id = get_current_user_id();
		if ( $post_id < 1 || $user_id < 1 ) {
			return false;
		}
		$gen  = (int) get_post_meta( $post_id, '_wi_gb_takeover_gen', true );
		$kept = (int) get_user_meta( $user_id, '_wi_gb_takeover_kept_' . $post_id, true );
		return $gen > 0 && $kept === $gen;
	}
}

if ( ! function_exists( 'wi_gb_takeover_action_url' ) ) {
	/**
	 * Nonced admin-post URL for a restore/keep action on a taken-over page.
	 *
	 * @param string $action  'restore' or 'keep'.
	 * @param int    $post_id Post ID.
	 * @return string
	 */
	function wi_gb_takeover_action_url( $action, $post_id ) {
		$post_id = (int) $post_id;
		$url     = add_query_arg(
			array(
				'action'  => 'wi_gb_' . $action . '_layout',
				'post_id' => $post_id,
			),
			admin_url( 'admin-post.php' )
		);
		return wp_nonce_url( $url, 'wi_gb_takeover_' . $action . '_' . $post_id, 'wi_gb_nonce' );
	}
}

if ( ! function_exists( 'wi_gb_render_takeover_notice' ) ) {
	/**
	 * #A1091: Admin top notices removed (non-dismissible chrome blocked work).
	 * Rescue lives in WI Shortcuts (panel) + optional frontend banner only.
	 *
	 * @return void
	 */
	function wi_gb_render_takeover_notice() {
		// Intentionally empty. Kept as named no-op so older hooks/docs still resolve.
	}
}

if ( ! function_exists( 'wi_gb_clear_foreign_builder_flags' ) ) {
	/**
	 * Remove the third-party builder "owns layout" toggle meta so the page renders as WI GB again.
	 * Only the edit-mode flags the WI detector reads are cleared.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	function wi_gb_clear_foreign_builder_flags( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 ) {
			return;
		}
		$flags = array(
			'_elementor_edit_mode',
			'_elementor_data',
			'_elementor_css',
			'_elementor_page_settings',
			'_elementor_template_type',
			'_elementor_version',
			'_elementor_controls_usage',
			'_et_pb_use_builder',
			'_fl_builder_enabled',
			'_fl_builder_data',
			'tcb_editor_enabled',
			'_tve_content',
			'tve_updated_post',
			'tve_landing_page',
			'op3_page_builder',
			'op3_is_landing_page',
			'_optimizepress',
			'ct_builder_shortcodes',
			'ct_builder_json',
			'ct_other_template',
			'_oxygen_data',
			'_breakdance_document',
			'breakdance_document',
			'_breakdance_data',
		);
		foreach ( $flags as $flag ) {
			delete_post_meta( $post_id, $flag );
		}
	}
}

if ( ! function_exists( 'wi_gb_handle_restore_layout' ) ) {
	/**
	 * admin-post handler: restore the last-good WI layout snapshot into post_content.
	 *
	 * @return void
	 */
	function wi_gb_handle_restore_layout() {
		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;
		if ( $post_id < 1 || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'You are not allowed to restore this page.', 'webinar-ignition' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'wi_gb_takeover_restore_' . $post_id, 'wi_gb_nonce' );

		$ok = false;
		if ( function_exists( 'wi_gb_snapshot_is_restorable' ) && wi_gb_snapshot_is_restorable( $post_id ) ) {
			$snapshot = (string) get_post_meta( $post_id, '_wi_gb_layout_snapshot', true );
			wi_gb_clear_foreign_builder_flags( $post_id );
			$updated = wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => wp_slash( $snapshot ),
				),
				true
			);
			$ok = ! is_wp_error( $updated ) && (int) $updated === $post_id;
			if ( $ok ) {
				delete_post_meta( $post_id, '_wi_gb_takeover_pending' );
				$user_id = get_current_user_id();
				if ( $user_id > 0 ) {
					delete_user_meta( $user_id, '_wi_gb_takeover_kept_' . $post_id );
				}
				clean_post_cache( $post_id );
			}
		}
		$redirect = get_edit_post_link( $post_id, 'redirect' );
		$redirect = add_query_arg(
			array(
				'wi_gb_restored' => $ok ? '1' : '0',
			),
			$redirect
		);
		wp_safe_redirect( $redirect );
		exit;
	}
	add_action( 'admin_post_wi_gb_restore_layout', 'wi_gb_handle_restore_layout' );
}

if ( ! function_exists( 'wi_gb_render_restore_result_notice' ) ) {
	/**
	 * Admin notice after Restore redirect (#A1091).
	 *
	 * @return void
	 */
	function wi_gb_render_restore_result_notice() {
		if ( empty( $_GET['wi_gb_restored'] ) || empty( $_GET['post'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$post_id = absint( $_GET['post'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $post_id < 1 || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$ok = '1' === (string) wp_unslash( $_GET['wi_gb_restored'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $ok ) {
			printf(
				'<div class="notice notice-success is-dismissible"><p><strong>%1$s</strong> %2$s</p></div>',
				esc_html__( 'WebinarIgnition layout restored.', 'webinar-ignition' ),
				esc_html__( 'The last good Gutenberg layout is back. Preview the page to confirm what visitors see.', 'webinar-ignition' )
			);
			return;
		}
		printf(
			'<div class="notice notice-error is-dismissible"><p><strong>%1$s</strong> %2$s</p></div>',
			esc_html__( 'Restore could not run.', 'webinar-ignition' ),
			esc_html__( 'No restorable WebinarIgnition layout snapshot was found for this page.', 'webinar-ignition' )
		);
	}
	add_action( 'admin_notices', 'wi_gb_render_restore_result_notice' );
}

if ( ! function_exists( 'wi_gb_handle_keep_layout' ) ) {
	/**
	 * admin-post handler: dismiss the frontend Rescue banner for this user+post.
	 * Does NOT clear takeover pending: WI Shortcuts keeps Restore as a fallback.
	 *
	 * @return void
	 */
	function wi_gb_handle_keep_layout() {
		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;
		if ( $post_id < 1 || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'You are not allowed to change this page.', 'webinar-ignition' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'wi_gb_takeover_keep_' . $post_id, 'wi_gb_nonce' );

		$user_id = get_current_user_id();
		if ( $user_id > 0 ) {
			$gen = (int) get_post_meta( $post_id, '_wi_gb_takeover_gen', true );
			if ( $gen < 1 ) {
				$gen = 1;
				update_post_meta( $post_id, '_wi_gb_takeover_gen', $gen );
			}
			if ( '1' !== (string) get_post_meta( $post_id, '_wi_gb_takeover_pending', true ) ) {
				update_post_meta( $post_id, '_wi_gb_takeover_pending', 1 );
			}
			update_user_meta( $user_id, '_wi_gb_takeover_kept_' . $post_id, (string) $gen );
		}

		$redirect = '';
		if ( ! empty( $_GET['wi_gb_redirect'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$redirect = esc_url_raw( wp_unslash( $_GET['wi_gb_redirect'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		if ( '' === $redirect || ! wp_validate_redirect( $redirect, false ) ) {
			$redirect = get_edit_post_link( $post_id, 'redirect' );
		}
		wp_safe_redirect( $redirect );
		exit;
	}
	add_action( 'admin_post_wi_gb_keep_layout', 'wi_gb_handle_keep_layout' );
}

if ( ! function_exists( 'wi_gb_get_rescue_ui_state' ) ) {
	/**
	 * UI payload for Detect & Rescue (#A1091): WI Shortcuts panel + frontend banner.
	 * Panel Rescue ignores "Keep" (fallback). Banner hides after Keep for that user.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string,mixed>
	 */
	function wi_gb_get_rescue_ui_state( $post_id ) {
		$post_id = absint( $post_id );
		$empty   = array(
			'owned'       => 0,
			'pending'     => 0,
			'showWarn'    => 0,
			'showRescue'  => 0,
			'showBanner'  => 0,
			'restoreUrl'  => '',
			'keepUrl'     => '',
			'previewUrl'  => '',
			'inBuilder'   => 0,
			'isEditorChrome' => 0,
		);
		if ( $post_id < 1 || ! function_exists( 'wi_post_has_rescueable_gb_layout' ) || ! wi_post_has_rescueable_gb_layout( $post_id ) ) {
			return $empty;
		}
		if ( function_exists( 'wi_gb_maybe_seed_layout_snapshot' ) ) {
			wi_gb_maybe_seed_layout_snapshot( $post_id );
		}
		if ( function_exists( 'wi_gb_sync_takeover_pending_for_ui' ) ) {
			wi_gb_sync_takeover_pending_for_ui( $post_id );
		}
		$pending  = ( '1' === (string) get_post_meta( $post_id, '_wi_gb_takeover_pending', true ) );
		$has_snap = function_exists( 'wi_gb_snapshot_is_restorable' )
			? wi_gb_snapshot_is_restorable( $post_id )
			: metadata_exists( 'post', $post_id, '_wi_gb_layout_snapshot' );
		$kept     = function_exists( 'wi_gb_user_kept_takeover' ) && wi_gb_user_kept_takeover( $post_id );
		$is_foreign = function_exists( 'wi_gb_post_owned_by_foreign_builder' )
			&& wi_gb_post_owned_by_foreign_builder( $post_id );
		$live_content = (string) get_post_field( 'post_content', $post_id, 'raw' );
		$live_has_wi  = function_exists( 'wi_gb_content_has_wi_signature' ) && wi_gb_content_has_wi_signature( $live_content );
		// Re-read pending after sync (may have cleared sticky false-positive).
		$pending = ( '1' === (string) get_post_meta( $post_id, '_wi_gb_takeover_pending', true ) );
		$in_builder = false;
		if ( isset( $_GET['action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$action = sanitize_key( wp_unslash( $_GET['action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$in_builder = in_array( $action, array( 'elementor', 'architect' ), true );
		}
		if ( ! $in_builder && $is_foreign ) {
			$in_builder = true;
		}
		// Panel: Restore only when takeover is real. Live WI + no foreign builder = not broken (#A1100).
		$show_rescue = $has_snap && ( $pending || $is_foreign ) && ! ( $live_has_wi && ! $is_foreign );
		$show_warn   = $in_builder && ! $show_rescue;
		$is_editor_chrome = is_admin()
			|| ( isset( $_GET['elementor-preview'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			|| ( isset( $_GET['oxygen'] ) && 'builder' === sanitize_key( wp_unslash( $_GET['oxygen'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$show_banner = $show_rescue && ! $kept && ! $is_editor_chrome;
		$restore_url = '';
		$keep_url    = '';
		$preview_url = get_permalink( $post_id );
		if ( ! is_string( $preview_url ) ) {
			$preview_url = '';
		}
		if ( $show_rescue && function_exists( 'wi_gb_takeover_action_url' ) ) {
			$restore_url = html_entity_decode( wi_gb_takeover_action_url( 'restore', $post_id ), ENT_QUOTES, 'UTF-8' );
			$keep_url    = html_entity_decode( wi_gb_takeover_action_url( 'keep', $post_id ), ENT_QUOTES, 'UTF-8' );
		}
		return array(
			'owned'          => 1,
			'pending'        => $pending ? 1 : 0,
			'showWarn'       => $show_warn ? 1 : 0,
			'showRescue'     => $show_rescue ? 1 : 0,
			'showBanner'     => $show_banner ? 1 : 0,
			'restoreUrl'     => $restore_url,
			'keepUrl'        => $keep_url,
			'previewUrl'     => $preview_url,
			'inBuilder'      => $in_builder ? 1 : 0,
			'isEditorChrome' => $is_editor_chrome ? 1 : 0,
		);
	}
}

if ( ! function_exists( 'wi_gb_enqueue_frontend_rescue_banner' ) ) {
	/**
	 * Frontend-only Rescue banner for logged-in editors (#A1091).
	 * Panel JS does not load on normal public pages, so this is the Aha surface.
	 *
	 * @return void
	 */
	function wi_gb_enqueue_frontend_rescue_banner() {
		if ( is_admin() || ! is_singular() ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id < 1 || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( ! function_exists( 'wi_gb_get_rescue_ui_state' ) ) {
			return;
		}
		$state = wi_gb_get_rescue_ui_state( $post_id );
		if ( empty( $state['showBanner'] ) ) {
			return;
		}
		if ( defined( 'WEBINARIGNITION_URL' ) ) {
			wp_enqueue_style(
				'wi-builder-panel',
				WEBINARIGNITION_URL . 'css/wi-builder-panel.css',
				array(),
				defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1.0'
			);
		}
	}
	add_action( 'wp_enqueue_scripts', 'wi_gb_enqueue_frontend_rescue_banner', 30 );
}

if ( ! function_exists( 'wi_gb_render_frontend_rescue_banner' ) ) {
	/**
	 * Print Rescue banner HTML in the public footer for editors who can restore.
	 *
	 * @return void
	 */
	function wi_gb_render_frontend_rescue_banner() {
		if ( is_admin() || ! is_singular() ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id < 1 || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( ! function_exists( 'wi_gb_get_rescue_ui_state' ) ) {
			return;
		}
		$state = wi_gb_get_rescue_ui_state( $post_id );
		if ( empty( $state['showBanner'] ) ) {
			return;
		}
		$restore = isset( $state['restoreUrl'] ) ? (string) $state['restoreUrl'] : '';
		$keep    = isset( $state['keepUrl'] ) ? (string) $state['keepUrl'] : '';
		$preview = isset( $state['previewUrl'] ) ? (string) $state['previewUrl'] : '';
		if ( '' !== $keep && '' !== $preview ) {
			$keep = add_query_arg( 'wi_gb_redirect', $preview, $keep );
		}
		echo '<div id="wi-gb-rescue-banner" class="wi-gb-rescue-banner" role="alertdialog">';
		echo '<div class="wi-gb-rescue-banner__inner">';
		echo '<strong>' . esc_html__( 'Layout broken? Restore WebinarIgnition', 'webinar-ignition' ) . '</strong>';
		echo '<span>' . esc_html__( 'What happened: a page builder saved over this WebinarIgnition layout.', 'webinar-ignition' ) . ' ';
		echo esc_html__( 'Visitors no longer see your WebinarIgnition registration or thank-you layout on this page.', 'webinar-ignition' ) . '</span>';
		echo '<span class="wi-gb-rescue-banner__actions">';
		if ( '' !== $restore ) {
			echo '<a class="wi-builder-panel__rescue-btn wi-builder-panel__rescue-btn--primary" href="' . esc_url( $restore ) . '">' . esc_html__( 'Restore WebinarIgnition layout', 'webinar-ignition' ) . '</a>';
		}
		if ( '' !== $keep ) {
			echo '<a class="wi-builder-panel__rescue-btn wi-builder-panel__rescue-btn--secondary" href="' . esc_url( $keep ) . '">' . esc_html__( 'Keep current editor', 'webinar-ignition' ) . '</a>';
		}
		echo '</span></div></div>';
	}
	add_action( 'wp_footer', 'wi_gb_render_frontend_rescue_banner', 5 );
}

if ( ! function_exists( 'wi_gb_add_post_state_badge' ) ) {
	/**
	 * Passive page-list badge for WI Gutenberg-owned pages; flags rescue when pending.
	 *
	 * @param array    $states Existing post states.
	 * @param \WP_Post $post   Post object.
	 * @return array
	 */
	function wi_gb_add_post_state_badge( $states, $post ) {
		$post_id = ( $post instanceof WP_Post ) ? (int) $post->ID : 0;
		if ( $post_id < 1 || ! function_exists( 'wi_post_has_rescueable_gb_layout' ) || ! wi_post_has_rescueable_gb_layout( $post_id ) ) {
			return $states;
		}
		if ( function_exists( 'wi_gb_maybe_seed_layout_snapshot' ) ) {
			wi_gb_maybe_seed_layout_snapshot( $post_id );
		}
		if ( '1' === (string) get_post_meta( $post_id, '_wi_gb_takeover_pending', true ) ) {
			$states['wi_gb'] = __( 'WebinarIgnition · Rescue available', 'webinar-ignition' );
		} else {
			$states['wi_gb'] = __( 'WebinarIgnition · Layout protected', 'webinar-ignition' );
		}
		return $states;
	}
	add_filter( 'display_post_states', 'wi_gb_add_post_state_badge', 10, 2 );
}
