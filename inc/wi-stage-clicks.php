<?php
/**
 * Die Zahlen in Klammern hinter jeder Stufe — NUR für den Host: wie oft Teilnehmer diese Stufe in den
 * Warenkorb gelegt haben. Die freie Stufe zählt mit.
 *
 * Tobias 2026-10-18: „Mach das noch mit den Nummern in Klammern, nur für den admin. Von jeder Stufe in
 * den Warenkorb gelegt wurden von den Teilnehmern … Inkl der freien Stufe."
 *
 * Warum gezählt und nicht mitgeschrieben: die Chip-Beschriftung wird EINMAL als CTA-Text gespeichert,
 * die Zahl ändert sich aber mit jedem Korb. Also zählt der Server (Option je Kampagne), und der Raum
 * schreibt die Zahl ohne Neuladen in das Host-Element. Der Teilnehmer sieht Zahlen und Ring nie — der
 * Host-Ring wird für ihn ohnehin aus dem DOM entfernt (applyHostNavVisibility).
 *
 * Gezählt wird, wenn das Produkt einer Stufe WIRKLICH in den Korb kommt (`woocommerce_add_to_cart`),
 * nicht beim Ansehen.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WI_STAGE_CLICKS_OPTION' ) ) {
	define( 'WI_STAGE_CLICKS_OPTION', 'wi_stage_cart_clicks_' );
}

if ( ! function_exists( 'wi_stage_clicks_print_host_cut' ) ) {
	/**
	 * Die Rolle entscheidet im BROWSER: Host sieht die Zahl, Teilnehmer bekommt den Knoten nicht.
	 *
	 * Der vorhandene Schnitt (applyHostNavVisibility, assets/webinarignition-cta-live-frontend-a312.js)
	 * läuft nur für die vom Kernel gebauten Angebots-Blöcke. Eine handgeschriebene Leiter (Tabelle im
	 * CTA) ist kein solcher Block — dort bliebe der Span für BEIDE unsichtbar. Dieser eine Schnitt
	 * schließt die Lücke für alle Zahlen-Spans der Seite und sonst nichts: Host → Attribut weg,
	 * jeder andere → Knoten entfernt (nicht bloß versteckt).
	 *
	 * @return void
	 */
	function wi_stage_clicks_print_host_cut() {
		if ( ! function_exists( 'wi_woo_same_page_is_room_page' ) || ! wi_woo_same_page_is_room_page() ) {
			return;
		}
		echo '<script>(function(){var f=document.getElementById("is-user-admin");var host=!!f&&f.value==="1";'
			. 'var n=document.querySelectorAll(".wi-commerce-stage-clicks[data-wi-host-nav]");'
			. 'for(var i=0;i<n.length;i++){if(host){n[i].removeAttribute("hidden");}else if(n[i].parentNode){n[i].parentNode.removeChild(n[i]);}}'
			. '})();</script>';
	}
}
add_action( 'wp_footer', 'wi_stage_clicks_print_host_cut', 99 );

if ( ! function_exists( 'wi_stage_clicks_get' ) ) {
	/**
	 * Zähler einer Kampagne: Produkt-ID => Anzahl.
	 *
	 * @param int $campaign_id Kampagne.
	 * @return array<int,int>
	 */
	function wi_stage_clicks_get( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return array();
		}
		$rows = get_option( WI_STAGE_CLICKS_OPTION . $campaign_id, array() );
		if ( ! is_array( $rows ) ) {
			return array();
		}
		$out = array();
		foreach ( $rows as $pid => $n ) {
			$out[ absint( $pid ) ] = absint( $n );
		}

		return $out;
	}
}

if ( ! function_exists( 'wi_stage_clicks_bump' ) ) {
	/**
	 * Einen Korb-Zugang zählen.
	 *
	 * Für einen Zähler genügt `update_option()` ohne Sperre — bei parallelen Körben kann selten einer
	 * verloren gehen; die Zahl ist eine Orientierung für den Host, keine Abrechnung.
	 *
	 * @param int $campaign_id Kampagne.
	 * @param int $product_id  Produkt.
	 * @return void
	 */
	function wi_stage_clicks_bump( $campaign_id, $product_id ) {
		$campaign_id = absint( $campaign_id );
		$product_id  = absint( $product_id );
		if ( $campaign_id < 1 || $product_id < 1 ) {
			return;
		}
		$rows                = wi_stage_clicks_get( $campaign_id );
		$rows[ $product_id ] = isset( $rows[ $product_id ] ) ? ( $rows[ $product_id ] + 1 ) : 1;
		update_option( WI_STAGE_CLICKS_OPTION . $campaign_id, $rows, false );
		wi_stage_clicks_write_into_campaign( $campaign_id, $rows );
	}
}

