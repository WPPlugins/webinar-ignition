<?php
/**
 * Cross-builder floating shortcode panel (registration + thank-you).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_builder_panel_normalize_surface' ) ) {
	/**
	 * @param string $surface registration|thankyou|reg|ty.
	 * @return string reg|ty
	 */
	function wi_builder_panel_normalize_surface( $surface ) {
		$surface = sanitize_key( (string) $surface );
		if ( in_array( $surface, array( 'thankyou', 'ty' ), true ) ) {
			return 'ty';
		}
		return 'reg';
	}
}

if ( ! function_exists( 'wi_builder_panel_surface_label' ) ) {
	/**
	 * Human-readable label for a normalized surface.
	 *
	 * @param string $surface reg|ty.
	 * @return string
	 */
	function wi_builder_panel_surface_label( $surface ) {
		return 'ty' === wi_builder_panel_normalize_surface( $surface )
			? __( 'Thank-you', 'webinar-ignition' )
			: __( 'Registration', 'webinar-ignition' );
	}
}

if ( ! function_exists( 'wi_builder_panel_permission_error_message' ) ) {
	/**
	 * @return string
	 */
	function wi_builder_panel_permission_error_message() {
		return __( 'You do not have permission to do this.', 'webinar-ignition' );
	}
}

if ( ! function_exists( 'wi_builder_panel_ajax_require_panel_access' ) ) {
	/**
	 * @param int $post_id Editor page id (0 allowed for unsaved drafts).
	 * @return void
	 */
	function wi_builder_panel_ajax_require_panel_access( $post_id ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => wi_builder_panel_permission_error_message() ), 403 );
		}
		$post_id = absint( $post_id );
		if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => wi_builder_panel_permission_error_message() ), 403 );
		}
	}
}

if ( ! function_exists( 'wi_builder_panel_get_admin_ui_locale' ) ) {
	/**
	 * WP user locale in admin, else site locale (never webinar_lang for panel chrome).
	 *
	 * @return string
	 */
	function wi_builder_panel_get_admin_ui_locale() {
		if ( is_admin() && function_exists( 'get_user_locale' ) ) {
			$user_locale = get_user_locale();
			if ( is_string( $user_locale ) && '' !== $user_locale ) {
				return $user_locale;
			}
		}
		return function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
	}
}

if ( ! function_exists( 'wi_builder_panel_with_admin_ui_locale' ) ) {
	/**
	 * Run callback while plugin strings resolve in admin/site locale.
	 *
	 * @param callable $callback Callable.
	 * @return mixed
	 */
	function wi_builder_panel_with_admin_ui_locale( $callback ) {
		if ( ! is_callable( $callback ) ) {
			return null;
		}
		$locale   = wi_builder_panel_get_admin_ui_locale();
		$switched = false;
		if ( function_exists( 'switch_to_locale' ) && is_string( $locale ) && '' !== $locale ) {
			$switched = (bool) switch_to_locale( $locale );
		}
		$result = call_user_func( $callback );
		if ( $switched && function_exists( 'restore_previous_locale' ) ) {
			restore_previous_locale();
		}
		return $result;
	}
}

if ( ! function_exists( 'wi_builder_panel_get_i18n_strings' ) ) {
	/**
	 * @return array<string,string>
	 */
	function wi_builder_panel_get_i18n_strings() {
		return wi_builder_panel_with_admin_ui_locale(
			static function () {
				return array(
					'title'          => __( 'WI Shortcodes', 'webinar-ignition' ),
					'surfaceReg'     => __( 'Registration', 'webinar-ignition' ),
					'surfaceTy'      => __( 'Thank-you', 'webinar-ignition' ),
					'copy'           => __( 'Copy', 'webinar-ignition' ),
					'copySelection'  => __( 'Copy selection', 'webinar-ignition' ),
					'copied'         => __( 'Copied', 'webinar-ignition' ),
					/* translators: %s: next step */
					'copiedNext'     => __( 'Copied. Next: %s', 'webinar-ignition' ),
					'preview'        => __( 'Live preview', 'webinar-ignition' ),
					'surfaceLockedInfo' => __( 'This page is locked to registration or thank-you for its webinar. The other type cannot be used here.', 'webinar-ignition' ),
					'campaignLockedLabel' => __( 'Webinar (locked)', 'webinar-ignition' ),
					'mixedChooseTitle' => __( 'This page mixes registration and thank-you shortcodes.', 'webinar-ignition' ),
					'mixedChooseBody' => __( 'Choose one. Shortcodes of the other type will be removed from this page.', 'webinar-ignition' ),
					'mixedChooseReg' => __( 'Keep registration', 'webinar-ignition' ),
					'mixedChooseTy' => __( 'Keep thank-you', 'webinar-ignition' ),
					'mixedChooseConfirm' => __( 'Remove the other shortcodes from this page?', 'webinar-ignition' ),
					'selectWebinar'  => __( 'Webinar', 'webinar-ignition' ),
					'previewLoading' => __( 'Loading preview…', 'webinar-ignition' ),
					'previewError'   => __( 'Preview failed. Check the shortcode syntax.', 'webinar-ignition' ),
					'previewClose'   => __( 'Close preview', 'webinar-ignition' ),
					'collapse'       => __( 'Collapse', 'webinar-ignition' ),
					'expand'         => __( 'Expand', 'webinar-ignition' ),
					'setupAskTitle'   => __( 'Registration page', 'webinar-ignition' ),
					'setupAskBody'    => __( 'Do you already have a registration page where you want to insert the webinar registration?', 'webinar-ignition' ),
					'setupYes'        => __( 'Yes, I have a page', 'webinar-ignition' ),
					'setupNo'         => __( 'No, create a new page', 'webinar-ignition' ),
					'setupPickLabel'  => __( 'Choose a page', 'webinar-ignition' ),
					'setupPickBtn'    => __( 'Use this page', 'webinar-ignition' ),
					'setupViewPages'  => __( 'View all pages', 'webinar-ignition' ),
					/* translators: %1$s: current step, %2$s: total steps */
					'setupProgress'   => __( 'Step %1$s of %2$s', 'webinar-ignition' ),
					'setupWebinarTitle' => __( 'Step 1: Choose your webinar', 'webinar-ignition' ),
					'setupWebinarBody'  => __( 'Select which webinar this registration page is for. Shortcodes will use this webinar ID.', 'webinar-ignition' ),
					'setupWebinarPickBtn' => __( 'Continue with this webinar', 'webinar-ignition' ),
					'setupWebinarSelectPlaceholder' => __( 'Select a webinar…', 'webinar-ignition' ),
					'campaignSearchPlaceholder' => __( 'Search by webinar ID or name…', 'webinar-ignition' ),
					'campaignSearchEmpty' => __( 'No webinars match your search.', 'webinar-ignition' ),
					'setupWebinarLoading' => __( 'Loading your webinars…', 'webinar-ignition' ),
					'setupWebinarEmpty' => __( 'No webinars found. Create a webinar first.', 'webinar-ignition' ),
					'setupWebinarCreateBtn' => __( 'Create a new webinar', 'webinar-ignition' ),
					'setupPageTitle'  => __( 'Step 2: Create your page', 'webinar-ignition' ),
					'setupPageBody'   => __( 'Add a page title and click Save draft. You will publish after adding registration shortcodes.', 'webinar-ignition' ),
					'setupSavedDraft' => __( 'I saved draft, continue', 'webinar-ignition' ),
					'setupStep1Title' => __( 'Step 3: Open your page builder', 'webinar-ignition' ),
					'setupStep1Body'  => __( 'On this page, click the page builder button you already use (for example Edit with Elementor). The WI panel stays on the right. Click Continue there when you are ready for shortcodes.', 'webinar-ignition' ),
					'setupStep1TitleBlock' => __( 'Step 3: Add shortcodes to this page', 'webinar-ignition' ),
					'setupStep1BodyBlock'  => __( 'You are already in the WordPress editor. Copy the shortcodes below into this page.', 'webinar-ignition' ),
					'setupStep2Body'  => __( 'When you are in your page builder, click Continue here to show shortcodes you can copy and paste.', 'webinar-ignition' ),
					'setupBuildTitle' => __( 'Step 4: Build your registration page', 'webinar-ignition' ),
					'setupBuildTitleTy' => __( 'Step 4: Build your thank-you page', 'webinar-ignition' ),
					'setupBuildBody'  => __( 'Copy the shortcodes below into your page builder. Add video, registration, and footer blocks. Fill in content and style the page until it looks right.', 'webinar-ignition' ),
					'setupBuildBodyTy'  => __( 'Copy the shortcodes below into your page. Add headline, ticket, countdown, and footer blocks. Style the page until it looks right.', 'webinar-ignition' ),
					'setupBuildDoneBtn' => __( 'I finished building: continue', 'webinar-ignition' ),
					'setupBuildNeedShortcodes' => __( 'Add at least one WebinarIgnition shortcode to this page, save, then continue.', 'webinar-ignition' ),
					'setupLandingTitle' => __( 'More conversions: distraction-free landing?', 'webinar-ignition' ),
					'setupLandingBody'  => __( 'Hide the site header and menu so visitors focus on register or confirm. Use a minimal WebinarIgnition footer ([webinarignition_footer]).', 'webinar-ignition' ),
					'setupLandingApplyBtn' => __( 'Use landing template', 'webinar-ignition' ),
					'setupLandingSkipBtn' => __( 'Keep current template', 'webinar-ignition' ),
					'setupLandingPreviewBtn' => __( 'Preview page', 'webinar-ignition' ),
					'setupLandingCompareLeft' => __( 'With menu & footer', 'webinar-ignition' ),
					'setupLandingCompareRight' => __( 'Header off · converting', 'webinar-ignition' ),
					'setupLandingApplied' => __( 'Template applied. Preview, then continue to publish.', 'webinar-ignition' ),
					'setupLandingSaveFailed' => __( 'Could not save the page template. Click Save, then try again.', 'webinar-ignition' ),
					'landingMakeBtn'    => __( 'WI Landing Page Template', 'webinar-ignition' ),
					'landingRestoreBtn' => __( 'Restore WP default page template', 'webinar-ignition' ),
					'setupPbChromeTitle' => __( 'More conversions: hide the site header', 'webinar-ignition' ),
					'setupPbChromeBody'  => __( 'On registration and thank-you pages, a clean landing layout converts better. In your page builder, choose a blank or canvas template (or turn off header and theme footer). Keep a minimal footer with the WebinarIgnition footer shortcode below.', 'webinar-ignition' ),
					'setupPbChromeHint'  => __( 'Tip: Elementor Canvas, Thrive blank, Divi blank, Oxygen / OP landing, WPBakery full width - same idea.', 'webinar-ignition' ),
					'setupPbChromeContinue' => __( 'I set a blank / no-header layout - continue', 'webinar-ignition' ),
					'setupPbChromeSkip' => __( 'Keep my theme header for now', 'webinar-ignition' ),
					'setupPublishTitle' => __( 'Step 5: Publish your registration page', 'webinar-ignition' ),
					'setupPublishTitleTy' => __( 'Step 5: Publish your thank-you page', 'webinar-ignition' ),
					'setupPublishBody'  => __( 'Publish this page so visitors can register. Without a published registration page your webinar cannot accept sign-ups.', 'webinar-ignition' ),
					'setupPublishBodyTy'  => __( 'Publish this page so confirmed registrants see your thank-you screen after sign-up.', 'webinar-ignition' ),
					'setupPublishNow'   => __( 'Publish now', 'webinar-ignition' ),
					'setupPublishBuilderHint' => __( 'Page builders usually only Save a draft. Click "Publish now" here to make this page live for visitors.', 'webinar-ignition' ),
					'setupPublishFailed' => __( 'Could not publish this page. Check that you can publish pages, then try again.', 'webinar-ignition' ),
					'setupOpenNewPage'  => __( 'Add new page', 'webinar-ignition' ),
					'setupOpenEditPage' => __( 'Open page to publish', 'webinar-ignition' ),
					'setupRefresh'      => __( 'I published: continue', 'webinar-ignition' ),
					'setupDashboardBtn' => __( 'Open webinar dashboard', 'webinar-ignition' ),
					'setupBackBtn'    => __( 'Back', 'webinar-ignition' ),
					'setupGoBackBtn'  => __( 'Go back', 'webinar-ignition' ),
					'setupContinue'   => __( 'Continue', 'webinar-ignition' ),
					'setupSkipWizard' => __( 'Skip wizard: show shortcodes only', 'webinar-ignition' ),
					'setupCompleteTitle' => __( 'Your registration page is ready', 'webinar-ignition' ),
					'setupCompleteTitleTy' => __( 'Your thank-you page is ready', 'webinar-ignition' ),
					'setupCompleteBody'  => __( 'Open your page in a new tab and link it to your webinar there. Then continue to the setup checklist.', 'webinar-ignition' ),
					'setupCompleteBodyTy' => __( 'Open your thank-you page in a new tab and link it to your webinar there. Then continue to the setup checklist.', 'webinar-ignition' ),
					'setupViewPage'   => __( 'View published page', 'webinar-ignition' ),
					'setupOpenRegPage' => __( 'Open registration page', 'webinar-ignition' ),
					'setupOpenTyPage' => __( 'Open thank-you page', 'webinar-ignition' ),
					'setupAttachRegPage' => __( 'Attach page to webinar', 'webinar-ignition' ),
					'setupAttachTyPage' => __( 'Link thank-you page to webinar', 'webinar-ignition' ),
					'setupLinkThisPage' => __( 'Link this page', 'webinar-ignition' ),
					'setupLinkThisPageFailed' => __( 'Could not link this page. Try again, or use the WebinarIgnition box on the published page.', 'webinar-ignition' ),
					'setupAttachRegPageHint' => __( 'Click "Link this page" here, or open the page and use the WebinarIgnition box: Link to campaign.', 'webinar-ignition' ),
					'setupAttachTyPageHint' => __( 'Click "Link this page" here, or open the page and use the WebinarIgnition box: Link & set as thank-you page.', 'webinar-ignition' ),
					'setupOpenSettings' => __( 'Open webinar settings', 'webinar-ignition' ),
					'setupNextChecklist' => __( 'Next: Setup checklist', 'webinar-ignition' ),
					'setupChecklistLockedHint' => __( 'Link your page first (step 2) to unlock.', 'webinar-ignition' ),
					'setupWizardClosed' => __( 'Wizard completed: nice work! Your custom registration page is ready.', 'webinar-ignition' ),
					'setupWizardClosedTy' => __( 'Wizard completed: nice work! Your custom thank-you page is ready.', 'webinar-ignition' ),
					'setupWizardClosing' => __( 'Finish the steps above to complete the wizard.', 'webinar-ignition' ),
					'setupEditorChoiceTitle' => __( 'Step 3: Choose how you build this page', 'webinar-ignition' ),
					'setupEditorChoiceBody'  => __( 'Stay in the WordPress block editor, or open your page builder yourself from the WordPress toolbar (for example Edit with Elementor). You can change your mind until you continue to shortcodes.', 'webinar-ignition' ),
					'setupEditorStayBlock'   => __( 'Stay in WordPress editor', 'webinar-ignition' ),
					'setupEditorExternalHint' => __( 'Yes, I open this page in my page builder.', 'webinar-ignition' ),
					'setupPublishWebinar'    => __( 'Publish webinar', 'webinar-ignition' ),
					'setupPublishWebinarHint' => __( 'Your page is linked. Publish the webinar so visitors can register.', 'webinar-ignition' ),
					'setupPublishWebinarHintTy' => __( 'Your thank-you page is linked. Publish the webinar so registrants can complete sign-up.', 'webinar-ignition' ),
					'rescueTitle' => __( 'WebinarIgnition · Rescue', 'webinar-ignition' ),
					'rescueWhat' => __( 'What happened: a page builder saved over this WebinarIgnition layout.', 'webinar-ignition' ),
					'rescueBody' => __( 'Visitors no longer see your WebinarIgnition registration or thank-you layout on this page.', 'webinar-ignition' ),
					'rescueHint' => __( 'How to fix: Restore brings back the last good WebinarIgnition layout. Keep current editor only hides the frontend banner. Restore stays available here in WI Shortcuts.', 'webinar-ignition' ),
					'rescueRestore' => __( 'Restore WebinarIgnition layout', 'webinar-ignition' ),
					'rescueKeep' => __( 'Keep current editor', 'webinar-ignition' ),
					'rescuePreview' => __( 'What visitors see', 'webinar-ignition' ),
					'rescueWarnTitle' => __( 'Careful: page builder open', 'webinar-ignition' ),
					'rescueWarnBody' => __( 'This page has a WebinarIgnition layout. Saving in Elementor can replace what visitors see. After that, Rescue appears here in WI Shortcuts and as a banner on the live page.', 'webinar-ignition' ),
					'rescueBannerTitle' => __( 'Layout broken? Restore WebinarIgnition', 'webinar-ignition' ),
				);
			}
		);
	}
}

if ( ! function_exists( 'wi_builder_panel_reset_admin_ui_locale_after_preview' ) ) {
	/**
	 * Preview shortcodes may switch to webinar locale; panel chrome stays admin/site locale.
	 *
	 * @return void
	 */
	function wi_builder_panel_reset_admin_ui_locale_after_preview() {
		if ( class_exists( 'WebinarignitionManager' ) && is_callable( array( 'WebinarignitionManager', 'webinarignition_restore_locale' ) ) ) {
			WebinarignitionManager::webinarignition_restore_locale( (object) array( 'id' => 0 ) );
		}
		wi_builder_panel_with_admin_ui_locale( '__return_true' );
	}
}

if ( ! function_exists( 'wi_builder_panel_bulk_packages' ) ) {
	/**
	 * Bulk copy packages for registration or thank-you surfaces.
	 *
	 * @param string $surface     registration|thankyou|reg|ty.
	 * @param int    $campaign_id Campaign ID.
	 * @return array<int,array<string,string>>
	 */
	function wi_builder_panel_bulk_packages( $surface, $campaign_id ) {
		return wi_builder_panel_with_admin_ui_locale(
			static function () use ( $surface, $campaign_id ) {
				return wi_builder_panel_build_bulk_packages( $surface, $campaign_id );
			}
		);
	}
}

