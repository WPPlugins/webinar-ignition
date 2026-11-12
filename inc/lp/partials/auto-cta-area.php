<?php 

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * @var $webinar_data
 */
?>

<?php require WEBINARIGNITION_PATH . 'inc/lp/partials/main-cta.php'; ?>
<?php
// Include this file only for classic template
if(webinarignition_fs()->is__premium_only()){
	$statusCheck = WebinarignitionLicense::webinarignition_get_license_level(); // Added premium check
	$site_url = get_site_url(); 
	$statusCheck = new stdClass();

	$statusCheck->switch = 'free';
	$statusCheck->slug = 'free';
	$statusCheck->licensor = '';
	$statusCheck->is_free = 1;
	$statusCheck->is_dev = '';
	$statusCheck->is_registered = '';
	$statusCheck->title = 'Free';
	$statusCheck->member_area = '';
	$statusCheck->is_pending_activation = 1;
	$statusCheck->upgrade_url = WEBINARIGNITION_UPGRADE_LINK;
	$statusCheck->trial_url = WEBINARIGNITION_UPGRADE_LINK;
	$statusCheck->reconnect_url = $site_url.'/wp-admin/admin.php?nonce=fc5eb326b0&fs_action=webinar-ignition_reconnect&page=webinarignition-dashboard';
	$statusCheck->account_url = $site_url.'/wp-admin/admin.php?page=webinarignition-dashboard-account';
	$statusCheck->name = '';
}
else{
	$site_url = get_site_url(); 
	$statusCheck = new stdClass();

	$statusCheck->switch = 'free';
	$statusCheck->slug = 'free';
	$statusCheck->licensor = '';
	$statusCheck->is_free = 1;
	$statusCheck->is_dev = '';
	$statusCheck->is_registered = '';
	$statusCheck->title = 'Free';
	$statusCheck->member_area = '';
	$statusCheck->is_pending_activation = 1;
	$statusCheck->upgrade_url = WEBINARIGNITION_UPGRADE_LINK;
	$statusCheck->trial_url = WEBINARIGNITION_UPGRADE_LINK;
	$statusCheck->reconnect_url = $site_url.'/wp-admin/admin.php?nonce=fc5eb326b0&fs_action=webinar-ignition_reconnect&page=webinarignition-dashboard';
	$statusCheck->account_url = $site_url.'/wp-admin/admin.php?page=webinarignition-dashboard-account';
	$statusCheck->name = '';
}
$webinar_template = ! empty( $webinar_data->webinar_template ) ? $webinar_data->webinar_template : 'modern';
if ( 'classic' === $webinar_template ) {
	include WEBINARIGNITION_PATH . 'inc/lp/partials/additional-cta.php';
}

