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

$prefix = 'tyCountdown-';
$uid = wp_unique_id( $prefix );
$is_public = WebinarignitionManager::webinarignition_is_webinar_public( $webinar_data );
$watch_type = sanitize_text_field( filter_input( INPUT_GET, 'watch_type', FILTER_SANITIZE_SPECIAL_CHARS ) );
if ( empty( $watch_type ) ) {
	$watch_type = 'live';
}

if ( ! $is_public ) {
	$webinarIdUrl = $webinar_data->hash_id;
} else {
	$webinarIdUrl = $webinarId;
}
?>

<div id="<?php echo esc_attr( $uid ); ?>" data_webinar_id="<?php echo esc_attr( $webinarId ); ?>" class="tyCountdown tyCountdown-<?php echo esc_attr( $webinarId ); ?> ticketCDArea ticketSection ticketSectionNew">
	<?php
	if ( isset( $webinar_data->ty_webinar_url ) && 'custom' === $webinar_data->ty_webinar_url && ! empty( $webinar_data->ty_werbinar_custom_url ) ) {
		$liveWebinarUrl = $webinar_data->ty_werbinar_custom_url;
	} else {

		$liveWebinarUrl = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' );
		$liveWebinarUrl = add_query_arg( 'live', '', $liveWebinarUrl );
		$liveWebinarUrl = add_query_arg( 'webinar', '', $liveWebinarUrl );

		if ( empty( $leadId ) && isset( $getLiveIDByEmail->id ) && ! empty( $getLiveIDByEmail->id ) ) {
			$leadId = $getLiveIDByEmail->id;
		}

		$liveWebinarUrl = add_query_arg( 'lid', $leadId, $liveWebinarUrl );
		if ( WebinarignitionManager::webinarignition_is_paid_webinar( $webinar_data ) ) {
			$liveWebinarUrl = add_query_arg( md5( $webinar_data->paid_code ), '', $liveWebinarUrl );
		}

		$liveWebinarUrl = add_query_arg( 'watch_type', $watch_type, $liveWebinarUrl );
	}
	?>
	<a href="<?php echo esc_url( $liveWebinarUrl ); ?>"
		class="ticketCDAreaBTN button alert radius disabled addedArrow wiButton wiButton-block wiButton-lg wp-block-button__link wp-element-button"
		id="webinarBTNNN">
		<?php webinarignition_display( $webinar_data->tycd_countdown, __( 'Webinar Starts Soon:', 'webinar-ignition' ) ); ?>
		<div id="defaultCountdown"></div>
	</a>
</div>
<?php
// Validate that this shortcode is being used on the correct thank you page
if ( ! webinarignition_validate_thankyou_page_context_by_data( $webinar_data ) ) {
	?>
	<div class="warning-text-container">
		<p class="warning-text-ty"><?php echo esc_html__('The thx page is attached to the wrong webinar! change the shortcode ID or attach to other webinar.', 'webinar-ignition'); ?></p>
	</div>
	<?php
}
