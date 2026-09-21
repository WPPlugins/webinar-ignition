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

if ( ! function_exists( 'wi_registration_short_button_default' ) ) {
	/**
	 * Short mobile label for the registration button — ONE native action word per webinar language.
	 *
	 * The long label (lp_optin_btn) is written for the desktop button; on a phone the same long
	 * line ran under the chevron strip. This is the single source of the per-language fallback:
	 * a short native imperative (<=9 visible characters where a language allows it), used when
	 * the host (or the AI generator) left lp_optin_btn_short empty. German "Anmelden",
	 * English "Register" — the two Tobias named on 2026-09-14.
	 *
	 * @param string $lang Webinar language (locale "de_DE" or short code "de"), any case.
	 * @return string Short button label; "Register" when the language is unknown.
	 */
	function wi_registration_short_button_default( $lang ) {
		$lang = strtolower( substr( (string) $lang, 0, 2 ) );
		$map  = array(
			'de' => 'Anmelden',
			'en' => 'Register',
			'es' => 'Reservar',
			'fr' => "S'inscrire",
			'it' => 'Registrati',
			'nl' => 'Aanmelden',
			'pt' => 'Reservar',
			'pl' => 'Zapisz się',
			'tr' => 'Kayıt ol',
			'ru' => 'Записаться',
			'ja' => '申し込む',
			'ko' => '신청하기',
			'zh' => '报名',
			'hi' => 'रजिस्टर',
			'uk' => 'Записатись',
			'ro' => 'Înscrie-te',
			'bg' => 'Запиши се',
			'el' => 'Εγγραφή',
			'id' => 'Daftar',
			'hr' => 'Prijava',
			'hu' => 'Jelentkezés',
			'nb' => 'Meld på',
			'af' => 'Registreer',
			'ur' => 'رجسٹر',
		);
		return isset( $map[ $lang ] ) ? $map[ $lang ] : 'Register';
	}
}
