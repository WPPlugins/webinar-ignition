<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
// make the thank you page url

$webinar_status = 'draft';
if ( !isset( $webinar_data->webinar_status ) || ( 'draft' === $webinar_data->webinar_status )){
	$webinar_status = 'draft';

}else{
	$webinar_status = 'published';
}

if ( function_exists( 'wi_url_thankyou_base_for_auto_register' ) ) {
	$thank_you_page_url = wi_url_thankyou_base_for_auto_register( $webinar_data );
} elseif ( 'show' === $webinar_data->custom_ty_url_state && ! empty( $webinar_data->custom_ty_url ) ) {
	$thank_you_page_url = esc_url_raw($webinar_data->custom_ty_url);
} else {
	if(! webinarignition_is_auto( $webinar_data )){
		$request_uri = get_the_permalink(WebinarignitionManager::webinarignition_get_webinar_post_id($webinar_data->id));
	}else{
		$request_uri = isset($_SERVER['REQUEST_URI']) ? esc_url_raw($_SERVER['REQUEST_URI']) : '';
		$request_uri = strtok($request_uri, '?');

	}
		$thank_you_page_url = ( isset($webinar_data->webinar_switch) && 'live' === $webinar_data->webinar_switch ) 
        ? wp_parse_url($request_uri, PHP_URL_PATH) . '?live' 
        : wp_parse_url($request_uri, PHP_URL_PATH) . '?confirmed';
	if ( 'paid' === $webinar_data->paid_status ) {
		$paid_code = isset($webinar_data->paid_code) ? sanitize_text_field($webinar_data->paid_code) : '';
		$thank_you_page_url .= '&' . rawurlencode( $paid_code );
	}
}
$reg_page_url = function_exists( 'wi_url_registration' ) ? wi_url_registration( $webinar_data ) : '';
if ( '' === (string) $reg_page_url && 'show' === $webinar_data->custom_ty_url_state && ! empty( $webinar_data->custom_ty_url ) ) {
	$reg_page_url = esc_url_raw( $webinar_data->custom_ty_url );
}
$current_url = ( isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http" );
$current_url .= "://".$_SERVER['HTTP_HOST'].$_SERVER['REQUEST_URI'];

// remove any ?query=string
if ( '' === (string) $reg_page_url ) {
	$reg_page_url = strtok($current_url, '?');
}
$plain_email         = isset( $_GET['e'] ) ? sanitize_text_field( wp_unslash( $_GET['e'] ) ) : '';
if ( function_exists( 'wi_is_cta_placeholder_literal' ) && wi_is_cta_placeholder_literal( $plain_email ) ) {
	$plain_email = '';
}
$email               = is_email( $plain_email ) ? $plain_email : base64_decode( $plain_email );//phpcs:ignore
$email               = is_email( $email ) ? sanitize_email( $email ) : '';
$name 				 = isset( $_GET['n'] ) ? sanitize_text_field( wp_unslash( $_GET['n'] ) ) : '';
if ( function_exists( 'wi_is_cta_placeholder_literal' ) && wi_is_cta_placeholder_literal( $name ) ) {
	$name = '';
}
$salutation			 = isset( $_GET['sal'] ) ? sanitize_text_field( wp_unslash( $_GET['sal'] ) ) : '';
$reason			 	 = isset( $_GET['r'] ) ? sanitize_text_field( wp_unslash( $_GET['r'] ) ) : '';
if ( function_exists( 'wi_is_cta_placeholder_literal' ) && wi_is_cta_placeholder_literal( $reason ) ) {
	$reason = '';
}
$last_name			 = isset( $_GET['ln'] ) ? sanitize_text_field( wp_unslash( $_GET['ln'] ) ) : '';
$readonly_param      = isset( $_GET['readonly'] ) ? sanitize_text_field( wp_unslash( $_GET['readonly'] ) ) : '';
$login_raw           = isset( $_GET['login'] ) ? sanitize_text_field( wp_unslash( $_GET['login'] ) ) : '';
$login_enabled       = in_array( strtolower( $login_raw ), array( 'true', '1', 'yes' ), true );

if ( ( '' === $email || '' === $name ) && is_object( $webinar_data ) && function_exists( 'wi_lead_row_from_participant_session' ) ) {
	$wi_ar_session_lead = wi_lead_row_from_participant_session( $webinar_data );
	if ( is_object( $wi_ar_session_lead ) ) {
		if ( '' === $email && ! empty( $wi_ar_session_lead->email ) ) {
			$email       = sanitize_email( (string) $wi_ar_session_lead->email );
			$plain_email = $email;
		}
		if ( '' === $name && ! empty( $wi_ar_session_lead->name ) ) {
			$name = sanitize_text_field( (string) $wi_ar_session_lead->name );
		}
	}
}

if ( ( '' === $email || '' === $name ) && is_user_logged_in() && ! ( function_exists( 'wi_has_real_participant_session' ) && wi_has_real_participant_session( $webinar_data ) ) ) {
	$wi_ar_user = wp_get_current_user();
	if ( $wi_ar_user && ! empty( $wi_ar_user->user_email ) && is_email( $wi_ar_user->user_email ) ) {
		if ( '' === $email ) {
			$email       = sanitize_email( (string) $wi_ar_user->user_email );
			$plain_email = $email;
		}
		if ( '' === $name ) {
			$name = function_exists( 'wi_get_wp_user_public_display_name' )
				? wi_get_wp_user_public_display_name( (int) $wi_ar_user->ID, '' )
				: trim( (string) $wi_ar_user->display_name );
			if ( '' === $name && ! empty( $wi_ar_user->first_name ) ) {
				$name = trim( (string) $wi_ar_user->first_name );
			}
		}
	}
}

$auto_reg_query_args = array();
if ( '' !== $name ) {
	$auto_reg_query_args['n'] = $name;
}
if ( '' !== $plain_email ) {
	$auto_reg_query_args['e'] = $plain_email;
}
if ( '' !== $salutation ) {
	$auto_reg_query_args['sal'] = $salutation;
}
if ( '' !== $reason ) {
	$auto_reg_query_args['r'] = $reason;
}
if ( '' !== $last_name ) {
	$auto_reg_query_args['ln'] = $last_name;
}
if ( '' !== $readonly_param ) {
	$auto_reg_query_args['readonly'] = $readonly_param;
}

$reg_page_url = add_query_arg( $auto_reg_query_args, $reg_page_url );

$thank_you_query_args = $auto_reg_query_args;
$thank_you_query_args['webinar'] = '';
$thank_you_query_args['first']   = $name;
$thank_you_query_args['email']   = $email;
if ( $login_enabled ) {
	$thank_you_query_args['login'] = 'true';
}
$thank_you_page_url = add_query_arg( $thank_you_query_args, $thank_you_page_url );

$ip                  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

if ( 'published' === $webinar_status && is_email( $email ) ) {
	$wi_is_auto_webinar = function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data );
	if ( ! $login_enabled ) {
		if ( $wi_is_auto_webinar ) {
			wp_safe_redirect( $reg_page_url );
			exit;
		}
	} elseif ( function_exists( 'wi_add_lead_auto_reg_core' ) ) {
		$post_input = array(
			'name'         => $name,
			'lname'        => $last_name,
			'salutation'   => $salutation,
			'reason'       => $reason,
			'firstName'    => $name,
			'webinar_type' => $wi_is_auto_webinar ? 'evergreen' : 'live',
			'email'        => $email,
			'phone'        => '',
			'id'           => (string) absint( $webinar_id ),
			'source'       => 'AutoReg',
			'usertimezone' => function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : '',
			'gdpr_data'    => '',
			'optGDPR_PP'   => '',
			'ip'           => $ip,
		);
		$result = wi_add_lead_auto_reg_core( $post_input );
		if ( ! empty( $result['success'] ) && ! empty( $result['lid'] ) ) {
			$target = function_exists( 'wi_url_thankyou_confirmed' )
				? wi_url_thankyou_confirmed( $webinar_data, (string) $result['lid'] )
				: add_query_arg( 'lid', $result['lid'], $thank_you_page_url );
			wp_safe_redirect( $target );
			exit;
		}
	}
}

