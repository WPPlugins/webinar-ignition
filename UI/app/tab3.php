<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 
?>
<div class="tabber wi-tab-register" id="tab3" style="display: none;">

	<?php if ( function_exists( 'wi_ar_webhook_test_notice_html' ) ) { wi_ar_webhook_test_notice_html( $webinar_data ); } ?>

	<div class="titleBar">

		<div class="titleBarText">
			<h2><?php esc_html_e( 'Landing Page Settings:', 'webinar-ignition' ); ?></h2>
			<p><?php esc_html_e( 'Here you can edit & manage your webinar registration page...', 'webinar-ignition' ); ?></p>
		</div>

		<?php
		// #A1224: resolve the same default registration page as the setup checklist (custom_registration_page / GB pages),
		// not just the legacy postID, so the preview opens the page the host actually attached.
		// #A1386: a plain HC campaign keeps the landing page edited right here — see wi_admin_registration_preview_page_id().
		$reg_preview_page_id = function_exists( 'wi_admin_registration_preview_page_id' )
			? wi_admin_registration_preview_page_id( (int) $webinar_data->id, $webinar_data, (int) $data->postID )
			: (int) $data->postID;
		if ( $reg_preview_page_id <= 0 ) {
			$reg_preview_page_id = (int) $data->postID;
		}
		$registration_preview_url = wi_admin_safe_preview_url( $reg_preview_page_id, array( 'preview' => 'true' ) );
		?>

		<div class="launchConsole">
			<a
					href="<?php echo esc_url( $registration_preview_url ); ?>"
					target="_blank"
					data-default-href="<?php echo esc_url( $registration_preview_url ); ?>"
					class="custom_registration_page-webinarPreviewLinkDefaultHolder-1"
			>
				<i class="icon-external-link-sign"></i>
				<?php esc_html_e( 'Preview Registration Page', 'webinar-ignition' ); ?>
			</a>
		</div>

		<br clear="all"/>

		<?php 
		$input_get = array(
			'id' => isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : null
		);
		$wi_tab3_defaults = array(
			'lp_banner_bg_style'   => 'show',
			'lp_banner_bg_color'   => '#FFFFFF',
			'lp_banner_bg_repeater' => '',
			'lp_banner_image'      => '',
			'lp_background_color'  => '#DDDDDD',
			'lp_background_image'  => '',
			'lp_metashare_title'   => '',
			'lp_metashare_desc'    => '',
			'ty_share_image'       => '',
			'lp_main_headline'     => '',
			'lp_sales_headline'       => '',
			'lp_sales_headline_color' => '#0496AC',
			'lp_sales_copy'           => '',
			'lp_optin_headline'       => '',
			'lp_webinar_subheadline'  => '',
			'lp_webinar_host_block'   => 'show',
			'lp_host_image'           => '',
			'lp_host_info'            => '',
		);
		foreach ( $wi_tab3_defaults as $wi_tab3_key => $wi_tab3_default ) {
			if ( ! isset( $webinar_data->{$wi_tab3_key} ) ) {
				$webinar_data->{$wi_tab3_key} = $wi_tab3_default;
			}
		}
		
		// GB: registration pages are edited in WordPress — hide HC Bootstrap LP design/copy accordions.
		// Gate via wi_settings_is_hidden() so the "Show all settings" reveal control re-shows them.
		$webinar_id                           = absint( $input_get['id'] );
		$wi_hide_legacy_registration_settings = function_exists( 'wi_settings_is_hidden' ) ? wi_settings_is_hidden( $webinar_id ) : ( function_exists( 'wi_is_gb' ) && wi_is_gb( $webinar_id ) );
		?>

	</div>

	<?php
	// Evergreen Check
	if ( webinarignition_is_auto( $webinar_data ) ) {
		// Evergreen
		webinarignition_display_edit_toggle(
			'calendar',
			esc_html__( 'Auto Webinar Dates & Times', 'webinar-ignition' ),
			'we_edit_lp_auto_dates',
			esc_html__( 'Select the dates & times for the auto webinar...', 'webinar-ignition' )
		);
		?>
		<div id="we_edit_lp_auto_dates" class="we_edit_area">
			<?php
			webinarignition_display_option(
				$input_get['id'],
				$webinar_data->lp_schedule_type,
				esc_html__( 'Webinar Schedule Type', 'webinar-ignition' ),
				'lp_schedule_type',
				esc_html__( 'Choose if you want to customize the dates and times when your webinar will be available, or choose a fixed date and time.', 'webinar-ignition' ),
				esc_html__( 'Customized', 'webinar-ignition' ) . ' [customized],' . esc_html__( 'Fixed', 'webinar-ignition' ) . ' [fixed], ' . esc_html__( 'Delayed', 'webinar-ignition' ) . ' [delayed]'
			);
			?>
			<div class="lp_schedule_type" id="lp_schedule_type_customized">
				<?php
				// dates
				webinarignition_display_option(
					$input_get['id'], $webinar_data->auto_today,
					esc_html__( 'Today - Instant Access', 'webinar-ignition' ),
					'auto_today',
					esc_html__( 'You can allow people to watch the replay right away...', 'webinar-ignition' ),
					esc_html__( 'enabled', 'webinar-ignition' ) . ' [yes],' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [no]'
				);

				webinarignition_display_field(
					$input_get['id'],
					$webinar_data->auto_day_offset,
					esc_html__( 'Delay available registration date by', 'webinar-ignition' ),
					'auto_day_offset',
					esc_html__( 'Specify the number of days to postpone the first available registration date. During this period, the Registration page will remain accessible, but the options in the date dropdown will adjust according to your specified delay.', 'webinar-ignition' ),
					esc_html__( 'Example: 3 (Defaults to 0)', 'webinar-ignition' )
				);

				webinarignition_display_field(
					$input_get['id'],
					$webinar_data->auto_day_limit,
					esc_html__( 'Limit number of available dates', 'webinar-ignition' ),
					'auto_day_limit',
					esc_html__( 'Specify how many days with time slots should be available. The default value is 7, the maximum value is also 7.', 'webinar-ignition' ),
					esc_html__( 'Example: 5 (Defaults to 7)', 'webinar-ignition' )
				);

				webinarignition_display_option(
					$input_get['id'],
					$webinar_data->auto_monday,
					esc_html__( 'Monday', 'webinar-ignition' ),
					'auto_monday',
					esc_html__( 'You can choose to show this day as a possible day for the webinar, it will select the next possible occurrence within the week...', 'webinar-ignition' ),
					esc_html__( 'enabled', 'webinar-ignition' ) . ' [yes],' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [no]'
				);

				webinarignition_display_option(
					$input_get['id'],
					$webinar_data->auto_tuesday,
					esc_html__( 'Tuesday', 'webinar-ignition' ),
					'auto_tuesday',
					esc_html__( 'You can choose to show this day as a possible day for the webinar, it will select the next possible occurrence within the week...', 'webinar-ignition' ),
					esc_html__( 'enabled', 'webinar-ignition' ) . ' [yes],' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [no]'
				);

				webinarignition_display_option(
					$input_get['id'],
					$webinar_data->auto_wednesday,
					esc_html__( 'Wednesday', 'webinar-ignition' ),
					'auto_wednesday',
					esc_html__( 'You can choose to show this day as a possible day for the webinar, it will select the next possible occurrence within the week...', 'webinar-ignition' ),
					esc_html__( 'enabled', 'webinar-ignition' ) . ' [yes],' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [no]'
				);
				webinarignition_display_option(
					$input_get['id'],
					$webinar_data->auto_thursday,
					esc_html__( 'Thursday', 'webinar-ignition' ),
					'auto_thursday',
					esc_html__( 'You can choose to show this day as a possible day for the webinar, it will select the next possible occurrence within the week...', 'webinar-ignition' ),
					esc_html__( 'enabled', 'webinar-ignition' ) . ' [yes],' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [no]'
				);
				webinarignition_display_option(
					$input_get['id'],
					$webinar_data->auto_friday,
					esc_html__( 'Friday', 'webinar-ignition' ),
					'auto_friday',
					esc_html__( 'You can choose to show this day as a possible day for the webinar, it will select the next possible occurrence within the week...', 'webinar-ignition' ),
					esc_html__( 'enabled', 'webinar-ignition' ) . ' [yes],' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [no]'
				);
				webinarignition_display_option(
					$input_get['id'],
					$webinar_data->auto_saturday,
					esc_html__( 'Saturday', 'webinar-ignition' ),
					'auto_saturday',
					esc_html__( 'You can choose to show this day as a possible day for the webinar, it will select the next possible occurrence within the week...', 'webinar-ignition' ),
					esc_html__( 'enabled', 'webinar-ignition' ) . ' [yes],' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [no]'
				);
				webinarignition_display_option(
					$input_get['id'],
					$webinar_data->auto_sunday,
					esc_html__( 'Sunday', 'webinar-ignition' ),
					'auto_sunday',
					esc_html__( 'You can choose to show this day as a possible day for the webinar, it will select the next possible occurrence within the week...', 'webinar-ignition' ),
					esc_html__( 'enabled', 'webinar-ignition' ) . ' [yes],' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [no]'
				);
				webinarignition_display_field(
					$input_get['id'],
					$webinar_data->auto_blacklisted_dates,
					esc_html__( 'Blacklist Dates', 'webinar-ignition' ),
					'auto_blacklisted_dates',
					__( 'Here you can hide certain dates or holidays...<br><br><b>The format must be Y-M-D and seperated by a comma and space.<br><br>IE: 2013-12-25, 2013-01-01</b>', 'webinar-ignition' ),
					''
				);

				$is_multiple_auto_time_enabled = WebinarignitionPowerups::webinarignition_is_multiple_auto_time_enabled( $webinar_data );

				// times below
				webinarignition_display_time_auto(
					$input_get['id'],
					isset($webinar_data->auto_time_1) ? $webinar_data->auto_time_1 : '',
					! isset( $webinar_data->auto_weekdays_1 ) ? false : $webinar_data->auto_weekdays_1,
					esc_html__( 'Webinar Time #1', 'webinar-ignition' ),
					'auto_time_1',
					'auto_weekdays_1',
					esc_html__( 'Select Webinar available time', 'webinar-ignition' ),
					false,
					$webinar_data
				);
				webinarignition_display_time_auto(
					$input_get['id'],
					isset($webinar_data->auto_time_2) ? $webinar_data->auto_time_2 : '',
					! isset( $webinar_data->auto_weekdays_2 ) ? false : $webinar_data->auto_weekdays_2,
					esc_html__( 'Webinar Time #2', 'webinar-ignition' ),
					'auto_time_2',
					'auto_weekdays_2',
					esc_html__( 'Select Webinar available time', 'webinar-ignition' ),
					false,
					$webinar_data
				);
				webinarignition_display_time_auto(
					$input_get['id'],
					isset($webinar_data->auto_time_3) ? $webinar_data->auto_time_3 : '',
					! isset( $webinar_data->auto_weekdays_3 ) ? false : $webinar_data->auto_weekdays_3,
					esc_html__( 'Webinar Time #3', 'webinar-ignition' ),
					'auto_time_3',
					'auto_weekdays_3',
					esc_html__( 'Select Webinar available time', 'webinar-ignition' ),
					false,
					$webinar_data
				);

				if ( $is_multiple_auto_time_enabled ) {
					?>
					<div id="additional_auto_time_template" style="display: none;">
						<div class="additional_auto_time_item">
							<?php
							webinarignition_display_time_auto(
								$input_get['id'], '', false,
								/* translators: %s: Placeholder for the webinar time number */
								sprintf( esc_html__( 'Webinar Time #%s', 'webinar-ignition' ), '<span class="index_holder"></span>' ),
								'multiple__auto_time',
								'multiple__auto_weekdays',
								esc_html__( 'Select Webinar available time', 'webinar-ignition' ),
								true
							);
							?>

							<button type="button" class="blue-btn btn deleteAutoTime" style="color:#FFF;float:none;">
								<i class="icon-remove"></i>
							</button>
						</div>
					</div>
					<?php
				}//end if
				?>
				<div id="additional_auto_time_container"<?php echo $is_multiple_auto_time_enabled ? '' : ' style="display:none;"'; ?>>
					<?php
					if ( ! empty( $webinar_data->multiple__auto_time ) ) {
						$multiple__auto_weekdays = ! empty( $webinar_data->multiple__auto_weekdays ) ? $webinar_data->multiple__auto_weekdays : false;

						foreach ( $webinar_data->multiple__auto_time as $index => $item ) {
							$num = $index + 4;
							$num_id = $index + 1;
							$weekdays_selected = $multiple__auto_weekdays;

							if ( false !== $multiple__auto_weekdays ) {
								$weekdays_selected = ! empty( $multiple__auto_weekdays[ $index ] ) ? $multiple__auto_weekdays[ $index ] : array();
							}
							?>
							<div class="additional_auto_time_item">
								<?php
								webinarignition_display_time_auto(
									$input_get['id'],
									$item,
									$weekdays_selected,
									/* translators: %s: Placeholder for the webinar time number */
									sprintf( esc_html__( 'Webinar Time #%s', 'webinar-ignition' ), '<span class="index_holder">' . $num . '</span>' ),
									'multiple__auto_time__' . $num_id,
									'multiple__auto_weekdays__' . $num_id,
									esc_html__( 'Select Webinar available time', 'webinar-ignition' )
								);
								?>

								<button type="button" class="blue-btn btn deleteAutoTime" style="color:#FFF;float:none;">
									<i class="icon-remove"></i>
								</button>
							</div>
							<?php

						}//end foreach
					}//end if
					?>
				</div>
				<?php
				if ( $is_multiple_auto_time_enabled ) {
					?>
					<div class="additional_auto_time_control editSection">
						<button type="button" id="createAutoTime" class="blue-btn-44 btn" style="color:#FFF;float:none;">
							<i class="icon-plus"></i> <?php esc_html_e( 'Add New Webinar Time', 'webinar-ignition' ); ?>
						</button>
					</div>
					<?php
				}

				webinarignition_display_option(
					$input_get['id'],
					$webinar_data->auto_timezone_type ?? '', // Fallback to an empty string if the property is undefined
					esc_html__( 'Choose timezone type', 'webinar-ignition' ),
					'auto_timezone_type',
					esc_html__( 'Fixed or user timezone.', 'webinar-ignition' ),
					esc_html__( 'User Specific', 'webinar-ignition' ) . ' [user_specific],' . esc_html__( 'Fixed', 'webinar-ignition' ) . ' [fixed]'
				);
		?>
				<div class="auto_timezone_type" id="auto_timezone_type_fixed">
					<?php
					webinarignition_display_timezone_identifiers(
						$input_get['id'],
						$webinar_data->auto_timezone_custom,
						esc_html__( 'Fixed Webinar Timezone', 'webinar-ignition' ),
						'auto_timezone_custom',
						esc_html__( 'Webinar timezone.', 'webinar-ignition' ),
						esc_html__( 'Select webinar timezone', 'webinar-ignition' )
					);
					?>
				</div>

			</div>
			<div class="lp_schedule_type" id="lp_schedule_type_fixed">
				<?php

				webinarignition_display_date_picker(
					$input_get['id'],
					$webinar_data->auto_date_fixed,
					'Y-m-d',
					esc_html__( 'Fixed Webinar Date', 'webinar-ignition' ),
					'auto_date_fixed',
					esc_html__( 'Fixed date for evergreen webinar.', 'webinar-ignition' ),
					esc_html__( 'Choose date', 'webinar-ignition' ),
					$webinar_date_format
				);
				webinarignition_display_time_picker(
					$input_get['id'],
					$webinar_data->auto_time_fixed,
					esc_html__( 'Fixed Webinar Time', 'webinar-ignition' ),
					'auto_time_fixed',
					esc_html__( 'Fixed time for evergreen webinar.', 'webinar-ignition' ),
					'',
					$webinar_data
				);

				webinarignition_display_timezone_identifiers(
					$input_get['id'],
					$webinar_data->auto_timezone_fixed,
					esc_html__( 'Fixed Webinar Timezone', 'webinar-ignition' ),
					'auto_timezone_fixed',
					esc_html__( 'Webinar timezone.', 'webinar-ignition' ),
					esc_html__( 'Select webinar timezone', 'webinar-ignition' )
				);
				?>
			</div>
			<div class="lp_schedule_type" id="lp_schedule_type_delayed">
				<?php
				webinarignition_display_field(
					$input_get['id'],
					$webinar_data->delayed_day_offset,
					esc_html__( 'Delay available registration date by', 'webinar-ignition' ),
					'delayed_day_offset',
					esc_html__( 'Specify by how many days to delay the available registration date, based when the user visited the registration page.', 'webinar-ignition' ),
					esc_html__( 'Example: 3', 'webinar-ignition' )
				);

				webinarignition_display_time_picker(
					$input_get['id'],
					$webinar_data->auto_time_delayed,
					esc_html__( 'Fixed Webinar Time', 'webinar-ignition' ),
					'auto_time_delayed',
					esc_html__( 'Fixed time for evergreen webinar.', 'webinar-ignition' ),
					'',
					$webinar_data
				);
				webinarignition_display_option(
					$input_get['id'],
					$webinar_data->delayed_timezone_type,
					esc_html__( 'Choose timezone type', 'webinar-ignition' ),
					'delayed_timezone_type',
					esc_html__( 'Fixed or user timezone.', 'webinar-ignition' ),
					esc_html__( 'Fixed', 'webinar-ignition' ) . ' [fixed],' . esc_html__( 'User Specific', 'webinar-ignition' ) . ' [user_specific]'
				);
				?>
				<div class="delayed_timezone_type" id="delayed_timezone_type_user_specific">
					<?php
					// GB: the timezone is resolved automatically from each visitor's browser —
					// the "Your Timezone" caption text is set programmatically, no setting needed.
					if ( ! $wi_hide_legacy_registration_settings ) {
						webinarignition_display_wpeditor(
							$input_get['id'],
							$webinar_data->auto_timezone_user_specific_name,
							esc_html__( 'Your Timezone translation', 'webinar-ignition' ),
							'auto_timezone_user_specific_name',
							esc_html__( 'Translate "Your Timezone" text into your language.', 'webinar-ignition' ),
					'content'
				);
					}
					?>
				</div>
				<div class="delayed_timezone_type" id="delayed_timezone_type_fixed">
					<?php
					webinarignition_display_timezone_identifiers(
						$input_get['id'],
						$webinar_data->auto_timezone_delayed,
						esc_html__( 'Fixed Webinar Timezone', 'webinar-ignition' ),
						'auto_timezone_delayed',
						esc_html__( 'Webinar timezone.', 'webinar-ignition' ),
						esc_html__( 'Select webinar timezone', 'webinar-ignition' )
					);
					?>
				</div>

				<?php
				webinarignition_display_field(
					$input_get['id'],
					$webinar_data->delayed_blacklisted_dates,
					esc_html__( 'Blacklist Dates', 'webinar-ignition' ),
					'delayed_blacklisted_dates',
					__( 'Here you can hide certain dates or holidays...<br><br><b>The format must be Y-M-D and seperated by a comma and space.<br><br>IE: 2013-12-25, 2013-01-01</b>', 'webinar-ignition' ),
					''
				);
				?>
			</div>
		</div>

		<?php
	}//end if
	?>

	<?php if ( ! $wi_hide_legacy_registration_settings ): ?>
	<?php
		if ( webinarignition_is_auto( $webinar_data ) ) {
			webinarignition_display_edit_toggle(
				'edit-sign',
				esc_html__( 'Translation For Months / Days / Copy', 'webinar-ignition' ),
				'we_edit_lp_auto_times_translate',
				esc_html__( 'Translation options for date. times & copy...', 'webinar-ignition' )
			);

		}
		?>
		<div id="we_edit_lp_auto_times_translate" class="we_edit_area">
			<?php
			if ( webinarignition_is_auto( $webinar_data ) ) {
				webinarignition_display_field(
					$input_get['id'],
					$webinar_data->auto_translate_instant,
					esc_html__( 'Translate :: Instant Access/Today', 'webinar-ignition' ),
					'auto_translate_instant',
					esc_html__( 'This is the text that is shown if they want to watch the replay...', 'webinar-ignition' ),
					esc_html__( 'e.g. Watch Replay', 'webinar-ignition' )
				);
				webinarignition_display_field(
					$input_get['id'],
					$webinar_data->auto_translate_headline1,
					esc_html__( 'Choose Date Headline', 'webinar-ignition' ),
					'auto_translate_headline1',
					esc_html__( 'This is the headline text for choosing a date for the webinar...', 'webinar-ignition' ),
					esc_html__( 'e.g. Select a date...', 'webinar-ignition' )
				);
				webinarignition_display_field(
					$input_get['id'],
					$webinar_data->auto_translate_subheadline1,
					esc_html__( 'Choose Date Sub-Headline', 'webinar-ignition' ),
					'auto_translate_subheadline1',
					esc_html__( 'This is shown under the headline above...', 'webinar-ignition' ),
					esc_html__( 'e.g. Select a date', 'webinar-ignition' )
				);
				webinarignition_display_field(
					$input_get['id'],
					$webinar_data->auto_translate_headline2,
					esc_html__( 'Choose Time Headline', 'webinar-ignition' ),
					'auto_translate_headline2',
					esc_html__( 'This is the headline text for choosing a time for the webinar...', 'webinar-ignition' ),
					esc_html__( 'e.g. Best time?', 'webinar-ignition' )
				);
				webinarignition_display_field(
					$input_get['id'],
					$webinar_data->auto_translate_subheadline2,
					esc_html__( 'Time sub-headline', 'webinar-ignition' ),
					'auto_translate_subheadline2',
					esc_html__( 'This is shown under the headline above and shows the users local time...', 'webinar-ignition' ),
					esc_html__( 'e.g. Your Local Time is:', 'webinar-ignition' )
				);
			}//end if
			?>
		</div>
	<?php endif; ?>

	<?php if ( ! $wi_hide_legacy_registration_settings ): ?>
	<?php
	webinarignition_display_edit_toggle(
		'picture',
		esc_html__( 'Banner Settings', 'webinar-ignition' ),
		'we_edit_lp_header_image',
		esc_html__( 'Your main banner image for the landing page...', 'webinar-ignition' )
	);
	?>

	<div id="we_edit_lp_header_image" class="we_edit_area">
		<?php WebinarignitionPowerupsShortcodes::webinarignition_show_shortcode_description( 'reg_banner', $webinar_data, true, true ); ?>
		<?php
		webinarignition_display_option(
			$input_get['id'],
			$webinar_data->lp_banner_bg_style,
			esc_html__( 'Banner Background Style', 'webinar-ignition' ),
			'lp_banner_bg_style',
			esc_html__( 'You can choose between a simple background color, or to have a background image (repeating horiztonally)', 'webinar-ignition' ),
			esc_html__( 'Show Banner Area', 'webinar-ignition' ) . ' [show],' . esc_html__( 'Hide Banner Area', 'webinar-ignition' ) . ' [hide]'
		);
		?>
		<div class="lp_banner_bg_style" id="lp_banner_bg_style_show">
			<?php
			webinarignition_display_color(
				$input_get['id'],
				$webinar_data->lp_banner_bg_color,
				esc_html__( 'Banner Background Color', 'webinar-ignition' ),
				'lp_banner_bg_color',
				esc_html__( 'Choose a color for the top banner area, this will fill the entire top banner area...', 'webinar-ignition' ),
				'#FFFFFF'
			);
			?>
			<?php
			webinarignition_display_field_image_upd(
				$input_get['id'],
				$webinar_data->lp_banner_bg_repeater,
				esc_html__( 'Banner Repeating BG Image', 'webinar-ignition' ),
				'lp_banner_bg_repeater',
				__( 'This is the image that is repeated horiztonally in the background of the banner area... If you leave this blank, it will just show the banner BG color... <br><br><b>best results:</b> 89px high..', 'webinar-ignition' ),
				esc_html__( 'http://yoursite.com/banner-bg.png', 'webinar-ignition' )
			);
			?>
			<?php
			webinarignition_display_field_image_upd(
				$input_get['id'],
				$webinar_data->lp_banner_image,
				esc_html__( 'Banner Image URL:', 'webinar-ignition' ),
				'lp_banner_image',
				__( 'This is the URL for the banner image you want to be shown. By defualt it is placed in the middle, perfect for a logo... <br><br><b>best results:</b> 89px high and 960px wide...', 'webinar-ignition' ),
				esc_html__( 'http://yoursite.com/banner-image.png', 'webinar-ignition' )
			);

			?>
			<div class="wi-banner-wrap">
					<?php


					webinarignition_display_info(
						esc_html__( 'Note: Banner Sizing', 'webinar-ignition' ),
						esc_html__( 'Your banner image size can be any height, but its best at 89px high. Also, your banner repeating graphic should be the same height...', 'webinar-ignition' )
					);

					?>
			</div>
		</div>

	</div>
	<?php endif; ?>

	<?php if ( ! $wi_hide_legacy_registration_settings ): ?>
	<?php
	webinarignition_display_edit_toggle(
		'magic',
		esc_html__( 'Background Style Settings', 'webinar-ignition' ),
		'we_edit_lp_bg',
		esc_html__( 'Select the style of your background...', 'webinar-ignition' )
	);
	?>

	<div id="we_edit_lp_bg" class="we_edit_area">
		<?php
		webinarignition_display_color(
			$input_get['id'], $webinar_data->lp_background_color,
			esc_html__( 'Background Color', 'webinar-ignition' ),
			'lp_background_color',
			esc_html__( 'This is the color for the main section, this fills the entire landing page area...', 'webinar-ignition' ),
			'#DDDDDD'
		);
		webinarignition_display_field_image_upd(
			$input_get['id'], $webinar_data->lp_background_image,
			esc_html__( 'Repeating Background Image URL', 'webinar-ignition' ),
			'lp_background_image',
			esc_html__( 'You can have a repeating image to be shown as the background to add some flare to your landing page...', 'webinar-ignition' ),
			esc_html__( 'http://yoursite.com/background-image.png', 'webinar-ignition' )
		);

		?>
			<div class="wi-banner-wrap">
		<?php
		webinarignition_display_info(
			esc_html__( 'Note: Background Image', 'webinar-ignition' ),
			esc_html__( 'If you leave the background image blank, no bg image will be shown...', 'webinar-ignition' )
		);
		?>
		</div>
	</div>
	<?php endif; ?>

	<?php if ( ! $wi_hide_legacy_registration_settings ): ?>
	<?php
	webinarignition_display_edit_toggle(
		'cogs',
		esc_html__( 'Meta Information (Social Share Settings)', 'webinar-ignition' ),
		'we_edit_lp_metashare',
		esc_html__( 'Edit your meta information used for the social sharing features...', 'webinar-ignition' )
	);
	?>

	<div id="we_edit_lp_metashare" class="we_edit_area">
		<?php
		webinarignition_display_field(
			$input_get['id'],
			$webinar_data->lp_metashare_title,
			esc_html__( 'Meta Site Title', 'webinar-ignition' ),
			'lp_metashare_title',
			esc_html__( 'This is your site title - this will be used as the main headline for social shares...', 'webinar-ignition' ),
			esc_html__( 'e.g. Amazing Webinar Training!', 'webinar-ignition' )
		);

		webinarignition_display_field(
			$input_get['id'], $webinar_data->lp_metashare_desc,
			esc_html__( 'Meta Description', 'webinar-ignition' ),
			'lp_metashare_desc',
			esc_html__( 'This is your site description - this will be used as the main copy for social shares...', 'webinar-ignition' ),
			esc_html__( 'e.g. Check out this training – one-time webinar!', 'webinar-ignition' )
		);


		webinarignition_display_field_image_upd(
			$input_get['id'], $webinar_data->ty_share_image,
			esc_html__( 'Social Share Image URL', 'webinar-ignition' ),
			'ty_share_image',
			esc_html__( 'This is the image that is used with the social shares, for best results, keep it: 120px by 120px..', 'webinar-ignition' ),
			esc_html__( 'e.g. http://yoursite.com/share-image.png', 'webinar-ignition' )
		);

		?>
	</div>
	<?php endif; ?>

	<?php if ( ! $wi_hide_legacy_registration_settings ): ?>
	<?php
	webinarignition_display_edit_toggle(
		'edit-sign',
		esc_html__( 'Main Headline', 'webinar-ignition' ),
		'we_edit_lp_headline',
		esc_html__( 'Copy for the main headline on the landing page...', 'webinar-ignition' )
	);
	?>

	<div id="we_edit_lp_headline" class="we_edit_area">
		<?php WebinarignitionPowerupsShortcodes::webinarignition_show_shortcode_description( 'reg_main_headline', $webinar_data, true, true ); ?>
		<?php
		webinarignition_display_wpeditor(
			$input_get['id'],
			$webinar_data->lp_main_headline,
			esc_html__( 'Main Headline', 'webinar-ignition' ),
			'lp_main_headline',
			esc_html__( 'This appears above the main optin area. This should really get people excited for your event, so they really want to be there...', 'webinar-ignition' ),
			'content'
		);
		?>
	</div>
	<?php endif; ?>

	<?php
	$cta_area_string = class_exists( 'WI_GRID' ) ? esc_html__( 'CTA Area - Video / Image / Grid Settings', 'webinar-ignition' ) : esc_html__( 'CTA Area - Video / Image Settings', 'webinar-ignition' );

	webinarignition_display_edit_toggle(
		'film',
		$cta_area_string,
		'we_edit_lp_cta_area',
		esc_html__( 'The core CTA area, which can be a video or an image...', 'webinar-ignition' )
	);
	?>

	<div id="we_edit_lp_cta_area" class="we_edit_area">
		<?php
		webinarignition_display_color(
			$input_get['id'],
			$webinar_data->lp_cta_bg_color,
			esc_html__( 'CTA Area Background Color', 'webinar-ignition' ),
			'lp_cta_bg_color',
			esc_html__( 'This is the color for the CTA area that video or image is displayed, a good contrast color will get a lot of attention for this area...', 'webinar-ignition' ),
			'#000000'
		);

		
		?>
			<div class="wi-banner-wrap">
		<?php

		webinarignition_display_info(
			esc_html__( 'Note: CTA BG Color', 'webinar-ignition' ),
			esc_html__( 'This is also used for the thank you page for the CTA area there...', 'webinar-ignition' )
		);

		?>
			</div>
		<?php

		if ( class_exists( 'WI_GRID' ) ) :
			?>
		<div class="lp_grid_image_url" id="lp_grid_image_url">
			<?php
			webinarignition_display_field_image_upd(
				$input_get['id'],
				isset( $webinar_data->lp_grid_image_url ) ? $webinar_data->lp_grid_image_url : '', // 275x200
				esc_html__( 'Grid Image', 'webinar-ignition' ),
				'lp_grid_image_url',
				esc_html__( 'This is the image will be shown on Grid View.', 'webinar-ignition' ),
				esc_html__( 'http://yoursite.com/grid-image.png', 'webinar-ignition' )
			);

			?>
