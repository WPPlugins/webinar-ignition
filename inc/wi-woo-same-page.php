<?php
/**
 * WI — a WooCommerce offer ON THE SAME PAGE as the live room, WITHOUT an iframe.
 *
 * Origin: every offer a WI room ever sold ran inside an `[advanced_iframe]` — the shop lived in a
 * frame, the room around it. Since 2026-10-16 a CTA content may instead carry a WooCommerce
 * shortcode DIRECTLY (`[woocommerce_checkout]`, `[woocommerce_cart]`), and the checkout then stands
 * in the room itself. That is only possible when the room and the shop are the SAME installation:
 * no second domain, no bridge, no framed document, no cross-site cookie — the same WordPress, the
 * same WooCommerce, the same session. A shop on ANOTHER domain keeps using inc/wi-iframe-checkout.php
 * and is not touched by this file.
 *
 * Two facts of the classic checkout drive everything in here (both were measured while building it):
 *
 *   1. `WC()->cart->is_empty()` → the checkout prints NO order review and NO submit button at all:
 *      WooCommerce's shortcode returns early (WC_Shortcode_Checkout::checkout() → `return;`), so the
 *      participant would look at an empty offer field instead of a checkout. (Measured 2026-10-16: the
 *      shortcode rendered 78 characters with an empty cart and 22,894 with a product in it. The
 *      `wc_template_redirect()` redirect does NOT apply here — the room page is not the shop's checkout
 *      page, so nobody is thrown out; the field simply stays empty.)
 *   2. The submit button exists exactly then. With the product in the cart the checkout draws itself
 *      completely — order review, payment methods and `#place_order` — and our own button is appended to
 *      that one through `woocommerce_order_button_html`.
 *
 * Both are answered without any WooCommerce setting and without a second order path: a cheap, validated
 * cart filler (the product ids are checked with WooCommerce itself before anything is added —
 * `is_purchasable()`, and a variable product without a chosen variation is skipped instead of throwing;
 * see wi_woo_same_page_add_wanted_to_cart()) makes the cart non-empty for exactly this one render. The
 * ids travel as a WISH, never as a purchase: what a product costs, whether it may be bought at all,
 * which shipping and which payment apply, and whether an order is placed are questions WooCommerce
 * answers alone.
 *
 * Everything in here is bound to the guarded window: the WooCommerce questions above are asked
 * DURING our `do_shortcode()` of a CTA (wi_woo_same_page_in_ours_cta()). Outside that window —
 * which is every ordinary page of the shop — not one line of this file changes anything.
 *
 * Two consequences of the payload path had to be answered as well, both measured 2026-10-16 against
 * WooCommerce 11.1.2:
 *
 *   - The live-CTAs payload loop rebuilds `showHTML` from `response` on its own
 *     (inc/callback.php, wi_build_live_ctas_payload_shared()). Writing into the render copy of
 *     `live_ctas[$slot]['showHTML']` would therefore be overwritten before the room ever sees it.
 *     The rendered checkout is handed over in the ONE place the loop does not rebuild: the CTA's
 *     own `response` field of the copy, which every reader treats as the fallback body
 *     (`cta.showHTML || cta.response`). It is passed on the RENDERED markup, not as the shortcode:
 *     the candidate search below therefore accepts both forms
 *     (wi_woo_same_page_cta_has_woo_shortcode()).
 *   - The shared payload is cached for 30 seconds in a transient, and the builder, and with it the
 *     cart fill, only runs on a cache MISS. A cache hit would show one visitor the checkout of
 *     another request, with an empty cart of his own. All THREE cache points of that payload are
 *     therefore switched off for such a campaign: the shared transient in
 *     wi_get_live_ctas_shared_payload_cached(), the shared endpoint, and the lead-aware poll's own
 *     cache (wi_woo_same_page_campaign_needs_fresh_render(), read by inc/callback.php). The marker
 *     wi_woo_same_page_payload_needs_render() is the request-local twin of that test.
 *
 * Where the sale is counted: on the bridge path (a shop on ANOTHER domain) an order is attributed to its
 * campaign through the signed token. Here there is no second domain, so the cart itself carries the
 * attribution: the moment the offer enters the cart, the campaign is written onto the WooCommerce
 * session (wi_woo_same_page_mark_cart_as_offered()), and the order is stamped from it while the cart it
 * was written for still holds the campaign's own offer product
 * (wi_woo_same_page_cart_holds_campaign_offer()). The booking itself uses the house's own storage
 * (wi_bridge_sales_record()/wi_bridge_sales_mark_paid()), so both paths end up in ONE sales line.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_woo_same_page_flag' ) ) {
	/**
	 * The one and only place the "our CTA is being rendered right now" flag lives.
	 *
	 * Why a holder instead of a `static` in the getter and another in the setter: PHP keeps a
	 * function's `static` variable per function, so two separate statics could never see each
	 * other — the setter would write into its own storage and the getter would always read its own
	 * untouched `false`. The state therefore exists exactly once, and getter and setter are thin
	 * doors onto it.
	 *
	 * @param bool|null $set Null reads the flag, true/false writes it.
	 * @return bool The flag as it is AFTER the call.
	 */
	function wi_woo_same_page_flag( $set = null ) {
		static $flag = false;
		if ( null !== $set ) {
			$flag = (bool) $set;
		}
		return (bool) $flag;
	}
}

if ( ! function_exists( 'wi_woo_same_page_in_ours_cta' ) ) {
	/**
	 * Is WooCommerce being asked from INSIDE our own CTA render right now?
	 *
	 * The flag lives for exactly one `do_shortcode()` call of a CTA: it is switched on before the
	 * CTA content is rendered and switched off in the matching `finally`
	 * (wi_woo_same_page_render_cta()). Everything that hangs off the flag is therefore automatically
	 * limited to the one page that really shows our offer — without the flag this file would rebuild
	 * the REAL shop (foreign pages included), which is forbidden.
	 *
	 * @return bool
	 */
	function wi_woo_same_page_in_ours_cta() {
		return wi_woo_same_page_flag();
	}
}

if ( ! function_exists( 'wi_woo_same_page_set_ours_cta' ) ) {
	/**
	 * Switch the guard on (true) or off (false).
	 *
	 * Only two places ever call this: the render loop in wi_woo_same_page_render_cta() switches it
	 * on and its `finally` switches it back off, and the `do_shortcode_tag` guard keeps it standing
	 * for the inner shortcode round (wi_woo_same_page_wrap_shortcode()).
	 *
	 * @param bool $on True inside our CTA render, false outside of it.
	 * @return void
	 */
	function wi_woo_same_page_set_ours_cta( $on ) {
		wi_woo_same_page_flag( (bool) $on );
	}
}

