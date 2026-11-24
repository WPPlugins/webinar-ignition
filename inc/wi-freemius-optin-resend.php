<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

if ( ! function_exists( 'wi_optin_resend_button_labels' ) ) {
	/**
	 * Die zwei Etiketten des Knopfes, der die Bestaetigung anfordert (20.11.2026).
	 *
	 * Bleibt die Adresse gleich, sendet der Klick dieselbe Mail erneut. Aendert der Host die
	 * Adresse, sendet der Klick die Bestaetigung an die neue Adresse. Der Knopf sagt dann den
	 * Schritt, nicht "erneut". EINE Quelle fuer Leiste, Panel und die Antwort ohne Seitenwechsel.
	 *
	 * @return array{same:string,new:string,first:string}
	 */
	function wi_optin_resend_button_labels() {
		return array(
			'same'  => __( 'Resend confirmation email', 'webinar-ignition' ),
			'new'   => __( 'Send confirmation to the new address', 'webinar-ignition' ),
			'first' => __( 'Send confirmation', 'webinar-ignition' ),
		);
	}
}

if ( ! function_exists( 'wi_optin_resend_reference_email' ) ) {
	/**
	 * Die Adresse, an die die letzte Bestaetigung ging. Daran misst sich "gleich" und "neu".
	 *
	 * 22.11.2026 (OPTIN-39, ROT 2): nur der Merker, kein Profil-Rueckfall. Eine Profiladresse
	 * ist keine Referenz; mit ihr traefe `first` auf einer Admin-Seite nie ein.
	 *
	 * @return string Leer, wenn keine Bestaetigung gemerkt ist.
	 */
	function wi_optin_resend_reference_email() {
		return function_exists( 'wi_optin_confirmation_email_saved' )
			? (string) wi_optin_confirmation_email_saved()
			: '';
	}
}

if ( ! function_exists( 'wi_optin_resend_button_state' ) ) {
	/**
	 * Das Etikett des Knopfes als Name: first, same oder new (OPTIN-39, 22.11.2026).
	 *
	 * EINE Regel fuer Karte, Panel und Antwort. Sie haengt am Vergleich von Feld und
	 * Referenz, nicht am Zaehler der Versuche: der Zaehler steigt nur bei `new_sent` und
	 * `site_pending`, bei `email_taken` blieb der Knopf deshalb leer.
	 *
	 * `first`  keine Referenz und kein Versand,
	 * `new`    Feld und Referenz sind beide da und verschieden,
	 * `same`   sonst.
	 *
	 * @param string $typed     Adresse im Feld.
	 * @param string $reference Adresse, an die die letzte Bestaetigung ging.
	 * @param int    $tries     Wie oft diese Adresse abgeschickt wurde.
	 * @return string first | same | new
	 */
	function wi_optin_resend_button_state( $typed, $reference = '', $tries = 0 ) {
		$typed     = sanitize_email( (string) $typed );
		$reference = sanitize_email( (string) $reference );
		$tries     = max( 0, (int) $tries );
		if ( '' !== $reference && '' !== $typed && 0 !== strcasecmp( $typed, $reference ) ) {
			return 'new';
		}
		if ( '' === $reference && $tries < 1 ) {
			return 'first';
		}
		return 'same';
	}
}

function wi_freemius_resend_confirmation_redirect( $status ) {
	// Zurueck auf die Seite, auf der der Knopf stand (Tobias 2026-11-10): im Assistenten
	// bleibt der Host im Assistenten, statt in ein anderes Dashboard geworfen zu werden.
	// Ohne brauchbaren Referer bleibt das Dashboard das Ziel wie bisher.
	$target = wp_get_referer();
	if ( ! $target ) {
		$target = admin_url( 'admin.php?page=webinarignition-dashboard' );
	}
	$target = remove_query_arg( 'wi_fs_resend', $target );
	return add_query_arg(
		'wi_fs_resend',
		rawurlencode( $status ),
		$target
	);
}

