<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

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

function wi_freemius_handle_resend_confirmation() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to resend the confirmation email.', 'webinar-ignition' ) );
	}

	check_admin_referer( 'wi_freemius_resend_confirmation' );

	$status        = 'error';
	$current_user  = wp_get_current_user();
	$profile_email = ( $current_user instanceof WP_User ) ? $current_user->user_email : '';

	// The host may pick a different address right here: the profile address is often the one
	// that never receives the confirmation, and until now there was no way to correct it.
	$email = isset( $_POST['wi_fs_resend_email'] ) ? sanitize_email( wp_unslash( $_POST['wi_fs_resend_email'] ) ) : '';
	if ( '' === $email ) {
		$email = $profile_email;
	}

	if ( ! is_email( $email ) ) {
		wp_safe_redirect( wi_freemius_resend_confirmation_redirect( 'invalid_email' ) );
		exit;
	}

	$cooldown_key = 'wi_fs_resend_confirmation_' . get_current_user_id();
	if ( get_transient( $cooldown_key ) ) {
		wp_safe_redirect( wi_freemius_resend_confirmation_redirect( 'cooldown' ) );
		exit;
	}

	// The host explicitly chose this address, so keep the WP profile in sync: the pending
	// banner reads its email from there, and a later resend must keep using the working inbox.
	if ( $current_user instanceof WP_User && $email !== $profile_email ) {
		add_filter( 'send_email_change_email', '__return_false' );
		// Gegenpruefung 11.11.: derselbe Haken (inc/wi-optin-account-sync.php) haengt an
		// profile_update und wuerde die Adresse schon pushen. Dann pusht der Aufruf unten ein
		// zweites Mal, und der Host bekommt zwei Mails oder eine Fehlermeldung. Deshalb hier
		// abschalten und danach genau einmal pushen.
		remove_action( 'profile_update', 'wi_optin_sync_freemius_account_email', 20 );
		wp_update_user( array(
			'ID'         => $current_user->ID,
			'user_email' => $email,
		) );
		add_action( 'profile_update', 'wi_optin_sync_freemius_account_email', 20, 2 );
		remove_filter( 'send_email_change_email', '__return_false' );
	}

	// Die Adresse, an die Freemius wirklich schickt, merken (Tobias 2026-11-12): die Karte und
	// das Banner im Zustand "Bestaetigung unterwegs" nennen danach diese Adresse und nicht mehr
	// die Profiladresse, die der Host nicht oeffnen kann.
	update_option( 'wi_optin_confirmation_email', $email, false );

	if ( function_exists( 'webinarignition_fs' ) ) {
		$fs     = webinarignition_fs();
		$target = wi_freemius_resend_needs_sdk_action( $fs, $email );

		if ( $target['sdk'] ) {
			// Gleiche Adresse: Freemius kann sie nicht erneut anschreiben. Gemessen am
			// 11.11.2026 an einer Free-Seite mit angelegtem, unbestaetigtem Konto: die
			// SDK-Aktion laeuft, aber es geht keine Mail raus, weil der Umfang fuer diesen
			// Aufruf fehlt, solange die Seite anonym ist. Deshalb hier KEIN "gesendet": der
			// ehrliche Weg ist eine andere Adresse, und das Feld dafuer steht direkt darueber.
			$status = 'other_address';
		} elseif ( $target['email'] && function_exists( 'wi_optin_push_email_to_freemius' ) ) {
			// Andere Adresse: die Bestaetigung gilt der neuen Adresse. Der Aufruf fordert sie
			// bei Freemius an (dieselbe Route wie beim Eintragen einer neuen Adresse).
			if ( wi_optin_push_email_to_freemius( $fs, $email ) ) {
				$status = 'sent';
				set_transient( $cooldown_key, 1, MINUTE_IN_SECONDS );
			}
		}

		if ( 'sent' === $status ) {
			// Ein negativer Token-Cache aus der Zeit davor darf den ersten Zug danach nicht
			// 5 Minuten lang blockieren (Tobias 2026-11-09).
			if ( function_exists( 'wi_ai_relay_token_invalidate' ) ) {
				wi_ai_relay_token_invalidate();
			}
			if ( function_exists( 'wi_ai_relay_notice_clear' ) ) {
				wi_ai_relay_notice_clear();
			}
		}
	}

	$target_url = wi_freemius_resend_confirmation_redirect( $status );
	// Meldung des erneuten Sendens vor der alten Meldung aus dem Eintragen.
	$target_url = remove_query_arg( 'wi_optin_capture', $target_url );
	wp_safe_redirect( $target_url );
	exit;
}
add_action( 'admin_post_wi_freemius_resend_confirmation', 'wi_freemius_handle_resend_confirmation' );

function wi_freemius_resend_confirmation_message( $email ) {
	if ( empty( $_GET['wi_fs_resend'] ) ) {
		return '';
	}

	$status = sanitize_key( wp_unslash( $_GET['wi_fs_resend'] ) );
	switch ( $status ) {
		case 'sent':
			// The address is already shown in the banner and the editable field above, so the
			// status stays short; the member login moved to the card's PS line.
			return __( 'Confirmation email resent. Please check your inbox and spam folder.', 'webinar-ignition' );
		case 'cooldown':
			return __( 'Please wait a minute before requesting another confirmation email.', 'webinar-ignition' );
		case 'other_address':
			// Ehrlich statt "gesendet" (Tobias 2026-11-11): dieselbe Adresse kann nicht erneut
			// angeschrieben werden, eine andere sofort. Bewusst KEIN neuer Satz: genommen wird
			// der vorhandene Satz aus dem Eintragen der Adresse, der in allen 26 Sprachen
			// uebersetzt ist und genau den naechsten Schritt nennt. Ein neuer Satz waere hier
			// eine englische Insel in 25 Sprachen.
			return __( 'Thanks. Check your inbox and confirm to connect your site.', 'webinar-ignition' );
		case 'invalid_email':
			return __( 'Your WordPress admin email address is invalid. Please update your profile email and try again.', 'webinar-ignition' );
		case 'not_pending':
			return __( 'The Freemius confirmation is no longer pending.', 'webinar-ignition' );
		case 'error':
			return __( 'Freemius could not resend the confirmation email right now. Please try again.', 'webinar-ignition' );
	}

	return '';
}