if ( ! function_exists( 'wi_builder_panel_build_bulk_packages' ) ) {
	/**
	 * @param string $surface     registration|thankyou|reg|ty.
	 * @param int    $campaign_id Campaign ID.
	 * @return array<int,array<string,string>>
	 */
	function wi_builder_panel_build_bulk_packages( $surface, $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		$id          = (string) $campaign_id;
		$surface     = wi_builder_panel_normalize_surface( $surface );

		if ( 'ty' === $surface ) {
			return array(
				array(
					'id'         => 'ty_title',
					'label'      => __( 'Title (top)', 'webinar-ignition' ),
					'hint'       => __( 'Full width above the two columns', 'webinar-ignition' ),
					'shortcodes' => '[webinarignition_ty_headline id="' . $id . '"]',
				),
				array(
					'id'         => 'ty_left',
					'label'      => __( 'Left column', 'webinar-ignition' ),
					'hint'       => __( 'Ticket, date, host, countdown, join link', 'webinar-ignition' ),
					'shortcodes' => '[webinarignition_ty_ticket_webinar id="' . $id . '"]' . "\n"
						. '[webinarignition_ty_ticket_date id="' . $id . '"]' . "\n"
						. '[webinarignition_ty_ticket_host id="' . $id . '"]' . "\n"
						. '[webinarignition_ty_countdown id="' . $id . '"]' . "\n"
						. '[webinarignition_ty_webinar_url id="' . $id . '"]',
				),
				array(
					'id'         => 'ty_right',
					'label'      => __( 'Right column', 'webinar-ignition' ),
					'hint'       => __( 'Message area and calendar reminders', 'webinar-ignition' ),
					'shortcodes' => '[webinarignition_ty_message_area id="' . $id . '"]' . "\n"
						. '[webinarignition_ty_reminders id="' . $id . '"]',
				),
				array(
					'id'         => 'ty_global_lead',
					'label'      => __( 'Global & lead', 'webinar-ignition' ),
					'hint'       => __( 'After registration: lead placeholders and footer on thank-you only', 'webinar-ignition' ),
					'shortcodes' => '[wi_webinar_block id="' . $id . '" block="global_webinar_title"]' . "\n"
						. '[wi_webinar_block id="' . $id . '" block="global_host_name"]' . "\n"
						. '[wi_webinar_block id="' . $id . '" block="global_lead_name"]' . "\n"
						. '[wi_webinar_block id="' . $id . '" block="global_lead_email"]' . "\n"
						. '[webinarignition_footer]',
				),
			);
		}

		return array(
			array(
				'id'         => 'reg_video',
				'label'      => __( 'Video', 'webinar-ignition' ),
				'hint'       => __( 'Registration page video block', 'webinar-ignition' ),
				'shortcodes' => '[wi_webinar_block id="' . $id . '" block="reg_video_area" custom_video_url="" border="false"]',
			),
			array(
				'id'         => 'reg_form',
				'label'      => __( 'Registration', 'webinar-ignition' ),
				'hint'       => __( 'Full opt-in section (form + dates). Styled with the built-in wording', 'webinar-ignition' ),
				'shortcodes' => '[wi_webinar_block id="' . $id . '" block="reg_optin_section" background_color="transparent" contrast_color="inherit" readonly="false"]',
			),
			array(
				'id'         => 'reg_host_minimal',
				'label'      => __( 'Host intro (minimal)', 'webinar-ignition' ),
				'hint'       => __( 'Host name only, no styling. Add your own photo and bio text directly on the page', 'webinar-ignition' ),
				'shortcodes' => '[wi_webinar_block id="' . $id . '" block="global_host_name"]',
			),
			array(
				'id'         => 'reg_grid',
				'label'      => __( 'Webinar grid', 'webinar-ignition' ),
				'hint'       => __( 'Shows a picker card for each webinar ID you list. Replace the example IDs (this webinar plus a couple more) with your own campaign IDs', 'webinar-ignition' ),
				'shortcodes' => '[wi_grid ids="' . ( $id ? $id . ',' : '' ) . '12,34"]',
			),
			array(
				'id'         => 'reg_footer',
				'label'      => __( 'Footer', 'webinar-ignition' ),
				'hint'       => __( 'WebinarIgnition footer shortcode', 'webinar-ignition' ),
				'shortcodes' => '[webinarignition_footer]',
			),
		);
	}
}

if ( ! function_exists( 'wi_builder_panel_resolve_campaign_title' ) ) {
	/**
	 * @param object|false $data Campaign data.
	 * @param string       $appname DB appname fallback.
	 * @return string
	 */
	function wi_builder_panel_resolve_campaign_title( $data, $appname = '' ) {
		if ( is_object( $data ) ) {
			foreach ( array( 'webinarURLName2', 'webinar_title', 'name' ) as $key ) {
				if ( ! empty( $data->$key ) ) {
					return trim( wp_strip_all_tags( (string) $data->$key ) );
				}
			}
		}
		$appname = trim( wp_strip_all_tags( (string) $appname ) );
		return $appname;
	}
}

if ( ! function_exists( 'wi_builder_panel_format_campaign_label' ) ) {
	/**
	 * @param int    $campaign_id Campaign ID.
	 * @param string $title       Webinar title.
	 * @param int    $max_len     Max label length.
	 * @return string
	 */
	function wi_builder_panel_format_campaign_label( $campaign_id, $title, $max_len = 46 ) {
		$campaign_id = absint( $campaign_id );
		$title       = trim( wp_strip_all_tags( (string) $title ) );
		if ( '' === $title ) {
			return sprintf( /* translators: %d: campaign ID */ __( 'Webinar #%d', 'webinar-ignition' ), $campaign_id );
		}
		$prefix    = '#' . $campaign_id . ' · ';
		$max_len   = max( 12, (int) $max_len );
		$room      = $max_len - strlen( $prefix );
		if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
			if ( mb_strlen( $title ) > $room ) {
				$title = mb_substr( $title, 0, max( 1, $room - 1 ) ) . '…';
			}
		} elseif ( strlen( $title ) > $room ) {
			// AR class, remaining occurrence: this no-mbstring fallback cut BYTES, so a cut landing
			// inside a multibyte character left invalid UTF-8 in a label that goes straight into
			// wp_send_json_success() (wi_ajax_panel_campaign_choices). Measured on staging against
			// all 195 real titles: 1 of them is destroyed at this cut position, and the host then
			// sees a replacement character where a letter belongs. Same BYTE budget as before.
			$title = ( function_exists( 'wi_agent_safe_cut' ) ? wi_agent_safe_cut( $title, max( 1, $room - 1 ) ) : substr( $title, 0, max( 1, $room - 1 ) ) ) . '…';
		}
		return $prefix . $title;
	}
}

if ( ! function_exists( 'wi_builder_panel_get_campaign_choices' ) ) {
	/**
	 * @param int $limit Max rows.
	 * @return array<int,array<string,mixed>>
	 */
	function wi_builder_panel_get_campaign_choices( $limit = 50 ) {
		global $wpdb;
		$limit = max( 1, min( 100, (int) $limit ) );
		$table = $wpdb->prefix . 'webinarignition';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, appname FROM {$table} ORDER BY ID DESC LIMIT %d", $limit ), OBJECT );
		$out = array();
		if ( empty( $rows ) || ! class_exists( 'WebinarignitionManager' ) ) {
			return $out;
		}
		foreach ( $rows as $row ) {
			$cid = isset( $row->ID ) ? absint( $row->ID ) : 0;
			if ( $cid < 1 ) {
				continue;
			}
			$data       = WebinarignitionManager::webinarignition_get_webinar_data( $cid );
			$appname    = isset( $row->appname ) ? (string) $row->appname : '';
			$title_full = wi_builder_panel_resolve_campaign_title( $data, $appname );
			$out[]      = array(
				'id'         => $cid,
				'label'      => wi_builder_panel_format_campaign_label( $cid, $title_full ),
				'title_full' => $title_full,
			);
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_builder_panel_get_single_campaign_choice' ) ) {
	/**
	 * One campaign choice in the exact format of wi_builder_panel_get_campaign_choices().
	 *
	 * The shortcodes picker keeps its full list lazy (#A1094), so at editor boot the visible
	 * search input had nothing to render the already-bound campaign from and stayed empty even
	 * though the hidden field and the shortcode carried the right ID. This lets the panel seed
	 * just that one bound campaign for display, without pretending the lazy list is loaded.
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return array<string,mixed>|null id/label/title_full or null when the campaign does not exist.
	 */
	function wi_builder_panel_get_single_campaign_choice( $campaign_id ) {
		global $wpdb;
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return null;
		}
		$table = $wpdb->prefix . 'webinarignition';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT ID, appname FROM {$table} WHERE ID = %d", $campaign_id ), OBJECT );
		if ( empty( $row ) || ! isset( $row->ID ) ) {
			return null;
		}
		$data       = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		$appname    = isset( $row->appname ) ? (string) $row->appname : '';
		$title_full = wi_builder_panel_resolve_campaign_title( $data, $appname );
		return array(
			'id'         => $campaign_id,
			'label'      => wi_builder_panel_format_campaign_label( $campaign_id, $title_full ),
			'title_full' => $title_full,
		);
	}
}

if ( ! function_exists( 'wi_builder_panel_guess_campaign_from_post' ) ) {
	/**
	 * @param int $post_id Page ID.
	 * @return int
	 */
	function wi_builder_panel_guess_campaign_from_post( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return 0;
		}
		if ( function_exists( 'wi_scan_page_for_wi_sc_ids' ) ) {
			$from_sc = wi_scan_page_for_wi_sc_ids( $post_id );
			if ( ! empty( $from_sc ) ) {
				return (int) $from_sc[0];
			}
		}
		$cid = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
		if ( $cid < 1 ) {
			$cid = (int) get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true );
		}
		if ( $cid < 1 && function_exists( 'wi_sc_resolve_campaign_id_from_page' ) ) {
			$cid = (int) wi_sc_resolve_campaign_id_from_page( $post_id );
		}
		return max( 0, $cid );
	}
}

if ( ! function_exists( 'wi_builder_panel_collect_post_campaign_ids' ) ) {
	/**
	 * @param int $post_id Page ID.
	 * @return int[]
	 */
	function wi_builder_panel_collect_post_campaign_ids( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return array();
		}
		if ( function_exists( 'wi_scan_page_for_wi_sc_ids' ) ) {
			return wi_scan_page_for_wi_sc_ids( $post_id );
		}
		$single = wi_builder_panel_guess_campaign_from_post( $post_id );
		return $single > 0 ? array( $single ) : array();
	}
}

if ( ! function_exists( 'wi_builder_panel_resolve_effective_setup_campaign_id' ) ) {
	/**
	 * Prefer campaign IDs embedded in page shortcodes over stale wizard picks.
	 *
	 * @param int $campaign_id Fallback campaign id.
	 * @param int $post_id     Editor page id.
	 * @return int
	 */
	function wi_builder_panel_resolve_effective_setup_campaign_id( $campaign_id, $post_id = 0 ) {
		$campaign_id = absint( $campaign_id );
		$post_id     = absint( $post_id );
		if ( $post_id > 0 ) {
			$pending = (int) get_post_meta( $post_id, '_wi_pending_page_builder_campaign', true );
			if ( $pending > 0 ) {
				if ( wi_builder_panel_is_fresh_registration_page_wizard( $pending, $post_id )
					|| wi_builder_panel_is_standalone_registration_wizard_request( $post_id ) ) {
					return $pending;
				}
			}
			if ( $campaign_id > 0 && wi_builder_panel_is_fresh_registration_page_wizard( $campaign_id, $post_id ) ) {
				return $campaign_id;
			}
		}
		$sc_ids      = wi_builder_panel_collect_post_campaign_ids( $post_id );
		if ( 1 === count( $sc_ids ) ) {
			return (int) $sc_ids[0];
		}
		if ( $campaign_id > 0 && in_array( $campaign_id, $sc_ids, true ) ) {
			return $campaign_id;
		}
		if ( ! empty( $sc_ids ) ) {
			return (int) $sc_ids[0];
		}
		return $campaign_id;
	}
}

if ( ! function_exists( 'wi_builder_panel_resolve_wizard_surface' ) ) {
	/**
	 * reg|ty for wizard copy and attach checks on the editor page.
	 *
	 * @param int $post_id     Editor page id.
	 * @param int $campaign_id Campaign id.
	 * @return string reg|ty
	 */
	function wi_builder_panel_resolve_wizard_surface( $post_id = 0, $campaign_id = 0 ) {
		$post_id = absint( $post_id );
		if ( isset( $_GET['wi_surface'] ) ) {
			$from_q = sanitize_key( wp_unslash( $_GET['wi_surface'] ) );
			if ( in_array( $from_q, array( 'reg', 'ty', 'registration', 'thankyou' ), true ) ) {
				if ( 'registration' === $from_q ) {
					$from_q = 'reg';
				}
				if ( 'thankyou' === $from_q ) {
					$from_q = 'ty';
				}
				return $from_q;
			}
		}
		$locked = wi_builder_panel_resolve_locked_context( $post_id, absint( $campaign_id ) );
		if ( ! empty( $locked['locked'] ) && in_array( $locked['surface'], array( 'reg', 'ty' ), true ) ) {
			return $locked['surface'];
		}
		$primary = $post_id > 0 ? wi_builder_panel_sync_primary_surface_lock( $post_id ) : '';
		if ( 'ty' === $primary || 'reg' === $primary ) {
			return $primary;
		}
		if ( $post_id > 0 ) {
			if ( wi_builder_panel_content_has_surface_shortcodes( $post_id, 'ty' ) ) {
				return 'ty';
			}
			if ( wi_builder_panel_content_has_surface_shortcodes( $post_id, 'reg' ) ) {
				return 'reg';
			}
			if ( function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( $post_id ) ) {
				return 'ty';
			}
			if ( '1' === (string) get_post_meta( $post_id, 'webinarignition_thank_you_page', true ) ) {
				return 'ty';
			}
			$title = strtolower( (string) get_post_field( 'post_title', $post_id ) );
			$slug  = strtolower( (string) get_post_field( 'post_name', $post_id ) );
			if ( preg_match( '/\bty\b|thank[\s-]?you/', $title . ' ' . $slug ) ) {
				return 'ty';
			}
		}
		return 'reg';
	}
}

if ( ! function_exists( 'wi_builder_panel_resolve_locked_context' ) ) {
	/**
	 * Authoritative surface + campaign lock for bound Reg/TY editor pages.
	 *
	 * @param int $post_id     Editor page ID.
	 * @param int $campaign_id Resolved campaign hint (may be 0).
	 * @return array{locked:bool,surface:string,campaign_id:int,mixed:bool}
	 */
	function wi_builder_panel_resolve_locked_context( $post_id = 0, $campaign_id = 0 ) {
		$post_id     = absint( $post_id );
		$campaign_id = absint( $campaign_id );
		$out         = array(
			'locked'      => false,
			'surface'     => '',
			'campaign_id' => 0,
			'mixed'       => false,
		);
		if ( $post_id < 1 ) {
			return $out;
		}
		if ( function_exists( 'wi_builder_panel_is_standalone_registration_wizard_request' )
			&& wi_builder_panel_is_standalone_registration_wizard_request( $post_id )
			&& ! ( isset( $_GET['wi_campaign_id'] ) && absint( wp_unslash( $_GET['wi_campaign_id'] ) ) > 0 ) ) {
			return $out;
		}
		$has_reg = wi_builder_panel_content_has_surface_shortcodes( $post_id, 'reg' );
		$has_ty  = wi_builder_panel_content_has_surface_shortcodes( $post_id, 'ty' );
		if ( $has_reg && $has_ty ) {
			$out['mixed'] = true;
			return $out;
		}

		$ty_cid = 0;
		if ( function_exists( 'wi_lookup_campaign_id_for_custom_thankyou_page' ) ) {
			$ty_cid = (int) wi_lookup_campaign_id_for_custom_thankyou_page( $post_id );
		}
		$is_dedicated_ty = ( function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( $post_id ) )
			|| '1' === (string) get_post_meta( $post_id, 'webinarignition_thank_you_page', true )
			|| 'yes' === (string) get_post_meta( $post_id, 'webinarignition_thank_you_page', true );

		if ( $ty_cid > 0 || ( $is_dedicated_ty && ! $has_reg ) ) {
			$cid = $ty_cid > 0 ? $ty_cid : $campaign_id;
			if ( $cid < 1 ) {
				$cid = (int) wi_builder_panel_guess_campaign_from_post( $post_id );
			}
			if ( $cid > 0 || $has_ty || $is_dedicated_ty ) {
				$out['locked']      = true;
				$out['surface']     = 'ty';
				$out['campaign_id'] = $cid > 0 ? $cid : $campaign_id;
				return $out;
			}
		}

		$reg_cid = 0;
		if ( function_exists( 'wi_lookup_campaign_id_for_registration_page' ) ) {
			$reg_cid = (int) wi_lookup_campaign_id_for_registration_page( $post_id );
		}
		if ( $reg_cid < 1 && function_exists( 'wi_sc_page_linked_registration_campaign_ids' ) ) {
			$all = wi_sc_page_linked_registration_campaign_ids( $post_id );
			if ( 1 === count( $all ) ) {
				$reg_cid = (int) $all[0];
			} elseif ( count( $all ) > 1 && $campaign_id > 0 && in_array( $campaign_id, $all, true ) ) {
				$reg_cid = $campaign_id;
			} elseif ( count( $all ) > 1 ) {
				$reg_cid = (int) $all[0];
			}
		}
		if ( $reg_cid > 0 && ! $has_ty ) {
			$out['locked']      = true;
			$out['surface']     = 'reg';
			$out['campaign_id'] = $reg_cid;
			return $out;
		}

		$sc_ids = wi_builder_panel_collect_post_campaign_ids( $post_id );
		if ( 1 === count( $sc_ids ) && ( $has_reg || $has_ty ) && ! ( $has_reg && $has_ty ) ) {
			$out['locked']      = true;
			$out['surface']     = $has_ty ? 'ty' : 'reg';
			$out['campaign_id'] = (int) $sc_ids[0];
			return $out;
		}

		return $out;
	}
}

if ( ! function_exists( 'wi_builder_panel_page_attached_for_setup' ) ) {
	/**
	 * @param int $campaign_id Campaign id.
	 * @param int $post_id     Editor page id.
	 * @return bool
	 */
	function wi_builder_panel_page_attached_for_setup( $campaign_id, $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return false;
		}
		$effective = wi_builder_panel_resolve_effective_setup_campaign_id( $campaign_id, $post_id );
		if ( $effective < 1 ) {
			return false;
		}
		if ( 'ty' === wi_builder_panel_resolve_wizard_surface( $post_id, $effective ) ) {
			if ( ! class_exists( 'WebinarignitionManager' ) ) {
				return false;
			}
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $effective );
			return is_object( $webinar_data )
				&& function_exists( 'wi_post_is_linked_thankyou_for_campaign' )
				&& wi_post_is_linked_thankyou_for_campaign( $post_id, $webinar_data );
		}
		return wi_builder_panel_page_attached_to_campaign( $effective, $post_id );
	}
}

