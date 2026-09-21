<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
?>
<div class="tabber wi-notifications-tab" id="tab8" style="display: none;">

<?php

$input_get = array(
	'id' => isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : null
); 
$show_webinarignition_footer_logo = get_option( 'show_webinarignition_footer_logo' );
$default_local_email_footer       = '<table border="0" cellpadding="10" cellspacing="0" width="700" id="template_footer"><tr><td valign="top"><table border="0" cellpadding="10" cellspacing="0" width="100%">';
if ( get_option( 'webinarignition_show_footer_branding' ) ) {
	$default_local_email_footer .= '<tr> <td colspan="2" valign="middle" class="credit"><a href="';
	$default_local_email_footer .= get_option( 'webinarignition_affiliate_link' );
	$default_local_email_footer .= '<p>';
	$default_local_email_footer .= get_option( 'webinarignition_branding_copy' );
	$default_local_email_footer .= '</p>';

	if ( ( 'yes' === $show_webinarignition_footer_logo ) || wp_validate_boolean( $show_webinarignition_footer_logo ) ) {
		$default_local_email_footer .= '<img border="0" class="welogo" src="';
		$default_local_email_footer .= WEBINARIGNITION_URL . 'images/wi-logo.png" ';
		$default_local_email_footer .= 'width="284">';
	}

	$default_local_email_footer .= ' </a> </td></tr>';

}

$default_local_email_footer .= '</table></td></tr></table>';

global $current_user;

