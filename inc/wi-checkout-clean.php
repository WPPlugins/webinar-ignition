<?php
/**
 * WI — the checkout a webinar sent the participant to, cleaned for HIM. (#CTA-zwei Teil 3)
 *
 * Measured on the demo (2026-10-02, classic shortcode checkout, Twenty Twenty-Five): the shop's
 * checkout is a page like any other. An empty cart does not stop there — WooCommerce redirects
 * it to /cart/ ("Your cart is currently empty"), the theme paints its full header/footer around
 * the order, and the shop's own "other products" (cross-sells / product collections) stand next
 * to the thing the webinar is selling. The participant came out of a room to buy ONE thing; the
 * page he lands on should be that one thing.
 *
 * This file fixes exactly that, and ONLY when the request provably comes out of a webinar:
 *
 *   a) empty cart → the advertised product is put back in (WooCommerce's own add_to_cart()),
 *      instead of the 302 to /cart/.
 *   b) the shop's other products (cross-sells, product collections) are taken off the checkout.
 *   c) the theme's header/footer shell is reduced to a fixed, filterable whitelist (block
 *      themes: the header/footer template parts) — with a hard, filterable cap on how many
 *      nodes may be removed. Never any host-authored HTML, never a rebuilt header.
 *
 * Every switch falls back to TODAY'S behaviour: no origin, no WooCommerce, a failed read, a
 * non-standard product, a block that is not on the whitelist — the checkout renders exactly as
 * it does without this file. Nothing here touches the admin, REST, feeds or an order-received /
 * order-pay endpoint. The voucher/price logic is not involved.
 *
 * The origin gate (wi_checkout_clean_origin()) is deliberately narrow and honest:
 *
 *   1. wi_iframe_checkout_context() says token or session — the ONLY accepted proof (a signed
 *      wi_at token in the URL or in the WooCommerce session). Its Referer way is NOT accepted
 *      here: a browser sends its own Referer on every internal navigation, so accepting it would
 *      clean the checkout for any visitor walking through the shop.
 *
 * §FUND1 (Prüfer, 2026-10-02): the shop's `wi_offer` offer-card session marker is NOT a checkout
 * origin. `?wi_offer=` is a plain, guessable query parameter any visitor can append, so treating it
 * as "a webinar drove this" would clean a checkout for strangers — the opposite of the promise. It
 * therefore stays a PRODUCT-PAGE marker only; a single install without a bridge secret simply has no
 * spoof-proof checkout origin and the checkout is left untouched.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WI_CHECKOUT_CLEAN_SESSION_KEY' ) ) {
	define( 'WI_CHECKOUT_CLEAN_SESSION_KEY', 'wi_checkout_clean_item' );
}

if ( ! function_exists( 'wi_checkout_clean_origin' ) ) {
	/**
	 * Is THIS checkout request one a webinar sent? And by which proof?
	 *
	 * Positive answers are cached for the request; negative ones are NOT, because the
	 * WooCommerce session is only readable once `woocommerce_init` has run and this may be asked
	 * before that (the same reason wi_iframe_checkout_context() caches only positives).
	 *
	 * @return array{active:bool,via:string} via: 'token' | 'session' | ''.
	 */
	function wi_checkout_clean_origin() {
		static $positive = null;
		if ( is_array( $positive ) ) {
			return $positive;
		}

		$origin = array( 'active' => false, 'via' => '' );

		// 1) The bridge-backed proof: a signed wi_at token (URL or session). Its Referer way is
		//    deliberately NOT part of this test — see the file header.
		if ( function_exists( 'wi_iframe_checkout_context' ) ) {
			$context = wi_iframe_checkout_context();
			$via     = ( is_array( $context ) && isset( $context['via'] ) ) ? (string) $context['via'] : '';
			if ( ! empty( $context['active'] ) && in_array( $via, array( 'token', 'session' ), true ) ) {
				$origin = array( 'active' => true, 'via' => $via );
			}
		}

		// §FUND1 (Prüfer, 2026-10-02): there is deliberately NO second, guessable origin here.
		// `?wi_offer=1` is neither signed nor secret — any visitor can append it to the checkout URL
		// (or have it in the session) and would then get a cleaned checkout, which is EXACTLY the
		// "only from a webinar" promise this file must keep. So on a single install without a bridge
		// secret there is no spoof-proof proof, and the checkout is left alone — the honest answer
		// (a wrong cleanup would be worse than none). A site that really wants this owns the bridge
		// (layer 1 above) or widens it through the filter below with a proof it can stand behind.

		/**
		 * Filter the webinar origin of a checkout request.
		 *
		 * Changing this can clean a checkout (and reload a cart) for visitors who never came out
		 * of a webinar — only widen it to a proof that really means "a webinar drove this".
		 *
		 * @param array{active:bool,via:string} $origin Origin answer.
		 */
		$origin = (array) apply_filters( 'wi_checkout_clean_origin', $origin );

		if ( ! empty( $origin['active'] ) ) {
			$positive = $origin;
		}
		return $origin;
	}
}