if ( ! function_exists( 'wi_builder_panel_is_allowed_shortcode_line' ) ) {
	/**
	 * @param string $line One shortcode line.
	 * @return bool
	 */
	function wi_builder_panel_is_allowed_shortcode_line( $line ) {
		$line = trim( (string) $line );
		if ( '' === $line || strlen( $line ) > 500 ) {
			return false;
		}
		if ( preg_match( '/^\[wi_webinar_block\s+/i', $line ) ) {
			return true;
		}
		if ( preg_match( '/^\[wi_grid\b/i', $line ) ) {
			return true;
		}
		if ( preg_match( '/^\[webinarignition_ty_[a-z0-9_]+\b/i', $line ) ) {
			return true;
		}
		if ( preg_match( '/^\[webinarignition_footer\]\s*$/i', $line ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_builder_panel_collect_content_chunks' ) ) {
	/**
	 * @param int $post_id Post ID.
	 * @return string[]
	 */
	function wi_builder_panel_collect_content_chunks( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return array();
		}
		$chunks = array( (string) get_post_field( 'post_content', $post_id ) );
		if ( class_exists( 'WebinarIgnition_Theme_Manager' ) && is_callable( array( 'WebinarIgnition_Theme_Manager', 'collect_markup_source_strings' ) ) ) {
			$extra = WebinarIgnition_Theme_Manager::collect_markup_source_strings( $post_id );
			if ( is_array( $extra ) && ! empty( $extra ) ) {
				$chunks = array_merge( $chunks, $extra );
			}
		}
		return $chunks;
	}
}

if ( ! function_exists( 'wi_builder_panel_normalize_shortcode_quotes' ) ) {
	/**
	 * Normalize the quote escaping a page builder stores around a WI shortcode.
	 *
	 * Thin, name-preserving wrapper around the ONE shared source
	 * {@see wi_normalize_shortcode_quotes()} (inc/wi-builder-context.php, loaded on every
	 * request before this file). Kept so the existing caller keeps working unchanged; the
	 * escape knowledge lives in exactly one place.
	 *
	 * @param string $content Raw post_content, block markup or builder meta.
	 * @return string
	 */
	function wi_builder_panel_normalize_shortcode_quotes( $content ) {
		if ( function_exists( 'wi_normalize_shortcode_quotes' ) ) {
			return wi_normalize_shortcode_quotes( $content );
		}
		return is_string( $content ) ? $content : '';
	}
}

if ( ! function_exists( 'wi_builder_panel_content_has_surface_shortcodes' ) ) {
	/**
	 * Whether post content still contains shortcodes that justify a surface lock.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $surface reg|ty.
	 * @return bool
	 */
	function wi_builder_panel_content_has_surface_shortcodes( $post_id, $surface ) {
		$surface = wi_builder_panel_normalize_surface( $surface );
		if ( ! in_array( $surface, array( 'reg', 'ty' ), true ) ) {
			return false;
		}
		foreach ( wi_builder_panel_collect_content_chunks( $post_id ) as $blob ) {
			$blob = wi_builder_panel_normalize_shortcode_quotes( (string) $blob );
			if ( '' === $blob ) {
				continue;
			}
			if ( 'ty' === $surface ) {
				if ( preg_match( '/\[\s*webinarignition_ty_[a-z0-9_]+\b/i', $blob )
					|| preg_match( '/\[\s*wi_webinar_block\b[^\]]*\bblock=["\']ty_/is', $blob ) ) {
					return true;
				}
			} elseif ( preg_match( '/\[\s*wi_webinar_block\b[^\]]*\bblock=["\']reg_/is', $blob ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_builder_panel_sync_primary_surface_lock' ) ) {
	/**
	 * Clear surface lock when the locked shortcodes were removed from the page.
	 *
	 * @param int $post_id Post ID.
	 * @return string reg|ty|''.
	 */
	function wi_builder_panel_sync_primary_surface_lock( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return '';
		}
		$locked = wi_builder_panel_resolve_locked_context( $post_id, 0 );
		if ( ! empty( $locked['locked'] ) && in_array( $locked['surface'], array( 'reg', 'ty' ), true ) ) {
			update_post_meta( $post_id, '_wi_primary_surface', $locked['surface'] );
			return $locked['surface'];
		}
		$primary = sanitize_key( (string) get_post_meta( $post_id, '_wi_primary_surface', true ) );
		if ( ! in_array( $primary, array( 'reg', 'ty' ), true ) ) {
			return '';
		}
		if ( wi_builder_panel_content_has_surface_shortcodes( $post_id, $primary ) ) {
			return $primary;
		}
		delete_post_meta( $post_id, '_wi_primary_surface' );
		return '';
	}
}

if ( ! function_exists( 'wi_builder_panel_bootstrap_preview_shortcodes' ) ) {
	/**
	 * Admin AJAX skips frontend_includes(); register participant shortcodes for preview.
	 *
	 * @param string $surface reg|ty.
	 */
	function wi_builder_panel_bootstrap_preview_shortcodes( $surface ) {
		// Admin AJAX skips frontend_includes(), but the participant shortcodes and the
		// partials they render call frontend helpers (wi_fa3_icon, wi_fa3_context_is_legacy_hc,
		// …). Load the frontend functions so the preview renders like the live page instead
		// of fataling with an undefined function.
		if ( ! function_exists( 'wi_fa3_context_is_legacy_hc' ) || ! function_exists( 'wi_fa3_icon' ) ) {
			$wi_frontend_functions = function_exists( 'wi_premium_path' )
				? wi_premium_path( 'inc/wi-frontend-functions.php' )
				: WEBINARIGNITION_PATH . 'inc/wi-frontend-functions.php';
			if ( function_exists( 'wi_safe_require_once' ) ) {
				wi_safe_require_once( $wi_frontend_functions );
			} elseif ( is_readable( $wi_frontend_functions ) ) {
				require_once $wi_frontend_functions;
			}
		}
		if ( 'ty' === $surface && ! shortcode_exists( 'webinarignition_ty_headline' ) ) {
			if ( file_exists( WEBINARIGNITION_PATH . 'inc/wi-thankyou-native.php' ) ) {
				require_once WEBINARIGNITION_PATH . 'inc/wi-thankyou-native.php';
			}
			if ( function_exists( 'wi_ty_native_register_shortcodes' ) ) {
				wi_ty_native_register_shortcodes();
			}
		}
	}
}

if ( ! function_exists( 'wi_builder_panel_begin_preview_context' ) ) {
	/**
	 * @param int $post_id Editor page ID.
	 */
	function wi_builder_panel_begin_preview_context( $post_id ) {
		$post_id = absint( $post_id );
		add_filter(
			'wi_builder_panel_preview_context_post_id',
			static function () use ( $post_id ) {
				return $post_id;
			}
		);
		if ( $post_id > 0 ) {
			global $post;
			$preview_post = get_post( $post_id );
			if ( $preview_post instanceof WP_Post ) {
				$post = $preview_post;
			}
		}
	}
}

if ( ! function_exists( 'wi_builder_panel_end_preview_context' ) ) {
	function wi_builder_panel_end_preview_context() {
		remove_all_filters( 'wi_builder_panel_preview_context_post_id' );
	}
}

if ( ! function_exists( 'wi_builder_panel_preview_uses_reg_rail' ) ) {
	/**
	 * @param string $multiline Shortcode lines.
	 * @return bool
	 */
	function wi_builder_panel_preview_uses_reg_rail( $multiline ) {
		$multiline = (string) $multiline;
		if ( '' === $multiline ) {
			return false;
		}
		return (bool) preg_match( '/reg_optin|block="reg_optin|wi-sc-form-wrap|optinFormArea/i', $multiline );
	}
}

if ( ! function_exists( 'wi_builder_panel_prepare_preview_context' ) ) {
	/**
	 * @param int    $campaign_id Campaign ID.
	 * @param int    $post_id   Editor page ID.
	 * @param string $surface   reg|ty.
	 * @param string $multiline Shortcode lines for layout hints.
	 */
	function wi_builder_panel_prepare_preview_context( $campaign_id, $post_id, $surface, $multiline = '' ) {
		if ( class_exists( 'Webinar_Ignition_Frontend_Scripts' )
			&& is_callable( array( 'Webinar_Ignition_Frontend_Scripts', 'init' ) ) ) {
			$frontend_scripts = Webinar_Ignition_Frontend_Scripts::init();
			if ( is_object( $frontend_scripts ) && is_callable( array( $frontend_scripts, 'webinarignition_register_frontend_scripts' ) ) ) {
				$frontend_scripts->webinarignition_register_frontend_scripts();
			}
		}
		if ( ! class_exists( 'WebinarignitionManager' ) || ! class_exists( 'WebinarignitionPowerupsShortcodes' ) ) {
			return;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! is_object( $webinar_data ) ) {
			return;
		}
		if ( 'ty' === $surface ) {
			if ( method_exists( 'WebinarignitionPowerupsShortcodes', 'webinarignition_enqueue_thankyou_page_script' ) ) {
				WebinarignitionPowerupsShortcodes::webinarignition_enqueue_thankyou_page_script( $webinar_data );
			}
		} else {
			WebinarignitionPowerupsShortcodes::webinarignition_enqueue_registration_page_script( $webinar_data );
		}
		if ( $post_id > 0 && class_exists( 'WebinarIgnition_Theme_Manager' )
			&& is_callable( array( 'WebinarIgnition_Theme_Manager', 'mark_gb_sc_custom_needs_footer_compact' ) ) ) {
			WebinarIgnition_Theme_Manager::mark_gb_sc_custom_needs_footer_compact();
		}
		if ( function_exists( 'webinarignition_register_minimal_sc_form_style' ) ) {
			webinarignition_register_minimal_sc_form_style();
		}
		if ( wp_style_is( 'wi_sc_form', 'registered' ) && ! wp_style_is( 'wi_sc_form', 'enqueued' ) ) {
			wp_enqueue_style( 'wi_sc_form' );
		}
		if ( 'reg' === $surface ) {
			if ( ! wp_style_is( 'webinarignition_webinar_modern', 'registered' ) ) {
				wp_register_style(
					'webinarignition_webinar_modern',
					WEBINARIGNITION_URL . 'inc/lp/css/webinar-modern.css',
					array(),
					defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1'
				);
			}
			wp_enqueue_style( 'webinarignition_webinar_modern' );
		}
		if ( function_exists( 'wp_enqueue_style' ) ) {
			wp_enqueue_style( 'wp-block-library' );
			wp_enqueue_style( 'global-styles' );
			if ( function_exists( 'wp_enqueue_global_styles' ) ) {
				wp_enqueue_global_styles();
			}
		}
		if ( class_exists( 'WebinarIgnition_Theme_Manager' )
			&& is_callable( array( 'WebinarIgnition_Theme_Manager', 'get_compact_color_vars_css' ) ) ) {
			$compact = WebinarIgnition_Theme_Manager::get_compact_color_vars_css( '.wi-sc-form-wrap,.wi_grid_container,.wi-ty-countdown-host,.wi-ty-gb__shell' );
			if ( '' !== $compact ) {
				wp_register_style( 'wi-builder-panel-preview-vars', false, array(), defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1.0' );
				wp_enqueue_style( 'wi-builder-panel-preview-vars' );
				wp_add_inline_style( 'wi-builder-panel-preview-vars', $compact );
			}
		}
		wp_register_style( 'wi-builder-panel-preview-base', false, array(), defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1.0' );
		wp_enqueue_style( 'wi-builder-panel-preview-base' );
		$preview_css = 'html{font-size:16px;} html,body{margin:0;padding:0;background:#f6f7f7;box-sizing:border-box;} .wi-builder-panel-preview-canvas{box-sizing:border-box;padding:16px;margin:0 auto;}';
		// #A1136: fixed embed width (not min(100%)) — parent max-content otherwise collapses to 0 with absolute iframe.
		$preview_css .= ' #wi_ctaVideo.wi-cta-video-embed{width:560px;max-width:560px;box-sizing:border-box;} .wi-builder-panel-preview-canvas:has(#wi_ctaVideo.wi-cta-video-embed){min-width:592px;}';
		if ( 'ty' === $surface ) {
			$preview_css .= ' body.wi-builder-panel-preview--ty .wi-builder-panel-preview-canvas{max-width:min(100%,920px);width:max-content;} body.wi-builder-panel-preview--ty .wi-builder-panel-preview-canvas .wi-ty-gb__shell{margin-left:auto;margin-right:auto;}';
		} elseif ( wi_builder_panel_preview_uses_reg_rail( $multiline ) ) {
			$preview_css .= ' body.wi-builder-panel-preview--reg-rail .wi-builder-panel-preview-canvas{max-width:calc(26rem + 32px);width:calc(26rem + 32px);} body.wi-builder-panel-preview--reg-rail .wi-builder-panel-preview-canvas .wi-sc-form-wrap,body.wi-builder-panel-preview--reg-rail .wi-builder-panel-preview-canvas .wi-sc-hosted--wi-stack-registration{margin-left:auto;margin-right:auto;}';
		} else {
			$preview_css .= ' body.wi-builder-panel-preview--reg-wide .wi-builder-panel-preview-canvas{max-width:min(100%,920px);width:max-content;}';
		}
		wp_add_inline_style( 'wi-builder-panel-preview-base', $preview_css );
	}
}

if ( ! function_exists( 'wi_builder_panel_collect_preview_styles_html' ) ) {
	/**
	 * @return string
	 */
	function wi_builder_panel_collect_preview_styles_html() {
		global $wp_styles;
		if ( ! ( $wp_styles instanceof WP_Styles ) || empty( $wp_styles->queue ) ) {
			return '';
		}
		ob_start();
		foreach ( $wp_styles->queue as $handle ) {
			if ( ! wp_style_is( $handle, 'enqueued' ) || empty( $wp_styles->registered[ $handle ] ) ) {
				continue;
			}
			wp_styles()->do_item( $handle );
		}
		$styles = (string) ob_get_clean();
		if ( preg_match_all( '/<(link|style)\b[^>]*>.*?<\/style>|<link\b[^>]*>/is', $styles, $matches ) ) {
			return implode( "\n", $matches[0] );
		}
		return $styles;
	}
}

if ( ! function_exists( 'wi_builder_panel_build_preview_document' ) ) {
	/**
	 * @param string $content     Shortcode HTML.
	 * @param string $surface     reg|ty.
	 * @param string $styles_html Linked + inline styles.
	 * @return string
	 */
	function wi_builder_panel_build_preview_document( $content, $surface, $styles_html, $multiline = '' ) {
		$body_class = array(
			'wi-builder-panel-preview-body',
			'wi-wb-registration-landing',
		);
		if ( 'ty' === $surface ) {
			$body_class[] = 'wi-builder-panel-preview--ty';
			$body_class[] = 'wi-ty-gb-page';
		} elseif ( wi_builder_panel_preview_uses_reg_rail( $multiline ) ) {
			$body_class[] = 'wi-builder-panel-preview--reg-rail';
		} else {
			$body_class[] = 'wi-builder-panel-preview--reg-wide';
		}
		return '<!DOCTYPE html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
			. $styles_html
			. '</head><body class="' . esc_attr( implode( ' ', $body_class ) ) . '"><div class="wi-builder-panel-preview-canvas">'
			. $content
			. '</div></body></html>';
	}
}

if ( ! function_exists( 'wi_builder_panel_render_preview_payload' ) ) {
	/**
	 * @param string $multiline   Shortcode lines.
	 * @param int    $campaign_id Campaign ID.
	 * @param int    $post_id     Page ID.
	 * @param string $surface     reg|ty.
	 * @return array<string,string>
	 */
	function wi_builder_panel_render_preview_payload( $multiline, $campaign_id, $post_id, $surface ) {
		$campaign_id = absint( $campaign_id );
		$post_id     = absint( $post_id );
		$surface     = wi_builder_panel_normalize_surface( $surface );
		$empty       = array(
			'html'     => '',
			'document' => '',
		);
		if ( $campaign_id < 1 ) {
			$msg = '<p class="wi-builder-panel-preview-empty">' . esc_html__( 'Select a webinar to preview.', 'webinar-ignition' ) . '</p>';
			return array(
				'html'     => $msg,
				'document' => wi_builder_panel_build_preview_document( $msg, $surface, '' ),
			);
		}
		ob_start();
		wi_builder_panel_bootstrap_preview_shortcodes( $surface );
		wi_builder_panel_begin_preview_context( $post_id );
		wi_builder_panel_prepare_preview_context( $campaign_id, $post_id, $surface, $multiline );
		$lines = preg_split( '/\r\n|\r|\n/', (string) $multiline );
		$html  = '';
		foreach ( (array) $lines as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line || ! wi_builder_panel_is_allowed_shortcode_line( $line ) ) {
				continue;
			}
			ob_start();
			$chunk = do_shortcode( $line );
			$echoed = (string) ob_get_clean();
			$html .= '' !== $echoed ? $echoed : (string) $chunk;
		}
		wi_builder_panel_end_preview_context();
		ob_end_clean();
		wi_builder_panel_reset_admin_ui_locale_after_preview();
		if ( '' === $html ) {
			$msg = '<p class="wi-builder-panel-preview-empty">' . esc_html__( 'Nothing to preview yet.', 'webinar-ignition' ) . '</p>';
			return array(
				'html'     => $msg,
				'document' => wi_builder_panel_build_preview_document( $msg, $surface, '' ),
			);
		}
		$styles   = wi_builder_panel_collect_preview_styles_html();
		$document = wi_builder_panel_build_preview_document( $html, $surface, $styles, $multiline );
		return array(
			'html'     => $html,
			'document' => $document,
		);
	}
}

if ( ! function_exists( 'wi_builder_panel_render_preview_html' ) ) {
	/**
	 * @param string $multiline   Shortcode lines.
	 * @param int    $campaign_id Campaign ID.
	 * @param int    $post_id     Page ID.
	 * @param string $surface     reg|ty.
	 * @return string
	 */
	function wi_builder_panel_render_preview_html( $multiline, $campaign_id, $post_id, $surface ) {
		$payload = wi_builder_panel_render_preview_payload( $multiline, $campaign_id, $post_id, $surface );
		return isset( $payload['html'] ) ? (string) $payload['html'] : '';
	}
}

if ( ! function_exists( 'wi_builder_panel_resolve_dashboard_campaign_id' ) ) {
	/**
	 * @return int
	 */
	function wi_builder_panel_resolve_dashboard_campaign_id() {
		if ( ! isset( $_GET['page'] ) || 'webinarignition-dashboard' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return 0;
		}
		if ( ! empty( $_GET['create'] ) ) {
			return 0;
		}
		return isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
	}
}

if ( ! function_exists( 'wi_builder_panel_is_bound_create_flow_request' ) ) {
	/**
	 * Create-new-webinar + custom page passes wi_campaign_id (webinar already chosen).
	 *
	 * @return bool
	 */
	function wi_builder_panel_is_bound_create_flow_request() {
		return isset( $_GET['wi_campaign_id'] ) && absint( wp_unslash( $_GET['wi_campaign_id'] ) ) > 0;
	}
}

if ( ! function_exists( 'wi_builder_panel_remember_wizard_campaign' ) ) {
	/**
	 * Durable campaign binding for the custom-page wizard across new-tab builders (Thrive/Oxygen).
	 *
	 * @param int $post_id     Page id.
	 * @param int $campaign_id Campaign id.
	 * @return void
	 */
	function wi_builder_panel_remember_wizard_campaign( $post_id, $campaign_id, $mark_standalone = false ) {
		$post_id     = absint( $post_id );
		$campaign_id = absint( $campaign_id );
		if ( $post_id < 1 || $campaign_id < 1 ) {
			return;
		}
		update_post_meta( $post_id, '_wi_page_builder_wizard_campaign', $campaign_id );
		update_post_meta( $post_id, '_wi_pending_page_builder_campaign', $campaign_id );
		if ( $mark_standalone ) {
			update_post_meta( $post_id, '_wi_standalone_registration_wizard', '1' );
		}
		delete_post_meta( $post_id, '_wi_page_builder_wizard_skipped' );
	}
}

if ( ! function_exists( 'wi_builder_panel_clear_wizard_campaign' ) ) {
	/**
	 * @param int $post_id Page id.
	 * @return void
	 */
	function wi_builder_panel_clear_wizard_campaign( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return;
		}
		delete_post_meta( $post_id, '_wi_page_builder_wizard_campaign' );
		delete_post_meta( $post_id, '_wi_pending_page_builder_campaign' );
		delete_post_meta( $post_id, '_wi_standalone_registration_wizard' );
	}
}

if ( ! function_exists( 'wi_builder_panel_is_intentional_registration_flow' ) ) {
	/**
	 * Create webinar custom page or + New Webinar Registration (not ambient Add New Page).
	 *
	 * @param int $post_id Current editor page id.
	 * @return bool
	 */
	function wi_builder_panel_is_intentional_registration_flow( $post_id = 0 ) {
		if ( wi_builder_panel_is_bound_create_flow_request() ) {
			return true;
		}
		if ( wi_builder_panel_is_standalone_registration_wizard_request( $post_id ) ) {
			return true;
		}
		$post_id = absint( $post_id );
		if ( $post_id > 0 ) {
			if ( '1' === (string) get_post_meta( $post_id, '_wi_page_builder_wizard_skipped', true ) ) {
				return false;
			}
			if ( (int) get_post_meta( $post_id, '_wi_page_builder_wizard_campaign', true ) > 0 ) {
				return true;
			}
			if ( (int) get_post_meta( $post_id, '_wi_pending_page_builder_campaign', true ) > 0 ) {
				return true;
			}
			if ( '1' === (string) get_post_meta( $post_id, '_wi_standalone_registration_wizard', true ) ) {
				return true;
			}
			// External builder tab (Thrive/Elementor) mid-wizard: editor_choice alone is not enough
			// without a remembered campaign, but keep intentional once campaign meta exists.
		}
		return false;
	}
}

if ( ! function_exists( 'wi_builder_panel_post_is_wi_editor_surface' ) ) {
	/**
	 * Saved page is a WI registration/thank-you surface (not a generic WP page).
	 *
	 * @param int $post_id Current editor page id.
	 * @return bool
	 */
	function wi_builder_panel_post_is_wi_editor_surface( $post_id = 0 ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return false;
		}
		$primary = sanitize_key( (string) get_post_meta( $post_id, '_wi_primary_surface', true ) );
		if ( in_array( $primary, array( 'reg', 'ty' ), true ) ) {
			return true;
		}
		if ( metadata_exists( 'post', $post_id, '_wi_page_mode' ) ) {
			$mode = sanitize_key( (string) get_post_meta( $post_id, '_wi_page_mode', true ) );
			if ( '' !== $mode && 'none' !== $mode ) {
				return true;
			}
		}
		if ( '1' === (string) get_post_meta( $post_id, '_wi_created_by_wi', true ) ) {
			return true;
		}
		if ( '' !== (string) get_post_meta( $post_id, 'webinarignition_registration_page_number', true ) ) {
			return true;
		}
		if ( wi_builder_panel_guess_campaign_from_post( $post_id ) > 0 ) {
			return true;
		}
		if ( function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( $post_id ) ) {
			return true;
		}
		$content = (string) get_post_field( 'post_content', $post_id, 'raw' );
		if ( preg_match( '/\[\s*(?:wi_webinar_block|webinarignition_ty_|webinarignition_footer)\b/i', $content ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_builder_panel_should_start_expanded' ) ) {
	/**
	 * @param int $post_id Current editor page id.
	 * @return bool
	 */
	function wi_builder_panel_should_start_expanded( $post_id = 0 ) {
		if ( wi_builder_panel_is_intentional_registration_flow( $post_id ) ) {
			return true;
		}
		return wi_builder_panel_post_is_wi_editor_surface( $post_id );
	}
}

if ( ! function_exists( 'wi_builder_panel_is_standalone_registration_wizard_request' ) ) {
	/**
	 * + New → Webinar Registration (admin picks webinar in wizard).
	 *
	 * @param int $post_id Current editor page id.
	 * @return bool
	 */
	function wi_builder_panel_is_standalone_registration_wizard_request( $post_id = 0 ) {
		if ( wi_builder_panel_is_bound_create_flow_request() ) {
			return false;
		}
		if ( isset( $_GET['wi_registration_wizard'] ) ) {
			return true;
		}
		$post_id = absint( $post_id );
		if ( $post_id > 0 && '1' === (string) get_post_meta( $post_id, '_wi_standalone_registration_wizard', true ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_builder_panel_get_standalone_wizard_pick' ) ) {
	/**
	 * @return int
	 */
	function wi_builder_panel_get_standalone_wizard_pick() {
		$user_id = get_current_user_id();
		if ( $user_id < 1 ) {
			return 0;
		}
		return (int) get_user_meta( $user_id, '_wi_pb_wizard_pending_campaign', true );
	}
}

if ( ! function_exists( 'wi_builder_panel_store_standalone_wizard_pick' ) ) {
	/**
	 * @param int $campaign_id Campaign id.
	 * @return void
	 */
	function wi_builder_panel_store_standalone_wizard_pick( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		$user_id     = get_current_user_id();
		if ( $user_id < 1 || $campaign_id < 1 ) {
			return;
		}
		update_user_meta( $user_id, '_wi_pb_wizard_pending_campaign', $campaign_id );
	}
}

if ( ! function_exists( 'wi_builder_panel_clear_standalone_wizard_pick' ) ) {
	/**
	 * @return void
	 */
	function wi_builder_panel_clear_standalone_wizard_pick() {
		$user_id = get_current_user_id();
		if ( $user_id < 1 ) {
			return;
		}
		delete_user_meta( $user_id, '_wi_pb_wizard_pending_campaign' );
	}
}

if ( ! function_exists( 'wi_builder_panel_get_page_builder_campaign_choices' ) ) {
	/**
	 * @param int $limit Max rows.
	 * @return array<int,array<string,mixed>>
	 */
	function wi_builder_panel_get_page_builder_campaign_choices( $limit = 100 ) {
		return wi_builder_panel_get_campaign_choices( $limit );
	}
}

if ( ! function_exists( 'wi_builder_panel_needs_webinar_pick' ) ) {
	/**
	 * @param int $campaign_id Campaign id.
	 * @param int $post_id     Editor page id.
	 * @return bool
	 */
	function wi_builder_panel_needs_webinar_pick( $campaign_id, $post_id = 0 ) {
		if ( ! wi_builder_panel_is_standalone_registration_wizard_request( $post_id ) ) {
			return false;
		}
		return absint( $campaign_id ) < 1;
	}
}

if ( ! function_exists( 'wi_builder_panel_is_fresh_registration_page_wizard' ) ) {
	/**
	 * New registration page draft — do not reuse linked campaign wizard flags.
	 *
	 * @param int $campaign_id Campaign id.
	 * @param int $post_id     Editor page id.
	 * @return bool
	 */
	function wi_builder_panel_is_fresh_registration_page_wizard( $campaign_id, $post_id = 0 ) {
		$campaign_id = absint( $campaign_id );
		$post_id     = absint( $post_id );
		if ( $campaign_id < 1 ) {
			return false;
		}
		if ( wi_builder_panel_is_standalone_registration_wizard_request( $post_id ) ) {
			if ( $post_id < 1 ) {
				return true;
			}
			$linked = function_exists( 'wi_campaign_linked_registration_page_id' )
				? wi_campaign_linked_registration_page_id( $campaign_id )
				: 0;
			return $linked !== $post_id;
		}
		if ( $post_id > 0 ) {
			$linked = function_exists( 'wi_campaign_linked_registration_page_id' )
				? wi_campaign_linked_registration_page_id( $campaign_id )
				: 0;
			return $linked < 1 || $linked !== $post_id;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_builder_panel_page_shortcodes_unlocked' ) ) {
	/**
	 * @param int $campaign_id Campaign id.
	 * @param int $post_id     Editor page id.
	 * @return bool
	 */
	function wi_builder_panel_page_shortcodes_unlocked( $campaign_id, $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id > 0 && '1' === (string) get_post_meta( $post_id, '_wi_page_builder_wizard_shortcodes_unlocked', true ) ) {
			return true;
		}
		if ( $post_id > 0 && wi_builder_panel_is_fresh_registration_page_wizard( $campaign_id, $post_id ) ) {
			return '1' === (string) get_post_meta( $post_id, '_wi_page_builder_wizard_shortcodes_unlocked', true );
		}
		return function_exists( 'wi_page_builder_shortcodes_unlocked' )
			&& wi_page_builder_shortcodes_unlocked( $campaign_id );
	}
}

if ( ! function_exists( 'wi_builder_panel_page_build_done' ) ) {
	/**
	 * @param int $campaign_id Campaign id.
	 * @param int $post_id     Editor page id.
	 * @return bool
	 */
	function wi_builder_panel_page_build_done( $campaign_id, $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id > 0 && '1' === (string) get_post_meta( $post_id, '_wi_page_builder_wizard_build_done', true ) ) {
			return true;
		}
		if ( $post_id > 0 && wi_builder_panel_is_fresh_registration_page_wizard( $campaign_id, $post_id ) ) {
			return '1' === (string) get_post_meta( $post_id, '_wi_page_builder_wizard_build_done', true );
		}
		return function_exists( 'wi_page_builder_build_done' )
			&& wi_page_builder_build_done( $campaign_id );
	}
}

if ( ! function_exists( 'wi_builder_panel_mark_page_shortcodes_unlocked' ) ) {
	/**
	 * @param int $post_id Post id.
	 * @return void
	 */
	function wi_builder_panel_mark_page_shortcodes_unlocked( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id > 0 ) {
			update_post_meta( $post_id, '_wi_page_builder_wizard_shortcodes_unlocked', '1' );
		}
	}
}

if ( ! function_exists( 'wi_builder_panel_mark_page_build_done' ) ) {
	/**
	 * @param int $post_id Post id.
	 * @return void
	 */
	function wi_builder_panel_mark_page_build_done( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id > 0 ) {
			update_post_meta( $post_id, '_wi_page_builder_wizard_build_done', '1' );
		}
	}
}

if ( ! function_exists( 'wi_builder_panel_get_editor_choice' ) ) {
	/**
	 * @param int $post_id Editor page id.
	 * @return string block|external|''
	 */
	function wi_builder_panel_get_editor_choice( $post_id = 0 ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return '';
		}
		if ( isset( $_GET['action'] ) && 'elementor' === sanitize_key( wp_unslash( $_GET['action'] ) ) ) {
			return 'external';
		}
		$choice = (string) get_post_meta( $post_id, '_wi_page_builder_editor_choice', true );
		return in_array( $choice, array( 'block', 'external' ), true ) ? $choice : '';
	}
}

if ( ! function_exists( 'wi_builder_panel_set_editor_choice' ) ) {
	/**
	 * @param int    $post_id Editor page id.
	 * @param string $choice  block|external.
	 * @return bool
	 */
	function wi_builder_panel_set_editor_choice( $post_id, $choice ) {
		$post_id = absint( $post_id );
		$choice  = sanitize_key( (string) $choice );
		if ( $post_id < 1 || ! in_array( $choice, array( 'block', 'external' ), true ) ) {
			return false;
		}
		update_post_meta( $post_id, '_wi_page_builder_editor_choice', $choice );
		return true;
	}
}

if ( ! function_exists( 'wi_builder_panel_needs_editor_choice' ) ) {
	/**
	 * @param int $campaign_id Campaign id.
	 * @param int $post_id     Editor page id.
	 * @return bool
	 */
	function wi_builder_panel_needs_editor_choice( $campaign_id, $post_id = 0 ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 || wi_builder_panel_get_editor_choice( $post_id ) ) {
			return false;
		}
		if ( ! wi_builder_panel_is_block_editor_active( $post_id ) ) {
			return false;
		}
		if ( ! function_exists( 'wi_site_has_third_party_page_builder' ) || ! wi_site_has_third_party_page_builder() ) {
			return false;
		}
		if ( wi_builder_panel_page_shortcodes_unlocked( $campaign_id, $post_id ) ) {
			return false;
		}
		return true;
	}
}

if ( ! function_exists( 'wi_builder_panel_uses_gutenberg_build_path' ) ) {
	/**
	 * @param int $campaign_id Campaign id.
	 * @param int $post_id     Editor page id.
	 * @return bool
	 */
	function wi_builder_panel_uses_gutenberg_build_path( $campaign_id, $post_id = 0 ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return false;
		}
		$choice = wi_builder_panel_get_editor_choice( $post_id );
		if ( 'external' === $choice ) {
			return false;
		}
		if ( 'block' === $choice ) {
			return true;
		}
		return wi_builder_panel_is_block_editor_active( $post_id );
	}
}

if ( ! function_exists( 'wi_builder_panel_post_has_wi_landing_template' ) ) {
	/**
	 * @param int $post_id Page post id.
	 * @return bool
	 */
	function wi_builder_panel_post_has_wi_landing_template( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return false;
		}
		$tpl = (string) get_post_meta( $post_id, '_wp_page_template', true );
		return function_exists( 'webinarignition_is_wi_registration_page_template_meta_value' )
			&& webinarignition_is_wi_registration_page_template_meta_value( $tpl );
	}
}

if ( ! function_exists( 'wi_builder_panel_landing_step_done' ) ) {
	/**
	 * @param int $post_id Page post id.
	 * @return bool
	 */
	function wi_builder_panel_landing_step_done( $post_id ) {
		$post_id = absint( $post_id );
		return $post_id > 0 && '1' === (string) get_post_meta( $post_id, '_wi_page_builder_landing_step_done', true );
	}
}

if ( ! function_exists( 'wi_builder_panel_mark_landing_step_done' ) ) {
	/**
	 * @param int $post_id Page post id.
	 * @return void
	 */
	function wi_builder_panel_mark_landing_step_done( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id > 0 ) {
			update_post_meta( $post_id, '_wi_page_builder_landing_step_done', '1' );
		}
	}
}

if ( ! function_exists( 'wi_builder_panel_store_pre_landing_template' ) ) {
	/**
	 * Remember theme template before switching to WI landing template.
	 *
	 * @param int $post_id Page post id.
	 * @return void
	 */
	function wi_builder_panel_store_pre_landing_template( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 || wi_builder_panel_post_has_wi_landing_template( $post_id ) ) {
			return;
		}
		$current = (string) get_post_meta( $post_id, '_wp_page_template', true );
		if ( '' === $current ) {
			$current = 'default';
		}
		update_post_meta( $post_id, '_wi_page_builder_pre_landing_template', $current );
	}
}

if ( ! function_exists( 'wi_builder_panel_restore_pre_landing_template' ) ) {
	/**
	 * @param int $post_id Page post id.
	 * @return string Restored template slug.
	 */
	function wi_builder_panel_restore_pre_landing_template( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return 'default';
		}
		$restore = (string) get_post_meta( $post_id, '_wi_page_builder_pre_landing_template', true );
		if ( '' === $restore ) {
			$restore = 'default';
		}
		update_post_meta( $post_id, '_wp_page_template', $restore );
		delete_post_meta( $post_id, '_wi_page_builder_pre_landing_template' );
		delete_post_meta( $post_id, '_wi_landing_template_applied' );
		clean_post_cache( $post_id );
		return $restore;
	}
}

if ( ! function_exists( 'wi_builder_panel_needs_landing_template_step' ) ) {
	/**
	 * Wizard: offer landing chrome impulse before publish (GB template or PB copy nudge).
	 * Reg and thank-you surfaces. Soft skip always available.
	 *
	 * @param int $campaign_id Campaign id.
	 * @param int $post_id     Editor page id.
	 * @return bool
	 */
	function wi_builder_panel_needs_landing_template_step( $campaign_id, $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return false;
		}
		if ( wi_builder_panel_landing_step_done( $post_id ) ) {
			return false;
		}
		$uses_gb = wi_builder_panel_uses_gutenberg_build_path( $campaign_id, $post_id );
		if ( $uses_gb
			&& function_exists( 'webinarignition_page_template_offer_denied_for_active_theme' )
			&& webinarignition_page_template_offer_denied_for_active_theme() ) {
			return false;
		}
		if ( function_exists( 'wi_campaign_page_builder_wizard_complete' ) ) {
			$webinar_data = null;
			if ( class_exists( 'WebinarignitionManager' ) && absint( $campaign_id ) > 0 ) {
				$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( absint( $campaign_id ) );
			}
			if ( wi_campaign_page_builder_wizard_complete( $campaign_id, $webinar_data ) ) {
				$linked_id = function_exists( 'wi_campaign_linked_registration_page_id' )
					? wi_campaign_linked_registration_page_id( $campaign_id, $webinar_data )
					: 0;
				if ( $linked_id > 0 && $linked_id === $post_id ) {
					return false;
				}
				if ( ! wi_builder_panel_is_fresh_registration_page_wizard( $campaign_id, $post_id ) ) {
					return false;
				}
			}
		}
		return true;
	}
}