if ( ! function_exists( 'wi_freemius_resend_needs_sdk_action' ) ) {
	/**
	 * Fuer welche Adresse muss Freemius' eigene Aktion senden (Tobias 2026-11-11)?
	 *
	 * WARUM die Aktion und nicht ein eigener API-Aufruf: die Methode, die die Bestaetigung
	 * verschickt, ist im SDK privat, und der Umfang, den sie benutzt, ist ebenfalls privat.
	 * Die Aktion dagegen ist oeffentlich: `?fs_action=verify_email` auf einer beliebigen
	 * wp-admin-Adresse laesst Freemius selbst den Nutzerstand holen und die Mail schicken
	 * (vendor/freemius/includes/class-freemius.php, _handle_account_edits, Fall verify_email).
	 * Sie schickt an die Adresse, die am Freemius-Konto steht. Weicht die eingegebene Adresse
	 * davon ab, geht der Weg ueber wi_optin_push_email_to_freemius(), der fuer die neue
	 * Adresse eine Bestaetigung anfordert.
	 *
	 * @param Freemius|mixed $fs Verbundene Instanz.
	 * @param string         $email Gewuenschte Adresse.
	 * @return array{sdk:bool,email:bool} Was zu tun ist: Aktion zeigen oder Adresse pushen.
	 */
	function wi_freemius_resend_needs_sdk_action( $fs, $email ) {
		$current = '';
		if ( is_object( $fs ) && method_exists( $fs, 'get_user' ) ) {
			$user = $fs->get_user();
			if ( is_object( $user ) && ! empty( $user->email ) ) {
				$current = (string) $user->email;
			}
		}
		if ( '' === $current ) {
			return array( 'sdk' => false, 'email' => false );
		}
		if ( 0 === strcasecmp( (string) $email, $current ) ) {
			return array( 'sdk' => true, 'email' => false );
		}
		return array( 'sdk' => false, 'email' => true );
	}
}

