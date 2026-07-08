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

$wi_ty_anchor_attr = '';
if ( class_exists( 'WiEventSchedule' ) ) {
	$wi_ty_anchor = WiEventSchedule::ty_countdown_anchor_unix(
		$webinar_data,
		( isset( $lead ) && is_object( $lead ) ) ? $lead : null
	);
	if ( is_array( $wi_ty_anchor ) && isset( $wi_ty_anchor['target'], $wi_ty_anchor['server'] ) ) {
		$wi_ty_anchor_attr = ' data-wi-ty-target-unix="' . esc_attr( (string) (int) $wi_ty_anchor['target'] ) . '" data-wi-ty-server-unix="' . esc_attr( (string) (int) $wi_ty_anchor['server'] ) . '"';
	}
}

if ( ! $is_public ) {
	$webinarIdUrl = $webinar_data->hash_id;
} else {
	$webinarIdUrl = $webinarId;
}
?>

<div id="<?php echo esc_attr( $uid ); ?>" data_webinar_id="<?php echo esc_attr( $webinarId ); ?>" class="wi-ty-countdown-host tyCountdown tyCountdown-<?php echo esc_attr( $webinarId ); ?> ticketCDArea ticketSection ticketSectionNew ts"<?php echo $wi_ty_anchor_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_attr above. ?>>
	<?php
	if ( isset( $webinar_data->ty_webinar_url ) && 'custom' === $webinar_data->ty_webinar_url && ! empty( $webinar_data->ty_werbinar_custom_url ) ) {
		$liveWebinarUrl = $webinar_data->ty_werbinar_custom_url;
	} else {

		$liveWebinarUrl = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' );
		$liveWebinarUrl = add_query_arg( 'live', '1', $liveWebinarUrl );
		$liveWebinarUrl = add_query_arg( 'webinar', '1', $liveWebinarUrl );

		if ( empty( $leadId ) && isset( $getLiveIDByEmail->id ) && ! empty( $getLiveIDByEmail->id ) ) {
			$leadId = $getLiveIDByEmail->id;
		}

		$liveWebinarUrl = add_query_arg( 'lid', $leadId, $liveWebinarUrl );
		if ( WebinarignitionManager::webinarignition_is_paid_webinar( $webinar_data ) ) {
			$liveWebinarUrl = add_query_arg( md5( $webinar_data->paid_code ), '', $liveWebinarUrl );
		}

		$liveWebinarUrl = add_query_arg( 'watch_type', $watch_type, $liveWebinarUrl );
	}
	$wi_fse_native_cta  = function_exists( 'webinarignition_wi_page_use_native_theme_assets' ) && webinarignition_wi_page_use_native_theme_assets();
	$wi_ty_cd_btn_ex    = $wi_fse_native_cta ? ' wi-fse-primary-cta' : '';
	// Button is hidden pre-start (see .wi-ty-live-join-hidden). JS reveals it once the countdown expires.
	$wi_ty_live_default = _x( 'Join the live session', 'user_journey', 'webinar-ignition' );
	?>
	<div class="wi-ty-countdown-panel" id="wiTyCountdownPanel">
		<div class="wi-ty-countdown-headline"><?php webinarignition_display( $webinar_data->tycd_countdown, _x('Webinar Starts In:', 'user_journey', 'webinar-ignition') ); ?></div>
		<div id="defaultCountdown"></div>
	</div>
	<a href="<?php echo esc_url( $liveWebinarUrl ); ?>"
		class="ticketCDAreaBTN button alert radius disabled addedArrow wiButton wiButton-block wiButton-lg wi-ty-live-join-btn wi-ty-live-join-hidden wp-block-button__link wp-element-button<?php echo esc_attr( $wi_ty_cd_btn_ex ); ?>"
		id="webinarBTNNN"><?php echo esc_html( $wi_ty_live_default ); ?></a>
</div>
<?php
// Validate that this shortcode is being used on the correct thank you page
