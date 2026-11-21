<?php
/**
 * Wegwerf-Adressen: ein Tor vor Freemius (Entscheidung B, Tobias 2026-11-21).
 *
 * WARUM: Freemius lehnt manche Adressen selbst ab, aber erst nach dem Absenden und mit einem
 * Satz, der eine Mail behauptet, die nicht kommt. Die Liste der Wegwerf-Postfaecher ist
 * oeffentlich und gepflegt, also entscheiden wir vorher. Das ist billiger und ehrlicher.
 *
 * ENTSCHEIDUNG B: blockieren, aber der Admin kann EINMAL ausdruecklich fortsetzen. Grund,
 * gemessen am 21.11.: die Liste enthaelt auch echte Adressen (`sify.com`, `21cn.com`, beide
 * seit 1999 registriert). Ein hartes Nein ohne Ausweg schloesse solche Hosts dauerhaft aus.
 *
 * KEINE ZWEITE LISTE: die Daten stehen in inc/data/wi-disposable-domains.php, erzeugt von
 * scripts/wi-disposable-domains-build.php. Geladen wird die Datei erst beim ersten Pruefen
 * (lazy), damit jeder andere Aufruf nichts kostet. Gemessen 21.11.: 10.400 Eintraege,
 * 1,1 ms Laden, rund 2 MB Speicher, nur auf dem einen Request, der prueft.
 *
 * VERGLEICH IST EXAKT: nur die Domain, kein Elternname, keine Subdomain. Die Liste hat 1.390
 * Subdomains und Gruppieren ueber den Elternnamen ergibt Unsinn (`co.uk` mit 74 Eintraegen).
 * Grenze: `x@sub.yopmail.com` kommt hier durch; das Freemius-Etikett bleibt dort das zweite Netz.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

if ( ! function_exists( 'wi_disposable_domains' ) ) {
	/**
	 * Die Liste als Nachschlagefeld, einmal je Request geladen.
	 *
	 * Fehlt die Datei, ist die Liste leer: dann greift nur das Freemius-Etikett. Kein Fatal,
	 * der Opt-in bleibt benutzbar.
	 *
	 * @return array<string,bool> Domain => true.
	 */
	function wi_disposable_domains() {
		static $map = null;
		if ( null !== $map ) {
			return $map;
		}
		$file = WEBINARIGNITION_PATH . 'inc/data/wi-disposable-domains.php';
		$map  = array();
		if ( is_readable( $file ) ) {
			$loaded = include $file;
			if ( is_array( $loaded ) ) {
				$map = $loaded;
			}
		}
		return $map;
	}
}

if ( ! function_exists( 'wi_disposable_email_domain' ) ) {
	/**
	 * Die Domain einer Adresse, klein, ohne Punkt am Ende.
	 *
	 * @param string $email Adresse.
	 * @return string Leer, wenn die Adresse keine Domain hat.
	 */
	function wi_disposable_email_domain( $email ) {
		$email = (string) $email;
		if ( false === strpos( $email, '@' ) ) {
			return '';
		}
		$parts  = explode( '@', $email );
		$domain = strtolower( trim( (string) end( $parts ) ) );
		return rtrim( $domain, '.' );
	}
}

if ( ! function_exists( 'wi_optin_email_is_disposable' ) ) {
	/**
	 * Steht die Domain der Adresse auf der Wegwerf-Liste?
	 *
	 * Der Filter `wi_optin_email_is_disposable` ist der eine Weg fuer Tests und fuer einen
	 * Betreiber, der eine Domain bewusst erlaubt. Im Produkt wird er nicht benutzt.
	 *
	 * @param string $email Adresse.
	 * @return bool
	 */
	function wi_optin_email_is_disposable( $email ) {
		$domain = wi_disposable_email_domain( sanitize_email( (string) $email ) );
		if ( '' === $domain ) {
			return false;
		}
		$map = wi_disposable_domains();
		$is  = isset( $map[ $domain ] );

		/**
		 * Eine Domain aus der Liste doch zulassen, oder eine eigene ergaenzen.
		 *
		 * @param bool   $is     Steht sie auf der Liste?
		 * @param string $domain Die Domain der Adresse.
		 * @param string $email  Die Adresse (fuer Protokolle nicht benutzen).
		 */
		return (bool) apply_filters( 'wi_optin_email_is_disposable', $is, $domain, (string) $email );
	}
}

