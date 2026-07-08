<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="ultimate-container">
	<div class="ultimate-below-sec">
		<div class="ultimate-graphic">
			<img src="<?php echo esc_url( WEBINARIGNITION_URL . 'images/logo-avatar.png' ); ?>" alt="Unlock potential">
			<div class="ultimate-below-container">
				<div class="ultimate-lock-text-cont"><img src="<?php echo esc_url( WEBINARIGNITION_URL . 'images/padlock.png' ); ?>" /></div>
				<div class="ultimate-text-container"><?php echo esc_html_x( 'Ultimate', 'admin_marketing', 'webinar-ignition' ); ?></div>
			</div>
		</div>
		<div class="ultimate-content">
			<h2><?php echo esc_html_x( 'Upgrade to Ultimate Version and Unleash Your Potential', 'admin_marketing', 'webinar-ignition' ); ?></h2>
			<p>
				<div class="download-legacy-version" href="<?php echo esc_url( WEBINARIGNITION_UPGRADE_LINK ); ?>">
					<a href="<?php echo esc_url( $account_page_link ); ?>"><?php echo esc_html_x( 'To get updates and support use ultimate plan again', 'admin_marketing', 'webinar-ignition' ); ?></a>
					<a href="<?php echo esc_url( $pricing_page_link ); ?>"><?php echo esc_html_x( 'click here to buy', 'admin_marketing', 'webinar-ignition' ); ?></a>,
				</div> <?php echo esc_html_x( 'or switch to', 'admin_marketing', 'webinar-ignition' ); ?> <a class="download-legacy-version" href="<?php echo esc_url( admin_url( 'plugin-install.php?s=webinarignition&tab=search&type=term' ) ); ?>"><?php echo esc_html_x( 'free version', 'admin_marketing', 'webinar-ignition' ); ?></a></p>
			<a href="<?php echo esc_url( $upgrade_link); ?>" class="ultimate-button"><?php echo esc_html_x( 'Go Ultimate', 'admin_marketing', 'webinar-ignition' ); ?></a>
		</div>
	</div>
</div>
