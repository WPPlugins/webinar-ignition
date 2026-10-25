<?php
/**
 * WI Bridge (Strang A): the shop side (S).
 *
 * Three jobs, in the order a buyer walks through them:
 *   1. read `?wi_at=` from the URL, verify it HERE (the secret lives on S too) and keep it in
 *      the WooCommerce session — the token must survive product page -> cart -> checkout;
 *   2. write the token into the order as `_wi_at_campaign` / `_wi_at_lead` / `_wi_at_raw` (and the
 *      room's address as `_wi_at_origin` + `_wi_at_base`);
 *   3. once the order is paid (processing/completed), queue the signed `record_sale` call home
 *      to the room the token names (`o` = that room's host, kept as `_wi_at_origin`; `b` = its
 *      path base, kept as `_wi_at_base`) — or, when the shop does not accept that origin, to the
 *      configured pair. That is what lets ONE shop serve several webinar pages without a sale
 *      landing in the wrong dashboard, even when two of those pages share one host.
 *
 * The purchase path is never blocked: step 3 only writes a row and schedules a job. The HTTP
 * call happens later, in its own run (Action Scheduler when WooCommerce is there, WP-Cron
 * otherwise) and is re-signed on every attempt — the same shape as
 * inc/wi-webhook-outbound-queue.php, but re-signing is what makes the bridge's 300-second time
 * stamp window survive a delayed retry.
 *
 * Concurrency (Pruefer FUND 1): the queue is NOT one shared option array. Every pending call
 * is its OWN no-autoload option, so an insert can never overwrite a sibling entry, and the
 * options table's unique index on option_name is the atomic claim (the same `add_option()`
 * gate wi_bridge_sales_record() uses). A second atomic marker (`wi_bridge_outlock_<key>`)
 * additionally makes sure two workers never send the SAME entry at once.
 *
 * Routing warnings (Pruefer FUND 4 + 5, 14.10.2026): both sides of the bridge can deliver a sale
 * that ends up with nobody or with the wrong room — a body without a usable `to` (counted here as
 * `no_target`, logged in inc/wi-bridge.php), an order whose room is not in this shop's list
 * (counted as `unlisted`, see wi_bridge_shop_warn_unlisted_target()) and an order whose host
 * carries several configured addresses so that none of them is clearly meant (counted as
 * `ambiguous`, see wi_bridge_sale_target_resolve() in inc/wi-bridge.php). None of those cases
 * leaves a failed queue entry, so all three are counted in wi_bridge_route_warnings(), shown in the
 * admin line (wi_bridge_outbound_admin_notice()) while they are fresh, and can be cleared from
 * there. The counter itself is a transient with a 30-day life — a trace, not a setting.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WI_BRIDGE_OUT_PREFIX' ) ) {
	define( 'WI_BRIDGE_OUT_PREFIX', 'wi_bridge_out_' );
}

if ( ! defined( 'WI_BRIDGE_OUT_LOCK_PREFIX' ) ) {
	define( 'WI_BRIDGE_OUT_LOCK_PREFIX', 'wi_bridge_outlock_' );
}

if ( ! defined( 'WI_BRIDGE_MAX_ATTEMPTS' ) ) {
	define( 'WI_BRIDGE_MAX_ATTEMPTS', 5 );
}

if ( ! defined( 'WI_BRIDGE_QUEUE_TTL' ) ) {
	define( 'WI_BRIDGE_QUEUE_TTL', 7 * DAY_IN_SECONDS );
}

if ( ! defined( 'WI_BRIDGE_FAILED_TTL' ) ) {
	define( 'WI_BRIDGE_FAILED_TTL', 30 * DAY_IN_SECONDS );
}

if ( ! defined( 'WI_BRIDGE_LOCK_TTL' ) ) {
	define( 'WI_BRIDGE_LOCK_TTL', 300 );
}

if ( ! defined( 'WI_BRIDGE_ROUTE_WARN_TTL' ) ) {
	define( 'WI_BRIDGE_ROUTE_WARN_TTL', 30 * DAY_IN_SECONDS );
}

/**
 * How long a counted routing warning may keep the admin line fresh.
 *
 * Shorter than WI_BRIDGE_ROUTE_WARN_TTL on purpose (Pruefer-Runde 2, 14.10.2026): the counter is
 * allowed to survive 30 days as a trace, but a warning about a misconfiguration that has long been
 * fixed must not nag in wp-admin for a month. After this window the line only appears again if
 * something new happens — and the host can clear it right away with the link in the line.
 */
if ( ! defined( 'WI_BRIDGE_ROUTE_WARN_FRESH' ) ) {
	define( 'WI_BRIDGE_ROUTE_WARN_FRESH', 7 * DAY_IN_SECONDS );
}

if ( ! defined( 'WI_BRIDGE_ROUTE_WARN_ORDER_MEMORY' ) ) {
	define( 'WI_BRIDGE_ROUTE_WARN_ORDER_MEMORY', 200 );
}

/**
 * Cache key of the counted routing warnings (Pruefer FUND 4 + 5, 14.10.2026).
 *
 * NO option, no setting: the counters are a trace, not a configuration, and they expire on their
 * own after WI_BRIDGE_ROUTE_WARN_TTL. That is why this is a transient (a cache entry with a
 * timeout) instead of a stored option — the host must never find a new switch, and a
 * misconfiguration that was fixed must not nag in the admin line forever (which is why the line
 * stops showing them after WI_BRIDGE_ROUTE_WARN_FRESH and carries a link that clears them now).
 */
function wi_bridge_route_warn_key() {
	return 'wi_bridge_route_warnings';
}

/**
 * WC session key holding the verified token for this visitor.
 *
 * @return string
 */
function wi_bridge_shop_session_key() {
	return 'wi_at';
}

/**
 * Read `?wi_at=`, verify it, keep it in the WooCommerce session.
 *
 * Runs on woocommerce_init, so WC()->session is up. Invalid or expired tokens are dropped
 * silently — a broken link must never produce a visible error on the shop.
 *
 * @return void
 */
