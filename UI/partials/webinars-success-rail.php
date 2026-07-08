<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wi-webinars-success-rail" role="complementary" aria-label="<?php esc_attr_e( 'WebinarIgnition onboarding and resources', 'webinar-ignition' ); ?>">
	<?php
	$is_pending_activation = webinarignition_fs()->is_pending_activation();
	$is_registered         = webinarignition_fs()->is_registered() && webinarignition_fs()->is_tracking_allowed();
	$sandbox_wp_environment_domains = array(
		'instawp.xyz',
		'tastewp.com',
		'playground.wordpress.net',
		'localhost',
		'127.0.0.1',
		'local',
	);
	$current_host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
	$is_sandbox   = false;
	foreach ( $sandbox_wp_environment_domains as $sandbox_domain ) {
		if ( false !== strpos( $current_host, $sandbox_domain ) ) {
			$is_sandbox = true;
			break;
		}
	}
	if ( ! $is_sandbox ) {
		if ( wp_validate_boolean( $is_pending_activation ) || ! $is_registered ) {
			require WEBINARIGNITION_PATH . 'UI/opt-in/optin-popup-section-link.php';
		}
	}
	?>
	<div class="wi-webinars-success-rail__cols">
	<div class="webinar_dashboard_box_design wi_licence_box wi-webinars-success-rail__trial">
		<?php
		echo wp_kses_post(
			sprintf(
				/* translators:
				 * 1: signup link,
				 * 2: free setup/training/consulting link,
				 * 3: live webinar (EN) link,
				 * 4: live webinar (DE) link,
				 * 5: on-demand demo link
				 */
				'<strong>1. %s</strong><br>
				%s – %s!<br><br>
				<strong>2. %s</strong><br>
				%s<br>
				%s %s %s',
				esc_html__( 'Try WebinarIgnition for free:', 'webinar-ignition' ),
				'<a href="' . esc_url( WEBINARIGNITION_UPGRADE_LINK ) . '">' . esc_html__( 'Sign up now for a free 30-day trial of the Plus Plan.', 'webinar-ignition' ) . '</a>',
				sprintf(
					/* translators: %s: website page link. */
					esc_html__( 'including %s', 'webinar-ignition' ),
					'<a href="https://webinarignition.com/meet-us/#unlimited-plus-license" target="_blank" rel="noopener noreferrer">' . esc_html__( 'free setup, training and consulting', 'webinar-ignition' ) . '</a>'
				),
				esc_html__( 'Experience WebinarIgnition live:', 'webinar-ignition' ),
				esc_html__( 'Want to see WebinarIgnition in action?', 'webinar-ignition' ),
				sprintf(
					/* translators: %s: website page link. */
					esc_html__( 'Join the %s', 'webinar-ignition' ),
					'<a href="https://webinarignition.com/the-webinar-driving-school/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'live webinar next Thursday (English)', 'webinar-ignition' ) . '</a>'
				),
				esc_html__( 'or the', 'webinar-ignition' ) . ' ' . '<a href="https://webinar.campfiremarketing.de/webinar-fahrschule/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Wednesday webinar in German', 'webinar-ignition' ) . '</a>',
				esc_html__( '– or watch a', 'webinar-ignition' ) . ' ' . '<a href="https://demo.webinarignition.com/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'on-demand demo webinar', 'webinar-ignition' ) . '</a>.'
			)
		);
		?>
	</div>
	<div class="webinar_dashboard_box_design wi-webinars-success-rail__quickstart wi-video-section">
		<h3>
			<?php esc_html_e( 'Quick Start Video Playlist', 'webinar-ignition' ); ?>
		</h3>
		<p>
			<strong><?php esc_html_e( 'Watch this step-by-step series to set up your first webinar in minutes:', 'webinar-ignition' ); ?></strong>
		</p>
		<div class="wi-video-embed wi-webinars-success-rail__video-embed">
			<iframe
				src="https://www.youtube-nocookie.com/embed/videoseries?si=UOEvSGxB6tfH6qoI&amp;list=PLlmyTY2pWUgdkumwHqaToKsTGY69XXRQb"
				title="<?php esc_attr_e( 'WebinarIgnition Quick Start Playlist', 'webinar-ignition' ); ?>"
				frameborder="0"
				allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
				referrerpolicy="strict-origin-when-cross-origin"
				allowfullscreen>
			</iframe>
		</div>
		<p class="wi-webinars-success-rail__video-links">
			<a href="https://webinarignition.com/webinarignition-quick-start-videos-links/" target="_blank" rel="noopener noreferrer"><strong><?php esc_html_e( 'Access the content mentioned in the videos:', 'webinar-ignition' ); ?></strong></a>
		</p>
	</div>
	</div>
</div>
