<?php
/**
 * AI create: built-in (standard) vs page-builder output path.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_sanitize_ai_page_output_path' ) ) {
	/**
	 * @param string $raw POST value.
	 * @return string 'standard'|'page_builder'
	 */
	function wi_sanitize_ai_page_output_path( $raw ) {
		$path = sanitize_key( (string) $raw );
		return ( 'page_builder' === $path ) ? 'page_builder' : 'standard';
	}
}

if ( ! function_exists( 'wi_ai_publish_path_uses_standard_pages' ) ) {
	/**
	 * @param string $path Output path.
	 * @return bool
	 */
	function wi_ai_publish_path_uses_standard_pages( $path ) {
		return 'standard' === wi_sanitize_ai_page_output_path( $path );
	}
}

if ( ! function_exists( 'wi_build_standard_webinar_reference' ) ) {
	/**
	 * @param int    $campaign_id Campaign id.
	 * @param object $data        Webinar data object.
	 * @return array|null Keys: id, title, reg_view_url, reg_edit_url, ty_view_url.
	 */
	function wi_build_standard_webinar_reference( $campaign_id, $data ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || ! is_object( $data ) ) {
			return null;
		}

		$reg_id = 0;
		if ( ! empty( $data->default_registration_page ) ) {
			$reg_id = absint( $data->default_registration_page );
		}
		if ( $reg_id <= 0 && ! empty( $data->custom_registration_page ) && is_array( $data->custom_registration_page ) ) {
			$reg_id = absint( reset( $data->custom_registration_page ) );
		}
		if ( $reg_id <= 0 ) {
			return null;
		}

		$ty_id = ! empty( $data->custom_thankyou_page ) ? absint( $data->custom_thankyou_page ) : 0;

		$title = '';
		if ( ! empty( $data->webinarURLName2 ) ) {
			$title = (string) $data->webinarURLName2;
		}

		return array(
			'id'           => $campaign_id,
			'title'        => $title,
			'reg_view_url' => get_permalink( $reg_id ),
			'reg_edit_url' => get_edit_post_link( $reg_id, 'raw' ),
			'ty_view_url'  => $ty_id > 0 ? get_permalink( $ty_id ) : '',
		);
	}
}

if ( ! function_exists( 'wi_campaign_is_ai_gutenberg_standard_reference' ) ) {
	/**
	 * Latest-reference candidate: AI-created, GB, built-in pages, linked registration page.
	 *
	 * @param object $data        Webinar data object.
	 * @param int    $campaign_id Campaign id (falls back to $data->id when 0).
	 * @return bool
	 */
	function wi_campaign_is_ai_gutenberg_standard_reference( $data, $campaign_id = 0 ) {
		if ( ! is_object( $data ) ) {
			return false;
		}
		if ( empty( $data->webinar_created_by ) || 'ai' !== (string) $data->webinar_created_by ) {
			return false;
		}
		if ( ! empty( $data->campaign_type ) && 'gb' !== sanitize_key( (string) $data->campaign_type ) ) {
			return false;
		}
		$path = isset( $data->wi_page_output_path ) ? wi_sanitize_ai_page_output_path( $data->wi_page_output_path ) : 'standard';
		if ( 'page_builder' === $path ) {
			return false;
		}
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 && isset( $data->id ) ) {
			$campaign_id = absint( $data->id );
		}
		return null !== wi_build_standard_webinar_reference( $campaign_id, $data );
	}
}

