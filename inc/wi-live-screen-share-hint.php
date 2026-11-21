<?php
/**
 * Hinweis im Live-Raum: was fehlt in diesem Browser? (Tobias 2026-11-03, Fassung 12.11.2026)
 *
 * Der Kasten ist derselbe Inhalt wie die Pre-Flight-Zeile: Abzeichen mit dem Browser-Namen,
 * die Zeilen, die hier fehlen, die Handlungszeile "Chrome or Edge can do it." und der Knopf
 * "Got it". Kein zweiter Satz, kein Link, keine Adresse (Tobias 12.11.2026): einen fremden
 * Browser mit angemeldetem Konto fernzusteuern geht nicht, und die nackte URL verlangt einen
 * Login. Die anderen Browser-Faelle (iOS, Android, 100ms-App, Stream) gehoeren in dieselbe
 * Meldung, nicht in eigene Hinweise; die frueheren Geraete-Saetze und QR-Codes sind deshalb
 * entfallen.
 *
 * Sichtbarkeit und Merker entscheidet assets/wi-browser-hint.js: dieselbe Kennung aus
 * Browser-Name und Faehigkeiten, dieselbe Liste, dieselbe zweite Sicherung in localStorage.
 * Nur der Host bekommt Markup; Teilnehmer sehen nichts.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_live_screen_share_hint_is_host' ) ) {
	/**
	 * Ist der Betrachter der Host dieses Raums?
	 *
	 * Nutzt bewusst dieselbe Quelle wie der Anbieter-Teil (Daily: wi_daily_is_host_context),
	 * damit Hinweis und Owner-Rechte nie auseinanderlaufen.
	 *
	 * @return bool
	 */
	function wi_live_screen_share_hint_is_host() {
		if ( function_exists( 'wi_daily_is_host_context' ) ) {
			return (bool) wi_daily_is_host_context();
		}
		return is_user_logged_in() && ( current_user_can( 'manage_options' ) || current_user_can( 'edit_published_pages' ) );
	}
}

if ( ! function_exists( 'wi_live_screen_share_hint_assets' ) ) {
	/**
	 * CSS + JS bereitstellen. Eine Quelle fuer beide Orte: inc/wi-browser-hint.php.
	 *
	 * @return void
	 */
	function wi_live_screen_share_hint_assets() {
		if ( ! wi_live_screen_share_hint_is_host() ) {
			return;
		}
		if ( function_exists( 'wi_browser_hint_assets' ) ) {
			wi_browser_hint_assets();
		}
	}
}

if ( ! function_exists( 'wi_live_screen_share_hint_maybe_enqueue' ) ) {
	/**
	 * Fruehester sicherer Punkt: CSS/JS stehen bereit, bevor der Footer druckt.
	 *
	 * Nur im Live-Raum und nur fuer den Host, damit andere Seiten nichts dazuladen.
	 *
	 * @return void
	 */
	function wi_live_screen_share_hint_maybe_enqueue() {
		if ( ! wi_live_screen_share_hint_is_host() ) {
			return;
		}
		$is_room = function_exists( 'wi_request_is_webinar_room_frontend_surface' )
			? wi_request_is_webinar_room_frontend_surface()
			: false;
		if ( ! $is_room ) {
			return;
		}
		wi_live_screen_share_hint_assets();
	}
}
add_action( 'wp_enqueue_scripts', 'wi_live_screen_share_hint_maybe_enqueue', 20 );

if ( ! function_exists( 'wi_live_screen_share_hint_render' ) ) {
	/**
	 * Host-only Hinweis im Raumkasten ausgeben. Teilnehmer bekommen kein Markup.
	 *
	 * @param object|null $webinar_data Webinar-Objekt, fuer den Merker je Webinar.
	 * @return void
	 */
	function wi_live_screen_share_hint_render( $webinar_data = null ) {
		if ( ! wi_live_screen_share_hint_is_host() ) {
			return;
		}

		wi_live_screen_share_hint_assets();

		$webinar_id = ( is_object( $webinar_data ) && ! empty( $webinar_data->id ) ) ? (int) $webinar_data->id : 0;

		// Gesehene Browser-Kennungen dieses Hosts fuer dieses Webinar (Plan §10 Punkt 4c).
		$seen = array();
		if ( function_exists( 'wi_browser_hint_seen_map' ) ) {
			$seen = array_keys( wi_browser_hint_seen_map( 'room', $webinar_id ) );
		}
		?>
		<div id="wi-live-screen-share-hint" class="wi-bh wi-bh--room" role="note"
			data-wi-browser-hint="room"
			data-webinar="<?php echo esc_attr( (string) $webinar_id ); ?>"
			data-wi-seen="<?php echo esc_attr( implode( ',', $seen ) ); ?>"
			hidden>
			<span class="wi-bh__badge"></span>
			<p class="wi-bh__lead"></p>
			<ul class="wi-bh__list"></ul>
			<p class="wi-bh__action"></p>
			<button type="button" class="wi-bh__ok"><?php esc_html_e( 'Got it', 'webinar-ignition' ); ?></button>
		</div>
		<?php
	}
}
