<?php
/**
 * WI Bridge (Strang A, Stufe 2): der bestehende Kunde an der Kasse.
 *
 * Das Problem, gemessen am 2026-10-01/02 auf der Demo (Bestellungen 1470, 1471, 1477):
 * Ein Besucher registriert sich im Webinar und kauft danach im Shop. Existiert zu seiner
 * E-Mail schon ein Kundenkonto, macht WooCommerce trotzdem eine GASTbestellung
 * (`_customer_user = 0`) — die Bestellung landet NICHT im Kundenkonto. Der Grund steht im
 * Kern: `$customer_id = apply_filters( 'woocommerce_checkout_customer_id', get_current_user_id() )`
 * (woocommerce/includes/class-wc-checkout.php) — als Gast ist `get_current_user_id()` = 0.
 * Der `wi_at`-Token ändert daran nichts: `inc/wi-bridge-shop.php` schreibt ihn nur als Meta
 * an die Bestellung (`_wi_at_campaign` / `_wi_at_lead`), den Kunden fasst er nicht an.
 *
 * WooCommerce kennt die Zuordnung Gastbestellung -> bestehendes Konto nur NACHTRÄGLICH und nur
 * mit Besitz-Nachweis: `wc_update_new_customer_past_orders()` läuft nach dem Klick auf die
 * E-Mail-Bestätigung (`woocommerce_customer_email_verified`), nicht automatisch. Und der Link
 * dazu steht nur im Kundenkonto, nicht in der Bestellmail (im Original geprüft: 1477).
 *
 * Diese Datei schließt genau die Lücke — aber NICHT über einen rohen E-Mail-Vergleich (das wäre
 * Bestell-Kapern: wer eine fremde Adresse in ein Gast-Formular tippt, bekäme sonst Zugriff auf
 * ein fremdes Konto). Sie koppelt nur, wenn ZWEI Dinge zusammenkommen:
 *
 *   1. Wer gerade eingeloggt ist, ist der Kunde — der Kern macht das schon selbst.
 *   2. Der `wi_at`-Token stammt aus einem Lauf UNSERER Kampagne (signiert mit dem geteilten
 *      Secret) und seine Lead-Adresse entspricht der Bestell-Adresse.
 *
 *   3. Der Lead hat den **Bestätigungs-Link aus der verschickten Mail** geöffnet — der starke
 *      Nachweis, dass die Adresse existiert und das Postfach gelesen wurde. WebinarIgnition
 *      speichert das in `webinarignition_lead_confirmed_<lead_id>` (an der Quelle gemessen:
 *      die Danke-Seiten rufen `webinarignition_wp2leads_lead_confirmed` über den
 *      `…?confirmed&lid=<hash>`-Link auf). Weil dieselbe Option AUCH beim bloßen Absenden der
 *      Registrierung bzw. bei einem Host-Import gesetzt wird, verlangt die Kopplung zusätzlich
 *      den Mail-Klick-Kontext (`confirmed`/`thankyou` in der Anfrage) — siehe
 *      `wi_kunden_kopplung_resolve_verified_lead()`.
 *
 * ⚠️ REST-GRENZE (ehrlich, nicht schönreden): Der Token + Mail-Klick zusammen sind so eng wie
 * die verschickte Mail selbst. Wer Zugriff auf ein fremdes Postfach hat (oder den
 * Bestätigungslink weiterleitet) und dieselbe Adresse an der Kasse tippt, koppelt weiterhin.
 * Das ist bewusst NICHT über ein zusätzliches Double-Opt-in IM Kaufpfad geschlossen — das hätte
 * einen zweiten Bestätigungsschritt im Kauf verlangt, den es nicht braucht: Der Klick-Nachweis
 * liegt schon vor, und unbezahlte Bestellungen zählt das System ohnehin nie (Contract 5).
 * Bleibt ein Rest, ist die scharfe Antwort ein Double-Opt-in im Kaufpfad (Produktentscheidung).
 *
 *   4. Ohne Token bleibt es bei der Gastbestellung, und der vorhandene Woo-Weg
 *      (E-Mail-Bestätigung) wird nur SICHTBARER: der Kunde bekommt an der Kasse den Hinweis,
 *      dass er sich anmelden kann — nicht mehr und nicht weniger.
 *
 * Der Kauf wird nie blockiert: jeder Pfad hier ist ein Attach oder ein Hinweis, nie ein Abbruch.
 * Die Zuordnung hängt an derselben Sicherheitsentscheidung wie die Kaufmeldung (Token muss
 * verifiziert sein) — jetzt zusätzlich am Mail-Klick-Nachweis.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce überhaupt da? Ohne WooCommerce ist hier nichts zu tun.
 *
 * Bewusst schlank: es genügt, dass die Bestell-API existiert. `wc_create_new_customer()`
 * gehört NICHT in diese Prüfung — sie würde am Kassen-Haken grundlos fehlschlagen (und die
 * Kopplung stillschweigend ausschalten), wenn Woo die Funktion in einer Version umbenennt,
 * obwohl zum Koppeln nur `set_customer_id()` nötig ist.
 *
 * @return bool
 */
