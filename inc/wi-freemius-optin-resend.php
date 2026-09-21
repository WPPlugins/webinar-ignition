<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

function wi_freemius_resend_confirmation_redirect( $status ) {
	return add_query_arg(
		'wi_fs_resend',
		rawurlencode( $status ),
		admin_url( 'admin.php?page=webinarignition-dashboard' )
	);
}

function wi_freemius_handle_resend_confirmation() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to resend the confirmation email.', 'webinar-ignition' ) );
	}

	check_admin_referer( 'wi_freemius_resend_confirmation' );

	$status        = 'error';
	$current_user  = wp_get_current_user();
	$profile_email = ( $current_user instanceof WP_User ) ? $current_user->user_email : '';

	// The host may pick a different address right here: the profile address is often the one
	// that never receives the confirmation, and until now there was no way to correct it.
	$email = isset( $_POST['wi_fs_resend_email'] ) ? sanitize_email( wp_unslash( $_POST['wi_fs_resend_email'] ) ) : '';
	if ( '' === $email ) {
		$email = $profile_email;
	}

	if ( ! is_email( $email ) ) {
		wp_safe_redirect( wi_freemius_resend_confirmation_redirect( 'invalid_email' ) );
		exit;
	}

	$cooldown_key = 'wi_fs_resend_confirmation_' . get_current_user_id();
	if ( get_transient( $cooldown_key ) ) {
		wp_safe_redirect( wi_freemius_resend_confirmation_redirect( 'cooldown' ) );
		exit;
	}

	// The host explicitly chose this address, so keep the WP profile in sync: the pending
	// banner reads its email from there, and a later resend must keep using the working inbox.
	if ( $current_user instanceof WP_User && $email !== $profile_email ) {
		add_filter( 'send_email_change_email', '__return_false' );
		wp_update_user( array(
			'ID'         => $current_user->ID,
			'user_email' => $email,
		) );
		remove_filter( 'send_email_change_email', '__return_false' );
	}

	if ( function_exists( 'webinarignition_fs' ) ) {
		$fs = webinarignition_fs();
		if ( is_object( $fs ) && method_exists( $fs, 'opt_in' ) ) {
			try {
				$result = $fs->opt_in( $email, false, false, false, false, false, false, true, array(), false );
				if ( false !== $result && ! ( is_object( $result ) && isset( $result->error ) ) ) {
					set_transient( $cooldown_key, 1, MINUTE_IN_SECONDS );
					$status = 'sent';
				}
			} catch ( Throwable $e ) {
				$status = 'error';
			}
		}
	}

	wp_safe_redirect( wi_freemius_resend_confirmation_redirect( $status ) );
	exit;
}
add_action( 'admin_post_wi_freemius_resend_confirmation', 'wi_freemius_handle_resend_confirmation' );

function wi_freemius_resend_confirmation_message( $email ) {
	if ( empty( $_GET['wi_fs_resend'] ) ) {
		return '';
	}

	$status = sanitize_key( wp_unslash( $_GET['wi_fs_resend'] ) );
	switch ( $status ) {
		case 'sent':
			// The address is already shown in the banner and the editable field above, so the
			// status stays short; the member login moved to the card's PS line.
			return __( 'Confirmation email resent. Please check your inbox and spam folder.', 'webinar-ignition' );
		case 'cooldown':
			return __( 'Please wait a minute before requesting another confirmation email.', 'webinar-ignition' );
		case 'invalid_email':
			return __( 'Your WordPress admin email address is invalid. Please update your profile email and try again.', 'webinar-ignition' );
		case 'not_pending':
			return __( 'The Freemius confirmation is no longer pending.', 'webinar-ignition' );
		case 'error':
			return __( 'Freemius could not resend the confirmation email right now. Please try again.', 'webinar-ignition' );
	}

	return '';
}
