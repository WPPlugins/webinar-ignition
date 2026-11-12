<?php
/**
 * Responsible plugin admin assets.
 *
 * @package    Webinar_Ignition
 * @subpackage Webinar_Ignition/inc
 * @since 2.9.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Webinar_Ignition_Admin_Scripts' ) ) {

	/**
	 * Plugin common assets manager.
	 *
	 * @since 3.08.1
	 */
	class Webinar_Ignition_Admin_Scripts extends Webinar_Ignition_Common_Scripts {

		private static $instance;

		public static function init() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			add_action( 'admin_enqueue_scripts', array( self::$instance, 'scripts' ) );
			add_filter('tiny_mce_before_init', array( self::$instance, 'tiny_mce_before_init' ) );

			return self::$instance;
		}
		
		/**
		 * Pass dynamic dropdown items into TinyMCE init.
		 */

			// 👇 your base items
		public function tiny_mce_before_init($init) {
			$pluginName = 'webinarignition';
			if(function_exists('get_current_screen')){
				$screen = get_current_screen();
				if ( $screen instanceof WP_Screen && 'toplevel_page_webinarignition-dashboard' === $screen->id && ! empty( $_GET['id'] ) ) {
					$webinar_id     = absint( sanitize_text_field($_GET['id'] ));
					$webinar_record = WebinarignitionManager::webinarignition_get_webinar_record_by_id( $webinar_id );
					$webinar   = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
					$init['custom_dropdown_items'] = wp_json_encode( $this->webinarignition_get_merge_tag_items( $webinar ) );
				}
			}
			

			return $init;
		}

		/**
		 * Build the TinyMCE "Insert Placeholder" merge-tag items for a webinar.
		 * Shared by the server-rendered editor (tiny_mce_before_init) and the lazy
		 * JS editors (#A302/#A306) via WEBINARIGNITION.custom_dropdown_items so both
		 * insert the exact tokens the mail / CTA engine expects.
		 */
		private function webinarignition_get_merge_tag_items( $webinar ) {
			// Grouped list from the one shared source (wi_merge_tag_dropdown_items) so the
			// date tags {DATE_ONLY}/{TIME}/{TZ}/{CALENDAR} appear here too. Default 'mail'
			// context: this one payload feeds the mail editors AND the CTA/Auto-Action editor
			// on the same dashboard screen — the JS CTA readers (webinarignition-live-cta-manager.js,
			// wi-rich-text-lite.js, wi-shared-editor.js) filter the mail_only group out for the
			// 'cta' profile client-side (Tobias 2026-09-15: no date tags in in-webinar CTAs).
			return wi_merge_tag_dropdown_items( $webinar );
		}

		public function scripts() {
			$pluginName = 'webinarignition';
			$screen = get_current_screen();
			// Avoid loading editor, media stack on Plugins, Posts, Site Health, etc. (#A127 wp-admin perf).
			if ( ! $screen instanceof WP_Screen || strpos( $screen->id, 'webinarignition' ) === false ) {
				return;
			}
			$wi_admin_locale_webinar = null;
			if ( $screen instanceof WP_Screen && 'toplevel_page_webinarignition-dashboard' === $screen->id && ! empty( $_GET['id'] ) && class_exists( 'WebinarignitionManager' ) ) {
				$wi_admin_locale_webinar = WebinarignitionManager::webinarignition_get_webinar_data( absint( sanitize_text_field( wp_unslash( $_GET['id'] ) ) ) );
				if ( ! empty( $wi_admin_locale_webinar ) ) {
					WebinarignitionManager::webinarignition_arm_admin_dashboard_locale( $wi_admin_locale_webinar );
				}
			}

			$wi_is_dashboard     = ( $screen instanceof WP_Screen && 'toplevel_page_webinarignition-dashboard' === $screen->id );
			$wi_tab              = isset( $_GET['wi_tab'] ) ? sanitize_key( wp_unslash( $_GET['wi_tab'] ) ) : '';
			$wi_use_lite_editor  = function_exists( 'wi_editor_host_prefers_lite' ) && wi_editor_host_prefers_lite();
			$wi_dashboard_has_id = ( $wi_is_dashboard && ! empty( $_GET['id'] ) );
			// Campaign editor: always enqueue TinyMCE stack so Emails / Custom CSS tabs can init
			// without a full-page reload to ?wi_editor=1 (lazy init still gates TinyMCE create).
			$wi_needs_shared_editor = (
				! $wi_is_dashboard
				|| $wi_use_lite_editor
				|| $wi_dashboard_has_id
				|| ( isset( $_GET['wi_editor'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['wi_editor'] ) ) )
				|| in_array( $wi_tab, array( 'tab3', 'tab5', 'tab6', 'tab8' ), true )
			);

			wp_enqueue_script('jquery-ui-tooltip');
			// #A1215: timezone search (dashboard + create screen) — jQuery UI Autocomplete is
			// bundled with WordPress core (no extra download); loaded on every WI admin screen
			// like jquery-ui-tooltip above, since the timezone fields can appear on more than
			// one tab (tab1, tab3, create).
			wp_enqueue_script('jquery-ui-autocomplete');

			// #WP-WAY (AGENTS §34): jstz-js (inc/js/tz.js, jstimezonedetect 2012) entfernt —
			// admin-dashboard.js ermittelt die Zeitzone über Intl.DateTimeFormat, das jstz-Global
			// wird nirgends mehr aufgerufen (einziger Consumer war Z.3842 in admin-dashboard.js).
			$wi_admin_script_deps = array(
				'jquery',
				'jquery-ui-sortable',
			);

			wp_register_script(
				'webinarignition-admin',
				WEBINARIGNITION_URL . 'assets/webinarignition-admin.js',
				$wi_admin_script_deps,
				WEBINARIGNITION_VERSION,
				true
			);
			wp_enqueue_script(
				'webinarignition-admin-two',
				WEBINARIGNITION_URL . 'inc/js/webinarignition-admin.js',
				$wi_admin_script_deps,
				WEBINARIGNITION_VERSION,
				true
			);
			wp_enqueue_script( 'webinarignition-admin-custom-js', WEBINARIGNITION_URL . 'inc/js/webinarignition-admin-custom.js', array( 'webinarignition-admin', 'webinarignition-admin-two' ), wi_asset_version( 'inc/js/webinarignition-admin-custom.js' ), true );

			// Short-link QR next to the invitation texts (Overview tab). Vendor: qrcode-generator
			// (MIT, assets/vendor/qrcode-generator/qrcode.js) — builds a real vector SVG in the browser.
			if ( $wi_dashboard_has_id ) {
				wp_enqueue_script(
					'wi-qrcode-generator',
					WEBINARIGNITION_URL . 'assets/vendor/qrcode-generator/qrcode.js',
					array(),
					wi_asset_version( 'assets/vendor/qrcode-generator/qrcode.js' ),
					true
				);
				wp_enqueue_script(
					'wi-short-link-qr',
					WEBINARIGNITION_URL . 'assets/wi-short-link-qr.js',
					array( 'wi-qrcode-generator' ),
					wi_asset_version( 'assets/wi-short-link-qr.js' ),
					true
				);
				// 100ms "Phone app" tab: QR with the room link so a host can join in the 100ms app
				// and share the screen there (no Android browser can capture the screen).
				wp_enqueue_script(
					'wi-100ms-app-qr',
					WEBINARIGNITION_URL . 'assets/wi-100ms-app-qr.js',
					array( 'wi-qrcode-generator' ),
					wi_asset_version( 'assets/wi-100ms-app-qr.js' ),
					true
				);
			}
			// A246 — AR connection test + lead transfer mode AJAX config.
			// Target `webinarignition-admin`, not `webinarignition-admin-two`: on the dashboard the
			// heavy admin-two is replaced by a lazy loader (#PERF, wi-admin-functions.php
			// webinarignition_maybe_lazy_admin_two) that injects admin-two as a dynamic <script>
			// tag, so a wp_localize_script attached to that handle is never printed. Both consumers
			// (the server-test handler in webinarignition-webinar.js and the modal flow in admin-two)
			// read the global anyway, so pin the config to the always-present admin handle.
			$_wi_a246_id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
			wp_localize_script(
				'webinarignition-admin',
				'wiArTestCfg',
				array(
					'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
					'nonce'     => wp_create_nonce( 'wi_test_ar_connection' ),
					'webinarId' => $_wi_a246_id,
				)
			);
			wp_localize_script(
				'webinarignition-admin',
				'wiSaveModeCfg',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( 'wi_save_lead_transfer_mode' ),
				)
			);
			// Feste Texte aus den Admin-JS-Dateien. Sie stehen hier, damit gettext sie
			// mitnimmt und alle 26 Sprachen sie bekommen; die JS-Dateien lesen sie mit
			// englischem Rueckfall, falls das Objekt auf einer Seite fehlt.
			wp_localize_script(
				'webinarignition-admin',
				'wiUiText',
				array(
					'arTestTitle'         => esc_html__( 'AR Integration Test', 'webinar-ignition' ),
					'arProbeHeading'      => esc_html__( 'Server-mode connection test:', 'webinar-ignition' ),
					'arProbeRunning'      => esc_html__( 'running…', 'webinar-ignition' ),
					'arProbeNoConfig'     => esc_html__( 'Server check not possible (configuration missing)', 'webinar-ignition' ),
					'arProbeError'        => esc_html__( 'Server check error', 'webinar-ignition' ),
					'arProbeNetwork'      => esc_html__( 'Server check failed (network)', 'webinar-ignition' ),
					'arUseServer'         => esc_html__( 'Use Server mode', 'webinar-ignition' ),
					'arKeepIframe'        => esc_html__( 'Keep iframe mode', 'webinar-ignition' ),
					'arSavedReloading'    => esc_html__( 'Saved. Reloading…', 'webinar-ignition' ),
					'arSaved'             => esc_html__( 'Saved.', 'webinar-ignition' ),
					'arSaveFailed'        => esc_html__( 'Save failed.', 'webinar-ignition' ),
					'arLastTestedNever'   => esc_html__( 'Last tested: never', 'webinar-ignition' ),
					/* translators: AR is the autoresponder service the host connected (Aweber, MailChimp, ...), keep the abbreviation AR */
					'arApplyingSetup'     => esc_html__( 'Applying AR setup…', 'webinar-ignition' ),
					/* translators: status line under a test button: the host himself pressed it a moment ago */
					'arConfirmedNow'      => esc_html__( 'Confirmed by you just now', 'webinar-ignition' ),
					/* translators: status line under a test button: the host himself marked the test as failed */
					'arMarkedFailed'      => esc_html__( 'Marked failed by you', 'webinar-ignition' ),
					'arConfirmedServer'   => esc_html__( 'Confirmed. Server mode.', 'webinar-ignition' ),
					'arRecommendedIframe' => esc_html__( 'Recommended: run iframe test as fallback.', 'webinar-ignition' ),
					'arUseIframe'         => esc_html__( 'Use iframe mode, confirmed by you', 'webinar-ignition' ),
					'mailTestFailed'      => esc_html__( 'Could not send the test email.', 'webinar-ignition' ),
					'ctaErrors'           => esc_html__( 'Please fix the following errors:', 'webinar-ignition' ),
					'copied'              => esc_html__( 'Copied!', 'webinar-ignition' ),
				)
			);
			// Edit-Lock (Ziel D): the editor posts its dirty state so the MCP/kernel can ask
			// instead of clobbering unsaved changes.
			wp_localize_script(
				'webinarignition-admin',
				'wiEditLockCfg',
				array(
					'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
					'nonce'     => wp_create_nonce( 'webinarignition_ajax_nonce' ),
					'webinarId' => $_wi_a246_id,
				)
			);
			$_wi_100ms_snapshot = array();
			if ( $_wi_a246_id > 0 ) {
				$_wi_100ms_campaign = get_option( 'webinarignition_campaign_' . $_wi_a246_id );
				if ( is_object( $_wi_100ms_campaign ) && ! empty( $_wi_100ms_campaign->wi_100ms_template_details_snapshot ) && is_array( $_wi_100ms_campaign->wi_100ms_template_details_snapshot ) ) {
					$_wi_100ms_snapshot = $_wi_100ms_campaign->wi_100ms_template_details_snapshot;
				}
			}
			$_wi_100ms_creds = function_exists( 'wi_100ms_get_app_credentials' ) ? wi_100ms_get_app_credentials() : array( 'access_key' => '', 'app_secret' => '' );
			wp_add_inline_script(
				'webinarignition-admin',
				'var wi_admin_100ms_ajax = ' . wp_json_encode(
					array(
					'url'   => admin_url( 'admin-ajax.php' ),
					'nonce' => wp_create_nonce( 'webinarignition_ajax_nonce' ),
				'template_details_cache' => get_option( 'wi_100ms_template_details_cache', array() ),
				'template_details_snapshot' => $_wi_100ms_snapshot,
				'max_rooms'     => function_exists( 'wi_100ms_max_language_rooms' ) ? wi_100ms_max_language_rooms() : 24,
				'soft_advisory' => function_exists( 'wi_100ms_language_rooms_soft_advisory' ) ? wi_100ms_language_rooms_soft_advisory() : 12,
				'developer_url' => class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::get_100ms_developer_dashboard_url() : 'https://dashboard.100ms.live/developer',
				'has_app_credentials' => '' !== $_wi_100ms_creds['access_key'] && '' !== $_wi_100ms_creds['app_secret'],
					'i18n'  => array(
						'token_expired'      => esc_html__( 'Token expired. Generate a new management token and paste it above.', 'webinar-ignition' ),
						'developer_link'     => esc_html__( '100ms developer dashboard', 'webinar-ignition' ),
						/* translators: %d: number of templates */
						'loaded_templates'   => esc_html__( 'Loaded %d template(s).', 'webinar-ignition' ),
					'token_optional_hint' => esc_html__( 'Saved template and subdomain stay active without a valid token. Paste a fresh token only to load templates or create a new room.', 'webinar-ignition' ),
						'no_templates'       => esc_html__( 'No templates returned. Check your 100ms account or token.', 'webinar-ignition' ),
						'request_failed'     => esc_html__( 'Request failed', 'webinar-ignition' ),
						'mode_conference'    => esc_html__( 'Conference-style', 'webinar-ignition' ),
						'mode_webinar'       => esc_html__( 'Webinar-style', 'webinar-ignition' ),
						'mode_unknown'       => esc_html__( 'Unknown style', 'webinar-ignition' ),
						/* translators: %s: 100ms participant role name */
						'mode_webinar_stage' => __('Webinar: only the stage sends. Participants join as "%s" and watch.', 'webinar-ignition' ),
						/* translators: %s: 100ms participant role name */
						'mode_conference_open' => __('Conference: everyone can send and watch. The participant role "%s" may publish audio and video.', 'webinar-ignition' ),
						/* translators: %s: 100ms participant role name */
						'mode_conference_view_only' => __('Conference: participants watch only. The role "%s" cannot publish audio or video.', 'webinar-ignition' ),
						/* translators: %s: 100ms participant role name */
						'mode_unknown_publish' => __('Style not detected. The participant role "%s" may publish audio and video.', 'webinar-ignition' ),
						/* translators: %s: 100ms participant role name */
						'mode_unknown_view_only' => __('Style not detected. The participant role "%s" cannot publish audio or video.', 'webinar-ignition' ),
						'mode_roles_missing' => __('Template roles not loaded yet. Load templates from 100ms to see how this webinar behaves for participants.', 'webinar-ignition' ),
						/* translators: 1: saved role name, 2: role name used instead */
						'join_role_repaired' => __('Saved join role "%1$s" does not exist in this template. Using "%2$s" instead.', 'webinar-ignition' ),
						/* translators: %1$s: template name, %2$s: detected value */
						'template_mode_line' => __('Template: %1$s: detected: %2$s', 'webinar-ignition' ),
						'role_view_only'     => esc_html__( 'View-only', 'webinar-ignition' ),
						'role_poll_write'    => esc_html__( 'Poll write', 'webinar-ignition' ),
						'role_host'          => esc_html__( 'Host', 'webinar-ignition' ),
					'join_role_publish_yes' => esc_html__( 'Publish in 100ms template: Yes', 'webinar-ignition' ),
					'join_role_publish_no' => esc_html__( 'Publish in 100ms template: No', 'webinar-ignition' ),
						'yes'                => esc_html__( 'Yes', 'webinar-ignition' ),
						'no'                 => esc_html__( 'No', 'webinar-ignition' ),
						'chat_expected_yes'  => esc_html__( 'Yes', 'webinar-ignition' ),
						'chat_expected_no'   => esc_html__( 'No', 'webinar-ignition' ),
						'chat_expected_unclear' => esc_html__( 'Unclear', 'webinar-ignition' ),
						'join_roles_hms_note' => esc_html__( 'Publish and devices are set in the 100ms template. WebinarIgnition only assigns role names.', 'webinar-ignition' ),
					'join_roles_help'    => esc_html__( 'Choose which 100ms template roles WordPress admins and participants use when joining the live room.', 'webinar-ignition' ),
					'join_role_admin_label' => esc_html__( 'Admin join role', 'webinar-ignition' ),
					'join_role_participant_label' => esc_html__( 'Participant join role', 'webinar-ignition' ),
					'chat_explainer'     => esc_html__(
							'100ms templates do not include a separate chat setting. Chat in the live room follows each role\'s publish and permission flags. Use the Chat column below when picking language-stream roles.',
							'webinar-ignition'
						),
						// P91 #A1071: token exp badge, inline room create, add/remove rows.
						'token_expired_badge' => esc_html__( 'Token expired. Paste a fresh token to load templates or create rooms.', 'webinar-ignition' ),
						/* translators: %s: token expiry date */
						'token_valid_until'   => esc_html__( 'Token valid until %s.', 'webinar-ignition' ),
						'token_no_exp'        => esc_html__( 'Token has no expiry date.', 'webinar-ignition' ),
						'status_ready'        => esc_html__( 'Ready', 'webinar-ignition' ),
						'status_pending'      => esc_html__( 'Setup needed', 'webinar-ignition' ),
						'row_default'         => esc_html__( 'Default stream', 'webinar-ignition' ),
						'row_label'           => esc_html__( 'Room label', 'webinar-ignition' ),
						'row_code'            => esc_html__( 'Code', 'webinar-ignition' ),
						'row_role'            => esc_html__( 'Template role (optional)', 'webinar-ignition' ),
						'row_status'          => esc_html__( 'Status', 'webinar-ignition' ),
						'room_ready'          => esc_html__( 'Room ready', 'webinar-ignition' ),
						'no_room_yet'         => esc_html__( 'No room yet', 'webinar-ignition' ),
						'remove_room'         => esc_html__( 'Remove', 'webinar-ignition' ),
						'remove_confirm'      => esc_html__( 'Remove this room row?', 'webinar-ignition' ),
						/* translators: %d: maximum number of rooms */
						'add_room_advisory'   => esc_html__( 'Around %d rooms is a practical maximum to manage live.', 'webinar-ignition' ),
						/* translators: %d: maximum number of rooms */
						'max_rooms_reached'   => esc_html__( 'Maximum number of rooms reached (%d).', 'webinar-ignition' ),
						'create_confirm'      => esc_html__( 'Create 100ms rooms and join codes now?', 'webinar-ignition' ),
						'recreate_confirm'    => esc_html__( 'Recreate all 100ms rooms now? Existing room links will stop working after this.', 'webinar-ignition' ),
						'creating'            => esc_html__( 'Creating rooms...', 'webinar-ignition' ),
						'create_done'         => esc_html__( 'Rooms created.', 'webinar-ignition' ),
						'create_failed'       => esc_html__( 'Could not create rooms.', 'webinar-ignition' ),
						'notice_token_failed' => esc_html__( '100ms rejected the management token. Paste a fresh token and create rooms again.', 'webinar-ignition' ),
						/* translators: %d: number of rooms created */
						'notice_created'      => esc_html__( '%d new 100ms room(s) created and codes stored.', 'webinar-ignition' ),
						/* translators: %s: room code(s) */
						'notice_missing'      => esc_html__( 'Still missing a 100ms room and codes: %s.', 'webinar-ignition' ),
					),
					)
				) . ';',
				'before'
			);
			

			$localizeable_data = array(
				'settings' => array(
					'general_settings'  => array(
						'affiliate_button_text'  => esc_attr__( 'Your affiliate link should be to freemius!', 'webinar-ignition' ),
						'powered_by_text_alert'  => esc_attr__( 'Your branding copy should contain "Webinar Powered By WebinarIgnition"!', 'webinar-ignition' ),
						'powered_by_button_text' => esc_attr__( 'Powered By WebinarIgnition', 'webinar-ignition' ),
					),
					'email_settings'    => array(
						'media_upload_title' => esc_attr__( 'Insert image', 'webinar-ignition' ),
						'media_update_title' => esc_attr__( 'Use this image', 'webinar-ignition' ),
						'live_preview'       => array(
							'action' => 'wi_email_template_live_preview',
							'nonce'  => wp_create_nonce( 'wi-email-template-live-preview' ),
							'test_mail_action' => 'wi_email_template_send_test_mail',
						),
						'theme_colors'       => array(
							'available'        => function_exists( 'wi_email_theme_colors_available' ) ? wi_email_theme_colors_available() : false,
							'map'              => function_exists( 'wi_email_get_site_editor_style_map' ) ? wi_email_get_site_editor_style_map() : array(),
							'palette'          => function_exists( 'wi_email_get_site_editor_palette' ) ? wi_email_get_site_editor_palette() : array(),
							'sync_enabled'     => function_exists( 'wi_email_sync_site_editor_colors_enabled' ) ? wi_email_sync_site_editor_colors_enabled() : false,
							'site_editor_url'  => function_exists( 'wi_get_site_editor_global_styles_url' ) ? wi_get_site_editor_global_styles_url() : '',
							'sync_paused_text' => esc_attr__( 'Manual edit: sync paused.', 'webinar-ignition' ),
							'apply_action'     => 'wi_email_apply_site_editor_colors',
						),
					),
					'webhooks_settings' => array(
						'confirm_delete' => esc_attr__( 'Delete?', 'webinar-ignition' ),
					),
				),
			);

			$localizeable_data['images'] = array(
				'ajax_loader' => WEBINARIGNITION_URL . 'images/ajax-loader.gif',
			);

			$localizeable_data['url'] = array(
				'dashboard' => site_url() . "/wp-admin/?page=$pluginName-dashboard&id=",
				'admin_page' => site_url() . "/wp-admin/admin.php?page=$pluginName-dashboard",
				'page_dashboard' => site_url(). "/wp-admin/admin.php?page=$pluginName-dashboard&id=",
				'webinars_list' => admin_url( 'admin.php?page=webinarignition-dashboard' ),
			);

			$privacy_policy_link    = get_privacy_policy_url();
			wp_localize_script(
				'webinarignition-admin',
				'webinarignitionTranslations',
				array(
					'wpMediaImgTitle'           => __( 'Insert image', 'webinar-ignition' ),
					'wpMediaImgButtonText'      => __( 'Use this image', 'webinar-ignition' ),
					'noPhotoYet'                => __( 'No photo yet', 'webinar-ignition' ),
					'wpMediaVidTitle'           => __( 'Insert video', 'webinar-ignition' ),
					'wpMediaVidButtonText'      => __( 'Use this video', 'webinar-ignition' ),
					'someWrong'                 => __( 'Something went wrong', 'webinar-ignition' ),
					'monthsArray'               => WiDateHelpers::webinarignition_get_locale_months(),
					'weekdaysFull'              => WiDateHelpers::webinarignition_get_locale_days(),
					'weekdaysShort'             => WiDateHelpers::webinarignition_get_locale_weekday_abbrev(),
					'today'                     => __( 'Today', 'webinar-ignition' ),
					'clear'                     => __( 'clear', 'webinar-ignition' ),
					'close'                     => __( 'close', 'webinar-ignition' ),
					/* translators: Keep the translation neutral (neither formal nor informal). */
					'mailingList'               => __( 'Addition to mailing list requested', 'webinar-ignition' ),
					'privacyPolicy'             => sprintf(
						/* translators: %s: Privacy Policy link */
						__( '<a href="%s" target="_blank">Privacy Policy</a> read', 'webinar-ignition' ),
						esc_url_raw( $privacy_policy_link )),
					/* translators: Keep the translation neutral (neither formal nor informal). */
					'termsAndConditions'        => __( '<a href="https://example.com" target="_blank">Terms and Conditions</a> accepted', 'webinar-ignition' ),
					'ajax_nonce'                => wp_create_nonce( 'webinarignition_ajax_nonce' )
				)
			);

			if ( $screen instanceof WP_Screen && 'toplevel_page_webinarignition-dashboard' === $screen->id && ! empty( $_GET['id'] ) ) {
				$webinar_id     = absint( sanitize_text_field($_GET['id'] ));
				$webinar_record = WebinarignitionManager::webinarignition_get_webinar_record_by_id( $webinar_id );
				$webinar   = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
				$webinar_params = '?register-now&n=FIRSTNAME';
				$wi_ar_fields   = ( isset( $webinar->ar_fields_order ) && is_array( $webinar->ar_fields_order ) ) ? $webinar->ar_fields_order : array();
				foreach ( $wi_ar_fields as $_field ) {
					switch ( $_field ) {
						case 'ar_lname':
							$webinar_params .= '&ln=LASTNAME';
							break;
						case 'ar_email':
							$webinar_params .= '&e=EMAIL';
							break;
						case 'ar_salutation':
							// #salutation (2026-09-30): hier stand `&sal=TITLE` — der Wert wäre der
							// WEBINAR-Titel gewesen und hätte im Anrede-Feld des Teilnehmers
							// gestanden (Tobias: "niemals ein Platzhalter-Wort oder ein Rest
							// ({EMAIL}, EMAIL, TITLE, 0)"). Die Anrede des Teilnehmers ist
							// {SALUTATION} (Freitext des Anmeldeformulars, z. B. "Herr Dr.") —
							// dieselbe Schreibweise, die n=FIRSTNAME/ln=LASTNAME hier schon nutzen.
							$webinar_params .= '&sal=SALUTATION';
							break;
						case 'ar_reason':
							$webinar_params .= '&r=REASON';
							break;
						default:
							break;
					}

					// $field_labels[ $field_name ] = trim( wp_strip_all_tags( $label ) );
				}
				$evergreen_param = $webinar_params;
				$evergreen_param .= '&readonly=true';
				$webinar_params .= '&readonly=true&login=true';
				wp_add_inline_script( 'webinarignition-admin', 'var webinarignitiononeclickparama = ' . wp_json_encode( $webinar_params ) . ';', 'before' );
				wp_add_inline_script( 'webinarignition-admin', 'var webinarignitionoegparama = ' . wp_json_encode( $evergreen_param ) . ';', 'before' );
				$lead_timezone   = isset($webinar->lead_timezone) ? $webinar->lead_timezone : '';
				$webinar_timezone= webinarignition_get_webinar_timezone($webinar, null);
				$autoTZ_org = trim($lead_timezone);
				if ($autoTZ_org === '') {
					$autoTZ_org = $webinar_timezone;
					if ($autoTZ_org === '') {
							$autoTZ_org = wp_timezone_string();
					}
				}
				$dtz           = new DateTimeZone( $autoTZ_org );
				$time_in_sofia = new DateTime( 'now', $dtz );
				$offset        = $dtz->getOffset( $time_in_sofia ) / 3600;
				if ( ! empty( $offset ) ) {
					$localizeable_data['autoTZ'] = $offset;
				}

				if ( ! empty( $webinar_record ) ) {
					$localizeable_data['webinar_record'] = $webinar_record;
				}
				
				if ( ! empty( $webinar ) ) {
					$localizeable_data['webinar'] = $webinar;
				}
				// #A306: expose merge-tag items so lazy-init JS editors rebuild the
				// "Insert Placeholder" dropdown ({DATE}, {LINK}, …) the server editor showed.
				$localizeable_data['custom_dropdown_items'] = wp_json_encode( $this->webinarignition_get_merge_tag_items( $webinar ) );
				$localizeable_data['wi_editor_lite']      = ( function_exists( 'wi_editor_host_prefers_lite' ) && wi_editor_host_prefers_lite() ) ? '1' : '0';
				$localizeable_data['wi_editor_html_fallback'] = '0';
				if ( ! empty( $webinar ) ) {
					$settings_language         = isset( $webinar->settings_language ) ? $webinar->settings_language : '';
					$localizeable_data['webinar_date_js_format'] = webinarignition_convert_wp_to_js_date_format($webinar->id);
					$localizeable_data['webinar_date_format_php'] = ! empty( $webinar->date_format )
						? $webinar->date_format
						: ( ( isset( $webinar->webinar_date ) && 'AUTO' === (string) $webinar->webinar_date ) ? 'l, F j, Y' : get_option( 'date_format', 'F j, Y' ) );
					// A046: expose time format + timezone for Tab1<->Tab6 live preview JS bus.
					$localizeable_data['webinar_time_format_php'] = ! empty( $webinar->time_format )
						? $webinar->time_format
						: get_option( 'time_format', 'H:i' );
					$localizeable_data['webinar_timezone_iana'] = class_exists( 'WiEventSchedule' )
						? WiEventSchedule::normalize_tz( isset( $webinar->webinar_timezone ) ? $webinar->webinar_timezone : '' )
						: ( isset( $webinar->webinar_timezone ) ? $webinar->webinar_timezone : '' );
					$localizeable_data['translations']['monthsArray'] =  WiDateHelpers::webinarignition_get_locale_months();
					$localizeable_data['translations']['weekdaysFull'] =  WiDateHelpers::webinarignition_get_locale_days();
					$localizeable_data['translations']['weekdaysShort'] =  WiDateHelpers::webinarignition_get_locale_weekday_abbrev();
					              
				}
				
			}
			$localizeable_data['translations'] = array_merge(
				isset( $localizeable_data['translations'] ) && is_array( $localizeable_data['translations'] ) ? $localizeable_data['translations'] : array(),
				array(
				'member_email'                    => esc_html__( 'Member Email', 'webinar-ignition' ),
				// ARCHIVIERT 2026-10-01 (Tobias): die Warnung im Live-Moment am Speichern-Knopf ist
				// stillgelegt (Warenkorb byte-gleich, Eingabe bleibt, kein Rahmen-Neubau — BEWEIS.md
				// 2026-09-30-cta-live-warnung-wortlaut:130-143). Der Dialog wird nicht mehr aufgerufen
				// (assets/webinarignition-live-cta-manager.js). Wortlaut erhalten statt geloescht.
				// 'cta_live_save_title'            => esc_html__( 'You are live right now', 'webinar-ignition' ),
				// 'cta_live_save_body'             => esc_html__( 'The change is in the room right away — nobody loses their cart, only a half-filled checkout form can start over if the offer has to be reloaded. Fatal error: save anyway. Cosmetic detail: it can wait.', 'webinar-ignition' ),
				// 'cta_live_save_count_prefix'     => esc_html__( 'In the room right now:', 'webinar-ignition' ),
				// 'cta_live_save_cancel'           => esc_html__( 'Cancel', 'webinar-ignition' ),
				// 'cta_live_save_confirm'          => esc_html__( 'Save anyway', 'webinar-ignition' ),
				'member_email_help'               => esc_html__( 'This is the email address of the additional host member', 'webinar-ignition' ),
				'host_email'                      => esc_html__( 'host_member_email@example.com', 'webinar-ignition' ),
				'host_first_name'                 => esc_html__( 'Host Member First Name', 'webinar-ignition' ),
				'host_last_name'                  => esc_html__( 'Host Member Last Name', 'webinar-ignition' ),
				'member_first_name'               => esc_html__( 'John', 'webinar-ignition' ),
				'member_last_name'                => esc_html__( 'Doe', 'webinar-ignition' ),
				'delete_member'                   => esc_html__( 'Delete Member', 'webinar-ignition' ),
				'send_notifications'              => esc_html__( 'Send User Notification', 'webinar-ignition' ),
				'delete_additional_host'          => esc_html__( 'Delete Additional Host', 'webinar-ignition' ),
				'support_staff_email_label'       => esc_html__( 'Support Staff Email', 'webinar-ignition' ),
				'support_staff_last_name'         => esc_html__( 'Support Staff Last Name', 'webinar-ignition' ),
				'monthsArray'               => WiDateHelpers::webinarignition_get_locale_months(),
				'weekdaysFull'              => WiDateHelpers::webinarignition_get_locale_days(),
				'weekdaysShort'             => WiDateHelpers::webinarignition_get_locale_weekday_abbrev(),
				'support_staff_email_placeholder' => esc_html__( 'This is the email address of the support staff', 'webinar-ignition' ),
				'member_email_placeholder'        => esc_html__( 'supportmember@example.com', 'webinar-ignition' ),
				'support_staff_first_name'        => esc_html__( 'Support Staff First Name', 'webinar-ignition' ),
				'provide_phone_number'            => esc_html__( 'Provide a phone number to send the SMS to.', 'webinar-ignition' ),
				'sms_sent'                        => esc_html__( 'SMS has been sent.', 'webinar-ignition' ),
				'saving' => esc_html__( 'Creating the webinar at the moment …', 'webinar-ignition' ),
				'ar_integration_test' => esc_html__( 'AR Integration Test', 'webinar-ignition' ),
				'in_order_to_test_ar' => esc_html__( 'In order to test your AR integration setup, these steps may help:', 'webinar-ignition' ),
				'click_the_button' => __( 'Click the <strong>test button</strong> below.', 'webinar-ignition' ),
				'in_the_new_window' => __( 'In the new window, fill in the registration form with dummy info for testing, then click <strong>register</strong>.', 'webinar-ignition' ),
				'if_all_went_well' => esc_html__( 'If all went well, the data should be in your autoresponder list. Check your autoresponder list to confirm.', 'webinar-ignition' ),
				'test' => esc_html__( 'Test', 'webinar-ignition' ),
				'integration_tutorial' => esc_html__( 'Integration Tutorials', 'webinar-ignition' ),
				'done' => esc_html__( 'Done', 'webinar-ignition' ),
				'delete_campaign_confirm' => esc_html__( 'Delete campaign?', 'webinar-ignition' ),

				'delete_lead_confirm' => esc_html__( 'Delete lead?', 'webinar-ignition' ),

				'reset_campaign_stats_confirm' => esc_html__( 'Reset all view stats?', 'webinar-ignition' ),

				'changes_not_saved_warning' => esc_html__( 'Your changes are not saved!', 'webinar-ignition' ),

				'save_and_update' => esc_html__( 'Save & Update', 'webinar-ignition' ),

				'save_saving' => esc_html__( 'Saving...', 'webinar-ignition' ),

				'save_saved' => esc_html__( 'Saved', 'webinar-ignition' ),

				'save_error' => esc_html__( 'Could not save settings.', 'webinar-ignition' ),

				// Registrierungsseiten-Panel: dieselben msgids und derselbe Kontext wie im
				// Panel-Markup (inc/wi-admin-zero-tech.php). Vorher fehlten beide Schlüssel, und
				// die Zeile sprang nach dem ersten Speichern auf Englisch zurück (vierter
				// Durchgang, Fund 6). Kein zweiter Text: gleiche msgid, gleiche Übersetzung.
				'reg_page_no_form'       => esc_html_x( 'Participants do not see a form on this page. Pick a page that shows it.', 'admin_ui', 'webinar-ignition' ),
				'reg_activate_blocked'   => esc_html_x( 'Not activated:', 'admin_ui', 'webinar-ignition' ),

				/* translators: %1$d: reminder number, %2$s: reminder suffix */
				'reminder_title_format' => esc_html__( 'Reminder #%1$d: %2$s', 'webinar-ignition' ),
				/* translators: %1$d: offset value, %2$s: time unit, %3$s: before/after live */
				'offset_value_from_live' => esc_html__( '%1$d %2$s %3$s live', 'webinar-ignition' ),
				/* translators: %1$s: offset value and unit, %2$s: before/after live */
				'offset_parts_from_live' => esc_html__( '%1$s %2$s live', 'webinar-ignition' ),
				'at_live_start' => esc_html__( 'at live start', 'webinar-ignition' ),
				'before' => esc_html__( 'before', 'webinar-ignition' ),
				'after' => esc_html__( 'after', 'webinar-ignition' ),
				'custom_date_time' => esc_html__( 'custom date and time', 'webinar-ignition' ),
				'day_singular' => esc_html( _n( 'day', 'days', 1, 'webinar-ignition' ) ),
				'day_plural' => esc_html( _n( 'day', 'days', 2, 'webinar-ignition' ) ),
				'hour_singular' => esc_html( _n( 'hour', 'hours', 1, 'webinar-ignition' ) ),
				'hour_plural' => esc_html( _n( 'hour', 'hours', 2, 'webinar-ignition' ) ),
				'minute_singular' => esc_html( _n( 'minute', 'minutes', 1, 'webinar-ignition' ) ),
				'minute_plural' => esc_html( _n( 'minute', 'minutes', 2, 'webinar-ignition' ) ),

				'save_past_message' => esc_html__( 'Select a future date to save. Hint: To test instantly, register from an incognito window and set webinar status to live.', 'webinar-ignition' ),
				'save_past_message_new' => esc_html__( 'Select a future date to save.', 'webinar-ignition' ),

				'search_leads_placeholder' => esc_html__( 'Transfer Leads ...', 'webinar-ignition' ), 

				'future_date_message_line_1' => esc_html__( 'You have changed the webinar date & time,', 'webinar-ignition' ),
				
				'invalid_json_alert_message' => esc_html__( 'Invalid JSON: cannot format.', 'webinar-ignition' ),
				
				'failed_read_alert_message' => esc_html__( 'Failed to read file.', 'webinar-ignition' ),

				'future_date_message_line_2' => esc_html__( 'so the plugin will do the following', 'webinar-ignition' ),

				'future_date_message_line_3' => esc_html__( 'Set the master status to "countdown"', 'webinar-ignition' ),

				'future_date_message_line_4' => esc_html__( 'Set notifications for new registrations.', 'webinar-ignition' ),

				'future_date_message_line_5' => esc_html__( 'Do you want to notify current attendees?', 'webinar-ignition' ),

				'future_date_message_line_6' => esc_html__( '3 options: Just click >Save & Update< settings, that will update the webinar start and not change participants list. | No. (Will delete participants list! You can export before) | Yes. Start re-notification immediately with "Confirmation e-mail"', 'webinar-ignition' ),

				'future_date_NO_text' => esc_html__( 'No', 'webinar-ignition' ),

				'future_date_Yes_text' => esc_html__( 'Yes', 'webinar-ignition' ),

				'default_text' => esc_html__( '(Default)', 'webinar-ignition' ),

				/* translators: Inline confirmation after changing webinar status (Countdown/Live/Replay/Closed) */
				'master_switch_status_saved' => esc_html__( 'Status updated and saved', 'webinar-ignition' ),
				// A046 toast strings
				'datetime_format_saved'      => esc_html__( 'Format saved: Dashboard shows:', 'webinar-ignition' ),
				'event_datetime_saved'       => esc_html__( 'Event time saved, Display:', 'webinar-ignition' ),
				'datetime_format_save_error' => esc_html__( 'Could not save format', 'webinar-ignition' ),
				// A-i18n-dialogs: hard-coded alert()/confirm() dialog strings.
				'select_file_first'          => esc_html__( 'Please select a file first.', 'webinar-ignition' ),
				'map_csv_column_required'    => esc_html__( 'Please map at least one CSV column before importing.', 'webinar-ignition' ),
				'map_email_column_required'  => esc_html__( 'Please map the E-Mail column before importing.', 'webinar-ignition' ),
				'renotification_failed'      => esc_html__( 'Re-notification could not be started.', 'webinar-ignition' ),
				'csv_preview_failed'         => esc_html__( 'Failed to preview CSV.', 'webinar-ignition' ),
				'csv_import_failed'          => esc_html__( 'Failed to import CSV.', 'webinar-ignition' ),
				/* translators: Prefix before a raw error message, e.g. "Error: Invalid phone number". Keep trailing space/punctuation. */
				'error_prefix'               => esc_html__( 'Error: ', 'webinar-ignition' ),
				)
			);

			$localizeable_data['eu_tz_identifiers'] = function_exists( 'webinarignition_get_privacy_timezone_identifier_list' )
				? array_values( webinarignition_get_privacy_timezone_identifier_list() )
				: ( function_exists( 'webinarignition_get_eu_timezone_identifier_list' ) ? array_values( webinarignition_get_eu_timezone_identifier_list() ) : array() );
			$localizeable_data['admin_eu_tz_hint_title'] = esc_html__( 'Privacy regions (EU/EEA/UK/CH, Brazil, Canada, US)', 'webinar-ignition' );
			$localizeable_data['admin_eu_tz_hint_text']  = esc_html__( 'Visitors may see privacy-region registration fields based on their browser timezone, which can differ from this webinar timezone. Review Registration → Privacy Policy visibility, webhooks, and custom scripts for consent.', 'webinar-ignition' );

			wp_localize_script(
				'webinarignition-admin',
				'WEBINARIGNITION',
				apply_filters(
					'webinarignition_admin_localizeable_scripts',
					array_merge(
						$this->webinarignition_get_default_localizeable(),
						$localizeable_data
					)
				)
			);
			if ( 'webinarignition_page_webinarignition_settings' === $screen->id ) {

				wp_enqueue_script(
					'webinarignition-settings',
					WEBINARIGNITION_URL . 'assets/webinarignition-settings.js',
					array( 'jquery' ),
					WEBINARIGNITION_VERSION,
					true
				);
			}
			if (
				'toplevel_page_webinarignition-dashboard' !== $screen->id
				|| $wi_needs_shared_editor
			) {
				wp_enqueue_editor();
			}
			if ( 'toplevel_page_webinarignition-dashboard' === $screen->id ) {
				if ( $wi_needs_shared_editor && function_exists( 'wi_enqueue_shared_editor' ) ) {
					wi_enqueue_shared_editor();
				}
				wp_enqueue_script(
					'webinarignition-webinar',
					WEBINARIGNITION_URL . 'assets/webinarignition-webinar.js',
					array( 'jquery', 'wi-moment-compat' ),
					WEBINARIGNITION_VERSION,
					array( 'in_footer' => true )
				);

			wp_enqueue_style(
				'wi-admin-zero-tech',
				WEBINARIGNITION_URL . 'css/wi-admin-zero-tech.css',
				array(),
				function_exists( 'wi_fingerprint_asset_version' ) ? wi_fingerprint_asset_version( 'css/wi-admin-zero-tech.css' ) : WEBINARIGNITION_VERSION
			);
			$wi_status_published_label = str_replace( array( '\\', "'" ), array( '\\\\', "\\'" ), esc_html__( 'Published', 'webinar-ignition' ) );
			$wi_status_draft_label     = str_replace( array( '\\', "'" ), array( '\\\\', "\\'" ), esc_html__( 'Draft', 'webinar-ignition' ) );
			wp_add_inline_style(
				'wi-admin-zero-tech',
				".editTop .toggle-switchy > input + .toggle:before {content:'" . $wi_status_published_label . "';}.editTop .toggle-switchy > input + .toggle:after {content:'" . $wi_status_draft_label . "';}"
			);
				$wi_dashboard_script_deps = array( 'jquery', 'jquery-ui-autocomplete', 'wi-moment-compat' );
				if ( $wi_needs_shared_editor ) {
					$wi_dashboard_script_deps[] = 'wi-shared-editor';
				}
				wp_enqueue_script(
					'webinarignition-admin-dashboard',
					WEBINARIGNITION_URL . 'assets/webinarignition-admin-dashboard.js',
					$wi_dashboard_script_deps,
					// filemtime fingerprint: several hosts served a stale admin JS by path even
					// after a version bump (see wi_fingerprint_asset_version()). Changes here must
					// reach the browser the moment the file changes, not one release later.
					function_exists( 'wi_fingerprint_asset_version' ) ? wi_fingerprint_asset_version( 'assets/webinarignition-admin-dashboard.js' ) : WEBINARIGNITION_VERSION,
					array( 'in_footer' => true )
				);
				// A1110/P2: wiEnsureWpEditorStack() reads wpEditorLoader but the key was never
				// localized, so it always fell through without loading the WP editor stack.
				$wi_editor_loader_src = '';
				$wi_core_scripts      = wp_scripts();
				if ( isset( $wi_core_scripts->registered['editor'] ) && ! empty( $wi_core_scripts->registered['editor']->src ) ) {
					$wi_editor_loader_src = $wi_core_scripts->registered['editor']->src;
				}
				if ( '' === $wi_editor_loader_src ) {
					$wi_editor_loader_src = admin_url( 'js/editor.js' );
				}

				wp_localize_script(
					'webinarignition-admin-dashboard',
					'wiLazyAssets',
					array(
						'wpEditorLoader' => $wi_editor_loader_src,
						'richTextLiteJs' => WEBINARIGNITION_URL . 'assets/wi-rich-text-lite.js',
						'richTextLiteCss' => WEBINARIGNITION_URL . 'css/wi-rich-text-lite.css',
						'sharedEditorJs' => WEBINARIGNITION_URL . 'assets/wi-shared-editor.js',
						'sharedEditorCss' => WEBINARIGNITION_URL . 'css/wi-shared-editor.css',
						'editorVersion' => WEBINARIGNITION_VERSION,
						'needsSharedEditor' => $wi_needs_shared_editor ? '1' : '0',
					)
				);

				wp_localize_script(
					'webinarignition-webinar',
					'WEBINARIGNITION',
					apply_filters(
						'webinarignition_admin_localizeable_scripts',
						array_merge(
							$this->webinarignition_get_default_localizeable(),
							$localizeable_data
						)
					)
				);

				// Localize the script with new data. Should remove this code if not used anywhere.
				// wp_localize_script(
				// 	'webinarignition-admin-dashboard',
				// 	'webinarignition_ajax',
				// 	array(
				// 		'ajax_url' => admin_url( 'admin-ajax.php' ),
				// 		'nonce'    => wp_create_nonce( 'webinarignition_ajax_nonce' ),
				// 	)
				// );
			}

			wp_enqueue_script( 'webinarignition-admin' );
			if ( ! empty( $wi_admin_locale_webinar ) && '' === WebinarignitionManager::webinarignition_get_forced_admin_dashboard_locale() ) {
				WebinarignitionManager::webinarignition_restore_locale( $wi_admin_locale_webinar );
			}
		}
	}
}//end if