if ( ! function_exists( 'wi_freemius_resend_confirmation_core' ) ) {
	/**
	 * Der gemeinsame Kern fuer beide Wege (Tobias 2026-11-13, §10): das Formular auf
	 * admin-post.php und der Aufruf per wp_ajax_. Kein zweiter Versand, keine zweite Wahrheit.
	 *
	 * Rechte und Nonce pruefen die Aufrufer, weil sie unterschiedlich heissen.
	 *
	 * Drei Wege (Tobias 2026-11-16, OPTIN-27): die SDK-Aktion bei gleicher Adresse, der Push
	 * einer anderen Adresse, und ohne Freemius-Umfang derselbe Aufruf wie auf der Karte
	 * (wi_optin_request_confirmation). Geschrieben wird nur, wenn wirklich etwas rausging.
	 *
	 * @param string $email Gewuenschte Adresse, leer = Profiladresse.
	 * @return array{ok:bool,status:string,email:string}
	 */
	function wi_freemius_resend_confirmation_core( $email ) {
		$current_user  = wp_get_current_user();
		$profile_email = ( $current_user instanceof WP_User ) ? $current_user->user_email : '';
		$email         = sanitize_email( (string) $email );

		// The host may pick a different address right here: the profile address is often the one
		// that never receives the confirmation, and until now there was no way to correct it.
		if ( '' === $email ) {
			$email = $profile_email;
		}

		if ( ! is_email( $email ) ) {
			return array(
				'ok'     => false,
				'status' => 'invalid_email',
				'email'  => $email,
			);
		}

		$cooldown_key = 'wi_fs_resend_confirmation_' . get_current_user_id();
		if ( get_transient( $cooldown_key ) ) {
			return array(
				'ok'     => false,
				'status' => 'cooldown',
				'email'  => $email,
			);
		}

		// Gegenpruefung 21.11.2026 (ROT 1): dieser Weg schickte eine andere Adresse bisher
		// ungeprueft an Freemius. Er nimmt jetzt denselben Tor wie die Karte, mit demselben
		// ausdruecklichen Fortsetzen (Haken im selben Absenden, nur Admins, Merker je Adresse).
		// Eine Ablehnung laesst `wi_optin_last_status` stehen: es ging nichts raus.
		$wi_allow_disposable = ! empty( $_POST['wi_optin_disposable_override'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- die Aufrufer pruefen Rechte und Nonce.
		if ( ! wi_optin_disposable_may_pass( $email, $wi_allow_disposable ) ) {
			return array(
				'ok'     => false,
				'status' => 'disposable_domain',
				'email'  => $email,
			);
		}
		if ( wi_optin_email_is_disposable( $email ) ) {
			wi_optin_disposable_override_remember( $email );
			wi_optin_disposable_override_log( $email );
		}
		if ( function_exists( 'wi_optin_email_is_sandbox_domain' ) && wi_optin_email_is_sandbox_domain( $email ) ) {
			return array(
				'ok'     => false,
				'status' => 'sandbox_domain',
				'email'  => $email,
			);
		}

		$status = 'error';
		if ( function_exists( 'webinarignition_fs' ) ) {
			$fs     = webinarignition_fs();
			$target = wi_freemius_resend_needs_sdk_action( $fs, $email );

			if ( ! $target['sdk'] && ! $target['email'] ) {
				// Keine Konto-Adresse und damit kein Umfang fuer die SDK-Aktion (Tobias
				// 2026-11-16, OPTIN-27): dann geht der Weg der Karte, also dieselbe Funktion,
				// die das Eintragen benutzt. Vorname aus dem gemerkten Bestaetigungsnamen, weil
				// der Kern keinen eigenen Vornamen bekommt.
				if ( function_exists( 'wi_optin_request_confirmation' ) ) {
					$first        = (string) get_option( 'wi_optin_confirmation_name', '' );
					$confirmation = wi_optin_request_confirmation( $email, $first );
					// Plan 43g (18.11.2026): der Kern von `wi_optin_request_confirmation` spricht
					// seit heute die drei Namen. Die Whitelist nennt sie ausdruecklich, damit ein
					// unbekannter Name ein `error` bleibt und kein erfundener Zustand wird.
					$wi_resend_status = function_exists( 'wi_optin_status_normalize' )
						? wi_optin_status_normalize( (string) $confirmation['status'] )
						: (string) $confirmation['status'];
					$status           = in_array( $wi_resend_status, array( 'new_sent', 'site_pending', 'address_flagged', 'connected', 'error', 'disposable_domain', 'email_taken' ), true )
						? $wi_resend_status
						: 'error';
				}
			} elseif ( $target['sdk'] ) {
				// Gleiche Adresse: Freemius kann sie nicht erneut anschreiben. Gemessen am
				// 11.11.2026 an einer Free-Seite mit angelegtem, unbestaetigtem Konto: die
				// SDK-Aktion laeuft, aber es geht keine Mail raus, weil der Umfang fuer diesen
				// Aufruf fehlt, solange die Seite anonym ist. Deshalb hier KEIN "gesendet": der
				// ehrliche Weg ist eine andere Adresse, und das Feld dafuer steht direkt darueber.
				$status = 'other_address';
			} elseif ( $target['email'] && function_exists( 'wi_optin_push_email_to_freemius' ) ) {
				// Andere Adresse: die Bestaetigung gilt der neuen Adresse. Der Aufruf fordert sie
				// bei Freemius an (dieselbe Route wie beim Eintragen einer neuen Adresse). Der Tor
				// sitzt in `wi_optin_push_email_to_freemius()` selbst und deckt damit jeden
				// Aufrufer ab (Gegenpruefung 21.11.2026, ROT 1).
				if ( wi_optin_push_email_to_freemius( $fs, $email, $wi_allow_disposable ) ) {
					$status = 'new_sent';
				}
			}
		}

		// Plan 43 (Tobias 2026-11-17): derselbe Stand wie beim Eintragen der Adresse, damit
		// beide Wege dasselbe hinterlassen. 'cooldown', 'invalid_email' und 'error' sagen
		// nichts ueber den letzten Versand und lassen den Stand stehen.
		if ( function_exists( 'wi_optin_last_status_write' ) ) {
			wi_optin_last_status_write( $status );
		}

		if ( in_array( $status, array( 'new_sent', 'site_pending', 'address_flagged' ), true ) ) {
			// Die Profiladresse bleibt hier stehen (Gegenpruefung 21.11.2026, ROT 1). Bis heute
			// schrieb dieser Zweig die neue Adresse sofort ins WP-Profil, ohne die Riegel von
			// `wi_optin_profile_email_adopt()` (alte Adresse tot, neue nicht auf der Liste, nicht
			// fremd) und damit vor jeder Bestaetigung. Das ist derselbe Fehler, den B4 auf der
			// Karte abgestellt hat: eine Behauptung wurde zur Admin-Adresse. Umgestellt wird
			// erst beim Uebergang nach `verified`.

			// Erst jetzt ist die Adresse wahr: die Mail ging an sie. 22.11.2026 (Schritt 23):
			// auch `address_flagged` merkt sie, wie der Karten-Handler es seit dem 21.11. tut.
			// Sonst sagte das Panel nach `address_flagged` "neu", die Karte "gleich".
			update_option( 'wi_optin_confirmation_email', $email, false );
			// Gegenpruefung 21.11.2026 (ROT 3): der Opt-in gehoert einem Nutzer. Der Uebergang
			// nach `verified` darf nur dessen Adresse umstellen, nicht die des Admins, der
			// zufaellig zuerst den Assistenten oeffnet.
			if ( $current_user instanceof WP_User && $current_user->ID > 0 ) {
				update_option( 'wi_optin_confirmation_user', array( 'user' => (int) $current_user->ID, 'email' => $email ), false );
			}
		}

		if ( in_array( $status, array( 'new_sent', 'site_pending' ), true ) ) {
			// Der Cooldown bleibt an den zwei Versand-Status: nur dort ist eine frische Mail
			// unterwegs. `address_flagged` merkt die Adresse, sperrt aber nicht eine Minute.
			set_transient( $cooldown_key, 1, MINUTE_IN_SECONDS );
			// Ein negativer Token-Cache aus der Zeit davor darf den ersten Zug danach nicht
			// 5 Minuten lang blockieren (Tobias 2026-11-09).
			if ( function_exists( 'wi_ai_relay_token_invalidate' ) ) {
				wi_ai_relay_token_invalidate();
			}
			if ( function_exists( 'wi_ai_relay_notice_clear' ) ) {
				wi_ai_relay_notice_clear();
			}
		}

		return array(
			'ok'     => in_array( $status, array( 'new_sent', 'connected' ), true ),
			'status' => $status,
			'email'  => $email,
		);
	}
}


if ( ! function_exists( 'wi_freemius_resend_store_first_name' ) ) {
	/**
	 * Plan Schritt 6 (OPTIN-33, 15.11.2026): der Vorname reist beim erneuten Senden mit.
	 * Er wird am WordPress-Konto gespeichert, damit der naechste Opt-in und der Webhook ihn
	 * tragen, und zusaetzlich als Bestaetigungsname gemerkt.
	 *
	 * @return void
	 */
	function wi_freemius_resend_store_first_name() {
		if ( empty( $_POST['wi_fs_resend_first'] ) ) {
			return;
		}
		$first = sanitize_text_field( wp_unslash( $_POST['wi_fs_resend_first'] ) );
		if ( '' === $first ) {
			return;
		}
		update_option( 'wi_optin_confirmation_name', $first, false );
		$user = wp_get_current_user();
		if ( $user instanceof WP_User && $first !== (string) $user->first_name ) {
			wp_update_user( array( 'ID' => $user->ID, 'first_name' => $first ) );
		}
	}
}

function wi_freemius_handle_resend_confirmation() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to resend the confirmation email.', 'webinar-ignition' ) );
	}

	check_admin_referer( 'wi_freemius_resend_confirmation' );

	$email = isset( $_POST['wi_fs_resend_email'] ) ? sanitize_email( wp_unslash( $_POST['wi_fs_resend_email'] ) ) : '';
	wi_freemius_resend_store_first_name();
	$result = wi_freemius_resend_confirmation_core( $email );
	$target_url = wi_freemius_resend_confirmation_redirect( $result['status'] );
	// Meldung des erneuten Sendens vor der alten Meldung aus dem Eintragen.
	$target_url = remove_query_arg( 'wi_optin_capture', $target_url );
	wp_safe_redirect( $target_url );
	exit;
}
add_action( 'admin_post_wi_freemius_resend_confirmation', 'wi_freemius_handle_resend_confirmation' );