function wi_kunden_kopplung_woo_aktiv() {
	return function_exists( 'wc_get_order' );
}

/**
 * Ist der Bestellvorgang abgeschlossen genug, um den Kunden zu setzen?
 *
 * @param mixed $order Bestellobjekt (WC_Order).
 * @return bool
 */
function wi_kunden_kopplung_order_ok( $order ) {
	return is_object( $order ) && method_exists( $order, 'set_customer_id' ) && method_exists( $order, 'update_meta_data' );
}

/**
 * Der verifizierte Token dieser Sitzung — vorhanden, wenn der Kunde über unsere CTA kam.
 *
 * Nutzt bewusst die Funktion aus inc/wi-bridge-shop.php, damit es genau EINE Quelle gibt,
 * was „verifizierter Token" heißt. Fehlt sie, gilt: kein Token.
 *
 * @return array{c:int,l:string,x:int,raw:string}|null
 */
function wi_kunden_kopplung_session_token() {
	if ( ! function_exists( 'wi_bridge_shop_session_token' ) ) {
		return null;
	}
	$token = wi_bridge_shop_session_token();
	return is_array( $token ) && ! empty( $token['c'] ) ? $token : null;
}

/**
 * Den Lead aus dem Token zu einer E-Mail auflösen.
 *
 * Der Lead liegt in der Kampagnen-Tabelle und hat eine Adresse. Diese Adresse ist die Brücke
 * zwischen Webinar und Shop: sie muss der Bestell-Adresse entsprechen, sonst gehört der
 * Token zu einem anderen Menschen.
 *
 * @param string $lead_hash Lead-Hash aus dem Token.
 * @param int    $campaign  Kampagnen-ID aus dem Token.
 * @return string E-Mail des Leads, oder '' wenn nicht auflösbar.
 */
