<?php
/**
 * Sandbox opt-in email capture.
 *
 * Sandbox installs (TasteWP, InstaWP, Playground) and dead profile mails used to hide the
 * opt-in card entirely. Instead we keep the card and offer a real email field so the
 * Freemius confirmation reaches an inbox the user can actually open.
 *
 * P90 #A1060 (diagnose), #A1062 (sandbox/capture helpers), #A1063 (admin_post handler).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_optin_str_ends_with' ) ) {
	/**
	 * PHP 7.4-safe suffix check (str_ends_with is PHP 8+).
	 */
	function wi_optin_str_ends_with( $haystack, $needle ) {
		$haystack = (string) $haystack;
		$needle   = (string) $needle;
		$len      = strlen( $needle );
		if ( 0 === $len ) {
			return true;
		}
		return substr( $haystack, - $len ) === $needle;
	}
}

if ( ! function_exists( 'wi_optin_email_capture_enabled' ) ) {
	/**
	 * Feature flag. Option wi_optin_email_capture defaults on, filter allows mu-plugin override.
	 *
	 * @return bool
	 */
	function wi_optin_email_capture_enabled() {
		// String "0" must disable ( (bool) "0" is true in PHP ).
		$enabled = ( '0' !== (string) get_option( 'wi_optin_email_capture', '1' ) );
		return (bool) apply_filters( 'wi_optin_email_capture_enabled', $enabled );
	}
}

if ( ! function_exists( 'wi_optin_is_sandbox_host' ) ) {
	/**
	 * Is the current (or given) host a WordPress sandbox environment?
	 *
	 * Empty on purpose (Tobias 2026-11-12): a sandbox is the test bed for the host journey, so
	 * it has to behave exactly like a real host. No host name is special any more, neither a
	 * playground (TasteWP, InstaWP, Playground) nor localhost, and the opt-in card therefore no
	 * longer says "This site uses a temporary address" for them. What still asks for an address
	 * is the profile mail itself (wi_optin_profile_email_is_dead), on every host alike.
	 *
	 * The Freemius playground anonymous mode is switched off for the same reason in
	 * webinarignition.php (fs_playground_anonymous_mode_webinar-ignition).
	 *
	 * The filter stays, so a developer can put a host back on the list for a single test.
	 *
	 * @param string $host Optional host. Defaults to HTTP_HOST.
	 * @return bool
	 */
	function wi_optin_is_sandbox_host( $host = '' ) {
		if ( '' === $host ) {
			$host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		}
		$host = strtolower( $host );
		if ( false !== strpos( $host, ':' ) ) {
			$host = substr( $host, 0, strpos( $host, ':' ) );
		}

		$is_sandbox = false;
		$sandbox_hosts = (array) apply_filters( 'wi_optin_sandbox_hosts', array() );
		if ( '' !== $host ) {
			foreach ( $sandbox_hosts as $domain ) {
				$domain = strtolower( trim( (string) $domain ) );
				if ( '' === $domain ) {
					continue;
				}
				// Exact and suffix matches only, no substring match on "local" (old yield-loss bug).
				if ( $host === $domain || wi_optin_str_ends_with( $host, '.' . $domain ) || wi_optin_str_ends_with( $host, '-' . $domain ) ) {
					$is_sandbox = true;
					break;
				}
			}
		}

		return (bool) apply_filters( 'wi_optin_is_sandbox_host', $is_sandbox, $host );
	}
}

