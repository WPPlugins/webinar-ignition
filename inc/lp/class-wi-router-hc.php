<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * P18 — HC funnel router (standalone TY/Live/Replay shell).
 */

if ( ! function_exists( 'wi_router_hc_try_render_confirmed_ty' ) ) {
	/**
	 * Render HC thank-you funnel for ?confirmed / ?thankyou + lid on campaign-linked pages.
	 *
	 * @param object $webinar_data Campaign row.
	 * @param int    $campaign_id  Campaign id.
	 * @param string $template     Theme template path passed through template_include / filter.
	 * @return array{handled:bool,template:string} handled=true when router consumed the request.
	 */
	function wi_router_hc_try_render_confirmed_ty( $webinar_data, $campaign_id, $template ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 || ! is_object( $webinar_data ) ) {
			return array(
				'handled'  => false,
				'template' => (string) $template,
			);
		}
		// HC off for this campaign: hand the request back so the GB/theme pipeline renders it.
		if ( function_exists( 'wi_hc_legacy_blocked' ) && wi_hc_legacy_blocked( $campaign_id ) ) {
			return array(
				'handled'  => false,
				'template' => (string) $template,
			);
		}
		if ( ! function_exists( 'wi_is_hc' ) || ! wi_is_hc( $campaign_id ) ) {
			return array(
				'handled'  => false,
				'template' => (string) $template,
			);
		}
		if ( ! function_exists( 'wi_ty_is_confirmed_request' ) || ! wi_ty_is_confirmed_request() ) {
			return array(
				'handled'  => false,
				'template' => (string) $template,
			);
		}
		if ( ! function_exists( 'webinarignition_display_thank_you_page' ) ) {
			return array(
				'handled'  => false,
				'template' => (string) $template,
			);
		}

		set_query_var( 'webinarignition_page', 'thank_you' );
		set_query_var( 'webinar_data', $webinar_data );
		set_query_var( 'webinar_id', $campaign_id );
		set_query_var( 'wi_webinar_id', $campaign_id );

		$_wi_hc_ty = webinarignition_display_thank_you_page( $webinar_data, $campaign_id );
		if ( true === $_wi_hc_ty ) {
			return array(
				'handled'  => true,
				'template' => (string) $template,
			);
		}
		if ( function_exists( 'webinarignition_wi_template_sentinel_path' ) ) {
			return array(
				'handled'  => true,
				'template' => webinarignition_wi_template_sentinel_path(),
			);
		}

		return array(
			'handled'  => true,
			'template' => (string) $template,
		);
	}
}

if ( ! function_exists( 'wi_router_hc_should_use_standalone_lp' ) ) {
	function wi_router_hc_should_use_standalone_lp( $webinar_id, $webinar_data, $is_thank_you_page, $lp_is_ty, $tmpl_post_mode ) {
		if ( ! function_exists( 'wi_campaign_uses_hc_bootstrap' ) || ! wi_campaign_uses_hc_bootstrap( (int) $webinar_id ) ) {
			return false;
		}
		// HC off for this campaign: no standalone legacy LP shell.
		if ( function_exists( 'wi_hc_legacy_blocked' ) && wi_hc_legacy_blocked( (int) $webinar_id ) ) {
			return false;
		}
		if ( $lp_is_ty || ! function_exists( 'webinarignition_display_registration_page' ) ) {
			return false;
		}
		$force_legacy = (
			'legacy' === (string) $tmpl_post_mode
			&& (int) $webinar_id > 0
			&& 'yes' !== (string) $is_thank_you_page
			&& ( empty( $webinar_data->fe_template ) || 'lp' !== $webinar_data->fe_template )
		);
		return (
			(
				! empty( $webinar_data->fe_template )
				&& 'lp' === $webinar_data->fe_template
				&& 'legacy' === (string) $tmpl_post_mode
			)
			|| $force_legacy
		);
	}
}