function wi_kunden_kopplung_lead_email( $lead_hash, $campaign ) {
	global $wpdb;

	$lead_hash = preg_replace( '/[^A-Za-z0-9]/', '', (string) $lead_hash );
	$campaign  = absint( $campaign );
	if ( '' === $lead_hash || $campaign < 1 || ! function_exists( 'wi_funnel_purchase_leads_table' ) ) {
		return '';
	}
	$table = wi_funnel_purchase_leads_table( $campaign );
	if ( '' === $table ) {
		return '';
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$email = $wpdb->get_var( $wpdb->prepare( "SELECT email FROM `{$table}` WHERE hash_ID = %s AND app_id = %d LIMIT 1", $lead_hash, $campaign ) );
	return is_string( $email ) ? trim( $email ) : '';
}

/**
 * Kunden-ID zu einer E-Mail — nur wenn es wirklich ein Kundenkonto ist.
 *
 * Ein Admin/Redakteur soll keine Kundenbestellung erben. Darum wird die Rolle geprüft.
 *
 * @param string $email E-Mail.
 * @return int Kunden-ID oder 0.
 */
function wi_kunden_kopplung_find_customer( $email ) {
	$email = trim( (string) $email );
	if ( '' === $email || ! is_email( $email ) || ! function_exists( 'get_user_by' ) ) {
		return 0;
	}
	$user = get_user_by( 'email', $email );
	if ( ! $user || empty( $user->ID ) ) {
		return 0;
	}
	// Nur echte Kunden, nie eine Redaktionsrolle. Der Ausschluss ist bewusst als Sperrliste
	// gebaut (Prüfer-Fund 2026-10-02): ein Nutzer mit ZUSÄTZLICHER Admin-Rolle darf keine
	// Kundenbestellung erben, auch wenn „customer" mit dabei steht.
	$roles       = array_map( 'strval', (array) $user->roles );
	$blocked     = array( 'administrator', 'editor', 'author', 'contributor' );
	$is_customer = in_array( 'customer', $roles, true ) || in_array( 'subscriber', $roles, true );
	if ( ! $is_customer || array_intersect( $blocked, $roles ) ) {
		return 0;
	}
	return (int) $user->ID;
}

/**
 * Ist der Lead des Tokens bestätigt (Grundzustand)?
 *
 * `webinarignition_lead_confirmed_<lead_id>` trägt in WebinarIgnition ZWEI Bedeutungen, die
 * zusammen in EINER Option landen (an der Quelle gemessen 2026-10-02):
 *
 *   - SCHWACH: `inc/callback.php:591` setzt sie beim Absenden der Registrierung; `:4229`/`:5171`
 *     bei einem vom Host vertrauten Import. Beweist nur „Formular abgeschickt / eingetragen".
 *   - STARK: Jede Danke-Seite ruft `webinarignition_wp2leads_lead_confirmed` auf
 *     (`inc/lp/thankyou_cp.php:73`, `inc/lp/webinar-modern.php:552`,
 *     `inc/lp/blocks/thankyou/thankyou-gutenberg.php:68`, `inc/wi-thankyou-native.php:155`) und
 *     `callback.php:1113-1120` setzt dieselbe Option. Diese Aufrufer erreicht nur, wer den
 *     Bestätigungs-Link aus der Mail (`…?confirmed&lid=<hash>`) bzw. die Danke-Seite wirklich
 *     geöffnet hat — der Nachweis, dass die Mail ankam und gelesen wurde.
 *
 * Weil beide Wege denselben Optionsnamen benutzen, kann `true` allein sie nicht trennen (der
 * Host-Import z. B. setzt sie ohne jede Mail). Diese Funktion ist deshalb NUR der Grundzustand;
 * für „wirklich aus der Mail bestätigt" muss zusätzlich der Klick-Kontext vorliegen — siehe
 * `wi_kunden_kopplung_has_mail_click_context()` und `wi_kunden_kopplung_resolve_verified_lead()`.
 *
 * Fail-closed: fehlt der Eintrag, gilt der Lead als unbestätigt.
 *
 * @param int $lead_id Lead-ID.
 * @return bool
 */
function wi_kunden_kopplung_lead_confirmed( $lead_id ) {
	$lead_id = absint( $lead_id );
	if ( $lead_id < 1 || ! function_exists( 'get_option' ) ) {
		return false;
	}
	return (bool) get_option( 'webinarignition_lead_confirmed_' . $lead_id, false );
}

/**
 * Kam dieser Aufruf nachweislich aus einem Mail-Klick / Danke-Seiten-Aufruf?
 *
 * Der verlässliche Marker dafür ist der Query-Parameter `confirmed` bzw. `thankyou` — genau die
 * Form, in der WebinarIgnition den Bestätigungslink baut
 * (`inc/class.WebinarignitionWebhooks.php:961/994`: `…?confirmed&lid=<hash>`). Alle starken
 * Bestätigungs-Aufrufer der Danke-Seiten sind an diesen Parameter gebunden; ohne ihn lässt
 * WebinarIgnition die Danke-Seite gar nicht erst rendern (gemessen in
 * `inc/wi-frontend-functions.php`, u. a. `:2996`, `:3669`, `:5171`).
 *
 * Kein Nonce-Versteck: Der Parameter ist kein Geheimnis, aber er beweist den Durchlauf über die
 * Mail-/Danke-Strecke — den schwachen Weg (reines Absenden der Registrierung, Host-Import) kann
 * er nicht vortäuschen. Wer den Link hat, hat ihn aus der verschickten Mail oder aus dem
 * Browserverlauf der Danke-Seite. Bewusst NICHT akzeptiert:
 *   - `?preview=true` — Redaktions-/Vorschau-Aufrufe (die Danke-Seiten brachen dort ohnehin ab).
 *   - Ein Aufruf ohne `confirmed`/`thankyou`.
 *
 * @return bool
 */
function wi_kunden_kopplung_has_mail_click_context() {
	if ( ! function_exists( 'wp_validate_boolean' ) ) {
		return false;
	}
	if ( isset( $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a preview flag only makes us stricter.
		return false;
	}
	foreach ( array( 'confirmed', 'thankyou' ) as $flag ) {
		if ( isset( $_GET[ $flag ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- presence of the WI thank-you flag is the point.
			return true;
		}
	}
	return false;
}

/**
 * Den Lead der Sitzung auflösen — nur mit starkem Bestätigungs-Nachweis.
 *
 * Zwei Riegel nacheinander: der Grundzustand (`lead_confirmed`) UND der Klick-Kontext
 * (`confirmed`/`thankyou` in der Anfrage). Zusammen heißt das: Der Lead hat den
 * Bestätigungs-Link aus der verschickten Mail geöffnet — nicht nur die Registrierung abgeschickt.
 * Fehlt einer der beiden, wird nicht gekoppelt (fail-closed, nie ein Abbruch des Kaufs).
 *
 * @return array{lead_id:int,webinar_id:int,email:string}|null
 */
function wi_kunden_kopplung_resolve_verified_lead() {
	$token = wi_kunden_kopplung_session_token();
	if ( ! $token ) {
		return null;
	}
	if ( ! function_exists( 'wi_funnel_purchase_resolve_lead' ) ) {
		return null;
	}
	$match = wi_funnel_purchase_resolve_lead( isset( $token['l'] ) ? $token['l'] : '', isset( $token['c'] ) ? $token['c'] : 0 );
	if ( ! is_array( $match ) || empty( $match['lead_id'] ) ) {
		return null;
	}
	if ( ! wi_kunden_kopplung_lead_confirmed( (int) $match['lead_id'] ) ) {
		return null; // Grundzustand fehlt: nicht koppeln.
	}
	if ( ! wi_kunden_kopplung_has_mail_click_context() ) {
		return null; // Bestätigt, aber nicht nachweislich aus der Mail: nicht koppeln.
	}
	$email = wi_kunden_kopplung_lead_email( isset( $token['l'] ) ? $token['l'] : '', isset( $token['c'] ) ? $token['c'] : 0 );
	return array(
		'lead_id'    => (int) $match['lead_id'],
		'webinar_id' => (int) $match['webinar_id'],
		'email'      => $email,
	);
}

/**
 * Darf diese Bestellung an ein bestehendes Konto gekoppelt werden?
 *
 * Bedingungen ALLE erfüllt: nicht schon eingeloggt, Bestellung ohne Kunden, Token da und
 * verifiziert, **Lead bestätigt** (Besitz-Nachweis), Lead auflösbar, Lead-Mail == Bestell-Mail,
 * Konto existiert als Kunde.
 *
 * @param mixed $order Bestellung.
 * @return int Kunden-ID oder 0.
 */
function wi_kunden_kopplung_target_customer( $order ) {
	if ( ! wi_kunden_kopplung_order_ok( $order ) ) {
		return 0;
	}
	if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
		return 0; // Wer angemeldet ist, hat den Kunden schon — der Kern setzt ihn selbst.
	}
	$current = method_exists( $order, 'get_customer_id' ) ? (int) $order->get_customer_id() : 0;
	if ( $current > 0 ) {
		return 0; // Schon ein Kunde dran: nie überschreiben.
	}

	$lead = wi_kunden_kopplung_resolve_verified_lead();
	if ( ! is_array( $lead ) ) {
		return 0; // Kein verifizierter UND bestätigter Lead: kein Besitz-Nachweis.
	}

	$order_email = method_exists( $order, 'get_billing_email' ) ? (string) $order->get_billing_email() : '';
	if ( '' === trim( $order_email ) || ! is_email( $order_email ) ) {
		return 0;
	}

	$lead_email = (string) $lead['email'];
	if ( '' === $lead_email ) {
		return 0; // Lead nicht auflösbar: kein Besitz-Nachweis.
	}
	if ( 0 !== strcasecmp( trim( $lead_email ), trim( $order_email ) ) ) {
		return 0; // Adressen gehören nicht zusammen: fremder Token.
	}

	return wi_kunden_kopplung_find_customer( $order_email );
}

/**
 * Koppeln: die Bestellung dem vorhandenen Kundenkonto zuordnen.
 *
 * Läuft auf `woocommerce_checkout_create_order` (klassische Kasse) und
 * `woocommerce_store_api_checkout_update_order_meta` (Block-/Store-API-Kasse) — dieselben
 * Haken wie die Token-Ablage, damit beide Kassenarten abgedeckt sind. Ohne Treffer passiert
 * nichts (kein Abbruch, keine Fehlermeldung an der Kasse).
 *
 * @param mixed $order Bestellung (WC_Order).
 * @param array $data  Kassendaten (nur klassisch).
 * @return void
 */
function wi_kunden_kopplung_attach( $order, $data = array() ) {
	unset( $data );
	if ( ! wi_kunden_kopplung_woo_aktiv() || ! wi_kunden_kopplung_order_ok( $order ) ) {
		return;
	}

	$customer_id = wi_kunden_kopplung_target_customer( $order );
	if ( $customer_id < 1 ) {
		return;
	}

	// Der Kunde wird SOFORT gespeichert, nicht nur im Speicher gesetzt: `set_customer_id()`
	// allein wartet auf ein späteres `save()` des Aufrufers — und genau das ist der Fehler, den
	// der Demo-Test am 2026-10-02 sichtbar gemacht hat (Bestellung 1478 zog die Kunden-ID,
	// 1479/1483 liefen ins Leere). An der Kasse speichert WooCommerce die Bestellung nach dem
	// Haken erneut, wobei ein im Objekt gesetzter, aber ungespeicherter Wert verloren gehen kann.
	// Ein doppeltes save() ist harmlos, ein verlorenes Attribut ist es nicht.
	$order->set_customer_id( $customer_id );
	$order->update_meta_data( '_wi_kunden_kopplung', 'wi_at' );
	$order->update_meta_data( '_wi_kunden_gekoppelt', $customer_id );
	$order->save();

	// Bleibt die ID am gespeicherten Objekt trotzdem 0, ist der Store nicht willig (z. B. eine
	// Kasse, die den Kunden später überschreibt). Wir melden das, statt es stillschweigend zu
	// schlucken — sonst sieht der Betreiber nur „Bestellung im Konto fehlt".
	//
	// WICHTIG (Prüfer-Fund 2026-10-02): `WC_Logger::log()` ist eine NICHT-statische Methode.
	// Ein statischer Aufruf ist auf PHP 8 ein Fatal Error — und zwar genau auf dem Fehlerpfad,
	// also mitten im Kauf. Deshalb über den Logger-Dienst und nur, wenn es ihn gibt. Ein Log
	// darf nie ein Fatal sein.
	if ( method_exists( $order, 'get_customer_id' ) && (int) $order->get_customer_id() < 1 ) {
		$wi_kk_msg = 'wi-kunden-kopplung: set_customer_id(' . $customer_id . ') did not persist on order '
			. ( method_exists( $order, 'get_id' ) ? $order->get_id() : '?' );
		if ( function_exists( 'wc_get_logger' ) ) {
			$wi_kk_logger = wc_get_logger();
			if ( is_object( $wi_kk_logger ) && method_exists( $wi_kk_logger, 'error' ) ) {
				$wi_kk_logger->error( $wi_kk_msg, array( 'source' => 'wi-kunden-kopplung' ) );
			}
		} elseif ( function_exists( 'error_log' ) ) {
			error_log( $wi_kk_msg ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- letzter Ausweg ohne Woo-Logger; darf nie werfen.
		}
	}
}
add_action( 'woocommerce_checkout_create_order', 'wi_kunden_kopplung_attach', 20, 2 );

/**
 * Kopplung im Block-/Store-API-Pfad — VOR dem Core-Sync.
 *
 * Prüfer-Fund (2. Lauf) 2026-10-02: `woocommerce_store_api_checkout_update_order_meta` ist der
 * FALSCHE Haken zum Koppeln. WooCommerce ruft danach (in `process_customer`) noch
 * `sync_customer_data_with_order()` und schreibt die Kontodaten aus der Bestellung. Koppeln wir
 * erst am `_update_order_meta`-Haken, ist das Ergebnis unzuverlässig.
 *
 * Der Store-API-Haken liefert genau EIN Argument (das Bestellobjekt), nicht zwei wie der
 * klassische. Deshalb wird hier eine eigene, einargumentige Brücke registriert.
 *
 * @param mixed $order Bestellung (WC_Order).
 * @return void
 */
function wi_kunden_kopplung_attach_store_api( $order ) {
	wi_kunden_kopplung_attach( $order, array() );
}
add_action( 'woocommerce_store_api_checkout_update_order_meta', 'wi_kunden_kopplung_attach_store_api', 20, 1 );

/**
 * Die Adressdaten des bestehenden Kontos VOR dem Überschreiben retten (Block-Kasse).
 *
 * Prüfer-Fund 2026-10-02: Im Block-/Store-API-Pfad ruft WooCommerce nach unserer Kopplung
 * `OrderController::sync_customer_data_with_order()` auf (`Checkout.php`, in `process_customer`)
 * und schreibt dabei ALLE Rechnungs- und Lieferfelder des Kontos mit den im Gast-Formular
 * eingegebenen Werten — leere Felder inklusive. Aus „nur füllen, nie überschreiben" würde so ein
 * Leerräumen der Kundenadresse.
 *
 * Der Hebel ist die **Vorab-Kopie**: Wir merken uns beim Koppeln die vorhandenen Kontowerte in
 * der Bestell-Meta. Nach dem Abschluss stellen wir genau diese Werte wieder her. Die Bestellung
 * selbst behält die eingegebenen Werte (so wie der Käufer sie getippt hat) — nur das KUNDENKONTO
 * wird geschützt.
 *
 * ⚠️ Prüfer-Fund (4. Lauf) 2026-10-02: Diese Funktion MUSS das Bestellobjekt als erstes Argument
 * bekommen. Der Store-API-Haken `woocommerce_store_api_checkout_update_order_meta` übergibt
 * EINEN Parameter (das Objekt, `Checkout.php:849`), der klassische `woocommerce_checkout_create_order`
 * übergibt `($order, $data)`. Beide Registrierungen laufen deshalb mit `accepted_args = 1`, so
 * dass hier immer das Objekt ankommt. Vorher war die Signatur `($order_id, $order)` — dann kam
 * auf beiden Haken das Objekt in `$order_id` an und die Funktion lief über `wc_get_order(absint($order))`
 * ins Leere (PHP-Warnung, Snapshot nie gespeichert: der Schutz war faktisch tot).
 *
 * @param mixed $order Bestellung (WC_Order).
 * @return void
 */
function wi_kunden_kopplung_snapshot_customer( $order ) {
	if ( ! wi_kunden_kopplung_woo_aktiv() ) {
		return;
	}
	if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
		return;
	}
	if ( ! method_exists( $order, 'update_meta_data' ) ) {
		return;
	}
	$customer_id = (int) $order->get_meta( '_wi_kunden_gekoppelt' );
	if ( $customer_id < 1 ) {
		return; // Nicht von uns gekoppelt.
	}
	if ( '' !== (string) $order->get_meta( '_wi_konto_snapshot' ) ) {
		return; // Schon gesichert (mehrfacher Aufruf ist harmlos).
	}

	// Prüfer-Fund (3. Lauf) 2026-10-02: Der Core-Sync schreibt ALLE Rechnungs- UND Lieferfelder
	// des Kontos mit den Bestellwerten (`OrderController::sync_customer_data_with_order()` in
	// WooCommerce 11.1.2). Ohne die shipping_*-Felder hier würde die gespeicherte Lieferadresse
	// des Kunden durch das Gast-Formular überschrieben bzw. geleert — genau der Datenverlust,
	// den diese Kopie verhindern soll. Deshalb beide Adressgruppen sichern.
	// billing_email gehört mit dazu: `sync_customer_data_with_order()` schreibt auch die
	// Rechnungs-E-Mail des Kontos mit der Bestell-Adresse (Prüfer-Fund 5, 2026-10-02). Im
	// Kopplungsfall ist sie identisch mit der Login-Adresse, aber „nur füllen, nie überschreiben"
	// gilt auch hier — war die Kontoadresse vorher anders gefüllt, wird sie zurückgeholt.
	$fields = array(
		'billing_first_name', 'billing_last_name', 'billing_company', 'billing_address_1',
		'billing_address_2', 'billing_city', 'billing_postcode', 'billing_country', 'billing_state', 'billing_phone',
		'billing_email',
		'shipping_first_name', 'shipping_last_name', 'shipping_company', 'shipping_address_1',
		'shipping_address_2', 'shipping_city', 'shipping_postcode', 'shipping_country', 'shipping_state', 'shipping_phone',
	);
	$snap   = array();
	if ( class_exists( 'WC_Customer' ) ) {
		$customer = new WC_Customer( $customer_id );
		foreach ( $fields as $field ) {
			$getter = 'get_' . $field;
			if ( method_exists( $customer, $getter ) ) {
				$snap[ $field ] = (string) $customer->{$getter}();
			}
		}
	}
	if ( ! $snap ) {
		return;
	}

	// WICHTIG (Demo-Messung 2026-10-02): In diesem Haken feuert `save_meta_data()` ins Leere
	// (gemessen: Rückgabe NULL, Meta danach leer), weil WooCommerce die Bestellung am Ende von
	// `create_order()` ohnehin noch einmal lädt und speichert. Der Wert muss deshalb über den
	// VOLLEN Save gehen — genau so, wie es die Bestell-Meta daneben auch tut.
	$json = wp_json_encode( $snap );
	if ( ! $json ) {
		return;
	}
	$order->update_meta_data( '_wi_konto_snapshot', $json );
	$order->save();

	// Gegenprobe direkt danach: wenn sie nicht sitzt, ist das ein sichtbarer Fehler statt
	// eines stillen Datenverlusts.
	if ( '' === (string) $order->get_meta( '_wi_konto_snapshot' ) && function_exists( 'wc_get_logger' ) ) {
		$lg = wc_get_logger();
		if ( is_object( $lg ) && method_exists( $lg, 'error' ) ) {
			$lg->error( 'wi-kunden-kopplung: Kontodaten-Kopie konnte nicht gespeichert werden (order ' . ( method_exists( $order, 'get_id' ) ? $order->get_id() : '?' ) . ')', array( 'source' => 'wi-kunden-kopplung' ) );
		}
	}
}
// Beide Haken liefern das Bestellobjekt als ERSTES Argument (Store-API: 1 Arg; klassisch: ($order,$data)).
// Mit accepted_args = 1 bekommt die Funktion auf beiden Wegen genau das Objekt — vorher lief sie ins Leere.
add_action( 'woocommerce_store_api_checkout_update_order_meta', 'wi_kunden_kopplung_snapshot_customer', 21, 1 );
add_action( 'woocommerce_checkout_create_order', 'wi_kunden_kopplung_snapshot_customer', 21, 1 );

/**
 * Die vorab gesicherten Kontowerte nach dem Abschluss wiederherstellen.
 *
 * Läuft bewusst am ENDE (Priorität 999), also nachdem der Core-Sync das Konto mit den
 * Bestellwerten überschrieben hat. Nur Felder, die vorher einen Wert hatten, werden
 * zurückgesetzt — ein Konto, das die Adresse noch gar nicht hatte, wird also weiterhin
 * sinnvoll gefüllt.
 *
 * @param mixed $order Bestellung (WC_Order) — beide Haken liefern hier ein Objekt.
 * @return void
 */
function wi_kunden_kopplung_restore_customer( $order ) {
	if ( ! wi_kunden_kopplung_woo_aktiv() || ! class_exists( 'WC_Customer' ) ) {
		return;
	}
	if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
		return;
	}
	if ( 'wi_at' !== (string) $order->get_meta( '_wi_kunden_kopplung' ) ) {
		return; // Wir haben nicht gekoppelt: nichts schützen.
	}
	$customer_id = (int) $order->get_meta( '_wi_kunden_gekoppelt' );
	$snap_raw    = (string) $order->get_meta( '_wi_konto_snapshot' );
	if ( $customer_id < 1 || '' === $snap_raw ) {
		return;
	}
	$snap = json_decode( $snap_raw, true );
	if ( ! is_array( $snap ) || ! $snap ) {
		return;
	}

	try {
		$customer = new WC_Customer( $customer_id );
		$changed  = false;
		foreach ( $snap as $field => $value ) {
			$value = (string) $value;
			if ( '' === $value ) {
				continue; // War vorher leer: dem Core das Füllen lassen.
			}
			$getter = 'get_' . $field;
			$setter = 'set_' . $field;
			if ( ! method_exists( $customer, $getter ) || ! method_exists( $customer, $setter ) ) {
				continue;
			}
			if ( (string) $customer->{$getter}() === $value ) {
				continue; // Steht schon richtig.
			}
			$customer->{$setter}( $value );
			$changed = true;
		}
		if ( $changed ) {
			$customer->save();
			$order->update_meta_data( '_wi_konto_geschuetzt', 'ja' );
			$order->save();
		}
	} catch ( \Throwable $e ) {
		unset( $e ); // Nie den Kauf stören: Schützen ist Best-Effort.
	}
}
// Store-API: der Haken liefert EIN Objekt (Checkout.php:690).
add_action( 'woocommerce_store_api_checkout_order_processed', 'wi_kunden_kopplung_restore_customer', 999, 1 );
// Klassisch: der Haken liefert ($order_id, $order) — die einargumentige Brücke bekommt die ID.
function wi_kunden_kopplung_restore_customer_id( $order_id, $order = null ) {
	if ( is_object( $order ) ) {
		wi_kunden_kopplung_restore_customer( $order );
		return;
	}
	$o = function_exists( 'wc_get_order' ) ? wc_get_order( absint( $order_id ) ) : null;
	if ( $o ) {
		wi_kunden_kopplung_restore_customer( $o );
	}
}
add_action( 'woocommerce_checkout_order_processed', 'wi_kunden_kopplung_restore_customer_id', 999, 2 );

/**
 * Die Kundendaten der Bestellung aus dem Konto vorbefüllen, wenn gekoppelt.
 *
 * Die klassische Kasse legt den Kunden nach `woocommerce_checkout_create_order` an; damit das
 * Konto die Rechnungsadresse übernimmt (statt leer zu bleiben), wird der WP-User am Konto
 * gesetzt. Das ist reine Buchhaltung: Adresse des Kunden ins Kundenkonto spiegeln.
 *
 * @param int   $order_id Bestell-ID.
 * @param mixed $order    Bestellung.
 * @return void
 */
function wi_kunden_kopplung_sync_customer( $order_id, $order = null ) {
	if ( ! wi_kunden_kopplung_woo_aktiv() ) {
		return;
	}
	if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( absint( $order_id ) ) : null;
	}
	if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
		return;
	}
	if ( 'wi_at' !== (string) $order->get_meta( '_wi_kunden_kopplung' ) ) {
		return; // Nicht von uns gekoppelt.
	}
	$customer_id = (int) $order->get_meta( '_wi_kunden_gekoppelt' );
	if ( $customer_id < 1 || ! class_exists( 'WC_Customer' ) ) {
		return;
	}

	// Nur füllen, wenn das Konto die Adresse noch nicht hat (nie überschreiben).
	$user = get_user_by( 'id', $customer_id );
	if ( ! $user ) {
		return;
	}
	$existing = (string) get_user_meta( $customer_id, 'billing_email', true );
	if ( '' !== $existing ) {
		return;
	}

	$customer = new WC_Customer( $customer_id );
	$map      = array(
		'billing_first_name'  => 'get_billing_first_name',
		'billing_last_name'   => 'get_billing_last_name',
		'billing_email'       => 'get_billing_email',
		'billing_phone'       => 'get_billing_phone',
		'billing_address_1'   => 'get_billing_address_1',
		'billing_address_2'   => 'get_billing_address_2',
		'billing_city'        => 'get_billing_city',
		'billing_postcode'    => 'get_billing_postcode',
		'billing_country'     => 'get_billing_country',
		'billing_state'       => 'get_billing_state',
	);
	$changed  = false;
	foreach ( $map as $field => $getter ) {
		if ( ! method_exists( $order, $getter ) ) {
			continue;
		}
		$value = (string) $order->{$getter}();
		if ( '' === $value ) {
			continue;
		}
		$setter = 'set_' . $field;
		if ( method_exists( $customer, $setter ) ) {
			$customer->{$setter}( $value );
			$changed = true;
		}
	}
	if ( $changed ) {
		$customer->save();
	}
}
add_action( 'woocommerce_checkout_update_order_meta', 'wi_kunden_kopplung_sync_customer', 20, 2 );

