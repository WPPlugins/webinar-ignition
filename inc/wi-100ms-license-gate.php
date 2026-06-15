<?php
/**
 * 100ms feature availability by Freemius plan (always shipped; not stripped from wp.org free zip).
 *
 * Plan slugs and caps: docs/wi-license-plan-matrix.md
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Raw Freemius plan slug when premium SDK is active; empty for free / wp.org build.
 *
 * @return string
 */
function wi_100ms_freemius_plan_slug() {
	if ( ! function_exists( 'webinarignition_fs' ) || ! webinarignition_fs()->is__premium_only() ) {
		return '';
	}
	if ( ! class_exists( 'WebinarignitionLicense' ) ) {
		return '';
	}
	$level = WebinarignitionLicense::webinarignition_get_license_level();
	if ( ! is_object( $level ) ) {
		return '';
	}
	if ( ! empty( $level->name ) ) {
		return (string) $level->name;
	}
	if ( ! empty( $level->slug ) && 'free' !== $level->slug ) {
		return (string) $level->slug;
	}
	return '';
}


/**
 * Freemius premium trial — product matrix: same as ULTIMATE Unlimited Plus (tier3a).
 *
 * @return bool
 */
function wi_license_is_freemius_trial() {
	if ( ! function_exists( 'webinarignition_fs' ) || ! webinarignition_fs()->is__premium_only() ) {
		return false;
	}
	if ( webinarignition_fs()->is_trial() ) {
		return true;
	}
	if ( class_exists( 'WebinarignitionLicense' ) ) {
		$level = WebinarignitionLicense::webinarignition_get_license_level();
		return is_object( $level ) && ! empty( $level->is_trial );
	}
	return false;
}

/**
 * Product matrix: unlimited 100ms usage (Plus + Plus VIP).
 *
 * @return string[]
 */
function wi_license_plan_slugs_unlimited_100ms() {
	return array( 'ultimate_powerup_tier3a', 'ultimate_powerup_tier4a' );
}

/**
 * 100ms enabled with WI watch cap (40 minutes).
 *
 * @return string[]
 */
function wi_license_plan_slugs_100ms_capped_40m() {
	return array( 'ultimate_powerup_tier2a', 'ultimate_powerup' );
}

/**
 * Essential — 5 minute watch cap.
 *
 * @return string[]
 */
function wi_license_plan_slugs_essential_5m() {
	return array( 'ultimate_powerup_tier1a' );
}

/**
 * Multi-CTA and similar features for Unlimited family (not Essential).
 *
 * @return string[]
 */
function wi_license_plan_slugs_multi_cta() {
	return array_merge( wi_license_plan_slugs_unlimited_100ms(), wi_license_plan_slugs_100ms_capped_40m() );
}

/**
 * @param string|null $slug Freemius plan slug; default = active license.
 * @return bool
 */
function wi_license_has_unlimited_100ms( $slug = null ) {
	if ( wi_license_is_freemius_trial() ) {
		return true;
	}
	if ( null === $slug ) {
		$slug = wi_100ms_freemius_plan_slug();
	}
	return '' !== (string) $slug && in_array( (string) $slug, wi_license_plan_slugs_unlimited_100ms(), true );
}

/**
 * @param string|null $slug Freemius plan slug; default = active license.
 * @return bool
 */
function wi_license_has_multi_cta( $slug = null ) {
	if ( wi_license_is_freemius_trial() ) {
		return true;
	}
	if ( null === $slug ) {
		$slug = wi_100ms_freemius_plan_slug();
	}
	return '' !== (string) $slug && in_array( (string) $slug, wi_license_plan_slugs_multi_cta(), true );
}

/**
 * No free-tier webinar count cap (2a / unlimited / plus / VIP).
 *
 * @param string|null $slug License level name slug.
 * @return bool
 */
function wi_license_has_unlimited_webinar_quota( $slug = null ) {
	if ( wi_license_is_freemius_trial() ) {
		return true;
	}
	if ( null === $slug ) {
		$slug = wi_100ms_freemius_plan_slug();
	}
	$slug = (string) $slug;
	if ( '' === $slug ) {
		return false;
	}
	return in_array( $slug, wi_license_plan_slugs_multi_cta(), true );
}


/**
 * Plans that may use 100ms in admin and live (limited or unlimited usage).
 *
 * @return bool
 */
