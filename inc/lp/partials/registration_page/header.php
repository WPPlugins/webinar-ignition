<?php 

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * Registration page header template
 *
 * @var $template_number
 * @var $webinarId
 * @var $webinar_data
 * @var $is_webinar_available
 * @var $assets
 * @var $custom_lp_css_path
 */
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="utf-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1">

	<!-- META INFO -->
	<title>
		<?php echo ! empty( $webinar_data->lp_metashare_title ) ? esc_html( $webinar_data->lp_metashare_title ) : ( ! empty( $webinar_data->webinarURLName2 ) ? esc_html( $webinar_data->webinarURLName2 ) : esc_html__( 'Webinar', 'webinar-ignition' ) ); ?>
	</title>

	<meta name="description" content="<?php echo ! empty( $webinar_data->lp_metashare_desc ) ? esc_html( $webinar_data->lp_metashare_desc ) : esc_html( _x( 'Join us live — register in a minute and get your personal link.', 'user_journey', 'webinar-ignition' ) ); ?>">

	<meta property="og:description" content="<?php echo ! empty( $webinar_data->lp_metashare_desc ) ? esc_html( $webinar_data->lp_metashare_desc ) : esc_html( _x( 'Join us live — register in a minute and get your personal link.', 'user_journey', 'webinar-ignition' ) ); ?>">

	<?php if ( ! empty( $webinar_data->ty_share_image ) ) : ?>
		<meta property="og:image" content="<?php echo esc_url( $webinar_data->ty_share_image ); ?>" />
	<?php endif; ?>

	<?php wp_head(); ?>

	<?php
		$dynamically_generated_css = require $custom_lp_css_path;

		/**
		 * Hook for webinar registration page header.
		 *
		 * @param obj    $webinar_data The current webinar data.
		 * @param int    $template_number The loading template presets number.
		 * @param string $custom_lp_css_path Dynamically generated css path.
		 */
		do_action( 'webinarignition/webinar_page_header', $webinar_data, $template_number, $dynamically_generated_css );

		if ( ! wp_script_is( 'webinarignition_registration_js', 'enqueued' ) && class_exists( 'Webinar_Ignition_Frontend_Scripts' ) ) {
			if ( function_exists( 'webinarignition_register_frontend_scripts' ) ) {
				webinarignition_register_frontend_scripts();
			}
			$_wi_frontend_scripts = new Webinar_Ignition_Frontend_Scripts();
			$_wi_frontend_scripts->webinarignition_load_registration_page_scripts( $webinar_data, $template_number, $dynamically_generated_css );
		}

		// Print any styles enqueued late by the action above (e.g. Bootstrap, WI LP styles).
		// wp_print_styles() uses a 'done' list, so already-printed styles are never duplicated.
		wp_print_styles();
	?>
</head>

<body id="webinarignition" class="<?php echo 'wi_registration registration-tpl-' . esc_attr( $template_number ) . ' wi-version-' . esc_attr( WEBINARIGNITION_VERSION ); ?>">