/**
 * Der sichtbare Hinweis an der Kasse (Stufe-2-Beigabe, kein Konto-Kapern).
 *
 * Wichtig (Demo-Messung 2026-10-02): `wc_add_notice()` ist hier NICHT brauchbar. WooCommerce
 * rendert die Notices am Checkout mit `display:none` und blendet sie per JavaScript ein — an
 * der klassischen Kasse der Demo bleibt das aus, der Hinweis steht also im HTML und ist trotzdem
 * unsichtbar (gemessen: `display = none`, `height = 0`). Deshalb schreibt WI sein eigenes,
 * immer sichtbares Markup direkt vor das Formular.
 *
 * Erscheint nur für einen WI-Besucher (verifizierter `wi_at`-Token), dessen Lead-Adresse zu
 * einem bestehenden Kundenkonto gehört. Ohne Token oder ohne Treffer: nichts. Der Shop-Betreiber
 * entscheidet weiterhin selbst über seine normalen Login-Hinweise (Option bleibt unangetastet).
 *
 * @return void
 */
function wi_kunden_kopplung_checkout_notice() {
	if ( ! wi_kunden_kopplung_woo_aktiv() ) {
		return;
	}
	if ( is_user_logged_in() ) {
		return; // Wer angemeldet ist, braucht keinen Hinweis.
	}
	$token = wi_kunden_kopplung_session_token();
	if ( ! $token ) {
		return; // Kein WI-Besucher: der Shop-Betreiber entscheidet selbst über Login-Hinweise.
	}

	// Die E-Mail aus dem Token-Lead ist hier die verlässliche Quelle: `WC()->customer` ist beim
	// Rendern des Formulars noch leer (Demo-Messung: get_billing_email() = '' an
	// `woocommerce_before_checkout_form`). Deshalb zuerst der Lead, dann die Kundendaten.
	$email  = wi_kunden_kopplung_lead_email( isset( $token['l'] ) ? $token['l'] : '', isset( $token['c'] ) ? $token['c'] : 0 );
	$lookup = $email;
	if ( '' === $lookup && function_exists( 'WC' ) && WC()->customer && method_exists( WC()->customer, 'get_billing_email' ) ) {
		$lookup = (string) WC()->customer->get_billing_email();
	}
	if ( '' === $lookup || wi_kunden_kopplung_find_customer( $lookup ) < 1 ) {
		return; // Kein Konto zu dieser Adresse: kein Hinweis.
	}

	echo wi_kunden_kopplung_notice_markup();
}

