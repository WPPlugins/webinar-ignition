<?php
/**
 * Strang B — the webinar voucher: created on the shop side, valid ONLY inside the webinar.
 *
 * Two sites, one plugin:
 *
 *   W  the webinar site (webinar runs here). Builds the frame, writes the CTA URL and
 *      hands the voucher to the shop over the bridge (wi_bridge_send('create_coupon', …)).
 *   S  the shop site (WooCommerce lives here). This file is what EXECUTES that
 *      'create_coupon' on S — it creates/refreshes the WooCommerce coupon and refuses to
 *      delete anything — and it enforces the two conditions the plan fixes:
 *
 *      1. a valid 'wi_at' token is in the shop session or cart, and
 *      2. the webinar window is open, checked to the minute. #woo-cta-window: that window must
 *         have an END — a coupon without one would hold for as long as the token (30 days),
 *         which is the opposite of "valid ONLY inside the webinar". A coupon with no end (or no
 *         window meta at all) is therefore CLOSED, and a create_coupon payload without an end is
 *         refused instead of being stored as a dead (or month-long) code.
 *
 * The window is held in OUR OWN coupon meta, not in Woo's own date field: the plan records
 * that Woo's expiry cannot be trusted to hold a time, and touching it would silently
 * overwrite an expiry the host set himself. Our filter is the guard, Woo's field is left
 * exactly as it was.
 *
 * Everything here degrades silently (Haus-Stil, vgl. wi_agent_checkout_analyze()): no
 * WooCommerce, no bridge, no token verifier — the coupon is then either not created or
 * carries only the check that CAN be made. Nothing ever fatals, so a CTA still stands.
 *
 * ── Interface to Strang A (verified against the real inc/wi-bridge.php + wi-bridge-shop.php
 *     in the shared worktree, 2026-09-28 — not guessed) ────────────────────────────────
 *
 *   Inbound (S):  wi_bridge_send('create_coupon', $payload)  [A, §3b: synchronous, brings a
 *                 verdict] → wi_bridge_rest_in() → apply_filters(
 *                 'wi_bridge_receive_create_coupon', null, $data, $request )  ← THIS file
 *                 hooks exactly that tag and RETURNS the result array (that is what sets
 *                 "handled: true" in A's JSON answer).
 *                 Direct call, always available:
 *                     wi_woo_cta_coupon_handle_create_coupon( $payload )
 *                 Contract payload keys: campaign_id, code, amount, type, product_ids,
 *                 expires_ts. Additive keys this file also reads (a handler may ignore
 *                 them): starts_ts, window, mode.
 *
 *   Token:        wi_bridge_token_verify( $raw ) [A] → {c,l,x} or null — called behind
 *                 function_exists(). A's inc/wi-bridge-shop.php keeps the verified token in
 *                 the WooCommerce session under wi_bridge_shop_session_key() ('wi_at') as
 *                 {c,l,x,raw}; wi_woo_cta_coupon_read_token() reads that key (via the
 *                 function, never a second copy of the name), also a plain string, cart item
 *                 data and the current request — and is filterable.
 *
 *   The console only ever shows what the shop CONFIRMED (§3b): 'handled' + 'result' come
 *   from A's own answer, and a request that nobody answered reads as "not created".
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ───────────────────────────────────────────────────────────────────────────────
// Shared little helpers
// ───────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_commerce_field_to_array' ) ) {
	/**
	 * One stored commerce field, in the one shape every reader can work with.
	 *
	 * #FUND1 (2026-09-28): the preset is always WRITTEN as an array (WI_Capability_Kernel::
	 * apply_commerce_frame()), but what comes back OUT of the campaign option is not always an
	 * array. Measured on 2026-09-28 on demo campaign 15: `wi_commerce_coupon` and
	 * `wi_commerce_window` read as stdClass — and the code maps inside them with them — while
	 * `wi_commerce_products` read as a plain array. Every reader that asked `is_array( … )` saw
	 * NOTHING on such a campaign, so the same campaign behaved differently depending on a
	 * storage detail: the stored voucher read as "no voucher" (the next run minted a SECOND
	 * coupon in the shop), the offer panel came up with empty fields, and the console sent an
	 * offer without any voucher. This is the ONE place that decides what "the stored value"
	 * looks like: an array stays as it is, an object gives its own properties (exactly what a
	 * serialized stdClass carries), anything else is empty.
	 *
	 * @param mixed $value Stored field value (array, object or anything else).
	 * @return array
	 */
	function wi_commerce_field_to_array( $value ) {
		if ( is_array( $value ) ) {
			return $value;
		}
		if ( is_object( $value ) ) {
			return get_object_vars( $value );
		}
		return array();
	}
}

if ( ! function_exists( 'wi_commerce_stored_code_owner' ) ) {
	/**
	 * Which campaign the voucher preset stored in a campaign was created for (#FUND-KLON).
	 *
	 * The preset is written by the kernel (apply_commerce_frame()); 'code_campaign' says which
	 * campaign the codes in it belong to. 0 = not recorded (a preset written before this field
	 * existed) — then only the SHOP can tell whose code it is, and it does: see
	 * wi_woo_cta_coupon_handle_create_coupon()'s 'code_foreign_campaign'.
	 *
	 * One reader for all three surfaces (the kernel's reuse check, the console panel and the shop),
	 * so "does this code belong to this campaign?" cannot be answered in two different ways.
	 *
	 * @param mixed $coupon Stored wi_commerce_coupon value (array, object or anything).
	 * @return int Campaign id the stored codes were created for; 0 = not recorded.
	 */
	function wi_commerce_stored_code_owner( $coupon ) {
		$coupon = wi_commerce_field_to_array( $coupon );
		return ( isset( $coupon['code_campaign'] ) && is_scalar( $coupon['code_campaign'] ) )
			? absint( (string) $coupon['code_campaign'] )
			: 0;
	}
}

