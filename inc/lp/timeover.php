<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly ?>
<!DOCTYPE html>
<html <?php echo WebinarignitionManager::webinarignition_get_chrome_language_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helper escapes the tag itself. ?>>
<head>

	<!-- META INFO -->
	<title><?php webinarignition_display( $webinar_data->webinarURLName2, __( 'Webinar', 'webinar-ignition' ) ); ?></title>
	<meta name="description" content="
	<?php
	webinarignition_display(
		$webinar_data->webinar_desc,
		_x( 'Registration for this session has ended.', 'user_journey', 'webinar-ignition' )
	);
	?>
	">
	<!-- SOCIAL INFO -->
	<meta property="og:title" content="<?php webinarignition_display( $webinar_data->webinarURLName2, __( 'Webinar', 'webinar-ignition' ) ); ?>"/>
	<meta property="og:image" content="<?php webinarignition_display( $webinar_data->ty_share_image, '' ); ?>"/>

	<?php require wi_premium_path( 'inc/lp/css/webinar_css.php' ); ?>

	<!-- CUSTOM JS -->
	<script>
		<?php if ( isset( $webinar_data->custom_replay_js ) && ! empty( $webinar_data->custom_replay_js ) ) { webinarignition_display( $webinar_data->custom_replay_js, '' ); } ?>
	</script>
	<!-- CUSTOM CSS -->
	<style>
		<?php if ( isset( $webinar_data->custom_replay_css ) && ! empty( $webinar_data->custom_replay_css ) ) { webinarignition_display( $webinar_data->custom_replay_css, '' ); } ?>
	</style>

	<?php
		do_action( 'webinarignition_webinar_closed_before_head', $webinar_data );
	?>

	<?php wp_head(); ?>

</head>
<body class="webinar_closed">

<div class="topArea">
	<div class="bannerTop">
		<?php
		if ( ! empty( $webinar_data->webinar_banner_image ) ) {
			printf( '<image src="%s" alt="" />', esc_url( $webinar_data->webinar_banner_image ) );
		}

		if ( isset( $_GET['preview'] ) && current_user_can( 'edit_posts' ) ) { //phpcs:ignore
			update_option( 'wi_lead_watch_time_[lead_id]', 0 );
		}
		?>
	</div>
</div>

<div class="mainWrapper">

	<!-- WEBINAR WRAPPER -->
	<div class="webinarWrapper container">
		<!-- CLOSED WEBINAR -->
		<div id="closed" class="webinarExtraBlock2">
			<?php
			if(webinarignition_fs()->is__premium_only()){
			$watch_time_limit_string = __( '45 minutes', 'webinar-ignition' );

				$statusCheck             = WebinarignitionLicense::webinarignition_get_license_level();
				if ( wi_plan_is_essential() ) {
					$watch_time_limit_string = __( '45 Minutes', 'webinar-ignition' );
				}
				webinarignition_display( $webinar_data->replay_closed, '<h1>' . sprintf( 
					/* translators: %s: Watch time limit */
					esc_html__( 'Webinar watch time is limited to %s only.', 'webinar-ignition' ), $watch_time_limit_string ) . '</h1>' );
				?>
				<br>
				<?php webinarignition_display( $webinar_data->replay_closed, '<h3>' . esc_html__( 'Contact the site administrator.', 'webinar-ignition' ) . '</h3>' ); 
			} ?>
			
		</div>

	</div>

</div>

<?php require_once WEBINARIGNITION_PATH . 'inc/lp/partials/powered_by.php'; ?>


<div id="fb-root"></div>
<?php require_once WEBINARIGNITION_PATH . 'inc/lp/partials/fb_share_js.php'; ?>
<?php require_once WEBINARIGNITION_PATH . 'inc/lp/partials/tw_share_js.php'; ?>


<!--Extra code-->
<?php webinarignition_footer($webinar_data); ?>

<?php wp_footer(); ?>
</body>
</html>