if ( ! function_exists( 'wi_stage_clicks_write_into_campaign' ) ) {
	/**
	 * Schreibt die Zahlen in den GESPEICHERTEN CTA-Text der Kampagne.
	 *
	 * Warum nicht nur beim Ausliefern: der Raum bekommt den CTA-Text auf mehreren Wegen (Payload,
	 * Rohdaten der Kampagne im Seitenkopf, direkter Druck). Ein Filter, der nur einen davon kennt,
	 * zeigt die Zahl mal ja, mal nein. Ein Schreibvorgang hier macht alle Wege gleich — die Zahl
	 * steht dort, wo der Chip steht, und der Raum entfernt den Span für Teilnehmer ohnehin.
	 *
	 * Betroffen sind nur Spans, die genau dieses Produkt tragen (`data-wi-stage-product`), und nur
	 * der Text darin. Alles andere im CTA bleibt Zeichen für Zeichen des Hosts.
	 *
	 * @param int            $campaign_id Kampagne.
	 * @param array<int,int> $rows        Produkt-ID => Anzahl.
	 * @return void
	 */
	function wi_stage_clicks_write_into_campaign( $campaign_id, $rows ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || ! is_array( $rows ) ) {
			return;
		}
		$campaign = get_option( 'webinarignition_campaign_' . $campaign_id );
		if ( ! is_object( $campaign ) || empty( $campaign->live_ctas ) || ! is_array( $campaign->live_ctas ) ) {
			return;
		}
		$changed = false;
		foreach ( $campaign->live_ctas as $slot => $cta ) {
			$html = isset( $cta['response'] ) ? (string) $cta['response'] : '';
			if ( '' === $html || false === strpos( $html, 'wi-commerce-stage-clicks' ) ) {
				continue;
			}
			$new = (string) preg_replace_callback(
				'/(data-wi-stage-product="(\d+)"[^>]*>)\((\d+)\)/',
				static function ( $m ) use ( $rows ) {
					$pid = absint( $m[2] );
					$n   = isset( $rows[ $pid ] ) ? absint( $rows[ $pid ] ) : 0;
					return $m[1] . '(' . $n . ')';
				},
				$html
			);
			if ( $new !== $html ) {
				$campaign->live_ctas[ $slot ]['response'] = $new;
				$changed = true;
			}
		}
		if ( $changed ) {
			update_option( 'webinarignition_campaign_' . $campaign_id, $campaign );
		}
	}
}