if ( ! function_exists( 'wi_get_host_latest_ai_gutenberg_webinar_reference' ) ) {
	/**
	 * Newest AI campaign with Gutenberg built-in registration pages (page-builder path excluded).
	 *
	 * @param int $exclude_campaign_id Optional campaign to skip.
	 * @return array|null Keys: id, title, reg_view_url, reg_edit_url, ty_view_url.
	 */
	function wi_get_host_latest_ai_gutenberg_webinar_reference( $exclude_campaign_id = 0 ) {
		global $wpdb;

		if ( ! class_exists( 'WebinarignitionManager' ) ) {
			return null;
		}

		$table = $wpdb->prefix . 'webinarignition';
		$rows  = $wpdb->get_results( "SELECT ID FROM {$table} ORDER BY ID DESC LIMIT 100" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		if ( empty( $rows ) || ! is_array( $rows ) ) {
			return null;
		}

		foreach ( $rows as $row ) {
			$campaign_id = isset( $row->ID ) ? absint( $row->ID ) : 0;
			if ( $campaign_id < 1 || ( $exclude_campaign_id > 0 && $campaign_id === $exclude_campaign_id ) ) {
				continue;
			}

			$data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
			if ( ! wi_campaign_is_ai_gutenberg_standard_reference( $data, $campaign_id ) ) {
				continue;
			}

			return wi_build_standard_webinar_reference( $campaign_id, $data );
		}

		return null;
	}
}

if ( ! function_exists( 'wi_get_host_first_standard_webinar_reference' ) ) {
	/**
	 * Reference for page-builder path (alias: newest AI Gutenberg built-in webinar).
	 *
	 * @param int $exclude_campaign_id Optional campaign to skip.
	 * @return array|null Keys: id, title, reg_view_url, reg_edit_url, ty_view_url.
	 */
	function wi_get_host_first_standard_webinar_reference( $exclude_campaign_id = 0 ) {
		return wi_get_host_latest_ai_gutenberg_webinar_reference( $exclude_campaign_id );
	}
}

if ( ! function_exists( 'wi_host_has_ai_gutenberg_built_in_publish_reference' ) ) {
	/**
	 * True when the host already has an AI Gutenberg built-in webinar to use as a page-builder reference.
	 *
	 * @return bool
	 */
	function wi_host_has_ai_gutenberg_built_in_publish_reference() {
		return null !== wi_get_host_latest_ai_gutenberg_webinar_reference();
	}
}

if ( ! function_exists( 'wi_ai_campaign_lacks_registration_pages' ) ) {
	/**
	 * @param int         $campaign_id  Campaign id.
	 * @param object|null $webinar_data Optional pre-loaded data.
	 * @return bool
	 */
	function wi_ai_campaign_lacks_registration_pages( $campaign_id, $webinar_data = null ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return false;
		}
		if ( ! $webinar_data || ! is_object( $webinar_data ) ) {
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		}
		if ( function_exists( 'wi_get_campaign_registration_page_posts' ) ) {
			$pages = wi_get_campaign_registration_page_posts( $campaign_id );
			if ( ! empty( $pages ) ) {
				return false;
			}
		}
		if ( is_object( $webinar_data ) && ! empty( $webinar_data->custom_registration_page ) ) {
			$ids = array_values( array_filter( array_map( 'absint', (array) $webinar_data->custom_registration_page ) ) );
			if ( ! empty( $ids ) ) {
				return false;
			}
		}
		return true;
	}
}

