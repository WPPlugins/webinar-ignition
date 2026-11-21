<?php
/**
 * Post meta _wi_page_mode: exposed for consistency; no admin metabox (mode is read by wi_get_page_mode()).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// This file loads before inc/wi-theme-capability.php in WebinarIgnition::includes(). Load helpers early so
// admin-ajax (bulk SC attach / rescan) always has wi_campaign_data_*; fall back if the file is missing or old.
if ( ! function_exists( 'wi_campaign_data_collect_linked_page_ids' ) && defined( 'WEBINARIGNITION_PATH' ) ) {
	$wi_cap_file = WEBINARIGNITION_PATH . 'inc/wi-theme-capability.php';
	if ( is_readable( $wi_cap_file ) ) {
		require_once $wi_cap_file;
	}
}
if ( ! function_exists( 'wi_campaign_data_collect_linked_page_ids' ) ) {
	/**
	 * @param object $data webinarignition_campaign_* option object.
	 * @return int[]
	 */
	function wi_campaign_data_collect_linked_page_ids( $data ) {
		$ids = array();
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
if ( ! function_exists( 'wi_campaign_data_links_post_id' ) ) {
	/**
	 * @param object $data    Campaign option object.
	 * @param int    $post_id Page ID.
	 * @return bool
	 */
	function wi_campaign_data_links_post_id( $data, $post_id ) {
		return in_array( (int) $post_id, wi_campaign_data_collect_linked_page_ids( $data ), true );
	}
}

/**
 * Register _wi_page_mode for REST/tools. Metabox UI removed — value still drives registration/TY routing via wi_get_page_mode().
 *
 * @return void
 */
function wi_page_mode_register_post_meta() {
	$allowed = function_exists( 'wi_valid_page_modes' )
		? wi_valid_page_modes()
		: array( 'none', 'legacy', 'hc_sc_custom', 'gutenberg', 'gb_sc_custom', 'gb_high_capacity' );
	$args = array(
		'show_in_rest'       => array(
			'schema' => array(
				'type' => 'string',
				'enum' => $allowed,
			),
		),
		'single'             => true,
		'type'               => 'string',
		'description'        => __( 'WebinarIgnition: Template mode for registration and thank-you (legacy vs Gutenberg).', 'webinar-ignition' ),
		'default'            => 'none',
		'sanitize_callback'  => static function ( $value ) use ( $allowed ) {
			$value = is_string( $value ) ? $value : '';
			return in_array( $value, $allowed, true ) ? $value : 'none';
		},
		'auth_callback'      => static function () {
			return current_user_can( 'edit_posts' );
		},
	);

	register_post_meta( 'page', '_wi_page_mode', $args );
	register_post_meta( 'wi_webinar', '_wi_page_mode', $args );

	$tags_args = array(
		'show_in_rest'      => array(
			'schema' => array(
				'type'  => 'array',
				'items' => array( 'type' => 'string' ),
			),
		),
		'single'            => true,
		'type'              => 'array',
		'default'           => array(),
		'description'       => __( 'WebinarIgnition: Detected WI shortcode tags on this post (save-time index).', 'webinar-ignition' ),
		'sanitize_callback' => static function ( $value ) {
			if ( ! is_array( $value ) ) {
				return array();
			}
			return array_values( array_unique( array_filter( array_map( 'sanitize_key', $value ) ) ) );
		},
		'auth_callback'     => static function () {
			return current_user_can( 'edit_posts' );
		},
	);
	register_post_meta( 'page', '_wi_page_shortcodes', $tags_args );
	register_post_meta( 'post', '_wi_page_shortcodes', $tags_args );
	register_post_meta( 'wp_template', '_wi_page_shortcodes', $tags_args );
	register_post_meta( 'wp_template_part', '_wi_page_shortcodes', $tags_args );
	register_post_meta( 'wp_block', '_wi_page_shortcodes', $tags_args );
	register_post_meta( 'wi_webinar', '_wi_page_shortcodes', $tags_args );
}
add_action( 'init', 'wi_page_mode_register_post_meta', 20 );

/**
 * AJAX: save _wi_page_mode on a single registration page (per-page type selector in Tab1).
 *
 * @return void
 */
function wi_ajax_save_registration_page_mode() {
	check_ajax_referer( 'wi_save_registration_page_mode', 'nonce' );
	if ( ! current_user_can( 'edit_pages' ) ) {
		wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
	}
	$page_id = isset( $_POST['page_id'] ) ? (int) $_POST['page_id'] : 0;
	$mode    = isset( $_POST['mode'] ) ? sanitize_text_field( wp_unslash( $_POST['mode'] ) ) : '';
	$allowed = function_exists( 'wi_valid_page_modes' ) ? wi_valid_page_modes() : array( 'none', 'legacy', 'hc_sc_custom', 'gutenberg', 'gb_sc_custom', 'gb_high_capacity' );

	if ( $page_id <= 0 || ! in_array( $mode, $allowed, true ) ) {
		wp_send_json_error( array( 'message' => 'Invalid parameters' ) );
	}
	if ( get_post_type( $page_id ) !== 'page' ) {
		wp_send_json_error( array( 'message' => 'Not a page post' ) );
	}

	update_post_meta( $page_id, '_wi_page_mode', $mode );
	if ( class_exists( 'WI_Save_Scanner' ) ) {
		WI_Save_Scanner::scan_post( $page_id );
	}
	wp_send_json_success( array( 'page_id' => $page_id, 'mode' => $mode ) );
}
add_action( 'wp_ajax_wi_save_registration_page_mode', 'wi_ajax_save_registration_page_mode' );

/**
 * Auto-classify registration pages for a campaign as either 'gutenberg' (WI-created)
 * or 'gb_sc_custom' (admin-linked custom page).
 *
 * Rules:
 *  - Pages in custom_registration_pages template slots OR with _wi_created_by_wi=1 → 'gutenberg' (or campaign wizard family)
 *  - Other pages in custom_registration_page[] → 'gb_sc_custom', except HC campaigns without `[wi_webinar_block` → 'legacy' (HC shell).
 *  - Never overwrites an explicit admin choice (_wi_page_mode already set on the post), except correcting misclassified HC pages (gb_sc_custom → legacy when no reg block shortcode).
 *
 * @param int $campaign_id WebinarIgnition campaign id.
 * @return void
 */
function wi_auto_classify_registration_pages( $campaign_id ) {
	$campaign_id = (int) $campaign_id;
	if ( $campaign_id <= 0 ) {
		return;
	}

	if ( ! empty( $GLOBALS['wi_sc_bulk_attach_in_progress'] ) ) {
		$bulk_map = function_exists( 'wi_sc_get_campaign_objects_map' ) ? wi_sc_get_campaign_objects_map() : array();
		if ( isset( $bulk_map[ $campaign_id ] ) && is_object( $bulk_map[ $campaign_id ] ) ) {
			$webinar_data = $bulk_map[ $campaign_id ];
		} else {
			$webinar_data = wi_sc_load_campaign_object_from_db( $campaign_id );
		}
	} else {
		$webinar_data = get_option( 'webinarignition_campaign_' . $campaign_id );
	}
	if ( ! is_object( $webinar_data ) ) {
		return;
	}

	$all_linked = isset( $webinar_data->custom_registration_page )
		? array_values( array_filter( array_map( 'intval', (array) $webinar_data->custom_registration_page ) ) )
		: array();

	if ( empty( $all_linked ) ) {
		return;
	}

	// Collect page IDs that were created by WI's campaign wizard (template slots).
	$wi_created_ids = array();
	if ( ! empty( $webinar_data->custom_registration_pages ) ) {
		foreach ( (array) $webinar_data->custom_registration_pages as $slot ) {
			$slot = (array) $slot;
			if ( ! empty( $slot['page_id'] ) ) {
				$wi_created_ids[] = (int) $slot['page_id'];
			}
		}
	}

	// Derive the campaign's rendering family (gutenberg vs legacy) from wizard-slot pages that
	// already carry an explicit mode. This avoids the circular dependency of calling wi_get_page_mode()
	// (which reads per-page meta itself). Rule: first wizard-slot page with 'gutenberg' or 'legacy'
	// wins; if none exist yet (all-new campaign) default to 'gutenberg' (all modern campaigns are GB).
	$campaign_wizard_mode = '';
	foreach ( $wi_created_ids as $wid ) {
		$m = get_post_meta( $wid, '_wi_page_mode', true );
		if ( 'gutenberg' === $m || 'legacy' === $m ) {
			$campaign_wizard_mode = $m;
			break;
		}
	}
	if ( '' === $campaign_wizard_mode ) {
		$campaign_wizard_mode = 'gutenberg'; // No existing slots → new GB campaign.
	}

	foreach ( $all_linked as $page_id ) {
		if ( get_post_type( $page_id ) !== 'page' ) {
			continue;
		}
		// Ensure every linked page has the webinar-id meta so WI's template_include can identify it.
		$existing_wid = get_post_meta( $page_id, 'webinarignitionx_webinar_id', true );
		if ( empty( $existing_wid ) ) {
			update_post_meta( $page_id, 'webinarignitionx_webinar_id', $campaign_id );
		}
		// Wizard-slot membership is a strong signal for WI-created pages.
		// Custom pages are linked via custom_registration_page[] but NOT placed in wizard slots.
		$is_wi_created = in_array( $page_id, $wi_created_ids, true )
			|| '1' === (string) get_post_meta( $page_id, '_wi_created_by_wi', true );

		// Third-party page builder takeover: Thrive/OP/Elementor/Divi/Beaver/Bricks own the layout.
		// Force gb_sc_custom even on wizard-slot pages so WI never hijacks the builder's template.
		$is_builder_page = function_exists( 'webinarignition_post_built_with_layout_builder' )
			&& webinarignition_post_built_with_layout_builder( $page_id );

		// Use metadata_exists() because _wi_page_mode has 'legacy' as its registered REST default.
		// get_post_meta() returns 'legacy' even when no DB row exists; treat that as "unset".
		$existing = metadata_exists( 'post', $page_id, '_wi_page_mode' )
			? get_post_meta( $page_id, '_wi_page_mode', true )
			: '';

		$raw_content      = (string) get_post_field( 'post_content', $page_id, 'raw' );
		$has_wi_reg_block = (bool) preg_match( '/\\[\\s*wi_webinar_block\\b/i', $raw_content );

		// Determine correct mode:
		// - Builder-built pages (Thrive/OP/Elementor/…) always render natively → gb_sc_custom.
		// - Wizard-slot pages inherit the campaign's family (gutenberg OR legacy Bootstrap LP).
		// - Custom-linked HC pages: legacy shell unless `[wi_webinar_block` opts into native SC (parallel funnel).
		if ( $is_builder_page ) {
			$correct_mode = 'gb_sc_custom';
		} elseif ( $is_wi_created ) {
			$correct_mode = $campaign_wizard_mode;
		} elseif ( function_exists( 'wi_campaign_is_hc' ) && wi_campaign_is_hc( $campaign_id ) ) {
			$correct_mode = $has_wi_reg_block ? 'gb_sc_custom' : 'legacy';
		} else {
			$correct_mode = 'gb_sc_custom';
		}

		// Reclassify only when truly needed:
		// - Empty mode (no DB row): new, unclassified page — set it.
		// - 'gutenberg' on a non-WI-created page: old auto-classify error — fix to gb_sc_custom.
		// - Builder-built page in any non-gb_sc_custom mode (including wizard-slot 'gutenberg' /
		//   'legacy'): admin rebuilt the layout with Thrive/OP — flip to gb_sc_custom.
		// - HC campaign + custom-linked page on gb_sc_custom without reg block shortcode: fix to legacy.
		//
		// NEVER automatically flip 'legacy' ↔ 'gutenberg' on wizard-slot pages without builder
		// takeover. Those modes were set intentionally by the WI wizard (Bootstrap LP = legacy,
		// GB wizard = gutenberg) or by the admin.
		$needs_reclassify = (
			'' === $existing || false === $existing
			|| ( 'gutenberg' === $existing && ! $is_wi_created )
			|| ( $is_builder_page && 'gb_sc_custom' !== $existing )
			|| (
				function_exists( 'wi_campaign_is_hc' )
				&& wi_campaign_is_hc( $campaign_id )
				&& 'gb_sc_custom' === $existing
				&& ! $is_wi_created
				&& ! $is_builder_page
				&& ! $has_wi_reg_block
			)
			|| (
				function_exists( 'wi_campaign_is_hc' )
				&& wi_campaign_is_hc( $campaign_id )
				&& ! $is_wi_created
				&& ! $is_builder_page
				&& $has_wi_reg_block
				&& 'gb_sc_custom' === $correct_mode
				&& 'gb_sc_custom' !== $existing
			)
		);

		if ( $needs_reclassify ) {
			update_post_meta( $page_id, '_wi_page_mode', $correct_mode );
		}

		// gb_sc_custom/layout-builder pages render natively by default, but the WordPress
		// page template dropdown remains the admin's choice. Never delete an explicit WI
		// template selection here; frontend routing decides how to render it.
	}
}

if ( ! function_exists( 'wi_migrate_custom_ty_attached_to_default_slot' ) ) {
	/**
	 * One-time: custom TY pages with ty_countdown SC become custom_thankyou_page when slot still points at WI auto-TY.
	 *
	 * @return int Number of campaigns updated.
	 */
	function wi_migrate_custom_ty_attached_to_default_slot() {
		if ( ! function_exists( 'wi_custom_thankyou_page_has_working_ty_countdown_shortcode' ) ) {
			return 0;
		}
		global $wpdb;
		$updated = 0;
		$rows    = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'webinarignition_campaign_%'"
		);
		foreach ( (array) $rows as $option_name ) {
			$data = get_option( $option_name );
			if ( is_array( $data ) ) {
				$data = json_decode( wp_json_encode( $data ), false );
			}
			if ( ! is_object( $data ) || empty( $data->id ) ) {
				continue;
			}
			$cid     = (int) $data->id;
			$current = ! empty( $data->custom_thankyou_page ) ? (int) $data->custom_thankyou_page : 0;
			if ( $current > 0 ) {
				$_wi_current_is_auto_ty = function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( $current );
				if ( ! $_wi_current_is_auto_ty && function_exists( 'wi_custom_thankyou_page_has_working_ty_countdown_shortcode' ) && wi_custom_thankyou_page_has_working_ty_countdown_shortcode( $current, $cid, $data ) ) {
					continue;
				}
				if ( ! $_wi_current_is_auto_ty && ( ! function_exists( 'wi_page_is_truly_wi_created' ) || ! wi_page_is_truly_wi_created( $current ) ) ) {
					continue;
				}
			}
			$candidate = 0;
			$query     = new WP_Query(
				array(
					'post_type'              => 'page',
					'post_status'            => array( 'publish', 'draft', 'private' ),
					'posts_per_page'         => 50,
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'meta_query'             => array(
						array(
							'key'   => 'webinarignitionx_webinar_id',
							'value' => (string) $cid,
						),
					),
				)
			);
			foreach ( (array) $query->posts as $pid ) {
				$pid = (int) $pid;
				if ( $pid <= 0 || $pid === $current ) {
					continue;
				}
				if ( function_exists( 'wi_page_is_truly_wi_created' ) && wi_page_is_truly_wi_created( $pid ) && ! wi_custom_thankyou_page_has_working_ty_countdown_shortcode( $pid, $cid, $data ) ) {
					continue;
				}
				if ( ! wi_custom_thankyou_page_has_working_ty_countdown_shortcode( $pid, $cid, $data ) ) {
					continue;
				}
				if ( function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( $pid ) && function_exists( 'wi_page_is_truly_wi_created' ) && wi_page_is_truly_wi_created( $pid ) ) {
					continue;
				}
				if ( $candidate > 0 && $candidate !== $pid ) {
					$candidate = -1;
					break;
				}
				$candidate = $pid;
			}
			if ( $candidate <= 0 ) {
				continue;
			}
			$data->custom_thankyou_page = (string) $candidate;
			update_option( 'webinarignition_campaign_' . $cid, $data );
			if ( function_exists( 'wp_cache_delete' ) ) {
				wp_cache_delete( 'webinarignition_campaign_' . $cid, 'options' );
			}
			update_post_meta( $candidate, 'webinarignitionx_webinar_id', $cid );
			update_post_meta( $candidate, '_wi_page_mode', 'gb_sc_custom' );
			++$updated;
		}
		return $updated;
	}
}

if ( ! function_exists( 'wi_maybe_run_custom_ty_attached_default_migration' ) ) {
	/**
	 * Run wi_migrate_custom_ty_attached_to_default_slot once per plugin version.
	 *
	 * @return void
	 */
	function wi_maybe_run_custom_ty_attached_default_migration() {
		if ( ! defined( 'WEBINARIGNITION_VERSION' ) || ! is_admin() ) {
			return;
		}
		if ( get_option( 'wi_ty_attached_default_migrated_v1' ) ) {
			return;
		}
		if ( function_exists( 'wi_migrate_custom_ty_attached_to_default_slot' ) ) {
			wi_migrate_custom_ty_attached_to_default_slot();
		}
		update_option( 'wi_ty_attached_default_migrated_v1', time(), false );
	}
}
add_action( 'admin_init', 'wi_maybe_run_custom_ty_attached_default_migration', 5 );

/**
 * Auto-classify the campaign's dedicated thank-you page as gb_sc_custom when appropriate (TY SC pattern / A088).
 *
 * @param int $campaign_id WebinarIgnition campaign id.
 * @return void
 */
function wi_auto_classify_thank_you_pages( $campaign_id ) {
	$campaign_id = (int) $campaign_id;
	if ( $campaign_id <= 0 ) {
		return;
	}
	$data = get_option( 'webinarignition_campaign_' . $campaign_id );
	if ( ! is_object( $data ) || empty( $data->custom_thankyou_page ) ) {
		return;
	}
	$page_id = (int) $data->custom_thankyou_page;
	if ( $page_id <= 0 || 'page' !== get_post_type( $page_id ) ) {
		return;
	}
	if ( '1' === (string) get_post_meta( $page_id, '_wi_created_by_wi', true ) ) {
		return;
	}
	$flag = get_post_meta( $page_id, 'webinarignition_thank_you_page', true );
	$is_ty = ( 'yes' === (string) $flag || 1 === (int) $flag || '1' === (string) $flag );
	if ( ! $is_ty ) {
		return;
	}
	$existing_wid = get_post_meta( $page_id, 'webinarignitionx_webinar_id', true );
	if ( empty( $existing_wid ) ) {
		update_post_meta( $page_id, 'webinarignitionx_webinar_id', $campaign_id );
	}
	$existing = metadata_exists( 'post', $page_id, '_wi_page_mode' )
		? get_post_meta( $page_id, '_wi_page_mode', true )
		: '';
	if ( '' !== $existing && false !== $existing && 'gb_sc_custom' !== $existing ) {
		return;
	}
	update_post_meta( $page_id, '_wi_page_mode', 'gb_sc_custom' );
}

/**
 * Run auto-classify after every regular campaign save.
 *
 * @param object $webinar_data Saved webinar object (contains ->id).
 * @return void
 */
function wi_auto_classify_on_webinar_saved( $webinar_data ) {
	if ( ! is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
		return;
	}
	$cid = (int) $webinar_data->id;
	wi_auto_classify_registration_pages( $cid );
	if ( function_exists( 'wi_auto_classify_thank_you_pages' ) ) {
		wi_auto_classify_thank_you_pages( $cid );
	}
	// Keep the unlinked SC index up to date for all linked pages of this campaign.
	if ( function_exists( 'wi_update_unlinked_sc_pages_for_post' ) && ! empty( $webinar_data->custom_registration_page ) ) {
		foreach ( (array) $webinar_data->custom_registration_page as $pid ) {
			$pid = (int) $pid;
			if ( $pid > 0 ) {
				wi_update_unlinked_sc_pages_for_post( $pid );
			}
		}
	}
}
add_action( 'webinar_saved', 'wi_auto_classify_on_webinar_saved', 20 );

/**
 * save_post SC-Detection: when an admin saves a page that contains a WI
 * registration or thank-you shortcode, automatically set _wi_page_mode = gb_sc_custom
 * (unless the page was created by WI itself or already has an explicit mode).
 *
 * Runs only on page post type; uses a short-circuit flag to avoid recursion.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post object.
 * @param bool    $update  True on update.
 * @return void
 */
function wi_sc_detect_on_save_post( $post_id, $post, $update ) {
	if ( 'page' !== get_post_type( $post_id ) ) {
		return;
	}
	if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
		return;
	}
	if ( ! current_user_can( 'edit_page', $post_id ) ) {
		return;
	}

	// Third-party page builders (Thrive Architect, OptimizePress, Elementor, Divi, Beaver, Bricks):
	// admin owns the layout, WI must step aside even on wizard-slot / previously WI-created pages.
	// Override any existing _wi_page_mode and drop the WI registration template meta so the builder
	// renders natively on the frontend.
	$wi_built_with_builder = function_exists( 'webinarignition_post_built_with_layout_builder' )
		&& webinarignition_post_built_with_layout_builder( $post_id );

	if ( $wi_built_with_builder ) {
		$has_wi_sc = class_exists( 'WebinarIgnition_Theme_Manager' )
			&& is_callable( array( 'WebinarIgnition_Theme_Manager', 'post_has_wi_shortcode_markup' ) )
			&& WebinarIgnition_Theme_Manager::post_has_wi_shortcode_markup( (int) $post_id );

		if ( $has_wi_sc ) {
			$existing_mode_raw = metadata_exists( 'post', $post_id, '_wi_page_mode' )
				? (string) get_post_meta( $post_id, '_wi_page_mode', true )
				: '';
			if ( 'gb_sc_custom' !== $existing_mode_raw ) {
				update_post_meta( $post_id, '_wi_page_mode', 'gb_sc_custom' );
			}
			// Preserve the saved page template. Builder/custom-SC mode controls routing,
			// but the editor dropdown remains the admin's source of truth.
			return;
		}
	}

	// Never override pages created by WI's campaign wizard (explicit flag).
	if ( '1' === (string) get_post_meta( $post_id, '_wi_created_by_wi', true ) ) {
		return;
	}
	// Wizard-slot pages always carry a registration page number; they are managed by
	// wi_auto_classify_registration_pages and must never be reclassified on save_post.
	// This covers older campaigns where _wi_created_by_wi was not set by the wizard.
	if ( '' !== get_post_meta( $post_id, 'webinarignition_registration_page_number', true ) ) {
		return;
	}
	// Only skip if the admin explicitly set a mode in the database (not the registered default).
	// Use metadata_exists() because _wi_page_mode has 'legacy' as its registered REST default —
	// get_post_meta() returns 'legacy' even when no DB row exists, which would block detection.
	$existing_mode = metadata_exists( 'post', $post_id, '_wi_page_mode' )
		? get_post_meta( $post_id, '_wi_page_mode', true )
		: '';
	// A 'gutenberg' mode set by auto-classify may have been wrong for a custom SC page —
	// re-evaluate on save if content contains a registration shortcode.
	if ( '' !== $existing_mode && false !== $existing_mode && 'gutenberg' !== $existing_mode ) {
		return;
	}

	$content = isset( $post->post_content ) ? $post->post_content : '';
	if ( empty( $content ) ) {
		return;
	}

	// #Builder-Escape: decode builder-escaped quotes so the block=/id= matchers below see plain quotes.
	if ( function_exists( 'wi_normalize_shortcode_quotes' ) ) {
		$content = wi_normalize_shortcode_quotes( $content );
	}

	// Detect [wi_webinar_block id="X" block="reg_…"] or [wi_webinar_block id="X" block="ty_…"]
	$campaign_id = 0;
	if ( preg_match_all( '/\[wi_webinar_block\b([^\]]+)\]/', $content, $all_m ) ) {
		foreach ( $all_m[1] as $attr_str ) {
			if ( ! preg_match( '/\bblock=\\\\?["\'](?:reg_|ty_)/', $attr_str ) ) {
				continue;
			}
			if ( preg_match( '/\bid=\\\\?["\'](\d+)\\\\?["\']/', $attr_str, $id_m ) ) {
				$campaign_id = (int) $id_m[1];
				break;
			}
		}
	}
	if ( $campaign_id <= 0 && ( preg_match( '/\[\s*webinarignition_ty_all\b/i', $content ) || preg_match( '/\[\s*webinarignition_ty_[a-z0-9_]+\b/i', $content ) ) ) {
		$campaign_id = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
	}
	if ( $campaign_id <= 0 ) {
		return;
	}

	update_post_meta( $post_id, '_wi_page_mode', 'gb_sc_custom' );
	// Store campaign link if not already set (allows shortcode to work without manual linking)
	if ( ! get_post_meta( $post_id, 'webinarignitionx_webinar_id', true ) ) {
		update_post_meta( $post_id, 'webinarignitionx_webinar_id', $campaign_id );
	}
	// _wp_page_template is intentionally NOT reset here.
	// If the admin selected a template (including WI's "Webinar Registration"), it should be
	// respected on the frontend. Default (native) rendering applies only when the template
	// meta is empty or 'default' — see inject_registration_template() for the bypass logic.
}
wi_register_save_surface( array( 'surfaces' => array( 'shortcode', 'reg', 'ty' ), 'priority' => 20, 'callback' => 'wi_sc_detect_on_save_post' ) );