if ( ! function_exists( 'wi_stage_clicks_campaign_for_cart' ) ) {
	/**
	 * Welche Kampagne gehört zu diesem Korb? (Notiz des Kaufwegs, sonst wi_id der Anfrage)
	 *
	 * @return int
	 */
	function wi_stage_clicks_campaign_for_cart() {
		if ( function_exists( 'wi_woo_same_page_session_campaign_id' ) ) {
			$id = absint( wi_woo_same_page_session_campaign_id() );
			if ( $id > 0 ) {
				return $id;
			}
		}
		if ( isset( $_REQUEST['wi_id'] ) && is_scalar( $_REQUEST['wi_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur eine Kennung.
			return absint( wp_unslash( $_REQUEST['wi_id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		return 0;
	}
}

if ( ! function_exists( 'wi_stage_clicks_on_add' ) ) {
	/**
	 * Zählt, wenn ein Produkt der Kampagne in den Korb gelegt wird — auch die freie Stufe.
	 *
	 * @param string $cart_item_key   Korb-Schlüssel (unbenutzt).
	 * @param int    $product_id      Produkt.
	 * @param int    $quantity        Menge (unbenutzt: eine Stufe = ein Korb-Zugang).
	 * @param int    $variation_id    Variante (unbenutzt).
	 * @param array  $variation       Varianten-Daten (unbenutzt).
	 * @param array  $cart_item_data  Zusatzdaten (unbenutzt).
	 * @return void
	 */
	function wi_stage_clicks_on_add( $cart_item_key, $product_id, $quantity, $variation_id = 0, $variation = array(), $cart_item_data = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		$campaign_id = wi_stage_clicks_campaign_for_cart();
		if ( $campaign_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return;
		}
		$campaign = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! is_object( $campaign ) || empty( $campaign->wi_commerce_products ) || ! is_array( $campaign->wi_commerce_products ) ) {
			return;
		}
		$wanted = array_map( 'absint', $campaign->wi_commerce_products );
		if ( ! in_array( absint( $product_id ), $wanted, true ) ) {
			return; // fremdes Produkt: zählt nicht zu den Stufen.
		}
		wi_stage_clicks_bump( $campaign_id, $product_id );
	}
}
add_action( 'woocommerce_add_to_cart', 'wi_stage_clicks_on_add', 10, 6 );

if ( ! function_exists( 'wi_stage_clicks_payload' ) ) {
	/**
	 * Die Zahlen als eine Zeile für den Raum: "16269:41;16270:12;16271:3".
	 *
	 * Sie reisen im CTA-Text als `{WI_STAGE_CLICKS}` und werden im Host-Ring gezeigt.
	 *
	 * @param int $campaign_id Kampagne.
	 * @return string '' = noch keine Zahl.
	 */
	function wi_stage_clicks_payload( $campaign_id ) {
		$rows = wi_stage_clicks_get( $campaign_id );
		if ( empty( $rows ) ) {
			return '';
		}
		$parts = array();
		foreach ( $rows as $pid => $n ) {
			$parts[] = $pid . ':' . $n;
		}

		return implode( ';', $parts );
	}
}

if ( ! function_exists( 'wi_stage_clicks_product_from_chip' ) ) {
	/**
	 * Welches Produkt gehört diesem Stufen-Chip?
	 *
	 * Erst die ausdrückliche Kennung (`data-wi-stage-product`), sonst der Kauf-Link des Chips
	 * (`data-wi-stage-buy` oder `href` mit `add-to-cart=…`) — ältere gespeicherte CTAs tragen die
	 * Kennung nicht, ihr Link sagt es aber.
	 *
	 * @param DOMElement $chip Chip.
	 * @return int Produkt-ID, 0 = unbekannt.
	 */
	function wi_stage_clicks_product_from_chip( $chip ) {
		$pid = absint( $chip->getAttribute( 'data-wi-stage-product' ) );
		if ( $pid > 0 ) {
			return $pid;
		}
		foreach ( array( 'data-wi-stage-buy', 'href' ) as $attr ) {
			$value = (string) $chip->getAttribute( $attr );
			if ( '' !== $value && preg_match( '/[?&]add-to-cart=(\d+)/', $value, $m ) ) {
				return absint( $m[1] );
			}
		}

		return 0;
	}
}

if ( ! function_exists( 'wi_stage_clicks_fill_html' ) ) {
	/**
	 * Schreibt die Zahl in Klammern in JEDEN Stufen-Chip — die Zahl der eigenen Stufe.
	 *
	 * Warum je Chip und nicht als eine Zeile: die Zahl steht hinter der Stufe, zu der sie gehört
	 * („2 · Basis (41)"). Eine gemeinsame Zeile („16269:41;16270:12") wäre im Ring unlesbar.
	 *
	 * Der Chip-Ring steht NUR im Host-Markup (`data-wi-host-nav`); für Teilnehmer wird er vom Raum
	 * aus dem DOM entfernt (applyHostNavVisibility) — die Zahl sieht also nur der Admin.
	 *
	 * @param string     $html   CTA-HTML (gespeicherter Text).
	 * @param array<int,int> $counts Produkt-ID => Anzahl.
	 * @return string
	 */
	function wi_stage_clicks_fill_html( $html, $counts ) {
		$html = (string) $html;
		if ( '' === $html ) {
			return $html;
		}
		$has_chip = false !== strpos( $html, 'wi-commerce-stage-btn' );
		$has_span = false !== strpos( $html, 'wi-commerce-stage-clicks' );
		$has_ph   = false !== strpos( $html, 'WI_STAGE_CLICKS' );
		if ( ! $has_chip && ! $has_span && ! $has_ph ) {
			return $html;
		}
		try {
			$dom   = new DOMDocument();
			$prev  = libxml_use_internal_errors( true );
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
			$chips = $xpath->query( '//*[contains(concat(" ", normalize-space(@class), " "), " wi-commerce-stage-btn ")]' );
			if ( false === $chips ) {
				return $html;
			}
			$changed = false;
			foreach ( $chips as $chip ) {
				$pid = wi_stage_clicks_product_from_chip( $chip );
				if ( $pid < 1 ) {
					continue;
				}
				$count = isset( $counts[ $pid ] ) ? absint( $counts[ $pid ] ) : 0;
				$label = '(' . $count . ')';
				$span  = null;
				foreach ( $chip->childNodes as $child ) {
					if ( $child instanceof DOMElement && false !== strpos( ' ' . $child->getAttribute( 'class' ) . ' ', ' wi-commerce-stage-clicks ' ) ) {
						$span = $child;
						break;
					}
				}
				if ( $span instanceof DOMElement ) {
					if ( $span->textContent !== $label ) {
						$span->textContent = $label;
						$changed           = true;
					}
				} else {
					// Alter gespeicherter CTA: den Platzhalter im Chip durch die Zahl ersetzen …
					foreach ( $chip->childNodes as $child ) {
						if ( $child instanceof DOMText && false !== strpos( $child->nodeValue, 'WI_STAGE_CLICKS' ) ) {
							$child->nodeValue = str_replace(
								array( '({WI_STAGE_CLICKS})', '{WI_STAGE_CLICKS}', '(&#123;WI_STAGE_CLICKS&#125;)' ),
								$label,
								$child->nodeValue
							);
							$changed = true;
						}
					}
					// … oder die Zahl als eigenes Element anhängen (Chip ohne Platzhalter).
					$has_text = false;
					foreach ( $chip->childNodes as $child ) {
						if ( $child instanceof DOMText && false !== strpos( $child->nodeValue, '(' ) ) {
							$has_text = true;
							break;
						}
					}
					if ( ! $has_text ) {
						$new                = $dom->createElement( 'span', $label );
						$new->setAttribute( 'class', 'wi-commerce-stage-clicks' );
						$new->setAttribute( 'data-wi-stage-product', (string) $pid );
						$chip->appendChild( $new );
						$changed = true;
					}
				}
			}
			// Zweiter Durchgang: freistehende Zahlen-Spans (handgeschriebene Leiter, z. B. CTA 3:
			// `<strong>Basis</strong><span class="wi-commerce-stage-clicks" data-wi-stage-product="16270">`).
			// Sie tragen das Produkt selbst und werden genauso gefüllt.
			$spans = $xpath->query( '//*[contains(concat(" ", normalize-space(@class), " "), " wi-commerce-stage-clicks ")]' );
			if ( false !== $spans ) {
				foreach ( $spans as $span ) {
					$pid = absint( $span->getAttribute( 'data-wi-stage-product' ) );
					if ( $pid < 1 ) {
						continue;
					}
					$label = '(' . ( isset( $counts[ $pid ] ) ? absint( $counts[ $pid ] ) : 0 ) . ')';
					if ( $span->textContent !== $label ) {
						$span->textContent = $label;
						$changed           = true;
					}
				}
			}
			$out = '';
			foreach ( $dom->childNodes as $node ) {
				$out .= $dom->saveHTML( $node );
			}
			if ( '' === $out ) {
				return $html;
			}
			$out = (string) preg_replace( '/^<\?xml[^>]*>\s*/i', '', $out );
			// Kein Platzhalter darf je im Raum stehen bleiben (auch nicht außerhalb eines Chips).
			$out = str_replace( array( '({WI_STAGE_CLICKS})', '{WI_STAGE_CLICKS}', '&#123;WI_STAGE_CLICKS&#125;' ), '', $out );

			return $changed ? $out : $html;
		} catch ( Exception $e ) {
			return $html;
		} catch ( Throwable $e ) {
			return $html;
		}
	}
}

if ( ! function_exists( 'wi_stage_clicks_render' ) ) {
	/**
	 * Schritt im CTA-Payload: die Zahlen in Klammern je Stufe einsetzen.
	 *
	 * Der CTA-Text ist gespeichert; hier wird er beim Ausliefern gefüllt — damit die Zahl stimmt,
	 * ohne den Text des Hosts anzufassen. Gilt für jeden CTA-Text der Kampagne.
	 *
	 * @param object $results Kampagnen-Objekt mit live_ctas.
	 * @param int    $campaign_id Kampagne.
	 * @return object Dieselbe Kopie (oder unverändert).
	 */
	function wi_stage_clicks_render( $results, $campaign_id ) {
		if ( ! is_object( $results ) || ! property_exists( $results, 'live_ctas' ) || ! is_array( $results->live_ctas ) ) {
			return $results;
		}
		$counts  = wi_stage_clicks_get( absint( $campaign_id ) );
		$changed = false;
		$rows    = array();
		foreach ( $results->live_ctas as $slot => $row ) {
			$row = (array) $row;
			if ( isset( $row['response'] ) && is_string( $row['response'] ) ) {
				$old = $row['response'];
				$new = wi_stage_clicks_fill_html( $old, $counts );
				if ( $new !== $old ) {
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
