<?php
/**
 * WI Bridge (Strang A): the money per campaign — sales, refunds, one line per currency.
 *
 * One row per order and one row per refund, each as its own `no-autoload` option
 * (`wi_bridge_sale_<campaign>_<order>`, `wi_bridge_refund_<campaign>_<order>_<refund>`), so the
 * options table's unique index on option_name IS the idempotency guard: add_option() returns
 * false the second time. Two things are deliberately idempotent at different grains —
 * a sale once per ORDER (contract "idempotent je order_id"), a refund once per REFUND, so a
 * second partial refund adds up while a repeat of the first stays a no-op.
 *
 * What counts (contract 5): only paid sales. `total <= 0` is refused here as a second net
 * (the receiver logs it and never reaches this function). Refunds subtract; an order whose net
 * reaches zero drops out of the count and the sum. Currencies are NEVER added across —
 * `wi_bridge_sales_lines()` returns one line per currency.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Option name for one order's sale. Short by construction (option_name limit is 191).
 *
 * @param int    $campaign_id Campaign id.
 * @param string $order_id    Shop order id.
 * @return string
 */
function wi_bridge_sales_key( $campaign_id, $order_id ) {
	$campaign_id = absint( $campaign_id );
	$order_id    = function_exists( 'wi_bridge_sanitize_order_id' )
		? wi_bridge_sanitize_order_id( $order_id )
		: (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $order_id );
	if ( $campaign_id < 1 || '' === $order_id ) {
		return '';
	}
	return 'wi_bridge_sale_' . $campaign_id . '_' . $order_id;
}

/**
 * Store one sale. Returns true only when this order was not yet stored (the idempotency gate).
 * A sale of 0 (or less) is refused: contract 5 counts only paid sales.
 *
 * @param int    $campaign_id  Campaign id.
 * @param string $order_id     Shop order id.
 * @param float  $total        Order total.
 * @param string $currency     Currency code.
 * @param string $lead_hash    Lead hash from the token (may be empty).
 * @param array  $coupon_codes Coupon codes used (may be empty).
 * @return bool True when newly stored, false on duplicate, unpaid or bad input.
 */
function wi_bridge_sales_record( $campaign_id, $order_id, $total, $currency = '', $lead_hash = '', $coupon_codes = array(), $paid = false, $items = array() ) {
	$key = wi_bridge_sales_key( $campaign_id, $order_id );
	if ( '' === $key ) {
		return false;
	}
	if ( (float) $total <= 0 ) {
		return false; // Not a purchase (contract 5). The receiver logs this case.
	}

	$row = array(
		'order_id'  => function_exists( 'wi_bridge_sanitize_order_id' )
			? wi_bridge_sanitize_order_id( $order_id )
			: (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $order_id ),
		'campaign'  => absint( $campaign_id ),
		'total'     => round( (float) $total, 2 ),
		'currency'  => strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', (string) $currency ), 0, 8 ) ),
		'lead_hash' => preg_replace( '/[^A-Za-z0-9]/', '', (string) $lead_hash ),
		'coupons'   => array_values( array_filter( array_map( 'strval', (array) $coupon_codes ), 'strlen' ) ),
		// Tobias 2026-10-02: the two worths are stored side by side. `paid` is true only once the
		// order reached processing/completed; on-hold/pending/cancelled/failed stay open. The
		// total keeps the full sum (the "overall worth"), `paid` the money that really came in.
		'paid'      => (bool) $paid,
		// Stufen-Verteilung (Tobias 2026-10-20): was in der Bestellung steckt. Alte Zeilen haben
		// das Feld nicht — jede Auswertung behandelt das als "unbekannt", nie als 0 Euro.
		'items'     => wi_bridge_sales_clean_items( $items ),
		'created'   => time(),
	);

	// add_option() is the atomic guard: the options table rejects a duplicate option_name.
	if ( ! add_option( $key, $row, '', 'no' ) ) {
		return false; // Already counted — a retry must not count twice.
	}

	wi_bridge_sales_invalidate( $campaign_id );
	return true;
}