if ( ! function_exists( 'wi_optin_email_is_sandbox_domain' ) ) {
	/**
	 * Does the email use a temporary sandbox domain? Never a valid capture target.
	 *
	 * @param string $email Email address.
	 * @return bool
	 */
	function wi_optin_email_is_sandbox_domain( $email ) {
		$email = sanitize_email( (string) $email );
		if ( ! is_email( $email ) ) {
			return false;
		}
		$parts  = explode( '@', $email );
		$domain = strtolower( trim( (string) end( $parts ) ) );
		if ( '' === $domain ) {
			return false;
		}
		$deny = array( 'tastewp.com', 'instawp.co', 'instawp.link', 'instawp.xyz', 'playground.wordpress.net' );
		foreach ( $deny as $d ) {
			if ( $domain === $d || wi_optin_str_ends_with( $domain, '.' . $d ) ) {
				return true;
			}
		}
		if ( 'local' === $domain || wi_optin_str_ends_with( $domain, '.local' ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_optin_profile_email_is_dead' ) ) {
	/**
	 * Is the given profile email unreachable (empty, malformed, sandbox domain, or MX/A/AAAA fail)?
	 *
	 * @param string $email Email address.
	 * @return bool
	 */
	function wi_optin_profile_email_is_dead( $email ) {
		$email = sanitize_email( (string) $email );
		if ( ! is_email( $email ) ) {
			return true;
		}
		if ( wi_optin_email_is_sandbox_domain( $email ) ) {
			return true;
		}
		if ( function_exists( 'wi_mail_email_domain_check' ) ) {
			$check = wi_mail_email_domain_check( $email );
			if ( is_array( $check ) && empty( $check['valid'] ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_optin_profile_email_adopt' ) ) {
	/**
	 * Die bestaetigte Adresse wird die Profiladresse, aber erst NACH `verified` (B4, 21.11.2026).
	 *
	 * WARUM der Umzug: bis 21.11. schrieb der Absende-Weg die eingetippte Adresse sofort ins
	 * Profil, sobald Freemius mit `new_sent` oder `site_pending` antwortete. Das ist eine
	 * Behauptung, kein Beleg: die Bestaetigung war zu dem Zeitpunkt nicht da. Wer sich
	 * vertippte und eine Wegwerf-Adresse erwischte, hatte sie damit als Admin-Adresse, und die
	 * Seite verlor ihr echtes Postfach. Gemessen am 21.11. an einer Freemius-Antwort, die
	 * `verified` erst zwei Minuten spaeter wurde.
	 *
	 * DIE REGEL bleibt dieselbe wie am 09.11. (sichere Fassung): eine gesunde Anmeldeadresse
	 * wird nie umbenannt, nur eine tote. Die neue Adresse muss echt sein und darf niemandem
	 * sonst gehoeren.
	 *
	 * Wer umzieht (Gegenpruefung 21.11.2026, ROT 3): genau der Nutzer, der den Opt-in eingetragen
	 * hat. Seine Kennung merken das Eintragen und das erneute Senden in
	 * `wi_optin_confirmation_user`; der Uebergang liest sie und loescht sie danach. Welcher Admin
	 * gerade angemeldet ist, spielt keine Rolle mehr: bis heute nahm die Funktion den aktuellen
	 * Nutzer mit Rueckfall auf den ersten Administrator, und auf einer Agentur-Seite konnte
	 * Admin B die von Admin A bestaetigte Adresse bekommen. Gemerkt werden Kennung und Adresse
	 * zusammen, damit zwei offene Vorgaenge sich nicht mischen. Grenze, ehrlich: kommt die
	 * Bestaetigung ohne Absenden ueber die Karte (etwa ein Webhook auf einer frisch
	 * verbundenen Seite), steht keine Kennung da, und es wird nichts umgestellt. Dann bleibt
	 * die bisherige Profiladresse stehen; das ist der harmlose Fall.
	 *
	 * @param string $email Die bei Freemius bestaetigte Adresse.
	 * @return bool Wurde das Profil umgestellt?
	 */
	function wi_optin_profile_email_adopt( $email = '' ) {
		$email = sanitize_email( (string) $email );
		if ( ! is_email( $email ) ) {
			return false;
		}
		if ( wi_optin_email_is_sandbox_domain( $email ) ) {
			return false;
		}
		// B (21.11.2026): eine Adresse aus der Wegwerf-Liste wird nie zur Admin-Adresse.
		if ( function_exists( 'wi_optin_email_is_disposable' ) && wi_optin_email_is_disposable( $email ) ) {
			return false;
		}

		// Die alte Adresse wird FRISCH aus der Datenbank gelesen, nicht aus dem angemeldeten
		// Objekt: nach einem `wp_update_user()` in derselben Anfrage traegt das gemerkte Objekt
		// noch die alte Adresse, und der Riegel "eine gesunde Adresse bleibt" waere dann blind
		// (am 21.11. in einer Sonde genau so passiert).
		//
		// Gegenpruefung 21.11.2026 (ROT 3): umbenannt wird genau der Nutzer, der den Opt-in
		// eingetragen hat, nicht der Admin, der zuerst den Assistenten oeffnet. Bis heute stand
		// hier `get_current_user_id()` mit Rueckfall auf den ersten Administrator: auf einer
		// Agentur-Seite konnte Admin B damit die von Admin A bestaetigte Adresse bekommen.
		// Die Kennung merkt das Eintragen und das erneute Senden, zusammen mit der Adresse, fuer
		// die sie gilt (Gegenpruefung 21.11.2026, GELB): A sendet X, B sendet Y, dann wird X
		// bestaetigt. Ohne die Adresse im Merker benennte die Funktion B auf X um. Ist nichts
		// gemerkt oder passt die Adresse nicht, passiert nichts.
		$wi_pending = get_option( 'wi_optin_confirmation_user', array() );
		if ( ! is_array( $wi_pending ) || empty( $wi_pending['user'] ) ) {
			return false;
		}
		$wi_pending_email = isset( $wi_pending['email'] ) ? sanitize_email( (string) $wi_pending['email'] ) : '';
		if ( $wi_pending_email !== $email ) {
			return false;
		}
		$user_id = (int) $wi_pending['user'];
		if ( $user_id <= 0 ) {
			return false;
		}
		$user = get_userdata( $user_id );
		if ( ! ( $user instanceof WP_User ) || ! $user->ID ) {
			return false;
		}

		$old = (string) $user->user_email;
		if ( $email === $old ) {
			return false;
		}
		// Nur eine tote Adresse wird ersetzt (Tobias 2026-09-11, sichere Fassung).
		if ( ! wi_optin_profile_email_is_dead( $old ) ) {
			return false;
		}
		$owner = email_exists( $email );
		if ( $owner && (int) $owner !== (int) $user->ID ) {
			return false;
		}

		// Kein "deine Adresse hat sich geaendert" an ein Postfach, das nicht mehr existiert.
		add_filter( 'send_email_change_email', '__return_false' );
		$result = wp_update_user(
			array(
				'ID'         => $user->ID,
				'user_email' => $email,
			)
		);
		remove_filter( 'send_email_change_email', '__return_false' );

		return ! is_wp_error( $result );
	}
}
// Nach dem Leeren der Merker (Prioritaet 10), damit die bestaetigte Adresse noch da ist.
add_action( 'wi_agent_site_verified', 'wi_optin_profile_email_adopt', 20 );

if ( ! function_exists( 'wi_optin_confirmation_email' ) ) {
	/**
	 * Die Adresse, an die die Freemius-Bestaetigung gegangen ist.
	 *
	 * Tobias 2026-11-12, gemessen auf einer TasteWP-Seite: Die Adresskarte trug
	 * catch@wp2leads.com ein, die Mail ging dorthin, die Karte im Zustand "Bestaetigung
	 * unterwegs" sagte aber license@saleswonder.biz, weil sie die Profiladresse druckte.
	 * Der Host suchte im falschen Postfach.
	 *
	 * Ohne Eintragen ueber die Karte ist die Profiladresse die richtige; dann bleibt es bei ihr.
	 *
	 * @return string Adresse, oder '' wenn keine bekannt ist.
	 */
	function wi_optin_confirmation_email() {
		$stored = sanitize_email( (string) get_option( 'wi_optin_confirmation_email', '' ) );
		if ( '' !== $stored && is_email( $stored ) ) {
			return $stored;
		}
		$user = wp_get_current_user();
		return ( $user instanceof WP_User ) ? (string) $user->user_email : '';
	}
}

if ( ! function_exists( 'wi_optin_status_normalize' ) ) {
	/**
	 * Die EINE Stelle, die alte Statusnamen auf die drei Namen von Plan 43 abbildet
	 * (Tobias 2026-11-18).
	 *
	 * Warum: `sent`, `pending_existing` und `pending_rejected` stehen in gespeicherten
	 * Optionen, in Adressen (`?wi_optin_capture=`) und in der Weiterleitung eines alten
	 * Browserfensters. Jede Lesestelle laeuft deshalb hier durch, statt die alten Namen
	 * selbst zu kennen. Neue Namen gehen unveraendert durch; unbekannte auch, damit der
	 * Aufrufer entscheiden kann, was er damit tut.
	 *
	 * @param string $status Beliebiger Statusname.
	 * @return string new_sent | site_pending | address_flagged | connected | invalid | sandbox_domain | disposable_domain | error | unveraendert.
	 */
	function wi_optin_status_normalize( $status ) {
		$status = trim( (string) $status );
		$map    = array(
			// 18.11.2026: die neuen Namen und ihre Vorgaenger aus Plan 40 und 41.
			'sent'             => 'new_sent',
			'pending_existing' => 'site_pending',
			// `pending_rejected` war unser Name fuer "Freemius hat die Adresse abgelehnt"
			// (18.11.2026). Das ist derselbe Fall wie `address_flagged`, also derselbe Name.
			'pending_rejected' => 'address_flagged',
		);
		return isset( $map[ $status ] ) ? $map[ $status ] : $status;
	}
}

if ( ! function_exists( 'wi_optin_last_status_write' ) ) {
	/**
	 * Der Stand der letzten Bestaetigung, an EINER Stelle geschrieben (Plan 43, Tobias 2026-11-17).
	 *
	 * Warum es ihn gibt: drei Flaechen sagten "the email we sent to ...", auch wenn fuer eine
	 * Adresse mit bestehendem Freemius-Konto gar keine Mail rausging. Sie brauchen den Stand,
	 * also hinterlaesst ihn der Weg, der ihn kennt: das Eintragen der Adresse und das erneute
	 * Senden. 'connected' loescht ihn, damit eine verbundene Seite ihn nicht mitschleppt.
	 *
	 * `address_flagged` wird geschrieben: Leiste, Panel und Lizenz-Hinweis lesen ihn und sagen
	 * dann den Satz dazu. Das Etikett heisst NICHT, dass nichts rausging (21.11.2026 berichtigt:
	 * Freemius' eigene Meldung nennt eine Bestaetigungsmail, und sie kam an).
	 *
	 * @param string $status new_sent | site_pending | address_flagged | connected | alte Namen | alles andere (unberuehrt).
	 * @return void
	 */
	function wi_optin_last_status_write( $status ) {
		$status = wi_optin_status_normalize( $status );
		if ( 'connected' === $status ) {
			delete_option( 'wi_optin_last_status' );
			return;
		}
		if ( in_array( $status, array( 'new_sent', 'site_pending', 'address_flagged' ), true ) ) {
			update_option( 'wi_optin_last_status', $status, false );
		}
	}
}

if ( ! function_exists( 'wi_optin_last_status' ) ) {
	/**
	 * Der gemerkte Stand, gelesen an EINER Stelle (Plan 43d, Tobias 2026-11-18).
	 *
	 * Leiste, Panel und Lizenz-Hinweis lasen die Option bisher selbst und kannten nur die
	 * alten Namen. Jetzt lesen sie hier, und alte Werte kommen schon uebersetzt heraus.
	 *
	 * @return string new_sent | site_pending | address_flagged | connected | '' wenn nichts gemerkt ist.
	 */
	function wi_optin_last_status() {
		return wi_optin_status_normalize( (string) get_option( 'wi_optin_last_status', '' ) );
	}
}

if ( ! function_exists( 'wi_optin_last_pending_status' ) ) {
	/**
	 * Welcher der beiden offenen Faelle steht im Merker? (18.11.2026)
	 *
	 * Leiste und Panel fragen "ist eine Mail zu erwarten" und drucken dann den Satz aus
	 * `wi_optin_email_capture_status_text`. Sie brauchen den richtigen der beiden Status,
	 * sonst zeigt eine abgelehnte Adresse den Satz fuer "Adresse bekannt". Alles andere als
	 * die zwei offenen Faelle faellt auf `site_pending` zurueck: das ist der Satz, den
	 * diese Flaechen vorher immer zeigten.
	 *
	 * @return string site_pending | address_flagged
	 */
	function wi_optin_last_pending_status() {
		$status = wi_optin_last_status();
		return in_array( $status, array( 'site_pending', 'address_flagged' ), true ) ? $status : 'site_pending';
	}
}

if ( ! function_exists( 'wi_optin_last_status_clear' ) ) {
	/**
	 * Den Stand loeschen, weil die Seite bestaetigt ist (Plan 43).
	 *
	 * Haengt an `wi_agent_site_verified`, dem einen Uebergang fuer "Adresse bestaetigt"
	 * (inc/wi-ai-relay-auth.php:1290). Auch der Freemius-Klick landet dort.
	 *
	 * @return void
	 */
	function wi_optin_last_status_clear() {
		delete_option( 'wi_optin_last_status' );
	}
}
add_action( 'wi_agent_site_verified', 'wi_optin_last_status_clear' );

if ( ! function_exists( 'wi_optin_confirmation_mail_expected' ) ) {
	/**
	 * Ist fuer die gemerkte Adresse eine Bestaetigungsmail zu erwarten? (21.11.2026: immer ja)
	 *
	 * Bis 21.11. stand hier "nein bei `address_flagged`". Der Grund war falsch: Freemius'
	 * eigene Meldung sagt "You should receive a confirmation email"
	 * (vendor/freemius/includes/class-freemius.php:6766), und am 21.11. kam die Mail an
	 * `sadbronze@euploading.com` an, waehrend wir `address_flagged` meldeten. Ein Etikett von
	 * Freemius ist kein Beweis, dass nichts rausging; nur ein Fehler ist einer. Die Funktion
	 * bleibt als EINE Lesestelle, damit Leiste und Panel nicht selbst raten.
	 *
	 * @return bool
	 */
	function wi_optin_confirmation_mail_expected() {
		return true;
	}
}

if ( ! function_exists( 'wi_optin_needs_capture' ) ) {
	/**
	 * Should the opt-in card render the email capture field?
	 * True on sandbox hosts or when the WP profile email is dead, while the feature is enabled.
	 *
	 * @param string|null $profile_email Optional profile email; resolved from current user when null.
	 * @return bool
	 */
	function wi_optin_needs_capture( $profile_email = null ) {
		if ( ! wi_optin_email_capture_enabled() ) {
			return false;
		}
		if ( wi_optin_is_sandbox_host() ) {
			return true;
		}
		if ( null === $profile_email ) {
			$user          = wp_get_current_user();
			$profile_email = ( $user instanceof WP_User ) ? $user->user_email : '';
		}
		return wi_optin_profile_email_is_dead( $profile_email );
	}
}

if ( ! function_exists( 'wi_optin_needs_email_capture' ) ) {
	/**
	 * Alias for wi_optin_needs_capture() so both template naming variants resolve.
	 *
	 * @param string|null $profile_email Optional profile email.
	 * @return bool
	 */
	function wi_optin_needs_email_capture( $profile_email = null ) {
		return wi_optin_needs_capture( $profile_email );
	}
}

if ( ! function_exists( 'wi_optin_email_capture_diagnose' ) ) {
	/**
	 * P0 #A1060 staging diagnose. WP-CLI friendly:
	 *   wp eval 'print_r( wi_optin_email_capture_diagnose() );'
	 * Documents host / email / anonymous / pending state as a QA baseline.
	 *
	 * @return array
	 */
	function wi_optin_email_capture_diagnose() {
		$host  = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		$user  = wp_get_current_user();
		$email = ( $user instanceof WP_User ) ? $user->user_email : '';

		$out = array(
			'host'               => $host,
			'is_sandbox_host'    => wi_optin_is_sandbox_host( $host ),
			'capture_enabled'    => wi_optin_email_capture_enabled(),
			'profile_email'      => $email,
			'profile_email_dead' => wi_optin_profile_email_is_dead( $email ),
			'domain_check'       => function_exists( 'wi_mail_email_domain_check' ) ? wi_mail_email_domain_check( $email ) : null,
			'needs_capture'      => wi_optin_needs_capture( $email ),
		);

		if ( function_exists( 'webinarignition_fs' ) ) {
			$fs = webinarignition_fs();
			if ( is_object( $fs ) ) {
				$out['fs_is_anonymous']      = method_exists( $fs, 'is_anonymous' ) ? (bool) $fs->is_anonymous() : null;
				$out['fs_is_pending']        = method_exists( $fs, 'is_pending_activation' ) ? (bool) $fs->is_pending_activation() : null;
				$out['fs_is_registered']     = method_exists( $fs, 'is_registered' ) ? (bool) $fs->is_registered() : null;
				$out['fs_is_trial_utilized'] = method_exists( $fs, 'is_trial_utilized' ) ? (bool) $fs->is_trial_utilized() : null;
			}
		}

		return $out;
	}
}

if ( ! function_exists( 'wi_optin_email_capture_redirect' ) ) {
	function wi_optin_email_capture_redirect( $status ) {
		// Zurueck auf die Seite, auf der das Formular stand (Karte im Assistenten, Karte auf der
		// Liste, Overlay): der Status gehoert dorthin, wo der Host ihn liest, statt ihn in ein
		// anderes Dashboard zu werfen (Tobias 2026-11-09, Karte im Assistenten). Ohne
		// brauchbaren Referer bleibt das Dashboard das Ziel wie bisher.
		$target = wp_get_referer();
		if ( ! $target ) {
			$target = admin_url( 'admin.php?page=webinarignition-dashboard' );
		}
		$target = remove_query_arg( 'wi_optin_capture', $target );
		return add_query_arg(
			'wi_optin_capture',
			rawurlencode( $status ),
			$target
		);
	}
}

if ( ! function_exists( 'wi_optin_result_is_user_exist' ) ) {
	/**
	 * OPTIN-31: meldet Freemius, dass die Adresse schon ein Konto hat? Der Code kommt als
	 * Fehlerobjekt aus opt_in() (POST auf /action/service/user/install/).
	 *
	 * @param mixed $result Rueckgabe von opt_in().
	 * @return bool
	 */
	function wi_optin_result_is_user_exist( $result ) {
		return is_object( $result )
			&& isset( $result->error )
			&& is_object( $result->error )
			&& isset( $result->error->code )
			&& 'user_exist' === (string) $result->error->code;
	}
}

if ( ! function_exists( 'wi_optin_install_with_existing_account' ) ) {
	/**
	 * OPTIN-31: die Adresse hat bei Freemius schon ein Konto. Statt eines Fehlers nimmt das
	 * Plugin dieses Konto und ordnet die Seite ihm zu. Das SDK kann das selbst
	 * (install_with_user), es braucht nur das Benutzerobjekt zu dieser Adresse.
	 *
	 * @param object $fs    Freemius-Instanz des Plugins.
	 * @param string $email Die eingetragene Adresse.
	 * @return mixed Ergebnis wie opt_in(): Wahr, Wahrheitswert oder Fehlerobjekt.
	 */
	function wi_optin_install_with_existing_account( $fs, $email ) {
		if ( ! is_object( $fs ) || ! method_exists( $fs, 'install_with_user' ) ) {
			return false;
		}
		if ( ! class_exists( 'Freemius' ) || ! method_exists( 'Freemius', '_get_user_by_email' ) ) {
			return false;
		}
		$fs_user = Freemius::_get_user_by_email( $email );
		if ( ! is_object( $fs_user ) ) {
			return false;
		}
		// redirect false: der Handler leitet selbst weiter, mit seinem eigenen Status.
		return $fs->install_with_user( $fs_user, false, false, false, true );
	}
}

if ( ! function_exists( 'wi_optin_freemius_knows_email' ) ) {
	/**
	 * Kennt Freemius diese Adresse lokal? (Messung 18.11.2026, Plan 43 Regel 6)
	 *
	 * `_get_user_by_email()` liest nur `get_all_users()` (class-freemius.php:10354, Suche
	 * :16543-16553), also die lokale Kontoliste. Auf einer frischen Seite ist sie leer, der
	 * Retry nach `user_exist` gibt `false`, die zweite Anfrage entsteht nie. Deshalb ist das
	 * Ergebnis hier die eine Wahrheit fuer Regel 6.
	 *
	 * @param string $email Die abgeschickte Adresse.
	 * @return bool|null true = Konto lokal da, false = nicht da, null = nicht entscheidbar.
	 */
	function wi_optin_freemius_knows_email( $email ) {
		$email = (string) sanitize_email( (string) $email );
		if ( '' === $email || ! class_exists( 'Freemius' ) || ! method_exists( 'Freemius', '_get_user_by_email' ) ) {
			return null;
		}
		try {
			$fs_user = Freemius::_get_user_by_email( $email );
		} catch ( Throwable $e ) {
			return null;
		}
		return is_object( $fs_user );
	}
}

/*
 * Plan 43a (Tobias 2026-11-18): die rohe Antwort lesen, bevor das SDK sie wegwirft.
 *
 * Das SDK merkt sich den Verdachtshaken nicht (`set_pending_confirmation`,
 * vendor/freemius/includes/class-freemius.php:17908) und gibt `install_secret_key` nicht
 * zurueck. Beide stehen nur im Rumpf der Antwort. Deshalb ein einmaliger Filter auf
 * `http_response` um die zwei Aufrufe, mit `try`/`finally` und `remove_filter` im `finally`.
 *
 * Gemerkt werden der Pfad und zwei Boolesche Werte. Nie der Rumpf, nie ein Schluessel.
 */

if ( ! function_exists( 'wi_optin_install_probe_path' ) ) {
	/**
	 * Welcher der zwei POST-Pfade ist diese Adresse? (Plan 43a)
	 *
	 * Pfad zuerst, Feld danach: `/plugins/{id}/installs.json` ist `install_with_user`,
	 * `/action/service/user/install/` ist `opt_in`. Die Reihenfolge ist Pflicht, weil
	 * "installs" das Wort "install" enthaelt.
	 *
	 * @param string $url Aufgerufene Adresse.
	 * @return string installs | install | '' (andere Adresse).
	 */
	function wi_optin_install_probe_path( $url ) {
		$path = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
		if ( '' === $path ) {
			return '';
		}
		if ( false !== strpos( $path, '/installs.json' ) ) {
			return 'installs';
		}
		if ( false !== strpos( $path, '/install' ) ) {
			return 'install';
		}
		return '';
	}
}

if ( ! function_exists( 'wi_optin_install_probe_start' ) ) {
	/**
	 * Die Sonde anschalten (Plan 43a).
	 *
	 * @return void
	 */
	function wi_optin_install_probe_start() {
		if ( ! isset( $GLOBALS['wi_optin_install_probe'] ) || empty( $GLOBALS['wi_optin_install_probe']['active'] ) ) {
			$GLOBALS['wi_optin_install_probe'] = array(
				'active'   => true,
				'path'     => '',
				'flagged'  => false,
				'install'  => false,
				'error'    => '',
				'requests' => 0,
			);
			add_filter( 'http_response', 'wi_optin_install_probe_read', 10, 3 );
		}
	}
}

if ( ! function_exists( 'wi_optin_install_probe_stop' ) ) {
	/**
	 * Die Sonde abschalten und ihren Stand zurueckgeben (Plan 43a). Laeuft im `finally`.
	 *
	 * @return array Der Stand, auch wenn nie ein Treffer kam.
	 */
	function wi_optin_install_probe_stop() {
		remove_filter( 'http_response', 'wi_optin_install_probe_read', 10 );
		$state = isset( $GLOBALS['wi_optin_install_probe'] ) && is_array( $GLOBALS['wi_optin_install_probe'] )
			? $GLOBALS['wi_optin_install_probe']
			: array();
		unset( $GLOBALS['wi_optin_install_probe'] );
		return array_merge(
			array(
				'active'   => false,
				'path'     => '',
				'flagged'  => false,
				'install'  => false,
				'error'    => '',
				'requests' => 0,
			),
			$state
		);
	}
}

if ( ! function_exists( 'wi_optin_install_probe_read' ) ) {
	/**
	 * Der Filter auf `http_response` (Plan 43a, dritter Prueflauf 20.11.).
	 *
	 * Nur POST, nur die zwei Pfade, nur die zwei Booleschen Werte. Jede andere Adresse geht
	 * unveraendert zurueck, die Antwort wird nie angefasst.
	 *
	 * Ein HTTP-Fehler ohne JSON-Rumpf (500 oder 503 mit HTML) setzt `error` aus dem Status.
	 * Ohne das faellt er auf den Pfadzweig und behauptet eine Mail, die nie rausging. Alles
	 * ausserhalb 200 bis 299 ist ein Fehler; ein 3xx ist keine Antwort auf diese zwei Pfade.
	 * Ein Rumpf ohne Objekt ist ebenfalls ein Fehler, auch ein leerer: beide Zielpfade
	 * antworten immer mit einem Objekt, und `opt_in()` gibt bei leerem Rumpf `false` zurueck
	 * (class-freemius.php:17264). Ein Fehlerrumpf zaehlt schon am Schluessel `error`; ein
	 * `code` darin ist die genauere Meldung.
	 *
	 * @param mixed  $response Antwort oder WP_Error.
	 * @param array  $args     Anfrage-Argumente.
	 * @param string $url      Aufgerufene Adresse.
	 * @return mixed Unveraenderte Antwort.
	 */
	function wi_optin_install_probe_read( $response, $args = array(), $url = '' ) {
		if ( empty( $GLOBALS['wi_optin_install_probe']['active'] ) ) {
			return $response;
		}
		$path = wi_optin_install_probe_path( $url );
		if ( '' === $path ) {
			return $response;
		}
		$method = is_array( $args ) && ! empty( $args['method'] ) ? strtoupper( (string) $args['method'] ) : '';
		if ( 'POST' !== $method ) {
			return $response;
		}

		$GLOBALS['wi_optin_install_probe']['requests']++;
		$GLOBALS['wi_optin_install_probe']['path'] = $path;

		$body = is_array( $response ) && isset( $response['body'] ) && is_string( $response['body'] )
			? $response['body']
			: '';
		$data = '' === $body ? null : json_decode( $body );
		$code = ( is_array( $response ) && isset( $response['response']['code'] ) )
			? (int) $response['response']['code']
			: 0;

		// Der Status zuerst: ein 500 mit HTML traegt keinen `error`-Schluessel, und ohne ihn
		// behauptete der Pfadzweig eine Mail. Alles ausserhalb 200 bis 299 ist ein Fehler,
		// auch ein 3xx: eine Umleitung ist keine Antwort auf diese zwei Pfade. Danach der
		// Fehlerrumpf, auch ohne `code`, dann ein Rumpf, den `json_decode` nicht als Objekt
		// liest. Diese zwei Pfade antworten immer mit einem Objekt; ein leerer Rumpf ist
		// deshalb ein Fehler.
		if ( $code < 200 || $code >= 300 ) {
			$error = $code > 0 ? 'http_' . $code : 'no_status';
		} elseif ( is_object( $data ) && isset( $data->error ) ) {
			$error = ( is_object( $data->error ) && isset( $data->error->code ) && is_scalar( $data->error->code ) && '' !== (string) $data->error->code )
				? (string) $data->error->code
				: 'error_body';
		} elseif ( ! is_object( $data ) ) {
			$error = 'unreadable_body';
		} else {
			$error = '';
		}

		// Der letzte Treffer zaehlt: der SSL-Rueckfall des SDK und der Retry nach `user_exist`
		// sind gleichwertig. Mit einem Fehler bleiben beide Haken aus, damit ein alter Treffer
		// nicht weiterlebt.
		$GLOBALS['wi_optin_install_probe']['flagged'] = '' === $error && is_object( $data ) && ! empty( $data->is_suspicious_email );
		$GLOBALS['wi_optin_install_probe']['install'] = '' === $error && is_object( $data ) && ( ! empty( $data->install_secret_key ) || ! empty( $data->install_id ) );
		$GLOBALS['wi_optin_install_probe']['error']   = $error;

		return $response;
	}
}

if ( ! function_exists( 'wi_optin_freemius_email_verified' ) ) {
	/**
	 * Ist der Freemius-Nutzer zu DIESER Adresse bestaetigt? (Plan 43, Regel 1)
	 *
	 * Nur hier wird `is_verified()` gelesen. Global geprueft meldete die Seite `connected`
	 * nach einem API-Fehler, weil `install_with_user` `_user` vor der Anfrage setzt
	 * (class-freemius.php:18018) und bei `redirect = false` nicht abraeumt (:18138-18158).
	 * Der Vergleich der Adresse verhindert, dass ein fremder Konto-Rest mitzaehlt.
	 *
	 * @param mixed  $fs    Freemius-Instanz.
	 * @param string $email Die eingetragene Adresse.
	 * @return bool
	 */
	function wi_optin_freemius_email_verified( $fs, $email ) {
		$email = (string) sanitize_email( (string) $email );
		$user  = null;
		if ( is_object( $fs ) && method_exists( $fs, 'get_user' ) ) {
			$user = $fs->get_user();
		}
		if ( is_object( $user ) && ! empty( $user->email ) && 0 !== strcasecmp( (string) $user->email, $email ) ) {
			$user = null;
		}
		if ( ! is_object( $user ) && '' !== $email && class_exists( 'Freemius' ) && method_exists( 'Freemius', '_get_user_by_email' ) ) {
			try {
				$user = Freemius::_get_user_by_email( $email );
			} catch ( Throwable $e ) {
				$user = null;
			}
		}
		if ( ! is_object( $user ) ) {
			return false;
		}
		if ( method_exists( $user, 'is_verified' ) ) {
			return (bool) $user->is_verified();
		}
		return isset( $user->is_verified ) ? (bool) $user->is_verified : false;
	}
}

if ( ! function_exists( 'wi_optin_status_from_probe' ) ) {
	/**
	 * Die Regeln 1 bis 5 und 8 als reine Funktion (Plan 43b, Tobias 2026-11-18; Entscheidung B, 20.11.).
	 *
	 * Regel 6 ist der Retry im Aufrufer, nicht hier: diese Funktion sieht kein Netz.
	 * Kein Netz, kein SDK, kein Zustand: derselbe Eingang gibt immer denselben Namen. Damit
	 * ist jeder Fall ohne Freemius pruefbar (`wp eval`).
	 *
	 * @param array $probe    Stand der Sonde: path, flagged, install, error.
	 * @param bool  $verified Ist der Freemius-Nutzer dieser Adresse bestaetigt.
	 * @return string new_sent | site_pending | address_flagged | connected | error
	 */
	function wi_optin_status_from_probe( $probe, $verified = false ) {
		$probe = is_array( $probe ) ? $probe : array();
		$path  = isset( $probe['path'] ) ? (string) $probe['path'] : '';
		$error = isset( $probe['error'] ) ? (string) $probe['error'] : '';

		// Regel 8 zuerst, pfadunabhaengig (Plan 43b, Gegenpruefung 19.11.): ein Fehlerrumpf
		// ergibt `error` und keinen Zustand. Sonst traefe derselbe Fehler auf `installs` ein
		// `site_pending` und auf `install` die Auffangregel 5, und beide behaupteten eine
		// Mail, die nie rausging. Die Sonde setzt `error` je Treffer neu, `error` gilt also
		// nur fuer den letzten Aufruf.
		if ( '' !== $error ) {
			return 'error';
		}

		// Regel 1 und 2: `install_with_user` ging an /plugins/{id}/installs.json.
		if ( 'installs' === $path ) {
			return ( true === $verified ) ? 'connected' : 'new_sent';
		}

		// Regel 3 bis 5: `opt_in` ging an /action/service/user/install/.
		if ( 'install' === $path ) {
			if ( ! empty( $probe['flagged'] ) ) {
				return 'address_flagged';
			}
			if ( ! empty( $probe['install'] ) ) {
				return 'new_sent';
			}
			// Der Auffangfall (Gegenpruefung 18.11.): `pending_activation` ohne beide Haken.
			return 'site_pending';
		}

		// Regel 8, zweiter Teil: kein Treffer (kein Aufruf, Netzfehler, unbekannter Pfad)
		// ergibt keinen Zustand.
		return 'error';
	}
}

if ( ! function_exists( 'wi_optin_request_confirmation' ) ) {
	/**
	 * Eine Bestaetigung fuer eine Adresse anfordern, an EINER Stelle (Tobias 2026-11-16, OPTIN-27).
	 *
	 * Das Eintragen auf der Karte und das "Erneut senden" in derselben Karte taten dasselbe in
	 * zwei Bloecken. Jetzt gibt es diesen einen Aufruf, und beide Wege lesen denselben Status.
	 * Kein HTML, keine Weiterleitung: das Merken der Adresse und das Wohin entscheidet der
	 * Aufrufer.
	 *
	 * @param string    $email             Adresse, an die die Bestaetigung geht.
	 * @param string    $first             Vorname (OPTIN-33), reist zu Freemius.
	 * @param bool|null $marketing_allowed null = gespeicherten Stand des Hakens lesen.
	 * @param bool      $allow_disposable  Der Admin hat im selben Absenden ausdruecklich fortgesetzt (Entscheidung B).
	 * @return array{status:string,email:string} new_sent | site_pending | address_flagged | connected | invalid | sandbox_domain | disposable_domain | error
	 */
	function wi_optin_request_confirmation( $email, $first = '', $marketing_allowed = null, $allow_disposable = false ) {
		$email = sanitize_email( (string) $email );
		if ( ! is_email( $email ) ) {
			return array(
				'status' => 'invalid',
				'email'  => $email,
			);
		}
		if ( wi_optin_email_is_sandbox_domain( $email ) ) {
			return array(
				'status' => 'sandbox_domain',
				'email'  => $email,
			);
		}

		// Entscheidung B (Tobias 2026-11-21): Wegwerf-Adressen kommen nicht bis Freemius.
		// Warum ueberhaupt: Freemius lehnt solche Adressen selbst ab, aber erst nach dem
		// Absenden und mit einem Satz, der eine Mail behauptet (gemessen 21.11. an
		// `sadbronze@euploading.com`: `is_suspicious_email`, die Mail kam trotzdem).
		// Warum nicht hart: die Liste enthaelt auch echte Adressen (`sify.com`, `21cn.com`,
		// seit 1999 registriert). Deshalb darf der Admin EINMAL ausdruecklich fortsetzen.
		// Der Merker haelt 15 Minuten und nur fuer genau diese Adresse, damit "Resend" in der
		// Karte nicht wieder an derselben Stelle scheitert.
		if ( ! wi_optin_disposable_may_pass( $email, $allow_disposable ) ) {
			return array(
				'status' => 'disposable_domain',
				'email'  => $email,
			);
		}
		if ( wi_optin_email_is_disposable( $email ) ) {
			wi_optin_disposable_override_remember( $email );
			wi_optin_disposable_override_log( $email );
		}

		$first = (string) $first;
		if ( null === $marketing_allowed ) {
			// Tobias 2026-11-09: das achte Argument von opt_in() ist der Werbe-Haken
			// (is_marketing_allowed). Es bekommt den gespeicherten Stand des Hakens und nicht fest
			// true, damit ein abgewaehlter Haken beim erneuten Senden nicht wieder angeht.
			$marketing_allowed = function_exists( 'wi_usage_insights_newsletter_allowed' )
				? wi_usage_insights_newsletter_allowed()
				: false;
		}

		$status = 'error';
		$probe  = array();
		$fs     = null;
		if ( function_exists( 'webinarignition_fs' ) ) {
			$fs = webinarignition_fs();
		}
		if ( is_object( $fs ) && method_exists( $fs, 'opt_in' ) ) {
			// Plan 43b: die Sonde laeuft um beide Aufrufe, das Abschalten steht im `finally`.
			wi_optin_install_probe_start();
			try {
				$result = $fs->opt_in( $email, $first, false, false, false, false, false, $marketing_allowed, array(), false );

				// OPTIN-31 (Tobias 2026-11-13): hat die Adresse bei Freemius schon ein Konto,
				// meldet der Dienst "user_exist". Dann wird KEIN zweites Konto angelegt: das
				// bestehende wird genommen und diese Seite ihm zugeordnet.
				//
				// Plan 43, Regel 6 (18.11.2026; Regel 7 am 20.11. gestrichen): der Retry braucht
				// den Nutzer LOKAL (`_get_user_by_email()`, class-freemius.php:10354). Auf einer
				// frischen Seite ist die Liste leer, der Retry gibt `false`, die zweite Anfrage
				// entsteht nie.
				if ( wi_optin_result_is_user_exist( $result ) ) {
					$wi_known = wi_optin_freemius_knows_email( $email );
					if ( true === $wi_known ) {
						$result = wi_optin_install_with_existing_account( $fs, $email );
					}
				}
			} catch ( Throwable $e ) {
				// Nichts setzen: die Sonde im `finally` entscheidet, ein Fehlerrumpf wird `error`.
			} finally {
				$probe = wi_optin_install_probe_stop();
			}
		}

		// Plan 43b: die Regeln entscheiden, nicht mehr der SDK-Zustand. `is_verified()`
		// zaehlt nur in Regel 1, der Pfad entscheidet zuerst (Gegenpruefung 18.11.).
		$status = wi_optin_status_from_probe(
			$probe,
			wi_optin_freemius_email_verified( $fs, $email )
		);

		if ( 'error' === $status ) {
			// Plan 43, Regel 8: kein Zustand, eine Zeile mit dem Fehlercode ins PHP-Error-Log.
			// Kein Rumpf, keine Adresse: der Code genuegt, um den Fall wiederzufinden.
			error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				sprintf(
					'WI opt-in: kein lesbarer Treffer. pfad=%s code=%s treffer=%d',
					'' === ( isset( $probe['path'] ) ? (string) $probe['path'] : '' ) ? '-' : (string) $probe['path'],
					'' === ( isset( $probe['error'] ) ? (string) $probe['error'] : '' ) ? '-' : (string) $probe['error'],
					isset( $probe['requests'] ) ? (int) $probe['requests'] : 0
				)
			);
		}

		// Plan 43 (Tobias 2026-11-17): den Stand hinterlassen, den die drei Flaechen lesen.
		// Nur die drei offenen Namen und 'connected' aendern ihn; ein Fehler sagt nichts
		// ueber den letzten Versand und laesst ihn stehen.
		wi_optin_last_status_write( $status );

		return array(
			'status' => $status,
			'email'  => $email,
		);
	}
}

if ( ! function_exists( 'wi_optin_send_attempts_key' ) ) {
	/**
	 * Der Schluessel des Versuch-Zaehlers (Plan 41a, Tobias 2026-11-17).
	 *
	 * Ein user-Transient, weil der Zaehler einem Host gehoert und nicht der Seite: zwei Admins
	 * auf derselben Seite sollen nicht zusammen zaehlen. EINE Stelle baut den Schluessel,
	 * damit Lesen, Zaehlen und Loeschen nie auseinanderlaufen.
	 *
	 * @return string
	 */
	function wi_optin_send_attempts_key() {
		return 'wi_optin_send_tries_' . (int) get_current_user_id();
	}
}

if ( ! function_exists( 'wi_optin_send_attempts' ) ) {
	/**
	 * Wie oft dieser Host diese Adresse abgeschickt hat (Plan 41a).
	 *
	 * Gezaehlt wird je Adresse, weil eine neue Adresse ein neuer Versuch ist: sie faengt bei 1
	 * an. Warum ein Transient und kein Feld in der Karte: die Karte kommt bei jedem Neuladen
	 * vom Server, ein Browserfeld waere dann weg und eine zweite Wahrheit.
	 *
	 * @param string $email Die Adresse, deren Versuche zaehlen.
	 * @return int 0, solange fuer diese Adresse nichts gezaehlt ist.
	 */
	function wi_optin_send_attempts( $email ) {
		$email = strtolower( (string) sanitize_email( (string) $email ) );
		if ( '' === $email ) {
			return 0;
		}
		$state = get_transient( wi_optin_send_attempts_key() );
		if ( ! is_array( $state ) || ! isset( $state['email'], $state['count'] ) ) {
			return 0;
		}
		if ( strtolower( (string) $state['email'] ) !== $email ) {
			return 0;
		}
		return max( 0, (int) $state['count'] );
	}
}

if ( ! function_exists( 'wi_optin_send_attempt_bump' ) ) {
	/**
	 * Einen Versuch zaehlen (Plan 41a). Nur fuer Absenden, die bei Freemius ankommen.
	 *
	 * @param string $email Die abgeschickte Adresse.
	 * @return int Der neue Stand, 1 beim ersten Absenden.
	 */
	function wi_optin_send_attempt_bump( $email ) {
		$email = (string) sanitize_email( (string) $email );
		if ( '' === $email ) {
			return 0;
		}
		$count = wi_optin_send_attempts( $email ) + 1;
		set_transient(
			wi_optin_send_attempts_key(),
			array(
				'email' => $email,
				'count' => $count,
				'at'    => time(),
			),
			DAY_IN_SECONDS
		);
		return $count;
	}
}

if ( ! function_exists( 'wi_optin_send_attempts_clear' ) ) {
	/**
	 * Den Zaehler wegwerfen, weil die Seite verbunden ist (Plan 41a).
	 *
	 * @return void
	 */
	function wi_optin_send_attempts_clear() {
		delete_transient( wi_optin_send_attempts_key() );
	}
}

if ( ! function_exists( 'wi_optin_return_surface_names' ) ) {
	/**
	 * Die vier Flaechen, auf die ein Ruecksprung zeigen darf (Plan 42a, Tobias 2026-11-17).
	 *
	 * `settings` kam am 20.11.2026 dazu: der Mini laeuft auch auf
	 * `admin.php?page=webinarignition_settings`, und ohne eigenen Namen fiel die Karte dort
	 * auf `agent` und warf den Host aus den Einstellungen in den Assistenten.
	 *
	 * @return string[]
	 */
	function wi_optin_return_surface_names() {
		return array( 'agent', 'embed', 'settings', 'webinar' );
	}
}

if ( ! function_exists( 'wi_optin_return_surface_clean_url' ) ) {
	/**
	 * Eine gemerkte Ruecksprung-Adresse pruefen (21.11.2026).
	 *
	 * Nur der eigene Admin-Bereich kommt durch: gleicher Host, Pfad unter `/wp-admin/`, keine
	 * Kennwoerter, die den Vorgang selbst betreffen. Was nicht passt, wird leer und der
	 * Ruecksprung faellt auf die gerechnete Adresse zurueck.
	 *
	 * @param string $url Rohwert aus dem Formular.
	 * @return string Leer, wenn die Adresse nicht taugt.
	 */
	function wi_optin_return_surface_clean_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}
		$admin = wp_parse_url( admin_url( '/' ) );
		if ( ! is_array( $admin ) || empty( $admin['host'] ) ) {
			return '';
		}
		if ( strtolower( (string) $parts['host'] ) !== strtolower( (string) $admin['host'] ) ) {
			return '';
		}
		$path = isset( $parts['path'] ) ? (string) $parts['path'] : '';
		if ( false === strpos( $path, '/wp-admin/' ) ) {
			return '';
		}
		// Alles, was den Vorgang selbst betrifft, gehoert nicht in den Ruecksprung.
		$query = array();
		if ( ! empty( $parts['query'] ) ) {
			parse_str( (string) $parts['query'], $query );
			foreach ( array( 'fs_action', 'wi_optin_capture', '_wpnonce', 'wi_optin_return_surface', 'wi_optin_return_webinar', 'wi_optin_return_url', 'action' ) as $drop ) {
				unset( $query[ $drop ] );
			}
		}
		$clean = ( is_ssl() ? 'https://' : 'http://' ) . $parts['host'];
		if ( ! empty( $parts['port'] ) ) {
			$clean .= ':' . (int) $parts['port'];
		}
		$clean .= $path;
		if ( $query ) {
			$clean .= '?' . http_build_query( $query );
		}
		return esc_url_raw( $clean );
	}
}

if ( ! function_exists( 'wi_optin_return_surface_store' ) ) {
	/**
	 * Die Flaeche merken, auf der der Chat lief (Plan 42a).
	 *
	 * Als Option und nicht als user-Transient: der Klick in der Mail kann aus einem anderen
	 * Browser oder vom Handy kommen, und auf einer Agentur-Seite ist der zweite Admin ein
	 * anderer Nutzer. Zwei Stunden, weil ein offener Verbindungsvorgang nicht ewig gilt.
	 *
	 * @param string $surface agent | embed | webinar.
	 * @param int    $id      Webinar- oder Kampagnen-Kennung; 0 wenn keine.
	 * @param string $email   Die abgeschickte Adresse.
	 * @return bool true, wenn eine bekannte Flaeche gemerkt wurde.
	 */
	function wi_optin_return_surface_store( $surface, $id = 0, $email = '', $url = '' ) {
		$surface = strtolower( trim( (string) $surface ) );
		if ( ! in_array( $surface, wi_optin_return_surface_names(), true ) ) {
			return false;
		}
		// 21.11.2026 (Tobias): die Flaeche reicht nicht, der Rücksprung muss auf GENAU die Seite
		// gehen, auf der der Chat offen war. Der Browser schickt seine Adresse mit; sie wird nur
		// angenommen, wenn sie im Admin-Bereich dieser Installation liegt.
		$url = function_exists( 'wi_optin_return_surface_clean_url' ) ? wi_optin_return_surface_clean_url( $url ) : '';
		update_option(
			'wi_optin_return_surface',
			array(
				'surface' => $surface,
				'id'      => absint( $id ),
				'email'   => (string) sanitize_email( (string) $email ),
				'url'     => $url,
				'at'      => time(),
			),
			true
		);
		return true;
	}
}

if ( ! function_exists( 'wi_optin_return_surface_read' ) ) {
	/**
	 * Den gemerkten Ruecksprung lesen (Plan 42a).
	 *
	 * Lesen loescht nie: derselbe Merker wird von vier Stellen gelesen. Weggeworfen wird nur,
	 * was nicht mehr gilt (unbekannte Flaeche, aelter als zwei Stunden).
	 *
	 * @return array|null surface, id, email, at; null wenn kein Merker dasteht.
	 */
	function wi_optin_return_surface_read() {
		$state = get_option( 'wi_optin_return_surface' );
		if ( ! is_array( $state ) || empty( $state['surface'] ) ) {
			return null;
		}
		if ( ! in_array( (string) $state['surface'], wi_optin_return_surface_names(), true ) ) {
			delete_option( 'wi_optin_return_surface' );
			return null;
		}
		$at = isset( $state['at'] ) ? (int) $state['at'] : 0;
		if ( $at <= 0 || ( time() - $at ) > 2 * HOUR_IN_SECONDS ) {
			delete_option( 'wi_optin_return_surface' );
			return null;
		}
		return array(
			'surface' => (string) $state['surface'],
			'id'      => isset( $state['id'] ) ? absint( $state['id'] ) : 0,
			'email'   => isset( $state['email'] ) ? (string) sanitize_email( (string) $state['email'] ) : '',
			'url'     => isset( $state['url'] ) ? (string) $state['url'] : '',
			'at'      => $at,
		);
	}
}

if ( ! function_exists( 'wi_optin_return_surface_url' ) ) {
	/**
	 * Die Zieladresse einer Flaeche (Plan 42a). EINE Stelle baut sie.
	 *
	 * `embed` ist der Editor mit Rahmen und Reiter tabAgent, nicht die chromelose Ansicht
	 * (UI/app/tabAgent.php:10). Ohne Kennung ist es der Mini im Dashboard: er kehrt auf die
	 * Uebersicht mit dem Agent-Reiter zurueck, nicht in den grossen Assistenten.
	 *
	 * @param array|null $state Gemerkter Stand; ohne Angabe wird der Merker gelesen.
	 * @return string Leer, wenn kein Merker dasteht.
	 */
	function wi_optin_return_surface_url( $state = null ) {
		if ( null === $state ) {
			$state = wi_optin_return_surface_read();
		}
		if ( ! is_array( $state ) || empty( $state['surface'] ) ) {
			return '';
		}
		// 21.11.2026 (Tobias): die gemerkte Seite hat Vorrang. Sie ist genau die Flaeche, auf der
		// der Chat lief, samt Kampagne, Reiter und allem, was in der Adresse steht.
		if ( ! empty( $state['url'] ) ) {
			$url = function_exists( 'wi_optin_return_surface_clean_url' ) ? wi_optin_return_surface_clean_url( (string) $state['url'] ) : '';
			if ( '' !== $url ) {
				return $url;
			}
		}
		$surface = (string) $state['surface'];
		$id      = isset( $state['id'] ) ? absint( $state['id'] ) : 0;
		if ( 'embed' === $surface ) {
			// 21.11.2026 (Tobias): der Rücksprung führt zurück in den ASSISTENTEN, nicht auf die
			// Webinar-Liste. Mit Kampagne in den Editor mit Agent-Reiter, ohne Kampagne (Studio
			// "Neues Webinar erstellen", Mini auf der Übersicht) auf die Assistenten-Seite.
			if ( $id > 0 ) {
				return admin_url( 'admin.php?page=webinarignition-dashboard&id=' . $id . '&wi_tab=tabAgent' );
			}
			return admin_url( 'admin.php?page=webinarignition_agent' );
		}
		if ( 'webinar' === $surface && $id > 0 ) {
			return admin_url( 'admin.php?page=webinarignition_agent&wi_start=' . $id );
		}
		if ( 'settings' === $surface ) {
			// 20.11.2026 (Tobias): die Einstellungen sind eine eigene Flaeche. Der Reiter
			// `general` ist der, auf dem die Module stehen; ohne ihn landet der Host auf dem
			// Weiterleitungspfad aus inc/menu.php.
			return admin_url( 'admin.php?page=webinarignition_settings&tab=general' );
		}
		return admin_url( 'admin.php?page=webinarignition_agent' );
	}
}

if ( ! function_exists( 'wi_optin_return_surface_consume' ) ) {
	/**
	 * Den Merker nehmen und wegwerfen: nach dem Sprung gilt er nicht mehr (Plan 42a).
	 *
	 * @return array|null Der Stand, den der Sprung gerade benutzt hat.
	 */
	function wi_optin_return_surface_consume() {
		$state = wi_optin_return_surface_read();
		if ( null !== $state ) {
			delete_option( 'wi_optin_return_surface' );
		}
		return $state;
	}
}

if ( ! function_exists( 'wi_optin_return_surface_clear' ) ) {
	/**
	 * Den Merker loeschen, weil der Versuch gescheitert ist (Plan 42b).
	 *
	 * @return void
	 */
	function wi_optin_return_surface_clear() {
		delete_option( 'wi_optin_return_surface' );
	}
}

if ( ! function_exists( 'wi_optin_handle_email_capture' ) ) {
	/**
	 * P3 #A1063 admin_post handler. Nonce + manage_options, no nopriv. Mirrors the resend flow (F8):
	 * validate, deny sandbox target domains, MX check, then wi_optin_request_confirmation() for the
	 * one Freemius call, and the typed address is written to user_email (WP change-confirmation
	 * suppressed, see below) only after the confirmation went out. The WP user email is the one
	 * truth (Tobias 2026-09-11), so it is written whenever it differs.
	 */
	function wi_optin_handle_email_capture() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to connect this email.', 'webinar-ignition' ) );
		}

		check_admin_referer( 'wi_optin_email_capture' );

		// Accept either template field name (wi_optin_capture_email or wi_optin_email).
		$email_raw = '';
		if ( isset( $_POST['wi_optin_capture_email'] ) ) {
			$email_raw = wp_unslash( $_POST['wi_optin_capture_email'] );
		} elseif ( isset( $_POST['wi_optin_email'] ) ) {
			$email_raw = wp_unslash( $_POST['wi_optin_email'] );
		}
		$email = sanitize_email( $email_raw );

		if ( ! is_email( $email ) ) {
			wi_optin_email_capture_finish( 'invalid', $email );
		}

		// OPTIN-33 (Tobias 2026-11-13): der Vorname wird im Chat zusammen mit der Adresse
		// abgefragt. Er reist als zweites Argument von opt_in() mit, damit Freemius und ueber
		// den Webhook (OPTIN-21) auch Groundhogg den Host ansprechen. Alte Formulare ohne das
		// Feld bleiben gueltig, dann ist der Vorname leer und der bisherige Weg gilt.
		$first = '';
		foreach ( array( 'wi_optin_capture_first', 'wi_optin_first' ) as $wi_first_key ) {
			if ( isset( $_POST[ $wi_first_key ] ) ) {
				$first = sanitize_text_field( wp_unslash( $_POST[ $wi_first_key ] ) );
				break;
			}
		}
		if ( function_exists( 'mb_substr' ) ) {
			$first = mb_substr( $first, 0, 60 );
		} else {
			$first = substr( $first, 0, 60 );
		}

		// Entscheidung B (Tobias 2026-11-21): der Haken unter dem Feld ist ein ausdrueckliches
		// Fortsetzen und reist als einfaches Feld. Rechte prueft `wi_optin_disposable_may_pass()`,
		// damit der Merker nicht per handgebautem POST an einem Nicht-Admin vorbeigeht. Die
		// Zuweisung steht hier oben, weil die alte Domain-Pruefung darunter sie schon braucht
		// (Gegenpruefung 21.11.2026: eine Adresse darf auf einer Flaeche nicht zwei Antworten geben).
		$wi_allow_disposable = ! empty( $_POST['wi_optin_disposable_override'] );

		// Deny temporary sandbox addresses as the capture target.
		if ( wi_optin_email_is_sandbox_domain( $email ) ) {
			wi_optin_email_capture_finish( 'sandbox_domain', $email );
		}

		// Reuse the existing disposable + MX/A/AAAA validator. Treffer auf der alten Wegwerf-Liste
		// sind aber keine "ungueltige Adresse": sie bekommen denselben Status und denselben
		// Fortsetzen-Haken wie das neue Tor, sonst zeigt die Karte bei `mailinator.com` "invalid"
		// und beim Erneut senden "disposable_domain" (Gegenpruefung 21.11.2026, GELB).
		if ( function_exists( 'wi_mail_email_domain_check' ) ) {
			$check = wi_mail_email_domain_check( $email );
			if ( is_array( $check ) && empty( $check['valid'] ) ) {
				$wi_check_reason = isset( $check['reason'] ) ? (string) $check['reason'] : '';
				if ( 'disposable_domain' === $wi_check_reason && function_exists( 'wi_optin_disposable_may_pass' ) ) {
					if ( ! wi_optin_disposable_may_pass( $email, $wi_allow_disposable ) ) {
						wi_optin_email_capture_finish( 'disposable_domain', $email );
					}
				} else {
					wi_optin_email_capture_finish( 'invalid', $email );
				}
			}
		}

		// The typed address always drives the Freemius opt-in. The WP profile is NOT touched
		// here any more (B4, 21.11.2026): it used to be written on `new_sent`/`site_pending`,
		// which is a claim, not a fact. A mistyped throwaway address became the admin address
		// and the site lost its inbox (measured 21.11., line 1204 of that build). The profile
		// is adopted only once the site is `verified`: `wi_optin_profile_email_adopt()`.

		// Plan 42b (Tobias 2026-11-17): die Flaeche merken, BEVOR Freemius die Ruecksprung-
		// adresse der Bestaetigungsmail baut (get_opt_in_params(), class-freemius.php:16974-16977).
		// Ohne Feld bleibt der Merker leer: die Frontend-Karte schickt keins und soll keinen
		// setzen (Plan 42, Grenze). Ein neues Absenden ueberschreibt den alten Merker.
		$wi_return_surface = isset( $_POST['wi_optin_return_surface'] )
			? sanitize_key( wp_unslash( $_POST['wi_optin_return_surface'] ) )
			: '';
		$wi_return_webinar = isset( $_POST['wi_optin_return_webinar'] )
			? absint( wp_unslash( $_POST['wi_optin_return_webinar'] ) )
			: 0;
		// 21.11.2026: die genaue Seite kommt mit, sonst springt der Rücksprung nur auf eine
		// gerechnete Adresse und der Host landet neben seinem Chat.
		$wi_return_url = isset( $_POST['wi_optin_return_url'] )
			? esc_url_raw( wp_unslash( $_POST['wi_optin_return_url'] ) )
			: '';
		// ACHTUNG (21.11.2026): dieser Merker steht VOR der Wegwerf-Pruefung, weil Freemius die
		// Ruecksprungadresse der Mail waehrend `opt_in()` baut. Wird die Adresse danach
		// abgelehnt, wird der vorherige Merker wiederhergestellt (siehe unten): der offene
		// Ruecksprung einer frueheren Adresse gehoert nicht diesem Versuch (Gegenpruefung
		// 21.11.2026, ROT 2).
		$wi_return_previous = get_option( 'wi_optin_return_surface' );
		wi_optin_return_surface_store( $wi_return_surface, $wi_return_webinar, $email, $wi_return_url );

		// Entscheidung B (Tobias 2026-11-21): der Haken reist als einfaches Feld und wurde oben
		// schon fuer die alte Domain-Pruefung gelesen. Rechte prueft `wi_optin_request_confirmation`.

		// Eine Stelle fuer das Anfordern (Tobias 2026-11-16, OPTIN-21/27): dieselbe Funktion,
		// die auch das erneute Senden in der Karte benutzt. Damit gibt es einen Status und
		// nicht zwei Bloecke, die getrennt gepflegt werden muessen.
		$confirmation = wi_optin_request_confirmation( $email, $first, null, $wi_allow_disposable );
		$status       = (string) $confirmation['status'];

		// Gegenpruefung 21.11.2026 (ROT 2): eine abgelehnte Adresse ueberschreibt keinen
		// Ruecksprung. Sonst verliert eine Adresse A, deren Bestaetigung noch offen ist, ihren
		// Merker, sobald der Host in derselben Karte eine Wegwerf-Adresse B eintippt: As Klick
		// in der Mail spraenge dann nicht mehr zurueck auf den Chat. Es ging nichts raus, also
		// bleibt genau der Stand stehen, der vor diesem Versuch galt.
		if ( in_array( $status, array( 'invalid', 'sandbox_domain', 'disposable_domain', 'error' ), true ) ) {
			if ( is_array( $wi_return_previous ) ) {
				update_option( 'wi_optin_return_surface', $wi_return_previous, true );
			} else {
				delete_option( 'wi_optin_return_surface' );
			}
		}
		// Plan 41b (Tobias 2026-11-17): gezaehlt wird jeder Absenden, der bei Freemius
		// ankommt. `invalid`, `sandbox_domain` und `error` zaehlen nicht: dort ging nichts
		// raus, der Host hat sich vertippt oder das Netz war weg. `connected` setzt auf 0.
		$wi_send_tries = 0;
		if ( in_array( $status, array( 'new_sent', 'site_pending' ), true ) ) {
			$wi_send_tries = wi_optin_send_attempt_bump( $email );
		} elseif ( 'connected' === $status ) {
			wi_optin_send_attempts_clear();
		}
		// Plan 40a/40b (Tobias 2026-11-17): auch eine Adresse mit bestehendem Konto ist die
		// Adresse, von der der Host spricht. Sie wird gemerkt wie bei 'new_sent', sonst nennt
		// die naechste Karte ein fremdes Postfach.
		// 21.11.2026 (berichtigt): `address_flagged` merkt die Adresse JETZT. Die alte Begruendung
		// ("dort ging nichts raus") war falsch: Freemius' eigene Meldung sagt "You should receive
		// a confirmation email" (vendor/freemius/includes/class-freemius.php:6766), und am 21.11.
		// kam die Mail an `sadbronze@euploading.com` an, waehrend wir `address_flagged` meldeten.
		// Die Karte muss also die Adresse nennen, an die die Mail ging, nicht die Profiladresse.
		$email_remembered = in_array( $status, array( 'new_sent', 'site_pending', 'address_flagged' ), true );

		// Die Anmeldeadresse wird hier NICHT mehr umgeschrieben (Entscheidung B4, 21.11.2026).
		// Warum: der Schreibvorgang hing an `new_sent`/`site_pending`, also an einer unbelegten
		// Behauptung. Am 12.11. gemessen war die Bestaetigung noch nicht da, die Profiladresse
		// aber schon umgestellt. Eine falsch eingetippte Wegwerf-Adresse wurde damit zur
		// Admin-Adresse, und die Seite verlor ihr Postfach. Jetzt stellt
		// `wi_optin_profile_email_adopt()` sie erst beim Uebergang nach `verified` um.

		if ( $email_remembered ) {
			// Die Adresse, an die die Bestaetigung ging, merken (Tobias 2026-11-12,
			// gemessen auf TasteWP): die Karte im Zustand "Bestaetigung unterwegs"
			// druckte die Profiladresse, waehrend die Mail an die hier eingetragene
			// Adresse ging. Der Host suchte im falschen Postfach.
			// Nur bei `new_sent` und `site_pending` (Tobias 2026-11-16): damit schreiben Karte
			// und "Erneut senden" im selben Fall dasselbe und nicht zwei verschiedene Dinge.
			// Seit Plan 40a gilt dasselbe fuer die bekannte Adresse: sie ist echt, eine Mail
			// kann unterwegs sein.
			update_option( 'wi_optin_confirmation_email', $email, false );
			// Gegenpruefung 21.11.2026 (ROT 3): der Opt-in gehoert einem Nutzer. Nur dessen
			// Adresse stellt `wi_optin_profile_email_adopt()` beim Uebergang nach `verified` um.
			if ( get_current_user_id() > 0 ) {
				update_option( 'wi_optin_confirmation_user', array( 'user' => (int) get_current_user_id(), 'email' => $email ), false );
			}
		}

		if ( in_array( $status, array( 'new_sent', 'site_pending', 'connected' ), true ) ) {
			// Tobias 2026-11-09: der Opt-in ist der Moment, in dem die Verbindung
			// entsteht. Ein negativer Token-Cache aus der Zeit davor darf den ersten
			// Zug danach nicht 5 Minuten lang blockieren.
			if ( function_exists( 'wi_ai_relay_token_invalidate' ) ) {
				wi_ai_relay_token_invalidate();
			}
			if ( function_exists( 'wi_ai_relay_notice_clear' ) ) {
				wi_ai_relay_notice_clear();
			}
		}

		// B2 (Tobias 2026-11-16): ein Ende fuer beide Wege. Die Karte im Assistenten bekommt
		// den Status als Antwort und bleibt stehen; ein voller POST laedt die Seite neu.
		wi_optin_email_capture_finish( $status, $email, $wi_send_tries );
	}
	add_action( 'admin_post_wi_optin_email_capture', 'wi_optin_handle_email_capture' );
}

if ( ! function_exists( 'wi_optin_freemius_note' ) ) {
	/**
	 * Wer Freemius ist, einmal erklaert (Tobias 2026-11-20).
	 *
	 * Der Host liest den Namen zum ersten Mal auf dieser Karte. Diese eine Fassung steht
	 * im Satz bei `site_pending` und im Rechtsabsatz, damit nicht zwei Erklaerungen
	 * entstehen. Der Aufrufer escaped.
	 *
	 * @return string Unescaped text.
	 */
	function wi_optin_freemius_note() {
		return __( 'Freemius manages the account and the licence for the plugin and sends that mail. It is based in the USA.', 'webinar-ignition' );
	}
}

if ( ! function_exists( 'wi_optin_email_capture_status_text' ) ) {
	/**
	 * Eine Stelle fuer den Satz zu einem Eintrag-Status (B2, Tobias 2026-11-16). Die Karte
	 * liest ihn beim Neuladen aus der Adresse und beim Absenden per fetch aus der Antwort.
	 * Zwei Wege, ein Text: sonst sagte die Karte nach dem Klick etwas anderes als danach.
	 *
	 * @param string $status new_sent|site_pending|address_flagged|connected|sandbox_domain|disposable_domain|invalid|error (alte Namen werden abgebildet)
	 * @param int    $tries  Wie oft diese Adresse abgeschickt wurde (Plan 41c).
	 * @return string Unescaped text, der Aufrufer escaped.
	 */
	function wi_optin_email_capture_status_text( $status, $tries = 0 ) {
		// Plan 43c/43d (Tobias 2026-11-18): EINE Abbildung, auch fuer den Wert aus der Adresse.
		$status = wi_optin_status_normalize( $status );
		$text   = '';
		switch ( (string) $status ) {
			// Plan 43c: drei Zustaende, je ein Satz, nie zwei Faelle in einem Satz.
			case 'new_sent':
				$text = __( 'Thanks. Check your inbox and confirm to connect your site.', 'webinar-ignition' );
				break;
			// Die Adresse hat ein Konto, die Seite ist nicht verbunden. Der Satz nennt nur, was
			// aus der Antwort folgt. NICHT "this address is already confirmed": am 18.11. gemessen
			// hatte `witest4b@euploading.com` `is_verified: false`, waehrend seine Installation
			// 20910560 `active` war. Seit 19.11. steht der Satz in `__()`, damit POT und beide .mo
			// ihn uebersetzen koennen; der englische Wortlaut bleibt der Schluessel.
			case 'site_pending':
				// 20.11.2026: der Satz versprach eine Mail. Freemius sendet nicht immer, und
				// der Host braucht einen Weg, wenn nichts ankommt. Wer Freemius ist, steht
				// einmal dahinter, dieselbe Fassung wie im Rechtsabsatz.
				$text = __( 'We asked Freemius to write to you. If nothing arrives in a few minutes, use a different address.', 'webinar-ignition' );
				if ( function_exists( 'wi_optin_freemius_note' ) ) {
					$text .= ' ' . wi_optin_freemius_note();
				}
				break;
			// Plan 43c: Freemius hat die Adresse als verdaechtig markiert (`is_suspicious_email`).
			// 21.11.2026 berichtigt: der alte Satz behauptete, es gehe keine Mail raus. Das war
			// falsch. Freemius' eigene Meldung sagt "You should receive a confirmation email"
			// (vendor/freemius/includes/class-freemius.php:6766), und am 21.11. kam die Mail an
			// `sadbronze@euploading.com` an, waehrend wir `address_flagged` meldeten. Der Satz
			// sagt jetzt, was gilt: die Mail kann kommen, sonst andere Adresse.
			case 'address_flagged':
				$text = __( 'Freemius marked this address as suspicious. The confirmation mail may still arrive. If nothing comes in a few minutes, use a different address.', 'webinar-ignition' );
				break;
			// Entscheidung B (Tobias 2026-11-21): die Adresse steht auf der Wegwerf-Liste und
			// kommt deshalb gar nicht erst zu Freemius. Der Satz nennt den Weg, nicht die Liste.
			case 'disposable_domain':
				$text = __( 'That address is on a list of throwaway inboxes. Pick one you can still open in a few months.', 'webinar-ignition' );
				break;
			case 'connected':
				$text = __( 'You are connected.', 'webinar-ignition' );
				break;
			case 'sandbox_domain':
				$text = __( 'That looks like a temporary sandbox address. Please use your real inbox.', 'webinar-ignition' );
				break;
			case 'invalid':
				$text = __( 'Please enter a valid email address you can open.', 'webinar-ignition' );
				break;
			case 'error':
				$text = __( 'We could not connect that email right now. Please try again.', 'webinar-ignition' );
				break;
		}
		// Plan 41c (Tobias 2026-11-17): nach drei Absenden nennt der Satz den Weg ueber eine
		// andere Adresse. Wortgleich fuer 'new_sent' und 'site_pending' (43h), denn in beiden
		// Faellen ist die Frage dieselbe: kommt keine Mail, andere Adresse eintragen und neu
		// senden. Bei `address_flagged` waere der Zusatz falsch, dort ging nichts raus.
		// Bis 18.11. stand der Zusatz englisch und roh hier. Seit 19.11. geht er durch `__()`,
		// sonst bliebe er fuer immer englisch; POT und beide .mo brauchen den Satz als Eintrag.
		if ( (int) $tries >= 3 && in_array( (string) $status, array( 'new_sent', 'site_pending' ), true ) ) {
			$text .= ' ' . __( 'Change the email address above if you do not receive the mail, then send again.', 'webinar-ignition' );
		}
		return $text;
	}
}

if ( ! function_exists( 'wi_optin_email_capture_finish' ) ) {
	/**
	 * B2 (Tobias 2026-11-16): ein Ende fuer beide Wege. Kommt die Anfrage von der Karte im
	 * Assistenten, bleibt die Seite stehen und die Antwort traegt Status und Zustand. Ein
	 * voller Formular-POST laedt die Seite neu und wirft Verlauf und gemerkte vierte Frage weg.
	 *
	 * @param string $status new_sent|site_pending|address_flagged|connected|sandbox_domain|disposable_domain|invalid|error
	 * @param string $email  Die eingetragene Adresse, damit die Karte sie behalten kann.
	 * @param int    $tries  Wie oft diese Adresse abgeschickt wurde (Plan 41d).
	 */
	function wi_optin_email_capture_finish( $status, $email = '', $tries = 0 ) {
		$tries  = max( 0, (int) $tries );
		$status = wi_optin_status_normalize( $status );
		// Plan 42b (Tobias 2026-11-17), berichtigt 21.11.2026 (Gegenpruefung 21.11., ROT 2):
		// hier wird NUR `connected` geraeumt. Die Adresse ist bestaetigt, es wartet keine Mail
		// mehr. Bei einem gescheiterten Versuch bleibt der Merker stehen, denn er gehoert der
		// Adresse, an die eine Mail unterwegs ist: der Handler stellt ihn nach einer Ablehnung
		// ausdruecklich wieder her, und die Vorpruefungen (Sandbox, MX) laufen, bevor gespeichert
		// wird. Bis heute loeschte diese Stelle ihn fuer jede Ablehnung und nahm damit einer
		// offenen Adresse A den Ruecksprung, sobald jemand eine Wegwerf-Adresse B eintippte.
		if ( 'connected' === (string) $status ) {
			wi_optin_return_surface_clear();
			// Gegenpruefung 21.11.2026 (GELB): steht die Seite verbunden, hat der Merker
			// "einmal ausdruecklich fortsetzen" seinen Zweck erfuellt. Er lebte sonst seine
			// vollen 15 Minuten weiter, ohne dass noch etwas nach ihm fragt.
			if ( function_exists( 'wi_optin_disposable_override_forget' ) ) {
				wi_optin_disposable_override_forget();
			}
		}
		if ( ! empty( $_POST['wi_optin_ajax'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer() laeuft im Aufrufer davor.
			wp_send_json_success(
				array(
					'status'  => (string) $status,
					'email'   => (string) $email,
					'message' => wi_optin_email_capture_status_text( $status, $tries ),
					'state'   => function_exists( 'wi_agent_site_connection_state' ) ? (string) wi_agent_site_connection_state() : '',
					'tries'   => $tries,
					// Plan 41d: das Etikett ist serverseitig entschieden, damit der Knopf nach
					// dem ersten Absenden und nach einem Neuladen dasselbe sagt. Ab 1 Versuch
					// der vorhandene msgid aus der Panel-Flaeche, kein neuer englischer Satz.
					'button'  => $tries >= 1
						? ( function_exists( 'wi_optin_resend_button_labels' ) ? (string) wi_optin_resend_button_labels()['same'] : __( 'Resend confirmation email', 'webinar-ignition' ) )
						: '',
				)
			);
		}
		wp_safe_redirect( wi_optin_email_capture_redirect( $status ) );
		exit;
	}
}

if ( ! function_exists( 'wi_optin_email_capture_message' ) ) {
	/**
	 * Status message shown in the opt-in card after a capture attempt. Returns unescaped text;
	 * the caller escapes on output.
	 *
	 * @return string
	 */
	function wi_optin_email_capture_message() {
		if ( empty( $_GET['wi_optin_capture'] ) ) {
			return '';
		}
		// Plan 41d: nach dem Neuladen liest der Satz denselben Zaehler wie der Knopf. Die
		// Adresse ist die gemerkte, weil an sie die Bestaetigung ging.
		$tries = ( function_exists( 'wi_optin_confirmation_email' ) )
			? wi_optin_send_attempts( wi_optin_confirmation_email() )
			: 0;
		return wi_optin_email_capture_status_text( sanitize_key( wp_unslash( $_GET['wi_optin_capture'] ) ), $tries );
	}
}

/*
 * Plan 42 (Tobias 2026-11-17): der Klick in der Bestaetigungsmail landet wieder auf der Flaeche,
 * auf der der Chat lief. Der Link der Mail zeigt auf die Konto-Seite mit `fs_action=sync_user`
 * (`_get_admin_page_url( 'account', ... )`, class-freemius.php:15153, kein Filter). Dort
 * synchronisiert das SDK beim Laden. Vier Haken, ein Merker, eine Adresse: alle rufen
 * wi_optin_return_surface_url() und wi_optin_return_surface_consume().
 */

if ( ! function_exists( 'wi_optin_return_surface_handover' ) ) {
	/**
	 * Die Uebergabeseite im zweiten Tab (21.11.2026, Tobias).
	 *
	 * Der Klick in der Mail oeffnet einen NEUEN Tab. Der Chat steht im anderen. Diese Seite
	 * weckt den anderen Tab ueber denselben Speicher, den der Mini schon beobachtet
	 * (`wi-agent-unlocked`), versucht sich selbst zu schliessen, und sagt es, wenn der
	 * Browser das verweigert. Der Knopf fuehrt auf genau die gemerkte Seite.
	 *
	 * Bewusst ohne Admin-Rahmen: die Freemius-Kontoseite ist nicht der Ort, an dem der Host
	 * weiterarbeiten soll.
	 *
	 * @param string $target Geprueftes Ruecksprung-Ziel.
	 * @return void
	 */
	function wi_optin_return_surface_handover( $target ) {
		nocache_headers();
		if ( ! headers_sent() ) {
			header( 'Content-Type: text/html; charset=utf-8' );
		}
		$title = __( 'All set', 'webinar-ignition' );
		$line  = __( 'The chat picks up again in the other tab; if this page will not close, use the button below.', 'webinar-ignition' );
		$back  = __( 'Back to the chat', 'webinar-ignition' );
		$lang  = function_exists( 'get_user_locale' ) ? str_replace( '_', '-', (string) get_user_locale() ) : 'en-US';
		?>
<!doctype html>
<html lang="<?php echo esc_attr( $lang ); ?>">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<meta name="robots" content="noindex" />
<title><?php echo esc_html( $title ); ?></title>
<style>
	html,body{margin:0;height:100%;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;background:#f6f7f7;color:#1d2327}
	.wi-handover{max-width:32rem;margin:0 auto;padding:4rem 1.5rem;text-align:center}
	.wi-handover h1{font-size:1.5rem;line-height:1.3;margin:0 0 .75rem}
	.wi-handover p{font-size:1rem;line-height:1.6;margin:0 0 1.5rem;color:#3c434a}
	.wi-handover a{display:inline-block;background:#2271b1;color:#fff;text-decoration:none;padding:.75rem 1.25rem;border-radius:.5rem;font-weight:600}
	.wi-handover a:focus{outline:2px solid #2271b1;outline-offset:2px}
</style>
</head>
<body>
	<main class="wi-handover">
		<h1><?php echo esc_html( $title ); ?></h1>
		<p><?php echo esc_html( $line ); ?></p>
		<a href="<?php echo esc_url( $target ); ?>"><?php echo esc_html( $back ); ?></a>
	</main>
	<script>
	( function () {
		try { window.localStorage.setItem( 'wi-agent-unlocked', String( Date.now() ) ); } catch ( e ) {}
		try { if ( window.opener && ! window.opener.closed ) { window.opener.focus(); } } catch ( e ) {}
		window.setTimeout( function () { try { window.close(); } catch ( e ) {} }, 600 );
	} )();
	</script>
</body>
</html>
		<?php
		exit;
	}
}

if ( ! function_exists( 'wi_optin_return_surface_jump' ) ) {
	/**
	 * Die eine Stelle, die springt: Adresse bauen, Merker wegwerfen, weiterleiten (Plan 42c-f).
	 *
	 * Ein Merker, ein offener Verbindungsvorgang: nach dem Sprung gilt er nicht mehr. Ohne
	 * Merker springt niemand, dann bleibt die Konto-Seite unveraendert (kein Fehler, keine
	 * Meldung, kein Zustand, der etwas behauptet).
	 *
	 * @return bool true, wenn gesprungen wurde; false, wenn kein Merker dasteht.
	 */
	function wi_optin_return_surface_jump() {
		$state = wi_optin_return_surface_read();
		if ( null === $state ) {
			return false;
		}
		$target = wi_optin_return_surface_url( $state );
		if ( '' === $target ) {
			return false;
		}
		wi_optin_return_surface_consume();
		wi_optin_return_surface_handover( $target );
		exit;
	}
}

if ( ! function_exists( 'wi_optin_return_surface_landing' ) ) {
	/**
	 * Plan 42c: auf der Konto-Seite, nach der Synchronisierung und vor jeder Ausgabe.
	 *
	 * Der Name haengt am Plugin und nicht am Menue-Titel (`webinarignition`, nicht der Slug),
	 * deshalb bricht er bei einer Umbenennung nicht still. Der gemessene `load-`Haken traegt
	 * auch, wird aber nicht gebraucht.
	 *
	 * @return void
	 */
	function wi_optin_return_surface_landing() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! function_exists( 'fs_get_action' ) || 'sync_user' !== (string) fs_get_action() ) {
			return;
		}
		wi_optin_return_surface_jump();
	}
	add_action( 'fs_account_page_load_before_departure_webinar-ignition', 'wi_optin_return_surface_landing', 1 );
}

if ( ! function_exists( 'wi_optin_return_surface_after_sync' ) ) {
	/**
	 * Plan 42d: die Wache fuer den Fall, in dem das SDK das Konto-Menue versteckt haelt und
	 * noch im Sync auf die Hauptseite springt (class-freemius.php:20285). Dort kommt der
	 * Seitenhaken nie an.
	 *
	 * @param mixed $user Freemius-Nutzer; das SDK reicht ihn mit.
	 * @return void
	 */
	function wi_optin_return_surface_after_sync( $user = null ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$verified = false;
		if ( is_object( $user ) ) {
			if ( method_exists( $user, 'is_verified' ) ) {
				$verified = (bool) $user->is_verified();
			} elseif ( isset( $user->is_verified ) ) {
				$verified = (bool) $user->is_verified;
			}
		}
		if ( ! $verified ) {
			return;
		}
		wi_optin_return_surface_jump();
	}
	add_action( 'fs_after_account_user_sync_webinar-ignition', 'wi_optin_return_surface_after_sync', 1 );
}

if ( ! function_exists( 'wi_optin_return_surface_denied' ) ) {
	/**
	 * Plan 42e: derselbe 403 wie Schritt 37, nur mit Merker zuerst. Prioritaet 0 laeuft vor
	 * dem Haken aus Schritt 37 (inc/menu.php, Prioritaet 1), der ohne Merker unveraendert
	 * auf den Assistenten schickt.
	 *
	 * @return void
	 */
	function wi_optin_return_surface_denied() {
		if ( empty( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Seitenkennung nur.
			return;
		}
		if ( 'webinarignition-dashboard-account' !== sanitize_text_field( wp_unslash( $_GET['page'] ) ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wi_optin_return_surface_jump();
	}
	add_action( 'admin_page_access_denied', 'wi_optin_return_surface_denied', 0 );
}

if ( ! function_exists( 'wi_optin_return_surface_dashboard_guard' ) ) {
	/**
	 * Plan 42f: die nackte Dashboard-Landung. `setup_account()` schickt den Host auf
	 * `admin.php?page=webinarignition-dashboard` (class-freemius.php:17525), dort wird nichts
	 * synchronisiert. Der Haken schickt ihn auf die Konto-Adresse mit `fs_action=sync_user`,
	 * dann tragen die Stellen oben.
	 *
	 * Bedingung eng: genau das Dashboard, ohne `id` und `wi_tab`, ohne `fs_action`, kein AJAX,
	 * kein Cron, Merker da.
	 *
	 * @return void
	 */
	function wi_optin_return_surface_dashboard_guard() {
		if ( ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Zustand der Landung.
		if ( empty( $_GET['page'] ) || 'webinarignition-dashboard' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return;
		}
		if ( isset( $_GET['id'] ) || isset( $_GET['wi_tab'] ) || isset( $_GET['fs_action'] ) ) {
			return;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( null === wi_optin_return_surface_read() ) {
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=webinarignition-dashboard-account&fs_action=sync_user' ) );
		exit;
	}
	add_action( 'admin_init', 'wi_optin_return_surface_dashboard_guard', 20 );
}