if ( ! function_exists( 'wi_checkout_clean_is_active' ) ) {
	/**
	 * The one gate every switch below asks: a front-end CHECKOUT page, driven by a webinar.
	 *
	 * Order matters: the cheap page test first, so this is false everywhere else — admin,
	 * REST/Store-API, AJAX fragments, feeds. `is_checkout()` is WooCommerce's own answer; the
	 * function_exists guard keeps a site without WooCommerce untouched.
	 *
	 * @return bool
	 */
	function wi_checkout_clean_is_active() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return false;
		}
		// §FUND4 (Prüfer, 2026-10-02): the order endpoints (thank-you / pay-for-order) are real
		// checkout pages for is_checkout(), but they are NOT the page this feature is about — an
		// already placed order must keep its normal header, footer and recommendations. Excluded
		// here, so all three switches skip them, not only the cart reload.
		if ( function_exists( 'is_wc_endpoint_url' )
			&& ( is_wc_endpoint_url( 'order-received' ) || is_wc_endpoint_url( 'order-pay' ) ) ) {
			return false;
		}
		if ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) {
			return false;
		}
		if ( function_exists( 'is_admin' ) && is_admin() ) {
			return false;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return false;
		}
		if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
			return false;
		}
		if ( function_exists( 'is_feed' ) && is_feed() ) {
			return false;
		}
		$origin = wi_checkout_clean_origin();
		return ! empty( $origin['active'] );
	}
}

if ( ! function_exists( 'wi_checkout_clean_switch' ) ) {
	/**
	 * One of the three switches, each with today's behaviour as the fallback.
	 *
	 * @param string $switch 'reload_cart' | 'strip_products' | 'minimal_shell'.
	 * @return bool True = the new behaviour may run; false = exactly what the shop did before.
	 */
	function wi_checkout_clean_switch( $switch ) {
		$switch  = (string) $switch;
		$allowed = in_array( $switch, array( 'reload_cart', 'strip_products', 'minimal_shell' ), true );

		/**
		 * Filter one checkout-clean switch. False keeps today's behaviour for that part.
		 *
		 * @param bool   $enabled Whether the switch may act.
		 * @param string $switch  Switch name.
		 */
		return (bool) apply_filters( 'wi_checkout_clean_enabled_' . $switch, $allowed, $switch );
	}
}

