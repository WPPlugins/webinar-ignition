<?php
/**
 * Hinweise im Raum: eine Ebene, die niemand verdecken kann.
 *
 * Warum es das gibt (Tobias, 04.11.2026): Hinweise im Raum verschwanden hinter der
 * WordPress-Admin-Leiste oder hinter der CTA-Leiste, dann konnte sie niemand lesen. Und die
 * Rueckmeldung "CTA ist angekommen" war eine Behauptung: sie stand da, ohne dass ein Teilnehmer
 * sie bestaetigt hatte.
 *
 * Diese Datei macht beides an einer Stelle:
 *  - `#wi-room-notices`: eine feste Ebene unterhalb der oberen Kante, mit einem Z-Index ueber
 *    Admin-Leiste (99999) und CTA-Leiste. Jeder Hinweis liegt darin und ist ganz sichtbar.
 *  - Ein Bestaetigungs-Zaehler fuer die CTA: die Teilnehmerseite meldet einmal je Aufruf, dass
 *    sie den Kasten wirklich gesehen hat. Erst dann darf der Host "ausgeliefert" lesen.
 *
 * @package Webinar_Ignition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_room_notices_is_room_request' ) ) {
	/**
	 * Laeuft dieser Aufruf in einem Live-Raum (Teilnehmer oder Host-Konsole)?
	 *
	 * @return bool
	 */
	function wi_room_notices_is_room_request() {
		if ( function_exists( 'wi_console_is_request' ) && wi_console_is_request() ) {
			return true;
		}
		if ( function_exists( 'wi_request_live_room_intent_active' ) && wi_request_live_room_intent_active() ) {
			return true;
		}
		foreach ( array( 'live', 'wi_state', 'preview', 'replay' ) as $key ) {
			if ( isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				return true;
			}
		}

		return false;
	}
}