if ( ! function_exists( 'wi_builder_panel_webinar_is_published' ) ) {
	/**
	 * @param int $campaign_id Campaign id.
	 * @return bool
	 */
	function wi_builder_panel_webinar_is_published( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return true;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! is_object( $webinar_data ) ) {
			return true;
		}
		$status = isset( $webinar_data->webinar_status ) ? (string) $webinar_data->webinar_status : 'published';
		return 'draft' !== $status;
	}
}

if ( ! function_exists( 'wi_builder_panel_maybe_link_registration_page' ) ) {
	/**
	 * Link editor registration page to page_builder campaign when safe.
	 *
	 * @param int $campaign_id Campaign id.
	 * @param int $post_id     Page post id.
	 * @return bool
	 */
	function wi_builder_panel_maybe_link_registration_page( $campaign_id, $post_id ) {
		$campaign_id = absint( $campaign_id );
		$post_id     = absint( $post_id );
		if ( $campaign_id < 1 || $post_id < 1 || 'page' !== get_post_type( $post_id ) ) {
			return false;
		}
		if ( ! function_exists( 'wi_campaign_uses_page_builder_output_path' )
			|| ! wi_campaign_uses_page_builder_output_path( $campaign_id ) ) {
			return false;
		}
		if ( ! function_exists( 'wi_link_registration_page_to_campaign' ) ) {
			return false;
		}
		if ( 'ty' === wi_builder_panel_resolve_wizard_surface( $post_id, $campaign_id ) ) {
			return false;
		}
		$linked = function_exists( 'wi_campaign_linked_registration_page_id' )
			? wi_campaign_linked_registration_page_id( $campaign_id )
			: 0;
		if ( $linked === $post_id ) {
			return true;
		}
		if ( $linked > 0 && $linked !== $post_id ) {
			return false;
		}
		return wi_link_registration_page_to_campaign( $campaign_id, $post_id );
	}
}

if ( ! function_exists( 'wi_builder_panel_suggested_page_title' ) ) {
	/**
	 * Suggested WP page title from webinar name (Custom Pages wizard).
	 *
	 * @param int         $campaign_id  Campaign id.
	 * @param object|null $webinar_data Optional pre-loaded data.
	 * @return string
	 */
	function wi_builder_panel_suggested_page_title( $campaign_id, $webinar_data = null ) {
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
		$title = '';
		if ( ! empty( $webinar_data->webinarURLName2 ) ) {
			$title = (string) $webinar_data->webinarURLName2;
		} elseif ( ! empty( $webinar_data->webinar_desc ) ) {
			$title = (string) $webinar_data->webinar_desc;
		}
		return sanitize_text_field( wp_strip_all_tags( $title ) );
	}
}

