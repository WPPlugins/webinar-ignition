<?php
/**
 * WI Bridge (Strang A): the shop side (S).
 *
 * Three jobs, in the order a buyer walks through them:
 *   1. read `?wi_at=` from the URL, verify it HERE (the secret lives on S too) and keep it in
 *      the WooCommerce session — the token must survive product page -> cart -> checkout;
 *   2. write the token into the order as `_wi_at_campaign` / `_wi_at_lead` / `_wi_at_raw`;
 *   3. once the order is paid (processing/completed), queue the signed `record_sale` call home
 *      to W.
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
			'raw' => $raw,
		)
	);
}
add_action( 'woocommerce_init', 'wi_bridge_shop_capture_token', 20 );

/**
 * The verified token currently in the session, or null.
 *
 * @return array{c:int,l:string,x:int,raw:string}|null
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
	if ( '' !== $token['raw'] ) {
		$order->update_meta_data( '_wi_at_raw', (string) $token['raw'] );
	}
}
add_action( 'woocommerce_checkout_create_order', 'wi_bridge_shop_order_meta', 10, 2 );
add_action( 'woocommerce_store_api_checkout_update_order_meta', 'wi_bridge_shop_order_meta', 10, 1 );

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
		// Tobias 2026-10-02: processing/completed = money is in; on-hold/pending stay open. The
		// receiver stores the flag so the webinar can show "paid" large and "open" in brackets.
		'paid'         => true,
	);

	wi_bridge_outbound_enqueue( 'record_sale', $payload, 'order_' . $order_key );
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
		'paid'         => false,
	);

	wi_bridge_outbound_enqueue( 'record_sale', $payload, 'order_' . $order_key );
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
	wi_bridge_outbound_enqueue(
		'record_sale',
		array(
			'campaign_id' => $campaign_id,
			'lead_hash'   => $lead_hash,
			'order_id'    => $order_key,
			'paid_only'   => true,
		),
		'order_paid_' . $order_key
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

	wi_bridge_outbound_enqueue( 'refund_sale', $payload, 'refund_' . $order_key . '_' . $refund_id );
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
 * @return bool
 */
function wi_bridge_outbound_enqueue( $action, $payload, $key ) {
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

	if ( '' === $action ) {
		delete_option( $name );
		delete_option( $lock );
		return;
	}

	$result = wi_bridge_post_signed( $action, $payload );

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
 * Visible trace for a lost purchase (Pruefer FUND 5): an admin warning while failed or stale
 * entries exist. Without it a gave-up sale would only live in the error log.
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
	if ( $failed < 1 && $pending < 1 ) {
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
	$message = sprintf(
		/* translators: %s: list of sentences about the sales queue */
		__( 'WebinarIgnition bridge: %1$s Last error: %2$s', 'webinar-ignition' ),
		implode( ' ', $parts ),
		'' !== (string) $health['last_error'] ? (string) $health['last_error'] : '–'
	);

	if ( function_exists( 'wp_admin_notice' ) ) {
		wp_admin_notice( $message, array( 'type' => 'warning', 'dismissible' => true ) );
		return;
	}
	echo '<div class="notice notice-warning"><p>' . esc_html( $message ) . '</p></div>';
}
add_action( 'admin_notices', 'wi_bridge_outbound_admin_notice' );