function wi_bridge_shop_capture_token() {
	if ( ! isset( $_GET['wi_at'] ) || ! is_scalar( $_GET['wi_at'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only token, verified below.
		return;
	}
	if ( ! function_exists( 'wi_bridge_token_verify' ) || ! function_exists( 'wi_bridge_is_connected' ) || ! wi_bridge_is_connected() ) {
		return;
	}
	$raw   = trim( (string) wp_unslash( $_GET['wi_at'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( '' === $raw ) {
		return;
	}
	$token = wi_bridge_token_verify( $raw );
	if ( ! is_array( $token ) || empty( $token['c'] ) ) {
		return;
	}
	if ( ! function_exists( 'WC' ) ) {
		return;
	}
	$wc = WC();
	if ( ! is_object( $wc ) || empty( $wc->session ) || ! is_callable( array( $wc->session, 'set' ) ) ) {
		return;
	}

	$key      = wi_bridge_shop_session_key();
	$existing = is_callable( array( $wc->session, 'get' ) ) ? $wc->session->get( $key ) : null;
	if ( is_array( $existing ) && isset( $existing['raw'] ) && (string) $existing['raw'] === $raw ) {
		return; // Same token already in session — no needless session write on every request.
	}

	$wc->session->set(
		$key,
		array(
			'c'   => (int) $token['c'],
			'l'   => (string) $token['l'],
			'x'   => (int) $token['x'],
			// The webinar address the token was written for. It travels through the session into the
			// order so the sale can go home to the room that sold (wi_bridge_shop_order_origin()).
			// `o` is the host, `b` the path base — two rooms on ONE host are told apart by `b`.
			'o'   => isset( $token['o'] ) ? (string) $token['o'] : '',
			'b'   => isset( $token['b'] ) ? (string) $token['b'] : '',
			'raw' => $raw,
		)
	);
}
add_action( 'woocommerce_init', 'wi_bridge_shop_capture_token', 20 );

/**
 * The verified token currently in the session, or null.
 *
 * @return array{c:int,l:string,x:int,o:string,b:string,raw:string}|null
 */
function wi_bridge_shop_session_token() {
	if ( ! function_exists( 'WC' ) ) {
		return null;
	}
	$wc = WC();
	if ( ! is_object( $wc ) || empty( $wc->session ) || ! is_callable( array( $wc->session, 'get' ) ) ) {
		return null;
	}
	$token = $wc->session->get( wi_bridge_shop_session_key() );
	if ( ! is_array( $token ) || empty( $token['c'] ) ) {
		return null;
	}
	return array(
		'c'   => (int) $token['c'],
		'l'   => isset( $token['l'] ) ? (string) $token['l'] : '',
		'x'   => isset( $token['x'] ) ? (int) $token['x'] : 0,
		'o'   => isset( $token['o'] ) ? (string) $token['o'] : '',
		'b'   => isset( $token['b'] ) ? (string) $token['b'] : '',
		'raw' => isset( $token['raw'] ) ? (string) $token['raw'] : '',
	);
}

/**
 * Stamp the order with the token from the session.
 *
 * Works for the classic shortcode checkout (`woocommerce_checkout_create_order`, two args) and
 * for the block/Store API checkout (`woocommerce_store_api_checkout_update_order_meta`, one).
 *
 * @param mixed $order WC_Order.
 * @param array $data  Checkout data (classic only).
 * @return void
 */
function wi_bridge_shop_order_meta( $order, $data = array() ) {
	if ( ! is_object( $order ) || ! method_exists( $order, 'update_meta_data' ) ) {
		return;
	}
	if ( ! function_exists( 'wi_bridge_shop_session_token' ) ) {
		return;
	}
	$token = wi_bridge_shop_session_token();
	if ( ! is_array( $token ) || empty( $token['c'] ) ) {
		return;
	}
	$order->update_meta_data( '_wi_at_campaign', (int) $token['c'] );
	if ( '' !== $token['l'] ) {
		$order->update_meta_data( '_wi_at_lead', (string) $token['l'] );
	}
	// The webinar origin this order belongs to. Without it a shop that serves SEVERAL webinar
	// pages could not tell where a sale has to be reported (inc/wi-bridge.php: the token's `o`).
	if ( '' !== $token['o'] ) {
		$order->update_meta_data( '_wi_at_origin', (string) $token['o'] );
	}
	// ... and the PATH BASE of that address (`b`), which is what tells two rooms on ONE host
	// apart. Written only when the token carries one, so an order of a root install keeps the
	// meta it always had.
	if ( '' !== $token['b'] ) {
		$order->update_meta_data( '_wi_at_base', (string) $token['b'] );
	}
	if ( '' !== $token['raw'] ) {
		$order->update_meta_data( '_wi_at_raw', (string) $token['raw'] );
	}
}
add_action( 'woocommerce_checkout_create_order', 'wi_bridge_shop_order_meta', 10, 2 );
add_action( 'woocommerce_store_api_checkout_update_order_meta', 'wi_bridge_shop_order_meta', 10, 1 );

/**
 * The counted routing warnings: `no_target` (an arriving sale carried nothing usable in `to`),
 * `unlisted` (a sale named a room the shop does not have in its list and therefore travelled to the
 * configured pair instead) and `ambiguous` (the sale named a room this shop does have, but more
 * than one address of that host is configured and nothing said which of them was meant — see
 * wi_bridge_sale_target_resolve() in inc/wi-bridge.php).
 *
 * Why counted at all, and why not one entry per event (Pruefer FUND 4 + 5, 14.10.2026): those
 * cases END in a delivered message — fund 4 counts the sale here, fund 5 delivers it to the wrong
 * room — so there is no failed queue entry and no pending row, and the existing admin line stayed
 * silent while the money sat in the wrong dashboard or was attributed to nobody. A counter plus the
 * last value is the smallest honest trace, and its shape cannot grow with traffic.
 *
 * It is kept on the side that OBSERVED the condition (a room counts `no_target` when a sale
 * arrives without a target, a shop counts `unlisted`/`ambiguous` when it misroutes one) and it
 * expires after WI_BRIDGE_ROUTE_WARN_TTL. The admin line shows it only while it is fresh
 * (WI_BRIDGE_ROUTE_WARN_FRESH, see wi_bridge_outbound_admin_notice()).
 *
 * @return array{no_target:int,unlisted:int,ambiguous:int,last:array<string,string>,last_at:int,since:int}
 */
function wi_bridge_route_warnings() {
	$empty = array(
		'no_target' => 0,
		'unlisted'  => 0,
		'ambiguous' => 0,
		'last'      => array( 'no_target' => '', 'unlisted' => '', 'ambiguous' => '' ),
		'last_at'   => 0,
		'since'     => 0,
	);
	$stored = get_transient( wi_bridge_route_warn_key() );
	if ( ! is_array( $stored ) ) {
		return $empty;
	}
	$last = ( isset( $stored['last'] ) && is_array( $stored['last'] ) ) ? $stored['last'] : array();
	return array(
		'no_target' => isset( $stored['no_target'] ) ? max( 0, (int) $stored['no_target'] ) : 0,
		'unlisted'  => isset( $stored['unlisted'] ) ? max( 0, (int) $stored['unlisted'] ) : 0,
		'ambiguous' => isset( $stored['ambiguous'] ) ? max( 0, (int) $stored['ambiguous'] ) : 0,
		'last'      => array(
			'no_target' => isset( $last['no_target'] ) ? (string) $last['no_target'] : '',
			'unlisted'  => isset( $last['unlisted'] ) ? (string) $last['unlisted'] : '',
			'ambiguous' => isset( $last['ambiguous'] ) ? (string) $last['ambiguous'] : '',
		),
		'last_at'   => isset( $stored['last_at'] ) ? (int) $stored['last_at'] : 0,
		'since'     => isset( $stored['since'] ) ? (int) $stored['since'] : 0,
	);
}

/**
 * Count one routing warning and remember the value it was about.
 *
 * Counted per ORDER, not per routing decision: one purchase is routed again on every status change
 * (pending → processing → completed), and "%d sales" must not mean "one sale, three times". The
 * ids of the orders already counted live in the same transient (bounded to
 * WI_BRIDGE_ROUTE_WARN_ORDER_MEMORY entries), so a later delivery of the same order counts once
 * while the LOG LINE is still written for every decision (log = trace, counter = how many
 * purchases were affected).
 *
 * WITHOUT an order id every event is counted (an older sender names none, and those events really
 * are separate messages). That has to be said because it used to be the opposite: the key was
 * built as sanitize_key('o' . '') = 'o' for an empty id, so the FIRST such event was counted and
 * every later one was dropped as "already seen" — a counter that silently stayed at 1. The key is
 * now derived so that it cannot collide with itself: no id, no key, no deduplication.
 *
 * @param string $kind     'no_target', 'unlisted' or 'ambiguous'.
 * @param string $hint     Short value for the admin line (a `to` value or a named origin).
 * @param string $order_id Order this event belongs to; '' counts every event separately.
 * @return void
 */
function wi_bridge_route_warning_bump( $kind, $hint = '', $order_id = '' ) {
	$kind = (string) $kind;
	if ( ! in_array( $kind, array( 'no_target', 'unlisted', 'ambiguous' ), true ) ) {
		return;
	}

	$hint = preg_replace( '/[^\x20-\x7E]/', '', (string) $hint );
	$hint = (string) $hint;
	if ( function_exists( 'mb_substr' ) ) {
		$hint = mb_substr( $hint, 0, 160 );
	} else {
		$hint = substr( $hint, 0, 160 );
	}

	// md5 of the printable id: fixed length, no case folding (sanitize_key() would fold 'A9' and
	// 'a9' onto one key and silently drop the second warning), and it cannot degenerate into a
	// single shared bucket the way '' did.
	$order_id_clean = preg_replace( '/[^\x20-\x7E]/', '', (string) $order_id );
	$order_key      = ( is_string( $order_id_clean ) && '' !== trim( $order_id_clean ) )
		? 'o' . md5( trim( $order_id_clean ) )
		: '';
	$stored         = get_transient( wi_bridge_route_warn_key() );
	$stored         = is_array( $stored ) ? $stored : array();

	$seen = ( isset( $stored['orders'] ) && is_array( $stored['orders'] ) ) ? $stored['orders'] : array();
	if ( '' !== $order_key && isset( $seen[ $order_key ] ) ) {
		// This order was already counted (another status change of the same purchase).
		$seen[ $order_key ] = time();
		$stored['orders']   = $seen;
		set_transient( wi_bridge_route_warn_key(), $stored, WI_BRIDGE_ROUTE_WARN_TTL );
		return;
	}
	if ( '' !== $order_key ) {
		$seen[ $order_key ] = time();
		if ( count( $seen ) > WI_BRIDGE_ROUTE_WARN_ORDER_MEMORY ) {
			$seen = array_slice( $seen, -1 * WI_BRIDGE_ROUTE_WARN_ORDER_MEMORY, null, true );
		}
		$stored['orders'] = $seen;
	}

	$stored[ $kind ] = ( isset( $stored[ $kind ] ) ? (int) $stored[ $kind ] : 0 ) + 1;
	$last            = ( isset( $stored['last'] ) && is_array( $stored['last'] ) ) ? $stored['last'] : array();
	$last[ $kind ]   = $hint;
	$stored['last']  = $last;
	$stored['last_at'] = time();
	if ( empty( $stored['since'] ) ) {
		$stored['since'] = time();
	}

	set_transient( wi_bridge_route_warn_key(), $stored, WI_BRIDGE_ROUTE_WARN_TTL );
}

/**
 * A sale names a room that is not in this shop's list: report where the money is about to go, then
 * keep today's route.
 *
 * Pruefer FUND 5 (14.10.2026): wi_bridge_shop_order_origin() returned '' for such an order, so the
 * sale fell back to the configured pair — it was DELIVERED there and counted, i.e. it landed in the
 * wrong chamber without a log line and without a warning. The list is deliberately NOT enforced
 * (refusing would lose a purchase); the misdirection becomes visible instead.
 *
 * Nothing is reported when the named host IS the host of the configured pair: that is the intended
 * single-site pairing (the CTA running on the shop's own host names the shop), where the fallback
 * goes to exactly the site the order came from — warning about it would be a false alarm on every
 * sale of such an installation.
 *
 * @param string $named    The `_wi_at_origin` value the order carries.
 * @param string $order_id Order id (for the once-per-purchase counter).
 * @return void
 */
function wi_bridge_shop_warn_unlisted_target( $named, $order_id = '' ) {
	$named = trim( (string) $named );
	if ( '' === $named ) {
		return;
	}
	$pair      = ( function_exists( 'wi_bridge_endpoint' ) ) ? (string) wi_bridge_endpoint( 'sale' ) : '';
	$pair_host = strtolower( (string) wp_parse_url( $pair, PHP_URL_HOST ) );
	$named_host = strtolower( (string) wp_parse_url( $named, PHP_URL_HOST ) );

	if ( '' === $pair_host ) {
		// No configured pair at all: nothing is sent anywhere, the queue keeps the call and the
		// admin line shows it as queued — but the reason is worth this line.
		wi_bridge_log_error(
			'sale for ' . $named . ' has no target: not in the allowed list and no configured pair',
			array( 'named' => $named )
		);
		return;
	}
	if ( '' !== $named_host && $named_host === $pair_host ) {
		return; // Same host — the configured pair IS the room that sold (see the docblock).
	}

	wi_bridge_log_error(
		'sale for ' . $named . ' routed to the configured pair because ' . $named . ' is not in the allowed list',
		array(
			'named'     => $named,
			'routed_to' => $pair,
		)
	);
	wi_bridge_route_warning_bump( 'unlisted', $named, $order_id );
}

/**
 * The webinar origin THIS ORDER came from — read from `_wi_at_origin`, and only if the shop still
 * accepts it.
 *
 * Accepted means: the origin is in wi_bridge_origins_live() (the sites the owner opened, see
 * inc/wi-bridge.php). An origin the shop never agreed to is no target, so the sale then travels
 * to the configured pair — exactly what happens today; the path of a sub-folder install is added
 * at delivery time (wi_bridge_sale_target_resolve()).
 *
 * This is the HOST half of the address. Which address of that host is meant is NOT decided here
 * (an accepted host may carry several rooms): wi_bridge_shop_order_base() brings `_wi_at_base`
 * along, and the delivery settles it (wi_bridge_sale_target_resolve()). A sale whose host carries
 * several configured paths therefore still leaves this function as "accepted" — and is counted as
 * `ambiguous` where the address is really built, instead of being reported as unlisted here.
 *
 * An origin that IS there but not accepted is never dropped in silence any more (Pruefer FUND 5):
 * wi_bridge_shop_warn_unlisted_target() names the room the shop is about to bypass, so a typo, a
 * forgotten entry or a list that hit its cap shows up in the log and in the shop's admin line
 * instead of moving the money without a word. '' therefore still means "no per-order target", but
 * the two reasons behind it are no longer indistinguishable.
 *
 * @param mixed $order WC_Order.
 * @return string Canonical origin, or ''.
 */
function wi_bridge_shop_order_origin( $order ) {
	if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
		return '';
	}
	$raw = (string) $order->get_meta( '_wi_at_origin' );
	if ( '' === trim( $raw ) ) {
		return '';
	}
	$accepted = function_exists( 'wi_bridge_origin_is_accepted_live' ) ? wi_bridge_origin_is_accepted_live( $raw ) : '';
	if ( '' !== $accepted ) {
		return $accepted;
	}
	if ( function_exists( 'wi_bridge_shop_warn_unlisted_target' ) ) {
		wi_bridge_shop_warn_unlisted_target(
			$raw,
			( method_exists( $order, 'get_id' ) ? (string) $order->get_id() : '' )
		);
	}
	return '';
}

/**
 * The PATH BASE this order was placed under — the second half of the address the token named
 * (`_wi_at_base`, the token's `b`).
 *
 * '' is the honest answer for a room at the root and for every order that was placed before the
 * base existed: the delivery then falls back to the entry of the list that origin is configured
 * with, i.e. exactly what happened before (inc/wi-bridge.php: wi_bridge_sale_target_resolve()).
 * Only a value that is really usable as a path base survives (wi_bridge_normalize_path_base()):
 * it ends up in a URL on an accepted host, so junk must not travel further.
 *
 * @param mixed $order WC_Order.
 * @return string '' or '/subdir'.
 */
function wi_bridge_shop_order_base( $order ) {
	if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
		return '';
	}
	$raw = (string) $order->get_meta( '_wi_at_base' );
	if ( '' === trim( $raw ) ) {
		return '';
	}
	if ( ! function_exists( 'wi_bridge_normalize_path_base' ) ) {
		return '';
	}
	$base = wi_bridge_normalize_path_base( $raw );
	return is_string( $base ) ? $base : '';
}

/**
 * Was in der Bestellung steckt, je Produkt zusammengefasst (Tobias 2026-10-20).
 *
 * Bis heute reiste nur `total` ueber die Bruecke — „welche Stufe hat verkauft" war damit nicht
 * beantwortbar (plans/FEATURE-BEDARF-WOO-2026-09-29.md, L6). Diese Liste schickt die Positionen
 * mit, zusammengefasst je product_id (kein Aufblaehen bei vielen Zeilen), hoechstens 50 Zeilen.
 *
 * @param mixed $order WC_Order.
 * @return array<int,array{product_id:int,name:string,qty:int,total:float}>
 */
function wi_bridge_shop_order_items( $order ) {
	if ( ! is_object( $order ) || ! method_exists( $order, 'get_items' ) ) {
		return array();
	}
	$items = $order->get_items();
	if ( ! is_array( $items ) ) {
		return array();
	}
	$out = array();
	foreach ( $items as $item ) {
		if ( ! is_object( $item ) ) {
			continue;
		}
		$product_id = method_exists( $item, 'get_product_id' ) ? absint( $item->get_product_id() ) : 0;
		$name       = method_exists( $item, 'get_name' ) ? sanitize_text_field( (string) $item->get_name() ) : '';
		$qty        = method_exists( $item, 'get_quantity' ) ? max( 1, (int) $item->get_quantity() ) : 1;
		$line       = method_exists( $item, 'get_total' ) ? (float) $item->get_total() : 0.0;
		$key        = $product_id > 0 ? (string) $product_id : 'n' . substr( md5( $name ), 0, 8 );
		if ( ! isset( $out[ $key ] ) ) {
			$out[ $key ] = array(
				'product_id' => $product_id,
				'name'       => $name,
				'qty'        => 0,
				'total'      => 0.0,
			);
		}
		$out[ $key ]['qty']   += $qty;
		$out[ $key ]['total']  = round( $out[ $key ]['total'] + $line, 2 );
	}
	return array_values( array_slice( $out, 0, 50 ) );
}

/**
 * Paid order -> queue `record_sale` for W. Never blocks: one option write + one scheduled job.
 *
 * @param int   $order_id Order id.
 * @param mixed $order    WC_Order (newer WooCommerce passes it).
 * @return void
 */
function wi_bridge_shop_enqueue_sale( $order_id, $order = null ) {
	$order_id = absint( $order_id );
	if ( $order_id < 1 || ! function_exists( 'wc_get_order' ) || ! function_exists( 'wi_bridge_is_connected' ) || ! wi_bridge_is_connected() ) {
		return;
	}
	if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
		$order = wc_get_order( $order_id );
	}
	if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
		return;
	}

	$campaign_id = absint( $order->get_meta( '_wi_at_campaign' ) );
	$lead_hash   = (string) preg_replace( '/[^A-Za-z0-9]/', '', (string) $order->get_meta( '_wi_at_lead' ) );
	if ( $campaign_id < 1 || '' === $lead_hash ) {
		return; // Not a campaign-attributed order — nothing to report.
	}

	$coupons = array();
	if ( method_exists( $order, 'get_coupon_codes' ) ) {
		$codes = $order->get_coupon_codes();
		if ( is_array( $codes ) ) {
			foreach ( $codes as $code ) {
				if ( is_scalar( $code ) ) {
					$coupons[] = (string) $code;
				}
			}
		}
	}

	$order_key = function_exists( 'wi_bridge_sanitize_order_id' ) ? wi_bridge_sanitize_order_id( $order_id ) : (string) $order_id;

	$payload = array(
		'campaign_id'  => $campaign_id,
		'lead_hash'    => $lead_hash,
		'order_id'     => $order_key,
		'total'        => method_exists( $order, 'get_total' ) ? (float) $order->get_total() : 0.0,
		'currency'     => method_exists( $order, 'get_currency' ) ? (string) $order->get_currency() : '',
		'coupon_codes' => $coupons,
		'items'        => wi_bridge_shop_order_items( $order ),
		// Tobias 2026-10-02: processing/completed = money is in; on-hold/pending stay open. The
		// receiver stores the flag so the webinar can show "paid" large and "open" in brackets.
		'paid'         => true,
	);

	// The room this order came from (the token's `o` = host, `b` = path base) — the sale travels
	// THERE. Only an origin the shop accepted counts (wi_bridge_shop_order_origin()), otherwise
	// the configured pair. The base decides WHICH address of that host, so two rooms on one host
	// cannot end up in the same dashboard.
	$target = wi_bridge_shop_order_origin( $order );
	if ( '' !== $target ) {
		$payload['origin'] = $target;
	}
	$base = ( '' !== $target ) ? wi_bridge_shop_order_base( $order ) : '';

	wi_bridge_outbound_enqueue( 'record_sale', $payload, 'order_' . $order_key, $target, $base );
}
add_action( 'woocommerce_order_status_processing', 'wi_bridge_shop_enqueue_sale', 10, 2 );
add_action( 'woocommerce_order_status_completed', 'wi_bridge_shop_enqueue_sale', 10, 2 );

/**
 * An open order (on-hold / pending) -> queue `record_sale` with paid = false.
 *
 * Tobias 2026-10-02: a prepayment or an unpaid order is a real order worth a line on the
 * webinar, but the money is not in yet. It is stored WITHOUT the paid flag, so it shows in the
 * open bracket of the sale line. When it later reaches processing/completed,
 * `wi_bridge_shop_enqueue_sale` flips the same order to paid (idempotent per order_id — the
 * order is never counted twice).
 *
 * @param int   $order_id Order id.
 * @param mixed $order    WC_Order (newer WooCommerce passes it).
 * @return void
 */
function wi_bridge_shop_enqueue_open_sale( $order_id, $order = null ) {
	$order_id = absint( $order_id );
	if ( $order_id < 1 || ! function_exists( 'wc_get_order' ) || ! function_exists( 'wi_bridge_is_connected' ) || ! wi_bridge_is_connected() ) {
		return;
	}
	if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
		$order = wc_get_order( $order_id );
	}
	if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
		return;
	}

	$campaign_id = absint( $order->get_meta( '_wi_at_campaign' ) );
	$lead_hash   = (string) preg_replace( '/[^A-Za-z0-9]/', '', (string) $order->get_meta( '_wi_at_lead' ) );
	if ( $campaign_id < 1 || '' === $lead_hash ) {
		return; // Not a campaign-attributed order — nothing to report.
	}

	// A zero-total order is not a purchase (contract 5) — never open the line for it.
	if ( method_exists( $order, 'get_total' ) && (float) $order->get_total() <= 0 ) {
		return;
	}

	$coupons = array();
	if ( method_exists( $order, 'get_coupon_codes' ) ) {
		$codes = $order->get_coupon_codes();
		if ( is_array( $codes ) ) {
			foreach ( $codes as $code ) {
				if ( is_scalar( $code ) ) {
					$coupons[] = (string) $code;
				}
			}
		}
	}

	$order_key = function_exists( 'wi_bridge_sanitize_order_id' ) ? wi_bridge_sanitize_order_id( $order_id ) : (string) $order_id;

	$payload = array(
		'campaign_id'  => $campaign_id,
		'lead_hash'    => $lead_hash,
		'order_id'     => $order_key,
		'total'        => method_exists( $order, 'get_total' ) ? (float) $order->get_total() : 0.0,
		'currency'     => method_exists( $order, 'get_currency' ) ? (string) $order->get_currency() : '',
		'coupon_codes' => $coupons,
		'items'        => wi_bridge_shop_order_items( $order ),
		'paid'         => false,
	);

	$target = wi_bridge_shop_order_origin( $order );
	if ( '' !== $target ) {
		$payload['origin'] = $target;
	}
	$base = ( '' !== $target ) ? wi_bridge_shop_order_base( $order ) : '';

	wi_bridge_outbound_enqueue( 'record_sale', $payload, 'order_' . $order_key, $target, $base );
}
add_action( 'woocommerce_order_status_on-hold', 'wi_bridge_shop_enqueue_open_sale', 10, 2 );
add_action( 'woocommerce_order_status_pending', 'wi_bridge_shop_enqueue_open_sale', 10, 2 );