if ( ! function_exists( 'wi_optin_disposable_override_key' ) ) {
	/**
	 * Der Schluessel des gemerkten Fortsetzens, je Host (Entscheidung B).
	 *
	 * Warum gemerkt und nicht nur ein Formularfeld: der Admin setzt einmal bewusst fort, dann
	 * geht die Mail raus, und danach steht in der Karte "Resend confirmation email". Ein
	 * zweiter Klick darauf wuerde ohne diesen Merker wieder an derselben Stelle scheitern, an
	 * der er gerade ausdruecklich vorbeigegangen ist.
	 *
	 * @return string
	 */
	function wi_optin_disposable_override_key() {
		return 'wi_optin_disposable_ok_' . (int) get_current_user_id();
	}
}

if ( ! function_exists( 'wi_optin_disposable_override_remember' ) ) {
	/**
	 * Das ausdrueckliche Fortsetzen fuer eine Adresse merken.
	 *
	 * @param string $email Adresse.
	 * @return void
	 */
	function wi_optin_disposable_override_remember( $email ) {
		$email = strtolower( (string) sanitize_email( (string) $email ) );
		if ( '' === $email ) {
			return;
		}
		set_transient(
			wi_optin_disposable_override_key(),
			array(
				'email' => $email,
				'at'    => time(),
			),
			15 * MINUTE_IN_SECONDS
		);
	}
}

if ( ! function_exists( 'wi_optin_disposable_override_active' ) ) {
	/**
	 * Hat dieser Host fuer genau diese Adresse ausdruecklich fortgesetzt?
	 *
	 * Nur fuer Admins, nur fuer die gemerkte Adresse, nur 15 Minuten. Ein neuer Absenden ohne
	 * Haken ist damit kein Fortsetzen, sondern ein neuer Versuch.
	 *
	 * @param string $email Adresse.
	 * @return bool
	 */
	function wi_optin_disposable_override_active( $email ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		$email = strtolower( (string) sanitize_email( (string) $email ) );
		if ( '' === $email ) {
			return false;
		}
		$state = get_transient( wi_optin_disposable_override_key() );
		if ( ! is_array( $state ) || empty( $state['email'] ) ) {
			return false;
		}
		return strtolower( (string) $state['email'] ) === $email;
	}
}

if ( ! function_exists( 'wi_optin_disposable_may_pass' ) ) {
	/**
	 * Darf diese Adresse trotz Listentreffer weiter? EINE Stelle fuer alle Wege
	 * (Gegenpruefung 21.11.2026: Karte, Erneut senden, Push, alte Domain-Pruefung).
	 *
	 * Weiter geht es nur mit ausdruecklichem Fortsetzen im selben Absenden (nur Admins) oder
	 * mit einem Merker fuer genau diese Adresse. `true` heisst nicht "Adresse ist gut",
	 * sondern "dieser Weg darf sie jetzt an Freemius geben".
	 *
	 * @param string $email            Adresse.
	 * @param bool   $allow_disposable Der Haken stand im selben Absenden.
	 * @return bool
	 */
	function wi_optin_disposable_may_pass( $email, $allow_disposable = false ) {
		if ( ! wi_optin_email_is_disposable( $email ) ) {
			return true;
		}
		return ( true === $allow_disposable && current_user_can( 'manage_options' ) )
			|| wi_optin_disposable_override_active( $email );
	}
}

if ( ! function_exists( 'wi_optin_disposable_override_forget' ) ) {
	/**
	 * Den Merker wegwerfen, weil die Seite verbunden ist.
	 *
	 * @return void
	 */
	function wi_optin_disposable_override_forget() {
		delete_transient( wi_optin_disposable_override_key() );
	}
}

if ( ! function_exists( 'wi_optin_disposable_override_log' ) ) {
	/**
	 * Eine Zeile ins PHP-Error-Log, wenn ein Admin an einem Listentreffer vorbeigeht.
	 *
	 * Nur die Domain, nie die ganze Adresse: die Zeile soll den Fall wiederfinden lassen, nicht
	 * ein Postfach mitschreiben.
	 *
	 * @param string $email Adresse.
	 * @return void
	 */
	function wi_optin_disposable_override_log( $email ) {
		error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			sprintf(
				'WI opt-in: Wegwerf-Adresse ausdruecklich fortgesetzt. domain=%s user=%d',
				wi_disposable_email_domain( (string) $email ),
				(int) get_current_user_id()
			)
		);
	}
}