<div class="wi-banner-wrap">
			<?php
			webinarignition_display_info(
				esc_html__( 'Note: Grid Image Size', 'webinar-ignition' ),
				esc_html__( 'For the best results, make sure your Grid image size is 275(w) X 200(h) pixels', 'webinar-ignition' )
			);
			?>
			</div>
		</div>
		<?php
		endif;
		// Webinar description: registration LP, meta, emails, etc. Shown for all licenses; Grid image stays Plus-only.
		webinarignition_display_textarea(
			$input_get['id'],
			isset( $webinar_data->webinar_desc ) ? $webinar_data->webinar_desc : '',
			esc_html__( 'Webinar Description', 'webinar-ignition' ),
			'webinar_desc',
			esc_html__( 'Webinar Description.', 'webinar-ignition' ),
			''
		);
		webinarignition_display_textarea(
			$input_get['id'],
			isset( $webinar_data->lp_offer_description ) ? $webinar_data->lp_offer_description : '',
			esc_html__( 'Your offer in one sentence', 'webinar-ignition' ),
			'lp_offer_description',
			esc_html__( 'The concrete offer or promise of this webinar in one sentence, shown on the registration page and in the room. Leave empty to hide it.', 'webinar-ignition' ),
			''
		);
		webinarignition_display_option(
			$input_get['id'],
			$webinar_data->lp_cta_type,
			esc_html__( 'CTA Type:', 'webinar-ignition' ),
			'lp_cta_type',
			esc_html__( 'Choose what the registration CTA area shows: a video (best results), an image, the built-in registration animation, or video AND animation together (video on top, animation below). "Show Animation" is what the AI builder sets when no real host video exists — the animated slide block is then the CTA, no video needed.', 'webinar-ignition' ),
			// The four values are the four stored lp_cta_type values. 'video_and_animation' (Tobias
			// 2026-09-30) is the third state; its ONE home is wi_cta_type_is_video_and_animation() in
			// inc/wi-reg-hero.php, and this literal is pinned to it by
			// tests/wi-cta-video-and-animation-check.php.
			esc_html__( 'Show Video', 'webinar-ignition' ) . ' [video],' . esc_html__( 'Show Image', 'webinar-ignition' ) . ' [image],' . esc_html__( 'Show Animation', 'webinar-ignition' ) . ' [hero_animation],' . esc_html__( 'Show Video + Animation', 'webinar-ignition' ) . ' [video_and_animation]'
		);
		?>
		<div class="lp_cta_type" id="lp_cta_type_video">
			<?php
			// Same real-server-limit notice + chunked uploader as the Video tab (tab2): the
			// registration CTA video must not be bound by upload_max_filesize either.
			echo wi_video_upload_limit_notice_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			webinarignition_display_field_add_media(
				$input_get['id'],
				isset( $webinar_data->lp_cta_video_url ) ? $webinar_data->lp_cta_video_url : '',
				esc_html__( 'Webinar Video URL .MP4 *', 'webinar-ignition' ),
				'lp_cta_video_url',
				esc_html__( 'The MP4 file that you want to play as your CTA... must be in .mp4 format as its uses a html5 video player... A YouTube link also works and autoplays muted; if both this and an embed code below are set, the MP4 plays.', 'webinar-ignition' ),
				esc_html__( 'Ex. http://yoursite.com/webinar-video.mp4', 'webinar-ignition' )
			);

			echo wi_video_upload_chunker_html( 'lp_cta_video_url' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			WebinarignitionPowerupsShortcodes::webinarignition_show_shortcode_description( 'reg_video_area', $webinar_data, true, true );

			?>

<div class="wi-banner-wrap">

<?php
			webinarignition_display_info(
				esc_html__( 'Note: Custom Video URL', 'webinar-ignition' ),
				esc_html__( 'The custom video url must be in .mp4 format as the player uses a html5 video player...', 'webinar-ignition' )
			);
			?>
			</div>
			<?php

			webinarignition_display_textarea(
				$input_get['id'],
				$webinar_data->lp_cta_video_code,
				esc_html__( 'Video Embed Code', 'webinar-ignition' ),
				'lp_cta_video_code',
				__( 'This is your video embed code. Your video will be auto-resized to fit the area which is <strong>500px width and 281px height</strong> <br><br>EasyVideoPlayer users must resize their video manually... A pasted YouTube link/embed code autoplays muted with an Audio On button; add autoplay=0 to your code to keep it off.', 'webinar-ignition' ),
				esc_html__( 'e.g. Youtube embed code, Vimeo embed code, etc', 'webinar-ignition' )
			);

			?>
<div class="wi-banner-wrap">
			<?php
			webinarignition_display_info(
				esc_html__( 'Note: Video Size', 'webinar-ignition' ),
				esc_html__( 'The video will auto-resized, but its best you have a video with the same aspect ratio of 500x281...', 'webinar-ignition' )
			);
			?>
			</div>
		</div>

		<?php
		/*
		 * #Erklaervideo (Tobias 2026-11-06, #FUND-2 Prüfer): the clip panel stands OUTSIDE the CTA
		 * type blocks on purpose. Those blocks are hidden by the dashboard script until the stored
		 * type matches, and a host whose type is still "hero_animation" (the AI builder's default)
		 * would never see the one control that gives him a video at all. The field above stays where
		 * it is; this panel is the way to fill it.
		 */
		if ( function_exists( 'wi_explainer_video_panel_html' ) ) {
			wi_explainer_video_panel_html( absint( $input_get['id'] ), array( 'target_field' => 'lp_cta_video_url' ) );
		}
		?>

		<div class="lp_cta_type" id="lp_cta_type_image" style="display: none;">
			<?php
			webinarignition_display_field_image_upd(
				$input_get['id'],
				$webinar_data->lp_cta_image,
				esc_html__( 'CTA Image URL', 'webinar-ignition' ),
				'lp_cta_image',
				__( 'This is the image that will be shown in the main cta area, this image will be resized to fit the area: <strong>500px width and 281px height</strong>...', 'webinar-ignition' ),
				esc_html__( 'http://yoursite.com/cta-image.png', 'webinar-ignition' )
			);

			?>
<div class="wi-banner-wrap">
			<?php

			webinarignition_display_info(
				esc_html__( 'Note: CTA Image', 'webinar-ignition' ),
				esc_html__( 'For the best results, make sure your CTA image is 500 wide...', 'webinar-ignition' )
			);
			?>
			</div>
		</div>

		<div class="lp_cta_type" id="lp_cta_type_hero_animation" style="display: none;">
			<?php
			webinarignition_display_info(
				esc_html__( 'Registration animation', 'webinar-ignition' ),
				esc_html__( 'No video and no image: the animated slide block on the registration page is the CTA. The AI builder inserts it automatically and sets this type when no real host video exists. A host video or a CTA image always wins over the animation.', 'webinar-ignition' )
			);
			?>
		</div>

		<div class="lp_cta_type" id="lp_cta_type_video_and_animation" style="display: none;">
			<?php
			webinarignition_display_info(
				esc_html__( 'Video + animation', 'webinar-ignition' ),
				esc_html__( 'Video on top, animation below — both on the registration page. The video comes from the fields under "Show Video" (a registration video is required; without one nothing plays on top). The animated slide block is placed on the registration page by the AI assistant.', 'webinar-ignition' )
			);
			?>
		</div>

	</div>

	<?php if ( ! $wi_hide_legacy_registration_settings ): ?>
	<?php
	webinarignition_display_edit_toggle(
		'edit-sign',
		esc_html__( 'Sales Copy', 'webinar-ignition' ),
		'we_edit_lp_sales_copy',
		esc_html__( 'The main landing page copy that appears under the CTA video / image area...', 'webinar-ignition' )
	);
	?>

	<div id="we_edit_lp_sales_copy" class="we_edit_area">
		<?php WebinarignitionPowerupsShortcodes::webinarignition_show_shortcode_description( 'reg_sales_headline', $webinar_data, true, true ); ?>
		<?php
		webinarignition_display_field(
			$input_get['id'],
			$webinar_data->lp_sales_headline,
			esc_html__( 'Sales Copy Headline', 'webinar-ignition' ),
			'lp_sales_headline',
			esc_html__( 'This is the copy that is shown above the sales copy for the landing page, it has a background color to make it pop on the page...', 'webinar-ignition' ),
			esc_html__( 'e.g. What will be covered...', 'webinar-ignition' )
		);
		webinarignition_display_color(
			$input_get['id'],
			$webinar_data->lp_sales_headline_color,
			esc_html__( 'Sales Copy Headline BG Color', 'webinar-ignition' ),
			'lp_sales_headline_color',
			esc_html__( 'This is the background color for the headline area... Make it a color that stands out on the page. The sales copy headline will always be white, so make sure this color works well with white text...', 'webinar-ignition' ),
			'#0496AC'
		);

		?>
<div class="wi-banner-wrap">
		<?php
		webinarignition_display_info(
			esc_html__( 'Note: Headline BG Color', 'webinar-ignition' ),
			esc_html__( 'This color will also be used in the thank you page for the step headlines...', 'webinar-ignition' )
		);

		?>
</div>
		<?php

		WebinarignitionPowerupsShortcodes::webinarignition_show_shortcode_description( 'reg_sales_copy', $webinar_data, true, true );

		webinarignition_display_wpeditor(
			$input_get['id'],
			$webinar_data->lp_sales_copy,
			esc_html__( 'Main Sales Copy', 'webinar-ignition' ),
			'lp_sales_copy',
			esc_html__( 'This is the main sales copy that is shown under the CTA area and sales headline. This is where you can explain all the finer details about the webinar...', 'webinar-ignition' ),
			'content'
		);
		?>
<div class="wi-banner-wrap">
		<?php
		webinarignition_display_info(
			esc_html__( 'Note: Sales Copy', 'webinar-ignition' ),
			esc_html__( 'This is shown below the video area, you can have the main bits of what they will learn on the webinar here...', 'webinar-ignition' )
		);
		?>
		</div>
	</div>
	<?php endif; ?>

	<?php if ( ! $wi_hide_legacy_registration_settings ): ?>
	<?php
	webinarignition_display_edit_toggle(
		'edit-sign',
		esc_html__( 'Optin Headline', 'webinar-ignition' ),
		'we_edit_lp_optin_headline',
		esc_html__( 'The headline that appears over the optin area...', 'webinar-ignition' )
	);
	?>

	<div id="we_edit_lp_optin_headline" class="we_edit_area">
		<?php
		webinarignition_display_wpeditor(
			$input_get['id'],
			$webinar_data->lp_optin_headline,
			esc_html__( 'Optin Headline', 'webinar-ignition' ),
			'lp_optin_headline',
			esc_html__( 'This is shown on the right hand side of the page above the webinar date...', 'webinar-ignition' ),
			'content'
		);
		?>
	</div>
	<?php endif; ?>

	<?php
	if ( ! $wi_hide_legacy_registration_settings && ! webinarignition_is_auto( $webinar_data ) ) {

		webinarignition_display_edit_toggle(
			'calendar',
			esc_html__( 'Optin Webinar Date', 'webinar-ignition' ),
			'we_edit_lp_optin_date',
			esc_html__( 'Dates / Copy for the landing page...', 'webinar-ignition' )
		);

	}

	?>

	<?php if ( ! $wi_hide_legacy_registration_settings ) : ?>
	<div id="we_edit_lp_optin_date" class="we_edit_area">
		<?php

		webinarignition_display_field(
			$input_get['id'],
			$webinar_data->lp_webinar_subheadline,
			esc_html__( 'Webinar Date Sub Headline', 'webinar-ignition' ),
			'lp_webinar_subheadline',
			esc_html__( 'This is shown under the headline above, ideal for stating the time of the webinar...', 'webinar-ignition' ),
			esc_html__( 'at 5pm Eastern, 2pm Pacific', 'webinar-ignition' )
		);
		?>
<div class="wi-banner-wrap">
		<?php
		webinarignition_display_info(
			esc_html__( 'Note: Webinar Date', 'webinar-ignition' ),
			esc_html__( "The date format depends on the format you have chosen in WordPress's General Settings page.", 'webinar-ignition' )
		);
		?>
		</div>
	</div>
	<?php endif; ?>

	<?php if ( ! $wi_hide_legacy_registration_settings ): ?>
	<?php
	webinarignition_display_edit_toggle(
		'user',
		esc_html__( 'Webinar Host Info', 'webinar-ignition' ),
		'we_edit_lp_host',
		esc_html__( 'Information about the webinar host, Photo & Text...', 'webinar-ignition' )
	);
	?>

	<div id="we_edit_lp_host" class="we_edit_area" style="display: none;">
		<?php
		webinarignition_display_option(
			$input_get['id'],
			$webinar_data->lp_webinar_host_block,
			esc_html__( 'Banner Background Style', 'webinar-ignition' ),
			'lp_webinar_host_block',
			esc_html__( 'You can choose to show or hide the webinar host info block...', 'webinar-ignition' ),
			esc_html__( 'Show Host Info Area', 'webinar-ignition' ) . ' [show],' . esc_html__( 'Hide Host Info Area', 'webinar-ignition' ) . ' [hide]'
		);
		?>
		<div class="lp_webinar_host_block" id="lp_webinar_host_block_show">

			<?php
			// #HostPhoto: the host photo now lives in the Overview tab ("Webinar Host(s)")
			// next to the name + user, where it belongs with the other host fields. It is
			// still saved to lp_host_image, so this legacy section no longer needs its own
			// input — keeping a second one here would submit a duplicate name and the last
			// field in the form would silently win.

			webinarignition_display_textarea(
				$input_get['id'],
				$webinar_data->lp_host_info,
				esc_html__( 'Webinar Host Info', 'webinar-ignition' ),
				'lp_host_info',
				__( 'This is the text that is show on the right side of the webinars host photo. This should tell the visitor who the host is and why they should listen them...(html allowed ie. <b>bold tags</b>)', 'webinar-ignition' ),
				''
			);
			?>

		</div>

	</div>
	<?php endif; ?>

	<?php
	webinarignition_display_edit_toggle(
		'money',
		esc_html__( 'Paid Webinar', 'webinar-ignition' ),
		'we_edit_lp_paid',
		esc_html__( 'Require payment to sign up & view webinar..', 'webinar-ignition' )
	);
	?>
	<div id="we_edit_lp_paid" class="we_edit_area">
		<?php

		webinarignition_display_option(
			$input_get['id'],
			$webinar_data->paid_status,
			esc_html__( 'Paid Status', 'webinar-ignition' ),
			'paid_status',
			esc_html__( 'Free or paid webinar...', 'webinar-ignition' ) . '<br><br> <a href="https://webinarignition.tawk.help/article/creating-paid-webinars" target="_blank">' . esc_html__( 'KB article: Paid webinars', 'webinar-ignition' ) . '<a/>',
			esc_html__( 'Free Webinar', 'webinar-ignition' ) . ' [free],' . esc_html__( 'Paid Webinar', 'webinar-ignition' ) . ' [paid]'
		);

		?>
		<div class="paid_status" id="paid_status_paid" style="display: none;">
			<?php 
			if ( webinarignition_fs()->is__premium_only()  ){
				if ( Webinar_Ignition_Notices_Manager::webinarignition_only_pro_users_can_use() || webinarignition_fs()->is_trial() ) {?>
					<?php
					webinarignition_display_wpeditor(
						$input_get['id'],
						isset($webinar_data->paid_headline) ? $webinar_data->paid_headline : '',
						esc_html__( 'Pay Headline', 'webinar-ignition' ),
						'paid_headline',
						esc_html__( 'This is the headline that is above the order button...', 'webinar-ignition' ),
			'content'
		);

					$paid_code = webinarignition_generate_key( 32 );
					$thankyou_paid = isset($webinar_data->paid_code) ? $webinar_data->paid_code : $paid_code;
					webinarignition_display_field(
						$input_get['id'],
						! empty( $webinar_data->paid_code ) ? $webinar_data->paid_code : ( $paid_code ),
						esc_html__( 'Secret Paid Code', 'webinar-ignition' ),
						'paid_code',
						__( "This is the own chosen secret code used to verify that people returning from a successful payment are presented the webinar.<br/><strong>Do not edit this code after people started paying for your webinar, or they won't be able to access your webinar anymore!</strong>", 'webinar-ignition' ),
						''
					);
					// make backwards compatible with pre v1.9.79
					if ( isset($webinar_data->paid_button_type) && 'default' === $webinar_data->paid_button_type ) {
						if ( webinarignition_usingStripePaymentOption( $webinar_data ) ) {
							$webinar_data->paid_button_type = 'stripe';
						} elseif ( webinarignition_usingPaypalPaymentOption( $webinar_data ) ) {
							$webinar_data->paid_button_type = 'paypal';
						}
					}

					$webinar_type = 'auto' !== strtolower( trim( $webinar_data->webinar_date ) ) ? 'evergreen' : 'live';
					$df_options = 'Paypal [paypal], Stripe  [stripe],' . esc_html__( 'Custom', 'webinar-ignition' ) . ' [custom]';
					$statusCheck = WebinarignitionLicense::webinarignition_get_license_level();

					// $is_ultimate_activated ist am 23.08.2026 entfallen: die Variable wurde gesetzt
					// und nie gelesen, und sie war nur fuer 'enterprise_powerup' jemals wahr.

					$show_on_live = true;
					$show_on_eg   = true;

					$wi_wc_display_field = ( ( $show_on_live && 'live' === $webinar_type ) || ( $show_on_eg && 'evergreen' === $webinar_type ) ) ? 1 : 0;
					?>
					<span style="display:none;" id="wi_wc_display_field" data-field-value="<?php echo esc_attr( $wi_wc_display_field ); ?>"></span>
					<?php
					$df_options .= ',' . esc_html__( 'WooCommerce', 'webinar-ignition' ) . ' [woocommerce]';

					$df_options .= ',' . esc_html__( 'Other payment gateways or market places', 'webinar-ignition' ) . ' [other]';

					webinarignition_display_option(
						$input_get['id'],
						isset($webinar_data->paid_button_type) ? $webinar_data->paid_button_type : '',
						esc_html__( 'Payment Provider', 'webinar-ignition' ),
						'paid_button_type',
						esc_html__( 'Choose your payment provider.', 'webinar-ignition' ),
						$df_options
					);

					// #waehrung-konsole (Tobias 2026-09-30): das Waehrungsfeld steht NICHT mehr hier.
					// Es haengt an paid_status = paid UND am Premium-Block: ein Host, der mit einem
					// Shop verkauft und Paid Webinars gar nicht einschaltet, hat es nie gesehen, und im
					// Free-Build faellt der ganze Block weg (gemessen im Free-ZIP: kein
					// `stripe_currency` in UI/). Die Waehrung ist aber keine Zahlungs-Einstellung —
					// sie gehoert der KAMPAGNE, und drei Leser fragen sie: der Stripe-Pfad
					// (inc/callback2.php), die Preis-Anzeige (optin-form-generate.php) und die
					// Uebergabe an die Angebots-URL (wi_agent_checkout_apply_market_params()).
					//
					// Sie steht jetzt EINMAL in der Konsole, im Panel "WooCommerce, shops and external
					// CTAs" (inc/lp/console/air.php, Feld `wiwcc-currency`) — dort, wo die Kasse
					// eingerichtet wird, fuer jeden Host und in beiden Builds. Gespeichert wird
					// weiterhin unter `stripe_currency` (wp_ajax_wi_woo_cta_currency_save bzw. der
					// Angebots-Lauf, beide ueber wi_woo_cta_currency_store()).
					//
					// Nicht wieder hier einbauen: ein zweites Feld mit demselben Namen wuerde beim
					// naechsten Speichern den Wert aus der Konsole ueberschreiben.
					// Die Anbieter-Wahl bleibt hier — sie entscheidet ueber den Zahlungsweg der
					// Paid-Webinars, nicht ueber die Waehrung.
					?>
					<div class="paid_button_type" id="paid_button_type_custom" style="display: none;">
						<?php
						webinarignition_display_textarea(
							$input_get['id'],
							isset($webinar_data->paid_button_custom) ? $webinar_data->paid_button_custom : '',
							esc_html__( 'Easiest (Raw) HTML only Opt-in Code:', 'webinar-ignition' ),
							'paid_button_custom',
							esc_html__( 'This is the custom code for your order button. Can be shortcode.', 'webinar-ignition' ),
							esc_html__( 'This is the custom code for your order button. Can be shortcode.', 'webinar-ignition' )
						);

						webinarignition_display_field(
							$input_get['id'],
							add_query_arg( $thankyou_paid, '', WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'registration' ) ),
							esc_html__( 'After payment registration URL', 'webinar-ignition' ),
							'paid_thank_you_url',
							esc_html__( 'This is the url that you take people who purchased the webinar so they can sign up...', 'webinar-ignition' ),
							''
						);
						?>
					</div>

					<!-- STRIPE SECTION -->
					<div class="paid_button_type" id="paid_button_type_stripe" style="display: none;">
						<?php
						webinarignition_display_stripe_stuff(
							$input_get['id'],
							isset($webinar_data->payment_form) ? $webinar_data->payment_form : '',
							esc_html__('Instructions for Stripe', 'webinar-ignition'),
							'payment_form',
							''
						);
						$stripe_paid_btn_copy = isset( $webinar_data->stripe_paid_btn_copy ) ? $webinar_data->stripe_paid_btn_copy : 'Order Now!';
						webinarignition_display_field(
							$input_get['id'],
							$stripe_paid_btn_copy,
							esc_html__( 'Order Button Copy', 'webinar-ignition' ),
							'stripe_paid_btn_copy',
							esc_html__( 'This is the copy that is displayed on the order button...', 'webinar-ignition' ),
							esc_html__( 'Order Now!', 'webinar-ignition' )
						);
						webinarignition_display_color(
							$input_get['id'],
							isset($webinar_data->paid_btn_color) ? $webinar_data->paid_btn_color : '#000000',
							esc_html__('Order button color...', 'webinar-ignition'),
							'paid_btn_color',
							esc_html__('This is the color of the order button...', 'webinar-ignition'),
							'#000000'
						);
						webinarignition_display_field(
							$input_get['id'],
							isset($webinar_data->stripe_secret_key) ? $webinar_data->stripe_secret_key : '',
							esc_html__('Stripe Secret Key', 'webinar-ignition'),
							'stripe_secret_key',
							esc_html__('Set your Secret Key: remember to change this to your Live Secret Key in production. Get your keys here https://dashboard.stripe.com/account/apikeys', 'webinar-ignition'),
							esc_html__('Stripe Secret Key', 'webinar-ignition')
						);
						webinarignition_display_field(
							$input_get['id'],
							isset($webinar_data->stripe_publishable_key) ? $webinar_data->stripe_publishable_key : '',
							esc_html__('Stripe Publishable Key', 'webinar-ignition'),
							'stripe_publishable_key',
							esc_html__('Set your Publishable Key: remember to change this to your Live Publishable Key in production. Get your keys here https://dashboard.stripe.com/account/apikeys', 'webinar-ignition'),
							esc_html__('Stripe Publishable Key', 'webinar-ignition')
						);
						webinarignition_display_field(
							$input_get['id'],
							isset($webinar_data->stripe_charge) ? $webinar_data->stripe_charge : '',
							esc_html__('Charge', 'webinar-ignition'),
							'stripe_charge',
							esc_html__('Your charge (in cents; for Stripe payment only)', 'webinar-ignition'),
							esc_html__('Ex: 12000', 'webinar-ignition')
						);

						// Die Waehrung stand bis 2026-09-29 genau hier — nur im Stripe-Block sichtbar.
						// Seit 2026-09-30 steht sie EINMAL in der Konsole bei den CTAs
						// (inc/lp/console/air.php, `wiwcc-currency`, gespeichert unter
						// `stripe_currency`) — nicht hier und nicht unter der Anbieter-Wahl.
						// Nicht wieder einbauen: ein zweites Feld mit demselben Namen wuerde den
						// Wert aus der Konsole beim naechsten Speichern ueberschreiben.

						webinarignition_display_field(
							$input_get['id'],
							isset($webinar_data->stripe_charge_description) ? $webinar_data->stripe_charge_description : '',
							esc_html__('Stripe Charge Description', 'webinar-ignition'),
							'stripe_charge_description',
							esc_html__('Your charge description (for Stripe payment only)', 'webinar-ignition'),
							esc_html__('Charge for amazing webinar', 'webinar-ignition')
						);

						webinarignition_display_field(
							$input_get['id'],
							add_query_arg( $thankyou_paid, '', WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'registration' ) ),
							esc_html__( 'After payment registration URL', 'webinar-ignition' ),
							'paid_thank_you_url',
							esc_html__( 'This is the url that you take people who purchased the webinar so they can sign up...', 'webinar-ignition' ),
							''
						);
						?>
					</div>

					<div class="paid_button_type" id="paid_button_type_paypal" style="display: none;">
						<div id="wi_checkout_url_field">
							<?php
							$wi_dashboard_url = add_query_arg( 'page', 'webinarignition-dashboard', get_admin_url() );

							if ( ! isset( $webinar_data->paid_pay_url ) ) {
								$webinar_data->paid_pay_url = '';
							}

							webinarignition_display_field(
								$input_get['id'],
								$webinar_data->paid_pay_url,
								esc_html__( 'Payment Checkout URL', 'webinar-ignition' ),
								'paid_pay_url',
								esc_html__( 'This is the URL for your payment page, check out page for Paypal, 1shoppingcart, etc...', 'webinar-ignition' ),
								'',
								'',
								array(
									'data-help-woocommerce' => esc_html__( 'This is the URL for your payment page, check out page for WooCommerce', 'webinar-ignition' ),
									'data-url-woocommerce'  => esc_html__( 'Enter a valid product URL. Ex: https://your-domain.com/checkout/?add-to-cart=xxx', 'webinar-ignition' ),
									'data-help-paypal'      => esc_html__( 'This is the URL for your payment page, check out page for PayPal', 'webinar-ignition' ),
									'data-url-paypal'       => esc_html__( 'Enter a valid Paypal URL. Ex: https://paypal.com/order-product', 'webinar-ignition' ),
									/* translators: %s: URL to the WebinarIgnition dashboard */
									'data-message-woocommerce' => sprintf( __( 'Your plan does not allows you to use the WooCommerce checkout URL feature. If you want more, please upgrade your plan. Click <a href=\'%s\' target=\'_blank\'>here</a>!', 'webinar-ignition' ), $wi_dashboard_url ),
									/* translators: %s: URL to the support chat */
									'data-help-other' => sprintf( __( 'Paid links will be sharable and user data will not filled out automatically. When user data can be changed it could be used by others again and again. You can get a quote for a secure integration via the <a href=\'%s\' target=\'_blank\'>Support Chat</a>.', 'webinar-ignition' ), 'https://support.webinarignition.com' ),
									'data-url-other'  => esc_html__( 'Enter a valid product URL. Ex: https://your-domain.com/my-product', 'webinar-ignition' ),
								)
							);
							?>
						</div>

						<?php
						$paypal_paid_btn_copy = isset( $webinar_data->paypal_paid_btn_copy ) ? $webinar_data->paypal_paid_btn_copy : esc_html__( 'Order Now!', 'webinar-ignition' );
						webinarignition_display_field(
							$input_get['id'],
							$paypal_paid_btn_copy,
							esc_html__( 'Order Button Copy', 'webinar-ignition' ),
							'paypal_paid_btn_copy',
							esc_html__( 'This is the copy that is displayed on the order button...', 'webinar-ignition' ),
							esc_html__( 'Order Now!', 'webinar-ignition' )
						);

						webinarignition_display_color(
							$input_get['id'],
							isset($webinar_data->paid_btn_color) ? $webinar_data->paid_btn_color : '',
							esc_html__( 'Order button color...', 'webinar-ignition' ),
							'paid_btn_color',
							esc_html__( 'This is the color of the order button...', 'webinar-ignition' ),
							'#000000'
						);

						webinarignition_display_field(
							$input_get['id'],
							add_query_arg( $thankyou_paid, '', WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'registration' ) ),
							esc_html__( 'After payment registration URL', 'webinar-ignition' ),
							'paid_thank_you_url',
							esc_html__( 'This is the url that you take people who purchased the webinar so they can sign up...', 'webinar-ignition' ),
							''
						);
						?>
						<div id="webinar-url-prefix-container" data-url="<?php echo esc_url( get_permalink( $data->postID ) ); ?>"></div>
					</div>
				<?php }else{
							include WEBINARIGNITION_PATH . 'templates/notices/pro-notice.php';
						}
			}else{
				 include WEBINARIGNITION_PATH . 'templates/notices/pro-notice.php';
				} ?>
		</div>
	</div>

	<?php
	webinarignition_display_edit_toggle(
		'cog',
		esc_html__( 'Optin Form Creator / AR Integration', 'webinar-ignition' ),
		'we_edit_lp_ar',
		esc_html__( 'Setup your integration with your Auto-Responder', 'webinar-ignition' )
	);
	?>

	<div id="we_edit_lp_ar" class="we_edit_area">
		<?php
		WebinarignitionPowerupsShortcodes::webinarignition_show_shortcode_description( 'reg_optin_form', $webinar_data, true, true )
		?>
		<?php
		// if ( ! webinarignition_is_auto( $webinar_data ) ) {
		// 	webinarignition_display_option(
		// 		$input_get['id'],
		// 		$webinar_data->lp_fb_button,
		// 		esc_html__( 'Facebook Connect Button', 'webinar-ignition' ),
		// 		'lp_fb_button',
		// 		esc_html__( 'You can choose to use the Facebook connect button, by default its not shown, and if you do enable it, you must setup the FB connect settings in order for it to work...', 'webinar-ignition' ),
		// 		esc_html__( 'Disable - FB Connect', 'webinar-ignition' ) . ' [hide],' . esc_html__( 'Enable - FB Connect', 'webinar-ignition' ) . ' [show]'
		// 	);
		// }
		?>

		<!-- <div class="lp_fb_button" id="lp_fb_button_show" style="display: none;"> -->
			<?php
			// webinarignition_display_field(
			// 	$input_get['id'],
			// 	$webinar_data->fb_id,
			// 	esc_html__( 'Facebook App ID', 'webinar-ignition' ),
			// 	'fb_id',
			// 	esc_html__( 'This is your FB App ID', 'webinar-ignition' ),
			// 	esc_html__( 'Get From Facebook App...', 'webinar-ignition' )
			// );

			// webinarignition_display_field(
			// 	$input_get['id'],
			// 	$webinar_data->fb_secret,
			// 	esc_html__( 'Facebook App Secret', 'webinar-ignition' ),
			// 	'fb_secret',
			// 	esc_html__( 'This is your FB App Secret', 'webinar-ignition' ),
			// 	esc_html__( 'Get From Facebook App...', 'webinar-ignition' )
			// );

			// webinarignition_display_field(
			// 	$input_get['id'],
			// 	$webinar_data->lp_fb_copy,
			// 	esc_html__( 'Facebook Connect Button Copy', 'webinar-ignition' ),
			// 	'lp_fb_copy',
			// 	esc_html__( 'This is the text that is shown on the Facebook Connect sign up button...', 'webinar-ignition' ),
			// 	esc_html__( 'e.g. Register With Facebook', 'webinar-ignition' )
			// );

			// webinarignition_display_field(
			// 	$input_get['id'],
			// 	$webinar_data->lp_fb_or,
			// 	esc_html__( "Custom Copy 'OR'", 'webinarignition' ),
			// 	'lp_fb_or',
			// 	esc_html__( 'You can edit the copy displayed under the FB connect button...', 'webinar-ignition' ),
			// 	esc_html__( 'e.g. OR', 'webinar-ignition' )
			// );
			?>