/**
 * Queue a paid marker only (no amount) once an order reaches processing/completed.
 *
 * This is the safety net for the "open order becomes paid" path: if the open record was stored
 * first, this flips it to paid; if the full paid sale already exists, the receiver treats the
 * empty amount as a paid-only update (never a second purchase).
 *
 * @param int   $order_id Order id.
 * @param mixed $order    WC_Order.
 * @return void
 */
function wi_bridge_shop_enqueue_mark_paid( $order_id, $order = null ) {
	$order_id = absint( $order_id );
	if ( $order_id < 1 || ! function_exists( 'wi_bridge_is_connected' ) || ! wi_bridge_is_connected() ) {
		return;
	}
	if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
	}
	if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
		return;
	}
	$campaign_id = absint( $order->get_meta( '_wi_at_campaign' ) );
	$lead_hash   = (string) preg_replace( '/[^A-Za-z0-9]/', '', (string) $order->get_meta( '_wi_at_lead' ) );
	if ( $campaign_id < 1 || '' === $lead_hash ) {
		return;
	}
	$order_key = function_exists( 'wi_bridge_sanitize_order_id' ) ? wi_bridge_sanitize_order_id( $order_id ) : (string) $order_id;
	$target    = wi_bridge_shop_order_origin( $order );
	wi_bridge_outbound_enqueue(
		'record_sale',
		array(
			'campaign_id' => $campaign_id,
			'lead_hash'   => $lead_hash,
			'order_id'    => $order_key,
			'paid_only'   => true,
		),
		'order_paid_' . $order_key,
		$target,
		( '' !== $target ) ? wi_bridge_shop_order_base( $order ) : ''
	);
}
add_action( 'woocommerce_order_status_processing', 'wi_bridge_shop_enqueue_mark_paid', 20, 2 );
add_action( 'woocommerce_order_status_completed', 'wi_bridge_shop_enqueue_mark_paid', 20, 2 );

