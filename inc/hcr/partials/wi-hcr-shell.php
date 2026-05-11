<?php
/**
 * HCR Shell — header bar with title, host, and admin toolbar slot.
 * Includes legacy-compatible hidden inputs so webinarignition-cta-live-frontend.js
 * can find #is-user-admin, #wi-video-integration, #cta-toggle-parent-container.
 *
 * @var string $webinar_title
 * @var string $host_name
 * @var bool   $can_control
 * @var string $video_mode
 * @var mixed  $hide_admin_bar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<header class="wi-hcr__header" data-wi-hcr-header="1">
	<div class="wi-hcr__header-inner">
		<div class="wi-hcr__title">
			<span><?php echo esc_html( __( 'Webinar:', 'webinar-ignition' ) . ' ' . $webinar_title ); ?></span>
		</div>
		<?php if ( $can_control ) : ?>
			<?php // Legacy CTA JS looks for #cta-toggle-parent-container to mount the admin bar. ?>
			<div class="wi-hcr__admin-bar" id="cta-toggle-parent-container" data-wi-hcr-admin-bar="1"></div>
		<?php endif; ?>
		<div class="wi-hcr__host">
			<span><?php echo esc_html( __( 'Host:', 'webinar-ignition' ) . ' ' . $host_name ); ?></span>
		</div>
	</div>
	<?php // Hidden inputs read by webinarignition-cta-live-frontend.js ?>
	<input id="is-user-admin" type="hidden" value="<?php echo esc_attr( $can_control ? '1' : '0' ); ?>">
	<input id="wi-video-integration" type="hidden" value="<?php echo esc_attr( $video_mode ); ?>">
	<input id="admin-bar-hidden" type="hidden" value="<?php echo esc_attr( $hide_admin_bar ); ?>">
</header>