function wi_license_includes_100ms_admin_ui() {
	if ( wi_license_is_freemius_trial() ) {
		return true;
	}
	if ( ! function_exists( 'webinarignition_fs' ) || ! webinarignition_fs()->is__premium_only() ) {
		return false;
	}
	$deny = array(
		'ultimate_powerup_tier1a',
		'onetimepro',
	);
	$allowed = array(
		'ultimate_powerup_tier2a',
		'ultimate_powerup',
		'ultimate_powerup_tier3a',
		'ultimate_powerup_tier4a',
	);
	$slug = wi_100ms_freemius_plan_slug();
	if ( '' !== $slug ) {
		if ( in_array( $slug, $deny, true ) ) {
			return false;
		}
		if ( in_array( $slug, $allowed, true ) ) {
			return true;
		}
	}
	// Legacy WI.com table (no Freemius plan name): allow premium rows except denied slugs.
	if ( class_exists( 'WebinarignitionLicense' ) ) {
		$level = WebinarignitionLicense::webinarignition_get_license_level();
		if ( is_object( $level ) && ! empty( $level->is_premium ) && 'free' !== ( $level->switch ?? 'free' ) ) {
			$legacy = (string) ( $level->slug ?? '' );
			if ( '' !== $legacy && ! in_array( $legacy, $deny, true ) ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * Same gate as admin for live player path (100ms RoomKit).
 *
 * @return bool
 */
function wi_license_includes_100ms_live_player() {
	return wi_license_includes_100ms_admin_ui();
}

/**
 * Unlimited Plus / Plus VIP (product messaging; reserved for future caps).
 *
 * @return bool
 */
function wi_license_includes_100ms_unlimited_usage() {
	if ( ! wi_license_includes_100ms_admin_ui() ) {
		return false;
	}
	return wi_license_has_unlimited_100ms();
}

/**
 * Hidden Integration tab value for admin: never offer 100ms tab selection without license.
 *
 * @param object|null $webinar_data Campaign option object.
 * @return string embeded_video|100_ms_integration
 */
function wi_get_video_integration_for_admin_tab( $webinar_data ) {
	if ( is_object( $webinar_data ) && function_exists( 'wi_infer_current_webinar_streaming_type' ) ) {
		$inferred = wi_infer_current_webinar_streaming_type( $webinar_data );
		if ( '100_ms_integration' === $inferred ) {
			return '100_ms_integration';
		}
	}
	if ( ! wi_license_includes_100ms_admin_ui() ) {
		return 'embeded_video';
	}
	if ( function_exists( 'wi_get_effective_video_integration_for_display' ) ) {
		$eff = wi_get_effective_video_integration_for_display( $webinar_data );
		return '' !== $eff ? $eff : 'embeded_video';
	}
	$mode = is_object( $webinar_data ) && isset( $webinar_data->video_integration )
		? trim( (string) $webinar_data->video_integration )
		: '';
	if ( 'video_sdk' === $mode ) {
		return '100_ms_integration';
	}
	return '' !== $mode ? $mode : 'embeded_video';
}

/**
 * Align YouTube vs iframe radio with what the live room will use when DB toggle contradicts content.
 *
 * @param object|null $webinar_data Campaign object.
 * @return string youtube|iframe
 */
function wi_resolve_webinar_video_type_toggle_for_display( $webinar_data ) {
	if ( ! is_object( $webinar_data ) ) {
		return 'youtube';
	}
	$toggle = isset( $webinar_data->webinar_video_type_toggle ) ? trim( (string) $webinar_data->webinar_video_type_toggle ) : 'youtube';
	$yt     = isset( $webinar_data->webinar_youtube_url ) ? trim( (string) $webinar_data->webinar_youtube_url ) : '';
	$emb    = isset( $webinar_data->webinar_live_video ) ? trim( (string) $webinar_data->webinar_live_video ) : '';

	$yt_nonempty   = '' !== $yt;
	$emb_nonempty  = '' !== $emb;

	// DB said YouTube but there is no URL while embed has content (common hybridlearnsystem case).
	if ( 'youtube' === $toggle && $emb_nonempty && ! $yt_nonempty ) {
		return 'iframe';
	}
	if ( 'iframe' === $toggle && ! $emb_nonempty && $yt_nonempty ) {
		return 'youtube';
	}
	return '' !== $toggle ? $toggle : ( $emb_nonempty ? 'iframe' : 'youtube' );
}
