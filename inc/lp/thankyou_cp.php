<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * @var $webinar_data
 */
?>
<!DOCTYPE html>
<html <?php echo WebinarignitionManager::webinarignition_get_chrome_language_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helper escapes the tag itself. ?>>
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
</head>
<body class="page-thankyou_cp" id="webinarignition">
<?php if ( is_user_logged_in() && ( current_user_can( 'edit_theme_options' ) || current_user_can( 'manage_options' ) ) ) :
	$_wi_fab_style   = 'display:flex;align-items:center;justify-content:center;width:38px;height:38px;border-radius:50%;background:#0f172a;color:#fff;border:2px solid #ffc107;box-shadow:0 0 0 1px rgba(255,193,7,.35),0 4px 14px rgba(15,23,42,.45);text-decoration:none;line-height:0;box-sizing:border-box;';
	$_wi_stack_style = 'position:fixed;top:' . ( is_admin_bar_showing() ? '44px' : '8px' ) . ';right:8px;z-index:var(--wi-z-icons,99910);display:flex;flex-direction:column;align-items:flex-end;gap:8px;';
	$_wi_styles_url  = function_exists( 'wi_get_site_editor_global_styles_url' ) ? wi_get_site_editor_global_styles_url() : admin_url( 'site-editor.php?p=%2Fstyles' );
	$_wi_gear_url    = function_exists( 'wi_get_admin_general_settings_url' ) ? wi_get_admin_general_settings_url() : admin_url( 'admin.php?page=webinarignition_settings&tab=general' );
	if ( ! empty( $webinar_data->id ) ) {
		$_wi_gear_url = admin_url( 'admin.php?page=webinarignition-dashboard&id=' . absint( $webinar_data->id ) );
	}
	?>
	<div class="wi-ty-cp-admin-fabs" style="<?php echo esc_attr( $_wi_stack_style ); ?>">
		<a href="<?php echo esc_url( $_wi_styles_url ); ?>" target="_blank" rel="noopener noreferrer"
			title="<?php esc_attr_e( 'Edit colours (Site Editor → Styles)', 'webinar-ignition' ); ?>"
			aria-label="<?php esc_attr_e( 'Edit colours (Site Editor → Styles)', 'webinar-ignition' ); ?>"
			style="<?php echo esc_attr( $_wi_fab_style ); ?>">
			<svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="13.5" cy="6.5" r=".5" fill="currentColor" stroke="none"/><circle cx="17.5" cy="10.5" r=".5" fill="currentColor" stroke="none"/><circle cx="8.5" cy="7.5" r=".5" fill="currentColor" stroke="none"/><circle cx="6.5" cy="12.5" r=".5" fill="currentColor" stroke="none"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.926 0 1.648-.746 1.648-1.688 0-.437-.18-.835-.437-1.125-.29-.289-.438-.652-.438-1.125a1.64 1.64 0 0 1 1.668-1.668h1.996c3.051 0 5.555-2.503 5.555-5.554C21.965 6.012 17.461 2 12 2z"/></svg>
		</a>
		<a href="<?php echo esc_url( $_wi_gear_url ); ?>" target="_blank" rel="noopener noreferrer"
			title="<?php esc_attr_e( 'Webinar settings', 'webinar-ignition' ); ?>"
			aria-label="<?php esc_attr_e( 'Webinar settings', 'webinar-ignition' ); ?>"
			style="<?php echo esc_attr( $_wi_fab_style ); ?>">
			<svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
		</a>
	</div>
<?php endif; ?>

<!-- TOP AREA -->
<?php 
	// Hash-gate: a numeric ?lid must not resolve a stranger's identity (nor fire wp2leads for them).
	$leadInfo = function_exists( 'wi_resolve_participant_lead' )
		? wi_resolve_participant_lead( isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) : '', $webinar_data, false )
		: webinarignition_get_lead_info( isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) : '', $webinar_data, false );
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
