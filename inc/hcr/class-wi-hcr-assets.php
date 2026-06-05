<?php
/**
 * HCR Assets — registers + enqueues the new isolated HCR CSS/JS.
 * Dequeues the legacy webinar-modern.js stack when the new room is active.
 *
 * @package WebinarIgnition\HCR
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WI_HCR_Assets' ) ) {

	class WI_HCR_Assets {

		private static $instance = null;
		/** Set to true when we've confirmed this is an HCR new-room page. */
		private static $hcr_active = false;

		public static function instance() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		private function __construct() {
			add_action( 'wp_enqueue_scripts', array( $this, 'register' ), 9 );
			add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue' ), 57 );
			add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_legacy' ), 57 );
			add_action( 'wp_enqueue_scripts', array( $this, 'maybe_dequeue_legacy' ), 100 );
		}

		public function register() {
			$url = defined( 'WEBINARIGNITION_URL' ) ? WEBINARIGNITION_URL : '';
			$ver = defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1';

			wp_register_style(
				'webinarignition_hcr_css',
				$url . 'assets/hcr/webinar-hcr.css',
				array(),
				$ver
			);

			wp_register_style(
				'webinarignition_hcr_legacy_css',
				$url . 'assets/hcr/webinar-hcr-legacy.css',
				array(),
				$ver
			);

			// Setup handle: no file, just inline JS. Loads before CTA JS.
			wp_register_script( 'webinarignition_hcr_setup', false, array( 'jquery' ), null, true );

			wp_register_script(
				'webinarignition_hcr_js',
				$url . 'assets/hcr/webinar-hcr.js',
				array( 'jquery' ),
				$ver,
				true
			);
		}

		public function maybe_enqueue() {
			// Resolve whether this is an HCR new-room page.
			// Router $active is set only when access gate passes (valid lid/cookie/admin).
			// Fallback: check post meta directly so CSS/JS load even for unauthenticated users
			// (they still see the shell; the router will redirect them if lid is invalid).
			if ( WI_HCR_Router::$active ) {
				self::$hcr_active = true;
			} elseif ( is_singular() ) {
				$_hcr_assets_post_id = (int) get_the_ID();
				$_hcr_assets_cid     = absint( get_post_meta( $_hcr_assets_post_id, '_wi_high_capacity_gb_campaign_id', true ) );
				if ( $_hcr_assets_cid > 0
					&& function_exists( 'wi_hcr_resolve_room_version' )
					&& 'new' === wi_hcr_resolve_room_version( $_hcr_assets_post_id, $_hcr_assets_cid ) ) {
					self::$hcr_active = true;
				}
			}

			if ( ! self::$hcr_active ) {
				return;
			}

			$webinar_data = WI_HCR_Router::$webinar_data;
			$webinar_id   = WI_HCR_Router::$webinar_id;

			// Fallback when router did not activate (unauthenticated / shortcode-only).
			if ( empty( $webinar_data ) ) {
				if ( ! class_exists( 'WebinarignitionManager' ) ) {
					return;
				}
				$_hcr_assets_post_id = (int) get_the_ID();
				$_hcr_assets_cid     = absint( get_post_meta( $_hcr_assets_post_id, '_wi_high_capacity_gb_campaign_id', true ) );
				if ( $_hcr_assets_cid > 0 ) {
					$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $_hcr_assets_cid );
					$webinar_id   = $_hcr_assets_cid;
				}
			}

			wp_enqueue_style( 'webinarignition_hcr_css' );
			wp_enqueue_script( 'webinarignition_hcr_setup' ); // inline setup, loads first
			wp_enqueue_script( 'socket-io' );
			wp_enqueue_script( 'webinarignition_hcr_js' );
			if ( isset( $webinar_data->webinar_qa ) && 'chat' === trim( (string) $webinar_data->webinar_qa ) ) {
				wp_enqueue_script( 'webinarignition_webinar_shared_js' );
				wp_enqueue_style( 'webinarignition_webinar_shared' );
			}

			// Inline localization — slimmer than the legacy WEBINARIGNITION object.
			$lid = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : '';

			// Public lead id/hash for admin-ajax attend tracking (matches legacy webinar-inline + protected lid).
			$hcr_lead_id_for_tracking = $lid;
			if ( '' === $hcr_lead_id_for_tracking && function_exists( 'wi_webinar_cookie_get_participant' ) && ! empty( $webinar_data ) ) {
				$cp = wi_webinar_cookie_get_participant( $webinar_id );
				if ( $cp && ! empty( $cp->ID ) && function_exists( 'webinarignition_get_lead_info' ) ) {
					$li = webinarignition_get_lead_info( (string) $cp->ID, $webinar_data, false );
					if ( $li && ! empty( $li->hash_ID ) ) {
						$hcr_lead_id_for_tracking = (string) $li->hash_ID;
					}
				}
			}
			if ( '' !== $hcr_lead_id_for_tracking && ctype_digit( $hcr_lead_id_for_tracking ) && ! empty( $webinar_data ) && function_exists( 'webinarignition_get_lead_info' ) ) {
				$li2 = webinarignition_get_lead_info( $hcr_lead_id_for_tracking, $webinar_data, false );
				if ( $li2 && ! empty( $li2->hash_ID ) ) {
					$hcr_lead_id_for_tracking = (string) $li2->hash_ID;
				}
			}

			$wi_live_qa_visible = (int) get_option( 'webinarignition_live_qa_visible_' . $webinar_id, 0 );
			$wi_can_use_multi_cta = false;
			if ( function_exists( 'webinarignition_fs' ) && webinarignition_fs()->is__premium_only() ) {
				if ( class_exists( 'WebinarignitionLicense' ) ) {
					$status_check = WebinarignitionLicense::webinarignition_get_license_level();
					$wi_can_use_multi_cta = (
						$status_check
						&& wi_license_has_multi_cta( $status_check->name ?? '' )
						&& webinarignition_fs()->can_use_premium_code()
					) || webinarignition_fs()->is_trial();
				}
			}

			$socket_base = function_exists( 'wi_node_get_base_url' )
				? esc_url_raw( trailingslashit( wi_node_get_base_url() ) )
				: 'https://nodejs-small-wildflower-8030.fly.dev/';

			$realtime_extra = function_exists( 'webinarignition_master_switch_realtime_data' )
				? webinarignition_master_switch_realtime_data( $webinar_data, '', 'webinar' )
				: array();

			$hcr_config = array_merge(
				$realtime_extra,
				array(
					'webinar_id'         => $webinar_id,
					'lid'                => $lid,
					'lead_id'            => (string) $hcr_lead_id_for_tracking,
					'track_order_lead'    => isset( $_COOKIE[ 'we-trk-' . $webinar_id ] ) ? sanitize_text_field( wp_unslash( (string) $_COOKIE[ 'we-trk-' . $webinar_id ] ) ) : '',
					'nonce'              => wp_create_nonce( 'webinarignition_ajax_nonce' ),
					'ajax_url'           => admin_url( 'admin-ajax.php' ),
					'can_control'        => WI_HCR_Router::$can_control ? '1' : '0',
					'video_integration'  => WI_HCR_Router::$video_mode,
					'qa_visible'         => (string) $wi_live_qa_visible,
					'webinar_qa'         => isset( $webinar_data->webinar_qa ) ? (string) $webinar_data->webinar_qa : '',
					'can_use_multi_cta'  => $wi_can_use_multi_cta,
					'socket_base'        => $socket_base,
					'socket_token'       => function_exists( 'wi_node_get_socket_token' ) ? wi_node_get_socket_token() : '',
					'enable_realtime'    => (string) absint( get_option( 'webinarignition_enable_third_party_server', 1 ) ),
					'webinar_page'       => 'webinar',
					'is_webinar_page'    => true,
					'translations' => array(
						'live_room_chat_toggle' => esc_html__( 'Room chat', 'webinar-ignition' ),
						'live_room_chat_on'     => esc_html__( 'Chat: on', 'webinar-ignition' ),
						'live_room_chat_off'    => esc_html__( 'Chat: off', 'webinar-ignition' ),
						'live_room_chat_status_off'     => esc_html__( 'Chat: Off', 'webinar-ignition' ),
						'live_room_chat_status_on'      => esc_html__( 'Chat: ON', 'webinar-ignition' ),
						'live_room_chat_status_on_show' => esc_html__( 'Chat: ON&Show', 'webinar-ignition' ),
						'live_room_chat_tip_off'        => esc_html__( 'Chat Q&A not selected', 'webinar-ignition' ),
						'live_room_chat_tip_on'         => esc_html__( 'Chat Q&A selected', 'webinar-ignition' ),
						'live_room_chat_tip_on_show'    => esc_html__( 'Chat enabled in room', 'webinar-ignition' ),

						'loading'               => esc_html__( 'Loading…', 'webinar-ignition' ),
						'join'                  => esc_html__( 'Join', 'webinar-ignition' ),
						'retry'                 => esc_html__( 'Retry', 'webinar-ignition' ),
						'qa_tab'                => esc_html__( 'Q&A', 'webinar-ignition' ),
						'cam_permission_denied' => esc_html__( 'Camera access denied. Allow camera in browser settings and retry.', 'webinar-ignition' ),
					),
				)
			);

			wp_localize_script( 'webinarignition_hcr_js', 'WI_HCR', $hcr_config );

			if ( WI_HCR_Router::$active && ! empty( $webinar_data ) && function_exists( 'wi_enqueue_live_host_cta_frontend_assets' ) ) {
				wi_enqueue_live_host_cta_frontend_assets( $webinar_data, $lid, 'webinar' );
			}

			// Minimal shared translation object so existing AJAX callbacks still work.
			if ( function_exists( 'webinarignition_fs' ) ) {
				// Guard: webinarignition_webinar_page_scripts (priority 55) sets full WEBINARIGNITION
			// for authenticated admin sessions. For ALL other cases (anon, cookie-auth without
			// query_var set), provide a minimal stub so CTA JS line 3322 doesn't crash.
			// The real data from priority-55 overrides this stub when available.
			wp_add_inline_script(
				'webinarignition_webinar_cta_live_frontend_js',
				'if(!window.WEBINARIGNITION){window.WEBINARIGNITION={};}if(!window.WEBINARIGNITION.webinar){window.WEBINARIGNITION.webinar={webinar_date:"manual",live_stats:"enabled",webinar_switch:' . wp_json_encode( isset( $webinar_data->webinar_switch ) ? (string) $webinar_data->webinar_switch : 'live' ) . ',id:' . (int) $webinar_id . '};}if(!window.webinarData){window.webinarData={ajaxurl:' . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ',trackingCookie:"webinarignition_hcr_track",' . wp_json_encode( 'nonce' ) . ':' . wp_json_encode( wp_create_nonce( 'webinarignition_ajax_nonce' ) ) . '};}',
				'before'
			);
			}
		}

		/**
		 * Enqueue the standalone legacy-room CSS when this page is an HCR legacy room.
		 * Detection: singular + _wi_high_capacity_gb_campaign_id meta + room_version = legacy.
		 * Runs at priority 57 alongside maybe_enqueue() so both checks run together.
		 */
		public function maybe_enqueue_legacy() {
			if ( ! is_singular() || ! function_exists( 'wi_hcr_resolve_room_version' ) ) {
				return;
			}
			$post_id = (int) get_the_ID();
			$cid     = absint( get_post_meta( $post_id, '_wi_high_capacity_gb_campaign_id', true ) );
			if ( $cid <= 0 ) {
				return;
			}
			if ( 'legacy' !== wi_hcr_resolve_room_version( $post_id, $cid ) ) {
				return;
			}
			wp_enqueue_style( 'webinarignition_hcr_legacy_css' );
		}

		public function maybe_dequeue_legacy() {
			if ( ! self::$hcr_active && ! WI_HCR_Router::$active ) {
				return;
			}
			// Dequeue legacy stack — the new room handles everything.
			// Keep CTA live frontend JS — provides admin bar, CTA toggles, polling, overlays.
			// Only dequeue layout/sizing scripts that conflict with webinar-hcr.css.
			$legacy_scripts = array(
				'webinarignition_webinar_modern_js',   // replaced by webinar-hcr.js video init
				'webinarignition_backup_js',           // legacy Video.js — not needed in HCR
				'webinarignition_countdown_js',
				'webinarignition_polling_js',
				'webinarignition_updater_js',
				'webinarignition_before_footer_js',
				'webinarignition_video_js',
				'webinarignition-webinar-inline',      // conflicts: reads WEBINARIGNITION before it's set
				'webinarignition-frontend',            // attendee tracking JS not needed in HCR
				'webinarignition-live-cta-manager',    // console CTA manager — not for participant page
				'webinarignition_after_footer_js',         // reads webinarData which is set by legacy enqueue we've replaced
			);
			foreach ( $legacy_scripts as $handle ) {
				wp_dequeue_script( $handle );
				wp_deregister_script( $handle );
			}
			$legacy_styles = array(
				'webinarignition_webinar_modern',
				'webinarignition_webinar_shared',
				'webinarignition_video_css',
			);
			foreach ( $legacy_styles as $handle ) {
				wp_dequeue_style( $handle );
			}
		}
	}

	WI_HCR_Assets::instance();
}