/**
 * Refunded order -> queue `refund_sale` for W (contract 5: refunds subtract from the sum).
 *
 * One refund = one queued call, keyed by the REFUND id, so two partial refunds both count
 * while a repeated hook for the same refund does not. WooCommerce fires
 * `woocommerce_order_refunded` for partial and full refunds alike; the amount comes from the
 * refund object, not from the order (a full refund of a partially refunded order must not
 * subtract the whole order again).
 *
 * @param int $order_id  Parent order id.
 * @param int $refund_id Refund id.
 * @return void
 */
function wi_bridge_shop_enqueue_refund( $order_id, $refund_id ) {
	$order_id  = absint( $order_id );
	$refund_id = absint( $refund_id );
	if ( $order_id < 1 || $refund_id < 1 || ! function_exists( 'wc_get_order' ) ) {
		return;
	}
	if ( ! function_exists( 'wi_bridge_is_connected' ) || ! wi_bridge_is_connected() ) {
		return;
	}

	$order = wc_get_order( $order_id );
	if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
		return;
	}
	$campaign_id = absint( $order->get_meta( '_wi_at_campaign' ) );
	$lead_hash   = (string) preg_replace( '/[^A-Za-z0-9]/', '', (string) $order->get_meta( '_wi_at_lead' ) );
	if ( $campaign_id < 1 || '' === $lead_hash ) {
		return; // Not a campaign-attributed order — no sale to reduce.
	}

	$refund = wc_get_order( $refund_id );
	if ( ! is_object( $refund ) || ! method_exists( $refund, 'get_amount' ) ) {
		return;
	}
	$amount = (float) $refund->get_amount();
	if ( $amount <= 0 ) {
		return;
	}

	$order_key = function_exists( 'wi_bridge_sanitize_order_id' ) ? wi_bridge_sanitize_order_id( $order_id ) : (string) $order_id;

	$payload = array(
		'campaign_id'    => $campaign_id,
		'lead_hash'      => $lead_hash,
		'order_id'       => $order_key,
		'refunded_total' => $amount,
		'currency'       => method_exists( $refund, 'get_currency' ) ? (string) $refund->get_currency() : ( method_exists( $order, 'get_currency' ) ? (string) $order->get_currency() : '' ),
		// Additive key (contract lists the minimum): the receiver needs it to be idempotent per
		// refund instead of per order.
		'refund_id'      => (string) $refund_id,
	);

	$target = wi_bridge_shop_order_origin( $order );
	if ( '' !== $target ) {
		$payload['origin'] = $target;
	}
	$base = ( '' !== $target ) ? wi_bridge_shop_order_base( $order ) : '';

	wi_bridge_outbound_enqueue( 'refund_sale', $payload, 'refund_' . $order_key . '_' . $refund_id, $target, $base );
}
// Partial and full refunds both fire this one; the per-refund key makes a double hook harmless.
add_action( 'woocommerce_order_refunded', 'wi_bridge_shop_enqueue_refund', 10, 2 );

