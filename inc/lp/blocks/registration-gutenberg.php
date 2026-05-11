<?php
/**
 * Gutenberg registration placeholder (replace with real block output when configured).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @var int|string $webinarId
 * @var object     $webinar_data
 * @var string     $template_number
 */

if ( isset( $webinarId, $webinar_data ) && function_exists( 'webinarignition_get_lp_header' ) ) {
	$wi_reg_tpl_num = isset( $template_number ) ? $template_number : '03';
	webinarignition_get_lp_header( $webinarId, $wi_reg_tpl_num, $webinar_data );
}
?>
<div class="wi-gutenberg-placeholder wiContainer container" style="box-sizing:border-box;max-width:720px;margin:2rem auto;padding:1.5rem;border:1px solid #c3c4c7;background:#fff;">
	<?php if ( current_user_can( 'manage_options' ) ) : ?>
		<p style="margin:0;font-size:1.1rem;line-height:1.5;"><strong><?php echo esc_html( wi_gutenberg_placeholder_admin_message() ); ?></strong></p>
	<?php else : ?>
		<p style="margin:0;line-height:1.5;"><?php esc_html_e( 'Diese Seite wird gerade vorbereitet.', 'webinar-ignition' ); ?></p>
	<?php endif; ?>
</div>
