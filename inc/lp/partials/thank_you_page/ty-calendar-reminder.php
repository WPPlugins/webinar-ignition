<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @var $webinar_data
 * @var $leadId
 */

$show_gb_mesasage = true;
if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
	$show_gb_mesasage = false;
} elseif ( function_exists( 'webinarignition_is_site_editor_request' ) && webinarignition_is_site_editor_request() ) {
	$show_gb_mesasage = false;
}

if ( $show_gb_mesasage && is_user_logged_in() && current_user_can( 'manage_options' ) ) {
	?>
	<div class="wi-gutenberg-notice">
		<p style="margin: 0; color: #2c3e50; font-size: 14px; line-height: 1.4;">
			<?php echo esc_html__( 'Do Styles Look Ugly? (whether its a Font size, Button colors, etc) Use Our Built-in editable Gutenberg Pages', 'webinar-ignition' ); ?>
		</p>
	</div>
	<?php
}

$wi_calendar_option = ! empty( $webinar_data->ty_add_to_calendar_option ) ? $webinar_data->ty_add_to_calendar_option : 'enable';
$thankyou_url       = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' );
$calendar_disabled  = class_exists( 'WiCalendarExport' ) && WiCalendarExport::is_ty_calendar_disabled();
$is_auto            = webinarignition_is_auto( $webinar_data );
$use_smart_ui       = ! $calendar_disabled && class_exists( 'WiCalendarExport' ) && 'smart' === WiCalendarExport::ty_calendar_ui_mode();

$google_calendar_url = '#';
$icalendar_url       = '#';
$calendar_lid        = '';
$calendar_lid_missing = false;
if ( class_exists( 'WiCalendarExport' ) ) {
	$ty_lead              = isset( $lead ) ? $lead : null;
	$google_link          = WiCalendarExport::build_ty_calendar_button_link( $webinar_data, 'google', $ty_lead );
	$ics_link             = WiCalendarExport::build_ty_calendar_button_link( $webinar_data, 'ics', $ty_lead );
	$google_calendar_url  = $google_link['url'];
	$icalendar_url        = $ics_link['url'];
	$calendar_lid         = $google_link['lid'];
	$calendar_lid_missing = $google_link['missing'];
} elseif ( isset( $leadId ) ) {
	$calendar_lid         = trim( (string) $leadId );
	$calendar_lid_missing = ( '' === $calendar_lid && ! $calendar_disabled );
}
if ( ! $calendar_disabled && ! $calendar_lid_missing && ! class_exists( 'WiCalendarExport' ) ) {
	$google_key = $is_auto ? 'googlecalendarA' : 'googlecalendar';
	$ics_key    = $is_auto ? 'icsA' : 'ics';
	$google_calendar_url = add_query_arg(
		array(
			$google_key => '1',
			'lid'       => $calendar_lid,
		),
		$thankyou_url
	);
	$icalendar_url = add_query_arg(
		array(
			$ics_key => '1',
			'lid'    => $calendar_lid,
		),
		$thankyou_url
	);
}

if ( 'enable' !== trim( $wi_calendar_option ) ) {
	return;
}
?>
<div class="ticketSection ticketCalendarArea wiTicketSection" style="text-align: center;">
	<div class="optinHeadline12 wiOptinHeadline1">
	<?php
	webinarignition_display(
		$webinar_data->ty_calendar_headline,
		_x( 'Add this to your calendar', 'user_journey', 'webinar-ignition' )
	);
	?>
	</div>
	<?php
	webinarignition_display(
		$webinar_data->ty_calendar_html,
		_x( '<p>So you do not miss the start, add the event to your calendar in one click.</p>', 'user_journey', 'webinar-ignition' )
	);

	if ( $calendar_lid_missing ) :
		?>
		<div class="warning-text-container" style="margin-top: 20px;">
			<p class="warning-text-ty"><?php echo esc_html_x( 'Calendar links appear after registration when your personal link is ready.', 'user_journey', 'webinar-ignition' ); ?></p>
		</div>
		<?php
	elseif ( $calendar_disabled ) :
		?>
		<div class="wi-ty-calendar-preview-wrap">
			<p class="wi-ty-calendar-preview-hint">
				<?php
				$preview_hint = class_exists( 'WiCalendarExport' )
					? WiCalendarExport::calendar_preview_hint()
				: _x( 'Calendar links appear after registration when your personal link is ready.', 'user_journey', 'webinar-ignition' );
				echo wp_kses( nl2br( esc_html( $preview_hint ) ), array( 'br' => array() ) );
				?>
			</p>
		</div>
		<?php
	elseif ( $use_smart_ui ) :
		?>
		<div class="wi-btns-wrap wi-calendar-smart">
			<a href="<?php echo esc_url( $google_calendar_url ); ?>" class="wp-block-button__link wp-element-button small button wi-fse-primary-cta wiButton wiButton-block" target="_blank" rel="noopener noreferrer">
				<i class="icon-google-plus" aria-hidden="true"></i>
				<?php
				webinarignition_display(
					$webinar_data->ty_calendar_google,
					_x( 'Google Calendar', 'user_journey', 'webinar-ignition' )
				);
				?>
			</a>
			<a href="<?php echo esc_url( $icalendar_url ); ?>" class="wp-block-button__link wp-element-button small button wi-fse-primary-cta wiButton wiButton-block" target="_blank" rel="noopener noreferrer">
				<i class="icon-calendar" aria-hidden="true"></i>
				<?php echo esc_html_x( 'Apple and Outlook (download)', 'user_journey', 'webinar-ignition' ); ?>
			</a>
		</div>
		<p class="wi-calendar-expectation" style="margin-top: 12px; font-size: 14px; line-height: 1.5; color: #555;">
			<?php echo esc_html( WiCalendarExport::calendar_expectation_line() ); ?>
		</p>
		<?php
	else :
		?>
		<div class="wi-btns-wrap">
			<a href="<?php echo esc_url( $google_calendar_url ); ?>" class="wp-block-button__link wp-element-button small button wi-fse-primary-cta wiButton wiButton-block" target="_blank" rel="noopener noreferrer">
				<i class="icon-google-plus" aria-hidden="true"></i>
				<?php
				webinarignition_display(
					$webinar_data->ty_calendar_google,
					_x( 'Google Calendar', 'user_journey', 'webinar-ignition' )
				);
				?>
			</a>
			<a href="<?php echo esc_url( $icalendar_url ); ?>" class="wp-block-button__link wp-element-button small button wi-fse-primary-cta wiButton wiButton-block" target="_blank" rel="noopener noreferrer">
				<i class="icon-calendar" aria-hidden="true"></i>
				<?php
				webinarignition_display(
					$webinar_data->ty_calendar_ical,
					_x( 'iCal / Outlook', 'user_journey', 'webinar-ignition' )
				);
				?>
			</a>
		</div>
		<?php
	endif;
	?>
</div>
