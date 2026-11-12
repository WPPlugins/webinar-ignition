<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly ?>
<!DOCTYPE html>
<html <?php echo WebinarignitionManager::webinarignition_get_chrome_language_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helper escapes the tag itself. ?>>
<head>

	<!-- META INFO -->
	<title><?php webinarignition_display( $webinar_data->webinarURLName2, __( 'Webinar', 'webinar-ignition' ) ); ?></title>
	<meta name="description" content="<?php webinarignition_display( $webinar_data->webinar_desc,
	_x( 'Registration for this session is closed. Thank you for your interest.', 'user_journey', 'webinar-ignition' ) ); ?>">
	<!-- SOCIAL INFO -->
	<meta property="og:title" content="<?php webinarignition_display( $webinar_data->webinarURLName2, __( 'Webinar', 'webinar-ignition' ) ); ?>"/>
	<meta property="og:image" content="<?php webinarignition_display( $webinar_data->ty_share_image, '' ); ?>"/>

	<?php require 'css/webinar_css.php'; ?>

	<?php
		do_action( 'webinarignition_webinar_closed_before_head', $webinar_data );
	?>

	<?php wp_head(); ?>

</head>
<body class="webinar_closed">


<!-- TOP AREA -->
<div class="topArea">
	<div class="bannerTop">
		<?php
		if ( ! empty( $webinar_data->webinar_banner_image ) ) {
			echo '<img src="' . esc_url( $webinar_data->webinar_banner_image ) . '" />';
		}
		?>
	</div>
</div>

<!-- Main Area -->
<div class="mainWrapper">

	<!-- WEBINAR WRAPPER -->
	<div class="webinarWrapper container">
		<!-- CLOSED WEBINAR -->
		<div id="closed" class="webinarExtraBlock2">
			<?php
			if ( function_exists( 'wi_preview_closed_state_note_html' ) && ! empty( $GLOBALS['wi_preview_participant_closed'] ) ) {
				echo wi_preview_closed_state_note_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helper escapes its own text.
			}
			?>
			<?php webinarignition_display( $webinar_data->replay_closed, '<h1>' . __( 'Webinar Is Over', 'webinar-ignition' ) . '</h1>' ); ?>
		</div>

	</div>

</div>

<?php require_once WEBINARIGNITION_PATH . 'inc/lp/partials/powered_by.php'; ?>


<div id="fb-root"></div>
<?php require_once WEBINARIGNITION_PATH . 'inc/lp/partials/fb_share_js.php'; ?>
<?php require_once WEBINARIGNITION_PATH . 'inc/lp/partials/tw_share_js.php'; ?>


<!--Extra code-->
<?php webinarignition_footer($webinar_data); ?>
</body>
</html>
