<?php 

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * @var $webinar_data
 */
	$_wi_part_locale = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_resolve_participant_locale( (string) $webinar_data->webinar_lang ) : (string) $webinar_data->webinar_lang;
	switch_to_locale( $_wi_part_locale );
	if ( class_exists( 'WebinarignitionManager' ) ) {
		WebinarignitionManager::webinarignition_load_participant_textdomain( $_wi_part_locale );
	}
?>

<div class="innerHeadline addedArrow" style="background-color: <?php echo esc_attr(isset($webinar_data->lp_sales_headline_color) ? $webinar_data->lp_sales_headline_color : '#0496AC'); ?>;">
	<span>
		<?php webinarignition_display( isset($webinar_data->lp_sales_headline) ? $webinar_data->lp_sales_headline : '', _x( 'What you will take away', 'user_journey', 'webinar-ignition' ) ); ?>
	</span>
</div>
<?php
restore_previous_locale();