/**
 * Positionen einer Bestellung bereinigen (Tobias 2026-10-20): nur Skalare, hoechstens 50 Zeilen,
 * jeder Betrag auf zwei Stellen gerundet.
 *
 * @param mixed $items Roh-Liste aus dem Sale-Payload.
 * @return array<int,array{product_id:int,name:string,qty:int,total:float}>
 */
function wi_bridge_sales_clean_items( $items ) {
	if ( ! is_array( $items ) ) {
		return array();
	}
	$out = array();
	foreach ( $items as $item ) {
		if ( ! is_array( $item ) || count( $out ) >= 50 ) {
			continue;
		}
		$out[] = array(
			'product_id' => isset( $item['product_id'] ) ? absint( $item['product_id'] ) : 0,
			'name'       => isset( $item['name'] ) ? sanitize_text_field( (string) $item['name'] ) : '',
			'qty'        => isset( $item['qty'] ) ? max( 1, (int) $item['qty'] ) : 1,
			'total'      => isset( $item['total'] ) ? round( (float) $item['total'], 2 ) : 0.0,
		);
	}
	return $out;
}

/**
 * Verkaufte Stufen eines Webinars: je Produkt Anzahl und Betrag (Tobias 2026-10-20).
 *
 * Grundlage ist dieselbe Sale-Zeile wie `wi_bridge_sales_totals()`, damit Summe und Verteilung
 * nie auseinanderlaufen. Erstattungen werden je Bestellung abgezogen (netto). Zeilen ohne
 * Positionen (Bestellungen vor dieser Aenderung) landen unter "unknown" — sichtbar, nicht
 * verschwiegen.
 *
 * @param int $campaign_id Campaign id.
 * @return array{rows:array<int,array<string,mixed>>,unknown:array{count:int,total:float},currency:string}
 */
function wi_bridge_sales_by_product( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	$empty       = array( 'rows' => array(), 'unknown' => array( 'count' => 0, 'total' => 0.0 ), 'currency' => '' );
	if ( $campaign_id < 1 ) {
		return $empty;
	}

	$refunds = wi_bridge_refunds_by_order( $campaign_id );
	$out     = $empty;
	$seen    = array();

	foreach ( wi_bridge_sales_rows( 'wi_bridge_sale_' . $campaign_id . '_' ) as $row ) {
		$order_id = isset( $row['order_id'] ) ? (string) $row['order_id'] : '';
		if ( '' === $order_id || isset( $seen[ $order_id ] ) ) {
			continue;
		}
		$seen[ $order_id ] = true;

		$refund = isset( $refunds[ $order_id ] ) ? (float) $refunds[ $order_id ] : 0.0;
		if ( isset( $row['total'] ) && round( (float) $row['total'] - $refund, 2 ) <= 0 ) {
			continue; // Voll erstattet: kein Geld, keine Stufe.
		}

		$code = ! empty( $row['currency'] ) ? (string) $row['currency'] : '-';
		if ( '' === $out['currency'] ) {
			$out['currency'] = $code;
		}

		$items = ( isset( $row['items'] ) && is_array( $row['items'] ) ) ? $row['items'] : array();
		if ( empty( $items ) ) {
			$out['unknown']['count']++;
			$out['unknown']['total'] = round( $out['unknown']['total'] + (float) ( isset( $row['total'] ) ? $row['total'] : 0 ) - $refund, 2 );
			continue;
		}

		// Erstattung anteilig auf die Positionen verteilen, damit die Summe der Stufen stimmt.
		$order_total = (float) ( isset( $row['total'] ) ? $row['total'] : 0 );
		$factor      = ( $order_total > 0 ) ? max( 0.0, ( $order_total - $refund ) / $order_total ) : 1.0;

		foreach ( $items as $item ) {
			$name = isset( $item['name'] ) ? (string) $item['name'] : '';
			$pid  = isset( $item['product_id'] ) ? absint( $item['product_id'] ) : 0;
			$key  = $pid > 0 ? (string) $pid : 'n' . substr( md5( $name ), 0, 8 );
			$line = round( (float) ( isset( $item['total'] ) ? $item['total'] : 0 ) * $factor, 2 );
			if ( ! isset( $out['rows'][ $key ] ) ) {
				$out['rows'][ $key ] = array(
					'product_id' => $pid,
					'name'       => $name,
					'count'      => 0,
					'total'      => 0.0,
					'currency'   => $code,
				);
			}
			$out['rows'][ $key ]['count'] += isset( $item['qty'] ) ? max( 1, (int) $item['qty'] ) : 1;
			$out['rows'][ $key ]['total']  = round( $out['rows'][ $key ]['total'] + $line, 2 );
		}
	}

	// Groesster Umsatz zuerst — die Leiter von oben nach unten.
	$rows = array_values( $out['rows'] );
	usort(
		$rows,
		static function ( $a, $b ) {
			if ( (float) $a['total'] === (float) $b['total'] ) {
				return (int) $b['count'] <=> (int) $a['count'];
			}
			return (float) $b['total'] <=> (float) $a['total'];
		}
	);
	$out['rows'] = $rows;
	return $out;
}