if ( ! function_exists( 'wi_room_notices_campaign_id' ) ) {
	/**
	 * Kampagne dieses Aufrufs (0 wenn unbekannt).
	 *
	 * @return int
	 */
	function wi_room_notices_campaign_id() {
		if ( isset( $_GET['wi_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return absint( wp_unslash( $_GET['wi_id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		global $webinar_data;
		if ( is_object( $webinar_data ) && ! empty( $webinar_data->id ) ) {
			return (int) $webinar_data->id;
		}
		if ( isset( $_GET['id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return absint( wp_unslash( $_GET['id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		return 0;
	}
}

if ( ! function_exists( 'wi_room_notices_assets' ) ) {
	/**
	 * Stylesheet und Skript der Hinweis-Ebene bereitstellen.
	 *
	 * @return void
	 */
	function wi_room_notices_assets() {
		if ( ! wi_room_notices_is_room_request() ) {
			return;
		}

		$ver = defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1';
		if ( function_exists( 'wi_fingerprint_asset_version' ) ) {
			$ver = wi_fingerprint_asset_version( 'assets/wi-room-notices.js' );
		}

		wp_enqueue_style(
			'wi-room-notices',
			WEBINARIGNITION_URL . 'assets/wi-room-notices.css',
			array(),
			$ver
		);
		wp_enqueue_script(
			'wi-room-notices',
			WEBINARIGNITION_URL . 'assets/wi-room-notices.js',
			array(),
			$ver,
			true
		);
		wp_localize_script(
			'wi-room-notices',
			'WI_ROOM_NOTICES',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'campaignId' => wi_room_notices_campaign_id(),
				'nonce'      => wp_create_nonce( 'wi_room_notices' ),
				'i18n'       => array(
					'pending'   => __( 'Waiting for the first participant to confirm it arrived.', 'webinar-ignition' ),
					'delivered' => __( 'Arrived: %d participant(s) confirmed it on their screen.', 'webinar-ignition' ),
					'missing'   => __( 'Not confirmed by any participant yet. Either nobody is in the room or the box did not load on their screen.', 'webinar-ignition' ),
					'withdraw'  => __( 'Hide this hint', 'webinar-ignition' ),
				),
			)
		);
	}
}
add_action( 'wp_enqueue_scripts', 'wi_room_notices_assets', 20 );

if ( ! function_exists( 'wi_room_notices_render_layer' ) ) {
	/**
	 * Die Ebene selbst. Steht im Footer, damit sie ueber allem liegt.
	 *
	 * @return void
	 */
	function wi_room_notices_render_layer() {
		if ( ! wi_room_notices_is_room_request() ) {
			return;
		}
		echo '<div id="wi-room-notices" class="wi-room-notices" role="status" aria-live="polite"></div>' . "\n";
	}
}
add_action( 'wp_footer', 'wi_room_notices_render_layer', 2 );

if ( ! function_exists( 'wi_cta_delivered_store' ) ) {
	/**
	 * Einen bestaetigten CTA-Empfang festhalten (je Kampagne, 6 Stunden).
	 *
	 * Gezaehlt wird pro Kampagne, nicht pro Person: der Host will wissen, ob der Kasten
	 * ueberhaupt ankommt. Doppelte Meldungen derselben Seite werden ueber einen kurzen Merker
	 * je Aufruf gebremst.
	 *
	 * @param int $campaign_id Kampagne.
	 * @param int $count       Anzahl neuer Bestaetigungen.
	 * @return void
	 */
	function wi_cta_delivered_store( $campaign_id, $count = 1 ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return;
		}
		$key   = 'wi_cta_delivered_' . $campaign_id;
		$state = get_transient( $key );
		if ( ! is_array( $state ) ) {
			$state = array(
				'count' => 0,
				'last'  => 0,
			);
		}
		$state['count'] = (int) $state['count'] + max( 1, (int) $count );
		$state['last']  = time();
		set_transient( $key, $state, 6 * HOUR_IN_SECONDS );
	}
}

if ( ! function_exists( 'wi_ajax_cta_delivered' ) ) {
	/**
	 * AJAX (Teilnehmer): "der Kasten war auf meinem Bildschirm sichtbar".
	 *
	 * @return void
	 */
	function wi_ajax_cta_delivered() {
		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( $_POST['campaign_id'] ) : 0;
		$nonce       = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'wi_room_notices' ) ) {
			wp_send_json_error( array( 'message' => 'invalid_nonce' ), 403 );
		}
		if ( $campaign_id < 1 ) {
			wp_send_json_error( array( 'message' => 'missing_campaign' ), 400 );
		}
		// Ein Aufruf zaehlt einmal: ein zweiter Klick oder ein Reload derselben Seite soll die
		// Zahl nicht aufblaehen.
		$seen_key = 'wi_cta_delivered_seen_' . $campaign_id . '_' . md5( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'no-ip' );
		if ( get_transient( $seen_key ) ) {
			wp_send_json_success( array( 'counted' => false ) );
		}
		set_transient( $seen_key, 1, 10 * MINUTE_IN_SECONDS );
		wi_cta_delivered_store( $campaign_id, 1 );
		wp_send_json_success( array( 'counted' => true ) );
	}
}
add_action( 'wp_ajax_nopriv_wi_cta_delivered', 'wi_ajax_cta_delivered' );
add_action( 'wp_ajax_wi_cta_delivered', 'wi_ajax_cta_delivered' );

if ( ! function_exists( 'wi_ajax_cta_delivery_status' ) ) {
	/**
	 * AJAX (Host): darf der Host "ausgeliefert" lesen?
	 *
	 * @return void
	 */
	function wi_ajax_cta_delivery_status() {
		if ( ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		$campaign_id = isset( $_GET['campaign_id'] ) ? absint( $_GET['campaign_id'] ) : 0;
		if ( $campaign_id < 1 ) {
			wp_send_json_error( array( 'message' => 'missing_campaign' ), 400 );
		}
		$state = get_transient( 'wi_cta_delivered_' . $campaign_id );
		$count = ( is_array( $state ) && isset( $state['count'] ) ) ? (int) $state['count'] : 0;
		$last  = ( is_array( $state ) && isset( $state['last'] ) ) ? (int) $state['last'] : 0;
		$age   = $last > 0 ? max( 0, time() - $last ) : -1;

		// Drei Zustaende, ehrlich: nichts bestaetigt, bestaetigt, oder bestaetigt aber schon lange
		// her (dann ist der Kasten gerade nicht unterwegs).
		$state_name = 'pending';
		if ( $count > 0 ) {
			$state_name = ( $age >= 0 && $age <= 3 * HOUR_IN_SECONDS ) ? 'delivered' : 'pending';
		}

		wp_send_json_success(
			array(
				'state' => $state_name,
				'count' => $count,
				'last'  => $last,
				'age'   => $age,
			)
		);
	}
}
add_action( 'wp_ajax_wi_cta_delivery_status', 'wi_ajax_cta_delivery_status' );