<!-- <div class="wi-banner-wrap"> -->
			<?php
			// webinarignition_display_info(
			// 	esc_html__( 'Note: FB Button', 'webinar-ignition' ),
			// 	esc_html__( 'You will need to make sure you setup the FB Connect info, it is editable at the bottom of this page...', 'webinar-ignition' )
			// );
			?>
			<!-- </div> -->

		<!-- </div> -->

		<?php 
		
		if ( webinarignition_fs()->is__premium_only() ){
			if ( wi_plan_is_paid() ) { ?>
				<?php
					webinarignition_display_textarea( 
						$input_get['id'],
						isset($webinar_data->ar_code) ? $webinar_data->ar_code : '',
						esc_html__('Easiest (Raw) HTML only Opt-in Code:', 'webinar-ignition'),
						'ar_code',
						esc_html__('This should be the easiest (RAW) html version of the opt-in code your AR service provides you...', 'webinar-ignition') . 
							"<br><br><a href='https://webinarignition.tawk.help/article/aweber-integration' target='_blank'><b>" . 
							esc_html__('Aweber Integration Tutorial', 'webinar-ignition') . 
							"</b></a><br><br><a href='https://webinarignition.tawk.help/article/mailchimp-integration' target='_blank'><b>" . 
							esc_html__('MailChimp Integration Tutorial', 'webinar-ignition') . 
							'</b></a>',
						esc_html__('The RAW html form code given to you by your AR service...', 'webinar-ignition')
					);
				?>
			<?php } else { ?>
			<div class="editSection">
				<div class="inputTitle">
					<div class="inputTitleCopy"><?php esc_html_e( 'Easiest (Raw) HTML only Opt-in Code:', 'webinar-ignition' ); ?></div>
					<div class="inputTitleHelp"><?php esc_html_e( 'This should be the easiest (RAW) html version of the optin code your AR service provides you...', 'webinar-ignition' ); ?><br><br><a href="https://webinarignition.tawk.help/article/aweber-integration"
							target="_blank"><b><?php esc_html_e( 'Aweber Integration Tutorial', 'webinar-ignition' ); ?></b></a><br><br><a
							href="https://webinarignition.tawk.help/article/mailchimp-integration" target="_blank"><b><?php esc_html_e( 'MailChimp Integration Tutorial', 'webinar-ignition' ); ?></b></a></div>
				</div>

				<div class="inputSection">
					<?php include WEBINARIGNITION_PATH . 'templates/notices/pro-notice.php'; ?> 
				</div>
				<br clear="left">
			</div>	
			<?php }
		}else{
			?>
			<div class="editSection">
				<div class="inputTitle">
					<div class="inputTitleCopy"><?php esc_html_e('Easiest (Raw) HTML only Opt-in Code:', 'webinar-ignition'); ?></div>
					<div class="inputTitleHelp"><?php esc_html_e('This should be the easiest (RAW) html version of the optin code your AR service provides you...', 'webinar-ignition'); ?><br><br><a href="https://webinarignition.tawk.help/article/aweber-integration"
							target="_blank"><b><?php esc_html_e('Aweber Integration Tutorial', 'webinar-ignition'); ?></b></a><br><br><a
							href="https://webinarignition.tawk.help/article/mailchimp-integration" target="_blank"><b><?php esc_html_e('MailChimp Integration Tutorial', 'webinar-ignition'); ?></b></a></div>
				</div>

				<div class="inputSection">
					<?php include WEBINARIGNITION_PATH . 'templates/notices/pro-notice.php'; ?> 
				</div>
				<br clear="left">
			</div>	
			<?php
		} ?>

		<div class="editSection section--ar_fields">
			<div id="ar_templates" class="hidden">
				<div class="available-fields">
					<li class="wi-form-field wi-form-field--available">
						<span class="wi-field-add" data-hidden="false" data-name=""><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
						{field_name}
					</li>
					<li class="wi-form-field wi-form-field--hidden">
						<span class="wi-field-add" data-hidden="true" data-names=""><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
						{field_names}
					</li>
				</div>
				<div class="labels">
					<input type="hidden" class="ar_name" value="<?php esc_html_e( 'First Name', 'webinar-ignition' ); ?>" data-placeholder="<?php esc_html_e( 'Enter first name', 'webinar-ignition' ); ?>"/>
					<input type="hidden" class="ar_lname" value="<?php esc_html_e( 'Last Name', 'webinar-ignition' ); ?>" data-placeholder="<?php esc_html_e( 'Enter last name', 'webinar-ignition' ); ?>"/>
					<input type="hidden" class="ar_salutation" value="<?php esc_html_e( 'Title/Salutation', 'webinar-ignition' ); ?>" data-placeholder="<?php esc_html_e( 'Enter title', 'webinar-ignition' ); ?>"/>
					<input type="hidden" class="ar_reason" value="<?php esc_html_e( 'Participation Reason', 'webinar-ignition' ); ?>"  data-placeholder="<?php esc_html_e( 'Enter participation reason', 'webinar-ignition' ); ?>"/>
					<input type="hidden" class="ar_email" value="<?php esc_html_e( 'Email', 'webinar-ignition' ); ?>"  data-placeholder="<?php esc_html_e( 'Enter email', 'webinar-ignition' ); ?>"/>
					<input type="hidden" class="ar_phone" value="<?php esc_html_e( 'Phone', 'webinar-ignition' ); ?>" data-placeholder="<?php esc_html_e( 'Enter phone number', 'webinar-ignition' ); ?>"/>

					<input type="hidden" class="ar_custom_1" value="<?php esc_html_e( 'Custom Field', 'webinar-ignition' ); ?>" data-placeholder="<?php esc_html_e( 'Enter custom field', 'webinar-ignition' ); ?>"/>
					<input type="hidden" class="ar_custom_2" value="<?php esc_html_e( 'Custom Field', 'webinar-ignition' ); ?>" data-placeholder="<?php esc_html_e( 'Enter custom field', 'webinar-ignition' ); ?>"/>
					<input type="hidden" class="ar_custom_3" value="<?php esc_html_e( 'Custom Field', 'webinar-ignition' ); ?>" data-placeholder="<?php esc_html_e( 'Enter custom field', 'webinar-ignition' ); ?>"/>
					<input type="hidden" class="ar_custom_4" value="<?php esc_html_e( 'Custom Field', 'webinar-ignition' ); ?>" data-placeholder="<?php esc_html_e( 'Enter custom field', 'webinar-ignition' ); ?>"/>

					<input type="hidden" class="ar_custom_5" value="<?php esc_html_e( 'Custom Checkbox Field', 'webinar-ignition' ); ?>"/>
					<input type="hidden" class="ar_custom_6" value="<?php esc_html_e( 'Custom Checkbox Field', 'webinar-ignition' ); ?>"/>
					<input type="hidden" class="ar_custom_7" value="<?php esc_html_e( 'Custom Textarea Field', 'webinar-ignition' ); ?>" data-placeholder="<?php esc_html_e( 'Enter text', 'webinar-ignition' ); ?>"/>
					<input type="hidden" class="ar_custom_8" value="<?php esc_html_e( 'Custom Hidden Field', 'webinar-ignition' ); ?>"/>
					<input type="hidden" class="ar_custom_9" value="<?php esc_html_e( 'Custom Hidden Field', 'webinar-ignition' ); ?>"/>
					<input type="hidden" class="ar_custom_10" value="<?php esc_html_e( 'Custom Hidden Field', 'webinar-ignition' ); ?>"/>
					<input type="hidden" class="ar_custom_11" value="<?php esc_html_e( 'Custom Hidden Field', 'webinar-ignition' ); ?>"/>
					<input type="hidden" class="ar_custom_12" value="<?php esc_html_e( 'Custom Hidden Field', 'webinar-ignition' ); ?>"/>
					<input type="hidden" class="ar_custom_13" value="<?php esc_html_e( 'Custom Hidden Field', 'webinar-ignition' ); ?>"/>
					<input type="hidden" class="ar_custom_14" value="<?php esc_html_e( 'Custom Hidden Field', 'webinar-ignition' ); ?>"/>

					<input type="hidden" class="ar_custom_15" value="<?php esc_html_e( 'Dropdown Select Field', 'webinar-ignition' ); ?>" data-placeholder="<?php esc_html_e( 'Select an option', 'webinar-ignition' ); ?>"/>
					<input type="hidden" class="ar_custom_16" value="<?php esc_html_e( 'Dropdown Select Field', 'webinar-ignition' ); ?>" data-placeholder="<?php esc_html_e( 'Select an option', 'webinar-ignition' ); ?>"/>
					<input type="hidden" class="ar_custom_17" value="<?php esc_html_e( 'Dropdown Select Field', 'webinar-ignition' ); ?>" data-placeholder="<?php esc_html_e( 'Select an option', 'webinar-ignition' ); ?>"/>
					<input type="hidden" class="ar_custom_18" value="<?php esc_html_e( 'Dropdown Select Field', 'webinar-ignition' ); ?>" data-placeholder="<?php esc_html_e( 'Select an option', 'webinar-ignition' ); ?>"/>

					<input type="hidden" class="ar_privacy_policy" value="<?php esc_html_e( 'Privacy Policy', 'webinar-ignition' ); ?>"/>
					<input type="hidden" class="ar_terms_and_conditions" value="<?php esc_html_e( 'Terms and Conditions', 'webinar-ignition' ); ?>"/>
					<input type="hidden" class="ar_mailing_list" value="<?php esc_html_e( 'Mailing List', 'webinar-ignition' ); ?>"/>
					<input type="hidden" class="ar_webinar_title" value="<?php esc_html_e( 'Webinar Title', 'webinar-ignition' ); ?>">
					<input type="hidden" class="ar_webinar_host" value="<?php esc_html_e( 'Webinar Host', 'webinar-ignition' ); ?>">
					<input type="hidden" class="ar_webinar_url" value="<?php esc_html_e( 'Webinar URL', 'webinar-ignition' ); ?>">
					<input type="hidden" class="ar_webinar_date" value="<?php esc_html_e( 'Webinar Date', 'webinar-ignition' ); ?>">
					<input type="hidden" class="ar_webinar_time" value="<?php esc_html_e( 'Webinar Time', 'webinar-ignition' ); ?>">
					<input type="hidden" class="ar_webinar_timezone" value="<?php esc_html_e( 'Webinar Time Zone', 'webinar-ignition' ); ?>">
					<input type="hidden" class="ar_webinar_registration_date" value="<?php esc_html_e( 'Webinar Registration Date', 'webinar-ignition' ); ?>">
					<input type="hidden" class="ar_webinar_registration_time" value="<?php esc_html_e( 'Webinar Registration Time', 'webinar-ignition' ); ?>">
					<input type="hidden" class="ar_utm_source" value="<?php esc_html_e( 'UTM Source', 'webinar-ignition' ); ?>">
					<input type="hidden" class="ar_utm" value="<?php esc_html_e( 'UTM (source+medium+campaign+term+content)', 'webinar-ignition' ); ?>">
					<input type="hidden" class="ar_webinar_date_time" value="<?php esc_html_e( 'Webinar Date & Time', 'webinar-ignition' ); ?>">
				</div>

				<div class="label_names">
					<input type="hidden" class="ar_name" value="lp_optin_name"/>
					<input type="hidden" class="ar_lname" value="lp_optin_lname"/>
					<input type="hidden" class="ar_salutation" value="lp_optin_salutation"/>					
					<input type="hidden" class="ar_reason" value="lp_optin_reason"/>					
					<input type="hidden" class="ar_email" value="lp_optin_email"/>
					<input type="hidden" class="ar_phone" value="lp_optin_phone"/>
					<input type="hidden" class="ar_custom_1" value="lp_optin_custom_1"/>
					<input type="hidden" class="ar_custom_2" value="lp_optin_custom_2"/>
					<input type="hidden" class="ar_custom_3" value="lp_optin_custom_3"/>
					<input type="hidden" class="ar_custom_4" value="lp_optin_custom_4"/>
					<input type="hidden" class="ar_custom_5" value="lp_optin_custom_5"/>
					<input type="hidden" class="ar_custom_6" value="lp_optin_custom_6"/>
					<input type="hidden" class="ar_custom_7" value="lp_optin_custom_7"/>
					<input type="hidden" class="ar_custom_8" value="lp_optin_custom_8"/>
					<input type="hidden" class="ar_custom_9" value="lp_optin_custom_9"/>
					<input type="hidden" class="ar_custom_10" value="lp_optin_custom_10"/>
					<input type="hidden" class="ar_custom_11" value="lp_optin_custom_11"/>
					<input type="hidden" class="ar_custom_12" value="lp_optin_custom_12"/>
					<input type="hidden" class="ar_custom_13" value="lp_optin_custom_13"/>
					<input type="hidden" class="ar_custom_14" value="lp_optin_custom_14"/>

					<input type="hidden" class="ar_custom_15" value="lp_optin_custom_15"/>
					<input type="hidden" class="ar_custom_16" value="lp_optin_custom_16"/>
					<input type="hidden" class="ar_custom_17" value="lp_optin_custom_17"/>
					<input type="hidden" class="ar_custom_18" value="lp_optin_custom_18"/>

					<input type="hidden" class="ar_utm_source" value="UTM Source">
					<input type="hidden" class="ar_utm" value="UTM (source+medium+campaign+term+content)">
					<input type="hidden" class="ar_privacy_policy" value="lp_optin_privacy_policy"/>
					<input type="hidden" class="ar_terms_and_conditions" value="lp_optin_terms_and_conditions"/>
					<input type="hidden" class="ar_mailing_list" value="lp_optin_mailing_list"/>

				</div>
				<div class="form-builder">
					<li class="wi-form-fieldblock wi-form-fieldblock-visible">
						<div class="field-block--table">
							<div class="field-block field-block--cell">
								<small class="sublabel" style="background: #0074A2; color: white; border: none;"><?php esc_html_e( 'Field Type (Visible):', 'webinar-ignition' ); ?></small>
								<input type="text" class="fieldblock field__ar-label" value="" disabled="disabled"/>
							</div>
							<div class="field-block field-block--cell">
								<small class="sublabel"><?php esc_html_e( 'Map to AR Form Field', 'webinar-ignition' ); ?> (<span></span>):</small>
								<select class="fieldblock field__ar-mapping">
									<option value=""><?php esc_html_e( '* Not mapped', 'webinar-ignition' ); ?></option>
								</select>
							</div>
						</div>
						<div class="field-block">
							<small id="placeHolderText" class="sublabel"><?php esc_html_e( 'Field label / placeholder:', 'webinar-ignition' ); ?></small>
							<input class="fieldblock field__label field__ar-placeholder" type="text"/>
						</div>
						<div class="field__actions">
							<label class="wi-required-ar-wrap" style="cursor:pointer;display:inline-flex;align-items:center;gap:6px;">
							<input type="checkbox" class="required_ar" style="width: 18px !important; height: 18px !important;">
							<span><?php esc_html_e( 'Required?', 'webinar-ignition' ); ?></span>
							</label>
							<!-- multi col code -->
							<!-- <input type="checkbox" class="new_row_ar" style="width: 18px !important; height: 18px !important; margin-left:15px;"> <span><?php // esc_html_e( 'Show in new row', 'webinar-ignition' ); ?></span> -->
							<a href="#" class="field__action js__fieldblock-remove field__action--remove"><?php esc_html_e( 'Remove', 'webinar-ignition' ); ?></a>
						</div>
						<div class="hidden">
							<input type="hidden" class="field__label-name"/>
							<input type="hidden" class="field__ar-name"/>
						</div>
					</li>


					<li class="wi-form-fieldblock wi-form-fieldblock-custom">
						<div class="field-block--table">
							<div class="field-block field-block--cell">
								<small class="sublabel" style="background: #0074A2; color: white; border: none;"><?php esc_html_e( 'Field Type (Visible):', 'webinar-ignition' ); ?></small>
								<input type="text" class="fieldblock field__ar-label" value="" disabled="disabled"/>
							</div>
							<div class="field-block field-block--cell">
								<small class="sublabel"><?php esc_html_e( 'Map to AR Form Field', 'webinar-ignition' ); ?> (<span></span>):</small>
								<select class="fieldblock field__ar-mapping">
									<option value=""><?php esc_html_e( '* Not mapped', 'webinar-ignition' ); ?></option>
								</select>
							</div>
						</div>
						<div class="field-block">
							<small id="placeHolderText" class="sublabel"><?php esc_html_e( 'Hidden Field Value:', 'webinar-ignition' ); ?></small>
							<input class="fieldblock field__label" type="text"/>
						</div>
						<div class="field__actions">
							<!--					<a href="#" class="field__action js_fieldblock-move field__action--move">Order</a>-->
							<a href="#" class="field__action js__fieldblock-remove field__action--remove"><?php esc_html_e( 'Remove', 'webinar-ignition' ); ?></a>
						</div>
						<div class="hidden">
							<input type="hidden" class="field__label-name"/>
							<input type="hidden" class="field__ar-name"/>
						</div>
					</li>

					<li class="wi-form-fieldblock wi-form-fieldblock-select">
						<div class="field-block--table">
							<div class="field-block field-block--cell">
								<small class="sublabel" style="background: #0074A2; color: white; border: none;"><?php esc_html_e( 'Field Type (Visible):', 'webinar-ignition' ); ?></small>
								<input type="text" class="fieldblock field__ar-label" value="" disabled="disabled"/>
							</div>
							<div class="field-block field-block--cell">
								<small class="sublabel"><?php esc_html_e( 'Map to AR Form Field', 'webinar-ignition' ); ?> (<span></span>):</small>
								<select class="fieldblock field__ar-mapping">
									<option value=""><?php esc_html_e( '* Not mapped', 'webinar-ignition' ); ?></option>
								</select>
							</div>
						</div>
						<div class="field-block">
							<small id="placeHolderText" class="sublabel"><?php esc_html_e( 'Field label:', 'webinar-ignition' ); ?></small>
							<input class="fieldblock field__label" type="text"/>
						</div>
						<div class="field-block">
							<small id="placeHolderText" class="sublabel"><?php esc_html_e( 'Field options:', 'webinar-ignition' ); ?></small>
							<textarea class="fieldblock field__options"></textarea>
							<p>
								<?php esc_html_e( 'Enter each dropdown option on a new line.', 'webinar-ignition' ); ?><br>

								<code><?php esc_html_e( 'Green', 'webinar-ignition' ); ?></code><br>
								<code><?php esc_html_e( 'Blue', 'webinar-ignition' ); ?></code><br>

								<?php esc_html_e( 'For more control, you may specify both a value (save to database) and label (visible in dropdown) like this:', 'webinar-ignition' ); ?><br>

								<code>AU :: <?php esc_html_e( 'Australia', 'webinar-ignition' ); ?></code><br>
								<code>US :: <?php esc_html_e( 'USA', 'webinar-ignition' ); ?></code><br>

								<?php esc_html_e( 'If you want allow empty value put like this:', 'webinar-ignition' ); ?><br>

								<code> :: -- <?php esc_html_e( 'select one', 'webinar-ignition' ); ?> -- </code><br>
								<code>green :: <?php esc_html_e( 'Green', 'webinar-ignition' ); ?></code><br>
								<code>blue :: <?php esc_html_e( 'Blue', 'webinar-ignition' ); ?></code><br>

								<strong>
									<a href="https://webinarignition.tawk.help/article/dropdown-fields-in-webinar-registration" target="_blank">
										<?php esc_html_e( 'Help?', 'webinar-ignition' ); ?>
									</a>
								</strong>
							</p>
						</div>
						<div class="field__actions">
							<label class="wi-required-ar-wrap" style="cursor:pointer;display:inline-flex;align-items:center;gap:6px;">
							<input type="checkbox" class="required_ar" style="width: 20px !important; height: 20px !important; margin-right:15px;">
							<span><?php esc_html_e( 'Required?', 'webinar-ignition' ); ?></span>
							</label>
							<a href="#" class="field__action js__fieldblock-remove field__action--remove"><?php esc_html_e( 'Remove', 'webinar-ignition' ); ?></a>
						</div>
						<div class="hidden">
							<input type="hidden" class="field__label-name"/>
							<input type="hidden" class="field__ar-name"/>
						</div>
					</li>

					<li class="wi-form-fieldblock wi-form-fieldblock-invisible">
						<div class="field-block--table">
							<div class="field-block field-block--cell">
								<small class="sublabel" style="background: #EEEEEE; color: #777777; border: none;" ><?php esc_html_e( 'Field Type (Hidden):', 'webinar-ignition' ); ?></small>
								<input type="text" class="fieldblock field__ar-label" value="" disabled="disabled"/>
							</div>
							<div class="field-block field-block--cell">
								<small class="sublabel"><?php esc_html_e( 'Map to AR Form Field', 'webinar-ignition' ); ?> (<span></span>):</small>
								<select class="fieldblock field__ar-mapping">
									<option value=""><?php esc_html_e( '* Not mapped', 'webinar-ignition' ); ?></option>
								</select>
							</div>
						</div>

						<div class="field__actions">

							<a href="#" class="field__action js__fieldblock-remove field__action--remove"><?php esc_html_e( 'Remove', 'webinar-ignition' ); ?></a>
						</div>
						<div class="hidden">
							<input type="hidden" class="field__label-name"/>
							<input type="hidden" class="field__ar-name"/>
						</div>
					</li>
				</div>
				<div class="form-builder-hidden-field">
					<div class="field-block--table field-group">
						<div class="field-block field-block--cell">
							<small class="sublabel"><?php esc_html_e( 'Field name:', 'webinar-ignition' ); ?></small>
							<input type="text" class="fieldblock fieldblock__name" value=""/>
						</div>
						<div class="field-block field-block--cell">
							<small class="sublabel"><?php esc_html_e( 'Field value:', 'webinar-ignition' ); ?></small>
							<input type="text" class="fieldblock fieldblock__value" value=""/>
						</div>
					</div>
				</div>
			</div>
			<section class="wi wi__ar_section extracted-form_fields">

				<h2><?php esc_html_e( 'Available Fields:', 'webinar-ignition' ); ?> </h2>
				<h3><?php esc_html_e( 'Visible Fields', 'webinar-ignition' ); ?></h3>
				<div class="wi-form-field">
					<span class="wi-field-add" data-hidden="false" data-name="ar_name"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'First Name field', 'webinar-ignition' ); ?>
				</div>
				<div class="wi-form-field">
					<span class="wi-field-add" data-hidden="false" data-name="ar_lname"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Last Name field', 'webinar-ignition' ); ?>
				</div>
				<div class="wi-form-field">
					<span class="wi-field-add" data-hidden="false" data-name="ar_salutation"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Title/Salutation field', 'webinar-ignition' ); ?>
				</div>
				<div class="wi-form-field">
					<span class="wi-field-add" data-hidden="false" data-name="ar_reason"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Participation Reason field', 'webinar-ignition' ); ?>
				</div>
				<div class="wi-form-field">
					<span class="wi-field-add" data-hidden="false" data-name="ar_email"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Email field', 'webinar-ignition' ); ?>
				</div>
				<div class="wi-form-field">
					<span class="wi-field-add" data-hidden="false" data-name="ar_phone"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Phone field', 'webinar-ignition' ); ?>
				</div>

				<div class="wi-form-field">
					<span class="wi-field-add" data-hidden="false" data-name="ar_privacy_policy"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Privacy Policy Checkbox', 'webinar-ignition' ); ?>
				</div>

				<div class="wi-form-field">
					<span class="wi-field-add" data-hidden="false" data-name="ar_terms_and_conditions"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Terms and Conditions Checkbox', 'webinar-ignition' ); ?>
				</div>

				<div class="wi-form-field">
					<span class="wi-field-add" data-hidden="false" data-name="ar_mailing_list"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Mailing List Checkbox', 'webinar-ignition' ); ?>
				</div>

				<div class="wi-form-field">
					<span class="wi-field-add" data-hidden="false" data-name="ar_custom_1"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Custom Field', 'webinar-ignition' ); ?>
				</div>

				<div class="wi-form-field">
					<span class="wi-field-add" data-hidden="false" data-name="ar_custom_2"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Custom Field', 'webinar-ignition' ); ?>
				</div>

				<div class="wi-form-field">
					<span class="wi-field-add" data-hidden="false" data-name="ar_custom_3"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Custom Field', 'webinar-ignition' ); ?>
				</div>

				<div class="wi-form-field">
					<span class="wi-field-add" data-hidden="false" data-name="ar_custom_4"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Custom Field', 'webinar-ignition' ); ?>
				</div>

				<div class="wi-form-field">
					<span class="wi-field-add" data-hidden="false" data-name="ar_custom_5"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Custom Checkbox Field', 'webinar-ignition' ); ?>
				</div>


				<div class="wi-form-field">
					<span class="wi-field-add" data-hidden="false" data-name="ar_custom_6"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Custom Checkbox Field', 'webinar-ignition' ); ?>
				</div>

				<div class="wi-form-field">
					<span class="wi-field-add" data-hidden="false" data-name="ar_custom_7"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Custom Textarea Field', 'webinar-ignition' ); ?>
				</div>


				<div class="wi-form-field">
					<span class="wi-field-add" data-hidden="false" data-name="ar_custom_15"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Dropdown Select Field', 'webinar-ignition' ); ?>
				</div>

				<div class="wi-form-field">
					<span class="wi-field-add" data-hidden="false" data-name="ar_custom_16"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Dropdown Select Field', 'webinar-ignition' ); ?>
				</div>

				<div class="wi-form-field">
					<span class="wi-field-add" data-hidden="false" data-name="ar_custom_17"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Dropdown Select Field', 'webinar-ignition' ); ?>
				</div>

				<div class="wi-form-field">
					<span class="wi-field-add" data-hidden="false" data-name="ar_custom_18"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Dropdown Select Field', 'webinar-ignition' ); ?>
				</div>


				<h3 style="margin-top: 20px;"><?php esc_html_e( 'Hidden Fields', 'webinar-ignition' ); ?></h3>
				<div class="wi-form-field wi-form-field-invisible">
					<span class="wi-field-add" data-hidden="false" data-name="ar_custom_8"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Custom Hidden Field', 'webinar-ignition' ); ?>
				</div>


				<div class="wi-form-field wi-form-field-invisible">
					<span class="wi-field-add" data-hidden="false" data-name="ar_custom_9"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Custom Hidden Field', 'webinar-ignition' ); ?>
				</div>

				<div class="wi-form-field wi-form-field-invisible">
					<span class="wi-field-add" data-hidden="false" data-name="ar_custom_10"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Custom Hidden Field', 'webinar-ignition' ); ?>
				</div>

				<div class="wi-form-field wi-form-field-invisible">
					<span class="wi-field-add" data-hidden="false" data-name="ar_custom_11"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Custom Hidden Field', 'webinar-ignition' ); ?>
				</div>

				<div class="wi-form-field wi-form-field-invisible">
					<span class="wi-field-add" data-hidden="false" data-name="ar_custom_12"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Custom Hidden Field', 'webinar-ignition' ); ?>
				</div>

				<div class="wi-form-field wi-form-field-invisible">
					<span class="wi-field-add" data-hidden="false" data-name="ar_custom_13"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Custom Hidden Field', 'webinar-ignition' ); ?>
				</div>

				<div class="wi-form-field wi-form-field-invisible">
					<span class="wi-field-add" data-hidden="false" data-name="ar_custom_14"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Custom Hidden Field', 'webinar-ignition' ); ?>
				</div>
				<div class="wi-form-field wi-form-field-invisible">
					<span class="wi-field-add" data-hidden="false" data-name="ar_webinar_title"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Webinar Title', 'webinar-ignition' ); ?>
				</div>
				<div class="wi-form-field wi-form-field-invisible">
					<span class="wi-field-add" data-hidden="false" data-name="ar_webinar_host"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Webinar Host', 'webinar-ignition' ); ?>
				</div>
				<div class="wi-form-field wi-form-field-invisible">
					<span class="wi-field-add" data-hidden="false" data-name="ar_webinar_url"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Webinar URL', 'webinar-ignition' ); ?>
				</div>
				<div class="wi-form-field wi-form-field-invisible">
					<span class="wi-field-add" data-hidden="false" data-name="ar_webinar_date"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Webinar Date', 'webinar-ignition' ); ?>
				</div>
				<div class="wi-form-field wi-form-field-invisible">
					<span class="wi-field-add" data-hidden="false" data-name="ar_webinar_time"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Webinar Time', 'webinar-ignition' ); ?>
				</div>
				<div class="wi-form-field wi-form-field-invisible">
					<span class="wi-field-add" data-hidden="false" data-name="ar_webinar_timezone"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Webinar Time Zone', 'webinar-ignition' ); ?>
				</div>
				<div class="wi-form-field wi-form-field-invisible">
					<span class="wi-field-add" data-hidden="false" data-name="ar_webinar_registration_date"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Webinar Registration Date', 'webinar-ignition' ); ?>
				</div>
				<div class="wi-form-field wi-form-field-invisible">
					<span class="wi-field-add" data-hidden="false" data-name="ar_webinar_registration_time"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Webinar Registration Time', 'webinar-ignition' ); ?>
				</div>
				<div class="wi-form-field wi-form-field-invisible">
					<span class="wi-field-add" data-hidden="false" data-name="ar_utm_source"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'UTM Source', 'webinar-ignition' ); ?>
				</div>
				<div class="wi-form-field wi-form-field-invisible">
					<span class="wi-field-add" data-hidden="false" data-name="ar_utm"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'UTM (source+medium+campaign+term+content)', 'webinar-ignition' ); ?>
				</div>
				<div class="wi-form-field wi-form-field-invisible">
					<span class="wi-field-add" data-hidden="false" data-name="ar_webinar_date_time"><?php esc_html_e( 'add', 'webinar-ignition' ); ?></span>
					<?php esc_html_e( 'Webinar Date & Time', 'webinar-ignition' ); ?>
				</div>
				
				<ul id="wi-available-fields" class="content"></ul>
				<div id="ar_available_mappings" class="hidden" data-mappings=""></div>
				<div class="clear"></div>
			</section>
			<section class="wi wi__ar_section form_builder">
				<h2><?php esc_html_e( 'Form Builder', 'webinar-ignition' ); ?></h2>
				<?php 
					if ( webinarignition_fs()->is__premium_only() ){
						if ( wi_plan_is_paid() ) { ?>
							<div class="field-block--table">
									<div class="field-block field-block--cell field-block--form-action">
										<label for="ar_url"><?php esc_html_e( 'Form Action URL:', 'webinar-ignition' ); ?></label>
										<input data-ar_web_firld="c_ar_url" type="text" id="ar_url"/>
									</div>
								<div class="field-block field-block--cell field-block--form-method">
									<label for="ar_method"><?php esc_html_e( 'Form Method:', 'webinar-ignition' ); ?></label>
									<select id="ar_method">
										<option value="post">POST</option>
										<option value="get">GET</option>
									</select>
								</div>
								<div class="wi-form-field" style="background: #EEEEEE; color: #777;">
									<span class="wi-field-set js__set-form-options" style="color: white;" ><?php esc_html_e( 'set', 'webinar-ignition' ); ?></span>
									<?php esc_html_e( 'Set Action URL and Method from raw html', 'webinar-ignition' ); ?>
								</div>
							</div>
				<?php }
				else{
					?>
					<div class="field-block field-block--cell field-block--form-action">
						<label for="ar_url"><?php esc_html_e( 'Form Action URL:', 'webinar-ignition' ); ?></label>
						<?php include WEBINARIGNITION_PATH . 'templates/notices/pro-notice.php'; ?> 
					</div>
					<?php
				}
			}else{
				?>
				<div class="field-block field-block--cell field-block--form-action">
					<label for="ar_url"><?php esc_html_e( 'Form Action URL:', 'webinar-ignition' ); ?></label>
					<?php include WEBINARIGNITION_PATH . 'templates/notices/pro-notice.php'; ?> 
				</div>
				<?php
			} ?>

					<div class="field-block">
					<label><?php esc_html_e( 'Form Fields:', 'webinar-ignition' ); ?> </label>
					<ul id="wi-form-builder" class="wi-form-builder">

						<li id="form-builder-gdpr-heading" class="wi-form-fieldblock-gdpr-combined" style="list-style:none;">
							<div class="editSection" style="padding:12px;border:1px solid #ddd;border-radius:6px;background:#f9f9f9;margin-bottom:12px;">

								<div class="inputTitle" style="border:none;width:100%;margin-bottom:8px;">
									<div class="inputTitleCopy"><h4><?php esc_html_e( 'GDPR Heading', 'webinar-ignition' ); ?></h4>
										<span style="margin-left:6px;background:#0074A2;color:#fff;font-size:11px;padding:2px 8px;border-radius:10px;font-weight:400;"><?php esc_html_e( 'auto-added', 'webinar-ignition' ); ?></span>
									</div>
									<div class="inputTitleHelp"><?php esc_html_e( 'Heading above the Privacy Policy checkbox on the registration form. Map the checkbox to your AR field below. The checkbox is appended at the end of the field list when visibility is not "Never". When it is shown, participants must accept it (required).', 'webinar-ignition' ); ?></div>
								</div>

								<div class="inputSection" style="width:100%;margin-bottom:14px;">
									<input class="inputField elem" placeholder="<?php esc_html_e( 'Ex. Please confirm the following', 'webinar-ignition' ); ?>" type="text" name="gdpr_heading" id="gdpr_heading" value="<?php echo ! empty( $webinar_data->gdpr_heading ) ? esc_html( $webinar_data->gdpr_heading ) : esc_html__( 'Please confirm the following', 'webinar-ignition' ); ?>">
								</div>

								<?php
								$wi_gvis = isset( $webinar_data->gdpr_field_visibility ) ? sanitize_key( (string) $webinar_data->gdpr_field_visibility ) : 'eu_only';
								if ( ! in_array( $wi_gvis, array( 'always', 'eu_only', 'never' ), true ) ) {
									$wi_gvis = 'eu_only';
								}
								$wi_pp_ar_map = property_exists( $webinar_data, 'ar_privacy_policy' ) && ! is_array( $webinar_data->ar_privacy_policy ) ? (string) $webinar_data->ar_privacy_policy : '';
								?>

								<div class="wi-gdpr-pp-ar-slot" style="width:100%;margin-bottom:14px;padding-top:10px;border-top:1px solid #e0e0e0;">
									<div class="field-block--table" style="margin-bottom:10px;">
										<div class="field-block field-block--cell">
											<small class="sublabel" style="background: #0074A2; color: white; border: none;"><?php esc_html_e( 'Field Type (Visible):', 'webinar-ignition' ); ?></small>
											<input type="text" class="fieldblock field__ar-label" value="<?php echo esc_attr( __( 'Privacy Policy', 'webinar-ignition' ) ); ?>" disabled="disabled"/>
										</div>
										<div class="field-block field-block--cell">
											<small class="sublabel"><?php esc_html_e( 'Map to AR Form Field', 'webinar-ignition' ); ?> (<span>optGDPR_PP</span>):</small>
											<select class="fieldblock field__ar-mapping" id="wi_gdpr_pp_ar_mapping" data-wi-initial-mapping="<?php echo esc_attr( $wi_pp_ar_map ); ?>">
												<option value=""><?php esc_html_e( '* Not mapped', 'webinar-ignition' ); ?></option>
											</select>
										</div>
									</div>
									<div class="hidden">
										<input type="hidden" class="field__ar-name" value="ar_privacy_policy" autocomplete="off" />
										<input type="hidden" class="field__label-name" value="lp_optin_privacy_policy" autocomplete="off" />
									</div>
								</div>

								<div style="width:100%;margin-bottom:14px;padding-top:10px;border-top:1px solid #e0e0e0;">
									<label style="display:block;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Privacy Policy checkbox', 'webinar-ignition' ); ?></label>
									<label style="display:block;font-size:12px;color:#555;margin-bottom:3px;"><?php esc_html_e( 'Label / link text (HTML allowed)', 'webinar-ignition' ); ?></label>
									<textarea name="lp_optin_privacy_policy" id="lp_optin_privacy_policy" rows="2" style="width:100%;box-sizing:border-box;font-size:13px;padding:6px 8px;border:1px solid #d0d0d0;border-radius:4px;resize:vertical;"><?php echo isset( $webinar_data->lp_optin_privacy_policy ) ? esc_textarea( $webinar_data->lp_optin_privacy_policy ) : ''; ?></textarea>
									<small style="color:#888;font-size:11px;"><?php
										/* translators: the placeholder is a noun (the name of the privacy policy document) that is translated on its own and cannot be declined. It is placed after the colon so it needs no case ending, no article and no particle in your language. */
										printf( esc_html__( 'e.g. I agree to: %s', 'webinar-ignition' ), '<a href="#">' . esc_html__( 'Privacy Policy', 'webinar-ignition' ) . '</a>' );
									?></small>
									<p class="wi-pp-required-hint" style="margin:10px 0 0;font-size:12px;color:#555;">
										<span class="wi-pp-hint-never" style="display:<?php echo 'never' === $wi_gvis ? 'inline' : 'none'; ?>;"><?php esc_html_e( 'Visibility is set to "Never": the checkbox is not shown and consent is not required. You can still edit the text and mapping for later use.', 'webinar-ignition' ); ?></span>
										<span class="wi-pp-hint-visible" style="display:<?php echo 'never' === $wi_gvis ? 'none' : 'inline'; ?>;"><?php esc_html_e( 'When the checkbox is shown on the registration form, participants must accept it (required). This matches your visibility setting below.', 'webinar-ignition' ); ?></span>
									</p>
									<input type="checkbox" id="wi_pp_required_toggle" class="required_ar" value="1" <?php checked( 'never' !== $wi_gvis ); ?> style="position:absolute;opacity:0;width:1px;height:1px;pointer-events:none;" tabindex="-1" aria-hidden="true" />
								</div>

								<div class="wi-gdpr-visibility-block" style="padding-top:12px;border-top:1px solid #e0e0e0;">
									<label style="font-weight:600;display:block;margin-bottom:4px;"><?php esc_html_e( 'Privacy Policy checkbox visibility', 'webinar-ignition' ); ?></label>
									<div class="inputTitleHelp" style="margin-bottom:8px;"><?php esc_html_e( 'Controls when the Privacy Policy checkbox appears on the registration form. "Privacy regions (EU/EEA/UK/CH, Brazil, Canada, US)" uses the visitor\'s browser timezone as a heuristic, not legal proof. If the webinar timezone you select for this webinar is in that region list, the checkbox is shown to all visitors. Visitors without JavaScript always see the checkbox.', 'webinar-ignition' ); ?></div>
									<?php
									$wi_gvis_opts = array(
										'always' => esc_html__( 'Always', 'webinar-ignition' ),
										'eu_only' => esc_html__( 'Privacy regions (EU/EEA/UK/CH, Brazil, Canada, US)', 'webinar-ignition' ),
										'never'  => esc_html__( 'Never', 'webinar-ignition' ),
									);
									?>
									<div class="wi-pp-vis-toggle-group">
									<?php foreach ( $wi_gvis_opts as $wi_gvis_val => $wi_gvis_label ) : ?>
										<label class="wi-pp-vis-toggle<?php echo $wi_gvis === $wi_gvis_val ? ' wi-pp-vis-toggle--active' : ''; ?>" style="display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:20px;cursor:pointer;border:2px solid <?php echo $wi_gvis === $wi_gvis_val ? '#0074A2' : '#d0d0d0'; ?>;background:<?php echo $wi_gvis === $wi_gvis_val ? '#0074A2' : '#f8f8f8'; ?>;color:<?php echo $wi_gvis === $wi_gvis_val ? '#fff' : '#333'; ?>;font-weight:<?php echo $wi_gvis === $wi_gvis_val ? '600' : '400'; ?>;font-size:13px;transition:all .15s;">
											<input type="radio" name="gdpr_field_visibility" value="<?php echo esc_attr( $wi_gvis_val ); ?>" <?php checked( $wi_gvis, $wi_gvis_val ); ?> style="display:none;" class="wi-pp-vis-radio" />
											<?php echo esc_html( $wi_gvis_label ); ?>
										</label>
									<?php endforeach; ?>
									</div>
								</div>

							</div>
						</li>
					</ul>

					<div class="wi-form-fields--hidden hidden">
						<div id="wi-form-hidden-fields" class="fieldblock__content"></div>
						<div class="field__actions">
							<a href="#" class="field__action js__fieldblock-remove field__action--remove"> <?php esc_html_e( 'Remove Hidden Fields', 'webinar-ignition' ); ?></a>
						</div>
					</div>
				</div>
				<div class="clear"></div>
			</section>
			<div id="ar-settings" class="hidden ar-integration-settings">
				<?php
				$_props = array(
					'ar_url',
					'ar_method',
					'ar_name',
					'ar_lname',
					'ar_salutation',
					'ar_reason',
					'ar_phone',
					'ar_email',
					'ar_privacy_policy',
					'ar_terms_and_conditions',
					'ar_mailing_list',
					'ar_webinar_title',
					'ar_webinar_url',
					'ar_webinar_date',
					'ar_webinar_time',
					'ar_webinar_timezone',
					'ar_webinar_registration_date',
					'ar_webinar_registration_time',
					'ar_utm_source',
					'ar_utm',
					'ar_webinar_date_time',
					'ar_webinar_host',
					'ar_hidden',
					'lp_optin_name',
					'lp_optin_lname',
					'lp_optin_salutation',
					'lp_optin_reason',
					'lp_optin_email',
					'lp_webinar_host',
					'lp_optin_phone',
					'lp_optin_privacy_policy',
					'lp_optin_terms_and_conditions',
					'lp_optin_mailing_list',
					'ar_fields_order',
					'ar_required_fields',
					'ar_new_row_fields',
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

					'lp_optin_custom_1',
					'lp_optin_custom_2',
					'lp_optin_custom_3',
					'lp_optin_custom_4',
					'lp_optin_custom_5',
					'lp_optin_custom_6',
					'lp_optin_custom_7',
					'lp_optin_custom_8',
					'lp_optin_custom_9',
					'lp_optin_custom_10',
					'lp_optin_custom_11',
					'lp_optin_custom_12',
					'lp_optin_custom_13',
					'lp_optin_custom_14',

					'lp_optin_custom_15',
					'lp_optin_custom_16',
					'lp_optin_custom_17',
					'lp_optin_custom_18',

					'lp_optin_custom_select_15',
					'lp_optin_custom_select_16',
					'lp_optin_custom_select_17',
					'lp_optin_custom_select_18',

				);
				foreach ( $_props as $_prop ) {
					if ( property_exists( $webinar_data, $_prop ) ) {
						if ( ! is_array( $webinar_data->$_prop ) ) {
							if ( false !== strpos( $_prop, 'lp_optin_custom_select' ) ) {
								?>
								<textarea name="<?php echo esc_attr( $_prop ); ?>"><?php echo wp_kses_post( htmlentities( $webinar_data->$_prop, ENT_QUOTES, 'UTF-8' ) ); ?></textarea>
								<?php
							} else {
								?>
								<input type="hidden" name="<?php echo esc_attr( $_prop ); ?>"
										value="<?php echo wp_kses_post( htmlentities( $webinar_data->$_prop, ENT_QUOTES, 'UTF-8' ) ); ?>"/>
								<?php
							}
							?>
							<?php
						} else {
							foreach ( $webinar_data->$_prop as $_key => $_val ) {
								?>
								<input type="hidden" name="<?php echo esc_attr( $_prop ); ?>[<?php echo esc_attr( $_key ); ?>]"
										value="<?php echo wp_kses_post( htmlentities( $_val, ENT_QUOTES, 'UTF-8' ) ); ?>"/>
								<?php
							}
						}//end if
					}//end if
				}//end foreach
				?>
			</div>
		</div>

		<?php
		webinarignition_display_option(
			$input_get['id'],
			$webinar_data->ar_custom_date_format,
			esc_html__( 'Custom Date Format', 'webinar-ignition' ),
			'ar_custom_date_format',
			esc_html__( 'By default the AR form will submit date values in MM-DD-YYYY format and in most cases you can leave this at the default setting. But if your AR service requires you to use a different format, you can change it here.', 'webinar-ignition' ),
			'MM-DD-YYYY [MM-DD-YYYY], DD-MM-YYYY [DD-MM-YYYY], YYYY-MM-DD [YYYY-MM-DD]'
		);

		// A254 — 2-step AR test checklist (server + iframe). Replaces single button.
		// --------------------------------------------------------------------------------------
		$wi_ar_test_url = add_query_arg( 'artest', 1, WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'registration' ) );
		$wi_server_ok   = isset( $webinar_data->server_test_ok ) ? (string) $webinar_data->server_test_ok : '';
		$wi_iframe_ok   = isset( $webinar_data->iframe_test_ok ) ? (string) $webinar_data->iframe_test_ok : '';
		$wi_server_msg  = isset( $webinar_data->server_test_message ) ? (string) $webinar_data->server_test_message : '';
		$wi_iframe_at   = isset( $webinar_data->iframe_test_confirmed_at ) ? (int) $webinar_data->iframe_test_confirmed_at : 0;
		// A258 — Both cards show "Last tested: X ago" via human_time_diff(); ar_test_last_run is set in wi_ajax_test_ar_connection on success AND failure.
		$wi_server_at   = isset( $webinar_data->ar_test_last_run ) ? (int) $webinar_data->ar_test_last_run : 0;
		$wi_server_confirmed_at = isset( $webinar_data->server_test_confirmed_at ) ? (int) $webinar_data->server_test_confirmed_at : 0;
		$wi_esp_site_pref = ( ! empty( $webinar_data->ar_url ) && function_exists( 'wi_ar_get_esp_site_pref' ) ) ? wi_ar_get_esp_site_pref( (string) $webinar_data->ar_url ) : null;
		$wi_esp_host = ( ! empty( $webinar_data->ar_url ) && function_exists( 'wi_ar_get_esp_host_from_url' ) ) ? wi_ar_get_esp_host_from_url( (string) $webinar_data->ar_url ) : '';
		$wi_icon = function( $state ) {
			if ( '1' === (string) $state ) {
				return '<span style="color:#138a36; font-size:20px; line-height:1;">&#10003;</span>';
			}
			if ( 'fail' === (string) $state ) {
				return '<span style="color:#b32d2e; font-size:20px; line-height:1;">&#10007;</span>';
			}
			return '<span style="color:#bbb; font-size:20px; line-height:1;">&#9675;</span>';
		};
		?>