$login = $login_enabled ? 'true' : false;

?><!doctype html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<title><?php echo esc_html( $webinar_data->webinarURLName2 ); ?></title>
	<?php wp_head(); ?>
</head>
<body
	id="auto-register"
	style="text-align: center;"
	data-webinar-id="<?php echo absint( $webinar_id ); ?>"
	data-name="<?php echo esc_attr( $name ); ?>"
	data-lname="<?php echo esc_attr( $last_name ); ?>"
	data-salutation="<?php echo esc_attr( $salutation ); ?>"
	data-reason="<?php echo esc_attr( $reason ); ?>"
	data-email="<?php echo esc_attr( $email ); ?>"
	data-ip="<?php echo esc_attr( $ip ); ?>"
	data-thank-you-page-url="<?php echo esc_url( $thank_you_page_url ); ?>"
	data-reg-you-page-url="<?php echo esc_url( $reg_page_url ); ?>"
	data-webinar-type="<?php echo webinarignition_is_auto( $webinar_data ) ? 'evergreen' : 'live'; ?>"
	data-email-verification-setting="<?php echo esc_html( $webinar_data->email_verification ); ?>"
	data-email-verification-enabled="<?php echo wp_json_encode( filter_var( get_option( 'webinarignition_email_verification', 0 ), FILTER_VALIDATE_BOOLEAN ) ); ?>"
	data-plain-email="<?php echo esc_attr( $plain_email ); ?>"
	data-auto-login-enabeled ="<?php echo esc_attr( $login ); ?>"
	data-webinar-status="<?php echo esc_attr( $webinar_status ); ?>"
>
<?php
$webinarignition_enable_honeypot_field        = absint(get_option('webinarignition_enable_honeypot_field', 1));
$webinarignition_enable_honeypot_field        = $webinarignition_enable_honeypot_field == 1 ? true : false;
if ( $webinarignition_enable_honeypot_field ) {
	?>
	<span style="display:none;">
		<input type="text" id="full_name_pot" class="full_name_pot" name="full_name" value="" autocomplete="off" >
	</span>
	<?php
} ?>
<div class="informationBox">
	<h2 style="margin-bottom: 15px; padding-bottom: 15px; border-bottom: 1px dashed #b3b3b3;"><?php echo esc_html( $webinar_data->webinarURLName2 ); ?></h2>
	<h4 style="font-weight:normal;"><?php echo esc_html( $webinar_data->webinar_host ); ?></h4>
</div>

<div class="loaderBox">
	<i class="fa fa-spinner fa-spin fa-4x"></i>
</div>
<div class="autoRegisterfalse" style="display:none; margin-top:20px;">
	<?php isset( $_GET['login'] ) ? $_GET['login'] : false; //phpcs:ignore ?>
</div>


<!-- AR OPTIN INTEGRATION -->
<div class="arintegration" style="display:none;">
	<?php require WEBINARIGNITION_PATH . 'inc/lp/ar_form.php'; ?>
</div>
</body>
</html>
<?php wp_footer(  );
exit();
?>
