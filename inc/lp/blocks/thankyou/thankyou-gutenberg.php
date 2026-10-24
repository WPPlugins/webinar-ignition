<?php
/**
 * Thank-you page (Gutenberg page mode): same data as thankyou_cp.php, layout via ty-gutenberg.css.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @var object $webinar_data
 */

$wi_gb_ty_switched_locale = false;
if ( ! empty( $webinar_data->webinar_lang ) ) {
	switch_to_locale( $webinar_data->webinar_lang );
	WebinarignitionManager::webinarignition_load_participant_textdomain( $webinar_data->webinar_lang );
	$wi_gb_ty_switched_locale = true;
}
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>
		<?php
		if ( ! empty( $webinar_data->meta_site_title_ty ) ) {
			echo esc_html( $webinar_data->meta_site_title_ty );
		} else {
			webinarignition_display( ! empty( $webinar_data->lp_metashare_title ) ? $webinar_data->lp_metashare_title : ( ! empty( $webinar_data->webinarURLName2 ) ? $webinar_data->webinarURLName2 : '' ), __( 'Webinar', 'webinar-ignition' ) );
		}
		?>
	</title>
	<?php
	$wi_ty_meta_desc = '';
	if ( empty( $webinar_data->meta_desc_ty ) ) {
		$wi_ty_meta_desc = ! empty( $webinar_data->lp_metashare_desc ) ? (string) $webinar_data->lp_metashare_desc : _x( 'Join us live. Register in a minute and get your personal link.', 'user_journey', 'webinar-ignition' );
	} else {
		$wi_ty_meta_desc = (string) $webinar_data->meta_desc_ty;
	}
	?>
	<meta name="description" content="<?php echo esc_attr( wp_strip_all_tags( $wi_ty_meta_desc ) ); ?>">

	<?php if ( ! empty( $webinar_data->ty_share_image ) ) : ?>
		<meta property="og:image" content="<?php webinarignition_display( $webinar_data->ty_share_image, '' ); ?>"/>
	<?php endif ?>

	<?php
	// Guarantee query vars for webinarignition_thank_you_page_scripts() which runs at wp_enqueue_scripts
	// priority 56 inside the wp_head() call below. This covers the HC/GB registration-as-TY path where
	// webinarignition_template_redirect_cb may not have set these vars (e.g. when executed inside the
	// template_include filter via webinarignition_template_cb -> webinarignition_display_thank_you_page).
	set_query_var( 'webinarignition_page', 'thank_you' );
	if ( ! get_query_var( 'webinar_data' ) ) {
		set_query_var( 'webinar_data', $webinar_data );
	}
	?>
	<?php wp_head(); ?>
	<?php require WEBINARIGNITION_PATH . 'inc/lp/css/ty_css.php'; ?>
	<?php do_action( 'webinarignition_thankyou_cp_page_header', $webinar_data ); ?>
</head>
<body <?php body_class( array( 'page-thankyou_cp', 'wi-ty-gb-page' ) ); ?> id="webinarignition">
<?php
if ( function_exists( 'wi_mark_lead_confirmed_once' ) ) {
	wi_mark_lead_confirmed_once( $webinar_data );
} else {
	$wi_ty_lid = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	// Hash-gate: a numeric ?lid must not resolve a stranger's identity (nor fire wp2leads for them).
	$lead_info = function_exists( 'wi_resolve_participant_lead' )
		? wi_resolve_participant_lead( $wi_ty_lid, $webinar_data, false )
		: webinarignition_get_lead_info( $wi_ty_lid, $webinar_data, false );
	if ( ! empty( $lead_info ) && ! get_option( 'webinarignition_lead_confirmed_' . $lead_info->ID ) ) {
		do_action( 'webinarignition_wp2leads_lead_confirmed', $lead_info->ID, $webinar_data->id );
	}
}
webinarignition_get_ty_banner( $webinar_data, true );
?>

<div class="wi-ty-gb wi-ty-gb__shell">
	<header class="wi-ty-gb__headline-area tyheadlineArea">
		<div class="wi-ty-gb__inner wiContainer container">
			<div class="wi-ty-gb__headline-row">
				<div class="wi-ty-gb__icon" aria-hidden="true">
					<?php require WEBINARIGNITION_PATH . 'inc/lp/partials/thank_you_page/ty-check-mark-icon.php'; ?>
				</div>
				<div class="wi-ty-gb__headline-copy tyHeadlineCopy">
					<div class="optinHeadline1 wiOptinHeadline1">
						<?php
						webinarignition_display(
							$webinar_data->ty_ticket_headline,
							__( 'Congratulations! You are signed up!', 'webinar-ignition' )
						);
						?>
					</div>
					<div class="optinHeadline2 wiOptinHeadline2">
						<?php
						webinarignition_display(
							$webinar_data->ty_ticket_subheadline,
							__( 'Below is all the information you need for the webinar...', 'webinar-ignition' )
						);
						?>
					</div>
				</div>
			</div>
		</div>
	</header>

	<div class="wi-ty-gb__main">
		<div class="wi-ty-gb__inner wiContainer container">
			<div class="wi-ty-gb__card">
				<div class="wi-ty-gb__grid">
					<div class="wi-ty-gb__col wi-ty-gb__col--left">
						<div class="wi-ty-gb__stack ticketWrapper">
							<?php webinarignition_get_ty_ticket_webinar( $webinar_data, true ); ?>

							<?php webinarignition_get_ty_ticket_date( $webinar_data, true ); ?>

							<div class="ticketInfo wi-ty-gb__ticket-info">
								<div class="ticketInfoNew wi-ty-gb__ticket-info-new">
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

					<?php
					$wi_gb_ty_right_col_class = function_exists( 'webinarignition_wi_ty_gb_right_col_modifier_class' )
						? webinarignition_wi_ty_gb_right_col_modifier_class( $webinar_data )
						: '';
					?>
					<div class="wi-ty-gb__col wi-ty-gb__col--right<?php echo $wi_gb_ty_right_col_class ? ' ' . esc_attr( $wi_gb_ty_right_col_class ) : ''; ?>">
						<?php webinarignition_get_ty_message_area( $webinar_data, true ); ?>

						<?php webinarignition_get_ty_reminders_block( $webinar_data, true ); ?>
					</div>
				</div>

				<div class="wi-ty-gb__full">
					<?php webinarignition_get_ty_share_gift( $webinar_data, true ); ?>
				</div>
			</div>
		</div>
	</div>
</div>

<?php require_once WEBINARIGNITION_PATH . 'inc/lp/partials/powered_by.php'; ?>

<?php wp_footer(); ?>

<?php webinarignition_footer( $webinar_data ); ?>
<?php echo esc_html( isset( $webinar_data->footer_code_ty ) ? $webinar_data->footer_code_ty : '' ); ?>

<?php
if ( ! empty( $wi_gb_ty_switched_locale ) ) {
	restore_current_locale();
}
?>
</body>
</html>
