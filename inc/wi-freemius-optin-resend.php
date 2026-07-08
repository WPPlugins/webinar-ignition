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

	$status       = 'error';
	$current_user = wp_get_current_user();
	$email        = ( $current_user instanceof WP_User ) ? $current_user->user_email : '';

	if ( ! is_email( $email ) ) {
		wp_safe_redirect( wi_freemius_resend_confirmation_redirect( 'invalid_email' ) );
		exit;
	}

	$cooldown_key = 'wi_fs_resend_confirmation_' . get_current_user_id();
	if ( get_transient( $cooldown_key ) ) {
		wp_safe_redirect( wi_freemius_resend_confirmation_redirect( 'cooldown' ) );
		exit;
	}

	if ( function_exists( 'webinarignition_fs' ) ) {
		$fs = webinarignition_fs();
		if ( is_object( $fs ) && method_exists( $fs, 'is_pending_activation' ) && $fs->is_pending_activation() && method_exists( $fs, 'opt_in' ) ) {
			try {
				$result = $fs->opt_in( $email, false, false, false, false, false, false, true, array(), false );
				if ( false !== $result && ! ( is_object( $result ) && isset( $result->error ) ) ) {
					set_transient( $cooldown_key, 1, MINUTE_IN_SECONDS );
					$status = 'sent';
				}
			} catch ( Throwable $e ) {
				$status = 'error';
			}
		} elseif ( is_object( $fs ) && method_exists( $fs, 'is_pending_activation' ) && ! $fs->is_pending_activation() ) {
			$status = 'not_pending';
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
			return sprintf(
				/* translators: %1$s: Admin email address, %2$s: WebinarIgnition member login link */
				__( 'Confirmation email resent to %1$s. Please check your inbox and spam folder. If you need your license, use the %2$s.', 'webinar-ignition' ),
				esc_html( $email ),
				'<a href="https://webinarignition.com/members/#!/login" target="_blank" rel="noopener noreferrer">' . esc_html__( 'WebinarIgnition member login', 'webinar-ignition' ) . '</a>'
			);
		case 'cooldown':
			return __( 'Please wait a minute before requesting another confirmation email.', 'webinar-ignition' );
		case 'invalid_email':
			return __( 'Your WordPress admin email address is invalid. Please update your profile email and try again.', 'webinar-ignition' );
		case 'not_pending':
			return __( 'The Freemius confirmation is no longer pending. Use the WebinarIgnition member login if you need your license details.', 'webinar-ignition' );
		case 'error':
			return __( 'Freemius could not resend the confirmation email right now. Please try again. If you need your license, use the WebinarIgnition member login.', 'webinar-ignition' );
	}

	return '';
}
