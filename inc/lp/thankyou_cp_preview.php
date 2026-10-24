<?php
/**
 * Thank-you page preview (legacy page mode): same layout pipeline as thankyou_cp.php; placeholder data comes from webinar_data.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

switch_to_locale( $webinar_data->webinar_lang );
WebinarignitionManager::webinarignition_load_participant_textdomain( $webinar_data->webinar_lang );

/**
 * @var object $webinar_data
 */
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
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
		webinarignition_display( $webinar_data->lp_metashare_desc, _x( 'Join us live. Register in a minute and get your personal link.', 'user_journey', 'webinar-ignition' ) );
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

	<?php
	/**
	 * @var object $webinar_data The webinar_data.
	 */
	do_action( 'webinarignition_thankyou_cp_page_header', $webinar_data );
	?>
</head>

<body class="page-thankyou_cp thankyou_cp_preview" id="webinarignition">

<?php
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public thank-you / preview URL.
// Hash-gate: resolve through the ONE guarded resolver so a numeric ?lid never resolves a
// stranger's identity here (host preview exempt).
$wi_ty_prev_lid = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) : '';
$lead_info      = function_exists( 'wi_resolve_participant_lead' )
	? wi_resolve_participant_lead( $wi_ty_prev_lid, $webinar_data, false )
	: webinarignition_get_lead_info( $wi_ty_prev_lid, $webinar_data, false );
if ( ! empty( $lead_info ) && ! get_option( 'webinarignition_lead_confirmed_' . $lead_info->ID ) ) {
	do_action( 'webinarignition_wp2leads_lead_confirmed', $lead_info->ID, $webinar_data->id );
}
webinarignition_get_ty_banner( $webinar_data, true );
?>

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

	<div class="cpWrapperWrapper">
		<div class="wiContainer container">
			<div class="row">
				<div class="cpWrapper">
					<div class="cpTyTwoCol">
						<div class="cpLeftSide col-md-6">
							<div class="ticketWrapper">
								<?php webinarignition_get_ty_ticket_webinar( $webinar_data, true ); ?>

								<?php webinarignition_get_ty_ticket_date( $webinar_data, true ); ?>

								<div class="ticketInfo">
									<div class="ticketInfoNew">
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
							<?php webinarignition_get_ty_message_area( $webinar_data, true ); ?>

							<div class="wi_ty_preview_notice">
								<p>
									<?php
									esc_html_e(
										'This is just a preview. The Real Thank You Page Depends On User Submited Dates - Do a Fake Optin For Real The Experience',
										'webinar-ignition'
									);
									?>
								</p>
							</div>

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

<?php
if ( function_exists( 'webinarignition_footer' ) ) {
	webinarignition_footer( $webinar_data );
}
echo esc_html( isset( $webinar_data->footer_code_ty ) ? $webinar_data->footer_code_ty : '' );
?>

<?php restore_current_locale(); ?>
</body>
</html>
