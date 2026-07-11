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
					'preview'        => __( 'Live preview', 'webinar-ignition' ),
					'surfaceLockedInfo' => __( 'To change the page type, remove all shortcodes of the other type.', 'webinar-ignition' ),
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
					'setupProgress'   => __( 'Step %1$s of %2$s', 'webinar-ignition' ),
					'setupWebinarTitle' => __( 'Step 1: Choose your webinar', 'webinar-ignition' ),
					'setupWebinarBody'  => __( 'Select which webinar this registration page is for. Shortcodes will use this webinar ID.', 'webinar-ignition' ),
					'setupWebinarPickBtn' => __( 'Continue with this webinar', 'webinar-ignition' ),
					'setupWebinarSelectPlaceholder' => __( 'Select a webinar…', 'webinar-ignition' ),
					'setupWebinarEmpty' => __( 'No webinars found. Create a webinar first.', 'webinar-ignition' ),
					'setupWebinarCreateBtn' => __( 'Create a new webinar', 'webinar-ignition' ),
					'setupPageTitle'  => __( 'Step 2: Create your page', 'webinar-ignition' ),
					'setupPageBody'   => __( 'Add a page title and click Save draft. You will publish after adding registration shortcodes.', 'webinar-ignition' ),
					'setupSavedDraft' => __( 'I saved draft — continue', 'webinar-ignition' ),
					'setupStep1Title' => __( 'Step 3: Open your page builder', 'webinar-ignition' ),
					'setupStep1Body'  => __( 'On this page, click the page builder button you already use (for example Edit with Elementor). The WI panel stays on the right — click Continue there when you are ready for shortcodes.', 'webinar-ignition' ),
					'setupStep2Body'  => __( 'When you are in your page builder, click Continue here to show shortcodes you can copy and paste.', 'webinar-ignition' ),
					'setupBuildTitle' => __( 'Step 4: Build your registration page', 'webinar-ignition' ),
					'setupBuildBody'  => __( 'Copy the shortcodes below into your page builder. Add video, registration, and footer blocks. Fill in content and style the page until it looks right.', 'webinar-ignition' ),
					'setupBuildDoneBtn' => __( 'I finished building — continue', 'webinar-ignition' ),
					'setupPublishTitle' => __( 'Step 5: Publish your registration page', 'webinar-ignition' ),
					'setupPublishBody'  => __( 'Publish this page so visitors can register. Without a published registration page your webinar cannot accept sign-ups.', 'webinar-ignition' ),
					'setupOpenNewPage'  => __( 'Add new page', 'webinar-ignition' ),
					'setupOpenEditPage' => __( 'Open page to publish', 'webinar-ignition' ),
					'setupRefresh'      => __( 'I published — continue', 'webinar-ignition' ),
					'setupDashboardBtn' => __( 'Open webinar dashboard', 'webinar-ignition' ),
					'setupBackBtn'    => __( 'Back', 'webinar-ignition' ),
					'setupContinue'   => __( 'Continue', 'webinar-ignition' ),
					'setupSkipWizard' => __( 'Skip wizard — show shortcodes only', 'webinar-ignition' ),
					'setupCompleteTitle' => __( 'Your registration page is ready', 'webinar-ignition' ),
					'setupCompleteBody'  => __( 'Preview your page, attach it to the webinar on that preview, then open webinar settings.', 'webinar-ignition' ),
					'setupViewPage'   => __( 'View published page', 'webinar-ignition' ),
					'setupOpenRegPage' => __( 'Check registration page', 'webinar-ignition' ),
					'setupAttachRegPage' => __( 'Attach page to webinar', 'webinar-ignition' ),
					'setupAttachRegPageHint' => __( 'On the preview, use the WebinarIgnition box: Link to campaign, or Link and set as default. You choose which option fits.', 'webinar-ignition' ),
					'setupOpenSettings' => __( 'Open webinar settings', 'webinar-ignition' ),
					'setupWizardClosed' => __( 'Wizard completed — nice work! Your custom registration page is ready.', 'webinar-ignition' ),
					'setupWizardClosing' => __( 'Finish the steps above to complete the wizard.', 'webinar-ignition' ),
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
					'hint'       => __( 'After registration — lead placeholders on thank-you only', 'webinar-ignition' ),
					'shortcodes' => '[wi_webinar_block id="' . $id . '" block="global_webinar_title"]' . "\n"
						. '[wi_webinar_block id="' . $id . '" block="global_host_name"]' . "\n"
						. '[wi_webinar_block id="' . $id . '" block="global_lead_name"]' . "\n"
						. '[wi_webinar_block id="' . $id . '" block="global_lead_email"]',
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
				'hint'       => __( 'Full opt-in section (form + dates)', 'webinar-ignition' ),
				'shortcodes' => '[wi_webinar_block id="' . $id . '" block="reg_optin_section" background_color="transparent" readonly="false"]',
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
			$title = substr( $title, 0, max( 1, $room - 1 ) ) . '…';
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
		foreach ( wi_builder_panel_collect_post_campaign_ids( $post_id ) as $cid ) {
			if ( wi_builder_panel_page_attached_to_campaign( $cid, $post_id ) ) {
				return true;
			}
		}
		$effective = wi_builder_panel_resolve_effective_setup_campaign_id( $campaign_id, $post_id );
		return $effective > 0 && wi_builder_panel_page_attached_to_campaign( $effective, $post_id );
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
			$blob = (string) $blob;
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
			if ( (int) get_post_meta( $post_id, '_wi_pending_page_builder_campaign', true ) > 0 ) {
				return true;
			}
			if ( '1' === (string) get_post_meta( $post_id, '_wi_standalone_registration_wizard', true ) ) {
				return true;
			}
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
		$post_id = absint( $post_id );
		if ( $post_id > 0 ) {
			update_post_meta( $post_id, '_wi_page_builder_wizard_skipped', '1' );
		}
		$campaign_id = absint( $campaign_id );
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
			$pending = (int) get_post_meta( $post_id, '_wi_pending_page_builder_campaign', true );
			if ( $pending > 0 ) {
				return $pending;
			}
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