/**
 * Was EIN Lead gekauft hat: Betrag, Anzahl Bestellungen und Produktnamen je lead_hash
 * (Tobias 2026-10-20). Grundlage sind dieselben Sale-Zeilen wie die Summe; Erstattungen sind
 * abgezogen. Nur fuer die Lead-Liste gedacht — sie haengt an derselben Lizenz (export_leads).
 *
 * @param int $campaign_id Campaign id.
 * @return array<string,array{spent:float,currency:string,orders:int,products:string[]}>
 */
function wi_bridge_sales_by_lead( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return array();
	}
	$refunds = wi_bridge_refunds_by_order( $campaign_id );
	$out     = array();
	$seen    = array();

	foreach ( wi_bridge_sales_rows( 'wi_bridge_sale_' . $campaign_id . '_' ) as $row ) {
		$order_id = isset( $row['order_id'] ) ? (string) $row['order_id'] : '';
		if ( '' === $order_id || isset( $seen[ $order_id ] ) ) {
			continue;
		}
		$seen[ $order_id ] = true;

		$hash = isset( $row['lead_hash'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) $row['lead_hash'] ) : '';
		if ( '' === $hash ) {
			continue;
		}
		$refund = isset( $refunds[ $order_id ] ) ? (float) $refunds[ $order_id ] : 0.0;
		$net    = round( (float) ( isset( $row['total'] ) ? $row['total'] : 0 ) - $refund, 2 );

		if ( ! isset( $out[ $hash ] ) ) {
			$out[ $hash ] = array(
				'spent'    => 0.0,
				'currency' => ! empty( $row['currency'] ) ? (string) $row['currency'] : '',
				'orders'   => 0,
				'products' => array(),
			);
		}
		if ( $net > 0 ) {
			$out[ $hash ]['spent'] = round( $out[ $hash ]['spent'] + $net, 2 );
			$out[ $hash ]['orders']++;
		}
		$items = ( isset( $row['items'] ) && is_array( $row['items'] ) ) ? $row['items'] : array();
		foreach ( $items as $item ) {
			$name = isset( $item['name'] ) ? (string) $item['name'] : '';
			if ( '' !== $name && ! in_array( $name, $out[ $hash ]['products'], true ) ) {
				$out[ $hash ]['products'][] = $name;
			}
		}
	}

	return $out;
}

/**
 * Option name for one refund.
 *
 * @param int    $campaign_id Campaign id.
 * @param string $order_id    Shop order id.
 * @param string $refund_key  Refund id (or a stable fallback).
 * @return string
 */