if ( ! function_exists( 'wi_checkout_clean_requested_product_id' ) ) {
	/**
	 * The product the checkout request itself asks for (`?add-to-cart=`), or 0.
	 *
	 * WooCommerce's documented URL shortcut. Only a scalar, positive id is accepted — an array
	 * (variable product attributes) is left to WooCommerce, never guessed here.
	 *
	 * @return int
	 */
	function wi_checkout_clean_requested_product_id() {
		if ( ! isset( $_REQUEST['add-to-cart'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only cart shortcut, no state change of its own.
			return 0;
		}
		$raw = $_REQUEST['add-to-cart']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! is_scalar( $raw ) ) {
			return 0;
		}
		return absint( wp_unslash( (string) $raw ) );
	}
}

if ( ! function_exists( 'wi_checkout_clean_session_item' ) ) {
	/**
	 * The product this shopping session last bought towards, remembered in its own key.
	 *
	 * @return array{product_id:int,quantity:int}
	 */
	function wi_checkout_clean_session_item() {
		$empty = array( 'product_id' => 0, 'quantity' => 1 );
		if ( ! function_exists( 'WC' ) ) {
			return $empty;
		}
		$wc = WC();
		if ( ! is_object( $wc ) || empty( $wc->session ) || ! is_callable( array( $wc->session, 'get' ) ) ) {
			return $empty;
		}
		$stored = $wc->session->get( WI_CHECKOUT_CLEAN_SESSION_KEY );
		if ( ! is_array( $stored ) || empty( $stored['product_id'] ) ) {
			return $empty;
		}
		return array(
			'product_id' => absint( $stored['product_id'] ),
			'quantity'   => max( 1, absint( isset( $stored['quantity'] ) ? $stored['quantity'] : 1 ) ),
		);
	}
}

if ( ! function_exists( 'wi_checkout_clean_remember_item' ) ) {
	/**
	 * Remember the product for later empty-cart visits of the same shopping session.
	 *
	 * @param int $product_id Product id.
	 * @param int $quantity   Quantity.
	 * @return void
	 */
	function wi_checkout_clean_remember_item( $product_id, $quantity = 1 ) {
		$product_id = absint( $product_id );
		if ( $product_id < 1 || ! function_exists( 'WC' ) ) {
			return;
		}
		$wc = WC();
		if ( ! is_object( $wc ) || empty( $wc->session ) || ! is_callable( array( $wc->session, 'set' ) ) ) {
			return;
		}
		$wc->session->set(
			WI_CHECKOUT_CLEAN_SESSION_KEY,
			array(
				'product_id' => $product_id,
				'quantity'   => max( 1, absint( $quantity ) ),
			)
		);
	}
}

if ( ! function_exists( 'wi_checkout_clean_reload_cart' ) ) {
	/**
	 * Switch (a): an empty cart is filled with the advertised product instead of being 302'd away.
	 *
	 * Runs on `template_redirect` priority 1 — after `wp` (so `is_checkout()` is its real answer)
	 * and well before WooCommerce's shortcode renders and would send the /cart/ redirect. Only
	 * the empty cart is touched: a cart that already holds anything is left exactly as it is.
	 *
	 * The product is, in order: the request's own `?add-to-cart=`, else what this session last
	 * bought towards. Both are remembered, so a later visit WITHOUT the parameter still knows the
	 * offer. Product and quantity go through WooCommerce's own add_to_cart(), never a hand-built
	 * cart. A static one-shot guard and the empty-cart test make this idempotent: a reload cannot
	 * call itself again, and after the first add the cart is no longer empty.
	 *
	 * @return void
	 */
	function wi_checkout_clean_reload_cart() {
		if ( ! wi_checkout_clean_is_active() || ! wi_checkout_clean_switch( 'reload_cart' ) ) {
			return;
		}

		// Never on an order endpoint: there the cart is empty for a good reason (the order is
		// already placed). is_checkout() is true there, so this is a real guard, not a formality.
		if ( function_exists( 'is_wc_endpoint_url' )
			&& ( is_wc_endpoint_url( 'order-received' ) || is_wc_endpoint_url( 'order-pay' ) ) ) {
			return;
		}
		if ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) {
			return;
		}
		if ( ! function_exists( 'WC' ) ) {
			return;
		}
		$wc = WC();
		if ( ! is_object( $wc ) || empty( $wc->cart ) || ! is_object( $wc->cart ) || ! method_exists( $wc->cart, 'add_to_cart' ) ) {
			return;
		}

		$incoming = wi_checkout_clean_requested_product_id();
		if ( $incoming < 1 ) {
			$item     = wi_checkout_clean_session_item();
			$incoming = (int) $item['product_id'];
			$quantity = (int) $item['quantity'];
		} else {
			$quantity = 1;
		}
		if ( $incoming < 1 ) {
			return;
		}

		// Only a genuinely empty cart is filled — everything else is left to the buyer.
		if ( ! method_exists( $wc->cart, 'is_empty' ) || ! $wc->cart->is_empty() ) {
			return;
		}

		// A real, purchasable product of THIS shop, or nothing happens (today's /cart/ redirect).
		if ( ! function_exists( 'wc_get_product' ) ) {
			return;
		}
		$product = wc_get_product( $incoming );
		if ( ! is_object( $product ) || ! method_exists( $product, 'is_purchasable' ) || ! $product->is_purchasable() ) {
			return;
		}

		// §FUND3 (Prüfer, 2026-10-02): remember the item only AFTER a really EMPTY cart and a really
		// purchasable product. Before, a checkout call with a filled cart and `?add-to-cart=X` stored
		// X although it was never added — a later parameter-less call then loaded that X. Now the
		// memory only ever holds something this shop would truly have put in the cart.
		wi_checkout_clean_remember_item( $incoming, $quantity );

		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		if ( 'variation' === $product->get_type() && method_exists( $product, 'get_parent_id' ) ) {
			$parent_id = absint( $product->get_parent_id() );
			if ( $parent_id > 0 ) {
				// WooCommerce derives the variation's attributes itself (empty 4th argument).
				$wc->cart->add_to_cart( $parent_id, $quantity, $incoming );
			}
			return;
		}

		$wc->cart->add_to_cart( $incoming, $quantity );
	}
}
// Early enough to beat the shortcode's own empty-cart redirect, late enough that is_checkout() is real.
add_action( 'template_redirect', 'wi_checkout_clean_reload_cart', 1 );

if ( ! function_exists( 'wi_checkout_clean_strip_block_names' ) ) {
	/**
	 * The block names switch (b) removes from a checkout — a FIXED, filterable whitelist.
	 *
	 * Only WooCommerce's own recommendation/product blocks are on it. A block that is not named
	 * here is handed back untouched — this filter never rewrites markup.
	 *
	 * @return string[]
	 */
	function wi_checkout_clean_strip_block_names() {
		$names = array(
			'woocommerce/product-collection', // "Related products" / any product grid.
			'woocommerce/handpicked-products',
			'woocommerce/product-categories',
			'woocommerce/product-best-sellers',
			'woocommerce/product-new',
			'woocommerce/product-top-rated',
		);

		/**
		 * Filter the checkout block names switch (b) removes.
		 *
		 * @param string[] $names Block names.
		 */
		return (array) apply_filters( 'wi_checkout_clean_strip_block_names', $names );
	}
}

