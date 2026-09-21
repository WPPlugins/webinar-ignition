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
	return wi_plan_slugs_where( static function ( $row ) {
		return ! empty( $row['hms_available'] ) && 0 === (int) $row['hms_seconds'];
	} );
}

/**
 * 100ms enabled with WI watch cap (40 minutes).
 *
 * @return string[]
 */
function wi_license_plan_slugs_100ms_capped_40m() {
	return wi_plan_slugs_where( static function ( $row ) {
		return ! empty( $row['hms_available'] ) && 2400 === (int) $row['hms_seconds'];
	} );
}

/**
 * Essential — 5 minute watch cap.
 *
 * @return string[]
 */
function wi_license_plan_slugs_essential_5m() {
	return wi_plan_slugs_where( static function ( $row ) {
		return ! empty( $row['hms_available'] ) && 300 === (int) $row['hms_seconds'];
	} );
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
	// Aus der Tabelle: 100ms vorhanden UND ohne Deckel.
	$slug = ( null === $slug ) ? wi_plan_slug() : (string) $slug;
	return wi_plan_can( 'hms_available', $slug ) && 0 === wi_plan_value( 'hms_seconds', $slug );
}

/**
 * @param string|null $slug Freemius plan slug; default = active license.
 * @return bool
 */
function wi_license_has_multi_cta( $slug = null ) {
	if ( wi_license_is_freemius_trial() ) {
		return true;
	}
	// Aus der Tabelle: inc/wi-plan-matrix.php, Spalte multi_cta.
	$result = wi_plan_can( 'multi_cta', null === $slug ? wi_plan_slug() : (string) $slug );
	// Filterbar, damit der MCP-/Free-Smoke-Test eine Free/Downgrade-Lizenz erzwingen kann.
	return (bool) apply_filters( 'wi_license_has_multi_cta', $result );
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
	// Aus der Tabelle: Spalte webinar_quota.
	return wi_plan_can( 'webinar_quota', (string) $slug );
}

/**
 * Registrant CSV export in the live console — paid licence only.
 *
 * Deliberately NOT granted during the Freemius trial, unlike every other trial feature:
 * a trial can run a complete webinar, so an open export would let someone collect a full
 * registrant list and cancel before the first payment. Nothing else the trial unlocks changes,
 * and no registrant data is deleted — the export unlocks once the licence is active.
 *
 * @return bool
 */
function wi_license_can_export_leads() {
	// Aus der Tabelle: Spalte export_leads. Der Trial hat dort sein eigenes Nein — er kann ein
	// ganzes Webinar fahren, und ein offener Export liesse jemanden die Liste mitnehmen und
	// vor der ersten Zahlung kuendigen. Essential steht ebenfalls auf Nein (Tobias 23.08.2026).
	return wi_plan_premium_active() && wi_plan_can( 'export_leads' );
}

/**
 * Where a host goes to unlock the export.
 *
 * Straight to checkout, not to the price list. Someone who is in the trial and wants their
 * registrant list has already decided — they do not need to compare plans, they need a
 * button. The trial parameter is deliberately left off: this is a purchase, and buying ends
 * the trial early. That is the honest trade and it suits both sides — they export in the
 * next minute, we get paid sooner.
 *
 * Falls back to the price list when Freemius cannot build a checkout link, so the button is
 * never dead.
 *
 * @return string Empty when Freemius is unavailable.
 */
function wi_license_export_upgrade_url() {
	// Nimmt den guenstigsten Plan, der den Export kann, merkt sich den Rueckweg und notiert,
	// dass diese Wand geklickt wurde. Siehe inc/wi-plan-upgrade.php.
	if ( function_exists( 'wi_plan_upgrade_url' ) ) {
		$url = wi_plan_upgrade_url( 'export_leads' );
		if ( '' !== $url ) {
			return $url;
		}
	}
	if ( ! function_exists( 'webinarignition_fs' ) ) {
		return '';
	}
	$fs = webinarignition_fs();
	if ( is_object( $fs ) && method_exists( $fs, 'pricing_url' ) ) {
		return (string) $fs->pricing_url();
	}
	return '';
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
		'onetimepro',
	);
	$allowed = array(
		'ultimate_powerup_tier1a',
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
 * wp.org Free build only: show the 100ms upsell placeholder instead of settings.
 *
 * @return bool
 */
function wi_tab2_show_100ms_free_placeholder() {
	return function_exists( 'webinarignition_fs' ) && ! webinarignition_fs()->is__premium_only();
}

/**
 * Plans that may use the Daily.co live rooms in admin and live.
 *
 * Same plan gate as 100ms: Daily is a second live-room provider, not a separate plan feature.
 * Which plans that is, is a product decision — change it through the filter, not here.
 *
 * @return bool
 */
function wi_license_includes_daily_admin_ui() {
	$allowed = true;
	if ( function_exists( 'webinarignition_fs' ) && ! webinarignition_fs()->is__premium_only() ) {
		$allowed = false;
	} elseif ( ! function_exists( 'wi_license_includes_100ms_admin_ui' ) || ! wi_license_includes_100ms_admin_ui() ) {
		$allowed = false;
	}
	return (bool) apply_filters( 'wi_license_includes_daily_admin_ui', $allowed );
}

/**
 * Same gate as admin for the live player path.
 *
 * @return bool
 */
function wi_license_includes_daily_live_player() {
	return wi_license_includes_daily_admin_ui();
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
		if ( '100_ms_integration' === $inferred || 'daily_integration' === $inferred ) {
			return $inferred;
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
