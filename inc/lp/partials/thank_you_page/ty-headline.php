<?php 

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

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
$uid = wp_unique_id( $prefix );
if (!function_exists('get_webinar_thank_you_pages')) {
    include_once WEBINARIGNITION_PATH . 'UI/ui-com2.php';
}
$thank_you_pages = get_webinar_thank_you_pages($webinar_id);
?>
<div id="<?php echo esc_attr( $uid ); ?>" class="tyHeadlineContainer tyHeadlineContainer-<?php echo esc_attr( $webinarId ); ?>">
	<?php
		$has_thank_you_pages = !empty($thank_you_pages);
		if($has_thank_you_pages){
			?>
			<div class="tyHeadlineIcon"> 
				<i class="icon-check-sign icon-3x"></i>
			</div>		
			<?php
		}
	?>
	<div class="tyHeadlineCopy">
		<div class="optinHeadline1 wiOptinHeadline1">
			<?php webinarignition_display( $webinar_data->ty_ticket_headline, __( 'Congratulations! You are signed up!', 'webinar-ignition' ) ); ?>
		</div>

		<div class="optinHeadline2 wiOptinHeadline2">
			<?php webinarignition_display( $webinar_data->ty_ticket_subheadline, __( 'Below is all the information you need for the webinar...', 'webinar-ignition' ) ); ?>
		</div>
	</div>
</div>
<?php restore_previous_locale(); ?>
