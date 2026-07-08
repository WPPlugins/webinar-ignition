<?php 

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * @var $webinar_data
 */
$prefix = 'optinHeadline-';
$uid = wp_unique_id( $prefix );

// Only get the required input values
$input_get = [
    'payment' => isset( $_GET['payment'] ) ? sanitize_text_field( wp_unslash( $_GET['payment'] ) ) : null,
];
?>
<div class="optinHeadline wiOptinHeadline <?php echo esc_attr( $uid ); ?>">
		<?php
		$_wi_part_locale = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_resolve_participant_locale( (string) $webinar_data->webinar_lang ) : (string) $webinar_data->webinar_lang;
		switch_to_locale( $_wi_part_locale );
		unload_textdomain( 'webinar-ignition' );
		$_wi_part_mo = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_mofile_for_locale( $_wi_part_locale ) : WEBINARIGNITION_PATH . 'languages/webinar-ignition-' . $_wi_part_locale . '.mo';
		if ( $_wi_part_mo && is_readable( $_wi_part_mo ) ) {
			load_textdomain( 'webinar-ignition', $_wi_part_mo );
		}
		ob_start();

		if ( ( ! empty( $webinar_data->latecomer ) ) && ( ! empty( $webinar_data->latecomer_registration_copy ) ) ) { ?>
		<div id="latecomer_copy"><?php echo wp_kses_post( $webinar_data->latecomer_registration_copy ); ?></div>
		<?php } else { 
			
			?>
		<div class="optinHeadline1 wiOptinHeadline1"><?php echo esc_html_x( 'Save your seat', 'user_journey', 'webinar-ignition' ); ?></div>
		<div class="optinHeadline2 wiOptinHeadline2"><?php echo esc_html_x( 'Webinar registration', 'user_journey', 'webinar-ignition' ); ?></div>
		<?php }

		if ( isset( $input_get['payment'] ) && 'success' === $input_get['payment'] ) {
			?>
			<div class="optinHeadline2 wiOptinHeadline2"><?php echo esc_html_x( 'Payment received', 'user_journey', 'webinar-ignition' ); ?></div>
			<p>
				<?php echo esc_html_x( 'One more step — fill in the form below to complete your registration.', 'user_journey', 'webinar-ignition' ); ?>
			</p>
			<?php
		}

		$displayReserveSpot = ob_get_clean();
		restore_previous_locale();

		webinarignition_display(
			isset($webinar_data->lp_optin_headline) ? $webinar_data->lp_optin_headline : '',
			$displayReserveSpot
		);
		?>
	</div>