if ( ! function_exists( 'wi_woo_same_page_wanted' ) ) {
	/**
	 * The products the CTA asks for.
	 *
	 * Order of sources, and the order is the point (FUND-13, Prüfer 2026-10-16): the campaign's OWN
	 * configured products come FIRST. They are what the order stamp later recognises
	 * (wi_woo_same_page_cart_holds_campaign_offer()) — were they only the fallback, a link with
	 * `?wi_woo_same_cart=<something else>` would fill the cart with products that the guard then refuses,
	 * and the sale would never be counted. The URL is therefore an ADDITION, not the leading source.
	 *
	 * `?wi_woo_same_cart=12,34` adds more products: comma separated numbers, each through absint()
	 * (anything that is not a number becomes 0 and falls out), duplicates dropped, capped at ten different
	 * ids — more than ten is not an offer any more, it is an attack surface.
	 *
	 * A visitor of an ordinary shop page never reaches this point
	 * (wi_woo_same_page_is_room_request()), so the campaign's list cannot leak into the rest of the shop.
	 *
	 * @return int[] Product ids, at most ten, campaign offer first.
	 */
	function wi_woo_same_page_wanted() {
		$wanted = array();

		// #eins-nach-dem-anderen (Tobias 2026-10-16 abends, bindend): "Aber er sieht immer nur EIN
		// Produkt nach dem anderen ... Das ist bei Default ganz schlecht." Und die Haus-Entscheidung
		// dazu steht seit 2026-10-02 (Commit 0e999fbf7, plans/_themen/TEIL1-angebotsleiste-host-steuert-stufe.md):
		// "Der HOST steuert, welche Stufe der Teilnehmer sieht. Der TEILNEHMER sieht nur EIN Angebot
		// (den Rahmen + Kauf-Knopf) — keine Pfeile, keine Chips. Grund: er soll nicht schon Stufe 3
		// (10.000 $) sehen, bevor er aufgebaut ist."
		//
		// Umgesetzt wird das hier NICHT mit einem zweiten, eigenen Mechanismus, sondern mit dem
		// VORHANDENEN Host-Takt: `live_ctas[slot]['active_stage']` (Index in die Produktliste). Der
		// Host stellt ihn ueber seinen eigenen AJAX-Weg (webinarignition_update_cta_stage,
		// inc/callback.php), der Relay schiebt `stage_changed` an alle Teilnehmer — und DIESER Weg
		// liest den Wert und legt genau die eine Stufe in den Korb. Ein Kanal, eine Wahrheit.
		//
		// Welche Stufe das ist: die vom Host gesetzte. Ist keine gesetzt, ist es die ERSTE Stufe der
		// Kampagne (der Gratis-Einstieg) — genau das bisherige Verhalten, damit ein Bestandsangebot
		// ohne Host-Eingriff weiterhin zeichnet und kaufbar bleibt.
		$list = wi_woo_same_page_wanted_from_campaign();
		$step = wi_woo_same_page_active_step();
		if ( ! empty( $list ) ) {
			$index = ( $step > 0 && isset( $list[ $step ] ) ) ? $step : 0;
			$entry = isset( $list[ $index ] ) ? $list[ $index ] : $list[0];
			$wanted[ $entry ] = $entry;
		}

		if ( isset( $_GET['wi_woo_same_cart'] ) && is_scalar( $_GET['wi_woo_same_cart'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only wish list; no state is changed by reading it.
			$raw = trim( (string) wp_unslash( $_GET['wi_woo_same_cart'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( '' !== $raw ) {
				foreach ( explode( ',', $raw ) as $piece ) {
					$id = absint( $piece );
					if ( $id > 0 ) {
						$wanted[ $id ] = $id; // the key de-duplicates: 12,12,34 asks for two products, not three.
					}
				}
			}
		}

		return array_slice( array_values( $wanted ), 0, 10 );
	}
}

if ( ! function_exists( 'wi_woo_same_page_active_step' ) ) {
	/**
	 * Which stage of the offer the HOST has put on screen right now — 0 when he has not chosen.
	 *
	 * The value is the one the house already uses for exactly this (see the block above and
	 * plans/_themen/TEIL1-angebotsleiste-host-steuert-stufe.md): `active_stage`, the INDEX into the
	 * campaign's product list, written by the host's own switch (webinarignition_update_cta_stage,
	 * inc/callback.php) and pushed to every participant as `stage_changed`.
	 *
	 * Read from the campaign's live CTA row — the first slot that carries the offer — because that is
	 * where the switch writes it. A campaign whose CTAs carry no such value answers 0, and the caller
	 * then falls back to the first stage (today's behaviour, nothing changes for it).
	 *
	 * Kept deliberately tiny and general: no own field, no own AJAX, no second source. Whatever the
	 * host uses for the framed offer is what the same-page offer obeys too — one switch for both.
	 *
	 * @return int Stage index (0 = host has not chosen → caller uses the first stage).
	 */
	function wi_woo_same_page_active_step() {
		$campaign = wi_woo_same_page_campaign_for_request();
		if ( ! is_object( $campaign ) || empty( $campaign->live_ctas ) || ! is_array( $campaign->live_ctas ) ) {
			return 0;
		}
		foreach ( $campaign->live_ctas as $row ) {
			$row = (array) $row;
			if ( ! isset( $row['active_stage'] ) || ! is_scalar( $row['active_stage'] ) ) {
				continue;
			}
			$stage = (int) $row['active_stage'];
			if ( $stage > 0 ) {
				return $stage;
			}
		}

		return 0;
	}
}

if ( ! function_exists( 'wi_woo_same_page_wanted_from_campaign' ) ) {
	/**
	 * The products the HOST configured for this campaign — the reference list.
	 *
	 * Read through the house's own reader for that field when it exists
	 * (wi_commerce_field_to_array()/sanitize_commerce_products(), inc/wi-capability-kernel-part2.php), so
	 * a stored string shape is read exactly as the rest of the product reads it — one reader, one answer
	 * (Hinweis of the Prüfer, 2026-10-16). Only while this request really is a walk into the room
	 * (wi_woo_same_page_is_room_request()). The ids are only ever used to fill a cart; price, stock and
	 * payment stay WooCommerce's own decision.
	 *
	 * @return int[]
	 */
	function wi_woo_same_page_wanted_from_campaign() {
		if ( ! wi_woo_same_page_is_room_request() ) {
			return array();
		}
		$campaign = wi_woo_same_page_campaign_for_request();
		if ( ! is_object( $campaign ) ) {
			return array();
		}
		$raw = isset( $campaign->wi_commerce_products ) ? $campaign->wi_commerce_products : array();
		if ( function_exists( 'wi_commerce_field_to_array' ) ) {
			$list = wi_commerce_field_to_array( $raw );
		} else {
			$list = $raw;
		}

		$ids = array();
		foreach ( (array) $list as $candidate ) {
			$id = absint( is_array( $candidate ) ? ( isset( $candidate['id'] ) ? $candidate['id'] : 0 ) : $candidate );
			if ( $id > 0 ) {
				$ids[ $id ] = $id;
			}
		}

		return array_values( $ids );
	}
}



if ( ! function_exists( 'wi_woo_same_page_fill_cart' ) ) {
	/**
	 * Make the cart hold what the CTA offers — ONLY inside our own guard, and ONLY when it is empty.
	 *
	 * The cart filled here is a DISPLAY INTENT, not a purchase and not money: it is what makes the
	 * checkout draw its order summary, its payment methods and its submit button at all, so the
	 * participant sees the real offer in the room instead of an empty form. That is exactly why the
	 * product ids may safely come out of the URL: they are a wish, they are only ever read while the
	 * guard stands (wi_woo_same_page_in_ours_cta(), i.e. during our own CTA render), and they decide
	 * nothing themselves — what a product costs, whether it may be bought at all, which shipping and
	 * which payment apply, and whether an order is placed are questions WooCommerce answers alone,
	 * from its own product and cart rules, at the checkout and again on the order.
	 *
	 * A cart that already holds something is never touched: the buyer's own cart beats the wish.
	 *
	 * @return void
	 */
	function wi_woo_same_page_fill_cart() {
		if ( ! wi_woo_same_page_in_ours_cta() ) {
			return;
		}
		if ( ! function_exists( 'WC' ) ) {
			return;
		}
		$wc = WC();
		if ( ! is_object( $wc ) || ! is_object( $wc->cart ) ) {
			return;
		}
		$cart = $wc->cart;
		if ( ! method_exists( $cart, 'is_empty' ) || ! method_exists( $cart, 'add_to_cart' ) ) {
			return;
		}
		// OPUS-22 (Opus-Kontrolle 2026-10-16, reproduziert): the entry stage must be in the cart even when
		// the buyer already carries something of his own. The first version only filled an EMPTY cart, so a
		// normal shop customer never received the offer — and, because the campaign is only noted on the
		// session when the offer really enters the cart, `is_checkout()` stayed false for him and his
		// checkout fell apart on the first click (measured 2 of 2).
		//
		// What matters is not "is the cart empty" but "is the ENTRY STAGE already in it". His own items are
		// never touched — they stay in the cart exactly as they are.
		if ( wi_woo_same_page_offer_already_in_cart( $cart ) ) {
			return;
		}

		wi_woo_same_page_add_wanted_to_cart( $cart );

		// FUND-10 (Prüfer 2026-10-16): the note is only written when the offer really IS in the cart.
		if ( $cart->is_empty() ) {
			return;
		}
		if ( function_exists( 'wi_woo_same_page_mark_cart_as_offered' ) ) {
			$campaign = wi_woo_same_page_campaign_for_request();
			if ( is_object( $campaign ) && ! empty( $campaign->id ) ) {
				wi_woo_same_page_mark_cart_as_offered( $campaign->id );
			}
		}
	}
}
// Registered on every request — the function checks the guard itself, so it only ever runs during
// our own CTA render. Priority 20: after WooCommerce has brought its own session and cart up.
add_action( 'wp_loaded', 'wi_woo_same_page_fill_cart', 20 );

if ( ! function_exists( 'wi_woo_same_page_add_wanted_to_cart' ) ) {
	/**
	 * Put every wished product into the cart, and never let one bad product take the room down.
	 *
	 * FUND-11 (Prüfer 2026-10-16): `WC_Cart::add_to_cart()` THROWS for a variable product without a
	 * chosen variation ("Please choose product options …"). The filler hangs on `wp`/`wp_loaded`, i.e. on
	 * a hook that runs BEFORE anything renders — an uncaught exception there is a WordPress critical
	 * error instead of a room, so a single unsuitable product in the offer would have made the whole
	 * webinar page unreachable. Each product is therefore tried on its own; a product that refuses is
	 * simply skipped, and the rest of the offer still reaches the cart.
	 *
	 * The filler also asks WooCommerce first whether a product may be bought at all
	 * (`is_purchasable()`), so an unpublished or out-of-stock entry is never even attempted.
	 *
	 * @param WC_Cart $cart WooCommerce cart.
	 * @return int Number of lines actually added.
	 */
	function wi_woo_same_page_add_wanted_to_cart( $cart ) {
		if ( ! is_object( $cart ) || ! method_exists( $cart, 'add_to_cart' ) ) {
			return 0;
		}
		$added    = 0;
		$errors_a = wi_woo_same_page_error_notice_count();
		foreach ( wi_woo_same_page_wanted() as $id ) {
			if ( function_exists( 'wc_get_product' ) ) {
				$product = wc_get_product( $id );
				if ( ! $product || ! $product->is_purchasable() ) {
					continue;
				}
				// OPUS-7 (Opus-Kontrolle 2026-10-16): `is_purchasable()` does NOT look at stock — an
				// out-of-stock product passes it. It is asked separately here, because WooCommerce answers
				// such an attempt with an error NOTICE that would then stand in the checkout of every
				// participant (see the note below).
				if ( method_exists( $product, 'is_in_stock' ) && ! $product->is_in_stock() ) {
					continue;
				}
				// A variable product needs a chosen variation; an ID alone can never fill one in.
				if ( $product->is_type( 'variable' ) ) {
					continue;
				}
			}
			try {
				if ( false !== $cart->add_to_cart( $id, 1 ) ) {
					$added++;
				}
			} catch ( Exception $e ) {
				continue; // one unsuitable product must never take the room down.
			} catch ( Throwable $e ) { // phpcs:ignore -- PHP 7+ ; a fatal in a child class lands here too.
				continue;
			}
		}

		// OPUS-6 (Opus-Kontrolle 2026-10-16): `WC_Cart::add_to_cart()` does NOT throw — it catches its own
		// exception, calls wc_add_notice( …, 'error' ) and returns false. The try/catch above is therefore
		// only a net for third-party code; what actually happens is a stored ERROR NOTICE, and the next
		// wc_print_notices() would show it in the checkout of every participant ("Sorry, … is out of
		// stock"), for an offer the host configured. Our fill is a DISPLAY intent, not a buyer's action: a
		// product that refuses is skipped silently.
		//
		// The honest way: count instead of guess. The error notices are counted BEFORE and AFTER the fill,
		// and nothing is removed unless the number really grew — whatever was already there (a buyer's own
		// error, a coupon refusal, a third-party hint) stays exactly where it was.
		if ( $added !== 0 || wi_woo_same_page_error_notice_count() > $errors_a ) {
			wi_woo_same_page_clear_fill_notices( $errors_a );
		}

		return $added;
	}
}

if ( ! function_exists( 'wi_woo_same_page_fill_cart_on_room' ) ) {
	/**
	 * Put the offer into the cart when the PARTICIPANT arrives in the room — not only when the CTA renders.
	 *
	 * Why this exists (measured 2026-10-16 on staging): the room sends its CTA over AJAX a few seconds
	 * AFTER the page was built, and that poll is a different request. Filling the cart while the CTA
	 * renders is therefore the right thing for the payload, but it comes too late for the FIRST paint:
	 * the participant sits in front of an empty order summary until the poll lands, and a click in that
	 * window reaches a checkout that draws nothing.
	 *
	 * The room request itself proves who is standing there (a lead id is in the URL, see
	 * wi_woo_same_page_is_room_request()), so the wish list is honoured right there, once per session.
	 * Only a campaign whose CTA really carries a WooCommerce shortcode is served this way, and only a
	 * genuinely EMPTY cart is filled — a cart that already holds something is never touched, exactly as
	 * in wi_woo_same_page_fill_cart().
	 *
	 * Run late (priority 99): by then the room has definitely decided to render itself, so a request
	 * that was redirected away (master switch closed, deep link to another page) never gets a cart.
	 *
	 * @return void
	 */
	function wi_woo_same_page_fill_cart_on_room() {
		// Gemessen 2026-10-17 (Reproduktion „Feld am Fehler suchen“): als EINGELOGGTER HOST brach die
		// Kette hier. `wi_woo_same_page_is_room_request()` fragt nach einem Lead, der zu DIESEM
		// Betrachter passt — hinter der Host-Vorschau ist das keiner, also wurde der Korb nie gefüllt
		// und die Kasse nie gezeichnet (der Host sah ein leeres Fenster). Der Host, der seine eigene
		// Demo durchklicken will, braucht aber denselben gefüllten Korb wie ein Teilnehmer.
		$wi_room_or_host_preview = wi_woo_same_page_is_room_request()
			|| ( function_exists( 'wi_is_host_preview_request' ) && wi_is_host_preview_request() && function_exists( 'wi_current_user_can_live_host_controls' ) && wi_current_user_can_live_host_controls() );
		if ( ! $wi_room_or_host_preview ) {
			return;
		}
		$campaign = wi_woo_same_page_campaign_for_request();
		if ( ! is_object( $campaign ) ) {
			return;
		}
		if ( ! wi_woo_same_page_campaign_needs_fresh_render( $campaign ) ) {
			return;
		}
		if ( ! function_exists( 'WC' ) ) {
			return;
		}
		// WooCommerce's session and cart are not necessarily up on a webinar page (its own
		// `wc_load_cart()` runs on frontend requests, but the room may be reached through a path that
		// never triggered it). Without them `WC()->cart` is not an object and every fill below would
		// silently do nothing. Measured 2026-10-16: the room request carried NO WooCommerce cookie at
		// all, so there was no session to hold a cart in.
		if ( function_exists( 'wc_load_cart' ) ) {
			$wc_probe = WC();
			if ( is_object( $wc_probe ) && ( null === $wc_probe->session || null === $wc_probe->cart ) ) {
				wc_load_cart();
			}
		}
		$wc = WC();
		if ( ! is_object( $wc ) || ! is_object( $wc->cart ) ) {
			return;
		}
		$cart = $wc->cart;
		if ( ! method_exists( $cart, 'is_empty' ) || ! method_exists( $cart, 'get_cart' ) ) {
			return;
		}
		// Same reasoning as in wi_woo_same_page_fill_cart(): the ENTRY STAGE decides, not an empty cart.
		if ( wi_woo_same_page_offer_already_in_cart( $cart ) ) {
			return;
		}

		wi_woo_same_page_add_wanted_to_cart( $cart );

		// FUND-10 (Prüfer 2026-10-16): if nothing could be added, no note is written either — otherwise
		// a cart that stayed EMPTY would carry the campaign, and the buyer's own later purchase in the
		// shop would have been booked as a webinar sale.
		if ( $cart->is_empty() ) {
			return;
		}
		// The offer is IN the cart now: this is the ONE moment the campaign is written onto the session
		// (see wi_woo_same_page_mark_cart_as_offered()) — not on every room visit, and never onto a cart
		// we did not fill.
		if ( function_exists( 'wi_woo_same_page_mark_cart_as_offered' ) && is_object( $campaign ) && ! empty( $campaign->id ) ) {
			wi_woo_same_page_mark_cart_as_offered( $campaign->id );
		}
		// WooCommerce recalculates from the session on its own; this only makes sure the totals the
		// room is about to print are the totals of the cart we just filled.
		if ( method_exists( $cart, 'calculate_totals' ) ) {
			$cart->calculate_totals();
		}
	}
}
add_action( 'wp', 'wi_woo_same_page_fill_cart_on_room', 99 );

if ( ! function_exists( 'wi_woo_same_page_is_room_request' ) ) {
	/**
	 * Is this request the participant's own walk into a webinar room?
	 *
	 * Built on a REAL lead row, not on the presence of a parameter (FUND 6, Prüfer 2026-10-16): the
	 * first version accepted any `lid` plus a resolvable campaign, so a stranger on ANY page of this
	 * installation could have had the campaign's products put into his cart by adding two query
	 * parameters to a shop URL. A webinar room only ever exists for a visitor with a lead row, so the
	 * lead is what gets checked — through the house's own lookup, not through a guess.
	 *
	 * The campaign still has to be there as well: a lead of a DIFFERENT campaign belonging to a
	 * campaign without a WooCommerce CTA is not a reason to fill anybody's cart.
	 *
	 * @return bool
	 */
	function wi_woo_same_page_is_room_request() {
		if ( ! isset( $_GET['lid'] ) || ! is_scalar( $_GET['lid'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only identifier of the visitor's own lead.
			return false;
		}
		$lid = trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $lid ) {
			return false;
		}
		$campaign = wi_woo_same_page_campaign_for_request();
		if ( ! is_object( $campaign ) || empty( $campaign->id ) ) {
			return false;
		}

		return wi_woo_same_page_lead_row_for_request( $lid, $campaign ) ? true : false;
	}
}

if ( ! function_exists( 'wi_woo_same_page_lead_row_for_request' ) ) {
	/**
	 * The lead row this request belongs to, or null — the proof a webinar visitor is standing here.
	 *
	 * `lid` arrives in three shapes and the house resolves all three ("11111" is the host-preview
	 * sentinel, a 40-character hash is a real lead, and a numeric id is the older form). The house's own
	 * reader (webinarignition_get_lead_info()) is used unchanged; nothing new is invented, and a
	 * guessed or foreign value simply finds nothing.
	 *
	 * A host standing in his own preview counts: he has no participant lead, but he is the one person
	 * who may look at the room in every master-switch state (Tobias 2026-10-16) — the same capability
	 * the room itself already uses.
	 *
	 * @param string      $lid      Lead id / hash / host sentinel from the query.
	 * @param object|null $campaign Campaign row of this request.
	 * @return object|null Lead row, or null when this visitor has none.
	 */
	function wi_woo_same_page_lead_row_for_request( $lid, $campaign = null ) {
		if ( '11111' === $lid ) {
			if ( function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active( $campaign ) ) {
				return wi_live_room_host_preview_identity_active( $campaign ) ? (object) array( 'hash_ID' => '11111' ) : null;
			}
			return null;
		}
		if ( ! is_object( $campaign ) ) {
			$campaign = wi_woo_same_page_campaign_for_request();
		}
		if ( ! is_object( $campaign ) || ! function_exists( 'webinarignition_get_lead_info' ) ) {
			return null;
		}
		$lead = webinarignition_get_lead_info( $lid, $campaign, false );

		return is_object( $lead ) ? $lead : null;
	}
}

if ( ! function_exists( 'wi_woo_same_page_campaign_for_request' ) ) {
	/**
	 * The campaign this request belongs to, or null.
	 *
	 * Three sources, in the house's own order: the object the ROOM already resolved (query var), then
	 * the house's own front-request resolver
	 * (WebinarignitionManager::wi_resolve_campaign_id_for_front_request(), which is what the room
	 * itself uses), and only then the bare `wi_id` parameter as the last fallback a deep link may carry.
	 *
	 * @return object|null
	 */
	function wi_woo_same_page_campaign_for_request() {
		$campaign = function_exists( 'get_query_var' ) ? get_query_var( 'webinar_data' ) : null;
		if ( is_object( $campaign ) && property_exists( $campaign, 'live_ctas' ) ) {
			return $campaign;
		}

		// FUND-22 (Prüfer 2026-10-16): once the buyer clicks, the checkout's own form action sends him to
		// the SHOP's checkout page (`wc_get_checkout_url()`), where no campaign is in the query at all. The
		// session still knows it (written by the cart fill), so that is the second source — and it is the
		// one that carries the host's line and field onto the checkout page he lands on.
		if ( function_exists( 'wi_woo_same_page_session_campaign_id' ) ) {
			$from_session = wi_woo_same_page_session_campaign_id();
			if ( $from_session > 0 ) {
				$campaign = WebinarignitionManager::webinarignition_get_webinar_data( $from_session );
				if ( is_object( $campaign ) ) {
					if ( function_exists( 'wi_webinarignition_normalize_live_ctas' ) ) {
						$campaign->live_ctas = wi_webinarignition_normalize_live_ctas( isset( $campaign->live_ctas ) ? $campaign->live_ctas : null );
					}

					return $campaign;
				}
			}
		}

		$id = 0;
		if ( class_exists( 'WebinarignitionManager' ) && method_exists( 'WebinarignitionManager', 'wi_resolve_campaign_id_for_front_request' ) ) {
			$resolved = WebinarignitionManager::wi_resolve_campaign_id_for_front_request();
			if ( is_numeric( $resolved ) ) {
				$id = absint( $resolved );
			}
		}
		if ( $id < 1 && isset( $_GET['wi_id'] ) && is_scalar( $_GET['wi_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only campaign id.
			$id = absint( wp_unslash( $_GET['wi_id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		if ( $id < 1 ) {
			return null;
		}

		$campaign = WebinarignitionManager::webinarignition_get_webinar_data( $id );
		if ( ! is_object( $campaign ) ) {
			return null;
		}
		if ( function_exists( 'wi_webinarignition_normalize_live_ctas' ) ) {
			$campaign->live_ctas = wi_webinarignition_normalize_live_ctas( isset( $campaign->live_ctas ) ? $campaign->live_ctas : null );
		}

		return $campaign;
	}
}

if ( ! function_exists( 'wi_woo_same_page_hint_button_html' ) ) {
	/**
	 * The extra submit button, plus its one explanatory line.
	 *
	 * Why it carries `name="woocommerce_checkout_place_order"`: WooCommerce's `process_checkout()`
	 * leaves the request immediately when that POST field is missing ("if ( ! isset(
	 * $_POST['woocommerce_checkout_place_order'] ) ) return;"), so a button without it would only
	 * reload the checkout page and never place anything.
	 *
	 * How it is placed: appended to WooCommerce's OWN button markup by the
	 * `woocommerce_order_button_html` filter below, i.e. inside `<form name="checkout" …>` and right
	 * next to the button the buyer would otherwise press. It therefore appears exactly when WooCommerce
	 * prints a button — and, measured 2026-10-16, WooCommerce prints one whenever the cart is not empty,
	 * which the filler guarantees. A checkout that draws no button (an offer that could not be put into
	 * the cart at all) gets no button from here either: filling the cart is what makes the checkout
	 * complete itself, and that is checked before the note is ever written.
	 *
	 * The label says no price and names no payment method on purpose: it never competes with the
	 * gateway buttons above it, it just completes the order with whichever method was chosen there.
	 *
	 * @return string Button markup plus the explanatory paragraph.
	 */
	function wi_woo_same_page_hint_button_html() {
		/** This filter is documented below at its use site. */
		$label = apply_filters( 'wi_woo_same_page_place_order_label', __( 'Buy now', 'webinar-ignition' ) );
		/** This filter is documented below at its use site. */
		$note = apply_filters( 'wi_woo_same_page_place_order_note', __( 'This is the same checkout — one click completes the order with the payment method you chose in the order summary.', 'webinar-ignition' ) );

		$html  = '<button type="submit" class="button alt wi-woo-place-order-hint" id="wi-woo-place-order-hint" name="woocommerce_checkout_place_order" value="1" style="margin-top:10px;">' . esc_html( (string) $label ) . '</button>';
		$html .= '<p class="wi-woo-place-order-note">' . esc_html( (string) $note ) . '</p>';

		return $html;
	}
}

if ( ! function_exists( 'wi_woo_same_page_offer_button_color' ) ) {
	/**
	 * The colour of the ONE checkout button in the room — the campaign's own CTA colour.
	 *
	 * Tobias 2026-10-17 (nachts): „Deine Bestellung" + **EIN** grüner Kassenknopf. Gemessen
	 * 2026-10-17 im QA-Raum 9403: der Teilnehmer sah ZWEI graue Knöpfe („Place order" von
	 * WooCommerce/Theme und WI's eigenes „Buy now"), keinen grünen und keinen davon ohne Scrollen.
	 * Die Farbe kommt deshalb aus derselben Quelle wie bei jedem anderen WI-Kaufknopf: aus dem
	 * `button_color` der AKTIVEN CTA der Kampagne, mit `#6BBA40` als Vorgabe (dieselbe Farbe, die
	 * WooCommerce → WI für den CTA-Knopf ausliefert).
	 *
	 * Nur gesunde Hex-Werte werden übernommen (`sanitize_hex_color`); alles andere fällt auf die
	 * Vorgabe zurück, statt als CSS ins Markup zu geraten.
	 *
	 * @return string Ein `#RRGGBB`-Wert.
	 */
	function wi_woo_same_page_offer_button_color() {
		// (Der Demo-Knopf steht unten bei wi_woo_same_page_place_order_extras(), weil er IN das
		// Kassenformular gehört — dort, wo der Teilnehmer ohnehin nach dem Kaufknopf schaut.)
		$campaign = function_exists( 'wi_woo_same_page_campaign_for_request' ) ? wi_woo_same_page_campaign_for_request() : null;
		if ( is_object( $campaign ) && ! empty( $campaign->live_ctas ) && is_array( $campaign->live_ctas ) ) {
			// Zwei Durchläufe: erst die aktive CTA MIT Kauf-Shortcode (das ist die Kasse im Raum),
			// dann jede andere aktive CTA — eine abgeschaltete zählt nie.
			foreach ( array( true, false ) as $want_woo ) {
				foreach ( $campaign->live_ctas as $row ) {
					$row = (array) $row;
					$on  = isset( $row['air_toggle'] ) ? strtolower( (string) $row['air_toggle'] ) : 'off';
					if ( 'on' !== $on ) {
						continue;
					}
					if ( $want_woo && ! wi_woo_same_page_cta_has_woo_shortcode( isset( $row['response'] ) ? $row['response'] : '' ) ) {
						continue;
					}
					$cand = isset( $row['button_color'] ) ? sanitize_hex_color( (string) $row['button_color'] ) : '';
					if ( $cand ) {
						return $cand;
					}
				}
			}
		}
		if ( is_object( $campaign ) && ! empty( $campaign->replay_order_color ) ) {
			$cand = sanitize_hex_color( (string) $campaign->replay_order_color );
			if ( $cand ) {
				return $cand;
			}
		}

		return '#6BBA40';
	}
}

if ( ! function_exists( 'wi_woo_same_page_button_with_color' ) ) {
	/**
	 * Paint an existing button markup in the offer colour — inline, with `!important`.
	 *
	 * `!important` is needed, not cosmetic: the room renders the checkout through the site theme
	 * (here Thrive), whose WooCommerce element styles the "Place order" button with `!important`
	 * itself. An inline style WITHOUT `!important` loses against a stylesheet's `!important`; with
	 * it, the one button in the room carries the campaign colour and nothing else on the shop is
	 * touched (this function only runs inside our own CTA render).
	 *
	 * An existing inline style is kept and merged, never replaced — a gateway or theme that already
	 * put something in there keeps it.
	 *
	 * Prüfer FUND 5/6/7 (2026-10-17) und was daraus wurde:
	 *  - `sanitize_hex_color()` gibt bei ungültiger Eingabe `null` zurück (nicht `''`). Ein `'' === $color`
	 *    hätte also `background: !important` ins Markup geschrieben. Jetzt: `is_string()` + `'' !==`.
	 *  - Ein `$1` in einem vorhandenen `style`-Wert wurde als Backreference gelesen und riss das Attribut
	 *    auf. Jetzt arbeitet die Ersetzung über `preg_replace_callback` — dort wird nichts als
	 *    Backreference gedeutet.
	 *  - Gefärbt wird ausschliesslich das ERSTE Tag des Markups (das ist der Knopf, den der Filter
	 *    bekommt). Ein Wrapper davor — etwa ein Theme, das den Knopf in ein `<p>` packt — bekommt die
	 *    Farbe damit nicht mehr ab.
	 *  - Die Schriftfarbe ist nicht mehr fest weiss, sondern die, die auf der Kampagnenfarbe lesbar ist
	 *    (dieselbe Rechnung wie im Haus: webinarignition_get_text_color_from_bg_color(), Rückfall weiss).
	 *
	 * @param string $markup Button markup.
	 * @param string $color  A `#RRGGBB` value.
	 * @return string
	 */
	function wi_woo_same_page_button_with_color( $markup, $color ) {
		$markup = (string) $markup;
		$color  = sanitize_hex_color( (string) $color );
		if ( '' === $markup || ! is_string( $color ) || '' === $color ) {
			return $markup;
		}
		$text = function_exists( 'webinarignition_get_text_color_from_bg_color' )
			? (string) webinarignition_get_text_color_from_bg_color( $color )
			: '#fff';
		if ( '' === trim( $text ) ) {
			$text = '#fff';
		}
		$add = 'background:' . $color . ' !important;border-color:' . $color . ' !important;color:' . $text . ' !important;';

		// Nur das erste Tag anfassen: der Filter bekommt WooCommerces Knopf-Markup.
		if ( ! preg_match( '/^\s*<[a-z0-9]+[^>]*>/is', $markup, $tag ) ) {
			return $markup;
		}
		$first = $tag[0];
		if ( preg_match( '/\sstyle=(["\'])(.*?)\1/is', $first, $m ) ) {
			$merged = rtrim( (string) $m[2], '; ' ) . ';' . $add;
			$new    = preg_replace_callback(
				'/\sstyle=(["\'])(.*?)\1/is',
				static function () use ( $merged ) {
					return ' style="' . esc_attr( $merged ) . '"';
				},
				$first,
				1
			);
		} else {
			$new = preg_replace_callback(
				'/^(\s*<[a-z0-9]+)/is',
				static function ( $t ) use ( $add ) {
					return $t[1] . ' style="' . esc_attr( $add ) . '"';
				},
				$first,
				1
			);
		}
		if ( ! is_string( $new ) || '' === $new ) {
			return $markup;
		}
		return $new . substr( $markup, strlen( $first ) );
	}
}

if ( ! function_exists( 'wi_woo_same_page_place_order_button' ) ) {
	/**
	 * The ONE checkout button in the room: WooCommerce's own button, in the campaign's colour.
	 *
	 * Was hier bis 2026-10-16 stand: WI hängte einen ZWEITEN Knopf („Buy now") an WooCommerces
	 * eigenen Knopf, mit einem englischen Hinweissatz darunter — der Host wollte damals „beide
	 * sichtbar". Gemessen 2026-10-17 im QA-Raum 9403 sah der Teilnehmer damit zwei graue Knöpfe
	 * untereinander („Place order" und „Buy now") und keinen grünen. Tobias' Vorgabe für den
	 * Teilnehmerpfad ist seit dem 17.10. **EIN** grüner Kassenknopf: der ZWEITE Knopf fällt weg, der
	 * eine bleibt WooCommerces eigener — kein zweiter Kaufweg, keine zweite Absende-Stelle, jedes
	 * Zahlungs-Gateway hängt weiter genau dort, wo es hingehört.
	 *
	 * Der Filter feuert überall dort, wo WooCommerce einen Knopf druckt
	 * (`woocommerce_order_button_html`) — auch bei einer Bestellung ohne Zahlung: Prüfer FUND 4
	 * (2026-10-17) hat nachgelesen, dass `templates/checkout/payment.php` nur die Zahlarten-LISTE hinter
	 * `needs_payment()` stellt, Knopf und `woocommerce_review_order_after_submit` aber unbedingt feuern.
	 * Gefärbt wird nur, wenn der Warenkorb das Angebot dieser Kampagne hält (siehe Tür unten) — der
	 * normale Shop-Checkout eines Besuchers ohne Kampagnen-Notiz bleibt unberührt.
	 *
	 * @param string $button WooCommerce's own button markup.
	 * @return string
	 */
	function wi_woo_same_page_place_order_button( $button ) {
		// OPUS-29 (Opus-Kontrolle 2026-10-16): the guard alone was too narrow. Measured: the first
		// `update_order_review` redraws the button area of the checkout AFTER the guard has ended, so the
		// extra button was missing in every participant run. The test that matters here is the same one the
		// host's line uses: this is a webinar cart (the campaign is noted on the session) — that survives
		// the redraw.
		if ( ! function_exists( 'WC' ) ) {
			return $button;
		}
		if ( ! wi_woo_same_page_in_ours_cta() && ! wi_woo_same_page_cart_looks_like_campaign_offer() ) {
			return $button;
		}
		$wc = WC();
		if ( ! is_object( $wc ) || ! is_object( $wc->cart ) || ! method_exists( $wc->cart, 'is_empty' ) ) {
			return $button;
		}
		if ( $wc->cart->is_empty() ) {
			return $button; // an empty cart means there is no order to place — leave the button alone.
		}

		// EIN Knopf (Tobias 2026-10-17): WooCommerces eigener Knopf bekommt die Farbe des Angebots;
		// der frühere ZWEITE Knopf entfällt. `wi_woo_same_page_hint_button_html()` bleibt stehen —
		// der Rückweg ist damit eine Zeile —, wird aber nicht mehr ausgegeben.
		return wi_woo_same_page_button_with_color( (string) $button, wi_woo_same_page_offer_button_color() );
	}
}
add_filter( 'woocommerce_order_button_html', 'wi_woo_same_page_place_order_button', 20 );

/*
 * ENTFERNT 2026-10-17 (Prüfer FUND 3): hier stand ein <style>-Block, der die Anheftung und die
 * Knopffarbe IN das Kassen-Markup schrieb (Haken `woocommerce_review_order_after_submit`). Er kam
 * nie an: der Raum setzt den CTA-Inhalt per JavaScript ein, und dabei wird ein <style> verworfen
 * (gemessen: der Text stand im HTML, das Element nie im DOM). Ausserdem liegt der Haken IN `#payment`,
 * und genau diesen Block ersetzt WooCommerce bei jedem `update_order_review` — die Regeln wären also
 * nach dem ersten getippten Adressfeld weg gewesen.
 * Die Anheftung steht deshalb dort, wo sie ein Neuaufbau nicht wegnehmen kann: als Regel in
 * inc/lp/css/webinar-modern.css (`#ein-kassenknopf`). Die Farbe reist im Markup des Knopfes selbst
 * (wi_woo_same_page_button_with_color()) und wird beim Neuaufbau erneut gesetzt.
 */

if ( ! function_exists( 'wi_woo_same_page_is_room_page' ) ) {
	/**
	 * Ist dieser Request die Raumseite? — dieselbe Bedingung, unter der das Raum-Template die
	 * Body-Klasse `webinar_page` setzt (inc/lp/webinar-modern.php, `body_class(...)`).
	 *
	 * Warum es diese Funktion gibt (Prüfer FUND 8, 2026-10-17): die Überschrift des Bestell-
	 * Überblicks wird per CSS genau auf `body.webinar_page` ausgeblendet und per PHP in den
	 * angehefteten Block nachgedruckt. Hingen die beiden an VERSCHIEDENEN Bedingungen, gäbe es zwei
	 * falsche Zustände: Überschrift weg und nicht ersetzt (wenn die Kasse auf der Raumseite an der
	 * CTA vorbei gezeichnet wird) oder zwei Überschriften (wenn das CSS fehlt). Beide hängen
	 * deshalb hier — an demselben Marker, den das Template setzt: `get_query_var('webinar_data')`.
	 *
	 * @return bool
	 */
	function wi_woo_same_page_is_room_page() {
		$campaign = function_exists( 'get_query_var' ) ? get_query_var( 'webinar_data' ) : null;
		return is_object( $campaign );
	}
}

if ( ! function_exists( 'wi_woo_same_page_review_heading_in_block' ) ) {
	/**
	 * „Deine Bestellung" dort, wo der Teilnehmer sie sieht — im angehefteten Kauf-Block.
	 *
	 * WooCommerce druckt die Überschrift des Bestell-Überblicks VOR den Block
	 * (`<h3 id="order_review_heading">` steht im Kassen-Formular als Geschwister von `#order_review`).
	 * Im Raum hängt der ganze Block am unteren Rand des Angebots-Fensters (siehe
	 * inc/lp/css/webinar-modern.css, `#ein-kassenknopf`), die Überschrift bliebe dabei als einziger
	 * Teil der Bestellung oben stehen. Gemessen 2026-10-17: Überschrift bei 1 379 px, Block nach dem
	 * Anheften bei 545 px.
	 *
	 * Deshalb: dieselbe Überschrift noch einmal IN den Block — mit WooCommerces EIGENEM Text
	 * (`Your order`, aus dem WooCommerce-Textbereich, also in der Sprache des Teilnehmers) und nicht
	 * mit einer bei uns abgeschriebenen Zeichenkette. Die Original-Überschrift wird nur auf der
	 * Raumseite per CSS ausgeblendet (inc/lp/css/webinar-modern.css, `body.webinar_page`), sonst
	 * stünde sie doppelt da — deshalb hängt das Nachdrucken an DERSELBEN Bedingung
	 * (wi_woo_same_page_is_room_page()), und nicht am CTA-Render: Prüfer FUND 8 (2026-10-17) hat
	 * gezeigt, dass die Raumseite ihre CTA auch über einen zweiten Weg zeichnen kann
	 * (inc/lp/partials/print_cta.php) — dort wäre die Überschrift sonst ausgeblendet und nicht
	 * ersetzt worden. Der normale Shop-Checkout bekommt weder das eine noch das andere.
	 *
	 * Der Haken `woocommerce_checkout_order_review` läuft VOR WooCommerces eigener Vorlage
	 * (Priorität 10), also steht die Überschrift über der Tabelle — und er läuft in jedem Render
	 * (auch im Ajax-Poll), anders als `woocommerce_review_order_before_payment`, den WooCommerce bei
	 * `is_ajax()` überspringt.
	 *
	 * @return void
	 */
	function wi_woo_same_page_review_heading_in_block() {
		// Gemessen 2026-10-17: auf der EIGENEN WI-Kasse feuert dieser Haken, das Render-Fenster ist
		// dort aber zu (die Kasse wird von der Seite gezeichnet). Deshalb gilt: Raumseite ODER
		// WI-Kasse — genau die zwei Orte, an denen „Deine Bestellung" im Block stehen soll.
		if ( ! wi_woo_same_page_is_room_page() && ! ( function_exists( 'wi_woo_same_page_ours_checkout' ) && wi_woo_same_page_ours_checkout() ) ) {
			return;
		}
		// Teilnehmer-Sprache (18.10.2026): ohne Sprachpaket beim Besucher blieb hier „Your order".
		echo '<h3 id="wi-woo-order-review-heading">' . esc_html( function_exists( 'wi_room_heading_text' ) ? wi_room_heading_text() : __( 'Your order', 'woocommerce' ) ) . '</h3>';
	}
}
add_action( 'woocommerce_checkout_order_review', 'wi_woo_same_page_review_heading_in_block', 9 );

// FUND-8 (Prüfer 2026-10-16, gemessen 2026-10-16): this used to hang on `the_content` priority 1 — a
// hook the live room NEVER reaches, because the CTA arrives as JSON and is written into the page by
// JavaScript. The honest place is inside the checkout form, in the request that draws it.
//
// FUND-16 (Prüfer 2026-10-16): ONLY `woocommerce_review_order_after_submit` is used. It prints directly
// after WooCommerce's own submit button, i.e. INSIDE `<form name="checkout">`. The second hook that was
// wired here, `woocommerce_after_checkout_form`, fires AFTER the form's closing tag — the host's line and
// field appeared twice on the page and whatever the buyer typed into the second copy was never sent.
add_action( 'woocommerce_review_order_after_submit', 'wi_woo_same_page_place_order_extras', 10 );

if ( ! function_exists( 'wi_woo_same_page_place_order_extras' ) ) {
	/**
	 * The host's own line and his optional field, printed inside the checkout form.
	 *
	 * Both come from the campaign first and from the URL second (see
	 * wi_woo_same_page_requested_field_key()/wi_woo_same_page_requested_note() — the room rewrites its own
	 * address, so only the campaign survives). Plain text only, length-capped, escaped on output. No card
	 * data, no address, no participant data: the visitor types into the field or leaves it empty, and
	 * WooCommerce collects what it needs through its own fields.
	 *
	 * The field is declared to WooCommerce by wi_woo_same_page_register_field() so its value is carried
	 * into the order; see that function for why a plain `<input>` alone would be decoration.
	 *
	 * The submit button is NOT printed here — WooCommerce's own button is extended through
	 * `woocommerce_order_button_html` (wi_woo_same_page_place_order_button()), which fires wherever
	 * WooCommerce needs a payment (a free order uses WooCommerce's own button; measured 2026-10-16).
	 *
	 * @return void
	 */
	function wi_woo_same_page_place_order_extras() {
		$key  = wi_woo_same_page_requested_field_key();
		$note = wi_woo_same_page_requested_note();
		$demo = ( function_exists( 'wi_demo_offer_button_html' ) && function_exists( 'wi_woo_same_page_campaign_for_request' ) )
			? wi_demo_offer_button_html( function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : '', wi_woo_same_page_campaign_for_request() )
			: '';
		if ( '' === $note && '' === $key && '' === $demo ) {
			return; // nobody asked for anything: an ordinary checkout prints nothing.
		}
		// The gate is the OFFER, not a transient flag: this only prints while the cart really holds a
		// product of the campaign (the same test the order stamp uses).
		if ( ! wi_woo_same_page_cart_looks_like_campaign_offer() ) {
			return;
		}
		// Demo-Kauf (Tobias 2026-10-17): der EINE Knopf, der den Weg durchklickbar macht — ohne
		// Zahlung, ohne Mail, ohne Verkauf. Er steht vor der Kasse, weil der Teilnehmer dort schaut.
		if ( '' !== $demo ) {
			echo $demo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fertiges, escaptes Markup aus wi_demo_offer_button_html().
		}
		if ( '' !== $note ) {
			echo '<p class="wi-woo-place-order-host-note">' . esc_html( $note ) . '</p>';
		}
		// FUND-16 (Prüfer 2026-10-16): the FIELD is printed by WooCommerce itself — it was registered
		// through `woocommerce_checkout_fields` (wi_woo_same_page_register_field()) and WooCommerce draws
		// every registered field inside the form. Printing our own copy here as well is what produced two
		// elements with the same id, of which the second one never sent its value. Only the free line of
		// text stays here.
	}
}

if ( ! function_exists( 'wi_woo_same_page_register_field' ) ) {
	/**
	 * Tell WooCommerce about the host's field, so its content really reaches the order.
	 *
	 * FUND-17 (Prüfer 2026-10-16): a bare `<input>` in the checkout is decoration. WooCommerce builds the
	 * order from `WC_Checkout::get_posted_data()`, and that reader only looks at the fields the checkout
	 * KNOWS ("billing_*", "shipping_*", the registered additional fields) — everything else in the POST is
	 * dropped. A value a buyer typed into an unregistered field therefore vanished without a trace.
	 *
	 * The field is registered through WooCommerce's own door for exactly this
	 * (`woocommerce_checkout_fields`, the documented way to add a checkout field): it is placed in the
	 * order-notes section, right where our line and field are printed, carries the host's name, is
	 * optional, and does NOT collide with any field WooCommerce or another plugin already defines — a name
	 * that is already taken is skipped instead of overwritten (FUND-17 named exactly that risk: a second
	 * `billing_vat_id` input would otherwise have sent an empty value over the real one).
	 *
	 * The saved value lands in the order meta under the field's own name and is therefore readable in the
	 * shop's own order screen — no separate storage, no custom table.
	 *
	 * @param array $fields WooCommerce's checkout fields.
	 * @return array
	 */
	function wi_woo_same_page_register_field( $fields ) {
		$key = wi_woo_same_page_requested_field_key();
		if ( '' === $key ) {
			return $fields;
		}
		// The gate: the cart must be a webinar cart. This is checked through the SESSION, not through the
		// room's address — measured 2026-10-16: the buyer leaves the room when he presses the button (the
		// checkout's own form action goes to the shop's checkout page), and there no campaign is in the
		// query any more. Without the session test the field would arrive at the checkout unregistered —
		// and a value in an unregistered field is dropped by WooCommerce without a word.
		// Gemessen 2026-10-17: auf der WI-Kasse ist das Render-Fenster zu; die Sitzung allein trägt die
		// Kampagne (die Notiz wird beim Anbieten des Angebots geschrieben) — das ist hier die Tür.
		if ( ! wi_woo_same_page_session_has_campaign() && ! wi_woo_same_page_in_ours_cta() ) {
			return $fields;
		}
		// Never overwrite a field that already exists (WooCommerce's own or another plugin's).
		foreach ( (array) $fields as $group ) {
			if ( is_array( $group ) && isset( $group[ $key ] ) ) {
				return $fields;
			}
		}
		if ( ! isset( $fields['order'] ) || ! is_array( $fields['order'] ) ) {
			$fields['order'] = array();
		}
		$fields['order'][ $key ] = array(
			'type'        => 'text',
			'label'       => wi_woo_same_page_field_label(),
			'required'    => false,
			'class'       => array( 'form-row-wide', 'wi-woo-place-order-field-row' ),
			'priority'    => 5,
			'placeholder' => wi_woo_same_page_field_placeholder(),
		);

		return $fields;
	}
}
add_filter( 'woocommerce_checkout_fields', 'wi_woo_same_page_register_field', 20 );

if ( ! function_exists( 'wi_woo_same_page_save_field' ) ) {
	/**
	 * Write the host's field onto the order.
	 *
	 * FUND-17 (Prüfer 2026-10-16, gemessen 2026-10-16): registering the field makes WooCommerce READ it
	 * (`get_posted_data()` hands it to this hook in `$data`), but WooCommerce itself only writes
	 * `order_comments` onto the order — every other field has to be stored by whoever added it. Measured:
	 * `$data['wi_vat_id']` arrived with the buyer's value and the order still ended up empty.
	 *
	 * The value lands in the order's own meta under the field's name, so it shows up in the shop's order
	 * screen like any other meta — no custom table, nothing to maintain.
	 *
	 * @param int   $order_id Order id.
	 * @param array $data     Posted checkout data (only registered fields are in here).
	 * @return void
	 */
	function wi_woo_same_page_save_field( $order_id, $data ) {
		$key = wi_woo_same_page_requested_field_key();
		if ( '' === $key || ! is_array( $data ) || ! isset( $data[ $key ] ) ) {
			return;
		}
		$value = is_scalar( $data[ $key ] ) ? trim( (string) $data[ $key ] ) : '';
		if ( '' === $value ) {
			return; // nothing typed: no empty meta on the order.
		}
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		if ( ! is_object( $order ) ) {
			return;
		}
		$order->update_meta_data( $key, $value );
		$order->save();
	}
}
add_action( 'woocommerce_checkout_update_order_meta', 'wi_woo_same_page_save_field', 20, 2 );

/* ---------------------------------------------------------------------------------------------
 * ONE COLUMN, AND THE TWO NOTE BOXES OUT OF THE WAY — the narrow sidebar CTA
 *
 * Measured 2026-10-16 (Tobias: phone photo of the room, plus a browser run at 393x852 = iPhone 14
 * Pro, real values, not guessed): in the narrow sidebar the checkout drew "Vorname" and "Nachname"
 * as two boxes of 100 px each inside a 212 px wide form, and the buyer's own text did not fit. The
 * cause is neither our markup nor our CSS — it is WooCommerce's own pairing, and it is verifiable
 * in the WooCommerce source (checked 2026-10-16 against trunk):
 *
 *   - `WC_Countries::get_address_fields()` gives `billing_first_name` the class `form-row-first`
 *     and `billing_last_name` the class `form-row-last` (includes/class-wc-countries.php), and the
 *     same two classes the matching `shipping_*` pair.
 *   - WooCommerce's own stylesheet turns that pair into two columns
 *     (client/legacy/css/woocommerce-layout.scss: `.form-row-first, .form-row-last { width: 47%; }`
 *     and `.form-row-first { float: left; }`). 47% of 212 px ARE the measured 99.53 px — the
 *     measurement and the source say the same thing.
 *   - Every other row of this form carries `form-row-wide` (measured: 10 of them, all at the full
 *     212 px), and `.form-row-wide` carries nothing but `clear: both`.
 *
 * The fix is therefore WooCommerce's own field API and nothing else: the pairing classes come off
 * the four name rows through `woocommerce_checkout_fields`, `form-row-wide` goes on — the very
 * class the rows the measurement found at full width already carry. No stylesheet of our own, no
 * `!important`, no rule that a WooCommerce update could invalidate. And the change is visible in
 * the markup, not a guess: the row's class attribute IS this array plus what
 * `woocommerce_form_field()` appends at render time (`<p class="form-row %1$s">`, so the row reads
 * `form-row form-row-wide validate-required` afterwards instead of
 * `form-row form-row-first validate-required`).
 *
 * The NOTE BOXES: WooCommerce's own "Order notes" (`order_comments`, German "Bestellhinweise") and
 * the campaign's own field (wi_woo_same_page_register_field(), both in the SAME `order` section,
 * printed one under the other by checkout/form-shipping.php) stood there as the two boxes Tobias
 * reported as doubled — in a 212 px sidebar two textareas cost more room than they earn. They are
 * therefore made-not-created while the host says so (wi_woo_same_page_notes_hidden(), default: on)
 * — nothing is deleted, both come back together, and the shop's own checkout is not touched.
 *
 * BOUNDARY — the two tested conditions this file already uses everywhere else, together in
 * wi_woo_same_page_ours_checkout(): the guarded CTA render, or a cart that really is a webinar
 * cart. A stranger on the shop's own /checkout/ passes neither, and his checkout stays byte for
 * byte as WooCommerce drew it (proved: tests/wi-woo-same-page-one-column-check.php, scenario
 * "shop_stranger").
 * ------------------------------------------------------------------------------------------- */

if ( ! function_exists( 'wi_woo_same_page_ours_checkout' ) ) {
	/**
	 * Is the checkout being drawn right now OUR checkout?
	 *
	 * The one shared test the patches of this file hang on, and both halves are already measured:
	 * `wi_woo_same_page_in_ours_cta()` (true for exactly one `do_shortcode()` of one CTA) and
	 * `wi_woo_same_page_cart_looks_like_campaign_offer()` (a campaign is noted on this visitor's
	 * session AND one of that campaign's own products is in his cart).
	 *
	 * Either half alone would be too narrow: the CTA render is over before the first
	 * `update_order_review` redraw of the same checkout (measured 2026-10-16, OPUS-29 — the finding
	 * that widened the extra submit button), and the session note is written by the cart fill alone,
	 * so it exists for nobody else. Exactly this pair is what wi_woo_same_page_place_order_button()
	 * and wi_woo_same_page_register_field() already ask.
	 *
	 * @return bool
	 */
	function wi_woo_same_page_ours_checkout() {
		// Zweite Tür (Tobias 2026-10-17): die EIGENE Kasse von WI. Sie ist eine klassische
		// `[woocommerce_checkout]`-Seite, die WI anlegt und besitzt — der Checkout des Kunden wird
		// dabei NICHT angefasst, und die Haken hier greifen genau dort. Siehe inc/wi-own-checkout.php.
		if ( function_exists( 'wi_own_checkout_is_this_page' ) && wi_own_checkout_is_this_page() ) {
			return true;
		}

		return wi_woo_same_page_in_ours_cta() || wi_woo_same_page_cart_looks_like_campaign_offer();
	}
}

if ( ! function_exists( 'wi_woo_same_page_notes_hidden' ) ) {
	/**
	 * Are the two note boxes kept out of OUR checkout?
	 *
	 * DEFAULT: yes. Tobias, 2026-10-16, in his own words: "Die doppelten Notiz-Felder
	 * (Bestellhinweise / Note for your order) stoeren — er braucht sie erstmal NICHT. Sie sollen weg
	 * (oder unters Formular rutschen)." In a 212 px wide sidebar two textareas are the most
	 * expensive thing on the form, and what the host really has to say above the button is his own
	 * line of text (wi_woo_same_page_requested_note(), printed by
	 * wi_woo_same_page_place_order_extras()) — that line stays, it is not a field.
	 *
	 * Nothing is deleted and nothing is switched off globally: both boxes are simply not created for
	 * our checkout, and BOTH come back together.
	 *
	 * HOW THE HOST BRINGS THEM BACK (two ways, no theme code):
	 *
	 *   1. the campaign switch, read only when the campaign really carries it:
	 *      `wi_commerce_same_page_notes` — `1`/`yes`/`on`/`true`/`ja` → notes ON,
	 *      `0`/`no`/`off`/`false`/`nein` → notes OFF. Anything else (including an empty value) is
	 *      ignored, never guessed — the honest reading of a switch nobody has set yet.
	 *   2. the door for the site: one line in an mu-plugin or a snippet
	 *      `add_filter( 'wi_woo_same_page_hide_order_comments', '__return_false' );`
	 *      and the checkout in the room looks exactly as it did before this change.
	 *
	 * Order: the campaign is asked first (it is the per-offer switch the host sets) and only moves the
	 * DEFAULT of the one answer below; the filter is then asked always and last, with that answer as
	 * its default — so a site that never touches the filter keeps the room clean, a site that wants the
	 * boxes everywhere has one line for it, and the campaign switch can still be beaten by the site.
	 *
	 * @return bool True when our checkout shows no note field at all.
	 */
	function wi_woo_same_page_notes_hidden() {
		// DEFAULT: our own answer is "no note boxes" (Tobias, 2026-10-16). The CAMPAIGN may say
		// otherwise for its own offer — it is the per-offer switch, so it only moves the DEFAULT and
		// never the door itself (see below).
		$hidden   = true;
		$campaign = wi_woo_same_page_campaign_for_request();
		if ( is_object( $campaign ) && isset( $campaign->wi_commerce_same_page_notes ) && is_scalar( $campaign->wi_commerce_same_page_notes ) ) {
			$switch = strtolower( trim( (string) $campaign->wi_commerce_same_page_notes ) );
			if ( in_array( $switch, array( '0', 'no', 'off', 'false', 'nein' ), true ) ) {
				$hidden = true;
			} elseif ( in_array( $switch, array( '1', 'yes', 'on', 'true', 'ja' ), true ) ) {
				$hidden = false;
			}
		}

		// And now the door, always asked and always last: what the site says beats what the campaign
		// says, and a site that says nothing keeps the default above.
		return (bool) apply_filters( 'wi_woo_same_page_hide_order_comments', $hidden );
	}
}

if ( ! function_exists( 'wi_woo_same_page_one_column_fields' ) ) {
	/**
	 * Two edits on WooCommerce's own field array: the name rows at full width, the notes gone.
	 *
	 * 1. `form-row-first`/`form-row-last` come off `billing_first_name`, `billing_last_name` and the
	 *    matching `shipping_*` pair, `form-row-wide` goes on — see the block comment above for the
	 *    measurement, for where the two classes are born in WooCommerce, and for the stylesheet rule
	 *    that turned them into two 100 px boxes. The classes are FILTERED, not overwritten: any other
	 *    class on such a row (a plugin's own, `address-field` on the shipping pair) survives
	 *    untouched, and a row that already is `form-row-wide` is not touched twice. Only a name pair
	 *    is treated this way — every other row of this checkout is `form-row-wide` already
	 *    (measured), and a field another plugin added keeps exactly the width its author wired.
	 *
	 * 2. The note boxes, and only while wi_woo_same_page_notes_hidden() says so: WooCommerce's own
	 *    `order_comments` and the campaign's own note field. Both live in the `order` section and are
	 *    printed by checkout/form-shipping.php through `get_checkout_fields( 'order' )`, so removing
	 *    the two keys is what removes the two boxes — the very API WooCommerce documents for changing
	 *    checkout fields (`woocommerce_checkout_fields`), not a stylesheet and not a DOM trick.
	 *    Every OTHER field of that section (another plugin's) stays: the section is edited, not
	 *    emptied.
	 *
	 * Priority 40: after this file's own two readers of the same array
	 * (wi_woo_same_page_register_field(), 20, and wi_woo_same_page_prefill_address(), 30), so the
	 * array is complete when this runs — including the host's own field, which is removed by name.
	 *
	 * Outside our checkout nothing happens at all: the array is returned exactly as it arrived,
	 * which is what keeps the shop's own checkout and every foreign page byte for byte unchanged.
	 *
	 * @param array $fields WooCommerce's checkout fields.
	 * @return array
	 */
	function wi_woo_same_page_one_column_fields( $fields ) {
		if ( ! is_array( $fields ) || ! wi_woo_same_page_ours_checkout() ) {
			return $fields;
		}

		foreach ( array( 'billing', 'shipping' ) as $group ) {
			if ( ! isset( $fields[ $group ] ) || ! is_array( $fields[ $group ] ) ) {
				continue;
			}
			foreach ( array( 'first_name', 'last_name' ) as $half ) {
				$key = $group . '_' . $half;
				if ( ! isset( $fields[ $group ][ $key ] ) || ! is_array( $fields[ $group ][ $key ] ) ) {
					continue;
				}
				$classes = isset( $fields[ $group ][ $key ]['class'] ) ? (array) $fields[ $group ][ $key ]['class'] : array();
				$classes = array_values( array_diff( $classes, array( 'form-row-first', 'form-row-last' ) ) );
				if ( ! in_array( 'form-row-wide', $classes, true ) ) {
					$classes[] = 'form-row-wide';
				}
				$fields[ $group ][ $key ]['class'] = $classes;
			}
		}

		if ( wi_woo_same_page_notes_hidden() ) {
			unset( $fields['order']['order_comments'] ); // WooCommerce's own "Order notes".
			// FUND-3 (Prüfer 2026-10-16): the host field is removed only when it really IS our own
			// field. Matching on the NAME alone would delete a foreign plugin's field that happens to
			// use the same key — and because the key is steerable from the URL
			// (`?wi_woo_same_page=<key>`, see wi_woo_same_page_requested_field_key()), any visitor
			// with a webinar cart could have a stranger's field taken out of his own form. The marker
			// is the row class this file itself writes in wi_woo_same_page_field_html()
			// ('wi-woo-place-order-field-row'), so only our own row is ever touched.
			$host_field = wi_woo_same_page_requested_field_key();
			if ( '' !== $host_field && isset( $fields['order'][ $host_field ] ) && is_array( $fields['order'][ $host_field ] ) ) {
				$host_classes = isset( $fields['order'][ $host_field ]['class'] ) ? (array) $fields['order'][ $host_field ]['class'] : array();
				if ( in_array( 'wi-woo-place-order-field-row', $host_classes, true ) ) {
					unset( $fields['order'][ $host_field ] ); // our own note field, same section.
				}
			}

			// FUND-2 (Prüfer 2026-10-16): the two keys above make the BOXES disappear, but
			// WooCommerce prints the heading "Zusätzliche Informationen" and the surrounding
			// `<div class="woocommerce-additional-fields">` in checkout/form-shipping.php OUTSIDE the
			// field loop, guarded by its own filter — so a heading with nothing under it was left
			// standing exactly where Tobias complained. That filter is therefore answered too, but
			// ONLY while our `order` section really ends up empty: does another plugin keep a field
			// there, the heading stays and belongs to that field.
			$order_left = ( isset( $fields['order'] ) && is_array( $fields['order'] ) )
				? array_filter(
					$fields['order'],
					static function ( $row ) {
						return is_array( $row ) && ! empty( $row );
					}
				)
				: array();
			if ( empty( $order_left ) ) {
				add_filter( 'woocommerce_enable_order_notes_field', '__return_false' );
			}
		}

		return $fields;
	}
}
add_filter( 'woocommerce_checkout_fields', 'wi_woo_same_page_one_column_fields', 40 );

if ( ! function_exists( 'wi_woo_same_page_one_column_css' ) ) {
	/**
	 * The rows the field filter cannot reach — the coupon line and the two-address columns.
	 *
	 * FUND-1 (Prüfer 2026-10-16): `woocommerce_checkout_fields` only ever reaches FIELD ROWS. Two
	 * more two-column places live in WooCommerce's TEMPLATES and are therefore untouched by it:
	 *
	 *   - `templates/checkout/form-coupon.php` draws the coupon input as `form-row-first` and its
	 *     button as `form-row-last` (verified on staging, WooCommerce 11.1.2). The row is hidden until
	 *     the buyer opens "Gutschein?" — and then it is two ~100 px boxes in a 212 px sidebar. Coupons
	 *     are ON on this shop (`woocommerce_enable_coupons=yes`).
	 *   - `#customer_details .col-1` / `.col-2` split billing and shipping side by side. Here both are
	 *     drawn in one column already (digital offer, `needs_shipping()` false), but a shop with a
	 *     shipping address would get the 48 %/48 % split again.
	 *
	 * Both are answered with four CSS rules and nothing more — scoped to our checkout by prefixing
	 * every selector with `body`: the same door (wi_woo_same_page_ours_checkout()) decides whether the
	 * rules are printed AT ALL, so a page without our checkout carries not one byte of this. No
	 * `!important` is needed: these selectors are more specific than WooCommerce's own `.form-row-first`
	 * / `.col-1` rules, and a theme that really insists can still override them.
	 *
	 * The `order_review` column is deliberately NOT in here: it is the order summary next to the form,
	 * and on a narrow page WooCommerce stacks it by itself (woocommerce-smallscreen.css). Forcing it
	 * full width would be a second change nobody asked for.
	 *
	 * @return void
	 */
	function wi_woo_same_page_one_column_css() {
		if ( ! wi_woo_same_page_ours_checkout() ) {
			return;
		}
		$css = 'form.checkout .checkout_coupon .form-row-first,'
			. 'form.checkout .checkout_coupon .form-row-last,'
			. 'form.checkout #customer_details .col-1,'
			. 'form.checkout #customer_details .col-2'
			. '{float:none;width:100%;clear:both;}';
		// WooCommerce registers this handle on every checkout (class-wc-frontend-scripts.php); the
		// inline block rides along with it, so nothing new is enqueued.
		if ( wp_style_is( 'woocommerce-inline', 'registered' ) || wp_style_is( 'woocommerce-inline', 'enqueued' ) ) {
			wp_add_inline_style( 'woocommerce-inline', $css );
			return;
		}
		// Fallback: the room prints its own styles itself; a tiny own handle is enough here.
		wp_register_style( 'wi-woo-same-page-one-column', false, array(), null );
		wp_enqueue_style( 'wi-woo-same-page-one-column' );
		wp_add_inline_style( 'wi-woo-same-page-one-column', $css );
	}
}
// Late on wp_enqueue_scripts: after WooCommerce registered its handles (10) and after this file's
// own normalising (10001). Only the two rules above are added — nothing is dequeued.
add_action( 'wp_enqueue_scripts', 'wi_woo_same_page_one_column_css', 10002 );

if ( ! function_exists( 'wi_woo_same_page_order_review_locale' ) ) {
	/**
	 * The redraw of the order review in the buyer's language.
	 *
	 * Measured 2026-10-17 in the QA room 9403: the ONE checkout button read "Place order" while the
	 * heading right above it read "Deine Bestellung". The reason was not the render in the room — that
	 * one is German — but the redraw WooCommerce runs itself (`?wc-ajax=update_order_review`) after the
	 * address is typed: that request carries the SITE's locale, not the campaign's, and it replaces the
	 * button. Same button, two languages, depending on which request wrote last.
	 *
	 * The campaign language of THIS buyer's session is therefore applied to that request as well, at
	 * the earliest moment a session exists.
	 *
	 * Prüfer FUND 2 (2026-10-17): das Tor war zu weit. `wi_woo_same_page_session_has_campaign()` gilt
	 * für JEDE Frontend-Seite der Sitzung (die Notiz wird erst bei leerem Korb gelöscht) — der
	 * Sprachwechsel hätte also auch Startseite, Produktseite und Warenkorb des Shops umgestellt, nicht
	 * nur den einen Neuaufbau. Deshalb: NUR der WooCommerce-Ajax `update_order_review` (und der
	 * Absende-Aufruf `checkout`, der die Bestellbestätigung in derselben Sprache rendert). Alles andere
	 * bleibt in der Sprache der Seite.
	 *
	 * @return void
	 */
	function wi_woo_same_page_order_review_locale() {
		if ( ! isset( $_GET['wc-ajax'] ) || ! is_scalar( $_GET['wc-ajax'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur der Name des WooCommerce-Ajax.
			return;
		}
		$wc_ajax = sanitize_key( wp_unslash( (string) $_GET['wc-ajax'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $wc_ajax, array( 'update_order_review', 'checkout' ), true ) ) {
			return;
		}
		if ( ! function_exists( 'wi_woo_same_page_session_has_campaign' ) || ! wi_woo_same_page_session_has_campaign() ) {
			return;
		}
		if ( ! function_exists( 'wi_woo_same_page_session_campaign_id' ) || ! class_exists( 'WebinarignitionManager' ) ) {
			return;
		}
		$id = absint( wi_woo_same_page_session_campaign_id() );
		if ( $id < 1 ) {
			return;
		}
		$campaign = WebinarignitionManager::webinarignition_get_webinar_data( $id );
		if ( ! is_object( $campaign ) || empty( $campaign->webinar_lang ) ) {
			return;
		}
		$lang = sanitize_text_field( (string) $campaign->webinar_lang );
		if ( '' === $lang || $lang === get_locale() ) {
			return;
		}
		// Kein restore(): dieser Request ist ein kurzer Ajax-Aufruf, der direkt nach dem Rendern endet.
		switch_to_locale( $lang );
	}
}
// Frühestmöglich, aber nachdem die Sitzung lesbar ist: WooCommerce hängt seinen eigenen
// `update_order_review`-Handler an `template_redirect`, also liegt `wp_loaded` davor.
add_action( 'wp_loaded', 'wi_woo_same_page_order_review_locale', 1 );

if ( ! function_exists( 'wi_woo_same_page_cart_looks_like_campaign_offer' ) ) {
	/**
	 * Does this cart hold the offer of the campaign that is noted on this session?
	 *
	 * The two facts together are the proof: a campaign noted on the session (written by the cart fill
	 * alone, cleared with the cart) AND one of that campaign's own products in the cart right now. Both
	 * are read, nothing is written — the checkout of an ordinary shop visitor fails the first test.
	 *
	 * @return bool
	 */
	function wi_woo_same_page_cart_looks_like_campaign_offer() {
		if ( ! wi_woo_same_page_session_has_campaign() ) {
			return false;
		}
		if ( ! function_exists( 'WC' ) ) {
			return false;
		}
		$wc = WC();
		if ( ! is_object( $wc ) || ! is_object( $wc->session ) ) {
			return false;
		}

		return wi_woo_same_page_cart_holds_campaign_offer( absint( $wc->session->get( 'wi_same_page_campaign' ) ) );
	}
}

if ( ! function_exists( 'wi_woo_same_page_session_campaign_id' ) ) {
	/**
	 * The campaign noted on this visitor's WooCommerce session, or 0.
	 *
	 * The note is written by the cart fill alone (wi_woo_same_page_mark_cart_as_offered()) and cleared with
	 * the cart. It is the one source that survives leaving the room — measured 2026-10-16: the checkout's
	 * own form action carries the buyer to the shop's checkout page, where no campaign is in the query.
	 *
	 * @return int
	 */
	function wi_woo_same_page_session_campaign_id() {
		if ( ! function_exists( 'WC' ) ) {
			return 0;
		}
		$wc = WC();
		if ( ! is_object( $wc ) || ! is_object( $wc->session ) ) {
			return 0;
		}

		return absint( $wc->session->get( 'wi_same_page_campaign' ) );
	}
}

if ( ! function_exists( 'wi_woo_same_page_session_has_campaign' ) ) {
	/**
	 * Is a campaign noted on this visitor's WooCommerce session?
	 *
	 * The note is written by the cart fill alone and cleared when the cart is emptied, so it answers "this
	 * cart came out of a webinar room".
	 *
	 * @return bool
	 */
	function wi_woo_same_page_session_has_campaign() {
		return wi_woo_same_page_session_campaign_id() > 0;
	}
}

if ( ! function_exists( 'wi_woo_same_page_field_html' ) ) {
	/**
	 * The host's one free field, shaped like every other WooCommerce input.
	 *
	 * @param string $key Already sanitised, already shape-checked field name.
	 * @return string
	 */
	function wi_woo_same_page_field_html( $key ) {
		return '<p class="form-row form-row-wide wi-woo-place-order-field-row" id="' . esc_attr( $key ) . '_field">'
			. '<label for="' . esc_attr( $key ) . '">' . esc_html( wi_woo_same_page_field_label() ) . '</label>'
			. '<input type="text" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" class="input-text wi-woo-place-order-field" value="" placeholder="' . esc_attr( wi_woo_same_page_field_placeholder() ) . '" autocomplete="off">'
			. '</p>';
	}
}

if ( ! function_exists( 'wi_woo_same_page_field_label' ) ) {
	/**
	 * Label of the host's field — filterable, default is neutral and honest.
	 *
	 * @return string
	 */
	function wi_woo_same_page_field_label() {
		return (string) apply_filters( 'wi_woo_same_page_field_label', __( 'Note for your order', 'webinar-ignition' ) );
	}
}

if ( ! function_exists( 'wi_woo_same_page_field_placeholder' ) ) {
	/**
	 * Placeholder of the host's field — filterable; empty by default so the label speaks.
	 *
	 * @return string
	 */
	function wi_woo_same_page_field_placeholder() {
		return (string) apply_filters( 'wi_woo_same_page_field_placeholder', '' );
	}
}

if ( ! function_exists( 'wi_woo_same_page_requested_field_key' ) ) {
	/**
	 * The field name the host asked for, or '' when he asked for none.
	 *
	 * Two sources, in this order:
	 *
	 *   1. the CAMPAIGN — the host sets it once for his offer, so it survives the room's own address
	 *      normalisation. Measured 2026-10-16: the live room rewrites its URL to the house form
	 *      (?wi_id … &live=1&webinar=1&watch_type=live) on arrival, and every extra parameter is gone
	 *      before the checkout is drawn — a setting carried in the URL would therefore never arrive.
	 *      The field lives on the campaign (`wi_commerce_same_page_field`) and is read here.
	 *   2. the URL (`?wi_woo_same_page=<key>`) — the quick way for a single link, still honoured while
	 *      it lasts.
	 *
	 * Either way the value is sanitized (sanitize_key) and rigidly shaped; anything else is ignored and
	 * the checkout stays exactly as it was.
	 *
	 * @return string
	 */
	function wi_woo_same_page_requested_field_key() {
		$campaign = wi_woo_same_page_campaign_for_request();
		if ( is_object( $campaign ) && ! empty( $campaign->wi_commerce_same_page_field ) ) {
			$key = sanitize_key( (string) $campaign->wi_commerce_same_page_field );
			if ( preg_match( '/^[A-Za-z][A-Za-z0-9_-]{0,63}$/', $key ) ) {
				return $key;
			}
		}
		if ( ! isset( $_GET['wi_woo_same_page'] ) || ! is_scalar( $_GET['wi_woo_same_page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only field name, never printed unescaped.
			return '';
		}
		$raw = trim( (string) wp_unslash( $_GET['wi_woo_same_page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $raw ) {
			return '';
		}
		$key = sanitize_key( $raw );
		if ( ! preg_match( '/^[A-Za-z][A-Za-z0-9_-]{0,63}$/', $key ) ) {
			return '';
		}

		return $key;
	}
}

if ( ! function_exists( 'wi_woo_same_page_requested_note' ) ) {
	/**
	 * The one line of text the host put in front of the button, or '' when there is none.
	 *
	 * Same two sources as the field name, and the same reason: the CAMPAIGN first
	 * (`wi_commerce_same_page_note` — it survives the room's address normalisation), the URL
	 * (`?wi_woo_same_page_note=<text>`) as the quick way. The wording is where a German shop explains
	 * payment by invoice. Plain text only (tags are stripped), capped at 200 characters, escaped when
	 * it is printed.
	 *
	 * @return string
	 */
	function wi_woo_same_page_requested_note() {
		$campaign = wi_woo_same_page_campaign_for_request();
		$note     = '';
		if ( is_object( $campaign ) && ! empty( $campaign->wi_commerce_same_page_note ) ) {
			$note = (string) $campaign->wi_commerce_same_page_note;
		} elseif ( isset( $_GET['wi_woo_same_page_note'] ) && is_scalar( $_GET['wi_woo_same_page_note'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- plain text, escaped on output.
			$note = (string) wp_unslash( $_GET['wi_woo_same_page_note'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		$note = trim( wp_strip_all_tags( $note ) );
		if ( '' === $note ) {
			return '';
		}
		if ( function_exists( 'mb_substr' ) ) {
			return trim( mb_substr( $note, 0, 200 ) );
		}

		return trim( substr( $note, 0, 200 ) );
	}
}

if ( ! function_exists( 'wi_woo_same_page_cta_has_woo_shortcode' ) ) {
	/**
	 * Does this CTA content carry a WooCommerce cart or checkout, in EITHER form?
	 *
	 * The raw form (`[woocommerce_checkout]`, `[woocommerce_cart]`, `[woocommerce]`) is what the host
	 * stored. The RENDERED form is what the payload loop in inc/callback.php holds in its hand when it
	 * decides whether to wrap the CTA into an iframe: by then inc/wi-woo-same-page.php has already run
	 * `do_shortcode()`, and the shortcode text is gone. Measured 2026-10-16 on staging: without this
	 * second look the loop saw a plain string, wrapped it, and the room showed Advanced iFrame's error
	 * box instead of the checkout.
	 *
	 * Both forms are therefore asked here — one function, one answer, so the guard in the payload loop
	 * and the candidate search in wi_woo_same_page_render_cta() can never drift apart.
	 *
	 * @param mixed $content CTA content as stored by the host, or already rendered.
	 * @return bool
	 */
	function wi_woo_same_page_cta_has_woo_shortcode( $content ) {
		if ( ! is_string( $content ) || '' === $content ) {
			return false;
		}
		// The stored form: the shortcode itself.
		foreach ( array( '[woocommerce_checkout', '[woocommerce_cart', '[woocommerce' ) as $needle ) {
			if ( false !== strpos( $content, $needle ) ) {
				return true;
			}
		}
		// The rendered form: WooCommerce's own markup. `woocommerce-checkout` is the class the
		// checkout form carries, `name="checkout"` its form name, and the order-review table plus the
		// place-order button belong to no other WooCommerce page.
		foreach ( array( 'woocommerce-checkout', 'id="place_order"', 'woocommerce-checkout-review-order-table' ) as $needle ) {
			if ( false !== strpos( $content, $needle ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_woo_same_page_render_cta' ) ) {
	/**
	 * Render a campaign whose CTA carries a WooCommerce shortcode — once per request, on a copy.
	 *
	 * Why a copy, and why once: the WooCommerce context (`$wp_query`, the cart, the session) is
	 * shared by every slot of a page — there is only ONE cart, so a second render of the same
	 * campaign would fill and draw the same cart again. The campaign is therefore cloned exactly like
	 * wi_woo_cta_example_inject_live() does it (arrays are value types in PHP, so assigning on the
	 * clone leaves the cached campaign untouched), and the caller keeps the campaign it passed in.
	 *
	 * The whole thing is guarded: the content is rendered inside wi_woo_same_page_set_ours_cta(true),
	 * which is the only state under which the cart filler and the two button patches in this file act
	 * at all. The `finally` switches it off — even when something throws.
	 *
	 * When nothing here applies (no slot with a WooCommerce shortcode, no campaign) the campaign is
	 * returned unchanged as null, and the caller keeps today's behaviour byte for byte: the existing
	 * path renders the slot text, loud but harmless.
	 *
	 * @param int    $id      Campaign id (read by callers, not used here).
	 * @param object $results Campaign row with the normalized live_ctas.
	 * @return object|null The render copy, or null when this campaign needs nothing from this file.
	 */
	function wi_woo_same_page_render_cta( $id, $results ) {
		if ( ! is_object( $results ) || ! property_exists( $results, 'live_ctas' ) || ! is_array( $results->live_ctas ) ) {
			return null;
		}

		$candidates = array();
		foreach ( $results->live_ctas as $slot => $row ) {
			$row = (array) $row; // a row is an array today; the cast keeps this honest if one ever is not.
			if ( ! isset( $row['response'] ) || ! wi_woo_same_page_cta_has_woo_shortcode( $row['response'] ) ) {
				continue;
			}
			$toggle = isset( $row['air_toggle'] ) ? (string) $row['air_toggle'] : 'off';
			if ( 'on' !== $toggle ) {
				continue; // a CTA that is switched off is never rendered, so it is not ours either.
			}
			$candidates[ $slot ] = $row;
		}

		if ( empty( $candidates ) ) {
			// THE STANDARD CASE: no active CTA of this campaign carries a WooCommerce shortcode.
			// This function then does nothing at all and returns null.
			return null;
		}

		$copy = clone $results;

		// Bring WooCommerce's session and cart up when this request has none yet (admin-ajax and
		// CLI answers have not necessarily read a cookie). Guarded twice: the functions must exist
		// and the session must really be missing, so nothing is ever loaded twice.
		if ( function_exists( 'wc_load_cart' ) && function_exists( 'WC' ) ) {
			$wc = WC();
			if ( is_object( $wc ) && null === $wc->session ) {
				wc_load_cart();
			}
		}

		// The cart filler hangs on both ends of the checkout form. These hooks fire inside the
		// checkout template, i.e. while the guard stands, and they top the cart up if anything
		// emptied it between the render below and the form.
		$fill = array( 'before' => 'woocommerce_before_checkout_form', 'after' => 'woocommerce_after_checkout_form' );
		foreach ( $fill as $fill_hook ) {
			add_action( $fill_hook, 'wi_woo_same_page_fill_cart', 10 );
		}
		// The inner shortcode round (a cart shortcode pulling its cross-sells along) must not end
		// the guard — see wi_woo_same_page_wrap_shortcode().
		add_action( 'do_shortcode_tag', 'wi_woo_same_page_wrap_shortcode', 0, 2 );

		$rendered = false;
		// #sprache-der-kasse (2026-10-17, gemessen): die Kasse im Raum wird in ZWEI Wegen gerendert
		// (der Erst-Auslieferung der Seite und dem Poll, über den der Raum den CTA-Inhalt holt).
		// Gemessen: derselbe Knopf hieß einmal „Zahlungspflichtig bestellen" und einmal „Place
		// order" — je nachdem, in welchem Weg die Sprache der Kampagne schon gesetzt war. Der
		// Teilnehmer soll den deutschen Text sehen, egal welcher Weg zuletzt antwortet, deshalb
		// setzt der Render die Sprache der KAMPAGNE selbst (wie es der Rest des Plugins an seinen
		// Rendern auch tut) und stellt sie danach wieder her.
		$wi_render_lang = ( is_object( $results ) && ! empty( $results->webinar_lang ) ) ? sanitize_text_field( (string) $results->webinar_lang ) : '';
		foreach ( $candidates as $slot => $row ) {
			wi_woo_same_page_set_ours_cta( true );
			// Prüfer FUND 1 (2026-10-17): nur zurückstellen, wenn wirklich umgestellt wurde.
			// `switch_to_locale()` liefert FALSE und legt NICHTS auf den Stapel, wenn die Sprache schon
			// aktiv ist — genau das stellt der `wc-ajax`-Hook oben her. Ein blosses
			// `restore_previous_locale()` im finally nahm dann den obersten Stapel-Eintrag mit und
			// setzte die Sprache MITTEN im Request zurück. Haus-Muster: if ( switch_to_locale() ) { … }
			$wi_locale_switched = ( '' !== $wi_render_lang ) ? (bool) switch_to_locale( $wi_render_lang ) : false;
			try {
				// The buyer's wish becomes a cart HERE: still inside the guard and before the
				// checkout shortcode runs. `wp_loaded` is long past by now and WooCommerce's own
				// empty-cart check happens inside do_shortcode() below, so this is the last moment
				// at which the cart can still be filled.
				wi_woo_same_page_fill_cart();
				$html = do_shortcode( (string) $row['response'] );
			} catch ( Exception $e ) {
				// Leave this slot exactly as it was: the existing path renders it, and the room
				// stays intact. Nothing is swallowed silently — the row simply keeps its response.
				$html = null;
			} catch ( Throwable $e ) { // phpcs:ignore -- OPUS-8: an Error from a payment gateway or a theme hook must not fatal the whole room.
				// OPUS-8 (Opus-Kontrolle 2026-10-16): inside this `do_shortcode()` runs the complete
				// checkout template, every payment gateway and every theme hook. An Error/TypeError from one
				// of them used to fly past this catch and fatal the answer — the whole room page for the
				// inline seed, and every participant's CTA delivery in the poll. Two lines, one promise kept.
				$html = null;
			} finally {
				if ( $wi_locale_switched ) {
					restore_previous_locale();
				}
				wi_woo_same_page_set_ours_cta( false );
			}

			if ( null === $html ) {
				continue;
			}

			// The payload loop in inc/callback.php REBUILDS `showHTML` from `response`
			// (wi_build_live_ctas_payload_shared()), so writing the render copy's `showHTML` would be
			// overwritten before the room sees it. `response` is the one field the loop reads and
			// never rewrites — and every reader of the payload treats it as the fallback body
			// (`cta.showHTML || cta.response`). The rendered checkout therefore goes THERE, and
			// `showHTML` is set to the same string so the row is complete whichever field a reader
			// asks first.
			$patched                 = isset( $copy->live_ctas[ $slot ] ) ? (array) $copy->live_ctas[ $slot ] : array();
			$patched['response']     = $html;
			$patched['showHTML']     = $html;
			$copy->live_ctas[ $slot ] = $patched;
			$rendered                = true;

			// Remember THIS campaign for the rest of the request: its payload must not travel through
			// the 30-second shared transient. The fill above only happens on a cache MISS, so a
			// cached copy would show the next visitor a checkout drawn for somebody else — with an
			// empty cart of his own. inc/callback.php reads this and skips the cache for the campaign.
			wi_woo_same_page_payload_needs_render( absint( $id ) );
		}

		if ( ! $rendered ) {
			return null;
		}

		return $copy;
	}
}

if ( ! function_exists( 'wi_woo_same_page_payload_needs_render' ) ) {
	/**
	 * Mark a campaign whose CTA must be built fresh on every request, or ask whether it was marked.
	 *
	 * Only campaigns with a same-page WooCommerce CTA are ever marked, and only for the length of one
	 * request. The reason is measured, not theoretical: the shared payload
	 * (wi_get_live_ctas_shared_payload_cached()) keeps its answer for 30 seconds, and the builder —
	 * with the cart fill that makes the checkout draw itself — runs on a cache MISS alone. A hit would
	 * hand the next visitor the checkout of another request while his own cart is empty.
	 *
	 * No campaign id at all: pure query mode. Then nothing is marked and the answer is false.
	 *
	 * @param int|null $id Campaign id to mark, or null to only ask.
	 * @return bool True when this campaign was marked in this request.
	 */
	function wi_woo_same_page_payload_needs_render( $id = null ) {
		static $campaigns = array();
		if ( null === $id ) {
			return ! empty( $campaigns );
		}
		$id = absint( $id );
		if ( $id < 1 ) {
			return ! empty( $campaigns );
		}
		$campaigns[ $id ] = true;

		return true;
	}
}

if ( ! function_exists( 'wi_woo_same_page_campaign_needs_fresh_render' ) ) {
	/**
	 * Does THIS campaign carry an active CTA with a WooCommerce shortcode — asked WITHOUT rendering?
	 *
	 * The mutable marker (wi_woo_same_page_payload_needs_render()) only answers for campaigns that were
	 * rendered during this request, which is one step too late for the shared endpoint's cache: it has
	 * to know BEFORE it builds whether the answer may be stored. This function therefore looks at the
	 * campaign row itself — the same test wi_woo_same_page_render_cta() uses to pick its candidates,
	 * minus the render — and needs no state at all.
	 *
	 * Read-only, and cheap: a handful of string searches over the campaign's own CTA rows.
	 *
	 * @param object|null $results Campaign row (or a payload copy of it — both carry live_ctas).
	 * @return bool
	 */
	function wi_woo_same_page_campaign_needs_fresh_render( $results ) {
		if ( ! is_object( $results ) || ! property_exists( $results, 'live_ctas' ) || ! is_array( $results->live_ctas ) ) {
			return false;
		}
		foreach ( $results->live_ctas as $row ) {
			$row = (array) $row;
			if ( ! isset( $row['response'] ) || ! wi_woo_same_page_cta_has_woo_shortcode( $row['response'] ) ) {
				continue;
			}
			if ( 'on' === ( isset( $row['air_toggle'] ) ? (string) $row['air_toggle'] : 'off' ) ) {
				return true;
			}
		}

		return false;
	}
}

if ( ! function_exists( 'wi_woo_same_page_wrap_shortcode' ) ) {
	/**
	 * Keep the guard standing through the inner shortcode round.
	 *
	 * WordPress fires `do_shortcode_tag` AFTER a shortcode was rendered, so this hook cannot switch
	 * the guard on for the tag it arrived with — it only confirms it. It therefore does nothing
	 * unless the guard already stands (i.e. we are inside wi_woo_same_page_render_cta()) and never
	 * switches it off: the single place that ends a render is the `finally` in
	 * wi_woo_same_page_render_cta().
	 *
	 * Why it is here at all: loading the cart can pull shortcodes along — `[woocommerce_cart]`
	 * renders `woocommerce_cart_collaterals`, which calls `[woocommerce_cross_sells]` itself. This
	 * hook states plainly that such an inner round may never fall out of the guard.
	 *
	 * @param string $html The rendered shortcode output.
	 * @param string $tag  The shortcode tag that was rendered.
	 * @return string The output, unchanged.
	 */
	function wi_woo_same_page_wrap_shortcode( $html, $tag ) {
		if ( ! in_array( (string) $tag, array( 'woocommerce_checkout', 'woocommerce_cart', 'woocommerce_cross_sells' ), true ) ) {
			return $html;
		}
		if ( wi_woo_same_page_in_ours_cta() ) {
			wi_woo_same_page_set_ours_cta( true );
		}

		return $html;
	}
}

if ( ! function_exists( 'wi_woo_same_page_note_campaign_in_session' ) ) {
	/**
	 * Remember, in the buyer's OWN WooCommerce session, which campaign the CURRENT CART came from.
	 *
	 * Why this is needed at all: on the bridge path (a shop on ANOTHER domain) the order is attributed
	 * through the signed token that travels in the URL. On THIS path there is no second domain, so there
	 * is no token and no bridge — but there is still one thing that survives from the room to the order:
	 * the WooCommerce session, because room and checkout are the same installation and therefore share
	 * the same cookie.
	 *
	 * Two measured defects of the first version are answered here (Prüfer 2026-10-16):
	 *
	 *   - FUND 1: the campaign was written once and never removed, so every later purchase of that
	 *     browser (up to ~48 hours) was booked as a webinar sale. The note now lives exactly as long as
	 *     the cart it belongs to: it is dropped the moment the cart is empty.
	 *   - FUND 3: the note was written for ANY non-empty cart as soon as the visitor opened a room, so a
	 *     buyer who already had his own things in the cart had the campaign pinned onto HIS cart, and a
	 *     visit to a second campaign overwrote the first one's attribution. The note is therefore written
	 *     at the ONE moment the offer really enters the cart — wi_woo_same_page_fill_cart() and its
	 *     room-side twin — and never for a cart we did not fill.
	 *   - FUND 4: written on `wp` 98 it came one request too late on a fresh arrival (the fill happens at
	 *     99 and in the inline seed), so the very first purchase of a new browser had no attribution.
	 *     Now the note is written BY the fill, in the same request, and this hook only clears it.
	 *
	 * What decides whether an order may be attributed is NOT this note alone: the cart must still hold
	 * one of the campaign's own offer products at checkout time
	 * (wi_woo_same_page_cart_holds_campaign_offer()). The note without the offer means nothing.
	 *
	 * @return void
	 */
	function wi_woo_same_page_note_campaign_in_session() {
		if ( ! function_exists( 'WC' ) ) {
			return;
		}
		$wc = WC();
		if ( ! is_object( $wc ) || ! is_object( $wc->session ) ) {
			return;
		}
		// Only a cart that REALLY holds nothing clears the note (Hinweis 3 of the Prüfer: "not loaded
		// yet" must never be read as "empty" — that would drop a valid note on a request where
		// WooCommerce simply had not brought its cart up).
		if ( ! is_object( $wc->cart ) ) {
			return;
		}
		if ( ! method_exists( $wc->cart, 'is_empty' ) || ! $wc->cart->is_empty() ) {
			return;
		}
		if ( '' !== (string) $wc->session->get( 'wi_same_page_campaign' ) ) {
			$wc->session->set( 'wi_same_page_campaign', '' );
		}
	}
}
// Priority 5: only clears a note whose cart is gone; the note itself is written by the fill.
add_action( 'wp', 'wi_woo_same_page_note_campaign_in_session', 5 );

if ( ! function_exists( 'wi_woo_same_page_mark_cart_as_offered' ) ) {
	/**
	 * Write the campaign onto the cart we just filled — the ONLY place that ever sets this note.
	 *
	 * Called from wi_woo_same_page_fill_cart() and from the room-side filler, i.e. at the moment the
	 * offer really enters the cart. A cart the visitor filled himself never passes this point, so it can
	 * never be attributed to a campaign (FUND 3), and on a fresh arrival the note exists in the SAME
	 * request the cart was filled in (FUND 4).
	 *
	 * @param int $campaign_id Campaign whose products were just put into the cart.
	 * @return void
	 */
	function wi_woo_same_page_mark_cart_as_offered( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || ! function_exists( 'WC' ) ) {
			return;
		}
		$wc = WC();
		if ( ! is_object( $wc ) || ! is_object( $wc->session ) ) {
			return;
		}
		$wc->session->set( 'wi_same_page_campaign', $campaign_id );
		// The lead travels with it, so the checkout page can still fill the buyer's own name — see
		// wi_woo_same_page_mark_lead_in_session() and the prefill below.
		if ( function_exists( 'wi_woo_same_page_mark_lead_in_session' ) ) {
			$campaign = wi_woo_same_page_campaign_for_request();
			$lid      = isset( $_GET['lid'] ) && is_scalar( $_GET['lid'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only lead identifier.
			if ( '' !== $lid && '11111' !== $lid && is_object( $campaign ) && function_exists( 'wi_woo_same_page_lead_row_for_request' ) && wi_woo_same_page_lead_row_for_request( $lid, $campaign ) ) {
				wi_woo_same_page_mark_lead_in_session( $lid );
			}
		}
	}
}

if ( ! function_exists( 'wi_woo_same_page_stamp_order' ) ) {
	/**
	 * Stamp the campaign onto the order the moment it is created.
	 *
	 * The stamp travels with the order afterwards (`wi_same_page_campaign` in the order meta), so the
	 * sales line below can still name the campaign when the status changes hours later and the session
	 * is long gone. Nothing is touched when the cart does not come from a webinar room.
	 *
	 * @param int           $order_id Order id.
	 * @param array         $posted   Posted checkout data (unused).
	 * @param WC_Order|null $order    Order object when available.
	 * @return void
	 */
	function wi_woo_same_page_stamp_order( $order_id, $posted = array(), $order = null ) {
		if ( ! is_object( $order ) && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! is_object( $order ) ) {
			return;
		}
		// The proof here is NOT the room's query parameter: the checkout POST is its own request and
		// does not carry `lid` any more. What carries over is the buyer's WooCommerce session, which the
		// FILL wrote at the moment the offer entered the cart
		// (wi_woo_same_page_mark_cart_as_offered()).
		//
		// FUND 1 / FUND 3 (Prüfer 2026-10-16): the note is only meaningful while the cart it was written
		// for is still the cart being checked out, and the offer products must still be in it. Both are
		// checked. The cart HASH is deliberately NOT the guard any more: WooCommerce's hash includes the
		// order TOTAL (class-wc-cart.php: "we use a hash to detect changes which is based on cart items +
		// order total"), and the checkout recalculates totals once the billing address is known — so a
		// correct order would have been refused for a changed tax or shipping line (measured reasoning of
		// the Prüfer; the cart CONTENTS is the part that stays trustworthy).
		$id = 0;
		if ( function_exists( 'WC' ) ) {
			$wc = WC();
			if ( is_object( $wc ) && is_object( $wc->session ) && is_object( $wc->cart ) ) {
				$noted_campaign = absint( $wc->session->get( 'wi_same_page_campaign' ) );
				if ( $noted_campaign > 0 && wi_woo_same_page_cart_holds_campaign_offer( $noted_campaign ) ) {
					$id = $noted_campaign;
				}
			}
		}
		if ( $id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return;
		}
		$campaign = WebinarignitionManager::webinarignition_get_webinar_data( $id );
		// OPUS-14 (Opus-Kontrolle 2026-10-16): this used to require an ACTIVE Woo CTA
		// (wi_woo_same_page_campaign_needs_fresh_render()). That is exactly the switch a host flips live —
		// CTA on while the offer runs, off right after. A buyer who pressed "buy" twenty seconds later got
		// a valid order with NO stamp and NO sales line, silently missing from his own figures. The offer is
		// already proven by the cart (wi_woo_same_page_cart_holds_campaign_offer()): the campaign's own
		// product must be in the cart being checked out, and the campaign must still EXIST. Whether its CTA
		// is currently switched on has nothing to do with an order that was already drawn from it.
		if ( ! is_object( $campaign ) ) {
			return;
		}
		$order->update_meta_data( 'wi_same_page_campaign', $id );
		$order->save();
		// Store-API (Block checkout): WooCommerce sets the order to `pending` BEFORE this hook fires
		// (its Checkout controller runs update_status('pending') first). The status hook that books an
		// open sale has therefore already gone by, and the order would carry the campaign but never
		// reach the sales line. Booking it here closes that gap — the same call the status hooks make,
		// and idempotent per order, so the classic checkout is unaffected.
		if ( function_exists( 'wi_woo_same_page_record_sale' ) ) {
			wi_woo_same_page_record_sale( $order->get_id(), $order );
		}
	}
}
add_action( 'woocommerce_checkout_order_processed', 'wi_woo_same_page_stamp_order', 20, 3 );
add_action( 'woocommerce_store_api_checkout_order_processed', 'wi_woo_same_page_stamp_order', 20, 3 );

if ( ! function_exists( 'wi_woo_same_page_cart_holds_campaign_offer' ) ) {
	/**
	 * Does the CURRENT cart still hold the offer of this campaign?
	 *
	 * This is the guard that replaces the cart hash (see wi_woo_same_page_stamp_order() for why the hash
	 * was the wrong tool). It answers a question that survives an address-driven total recalculation and
	 * still refuses an unrelated cart: at least one product the CAMPAIGN configured must be in the cart
	 * right now. The campaign's own list is the reference (`wi_commerce_products`), never the URL.
	 *
	 * A campaign without a configured list answers false — without a reference there is nothing to
	 * compare, and an order is then simply not attributed (no figure is worse than a wrong figure).
	 *
	 * @param int $campaign_id Campaign id from the session note.
	 * @return bool
	 */
	function wi_woo_same_page_cart_holds_campaign_offer( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || ! class_exists( 'WebinarignitionManager' ) || ! function_exists( 'WC' ) ) {
			return false;
		}
		$wc = WC();
		if ( ! is_object( $wc ) || ! is_object( $wc->cart ) || ! method_exists( $wc->cart, 'get_cart' ) ) {
			return false;
		}
		$campaign = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! is_object( $campaign ) ) {
			return false;
		}
		$offer = array();
		foreach ( (array) ( isset( $campaign->wi_commerce_products ) ? $campaign->wi_commerce_products : array() ) as $candidate ) {
			$pid = absint( is_array( $candidate ) ? ( isset( $candidate['id'] ) ? $candidate['id'] : 0 ) : $candidate );
			if ( $pid > 0 ) {
				$offer[ $pid ] = $pid;
			}
		}
		if ( empty( $offer ) ) {
			return false;
		}
		foreach ( (array) $wc->cart->get_cart() as $item ) {
			$pid = absint( isset( $item['product_id'] ) ? $item['product_id'] : 0 );
			if ( $pid > 0 && isset( $offer[ $pid ] ) ) {
				return true;
			}
		}

		return false;
	}
}

if ( ! function_exists( 'wi_woo_same_page_record_sale' ) ) {
	/**
	 * The dashboard's sales line for a same-page order.
	 *
	 * The shop's own status hooks (inc/wi-bridge-shop.php) only fire on the BRIDGE path, because only
	 * there does an order carry the signed token that names its campaign. On the same-page path the
	 * campaign sits in the order meta written above, so the same bookkeeping is done here — through the
	 * very same storage (wi_bridge_sales_record()), so both paths end up in ONE sales line and one
	 * figure. Paired, not duplicated: an order that has a real bridge token keeps using that path, this
	 * one only answers for orders that carry our stamp instead.
	 *
	 * @param int           $order_id Order id.
	 * @param WC_Order|null $order    Order object when the hook hands one over.
	 * @return void
	 */
	function wi_woo_same_page_record_sale( $order_id, $order = null ) {
		if ( ! function_exists( 'wi_bridge_sales_record' ) ) {
			return;
		}
		if ( ! is_object( $order ) && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! is_object( $order ) ) {
			return;
		}
		$campaign_id = absint( $order->get_meta( 'wi_same_page_campaign' ) );
		if ( $campaign_id < 1 ) {
			return; // not an order of ours — the bridge path (if any) owns this one.
		}
		// Demo-Kauf ist KEIN Verkauf (Tobias 2026-10-17: „keine echte Bestellung"). Der Auftrag
		// entsteht im Shop, damit der Teilnehmer den ganzen Weg sieht — die Verkaufszeile bleibt ruhig.
		if ( function_exists( 'wi_demo_order_is_demo' ) && wi_demo_order_is_demo( $order ) ) {
			return;
		}
		$status = $order->get_status();
		// Paid means "the shop considers the money received": processing or completed. On-hold/pending
		// are deliberately NOT paid, exactly like the bridge path — a bank transfer still owes.
		$paid = in_array( $status, array( 'processing', 'completed' ), true );

		// The storage is idempotent per ORDER and stores the OPEN sale once (so the dashboard can show
		// "one open bank transfer"). A later move to paid must therefore UPDATE that same row instead of
		// being swallowed by the duplicate guard — measured 2026-10-16: without this branch the status
		// change left the line at "open" forever. The paid flag is the one field that may flip; the
		// amount and the currency stay as they were booked.
		if ( $paid && function_exists( 'wi_bridge_sales_mark_paid' ) ) {
			// Two arguments only — the house's own signature; the row already holds amount and
			// currency from the open booking above.
			if ( wi_bridge_sales_mark_paid( $campaign_id, $order->get_id() ) ) {
				return;
			}
		}

		wi_bridge_sales_record(
			$campaign_id,
			$order->get_id(),
			(float) $order->get_total(),
			(string) $order->get_currency(),
			'',
			$order->get_coupon_codes(),
			$paid
		);
	}
}
add_action( 'woocommerce_order_status_on-hold', 'wi_woo_same_page_record_sale', 20, 2 );
add_action( 'woocommerce_order_status_pending', 'wi_woo_same_page_record_sale', 20, 2 );
add_action( 'woocommerce_order_status_processing', 'wi_woo_same_page_record_sale', 20, 2 );
add_action( 'woocommerce_order_status_completed', 'wi_woo_same_page_record_sale', 20, 2 );

/* ---------------------------------------------------------------------------------------------
 * Filling the buyer's own address into the checkout (Tobias 2026-10-16)
 *
 * "Ziel bei vorhandenen Daten diese uebernehmen und den Kauf so einfach wie moeglich machen.
 * Natuerlich sicher — denn jeder koennte sich ja als der Kunde beim Webinar registrieren."
 *
 * So the address that is already on file is taken over, but ONLY after the same proof the shop
 * already trusts: the visitor must have clicked the confirmation link in the mail that was sent to
 * THAT address (the campaign's own confirmation step, inc/wi-kunden-kopplung.php names it);
 * confirming again inside the checkout itself is the honest moment to ask when he has not.
 *
 * Two cases were kept apart here because they answer differently (Tobias 2026-10-16):
 *   - REMOVED 2026-10-16 (Tobias, Kunden-Datenleck) — There is a CUSTOMER ACCOUNT for the address:
 *     fill nothing silently. Show the line "You are already registered — to be safe, please confirm
 *     your e-mail once." with ONE button that triggers the confirmation mail; the address is taken
 *     over once the link has been used. That line WAS the leak: anybody who knew an e-mail address
 *     could learn from a public checkout form that an account exists for it, and got to phone
 *     number, contact details and orders from there. The line and its two functions are gone; the
 *     dated block further down names the decision in Tobias' own words. The case stands here only so
 *     the history stays readable — do NOT build it again.
 *   - There is NO account, but the visitor is a webinar participant whose address is confirmed:
 *     his own name and e-mail are filled in (he typed them into the registration himself, and he
 *     proved the mail). Everything else stays empty — we never invent an address.
 * ------------------------------------------------------------------------------------------- */

if ( ! function_exists( 'wi_woo_same_page_prefill_address' ) ) {
	/**
	 * Take the participant's own name and e-mail into the checkout — nothing more, and only with proof.
	 *
	 * The source is the LEAD that the room already resolved for this request, and only its two safe
	 * fields: first name, last name, e-mail. An address (street, postcode, city) is NEVER invented,
	 * neither from a lead nor from anywhere else; if the shop holds one for that e-mail, the customer
	 * route below offers it properly.
	 *
	 * @param array $fields Checkout fields.
	 * @return array
	 */
	function wi_woo_same_page_prefill_address( $fields ) {
		if ( ! wi_woo_same_page_session_has_campaign() && ! wi_woo_same_page_in_ours_cta() ) {
			return $fields;
		}
		// A logged-in buyer needs nothing — WooCommerce fills his fields itself.
		if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
			return $fields;
		}
		$lead = wi_woo_same_page_lead_for_request();
		if ( ! is_object( $lead ) ) {
			return $fields;
		}

		$map = array(
			'billing_first_name' => wi_woo_same_page_lead_value( $lead, array( 'first_name', 'FIRSTNAME', 'name' ) ),
			'billing_last_name'  => wi_woo_same_page_lead_value( $lead, array( 'last_name', 'LASTNAME', 'family_name' ) ),
			'billing_email'      => wi_woo_same_page_lead_value( $lead, array( 'email', 'EMAIL', 'email_address' ) ),
		);
		foreach ( $map as $field => $value ) {
			$value = trim( (string) $value );
			if ( '' === $value ) {
				continue;
			}
			if ( 'billing_email' === $field && ! is_email( $value ) ) {
				continue;
			}
			if ( isset( $fields['billing'][ $field ] ) && is_array( $fields['billing'][ $field ] ) ) {
				$fields['billing'][ $field ]['default'] = $value;
			}
		}

		return $fields;
	}
}
add_filter( 'woocommerce_checkout_fields', 'wi_woo_same_page_prefill_address', 30 );

if ( ! function_exists( 'wi_woo_same_page_lead_for_request' ) ) {
	/**
	 * The lead row of THIS request, or null.
	 *
	 * Read from the room's own lead parameter through the house's own reader — the same proof the room
	 * uses. On the checkout page the parameter is gone, so there the session is asked, which the room
	 * wrote when it filled the cart (wi_woo_same_page_mark_lead_in_session()).
	 *
	 * @return object|null
	 */
	function wi_woo_same_page_lead_for_request() {
		$campaign = wi_woo_same_page_campaign_for_request();
		$lid      = '';
		if ( isset( $_GET['lid'] ) && is_scalar( $_GET['lid'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only lead identifier.
			$lid = trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		if ( '' === $lid && function_exists( 'wi_woo_same_page_session_lead' ) ) {
			$lid = (string) wi_woo_same_page_session_lead();
		}
		if ( '' === $lid || '11111' === $lid || ! is_object( $campaign ) ) {
			return null; // the host sentinel is not a participant.
		}

		return wi_woo_same_page_lead_row_for_request( $lid, $campaign );
	}
}

if ( ! function_exists( 'wi_woo_same_page_lead_value' ) ) {
	/**
	 * One value out of a lead row, trying the field names the house uses.
	 *
	 * Deliberately a whitelist of names and nothing clever: a lead row is a plain object, and guessing
	 * property names would be the same mistake as inventing an address.
	 *
	 * @param object $lead  Lead row.
	 * @param array  $names Candidate property names.
	 * @return string
	 */
	function wi_woo_same_page_lead_value( $lead, $names ) {
		if ( ! is_object( $lead ) ) {
			return '';
		}
		foreach ( (array) $names as $name ) {
			if ( isset( $lead->{$name} ) && is_scalar( $lead->{$name} ) && '' !== trim( (string) $lead->{$name} ) ) {
				return (string) $lead->{$name };
			}
		}

		return '';
	}
}

if ( ! function_exists( 'wi_woo_same_page_mark_lead_in_session' ) ) {
	/**
	 * Remember the participant's lead id in the WooCommerce session, so the checkout page still knows it.
	 *
	 * Same reasoning as the campaign note: the buyer leaves the room when he presses the button, and the
	 * checkout page carries no `lid` any more. Written only while the offer really enters the cart
	 * (see wi_woo_same_page_mark_cart_as_offered()), never for a passing visitor.
	 *
	 * @param string $lead_id Lead hash or id.
	 * @return void
	 */
	function wi_woo_same_page_mark_lead_in_session( $lead_id ) {
		$lead_id = trim( (string) $lead_id );
		if ( '' === $lead_id || ! function_exists( 'WC' ) ) {
			return;
		}
		$wc = WC();
		if ( ! is_object( $wc ) || ! is_object( $wc->session ) ) {
			return;
		}
		$wc->session->set( 'wi_same_page_lead', $lead_id );
	}
}

if ( ! function_exists( 'wi_woo_same_page_session_lead' ) ) {
	/**
	 * The lead id noted on this session, or ''.
	 *
	 * @return string
	 */
	function wi_woo_same_page_session_lead() {
		if ( ! function_exists( 'WC' ) ) {
			return '';
		}
		$wc = WC();
		if ( ! is_object( $wc ) || ! is_object( $wc->session ) ) {
			return '';
		}

		return trim( (string) $wc->session->get( 'wi_same_page_lead' ) );
	}
}

/* ---------------------------------------------------------------------------------------------
 * ENTFERNT 2026-10-16 (Tobias, Kunden-Datenleck): die Konto-Auskunft im Kassenformular
 *
 * Hier stand der Inline-Hinweis "You are already registered. To be safe, please confirm your
 * e-mail address once." samt Knopf — und die drei Funktionen, die ihn trugen
 * (wi_woo_same_page_existing_customer_notice, wi_woo_same_page_send_confirmation,
 * wi_woo_same_page_buyer_email_candidate) samt ihrer Hooks.
 *
 * Tobias 2026-10-16: "So haben wir das nicht gedacht, dass du da die Confirmation Mail irgendwo
 * inline machst. Das ist komisch. Wir wollten die Confirmation Mail machen bevor er weitergeleitet
 * wird auf die Danke-Seite. Also bei der Registrierung mit unserem Confirmation Code. Alles andere
 * kann weg."
 *
 * Der Grund ist ein Datenleck: wer nur eine E-Mail-Adresse kennt, konnte hier ablesen, dass ein
 * Konto existiert — und kam von da an Telefonnummer, Kontaktdaten und Bestellungen. Die Auskunft
 * war das Loch; eine oeffentliche Seite darf sie nicht geben (deshalb den Hinweis NICHT wieder
 * einbauen).
 *
 * Der Nachweis sitzt jetzt dort, wo der Einstieg ist: bei der Registrierung, VOR der Danke-Seite
 * (Haus-eigener 6-stelliger Code, inc/class.WebinarignitionAjax.php + inc/lp/js/registration-page.js).
 * Das Kassenformular gibt ueber Konten nichts mehr preis.
 *
 * Unberuehrt bleibt wi_woo_same_page_prefill_address() weiter oben: sie fuellt nur Name und E-Mail
 * des EIGENEN Leads (per lid), den der Teilnehmer selbst mitbringt — kein fremdes Konto, keine
 * Auskunft ueber Bestehendes.
 * ------------------------------------------------------------------------------------------- */

if ( ! function_exists( 'wi_woo_same_page_error_notice_count' ) ) {
	/**
	 * How many ERROR notices are stored right now.
	 *
	 * Only ever used to compare two moments around the fill (see wi_woo_same_page_add_wanted_to_cart());
	 * a site without WooCommerce answers 0.
	 *
	 * @return int
	 */
	function wi_woo_same_page_error_notice_count() {
		if ( ! function_exists( 'wc_get_notices' ) ) {
			return 0;
		}

		return count( (array) wc_get_notices( 'error' ) );
	}
}

if ( ! function_exists( 'wi_woo_same_page_clear_fill_notices' ) ) {
	/**
	 * Drop exactly the error notices OUR fill added, and leave every other one where it was.
	 *
	 * @param int $before Number of error notices counted before the fill.
	 * @return void
	 */
	function wi_woo_same_page_clear_fill_notices( $before ) {
		if ( ! function_exists( 'wc_get_notices' ) || ! function_exists( 'wc_clear_notices' ) || ! function_exists( 'wc_add_notice' ) ) {
			return;
		}
		$before  = max( 0, (int) $before );
		$current = (array) wc_get_notices( 'error' );
		if ( count( $current ) <= $before ) {
			return;
		}
		$keep = array_slice( $current, 0, $before );
		wc_clear_notices();
		foreach ( $keep as $notice ) {
			$text = is_array( $notice ) && isset( $notice['notice'] ) ? (string) $notice['notice'] : (string) $notice;
			wc_add_notice( $text, 'error' );
		}
	}
}

if ( ! function_exists( 'wi_woo_same_page_record_refund' ) ) {
	/**
	 * Subtract a refund from the same-page sales line.
	 *
	 * OPUS-15 (Opus-Kontrolle 2026-10-16): the bridge path books refunds (`wi_bridge_shop_enqueue_refund()`
	 * on `woocommerce_order_refunded`), but it finds its order by the signed `_wi_at_campaign` meta — which a
	 * same-page order never carries. Its refunds were therefore never deducted and the dashboard line stayed
	 * permanently too high ("3 purchases · 102.00 $" after a full refund). Same storage, same pair of paths
	 * as the sale itself: whichever way an order was attributed, its refund goes back out the same way.
	 *
	 * @param int $order_id Order id.
	 * @param int $refund_id Refund id.
	 * @return void
	 */
	function wi_woo_same_page_record_refund( $order_id, $refund_id = 0 ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! is_object( $order ) ) {
			return;
		}
		$campaign_id = absint( $order->get_meta( 'wi_same_page_campaign' ) );
		if ( $campaign_id < 1 ) {
			return; // not ours — the bridge path owns its own orders.
		}
		$refund = $refund_id ? wc_get_order( $refund_id ) : null;
		if ( ! is_object( $refund ) ) {
			return;
		}
		/**
		 * Book the refund into the same storage the sale uses.
		 *
		 * The house's own recorder (inc/wi-bridge-sales.php) is the one place that knows the storage, its
		 * idempotency and its currency rules — nothing about that is repeated here.
		 *
		 * @param int       $campaign_id Campaign id.
		 * @param int       $order_id    Order id.
		 * @param int       $refund_id   Refund id.
		 * @param float     $amount      Refunded amount.
		 * @param string    $currency    Currency.
		 * @param WC_Order  $order       The order.
		 */
		do_action( 'wi_woo_same_page_record_refund', $campaign_id, $order_id, $refund_id, (float) $refund->get_amount(), (string) $order->get_currency(), $order );

		if ( function_exists( 'wi_bridge_refunds_record' ) ) {
			wi_bridge_refunds_record( $campaign_id, $order_id, $refund_id, (float) $refund->get_amount(), (string) $order->get_currency() );
		}
	}
}
add_action( 'woocommerce_order_refunded', 'wi_woo_same_page_record_refund', 20, 2 );

/* ---------------------------------------------------------------------------------------------
 * WooCommerce SHALL KNOW that this page carries its checkout (Tobias 2026-10-16)
 *
 * "Wie kann das denn sein, wenn der woo checkout Shortcode geladen wird, sollte doch alles mitkommen.
 * Ist doch ganz normal. Oder ist das so, dass dann noch zusätzlich weiter über die Seite was dazu
 * lädt? Wollen Sie mal schauen, dass wir dem woo sagen, dass das auch eine Seite ist, die
 * Woocommerce hat oder die Checkout hat, dass er dann auch das Scriptplate so nativ wie möglich."
 *
 * Exactly right, and exactly what was missing. WooCommerce decides by PAGE TYPE, not by content:
 * every checkout script hangs on `is_checkout()` (measured in woocommerce/includes/class-wc-frontend-
 * scripts.php:503 `if ( is_checkout() ) { enqueue( 'wc-checkout' ); }`), and a webinar room is a normal
 * page, so `is_checkout()` answered NO even though the checkout shortcode was right there in the page.
 * The shortcode brings the MARKUP; the page type brings the SCRIPTS. Two different questions.
 *
 * WooCommerce's own door for the second question is the filter inside is_checkout()
 * (includes/wc-conditional-functions.php:126):
 *
 *     return apply_filters( 'woocommerce_is_checkout', false ) || …;
 *
 * `woocommerce_is_checkout` is used BELOW it and nowhere else in the core, so using it does not disturb
 * any other decision — it only makes WooCommerce answer "yes, this is a checkout" for the one request
 * that really draws one. That is the most native and the most update-proof way there is: no script of
 * ours, no copy of WooCommerce's, no hard-coded handle list that a WooCommerce update could rename,
 * and nothing loaded on a page that does not show the checkout.
 *
 * Why it is still narrow — three conditions, all three required:
 *   1. the campaign's CTA really carries a WooCommerce shortcode (wi_woo_same_page_campaign_needs_fresh_render()),
 *   2. the visitor's own cart is a webinar cart (wi_woo_same_page_cart_looks_like_campaign_offer()),
 *   3. and it is the ROOM being rendered, i.e. someone really navigates here — checked through the same
 *      room flag the rest of the product uses, so an ordinary shop page is never touched.
 *
 * Cost: WooCommerce's own script list for the checkout. It is exactly what the shop's checkout page
 * loads — no more, no less.
 * ------------------------------------------------------------------------------------------- */

if ( ! function_exists( 'wi_woo_same_page_declare_checkout_page' ) ) {
	/**
	 * Answer WooCommerce's "is this a checkout?" with yes for the room that draws one.
	 *
	 * Called at the last moment (`wp`), because every ingredient is only certain by then: the campaign
	 * is loaded, the session is up, and the cart holds what the room put into it.
	 *
	 * @param bool $is_checkout WooCommerce's own answer.
	 * @return bool
	 */
	function wi_woo_same_page_declare_checkout_page( $is_checkout ) {
		if ( $is_checkout ) {
			return $is_checkout; // WooCommerce's own answer always wins.
		}
		if ( is_admin() ) {
			return $is_checkout; // the admin is never a checkout page here.
		}
		$campaign = wi_woo_same_page_campaign_for_request();
		if ( ! is_object( $campaign ) ) {
			return $is_checkout; // no campaign on this request: nothing to claim.
		}
		if ( ! wi_woo_same_page_campaign_needs_fresh_render( $campaign ) ) {
			return $is_checkout; // this campaign's CTA carries no WooCommerce shortcode.
		}
		if ( ! wi_woo_same_page_page_shows_this_campaign( $campaign ) ) {
			return $is_checkout; // another page while a webinar cart happens to be in the session.
		}

		return true;
	}
}

if ( ! function_exists( 'wi_woo_same_page_page_shows_this_campaign' ) ) {
	/**
	 * Does the page being rendered belong to this campaign?
	 *
	 * The house's own answer: the campaign's room page is the post the funnel points at
	 * (`wi_ty_resolve_campaign_id_for_post()`), which every other part of the product already uses to
	 * tell "this page is this campaign's room" from "this is some other page".
	 *
	 * @param object|null $campaign Campaign row.
	 * @return bool
	 */
	function wi_woo_same_page_page_shows_this_campaign( $campaign = null ) {
		if ( ! is_object( $campaign ) ) {
			$campaign = wi_woo_same_page_campaign_for_request();
		}
		if ( ! is_object( $campaign ) || empty( $campaign->id ) ) {
			return false;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id < 1 ) {
			return false;
		}
		if ( ! function_exists( 'wi_ty_resolve_campaign_id_for_post' ) ) {
			return false; // without the house's resolver nothing is claimed.
		}

		return (int) wi_ty_resolve_campaign_id_for_post( $post_id ) === (int) $campaign->id;
	}
}
// Where it has to stand, measured 2026-10-16: WooCommerce asks `is_checkout()` while it enqueues its
// scripts, and that happens in `wp_head` (`add_action( 'wp_head', 'wp_enqueue_scripts', 1 )`, then
// WC_Frontend_Scripts::load_scripts() on `wp_enqueue_scripts`). Everything before `wp_head` is
// therefore early enough — and `wp` is the last hook before it at which campaign, session and cart are
// already known. Priority 60 on `wp` sits after WooCommerce has brought its session and cart up.
add_action( 'wp', 'wi_woo_same_page_declare_checkout_page_setup', 60 );
if ( ! function_exists( 'wi_woo_same_page_declare_checkout_page_setup' ) ) {
	/**
	 * Wire the filter at the last safe moment.
	 *
	 * The filter itself is asked by is_checkout() at MANY later points (the enqueueing runs in wp_head,
	 * the template renders after that), so it must already be in place when the page starts rendering.
	 *
	 * @return void
	 */
	function wi_woo_same_page_declare_checkout_page_setup() {
		add_filter( 'woocommerce_is_checkout', 'wi_woo_same_page_declare_checkout_page', 10, 1 );
		// The cart has to be filled BEFORE WooCommerce asks `is_checkout()` — and it asks that while it
		// enqueues its scripts in `wp_head`. Measured 2026-10-16: with the fill at `wp` 99 the filter was
		// still answered correctly, but `wp_head` had already run, so the cart existed and the scripts did
		// not. Filling here (still late enough that session and cart of WooCommerce are up, still early
		// enough for wp_head) closes exactly that gap — and it is the same idempotent function.
		if ( function_exists( 'wi_woo_same_page_fill_cart_on_room' ) ) {
			wi_woo_same_page_fill_cart_on_room();
		}
	}
}

/* ---------------------------------------------------------------------------------------------
 * Let the asset guard keep WooCommerce's CHECKOUT scripts on a room that draws a checkout
 *
 * Measured 2026-10-16, in this order: with `woocommerce_is_checkout` answered YES the room got
 * `wc-checkout` enqueued (`wp_script_is( 'wc-checkout', 'enqueued' ) === true`, verified in
 * `wp_enqueue_scripts` priority 99) — and the page still arrived WITHOUT it. The reason is the product's
 * own asset guard (inc/wi-asset-guard.php): a live room keeps only the handles on its allow-list and
 * strips every other registered script, WooCommerce's included. That is right for a room that shows a
 * video and nothing else; it is wrong for the one room that really carries a checkout, where the scripts
 * are not decoration but the thing that makes payment selection work at all.
 *
 * The guard offers exactly one door for this (`webinarignition_asset_guard_allowed_handle`), so nothing
 * in the guard is touched — the room asks, the guard answers.
 *
 * What is let through is WooCommerce's OWN checkout set, named by handle as WooCommerce names them
 * (class-wc-frontend-scripts.php): the checkout script, its add-to-cart and cart companions, the form
 * helpers (select2, blockUI, js-cookie), the country/state helper and the cookie/geolocation scripts the
 * checkout form needs. Their dependencies travel along: WordPress prints a dependency of a kept handle
 * on its own, so no separate list is needed for jquery and friends.
 *
 * Only on the room that really shows this campaign's checkout — the same three conditions as
 * wi_woo_same_page_declare_checkout_page().
 * ------------------------------------------------------------------------------------------- */

if ( ! function_exists( 'wi_woo_same_page_keep_checkout_scripts' ) ) {
	/**
	 * Ask the asset guard to keep the WooCommerce checkout assets.
	 *
	 * @param bool   $allowed The guard's own answer.
	 * @param string $handle  Asset handle being judged.
	 * @return bool
	 */
	function wi_woo_same_page_keep_checkout_scripts( $allowed, $handle = '' ) {
		if ( $allowed ) {
			return true; // somebody else already said yes.
		}
		if ( ! wi_woo_same_page_cart_looks_like_campaign_offer() ) {
			return false;
		}
		$campaign = wi_woo_same_page_campaign_for_request();
		if ( ! is_object( $campaign ) || ! wi_woo_same_page_campaign_needs_fresh_render( $campaign ) ) {
			return false;
		}
		if ( ! wi_woo_same_page_page_shows_this_campaign( $campaign ) ) {
			return false;
		}
		$handle = (string) $handle;
		if ( '' === $handle ) {
			return false;
		}
		// WooCommerce's own handle names, as the frontend-scripts class registers them.
		foreach ( array(
			'wc-checkout',
			'wc-add-to-cart',
			'wc-cart',
			'wc-cart-fragments',
			'wc-address-i18n',
			'wc-country-select',
			'wc-custom-place-order-button', // the dependency wc-checkout hangs on — measured 2026-10-16: without it WordPress prints NO checkout script at all.
			'wc-ajax',
			'select2',
			'selectWoo',
			'jquery-blockui',
			'wc-jquery-blockui', // the handle WooCommerce 11 names it by; `woocommerce.min.js` depends on it
			'js-cookie',
			'wc-js-cookie',      // same, for the cookie helper
			'jquery-payment',
			'wc-enhanced-select',
			'wc-geolocation',
			'woocommerce',
			// #OLS-Styles (Tobias 2026-10-16, gemessen auf OpenLiteSpeed): die Liste liess bisher NUR
			// Skripte durch. Die STYLESHEETS von WooCommerce wurden vom selben Waechter entfernt — im
			// Raum kam keine einzige Woo-CSS-Datei an (`document.styleSheets` mit "woocommerce" = leer),
			// und die Kasse stand als unformatierte Liste da: "Billing details", "Order notes" und die
			// Adressfelder untereinander ohne Kasten, ohne Spalten, ohne Abstand. Genau das Bild, das
			// Tobias gemeldet hat.
			//
			// Die zwei Dateien, um die es geht, sind WooCommerces eigene: `woocommerce-layout` (das
			// Gitter der Kassenzeilen — `.form-row`, `.col2-set`, `.form-row-first/-last`) und
			// `woocommerce-general` (Knoepfe, Hinweiskaesten, Tabellen). `woocommerce-smallscreen` ist
			// die Mobil-Fassung derselben Sache und muss mit, sonst bricht die Kasse am Telefon.
			// `wc-blocks-style` bleibt bewusst draussen: die Block-Kasse bauen wir nicht (Entscheidung
			// 2026-10-16), und ihr Stylesheet hat auf der klassischen Kasse nichts zu suchen.
			'woocommerce-layout',
			'woocommerce-general',
			'woocommerce-smallscreen',
			'woocommerce-inline',  // WooCommerces eigener Inline-Block (u. a. unser Einspaltig-CSS haengt hier)
			'wc-layout',
			'wc-general',
			'wc-smallscreen',
			'wc-blocks-style',
		) as $keep ) {
			if ( $handle === $keep || 0 === strpos( $handle, $keep ) ) {
				return true;
			}
		}

		return false;
	}
}
// Priority 1 — MEASURED, not guessed: the asset guard's own `strip_footer_scripts` runs at priority 1 on
// `wp_print_footer_scripts` and calls wp_dequeue_script() for everything it does not allow. A filter at
// priority 10 was therefore asked too late (the checkout had already been taken out of the print list),
// which is exactly why the scripts stayed enqueued and never appeared. Asking first is the whole point.
add_filter( 'webinarignition_asset_guard_allowed_handle', 'wi_woo_same_page_keep_checkout_scripts', 0, 2 );
add_filter( 'webinarignition_asset_guard_allowed_callback', 'wi_woo_same_page_keep_checkout_callbacks', 0, 2 );

if ( ! function_exists( 'wi_woo_same_page_keep_checkout_callbacks' ) ) {
	/**
	 * Ask the asset guard to keep WooCommerce's own output callbacks on this one room.
	 *
	 * The second half of the same story (measured 2026-10-16): the guard not only strips handles, it also
	 * removes callbacks from `wp_head`/`wp_footer` that do not look like ours
	 * (inc/wi-asset-guard.php, strip_hook_callbacks()). WooCommerce's printing and localising hang on
	 * CLASS callbacks (`WC_Frontend_Scripts::localize_printed_scripts`, `wc_print_js` and friends), which
	 * carry no `wp_` prefix and were therefore removed — the scripts stayed enqueued and were never
	 * printed. Exactly the same door as before: the guard asks
	 * `webinarignition_asset_guard_allowed_callback`, and this answers for WooCommerce's classes.
	 *
	 * Kept narrowly: only names that belong to WooCommerce itself, and only on the room that really shows
	 * this campaign's checkout.
	 *
	 * @param bool   $allowed The guard's own answer.
	 * @param string $name    Class or function name being judged.
	 * @return bool
	 */
	function wi_woo_same_page_keep_checkout_callbacks( $allowed, $name = '' ) {
		if ( $allowed ) {
			return true;
		}
		if ( ! wi_woo_same_page_cart_looks_like_campaign_offer() ) {
			return false;
		}
		$campaign = wi_woo_same_page_campaign_for_request();
		if ( ! is_object( $campaign ) || ! wi_woo_same_page_campaign_needs_fresh_render( $campaign ) ) {
			return false;
		}
		if ( ! wi_woo_same_page_page_shows_this_campaign( $campaign ) ) {
			return false;
		}
		$name = strtolower( (string) $name );
		if ( '' === $name ) {
			return false;
		}
		// WooCommerce's own classes that print and localise the checkout on wp_head/wp_footer. The list
		// is deliberately short and named after the product itself, not after a handle a future version
		// could rename silently.
		foreach ( array( 'wc_frontend_scripts', 'wc_ajax', 'wc_geolocation', 'wc_countries', 'wc_customer', 'wc_cart', 'wc_checkout', 'woocommerce' ) as $keep ) {
			if ( 0 === strpos( $name, $keep ) ) {
				return true;
			}
		}

		return false;
	}
}

if ( ! function_exists( 'wi_woo_same_page_run_checkout_scripts' ) ) {
	/**
	 * Print WooCommerce's own checkout files on the room page.
	 *
	 * MEASURED 2026-10-16, and this was the last link of a long chain. Three separate things kept the
	 * checkout scripts out of the live room; two are answered by letting WooCommerce decide (the
	 * `is_checkout` answer and the asset guard's two filters, all above). What remained was the PRINT
	 * LIST, and the raw data was unambiguous:
	 *
	 *   - `wc-checkout` was registered, enqueued and in `WP_Scripts::$queue` — yet at shutdown
	 *     `wp_script_is( 'wc-checkout', 'done' )` was **false**: it was never printed.
	 *   - WooCommerce registers its frontend files with `array( 'strategy' => 'defer' )`
	 *     (class-wc-frontend-scripts.php:148). WordPress keeps such files for a delayed pass, and the
	 *     room builds its own footer — that pass does not happen here.
	 *   - `print_scripts_array` never contained the handle, i.e. it did not even reach the list that is
	 *     printed.
	 *
	 * The remedy is WordPress' own queue at the moment WordPress prints the footer: the file is put back
	 * into `queue` and `to_do` right before the footer pass. Measured result: `done` = **true**, and the
	 * browser loads `checkout.min.js` with `wc_checkout_params` — the two things a payment gateway needs.
	 *
	 * Deliberately narrow: only on the room that really shows THIS campaign's checkout, only for files
	 * under the WooCommerce plugin directory, and only for handles that WooCommerce enqueued itself
	 * (anything not in `registered`, or not enqueued, is left alone).
	 *
	 * @return void
	 */
	function wi_woo_same_page_run_checkout_scripts() {
		if ( ! wi_woo_same_page_page_shows_this_campaign() ) {
			return;
		}
		if ( ! wi_woo_same_page_cart_looks_like_campaign_offer() ) {
			return;
		}
		$campaign = wi_woo_same_page_campaign_for_request();
		if ( ! is_object( $campaign ) || ! wi_woo_same_page_campaign_needs_fresh_render( $campaign ) ) {
			return;
		}
		global $wp_scripts;
		if ( ! ( $wp_scripts instanceof WP_Scripts ) ) {
			return;
		}
		$reprint = array();
		foreach ( array_keys( $wp_scripts->registered ) as $handle ) {
			$reg = isset( $wp_scripts->registered[ $handle ] ) ? $wp_scripts->registered[ $handle ] : null;
			if ( ! $reg || empty( $reg->src ) || ! is_string( $reg->src ) ) {
				continue;
			}
			if ( false === strpos( $reg->src, '/plugins/woocommerce/' ) ) {
				continue; // only WooCommerce's own files.
			}
			if ( ! wp_script_is( $handle, 'enqueued' ) && ! in_array( $handle, (array) $wp_scripts->queue, true ) ) {
				continue; // WooCommerce itself did not ask for it.
			}
			// Say "footer" for this request: that is the pass this room prints.
			$wp_scripts->registered[ $handle ]->group = 1;
			if ( is_array( $reg->extra ) && isset( $reg->extra['strategy'] ) ) {
				unset( $wp_scripts->registered[ $handle ]->extra['strategy'] );
			}
			if ( ! in_array( $handle, (array) $wp_scripts->to_do, true ) ) {
				$reprint[] = $handle;
			}
		}
		// ORDER MATTERS (measured 2026-10-16): `wc-checkout` waits for `woocommerce` and for the
		// blockUI/select2 helpers its own code uses. WordPress normally resolves that through `deps`, but
		// the guard had already moved these files to the footer in an order that put `checkout.min.js`
		// FIRST — the browser then ran it before `woocommerce.min.js`, `jQuery.blockUI` was not there at
		// all, and the checkout never initialised (`jQuery(document.body).data('wc_checkout')` stayed
		// empty, no update_order_review, no payment-method switching).
		//
		// So the helpers are put back FIRST, then the checkout — the same order WooCommerce asks for.
		$order = array( 'jquery', 'jquery-core', 'wc-jquery-blockui', 'jquery-blockui', 'wc-js-cookie', 'js-cookie', 'select2', 'selectWoo', 'wc-custom-place-order-button', 'woocommerce', 'wc-country-select', 'wc-address-i18n', 'wc-add-to-cart', 'wc-cart', 'wc-checkout' );
		$reprint = array_values( array_unique( $reprint ) );
		usort(
			$reprint,
			static function ( $a, $b ) use ( $order ) {
				$ia = array_search( $a, $order, true );
				$ib = array_search( $b, $order, true );
				$ia = ( false === $ia ) ? 999 : $ia;
				$ib = ( false === $ib ) ? 999 : $ib;
				return $ia <=> $ib;
			}
		);
		foreach ( $reprint as $handle ) {
			$wp_scripts->to_do[] = $handle;
		}
	}
}

if ( ! function_exists( 'wi_woo_same_page_drop_defer' ) ) {
	/**
	 * Print WooCommerce's checkout files as ordinary scripts, not as deferred ones.
	 *
	 * MEASURED 2026-10-16, the very last link: with the queue completed, `checkout.min.js` DID load
	 * (HTTP 200) — but the tag sat in the DOCUMENT HEAD with `defer` (WooCommerce registers it that way,
	 * class-wc-frontend-scripts.php:148). A deferred script in the head runs BEFORE the room has written
	 * the checkout form into the page (the CTA arrives as JSON and is built by JavaScript), so
	 * WooCommerce's own initialiser found no form: `jQuery.fn.wc_checkout_form` stayed `undefined` and
	 * with it every AJAX part of the checkout — country/state switching, order review, coupon.
	 *
	 * `wp_script_attributes` is WordPress' documented door for the attributes a tag is printed with, and
	 * the loading strategy is one of them. Dropping `defer`/`async` here makes the file a normal script in
	 * its normal place, which is what WooCommerce's own code expects.
	 *
	 * Narrow, as everything here: only on the room that really shows THIS campaign's checkout, and only
	 * for files under the WooCommerce plugin directory.
	 *
	 * @param array<string,mixed> $attributes Attributes of the script tag being printed.
	 * @return array<string,mixed>
	 */
	function wi_woo_same_page_drop_defer( $attributes ) {
		if ( ! wi_woo_same_page_page_shows_this_campaign() ) {
			return $attributes;
		}
		if ( ! wi_woo_same_page_cart_looks_like_campaign_offer() ) {
			return $attributes;
		}
		$campaign = wi_woo_same_page_campaign_for_request();
		if ( ! is_object( $campaign ) || ! wi_woo_same_page_campaign_needs_fresh_render( $campaign ) ) {
			return $attributes;
		}
		if ( empty( $attributes['src'] ) || ! is_string( $attributes['src'] ) ) {
			return $attributes;
		}
		if ( false === strpos( $attributes['src'], '/plugins/woocommerce/' ) ) {
			return $attributes;
		}
		unset( $attributes['defer'], $attributes['async'] );

		return $attributes;
	}
}
add_filter( 'wp_script_attributes', 'wi_woo_same_page_drop_defer', 10, 1 );
// At the last moment before the footer is printed — `wp_print_footer_scripts` priority 0, i.e. before
// WooCommerce localises its data (priority 5) and before WordPress prints (priority 20). Measured: this
// is the point at which the queue can still be completed, and after it the file really is printed.
add_action( 'wp_print_footer_scripts', 'wi_woo_same_page_run_checkout_scripts', 0 );


if ( ! function_exists( 'wi_woo_same_page_step_no_double' ) ) {
	/**
	 * A ladder stage is taken ONCE — clicking it again must not buy it twice.
	 *
	 * MEASURED 2026-10-16 (Tobias: "das muss unbedingt mit reingetestet werden"): WooCommerce's own
	 * `?add-to-cart=` adds the QUANTITY it is given, every time it is called. In a ladder that is wrong:
	 * a buyer who clicks "take this stage" twice — or reloads the page after clicking — ends up with the
	 * stage twice in his cart and pays double for it. That was measured in the running room (each stage
	 * laid twice, $241 instead of the ladder's own sum).
	 *
	 * `woocommerce_add_to_cart_quantity` is WooCommerce's own door for "how many are added now". Answering
	 * 1 for a product that is ALREADY in the cart turns the click into "keep this stage", not "buy it
	 * twice" — and because the stage is already there, the cart's own line simply stays as it is.
	 *
	 * Only for a webinar ladder cart (the campaign is noted on the session) — an ordinary shop page keeps
	 * WooCommerce's own behaviour untouched.
	 *
	 * @param int $quantity Quantity about to be added.
	 * @param int $product_id Product being added.
	 * @return int
	 */
	function wi_woo_same_page_step_no_double( $quantity, $product_id = 0 ) {
		if ( ! wi_woo_same_page_session_has_campaign() ) {
			return $quantity;
		}
		if ( ! function_exists( 'WC' ) ) {
			return $quantity;
		}
		$wc = WC();
		if ( ! is_object( $wc ) || ! is_object( $wc->cart ) || ! method_exists( $wc->cart, 'get_cart' ) ) {
			return $quantity;
		}
		$product_id = absint( $product_id );
		if ( $product_id < 1 ) {
			return $quantity;
		}
		foreach ( (array) $wc->cart->get_cart() as $item ) {
			if ( absint( isset( $item['product_id'] ) ? $item['product_id'] : 0 ) === $product_id ) {
				// Already on the ladder: nothing more of it.
				return 0;
			}
		}

		return $quantity;
	}
}
add_filter( 'woocommerce_add_to_cart_quantity', 'wi_woo_same_page_step_no_double', 10, 2 );

if ( ! function_exists( 'wi_woo_same_page_ladder_refresh_script' ) ) {
	/**
	 * Let the room's checkout redraw itself after a ladder stage was taken.
	 *
	 * MEASURED 2026-10-16: with WooCommerce's own AJAX button the click no longer reloads anything (the
	 * room stays, the URL stays, `wc-ajax=add_to_cart` runs) — the cart really grows. But the CHECKOUT
	 * inside the room kept showing the old basket, because the room is not WooCommerce's checkout page:
	 * there, `cart-fragments.js` and the checkout's own bindings redraw the order review; here nobody did.
	 * Measured: after the click the review still said 0,00 $ / one line, and only an explicit
	 * `update_checkout` brought it to 27,00 $ / two lines.
	 *
	 * `added_to_cart` is WooCommerce's documented event for exactly this moment, and `update_checkout` is
	 * its documented request to redraw. The two lines below are the whole bridge — no own cart logic, no
	 * own AJAX, nothing that a WooCommerce update could invalidate.
	 *
	 * Enqueued only on the room that really shows THIS campaign's checkout, and only together with
	 * WooCommerce's own handles.
	 *
	 * @return void
	 */
	function wi_woo_same_page_ladder_refresh_script() {
		if ( ! wi_woo_same_page_page_shows_this_campaign() ) {
			return;
		}
		if ( ! wi_woo_same_page_cart_looks_like_campaign_offer() ) {
			return;
		}
		$campaign = wi_woo_same_page_campaign_for_request();
		if ( ! is_object( $campaign ) || ! wi_woo_same_page_campaign_needs_fresh_render( $campaign ) ) {
			return;
		}
		$deps = array( 'jquery' );
		foreach ( array( 'wc-add-to-cart', 'wc-checkout' ) as $handle ) {
			if ( wp_script_is( $handle, 'registered' ) || wp_script_is( $handle, 'enqueued' ) ) {
				$deps[] = $handle;
			}
		}
		wp_register_script( 'wi-woo-same-page-ladder', false, $deps, null, true );
		wp_enqueue_script( 'wi-woo-same-page-ladder' );
		wp_add_inline_script(
			'wi-woo-same-page-ladder',
			'jQuery(function($){$(document.body).on("added_to_cart",function(){$(document.body).trigger("update_checkout");});});'
		);
	}
}
// After WooCommerce has registered its own handles (10) and after our own normalising (10000).
// Die Bruecke ist NICHT die Ursache der zerstoerten Kasse (gemessen 2026-10-16 mit und ohne sie).
add_action( 'wp_enqueue_scripts', 'wi_woo_same_page_ladder_refresh_script', 10001 );

if ( ! function_exists( 'wi_woo_same_page_offer_already_in_cart' ) ) {
	/**
	 * Is the entry stage (or any stage of the ladder) already in this cart?
	 *
	 * Decides whether the room still has to put the offer in — and replaces the former "is the cart empty"
	 * test, which treated a buyer's own cart as "offer not needed" (OPUS-22). The buyer's own items are
	 * never touched either way; only the offer is added, and only when it is missing.
	 *
	 * @param WC_Cart $cart WooCommerce cart.
	 * @return bool
	 */
	function wi_woo_same_page_offer_already_in_cart( $cart ) {
		if ( ! is_object( $cart ) || ! method_exists( $cart, 'get_cart' ) ) {
			return false;
		}
		$offer = wi_woo_same_page_wanted_from_campaign();
		if ( empty( $offer ) ) {
			return true; // nothing to offer: nothing to do.
		}
		foreach ( (array) $cart->get_cart() as $item ) {
			$pid = absint( isset( $item['product_id'] ) ? $item['product_id'] : 0 );
			if ( $pid > 0 && in_array( $pid, $offer, true ) ) {
				return true;
			}
		}

		return false;
	}
}