if ( ! function_exists( 'wi_checkout_clean_remove_classic_products' ) ) {
	/**
	 * Switch (b) for a classic theme: take the shop's cross-sells off, by NAME.
	 *
	 * A classic checkout/cart template renders cross-sells through WooCommerce's own callbacks;
	 * removing those callbacks by name is the same shape the offer-card cleanup uses on the
	 * product page. Hooks that do not exist are harmless (remove_action() returns false).
	 *
	 * @return void
	 */
	function wi_checkout_clean_remove_classic_products() {
		if ( ! wi_checkout_clean_is_active() || ! wi_checkout_clean_switch( 'strip_products' ) ) {
			return;
		}
		remove_action( 'woocommerce_cart_collaterals', 'woocommerce_cross_sell_display' );
		remove_action( 'woocommerce_checkout_before_order_review', 'woocommerce_cross_sell_display' );
		remove_action( 'woocommerce_checkout_after_customer_details', 'woocommerce_cross_sell_display' );
		remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_related_products', 20 );
	}
}
add_action( 'wp', 'wi_checkout_clean_remove_classic_products', 20 );

if ( ! function_exists( 'wi_checkout_clean_filter_blocks' ) ) {
	/**
	 * Switch (b) for a block theme: drop the shop's own recommendation blocks from the checkout.
	 *
	 * @param string $block_html Rendered block.
	 * @param array  $block      Parsed block.
	 * @return string
	 */
	function wi_checkout_clean_filter_blocks( $block_html, $block ) {
		if ( ! is_array( $block ) || empty( $block['blockName'] ) ) {
			return $block_html;
		}
		if ( ! wi_checkout_clean_is_active() || ! wi_checkout_clean_switch( 'strip_products' ) ) {
			return $block_html;
		}
		if ( in_array( (string) $block['blockName'], wi_checkout_clean_strip_block_names(), true ) ) {
			return '';
		}
		return $block_html;
	}
}
add_filter( 'render_block', 'wi_checkout_clean_filter_blocks', 10, 2 );

if ( ! function_exists( 'wi_checkout_clean_shell_slugs' ) ) {
	/**
	 * The template-part slugs switch (c) may reduce — a FIXED, filterable whitelist.
	 *
	 * Only the theme's header/footer shell. Anything else (a sidebar, a hero) is never on it.
	 *
	 * #CTA-kasse-kopf (2026-10-09, Tobias): ein Block-Theme liefert den Kassenkopf NICHT als
	 * `header`, sondern als eigenes Template-Teil mit dem Slug **`checkout-header`** — gemessen auf
	 * demo.webinarignition.com: der einzige `core/template-part`-Block der Kassen-Seite trug
	 * `slug=checkout-header`, deshalb griff die Reduktion dort nicht und der Teilnehmer sah Kopf
	 * UND Fuß im Rahmen. WooCommerce selbst liefert diese Datei aus
	 * (plugins/woocommerce/src/Blocks/Utils/BlockTemplateUtils.php, `checkout-header.html`).
	 *
	 * Die Liste bleibt damit weiterhin eine WERK-LISTE: `header` und `footer` (klassisches Theme)
	 * plus die drei WooCommerce-eigenen Kassen-/Bestell-Köpfe und -Füße. Ein Sidebar- oder
	 * Hero-Block steht nicht darauf und wird nie entfernt.
	 *
	 * @return string[]
	 */
	function wi_checkout_clean_shell_slugs() {
		/**
		 * Filter the template-part slugs the checkout shell reduction may remove.
		 *
		 * @param string[] $slugs Lower-case slugs.
		 */
		return (array) apply_filters(
			'wi_checkout_clean_shell_slugs',
			array( 'header', 'footer', 'checkout-header', 'checkout-footer', 'order-confirmation' )
		);
	}
}

if ( ! function_exists( 'wi_checkout_clean_max_shell_nodes' ) ) {
	/**
	 * The hard cap switch (c) may never exceed, whatever a filter says.
	 *
	 * @return int
	 */
	function wi_checkout_clean_max_shell_nodes() {
		/**
		 * Filter the maximum number of shell nodes removed from one checkout.
		 *
		 * @param int $max Node cap.
		 */
		return max( 0, (int) apply_filters( 'wi_checkout_clean_max_shell_nodes', 2 ) );
	}
}

