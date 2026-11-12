<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$tab 		= sanitize_text_field( filter_input( INPUT_GET, 'tab', FILTER_SANITIZE_SPECIAL_CHARS ) );
$active_tab = ( is_string( $tab ) && '' !== $tab ) ? $tab : 'general';

$tab_url = add_query_arg( 'page', 'webinarignition_settings', admin_url( 'admin.php' ) );

if(webinarignition_fs()->is__premium_only()){
	$statusCheck = WebinarignitionLicense::webinarignition_get_license_level();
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
	$statusCheck->is_premium ='';
} else {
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
?>

<div class="nav-tab-wrapper">
	<a href="<?php echo esc_url( add_query_arg( 'tab', 'general', $tab_url ) ); ?>" class="nav-tab <?php echo $active_tab === 'general' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'General', 'webinar-ignition' ); ?></a>
	<!-- <a href="<?php // echo add_query_arg('tab', 'smtp-settings', $tab_url); ?>" class="nav-tab <?php // echo ($active_tab === 'smtp-settings') ? 'nav-tab-active' : ''; ?>">SMTP</a> -->
	<!-- Spam score moved to webinar Readiness Check (Stage 4). -->
	<a href="<?php echo esc_url( add_query_arg( 'tab', 'email-templates', $tab_url ) ); ?>" class="nav-tab <?php echo $active_tab === 'email-templates' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Email Templates', 'webinar-ignition' ); ?></a>
	<?php
		if (  ! defined( 'WEBINAR_IGNITION_DISABLE_WEBHOOKS' )  ) {
			?>
		<a href="<?php echo esc_url( add_query_arg( 'tab', 'webhooks', $tab_url ) ); ?>" class="nav-tab <?php echo $active_tab === 'webhooks' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Webhooks', 'webinar-ignition' ); ?></a>
			<?php
		}
	?>
</div>
