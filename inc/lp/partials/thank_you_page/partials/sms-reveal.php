<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div id="phoneReveal" style="display: none;">
	<?php webinarignition_display(
		$webinar_data->txt_reveal,
		_x('Thanks! You will get a reminder before the webinar...', 'user_journey', 'webinar-ignition')
	); ?>
</div>