if ( ! function_exists( 'wi_freemius_handle_resend_confirmation_ajax' ) ) {
	/**
	 * Derselbe Kern ohne Seitenwechsel (Tobias 2026-11-13, §10): Antwort {ok, message, email}.
	 * Die Nachricht ist dieselbe wie nach dem Formular, damit kein zweiter Text entsteht.
	 */
	function wi_freemius_handle_resend_confirmation_ajax() {
		check_ajax_referer( 'wi_freemius_resend_confirmation' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json(
				array(
					'ok'      => false,
					'status'  => 'forbidden',
					'message' => __( 'You do not have permission to resend the confirmation email.', 'webinar-ignition' ),
					'email'   => '',
				)
			);
		}
		$email  = isset( $_POST['wi_fs_resend_email'] ) ? sanitize_email( wp_unslash( $_POST['wi_fs_resend_email'] ) ) : '';
		wi_freemius_resend_store_first_name();
		$result   = wi_freemius_resend_confirmation_core( $email );
		$labels   = function_exists( 'wi_optin_resend_button_labels' ) ? wi_optin_resend_button_labels() : array( 'same' => '', 'new' => '', 'first' => '' );
		// 22.11.2026 (OPTIN-39, Schritt 23): das Etikett entsteht NACH dem Merken und aus dem
		// Referenzvergleich, nicht aus "ist die Adresse neu". Karte und Panel lesen damit
		// dieselbe Regel und dieselbe Adresse; `button` traegt den Text derselben Regel.
		$reference = function_exists( 'wi_optin_resend_reference_email' ) ? (string) wi_optin_resend_reference_email() : '';
		$wi_tries  = function_exists( 'wi_optin_send_attempts' ) ? (int) wi_optin_send_attempts( $email ) : 0;
		$state     = function_exists( 'wi_optin_resend_button_state' ) ? wi_optin_resend_button_state( $email, $reference, $wi_tries ) : 'same';
		$base      = function_exists( 'wi_optin_resend_button_state' ) ? wi_optin_resend_button_state( $reference, $reference, $wi_tries ) : 'same';
		$label     = isset( $labels[ $state ] ) ? (string) $labels[ $state ] : '';
		wp_send_json(
			array(
				'ok'        => ! empty( $result['ok'] ),
				'status'    => (string) $result['status'],
				'message'   => function_exists( 'wi_freemius_resend_status_text' ) ? (string) wi_freemius_resend_status_text( (string) $result['status'] ) : '',
				'email'     => (string) $result['email'],
				// 20.11.2026: das Etikett nennt den Schritt, und der Hinweis gehoert an den Knopf,
				// nicht in die Statuszeile. Beides entscheidet der Server, damit es nach einem
				// Neuladen dasselbe sagt. 22.11.2026: `label` ist der Name aus der einen Regel
				// (first/same/new), `button` sein Text, `reference` die gemerkte Adresse. Damit setzt
				// das Panel `data-wi-address` auf die Referenz und nicht auf den Feldwert.
				'reference' => $reference,
				'label'     => $state,
				'base'      => $base,
				'button'    => $label,
				'hint'      => function_exists( 'wi_freemius_resend_hint_text' ) ? (string) wi_freemius_resend_hint_text( (string) $result['status'] ) : '',
			)
		);
	}
}
add_action( 'wp_ajax_wi_optin_resend_confirmation', 'wi_freemius_handle_resend_confirmation_ajax' );