if ( ! function_exists( 'wi_ai_provision_standard_registration_pages' ) ) {
	/**
	 * Create WI built-in registration pages when an AI standard-path campaign has none (repair).
	 *
	 * @param int  $campaign_id    Campaign id.
	 * @param bool $force_standard When true, upgrade page_builder path and create pages (explicit repair).
	 * @return int Number of pages created.
	 */
	function wi_ai_provision_standard_registration_pages( $campaign_id, $force_standard = false ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || ! class_exists( 'WebinarignitionManager' ) || ! function_exists( 'webinarignition_create_registration_pages' ) ) {
			return 0;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! is_object( $webinar_data ) ) {
			return 0;
		}
		$created_by = isset( $webinar_data->webinar_created_by ) ? strtolower( (string) $webinar_data->webinar_created_by ) : '';
		// #113: a host's explicit "Create default pages" click is a repair, not the AI auto-path.
		// $force_standard opens this gate for non-AI campaigns too; the AI auto-path stays unchanged.
		if ( 'ai' !== $created_by && ! $force_standard ) {
			return 0;
		}
		$output_path = isset( $webinar_data->wi_page_output_path ) ? wi_sanitize_ai_page_output_path( $webinar_data->wi_page_output_path ) : 'standard';
		if ( 'page_builder' === $output_path && ! $force_standard ) {
			return 0;
		}
		if ( ! wi_ai_campaign_lacks_registration_pages( $campaign_id, $webinar_data ) ) {
			return 0;
		}
		$lang  = ! empty( $webinar_data->webinar_lang ) ? (string) $webinar_data->webinar_lang : get_locale();
		$title = ! empty( $webinar_data->webinarURLName2 ) ? (string) $webinar_data->webinarURLName2 : __( 'Webinar', 'webinar-ignition' );
		// F1 (2026-09-12): only real, positive page ids may leave here — a WP_Error in the helper
		// result would otherwise be flattened to post ID 1 by the intval() casts below.
		$created_registration_page_ids = function_exists( 'wi_sanitize_created_post_ids' )
			? wi_sanitize_created_post_ids( webinarignition_create_registration_pages( $campaign_id, $lang, array() ) )
			: webinarignition_create_registration_pages( $campaign_id, $lang, array() );
		if ( empty( $created_registration_page_ids ) || ! is_array( $created_registration_page_ids ) ) {
			return 0;
		}
		$templates = array();
		foreach ( $created_registration_page_ids as $index => $page_id ) {
			$raw = get_post_field( 'post_content', $page_id );
			$templates[ 'template_' . ( $index + 1 ) ] = array(
				'page_id' => $page_id,
				'title'   => get_the_title( $page_id ),
				'content' => wp_json_encode( $raw ),
			);
		}
		$default_registration_page_id = function_exists( 'wi_pick_last_campaign_registration_page_id' )
			? (int) wi_pick_last_campaign_registration_page_id( $created_registration_page_ids, $campaign_id )
			: (int) end( array_map( 'intval', array_filter( $created_registration_page_ids ) ) );
		$webinar_data->custom_registration_pages = function_exists( 'webinarignition_array_to_object' )
			? webinarignition_array_to_object( $templates )
			: (object) $templates;
		$webinar_data->custom_registration_page  = array_map( 'intval', array_filter( $created_registration_page_ids ) );
		$webinar_data->default_registration_page = $default_registration_page_id > 0 ? (string) $default_registration_page_id : '';
		$webinar_data->wi_page_output_path       = 'standard';
		if ( isset( $webinar_data->wi_reference_webinar_id ) ) {
			unset( $webinar_data->wi_reference_webinar_id );
		}
		update_option( 'webinarignition_campaign_' . $campaign_id, $webinar_data );
		if ( function_exists( 'wi_campaign_type_sync_after_campaign_save' ) ) {
			wi_campaign_type_sync_after_campaign_save( $campaign_id );
		}
		if ( function_exists( 'wi_apply_campaign_page_mode' ) && function_exists( 'wi_page_mode_from_import_object' ) ) {
			$wi_linked_for_mode = array_filter( array_map( 'intval', $created_registration_page_ids ) );
			if ( ! empty( $webinar_data->custom_thankyou_page ) ) {
				$wi_linked_for_mode[] = (int) $webinar_data->custom_thankyou_page;
			}
			wi_apply_campaign_page_mode( $campaign_id, wi_page_mode_from_import_object( $webinar_data ), $wi_linked_for_mode );
		}
		if ( function_exists( 'wi_auto_classify_registration_pages' ) ) {
			wi_auto_classify_registration_pages( $campaign_id );
		}
		return count( $created_registration_page_ids );
	}
}

if ( ! function_exists( 'wi_campaign_uses_page_builder_output_path' ) ) {
	/**
	 * @param int         $campaign_id  Campaign id.
	 * @param object|null $webinar_data Optional pre-loaded data.
	 * @return bool
	 */
	function wi_campaign_uses_page_builder_output_path( $campaign_id, $webinar_data = null ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return false;
		}
		if ( ! $webinar_data || ! is_object( $webinar_data ) ) {
			if ( ! class_exists( 'WebinarignitionManager' ) ) {
				return false;
			}
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		}
		if ( ! is_object( $webinar_data ) ) {
			return false;
		}
		$path = isset( $webinar_data->wi_page_output_path ) ? wi_sanitize_ai_page_output_path( $webinar_data->wi_page_output_path ) : 'standard';
		return 'page_builder' === $path;
	}
}