if ( ! function_exists( 'wi_router_hc_render_standalone_lp' ) ) {
	function wi_router_hc_render_standalone_lp( $webinar_data, $webinar_id ) {
		set_query_var( 'webinarignition_page', 'registration' );
		add_filter( 'show_admin_bar', '__return_false' );
		add_action(
			'wp_head',
			static function () use ( $webinar_data ) {
				if ( empty( $webinar_data->wp_head_footer ) || 'enabled' !== $webinar_data->wp_head_footer ) {
					global $wp_styles;
					if ( $wp_styles instanceof WP_Styles ) {
						foreach ( array_keys( $wp_styles->registered ) as $_h ) {
							if ( 0 !== strpos( $_h, 'webinarignition' ) ) {
								wp_dequeue_style( $_h );
								wp_deregister_style( $_h );
							}
						}
					}
				}
				$_lp_styles = array(
					'webinarignition_bootstrap',
					'webinarignition_foundation',
					'webinarignition_intlTelInput',
					'webinarignition_main',
					'webinarignition_font-awesome',
					'webinarignition_css_utils',
					'webinarignition_ss',
				);
				// #TEMPO-BEDINGT (2026-09-10): this standalone LP force-enqueues the WI stylesheets;
				// intl-tel-input's CSS (18.9 KB) only belongs here when the registration form
				// renders the `.wi_phone_number` field. Missing helper = load (fail-open).
				if ( function_exists( 'wi_registration_requires_phone_field' ) && ! wi_registration_requires_phone_field( $webinar_data ) ) {
					$_lp_styles = array_diff( $_lp_styles, array( 'webinarignition_intlTelInput' ) );
				}
				foreach ( $_lp_styles as $_lp_h ) {
					if ( wp_style_is( $_lp_h, 'registered' ) ) {
						wp_enqueue_style( $_lp_h );
					}
				}
			},
			2
		);
		add_action(
			'wp_print_footer_scripts',
			static function () {
				global $wp_scripts;
				if ( ! ( $wp_scripts instanceof WP_Scripts ) ) {
					return;
				}
				$keep = array(
					'jquery', 'jquery-core', 'jquery-migrate',
					'wp-polyfill', 'wp-hooks', 'wp-i18n',
					'moment', 'underscore', 'backbone',
					// wi_registrant_tz_js (a WI script) declares these WordPress-core jQuery UI
					// handles as its own dependency — stripping them here silently breaks the
					// dependency chain up to webinarignition_registration_js (the submit button).
					// wp-a11y itself depends on wp-dom-ready + wp-i18n, so that has to stay too.
					'jquery-ui-autocomplete', 'jquery-ui-menu', 'jquery-ui-core', 'jquery-ui-position', 'wp-a11y', 'wp-dom-ready',
				);
				foreach ( array_keys( $wp_scripts->registered ) as $_fh ) {
					if ( in_array( $_fh, $keep, true ) ) {
						continue;
					}
					if ( 0 === strpos( $_fh, 'webinarignition' ) || 0 === strpos( $_fh, 'wi_' ) ) {
						continue;
					}
					wp_dequeue_script( $_fh );
					wp_deregister_script( $_fh );
				}
			},
			1
		);
		webinarignition_display_registration_page( $webinar_data, $webinar_id );
		webinarignition_wi_mark_standalone_full_html_emitted();
	}
}

if ( ! function_exists( 'wi_router_hc_try_standalone_lp' ) ) {
	function wi_router_hc_try_standalone_lp( $template, $webinar_data, $webinar_id, $is_thank_you_page, $lp_is_ty, $tmpl_post_mode ) {
		if ( ! wi_router_hc_should_use_standalone_lp( $webinar_id, $webinar_data, $is_thank_you_page, $lp_is_ty, $tmpl_post_mode ) ) {
			return array( 'handled' => false, 'template' => $template );
		}
		wi_router_hc_render_standalone_lp( $webinar_data, $webinar_id );
		WebinarignitionManager::webinarignition_restore_locale( $webinar_data );
		return array(
			'handled'  => true,
			'template' => webinarignition_wi_template_sentinel_path(),
		);
	}
}
