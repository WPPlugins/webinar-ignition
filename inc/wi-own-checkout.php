<?php
/**
 * Die EIGENE klassische Kasse von WebinarIgnition.
 *
 * ENTSCHEIDUNG Tobias 2026-10-17 (wörtlich): „Es wird ja immer wieder passieren, dass jemand ein neues
 * WooCommerce installiert und einen Gutenberg-Checkout hat. Und du musst dann nicht umstellen, sondern
 * einen ZUSÄTZLICHEN Checkout bauen, der klassisch ist. Damit wir seinen Checkout auf keinen Fall
 * verändern. Das ist das Wichtigste an der ganzen Geschichte."
 *
 * Daraus folgt genau das hier und nichts mehr:
 *
 *   - Der Checkout des Kunden wird NIE angefasst. Keine Übernahme der Kassen-Seite, kein
 *     Block→Shortcode-Umbau, keine Änderung an `woocommerce_checkout_page_id`.
 *   - WI legt EINE eigene Seite an (`[woocommerce_checkout]` als einziger Inhalt, eigener Slug) und
 *     merkt sie sich in einer Option. Nur dort greifen die WI-Kassen-Haken (Knopf-Farbe, „Deine
 *     Bestellung", Demo-Knopf, Demo-Mail-Sperre), weil die Seitentür „diese Kasse gehört WI" trägt.
 *   - Der Weg dorthin ist eine Entscheidung des Moments: passt das Angebot in die vorhandene Kasse,
 *     bleibt es dort (heutiges Verhalten). Braucht es mehr (Demo-Kauf), geht der Knopf auf die
 *     WI-Kasse.
 *
 * Warum überhaupt eine klassische Seite, statt die Admin-Ecke „Store API" zu benutzen: die
 * Klassik-Kasse ist der Weg, für den WooCommerce alle benötigten Haken dokumentiert hat
 * (`woocommerce_order_button_html`, `woocommerce_review_order_after_submit`,
 * `woocommerce_checkout_fields`). In der Block-Kasse führt die offizielle Doku genau diese Haken als
 * „not supported" (developer.woocommerce.com, „Hook alternatives", abgerufen 17.10.2026). Der
 * Shortcode ist damit der kleinste Weg, den Kunden-Checkout unberührt zu lassen.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WI_OWN_CHECKOUT_OPTION' ) ) {
	define( 'WI_OWN_CHECKOUT_OPTION', 'wi_own_checkout_page_id' );
}

if ( ! function_exists( 'wi_own_checkout_page_id' ) ) {
	/**
	 * Die ID der WI-Kasse — oder 0, wenn es (noch) keine gibt.
	 *
	 * Geprüft wird bei jedem Lesen, dass die Seite wirklich existiert, veröffentlicht ist und die
	 * Kennung trägt. Eine gelöschte oder fremd gewordene Seite fällt so still auf 0 zurück, statt
	 * eine fremde Kasse für unsere zu halten.
	 *
	 * @return int
	 */
	function wi_own_checkout_page_id() {
		// Bewusst ohne `static`-Cache: der Wert wird auch in Payload-/Render-Durchläufen derselben
		// Anfrage gelesen, und ein früh gemerktes „0" (z. B. bevor die Option geschrieben war) hätte
		// den ganzen Request vergiftet — genau dieser Fehler ist mir heute in derselben Dateifamilie
		// schon einmal passiert. Die Lesereihenfolge ist billig (eine Option, ein Post, ein Meta).
		$id = absint( get_option( WI_OWN_CHECKOUT_OPTION, 0 ) );
		if ( $id < 1 ) {
			return 0;
		}
		$page = get_post( $id );
		if ( ! is_object( $page ) || 'page' !== (string) $page->post_type || 'publish' !== (string) $page->post_status ) {
			return 0;
		}
		if ( '1' !== (string) get_post_meta( $id, '_wi_own_checkout', true ) ) {
			return 0;
		}

		return $id;
	}
}

if ( ! function_exists( 'wi_own_checkout_page_url' ) ) {
	/**
	 * Die Adresse der WI-Kasse ('' wenn es keine gibt).
	 *
	 * @return string
	 */
	function wi_own_checkout_page_url() {
		$id = wi_own_checkout_page_id();

		return $id > 0 ? untrailingslashit( (string) get_permalink( $id ) ) : '';
	}
}