/**
 * Campaign IDs that list this page in registration selection (custom + default).
 *
 * @param int $page_id Page ID.
 * @return int[]
 */
function wi_sc_page_linked_registration_campaign_ids( $page_id ) {
	$page_id = (int) $page_id;
	if ( $page_id <= 0 ) {
		return array();
	}
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$rows = $wpdb->get_col(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'webinarignition_campaign_%'"
	);
	$out = array();
	foreach ( (array) $rows as $option_name ) {
		$data = get_option( $option_name );
		if ( is_array( $data ) ) {
			$data = json_decode( wp_json_encode( $data ), false );
		}
		if ( ! is_object( $data ) ) {
			continue;
		}
		$cid = isset( $data->id ) ? (int) $data->id : (int) str_replace( 'webinarignition_campaign_', '', (string) $option_name );
		if ( $cid <= 0 ) {
			continue;
		}
		$linked = isset( $data->custom_registration_page )
			? array_values( array_filter( array_map( 'intval', (array) $data->custom_registration_page ) ) )
			: array();
		$default = isset( $data->default_registration_page ) ? (int) $data->default_registration_page : 0;
		if ( in_array( $page_id, $linked, true ) || $default === $page_id ) {
			$out[] = $cid;
		}
	}
	return array_values( array_unique( $out ) );
}

/**
 * Set or keep webinarignitionx_webinar_id without last-wins on shared registration pages.
 *
 * @param int $page_id     Page ID.
 * @param int $campaign_id Campaign ID being linked.
 * @return void
 */
function wi_sc_maybe_set_page_webinar_id_meta( $page_id, $campaign_id ) {
	$page_id     = (int) $page_id;
	$campaign_id = (int) $campaign_id;
	if ( $page_id <= 0 || $campaign_id <= 0 ) {
		return;
	}
	$existing = (int) get_post_meta( $page_id, 'webinarignitionx_webinar_id', true );
	if ( $existing < 1 || $existing === $campaign_id ) {
		update_post_meta( $page_id, 'webinarignitionx_webinar_id', $campaign_id );
	}
}

/**
 * After detach: drop or retarget webinarignitionx_webinar_id if still linked elsewhere.
 *
 * @param int $page_id         Page ID.
 * @param int $detached_campaign Campaign just detached.
 * @return void
 */
function wi_sc_sync_page_webinar_id_meta_after_detach( $page_id, $detached_campaign ) {
	$page_id           = (int) $page_id;
	$detached_campaign = (int) $detached_campaign;
	if ( $page_id <= 0 ) {
		return;
	}
	$meta = (int) get_post_meta( $page_id, 'webinarignitionx_webinar_id', true );
	$still = wi_sc_page_linked_registration_campaign_ids( $page_id );
	if ( empty( $still ) ) {
		if ( $meta > 0 ) {
			delete_post_meta( $page_id, 'webinarignitionx_webinar_id' );
		}
		return;
	}
	if ( $meta === $detached_campaign || $meta < 1 || ! in_array( $meta, $still, true ) ) {
		update_post_meta( $page_id, 'webinarignitionx_webinar_id', (int) $still[0] );
	}
}

/**
 * Link a page to a campaign (registration or thank-you). Shared by AJAX and bulk tools.
 *
 * @param int    $page_id     Page post ID.
 * @param int    $campaign_id Campaign id.
 * @param string $page_type   registration|thankyou.
 * @param bool   $set_default When true, prefer setting default registration page (registration only).
 * @return true|WP_Error
 */
function wi_sc_link_page_to_campaign_core( $page_id, $campaign_id, $page_type, $set_default ) {
	$page_id     = (int) $page_id;
	$campaign_id = (int) $campaign_id;
	if ( $page_id <= 0 || $campaign_id <= 0 || ! in_array( $page_type, array( 'registration', 'thankyou' ), true ) ) {
		return new WP_Error( 'wi_bad_params', __( 'Invalid link parameters.', 'webinar-ignition' ) );
	}
	if ( 'page' !== get_post_type( $page_id ) ) {
		return new WP_Error( 'wi_not_page', __( 'Not a page.', 'webinar-ignition' ) );
	}
	// Every "attach as registration page" button in the product ends up here — bulk attach, the
	// frontend notice, the panel, the builder wizard. wi_sc_unlinked_link_supported_for_campaign()
	// below only refuses a thank-you page for HC campaigns, so on GB and legacy one could be
	// written into custom_registration_page and default_registration_page unopposed. One guard on
	// the shared path covers all four buttons. Only a proven thankyou/closed page is refused.
	if ( 'registration' === $page_type
		&& function_exists( 'wi_page_role_blocks_registration_use' )
		&& wi_page_role_blocks_registration_use( $page_id ) ) {
		return new WP_Error(
			'wi_not_a_registration_page',
			__( 'This is a thank-you or ended page. Visitors see it after the webinar, so it cannot also be the page they sign up on. Pick another page.', 'webinar-ignition' )
		);
	}
	// Registration-Block-Pflicht: eine Seite darf nur als Registrierungsseite gekoppelt werden,
	// wenn sie für dieses Webinar tatsächlich eine WI-Reg-Fläche (wi_webinar_block block="reg_…")
	// enthält. Ohne diese Prüfung konnte eine beliebige Nicht-Reg-Seite (z. B. die AI-Prompter-
	// Frontend-Seite) an ein Webinar gekoppelt werden und den Besuchern eine leere „Registration
	// not available"-Seite zeigen. Der Attach-Knopf im Admin prüfte das schon; diese eine Stelle
	// deckt jetzt alle Koppel-Pfade ab (Bulk, Wizard, Frontend-Notice, Panel).
	//
	// Vorher fragt das Urteil: liegt der Shortcode in einem ausgeschalteten Builder, ist „kein
	// Shortcode" die falsche Auskunft. Der Host muss erfahren, welcher Builder aus ist.
	if ( 'registration' === $page_type && function_exists( 'wi_page_render_verdict' ) ) {
		$verdict = wi_page_render_verdict( $page_id );
		// `needs` setzt das Urteil nur, wenn der Shortcode in einem ausgeschalteten Builder liegt.
		// Auf `state` allein ist kein Verlass: eine Draft-Seite heißt `draft`, auch wenn der
		// Builder aus ist, und dann wäre „kein Shortcode" die falsche Auskunft.
		$needs_builder = isset( $verdict['needs'] ) ? (string) $verdict['needs'] : '';
		if ( '' !== $needs_builder && empty( $verdict['renders'] ) ) {
			return new WP_Error(
				'wi_builder_editor_off',
				sprintf(
					/* translators: %s: page builder name, for example Oxygen Builder. */
					__( 'This page stores its WebinarIgnition shortcode in %s, which is switched off. Switch it on, then attach the page.', 'webinar-ignition' ),
					$needs_builder
				)
			);
		}
	}
	if ( 'registration' === $page_type
		&& function_exists( 'wi_page_has_reg_shortcode_for_campaign' )
		&& ! wi_page_has_reg_shortcode_for_campaign( $page_id, $campaign_id ) ) {
		return new WP_Error(
			'wi_not_a_registration_page',
			__( 'This page has no registration shortcode for this webinar.', 'webinar-ignition' )
		);
	}
	if ( ! wi_sc_unlinked_link_supported_for_campaign( $page_id, $campaign_id ) ) {
		return new WP_Error(
			'wi_hc_no_custom_ty',
			__( 'HardCoded webinars use the built-in thank-you URL. A custom thank-you page cannot be linked.', 'webinar-ignition' )
		);
	}

	// Bulk attach: same campaign may be updated many times — object cache / alloptions can serve stale rows.
	if ( ! empty( $GLOBALS['wi_sc_bulk_attach_in_progress'] ) ) {
		// Prefer the in-request campaign map: multiple pages may target the same campaign; reloading
		// from DB each time can race object-cache / replicas and drop earlier bulk-appended page IDs.
		$bulk_map = function_exists( 'wi_sc_get_campaign_objects_map' ) ? wi_sc_get_campaign_objects_map() : array();
		if ( isset( $bulk_map[ $campaign_id ] ) && is_object( $bulk_map[ $campaign_id ] ) ) {
			$webinar_data = $bulk_map[ $campaign_id ];
		} else {
			$webinar_data = wi_sc_load_campaign_object_from_db( $campaign_id );
		}
	} else {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( 'webinarignition_campaign_' . $campaign_id, 'options' );
		}
		$webinar_data = get_option( 'webinarignition_campaign_' . $campaign_id );
	}
	if ( ! $webinar_data || ! is_object( $webinar_data ) ) {
		return new WP_Error( 'wi_no_campaign', __( 'Campaign not found.', 'webinar-ignition' ) );
	}

	if ( 'registration' === $page_type ) {
		$linked = isset( $webinar_data->custom_registration_page )
			? array_values( array_filter( array_map( 'intval', (array) $webinar_data->custom_registration_page ) ) )
			: array();
		if ( ! in_array( $page_id, $linked, true ) ) {
			$linked[] = $page_id;
		}
		$webinar_data->custom_registration_page = $linked;

		if ( $set_default || empty( $webinar_data->default_registration_page ) ) {
			$webinar_data->default_registration_page = $page_id;
		}
		wi_sc_maybe_set_page_webinar_id_meta( $page_id, $campaign_id );
	} elseif ( 'thankyou' === $page_type ) {
		$webinar_data->custom_thankyou_page = $page_id;
		update_post_meta( $page_id, 'webinarignitionx_webinar_id', $campaign_id );
		if ( function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( $page_id ) ) {
			update_post_meta( $page_id, 'webinarignition_thank_you_page', 1 );
		} elseif ( function_exists( 'wi_page_is_truly_wi_created' ) && wi_page_is_truly_wi_created( $page_id ) ) {
			update_post_meta( $page_id, 'webinarignition_thank_you_page', 1 );
		}
	}

	update_post_meta( $page_id, '_wi_page_mode', 'gb_sc_custom' );
	if ( ! empty( $GLOBALS['wi_sc_bulk_attach_in_progress'] ) && function_exists( 'wi_sc_update_campaign_option_raw' ) ) {
		wi_sc_update_campaign_option_raw( $campaign_id, $webinar_data );
	} else {
		update_option( 'webinarignition_campaign_' . $campaign_id, $webinar_data );
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( 'webinarignition_campaign_' . $campaign_id, 'options' );
		}
	}
	if ( function_exists( 'wi_sc_seed_campaign_objects_map' ) ) {
		wi_sc_seed_campaign_objects_map( $campaign_id, $webinar_data );
	}

	// Run after campaign is persisted so save_post / get_option paths see the TY link (wi_ty_ensure may wp_update_post).
	if ( 'thankyou' === $page_type && function_exists( 'wi_ty_ensure_default_gutenberg_thankyou_content' ) ) {
		$_wi_skip_ty_ensure = function_exists( 'wi_ty_native_post_has_content' ) && wi_ty_native_post_has_content( $page_id );
		if ( ! $_wi_skip_ty_ensure ) {
			wi_ty_ensure_default_gutenberg_thankyou_content( $page_id, $campaign_id );
		}
	}

	if ( function_exists( 'wi_auto_classify_registration_pages' ) ) {
		wi_auto_classify_registration_pages( $campaign_id );
	}
	if ( function_exists( 'wi_update_unlinked_sc_pages_for_post' ) ) {
		wi_update_unlinked_sc_pages_for_post( $page_id );
	}
	// Auch das Anhängen kann Inhalt schreiben (Danke-Seite) und ändert die Verknüpfung: das
	// gemerkte Urteil dieses Requests ist danach veraltet.
	if ( function_exists( 'wi_page_source_flush' ) ) {
		wi_page_source_flush( $page_id );
	}
	// Die Seitenliste der Kampagne ebenso (dritter Durchgang): beide Erfolgswege (Registrierung und
	// Danke) enden hier, und die AJAX-Antwort liest sie gleich wieder.
	if ( function_exists( 'wi_campaign_registration_pages_memo_flush' ) ) {
		wi_campaign_registration_pages_memo_flush( $campaign_id );
	}

	return true;
}

/**
 * Remove a page from a campaign's custom registration selection (not wizard-only pages).
 *
 * @param int $page_id     Page ID.
 * @param int $campaign_id Campaign ID.
 * @return true|WP_Error
 */
function wi_sc_detach_registration_from_campaign( $page_id, $campaign_id ) {
	$page_id     = (int) $page_id;
	$campaign_id = (int) $campaign_id;
	if ( $page_id <= 0 || $campaign_id <= 0 ) {
		return new WP_Error( 'wi_bad_params', __( 'Invalid detach parameters.', 'webinar-ignition' ) );
	}
	if ( function_exists( 'wi_page_is_truly_wi_created' ) && wi_page_is_truly_wi_created( $page_id ) ) {
		return new WP_Error( 'wi_wizard_page', __( 'Wizard-created pages cannot be auto-detached.', 'webinar-ignition' ) );
	}

	if ( function_exists( 'wp_cache_delete' ) ) {
		wp_cache_delete( 'webinarignition_campaign_' . $campaign_id, 'options' );
	}
	$webinar_data = get_option( 'webinarignition_campaign_' . $campaign_id );
	if ( ! $webinar_data || ! is_object( $webinar_data ) ) {
		return new WP_Error( 'wi_no_campaign', __( 'Campaign not found.', 'webinar-ignition' ) );
	}

	$linked = isset( $webinar_data->custom_registration_page )
		? array_values( array_filter( array_map( 'intval', (array) $webinar_data->custom_registration_page ) ) )
		: array();
	$default_reg = isset( $webinar_data->default_registration_page ) ? (int) $webinar_data->default_registration_page : 0;
	$in_custom   = in_array( $page_id, $linked, true );

	// wi_get_fallback_pages_without_sc() lists both custom_registration_page[] and default_registration_page.
	if ( $in_custom ) {
		$linked = array_values( array_diff( $linked, array( $page_id ) ) );
		$webinar_data->custom_registration_page = $linked;
		if ( $default_reg === $page_id ) {
			$webinar_data->default_registration_page = ! empty( $linked ) ? (int) $linked[0] : 0;
		}
	} elseif ( $default_reg === $page_id ) {
		// Page is only the default registration fallback (not present in custom_registration_page[]).
		$webinar_data->default_registration_page = ! empty( $linked ) ? (int) $linked[0] : 0;
	} else {
		// Dritter Zweig (Tobias 2026-11-10): die Seite steht in keiner Auswahl, trägt aber noch
		// eine Kampagnen-Markierung (webinarignitionx_webinar_id). Gemessen an Seite 5886: Oxygen
		// hält den Shortcode, die Kampagne listet die Seite nicht, und der Detach-Knopf antwortete
		// „Page is not in this campaign registration list." Der Host konnte die Behauptung also
		// nie loswerden. Hier fällt nur die Meta-Behauptung; Inhalt, _oxygen_data und der
		// Veröffentlichungsstatus bleiben unangetastet.
		$meta_campaign = (int) get_post_meta( $page_id, 'webinarignitionx_webinar_id', true );
		$still_linked  = function_exists( 'wi_sc_page_linked_registration_campaign_ids' )
			? wi_sc_page_linked_registration_campaign_ids( $page_id )
			: array();

		// Raum-, Danke- und Closed-Seite sind kein Rest (Fund 1). Sie tragen die
		// Kampagnen-Markierung absichtlich: der Raum und der Replay werden über genau dieses Meta
		// gefunden (wi_try_standalone_modern_room_funnel_for_post). Ein Detach löschte die Bindung,
		// der Host hätte den Raum verloren, ohne dass er das wollte. Hier wird nichts gelöscht,
		// die Antwort sagt warum.
		//
		// Gefragt wird kampagnenfest (Fund 6, dritter Durchgang): ist die Seite ein anderer Schritt
		// der Kampagne, die die Markierung hält? Das ist die Kampagne, die sie verlöre. Eine Seite,
		// die diese Kampagne selbst als Registrierungsseite führt (HC-Onepager: Registrierung und
		// Raum in einem), ist keine Sperre.
		$wi_mark_owner = $meta_campaign > 0 ? $meta_campaign : $campaign_id;
		if ( function_exists( 'wi_page_serves_another_funnel_step' ) && wi_page_serves_another_funnel_step( $page_id, $wi_mark_owner ) ) {
			return new WP_Error(
				'wi_other_funnel_step',
				__( 'This page serves another step of the funnel (live room, thank-you page or closed page), so its campaign mark has to stay. Nothing was changed.', 'webinar-ignition' )
			);
		}

		// Diese Kampagne ist gemeint, oder die Markierung zeigt auf eine Kampagne, die die Seite
		// nicht mehr listet. Zeigt sie auf eine Kampagne, die sie weiterhin führt, gehört die
		// Seite dorthin und dieser Aufruf hat hier nichts zu lösen.
		$stale_here = ( $meta_campaign === $campaign_id )
			|| ( $meta_campaign > 0 && ! in_array( $meta_campaign, $still_linked, true ) );
		if ( ! $stale_here ) {
			return new WP_Error( 'wi_not_linked', __( 'Page is not in this campaign registration list.', 'webinar-ignition' ) );
		}

		wi_sc_sync_page_webinar_id_meta_after_detach( $page_id, $campaign_id );

		// Die Rollensperre (_wi_primary_surface) nur löschen, wenn die Seite danach an KEINER
		// Kampagne mehr hängt: hängt sie noch an einer, bleibt sie, was sie war. Die frühere
		// Prüfung fragte, ob diese Kampagne in der Liste steht, und löschte die Sperre deshalb
		// auch dann, wenn die Seite noch an einer anderen Kampagne hing (Fund 5).
		$meta_after      = (int) get_post_meta( $page_id, 'webinarignitionx_webinar_id', true );
		$still_campaigns = function_exists( 'wi_sc_page_linked_registration_campaign_ids' )
			? wi_sc_page_linked_registration_campaign_ids( $page_id )
			: array();
		$left_everywhere = ( $meta_after !== $campaign_id ) && empty( $still_campaigns );
		if ( $left_everywhere && metadata_exists( 'post', $page_id, '_wi_primary_surface' ) ) {
			delete_post_meta( $page_id, '_wi_primary_surface' );
		}

		delete_transient( 'wi_fallback_pages_no_sc' );
		if ( function_exists( 'wi_invalidate_fallback_no_sc_cache' ) ) {
			wi_invalidate_fallback_no_sc_cache();
		}
		if ( function_exists( 'wi_intel_rows_cache_flush' ) ) {
			wi_intel_rows_cache_flush();
		}
		if ( function_exists( 'wi_update_unlinked_sc_pages_for_post' ) ) {
			wi_update_unlinked_sc_pages_for_post( $page_id );
		}
		if ( function_exists( 'wi_auto_classify_registration_pages' ) ) {
			wi_auto_classify_registration_pages( $campaign_id );
		}
		if ( function_exists( 'wi_page_source_flush' ) ) {
			wi_page_source_flush( $page_id );
		}
		// Die Seitenliste der Kampagne ist je Request gemerkt; nach dem Lösen der Marke muss die
		// nächste Abfrage im selben Request (die AJAX-Antwort!) den neuen Stand lesen (dritter
		// Durchgang). Ohne das zeigt die Antwort nach „Verknüpfung entfernen" die Seite weiter.
		if ( function_exists( 'wi_campaign_registration_pages_memo_flush' ) ) {
			wi_campaign_registration_pages_memo_flush( $campaign_id );
		}

		return true;
	}

	update_option( 'webinarignition_campaign_' . $campaign_id, $webinar_data );
	if ( function_exists( 'wp_cache_delete' ) ) {
		wp_cache_delete( 'webinarignition_campaign_' . $campaign_id, 'options' );
	}
	if ( function_exists( 'wi_sc_seed_campaign_objects_map' ) ) {
		wi_sc_seed_campaign_objects_map( $campaign_id, $webinar_data );
	}

	wi_sc_sync_page_webinar_id_meta_after_detach( $page_id, $campaign_id );

	delete_transient( 'wi_fallback_pages_no_sc' );
	if ( function_exists( 'wi_update_unlinked_sc_pages_for_post' ) ) {
		wi_update_unlinked_sc_pages_for_post( $page_id );
	}
	if ( function_exists( 'wi_auto_classify_registration_pages' ) ) {
		wi_auto_classify_registration_pages( $campaign_id );
	}
	// Das Urteil und die Verknüpfung sind je Request gemerkt; nach dem Koppeln muss der nächste
	// Aufruf im selben Request den neuen Stand lesen, nicht den von vor dem Klick.
	if ( function_exists( 'wi_page_source_flush' ) ) {
		wi_page_source_flush( $page_id );
	}
	// Und die Seitenliste der Kampagne, sonst nennt die AJAX-Antwort die gelöste Seite weiter
	// (dritter Durchgang).
	if ( function_exists( 'wi_campaign_registration_pages_memo_flush' ) ) {
		wi_campaign_registration_pages_memo_flush( $campaign_id );
	}

	return true;
}

