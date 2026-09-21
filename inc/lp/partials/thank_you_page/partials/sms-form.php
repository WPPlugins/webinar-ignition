<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$wi_fse_native_cta = function_exists( 'webinarignition_wi_page_use_native_theme_assets' ) && webinarignition_wi_page_use_native_theme_assets();
$wi_sms_btn_class  = $wi_fse_native_cta
	? 'button addedArrow large wiButton wiButton-block wiButton-lg wi-fse-primary-cta wp-block-button__link'
	: 'button addedArrow large wiButton wiButton-primary wiButton-block wiButton-lg';
?>
<div class="wiFormGroup wiFormGroup-lg">
	<?php $wi_sms_phone_country = WebinarignitionManager::webinarignition_get_webinar_phone_country( $webinar_data ); ?>
	<input
		type="text"
		class="wi_phone_number radius fieldRadius wiRegForm wiFormControl"
		id="optPhone"
		<?php echo '' !== $wi_sms_phone_country ? ' data-wi-country="' . esc_attr( $wi_sms_phone_country ) . '"' : ''; ?>
		value="<?php echo ! empty( $lead->phone ) ? esc_html( $lead->phone ) : ''; ?>"
		placeholder="<?php webinarignition_display( $webinar_data->txt_placeholder, _x('Enter your phone number', 'user_journey', 'webinar-ignition') ); ?>"
	/>
</div>
<a href="#" id="storePhone" class="<?php echo esc_attr( $wi_sms_btn_class ); ?>">
	<?php webinarignition_display( $webinar_data->txt_btn, _x('Get Text Message Reminder', 'user_journey', 'webinar-ignition') ); ?>
</a>
<input type="hidden" value="<?php echo ! empty( $leadID ) ? esc_html( $leadID ) : ''; ?>" id="leadID">