if ( ! function_exists( 'wi_freemius_resend_hint_text' ) ) {
	/**
	 * Der Hinweis am Knopf (20.11.2026).
	 *
	 * Die Zeile stand bis heute in der Statuszeile unter dem Formular. Sie sagt aber nichts
	 * ueber den Versand, sondern ueber den naechsten Klick. Deshalb steht sie direkt am Knopf.
	 * EINE Fassung, gelesen von Panel, Leiste und Karte.
	 *
	 * @param string $status Ergebnis des letzten Klicks.
	 * @return string Leer, wenn kein Hinweis an den Knopf gehoert.
	 */
	function wi_freemius_resend_hint_text( $status ) {
		if ( 'cooldown' === (string) $status ) {
			return __( 'Please wait a minute before requesting another confirmation email.', 'webinar-ignition' );
		}
		return '';
	}
}

if ( ! function_exists( 'wi_freemius_resend_status_text' ) ) {
	/**
	 * Eine Stelle fuer die Meldung je Ergebnis (Tobias 2026-11-13, §10): das Formular zeigt sie
	 * nach der Weiterleitung, der Aufruf ohne Seitenwechsel in der Karte. Kein zweiter Text.
	 *
	 * @param string $status new_sent | site_pending | address_flagged | connected | cooldown | other_address | invalid_email | not_pending | error (alte Namen bleiben lesbar)
	 * @return string
	 */
	function wi_freemius_resend_status_text( $status ) {
		$status = function_exists( 'wi_optin_status_normalize' ) ? wi_optin_status_normalize( (string) $status ) : (string) $status;
		switch ( (string) $status ) {
			case 'connected':
				// Der Weg der Karte kann auch auf eine schon verbundene Seite treffen (2026-11-16).
				// Bewusst KEIN neuer Satz: genommen wird der vorhandene Satz aus dem Eintragen der
				// Adresse, der in allen Sprachen uebersetzt ist.
				return __( 'You are connected.', 'webinar-ignition' );
			case 'new_sent':
				// The address is already shown in the banner and the editable field above, so the
				// status stays short; the member login moved to the card's PS line.
				return __( 'Confirmation email resent. Please check your inbox and spam folder.', 'webinar-ignition' );
			case 'site_pending':
				// Plan 43g (18.11.2026): derselbe Satz wie beim Eintragen der Adresse,
				// EINE Quelle. Kein 'error' aus einer unbekannten Lage.
				return function_exists( 'wi_optin_email_capture_status_text' )
					? (string) wi_optin_email_capture_status_text( 'site_pending' )
					: '';
			case 'address_flagged':
				// 21.11.2026 berichtigt: Freemius' Etikett heisst NICHT, dass keine Mail rausging
				// (die Mail kam an). Derselbe Satz wie in der Karte, EINE Quelle.
				return function_exists( 'wi_optin_email_capture_status_text' )
					? (string) wi_optin_email_capture_status_text( 'address_flagged' )
					: '';
			case 'email_taken':
				// 22.11.2026 (OPTIN-38): die Adresse hat bei Freemius schon ein Konto, es ging
				// nichts raus. Derselbe Satz wie in der Karte, EINE Quelle.
				return function_exists( 'wi_optin_email_capture_status_text' )
					? (string) wi_optin_email_capture_status_text( 'email_taken' )
					: '';
			case 'disposable_domain':
				// Entscheidung B (21.11.2026): die Adresse steht auf der Wegwerf-Liste, das Tor
				// steht vor Freemius. Derselbe Satz wie in der Karte, EINE Quelle.
				return function_exists( 'wi_optin_email_capture_status_text' )
					? (string) wi_optin_email_capture_status_text( 'disposable_domain' )
					: '';
			case 'sandbox_domain':
				// Gegenpruefung 21.11.2026 (GELB): der Kern liefert diesen Namen seit dem Tor
				// auch hier, er hatte aber keinen Satz und die Meldung blieb leer. Derselbe
				// Satz wie in der Karte, EINE Quelle.
				return function_exists( 'wi_optin_email_capture_status_text' )
					? (string) wi_optin_email_capture_status_text( 'sandbox_domain' )
					: '';
			case 'cooldown':
				// 20.11.2026: der Satz ist ein Hinweis am Knopf, keine Statuszeile. Er kommt
				// aus wi_freemius_resend_hint_text(), damit nur eine Fassung existiert.
				return '';
			case 'other_address':
				// Ehrlich statt "gesendet" (Tobias 2026-11-11): dieselbe Adresse kann nicht erneut
				// angeschrieben werden, eine andere sofort.
				// Plan 43i (18.11.2026, Gegenpruefung): "Thanks. Check your inbox" behauptete eine
				// Mail, die hier nicht rausging. Der Satz nennt nur den Weg. Englisch, wie die
				// uebrigen neuen Saetze, bis POT und beide .mo in einer eigenen Runde nachziehen.
				return __( 'This address cannot be sent again. Enter a different email address above and send again.', 'webinar-ignition' );
			case 'invalid_email':
				return __( 'Your WordPress admin email address is invalid. Please update your profile email and try again.', 'webinar-ignition' );
			case 'not_pending':
				return __( 'The Freemius confirmation is no longer pending.', 'webinar-ignition' );
			case 'error':
				return __( 'Freemius could not resend the confirmation email right now. Please try again.', 'webinar-ignition' );
		}
		return '';
	}
}

function wi_freemius_resend_confirmation_message( $email ) {
	if ( empty( $_GET['wi_fs_resend'] ) ) {
		return '';
	}

	return wi_freemius_resend_status_text( sanitize_key( wp_unslash( $_GET['wi_fs_resend'] ) ) );
}

if ( ! function_exists( 'wi_freemius_resend_confirmation_hint' ) ) {
	/**
	 * Der Hinweis am Knopf nach einem Seitenwechsel (20.11.2026).
	 *
	 * `?wi_fs_resend=cooldown` traegt keine Statusmeldung mehr, sondern diesen Hinweis.
	 *
	 * @return string Leer, wenn kein Hinweis ansteht.
	 */
	function wi_freemius_resend_confirmation_hint() {
		if ( empty( $_GET['wi_fs_resend'] ) ) {
			return '';
		}
		return wi_freemius_resend_hint_text( sanitize_key( wp_unslash( $_GET['wi_fs_resend'] ) ) );
	}
}