?>
	<div class="titleBar">
		<h2><?php esc_html_e( 'Webinar Notification Setting:', 'webinar-ignition' ); ?></h2>

		<p><?php esc_html_e( 'Here you can manage the notification emails & txt for the webinar...', 'webinar-ignition' ); ?></p>
	</div>

	<?php
	if ( function_exists( 'wi_webinar_sandbox_render_tab8_panel' ) && ! empty( $input_get['id'] ) ) {
		wi_webinar_sandbox_render_tab8_panel( $webinar_data, absint( $input_get['id'] ) );
	}
	?>

	<?php
	// (i) label clarity (Tobias 2026-09-13, Option A): this tab's mails were confused with the
	// channel "invitation texts" (a separate feature, inc/wi-invite-texts.php) — and the approval
	// list labelled these two fields "Invitation email". Say plainly, in the host's words, what
	// these emails are for. Rendered as the info block (question-mark icon), not as a tooltip, so
	// it cannot be missed.
	webinarignition_display_info(
		/* translators: (i) mail-section clarity block (Tobias 2026-09-13) */
		esc_html__( 'What these emails do', 'webinar-ignition' ),
		esc_html__( 'These emails invite people to your webinar. The confirmation email goes out right after someone signs up; the reminders go out before and after the live start. Every email carries the link to your registration page — that is where the sign-up happens.', 'webinar-ignition' )
	);
	?>

	<?php if ( ! webinarignition_is_auto( $webinar_data ) ) : ?>
	<div id="wi-mail-notif-tab8-config" class="wi-mail-notif-tab8-config" hidden
		data-live-date="<?php echo esc_attr( isset( $webinar_data->webinar_date ) ? (string) $webinar_data->webinar_date : '' ); ?>"
		data-live-time="<?php echo esc_attr( isset( $webinar_data->webinar_start_time ) ? (string) $webinar_data->webinar_start_time : '' ); ?>"
		data-live-duration="<?php echo esc_attr( isset( $webinar_data->webinar_start_duration ) ? (string) (int) $webinar_data->webinar_start_duration : '60' ); ?>"
		data-live-gmt="<?php echo esc_attr( isset( $webinar_data->webinar_event_start_gmt ) ? (string) $webinar_data->webinar_event_start_gmt : '' ); ?>"
		data-live-tz="<?php echo esc_attr( class_exists( 'WiEventSchedule' ) ? WiEventSchedule::normalize_tz( isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : '' ) : '' ); ?>"></div>
	<?php endif; ?>

	<?php
	webinarignition_display_edit_toggle(
		'envelope',
		/* translators: The email a participant receives right after signing up. */
		esc_html__( 'Confirmation email', 'webinar-ignition' ),
		'we_edit_email_signup',
		esc_html__( 'This is the email copy that is sent out when they first sign up...', 'webinar-ignition' ),
		isset( $webinar_data->email_signup ) && 'off' === $webinar_data->email_signup
	);
	?>

	<div id="we_edit_email_signup" class="we_edit_area">
		<?php
		webinarignition_display_option(
			$input_get['id'],
			$webinar_data->email_signup,
			esc_html__( 'Confirmation email', 'webinar-ignition' ),
			'email_signup',
			esc_html__( 'You can have this notification sent out or not...', 'webinar-ignition' ),
			esc_html__( 'enabled', 'webinar-ignition' ) . ' [on], ' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [off]'
		);
		?>

			<div class="email_signup" id="email_signup_on">

				<?php

					webinarignition_display_field(
						$input_get['id'],
						$webinar_data->email_signup_sbj,
						/* translators: The subject line of an email — the short line a recipient sees in their inbox. */
						esc_html__( 'Subject', 'webinar-ignition' ),
						'email_signup_sbj',
						esc_html__( 'This is the sign up email subject line...', 'webinar-ignition' ),
						''
					);
					webinarignition_display_wpeditor(
						$input_get['id'],
						$webinar_data->email_signup_body,
						/* translators: The message text of an email (its content) — not a body part. */
						esc_html__( 'Body', 'webinar-ignition' ),
						'email_signup_body',
						esc_html__( 'This your email body copy...', 'webinar-ignition' ),
						'mail-body'
					);

					if ( ! property_exists( $webinar_data, 'templates_version' ) ) {

						$use_new_email_signup_template = property_exists( $webinar_data, 'use_new_email_signup_template' ) ? $webinar_data->use_new_email_signup_template : 'no';

						webinarignition_display_option(
							$input_get['id'],
							$use_new_email_signup_template,
							esc_html__( 'Use New Email-template?', 'webinar-ignition' ),
							'use_new_email_signup_template',
							esc_html__( 'You can choose to use the new template options. NB: Using the new templates on old webinars may break your html, so be careful.', 'webinar-ignition' ),
							esc_html__( 'Use New Email-template', 'webinar-ignition' ) . ' [yes], ' . esc_html__( 'Use Legacy Email-template', 'webinar-ignition' ) . ' [no]'
						);

					}

					if ( property_exists( $webinar_data, 'templates_version' ) ) {

						webinarignition_display_field_hidden( 'templates_version', $webinar_data->templates_version );
					}

					?>

				<div class="use_new_email_signup_template" id="use_new_email_signup_template_yes">

				<?php

					$email_signup_heading = property_exists( $webinar_data, 'email_signup_heading' ) ? $webinar_data->email_signup_heading : esc_html__( 'Information On The Webinar', 'webinar-ignition' );
					webinarignition_display_field(
						$input_get['id'],
						$email_signup_heading,
						/* translators: The heading shown at the top of the email body. */
						esc_html__( 'Heading Text', 'webinar-ignition' ),
						'email_signup_heading',
						esc_html__( 'This is the text shown in the email header.', 'webinar-ignition' ),
						''
					);

					$email_signup_preview = property_exists( $webinar_data, 'email_signup_preview' ) ? $webinar_data->email_signup_preview : esc_html__( "Here's info on the webinar you've signed up for...", 'webinar-ignition' );
					webinarignition_display_field(
						$input_get['id'],
						$email_signup_preview,
						/* translators: The short preview line some inboxes show next to the subject. */
						esc_html__( 'Preview Text', 'webinar-ignition' ),
						'email_signup_preview',
						esc_html__( 'This is the bit of text below or next to an email\'s subject line in the inbox. Leave empty if you would like to use the header text above instead. ', 'webinar-ignition' ),
						''
					);

					$show_or_hide_local_email_signup_footer = property_exists( $webinar_data, 'show_or_hide_local_email_signup_footer' ) ? $webinar_data->show_or_hide_local_email_signup_footer : 'hide';

					webinarignition_display_option(
						$input_get['id'],
						$show_or_hide_local_email_signup_footer,
						esc_html__( 'Webinar-Specific Footer', 'webinar-ignition' ),
						'show_or_hide_local_email_signup_footer',
						esc_html__( 'You can show footer styling for just this webinar, or use global settings for all webinars. To configure the global footer, go to', 'webinar-ignition' ) . ' <a target="_blank" href="' . home_url() . '/wp-admin/admin.php?page=webinarignition_settings&tab=email-templates" >' . esc_html__( "WebnarIgnition's Settings Page", 'webinar-ignition' ) . '</a>',
						esc_html__( 'Use Webinar-Specific Footer', 'webinar-ignition' ) . ' [show], ' . esc_html__( 'Use Global Footer', 'webinar-ignition' ) . ' [hide]'
					);

					?>

					<div class="show_or_hide_local_email_signup_footer" id="show_or_hide_local_email_signup_footer_show">

					<?php


							$local_email_signup_footer = property_exists( $webinar_data, 'local_email_signup_footer' ) ? $webinar_data->local_email_signup_footer : $default_local_email_footer;

							webinarignition_display_wpeditor(
								$input_get['id'],
								$local_email_signup_footer,
								esc_html__( 'Footer', 'webinar-ignition' ),
								'local_email_signup_footer',
								esc_html__( 'Your footer for this email only...', 'webinar-ignition' ),
								'mail-footer-local'
							);

							?>

					</div>

				</div>

				<?php

					webinarignition_display_option(
						$input_get['id'],
						'hide',
						esc_html__( 'Email Test', 'webinar-ignition' ),
						'send_signup_email_test',
						esc_html__( 'Test the email template you have created.', 'webinar-ignition' ),
						esc_html__( 'Enable Email Test', 'webinar-ignition' ) . ' [show],' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [hide]'
					);

					?>
				<div class="send_signup_email_test" id="send_signup_email_test_show" style="display: none;">

						<?php

						webinarignition_display_field(
							$input_get['id'],
							$current_user->user_email,
							esc_html__( 'Notification Email Address', 'webinar-ignition' ),
							'test_notice_email_address',
							esc_html__( 'Specify the email address to which the test email should be sent', 'webinar-ignition' ),
							esc_html__( 'name@example.com', 'webinar-ignition' )
						);

						?>

					<div class="editSection">
							<div class="inputTitle">
									<div class="inputTitleCopy"><?php esc_html_e( 'Send Email Test', 'webinar-ignition' ); ?></div>
									<div class="inputTitleHelp"><?php esc_html_e( 'Click to send the email test.', 'webinar-ignition' ); ?></div>
							</div>
							<div class="inputSection" style="padding-top:20px; padding-bottom: 30px;">
									<a href="#" class="send_email_test btn btn-primary" data-use_new_templatefieldid="use_new_email_signup_template" data-emailheadingfieldid="email_signup_heading" data-emailpreviewfieldid="email_signup_preview" data-emailsubjectfieldid = "email_signup_sbj" data-bodyeditorid="wp-email_signup_body-wrap" data-footereditorid="wp-local_email_signup_footer-wrap" data-showhideinputid="show_or_hide_local_email_signup_footer" data-emailfieldid="test_notice_email_address"><?php esc_html_e( 'Send Email Test', 'webinar-ignition' ); ?></a>
							</div>
							<br clear="left">
					</div>

			</div>

				<?php

					webinarignition_display_info(
						esc_html__( 'Supported Placeholders:', 'webinar-ignition' ),
						'{EMAIL}: ' . esc_html__( 'Lead Email, ', 'webinar-ignition' ) . ' {LINK} : ' . esc_html__( 'Webinar HTML link, ', 'webinar-ignition' ) . ' {DATE}:  ' . esc_html__( 'Date', 'webinar-ignition' ) . ' {TITLE}: - ' . esc_html__( 'Title, ', 'webinar-ignition' ) .
						' {HOST}: -  ' . esc_html__( 'Webinar Host:', 'webinar-ignition' ) . ' - {DATE_ONLY} - {TIME} - {TZ} - {CALENDAR} - {CALENDAR:Text}'
					);

					if ( ! webinarignition_is_auto( $webinar_data ) ) {
						webinarignition_display_info(
							esc_html__( 'Live registration timing', 'webinar-ignition' ),
							esc_html__( 'If someone registers within 5 minutes of live start, this confirmation email is skipped and only the live-start email is sent. To receive a confirmation email, registration must happen at least 6 minutes before live start.', 'webinar-ignition' )
						);
					}

					// #A1041 Draft mail pause hint.
					if ( function_exists( 'wi_campaign_is_draft' ) && wi_campaign_is_draft( $webinar_data ) ) {
						webinarignition_display_info(
							esc_html__( 'Draft mail pause', 'webinar-ignition' ),
							esc_html__( 'This webinar is unpublished. Until you Publish, reminders and confirmations go only to the site admin email and to administrators of this site.', 'webinar-ignition' )
						);
					}

					?>

		</div>
	</div>



	<?php
	// EG schedule-mode badge: shown only for evergreen webinars with the runtime flag.
	if ( webinarignition_is_auto( $webinar_data ) && ( defined( 'WI_EG_NOTIF_RUNTIME' ) || apply_filters( 'wi_eg_notif_runtime_enabled', false ) ) ) {
		$_wi_eg_schedule_type = isset( $webinar_data->lp_schedule_type ) ? (string) $webinar_data->lp_schedule_type : 'customized';
		if ( 'fixed' === $_wi_eg_schedule_type ) {
			$_wi_eg_badge_label = esc_html__( 'Campaign fixed: all leads share the same reminder date/time', 'webinar-ignition' );
			$_wi_eg_badge_class = 'wi-eg-notif-badge wi-eg-notif-badge--fixed';
		} else {
			$_wi_eg_badge_label = esc_html__( 'Per lead: reminder times are calculated individually per registration', 'webinar-ignition' );
			$_wi_eg_badge_class = 'wi-eg-notif-badge wi-eg-notif-badge--per-lead';
		}
		echo '<div class="' . esc_attr( $_wi_eg_badge_class ) . '" style="margin:0 0 16px;padding:8px 12px;border-radius:4px;font-size:13px;background:' . ( 'fixed' === $_wi_eg_schedule_type ? '#e8f4fd' : '#f0f8ee' ) . ';border-left:4px solid ' . ( 'fixed' === $_wi_eg_schedule_type ? '#2196F3' : '#4CAF50' ) . ';">';
		echo '<strong>' . esc_html__( 'Reminder Timing:', 'webinar-ignition' ) . '</strong> ' . esc_html( $_wi_eg_badge_label );
		echo '</div>';
	}
	?>
	<?php
	$wi_slot_1_meta = function_exists( 'wi_mail_notif_accordion_meta' ) ? wi_mail_notif_accordion_meta( $webinar_data, 1 ) : array(
		'title'    => esc_html__( 'Email Notification #1 - Day Before Webinar', 'webinar-ignition' ),
		'subtitle' => esc_html__( 'This email should be sent out 1 day before the webinar...', 'webinar-ignition' ),

		'disabled' => isset( $webinar_data->email_notiff_1 ) && 'off' === $webinar_data->email_notiff_1,
	);
	webinarignition_display_edit_toggle(
		'envelope-alt',
		$wi_slot_1_meta['title'],
		'we_edit_email_signup_1',
		$wi_slot_1_meta['subtitle'],
		! empty( $wi_slot_1_meta['disabled'] )
	);
	?>

	<div id="we_edit_email_signup_1" class="we_edit_area">

		<?php
		webinarignition_display_option(
			$input_get['id'],
			$webinar_data->email_notiff_1,
			esc_html__( 'Toggle Email Notification #1', 'webinar-ignition' ),
			'email_notiff_1',
			esc_html__( 'You can have this notification sent out or not...', 'webinar-ignition' ),
			esc_html__( 'enabled', 'webinar-ignition' ) . ' [on], ' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [off]'
		);
		?>
		<div class="email_notiff_1" id="email_notiff_1_on">

			<?php
			webinarignition_display_field(
				$input_get['id'],
				$webinar_data->email_notiff_sbj_1,
				esc_html__( 'Subject', 'webinar-ignition' ),
				'email_notiff_sbj_1',
				esc_html__( 'This is the email subject line...', 'webinar-ignition' ),
				esc_html__( 'Subject Line...', 'webinar-ignition' )
			);
			webinarignition_display_wpeditor(
				$input_get['id'],
				$webinar_data->email_notiff_body_1,
				esc_html__( 'Body', 'webinar-ignition' ),
				'email_notiff_body_1',
				esc_html__( 'This your email that is sent out. Formatted with HTML...', 'webinar-ignition' ),
				'mail-body'
			);


			if ( ! property_exists( $webinar_data, 'templates_version' ) ) {

				$use_new_email_notiff_1_template = property_exists( $webinar_data, 'use_new_email_notiff_1_template' ) ? $webinar_data->use_new_email_notiff_1_template : 'no';

				webinarignition_display_option(
					$input_get['id'],
					$use_new_email_notiff_1_template,
					esc_html__( 'Use New Email-template?', 'webinar-ignition' ),
					'use_new_notiff_1_template_options',
					esc_html__( 'You can choose to use the new template options. NB: Using the new templates on old webinars may break your html, so be careful.', 'webinar-ignition' ),
					esc_html__( 'Use New Email-template', 'webinar-ignition' ) . ' [yes], ' . esc_html__( 'Use Legacy Email-template', 'webinar-ignition' ) . ' [no]'
				);

			}

			?>


			<div class="use_new_notiff_1_template_options" id="use_new_notiff_1_template_options_yes">

				<?php

					$email_notiff_1_heading = property_exists( $webinar_data, 'email_notiff_1_heading' ) ? $webinar_data->email_notiff_1_heading : esc_html__( "Information On Tomorrow's Webinar", 'webinar-ignition' );
					webinarignition_display_field(
						$input_get['id'],
						$email_notiff_1_heading,
						esc_html__( 'Heading', 'webinar-ignition' ),
						'email_notiff_1_heading',
						esc_html__( 'This is the text shown in the email header.', 'webinar-ignition' ),
						''
					);

					$email_notiff_1_preview = property_exists( $webinar_data, 'email_notiff_1_preview' ) ? $webinar_data->email_notiff_1_preview : esc_html__( "Here's info on tomorrow's webinar...", 'webinar-ignition' );
					webinarignition_display_field(
						$input_get['id'],
						$email_notiff_1_preview,
						esc_html__( 'Preview Text', 'webinar-ignition' ),
						'email_notiff_1_preview',
						esc_html__( 'This is the bit of text below or next to an email\'s subject line in the inbox. Leave empty if you would like to use the header text above instead. ', 'webinar-ignition' ),
						''
					);


					$show_or_hide_local_notiff_1_footer = property_exists( $webinar_data, 'show_or_hide_local_notiff_1_footer' ) ? $webinar_data->show_or_hide_local_notiff_1_footer : 'hide';

					webinarignition_display_option(
						$input_get['id'],
						$show_or_hide_local_notiff_1_footer,
						esc_html__( 'Webinar-Specific Footer', 'webinar-ignition' ),
						'show_or_hide_local_notiff_1_footer',
						esc_html__( 'You can show footer styling for just this webinar, or use global settings for all webinars. To configure the global footer, go to ', 'webinar-ignition' ) . ' <a target="_blank" href="' . home_url() . '/wp-admin/admin.php?page=webinarignition_settings&tab=email-templates" >WebnarIgnition\'s Settings Page</a>',
						esc_html__( 'Use Webinar-Specific Footer', 'webinar-ignition' ) . ' [show], ' . esc_html__( 'Use Global Footer', 'webinar-ignition' ) . ' [hide]'
					);

					?>

				<div class="show_or_hide_local_notiff_1_footer" id="show_or_hide_local_notiff_1_footer_show">

					<?php

						$local_notiff_1_footer = property_exists( $webinar_data, 'local_notiff_1_footer' ) ? $webinar_data->local_notiff_1_footer : $default_local_email_footer;

						webinarignition_display_wpeditor(
							$input_get['id'],
							$local_notiff_1_footer,
							esc_html__( 'Email Notification #1 Footer', 'webinar-ignition' ),
							'local_notiff_1_footer',
							esc_html__( 'Your footer for this email only...', 'webinar-ignition' ),
							'mail-footer-local'
						);

						?>

				</div>

			</div>

			<?php

				webinarignition_display_option(
					$input_get['id'],
					'hide',
					esc_html__( 'Email Notification #1 Email Test', 'webinar-ignition' ),
					'notification_1_email_test',
					esc_html__( 'Test the email template you have created.', 'webinar-ignition' ),
					esc_html__( 'Enable Email Test', 'webinar-ignition' ) . ' [show],' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [hide]'
				);

				?>
				<div class="notification_1_email_test" id="notification_1_email_test_show" style="display: none;">

						<?php

						webinarignition_display_field(
							$input_get['id'],
							$current_user->user_email,
							esc_html__( 'Notification Email Address', 'webinar-ignition' ),
							'test_notice_1_email_address',
							esc_html__( 'Specify the email address to which the test email should be sent', 'webinar-ignition' ),
							esc_html__( 'name@example.com', 'webinar-ignition' )
						);

						?>

					<div class="editSection">
							<div class="inputTitle">
									<div class="inputTitleCopy"><?php esc_html_e( 'Send Email Test', 'webinar-ignition' ); ?></div>
									<div class="inputTitleHelp"><?php esc_html_e( 'Click to send the email test.', 'webinar-ignition' ); ?></div>
							</div>
							<div class="inputSection" style="padding-top:20px; padding-bottom: 30px;">
									<a href="#" class="send_email_test btn btn-primary" data-use_new_templatefieldid="use_new_notiff_1_template_options" data-emailheadingfieldid="email_notiff_1_heading"  data-emailpreviewfieldid="email_notiff_1_preview" data-emailsubjectfieldid = "email_notiff_sbj_1" data-bodyeditorid="wp-email_notiff_body_1-wrap" data-footereditorid="wp-local_notiff_1_footer-wrap" data-showhideinputid="show_or_hide_local_notiff_1_footer" data-emailfieldid="test_notice_1_email_address"><?php esc_html_e( 'Send Email Test', 'webinar-ignition' ); ?></a>

							</div>
							<br clear="left">
					</div>

			</div>

			<?php


			webinarignition_display_info(
				esc_html__( 'Supported Placeholders:', 'webinar-ignition' ),
				esc_html__( 'Lead Email:', 'webinar-ignition' ) . ' {EMAIL} - ' . esc_html__( 'Webinar HTML link:', 'webinar-ignition' ) . ' {LINK} - ' . esc_html__( 'Date:', 'webinar-ignition' ) . ' {DATE} - ' . esc_html__( 'Title:', 'webinar-ignition' ) .
				' {TITLE} -  ' . esc_html__( 'HOST:', 'webinar-ignition' ) . ' {HOST} - {DATE_ONLY} - {TIME} - {TZ} - {CALENDAR} - {CALENDAR:Text}'
			);

			if ( function_exists( 'wi_mail_notif_render_tab8_slot_schedule_section' ) ) {
				wi_mail_notif_render_tab8_slot_schedule_section( $input_get['id'], 1, $webinar_data, $webinar_date_format );
			}//end if

			?>
		</div>
	</div>

	<?php
	$wi_slot_2_meta = function_exists( 'wi_mail_notif_accordion_meta' ) ? wi_mail_notif_accordion_meta( $webinar_data, 2 ) : array(
		'title'    => esc_html__( 'Email Notification #2 - 1 Hour Before Webinar', 'webinar-ignition' ),
		'subtitle' => esc_html__( 'This email should be sent out 1 hour before the webinar...', 'webinar-ignition' ),

		'disabled' => isset( $webinar_data->email_notiff_2 ) && 'off' === $webinar_data->email_notiff_2,
	);
	webinarignition_display_edit_toggle(
		'envelope-alt',
		$wi_slot_2_meta['title'],
		'we_edit_email_signup_2',
		$wi_slot_2_meta['subtitle'],
		! empty( $wi_slot_2_meta['disabled'] )
	);
	?>

	<div id="we_edit_email_signup_2" class="we_edit_area">
		<?php
		webinarignition_display_option(
			$input_get['id'],
			$webinar_data->email_notiff_2,
			esc_html__( 'Toggle Email Notification #2', 'webinar-ignition' ),
			'email_notiff_2',
			esc_html__( 'You can have this notification sent out or not...', 'webinar-ignition' ),
			esc_html__( 'enabled', 'webinar-ignition' ) . ' [on], ' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [off]'
		);
		?>
		<div class="email_notiff_2" id="email_notiff_2_on">

			<?php
			webinarignition_display_field(
				$input_get['id'],
				$webinar_data->email_notiff_sbj_2,
				esc_html__( 'Subject', 'webinar-ignition' ),
				'email_notiff_sbj_2',
				esc_html__( 'This is the email subject line...', 'webinar-ignition' ),
				esc_html__( 'Subject Line...', 'webinar-ignition' )
			);
			webinarignition_display_wpeditor(
				$input_get['id'],
				$webinar_data->email_notiff_body_2,
				esc_html__( 'Body', 'webinar-ignition' ),
				'email_notiff_body_2',
				esc_html__( 'This your email that is sent out. Formatted with HTML...', 'webinar-ignition' ),
				'mail-body'
			);

			if ( ! property_exists( $webinar_data, 'templates_version' ) ) {

				$use_new_email_notiff_2_template = property_exists( $webinar_data, 'use_new_email_notiff_2_template' ) ? $webinar_data->use_new_email_notiff_2_template : 'no';

				webinarignition_display_option(
					$input_get['id'],
					$use_new_email_notiff_2_template,
					esc_html__( 'Use New Email-template?', 'webinar-ignition' ),
					'use_new_notiff_2_template_options',
					esc_html__( 'You can choose to use the new template options. NB: Using the new templates on old webinars may break your html, so be careful.', 'webinar-ignition' ),
					esc_html__( 'Use New Email-template', 'webinar-ignition' ) . ' [yes], ' . esc_html__( 'Use Legacy Email-template', 'webinar-ignition' ) . ' [no]'
				);

			}

			?>

			<div class="use_new_notiff_2_template_options" id="use_new_notiff_2_template_options_yes">

				<?php

					$email_notiff_2_heading = property_exists( $webinar_data, 'email_notiff_2_heading' ) ? $webinar_data->email_notiff_2_heading : esc_html__( 'Information On Your Webinar', 'webinar-ignition' );
					webinarignition_display_field(
						$input_get['id'],
						$email_notiff_2_heading,
						esc_html__( 'Heading', 'webinar-ignition' ),
						'email_notiff_2_heading',
						esc_html__( 'This is the text shown in the email header.', 'webinar-ignition' ),
						''
					);

					$email_notiff_2_preview = property_exists( $webinar_data, 'email_notiff_2_preview' ) ? $webinar_data->email_notiff_2_preview : esc_html__( "Here's info on today's webinar...", 'webinar-ignition' );
					webinarignition_display_field(
						$input_get['id'],
						$email_notiff_2_preview,
						esc_html__( 'Preview', 'webinar-ignition' ),
						'email_notiff_2_preview',
						esc_html__( 'This is the bit of text below or next to an email\'s subject line in the inbox. Leave empty if you would like to use the header text above instead. ', 'webinar-ignition' ),
						''
					);


					$show_or_hide_local_notiff_2_footer = property_exists( $webinar_data, 'show_or_hide_local_notiff_2_footer' ) ? $webinar_data->show_or_hide_local_notiff_2_footer : 'hide';

					webinarignition_display_option(
						$input_get['id'],
						$show_or_hide_local_notiff_2_footer,
						esc_html__( 'Webinar-Specific Footer', 'webinar-ignition' ),
						'show_or_hide_local_notiff_2_footer',
						esc_html__( 'You can show footer styling for just this webinar, or use global settings for all webinars. To configure the global footer, go to ', 'webinar-ignition' ) . ' <a target="_blank" href="' . home_url() . '/wp-admin/admin.php?page=webinarignition_settings&tab=email-templates" >WebnarIgnition\'s Settings Page</a>',
						esc_html__( 'Use Webinar-Specific Footer', 'webinar-ignition' ) . ' [show], ' . esc_html__( 'Use Global Footer', 'webinar-ignition' ) . ' [hide]'
					);


					?>


				<div class="show_or_hide_local_notiff_2_footer" id="show_or_hide_local_notiff_2_footer_show">

					<?php

						$local_notiff_2_footer = property_exists( $webinar_data, 'local_notiff_2_footer' ) ? $webinar_data->local_notiff_2_footer : $default_local_email_footer;

						webinarignition_display_wpeditor(
							$input_get['id'],
							$local_notiff_2_footer,
							esc_html__( 'Email Notification #2 Footer', 'webinar-ignition' ),
							'local_notiff_2_footer',
							esc_html__( 'Your footer for this email only...', 'webinar-ignition' ),
							'mail-footer-local'
						);

						?>

				</div>


			</div>

				<?php

					webinarignition_display_option(
						$input_get['id'],
						'hide',
						esc_html__( 'Email Notification #2 Email Test', 'webinar-ignition' ),
						'notification_2_email_test',
						esc_html__( 'Test the email template you have created.', 'webinar-ignition' ),
						esc_html__( 'Enable Email Test', 'webinar-ignition' ) . ' [show],' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [hide]'
					);

					?>

				<div class="notification_2_email_test" id="notification_2_email_test_show" style="display: none;">

						<?php

						webinarignition_display_field(
							$input_get['id'],
							$current_user->user_email,
							esc_html__( 'Notification Email Address', 'webinar-ignition' ),
							'test_notice_2_email_address',
							esc_html__( 'Specify the email address to which the test email should be sent', 'webinar-ignition' ),
							esc_html__( 'name@example.com', 'webinar-ignition' )
						);

						?>

					<div class="editSection">
							<div class="inputTitle">
									<div class="inputTitleCopy"><?php esc_html_e( 'Send Email Test', 'webinar-ignition' ); ?></div>
									<div class="inputTitleHelp"><?php esc_html_e( 'Click to send the email test.', 'webinar-ignition' ); ?></div>
							</div>
							<div class="inputSection" style="padding-top:20px; padding-bottom: 30px;">
									<a href="#" class="send_email_test btn btn-primary" data-use_new_templatefieldid="use_new_notiff_2_template_options" data-emailheadingfieldid="email_notiff_2_heading"  data-emailpreviewfieldid="email_notiff_2_preview" data-emailsubjectfieldid = "email_notiff_sbj_2" data-bodyeditorid="wp-email_notiff_body_2-wrap" data-footereditorid="wp-local_notiff_2_footer-wrap" data-showhideinputid="show_or_hide_local_notiff_2_footer_show" data-emailfieldid="test_notice_2_email_address" ><?php esc_html_e( 'Send Email Test', 'webinar-ignition' ); ?></a>
							</div>
							<br clear="left">
					</div>

				</div>

			<?php

			webinarignition_display_info(
				esc_html__( 'Supported Placeholders:', 'webinar-ignition' ),
				esc_html__( 'Lead Email:', 'webinar-ignition' ) . ' {EMAIL} - ' . esc_html__( 'Webinar HTML link:', 'webinar-ignition' ) . ' {LINK} - ' . esc_html__( 'Date:', 'webinar-ignition' ) . ' {DATE} - ' . esc_html__( 'Title:', 'webinar-ignition' ) .
				' {TITLE} -  ' . esc_html__( 'HOST:', 'webinar-ignition' ) . ' {HOST} - {DATE_ONLY} - {TIME} - {TZ} - {CALENDAR} - {CALENDAR:Text}'
			);

			if ( function_exists( 'wi_mail_notif_render_tab8_slot_schedule_section' ) ) {
				wi_mail_notif_render_tab8_slot_schedule_section( $input_get['id'], 2, $webinar_data, $webinar_date_format );
			}//end if

			?>
		</div>
	</div>

	<?php
			
			$wi_slot_3_meta = function_exists( 'wi_mail_notif_accordion_meta' ) ? wi_mail_notif_accordion_meta( $webinar_data, 3 ) : array(
				'title'    => esc_html__( 'Email Notification #3 - Live Webinar', 'webinar-ignition' ),
				'subtitle' => esc_html__( 'This email should be sent out when the webinar is live...', 'webinar-ignition' ),
			);
			webinarignition_display_edit_toggle(
		'envelope-alt',
		$wi_slot_3_meta['title'],
		'we_edit_email_signup_3',
		$wi_slot_3_meta['subtitle'],
		! empty( $wi_slot_3_meta['disabled'] )
	);
			?>

	<div id="we_edit_email_signup_3" class="we_edit_area">
		<?php
		webinarignition_display_option(
			$input_get['id'],
			$webinar_data->email_notiff_3,
			esc_html__( 'Toggle Email Notification #3', 'webinar-ignition' ),
			'email_notiff_3',
			esc_html__( 'You can have this notification sent out or not...', 'webinar-ignition' ),
			esc_html__( 'enabled', 'webinar-ignition' ) . ' [on], ' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [off]'
		);
		?>
		<div class="email_notiff_3" id="email_notiff_3_on">

			<?php if ( function_exists( 'wi_preflight_enabled' ) && wi_preflight_enabled() && ! empty( $webinar_data->id ) ) : ?>
			<div class="wi-email-timing-indicator" id="wi-email3-timing" style="margin:8px 0 16px;padding:12px 16px;background:#f0f6ff;border:1px solid #c3dafe;border-radius:6px;font-size:13px;line-height:1.5;">
				<div style="display:flex;align-items:center;gap:8px;margin-bottom:4px;">
					<span id="wi-email3-icon" style="font-size:18px;line-height:1;"><?php echo wi_icon( 'timer', array( 'color' => 'info' ) ); ?></span>
					<strong id="wi-email3-headline"><?php esc_html_e( 'Calculating send timing...', 'webinar-ignition' ); ?></strong>
				</div>
				<div id="wi-email3-detail" style="color:#4a5568;"></div>
			</div>
			<script>
			(function(){
				var wid = <?php echo (int) $webinar_data->id; ?>;
				// Icons come from the set that ships with the plugin — no emoji characters,
				// so nothing here is ever swapped for an image from an external CDN.
				var wiIcons = <?php echo wp_json_encode(
					array(
						'dotError' => wi_status_dot( 'error' ),
						'dotOk'    => wi_status_dot( 'ok' ),
						'dotWarn'  => wi_status_dot( 'warn' ),
						'check'    => wi_icon( 'check', array( 'color' => 'ok' ) ),
						'warn'     => wi_icon( 'triangle-alert', array( 'color' => 'warn' ) ),
						'bulb'     => wi_icon( 'lightbulb', array( 'color' => 'info' ) ),
					),
					JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
				); ?>;
				var nonce = '<?php echo esc_js( wp_create_nonce( "webinarignition_ajax_nonce" ) ); ?>';
				var ajaxUrl = typeof ajaxurl !== 'undefined' ? ajaxurl : '/wp-admin/admin-ajax.php';
				var hasRun = false;
				function tabVisible() {
					var tab = document.getElementById('tab8');
					return !tab || window.getComputedStyle(tab).display !== 'none';
				}
				function runTimingCheck() {
					if (hasRun || !tabVisible()) { return; }
					hasRun = true;
					var fd = new FormData();
					fd.append('action', 'wi_preflight_check');
					fd.append('security', nonce);
					fd.append('webinar_id', wid);

					fetch(ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
					.then(function(r){ return r.json(); })
					.then(function(resp){
						if (!resp.success) return;
						var d = resp.data;
						var rateItem = d.items.find(function(i){ return i.key === 'email_rate'; });
						var partItem = d.items.find(function(i){ return i.key === 'participants'; });
						var rate = rateItem ? rateItem.value : 0;
						var participants = partItem ? partItem.value : 0;
						var timeNeeded = rate > 0 ? participants / rate : 99999;
						var icon = document.getElementById('wi-email3-icon');
						var headline = document.getElementById('wi-email3-headline');
						var detail = document.getElementById('wi-email3-detail');

						if (rate <= 0) {
							if (icon) icon.innerHTML = wiIcons.dotError;
							if (headline) headline.textContent = '<?php echo esc_js( __( 'Email sending not working. Check SMTP settings', 'webinar-ignition' ) ); ?>';
							return;
						}

						var minsBefore, mode, wording;
						if (timeNeeded <= 240) {
							minsBefore = 5;
							mode = 'fast';
							wording = '<?php echo esc_js( __( 'We are going live soon!', 'webinar-ignition' ) ); ?>';
						} else {
							minsBefore = 15;
							mode = 'early';
							wording = '<?php echo esc_js( __( 'We are going live soon!', 'webinar-ignition' ) ); ?>';
						}

						var timeStr = timeNeeded < 60
							? Math.round(timeNeeded) + ' sec'
							: Math.round(timeNeeded/60) + ' min ' + Math.round(timeNeeded%60) + ' sec';

						if (icon) icon.innerHTML = mode === 'fast' ? wiIcons.dotOk : wiIcons.dotWarn;
						if (headline) headline.textContent = minsBefore + ' <?php echo esc_js( __( 'min before webinar start', 'webinar-ignition' ) ); ?>';
						if (detail) {
							detail.innerHTML = '<div>' + participants + ' <?php echo esc_js( __( 'participants', 'webinar-ignition' ) ); ?> × '
								+ rate.toFixed(1) + ' <?php echo esc_js( __( 'emails/sec', 'webinar-ignition' ) ); ?> = ~'
								+ timeStr + ' <?php echo esc_js( __( 'send time', 'webinar-ignition' ) ); ?></div>'
								+ '<div style="margin-top:4px;">'
								+ (mode === 'fast'
									? wiIcons.check + ' <?php echo esc_js( __( 'Fast enough: email goes out 5 min before start: "We are going live soon!" Read more below.', 'webinar-ignition' ) ); ?>'
									: wiIcons.warn + ' <?php echo esc_js( __( 'Needs more time. Email starts 15 min early: "We are going live soon!" So all participants are in the webinar room when you start. Read more below.', 'webinar-ignition' ) ); ?>')
								+ '</div>'
								+ (mode === 'early' ? '<div style="margin-top:4px;font-size:12px;color:#718096;">' + wiIcons.bulb + ' <?php echo esc_js( __( 'Tip: With a faster mail service (MailHawk, Postmark, Amazon SES), you can send closer to start time.', 'webinar-ignition' ) ); ?></div>' : '');
						}
					});
				}
				document.addEventListener('DOMContentLoaded', function(){
					var requestedTab = '';
					try { requestedTab = new URLSearchParams(window.location.search).get('wi_tab') || ''; } catch(e) {}
					if (!requestedTab || requestedTab === 'tab8') { setTimeout(runTimingCheck, 150); }
					setTimeout(function(){
						var tabEl = document.getElementById('tab8');
						var watch = function(){ runTimingCheck(); };
						watch();
						if (tabEl && 'MutationObserver' in window) {
							new MutationObserver(watch).observe(tabEl, { attributes:true, attributeFilter:['style','class'] });
						}
					}, 500);
				});
			})();
			</script>
			<?php endif; ?>

			<?php
			webinarignition_display_field(
				$input_get['id'],
				$webinar_data->email_notiff_sbj_3,
				esc_html__( 'Subject', 'webinar-ignition' ),
				'email_notiff_sbj_3',
				esc_html__( 'This is the subject line...', 'webinar-ignition' ),
				esc_html__( 'Subject Line...', 'webinar-ignition' )
			);
			webinarignition_display_wpeditor(
				$input_get['id'],
				$webinar_data->email_notiff_body_3,
				esc_html__( 'Body', 'webinar-ignition' ),
				'email_notiff_body_3',
				esc_html__( 'This your email that is sent out. Formatted with HTML...', 'webinar-ignition' ),
				'mail-body'
			);

			if ( ! property_exists( $webinar_data, 'templates_version' ) ) {

				$use_new_email_notiff_3_template = property_exists( $webinar_data, 'use_new_email_notiff_3_template' ) ? $webinar_data->use_new_email_notiff_3_template : 'no';

				webinarignition_display_option(
					$input_get['id'],
					$use_new_email_notiff_3_template,
					esc_html__( 'Use New Email-template?', 'webinar-ignition' ),
					'use_new_notiff_3_template_options',
					esc_html__( 'You can choose to use the new template options. NB: Using the new templates on old webinars may break your html, so be careful.', 'webinar-ignition' ),
					esc_html__( 'Use New Email-template', 'webinar-ignition' ) . ' [yes], ' . esc_html__( 'Use Legacy Email-template', 'webinar-ignition' ) . ' [no]'
				);

			}

			?>

			<div class="use_new_notiff_3_template_options" id="use_new_notiff_3_template_options_yes">

				<?php

				$email_notiff_3_heading = property_exists( $webinar_data, 'email_notiff_3_heading' ) ? $webinar_data->email_notiff_3_heading : esc_html__( 'Information On Your Webinar', 'webinar-ignition' );
				webinarignition_display_field(
					$input_get['id'],
					$email_notiff_3_heading,
					esc_html__( 'Heading', 'webinar-ignition' ),
					'email_notiff_3_heading',
					esc_html__( 'This is the text shown in the email header.', 'webinar-ignition' ),
					''
				);

				$email_notiff_3_preview = property_exists( $webinar_data, 'email_notiff_3_preview' ) ? $webinar_data->email_notiff_3_preview : esc_html__( 'The webinar is live...', 'webinar-ignition' );
				webinarignition_display_field(
					$input_get['id'],
					$email_notiff_3_preview,
					esc_html__( 'Preview', 'webinar-ignition' ),
					'email_notiff_3_preview',
					esc_html__( 'This is the bit of text below or next to an email\'s subject line in the inbox. Leave empty if you would like to use the header text above instead. ', 'webinar-ignition' ),
					''
				);

				$show_or_hide_local_notiff_3_footer = property_exists( $webinar_data, 'show_or_hide_local_notiff_3_footer' ) ? $webinar_data->show_or_hide_local_notiff_3_footer : 'hide';

				webinarignition_display_option(
					$input_get['id'],
					$show_or_hide_local_notiff_3_footer,
					esc_html__( 'Webinar-Specific Footer', 'webinar-ignition' ),
					'show_or_hide_local_notiff_3_footer',
					esc_html__( 'You can show footer styling for just this webinar, or use global settings for all webinars. To configure the global footer, go to ', 'webinar-ignition' ) . ' <a target="_blank" href="' . home_url() . '/wp-admin/admin.php?page=webinarignition_settings&tab=email-templates" >WebnarIgnition\'s Settings Page</a>',
					esc_html__( 'Use Webinar-Specific Footer', 'webinar-ignition' ) . ' [show], ' . esc_html__( 'Use Global Footer', 'webinar-ignition' ) . ' [hide]'
				);

				?>

				<div class="show_or_hide_local_notiff_3_footer" id="show_or_hide_local_notiff_3_footer_show">

					<?php

						$local_notiff_3_footer = property_exists( $webinar_data, 'local_notiff_3_footer' ) ? $webinar_data->local_notiff_3_footer : $default_local_email_footer;

						webinarignition_display_wpeditor(
							$input_get['id'],
							$local_notiff_3_footer,
							esc_html__( 'Email Notification #3 Footer', 'webinar-ignition' ),
							'local_notiff_3_footer',
							esc_html__( 'Your footer for this email only...', 'webinar-ignition' ),
							'mail-footer-local'
						);

						?>

				</div>

			</div>


				<?php

					webinarignition_display_option(
						$input_get['id'],
						'hide',
						esc_html__( 'Email Notification #3 Email Test', 'webinar-ignition' ),
						'notification_3_email_test',
						esc_html__( 'Test the email template you have created.', 'webinar-ignition' ),
						esc_html__( 'Enable Email Test', 'webinar-ignition' ) . ' [show],' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [hide]'
					);

					?>

				<div class="notification_3_email_test" id="notification_3_email_test_show" style="display: none;">

						<?php

						webinarignition_display_field(
							$input_get['id'],
							$current_user->user_email,
							esc_html__( 'Notification Email Address', 'webinar-ignition' ),
							'test_notice_3_email_address',
							esc_html__( 'Specify the email address to which the test email should be sent', 'webinar-ignition' ),
							esc_html__( 'name@example.com', 'webinar-ignition' )
						);

						?>

					<div class="editSection">
							<div class="inputTitle">
									<div class="inputTitleCopy"><?php esc_html_e( 'Send Email Test', 'webinar-ignition' ); ?></div>
									<div class="inputTitleHelp"><?php esc_html_e( 'Click to send the email test.', 'webinar-ignition' ); ?></div>
							</div>
							<div class="inputSection" style="padding-top:20px; padding-bottom: 30px;">
									<a href="#" class="send_email_test btn btn-primary" data-use_new_templatefieldid="use_new_notiff_3_template_options" data-emailheadingfieldid="email_notiff_3_heading"  data-emailpreviewfieldid="email_notiff_3_preview" data-emailsubjectfieldid = "email_notiff_sbj_3" data-bodyeditorid="wp-email_notiff_body_3-wrap" data-footereditorid="wp-local_notiff_3_footer-wrap" data-showhideinputid="show_or_hide_local_notiff_3_footer_show" data-emailfieldid="test_notice_2_email_address" ><?php esc_html_e( 'Send Email Test', 'webinar-ignition' ); ?></a>
							</div>
							<br clear="left">
					</div>

				</div>

			<?php


			webinarignition_display_info(
				esc_html__( 'Supported Placeholders:', 'webinar-ignition' ),
				esc_html__( 'Lead Email:', 'webinar-ignition' ) . ' {EMAIL} - ' . esc_html__( 'Webinar HTML link:', 'webinar-ignition' ) . ' {LINK} - ' . esc_html__( 'Date:', 'webinar-ignition' ) . ' {DATE} - ' . esc_html__( 'Title:', 'webinar-ignition' ) .
				' {TITLE} -  ' . esc_html__( 'HOST:', 'webinar-ignition' ) . ' {HOST} - {DATE_ONLY} - {TIME} - {TZ} - {CALENDAR} - {CALENDAR:Text}'
			);

			if ( function_exists( 'wi_mail_notif_render_tab8_slot_schedule_section' ) ) {
				wi_mail_notif_render_tab8_slot_schedule_section( $input_get['id'], 3, $webinar_data, $webinar_date_format );
			}


				if ( function_exists( 'wi_preflight_adaptive_email_timing' ) && ! empty( $webinar_data->email_notiff_date_3 ) && ! empty( $webinar_data->email_notiff_time_3 ) ) {
					$_wi_timing = wi_preflight_adaptive_email_timing( $webinar_data->id );
					$_wi_offset_min = $_wi_timing['minutes_before'];
					$_wi_sched_str = webinarignition_build_time( $webinar_data->email_notiff_date_3, $webinar_data->email_notiff_time_3 );
					$_wi_tz_raw = isset( $webinar_data->webinar_timezone ) ? (string) $webinar_data->webinar_timezone : 'UTC';
					if ( class_exists( 'WiEventSchedule' ) ) { $_wi_tz_raw = WiEventSchedule::normalize_tz( $_wi_tz_raw ); }
					try { $_wi_dtz = new DateTimeZone( $_wi_tz_raw ); } catch ( Exception $e ) { $_wi_dtz = new DateTimeZone( 'UTC' ); }
					$_wi_sched_dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $_wi_sched_str, $_wi_dtz );
					if ( $_wi_sched_dt ) {
						$_wi_send_dt = $_wi_sched_dt->modify( '-' . $_wi_offset_min . ' minutes' );
						$_wi_send_display = $_wi_send_dt->format( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
					} else {
						$_wi_send_display = '';
					}
					if ( $_wi_send_display ) {
						$_wi_color = $_wi_offset_min > 5 ? '#b7791f' : '#276749';
						// currentColor: the icon picks up the span colour set right below.
						$_wi_icon  = $_wi_offset_min > 5 ? wi_icon( 'triangle-alert' ) : wi_icon( 'check' );
						$_wi_msg   = sprintf(
							/* translators: %1$s: relative time, %2$d: minutes before start */
							esc_html__( 'Email will be sent ~%1$s (%2$d min before start)', 'webinar-ignition' ),
							esc_html( $_wi_send_display ),
							$_wi_offset_min
						);
						echo '<div class="editSection" style="margin-top:-8px;">'
							. '<div class="inputTitle"><div class="inputTitleCopy">' . esc_html__( 'Adaptive Send Time', 'webinar-ignition' ) . '</div></div>'
							. '<div class="inputSection" style="font-size:13px;">'
							// $_wi_msg is already escaped where it is built above.
							. '<span style="color:' . esc_attr( $_wi_color ) . ';">' . $_wi_icon . ' ' . $_wi_msg . '</span>'
							. '</div><br clear="left"></div>';
					}
				}

			?>
		</div>
	</div>

	<?php
	$wi_slot_4_meta = function_exists( 'wi_mail_notif_accordion_meta' ) ? wi_mail_notif_accordion_meta( $webinar_data, 4 ) : array(
		'title'    => esc_html__( 'Email Notification #4 - 1 Hour After Webinar', 'webinar-ignition' ),
		'subtitle' => esc_html__( 'This email should be sent out 1 hour after the webinar...', 'webinar-ignition' ),

		'disabled' => isset( $webinar_data->email_notiff_4 ) && 'off' === $webinar_data->email_notiff_4,
	);
	webinarignition_display_edit_toggle(
		'envelope-alt',
		$wi_slot_4_meta['title'],
		'we_edit_email_signup_4',
		$wi_slot_4_meta['subtitle'],
		! empty( $wi_slot_4_meta['disabled'] )
	);
	?>

	<div id="we_edit_email_signup_4" class="we_edit_area">
		<?php
		webinarignition_display_option(
			$input_get['id'],
			$webinar_data->email_notiff_4,
			esc_html__( 'Toggle Email Notification #4', 'webinar-ignition' ),
			'email_notiff_4',
			esc_html__( 'You can have this notification sent out or not...', 'webinar-ignition' ),
			esc_html__( 'enabled', 'webinar-ignition' ) . ' [on], ' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [off]'
		);
		?>
		<div class="email_notiff_4" id="email_notiff_4_on">

			<?php
			webinarignition_display_field(
				$input_get['id'],
				$webinar_data->email_notiff_sbj_4,
				esc_html__( 'Subject', 'webinar-ignition' ),
				'email_notiff_sbj_4',
				esc_html__( 'This is the subject line...', 'webinar-ignition' ),
				esc_html__( 'Subject Line...', 'webinar-ignition' )
			);
			webinarignition_display_wpeditor(
				$input_get['id'],
				$webinar_data->email_notiff_body_4,
				esc_html__( 'Body', 'webinar-ignition' ),
				'email_notiff_body_4',
				esc_html__( 'This your email that is sent out. Formatted with HTML...', 'webinar-ignition' ),
				'mail-body'
			);


			if ( ! property_exists( $webinar_data, 'templates_version' ) ) {

				$use_new_email_notiff_4_template = property_exists( $webinar_data, 'use_new_email_notiff_4_template' ) ? $webinar_data->use_new_email_notiff_4_template : 'no';

				webinarignition_display_option(
					$input_get['id'],
					$use_new_email_notiff_4_template,
					esc_html__( 'Use New Email-template?', 'webinar-ignition' ),
					'use_new_notiff_4_template_options',
					esc_html__( 'You can choose to use the new template options. NB: Using the new templates on old webinars may break your html, so be careful.', 'webinar-ignition' ),
					esc_html__( 'Use New Email-template', 'webinar-ignition' ) . ' [yes], ' . esc_html__( 'Use Legacy Email-template', 'webinar-ignition' ) . ' [no]'
				);

			}

			?>

			<div class="use_new_notiff_4_template_options" id="use_new_notiff_4_template_options_yes">

				<?php

				$email_notiff_4_heading = property_exists( $webinar_data, 'email_notiff_4_heading' ) ? $webinar_data->email_notiff_4_heading : esc_html__( 'Replay is live!', 'webinar-ignition' );
				webinarignition_display_field(
					$input_get['id'],
					$email_notiff_4_heading,
					esc_html__( 'Heading', 'webinar-ignition' ),
					'email_notiff_4_heading',
					esc_html__( 'This is the text shown in the email header.', 'webinar-ignition' ),
					''
				);

				$email_notiff_4_preview = property_exists( $webinar_data, 'email_notiff_4_preview' ) ? $webinar_data->email_notiff_4_preview : esc_html__( 'The webinar replay is live...', 'webinar-ignition' );
				webinarignition_display_field(
					$input_get['id'],
					$email_notiff_4_preview,
					esc_html__( 'Preview', 'webinar-ignition' ),
					'email_notiff_4_preview',
					esc_html__( 'This is the bit of text below or next to an email\'s subject line in the inbox. Leave empty if you would like to use the header text above instead. ', 'webinar-ignition' ),
					''
				);


				$show_or_hide_local_notiff_4_footer = property_exists( $webinar_data, 'show_or_hide_local_notiff_4_footer' ) ? $webinar_data->show_or_hide_local_notiff_4_footer : 'hide';

				webinarignition_display_option(
					$input_get['id'],
					$show_or_hide_local_notiff_4_footer,
					esc_html__( 'Webinar-Specific Footer', 'webinar-ignition' ),
					'show_or_hide_local_notiff_4_footer',
					esc_html__( 'You can show footer styling for just this webinar, or use global settings for all webinars. To configure the global footer, go to ', 'webinar-ignition' ) . ' <a target="_blank" href="' . home_url() . '/wp-admin/admin.php?page=webinarignition_settings&tab=email-templates" >WebnarIgnition\'s Settings Page</a>',
					esc_html__( 'Use Webinar-Specific Footer', 'webinar-ignition' ) . ' [show], ' . esc_html__( 'Use Global Footer', 'webinar-ignition' ) . ' [hide]'
				);

				?>

				<div class="show_or_hide_local_notiff_4_footer" id="show_or_hide_local_notiff_4_footer_show">

					<?php

						$local_notiff_4_footer = property_exists( $webinar_data, 'local_notiff_4_footer' ) ? $webinar_data->local_notiff_4_footer : $default_local_email_footer;

						webinarignition_display_wpeditor(
							$input_get['id'],
							$local_notiff_4_footer,
							esc_html__( 'Email Notification #4 Footer', 'webinar-ignition' ),
							'local_notiff_4_footer',
							esc_html__( 'Your footer for this email only...', 'webinar-ignition' ),
							'mail-footer-local'
						);

						?>

				</div>

			</div>

					<?php

					webinarignition_display_option(
						$input_get['id'],
						'hide',
						esc_html__( 'Email Notification #4 Email Test', 'webinar-ignition' ),
						'notification_4_email_test',
						esc_html__( 'Test the email template you have created.', 'webinar-ignition' ),
						esc_html__( 'Enable Email Test', 'webinar-ignition' ) . ' [show],' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [hide]'
					);

					?>
				<div class="notification_4_email_test" id="notification_4_email_test_show" style="display: none;">

					<?php

					webinarignition_display_field(
						$input_get['id'],
						$current_user->user_email,
						esc_html__( 'Notification Email Address', 'webinar-ignition' ),
						'test_notice_4_email_address',
						esc_html__( 'Specify the email address to which the test email should be sent', 'webinar-ignition' ),
						esc_html__( 'name@example.com', 'webinar-ignition' )
					);

					?>

					<div class="editSection">
							<div class="inputTitle">
									<div class="inputTitleCopy"><?php esc_html_e( 'Send Email Test', 'webinar-ignition' ); ?></div>
									<div class="inputTitleHelp"><?php esc_html_e( 'Click to send the email test.', 'webinar-ignition' ); ?></div>
							</div>
							<div class="inputSection" style="padding-top:20px; padding-bottom: 30px;">
									<a href="#" class="send_email_test btn btn-primary" data-use_new_templatefieldid="use_new_notiff_4_template_options" data-emailheadingfieldid="email_notiff_4_heading"  data-emailpreviewfieldid="email_notiff_4_preview" data-emailsubjectfieldid = "email_notiff_sbj_4" data-bodyeditorid="wp-email_notiff_body_4-wrap" data-footereditorid="wp-local_notiff_4_footer-wrap" data-showhideinputid="show_or_hide_local_notiff_4_footer_show" data-emailfieldid="test_notice_4_email_address" ><?php esc_html_e( 'Send Email Test', 'webinar-ignition' ); ?></a>
							</div>
							<br clear="left">
					</div>

				</div>


			<?php

			webinarignition_display_info(
				esc_html__( 'Supported Placeholders:', 'webinar-ignition' ),
				esc_html__( 'Lead Email:', 'webinar-ignition' ) . ' {EMAIL} - ' . esc_html__( 'Webinar HTML link:', 'webinar-ignition' ) . ' {LINK} - ' . esc_html__( 'Date:', 'webinar-ignition' ) . ' {DATE} - ' . esc_html__( 'Title:', 'webinar-ignition' ) .
				' {TITLE} -  ' . esc_html__( 'HOST:', 'webinar-ignition' ) . ' {HOST} - {DATE_ONLY} - {TIME} - {TZ} - {CALENDAR} - {CALENDAR:Text}'
			);


			if ( function_exists( 'wi_mail_notif_render_tab8_slot_schedule_section' ) ) {
				wi_mail_notif_render_tab8_slot_schedule_section( $input_get['id'], 4, $webinar_data, $webinar_date_format );
			}//end if

			?>
		</div>
	</div>

	<?php
	$wi_slot_5_meta = function_exists( 'wi_mail_notif_accordion_meta' ) ? wi_mail_notif_accordion_meta( $webinar_data, 5 ) : array(
		'title'    => esc_html__( 'Email Notification #5 - 1 Day After Webinar', 'webinar-ignition' ),
		'subtitle' => esc_html__( 'This email should be sent out 1 day after the webinar...', 'webinar-ignition' ),

		'disabled' => isset( $webinar_data->email_notiff_5 ) && 'off' === $webinar_data->email_notiff_5,
	);
	webinarignition_display_edit_toggle(
		'envelope-alt',
		$wi_slot_5_meta['title'],
		'we_edit_email_signup_5',
		$wi_slot_5_meta['subtitle'],
		! empty( $wi_slot_5_meta['disabled'] )
	);
	?>

	<div id="we_edit_email_signup_5" class="we_edit_area">
		<?php
		webinarignition_display_option(
			$input_get['id'],
			$webinar_data->email_notiff_5,
			esc_html__( 'Toggle Email Notification #5', 'webinar-ignition' ),
			'email_notiff_5',
			esc_html__( 'You can have this notification sent out or not...', 'webinar-ignition' ),
			esc_html__( 'enabled', 'webinar-ignition' ) . ' [on], ' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [off]'
		);
		?>
		<div class="email_notiff_5" id="email_notiff_5_on">

			<?php
			webinarignition_display_field(
				$input_get['id'],
				$webinar_data->email_notiff_sbj_5,
				esc_html__( 'Subject', 'webinar-ignition' ),
				'email_notiff_sbj_5',
				esc_html__( 'This is the subject line...', 'webinar-ignition' ),
				esc_html__( 'Subject Line...', 'webinar-ignition' )
			);
			webinarignition_display_wpeditor(
				$input_get['id'],
				$webinar_data->email_notiff_body_5,
				esc_html__( 'Body', 'webinar-ignition' ),
				'email_notiff_body_5',
				esc_html__( 'This your email that is sent out. Formatted with HTML...', 'webinar-ignition' ),
				'mail-body'
			);



			if ( ! property_exists( $webinar_data, 'templates_version' ) ) {

				$use_new_email_notiff_5_template = property_exists( $webinar_data, 'use_new_email_notiff_5_template' ) ? $webinar_data->use_new_email_notiff_5_template : 'no';

				webinarignition_display_option(
					$input_get['id'],
					$use_new_email_notiff_5_template,
					esc_html__( 'Use New Email-template?', 'webinar-ignition' ),
					'use_new_notiff_5_template_options',
					esc_html__( 'You can choose to use the new template options. NB: Using the new templates on old webinars may break your html, so be careful.', 'webinar-ignition' ),
					esc_html__( 'Use New Email-template', 'webinar-ignition' ) . ' [yes], ' . esc_html__( 'Use Legacy Email-template', 'webinar-ignition' ) . ' [no]'
				);

			}

			?>

			<div class="use_new_notiff_5_template_options" id="use_new_notiff_5_template_options_yes">

				<?php

				$email_notiff_5_heading = property_exists( $webinar_data, 'email_notiff_5_heading' ) ? $webinar_data->email_notiff_5_heading : esc_html__( 'Webinar replay is going down soon!', 'webinar-ignition' );
				webinarignition_display_field(
					$input_get['id'],
					$email_notiff_5_heading,
					esc_html__( 'Heading', 'webinar-ignition' ),
					'email_notiff_5_heading',
					esc_html__( 'This is the text shown in the email header.', 'webinar-ignition' ),
					''
				);

				$email_notiff_5_preview = property_exists( $webinar_data, 'email_notiff_5_preview' ) ? $webinar_data->email_notiff_5_preview : esc_html__( 'The webinar replay is going down soon...', 'webinar-ignition' );
				webinarignition_display_field(
					$input_get['id'],
					$email_notiff_5_preview,
					esc_html__( 'Preview', 'webinar-ignition' ),
					'email_notiff_5_preview',
					esc_html__( 'This is the bit of text below or next to an email\'s subject line in the inbox. Leave empty if you would like to use the header text above instead. ', 'webinar-ignition' ),
					''
				);

				$show_or_hide_local_notiff_5_footer = property_exists( $webinar_data, 'show_or_hide_local_notiff_5_footer' ) ? $webinar_data->show_or_hide_local_notiff_5_footer : 'hide';

				webinarignition_display_option(
					$input_get['id'],
					$show_or_hide_local_notiff_5_footer,
					esc_html__( 'Webinar-Specific Footer', 'webinar-ignition' ),
					'show_or_hide_local_notiff_5_footer',
					esc_html__( 'You can show footer styling for just this webinar, or use global settings for all webinars. To configure the global footer, go to ', 'webinar-ignition' ) . ' <a target="_blank" href="' . home_url() . '/wp-admin/admin.php?page=webinarignition_settings&tab=email-templates" >WebnarIgnition\'s Settings Page</a>',
					esc_html__( 'Use Webinar-Specific Footer', 'webinar-ignition' ) . ' [show], ' . esc_html__( 'Use Global Footer', 'webinar-ignition' ) . ' [hide]'
				);

				?>

				<div class="show_or_hide_local_notiff_5_footer" id="show_or_hide_local_notiff_5_footer_show">

					<?php

						$local_notiff_5_footer = property_exists( $webinar_data, 'local_notiff_5_footer' ) ? $webinar_data->local_notiff_5_footer : $default_local_email_footer;

						webinarignition_display_wpeditor(
							$input_get['id'],
							$local_notiff_5_footer,
							esc_html__( 'Email Notification #5 Footer', 'webinar-ignition' ),
							'local_notiff_5_footer',
							esc_html__( 'Your footer for this email only...', 'webinar-ignition' ),
							'mail-footer-local'
						);

						?>

				</div>

			</div>

				<?php

					webinarignition_display_option(
						$input_get['id'],
						'hide',
						esc_html__( 'Email Notification #5 Email Test', 'webinar-ignition' ),
						'notification_5_email_test',
						esc_html__( 'Test the email template you have created.', 'webinar-ignition' ),
						esc_html__( 'Enable Email Test', 'webinar-ignition' ) . ' [show],' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [hide]'
					);

					?>
				<div class="notification_5_email_test" id="notification_5_email_test_show" style="display: none;">

						<?php

						webinarignition_display_field(
							$input_get['id'],
							$current_user->user_email,
							esc_html__( 'Notification Email Address', 'webinar-ignition' ),
							'test_notice_5_email_address',
							esc_html__( 'Specify the email address to which the test email should be sent', 'webinar-ignition' ),
							esc_html__( 'name@example.com', 'webinar-ignition' )
						);

						?>

					<div class="editSection">
							<div class="inputTitle">
									<div class="inputTitleCopy"><?php esc_html_e( 'Send Email Test', 'webinar-ignition' ); ?></div>
									<div class="inputTitleHelp"><?php esc_html_e( 'Click to send the email test.', 'webinar-ignition' ); ?></div>
							</div>
							<div class="inputSection" style="padding-top:20px; padding-bottom: 30px;">
									<a href="#" class="send_email_test btn btn-primary" data-use_new_templatefieldid="use_new_notiff_5_template_options" data-emailheadingfieldid="email_notiff_5_heading"  data-emailpreviewfieldid="email_notiff_5_preview" data-emailsubjectfieldid = "email_notiff_sbj_5" data-bodyeditorid="wp-email_notiff_body_5-wrap" data-footereditorid="wp-local_notiff_5_footer-wrap" data-showhideinputid="show_or_hide_local_notiff_5_footer_show" data-emailfieldid="test_notice_5_email_address" ><?php esc_html_e( 'Send Email Test', 'webinar-ignition' ); ?></a>
							</div>
							<br clear="left">
					</div>

				</div>

			<?php


			webinarignition_display_info(
				esc_html__( 'Supported Placeholders:', 'webinar-ignition' ),
				esc_html__( 'Lead Email:', 'webinar-ignition' ) . ' {EMAIL} - ' . esc_html__( 'Webinar HTML link:', 'webinar-ignition' ) . ' {LINK} - ' . esc_html__( 'Date:', 'webinar-ignition' ) . ' {DATE} - ' . esc_html__( 'Title:', 'webinar-ignition' ) .
				' {TITLE} -  ' . esc_html__( 'HOST:', 'webinar-ignition' ) . ' {HOST} - {DATE_ONLY} - {TIME} - {TZ} - {CALENDAR} - {CALENDAR:Text}'
			);

			if ( function_exists( 'wi_mail_notif_render_tab8_slot_schedule_section' ) ) {
				wi_mail_notif_render_tab8_slot_schedule_section( $input_get['id'], 5, $webinar_data, $webinar_date_format );
			}//end if

			?>
		</div>
	</div>

	<?php

		webinarignition_display_edit_toggle(
			'comments',
			esc_html__( 'Live Console Q&A', 'webinar-ignition' ),
			'console-q-and-a',
			esc_html__( 'Settings for your console Q&A', 'webinar-ignition' )
		);

		?>

	<div id="console-q-and-a" class="we_edit_area">

		<?php

			$csv_key = ! empty( $webinar_data->csv_key ) ? $webinar_data->csv_key : wp_generate_password( 16, false );

			webinarignition_display_field(
				$input_get['id'],
				$csv_key,
				esc_html__( 'CSV Download Key', 'webinar-ignition' ),
				'csv_key',
				esc_html__( 'This is the csv download link key. Append it to the webinar url to download the questions csv file.', 'webinar-ignition' ),
				''
			);

			$console_q_notifications = property_exists( $webinar_data, 'console_q_notifications' ) ? $webinar_data->console_q_notifications : 'no';

			webinarignition_display_option(
				$input_get['id'],
				$console_q_notifications,
				esc_html__( 'Enable Question Notifications', 'webinar-ignition' ),
				'console_q_notifications',
				esc_html__( 'You can allow support staff to receive questions and answer them for you', 'webinar-ignition' ),
				esc_html__( 'disabled', 'webinar-ignition' ) . ' [no],' . esc_html__( 'enabled', 'webinar-ignition' ) . ' [yes]'
			);

			?>

		<div class="console_q_notifications" id="console_q_notifications_yes">

			<?php

					$enable_first_question_notification = property_exists( $webinar_data, 'enable_first_question_notification' ) ? $webinar_data->enable_first_question_notification : 'no';

					webinarignition_display_option(
						$input_get['id'],
						$enable_first_question_notification,
						esc_html__( 'Send Questions Notifications After The First Question', 'webinar-ignition' ),
						'enable_first_question_notification',
						esc_html__( 'You can choose the question notification to be sent immediately after the first question.', 'webinar-ignition' ),
						esc_html__( 'enabled', 'webinar-ignition' ) . ' [yes], ' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [no]'
					);


					if ( ! webinarignition_is_auto( $webinar_data ) ) {

						$first_question_notification_sent = property_exists( $webinar_data, 'first_question_notification_sent' ) ? $webinar_data->first_question_notification_sent : 'no';

						webinarignition_display_option(
							$input_get['id'],
							$first_question_notification_sent,
							esc_html__( 'After-First-Question Email Notification Status', 'webinar-ignition' ),
							'first_question_notification_sent',
							esc_html__( 'You can choose to requeue this notification if it has been sent already.', 'webinar-ignition' ),
							esc_html__( 'Sent', 'webinar-ignition' ) . ' [yes], ' . esc_html__( 'Queued', 'webinar-ignition' ) . ' [no]'
						);

					}

					if ( ! webinarignition_is_auto( $webinar_data ) ) {

						$enable_after_webinar_question_notification = property_exists( $webinar_data, 'enable_after_webinar_question_notification' ) ? $webinar_data->enable_after_webinar_question_notification : 'no';

						webinarignition_display_option(
							$input_get['id'],
							$enable_after_webinar_question_notification,
							esc_html__( 'Send Questions Notifications After The Webinar Has Closed', 'webinar-ignition' ),
							'enable_after_webinar_question_notification',
							esc_html__( 'You can choose the question notification to be sent as soon as the webinar has ended.', 'webinar-ignition' ),
							esc_html__( 'enabled', 'webinar-ignition' ) . ' [yes], ' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [no]'
						);

					} else {

						$enable_after_webinar_question_notification = property_exists( $webinar_data, 'enable_after_webinar_question_notification' ) ? $webinar_data->enable_after_webinar_question_notification : 'no';

						webinarignition_display_option(
							$input_get['id'],
							$enable_after_webinar_question_notification,
							esc_html__( 'Send Questions Notifications After The Webinar Has Ended', 'webinar-ignition' ),
							'enable_after_webinar_question_notification',
							esc_html__( 'You can choose the question notification to be sent as soon as the webinar has ended.', 'webinar-ignition' ),
							esc_html__( 'enabled', 'webinar-ignition' ) . ' [yes], ' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [no]'
						);

					}//end if

					if ( ! webinarignition_is_auto( $webinar_data ) ) {

						$after_webinar_questions_notification_sent = property_exists( $webinar_data, 'after_webinar_questions_notification_sent' ) ? $webinar_data->after_webinar_questions_notification_sent : 'no';

						webinarignition_display_option(
							$input_get['id'],
							$after_webinar_questions_notification_sent,
							esc_html__( 'After-Webinar-Question Email Notification Status', 'webinar-ignition' ),
							'after_webinar_questions_notification_sent',
							esc_html__( 'You can choose to requeue this notification if it has been sent already.', 'webinar-ignition' ),
							esc_html__( 'Sent', 'webinar-ignition' ) . ' [yes], ' . esc_html__( 'Queued', 'webinar-ignition' ) . ' [no]'
						);

					}

					$send_host_questions_notifications = property_exists( $webinar_data, 'send_host_questions_notifications' ) ? $webinar_data->send_host_questions_notifications : 'no';

					webinarignition_display_option(
						$input_get['id'],
						$send_host_questions_notifications,
						esc_html__( 'Send Questions Notifications To Host', 'webinar-ignition' ),
						'send_host_questions_notifications',
						esc_html__( 'You can choose to send the questions notifications to the webinar host (in addition to support staff).', 'webinar-ignition' ),
						esc_html__( 'disabled', 'webinar-ignition' ) . ' [no],' . esc_html__( 'enabled', 'webinar-ignition' ) . ' [yes]'
					);

					?>

						<div class="send_host_questions_notifications" id="send_host_questions_notifications_yes">

							<?php

								$host_questions_notifications_email = ! empty( $webinar_data->host_questions_notifications_email ) ? $webinar_data->host_questions_notifications_email : '';

								webinarignition_display_field(
									$input_get['id'],
									$host_questions_notifications_email,
									esc_html__( 'Host Email Address', 'webinar-ignition' ),
									'host_questions_notifications_email',
									esc_html__( 'This is the email address to send the question notifications to', 'webinar-ignition' ),
									esc_html__( 'host@example.com', 'webinar-ignition' ),
									'email'
								);

								?>

						</div>

					<div class="editSection">

							<div class="inputTitle" style="width: auto; border: none;">
									<div class="inputTitleCopy" ><?php esc_html_e( 'Question Notifications', 'webinar-ignition' ); ?></div>
									<div class="inputTitleHelp" ><?php esc_html_e( 'Sent to support staff & host.', 'webinar-ignition' ); ?></div>
							</div>
							<br clear="left" >
					</div>

					<?php

					$qstn_notification_email_sbj = property_exists( $webinar_data, 'qstn_notification_email_sbj' ) ? $webinar_data->qstn_notification_email_sbj : esc_html__( 'You have new support questions for webinar ', 'webinar-ignition' ) . $webinar_data->webinar_desc;

					webinarignition_display_field(
						$input_get['id'],
						$qstn_notification_email_sbj,
						esc_html__( 'Subject', 'webinar-ignition' ),
						'qstn_notification_email_sbj',
						esc_html__( 'This is the subject line for notifications sent to support staff', 'webinar-ignition' ),
						''
					);

					$qstn_notification_email_body = property_exists( $webinar_data, 'qstn_notification_email_body' ) ? $webinar_data->qstn_notification_email_body : esc_html__( 'Hi', 'webinar-ignition' ) . ' {support}, {attendee} ' . esc_html__( 'has asked a question in the', 'webinar-ignition' ) . ' {webinarTitle} ' . esc_html__( 'webinar and needs an answer. Click', 'webinar-ignition' ) . ' {link} ' . esc_html__( 'to answer this question now.', 'webinar-ignition' );

					webinarignition_display_wpeditor(
						$input_get['id'],
						$qstn_notification_email_body,
						esc_html__( 'Email Body', 'webinar-ignition' ),
						'qstn_notification_email_body',
						esc_html__( 'Notification email body copy...', 'webinar-ignition' ),
						'mail-body'
					);

					$default_answer_email_body = '<p>' . esc_html__( 'Hi', 'webinar-ignition' ) . ' {ATTENDEE},</p>' . "\n\n"
						. '<p>' . esc_html__( 'Thank you for your question:', 'webinar-ignition' ) . '</p>' . "\n\n"
						. '<p>"{QUESTION}"</p>' . "\n\n"
						. '<p>{ANSWER}</p>' . "\n\n"
						. '<p>' . esc_html__( 'Best regards,', 'webinar-ignition' ) . '</p>' . "\n"
						. '<p>{SUPPORTNAME}</p>';

					$qstn_answer_email_body = ! empty( $webinar_data->qstn_answer_email_body ) ? $webinar_data->qstn_answer_email_body : $default_answer_email_body;

					webinarignition_display_wpeditor(
						$input_get['id'],
						$qstn_answer_email_body,
						esc_html__( 'Answer Body', 'webinar-ignition' ),
						'qstn_answer_email_body',
						esc_html__( 'Answer email body copy...', 'webinar-ignition' ),
						'mail-body'
					);



					$show_or_hide_local_qstn_answer_email_footer = property_exists( $webinar_data, 'show_or_hide_local_qstn_answer_email_footer' ) ? $webinar_data->show_or_hide_local_qstn_answer_email_footer : 'hide';

					webinarignition_display_option(
						$input_get['id'],
						$show_or_hide_local_qstn_answer_email_footer,
						esc_html__( 'Webinar-Specific Footer', 'webinar-ignition' ),
						'show_or_hide_local_qstn_answer_email_footer',
						esc_html__( 'You can show footer styling for just this webinar, or use global settings for all webinars. To configure the global footer, go to ', 'webinar-ignition' ) . ' <a target="_blank" href="' . home_url() . '/wp-admin/admin.php?page=webinarignition_settings&tab=email-templates" >WebnarIgnition\'s Settings Page</a>',
						esc_html__( 'Use Webinar-Specific Footer', 'webinar-ignition' ) . ' [show], ' . esc_html__( 'Use Global Footer', 'webinar-ignition' ) . ' [hide]'
					);

					?>

				<div class="show_or_hide_local_qstn_answer_email_footer" id="show_or_hide_local_qstn_answer_email_footer_show">

					<?php

						$default_answer_email_footer = '<table style="margin: auto;" role="presentation" border="0" width="100%" cellspacing="0" cellpadding="0" align="center"> '
								. '<tbody> <tr> <td class="bg_black footer email-section" style="text-align: center; background: #000000; padding: 2.5em; padding-top: 0; color: rgba(255,255,255,.5);" valign="middle">'
								. ' <table style="margin: 0 auto;"> <tbody> <tr> <td valign="top" width="100%"> <table role="presentation" border="0" width="100%" cellspacing="0" cellpadding="0"> '
								. '<tbody> <tr> <td style="text-align: center; padding-right: 10px;"> '
								. '<p style="color: rgba(255,255,255,.5);">' . /* translators: Branding line above the WebinarIgnition logo in an email footer, e.g. "Powered by". */ esc_html__( 'Powered by', 'webinar-ignition' ) . '</p></td></tr><tr> <td style="text-align: center; padding-right: 10px;"> <div class="mLogoIMG">'
								. '<a href="{AFFILIATE}" target="_blank" rel="noopener"><img class="welogo" src="' . WEBINARIGNITION_URL . 'images/wi-logo.png" alt="" width="284" border="0"/></a></div></td></tr><tr> '
								. '<td style="color: rgba(255,255,255,.5); text-align: center; padding-right: 10px;"> <p style="color: rgba(255,255,255,.5);">WebinarIgnition | ' . esc_html__( 'The Most Powerful Webinar Platform for Live &amp; Automated Webinars', 'webinar-ignition' ) . '</p></td></tr><tr> '
								. '<td style="color: rgba(255,255,255,.5); text-align: center; padding-right: 10px;"> <p style="color: rgba(255,255,255,.5);">Â©{YEAR}WebinarIgnition. ' . esc_html__( 'All Rights Reserved', 'webinar-ignition' ) . '</p></td></tr></tbody> </table> </td></tr></tbody> </table> </td></tr></tbody> </table>';
						$qstn_answer_email_footer    = ! empty( $webinar_data->qstn_answer_email_footer ) ? $webinar_data->qstn_answer_email_footer : $default_answer_email_footer;

						webinarignition_display_wpeditor(
							$input_get['id'],
							$qstn_answer_email_footer,
							esc_html__( 'Answer Email Footer Copy', 'webinar-ignition' ),
							'qstn_answer_email_footer',
							esc_html__( 'Answer email footer copy...', 'webinar-ignition' ),
							'mail-footer-local'
						);

						?>

				</div>

			<?php

					$enable_support = property_exists( $webinar_data, 'enable_support' ) ? $webinar_data->enable_support : 'no';

					webinarignition_display_option(
						$input_get['id'],
						$enable_support,
						esc_html__( 'Enable Support Staff', 'webinar-ignition' ),
						'enable_support',
						esc_html__( 'You can choose to have support to answer questions on your behalf', 'webinar-ignition' ),
						esc_html__( 'disabled', 'webinar-ignition' ) . ' [no],' . esc_html__( 'enabled', 'webinar-ignition' ) . ' [yes]'
					);

					?>

			<div class="enable_support" id="enable_support_yes">

				<div class="editSection">

						<div class="inputTitle" style="width: auto; border: none;">
								<div class="inputTitleCopy" ><?php esc_html_e( 'Add Support Members', 'webinar-ignition' ); ?></div>
								<div class="inputTitleHelp" ><?php esc_html_e( 'You can choose users who will receive email notifications.', 'webinar-ignition' ); ?></div>
						</div>

						<br clear="left" >

				</div>

				<?php $support_staff_count = ( property_exists( $webinar_data, 'support_staff_count' ) && (int) $webinar_data->support_staff_count > 0 ) ? $webinar_data->support_staff_count : '0'; ?>

				<input type="hidden" name="support_staff_count" id="support_staff_count" value="<?php echo esc_attr( $support_staff_count ); ?>">

				<?php if ( ! empty( $support_staff_count ) ) : ?>

					<?php

					for ( $x = 1; $x <= $support_staff_count; $x++ ) {

						$member_email_str      = 'member_email_' . $x;
						$member_first_name_str = 'member_first_name_' . $x;
						$member_last_name_str  = 'member_last_name_' . $x;

						if ( isset( $webinar_data->{'member_email_' . $x} ) && isset( $webinar_data->{'member_first_name_' . $x} ) && isset( $webinar_data->{'member_last_name_' . $x} ) ) {

							$member = get_user_by( 'email', $webinar_data->{'member_email_' . $x} );

							if ( $member && property_exists( $webinar_data, $member_email_str ) && property_exists( $webinar_data, $member_first_name_str ) && property_exists( $webinar_data, $member_last_name_str ) ) :

								$member_email      = $webinar_data->{$member_email_str};
								$member_first_name = $webinar_data->{$member_first_name_str};
								$member_last_name  = $webinar_data->{$member_last_name_str};

								?>

								<div class="newMember">
									<div class="editSection" style="border-bottom:none;">
										<div class="inputTitle">
										<div class="inputTitleCopy"><?php esc_html_e( 'Support Staff Email', 'webinar-ignition' ); ?></div>
										<div class="inputTitleHelp"><?php esc_html_e( 'This is the email address of the support staff member', 'webinar-ignition' ); ?></div>
										</div>
										<div class="inputSection">
										<input class="inputField elem member_email" placeholder="<?php esc_html_e( 'supportmember@website.com', 'webinar-ignition' ); ?>" type="email" value="<?php echo esc_attr( $member_email ); ?>" name="member_email_<?php echo esc_attr( $x ); ?>">
										</div>
										<br clear="left" >
									</div>
									<div class="editSection" style="border-bottom:none;">
										<div class="inputTitle">
										<div class="inputTitleCopy"><?php esc_html_e( 'Support Staff First Name', 'webinar-ignition' ); ?></div>
										</div>
										<div class="inputSection">
										<input class="inputField elem member_first_name" placeholder="<?php esc_html_e( 'John', 'webinar-ignition' ); ?>" type="text" value="<?php echo esc_attr( $member_first_name ); ?>" name="member_first_name_<?php echo esc_attr( $x ); ?>">
										</div>
										<br clear="left">
									</div>
									<div class="editSection">
										<div class="inputTitle">
										<div class="inputTitleCopy"><?php esc_html_e( 'Support Staff Last Name', 'webinar-ignition' ); ?></div>
										</div>
										<div class="inputSection">
										<input class="inputField elem member_last_name" placeholder="<?php esc_html_e( 'Doe', 'webinar-ignition' ); ?>" type="text" value="<?php echo esc_attr( $member_last_name ); ?>" name="member_last_name_<?php echo esc_attr( $x ); ?>">
										</div>
										<br clear="left" >
										<div class="deleteMember">
										<button type="button" class="btn btn-danger"><?php esc_html_e( 'Delete Support Staff Member', 'webinar-ignition' ); ?></button>
										</div>
									</div>
								</div>

								<?php


							endif;

						}//end if
					}//end for

					?>


				<?php endif; ?>

				<div class="editSection" id="addMemberButtonContainer">
						<div class="inputTitle">
								<div class="inputTitleCopy"><?php esc_html_e( 'Add Support Member', 'webinar-ignition' ); ?></div>
								<div class="inputTitleHelp"><?php esc_html_e( 'You can choose to add another support staff member. Doing so will create a new WordPress user.', 'webinar-ignition' ); ?></div>
						</div>
						<div class="inputSection" style="padding-top:20px; padding-bottom: 30px;">
								<a href="#" id="add_support_member" class="opts-grp-send_host_questions_file optionSelector" data-total=""><i class="icon-plus iconOpts "></i> <?php esc_html_e( 'Add Support Member', 'webinar-ignition' ); ?></a>
						</div>
						<br clear="left">
				</div>

			</div>



		</div>

			<?php

					$enable_multiple_hosts = property_exists( $webinar_data, 'enable_multiple_hosts' ) ? $webinar_data->enable_multiple_hosts : 'no';

					webinarignition_display_option(
						$input_get['id'],
						$enable_multiple_hosts,
						esc_html__( 'Enable Multiple Hosts', 'webinar-ignition' ),
						'enable_multiple_hosts',
						esc_html__( 'You can choose to have more than one host', 'webinar-ignition' ),
						esc_html__( 'disabled', 'webinar-ignition' ) . ' [no],' . esc_html__( 'enabled', 'webinar-ignition' ) . ' [yes]'
					);

					?>

			<div class="enable_multiple_hosts" id="enable_multiple_hosts_yes">

				<div class="editSection">

						<div class="inputTitle" style="width: auto; border: none;">
								<div class="inputTitleCopy" ><?php esc_html_e( 'Add Host Members', 'webinar-ignition' ); ?></div>
								<div class="inputTitleHelp" ><?php esc_html_e( 'You can choose to add multiple hosts.', 'webinar-ignition' ); ?></div>
						</div>

						<br clear="left" >

				</div>

				<?php $host_member_count = ( isset( $webinar_data->host_member_count ) && (int) $webinar_data->host_member_count > 0 ) ? $webinar_data->host_member_count : '0'; ?>

				<input type="hidden" name="host_member_count" id="host_member_count" value="<?php echo esc_attr( $host_member_count ); ?>">

				<?php if ( ! empty( $host_member_count ) ) : ?>

					<?php

					for ( $x = 1; $x <= $host_member_count; $x++ ) {

						$host_member_email_str      = 'host_member_email_' . $x;
						$host_member_first_name_str = 'host_member_first_name_' . $x;
						$host_member_last_name_str  = 'host_member_last_name_' . $x;


						if ( isset( $webinar_data->{'host_member_email_' . $x} ) && isset( $webinar_data->{'host_member_first_name_' . $x} ) && isset( $webinar_data->{'host_member_last_name_' . $x} ) ) {

							$host_member = get_user_by( 'email', $webinar_data->{'host_member_email_' . $x} );

							if ( $host_member && property_exists( $webinar_data, $host_member_email_str ) && property_exists( $webinar_data, $host_member_first_name_str ) && property_exists( $webinar_data, $host_member_last_name_str ) ) :

								$host_member_email      = $webinar_data->{$host_member_email_str};
								$host_member_first_name = $webinar_data->{$host_member_first_name_str};
								$host_member_last_name  = $webinar_data->{$host_member_last_name_str};

								?>

								<div class="newMember">
									<div class="editSection" style="border-bottom:none;">
										<div class="inputTitle">
										<div class="inputTitleCopy"><?php esc_html_e( 'Member Email', 'webinar-ignition' ); ?></div>
										<div class="inputTitleHelp"><?php esc_html_e( 'This is the email address of the host staff host_member', 'webinar-ignition' ); ?></div>
										</div>
										<div class="inputSection">
										<input class="inputField elem host_member_email" placeholder="<?php esc_html_e( 'host_member_email@example.com', 'webinar-ignition' ); ?>" type="email" value="<?php echo esc_attr( $host_member_email ); ?>" name="host_member_email_<?php echo esc_attr( $x ); ?>">
										</div>
										<br clear="left" >
									</div>
									<div class="editSection" style="border-bottom:none;">
										<div class="inputTitle">
										<div class="inputTitleCopy"><?php esc_html_e( 'Member First Name', 'webinar-ignition' ); ?></div>
										</div>
										<div class="inputSection">
										<input class="inputField elem host_member_first_name" placeholder="<?php esc_html_e( 'John', 'webinar-ignition' ); ?>" type="text" value="<?php echo esc_attr( $host_member_first_name ); ?>" name="host_member_first_name_<?php echo esc_attr( $x ); ?>">
										</div>
										<br clear="left">
									</div>
									<div class="editSection">
										<div class="inputTitle">
										<div class="inputTitleCopy"><?php esc_html_e( 'Member Last Name', 'webinar-ignition' ); ?></div>
										</div>
										<div class="inputSection">
										<input class="inputField elem host_member_last_name" placeholder="<?php esc_html_e( 'Doe', 'webinar-ignition' ); ?>" type="text" value="<?php echo esc_attr( $host_member_last_name ); ?>" name="host_member_last_name_<?php echo esc_attr( $x ); ?>">
										</div>
										<br clear="left">
									</div>
									<div class="editSection">
										<div class="deleteMember">
										<button type="button" class="btn btn-danger"><?php esc_html_e( 'Delete Additional Host', 'webinar-ignition' ); ?></button>
										</div>
									</div>
								</div>

								<?php


							endif;

						}//end if
					}//end for

					?>

				<?php endif; ?>

				<div class="editSection" id="addHostMemberButtonContainer">
						<div class="inputTitle">
								<div class="inputTitleCopy"><?php esc_html_e( 'Add Host Member', 'webinar-ignition' ); ?></div>
								<div class="inputTitleHelp"><?php esc_html_e( 'You can choose to add another host. Doing so will create a new WordPress user with the same privileges as the main host.', 'webinar-ignition' ); ?></div>
						</div>
						<div class="inputSection" style="padding-top:20px; padding-bottom: 30px;">
								<a href="#" id="add_host_member" class="opts-grp-send_host_questions_file optionSelector" data-total=""><i class="icon-plus iconOpts"></i> <?php esc_html_e( 'Add Host Member', 'webinar-ignition' ); ?></a>
						</div>
						<br clear="left">
				</div>

			</div>


	</div>

	<?php

	// if ( webinarignition_is_auto( $webinar_data ) ) {

	// 	webinarignition_display_edit_toggle(
	// 		'comments',
	// 		esc_html__( 'TXT Reminder - Send out TXT MSG 1 Hour Before Live...', 'webinar-ignition' ),
	// 		'we_edit_twilio',
	// 		esc_html__( 'This is a txt msg that is sent out 1 hour before live...', 'webinar-ignition' )
	// 	);

	// } else {

	// 	webinarignition_display_edit_toggle(
	// 		'comments',
	// 		esc_html__( 'TXT Reminder - Send out TXT MSG Before Live...', 'webinar-ignition' ),
	// 		'we_edit_twilio',
	// 		esc_html__( 'This is a txt msg that is sent out before live...', 'webinar-ignition' )
	// 	);


	// }

	?>

	<!-- <div id="we_edit_twilio" class="we_edit_area">
		<?php
		// webinarignition_display_option(
		// 	$input_get['id'],
		// 	$webinar_data->email_twilio,
		// 	esc_html__( 'Toggle TXT Notification', 'webinar-ignition' ),
		// 	'email_twilio',
		// 	esc_html__( 'You can have this notification sent out or not...', 'webinar-ignition' ),
		// 	esc_html__( 'Enable TXT Notification', 'webinar-ignition' ) . ' [on], ' . esc_html__( 'Disable TXT Notification', 'webinar-ignition' ) . ' [off]'
		// );
		?>
		<div class="email_twilio" id="email_twilio_on">
			<?php
			// webinarignition_display_field(
			// 	$input_get['id'],
			// 	$webinar_data->twilio_id,
			// 	esc_html__( 'Twilio Account ID', 'webinar-ignition' ),
			// 	'twilio_id',
			// 	__( "This is your twilio account ID... <br><b><a href='https://www.twilio.com/' target='_blank'>Create Twilio Account</a></b>", 'webinarignition' ),
			// 	esc_html__( 'Twilio Account SID', 'webinar-ignition' )
			// );
			// webinarignition_display_field(
			// 	$input_get['id'],
			// 	$webinar_data->twilio_token,
			// 	esc_html__( 'Twilio Account Token', 'webinar-ignition' ),
			// 	'twilio_token',
			// 	esc_html__( 'This is your account token...', 'webinar-ignition' ),
			// 	esc_html__( 'Twilio Account Token', 'webinar-ignition' ),
			// 	'password'
			// );
			// webinarignition_display_field(
			// 	$input_get['id'],
			// 	$webinar_data->twilio_number,
			// 	esc_html__( 'Twilio Phone Number', 'webinar-ignition' ),
			// 	'twilio_number',
			// 	__( 'This is your twilio number that you want the txt msg to be from...<br><b>Example: +19253456789</b>', 'webinar-ignition' ),
			// 	'+1XXXXXXXXXX'
			// );
			// webinarignition_display_textarea(
			// 	$input_get['id'],
			// 	$webinar_data->twilio_msg,
			// 	esc_html__( 'Txt Message', 'webinar-ignition' ),
			// 	'twilio_msg',
			// 	esc_html__( 'This is the txt message that is sent out, shortcode with {LINK} for the URL, but we suggest you creating a tinyURL...', 'webinar-ignition' ),
			// 	esc_html__( 'TXT MSG here...', 'webinar-ignition' )
			// );

			// webinarignition_display_info(
			// 	esc_html__( 'Send Test SMS:', 'webinar-ignition' ),
			// 	esc_html__( 'Send a test text message to check your Twilio configuration.', 'webinar-ignition' )
			// 	. '<div>'
			// 	. '<div style="color: #FF0038">' . esc_html__( 'NOTE: You MUST Save & Update your settings before testing.', 'webinar-ignition' ) . '</div>'
			// 	. '<input type="text" id="webinarignition_test_sms_number" class="inputField" style="width: 200px !important; height: 40px !important; margin-top: 7px; line-height:inherit !important;" /> <div style="margin-top:6px;display: inline-block" id="webinarignition_test_sms" class="grey-btn">' . esc_html__( 'Send SMS', 'webinar-ignition' ) . '</div>'
			// 	. '</div>'
			// );
			// ?>
			// <?php
			// 	webinarignition_display_date_picker(
			// 		$input_get['id'],
			// 		$webinar_data->email_twilio_date,
			// 		'm-d-Y',
			// 		esc_html__( 'Scheduled Date', 'webinar-ignition' ),
			// 		'email_twilio_date',
			// 		esc_html__( 'This is the date on which this txt message is out sent out...', 'webinar-ignition' ),
			// 		esc_html__( 'Scheduled Date...', 'webinar-ignition' ),
			// 		$webinar_date_format
			// 	);

			// 	webinarignition_display_time_picker(
			// 		$input_get['id'],
			// 		$webinar_data->email_twilio_time,
			// 		esc_html__( 'Scheduled Time', 'webinar-ignition' ),
			// 		'email_twilio_time',
			// 		esc_html__( 'This is the time that the will be sent out on the date (above)...', 'webinar-ignition' )
			// 	);

			// 	webinarignition_display_option(
			// 		$input_get['id'],
			// 		$webinar_data->email_twilio_status,
			// 		esc_html__( 'Status Of TXT MSG', 'webinar-ignition' ),
			// 		'email_twilio_status',
			// 		esc_html__( 'This will tell if this TXT MSG was sent out or not.', 'webinar-ignition' ),
			// 		esc_html__( 'TXT MSG Queued', 'webinar-ignition' ) . ' [queued], ' . esc_html__( 'TXT MSG Has Been Sent', 'webinar-ignition' ) . ' []'
			// 	);
				?>
		</div>
	</div> -->
	<?php
	webinarignition_display_edit_toggle(
		'file-alt',
		esc_html__( 'Logs', 'webinar-ignition' ),
		'we_view_log',
		esc_html__( 'View the notification transmission logs', 'webinar-ignition' )
	);

	$log_types = array( WebinarIgnition_Logs::LIVE_EMAIL, WebinarIgnition_Logs::LIVE_SMS );

	if ( webinarignition_is_auto( $webinar_data ) ) {
		$log_types                      = array( WebinarIgnition_Logs::AUTO_EMAIL, WebinarIgnition_Logs::AUTO_SMS );
		$webinar_data->webinar_timezone = false;
	}
	?>
	<div id="we_view_log" class="we_edit_area" data-campaign-id="<?php echo absint( $input_get['id'] ); ?>" data-webinar-id="<?php echo absint( $webinar_data->id ); ?>">
	<?php 
		$webinar_timezone = isset($webinar_data->webinar_timezone) ? $webinar_data->webinar_timezone : false; 
		webinarignition_show_logs( $input_get['id'], $log_types, 1, $webinar_timezone ); 
	?>
	</div>

</div>
