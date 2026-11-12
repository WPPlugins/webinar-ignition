<?php
/**
 * OPT-IN-RATE ZAEHLEN (Tobias 2026-11-09).
 *
 * WARUM: Bis heute zaehlt niemand, wie viele Hosts die Verbinden-Karte sehen und wie viele
 * danach wirklich verbinden. Ohne diese zwei Zahlen ist der alte Weg (Karte direkt nach dem
 * ersten fehlgeschlagenen Zug) nicht mit dem neuen Weg (Karte erst nach dem freien Kontingent,
 * also ab Frage 3) vergleichbar, und niemand weiss, ob der neue Weg die Rate hebt oder senkt.
 *
 * WIE, und zwar ohne neue Zaehlung: KEIN neues Ereignis, KEIN neues Feld. Beides reist im
 * vorhandenen Ereignis `agent_funnel` (wi_agent_learn_emit) im Feld `funnel_stage`, das der
 * Relay schon speichert (src/learn/store.js, Positivliste; Freitext [a-z0-9_-], 64 Zeichen):
 *
 *   optin_seen_activation / optin_done_activation   alter Weg, Karte nach dem ersten Nein
 *   optin_seen_after_two  / optin_done_after_two    neuer Weg, Karte nach dem freien Kontingent
 *   optin_seen_license    / optin_done_license      Lizenz-Karte (Premium-Bauart ohne Lizenz)
 *
 * ZWEI MOMENTE, EINE TUER:
 *   gesehen  = die Karte wird wirklich gebaut und dem Host hingehalten
 *              (inc/wi-agent-version-notice.php, Fall connect bzw. license).
 *   erledigt = die Seite ist danach wirklich verbunden, also eine echte Install-ID oder ein
 *              Lizenzschluessel ist da und die Sperre faellt
 *              (wi_ai_relay_gate_clear_if_connected() in inc/wi-ai-relay-auth.php).
 *
 * NICHT BEI JEDEM AUFRUF: wi_agent_version_notice() laeuft bei jedem Agenten-Zug und bei jedem
 * Seitenaufbau mehrfach. Deshalb:
 *   - gesehen: hoechstens einmal je Nutzer in 12 Stunden (Transient mit der User-ID), ohne
 *     User-ID einmal je Seite und Stunde. Der Schluessel traegt die Karte, weil jede Karte ein
 *     eigener Funnel-Schritt ist: wuerde ein Schritt den anderen unterdruecken, fehlte dem neuen
 *     Weg der Nenner und seine Rate saehe besser aus, als sie ist.
 *   - erledigt: haengt an der zuletzt gezeigten Karte (eine Option, kein Verlauf) und wird beim
 *     Verbinden genau einmal quittiert und dabei geloescht. Ein zweiter Aufruf findet nichts
 *     mehr vor und sendet nichts.
 *
 * EINE KARTE IST NUR EIN SCHRITT, WENN SIE NOCH ETWAS ZU TUN GIBT: steht die Verbindung schon
 * (Install-ID oder Lizenz), wird die Karte gar nicht gezaehlt, sonst entstuende aus einem
 * wiederholten Aufbau ein "erledigt" ohne Uebergang.
 *
 * @package WebinarIgnition
 */

