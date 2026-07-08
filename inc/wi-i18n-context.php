<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WI_I18N_CTX_ADMIN_UI' ) ) {
	define( 'WI_I18N_CTX_ADMIN_UI', 'admin_ui' );
}
if ( ! defined( 'WI_I18N_CTX_ADMIN_MARKETING' ) ) {
	define( 'WI_I18N_CTX_ADMIN_MARKETING', 'admin_marketing' );
}
if ( ! defined( 'WI_I18N_CTX_USER_JOURNEY' ) ) {
	define( 'WI_I18N_CTX_USER_JOURNEY', 'user_journey' );
}

if ( ! function_exists( 'wi_i18n_x' ) ) {
	function wi_i18n_x( $text, $context ) {
		return _x( $text, $context, 'webinar-ignition' );
	}
}

if ( ! function_exists( 'wi_i18n_x_esc' ) ) {
	function wi_i18n_x_esc( $text, $context ) {
		return esc_html( _x( $text, $context, 'webinar-ignition' ) );
	}
}

if ( ! function_exists( 'wi_i18n_admin_ui' ) ) {
	function wi_i18n_admin_ui( $text ) {
		return wi_i18n_x( $text, WI_I18N_CTX_ADMIN_UI );
	}
}

if ( ! function_exists( 'wi_i18n_admin_ui_esc' ) ) {
	function wi_i18n_admin_ui_esc( $text ) {
		return wi_i18n_x_esc( $text, WI_I18N_CTX_ADMIN_UI );
	}
}

if ( ! function_exists( 'wi_i18n_admin_marketing' ) ) {
	function wi_i18n_admin_marketing( $text ) {
		return wi_i18n_x( $text, WI_I18N_CTX_ADMIN_MARKETING );
	}
}

if ( ! function_exists( 'wi_i18n_admin_marketing_esc' ) ) {
	function wi_i18n_admin_marketing_esc( $text ) {
		return wi_i18n_x_esc( $text, WI_I18N_CTX_ADMIN_MARKETING );
	}
}

if ( ! function_exists( 'wi_i18n_user_journey' ) ) {
	function wi_i18n_user_journey( $text ) {
		return wi_i18n_x( $text, WI_I18N_CTX_USER_JOURNEY );
	}
}

if ( ! function_exists( 'wi_i18n_user_journey_esc' ) ) {
	function wi_i18n_user_journey_esc( $text ) {
		return wi_i18n_x_esc( $text, WI_I18N_CTX_USER_JOURNEY );
	}
}
