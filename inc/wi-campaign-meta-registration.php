<?php
/**
 * Trello #468 — Campaign post-meta registration.
 *
 * The canonical store for campaign settings stays the
 * `webinarignition_campaign_{id}` option (a serialized stdClass written from
 * `inc/callback2.php`). A second hook in `inc/class-webinarignition.php`
 * mirrors every property into `wi_*` post meta on `added_option`/`updated_option`.
 *
 * On hardened hosts (e.g. WordPress.com / WP VIP) any `update_post_meta()` call
 * with an UNREGISTERED meta key runs `wp_filter_nohtml_kses`, which strips HTML
 * from values like `email_notiff_body_*` and corrupts `email_notiff_*_preview`.
 * On installs that enable `WI_WEBINAR_DATA_POST` the read path then comes from
 * the now-empty mirror, which is exactly the saved-but-empty-body symptom.
 *
 * Registering the meta keys with field-aware sanitize callbacks tells these
 * hosts how to handle the content and keeps the mirror identical to the
 * canonical option. The option write itself is untouched.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_campaign_meta_html_body_keys' ) ) {
	/**
	 * Campaign properties that must be stored as HTML (post-grade kses).
	 *
	 * @return string[]
	 */
	function wi_campaign_meta_html_body_keys() {
		$keys = array(
			'email_signup_body',
			'qstn_notification_email_body',
			'ty_calendar_html',
			'ty_cta_html',
			'replay_order_html',
		);
		for ( $i = 1; $i <= 5; $i++ ) {
			$keys[] = 'email_notiff_body_' . $i;
			$keys[] = 'local_notiff_' . $i . '_footer';
		}
		return $keys;
	}
}

if ( ! function_exists( 'wi_campaign_meta_textarea_keys' ) ) {
	/**
	 * Campaign properties stored as multi-line plain text (preview / heading / desc).
	 *
	 * @return string[]
	 */
	function wi_campaign_meta_textarea_keys() {
		$keys = array(
			'email_signup_preview',
			'email_signup_heading',
			'webinar_qa_thankyou',
			'lp_optin_closed',
			'replay_closed',
			'lp_optin_spam',
			'lp_sales_copy',
			'lp_host_info',
			'webinar_info_block_desc',
			'lp_metashare_desc',
			'meta_desc_ty',
			'meta_desc_webinar',
			'meta_desc_replay',
		);
		for ( $i = 1; $i <= 5; $i++ ) {
			$keys[] = 'email_notiff_' . $i . '_preview';
			$keys[] = 'email_notiff_' . $i . '_heading';
		}
		return $keys;
	}
}

if ( ! function_exists( 'wi_campaign_meta_iframe_html_keys' ) ) {
	/**
	 * Campaign properties that may legitimately contain `<iframe>` content
	 * (live CTA HTML, etc.). Must use a sanitizer that allows iframes.
	 *
	 * @return string[]
	 */
	function wi_campaign_meta_iframe_html_keys() {
		return array( 'air_html' );
	}
}

if ( ! function_exists( 'wi_campaign_meta_sanitize_iframe_html' ) ) {
	/**
	 * Sanitize HTML while preserving the iframe attributes used by WI's CTA editor.
	 * Mirrors the allowed_html set already used in `inc/callback.php` (save_air).
	 *
	 * @param string $value Raw HTML.
	 * @return string Sanitized HTML.
	 */
	function wi_campaign_meta_sanitize_iframe_html( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$allowed_html           = wp_kses_allowed_html( 'post' );
		$allowed_html['iframe'] = array(
			'src'             => array(),
			'width'           => array(),
			'height'          => array(),
			'frameborder'     => array(),
			'allowfullscreen' => array(),
			'allow'           => array(),
			'loading'         => array(),
			'title'           => array(),
			'id'              => array(),
			'class'           => array(),
			'style'           => array(),
			'name'            => array(),
			'scrolling'       => array(),
			'sandbox'         => array(),
		);

		return wp_kses( $value, $allowed_html );
	}
}

if ( ! function_exists( 'wi_campaign_meta_auth_callback' ) ) {
	/**
	 * Auth callback for `register_post_meta`. Matches the capability used by
	 * the existing campaign edit AJAX handler (`webinarignition_edit_callback`).
	 *
	 * @return bool
	 */
	function wi_campaign_meta_auth_callback() {
		return current_user_can( 'edit_posts' );
	}
}

if ( ! function_exists( 'wi_register_campaign_post_meta' ) ) {
	/**
	 * Register `wi_*` post meta for the `wi_webinar` post type with field-aware
	 * sanitize callbacks. Without this, hardened hosts apply nohtml_kses by
	 * default and silently empty HTML body and multi-line preview fields when
	 * the option->meta mirror runs.
	 */
	function wi_register_campaign_post_meta() {
		if ( ! function_exists( 'register_post_meta' ) ) {
			return;
		}

		$html_args = array(
			'type'              => 'string',
			'single'            => true,
			'sanitize_callback' => 'wp_kses_post',
			'show_in_rest'      => false,
			'auth_callback'     => 'wi_campaign_meta_auth_callback',
		);

		$textarea_args = array(
			'type'              => 'string',
			'single'            => true,
			'sanitize_callback' => 'sanitize_textarea_field',
			'show_in_rest'      => false,
			'auth_callback'     => 'wi_campaign_meta_auth_callback',
		);

		$iframe_html_args = array(
			'type'              => 'string',
			'single'            => true,
			'sanitize_callback' => 'wi_campaign_meta_sanitize_iframe_html',
			'show_in_rest'      => false,
			'auth_callback'     => 'wi_campaign_meta_auth_callback',
		);

		foreach ( wi_campaign_meta_html_body_keys() as $key ) {
			register_post_meta( 'wi_webinar', 'wi_' . $key, $html_args );
		}
		foreach ( wi_campaign_meta_textarea_keys() as $key ) {
			register_post_meta( 'wi_webinar', 'wi_' . $key, $textarea_args );
		}
		foreach ( wi_campaign_meta_iframe_html_keys() as $key ) {
			register_post_meta( 'wi_webinar', 'wi_' . $key, $iframe_html_args );
		}
	}
}

add_action( 'init', 'wi_register_campaign_post_meta', 25 );