function wi_bridge_refund_key_name( $campaign_id, $order_id, $refund_key ) {
	$campaign_id = absint( $campaign_id );
	$order_id    = function_exists( 'wi_bridge_sanitize_order_id' )
		? wi_bridge_sanitize_order_id( $order_id )
		: (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $order_id );
	$refund_key  = function_exists( 'wi_bridge_sanitize_order_id' )
		? wi_bridge_sanitize_order_id( $refund_key )
		: (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $refund_key );
	if ( $campaign_id < 1 || '' === $order_id || '' === $refund_key ) {
		return '';
	}
	return 'wi_bridge_refund_' . $campaign_id . '_' . $order_id . '_' . $refund_key;
}

/**
 * Store one refund. Returns true only when THIS refund was not yet stored — the idempotency is
 * per refund, not per order (contract: a second partial refund must not overwrite the first).
 *
 * @param int    $campaign_id Campaign id.
 * @param string $order_id    Shop order id.
 * @param string $refund_key  Refund id (or a stable fallback).
 * @param float  $amount      Refunded amount.
 * @param string $currency    Currency code.
 * @param string $lead_hash   Lead hash (may be empty).
 * @return bool True when newly stored, false on duplicate or bad input.
 */
function wi_bridge_refunds_record( $campaign_id, $order_id, $refund_key, $amount, $currency = '', $lead_hash = '' ) {
	$key = wi_bridge_refund_key_name( $campaign_id, $order_id, $refund_key );
	if ( '' === $key || (float) $amount <= 0 ) {
		return false;
	}

	$row = array(
		'order_id'   => function_exists( 'wi_bridge_sanitize_order_id' )
			? wi_bridge_sanitize_order_id( $order_id )
			: (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $order_id ),
		'campaign'   => absint( $campaign_id ),
		'refund_key' => (string) $refund_key,
		'refunded'   => round( (float) $amount, 2 ),
		'currency'   => strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', (string) $currency ), 0, 8 ) ),
		'lead_hash'  => preg_replace( '/[^A-Za-z0-9]/', '', (string) $lead_hash ),
		'created'    => time(),
	);

	if ( ! add_option( $key, $row, '', 'no' ) ) {
		return false; // Same refund again — nothing moves.
	}

	wi_bridge_sales_invalidate( $campaign_id );
	return true;
}

/**
 * Drop the cached totals (called whenever a sale or a refund lands).
 *
 * @param int $campaign_id Campaign id.
 * @return void
 */
function wi_bridge_sales_invalidate( $campaign_id ) {
	delete_transient( wi_bridge_sales_totals_transient_key( $campaign_id ) );
}

/**
 * Transient key for the per-campaign totals cache.
 *
 * @param int $campaign_id Campaign id.
 * @return string
 */
function wi_bridge_sales_totals_transient_key( $campaign_id ) {
	return 'wi_bridge_sales_totals_' . absint( $campaign_id );
}

/**
 * Der eine Zwischenspeicher dieses Requests: Schluessel ist der Prefix, Wert die dekodierten
 * Zeilen. Ein leeres Array heisst "schon gefragt, nichts da", damit ein Prefix ohne Zeilen nicht
 * bei jedem Aufruf erneut die Options-Tabelle abfragt. Rueckgabe per Referenz, weil Fuellen
 * (`wi_bridge_sales_prime()`) und Lesen (`wi_bridge_sales_rows()`) denselben Speicher brauchen.
 *
 * @return array<string,array[]>
 */
function &wi_bridge_sales_rows_cache_ref() {
	static $wi_bridge_rows_cache = array();
	return $wi_bridge_rows_cache;
}

/**
 * Welcher Prefix gehoert zu einem Option-Namen? Der laengste passende gewinnt, damit
 * `wi_bridge_sale_7_` nicht die Zeile `wi_bridge_sale_70_...` mitschluckt.
 *
 * @param string   $option_name Option name as read from the options table.
 * @param string[] $prefixes    Prefixes of the query this name came from.
 * @return string Matching prefix, '' when none matches.
 */