if ( ! function_exists( 'wi_builder_panel_wizard_skipped' ) ) {
	/**
	 * @param int $campaign_id Campaign id.
	 * @param int $post_id     Editor page id.
	 * @return bool
	 */
	function wi_builder_panel_wizard_skipped( $campaign_id, $post_id = 0 ) {
		$post_id = absint( $post_id );
		if ( $post_id > 0 && '1' === (string) get_post_meta( $post_id, '_wi_page_builder_wizard_skipped', true ) ) {
			return true;
		}
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id > 0 && function_exists( 'wi_page_builder_wizard_skipped' )
			&& wi_page_builder_wizard_skipped( $campaign_id ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_builder_panel_mark_wizard_skipped' ) ) {
	/**
	 * @param int $campaign_id Campaign id.
	 * @param int $post_id     Editor page id.
	 * @return void
	 */
	function wi_builder_panel_mark_wizard_skipped( $campaign_id, $post_id = 0 ) {
		$post_id     = absint( $post_id );
		$campaign_id = absint( $campaign_id );
		if ( $post_id > 0 ) {
			update_post_meta( $post_id, '_wi_page_builder_wizard_skipped', '1' );
			// Keep campaign meta so Shortcodes mode still resolves id after reload (Oxygen etc.).
			// Do not call wi_builder_panel_clear_wizard_campaign() here — that caused id="0".
			if ( $campaign_id > 0 ) {
				update_post_meta( $post_id, '_wi_page_builder_wizard_campaign', $campaign_id );
				update_post_meta( $post_id, '_wi_pending_page_builder_campaign', $campaign_id );
			}
			wi_builder_panel_mark_page_shortcodes_unlocked( $post_id );
		}
		if ( $campaign_id > 0 && function_exists( 'wi_mark_page_builder_wizard_skipped' ) ) {
			wi_mark_page_builder_wizard_skipped( $campaign_id );
		}
	}
}

if ( ! function_exists( 'wi_builder_panel_resolve_campaign_id_from_request' ) ) {
	/**
	 * @param int $post_id Current editor page id.
	 * @return int
	 */
	function wi_builder_panel_resolve_campaign_id_from_request( $post_id = 0 ) {
		$post_id = absint( $post_id );
		$dashboard_id = wi_builder_panel_resolve_dashboard_campaign_id();
		if ( $dashboard_id > 0 ) {
			return $dashboard_id;
		}
		if ( isset( $_GET['wi_campaign_id'] ) ) {
			$from_query = absint( wp_unslash( $_GET['wi_campaign_id'] ) );
			if ( $from_query > 0 ) {
				return $from_query;
			}
		}
		if ( $post_id > 0 ) {
			// Seiteninhalt gewinnt gegen eine veraltete, gemerkte Wizard-Kampagne: eine
			// duplizierte Seite traegt in _wi_page_builder_wizard_campaign noch die Kampagne
			// der Quellseite, waehrend ihre Kurzcodes (und webinarignitionx_webinar_id) die
			// echte Kampagne nennen. Ohne das loest Panel/Linker die falsche Webinar-ID auf
			// und verweigert das Verknuepfen ("no registration shortcode for this webinar").
			$sc_ids = wi_builder_panel_collect_post_campaign_ids( $post_id );
			if ( 1 === count( $sc_ids ) ) {
				return (int) $sc_ids[0];
			}
			if ( count( $sc_ids ) > 1 ) {
				$user_pick = wi_builder_panel_is_standalone_registration_wizard_request( $post_id )
					? wi_builder_panel_get_standalone_wizard_pick()
					: 0;
				if ( $user_pick > 0 && in_array( $user_pick, $sc_ids, true ) ) {
					return $user_pick;
				}
				return (int) $sc_ids[0];
			}
			$wizard_cid = (int) get_post_meta( $post_id, '_wi_page_builder_wizard_campaign', true );
			if ( $wizard_cid > 0 ) {
				return $wizard_cid;
			}
			$pending = (int) get_post_meta( $post_id, '_wi_pending_page_builder_campaign', true );
			if ( $pending > 0 ) {
				return $pending;
			}
		}
		if ( wi_builder_panel_is_standalone_registration_wizard_request( $post_id ) ) {
			$user_pick = wi_builder_panel_get_standalone_wizard_pick();
			if ( $user_pick > 0 ) {
				return $user_pick;
			}
			return 0;
		}
		$from_post = wi_builder_panel_guess_campaign_from_post( $post_id );
		if ( $from_post > 0 ) {
			return $from_post;
		}
		return 0;
	}
}

if ( ! function_exists( 'wi_builder_panel_get_page_choices' ) ) {
	/**
	 * @param int $limit Max pages.
	 * @return array<int,array<string,mixed>>
	 */
	function wi_builder_panel_get_page_choices( $limit = 40 ) {
		$limit = max( 1, min( 80, (int) $limit ) );
		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => $limit,
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);
		$out = array();
		foreach ( (array) $pages as $page ) {
			if ( ! ( $page instanceof WP_Post ) ) {
				continue;
			}
			$status = get_post_status( $page );
			$label  = $page->post_title ? $page->post_title : __( '(no title)', 'webinar-ignition' );
			if ( 'publish' !== $status ) {
				$label .= ' (' . $status . ')';
			}
			$out[] = array(
				'id'     => (int) $page->ID,
				'label'  => $label,
				'status' => (string) $status,
				'edit'   => get_edit_post_link( $page->ID, 'raw' ),
			);
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_builder_panel_page_has_wizard_surface_shortcodes' ) ) {
	/**
	 * True when the page content has shortcodes for the wizard surface (reg|ty).
	 *
	 * @param int $post_id     Page id.
	 * @param int $campaign_id Campaign id.
	 * @return bool
	 */
	function wi_builder_panel_page_has_wizard_surface_shortcodes( $post_id, $campaign_id = 0 ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return false;
		}
		$surface = function_exists( 'wi_builder_panel_resolve_wizard_surface' )
			? wi_builder_panel_resolve_wizard_surface( $post_id, absint( $campaign_id ) )
			: 'reg';
		if ( ! in_array( $surface, array( 'reg', 'ty' ), true ) ) {
			$surface = 'reg';
		}
		return wi_builder_panel_content_has_surface_shortcodes( $post_id, $surface );
	}
}

if ( ! function_exists( 'wi_builder_panel_resolve_setup_phase' ) ) {
	/**
	 * @param int $campaign_id Campaign id.
	 * @param int $post_id     Editor page id.
	 * @return string page|builder|build|landing|publish|complete
	 */
	function wi_builder_panel_resolve_setup_phase( $campaign_id, $post_id = 0 ) {
		$post_id = absint( $post_id );
		if ( wi_builder_panel_needs_webinar_pick( $campaign_id, $post_id ) ) {
			return 'webinar';
		}
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return wi_builder_panel_is_standalone_registration_wizard_request( $post_id ) ? 'webinar' : 'page';
		}
		$fresh = wi_builder_panel_is_fresh_registration_page_wizard( $campaign_id, $post_id );
		if ( $fresh ) {
			if ( $post_id < 1 ) {
				return 'page';
			}
			if ( ! wi_builder_panel_page_shortcodes_unlocked( $campaign_id, $post_id ) ) {
				return 'builder';
			}
			if ( ! wi_builder_panel_page_build_done( $campaign_id, $post_id ) ) {
				return 'build';
			}
			// #A1130: stale build_done without shortcodes in content — stay on build.
			if ( ! wi_builder_panel_page_has_wizard_surface_shortcodes( $post_id, $campaign_id ) ) {
				delete_post_meta( $post_id, '_wi_page_builder_wizard_build_done' );
				return 'build';
			}
			if ( wi_builder_panel_needs_landing_template_step( $campaign_id, $post_id ) ) {
				return 'landing';
			}
			if ( 'publish' !== get_post_status( $post_id ) ) {
				return 'publish';
			}
			return 'complete';
		}
		$linked_id = function_exists( 'wi_campaign_linked_registration_page_id' )
			? wi_campaign_linked_registration_page_id( $campaign_id )
			: 0;
		$active_id = $linked_id > 0 ? $linked_id : $post_id;
		if ( $active_id < 1 ) {
			return 'page';
		}
		if ( ! wi_builder_panel_page_shortcodes_unlocked( $campaign_id, $active_id ) ) {
			return 'builder';
		}
		if ( ! wi_builder_panel_page_build_done( $campaign_id, $active_id ) ) {
			return 'build';
		}
		if ( ! wi_builder_panel_page_has_wizard_surface_shortcodes( $active_id, $campaign_id ) ) {
			return 'build';
		}
		if ( wi_builder_panel_needs_landing_template_step( $campaign_id, $active_id ) ) {
			return 'landing';
		}
		if ( 'publish' !== get_post_status( $active_id ) ) {
			return 'publish';
		}
		return 'complete';
	}
}

if ( ! function_exists( 'wi_builder_panel_resolve_panel_mode' ) ) {
	/**
	 * @param int $campaign_id Campaign id.
	 * @param int $post_id     Editor page id.
	 * @return string setup|shortcodes
	 */
	function wi_builder_panel_resolve_panel_mode( $campaign_id, $post_id = 0 ) {
		$campaign_id = absint( $campaign_id );
		$post_id     = absint( $post_id );
		if ( wi_builder_panel_wizard_skipped( $campaign_id, $post_id ) ) {
			return 'shortcodes';
		}
		if ( wi_builder_panel_needs_webinar_pick( $campaign_id, $post_id ) ) {
			return 'setup';
		}
		if ( $campaign_id < 1 ) {
			return wi_builder_panel_is_standalone_registration_wizard_request( $post_id ) ? 'setup' : 'shortcodes';
		}
		if ( ! class_exists( 'WebinarignitionManager' ) ) {
			return 'shortcodes';
		}
		if ( ! function_exists( 'wi_campaign_uses_page_builder_output_path' )
			|| ! wi_campaign_uses_page_builder_output_path( $campaign_id ) ) {
			return 'shortcodes';
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! is_object( $webinar_data ) ) {
			return 'shortcodes';
		}
		if ( wi_builder_panel_is_fresh_registration_page_wizard( $campaign_id, $post_id ) ) {
			return 'setup';
		}
		if ( $post_id > 0 && '1' === (string) get_post_meta( $post_id, '_wi_standalone_registration_wizard', true ) ) {
			return 'setup';
		}
		$linked_id = function_exists( 'wi_campaign_linked_registration_page_id' )
			? wi_campaign_linked_registration_page_id( $campaign_id, $webinar_data )
			: 0;
		if ( $post_id > 0 && $linked_id > 0 && $post_id !== $linked_id ) {
			return 'setup';
		}
		if ( function_exists( 'wi_campaign_page_builder_wizard_complete' )
			&& wi_campaign_page_builder_wizard_complete( $campaign_id, $webinar_data ) ) {
			$phase = wi_builder_panel_resolve_setup_phase( $campaign_id, $post_id );
			if ( 'landing' === $phase ) {
				return 'setup';
			}
			return 'shortcodes';
		}
		$active_id = $post_id > 0 ? $post_id : $linked_id;
		if ( wi_builder_panel_page_shortcodes_unlocked( $campaign_id, $active_id ) ) {
			$phase = wi_builder_panel_resolve_setup_phase( $campaign_id, $post_id );
			if ( in_array( $phase, array( 'build', 'landing', 'publish', 'complete' ), true ) ) {
				return 'setup';
			}
			return 'shortcodes';
		}
		return 'setup';
	}
}

if ( ! function_exists( 'wi_builder_panel_resolve_linked_page_id' ) ) {
	/**
	 * @param int $campaign_id Campaign id.
	 * @param int $post_id     Editor page id.
	 * @return int
	 */
	function wi_builder_panel_resolve_linked_page_id( $campaign_id, $post_id = 0 ) {
		$campaign_id = absint( $campaign_id );
		$post_id     = absint( $post_id );
		$linked_id   = function_exists( 'wi_campaign_linked_registration_page_id' )
			? wi_campaign_linked_registration_page_id( $campaign_id )
			: 0;
		if ( wi_builder_panel_is_fresh_registration_page_wizard( $campaign_id, $post_id ) ) {
			return $post_id > 0 ? $post_id : 0;
		}
		if ( $linked_id < 1 && $post_id > 0 ) {
			return $post_id;
		}
		return $linked_id;
	}
}

if ( ! function_exists( 'wi_builder_panel_page_attached_to_campaign' ) ) {
	/**
	 * True when the page is linked on the campaign shortcode registration list.
	 *
	 * @param int $campaign_id Campaign id.
	 * @param int $post_id     Page post id.
	 * @return bool
	 */
	function wi_builder_panel_page_attached_to_campaign( $campaign_id, $post_id ) {
		$campaign_id = absint( $campaign_id );
		$post_id     = absint( $post_id );
		if ( $campaign_id < 1 || $post_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return false;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! is_object( $webinar_data ) ) {
			return false;
		}
		$linked = isset( $webinar_data->custom_registration_page )
			? array_map( 'intval', (array) $webinar_data->custom_registration_page )
			: array();
		return in_array( $post_id, $linked, true );
	}
}

if ( ! function_exists( 'wi_builder_panel_resolve_wizard_complete_flag' ) ) {
	/**
	 * @param int $campaign_id Campaign id.
	 * @param int $post_id     Editor page id.
	 * @return bool
	 */
	function wi_builder_panel_resolve_wizard_complete_flag( $campaign_id, $post_id = 0 ) {
		$campaign_id = absint( $campaign_id );
		$post_id     = absint( $post_id );
		$campaign_id = wi_builder_panel_resolve_effective_setup_campaign_id( $campaign_id, $post_id );
		$active_id   = $post_id;
		if ( $active_id < 1 && function_exists( 'wi_campaign_linked_registration_page_id' ) ) {
			$active_id = wi_campaign_linked_registration_page_id( $campaign_id );
		}
		if ( $active_id < 1 ) {
			return false;
		}
		if ( ! wi_builder_panel_page_build_done( $campaign_id, $active_id ) ) {
			return false;
		}
		if ( 'publish' !== get_post_status( $active_id ) ) {
			return false;
		}
		return wi_builder_panel_page_attached_for_setup( $campaign_id, $active_id );
	}
}

if ( ! function_exists( 'wi_builder_panel_build_setup_refresh_payload' ) ) {
	/**
	 * @param int $campaign_id Campaign id.
	 * @param int $post_id     Editor page id.
	 * @return array<string,mixed>
	 */
	function wi_builder_panel_build_setup_refresh_payload( $campaign_id, $post_id = 0 ) {
		$campaign_id = absint( $campaign_id );
		$post_id     = absint( $post_id );
		$campaign_id = wi_builder_panel_resolve_effective_setup_campaign_id( $campaign_id, $post_id );
		$phase       = wi_builder_panel_resolve_setup_phase( $campaign_id, $post_id );
		$linked_id   = wi_builder_panel_resolve_linked_page_id( $campaign_id, $post_id );
		$active_id   = $post_id > 0 ? $post_id : $linked_id;
		$wizard_complete = wi_builder_panel_resolve_wizard_complete_flag( $campaign_id, $post_id );
		$panel_mode      = wi_builder_panel_resolve_panel_mode( $campaign_id, $post_id );
		if ( in_array( $phase, array( 'complete', 'publish', 'landing' ), true ) ) {
			$panel_mode = 'setup';
		}
		$page_published = false;
		if ( $active_id > 0 ) {
			$page_published = in_array( (string) get_post_status( $active_id ), array( 'publish', 'future' ), true );
		}
		return array(
			'setupPhase'     => $phase,
			'panelMode'      => $panel_mode,
			'linkedPageId'   => $linked_id,
			'linkedEditUrl'  => $linked_id > 0 ? get_edit_post_link( $linked_id, 'raw' ) : '',
			'needsPublish'   => ( 'publish' === $phase ) ? 1 : 0,
			'needsBuild'     => ( 'build' === $phase ) ? 1 : 0,
			'needsLandingTemplate' => ( 'landing' === $phase ) ? 1 : 0,
			'hasWiLandingTemplate' => wi_builder_panel_post_has_wi_landing_template( $active_id ) ? 1 : 0,
			'landingStepDone' => wi_builder_panel_landing_step_done( $active_id ) ? 1 : 0,
			'pageTemplateSlug' => $active_id > 0 ? (string) get_post_meta( $active_id, '_wp_page_template', true ) : '',
			'landingTemplateSlug' => function_exists( 'webinarignition_get_registration_template_name' )
				? webinarignition_get_registration_template_name()
				: 'page-webinar-registration',
			'wizardComplete' => $wizard_complete ? 1 : 0,
			'pageAttached'   => wi_builder_panel_page_attached_for_setup( $campaign_id, $active_id ) ? 1 : 0,
			'pagePublished'  => $page_published ? 1 : 0,
			'webinarPublished' => wi_builder_panel_webinar_is_published( $campaign_id ) ? 1 : 0,
			'editorChoice'   => wi_builder_panel_get_editor_choice( $post_id ),
			'needsEditorChoice' => wi_builder_panel_needs_editor_choice( $campaign_id, $post_id ) ? 1 : 0,
			'usesGutenbergBuild' => wi_builder_panel_uses_gutenberg_build_path( $campaign_id, $post_id ) ? 1 : 0,
			'campaignId'     => $campaign_id,
			'dashboardUrl'   => function_exists( 'wi_dashboard_setup_checklist_url' )
				? wi_dashboard_setup_checklist_url( $campaign_id )
				: admin_url( 'admin.php?page=webinarignition-dashboard&id=' . $campaign_id ),
			'viewPageUrl'    => $active_id > 0 ? get_permalink( $active_id ) : '',
			'regPackages'    => wi_builder_panel_bulk_packages( 'registration', $campaign_id ),
			'tyPackages'     => wi_builder_panel_bulk_packages( 'thankyou', $campaign_id ),
			'wizardSurface'  => wi_builder_panel_resolve_wizard_surface( $post_id, $campaign_id ),
		);
	}
}

if ( ! function_exists( 'wi_builder_panel_is_block_editor_active' ) ) {
	/**
	 * True when the current admin screen is the block editor (not Elementor).
	 *
	 * @param int $post_id Editor page id.
	 * @return bool
	 */
	function wi_builder_panel_is_block_editor_active( $post_id = 0 ) {
		if ( isset( $_GET['action'] ) && 'elementor' === sanitize_key( wp_unslash( $_GET['action'] ) ) ) {
			return false;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) {
			return true;
		}
		$post_id = absint( $post_id );
		if ( $post_id > 0 && function_exists( 'use_block_editor_for_post' ) ) {
			return (bool) use_block_editor_for_post( $post_id );
		}
		return false;
	}
}

if ( ! function_exists( 'wi_builder_panel_resolve_request_post_id' ) ) {
	/**
	 * Resolve the edited page/post ID from common builder/admin query args.
	 *
	 * @return int
	 */
	function wi_builder_panel_resolve_request_post_id() {
		$post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
		if ( $post_id < 1 && isset( $_GET['post_ID'] ) ) {
			$post_id = absint( wp_unslash( $_GET['post_ID'] ) );
		}
		// WPBakery frontend/inline editor: ?vc_action=vc_inline&post_id=123.
		if ( $post_id < 1 && isset( $_GET['post_id'] ) ) {
			$post_id = absint( wp_unslash( $_GET['post_id'] ) );
		}
		// Oxygen 6 / Breakdance frontend builder: ?oxygen=builder&id=123 (or breakdance=builder).
		if ( $post_id < 1 && isset( $_GET['id'] ) ) {
			$post_id = absint( wp_unslash( $_GET['id'] ) );
		}
		return $post_id;
	}
}

if ( ! function_exists( 'wi_builder_panel_is_oxygen_frontend_builder' ) ) {
	/**
	 * Oxygen 6 (Breakdance fork) loads on the frontend, not in wp-admin.
	 *
	 * @return bool
	 */
	function wi_builder_panel_is_oxygen_frontend_builder() {
		if ( isset( $_GET['oxygen'] ) && 'builder' === sanitize_text_field( wp_unslash( (string) $_GET['oxygen'] ) ) ) {
			return true;
		}
		if ( isset( $_GET['breakdance'] ) && 'builder' === sanitize_text_field( wp_unslash( (string) $_GET['breakdance'] ) ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_builder_panel_is_optimizepress_admin' ) ) {
	/**
	 * True when OptimizePress 3 is active and the current admin screen edits an OP page.
	 *
	 * OP opens via client hash `#op-builder` (not a query arg), so detection uses the OP
	 * bootstrap class plus page meta / is_op3_page(). JS still applies `.is-op-builder` for z-index.
	 *
	 * @return bool
	 */
	function wi_builder_panel_is_optimizepress_admin() {
		if ( ! is_admin() || ! class_exists( 'OPBuilder\Providers\BuilderBootstrap' ) ) {
			return false;
		}
		$post_id = wi_builder_panel_resolve_request_post_id();
		if ( $post_id < 1 ) {
			return false;
		}
		if ( function_exists( 'is_op3_page' ) && is_op3_page( $post_id ) ) {
			return true;
		}
		if ( get_post_meta( $post_id, 'op3_is_landing_page', true ) ) {
			return true;
		}
		if ( 'yes' === (string) get_post_meta( $post_id, 'op3_page_builder', true ) ) {
			return true;
		}
		if ( 'Y' === (string) get_post_meta( $post_id, '_optimizepress', true ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_builder_panel_is_third_party_builder_admin' ) ) {
	/**
	 * True when a full-screen third-party builder is editing the current admin page.
	 *
	 * These builders (Thrive Architect, Oxygen, WPBakery frontend editor, OptimizePress)
	 * take over post.php and skip the normal admin screen/admin_footer chain, so
	 * get_current_screen() is unreliable and the panel root would otherwise never render.
	 * Same post ID stays; only the action/query changes (e.g. ?action=architect&tve=true).
	 * OptimizePress uses `#op-builder` client-side; see wi_builder_panel_is_optimizepress_admin().
	 *
	 * @return bool
	 */
	function wi_builder_panel_is_third_party_builder_admin() {
		if ( ! is_admin() ) {
			return false;
		}
		// Thrive Architect: post.php?action=architect&tve=true.
		if ( isset( $_GET['action'] ) && 'architect' === sanitize_key( wp_unslash( $_GET['action'] ) ) ) {
			return true;
		}
		if ( isset( $_GET['tve'] ) && 'true' === sanitize_text_field( wp_unslash( $_GET['tve'] ) ) ) {
			return true;
		}
		// Classic Oxygen: ?ct_builder=true.
		if ( isset( $_GET['ct_builder'] ) && 'true' === sanitize_text_field( wp_unslash( $_GET['ct_builder'] ) ) ) {
			return true;
		}
		// WPBakery frontend editor: ?vc_editable=true or ?vc_action=vc_inline.
		if ( isset( $_GET['vc_editable'] ) && 'true' === sanitize_text_field( wp_unslash( $_GET['vc_editable'] ) ) ) {
			return true;
		}
		if ( isset( $_GET['vc_action'] ) && 'vc_inline' === sanitize_key( wp_unslash( $_GET['vc_action'] ) ) ) {
			return true;
		}
		if ( wi_builder_panel_is_optimizepress_admin() ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_builder_panel_should_enqueue' ) ) {
	/**
	 * @return bool
	 */
	function wi_builder_panel_should_enqueue() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return false;
		}
		// Oxygen 6 builder iframe/app runs on the public URL with ?oxygen=builder&id=.
		if ( wi_builder_panel_is_oxygen_frontend_builder() ) {
			return true;
		}
		if ( ! is_admin() ) {
			return false;
		}
		if ( isset( $_GET['action'] ) && 'elementor' === sanitize_key( wp_unslash( $_GET['action'] ) ) ) {
			return true;
		}
		if ( wi_builder_panel_is_third_party_builder_admin() ) {
			return true;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}
		if ( 'post' === $screen->base && 'page' === $screen->post_type ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_builder_panel_enqueue_assets' ) ) {
	/**
	 * @return void
	 */
	function wi_builder_panel_enqueue_assets() {
		static $enqueued = false;
		if ( $enqueued ) {
			return;
		}
		if ( ! wi_builder_panel_should_enqueue() ) {
			return;
		}
		$enqueued = true;
		$post_id = wi_builder_panel_resolve_request_post_id();
		$primary_surface = $post_id > 0 ? wi_builder_panel_sync_primary_surface_lock( $post_id ) : '';
		$standalone_wizard = wi_builder_panel_is_standalone_registration_wizard_request( $post_id );
		$intentional_flow  = wi_builder_panel_is_intentional_registration_flow( $post_id );
		$campaign_id_early = wi_builder_panel_resolve_campaign_id_from_request( $post_id );
		if ( $post_id > 0 && $campaign_id_early > 0 && ( $intentional_flow || $standalone_wizard || ( isset( $_GET['wi_campaign_id'] ) && absint( wp_unslash( $_GET['wi_campaign_id'] ) ) > 0 ) ) ) {
			wi_builder_panel_remember_wizard_campaign(
				$post_id,
				$campaign_id_early,
				$standalone_wizard || wi_builder_panel_is_standalone_registration_wizard_request( $post_id )
			);
			$intentional_flow  = wi_builder_panel_is_intentional_registration_flow( $post_id );
			$standalone_wizard = wi_builder_panel_is_standalone_registration_wizard_request( $post_id );
		}
		if ( $post_id > 0
			&& isset( $_GET['action'] )
			&& in_array( sanitize_key( wp_unslash( $_GET['action'] ) ), array( 'elementor', 'architect' ), true )
			&& '' === (string) get_post_meta( $post_id, '_wi_page_builder_editor_choice', true )
			&& ( $intentional_flow || $standalone_wizard ) ) {
			wi_builder_panel_set_editor_choice( $post_id, 'external' );
		}
		if ( $post_id > 0
			&& wi_builder_panel_is_third_party_builder_admin()
			&& $intentional_flow
			&& '' === (string) get_post_meta( $post_id, '_wi_page_builder_editor_choice', true ) ) {
			wi_builder_panel_set_editor_choice( $post_id, 'external' );
		}
		$start_expanded    = wi_builder_panel_should_start_expanded( $post_id );
		$wi_editor_surface = wi_builder_panel_post_is_wi_editor_surface( $post_id );
		$campaign_id       = wi_builder_panel_resolve_campaign_id_from_request( $post_id );
		$locked_ctx        = wi_builder_panel_resolve_locked_context( $post_id, $campaign_id );
		if ( ! empty( $locked_ctx['locked'] ) && ! empty( $locked_ctx['campaign_id'] ) ) {
			$campaign_id = (int) $locked_ctx['campaign_id'];
		}
		if ( ! empty( $locked_ctx['locked'] ) && in_array( $locked_ctx['surface'], array( 'reg', 'ty' ), true ) ) {
			$primary_surface = $locked_ctx['surface'];
			update_post_meta( $post_id, '_wi_primary_surface', $primary_surface );
		}
		$needs_webinar_pick = wi_builder_panel_needs_webinar_pick( $campaign_id, $post_id );
		// #A1094/#A1097: never hydrate campaign lists on editor boot; AJAX when the picker opens.
		$panel_needs_packages = ( $start_expanded || $intentional_flow || $standalone_wizard || $needs_webinar_pick || ! empty( $locked_ctx['locked'] ) );
		$campaigns              = array();
		$page_builder_campaigns = array();
		if ( $intentional_flow && $campaign_id < 1 && ! $standalone_wizard && ! $needs_webinar_pick && empty( $locked_ctx['locked'] ) ) {
			// Keep campaign unset until the host picks one (lazy list).
			$campaign_id = 0;
		}
		if ( ! $start_expanded && empty( $locked_ctx['locked'] ) ) {
			$campaign_id = 0;
		}
		$panel_mode      = 'shortcodes';
		$setup_phase     = 'page';
		$linked_page_id  = 0;
		$linked_edit_url = '';
		$needs_publish   = false;
		$needs_build     = false;
		$wizard_complete = false;
		$dashboard_url   = '';
		$needs_webinar_pick = wi_builder_panel_needs_webinar_pick( $campaign_id, $post_id );
		if ( $needs_webinar_pick ) {
			$panel_mode  = 'setup';
			$setup_phase = 'webinar';
		} elseif ( $start_expanded && $campaign_id > 0 && function_exists( 'wi_campaign_uses_page_builder_output_path' )
			&& wi_campaign_uses_page_builder_output_path( $campaign_id ) ) {
			$panel_mode  = wi_builder_panel_resolve_panel_mode( $campaign_id, $post_id );
			$setup_phase = wi_builder_panel_resolve_setup_phase( $campaign_id, $post_id );
			$linked_page_id = wi_builder_panel_resolve_linked_page_id( $campaign_id, $post_id );
			if ( $linked_page_id > 0 ) {
				$linked_edit_url = get_edit_post_link( $linked_page_id, 'raw' );
			}
			$wizard_complete = wi_builder_panel_resolve_wizard_complete_flag( $campaign_id, $post_id );
			$needs_publish   = ( 'publish' === $setup_phase );
			$needs_build     = ( 'build' === $setup_phase );
			$dashboard_url   = function_exists( 'wi_dashboard_setup_checklist_url' )
				? wi_dashboard_setup_checklist_url( $campaign_id )
				: admin_url( 'admin.php?page=webinarignition-dashboard&id=' . $campaign_id );
		} elseif ( $standalone_wizard ) {
			$panel_mode  = 'setup';
			$setup_phase = 'webinar';
		}
		if ( ! $start_expanded ) {
			$panel_mode         = 'shortcodes';
			$setup_phase        = '';
			$needs_publish      = false;
			$needs_build        = false;
			$needs_webinar_pick = false;
			$wizard_complete    = false;
		}
		$new_page_url = admin_url( 'post-new.php?post_type=page&wi_registration_wizard=1' );
		if ( wi_builder_panel_is_bound_create_flow_request() && $campaign_id > 0 ) {
			$new_page_url = admin_url( 'post-new.php?post_type=page&wi_campaign_id=' . $campaign_id );
		}
		$view_page_url = '';
		$page_attached = 0;
		if ( $linked_page_id > 0 ) {
			$view_page_url = get_permalink( $linked_page_id );
		} elseif ( $post_id > 0 ) {
			$view_page_url = get_permalink( $post_id );
		}
		$attach_page_id = $post_id > 0 ? $post_id : $linked_page_id;
		if ( $attach_page_id > 0 ) {
			$page_attached = wi_builder_panel_page_attached_for_setup( $campaign_id, $attach_page_id ) ? 1 : 0;
		}
		$active_page_id = $post_id > 0 ? $post_id : $linked_page_id;
		$page_published = $active_page_id > 0 && in_array( (string) get_post_status( $active_page_id ), array( 'publish', 'future' ), true );
		$suggested_page_title = '';
		if ( $campaign_id > 0 ) {
			$needs_title_prefill = $post_id < 1;
			if ( ! $needs_title_prefill ) {
				$current_title = (string) get_post_field( 'post_title', $post_id );
				$needs_title_prefill = '' === trim( $current_title );
			}
			if ( $needs_title_prefill ) {
				$suggested_page_title = wi_builder_panel_suggested_page_title( $campaign_id );
			}
		}

		wp_enqueue_style(
			'wi-builder-panel',
			WEBINARIGNITION_URL . 'css/wi-builder-panel.css',
			array(),
			function_exists( 'wi_fingerprint_asset_version' ) ? wi_fingerprint_asset_version( 'css/wi-builder-panel.css' ) : ( defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1.0' )
		);
		wp_enqueue_script(
			'wi-builder-panel',
			WEBINARIGNITION_URL . 'assets/wi-builder-panel.js',
			array(),
			function_exists( 'wi_fingerprint_asset_version' ) ? wi_fingerprint_asset_version( 'assets/wi-builder-panel.js' ) : ( defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1.0' ),
			true
		);
		$rescue_ui = function_exists( 'wi_gb_get_rescue_ui_state' ) ? wi_gb_get_rescue_ui_state( $post_id ) : array();
		/*
		 * 2026-10-21 (Michael, OptimizePress): a full-screen builder owns the screen. Docked open,
		 * the WI panel covered OP's own menus (right rail) and swallowed part of the canvas. So in
		 * OP3 / Thrive / Oxygen / WPBakery screens the panel starts as its header bar only; the host
		 * opens it when needed and that choice is remembered (localStorage in the panel script).
		 * Rescue UI (something is broken and needs a click) still opens on its own.
		 */
		$wi_panel_builder_screen  = wi_builder_panel_is_third_party_builder_admin();
		$wi_panel_needs_attention = ( ! empty( $rescue_ui['showRescue'] ) || ! empty( $rescue_ui['showWarn'] ) );
		wp_localize_script(
			'wi-builder-panel',
			'wiBuilderPanel',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( 'wi_builder_panel' ),
				'postId'         => $post_id,
				'campaignId'     => $campaign_id,
				'primarySurface' => in_array( $primary_surface, array( 'reg', 'ty' ), true ) ? $primary_surface : '',
				'lockedSurface'  => ( ! empty( $locked_ctx['locked'] ) && in_array( $locked_ctx['surface'], array( 'reg', 'ty' ), true ) ) ? $locked_ctx['surface'] : '',
				'campaignLocked' => ( ! empty( $locked_ctx['locked'] ) && (int) $campaign_id > 0 ) ? 1 : 0,
				'mixedSurface'   => ! empty( $locked_ctx['mixed'] ) ? 1 : 0,
				'hasBuilder'     => wi_site_has_third_party_page_builder() ? 1 : 0,
				'isBlockEditor'  => wi_builder_panel_is_block_editor_active( $post_id ) ? 1 : 0,
				'panelMode'      => $panel_mode,
				'setupPhase'     => $setup_phase,
				// #A1097: unused by panel JS; skip get_posts() on every page editor boot.
				'pageChoices'    => array(),
				'newPageUrl'     => $new_page_url,
				'pagesListUrl'   => admin_url( 'edit.php?post_type=page' ),
				'linkedPageId'   => $linked_page_id,
				'linkedEditUrl'  => $linked_edit_url ? $linked_edit_url : '',
				'needsPublish'   => $needs_publish ? 1 : 0,
				'needsBuild'     => $needs_build ? 1 : 0,
				'wizardComplete' => $wizard_complete ? 1 : 0,
				'dashboardUrl'   => $dashboard_url,
				'suggestedPageTitle' => $suggested_page_title,
				'standaloneWizard' => $standalone_wizard ? 1 : 0,
				'showSkipWizard'   => ( $intentional_flow && 'shortcodes' !== $panel_mode ) ? 1 : 0,
				'viewPageUrl'      => $view_page_url ? $view_page_url : '',
				'pageAttached'     => $page_attached,
				'pagePublished'    => $page_published ? 1 : 0,
				'webinarPublished' => wi_builder_panel_webinar_is_published( $campaign_id ) ? 1 : 0,
				'editorChoice'     => wi_builder_panel_get_editor_choice( $post_id ),
				'needsEditorChoice' => wi_builder_panel_needs_editor_choice( $campaign_id, $post_id ) ? 1 : 0,
				'usesGutenbergBuild' => wi_builder_panel_uses_gutenberg_build_path( $campaign_id, $post_id ) ? 1 : 0,
				'needsLandingTemplate' => ( 'landing' === $setup_phase ) ? 1 : 0,
				'hasWiLandingTemplate' => wi_builder_panel_post_has_wi_landing_template( $attach_page_id ) ? 1 : 0,
				'landingStepDone' => wi_builder_panel_landing_step_done( $attach_page_id ) ? 1 : 0,
				'pageTemplateSlug' => $attach_page_id > 0 ? (string) get_post_meta( $attach_page_id, '_wp_page_template', true ) : '',
				'landingTemplateSlug' => function_exists( 'webinarignition_get_registration_template_name' )
					? webinarignition_get_registration_template_name()
					: 'page-webinar-registration',
				'landingTemplateOfferAllowed' => ( function_exists( 'webinarignition_page_template_offer_denied_for_active_theme' )
					&& webinarignition_page_template_offer_denied_for_active_theme() ) ? 0 : 1,
				'panelStartCollapsed' => ( $wi_panel_needs_attention || ( ! $wi_panel_builder_screen && $start_expanded ) ) ? 0 : 1,
				'isWiEditorSurface' => $wi_editor_surface ? 1 : 0,
				'needsWebinarPick' => $needs_webinar_pick ? 1 : 0,
				'pageBuilderCampaigns' => $page_builder_campaigns,
				'createWebinarUrl' => admin_url( 'admin.php?page=webinarignition-dashboard&create' ),
				'boundCampaign'  => $campaign_id > 0 ? wi_builder_panel_get_single_campaign_choice( $campaign_id ) : null,
				'campaigns'      => $campaigns,
				'regPackages'    => $panel_needs_packages ? wi_builder_panel_bulk_packages( 'registration', $campaign_id ) : array(),
				'tyPackages'     => $panel_needs_packages ? wi_builder_panel_bulk_packages( 'thankyou', $campaign_id ) : array(),
				'wizardSurface'  => ( ! empty( $locked_ctx['locked'] ) && in_array( $locked_ctx['surface'], array( 'reg', 'ty' ), true ) )
					? $locked_ctx['surface']
					: wi_builder_panel_resolve_wizard_surface( $post_id, $campaign_id ),
				'rescue'         => $rescue_ui,
				'i18n'           => wi_builder_panel_get_i18n_strings(),
			)
		);
	}
}
add_action( 'admin_enqueue_scripts', 'wi_builder_panel_enqueue_assets' );
add_action( 'enqueue_block_editor_assets', 'wi_builder_panel_enqueue_assets' );
/**
 * #A1099: Auto Gutenberg “Attempt Block Recovery” on WI shortcode pages (no blue-button spam).
 *
 * @return void
 */
function wi_gb_auto_recover_enqueue() {
	if ( ! is_admin() ) {
		return;
	}
	$ver = defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1.0';
	wp_enqueue_script(
		'wi-gb-auto-recover',
		WEBINARIGNITION_URL . 'assets/wi-gb-auto-recover.js',
		array( 'wp-blocks', 'wp-data', 'wp-element' ),
		$ver,
		true
	);
	wp_localize_script(
		'wi-gb-auto-recover',
		'wiGbAutoRecover',
		array(
			'enabled' => 1,
			'i18n'    => array(
				'done' => __( 'Editor blocks recovered. Save the page when it looks right.', 'webinar-ignition' ),
			),
		)
	);
}
add_action( 'enqueue_block_editor_assets', 'wi_gb_auto_recover_enqueue', 20 );
add_action( 'elementor/editor/before_enqueue_scripts', 'wi_builder_panel_enqueue_assets' );
add_action( 'elementor/editor/footer', 'wi_builder_panel_render_footer_shell' );
// Thrive Architect main frame: it enqueues its own editor assets and skips the normal
// admin_footer chain, so enqueue here and print the root div on Thrive's body output hook.
add_action( 'tcb_main_frame_enqueue', 'wi_builder_panel_enqueue_assets' );
// Do NOT print the panel shell on tcb_output_components — that hook renders into a
// hidden Thrive components slot (0×0). Use the editor footer script pass instead.
add_action( 'tve_editor_print_footer_scripts', 'wi_builder_panel_render_footer_shell' );
// Oxygen 6 / Breakdance: frontend builder (?oxygen=builder&id=) — not is_admin().
add_action( 'wp_enqueue_scripts', 'wi_builder_panel_enqueue_assets' );
add_action( 'wp_footer', 'wi_builder_panel_render_footer_shell', 99 );
// Oxygen 6 builder shell is a standalone HTML document (loader.php) — no wp_head/wp_footer.
// Assets + root must print on their dedicated footer action inside that shell.
if ( ! function_exists( 'wi_builder_panel_oxygen_loader_print' ) ) {
	/**
	 * @return void
	 */
	function wi_builder_panel_oxygen_loader_print() {
		if ( ! wi_builder_panel_is_oxygen_frontend_builder() || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		wi_builder_panel_enqueue_assets();
		// Shell before scripts: wi-builder-panel.js boots immediately and exits if #wi-builder-panel-root is missing.
		wi_builder_panel_render_footer_shell();
		if ( function_exists( 'wp_print_styles' ) ) {
			wp_print_styles( array( 'wi-builder-panel' ) );
		}
		if ( function_exists( 'wp_print_scripts' ) ) {
			wp_print_scripts( array( 'wi-builder-panel' ) );
		}
	}
}
add_action( 'unofficial_i_am_kevin_geary_master_of_all_things_css_and_html', 'wi_builder_panel_oxygen_loader_print', 5 );

if ( ! function_exists( 'wi_ajax_panel_campaign_choices' ) ) {
	/**
	 * Lazy campaign list for the Shortcodes panel picker (#A1094).
	 *
	 * @return void
	 */
	function wi_ajax_panel_campaign_choices() {
		check_ajax_referer( 'wi_builder_panel', 'nonce' );
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		wi_builder_panel_ajax_require_panel_access( $post_id );
		$choices = wi_builder_panel_get_campaign_choices( 100 );
		wp_send_json_success(
			array(
				'campaigns'            => array_slice( $choices, 0, 50 ),
				'pageBuilderCampaigns' => $choices,
			)
		);
	}
}
add_action( 'wp_ajax_wi_panel_campaign_choices', 'wi_ajax_panel_campaign_choices' );

if ( ! function_exists( 'wi_ajax_panel_shortcode_catalog' ) ) {
	/**
	 * @return void
	 */
	function wi_ajax_panel_shortcode_catalog() {
		check_ajax_referer( 'wi_builder_panel', 'nonce' );
		$post_id     = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( $_POST['campaign_id'] ) : 0;
		$surface     = isset( $_POST['surface'] ) ? wi_builder_panel_normalize_surface( wp_unslash( $_POST['surface'] ) ) : 'reg';
		wi_builder_panel_ajax_require_panel_access( $post_id );
		if ( $campaign_id < 1 ) {
			wp_send_json_error( array( 'message' => __( 'No webinar campaign was found for this panel.', 'webinar-ignition' ) ), 400 );
		}
		$primary = $post_id > 0 ? wi_builder_panel_sync_primary_surface_lock( $post_id ) : '';
		wp_send_json_success(
			array(
				'surface'         => $surface,
				'primary_surface' => $primary,
				'packages'        => wi_builder_panel_bulk_packages( $surface, $campaign_id ),
			)
		);
	}
}
add_action( 'wp_ajax_wi_panel_shortcode_catalog', 'wi_ajax_panel_shortcode_catalog' );

if ( ! function_exists( 'wi_ajax_panel_shortcode_preview' ) ) {
	/**
	 * @return void
	 */
	function wi_ajax_panel_shortcode_preview() {
		check_ajax_referer( 'wi_builder_panel', 'nonce' );
		$post_id     = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( $_POST['campaign_id'] ) : 0;
		$surface     = isset( $_POST['surface'] ) ? wi_builder_panel_normalize_surface( wp_unslash( $_POST['surface'] ) ) : 'reg';
		$shortcodes  = isset( $_POST['shortcodes'] ) ? wp_unslash( $_POST['shortcodes'] ) : '';
		wi_builder_panel_ajax_require_panel_access( $post_id );
		if ( strlen( (string) $shortcodes ) > 8000 ) {
			wp_send_json_error( array( 'message' => __( 'This selection is too long to preview. Try previewing fewer shortcodes at once.', 'webinar-ignition' ) ), 400 );
		}
		$prev_display = ini_get( 'display_errors' );
		if ( function_exists( 'ini_set' ) ) {
			ini_set( 'display_errors', '0' );
		}
		$payload = wi_builder_panel_render_preview_payload( $shortcodes, $campaign_id, $post_id, $surface );
		if ( function_exists( 'ini_set' ) && false !== $prev_display ) {
			ini_set( 'display_errors', (string) $prev_display );
		}
		wp_send_json_success(
			array(
				'html'     => isset( $payload['html'] ) ? (string) $payload['html'] : '',
				'document' => isset( $payload['document'] ) ? (string) $payload['document'] : '',
			)
		);
	}
}
add_action( 'wp_ajax_wi_panel_shortcode_preview', 'wi_ajax_panel_shortcode_preview' );

if ( ! function_exists( 'wi_ajax_panel_set_primary_surface' ) ) {
	/**
	 * @return void
	 */
	function wi_ajax_panel_set_primary_surface() {
		check_ajax_referer( 'wi_builder_panel', 'nonce' );
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$surface = isset( $_POST['surface'] ) ? wi_builder_panel_normalize_surface( wp_unslash( $_POST['surface'] ) ) : '';
		$reset   = ! empty( $_POST['reset'] );
		if ( $post_id < 1 || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => wi_builder_panel_permission_error_message() ), 403 );
		}
		if ( $reset ) {
			delete_post_meta( $post_id, '_wi_primary_surface' );
			wp_send_json_success( array( 'primary_surface' => '' ) );
		}
		if ( ! in_array( $surface, array( 'reg', 'ty' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown page type.', 'webinar-ignition' ) ), 400 );
		}
		// The check below only protects a page that already carries a lock. A WI thank-you page
		// normally carries webinarignition_thank_you_page and no _wi_primary_surface at all, so it
		// fell straight through and was locked to 'reg' — and because that lock is step 1 of
		// wi_page_role(), it then outranked the thank-you meta everywhere else. Ask what the page is
		// without the lock before writing one. Only a proven thankyou/closed page is refused.
		if ( 'reg' === $surface
			&& function_exists( 'wi_page_role_blocks_registration_use' )
			&& wi_page_role_blocks_registration_use( $post_id ) ) {
			wp_send_json_error(
				array(
					'message'         => __( 'This is your thank-you page. Visitors see it after they sign up, so it cannot also be the page they sign up on. Pick another page, or detach this one as the thank-you page first.', 'webinar-ignition' ),
					'primary_surface' => 'ty',
				),
				409
			);
		}
		$existing = sanitize_key( (string) get_post_meta( $post_id, '_wi_primary_surface', true ) );
		if ( '' !== $existing && $existing !== $surface ) {
			$locked_message = sprintf(
				/* translators: %s: page type label, e.g. "Registration" or "Thank-you". */
				__( 'This page is already set up as the %s page. Remove all shortcodes of the other type first to switch it.', 'webinar-ignition' ),
				wi_builder_panel_surface_label( $existing )
			);
			wp_send_json_error( array( 'message' => $locked_message, 'primary_surface' => $existing ), 409 );
		}
		update_post_meta( $post_id, '_wi_primary_surface', $surface );
		wp_send_json_success( array( 'primary_surface' => $surface ) );
	}
}
add_action( 'wp_ajax_wi_panel_set_primary_surface', 'wi_ajax_panel_set_primary_surface' );

if ( ! function_exists( 'wi_builder_panel_strip_opposite_surface_shortcodes' ) ) {
	/**
	 * Remove reg_* or ty_* shortcodes from page content (mixed cleanup).
	 *
	 * @param string $content Post content.
	 * @param string $keep    Surface to keep: reg|ty.
	 * @return string
	 */
	function wi_builder_panel_strip_opposite_surface_shortcodes( $content, $keep ) {
		$keep = wi_builder_panel_normalize_surface( $keep );
		if ( ! in_array( $keep, array( 'reg', 'ty' ), true ) || ! is_string( $content ) || '' === $content ) {
			return $content;
		}
		// #Builder-Escape: same quote vocabulary the reader normalizer decodes — but here it must
		// live INSIDE the pattern, on the RAW content, because this function DELETES whole tags and
		// must never rewrite (normalize) the rest of a builder's escaped JSON. Matches a plain
		// quote, a backslash-escaped quote, JSON-unicode (\u0022 \u0027) or an HTML entity.
		$q = '(?:\\\\*(?:u0022|u0027|["\'])|&(?:quot|apos|#0*34|#0*39|#x0*22|#x0*27);)';
		// Between the block name and its closing quote: anything except a quote, a backslash
		// (both handled by $q) or a `]` — the `]` exclusion is what stops the match from bridging
		// into the NEXT shortcode on the same line.
		$n = "[^\"'\\]\\\\]*";
		if ( 'reg' === $keep ) {
			$content = preg_replace( '/\[webinarignition_ty_[a-z0-9_]+[^\]]*\]/i', '', $content );
			$content = preg_replace( '/\[wi_webinar_block\b[^\]]*?\bblock\s*=\s*' . $q . 'ty_' . $n . $q . '[^\]]*\]/is', '', $content );
			$content = preg_replace(
				'/<!--\s*wp:shortcode\s*-->\s*\[(?:webinarignition_ty_[a-z0-9_]+|wi_webinar_block\b[^\]]*?\bblock\s*=\s*' . $q . 'ty_)[^\]]*\]\s*<!--\s*\/wp:shortcode\s*-->/is',
				'',
				$content
			);
		} else {
			$content = preg_replace( '/\[wi_webinar_block\b[^\]]*?\bblock\s*=\s*' . $q . 'reg_' . $n . $q . '[^\]]*\]/is', '', $content );
			$content = preg_replace(
				'/<!--\s*wp:shortcode\s*-->\s*\[wi_webinar_block\b[^\]]*?\bblock\s*=\s*' . $q . 'reg_[^\]]*\]\s*<!--\s*\/wp:shortcode\s*-->/is',
				'',
				$content
			);
		}
		return is_string( $content ) ? $content : '';
	}
}

if ( ! function_exists( 'wi_ajax_panel_resolve_mixed_surface' ) ) {
	/**
	 * Host picks Reg or TY on a mixed page: strip opposite shortcodes and lock.
	 *
	 * @return void
	 */
	function wi_ajax_panel_resolve_mixed_surface() {
		check_ajax_referer( 'wi_builder_panel', 'nonce' );
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$surface = isset( $_POST['surface'] ) ? wi_builder_panel_normalize_surface( wp_unslash( $_POST['surface'] ) ) : '';
		if ( $post_id < 1 || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => wi_builder_panel_permission_error_message() ), 403 );
		}
		if ( ! in_array( $surface, array( 'reg', 'ty' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown page type.', 'webinar-ignition' ) ), 400 );
		}
		$post = get_post( $post_id );
		if ( ! ( $post instanceof WP_Post ) ) {
			wp_send_json_error( array( 'message' => __( 'Page not found.', 'webinar-ignition' ) ), 404 );
		}
		$new_content = wi_builder_panel_strip_opposite_surface_shortcodes( (string) $post->post_content, $surface );
		$updated     = wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => $new_content,
			),
			true
		);
		if ( is_wp_error( $updated ) ) {
			wp_send_json_error( array( 'message' => $updated->get_error_message() ), 500 );
		}
		update_post_meta( $post_id, '_wi_primary_surface', $surface );
		wp_send_json_success(
			array(
				'primary_surface' => $surface,
				'locked_surface'  => $surface,
				'reload'          => 1,
			)
		);
	}
}
add_action( 'wp_ajax_wi_panel_resolve_mixed_surface', 'wi_ajax_panel_resolve_mixed_surface' );

if ( ! function_exists( 'wi_builder_panel_tag_pending_campaign_on_insert' ) ) {
	/**
	 * Remember campaign when a page is first saved from post-new with wi_campaign_id.
	 *
	 * @param int     $post_id Post id.
	 * @param WP_Post $post    Post object.
	 * @param bool    $update  Whether this is an existing post being updated.
	 * @return void
	 */
	function wi_builder_panel_tag_pending_campaign_on_insert( $post_id, $post, $update ) {
		if ( $update || ! ( $post instanceof WP_Post ) || 'page' !== $post->post_type ) {
			return;
		}
		$campaign_id = 0;
		if ( isset( $_GET['wi_campaign_id'] ) ) {
			$campaign_id = absint( wp_unslash( $_GET['wi_campaign_id'] ) );
		} elseif ( isset( $_POST['wi_campaign_id'] ) ) {
			$campaign_id = absint( wp_unslash( $_POST['wi_campaign_id'] ) );
		}
		if ( $campaign_id < 1 && wi_builder_panel_is_standalone_registration_wizard_request( 0 ) ) {
			$campaign_id = wi_builder_panel_get_standalone_wizard_pick();
		}
		if ( $campaign_id > 0 ) {
			$standalone = wi_builder_panel_is_standalone_registration_wizard_request( 0 );
			wi_builder_panel_remember_wizard_campaign( $post_id, $campaign_id, $standalone );
			if ( $standalone ) {
				wi_builder_panel_clear_standalone_wizard_pick();
			}
		}
	}
}
add_action( 'wp_insert_post', 'wi_builder_panel_tag_pending_campaign_on_insert', 10, 3 );

if ( ! function_exists( 'wi_ajax_panel_page_builder_link_page' ) ) {
	/**
	 * @return void
	 */
	function wi_ajax_panel_page_builder_link_page() {
		check_ajax_referer( 'wi_builder_panel', 'nonce' );
		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( $_POST['campaign_id'] ) : 0;
		$page_id     = isset( $_POST['page_id'] ) ? absint( $_POST['page_id'] ) : 0;
		if ( $campaign_id < 1 || $page_id < 1 || ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => wi_builder_panel_permission_error_message() ), 403 );
		}
		if ( ! current_user_can( 'edit_post', $page_id ) ) {
			wp_send_json_error( array( 'message' => wi_builder_panel_permission_error_message() ), 403 );
		}
		$page_type = 'registration';
		if ( 'ty' === wi_builder_panel_resolve_wizard_surface( $page_id, $campaign_id ) ) {
			$page_type = 'thankyou';
		}
		// Soft-append via core linker (never wipe other custom registration pages).
		if ( function_exists( 'wi_sc_link_page_to_campaign_core' ) ) {
			$set_default = false;
			if ( 'registration' === $page_type ) {
				$webinar_data = class_exists( 'WebinarignitionManager' )
					? WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id )
					: null;
				$has_default  = is_object( $webinar_data ) && ! empty( $webinar_data->default_registration_page );
				$set_default  = ! $has_default;
			} else {
				$set_default = true;
			}
			$result = wi_sc_link_page_to_campaign_core( $page_id, $campaign_id, $page_type, $set_default );
			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
			}
		} elseif ( function_exists( 'wi_link_registration_page_to_campaign' ) && 'registration' === $page_type ) {
			wi_link_registration_page_to_campaign( $campaign_id, $page_id );
		}
		// Keep durable wizard campaign so Thrive/Elementor new tabs stay in setup mode.
		delete_post_meta( $page_id, '_wi_pending_page_builder_campaign' );
		if ( (int) get_post_meta( $page_id, '_wi_page_builder_wizard_campaign', true ) < 1 ) {
			update_post_meta( $page_id, '_wi_page_builder_wizard_campaign', $campaign_id );
		}
		$phase = wi_builder_panel_resolve_setup_phase( $campaign_id, $page_id );
		wp_send_json_success(
			array(
				'setupPhase'     => $phase,
				'linkedPageId'   => $page_id,
				'linkedEditUrl'  => get_edit_post_link( $page_id, 'raw' ),
				'pageAttached'   => wi_builder_panel_page_attached_for_setup( $campaign_id, $page_id ) ? 1 : 0,
				'wizardComplete' => wi_builder_panel_resolve_wizard_complete_flag( $campaign_id, $page_id ) ? 1 : 0,
			)
		);
	}
}
add_action( 'wp_ajax_wi_panel_page_builder_link_page', 'wi_ajax_panel_page_builder_link_page' );

if ( ! function_exists( 'wi_ajax_panel_page_builder_pick_webinar' ) ) {
	/**
	 * @return void
	 */
	function wi_ajax_panel_page_builder_pick_webinar() {
		check_ajax_referer( 'wi_builder_panel', 'nonce' );
		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( $_POST['campaign_id'] ) : 0;
		$post_id     = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( $campaign_id < 1 || ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => wi_builder_panel_permission_error_message() ), 403 );
		}
		if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => wi_builder_panel_permission_error_message() ), 403 );
		}
		if ( ! function_exists( 'wi_campaign_ensure_page_builder_output_path' )
			|| ! wi_campaign_ensure_page_builder_output_path( $campaign_id ) ) {
			wp_send_json_error( array( 'message' => __( 'This webinar could not be found or is not ready yet.', 'webinar-ignition' ) ), 400 );
		}
		wi_builder_panel_store_standalone_wizard_pick( $campaign_id );
		if ( $post_id > 0 ) {
			wi_builder_panel_remember_wizard_campaign( $post_id, $campaign_id, true );
			wi_builder_panel_maybe_link_registration_page( $campaign_id, $post_id );
		}
		$suggested_page_title = function_exists( 'wi_builder_panel_suggested_page_title' )
			? wi_builder_panel_suggested_page_title( $campaign_id )
			: '';
		$persist_only = isset( $_POST['persist_only'] ) && '1' === (string) wp_unslash( $_POST['persist_only'] );
		if ( $persist_only ) {
			wp_send_json_success(
				array(
					'campaignId'  => $campaign_id,
					'regPackages' => wi_builder_panel_bulk_packages( 'registration', $campaign_id ),
					'tyPackages'  => wi_builder_panel_bulk_packages( 'thankyou', $campaign_id ),
				)
			);
		}
		wp_send_json_success(
			array(
				'campaignId'         => $campaign_id,
				'setupPhase'         => 'page',
				'panelMode'          => 'setup',
				'suggestedPageTitle' => $suggested_page_title,
				'regPackages'        => wi_builder_panel_bulk_packages( 'registration', $campaign_id ),
				'tyPackages'         => wi_builder_panel_bulk_packages( 'thankyou', $campaign_id ),
			)
		);
	}
}
add_action( 'wp_ajax_wi_panel_page_builder_pick_webinar', 'wi_ajax_panel_page_builder_pick_webinar' );

