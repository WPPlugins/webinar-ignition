<?php
/**
 * Tier-3 editor settings (#tier3-fields, 2026-09-12).
 *
 * The DISPLAYED tab6/tab8 fields the Tier-1 allowlist and the Tier-2 registry do not cover:
 *  - Live Console (tab6): live_dash_url, live_dash_btn_text, live_console_logo,
 *    live_console_footer_area_content, live_stats.
 *  - WP integration / performance (tab6): wp_head_footer, asset_guard_allowed_plugins.
 *  - Protected access (tab6): blacklist/whitelist, email_verification,
 *    limit_lead_visit, limit_lead_timer.
 *  - Hosts / support staff (tab8): enable_multiple_hosts, enable_support and the two member
 *    lists (host_member_*_N / member_*_N).
 *
 * NOT OFFERED — protected_webinar_redirection was removed 2026-09-12 after a consumer check
 * (grep over inc/, UI/, templates/, vendor/ and assets/ finds no reader at all: only the editor,
 * the campaign defaults and the save allow-list name it). It was writable and came back ok while
 * nothing a participant could see ever changed, so it is gone from the group maps above rather
 * than offered as a silent write; a request that names it is refused (unsupported_field), never a
 * quiet success.
 *
 * RE-ADDED 2026-09-12 (#3, Prüfer): live_stats does have a reader —
 * assets/webinarignition-cta-live-frontend-a312.js (~line 691, shouldInitialize) switches the
 * room's CTA core OFF when live_stats === "disabled". The editor's own option stores
 * "enabled"/"hide" (UI/app/tab6.php:652-659, the [hide] token), a value that JS check can never
 * match, so the AI enum accepts "disabled" as well: that is what actually turns the stats/CTA
 * core off and lets a legacy campaign be corrected. The editor still displays and saves it.
 *
 * Tier 3, part 2 (2026-09-12) — the DISPLAYED design/page fields the part-1 registry and the
 * Tier-1/Tier-2 registries do not cover:
 *  - Shortcodes styles (tab9): custom_templates_styles.
 *  - Banner (tab2): webinar_banner_bg_color, webinar_banner_image. Only these two: the classic
 *    banner really reads them (bg_color in inc/lp/css/webinar_css.php, image in
 *    inc/lp/timeover.php, closed.php, unsubscribed.php, single_lead_notice_page.php and
 *    partials/replay_page/main-headline-area.php). The other two webinar_banner_* fields the
 *    editor displays — bg_style and bg_repeater — are read by NO renderer in the product, so
 *    they are deliberately NOT offered (a write would confirm and change nothing). The
 *    registration-page banner (lp_banner_*) is a DIFFERENT field on tab3 and stays unwritable
 *    here: the editor hides its whole section on a GB campaign
 *    ($wi_hide_legacy_registration_settings), so offering it would only be a dead write on the
 *    format the tool mostly serves.
 *  - Modern tabs (tab2): the webinar_tabs list (name/content/type per tab).
 *  - Page linking (tab9): default_registration_page, custom_registration_page (a LIST of page
 *    ids), custom_thankyou_page, custom_webinar_page, custom_replay_page, custom_closed_page.
 *
 * NOT OFFERED — removed 2026-09-12 after the Prüfer reported "silent success" (F1): the tab2
 * speaker / call-in / live-copy fields webinar_speaker(_color), webinar_callin(_copy/_color/
 * _number/_color2) and webinar_live(_color). The editor displays and stores them, but NO
 * renderer anywhere in the product reads them — verified by grep over inc/lp/**, the
 * templates, JS and CSS: the only hits are the editor itself (UI/app/tab2.php), the campaign
 * defaults (inc/callback2.php) and the save allow-list (class.WebinarignitionManager.php).
 * A write would have been confirmed while the participant saw nothing, so they are gone
 * rather than built (F1: "no field without effect").
 *
 * ONE truth, no second vocabulary:
 * - The group argument name IS the key its read-back uses (live_console, wp_integration,
 *   protected_access, hosts_support, host_members, support_members, design_settings,
 *   banner_settings, design_pages, modern_tabs).
 * - Every key IS the real campaign field name from the editor (UI/app/tab2.php, tab6.php,
 *   tab8.php, tab9.php), so a read-back names the real field.
 *
 * Two write doors, because the fields are NOT equally harmless:
 * - OPEN groups (live_console, design_settings, banner_settings, modern_tabs) ride on
 *   wi_configure_webinar / wi_improve_webinar, like the Tier-2 groups. They only change what
 *   a visitor sees on the host's own funnel/room (copy, colours, images, sidebar tabs).
 * - GATED groups (protected_access, wp_integration, hosts_support, host_members,
 *   support_members, design_pages) are written only through the confirm-gated tool
 *   wi_update_advanced_settings. These are real ACCESS / LOCKOUT / SCRIPT-ALLOW / PAGE-
 *   ROUTING settings: a blacklist can lock participants out, a wrong whitelist can lock
 *   EVERYONE out, asset_guard_allowed_plugins opens the webinar room to third-party scripts,
 *   the member lists CREATE WORDPRESS USERS (host role with publish rights), and a page link
 *   decides WHICH page a participant is sent to. So they demand an explicit host confirmation
 *   (kernel needs_confirm pattern) and the description warns.
 *
 * design_pages only ever accepts pages that already exist: a page id is resolved against
 * get_post() before anything is written, so a typo can never silently point the funnel at
 * nothing.
 *
 * Member lists create their WordPress user exactly like the admin save does
 * (webinarignition_save_additional_hosts / webinarignition_save_support_staff), because a
 * member without a user is invisible in the editor and never receives notifications. An
 * EXISTING user is never touched; a removed member's user is never deleted (§45).
 *
 * Write rules (same as WI_Tier2_Settings):
 * - Only the keys passed change.
 * - An unknown key or an unreadable value refuses the WHOLE map: nothing of THAT group is
 *   written (parts applied earlier in the same call may already stand).
 * - A field the editor only displays for the LIVE branch is refused on an evergreen campaign
 *   instead of being stored as a dead value.
 * - A member list addresses existing rows by their slot as it stands NOW, so deleting one
 *   row re-keys the rest 1..N and never loses or misplaces a member.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WI_Tier3_Settings' ) ) {

	/**
	 * Registry + reader/writer for the Tier-3 editor fields.
	 */
	class WI_Tier3_Settings {

		/**
		 * Hard ceiling for a member list. Each row is a WordPress user; an agent must never be
		 * able to create an unbounded number of accounts from one call.
		 */
		const MAX_MEMBERS = 25;

		/**
		 * The structured map arguments and their canonical campaign field names.
		 * The member lists are list arguments and are handled separately.
		 *
		 * @return array<string,string[]>
		 */
		public static function groups() {
			return array(
				'live_console'     => array(
					'live_dash_url',
					'live_dash_btn_text',
					'live_console_logo',
					'live_console_footer_area_content',
					'live_stats',
				),
				'wp_integration'   => array(
					'wp_head_footer',
					'asset_guard_allowed_plugins',
				),
				'protected_access' => array(
					'secure_access_webinar_blacklisted',
					'secure_access_webinar_whitelisted',
					'email_verification',
					'limit_lead_visit',
					'limit_lead_timer',
				),
				'hosts_support'    => array(
					'enable_multiple_hosts',
					'enable_support',
				),
				// --- Tier 3, part 2 (tab2/tab9 displayed fields) ---
				'design_settings'  => array(
					'custom_templates_styles',
				),
				'banner_settings'  => array(
					'webinar_banner_bg_color',
					'webinar_banner_image',
				),
				'design_pages'     => array(
					'default_registration_page',
					'custom_registration_page',
					'custom_thankyou_page',
					'custom_replay_page',
					'custom_closed_page',
				),
				// --- Tier 3, part 3 (2026-09-12): the last DISPLAYED fields with a real consumer ---
				// Autoresponder form builder (tab3): the field NAMES the hosted AR form posts to the
				// provider, read in inc/lp/ar_form.php (the switch reads every one of these as the
				// hidden input's "name"; ar_custom_date_format formats the date fields).
				'ar_settings'      => array(
					'ar_custom_date_format',
					'ar_privacy_policy',
					'ar_terms_and_conditions',
					'ar_mailing_list',
					'ar_custom_1',
					'ar_custom_2',
					'ar_custom_3',
					'ar_custom_4',
					'ar_custom_5',
					'ar_custom_6',
					'ar_custom_7',
					'ar_custom_8',
					'ar_custom_9',
					'ar_custom_10',
					'ar_custom_11',
					'ar_custom_12',
					'ar_custom_13',
					'ar_custom_14',
					'ar_custom_15',
					'ar_custom_16',
					'ar_custom_17',
					'ar_custom_18',
					'ar_utm',
					'ar_utm_source',
					'ar_webinar_title',
					'ar_webinar_host',
					'ar_webinar_url',
					'ar_webinar_date',
					'ar_webinar_time',
					'ar_webinar_timezone',
					'ar_webinar_registration_date',
					'ar_webinar_registration_time',
					'ar_webinar_date_time',
				),
				// Privacy checkbox label on the registration form (tab3), rendered by
				// inc/lp/partials/registration_page/optin-form-generate.php:1071. Participant-facing
				// wording — confirm-gated, see group_description().
				'privacy_settings' => array(
					'lp_optin_privacy_policy',
				),
				// Grid view image (tab3), read by vendor/webinarignitiongrid/class.wig.php:1537.
				// The field only exists while the Grid add-on is loaded (class_exists WI_GRID);
				// refused otherwise, see field_requirement().
				'grid_settings'    => array(
					'lp_grid_image_url',
				),
			);
		}

		/**
		 * The list arguments: the two member lists (tab8) and the modern-tab list (tab2).
		 *
		 * @return string[]
		 */
		public static function list_args() {
			return array( 'host_members', 'support_members', 'modern_tabs' );
		}

		/**
		 * The member-list arguments (each row is a WordPress user).
		 *
		 * @return string[]
		 */
		public static function member_list_args() {
			return array( 'host_members', 'support_members' );
		}

		/**
		 * All argument names this class owns.
		 *
		 * @return string[]
		 */
		public static function arg_names() {
			return array_merge( array_keys( self::groups() ), self::list_args() );
		}

		/**
		 * The groups the normal configure/improve path may write (no access effect).
		 *
		 * @return string[]
		 */
		public static function open_arg_names() {
			return array( 'live_console', 'design_settings', 'banner_settings', 'modern_tabs', 'grid_settings' );
		}

		/**
		 * The groups only the confirm-gated advanced tool may write.
		 *
		 * @return string[]
		 */
		public static function gated_arg_names() {
			return array( 'protected_access', 'wp_integration', 'hosts_support', 'host_members', 'support_members', 'design_pages', 'ar_settings', 'privacy_settings' );
		}

		/**
		 * @param string $name Argument name.
		 * @return bool
		 */
		public static function is_arg( $name ) {
			return in_array( (string) $name, self::arg_names(), true );
		}

		/**
		 * @param string $name Argument name.
		 * @return bool
		 */
		public static function is_list_arg( $name ) {
			return in_array( (string) $name, self::list_args(), true );
		}

		/**
		 * @param string $name Argument name.
		 * @return bool
		 */
		public static function is_member_arg( $name ) {
			return in_array( (string) $name, self::member_list_args(), true );
		}

		/**
		 * @param string $name Argument name.
		 * @return bool
		 */
		public static function is_gated_arg( $name ) {
			return in_array( (string) $name, self::gated_arg_names(), true );
		}

		/**
		 * The canonical keys of one map argument.
		 *
		 * @param string $arg Argument name.
		 * @return string[]
		 */
		public static function keys( $arg ) {
			$groups = self::groups();
			return isset( $groups[ $arg ] ) ? $groups[ $arg ] : array();
		}

		/**
		 * Per-field metadata: type token, which campaign format displays it, and the concise
		 * description used in the MCP/JSON schema.
		 *
		 * Type tokens: text, html, field_name, url, image_url, csv_slug, csv_domain, enum:<list>,
		 * int:<min>[:<max>], yesno.
		 *
		 * "format": '' = shown on both, 'live' = only the live (non-auto) editor branch,
		 * 'evergreen' = only the evergreen/auto branch.
		 *
		 * @param string $key Canonical campaign field name.
		 * @return array{type:string,format:string,desc:string}
		 */
		public static function field_meta( $key ) {
			static $meta = null;
			if ( null === $meta ) {
				$meta = array(
					// --- Live Console (tab6) ---
					'live_dash_url'                    => array( 'url', 'live', 'LIVE only: the host\'s own meeting room link (Zoom, Teams, any URL), shown as a button in the live console. Empty means the button opens the built-in chat about meetings and streaming.' ),
					'live_dash_btn_text'               => array( 'text', 'live', 'LIVE only: label of that button. Default: "Built in: meetings and streaming".' ),
					'live_console_logo'                => array( 'image_url', '', 'Logo URL shown on the host\'s live console page (empty = WebinarIgnition default).' ),
					'live_console_footer_area_content' => array( 'html', '', 'HTML for the bottom of the live console page. The token {{currentYear}} is replaced with the current year.' ),
					'live_stats'                       => array( 'enum:enabled,disabled,hide', 'live', 'LIVE only (refused on an evergreen/Auto campaign, where it has no effect: assets/webinarignition-cta-live-frontend-a312.js, shouldInitialize, only runs while webinar_date !== "AUTO"). Live participant statistics in the room. The room\'s CTA core only switches off on "disabled"; the editor\'s own option stores "enabled"/"hide", which that check never matches. Use "disabled" to really turn it off ("enabled" is the default; the legacy "hide" stays accepted so an old value can be read back and re-written).' ),
					// --- WP integration / performance (tab6) ---
					'wp_head_footer'                   => array( 'enum:disabled,enabled', '', 'Let other plugins inject their scripts/styles into WebinarIgnition pages: "disabled" (default) or "enabled". SECURITY-RELEVANT: enabling hands page rendering to any active plugin.' ),
					'asset_guard_allowed_plugins'      => array( 'csv_slug', '', 'Comma-separated plugin folder slugs or script handle prefixes that MAY load in the live room / replay (e.g. "chaty-pro, woocommerce"). SECURITY-RELEVANT: every listed prefix is exempt from the asset guard, so a listed plugin can run its scripts in front of participants. Empty = nothing allowed.' ),
					// --- Protected access (tab6) ---
					'secure_access_webinar_blacklisted' => array( 'csv_domain', '', 'Comma-separated domains/email fragments that may NOT register (matched against the email). SECURITY-RELEVANT: can lock participants out. Empty = no blacklist.' ),
					'secure_access_webinar_whitelisted' => array( 'csv_domain', '', 'Comma-separated domains/email fragments allowed to register; when set, EVERYONE else is refused. SECURITY-RELEVANT: an incomplete list locks all other participants out. Empty = no whitelist.' ),
					'email_verification'               => array( 'enum:global,no,yes', '', 'Email verification on registration: "global" (use the site setting), "no" (off) or "yes" (on). SECURITY-RELEVANT: turning it off lowers the registration barrier.' ),
					'limit_lead_visit'                 => array( 'enum:enabled,disabled', '', 'Allow a webinar to be watched from ONE device only (protects shared links): "enabled" or "disabled" (default). SECURITY-RELEVANT: participants sharing a link are turned away.' ),
					'limit_lead_timer'                 => array( 'int:10:3600', '', 'Seconds before a visitor is redirected to the registration page when limit_lead_visit applies (minimum 10, default 30, max 3600).' ),
					// --- Hosts / support (tab8) ---
					'enable_multiple_hosts'            => array( 'yesno', '', 'Additional hosts besides the main host: "yes" or "no". Only takes effect with the host_members list.' ),
					'enable_support'                   => array( 'yesno', '', 'Support staff who may answer questions: "yes" or "no". Only takes effect with the support_members list.' ),
					// --- Shortcodes styles (tab9) ---
					'custom_templates_styles'          => array( 'enum:on,off', '', 'WebinarIgnition shortcode styles on the funnel pages: "on" (ship the built-in styles) or "off" (style everything yourself).' ),
					// --- Banner (tab2, classic template) — only the two fields a renderer reads ---
					'webinar_banner_bg_color'          => array( 'color', '', 'Background colour of the classic page\'s top banner area, .topArea (empty = white).' ),
					'webinar_banner_image'             => array( 'image_url', '', 'Banner/logo image URL, centred in the banner on the classic ended/unsubscribed/single-lead/replay pages (empty = none).' ),
					// --- Page linking (tab9) ---
					'default_registration_page'        => array( 'page_id', '', 'The registration page this campaign uses by default (an EXISTING WordPress page id; empty = the campaign default). CAUTION: this decides which page participants land on.' ),
					'custom_registration_page'         => array( 'page_id_list', '', 'The registration pages attached to this campaign, as a LIST of existing WordPress page ids (empty = clear). This is the multi-select of the registration pages panel; default_registration_page picks the one that is actually used.' ),
					'custom_thankyou_page'             => array( 'page_id', '', 'The thank-you page linked to this campaign (an existing page id; empty = the campaign\'s automatic/default thank-you page).' ),
					'custom_replay_page'               => array( 'page_id', '', 'The replay page linked to this campaign (an existing page id; empty = clear).' ),
					'custom_closed_page'               => array( 'page_id', 'live', 'The closed/ended page linked to this campaign (an existing page id; empty = clear). LIVE only — an evergreen/Auto campaign has no closed-page slot.' ),
					// --- Autoresponder form builder (tab3), part 3 ---
					'ar_custom_date_format'            => array( 'text', '', 'PHP date format the hosted AR form posts its date fields in, e.g. "m/d/Y" (read in inc/lp/ar_form.php:39; empty = the service example / not-set).' ),
					'ar_privacy_policy'                => array( 'field_name', '', 'The AR form FIELD NAME your provider expects for the privacy-policy consent (e.g. "privacy"). This is the hidden input\'s name, NOT the checkbox text.' ),
					'ar_terms_and_conditions'          => array( 'field_name', '', 'The AR form FIELD NAME your provider expects for the terms-&-conditions consent. A field name, not the visible wording.' ),
					'ar_mailing_list'                  => array( 'field_name', '', 'The AR form FIELD NAME your provider expects for the mailing-list opt-in. A field name, not the visible wording.' ),
					'ar_utm'                           => array( 'field_name', '', 'The AR form FIELD NAME that carries the combined UTM string (source+medium+campaign+term+content).' ),
					'ar_utm_source'                    => array( 'field_name', '', 'The AR form FIELD NAME that carries utm_source.' ),
					// --- Privacy checkbox label (tab3) — participant-facing wording ---
					'lp_optin_privacy_policy'          => array( 'html', '', 'The privacy-checkbox label on the registration form (HTML, e.g. I agree to the <a href="…">Privacy Policy</a>). PARTICIPANT-FACING WORDING: written only through wi_update_advanced_settings with confirm:true — tell the host exactly what the participant will read and never invent a legal promise. Empty = the built-in default.' ),
					// --- Grid view image (tab3) ---
					'lp_grid_image_url'                => array( 'image_url', '', 'Image shown for this webinar in the Grid view, ideally 275×200 (read by vendor/webinarignitiongrid/class.wig.php:1537). Only meaningful while the Grid add-on is active — refused otherwise.' ),
				);
				// Auto-generated AR form field names: one per optional registration field and one
				// per webinar detail the AR form posts. All read in inc/lp/ar_form.php as the
				// hidden input's "name"; ar_custom_N renders only while it is in ar_fields_order.
				for ( $ar_i = 1; $ar_i <= 18; $ar_i++ ) {
					$meta[ 'ar_custom_' . $ar_i ] = array( 'field_name', '', 'The AR form FIELD NAME your provider expects for registration form field ' . $ar_i . '. Rendered only while this field is part of the form\'s field list.' );
				}
				$meta['ar_webinar_title']             = array( 'field_name', '', 'The AR form FIELD NAME posted for the webinar title (the value is this webinar\'s real title).' );
				$meta['ar_webinar_host']              = array( 'field_name', '', 'The AR form FIELD NAME posted for the webinar host name.' );
				$meta['ar_webinar_url']               = array( 'field_name', '', 'The AR form FIELD NAME posted for the webinar URL (the product currently posts it empty).' );
				$meta['ar_webinar_date']              = array( 'field_name', '', 'The AR form FIELD NAME posted for the webinar date (formatted with ar_custom_date_format).' );
				$meta['ar_webinar_time']              = array( 'field_name', '', 'The AR form FIELD NAME posted for the webinar start time.' );
				$meta['ar_webinar_timezone']          = array( 'field_name', '', 'The AR form FIELD NAME posted for the webinar timezone.' );
				$meta['ar_webinar_registration_date'] = array( 'field_name', '', 'The AR form FIELD NAME posted for the lead\'s registration date.' );
				$meta['ar_webinar_registration_time'] = array( 'field_name', '', 'The AR form FIELD NAME posted for the lead\'s registration time.' );
				$meta['ar_webinar_date_time']         = array( 'field_name', '', 'The AR form FIELD NAME for the combined date & time (read by inc/lp/ar_form.php:136; the product currently posts it empty).' );
			}
			if ( ! isset( $meta[ $key ] ) ) {
				return array( 'type' => 'text', 'format' => '', 'desc' => '' );
			}
			return array(
				'type'   => $meta[ $key ][0],
				'format' => $meta[ $key ][1],
				'desc'   => $meta[ $key ][2],
			);
		}

		/**
		 * A concise one-sentence description for one group argument.
		 *
		 * @param string $arg Argument name.
		 * @return string
		 */
		public static function group_description( $arg ) {
			$shared = ' Only the keys you pass change; an unknown key or an unreadable value refuses the WHOLE map (nothing of that group is written; parts applied earlier in the same call may stand). Confirm from the read-back (wi_get_webinar/wi_status "%s").';
			switch ( $arg ) {
				case 'live_console':
					return 'Live-Console display fields (tab6) by their real campaign field name.' . sprintf( $shared, 'live_console' ) . ' live_dash_url, live_dash_btn_text and live_stats are LIVE only (an evergreen/auto webinar has no streaming dashboard, and live_stats has no reader there — a312.js only runs while webinar_date !== "AUTO"). live_stats turns the room\'s live participant stats / CTA core off with "disabled".';
				case 'protected_access':
					return 'Protected access (tab6): blacklist/whitelist, email verification and the single-lead limit.' . sprintf( $shared, 'protected_access' ) . ' SECURITY-RELEVANT — these settings can lock participants out. They are written only through wi_update_advanced_settings with confirm:true.';
				case 'wp_integration':
					return 'WP integration / performance (tab6): wp_head_footer and the asset guard allow-list.' . sprintf( $shared, 'wp_integration' ) . ' SECURITY-RELEVANT — wp_head_footer lets other plugins inject scripts, asset_guard_allowed_plugins exempts plugins from the room guard. Written only through wi_update_advanced_settings with confirm:true.';
				case 'hosts_support':
					return 'The additional-hosts and support-staff switches (tab8).' . sprintf( $shared, 'hosts_support' ) . ' Written only through wi_update_advanced_settings with confirm:true; pair them with host_members / support_members.';
				case 'design_settings':
					return 'Shortcode styles (tab9): whether WebinarIgnition ships its own styles on the funnel pages.' . sprintf( $shared, 'design_settings' );
				case 'banner_settings':
					return 'The classic webinar page\'s top banner (tab2): background colour and the centred banner/logo image. Both are read by a renderer (the colour by inc/lp/css/webinar_css.php, the image by the classic ended/unsubscribed/single-lead/replay pages), so a write is visible. The two other banner fields the editor shows (bg_style, bg_repeater) are deliberately absent — no renderer reads them.' . sprintf( $shared, 'banner_settings' );
				case 'design_pages':
					return 'PAGE LINKING (tab9): which WordPress page this campaign uses for registration, thank-you, replay and the closed state.' . sprintf( $shared, 'design_pages' ) . ' Every value must be the id of a page that already EXISTS (a wrong id is refused, never stored). CAUTION — this decides which page a participant is actually sent to: written only through wi_update_advanced_settings with confirm:true, and the host should confirm the named pages. default_registration_page and custom_closed_page are the ones a visitor notices first. The editor\'s "custom_webinar_page" is NOT writable — the product strips that field on every load (the room is modern-only; the room page is resolved by the router).';
				case 'ar_settings':
					return 'The autoresponder form builder (tab3): the FIELD NAMES the hosted AR form posts to the provider, plus ar_custom_date_format.' . sprintf( $shared, 'ar_settings' ) . ' Each value is a name your provider expects (e.g. "privacy" or "utm_source"), read in inc/lp/ar_form.php as the hidden input\'s name; a field only renders while it is part of the form\'s field list (ar_fields_order, set by wi_set_autoresponder). Needs the same paid plan as the autoresponder integration. Written only through wi_update_advanced_settings with confirm:true. The core mappings (ar_url, ar_name, ar_lname, ar_email, ar_phone, ar_fields_order) stay on wi_set_autoresponder; the RAW opt-in code (ar_code) is deliberately NOT offered — no renderer reads it, only the editor\'s JS parses it while a human types.';
				case 'privacy_settings':
					return 'The privacy-checkbox label on the registration form (tab3).' . sprintf( $shared, 'privacy_settings' ) . ' lp_optin_privacy_policy is PARTICIPANT-FACING WORDING (HTML allowed): it is what a visitor reads and ticks. Written only through wi_update_advanced_settings with confirm:true — state plainly what the participant will read, never invent a legal promise, and prefer to keep the host\'s own wording.';
				case 'grid_settings':
					return 'The Grid-view image for this campaign (tab3).' . sprintf( $shared, 'grid_settings' ) . ' Only meaningful while the Grid add-on is active (the field is refused otherwise, so a write never confirms while nothing can show it).';
			}
			return '';
		}

		/**
		 * A concise description for one member list argument.
		 *
		 * @param string $arg Argument name.
		 * @return string
		 */
		public static function list_description( $arg ) {
			if ( 'modern_tabs' === $arg ) {
				return 'The MODERN WEBINAR TABS (tab2 sidebar tabs) as a list of row operations. Only the rows you pass change; an unknown key or an unreadable value refuses the WHOLE list (nothing is written). Each tab has a "name" (the tab label) and "content" (HTML or shortcodes shown in the tab) plus an optional "type" ("editor_tab" default, "qa_tab" for the built-in Q/A tab, "giveaway_tab" for the gift tab). An omitted "slot" APPENDS a new tab; a named "slot" updates exactly that existing tab; "delete":true with a slot removes it. Slots address the list as it stands NOW, so deleting one row never shifts another onto the wrong tab. Read it back as "modern_tabs".';
			}
			$host    = ( 'host_members' === $arg );
			$role    = $host ? 'an additional host (WordPress role "webinarignition_host", may edit and publish)' : 'a support-staff member (WordPress role "subscriber" plus a support token)';
			$switch  = $host ? 'enable_multiple_hosts' : 'enable_support';
			return sprintf(
				'The %s list (tab8). Each entry adds, updates or removes one member: %s. An omitted "slot" APPENDS a new member; a named "slot" updates exactly that existing member; "delete":true with a slot removes it. Slots address the list as it stands NOW, so deleting one row never shifts another onto the wrong member. A member is identified by email; first_name/last_name are optional. At most %d members — updates and removals are always allowed, only GROWING the list beyond that (or beyond its current size) is refused. CONFIRM REQUIRED (wi_update_advanced_settings confirm:true) — creating a member also CREATES A WORDPRESS USER with that email (never touches/deletes an existing one). Users are only created while hosts_support.%s is "yes". Only the entries you pass change; an unknown key or unreadable value refuses the WHOLE list (nothing is written).',
				$host ? 'additional-host' : 'support-staff',
				$role,
				self::MAX_MEMBERS,
				$switch
			);
		}

		/**
		 * JSON schema for one argument (MCP/function-calling ready).
		 *
		 * @param string $arg Argument name.
		 * @return array
		 */
		public static function arg_spec( $arg ) {
			if ( self::is_list_arg( $arg ) ) {
				if ( 'modern_tabs' === $arg ) {
					return array(
						'type'        => 'array',
						'description' => self::list_description( $arg ),
						'items'       => array(
							'type'       => 'object',
							'additionalProperties' => false,
							'properties' => array(
								'slot'    => array( 'type' => 'integer', 'description' => 'Which existing tab (1 = the first). Omit it to append a new one.' ),
								'delete'  => array( 'type' => 'boolean', 'description' => 'Remove that existing tab (requires slot). Only true removes; false or an omitted value never removes.' ),
								'name'    => array( 'type' => 'string', 'description' => 'The tab label (keep it short).' ),
								'content' => array( 'type' => 'string', 'description' => 'The tab content — HTML or shortcodes.' ),
								'type'    => array( 'type' => 'string', 'enum' => array( 'editor_tab', 'qa_tab', 'giveaway_tab' ), 'description' => 'Tab kind: "editor_tab" (default, custom content) | "qa_tab" (built-in Q/A) | "giveaway_tab" (gift tab). Omit on an update to keep the existing kind.' ),
							),
						),
					);
				}
				return array(
					'type'        => 'array',
					'description' => self::list_description( $arg ),
					'items'       => array(
						'type'       => 'object',
						'additionalProperties' => false,
						'properties' => array(
							'slot'       => array( 'type' => 'integer', 'description' => 'Which existing member (1 = the first). Omit it to append a new one.' ),
							'delete'     => array( 'type' => 'boolean', 'description' => 'Remove that existing member (requires slot). Only true removes; false or an omitted value never removes.' ),
							'email'      => array( 'type' => 'string', 'description' => 'The member\'s email address — the identity of the member.' ),
							'first_name' => array( 'type' => 'string', 'description' => 'First name (optional).' ),
							'last_name'  => array( 'type' => 'string', 'description' => 'Last name (optional).' ),
						),
					),
				);
			}
			$keys  = self::keys( $arg );
			$props = array();
			foreach ( $keys as $key ) {
				$meta = self::field_meta( $key );
				$type = $meta['type'];
				$prop = array( 'description' => $meta['desc'] );
				if ( 0 === strpos( $type, 'int:' ) ) {
					$prop['type'] = 'integer';
				} elseif ( 0 === strpos( $type, 'enum:' ) ) {
					$prop['type'] = 'string';
					$prop['enum'] = explode( ',', substr( $type, 5 ) );
				} elseif ( 'page_id' === $type ) {
					// Bewusst eine type-Union (integer|string), wie "id" in wi_configure_webinar:
					// eine Page-id kommt als Zahl, "" zum Leeren als String. Kein anyOf (gleiche
					// Mehrdeutigkeit, mehr Verschachtelung); Claude/ChatGPT reichen das durch.
					$prop['type'] = array( 'integer', 'string' );
				} elseif ( 'page_id_list' === $type ) {
					$prop['type']  = 'array';
					$prop['items'] = array( 'type' => 'integer', 'description' => 'An existing WordPress page id.' );
				} else {
					$prop['type'] = 'string';
				}
				$props[ $key ] = $prop;
			}
			return array(
				'type'        => 'object',
				'additionalProperties' => false,
				'description' => self::group_description( $arg ),
				'properties'  => $props,
			);
		}

		/**
		 * #Schreib-Harness (2026-09-13): the READ-ONLY twin of apply() — validate every provided
		 * value of one group BEFORE the kernel calls the callback, so a bad value refuses the
		 * whole call with its field name and expected shape and NOTHING is written. Uses the same
		 * private sanitize() as apply() (page-id fields included), so the type rules cannot drift;
		 * the format/requirement checks that need the campaign object stay in apply().
		 *
		 * @param string $arg         Argument name (one of arg_names()).
		 * @param mixed  $raw         The map / list.
		 * @param int    $campaign_id Campaign the call is about (for the page-id reader).
		 * @return true|string True when every provided value is readable, else the expected shape.
		 */
		public static function validate_map( $arg, $raw, $campaign_id = 0 ) {
			if ( ! is_array( $raw ) ) {
				return self::is_list_arg( $arg ) ? 'expected a LIST of entries' : 'expected an object/map of field names';
			}
			if ( self::is_list_arg( $arg ) ) {
				return self::validate_list_map( $arg, $raw, $campaign_id );
			}
			$keys = self::keys( $arg );
			foreach ( array_keys( $raw ) as $k ) {
				if ( ! in_array( (string) $k, $keys, true ) ) {
					return 'expected only these fields: ' . implode( ', ', $keys );
				}
			}
			foreach ( $keys as $key ) {
				if ( ! array_key_exists( $key, $raw ) ) {
					continue;
				}
				$meta  = self::field_meta( $key );
				$value = self::sanitize( $meta['type'], $raw[ $key ], $campaign_id, self::page_role_for_key( $key ) );
				if ( empty( $value['ok'] ) ) {
					return sprintf( '%s: expected %s', $key, $value['expected'] );
				}
			}
			return true;
		}

		/**
		 * The read-only twin of the member/tab list handling in apply(). Slot existence is NOT
		 * checked here (it needs the campaign's current list), so the writer still owns that part —
		 * a bad slot is refused there with the same invalid_value code.
		 *
		 * @param string $arg         List argument name.
		 * @param array  $raw         List of row operations.
		 * @param int    $campaign_id Campaign the call is about.
		 * @return true|string
		 */
		private static function validate_list_map( $arg, $raw, $campaign_id ) {
			unset( $campaign_id );
			if ( ! self::is_list( $raw ) ) {
				return 'expected a LIST of row objects';
			}
			$member  = self::is_member_arg( $arg );
			$allowed = $member ? array( 'slot', 'delete', 'email', 'first_name', 'last_name' ) : array( 'slot', 'delete', 'name', 'content', 'type' );
			$position = 0;
			foreach ( $raw as $entry ) {
				$position++;
				if ( ! is_array( $entry ) ) {
					return $arg . '[' . $position . ']: expected an object';
				}
				foreach ( array_keys( $entry ) as $k ) {
					if ( ! in_array( (string) $k, $allowed, true ) ) {
						return $arg . '[' . $position . ']: expected only these fields: ' . implode( ', ', $allowed );
					}
				}
				if ( array_key_exists( 'slot', $entry ) && ( ! is_numeric( $entry['slot'] ) || (int) $entry['slot'] < 1 ) ) {
					return $arg . '[' . $position . '].slot: expected an integer >= 1';
				}
				if ( array_key_exists( 'delete', $entry ) ) {
					// Hinweis 3 (Pruefer 2026-09-20): der Writer (apply()) laesst JEDES erkannte
					// Switch-Wort durch und loescht nur bei true — "no"/"off"/"false"/"" heisst
					// "nicht loeschen". validate_map darf darum nur ein UNERKANNTES Wort abweisen,
					// nicht ein falsy Switch-Wort (das war der Fund: "delete":"no" wurde abgelehnt,
					// obwohl der Writer es als "nicht loeschen" akzeptiert).
					$flag = self::switch_flag( $entry['delete'] );
					if ( null === $flag ) {
						return $arg . '[' . $position . '].delete: expected a switch like true or false (or omit it to keep the row)';
					}
				}
				foreach ( $entry as $field => $value ) {
					if ( in_array( (string) $field, array( 'slot', 'delete' ), true ) ) {
						continue;
					}
					$res = $member
						? self::sanitize_member_field( (string) $field, $value )
						: self::sanitize_tab_field( (string) $field, $value );
					if ( empty( $res['ok'] ) ) {
						return sprintf( '%s[%d].%s: expected %s', $arg, $position, $field, $res['expected'] );
					}
				}
			}
			return true;
		}

		/**
		 * Write every Tier-3 argument present in $args onto the campaign object.
		 *
		 * @param object              $webinar   Campaign object (mutated on success).
		 * @param array<string,mixed> $args      Full tool args.
		 * @param string              $type_hint 'live'|'evergreen' when the create path knows it, else ''.
		 * @param string[]|null       $only      Limit to these argument names (null = all).
		 * @return array{error:array|null,changed:string[],attempted:string[],results:array<string,mixed>,touched_lists:string[]}
		 */
		public static function apply_all( $webinar, $args, $type_hint = '', $only = null ) {
			$res = array(
				'error'         => null,
				'changed'       => array(),
				'attempted'     => array(),
				'results'       => array(),
				'touched_lists' => array(),
			);
			if ( ! is_object( $webinar ) || ! is_array( $args ) ) {
				return $res;
			}
			$names = ( null === $only ) ? self::arg_names() : array_values( (array) $only );
			foreach ( $names as $arg ) {
				if ( ! array_key_exists( $arg, $args ) ) {
					continue;
				}
				$raw = $args[ $arg ];
				if ( ! is_array( $raw ) ) {
					$res['error'] = array(
						'code'    => 'invalid_value',
						'message' => self::is_list_arg( $arg )
							? sprintf( 'The "%s" field must be a LIST of member entries (got %s).', $arg, gettype( $raw ) )
							: sprintf( 'The "%s" field must be an object/map of field names (got %s).', $arg, gettype( $raw ) ),
					);
					return $res;
				}
				if ( empty( $raw ) ) {
					continue;
				}
				$one = self::apply( $webinar, $raw, $arg, $type_hint );
				$err = self::error_for( $one, $arg );
				if ( null !== $err ) {
					$res['error'] = $err;
					return $res;
				}
				$res['changed']     = array_merge( $res['changed'], $one['changed'] );
				$res['attempted'][] = $arg;
				$res['results'][ $arg ] = self::readback( $webinar, $arg );
				if ( self::is_member_arg( $arg ) ) {
					$res['touched_lists'][] = $arg;
				}
			}
			return $res;
		}

		/**
		 * Apply ONE map (or member list) to the campaign object. Validates everything BEFORE
		 * the first write, so an invalid map/list changes nothing.
		 *
		 * @param object              $webinar   Campaign object (mutated on success).
		 * @param array<string,mixed> $raw       The map / list.
		 * @param string              $arg       Argument name.
		 * @param string              $type_hint 'live'|'evergreen'|''.
		 * @return array{changed:string[],unknown_keys:string[],invalid:array<string,string>}
		 */
		public static function apply( $webinar, $raw, $arg, $type_hint = '' ) {
			if ( 'modern_tabs' === $arg ) {
				return self::apply_webinar_tabs( $webinar, $raw );
			}
			if ( self::is_list_arg( $arg ) ) {
				return self::apply_member_list( $webinar, $raw, $arg );
			}
			$empty = array(
				'changed'      => array(),
				'unknown_keys' => array(),
				'invalid'      => array(),
			);
			$keys = self::keys( $arg );
			if ( ! is_object( $webinar ) || ! is_array( $raw ) || empty( $raw ) || empty( $keys ) ) {
				return $empty;
			}
			$unknown = array();
			foreach ( array_keys( $raw ) as $k ) {
				if ( ! in_array( (string) $k, $keys, true ) ) {
					$unknown[] = (string) $k;
				}
			}
			$is_evergreen = self::is_evergreen( $webinar, $type_hint );
			// F3: page links are validated against the SAME gates the router applies, so a stored
			// page is one a participant can really be sent to. The campaign id feeds the public
			// reachability check; registration fields additionally reject a page the product
			// reserves for the thank-you/ended surface.
			$campaign_id  = isset( $webinar->id ) ? (int) $webinar->id : 0;
			$invalid      = array();
			$clean        = array();
			foreach ( $keys as $key ) {
				if ( ! array_key_exists( $key, $raw ) ) {
					continue;
				}
				$meta = self::field_meta( $key );
				if ( 'live' === $meta['format'] && $is_evergreen ) {
					$invalid[ $key ] = 'a LIVE campaign (this is an evergreen/auto webinar)';
					continue;
				}
				if ( 'evergreen' === $meta['format'] && ! $is_evergreen ) {
					$invalid[ $key ] = 'an EVERGREEN/Auto campaign (this is a live webinar)';
					continue;
				}
				// #tier3c-fields: a field whose editor slot only exists under a site condition
				// (the Grid image without the Grid add-on) is refused there instead of being
				// stored as a dead value (F1: no field without effect).
				$requirement = self::field_requirement( $key );
				if ( '' !== $requirement ) {
					$invalid[ $key ] = $requirement;
					continue;
				}
				$value = self::sanitize( $meta['type'], $raw[ $key ], $campaign_id, self::page_role_for_key( $key ) );
				if ( ! empty( $value['ok'] ) ) {
					$clean[ $key ] = $value['value'];
				} else {
					$invalid[ $key ] = $value['expected'];
				}
			}
			if ( ! empty( $unknown ) || ! empty( $invalid ) ) {
				$empty['unknown_keys'] = $unknown;
				$empty['invalid']      = $invalid;
				return $empty;
			}
			$changed = array();
			foreach ( $clean as $key => $value ) {
				$before = isset( $webinar->{$key} ) ? $webinar->{$key} : null;
				$same   = ( is_array( $before ) || is_object( $before ) )
					? ( wp_json_encode( $before ) === wp_json_encode( $value ) )
					: ( self::to_string( $before ) === self::to_string( $value ) );
				if ( ! $same ) {
					$webinar->{$key} = $value;
					$changed[]       = $key;
				}
			}
			$empty['changed'] = $changed;
			return $empty;
		}

		/**
		 * Apply one member list. Slots address the list as it stands NOW; an omitted slot
		 * appends. The final list is re-keyed 1..N and the count field rewritten, so a delete
		 * never leaves a hole or loses a member.
		 *
		 * @param object $webinar Campaign object (mutated on success).
		 * @param array  $raw     List of row operations.
		 * @param string $arg     host_members | support_members.
		 * @return array{changed:string[],unknown_keys:string[],invalid:array<string,string>}
		 */
		private static function apply_member_list( $webinar, $raw, $arg ) {
			$out = array(
				'changed'      => array(),
				'unknown_keys' => array(),
				'invalid'      => array(),
			);
			if ( ! is_object( $webinar ) || ! is_array( $raw ) ) {
				return $out;
			}
			if ( ! self::is_list( $raw ) ) {
				$out['invalid'][ $arg ] = 'a LIST of member entries like [{"email":"a@b.com","first_name":"A","last_name":"B"}] (a single object was sent)';
				return $out;
			}
			$prefix    = self::list_prefix( $arg );
			$count_key = self::list_count_key( $arg );
			$orig      = self::member_rows_raw( $webinar, $prefix, $count_key );
			$count     = count( $orig );
			$ops       = array();
			$invalid   = array();
			$unknown   = array();
			$allowed   = array( 'slot', 'delete', 'email', 'first_name', 'last_name' );
			$position  = 0;
			foreach ( $raw as $entry ) {
				$position++;
				if ( ! is_array( $entry ) ) {
					$invalid[ $arg . '[' . $position . ']' ] = 'an object';
					continue;
				}
				foreach ( array_keys( $entry ) as $k ) {
					if ( ! in_array( (string) $k, $allowed, true ) ) {
						$unknown[] = $arg . '[' . $position . '].' . (string) $k;
					}
				}
				$op = array( 'fields' => array() );
				if ( array_key_exists( 'slot', $entry ) ) {
					if ( ! is_numeric( $entry['slot'] ) || (int) $entry['slot'] < 1 ) {
						$invalid[ $arg . '[' . $position . '].slot' ] = 'an integer >= 1';
					} else {
						$op['slot'] = (int) $entry['slot'];
					}
				}
				if ( array_key_exists( 'delete', $entry ) ) {
					$flag = self::switch_flag( $entry['delete'] );
					if ( null === $flag ) {
						$shown                  = is_scalar( $entry['delete'] ) ? (string) $entry['delete'] : gettype( $entry['delete'] );
						$invalid[ $arg . '[' . $position . '].delete' ] = 'a switch like true or false ("' . substr( $shown, 0, 20 ) . '" was sent)';
					} elseif ( $flag ) {
						$op['delete'] = true;
						if ( empty( $op['slot'] ) ) {
							$invalid[ $arg . '[' . $position . '].slot' ] = 'required together with delete';
						}
					}
				}
				foreach ( array( 'email', 'first_name', 'last_name' ) as $field ) {
					if ( ! array_key_exists( $field, $entry ) ) {
						continue;
					}
					$value = self::sanitize_member_field( $field, $entry[ $field ] );
					if ( ! empty( $value['ok'] ) ) {
						$op['fields'][ $field ] = $value['value'];
					} else {
						$invalid[ $arg . '[' . $position . '].' . $field ] = $value['expected'];
					}
				}
				// A non-delete entry that does NOT address an existing row must name the email
				// (it is the identity of the new member).
				if ( empty( $op['delete'] ) ) {
					$slot_ok = isset( $op['slot'] ) && $op['slot'] >= 1 && $op['slot'] <= $count;
					$has_mail = isset( $op['fields']['email'] ) && '' !== $op['fields']['email'];
					if ( ! $has_mail && ! $slot_ok ) {
						$invalid[ $arg . '[' . $position . '].email' ] = 'an email address (required to add a member)';
					}
				}
				$ops[] = $op;
			}
			// Addresses are checked against the ORIGINAL list, before anything is written.
			foreach ( $ops as $i => $op ) {
				if ( ! isset( $op['slot'] ) ) {
					continue;
				}
				$slot = (int) $op['slot'];
				if ( $slot < 1 || $slot > $count ) {
					$invalid[ $arg . '[' . ( $i + 1 ) . '].slot' ] = ( $count > 0 )
						? sprintf( 'an existing member 1-%d (omit the slot to add a new one)', $count )
						: 'no existing member to address (omit the slot to add one)';
				}
			}
			if ( ! empty( $unknown ) || ! empty( $invalid ) ) {
				$out['unknown_keys'] = $unknown;
				$out['invalid']      = $invalid;
				return $out;
			}
			// Build the final list.
			$working  = $orig;
			$deleted  = array();
			$appended = array();
			foreach ( $ops as $op ) {
				if ( ! empty( $op['delete'] ) ) {
					$deleted[ (int) $op['slot'] - 1 ] = true;
					continue;
				}
				if ( isset( $op['slot'] ) ) {
					$idx             = (int) $op['slot'] - 1;
					$row             = isset( $working[ $idx ] ) ? $working[ $idx ] : array();
					$working[ $idx ] = array_merge( $row, $op['fields'] );
				} else {
					$appended[] = array_merge(
						array( 'email' => '', 'first_name' => '', 'last_name' => '' ),
						$op['fields']
					);
				}
			}
			$final = array();
			foreach ( $working as $i => $row ) {
				if ( isset( $deleted[ $i ] ) ) {
					continue;
				}
				$final[] = $row;
			}
			foreach ( $appended as $row ) {
				$final[] = $row;
			}
			// Only a GROWING list is capped. A list the editor already saved with more than
			// MAX_MEMBERS must stay editable through the agent: deleting or changing a member
			// never hits the ceiling — only an operation that grows it beyond its current size
			// (or beyond MAX_MEMBERS, whichever is higher) is refused.
			$ceiling = max( $count, self::MAX_MEMBERS );
			if ( count( $final ) > $ceiling ) {
				$out['invalid'][ $arg ] = sprintf( 'at most %d members (the list would grow to %d)', $ceiling, count( $final ) );
				return $out;
			}
			// No two members may share an email — the editor and the notification loop both
			// identify a member by it.
			$seen = array();
			foreach ( $final as $i => $row ) {
				$email = strtolower( trim( (string) ( isset( $row['email'] ) ? $row['email'] : '' ) ) );
				if ( '' === $email ) {
					continue;
				}
				if ( isset( $seen[ $email ] ) ) {
					$out['invalid'][ $arg . '[' . ( $i + 1 ) . '].email' ] = 'a unique email (also used by member ' . $seen[ $email ] . ')';
					return $out;
				}
				$seen[ $email ] = $i + 1;
			}
			// Write: re-key 1..N, clear stale higher slots.
			$changed   = array();
			$old_count = isset( $webinar->{$count_key} ) ? (int) $webinar->{$count_key} : 0;
			$scan_max  = max( $old_count, count( $final ), self::member_max_index( $webinar, $prefix ) );
			for ( $x = count( $final ) + 1; $x <= $scan_max; $x++ ) {
				foreach ( array( 'email', 'first_name', 'last_name' ) as $field ) {
					$key = $prefix . $field . '_' . $x;
					if ( property_exists( $webinar, $key ) ) {
						unset( $webinar->{$key} );
						$changed[] = $key;
					}
				}
			}
			foreach ( $final as $i => $row ) {
				$x = $i + 1;
				foreach ( array( 'email', 'first_name', 'last_name' ) as $field ) {
					$key    = $prefix . $field . '_' . $x;
					$value  = isset( $row[ $field ] ) ? (string) $row[ $field ] : '';
					$before = property_exists( $webinar, $key ) ? (string) $webinar->{$key} : null;
					if ( $before !== $value ) {
						$webinar->{$key} = $value;
						$changed[]       = $key;
					}
				}
			}
			$new_count = (string) count( $final );
			if ( (string) $old_count !== $new_count ) {
				$webinar->{$count_key} = $new_count;
				$changed[]             = $count_key;
			}
			$out['changed'] = array_values( array_unique( $changed ) );
			return $out;
		}

		/**
		 * Apply the modern-tab list (tab2). Slots address the ORIGINAL list; an omitted slot
		 * appends. Nothing is written unless every row validates, and deleting a row never
		 * shifts another onto the wrong tab (the final list is re-indexed 0..N-1).
		 *
		 * @param object $webinar Campaign object (mutated on success).
		 * @param array  $raw     List of row operations.
		 * @return array{changed:string[],unknown_keys:string[],invalid:array<string,string>}
		 */
		private static function apply_webinar_tabs( $webinar, $raw ) {
			$out = array(
				'changed'      => array(),
				'unknown_keys' => array(),
				'invalid'      => array(),
			);
			if ( ! is_object( $webinar ) || ! is_array( $raw ) ) {
				return $out;
			}
			if ( ! self::is_list( $raw ) ) {
				$out['invalid']['modern_tabs'] = 'a LIST of tab rows like [{"slot":1,"name":"…","content":"…"}] (a single object was sent)';
				return $out;
			}
			$orig     = self::webinar_tabs_raw( $webinar );
			$count    = count( $orig );
			$ops      = array();
			$invalid  = array();
			$unknown  = array();
			$allowed  = array( 'slot', 'delete', 'name', 'content', 'type' );
			$position = 0;
			foreach ( $raw as $entry ) {
				$position++;
				if ( ! is_array( $entry ) ) {
					$invalid[ 'modern_tabs[' . $position . ']' ] = 'an object';
					continue;
				}
				foreach ( array_keys( $entry ) as $k ) {
					if ( ! in_array( (string) $k, $allowed, true ) ) {
						$unknown[] = 'modern_tabs[' . $position . '].' . (string) $k;
					}
				}
				$op = array( 'fields' => array() );
				if ( array_key_exists( 'slot', $entry ) ) {
					if ( ! is_numeric( $entry['slot'] ) || (int) $entry['slot'] < 1 ) {
						$invalid[ 'modern_tabs[' . $position . '].slot' ] = 'an integer >= 1';
					} else {
						$op['slot'] = (int) $entry['slot'];
					}
				}
				if ( array_key_exists( 'delete', $entry ) ) {
					$flag = self::switch_flag( $entry['delete'] );
					if ( null === $flag ) {
						$shown = is_scalar( $entry['delete'] ) ? (string) $entry['delete'] : gettype( $entry['delete'] );
						$invalid[ 'modern_tabs[' . $position . '].delete' ] = 'a switch like true or false ("' . substr( $shown, 0, 20 ) . '" was sent)';
					} elseif ( $flag ) {
						$op['delete'] = true;
						if ( empty( $op['slot'] ) ) {
							$invalid[ 'modern_tabs[' . $position . '].slot' ] = 'required together with delete';
						}
					}
				}
				foreach ( array( 'name', 'content', 'type' ) as $field ) {
					if ( ! array_key_exists( $field, $entry ) ) {
						continue;
					}
					$value = self::sanitize_tab_field( $field, $entry[ $field ] );
					if ( ! empty( $value['ok'] ) ) {
						$op['fields'][ $field ] = $value['value'];
					} else {
						$invalid[ 'modern_tabs[' . $position . '].' . $field ] = $value['expected'];
					}
				}
				$ops[] = $op;
			}
			// Addresses are checked against the ORIGINAL list, before anything is written.
			foreach ( $ops as $i => $op ) {
				if ( ! isset( $op['slot'] ) ) {
					continue;
				}
				$slot = (int) $op['slot'];
				if ( $slot < 1 || $slot > $count ) {
					$invalid[ 'modern_tabs[' . ( $i + 1 ) . '].slot' ] = ( $count > 0 )
						? sprintf( 'an existing tab 1-%d (omit the slot to append a new one)', $count )
						: 'no existing tab to address (omit the slot to append a new one)';
				}
			}
			if ( ! empty( $unknown ) || ! empty( $invalid ) ) {
				$out['unknown_keys'] = $unknown;
				$out['invalid']      = $invalid;
				return $out;
			}
			$working  = $orig;
			$deleted  = array();
			$appended = array();
			foreach ( $ops as $op ) {
				if ( ! empty( $op['delete'] ) ) {
					$deleted[ (int) $op['slot'] - 1 ] = true;
					continue;
				}
				if ( isset( $op['slot'] ) ) {
					$idx = (int) $op['slot'] - 1;
					$row = isset( $working[ $idx ] ) ? $working[ $idx ] : array();
					$working[ $idx ] = array_merge( $row, $op['fields'] );
				} else {
					$appended[] = array_merge(
						array( 'name' => '', 'content' => '', 'type' => 'editor_tab' ),
						$op['fields']
					);
				}
			}
			$final = array();
			foreach ( $working as $i => $row ) {
				if ( isset( $deleted[ $i ] ) ) {
					continue;
				}
				$final[] = array(
					'name'    => isset( $row['name'] ) ? (string) $row['name'] : '',
					'content' => isset( $row['content'] ) ? (string) $row['content'] : '',
					'type'    => ( ! empty( $row['type'] ) ) ? (string) $row['type'] : 'editor_tab',
				);
			}
			foreach ( $appended as $row ) {
				$final[] = array(
					'name'    => isset( $row['name'] ) ? (string) $row['name'] : '',
					'content' => isset( $row['content'] ) ? (string) $row['content'] : '',
					'type'    => ( ! empty( $row['type'] ) ) ? (string) $row['type'] : 'editor_tab',
				);
			}
			$before = self::webinar_tabs_raw( $webinar );
			if ( wp_json_encode( $before ) !== wp_json_encode( $final ) ) {
				$webinar->webinar_tabs = $final;
				$out['changed']        = array( 'webinar_tabs' );
			}
			return $out;
		}

		/**
		 * Turn a failed apply() result into a host-facing error descriptor, or null.
		 *
		 * @param array  $res apply() result.
		 * @param string $arg Argument name.
		 * @return array{code:string,message:string}|null
		 */
		private static function error_for( $res, $arg ) {
			if ( ! empty( $res['unknown_keys'] ) ) {
				if ( 'modern_tabs' === $arg ) {
					$expected = 'slot, delete, name, content, type';
				} elseif ( self::is_list_arg( $arg ) ) {
					$expected = 'slot, delete, email, first_name, last_name';
				} else {
					$expected = implode( ', ', self::keys( $arg ) );
				}
				return array(
					'code'    => 'unsupported_field',
					'message' => sprintf(
						'The "%s" field does not understand: %s. It expects only: %s.',
						$arg,
						implode( ', ', $res['unknown_keys'] ),
						$expected
					),
				);
			}
			if ( ! empty( $res['invalid'] ) ) {
				$parts = array();
				foreach ( $res['invalid'] as $field => $expected ) {
					$parts[] = ( (string) $field === (string) $arg )
						? sprintf( 'expected %s', $expected )
						: sprintf( '%s (expected %s)', $field, $expected );
				}
				return array(
					'code'    => 'invalid_value',
					'message' => sprintf(
						'The "%s" field could not be read: %s. Nothing from this group was written (parts applied earlier in the same call — e.g. media/video fields — may already stand).',
						$arg,
						implode( '; ', $parts )
					),
				);
			}
			return null;
		}

		/**
		 * Read one argument back in the same vocabulary the writer uses.
		 *
		 * @param object $webinar Campaign object.
		 * @param string $arg     Argument name.
		 * @return mixed
		 */
		public static function readback( $webinar, $arg ) {
			if ( 'modern_tabs' === $arg ) {
				return self::webinar_tab_rows( $webinar );
			}
			if ( 'host_members' === $arg ) {
				return self::member_rows_readback( $webinar, self::list_prefix( $arg ), self::list_count_key( $arg ) );
			}
			if ( 'support_members' === $arg ) {
				return self::member_rows_readback( $webinar, self::list_prefix( $arg ), self::list_count_key( $arg ) );
			}
			$keys = self::keys( $arg );
			if ( ! is_object( $webinar ) || empty( $keys ) ) {
				return array();
			}
			$out = array();
			foreach ( $keys as $key ) {
				$value       = isset( $webinar->{$key} ) ? $webinar->{$key} : null;
				$out[ $key ] = self::readback_value( $value );
			}
			return $out;
		}

		/**
		 * The complete Tier-3 read-back for one campaign, keyed by argument name.
		 *
		 * @param int $campaign_id Campaign id.
		 * @return array<string,mixed>
		 */
		public static function state( $campaign_id ) {
			$campaign_id = (int) $campaign_id;
			if ( $campaign_id < 1 ) {
				return array();
			}
			$campaign = get_option( 'webinarignition_campaign_' . $campaign_id );
			if ( ! is_object( $campaign ) ) {
				return array();
			}
			$out = array();
			foreach ( self::arg_names() as $arg ) {
				$out[ $arg ] = self::readback( $campaign, $arg );
			}
			return $out;
		}

		/**
		 * Ensure the WordPress user behind every stored member exists — exactly the outcome the
		 * admin save produces (webinarignition_save_additional_hosts / …_support_staff). Only
		 * called AFTER the campaign fields are persisted. Never touches an existing user and
		 * never deletes one; only creates a missing one while the matching switch is "yes".
		 *
		 * @param object $webinar Campaign object (freshly re-read).
		 * @return array{created:array<int,array<string,mixed>>,failed:array<int,array<string,mixed>>}
		 */
		public static function ensure_members_exist( $webinar ) {
			$out = array( 'created' => array(), 'failed' => array() );
			if ( ! is_object( $webinar ) ) {
				return $out;
			}
			$lists = array(
				'host_members'    => array(
					'switch'   => 'enable_multiple_hosts',
					'prefix'   => 'host_member_',
					'count'    => 'host_member_count',
					'role'     => 'webinarignition_host',
					'token'    => '',
					'kind'     => 'host',
					'fallback' => 'webinarignition_add_additional_host_role',
				),
				'support_members' => array(
					'switch'   => 'enable_support',
					'prefix'   => 'member_',
					'count'    => 'support_staff_count',
					// #AS-40414b (2026-11-23): the console gate wants this role PLUS the campaign's
					// support list. A supporter created here as `subscriber` stood in the list and
					// was still refused, exactly like the admin save was before the same fix.
					'role'     => 'webinarignition_support',
					'token'    => '_wi_support_token',
					'kind'     => 'support',
					'fallback' => 'webinarignition_add_additional_host_role',
				),
			);
			foreach ( $lists as $spec ) {
				if ( ! isset( $webinar->{$spec['switch']} ) || 'yes' !== strtolower( trim( (string) $webinar->{$spec['switch']} ) ) ) {
					continue;
				}
				$rows = self::member_rows_raw( $webinar, $spec['prefix'], $spec['count'] );
				foreach ( $rows as $row ) {
					$email = trim( (string) ( isset( $row['email'] ) ? $row['email'] : '' ) );
					if ( '' === $email || ! is_email( $email ) ) {
						continue;
					}
					$result = self::ensure_user( $email, (string) $row['first_name'], (string) $row['last_name'], $spec );
					if ( ! empty( $result['ok'] ) ) {
						if ( empty( $result['existed'] ) ) {
							$out['created'][] = array( 'kind' => $spec['kind'], 'email' => $email, 'user_id' => (int) $result['user_id'] );
						}
					} else {
						$out['failed'][] = array( 'kind' => $spec['kind'], 'email' => $email, 'reason' => (string) $result['reason'] );
					}
				}
			}
			return $out;
		}

		/**
		 * Create the user for one member if it does not exist yet.
		 *
		 * @param string $email  Member email.
		 * @param string $first  First name.
		 * @param string $last   Last name.
		 * @param array  $spec   List spec (role, token, fallback).
		 * @return array{ok:bool,user_id?:int,existed?:bool,reason?:string}
		 */
		private static function ensure_user( $email, $first, $last, $spec ) {
			$existing = get_user_by( 'email', $email );
			if ( $existing ) {
				return array( 'ok' => true, 'user_id' => (int) $existing->ID, 'existed' => true );
			}
			$role = (string) $spec['role'];
			if ( ! get_role( $role ) && ! empty( $spec['fallback'] ) && function_exists( $spec['fallback'] ) ) {
				call_user_func( $spec['fallback'] );
			}
			$password = wp_generate_password( absint( 15 ), true, false );
			$display  = trim( $first . ' ' . $last );
			if ( '' === $display ) {
				$display = $email;
			}
			$user_id = wp_insert_user(
				array(
					'user_login'   => $email,
					'user_email'   => sanitize_email( $email ),
					'user_pass'    => $password,
					'display_name' => $display,
					'first_name'   => $first,
					'last_name'    => $last,
					'role'         => $role,
				)
			);
			if ( is_wp_error( $user_id ) ) {
				return array( 'ok' => false, 'reason' => $user_id->get_error_message() );
			}
			if ( ! empty( $spec['token'] ) && ! get_user_meta( $user_id, (string) $spec['token'], true ) ) {
				update_user_meta( $user_id, (string) $spec['token'], md5( $user_id . time() . uniqid( '', true ) ) );
			}
			// #AS-40414b (2026-11-23): the account is created to be used. Without the invitation the
			// password this line throws away is the only copy of a login nobody can enter, so the
			// same mail the admin save sends goes out here as well (one recipient, once).
			if ( function_exists( 'webinarignition_new_user_notification' ) ) {
				webinarignition_new_user_notification( $user_id, $password );
			}
			return array( 'ok' => true, 'user_id' => (int) $user_id, 'existed' => false );
		}

		/**
		 * The stored members of one list as rows 0..N-1 with email/first_name/last_name.
		 * Rows without an email field are skipped (a stale count must never invent members).
		 *
		 * @param object $webinar   Campaign object.
		 * @param string $prefix    host_member_ | member_.
		 * @param string $count_key host_member_count | support_staff_count.
		 * @return array<int,array<string,string>>
		 */
		private static function member_rows_raw( $webinar, $prefix, $count_key ) {
			if ( ! is_object( $webinar ) ) {
				return array();
			}
			$count = isset( $webinar->{$count_key} ) ? (int) $webinar->{$count_key} : 0;
			if ( $count < 1 ) {
				return array();
			}
			$out = array();
			for ( $x = 1; $x <= $count; $x++ ) {
				$email_key = $prefix . 'email_' . $x;
				if ( ! property_exists( $webinar, $email_key ) ) {
					continue;
				}
				$out[] = array(
					'email'      => self::to_string( $webinar->{$email_key} ),
					'first_name' => self::to_string( property_exists( $webinar, $prefix . 'first_name_' . $x ) ? $webinar->{$prefix . 'first_name_' . $x} : '' ),
					'last_name'  => self::to_string( property_exists( $webinar, $prefix . 'last_name_' . $x ) ? $webinar->{$prefix . 'last_name_' . $x} : '' ),
				);
			}
			return $out;
		}

		/**
		 * The stored members with their slot and whether their WordPress user exists.
		 *
		 * @param object $webinar   Campaign object.
		 * @param string $prefix    host_member_ | member_.
		 * @param string $count_key host_member_count | support_staff_count.
		 * @return array<int,array<string,mixed>>
		 */
		private static function member_rows_readback( $webinar, $prefix, $count_key ) {
			$rows = self::member_rows_raw( $webinar, $prefix, $count_key );
			$out  = array();
			foreach ( $rows as $i => $row ) {
				$out[] = array(
					'slot'        => $i + 1,
					'email'       => $row['email'],
					'first_name'  => $row['first_name'],
					'last_name'   => $row['last_name'],
					'user_exists' => ( '' !== $row['email'] && is_email( $row['email'] ) && (bool) get_user_by( 'email', $row['email'] ) ),
				);
			}
			return $out;
		}

		/**
		 * The highest existing slot index of a member list, so stale fields beyond the stored
		 * count are still cleared.
		 *
		 * @param object $webinar Campaign object.
		 * @param string $prefix  host_member_ | member_.
		 * @return int
		 */
		private static function member_max_index( $webinar, $prefix ) {
			if ( ! is_object( $webinar ) ) {
				return 0;
			}
			$max = 0;
			foreach ( array_keys( get_object_vars( $webinar ) ) as $key ) {
				if ( 0 !== strpos( (string) $key, $prefix . 'email_' ) ) {
					continue;
				}
				$n = (int) substr( (string) $key, strlen( $prefix . 'email_' ) );
				if ( $n > $max ) {
					$max = $n;
				}
			}
			return $max;
		}

		/**
		 * @param string $arg Argument name.
		 * @return string
		 */
		private static function list_prefix( $arg ) {
			return ( 'host_members' === $arg ) ? 'host_member_' : 'member_';
		}

		/**
		 * @param string $arg Argument name.
		 * @return string
		 */
		private static function list_count_key( $arg ) {
			return ( 'host_members' === $arg ) ? 'host_member_count' : 'support_staff_count';
		}

		/**
		 * The editor's own LIVE/EVERGREEN gate (webinar_date === 'AUTO'), so a field is only
		 * written where the editor really displays it. A type hint wins over the stored marker.
		 *
		 * @param object $webinar   Campaign object.
		 * @param string $type_hint 'live'|'evergreen'|''.
		 * @return bool
		 */
		private static function is_evergreen( $webinar, $type_hint ) {
			if ( 'evergreen' === $type_hint || 'auto' === $type_hint ) {
				return true;
			}
			if ( 'live' === $type_hint || 'new' === $type_hint ) {
				return false;
			}
			if ( function_exists( 'webinarignition_is_auto' ) ) {
				return (bool) webinarignition_is_auto( $webinar );
			}
			return isset( $webinar->webinar_date ) && 'AUTO' === strtoupper( (string) $webinar->webinar_date );
		}

		/**
		 * #tier3c-fields (2026-09-12): a site condition under which a field's editor slot and
		 * its consumer exist at all. Returns the reason string (goes verbatim into the refusal)
		 * or ''.
		 *
		 * lp_grid_image_url: the editor renders the field only while WI_GRID exists
		 * (UI/app/tab3.php:710), and the grid view that reads it lives in the Grid add-on
		 * (vendor/webinarignitiongrid/class.wig.php:1537, loaded only when the plan includes
		 * 'grid'). Without it a write would be confirmed while no page can ever show the image.
		 *
		 * @param string $key Canonical field name.
		 * @return string
		 */
		private static function field_requirement( $key ) {
			if ( 'lp_grid_image_url' === $key && ! class_exists( 'WI_GRID' ) ) {
				return 'an active WebinarIgnition Grid add-on (the Grid view is not available on this site, so this image could never be shown)';
			}
			return '';
		}

		/**
		 * Sanitize one value by its type token. Returns {ok:true,value:mixed} or
		 * {ok:false,expected:string}. Never guesses: an unreadable value is refused.
		 *
		 * @param string $type  Type token from field_meta().
		 * @param mixed  $value Raw value.
		 * @return array{ok:bool,value?:mixed,expected?:string}
		 */
		private static function sanitize( $type, $value, $campaign_id = 0, $role = '' ) {
			if ( 'page_id' === $type ) {
				return self::sanitize_page_id( $value, $campaign_id, $role );
			}
			if ( 'page_id_list' === $type ) {
				return self::sanitize_page_id_list( $value, $campaign_id, $role );
			}
			if ( is_array( $value ) || is_object( $value ) ) {
				return array( 'ok' => false, 'expected' => 'a single readable value' );
			}
			if ( 'html' === $type ) {
				return array( 'ok' => true, 'value' => wp_kses_post( (string) $value ) );
			}
			if ( 'text' === $type ) {
				return array( 'ok' => true, 'value' => sanitize_text_field( (string) $value ) );
			}
			// #Schreib-Harness (2026-09-13): an AR form FIELD NAME (the hidden input's "name" a
			// provider expects) is one token, never free text — a space or "!" in it would post a
			// field the provider silently ignores.
			if ( 'field_name' === $type ) {
				$raw = trim( (string) $value );
				if ( '' === $raw ) {
					return array( 'ok' => true, 'value' => '' );
				}
				// Brackets are legal hidden-input names ("fields[first_name]", "field[1]" —
				// inc/lp/ar_form.php:88) and were free text before (Prüfer 2026-09-13), so the
				// pattern must keep them.
				if ( ! preg_match( '/^[A-Za-z0-9_.\-\[\]]+$/', $raw ) ) {
					return array( 'ok' => false, 'expected' => 'a field name (letters, digits, dot, dash, underscore, brackets) like "EMAIL" or "fields[first_name]"' );
				}
				return array( 'ok' => true, 'value' => $raw );
			}
			if ( 'color' === $type ) {
				$raw = trim( (string) $value );
				$low = strtolower( $raw );
				if ( '' === $raw ) {
					return array( 'ok' => true, 'value' => '' );
				}
				if ( in_array( $low, array( 'transparent', 'inherit', 'initial', 'unset' ), true ) ) {
					return array( 'ok' => true, 'value' => $low );
				}
				$color = sanitize_hex_color( $raw );
				if ( null !== $color ) {
					return array( 'ok' => true, 'value' => $color );
				}
				return array( 'ok' => false, 'expected' => 'a hex colour like #6BBA40 (or "transparent"/"" to clear it)' );
			}
			if ( 'url' === $type || 'image_url' === $type ) {
				$raw = trim( (string) $value );
				if ( '' === $raw ) {
					return array( 'ok' => true, 'value' => '' );
				}
				if ( ! preg_match( '#^(?:https?:)?//#i', $raw ) && 0 !== strpos( $raw, '/' ) ) {
					return array( 'ok' => false, 'expected' => 'a http(s) link (or "" to clear it)' );
				}
				$url = esc_url_raw( $raw );
				if ( '' === $url ) {
					return array( 'ok' => false, 'expected' => 'a http(s) link (or "" to clear it)' );
				}
				return array( 'ok' => true, 'value' => $url );
			}
			if ( 'csv_slug' === $type ) {
				$raw = trim( (string) $value );
				if ( '' === $raw ) {
					return array( 'ok' => true, 'value' => '' );
				}
				$parts = array_filter( array_map( 'trim', explode( ',', $raw ) ), 'strlen' );
				$clean = array();
				foreach ( $parts as $part ) {
					$low = strtolower( $part );
					if ( ! preg_match( '/^[a-z0-9._-]+$/', $low ) ) {
						return array( 'ok' => false, 'expected' => 'comma-separated plugin slugs or handle prefixes (letters, digits, dot, dash, underscore)' );
					}
					$clean[] = $low;
				}
				return array( 'ok' => true, 'value' => implode( ', ', array_values( array_unique( $clean ) ) ) );
			}
			if ( 'csv_domain' === $type ) {
				$raw = trim( (string) $value );
				if ( '' === $raw ) {
					return array( 'ok' => true, 'value' => '' );
				}
				$parts = array_filter( array_map( 'trim', explode( ',', $raw ) ), 'strlen' );
				$clean = array();
				$seen  = array();
				foreach ( $parts as $part ) {
					if ( ! preg_match( '/^[A-Za-z0-9@*._-]+$/', $part ) ) {
						return array( 'ok' => false, 'expected' => 'comma-separated domains or email fragments (letters, digits, dot, dash, underscore, @)' );
					}
					// T4: keep the host's spelling. The registration guard matches the stored
					// fragment against the submitted email with a case-sensitive strpos
					// (class.WebinarignitionAjax.php), so lowercasing here silently turned a
					// blacklist typed as "John@" into one that could no longer match. Trim and
					// dedupe (case-insensitively, first spelling wins) only.
					$seen_key = strtolower( $part );
					if ( isset( $seen[ $seen_key ] ) ) {
						continue;
					}
					$seen[ $seen_key ] = true;
					$clean[]           = $part;
				}
				return array( 'ok' => true, 'value' => implode( ', ', $clean ) );
			}
			if ( 0 === strpos( $type, 'int:' ) ) {
				// "int:min" (open above) or "int:min:max" (bounded both ways) — see the Tier-2 twin
				// (#Schreib-Harness, 2026-09-13).
				$bounds    = explode( ':', substr( $type, 4 ) );
				$min       = (int) $bounds[0];
				$max       = ( isset( $bounds[1] ) && '' !== $bounds[1] && '*' !== $bounds[1] ) ? (int) $bounds[1] : null;
				$range_txt = ( null === $max ) ? ( 'a whole number >= ' . $min ) : sprintf( 'a whole number between %d and %d', $min, $max );
				if ( ! is_numeric( $value ) || (int) $value < $min || ( null !== $max && (int) $value > $max ) ) {
					return array( 'ok' => false, 'expected' => $range_txt );
				}
				return array( 'ok' => true, 'value' => (string) (int) $value );
			}
			if ( 'yesno' === $type ) {
				$bool = self::bool_word( $value );
				if ( null === $bool ) {
					return array( 'ok' => false, 'expected' => '"yes" or "no"' );
				}
				return array( 'ok' => true, 'value' => $bool ? 'yes' : 'no' );
			}
			if ( 0 === strpos( $type, 'enum:' ) ) {
				$allowed   = explode( ',', substr( $type, 5 ) );
				$candidate = strtolower( trim( (string) $value ) );
				if ( in_array( $candidate, $allowed, true ) ) {
					return array( 'ok' => true, 'value' => $candidate );
				}
				return array( 'ok' => false, 'expected' => 'one of: ' . implode( ', ', $allowed ) );
			}
			return array( 'ok' => false, 'expected' => 'a readable value' );
		}

		/**
		 * Parse a delete flag strictly: a recognised on/off word yields true/false, everything
		 * else yields null.
		 *
		 * The kernel's wi_switch_word() pattern (inc/wi-capability-kernel.php), applied to the
		 * member/tab list "delete" field. The permissive ! empty() test it replaces treated the
		 * STRING "false" (and "no"/"off") as true and silently deleted a member — a call that
		 * sends "delete":"false" must never remove anything. An empty value means "do not
		 * delete"; an unrecognised word is refused (invalid_value) instead of guessed.
		 *
		 * @param mixed $v Raw value.
		 * @return bool|null True = delete, false = keep, null = not a switch.
		 */
		private static function switch_flag( $v ) {
			if ( is_bool( $v ) ) {
				return $v;
			}
			if ( is_int( $v ) ) {
				return 0 !== $v;
			}
			if ( null === $v ) {
				return false;
			}
			if ( ! is_scalar( $v ) ) {
				return null;
			}
			$s = strtolower( trim( (string) $v ) );
			if ( '' === $s ) {
				return false;
			}
			if ( in_array( $s, array( 'on', '1', 'true', 'yes', 'enable', 'enabled', 'an', 'aktiv', 'aktiviert' ), true ) ) {
				return true;
			}
			if ( in_array( $s, array( 'off', '0', 'false', 'no', 'disable', 'disabled', 'aus', 'inaktiv', 'none' ), true ) ) {
				return false;
			}
			return null;
		}

		/**
		 * Sanitize one member field.
		 *
		 * @param string $field email|first_name|last_name.
		 * @param mixed  $value Raw value.
		 * @return array{ok:bool,value?:string,expected?:string}
		 */
		private static function sanitize_member_field( $field, $value ) {
			if ( is_array( $value ) || is_object( $value ) ) {
				return array( 'ok' => false, 'expected' => 'a single readable value' );
			}
			if ( 'email' === $field ) {
				$raw = trim( (string) $value );
				if ( '' === $raw ) {
					return array( 'ok' => true, 'value' => '' );
				}
				$email = sanitize_email( $raw );
				if ( '' === $email || ! is_email( $email ) ) {
					return array( 'ok' => false, 'expected' => 'an email address' );
				}
				return array( 'ok' => true, 'value' => $email );
			}
			return array( 'ok' => true, 'value' => sanitize_text_field( (string) $value ) );
		}

		/**
		 * Sanitize one modern-tab field.
		 *
		 * @param string $field name|content|type.
		 * @param mixed  $value Raw value.
		 * @return array{ok:bool,value?:string,expected?:string}
		 */
		private static function sanitize_tab_field( $field, $value ) {
			if ( is_array( $value ) || is_object( $value ) ) {
				return array( 'ok' => false, 'expected' => 'a single readable value' );
			}
			if ( 'content' === $field ) {
				return array( 'ok' => true, 'value' => wp_kses_post( (string) $value ) );
			}
			if ( 'type' === $field ) {
				$allowed = array( 'editor_tab', 'qa_tab', 'giveaway_tab' );
				$word    = strtolower( trim( (string) $value ) );
				if ( in_array( $word, $allowed, true ) ) {
					return array( 'ok' => true, 'value' => $word );
				}
				return array( 'ok' => false, 'expected' => 'one of: ' . implode( ', ', $allowed ) );
			}
			return array( 'ok' => true, 'value' => sanitize_text_field( (string) $value ) );
		}

		/**
		 * Sanitize one page id against the pages that really exist AND that the router would
		 * actually use. An empty value clears the link; anything that is not an existing,
		 * PUBLISHED, publicly reachable WordPress page is refused (never stored).
		 *
		 * F3: the router and wi_adressen_seite_pruefen() skip draft/pending/private/future/
		 * auto-draft pages and fall back to another page, so storing such a link produced a
		 * "confirmed" write the participant never felt. The status gate + the public-reachability
		 * gate below are the same ones those resolvers apply; a registration field additionally
		 * rejects a page the product reserves for the thank-you/ended surface
		 * (wi_page_role_blocks_registration_use(), the shared guard of the admin save paths).
		 *
		 * @param mixed  $value       Raw value.
		 * @param int    $campaign_id Campaign id (for the public check), 0 when unknown.
		 * @param string $role        'registration' to apply the registration-only guard, else ''.
		 * @return array{ok:bool,value?:string,expected?:string}
		 */
		private static function sanitize_page_id( $value, $campaign_id = 0, $role = '' ) {
			if ( is_array( $value ) || is_object( $value ) ) {
				return array( 'ok' => false, 'expected' => 'an existing WordPress page id (or "" to clear it)' );
			}
			$raw = trim( (string) $value );
			if ( '' === $raw || '0' === $raw ) {
				return array( 'ok' => true, 'value' => '' );
			}
			if ( ! is_numeric( $raw ) || (int) $raw < 1 ) {
				return array( 'ok' => false, 'expected' => 'an existing WordPress page id (or "" to clear it)' );
			}
			$id   = (int) $raw;
			$post = get_post( $id );
			if ( ! $post || 'page' !== $post->post_type || 'trash' === $post->post_status ) {
				return array( 'ok' => false, 'expected' => sprintf( 'an existing WordPress page (page %d was not found)', $id ) );
			}
			if ( 'publish' !== (string) $post->post_status ) {
				return array(
					'ok'       => false,
					'expected' => sprintf(
						'a PUBLISHED page (page %d is "%s"; the router skips it and sends participants to another page — publish it first)',
						$id,
						(string) $post->post_status
					),
				);
			}
			if ( function_exists( 'wi_room_base_url_for_page_id' ) && '' === (string) wi_room_base_url_for_page_id( $id ) ) {
				return array( 'ok' => false, 'expected' => sprintf( 'a page a visitor can open (page %d is not publicly reachable)', $id ) );
			}
			if ( 'registration' === $role ) {
				if ( function_exists( 'wi_page_role_blocks_registration_use' ) ) {
					if ( wi_page_role_blocks_registration_use( $id ) ) {
						return array( 'ok' => false, 'expected' => sprintf( 'a registration page (page %d is a thank-you/ended page)', $id ) );
					}
				} elseif ( function_exists( 'wi_page_role' ) && 'thankyou' === wi_page_role( $id ) ) {
					return array( 'ok' => false, 'expected' => sprintf( 'a registration page (page %d is a thank-you page)', $id ) );
				}
			}
			return array( 'ok' => true, 'value' => (string) $id );
		}

		/**
		 * F3: which role guard applies to one page field. The registration fields must never be a
		 * page the product reserves for the thank-you/ended surface — the same guard the admin
		 * save paths call; every other page field skips it.
		 *
		 * @param string $key Canonical campaign field name.
		 * @return string 'registration' or ''.
		 */
		private static function page_role_for_key( $key ) {
			return in_array( (string) $key, array( 'default_registration_page', 'custom_registration_page' ), true ) ? 'registration' : '';
		}

		/**
		 * Sanitize a list of page ids (custom_registration_page). An empty list clears it; a
		 * comma-separated string is accepted as a convenience; every id must exist, be published
		 * and be publicly reachable (see sanitize_page_id()).
		 *
		 * @param mixed  $value       Raw value.
		 * @param int    $campaign_id Campaign id (for the public check), 0 when unknown.
		 * @param string $role        'registration' to apply the registration-only guard, else ''.
		 * @return array{ok:bool,value?:array,expected?:string}
		 */
		private static function sanitize_page_id_list( $value, $campaign_id = 0, $role = '' ) {
			if ( is_string( $value ) ) {
				$raw = trim( $value );
				$value = ( '' === $raw ) ? array() : array_filter( array_map( 'trim', explode( ',', $raw ) ), 'strlen' );
			}
			if ( ! is_array( $value ) ) {
				return array( 'ok' => false, 'expected' => 'a LIST of existing WordPress page ids like [123, 456] (or "" / [] to clear it)' );
			}
			$clean = array();
			foreach ( $value as $item ) {
				$one = self::sanitize_page_id( $item, $campaign_id, $role );
				if ( empty( $one['ok'] ) ) {
					return array( 'ok' => false, 'expected' => $one['expected'] );
				}
				if ( '' !== $one['value'] && ! in_array( $one['value'], $clean, true ) ) {
					$clean[] = $one['value'];
				}
			}
			return array( 'ok' => true, 'value' => array_values( $clean ) );
		}

		/**
		 * The stored modern tabs as a clean list of {name,content,type} arrays (no slot).
		 *
		 * @param object $webinar Campaign object.
		 * @return array<int,array<string,string>>
		 */
		private static function webinar_tabs_raw( $webinar ) {
			if ( ! is_object( $webinar ) ) {
				return array();
			}
			$raw = isset( $webinar->webinar_tabs ) ? $webinar->webinar_tabs : array();
			if ( is_object( $raw ) ) {
				$raw = get_object_vars( $raw );
			}
			if ( ! is_array( $raw ) ) {
				return array();
			}
			$out = array();
			foreach ( $raw as $row ) {
				if ( is_object( $row ) ) {
					$row = get_object_vars( $row );
				}
				if ( ! is_array( $row ) ) {
					continue;
				}
				$type = isset( $row['type'] ) ? strtolower( trim( self::to_string( $row['type'] ) ) ) : '';
				if ( ! in_array( $type, array( 'editor_tab', 'qa_tab', 'giveaway_tab' ), true ) ) {
					$type = 'editor_tab';
				}
				$out[] = array(
					'name'    => isset( $row['name'] ) ? self::to_string( $row['name'] ) : '',
					'content' => isset( $row['content'] ) ? self::to_string( $row['content'] ) : '',
					'type'    => $type,
				);
			}
			return $out;
		}

		/**
		 * The stored modern tabs with their slot number, for the read-back.
		 *
		 * @param object $webinar Campaign object.
		 * @return array<int,array<string,mixed>>
		 */
		private static function webinar_tab_rows( $webinar ) {
			$rows = self::webinar_tabs_raw( $webinar );
			$out  = array();
			foreach ( $rows as $i => $row ) {
				$out[] = array_merge( array( 'slot' => $i + 1 ), $row );
			}
			return $out;
		}

		/**
		 * A tolerant boolean word -> bool, or null when it is neither.
		 *
		 * @param mixed $value Raw value.
		 * @return bool|null
		 */
		private static function bool_word( $value ) {
			if ( is_bool( $value ) ) {
				return $value;
			}
			if ( is_int( $value ) || is_float( $value ) ) {
				return 0 !== (int) $value;
			}
			$word = strtolower( trim( (string) $value ) );
			if ( in_array( $word, array( '1', 'yes', 'y', 'true', 'on', 'enabled', 'enable', 'an', 'ein' ), true ) ) {
				return true;
			}
			if ( in_array( $word, array( '', '0', 'no', 'n', 'false', 'off', 'disabled', 'disable', 'aus' ), true ) ) {
				return false;
			}
			return null;
		}

		/**
		 * A safe scalar -> string, so an object/array stored in a text field can never raise a
		 * PHP "Object could not be converted to string".
		 *
		 * @param mixed $value Raw value.
		 * @return string
		 */
		private static function to_string( $value ) {
			if ( is_scalar( $value ) || null === $value ) {
				return (string) $value;
			}
			$json = function_exists( 'wp_json_encode' ) ? wp_json_encode( $value ) : json_encode( $value );
			return is_string( $json ) ? $json : '';
		}

		/**
		 * One read-back value: arrays pass through, objects become their JSON-decoded array,
		 * everything scalar becomes a string.
		 *
		 * @param mixed $value Raw value.
		 * @return mixed
		 */
		private static function readback_value( $value ) {
			if ( is_array( $value ) ) {
				return $value;
			}
			if ( is_object( $value ) ) {
				$decoded = json_decode( (string) wp_json_encode( $value ), true );
				return is_array( $decoded ) ? $decoded : '';
			}
			if ( is_scalar( $value ) || null === $value ) {
				return (string) $value;
			}
			return '';
		}

		/**
		 * True when $array is a JSON list (sequential 0..N keys), not an associative object.
		 *
		 * @param array $array Candidate.
		 * @return bool
		 */
		private static function is_list( $array ) {
			if ( function_exists( 'array_is_list' ) ) {
				return array_is_list( $array );
			}
			$i = 0;
			foreach ( $array as $k => $v ) {
				if ( $k !== $i++ ) {
					return false;
				}
			}
			return true;
		}
	}
}