/**
 * True when a WordPress page ID must not remain linked on a campaign (trashed or permanently gone).
 *
 * @param int $post_id Page ID.
 * @return bool
 */
function wi_campaign_post_id_should_strip_from_campaign_links( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id <= 0 ) {
		return false;
	}
	$st = get_post_status( $post_id );
	if ( false === $st ) {
		return true;
	}
	return 'trash' === $st;
}

/**
 * True when a page may appear in admin registration page pickers (publish/future only).
 *
 * @param int $post_id Page ID.
 * @return bool
 */
function wi_registration_page_is_selectable_in_admin( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id <= 0 || 'page' !== get_post_type( $post_id ) ) {
		return false;
	}
	$st = get_post_status( $post_id );
	return in_array( (string) $st, array( 'publish', 'future' ), true );
}

/**
 * @param array|mixed $page_ids Page IDs.
 * @return int[]
 */
function wi_campaign_filter_registration_selection_page_ids( $page_ids ) {
	$page_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $page_ids ) ) ) );
	if ( empty( $page_ids ) ) {
		return array();
	}
	return array_values( array_filter( $page_ids, 'wi_registration_page_is_selectable_in_admin' ) );
}

/**
 * Remove a page from registration selection fields only (keeps wizard template slots).
 *
 * @param object $data    Campaign option object (mutated).
 * @param int    $page_id Page ID.
 * @return bool True if modified.
 */
function wi_campaign_data_remove_page_from_registration_selection_only( &$data, $page_id ) {
	$page_id = (int) $page_id;
	if ( $page_id <= 0 || ! is_object( $data ) ) {
		return false;
	}
	$changed = false;
	$linked  = isset( $data->custom_registration_page )
		? array_values( array_filter( array_map( 'intval', (array) $data->custom_registration_page ) ) )
		: array();
	if ( in_array( $page_id, $linked, true ) ) {
		$data->custom_registration_page = array_values( array_diff( $linked, array( $page_id ) ) );
		$changed                        = true;
		$linked                         = (array) $data->custom_registration_page;
	}
	$default_reg = isset( $data->default_registration_page ) ? (int) $data->default_registration_page : 0;
	if ( $default_reg === $page_id ) {
		$data->default_registration_page = ! empty( $linked ) ? (int) $linked[0] : 0;
		$changed                          = true;
	}
	return $changed;
}

/**
 * Drop draft/trash/non-public pages from registration selection fields (not wizard slots).
 *
 * @param object $data Campaign option object (mutated).
 * @return bool True if modified.
 */
function wi_campaign_data_sanitize_inactive_registration_selections( &$data ) {
	if ( ! is_object( $data ) ) {
		return false;
	}
	$changed = false;
	if ( isset( $data->custom_registration_page ) ) {
		$linked   = array_values( array_filter( array_map( 'intval', (array) $data->custom_registration_page ) ) );
		$filtered = wi_campaign_filter_registration_selection_page_ids( $linked );
		if ( $filtered !== $linked ) {
			$data->custom_registration_page = $filtered;
			$changed                        = true;
		}
	}
	$default_reg = isset( $data->default_registration_page ) ? (int) $data->default_registration_page : 0;
	if ( $default_reg > 0 && ! wi_registration_page_is_selectable_in_admin( $default_reg ) ) {
		$linked = isset( $data->custom_registration_page )
			? wi_campaign_filter_registration_selection_page_ids( (array) $data->custom_registration_page )
			: array();
		$data->default_registration_page = ! empty( $linked ) ? (int) $linked[0] : 0;
		$changed                         = true;
	}
	return $changed;
}

/**
 * Remove a page from registration selection fields on all campaigns.
 *
 * @param int $page_id Page ID.
 * @return void
 */
function wi_campaign_unlink_page_from_registration_selection_all_campaigns( $page_id ) {
	$page_id = (int) $page_id;
	if ( $page_id <= 0 || 'page' !== get_post_type( $page_id ) ) {
		return;
	}
	if ( function_exists( 'wi_sc_bust_campaign_objects_map' ) ) {
		wi_sc_bust_campaign_objects_map();
	}
	global $wpdb;
	$rows = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'webinarignition_campaign_%'"
	);
	if ( empty( $rows ) ) {
		return;
	}
	foreach ( $rows as $option_name ) {
		if ( ! preg_match( '/^webinarignition_campaign_(\d+)$/', (string) $option_name, $m ) ) {
			continue;
		}
		$cid = (int) $m[1];
		if ( $cid <= 0 ) {
			continue;
		}
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $option_name, 'options' );
		}
		$cdata = get_option( $option_name );
		if ( ! is_object( $cdata ) ) {
			continue;
		}
		if ( ! wi_campaign_data_remove_page_from_registration_selection_only( $cdata, $page_id ) ) {
			continue;
		}
		update_option( $option_name, $cdata, false );
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $option_name, 'options' );
		}
		if ( function_exists( 'wi_sc_seed_campaign_objects_map' ) ) {
			wi_sc_seed_campaign_objects_map( $cid, $cdata );
		}
	}
	delete_transient( 'wi_fallback_pages_no_sc' );
}

/**
 * Remove one page from all campaign link fields (registration list, default, TY, funnel pages, wizard slots).
 *
 * @param object $data    Campaign option object (mutated).
 * @param int    $page_id Page ID to remove.
 * @return bool True if $data was modified.
 */
function wi_campaign_data_remove_page_id_from_campaign_object( &$data, $page_id ) {
	$page_id = (int) $page_id;
	if ( $page_id <= 0 || ! is_object( $data ) ) {
		return false;
	}
	$changed = false;

	if ( isset( $data->custom_registration_page ) ) {
		$linked = array_values( array_filter( array_map( 'intval', (array) $data->custom_registration_page ) ) );
		if ( in_array( $page_id, $linked, true ) ) {
			$data->custom_registration_page = array_values( array_diff( $linked, array( $page_id ) ) );
			$changed = true;
		}
	}

	$linked_after = isset( $data->custom_registration_page )
		? array_values( array_filter( array_map( 'intval', (array) $data->custom_registration_page ) ) )
		: array();
	$default_reg = isset( $data->default_registration_page ) ? (int) $data->default_registration_page : 0;
	if ( $default_reg === $page_id ) {
		$data->default_registration_page = ! empty( $linked_after ) ? (int) $linked_after[0] : 0;
		$changed = true;
	}

	foreach ( array( 'custom_thankyou_page', 'custom_webinar_page', 'custom_countdown_page', 'custom_closed_page', 'custom_replay_page' ) as $field ) {
		if ( empty( $data->$field ) ) {
			continue;
		}
		if ( (int) $data->$field === $page_id ) {
			$data->$field = '';
			$changed      = true;
		}
	}

	if ( ! empty( $data->custom_registration_pages ) ) {
		$slots         = (array) $data->custom_registration_pages;
		$slots_changed = false;
		foreach ( $slots as $idx => $slot ) {
			$slot = (array) $slot;
			if ( ! empty( $slot['page_id'] ) && (int) $slot['page_id'] === $page_id ) {
				$slot['page_id']   = 0;
				$slots[ $idx ]     = $slot;
				$slots_changed     = true;
			}
		}
		if ( $slots_changed ) {
			$data->custom_registration_pages = $slots;
			$changed                         = true;
		}
	}

	return $changed;
}

/**
 * Strip trashed / deleted page IDs from a campaign object (mutates in place).
 *
 * @param object $data Campaign option object.
 * @return bool True if $data was modified.
 */
function wi_campaign_data_sanitize_invalid_page_links( &$data ) {
	if ( ! is_object( $data ) || ! function_exists( 'wi_campaign_data_collect_linked_page_ids' ) ) {
		return false;
	}
	$ids = wi_campaign_data_collect_linked_page_ids( $data );
	$bad = array();
	foreach ( $ids as $pid ) {
		$pid = (int) $pid;
		if ( $pid > 0 && wi_campaign_post_id_should_strip_from_campaign_links( $pid ) ) {
			$bad[] = $pid;
		}
	}
	$bad     = array_values( array_unique( $bad ) );
	$changed = false;
	foreach ( $bad as $pid ) {
		if ( wi_campaign_data_remove_page_id_from_campaign_object( $data, $pid ) ) {
			$changed = true;
		}
	}
	return $changed;
}

/**
 * Remove a page from every campaign that references it (trash / delete hook).
 *
 * @param int $page_id WordPress page ID.
 * @return void
 */
function wi_campaign_unlink_page_from_all_campaigns( $page_id ) {
	$page_id = (int) $page_id;
	if ( $page_id <= 0 || 'page' !== get_post_type( $page_id ) ) {
		return;
	}

	if ( function_exists( 'wi_sc_bust_campaign_objects_map' ) ) {
		wi_sc_bust_campaign_objects_map();
	}

	global $wpdb;
	$rows = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'webinarignition_campaign_%'"
	);
	if ( empty( $rows ) ) {
		return;
	}

	$updated_campaigns = array();
	foreach ( $rows as $option_name ) {
		if ( ! preg_match( '/^webinarignition_campaign_(\d+)$/', (string) $option_name, $m ) ) {
			continue;
		}
		$cid = (int) $m[1];
		if ( $cid <= 0 ) {
			continue;
		}
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $option_name, 'options' );
		}
		$cdata = get_option( $option_name );
		if ( ! is_object( $cdata ) ) {
			continue;
		}
		if ( ! function_exists( 'wi_campaign_data_links_post_id' ) || ! wi_campaign_data_links_post_id( $cdata, $page_id ) ) {
			continue;
		}
		if ( ! wi_campaign_data_remove_page_id_from_campaign_object( $cdata, $page_id ) ) {
			continue;
		}
		update_option( $option_name, $cdata, false );
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $option_name, 'options' );
		}
		if ( function_exists( 'wi_sc_seed_campaign_objects_map' ) ) {
			wi_sc_seed_campaign_objects_map( $cid, $cdata );
		}
		$updated_campaigns[] = $cid;
	}

	if ( (int) get_post_meta( $page_id, 'webinarignitionx_webinar_id', true ) > 0 ) {
		delete_post_meta( $page_id, 'webinarignitionx_webinar_id' );
	}
	if ( get_post_meta( $page_id, 'webinarignition_thank_you_page', true ) ) {
		delete_post_meta( $page_id, 'webinarignition_thank_you_page' );
	}

	delete_transient( 'wi_fallback_pages_no_sc' );
	if ( function_exists( 'wi_unlinked_sc_invalidate_live_fresh' ) ) {
		wi_unlinked_sc_invalidate_live_fresh();
	}
	if ( function_exists( 'wi_update_unlinked_sc_pages_for_post' ) ) {
		wi_update_unlinked_sc_pages_for_post( $page_id );
	}
	foreach ( array_unique( array_map( 'intval', $updated_campaigns ) ) as $ucid ) {
		if ( $ucid > 0 && function_exists( 'wi_auto_classify_registration_pages' ) ) {
			wi_auto_classify_registration_pages( $ucid );
		}
	}
}

/**
 * When a page is trashed, drop it from all webinar campaign link fields.
 *
 * @param int $post_id Post ID.
 * @return void
 */
function wi_campaign_handle_wp_trash_post_unlink_pages( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id <= 0 || 'page' !== get_post_type( $post_id ) ) {
		return;
	}
	wi_campaign_unlink_page_from_all_campaigns( $post_id );
}
add_action( 'wp_trash_post', 'wi_campaign_handle_wp_trash_post_unlink_pages', 20 );
/**
 * When a page becomes draft or trash, remove it from registration selection lists.
 *
 * @param string  $new_status New post status.
 * @param string  $old_status Old post status.
 * @param WP_Post $post       Post object.
 */
function wi_campaign_handle_page_became_unselectable_for_registration( $new_status, $old_status, $post ) {
	if ( ! ( $post instanceof WP_Post ) || 'page' !== $post->post_type ) {
		return;
	}
	if ( $new_status === $old_status ) {
		return;
	}
	if ( ! in_array( (string) $new_status, array( 'draft', 'trash' ), true ) ) {
		return;
	}
	if ( 'trash' === $new_status ) {
		return;
	}
	wi_campaign_unlink_page_from_registration_selection_all_campaigns( (int) $post->ID );
}
add_action( 'transition_post_status', 'wi_campaign_handle_page_became_unselectable_for_registration', 20, 3 );


/**
 * Before permanent delete, remove the page from campaign options while the row still exists.
 *
 * @param int $post_id Post ID.
 * @return void
 */
function wi_campaign_handle_before_delete_post_unlink_pages( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id <= 0 || 'page' !== get_post_type( $post_id ) ) {
		return;
	}
	wi_campaign_unlink_page_from_all_campaigns( $post_id );
}
add_action( 'before_delete_post', 'wi_campaign_handle_before_delete_post_unlink_pages', 20 );

/**
 * After any campaign option write, strip trashed/deleted page IDs (safety net on webinar save / imports).
 *
 * @param string $option    Option name.
 * @param mixed  $old_value Previous value (unused).
 * @param mixed  $value     New value.
 * @return void
 */
function wi_campaign_handle_option_updated_sanitize_dead_pages( $option, $old_value, $value ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
	if ( ! is_string( $option ) || ! preg_match( '/^webinarignition_campaign_(\d+)$/', $option, $m ) ) {
		return;
	}
	if ( ! is_object( $value ) ) {
		return;
	}
	static $wi_campaign_sanitize_dead_links_recursing = false;
	if ( $wi_campaign_sanitize_dead_links_recursing ) {
		return;
	}
	$campaign_id = (int) $m[1];
	if ( $campaign_id <= 0 ) {
		return;
	}
	if ( function_exists( 'wp_cache_delete' ) ) {
		wp_cache_delete( $option, 'options' );
	}
	$fresh = get_option( $option );
	if ( ! is_object( $fresh ) ) {
		return;
	}
	$wi_sanitize_changed = wi_campaign_data_sanitize_invalid_page_links( $fresh );
	if ( function_exists( 'wi_campaign_data_sanitize_inactive_registration_selections' ) ) {
		if ( wi_campaign_data_sanitize_inactive_registration_selections( $fresh ) ) {
			$wi_sanitize_changed = true;
		}
	}
	if ( ! $wi_sanitize_changed ) {
		return;
	}
	$wi_campaign_sanitize_dead_links_recursing = true;
	update_option( $option, $fresh, false );
	if ( function_exists( 'wp_cache_delete' ) ) {
		wp_cache_delete( $option, 'options' );
	}
	if ( function_exists( 'wi_sc_seed_campaign_objects_map' ) ) {
		wi_sc_seed_campaign_objects_map( $campaign_id, $fresh );
	}
	delete_transient( 'wi_fallback_pages_no_sc' );
	if ( function_exists( 'wi_unlinked_sc_invalidate_live_fresh' ) ) {
		wi_unlinked_sc_invalidate_live_fresh();
	}
	if ( function_exists( 'wi_auto_classify_registration_pages' ) ) {
		wi_auto_classify_registration_pages( $campaign_id );
	}
	$wi_campaign_sanitize_dead_links_recursing = false;
}
add_action( 'updated_option', 'wi_campaign_handle_option_updated_sanitize_dead_pages', 99, 3 );

/**
 * Publish draft webinar when a registration page is linked (page_builder / SC attach).
 *
 * @param int  $campaign_id   Campaign id.
 * @param bool $publish_first Page was published as part of link.
 * @param bool $set_default   Page set as default registration page.
 * @return bool True when webinar_status changed to published.
 */
function wi_sc_maybe_publish_campaign_on_page_link( $campaign_id, $publish_first = false, $set_default = false ) {
	$campaign_id = (int) $campaign_id;
	if ( $campaign_id <= 0 || ( ! $publish_first && ! $set_default ) ) {
		return false;
	}
	if ( ! current_user_can( 'edit_posts' ) ) {
		return false;
	}
	$option_key   = 'webinarignition_campaign_' . $campaign_id;
	$webinar_data = get_option( $option_key );
	if ( ! $webinar_data || ! is_object( $webinar_data ) ) {
		return false;
	}
	if ( isset( $webinar_data->webinar_status ) && 'draft' !== (string) $webinar_data->webinar_status ) {
		return false;
	}
	// Free language limit: block auto-publish if language does not match active free language.
	if ( function_exists( 'wi_free_language_can_publish' ) ) {
		$wi_lang = isset( $webinar_data->webinar_lang ) ? (string) $webinar_data->webinar_lang : 'en_US';
		$wi_can  = wi_free_language_can_publish( $campaign_id, $wi_lang );
		if ( ! $wi_can['can'] ) {
			return false;
		}
	}
	$webinar_data->webinar_status = 'published';
	update_option( $option_key, $webinar_data );
	if ( function_exists( 'wp_cache_delete' ) ) {
		wp_cache_delete( $option_key, 'options' );
	}
	if ( function_exists( 'wi_sc_seed_campaign_objects_map' ) ) {
		wi_sc_seed_campaign_objects_map( $campaign_id, $webinar_data );
	}
	return true;
}

/**
 * AJAX: link an SC Custom page to a WebinarIgnition campaign.
 * Adds the page to custom_registration_page[] (or sets custom_thankyou_page for ty pages),
 * optionally sets it as the default, and marks the page as gb_sc_custom.
 *
 * POST params:
 *   nonce         wp_nonce (action = wi_sc_link_page)
 *   page_id       int
 *   campaign_id   int
 *   page_type     'registration' | 'thankyou'
 *   set_default   '1' | '0'
 *
 * @return void
 */
function wi_ajax_sc_link_page_to_campaign() {
	check_ajax_referer( 'wi_sc_link_page', 'nonce' );
	if ( ! current_user_can( 'edit_pages' ) ) {
		wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
	}

	$page_id      = isset( $_POST['page_id'] ) ? (int) $_POST['page_id'] : 0;
	$campaign_id  = isset( $_POST['campaign_id'] ) ? (int) $_POST['campaign_id'] : 0;
	$page_type    = isset( $_POST['page_type'] ) ? sanitize_text_field( wp_unslash( $_POST['page_type'] ) ) : '';
	$set_default  = ! empty( $_POST['set_default'] ) && '1' === (string) $_POST['set_default'];
	$publish_first = ! empty( $_POST['publish_first'] ) && '1' === (string) $_POST['publish_first'];

	if ( $publish_first ) {
		if ( ! current_user_can( 'publish_pages' ) || ! current_user_can( 'edit_page', $page_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to publish this page.', 'webinar-ignition' ) ), 403 );
		}
		$publish_result = wp_update_post( array(
			'ID'          => $page_id,
			'post_status' => 'publish',
		), true );
		if ( is_wp_error( $publish_result ) ) {
			wp_send_json_error( array( 'message' => $publish_result->get_error_message() ) );
		}
	}

	$result = wi_sc_link_page_to_campaign_core( $page_id, $campaign_id, $page_type, $set_default );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ) );
	}

	$webinar_published = false;
	if ( 'registration' === $page_type ) {
		$webinar_published = wi_sc_maybe_publish_campaign_on_page_link( $campaign_id, $publish_first, $set_default );
	}

	wp_send_json_success(
		array(
			'page_id'      => $page_id,
			'campaign_id'  => $campaign_id,
			'page_type'    => $page_type,
			'is_default'   => (bool) $set_default,
			'webinar_published' => $webinar_published,
		)
	);
}
add_action( 'wp_ajax_wi_sc_link_page_to_campaign', 'wi_ajax_sc_link_page_to_campaign' );

/**
 * Merge duplicate wi_unlinked_sc_pages rows that share the same page_id so bulk attach counts once per page.
 *
 * @param array $entries Raw entries from option.
 * @return array One entry per page_id, campaigns de-duplicated by campaign id.
 */
function wi_sc_merge_unlinked_entries_by_page_id( array $entries ) {
	$by = array();
	foreach ( $entries as $entry ) {
		if ( empty( $entry['page_id'] ) ) {
			continue;
		}
		$pid = (int) $entry['page_id'];
		if ( ! isset( $by[ $pid ] ) ) {
			$by[ $pid ] = array(
				'page_id'    => $pid,
				'page_title' => isset( $entry['page_title'] ) ? (string) $entry['page_title'] : '',
				'campaigns'  => array(),
				'_wi_cids'   => array(),
			);
		}
		if ( $by[ $pid ]['page_title'] === '' && ! empty( $entry['page_title'] ) ) {
			$by[ $pid ]['page_title'] = (string) $entry['page_title'];
		}
		foreach ( (array) ( $entry['campaigns'] ?? array() ) as $camp ) {
			if ( empty( $camp['id'] ) ) {
				continue;
			}
			$cid = (int) $camp['id'];
			if ( isset( $by[ $pid ]['_wi_cids'][ $cid ] ) ) {
				continue;
			}
			$by[ $pid ]['_wi_cids'][ $cid ] = true;
			$by[ $pid ]['campaigns'][]      = $camp;
		}
	}
	$out = array();
	foreach ( $by as $row ) {
		unset( $row['_wi_cids'] );
		$out[] = $row;
	}
	return $out;
}

/**
 * Option flag: unlinked SC index was last matched against live campaign link data (wi_sc_filter_still_unlinked_live_entries).
 * When absent, the next sync runs that validation once, then sets the flag — avoids thousands of queries on every webinar list reload.
 *
 * @return void
 */
function wi_unlinked_sc_invalidate_live_fresh() {
	delete_option( 'wi_unlinked_sc_live_fresh' );
}

/**
 * @return void
 */
function wi_unlinked_sc_mark_live_fresh() {
	update_option( 'wi_unlinked_sc_live_fresh', '1', false );
}

/**
 * @return bool
 */
function wi_unlinked_sc_is_live_fresh() {
	return '1' === (string) get_option( 'wi_unlinked_sc_live_fresh', '' );
}

/**
 * When a campaign option changes, the stored unlinked index may be stale vs. linked page IDs.
 *
 * @param string $option Option name.
 * @return void
 */
function wi_unlinked_sc_maybe_invalidate_on_campaign_option_change( $option ) {
	$option = (string) $option;
	if ( strpos( $option, 'webinarignition_campaign_' ) !== 0 ) {
		return;
	}
	wi_unlinked_sc_invalidate_live_fresh();
}

/**
 * Read one campaign option object straight from wp_options (bypasses get_option / alloptions object cache).
 * Used during bulk SC attach when the same campaign is updated many times per request.
 *
 * @param int $campaign_id Campaign id.
 * @return object|null
 */
function wi_sc_load_campaign_object_from_db( $campaign_id ) {
	global $wpdb;
	$campaign_id = (int) $campaign_id;
	if ( $campaign_id <= 0 ) {
		return null;
	}
	$name = 'webinarignition_campaign_' . $campaign_id;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$row = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $name ) );
	if ( null === $row || '' === $row ) {
		return null;
	}
	$val = maybe_unserialize( $row );
	return is_object( $val ) ? $val : null;
}

/**
 * Persist a campaign option while bypassing update_option() equality / cache quirks (bulk attach).
 *
 * @param int    $campaign_id Campaign id.
 * @param object $data        Full campaign object to store.
 * @return void
 */
