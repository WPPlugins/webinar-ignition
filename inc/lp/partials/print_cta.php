<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$cta_index = isset( $index ) ? absint( $index ) : 0;
$cta_iframe = '';
$cta_iframe_sc = '';
$cta_content = '';
if ( 0 === $cta_index ) { // Main CTA

	if ( isset( $webinar_data->cta_iframe ) ) {
		$cta_iframe = $webinar_data->cta_iframe;
	}

	if ( isset( $webinar_data->cta_iframe_sc ) ) {
		$cta_iframe_sc = $webinar_data->cta_iframe_sc;
	}

	if ( isset( $webinar_data->auto_action_copy ) ) {
		$cta_content = $webinar_data->auto_action_copy;
	}
} else { // Additional CTA

	if ( isset( $additional_autoaction['cta_iframe'] ) ) {
		$cta_iframe = $additional_autoaction['cta_iframe'];
	}

	if ( isset( $additional_autoaction['cta_iframe_sc'] ) ) {
		$cta_iframe_sc = $additional_autoaction['cta_iframe_sc'];
	}

	if ( isset( $additional_autoaction['auto_action_copy'] ) ) {
		$cta_content = $additional_autoaction['auto_action_copy'];
	}
}//end if

$cta_iframe = strtolower( $cta_iframe );
$cta_iframe_sc = wp_kses_post( $cta_iframe_sc );
if ( function_exists( 'wi_normalize_cta_smart_quotes' ) ) {
	$cta_content = wi_normalize_cta_smart_quotes( $cta_content );
}
$cta_content = stripcslashes( $cta_content );

// Auto-detect: wrap in iframe when the content carries a generic WP shortcode
// (e.g. [democracy …]) that has no iframe of its own, so it doesn't reload the room.
$wi_auto_wrap_iframe = ( function_exists( 'webinarignition_cta_should_wrap_in_iframe' ) && webinarignition_cta_should_wrap_in_iframe( $cta_content ) );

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
$wi_cta_lead = isset( $lead ) ? $lead : null;
$wi_cta_meta = array();
if ( is_object( $wi_cta_lead ) ) {
	if ( function_exists( 'wi_hydrate_lead_row_for_display' ) ) {
		$wi_cta_lead = wi_hydrate_lead_row_for_display( $wi_cta_lead, $webinar_data );
	}
	if ( function_exists( 'wi_cta_load_lead_regform_meta' ) ) {
		$wi_cta_meta = wi_cta_load_lead_regform_meta( $wi_cta_lead, $webinar_data );
	}
} elseif ( function_exists( 'wi_live_room_host_identity' ) ) {
	$wi_cta_lead = wi_live_room_host_identity( $webinar_data );
}
if ( function_exists( 'webinarignition_cta_replace_placeholders' ) ) {
	$cta_content = webinarignition_cta_replace_placeholders( $cta_content, $webinar_data, $wi_cta_lead, $wi_cta_meta, true );
}
$webinar_id = absint( $webinar_data->id );
$cta_content  = apply_filters( 'webinarignition_additional_cta_content', $cta_content );
$hasFreemiusAdvancedIframe = preg_match(
    '/\[advanced_iframe[^>]*src=[\'"]https:\/\/checkout\.freemius\.com\/[^\'"]*[\'"][^\]]*\]/i',
    $cta_content
);
// Check if content contains the specific Freemius checkout iframe tag
$hasFreemiusIframe = preg_match('/<iframe[^>]*src\s*=\s*[\'"]https:\/\/checkout\.freemius\.com\/[^\'"]*[\'"][^>]*>/i', $cta_content);
if ( $hasFreemiusAdvancedIframe || $hasFreemiusIframe ) {
	if ( class_exists( 'advancediFrame' ) && ( 'yes' === $cta_iframe || $wi_auto_wrap_iframe )  && false === strpos( $cta_content, '[advanced_ifram' ) ) {

		$cta_content .= webinarignition_get_cta_aiframe_sc( $webinar_id, $cta_index, $cta_iframe_sc );
		$cta_content = apply_filters( 'ai_handle_temp_pages', $cta_content );
	}
}
else if ( webinarignition_fs()->is__premium_only()  ){ 
	$statusCheck = WebinarignitionLicense::webinarignition_get_license_level();
	$has_advance=preg_match('/\[advanced_iframe\b/i', $cta_content);
	$has_iframe=preg_match('/<iframe\b/i', $cta_content);
	if ( ($statusCheck && wi_license_has_unlimited_100ms( $statusCheck->name ?? '' ) && webinarignition_fs()->can_use_premium_code()) || webinarignition_fs()->is_trial() ) { 
		if ( class_exists( 'advancediFrame' ) && ( 'yes' === $cta_iframe || $wi_auto_wrap_iframe )  && false === strpos( $cta_content, '[advanced_ifram' ) ) {

			$cta_content .= webinarignition_get_cta_aiframe_sc( $webinar_id, $cta_index, $cta_iframe_sc );
			$cta_content = apply_filters( 'ai_handle_temp_pages', $cta_content );

		}
	}
	else {
		if($has_advance || $has_iframe){
			// Remove <iframe> tags for security purpose
			$cta_content = preg_replace('/<iframe[^>]*>.*?<\/iframe>/is', '', $cta_content);

			// Remove [advanced_iframe] shortcode for security purpose
			$cta_content = preg_replace('/\[advanced_iframe[^\]]*\]/i', '', $cta_content);
			ob_start();
			$wi_pro_notice = array(
				'context' => 'cta_embed_removed',
			);
			include WEBINARIGNITION_PATH . 'templates/notices/pro-notice.php';
			$cta_content .= ob_get_clean();
		}
		
	}
}else{
	if ( class_exists( 'advancediFrame' ) && ( 'yes' === $cta_iframe || $wi_auto_wrap_iframe )  && false === strpos( $cta_content, '[advanced_ifram' )) {
		$cta_content .= webinarignition_get_cta_aiframe_sc( $webinar_id, $cta_index, $cta_iframe_sc );
		$cta_content = apply_filters( 'ai_handle_temp_pages', $cta_content );
	}
	if (
		strpos($cta_content, '<iframe') !== false ||
		has_shortcode($cta_content, 'advanced_iframe')
	) {
		// Remove <iframe> tags for security purpose
		$cta_content = preg_replace('/<iframe[^>]*>.*?<\/iframe>/is', '', $cta_content);

		// Remove [advanced_iframe] shortcode for security purpose
		$cta_content = preg_replace('/\[advanced_iframe[^\]]*\]/i', '', $cta_content);
		ob_start();
		$wi_pro_notice = array(
			'context' => 'cta_embed_removed',
		);
		include WEBINARIGNITION_PATH . 'templates/notices/pro-notice.php';
		$cta_content .= ob_get_clean();
	}
	
}
echo do_shortcode( $cta_content );