if ( ! function_exists( 'wi_campaign_ensure_page_builder_output_path' ) ) {
	/**
	 * Custom registration wizard: campaign must use page_builder output.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return bool True when page_builder is active after call.
	 */
	function wi_campaign_ensure_page_builder_output_path( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return false;
		}
		if ( function_exists( 'wi_campaign_uses_page_builder_output_path' )
			&& wi_campaign_uses_page_builder_output_path( $campaign_id ) ) {
			return true;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! is_object( $webinar_data ) ) {
			return false;
		}
		$webinar_data->wi_page_output_path = 'page_builder';
		update_option( 'webinarignition_campaign_' . $campaign_id, $webinar_data );
		return true;
	}
}

if ( ! function_exists( 'wi_campaign_linked_registration_page_id' ) ) {
	/**
	 * Linked registration page id for a campaign (0 if none).
	 *
	 * @param int         $campaign_id  Campaign id.
	 * @param object|null $webinar_data Optional pre-loaded data.
	 * @return int
	 */
	function wi_campaign_linked_registration_page_id( $campaign_id, $webinar_data = null ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return 0;
		}
		if ( ! $webinar_data || ! is_object( $webinar_data ) ) {
			if ( ! class_exists( 'WebinarignitionManager' ) ) {
				return 0;
			}
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		}
		if ( ! is_object( $webinar_data ) ) {
			return 0;
		}
		$page_id = 0;
		if ( ! empty( $webinar_data->default_registration_page ) ) {
			$page_id = absint( $webinar_data->default_registration_page );
		}
		if ( $page_id < 1 && ! empty( $webinar_data->custom_registration_page ) ) {
			$ids = array_values( array_filter( array_map( 'absint', (array) $webinar_data->custom_registration_page ) ) );
			if ( ! empty( $ids[0] ) ) {
				$page_id = (int) $ids[0];
			}
		}
		if ( $page_id > 0 && 'page' === get_post_type( $page_id ) ) {
			return $page_id;
		}
		return 0;
	}
}