if ( ! function_exists( 'wi_checkout_clean_minimal_shell' ) ) {
	/**
	 * Switch (c): reduce the theme's header/footer shell to the fixed whitelist, with a hard cap.
	 *
	 * Only a `core/template-part` block whose slug is on wi_checkout_clean_shell_slugs() is
	 * removed, and never more than wi_checkout_clean_max_shell_nodes() of them. Nothing is
	 * rebuilt and no host-authored HTML is involved: a block that is not on the whitelist — and
	 * everything after the cap — is handed back byte for byte. A classic theme renders no
	 * template parts, so it keeps today's header/footer untouched (the safe fallback).
	 *
	 * @param string $block_html Rendered block.
	 * @param array  $block      Parsed block.
	 * @return string
	 */
	function wi_checkout_clean_minimal_shell( $block_html, $block ) {
		static $removed = 0;

		if ( ! is_array( $block ) || empty( $block['blockName'] ) || 'core/template-part' !== $block['blockName'] ) {
			return $block_html;
		}
		if ( ! wi_checkout_clean_is_active() || ! wi_checkout_clean_switch( 'minimal_shell' ) ) {
			return $block_html;
		}
		if ( $removed >= wi_checkout_clean_max_shell_nodes() ) {
			return $block_html;
		}
		$slug = isset( $block['attrs']['slug'] ) ? strtolower( trim( (string) $block['attrs']['slug'] ) ) : '';
		if ( '' === $slug || ! in_array( $slug, wi_checkout_clean_shell_slugs(), true ) ) {
			return $block_html;
		}
		$removed++;
		return '';
	}
}
add_filter( 'render_block', 'wi_checkout_clean_minimal_shell', 10, 2 );

/* -----------------------------------------------------------------------------------------
 * #CTA-zwei Teil 4 (2026-10-02, Tobias): the ONE answer to "how is this webinar's
 * checkout set up?" — the console and the guide read it from here, never from a second guess.
 * -------------------------------------------------------------------------------------- */

if ( ! function_exists( 'wi_checkout_setup_state' ) ) {
	/**
	 * How is the checkout of THIS webinar set up — in one answer both the console and the guide
	 * can read (#CTA-zwei Teil 4, 2026-10-02, Tobias).
	 *
	 * This is deliberately NOT a second truth: it only assembles what already exists.
	 *
	 *   - `function_exists( 'WC' )` — is a WooCommerce checkout on THIS site? The console panel
	 *     asks the same test (air.php: `$wi_woo_cta_woo_active = function_exists( 'wc_get_products' )`).
	 *   - `wi_bridge_is_connected()` — does the SHOP site run our plugin? The shared secret is what
	 *     the whole shop side hangs off (see the header of inc/wi-bridge.php). No secret = no shop
	 *     side we could adjust.
	 *   - the offer provider (`wi_commerce_provider`, the tag the kernel wrote through
	 *     wi_woo_offer_setup()) — `woo` (own shop OR a shop on another site) or an external
	 *     provider (Digistore/URL/…). A voucher — and any checkout adjustment — exists for
	 *     WooCommerce only (sync_commerce_coupon() refuses anything else).
	 *
	 * Three states, one honest sentence each:
	 *
	 *   our_checkout   WooCommerce runs on this site and the offer is no foreign shop: the
	 *                  checkout the participant reaches is adjusted HERE — nothing to do.
	 *   shop_separate  webinar and shop are two sites: the shop keeps its own checkout, and our
	 *                  plugin can adjust it there — connect the shop site (the same secret on both).
	 *   no_adjustment  an external provider, or a shop without our plugin: there is honestly no
	 *                  checkout adjustment we can make.
	 *
	 * @param int $campaign_id Campaign id (0 = no campaign; the provider then reads '').
	 * @return array{state:string,sentence:string,woo:bool,connected:bool,provider:string}
	 */
	function wi_checkout_setup_state( $campaign_id = 0 ) {
		$campaign_id = absint( $campaign_id );

		$provider = '';
		if ( $campaign_id > 0
			&& class_exists( 'WebinarignitionManager' )
			&& method_exists( 'WebinarignitionManager', 'webinarignition_get_webinar_data' ) ) {
			$webinar = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
			if ( is_object( $webinar ) && isset( $webinar->wi_commerce_provider ) && is_scalar( $webinar->wi_commerce_provider ) ) {
				$provider = (string) $webinar->wi_commerce_provider;
			}
		}
		/**
		 * Filter the offer provider this answer reads.
		 *
		 * @param string $provider    Provider tag ('', 'woo', 'digistore', 'url', …).
		 * @param int    $campaign_id Campaign id.
		 */
		$provider = (string) apply_filters( 'wi_checkout_setup_provider', $provider, $campaign_id );

		$woo_here  = function_exists( 'WC' );
		$connected = function_exists( 'wi_bridge_is_connected' ) && wi_bridge_is_connected();
		// An external provider never has a WooCommerce checkout we could clean — a voucher and
		// this adjustment exist for WooCommerce only.
		$external  = ( '' !== $provider && 'woo' !== $provider );

		if ( $external ) {
			$state = 'no_adjustment';
		} elseif ( $woo_here ) {
			$state = 'our_checkout';
		} elseif ( $connected ) {
			$state = 'shop_separate';
		} else {
			$state = 'no_adjustment';
		}

		$sentences = array(
			'our_checkout'  => __( 'Our checkout adjustment is at work on this site — nothing else to do.', 'webinar-ignition' ),
			'shop_separate' => __( 'Your shop keeps its own checkout; connect the shop site so WebinarIgnition can adjust it there.', 'webinar-ignition' ),
			'no_adjustment' => __( 'No checkout adjustment — honestly, there is nothing we can do on that shop.', 'webinar-ignition' ),
		);

		$out = array(
			'state'     => $state,
			'sentence'  => isset( $sentences[ $state ] ) ? $sentences[ $state ] : '',
			'woo'       => (bool) $woo_here,
			'connected' => (bool) $connected,
			'provider'  => (string) $provider,
		);

		/**
		 * Filter the checkout setup answer.
		 *
		 * @param array $out         {state, sentence, woo, connected, provider}.
		 * @param int   $campaign_id Campaign id.
		 */
		return (array) apply_filters( 'wi_checkout_setup_state', $out, $campaign_id );
	}
}