function wi_sc_update_campaign_option_raw( $campaign_id, $data ) {
	global $wpdb;
	$campaign_id = (int) $campaign_id;
	if ( $campaign_id <= 0 || ! is_object( $data ) ) {
		return;
	}
	$name = 'webinarignition_campaign_' . $campaign_id;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$old_row = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $name ) );
	$old_un  = ( null !== $old_row && '' !== $old_row ) ? maybe_unserialize( $old_row ) : null;

	$serialized = maybe_serialize( $data );

	if ( null === $old_row || '' === $old_row ) {
		$autoload = 'no';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$wpdb->options,
			array(
				'option_name'  => $name,
				'option_value' => $serialized,
				'autoload'     => $autoload,
			),
			array( '%s', '%s', '%s' )
		);
		do_action( 'added_option', $name, $data );
	} else {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->update(
			$wpdb->options,
			array( 'option_value' => $serialized ),
			array( 'option_name' => $name ),
			array( '%s' ),
			array( '%s' )
		);
		if ( (string) $old_row !== (string) $serialized ) {
			do_action( 'updated_option', $name, $old_un, $data );
		}
	}

	if ( function_exists( 'wp_cache_delete' ) ) {
		wp_cache_delete( $name, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}
}

/**
 * Load all webinarignition_campaign_* option objects in one query (avoids N× get_option on admin notices).
 *
 * @return array<int, object> Campaign ID => option object.
 */
function wi_sc_build_campaign_objects_map() {
	global $wpdb;
	$map = array();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$rows = $wpdb->get_results(
		"SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'webinarignition_campaign_%'",
		ARRAY_A
	);
	if ( empty( $rows ) ) {
		return $map;
	}
	foreach ( $rows as $row ) {
		$cid = (int) str_replace( 'webinarignition_campaign_', '', $row['option_name'] );
		if ( $cid <= 0 ) {
			continue;
		}
		$val = maybe_unserialize( $row['option_value'] );
		if ( is_object( $val ) ) {
			$map[ $cid ] = $val;
		}
	}
	return $map;
}

/**
 * Request-level cache for wi_sc_build_campaign_objects_map().
 *
 * @return array<int, object>
 */
function wi_sc_get_campaign_objects_map() {
	if ( isset( $GLOBALS['wi_sc_campaign_opt_map_v1'] ) && is_array( $GLOBALS['wi_sc_campaign_opt_map_v1'] ) ) {
		return $GLOBALS['wi_sc_campaign_opt_map_v1'];
	}
	$GLOBALS['wi_sc_campaign_opt_map_v1'] = wi_sc_build_campaign_objects_map();
	return $GLOBALS['wi_sc_campaign_opt_map_v1'];
}

/**
 * Drop cached campaign map (e.g. after full rescan or when stale).
 */
function wi_sc_bust_campaign_objects_map() {
	unset( $GLOBALS['wi_sc_campaign_opt_map_v1'] );
}

/**
 * Keep request cache in sync after update_option( webinarignition_campaign_* ).
 *
 * @param int    $campaign_id Campaign ID.
 * @param object $data        Updated campaign object.
 */
function wi_sc_seed_campaign_objects_map( $campaign_id, $data ) {
	$cid = (int) $campaign_id;
	if ( $cid <= 0 || ! is_object( $data ) ) {
		return;
	}
	if ( isset( $GLOBALS['wi_sc_campaign_opt_map_v1'] ) && is_array( $GLOBALS['wi_sc_campaign_opt_map_v1'] ) ) {
		$GLOBALS['wi_sc_campaign_opt_map_v1'][ $cid ] = $data;
	}
}

/**
 * True when the page has a front-end permalink that works for normal visitors (not draft/trash/private).
 *
 * @param int $post_id Page ID.
 * @return bool
 */
function wi_sc_unlinked_page_is_publicly_viewable_status( $post_id ) {
	$st = get_post_status( (int) $post_id );
	return in_array( (string) $st, array( 'publish', 'future' ), true );
}

/**
 * Live-filter unlinked SC index entries (same rules as admin notice).
 *
 * @param array    $entries       Already merged-by-page_id.
 * @param array<int, object>|null $campaign_map Optional preloaded map; default one SQL load via wi_sc_get_campaign_objects_map().
 * @return array{ live: array<int, array>, stale_pids: int[] }
 */
function wi_sc_filter_still_unlinked_live_entries( array $entries, ?array $campaign_map = null ) {
	$live       = array();
	$stale_pids = array();
	if ( null === $campaign_map ) {
		$campaign_map = wi_sc_get_campaign_objects_map();
	}
	$prime_ids = array();
	foreach ( $entries as $e ) {
		if ( ! empty( $e['page_id'] ) ) {
			$prime_ids[] = (int) $e['page_id'];
		}
	}
	$prime_ids = array_values( array_unique( array_filter( $prime_ids ) ) );
	if ( ! empty( $prime_ids ) ) {
		_prime_post_caches( $prime_ids, false, true );
	}
	foreach ( $entries as $entry ) {
		if ( empty( $entry['page_id'] ) || empty( $entry['campaigns'] ) ) {
			continue;
		}
		$pid = (int) $entry['page_id'];
		// Trashed pages (and permanently deleted posts) are dropped entirely; restoring fires save_post and re-adds the row.
		$_wi_pid_status = get_post_status( $pid );
		if ( false === $_wi_pid_status || 'trash' === $_wi_pid_status ) {
			$stale_pids[] = $pid;
			continue;
		}
		$post_obj = get_post( $pid );
		if ( ! $post_obj || 'page' !== $post_obj->post_type ) {
			$stale_pids[] = $pid;
			continue;
		}
		$surface_ok = wi_sc_unlinked_page_is_publicly_viewable_status( $pid );
		$still_unlinked = array();
		foreach ( (array) $entry['campaigns'] as $camp ) {
			if ( empty( $camp['id'] ) ) {
				continue;
			}
			$cid   = (int) $camp['id'];
			$cdata = isset( $campaign_map[ $cid ] ) ? $campaign_map[ $cid ] : null;
			if ( ! is_object( $cdata ) ) {
				continue;
			}
			$linked = function_exists( 'wi_post_is_linked_wi_campaign_page' ) && wi_post_is_linked_wi_campaign_page( $pid, array( $cid ) );
			// Linked + published: hidden. Draft/trash/etc. stay visible so dead campaign links or restore work is obvious.
			if ( $linked && $surface_ok ) {
				continue;
			}
			// Expected secondary GB TY (the non-active valid TY for the same campaign) clears from the live index too.
			if ( $surface_ok && function_exists( 'wi_page_is_expected_secondary_thankyou_for_campaign' ) && wi_page_is_expected_secondary_thankyou_for_campaign( $pid, $cid ) ) {
				continue;
			}
			if ( ! wi_sc_unlinked_link_supported_for_campaign( $pid, $cid ) ) {
				continue;
			}
			$still_unlinked[] = $camp;
		}
		if ( ! empty( $still_unlinked ) ) {
			$entry['campaigns'] = $still_unlinked;
			$live[]             = $entry;
		}
	}
	return array(
		'live'        => $live,
		'stale_pids'  => array_values( array_unique( array_map( 'intval', $stale_pids ) ) ),
	);
}

/**
 * Decide registration vs thank-you link for bulk attach from page content (TY blocks must use thankyou).
 *
 * @param int $post_id     Page ID.
 * @param int $campaign_id Campaign ID from the unlinked index.
 * @return string 'registration'|'thankyou'
 */
function wi_sc_bulk_detect_link_page_type( $post_id, $campaign_id ) {
	$post_id     = (int) $post_id;
	$campaign_id = (int) $campaign_id;
	if ( $post_id <= 0 || $campaign_id <= 0 ) {
		return 'registration';
	}
	// The canonical role decides first, exactly as wi_page_role() documents: a proven
	// thank-you/closed page links as TY, a proven registration page as registration — no second
	// guess from block markup. Only 'unknown'/'room' fall through to the shortcode scan below,
	// which stays unchanged.
	if ( function_exists( 'wi_page_role' ) ) {
		$role = (string) wi_page_role( $post_id );
		if ( 'thankyou' === $role || 'closed' === $role ) {
			return 'thankyou';
		}
		if ( 'registration' === $role ) {
			return 'registration';
		}
	}
	$chunks = array();
	if ( class_exists( 'WebinarIgnition_Theme_Manager' ) && is_callable( array( 'WebinarIgnition_Theme_Manager', 'collect_markup_source_strings' ) ) ) {
		$chunks = WebinarIgnition_Theme_Manager::collect_markup_source_strings( $post_id );
	}
	if ( empty( $chunks ) ) {
		$chunks = array( (string) get_post_field( 'post_content', $post_id ) );
	}
	$idq = preg_quote( (string) $campaign_id, '/' );
	foreach ( $chunks as $blob ) {
		if ( function_exists( 'wi_normalize_shortcode_quotes' ) ) {
			$blob = wi_normalize_shortcode_quotes( (string) $blob ); // #Builder-Escape.
		}
		if ( preg_match( '/\[\s*wi_webinar_block\b[^\]]*\bid=\\\\?["\']' . $idq . '\\\\?["\'][^\]]*\bblock=\\\\?["\']ty_/i', $blob ) ) {
			return 'thankyou';
		}
	}
	return 'registration';
}

/**
 * Whether unlinked-SC connect/bulk attach can link this page to this campaign.
 * HC campaigns have no custom thank-you page (TY stays on ?thankyou at the main permalink).
 *
 * @param int $post_id     Page ID.
 * @param int $campaign_id Campaign ID.
 * @return bool
 */
function wi_sc_unlinked_link_supported_for_campaign( $post_id, $campaign_id ) {
	$post_id     = (int) $post_id;
	$campaign_id = (int) $campaign_id;
	if ( $post_id <= 0 || $campaign_id <= 0 ) {
		return false;
	}
	if ( ! function_exists( 'wi_is_hc' ) || ! wi_is_hc( $campaign_id ) ) {
		return true;
	}
	if ( 'thankyou' === wi_sc_bulk_detect_link_page_type( $post_id, $campaign_id ) ) {
		return false;
	}
	$surfaces = get_post_meta( $post_id, '_wi_surfaces', true );
	if ( is_array( $surfaces ) && in_array( 'ty', $surfaces, true ) ) {
		return false;
	}
	if ( (int) get_post_meta( $post_id, 'webinarignition_thank_you_page', true ) ) {
		return false;
	}
	return true;
}

/**
 *
 * @return void
 */
function wi_ajax_bulk_sc_attach_unlinked() {
	check_ajax_referer( 'wi_bulk_sc_campaign_fix', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
	}

	$stored  = get_option( 'wi_unlinked_sc_pages', array() );
	$entries = ! empty( $stored['entries'] ) ? (array) $stored['entries'] : array();
	if ( empty( $entries ) ) {
		wp_send_json_success(
			array(
				'attached'        => 0,
				'skipped_multi'   => 0,
				'noop_already'    => 0,
				'unique_pages'    => 0,
				'message'         => __( 'Nothing to attach.', 'webinar-ignition' ),
			)
		);
	}

	$merged       = wi_sc_merge_unlinked_entries_by_page_id( $entries );
	$filtered     = wi_sc_filter_still_unlinked_live_entries( $merged );
	$live_entries = $filtered['live'];
	// Keep DB index aligned with what the notice table shows (dedupe + live link check).
	update_option(
		'wi_unlinked_sc_pages',
		array(
			'timestamp' => time(),
			'entries'   => $live_entries,
		),
		false
	);

	if ( empty( $live_entries ) ) {
		wp_send_json_success(
			array(
				'attached'      => 0,
				'skipped_multi' => 0,
				'noop_already'  => 0,
				'unique_pages'  => 0,
				'message'       => __( 'Nothing to attach.', 'webinar-ignition' ),
			)
		);
	}

	$attached       = 0;
	$skipped_multi  = 0;
	$noop_already   = 0;
	$messages       = array();

	$GLOBALS['wi_sc_bulk_attach_in_progress'] = true;
	try {
		foreach ( $live_entries as $entry ) {
			$pid   = (int) $entry['page_id'];
			$camps = $entry['campaigns'];
			if ( count( $camps ) !== 1 ) {
				++$skipped_multi;
				continue;
			}
			$cid = (int) $camps[0]['id'];
			if ( $cid <= 0 ) {
				continue;
			}
			$cmap  = wi_sc_get_campaign_objects_map();
			$cdata = isset( $cmap[ $cid ] ) ? $cmap[ $cid ] : null;
			if ( is_object( $cdata ) && function_exists( 'wi_campaign_data_links_post_id' ) && wi_campaign_data_links_post_id( $cdata, $pid ) ) {
				++$noop_already;
				if ( function_exists( 'wi_update_unlinked_sc_pages_for_post' ) ) {
					wi_update_unlinked_sc_pages_for_post( $pid );
				}
				continue;
			}
			// The campaign's own main container page is never attached as a registration page:
			// linking it would write webinarignitionx_webinar_id / _wi_primary_surface onto the
			// title-only container (measured wp2leads.com campaign 27, page 2250).
			if ( function_exists( 'wi_page_is_campaign_main_page' ) && wi_page_is_campaign_main_page( $pid, $cid ) ) {
				continue;
			}
			$page_type = wi_sc_bulk_detect_link_page_type( $pid, $cid );
			$res       = wi_sc_link_page_to_campaign_core( $pid, $cid, $page_type, false );
			if ( is_wp_error( $res ) ) {
				$messages[] = sprintf( /* translators: 1: page ID, 2: campaign ID, 3: error text */ __( 'Page %1$d → Webinar %2$d: %3$s', 'webinar-ignition' ), $pid, $cid, $res->get_error_message() );
				continue;
			}
			++$attached;
		}
	} finally {
		unset( $GLOBALS['wi_sc_bulk_attach_in_progress'] );
	}

	// Full resync so the yellow notice and wi_unlinked_sc_pages match DB after bulk (incremental updates can lag).
	if ( ! empty( $live_entries ) && function_exists( 'wi_rescan_all_pages_for_unlinked_shortcodes' ) ) {
		// Some hosts (Redis object cache) keep a stale `alloptions` blob — flush once before rescan.
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
		wi_sc_bust_campaign_objects_map();
		wi_rescan_all_pages_for_unlinked_shortcodes();
	}

	wp_send_json_success(
		array(
			'attached'        => $attached,
			'skipped_multi'   => $skipped_multi,
			'noop_already'    => $noop_already,
			'unique_pages'    => count( $live_entries ),
			'messages'        => $messages,
		)
	);
}
add_action( 'wp_ajax_wi_bulk_sc_attach_unlinked', 'wi_ajax_bulk_sc_attach_unlinked' );

/**
 * AJAX: bulk-remove registration fallback links for pages that have no WI shortcode (cached list).
 *
 * @return void
 */
function wi_ajax_bulk_sc_detach_fallback_no_sc() {
	check_ajax_referer( 'wi_bulk_sc_campaign_fix', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
	}

	if ( function_exists( 'wi_invalidate_fallback_no_sc_cache' ) ) {
		wi_invalidate_fallback_no_sc_cache();
	} else {
		delete_transient( 'wi_fallback_pages_no_sc' );
		delete_transient( 'wi_fallback_pages_no_sc_v2' );
	}
	$list = wi_get_fallback_pages_without_sc();
	if ( empty( $list ) ) {
		wp_send_json_success( array( 'detached' => 0, 'message' => __( 'Nothing to detach.', 'webinar-ignition' ) ) );
	}

	$detached      = 0;
	$skipped_draft = 0;
	$skipped_wi    = 0;
	$errors        = array();
	foreach ( $list as $row ) {
		$pid = isset( $row['page_id'] ) ? (int) $row['page_id'] : 0;
		$cid = isset( $row['campaign_id'] ) ? (int) $row['campaign_id'] : 0;
		if ( $pid <= 0 || $cid <= 0 ) {
			continue;
		}
		// Only registration no-shortcode rows are detachable; TY no-countdown rows (P91) are edit-only.
		if ( isset( $row['problem'] ) && 'no_shortcode' !== $row['problem'] ) {
			continue;
		}
		// Leave draft/private/pending pages alone ("draft falls weg"); trash pages are dead links
		// and must still be detached from the registration selection.
		$pstatus = get_post_status( $pid );
		if ( ! in_array( $pstatus, array( 'publish', 'future', 'trash' ), true ) ) {
			++$skipped_draft;
			continue;
		}
		$res = wi_sc_detach_registration_from_campaign( $pid, $cid );
		if ( is_wp_error( $res ) ) {
			if ( 'wi_wizard_page' === $res->get_error_code() ) {
				++$skipped_wi;
				continue;
			}
			$errors[] = sprintf( 'Page %d / Webinar %d: %s', $pid, $cid, $res->get_error_message() );
			continue;
		}
		++$detached;
		// Die Seitenliste der betroffenen Kampagne je Request vergessen, sonst zählt die Antwort
		// (und jeder spätere Aufruf dieses Requests) die gelöste Seite weiter (dritter Durchgang).
		if ( function_exists( 'wi_campaign_registration_pages_memo_flush' ) ) {
			wi_campaign_registration_pages_memo_flush( $cid );
		}
	}

	if ( function_exists( 'wi_invalidate_fallback_no_sc_cache' ) ) {
		wi_invalidate_fallback_no_sc_cache();
	} else {
		delete_transient( 'wi_fallback_pages_no_sc' );
		delete_transient( 'wi_fallback_pages_no_sc_v2' );
	}

	wp_send_json_success(
		array(
			'detached'      => $detached,
			'skipped_draft' => $skipped_draft,
			'skipped_wi'    => $skipped_wi,
			'errors'        => $errors,
		)
	);
}
add_action( 'wp_ajax_wi_bulk_sc_detach_fallback_no_sc', 'wi_ajax_bulk_sc_detach_fallback_no_sc' );

// =============================================================================
// UNLINKED SC PAGE INDEX
// =============================================================================

/**
 * Extract all WebinarIgnition campaign IDs referenced by [wi_webinar_block id="X"] shortcodes
 * in a page's post_content. Only post_type = page is considered; blog posts and CPTs are excluded.
 *
 * @param int $post_id
 * @return int[] Unique campaign IDs.
 */
function wi_scan_page_for_wi_sc_ids( $post_id ) {
	$post_id = (int) $post_id;
	if ( 'page' !== get_post_type( $post_id ) ) {
		return array();
	}
	$chunks = array();
	if ( class_exists( 'WebinarIgnition_Theme_Manager' ) && is_callable( array( 'WebinarIgnition_Theme_Manager', 'collect_markup_source_strings' ) ) ) {
		$chunks = WebinarIgnition_Theme_Manager::collect_markup_source_strings( $post_id );
	}
	if ( empty( $chunks ) ) {
		$chunks = array( (string) get_post_field( 'post_content', $post_id ) );
	}
	$ids = array();
	foreach ( $chunks as $content ) {
		if ( empty( $content ) ) {
			continue;
		}
		if ( function_exists( 'wi_normalize_shortcode_quotes' ) ) {
			$content = wi_normalize_shortcode_quotes( (string) $content ); // #Builder-Escape.
		}
		if ( preg_match_all( '/\[\s*wi_webinar_block\b([^\]]+)\]/i', $content, $matches ) ) {
			foreach ( $matches[1] as $attrs ) {
				if ( preg_match( '/\bid=\\\\?["\'](\d+)\\\\?["\']/', $attrs, $m ) ) {
					$cid = (int) $m[1];
					if ( $cid > 0 ) {
						$ids[] = $cid;
					}
				}
			}
		}
	}
	return array_values( array_unique( $ids ) );
}

/**
 * Collect all page IDs that were explicitly created by the WI campaign wizard across all campaigns.
 * Checks both custom_registration_pages wizard-slot arrays and _wi_created_by_wi meta.
 *
 * @return int[]
 */
function wi_collect_all_wizard_created_page_ids() {
	global $wpdb;
	$ids = array();

	$rows = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'webinarignition_campaign_%'"
	);
	foreach ( $rows as $option_name ) {
		$cid = (int) str_replace( 'webinarignition_campaign_', '', $option_name );
		if ( $cid <= 0 ) {
			continue;
		}
		$data = get_option( $option_name );
		if ( ! is_object( $data ) || empty( $data->custom_registration_pages ) ) {
			continue;
		}
		foreach ( (array) $data->custom_registration_pages as $slot ) {
			$slot = (array) $slot;
			if ( ! empty( $slot['page_id'] ) ) {
				$ids[] = (int) $slot['page_id'];
			}
		}
	}

	// Also collect via post meta (pages created outside of wizard slot but still marked).
	$meta_ids = $wpdb->get_col( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s",
		'_wi_created_by_wi',
		'1'
	) );
	foreach ( $meta_ids as $pid ) {
		$ids[] = (int) $pid;
	}

	return array_values( array_unique( array_filter( $ids ) ) );
}

/**
 * True when a page was created by the WI campaign wizard and should remain in 'gutenberg' mode.
 *
 * @param int   $page_id    WordPress page ID.
 * @param int[] $wizard_ids Pre-collected wizard-slot IDs (from wi_collect_all_wizard_created_page_ids()).
 * @return bool
 */
function wi_page_is_truly_wi_created( $page_id, array $wizard_ids = array() ) {
	$page_id = (int) $page_id;
	if ( '1' === (string) get_post_meta( $page_id, '_wi_created_by_wi', true ) ) {
		return true;
	}
	if ( in_array( $page_id, $wizard_ids, true ) ) {
		return true;
	}
	if ( '' !== get_post_meta( $page_id, 'webinarignition_registration_page_number', true ) ) {
		return true;
	}
	return false;
}

/**
 * Rebuild the wi_unlinked_sc_pages index from scratch.
 * Scans all pages (post_type = page) for [wi_webinar_block id="X"] shortcodes and records
 * those where the page is not yet linked to the corresponding campaign.
 *
 * Skips:
 *  - Truly WI-wizard-created pages (they use the numbered-page system, not custom_registration_page[]).
 *  - Pages already linked on the campaign (registration, TY, custom live room, countdown, replay, wizard slots, …).
 *
 * @return void
 */