if ( ! function_exists( 'wi_link_registration_page_to_campaign' ) ) {
	/**
	 * Link a user-built registration page to a page-builder campaign.
	 *
	 * @param int $campaign_id Campaign id.
	 * @param int $post_id     Page post id.
	 * @return bool
	 */
	function wi_link_registration_page_to_campaign( $campaign_id, $post_id ) {
		$campaign_id = absint( $campaign_id );
		$post_id     = absint( $post_id );
		if ( $campaign_id < 1 || $post_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return false;
		}
		if ( 'page' !== get_post_type( $post_id ) ) {
			return false;
		}
		// A thank-you or ended page must never be turned into a registration page here. This wrote
		// _wi_primary_surface = 'reg' without asking what the page is, and that lock is step 1 of
		// wi_page_role() — every later guard on the registration side would then have been told
		// "registration" by the very write that was wrong. It also replaced custom_registration_page
		// and default_registration_page below, so one call could hand the campaign's opt-in URL to a
		// thank-you page. Only a proven thankyou/closed page is refused; "unknown" still links.
		if ( function_exists( 'wi_page_role_blocks_registration_use' )
			&& wi_page_role_blocks_registration_use( $post_id ) ) {
			return false;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! is_object( $webinar_data ) ) {
			return false;
		}

		update_post_meta( $post_id, 'webinarignitionx_webinar_id', $campaign_id );
		update_post_meta( $post_id, 'webinarignitionx_meta_box_select', $campaign_id );
		update_post_meta( $post_id, '_wi_page_mode', 'gb_sc_custom' );
		update_post_meta( $post_id, '_wi_primary_surface', 'reg' );

		// Custom SC reg: WI registration template (no theme header/footer shell) unless a layout builder owns the page.
		if ( function_exists( 'webinarignition_set_registration_page_template' )
			&& ! ( function_exists( 'webinarignition_post_built_with_layout_builder' )
				&& webinarignition_post_built_with_layout_builder( $post_id ) ) ) {
			webinarignition_set_registration_page_template( $post_id );
		}

		$webinar_data->custom_registration_page  = array( $post_id );
		$webinar_data->default_registration_page = (string) $post_id;
		if ( ! isset( $webinar_data->custom_registration_pages ) || ! is_object( $webinar_data->custom_registration_pages ) ) {
			$webinar_data->custom_registration_pages = (object) array();
		}
		$raw_content = (string) get_post_field( 'post_content', $post_id );
		$webinar_data->custom_registration_pages->template_1 = (object) array(
			'page_id' => (string) $post_id,
			'title'   => get_the_title( $post_id ),
			'content' => wp_json_encode( $raw_content ),
		);

		update_option( 'webinarignition_campaign_' . $campaign_id, $webinar_data );
		if ( function_exists( 'wi_campaign_type_sync_after_campaign_save' ) ) {
			wi_campaign_type_sync_after_campaign_save( $campaign_id );
		}

		$linked_for_mode = array( $post_id );
		if ( ! empty( $webinar_data->custom_thankyou_page ) ) {
			$linked_for_mode[] = (int) $webinar_data->custom_thankyou_page;
		}
		if ( function_exists( 'wi_apply_campaign_page_mode' ) ) {
			wi_apply_campaign_page_mode( $campaign_id, 'gb_sc_custom', $linked_for_mode );
		}
		if ( function_exists( 'wi_auto_classify_registration_pages' ) ) {
			wi_auto_classify_registration_pages( $campaign_id );
		}
		if ( '1' === (string) get_post_meta( $post_id, '_wi_page_builder_wizard_shortcodes_unlocked', true )
			&& function_exists( 'wi_mark_page_builder_shortcodes_unlocked' ) ) {
			wi_mark_page_builder_shortcodes_unlocked( $campaign_id );
		}
		if ( '1' === (string) get_post_meta( $post_id, '_wi_page_builder_wizard_build_done', true )
			&& function_exists( 'wi_mark_page_builder_build_done' ) ) {
			wi_mark_page_builder_build_done( $campaign_id );
		}

		return true;
	}
}

if ( ! function_exists( 'wi_mark_page_builder_setup_done' ) ) {
	/**
	 * @param int $campaign_id Campaign id.
	 * @return bool
	 */
	function wi_mark_page_builder_setup_done( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return false;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! is_object( $webinar_data ) ) {
			return false;
		}
		$webinar_data->wi_page_builder_setup_done = '1';
		update_option( 'webinarignition_campaign_' . $campaign_id, $webinar_data );
		return true;
	}
}

if ( ! function_exists( 'wi_page_builder_shortcodes_unlocked' ) ) {
	/**
	 * @param int         $campaign_id  Campaign id.
	 * @param object|null $webinar_data Optional pre-loaded data.
	 * @return bool
	 */
	function wi_page_builder_shortcodes_unlocked( $campaign_id, $webinar_data = null ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return false;
		}
		if ( ! $webinar_data || ! is_object( $webinar_data ) ) {
			if ( ! class_exists( 'WebinarignitionManager' ) ) {
				return false;
			}
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		}
		if ( ! is_object( $webinar_data ) ) {
			return false;
		}
		return ! empty( $webinar_data->wi_page_builder_shortcodes_unlocked )
			&& '1' === (string) $webinar_data->wi_page_builder_shortcodes_unlocked;
	}
}

if ( ! function_exists( 'wi_mark_page_builder_shortcodes_unlocked' ) ) {
	/**
	 * @param int $campaign_id Campaign id.
	 * @return bool
	 */
	function wi_mark_page_builder_shortcodes_unlocked( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return false;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! is_object( $webinar_data ) ) {
			return false;
		}
		$webinar_data->wi_page_builder_shortcodes_unlocked = '1';
		update_option( 'webinarignition_campaign_' . $campaign_id, $webinar_data );
		return true;
	}
}