if ( ! function_exists( 'wi_checkout_report_state_to_room' ) ) {
	/**
	 * Sagt dem Webinar-Raum, in welchem Schritt der Kauf steht (#CTA-kaufschritt, 2026-10-08).
	 *
	 * Tobias: "go to checkout zeigst du immer an, auch wenn die order schon received ist und wenn
	 * er schon auf der Kasse ist. […] Wenn er einmal auf Go to Checkout geklickt hat, dass er dann
	 * vielleicht nicht mehr anzeigt. Oder auf der Kasse dann Place Order anzeigt. […] und wenn es
	 * fertig ist, wenn die Zahlung abgeschlossen ist, dann vielleicht gar nicht mehr anzeigen."
	 *
	 * Der Checkout läuft in einem FREMDEN Frame — der Raum kann dort nicht hineinsehen. Was er
	 * sehen darf, sagt der Frame selbst: drei Zustände, per postMessage an das Elternfenster.
	 *
	 *   'checkout' — er ist auf der Kasse, der Kauf läuft. Der Raum schreibt "Place order" auf den
	 *                Knopf statt "Go to checkout" (der Knopf führt ja schon dorthin).
	 *   'done'     — die Bestellung ist angenommen ("Order received"). Der Knopf verschwindet; ein
	 *                Kauf, der durch ist, braucht keinen zweiten Anlauf.
	 *   'cart'     — er ist zurück im Warenkorb. Alles bleibt wie es war.
	 *
	 * Der Empfänger prüft die Herkunft (event.origin gegen die Adresse dieses Frames) — ein fremdes
	 * Fenster kann dem Raum nichts einreden.
	 *
	 * Läuft nur auf einem WI-gesteuerten Checkout: ohne die Herkunftsprüfung würde jede Kassen-Seite
	 * dieses Shops melden, auch eine, die mit keinem Webinar zu tun hat.
	 *
	 * @return void
	 */
	function wi_checkout_report_state_to_room() {
		if ( ! function_exists( 'is_checkout' ) ) {
			return;
		}

		// Welcher Schritt ist das hier? Die Reihenfolge ist die Wahrheit: eine angenommene
		// Bestellung schlägt alles andere.
		$state = '';
		if ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) {
			$state = 'done';
		} elseif ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-received' ) ) {
			$state = 'done';
		} elseif ( is_checkout() && ! ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' ) ) ) {
			$state = 'checkout';
		} elseif ( function_exists( 'is_cart' ) && is_cart() ) {
			$state = 'cart';
		}

		if ( '' === $state ) {
			return;
		}

		$origin = home_url();
		?>
		<script>
		( function () {
			// Nur in einem Rahmen: ausserhalb gibt es kein Elternfenster, das etwas wissen will.
			if ( window.parent === window ) { return; }
			var payload = { wiCheckoutState: <?php echo wp_json_encode( $state ); ?>, wiCheckoutOrigin: <?php echo wp_json_encode( $origin ); ?> };
			function post() {
				try { window.parent.postMessage( payload, '*' ); } catch ( e ) {}
			}
			post();
			// Ein zweiter Ruf nach dem Laden: der Raum bindet seinen Empfaenger erst, wenn das
			// CTA steht, und verpasst sonst den ersten.
			window.addEventListener( 'load', function () { post(); window.setTimeout( post, 600 ); } );
		} )();
		</script>
		<?php
	}
}
add_action( 'wp_footer', 'wi_checkout_report_state_to_room', 21 );

