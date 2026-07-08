<?php
/**
 * Admin View: Email Template Preview
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

?>

<div style="margin-bottom: 40px;">
	<table class="td" cellspacing="0" cellpadding="6" style="width: 100%; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif;">
		<tr>
			<td class="bg_white">
				<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
					<tr>
						<td class="bg_white">
							<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
								<tr>
									<td>
										<div class="heading-section">
											<p><?php echo esc_html_x( 'Hi', 'user_journey', 'webinar-ignition' ); ?> {FULLNAME}.</p>

											<p><?php esc_html_e( '%%INTRO%%', 'webinar-ignition' ); ?></p>

											<p><?php echo esc_html_x( 'When we go live:', 'user_journey', 'webinar-ignition' ); ?> {DATE}</p>

											<p><?php echo esc_html_x( 'What it is about:', 'user_journey', 'webinar-ignition' ); ?> {TITLE}</p>

											<p><?php echo esc_html_x( 'Your host:', 'user_journey', 'webinar-ignition' ); ?> {HOST}</p>

											<p><strong><?php echo esc_html_x( 'How to join us', 'user_journey', 'webinar-ignition' ); ?></strong></p>

											<p><?php echo esc_html_x( 'Your personal link:', 'user_journey', 'webinar-ignition' ); ?></p>

											<?php
											if ( ! function_exists( 'wi_email_render_join_button' ) ) {
												require_once WEBINARIGNITION_PATH . 'inc/wi-email-theme-colors.php';
											}
											echo wp_kses_post( wi_email_render_join_button( '#', _x( 'Join the live session', 'user_journey', 'webinar-ignition' ) ) );
											?>

											<p><?php echo esc_html_x( 'You will join in your browser. A headset helps you hear clearly.', 'user_journey', 'webinar-ignition' ); ?></p>

											<p><strong><?php echo esc_html_x( 'Before you join', 'user_journey', 'webinar-ignition' ); ?></strong></p>

											<p><?php echo esc_html_x( 'Desktop or tablet gives you the best experience. Phone works in a pinch, but a larger screen makes chat and slides easier to follow.', 'user_journey', 'webinar-ignition' ); ?></p>

										</div>
									</td>
								</tr>

							</table>

						</td>
					</tr>

				</table>

			</td>
		</tr>

	</table>
</div>    