/**
 * Option name of one queued call.
 *
 * @param string $key Idempotency key.
 * @return string
 */
function wi_bridge_outbound_option_name( $key ) {
	return WI_BRIDGE_OUT_PREFIX . (string) $key;
}

/**
 * Option name of the claim marker for one queued call.
 *
 * @param string $key Idempotency key.
 * @return string
 */
function wi_bridge_outbound_lock_name( $key ) {
	return WI_BRIDGE_OUT_LOCK_PREFIX . (string) $key;
}

/**
 * All stored queue option names (pending, retrying and failed alike).
 *
 * @return string[]
 */
function wi_bridge_outbound_option_names() {
	global $wpdb;

	if ( ! is_object( $wpdb ) ) {
		return array();
	}
	$like = $wpdb->esc_like( WI_BRIDGE_OUT_PREFIX ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );
	return is_array( $names ) ? array_values( array_filter( array_map( 'strval', $names ), 'strlen' ) ) : array();
}

/**
 * Put one outbound call into the queue and schedule its first delivery.
 *
 * Idempotent per key: the entry is its own option, so `add_option()` fails when it is already
 * there and two concurrent payments can never overwrite each other (Pruefer FUND 1).
 *
 * @param string $action  Bridge action.
 * @param array  $payload Payload (without action/ts — those are added at send time).
 * @param string $key     Idempotency key.
 * @param string $target  Optional webinar origin this call travels to (a sale's home room).
 * @param string $target_base Optional path base of that origin ('' = none). It survives in the
 *                        queue because the URL is only built at delivery time, and it is what
 *                        picks the right address when one host carries two rooms.
 * @return bool
 */
