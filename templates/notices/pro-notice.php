<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Optional args when including this template: set $wi_pro_notice before include.
 *
 * @var array{
 *   context?: string,
 * } $wi_pro_notice
 *
 * context:
 * - '' (default) — standard upgrade banner only.
 * - 'cta_embed_removed' — show an extra line explaining that iframe/advanced iframe CTA output was stripped.
 */
$wi_pro_notice = isset( $wi_pro_notice ) && is_array( $wi_pro_notice ) ? $wi_pro_notice : array();
$wi_pro_notice = wp_parse_args(
	$wi_pro_notice,
	array(
		'context' => '',
	)
);
$wi_pro_notice = apply_filters( 'webinarignition_pro_notice_args', $wi_pro_notice );

$upgrade_link = WEBINARIGNITION_UPGRADE_LINK;

$wi_pro_notice_context_message = '';
if ( 'cta_embed_removed' === $wi_pro_notice['context'] ) {
	$wi_pro_notice_context_message = apply_filters(
		'webinarignition_pro_notice_cta_embed_removed_message',
		__( 'Please change CTA content or upgrade to display embedded content.', 'webinar-ignition' )
	);
}
?>
<div class="ultimate-container">
	<div class="ultimate-below-sec">
		<div class="ultimate-graphic">
			<img src="<?php echo esc_url( WEBINARIGNITION_URL . 'images/logo-avatar.png' ); ?>" alt="Unlock potential">
			<div class="ultimate-below-container">
				<div class="ultimate-lock-text-cont"><img src="<?php echo esc_url( WEBINARIGNITION_URL . 'images/padlock.png' ); ?>" /></div>
				<div class="ultimate-text-container"><?php esc_html_e( 'Ultimate Plus', 'webinar-ignition' ); ?></div>
			</div>
		</div>
		<div class="ultimate-content">
			<?php if ( '' !== $wi_pro_notice_context_message ) : ?>
				<p class="wi-pro-notice-context"><?php echo esc_html( $wi_pro_notice_context_message ); ?></p>
			<?php endif; ?>
			<h2><?php esc_html_e( 'Upgrade to Ultimate Version and Unleash Your Potential', 'webinar-ignition' ); ?></h2>
			<p><?php esc_html_e( 'Get the features you are missing to collect, see, send leads, cut alignment and to create paid webinars and much more!', 'webinar-ignition' ); ?></p>
			</br>
			<a href="<?php echo esc_url( $upgrade_link ); ?>" class="ultimate-button"><?php echo esc_html__( 'Start free trial here', 'webinar-ignition' ); ?> <img src="<?php echo esc_url( WEBINARIGNITION_URL . 'images/padlock.png' ); ?>" /></a>
		</div>
	</div>
</div>
<?php unset( $wi_pro_notice ); ?>