<?php
/**
 * HCR Router — hooks into template_redirect early to set up the new isolated room.
 *
 * Mirrors the gate + query-var logic from wi_hcr_gb_room_early_query_vars
 * but activates ONLY when wi_hcr_resolve_room_version() returns 'new'.
 *
 * @package WebinarIgnition\HCR
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WI_HCR_Router' ) ) {

	class WI_HCR_Router {

		private static $instance = null;
		public static $webinar_data = null;
		public static $webinar_id   = 0;
		public static $post_id      = 0;
		public static $can_control  = false;
		public static $video_mode   = '';
		public static $active       = false;

		public static function instance() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		private function __construct() {
			add_action( 'template_redirect', array( $this, 'maybe_init' ), 4 );
		}

		public function maybe_init() {
			if ( ! is_singular() || ! function_exists( 'wi_get_page_mode_for_post' ) ) {
				return;
			}
			$post_id    = (int) get_the_ID();
			$webinar_id = absint( get_post_meta( $post_id, '_wi_high_capacity_gb_campaign_id', true ) );
			if ( $webinar_id <= 0 || 'gb_high_capacity' !== wi_get_page_mode_for_post( $post_id, $webinar_id ) ) {
				return;
			}
			// Resolver decides: new or legacy.
			if ( 'new' !== wi_hcr_resolve_room_version( $post_id, $webinar_id ) ) {
				return;
			}
			// Only activate on live requests.
			$is_live_request = (
				function_exists( 'wi_request_live_webinar_query_flags_active' ) && wi_request_live_webinar_query_flags_active()
				|| isset( $_GET['preview'] )
			);
			if ( ! $is_live_request ) {
				return;
			}
			if ( ! class_exists( 'WebinarignitionManager' ) ) {
				return;
			}
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
			if ( empty( $webinar_data ) ) {
				return;
			}

			// Access gate (same as legacy router).
			$is_admin  = current_user_can( 'edit_posts' );
			$has_cookie = false;
			if ( ! $is_admin && function_exists( 'wi_webinar_cookie_get_participant' ) ) {
				$cp = wi_webinar_cookie_get_participant( $webinar_id );
				$has_cookie = ! empty( $cp ) && ! empty( $cp->ID );
			}
			$has_lid  = false;
			$lid_raw  = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : '';
			$lid_norm = trim( rawurldecode( $lid_raw ) );
			if ( ! $is_admin && ! $has_cookie ) {
				if ( '' !== $lid_norm && 0 !== strcasecmp( $lid_norm, '[lead_id]' ) ) {
					if ( function_exists( 'wi_resolve_participant_lead' ) ) {
						$lead = wi_resolve_participant_lead( $lid_raw, $webinar_data, true );
					} elseif ( function_exists( 'webinarignition_get_lead_info' ) ) {
						$lead = webinarignition_get_lead_info( $lid_raw, $webinar_data, false );
					} else {
						$lead = null;
					}
					$has_lid = ! empty( $lead ) && is_object( $lead );
				}
			}
			if ( ! $has_lid && '' !== $lid_norm && function_exists( 'wi_qa_lid_hash_is_valid' ) && wi_qa_lid_hash_is_valid( $lid_norm ) && function_exists( 'wi_resolve_participant_lead' ) ) {
				$wi_stub_lead = wi_resolve_participant_lead( $lid_norm, $webinar_data, true );
				$has_lid      = is_object( $wi_stub_lead );
			}
			if ( ! $is_admin && ! $has_cookie && ! $has_lid ) {
				$reg_url = '';
				if ( function_exists( 'wi_get_default_registration_page_id_for_campaign' ) ) {
					$fb_id = wi_get_default_registration_page_id_for_campaign( $webinar_id );
					if ( $fb_id > 0 ) {
						$reg_url = get_permalink( $fb_id );
					}
				}
				if ( empty( $reg_url ) && class_exists( 'WebinarignitionManager' ) ) {
					$reg_url = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'registration' );
				}
				if ( ! empty( $reg_url ) ) {
					wp_safe_redirect( esc_url_raw( $reg_url ) );
					exit;
				}
				return;
			}

			// Preview lid injection.
			if ( isset( $_GET['preview'] ) && ! isset( $_GET['lid'] ) && current_user_can( 'edit_pages' ) ) {
				$preview_lid = function_exists( 'wi_host_preview_lid' ) ? wi_host_preview_lid() : '11111';
				$_GET['lid']        = sanitize_text_field( $preview_lid );
				$_GET['live']       = '1';
				$_GET['webinar']    = '1';
				$_GET['watch_type'] = 'live';
			}

			// Video mode.
			$video_mode = function_exists( 'wi_get_effective_video_integration_for_display' )
				? wi_get_effective_video_integration_for_display( $webinar_data )
				: ( isset( $webinar_data->video_integration ) ? (string) $webinar_data->video_integration : '' );

			// Store for renderer + assets.
			self::$active       = true;
			self::$webinar_data = $webinar_data;
			self::$webinar_id   = $webinar_id;
			self::$post_id      = $post_id;
			self::$can_control  = current_user_can( 'manage_options' ) || current_user_can( 'edit_published_pages' );
			self::$video_mode   = $video_mode;

			set_query_var( 'webinarignition_page', 'webinar' );
			set_query_var( 'webinar_data', $webinar_data );
		}
	}

	WI_HCR_Router::instance();
}
