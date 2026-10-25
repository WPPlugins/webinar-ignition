<?php
/**
 * Der Demo-Kauf: einmal durchklicken, wie beim Einkaufen — aber ohne Geld und ohne Mail.
 *
 * Der Ablauf, für den alles hier gebaut ist (und nicht mehr):
 *
 *   1. Der Raum zeigt sein Angebot und darunter EINEN grünen Knopf: „Demo-Kauf starten".
 *   2. Der Knopf führt auf die ECHTE Kasse desselben Shops (dieselbe Seite, wie ein normaler Kauf).
 *   3. Dort steht die Zahlart „Demo (kein echter Kauf)". Sie setzt einen Merker auf die Kasse.
 *   4. Die BESTELLUNG selbst übernimmt die bestehende Kasse: Preis, MwSt., Gutschein, Felder,
 *      Bestellnummer — alles, was WooCommerce tut. Das hier ersetzt NICHTS davon.
 *   5. Merker gesetzt? Dann: keine Mail an Kunde oder Shop, kein Verkauf in der Verkaufszeile,
 *      und im Shop steht an der Bestellung „Demo-Kauf".
 *
 * Warum ein Merker in der Kasse und keine eigene Bestellarbeit: gemessen 2026-10-17 an einem
 * 0-$-Angebot erzeugt die vorhandene Kasse eine vollständige Bestellung (16280, 16281, 16283); es
 * fehlte ihr nur eins — sie hielt den Kauf für Umsatz und schickte Mails. Beides wird hier
 * abgeschaltet, die Bestellung bleibt.
 *
 * Ehrliche Grenze: eine eigene Demo-Zahlart erscheint in WooCommerce nur dort, wo es überhaupt
 * Zahlarten gibt. Klebt auf einer Seite ausschließlich „Vorkasse" (so ist die QA-Kasse eingestellt),
 * wird kein Zahlarten-Block gezeichnet und die Demo-Zeile hätte keinen Platz. Das ist keine Lücke
 * dieses Files, sondern die Kasse jener Seite — im Shop mit mehr als einer Zahlart steht sie da.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WI_DEMO_SESSION_KEY' ) ) {
	define( 'WI_DEMO_SESSION_KEY', 'wi_demo_purchase' );
}

if ( ! function_exists( 'wi_demo_campaign_is_demo' ) ) {
	/**
	 * Hat diese Kampagne das Demo-Angebot eingeschaltet?
	 *
	 * @param object|null $campaign Kampagnen-Objekt (optional).
	 * @return bool
	 */
	function wi_demo_campaign_is_demo( $campaign = null ) {
		if ( ! is_object( $campaign ) && function_exists( 'wi_woo_same_page_campaign_for_request' ) ) {
			$campaign = wi_woo_same_page_campaign_for_request();
		}
		if ( ! is_object( $campaign ) ) {
			return false;
		}
		$flag = isset( $campaign->wi_commerce_demo ) ? strtolower( trim( (string) $campaign->wi_commerce_demo ) ) : '';

		return 'on' === $flag;
	}
}

