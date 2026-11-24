<?php
/**
 * Thank-you page resolution, GB canonical routing, and funnel redirect guards.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


if ( ! function_exists( 'wi_get_campaign_registration_page_id' ) ) {
	/**
	 * Default registration page ID for a campaign.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return int
	 */
	function wi_get_campaign_registration_page_id( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return 0;
		}
		if ( function_exists( 'wi_get_default_registration_page_id_for_campaign' ) ) {
			return (int) wi_get_default_registration_page_id_for_campaign( $campaign_id );
		}
		return 0;
	}
}

if ( ! function_exists( 'wi_is_valid_campaign_page_id' ) ) {
	/**
	 * True when the page exists and is linked to the campaign (meta or campaign option).
	 *
	 * @param int $post_id      Page ID.
	 * @param int $campaign_id  Campaign id.
	 * @return bool
	 */
	function wi_is_valid_campaign_page_id( $post_id, $campaign_id ) {
		$post_id     = (int) $post_id;
		$campaign_id = (int) $campaign_id;
		if ( $post_id <= 0 || $campaign_id <= 0 || 'page' !== get_post_type( $post_id ) ) {
			return false;
		}
		$meta_cid = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
		if ( $meta_cid <= 0 ) {
			$meta_cid = (int) get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true );
		}
		if ( $meta_cid === $campaign_id ) {
			return true;
		}
		if ( ! class_exists( 'WebinarignitionManager' ) ) {
			return false;
		}
		$wd = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( empty( $wd ) || ! is_object( $wd ) ) {
			return false;
		}
		if ( ! empty( $wd->custom_thankyou_page ) && (int) $wd->custom_thankyou_page === $post_id ) {
			return true;
		}
		if ( function_exists( 'wi_post_is_wi_registration_page' ) && wi_post_is_wi_registration_page( $post_id, $wd ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_find_thankyou_page_candidates_for_campaign' ) ) {
	/**
	 * Candidate thank-you page IDs for a campaign (linked slot + dedicated TY meta).
	 *
	 * @param int $campaign_id Campaign id.
	 * @return int[] Unique post IDs, best first.
	 */
	function wi_find_thankyou_page_candidates_for_campaign( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		$found       = array();
		if ( $campaign_id <= 0 ) {
			return $found;
		}
		$data = get_option( 'webinarignition_campaign_' . $campaign_id );
		if ( is_object( $data ) && ! empty( $data->custom_thankyou_page ) ) {
			$slot = (int) $data->custom_thankyou_page;
			if ( $slot > 0 && 'page' === get_post_type( $slot ) ) {
				$found[] = $slot;
			}
		}
		$query = new WP_Query(
			array(
				'post_type'              => 'page',
				'post_status'            => array( 'publish', 'draft', 'private' ),
				'posts_per_page'         => 20,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'meta_query'             => array(
					'relation' => 'AND',
					array(
						'key'   => 'webinarignition_thank_you_page',
						'value' => array( 'yes', '1', 1 ),
					),
					array(
						'key'   => 'webinarignitionx_webinar_id',
						'value' => (string) $campaign_id,
					),
				),
			)
		);
		foreach ( (array) $query->posts as $pid ) {
			$pid = (int) $pid;
			if ( $pid > 0 ) {
				$found[] = $pid;
			}
		}
		return array_values( array_unique( array_filter( array_map( 'absint', $found ) ) ) );
	}
}

if ( ! function_exists( 'wi_audit_campaign_page_links' ) ) {
	/**
	 * Lightweight audit of TY vs registration linkage for a campaign.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return array<string,mixed>
	 */
	function wi_audit_campaign_page_links( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		$report      = array(
			'campaign_id'        => $campaign_id,
			'custom_thankyou'    => 0,
			'registration_id'    => 0,
			'candidates'         => array(),
			'resolved_ty'        => 0,
			'ty_equals_reg'      => false,
			'needs_repair'       => false,
		);
		if ( $campaign_id <= 0 || ! class_exists( 'WebinarignitionManager' ) ) {
			return $report;
		}
		$wd = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( empty( $wd ) || ! is_object( $wd ) ) {
			return $report;
		}
		$report['custom_thankyou'] = ! empty( $wd->custom_thankyou_page ) ? (int) $wd->custom_thankyou_page : 0;
		$report['registration_id'] = wi_get_campaign_registration_page_id( $campaign_id );
		$report['candidates']      = wi_find_thankyou_page_candidates_for_campaign( $campaign_id );
		$report['resolved_ty']     = (int) wi_resolve_campaign_thankyou_page_id( $wd );
		$reg                       = (int) $report['registration_id'];
		$ty                        = (int) $report['resolved_ty'];
		$report['ty_equals_reg']   = ( $reg > 0 && $ty > 0 && $reg === $ty );
		$report['needs_repair']    = ( function_exists( 'wi_is_gb' ) && wi_is_gb( $campaign_id ) && ( $ty <= 0 || $report['ty_equals_reg'] ) && empty( $report['custom_thankyou'] ) );
		return $report;
	}
}

if ( ! function_exists( 'wi_ensure_gb_campaign_thankyou_page_linked' ) ) {
	/**
	 * Ensure GB campaign has custom_thankyou_page pointing at a dedicated TY page.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return int Linked TY page ID or 0.
	 */
	function wi_ensure_gb_campaign_thankyou_page_linked( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 || ! function_exists( 'wi_is_gb' ) || ! wi_is_gb( $campaign_id ) ) {
			return 0;
		}
		if ( ! class_exists( 'WebinarignitionManager' ) ) {
			return 0;
		}
		$wd = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( empty( $wd ) || ! is_object( $wd ) ) {
			return 0;
		}
		$existing = ! empty( $wd->custom_thankyou_page ) ? (int) $wd->custom_thankyou_page : 0;
		if ( $existing > 0 && 'page' === get_post_type( $existing ) ) {
			return $existing;
		}
		$candidates = wi_find_thankyou_page_candidates_for_campaign( $campaign_id );
		$reg_id     = wi_get_campaign_registration_page_id( $campaign_id );
		$ty_id      = 0;
		foreach ( $candidates as $pid ) {
			if ( $reg_id > 0 && (int) $pid === $reg_id ) {
				continue;
			}
			$ty_id = (int) $pid;
			break;
		}
		if ( $ty_id <= 0 ) {
			return 0;
		}
		$option_key = 'webinarignition_campaign_' . $campaign_id;
		$stored     = get_option( $option_key );
		if ( is_object( $stored ) ) {
			$stored->custom_thankyou_page = (string) $ty_id;
			update_option( $option_key, $stored );
		}
		update_post_meta( $ty_id, 'webinarignitionx_webinar_id', $campaign_id );
		return $ty_id;
	}
}

if ( ! function_exists( 'wi_repair_campaign_page_links_after_clone' ) ) {
	/**
	 * After clone: classify TY pages, create/link GB thank-you when missing.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return int Resolved TY page ID after repair.
	 */
	function wi_repair_campaign_page_links_after_clone( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return 0;
		}
		if ( function_exists( 'wi_auto_classify_thank_you_pages' ) ) {
			wi_auto_classify_thank_you_pages( $campaign_id );
		}
		if ( function_exists( 'wi_is_gb' ) && wi_is_gb( $campaign_id ) ) {
			$audit = wi_audit_campaign_page_links( $campaign_id );
			if ( ! empty( $audit['needs_repair'] ) ) {
				wi_ensure_gb_campaign_thankyou_page_linked( $campaign_id );
			}
		}
		if ( ! class_exists( 'WebinarignitionManager' ) ) {
			return 0;
		}
		$wd = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( empty( $wd ) || ! is_object( $wd ) ) {
			return 0;
		}
		return (int) wi_resolve_campaign_thankyou_page_id( $wd );
	}
}


