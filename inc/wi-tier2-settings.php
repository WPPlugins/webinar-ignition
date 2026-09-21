<?php
/**
 * Tier-2 editor settings (#tier2-fields, 2026-09-12).
 *
 * The DISPLAYED campaign fields that neither the Tier-1 text/URL/switch allowlist
 * (wi_update_settings) nor the video/CTA/schedule maps cover: Replay (tab5), Q&A (tab2),
 * the opt-in button (tab3), ending redirect + too-late lockout/latecomer (tab2), tracking
 * tags (tab2), thank-you URL + registration notices + lead transfer (tab3) and the
 * question/support notifications (tab8).
 *
 * ONE truth, no second vocabulary:
 * - The group argument name IS the key its read-back uses (replay_settings, qa_settings,
 *   optin_settings, redirect_settings, ty_settings, notification_settings, tracking_tags).
 * - Every key IS the real campaign field name from the editor (UI/app/tab2.php, tab3.php,
 *   tab5.php, tab8.php), so a read-back names the real field.
 * - The content types reuse the canonical sanitizers the admin save already uses
 *   (wi_campaign_meta_html_body_keys / wi_campaign_meta_textarea_keys /
 *   wi_campaign_meta_embed_code_keys / wi_campaign_meta_raw_snippet_keys,
 *   wi_sanitize_tracking_tags_array, wi_sanitize_tracking_pixel_code).
 *
 * Write rules (same as schedule_settings):
 * - Only the keys passed change.
 * - An unknown key or an unreadable value refuses the WHOLE map: NOTHING of THAT group is
 *   written. (Parts applied earlier in the same configure call may already stand — the media
 *   frame and the video surfaces write through wp_update_post before the Tier-2 groups run.)
 * - A field the editor only displays for the OTHER campaign format (LIVE vs EVERGREEN)
 *   is refused for the wrong format instead of being stored as a dead value.
 * - The tracking_tag list addresses existing rows by their ORIGINAL slot (1..N), so a
 *   delete never shifts a later slot onto the wrong row; an omitted slot appends.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WI_Tier2_Settings' ) ) {

	/**
	 * Registry + reader/writer for the Tier-2 editor fields.
	 */
	class WI_Tier2_Settings {

		/**
		 * The structured map arguments and their canonical campaign field names.
		 * "tracking_tags" is a LIST argument and is handled separately.
		 *
		 * @return array<string,string[]>
		 */
		public static function groups() {
			return array(
				'replay_settings'       => array(
					'replay_video',
					'auto_replay',
					'replay_optional',
					'replay_cd_date',
					'replay_cd_time',
					'replay_cd_headline',
					'replay_timed_style',
					'replay_order_copy',
					'replay_order_url',
					'replay_order_html',
					'replay_order_time',
				),
				'qa_settings'           => array(
					'webinar_qa',
					'webinar_qa_title',
					'webinar_qa_name_placeholder',
					'webinar_qa_email_placeholder',
					'webinar_qa_edit_name_email',
					'webinar_qa_chat_refresh',
					'webinar_qa_desc_placeholder',
					'webinar_qa_button',
					'webinar_qa_button_color',
					'webinar_qa_chat_question_color',
					'webinar_qa_chat_answer_color',
					'webinar_qa_thankyou',
					'webinar_qa_custom',
				),
				'optin_settings'        => array(
					'lp_optin_button',
					'lp_optin_btn_color',
					'lp_optin_btn_image',
					'lp_optin_btn',
					'lp_optin_btn_short',
					'lp_optin_spam',
					'lp_optin_closed',
				),
				'redirect_settings'     => array(
					'auto_redirect',
					'auto_redirect_url',
					'auto_redirect_delay',
					'too_late_lockout',
					'too_late_lockout_minutes',
					'latecomer_redirection_type',
					'too_late_redirect_url',
					'latecomer_registration_copy',
				),
				'ty_settings'           => array(
					'custom_ty_url_state',
					'custom_ty_url',
					'get_registration_notices_state',
					'registration_notice_email',
					'lead_transfer_mode',
				),
				'notification_settings' => array(
					'console_q_notifications',
					'enable_first_question_notification',
					'enable_after_webinar_question_notification',
					'send_host_questions_notifications',
					'host_questions_notifications_email',
					'qstn_notification_email_sbj',
					'qstn_notification_email_body',
					'qstn_answer_email_body',
					'qstn_answer_email_footer',
					'show_or_hide_local_qstn_answer_email_footer',
				),
				// #tier2-mail-footer (2026-09-12): this webinar's OWN email footers (tab8) and
				// the confirmation-email template switch. Each mail (confirmation + the five
				// reminders/follow-ups) can carry its own footer; the senders read it only while
				// the matching show_or_hide_local_*_footer is "show" (inc/callback.php:2653,
				// inc/schedule_email_live_fn.php:245/696, inc/wi-lead-mail-async.php:657/898/914,
				// inc/wi-email-journey-device-resync.php:131). use_new_email_signup_template is
				// read by the same senders (OR with templates_version). The per-reminder switches
				// the editor shows (use_new_email_notiff_1..5_template) are DELIBERATELY absent:
				// no PHP in the product reads them (verified by grep over inc/**, templates/,
				// vendor/** — only UI/app/tab8.php renders them), so a write would confirm and
				// change nothing (same rule as the tab2 speaker/call-in fields, F1).
				'mail_settings'         => array(
					'local_email_signup_footer',
					'local_notiff_1_footer',
					'local_notiff_2_footer',
					'local_notiff_3_footer',
					'local_notiff_4_footer',
					'local_notiff_5_footer',
					'show_or_hide_local_email_signup_footer',
					'show_or_hide_local_notiff_1_footer',
					'show_or_hide_local_notiff_2_footer',
					'show_or_hide_local_notiff_3_footer',
					'show_or_hide_local_notiff_4_footer',
					'show_or_hide_local_notiff_5_footer',
					'use_new_email_signup_template',
				),
			);
		}

		/**
		 * All argument names this class owns (the map groups + the list argument).
		 *
		 * @return string[]
		 */
		public static function arg_names() {
			return array_merge( array_keys( self::groups() ), array( 'tracking_tags' ) );
		}

		/**
		 * @param string $name Argument name.
		 * @return bool
		 */
		public static function is_arg( $name ) {
			return in_array( (string) $name, self::arg_names(), true );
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
		 * Type tokens: text, textarea, html, embed, snippet, url, image_url, color, email,
		 * email_list, date_mdy, time_hhmm, int:<min>, yesno, showhide, redirecttoggle,
		 * enum:<comma list>.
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
					// --- Replay (tab5) ---
					'replay_video'                  => array( 'embed', 'live', 'Replay video embed/iframe code (the recording played on the replay page). LIVE only — an evergreen/auto webinar replays its live source (iframe, MP4 or YouTube), not this field.' ),
					'auto_replay'                   => array( 'int:0:365', 'evergreen', 'Evergreen only: how many days the replay stays available (0 = replay off; default 3; max 365).' ),
					'replay_optional'               => array( 'enum:show,hide', 'live', 'Replay countdown: "show" or "hide".' ),
					'replay_cd_date'                => array( 'date_mdy', 'live', 'Replay close date. Accepts "Y-m-d"; stored as MM-DD-YYYY.' ),
					'replay_cd_time'                => array( 'time_hhmm', 'live', 'Replay close time, 24h "HH:MM".' ),
					'replay_cd_headline'            => array( 'text', '', 'Headline above the replay countdown.' ),
					'replay_timed_style'            => array( 'enum:button,custom', 'live', 'Replay timed action: "button" (order button) or "custom" (custom HTML).' ),
					'replay_order_copy'             => array( 'text', 'live', 'Replay order button label.' ),
					'replay_order_url'              => array( 'url', 'live', 'Replay order button link.' ),
					'replay_order_html'             => array( 'html', 'live', 'Custom HTML for the replay timed area (when replay_timed_style is "custom").' ),
					'replay_order_time'             => array( 'int:0:*', 'live', 'Seconds into the replay when the order button appears (upper bound deliberately open — a replay may be hours long).' ),
					// --- Q&A (tab2) ---
					'webinar_qa'                    => array( 'enum:chat,we,custom,hide', '', 'Q/A type: "chat" (live chat), "we" (email Q/A), "custom" (third-party code) or "hide". The on/off switch is wi_set_qa_status.' ),
					'webinar_qa_title'              => array( 'html', '', 'Headline above the Q/A area (HTML).' ),
					'webinar_qa_name_placeholder'   => array( 'text', '', 'Placeholder of the name field in the Q/A form.' ),
					'webinar_qa_email_placeholder'  => array( 'text', '', 'Placeholder of the email field in the Q/A form.' ),
					'webinar_qa_edit_name_email'    => array( 'enum:allow,forbid', '', 'Let the visitor change name/email in the Q/A form: "allow" or "forbid".' ),
					'webinar_qa_chat_refresh'       => array( 'int:1:3600', '', 'Chat fallback poll interval in seconds (1-3600; unused while the realtime relay is up).' ),
					'webinar_qa_desc_placeholder'   => array( 'text', '', 'Placeholder of the question field in the Q/A form.' ),
					'webinar_qa_button'             => array( 'text', '', 'Submit-question button label.' ),
					'webinar_qa_button_color'       => array( 'color', '', 'Submit-question button colour.' ),
					'webinar_qa_chat_question_color' => array( 'color', '', 'Question bubble colour in the chat.' ),
					'webinar_qa_chat_answer_color'  => array( 'color', '', 'Answer bubble colour in the chat.' ),
					'webinar_qa_thankyou'           => array( 'textarea', '', 'Thank-you line shown for ~20 s after a question is sent (plain text).' ),
					'webinar_qa_custom'             => array( 'snippet', '', 'Third-party Q/A embed code (when webinar_qa is "custom").' ),
					// --- Opt-in button (tab3) ---
					'lp_optin_button'               => array( 'enum:color,image', '', '"color" (CSS button) or "image" (custom image button).' ),
					'lp_optin_btn_color'            => array( 'color', '', 'Registration button background colour. Empty = the site/FSE colour.' ),
					'lp_optin_btn_image'            => array( 'image_url', '', 'Custom image button URL (when lp_optin_button is "image").' ),
					'lp_optin_btn'                  => array( 'text', '', 'Registration button label.' ),
					'lp_optin_btn_short'            => array( 'text', '', 'Short mobile registration button label (one word). Empty = the per-language default.' ),
					'lp_optin_spam'                 => array( 'textarea', '', 'Spam/privacy notice under the registration form (plain text).' ),
					'lp_optin_closed'               => array( 'textarea', '', 'Message shown while registration is closed (plain text).' ),
					// --- Ending redirect / latecomer (tab2) ---
					'auto_redirect'                 => array( 'redirecttoggle', 'evergreen', 'EVERGREEN/Auto only: ending redirect — "redirect", "1" or true = on; "0", false, "off", "no" = off.' ),
					'auto_redirect_url'             => array( 'url', 'evergreen', 'EVERGREEN/Auto only: where the participant is sent when the video ends.' ),
					'auto_redirect_delay'           => array( 'int:0:3600', 'evergreen', 'EVERGREEN/Auto only: seconds before the ending redirect (0 = no delay; max 3600).' ),
					'too_late_lockout'              => array( 'showhide', '', 'Lock latecomers out: "show" = on, anything else = off. Off is written as "false" on a LIVE campaign and "hide" on an evergreen one, so the editor marks the right option.' ),
					'too_late_lockout_minutes'      => array( 'int:0:1440', '', 'Minutes after which a latecomer is locked out (0-1440).' ),
					'latecomer_redirection_type'    => array( 'enum:url,registration_page', '', 'Where a latecomer goes: "url" or "registration_page".' ),
					'too_late_redirect_url'         => array( 'url', '', 'Latecomer target URL (when latecomer_redirection_type is "url").' ),
					'latecomer_registration_copy'   => array( 'html', '', 'Text shown to latecomers on the registration page (HTML).' ),
					// --- Thank-you URL / notices / lead transfer (tab3) ---
					'custom_ty_url_state'           => array( 'enum:hide,show', '', 'Thank-you URL: "hide" = keep the default page, "show" = redirect to custom_ty_url.' ),
					'custom_ty_url'                 => array( 'url', '', 'Custom thank-you page URL (when custom_ty_url_state is "show").' ),
					'get_registration_notices_state' => array( 'enum:hide,show', '', 'Registration notices: "show" = email on every registration, "hide" = off.' ),
					'registration_notice_email'     => array( 'email_list', '', 'Comma-separated notice recipients (empty = the account email).' ),
					'lead_transfer_mode'            => array( 'enum:iframe,server', '', 'Lead transfer: "iframe" (classic) or "server" (async retry queue with iframe fallback).' ),
					// --- Question / support notifications (tab8) ---
					'console_q_notifications'       => array( 'yesno', '', 'Question notifications to support staff: "yes"/"no".' ),
					'enable_first_question_notification' => array( 'yesno', '', 'Send the notification right after the first question: "yes"/"no".' ),
					'enable_after_webinar_question_notification' => array( 'yesno', '', 'Send the notification when the webinar has ended: "yes"/"no".' ),
					'send_host_questions_notifications' => array( 'yesno', '', 'Also send question notifications to the host: "yes"/"no".' ),
					'host_questions_notifications_email' => array( 'email', '', 'Host notification email address.' ),
					'qstn_notification_email_sbj'   => array( 'textarea', '', 'Subject of the "new question" notification (plain text).' ),
					'qstn_notification_email_body'  => array( 'html', '', 'Body of the "new question" notification (HTML).' ),
					'qstn_answer_email_body'        => array( 'html', '', 'Body of the answer email to the attendee (HTML; {ATTENDEE} {QUESTION} {ANSWER} {SUPPORTNAME}).' ),
					'qstn_answer_email_footer'      => array( 'html', '', 'Footer of the answer email (HTML).' ),
					'show_or_hide_local_qstn_answer_email_footer' => array( 'enum:show,hide', '', 'Answer email footer: "show" = webinar-specific footer, "hide" = the global footer.' ),
					// --- This webinar's own email footers + template switch (tab8) ---
					'local_email_signup_footer'     => array( 'html', '', 'HTML footer for THIS webinar\'s confirmation email, used only while show_or_hide_local_email_signup_footer is "show" (empty = the global footer). Placeholders like {TITLE} {HOST} {DATE} {LINK} apply.' ),
					'local_notiff_1_footer'         => array( 'html', '', 'HTML footer for THIS webinar\'s reminder/follow-up email 1, used only while its footer switch is "show".' ),
					'local_notiff_2_footer'         => array( 'html', '', 'HTML footer for reminder/follow-up email 2, used only while its footer switch is "show".' ),
					'local_notiff_3_footer'         => array( 'html', '', 'HTML footer for reminder/follow-up email 3, used only while its footer switch is "show".' ),
					'local_notiff_4_footer'         => array( 'html', '', 'HTML footer for reminder/follow-up email 4, used only while its footer switch is "show".' ),
					'local_notiff_5_footer'         => array( 'html', '', 'HTML footer for reminder/follow-up email 5, used only while its footer switch is "show".' ),
					'show_or_hide_local_email_signup_footer' => array( 'showhide', '', 'Confirmation-email footer: "show" = use this webinar\'s own footer (local_email_signup_footer), "hide" (default) = use the global footer from the settings page.' ),
					'show_or_hide_local_notiff_1_footer' => array( 'showhide', '', 'Reminder/follow-up email 1 footer: "show" = this webinar\'s own (local_notiff_1_footer), "hide" (default) = the global footer.' ),
					'show_or_hide_local_notiff_2_footer' => array( 'showhide', '', 'Reminder/follow-up email 2 footer: "show" = this webinar\'s own (local_notiff_2_footer), "hide" (default) = the global footer.' ),
					'show_or_hide_local_notiff_3_footer' => array( 'showhide', '', 'Reminder/follow-up email 3 footer: "show" = this webinar\'s own (local_notiff_3_footer), "hide" (default) = the global footer.' ),
					'show_or_hide_local_notiff_4_footer' => array( 'showhide', '', 'Reminder/follow-up email 4 footer: "show" = this webinar\'s own (local_notiff_4_footer), "hide" (default) = the global footer.' ),
					'show_or_hide_local_notiff_5_footer' => array( 'showhide', '', 'Reminder/follow-up email 5 footer: "show" = this webinar\'s own (local_notiff_5_footer), "hide" (default) = the global footer.' ),
					'use_new_email_signup_template' => array( 'yesno', '', 'Confirmation-email design: "yes" = current template, "no" = legacy template. LEGACY-ONLY — a campaign that already carries a fixed template version ignores the switch, so it is refused there instead of storing a dead value.' ),
				);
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
				case 'replay_settings':
					return 'REPLAY page fields (tab5) by their real campaign field name.' . sprintf( $shared, 'replay_settings' ) . ' auto_replay is EVERGREEN only; replay_video, replay_optional, replay_cd_date, replay_timed_style and replay_order_* are LIVE only (an evergreen webinar replays its live source).';
				case 'qa_settings':
					return 'The Q/A area (tab2) by real campaign field name.' . sprintf( $shared, 'qa_settings' ) . ' The on/off switch is wi_set_qa_status; webinar_qa here selects the Q/A TYPE.';
				case 'optin_settings':
					return 'The registration opt-in button and closed message (tab3) by real campaign field name.' . sprintf( $shared, 'optin_settings' );
				case 'redirect_settings':
					return 'The ending redirect and the too-late-lockout/latecomer fields (tab2) by real campaign field name.' . sprintf( $shared, 'redirect_settings' ) . ' auto_redirect/auto_redirect_url/auto_redirect_delay are EVERGREEN only; too_late_lockout, too_late_lockout_minutes, latecomer_redirection_type, too_late_redirect_url and latecomer_registration_copy apply to both formats.';
				case 'ty_settings':
					return 'The thank-you URL redirect, the registration notices and the lead transfer mode (tab3) by real campaign field name.' . sprintf( $shared, 'ty_settings' );
				case 'notification_settings':
					return 'The question/support notification fields (tab8) by real campaign field name.' . sprintf( $shared, 'notification_settings' );
				case 'mail_settings':
					return 'This webinar\'s OWN email footers (tab8) and the confirmation-email template switch, by real campaign field name.' . sprintf( $shared, 'mail_settings' ) . ' Each email (confirmation + reminders 1-5) uses its own footer only while its show_or_hide_local_*_footer is "show"; "hide" (default) keeps the global footer. The footers apply ONLY on a campaign already sending the current email layout (a fixed templates_version, or use_new_email_signup_template "yes"): a campaign on the legacy layout ignores them, so they are refused there (invalid_value). use_new_email_signup_template is LEGACY-ONLY: a campaign with a fixed template version ignores it, so it is refused there.';
			}
			return '';
		}

		/**
		 * JSON schema for one argument (MCP/function-calling ready).
		 *
		 * @param string $arg Argument name.
		 * @return array
		 */
		public static function arg_spec( $arg ) {
			if ( 'tracking_tags' === $arg ) {
				return array(
					'type'        => 'array',
					'description' => 'The campaign\'s tracking tags (tab2 "Tracking Settings"), as a list of row operations. Only the rows you pass change; an unknown key or an unreadable value refuses the WHOLE list (nothing is written). Time is "M:SS" (when the tag fires in the video). An omitted "slot" APPENDS a new tag; a named "slot" updates exactly that existing tag; "delete":true with a slot removes it. Slots address the list as it stands NOW, so deleting one row never shifts another onto the wrong tag. Read back with wi_get_webinar/wi_status "tracking_tags".',
					'items'       => array(
						'type'       => 'object',
						'additionalProperties' => false,
						'properties' => array(
							'slot'   => array( 'type' => 'integer', 'description' => 'Which existing tag (1 = the first). Omit it to append a new one.' ),
							'delete' => array( 'type' => 'boolean', 'description' => 'Remove that existing tag (requires slot).' ),
							'time'   => array( 'type' => 'string', 'description' => 'Trigger time as "M:SS", e.g. "1:59".' ),
							'name'   => array( 'type' => 'string', 'description' => 'Tag name saved on the lead.' ),
							'slug'   => array( 'type' => 'string', 'description' => 'Optional separate lead field name for this tag.' ),
							'pixel'  => array( 'type' => 'string', 'description' => 'Tracking pixel/script code for this tag.' ),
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
		 * private sanitize() as apply(), so the type rules cannot drift; the format/requirement
		 * checks that need the campaign object stay in apply().
		 *
		 * @param string $arg         Argument name (one of arg_names()).
		 * @param mixed  $raw         The map / list.
		 * @param int    $campaign_id Unused here (kept for the shared kernel call signature).
		 * @return true|string True when every provided value is readable, else the expected shape.
		 */
		public static function validate_map( $arg, $raw, $campaign_id = 0 ) {
			unset( $campaign_id );
			if ( ! is_array( $raw ) ) {
				return 'expected an object/map of field names';
			}
			if ( 'tracking_tags' === $arg ) {
				return self::validate_tracking_map( $raw );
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
				$value = self::sanitize( $meta['type'], $raw[ $key ] );
				if ( empty( $value['ok'] ) ) {
					return sprintf( '%s: expected %s', $key, $value['expected'] );
				}
			}
			return true;
		}

		/**
		 * The read-only twin of apply_tracking_tags(): row shape + field values. Slot existence is
		 * NOT checked here (it needs the campaign's current list), so the writer still owns that
		 * part — a bad slot is refused there with the same invalid_value code.
		 *
		 * @param array $raw List of row operations.
		 * @return true|string
		 */
		private static function validate_tracking_map( $raw ) {
			if ( ! self::is_list( $raw ) ) {
				return 'expected a LIST of row objects like [{"slot":1,"time":"1:59","name":"…"}]';
			}
			$allowed  = array( 'slot', 'delete', 'time', 'name', 'slug', 'pixel' );
			$position = 0;
			foreach ( $raw as $entry ) {
				$position++;
				if ( ! is_array( $entry ) ) {
					return 'tracking_tags[' . $position . ']: expected an object';
				}
				foreach ( array_keys( $entry ) as $k ) {
					if ( ! in_array( (string) $k, $allowed, true ) ) {
						return 'tracking_tags[' . $position . ']: expected only these fields: ' . implode( ', ', $allowed );
					}
				}
				if ( array_key_exists( 'slot', $entry ) && ( ! is_numeric( $entry['slot'] ) || (int) $entry['slot'] < 1 ) ) {
					return 'tracking_tags[' . $position . '].slot: expected an integer >= 1';
				}
				foreach ( array( 'time', 'name', 'slug', 'pixel' ) as $field ) {
					if ( ! array_key_exists( $field, $entry ) ) {
						continue;
					}
					$value = self::sanitize_tracking_field( $field, $entry[ $field ] );
					if ( empty( $value['ok'] ) ) {
						return sprintf( 'tracking_tags[%d].%s: expected %s', $position, $field, $value['expected'] );
					}
				}
			}
			return true;
		}

		/**
		 * Write every Tier-2 argument present in $args onto the campaign object.
		 *
		 * @param object              $webinar   Campaign object (mutated on success).
		 * @param array<string,mixed> $args      Full tool args.
		 * @param string              $type_hint 'live'|'evergreen' when the create path knows it, else ''.
		 * @return array{error:array|null,changed:string[],attempted:string[],results:array<string,mixed>}
		 */
		public static function apply_all( $webinar, $args, $type_hint = '' ) {
			$res = array(
				'error'     => null,
				'changed'   => array(),
				'attempted' => array(),
				'results'   => array(),
			);
			if ( ! is_object( $webinar ) || ! is_array( $args ) ) {
				return $res;
			}
			foreach ( self::arg_names() as $arg ) {
				if ( ! array_key_exists( $arg, $args ) ) {
					continue;
				}
				$raw = $args[ $arg ];
				if ( ! is_array( $raw ) ) {
					$res['error'] = array(
						'code'    => 'invalid_value',
						'message' => sprintf(
							'The "%s" field must be an object/map of field names (got %s).',
							$arg,
							gettype( $raw )
						),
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
				$res['changed']   = array_merge( $res['changed'], $one['changed'] );
				$res['attempted'][] = $arg;
				$res['results'][ $arg ] = self::readback( $webinar, $arg );
			}
			return $res;
		}

		/**
		 * Apply ONE structured map (or the tracking list) to the campaign object. Validates
		 * everything BEFORE the first write, so an invalid map changes nothing.
		 *
		 * @param object              $webinar   Campaign object (mutated on success).
		 * @param array<string,mixed> $raw       The map / list.
		 * @param string              $arg       Argument name.
		 * @param string              $type_hint 'live'|'evergreen'|''.
		 * @return array{changed:string[],unknown_keys:string[],invalid:array<string,string>}
		 */
		public static function apply( $webinar, $raw, $arg, $type_hint = '' ) {
			if ( 'tracking_tags' === $arg ) {
				return self::apply_tracking_tags( $webinar, $raw );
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
				// A field whose editor slot only exists under a condition (e.g. the legacy/new
				// email-template switch on a campaign that already carries templates_version) is
				// refused there, so a write can never be confirmed while it changes nothing (F1).
				$requirement = self::field_requirement( $key, $webinar, $raw );
				if ( '' !== $requirement ) {
					$invalid[ $key ] = $requirement;
					continue;
				}
				$value = self::sanitize( $meta['type'], $raw[ $key ] );
				if ( ! empty( $value['ok'] ) ) {
					$clean[ $key ] = self::adapt_value_for_format( $key, $value['value'], $is_evergreen );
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
		 * Apply the tracking-tag list. Slots address the ORIGINAL list; an omitted slot
		 * appends. Nothing is written unless every row validates.
		 *
		 * @param object $webinar Campaign object (mutated on success).
		 * @param array  $raw     List of row operations.
		 * @return array{changed:string[],unknown_keys:string[],invalid:array<string,string>}
		 */
		private static function apply_tracking_tags( $webinar, $raw ) {
			$out = array(
				'changed'      => array(),
				'unknown_keys' => array(),
				'invalid'      => array(),
			);
			if ( ! is_object( $webinar ) || ! is_array( $raw ) ) {
				return $out;
			}
			// F5 (Prüfer 2026-09-12): a single row object ({"slot":1,...}) is NOT a list. Say so
			// plainly instead of reporting tracking_tags[1] "expected an object".
			if ( ! self::is_list( $raw ) ) {
				$out['invalid']['tracking_tags'] = 'a LIST of row objects like [{"slot":1,"time":"1:59","name":"…"}] (a single object was sent)';
				return $out;
			}
			$orig     = self::tracking_rows_raw( $webinar );
			$count    = count( $orig );
			$ops      = array();
			$invalid  = array();
			$unknown  = array();
			$allowed  = array( 'slot', 'delete', 'time', 'name', 'slug', 'pixel' );
			$position = 0;
			foreach ( $raw as $entry ) {
				$position++;
				if ( ! is_array( $entry ) ) {
					$invalid[ 'tracking_tags[' . $position . ']' ] = 'an object';
					continue;
				}
				foreach ( array_keys( $entry ) as $k ) {
					if ( ! in_array( (string) $k, $allowed, true ) ) {
						$unknown[] = 'tracking_tags[' . $position . '].' . (string) $k;
					}
				}
				$op = array( 'fields' => array() );
				if ( array_key_exists( 'slot', $entry ) ) {
					if ( ! is_numeric( $entry['slot'] ) || (int) $entry['slot'] < 1 ) {
						$invalid[ 'tracking_tags[' . $position . '].slot' ] = 'an integer >= 1';
					} else {
						$op['slot'] = (int) $entry['slot'];
					}
				}
				if ( ! empty( $entry['delete'] ) ) {
					$op['delete'] = true;
					if ( empty( $op['slot'] ) ) {
						$invalid[ 'tracking_tags[' . $position . '].slot' ] = 'required together with delete';
					}
				}
				foreach ( array( 'time', 'name', 'slug', 'pixel' ) as $field ) {
					if ( ! array_key_exists( $field, $entry ) ) {
						continue;
					}
					$value = self::sanitize_tracking_field( $field, $entry[ $field ] );
					if ( ! empty( $value['ok'] ) ) {
						$op['fields'][ $field ] = $value['value'];
					} else {
						$invalid[ 'tracking_tags[' . $position . '].' . $field ] = $value['expected'];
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
					$invalid[ 'tracking_tags[' . ( $i + 1 ) . '].slot' ] = ( $count > 0 )
						? sprintf( 'an existing tag 1-%d (omit the slot to append a new one)', $count )
						: 'no existing tag to address (omit the slot to append a new one)';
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
					$appended[] = $op['fields'];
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
			$clean = function_exists( 'wi_sanitize_tracking_tags_array' ) ? wi_sanitize_tracking_tags_array( $final ) : $final;
			if ( wp_json_encode( $orig ) !== wp_json_encode( $clean ) ) {
				$webinar->tracking_tags = $clean;
				$out['changed']         = array( 'tracking_tags' );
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
				$expected = ( 'tracking_tags' === $arg )
					? 'slot, delete, time, name, slug, pixel'
					: implode( ', ', self::keys( $arg ) );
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
		 * @return array
		 */
		public static function readback( $webinar, $arg ) {
			if ( 'tracking_tags' === $arg ) {
				return self::tracking_tag_rows( $webinar );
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
		 * The complete Tier-2 read-back for one campaign: every group keyed by its argument
		 * name. One reader for wi_get_webinar, wi_status and the Mini payload.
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
		 * The editor's own LIVE/EVERGREEN gate (webinarignition_is_auto: webinar_date === 'AUTO'),
		 * so a field is only written where the editor really displays it. A type hint from the
		 * create path wins over the stored marker.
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
		 * Sanitize one value by its type token. Returns {ok:true,value:mixed} or
		 * {ok:false,expected:string}. Never guesses: an unreadable value is refused.
		 *
		 * @param string $type  Type token from field_meta().
		 * @param mixed  $value Raw value.
		 * @return array{ok:bool,value?:mixed,expected?:string}
		 */
		private static function sanitize( $type, $value ) {
			if ( is_array( $value ) || is_object( $value ) ) {
				return array( 'ok' => false, 'expected' => 'a single readable value' );
			}
			if ( 'html' === $type ) {
				return array( 'ok' => true, 'value' => wp_kses_post( (string) $value ) );
			}
			if ( 'textarea' === $type ) {
				return array( 'ok' => true, 'value' => sanitize_textarea_field( (string) $value ) );
			}
			if ( 'text' === $type ) {
				return array( 'ok' => true, 'value' => sanitize_text_field( (string) $value ) );
			}
			if ( 'embed' === $type ) {
				$raw = (string) $value;
				$out = function_exists( 'wi_sanitize_live_video_embed_code' ) ? wi_sanitize_live_video_embed_code( $raw ) : wp_kses_post( $raw );
				if ( '' !== trim( $raw ) && '' === trim( (string) $out ) ) {
					return array( 'ok' => false, 'expected' => 'embed/iframe code or a YouTube/Vimeo link (or "" to clear it)' );
				}
				return array( 'ok' => true, 'value' => $out );
			}
			if ( 'snippet' === $type ) {
				$raw = (string) $value;
				$out = function_exists( 'wi_sanitize_raw_admin_snippet' ) ? wi_sanitize_raw_admin_snippet( $raw ) : wp_kses_post( $raw );
				if ( '' !== trim( $raw ) && '' === trim( (string) $out ) ) {
					return array( 'ok' => false, 'expected' => 'embed/script code (or "" to clear it)' );
				}
				return array( 'ok' => true, 'value' => $out );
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
			if ( 'email' === $type ) {
				$raw = trim( (string) $value );
				if ( '' === $raw ) {
					return array( 'ok' => true, 'value' => '' );
				}
				$email = sanitize_email( $raw );
				if ( '' === $email || ! is_email( $email ) ) {
					return array( 'ok' => false, 'expected' => 'an email address (or "" to clear it)' );
				}
				return array( 'ok' => true, 'value' => $email );
			}
			if ( 'email_list' === $type ) {
				$raw = trim( (string) $value );
				if ( '' === $raw ) {
					return array( 'ok' => true, 'value' => '' );
				}
				$parts = array_filter( array_map( 'trim', explode( ',', $raw ) ), 'strlen' );
				$clean = array();
				foreach ( $parts as $part ) {
					$email = sanitize_email( $part );
					if ( '' === $email || ! is_email( $email ) ) {
						return array( 'ok' => false, 'expected' => 'one or more email addresses separated by commas' );
					}
					$clean[] = $email;
				}
				return array( 'ok' => true, 'value' => implode( ', ', $clean ) );
			}
			if ( 'date_mdy' === $type ) {
				$raw = trim( (string) $value );
				if ( '' === $raw ) {
					return array( 'ok' => true, 'value' => '' );
				}
				$date = null;
				if ( preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $raw, $m ) ) {
					if ( checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
						$date = sprintf( '%02d-%02d-%04d', (int) $m[2], (int) $m[3], (int) $m[1] );
					}
				} elseif ( preg_match( '/^(\d{1,2})-(\d{1,2})-(\d{4})$/', $raw, $m ) ) {
					if ( checkdate( (int) $m[1], (int) $m[2], (int) $m[3] ) ) {
						$date = sprintf( '%02d-%02d-%04d', (int) $m[1], (int) $m[2], (int) $m[3] );
					}
				}
				if ( null === $date ) {
					return array( 'ok' => false, 'expected' => 'a date like "2026-10-01" (or "" to clear it)' );
				}
				return array( 'ok' => true, 'value' => $date );
			}
			if ( 'time_hhmm' === $type ) {
				$raw = trim( (string) $value );
				if ( '' === $raw ) {
					return array( 'ok' => true, 'value' => '' );
				}
				if ( preg_match( '/^(\d{1,2}):(\d{2})$/', $raw, $m ) && (int) $m[1] <= 23 && (int) $m[2] <= 59 ) {
					return array( 'ok' => true, 'value' => sprintf( '%02d:%02d', (int) $m[1], (int) $m[2] ) );
				}
				return array( 'ok' => false, 'expected' => 'a 24h time like "17:30" (or "" to clear it)' );
			}
			if ( 0 === strpos( $type, 'int:' ) ) {
				// "int:min" (open above) or "int:min:max" (bounded both ways). The upper bound was
				// added 2026-09-13 (#Schreib-Harness): a value like "999999999 Minuten" passed the
				// lower bound check and was stored, though no field can mean it. "*" = deliberately
				// open (e.g. replay_order_time in seconds).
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
			if ( 'showhide' === $type ) {
				$bool = self::bool_word( $value );
				if ( null === $bool ) {
					return array( 'ok' => false, 'expected' => '"show" or "hide"' );
				}
				return array( 'ok' => true, 'value' => $bool ? 'show' : 'hide' );
			}
			if ( 'redirecttoggle' === $type ) {
				// The editor's own dropdown stores "1" for OFF and "redirect" for ON. F4 (Prüfer
				// 2026-09-12): "1"/1/true read as ON (intuitive); only 0/false/no/off are OFF.
				if ( is_bool( $value ) ) {
					return array( 'ok' => true, 'value' => $value ? 'redirect' : '1' );
				}
				if ( is_int( $value ) || is_float( $value ) ) {
					if ( 1 === (int) $value ) {
						return array( 'ok' => true, 'value' => 'redirect' );
					}
					if ( 0 === (int) $value ) {
						return array( 'ok' => true, 'value' => '1' );
					}
					return array( 'ok' => false, 'expected' => '"redirect"/"1"/true (on) or "0"/false/"off" (off)' );
				}
				$word = strtolower( trim( (string) $value ) );
				if ( in_array( $word, array( 'redirect', '1', 'on', 'yes', 'true', 'enabled', 'enable', 'show' ), true ) ) {
					return array( 'ok' => true, 'value' => 'redirect' );
				}
				if ( in_array( $word, array( '', '0', 'off', 'no', 'false', 'disabled', 'disable', 'hide', 'none' ), true ) ) {
					return array( 'ok' => true, 'value' => '1' );
				}
				return array( 'ok' => false, 'expected' => '"redirect"/"1"/true (on) or "0"/false/"off" (off)' );
			}
			if ( 0 === strpos( $type, 'enum:' ) ) {
				$allowed = explode( ',', substr( $type, 5 ) );
				$candidate = strtolower( trim( (string) $value ) );
				if ( in_array( $candidate, $allowed, true ) ) {
					return array( 'ok' => true, 'value' => $candidate );
				}
				return array( 'ok' => false, 'expected' => 'one of: ' . implode( ', ', $allowed ) );
			}
			return array( 'ok' => false, 'expected' => 'a readable value' );
		}

		/**
		 * Sanitize one tracking-tag field with the same sanitizers the admin save uses.
		 *
		 * @param string $field time|name|slug|pixel.
		 * @param mixed  $value Raw value.
		 * @return array{ok:bool,value?:string,expected?:string}
		 */
		private static function sanitize_tracking_field( $field, $value ) {
			if ( is_array( $value ) || is_object( $value ) ) {
				return array( 'ok' => false, 'expected' => 'a single readable value' );
			}
			if ( 'slug' === $field ) {
				return array( 'ok' => true, 'value' => sanitize_key( (string) $value ) );
			}
			if ( 'pixel' === $field ) {
				return array( 'ok' => true, 'value' => function_exists( 'wi_sanitize_tracking_pixel_code' ) ? wi_sanitize_tracking_pixel_code( (string) $value ) : wp_kses_post( (string) $value ) );
			}
			return array( 'ok' => true, 'value' => sanitize_text_field( (string) $value ) );
		}

		/**
		 * The stored tracking tags as a list of {time,name,slug,pixel} arrays (no slot).
		 *
		 * @param object $webinar Campaign object.
		 * @return array<int,array<string,string>>
		 */
		private static function tracking_rows_raw( $webinar ) {
			if ( ! is_object( $webinar ) ) {
				return array();
			}
			$raw = isset( $webinar->tracking_tags ) ? $webinar->tracking_tags : array();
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
				$out[] = array(
					'time'  => self::to_string( isset( $row['time'] ) ? $row['time'] : '' ),
					'name'  => self::to_string( isset( $row['name'] ) ? $row['name'] : '' ),
					'slug'  => self::to_string( isset( $row['slug'] ) ? $row['slug'] : '' ),
					'pixel' => self::to_string( isset( $row['pixel'] ) ? $row['pixel'] : '' ),
				);
			}
			return $out;
		}

		/**
		 * The stored tracking tags with their slot number, for the read-back.
		 *
		 * @param object $webinar Campaign object.
		 * @return array<int,array<string,mixed>>
		 */
		private static function tracking_tag_rows( $webinar ) {
			$rows = self::tracking_rows_raw( $webinar );
			$out  = array();
			foreach ( $rows as $i => $row ) {
				$out[] = array_merge( array( 'slot' => $i + 1 ), $row );
			}
			return $out;
		}

		/**
		 * A tolerant boolean word -> bool, or null when it is neither. Empty reads as OFF.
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
			if ( in_array( $word, array( '1', 'yes', 'y', 'true', 'on', 'show', 'enabled', 'enable', 'an', 'ein' ), true ) ) {
				return true;
			}
			if ( in_array( $word, array( '', '0', 'no', 'n', 'false', 'off', 'hide', 'disabled', 'disable', 'aus' ), true ) ) {
				return false;
			}
			return null;
		}

		/**
		 * F2 (Prüfer 2026-09-12): store the OFF token the editor of THIS format actually expects.
		 * too_late_lockout is the one field whose dropdown token differs between the branches:
		 * the LIVE editor uses [false] (tab2.php:1550), the evergreen editor [hide] (tab2.php:1466).
		 * ON is "show" in both, and the consumer only tests for "show".
		 *
		 * @param string $key          Canonical field name.
		 * @param mixed  $value        Sanitized value.
		 * @param bool   $is_evergreen Campaign is an evergreen/auto webinar.
		 * @return mixed
		 */
		private static function adapt_value_for_format( $key, $value, $is_evergreen ) {
			if ( 'too_late_lockout' === $key && 'show' !== $value ) {
				return $is_evergreen ? 'hide' : 'false';
			}
			return $value;
		}

		/**
		 * #tier2-mail-footer (2026-09-12): a per-field condition under which the editor only
		 * DISPLAYS the field. Returns the reason string (goes verbatim into the refusal) or ''.
		 *
		 * use_new_email_signup_template: the editor renders the switch only while the campaign
		 * has no templates_version (UI/app/tab8.php:99), and every mail sender ORs it with
		 * templates_version (inc/callback.php:2653, inc/wi-lead-mail-async.php:657, …) — so on a
		 * campaign that already carries a fixed template version the switch cannot change
		 * anything. Refuse it there instead of confirming a no-op.
		 *
		 * @param string $key     Canonical field name.
		 * @param object $webinar Campaign object.
		 * @param array  $raw     The map being applied (a same-call switch value wins).
		 * @return string
		 */
		private static function field_requirement( $key, $webinar, $raw = array() ) {
			if ( 'use_new_email_signup_template' === $key
				&& is_object( $webinar )
				&& property_exists( $webinar, 'templates_version' )
				&& ! empty( $webinar->templates_version ) ) {
				return 'a LEGACY campaign without a fixed email-template version — this one already uses the current templates, so the legacy/new switch changes nothing';
			}
			// F2 (Prüfer 2026-09-12): the per-webinar footers are read ONLY inside the current
			// template branch of every sender — ! empty(templates_version) || use_new === 'yes'
			// (inc/callback.php:2653, inc/schedule_email_live_fn.php:245/690,
			// inc/wi-lead-mail-async.php:657/898). On a campaign that still sends the legacy
			// layout the write would be confirmed while the footer is never shown, so refuse it
			// there (invalid_value) instead of storing a dead value.
			if ( in_array( $key, self::mail_footer_keys(), true )
				&& ! self::new_email_template_branch_active( $webinar, $raw ) ) {
				return 'a campaign that already sends the CURRENT email layout — this webinar still sends the LEGACY layout, where a per-webinar footer is ignored; set use_new_email_signup_template to "yes" first (or leave this footer out)';
			}
			return '';
		}

		/**
		 * The per-webinar footer keys of the "mail_settings" group. Only these six+six are tied
		 * to the email-template branch below — the Q/A answer-email footer of
		 * "notification_settings" (show_or_hide_local_qstn_answer_email_footer,
		 * qstn_answer_email_footer) is read unconditionally by inc/callback.php and stays open.
		 *
		 * @return string[]
		 */
		private static function mail_footer_keys() {
			return array(
				'local_email_signup_footer',
				'local_notiff_1_footer',
				'local_notiff_2_footer',
				'local_notiff_3_footer',
				'local_notiff_4_footer',
				'local_notiff_5_footer',
				'show_or_hide_local_email_signup_footer',
				'show_or_hide_local_notiff_1_footer',
				'show_or_hide_local_notiff_2_footer',
				'show_or_hide_local_notiff_3_footer',
				'show_or_hide_local_notiff_4_footer',
				'show_or_hide_local_notiff_5_footer',
			);
		}

		/**
		 * F2/F3 (Prüfer 2026-09-12): true when the senders take the current-template branch for
		 * this campaign — exactly `! empty( $webinar->templates_version ) || 'yes' ===
		 * use_new_email_signup_template`, the consumer condition. A value for the switch passed
		 * in the SAME call wins, so "switch the layout on AND give it its own footer" is one
		 * accepted write. '' and '0' count as empty, exactly as the senders' `! empty()` does
		 * (F3) — so a stored templates_version '0' does not lock the switch.
		 *
		 * @param object              $webinar Campaign object.
		 * @param array<string,mixed> $raw     The map being applied (may carry the switch).
		 * @return bool
		 */
		private static function new_email_template_branch_active( $webinar, $raw = array() ) {
			if ( ! is_object( $webinar ) ) {
				return false;
			}
			if ( property_exists( $webinar, 'templates_version' ) && ! empty( $webinar->templates_version ) ) {
				return true;
			}
			$use_new = property_exists( $webinar, 'use_new_email_signup_template' )
				? $webinar->use_new_email_signup_template
				: '';
			if ( is_array( $raw ) && array_key_exists( 'use_new_email_signup_template', $raw ) ) {
				$use_new = $raw['use_new_email_signup_template'];
			}
			return ( is_scalar( $use_new ) && 'yes' === (string) $use_new );
		}

		/**
		 * A safe scalar -> string, so an object/array stored in a text field can never raise a
		 * PHP "Object could not be converted to string" during a read-back (F6, Prüfer 2026-09-12).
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
		 * One read-back value: arrays pass through, objects become their JSON-decoded array (never
		 * a fatal cast), everything scalar becomes a string (F6).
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
		 * array_is_list() exists on PHP 8.1+, so keep the manual fallback for older runtimes.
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