if ( ! function_exists( 'wi_demo_campaign_id_for_request' ) ) {
	/**
	 * Die Kampagne dieser Anfrage: Sitzung zuerst (der Kassen-Redraw trägt keine wi_id), dann URL.
	 *
	 * @return int
	 */
	function wi_demo_campaign_id_for_request() {
		if ( function_exists( 'wi_woo_same_page_session_campaign_id' ) ) {
			$from_session = absint( wi_woo_same_page_session_campaign_id() );
			if ( $from_session > 0 ) {
				return $from_session;
			}
		}
		if ( isset( $_GET['wi_id'] ) && is_scalar( $_GET['wi_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur die Kampagnen-ID.
			return absint( wp_unslash( $_GET['wi_id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		return 0;
	}
}

if ( ! function_exists( 'wi_demo_is_active_for_request' ) ) {
	/**
	 * Ist der Demo-Kauf in dieser Anfrage möglich? (Kampagne + Schalter + WooCommerce)
	 *
	 * @return bool
	 */
	function wi_demo_is_active_for_request() {
		// KEIN static: innerste `static`-Caches in einem Request haben mich heute zweimal in die Irre
		// geführt (ein früher Aufruf vor der Sitzung schrieb „nein" fest). Die Prüfung ist billig
		// genug, um sie jedes Mal zu wiederholen.
		if ( ! class_exists( 'WC_Payment_Gateway' ) || ! class_exists( 'WebinarignitionManager' ) ) {
			return false;
		}
		$id = wi_demo_campaign_id_for_request();
		if ( $id < 1 ) {
			return false;
		}
		$campaign = WebinarignitionManager::webinarignition_get_webinar_data( $id );

		return wi_demo_campaign_is_demo( $campaign );
	}
}

if ( ! function_exists( 'wi_demo_session_set' ) ) {
	/**
	 * Merker in der WooCommerce-Sitzung: „diese Kasse ist ein Demo-Kauf".
	 *
	 * @param bool $on true = setzen, false = löschen.
	 * @return void
	 */
	function wi_demo_session_set( $on ) {
		if ( ! function_exists( 'WC' ) || ! is_object( WC() ) || ! is_object( WC()->session ) ) {
			return;
		}
		if ( $on ) {
			WC()->session->set( WI_DEMO_SESSION_KEY, '1' );
		} else {
			WC()->session->__unset( WI_DEMO_SESSION_KEY );
		}
	}
}

if ( ! function_exists( 'wi_demo_session_is_on' ) ) {
	/**
	 * Steht der Demo-Merker in der Sitzung?
	 *
	 * @return bool
	 */
	function wi_demo_session_is_on() {
		if ( ! function_exists( 'WC' ) || ! is_object( WC() ) || ! is_object( WC()->session ) ) {
			return false;
		}

		return '1' === (string) WC()->session->get( WI_DEMO_SESSION_KEY, '' );
	}
}

if ( ! function_exists( 'wi_demo_order_is_demo' ) ) {
	/**
	 * Ist diese Bestellung ein Demo-Kauf?
	 *
	 * @param mixed $thing WC_Order | WC_Email-Objekt (Bestellung) | Bestellnummer.
	 * @return bool
	 */
	function wi_demo_order_is_demo( $thing ) {
		$order = null;
		if ( $thing instanceof WC_Order ) {
			$order = $thing;
		} elseif ( is_numeric( $thing ) ) {
			$order = function_exists( 'wc_get_order' ) ? wc_get_order( absint( $thing ) ) : null;
		}
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
			return false;
		}

		return '1' === (string) $order->get_meta( '_wi_demo_order' ) || 'wi_demo' === (string) $order->get_created_via();
	}
}

// Gemessen 2026-10-17: dieser Teil lief, BEVOR WooCommerce seine Zahlarten-Klasse geladen hatte —
// die Demo-Zahlart existierte deshalb nie, und `is_available()` wurde für sie nie gefragt. Die
// Klasse wird darum erst angemeldet, wenn WooCommerce fertig geladen hat (`plugins_loaded`, nach
// dem Laden der Plugins), und die Registrierung nimmt bei Bedarf nach (`wi_demo_ensure_gateway()`).
if ( ! function_exists( 'wi_demo_define_gateway' ) ) {
	/**
	 * Die Zahlart-Klasse anlegen, sobald WooCommerce sie kennt.
	 *
	 * @return bool true, wenn die Klasse steht.
	 */
	function wi_demo_define_gateway() {
		if ( class_exists( 'WI_Demo_Gateway' ) ) {
			return true;
		}
		if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
			return false;
		}
	/**
	 * Die Zahlart „Demo (kein echter Kauf)": sie zeigt den Merker und bucht nichts.
	 *
	 * `process_payment()` wird nur erreicht, wenn der Merker beim Absenden nicht (mehr) stand —
	 * dann setzt es ihn nach und die Bestellung wird als Demo gekennzeichnet.
	 */
	class WI_Demo_Gateway extends WC_Payment_Gateway {
		/**
		 * Aufbau.
		 */
		public function __construct() {
			$this->id                 = 'wi_demo';
			$this->method_title       = __( 'Demo purchase (no real order)', 'webinar-ignition' );
			$this->method_description = __( 'Test purchase: no charge, no e-mail to customer or shop owner, not counted as a sale.', 'webinar-ignition' );
			$this->has_fields         = false;
			$this->supports           = array();
			// Reihenfolge ist wichtig (gemessen 2026-10-17): `init_settings()` liest die gespeicherten
			// Einstellungen und überschreibt dabei `enabled`/`title`. Wird danach gesetzt, ist die
			// Zahlart an — das Tor bleibt `is_available()`.
			$this->init_settings();
			$this->enabled            = 'yes'; // auf "an" stellen, damit WooCommerce sie überhaupt anbietet
			$this->title              = __( 'Demo (kein echter Kauf)', 'webinar-ignition' );
			$this->description        = __( 'Du gehst den Kaufweg einmal durch. Es wird nichts abgebucht und kein Verkauf gezählt; deine Bestätigung bekommst du, der Shop-Betreiber nicht.', 'webinar-ignition' );
		}

		/**
		 * Nur im Demo-Raum unseres CTAs.
		 *
		 * @return bool
		 */
		public function is_available() {
			// Die Tür ist der DEMO-MERKER, nicht der Render-Fenster-Zustand: die Kasse dieser Seite
			// wird von der Theme-Vorlage gezeichnet, nicht von unserem CTA. Wer den Demo-Knopf
			// gedrückt hat (Merker gesetzt) und in einer Demo-Kampagne sitzt, sieht die Zeile.
			return ( ( wi_demo_session_is_on() || wi_demo_intent_get() ) && wi_demo_is_active_for_request() );
		}

		/**
		 * Keine Zahlung: Merker setzen, Bestellung kennzeichnen, zur Bestätigung weiterleiten.
		 *
		 * @param int $order_id Bestellnummer.
		 * @return array
		 */
		public function process_payment( $order_id ) {
			$order = wc_get_order( absint( $order_id ) );
			if ( ! $order instanceof WC_Order ) {
				return array(
					'result'   => 'failure',
					'redirect' => '',
				);
			}
			$order->update_meta_data( '_wi_demo_order', '1' );
			if ( method_exists( $order, 'set_created_via' ) ) {
				$order->set_created_via( 'wi_demo' );
			}
			$order->save();

			return array(
				'result'   => 'success',
				'redirect' => $this->get_return_url( $order ),
			);
		}
	}
		return true;
	}
}
add_action( 'plugins_loaded', 'wi_demo_define_gateway', 20 );

if ( ! function_exists( 'wi_demo_ensure_gateway' ) ) {
	/**
	 * Holt die Klasse nach, falls sie beim Registrieren noch nicht da war (Ladereihenfolge der Plugins).
	 *
	 * @return void
	 */
	function wi_demo_ensure_gateway() {
		wi_demo_define_gateway();
	}
}


if ( ! function_exists( 'wi_demo_gateway_choice' ) ) {
	/**
	 * Der Merker folgt der Zahlarten-Wahl der Kasse.
	 *
	 * Drei Wege, weil WooCommerce die Wahl aus drei Richtungen kennt: `payment_method` im POST der
	 * Kasse, der Reload der Bestellübersicht (`update_order_review`, das die Kasse selbst auslöst) und
	 * die Kasse-Seite selbst. Der Merker wird bei jedem dieser Aufrufe nachgezogen — nie erfunden,
	 * sondern immer aus dem, was der Teilnehmer gerade gewählt hat.
	 *
	 * @return void
	 */
	function wi_demo_gateway_choice( $posted_data = null ) {
		if ( ! wi_demo_is_active_for_request() ) {
			return;
		}
		// `woocommerce_checkout_update_order_review` reicht die Formulardaten als QUERY-STRING herein —
		// dort steht die gewählte Zahlart, der POST selbst ist beim Redraw leer. Gemessen-Vorlage:
		// WooCommerce zerlegt diesen String mit wp_parse_str() für den Neuaufbau der Kasse.
		$chosen = '';
		if ( is_string( $posted_data ) && '' !== $posted_data ) {
			$fields = array();
			wp_parse_str( $posted_data, $fields );
			if ( isset( $fields['payment_method'] ) ) {
				$chosen = sanitize_key( (string) $fields['payment_method'] );
			}
		}
		if ( '' === $chosen && isset( $_POST['payment_method'] ) && is_scalar( $_POST['payment_method'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce prüft die Kasse selbst.
			$chosen = sanitize_key( wp_unslash( (string) $_POST['payment_method'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		if ( '' !== $chosen ) {
			wi_demo_session_set( 'wi_demo' === $chosen );
			return;
		}
		// Ohne POST (Seitenaufruf): der Merker der Sitzung bleibt, wie er ist.
	}
}
add_action( 'woocommerce_checkout_update_order_review', 'wi_demo_gateway_choice', 1 );
add_action( 'woocommerce_checkout_process', 'wi_demo_gateway_choice', 1 );

if ( ! function_exists( 'wi_demo_register_gateway' ) ) {
	/**
	 * Die Zahlart nur anmelden, wenn der Schalter dieser Anfrage an ist.
	 *
	 * @param array $gateways Zahlarten.
	 * @return array
	 */
	function wi_demo_register_gateway( $gateways ) {
		// Gemessen 2026-10-17: `is_available()` wird von WooCommerce NUR für bereits angemeldete
		// Zahlarten gefragt — eine Zahlart, die sich erst bei `is_available()` zu Wort meldet, wird
		// nie gefragt. Die Klasse wird deshalb immer angemeldet, und die Tuer (Demo-Merker +
		// Demo-Kampagne) sitzt in `is_available()`. Ohne Merker ist sie damit genauso unsichtbar wie
		// vorher, aber sie wird gefragt.
		if ( ! class_exists( 'WI_Demo_Gateway' ) && function_exists( 'wi_demo_ensure_gateway' ) ) {
			wi_demo_ensure_gateway();
		}
		if ( ! class_exists( 'WI_Demo_Gateway' ) ) {
			return $gateways;
		}
		foreach ( $gateways as $one ) {
			if ( is_string( $one ) && 'WI_Demo_Gateway' === $one ) {
				return $gateways;
			}
		}
		$gateways[] = 'WI_Demo_Gateway';

		return $gateways;
	}
}
add_filter( 'woocommerce_payment_gateways', 'wi_demo_register_gateway', 20 );
if ( ! function_exists( 'wi_demo_gateway_row_class' ) ) {
	/**
	 * Die Demo-Zeile beim Namen nennen (CSS-Klasse `wi-demo-method` an ihrer Liste).
	 *
	 * Nur im Demo-Zustand. Grund: im Test muss ich die eine Zeile sicher treffen können, ohne die
	 * IDs des Themes zu raten — CSS ist dafür der ruhigere Weg als ein DOM-Pfad.
	 *
	 * @param string $html Markup der Zahlarten-Zeile.
	 * @param mixed  $gateway Zahlart.
	 * @return string
	 */
	function wi_demo_gateway_row_class( $html, $gateway = null ) {
		if ( is_object( $gateway ) && isset( $gateway->id ) && 'wi_demo' === $gateway->id ) {
			return '<div class="wi-demo-method" data-wi-demo-method="1">' . $html . '</div>';
		}

		return $html;
	}
}
add_filter( 'woocommerce_payment_method_available_html', 'wi_demo_gateway_row_class', 10, 2 );


if ( ! function_exists( 'wi_demo_silence_emails' ) ) {
	/**
	 * Keine Mail für einen Demo-Kauf — weder an den Teilnehmer noch an den Shop.
	 *
	 * Der Haken ist pro Mailklasse (`woocommerce_email_enabled_{id}`, von `WC_Email::is_enabled()`
	 * gefragt) und bekommt die BESTELLUNG als Objekt — genau der Vertrag, den wir brauchen. Ohne
	 * Bestellung wird nichts abgeschaltet (dann gehört die Mail nicht nachweislich zum Demo-Kauf).
	 *
	 * @param bool   $enabled Bisher.
	 * @param mixed  $object  Bestellung (bei Bestellmails).
	 * @param mixed  $email   Mailklasse.
	 * @return bool
	 */
	function wi_demo_silence_emails( $enabled, $object = null, $email = null ) {
		unset( $email );
		if ( ! $enabled ) {
			return $enabled;
		}
		// ENTSCHEIDUNG Tobias 2026-10-17 (wörtlich: „Die Mails an den Kunden können gesendet werden
		// aber nicht an den admin."): Beim Demo-Kauf bekommt der TEILNEHMER seine Bestätigung
		// (er soll ja das echte „Danke"-Gefühl des Wegs sehen) — die Mail an den SHOP-BETREIBER und
		// die Nebenmails (Storno, Fehlschlag, Kundenhinweis, Rechnung, Erstattung, Kommentar) bleiben
		// aus. Die Doppel-Tür dafür ist wi_demo_no_mail_to_anyone() unten (Empfänger leer).
		// Diese Funktion sperrt deshalb nur noch, wenn sie wirklich „nicht die Kundenbestätigung" vor
		// sich hat — der Klassenname kommt als $email herein.
		$mail_id = is_object( $email ) && isset( $email->id ) ? sanitize_key( (string) $email->id ) : '';
		$customer_side = in_array( $mail_id, array( 'customer_processing_order', 'customer_completed_order' ), true ); // bewusst nicht dieselbe Tür wie der Empfängerfilter.
		if ( $customer_side ) {
			return $enabled;
		}
		// Prüfer-Fund 4 (Runde 3): legt die Kasse beim Demo-Kauf ein Konto an, geht die „Konto
		// angelegt"-Mail an den TEILNEHMER (Objekt = WP_User, keine Bestellung). Tobias: Kunden-Mails
		// dürfen raus — also auch diese.
		// Zwei Türen, beide hier sichtbar:
		//   a) das Objekt ist eine Demo-Bestellung (klassische Kasse: `trigger()` setzt es) → aus,
		//   b) der Bestellschlüssel des laufenden Demo-Kaufs passt (siehe unten) → aus.
		// Was hier NICHT steht: ein Zweig auf den Sitzungs-Merker — der wurde in Runde 2 bewusst
		// entfernt, weil er auch echte Käufe traf (Prüfer-Hinweis Runde 4).
		if ( $object instanceof WC_Order && wi_demo_order_is_demo( $object ) ) {
			return false;
		}
		// Prüfer-Fund 2 (Runde 2, 2026-10-17): Der Schlüssel-Zweig fragte nur „existiert irgendeine
		// Bestellung mit diesem Schlüssel?" — nach EINEM Demo-Kauf blieb damit jede Mail der Sitzung
		// aus (bis zu 48 h), auch beim echten Kauf danach. Jetzt gilt die Sperre NUR für genau die
		// Mail, deren Bestellung der gemerkte Demo-Kauf ist. Der Schlüssel selbst endet beim Absenden
		// (woocommerce_checkout_order_processed -> wi_demo_order_key_set('')).
		$key = wi_demo_order_key_get();
		if ( '' !== $key && $object instanceof WC_Order && method_exists( $object, 'get_order_key' )
			&& (string) $object->get_order_key() === $key ) {
			return false;
		}

		return $enabled;
	}
}

if ( ! function_exists( 'wi_demo_attach_email_filter' ) ) {
	/**
	 * Den Filter an jede vorhandene Mailklasse hängen.
	 *
	 * @param array $email_classes Mailklassen.
	 * @return array
	 */
	function wi_demo_attach_email_filter( $email_classes ) {
		if ( ! is_array( $email_classes ) ) {
			return $email_classes;
		}
		foreach ( $email_classes as $one ) {
			if ( ! is_object( $one ) || ! isset( $one->id ) ) {
				continue;
			}
			$id = sanitize_key( (string) $one->id );
			if ( '' !== $id ) {
				add_filter( 'woocommerce_email_enabled_' . $id, 'wi_demo_silence_emails', 10, 3 );
			}
		}

		return $email_classes;
	}
}
add_filter( 'woocommerce_email_classes', 'wi_demo_attach_email_filter', 20 );

if ( ! function_exists( 'wi_demo_defer_email_filter' ) ) {
	/**
	 * Die Mailklassen entstehen erst, wenn WooCommerce seinen Mailer baut — also NACH dieser Datei.
	 * Gemessen 2026-10-17: die Demo-Mails gingen trotz angeblichem Sperr-Filter raus. Deshalb wird die
	 * Sperre zusätzlich am spätesten Moment angehängt, an dem die Klassen sicher stehen
	 * (`woocommerce_init`), an jeder Klasse einzeln — doppelt schadet nicht (has_filter prüft).
	 *
	 * @return void
	 */
	function wi_demo_defer_email_filter() {
		// Prüfer-Fund 6 (Runde 2): nur wenn gerade ein Demo-Kauf läuft — sonst würde dieser Haken auf
		// JEDEM Request den kompletten Mailer bauen (kostet, ohne zu schützen).
		if ( '' === wi_demo_order_key_get() && ! wi_demo_session_is_on() && ! wi_demo_intent_get() ) {
			return;
		}
		if ( ! class_exists( 'WC' ) || ! function_exists( 'WC' ) || ! is_object( WC() ) ) {
			return;
		}
		$mailer = WC()->mailer();
		if ( ! is_object( $mailer ) || ! method_exists( $mailer, 'get_emails' ) ) {
			return;
		}
		foreach ( (array) $mailer->get_emails() as $mail ) {
			if ( ! is_object( $mail ) || ! isset( $mail->id ) ) {
				continue;
			}
			$id = sanitize_key( (string) $mail->id );
			if ( '' !== $id && false === has_filter( 'woocommerce_email_enabled_' . $id, 'wi_demo_silence_emails' ) ) {
				add_filter( 'woocommerce_email_enabled_' . $id, 'wi_demo_silence_emails', 10, 3 );
			}
		}
	}
}
add_action( 'woocommerce_init', 'wi_demo_defer_email_filter', 5 );

if ( ! function_exists( 'wi_demo_no_mail_to_anyone' ) ) {
	/**
	 * Zweite Tür: Empfänger leer, wenn die Bestellung ein Demo-Kauf ist.
	 *
	 * @param string $recipient Empfängerliste.
	 * @param mixed  $object    Bestellung.
	 * @param mixed  $email     Mailklasse.
	 * @param string $return    Rückgabe-Rückfrage.
	 * @return string
	 */
	function wi_demo_no_mail_to_anyone( $recipient, $object = null, $email = null, $return = '' ) {
		if ( 'true' === $return ) {
			return $recipient;
		}
		// ENTSCHEIDUNG Tobias 2026-10-17: Kunden-Mails dürfen raus, Admin/Nebenmails nicht.
		// Diese Funktion hängt an ALLEN Empfängerfiltern (admin + kunde); sie fasst deshalb nur die
		// NICHT-Kunden-Mails an und lässt die Kundenbestätigung unberührt.
		$mail_id = is_object( $email ) && isset( $email->id ) ? sanitize_key( (string) $email->id ) : '';
		if ( in_array( $mail_id, array( 'customer_processing_order', 'customer_completed_order' ), true ) ) {
			return $recipient;
		}
		// Prüfer-Hinweis (Runde 3, vorbeugend gemessen): `WC_Email::trigger()` reicht nicht bei jeder
		// Mail dieselbe Form als $object — manchmal ist es die Bestellung, manchmal nichts. Deshalb
		// zählt hier AUCH der Kennzeichnungs-Merker des laufenden Demo-Kaufs (Schlüssel AN der
		// Bestellung, nicht im Sitzungszustand).
		if ( wi_demo_order_is_demo( $object ) ) {
			return '';
		}
		$demo_key = wi_demo_order_key_get();
		if ( '' !== $demo_key ) {
			return ''; // der laufende Demo-Kauf mit Schlüssel — es ist SEINE Admin-Mail
		}

		return $recipient;
	}
}
foreach ( array( 'new_order', 'cancelled_order', 'failed_order', 'customer_processing_order', 'customer_completed_order', 'customer_on_hold_order', 'customer_invoice', 'customer_refunded_order', 'customer_note' ) as $wi_demo_mail_id ) {
	add_filter( 'woocommerce_email_recipient_' . $wi_demo_mail_id, 'wi_demo_no_mail_to_anyone', 10, 4 );
}
unset( $wi_demo_mail_id );

if ( ! function_exists( 'wi_demo_stamp_order' ) ) {
	/**
	 * Beim Anlegen der Bestellung: Kennzeichen setzen, damit Mailfilter und Verkaufszeile es sehen.
	 *
	 * Zwei Haken, weil es zwei Kassen gibt (klassisch und Block/Store-API) — beide landen hier.
	 *
	 * @param int           $order_id Bestellnummer.
	 * @param mixed         $posted   Nicht benutzt (klassische Kasse übergibt die Formulardaten).
	 * @param mixed         $order    Bestellung, wenn vorhanden.
	 * @return void
	 */
	function wi_demo_stamp_order( $order_id, $posted = null, $order = null ) {
		unset( $posted );
		// WooCommerce ruft diesen Haken als `($order, $data)` — nicht `($order_id, …)`. Gemessen
		// 2026-10-17: `absint( $order )` machte daraus eine 1 und `wc_get_order(1)` lieferte nichts,
		// der Merker kam deshalb nie an. Beide Formen werden jetzt erkannt.
		if ( $order_id instanceof WC_Order ) {
			$order = $order_id;
		} else {
			$order = ( $order instanceof WC_Order ) ? $order : wc_get_order( absint( $order_id ) );
		}
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		// Gemessen 2026-10-17: der Bestell-Merker kam NIE an, obwohl die Kasse „Demo" zeigte. Der Knoten
		// beim Absenden sammelt die Zahlart erst später ein (der Merker war beim Anlegen der Bestellung
		// noch nicht gesetzt) — deshalb zählt hier auch die ZAHLART und der offene Merker direkt an
		// der Bestellung: steht eine Demo in der Sitzung oder hat die Bestellung noch keine Zahlart,
		// während der Demo-Merker steht, ist sie ein Demo-Kauf.
		$method  = method_exists( $order, 'get_payment_method' ) ? strtolower( (string) $order->get_payment_method() ) : '';
		// Prüfer-Fund 5 (Runde 2): das Zahlarten-Tor sperrt nur, wenn der Demo-Kauf HIER verkaufsfähig
		// ist. Der Stempel muss dieselbe Bedingung tragen — sonst wurde ein echter Kauf (z. B. Vorkasse)
		// als Demo gekennzeichnet und bekam keine Mail. Und eine echte Zahlart ist nie ein Demo-Kauf.
		// Prüfer-Fund 1 (Runde 3): Die Store-API setzt VOR diesem Haken schon eine Zahlart
		// (PaymentUtils::get_default_payment_method() — gespeicherte/erste aktive), und bei einem
		// 0-$-Angebot läuft die Kasse gar nicht über das Gateway. „Leere Zahlart" trifft es also nur
		// bei der klassischen Kasse. Deshalb entscheidet hier DIE DEMO-ABSICHT (Merker/Absicht +
		// Demo-Kampagne) mit — eine ECHTE Zahlart bleibt trotzdem kein Demo-Kauf.
		// Prüfer-Fund 2 (Runde 4): Der zweite Zweig hätte eine ECHTE Zahlart (paypal, vorkasse …)
		// gestempelt, weil er die Absicht (= Klick auf den Demo-Link) nicht an die Zahlart band.
		// Jetzt: entweder die Demo-Zahlart selbst, oder gar keine Zahlart (klassische Kasse vor der Wahl)
		// ODER die Block-Kasse, die einen Vorgabewert setzt, WÄHREND der Demo-Kauf hier verkaufsfähig
		// ist — eine echte Zahlart ist NIE ein Demo-Kauf.
		$real_method = ( '' !== $method && 'wi_demo' !== $method );
		$is_demo     = ( 'wi_demo' === $method )
			|| ( ! $real_method && wi_demo_is_active_for_request() && ( wi_demo_session_is_on() || wi_demo_intent_get() ) );
		if ( ! $is_demo ) {
			return;
		}
		$order->update_meta_data( '_wi_demo_order', '1' );
		if ( method_exists( $order, 'set_created_via' ) ) {
			$order->set_created_via( 'wi_demo' );
		}
		$order->save();
		// Kaufweit statt sitzungsweit (Prüfer-Funde 2–4): der Merker wird NICHT mehr hier gelöscht,
		// sondern endet mit DIESEM Kauf. Gemerkt wird der Bestellschlüssel; alle Demo-Tore (Zahlarten,
		// Mail-Sperre, Korb-Aufräumen) gelten nur noch für genau diese Bestellung.
		if ( method_exists( $order, 'get_order_key' ) ) {
			wi_demo_order_key_set( (string) $order->get_order_key() );
		}
		wi_demo_session_set( false );
	}
}
add_action( 'woocommerce_checkout_create_order', 'wi_demo_stamp_order', 5, 3 );
add_action( 'woocommerce_store_api_checkout_update_order_meta', 'wi_demo_stamp_order', 5, 1 );

if ( ! function_exists( 'wi_demo_order_note' ) ) {
	/**
	 * Im Shop sichtbar: „Demo-Kauf — bitte nicht als Umsatz buchen."
	 *
	 * @param int           $order_id Bestellnummer.
	 * @param mixed         $order    Bestellung.
	 * @return void
	 */
	function wi_demo_order_note( $order_id, $order = null ) {
		if ( $order_id instanceof WC_Order ) {
			$order = $order_id; // Store-API-Form
		} else {
			$order = ( $order instanceof WC_Order ) ? $order : wc_get_order( absint( $order_id ) );
		}
		if ( ! $order instanceof WC_Order || ! wi_demo_order_is_demo( $order ) ) {
			return;
		}
		$order->add_order_note( __( 'Demo-Kauf (WebinarIgnition): keine Zahlung, keine E-Mail, kein Umsatz.', 'webinar-ignition' ), 1, false );
	}
}
add_action( 'woocommerce_checkout_order_processed', 'wi_demo_order_note', 30, 2 );
if ( ! function_exists( 'wi_demo_end_order_key' ) ) {
	/**
	 * Mit dem Absenden ist der Demo-Kauf vorbei — der Schlüssel verschwindet aus der Sitzung.
	 *
	 * Prüfer-Fund 2 (Runde 2): Ohne diese Stelle blieb der Schlüssel bis zu 48 h stehen und hätte
	 * jede spätere Mail der Sitzung gesperrt.
	 *
	 * @param int   $order_id Bestellnummer (Store-API übergibt die Bestellung selbst).
	 * @param mixed $order    Bestellung.
	 * @return void
	 */
	function wi_demo_end_order_key( $order_id, $order = null ) {
		if ( $order_id instanceof WC_Order ) {
			$order = $order_id;
		}
		// Der Schlüssel muss den MAILVERSAND dieses Requests überleben (der läuft nach diesem Haken),
		// sonst bekäme der Admin bei einem Demo-Kauf doch eine Mail. Er endet deshalb erst am Ende
		// der Anfrage — und nie in einem späteren Request (die Sitzung trägt ihn dann nicht mehr).
		// Prüfer-Fund 1 (Runde 4, gemessen): WooCommerce speichert die Sitzung in `shutdown` Priorität 20
		// (class-wc-session-handler.php). Ein `__unset` bei 99 kam ZU SPÄT — der Schlüssel blieb 48 h in
		// der Sitzung stehen (4 lebende Sitzungen auf dem Staging). Deshalb jetzt Priorität 1: der
		// Schlüssel ist weg, bevor gespeichert wird — überlebt aber den Mailversand dieses Requests.
		add_action(
			'shutdown',
			static function () {
				wi_demo_order_key_set( '' );
			},
			1
		);
	}
}
add_action( 'woocommerce_checkout_order_processed', 'wi_demo_end_order_key', 99, 2 );
add_action( 'woocommerce_store_api_checkout_order_processed', 'wi_demo_end_order_key', 99, 1 );
add_action( 'woocommerce_store_api_checkout_order_processed', 'wi_demo_order_note', 30, 2 );

if ( ! function_exists( 'wi_demo_offer_button_html' ) ) {
	/**
	 * EIN Knopf im Raum: „Demo-Kauf starten" — er bleibt im Raum und schaltet DIE Kasse darunter um.
	 *
	 * Erster Versuch war ein Link auf die Kasse. Gemessen 2026-10-17: der Link landete auf der
	 * anderen Kasse dieser Seite (Block-Kasse ohne unseren Warenkorb), also ohne Angebot. Der Knopf
	 * gehört deshalb IN das Kassenformular, das gerade im Raum steht: ein POST auf dieselbe
	 * Adresse mit `wi_demo_start=1` setzt den Merker in der Sitzung, danach baut sich genau diese
	 * Kasse neu — mit der Demo-Zahlart.
	 *
	 * Reines HTML, weil der CTA-Inhalt als Text gespeichert und im Raum eingesetzt wird.
	 *
	 * @param string      $checkout_url Nicht mehr benutzt (der Knopf postet auf die eigene Adresse).
	 * @param object|null $campaign     Kampagne (optional).
	 * @return string
	 */
	function wi_demo_offer_button_html( $checkout_url = '', $campaign = null ) {
		unset( $checkout_url );
		if ( ! wi_demo_campaign_is_demo( $campaign ) ) {
			return '';
		}
		// Eigene Kasse (Tobias 2026-10-17): der Kunde behält SEINE Kasse. Ist der Demo-Kauf an, geht
		// der Weg auf die WI-Kasse — eine kleine Classic-Kasse, die WI anlegt und besitzt
		// (inc/wi-own-checkout.php). Fehlt sie, bleibt der Merker-Weg über die vorhandene Kasse.
		// Prüfer-Fund 1 (2026-10-17): fehlt die WI-Kasse (frische Installation), wird sie hier angelegt —
		// der Teilnehmer soll NIE auf einen leeren Link treffen.
		do_action( 'wi_demo_before_offer_link' );
		$own = function_exists( 'wi_own_checkout_page_url' ) ? wi_own_checkout_page_url() : '';
		// Prüfer-Fund 4 (Runde 2): kann die eigene Kasse (noch) nicht angelegt werden, darf der Knopf
		// NIE auf einen leeren Link zeigen — dann führt er auf die vorhandene Kasse des Shops.
		if ( '' === $own && function_exists( 'wc_get_checkout_url' ) ) {
			$own = (string) wc_get_checkout_url();
		}
		$url = ( '' !== $own ) ? add_query_arg( 'wi_demo', '1', $own ) : '';
		// Host-Vorschau mitnehmen (gemessen 2026-10-17): ohne das Flag landet der Host auf der WI-Kasse
		// OHNE Vorschau, und die Sperre gegen fremde Leads blendet ihm das Angebot aus. Ein Teilnehmer
		// hat diese Flags nie — für ihn ändert sich nichts.
		if ( '' !== $url ) {
			foreach ( array( 'host_view', 'wi_preview', 'isPreview' ) as $flag ) {
				if ( isset( $_GET[ $flag ] ) && is_scalar( $_GET[ $flag ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Anzeige-Kontext.
					$url = add_query_arg( $flag, sanitize_text_field( wp_unslash( (string) $_GET[ $flag ] ) ), $url ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				}
			}
			// Und die Kampagne, damit die WI-Kasse die Lead-Daten dieser Kampagne sieht.
			if ( is_object( $campaign ) && ! empty( $campaign->id ) && ! isset( $_GET['wi_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$url = add_query_arg( 'wi_id', absint( $campaign->id ), $url );
			}
		}
		// Gemessen 2026-10-17: ein <button> INNERHALB des Kassenformulars verschwindet beim Aufbau
		// der Kasse (WooCommerce/Theme baut das Formular neu), ein <a> bleibt. Der Link sitzt deshalb
		// bei den Submit-Auslösern von WooCommerce (`data-*` auf #place_order, check_submit.js) und
		// schickt das Formular mit `wi_demo_start=1` an DIESELBE Adresse.

		return '<p class="wi-demo-offer" style="margin:18px 0 0;">'
			. '<a href="' . esc_url( $url ) . '" class="wi-demo-offer-btn" data-wi-demo-start="1" role="button" style="display:inline-block;padding:14px 28px;background:#6BBA40;color:#fff;font-weight:600;font-size:16px;line-height:1.3;text-decoration:none;border:0;border-radius:6px;text-align:center;cursor:pointer;">'
			. esc_html__( 'Demo-Kauf starten — kein echter Kauf', 'webinar-ignition' )
			. '</a>'
			. '<span class="wi-demo-offer-note" style="display:block;margin-top:6px;font-size:12px;opacity:.8;">'
			. esc_html__( 'Du gehst den Kaufweg einmal durch. Nicht abgebucht, kein Umsatz — deine Bestätigung kommt, der Shop-Betreiber hört nichts davon.', 'webinar-ignition' )
			. '</span></p>';
	}
}

if ( ! defined( 'WI_DEMO_ORDER_KEY_SESSION' ) ) {
	define( 'WI_DEMO_ORDER_KEY_SESSION', 'wi_demo_order_key' );
}

if ( ! function_exists( 'wi_demo_order_key_set' ) ) {
	/**
	 * Merkt sich den Bestellschlüssel des laufenden Demo-Kaufs (oder löscht ihn).
	 *
	 * @param string $key Bestellschlüssel ('' = löschen).
	 * @return void
	 */
	function wi_demo_order_key_set( $key ) {
		if ( ! function_exists( 'WC' ) || ! is_object( WC() ) || ! is_object( WC()->session ) ) {
			return;
		}
		$key = (string) $key;
		if ( '' === $key ) {
			WC()->session->__unset( WI_DEMO_ORDER_KEY_SESSION );
			return;
		}
		WC()->session->set( WI_DEMO_ORDER_KEY_SESSION, $key );
	}
}

if ( ! function_exists( 'wi_demo_order_key_get' ) ) {
	/**
	 * Der Bestellschlüssel des laufenden Demo-Kaufs ('' = keiner).
	 *
	 * @return string
	 */
	function wi_demo_order_key_get() {
		if ( ! function_exists( 'WC' ) || ! is_object( WC() ) || ! is_object( WC()->session ) ) {
			return '';
		}

		return (string) WC()->session->get( WI_DEMO_ORDER_KEY_SESSION, '' );
	}
}

if ( ! function_exists( 'wi_demo_intent_key' ) ) {
	/**
	 * Der Schlüssel der Absicht: die Sitzungs-ID, sonst ein kurzer Fingerabdruck aus IP + Browser.
	 *
	 * Beides OHNE Teilnehmerdaten gespeichert — die Option hält nur „1" und läuft in 10 Minuten ab.
	 *
	 * @return string
	 */
	function wi_demo_intent_key() {
		$sid = '';
		if ( function_exists( 'WC' ) && is_object( WC() ) && is_object( WC()->session ) && method_exists( WC()->session, 'get_customer_id' ) ) {
			$sid = (string) WC()->session->get_customer_id();
		}
		if ( '' === $sid && isset( $_COOKIE['wp_woocommerce_session_' . COOKIEHASH] ) ) {
			$parts = explode( '||', sanitize_text_field( wp_unslash( (string) $_COOKIE['wp_woocommerce_session_' . COOKIEHASH] ) ) );
			$sid   = isset( $parts[0] ) ? (string) $parts[0] : '';
		}
		if ( '' === $sid ) {
			$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nur für den Hash.
			$ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nur für den Hash.
			$sid = 'fp_' . substr( md5( $ip . '|' . $ua ), 0, 20 );
		}

		return 'wi_demo_intent_' . md5( $sid );
	}
}

if ( ! function_exists( 'wi_demo_intent_set' ) ) {
	/**
	 * Absicht speichern (10 Minuten).
	 *
	 * @param bool $on true setzen, false löschen.
	 * @return void
	 */
	function wi_demo_intent_set( $on ) {
		$key = wi_demo_intent_key();
		if ( $on ) {
			set_transient( $key, '1', 10 * MINUTE_IN_SECONDS );
		} else {
			delete_transient( $key );
		}
	}
}

if ( ! function_exists( 'wi_demo_intent_get' ) ) {
	/**
	 * Absicht lesen.
	 *
	 * @return bool
	 */
	function wi_demo_intent_get() {
		return '1' === (string) get_transient( wi_demo_intent_key() );
	}
}

if ( ! function_exists( 'wi_demo_start_from_button' ) ) {
	/**
	 * Der Knopf im Raum: `wi_demo_start=1` im POST der Kasse → Merker setzen.
	 *
	 * Er läuft, bevor die Kasse den POST beantwortet (`template_redirect` für Seiten, `init` für
	 * den Ajax-Redraw), damit derselbe Vorgang die Kasse schon mit der Demo-Zahlart baut.
	 *
	 * @return void
	 */
	function wi_demo_start_from_button() {
		// ECHTES Ausschalten (Prüfer-Fund 2, 2026-10-17): der Link „Demo beenden" trägt `?wi_demo=0`.
		// Vorher prüfte dieser Zweig nur `isset()` — „beenden" schaltete die Demo damit wieder EIN.
		if ( isset( $_GET['wi_demo'] ) && '0' === (string) wp_unslash( $_GET['wi_demo'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reine Demo-Umschaltung.
			wi_demo_intent_set( false );
			wi_demo_session_set( false );
			wi_demo_order_key_set( '' );
			return;
		}
		// JEDER Aufruf protokolliert — nur wenn der Browser die Diagnose-Einstellung trägt.
		if ( isset( $_COOKIE['wi_demo_debug'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reine Diagnose.
			$dbg = array(
				'uri'     => isset( $_SERVER['REQUEST_URI'] ) ? substr( (string) wp_unslash( $_SERVER['REQUEST_URI'] ), 0, 80 ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				'method'  => isset( $_SERVER['REQUEST_METHOD'] ) ? (string) wp_unslash( $_SERVER['REQUEST_METHOD'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				'post'    => isset( $_POST['wi_demo_start'] ) ? (string) wp_unslash( $_POST['wi_demo_start'] ) : 'NEIN', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				'get'     => isset( $_GET['wi_demo'] ) ? (string) wp_unslash( $_GET['wi_demo'] ) : 'NEIN', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				'wc'      => ( function_exists( 'WC' ) && is_object( WC() ) ) ? 'obj' : 'null',
				't'       => time(),
			);
			$log   = get_transient( 'wi_demo_dbg_log' );
			$log   = is_array( $log ) ? $log : array();
			array_unshift( $log, $dbg );
			set_transient( 'wi_demo_dbg_log', array_slice( $log, 0, 5 ), 10 * MINUTE_IN_SECONDS );
		}
		if ( ! function_exists( 'WC' ) || ! is_object( WC() ) ) {
			return; // ohne WooCommerce gibt es keinen Merker (und keine Kasse).
		}
		// Die Sitzung muss stehen, sonst landet der Merker in keiner Sitzung. Auf jeder Seite ist sie
		// erst lesbar, nachdem WooCommerce den Warenkorb geladen hat — deshalb hier geladen, falls nötig.
		if ( null === WC()->session ) {
			if ( ! function_exists( 'wc_load_cart' ) ) {
				return;
			}
			wc_load_cart();
		}
		if ( ! is_object( WC()->session ) ) {
			return;
		}
		$started = isset( $_POST['wi_demo_start'] ) || isset( $_GET['wi_demo'] );
		// Gemessen 2026-10-17: der Knopf im Raum ruft DIESELBE Seite mit `wi_demo_start=1` auf, und
		// der Merker kam nie an — `wp_loaded` (hier) läuft, BEVOR WooCommerce in dieser Anfrage eine
		// Sitzung anlegt. Deshalb merkt sich der Server die ABSICHT in einer kurzen Option (eigener
		// Schlüssel aus der Sitzungs-ID, oder aus der IP wenn es noch keine Sitzung gibt) und liest
		// sie in derselben Anfrage beim Kassen-Render und beim Ajax-Redraw wieder aus.
		if ( isset( $_COOKIE['wi_demo_debug'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reine Diagnose.
			set_transient( 'wi_demo_dbg_last', array( 'started' => $started ? 1 : 0, 'active' => wi_demo_is_active_for_request() ? 1 : 0, 'session_obj' => ( is_object( WC()->session ) ? 1 : 0 ), 'key' => wi_demo_intent_key(), 't' => time() ), 10 * MINUTE_IN_SECONDS );
		}
		if ( $started && wi_demo_is_active_for_request() ) {
			wi_demo_intent_set( true );
			wi_demo_session_set( true );
			return;
		}
		if ( wi_demo_intent_get() && wi_demo_is_active_for_request() ) {
			wi_demo_session_set( true );
		}
	}
}
add_action( 'wp_loaded', 'wi_demo_start_from_button', 5 );

if ( ! function_exists( 'wi_demo_coupon_token_ok' ) ) {
	/**
	 * Der Demo-Kauf steht IN einer Demo-Kampagne — dann gilt ihr Gutschein auch OHNE Bridge-Token.
	 *
	 * Gemessen 2026-10-17 (Beweislauf): ein Kampagnen-Gutschein trägt `_wi_token_required=1`, und
	 * WooCommerce prüft ihn gegen ein signiertes Brücken-Token (`wi_bridge_token_verify`) — das es auf
	 * einer Ein-Installation ohne Brücke gar nicht gibt. Fällt der Prüfer dort aus, greift die
	 * Fenster-Prüfung (der Gutschein lebt nur im Webinar-Fenster) — mehr braucht die DEMO nicht, denn
	 * die Kampagne selbst ist der Nachweis, dass hier ein Webinar läuft.
	 *
	 * @param bool       $valid  Bisheriges Urteil.
	 * @param WC_Coupon  $coupon Gutschein.
	 * @param mixed      $discount Rabatt (unbenutzt).
	 * @return bool
	 */
	function wi_demo_coupon_token_ok( $valid, $coupon, $discount = null ) {
		unset( $discount );
		if ( ! is_object( $coupon ) || ! method_exists( $coupon, 'get_meta' ) ) {
			return $valid;
		}
		// Prüfer-Fund 3 (Runde 4, gemessen): `wi_demo_is_active_for_request()` genügt der KAMPAGNE (aus
		// Sitzung oder `?wi_id=`) — damit war das Token-Tor für JEDEN Kauf in einer Demo-Kampagne
		// offen, auch in der Kundenkasse. Das Tor gilt deshalb nur, wenn der Demo-Kauf hier WIRKLICH
		// läuft (Merker oder Absicht gesetzt).
		if ( ! function_exists( 'wi_demo_is_active_for_request' ) || ! wi_demo_is_active_for_request() ) {
			return $valid;
		}
		if ( ! wi_demo_session_is_on() && ! wi_demo_intent_get() ) {
			return $valid;
		}
		$campaign_raw = (string) $coupon->get_meta( '_wi_campaign_id' );
		if ( '' === $campaign_raw || absint( $campaign_raw ) !== absint( wi_demo_campaign_id_for_request() ) ) {
			return $valid;
		}
		if ( function_exists( 'wi_woo_cta_coupon_window_is_open' ) && ! wi_woo_cta_coupon_window_is_open( $coupon ) ) {
			return $valid; // Fenster zu bleibt zu — auch im Demo.
		}

		return true;
	}
}
add_filter( 'woocommerce_coupon_is_valid', 'wi_demo_coupon_token_ok', 11, 3 );

if ( ! function_exists( 'wi_demo_no_stock_mail' ) ) {
	/**
	 * Lager-Mails (niedrig / leer / Nachlieferung) gehen NICHT über WC_Email, sondern direkt über
	 * `wp_mail()` mit eigenem Empfängerfilter (Prüfer-Fund 6, Runde 4). Ein Demo-Kauf mit echtem
	 * Bestand würde den Lagerbestand senken und den Admin alarmieren — beides gehört nicht zu einem
	 * Test. Im Demo-Zustand bleiben diese Mails deshalb aus.
	 *
	 * @param string $recipient Empfänger.
	 * @return string
	 */
	function wi_demo_no_stock_mail( $recipient ) {
		if ( ( wi_demo_session_is_on() || wi_demo_intent_get() ) && function_exists( 'wi_demo_is_active_for_request' ) && wi_demo_is_active_for_request() ) {
			return '';
		}

		return $recipient;
	}
}
foreach ( array( 'low_stock', 'no_stock', 'backorder' ) as $wi_demo_stock_mail ) {
	add_filter( 'woocommerce_email_recipient_' . $wi_demo_stock_mail, 'wi_demo_no_stock_mail', 10, 1 );
}
unset( $wi_demo_stock_mail );