if ( ! function_exists( 'wi_ajax_panel_page_builder_setup_back' ) ) {
	/**
	 * @return void
	 */
	function wi_ajax_panel_page_builder_setup_back() {
		check_ajax_referer( 'wi_builder_panel', 'nonce' );
		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( $_POST['campaign_id'] ) : 0;
		$post_id     = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$phase       = isset( $_POST['phase'] ) ? sanitize_key( wp_unslash( $_POST['phase'] ) ) : '';
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => wi_builder_panel_permission_error_message() ), 403 );
		}
		if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => wi_builder_panel_permission_error_message() ), 403 );
		}
		switch ( $phase ) {
			case 'page':
				$standalone = wi_builder_panel_is_standalone_registration_wizard_request( $post_id );
				if ( ! $standalone && isset( $_POST['standalone_wizard'] ) && '1' === (string) wp_unslash( $_POST['standalone_wizard'] ) ) {
					$standalone = true;
				}
				if ( ! $standalone ) {
					wp_send_json_error( array( 'message' => __( 'There is no previous step to go back to.', 'webinar-ignition' ) ), 409 );
				}
				wi_builder_panel_clear_standalone_wizard_pick();
				if ( $post_id > 0 ) {
					delete_post_meta( $post_id, '_wi_pending_page_builder_campaign' );
				}
				wp_send_json_success(
					array(
						'setupPhase'       => 'webinar',
						'panelMode'        => 'setup',
						'campaignId'       => 0,
						'needsWebinarPick' => 1,
						'needsBuild'       => 0,
						'needsPublish'     => 0,
					)
				);
				break;
			case 'builder':
				if ( $campaign_id < 1 ) {
					wp_send_json_error( array( 'message' => __( 'No webinar campaign was selected yet.', 'webinar-ignition' ) ), 400 );
				}
				if ( $post_id > 0 && '' !== (string) get_post_meta( $post_id, '_wi_page_builder_editor_choice', true ) ) {
					delete_post_meta( $post_id, '_wi_page_builder_editor_choice' );
				}
				wp_send_json_success( wi_builder_panel_build_setup_refresh_payload( $campaign_id, $post_id ) );
				break;
			case 'build':
				if ( $campaign_id < 1 ) {
					wp_send_json_error( array( 'message' => __( 'No webinar campaign was selected yet.', 'webinar-ignition' ) ), 400 );
				}
				if ( $post_id > 0 && wi_builder_panel_is_fresh_registration_page_wizard( $campaign_id, $post_id ) ) {
					delete_post_meta( $post_id, '_wi_page_builder_wizard_shortcodes_unlocked' );
				}
				wp_send_json_success(
					array(
						'setupPhase'   => 'builder',
						'panelMode'    => 'setup',
						'needsBuild'   => 0,
						'needsPublish' => 0,
					)
				);
				break;
			case 'landing':
				if ( $campaign_id < 1 ) {
					wp_send_json_error( array( 'message' => __( 'No webinar campaign was selected yet.', 'webinar-ignition' ) ), 400 );
				}
				if ( $post_id > 0 && wi_builder_panel_is_fresh_registration_page_wizard( $campaign_id, $post_id ) ) {
					delete_post_meta( $post_id, '_wi_page_builder_wizard_build_done' );
					delete_post_meta( $post_id, '_wi_page_builder_landing_step_done' );
				} elseif ( $campaign_id > 0 && function_exists( 'wi_clear_page_builder_build_done' ) ) {
					wi_clear_page_builder_build_done( $campaign_id );
					if ( $post_id > 0 ) {
						delete_post_meta( $post_id, '_wi_page_builder_landing_step_done' );
					}
				}
				wp_send_json_success(
					array(
						'setupPhase'   => 'build',
						'panelMode'    => 'setup',
						'needsBuild'   => 1,
						'needsPublish' => 0,
					)
				);
				break;
			case 'publish':
				if ( $campaign_id < 1 ) {
					wp_send_json_error( array( 'message' => __( 'No webinar campaign was selected yet.', 'webinar-ignition' ) ), 400 );
				}
				if ( $post_id > 0 && wi_builder_panel_is_fresh_registration_page_wizard( $campaign_id, $post_id ) ) {
					delete_post_meta( $post_id, '_wi_page_builder_wizard_build_done' );
					delete_post_meta( $post_id, '_wi_page_builder_landing_step_done' );
				} elseif ( $campaign_id > 0 && function_exists( 'wi_clear_page_builder_build_done' ) ) {
					wi_clear_page_builder_build_done( $campaign_id );
					if ( $post_id > 0 ) {
						delete_post_meta( $post_id, '_wi_page_builder_landing_step_done' );
					}
				}
				wp_send_json_success( wi_builder_panel_build_setup_refresh_payload( $campaign_id, $post_id ) );
				break;
			case 'complete':
				if ( $campaign_id < 1 ) {
					wp_send_json_error( array( 'message' => __( 'No webinar campaign was selected yet.', 'webinar-ignition' ) ), 400 );
				}
				if ( $post_id > 0 && wi_builder_panel_uses_gutenberg_build_path( $campaign_id, $post_id ) ) {
					delete_post_meta( $post_id, '_wi_page_builder_landing_step_done' );
				} elseif ( $post_id > 0 ) {
					delete_post_meta( $post_id, '_wi_page_builder_wizard_build_done' );
				}
				wp_send_json_success( wi_builder_panel_build_setup_refresh_payload( $campaign_id, $post_id ) );
				break;
			default:
				wp_send_json_error( array( 'message' => __( 'Unknown setup step.', 'webinar-ignition' ) ), 400 );
		}
	}
}
add_action( 'wp_ajax_wi_panel_page_builder_setup_back', 'wi_ajax_panel_page_builder_setup_back' );