if ( ! function_exists( 'wi_page_builder_build_done' ) ) {
	/**
	 * @param int         $campaign_id  Campaign id.
	 * @param object|null $webinar_data Optional pre-loaded data.
	 * @return bool
	 */
	function wi_page_builder_build_done( $campaign_id, $webinar_data = null ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return false;
		}
		if ( ! $webinar_data || ! is_object( $webinar_data ) ) {
			if ( ! class_exists( 'WebinarignitionManager' ) ) {
				return false;
			}
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		}
		if ( ! is_object( $webinar_data ) ) {
			return false;
		}
		return ! empty( $webinar_data->wi_page_builder_build_done )
			&& '1' === (string) $webinar_data->wi_page_builder_build_done;
	}
}

if ( ! function_exists( 'wi_mark_page_builder_build_done' ) ) {
	/**
	 * @param int $campaign_id Campaign id.
	 * @return bool
	 */
	function wi_mark_page_builder_build_done( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return false;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! is_object( $webinar_data ) ) {
			return false;
		}
		$webinar_data->wi_page_builder_build_done = '1';
		update_option( 'webinarignition_campaign_' . $campaign_id, $webinar_data );
		return true;
	}
}

if ( ! function_exists( 'wi_clear_page_builder_build_done' ) ) {
	/**
	 * @param int $campaign_id Campaign id.
	 * @return bool
	 */
	function wi_clear_page_builder_build_done( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return false;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! is_object( $webinar_data ) ) {
			return false;
		}
		$webinar_data->wi_page_builder_build_done = '0';
		update_option( 'webinarignition_campaign_' . $campaign_id, $webinar_data );
		return true;
	}
}

if ( ! function_exists( 'wi_campaign_page_builder_wizard_complete' ) ) {
	/**
	 * Published registration page linked to a page_builder campaign.
	 *
	 * @param int         $campaign_id  Campaign id.
	 * @param object|null $webinar_data Optional pre-loaded data.
	 * @return bool
	 */
	function wi_campaign_page_builder_wizard_complete( $campaign_id, $webinar_data = null ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return true;
		}
		if ( ! function_exists( 'wi_campaign_uses_page_builder_output_path' )
			|| ! wi_campaign_uses_page_builder_output_path( $campaign_id, $webinar_data ) ) {
			return true;
		}
		if ( ! function_exists( 'wi_page_builder_shortcodes_unlocked' )
			|| ! wi_page_builder_shortcodes_unlocked( $campaign_id, $webinar_data ) ) {
			return false;
		}
		if ( ! function_exists( 'wi_page_builder_build_done' )
			|| ! wi_page_builder_build_done( $campaign_id, $webinar_data ) ) {
			return false;
		}
		$linked_id = function_exists( 'wi_campaign_linked_registration_page_id' )
			? wi_campaign_linked_registration_page_id( $campaign_id, $webinar_data )
			: 0;
		return $linked_id > 0 && 'publish' === get_post_status( $linked_id );
	}
}

if ( ! function_exists( 'wi_page_builder_registration_wizard_pick_campaign_id' ) ) {
	/**
	 * Best page_builder campaign for the registration-page wizard (+ New menu).
	 *
	 * Prefers the newest incomplete wizard; otherwise newest page_builder campaign.
	 *
	 * @return int Campaign id or 0.
	 */
	function wi_page_builder_registration_wizard_pick_campaign_id() {
		global $wpdb;

		if ( ! class_exists( 'WebinarignitionManager' ) ) {
			return 0;
		}

		$table = $wpdb->prefix . 'webinarignition';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( "SELECT ID FROM {$table} ORDER BY ID DESC LIMIT 50", OBJECT );
		if ( empty( $rows ) || ! is_array( $rows ) ) {
			return 0;
		}

		$fallback = 0;
		foreach ( $rows as $row ) {
			$campaign_id = isset( $row->ID ) ? absint( $row->ID ) : 0;
			if ( $campaign_id < 1 ) {
				continue;
			}
			if ( ! function_exists( 'wi_campaign_uses_page_builder_output_path' )
				|| ! wi_campaign_uses_page_builder_output_path( $campaign_id ) ) {
				continue;
			}
			if ( $fallback < 1 ) {
				$fallback = $campaign_id;
			}
			if ( function_exists( 'wi_campaign_page_builder_wizard_complete' )
				&& wi_campaign_page_builder_wizard_complete( $campaign_id ) ) {
				continue;
			}
			return $campaign_id;
		}

		return $fallback;
	}
}

