<?php
/**
 * WebinarIgnition — deckt die Stufe in einem GESPEICHERTEN CTA-Text auf.
 *
 * Tobias 2026-10-17 („das ist ein anderes Produkt, man soll es sehen"): jede Angebots-Stufe bekommt
 * eine eigene Farbe. Die Farbe hängt am Chip — und ob eine Stufe vorliegt, sagt die Stufe selbst,
 * nicht ihre Position. `data-wi-stage-index` ist diese Auskunft.
 *
 * Warum dieser Server das setzen muss: die Chips werden als HTML IM CTA gespeichert, und geschrieben
 * hat sie der SHOP-Server (Aufbau der Angebotsleiter). Liegt dort eine ältere Fassung, tragen die
 * gespeicherten Chips die Stufe nicht — und ein `nth-child`-CSS rät dann die Position, was über die
 * gespeicherten Formen hinweg (Pfeile in derselben Reihe / zwei Reihen / reine Chip-Reihe) um eins
 * verschoben ist. Der Webinar-Server kann das beim Ausliefern reparieren, ohne den Text des Hosts
 * anzufassen: er ergänzt das fehlende Attribut auf einer KOPIE des Payloads.
 *
 * Grenze, ehrlich: dauerhaft richtig wird es erst, wenn derselbe Stand auch auf dem Shop liegt
 * (dort schreibt commerce_stages_html() das Attribut schon mit). Bis dahin färbt diese Datei.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_stage_chips_add_index' ) ) {
	/**
	 * Setzt `data-wi-stage-index` auf fehlende Stufen-Chips einer Reihe.
	 *
	 * Regeln:
	 *  - gezählt wird innerhalb EINER `.wi-commerce-stage-nav`-Reihe (Teilnehmer-Ring und Host-Ring
	 *    stehen getrennt im Markup),
	 *  - nur `wi-commerce-stage-btn` zählen — Pfeile und Beschriftung haben keine Stufe,
	 *  - ein bereits gesetzter Wert bleibt unangetastet (eine neuere Deployed-Fassung hat Vorrang),
	 *  - idempotent: ein zweiter Lauf ändert nichts.
	 *
	 * @param string $html Beliebiges HTML (CTA-Text).
	 * @return string Unverändert oder mit gesetzten Stufen.
	 */
	function wi_stage_chips_add_index( $html ) {
		$html = (string) $html;
		if ( '' === $html || false === strpos( $html, 'wi-commerce-stage-btn' ) ) {
			return $html;
		}
		try {
			$dom  = new DOMDocument();
			$prev = libxml_use_internal_errors( true );
			// Der Text ist UTF-8; ohne diesen Hinweis zerlegt DOMDocument Umlaute.
			// LIBXML_NOXMLDECL gibt es erst ab PHP 8.3 — dort wird die XML-Zeile gar nicht erst erzeugt.
			// Vorher wird sie unten (die Markierung `<?xml encoding=…>`) wieder abgeschnitten; ohne das
			// stand sie als sichtbarer Text im CTA (gemessen 2026-10-17).
			$flags = LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD;
			if ( defined( 'LIBXML_NOXMLDECL' ) ) {
				$flags |= LIBXML_NOXMLDECL;
			}
			$ok = $dom->loadHTML( '<?xml encoding="UTF-8">' . $html, $flags );
			libxml_clear_errors();
			libxml_use_internal_errors( $prev );
			if ( ! $ok ) {
				return $html;
			}
			$xpath = new DOMXPath( $dom );
			$rings = $xpath->query( '//*[contains(concat(" ", normalize-space(@class), " "), " wi-commerce-stage-nav ")]' );
			if ( false === $rings || 0 === $rings->length ) {
				return $html;
			}
			$changed = false;
			foreach ( $rings as $ring ) {
				$n = 0;
				foreach ( $ring->childNodes as $node ) {
					if ( ! ( $node instanceof DOMElement ) ) {
						continue;
					}
					$class = ' ' . trim( (string) $node->getAttribute( 'class' ) ) . ' ';
					if ( false === strpos( $class, ' wi-commerce-stage-btn ' ) ) {
						continue; // Pfeile und Beschriftung tragen keine Stufe.
					}
					++$n;
					if ( '' !== (string) $node->getAttribute( 'data-wi-stage-index' ) ) {
						continue; // Schon gesetzt — nicht überschreiben.
					}
					$node->setAttribute( 'data-wi-stage-index', (string) $n );
					$changed = true;
				}
			}
			if ( ! $changed ) {
				return $html;
			}
			$out = '';
			foreach ( $dom->childNodes as $node ) {
				$out .= $dom->saveHTML( $node );
			}
			if ( '' === $out ) {
				return $html;
			}
			// Die UTF-8-Markierung oben ist ein Kunstgriff für DOMDocument; sie darf NIE im Ergebnis
			// stehen. Beide Formen werden entfernt, dann ist der Text wieder genau der des Hosts.
			$out = (string) preg_replace( '/^<\?xml[^>]*>\s*/i', '', $out );

			return '' === $out ? $html : $out;
		} catch ( Exception $e ) {
			return $html; // Was der Host gespeichert hat, wird hier nie kaputt gemacht.
		} catch ( Throwable $e ) {
			return $html;
		}
	}
}

if ( ! function_exists( 'wi_stage_label_host_only' ) ) {
	/**
	 * Die Stufen-Beschriftung ("Angebot 1") ist Host-Werkzeug, auch in ALTEN Angeboten.
	 *
	 * Tobias 2026-10-21: beim Teilnehmer soll ueber dem Angebot nichts stehen, das Angebot beginnt
	 * direkt. Neue Angebote schreiben den Marker schon mit (commerce_stages_html); gespeicherte
	 * Angebote tragen ihn nicht, und der Raum kann nur entfernen, was markiert ist.
	 *
	 * @param string $html CTA-Text.
	 * @return string
	 */
	function wi_stage_label_host_only( $html ) {
		$html = (string) $html;
		if ( '' === $html || false === strpos( $html, 'wi-commerce-stage-label' ) ) {
			return $html;
		}
		// Nur das nackte Span ohne Marker; bereits markierte bleiben unangetastet.
		return (string) preg_replace(
			'/<span class="wi-commerce-stage-label">/',
			'<span class="wi-commerce-stage-label" data-wi-host-nav="1" hidden>',
			$html
		);
	}
}

if ( ! function_exists( 'wi_stage_chips_add_index_in_ctas' ) ) {
	/**
	 * Wendet die Aufdeckung auf alle CTAs einer Kampagne an — auf einer KOPIE.
	 *
	 * @param mixed $results Kampagnen-Objekt (live_ctas) oder was auch immer ankam.
	 * @return mixed Das Objekt mit gesetzten Attributen (oder unverändert).
	 */
	function wi_stage_chips_add_index_in_ctas( $results ) {
		if ( ! is_object( $results ) || ! property_exists( $results, 'live_ctas' ) || ! is_array( $results->live_ctas ) ) {
			return $results;
		}
		$changed = false;
		$rows    = array();
		foreach ( $results->live_ctas as $slot => $row ) {
			$row = (array) $row;
			if ( isset( $row['response'] ) && is_string( $row['response'] ) ) {
				$new = wi_stage_chips_add_index( $row['response'] );
				if ( $new !== $row['response'] ) {
					$row['response'] = $new;
					$changed         = true;
				}
			}
			$rows[ $slot ] = $row;
		}
		if ( ! $changed ) {
			return $results;
		}
		$copy            = clone $results;
		$copy->live_ctas = $rows;

		return $copy;
	}
}