if ( ! function_exists( 'wi_ajax_panel_page_builder_refresh_setup' ) ) {
	/**
	 * @return void
	 */
	function wi_ajax_panel_page_builder_refresh_setup() {
		check_ajax_referer( 'wi_builder_panel', 'nonce' );
		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( $_POST['campaign_id'] ) : 0;
		$post_id     = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( $post_id > 0 ) {
			$resolved = wi_builder_panel_resolve_campaign_id_from_request( $post_id );
			if ( $resolved > 0 ) {
				$campaign_id = $resolved;
			}
		}
		if ( $campaign_id < 1 || ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => wi_builder_panel_permission_error_message() ), 403 );
		}
		if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => wi_builder_panel_permission_error_message() ), 403 );
		}
		$linked_id = function_exists( 'wi_campaign_linked_registration_page_id' )
			? wi_campaign_linked_registration_page_id( $campaign_id )
			: 0;
		if ( $post_id > 0 && $campaign_id > 0 && 'publish' === get_post_status( $post_id ) ) {
			wi_builder_panel_maybe_link_registration_page( $campaign_id, $post_id );
			$linked_id = wi_campaign_linked_registration_page_id( $campaign_id );
		}
		$fresh     = wi_builder_panel_is_fresh_registration_page_wizard( $campaign_id, $post_id );
		if ( $post_id > 0 && $fresh && 'publish' === get_post_status( $post_id ) ) {
			delete_post_meta( $post_id, '_wi_pending_page_builder_campaign' );
		}
		$phase = wi_builder_panel_resolve_setup_phase( $campaign_id, $post_id );
		if ( 'complete' === $phase && function_exists( 'wi_campaign_page_builder_wizard_complete' )
			&& wi_campaign_page_builder_wizard_complete( $campaign_id )
			&& function_exists( 'wi_mark_page_builder_setup_done' ) ) {
			wi_mark_page_builder_setup_done( $campaign_id );
		}
		wp_send_json_success( wi_builder_panel_build_setup_refresh_payload( $campaign_id, $post_id ) );
	}
}
add_action( 'wp_ajax_wi_panel_page_builder_refresh_setup', 'wi_ajax_panel_page_builder_refresh_setup' );