function wi_bridge_sales_matching_prefix( $option_name, $prefixes ) {
	$option_name = (string) $option_name;
	$best        = '';
	if ( '' === $option_name ) {
		return $best;
	}
	foreach ( (array) $prefixes as $prefix ) {
		$prefix = (string) $prefix;
		if ( '' === $prefix || strlen( $prefix ) <= strlen( $best ) ) {
			continue;
		}
		if ( 0 === strpos( $option_name, $prefix ) ) {
			$best = $prefix;
		}
	}
	return $best;
}

/**
 * Holt die Zeilen vieler Prefixe in EINER Abfrage und legt sie im Request-Zwischenspeicher ab.
 *
 * Die Anzeige braucht je Kampagne zwei Prefixe (Sale und Refund). Ohne dieses Vorholen fragt
 * jede gezeichnete Zeile zweimal mit LIKE die ganze Options-Tabelle ab. Mehr als 200 Prefixe je
 * Abfrage werden in mehreren Abfragen geholt, der Aufruf bleibt derselbe.
 *
 * @param string[] $prefixes Option name prefixes (already campaign-scoped).
 * @return void
 */
function wi_bridge_sales_prime( $prefixes ) {
	global $wpdb;

	if ( ! is_object( $wpdb ) || ! is_array( $prefixes ) ) {
		return;
	}

	$wi_bridge_rows_cache = &wi_bridge_sales_rows_cache_ref();

	$todo = array();
	foreach ( $prefixes as $prefix ) {
		$prefix = (string) $prefix;
		if ( '' === $prefix || array_key_exists( $prefix, $wi_bridge_rows_cache ) || isset( $todo[ $prefix ] ) ) {
			continue;
		}
		$todo[ $prefix ] = $prefix;
	}
	if ( empty( $todo ) ) {
		return;
	}

	foreach ( array_chunk( array_values( $todo ), 200 ) as $chunk ) {
		$where = array();
		$likes = array();
		foreach ( $chunk as $prefix ) {
			$where[] = 'option_name LIKE %s';
			$likes[] = $wpdb->esc_like( $prefix ) . '%';
		}
		$sql = "SELECT option_name, option_value FROM {$wpdb->options} WHERE " . implode( ' OR ', $where );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$raw = $wpdb->get_results( $wpdb->prepare( $sql, $likes ) );

		if ( is_array( $raw ) ) {
			foreach ( $raw as $found_row ) {
				$name = isset( $found_row->option_name ) ? (string) $found_row->option_name : '';
				$hit  = wi_bridge_sales_matching_prefix( $name, $chunk );
				if ( '' === $hit ) {
					continue;
				}
				$row = maybe_unserialize( isset( $found_row->option_value ) ? $found_row->option_value : '' );
				if ( ! is_array( $row ) ) {
					continue;
				}
				if ( ! isset( $wi_bridge_rows_cache[ $hit ] ) ) {
					$wi_bridge_rows_cache[ $hit ] = array();
				}
				$wi_bridge_rows_cache[ $hit ][] = $row;
			}
		}

		// Auch die Prefixe ohne Zeile merken, sonst fragt der naechste Aufruf wieder die Datenbank.
		foreach ( $chunk as $prefix ) {
			if ( ! array_key_exists( $prefix, $wi_bridge_rows_cache ) ) {
				$wi_bridge_rows_cache[ $prefix ] = array();
			}
		}
	}
}

/**
 * All stored rows for one campaign under an option prefix.
 *
 * Die Zeilen kommen aus dem Zwischenspeicher dieses Requests: beim ersten Aufruf wird gefragt
 * und gemerkt, jeder weitere Aufruf mit demselben Prefix antwortet ohne Abfrage. Gefuellt wird
 * der Speicher auch von `wi_bridge_sales_prime()`, das viele Prefixe auf einmal holt.
 *
 * @param string $prefix Option name prefix (already campaign-scoped).
 * @return array[] Decoded rows.
 */
function wi_bridge_sales_rows( $prefix ) {
	global $wpdb;

	$prefix = (string) $prefix;
	if ( ! is_object( $wpdb ) || '' === $prefix ) {
		return array();
	}

	$wi_bridge_rows_cache = &wi_bridge_sales_rows_cache_ref();
	if ( ! array_key_exists( $prefix, $wi_bridge_rows_cache ) ) {
		wi_bridge_sales_prime( array( $prefix ) );
	}

	return isset( $wi_bridge_rows_cache[ $prefix ] ) ? $wi_bridge_rows_cache[ $prefix ] : array();
}

