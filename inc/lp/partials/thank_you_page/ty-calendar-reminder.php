<?php 

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * @var $webinar_data;
 * @var $leadId;
 */


// Check if page is using a Gutenberg theme and show appropriate message
$show_gb_mesasage = true;
if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
	$show_gb_mesasage = false;
} elseif ( function_exists( 'webinarignition_is_site_editor_request' ) && webinarignition_is_site_editor_request() ) {
	$show_gb_mesasage = false;
}

// Show GB-hint only to admins and only when NOT already on a block theme.
// On classic CP hardcoded templates this is never useful → hidden there via $show_gb_mesasage logic.
if ( $show_gb_mesasage && is_user_logged_in() && current_user_can( 'manage_options' ) ) {
	?>
	<div class="wi-gutenberg-notice">
		<p style="margin: 0; color: #2c3e50; font-size: 14px; line-height: 1.4;">
			<?php echo __( 'Do Styles Look Ugly? (whether its a Font size, Button colors, etc) Use Our Built-in editable Gutenberg Pages', 'webinar-ignition' ); ?>
		</p>
	</div>
	<?php
}

// Validate that this shortcode is being used on the correct thank you page

$is_preview = get_query_var( 'preview' );
$thankyou_URL = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' );

?>

<?php $wi_calendarOption = ! empty( $webinar_data->ty_add_to_calendar_option ) ? $webinar_data->ty_add_to_calendar_option : 'enable'; 		
$thankyou_URL      = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' ); ?>

<?php if ( 'enable' === trim($wi_calendarOption) ) : ?>
	<div class="ticketSection ticketCalendarArea wiTicketSection" style="text-align: center;">
		<div class="optinHeadline12 wiOptinHeadline1">
		<?php
		webinarignition_display(
			$webinar_data->ty_calendar_headline,
			__( 'Add To Your Calendar', 'webinar-ignition' )
		);
		?>
		</div>
		<?php
			webinarignition_display(
				$webinar_data->ty_calendar_html,
				__( '<p>If you want more reminders for the event add the event date to your calendar...</p>', 'webinar-ignition' )
			);
		?>
		<!-- AUTO CODE BLOCK AREA -->
		<?php if ( webinarignition_is_auto( $webinar_data ) ) { ?>
			<?php
			if ( $is_preview ) {
				?>
				<!-- AUTO DATE -->
				<div class="wi-btns-wrap">
					<a href="#" class="wp-block-button__link wp-element-button small button wi-fse-primary-cta wiButton wiButton-block">
						<i class="icon-google-plus"></i> 
						<?php
						webinarignition_display(
							$webinar_data->ty_calendar_google,
							__( 'Google Calendar', 'webinar-ignition' )
						);
						?>
					</a>
					<a href="#" class="wp-block-button__link wp-element-button small button wi-fse-primary-cta wiButton wiButton-block">
						<i class="icon-calendar"></i> <?php webinarignition_display( $webinar_data->ty_calendar_ical, __( 'iCal / Outlook', 'webinar-ignition' ) ); ?>
					</a>
				</div>
				<?php
			} else {
				$googleCalendarURL = add_query_arg(
					array(
						'googlecalendarA' => '1', // This line ensures '=' is included
						'lid'             => $leadId,
					),
					$thankyou_URL
				);
				
				$iCalendarURL = add_query_arg(
					array(
						'icsA' => '1',
						'lid'  => $leadId,
					),
					$thankyou_URL
				);
				?>
				
				<!-- AUTO DATE -->
				<div class="wi-btns-wrap">
					<a href="<?php echo esc_url( $googleCalendarURL ); ?>" class="wp-block-button__link wp-element-button small button wi-fse-primary-cta wiButton wiButton-block" target="_blank">
						<i class="icon-google-plus"></i>
						<?php
						webinarignition_display(
							$webinar_data->ty_calendar_google,
							__( 'Google Calendar', 'webinar-ignition' )
						);
						?>
					</a>
					<a href="<?php echo esc_url( $iCalendarURL ); ?>" class="wp-block-button__link wp-element-button small button wi-fse-primary-cta wiButton wiButton-block" target="_blank">
						<i class="icon-calendar"></i>
						<?php
						webinarignition_display(
							$webinar_data->ty_calendar_ical,
							__( 'iCal / Outlook', 'webinar-ignition' )
						);
						?>
					</a>
				</div>
				<?php
			}//end if
			?>
		<?php } else { ?>
			<?php
			if ( $is_preview ) {
				?>
				<div class="wi-btns-wrap">
					<a href="#" class="wp-block-button__link wp-element-button small button wi-fse-primary-cta wiButton wiButton-block">
						<i class="icon-google-plus"></i>
						<?php
						webinarignition_display(
							$webinar_data->ty_calendar_google,
							__( 'Google Calendar', 'webinar-ignition' )
						);
						?>
					</a>
					<a href="#" class="wp-block-button__link wp-element-button wi-fse-primary-cta wiButton wiButton-block">
						<i class="icon-calendar"></i>
						<?php
						webinarignition_display(
							$webinar_data->ty_calendar_ical,
							__( 'iCal / Outlook', 'webinar-ignition' )
						);
						?>
					</a>
				</div>
				<?php
			} else {
				$googleCalendarURL = add_query_arg(
					array(
						'googlecalendar' => '1', // Ensure '=' is included
						'lid'            => $leadId,
					),
					$thankyou_URL
				);
			
				$iCalendarURL = add_query_arg(
					array(
						'ics' => '1', // Ensure '=' is included
						'lid' => $leadId,
					),
					$thankyou_URL
				);
				?>
				<div class="wi-btns-wrap">
					<a href="<?php echo esc_url( $googleCalendarURL ); ?>" class="wp-block-button__link wp-element-button wi-fse-primary-cta wiButton wiButton-block" target="_blank">
						<i class="icon-google-plus"></i>
						<?php
						webinarignition_display(
							$webinar_data->ty_calendar_google,
							__( 'Google Calendar', 'webinar-ignition' )
						);
						?>
					</a>
					<a href="<?php echo esc_url( $iCalendarURL ); ?>" class="wp-block-button__link wp-element-button wi-fse-primary-cta wiButton wiButton-block" target="_blank">
						<i class="icon-calendar"></i>
						<?php
						webinarignition_display(
							$webinar_data->ty_calendar_ical,
							__( 'iCal / Outlook', 'webinar-ignition' )
						);
						?>
					</a>
				</div>
				<?php
			}
			?>
			
			<?php
		}//end if
		?>
		<!-- END OF AUTO CODE BLOCK -->
		<?php
		if( $is_preview ){
			?>
			<div class="warning-text-container" style="margin-top: 20px;">
				<p class="warning-text-ty"><?php echo esc_html__('Register in incognito browser window to experience like the leads do.', 'webinar-ignition'); ?></p>
			</div>
			<?php
		}
		?>
	</div>
<?php endif; ?>