if ( ! function_exists( 'wi_ajax_panel_page_builder_publish_page' ) ) {
	/**
	 * Publish the wizard page from the panel (Oxygen/Thrive/etc. often have Save only).
	 *
	 * @return void
	 */
	function wi_ajax_panel_page_builder_publish_page() {
		check_ajax_referer( 'wi_builder_panel', 'nonce' );
		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( $_POST['campaign_id'] ) : 0;
		$post_id     = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		wi_builder_panel_ajax_require_panel_access( $post_id );
		if ( $post_id < 1 ) {
			wp_send_json_error( array( 'message' => __( 'No page to publish yet.', 'webinar-ignition' ) ), 400 );
		}
		$resolved = wi_builder_panel_resolve_campaign_id_from_request( $post_id );
		if ( $resolved > 0 ) {
			$campaign_id = $resolved;
		}
		if ( $campaign_id < 1 ) {
			wp_send_json_error( array( 'message' => __( 'No webinar campaign was selected yet.', 'webinar-ignition' ) ), 400 );
		}

		$wizard_cid = (int) get_post_meta( $post_id, '_wi_page_builder_wizard_campaign', true );
		$pending    = (int) get_post_meta( $post_id, '_wi_pending_page_builder_campaign', true );
		$owned      = ( $wizard_cid === $campaign_id ) || ( $pending === $campaign_id );
		if ( ! $owned && function_exists( 'wi_builder_panel_page_attached_to_campaign' ) ) {
			$owned = wi_builder_panel_page_attached_to_campaign( $campaign_id, $post_id );
		}
		if ( ! $owned ) {
			$phase = wi_builder_panel_resolve_setup_phase( $campaign_id, $post_id );
			$owned = ( 'publish' === $phase );
		}
		if ( ! $owned ) {
			wp_send_json_error( array( 'message' => wi_builder_panel_permission_error_message() ), 403 );
		}

		$post = get_post( $post_id );
		if ( ! $post || ! in_array( $post->post_type, array( 'page', 'post' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'No page to publish yet.', 'webinar-ignition' ) ), 400 );
		}

		if ( ! current_user_can( 'publish_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => wi_builder_panel_permission_error_message() ), 403 );
		}

		$status = get_post_status( $post_id );
		if ( in_array( (string) $status, array( 'publish', 'future' ), true ) ) {
			wp_send_json_success( wi_builder_panel_build_setup_refresh_payload( $campaign_id, $post_id ) );
		}
		if ( ! in_array( (string) $status, array( 'draft', 'pending', 'auto-draft', 'private' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Could not publish this page. Check that you can publish pages, then try again.', 'webinar-ignition' ) ), 400 );
		}

		$result = wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'publish',
			),
			true
		);
		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => $result->get_error_message()
						? $result->get_error_message()
						: __( 'Could not publish this page. Check that you can publish pages, then try again.', 'webinar-ignition' ),
				),
				500
			);
		}

		if ( $campaign_id > 0 ) {
			update_post_meta( $post_id, '_wi_page_builder_wizard_campaign', $campaign_id );
			update_post_meta( $post_id, '_wi_pending_page_builder_campaign', $campaign_id );
		}

		wp_send_json_success( wi_builder_panel_build_setup_refresh_payload( $campaign_id, $post_id ) );
	}
}
add_action( 'wp_ajax_wi_panel_page_builder_publish_page', 'wi_ajax_panel_page_builder_publish_page' );

if ( ! function_exists( 'wi_ajax_panel_page_builder_continue' ) ) {
	/**
	 * @return void
	 */
	function wi_ajax_panel_page_builder_continue() {
		check_ajax_referer( 'wi_builder_panel', 'nonce' );
		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( $_POST['campaign_id'] ) : 0;
		$post_id     = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( $campaign_id < 1 || ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => wi_builder_panel_permission_error_message() ), 403 );
		}
		if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => wi_builder_panel_permission_error_message() ), 403 );
		}
		$phase = wi_builder_panel_resolve_setup_phase( $campaign_id, $post_id );
		if ( 'builder' !== $phase && 'build' !== $phase ) {
			wp_send_json_error( array( 'message' => __( 'This step is not ready yet. Please finish the previous step first.', 'webinar-ignition' ), 'setupPhase' => $phase ), 409 );
		}
		if ( $post_id > 0 ) {
			wi_builder_panel_mark_page_shortcodes_unlocked( $post_id );
		}
		if ( $campaign_id > 0 && function_exists( 'wi_mark_page_builder_shortcodes_unlocked' ) ) {
			wi_mark_page_builder_shortcodes_unlocked( $campaign_id );
		}
		wi_builder_panel_maybe_link_registration_page( $campaign_id, $post_id );
		$phase = wi_builder_panel_resolve_setup_phase( $campaign_id, $post_id );
		wp_send_json_success( wi_builder_panel_build_setup_refresh_payload( $campaign_id, $post_id ) );
	}
}
add_action( 'wp_ajax_wi_panel_page_builder_continue', 'wi_ajax_panel_page_builder_continue' );

if ( ! function_exists( 'wi_ajax_panel_page_builder_set_editor_choice' ) ) {
	/**
	 * @return void
	 */
	function wi_ajax_panel_page_builder_set_editor_choice() {
		check_ajax_referer( 'wi_builder_panel', 'nonce' );
		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( $_POST['campaign_id'] ) : 0;
		$post_id     = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$choice      = isset( $_POST['editor_choice'] ) ? sanitize_key( wp_unslash( $_POST['editor_choice'] ) ) : '';
		if ( $campaign_id < 1 || $post_id < 1 || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => wi_builder_panel_permission_error_message() ), 403 );
		}
		if ( ! wi_builder_panel_set_editor_choice( $post_id, $choice ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid editor choice.', 'webinar-ignition' ) ), 400 );
		}
		if ( 'external' === $choice ) {
			$mark_standalone = '1' === (string) get_post_meta( $post_id, '_wi_standalone_registration_wizard', true )
				|| wi_builder_panel_is_standalone_registration_wizard_request( $post_id );
			wi_builder_panel_remember_wizard_campaign( $post_id, $campaign_id, $mark_standalone );
		}
		wp_send_json_success( wi_builder_panel_build_setup_refresh_payload( $campaign_id, $post_id ) );
	}
}
add_action( 'wp_ajax_wi_panel_page_builder_set_editor_choice', 'wi_ajax_panel_page_builder_set_editor_choice' );

if ( ! function_exists( 'wi_ajax_panel_page_builder_build_done' ) ) {
	/**
	 * @return void
	 */
	function wi_ajax_panel_page_builder_build_done() {
		check_ajax_referer( 'wi_builder_panel', 'nonce' );
		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( $_POST['campaign_id'] ) : 0;
		$post_id     = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( $campaign_id < 1 || ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => wi_builder_panel_permission_error_message() ), 403 );
		}
		if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => wi_builder_panel_permission_error_message() ), 403 );
		}
		// The real gate is the page content, not a wizard-progression flag. A page that
		// already carries the WI shortcodes is ready; if the unlock marker was lost
		// (page rebuilt, transient reset, reopened editor) we self-heal instead of blocking.
		$has_surface_sc = ( $post_id > 0 ) && wi_builder_panel_page_has_wizard_surface_shortcodes( $post_id, $campaign_id );
		if ( $post_id > 0 && ! $has_surface_sc ) {
			wp_send_json_error(
				array(
					'message'    => __( 'Add at least one WebinarIgnition shortcode to this page, save, then continue.', 'webinar-ignition' ),
					'setupPhase' => 'build',
				),
				409
			);
		}
		if ( ! wi_builder_panel_page_shortcodes_unlocked( $campaign_id, $post_id ) && $has_surface_sc ) {
			if ( $post_id > 0 ) {
				wi_builder_panel_mark_page_shortcodes_unlocked( $post_id );
			}
			if ( $campaign_id > 0 && function_exists( 'wi_mark_page_builder_shortcodes_unlocked' ) ) {
				wi_mark_page_builder_shortcodes_unlocked( $campaign_id );
			}
		}
		if ( $post_id > 0 ) {
			wi_builder_panel_mark_page_build_done( $post_id );
		}
		if ( $campaign_id > 0 && function_exists( 'wi_mark_page_builder_build_done' ) ) {
			wi_mark_page_builder_build_done( $campaign_id );
		}
		wi_builder_panel_maybe_link_registration_page( $campaign_id, $post_id );
		$phase = wi_builder_panel_resolve_setup_phase( $campaign_id, $post_id );
		if ( 'complete' === $phase && function_exists( 'wi_campaign_page_builder_wizard_complete' )
			&& wi_campaign_page_builder_wizard_complete( $campaign_id )
			&& function_exists( 'wi_mark_page_builder_setup_done' ) ) {
			wi_mark_page_builder_setup_done( $campaign_id );
		}
		wp_send_json_success( wi_builder_panel_build_setup_refresh_payload( $campaign_id, $post_id ) );
	}
}
add_action( 'wp_ajax_wi_panel_page_builder_build_done', 'wi_ajax_panel_page_builder_build_done' );

if ( ! function_exists( 'wi_ajax_panel_page_builder_apply_landing_template' ) ) {
	/**
	 * @return void
	 */
	function wi_ajax_panel_page_builder_apply_landing_template() {
		check_ajax_referer( 'wi_builder_panel', 'nonce' );
		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( $_POST['campaign_id'] ) : 0;
		$post_id     = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( $campaign_id < 1 || $post_id < 1 || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => wi_builder_panel_permission_error_message() ), 403 );
		}
		wi_builder_panel_store_pre_landing_template( $post_id );
		if ( function_exists( 'webinarignition_create_registration_template' ) ) {
			webinarignition_create_registration_template();
		}
		if ( function_exists( 'webinarignition_set_registration_page_template' ) ) {
			webinarignition_set_registration_page_template( $post_id );
		} elseif ( function_exists( 'webinarignition_get_registration_template_name' ) ) {
			update_post_meta( $post_id, '_wp_page_template', webinarignition_get_registration_template_name() );
		}
		// #A1128 P4: chrome fallback if Blocksy drops the template slug after save.
		update_post_meta( $post_id, '_wi_landing_chrome_on', '1' );
		clean_post_cache( $post_id );
		wp_send_json_success( wi_builder_panel_build_setup_refresh_payload( $campaign_id, $post_id ) );
	}
}
add_action( 'wp_ajax_wi_panel_page_builder_apply_landing_template', 'wi_ajax_panel_page_builder_apply_landing_template' );

if ( ! function_exists( 'wi_ajax_panel_page_builder_clear_landing_template' ) ) {
	/**
	 * @return void
	 */
	function wi_ajax_panel_page_builder_clear_landing_template() {
		check_ajax_referer( 'wi_builder_panel', 'nonce' );
		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( $_POST['campaign_id'] ) : 0;
		$post_id     = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( $campaign_id < 1 || $post_id < 1 || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => wi_builder_panel_permission_error_message() ), 403 );
		}
		wi_builder_panel_restore_pre_landing_template( $post_id );
		delete_post_meta( $post_id, '_wi_landing_chrome_on' );
		clean_post_cache( $post_id );
		wp_send_json_success( wi_builder_panel_build_setup_refresh_payload( $campaign_id, $post_id ) );
	}
}
add_action( 'wp_ajax_wi_panel_page_builder_clear_landing_template', 'wi_ajax_panel_page_builder_clear_landing_template' );

if ( ! function_exists( 'wi_ajax_panel_page_builder_landing_skip' ) ) {
	/**
	 * @return void
	 */
	function wi_ajax_panel_page_builder_landing_skip() {
		check_ajax_referer( 'wi_builder_panel', 'nonce' );
		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( $_POST['campaign_id'] ) : 0;
		$post_id     = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( $campaign_id < 1 || $post_id < 1 || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => wi_builder_panel_permission_error_message() ), 403 );
		}
		wi_builder_panel_mark_landing_step_done( $post_id );
		wp_send_json_success( wi_builder_panel_build_setup_refresh_payload( $campaign_id, $post_id ) );
	}
}
add_action( 'wp_ajax_wi_panel_page_builder_landing_skip', 'wi_ajax_panel_page_builder_landing_skip' );

if ( ! function_exists( 'wi_ajax_panel_page_builder_skip_wizard' ) ) {
	/**
	 * @return void
	 */
	function wi_ajax_panel_page_builder_skip_wizard() {
		check_ajax_referer( 'wi_builder_panel', 'nonce' );
		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( $_POST['campaign_id'] ) : 0;
		$post_id     = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( $campaign_id < 1 || ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => wi_builder_panel_permission_error_message() ), 403 );
		}
		if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => wi_builder_panel_permission_error_message() ), 403 );
		}
		wi_builder_panel_mark_wizard_skipped( $campaign_id, $post_id );
		wp_send_json_success(
			array(
				'panelMode'   => 'shortcodes',
				'campaignId'  => $campaign_id,
				'regPackages' => wi_builder_panel_bulk_packages( 'registration', $campaign_id ),
				'tyPackages'  => wi_builder_panel_bulk_packages( 'thankyou', $campaign_id ),
			)
		);
	}
}
add_action( 'wp_ajax_wi_panel_page_builder_skip_wizard', 'wi_ajax_panel_page_builder_skip_wizard' );

if ( ! function_exists( 'wi_builder_panel_render_footer_shell' ) ) {
	/**
	 * @return void
	 */
	function wi_builder_panel_render_footer_shell() {
		static $printed = false;
		if ( $printed ) {
			return;
		}
		if ( ! wi_builder_panel_should_enqueue() ) {
			return;
		}
		$printed = true;
		$post_id = wi_builder_panel_resolve_request_post_id();
		$expanded = wi_builder_panel_should_start_expanded( $post_id );
		$wi_surface = wi_builder_panel_post_is_wi_editor_surface( $post_id );
		$class    = 'wi-builder-panel-root ' . ( $expanded ? 'is-open' : 'is-collapsed' );
		if ( $wi_surface ) {
			$class .= ' is-wi-editor-surface';
		}
		echo '<div id="wi-builder-panel-root" class="' . esc_attr( $class ) . '" aria-live="polite"></div>';
	}
}
add_action( 'admin_footer', 'wi_builder_panel_render_footer_shell' );
// Late fallback for builders (Oxygen, WPBakery, some Thrive versions) that keep the admin
// footer scripts pass but not admin_footer; the static guard prevents a duplicate root div.
add_action( 'admin_print_footer_scripts', 'wi_builder_panel_render_footer_shell', 99 );
