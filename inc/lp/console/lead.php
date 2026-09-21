<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
?>
<!-- ON AIR AREA -->
<div id="leadTab" style="display:none;" class="consoleTabs">
	<div class="statsDashbord">
		<div class="statsTitle statsTitle-Lead">
			<div class="statsTitleIcon">
				<?php 
echo wi_fa3_icon( 'group', array(
    'em'    => '28px',
    'attrs' => array(
        'style' => 'display:block;',
    ),
) );
?>
			</div>

			<div class="statsTitleCopy">
				<h2><?php 
esc_html_e( 'Manage Registrants For Webinar', 'webinar-ignition' );
?></h2>

				<p><?php 
esc_html_e( 'All your Registrants / Leads for the event...', 'webinar-ignition' );
?></p>
			</div>

			<br clear="left"/>
		</div>
	</div>

	
	<?php 
$mapped_fields = get_post_meta( $webinar_data->id, 'webinar_import_mapped_fields', true );
// Registrant CSV download: paid licence only, trial excluded. Server gate in webinarignition_export_leads().
$wi_can_export_leads = !function_exists( 'wi_license_can_export_leads' ) || wi_license_can_export_leads();
$wi_export_upgrade_url = ( function_exists( 'wi_license_export_upgrade_url' ) ? wi_license_export_upgrade_url() : '' );
?>
		<div class="container">
			<?php 
include WEBINARIGNITION_PATH . 'templates/notices/pro-notice.php';
?>
		</div>
		<?php 
?>
</div>