if ( ! function_exists( 'wi_cart_count_report_to_room' ) ) {
	/**
	 * Meldet dem Webinar-Raum, wie viele Artikel im Korb des Shops liegen (#Kasse-leer, 2026-10-21).
	 *
	 * Tobias: "Der gruene Kassenknopf darf NUR erscheinen, wenn etwas im Warenkorb liegt. Vorher
	 * macht 'Zur Kasse' keinen Sinn." Der Raum liegt auf einer anderen Domain als der Shop (Demo:
	 * demo.webinarignition.com) und kann den Korb dort nicht lesen. Deshalb meldet der Shop selbst,
	 * ueber denselben Kanal wie der Kaufschritt (wi_checkout_report_state_to_room): postMessage an
	 * das Elternfenster, mit der eigenen Adresse als Herkunft. Der Raum prueft, dass die Meldung aus
	 * DEM Frame kommt, das zu seinem Angebots-Block gehoert.
	 *
	 * Gilt fuer Produkt, Korb und Kasse: der Korb fuellt sich schon auf der Produktseite, und genau
	 * dort steht der Knopf zuerst. Ohne WooCommerce, ausserhalb eines Rahmens oder ohne Korb aendert
	 * sich nichts.
	 *
	 * @return void
	 */
	function wi_cart_count_report_to_room() {
		if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		if ( ! function_exists( 'WC' ) || ! function_exists( 'is_product' ) ) {
			return;
		}
		$wc = WC();
		if ( ! is_object( $wc ) || empty( $wc->cart ) || ! is_object( $wc->cart ) ) {
			return;
		}
		$on_surface = ( function_exists( 'is_product' ) && is_product() )
			|| ( function_exists( 'is_cart' ) && is_cart() )
			|| ( function_exists( 'is_checkout' ) && is_checkout() );
		if ( ! $on_surface ) {
			return;
		}
		$count = (int) $wc->cart->get_cart_contents_count();
		$api   = esc_url_raw( rest_url( 'wc/store/v1/cart' ) );
		$home  = home_url();
		?>
		<script>
		( function () {
			if ( window.parent === window ) { return; }
			var start = <?php echo (int) $count; ?>;
			var origin = <?php echo wp_json_encode( $home ); ?>;
			function send( n ) {
				try {
					window.parent.postMessage( { wiCartCount: parseInt( n, 10 ) || 0, wiCheckoutOrigin: origin }, '*' );
				} catch ( e ) {}
			}
			send( start );
			// Nach jedem Hinzufuegen/Entfernen neu zaehlen: die Seite laedt dabei nicht neu.
			function recount() {
				if ( ! window.fetch ) { return; }
				fetch( <?php echo wp_json_encode( $api ); ?>, { credentials: 'same-origin', headers: { Accept: 'application/json' } } )
					.then( function ( r ) { return r.ok ? r.json() : null; } )
					.then( function ( d ) {
						if ( d && typeof d.items_count !== 'undefined' ) { send( d.items_count ); }
					} )
					.catch( function () {} );
			}
			document.addEventListener( 'wc-blocks_added_to_cart', recount );
			if ( window.jQuery ) {
				window.jQuery( document.body ).on( 'added_to_cart wc_fragments_refreshed updated_cart_totals', recount );
			}
			window.addEventListener( 'load', function () { send( start ); } );
		} )();
		</script>
		<?php
	}
}
add_action( 'wp_footer', 'wi_cart_count_report_to_room', 22 );

if ( ! function_exists( 'wi_checkout_setup_steps' ) ) {
	/**
	 * The THREE steps behind that one answer, spelled out for both cases (#CTA-zwei Teil 4).
	 *
	 * Same source as wi_checkout_setup_state(): the `key` of a step is one of that function's
	 * states, so the guide can mark the host's situation instead of describing all three as
	 * if they applied. A fixed text block — the host is never asked to type anything here.
	 *
	 * @return array<int,array{key:string,text:string}>
	 */
	function wi_checkout_setup_steps() {
		return array(
			array(
				'key'  => 'our_checkout',
				'text' => __( 'WooCommerce and WebinarIgnition on this site: the participant’s checkout is adjusted here — nothing else to do.', 'webinar-ignition' ),
			),
			array(
				'key'  => 'shop_separate',
				'text' => __( 'Webinar and shop on two sites: your shop keeps its own checkout — connect the shop site (the same shared secret on both) so WebinarIgnition can adjust it there.', 'webinar-ignition' ),
			),
			array(
				'key'  => 'no_adjustment',
				'text' => __( 'A shop without WebinarIgnition: there is honestly no checkout adjustment there — you can skip the step above.', 'webinar-ignition' ),
			),
		);
	}
}

