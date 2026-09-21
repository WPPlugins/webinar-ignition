<?php
/**
 * Opt-in momentum: first-success ask gate + one milestone skip-recovery (#A1071).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_optin_momentum_enabled' ) ) {
	/**
	 * Feature flag (default on). Kill-switch: wp option update wi_optin_momentum 0
	 *
	 * @return bool
	 */
	function wi_optin_momentum_enabled() {
		$enabled = ( '0' !== (string) get_option( 'wi_optin_momentum', '1' ) );
		return (bool) apply_filters( 'wi_optin_momentum_enabled', $enabled );
	}
}

if ( ! function_exists( 'wi_optin_momentum_campaign_count' ) ) {
	/**
	 * Number of WI campaigns in the main table (cached per request).
	 *
	 * @return int
	 */
	function wi_optin_momentum_campaign_count() {
		static $count = null;
		if ( null !== $count ) {
			return $count;
		}
		global $wpdb;
		$table = $wpdb->prefix . 'webinarignition';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$found = $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		$count = absint( $found );
		return $count;
	}
}

if ( ! function_exists( 'wi_optin_momentum_lead_count' ) ) {
	/**
	 * Rough site-wide lead count for milestone recovery (cached per request).
	 *
	 * @return int
	 */
	function wi_optin_momentum_lead_count() {
		static $count = null;
		if ( null !== $count ) {
			return $count;
		}
		global $wpdb;
		$total = 0;
		foreach ( array( 'webinarignition_leads', 'webinarignition_leads_evergreen' ) as $suffix ) {
			$table = $wpdb->prefix . $suffix;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
			if ( $table !== $exists ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$total += absint( $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) );
		}
		$count = $total;
		return $count;
	}
}

if ( ! function_exists( 'wi_optin_has_first_success' ) ) {
	/**
	 * First success = at least one webinar campaign exists.
	 *
	 * @return bool
	 */
	function wi_optin_has_first_success() {
		$has = wi_optin_momentum_campaign_count() >= 1;
		return (bool) apply_filters( 'wi_optin_has_first_success', $has );
	}
}

if ( ! function_exists( 'wi_optin_momentum_is_skipped' ) ) {
	/**
	 * @return bool
	 */
	function wi_optin_momentum_is_skipped() {
		return (bool) get_option( 'wi_optin_momentum_skipped', false );
	}
}

if ( ! function_exists( 'wi_optin_momentum_mark_skipped' ) ) {
	/**
	 * Record a soft skip (pending dismiss or Freemius skip). Enables one recovery later.
	 *
	 * @return void
	 */
	function wi_optin_momentum_mark_skipped() {
		if ( ! wi_optin_momentum_enabled() ) {
			return;
		}
		update_option( 'wi_optin_momentum_skipped', 1, false );
		wi_optin_momentum_maybe_arm_recovery();
	}
}

if ( ! function_exists( 'wi_optin_momentum_recovery_used' ) ) {
	/**
	 * @return bool
	 */
	function wi_optin_momentum_recovery_used() {
		return (bool) get_option( 'wi_optin_momentum_recovery_used', false );
	}
}

if ( ! function_exists( 'wi_optin_momentum_recovery_armed' ) ) {
	/**
	 * @return bool
	 */
	function wi_optin_momentum_recovery_armed() {
		return (bool) get_option( 'wi_optin_momentum_recovery_armed', false );
	}
}

if ( ! function_exists( 'wi_optin_momentum_milestone_hit' ) ) {
	/**
	 * Milestone for the single recovery ask: 10+ leads or 2+ campaigns.
	 *
	 * @return bool
	 */
	function wi_optin_momentum_milestone_hit() {
		$hit = ( wi_optin_momentum_lead_count() >= 10 ) || ( wi_optin_momentum_campaign_count() >= 2 );
		return (bool) apply_filters( 'wi_optin_momentum_milestone_hit', $hit );
	}
}

if ( ! function_exists( 'wi_optin_momentum_maybe_arm_recovery' ) ) {
	/**
	 * Arm the one-time recovery when skipped + milestone + not yet used.
	 *
	 * @return void
	 */
	function wi_optin_momentum_maybe_arm_recovery() {
		if ( ! wi_optin_momentum_enabled() ) {
			return;
		}
		if ( wi_optin_momentum_recovery_used() || wi_optin_momentum_recovery_armed() ) {
			return;
		}
		if ( ! wi_optin_momentum_is_skipped() ) {
			return;
		}
		if ( ! wi_optin_momentum_milestone_hit() ) {
			return;
		}
		update_option( 'wi_optin_momentum_recovery_armed', 1, false );
	}
}

if ( ! function_exists( 'wi_optin_momentum_consume_recovery' ) ) {
	/**
	 * Mark recovery as used after it was shown once.
	 *
	 * @return void
	 */
	function wi_optin_momentum_consume_recovery() {
		if ( ! wi_optin_momentum_recovery_armed() ) {
			return;
		}
		delete_option( 'wi_optin_momentum_recovery_armed' );
		update_option( 'wi_optin_momentum_recovery_used', 1, false );
	}
}

if ( ! function_exists( 'wi_optin_should_show_primary_ask' ) ) {
	/**
	 * Whether the dashboard Opt-in success card may render.
	 *
	 * Gate: first success, unless recovery is armed (one soft re-ask after skip),
	 * or sandbox email capture needs the field, or pending banner is active.
	 *
	 * @return bool
	 */
	function wi_optin_should_show_primary_ask() {
		if ( ! wi_optin_momentum_enabled() ) {
			return true;
		}

		// Pending confirmation banner path stays available (trust / resend).
		if ( function_exists( 'wi_optin_pending_ui_should_show_banner' ) && wi_optin_pending_ui_should_show_banner() ) {
			return true;
		}

		// Sandbox / dead-mail capture must not wait for first webinar.
		if ( function_exists( 'wi_optin_needs_capture' ) && wi_optin_needs_capture() ) {
			return true;
		}

		// Registered without tracking consent is opted out for good: the email already
		// lives in Groundhogg, only the tracking flag is missing — never ask again.
		if ( function_exists( 'webinarignition_fs' ) ) {
			$fs = webinarignition_fs();
			if ( is_object( $fs ) && method_exists( $fs, 'is_registered' ) && method_exists( $fs, 'is_tracking_allowed' )
				&& (bool) $fs->is_registered() && ! (bool) $fs->is_tracking_allowed() ) {
				return false;
			}
		}

		if ( wi_optin_momentum_recovery_armed() ) {
			return true;
		}

		// After an explicit skip the inline card stays quiet until the recovery arms;
		// once armed, the recovery branch above already returns true.
		if ( wi_optin_momentum_is_skipped() && ! wi_optin_momentum_recovery_armed() ) {
			return false;
		}

		return wi_optin_has_first_success();
	}
}

if ( ! function_exists( 'wi_optin_momentum_on_dashboard' ) ) {
	/**
	 * Arm recovery when dashboard loads (milestone may have been reached after skip).
	 *
	 * @return void
	 */
	function wi_optin_momentum_on_dashboard() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( empty( $_GET['page'] ) || 'webinarignition-dashboard' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return;
		}
		wi_optin_momentum_maybe_arm_recovery();
	}
	add_action( 'admin_init', 'wi_optin_momentum_on_dashboard', 6 );
}
