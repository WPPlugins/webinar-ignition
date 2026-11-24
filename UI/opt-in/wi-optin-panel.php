<?php
/**
 * Eine Opt-in-Flaeche fuer drei Stellen (Tobias 2026-11-13, §10).
 *
 * WARUM: Der Zustand "Bestaetigung unterwegs" stand an drei Stellen in drei Fassungen, und
 * "Erneut senden" war an allen dreien ein Formular auf admin-post.php, das per
 * wp_safe_redirect() irgendwohin springt. Tobias will den Inhalt des Freemius-Opt-ins, dieselbe
 * Flaeche im Assistenten, in der Verbinden-Karte und im Dashboard-Banner, und Senden ohne
 * Seitenwechsel.
 *
 * WAS HIER STEHT: die Punkte, die das SDK in seinem eigenen Opt-in nennt, woertlich aus
 * FS_Permission_Manager::get_opt_in_permissions() (also auch in den Sprachen, die das SDK
 * mitbringt). Fehlt das SDK, bleibt der heutige Satz als Rueckfall. Kein neuer Werbetext.
 *
 * WIE GESENDET WIRD: das Formular ist weiter ein normales Formular (ohne JavaScript landet es
 * wie bisher auf admin-post.php). Mit JavaScript faengt das Skript unten das Absenden ab und
 * fragt wp_ajax_wi_optin_resend_confirmation; Antwort {ok, message, email}. Die Adresse und die
 * Statuszeile tauschen sich an Ort und Stelle, die Seite laedt nicht neu.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

if ( ! function_exists( 'wi_optin_panel_points' ) ) {
	/**
	 * Die Punkte des Freemius-Opt-ins, woertlich aus dem SDK.
	 *
	 * @return array<int,array{label:string,desc:string}>
	 */
	function wi_optin_panel_points() {
		$out = array();
		if ( ! function_exists( 'webinarignition_fs' ) || ! class_exists( 'FS_Permission_Manager' ) ) {
			return $out;
		}
		$fs = webinarignition_fs();
		if ( ! is_object( $fs ) ) {
			return $out;
		}
		$manager = FS_Permission_Manager::instance( $fs );
		if ( ! is_object( $manager ) || ! method_exists( $manager, 'get_opt_in_permissions' ) ) {
			return $out;
		}
		$permissions = $manager->get_opt_in_permissions();
		if ( ! is_array( $permissions ) ) {
			return $out;
		}
		foreach ( $permissions as $permission ) {
			$label = isset( $permission['label'] ) ? wp_strip_all_tags( (string) $permission['label'] ) : '';
			$desc  = isset( $permission['desc'] ) ? wp_strip_all_tags( (string) $permission['desc'] ) : '';
			if ( '' === $label ) {
				continue;
			}
			$out[] = array(
				'label' => $label,
				'desc'  => $desc,
			);
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_optin_panel_assets' ) ) {
	/**
	 * Styles und Skript genau einmal je Seite. Beide Stellen (Assistent, Dashboard) laden
	 * unterschiedliche Stylesheets; die Flaeche soll trotzdem ueberall gleich aussehen.
	 *
	 * @return string
	 */
	function wi_optin_panel_assets() {
		static $done = false;
		if ( $done ) {
			return '';
		}
		$done = true;
		$network_error = __( 'Network error. Please try again.', 'webinar-ignition' );
		$config        = wp_json_encode(
			array(
				'url'    => admin_url( 'admin-ajax.php' ),
				'action' => 'wi_optin_resend_confirmation',
			)
		);

		ob_start();
		?>
<script>window.wiOptinPanelAjax = <?php echo $config; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON aus wp_json_encode(). ?>;</script>
<style>
.wi-optin-panel{display:block;font-size:13px;line-height:1.55;color:#50575e;max-width:640px}
.wi-optin-panel__eyebrow{margin:0 0 4px;font-size:11px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#e64f1d}
.wi-optin-panel__title{margin:0 0 8px;font-size:16px;font-weight:600;line-height:1.35;color:#1d2327}
.wi-optin-panel__lead{margin:0 0 8px}
.wi-optin-panel__lead strong{color:#1d2327}
.wi-optin-panel__points{margin:0 0 10px;padding:0;list-style:none}
.wi-optin-panel__points li{margin:0 0 6px;padding-left:22px;position:relative}
.wi-optin-panel__points li:before{content:"\f147";position:absolute;left:0;top:0;font-family:dashicons;font-size:16px;line-height:1.4;color:#00a32a}
.wi-optin-panel__point-label{font-weight:600;color:#1d2327}
.wi-optin-panel__point-desc{display:block;font-size:12px;color:#646970}
.wi-optin-panel__fine{margin:0 0 10px;font-size:12px;color:#646970}
.wi-optin-panel__form{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:0 0 6px}
.wi-optin-panel__form input[type="email"]{flex:1 1 220px;min-width:0;margin:0}
.wi-optin-panel__label{display:block;flex:1 1 100%;margin:0 0 2px;font-size:12px;color:#50575e}
.wi-optin-panel__hint{margin:0 0 8px;font-size:12px;color:#646970}
.wi-optin-panel__action-hint{margin:4px 0 8px;font-size:12px;color:#b32d2e}
.wi-optin-panel__status{margin:6px 0 0;font-size:12px;color:#50575e}
.wi-optin-panel.is-ok .wi-optin-panel__status{color:#007017}
.wi-optin-panel.is-error .wi-optin-panel__status{color:#b32d2e}
.wi-optin-panel__later{margin:8px 0 0;font-size:12px}
.wi-optin-panel__later a{color:#2271b1}
.wi-optin-panel--banner{max-width:none}
.wi-optin-panel--banner .wi-optin-panel__title{font-size:18px}
</style>
<script>
( function () {
	if ( window.wiOptinPanelReady ) { return; }
	window.wiOptinPanelReady = true;
	var ajax = window.wiOptinPanelAjax || {};
	var network = <?php echo wp_json_encode( (string) $network_error ); ?>;

	function findPanel( el ) {
		while ( el && el.nodeType === 1 ) {
			if ( el.classList && el.classList.contains( 'wi-optin-panel' ) ) { return el; }
			el = el.parentNode;
		}
		return null;
	}

	// 20.11.2026: der Knopf nennt den Schritt. Ist die Adresse eine andere als die, an die
	// zuletzt gesendet wurde, heisst er "Send confirmation to the new address". Beim Tippen
	// entschieden, damit der Host den Schritt sieht, bevor er klickt.
	// 22.11.2026 (OPTIN-39): der Server rechnet, der Browser tippt nach. Der Grundwert
	// (first oder same) steht im Attribut, `new` gilt nur bei Abweichung von der gemerkten
	// Adresse.
	function syncButtonLabel( form ) {
		var button = form.querySelector( 'button[type="submit"]' );
		var field = form.querySelector( 'input[type="email"]' );
		if ( ! button || ! field ) { return; }
		var base = button.dataset.wiLabelBase || '';
		var fresh = button.getAttribute( 'data-wi-label-new' ) || '';
		var known = ( button.getAttribute( 'data-wi-address' ) || '' ).trim().toLowerCase();
		var typed = ( field.value || '' ).trim().toLowerCase();
		var label = ( known && typed && typed !== known ) ? fresh : base;
		if ( label ) { button.textContent = label; }
	}
	document.addEventListener( 'input', function ( ev ) {
		var field = ev.target;
		if ( ! field || ! field.type || 'email' !== field.type ) { return; }
		var form = field.form;
		if ( ! form || ! form.classList || ! form.classList.contains( 'wi-optin-panel__form' ) ) { return; }
		syncButtonLabel( form );
	} );
	document.addEventListener( 'submit', function ( ev ) {
		var form = ev.target;
		if ( ! form || ! form.classList || ! form.classList.contains( 'wi-optin-panel__form' ) ) { return; }
		if ( ! ajax.url || ! ajax.action ) { return; }
		var panel = findPanel( form );
		if ( ! panel ) { return; }
		ev.preventDefault();

		var button = form.querySelector( 'button[type="submit"]' );
		if ( button && button.disabled ) { return; }

		var field = form.querySelector( 'input[type="email"]' );
		var statusEl = panel.querySelector( '.wi-optin-panel__status' );
		var hintEl = panel.querySelector( '.wi-optin-panel__action-hint' );
		var lead = panel.querySelector( '.wi-optin-panel__email' );
		var body = new FormData( form );
		body.set( 'action', ajax.action );

		if ( button ) {
			button.disabled = true;
		}
		panel.classList.remove( 'is-ok', 'is-error' );

		function showStatus( text, ok ) {
			if ( ! statusEl ) { return; }
			statusEl.textContent = text || '';
			statusEl.hidden = ! text;
			panel.classList.add( ok ? 'is-ok' : 'is-error' );
		}
		// Der Hinweis gehoert an den Knopf, die Statuszeile traegt ihn nicht mehr.
		function showHint( text ) {
			if ( ! hintEl ) { return; }
			hintEl.textContent = text || '';
			hintEl.hidden = ! text;
		}

		fetch( ajax.url, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) { return response.json(); } )
			.then( function ( result ) {
				var ok = !! ( result && result.ok );
				if ( ok && result.email ) {
					if ( field ) { field.value = result.email; }
					if ( lead ) { lead.textContent = result.email; }
				}
				showStatus( ( result && result.message ) ? String( result.message ) : '', ok );
				showHint( ( result && result.hint ) ? String( result.hint ) : '' );
				// 22.11.2026 (OPTIN-39): die gemerkte Adresse kommt aus der Antwort, nie aus dem
				// Feld. Sonst sagte das Panel nach `address_flagged` "neu" und die Karte "gleich".
				// `label` ist der Name (first/same/new), `button` sein Text; der Text wird aus dem
				// eigenen Attribut gelesen, damit der Browser keine zweite Regel traegt.
				if ( button && result && result.reference ) {
					button.setAttribute( 'data-wi-address', String( result.reference ) );
				}
				if ( button && result && result.base ) {
					var baseText = button.getAttribute( 'data-wi-label-' + String( result.base ) ) || '';
					if ( baseText ) { button.dataset.wiLabelBase = baseText; }
				}
				if ( button && result && result.label ) {
					var labelText = button.getAttribute( 'data-wi-label-' + String( result.label ) ) || '';
					if ( ! labelText ) { labelText = result.button ? String( result.button ) : ''; }
					if ( labelText ) { button.textContent = labelText; }
				} else if ( button && result && result.button ) {
					button.textContent = String( result.button );
				}
			} )
			.catch( function () { showStatus( network, false ); } )
			.then( function () {
				if ( button ) {
					button.disabled = false;
					// 22.11.2026 (OPTIN-39): das Etikett kommt aus den Attributen der Antwort.
					// Der alte Rueckfall auf den vor dem Absenden gemerkten Text haette den
					// Serverwert wieder ueberschrieben.
					syncButtonLabel( form );
				}
			} );
	} );
}() );
</script>
		<?php
		return (string) ob_get_clean();
	}
}

if ( ! function_exists( 'wi_optin_panel' ) ) {
	/**
	 * Die eine Flaeche. Alle Angaben sind optional, die Vorgaben passen zu allen drei Stellen.
	 *
	 * @param array $args {
	 *     @type string $place       rail | card | banner (nur fuer Klasse/Abstaende).
	 *     @type string $email       Adresse, an die die Bestaetigung ging.
	 *     @type bool   $later       Link "I'll confirm later" zeigen.
	 *     @type string $later_url   Ziel dieses Links.
	 * }
	 * @return string Fertiges HTML.
	 */
	function wi_optin_panel( $args = array() ) {
		$place   = isset( $args['place'] ) ? (string) $args['place'] : 'rail';
		$place   = in_array( $place, array( 'rail', 'card', 'banner' ), true ) ? $place : 'rail';
		$email   = isset( $args['email'] ) ? (string) $args['email'] : '';
		if ( '' === $email && function_exists( 'wi_optin_confirmation_email' ) ) {
			$email = (string) wi_optin_confirmation_email();
		}
		$later     = ! isset( $args['later'] ) || (bool) $args['later'];
		$later_url = isset( $args['later_url'] ) ? (string) $args['later_url'] : '';
		// 20.11.2026: im 380px-Panel des Mini-Agenten ist die volle Punktliste laenger als
		// der Platz und schiebt Feld und Knopf unter den Rand. Kompakt bleibt der Satz, der
		// Weg und der Datenschutz-Halbsatz; die lange Liste steht in der breiten Flaeche.
		$compact = ! empty( $args['compact'] );

		$points = wi_optin_panel_points();

		$out  = wi_optin_panel_assets();
		$out .= '<div class="wi-optin-panel wi-optin-panel--' . esc_attr( $place ) . '" data-wi-optin-panel="' . esc_attr( $place ) . '">';
		$out .= '<p class="wi-optin-panel__eyebrow">' . esc_html__( 'Connection', 'webinar-ignition' ) . '</p>';
		// §11z 3: in der Karte stehen sonst drei Zeilen ueber einem Zustand. Der Titel faellt
		// dort weg, das Etikett und der Mail-Satz tragen die Aussage.
		if ( 'card' !== $place ) {
			$out .= '<div class="wi-optin-panel__title">' . esc_html__( 'Almost there: unlock your success path', 'webinar-ignition' ) . '</div>';
		}
		// Tobias 2026-11-13 (§11q): eine Zeile, ein Zustand. Vorher standen hier zwei Zeilen
		// uebereinander ("Your site is connected" und "Assistant: waiting for your email"),
		// also zwei verschiedene Dinge in einer Anzeige, und das Wort "connected" war
		// Freemius' Wort, nicht unser Zustand. Jetzt sagt der Kasten nur, was der Assistent
		// braucht: den Klick in der Mail, an die Adresse darunter.
		$out .= '<p class="wi-optin-panel__lead">';
		// Plan 43 (Tobias 2026-11-17): ist die Mail nach dem gemerkten Stand nicht zu erwarten,
		// steht hier der Satz aus wi_optin_email_capture_status_text. Sonst bleibt der Satz.
		// 20.11.2026 (Tobias): der Satz kommt IMMER aus dieser einen Quelle. Vorher stand im
		// Normalfall "the email we sent to <Adresse>", und das war bei `site_pending` falsch:
		// Freemius wurde nur gebeten, zu schreiben. Die Adresse steht im Feld darunter.
		$wi_pending_status = function_exists( 'wi_optin_last_pending_status' ) ? wi_optin_last_pending_status() : 'site_pending';
		$out .= esc_html( (string) wi_optin_email_capture_status_text( $wi_pending_status ) );
		$out .= '</p>';

		if ( ! empty( $points ) && ! $compact ) {
			$out .= '<ul class="wi-optin-panel__points">';
			foreach ( $points as $point ) {
				$out .= '<li>';
				$out .= '<span class="wi-optin-panel__point-label">' . esc_html( (string) $point['label'] ) . '</span>';
				if ( '' !== (string) $point['desc'] ) {
					$out .= '<span class="wi-optin-panel__point-desc">' . esc_html( (string) $point['desc'] ) . '</span>';
				}
				$out .= '</li>';
			}
			$out .= '</ul>';
		} elseif ( ! $compact ) {
			// 21.11.2026: dieser Absatz hing an "keine Mail zu erwarten". Das Etikett von
			// Freemius sagt das nicht (die Mail kam am 21.11. an), also steht er immer.
			$out .= '<p class="wi-optin-panel__lead">'
				. esc_html__( 'One click in that email connects setup tips, live help, and updates to your webinars.', 'webinar-ignition' )
				. '</p>';
		}
		$out .= '<p class="wi-optin-panel__fine">' . esc_html__( 'Product activity only, never participant data.', 'webinar-ignition' ) . '</p>';

		$out .= '<form class="wi-optin-panel__form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$out .= '<input type="hidden" name="action" value="wi_freemius_resend_confirmation" />';
		$out .= wp_nonce_field( 'wi_freemius_resend_confirmation', '_wpnonce', true, false );
		$out .= '<label class="wi-optin-panel__label" for="wi-optin-panel-email-' . esc_attr( $place ) . '">'
			// Plan 43i (18.11.2026): das Etikett nennt das Feld, nicht einen Versand.
			// "Confirmation goes to this email" behauptete eine Mail, auch wenn keine rausging.
			. esc_html__( 'Confirmation email address. Change it here if that inbox does not work', 'webinar-ignition' )
			. '</label>';
		// Plan Schritt 6 (OPTIN-33): der Vorname steht auch hier, nicht nur beim ersten Eintragen.
		$wi_panel_user  = wp_get_current_user();
		$wi_panel_first = ( $wi_panel_user instanceof WP_User ) ? (string) $wi_panel_user->first_name : '';
		$out .= '<input type="text" name="wi_fs_resend_first" id="wi-optin-panel-first-' . esc_attr( $place ) . '" value="' . esc_attr( $wi_panel_first ) . '" autocomplete="given-name" placeholder="' . esc_attr__( 'Jane', 'webinar-ignition' ) . '" />';
		$out .= '<input type="email" name="wi_fs_resend_email" id="wi-optin-panel-email-' . esc_attr( $place ) . '" value="' . esc_attr( $email ) . '" required autocomplete="email" placeholder="' . esc_attr__( 'you@company.com', 'webinar-ignition' ) . '" />';
		// 20.11.2026: der Knopf nennt den Schritt. Bleibt die Adresse gleich, sendet er die
		// Bestaetigung erneut; tippt der Host eine andere Adresse, sendet er sie an die neue.
		// Beide Etiketten reisen mit, das Skript unten waehlt beim Tippen. EINE Quelle.
		// 22.11.2026 (OPTIN-39, Schritt 18): dieselbe Funktion wie die Karte. Die gemerkte
		// Adresse steht im Attribut, nie das Feld; der Grundwert (first oder same) reist mit und
		// ist das Ziel, auf das das Skript zurueckfaellt, wenn das Feld wieder die Referenz traegt.
		$wi_panel_labels = function_exists( 'wi_optin_resend_button_labels' )
			? wi_optin_resend_button_labels()
			: array( 'first' => __( 'Send confirmation', 'webinar-ignition' ), 'same' => __( 'Resend confirmation email', 'webinar-ignition' ), 'new' => __( 'Send confirmation to the new address', 'webinar-ignition' ) );
		$wi_panel_reference = function_exists( 'wi_optin_resend_reference_email' ) ? (string) wi_optin_resend_reference_email() : '';
		$wi_panel_tries     = function_exists( 'wi_optin_send_attempts' ) ? (int) wi_optin_send_attempts( $email ) : 0;
		$wi_panel_state     = function_exists( 'wi_optin_resend_button_state' ) ? (string) wi_optin_resend_button_state( $email, $wi_panel_reference, $wi_panel_tries ) : 'same';
		$wi_panel_base      = function_exists( 'wi_optin_resend_button_state' ) ? (string) wi_optin_resend_button_state( $wi_panel_reference, $wi_panel_reference, $wi_panel_tries ) : 'same';
		$wi_panel_label     = isset( $wi_panel_labels[ $wi_panel_state ] ) ? (string) $wi_panel_labels[ $wi_panel_state ] : '';
		$wi_panel_base_text = isset( $wi_panel_labels[ $wi_panel_base ] ) ? (string) $wi_panel_labels[ $wi_panel_base ] : $wi_panel_label;
		$out .= '<button type="submit" class="button button-primary"'
			. ' data-wi-label-first="' . esc_attr( (string) $wi_panel_labels['first'] ) . '"'
			. ' data-wi-label-same="' . esc_attr( (string) $wi_panel_labels['same'] ) . '"'
			. ' data-wi-label-new="' . esc_attr( (string) $wi_panel_labels['new'] ) . '"'
			. ' data-wi-label-base="' . esc_attr( $wi_panel_base_text ) . '"'
			. ' data-wi-address="' . esc_attr( $wi_panel_reference ) . '">'
			. esc_html( $wi_panel_label )
			. '</button>';
		// Gegenpruefung 21.11.2026 (GELB): dieser Weg meldet seit heute `disposable_domain`,
		// also braucht er denselben ausdruecklichen Fortsetzen-Haken wie die Karte. Sonst waere
		// Entscheidung B auf dieser Flaeche nicht erreichbar. Der Haken steht nur nach einer
		// Ablehnung da, nie als Dauerangebot; Gestalt und Satz kommen von der Karte.
		$wi_panel_resend_key = isset( $_GET['wi_fs_resend'] ) ? sanitize_key( wp_unslash( $_GET['wi_fs_resend'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status aus der Weiterleitung, kein Zustand.
		if ( function_exists( 'wi_optin_status_normalize' ) ) {
			$wi_panel_resend_key = (string) wi_optin_status_normalize( $wi_panel_resend_key );
		}
		if ( 'disposable_domain' === $wi_panel_resend_key ) {
			$out .= '<label class="wi-connect-card__override"><input type="checkbox" name="wi_optin_disposable_override" value="1" />'
				. '<span>' . esc_html__( 'Connect it anyway.', 'webinar-ignition' ) . '</span></label>';
		}
		$out .= '</form>';
		// 20.11.2026: der Hinweis ("Please wait a minute ...") stand in der Statuszeile. Er
		// sagt nichts ueber den Versand, sondern ueber den naechsten Klick, deshalb steht er
		// jetzt direkt unter dem Knopf.
		$hint_text = function_exists( 'wi_freemius_resend_confirmation_hint' ) ? (string) wi_freemius_resend_confirmation_hint() : '';
		$out .= '<p class="wi-optin-panel__action-hint" role="status"' . ( '' === $hint_text ? ' hidden' : '' ) . '>'
			. esc_html( $hint_text )
			. '</p>';
		$out .= '<p class="wi-optin-panel__hint">'
			// 21.11.2026: die Adresse zieht erst nach `verified` ins Profil um, nur wenn die
			// alte unerreichbar ist, nie bei Wegwerf- oder vergebenen Adressen. Die alte Zeile
			// versprach den Umzug beim Absenden. Quelle Englisch, die deutsche Fassung kommt
			// ueber die Sprachdatei.
			. esc_html__( 'This address gets the confirmation email. Your admin address changes only after Freemius confirms it, only if the old one is unreachable, never for throwaway or taken addresses.', 'webinar-ignition' )
			. '</p>';
		// Nach einem Absenden ohne JavaScript steht das Ergebnis in der Adresse (?wi_fs_resend=).
		$status_text = function_exists( 'wi_freemius_resend_confirmation_message' ) ? (string) wi_freemius_resend_confirmation_message( $email ) : '';
		$out .= '<p class="wi-optin-panel__status" role="status"' . ( '' === $status_text ? ' hidden' : '' ) . '>'
			. esc_html( $status_text )
			. '</p>';

		if ( $later && '' !== $later_url ) {
			$out .= '<p class="wi-optin-panel__later"><a href="' . esc_url( $later_url ) . '">'
				. esc_html__( "I'll confirm later", 'webinar-ignition' )
				. '</a></p>';
		}
		// 20.11.2026 (Tobias): AGB und Datenschutz fehlten im Zustand "Bestaetigung offen".
		$out .= '<p class="wi-optin-panel__legal">';
		if ( function_exists( 'wi_optin_ab_build_legal_line' ) ) {
			$out .= wi_optin_ab_build_legal_line(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fertiges, escaped HTML aus inc/wi-optin-ab-test.php.
		}
		$out .= '</p>';
		$out .= '</div>';

		return $out;
	}
}