if ( ! function_exists( 'wi_own_checkout_ensure_page' ) ) {
	/**
	 * Die WI-Kasse anlegen, falls sie fehlt — und NIE eine bestehende ersetzen.
	 *
	 * Regeln, damit dabei nichts kaputtgehen kann:
	 *  - gibt es die gemerkte Seite noch, passiert nichts (nicht einmal ein Speichern),
	 *  - ist der Slug `wi-kasse` schon von einer FREMDEN Seite belegt, wird ein zweiter, freier Slug
	 *    genommen (`wi-kasse-2`, …) statt deren Inhalt zu überschreiben,
	 *  - es wird nie eine bestehende Seite verändert, nur eine neue angelegt.
	 *
	 * @return int Die Seiten-ID (0 bei Fehler).
	 */
	function wi_own_checkout_ensure_page() {
		$existing = wi_own_checkout_page_id();
		if ( $existing > 0 ) {
			return $existing;
		}
		if ( ! function_exists( 'wp_insert_post' ) ) {
			return 0;
		}
		// Prüfer-Fund 3 (Runde 3): Starb der Prozess zwischen `wp_insert_post` und `update_option`,
		// liegt eine veröffentlichte Seite mit unserem Titel, aber ohne Meta herum. Sie wird jetzt
		// übernommen (per Kennung wiedererkannt) statt eine zweite Kasse anzulegen.
		// Prüfer-Fund 4 (Runde 4): Nur eine wirklich EIGENE, veröffentlichte Kasse mit unserem
		// Shortcode wird übernommen — kein Entwurf, keine Kunden-Seite, und niemals die Kasse des
		// Kunden (`woocommerce_checkout_page_id`).
		$orphan = get_page_by_path( 'wi-kasse', OBJECT, 'page' );
		$customer_checkout = absint( get_option( 'woocommerce_checkout_page_id', 0 ) );
		if ( $orphan instanceof WP_Post
			&& 'publish' === (string) $orphan->post_status
			&& absint( $orphan->ID ) !== $customer_checkout
			&& false !== strpos( (string) $orphan->post_content, 'woocommerce_checkout' )
			&& __( 'Kasse im Webinar', 'webinar-ignition' ) === (string) $orphan->post_title
		) {
			update_post_meta( $orphan->ID, '_wi_own_checkout', '1' );
			update_option( WI_OWN_CHECKOUT_OPTION, absint( $orphan->ID ) );

			return absint( $orphan->ID );
		}
		$slug = 'wi-kasse';
		$try  = $slug;
		$n    = 1;
		while ( get_page_by_path( $try ) instanceof WP_Post ) {
			$n++;
			$try = $slug . '-' . $n;
			if ( $n > 20 ) {
				return 0; // etwas stimmt nicht — lieber nichts anlegen als raten
			}
		}
		$id = wp_insert_post(
			array(
				'post_title'   => __( 'Kasse im Webinar', 'webinar-ignition' ),
				'post_name'    => $try,
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:shortcode -->[woocommerce_checkout]<!-- /wp:shortcode -->',
			),
			true
		);
		if ( is_wp_error( $id ) || ! $id ) {
			return 0;
		}
		update_post_meta( $id, '_wi_own_checkout', '1' );
		update_option( WI_OWN_CHECKOUT_OPTION, absint( $id ) );
		// Eine neue Seite bedeutet neue Adressen — der Rewrite-Cache muss einmal neu.
		if ( function_exists( 'flush_rewrite_rules' ) ) {
			flush_rewrite_rules( false );
		}

		return absint( $id );
	}
}

if ( ! function_exists( 'wi_own_checkout_is_this_page' ) ) {
	/**
	 * Ist die AKTUELLE Anfrage die WI-Kasse?
	 *
	 * Die SEITE entscheidet: der Pfad der Anfrage und `is_page()`. Das Sitzungsflag lesen nur
	 * echte Ajax-Aufrufe (`wp_doing_ajax()`), weil der Kassen-Redraw keine Seite in der Adresse trägt.
	 *
	 * @return bool
	 */
	function wi_own_checkout_is_this_page() {
		$id = wi_own_checkout_page_id();
		if ( $id < 1 ) {
			return false;
		}
		// ERSTE Quelle: der Pfad der Anfrage. Gemessen 2026-10-17: `is_page()` antwortet in
		// Payload-/Render-Durchläufen nicht verlässlich (dort ist die Haupt-Abfrage eine andere), und
		// dann galten die WI-Kassen-Haken auf der WI-Kasse plötzlich NICHT mehr — der Knopf blieb
		// grau, der Demo-Knopf fehlte. Der Pfad ist die Wahrheit, die der Browser geschickt hat.
		if ( function_exists( 'wi_own_checkout_page_path' ) ) {
			$path = wi_own_checkout_page_path();
			$here = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nur der Pfadvergleich.
			if ( '' !== $path && '' !== $here && untrailingslashit( $here ) === untrailingslashit( $path ) ) {
				return true;
			}
		}
		if ( function_exists( 'is_page' ) && is_page( $id ) ) {
			return true;
		}

		// Prüfer-Fund 3 (Runde 2): hier stand als dritte Quelle das Sitzungsflag — und weil das Flag
		// selbst hier gesetzt wurde, konnte es NIE gelöscht werden: nach einem Besuch der WI-Kasse galt
		// jeder Kunden-Checkout als „unserer" (Korb aufgeräumt, Einspalten-CSS). Die Seite entscheidet
		// jetzt ALLEIN Pfad/is_page; das Flag lesen nur noch echte Ajax-Aufrufe — über
		// wi_own_checkout_ajax_context().
		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() && function_exists( 'WC' ) && is_object( WC() ) && is_object( WC()->session ) ) {
			return '1' === (string) WC()->session->get( 'wi_own_checkout', '' );
		}

		return false;
	}
}