<style>
.wi-ar-test-card{border:1px solid #e0e0e0;border-radius:5px;padding:12px 14px;margin:6px 0;background:#fafafa}
.wi-ar-test-card .wi-ar-test-head{display:flex;align-items:center;gap:8px;margin-bottom:6px}
.wi-ar-test-card .wi-ar-test-head strong{font-size:14px}
.wi-ar-test-card .wi-ar-test-desc{margin-left:28px;color:#666;font-size:12px;margin-bottom:8px}
.wi-ar-test-btn{padding:10px 20px;background:#e64f1d;color:#fff;border:none;border-radius:5px;cursor:pointer;font-size:14px;font-weight:600;line-height:1.4;text-shadow:none !important;margin-left:28px}
.wi-ar-test-btn:disabled{opacity:0.6;cursor:wait}
.wi-ar-test-card .wi-ar-test-status{margin-left:10px;font-size:12px;color:#666}
.wi-ar-iframe-confirm-row{margin-top:10px;margin-left:28px;display:none;padding:8px 10px;background:#fff8e1;border:1px solid #ffd76b;border-radius:3px;font-size:12px}
.wi-ar-test-card.iframe-running .wi-ar-iframe-confirm-row{display:block}
.wi-ar-server-confirm-row{margin-top:10px;margin-left:28px;display:none;padding:8px 10px;background:#fff8e1;border:1px solid #ffd76b;border-radius:3px;font-size:12px}
.wi-ar-test-card.server-running .wi-ar-server-confirm-row{display:block}
.wi-ar-esp-site-hint{margin:8px 0 10px 0;padding:8px 10px;background:#eef6ff;border:1px solid #b8d4f0;border-radius:3px;font-size:12px;color:#1d4f7a}
.wi-ar-confirm-btn{padding:6px 12px;background:#138a36;color:#fff;border:none;border-radius:3px;cursor:pointer;font-size:12px;font-weight:600;margin-left:6px;text-shadow:none !important}
.wi-ar-confirm-btn.no{background:#b32d2e}
.wi-ar-confirm-btn:disabled{opacity:0.45;cursor:not-allowed}
.wi-ar-fail-help{display:none;margin-top:10px;margin-left:28px;padding:8px 10px;background:#fff8e1;border:1px solid #ffd76b;border-radius:3px;font-size:12px;color:#333}
.wi-ar-iframe-fallback-nudge{display:none;margin:8px 0 8px 28px;padding:8px 10px;background:#eef6ff;border:1px solid #b8d4f0;border-radius:3px;font-size:12px;color:#1d4f7a}
.wi-ar-test-card.wi-ar-iframe-nudged{border-color:#0074A2;box-shadow:0 0 0 1px #0074A2}
</style>
<div class="wi-banner-wrap">
		<?php
		webinarignition_display_info(
			esc_html__( 'AR Integration Help', 'webinar-ignition' ),
			esc_html__( 'Run both tests to verify your AR integration setup. The server test confirms direct POST works (fast register → thank-you redirect). The iframe test confirms browser-side submission (legacy fallback).', 'webinar-ignition' )
		);
		?>
		<div id="wi-ar-setup-summary" class="wi-ar-setup-summary" hidden aria-live="polite"></div>
		<div class="wi-ar-test-checklist" id="wi-ar-test-checklist" style="margin:8px 0;">

			<div class="wi-ar-test-card<?php echo ( 'pending' === $wi_server_ok ) ? ' server-running' : ''; ?>" id="wi_ar_card_server">
				<div class="wi-ar-test-head">
					<span class="wi-ar-test-icon" id="wi_test_server_icon"><?php echo wp_kses_post( $wi_icon( $wi_server_ok ) ); ?></span>
					<strong><?php esc_html_e( 'Server-side test', 'webinar-ignition' ); ?></strong>
				</div>
				<div class="wi-ar-test-desc"><?php esc_html_e( 'Direct POST from this WordPress server to your AR URL. Required for fast (server-mode) lead transfer.', 'webinar-ignition' ); ?></div>
				<button type="button" id="wi_test_ar" data-test-mode="server" class="wi-ar-test-btn"><?php esc_html_e( 'Save & Test AR Integration', 'webinar-ignition' ); ?></button>
				<span class="wi-ar-test-status" id="wi_test_server_status">
					<?php
					// A258 — show relative time ("3 mins ago") instead of UTC stamp.
					$wi_server_ago = ( $wi_server_at > 0 ) ? WebinarignitionManager::webinarignition_human_time_diff( $wi_server_at, time() ) : '';
					if ( '1' === $wi_server_ok && $wi_server_at > 0 ) {
						/* translators: 1: human-readable time difference, 2: HTTP status snippet */
						printf( esc_html__( 'Last tested: %1$s ago, %2$s', 'webinar-ignition' ), esc_html( $wi_server_ago ), esc_html( $wi_server_msg ) );
					} elseif ( 'pending' === $wi_server_ok && $wi_server_at > 0 ) {
						/* translators: 1: human-readable time difference, 2: HTTP status snippet */
						printf( esc_html__( 'Last tested: %1$s ago. Awaiting your confirmation (%2$s)', 'webinar-ignition' ), esc_html( $wi_server_ago ), esc_html( $wi_server_msg ) );
					} elseif ( 'fail' === $wi_server_ok && $wi_server_at > 0 ) {
						/* translators: 1: human-readable time difference, 2: failure reason */
						printf( esc_html__( 'Last tested: %1$s ago. Failed (%2$s)', 'webinar-ignition' ), esc_html( $wi_server_ago ), esc_html( $wi_server_msg ) );
					} else {
						esc_html_e( 'Last tested: never', 'webinar-ignition' );
					}
					?>
				</span>
				<div class="wi-ar-server-confirm-row">
					<?php esc_html_e( 'Check your ESP list for the test contact (email starts with srv-). Did it arrive?', 'webinar-ignition' ); ?>
					<button type="button" class="wi-ar-confirm-btn" data-confirm-type="server" data-result="success" data-webinar-id="<?php echo esc_attr( (string) ( isset( $webinar_data->id ) ? (int) $webinar_data->id : 0 ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wi_save_lead_transfer_mode' ) ); ?>"><?php esc_html_e( 'Yes &#10003;', 'webinar-ignition' ); ?></button>
					<button type="button" class="wi-ar-confirm-btn no" data-confirm-type="server" data-result="fail" data-webinar-id="<?php echo esc_attr( (string) ( isset( $webinar_data->id ) ? (int) $webinar_data->id : 0 ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wi_save_lead_transfer_mode' ) ); ?>"><?php esc_html_e( 'No &#10007;', 'webinar-ignition' ); ?></button>
				</div>
			</div>

			<div class="wi-ar-test-card" id="wi_ar_card_iframe" data-test-url="<?php echo esc_attr( $wi_ar_test_url ); ?>">
				<div class="wi-ar-test-head">
					<span class="wi-ar-test-icon" id="wi_test_iframe_icon"><?php echo wp_kses_post( $wi_icon( $wi_iframe_ok ) ); ?></span>
					<strong><?php esc_html_e( 'Iframe-mode test', 'webinar-ignition' ); ?></strong>
				</div>
				<div class="wi-ar-test-desc"><?php esc_html_e( 'Opens a test registration in a new tab. Visually confirms the legacy browser-side iframe submission works (compatibility fallback).', 'webinar-ignition' ); ?></div>
				<div class="wi-ar-iframe-fallback-nudge" id="wi_ar_iframe_fallback_nudge" aria-live="polite"><?php esc_html_e( 'Server mode looks good. Recommended: run the iframe test below as a fallback if server delivery ever fails.', 'webinar-ignition' ); ?></div>
				<button type="button" id="wi_test_ar_iframe" data-test-mode="iframe" class="wi-ar-test-btn"><?php esc_html_e( 'Save & Test AR Integration', 'webinar-ignition' ); ?></button>
				<span class="wi-ar-test-status" id="wi_test_iframe_status">
					<?php
					// A258 — same relative format as server card.
					$wi_iframe_ago = ( $wi_iframe_at > 0 ) ? WebinarignitionManager::webinarignition_human_time_diff( $wi_iframe_at, time() ) : '';
					if ( '1' === $wi_iframe_ok && $wi_iframe_at > 0 ) {
						/* translators: %s: human-readable time difference */
						printf( esc_html__( 'Last tested: %s ago', 'webinar-ignition' ), esc_html( $wi_iframe_ago ) );
					} elseif ( 'fail' === $wi_iframe_ok && $wi_iframe_at > 0 ) {
						/* translators: %s: human-readable time difference */
						printf( esc_html__( 'Last tested: %s ago. Marked failed', 'webinar-ignition' ), esc_html( $wi_iframe_ago ) );
					} else {
						esc_html_e( 'Last tested: never', 'webinar-ignition' );
					}
					?>
				</span>
				<div class="wi-ar-iframe-confirm-row">
					<?php esc_html_e( 'In the new tab, click Register and watch for the "AR data submitted!" modal. Did the lead reach its goal?', 'webinar-ignition' ); ?>
					<button type="button" class="wi-ar-confirm-btn" data-confirm-type="iframe" data-result="success" data-webinar-id="<?php echo esc_attr( (string) ( isset( $webinar_data->id ) ? (int) $webinar_data->id : 0 ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wi_save_lead_transfer_mode' ) ); ?>"><?php esc_html_e( 'Yes &#10003;', 'webinar-ignition' ); ?></button>
					<button type="button" class="wi-ar-confirm-btn no" data-confirm-type="iframe" data-result="fail" data-webinar-id="<?php echo esc_attr( (string) ( isset( $webinar_data->id ) ? (int) $webinar_data->id : 0 ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wi_save_lead_transfer_mode' ) ); ?>"><?php esc_html_e( 'No &#10007;', 'webinar-ignition' ); ?></button>
				</div>
			</div>

		</div>
		<?php

		// A263 — Site-level ESP host hint (provider memory, not per form URL).
		if ( $wi_esp_site_pref && ! empty( $wi_esp_host ) && ! empty( $wi_esp_site_pref['mode'] ) ) {
			$wi_pref_mode_label = ( 'server' === $wi_esp_site_pref['mode'] )
				? esc_html__( 'Server (fast)', 'webinar-ignition' )
				: esc_html__( 'Iframe (browser)', 'webinar-ignition' );
			$wi_pref_ago = ! empty( $wi_esp_site_pref['verified_at'] ) ? WebinarignitionManager::webinarignition_human_time_diff( (int) $wi_esp_site_pref['verified_at'], time() ) : '';
			?>
			<div class="wi-ar-esp-site-hint" id="wi_ar_esp_site_hint">
				<?php
				if ( $wi_pref_ago ) {
					/* translators: 1: ESP host, 2: mode label, 3: time ago */
					printf( esc_html__( 'On this site, provider %1$s worked best with %2$s mode (confirmed %3$s ago). You can still run both tests.', 'webinar-ignition' ), esc_html( $wi_esp_host ), esc_html( $wi_pref_mode_label ), esc_html( $wi_pref_ago ) );
				} else {
					/* translators: 1: ESP host, 2: mode label */
					printf( esc_html__( 'On this site, provider %1$s worked best with %2$s mode. You can still run both tests.', 'webinar-ignition' ), esc_html( $wi_esp_host ), esc_html( $wi_pref_mode_label ) );
				}
				?>
			</div>
			<?php
		}

		// A246 — Lead Transfer Mode UI (Mode dropdown, status, nudge, fallback notice).
		$wi_lead_mode      = isset( $webinar_data->lead_transfer_mode ) ? (string) $webinar_data->lead_transfer_mode : 'iframe';
		$wi_test_last_run  = isset( $webinar_data->ar_test_last_run ) ? (int) $webinar_data->ar_test_last_run : 0;
		$wi_test_last_res  = isset( $webinar_data->ar_test_last_result ) ? (string) $webinar_data->ar_test_last_result : '';
		$wi_fallback_on    = ! empty( $webinar_data->ar_fallback_activated );
		$wi_ar_updated_at  = isset( $webinar_data->ar_url_updated_at ) ? (int) $webinar_data->ar_url_updated_at : 0;
		$wi_show_nudge     = ( ! empty( $webinar_data->ar_url ) ) && ( 0 === $wi_test_last_run || $wi_ar_updated_at > $wi_test_last_run );
		$wi_webinar_id     = isset( $webinar_data->id ) ? (int) $webinar_data->id : ( isset( $input_get['id'] ) ? (int) $input_get['id'] : 0 );
		?>

		<?php if ( $wi_fallback_on ) : // P6.8 Auto-Fallback notice ?>
			<div class="notice notice-warning" style="margin: 10px 0; padding: 10px 14px; border-left: 4px solid #d63638;">
				<p style="margin: 0 0 4px 0;"><strong><?php esc_html_e( 'Auto-fallback to iframe mode is active for this webinar.', 'webinar-ignition' ); ?></strong></p>
				<p style="margin: 0; font-size: 13px;">
					<?php esc_html_e( 'WebinarIgnition switched this webinar to iframe-mode because the AR server was unreachable for 5 consecutive lead deliveries. No leads were lost. Iframe is active. Test the connection again to switch back to server-mode.', 'webinar-ignition' ); ?>
					<a href="#wi_test_ar" class="wi-jump-test-btn" style="margin-left:6px; font-weight:600;"><?php esc_html_e( 'Jump to test button', 'webinar-ignition' ); ?> &darr;</a>
				</p>
			</div>
		<?php endif; ?>

		<?php if ( $wi_show_nudge ) : // P6.5 Nudge ?>
			<div class="notice notice-info" style="margin: 10px 0; padding: 10px 14px; border-left: 4px solid #0073aa;">
				<p style="margin: 0; font-size: 13px;">
					<strong><?php esc_html_e( 'AR connection not yet tested for current URL.', 'webinar-ignition' ); ?></strong>
					<?php esc_html_e( 'Click the test button below to verify delivery and get a Server vs. iframe recommendation.', 'webinar-ignition' ); ?>
					<a href="#wi_test_ar" class="wi-jump-test-btn" style="margin-left:6px; font-weight:600;"><?php esc_html_e( 'Test now', 'webinar-ignition' ); ?> &darr;</a>
				</p>
			</div>
		<?php endif; ?>

		<div class="wi-lead-transfer-mode-row" style="margin: 10px 0; padding: 10px 14px; background:#fafafa; border: 1px solid #e5e5e5; border-radius: 4px;">
			<label for="wi_lead_transfer_mode_select" style="font-weight:600; display:block; margin-bottom:6px;">
				<?php esc_html_e( 'Lead Transfer Mode:', 'webinar-ignition' ); ?>
			</label>
			<select id="wi_lead_transfer_mode_select" name="lead_transfer_mode" data-webinar-id="<?php echo esc_attr( (string) $wi_webinar_id ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wi_save_lead_transfer_mode' ) ); ?>" style="min-width:280px;">
				<option value="iframe" <?php selected( 'iframe', $wi_lead_mode ); ?>><?php esc_html_e( 'iframe (classic, max compatibility)', 'webinar-ignition' ); ?></option>
				<option value="server" <?php selected( 'server', $wi_lead_mode ); ?>><?php esc_html_e( 'server (fast, AS retry queue, iframe fallback)', 'webinar-ignition' ); ?></option>
			</select>
			<span id="wi_lead_transfer_mode_status" style="margin-left:10px; font-size:12px; color:#666;">
				<?php
				// A256 — show last actual lead-transfer event (server or iframe mode),
				// stamped on webinarignition_lead_added in inc/wi-lead-async.php.
				$wi_last_send = function_exists( 'wi_get_ar_last_lead_sent_at' )
					? wi_get_ar_last_lead_sent_at( (int) $webinar_data->id, $webinar_data )
					: ( isset( $webinar_data->ar_last_lead_sent_at ) ? (int) $webinar_data->ar_last_lead_sent_at : 0 );
				if ( $wi_last_send > 0 ) {
					/* translators: %s: human-readable time difference, e.g. "3 hours" */
					printf( esc_html__( 'Last send: %s ago', 'webinar-ignition' ),
						esc_html( WebinarignitionManager::webinarignition_human_time_diff( $wi_last_send, time() ) )
					);
				} else {
					esc_html_e( 'Last send: never', 'webinar-ignition' );
				}
				?>
			</span>

			<div style="margin-top:8px; padding:8px 10px; background:#fff8e1; border:1px solid #ffd76b; border-radius:3px; font-size:12px;">
				<?php
				printf(
					/* translators: %s: opening anchor tag to webhook settings; closes with </a> */
					esc_html__( 'Webhooks do NOT delay the reg → thank-you redirect. Webhook deliveries run asynchronously after the redirect. %1$sSet them up here.%2$s', 'webinar-ignition' ),
					'<a href="' . esc_url( admin_url( 'admin.php?page=webinarignition_settings&tab=webhooks' ) ) . '" target="_blank" rel="noopener">',
					'</a>'
				);
				?>
			</div>
		</div>
		</div>

		<?php
		// --------------------------------------------------------------------------------------
		webinarignition_display_option(
			$input_get['id'],
			$webinar_data->lp_optin_button,
			esc_html__( 'Optin Button Style', 'webinar-ignition' ),
			'lp_optin_button',
			esc_html__( 'You can choose between our optin button or your own custom image optin button...', 'webinar-ignition' ),
			esc_html__( 'CSS Button', 'webinar-ignition' ) . ' [color],' . esc_html__( 'Custom Image Button', 'webinar-ignition' ) . ' [image]'
		);
		?>

		<div class="lp_optin_button" id="lp_optin_button_color">
			<?php
			webinarignition_display_color(
				$input_get['id'],
				$webinar_data->lp_optin_btn_color,
				esc_html__( 'Opt-in/Registration Button Background Color Overwrite', 'webinar-ignition' ),
				'lp_optin_btn_color',
				esc_html__( 'This is the color you want the opt-in button to be. By default, it use FSE-Gutenberg color.', 'webinar-ignition' ),
				'#74BB00'
			);
			?>
		</div>

		<div class="lp_optin_button" id="lp_optin_button_image" style="display:none;">
			<?php
			webinarignition_display_field_image_upd(
				$input_get['id'],
				$webinar_data->lp_optin_btn_image,
				esc_html__( 'Custom Button Image URL', 'webinar-ignition' ),
				'lp_optin_btn_image',
				esc_html__( 'This is the url for your custom optin button, for best results, it should be 327px wide...', 'webinar-ignition' ),
				esc_html__( 'http://yoursite.com/custom-optin-image.png', 'webinar-ignition' )
			);
			?>
		</div>

		<?php
		webinarignition_display_field(
			$input_get['id'],
			$webinar_data->lp_optin_btn,
			esc_html__( 'Optin Button Copy', 'webinar-ignition' ),
			'lp_optin_btn',
			esc_html__( 'This is the text that is shown on the optin button...', 'webinar-ignition' ),
			esc_html__( 'e.g. Register For The Webinar', 'webinar-ignition' )
		);

		webinarignition_display_field(
			$input_get['id'],
			isset( $webinar_data->lp_optin_btn_short ) ? $webinar_data->lp_optin_btn_short : '',
			esc_html__( 'Short Button Copy (mobile)', 'webinar-ignition' ),
			'lp_optin_btn_short',
			esc_html__( 'Shown on phones — one word, max ~9 characters.', 'webinar-ignition' ),
			esc_html__( 'e.g. Register', 'webinar-ignition' )
		);

		// Pages built from the current registration templates carry this line as an editable
		// paragraph, and the form then stays silent — so the input below would change nothing.
		// Point the host at the page instead of showing a dead field. Campaigns whose pages do
		// not carry the marker keep the field unchanged.
		$wi_spam_note_page_id = function_exists( 'wi_registration_privacy_note_page_id' )
			? wi_registration_privacy_note_page_id( $input_get['id'] )
			: 0;
		if ( $wi_spam_note_page_id > 0 ) {
			$wi_spam_note_edit_url = get_edit_post_link( $wi_spam_note_page_id );
			?>
			<div class="editSection">
				<div class="inputTitle">
					<div class="inputTitleCopy"><?php echo esc_html__( 'Optin Spam Notice', 'webinar-ignition' ); ?></div>
					<div class="inputTitleHelp"><?php echo esc_html_x( 'This text now lives on your registration page. Edit it there.', 'admin_ui', 'webinar-ignition' ); ?></div>
				</div>
				<div class="inputSection">
					<?php if ( $wi_spam_note_edit_url ) : ?>
						<a href="<?php echo esc_url( $wi_spam_note_edit_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html_x( 'Edit registration page', 'admin_ui', 'webinar-ignition' ); ?></a>
					<?php else : ?>
						<?php echo esc_html_x( 'Open your registration page in the block editor to change it.', 'admin_ui', 'webinar-ignition' ); ?>
					<?php endif; ?>
				</div>
				<br clear="left">
			</div>
			<?php
		} else {
			webinarignition_display_field(
				$input_get['id'],
				$webinar_data->lp_optin_spam,
				esc_html__( 'Optin Spam Notice', 'webinar-ignition' ),
				'lp_optin_spam',
				esc_html__( 'This is the spam notice that is shown under the optin area... Helps a lot for conversion rates...', 'webinar-ignition' ),
				esc_html__( 'e.g. * Your data is safe with us *', 'webinar-ignition' )
			);
		}

		webinarignition_display_wpeditor(
			$input_get['id'],
			$webinar_data->lp_optin_closed,
			esc_html__( 'Optin Closed Message', 'webinar-ignition' ),
			'lp_optin_closed',
			esc_html__( 'This is message displayed when the webinar registration is closed.', 'webinar-ignition' ),
			'content'
		);

		webinarignition_display_option(
			$input_get['id'],
			$webinar_data->custom_ty_url_state,
			esc_html__( 'Thank You URL', 'webinar-ignition' ),
			'custom_ty_url_state',
			esc_html__( 'You can choose to keep default WebinarIgnition confirmation page, or redirect users to a custom URL.', 'webinar-ignition' ),
			esc_html__( 'Keep Default', 'webinar-ignition' ) . ' [hide],' . esc_html__( 'Custom URL', 'webinar-ignition' ) . ' [show]'
		);
		?>
		<div class="custom_ty_url_state" id="custom_ty_url_state_show" style="display: none;">
			<?php
			webinarignition_display_field(
				$input_get['id'],
				$webinar_data->custom_ty_url,
				esc_html__( 'Custom Thank You URL', 'webinar-ignition' ),
				'custom_ty_url',
				esc_html__( 'Instead of redirecting the user to the WebinarIgnition confirmation page, the user will be redirected to a custom thank you page that you define here.', 'webinar-ignition' ),
				'http://google.com'
			);
			?>
		</div>

		<?php
		webinarignition_display_option(
			$input_get['id'],
			isset( $webinar_data->get_registration_notices_state ) ? $webinar_data->get_registration_notices_state : '',
			esc_html__( 'Get Registration Notices', 'webinar-ignition' ),
			'get_registration_notices_state',
			esc_html__( 'You can choose to receive an email notification whenever someone registers.', 'webinar-ignition' ),
			esc_html__( 'disabled', 'webinar-ignition' ) . ' [hide],' . esc_html__( 'enabled', 'webinar-ignition' ) . ' [show]'
		);
		?>
		<div class="get_registration_notices_state" id="get_registration_notices_state_show" style="display: none;">
			<?php 
			if ( webinarignition_fs()->is__premium_only() ){
				if ( wi_plan_is_paid() ) { ?>
					<?php
					webinarignition_display_field(
						$input_get['id'],
						function_exists( 'wi_registration_notice_display_value' ) ? wi_registration_notice_display_value( $webinar_data ) : ( isset( $webinar_data->registration_notice_email ) ? $webinar_data->registration_notice_email : '' ),
						esc_html__( 'Notification Email', 'webinar-ignition' ),
						'registration_notice_email',
						esc_html__( 'Multiple email addresses possible, e.g. webinar@example.com, host@example.com. If left empty while enabled, your account email is used.', 'webinar-ignition' ),
						esc_html__( 'webinar@example.com, host@example.com', 'webinar-ignition' )
					);
					?>
				<?php }
				else{
					?>
					<div class="editSection">
						<div class="inputSection">
							<?php 
							include WEBINARIGNITION_PATH . 'templates/notices/pro-notice.php'; 
							?> 
						</div>
						<br clear="left">
					</div>
					<?php
				}
			}else{
					?>
				<div class="editSection">
					<div class="inputSection">
						<?php 
						include WEBINARIGNITION_PATH . 'templates/notices/pro-notice.php'; 
						?> 
					</div>
					<br clear="left">
				</div>
				<?php
				} ?>	
		</div>
	</div>

</div>