function wi_bridge_outbound_enqueue( $action, $payload, $key, $target = '', $target_base = '' ) {
	if ( ! function_exists( 'wi_bridge_is_connected' ) || ! wi_bridge_is_connected() ) {
		return false;
	}
	$key = (string) $key;
	if ( '' === $key ) {
		$key = md5( wp_json_encode( array( $action, $payload ) ) );
	}

	wi_bridge_outbound_gc();

	$entry = array(
		'action'     => (string) $action,
		'payload'    => is_array( $payload ) ? $payload : array(),
		// Kept on the ENTRY, not only in the payload: the target decides the URL at delivery time,
		// and it has to survive in the queue until then (inc/wi-bridge.php: wi_bridge_prepare_request).
		'target'     => (string) $target,
		// The path base of that target (`/subdir`), for the same reason: without it the delivery
		// would have to guess which address of that host is meant. An entry queued by an older
		// version carries '' — then the configured entry of the list speaks, as it always did.
		'target_base' => (string) $target_base,
		'attempts'   => 0,
		'status'     => 'pending',
		'created'    => time(),
		'last_error' => '',
	);

	// Atomic insert: the options table's unique index on option_name is the gate.
	if ( ! add_option( wi_bridge_outbound_option_name( $key ), $entry, '', 'no' ) ) {
		return true; // Already queued — one call per key.
	}

	wi_bridge_outbound_invalidate_health();
	wi_bridge_outbound_schedule( $key, 1 );
	return true;
}

/**
 * Schedule one delivery run. Action Scheduler when WooCommerce brings it (a real queue runner),
 * WP-Cron otherwise.
 *
 * @param string $key   Queue key.
 * @param int    $delay Seconds from now.
 * @return void
 */
function wi_bridge_outbound_schedule( $key, $delay = 1 ) {
	$key   = (string) $key;
	$delay = max( 1, (int) $delay );
	if ( '' === $key ) {
		return;
	}
	if ( function_exists( 'as_schedule_single_action' ) ) {
		as_schedule_single_action( time() + $delay, 'wi_bridge_outbound_deliver', array( $key ), 'wi-bridge' );
		return;
	}
	wp_schedule_single_event( time() + $delay, 'wi_bridge_outbound_deliver', array( $key ) );
}

/**
 * Delivery of one queued call.
 *
 * Not connected: nothing is consumed — the entry stays pending and is scheduled again
 * (Pruefer FUND 2). Connected: an atomic claim (`add_option` on the lock name) keeps two
 * workers off the SAME entry; the claim is released in every path and a claim older than
 * WI_BRIDGE_LOCK_TTL is taken over, so a crashed worker can never block its entry forever.
 * Every run also runs the housekeeping (Pruefer FUND 2).
 *
 * @param string $key Queue key.
 * @return void
 */
function wi_bridge_outbound_deliver( $key ) {
	$key = (string) $key;
	if ( '' === $key ) {
		return;
	}

	wi_bridge_outbound_gc();

	$name = wi_bridge_outbound_option_name( $key );

	if ( ! function_exists( 'wi_bridge_is_connected' ) || ! wi_bridge_is_connected() ) {
		// Keep the purchase, do not spend the run: re-plan and re-check later.
		wi_bridge_outbound_schedule( $key, WI_BRIDGE_LOCK_TTL );
		return;
	}

	$entry = get_option( $name, false );
	if ( ! is_array( $entry ) ) {
		return; // Delivered, given up or never queued.
	}
	if ( isset( $entry['status'] ) && 'failed' === (string) $entry['status'] ) {
		return; // Given up and kept as a visible trace; the admin notice reads it.
	}

	$lock = wi_bridge_outbound_lock_name( $key );
	if ( ! add_option( $lock, time(), '', 'no' ) ) {
		// Someone holds it. Only take over a stale claim (crashed worker).
		$held = (int) get_option( $lock, 0 );
		if ( $held > 0 && ( time() - $held ) > WI_BRIDGE_LOCK_TTL ) {
			delete_option( $lock );
			if ( ! add_option( $lock, time(), '', 'no' ) ) {
				return;
			}
		} else {
			return;
		}
	}

	// Re-read under the claim: another worker may have finished it just now.
	$entry = get_option( $name, false );
	if ( ! is_array( $entry ) || ( isset( $entry['status'] ) && 'failed' === (string) $entry['status'] ) ) {
		delete_option( $lock );
		return;
	}

	$action   = isset( $entry['action'] ) ? (string) $entry['action'] : '';
	$payload  = isset( $entry['payload'] ) && is_array( $entry['payload'] ) ? $entry['payload'] : array();
	$attempts = isset( $entry['attempts'] ) ? (int) $entry['attempts'] : 0;
	// The webinar origin this call belongs to. An entry queued by an older version carries none —
	// then the configured pair is used, i.e. exactly today's behaviour (Grundregel 6).
	$target   = isset( $entry['target'] ) ? (string) $entry['target'] : '';
	// The path base of that origin, for the same reason ('' = not named: an older entry, or a room
	// at the root). It decides WHICH address of that host the call travels to.
	$target_base = isset( $entry['target_base'] ) ? (string) $entry['target_base'] : '';

	if ( '' === $action ) {
		delete_option( $name );
		delete_option( $lock );
		return;
	}

	$result = wi_bridge_post_signed( $action, $payload, null, $target, $target_base );

	if ( ! empty( $result['ok'] ) ) {
		delete_option( $name );
		delete_option( $lock );
		wi_bridge_outbound_invalidate_health();
		return;
	}

	$attempts++;
	$last_error = isset( $result['error'] ) ? (string) $result['error'] : ( 'http_' . (int) $result['code'] );
	$last_error = function_exists( 'mb_substr' ) ? mb_substr( $last_error, 0, 200 ) : substr( $last_error, 0, 200 );
	$entry['attempts']   = $attempts;
	$entry['last_error'] = $last_error;

	if ( $attempts >= WI_BRIDGE_MAX_ATTEMPTS ) {
		// Give up — but keep the entry as a visible trace instead of deleting the evidence
		// (Pruefer FUND 5).
		$entry['status']    = 'failed';
		$entry['failed_at'] = time();
		update_option( $name, $entry, false );
		delete_option( $lock );
		wi_bridge_outbound_invalidate_health();
		wi_bridge_log_error(
			'gave up on a queued call after ' . $attempts . ' attempts',
			array(
				'key'        => $key,
				'action'     => $action,
				'last_error' => $last_error,
			)
		);
		// Kept on purpose (Pruefer FUND 5 asked for a trace): this is the one seam a site can
		// hook to escalate a lost purchase beyond the log line and the admin warning.
		do_action( 'wi_bridge_sale_gave_up', $key, $action, $payload, $last_error );
		return;
	}

	update_option( $name, $entry, false );
	delete_option( $lock );

	$delay = (int) pow( 2, min( 6, max( 0, $attempts - 1 ) ) ) * MINUTE_IN_SECONDS;
	wi_bridge_outbound_schedule( $key, min( HOUR_IN_SECONDS, max( MINUTE_IN_SECONDS, $delay ) ) );
}
add_action( 'wi_bridge_outbound_deliver', 'wi_bridge_outbound_deliver', 10, 1 );