/**
 * Refunded amount per order for one campaign, keyed by order id.
 *
 * @param int $campaign_id Campaign id.
 * @return array<string,float>
 */
function wi_bridge_refunds_by_order( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return array();
	}
	$out = array();
	foreach ( wi_bridge_sales_rows( 'wi_bridge_refund_' . $campaign_id . '_' ) as $row ) {
		$order_id = isset( $row['order_id'] ) ? (string) $row['order_id'] : '';
		if ( '' === $order_id ) {
			continue;
		}
		$out[ $order_id ] = ( isset( $out[ $order_id ] ) ? (float) $out[ $order_id ] : 0.0 )
			+ ( isset( $row['refunded'] ) ? (float) $row['refunded'] : 0.0 );
	}
	return $out;
}

/**
 * Flip one stored sale to paid (idempotent). Tobias 2026-10-02: when a formerly open order
 * reaches processing/completed, its worth moves from the open bucket to the paid bucket without
 * counting the order twice. Returns true only when the flag really changed.
 *
 * @param int    $campaign_id Campaign id.
 * @param string $order_id    Shop order id.
 * @return bool
 */
function wi_bridge_sales_mark_paid( $campaign_id, $order_id ) {
	$key = wi_bridge_sales_key( $campaign_id, $order_id );
	if ( '' === $key ) {
		return false;
	}
	$row = get_option( $key, null );
	if ( ! is_array( $row ) || ! empty( $row['paid'] ) ) {
		return false; // Nothing stored, or already paid.
	}
	$row['paid']    = true;
	$row['paid_at'] = time();
	update_option( $key, $row, 'no' );
	wi_bridge_sales_invalidate( $campaign_id );
	return true;
}

/**
 * One order's net amount (total minus every refund). Null when the order was never counted.
 *
 * @param int    $campaign_id Campaign id.
 * @param string $order_id    Shop order id.
 * @return float|null
 */
function wi_bridge_sales_order_net( $campaign_id, $order_id ) {
	$campaign_id = absint( $campaign_id );
	$order_id    = function_exists( 'wi_bridge_sanitize_order_id' )
		? wi_bridge_sanitize_order_id( $order_id )
		: (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $order_id );
	if ( $campaign_id < 1 || '' === $order_id ) {
		return null;
	}
	$row = get_option( wi_bridge_sales_key( $campaign_id, $order_id ), false );
	if ( ! is_array( $row ) ) {
		return null;
	}
	$refunds = wi_bridge_refunds_by_order( $campaign_id );
	$refund  = isset( $refunds[ $order_id ] ) ? (float) $refunds[ $order_id ] : 0.0;
	return round( (float) ( isset( $row['total'] ) ? $row['total'] : 0 ) - $refund, 2 );
}

/**
 * Count + sum for one campaign, grouped by currency. Cached for a minute; dropped whenever a
 * sale or a refund lands.
 *
 * The top-level `count` / `total` / `currency` mirror the PRIMARY currency bucket (most
 * purchases, then most money) for callers that only want one number; `by_currency` carries all
 * of them and `mixed` says whether more than one exists. Currencies are never added together.
 *
 * Two worths per currency (Tobias 2026-10-02): `count`/`total` are the PAID worth (processing/
 * completed, refunds subtracted); `pending_count`/`pending_total` are the open worth (on-hold,
 * pending, cancelled, failed — no money in yet). A formerly open order moves into the paid
 * bucket when its status changes, without ever being counted twice.
 *
 * @param int $campaign_id Campaign id.
 * @return array{count:int,total:float,currency:string,by_currency:array<string,array{count:int,total:float,pending_count:int,pending_total:float}>,mixed:bool,refunded_total:float,pending_total:float,pending_count:int}
 */