if ( ! function_exists( 'wi_commerce_stored_code_may_be_reused' ) ) {
	/**
	 * May the voucher code stored in this campaign be reused for THIS campaign (#FUND-KLON)?
	 *
	 * False only when the preset names a DIFFERENT campaign as the code's owner. A preset without
	 * the marker (written before it existed) is not refused here — the shop's own verdict decides,
	 * and the kernel then mints a new code. The direction is deliberate: reusing a code of ANOTHER
	 * webinar would leave the clone without a discount (the shop refuses it) and, worse, invite a
	 * write on the other webinar's coupon.
	 *
	 * @param mixed $coupon      Stored wi_commerce_coupon value.
	 * @param int   $campaign_id Campaign the preset is being read for.
	 * @return bool
	 */
	function wi_commerce_stored_code_may_be_reused( $coupon, $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		$owner       = wi_commerce_stored_code_owner( $coupon, $campaign_id );
		if ( $owner < 1 ) {
			return true; // no marker: nothing is claimed, the shop decides
		}
		return ( $owner === $campaign_id );
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_generate_code' ) ) {
	/**
	 * A readable starter code for a voucher that the host did not name himself. Re-applying
	 * the same preset reuses the code already stored on the campaign, so a second apply does
	 * not mint a second coupon.
	 *
	 * @param int   $campaign_id Campaign id.
	 * @param int[] $products    Product ids the code belongs to.
	 * @return string
	 */
	function wi_woo_cta_coupon_generate_code( $campaign_id, $products = array() ) {
		$campaign_id = absint( $campaign_id );
		$suffix      = '';
		if ( ! empty( $products ) && is_array( $products ) ) {
			$first  = absint( (string) reset( $products ) );
			$suffix = $first > 0 ? '-' . $first : '';
		}
		$party = function_exists( 'wp_generate_password' )
			? strtoupper( (string) wp_generate_password( 6, false, false ) )
			: strtoupper( substr( md5( (string) microtime( true ) ), 0, 6 ) );
		return 'WI' . $campaign_id . $suffix . $party;
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_woo_available' ) ) {
	/**
	 * Is this a WooCommerce install where a coupon can actually be created?
	 *
	 * @return bool
	 */
	function wi_woo_cta_coupon_woo_available() {
		return function_exists( 'wc_get_coupon_id_by_code' ) && class_exists( 'WC_Coupon' );
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_switch_is_on' ) ) {
	/**
	 * Read a switch the SAME strict way the kernel reads every other switch
	 * (WI_Capability_Kernel::wi_switch_word() — on/1/true/yes/enable… vs off/0/false/no/disable…).
	 *
	 * #FUND2 (2026-09-28): this file is outside the kernel class, so it cannot call that
	 * private helper — but it must not grow a second, more permissive reading either. The bug
	 * it replaces was `! empty( $v )`: with that, "no", "false", "off" and "0" all meant YES,
	 * so a plain re-run overwrote a text the host had written himself while the notice said
	 * "as you confirmed". An unrecognised word is never a yes here (the safe direction: nothing
	 * of the host's is touched).
	 *
	 * @param mixed $value Raw switch value.
	 * @return bool
	 */
	function wi_woo_cta_coupon_switch_is_on( $value ) {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			return 0 !== (int) $value;
		}
		if ( ! is_scalar( $value ) ) {
			return false;
		}
		$word = strtolower( trim( (string) $value ) );
		return in_array( $word, array( 'on', '1', 'true', 'yes', 'enable', 'enabled', 'an', 'aktiv', 'aktiviert' ), true );
	}
}

// ───────────────────────────────────────────────────────────────────────────────
// S — execute 'create_coupon' (create or refresh, NEVER delete)
// ───────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_woo_cta_coupon_handle_create_coupon' ) ) {
	/**
	 * Create or refresh the webinar voucher on this (shop) site.
	 *
	 * Idempotent by code: an existing coupon with that code is updated, never duplicated and
	 * never deleted. Fields the plan did not ask for (usage limits, e-mail restrictions, the
	 * host's own expiry date) stay untouched — a webinar preset must not re-configure the
	 * host's shop.
	 *
	 * #FUND1 (2026-09-28): "an existing coupon with that code is updated" was only ever true
	 * for OUR OWN coupon. A code the host already keeps in his shop (his own discount, his own
	 * product binding, no WI meta) was re-written into a token coupon — it then stopped
	 * working for every other customer of his, and the answer still said "Code created". Such
	 * a coupon is now left EXACTLY as it is (no save() at all) and the answer says so, naming
	 * the way forward: use a different code, or confirm the takeover explicitly
	 * (payload key 'takeover' = true, the host saying "yes, WI may use that coupon").
	 *
	 * A window END is required (#woo-cta-window): without it the code would be valid for as
	 * long as the token (30 days), which is exactly what this voucher promises not to be.
	 * The answer then carries error 'missing_window_end' and no coupon is created.
	 *
	 * #FUND-KLON (2026-09-28): a coupon that carries OUR markers but belongs to ANOTHER campaign
	 * (a clone handing over the parent's code) is refused as 'code_foreign_campaign' — the takeover
	 * switch does not open it, because taking it over would rob the OTHER webinar of its voucher.
	 * 'owner_campaign' names the campaign it belongs to ('owner_campaign' 0 = a coupon of the host's
	 * own, the case the takeover switch is for).
	 *
	 * @param array $payload {campaign_id, code, amount, type, product_ids, expires_ts, …}.
	 *                      Additive: 'takeover' (bool) = the host confirmed that an existing
	 *                      coupon of the SAME code may be taken over and configured by WI.
	 * #FUND1-Doppelrabatt (2026-09-28): the answer also carries how many vouchers this campaign
	 * holds in this shop after the write ('campaign_voucher_count' + the codes), so the far side
	 * can tell the host when a second one exists — the state that used to let two vouchers take
	 * the discount twice, invisibly.
	 *
	 * @return array{ok:bool,coupon_id:int,code:string,created:bool,error:string,existing:int,owner_campaign:int,campaign_voucher_count:int,campaign_voucher_codes:string[]}
	 */
	function wi_woo_cta_coupon_handle_create_coupon( $payload ) {
		$out = array(
			'ok'        => false,
			'coupon_id' => 0,
			'code'      => '',
			'created'   => false,
			'error'     => '',
			// Id of a coupon that was found but NOT taken over (#FUND1) — 0 otherwise. The far
			// side must be able to tell "nothing existed" from "yours was left alone".
			'existing'  => 0,
			// #FUND-KLON (2026-09-28): the campaign an existing coupon belongs to, as this side
			// read it ('_wi_campaign_id'). 0 = the coupon carries no campaign (it is the host's
			// own). The far side uses it to decide between "reuse it" and "create a new code".
			'owner_campaign' => 0,
			// #FUND1-Doppelrabatt (2026-09-28): how many vouchers THIS shop holds for this campaign
			// when the answer is written — filled after a successful save. The far side turns
			// "more than one" into one honest sentence for the host instead of letting a second
			// voucher sit in the shop unnoticed. 0 = not measured (nothing was saved).
			'campaign_voucher_count' => 0,
			'campaign_voucher_codes' => array(),
		);
		$payload = is_array( $payload ) ? $payload : array();
		// The explicit "you may take my existing coupon over" — a switch, read strictly, so
		// "no"/"off"/"false" can never mean yes here (#FUND2).
		$takeover = wi_woo_cta_coupon_switch_is_on( isset( $payload['takeover'] ) ? $payload['takeover'] : false );

		$code = isset( $payload['code'] ) ? trim( (string) $payload['code'] ) : '';
		$code = (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', $code );
		$out['code'] = $code;
		if ( '' === $code ) {
			$out['error'] = 'missing_code';
			return $out;
		}
		if ( ! wi_woo_cta_coupon_woo_available() ) {
			// The far side has no WooCommerce (or it is not loaded yet). Honest answer, no fatal.
			$out['error'] = 'woocommerce_missing';
			return $out;
		}

		$amount = isset( $payload['amount'] ) ? (float) $payload['amount'] : 0.0;
		if ( $amount < 0 ) {
			$amount = 0.0;
		}
		$type     = ( isset( $payload['type'] ) && 'fixed' === $payload['type'] ) ? 'fixed_cart' : 'percent';
		$products = array();
		if ( ! empty( $payload['product_ids'] ) && is_array( $payload['product_ids'] ) ) {
			foreach ( $payload['product_ids'] as $product_id ) {
				$product_id = absint( (string) $product_id );
				if ( $product_id > 0 ) {
					$products[] = $product_id;
				}
			}
		}
		$campaign_id = isset( $payload['campaign_id'] ) ? absint( (string) $payload['campaign_id'] ) : 0;
		$window_start = isset( $payload['starts_ts'] ) ? (int) $payload['starts_ts'] : 0;
		$window_end   = isset( $payload['expires_ts'] ) ? (int) $payload['expires_ts'] : 0;
		// A handler on the far side may only have the human window (no timestamps): resolve it
		// with the kernel's own converter rather than a second, drifting implementation.
		if ( ( $window_start < 1 || $window_end < 1 ) && ! empty( $payload['window'] ) && class_exists( 'WI_Capability_Kernel' ) && method_exists( 'WI_Capability_Kernel', 'commerce_window_timestamps' ) ) {
			$window_ts = WI_Capability_Kernel::commerce_window_timestamps( $payload['window'] );
			if ( $window_start < 1 && ! empty( $window_ts['start_ts'] ) ) {
				$window_start = (int) $window_ts['start_ts'];
			}
			if ( $window_end < 1 && ! empty( $window_ts['end_ts'] ) ) {
				$window_end = (int) $window_ts['end_ts'];
			}
		}
		if ( $window_end < 1 ) {
			// #woo-cta-window: a coupon without an end would be valid for as long as the token
			// (30 days) — the frame would be closed by our own filter anyway, so the buyer would
			// meet a coupon error. Refuse honestly instead of creating a code that can never
			// work. The far side sees ok:false and keeps the voucher OUT of the CTA URL.
			$out['error'] = 'missing_window_end';
			return $out;
		}

		try {
			$existing_id = wc_get_coupon_id_by_code( $code );
			$is_new      = empty( $existing_id );

			// #FUND1 (2026-09-28): a coupon that already lives in the shop belongs to the host
			// until he says otherwise. Ours is only the one THIS campaign already holds
			// ('_wi_campaign_id' === this campaign AND '_wi_token_required' set) — that is the
			// idempotent re-run of the same preset. Everything else (his own discount, or a
			// coupon of ANOTHER webinar) is never re-configured silently: no save() runs at all,
			// and the answer carries the honest reason plus the way forward. Before this, the
			// host's coupon was rewritten into a token coupon and stopped working for every
			// other customer of his — while the message said "Code created".
			//
			// #FUND-KLON (2026-09-28): a voucher of ANOTHER webinar is a separate case, and the
			// takeover switch does NOT open it. A clone inherits the parent's preset, so its code
			// arrives here as if it were the clone's own — written over, the PARENT would lose its
			// voucher, and every buyer of the parent's webinar would meet a coupon that suddenly
			// belongs elsewhere. Such a coupon is therefore refused with its owner named
			// ('code_foreign_campaign' + 'owner_campaign'), so the far side can mint its own code
			// instead. A coupon with NO WI marker stays the host's own coupon, exactly as before:
			// with 'takeover' he may hand it over, without it nothing of his is touched.
			if ( ! $is_new ) {
				$owner        = new WC_Coupon( (int) $existing_id );
				$owner_camp   = (string) $owner->get_meta( '_wi_campaign_id' );
				$owner_token  = (string) $owner->get_meta( '_wi_token_required' );
				$is_our_own   = ( $campaign_id > 0 && '1' === $owner_token && (int) $owner_camp === $campaign_id );
				$is_wi_coupon = ( '' !== trim( $owner_camp ) || '1' === $owner_token );
				if ( $is_wi_coupon && ! $is_our_own ) {
					$out['existing']       = (int) $existing_id;
					$out['owner_campaign'] = absint( $owner_camp );
					$out['error']          = 'code_foreign_campaign';
					return $out;
				}
				if ( ! $is_our_own && ! $takeover ) {
					$out['existing'] = (int) $existing_id;
					$out['error']    = 'code_not_ours';
					return $out;
				}
			}

			$coupon      = $is_new ? new WC_Coupon() : new WC_Coupon( (int) $existing_id );
			if ( $is_new ) {
				$coupon->set_code( $code );
			}
			$coupon->set_discount_type( $type );
			$coupon->set_amount( $amount );
			// An empty list means "any product in the cart" — that is the shop-wide default
			// and exactly what mode 'all' without a pick means.
			if ( method_exists( $coupon, 'set_product_ids' ) ) {
				$coupon->set_product_ids( $products );
			}
			if ( method_exists( $coupon, 'set_description' ) ) {
				$coupon->set_description(
					$campaign_id > 0
						? sprintf(
							/* translators: %d: campaign id */
							__( 'WebinarIgnition voucher for campaign %d — valid only inside the webinar.', 'webinar-ignition' ),
							$campaign_id
						)
						: __( 'WebinarIgnition webinar voucher — valid only inside the webinar.', 'webinar-ignition' )
				);
			}
			$coupon->update_meta_data( '_wi_campaign_id', (string) $campaign_id );
			$coupon->update_meta_data( '_wi_token_required', '1' );
			$coupon->update_meta_data( '_wi_window_start', (string) max( 0, $window_start ) );
			$coupon->update_meta_data( '_wi_window_end', (string) max( 0, $window_end ) );
			$coupon->save();
			$out['coupon_id'] = (int) $coupon->get_id();
			$out['ok']        = $out['coupon_id'] > 0;
			$out['created']   = $out['ok'] && $is_new;
			if ( ! $out['ok'] ) {
				$out['error'] = 'save_failed';
			} else {
				// #FUND1-Doppelrabatt: "how many vouchers does this campaign hold in THIS shop
				// now?" — read freshly, because a coupon was just written in this very request.
				// The far side names the count to the host: renaming a code (or switching
				// "one code for all" → "one code per product") leaves the old coupon in the shop
				// on purpose ("never delete"), so two of them are normal — and the buyer must
				// never see the discount of both.
				$wi_campaign_vouchers = wi_woo_cta_coupon_campaign_vouchers( $campaign_id, true );
				$wi_campaign_codes    = array();
				foreach ( $wi_campaign_vouchers as $wi_one_voucher ) {
					$wi_campaign_codes[] = (string) $wi_one_voucher['code'];
				}
				$out['campaign_voucher_count'] = count( $wi_campaign_codes );
				$out['campaign_voucher_codes'] = $wi_campaign_codes;
			}
		} catch ( Throwable $e ) {
			// WooCommerce can throw on a malformed value (e.g. a non-numeric amount on an old
			// build). The bridge answer must stay an array either way.
			$out['ok']    = false;
			$out['error'] = 'exception';
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_bridge_dispatch' ) ) {
	/**
	 * Dispatch adapter for Strang A's inbound request.
	 *
	 * A's wi_bridge_rest_in() decides `handled` from has_action( 'wi_bridge_receive_<action>' )
	 * AND a non-null return value, so this MUST stay registered on that exact tag and MUST
	 * return the result. That part is fixed; only the ARGUMENT ORDER is not the same in both
	 * places, so this adapter accepts either:
	 *
	 *   A's shipped code (inc/wi-bridge.php, wi_bridge_rest_in):
	 *       apply_filters( 'wi_bridge_receive_create_coupon', null, $data, $request )
	 *       → first = null, second = payload
	 *   Contract §3 (canonical hook table):
	 *       ($payload, $result)
	 *       → first = payload
	 *
	 * The payload is recognised by its own contract keys, never by position — a future
	 * re-order therefore cannot silently turn a coupon request into "nothing happened".
	 *
	 * @param mixed           $first  null (A) or the payload (contract table).
	 * @param mixed           $second Payload (A) or the result (contract table).
	 * @param WP_REST_Request $third  Request (A); unused here.
	 * @return array
	 */
	function wi_woo_cta_coupon_bridge_dispatch( $first = null, $second = null, $third = null ) {
		unset( $third );
		$payload = array();
		if ( is_array( $second ) && ( isset( $second['code'] ) || isset( $second['campaign_id'] ) ) ) {
			$payload = $second;
		} elseif ( is_array( $first ) && ( isset( $first['code'] ) || isset( $first['campaign_id'] ) ) ) {
			$payload = $first;
		}
		return wi_woo_cta_coupon_handle_create_coupon( $payload );
	}
}

// A's real dispatch tag (see the file header). has_action() on this tag is what turns
// "handled": true in the shop's answer — so this must stay a registered filter.
add_filter( 'wi_bridge_receive_create_coupon', 'wi_woo_cta_coupon_bridge_dispatch', 10, 3 );

// ───────────────────────────────────────────────────────────────────────────────
// S — the validity rule: token present AND the webinar window is open
// ───────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_woo_cta_coupon_read_token' ) ) {
	/**
	 * The shop's 'wi_at' token, wherever the shop side (or the request itself) left it.
	 *
	 * Order: WooCommerce session → cart items → the current request. Each of the three is
	 * how the CTA can arrive: the iframe loads with ?wi_at=…, A's shop file stores it in the
	 * session, and item data survives a cart built before the session was written.
	 *
	 * A stores it as an ARRAY ({c,l,x,raw}) under wi_bridge_shop_session_key(); a plain
	 * string token is accepted just as well. A name that comes from A's own function is
	 * fetched from there — never re-typed here.
	 *
	 * @return string Raw token, '' when there is none.
	 */
	function wi_woo_cta_coupon_read_token() {
		$raw = '';

		if ( function_exists( 'WC' ) ) {
			$woo = WC();
			if ( is_object( $woo ) && ! empty( $woo->session ) && is_object( $woo->session ) && is_callable( array( $woo->session, 'get' ) ) ) {
				$keys = array( 'wi_at' );
				if ( function_exists( 'wi_bridge_shop_session_key' ) ) {
					$keys[] = (string) wi_bridge_shop_session_key();
				}
				/**
				 * Filter the WooCommerce session keys the token may live under.
				 *
				 * @param string[] $keys Session keys.
				 */
				$keys = array_values( array_unique( array_filter( (array) apply_filters( 'wi_woo_cta_coupon_session_keys', $keys ) ) ) );
				foreach ( $keys as $key ) {
					$value = $woo->session->get( (string) $key );
					if ( is_string( $value ) && '' !== trim( $value ) ) {
						$raw = trim( $value );
						break;
					}
					// A's shape: {c,l,x,raw} — 'raw' is the signed token, re-verified below.
					if ( is_array( $value ) && ! empty( $value['raw'] ) && is_string( $value['raw'] ) ) {
						$raw = trim( $value['raw'] );
						break;
					}
				}
			}
			if ( '' === $raw && is_object( $woo ) && ! empty( $woo->cart ) && is_object( $woo->cart ) && method_exists( $woo->cart, 'get_cart' ) ) {
				$cart = $woo->cart->get_cart();
				if ( is_array( $cart ) ) {
					foreach ( $cart as $item ) {
						if ( ! is_array( $item ) ) {
							break;
						}
						foreach ( array( 'wi_at', '_wi_at', 'wi_at_raw' ) as $key ) {
							if ( ! empty( $item[ $key ] ) && is_string( $item[ $key ] ) ) {
								$raw = trim( $item[ $key ] );
								break 2;
							}
						}
					}
				}
			}
		}

		if ( '' === $raw && isset( $_GET['wi_at'] ) ) {
			$raw = sanitize_text_field( wp_unslash( (string) $_GET['wi_at'] ) );
		}

		/**
		 * Filter the raw token read for a coupon check.
		 *
		 * @param string $raw Raw token.
		 */
		return trim( (string) apply_filters( 'wi_woo_cta_coupon_token_raw', $raw ) );
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_window_is_open' ) ) {
	/**
	 * Is the webinar window open RIGHT NOW? Compared on the minute, as the plan asks, and
	 * independent of Woo's own date field (which is never touched by this file).
	 *
	 * #woo-cta-window: a missing window is NOT "everything open". This coupon is held by the
	 * webinar's clock, and the token alone lasts as long as it lasts (30 days) — a code
	 * without an end would silently be a month-long price. An end is therefore required;
	 * a missing end (or a coupon with no window at all) counts as CLOSED. The host's own
	 * window wins; when he set none, the kernel fills in the campaign's live run before the
	 * code is ever created here.
	 *
	 * A start is optional: without one the price simply holds from the beginning of the
	 * window, and the end still bounds it.
	 *
	 * @param WC_Coupon|object $coupon Coupon.
	 * @return bool
	 */
	function wi_woo_cta_coupon_window_is_open( $coupon ) {
		if ( ! is_object( $coupon ) || ! method_exists( $coupon, 'get_meta' ) ) {
			return true;
		}
		$start = (int) $coupon->get_meta( '_wi_window_start' );
		$end   = (int) $coupon->get_meta( '_wi_window_end' );
		if ( $end < 1 ) {
			return false;
		}
		$now_minute = (int) floor( time() / 60 );
		if ( $start > 0 && $now_minute < (int) floor( $start / 60 ) ) {
			return false;
		}
		if ( $now_minute > (int) floor( $end / 60 ) ) {
			return false;
		}
		return true;
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_window_rejection_mark' ) ) {
	/**
	 * §9b (2026-10-01, Tobias) — merken, dass DIESER Gutschein ALLEIN am Zeitfenster gescheitert
	 * ist, damit die Kasse den echten Grund nennen kann ("This coupon is only valid during the
	 * webinar window.") statt Woos generischer Zeile.
	 *
	 * Warum ein Merker und nicht einfach "Fenster zu?" in der Fehlermeldung: nur der
	 * Gultigkeits-Filter kennt den Unterschied zwischen "nur das Fenster" und "Woo hat schon aus
	 * einem anderen Grund abgelehnt". Er setzt den Merker deshalb nur, wenn er mit `$valid = true`
	 * ankommt (dann hat keine andere Regel vorher abgelehnt) UND sein eigenes Fenster zu ist.
	 *
	 * Ein Aufruf prueft immer nur EINEN Gutschein — WooCommerce entscheidet Gutschein fuer
	 * Gutschein. Der Merker haelt darum einen Platz PRO Gutschein (nicht nur einen einzigen),
	 * damit ein zweiter Gutschein im selben Warenkorb die Aussage des ersten nicht ueberschreibt.
	 * Er wird bei jedem Gultigkeits-Aufruf neu gesetzt oder geloescht.
	 *
	 * @param WC_Coupon|object|mixed $coupon Gutschein, auf den sich der Merker bezieht.
	 * @param bool|null              $mark   true = setzen (nur wenn $coupon bestimmbar ist),
	 *                                       false = loeschen, null = lesen.
	 * @return bool True, wenn GENAU dieser Gutschein als Fenster-Ablehnung gemerkt ist.
	 */
	function wi_woo_cta_coupon_window_rejection_mark( $coupon = null, $mark = null ) {
		static $marked = array();
		$key = '';
		if ( is_object( $coupon ) ) {
			$key = method_exists( $coupon, 'get_code' ) ? (string) $coupon->get_code() : '';
			if ( '' === $key && method_exists( $coupon, 'get_id' ) ) {
				$key = (string) $coupon->get_id();
			}
			$key = '' !== $key ? strtolower( $key ) : '';
		}
		if ( null !== $mark && '' !== $key ) {
			if ( $mark ) {
				$marked[ $key ] = true;
			} else {
				unset( $marked[ $key ] );
			}
		}
		return ( '' !== $key ) && ! empty( $marked[ $key ] );
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_filter_is_valid' ) ) {
	/**
	 * WooCommerce coupon gate: a WI webinar voucher is only valid for someone who carries a
	 * valid webinar token AND is inside the webinar window.
	 *
	 * A coupon that this site did not create (no '_wi_campaign_id' meta) is handed back
	 * untouched — ordinary shop coupons keep behaving exactly as before.
	 *
	 * #FUND1-Doppelrabatt (2026-09-28): this gate also enforces "at most ONE voucher of this
	 * campaign per product". Our own one-click pass applies exactly one anyway; this covers the
	 * second way in — a code typed into the cart/checkout by hand (or a URL-coupon extension that
	 * applied it) while another voucher of the same campaign is already in the cart, which used to
	 * stack two 50 % codes into 75 %. The customer's OWN coupon is untouched: only coupons of the
	 * SAME campaign are looked at.
	 *
	 * @param bool                   $valid    WooCommerce's own verdict.
	 * @param WC_Coupon|object|mixed $coupon   Coupon under test.
	 * @param mixed                  $discount Unused (WooCommerce passes it).
	 * @return bool
	 */
	function wi_woo_cta_coupon_filter_is_valid( $valid, $coupon, $discount = null ) {
		unset( $discount );
		if ( ! is_object( $coupon ) || ! method_exists( $coupon, 'get_meta' ) ) {
			return $valid;
		}
		$campaign_raw = (string) $coupon->get_meta( '_wi_campaign_id' );
		$token_needed = (string) $coupon->get_meta( '_wi_token_required' );
		// A coupon without ANY of our markers is an ordinary shop coupon (or one the host made
		// himself) — never our business, handed back exactly as WooCommerce judged it.
		if ( '' === $campaign_raw && '1' !== $token_needed ) {
			return $valid;
		}
		$campaign_id = (int) $campaign_raw;

		if ( ! wi_woo_cta_coupon_window_is_open( $coupon ) ) {
			// §9b (2026-10-01, Tobias): remember WHY, so the checkout can name the real reason.
			// Only mark it when nothing else had already refused the coupon: Woo's own rules run
			// before this filter and arrive here as `$valid = false` — then the window is NOT the
			// only reason, and the generic message must stay untouched.
			if ( function_exists( 'wi_woo_cta_coupon_window_rejection_mark' ) ) {
				wi_woo_cta_coupon_window_rejection_mark( $coupon, (bool) $valid );
			}
			return false;
		}
		// Window is open: this coupon is not refused for the window — drop any stale mark.
		if ( function_exists( 'wi_woo_cta_coupon_window_rejection_mark' ) ) {
			wi_woo_cta_coupon_window_rejection_mark( $coupon, false );
		}

		if ( '1' !== $token_needed ) {
			return $valid;
		}
		if ( ! function_exists( 'wi_bridge_token_verify' ) ) {
			// Strang A's verifier is not on this site: the window above still holds, but the
			// token cannot be judged. Degrade to "window only" instead of blocking every
			// buyer — a missing helper must not make the shop unusable.
			return $valid;
		}
		$raw = wi_woo_cta_coupon_read_token();
		if ( '' === $raw ) {
			return false; // no token at all: the buyer is not in a webinar.
		}
		$token = wi_bridge_token_verify( $raw );
		if ( ! is_array( $token ) ) {
			return false;
		}
		if ( $campaign_id > 0 ) {
			if ( ! isset( $token['c'] ) || (int) $token['c'] !== $campaign_id ) {
				return false; // a token for ANOTHER webinar never discounts this one's price.
			}
		} elseif ( ! isset( $token['c'] ) || (int) $token['c'] < 1 ) {
			// No campaign on the coupon (a bridge that did not carry one): require a token that
			// at least belongs to a real webinar of this host — refusing outright would leave
			// the host with a code nobody can ever use.
			return false;
		}
		if ( isset( $token['x'] ) && (int) $token['x'] > 0 && (int) $token['x'] < time() ) {
			return false;
		}
		if ( ! wi_woo_cta_coupon_is_first_voucher_in_cart( $coupon, $campaign_id ) ) {
			return false; // a second voucher of this campaign on the same product: no.
		}
		return $valid;
	}
}

add_filter( 'woocommerce_coupon_is_valid', 'wi_woo_cta_coupon_filter_is_valid', 10, 3 );

// ───────────────────────────────────────────────────────────────────────────────
// S — the one-click path: WI puts the voucher into the cart itself
// ───────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_woo_cta_coupon_campaign_vouchers' ) ) {
	/**
	 * Every webinar voucher THIS shop holds for one campaign — NEWEST FIRST.
	 *
	 * The CTA URL carries the host's shop as `alg_apply_coupon=<code>` — a parameter only the
	 * shop's own URL-coupon extension ever reads. Without that extension nothing put the code
	 * into the cart, so the buyer paid full price while the console said the voucher existed
	 * (measured 2026-09-28 on the Cloudways staging: subtotal 100, discount 0, total 100).
	 * The code is looked up HERE instead, from what the shop really holds: every coupon that
	 * carries this campaign's marker (`_wi_campaign_id`) AND requires the token
	 * (`_wi_token_required`). That covers both preset modes — one code for the whole shop
	 * ('all') and one code per product ('per_product') — and it is the same marker
	 * wi_woo_cta_coupon_filter_is_valid() gates, so "which coupon belongs to this webinar?"
	 * has exactly one answer.
	 *
	 * #FUND1-Doppelrabatt (2026-09-28): a campaign can hold MORE than one such coupon, and that
	 * is normal — renaming the code (or switching "one code for all" → "one code per product")
	 * creates a new one while the old one stays in the shop on purpose ("never delete"). They are
	 * therefore listed here NEWEST FIRST (orderby date DESC), because the newest one is the code
	 * this campaign currently means: the caller applies exactly ONE and names the state to the host.
	 *
	 * Cached per request (this runs on a front-end request, never in a loop). $refresh = true after
	 * a coupon of this campaign was just created/updated in THIS request.
	 *
	 * @param int  $campaign_id Campaign id from the verified token.
	 * @param bool $refresh     True = read the shop again instead of using this request's cache.
	 * @return array<int,array{id:int,code:string,created:int}> Newest first; empty when the shop holds none.
	 */
	function wi_woo_cta_coupon_campaign_vouchers( $campaign_id, $refresh = false ) {
		static $cache = array();
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return array();
		}
		if ( ! $refresh && isset( $cache[ $campaign_id ] ) ) {
			return $cache[ $campaign_id ];
		}
		$cache[ $campaign_id ] = array();
		if ( ! function_exists( 'get_posts' ) || ! post_type_exists( 'shop_coupon' ) ) {
			return $cache[ $campaign_id ];
		}

		$ids = get_posts(
			array(
				'post_type'        => 'shop_coupon',
				'post_status'      => 'publish',
				'fields'           => 'ids',
				'posts_per_page'   => 50,
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'orderby'          => 'date',
				'order'            => 'DESC',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one lookup per request, and only while a verified token is present.
				'meta_query'       => array(
					array(
						'key'   => '_wi_campaign_id',
						'value' => (string) $campaign_id,
					),
					array(
						'key'   => '_wi_token_required',
						'value' => '1',
					),
				),
			)
		);
		if ( ! is_array( $ids ) ) {
			return $cache[ $campaign_id ];
		}

		$vouchers = array();
		$seen     = array();
		foreach ( $ids as $coupon_id ) {
			$coupon_id = absint( $coupon_id );
			if ( $coupon_id < 1 ) {
				continue;
			}
			$code = '';
			try {
				$code = function_exists( 'wc_get_coupon_code_by_id' )
					? (string) wc_get_coupon_code_by_id( $coupon_id )
					: '';
				if ( '' === trim( $code ) ) {
					$coupon = new WC_Coupon( $coupon_id );
					$code   = (string) $coupon->get_code();
				}
			} catch ( Throwable $e ) {
				// A coupon the shop cannot read is not a reason to take a buyer down.
				continue;
			}
			$code = trim( $code );
			$key  = strtolower( $code );
			if ( '' === $code || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$created      = (string) get_post_field( 'post_date_gmt', $coupon_id );
			$vouchers[]   = array(
				'id'      => $coupon_id,
				'code'    => $code,
				'created' => (int) strtotime( '' !== $created ? $created . ' UTC' : 'now' ),
			);
		}
		$cache[ $campaign_id ] = $vouchers;
		return $vouchers;
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_campaign_codes' ) ) {
	/**
	 * The webinar voucher codes THIS shop holds for one campaign (newest first).
	 *
	 * The reader every surface uses to answer "which vouchers does this campaign have in the
	 * shop?". It lists ALL of them on purpose: the honest hint to the host needs to see two, and
	 * the applying pass below picks exactly ONE of them (#FUND1-Doppelrabatt).
	 *
	 * @param int $campaign_id Campaign id from the verified token.
	 * @return string[] Coupon codes, newest first; empty when the shop holds none for that campaign.
	 */
	function wi_woo_cta_coupon_campaign_codes( $campaign_id ) {
		$codes = array();
		foreach ( wi_woo_cta_coupon_campaign_vouchers( $campaign_id ) as $one ) {
			$codes[] = (string) $one['code'];
		}
		return $codes;
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_requested_code' ) ) {
	/**
	 * The voucher code the CTA ITSELF names: `alg_apply_coupon=<code>` in the buyer's URL.
	 *
	 * This is the code the host put into the offer the participant clicked, so when a campaign
	 * holds several vouchers (#FUND1-Doppelrabatt) it wins over "just take the newest one".
	 *
	 * @return string Code as the URL carries it; '' when the URL names none.
	 */
	function wi_woo_cta_coupon_requested_code() {
		$raw = '';
		if ( isset( $_GET['alg_apply_coupon'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a public shop URL parameter, only compared against the shop's own vouchers.
			$raw = sanitize_text_field( wp_unslash( (string) $_GET['alg_apply_coupon'] ) );
		}
		$raw = trim( $raw );
		if ( '' !== $raw && function_exists( 'wc_format_coupon_code' ) ) {
			$raw = trim( (string) wc_format_coupon_code( $raw ) );
		}
		/**
		 * Filter the voucher code the current request names.
		 *
		 * @param string $raw Code from the URL ('alg_apply_coupon'), '' when it names none.
		 */
		return trim( (string) apply_filters( 'wi_woo_cta_coupon_requested_code', $raw ) );
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_pick_for_campaign' ) ) {
	/**
	 * The ONE voucher of this campaign that may be applied to the current cart.
	 *
	 * #FUND1-Doppelrabatt (2026-09-28): every voucher of a campaign used to be applied, one after
	 * the other — and WooCommerce combines coupons (`individual_use` is off by default). Two
	 * 50 % codes therefore took 75 % off, two 100 % codes made the order free, and because the
	 * success banner of OUR OWN application is muted the host never saw it. The rule is now:
	 * exactly one voucher, and it is the one the CTA names — only a request that names none falls
	 * back to the NEWEST voucher of the campaign.
	 *
	 * `individual_use` is deliberately NOT set on these coupons: it would also kill the customer's
	 * OWN coupon (points, a welcome code) that has nothing to do with the webinar.
	 *
	 * @param int $campaign_id Campaign id from the verified token.
	 * @return array{id:int,code:string,source:string} source: 'named' | 'newest' | 'none'.
	 */
	function wi_woo_cta_coupon_pick_for_campaign( $campaign_id ) {
		$out         = array(
			'id'     => 0,
			'code'   => '',
			'source' => 'none',
		);
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return $out;
		}
		$vouchers = wi_woo_cta_coupon_campaign_vouchers( $campaign_id );
		if ( empty( $vouchers ) ) {
			return $out;
		}
		$named = wi_woo_cta_coupon_requested_code();
		if ( '' !== $named ) {
			foreach ( $vouchers as $one ) {
				if ( 0 === strcasecmp( (string) $one['code'], $named ) ) {
					$out['id']     = (int) $one['id'];
					$out['code']   = (string) $one['code'];
					$out['source'] = 'named';
					return $out;
				}
			}
		}
		$newest        = $vouchers[0];
		$out['id']     = (int) $newest['id'];
		$out['code']   = (string) $newest['code'];
		$out['source'] = 'newest';
		return $out;
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_product_sets_overlap' ) ) {
	/**
	 * Do two voucher product sets cover the same product?
	 *
	 * An EMPTY list means "any product in the cart" — WooCommerce's own default and exactly what
	 * preset mode 'all' without a pick means. It therefore overlaps with everything: two
	 * shop-wide vouchers of one campaign can never both be applied (#FUND1-Doppelrabatt).
	 *
	 * @param int[]|mixed $a Product ids of one voucher.
	 * @param int[]|mixed $b Product ids of the other voucher.
	 * @return bool
	 */
	function wi_woo_cta_coupon_product_sets_overlap( $a, $b ) {
		$a = array_values( array_filter( array_map( 'absint', (array) $a ) ) );
		$b = array_values( array_filter( array_map( 'absint', (array) $b ) ) );
		if ( empty( $a ) || empty( $b ) ) {
			return true;
		}
		return ! empty( array_intersect( $a, $b ) );
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_applied_campaign_vouchers' ) ) {
	/**
	 * The vouchers of THIS campaign that are already in the cart right now.
	 *
	 * One reader for the two places that ask "is a webinar voucher already in this cart?":
	 * the applying pass (never put a second one in) and the validity gate
	 * (wi_woo_cta_coupon_is_first_voucher_in_cart(), which refuses a manually added second one).
	 *
	 * Only coupons carrying THIS campaign's marker (`_wi_campaign_id`) are returned — an ordinary
	 * shop coupon of the host's, or the customer's own, is never part of this question.
	 *
	 * @param int $campaign_id Campaign id from the verified token.
	 * @return array<int,array{code:string,product_ids:int[]}>
	 */
	function wi_woo_cta_coupon_applied_campaign_vouchers( $campaign_id ) {
		$out         = array();
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || ! function_exists( 'WC' ) || ! class_exists( 'WC_Coupon' ) ) {
			return $out;
		}
		$wc = WC();
		if ( ! is_object( $wc ) || empty( $wc->cart ) || ! is_object( $wc->cart ) || ! method_exists( $wc->cart, 'get_applied_coupons' ) ) {
			return $out;
		}
		$codes = $wc->cart->get_applied_coupons();
		if ( ! is_array( $codes ) ) {
			return $out;
		}
		foreach ( $codes as $code ) {
			$code = trim( (string) $code );
			if ( '' === $code ) {
				continue;
			}
			try {
				$coupon = new WC_Coupon( $code );
			} catch ( Throwable $e ) {
				continue;
			}
			if ( ! $coupon->get_id() ) {
				continue;
			}
			if ( absint( $coupon->get_meta( '_wi_campaign_id' ) ) !== $campaign_id ) {
				continue;
			}
			$out[] = array(
				'code'        => (string) $coupon->get_code(),
				'product_ids' => method_exists( $coupon, 'get_product_ids' ) ? array_map( 'absint', (array) $coupon->get_product_ids() ) : array(),
			);
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_is_first_voucher_in_cart' ) ) {
	/**
	 * May THIS campaign voucher be valid while the cart already holds another one of the same
	 * campaign? Only when it is the one already in the cart, or when the two cover different
	 * products (#FUND1-Doppelrabatt).
	 *
	 * The distinction matters for preset mode 'per_product': there one campaign holds one voucher
	 * PER PRODUCT, and a buyer who clicks the offer of product A and then the offer of product B
	 * must keep both discounts — they never touch the same product. Two vouchers that both cover
	 * (or both cover all of) the same product are refused instead: WooCommerce combines coupons,
	 * so they would take the discount twice on one price.
	 *
	 * "Already in the cart" is exempt on purpose: WooCommerce asks this while it recalculates a
	 * cart that ALREADY holds the coupon, and a refused coupon would be dropped from that cart —
	 * the buyer would lose the discount this whole path exists for.
	 *
	 * @param WC_Coupon|object $coupon      Coupon under test.
	 * @param int              $campaign_id Campaign id from the coupon's own marker.
	 * @return bool
	 */
	function wi_woo_cta_coupon_is_first_voucher_in_cart( $coupon, $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || ! is_object( $coupon ) || ! function_exists( 'WC' ) ) {
			return true;
		}
		$applied = wi_woo_cta_coupon_applied_campaign_vouchers( $campaign_id );
		if ( empty( $applied ) ) {
			return true;
		}
		$mine      = method_exists( $coupon, 'get_code' ) ? trim( (string) $coupon->get_code() ) : '';
		$mine_mark = method_exists( $coupon, 'get_product_ids' ) ? (array) $coupon->get_product_ids() : array();
		foreach ( $applied as $one ) {
			if ( '' !== $mine && 0 === strcasecmp( (string) $one['code'], $mine ) ) {
				return true; // this very voucher is the one in the cart
			}
			if ( wi_woo_cta_coupon_product_sets_overlap( $mine_mark, $one['product_ids'] ) ) {
				return false;
			}
		}
		return true;
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_apply_for_visitor' ) ) {
	/**
	 * Put this campaign's voucher into THIS visitor's cart — the one-click path, without any
	 * helper plugin.
	 *
	 * The token alone decides: no `?wi_at=`, no discount. The token is read through
	 * wi_woo_cta_coupon_read_token() (shop session, cart item, current request — the same
	 * reader the validity gate uses) and verified with the bridge's own verifier before a
	 * single coupon is touched, so a copied or forged link buys nothing.
	 *
	 * The voucher is applied, never forced: before applying, the coupon is checked exactly the
	 * way WooCommerce would check it (campaign, token requirement, open window, product match)
	 * and a refusal is silently skipped — WooCommerce's apply_coupon() would otherwise turn
	 * every refusal into an error notice the buyer reads. Nothing here can ever block a
	 * purchase; a coupon that cannot apply simply does not apply and the buyer pays the normal
	 * price.
	 *
	 * Runs on `wp_loaded` at 30: after WooCommerce read the cart from the session (10) and
	 * after it consumed the URL's own `?add-to-cart=` (20) — so a CTA link works in ONE hop —
	 * and before the page renders (and before the checkout POST is processed on the next
	 * request, which reads the coupon from the session this call persists).
	 *
	 * #FUND1-Doppelrabatt (2026-09-28): exactly ONE voucher of the campaign is applied — the one
	 * the CTA names, else the newest (wi_woo_cta_coupon_pick_for_campaign()). Before, every
	 * voucher of the campaign was applied one after the other and WooCommerce combined them:
	 * two 50 % codes took 75 % off and two 100 % codes made the order free. A campaign voucher
	 * that covers a product another campaign voucher already covers is skipped as well, so
	 * mode 'per_product' keeps its per-product discounts without ever stacking two on one price.
	 *
	 * @return void
	 */
	function wi_woo_cta_coupon_apply_for_visitor() {
		if ( ! wi_woo_cta_coupon_woo_available() || ! function_exists( 'WC' ) || ! function_exists( 'wi_bridge_token_verify' ) ) {
			return;
		}
		$wc = WC();
		if ( ! is_object( $wc ) || empty( $wc->cart ) || ! is_object( $wc->cart ) || ! method_exists( $wc->cart, 'apply_coupon' ) ) {
			return;
		}
		$raw = wi_woo_cta_coupon_read_token();
		if ( '' === $raw ) {
			return; // No token at all: this is a normal shop visit, nothing is discounted.
		}
		$token = wi_bridge_token_verify( $raw );
		if ( ! is_array( $token ) || empty( $token['c'] ) ) {
			return; // A token that does not verify never buys a webinar price.
		}
		if ( isset( $token['x'] ) && (int) $token['x'] > 0 && (int) $token['x'] < time() ) {
			return; // Same expiry the validity gate enforces.
		}
		$campaign_id = absint( $token['c'] );

		// #FUND1-Doppelrabatt: exactly ONE voucher of this campaign goes into the cart — the one
		// the CTA names (`alg_apply_coupon`), else the newest the shop holds for it. Applying them
		// all (what this loop used to do) stacked the discounts: two 50 % codes took 75 % off.
		$pick = wi_woo_cta_coupon_pick_for_campaign( $campaign_id );
		if ( empty( $pick['code'] ) ) {
			return; // The shop holds no voucher for this campaign.
		}
		$code = (string) $pick['code'];

		if ( method_exists( $wc->cart, 'has_discount' ) && $wc->cart->has_discount( $code ) ) {
			return; // Already in the cart — a second pass must not re-apply it.
		}

		// What of this campaign is already in the cart? A voucher that covers a product another
		// campaign voucher already covers is NOT applied: the price would take the discount twice.
		// A per-product voucher for ANOTHER product is fine — that is what mode 'per_product' means.
		$applied_here = wi_woo_cta_coupon_applied_campaign_vouchers( $campaign_id );

		try {
			// #FUND1-Zweifel: creating the coupon object can throw on a malformed row, and this
			// runs on `wp_loaded` — outside any protection that exception would break the whole
			// request. It therefore lives INSIDE the guard.
			$coupon = new WC_Coupon( $code );
			if ( ! $coupon->get_id() ) {
				return;
			}
			// Belt and braces beside the gate below: only THIS campaign's webinar voucher, and
			// only while its window is open. Both are checked again inside is_valid() by
			// wi_woo_cta_coupon_filter_is_valid() — this keeps a closed window from producing a
			// notice at all.
			if ( absint( $coupon->get_meta( '_wi_campaign_id' ) ) !== $campaign_id ) {
				return;
			}
			if ( '1' !== (string) $coupon->get_meta( '_wi_token_required' ) ) {
				return;
			}
			if ( ! wi_woo_cta_coupon_window_is_open( $coupon ) ) {
				return;
			}
			$code_in_cart = method_exists( $coupon, 'get_code' ) ? (string) $coupon->get_code() : $code;
			$code_products = method_exists( $coupon, 'get_product_ids' ) ? (array) $coupon->get_product_ids() : array();
			foreach ( $applied_here as $one_applied ) {
				if ( 0 === strcasecmp( (string) $one_applied['code'], (string) $code_in_cart ) ) {
					return; // This very voucher is in the cart already.
				}
				if ( wi_woo_cta_coupon_product_sets_overlap( $code_products, $one_applied['product_ids'] ) ) {
					return; // Another voucher of this campaign already covers that product.
				}
			}

			// is_valid() first: apply_coupon() itself adds an error notice on every refusal.
			// A coupon that cannot apply is simply not applied.
			if ( ! $coupon->is_valid() ) {
				return;
			}
			// The discount is not an action the participant took: WooCommerce's own
			// "Coupon code applied successfully." banner (which also names the code) has no
			// place in a one-click price. Only OUR message goes — see
			// wi_woo_cta_coupon_restore_notices(): a message another plugin wrote while the
			// coupon was applied (points, currency, a gift) stays where it is, and a refused
			// coupon stays silent instead of turning into a technical error line.
			$wi_notices_before = function_exists( 'wc_get_notices' ) ? wc_get_notices() : null;
			$wi_applied        = null;
			try {
				// Our OWN message never comes into being (see
				// wi_woo_cta_coupon_mute_coupon_notices()): the participant did not click a code.
				wi_woo_cta_coupon_mute_coupon_notices( true );
				$wi_applied = $wc->cart->apply_coupon( $code_in_cart );
			} finally {
				wi_woo_cta_coupon_mute_coupon_notices( false );
				if ( is_array( $wi_notices_before ) ) {
					// Net for a WooCommerce that writes its message somewhere else (or names the
					// code): only messages about OUR code go, every foreign message stays.
					wi_woo_cta_coupon_restore_notices( $wi_notices_before, $code_in_cart );
				}
			}
			if ( ! $wi_applied ) {
				return;
			}
			// apply_coupon() deliberately does NOT recalculate (WooCommerce does that in its
			// own form handler). Calculating here is what persists the coupon into the
			// session, so the order placed on the next request really carries it.
			if ( method_exists( $wc->cart, 'calculate_totals' ) ) {
				$wc->cart->calculate_totals();
			}
		} catch ( Throwable $e ) {
			// Nothing in this path may ever stand between the buyer and a paid order.
			return;
		}
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_mute_coupon_notices' ) ) {
	/**
	 * While OUR voucher is being applied, WooCommerce's own coupon messages are switched off.
	 *
	 * WooCommerce adds "Coupon code applied successfully." from inside `WC_Cart::apply_coupon()`
	 * (`WC_Coupon::add_coupon_message()`, and that text carries NO code — measured in
	 * WooCommerce 11.1.2 on the Cloudways staging: `class-wc-coupon.php:1095`), and a refusal adds
	 * an error. Both are messages about a click the participant never made, so they must not
	 * reach him — but they must also not be removed AFTERWARDS: writing WooCommerce's whole
	 * `wc_notices` state back (what this used to do) also threw away what FOREIGN plugins wrote
	 * on `woocommerce_applied_coupon` (points, currency, a gift). Instead the message is never
	 * built: the two WooCommerce coupon-message filters return '' exactly while this flag is on.
	 * A foreign notice is not produced by those filters and therefore survives untouched.
	 *
	 * @param bool|null $mute True = mute now, false = unmute, null = read the flag.
	 * @return bool
	 */
	function wi_woo_cta_coupon_mute_coupon_notices( $mute = null ) {
		static $on = false;
		if ( null !== $mute ) {
			$on = (bool) $mute;
		}
		return $on;
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_filter_own_message' ) ) {
	/**
	 * WooCommerce's coupon message (success) — '' while OUR voucher is being applied.
	 *
	 * @param string          $msg       Message.
	 * @param int             $msg_code  Message code (unused).
	 * @param WC_Coupon|mixed $coupon    Coupon (unused).
	 * @return string
	 */
	function wi_woo_cta_coupon_filter_own_message( $msg, $msg_code = 0, $coupon = null ) {
		unset( $msg_code, $coupon );
		return wi_woo_cta_coupon_mute_coupon_notices() ? '' : (string) $msg;
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_filter_own_error' ) ) {
	/**
	 * WooCommerce's coupon error — '' while OUR voucher is being applied (a refusal stays silent:
	 * the buyer simply pays the normal price instead of reading a technical line).
	 *
	 * §9 (Tobias 2026-09-29): the silence was limited to the one moment THIS file applied the
	 * voucher. Measured on the demo shop: a CTA link carries the code in `alg_apply_coupon`, the
	 * shop's own URL-coupon helper puts it into the cart, and the voucher is refused by our gate
	 * (window not open yet / no token) — the buyer then reads "Coupon is not valid." **twice**,
	 * because two mechanisms try to apply the same code in one request (WC_Coupon::is_valid() →
	 * WC_Discounts::is_coupon_valid() → this filter, with a notice per apply_coupon() call).
	 * A message about a click the participant never made has no place in a one-click price, no
	 * matter WHO tried to apply it — so OUR own webinar voucher stays silent whenever it is
	 * refused. A coupon without our markers is an ordinary shop coupon (or one the host made
	 * himself): its message is handed back exactly as WooCommerce wrote it.
	 *
	 * §9b (Tobias 2026-10-01): ONE exception. When the code is refused ALONE by the webinar
	 * window (before start, after end, or no window at all), the buyer is told the real reason
	 * instead of a generic line. The mark that says so is set by
	 * wi_woo_cta_coupon_filter_is_valid(); it is only set when no other rule had already refused
	 * the coupon, so a coupon that fails WooCommerce's own rules keeps WooCommerce's own message.
	 * The one-click path is unaffected: it never reaches a notice with a closed window (it returns
	 * before applying), and while our own apply runs, the mute flag above wins anyway.
	 *
	 * §9c (2026-10-01, Prüfer-Fund): the §9b line is said at most ONCE per request and coupon.
	 * Two mechanisms may try the SAME code in one request (the shop's URL-coupon helper and a
	 * second path), and WooCommerce adds one notice per refused apply — the buyer would have read
	 * the same sentence twice, the very duplication §9 set out to kill. The second refusal falls
	 * back to the long-proven silence for our own voucher (§9); it cannot add an empty notice,
	 * the mute flag above already relies on the same `return ''`. The memo is per request (a PHP
	 * `static`), so a later page load tells the reason again.
	 *
	 * @param string          $err      Error message.
	 * @param int             $err_code Error code (unused).
	 * @param WC_Coupon|mixed $coupon   Coupon under test (§9b reads its meta).
	 * @return string
	 */
	function wi_woo_cta_coupon_filter_own_error( $err, $err_code = 0, $coupon = null ) {
		unset( $err_code );
		if ( wi_woo_cta_coupon_mute_coupon_notices() ) {
			return '';
		}
		if ( is_object( $coupon ) && method_exists( $coupon, 'get_meta' ) ) {
			$campaign_raw = (string) $coupon->get_meta( '_wi_campaign_id' );
			$token_needed = (string) $coupon->get_meta( '_wi_token_required' );
			if ( '' !== $campaign_raw || '1' === $token_needed ) {
				if ( function_exists( 'wi_woo_cta_coupon_window_rejection_mark' ) && wi_woo_cta_coupon_window_rejection_mark( $coupon ) ) {
					// §9b: the ONLY reason is the webinar window — say so, but only the first time.
					$wi_told_key = '';
					if ( method_exists( $coupon, 'get_code' ) ) {
						$wi_told_key = strtolower( trim( (string) $coupon->get_code() ) );
					}
					if ( '' === $wi_told_key && method_exists( $coupon, 'get_id' ) ) {
						$wi_told_key = (string) $coupon->get_id();
					}
					if ( '' !== $wi_told_key ) {
						static $wi_window_reason_told = array(); // §9c: one sentence per request and coupon.
						if ( ! empty( $wi_window_reason_told[ $wi_told_key ] ) ) {
							return ''; // §9 silence for our own voucher.
						}
						$wi_window_reason_told[ $wi_told_key ] = true;
					}
					return __( 'This coupon is only valid during the webinar window.', 'webinar-ignition' );
				}
				return ''; // Our own webinar voucher: any other refusal is not the buyer's business.
			}
		}
		return (string) $err;
	}
}

add_filter( 'woocommerce_coupon_message', 'wi_woo_cta_coupon_filter_own_message', 10, 3 );
add_filter( 'woocommerce_coupon_error', 'wi_woo_cta_coupon_filter_own_error', 10, 3 );

if ( ! function_exists( 'wi_woo_cta_coupon_notice_text' ) ) {
	/**
	 * One WooCommerce notice as plain text, whether this WooCommerce stores notices as strings
	 * (old) or as `array( 'notice' => …, 'data' => … )` (3.9+).
	 *
	 * @param mixed $notice One notice row.
	 * @return string
	 */
	function wi_woo_cta_coupon_notice_text( $notice ) {
		if ( is_array( $notice ) ) {
			$notice = isset( $notice['notice'] ) ? $notice['notice'] : '';
		}
		return (string) wp_strip_all_tags( (string) $notice );
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_notice_in_list' ) ) {
	/**
	 * Is this exact notice row already in the list? (Used to never duplicate a foreign message.)
	 *
	 * @param mixed $notice One notice row.
	 * @param array $list   Notice rows of the state to compare against.
	 * @return bool
	 */
	function wi_woo_cta_coupon_notice_in_list( $notice, $list ) {
		foreach ( (array) $list as $one ) {
			if ( is_array( $one ) || is_array( $notice ) ) {
				if ( (array) $one === (array) $notice ) {
					return true;
				}
				continue;
			}
			if ( (string) $one === (string) $notice ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_restore_notices' ) ) {
	/**
	 * Put WooCommerce's notices back to the state they had BEFORE our voucher was applied — and
	 * keep every message that was added in the meantime (#FUND1-Zweifel, 2026-09-28).
	 *
	 * The previous version wrote the WHOLE `wc_notices` key back to the old state. That silenced
	 * our own "Coupon code applied successfully." (intended, the participant did not click
	 * anything) — but it also threw away every message a FOREIGN plugin wrote on
	 * `woocommerce_applied_coupon` (loyalty points, currency notice, a free gift), permanently,
	 * for the rest of the request. Now exactly the messages that name OUR code are dropped; every
	 * other new message is kept, and a message that was already there is never duplicated.
	 *
	 * Since WooCommerce's own banner carries no code (11.1.2: "Coupon code applied successfully."),
	 * the primary switch is wi_woo_cta_coupon_mute_coupon_notices() — this function is only the net
	 * for a build whose message is written outside those filters or names the code.
	 *
	 * @param array  $before Notice state before `apply_coupon()` (type => rows).
	 * @param string $code   The voucher code that was applied.
	 * @return void
	 */
	function wi_woo_cta_coupon_restore_notices( $before, $code ) {
		if ( ! is_array( $before ) || ! function_exists( 'wc_get_notices' ) || ! function_exists( 'wc_set_notices' ) ) {
			return; // Without the setter the old state cannot be restored — never invent one.
		}
		$after = wc_get_notices();
		if ( ! is_array( $after ) ) {
			return;
		}
		$code = trim( (string) $code );
		$kept = $before;
		foreach ( $after as $type => $rows ) {
			if ( ! is_array( $rows ) ) {
				continue;
			}
			foreach ( $rows as $row ) {
				if ( '' !== $code && false !== stripos( wi_woo_cta_coupon_notice_text( $row ), $code ) ) {
					continue; // this message is about OUR voucher — it is not the buyer's click.
				}
				if ( wi_woo_cta_coupon_notice_in_list( $row, $before ) ) {
					continue; // already there before: never duplicate it.
				}
				if ( ! isset( $kept[ $type ] ) || ! is_array( $kept[ $type ] ) ) {
					$kept[ $type ] = array();
				}
				$kept[ $type ][] = $row;
			}
		}
		wc_set_notices( $kept );
	}
}

add_action( 'wp_loaded', 'wi_woo_cta_coupon_apply_for_visitor', 30 );

// ───────────────────────────────────────────────────────────────────────────────
// W — the one-click path behind the console picker
// ───────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_woo_cta_coupon_find_products' ) ) {
	/**
	 * Products for the picker. When WooCommerce is not on THIS install (the webinar site
	 * without its own shop), the honest answer is "no catalog here" — the caller then falls
	 * back to entering product ids by hand instead of showing an empty dropdown.
	 *
	 * @param string $search Search term ('' = newest first, capped).
	 * @param int[]  $ids    Exact ids to describe (used to label the already-picked list).
	 * @return array{woo_active:bool,products:array}
	 */
	function wi_woo_cta_coupon_find_products( $search = '', $ids = array() ) {
		$out = array(
			'woo_active' => false,
			'products'   => array(),
		);
		if ( ! function_exists( 'wc_get_products' ) ) {
			return $out;
		}
		$out['woo_active'] = true;

		$ids = array_values( array_filter( array_map( 'absint', (array) $ids ) ) );
		if ( ! empty( $ids ) ) {
			$found = wc_get_products(
				array(
					'include' => $ids,
					'limit'   => count( $ids ),
					'status'  => 'publish',
					'return'  => 'objects',
				)
			);
			if ( ! is_array( $found ) ) {
				return $out;
			}
			// Keep the caller's order (the picker's order IS the CTA order).
			$by_id = array();
			foreach ( $found as $product ) {
				if ( is_object( $product ) && method_exists( $product, 'get_id' ) ) {
					$by_id[ (int) $product->get_id() ] = $product;
				}
			}
			foreach ( $ids as $id ) {
				if ( ! isset( $by_id[ $id ] ) ) {
					continue;
				}
				$product           = $by_id[ $id ];
				$out['products'][] = array(
					'id'    => $id,
					'name'  => method_exists( $product, 'get_name' ) ? (string) $product->get_name() : '',
					'sku'   => method_exists( $product, 'get_sku' ) ? (string) $product->get_sku() : '',
					'price' => method_exists( $product, 'get_price' ) ? (string) $product->get_price() : '',
				);
			}
			return $out;
		}

		$args = array(
			'limit'   => 50,
			'status'  => 'publish',
			'orderby' => '' === trim( (string) $search ) ? 'date' : 'title',
			'order'   => '' === trim( (string) $search ) ? 'DESC' : 'ASC',
			'return'  => 'objects',
		);
		$search            = trim( (string) $search );
		if ( '' !== $search ) {
			$args['s'] = $search;
		}
		$found = wc_get_products( $args );
		if ( ! is_array( $found ) ) {
			return $out;
		}
		foreach ( $found as $product ) {
			if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
				continue;
			}
			$out['products'][] = array(
				'id'    => (int) $product->get_id(),
				'name'  => method_exists( $product, 'get_name' ) ? (string) $product->get_name() : '',
				'sku'   => method_exists( $product, 'get_sku' ) ? (string) $product->get_sku() : '',
				'price' => method_exists( $product, 'get_price' ) ? (string) $product->get_price() : '',
			);
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_ajax_guard' ) ) {
	/**
	 * The console's own guard: same capability and nonce as webinarignition_save_air_callback().
	 *
	 * @return void Sends a JSON error and stops when the caller may not do this.
	 */
	function wi_woo_cta_coupon_ajax_guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
		}
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'webinarignition_ajax_nonce' ) ) {
			wp_send_json_error( array( 'message' => 'Invalid security token' ), 403 );
		}
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_ajax_products' ) ) {
	/**
	 * AJAX: product search for the console picker (wp_ajax_wi_woo_cta_coupon_products).
	 *
	 * @return void
	 */
	function wi_woo_cta_coupon_ajax_products() {
		wi_woo_cta_coupon_ajax_guard();
		$search = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['search'] ) ) : '';
		$ids    = array();
		if ( isset( $_POST['ids'] ) ) {
			$raw_ids = wp_unslash( $_POST['ids'] );
			if ( is_string( $raw_ids ) ) {
				$decoded = json_decode( $raw_ids, true );
				$raw_ids = is_array( $decoded ) ? $decoded : preg_split( '/[^0-9]+/', $raw_ids );
			}
			foreach ( (array) $raw_ids as $one ) {
				$one = absint( (string) $one );
				if ( $one > 0 ) {
					$ids[] = $one;
				}
			}
		}
		wp_send_json_success( wi_woo_cta_coupon_find_products( $search, $ids ) );
	}
}

// ───────────────────────────────────────────────────────────────────────────────
// #drei-wege (2026-09-29, Tobias): "WooCommerce, shops and external CTAs"
// ───────────────────────────────────────────────────────────────────────────────
//
// The console no longer asks "WooCommerce?" as its first question but HOW the host sells:
//
//   ① own       WooCommerce on this site      → catalog, product id, own checkout
//   ② other     a shop on another site        → shop URL, product id, WI there
//   ③ external  an external provider / link   → the URL alone (Digistore, Freemius, Stripe, …)
//
// Everything below turns that one answer into the honest picture the host sees UNDER the
// question (does it embed, does the other shop need WI, is the connection standing, which
// voucher is possible) — and into the provider tag the kernel already knows. Nothing here
// writes anything: the offer is still placed by the ONE step (wi_woo_offer_setup()).

if ( ! function_exists( 'wi_woo_cta_coupon_route_provider' ) ) {
	/**
	 * The provider tag a way writes.
	 *
	 * Ways ① and ② are both a WooCommerce checkout — the kernel's long-standing 'woo' tag
	 * (add-to-cart, the voucher parameter, the signed webinar token), whether the shop is this
	 * site or a foreign one. Only way ③ is something else, and then it is the tag the kernel
	 * already has: 'digistore' where the address is Digistore24, otherwise 'url' (which never
	 * carries a parameter and never creates a voucher — sync_commerce_coupon() refuses a voucher
	 * for anything but 'woo').
	 *
	 * #CTA-ohne-woo (2026-10-07, Tobias): "Es gibt kein WooCommerce bis jetzt […] Das bringt ja
	 * nichts. Wir wollten doch Woo-Checkouts haben."
	 *
	 * Gemessen auf webinarignition.com, Kampagne 77: WooCommerce ist auf der Seite NICHT aktiv
	 * (wc_get_checkout_url() existiert nicht), das Ziel steht auf einer FREMDEN Domain
	 * (demo.webinarignition.com), und der eingetragene Link ist ein Freemius-Checkout
	 * (checkout.freemius.com → wi_agent_checkout_detect_provider(): slug 'freemius'). Trotzdem
	 * machte diese Funktion daraus 'woo' — weil sie jede Route außer 'external' blind als Woo
	 * las. Der CTA trug dann add-to-cart und ein wi_at-Token auf einer Adresse, die beides nie
	 * liest.
	 *
	 * Deshalb entscheidet jetzt die GEMESSENE Adresse, nicht die angeklickte Route:
	 *
	 *   - Ein von wi_agent_checkout_detect_provider() erkannter Fremdanbieter (freemius,
	 *     digistore, elopage …) gewinnt IMMER — auch wenn „WooCommerce on this site" gewählt war.
	 *     Die Route ist die Absicht des Hosts, die Adresse ist die Wahrheit.
	 *   - 'woo' bleibt nur für eine Adresse, die wirklich Woo ist: sie liegt auf DIESER Seite
	 *     (WooCommerce aktiv) ODER die Route hieß ausdrücklich „WooCommerce on this site", ohne
	 *     dass ein Fremdanbieter gemessen wurde.
	 *   - Ohne Messung und ohne Woo auf dieser Seite bleibt 'url' — der sichere Zustand: nichts
	 *     wird angehängt, nichts wird versprochen.
	 *
	 * @param string $route own|other|external.
	 * @param string $url   Address the way points at.
	 * @return string woo|digistore|url — see the kernel's allow-list.
	 */
	function wi_woo_cta_coupon_route_provider( $route, $url ) {
		$route = in_array( (string) $route, array( 'own', 'other', 'external' ), true ) ? (string) $route : 'own';
		$url   = trim( (string) $url );

		// Die Messung entscheidet nur über BEKANNTE Fremdanbieter — nicht über alles Unbekannte.
		// Ein Freemius-Link ist Freemius, auch wenn der Host versehentlich „WooCommerce on this
		// site" angeklickt hatte; ein Digistore-Link bleibt Digistore.
		$row  = ( '' !== $url && function_exists( 'wi_agent_checkout_detect_provider' ) ) ? wi_agent_checkout_detect_provider( $url ) : null;
		$slug = ( is_array( $row ) && isset( $row['slug'] ) ) ? (string) $row['slug'] : '';

		// #CTA-ohne-woo (2026-10-07, Tobias): Freemius liest weder add-to-cart noch wi_at —
		// er geht als Dritt-Anbieter ('url') heraus, ohne angehängte Parameter.
		if ( 'freemius' === $slug ) {
			return 'url';
		}
		if ( 'digistore' === $slug ) {
			return 'digistore';
		}
		// Weitere dokumentierte Fremdanbieter (elopage/ablefy, stripe, thrivecart …): 'url'.
		if ( '' !== $slug && 'woo' !== $slug ) {
			return 'url';
		}

		// #kalender (2026-10-08, Tobias): "dieses ganze WooCommerce muss auch ausgeschaltet sein,
		// wenn das jetzt zum Beispiel nur ein Kalender, Buchungskalenderanbieter ist."
		//
		// Ein Buchungskalender (Calendly, Cal.com, TidyCal) ist eine eigene Art: er nimmt keinen
		// Kauf an. Er darf deshalb NICHT als 'woo' durchgehen — sonst hängt der Kernel
		// add-to-cart, den Gutschein und den wi_at-Token an eine Adresse, die nichts davon liest.
		// 'url' heißt: die Adresse geht byte-gleich hinaus, und die Oberfläche fragt weder Produkt
		// noch Preis noch Voucher ab — dafür den Kalender-Parametern (name, email).
		if ( function_exists( 'wi_agent_checkout_is_booking_link' ) && wi_agent_checkout_is_booking_link( $url ) ) {
			return 'url';
		}

		// Alles andere bleibt bei der bisherigen Regel: „WooCommerce on this site" und „a shop on
		// another site" sind WooCommerce — der Kernel hängt add-to-cart, den Gutschein und den
		// signierten Token an. Der frühere Irrtum war NICHT diese Zuordnung, sondern dass ein
		// erkannter Fremdanbieter (Freemius) sie überschrieben hat. Genau das ist oben behoben.
		return 'woo';
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_analyze_url' ) ) {
	/**
	 * One address the analyzer can actually read: a host often types "shop.example.com"
	 * without a scheme, and wp_parse_url()/the probe need one. Only a value that really
	 * looks like a host is completed — anything else (an empty field, a word) stays as it is
	 * and reads as "not a URL".
	 *
	 * @param string $url Raw value from the field.
	 * @return string
	 */
	function wi_woo_cta_coupon_analyze_url( $url ) {
		// #FUND-http-frame (2026-09-29): ONE implementation. It used to live here only, while the
		// write path (WI_Capability_Kernel::sanitize_commerce_frame()) ran esc_url_raw() alone and
		// completed the same input to http:// — analysis and write disagreed. The kernel method is
		// the canonical one now; this wrapper stays so every existing caller (and the panel) keeps
		// its name.
		if ( class_exists( 'WI_Capability_Kernel' ) && method_exists( 'WI_Capability_Kernel', 'commerce_normalize_url' ) ) {
			return WI_Capability_Kernel::commerce_normalize_url( $url );
		}
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		if ( ! preg_match( '#^[a-z][a-z0-9+.\-]*://#i', $url ) && false !== strpos( $url, '.' ) ) {
			$url = 'https://' . ltrim( $url, '/' );
		}
		return esc_url_raw( $url );
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_product_list_url' ) ) {
	/**
	 * The shop's own product list — as a LINK, never as a sentence (Tobias 2026-09-29:
	 * "the id stands in the address of that page (…/post.php?post=296)" was something the
	 * host could not act on). For this site's own shop WI knows the address; for a foreign
	 * shop it is derived from the address the host typed, because that is where the id
	 * really stands. '' when there is nothing to link to (no shop address yet).
	 *
	 * @param string $route    own|other|external.
	 * @param string $shop_url The address the host entered (only used for 'other').
	 * @return string
	 */
	function wi_woo_cta_coupon_product_list_url( $route, $shop_url = '' ) {
		$route = in_array( (string) $route, array( 'own', 'other', 'external' ), true ) ? (string) $route : 'own';
		if ( 'own' === $route ) {
			return admin_url( 'edit.php?post_type=product' );
		}
		if ( 'other' !== $route ) {
			return '';
		}
		$parts = wp_parse_url( wi_woo_cta_coupon_analyze_url( $shop_url ) );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}
		$origin = $parts['scheme'] . '://' . $parts['host'];
		if ( ! empty( $parts['port'] ) ) {
			$origin .= ':' . (int) $parts['port'];
		}
		return $origin . '/wp-admin/edit.php?post_type=product';
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_conditioning' ) ) {
	/**
	 * What the picked way + its address really mean for the room — the "conditioning
	 * settings" that follow from the analysis (Tobias: "und dann machst du das
	 * Erst-Conditioning-Settings darunter").
	 *
	 * Rows, not prose: every row is { label, text, tone } with tone good|bad|info, so the
	 * console shows a green/red state instead of a paragraph. Nothing here is guessed — the
	 * provider, the embeddability and the prefill capability come from the same analyzer the
	 * agent asks (wi_agent_checkout_analyze()), the connection state from the bridge
	 * configuration this site really has.
	 *
	 * @param string $route       own|other|external.
	 * @param string $url         Address the way points at.
	 * @param int    $campaign_id Accepted so a caller can pass what it has; the conditioning
	 *                            itself reads nothing from the campaign.
	 * @return array
	 */
	function wi_woo_cta_coupon_conditioning( $route, $url, $campaign_id = 0 ) {
		unset( $campaign_id );
		$route = in_array( (string) $route, array( 'own', 'other', 'external' ), true ) ? (string) $route : 'own';
		$raw   = trim( (string) $url );
		$url   = wi_woo_cta_coupon_analyze_url( $raw );
		// The own shop needs no address from the host: WI knows this site's own checkout page.
		if ( 'own' === $route && '' === $url && function_exists( 'wc_get_checkout_url' ) ) {
			$url = (string) wc_get_checkout_url();
		}

		$analysis = ( '' !== $url && function_exists( 'wi_agent_checkout_analyze' ) ) ? wi_agent_checkout_analyze( $url ) : array();
		$analysis = is_array( $analysis ) ? $analysis : array();
		$provider = wi_woo_cta_coupon_route_provider( $route, $url );

		$out = array(
			'ok'               => ( '' !== $url ),
			'route'            => $route,
			'url'              => $url,
			'provider'         => $provider,
			'provider_label'   => isset( $analysis['provider_label'] ) ? (string) $analysis['provider_label'] : '',
			'known'            => ! empty( $analysis['known'] ),
			'is_checkout'      => ! empty( $analysis['is_checkout'] ),
			'embeddable'       => isset( $analysis['embeddable'] ) ? (string) $analysis['embeddable'] : 'unknown',
			'recommend'        => isset( $analysis['recommend'] ) ? (string) $analysis['recommend'] : 'button',
			'prefill'          => ! empty( $analysis['prefill_supported'] ),
			'prefill_allowed'  => ! empty( $analysis['prefill_allowed_by_license'] ),
			'prefill_doc'      => isset( $analysis['prefill_doc'] ) ? (string) $analysis['prefill_doc'] : '',
			'needs_wi'         => ( 'other' === $route ),
			'product_list_url' => wi_woo_cta_coupon_product_list_url( $route, ( 'other' === $route ) ? $raw : '' ),
			'host'             => '',
			'rows'             => array(),
		);

		$parts = wp_parse_url( $url );
		$host  = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
		$out['host'] = $host;

		$label = ( '' !== $out['provider_label'] ) ? $out['provider_label'] : __( 'Unrecognised link', 'webinar-ignition' );

		// #FUND-ohne-host (2026-09-29): an address the host typed is either a real address (it
		// has a host name) or it is not one. A relative "/checkout/" was passed on as if it were
		// a shop: analyzed as "not connected", built as a CTA whose address resolves against the
		// ROOM's own domain, and the run even created a voucher in the paired shop for a link
		// that can never apply it. It is refused here — one sentence, before anything is sent.
		// (Way ① needs no address: WI knows this site's own checkout page, so '' stays valid.)
		$address_invalid = ( 'own' !== $route ) && ( '' !== $url ) && ( '' === $host );
		$out['ok']       = ( '' !== $url ) && ! $address_invalid;

		// ── Row 1: what is behind the address (provider / a checkout at all?)
		if ( $address_invalid ) {
			$out['rows'][] = array(
				'label' => __( 'Checkout', 'webinar-ignition' ),
				'text'  => __( 'That is not a shop address: it has no domain name, so nothing can be reached from the webinar with it. Enter the full address — for example https://your-shop.example.com/checkout/.', 'webinar-ignition' ),
				'tone'  => 'bad',
			);
			return $out;
		}
		if ( 'own' === $route ) {
			$out['rows'][] = array(
				'label' => __( 'Checkout', 'webinar-ignition' ),
				'text'  => __( 'WooCommerce on this site — your own shop.', 'webinar-ignition' ),
				'tone'  => 'good',
			);
		} elseif ( 'other' === $route ) {
			// The way itself says what stands there: a WooCommerce shop. Only when the analyzer
			// really recognised a different provider (someone pasted a Stripe link under "another
			// shop") is that named instead — never invented.
			$other_label = ( ! empty( $analysis['known'] ) && '' !== $out['provider_label'] )
				? $out['provider_label']
				: __( 'WooCommerce', 'webinar-ignition' );
			$out['rows'][] = array(
				'label' => __( 'Checkout', 'webinar-ignition' ),
				'text'  => ( '' !== $host )
					? sprintf(
						/* translators: 1: provider label (e.g. WooCommerce), 2: host name of the shop */
						__( '%1$s — a shop on %2$s.', 'webinar-ignition' ),
						$other_label,
						$host
					)
					: __( 'Enter the address of the shop.', 'webinar-ignition' ),
				'tone'  => ( '' !== $host ) ? 'good' : 'info',
			);
		} else {
			$text = $label;
			if ( '' !== $url && empty( $analysis['known'] ) ) {
				$text .= ' ' . __( 'WebinarIgnition does not know this provider, so nothing is added to the link.', 'webinar-ignition' );
			} elseif ( '' !== $url && empty( $analysis['is_checkout'] ) ) {
				$text .= ' ' . __( 'This is a booking link, not a checkout.', 'webinar-ignition' );
			}
			$out['rows'][] = array(
				'label' => __( 'Checkout', 'webinar-ignition' ),
				'text'  => $text,
				'tone'  => ( '' !== $url ) ? 'good' : 'info',
			);
		}

		// ── Row 2: iframe or button — the decision the builder takes anyway, said out loud
		if ( '' !== $url && 'iframe' === $out['recommend'] ) {
			$out['rows'][] = array(
				'label' => __( 'In the room', 'webinar-ignition' ),
				'text'  => __( 'The checkout is embedded — participants pay without leaving the webinar.', 'webinar-ignition' ),
				'tone'  => 'good',
			);
		} elseif ( '' !== $url ) {
			// Pruefer-Fund 2026-10-02 (Tobias): 'no' heisst NICHT immer "darf nicht eingebettet
			// werden". Es gibt zwei verschiedene Gruende fuer ein 'no', und der Host muss den
			// ECHTEN lesen — der Live-Test ist der aktuelle Befund, die Anbieter-Tabelle der
			// gemessene Grund, und die beiden duerfen nicht verwechselt werden:
			//   (a) der Live-Test hat 'no' gesagt: die Adresse verbietet den Rahmen — das gewinnt
			//       immer, auch wenn die Tabelle etwas anderes sagt; und
			//   (b) die Adresse ERLAUBT den Rahmen, aber die Sitzung ueberlebt ihn nicht — der
			//       Live-Test sagt 'unknown' (keine Framing-Kopfzeilen), erst die Anbieter-Tabelle
			//       sagt 'no' (measured 2026-10-01 fuer elopage: keine X-Frame-Options, kein CSP
			//       frame-ancestors, ABER das Sitzungs-Cookie p_user-session-id ohne
			//       SameSite=None; Secure -> im Rahmen nicht gesendet -> der Kaeufer koennte den
			//       Kauf nicht abschliessen). Da nur ein 'yes' einen Rahmen bekommt, ist die Folge
			//       in beiden Faellen dieselbe (Knopf) — die BEGRUENDUNG ist aber eine andere und
			//       darf den Host nicht beluegen.
			// Wissensbasis: checkout-iframe-pro-anbieter (Wi-Node-AI-Relay, committet 30e0f95).
			$embeddable_no_text = __( 'A button opens the checkout in a new tab — this address does not allow being embedded.', 'webinar-ignition' );
			if ( 'no' === $out['embeddable'] && function_exists( 'wi_agent_checkout_detect_provider' ) && function_exists( 'wi_agent_checkout_probe_embeddable' ) ) {
				// Den Live-Befund erneut holen (pro Host zwischengespeichert, also kein zweiter
				// HTTP-Aufruf) und pruefen, ob das 'no' wirklich aus der Tabelle kommt.
				$probe        = wi_agent_checkout_probe_embeddable( $url );
				$probe_state  = ( is_array( $probe ) && isset( $probe['state'] ) ) ? (string) $probe['state'] : 'unknown';
				$provider_row = wi_agent_checkout_detect_provider( $url );
				if ( 'no' !== $probe_state && is_array( $provider_row ) && isset( $provider_row['embeddable'] ) && 'no' === (string) $provider_row['embeddable'] ) {
					$embeddable_no_text = __( 'A button opens the checkout in a new tab — the checkout cannot be completed inside the webinar (the provider\'s session cookie does not survive the frame). The button always works.', 'webinar-ignition' );
				}
			}
			// #CTA-embed-messen (2026-10-08, Tobias): "Not confirmed. Das muss confirmed sein.
			// […] wenn es nicht einbettbar ist, dann muss das stehen, nicht embedbar."
			//
			// Die Zeile unterscheidet jetzt die DREI ehrlichen Fälle statt zwei:
			//   no      -> nicht einbettbar, Grund genannt, Button (unten).
			//   yes     -> eingebettet (der Aufrufer wählt diesen Zweig gar nicht).
			//   unknown -> eingebettet, weil die Messung von außen nicht durchkam (302, kein HEAD).
			//              Der Host liest, dass der Rahmen GEHT und dass er ihn unten ansehen kann —
			//              nicht "nicht bestätigt", was wie ein Nein klingt.
			$out['rows'][] = array(
				'label' => __( 'In the room', 'webinar-ignition' ),
				'text'  => ( 'no' === $out['embeddable'] )
					? $embeddable_no_text
					: __( 'The offer is embedded — participants pay inside the webinar. The frame test below shows it live.', 'webinar-ignition' ),
				'tone'  => ( 'no' === $out['embeddable'] ) ? 'info' : 'good',
			);
		}

		// ── Row 3: what the provider can do with the link (prefill)
		if ( '' !== $url ) {
			if ( 'woo' === $provider ) {
				$out['rows'][] = array(
					'label' => __( 'Name and e-mail', 'webinar-ignition' ),
					'text'  => __( 'A WooCommerce checkout on the same site takes them from the webinar itself — not through the link.', 'webinar-ignition' ),
					'tone'  => 'info',
				);
			} elseif ( $out['prefill'] ) {
				$out['rows'][] = array(
					'label' => __( 'Name and e-mail', 'webinar-ignition' ),
					'text'  => $out['prefill_allowed']
						? sprintf(
							/* translators: %s: provider label */
							__( '%s reads them from the link — the participant does not type them again.', 'webinar-ignition' ),
							$label
						)
						: sprintf(
							/* translators: %s: provider label */
							__( '%s supports them in the link, but handing them over needs a higher licence.', 'webinar-ignition' ),
							$label
						),
					'tone'  => $out['prefill_allowed'] ? 'good' : 'info',
				);
			} else {
				$out['rows'][] = array(
					'label' => __( 'Name and e-mail', 'webinar-ignition' ),
					'text'  => __( 'This provider does not document them — the participant types them in the checkout.', 'webinar-ignition' ),
					'tone'  => 'info',
				);
			}
		}

		// ── Row 4/5: the shop needs WI, and does the connection stand? (green/red)
		if ( 'other' === $route ) {
			$out['rows'][] = array(
				'label' => __( 'That shop', 'webinar-ignition' ),
				'text'  => ( '' !== $host )
					? sprintf(
						/* translators: %s: shop host */
						__( 'The shop on %s must run WebinarIgnition too — that is what creates the voucher there.', 'webinar-ignition' ),
						$host
					)
					: __( 'The other shop must run WebinarIgnition too — that is what creates the voucher there.', 'webinar-ignition' ),
				'tone'  => 'info',
			);
		}
		$bridge_ready  = function_exists( 'wi_bridge_is_connected' ) && wi_bridge_is_connected();
		$bridge_origin = function_exists( 'wi_bridge_origin_shop' ) ? (string) wi_bridge_origin_shop() : '';
		$bridge_host   = '';
		if ( '' !== $bridge_origin ) {
			$bridge_parts = wp_parse_url( $bridge_origin );
			$bridge_host  = isset( $bridge_parts['host'] ) ? strtolower( (string) $bridge_parts['host'] ) : '';
		}
		if ( 'external' === $route ) {
			$out['rows'][] = array(
				'label' => __( 'Voucher', 'webinar-ignition' ),
				'text'  => __( 'An external provider gets no WebinarIgnition voucher — the link goes out exactly as it is.', 'webinar-ignition' ),
				'tone'  => 'info',
			);
		} elseif ( '' === $url ) {
			$out['rows'][] = array(
				'label' => __( 'Voucher', 'webinar-ignition' ),
				'text'  => __( 'Enter the address first — then this site can tell whether the voucher reaches that shop.', 'webinar-ignition' ),
				'tone'  => 'info',
			);
		} elseif ( ! $bridge_ready ) {
			$out['rows'][] = array(
				'label' => __( 'Voucher', 'webinar-ignition' ),
				'text'  => __( 'Not connected: WebinarIgnition is not paired with a shop here, so the offer goes out without a voucher.', 'webinar-ignition' ),
				'tone'  => 'bad',
			);
		} elseif ( '' === $bridge_host || $bridge_host !== $host ) {
			$out['rows'][] = array(
				'label' => __( 'Voucher', 'webinar-ignition' ),
				'text'  => ( '' !== $bridge_host )
					? sprintf(
						/* translators: 1: the shop this site is paired with, 2: the shop the offer points at */
						__( 'Not connected: this site creates vouchers in %1$s, not in %2$s. The offer still goes out — without a voucher.', 'webinar-ignition' ),
						$bridge_host,
						( '' !== $host ) ? $host : __( 'this address', 'webinar-ignition' )
					)
					: __( 'Not connected: no shop is paired with this site. The offer still goes out — without a voucher.', 'webinar-ignition' ),
				'tone'  => 'bad',
			);
		} else {
			$out['rows'][] = array(
				'label' => __( 'Voucher', 'webinar-ignition' ),
				'text'  => sprintf(
					/* translators: %s: shop host */
					__( 'Connected — the voucher is created in the shop on %s.', 'webinar-ignition' ),
					$bridge_host
				),
				'tone'  => 'good',
			);
		}

		return $out;
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_ajax_analyze' ) ) {
	/**
	 * AJAX: analyze one address for the console panel (wp_ajax_wi_woo_cta_coupon_analyze).
	 * Read-only — it never writes a campaign. The console calls it when the address field
	 * changes, so the conditioning block under the three ways shows what THAT address can do
	 * before the host presses anything.
	 *
	 * @return void
	 */
	function wi_woo_cta_coupon_ajax_analyze() {
		wi_woo_cta_coupon_ajax_guard();
		$route  = isset( $_POST['route'] ) ? sanitize_key( wp_unslash( (string) $_POST['route'] ) ) : 'own';
		$url    = isset( $_POST['url'] ) ? trim( (string) wp_unslash( $_POST['url'] ) ) : '';
		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( wp_unslash( (string) $_POST['campaign_id'] ) ) : 0;
		wp_send_json_success( wi_woo_cta_coupon_conditioning( $route, $url, $campaign_id ) );
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_request_frame' ) ) {
	/**
	 * Turn the console POST into a commerce frame (the kernel sanitizes it again).
	 *
	 * @param array  $post       Unsanitized POST.
	 * @param string $default_url Checkout URL to fall back to ('' = none).
	 * @return array
	 */
	function wi_woo_cta_coupon_request_frame( $post, $default_url = '' ) {
		$post = is_array( $post ) ? $post : array();

		// #FUND-http-frame (2026-09-29): the host's text goes through the SAME normalizer the
		// analysis uses, at the point where it is first read. esc_url_raw() alone completed a
		// scheme-less "demo.webinarignition.com/checkout" to http:// while the console's
		// conditioning block had just analyzed it as https:// — the room then carried an http
		// address on an https page.
		$url = isset( $post['shop_url'] ) ? wi_woo_cta_coupon_analyze_url( (string) wp_unslash( $post['shop_url'] ) ) : '';
		if ( '' === $url ) {
			$url = $default_url;
		}

		$products = array();
		$raw_products = isset( $post['products'] ) ? wp_unslash( $post['products'] ) : array();
		if ( is_string( $raw_products ) ) {
			$raw_products = preg_split( '/[^0-9]+/', $raw_products );
		}
		if ( is_array( $raw_products ) ) {
			foreach ( $raw_products as $product_id ) {
				$product_id = absint( (string) $product_id );
				if ( $product_id > 0 && ! in_array( $product_id, $products, true ) ) {
					$products[] = $product_id;
				}
			}
		}

		$coupon = array();
		$amount = isset( $post['coupon_amount'] ) ? trim( (string) wp_unslash( $post['coupon_amount'] ) ) : '';
		if ( '' !== $amount ) {
			$coupon['amount'] = (float) str_replace( ',', '.', $amount );
			$coupon['type']   = ( isset( $post['coupon_type'] ) && 'fixed' === $post['coupon_type'] ) ? 'fixed' : 'percent';
			// Default is ONE code for all products (the console's preselection) — 'per_product'
			// only when the host picked it.
			$coupon['mode']   = ( isset( $post['coupon_mode'] ) && 'per_product' === $post['coupon_mode'] ) ? 'per_product' : 'all';
			if ( isset( $post['coupon_code'] ) && '' !== trim( (string) $post['coupon_code'] ) ) {
				$coupon['code'] = trim( (string) wp_unslash( $post['coupon_code'] ) );
			}
		} elseif ( isset( $post['coupon_code'] ) && '' !== trim( (string) $post['coupon_code'] ) ) {
			// A code without a value = a coupon the host already keeps in his shop.
			$coupon['code']   = trim( (string) wp_unslash( $post['coupon_code'] ) );
			$coupon['amount'] = 0;
			$coupon['type']   = 'percent';
			$coupon['mode']   = 'all';
		}
		// #FUND1: the host's explicit "yes, take my existing coupon over". Only this switch lets
		// an existing coupon of the SAME code be re-configured; without it the shop leaves it
		// exactly as it is and says so. Read strictly (#FUND2): "0"/"no"/"off" are a no.
		if ( ! empty( $coupon ) && wi_woo_cta_coupon_switch_is_on( isset( $post['coupon_takeover'] ) ? $post['coupon_takeover'] : false ) ) {
			$coupon['takeover'] = true;
		}

		$window = array();
		$start  = isset( $post['window_start'] ) ? trim( (string) wp_unslash( $post['window_start'] ) ) : '';
		$end    = isset( $post['window_end'] ) ? trim( (string) wp_unslash( $post['window_end'] ) ) : '';
		if ( '' !== $start ) {
			$window['start'] = $start;
		}
		if ( '' !== $end ) {
			$window['end'] = $end;
		}

		// #affiliate (2026-09-29, Tobias): "Er kann als Parameter eine Affiliate-ID eingeben." The
		// console field travels with the preset; the kernel sanitizes it (sanitize_commerce_frame →
		// commerce_affiliate_id()) and sets it into the one parameter the provider documents. The
		// key is handed over only when the POST really carries it — an emptied field is the host's
		// answer "no affiliate ID" (the panel always sends the key, empty included) and clears a
		// stored one; a caller that does not know the field never deletes his answer.
		$frame = array(
			// #drei-wege (2026-09-29): the way the console asked (own | other | external)
			// decides the provider tag the kernel writes. Without the field it stays 'woo' —
			// every older caller and every stored panel keeps the behaviour it had.
			'provider' => wi_woo_cta_coupon_route_provider(
				isset( $post['route'] ) ? sanitize_key( wp_unslash( (string) $post['route'] ) ) : 'own',
				$url
			),
			'url'      => $url,
			'products' => $products,
			'coupon'   => $coupon,
			'window'   => $window,
		);
		if ( array_key_exists( 'affiliate_id', $post ) ) {
			$frame['affiliate'] = trim( (string) wp_unslash( $post['affiliate_id'] ) );
		}
		// #K2-offer-card (2026-09-30, Tobias): the console's "keep the offer compact" switch. The
		// panel always sends the key (ticked = 'short', unticked = 'full'), so an untick really is
		// the host's answer "show the long card again" — while a caller that does not know the field
		// (the agent, an older panel) leaves his stored answer alone (kernel: array_key_exists).
		if ( array_key_exists( 'card', $post ) ) {
			$frame['card'] = ( 'short' === sanitize_key( wp_unslash( (string) $post['card'] ) ) ) ? 'short' : 'full';
		}
		// #CTA-zwei Teil 2 (2026-10-02, Tobias): the console's "keep the checkout button visible"
		// switch. The panel always sends the key (ticked = '1', unticked = ''), so an untick really is
		// the host's answer "not pinned again" — while a caller that does not know the field (the
		// agent, an older panel) leaves his stored answer alone (kernel: array_key_exists).
		if ( array_key_exists( 'sticky', $post ) ) {
			$frame['sticky'] = ( '1' === (string) sanitize_key( wp_unslash( (string) $post['sticky'] ) ) ) ? '1' : '';
		}
		// #einspaltig-notizen (Tobias 2026-10-16): "über irgendeine Einstellung, dass der Admin sie
		// wieder zurückstellen kann." Reist wie card/sticky: das Panel sendet den Schlüssel immer
		// ('on'/'off'), ein Aufrufer, der das Feld nicht kennt (Agent, älteres Panel), lässt die
		// Antwort des Hosts unberührt (Kernel: array_key_exists).
		if ( array_key_exists( 'same_page_notes', $post ) ) {
			$frame['same_page_notes'] = ( 'on' === (string) sanitize_key( wp_unslash( (string) $post['same_page_notes'] ) ) ) ? 'on' : 'off';
		}
		// #eins-nach-dem-anderen (Tobias 2026-10-16 abends): reist wie card/sticky — das Panel sendet
		// den Schluessel immer ('on'/'off'), ein Aufrufer, der das Feld nicht kennt (Agent, aelteres
		// Panel), laesst die Antwort des Hosts unberuehrt (Kernel: array_key_exists).
		if ( array_key_exists( 'ladder', $post ) ) {
			$frame['ladder'] = ( 'on' === (string) sanitize_key( wp_unslash( (string) $post['ladder'] ) ) ) ? 'on' : 'off';
		}
		// #email-readonly (2026-10-08, Tobias): "option read-only email, default ON." Reist wie
		// card/sticky: das Panel sendet den Schluessel immer (angehakt '1', abgehakt '0'), ein
		// Aufrufer, der das Feld nicht kennt (Agent, aelteres Panel), laesst die Antwort des Hosts
		// unberuehrt (Kernel: array_key_exists).
		if ( array_key_exists( 'email_readonly', $post ) ) {
			$frame['email_readonly'] = ( '1' === (string) sanitize_key( wp_unslash( (string) $post['email_readonly'] ) ) ) ? '1' : '';
		}
		// #CTA-neu-entscheidet-der-host (2026-10-07, Tobias): "Aber es sollte einfach am Ende einen
		// NEUEN CTA anlegen." Das Häkchen ist die EINZIGE Tür zur In-place-Aktualisierung eines
		// früheren WI-CTAs. Ohne es schreibt der Lauf immer in einen freien Slot. Read strictly
		// (#FUND2): "0"/"no"/"off" sind ein Nein, und ein Aufrufer, der das Feld nicht kennt (der
		// Agent, ein älteres Panel), meint ebenfalls "neuer CTA" — die sichere Richtung.
		if ( array_key_exists( 'update_current', $post ) ) {
			$frame['update_current'] = ( '1' === (string) sanitize_key( wp_unslash( (string) $post['update_current'] ) ) ) ? '1' : '';
		}

		return $frame;
	}
}

// ───────────────────────────────────────────────────────────────────────────────
// THE ONE STEP — "WooCommerce offer in the room"
// ───────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_woo_offer_ids' ) ) {
	/**
	 * Product ids out of anything a host or a model may hand over: an id, a comma/space
	 * separated list, a JSON string, or a list of ids / {id:…} / product objects.
	 *
	 * Order is kept (the first product takes the first CTA slot) and duplicates are dropped.
	 *
	 * @param mixed $raw Raw value.
	 * @return int[]
	 */
	function wi_woo_offer_ids( $raw ) {
		$list = array();
		if ( is_string( $raw ) ) {
			$decoded = json_decode( $raw, true );
			if ( is_array( $decoded ) ) {
				$raw = $decoded;
			} else {
				$raw = preg_split( '/[^0-9]+/', $raw );
			}
		}
		if ( is_array( $raw ) ) {
			foreach ( $raw as $item ) {
				if ( is_array( $item ) ) {
					$item = isset( $item['id'] ) ? $item['id'] : ( isset( $item['product_id'] ) ? $item['product_id'] : 0 );
				}
				$list[] = $item;
			}
		} else {
			$list[] = $raw;
		}
		$out = array();
		foreach ( $list as $item ) {
			if ( ! is_scalar( $item ) ) {
				continue;
			}
			$id = absint( (string) $item );
			if ( $id > 0 && ! in_array( $id, $out, true ) ) {
				$out[] = $id;
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_woo_offer_input_looks_like_link' ) ) {
	/**
	 * Is this value an address the host typed WITHOUT a scheme? (#FUND-http-frame, 2026-09-29)
	 *
	 * "demo.webinarignition.com/checkout" is a link, not a product id — but the detection used to
	 * require a literal "https?://", so such a value fell through to wi_woo_offer_ids(), which
	 * found no digits and dropped the address silently. Only a real host shape counts (a dot plus
	 * a TLD-like suffix with at least two letters): "296", "296,297" and any ordinary word stay
	 * what they are. Anything WITH a scheme is handled by the caller's own http(s) test first.
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	function wi_woo_offer_input_looks_like_link( $value ) {
		if ( ! is_string( $value ) ) {
			return false;
		}
		$value = trim( $value );
		if ( '' === $value ) {
			return false;
		}
		return (bool) preg_match( '~^[a-z0-9][a-z0-9\-]*(?:\.[a-z0-9\-]+)*\.[a-z]{2,}(?:[:/?#].*)?$~i', $value );
	}
}

if ( ! function_exists( 'wi_woo_offer_frame_from_input' ) ) {
	/**
	 * Turn the ONE-STEP input into the commerce frame the kernel writes.
	 *
	 * The five things a host actually has, in his own words:
	 *
	 *   product  — a checkout LINK (a foreign shop) OR a product selection (id / list of ids)
	 *   price    — the webinar price that should hold inside the webinar (the voucher value)
	 *   offers   — further products of the same offer, in order (none = a single-step offer)
	 *   coupon   — a code: "" (WI creates one) or his own; mode all | per_product
	 *   window   — valid from/until; EMPTY = the campaign's own live run
	 *
	 * An already-built frame is passed through untouched (the console builds one from its own
	 * POST fields with wi_woo_cta_coupon_request_frame()); the kernel sanitizes it again either
	 * way, so a caller can never smuggle a second shape in.
	 *
	 * @param array  $input       One-step input or a ready commerce frame.
	 * @param string $default_url Checkout URL to fall back to ('' = none).
	 * @return array Commerce frame (may carry an empty url — the caller refuses then).
	 */
	function wi_woo_offer_frame_from_input( $input, $default_url = '' ) {
		$input = is_array( $input ) ? $input : array();

		// A ready frame: either explicitly wrapped, or recognised by its own key names.
		if ( isset( $input['frame'] ) && is_array( $input['frame'] ) ) {
			return $input['frame'];
		}
		if ( isset( $input['url'] ) && ! isset( $input['product'] ) && ! isset( $input['offers'] ) ) {
			return $input;
		}

		$url      = '';
		$products = array();
		$raw      = isset( $input['product'] ) ? $input['product'] : '';

		if ( is_string( $raw ) && preg_match( '#^https?://#i', trim( $raw ) ) ) {
			// A link: the host's shop (or a foreign one) — nothing else is derived from it.
			// #FUND-http-frame: normalized like the analysis does, so a scheme-less
			// "shop.example.com/checkout" cannot become http:// here.
			$url = wi_woo_cta_coupon_analyze_url( trim( $raw ) );
		} elseif ( is_string( $raw ) && wi_woo_offer_input_looks_like_link( $raw ) ) {
			// #FUND-http-frame: a link WITHOUT a scheme is still a link, never a product id
			// ("demo.webinarignition.com/checkout" used to fall through to wi_woo_offer_ids(),
			// which found no digits and silently dropped the address).
			$url = wi_woo_cta_coupon_analyze_url( trim( $raw ) );
		} elseif ( is_array( $raw ) ) {
			foreach ( $raw as $item ) {
				if ( is_string( $item ) && ( preg_match( '#^https?://#i', trim( $item ) ) || wi_woo_offer_input_looks_like_link( $item ) ) ) {
					if ( '' === $url ) {
						$url = wi_woo_cta_coupon_analyze_url( trim( $item ) );
					}
					continue;
				}
				$products[] = $item;
			}
			$products = wi_woo_offer_ids( $products );
		} else {
			$products = wi_woo_offer_ids( $raw );
		}

		if ( '' === $url && isset( $input['shop_url'] ) ) {
			$url = wi_woo_cta_coupon_analyze_url( (string) $input['shop_url'] );
		}
		if ( '' === $url ) {
			$url = (string) $default_url;
		}

		// The further offers keep the host's order and come after the first product.
		if ( isset( $input['offers'] ) ) {
			foreach ( wi_woo_offer_ids( $input['offers'] ) as $one ) {
				if ( ! in_array( $one, $products, true ) ) {
					$products[] = $one;
				}
			}
		}

		// The webinar price. Without a value the code can only be the host's own (host-managed),
		// which is exactly what an empty amount means to the kernel.
		$price      = 0.0;
		$price_type = 'percent';
		if ( isset( $input['price'] ) && is_scalar( $input['price'] ) ) {
			$price = (float) str_replace( ',', '.', trim( (string) $input['price'] ) );
		}
		if ( isset( $input['price_type'] ) && 'fixed' === sanitize_key( (string) $input['price_type'] ) ) {
			$price_type = 'fixed';
		}
		if ( $price < 0 ) {
			$price = 0.0;
		}

		$code = '';
		$mode = 'all';
		// #FUND1: the host's explicit "yes, take my existing coupon over" (coupon.takeover).
		$takeover   = false;
		$raw_coupon = isset( $input['coupon'] ) ? $input['coupon'] : null;
		if ( is_array( $raw_coupon ) ) {
			$code = isset( $raw_coupon['code'] ) ? (string) $raw_coupon['code'] : '';
			$mode = ( isset( $raw_coupon['mode'] ) && 'per_product' === $raw_coupon['mode'] ) ? 'per_product' : 'all';
			$takeover = wi_woo_cta_coupon_switch_is_on( isset( $raw_coupon['takeover'] ) ? $raw_coupon['takeover'] : false );
		} elseif ( is_scalar( $raw_coupon ) ) {
			$code = (string) $raw_coupon;
		}

		$coupon = array();
		if ( $price > 0 || '' !== trim( $code ) ) {
			$coupon = array(
				'code'   => $code,
				'amount' => $price,
				'type'   => $price_type,
				'mode'   => $mode,
			);
			if ( $takeover ) {
				$coupon['takeover'] = true;
			}
		}

		// An empty window is NOT "no window": the kernel fills it from the campaign's own live
		// run (commerce_coupon_window()) and refuses to create a voucher when there is none —
		// a code without an end would hold as long as the 30-day token.
		//
		// #FUND-drei-wege (2026-09-29): the provider comes from the WAY the caller picked, exactly
		// like the console panel (wi_woo_cta_coupon_route_provider()). Before, only an explicit
		// 'provider' was honoured and everything else became 'woo' — so a chat offer on an
		// external provider's link (Digistore, Freemius, Stripe) went out with
		// `add-to-cart` and a signed `wi_at` token appended to that foreign domain, parameters
		// the far side never reads. Now:
		//   - 'route' own|other|external is read when 'provider' is absent (the panel's own
		//     vocabulary), and
		//   - without either, a link whose host is a KNOWN provider that is not WooCommerce is
		//     tagged as that provider (never 'woo' by default) — an unrecognised host keeps
		//     today's 'woo', because a link to a shop on another site IS the Woo way ②.
		$provider = 'woo';
		$route    = isset( $input['route'] ) ? sanitize_key( (string) $input['route'] ) : '';
		if ( isset( $input['provider'] ) && in_array( $input['provider'], array( 'digistore', 'woo', 'url' ), true ) ) {
			$provider = (string) $input['provider'];
		} elseif ( in_array( $route, array( 'own', 'other', 'external' ), true ) && function_exists( 'wi_woo_cta_coupon_route_provider' ) ) {
			$provider = (string) wi_woo_cta_coupon_route_provider( $route, $url );
		} elseif ( '' !== $url && function_exists( 'wi_agent_checkout_detect_provider' ) ) {
			$detected = wi_agent_checkout_detect_provider( $url );
			if ( is_array( $detected ) && ! empty( $detected['slug'] ) && 'woo' !== (string) $detected['slug'] ) {
				$provider = ( 'digistore' === (string) $detected['slug'] ) ? 'digistore' : 'url';
			}
		}
		$frame = array(
			'provider' => $provider,
			'url'      => $url,
		);
		if ( ! empty( $products ) ) {
			$frame['products'] = $products;
		}
		if ( ! empty( $coupon ) ) {
			$frame['coupon'] = $coupon;
		}
		if ( isset( $input['window'] ) && ( is_array( $input['window'] ) ? ! empty( $input['window'] ) : '' !== trim( (string) $input['window'] ) ) ) {
			$frame['window'] = $input['window'];
		}
		// #affiliate (2026-09-29, Tobias): "Er kann als Parameter eine Affiliate-ID eingeben." The
		// chat's one-step input names it; the kernel sanitizes it again either way. The key travels
		// only when the caller really asked about it, so a turn that says nothing about the ID
		// cannot silently delete the host's answer.
		if ( array_key_exists( 'affiliate', $input ) ) {
			$frame['affiliate'] = $input['affiliate'];
		}
		if ( array_key_exists( 'affiliate_id', $input ) ) {
			$frame['affiliate'] = $input['affiliate_id'];
		}
		// #K2-offer-card-drei-tueren (2026-10-05, Tobias' Regel „jede Fähigkeit gilt für ALLE
		// Türen"): the console panel has carried `card` since 30.09. (see :1992 above), but the
		// chat and the MCP connector came in through THIS function — and it never put the key
		// into the frame, so "keep the offer compact" was silently dropped on two of the three
		// doors. Same rule as 'affiliate' directly above: the key travels only when the caller
		// really named it, so a later turn that says nothing about the card cannot delete the
		// host's earlier answer. Values are the panel's own two: 'short' | 'full'.
		if ( array_key_exists( 'card', $input ) ) {
			$frame['card'] = ( 'short' === sanitize_key( wp_unslash( (string) $input['card'] ) ) ) ? 'short' : 'full';
		}
		// #CTA-neu-entscheidet-der-host (2026-10-07, Tobias): dieselbe Regel wie im Panel — ohne
		// dieses Feld legt der Lauf einen NEUEN CTA an. Es reist nur, wenn der Aufrufer es wirklich
		// nennt, damit ein Turn, der nichts darüber sagt, nicht eine bestehende Entscheidung kippt.
		if ( array_key_exists( 'update_current', $input ) ) {
			$frame['update_current'] = wi_woo_cta_coupon_switch_is_on( $input['update_current'] ) ? '1' : '';
		}
		// #email-readonly (2026-10-08, Tobias): dieselbe Regel wie im Panel — nur wenn der Aufrufer
		// das Feld wirklich nennt, wandert seine Antwort mit.
		if ( array_key_exists( 'email_readonly', $input ) ) {
			$frame['email_readonly'] = wi_woo_cta_coupon_switch_is_on( $input['email_readonly'] ) ? '1' : '';
		}
		// #einspaltig-notizen (Tobias 2026-10-16, Regel "jede Fähigkeit gilt für ALLE drei Türen"):
		// der Admin-Schalter für die zwei Notiz-Kästen im Same-Page-Checkout. Dieselbe Reise-Regel
		// wie card/sticky/email_readonly — nur wenn der Aufrufer das Feld wirklich nennt.
		if ( array_key_exists( 'same_page_notes', $input ) ) {
			$frame['same_page_notes'] = wi_woo_cta_coupon_switch_is_on( $input['same_page_notes'] ) ? 'on' : 'off';
		}
		// #eins-nach-dem-anderen (Tobias 2026-10-16 abends, Regel "jede Faehigkeit gilt fuer ALLE drei
		// Tueren"): die Antwort des Hosts zur Stufen-Ansicht. Dieselbe Reise-Regel wie card/sticky —
		// nur wenn der Aufrufer das Feld wirklich nennt, wandert seine Antwort mit.
		if ( array_key_exists( 'ladder', $input ) ) {
			$frame['ladder'] = wi_woo_cta_coupon_switch_is_on( $input['ladder'] ) ? 'on' : 'off';
		}
		if ( isset( $input['timing'] ) && '' !== trim( (string) $input['timing'] ) ) {
			$frame['timing'] = sanitize_text_field( (string) $input['timing'] );
		}
		return $frame;
	}
}

if ( ! function_exists( 'wi_woo_offer_persist' ) ) {
	/**
	 * Store the campaign the kernel just wrote into — one place, so the console and the agent
	 * cannot save differently (the option cache entry has to go with it, or the next read in
	 * the same request still sees the old offer).
	 *
	 * @param int    $campaign_id Campaign id.
	 * @param object $campaign    Campaign object (by reference from the caller).
	 * @return void
	 */
	function wi_woo_offer_persist( $campaign_id, $campaign ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || ! is_object( $campaign ) ) {
			return;
		}
		update_option( 'webinarignition_campaign_' . $campaign_id, $campaign );
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( 'webinarignition_campaign_' . $campaign_id, 'options' );
		}
	}
}

if ( ! function_exists( 'wi_woo_cta_currency_code' ) ) {
	/**
	 * The campaign's currency as far as it can be a code (#waehrung-konsole, 2026-09-30, Tobias).
	 *
	 * The stored value is handed to three readers: the Stripe charge (inc/callback2.php), the price
	 * WebinarIgnition prints (wi_format_price(), inc/Functions/extra_functions.php) and the
	 * currency parameter of an offer URL (wi_agent_checkout_apply_market_params(),
	 * inc/wi-agent-checkout-links.php). All three read a currency CODE — so the field accepts one:
	 * three or four letters (ISO 4217: 'EUR'; Freemius also documents 'auto'), in the host's own
	 * spelling, because that spelling is what the vendors' documented lists are matched against
	 * (case-insensitively) and what a Stripe charge carries today.
	 *
	 * '' is a real answer — "no currency chosen", the provider's own default then stands.
	 * null means "not a code": the caller says so instead of storing something that would only
	 * fail later, at charge time.
	 *
	 * @param mixed $raw Value from the console field.
	 * @return string|null Sanitized code, '' for "none", null for "not a code".
	 */
	function wi_woo_cta_currency_code( $raw ) {
		$raw = is_scalar( $raw ) ? trim( (string) $raw ) : '';
		if ( '' === $raw ) {
			return '';
		}
		$code = preg_replace( '/[^A-Za-z]/', '', $raw );
		if ( ! is_string( $code ) || strlen( $code ) < 3 || strlen( $code ) > 4 ) {
			return null;
		}
		return $code;
	}
}

if ( ! function_exists( 'wi_woo_cta_currency_store' ) ) {
	/**
	 * Write the campaign's currency — the ONE place that touches `stripe_currency`
	 * (#waehrung-konsole, 2026-09-30).
	 *
	 * The key stays `stripe_currency`, on purpose: every existing campaign carries its value under
	 * that name, and all three readers ask for it there. A new name would be a migration that can
	 * lose and would break all three at once. Both callers — the field's own save and the offer run
	 * — come through here, so the value is sanitized by one rule and stored with the same cache drop
	 * (wi_woo_offer_persist()).
	 *
	 * @param int   $campaign_id Campaign id.
	 * @param mixed $raw         Value from the console field.
	 * @return array{ok:bool,code:string,message:string}
	 */
	function wi_woo_cta_currency_store( $campaign_id, $raw ) {
		$campaign_id = absint( $campaign_id );
		$out         = array( 'ok' => false, 'code' => '', 'message' => '' );

		$code = wi_woo_cta_currency_code( $raw );
		if ( null === $code ) {
			$out['message'] = __( 'A currency code has three letters — like EUR or USD. Leave the field empty to keep your payment provider\'s own default.', 'webinar-ignition' );
			return $out;
		}
		if ( $campaign_id < 1 ) {
			$out['message'] = __( 'The currency could not be saved — this campaign could not be read.', 'webinar-ignition' );
			return $out;
		}

		// The RAW option, not the campaign reader, is read and written here — deliberately: the
		// reader fills in default keys of its own (class.WebinarignitionManager.php:1976/2074), and
		// a currency save must touch exactly ONE field. Measured on staging 2026-09-30: a save
		// through the reader added `webinar_created_by_user_id` and `lp_optin_btn_short` to a
		// campaign that carried neither. The stored shape stays what it was (object or array) —
		// both are in the wild, and neither is converted here.
		$campaign = get_option( 'webinarignition_campaign_' . $campaign_id );
		if ( is_object( $campaign ) ) {
			$campaign->stripe_currency = $code;
		} elseif ( is_array( $campaign ) ) {
			$campaign['stripe_currency'] = $code;
		} else {
			$out['message'] = __( 'The currency could not be saved — this campaign could not be read.', 'webinar-ignition' );
			return $out;
		}

		update_option( 'webinarignition_campaign_' . $campaign_id, $campaign );
		// The same cache drop the offer run uses (wi_woo_offer_persist()): the next read — in the
		// same request or in the run that follows this one — must see the value, not a stale option.
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( 'webinarignition_campaign_' . $campaign_id, 'options' );
		}

		$out['ok']   = true;
		$out['code'] = $code;
		return $out;
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_ajax_currency' ) ) {
	/**
	 * AJAX: store the campaign's currency (wp_ajax_wi_woo_cta_currency_save).
	 *
	 * Its own endpoint ON PURPOSE: the currency belongs to the campaign, not to the offer preset
	 * (wi_commerce_*). A host who uses the Stripe checkout — a paid webinar, or a price
	 * WebinarIgnition prints — must be able to set it without building an offer, and until
	 * 2026-09-30 the field sat in the editor's paid-webinar block, which a host without paid
	 * webinars (and the whole Free build) never saw.
	 *
	 * The answer names the STORED value, never the typed one — so a refused value can never read
	 * as saved.
	 *
	 * @return void
	 */
	function wi_woo_cta_coupon_ajax_currency() {
		wi_woo_cta_coupon_ajax_guard();

		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( wp_unslash( (string) $_POST['campaign_id'] ) ) : 0;
		if ( $campaign_id < 1 ) {
			wp_send_json_error( array( 'message' => 'Unknown campaign' ), 400 );
		}

		$raw    = isset( $_POST['currency'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['currency'] ) ) : '';
		$result = wi_woo_cta_currency_store( $campaign_id, $raw );
		if ( empty( $result['ok'] ) ) {
			wp_send_json_error(
				array(
					'message' => $result['message'],
					'code'    => 'currency_not_saved',
				),
				400
			);
		}

		wp_send_json_success( array( 'currency' => $result['code'] ) );
	}
}

if ( ! function_exists( 'wi_woo_offer_setup' ) ) {
	/**
	 * THE ONE STEP: put a WooCommerce offer into the room, in one call.
	 *
	 * Everything a host has to bring is one array (see wi_woo_offer_frame_from_input()):
	 * product (link or selection), price, further offers, voucher, time window. This builds the
	 * frame, writes it through the SAME kernel path the console and the chat use
	 * (WI_Capability_Kernel::apply_commerce_frame()), stores the campaign and returns an answer
	 * that is TRUE:
	 *
	 *   ok       — the offer really stands where the participant looks
	 *   status   — placed | blocked_by_host | no_slot
	 *   notice   — one honest sentence (from the SAME builder the console shows)
	 *   next_step— the one thing the host has to do when it was NOT placed ('' otherwise)
	 *
	 * Nothing is claimed that did not happen: a blocked offer has ok=false, and the caller must
	 * report the notice + next_step instead of "done".
	 *
	 * @param int          $campaign_id     Campaign id.
	 * @param array $input           One-step input or a ready commerce frame.
	 * @param bool  $replace_visible Explicit confirmation to replace a host's own evergreen
	 *                               offer box (also read from the input, key 'replace_visible').
	 * @return array {
	 *     @type bool   ok           Offer placed where the participant looks.
	 *     @type string status       placed|blocked_by_host|no_slot|''.
	 *     @type string error        '' | no_campaign|no_kernel|no_reader|missing_shop_url|invalid_shop_url|campaign_not_found|frame_rejected.
	 *     @type string notice       Honest sentence (empty on a hard error).
	 *     @type string next_step    What the host does next ('' when placed).
	 *     @type string cta_html     What now stands in the room ('' when it was blocked).
	 *     @type bool   blocked      Shorthand for blocked_by_host.
	 *     @type string voucher      created|not_here|error|no_window|no_bridge_for_shop|no_shop_configured|host_managed|none.
	 *     @type array  codes        The codes the preset asked for.
	 *     @type array  report       Full kernel report (diagnostics).
	 * }
	 */
	function wi_woo_offer_setup( $campaign_id, $input, $replace_visible = false ) {
		$campaign_id = absint( $campaign_id );
		$input       = is_array( $input ) ? $input : array();

		$out = array(
			'ok'          => false,
			'status'      => '',
			'error'       => '',
			'notice'      => '',
			'next_step'   => '',
			'campaign_id' => $campaign_id,
			'engine'      => '',
			'target'      => '',
			'cta_html'    => '',
			'blocked'     => false,
			'voucher'     => 'none',
			'codes'       => array(),
			'report'      => array(),
		);

		if ( $campaign_id < 1 ) {
			$out['error'] = 'no_campaign';
			return $out;
		}
		if ( ! class_exists( 'WI_Capability_Kernel' ) || ! method_exists( 'WI_Capability_Kernel', 'apply_commerce_frame' ) ) {
			$out['error'] = 'no_kernel';
			return $out;
		}
		if ( ! class_exists( 'WebinarignitionManager' ) ) {
			$out['error'] = 'no_reader';
			return $out;
		}

		$default_url = function_exists( 'wc_get_checkout_url' ) ? (string) wc_get_checkout_url() : '';
		$frame       = wi_woo_offer_frame_from_input( $input, $default_url );
		if ( empty( $frame['url'] ) ) {
			$out['error'] = 'missing_shop_url';
			return $out;
		}

		// #FUND-ohne-host (2026-09-29): the ONE step refuses an address that names no shop BEFORE
		// it writes anything — the console path and the chat path both come through here, so
		// neither can half-process "/checkout/" any more: no CTA whose address resolves against
		// the ROOM's own domain, and (via sync_commerce_coupon(), which refuses the same thing
		// independently) no voucher in the paired shop for a link that can never apply it.
		// #FUND-http-frame: the address is normalized to the SAME value the analysis used, so
		// what was analyzed ("shop.example.com/checkout" → https://…) is what is written.
		$frame['url'] = wi_woo_cta_coupon_analyze_url( (string) $frame['url'] );
		if ( '' === $frame['url'] ) {
			$out['error'] = 'missing_shop_url';
			return $out;
		}
		$frame_parts = wp_parse_url( $frame['url'] );
		if ( empty( $frame_parts['host'] ) ) {
			$out['error']  = 'invalid_shop_url';
			$out['notice'] = __( 'That is not a shop address: it has no domain name, so nothing can be reached from the webinar with it. Enter the full address — for example https://your-shop.example.com/checkout/.', 'webinar-ignition' );
			return $out;
		}

		$campaign = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! is_object( $campaign ) ) {
			$out['error'] = 'campaign_not_found';
			return $out;
		}

		// #FUND2 (2026-09-28): a switch, read strictly — "no"/"false"/"off"/"0" mean NO. Before,
		// `! empty()` made every one of them a YES, so a plain re-run replaced the host's own
		// text while the notice claimed "as you confirmed".
		$replace = wi_woo_cta_coupon_switch_is_on( $replace_visible );
		if ( array_key_exists( 'replace_visible', $input ) ) {
			$replace = wi_woo_cta_coupon_switch_is_on( $input['replace_visible'] );
		}

		$report = WI_Capability_Kernel::apply_commerce_frame( $campaign, $frame, $campaign_id, $replace );
		if ( empty( $report ) ) {
			$out['error'] = 'frame_rejected';
			return $out;
		}

		wi_woo_offer_persist( $campaign_id, $campaign );

		// What stands in the room now: the live slot(s) on a LIVE campaign, the Auto-Webinar offer
		// box OR the new CTA in the Auto-Webinar list on an EVERGREEN one — and NOTHING when it
		// was blocked. #CTA-neu: the kernel now reports the html it really wrote, so this reader
		// cannot drift from the slot/list it landed in.
		$engine    = isset( $report['engine'] ) ? (string) $report['engine'] : 'live';
		$placed    = ! empty( $report['placed'] );
		$candidate = '';
		if ( $placed && ! empty( $report['cta_html'] ) ) {
			$candidate = (string) $report['cta_html'];
		} elseif ( $placed ) {
			if ( 'evergreen' === $engine ) {
				$candidate = isset( $campaign->auto_action_copy ) ? (string) $campaign->auto_action_copy : '';
			} else {
				$slot_key  = isset( $report['slots'][0] ) ? (string) $report['slots'][0] : '1';
				$candidate = ( ! empty( $campaign->live_ctas[ $slot_key ]['response'] ) )
					? (string) $campaign->live_ctas[ $slot_key ]['response']
					: '';
			}
		}

		$out['ok']        = $placed;
		$out['status']    = isset( $report['status'] ) ? (string) $report['status'] : ( $placed ? 'placed' : 'no_slot' );
		$out['notice']    = isset( $report['notice'] ) ? (string) $report['notice'] : '';
		$out['next_step'] = isset( $report['next_step'] ) ? (string) $report['next_step'] : '';
		$out['cta_html']  = $candidate;
		$out['engine']    = $engine;
		$out['target']    = isset( $report['target'] ) ? (string) $report['target'] : '';
		$out['blocked']   = ! empty( $report['blocked_by_host'] );
		$out['report']    = $report;
		$out['voucher']   = wi_woo_cta_coupon_voucher_state( isset( $report['coupon'] ) ? $report['coupon'] : array() );
		$out['codes']     = ( isset( $report['coupon']['codes'] ) && is_array( $report['coupon']['codes'] ) )
			? array_values( array_unique( $report['coupon']['codes'] ) )
			: array();

		return $out;
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_ajax_build' ) ) {
	/**
	 * AJAX: build the offer and put it into the live room (wp_ajax_wi_woo_cta_coupon_build).
	 *
	 * Writes through the SAME kernel path the agent uses (apply_commerce_frame) — the console
	 * and the chat can therefore never describe two different CTAs.
	 *
	 * @return void
	 */
	function wi_woo_cta_coupon_ajax_build() {
		wi_woo_cta_coupon_ajax_guard();

		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( wp_unslash( (string) $_POST['campaign_id'] ) ) : 0;
		if ( $campaign_id < 1 ) {
			wp_send_json_error( array( 'message' => 'Unknown campaign' ), 400 );
		}

		// #waehrung-konsole (2026-09-30): die Waehrung aus dem Feld faehrt mit jedem Lauf und wird
		// VOR dem Bauen gespeichert. Grund (gemessen, nicht geraten): der Lauf liest die Kampagne
		// und schreibt sie danach GANZ zurueck (wi_woo_offer_setup → wi_woo_offer_persist) — ein
		// eigener Speichervorgang des Feldes, der in diesem Moment noch unterwegs ist, wuerde dabei
		// ueberschrieben. Beide Wege gehen durch wi_woo_cta_currency_store(), also durch dieselbe
		// Regel; ein Wert, der keine Waehrung ist, wird hier nicht gespeichert (das Feld selbst hat
		// dem Host die Begruendung schon gesagt) und blockiert das Angebot nie.
		if ( array_key_exists( 'currency', $_POST ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- wi_woo_cta_coupon_ajax_guard() verified the nonce above.
			wi_woo_cta_currency_store(
				$campaign_id,
				sanitize_text_field( wp_unslash( (string) $_POST['currency'] ) )
			);
		}

		// The console PREPARES its own input (POST field names → frame) and then walks the very
		// same ONE STEP the agent walks: one write path, one answer. Nothing here can describe a
		// different outcome than the chat.
		$default_url = function_exists( 'wc_get_checkout_url' ) ? (string) wc_get_checkout_url() : '';
		$frame       = wi_woo_cta_coupon_request_frame( $_POST, $default_url );

		// #FUND3: the explicit "replace the visible offer" click. Only this flag may touch an
		// offer box the host wrote himself — never a plain re-run. #FUND2: read strictly, so
		// "0"/"no"/"off"/"false" really mean no.
		$replace_visible = wi_woo_cta_coupon_switch_is_on(
			isset( $_POST['replace_visible'] ) ? wp_unslash( $_POST['replace_visible'] ) : false
		);

		$setup = wi_woo_offer_setup( $campaign_id, $frame, $replace_visible );

		if ( 'missing_shop_url' === $setup['error'] ) {
			wp_send_json_error(
				array(
					'message'   => __( 'No shop URL: enter your WooCommerce checkout link (e.g. https://your-shop.example.com/checkout/).', 'webinar-ignition' ),
					'code'      => 'missing_shop_url',
				),
				400
			);
		}
		// #FUND-ohne-host (2026-09-29): an address without a host name is not a shop — it is
		// refused before anything is written, and the host reads WHY (one sentence).
		if ( 'invalid_shop_url' === $setup['error'] ) {
			wp_send_json_error(
				array(
					'message' => ( '' !== (string) $setup['notice'] )
						? (string) $setup['notice']
						: __( 'That is not a shop address: it has no domain name. Enter the full address — for example https://your-shop.example.com/checkout/.', 'webinar-ignition' ),
					'code'    => 'invalid_shop_url',
				),
				400
			);
		}
		if ( 'campaign_not_found' === $setup['error'] ) {
			wp_send_json_error( array( 'message' => 'Campaign not found' ), 404 );
		}
		if ( '' !== $setup['error'] ) {
			wp_send_json_error(
				array(
					'message' => __( 'The offer could not be built — check the shop URL and the voucher value.', 'webinar-ignition' ),
					'code'    => $setup['error'],
				),
				400
			);
		}

		$report = $setup['report'];

		// #woo-cta-gefuehrt (E, 2026-09-28): the console shows the offer the run just wrote in its
		// CTA list below and opens it, instead of telling the host to reload ("Statt 'The offer is
		// saved. Reload to see it…' das neue CTA unten sichtbar machen und aufklappen"). For that it
		// needs the slots as the campaign REALLY holds them now — a fresh read AFTER
		// wi_woo_offer_persist() (which dropped the option cache for the same reason), never a
		// slot object the caller assembles itself: what stands in a slot has ONE source, the
		// campaign. Sending it can never claim more than what is stored.
		$wi_woo_cta_fresh = class_exists( 'WebinarignitionManager' )
			? WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id )
			: null;
		$wi_woo_cta_slots = ( is_object( $wi_woo_cta_fresh ) && isset( $wi_woo_cta_fresh->live_ctas ) && ! empty( $wi_woo_cta_fresh->live_ctas ) )
			? (array) $wi_woo_cta_fresh->live_ctas
			: array();

		wp_send_json_success(
			array(
				'cta'     => $setup['cta_html'],
				'report'  => $report,
				'engine'  => $setup['engine'],
				'target'  => $setup['target'],
				// True = the host's own offer box stands untouched; the console offers the
				// explicit replace click instead of overwriting it.
				'blocked' => $setup['blocked'],
				// The three honest states (contract §3b) travel as their own field, so the
				// console can mark a failure instead of only reading a sentence.
				'voucher' => $setup['voucher'],
				'codes'   => $setup['codes'],
				'notice'  => $setup['notice'],
				// What the host has to do when it was NOT placed ('' otherwise).
				'next_step' => $setup['next_step'],
				'placed'    => $setup['ok'],
				// The campaign's slots as they stand AFTER this run (see above) — the console
				// renders the new CTA block from exactly this, so the list below can never show
				// something other than what the room really holds.
				'live_ctas' => $wi_woo_cta_slots,
			)
		);
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_voucher_state' ) ) {
	/**
	 * The voucher's state as words the console can act on (contract §3b):
	 *
	 *   created   — the shop confirmed that a receiver created the code (handled + ok) AND the
	 *               price is actually held by a window. Only then does a discount apply.
	 *   not_here  — the bridge got an answer, but nobody at the shop created the code
	 *               (handled:false — no receiver, or the receiver could not create it). The
	 *               reason says which. The offer goes out WITHOUT a voucher.
	 *   error     — the bridge/shop never answered or failed (ok:false: not connected,
	 *               timeout, refused). The offer goes out WITHOUT a voucher.
	 *   no_window — the voucher was refused on purpose: no webinar window to hold the price in
	 *               (an end is missing and the campaign has no live run). Nothing was created,
	 *               nothing is attached — no silently month-long discount.
	 *   no_bridge_for_shop — the offer points at a shop this site cannot create a voucher in
	 *               (the bridge reaches exactly one shop). Nothing was sent and nothing was
	 *               created anywhere; the offer goes out without a voucher.
	 *   invalid_shop_url — the offer named no shop with a host name at all (a relative address
	 *               such as "/checkout/"). Nothing was created anywhere: a voucher in the paired
	 *               shop could never be applied by that link (#FUND-ohne-host, 2026-09-29).
	 *   code_taken — the code already exists in the host's shop as HIS OWN coupon (not this
	 *               campaign's, no WI marker). The shop left it exactly as it was instead of
	 *               re-writing it into a token coupon (#FUND1); the offer goes out without a
	 *               voucher, and the host either picks another code or confirms the takeover.
	 *   code_other_webinar — the code is the voucher of ANOTHER webinar (#FUND-KLON; the shop's
	 *               'code_foreign_campaign'). It was not reused and not taken over — neither this
	 *               campaign nor the other one lost anything. The offer goes out without a voucher;
	 *               leaving the code field empty makes the next run create a code of its own.
	 *   host_managed — a code the host keeps in his own shop and only referenced here (no value
	 *               was set, so nothing was created). It applies as-is; not a failure.
	 *   none      — no voucher was part of the preset.
	 *
	 * @param array $coupon Coupon part of the report.
	 * @return string created|not_here|error|no_window|no_bridge_for_shop|no_shop_configured|invalid_shop_url|code_taken|code_other_webinar|host_managed|none
	 */
	function wi_woo_cta_coupon_voucher_state( $coupon ) {
		$coupon = is_array( $coupon ) ? $coupon : array();
		if ( ! empty( $coupon['refused'] ) ) {
			$refused = (string) $coupon['refused'];
			if ( 'foreign_shop' === $refused ) {
				return 'no_bridge_for_shop';
			}
			if ( 'no_shop_configured' === $refused ) {
				return 'no_shop_configured';
			}
			// #FUND-ohne-host (2026-09-29): the offer named no shop with a host name at all —
			// its own state, so the console can say it instead of blaming the window.
			if ( 'invalid_shop_url' === $refused ) {
				return 'invalid_shop_url';
			}
			return 'no_window';
		}
		if ( empty( $coupon['codes'] ) ) {
			return 'none';
		}
		// #FUND1: the shop refused to touch a coupon that is not ours. Named for its own reason
		// (and for its own next step), not as a generic "the shop did not create it".
		if ( 'code_not_ours' === (string) ( isset( $coupon['error_code'] ) ? $coupon['error_code'] : '' ) ) {
			return 'code_taken';
		}
		// #FUND-KLON: the code is the voucher of ANOTHER webinar — neither reused nor taken over.
		if ( 'code_foreign_campaign' === (string) ( isset( $coupon['error_code'] ) ? $coupon['error_code'] : '' ) ) {
			return 'code_other_webinar';
		}
		if ( ! empty( $coupon['handled'] ) && ! empty( $coupon['ok'] ) && ! empty( $coupon['usable_codes'] ) ) {
			return 'created';
		}
		if ( ! empty( $coupon['usable_codes'] ) ) {
			// Nothing was created here, but the code is the host's own and it may be used.
			return 'host_managed';
		}
		// A report without the bridge verdict (an older one) still knows whether the bridge
		// was even asked — and a nil report is what "we could not even ask" looks like.
		$bridge_ok = array_key_exists( 'bridge_ok', $coupon )
			? ! empty( $coupon['bridge_ok'] )
			: ( ! empty( $coupon['attempted'] ) && ( ! empty( $coupon['ok'] ) || ! empty( $coupon['sent'] ) ) );
		return $bridge_ok ? 'not_here' : 'error';
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_window_sentence' ) ) {
	/**
	 * One sentence naming the window a created voucher is actually held to (#woo-cta-window).
	 *
	 * The host must be able to read WHEN the price holds — a coupon whose validity he cannot
	 * see is the "silently longer than thought" case. Times are shown in the site's own clock.
	 *
	 * @param array $coupon Coupon part of the report.
	 * @return string '' when the window is unknown (older report).
	 */
	function wi_woo_cta_coupon_window_sentence( $coupon ) {
		$coupon = is_array( $coupon ) ? $coupon : array();
		$start  = isset( $coupon['window_start_ts'] ) ? (int) $coupon['window_start_ts'] : 0;
		$end    = isset( $coupon['window_end_ts'] ) ? (int) $coupon['window_end_ts'] : 0;
		if ( $end < 1 ) {
			return '';
		}
		$source = isset( $coupon['window_source'] ) ? (string) $coupon['window_source'] : '';
		$from   = $start > 0 ? wp_date( 'Y-m-d H:i', $start ) : '';
		$to     = wp_date( 'Y-m-d H:i', $end );
		if ( 'webinar' === $source || 'host+webinar' === $source ) {
			return sprintf(
				/* translators: 1: start date, 2: end date */
				__( 'The webinar window holds the price: %1$s to %2$s.', 'webinar-ignition' ),
				'' !== $from ? $from : __( 'webinar start', 'webinar-ignition' ),
				$to
			);
		}
		return sprintf(
			/* translators: 1: start date, 2: end date */
			__( 'Valid %1$s to %2$s.', 'webinar-ignition' ),
			'' !== $from ? $from : __( 'now', 'webinar-ignition' ),
			$to
		);
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_campaign_hint' ) ) {
	/**
	 * The honest line when the shop holds MORE THAN ONE voucher for this campaign (#FUND1).
	 *
	 * Two vouchers of one campaign used to be applied together — WooCommerce combines coupons
	 * (`individual_use` is off by default), so two 50 % codes took 75 % off and two 100 % codes
	 * made the order free. And nobody saw it: the success banner of OUR OWN application is muted,
	 * so the shop's coupon list was the only place the second voucher was visible at all. The
	 * applying pass now applies exactly ONE (the one the CTA names, else the newest), and this
	 * sentence is what makes the state visible to the host instead of letting it happen silently.
	 *
	 * The count comes from the SHOP'S own answer ('campaign_voucher_count', filled by
	 * wi_woo_cta_coupon_handle_create_coupon() after it wrote the coupon) — this site never guesses
	 * about the other side's shop.
	 *
	 * @param array    $coupon Coupon part of the report.
	 * @param string[] $codes  Codes that went into the offer URL (what the buyer's price is built from).
	 * @return string '' when the shop holds one voucher or none, or said nothing.
	 */
	function wi_woo_cta_coupon_campaign_hint( $coupon, $codes = array() ) {
		$coupon = is_array( $coupon ) ? $coupon : array();
		$count  = 0;
		$all    = array();
		if ( isset( $coupon['results'] ) && is_array( $coupon['results'] ) ) {
			foreach ( $coupon['results'] as $one_result ) {
				if ( ! is_array( $one_result ) || empty( $one_result['result'] ) || ! is_array( $one_result['result'] ) ) {
					continue;
				}
				$one = $one_result['result'];
				if ( isset( $one['campaign_voucher_count'] ) ) {
					$count = max( $count, absint( $one['campaign_voucher_count'] ) );
				}
				if ( ! empty( $one['campaign_voucher_codes'] ) && is_array( $one['campaign_voucher_codes'] ) ) {
					foreach ( $one['campaign_voucher_codes'] as $one_code ) {
						$one_code = trim( (string) $one_code );
						if ( '' !== $one_code ) {
							$all[ $one_code ] = true;
						}
					}
				}
			}
		}
		$all = array_keys( $all );
		if ( $count < 2 && count( $all ) < 2 ) {
			return '';
		}
		$count = max( $count, count( $all ) );
		$used  = array();
		foreach ( (array) $codes as $one_code ) {
			$one_code = trim( (string) $one_code );
			if ( '' !== $one_code ) {
				$used[ $one_code ] = true;
			}
		}
		$used = array_keys( $used );
		if ( ! empty( $used ) ) {
			return sprintf(
				/* translators: 1: number of voucher codes the shop holds for this webinar, 2: the codes, 3: the code the offer uses */
				__( 'Careful: your shop holds %1$d voucher codes for this webinar (%2$s). Only ONE of them ever applies to a purchase — the offer uses %3$s, the other code(s) stay unused, so the discount can never be taken twice.', 'webinar-ignition' ),
				$count,
				implode( ', ', $all ),
				implode( ', ', $used )
			);
		}
		return sprintf(
			/* translators: 1: number of voucher codes the shop holds for this webinar, 2: the codes */
			__( 'Careful: your shop holds %1$d voucher codes for this webinar (%2$s). Only ONE of them applies to a purchase — never two — so the discount cannot be taken twice.', 'webinar-ignition' ),
			$count,
			implode( ', ', $all )
		);
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_voucher_sentence' ) ) {
	/**
	 * The voucher's verdict as one honest sentence for the console (contract §3b) — plus, when it
	 * applies, the honest line about MORE THAN ONE voucher of this campaign in the shop
	 * (#FUND1-Doppelrabatt, wi_woo_cta_coupon_campaign_hint()).
	 *
	 * @param array    $coupon Coupon part of the report.
	 * @param string[] $codes  Codes as configured (for the message).
	 * @return string '' when no voucher was part of the preset and the shop said nothing.
	 */
	function wi_woo_cta_coupon_voucher_sentence( $coupon, $codes = array() ) {
		$sentence = wi_woo_cta_coupon_voucher_sentence_plain( $coupon, $codes );
		$hint     = wi_woo_cta_coupon_campaign_hint( $coupon, $codes );
		if ( '' === $hint ) {
			return $sentence;
		}
		return ( '' === $sentence ) ? $hint : $sentence . ' ' . $hint;
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_voucher_sentence_plain' ) ) {
	/**
	 * The voucher state as the one sentence it is — WITHOUT the "more than one voucher" line.
	 *
	 * It is a sentence of its own so the SAME truth is told when the offer box was the host's
	 * own and the offer was therefore not placed: the voucher state does not depend on where
	 * the CTA went. "The offer still works" was the wrong sentence — the offer works, but the
	 * DISCOUNT only works once the shop really holds the code.
	 *
	 * Called through wi_woo_cta_coupon_voucher_sentence() by every surface (the console notice and
	 * the agent's sentence), so nothing that shows the host a state has to remember the hint.
	 *
	 * @param array    $coupon Coupon part of the report.
	 * @param string[] $codes  Codes as configured (for the message).
	 * @return string '' when no voucher was part of the preset.
	 */
	function wi_woo_cta_coupon_voucher_sentence_plain( $coupon, $codes = array() ) {
		$coupon = is_array( $coupon ) ? $coupon : array();
		$codes  = is_array( $codes ) ? $codes : array();
		$list   = implode( ', ', $codes );
		switch ( wi_woo_cta_coupon_voucher_state( $coupon ) ) {
			case 'created':
				$sentence = sprintf(
					/* translators: %s: comma separated voucher codes that the shop created */
					_n( 'Code created: %s.', 'Codes created: %s.', count( $codes ), 'webinar-ignition' ),
					$list
				);
				// #FUND-KLON: the code stored on this campaign belonged to ANOTHER webinar (a clone
				// inherits its parent's preset) and was not reused — say it, in one sentence, right
				// next to the code that WAS created. Silently minting a second code would look like
				// the shop growing a coupon per click for no reason.
				if ( ! empty( $coupon['code_replaced'] ) ) {
					$sentence .= ' ' . sprintf(
						/* translators: %s: the voucher code that belongs to another webinar and was not reused */
						__( 'The code %s stored on this campaign belongs to another webinar\'s voucher — it was not reused; the code above was created for this webinar.', 'webinar-ignition' ),
						(string) $coupon['code_replaced']
					);
				}
				$window_line = wi_woo_cta_coupon_window_sentence( $coupon );
				if ( '' !== $window_line ) {
					$sentence .= ' ' . $window_line;
				}
				return $sentence;
			case 'host_managed':
				return sprintf(
					/* translators: %s: comma separated voucher codes the host keeps in his shop */
					__( 'Your own code %s is used as-is — it is yours in the shop, nothing was created here.', 'webinar-ignition' ),
					$list
				);
			case 'code_taken':
				// #FUND1: the host's OWN coupon already carries this code. It was NOT rewritten
				// (that would silently break it for all his other customers) — say so, and name
				// both ways forward. Before, this path answered "Code created".
				return sprintf(
					/* translators: %s: comma separated voucher codes that already exist in the host's shop */
					__( 'Your coupon %s already exists in your shop and was left exactly as it is — it is not this webinar\'s coupon, so nothing of yours was changed and the offer goes out WITHOUT a voucher. Choose a different code, or confirm that WebinarIgnition may take that coupon over.', 'webinar-ignition' ),
					$list
				);
			case 'code_other_webinar':
				// #FUND-KLON: the code is the voucher of ANOTHER webinar (a clone inherited it).
				// Neither reused nor taken over — the other webinar keeps its voucher, and this one
				// gets its own code as soon as the field is left empty.
				return sprintf(
					/* translators: %s: comma separated voucher codes that belong to another webinar */
					__( 'The code %s is another webinar\'s voucher — it was NOT reused and was NOT taken over, so nothing of that webinar was changed. The offer goes out WITHOUT a voucher. Leave the voucher-code field empty and press again: a new code for this webinar is created automatically.', 'webinar-ignition' ),
					$list
				);
			case 'no_window':
				// #woo-cta-window (2026-09-28, Tobias): the reason already says WHY (and names the
				// one thing that would change it) — the sentence states the consequence instead of
				// telling the host off. On a LIVE campaign this case no longer happens at all: an
				// empty window is filled from the webinar's own run.
				return sprintf(
					/* translators: %s: reason the voucher was refused */
					__( 'No voucher created: %s. The offer goes out WITHOUT a voucher, so no discount applies.', 'webinar-ignition' ),
					(string) ( isset( $coupon['reason'] ) ? $coupon['reason'] : '' )
				);
			case 'no_bridge_for_shop':
				return sprintf(
					/* translators: %s: reason the voucher was refused */
					__( 'No voucher created: %s. The offer goes out WITHOUT a voucher, so no discount applies — a voucher has to live in the shop the offer points at.', 'webinar-ignition' ),
					(string) ( isset( $coupon['reason'] ) ? $coupon['reason'] : '' )
				);
			case 'no_shop_configured':
				return sprintf(
					/* translators: %s: reason the voucher was refused */
					__( 'No voucher created: %s. The offer goes out WITHOUT a voucher, so no discount applies — this is a setup step, not a setting on the offer: pair your shop with this site, then press again.', 'webinar-ignition' ),
					(string) ( isset( $coupon['reason'] ) ? $coupon['reason'] : '' )
				);
			case 'not_here':
				return sprintf(
					/* translators: 1: comma separated voucher codes, 2: reason */
					__( 'No discount applies: the shop did NOT create the code (%1$s; %2$s) — the offer goes out without a voucher.', 'webinar-ignition' ),
					$list,
					(string) ( isset( $coupon['reason'] ) ? $coupon['reason'] : '' )
				);
			case 'error':
				return sprintf(
					/* translators: 1: comma separated voucher codes, 2: reason the bridge or the shop reported */
					__( 'No discount applies: the voucher could not be created (%1$s; %2$s) — the offer goes out without a voucher.', 'webinar-ignition' ),
					$list,
					(string) ( isset( $coupon['reason'] ) ? $coupon['reason'] : '' )
				);
			default:
				if ( ! empty( $coupon['reason'] ) ) {
					return sprintf(
						/* translators: %s: reason no voucher was part of the preset */
						__( 'No voucher created (%s).', 'webinar-ignition' ),
						(string) $coupon['reason']
					);
				}
				return '';
		}
	}
}

if ( ! function_exists( 'wi_woo_cta_coupon_build_notice' ) ) {
	/**
	 * Honest one-line result for the console: what stands in the room, and the REAL state of
	 * the voucher. A dispatched-but-unanswered request never reads as "created" — the three
	 * states are spelled out (contract §3b).
	 *
	 * @param array $report Report from apply_commerce_frame().
	 * @return string
	 */
	function wi_woo_cta_coupon_build_notice( $report ) {
		$report   = is_array( $report ) ? $report : array();
		$products = isset( $report['products'] ) && is_array( $report['products'] ) ? count( $report['products'] ) : 0;
		$coupon   = isset( $report['coupon'] ) && is_array( $report['coupon'] ) ? $report['coupon'] : array();
		$codes    = isset( $coupon['codes'] ) && is_array( $coupon['codes'] ) ? array_values( array_unique( $coupon['codes'] ) ) : array();
		$evergreen = ( 'evergreen' === ( isset( $report['engine'] ) ? $report['engine'] : 'live' ) );
		$voucher_sentence = wi_woo_cta_coupon_voucher_sentence( $coupon, $codes );

		// #FUND3 (2026-09-28): the room itself cannot show a CTA — its live CTA core only runs
		// while "Live participant statistics" is not 'disabled'. Nothing was written, and the
		// host's way forward is not "replace the visible offer" (there is no visible offer) but
		// switching that setting back on. Said here in one honest sentence.
		if ( ! empty( $report['room_cta_off'] ) ) {
			$message = __( 'The live room never shows an offer right now: "Live participant statistics" is set to "disabled", which switches the room\'s CTA slots off — so the WooCommerce offer was NOT placed and nothing in the room was changed.', 'webinar-ignition' );
			if ( '' !== $voucher_sentence ) {
				$message .= ' ' . $voucher_sentence;
			}
			return $message;
		}

		// #FUND3: name the box the participant actually sees — and say plainly when it was
		// NOT touched because it is the host's own.
		if ( ! empty( $report['blocked_by_host'] ) ) {
			$message = $evergreen
				? __( 'Your Auto-Webinar offer box is already written by you, and a further CTA would not be shown on this webinar — so the WooCommerce offer was NOT placed and nothing of yours was overwritten.', 'webinar-ignition' )
				: __( 'Every CTA slot already carries a CTA of your own, so the WooCommerce offer was NOT placed — nothing of yours was overwritten.', 'webinar-ignition' );
			if ( ! empty( $report['offer_excerpt'] ) ) {
				$message .= ' ' . sprintf(
					/* translators: %s: short preview of the text the host wrote */
					__( 'What stands there now: “%s”.', 'webinar-ignition' ),
					(string) $report['offer_excerpt']
				);
			}
			$message .= ' ' . ( $evergreen
				? __( 'Press "Replace the visible offer" if the WooCommerce offer should go there instead.', 'webinar-ignition' )
				: __( 'Delete a CTA you no longer need, or press "Replace the visible offer" to put the offer into CTA 1.', 'webinar-ignition' ) );
			if ( ! empty( $report['stale_cta_cleared'] ) ) {
				// #FUND4: an earlier attempt's record was removed — it no longer was what the
				// room shows. Named, not hidden: a field that disappeared is a change too.
				$message .= ' ' . __( 'The offer recorded by an earlier attempt was cleared from the record — it is not in the room.', 'webinar-ignition' );
			}
			if ( '' !== $voucher_sentence ) {
				// The voucher verdict is told here too: it does not depend on where the CTA went.
				$message .= ' ' . $voucher_sentence;
			}
			return $message;
		}

		$message = __( 'Offer is in the room.', 'webinar-ignition' );
		if ( $products > 0 ) {
			$message = sprintf(
				/* translators: %d: number of products in the offer */
				_n( 'Offer is in the room (%d product).', 'Offer is in the room (%d products).', $products, 'webinar-ignition' ),
				$products
			);
		}
		if ( $evergreen ) {
			// #CTA-neu: three different things may have happened — say which, plainly. The BOX the
			// participant sees (auto_action_copy) and the CTA LIST (additional_autoactions) are not
			// the same place, and the reused/new flag alone cannot tell them apart.
			$evergreen_in_list = ( 'additional_autoactions' === (string) ( $report['target'] ?? '' ) );
			if ( ! empty( $report['new_cta'] ) ) {
				$message .= ' ' . sprintf(
					/* translators: %s: the number of the CTA in the Auto-Webinar CTA list */
					__( 'It was added as a new CTA (CTA %s) next to your own offer text — that text was not changed.', 'webinar-ignition' ),
					(string) ( isset( $report['cta_index'] ) && (int) $report['cta_index'] > 0 ? (int) $report['cta_index'] : '?' )
				);
				if ( '' !== (string) ( isset( $report['cta_reveal_time'] ) ? $report['cta_reveal_time'] : '' ) ) {
					$message .= ' ' . sprintf(
						/* translators: %s: the time the new CTA shows from */
						__( 'It shows from %s, like your offer.', 'webinar-ignition' ),
						(string) $report['cta_reveal_time']
					);
				}
			} elseif ( $evergreen_in_list ) {
				$message .= ' ' . sprintf(
					/* translators: %s: the number of the CTA in the Auto-Webinar CTA list */
					__( 'Your existing WooCommerce CTA %s in the Auto-Webinar CTA list was updated — no second CTA was added.', 'webinar-ignition' ),
					(string) ( isset( $report['cta_index'] ) && (int) $report['cta_index'] > 0 ? (int) $report['cta_index'] : '?' )
				);
			} elseif ( ! empty( $report['reused_existing'] ) ) {
				$message .= ' ' . __( 'That was your existing WooCommerce offer in the Auto-Webinar offer box, so it was updated — no second CTA was added.', 'webinar-ignition' );
			} else {
				$message .= ' ' . __( 'It sits in the Auto-Webinar offer box — the box a participant of an automated webinar really sees.', 'webinar-ignition' );
			}
			if ( ! empty( $report['reveal_time_added'] ) ) {
				$message .= ' ' . __( 'No reveal time was set, so it shows from 00:00; set a time to move it.', 'webinar-ignition' );
			}
			if ( ! empty( $report['replaced_host_offer'] ) ) {
				$message .= ' ' . __( 'Your previous offer text was replaced as you confirmed.', 'webinar-ignition' );
			}
		} elseif ( ! empty( $report['target'] ) ) {
			// The console names the slot as a plain number — 'live_ctas.2' is the report's key,
			// not a phrase a host should read.
			$slot_label = (string) $report['target'];
			if ( 0 === strpos( $slot_label, 'live_ctas.' ) ) {
				$slot_label = substr( $slot_label, 10 );
			}
			if ( ! empty( $report['reused_existing'] ) ) {
				$message .= ' ' . sprintf(
					/* translators: %s: the live CTA number that was updated */
					__( 'Your existing WooCommerce offer in live CTA %s was updated — no second CTA was added.', 'webinar-ignition' ),
					$slot_label
				);
			} else {
				$message .= ' ' . sprintf(
					/* translators: %s: the live CTA number that was filled */
					__( 'It sits in live CTA %s.', 'webinar-ignition' ),
					$slot_label
				);
			}
		}

		if ( '' !== $voucher_sentence ) {
			$message .= ' ' . $voucher_sentence;
		}

		if ( ! empty( $report['skipped'] ) ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of products that found no free CTA slot */
				_n( '%d further product found no free CTA slot and stays saved.', '%d further products found no free CTA slot and stay saved.', (int) $report['skipped'], 'webinar-ignition' ),
				(int) $report['skipped']
			);
		}
		return $message;
	}
}

add_action( 'wp_ajax_wi_woo_cta_coupon_products', 'wi_woo_cta_coupon_ajax_products' );
add_action( 'wp_ajax_wi_woo_cta_coupon_analyze', 'wi_woo_cta_coupon_ajax_analyze' );
add_action( 'wp_ajax_wi_woo_cta_coupon_build', 'wi_woo_cta_coupon_ajax_build' );
// #waehrung-konsole (2026-09-30): the currency field's own save — see the handler for why this is
// its own endpoint instead of a key in the offer frame.
add_action( 'wp_ajax_wi_woo_cta_currency_save', 'wi_woo_cta_coupon_ajax_currency' );

// ───────────────────────────────────────────────────────────────────────────────
// THE OFFER CARD — "only this offer, and as compact as he wants it"
// (#K1-related / #K2-offer-card, Tobias 2026-09-30)
// ───────────────────────────────────────────────────────────────────────────────
//
// What the participant sees inside the offer frame is a real page of THIS shop: the product page
// the room's frame loads. Measured on the demo shop (2026-09-30, block theme Twenty Twenty-Five,
// WooCommerce 11.1.2): that page carries, besides the product itself, the shop's "Related
// products" block (WooCommerce's own `woocommerce-blocks/related-products` pattern) and the
// "Description" tab — the LONG description. Tobias:
//
//   "Wenn es irgendwie möglich wäre, die related Produkte raus — damit man eins nach dem anderen
//    verkaufen kann. Und vielleicht auch nur Bild und Kurzbeschreibung statt der langen
//    Beschreibung ... die Option, die lange Beschreibung auszublenden, damit diese Offer kompakt
//    in einem Bild bleibt."
//
// So there are exactly two switches, and both are decided by the address the frame loads, never
// globally:
//
//   wi_offer=1     the room built this address for an offer frame (set by the kernel,
//                  commerce_offer_view_marker()). "Related products" stays hidden — the offer is
//                  the only thing to buy on that page.
//   wi_card=short  the host asked for the compact card (#K2-offer-card, the panel's switch). The
//                  long description (and, in the same block, the reviews tab) stays hidden;
//                  picture, short text, price and button stay.
//
// Both markers are remembered in the WooCommerce session (like the token), because WooCommerce
// redirects the frame after "Add to cart" to an address WITHOUT our query: without the session the
// participant would look at the long page again one click later. A shop WITHOUT WebinarIgnition
// simply ignores both parameters — the offer then looks exactly as it did before. Nothing is
// changed on any other page of the shop: outside an offer frame the context is empty and every
// filter below returns immediately.

if ( ! function_exists( 'wi_offer_card_markers' ) ) {
	/**
	 * The two markers as they stand in THIS request's query string.
	 *
	 * Only the values the kernel writes are recognised: `wi_offer=1` and `wi_card=short`. Anything
	 * else is "no marker" — an unknown value must not switch a shop's product page into our shape.
	 *
	 * @return array{frame:bool,short:bool}
	 */
	function wi_offer_card_markers() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page context, no write.
		$marker = isset( $_GET['wi_offer'] ) ? sanitize_key( wp_unslash( (string) $_GET['wi_offer'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$card = isset( $_GET['wi_card'] ) ? sanitize_key( wp_unslash( (string) $_GET['wi_card'] ) ) : '';
		return array(
			'frame' => ( '' !== $marker ),
			'short' => ( 'short' === $card ),
		);
	}
}

if ( ! function_exists( 'wi_offer_card_session_get' ) ) {
	/**
	 * The remembered markers of this shopping session (empty array when there are none).
	 *
	 * @return array{frame?:mixed,short?:mixed}
	 */
	function wi_offer_card_session_get() {
		if ( ! function_exists( 'WC' ) || ! WC() || ! isset( WC()->session ) || ! WC()->session ) {
			return array();
		}
		$stored = WC()->session->get( 'wi_offer_card' );
		return is_array( $stored ) ? $stored : array();
	}
}

if ( ! function_exists( 'wi_offer_card_capture' ) ) {
	/**
	 * Remember the markers for the rest of the shopping session (wp_loaded).
	 *
	 * Runs before any page is rendered, so the very request that carries the marker already knows
	 * about it — and every later request of the same session (the redirect WooCommerce sends after
	 * "Add to cart") knows it too. A session that is not there yet (WooCommerce absent, REST,
	 * CLI) simply keeps the query's answer for this one request.
	 */
	function wi_offer_card_capture() {
		$now = wi_offer_card_markers();
		if ( empty( $now['frame'] ) && empty( $now['short'] ) ) {
			return;
		}
		if ( ! function_exists( 'WC' ) || ! WC() || ! isset( WC()->session ) || ! WC()->session ) {
			return;
		}
		$stored = wi_offer_card_session_get();
		if ( ! empty( $now['frame'] ) ) {
			$stored['frame'] = 1;
		}
		if ( ! empty( $now['short'] ) ) {
			$stored['short'] = 1;
		}
		WC()->session->set( 'wi_offer_card', $stored );
	}
}

if ( ! function_exists( 'wi_offer_card_context' ) ) {
	/**
	 * Is this request one of OUR offer frames — and does the host want the compact card?
	 *
	 * The ONE reader every filter below asks (and the honest reason why nothing of the shop's own
	 * pages changes): `frame` is true only because the room put our marker into the address, and
	 * `short` only because the host ticked the switch for this campaign. Computed once per request.
	 *
	 * @return array{frame:bool,short:bool}
	 */
	function wi_offer_card_context() {
		static $context = null;
		if ( null !== $context ) {
			return $context;
		}
		$now   = wi_offer_card_markers();
		$store = wi_offer_card_session_get();
		$context = array(
			'frame' => ( ! empty( $now['frame'] ) || ! empty( $store['frame'] ) ),
			'short' => ( ! empty( $now['short'] ) || ! empty( $store['short'] ) ),
		);
		return $context;
	}
}

if ( ! function_exists( 'wi_offer_card_is_product_page' ) ) {
	/**
	 * The offer frame only ever shows a PRODUCT page, so the removals below are held to one.
	 *
	 * A shop page, a cart or the checkout must never lose a block because a marker happened to be
	 * in the address — the marker alone is not enough. `is_product()` is the shop's own answer
	 * (`function_exists` guard for a site without WooCommerce, where there is nothing to shape).
	 *
	 * @return bool
	 */
	function wi_offer_card_is_product_page() {
		return function_exists( 'is_product' ) && is_product();
	}
}

if ( ! function_exists( 'wi_offer_card_filter_blocks' ) ) {
	/**
	 * Take the shop's own recommendation and the long description out of the framed product page.
	 *
	 * Measured on the demo shop (block theme, WooCommerce 11.1.2): the "Related products" section
	 * is WooCommerce's own pattern and arrives as ONE `woocommerce/product-collection` block — the
	 * heading, the notice area and the product grid all live INSIDE it, so returning an empty string
	 * removes the whole block, not just the grid. The long description sits in
	 * `woocommerce/product-details` (the "Description"/"Reviews" tabs), no matter what the theme did
	 * with the template.
	 *
	 * Every other block is handed back untouched — this filter only ever DELETES two blocks, never
	 * rewrites one, so nothing of the host's own page can be changed by it.
	 *
	 * @param string $block_html Rendered block.
	 * @param array  $block      Parsed block.
	 * @return string
	 */
	function wi_offer_card_filter_blocks( $block_html, $block ) {
		if ( ! is_array( $block ) || empty( $block['blockName'] ) ) {
			return $block_html;
		}
		$context = wi_offer_card_context();
		if ( empty( $context['frame'] ) || ! wi_offer_card_is_product_page() ) {
			return $block_html;
		}
		$name = (string) $block['blockName'];

		// #K1-related: "damit man eins nach dem anderen verkaufen kann."
		if ( 'woocommerce/product-collection' === $name ) {
			return '';
		}
		// #K2-offer-card: the long description (it shares its block with the reviews tab).
		if ( ! empty( $context['short'] ) && 'woocommerce/product-details' === $name ) {
			return '';
		}
		return $block_html;
	}
}

if ( ! function_exists( 'wi_offer_card_filter_classic_template' ) ) {
	/**
	 * The same two removals for a shop whose product page is NOT built from blocks.
	 *
	 * A classic theme renders the product page through WooCommerce's own hooks — the long
	 * description through `woocommerce_output_product_data_tabs` (priority 10 of
	 * `woocommerce_after_single_product_summary`) and the recommendations through
	 * `woocommerce_output_related_products` (priority 20). Both are removed by NAME, so this works
	 * exactly like the block path and nothing else of the template is touched. A block theme never
	 * calls these hooks, so the two paths cannot both fire.
	 */
	function wi_offer_card_filter_classic_template() {
		$context = wi_offer_card_context();
		if ( empty( $context['frame'] ) || ! wi_offer_card_is_product_page() ) {
			return;
		}
		remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_related_products', 20 );
		if ( ! empty( $context['short'] ) ) {
			remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_product_data_tabs', 10 );
		}
	}
}

add_action( 'wp_loaded', 'wi_offer_card_capture', 20 );
add_action( 'wp', 'wi_offer_card_filter_classic_template', 20 );
add_filter( 'render_block', 'wi_offer_card_filter_blocks', 10, 2 );