/**
 * Housekeeping, run on every enqueue AND every delivery (Pruefer FUND 2): drop queue entries
 * that never got through within the TTL, failed entries past their (longer) retention, and
 * stale claims left by a crashed worker.
 *
 * @return void
 */
function wi_bridge_outbound_gc() {
	$now    = time();
	$names  = wi_bridge_outbound_option_names();
	$cutoff = $now - WI_BRIDGE_QUEUE_TTL;
	$failed_cutoff = $now - WI_BRIDGE_FAILED_TTL;

	foreach ( $names as $name ) {
		$entry = get_option( $name, false );
		if ( ! is_array( $entry ) ) {
			delete_option( $name );
			continue;
		}
		$created = isset( $entry['created'] ) ? (int) $entry['created'] : 0;
		$status  = isset( $entry['status'] ) ? (string) $entry['status'] : 'pending';
		if ( 'failed' === $status ) {
			$failed_at = isset( $entry['failed_at'] ) ? (int) $entry['failed_at'] : $created;
			if ( $failed_at > 0 && $failed_at < $failed_cutoff ) {
				delete_option( $name );
				wi_bridge_outbound_invalidate_health();
			}
			continue;
		}
		if ( $created > 0 && $created < $cutoff ) {
			delete_option( $name );
			wi_bridge_outbound_invalidate_health();
			wi_bridge_log_error( 'dropped a queue entry past its lifetime', array( 'option' => $name ) );
		}
	}

	foreach ( wi_bridge_outbound_lock_names() as $lock ) {
		$held = (int) get_option( $lock, 0 );
		if ( $held < 1 || ( $now - $held ) > WI_BRIDGE_LOCK_TTL ) {
			delete_option( $lock );
		}
	}
}

/**
 * Stored claim option names.
 *
 * @return string[]
 */
function wi_bridge_outbound_lock_names() {
	global $wpdb;

	if ( ! is_object( $wpdb ) ) {
		return array();
	}
	$like = $wpdb->esc_like( WI_BRIDGE_OUT_LOCK_PREFIX ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );
	return is_array( $names ) ? array_values( array_filter( array_map( 'strval', $names ), 'strlen' ) ) : array();
}

/**
 * Queue entries still waiting (used by the admin notice).
 *
 * @return int
 */
function wi_bridge_outbound_pending() {
	$count = 0;
	foreach ( wi_bridge_outbound_option_names() as $name ) {
		$entry = get_option( $name, false );
		if ( is_array( $entry ) && ( ! isset( $entry['status'] ) || 'pending' === (string) $entry['status'] ) ) {
			$count++;
		}
	}
	return $count;
}

/**
 * Queue entries that were given up on (kept as evidence).
 *
 * @return array[] Failed entries with their option name.
 */
function wi_bridge_outbound_failed() {
	$out = array();
	foreach ( wi_bridge_outbound_option_names() as $name ) {
		$entry = get_option( $name, false );
		if ( is_array( $entry ) && isset( $entry['status'] ) && 'failed' === (string) $entry['status'] ) {
			$entry['option'] = $name;
			$out[]           = $entry;
		}
	}
	return $out;
}

/**
 * Drop the cached queue health (called whenever the queue changes).
 *
 * @return void
 */
function wi_bridge_outbound_invalidate_health() {
	delete_transient( 'wi_bridge_out_queue_health' );
}

/**
 * Pending/failed counts for the admin notice, cached for a minute so a normal wp-admin page
 * load does not pay two option-table scans (the queue is empty on almost every install).
 *
 * @return array{pending:int,failed:int,last_error:string}
 */
function wi_bridge_outbound_health() {
	$cache = get_transient( 'wi_bridge_out_queue_health' );
	if ( is_array( $cache ) && isset( $cache['pending'], $cache['failed'] ) ) {
		return $cache;
	}
	$failed = wi_bridge_outbound_failed();
	$health = array(
		'pending'    => wi_bridge_outbound_pending(),
		'failed'     => count( $failed ),
		'last_error' => ! empty( $failed[0]['last_error'] ) ? (string) $failed[0]['last_error'] : '',
	);
	set_transient( 'wi_bridge_out_queue_health', $health, MINUTE_IN_SECONDS );
	return $health;
}

/**
 * One timestamp as a readable local time for the admin line. '' when there is none.
 *
 * @param int $ts Unix seconds.
 * @return string
 */
function wi_bridge_route_warn_when( $ts ) {
	$ts = (int) $ts;
	if ( $ts < 1 ) {
		return '';
	}
	$date = function_exists( 'get_option' ) ? (string) get_option( 'date_format', 'Y-m-d' ) : 'Y-m-d';
	$time = function_exists( 'get_option' ) ? (string) get_option( 'time_format', 'H:i' ) : 'H:i';
	$fmt  = trim( $date . ' ' . $time );
	if ( '' === $fmt ) {
		$fmt = 'Y-m-d H:i';
	}
	return function_exists( 'wp_date' ) ? (string) wp_date( $fmt, $ts ) : gmdate( 'Y-m-d H:i', $ts );
}

/**
 * Clear the counted routing warnings on request — the link in the admin line.
 *
 * Runs on admin_init (house pattern, see wi-update-health-notice.php) so the redirect can still
 * send a header, and the notice callback itself stays render-only. Guarded by capability + nonce;
 * it clears ONLY the routing counter, never the queue: a failed entry is evidence of a lost
 * purchase and must not disappear with a click.
 *
 * @return void
 */
function wi_bridge_route_warn_ack_handler() {
	if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( ! isset( $_GET['wi_bridge_route_ack'] ) ) {
		return;
	}
	if ( ! function_exists( 'check_admin_referer' ) || ! function_exists( 'wp_safe_redirect' ) ) {
		return;
	}
	check_admin_referer( 'wi_bridge_route_ack' );
	delete_transient( wi_bridge_route_warn_key() );
	wp_safe_redirect( remove_query_arg( array( 'wi_bridge_route_ack', '_wpnonce' ) ) );
	exit;
}
add_action( 'admin_init', 'wi_bridge_route_warn_ack_handler' );

