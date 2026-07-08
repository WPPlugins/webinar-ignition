<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * @var $webinarId
 * @var $webinar_data
 * @var $data
 * @var $leadId
 * @var $instantTest
 * @var $autoDate_format
 * @var $autoTime
 * @var $liveEventMonth
 * @var $liveEventDateDigit
 */
	switch_to_locale( $webinar_data->webinar_lang );
	unload_textdomain( 'webinar-ignition' );
	load_textdomain( 'webinar-ignition', WEBINARIGNITION_PATH . 'languages/webinar-ignition-' . $webinar_data->webinar_lang . '.mo' );
$prefix = 'tyHeadlineContainer-';
$uid    = wp_unique_id( $prefix );
?>
<div id="<?php echo esc_attr( $uid ); ?>" class="tyHeadlineContainer tyHeadlineContainer-<?php echo esc_attr( $webinarId ); ?>">
	<div class="tyHeadlineCopy">
		<?php // Success mark left of both lines (headline + subhead) in .tyHeadlineTextStack. ?>
		<div class="tyHeadlineLeadRow">
			<div class="tyHeadlineIcon" aria-hidden="true">
				<?php require WEBINARIGNITION_PATH . 'inc/lp/partials/thank_you_page/ty-check-mark-icon.php'; ?>
			</div>
			<div class="tyHeadlineTextStack">
				<div class="optinHeadline1 wiOptinHeadline1">
					<?php webinarignition_display( $webinar_data->ty_ticket_headline, _x( 'You are registered — we are glad you are joining us', 'user_journey', 'webinar-ignition' ) ); ?>
				</div>
				<div class="optinHeadline2 wiOptinHeadline2">
					<?php webinarignition_display( $webinar_data->ty_ticket_subheadline, _x( 'Everything you need is below — save your link and add the date to your calendar.', 'user_journey', 'webinar-ignition' ) ); ?>
				</div>
			</div>
		</div>
	</div>
</div>
<?php restore_previous_locale(); ?>