function wi_rescan_all_pages_for_unlinked_shortcodes() {
	global $wpdb;

	// Collect wizard-created IDs so they are excluded from the unlinked index.
	$wizard_ids = function_exists( 'wi_collect_all_wizard_created_page_ids' )
		? wi_collect_all_wizard_created_page_ids()
		: array();

	// Build campaign lookup: id → title + linked page IDs (registration + TY) — one query, no N× get_option.
	$campaign_titles = array();
	$linked_map      = array(); // $linked_map[$cid][$pid] = true
	wi_sc_bust_campaign_objects_map();
	$campaign_by_id = wi_sc_build_campaign_objects_map();
	foreach ( $campaign_by_id as $cid => $data ) {
		$cid = (int) $cid;
		if ( $cid <= 0 || ! is_object( $data ) ) {
			continue;
		}
		$campaign_titles[ $cid ] = ! empty( $data->webinarURLName2 ) ? (string) $data->webinarURLName2
		: ( ! empty( $data->name ) ? (string) $data->name : '' );
		if ( function_exists( 'wi_campaign_data_collect_linked_page_ids' ) ) {
			foreach ( wi_campaign_data_collect_linked_page_ids( $data ) as $lpid ) {
				$linked_map[ $cid ][ (int) $lpid ] = true;
			}
		}
	}

	// Scan all pages.
	$page_ids = get_posts( array(
		'post_type'              => 'page',
		'post_status'            => 'any',
		'posts_per_page'         => -1,
		'fields'                 => 'ids',
		'no_found_rows'          => true,
		'update_post_term_cache' => false,
	) );

	// One batch load for post + meta — avoids N× get_post_type / get_post_field in wi_scan_page_for_wi_sc_ids (#A129).
	if ( ! empty( $page_ids ) ) {
		_prime_post_caches( array_map( 'intval', $page_ids ), false, true );
	}

	$entries = array();
	foreach ( $page_ids as $pid ) {
		// Skip WI wizard-created pages — they are managed via the numbered-page system.
		if ( function_exists( 'wi_page_is_truly_wi_created' ) && wi_page_is_truly_wi_created( $pid, $wizard_ids ) ) {
			continue;
		}
		$sc_cids = wi_scan_page_for_wi_sc_ids( $pid );
		if ( empty( $sc_cids ) ) {
			continue;
		}
		$unlinked = array();
		foreach ( $sc_cids as $cid ) {
			// "Linked" means the page ID is stored on the campaign (any funnel slot). Routing-only
			// post meta (webinarignitionx_webinar_id) is NOT sufficient.
			if ( isset( $linked_map[ $cid ][ $pid ] ) ) {
				continue;
			}
			if ( function_exists( 'wi_post_is_linked_wi_campaign_page' ) && wi_post_is_linked_wi_campaign_page( $pid, array( $cid ) ) ) {
				continue;
			}
			// Expected secondary GB TY (the non-active valid TY for the same campaign) is not "unlinked".
			if ( function_exists( 'wi_page_is_expected_secondary_thankyou_for_campaign' ) && wi_page_is_expected_secondary_thankyou_for_campaign( $pid, $cid ) ) {
				continue;
			}
			if ( ! wi_sc_unlinked_link_supported_for_campaign( $pid, $cid ) ) {
				continue;
			}
			if ( ! isset( $campaign_titles[ $cid ] ) ) {
				continue; // campaign does not exist
			}
			$unlinked[] = array(
				'id'    => $cid,
				'title' => $campaign_titles[ $cid ],
			);
		}
		if ( ! empty( $unlinked ) ) {
			$entries[] = array(
				'page_id'    => $pid,
				'page_title' => get_the_title( $pid ),
				'campaigns'  => $unlinked,
			);
		}
	}

	update_option( 'wi_unlinked_sc_pages', array(
		'timestamp' => time(),
		'entries'   => $entries,
	), false );
	wi_unlinked_sc_mark_live_fresh();
}

/**
 * Incrementally update the wi_unlinked_sc_pages index for a single saved page.
 * Called via save_post_page — no full rescan needed.
 *
 * @param int $post_id
 * @return void
 */
function wi_update_unlinked_sc_pages_for_post( $post_id ) {
	$post_id = (int) $post_id;
	if ( 'page' !== get_post_type( $post_id ) ) {
		return;
	}
	if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
		return;
	}
	// WI wizard-created pages are managed via the numbered-page system — never show in notice.
	if ( function_exists( 'wi_page_is_truly_wi_created' ) && wi_page_is_truly_wi_created( $post_id ) ) {
		return;
	}

	$stored  = get_option( 'wi_unlinked_sc_pages', array( 'entries' => array() ) );
	$entries = isset( $stored['entries'] ) && is_array( $stored['entries'] ) ? $stored['entries'] : array();

	// Remove stale entry for this page.
	$entries = array_values( array_filter( $entries, static function ( $e ) use ( $post_id ) {
		return isset( $e['page_id'] ) && (int) $e['page_id'] !== $post_id;
	} ) );

	// Trashed pages must not be tracked in the unlinked SC index — purge entry and stop here.
	if ( 'trash' === get_post_status( $post_id ) ) {
		$stored['entries']   = $entries;
		$stored['timestamp'] = time();
		update_option( 'wi_unlinked_sc_pages', $stored, false );
		if ( function_exists( 'wi_unlinked_sc_invalidate_live_fresh' ) ) {
			wi_unlinked_sc_invalidate_live_fresh();
		}
		return;
	}

	// Re-scan this page and add fresh entry if needed.
	$sc_cids = wi_scan_page_for_wi_sc_ids( $post_id );
	if ( ! empty( $sc_cids ) ) {
		$unlinked    = array();
		$campaign_map = wi_sc_get_campaign_objects_map();
		foreach ( $sc_cids as $cid ) {
			$data = isset( $campaign_map[ $cid ] ) ? $campaign_map[ $cid ] : null;
			if ( ! is_object( $data ) ) {
				continue; // campaign does not exist
			}
			// Linked = funnel slot on campaign, TY alias, GB Modern Room editor shell, or HSR room page.
			if ( function_exists( 'wi_post_is_linked_wi_campaign_page' ) && wi_post_is_linked_wi_campaign_page( $post_id, array( $cid ) ) ) {
				continue;
			}
			// Expected secondary GB TY (the non-active valid TY for the same campaign) is not "unlinked".
			if ( function_exists( 'wi_page_is_expected_secondary_thankyou_for_campaign' ) && wi_page_is_expected_secondary_thankyou_for_campaign( $post_id, $cid ) ) {
				continue;
			}
			if ( ! wi_sc_unlinked_link_supported_for_campaign( $post_id, $cid ) ) {
				continue;
			}
			$title    = ! empty( $data->webinarURLName2 ) ? (string) $data->webinarURLName2
				: ( ! empty( $data->name ) ? (string) $data->name : '' );
			$unlinked[] = array( 'id' => $cid, 'title' => $title );
		}
		if ( ! empty( $unlinked ) ) {
			$entries[] = array(
				'page_id'    => $post_id,
				'page_title' => get_the_title( $post_id ),
				'campaigns'  => $unlinked,
			);
		}
	}

	$stored['entries']   = $entries;
	$stored['timestamp'] = time();
	update_option( 'wi_unlinked_sc_pages', $stored, false );
	wi_unlinked_sc_invalidate_live_fresh();
}
wi_register_save_surface( array( 'surfaces' => array( 'shortcode', 'reg', 'ty' ), 'priority' => 30, 'callback' => 'wi_update_unlinked_sc_pages_for_post' ) );

/**
 * Remove a page from the unlinked SC index when it is permanently deleted.
 *
 * @param int $post_id
 * @return void
 */
function wi_sc_remove_deleted_page_from_unlinked_index( $post_id ) {
	if ( 'page' !== get_post_type( $post_id ) ) {
		return;
	}
	$stored  = get_option( 'wi_unlinked_sc_pages', array() );
	$entries = isset( $stored['entries'] ) && is_array( $stored['entries'] ) ? $stored['entries'] : array();
	$filtered = array_values( array_filter( $entries, function ( $e ) use ( $post_id ) {
		return (int) $e['page_id'] !== $post_id;
	} ) );
	if ( count( $filtered ) !== count( $entries ) ) {
		$stored['entries'] = $filtered;
		update_option( 'wi_unlinked_sc_pages', $stored, false );
		wi_unlinked_sc_invalidate_live_fresh();
	}
}
add_action( 'before_delete_post', 'wi_sc_remove_deleted_page_from_unlinked_index' );

add_action( 'updated_option', 'wi_unlinked_sc_on_updated_option', 10, 3 );
/**
 * @param string $option    Option name.
 * @param mixed  $old_value Old value.
 * @param mixed  $value     New value.
 * @return void
 */
function wi_unlinked_sc_on_updated_option( $option, $old_value, $value ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
	wi_unlinked_sc_maybe_invalidate_on_campaign_option_change( $option );
}

add_action( 'deleted_option', 'wi_unlinked_sc_on_deleted_option', 10, 1 );
/**
 * @param string $option Option name.
 * @return void
 */
function wi_unlinked_sc_on_deleted_option( $option ) {
	wi_unlinked_sc_maybe_invalidate_on_campaign_option_change( $option );
}

/**
 * After saving a webinar: show that linked funnel pages were re-scanned for the asset gate.
 *
 * @return void
 */
function wi_webinar_saved_asset_scan_admin_notice() {
	if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$data = get_transient( 'wi_webinar_saved_asset_scan_notice' );
	if ( ! is_array( $data ) || empty( $data['pages'] ) ) {
		return;
	}
	if ( empty( $_GET['page'] ) || 'webinarignition-dashboard' !== $_GET['page'] ) {
		return;
	}
	delete_transient( 'wi_webinar_saved_asset_scan_notice' );
	$pages = (int) $data['pages'];
	$list_url     = admin_url( 'admin.php?page=webinarignition-dashboard' );
	printf(
		'<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
		wp_kses_post(
			sprintf(
				/* translators: 1: number of linked pages scanned, 2: opening anchor, 3: closing anchor (Webinars list). */
				__( 'WebinarIgnition detected shortcode or linking problems for %1$d linked page(s) on this campaign. Open the %2$sWebinars list%3$s to review details and fix actions.', 'webinar-ignition' ),
				$pages,
				'<a href="' . esc_url( $list_url ) . '">',
				'</a>'
			)
		)
	);
}
add_action( 'admin_notices', 'wi_webinar_saved_asset_scan_admin_notice', 20 );

/**
 * One-time notice: legacy display_tz webinars now use automatic participant timezone.
 *
 * @return void
 */
function wi_display_tz_deprecated_admin_notice() {
	if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( get_user_meta( get_current_user_id(), 'wi_dismiss_display_tz_notice', true ) ) {
		return;
	}
	if ( empty( $_GET['page'] ) || false === strpos( (string) $_GET['page'], 'webinarignition' ) ) {
		return;
	}
	global $wpdb;
	$table = $wpdb->prefix . 'webinarignition';
	// Guard: skip the deprecation notice entirely when the legacy column has already been dropped by migrations.
	$column_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM `' . esc_sql( $table ) . '` LIKE %s', 'display_tz' ) );
	if ( ! $column_exists ) {
		return;
	}
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- column-name pre-validated, value is a constant literal.
	$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE display_tz = 'yes'" );
	if ( $count < 1 ) {
		return;
	}
	$dismiss_url = wp_nonce_url(
		admin_url( 'admin-post.php?action=wi_dismiss_display_tz_notice' ),
		'wi_dismiss_display_tz_notice'
	);
	printf(
		'<div class="notice notice-info is-dismissible"><p>%s</p><p><a href="%s">%s</a></p></div>',
		esc_html(
			sprintf(
				/* translators: %d: webinar count */
				__( '%d webinar(s) had "Display Time Zone" enabled. Times now show in each participant\'s local timezone automatically (no timezone label on thank-you pages or emails).', 'webinar-ignition' ),
				$count
			)
		),
		esc_url( $dismiss_url ),
		esc_html__( 'Dismiss this notice', 'webinar-ignition' )
	);
}
add_action( 'admin_notices', 'wi_display_tz_deprecated_admin_notice', 22 );

/**
 * Dismiss display_tz migration notice.
 *
 * @return void
 */
function wi_dismiss_display_tz_notice_handler() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Unauthorized', 'webinar-ignition' ) );
	}
	check_admin_referer( 'wi_dismiss_display_tz_notice' );
	update_user_meta( get_current_user_id(), 'wi_dismiss_display_tz_notice', 1 );
	wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
	exit;
}
add_action( 'admin_post_wi_dismiss_display_tz_notice', 'wi_dismiss_display_tz_notice_handler' );

// =============================================================================
// ADMIN NOTICE: UNLINKED SC PAGES
// =============================================================================

/**
 * Sync unlinked shortcode index (merge/filter/persist) and return live entries.
 * Cached per request so tab counts and notice markup do not run the logic twice.
 *
 * #A133 — Trust `wi_unlinked_sc_live_fresh` between saves to avoid re-running live link validation (and
 * never trigger a full-site rescan on a normal admin read); invalidate on campaign/page updates.
 *
 * @param bool $force_refresh Set true to bypass request cache (e.g. after programmatic index change).
 * @return array{ live_entries: array<int, array> }
 */
function wi_sc_sync_and_get_unlinked_live_entries( $force_refresh = false ) {
	static $cached = null;
	if ( $force_refresh ) {
		$cached = null;
	}
	if ( null !== $cached && ! $force_refresh ) {
		return $cached;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		$cached = array( 'live_entries' => array() );
		return $cached;
	}
	$stored = get_option( 'wi_unlinked_sc_pages', array() );
	// Never run a full-site shortcode scan on a normal admin read — it can trigger thousands of queries.
	// Migration / "Attach all" / explicit tools call wi_rescan_all_pages_for_unlinked_shortcodes() instead.
	if ( empty( $stored['timestamp'] ) && (int) get_option( 'webinarignition_db_version' ) >= 14 ) {
		$stored = array(
			'timestamp' => time(),
			'entries'   => isset( $stored['entries'] ) && is_array( $stored['entries'] ) ? $stored['entries'] : array(),
		);
		update_option( 'wi_unlinked_sc_pages', $stored, false );
		wi_unlinked_sc_invalidate_live_fresh();
	}
	$raw_entries = ! empty( $stored['entries'] ) ? (array) $stored['entries'] : array();
	if ( empty( $raw_entries ) ) {
		wi_unlinked_sc_mark_live_fresh();
		$cached = array( 'live_entries' => array() );
		return $cached;
	}

	$merged = wi_sc_merge_unlinked_entries_by_page_id( $raw_entries );
	$merged_after_dedupe = $merged;

	// Fast path: trust last persisted index until a campaign/page save marks validation stale.
	if ( ! $force_refresh && wi_unlinked_sc_is_live_fresh() ) {
		// Drop permanently deleted page rows so the dashboard list does not reference missing IDs.
		$merged = array_values(
			array_filter(
				$merged,
				static function ( $e ) {
					$p = isset( $e['page_id'] ) ? (int) $e['page_id'] : 0;
					if ( $p <= 0 ) {
						return false;
					}
					$st = get_post_status( $p );
					return false !== $st && 'trash' !== $st;
				}
			)
		);
		if ( count( $merged ) !== count( $raw_entries ) || count( $merged ) !== count( $merged_after_dedupe ) ) {
			update_option(
				'wi_unlinked_sc_pages',
				array(
					'timestamp' => time(),
					'entries'   => $merged,
				),
				false
			);
		}
		$cached = array( 'live_entries' => $merged );
		return $cached;
	}

	$filtered     = wi_sc_filter_still_unlinked_live_entries( $merged );
	$live_entries = $filtered['live'];
	$stale_pids   = $filtered['stale_pids'];
	$merged_rows  = 0;
	foreach ( $merged as $me ) {
		$merged_rows += isset( $me['campaigns'] ) ? count( (array) $me['campaigns'] ) : 0;
	}
	$live_rows = 0;
	foreach ( $live_entries as $le ) {
		$live_rows += isset( $le['campaigns'] ) ? count( (array) $le['campaigns'] ) : 0;
	}
	$needs_persist = ! empty( $stale_pids )
		|| count( $raw_entries ) !== count( $merged )
		|| count( $merged ) !== count( $live_entries )
		|| $merged_rows !== $live_rows;

	if ( empty( $live_entries ) ) {
		if ( ! empty( $raw_entries ) ) {
			update_option(
				'wi_unlinked_sc_pages',
				array(
					'timestamp' => time(),
					'entries'   => array(),
				),
				false
			);
		}
		wi_unlinked_sc_mark_live_fresh();
		$cached = array( 'live_entries' => array() );
		return $cached;
	}

	if ( $needs_persist ) {
		update_option(
			'wi_unlinked_sc_pages',
			array(
				'timestamp' => time(),
				'entries'   => $live_entries,
			),
			false
		);
	}

	wi_unlinked_sc_mark_live_fresh();
	$cached = array( 'live_entries' => $live_entries );
	return $cached;
}

/**
 * Drop unlinked index rows / campaign refs for given campaign IDs (e.g. health-broken webinars where link UX is useless).
 *
 * @param array<int, array> $live_entries wi_sc_sync live_entries shape.
 * @param int[]             $exclude_campaign_ids Campaign IDs to strip.
 * @return array<int, array>
 */
function wi_sc_filter_unlinked_entries_exclude_campaign_ids( array $live_entries, array $exclude_campaign_ids ) {
	$exclude = array_fill_keys( array_map( 'intval', $exclude_campaign_ids ), true );
	if ( empty( $exclude ) ) {
		return $live_entries;
	}
	$out = array();
	foreach ( $live_entries as $entry ) {
		if ( empty( $entry['campaigns'] ) || ! is_array( $entry['campaigns'] ) ) {
			continue;
		}
		$still = array();
		foreach ( $entry['campaigns'] as $camp ) {
			if ( empty( $camp['id'] ) ) {
				continue;
			}
			$cid = (int) $camp['id'];
			if ( isset( $exclude[ $cid ] ) ) {
				continue;
			}
			$still[] = $camp;
		}
		if ( empty( $still ) ) {
			continue;
		}
		$entry['campaigns'] = $still;
		$out[]              = $entry;
	}
	return $out;
}

/**
 * Number of unlinked shortcode rows (campaign references) for webinar list tabs.
 *
 * @param int[] $exclude_campaign_ids Optional — omit rows for these campaigns (broken list).
 * @return int
 */
function wi_sc_count_unlinked_rows( array $exclude_campaign_ids = array() ) {
	$live_entries = wi_sc_sync_and_get_unlinked_live_entries()['live_entries'];
	if ( ! empty( $exclude_campaign_ids ) ) {
		$live_entries = wi_sc_filter_unlinked_entries_exclude_campaign_ids( $live_entries, $exclude_campaign_ids );
	}
	$n = 0;
	foreach ( $live_entries as $le ) {
		$n += isset( $le['campaigns'] ) ? count( (array) $le['campaigns'] ) : 0;
	}
	return $n;
}

/**
 * True when this campaign appears in the unlinked SC index (WI shortcode on a page not linked on the campaign).
 *
 * @param int $campaign_id Webinar campaign ID.
 * @return bool
 */