function wi_bridge_sales_totals( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	$empty       = array(
		'count'          => 0,
		'total'          => 0.0,
		'currency'       => '',
		'by_currency'    => array(),
		'mixed'          => false,
		'refunded_total' => 0.0,
		'pending_total'  => 0.0,
		'pending_count'  => 0,
	);
	if ( $campaign_id < 1 ) {
		return $empty;
	}

	$cache_key = wi_bridge_sales_totals_transient_key( $campaign_id );
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) && isset( $cached['by_currency'] ) ) {
		return $cached;
	}

	$refunds = wi_bridge_refunds_by_order( $campaign_id );
	$out     = $empty;
	$seen    = array();

	foreach ( wi_bridge_sales_rows( 'wi_bridge_sale_' . $campaign_id . '_' ) as $row ) {
		$order_id = isset( $row['order_id'] ) ? (string) $row['order_id'] : '';
		if ( '' === $order_id || isset( $seen[ $order_id ] ) ) {
			continue;
		}
		$seen[ $order_id ] = true;

		$total   = isset( $row['total'] ) ? (float) $row['total'] : 0.0;
		$refund  = isset( $refunds[ $order_id ] ) ? (float) $refunds[ $order_id ] : 0.0;
		$net     = round( $total - $refund, 2 );
		$out['refunded_total'] += $refund;

		// Old rows (before this change) have no `paid` flag: they were always stored on a paid
		// status, so they count as paid — a past campaign's number must not change retroactively.
		// A refunded order stays out of both buckets (no money in, nothing open).
		$paid = ! array_key_exists( 'paid', $row ) || ! empty( $row['paid'] );

		$code = ! empty( $row['currency'] ) ? (string) $row['currency'] : '-';
		if ( ! isset( $out['by_currency'][ $code ] ) ) {
			$out['by_currency'][ $code ] = array(
				'count'         => 0,
				'total'         => 0.0,
				'pending_count' => 0,
				'pending_total' => 0.0,
			);
		}

		if ( $net > 0 && $paid ) {
			// Money that really came in.
			$out['by_currency'][ $code ]['count']++;
			$out['by_currency'][ $code ]['total'] += $net;
		} elseif ( $net > 0 ) {
			// Order placed but not paid yet: the open worth (shown in brackets on the dashboard).
			$out['by_currency'][ $code ]['pending_count']++;
			$out['by_currency'][ $code ]['pending_total'] += $net;
			$out['pending_count']++;
			$out['pending_total'] += $net;
		}
	}

	$out['pending_total'] = round( $out['pending_total'], 2 );
	foreach ( $out['by_currency'] as $code => $bucket ) {
		$out['by_currency'][ $code ]['total']         = round( $bucket['total'], 2 );
		$out['by_currency'][ $code ]['pending_total'] = round( $bucket['pending_total'], 2 );
	}
	$out['refunded_total'] = round( $out['refunded_total'], 2 );
	$out['mixed']          = count( $out['by_currency'] ) > 1;

	// Primary bucket: most purchases, then most money, then alphabetically (deterministic).
	if ( $out['by_currency'] ) {
		$codes = array_keys( $out['by_currency'] );
		sort( $codes, SORT_STRING );
		$primary = $codes[0];
		foreach ( $codes as $code ) {
			$b = $out['by_currency'][ $code ];
			$p = $out['by_currency'][ $primary ];
			if ( $b['count'] > $p['count'] || ( $b['count'] === $p['count'] && $b['total'] > $p['total'] ) ) {
				$primary = $code;
			}
		}
		$out['currency'] = $primary;
		$out['count']    = $out['by_currency'][ $primary ]['count'];
		$out['total']    = $out['by_currency'][ $primary ]['total'];
	}

	set_transient( $cache_key, $out, MINUTE_IN_SECONDS );
	return $out;
}

/**
 * Format an amount with a currency hint. Falls back to the code for anything unknown.
 *
 * @param float  $amount   Amount.
 * @param string $currency Currency code.
 * @return string
 */