if ( ! function_exists( 'wi_builder_panel_resolve_setup_phase' ) ) {
	/**
	 * @param int $campaign_id Campaign id.
	 * @param int $post_id     Editor page id.
	 * @return string page|builder|build|publish|complete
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
			return 'shortcodes';
		}
		$active_id = $post_id > 0 ? $post_id : $linked_id;
		if ( wi_builder_panel_page_shortcodes_unlocked( $campaign_id, $active_id ) ) {
			$phase = wi_builder_panel_resolve_setup_phase( $campaign_id, $post_id );
			if ( in_array( $phase, array( 'build', 'publish', 'complete' ), true ) ) {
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
		return wi_builder_panel_page_attached_to_campaign( $campaign_id, $active_id );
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
		return array(
			'setupPhase'     => $phase,
			'panelMode'      => wi_builder_panel_resolve_panel_mode( $campaign_id, $post_id ),
			'linkedPageId'   => $linked_id,
			'linkedEditUrl'  => $linked_id > 0 ? get_edit_post_link( $linked_id, 'raw' ) : '',
			'needsPublish'   => ( 'publish' === $phase ) ? 1 : 0,
			'needsBuild'     => ( 'build' === $phase ) ? 1 : 0,
			'wizardComplete' => $wizard_complete ? 1 : 0,
			'pageAttached'   => wi_builder_panel_page_attached_for_setup( $campaign_id, $active_id ) ? 1 : 0,
			'campaignId'     => $campaign_id,
			'dashboardUrl'   => function_exists( 'wi_dashboard_setup_checklist_url' )
				? wi_dashboard_setup_checklist_url( $campaign_id )
				: admin_url( 'admin.php?page=webinarignition-dashboard&id=' . $campaign_id ),
			'viewPageUrl'    => $active_id > 0 ? get_permalink( $active_id ) : '',
		);
	}
}

if ( ! function_exists( 'wi_builder_panel_should_enqueue' ) ) {
	/**
	 * @return bool
	 */
	function wi_builder_panel_should_enqueue() {
		if ( ! is_admin() || ! current_user_can( 'edit_posts' ) ) {
			return false;
		}
		if ( isset( $_GET['action'] ) && 'elementor' === sanitize_key( wp_unslash( $_GET['action'] ) ) ) {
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
		if ( ! wi_builder_panel_should_enqueue() ) {
			return;
		}
		$post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
		if ( $post_id < 1 && isset( $_GET['post_ID'] ) ) {
			$post_id = absint( wp_unslash( $_GET['post_ID'] ) );
		}
		$primary_surface = $post_id > 0 ? wi_builder_panel_sync_primary_surface_lock( $post_id ) : '';
		$standalone_wizard = wi_builder_panel_is_standalone_registration_wizard_request( $post_id );
		$intentional_flow  = wi_builder_panel_is_intentional_registration_flow( $post_id );
		$start_expanded    = wi_builder_panel_should_start_expanded( $post_id );
		$wi_editor_surface = wi_builder_panel_post_is_wi_editor_surface( $post_id );
		$campaign_id     = wi_builder_panel_resolve_campaign_id_from_request( $post_id );
		$campaigns       = wi_builder_panel_get_campaign_choices();
		$page_builder_campaigns = wi_builder_panel_get_page_builder_campaign_choices();
		if ( $intentional_flow && $campaign_id < 1 && ! $standalone_wizard && ! empty( $campaigns[0]['id'] ) ) {
			$campaign_id = (int) $campaigns[0]['id'];
		}
		if ( ! $start_expanded ) {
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
			defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1.0'
		);
		wp_enqueue_script(
			'wi-builder-panel',
			WEBINARIGNITION_URL . 'assets/wi-builder-panel.js',
			array(),
			defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1.0',
			true
		);
		wp_localize_script(
			'wi-builder-panel',
			'wiBuilderPanel',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( 'wi_builder_panel' ),
				'postId'         => $post_id,
				'campaignId'     => $campaign_id,
				'primarySurface' => in_array( $primary_surface, array( 'reg', 'ty' ), true ) ? $primary_surface : '',
				'hasBuilder'     => wi_site_has_third_party_page_builder() ? 1 : 0,
				'panelMode'      => $panel_mode,
				'setupPhase'     => $setup_phase,
				'pageChoices'    => wi_builder_panel_get_page_choices(),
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
				'panelStartCollapsed' => $start_expanded ? 0 : 1,
				'isWiEditorSurface' => $wi_editor_surface ? 1 : 0,
				'needsWebinarPick' => $needs_webinar_pick ? 1 : 0,
				'pageBuilderCampaigns' => $page_builder_campaigns,
				'createWebinarUrl' => admin_url( 'admin.php?page=webinarignition-dashboard&create' ),
				'campaigns'      => $campaigns,
				'regPackages'    => wi_builder_panel_bulk_packages( 'registration', $campaign_id ),
				'tyPackages'     => wi_builder_panel_bulk_packages( 'thankyou', $campaign_id ),
				'i18n'           => wi_builder_panel_get_i18n_strings(),
			)
		);
	}
}
add_action( 'admin_enqueue_scripts', 'wi_builder_panel_enqueue_assets' );
add_action( 'enqueue_block_editor_assets', 'wi_builder_panel_enqueue_assets' );
add_action( 'elementor/editor/before_enqueue_scripts', 'wi_builder_panel_enqueue_assets' );
add_action( 'elementor/editor/footer', 'wi_builder_panel_render_footer_shell' );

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
			update_post_meta( $post_id, '_wi_pending_page_builder_campaign', $campaign_id );
			if ( wi_builder_panel_is_standalone_registration_wizard_request( 0 ) ) {
				update_post_meta( $post_id, '_wi_standalone_registration_wizard', '1' );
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
		if ( function_exists( 'wi_link_registration_page_to_campaign' ) ) {
			wi_link_registration_page_to_campaign( $campaign_id, $page_id );
		}
		delete_post_meta( $page_id, '_wi_pending_page_builder_campaign' );
		$phase = wi_builder_panel_resolve_setup_phase( $campaign_id, $page_id );
		wp_send_json_success(
			array(
				'setupPhase'    => $phase,
				'linkedPageId'  => $page_id,
				'linkedEditUrl' => get_edit_post_link( $page_id, 'raw' ),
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
			update_post_meta( $post_id, '_wi_pending_page_builder_campaign', $campaign_id );
			update_post_meta( $post_id, '_wi_standalone_registration_wizard', '1' );
		}
		$suggested_page_title = function_exists( 'wi_builder_panel_suggested_page_title' )
			? wi_builder_panel_suggested_page_title( $campaign_id )
			: '';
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
				wp_send_json_success(
					array(
						'setupPhase'   => 'page',
						'panelMode'    => 'setup',
						'needsBuild'   => 0,
						'needsPublish' => 0,
					)
				);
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
			case 'publish':
				if ( $campaign_id < 1 ) {
					wp_send_json_error( array( 'message' => __( 'No webinar campaign was selected yet.', 'webinar-ignition' ) ), 400 );
				}
				if ( $post_id > 0 && wi_builder_panel_is_fresh_registration_page_wizard( $campaign_id, $post_id ) ) {
					delete_post_meta( $post_id, '_wi_page_builder_wizard_build_done' );
				} elseif ( $campaign_id > 0 && function_exists( 'wi_clear_page_builder_build_done' ) ) {
					wi_clear_page_builder_build_done( $campaign_id );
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
		$fresh     = wi_builder_panel_is_fresh_registration_page_wizard( $campaign_id, $post_id );
		if ( $post_id > 0 && $fresh && 'publish' === get_post_status( $post_id ) ) {
			delete_post_meta( $post_id, '_wi_pending_page_builder_campaign' );
		}
		$wizard_complete = wi_builder_panel_resolve_wizard_complete_flag( $campaign_id, $post_id );
		if ( $wizard_complete && function_exists( 'wi_mark_page_builder_setup_done' ) && ! wi_builder_panel_is_fresh_registration_page_wizard( $campaign_id, $post_id ) ) {
			wi_mark_page_builder_setup_done( $campaign_id );
		}
		wp_send_json_success( wi_builder_panel_build_setup_refresh_payload( $campaign_id, $post_id ) );
	}
}
add_action( 'wp_ajax_wi_panel_page_builder_refresh_setup', 'wi_ajax_panel_page_builder_refresh_setup' );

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
		if ( 'builder' !== $phase ) {
			wp_send_json_error( array( 'message' => __( 'This step is not ready yet. Please finish the previous step first.', 'webinar-ignition' ), 'setupPhase' => $phase ), 409 );
		}
		if ( wi_builder_panel_is_fresh_registration_page_wizard( $campaign_id, $post_id ) && $post_id > 0 ) {
			wi_builder_panel_mark_page_shortcodes_unlocked( $post_id );
		} elseif ( function_exists( 'wi_mark_page_builder_shortcodes_unlocked' ) ) {
			wi_mark_page_builder_shortcodes_unlocked( $campaign_id );
		}
		$wizard_complete = wi_builder_panel_resolve_wizard_complete_flag( $campaign_id, $post_id );
		if ( wi_builder_panel_is_fresh_registration_page_wizard( $campaign_id, $post_id ) && $post_id > 0 ) {
			$wizard_complete = false;
		}
		$phase           = wi_builder_panel_resolve_setup_phase( $campaign_id, $post_id );
		wp_send_json_success(
			array(
				'panelMode'      => wi_builder_panel_resolve_panel_mode( $campaign_id, $post_id ),
				'setupPhase'     => $phase,
				'linked'         => $post_id > 0,
				'needsPublish'   => ( 'publish' === $phase ) ? 1 : 0,
				'needsBuild'     => ( 'build' === $phase ) ? 1 : 0,
				'wizardComplete' => $wizard_complete ? 1 : 0,
				'dashboardUrl'   => function_exists( 'wi_dashboard_setup_checklist_url' )
					? wi_dashboard_setup_checklist_url( $campaign_id )
					: admin_url( 'admin.php?page=webinarignition-dashboard&id=' . $campaign_id ),
				'regPackages'    => wi_builder_panel_bulk_packages( 'registration', $campaign_id ),
				'tyPackages'     => wi_builder_panel_bulk_packages( 'thankyou', $campaign_id ),
				'viewPageUrl'    => $post_id > 0 ? get_permalink( $post_id ) : '',
			)
		);
	}
}
add_action( 'wp_ajax_wi_panel_page_builder_continue', 'wi_ajax_panel_page_builder_continue' );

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
		if ( ! wi_builder_panel_page_shortcodes_unlocked( $campaign_id, $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Shortcodes have not been unlocked for this step yet.', 'webinar-ignition' ) ), 409 );
		}
		if ( wi_builder_panel_is_fresh_registration_page_wizard( $campaign_id, $post_id ) && $post_id > 0 ) {
			wi_builder_panel_mark_page_build_done( $post_id );
		} elseif ( function_exists( 'wi_mark_page_builder_build_done' ) ) {
			wi_mark_page_builder_build_done( $campaign_id );
		}
		$phase           = wi_builder_panel_resolve_setup_phase( $campaign_id, $post_id );
		$wizard_complete = wi_builder_panel_resolve_wizard_complete_flag( $campaign_id, $post_id );
		if ( $wizard_complete && function_exists( 'wi_mark_page_builder_setup_done' ) ) {
			wi_mark_page_builder_setup_done( $campaign_id );
		}
		$active_id = $post_id > 0 ? $post_id : 0;
		wp_send_json_success(
			array(
				'setupPhase'     => $phase,
				'panelMode'      => wi_builder_panel_resolve_panel_mode( $campaign_id, $post_id ),
				'needsPublish'   => ( 'publish' === $phase ) ? 1 : 0,
				'needsBuild'     => ( 'build' === $phase ) ? 1 : 0,
				'wizardComplete' => $wizard_complete ? 1 : 0,
				'pageAttached'   => wi_builder_panel_page_attached_for_setup( $campaign_id, $active_id ) ? 1 : 0,
				'campaignId'     => wi_builder_panel_resolve_effective_setup_campaign_id( $campaign_id, $post_id ),
				'dashboardUrl'   => function_exists( 'wi_dashboard_setup_checklist_url' )
					? wi_dashboard_setup_checklist_url( $campaign_id )
					: admin_url( 'admin.php?page=webinarignition-dashboard&id=' . $campaign_id ),
				'viewPageUrl'    => $post_id > 0 ? get_permalink( $post_id ) : '',
			)
		);
	}
}
add_action( 'wp_ajax_wi_panel_page_builder_build_done', 'wi_ajax_panel_page_builder_build_done' );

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
		if ( ! wi_builder_panel_should_enqueue() ) {
			return;
		}
		$post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
		if ( $post_id < 1 && isset( $_GET['post_ID'] ) ) {
			$post_id = absint( wp_unslash( $_GET['post_ID'] ) );
		}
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
