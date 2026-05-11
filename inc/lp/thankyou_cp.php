<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * @var $webinar_data
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1">

	<title>
		<?php
		if ( empty( $webinar_data->meta_site_title_ty ) ) {
			webinarignition_display( ! empty( $webinar_data->lp_metashare_title ) ? $webinar_data->lp_metashare_title : ( ! empty( $webinar_data->webinarURLName2 ) ? $webinar_data->webinarURLName2 : '' ), __( 'Webinar', 'webinar-ignition' ) );
		} else {
			echo esc_html( $webinar_data->meta_site_title_ty );
		}
		?>
	</title>

	<meta name="description" content="
	<?php
	if ( empty( $webinar_data->meta_desc_ty ) ) {
		webinarignition_display( $webinar_data->lp_metashare_desc, __( 'Join this webinar and discover industry secrets!', 'webinar-ignition' ) );
	} else {
		echo esc_html( $webinar_data->meta_desc_ty );
	}
	?>
	">

	<?php if ( ! empty( $webinar_data->ty_share_image ) ) : ?>
		<meta property="og:image" content="<?php webinarignition_display( $webinar_data->ty_share_image, '' ); ?>"/>
	<?php endif ?>

	<?php wp_head(); ?>
	<?php require 'css/ty_css.php'; ?>
</head>
<body class="page-thankyou_cp" id="webinarignition">

<!-- TOP AREA -->
<?php 
	$leadInfo = webinarignition_get_lead_info( $_GET['lid'], $webinar_data, false );
if(!empty($leadInfo) && ! get_option('webinarignition_lead_confirmed_'.$leadInfo->ID)){
	do_action('webinarignition_wp2leads_lead_confirmed', $leadInfo->ID, $webinar_data->id);
	
}
webinarignition_get_ty_banner( $webinar_data, true ); ?>

<!-- Main Area -->
<div class="mainWrapper">
	<div class="headlineArea wi-ty-hero">
		<div class="wiContainer container wi-ty-hero__container">
			<div class="wi-ty-hero__inner">
				<div class="wi-ty-hero__mark" aria-hidden="true">
					<?php require WEBINARIGNITION_PATH . 'inc/lp/partials/thank_you_page/ty-check-mark-icon.php'; ?>
				</div>
				<?php webinarignition_get_ty_headline( $webinar_data, true ); ?>
			</div>
		</div>
	</div>

	<!-- MAIN AREA -->
	<div class="cpWrapperWrapper">
		<div class="wiContainer container">
			<div class="row">
				<div class="cpWrapper">
					<div class="cpTyTwoCol">
						<div class="cpLeftSide col-md-6">
							<div class="ticketWrapper">
								<?php webinarignition_get_ty_ticket_date( $webinar_data, true ); ?>

								<div class="ticketInfo">
									<div class="ticketInfoNew">
										<?php webinarignition_get_ty_ticket_webinar( $webinar_data, true ); ?>

										<?php webinarignition_get_ty_ticket_host( $webinar_data, true ); ?>

										<?php
										webinarignition_get_ty_countdown( $webinar_data, true );
										add_filter( 'show_admin_bar', '__return_false' );
										?>
									</div>

									<?php webinarignition_get_ty_webinar_url( $webinar_data, true ); ?>
								</div>
							</div>
						</div>

						<div class="cpRightSide col-md-6">
							<!-- VIDEO / CTA BLOCK AREA HERE -->
							<?php webinarignition_get_ty_message_area( $webinar_data, true ); ?>

							<?php webinarignition_get_ty_reminders_block( $webinar_data, true ); ?>
						</div>
					</div>

					<?php webinarignition_get_ty_share_gift( $webinar_data, true ); ?>
				</div>
			</div>
		</div>
	</div>
</div>

<?php require_once WEBINARIGNITION_PATH . 'inc/lp/partials/powered_by.php'; ?>

<?php wp_footer(); ?>

<!--Extra code-->
<?php webinarignition_footer($webinar_data); ?>
<?php echo esc_html( $webinar_data->footer_code_ty ); ?>

</body>
</html>
