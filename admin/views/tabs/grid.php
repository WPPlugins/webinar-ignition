<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
$assets           = WEBINARIGNITION_URL . 'inc/lp/';

?>
<div class="">

	<div style="background-color: #FFF; padding:20px 10px 10px 10px; margin:20px 0;">
		<?php
	
		echo '<a href="https://webinarignition.tawk.help/category/webhooks"><image height="250px" src="' . esc_url( $assets . 'images/wi-grid.jpg' ) . '" /></a>';
		include WEBINARIGNITION_PATH . 'templates/notices/pro-notice.php';
	
		?>
	</div>
</div>