function wi_bridge_sales_money( $amount, $currency = '' ) {
	$symbols = array(
		'EUR' => '€',
		'USD' => '$',
		'GBP' => '£',
		'CHF' => 'CHF',
	);
	$code    = strtoupper( (string) $currency );
	$number  = number_format_i18n( (float) $amount, 2 );
	if ( isset( $symbols[ $code ] ) ) {
		return $number . ' ' . $symbols[ $code ];
	}
	return ( '' === $code || '-' === $code ) ? $number : $number . ' ' . $code;
}

/**
 * The dashboard lines for one campaign: ONE line per currency ("3 purchases · 447.00 €" and,
 * underneath, "1 purchase · 199.00 $"). Never two currencies in one number (contract 5).
 *
 * Two values per currency (Tobias 2026-10-02): the **paid** worth (orders that reached
 * processing/completed, refunds subtracted) stands large and first, the **pending** worth
 * (orders that are neither paid nor refunded: on-hold, pending, cancelled, failed) follows in
 * brackets. So a webinar shows "1 purchase · 99.00 € (1 open · 400.00 €)" while the second
 * order still waits for payment, and the paid number rises by itself when the order is paid.
 *
 * @param int $campaign_id Campaign id.
 * @return string[]
 */
function wi_bridge_sales_lines( $campaign_id ) {
	$totals = wi_bridge_sales_totals( $campaign_id );
	if ( empty( $totals['by_currency'] ) ) {
		return array();
	}

	// Most purchases first, then most money, then alphabetically. Sort on the PAID value.
	$buckets = $totals['by_currency'];
	uasort(
		$buckets,
		function ( $a, $b ) {
			if ( (int) $a['count'] !== (int) $b['count'] ) {
				return (int) $b['count'] - (int) $a['count'];
			}
			if ( (float) $a['total'] !== (float) $b['total'] ) {
				return ( (float) $a['total'] < (float) $b['total'] ) ? 1 : -1;
			}
			return 0;
		}
	);

	$lines = array();
	foreach ( $buckets as $code => $bucket ) {
		$paid_count    = (int) $bucket['count'];
		$pending_count = (int) ( $bucket['pending_count'] ?? 0 );
		$pending_total = (float) ( $bucket['pending_total'] ?? 0.0 );
		if ( $paid_count < 1 && $pending_count < 1 ) {
			continue;
		}

		// The paid worth stands large and first — but only when there IS paid money. A campaign
		// with only open orders shows just the bracket, never "0 purchases · 0.00 €".
		$text = '';
		if ( $paid_count > 0 ) {
			$text = sprintf(
				/* translators: 1: number of purchases, 2: formatted money amount */
				_n( '%1$s purchase · %2$s', '%1$s purchases · %2$s', $paid_count, 'webinar-ignition' ),
				number_format_i18n( $paid_count ),
				wi_bridge_sales_money( (float) $bucket['total'], (string) $code )
			);
		}
		// The open amount follows in brackets — only when there IS an open order.
		if ( $pending_count > 0 && $pending_total > 0 ) {
			$bracket = sprintf(
				/* translators: 1: number of open (not yet paid) orders, 2: formatted money amount */
				_n( '(%1$s open · %2$s)', '(%1$s open · %2$s)', $pending_count, 'webinar-ignition' ),
				number_format_i18n( $pending_count ),
				wi_bridge_sales_money( $pending_total, (string) $code )
			);
			$text = ( '' === $text ) ? $bracket : $text . ' ' . $bracket;
		}
		if ( '' !== $text ) {
			$lines[] = $text;
		}
	}
	return $lines;
}

/**
 * The single primary line (back-compat helper): the first of wi_bridge_sales_lines(), '' when
 * nothing counts.
 *
 * @param int $campaign_id Campaign id.
 * @return string
 */
function wi_bridge_sales_line( $campaign_id ) {
	$lines = wi_bridge_sales_lines( $campaign_id );
	return empty( $lines ) ? '' : (string) $lines[0];
}