if ( ! function_exists( 'wi_checkout_email_may_be_locked' ) ) {
	/**
	 * May the buyer's e-mail be locked on THIS checkout (#email-readonly, 2026-10-08, Tobias)?
	 *
	 * Tobias: "ziel immer nur eine email addresse im webinar und beim kauf. ADD: option read-only
	 * email, default ON. ziel automatisierbarkeit und keine kaufer email und webinar besucher
	 * email."
	 *
	 * Two conditions, both necessary — and the answer is honest when either fails:
	 *
	 *   1. The HOST asked for it. The campaign carries his answer (wi_commerce_email_readonly);
	 *      a campaign that never answered reads as ON, because that is the default he specified.
	 *   2. WE may touch this checkout. Only a WI-driven checkout is adjusted at all
	 *      (wi_checkout_clean_origin(), i.e. the signed token or the bridge session). On a shop
	 *      without WebinarIgnition there is nothing to lock — and we do not pretend otherwise.
	 *
	 * A LOCKED field is still filled with the registration address: the participant SEES which
	 * address the purchase runs under instead of facing an empty, mysterious box.
	 *
	 * @return bool
	 */
	function wi_checkout_email_may_be_locked() {
		$campaign_id = 0;
		if ( function_exists( 'wi_iframe_checkout_context' ) ) {
			$context     = wi_iframe_checkout_context();
			$campaign_id = ( is_array( $context ) && isset( $context['campaign_id'] ) ) ? absint( $context['campaign_id'] ) : 0;
		}
		$requested = true; // default ON (Tobias' own default)
		if ( $campaign_id > 0 && class_exists( 'WebinarignitionManager' ) ) {
			$campaign = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
			if ( is_object( $campaign ) && isset( $campaign->wi_commerce_email_readonly ) ) {
				$stored    = trim( (string) $campaign->wi_commerce_email_readonly );
				$requested = ( '' === $stored ) ? true : ( '1' === $stored );
			}
		}
		/**
		 * Filter whether the buyer's e-mail is locked on a WI-driven checkout.
		 *
		 * @param bool $lock        Whether the field is put read-only.
		 * @param int  $campaign_id The campaign that drove this checkout (0 = unknown).
		 */
		return (bool) apply_filters( 'wi_checkout_email_may_be_locked', $requested && wi_checkout_clean_is_active(), $campaign_id );
	}
}

if ( ! function_exists( 'wi_checkout_lock_email_field' ) ) {
	/**
	 * Put the e-mail field of a WI-driven checkout read-only and fill it (#email-readonly).
	 *
	 * Printed on the checkout page only, and only while wi_checkout_email_may_be_locked() is
	 * true. It is deliberately SMALL: a WooCommerce checkout may render its fields in several
	 * blocks (classic and store-api), so this goes after them and works on whatever is there.
	 * It never invents a value — it reads the one WooCommerce already holds for the session.
	 *
	 * Nothing here can reach a shop without WebinarIgnition: the guard is a WI-driven checkout.
	 *
	 * @return void
	 */
	function wi_checkout_lock_email_field() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}
		if ( ! wi_checkout_email_may_be_locked() ) {
			return;
		}
		?>
		<script>
		( function () {
			var done = false;
			function lockEmail() {
				if ( done ) { return true; }
				var input = document.querySelector( 'input#billing_email, input[name="billing_email"], #email' );
				if ( ! input ) { return false; }
				// Only ever lock a field that already carries a value — an empty box would make the
				// buyer believe he must type something he is not allowed to type.
				if ( ! input.value ) { return false; }
				input.setAttribute( 'readonly', 'readonly' );
				input.setAttribute( 'aria-readonly', 'true' );
				input.classList.add( 'wi-email-locked' );
				// A short note where the buyer looks, so a locked field does not read like a defect.
				var note = document.getElementById( 'wi-email-locked-note' );
				if ( ! note ) {
					note = document.createElement( 'p' );
					note.id = 'wi-email-locked-note';
					note.className = 'wi-email-locked-note';
					note.textContent = <?php echo wp_json_encode( __( 'This is the address you registered with — your purchase is booked to it, so it stays fixed.', 'webinar-ignition' ) ); ?>;
					input.parentNode.insertBefore( note, input.nextSibling );
				}
				done = true;
				return true;
			}
			// The checkout may populate the field after load (store-api/blocks) — a few looks.
			if ( ! lockEmail() ) {
				var tries = 0;
				var timer = setInterval( function () {
					tries++;
					if ( lockEmail() || tries > 40 ) { clearInterval( timer ); }
				}, 250 );
			}
		} )();
		</script>
		<style>
			.wi-email-locked { background: #f6f7f7; }
			.wi-email-locked-note { font-size: 12px; color: #50575e; margin: 4px 0 0; }
		</style>
		<?php
	}
}
add_action( 'wp_footer', 'wi_checkout_lock_email_field', 20 );