/**
 * Visible trace for a lost purchase (Pruefer FUND 5): an admin warning while failed or stale
 * entries exist. Without it a gave-up sale would only live in the error log.
 *
 * Pruefer FUND 4 + 5 (14.10.2026): the routing warnings are part of this line. A sale that arrived
 * WITHOUT a target, a sale that travelled to the configured pair although it named another room and
 * a sale whose host carries several configured paths are all DELIVERED somewhere — no failed entry,
 * no pending row — so without their own counters this line would stay empty while the money was
 * attributed to nobody or to the wrong dashboard. The counters live on the site that observed the
 * condition (a room reports "without a target", a shop reports the misrouting).
 *
 * How long they speak is bounded on purpose (Pruefer-Runde 2, 14.10.2026): they are shown while
 * they are fresh (WI_BRIDGE_ROUTE_WARN_FRESH), with the time of the last one, and the line carries
 * a link that clears them. Before that the counter lived 30 days and the line nagged for just as
 * long with no way to say "I have seen it". The queue part (failed/pending) is NOT affected by the
 * freshness window: a lost purchase stays visible until it is really dealt with.
 *
 * @return void
 */
function wi_bridge_outbound_admin_notice() {
	if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$health  = wi_bridge_outbound_health();
	$failed  = (int) $health['failed'];
	$pending = (int) $health['pending'];
	$routing = function_exists( 'wi_bridge_route_warnings' ) ? wi_bridge_route_warnings() : array(
		'no_target' => 0,
		'unlisted'  => 0,
		'ambiguous' => 0,
		'last'      => array( 'no_target' => '', 'unlisted' => '', 'ambiguous' => '' ),
		'last_at'   => 0,
		'since'     => 0,
	);

	$last_at   = isset( $routing['last_at'] ) ? (int) $routing['last_at'] : 0;
	$fresh     = ( $last_at > 0 ) && ( ( time() - $last_at ) <= WI_BRIDGE_ROUTE_WARN_FRESH );
	$no_target = $fresh ? (int) $routing['no_target'] : 0;
	$unlisted  = $fresh ? (int) $routing['unlisted'] : 0;
	$ambiguous = $fresh ? (int) $routing['ambiguous'] : 0;
	$since     = $fresh ? (int) $routing['since'] : 0;

	if ( $failed < 1 && $pending < 1 && $no_target < 1 && $unlisted < 1 && $ambiguous < 1 ) {
		return;
	}
	if ( ! function_exists( 'wp_admin_notice' ) && ! function_exists( 'esc_html' ) ) {
		return;
	}

	$parts = array();
	if ( $failed > 0 ) {
		$parts[] = sprintf(
			/* translators: %d: number of lost sale notifications */
			_n( '%d sale could not be reported to the campaign.', '%d sales could not be reported to the campaign.', $failed, 'webinar-ignition' ),
			$failed
		);
	}
	if ( $pending > 0 ) {
		$parts[] = sprintf(
			/* translators: %d: number of queued sale notifications */
			_n( '%d sale is still queued for delivery.', '%d sales are still queued for delivery.', $pending, 'webinar-ignition' ),
			$pending
		);
	}
	if ( $no_target > 0 ) {
		$sentence = sprintf(
			/* translators: %d: number of messages that arrived without a target address */
			_n( '%d message arrived without a target address.', '%d messages arrived without a target address.', $no_target, 'webinar-ignition' ),
			$no_target
		);
		if ( '' !== (string) $routing['last']['no_target'] ) {
			$sentence .= ' ' . sprintf(
				/* translators: %s: the target value the last such message carried */
				__( 'Last value: %s.', 'webinar-ignition' ),
				esc_html( (string) $routing['last']['no_target'] )
			);
		}
		$parts[] = $sentence;
	}
	if ( $unlisted > 0 ) {
		$sentence = sprintf(
			/* translators: %d: number of sales that were routed to the configured pair although they named another room */
			_n( '%d sale was routed to the configured pair although it named another room.', '%d sales were routed to the configured pair although they named another room.', $unlisted, 'webinar-ignition' ),
			$unlisted
		);
		if ( '' !== (string) $routing['last']['unlisted'] ) {
			$sentence .= ' ' . sprintf(
				/* translators: %s: the room the last such sale named */
				__( 'Last room named: %s.', 'webinar-ignition' ),
				esc_html( (string) $routing['last']['unlisted'] )
			);
		}
		$parts[] = $sentence;
	}
	if ( $ambiguous > 0 ) {
		$sentence = sprintf(
			/* translators: %d: number of sales whose host has several configured addresses */
			_n( '%d sale could not be addressed uniquely — the configured room received it instead.', '%d sales could not be addressed uniquely — the configured room received them instead.', $ambiguous, 'webinar-ignition' ),
			$ambiguous
		);
		if ( '' !== (string) $routing['last']['ambiguous'] ) {
			$sentence .= ' ' . sprintf(
				/* translators: %s: the host the last such sale named */
				__( 'Last host named: %s.', 'webinar-ignition' ),
				esc_html( (string) $routing['last']['ambiguous'] )
			);
		}
		$parts[] = $sentence;
	}
	if ( $no_target > 0 || $unlisted > 0 || $ambiguous > 0 ) {
		$last_text  = wi_bridge_route_warn_when( $last_at );
		$since_text = wi_bridge_route_warn_when( $since );
		if ( '' !== $last_text && '' !== $since_text && $since_text !== $last_text ) {
			$parts[] = sprintf(
				/* translators: 1: date of the first counted warning, 2: date of the most recent one */
				__( 'Counted since %1$s, last one %2$s.', 'webinar-ignition' ),
				esc_html( $since_text ),
				esc_html( $last_text )
			);
		} elseif ( '' !== $last_text ) {
			$parts[] = sprintf(
				/* translators: %s: date of the most recent counted warning */
				__( 'Last one: %s.', 'webinar-ignition' ),
				esc_html( $last_text )
			);
		}
	}
	$message = sprintf(
		/* translators: %s: list of sentences about the sales queue */
		__( 'WebinarIgnition bridge: %1$s Last error: %2$s', 'webinar-ignition' ),
		implode( ' ', $parts ),
		'' !== (string) $health['last_error'] ? esc_html( (string) $health['last_error'] ) : '–'
	);

	// A way to say "seen". Only the routing counter is cleared (see the handler above).
	$clear = '';
	if ( function_exists( 'wp_nonce_url' ) && function_exists( 'add_query_arg' ) && function_exists( 'esc_url' ) ) {
		$clear = sprintf(
			' <a href="%s">%s</a>',
			esc_url( wp_nonce_url( add_query_arg( 'wi_bridge_route_ack', '1' ), 'wi_bridge_route_ack' ) ),
			esc_html__( 'Clear this warning', 'webinar-ignition' )
		);
	}

	if ( function_exists( 'wp_admin_notice' ) ) {
		wp_admin_notice( $message . $clear, array( 'type' => 'warning', 'dismissible' => true ) );
		return;
	}
	echo '<div class="notice notice-warning"><p>' . esc_html( $message ) . $clear . '</p></div>';
}
add_action( 'admin_notices', 'wi_bridge_outbound_admin_notice' );
