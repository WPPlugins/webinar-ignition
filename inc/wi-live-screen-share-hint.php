<?php
/**
 * Host-Hinweis "Bildschirm teilen" im Live-Raum (Tobias 2026-11-03).
 *
 * Warum es das gibt: Der Host (Michael) will vom Tablet aus seinen Bildschirm zeigen. Die
 * Teilen-Funktion selbst gehoert dem Anbieter (Daily, 100ms) und ist dort vorhanden; gefehlt
 * hat der Weg dorthin und eine ehrliche Antwort, wenn das Geraet es gar nicht kann.
 *
 * Gemessen am 03.11.2026 im Daily-Raum von Kampagne 426 als Admin-Vorschau:
 *   - Desktop-Chrome: Knopf "Teilen" steht in der unteren Leiste (Owner-Token, iframe mit
 *     allow="... display-capture ...").
 *   - ChromeOS-Kennung: derselbe Knopf.
 *   - Android-Tablet-Kennung: kein Teilen-Knopf, weil Chrome auf Android kein
 *     getDisplayMedia hat. Dort hilft kein Plugin, sondern nur ein anderes Geraet.
 *
 * Markup und Texte kommen aus assets/wi-live-screen-share-hint.{css,js}: ein Inline-Script
 * wurde auf der Kundenseite von einem Optimierer escaped ("&&" kam als "&amp;&amp;" an) und
 * brach ab, der Hinweis blieb leer (gemessen 03.11.2026).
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
	 * CSS + JS bereitstellen und die Texte mitgeben.
	 *
	 * @return void
	 */
	function wi_live_screen_share_hint_assets() {
		if ( ! wi_live_screen_share_hint_is_host() ) {
			return;
		}
		$ver = defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1';
		// Die beiden Dateien aendern sich unabhaengig vom Plugin-Update (chirurgische Patches auf
		// Kundenseiten). Deshalb die Dateizeit als Version, sonst liefert der Cache die alte Datei:
		// gemessen 03.11.2026 auf der Kundenseite, dort lief trotz Upload noch das alte Script.
		$ver_js  = $ver;
		$ver_css = $ver;
		if ( defined( 'WEBINARIGNITION_PATH' ) ) {
			$path_js = WEBINARIGNITION_PATH . 'assets/wi-live-screen-share-hint.js';
			$path_css = WEBINARIGNITION_PATH . 'assets/wi-live-screen-share-hint.css';
			if ( is_readable( $path_js ) ) {
				$ver_js = (string) filemtime( $path_js );
			}
			if ( is_readable( $path_css ) ) {
				$ver_css = (string) filemtime( $path_css );
			}
		}

		wp_enqueue_style(
			'wi-live-screen-share-hint',
			WEBINARIGNITION_URL . 'assets/wi-live-screen-share-hint.css',
			array(),
			$ver_css
		);
		// QR-Codes direkt im Raum (Tobias 2026-11-03): der Host soll nicht erst ins Backend
		// geschickt werden. Der Code steht im selben Vendor, den der Admin-Reiter nutzt.
		$ver_qr = $ver;
		if ( function_exists( 'wi_asset_version' ) ) {
			$ver_qr = wi_asset_version( 'assets/vendor/qrcode-generator/qrcode.js' );
		}
		wp_enqueue_script(
			'wi-qrcode-generator',
			WEBINARIGNITION_URL . 'assets/vendor/qrcode-generator/qrcode.js',
			array(),
			$ver_qr,
			true
		);
		// Die Browser-Erkennung laeuft zuerst (Tobias 2026-11-10): der Kasten unten links sagt
		// seit heute auch, ob dieser Browser beim Teilen ueberhaupt Ton mitschicken kann.
		$hint_deps = array( 'wi-qrcode-generator' );
		if ( function_exists( 'wi_browser_hint_assets' ) ) {
			wi_browser_hint_assets();
			$hint_deps[] = 'wi-browser-hint';
		}
		wp_enqueue_script(
			'wi-live-screen-share-hint',
			WEBINARIGNITION_URL . 'assets/wi-live-screen-share-hint.js',
			$hint_deps,
			$ver_js,
			true
		);
		wp_localize_script(
			'wi-live-screen-share-hint',
			'wiScreenShareHintI18n',
			array(
				// Texte je Anbieter (computer, stream, app) und je Geraet (ios, appOld, appUnknown).
				// "app" und "appUnknown" sind absichtlich gleich: ohne Versionsauskunft gilt der
				// freundliche App-Satz, nie eine erfundene Version.
				'computer'      => __( 'This browser cannot share the screen. Share from a laptop or desktop computer; the room stays exactly as it is.', 'webinar-ignition' ),
				'app'           => __( 'This browser cannot share the screen. The 100ms app can, from Android 14 on: install it, scan the room code and tap “Share” in the app.', 'webinar-ignition' ),
				'appOld'        => __( 'This browser cannot share the screen, and your Android is older than 14: the capture ends as soon as you switch to another app. Use a device with Android 14 or newer, or a computer. You do not need the app for that.', 'webinar-ignition' ),
				'appUnknown'    => __( 'This browser cannot share the screen. The 100ms app can, from Android 14 on: install it, scan the room code and tap “Share” in the app.', 'webinar-ignition' ),
				'ios'           => __( 'This browser cannot share the screen. From iOS 27 on, Safari shares the screen directly. On an older iPhone or iPad, mirror the device to a computer and share that window.', 'webinar-ignition' ),
				'stream'        => __( 'This browser cannot share the screen. A live stream on YouTube needs an encoder on a computer that sends the stream key.', 'webinar-ignition' ),
				'labelComputer' => __( 'Open the room settings', 'webinar-ignition' ),
				'labelApp'      => __( 'Open the 100ms settings', 'webinar-ignition' ),
				'labelStream'   => __( 'Open the streaming settings', 'webinar-ignition' ),
			)
		);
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
	 * @param object|null $webinar_data Webinar-Objekt (nur fuer den Merker je Webinar).
	 * @return void
	 */
	function wi_live_screen_share_hint_render( $webinar_data = null ) {
		if ( ! wi_live_screen_share_hint_is_host() ) {
			return;
		}

		wi_live_screen_share_hint_assets();

		$webinar_id = ( is_object( $webinar_data ) && ! empty( $webinar_data->id ) ) ? (int) $webinar_data->id : 0;
		$provider   = ( is_object( $webinar_data ) && ! empty( $webinar_data->video_integration ) ) ? (string) $webinar_data->video_integration : '';

		// Nur 100ms hat eine native App, die den Bildschirm teilen kann (MediaProjection).
		$is_100ms = false;
		if ( function_exists( 'wi_webinar_uses_100ms_video_integration' ) ) {
			$is_100ms = (bool) wi_webinar_uses_100ms_video_integration( $webinar_data );
		} elseif ( '100_ms_integration' === $provider || 'video_sdk' === $provider ) {
			$is_100ms = true;
		}

		$is_daily = function_exists( 'wi_webinar_uses_daily_video_integration' ) && wi_webinar_uses_daily_video_integration( $webinar_data );

		// YouTube und Einbettungen: dort sendet der Host einen Stream-Schluessel, kein Browser-Tab.
		$is_stream = in_array( $provider, array( 'youtube', 'vimeo', 'stream', 'video', 'embed', 'streaming' ), true );

		if ( $is_100ms ) {
			$mode = 'app';
		} elseif ( $is_daily ) {
			$mode = 'computer';
		} elseif ( $is_stream ) {
			$mode = 'stream';
		} else {
			$mode = 'computer';
		}

		// Ziel des Links: die passenden Einstellungen im Backend, je Anbieter.
		$settings_url = '';
		if ( $webinar_id > 0 && is_user_logged_in() && current_user_can( 'manage_options' ) ) {
			$base = admin_url( 'admin.php?page=webinarignition-dashboard&id=' . $webinar_id . '&wi_tab=tab2&wi_section=we_edit_webinar_video' );
			if ( 'app' === $mode ) {
				$settings_url = $base . '#wi-100ms-app';
			} elseif ( 'stream' === $mode ) {
				$settings_url = $base . '#wi_integration_youtube_video';
			} else {
				$settings_url = $base . '#wi_daily_integration';
			}
		}

		// QR-Codes direkt im Raum (Tobias 2026-11-03): der Host soll nicht erst ins Backend.
		// Erster Code holt die 100ms-App, zweiter verbindet diesen Raum; der Link darunter
		// bleibt fuer den Rechner und fuer die Einstellungen.
		$app_store_url = 'https://play.google.com/store/apps/details?id=live.hms.app2';
		$room_url      = '';
		if ( 'app' === $mode && is_object( $webinar_data ) ) {
			$meeting_code = ! empty( $webinar_data->admin_meeting_code ) ? (string) $webinar_data->admin_meeting_code : '';
			$subdomain    = ! empty( $webinar_data->hundered_ms_template_subdomain ) ? (string) $webinar_data->hundered_ms_template_subdomain : '';
			$subdomain    = rtrim( preg_replace( '#^https?://#i', '', trim( $subdomain ) ), '/' );
			if ( '' !== $meeting_code && '' !== $subdomain ) {
				$room_url = 'https://' . $subdomain . '/meeting/' . rawurlencode( $meeting_code );
			}
		}
		?>
		<div id="wi-live-screen-share-hint" class="wi-live-screen-share-hint" role="note"
			data-webinar="<?php echo esc_attr( (string) $webinar_id ); ?>"
			data-provider="<?php echo esc_attr( $provider ); ?>"
			data-mode="<?php echo esc_attr( $mode ); ?>"
			<?php echo '' !== $settings_url ? 'data-settings-url="' . esc_url( $settings_url ) . '"' : ''; ?>
			hidden>
			<span class="wi-live-ssh-icon" aria-hidden="true">&#128421;</span>
			<div class="wi-live-ssh-body">
				<p class="wi-live-ssh-text"></p>
				<?php if ( 'app' === $mode ) : ?>
					<?php // Die Gruppe ist ausblendbar (hidden plus eigene CSS-Regel). Das Script blendet sie
					// auf iOS und auf Android unter 14 aus, der Link darunter bleibt immer stehen. ?>
					<div class="wi-live-ssh-qrs">
						<a class="wi-live-ssh-qr" href="<?php echo esc_url( $app_store_url ); ?>" data-url="<?php echo esc_url( $app_store_url ); ?>" target="_blank" rel="noopener noreferrer">
							<span class="wi-live-ssh-qr-canvas" aria-hidden="true"></span>
							<span class="wi-live-ssh-qr-cap"><?php esc_html_e( '1. Install the app first', 'webinar-ignition' ); ?></span>
						</a>
						<?php if ( '' !== $room_url ) : ?>
							<a class="wi-live-ssh-qr" href="<?php echo esc_url( $room_url ); ?>" data-url="<?php echo esc_url( $room_url ); ?>" target="_blank" rel="noopener noreferrer">
								<span class="wi-live-ssh-qr-canvas" aria-hidden="true"></span>
								<span class="wi-live-ssh-qr-cap"><?php esc_html_e( '2. Then connect the room', 'webinar-ignition' ); ?></span>
							</a>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<a class="wi-live-ssh-link" href="#" target="_blank" rel="noopener noreferrer" hidden></a>
			</div>
			<button type="button" class="wi-live-ssh-close" aria-label="<?php esc_attr_e( 'Hide this tip', 'webinar-ignition' ); ?>">&times;</button>
		</div>
		<?php
	}
}
