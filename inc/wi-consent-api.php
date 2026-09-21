<?php
/**
 * WP Consent API: declare WebinarIgnition as consent-registered and document the cookies WI sets.
 *
 * Declaration/documentation only — this does not gate tracking and changes no behaviour. Without
 * the WP Consent API plugin the registration callback is a no-op (function_exists guard).
 *
 * @package WebinarIgnition
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'wi_consent_api_register_cookies' ) ) {
	/**
	 * Register the participant-facing cookies WebinarIgnition actually sets.
	 *
	 * @return void
	 */
	function wi_consent_api_register_cookies() {
		if ( ! function_exists( 'wp_add_cookie_info' ) ) {
			return;
		}

		$wi_service = __( 'WebinarIgnition', 'webinar-ignition' );

		// Campaign attribution cookie written by the registration-page beacon (funnel stats).
		wp_add_cookie_info(
			'wi_utm_{campaign}',
			$wi_service,
			'statistics',
			__( '30 days', 'webinar-ignition' ),
			__( 'Store campaign attribution (UTM source/medium/campaign) for the visitor.', 'webinar-ignition' )
		);

		// Registration <-> campaign link used on thank-you, room and replay pages.
		wp_add_cookie_info(
			'wi_vl_{campaign}',
			$wi_service,
			'functional',
			__( '1 year', 'webinar-ignition' ),
			__( 'Link the visitor to their webinar registration (thank-you/room/replay).', 'webinar-ignition' ),
			__( 'Webinar ID, lead ID', 'webinar-ignition' )
		);
		wp_add_cookie_info(
			'wi_vl',
			$wi_service,
			'functional',
			__( '30 days', 'webinar-ignition' ),
			__( 'Site-wide last touch: remember the webinar campaign the visitor last opened.', 'webinar-ignition' ),
			__( 'Webinar ID, lead ID', 'webinar-ignition' )
		);

		// Webinar access cookie (participant stays signed in to the room).
		wp_add_cookie_info(
			'wi_wcx_{campaign}',
			$wi_service,
			'functional',
			__( '24 hours', 'webinar-ignition' ),
			__( 'Keep the participant signed in to their webinar room.', 'webinar-ignition' ),
			__( 'Lead ID, webinar ID', 'webinar-ignition' )
		);

		// Site participant session (signed-in participant across WI pages).
		wp_add_cookie_info(
			'wi_psn',
			$wi_service,
			'functional',
			__( '30 days', 'webinar-ignition' ),
			__( 'Keep a participant signed in across WebinarIgnition pages on this site.', 'webinar-ignition' ),
			__( 'Email address, display name', 'webinar-ignition' )
		);

		// Legacy front-end lead tracking cookie (registration, live and replay variants).
		wp_add_cookie_info(
			'we-trk_{campaign}',
			$wi_service,
			'functional',
			__( '30 days', 'webinar-ignition' ),
			__( 'Webinar lead tracking.', 'webinar-ignition' ),
			__( 'Lead ID', 'webinar-ignition' )
		);
	}
}

add_action( 'init', 'wi_consent_api_register_cookies', 20 );
