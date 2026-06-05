<?php
if (! defined('ABSPATH')) {
	exit; // Exit if accessed directly
}
$assets_url = trailingslashit(WEBINARIGNITION_URL . 'inc/lp');
$upgrade_link = WEBINARIGNITION_UPGRADE_LINK;
?>
<div class="wi-grid-wrapper">
	<div class="wi-grid-box">
		<div class="wi-title-wrap">
			<div class="wi-left">
				<h1><svg fill="#000000" height="20px" width="20px" version="1.1" id="Layer_1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"
						viewBox="0 0 330 330" xml:space="preserve">
						<g id="XMLID_509_">
							<path id="XMLID_510_" d="M65,330h200c8.284,0,15-6.716,15-15V145c0-8.284-6.716-15-15-15h-15V85c0-46.869-38.131-85-85-85
		S80,38.131,80,85v45H65c-8.284,0-15,6.716-15,15v170C50,323.284,56.716,330,65,330z M180,234.986V255c0,8.284-6.716,15-15,15
		s-15-6.716-15-15v-20.014c-6.068-4.565-10-11.824-10-19.986c0-13.785,11.215-25,25-25s25,11.215,25,25
		C190,223.162,186.068,230.421,180,234.986z M110,85c0-30.327,24.673-55,55-55s55,24.673,55,55v45H110V85z" />
						</g>
					</svg> <?php echo esc_html__('Webinar Grid Layout', 'webinar-ignition'); ?></h1>
				<p class="wi-desc"><?php
					$wi_grid_colors_url = function_exists( 'wi_get_site_editor_global_styles_url' )
						? wi_get_site_editor_global_styles_url()
						: admin_url( 'site-editor.php?p=' . rawurlencode( '/styles' ) );
					$wi_grid_colors_open = '<a href="' . esc_url( $wi_grid_colors_url ) . '" target="_blank" rel="noopener noreferrer">';
					echo wp_kses(
						sprintf(
							// translators: %1$s: opening <a> (Site Editor → Styles), %2$s: closing </a>.
							__( 'With the Webinar Grid Layout premium feature, you can display your webinars in a visually appealing grid format, similar to how eCommerce products are shown (as seen in the image below). Hint: %1$sSet global colors%2$s (Site Editor → Styles) in WebinarIgnition settings or here.', 'webinar-ignition' ),
							$wi_grid_colors_open,
							'</a>'
						),
						array(
							'a' => array(
								'href'   => true,
								'target' => true,
								'rel'    => true,
							),
						)
					); ?>
					</p>
			</div>
			<div class="wi-btn-wrap">
				<!-- button kb -->
				<div>
					<a href="https://webinarignition.tawk.help/article/display-your-webinars-in-a-grid-layout" target="_blank" class="btn-kb"><?php echo esc_html__('Knowledge Base', 'webinar-ignition'); ?></a>
				</div>
				<div>
					<a href="<?php echo esc_url($upgrade_link); ?>" class="btn-go-ultimate"><svg fill="#fff" height="12px" width="12px" version="1.1" id="Layer_1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"
							viewBox="0 0 330 330" xml:space="preserve">
							<g id="XMLID_509_">
								<path id="XMLID_510_" d="M65,330h200c8.284,0,15-6.716,15-15V145c0-8.284-6.716-15-15-15h-15V85c0-46.869-38.131-85-85-85
		S80,38.131,80,85v45H65c-8.284,0-15,6.716-15,15v170C50,323.284,56.716,330,65,330z M180,234.986V255c0,8.284-6.716,15-15,15
		s-15-6.716-15-15v-20.014c-6.068-4.565-10-11.824-10-19.986c0-13.785,11.215-25,25-25s25,11.215,25,25
		C190,223.162,186.068,230.421,180,234.986z M110,85c0-30.327,24.673-55,55-55s55,24.673,55,55v45H110V85z" />
							</g>
						</svg> <?php echo esc_html__('Go Ultimate Plus', 'webinar-ignition'); ?></a>
				</div>
			</div>
		</div>
		<div class="img-wrap">
			<img src="<?php echo esc_url($assets_url . 'images/wi-grid-02.jpg'); ?>" alt="<?php esc_attr_e('Grid layout preview', 'webinar-ignition'); ?>" height="auto" />
		</div>
	</div>
</div>