if ( ! function_exists( 'wi_agent_optin_funnel_cards' ) ) {

	/**
	 * Die drei Karten, die gezaehlt werden. Mehr gibt es nicht, und was nicht hier steht, wird
	 * nicht gesendet: die Liste ist die Positivliste, nicht ein Beispiel.
	 *
	 * @return array<int,string>
	 */
	function wi_agent_optin_funnel_cards() {
		return array( 'activation', 'after_two', 'license' );
	}

	/**
	 * Ist der Schritt dieser Karte schon erledigt, also die Seite verbunden?
	 *
	 * Die beiden Karten haben verschiedene Ziele: die Verbinden-Karte ist mit einer echten
	 * Install-ID oder einer Lizenz erledigt, die Lizenz-Karte erst mit einem Lizenzschluessel.
	 * Ein verbundenes Premium ohne Lizenz hat eine Install-ID, die Lizenz-Karte ist dort also
	 * weiterhin ein echter offener Schritt.
	 *
	 * @param string $card 'activation' | 'after_two' | 'license'.
	 * @return bool
	 */
	function wi_agent_optin_funnel_connected( $card ) {
		$license = function_exists( 'wi_ai_relay_license_key' ) ? (string) wi_ai_relay_license_key() : '';
		if ( 'license' === $card ) {
			return '' !== $license;
		}
		$install = function_exists( 'wi_ai_relay_install_id' ) ? (int) wi_ai_relay_install_id() : 0;
		return $install > 0 || '' !== $license;
	}

	/**
	 * Ein Funnel-Schritt geht raus, im vorhandenen Ereignis und im vorhandenen Feld.
	 *
	 * @param string $stage 'optin_seen_activation' usw.
	 * @return void
	 */
	function wi_agent_optin_funnel_emit( $stage ) {
		// Ohne den Lernweg (kein Agenten-REST geladen, Lern-Haekchen aus) passiert nichts:
		// wi_agent_learn_emit() entscheidet das selbst, hier wird nur nicht blind aufgerufen.
		if ( ! function_exists( 'wi_agent_learn_emit' ) ) {
			return;
		}
		wi_agent_learn_emit(
			'agent_funnel',
			array( 'funnel_stage' => sanitize_key( (string) $stage ) )
		);
	}

	/**
	 * Die Karte wurde dem Host hingehalten. Sendet "gesehen" hoechstens einmal je Nutzer in
	 * 12 Stunden (ohne User-ID einmal je Seite und Stunde) und merkt sich die Karte, damit das
	 * spaetere Verbinden mit dem passenden "erledigt" quittiert werden kann.
	 *
	 * @param string $card 'activation' | 'after_two' | 'license'.
	 * @return void
	 */
	function wi_agent_optin_funnel_seen( $card ) {
		$card = sanitize_key( (string) $card );
		if ( ! in_array( $card, wi_agent_optin_funnel_cards(), true ) ) {
			return;
		}
		// Schon verbunden: die Karte steht zwar da, aber es gibt keinen Uebergang zu zaehlen.
		if ( wi_agent_optin_funnel_connected( $card ) ) {
			return;
		}

		// Erst merken, dann zaehlen: auch eine innerhalb der 12 Stunden unterdrueckte Meldung
		// ist eine gezeigte Karte, und das spaetere "erledigt" muss zu ihr passen.
		$prev = get_option( 'wi_agent_optin_card', array() );
		if ( ! is_array( $prev ) || empty( $prev['card'] ) || $card !== (string) $prev['card'] ) {
			update_option(
				'wi_agent_optin_card',
				array(
					'card' => $card,
					'at'   => time(),
				),
				false
			);
		}

		$uid = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		// Ohne User-ID (Gast im Mini-Agenten) gibt es niemanden, an dem 12 Stunden haengen
		// koennten: dann gilt die Seite, und zwar eine Stunde.
		$key = 'wi_agent_optin_seen_' . $card . ( $uid > 0 ? '_u' . $uid : '_site' );
		$ttl = $uid > 0 ? 12 * HOUR_IN_SECONDS : HOUR_IN_SECONDS;
		if ( false !== get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, $ttl );

		wi_agent_optin_funnel_emit( 'optin_seen_' . $card );
	}

	/**
	 * Die Seite ist verbunden. Quittiert die zuletzt gezeigte Karte genau einmal und loescht
	 * dabei die Merkung, damit der naechste Aufruf nichts mehr findet und nichts sendet.
	 *
	 * @return void
	 */
	function wi_agent_optin_funnel_done() {
		$stored = get_option( 'wi_agent_optin_card', array() );
		$card   = ( is_array( $stored ) && ! empty( $stored['card'] ) ) ? sanitize_key( (string) $stored['card'] ) : '';
		if ( ! in_array( $card, wi_agent_optin_funnel_cards(), true ) ) {
			return;
		}
		// Noch nicht das, was diese Karte verlangt: die Merkung bleibt stehen, damit die
		// spaetere echte Erfuellung (z. B. der Lizenzschluessel) quittiert wird.
		if ( ! wi_agent_optin_funnel_connected( $card ) ) {
			return;
		}
		if ( ! delete_option( 'wi_agent_optin_card' ) ) {
			// Ein paralleler Aufruf war schneller und hat schon quittiert.
			return;
		}
		wi_agent_optin_funnel_emit( 'optin_done_' . $card );
	}
}