if ( ! function_exists( 'wi_ty_page_id_is_forbidden_thankyou_slot' ) ) {
	/**
	 * Closed, live-over, registration, or live room page must not serve as thank-you.
	 *
	 * @param int    $post_id      Page ID.
	 * @param object $webinar_data Campaign object.
	 * @return bool
	 */
	function wi_ty_page_id_is_forbidden_thankyou_slot( $post_id, $webinar_data ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 || empty( $webinar_data ) || ! is_object( $webinar_data ) ) {
			return true;
		}
		if ( 'page' !== get_post_type( $post_id ) ) {
			return true;
		}
		if ( ! empty( $webinar_data->custom_closed_page ) && (int) $webinar_data->custom_closed_page === $post_id ) {
			return true;
		}
		if ( 'yes' === (string) get_post_meta( $post_id, 'webinarignition_live_over_closed_page', true ) ) {
			return true;
		}
		$campaign_id = ! empty( $webinar_data->id ) ? (int) $webinar_data->id : 0;
		if ( $campaign_id > 0 ) {
			$reg_id = wi_get_campaign_registration_page_id( $campaign_id );
			if ( $reg_id > 0 && $post_id === $reg_id ) {
				return true;
			}
			if ( ! empty( $webinar_data->custom_webinar_page ) && (int) $webinar_data->custom_webinar_page === $post_id ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_page_is_campaign_registration_slot' ) ) {
	/**
	 * True when a page is a registration slot for the campaign (must not serve as custom TY).
	 *
	 * @param int         $post_id      Page ID.
	 * @param int         $campaign_id  Campaign id.
	 * @param object|null $webinar_data Campaign object.
	 * @return bool
	 */
	function wi_page_is_campaign_registration_slot( $post_id, $campaign_id, $webinar_data = null ) {
		$post_id     = (int) $post_id;
		$campaign_id = (int) $campaign_id;
		if ( $post_id <= 0 || $campaign_id <= 0 ) {
			return false;
		}
		if ( null === $webinar_data && class_exists( 'WebinarignitionManager' ) ) {
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		}
		if ( function_exists( 'wi_campaign_registration_linked_page_ids' ) && is_object( $webinar_data ) ) {
			if ( in_array( $post_id, wi_campaign_registration_linked_page_ids( $webinar_data ), true ) ) {
				return true;
			}
		}
		if ( function_exists( 'wi_post_is_wi_registration_page' ) && is_object( $webinar_data ) && wi_post_is_wi_registration_page( $post_id, $webinar_data ) ) {
			return true;
		}
		if ( function_exists( 'wi_ty_page_id_is_forbidden_thankyou_slot' ) && is_object( $webinar_data ) && wi_ty_page_id_is_forbidden_thankyou_slot( $post_id, $webinar_data ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_custom_thankyou_page_needs_countdown_validation' ) ) {
	/**
	 * True when custom TY save should require ty_countdown for this campaign (not reg / non-TY pages).
	 *
	 * @param int         $post_id      Page ID.
	 * @param int         $campaign_id  Campaign id.
	 * @param object|null $webinar_data Campaign object.
	 * @return bool
	 */
	function wi_custom_thankyou_page_needs_countdown_validation( $post_id, $campaign_id, $webinar_data = null ) {
		$post_id     = (int) $post_id;
		$campaign_id = (int) $campaign_id;
		if ( $post_id <= 0 || $campaign_id <= 0 ) {
			return false;
		}
		if ( function_exists( 'wi_page_is_campaign_registration_slot' ) && wi_page_is_campaign_registration_slot( $post_id, $campaign_id, $webinar_data ) ) {
			return false;
		}
		$meta_cid = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
		if ( $meta_cid <= 0 ) {
			$meta_cid = (int) get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true );
		}
		if ( get_post_meta( $post_id, 'webinarignition_thank_you_page', true ) && $meta_cid === $campaign_id ) {
			return true;
		}
		if ( function_exists( 'wi_sc_bulk_detect_link_page_type' ) && 'thankyou' === wi_sc_bulk_detect_link_page_type( $post_id, $campaign_id ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_get_campaign_default_hc_thankyou_page_id' ) ) {
	/**
	 * Existing HardCoded (hc engine) thank-you page for a campaign.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return int Page ID or 0.
	 */
	function wi_get_campaign_default_hc_thankyou_page_id( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return 0;
		}
		$reg_id = function_exists( 'wi_get_campaign_registration_page_id' ) ? (int) wi_get_campaign_registration_page_id( $campaign_id ) : 0;
		$room_id = 0;
		if ( class_exists( 'WebinarignitionManager' ) ) {
			$wd = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
			if ( is_object( $wd ) && ! empty( $wd->custom_webinar_page ) ) {
				$room_id = (int) $wd->custom_webinar_page;
			}
		}
		$query = new WP_Query(
			array(
				'post_type'              => 'page',
				'post_status'            => array( 'publish', 'draft', 'private' ),
				'posts_per_page'         => 20,
				'orderby'                => 'date',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'meta_query'             => array(
					'relation' => 'AND',
					array(
						'key'   => 'webinarignition_thank_you_page',
						'value' => array( 'yes', '1', 1 ),
					),
					array(
						'key'   => 'webinarignitionx_webinar_id',
						'value' => (string) $campaign_id,
					),
				),
			)
		);
		$fallback = 0;
		foreach ( (array) $query->posts as $pid ) {
			$pid = (int) $pid;
			if ( $pid <= 0 || ( $reg_id > 0 && $pid === $reg_id ) || ( $room_id > 0 && $pid === $room_id ) ) {
				continue;
			}
			if ( 'yes' === (string) get_post_meta( $pid, 'webinarignition_live_over_closed_page', true ) ) {
				continue;
			}
			$mode = function_exists( 'wi_get_page_mode_for_post' ) ? wi_get_page_mode_for_post( $pid, $campaign_id ) : '';
			if ( 'gb_high_capacity' === $mode ) {
				continue;
			}
			if ( function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( $pid ) ) {
				return $pid;
			}
			if ( in_array( $mode, array( 'legacy', 'hc_sc_custom', 'gutenberg', '' ), true ) ) {
				if ( 0 === $fallback ) {
					$fallback = $pid;
				}
			}
		}
		if ( $fallback > 0 ) {
			return $fallback;
		}
		$broad_query = new WP_Query(
			array(
				'post_type'              => 'page',
				'post_status'            => array( 'publish', 'draft', 'private' ),
				'posts_per_page'         => 30,
				'orderby'                => 'date',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'meta_query'             => array(
					array(
						'key'   => 'webinarignitionx_webinar_id',
						'value' => (string) $campaign_id,
					),
				),
			)
		);
		$_wi_hc_wd = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id ) : null;
		$_wi_hc_closed = ( is_object( $_wi_hc_wd ) && ! empty( $_wi_hc_wd->custom_closed_page ) ) ? (int) $_wi_hc_wd->custom_closed_page : 0;
		foreach ( (array) $broad_query->posts as $pid ) {
			$pid = (int) $pid;
			if ( $pid <= 0 || ( $reg_id > 0 && $pid === $reg_id ) || ( $room_id > 0 && $pid === $room_id ) ) {
				continue;
			}
			if ( $_wi_hc_closed > 0 && $pid === $_wi_hc_closed ) {
				continue;
			}
			if ( 'yes' === (string) get_post_meta( $pid, 'webinarignition_live_over_closed_page', true ) ) {
				continue;
			}
			$mode = function_exists( 'wi_get_page_mode_for_post' ) ? wi_get_page_mode_for_post( $pid, $campaign_id ) : '';
			if ( in_array( $mode, array( 'gb_high_capacity', 'gb_sc_custom' ), true ) ) {
				continue;
			}
			return $pid;
		}
		return 0;
	}
}

if ( ! function_exists( 'wi_get_campaign_default_thankyou_page_id' ) ) {
	/**
	 * Engine-aware default thank-you page (HC existing TY vs GB auto TY).
	 *
	 * @param int $campaign_id Campaign id.
	 * @return int Page ID or 0.
	 */
	function wi_get_campaign_default_thankyou_page_id( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return 0;
		}
		if ( function_exists( 'wi_campaign_is_hc' ) && wi_campaign_is_hc( $campaign_id ) ) {
			return (int) wi_get_campaign_default_hc_thankyou_page_id( $campaign_id );
		}
		if ( function_exists( 'wi_is_gb' ) && wi_is_gb( $campaign_id ) && function_exists( 'wi_get_campaign_default_gb_thankyou_page_id' ) ) {
			return (int) wi_get_campaign_default_gb_thankyou_page_id( $campaign_id );
		}
		$hc = (int) wi_get_campaign_default_hc_thankyou_page_id( $campaign_id );
		if ( $hc > 0 ) {
			return $hc;
		}
		if ( function_exists( 'wi_get_campaign_default_gb_thankyou_page_id' ) ) {
			return (int) wi_get_campaign_default_gb_thankyou_page_id( $campaign_id );
		}
		return 0;
	}
}

if ( ! function_exists( 'wi_ty_campaign_uses_explicit_custom_thankyou_page' ) ) {
	/**
	 * True when custom_thankyou_page is an intentional override (not auto/default HC or GB TY).
	 *
	 * @param object $webinar_data Campaign object.
	 * @return bool
	 */
	function wi_ty_campaign_uses_explicit_custom_thankyou_page( $webinar_data ) {
		if ( empty( $webinar_data ) || ! is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
			return false;
		}
		$campaign_id = (int) $webinar_data->id;
		$slot        = ! empty( $webinar_data->custom_thankyou_page ) ? (int) $webinar_data->custom_thankyou_page : 0;
		if ( $slot <= 0 || 'page' !== get_post_type( $slot ) ) {
			return false;
		}
		if ( wi_ty_page_id_is_forbidden_thankyou_slot( $slot, $webinar_data ) ) {
			return false;
		}
		$default_ty = (int) wi_get_campaign_default_thankyou_page_id( $campaign_id );
		if ( $default_ty > 0 && $slot === $default_ty ) {
			return false;
		}
		if ( function_exists( 'wi_custom_thankyou_page_has_working_ty_countdown_shortcode' )
			&& wi_custom_thankyou_page_has_working_ty_countdown_shortcode( $slot, $campaign_id, $webinar_data ) ) {
			return true;
		}
		if ( function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( $slot ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_ty_campaign_has_explicit_custom_thankyou_page_for_url' ) ) {
	/**
	 * True when custom_thankyou_page is an admin-selected override for participant TY URLs.
	 * Does not require ty_countdown shortcode (admin notice handles that separately).
	 *
	 * @param object $webinar_data Campaign object.
	 * @return bool
	 */
	function wi_ty_campaign_has_explicit_custom_thankyou_page_for_url( $webinar_data ) {
		if ( empty( $webinar_data ) || ! is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
			return false;
		}
		$campaign_id = (int) $webinar_data->id;
		$slot        = ! empty( $webinar_data->custom_thankyou_page ) ? (int) $webinar_data->custom_thankyou_page : 0;
		if ( $slot <= 0 || 'page' !== get_post_type( $slot ) ) {
			return false;
		}
		if ( wi_ty_page_id_is_forbidden_thankyou_slot( $slot, $webinar_data ) ) {
			return false;
		}
		$default_ty = (int) wi_get_campaign_default_thankyou_page_id( $campaign_id );
		if ( $default_ty > 0 && $slot === $default_ty ) {
			return false;
		}
		return true;
	}
}

if ( ! function_exists( 'wi_page_id_is_registration_surface' ) ) {
	/**
	 * True when a page ID is a registration surface — never a valid thank-you redirect target.
	 *
	 * @param int    $post_id      Page ID.
	 * @param object $webinar_data Campaign object.
	 * @return bool
	 */
	function wi_page_id_is_registration_surface( $post_id, $webinar_data ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 || empty( $webinar_data ) || ! is_object( $webinar_data ) ) {
			return false;
		}
		if ( function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( $post_id ) ) {
			return false;
		}
		$campaign_id = (int) $webinar_data->id;
		if ( function_exists( 'wi_get_campaign_registration_page_id' ) ) {
			$reg_id = (int) wi_get_campaign_registration_page_id( $campaign_id );
			if ( $reg_id > 0 && $post_id === $reg_id ) {
				return true;
			}
		}
		if ( function_exists( 'wi_campaign_registration_linked_page_ids' ) ) {
			$linked = wi_campaign_registration_linked_page_ids( $webinar_data );
			if ( is_array( $linked ) ) {
				foreach ( $linked as $linked_id ) {
					if ( (int) $linked_id === $post_id ) {
						return true;
					}
				}
			}
		}
		if ( function_exists( 'wi_post_is_wi_registration_page' ) && wi_post_is_wi_registration_page( $post_id, $webinar_data ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_ty_log_registration_surface_guard' ) ) {
	/**
	 * @param string $context     Log context.
	 * @param int    $post_id     Rejected page ID.
	 * @param int    $campaign_id Campaign id.
	 * @return void
	 */
	function wi_ty_log_registration_surface_guard( $context, $post_id, $campaign_id ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && function_exists( 'error_log' ) ) {
			error_log(
				sprintf(
					'WebinarIgnition TY guard (%s): page %d is registration surface for campaign %d — funnel TY used instead.',
					(string) $context,
					(int) $post_id,
					(int) $campaign_id
				)
			);
		}
	}
}

if ( ! function_exists( 'wi_resolve_campaign_thankyou_page_id' ) ) {
	/**
	 * Canonical thank-you page ID for a campaign (GB: never registration when another candidate exists).
	 *
	 * @param object $webinar_data Campaign object.
	 * @return int Post ID or 0.
	 */
	function wi_resolve_campaign_thankyou_page_id( $webinar_data ) {
				if ( empty( $webinar_data ) || ! is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
			return 0;
		}
		$campaign_id = (int) $webinar_data->id;
		// Gespeicherte Registrierungsseite, nicht die ausgelieferte: hier geht es um Identität
		// („diese Seite ist die Anmeldung, also nie die Danke-Seite"), und ein Ersatz für ein
		// fehlendes Formular darf diese Frage nicht verschieben (Scheibe B, 2026-11-11).
		$reg_id      = function_exists( 'wi_get_default_registration_page_id_for_campaign' )
			? (int) wi_get_default_registration_page_id_for_campaign( $campaign_id, false )
			: (int) wi_get_campaign_registration_page_id( $campaign_id );
		$default_ty  = function_exists( 'wi_get_campaign_default_thankyou_page_id' )
			? (int) wi_get_campaign_default_thankyou_page_id( $campaign_id )
			: 0;
		// #A1470: a candidate a participant cannot open must not become the thank-you page. This resolver
		// only ever checked post type and role, never status or visibility — so a draft/private page won
		// here and WP handed out its `?page_id=N` form, which answers 404 for the registrant. Same gate
		// the registration resolvers already carry (#A1401 / #A1420 / #A1428).
		$wi_ty_reachable = static function ( $candidate_id ) {
			return function_exists( 'wi_room_base_url_for_page_id' )
				? '' !== wi_room_base_url_for_page_id( $candidate_id )
				: (int) $candidate_id > 0;
		};
		$slot        = ! empty( $webinar_data->custom_thankyou_page ) ? (int) $webinar_data->custom_thankyou_page : 0;
		if ( $slot > 0 && wi_ty_page_id_is_forbidden_thankyou_slot( $slot, $webinar_data ) ) {
			$slot = 0;
		}
		if ( $slot > 0 && ! $wi_ty_reachable( $slot ) ) {
			$slot = 0;
		}
		if ( $slot > 0 && 'page' === get_post_type( $slot ) && wi_ty_campaign_has_explicit_custom_thankyou_page_for_url( $webinar_data ) ) {
			if ( ! wi_page_id_is_registration_surface( $slot, $webinar_data ) ) {
				return $slot;
			}
			wi_ty_log_registration_surface_guard( 'resolve_ty_page_id_slot', $slot, $campaign_id );
		}
		if ( $default_ty > 0 && ! $wi_ty_reachable( $default_ty ) ) {
			$default_ty = 0;
		}
		if ( $default_ty > 0 && 'page' === get_post_type( $default_ty ) && ! wi_ty_page_id_is_forbidden_thankyou_slot( $default_ty, $webinar_data ) ) {
			if ( ! wi_page_id_is_registration_surface( $default_ty, $webinar_data ) ) {
				return $default_ty;
			}
			wi_ty_log_registration_surface_guard( 'resolve_ty_page_id_default', $default_ty, $campaign_id );
		}
		$candidates = wi_find_thankyou_page_candidates_for_campaign( $campaign_id );
		foreach ( $candidates as $pid ) {
			$pid = (int) $pid;
			if ( $pid <= 0 || wi_ty_page_id_is_forbidden_thankyou_slot( $pid, $webinar_data ) ) {
				continue;
			}
			if ( $reg_id > 0 && $pid === (int) $reg_id ) {
				continue;
			}
			if ( ! $wi_ty_reachable( $pid ) ) {
				continue;
			}
			if ( wi_page_id_is_registration_surface( $pid, $webinar_data ) ) {
				continue;
			}
			return $pid;
		}
		// GB: no funnel fallback page id — caller uses webinarignition_get_permalink( thank_you ) when 0.
		if ( function_exists( 'wi_is_gb' ) && wi_is_gb( $campaign_id ) ) {
			return 0;
		}
		// HC: never return registration page as TY; funnel TY on main webinar permalink when no dedicated page.
		if ( $slot > 0 && 'page' === get_post_type( $slot ) && ! wi_ty_page_id_is_forbidden_thankyou_slot( $slot, $webinar_data ) ) {
			if ( ! wi_page_id_is_registration_surface( $slot, $webinar_data ) ) {
				return $slot;
			}
			wi_ty_log_registration_surface_guard( 'resolve_ty_page_id_slot_fallback', $slot, $campaign_id );
		}
		return 0;
	}
}

if ( ! function_exists( 'wi_ty_is_native_render_mode' ) ) {
	/**
	 * Thank-you shell should render via theme/Gutenberg, not legacy CP shell.
	 *
	 * @param string $mode Page mode (_wi_page_mode or shell mode).
	 * @return bool
	 */
	function wi_ty_is_native_render_mode( $mode ) {
		$mode = (string) $mode;
		if ( 'gutenberg' === $mode ) {
			return true;
		}
		return function_exists( 'wi_is_gb_sc_mode' ) && wi_is_gb_sc_mode( $mode );
	}
}

if ( ! function_exists( 'wi_post_is_thankyou_surface' ) ) {
	/**
	 * Current WP page is a thank-you surface for this campaign.
	 *
	 * @param int    $post_id      Page ID.
	 * @param object $webinar_data Webinar data.
	 * @return bool
	 */
	function wi_post_is_thankyou_surface( $post_id, $webinar_data ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 || empty( $webinar_data ) || ! is_object( $webinar_data ) ) {
			return false;
		}
		if ( function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( $post_id ) ) {
			return true;
		}
		if ( ! empty( $webinar_data->custom_closed_page ) && (int) $webinar_data->custom_closed_page === $post_id ) {
			return false;
		}
		if ( 'yes' === (string) get_post_meta( $post_id, 'webinarignition_live_over_closed_page', true ) ) {
			return false;
		}
		if ( ! empty( $webinar_data->custom_thankyou_page ) && (int) $webinar_data->custom_thankyou_page === $post_id
			&& ! wi_ty_page_id_is_forbidden_thankyou_slot( $post_id, $webinar_data ) ) {
			return true;
		}
		if ( function_exists( 'wi_request_is_confirmed_custom_thankyou_page' ) && wi_request_is_confirmed_custom_thankyou_page( $post_id, $webinar_data ) ) {
			return true;
		}
		$resolved = (int) wi_resolve_campaign_thankyou_page_id( $webinar_data );
		if ( $resolved > 0 && $resolved === $post_id ) {
			return true;
		}
		if ( function_exists( 'wi_get_page_mode_for_post' ) && 'gb_sc_custom' === wi_get_page_mode_for_post( $post_id, (int) $webinar_data->id ) ) {
			if ( ! empty( $webinar_data->custom_thankyou_page ) && (int) $webinar_data->custom_thankyou_page === $post_id ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_post_is_linked_thankyou_for_campaign' ) ) {
	/**
	 * True when this page is already the thank-you surface for the campaign (admin hints / unlinked index).
	 *
	 * @param int    $post_id      Page ID.
	 * @param object $webinar_data Campaign object.
	 * @return bool
	 */
	function wi_post_is_linked_thankyou_for_campaign( $post_id, $webinar_data ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 || empty( $webinar_data ) || ! is_object( $webinar_data ) ) {
			return false;
		}
		if ( function_exists( 'wi_post_is_thankyou_surface' ) && wi_post_is_thankyou_surface( $post_id, $webinar_data ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_page_is_expected_secondary_thankyou_for_campaign' ) ) {
	/**
	 * True when a page is a valid TY for the campaign but NOT the active custom_thankyou_page slot.
	 * Host keeps Default + Custom GB TY; only one is active. The other must not read as "unlinked".
	 *
	 * @param int $post_id     Page ID.
	 * @param int $campaign_id Campaign id.
	 * @return bool
	 */
	function wi_page_is_expected_secondary_thankyou_for_campaign( $post_id, $campaign_id ) {
		$post_id     = (int) $post_id;
		$campaign_id = (int) $campaign_id;
		if ( $post_id <= 0 || $campaign_id <= 0 || 'page' !== get_post_type( $post_id ) ) {
			return false;
		}
		if ( ! class_exists( 'WebinarignitionManager' ) ) {
			return false;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( empty( $webinar_data ) || ! is_object( $webinar_data ) ) {
			return false;
		}
		// Active custom slot is covered by wi_post_is_linked_thankyou_for_campaign — only the *other* TY here.
		if ( ! empty( $webinar_data->custom_thankyou_page ) && (int) $webinar_data->custom_thankyou_page === $post_id ) {
			return false;
		}
		// Forbidden slots (closed/reg/room/live-over) and registration surfaces are never a TY.
		if ( wi_ty_page_id_is_forbidden_thankyou_slot( $post_id, $webinar_data ) ) {
			return false;
		}
		if ( function_exists( 'wi_page_id_is_registration_surface' ) && wi_page_id_is_registration_surface( $post_id, $webinar_data ) ) {
			return false;
		}
		// Dedicated TY page meta bound to this exact campaign.
		$meta_cid = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
		if ( get_post_meta( $post_id, 'webinarignition_thank_you_page', true ) && $meta_cid === $campaign_id ) {
			return true;
		}
		// GB custom TY carrying a working ty_countdown shortcode for this campaign.
		if ( function_exists( 'wi_custom_thankyou_page_has_working_ty_countdown_shortcode' )
			&& wi_custom_thankyou_page_has_working_ty_countdown_shortcode( $post_id, $campaign_id, $webinar_data ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_get_campaign_default_gb_thankyou_page_id' ) ) {
	/**
	 * Auto-created GB thank-you page (webinarignition_thank_you_page meta), not a custom SC slot.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return int Page ID or 0.
	 */
	function wi_get_campaign_default_gb_thankyou_page_id( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return 0;
		}
		$reg_id = function_exists( 'wi_get_campaign_registration_page_id' ) ? (int) wi_get_campaign_registration_page_id( $campaign_id ) : 0;
		$query  = new WP_Query(
			array(
				'post_type'              => 'page',
				'post_status'            => array( 'publish', 'draft', 'private' ),
				'posts_per_page'         => 20,
				'orderby'                => 'date',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'meta_query'             => array(
					'relation' => 'AND',
					array(
						'key'   => 'webinarignition_thank_you_page',
						'value' => array( 'yes', '1', 1 ),
					),
					array(
						'key'   => 'webinarignitionx_webinar_id',
						'value' => (string) $campaign_id,
					),
				),
			)
		);
		$fallback      = 0;
		$fallback_sc   = 0;
		foreach ( (array) $query->posts as $pid ) {
			$pid = (int) $pid;
			if ( $pid <= 0 || ( $reg_id > 0 && $pid === $reg_id ) ) {
				continue;
			}
			if ( ! function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) ) {
				if ( 0 === $fallback ) {
					$fallback = $pid;
				}
				continue;
			}
			if ( ! wi_is_wi_dedicated_thank_you_wp_page( $pid ) ) {
				continue;
			}
			$mode = function_exists( 'wi_get_page_mode_for_post' ) ? wi_get_page_mode_for_post( $pid, $campaign_id ) : '';
			if ( function_exists( 'wi_is_gb_sc_mode' ) && wi_is_gb_sc_mode( $mode ) ) {
				if ( $fallback_sc <= 0 ) {
					$fallback_sc = $pid;
				}
				continue;
			}
			return $pid;
		}
		return $fallback_sc > 0 ? $fallback_sc : $fallback;
	}
}

if ( ! function_exists( 'wi_request_is_ty_dashboard_preview' ) ) {
	/**
	 * Admin/dashboard TY preview request (not a live participant confirmed hit).
	 *
	 * @return bool
	 */
	function wi_request_is_ty_dashboard_preview() {
		if ( function_exists( 'wi_request_live_webinar_query_flags_active' ) && wi_request_live_webinar_query_flags_active() ) {
			return false;
		}
		if ( isset( $_GET['replay'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}
		if ( isset( $_GET['webinar'] ) && ! isset( $_GET['thankyou'] ) && ! isset( $_GET['confirmed'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}
		if ( isset( $_GET['lid'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$lid = trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( '' !== $lid && 0 === strcasecmp( $lid, '[lead_id]' ) ) {
				$_wi_ty_prev_post_id = (int) get_queried_object_id();
				if ( function_exists( 'wi_user_can_bypass_wi_funnel_guest_redirects' ) && wi_user_can_bypass_wi_funnel_guest_redirects( $_wi_ty_prev_post_id ) ) {
					return true;
				}
			}
		}
		if ( isset( $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$post_id = (int) get_queried_object_id();
			if ( ! function_exists( 'wi_participant_request_is_host_preview' ) || ! wi_participant_request_is_host_preview( $post_id ) ) {
				return false;
			}
			if ( isset( $_GET['thankyou'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				return true;
			}
			if ( $post_id > 0 && function_exists( 'wi_ty_post_is_admin_preview_surface' ) && wi_ty_post_is_admin_preview_surface( $post_id ) > 0 ) {
				return true;
			}
			if ( $post_id > 0 && class_exists( 'WebinarignitionManager' ) ) {
				$cid = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
				if ( $cid <= 0 && function_exists( 'wi_ty_resolve_campaign_id_for_post' ) ) {
					$cid = wi_ty_resolve_campaign_id_for_post( $post_id );
				}
				if ( $cid > 0 ) {
					$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $cid );
					if ( is_object( $webinar_data ) && function_exists( 'wi_post_is_thankyou_surface' ) && wi_post_is_thankyou_surface( $post_id, $webinar_data ) ) {
						return true;
					}
				}
			}
			return false;
		}
		$preview_auto_thankyou = sanitize_text_field( filter_input( INPUT_GET, 'preview_auto_thankyou' ) );
		if ( '' !== $preview_auto_thankyou ) {
			return function_exists( 'wi_participant_request_is_host_preview' ) && wi_participant_request_is_host_preview( (int) get_queried_object_id() );
		}
		return false;
	}
}

if ( ! function_exists( 'wi_ty_should_bypass_funnel_redirect' ) ) {
	/**
	 * Do not strip preview or redirect guests away from TY surfaces.
	 *
	 * @param int    $post_id      Current page ID.
	 * @param object $webinar_data Webinar data.
	 * @return bool
	 */
	function wi_ty_should_bypass_funnel_redirect( $post_id, $webinar_data ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 || empty( $webinar_data ) || ! is_object( $webinar_data ) ) {
			return false;
		}
		if ( ! wi_post_is_thankyou_surface( $post_id, $webinar_data ) ) {
			return false;
		}
		if ( wi_request_is_ty_dashboard_preview() ) {
			return true;
		}
		if ( function_exists( 'wi_ty_is_confirmed_request' ) && wi_ty_is_confirmed_request() ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_ty_should_render_native_gb_page' ) ) {
	/**
	 * GB campaigns with a dedicated TY page should use theme/native Gutenberg, not wi_render_thankyou shell.
	 *
	 * @param int         $webinar_id   Campaign id.
	 * @param object|null $webinar_data Optional webinar object.
	 * @return bool
	 */
	function wi_ty_should_render_native_gb_page( $webinar_id, $webinar_data = null ) {
		$webinar_id = (int) $webinar_id;
		if ( $webinar_id <= 0 || ! function_exists( 'wi_is_gb' ) || ! wi_is_gb( $webinar_id ) ) {
			return false;
		}
		if ( null === $webinar_data && class_exists( 'WebinarignitionManager' ) ) {
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		}
		if ( empty( $webinar_data ) || ! is_object( $webinar_data ) ) {
			return false;
		}
		$ty_id  = (int) wi_resolve_campaign_thankyou_page_id( $webinar_data );
		$reg_id = wi_get_campaign_registration_page_id( $webinar_id );
		if ( $ty_id <= 0 ) {
			return false;
		}
		if ( $reg_id > 0 && $ty_id === $reg_id ) {
			return false;
		}
		return true;
	}
}


if ( ! function_exists( 'wi_ty_request_is_builder_surface' ) ) {
	/**
	 * True while a page builder loads this page inside its own editor iframe.
	 *
	 * 2026-10-21 (Michael, OptimizePress): the TY redirects below moved the designer request
	 * (`?post_type=page&op3editor=1`) to `?preview=true&lid=[lead_id]`, so OptimizePress reported
	 * "Designer frame not loaded in designer mode" and the builder stayed blue. A builder request
	 * is never a participant request: no redirect may touch it.
	 *
	 * @return bool
	 */
	function wi_ty_request_is_builder_surface() {
		// The flag alone is a query string, not a login (2026-11-16, E6.3/E6.10): a surface only
		// counts as a builder surface for the user who may edit the page on screen.
		if ( ! function_exists( 'webinarignition_is_builder_editor_request' ) || ! webinarignition_is_builder_editor_request() ) {
			return false;
		}
		return function_exists( 'wi_user_can_bypass_wi_funnel_guest_redirects' )
			&& wi_user_can_bypass_wi_funnel_guest_redirects( (int) get_queried_object_id() );
	}
}

if ( ! function_exists( 'wi_ty_redirect_to_canonical_page_if_needed' ) ) {
	/**
	 * Redirect confirmed/preview TY requests to the canonical TY permalink when on registration URL.
	 *
	 * @param object $webinar_data Webinar data.
	 * @param int    $webinar_id   Campaign id.
	 * @return void
	 */
	function wi_ty_redirect_to_canonical_page_if_needed( $webinar_data, $webinar_id ) {
		// A page builder editor request is never redirected (2026-10-21, OptimizePress).
		if ( wi_ty_request_is_builder_surface() ) {
			return;
		}
				if ( empty( $webinar_data ) || ! is_object( $webinar_data ) || (int) $webinar_id <= 0 ) {
			return;
		}
		if ( ! is_singular( 'page' ) ) {
			return;
		}
		if ( class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_url_is_preview_page() && ! wi_request_is_ty_dashboard_preview() ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id <= 0 ) {
			return;
		}
		$ty_id = (int) wi_resolve_campaign_thankyou_page_id( $webinar_data );
		if ( $ty_id <= 0 || $ty_id === $post_id ) {
			return;
		}
		if ( wi_post_is_thankyou_surface( $post_id, $webinar_data ) ) {
			return;
		}
		if (
			function_exists( 'wi_ty_post_is_admin_preview_surface' )
			&& function_exists( 'wi_is_gb' )
			&& wi_is_gb( (int) $webinar_id )
			&& function_exists( 'wi_request_is_ty_dashboard_preview' )
			&& wi_request_is_ty_dashboard_preview()
		) {
			$preview_cid = (int) wi_ty_post_is_admin_preview_surface( $post_id );
			if ( $preview_cid > 0 && $preview_cid === (int) $webinar_id ) {
				return;
			}
		}
		$should = wi_ty_is_confirmed_request()
			|| wi_request_is_ty_dashboard_preview()
			|| ( function_exists( 'wi_ty_should_render_native_gb_page' ) && wi_ty_should_render_native_gb_page( $webinar_id, $webinar_data ) );
		if ( ! $should ) {
			return;
		}
		if ( ! function_exists( 'webinarignition_get_thankyou_confirmed_url' ) ) {
			return;
		}
		$lid = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === trim( $lid ) && wi_request_is_ty_dashboard_preview() ) {
			$lid = '[lead_id]';
		}
		$target = webinarignition_get_thankyou_confirmed_url( $webinar_data, $lid );
		if ( '' === (string) $target ) {
			$target = get_permalink( $ty_id );
			if ( $target && ( wi_ty_is_confirmed_request() || isset( $_GET['confirmed'] ) || isset( $_GET['thankyou'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$target = add_query_arg(
					array(
						'confirmed' => '',
						'lid'       => $lid,
						'code'      => isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['code'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
						'webinar'   => isset( $_GET['webinar'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['webinar'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					),
					$target
				);
			} elseif ( $target && wi_request_is_ty_dashboard_preview() ) {
				$target = add_query_arg( array( 'preview' => 'true', 'lid' => $lid ), $target );
			}
		}
		if ( '' === (string) $target || ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$_wi_req_path = untrailingslashit( (string) wp_parse_url( home_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) );
		$_wi_can_path = untrailingslashit( (string) wp_parse_url( $target, PHP_URL_PATH ) );
		if ( $_wi_req_path !== '' && $_wi_can_path !== '' && $_wi_req_path !== $_wi_can_path ) {
			// Through the one funnel: a host who edits this page keeps it (E6.4).
			if ( function_exists( 'wi_ty_safe_redirect_if_different' ) ) {
				wi_ty_safe_redirect_if_different( $target );
				return;
			}
			wp_safe_redirect( $target );
			exit;
		}
	}
}

if ( ! function_exists( 'wi_ty_post_is_admin_preview_surface' ) ) {
	/**
	 * Page has a TY countdown shortcode for a campaign (editor preview / view link).
	 *
	 * @param int $post_id Page ID.
	 * @return int Campaign id or 0.
	 */
	function wi_ty_post_is_admin_preview_surface( $post_id ) {
		$post_id = is_object( $post_id ) ? ( isset( $post_id->ID ) ? (int) $post_id->ID : 0 ) : (int) $post_id;
		if ( $post_id <= 0 ) {
			return 0;
		}
		// #A1133 P1: memo per post_id (page_link / dropdown fan-out).
		static $memo = array();
		if ( array_key_exists( $post_id, $memo ) ) {
			return (int) $memo[ $post_id ];
		}
		if ( 'page' !== get_post_type( $post_id ) ) {
			$memo[ $post_id ] = 0;
			return 0;
		}
		$candidate_cids = array();
		$meta_cid       = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
		if ( $meta_cid > 0 ) {
			$candidate_cids[] = $meta_cid;
		}
		if ( function_exists( 'wi_ty_resolve_campaign_id_for_post' ) ) {
			$resolved_cid = (int) wi_ty_resolve_campaign_id_for_post( $post_id );
			if ( $resolved_cid > 0 ) {
				$candidate_cids[] = $resolved_cid;
			}
		}
		if ( function_exists( 'wi_ty_resolve_campaign_ids_from_page' ) ) {
			foreach ( wi_ty_resolve_campaign_ids_from_page( $post_id ) as $sc_cid ) {
				$sc_cid = (int) $sc_cid;
				if ( $sc_cid > 0 ) {
					$candidate_cids[] = $sc_cid;
				}
			}
		}
		$candidate_cids = array_values( array_unique( array_filter( array_map( 'absint', $candidate_cids ) ) ) );
		foreach ( $candidate_cids as $cid ) {
			if ( function_exists( 'wi_is_gb' ) && ! wi_is_gb( $cid ) ) {
				continue;
			}
			if ( function_exists( 'wi_custom_thankyou_page_has_working_ty_countdown_shortcode' )
				&& wi_custom_thankyou_page_has_working_ty_countdown_shortcode( $post_id, $cid ) ) {
				$memo[ $post_id ] = $cid;
				return $cid;
			}
		}
		$memo[ $post_id ] = 0;
		return 0;
	}
}


if ( ! function_exists( 'wi_ty_admin_is_auto_mode' ) ) {
	/**
	 * True when admin should treat TY as auto/default (not an explicit custom override).
	 *
	 * @param object|null $webinar_data Campaign object.
	 * @return bool
	 */
	function wi_ty_admin_is_auto_mode( $webinar_data ) {
		if ( empty( $webinar_data ) || ! is_object( $webinar_data ) ) {
			return true;
		}
		if ( function_exists( 'wi_ty_campaign_uses_explicit_custom_thankyou_page' ) ) {
			return ! wi_ty_campaign_uses_explicit_custom_thankyou_page( $webinar_data );
		}
		return empty( $webinar_data->custom_thankyou_page );
	}
}

if ( ! function_exists( 'wi_get_admin_thankyou_dropdown_pages' ) ) {
	/**
	 * Admin TY dropdown page list for GB campaigns (auto default + custom SC pages).
	 *
	 * @param int         $campaign_id   Campaign id.
	 * @param object|null $webinar_data  Campaign object.
	 * @param array       $all_wp_pages  page_id => array( label, url ) from tab9.
	 * @return array{default_page_id:int,default_preview_url:string,is_auto_mode:bool,pages:array<int,array{label:string,url:string,has_sc:string}>}
	 */
	function wi_get_admin_thankyou_dropdown_pages( $campaign_id, $webinar_data = null, $all_wp_pages = array() ) {
		$campaign_id = (int) $campaign_id;
		$result      = array(
			'default_page_id'     => 0,
			'default_preview_url' => '',
			'is_auto_mode'        => true,
			'pages'               => array(),
		);
		if ( $campaign_id <= 0 ) {
			return $result;
		}
		if ( null === $webinar_data && class_exists( 'WebinarignitionManager' ) ) {
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		}
		$default_id = function_exists( 'wi_get_campaign_default_thankyou_page_id' )
			? (int) wi_get_campaign_default_thankyou_page_id( $campaign_id )
			: 0;
		$result['default_page_id'] = $default_id;
		if ( $default_id > 0 && function_exists( 'wi_ty_admin_dashboard_preview_url' ) ) {
			$result['default_preview_url'] = wi_ty_admin_dashboard_preview_url( $default_id );
		}
		$result['is_auto_mode'] = function_exists( 'wi_ty_admin_is_auto_mode' )
			? wi_ty_admin_is_auto_mode( $webinar_data )
			: true;

		$reg_ids   = ( is_object( $webinar_data ) && function_exists( 'wi_campaign_registration_linked_page_ids' ) )
			? wi_campaign_registration_linked_page_ids( $webinar_data )
			: array();
		$linked_ty = ( is_object( $webinar_data ) && ! empty( $webinar_data->custom_thankyou_page ) )
			? (int) $webinar_data->custom_thankyou_page
			: 0;

		$candidate_ids = array();
		if ( function_exists( 'wi_find_thankyou_page_candidates_for_campaign' ) ) {
			foreach ( wi_find_thankyou_page_candidates_for_campaign( $campaign_id ) as $pid ) {
				$candidate_ids[] = (int) $pid;
			}
		}
		if ( is_array( $all_wp_pages ) ) {
			foreach ( $all_wp_pages as $page_id => $item ) {
				$page_id = (int) $page_id;
				if ( $page_id <= 0 ) {
					continue;
				}
				if ( function_exists( 'wi_custom_thankyou_page_has_working_ty_countdown_shortcode' )
					&& wi_custom_thankyou_page_has_working_ty_countdown_shortcode( $page_id, $campaign_id, $webinar_data ) ) {
					$candidate_ids[] = $page_id;
				}
			}
		}
		if ( $linked_ty > 0 ) {
			$candidate_ids[] = $linked_ty;
		}
		$candidate_ids = array_values( array_unique( array_filter( array_map( 'absint', $candidate_ids ) ) ) );

		foreach ( $candidate_ids as $pid ) {
			if ( $pid <= 0 ) {
				continue;
			}
			if ( ! empty( $reg_ids ) && in_array( $pid, $reg_ids, true ) ) {
				continue;
			}
			if ( 'yes' === (string) get_post_meta( $pid, 'webinarignition_live_over_closed_page', true ) ) {
				continue;
			}
			if ( $default_id > 0 && $pid === $default_id ) {
				continue;
			}
			$post = get_post( $pid );
			if ( ! $post || 'page' !== get_post_type( $pid ) ) {
				continue;
			}
			$url = get_permalink( $pid );
			$has_sc = function_exists( 'wi_custom_thankyou_page_has_working_ty_countdown_shortcode' )
				? wi_custom_thankyou_page_has_working_ty_countdown_shortcode( $pid, $campaign_id, $webinar_data )
				: true;
			$result['pages'][ $pid ] = array(
				'label'  => $post->post_title,
				'url'    => $url ? $url : '',
				'has_sc' => $has_sc ? '1' : '0',
			);
		}

		return $result;
	}
}

if ( ! function_exists( 'wi_ty_admin_dashboard_preview_url' ) ) {
	/**
	 * Canonical admin/dashboard TY preview URL (GB TY page).
	 * Includes thankyou so host preview opens the thank-you surface (not Reg).
	 * Matches wi_admin_safe_preview_url usage in wi-admin-zero-tech (thankyou + preview + lid).
	 *
	 * @param int $page_id Page ID.
	 * @return string
	 */
	function wi_ty_admin_dashboard_preview_url( $page_id ) {
		$page_id = (int) $page_id;
		if ( $page_id <= 0 ) {
			return '';
		}
		static $wi_ty_resolving_permalink = false;
		if ( $wi_ty_resolving_permalink ) {
			return '';
		}
		$wi_ty_resolving_permalink = true;
		$permalink = get_permalink( $page_id );
		$wi_ty_resolving_permalink = false;
		if ( ! $permalink ) {
			return '';
		}
		return add_query_arg(
			array(
				'thankyou' => '',
				'preview'  => 'true',
				'lid'      => '[lead_id]',
			),
			$permalink
		);
	}
}

if ( ! function_exists( 'wi_ty_append_preview_params_to_admin_view_link' ) ) {
	/**
	 * Block editor "View page" / permalink: add TY dashboard preview query args.
	 *
	 * @param string $permalink Page URL.
	 * @param int    $post_id   Page id.
	 * @return string
	 */
	function wi_ty_append_preview_params_to_admin_view_link( $permalink, $post_id ) {
		$post_id = is_object( $post_id ) ? ( isset( $post_id->ID ) ? (int) $post_id->ID : 0 ) : (int) $post_id;
		if ( $post_id <= 0 ) {
			return $permalink;
		}
		$is_editor_context = is_admin();
		if ( ! $is_editor_context && defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			$is_editor_context = true;
		}
		if ( ! $is_editor_context ) {
			return $permalink;
		}
		if ( ! function_exists( 'wi_ty_post_is_admin_preview_surface' ) || wi_ty_post_is_admin_preview_surface( $post_id ) <= 0 ) {
			return $permalink;
		}
		// Ensure thankyou+preview+lid even when preview was already appended without thankyou.
		$args = array(
			'thankyou' => '',
			'preview'  => 'true',
			'lid'      => '[lead_id]',
		);
		return add_query_arg( $args, $permalink );
	}
}
add_filter( 'page_link', 'wi_ty_append_preview_params_to_admin_view_link', 21, 2 );
add_filter( 'post_type_link', 'wi_ty_append_preview_params_to_admin_view_link', 21, 2 );

if ( ! function_exists( 'wi_ty_redirect_instant_lead_to_live_room_if_needed' ) ) {
	/**
	 * Instant evergreen TY fallback: send attendee to live room (GB + legacy TY surfaces).
	 */
	function wi_ty_redirect_instant_lead_to_live_room_if_needed() {
		// A page builder editor request is never redirected (2026-10-21, OptimizePress).
		if ( wi_ty_request_is_builder_surface() ) {
			return;
		}
		if ( is_admin() || ! function_exists( 'wi_ty_is_confirmed_request' ) || ! wi_ty_is_confirmed_request() ) {
			return;
		}
		if ( class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_url_is_preview_page() ) {
			return;
		}
		if ( isset( $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( function_exists( 'wi_request_live_webinar_query_flags_active' ) && wi_request_live_webinar_query_flags_active() ) {
			return;
		}
		$lid = isset( $_GET['lid'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $lid || 0 === strcasecmp( $lid, '[lead_id]' ) ) {
			return;
		}
		$webinar_data = get_query_var( 'webinar_data' );
		if ( empty( $webinar_data ) || ! is_object( $webinar_data ) ) {
			$webinar_id = (int) get_query_var( 'webinarignition_webinar_id' );
			if ( $webinar_id <= 0 && class_exists( 'WebinarignitionManager' ) && is_singular( 'page' ) ) {
				$post_id = (int) get_queried_object_id();
				if ( $post_id > 0 && function_exists( 'wi_sc_resolve_campaign_id_from_page' ) ) {
					$webinar_id = (int) wi_sc_resolve_campaign_id_from_page( $post_id );
				}
				if ( $webinar_id <= 0 && $post_id > 0 && function_exists( 'wi_ty_resolve_campaign_ids_from_page' ) ) {
					$_wi_ty_cids = wi_ty_resolve_campaign_ids_from_page( $post_id );
					if ( ! empty( $_wi_ty_cids ) ) {
						$webinar_id = (int) $_wi_ty_cids[0];
					}
				}
			}
			if ( $webinar_id > 0 && class_exists( 'WebinarignitionManager' ) ) {
				$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
			}
		}
		if ( empty( $webinar_data ) || ! is_object( $webinar_data ) || ! function_exists( 'webinarignition_is_auto' ) || ! webinarignition_is_auto( $webinar_data ) ) {
			return;
		}
		if ( ! function_exists( 'webinarignition_get_lead_info' ) && ! function_exists( 'wi_resolve_participant_lead' ) ) {
			return;
		}
		// Hash-gate: $lid is the request ?lid; the guarded resolver blocks numeric ids (host preview exempt).
		$lead = function_exists( 'wi_resolve_participant_lead' )
			? wi_resolve_participant_lead( $lid, $webinar_data, false )
			: webinarignition_get_lead_info( $lid, $webinar_data, false );
		if ( ( ! is_object( $lead ) || ! isset( $lead->trk8 ) || 'yes' !== (string) $lead->trk8 ) && function_exists( 'wi_lead_lookup_campaign_by_lid' ) ) {
			$wi_lid_campaign = wi_lead_lookup_campaign_by_lid( $lid );
			if ( is_object( $wi_lid_campaign ) && ! empty( $wi_lid_campaign->is_auto ) && is_object( $wi_lid_campaign->lead ) && isset( $wi_lid_campaign->lead->trk8 ) && 'yes' === (string) $wi_lid_campaign->lead->trk8 && is_object( $wi_lid_campaign->webinar_data ) ) {
				$lead         = $wi_lid_campaign->lead;
				$webinar_data = $wi_lid_campaign->webinar_data;
			}
		}
		if ( ! is_object( $lead ) || ! isset( $lead->trk8 ) || 'yes' !== (string) $lead->trk8 ) {
			return;
		}
		$room = function_exists( 'wi_url_live_join' ) ? wi_url_live_join( $webinar_data, $lid, 'live' ) : '';
		if ( '' === $room ) {
			return;
		}
		if ( function_exists( 'wi_ty_request_is_on_live_join_url' ) && wi_ty_request_is_on_live_join_url( $webinar_data, $lid, $room ) ) {
			return;
		}
		// Own exception for the host: the room jump is a participant step, and a host who opens
		// this page stays on it (G6). The notice names the reason.
		if ( function_exists( 'wi_user_can_bypass_wi_funnel_guest_redirects' ) && wi_user_can_bypass_wi_funnel_guest_redirects( (int) get_queried_object_id() ) ) {
			if ( function_exists( 'wi_ty_suppressed_redirect' ) ) {
				wi_ty_suppressed_redirect( $room, 'master_switch_live' );
			}
			return;
		}
		wp_safe_redirect( $room );
		exit;
	}
}
add_action( 'template_redirect', 'wi_ty_redirect_instant_lead_to_live_room_if_needed', 5 );

if ( ! function_exists( 'wi_ty_should_block_live_room_redirect' ) ) {
	/**
	 * Block confirmed TY → live-room redirect for dashboard preview / placeholder lid only.
	 *
	 * @return bool
	 */
	function wi_ty_should_block_live_room_redirect() {
		if ( function_exists( 'wi_request_is_ty_dashboard_preview' ) && wi_request_is_ty_dashboard_preview() ) {
			return true;
		}
		if ( isset( $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}
		if ( class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_url_is_preview_page() ) {
			return true;
		}
		$lid = isset( $_GET['lid'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $lid && 0 === strcasecmp( $lid, '[lead_id]' ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_maybe_redirect_live_join_to_canonical_room_base' ) ) {
	/**
	 * GB layout / alt registration URLs: send ?live&webinar&lid joins to the canonical room base with args intact.
	 *
	 * @return void
	 */
	function wi_maybe_redirect_live_join_to_canonical_room_base() {
		if ( is_admin() ) {
			return;
		}
		if ( ! function_exists( 'wi_request_live_webinar_query_flags_active' ) || ! wi_request_live_webinar_query_flags_active() ) {
			return;
		}
		if ( isset( $_GET['confirmed'] ) || isset( $_GET['thankyou'] ) ) {
			return;
		}
		$lid = isset( $_GET['lid'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $lid ) {
			return;
		}
		if ( function_exists( 'wi_participant_lid_is_placeholder' ) && wi_participant_lid_is_placeholder( $lid ) ) {
			return;
		}
		$post_id = function_exists( 'wi_resolve_live_join_flow_post_id' ) ? (int) wi_resolve_live_join_flow_post_id() : (int) get_queried_object_id();
		if ( $post_id < 1 ) {
			return;
		}
		$campaign_id = 0;
		if ( function_exists( 'wi_sc_resolve_campaign_id_from_page' ) ) {
			$campaign_id = (int) wi_sc_resolve_campaign_id_from_page( $post_id );
		}
		if ( $campaign_id < 1 && function_exists( 'wi_lookup_campaign_id_for_registration_page' ) ) {
			$campaign_id = (int) wi_lookup_campaign_id_for_registration_page( $post_id );
		}
		if ( $campaign_id < 1 ) {
			$campaign_id = absint( get_post_meta( $post_id, 'webinarignitionx_webinar_id', true ) );
		}
		if ( $campaign_id < 1 && function_exists( 'wi_get_gb_modern_room_edit_page_campaign_id' ) ) {
			$campaign_id = (int) wi_get_gb_modern_room_edit_page_campaign_id( $post_id );
		}
		// #Join-WiId-Vorrang (Tobias 2026-10-29, measured): this function used to take the campaign
		// ONLY from the page and silently dropped an explicit ?wi_id. A participant link that named
		// campaign #10 but landed on the page of #77 was therefore rebuilt as "wi_id=77 + the lead
		// hash of #10" — a pair that cannot resolve, so the room turned into the sign-up form.
		// The explicit id in the URL is the participant's truth: it wins over the page, and when it
		// names a campaign that was taken over by an import, the successor wins (one truth: the
		// import memory in inc/wi-hc-import-redirects.php).
		$wi_req_campaign = function_exists( 'wi_request_explicit_campaign_id_from_query' )
			? (int) wi_request_explicit_campaign_id_from_query()
			: 0;
		if ( $wi_req_campaign > 0 && $wi_req_campaign !== $campaign_id ) {
			$wi_req_target = function_exists( 'wi_hc_import_successor' ) ? (int) wi_hc_import_successor( $wi_req_campaign ) : 0;
			$wi_req_use    = ( $wi_req_target > 0 ) ? $wi_req_target : $wi_req_campaign;
			if ( class_exists( 'WebinarignitionManager' ) && is_object( WebinarignitionManager::webinarignition_get_webinar_data( $wi_req_use ) ) ) {
				$campaign_id = $wi_req_use;
			}
		}
		if ( $campaign_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! is_object( $webinar_data ) ) {
			return;
		}
		$watch_type = 'live';
		// wi_request_surface_state_from_query() knows both writings: clean ?wi_state=replay
		// and legacy ?replay / ?watch_type=replay.
		if (
			isset( $_GET['replay'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			|| ( isset( $_GET['watch_type'] ) && 'replay' === sanitize_text_field( wp_unslash( (string) $_GET['watch_type'] ) ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			|| ( function_exists( 'wi_request_surface_state_from_query' ) && 'replay' === wi_request_surface_state_from_query() )
		) {
			$watch_type = 'replay';
		}
		if ( ! function_exists( 'wi_ty_build_live_join_url' ) ) {
			return;
		}
		$target = wi_ty_build_live_join_url( $webinar_data, $lid, $watch_type );
		if ( '' === (string) $target ) {
			return;
		}
		if ( 'replay' !== $watch_type && false === stripos( (string) $target, 'live=' ) ) {
			$target = add_query_arg(
				array(
					'live'       => '1',
					'webinar'    => '1',
					'watch_type' => 'live',
				),
				$target
			);
		} elseif ( 'replay' === $watch_type && false === stripos( (string) $target, 'replay' ) ) {
			$target = add_query_arg(
				array(
					'replay'  => '',
					'webinar' => '',
				),
				$target
			);
		}
		if ( function_exists( 'wi_ty_request_is_on_live_join_url' ) && wi_ty_request_is_on_live_join_url( $webinar_data, $lid, $target ) ) {
			return;
		}
		if ( function_exists( 'wi_ty_safe_redirect_if_different' ) ) {
			wi_ty_safe_redirect_if_different( $target );
		}
	}
}
add_action( 'template_redirect', 'wi_maybe_redirect_live_join_to_canonical_room_base', -3 );

if ( ! function_exists( 'wi_ty_redirect_confirmed_to_live_room_if_master_live' ) ) {
	/**
	 * One-time webinars: Master Switch live — send confirmed TY hits into the room (page load).
	 */
	function wi_ty_redirect_confirmed_to_live_room_if_master_live() {
		// A page builder editor request is never redirected (2026-10-21, OptimizePress).
		if ( wi_ty_request_is_builder_surface() ) {
			return;
		}
		if ( is_admin() || ! function_exists( 'wi_ty_is_confirmed_request' ) || ! wi_ty_is_confirmed_request() ) {
			return;
		}
		if ( function_exists( 'wi_ty_should_block_live_room_redirect' ) && wi_ty_should_block_live_room_redirect() ) {
			return;
		}
		if ( function_exists( 'wi_request_live_webinar_query_flags_active' ) && wi_request_live_webinar_query_flags_active() ) {
			return;
		}
		$email = null;
		if ( ! empty( $_GET['email'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$email = sanitize_email( wp_unslash( $_GET['email'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		} elseif ( ! empty( $_GET['mail'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$email = sanitize_email( wp_unslash( $_GET['mail'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		} elseif ( ! empty( $_GET['e'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$email = sanitize_email( wp_unslash( $_GET['e'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		if ( ! empty( $email ) ) {
			return;
		}
		$lid = isset( $_GET['lid'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $lid || 0 === strcasecmp( $lid, '[lead_id]' ) ) {
			return;
		}
		$webinar_data = get_query_var( 'webinar_data' );
		if ( empty( $webinar_data ) || ! is_object( $webinar_data ) ) {
			$webinar_id = (int) get_query_var( 'webinarignition_webinar_id' );
			if ( $webinar_id <= 0 ) {
				$webinar_id = (int) get_query_var( 'webinar_id' );
			}
			if ( $webinar_id <= 0 ) {
				$webinar_id = (int) get_query_var( 'wi_webinar_id' );
			}
			if ( $webinar_id <= 0 && class_exists( 'WebinarignitionManager' ) && is_singular( 'page' ) ) {
				$post_id = (int) get_queried_object_id();
				if ( $post_id > 0 && function_exists( 'wi_sc_resolve_campaign_id_from_page' ) ) {
					$webinar_id = (int) wi_sc_resolve_campaign_id_from_page( $post_id );
				}
				if ( $webinar_id <= 0 && $post_id > 0 && function_exists( 'wi_ty_resolve_campaign_ids_from_page' ) ) {
					$_wi_ty_cids = wi_ty_resolve_campaign_ids_from_page( $post_id );
					if ( ! empty( $_wi_ty_cids ) ) {
						$webinar_id = (int) $_wi_ty_cids[0];
					}
				}
			}
			if ( $webinar_id > 0 && class_exists( 'WebinarignitionManager' ) ) {
				$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
			}
		}
		if ( empty( $webinar_data ) || ! is_object( $webinar_data ) ) {
			return;
		}
		if ( ! function_exists( 'webinarignition_is_auto' ) || webinarignition_is_auto( $webinar_data ) ) {
			return;
		}
		if ( ! isset( $webinar_data->webinar_switch ) || 'live' !== (string) $webinar_data->webinar_switch ) {
			return;
		}
		$room = function_exists( 'wi_url_live_join' )
			? wi_url_live_join( $webinar_data, $lid, 'live' )
			: ( function_exists( 'wi_ty_build_live_join_url' ) ? wi_ty_build_live_join_url( $webinar_data, $lid, 'live' ) : '' );
		if ( '' === $room ) {
			return;
		}
		$_wi_ty_skip_room = function_exists( 'wi_request_live_webinar_query_flags_active' ) && wi_request_live_webinar_query_flags_active();
		if ( ! $_wi_ty_skip_room && function_exists( 'wi_ty_request_is_on_live_join_url' ) ) {
			$_wi_ty_skip_room = wi_ty_request_is_on_live_join_url( $webinar_data, $lid, $room );
		}
		if ( ! $_wi_ty_skip_room && function_exists( 'wi_ty_current_request_url' ) ) {
			$_wi_ty_req = wi_ty_current_request_url();
			if ( untrailingslashit( (string) $room ) === $_wi_ty_req ) {
				$_wi_ty_skip_room = true;
			}
		}
		if ( ! $_wi_ty_skip_room ) {
			// The room redirect replaces the TY shell, so the lead-confirmed marking (and, for
			// WP2Leads-mapped campaigns, the deferred signup mail) that thankyou_cp.php would have
			// fired must run here — the legacy shell never renders on this path.
			if ( function_exists( 'wi_mark_lead_confirmed_once' ) ) {
				wi_mark_lead_confirmed_once( $webinar_data );
			}
			if ( function_exists( 'wi_ty_safe_redirect_if_different' ) ) {
				wi_ty_safe_redirect_if_different( $room );
			}
		}
	}
}
add_action( 'template_redirect', 'wi_ty_redirect_confirmed_to_live_room_if_master_live', 6 );

// The editor detour to `?preview=true&lid=[lead_id]` is gone (2026-11-16, E6.5 / step 30).
// A host who opens the page he edits stays on it: no intermediate preview hop, no placeholder
// lid in the editor path. What a participant sees is unchanged.

if ( ! function_exists( 'wi_ty_redirect_to_admin_custom_thankyou_if_needed' ) ) {
	/**
	 * Redirect confirmed/preview hits away from WI auto-TY or registration when custom_thankyou_page is set.
	 *
	 * @param object $webinar_data Webinar data.
	 * @param int    $webinar_id   Campaign id.
	 * @return void
	 */
	function wi_ty_redirect_to_admin_custom_thankyou_if_needed( $webinar_data, $webinar_id ) {
		// A page builder editor request is never redirected (2026-10-21, OptimizePress).
		if ( wi_ty_request_is_builder_surface() ) {
			return;
		}
				if ( empty( $webinar_data ) || ! is_object( $webinar_data ) || (int) $webinar_id <= 0 ) {
			return;
		}
		$custom = ! empty( $webinar_data->custom_thankyou_page ) ? (int) $webinar_data->custom_thankyou_page : 0;
		if ( $custom <= 0 || 'page' !== get_post_type( $custom ) ) {
			return;
		}
		if ( ! is_singular( 'page' ) ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id <= 0 ) {
			return;
		}
		$resolved_ty = (int) wi_resolve_campaign_thankyou_page_id( $webinar_data );
		if ( $resolved_ty > 0 && $post_id === $resolved_ty ) {
			return;
		}
		if ( function_exists( 'wi_request_is_ty_dashboard_preview' ) && wi_request_is_ty_dashboard_preview()
			&& wi_ty_page_id_is_forbidden_thankyou_slot( $post_id, $webinar_data )
			&& $resolved_ty > 0 && function_exists( 'wi_ty_admin_dashboard_preview_url' ) ) {
			$target = wi_ty_admin_dashboard_preview_url( $resolved_ty );
			if ( '' !== (string) $target ) {
				// Through the one funnel: a host who edits this page keeps it (E6.4).
				if ( function_exists( 'wi_ty_safe_redirect_if_different' ) ) {
					wi_ty_safe_redirect_if_different( $target );
					return;
				}
				wp_safe_redirect( $target );
				exit;
			}
		}
		if ( $post_id === $custom ) {
			return;
		}
		if ( function_exists( 'wi_request_live_webinar_query_flags_active' ) && wi_request_live_webinar_query_flags_active() ) {
			return;
		}
		if ( isset( $_GET['replay'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( ! empty( $webinar_data->custom_closed_page ) && (int) $post_id === (int) $webinar_data->custom_closed_page && ! wi_request_is_ty_dashboard_preview() ) {
			return;
		}
		if ( class_exists( 'WebinarignitionManager' ) ) {
			$_wi_ty_web_pid = (int) WebinarignitionManager::webinarignition_get_webinar_page_id( $webinar_data, 'webinar' );
			if ( $_wi_ty_web_pid > 0 && $_wi_ty_web_pid === $post_id ) {
				return;
			}
		}
		if (
			function_exists( 'wi_post_is_wi_registration_page' )
			&& wi_post_is_wi_registration_page( $post_id, $webinar_data )
			&& ( ! function_exists( 'wi_ty_is_confirmed_request' ) || ! wi_ty_is_confirmed_request() )
		) {
			return;
		}
		if ( ! function_exists( 'wi_ty_is_confirmed_request' ) && ! function_exists( 'wi_request_is_ty_dashboard_preview' ) ) {
			return;
		}
		$is_ty_hit = ( function_exists( 'wi_ty_is_confirmed_request' ) && wi_ty_is_confirmed_request() )
			|| ( function_exists( 'wi_request_is_ty_dashboard_preview' ) && wi_request_is_ty_dashboard_preview() );
		if ( ! $is_ty_hit ) {
			return;
		}
		if (
			function_exists( 'wi_ty_post_is_admin_preview_surface' )
			&& function_exists( 'wi_is_gb' )
			&& wi_is_gb( (int) $webinar_id )
			&& function_exists( 'wi_request_is_ty_dashboard_preview' )
			&& wi_request_is_ty_dashboard_preview()
		) {
			$preview_cid = (int) wi_ty_post_is_admin_preview_surface( $post_id );
			if ( $preview_cid > 0 && $preview_cid === (int) $webinar_id && (int) $post_id !== (int) $custom ) {
				return;
			}
		}
		if ( function_exists( 'wi_ty_redirect_to_canonical_page_if_needed' ) ) {
			wi_ty_redirect_to_canonical_page_if_needed( $webinar_data, $webinar_id );
		}
		if ( ! function_exists( 'webinarignition_get_thankyou_confirmed_url' ) ) {
			return;
		}
		$lid = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === trim( $lid ) && function_exists( 'wi_request_is_ty_dashboard_preview' ) && wi_request_is_ty_dashboard_preview() ) {
			$lid = '[lead_id]';
		}
		$target = webinarignition_get_thankyou_confirmed_url( $webinar_data, $lid );
		if ( '' === (string) $target ) {
			$target = get_permalink( $custom );
			if ( $target && function_exists( 'wi_request_is_ty_dashboard_preview' ) && wi_request_is_ty_dashboard_preview() ) {
				$target = add_query_arg( array( 'preview' => 'true', 'lid' => $lid ), $target );
			} elseif ( $target && function_exists( 'wi_ty_is_confirmed_request' ) && wi_ty_is_confirmed_request() ) {
				$target = add_query_arg(
					array(
						'confirmed' => '',
						'lid'       => $lid,
						'code'      => isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['code'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
						'webinar'   => isset( $_GET['webinar'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['webinar'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					),
					$target
				);
			}
		}
		if ( '' === (string) $target || ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$_wi_req_path = untrailingslashit( (string) wp_parse_url( home_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) );
		$_wi_can_path = untrailingslashit( (string) wp_parse_url( $target, PHP_URL_PATH ) );
		if ( $_wi_req_path !== '' && $_wi_can_path !== '' && $_wi_req_path !== $_wi_can_path ) {
			// Through the one funnel: a host who edits this page keeps it (E6.4).
			if ( function_exists( 'wi_ty_safe_redirect_if_different' ) ) {
				wi_ty_safe_redirect_if_different( $target );
				return;
			}
			wp_safe_redirect( $target );
			exit;
		}
	}
}

if ( ! function_exists( 'wi_ty_resolve_campaign_ids_from_page' ) ) {
	/**
	 * Campaign ids referenced by TY shortcodes on a page.
	 *
	 * @param int $post_id Page ID.
	 * @return int[]
	 */
	function wi_ty_resolve_campaign_ids_from_page( $post_id ) {
		$post_id = (int) $post_id;
		$found   = array();
		if ( $post_id <= 0 || 'page' !== get_post_type( $post_id ) ) {
			return $found;
		}
		$chunks = array();
		if ( class_exists( 'WebinarIgnition_Theme_Manager' ) && is_callable( array( 'WebinarIgnition_Theme_Manager', 'collect_markup_source_strings' ) ) ) {
			$chunks = WebinarIgnition_Theme_Manager::collect_markup_source_strings( $post_id );
		}
		if ( empty( $chunks ) ) {
			$chunks = array( (string) get_post_field( 'post_content', $post_id ) );
		}
		$has_ty_markup = false;
		foreach ( $chunks as $blob ) {
			if ( ! is_string( $blob ) || '' === $blob ) {
				continue;
			}
			// #Builder-Escape: decode builder-escaped quotes once for this chunk.
			if ( function_exists( 'wi_normalize_shortcode_quotes' ) ) {
				$blob = wi_normalize_shortcode_quotes( $blob );
			}
			if ( preg_match( '/\[\s*webinarignition_ty_[a-z0-9_]+\b/i', $blob ) || preg_match( '/\[\s*webinarignition_ty_all\b/i', $blob ) ) {
				$has_ty_markup = true;
			}
			if ( ! preg_match_all( '/\[\s*wi_webinar_block\b([^\]]+)\]/i', $blob, $all_m ) ) {
				continue;
			}
			foreach ( $all_m[1] as $attr_str ) {
				if ( ! preg_match( '/\bblock=\\\\?["\'](?:ty_)/i', $attr_str ) ) {
					continue;
				}
				$has_ty_markup = true;
				if ( preg_match( '/\bid=\\\\?["\'](\d+)\\\\?["\']/i', $attr_str, $id_m ) ) {
					$cid = (int) $id_m[1];
					if ( $cid > 0 ) {
						$found[] = $cid;
					}
				}
			}
		}
		if ( empty( $found ) && $has_ty_markup ) {
			$meta_cid = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
			if ( $meta_cid <= 0 ) {
				$meta_cid = (int) get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true );
			}
			if ( $meta_cid > 0 ) {
				$found[] = $meta_cid;
			}
		}
		return array_values( array_unique( array_filter( array_map( 'intval', $found ) ) ) );
	}
}

if ( ! function_exists( 'wi_ty_maybe_clear_countdown_notice_on_page_save' ) ) {
	/**
	 * Clear stale custom-TY countdown notice after the linked page is fixed in the editor.
	 *
	 * @param int $post_id Page ID.
	 * @return void
	 */
	function wi_ty_maybe_clear_countdown_notice_on_page_save( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 || 'page' !== get_post_type( $post_id ) ) {
			return;
		}
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_page', $post_id ) ) {
			return;
		}
		if ( ! function_exists( 'wi_ty_resolve_campaign_ids_from_page' ) || ! function_exists( 'wi_custom_thankyou_page_has_working_ty_countdown_shortcode' ) ) {
			return;
		}
		$campaign_ids = wi_ty_resolve_campaign_ids_from_page( $post_id );
		if ( empty( $campaign_ids ) ) {
			return;
		}
		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return;
		}
		foreach ( $campaign_ids as $campaign_id ) {
			$campaign_id = (int) $campaign_id;
			if ( $campaign_id <= 0 ) {
				continue;
			}
			if ( function_exists( 'wi_campaign_is_hc' ) && wi_campaign_is_hc( $campaign_id ) ) {
				continue;
			}
			if ( ! wi_custom_thankyou_page_has_working_ty_countdown_shortcode( $post_id, $campaign_id ) ) {
				continue;
			}
			$tkey = 'wi_notice_custom_ty_no_cd_sc_' . $user_id . '_' . $campaign_id;
			$payload = get_transient( $tkey );
			if ( empty( $payload ) || ! is_array( $payload ) || empty( $payload['invalid_page_id'] ) ) {
				continue;
			}
			if ( (int) $payload['invalid_page_id'] === $post_id ) {
				delete_transient( $tkey );
			}
		}
	}
	wi_register_save_surface( array( 'surfaces' => array( 'funnel', 'ty' ), 'priority' => 35, 'callback' => 'wi_ty_maybe_clear_countdown_notice_on_page_save' ) );
}

if ( ! function_exists( 'wi_ty_maybe_redirect_guest_without_lead' ) ) {
	/**
	 * Custom TY pages (linked custom_thankyou_page or TY meta): guests without lead redirect to registration.
	 *
	 * @return void
	 */
	function wi_ty_maybe_redirect_guest_without_lead() {
		if ( is_admin() || ! is_singular( 'page' ) ) {
			return;
		}
		// A page builder editor frame is never a participant request (2026-11-11, OptimizePress).
		if ( wi_ty_request_is_builder_surface() ) {
			return;
		}
		if ( function_exists( 'wi_request_live_webinar_query_flags_active' ) && wi_request_live_webinar_query_flags_active() ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id <= 0 ) {
			return;
		}
		if ( function_exists( 'wi_participant_request_is_host_preview' ) && wi_participant_request_is_host_preview( $post_id ) ) {
			return;
		}
		$campaign_id = 0;
		if ( function_exists( 'wi_lookup_campaign_id_for_custom_thankyou_page' ) ) {
			$campaign_id = (int) wi_lookup_campaign_id_for_custom_thankyou_page( $post_id );
		}
		$is_ty_surface = $campaign_id > 0;
		if ( ! $is_ty_surface ) {
			$ty_meta = get_post_meta( $post_id, 'webinarignition_thank_you_page', true );
			if ( in_array( (string) $ty_meta, array( 'yes', '1' ), true ) || true === $ty_meta || 1 === $ty_meta ) {
				$is_ty_surface = true;
				$campaign_id   = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
			}
		}
		if ( ! $is_ty_surface && function_exists( 'wi_ty_post_is_admin_preview_surface' ) ) {
			$cid = (int) wi_ty_post_is_admin_preview_surface( $post_id );
			if ( $cid > 0 ) {
				$is_ty_surface = true;
				$campaign_id = $cid;
			}
		}
		if ( ! $is_ty_surface || $campaign_id <= 0 || ! class_exists( 'WebinarignitionManager' ) ) {
			return;
		}
		if ( function_exists( 'wi_send_participant_nocache_headers' ) ) {
			wi_send_participant_nocache_headers();
		} elseif ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! is_object( $webinar_data ) ) {
			return;
		}
		$lead_ready = false;
		if ( function_exists( 'wi_participant_has_valid_access' ) ) {
			$lead_ready = wi_participant_has_valid_access( $campaign_id, $webinar_data, $post_id );
		} else {
			$lid_raw  = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$lid_norm = trim( rawurldecode( $lid_raw ) );
			if ( '' !== $lid_norm && 0 !== strcasecmp( $lid_norm, '[lead_id]' ) ) {
				// Hash-gate: the guarded resolver blocks a numeric ?lid here too.
				$lead = function_exists( 'wi_resolve_participant_lead' )
					? wi_resolve_participant_lead( $lid_raw, $webinar_data, false )
					: ( function_exists( 'webinarignition_get_lead_info' ) ? webinarignition_get_lead_info( $lid_raw, $webinar_data, false ) : null );
				if ( ! empty( $lead ) && is_object( $lead ) ) {
					$lead_ready = true;
				}
			}
			if ( ! $lead_ready && function_exists( 'wi_webinar_cookie_get_participant' ) ) {
				$cp = wi_webinar_cookie_get_participant( $campaign_id );
				if ( ! empty( $cp ) && ! empty( $cp->ID ) ) {
					$lead_ready = true;
				}
			}
		}
		if ( $lead_ready ) {
			return;
		}
		// Soft-Stay: legacy confirmed links with a real (non-placeholder) lid may render TY, not bounce to reg.
		if ( function_exists( 'wi_ty_is_confirmed_request' ) && wi_ty_is_confirmed_request() ) {
			$lid_raw = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( function_exists( 'wi_participant_lid_is_placeholder' ) ) {
				$is_placeholder = wi_participant_lid_is_placeholder( $lid_raw );
			} else {
				$lid_norm       = trim( rawurldecode( (string) $lid_raw ) );
				$is_placeholder = ( '' === $lid_norm || 0 === strcasecmp( $lid_norm, '[lead_id]' ) || '11111' === $lid_norm );
			}
			if ( ! $is_placeholder ) {
				return;
			}
		}
		$reg_url = '';
		if ( function_exists( 'wi_get_campaign_registration_page_id' ) ) {
			$reg_pid = (int) wi_get_campaign_registration_page_id( $campaign_id );
			if ( $reg_pid > 0 ) {
				$reg_url = get_permalink( $reg_pid );
			}
		}
		if ( empty( $reg_url ) ) {
			$reg_url = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'registration' );
		}
		if ( empty( $reg_url ) ) {
			return;
		}
		// The UTM values of this funnel must not be lost on the way to registration: without
		// them the registration page cannot be routed to the visitor's audience, and the lead
		// that follows carries no attribution (see wi_participant_utm_forward_args()).
		$wi_utm_forward = function_exists( 'wi_participant_utm_forward_args' ) ? wi_participant_utm_forward_args() : array();
		if ( ! empty( $wi_utm_forward ) ) {
			$reg_url = add_query_arg( $wi_utm_forward, $reg_url );
		}
		if ( function_exists( 'wi_send_participant_nocache_headers' ) ) {
			wi_send_participant_nocache_headers();
		} elseif ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}
		// Through the one funnel, so the builder guard in wi_ty_safe_redirect_if_different()
		// covers this redirect too (2026-11-11).
		if ( function_exists( 'wi_ty_safe_redirect_if_different' ) ) {
			wi_ty_safe_redirect_if_different( esc_url_raw( $reg_url ) );
			return;
		}
		wp_safe_redirect( esc_url_raw( $reg_url ) );
		exit;
	}
}
add_action( 'template_redirect', 'wi_ty_maybe_redirect_guest_without_lead', 2 );

if ( ! function_exists( 'wi_ty_redirect_participant_away_from_registration' ) ) {
	/**
	 * A participant who opens a live link must never see the registration form.
	 *
	 * Measured 2026-11-14 on Michael / campaign 4 (page 392, mode gb_sc_custom, an OptimizePress
	 * page whose content carries [wi_webinar_block block="reg_optin_section"]): the funnel router
	 * never runs on such a page, so ?live&lid=<own hash> rendered the sign-up form, while the same
	 * link with &webinar rendered the closed page. Holger Scheve (lead 31) was sent back to the
	 * form on 2026-11-10 20:04 and registered a second time with another address (lead 135).
	 *
	 * The rule (Tobias 2026-11-14): a link that carries a hash decides the surface, not the
	 * presence of a query key. The hash counts only inside its own campaign (allow_synthetic
	 * false). A foreign or unknown hash keeps today's behaviour and stays on registration.
	 *
	 * @return void
	 */
	function wi_ty_redirect_participant_away_from_registration() {
		if ( is_admin() || ! is_singular( 'page' ) ) {
			return;
		}
		if ( function_exists( 'wi_request_is_builder_frame' ) && wi_request_is_builder_frame() ) {
			return;
		}
		// Only a live/replay link: a plain registration visit stays untouched.
		$_wi_state_raw = isset( $_GET['wi_state'] ) ? sanitize_key( wp_unslash( (string) $_GET['wi_state'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['live'] ) && 'live' !== $_wi_state_raw && 'replay' !== $_wi_state_raw ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$lid = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $lid || ( function_exists( 'wi_participant_lid_is_placeholder' ) && wi_participant_lid_is_placeholder( $lid ) ) ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id <= 0 ) {
			return;
		}
		// The thank-you page has its own gate and must never be redirected away from.
		if ( function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( $post_id ) ) {
			return;
		}
		$campaign_id = function_exists( 'wi_lookup_campaign_id_for_registration_page' )
			? (int) wi_lookup_campaign_id_for_registration_page( $post_id )
			: 0;
		if ( $campaign_id <= 0 || ! class_exists( 'WebinarignitionManager' ) ) {
			return;
		}
		// This page must be the registration page of that campaign, not its room.
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! is_object( $webinar_data ) ) {
			return;
		}
		$_wi_reg_id = isset( $webinar_data->default_registration_page ) ? absint( $webinar_data->default_registration_page ) : 0;
		if ( $_wi_reg_id > 0 && $_wi_reg_id !== $post_id ) {
			return;
		}
		// Identity: the hash must belong to THIS campaign. Unknown or foreign: registration stays.
		if ( ! function_exists( 'wi_resolve_participant_lead' ) ) {
			return;
		}
		$lead = wi_resolve_participant_lead( $lid, $webinar_data, false );
		if ( ! is_object( $lead ) || empty( $lead->ID ) ) {
			return;
		}
		$target = function_exists( 'wi_url_thankyou_confirmed' ) ? (string) wi_url_thankyou_confirmed( $webinar_data, $lid ) : '';
		if ( '' === $target && function_exists( 'webinarignition_get_thankyou_confirmed_url' ) ) {
			$target = (string) webinarignition_get_thankyou_confirmed_url( $webinar_data, $lid );
		}
		if ( '' === $target ) {
			return;
		}
		if ( function_exists( 'wi_send_participant_nocache_headers' ) ) {
			wi_send_participant_nocache_headers();
		}
		if ( function_exists( 'wi_ty_safe_redirect_if_different' ) ) {
			wi_ty_safe_redirect_if_different( esc_url_raw( $target ) );
			return;
		}
		wp_safe_redirect( esc_url_raw( $target ) );
		exit;
	}
}
add_action( 'template_redirect', 'wi_ty_redirect_participant_away_from_registration', 1 );

if ( ! function_exists( 'wi_ty_held_redirect_events' ) ) {
	/**
	 * Redirects the funnel held back for this host during this request.
	 *
	 * @return array<int,array{target:string,reason:string}>
	 */
	function wi_ty_held_redirect_events() {
		$events = isset( $GLOBALS['wi_ty_held_redirects'] ) && is_array( $GLOBALS['wi_ty_held_redirects'] )
			? $GLOBALS['wi_ty_held_redirects']
			: array();
		$clean  = array();
		foreach ( $events as $event ) {
			if ( ! is_array( $event ) ) {
				continue;
			}
			$clean[] = array(
				'target' => isset( $event['target'] ) ? (string) $event['target'] : '',
				'reason' => isset( $event['reason'] ) ? (string) $event['reason'] : '',
			);
		}
		return $clean;
	}
}

if ( ! function_exists( 'wi_ty_editor_preview_reason_label' ) ) {
	/**
	 * The reason clause per code, built into the notice sentence as %2$s (G6, E6.8).
	 *
	 * @param string $reason Reason code from the funnel.
	 * @return string Translated clause, lower case, no full stop.
	 */
	function wi_ty_editor_preview_reason_label( $reason ) {
		switch ( (string) $reason ) {
			case 'master_switch_live':
				return __( 'your campaign is live', 'webinar-ignition' );
			case 'other_thankyou_page':
				return __( 'your campaign uses a different thank-you page', 'webinar-ignition' );
			case 'room':
				return __( 'the room needs a valid participant link', 'webinar-ignition' );
			case 'page_edited':
			default:
				return __( 'you can edit this page', 'webinar-ignition' );
		}
	}
}

if ( ! function_exists( 'wi_ty_editor_preview_master_switch_state' ) ) {
	/**
	 * Master switch of the campaign behind this page: live, not_live, or unknown.
	 *
	 * @param int $post_id Page id.
	 * @return string
	 */
	function wi_ty_editor_preview_master_switch_state( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return 'unknown';
		}
		$campaign_id = function_exists( 'wi_ty_resolve_campaign_id_for_post' ) ? (int) wi_ty_resolve_campaign_id_for_post( $post_id ) : 0;
		if ( $campaign_id < 1 ) {
			$campaign_id = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
		}
		if ( $campaign_id < 1 ) {
			return 'unknown';
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! is_object( $webinar_data ) || ! isset( $webinar_data->webinar_switch ) ) {
			return 'unknown';
		}
		return 'live' === (string) $webinar_data->webinar_switch ? 'live' : 'not_live';
	}
}

if ( ! function_exists( 'wi_ty_editor_preview_notice_html' ) ) {
	/**
	 * The host notice about a held redirect, or an empty string when nothing was held.
	 *
	 * Fixed top right with inline CSS on purpose: the OptimizePress canvas calls wp_footer()
	 * (blank.php) but has no admin bar, so nothing may depend on admin styles or scripts
	 * (E6.7). Same shape as the FSE text-override banner.
	 *
	 * Three parts, one sentence each: the title, the sentence with the held target path and the
	 * reason clause, and the master switch state underneath. The sentence is built from three
	 * translated pieces (`to %1$s`, the reason clause, the whole sentence) so each language can
	 * order them its own way.
	 *
	 * @return string
	 */
	function wi_ty_editor_preview_notice_html() {
		$events = wi_ty_held_redirect_events();
		if ( empty( $events ) ) {
			return '';
		}
		$last    = end( $events );
		$post_id = (int) get_queried_object_id();
		$switch  = wi_ty_editor_preview_master_switch_state( $post_id );

		$switch_label = 'live' === $switch
			? __( 'Webinar status: live', 'webinar-ignition' )
			: ( 'not_live' === $switch
				? __( 'Webinar status: not live', 'webinar-ignition' )
				: __( 'Webinar status: unknown', 'webinar-ignition' ) );

		// The path, never the whole URL: the host already knows his own domain.
		$path = (string) wp_parse_url( (string) $last['target'], PHP_URL_PATH );
		if ( '' === $path ) {
			$path = '/';
		}
		$path_phrase = sprintf(
			/* translators: %1$s: path of the page the participant redirect would have opened */
			__( 'to "%1$s"', 'webinar-ignition' ),
			$path
		);
		$sentence    = sprintf(
			/* translators: %1$s: target path with preposition ("to /page/"), %2$s: reason clause ("you can edit this page") */
			__( 'Normally the page sends a visitor %1$s, because %2$s. You are viewing this page in preview. Your participants still get the redirect.', 'webinar-ignition' ),
			$path_phrase,
			wi_ty_editor_preview_reason_label( $last['reason'] )
		);

		$css = '.wi-editor-preview-notice{box-sizing:border-box;position:fixed;z-index:99998;top:12px;right:12px;max-width:360px;padding:10px 12px;background:#fcf9e8;border:1px solid #dba617;border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.12);font-size:13px;line-height:1.45;color:#1d2327;text-align:left}'
			. '.wi-editor-preview-notice__title{display:block;margin:0 0 4px;font-size:13px;font-weight:600;color:#1d2327}'
			. '.wi-editor-preview-notice__body,.wi-editor-preview-notice__meta{margin:0;color:#1d2327}'
			. '.wi-editor-preview-notice__meta{margin-top:4px;font-size:12px;opacity:.8;word-break:break-word}';

		$html  = '<style id="wi-editor-preview-notice-css">' . $css . '</style>';
		$html .= '<div id="wi-editor-preview-notice" class="wi-editor-preview-notice" role="status" data-wi-editor-preview-notice="1">';
		$html .= '<strong class="wi-editor-preview-notice__title">' . esc_html__( 'Redirect on hold', 'webinar-ignition' ) . '</strong>';
		$html .= '<p class="wi-editor-preview-notice__body">' . esc_html( $sentence ) . '</p>';
		$html .= '<p class="wi-editor-preview-notice__meta">' . esc_html( $switch_label ) . '</p>';
		$html .= '</div>';
		return $html;
	}
}

if ( ! function_exists( 'wi_ty_render_editor_preview_notice' ) ) {
	/**
	 * Print the notice at wp_footer, for the host only, and only when the funnel held something.
	 *
	 * @return void
	 */
	function wi_ty_render_editor_preview_notice() {
		if ( is_admin() ) {
			return;
		}
		if ( ! function_exists( 'wi_user_can_bypass_wi_funnel_guest_redirects' )
			|| ! wi_user_can_bypass_wi_funnel_guest_redirects( (int) get_queried_object_id() ) ) {
			return;
		}
		$html = wi_ty_editor_preview_notice_html();
		if ( '' !== $html ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped above.
		}
	}
}
add_action( 'wp_footer', 'wi_ty_render_editor_preview_notice', 20 );