if ( ! function_exists( 'wi_page_builder_registration_wizard_admin_url' ) ) {
	/**
	 * Admin URL for "+ New → Webinar Registration" — always a new WP page (never an existing edit link).
	 *
	 * @return string
	 */
	function wi_page_builder_registration_wizard_admin_url() {
		return admin_url( 'post-new.php?post_type=page&wi_registration_wizard=1' );
	}
}

if ( ! function_exists( 'wi_campaign_pending_page_builder_page_id' ) ) {
	/**
	 * Newest in-progress page_builder draft for a campaign (_wi_pending_page_builder_campaign).
	 *
	 * @param int $campaign_id Campaign id.
	 * @return int Page id or 0.
	 */
	function wi_campaign_pending_page_builder_page_id( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return 0;
		}
		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => array( 'draft', 'pending', 'private', 'publish' ),
				'posts_per_page' => 1,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'meta_key'       => '_wi_pending_page_builder_campaign',
				'meta_value'     => (string) $campaign_id,
				'fields'         => 'ids',
			)
		);
		return ! empty( $pages[0] ) ? absint( $pages[0] ) : 0;
	}
}

if ( ! function_exists( 'wi_page_builder_wizard_entry_url' ) ) {
	/**
	 * @param int $campaign_id Campaign id.
	 * @return string
	 */
	function wi_page_builder_wizard_entry_url( $campaign_id, $surface = 'reg' ) {
		$campaign_id = absint( $campaign_id );
		$surface     = sanitize_key( (string) $surface );
		if ( in_array( $surface, array( 'thankyou', 'ty' ), true ) ) {
			$surface = 'ty';
		} else {
			$surface = 'reg';
		}
		if ( $campaign_id < 1 ) {
			return admin_url( 'post-new.php?post_type=page' );
		}
		if ( 'ty' === $surface ) {
			return admin_url( 'post-new.php?post_type=page&wi_campaign_id=' . $campaign_id . '&wi_surface=ty' );
		}
		$linked_id = function_exists( 'wi_campaign_linked_registration_page_id' )
			? wi_campaign_linked_registration_page_id( $campaign_id )
			: 0;
		if ( $linked_id < 1 && function_exists( 'wi_campaign_pending_page_builder_page_id' ) ) {
			$linked_id = wi_campaign_pending_page_builder_page_id( $campaign_id );
		}
		if ( $linked_id > 0 ) {
			$edit = get_edit_post_link( $linked_id, 'raw' );
			if ( is_string( $edit ) && '' !== $edit ) {
				return $edit;
			}
		}
		return admin_url( 'post-new.php?post_type=page&wi_campaign_id=' . $campaign_id );
	}
}

if ( ! function_exists( 'wi_page_builder_suggested_registration_page_title' ) ) {
	/**
	 * Suggested WP page title for AI page_builder registration wizard (post-new prefill).
	 *
	 * @param int         $campaign_id  Campaign id.
	 * @param object|null $webinar_data Optional pre-loaded data.
	 * @return string Empty when not applicable.
	 */
	function wi_page_builder_suggested_registration_page_title( $campaign_id, $webinar_data = null ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return '';
		}
		if ( ! $webinar_data || ! is_object( $webinar_data ) ) {
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		}
		if ( ! is_object( $webinar_data ) ) {
			return '';
		}
		$created_by = isset( $webinar_data->webinar_created_by ) ? strtolower( (string) $webinar_data->webinar_created_by ) : '';
		if ( 'ai' !== $created_by ) {
			return '';
		}
		if ( ! function_exists( 'wi_campaign_uses_page_builder_output_path' )
			|| ! wi_campaign_uses_page_builder_output_path( $campaign_id, $webinar_data ) ) {
			return '';
		}
		return function_exists( 'wi_builder_panel_suggested_page_title' )
			? wi_builder_panel_suggested_page_title( $campaign_id, $webinar_data )
			: '';
	}
}