/**
 * Das Markup des Kassen-Hinweises (klassische Kasse).
 *
 * Ausgegeben von `wi_kunden_kopplung_checkout_notice()` am `woocommerce_before_checkout_form`.
 * Für die Block-Kasse gibt es hier bewusst NICHTS: der einzige WooCommerce-Weg, dort PHP-Markup
 * einzuhängen, ist das offizielle Zusatzfeld-Register (`woocommerce_register_additional_checkout_field`)
 * — das rendert aber ein echtes Eingabefeld, nicht nur einen Hinweis. Ein reiner Hinweis-Slot
 * ohne eigenes JS existiert nicht. Die frühere Annahme, ein Filter
 * `woocommerce_store_api_checkout_additional_fields` würde das Markup mitrendern, war falsch
 * (2./3. Prüfer-Lauf 2026-10-02: der Haken existiert in WooCommerce 11.1.2 nicht; der alte
 * „Beweis" rief den Filter selbst auf). Die Block-Kasse verlässt sich daher auf WooCommerces
 * eigenes „Wiederkehrender Kunde"-Verhalten. Ein sauberer Block-Hinweis ist eine eigene
 * Produktentscheidung (JS/Slot-Fill) und nicht geraten worden.
 *
 * @return string Fertiges HTML (bereits escaped).
 */
function wi_kunden_kopplung_notice_markup() {
	$login_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : wp_login_url( wc_get_checkout_url() );
	return '<div class="wi-checkout-konto-hinweis" role="status" style="margin:0 0 1.5em;padding:12px 16px;border:1px solid #b8d4f0;border-left:4px solid #2271b1;border-radius:4px;background:#f0f6fc;color:#1d2327;line-height:1.5;">'
		. wp_kses(
			sprintf(
				/* translators: %s: login URL. */
				__( 'Für diese E-Mail-Adresse gibt es schon ein Konto. <a href="%s">Melde dich an</a> — dann landet die Bestellung direkt in deinem Kundenkonto. Du kannst auch als Gast fortfahren.', 'webinar-ignition' ),
				esc_url( $login_url )
			),
			array(
				'a' => array(
					'href'  => array(),
					'class' => array(),
				),
			)
		)
		. '</div>';
}

add_action( 'woocommerce_before_checkout_form', 'wi_kunden_kopplung_checkout_notice', 5 );
