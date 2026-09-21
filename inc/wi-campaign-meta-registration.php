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

if ( ! function_exists( 'wi_user_can_edit_campaign_admin_code' ) ) {
	/**
	 * Whether the current user may save embed / custom JS/CSS / tracking pixel fields.
	 *
	 * @return bool
	 */
	function wi_user_can_edit_campaign_admin_code() {
		return current_user_can( 'manage_options' );
	}
}

if ( ! function_exists( 'wi_campaign_admin_code_capability_notice_html' ) ) {
	/**
	 * Admin notice: only users with manage_options can edit these fields.
	 *
	 * @return string
	 */
	function wi_campaign_admin_code_capability_notice_html() {
		return '<p class="wi-admin-code-capability-notice" style="margin:0 0 12px;padding:10px 12px;background:#fff8e5;border-left:4px solid #dba617;">'
			. esc_html__( 'Only site administrators can edit or save this code. Other roles can view settings but changes here are ignored on save.', 'webinar-ignition' )
			. '</p>';
	}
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
			'email_signup_sbj',
			'email_signup_preview',
			'email_signup_heading',
			'qstn_notification_email_sbj',
			'webinar_qa_thankyou',
			'lp_optin_closed',
			'replay_closed',
			'lp_optin_spam',
			'lp_sales_copy',
			'lp_host_info',
			'lp_offer_description',
			'webinar_info_block_desc',
			'lp_metashare_desc',
			'meta_desc_ty',
			'meta_desc_webinar',
			'meta_desc_replay',
		);
		for ( $i = 1; $i <= 5; $i++ ) {
			$keys[] = 'email_notiff_' . $i . '_preview';
			$keys[] = 'email_notiff_' . $i . '_heading';
			$keys[] = 'email_notiff_sbj_' . $i;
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

if ( ! function_exists( 'wi_campaign_meta_embed_code_keys' ) ) {
	/**
	 * Video / iframe embed HTML (style + iframe).
	 *
	 * @return string[]
	 */
	function wi_campaign_meta_embed_code_keys() {
		return array(
			'webinar_live_video',
			'lp_cta_video_code',
			'ty_cta_video_code',
			'replay_video',
			'webinar_iframe_source',
		);
	}
}

if ( ! function_exists( 'wi_campaign_meta_custom_script_keys' ) ) {
	/**
	 * Custom JS per participant page (tab6).
	 *
	 * @return string[]
	 */
	function wi_campaign_meta_custom_script_keys() {
		return array(
			'custom_lp_js',
			'custom_ty_js',
			'custom_webinar_js',
			'custom_replay_js',
		);
	}
}

if ( ! function_exists( 'wi_campaign_meta_custom_css_keys' ) ) {
	/**
	 * Custom CSS per participant page (tab6).
	 *
	 * @return string[]
	 */
	function wi_campaign_meta_custom_css_keys() {
		return array(
			'custom_lp_css',
			'custom_ty_css',
			'custom_webinar_css',
			'custom_replay_css',
		);
	}
}

if ( ! function_exists( 'wi_campaign_meta_raw_snippet_keys' ) ) {
	/**
	 * Raw HTML / footer / third-party snippets (admin-only save).
	 *
	 * @return string[]
	 */
	function wi_campaign_meta_raw_snippet_keys() {
		return array(
			'footer_code',
			'footer_code_ty',
			'live_console_footer_code',
			'webinar_qa_custom',
			'paid_button_custom',
			'ar_code',
		);
	}
}

if ( ! function_exists( 'wi_campaign_meta_admin_code_string_keys' ) ) {
	/**
	 * All string campaign keys that require manage_options to save.
	 *
	 * @return string[]
	 */
	function wi_campaign_meta_admin_code_string_keys() {
		return array_merge(
			wi_campaign_meta_embed_code_keys(),
			wi_campaign_meta_custom_script_keys(),
			wi_campaign_meta_custom_css_keys(),
			wi_campaign_meta_raw_snippet_keys()
		);
	}
}

if ( ! function_exists( 'wi_is_campaign_admin_code_field' ) ) {
	/**
	 * @param string $field_id Form field / property name.
	 * @return bool
	 */
	function wi_is_campaign_admin_code_field( $field_id ) {
		static $lookup = null;
		if ( null === $lookup ) {
			$lookup = array_fill_keys( wi_campaign_meta_admin_code_string_keys(), true );
		}
		return isset( $lookup[ (string) $field_id ] );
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

if ( ! function_exists( 'wi_admin_code_user_may_store_raw' ) ) {
	/**
	 * @return bool
	 */
	function wi_admin_code_user_may_store_raw() {
		return current_user_can( 'manage_options' ) && current_user_can( 'unfiltered_html' );
	}
}

if ( ! function_exists( 'wi_sanitize_live_video_embed_code' ) ) {
	/**
	 * Sanitize live embed code (style + iframe) for global/per-webinar streaming settings.
	 *
	 * @param mixed $value Raw embed HTML from admin POST.
	 * @return string
	 */
	function wi_sanitize_live_video_embed_code( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$value = wp_unslash( $value );

		if ( wi_admin_code_user_may_store_raw() ) {
			return $value;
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
		$allowed_html['style'] = array(
			'type' => array(),
		);

		return wp_kses( $value, $allowed_html );
	}
}

if ( ! function_exists( 'wi_sanitize_custom_page_script' ) ) {
	/**
	 * @param mixed $value Raw JS.
	 * @return string
	 */
	function wi_sanitize_custom_page_script( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = wp_unslash( $value );
		return wi_admin_code_user_may_store_raw() ? $value : '';
	}
}

if ( ! function_exists( 'wi_sanitize_custom_page_css' ) ) {
	/**
	 * @param mixed $value Raw CSS.
	 * @return string
	 */
	function wi_sanitize_custom_page_css( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = wp_unslash( $value );
		return wi_admin_code_user_may_store_raw() ? $value : '';
	}
}

if ( ! function_exists( 'wi_sanitize_tracking_pixel_code' ) ) {
	/**
	 * Tracking pixel / script snippets (live room).
	 *
	 * @param mixed $value Raw HTML/JS snippet.
	 * @return string
	 */
	function wi_sanitize_tracking_pixel_code( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$value = wp_unslash( $value );

		if ( wi_admin_code_user_may_store_raw() ) {
			return $value;
		}

		$allowed_html            = wp_kses_allowed_html( 'post' );
		$allowed_html['iframe']  = array(
			'src'    => array(),
			'width'  => array(),
			'height' => array(),
			'style'  => array(),
			'class'  => array(),
			'id'     => array(),
		);
		$allowed_html['img']     = array(
			'src'    => array(),
			'alt'    => array(),
			'width'  => array(),
			'height' => array(),
			'style'  => array(),
			'class'  => array(),
		);
		$allowed_html['script']  = array(
			'src'   => array(),
			'type'  => array(),
			'async' => array(),
			'defer' => array(),
		);
		$allowed_html['noscript'] = array();

		return wp_kses( $value, $allowed_html );
	}
}

if ( ! function_exists( 'wi_sanitize_raw_admin_snippet' ) ) {
	/**
	 * Footer / QA / AR raw HTML snippets.
	 *
	 * @param mixed $value Raw snippet.
	 * @return string
	 */
	function wi_sanitize_raw_admin_snippet( $value ) {
		return wi_sanitize_tracking_pixel_code( $value );
	}
}

if ( ! function_exists( 'wi_sanitize_tracking_tags_array' ) ) {
	/**
	 * @param mixed $tags Posted tracking_tags array.
	 * @return array<int, array<string, string>>
	 */
	function wi_sanitize_tracking_tags_array( $tags ) {
		if ( ! is_array( $tags ) ) {
			return array();
		}

		$clean = array();
		foreach ( $tags as $tag ) {
			if ( ! is_array( $tag ) ) {
				continue;
			}
			$time  = isset( $tag['time'] ) ? sanitize_text_field( wp_unslash( $tag['time'] ) ) : '';
			$name  = isset( $tag['name'] ) ? sanitize_text_field( wp_unslash( $tag['name'] ) ) : '';
			$slug  = isset( $tag['slug'] ) ? sanitize_key( wp_unslash( $tag['slug'] ) ) : '';
			$pixel = isset( $tag['pixel'] ) ? wi_sanitize_tracking_pixel_code( $tag['pixel'] ) : '';

			if ( '' === $time && '' === $name && '' === $pixel ) {
				continue;
			}

			$clean[] = array(
				'time'  => $time,
				'name'  => $name,
				'slug'  => $slug,
				'pixel' => $pixel,
			);
		}

		return array_values( $clean );
	}
}

if ( ! function_exists( 'wi_preserve_campaign_admin_code_fields' ) ) {
	/**
	 * When the user lacks manage_options, keep stored admin-code values from the prior save.
	 *
	 * @param array<string, mixed> $data     Incoming campaign data.
	 * @param object|null          $old_data Previous campaign object.
	 * @return array<string, mixed>
	 */
	function wi_preserve_campaign_admin_code_fields( $data, $old_data ) {
		if ( wi_user_can_edit_campaign_admin_code() || ! is_array( $data ) ) {
			return $data;
		}

		if ( ! is_object( $old_data ) ) {
			foreach ( wi_campaign_meta_admin_code_string_keys() as $wi_key ) {
				unset( $data[ $wi_key ] );
			}
			unset( $data['tracking_tags'] );
			return $data;
		}

		foreach ( wi_campaign_meta_admin_code_string_keys() as $wi_key ) {
			if ( isset( $old_data->$wi_key ) ) {
				$data[ $wi_key ] = $old_data->$wi_key;
			} else {
				unset( $data[ $wi_key ] );
			}
		}

		if ( isset( $old_data->tracking_tags ) ) {
			$data['tracking_tags'] = $old_data->tracking_tags;
		} else {
			unset( $data['tracking_tags'] );
		}

		return $data;
	}
}

if ( ! function_exists( 'wi_apply_campaign_admin_code_fields_save' ) ) {
	/**
	 * Sanitize admin-only code fields on campaign save (manage_options required to change).
	 *
	 * @param array<string, mixed> $data Incoming campaign data (by reference).
	 * @param object|null          $old_data Previous campaign object.
	 */
	function wi_apply_campaign_admin_code_fields_save( &$data, $old_data ) {
		if ( ! wi_user_can_edit_campaign_admin_code() ) {
			$data = wi_preserve_campaign_admin_code_fields( $data, $old_data );
			return;
		}

		foreach ( wi_campaign_meta_embed_code_keys() as $wi_key ) {
			if ( isset( $_POST[ $wi_key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				$data[ $wi_key ] = wi_sanitize_live_video_embed_code( wp_unslash( $_POST[ $wi_key ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			}
		}

		foreach ( wi_campaign_meta_custom_script_keys() as $wi_key ) {
			if ( isset( $_POST[ $wi_key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				$data[ $wi_key ] = wi_sanitize_custom_page_script( wp_unslash( $_POST[ $wi_key ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			}
		}

		foreach ( wi_campaign_meta_custom_css_keys() as $wi_key ) {
			if ( isset( $_POST[ $wi_key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				$data[ $wi_key ] = wi_sanitize_custom_page_css( wp_unslash( $_POST[ $wi_key ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			}
		}

		foreach ( wi_campaign_meta_raw_snippet_keys() as $wi_key ) {
			if ( isset( $_POST[ $wi_key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				$data[ $wi_key ] = wi_sanitize_raw_admin_snippet( wp_unslash( $_POST[ $wi_key ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			}
		}

		if ( isset( $_POST['tracking_tags'] ) && is_array( $_POST['tracking_tags'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$data['tracking_tags'] = wi_sanitize_tracking_tags_array( wp_unslash( $_POST['tracking_tags'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		} elseif ( is_object( $old_data ) && isset( $old_data->tracking_tags ) ) {
			$data['tracking_tags'] = $old_data->tracking_tags;
		}
	}
}

if ( ! function_exists( 'wi_campaign_meta_auth_callback' ) ) {
	/**
	 * Auth callback for standard campaign meta (edit_posts).
	 *
	 * @return bool
	 */
	function wi_campaign_meta_auth_callback() {
		return current_user_can( 'edit_posts' );
	}
}

if ( ! function_exists( 'wi_campaign_meta_admin_code_auth_callback' ) ) {
	/**
	 * Auth callback for admin-only code meta keys.
	 *
	 * @return bool
	 */
	function wi_campaign_meta_admin_code_auth_callback() {
		return wi_user_can_edit_campaign_admin_code();
	}
}

if ( ! function_exists( 'wi_register_campaign_post_meta' ) ) {
	/**
	 * Register `wi_*` post meta for the `wi_webinar` post type with field-aware
	 * sanitize callbacks.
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

		$admin_auth = 'wi_campaign_meta_admin_code_auth_callback';

		$embed_args = array(
			'type'              => 'string',
			'single'            => true,
			'sanitize_callback' => 'wi_sanitize_live_video_embed_code',
			'show_in_rest'      => false,
			'auth_callback'     => $admin_auth,
		);

		$script_args = array(
			'type'              => 'string',
			'single'            => true,
			'sanitize_callback' => 'wi_sanitize_custom_page_script',
			'show_in_rest'      => false,
			'auth_callback'     => $admin_auth,
		);

		$css_args = array(
			'type'              => 'string',
			'single'            => true,
			'sanitize_callback' => 'wi_sanitize_custom_page_css',
			'show_in_rest'      => false,
			'auth_callback'     => $admin_auth,
		);

		$snippet_args = array(
			'type'              => 'string',
			'single'            => true,
			'sanitize_callback' => 'wi_sanitize_raw_admin_snippet',
			'show_in_rest'      => false,
			'auth_callback'     => $admin_auth,
		);

		$tracking_tags_args = array(
			'type'              => 'array',
			'single'            => true,
			'sanitize_callback' => 'wi_sanitize_tracking_tags_array',
			'show_in_rest'      => false,
			'auth_callback'     => $admin_auth,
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
		foreach ( wi_campaign_meta_embed_code_keys() as $key ) {
			register_post_meta( 'wi_webinar', 'wi_' . $key, $embed_args );
		}
		foreach ( wi_campaign_meta_custom_script_keys() as $key ) {
			register_post_meta( 'wi_webinar', 'wi_' . $key, $script_args );
		}
		foreach ( wi_campaign_meta_custom_css_keys() as $key ) {
			register_post_meta( 'wi_webinar', 'wi_' . $key, $css_args );
		}
		foreach ( wi_campaign_meta_raw_snippet_keys() as $key ) {
			register_post_meta( 'wi_webinar', 'wi_' . $key, $snippet_args );
		}
		register_post_meta( 'wi_webinar', 'wi_tracking_tags', $tracking_tags_args );
	}
}

add_action( 'init', 'wi_register_campaign_post_meta', 25 );
