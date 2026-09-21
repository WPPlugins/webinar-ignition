<?php
/**
 * @var $webinar_data
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// WP-Standard (THEMA-wi-wp-standard-sprache): host console UI follows the USER locale.
if ( is_user_logged_in() && function_exists( 'get_user_locale' ) ) {
	$wi_console_ui_locale = (string) get_user_locale();
	if ( '' !== $wi_console_ui_locale ) {
		switch_to_locale( $wi_console_ui_locale );
		if ( class_exists( 'WebinarignitionManager' ) ) {
			WebinarignitionManager::webinarignition_load_participant_textdomain( $wi_console_ui_locale );
		}
	}
}
$default_footerArea_content = '<p>' . __( 'Live Console For WebinarIgnition - All Rights Reserved', 'webinar-ignition' ) . ' @ ' . gmdate( 'Y' ) . '</p>';
$footerArea_content         = isset( $webinar_data->live_console_footer_area_content ) ? $webinar_data->live_console_footer_area_content : $default_footerArea_content;

if ( empty( $footerArea_content ) ) {
	return '';
}

if ( false !== strpos( $footerArea_content, '{{currentYear}}' ) ) {
	$footerArea_content = str_replace( '{{currentYear}}', gmdate( 'Y' ), $footerArea_content );
}
?>

<div class="footerArea">
	<?php echo wp_kses_post( $footerArea_content );
		restore_previous_locale();

	?>
</div>