if ( ! function_exists( 'wi_own_checkout_page_path' ) ) {
	/**
	 * Der Pfad der WI-Kasse (`/wi-kasse`), ohne Domain.
	 *
	 * @return string
	 */
	function wi_own_checkout_page_path() {
		$id = wi_own_checkout_page_id();
		if ( $id < 1 ) {
			return '';
		}
		$permalink = get_permalink( $id );
		if ( ! is_string( $permalink ) || '' === $permalink ) {
			return '';
		}
		$path = (string) wp_parse_url( $permalink, PHP_URL_PATH );

		return untrailingslashit( '/' . ltrim( $path, '/' ) );
	}
}

if ( ! function_exists( 'wi_own_checkout_mark_session' ) ) {
	/**
	 * Merkt in der Sitzung, dass der Teilnehmer auf der WI-Kasse steht (für Ajax/Rewrites).
	 *
	 * @return void
	 */
	function wi_own_checkout_mark_session() {
		if ( ! function_exists( 'WC' ) || ! is_object( WC() ) || ! is_object( WC()->session ) ) {
			return;
		}
		// Prüfer-Fund 6 (2026-10-17): Das Flag wurde gesetzt, aber nie gelöscht — nach EINEM Besuch
		// der WI-Kasse galt jeder Checkout dieser Sitzung als „unserer" (Einspalten-CSS, entfernte
		// Bestellnotizen). Jetzt spiegelt es GENAU die aktuelle Seite: WI-Kasse → gesetzt,
		// jede andere Seite → gelöscht.
		// Das Flag spiegelt die Seite: auf der WI-Kasse gesetzt, sonst gelöscht (Prüfer-Fund 3).
		$id = wi_own_checkout_page_id();
		$on_own = ( $id > 0 ) && (
			( function_exists( 'is_page' ) && is_page( $id ) )
			|| ( function_exists( 'wi_own_checkout_page_path' ) && '' !== wi_own_checkout_page_path()
				&& isset( $_SERVER['REQUEST_URI'] )
				&& untrailingslashit( (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) ) === wi_own_checkout_page_path() ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nur der Pfadvergleich.
		);
		if ( $on_own ) {
			WC()->session->set( 'wi_own_checkout', '1' );
			return;
		}
		WC()->session->__unset( 'wi_own_checkout' );
	}
}
add_action( 'template_redirect', 'wi_own_checkout_mark_session', 5 );

if ( ! function_exists( 'wi_own_checkout_offer_url' ) ) {
	/**
	 * Wohin der Kauf-Knopf im Raum zeigt: vorhandene Kasse oder WI-Kasse.
	 *
	 * Regel (bewusst klein): die WI-Kasse wird nur dann gebraucht, wenn ein WI-Zusatz darauf
	 * angewiesen ist — heute der Demo-Kauf. Alles andere bleibt auf der vorhandenen Kasse, wie
	 * bisher. So ändert sich für Kunden ohne Demo gar nichts.
	 *
	 * @param string $standard_url Die Kasse, die der Shop heute schon benutzt.
	 * @param object $campaign     Kampagne (optional).
	 * @return string
	 */
	function wi_own_checkout_offer_url( $standard_url, $campaign = null ) {
		$standard_url = (string) $standard_url;
		if ( function_exists( 'wi_demo_campaign_is_demo' ) && wi_demo_campaign_is_demo( $campaign ) ) {
			$own = wi_own_checkout_page_url();
			if ( '' !== $own ) {
				return $own;
			}
		}

		return $standard_url;
	}
}