function wi_campaign_has_unlinked_sc_in_index( $campaign_id ) {
	$campaign_id = (int) $campaign_id;
	if ( $campaign_id <= 0 || ! current_user_can( 'manage_options' ) ) {
		return false;
	}
	if ( ! function_exists( 'wi_sc_sync_and_get_unlinked_live_entries' ) ) {
		return false;
	}
	$live_entries = wi_sc_sync_and_get_unlinked_live_entries()['live_entries'];
	foreach ( $live_entries as $entry ) {
		if ( empty( $entry['campaigns'] ) || ! is_array( $entry['campaigns'] ) ) {
			continue;
		}
		foreach ( $entry['campaigns'] as $camp ) {
			if ( ! empty( $camp['id'] ) && (int) $camp['id'] === $campaign_id ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * True when a campaign should surface the post-save asset / shortcode health notice.
 *
 * Combines: unlinked WI shortcode index rows for this campaign, and registration-linked pages
 * that still fail {@see wi_registration_fallback_page_has_working_shortcode()}.
 *
 * @param object $webinar_data Campaign option object.
 * @return bool
 */
function wi_campaign_asset_gate_has_issues( $webinar_data ) {
	if ( ! is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
		return false;
	}
	$cid = (int) $webinar_data->id;
	if ( $cid <= 0 ) {
		return false;
	}
	if ( function_exists( 'wi_campaign_has_unlinked_sc_in_index' ) && wi_campaign_has_unlinked_sc_in_index( $cid ) ) {
		return true;
	}
	if ( function_exists( 'wi_campaign_registration_linked_page_ids' ) && function_exists( 'wi_registration_fallback_page_has_working_shortcode' ) ) {
		foreach ( wi_campaign_registration_linked_page_ids( $webinar_data ) as $pid ) {
			$pid = (int) $pid;
			if ( $pid <= 0 ) {
				continue;
			}
			if ( ! wi_registration_fallback_page_has_working_shortcode( $pid, $cid ) ) {
				return true;
			}
		}
	}
	if ( ! empty( $webinar_data->custom_thankyou_page ) && function_exists( 'wi_custom_thankyou_page_has_working_ty_countdown_shortcode' ) ) {
		$_wi_ty_pid = (int) $webinar_data->custom_thankyou_page;
		if ( $_wi_ty_pid > 0
			&& function_exists( 'wi_custom_thankyou_page_needs_countdown_validation' )
			&& wi_custom_thankyou_page_needs_countdown_validation( $_wi_ty_pid, $cid, $webinar_data )
			&& ! wi_custom_thankyou_page_has_working_ty_countdown_shortcode( $_wi_ty_pid, $cid, $webinar_data ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Severity rank for dashboard intel rows (higher = worse).
 *
 * @param string $severity critical|high|medium.
 * @return int
 */
function wi_dashboard_intel_severity_rank( $severity ) {
	$map = array(
		'critical' => 3,
		'high'     => 2,
		'medium'   => 1,
	);
	$severity = is_string( $severity ) ? strtolower( $severity ) : '';
	return isset( $map[ $severity ] ) ? (int) $map[ $severity ] : 0;
}

/**
 * True when a campaign has a working default registration page.
 *
 * @param int         $campaign_id   Campaign ID.
 * @param object|null $campaign_data Optional campaign object.
 * @return bool
 */
function wi_dashboard_intel_campaign_has_valid_default_reg( $campaign_id, $campaign_data = null ) {
	$campaign_id = (int) $campaign_id;
	if ( $campaign_id <= 0 ) {
		return false;
	}
	$data = $campaign_data;
	if ( ! is_object( $data ) ) {
		$map = function_exists( 'wi_sc_get_campaign_objects_map' ) ? wi_sc_get_campaign_objects_map() : array();
		$data = isset( $map[ $campaign_id ] ) ? $map[ $campaign_id ] : null;
	}
	if ( ! is_object( $data ) || empty( $data->default_registration_page ) ) {
		return false;
	}
	$pid = (int) $data->default_registration_page;
	if ( $pid <= 0 ) {
		return false;
	}
	if ( function_exists( 'wi_registration_fallback_page_has_working_shortcode' ) ) {
		return (bool) wi_registration_fallback_page_has_working_shortcode( $pid, $campaign_id, $data );
	}
	return true;
}

/**
 * Collect dashboard funnel-intelligence rows (Reg/TY blockers only).
 *
 * @param array $args {
 *     @type int[]       $exclude_campaign_ids Omit these campaign IDs.
 *     @type bool        $include_drafts       Include draft/private pages (default true).
 *     @type bool        $only_drafts          Only draft/private pages.
 *     @type string      $only_problem         Single problem filter.
 *     @type string[]    $only_problems        Multiple problem filters.
 * }
 * @return array[] Rows keyed for rendering.
 *
 * The result is held for 5 minutes (measured 2026-11-10: one cold run costs 2.39 s and 1.090
 * queries for 3 rows), adjustable through the filter `wi_intel_rows_cache_ttl`, and dropped
 * through wi_intel_rows_cache_flush() when a page or a campaign changes.
 */
function wi_dashboard_intel_collect_rows( $args = array() ) {
	$args = is_array( $args ) ? $args : array();
	// Kept as handed in, so the persistent key below is built from the same arguments as the
	// request key and two callers with the same intent hit the same entry.
	$wi_intel_args_in = $args;
	$exclude = array();
	if ( ! empty( $args['exclude_campaign_ids'] ) && is_array( $args['exclude_campaign_ids'] ) ) {
		$exclude = array_fill_keys( array_map( 'intval', $args['exclude_campaign_ids'] ), true );
	}
	$include_drafts = ! isset( $args['include_drafts'] ) || ! empty( $args['include_drafts'] );
	$only_drafts    = ! empty( $args['only_drafts'] );
	$only_problems  = array();
	if ( ! empty( $args['only_problem'] ) && is_string( $args['only_problem'] ) ) {
		$only_problems[] = $args['only_problem'];
	}
	if ( ! empty( $args['only_problems'] ) && is_array( $args['only_problems'] ) ) {
		foreach ( $args['only_problems'] as $p ) {
			if ( is_string( $p ) && '' !== $p ) {
				$only_problems[] = $p;
			}
		}
	}
	$only_problems = array_values( array_unique( $only_problems ) );

	// Request cache (2026-11-09): the list asked for two counters and the card asked for the
	// rows, each collecting every campaign page again. Keyed by the full argument set.
	$wi_intel_key = function_exists( 'wi_funnel_cache_key' )
		? 'intel|' . md5( wp_json_encode( $args ) )
		: '';
	if ( $wi_intel_key ) {
		$wi_intel_hit = wi_funnel_cache_get( $wi_intel_key );
		if ( null !== $wi_intel_hit ) {
			return $wi_intel_hit;
		}
	}

	// Persistent cache (2026-11-10): the collection costs 2.39 s and 1.090 queries for 3 rows,
	// and the dashboard runs it on every page build. Held for 5 minutes, dropped by
	// wi_intel_rows_cache_flush() when a page or a campaign is saved.
	$wi_intel_rows_key = 'wi_intel_rows_' . md5( wp_json_encode( $wi_intel_args_in ) );
	$wi_intel_rows_ttl = (int) apply_filters( 'wi_intel_rows_cache_ttl', 300 );
	if ( $wi_intel_rows_ttl > 0 ) {
		$wi_intel_rows_hit = get_transient( $wi_intel_rows_key );
		if ( is_array( $wi_intel_rows_hit ) ) {
			if ( $wi_intel_key ) {
				wi_funnel_cache_get( $wi_intel_key, $wi_intel_rows_hit );
			}
			return $wi_intel_rows_hit;
		}
	}

	$by_page = array();

	// Marke lesen, bevor gesammelt wird: wi_intel_rows_cache_flush() setzt sie, bevor es die
	// Transienten loescht. Ein Lauf, der davor begonnen hat (gemessen 2,39 s fuer 3 Zeilen),
	// schriebe sonst den alten Stand nach dem Loeschen zurueck, und er gaelte wieder 5 Minuten.
	$wi_intel_flush_at = (string) get_option( 'wi_intel_rows_flush_at', '' );

	$merge_row = static function ( $page_id, $row_in ) use ( &$by_page ) {
		$page_id = (int) $page_id;
		if ( $page_id <= 0 || ! is_array( $row_in ) ) {
			return;
		}
		if ( ! isset( $by_page[ $page_id ] ) ) {
			$by_page[ $page_id ] = $row_in;
			$by_page[ $page_id ]['page_id'] = $page_id;
			if ( empty( $by_page[ $page_id ]['campaigns'] ) || ! is_array( $by_page[ $page_id ]['campaigns'] ) ) {
				$by_page[ $page_id ]['campaigns'] = array();
			}
			return;
		}
		$cur = &$by_page[ $page_id ];
		if ( wi_dashboard_intel_severity_rank( $row_in['severity'] ) > wi_dashboard_intel_severity_rank( $cur['severity'] ) ) {
			$cur['severity'] = $row_in['severity'];
			$cur['problem']  = $row_in['problem'];
			$cur['surface']  = $row_in['surface'];
			if ( isset( $row_in['is_default_reg'] ) ) {
				$cur['is_default_reg'] = (bool) $row_in['is_default_reg'];
			}
		}
		if ( ! empty( $row_in['is_draft'] ) ) {
			$cur['is_draft'] = true;
		}
		if ( ! empty( $row_in['campaigns'] ) && is_array( $row_in['campaigns'] ) ) {
			$seen = array();
			foreach ( $cur['campaigns'] as $c ) {
				if ( ! empty( $c['id'] ) ) {
					$seen[ (int) $c['id'] ] = true;
				}
			}
			foreach ( $row_in['campaigns'] as $c ) {
				$cid = isset( $c['id'] ) ? (int) $c['id'] : 0;
				if ( $cid <= 0 || isset( $seen[ $cid ] ) ) {
					continue;
				}
				$cur['campaigns'][] = $c;
				$seen[ $cid ]       = true;
			}
		}
	};

	// R4/R5 — unlinked shortcode pages.
	if ( function_exists( 'wi_sc_sync_and_get_unlinked_live_entries' ) ) {
		$live_entries = wi_sc_sync_and_get_unlinked_live_entries()['live_entries'];
		if ( ! empty( $exclude ) && function_exists( 'wi_sc_filter_unlinked_entries_exclude_campaign_ids' ) ) {
			$live_entries = wi_sc_filter_unlinked_entries_exclude_campaign_ids( $live_entries, array_map( 'intval', array_keys( $exclude ) ) );
		}
		foreach ( (array) $live_entries as $entry ) {
			$pid = isset( $entry['page_id'] ) ? (int) $entry['page_id'] : 0;
			if ( $pid <= 0 || empty( $entry['campaigns'] ) || ! is_array( $entry['campaigns'] ) ) {
				continue;
			}
			$is_public = function_exists( 'wi_sc_unlinked_page_is_publicly_viewable_status' )
				? wi_sc_unlinked_page_is_publicly_viewable_status( $pid )
				: ( 'publish' === get_post_status( $pid ) );
			$is_draft = ! $is_public;
			$camps    = array();
			$severity = 'medium';
			$surface  = 'reg';
			foreach ( $entry['campaigns'] as $camp ) {
				$cid = isset( $camp['id'] ) ? (int) $camp['id'] : 0;
				if ( $cid <= 0 || isset( $exclude[ $cid ] ) ) {
					continue;
				}
				if ( function_exists( 'wi_sc_unlinked_link_supported_for_campaign' )
					&& ! wi_sc_unlinked_link_supported_for_campaign( $pid, $cid ) ) {
					continue;
				}
				$title = ! empty( $camp['title'] ) ? (string) $camp['title'] : '';
				$camps[] = array( 'id' => $cid, 'title' => $title );
				if ( ! wi_dashboard_intel_campaign_has_valid_default_reg( $cid ) ) {
					$severity = 'high';
				}
				if ( function_exists( 'wi_sc_bulk_detect_link_page_type' )
					&& 'thankyou' === wi_sc_bulk_detect_link_page_type( $pid, $cid ) ) {
					$surface = 'ty';
				}
			}
			if ( empty( $camps ) ) {
				continue;
			}
			$merge_row(
				$pid,
				array(
					'page_id'        => $pid,
					'page_title'     => ! empty( $entry['page_title'] ) ? (string) $entry['page_title'] : get_the_title( $pid ),
					'campaigns'      => $camps,
					'surface'        => $surface,
					'problem'        => 'not_linked',
					'severity'       => $severity,
					'is_draft'       => $is_draft,
					'is_default_reg' => false,
				)
			);
		}
	}

	// R1/R2/R3 — fallback no-SC + TY no-countdown.
	if ( function_exists( 'wi_get_fallback_pages_without_sc' ) ) {
		$list = wi_get_fallback_pages_without_sc();
		foreach ( (array) $list as $row ) {
			$pid = isset( $row['page_id'] ) ? (int) $row['page_id'] : 0;
			$cid = isset( $row['campaign_id'] ) ? (int) $row['campaign_id'] : 0;
			if ( $pid <= 0 || $cid <= 0 || isset( $exclude[ $cid ] ) ) {
				continue;
			}
			$problem = isset( $row['problem'] ) ? (string) $row['problem'] : 'no_shortcode';
			$surface = isset( $row['surface'] ) ? (string) $row['surface'] : ( 'no_countdown' === $problem ? 'ty' : 'reg' );
			$is_default = ! empty( $row['is_default'] );
			if ( 'no_shortcode' === $problem ) {
				$severity = $is_default ? 'critical' : 'high';
			} else {
				$severity = 'high';
			}
			$is_public = function_exists( 'wi_sc_unlinked_page_is_publicly_viewable_status' )
				? wi_sc_unlinked_page_is_publicly_viewable_status( $pid )
				: ( 'publish' === get_post_status( $pid ) );
			$merge_row(
				$pid,
				array(
					'page_id'        => $pid,
					'page_title'     => get_the_title( $pid ),
					'campaigns'      => array(
						array(
							'id'    => $cid,
							'title' => isset( $row['campaign_title'] ) ? (string) $row['campaign_title'] : '',
						),
					),
					'surface'        => $surface,
					'problem'        => $problem,
					'severity'       => $severity,
					'is_draft'       => ! $is_public,
					'is_default_reg' => $is_default,
				)
			);
		}
	}

	// Prime the post and meta cache once for the whole batch: the title fallback below and the
	// visibility checks would otherwise cost two queries per row (measured 2026-11-09: 254 rows,
	// 508 queries on one page load).
	if ( ! empty( $by_page ) && function_exists( '_prime_post_caches' ) ) {
		_prime_post_caches( array_map( 'intval', array_keys( $by_page ) ), false, true );
	}

	$rows = array_values( $by_page );
	$out  = array();
	foreach ( $rows as $row ) {
		$is_draft = ! empty( $row['is_draft'] );
		if ( $only_drafts && ! $is_draft ) {
			continue;
		}
		if ( ! $include_drafts && $is_draft ) {
			continue;
		}
		// Draft ist ein Zustand, kein Problem (Tobias 2026-11-10): eine unveröffentlichte Seite kann
		// keinen Besucher stören. Es gibt auch keinen Entwurf, der als 404 bei Teilnehmern landet:
		// wi_get_default_registration_page_id_for_campaign() und $wi_reg_reachable() werfen
		// Entwürfe in jedem Zweig aus.
		if ( ! empty( $only_problems ) && $is_draft ) {
			continue;
		}
		if ( ! empty( $only_problems ) && ( empty( $row['problem'] ) || ! in_array( $row['problem'], $only_problems, true ) ) ) {
			continue;
		}
		if ( empty( $row['page_title'] ) ) {
			$row['page_title'] = get_the_title( (int) $row['page_id'] );
		}
		$out[] = $row;
	}

	usort(
		$out,
		static function ( $a, $b ) {
			$ra = wi_dashboard_intel_severity_rank( isset( $a['severity'] ) ? $a['severity'] : '' );
			$rb = wi_dashboard_intel_severity_rank( isset( $b['severity'] ) ? $b['severity'] : '' );
			if ( $ra !== $rb ) {
				return $rb - $ra;
			}
			$sa = ( isset( $a['surface'] ) && 'reg' === $a['surface'] ) ? 0 : 1;
			$sb = ( isset( $b['surface'] ) && 'reg' === $b['surface'] ) ? 0 : 1;
			if ( $sa !== $sb ) {
				return $sa - $sb;
			}
			return (int) $a['page_id'] - (int) $b['page_id'];
		}
	);

	// Die Marke hat sich waehrend des Laufs geaendert: eine Seite oder eine Kampagne wurde
	// gespeichert und der Zwischenspeicher geleert. Dann wird nichts geschrieben, weder in den
	// Request-Zwischenspeicher noch als Transient. Der naechste Aufruf sammelt neu.
	if ( (string) get_option( 'wi_intel_rows_flush_at', '' ) !== $wi_intel_flush_at ) {
		return $out;
	}

	if ( $wi_intel_key ) {
		wi_funnel_cache_get( $wi_intel_key, $out );
	}

	// Only arrays are held, and an empty result is a valid result: it says every page is fine.
	if ( $wi_intel_rows_ttl > 0 && is_array( $out ) ) {
		// Transients keep no key list, so the last 20 names are kept here for the flush.
		$wi_intel_known = get_option( 'wi_intel_rows_cache_keys', array() );
		if ( ! is_array( $wi_intel_known ) ) {
			$wi_intel_known = array();
		}
		if ( ! in_array( $wi_intel_rows_key, $wi_intel_known, true ) ) {
			$wi_intel_known[] = $wi_intel_rows_key;
			$wi_intel_known   = array_slice( $wi_intel_known, -20 );
			update_option( 'wi_intel_rows_cache_keys', $wi_intel_known, false );
		}
		set_transient( $wi_intel_rows_key, $out, $wi_intel_rows_ttl );
	}
	return $out;
}

if ( ! function_exists( 'wi_intel_rows_cache_flush' ) ) {
	/**
	 * Drop every held intel row set.
	 *
	 * Transients have no key list of their own, so the names written by
	 * wi_dashboard_intel_collect_rows() are kept in the option `wi_intel_rows_cache_keys`.
	 * Called on a page save, on a page delete and on a campaign save, so the dashboard never
	 * shows rows for a page that was just fixed.
	 *
	 * @return void
	 */
	function wi_intel_rows_cache_flush() {
		// Marke vor dem Loeschen: ein Lauf, der schon sammelt, liest sie vorher und schreibt
		// seinen alten Stand danach nicht zurueck (siehe wi_dashboard_intel_collect_rows()).
		update_option( 'wi_intel_rows_flush_at', microtime( true ), false );
		$keys = get_option( 'wi_intel_rows_cache_keys', array() );
		if ( is_array( $keys ) ) {
			foreach ( $keys as $key ) {
				if ( is_string( $key ) && '' !== $key ) {
					delete_transient( $key );
				}
			}
		}
		delete_option( 'wi_intel_rows_cache_keys' );
	}
}

if ( ! function_exists( 'wi_intel_rows_cache_flush_on_save' ) ) {
	/**
	 * Flush after any post save or delete, except an autosave, a revision or a cron run.
	 *
	 * @param int $post_id Post id.
	 * @return void
	 */
	function wi_intel_rows_cache_flush_on_save( $post_id ) {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			return;
		}
		wi_intel_rows_cache_flush();
	}
}
add_action( 'save_post', 'wi_intel_rows_cache_flush_on_save' );
add_action( 'deleted_post', 'wi_intel_rows_cache_flush_on_save' );
// Campaign saves run through wi_campaign_touch_admin_saved_at() in inc/callback2.php, which sits
// behind the `webinar_saved` action. Hooking the action here keeps this file the only one that
// knows the intel cache exists.
add_action( 'webinar_saved', 'wi_intel_rows_cache_flush', 99 );

/**
 * Count dashboard intel rows (for list tabs).
 *
 * @param array $args Same as wi_dashboard_intel_collect_rows().
 * @return int
 */
function wi_dashboard_intel_count_rows( $args = array() ) {
	$rows = wi_dashboard_intel_collect_rows( $args );
	if ( ! is_array( $rows ) ) {
		return 0;
	}
	// Drafts zählen nicht als Problem (Tobias 2026-11-10): eine unveröffentlichte Seite kann
	// keinen Besucher stören. Die Zeile bleibt in der Liste sichtbar, sie zählt nur nicht mit.
	$count = 0;
	foreach ( $rows as $row ) {
		if ( ! empty( $row['is_draft'] ) ) {
			continue;
		}
		++$count;
	}
	return $count;
}

/**
 * Unified dashboard card: participant-flow blockers only (P91).
 *
 * @param array $args Passed to wi_dashboard_intel_collect_rows(); plus exclude_campaign_ids.
 * @return void
 */
function wi_dashboard_intel_card( $args = array() ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$args = is_array( $args ) ? $args : array();
	$rows = wi_dashboard_intel_collect_rows( $args );
	if ( empty( $rows ) ) {
		return;
	}

	$pids = array();
	foreach ( $rows as $row ) {
		if ( ! empty( $row['page_id'] ) ) {
			$pids[ (int) $row['page_id'] ] = true;
		}
	}
	if ( ! empty( $pids ) ) {
		_prime_post_caches( array_map( 'intval', array_keys( $pids ) ), false, true );
	}

	$has_not_linked_single = false;
	$has_no_sc_reg         = false;
	foreach ( $rows as $row ) {
		$problem = isset( $row['problem'] ) ? $row['problem'] : '';
		$camps   = isset( $row['campaigns'] ) ? (array) $row['campaigns'] : array();
		if ( 'not_linked' === $problem && 1 === count( $camps ) && empty( $row['is_draft'] ) ) {
			$has_not_linked_single = true;
		}
		if ( 'no_shortcode' === $problem && ( empty( $row['surface'] ) || 'reg' === $row['surface'] ) ) {
			$has_no_sc_reg = true;
		}
	}

	static $wi_dashboard_intel_css_printed = false;
	if ( ! $wi_dashboard_intel_css_printed ) {
		$wi_dashboard_intel_css_printed = true;
		?>
		<style id="wi-sc-unlinked-notice-layout-css">
			.wi-sc-unlinked-notice.wi-sc-unlinked-notice--layout{
				max-width:960px;margin:0 0 20px;padding:16px 18px 18px;border-radius:10px;border-left-width:4px;
				box-shadow:0 2px 8px rgba(0,0,0,.06),0 0 0 1px rgba(0,0,0,.04) inset;
			}
			.wi-sc-unlinked-notice--layout .wi-sc-unlinked-notice__title{margin:0 0 6px;font-size:15px;line-height:1.35;color:#1d2327;}
			.wi-sc-unlinked-notice--layout .wi-sc-unlinked-intro{margin:0 0 14px;max-width:56rem;line-height:1.55;color:#50575e;}
			.wi-sc-unlinked-notice--layout .wi-sc-unlinked-board{
				background:#f0f0f1;border:1px solid #dcdcde;border-radius:8px;padding:10px 10px 12px;
			}
			.wi-sc-unlinked-notice--layout .wi-sc-unlinked-list{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:8px;}
			.wi-sc-unlinked-notice--layout .wi-sc-unlinked-list > .wi-sc-unlinked-row{margin:0;padding:0;}
			.wi-sc-unlinked-notice--layout .wi-sc-unlinked-row__surface{
				display:grid;grid-template-columns:minmax(160px,1.2fr) minmax(160px,1.2fr) auto;
				gap:12px 18px;align-items:center;background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:12px 14px;
			}
			.wi-sc-unlinked-notice--layout .wi-sc-unlinked-row:hover .wi-sc-unlinked-row__surface{
				border-color:#c3c4c7;box-shadow:0 1px 3px rgba(0,0,0,.06);
			}
			.wi-sc-unlinked-notice--layout .wi-sc-unlinked-page-title{font-weight:600;color:#1d2327;text-decoration:none;}
			.wi-sc-unlinked-notice--layout .wi-sc-unlinked-badge{
				display:inline-block;margin-left:6px;padding:1px 7px;border-radius:999px;font-size:11px;font-weight:600;
				background:#e7f0fa;color:#135e96;vertical-align:middle;
			}
			.wi-sc-unlinked-notice--layout .wi-sc-unlinked-badge--status{background:#f0f0f1;color:#50575e;}
			.wi-sc-unlinked-notice--layout .wi-sc-unlinked-badge--draft{background:#fcf0e3;color:#9a6700;}
			.wi-sc-unlinked-notice--layout .wi-sc-unlinked-badge--critical{background:#fcf0f1;color:#b32d2e;}
			.wi-sc-unlinked-notice--layout .wi-sc-unlinked-badge--high{background:#fcf0e3;color:#9a6700;}
			.wi-sc-unlinked-notice--layout .wi-sc-unlinked-badge--medium{background:#e7f0fa;color:#135e96;}
			.wi-sc-unlinked-notice--layout .wi-sc-unlinked-page-meta{margin-top:4px;font-size:12px;color:#787c82;}
			.wi-sc-unlinked-notice--layout .wi-sc-unlinked-edit{margin-left:8px;color:#2271b1;text-decoration:none;}
			.wi-sc-unlinked-notice--layout .wi-sc-unlinked-row__campaign-label{display:block;font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:#787c82;margin-bottom:2px;}
			.wi-sc-unlinked-notice--layout .wi-sc-unlinked-row__actions{display:flex;flex-wrap:wrap;gap:6px;justify-content:flex-end;}
			.wi-sc-unlinked-notice--layout .wi-sc-unlinked-actions{margin:14px 0 0;display:flex;flex-wrap:wrap;gap:10px 16px;align-items:flex-start;}
			.wi-sc-unlinked-notice--layout .wi-sc-unlinked-actions__hint{margin:0;max-width:42rem;line-height:1.45;}
			.wi-sc-unlinked-notice--layout .wi-sc-intel-camps{display:flex;flex-direction:column;gap:2px;}
			@media (max-width:782px){
				.wi-sc-unlinked-notice--layout .wi-sc-unlinked-row__surface{
					display:flex;flex-direction:column;align-items:stretch;gap:12px;padding:14px;
				}
				.wi-sc-unlinked-notice--layout .wi-sc-unlinked-row__actions{justify-content:flex-start;}
			}
		</style>
		<?php
	}

	$count = count( $rows );
	?>
	<div class="notice notice-warning inline wi-sc-unlinked-notice wi-sc-unlinked-notice--layout wi-dashboard-intel-card">
		<h3 class="wi-sc-unlinked-notice__title">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %d: number of issues */
					_n(
						'WebinarIgnition: Before participants arrive: %d thing to check',
						'WebinarIgnition: Before participants arrive: %d things to check',
						$count,
						'webinar-ignition'
					),
					$count
				)
			);
			?>
		</h3>
		<p class="description wi-sc-unlinked-intro">
			<?php esc_html_e( 'Only issues that can block registration or the thank-you path. Open Connect on published pages to link from the blue box. Drafts stay under the Draft / Unlinked tabs.', 'webinar-ignition' ); ?>
		</p>
		<div class="wi-sc-unlinked-board">
			<ul class="wi-sc-unlinked-list">
		<?php
		foreach ( $rows as $row ) :
			$pid       = (int) $row['page_id'];
			$title     = ! empty( $row['page_title'] ) ? $row['page_title'] : get_the_title( $pid );
			$page_edit = (string) get_edit_post_link( $pid );
			$pstatus   = get_post_status( $pid );
			$public    = function_exists( 'wi_sc_unlinked_page_is_publicly_viewable_status' ) && wi_sc_unlinked_page_is_publicly_viewable_status( $pid );
			$page_url  = get_permalink( $pid );
			if ( ! $public || ! is_string( $page_url ) || '' === $page_url ) {
				$page_url = $page_edit ? $page_edit : admin_url( 'edit.php?post_type=page' );
			}
			$problem  = isset( $row['problem'] ) ? (string) $row['problem'] : 'not_linked';
			$surface  = isset( $row['surface'] ) ? (string) $row['surface'] : 'reg';
			$severity = isset( $row['severity'] ) ? (string) $row['severity'] : 'medium';
			$problem_label = 'no_shortcode' === $problem
				? __( 'No shortcode', 'webinar-ignition' )
				: ( 'no_countdown' === $problem ? __( 'No countdown', 'webinar-ignition' ) : __( 'Not linked', 'webinar-ignition' ) );
			$surface_label = 'ty' === $surface ? __( 'Thank-you', 'webinar-ignition' ) : __( 'Registration', 'webinar-ignition' );
			$anchor = 'wi-sc-hint-' . $pid;
			$connect_url = '';
			$connect_label = __( 'Edit page', 'webinar-ignition' );
			if ( 'not_linked' === $problem && $public ) {
				$plink = get_permalink( $pid );
				if ( is_string( $plink ) && '' !== $plink ) {
					$connect_url   = $plink . '#' . $anchor;
					$connect_label = __( 'Connect', 'webinar-ignition' );
				}
			}
			if ( '' === $connect_url && $page_edit ) {
				$connect_url = $page_edit;
			}
			$status_badge_text = '';
			$status_badge_class = '';
			if ( 'draft' === $pstatus ) {
				$status_badge_class = 'wi-sc-unlinked-badge--draft';
				$status_badge_text  = __( 'Draft', 'webinar-ignition' );
			} elseif ( 'private' === $pstatus ) {
				$status_badge_class = 'wi-sc-unlinked-badge--status';
				$status_badge_text  = __( 'Private', 'webinar-ignition' );
			}
			?>
		<li class="wi-sc-unlinked-row">
			<div class="wi-sc-unlinked-row__surface">
			<div class="wi-sc-unlinked-row__page">
				<div class="wi-sc-unlinked-row__page-main">
					<a class="wi-sc-unlinked-page-title" href="<?php echo esc_url( $page_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $title ); ?></a>
					<span class="wi-sc-unlinked-badge"><?php echo esc_html( $surface_label ); ?></span>
					<span class="wi-sc-unlinked-badge wi-sc-unlinked-badge--<?php echo esc_attr( $severity ); ?>"><?php echo esc_html( $problem_label ); ?></span>
					<?php if ( '' !== $status_badge_text ) : ?>
					<span class="wi-sc-unlinked-badge wi-sc-unlinked-badge--status <?php echo esc_attr( $status_badge_class ); ?>"><?php echo esc_html( $status_badge_text ); ?></span>
					<?php endif; ?>
				</div>
				<div class="wi-sc-unlinked-row__page-meta">
					<span class="wi-sc-unlinked-page-id"><?php echo esc_html( sprintf( /* translators: %d: numeric WordPress page ID */ __( 'ID %d', 'webinar-ignition' ), $pid ) ); ?></span>
					<?php if ( $page_edit ) : ?>
					<a class="wi-sc-unlinked-edit" href="<?php echo esc_url( $page_edit ); ?>" target="_blank" rel="noopener noreferrer" title="<?php esc_attr_e( 'Edit page in WordPress', 'webinar-ignition' ); ?>"><?php esc_html_e( 'Edit', 'webinar-ignition' ); ?></a>
					<?php endif; ?>
				</div>
			</div>
			<div class="wi-sc-unlinked-row__campaign">
				<span class="wi-sc-unlinked-row__campaign-label"><?php esc_html_e( 'Campaign', 'webinar-ignition' ); ?></span>
				<div class="wi-sc-intel-camps">
				<?php
				foreach ( (array) $row['campaigns'] as $camp ) :
					if ( empty( $camp['id'] ) ) {
						continue;
					}
					$cid        = (int) $camp['id'];
					$camp_name  = ! empty( $camp['title'] ) ? $camp['title'] : '';
					$is_default_name = ( '' === $camp_name || 'Webinar #' . $cid === $camp_name );
					$camp_label = 'Webinar #' . $cid . ( ! $is_default_name ? ' (' . $camp_name . ')' : '' );
					?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=webinarignition-dashboard&id=' . $cid ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $camp_label ); ?></a>
				<?php endforeach; ?>
				</div>
			</div>
			<div class="wi-sc-unlinked-row__actions">
				<?php if ( '' !== $connect_url ) : ?>
				<a href="<?php echo esc_url( $connect_url ); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary button-small"><?php echo esc_html( $connect_label ); ?></a>
				<?php endif; ?>
			</div>
			</div>
		</li>
		<?php endforeach; ?>
			</ul>
		</div>
		<?php if ( $has_not_linked_single || $has_no_sc_reg ) : ?>
		<div class="wi-sc-unlinked-actions">
			<?php if ( $has_not_linked_single ) : ?>
			<button type="button" class="button button-primary wi-bulk-sc-attach-unlinked"
				data-nonce="<?php echo esc_attr( wp_create_nonce( 'wi_bulk_sc_campaign_fix' ) ); ?>">
				<?php esc_html_e( 'Attach all (single-campaign pages only)', 'webinar-ignition' ); ?>
			</button>
			<?php endif; ?>
			<?php if ( $has_no_sc_reg ) : ?>
			<button type="button" class="button wi-bulk-sc-detach-fallback"
				data-nonce="<?php echo esc_attr( wp_create_nonce( 'wi_bulk_sc_campaign_fix' ) ); ?>">
				<?php esc_html_e( 'Detach all listed pages (no shortcode)', 'webinar-ignition' ); ?>
			</button>
			<?php endif; ?>
			<p class="description wi-sc-unlinked-actions__hint">
				<?php esc_html_e( 'Attach adds a published shortcode page to one campaign. Detach removes registration pages that have no shortcode. Thank-you countdown issues are edit-only.', 'webinar-ignition' ); ?>
			</p>
		</div>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Admin notice: pages with [wi_webinar_block id="X"] shortcodes not yet linked to that campaign.
 * Thin wrapper → unified intel card (P91).
 *
 * @param int[] $exclude_campaign_ids Optional — hide campaigns that are health-flagged broken.
 * @return void
 */
function wi_sc_unlinked_pages_admin_notice( array $exclude_campaign_ids = array() ) {
	wi_dashboard_intel_card(
		array(
			'exclude_campaign_ids' => $exclude_campaign_ids,
			// Drafts sind ein Zustand, kein Problem (Tobias 2026-11-10): eine unveröffentlichte
			// Seite kann keinen Besucher stören, und kein Entwurf wird als Registrierungsseite
			// ausgeliefert. Deshalb werden Entwürfe hier eingesammelt und in
			// wi_dashboard_intel_collect_rows() aussortiert.
			'include_drafts'       => true,
			'only_problem'         => 'not_linked',
		)
	);
}

// =============================================================================
// FALLBACK PAGES WITHOUT SC: INDEX + BACKEND NOTICE + FRONTEND HINT
// =============================================================================

/**
 * Whether a page is treated as layout-builder-owned for registration shell rules.
 *
 * @param int $post_id Page post ID.
 * @return bool
 */
function wi_registration_page_is_layout_builder_owned( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id <= 0 ) {
		return false;
	}
	if ( function_exists( 'webinarignition_post_built_with_layout_builder_excluding_sc_link_meta' ) ) {
		return (bool) webinarignition_post_built_with_layout_builder_excluding_sc_link_meta( $post_id );
	}
	return function_exists( 'webinarignition_post_built_with_layout_builder' )
		&& webinarignition_post_built_with_layout_builder( $post_id );
}

/**
 * True when registration output is driven by WI shell/router without a saved [wi_webinar_block …]
 * (HC Bootstrap standalone LP, or GB High Capacity template), and the page is not SC-custom mode.
 *
 * @param int         $post_id       Page post ID.
 * @param int         $campaign_id   Campaign id from admin/save context (0 = infer from post meta only).
 * @param object|null $campaign_data Optional in-flight campaign object (e.g. during save before update_option).
 * @return bool
 */
function wi_registration_page_shell_exempt_from_wi_webinar_block( $post_id, $campaign_id = 0, $campaign_data = null ) {
	$post_id     = (int) $post_id;
	$campaign_id = (int) $campaign_id;
	if ( $post_id <= 0 ) {
		return false;
	}
	$raw = (string) get_post_field( 'post_content', $post_id, 'raw' );
	if ( preg_match( '/\\[\\s*wi_webinar_block\\b/i', $raw ) ) {
		return false;
	}
	if ( wi_registration_page_is_layout_builder_owned( $post_id ) ) {
		return false;
	}

	$linked_cid = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
	$cids        = array();
	if ( $campaign_id > 0 ) {
		$cids[] = $campaign_id;
	}
	if ( $linked_cid > 0 && $linked_cid !== $campaign_id ) {
		$cids[] = $linked_cid;
	}
	$cids = array_values( array_unique( array_filter( array_map( 'intval', $cids ) ) ) );

	// The campaign's main container page is never a "no shortcode" case: on HC it is the landing
	// page the router renders itself, on GB it is only the container holding the campaign title
	// (measured wp2leads.com campaign 27, page 2250 — no shortcode, _wi_page_mode='none', yet in
	// custom_registration_page). Either way WI must not warn about it.
	foreach ( $cids as $main_cid ) {
		if ( function_exists( 'wi_page_is_campaign_main_page' ) && wi_page_is_campaign_main_page( $post_id, $main_cid ) ) {
			return true;
		}
	}

	foreach ( $cids as $cid ) {
		if ( $cid <= 0 ) {
			continue;
		}

		$data = null;
		if ( is_object( $campaign_data ) && (int) $cid === (int) $campaign_id && (int) $campaign_id > 0 ) {
			$data = $campaign_data;
		}
		if ( ! is_object( $data ) ) {
			$opt = get_option( 'webinarignition_campaign_' . $cid );
			if ( is_array( $opt ) ) {
				$opt = json_decode( wp_json_encode( $opt ), false );
			}
			$data = is_object( $opt ) ? $opt : null;
		}
		if ( ! is_object( $data ) ) {
			continue;
		}

		$reg_ids = function_exists( 'wi_campaign_registration_linked_page_ids' )
			? wi_campaign_registration_linked_page_ids( $data )
			: array();
		$reg_ids = array_map( 'intval', (array) $reg_ids );
		$in_reg  = in_array( $post_id, $reg_ids, true );
		if ( ! $in_reg && ( (int) $campaign_id !== $cid || (int) $campaign_id <= 0 ) ) {
			continue;
		}

		if ( ! function_exists( 'wi_get_page_mode_for_post' ) ) {
			continue;
		}
		$mode = wi_get_page_mode_for_post( $post_id, $cid );
		if ( function_exists( 'wi_hc_lp_coerce_registration_context_mode' ) ) {
			$mode = wi_hc_lp_coerce_registration_context_mode( $post_id, $cid, $mode );
		}
		if ( function_exists( 'wi_is_gb_sc_mode' ) && wi_is_gb_sc_mode( $mode ) ) {
			continue;
		}
		if ( 'hc_sc_custom' === $mode ) {
			continue;
		}

		// #A1386: the renderer decides by PAGE MODE, this warning decided by CAMPAIGN TYPE — two truths
		// for one question. wi_render_registration() (inc/lp/wi-router.php:1190ff) includes
		// inc/lp/registration-tpl-NN.php for every page whose resolved mode is 'legacy', no matter whether
		// the campaign is typed hc or gb; the check below only asked wi_campaign_uses_hc_bootstrap(). So a
		// gb-typed campaign with a legacy page was reported as "no shortcode" while WI was rendering that
		// very page itself. Measured 2026-07-30 on the customer site webinar.campfiremarketing.de (page 779
		// / campaign 22, type gb, mode legacy): the page is flagged, yet /webinare-mit-wordpress/ serves a
		// complete WI registration document (body id="webinarignition" class="wi_registration
		// registration-tpl-01", 2 forms, 12 inputs). Following the offered "detach" would have deleted
		// webinarignitionx_webinar_id and turned that working URL into a bare paragraph. Reproduced on
		// staging: 6 of 191 campaigns share the constellation, and the resolved mode separates them
		// exactly — 76 and 68 resolve to 'legacy' and render WI's own shell, while 85, 117 and 143 resolve
		// to 'gutenberg' without blocks, really do show title + footer only, and must stay listed.
		if ( 'legacy' === $mode ) {
			return true;
		}

		if ( function_exists( 'wi_campaign_uses_hc_bootstrap' ) && wi_campaign_uses_hc_bootstrap( $cid ) ) {
			return true;
		}

		$tpl = isset( $data->webinar_template ) ? sanitize_key( (string) $data->webinar_template ) : '';
		if ( 'gb_high_capacity' === $tpl ) {
			return true;
		}
	}

	return false;
}

/**
 * Build and cache a list of pages registered as custom/default registration
 * fallbacks for WI campaigns that do NOT contain a WI shortcode.
 * WI-wizard-created pages are intentionally excluded (they work without SC).
 *
 * @return array[] Entries: [ 'page_id' => int, 'campaign_id' => int, 'campaign_title' => string ]
 */
function wi_get_fallback_pages_without_sc() {
	// The legacy 'wi_fallback_pages_no_sc' transient is now an invalidation sentinel: every existing
	// invalidator (campaign save, page save, detach) deletes it. The extended payload — reg no-shortcode
	// rows plus TY no-countdown rows (P91) — lives under the v2 key so a stale old-shape cache is never
	// served after deploy, while all existing sentinel deletes still bust it.
	if ( false !== get_transient( 'wi_fallback_pages_no_sc' ) ) {
		$cached = get_transient( 'wi_fallback_pages_no_sc_v2' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
	}

	$result         = array();
	$campaign_rows  = array();
	$campaign_by_id = function_exists( 'wi_sc_get_campaign_objects_map' ) ? wi_sc_get_campaign_objects_map() : array();
	// Wizard-slot page IDs, derived from the same campaign map so the listing and the detach guard
	// agree (a page in a wizard slot is WI-created and must not be listed as "no shortcode").
	$wizard_ids = array();
	foreach ( $campaign_by_id as $cid => $data ) {
		if ( ! is_object( $data ) || empty( $data->custom_registration_pages ) ) {
			continue;
		}
		foreach ( (array) $data->custom_registration_pages as $slot ) {
			$slot = (array) $slot;
			if ( ! empty( $slot['page_id'] ) ) {
				$wizard_ids[] = (int) $slot['page_id'];
			}
		}
	}
	$wizard_ids = array_values( array_unique( $wizard_ids ) );
	foreach ( $campaign_by_id as $cid => $data ) {
		$cid = (int) $cid;
		if ( $cid <= 0 || ! is_object( $data ) ) {
			continue;
		}

		$campaign_title = '';
		foreach ( array( 'webinarURLName2', 'webinar_title', 'name' ) as $f ) {
			if ( ! empty( $data->$f ) ) {
				$campaign_title = (string) $data->$f;
				break;
			}
		}

		$page_ids = array();
		if ( function_exists( 'wi_campaign_registration_linked_page_ids' ) ) {
			foreach ( wi_campaign_registration_linked_page_ids( $data ) as $p ) {
				$p = (int) $p;
				if ( $p > 0 ) {
					$page_ids[ $p ] = $p;
				}
			}
		} else {
			if ( ! empty( $data->custom_registration_page ) ) {
				foreach ( (array) $data->custom_registration_page as $p ) {
					$p = (int) $p;
					if ( $p > 0 ) {
						$page_ids[ $p ] = $p;
					}
				}
			}
			if ( ! empty( $data->default_registration_page ) ) {
				$p = (int) $data->default_registration_page;
				if ( $p > 0 ) {
					$page_ids[ $p ] = $p;
				}
			}
		}

		if ( ! empty( $page_ids ) ) {
			$campaign_rows[] = array(
				'cid'     => $cid,
				'title'   => $campaign_title,
				'pids'    => array_values( $page_ids ),
				'default' => isset( $data->default_registration_page ) ? (int) $data->default_registration_page : 0,
			);
		}
	}

	$all_fb_pids = array();
	foreach ( $campaign_rows as $row ) {
		foreach ( $row['pids'] as $p ) {
			$all_fb_pids[ (int) $p ] = (int) $p;
		}
	}
	if ( ! empty( $all_fb_pids ) ) {
		_prime_post_caches( array_values( $all_fb_pids ), false, true );
	}

	foreach ( $campaign_rows as $row ) {
		$cid             = $row['cid'];
		$campaign_title  = $row['title'];
		$default_pid     = isset( $row['default'] ) ? (int) $row['default'] : 0;
		foreach ( $row['pids'] as $pid ) {
			if ( get_post_type( $pid ) !== 'page' ) {
				continue;
			}
			// The campaign's main container page is not a registration fallback and must never
			// be listed as "no shortcode" (measured wp2leads.com campaign 27, page 2250).
			if ( function_exists( 'wi_page_is_campaign_main_page' ) && wi_page_is_campaign_main_page( $pid, $cid ) ) {
				continue;
			}
			// WI-created pages work without an explicit shortcode — skip them. This check is a
			// superset of the detach guard (wi_page_is_truly_wi_created + wizard slots), so a
			// listed row is always detachable.
			if ( get_post_meta( $pid, 'webinarignition_page', true ) ) {
				continue;
			}
			if ( function_exists( 'wi_page_is_truly_wi_created' ) && wi_page_is_truly_wi_created( $pid, $wizard_ids ) ) {
				continue;
			}
			// Page has a WI shortcode — not a problem (meta or live scan of post + builder fields).
			$has_meta = (bool) get_post_meta( $pid, 'webinarignition_has_sc_page', true );
			$has_raw  = class_exists( 'WebinarIgnition_Theme_Manager' ) && is_callable( array( 'WebinarIgnition_Theme_Manager', 'post_has_wi_shortcode_markup' ) )
				? WebinarIgnition_Theme_Manager::post_has_wi_shortcode_markup( $pid )
				: false;
			if ( $has_raw && ! $has_meta ) {
				update_post_meta( $pid, 'webinarignition_has_sc_page', '1' );
			}
			if ( $has_meta || $has_raw ) {
				continue;
			}

			if ( function_exists( 'wi_registration_page_shell_exempt_from_wi_webinar_block' )
				&& wi_registration_page_shell_exempt_from_wi_webinar_block( $pid, $cid ) ) {
				continue;
			}

			$result[] = array(
				'page_id'        => $pid,
				'campaign_id'    => $cid,
				'campaign_title' => $campaign_title,
				'surface'        => 'reg',
				'problem'        => 'no_shortcode',
				'is_default'     => ( $default_pid > 0 && $pid === $default_pid ),
			);
		}
	}

	// TY gap rows (P91 / R3): a custom thank-you page needs a working ty_countdown shortcode but has none.
	// WI-created / dedicated TY pages render the countdown natively and are never flagged.
	if ( function_exists( 'wi_custom_thankyou_page_needs_countdown_validation' )
		&& function_exists( 'wi_custom_thankyou_page_has_working_ty_countdown_shortcode' ) ) {
		foreach ( $campaign_by_id as $ty_cid => $ty_data ) {
			$ty_cid = (int) $ty_cid;
			if ( $ty_cid <= 0 || ! is_object( $ty_data ) || empty( $ty_data->custom_thankyou_page ) ) {
				continue;
			}
			$ty_pid = (int) $ty_data->custom_thankyou_page;
			if ( $ty_pid <= 0 || get_post_type( $ty_pid ) !== 'page' ) {
				continue;
			}
			if ( get_post_meta( $ty_pid, 'webinarignition_page', true ) || get_post_meta( $ty_pid, '_wi_created_by_wi', true ) ) {
				continue;
			}
			if ( function_exists( 'wi_page_is_truly_wi_created' ) && wi_page_is_truly_wi_created( $ty_pid )
				&& function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( $ty_pid ) ) {
				continue;
			}
			if ( function_exists( 'wi_page_is_campaign_registration_slot' )
				&& wi_page_is_campaign_registration_slot( $ty_pid, $ty_cid, $ty_data ) ) {
				continue;
			}
			if ( wi_custom_thankyou_page_has_working_ty_countdown_shortcode( $ty_pid, $ty_cid, $ty_data ) ) {
				continue;
			}
			$ty_title = '';
			foreach ( array( 'webinarURLName2', 'webinar_title', 'name' ) as $f ) {
				if ( ! empty( $ty_data->$f ) ) {
					$ty_title = (string) $ty_data->$f;
					break;
				}
			}
			$result[] = array(
				'page_id'        => $ty_pid,
				'campaign_id'    => $ty_cid,
				'campaign_title' => $ty_title,
				'surface'        => 'ty',
				'problem'        => 'no_countdown',
				'is_default'     => false,
			);
		}
	}

	set_transient( 'wi_fallback_pages_no_sc_v2', $result, DAY_IN_SECONDS );
	set_transient( 'wi_fallback_pages_no_sc', 1, DAY_IN_SECONDS );

	return $result;
}

/**
 * True when a WordPress page is safe to use as a registration fallback default:
 * WI-created wizard pages work without an explicit shortcode; HC legacy custom pages use the Bootstrap shell;
 * GB High Capacity and other non–SC-custom shells use WI routing without a saved [wi_webinar_block …];
 * SC-custom modes still need WI shortcode markup.
 *
 * @param int         $post_id       Page post ID.
 * @param int         $campaign_id   Optional campaign context (admin/save); strengthens HC/GB shell detection.
 * @param object|null $campaign_data Optional in-flight campaign object during save (before update_option).
 * @return bool
 */
function wi_registration_fallback_page_has_working_shortcode( $post_id, $campaign_id = 0, $campaign_data = null ) {
	$post_id = (int) $post_id;
	if ( $post_id <= 0 || get_post_type( $post_id ) !== 'page' ) {
		return false;
	}
	if ( get_post_meta( $post_id, 'webinarignition_page', true ) ) {
		return true;
	}
	if ( get_post_meta( $post_id, '_wi_created_by_wi', true ) ) {
		return true;
	}
	if ( function_exists( 'wi_registration_page_shell_exempt_from_wi_webinar_block' )
		&& wi_registration_page_shell_exempt_from_wi_webinar_block( $post_id, (int) $campaign_id, $campaign_data ) ) {
		return true;
	}
	$has_meta = (bool) get_post_meta( $post_id, 'webinarignition_has_sc_page', true );
	$has_raw  = class_exists( 'WebinarIgnition_Theme_Manager' ) && is_callable( array( 'WebinarIgnition_Theme_Manager', 'post_has_wi_shortcode_markup' ) )
		? WebinarIgnition_Theme_Manager::post_has_wi_shortcode_markup( $post_id )
		: false;
	if ( $has_raw && ! $has_meta ) {
		update_post_meta( $post_id, 'webinarignition_has_sc_page', '1' );
		$has_meta = true;
	}
	return $has_meta || $has_raw;
}

if ( ! function_exists( 'wi_custom_thankyou_page_has_working_ty_countdown_shortcode' ) ) {
	/**
	 * True when a custom thank-you page embeds [wi_webinar_block id="N" block="ty_countdown"] for campaign N.
	 *
	 * @param int         $post_id       Page post ID.
	 * @param int         $campaign_id   WebinarIgnition campaign id.
	 * @param object|null $campaign_data Optional in-flight campaign object during save.
	 * @return bool
	 */
	function wi_custom_thankyou_page_has_working_ty_countdown_shortcode( $post_id, $campaign_id = 0, $campaign_data = null ) {
		$post_id     = (int) $post_id;
		$campaign_id = (int) $campaign_id;
		if ( $post_id <= 0 || get_post_type( $post_id ) !== 'page' || $campaign_id <= 0 ) {
			return false;
		}
		$chunks = array();
		if ( class_exists( 'WebinarIgnition_Theme_Manager' ) && is_callable( array( 'WebinarIgnition_Theme_Manager', 'collect_markup_source_strings' ) ) ) {
			$chunks = WebinarIgnition_Theme_Manager::collect_markup_source_strings( $post_id );
		}
		if ( empty( $chunks ) ) {
			$chunks = array( (string) get_post_field( 'post_content', $post_id ) );
		}
		$idq = preg_quote( (string) $campaign_id, '/' );
		foreach ( $chunks as $blob ) {
			if ( ! is_string( $blob ) || '' === $blob ) {
				continue;
			}
			if ( function_exists( 'wi_normalize_shortcode_quotes' ) ) {
				$blob = wi_normalize_shortcode_quotes( $blob ); // #Builder-Escape.
			}
			if ( preg_match( '/\[\s*wi_webinar_block\b[^\]]*\bid=\\\\?["\']' . $idq . '\\\\?["\'][^\]]*\bblock=\\\\?["\']ty_countdown\\\\?["\']/i', $blob ) ) {
				return true;
			}
			if ( preg_match( '/\[\s*wi_webinar_block\b[^\]]*\bblock=\\\\?["\']ty_countdown\\\\?["\'][^\]]*\bid=\\\\?["\']' . $idq . '\\\\?["\']/i', $blob ) ) {
				return true;
			}
			if ( preg_match( '/\[\s*webinarignition_ty_countdown\b[^\]]*\b(?:id|webinar_id)=["\']' . $idq . '["\']/i', $blob ) ) {
				return true;
			}
		}
		return false;
	}
}

/**
 * Admin (tab9 / Design): warning button markup when a registration page lacks a WI shortcode.
 * Matches tab1 dashboard UX — click uses .wi-reg-default-sc-warn handler in admin-dashboard.js.
 *
 * @param int $page_id     Page post ID.
 * @param int $campaign_id WebinarIgnition campaign id (same as dashboard id=).
 * @return string Empty string when page is OK or invalid.
 */
function wi_admin_registration_default_sc_warn_button( $page_id, $campaign_id = 0 ) {
	$page_id     = (int) $page_id;
	$campaign_id = (int) $campaign_id;
	if ( $page_id <= 0 || get_post_type( $page_id ) !== 'page' ) {
		return '';
	}
	if ( ! function_exists( 'wi_registration_fallback_page_has_working_shortcode' ) || wi_registration_fallback_page_has_working_shortcode( $page_id, $campaign_id ) ) {
		return '';
	}
	$msg  = __( 'This page is selected for registration but has no WebinarIgnition shortcode (and is not a WI-created registration page). It cannot be used as the default fallback. Open the editor and insert the registration shortcode, then save.', 'webinar-ignition' );
	$edit = get_edit_post_link( $page_id, 'raw' );
	return sprintf(
		'<button type="button" class="button-link wi-reg-default-sc-warn" style="margin-left:6px;color:#dba617;vertical-align:middle;" data-wi-msg="%1$s" data-edit-url="%2$s" data-view-url="%3$s" title="%4$s"><i class="icon-warning-sign"></i></button>',
		esc_attr( $msg ),
		esc_url( $edit ? $edit : '' ),
		esc_url( get_permalink( $page_id ) ),
		esc_attr__( 'Missing shortcode: click for details', 'webinar-ignition' )
	);
}

/**
 * Invalidate the fallback-without-SC cache whenever a campaign is saved.
 * Pre-warms the cache immediately so the admin notice is accurate right away.
 */
function wi_invalidate_fallback_no_sc_cache() {
	delete_transient( 'wi_fallback_pages_no_sc' );
	delete_transient( 'wi_fallback_pages_no_sc_v2' );
}
add_action( 'webinar_saved', 'wi_invalidate_fallback_no_sc_cache' );

/**
 * WP-admin backend notice: registration fallbacks without shortcode / TY without countdown.
 * Thin wrapper → unified intel card (P91).
 *
 * @param int[] $exclude_campaign_ids Optional — omit broken campaigns from the table.
 * @return void
 */
function wi_fallback_no_sc_admin_notice( array $exclude_campaign_ids = array() ) {
	wi_dashboard_intel_card(
		array(
			'exclude_campaign_ids' => $exclude_campaign_ids,
			// Drafts sind ein Zustand, kein Problem (Tobias 2026-11-10), siehe
			// wi_sc_unlinked_pages_admin_notice(): eingesammelt, in
			// wi_dashboard_intel_collect_rows() aussortiert, außer der Entwurf bricht eine
			// veröffentlichte Kampagne.
			'include_drafts'       => true,
			'only_problems'        => array( 'no_shortcode', 'no_countdown' ),
		)
	);
}


/**
 * Footer script: confirm + AJAX for bulk SC attach / detach admin tools.
 *
 * @return void
 */
function wi_bulk_sc_campaign_fix_footer_script() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$msg_attach_confirm = __( 'Link every page that has exactly one unlinked campaign to that campaign as a custom registration page?', 'webinar-ignition' );
	$msg_detach_confirm = __( 'Remove all listed pages from their campaigns’ registration selection? They do not contain a WI shortcode.', 'webinar-ignition' );
	$msg_attached       = __( 'New links created:', 'webinar-ignition' );
	$msg_skipped        = __( 'Skipped: multiple campaigns on one page (use “Open & link” per row):', 'webinar-ignition' );
	$msg_unique_pages   = __( 'Unique pages in list:', 'webinar-ignition' );
	$msg_noop           = __( 'Already linked (stale index row; refreshed only):', 'webinar-ignition' );
	$msg_detached       = __( 'Detached:', 'webinar-ignition' );
	$msg_skipped_draft  = __( 'Left alone (draft or not public):', 'webinar-ignition' );
	$msg_skipped_wi     = __( 'Left alone (created by the wizard):', 'webinar-ignition' );
	$msg_err            = __( 'Error', 'webinar-ignition' );
	$msg_net            = __( 'Network error', 'webinar-ignition' );
	?>
	<script>
	jQuery( function( $ ) {
		$( document ).on( 'click', '.wi-bulk-sc-attach-unlinked', function() {
			if ( ! window.confirm( <?php echo wp_json_encode( $msg_attach_confirm ); ?> ) ) {
				return;
			}
			var $b = $( this ).prop( 'disabled', true );
			$.post( ajaxurl, { action: 'wi_bulk_sc_attach_unlinked', nonce: $b.data( 'nonce' ) } )
				.done( function( r ) {
					if ( r && r.success ) {
						var d = r.data || {};
						var msg = '';
						if ( d.skipped_multi ) {
							msg += <?php echo wp_json_encode( $msg_skipped ); ?> + ' ' + d.skipped_multi;
						}
						msg += ( msg ? "\n" : '' ) + <?php echo wp_json_encode( $msg_attached ); ?> + ' ' + ( d.attached || 0 );
						if ( d.unique_pages ) {
							msg += "\n" + <?php echo wp_json_encode( $msg_unique_pages ); ?> + ' ' + d.unique_pages;
						}
						if ( d.noop_already ) {
							msg += "\n" + <?php echo wp_json_encode( $msg_noop ); ?> + ' ' + d.noop_already;
						}
						if ( d.messages && d.messages.length ) {
							msg += "\n" + d.messages.join( "\n" );
						}
						window.alert( msg );
						window.location.reload();
					} else {
						window.alert( ( r && r.data && r.data.message ) ? r.data.message : <?php echo wp_json_encode( $msg_err ); ?> );
						$b.prop( 'disabled', false );
					}
				} )
				.fail( function() {
					window.alert( <?php echo wp_json_encode( $msg_net ); ?> );
					$b.prop( 'disabled', false );
				} );
		} );
		$( document ).on( 'click', '.wi-bulk-sc-detach-fallback', function() {
			if ( ! window.confirm( <?php echo wp_json_encode( $msg_detach_confirm ); ?> ) ) {
				return;
			}
			var $b = $( this ).prop( 'disabled', true );
			$.post( ajaxurl, { action: 'wi_bulk_sc_detach_fallback_no_sc', nonce: $b.data( 'nonce' ) } )
				.done( function( r ) {
					if ( r && r.success ) {
						var d = r.data || {};
						var msg = <?php echo wp_json_encode( $msg_detached ); ?> + ' ' + ( d.detached || 0 );
						if ( d.skipped_draft ) {
							msg += "\n" + <?php echo wp_json_encode( $msg_skipped_draft ); ?> + ' ' + d.skipped_draft;
						}
						if ( d.skipped_wi ) {
							msg += "\n" + <?php echo wp_json_encode( $msg_skipped_wi ); ?> + ' ' + d.skipped_wi;
						}
						if ( d.errors && d.errors.length ) {
							msg += "\n" + d.errors.join( "\n" );
						}
						window.alert( msg );
						window.location.reload();
					} else {
						window.alert( ( r && r.data && r.data.message ) ? r.data.message : <?php echo wp_json_encode( $msg_err ); ?> );
						$b.prop( 'disabled', false );
					}
				} )
				.fail( function() {
					window.alert( <?php echo wp_json_encode( $msg_net ); ?> );
					$b.prop( 'disabled', false );
				} );
		} );
	} );
	</script>
	<?php
}
add_action( 'admin_print_footer_scripts', 'wi_bulk_sc_campaign_fix_footer_script', 50 );

/**
 * Build the shared HTML for the "no SC" orange warning box.
 * Used by both the fallback-page hint and the custom-registration-page hint.
 *
 * @param int    $campaign_id  Campaign ID.
 * @param string $headline     Translated headline string.
 * @param string $description  Translated / sprintf-formatted description paragraph (HTML safe).
 * @param string $settings_url Link to the campaign settings page.
 * @param string $edit_url     Link to edit the current page (may be empty).
 * @return string HTML.
 */
function wi_sc_no_sc_hint_html( $campaign_id, $headline, $description, $settings_url, $edit_url ) {
	$cid = (int) $campaign_id;

	// Use HTML entities for [ and ] so do_shortcode (priority 11 on the_content)
	// does not process the example shortcode and replace it with the actual form output.
	// The browser renders &#91; as [ and &#93; as ] correctly.
	$suggested_sc_display = '&#91;wi_webinar_block id=&quot;' . $cid . '&quot;'
		. ' block=&quot;reg_optin_section&quot;'
		. ' readonly=&quot;false&quot;'
		. ' background_color=&quot;transparent&quot;'
		. ' contrast_color=&quot;example: #fff&quot;&#93;';

	// Plain-text version for clipboard copy (JS reads .textContent which sees rendered chars).
	$suggested_sc = '[wi_webinar_block id="' . $cid . '" block="reg_optin_section"'
		. ' readonly="false"'
		. ' background_color="transparent"'
		. ' contrast_color="example: #fff"]';

	$copy_btn_id = 'wi-sc-copy-' . $cid . '-' . uniqid( '', true );

	$box  = '<div class="wi-sc-admin-hint wi-sc-no-sc-hint" style="'
		. 'box-sizing:border-box;padding:12px 16px;margin:0 0 1em 0;'
		. 'background:#fff8e6;border:1px solid #ffd070;border-left:4px solid #f0a500;'
		. 'border-radius:4px;font-size:13px;line-height:1.5;color:#5a3e00;">';
	$box .= '<strong>' . esc_html( $headline ) . '</strong>';
	$box .= '<p style="margin:6px 0 8px;">' . $description . '</p>';

	// Copyable shortcode block.
	$box .= '<p style="margin:0 0 6px;font-size:12px;font-weight:600;color:#7a5700;">'
		. esc_html__( 'Add this shortcode to your page:', 'webinar-ignition' )
		. '</p>';
	$box .= '<div style="display:flex;align-items:center;gap:6px;margin:0 0 10px;">';
	$box .= '<code id="' . esc_attr( $copy_btn_id ) . '" style="'
		. 'flex:1;background:#fff3cd;border:1px solid #ffd070;border-radius:3px;'
		. 'padding:5px 8px;font-size:12px;font-family:monospace;word-break:break-all;color:#5a3e00;">'
		. $suggested_sc_display
		. '</code>';
	$wi_copy_ok   = esc_js( __( 'Copied!', 'webinar-ignition' ) );
	$wi_copy_fail = esc_js( __( 'Copy failed. Select the text and copy it yourself.', 'webinar-ignition' ) );
	$wi_copy_idle = esc_js( __( 'Copy', 'webinar-ignition' ) );
	$box .= '<button type="button" onclick="(function(b){var t=document.getElementById(\'' . esc_js( $copy_btn_id ) . '\');'
		. 'if(!t)return;'
		. 'var flash=function(msg,ms){b.textContent=msg;setTimeout(function(){b.textContent=\'' . $wi_copy_idle . '\';},ms);};'
		. 'var done=function(ok){flash(ok?\'' . $wi_copy_ok . '\':\'' . $wi_copy_fail . '\',ok?2000:4000);};'
		. 'var tx=t.textContent.trim();'
		// Erst melden, wenn der Browser den Erfolg bestaetigt hat (gemessen 12.11.2026: die
		// alte Fassung schrieb "Copied!", auch wenn nichts kopiert wurde).
		. 'if(navigator.clipboard&&navigator.clipboard.writeText){'
		. 'navigator.clipboard.writeText(tx).then(function(){done(true);},function(){done(false);});return;}'
		. 'var r=document.createRange();r.selectNodeContents(t);'
		. 'var s=window.getSelection();s.removeAllRanges();s.addRange(r);'
		. 'var ok=false;try{ok=document.execCommand(\'copy\');}catch(e){ok=false;}'
		. 's.removeAllRanges();done(ok);})(this)" style="'
		. 'flex-shrink:0;padding:5px 12px;background:#f0a500;color:#fff;border:none;'
		. 'border-radius:3px;font-size:12px;font-weight:600;cursor:pointer;">'
		. esc_html__( 'Copy', 'webinar-ignition' )
		. '</button>';
	$box .= '</div>';

	// Action buttons.
	$box .= '<div style="display:flex;gap:8px;flex-wrap:wrap;">';
	$box .= '<a href="' . esc_url( $settings_url ) . '" target="_blank" rel="noopener noreferrer" style="'
		. 'display:inline-flex;align-items:center;padding:6px 14px;'
		. 'background:#0d6efd;color:#fff;border-radius:4px;text-decoration:none;font-size:12px;font-weight:600;">'
		. esc_html__( 'Open Settings', 'webinar-ignition' )
		. '</a>';
	if ( $edit_url ) {
		$box .= '<a href="' . esc_url( $edit_url ) . '" target="_blank" rel="noopener noreferrer" style="'
			. 'display:inline-flex;align-items:center;padding:6px 14px;'
			. 'background:#6c757d;color:#fff;border-radius:4px;text-decoration:none;font-size:12px;font-weight:600;">'
			. esc_html__( 'Edit Page', 'webinar-ignition' )
			. '</a>';
	}
	$box .= '</div>';
	$box .= '</div>';

	return $box;
}

/**
 * Frontend hint: when a logged-in admin visits a page that is linked to a WI
 * campaign (as registration fallback OR as a gb_sc_custom custom registration page)
 * but contains no WI shortcode, prepend an orange warning box with a copyable
 * shortcode suggestion so the admin can quickly fix the setup.
 *
 * Covers two cases:
 *  1. Fallback registration pages without [wi_webinar_block …].
 *  2. gb_sc_custom custom_registration_page entries without [wi_webinar_block …].
 *
 * @param string $content Post content.
 * @return string
 */
function wi_sc_prepend_fallback_no_sc_hint( $content ) {
	if ( is_admin() && isset( $_GET['action'] ) && in_array( (string) $_GET['action'], array( 'architect', 'elementor' ), true ) ) {
		return $content;
	}
	// Modern Room (live/replay) renders on the reg permalink; no registration shortcode required.
	if ( function_exists( 'wi_request_is_webinar_room_frontend_surface' ) && wi_request_is_webinar_room_frontend_surface() ) {
		return $content;
	}
	if ( ! is_singular( 'page' ) || ! is_main_query() || ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
		return $content;
	}

	$post_id = get_the_ID();

	// If the page already has a WI shortcode (meta or detectable in post/builder storage), skip orange hints.
	if ( get_post_meta( $post_id, 'webinarignition_has_sc_page', true ) ) {
		return $content;
	}
	if ( class_exists( 'WebinarIgnition_Theme_Manager' ) && is_callable( array( 'WebinarIgnition_Theme_Manager', 'post_has_wi_shortcode_markup' ) )
		&& WebinarIgnition_Theme_Manager::post_has_wi_shortcode_markup( $post_id ) ) {
		update_post_meta( $post_id, 'webinarignition_has_sc_page', '1' );
		delete_transient( 'wi_fallback_pages_no_sc' );
		return $content;
	}

	$boxes = '';

	// ── Case 1: fallback registration pages without SC ────────────────────────
	$list = wi_get_fallback_pages_without_sc();
	$hits = array_filter( $list, static function ( $e ) use ( $post_id ) {
		return (int) $e['page_id'] === (int) $post_id;
	} );

	foreach ( $hits as $entry ) {
		$cid = (int) $entry['campaign_id'];
		if (
			function_exists( 'wi_campaign_uses_hc_bootstrap' )
			&& wi_campaign_uses_hc_bootstrap( $cid )
			&& ! ( function_exists( 'webinarignition_post_built_with_layout_builder' ) && webinarignition_post_built_with_layout_builder( $post_id ) )
		) {
			$raw_hc = (string) get_post_field( 'post_content', $post_id, 'raw' );
			if ( ! preg_match( '/\\[\\s*wi_webinar_block\\b/i', $raw_hc ) ) {
				continue;
			}
		}
		$camp_name    = $entry['campaign_title'];
		$webinar_lbl  = 'Webinar #' . $cid . ( $camp_name ? ' (' . esc_html( $camp_name ) . ')' : '' );
		$settings_url = admin_url( 'admin.php?page=webinarignition-dashboard&id=' . $cid );
		$edit_url     = (string) get_edit_post_link( $post_id, 'raw' );

		$headline = __( 'WebinarIgnition: Registration fallback has no shortcode', 'webinar-ignition' );
		/* translators: %s: webinar label e.g. "Webinar #3 (Title)" */
		$description = sprintf(
			/* translators: %s: webinar name */
			esc_html__( 'This page is set as the registration fallback for %s, but WI did not find a [wi_webinar_block …] shortcode in the saved page body. If you already added it, click Update in the editor. Otherwise visitors may see an empty layout until the shortcode is present.', 'webinar-ignition' ),
			'<strong>' . $webinar_lbl . '</strong>'
		);

		$boxes .= wi_sc_no_sc_hint_html( $cid, $headline, $description, $settings_url, $edit_url );
	}

	// ── Case 2: gb_sc_custom custom_registration_page without SC ─────────────
	// A page linked via campaign settings as a custom registration page but without
	// the [wi_webinar_block] shortcode. Admins see this when they set up a new page
	// and have not yet added the shortcode.
	$cid_linked = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
	if ( $cid_linked > 0 ) {
		$already_shown = array_filter( $hits, static function ( $e ) use ( $cid_linked ) {
			return (int) $e['campaign_id'] === $cid_linked;
		} );

		if ( empty( $already_shown ) ) {
			$cdata      = get_option( 'webinarignition_campaign_' . $cid_linked );
			$page_mode  = function_exists( 'wi_get_page_mode_for_post' ) ? wi_get_page_mode_for_post( $post_id, $cid_linked ) : '';

			if ( is_object( $cdata ) && function_exists( 'wi_is_gb_sc_mode' ) && wi_is_gb_sc_mode( $page_mode ) ) {
				$reg_linked = function_exists( 'wi_campaign_registration_linked_page_ids' )
					? wi_campaign_registration_linked_page_ids( $cdata )
					: array_merge(
						isset( $cdata->custom_registration_page ) ? array_map( 'intval', (array) $cdata->custom_registration_page ) : array(),
						! empty( $cdata->default_registration_page ) ? array( (int) $cdata->default_registration_page ) : array()
					);

				if ( in_array( $post_id, $reg_linked, true ) ) {
					// HC Bootstrap: this URL renders the standalone shell — no shortcode required.
					$_wi_skip_case2 = false;
					if (
						function_exists( 'wi_campaign_uses_hc_bootstrap' )
						&& wi_campaign_uses_hc_bootstrap( $cid_linked )
						&& ! ( function_exists( 'webinarignition_post_built_with_layout_builder' ) && webinarignition_post_built_with_layout_builder( $post_id ) )
					) {
						$raw_c2 = (string) get_post_field( 'post_content', $post_id, 'raw' );
						if ( ! preg_match( '/\\[\\s*wi_webinar_block\\b/i', $raw_c2 ) ) {
							$_wi_skip_case2 = true;
						}
					}
					if ( $_wi_skip_case2 ) {
						// Do not prepend SC hint — visitors get HC output from template_include.
					} else {
					$camp_name   = '';
					foreach ( array( 'webinarURLName2', 'webinar_title', 'name' ) as $_nf ) {
						if ( isset( $cdata->$_nf ) && '' !== (string) $cdata->$_nf ) {
							$camp_name = (string) $cdata->$_nf;
							break;
						}
					}
					$webinar_lbl  = 'Webinar #' . $cid_linked . ( $camp_name ? ' (' . esc_html( $camp_name ) . ')' : '' );
					$settings_url = admin_url( 'admin.php?page=webinarignition-dashboard&id=' . $cid_linked );
					$edit_url     = (string) get_edit_post_link( $post_id, 'raw' );

					$headline = __( 'WebinarIgnition: Custom registration page has no shortcode', 'webinar-ignition' );
					/* translators: %s: webinar label e.g. "Webinar #18 (Title)" */
					$description = sprintf(
						/* translators: %s: webinar name */
						esc_html__( 'This page is linked to %s as a custom registration page, but WI did not find a [wi_webinar_block …] shortcode in the saved page body (including Classic blocks and common builder fields). If you already added it, click Update in the editor. Otherwise copy the shortcode below into your content.', 'webinar-ignition' ),
						'<strong>' . $webinar_lbl . '</strong>'
					);

					$boxes .= wi_sc_no_sc_hint_html( $cid_linked, $headline, $description, $settings_url, $edit_url );
					}
				}
			}
		}
	}

	if ( '' === $boxes ) {
		return $content;
	}

	return $boxes . $content;
}
add_filter( 'the_content', 'wi_sc_prepend_fallback_no_sc_hint', 5 );
