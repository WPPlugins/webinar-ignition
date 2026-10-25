<?php
/**
 * WI — the honest note in the WooCommerce backend when the CROSS-SITE shop cannot work.
 *
 * Origin (Tobias 2026-10-16, evening): "Testen, Loesen und wenn es nicht geht informieren den admin.
 * Technisch nicht moeglich. Dann installiert er den Shop auf der selben Webseite. Das gerne als Info
 * zur Entscheidung ins backend zu Woocommerce."
 *
 * The matter itself is measured, not guessed (see wi_iframe_checkout_cookie_options() in
 * inc/wi-iframe-checkout.php and the two headers of that file):
 *
 *   - A shop on ANOTHER SITE (a different registrable domain) was shown inside an iframe on the
 *     webinar page. For the participant's CART to survive in there, WooCommerce's cookies had to be
 *     readable CROSS-SITE — the shop side therefore set `SameSite=None; Secure`
 *     (inc/wi-iframe-checkout.php:12/47/413-435).
 *   - Safari (Intelligent Tracking Prevention) BLOCKS such third-party cookies by default since
 *     Safari 13.1, and Apple states itself that `SameSite=None` is NOT a workaround for that
 *     (WebKit tracking-prevention guidance; MDN "Third-party cookies"). Firefox is different: Total
 *     Cookie Protection does NOT block those cookies, it gives them a separate cookie jar per site
 *     (MDN), so it is deliberately NOT named as an outage here. CORRECTED 2026-10-16 (Prüfer + second
 *     opinion + sources): the first version of this header named both browsers as blockers, which is
 *     wrong for Firefox and was never measured.
 *
 *     Measured 2026-10-16 on the same-page path (our own shop): five cookies, all on OUR OWN domain,
 *     `sameSite=Lax` (wi_wcx_9403, wi_psn, woocommerce_items_in_cart, woocommerce_cart_hash,
 *     wp_woocommerce_session_…). No third-party cookie is involved there at all — which is why the
 *     same-site checkout works in every browser.
 *
 * What follows, and why this note exists: a participant on Safari with a shop on another site got an
 * EMPTY cart — the product never arrived, the checkout drew nothing. That is not a bug we can code
 * away; it is the browser's own decision about cookies we may not set.
 *
 * SINCE 2026-10-16 the frame is no longer used for a foreign shop at all — the kernel sends such an
 * offer as a plain link, so the purchase happens on a page of its own (see the #kein-fremder-rahmen
 * rule in inc/wi-capability-kernel-part2.php). That works in EVERY browser, and it is the reason the
 * affected share no longer matters for new offers. This note therefore stays as INFORMATION for the
 * setups that still carry a frame: a shop on the SAME site is the better answer, because there the
 * checkout stands directly on the room page.
 *
 * The two ways that determine everything:
 *
 *   (1) Put the shop on the SAME site as the webinar — then the checkout stands directly on the room
 *       page, no frame, no third-party cookie, works in every browser. The recommended way.
 *   (2) A shop on another SITE goes out as a link (the button opens it) and the purchase happens on
 *       a page of its own. Works everywhere, the participant leaves the room for a moment.
 *
 * The note is INFORMATION FOR A DECISION, never a blocker: nothing is switched off, no CTA is
 * changed, no gateway is touched. It appears only where it is true —
 *   1. in the WooCommerce backend (WooCommerce → Status and the shop's own screens), and
 *   2. only while this site really is the END of a cross-site pairing (a stored shop URL that is
 *      not THIS site), i.e. exactly the setup the browser restriction bites.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_cross_site_shop_warning' ) ) {
	/**
	 * Is this site the far end of a cross-site shop pairing — the one case Safari/Firefox breaks?
	 *
	 * Asked from the campaign store, read through the house's own reader when it exists. A campaign
	 * whose offer points at a shop on THIS site (or names no address at all) is not a cross-site
	 * setup and gets no note: nothing is claimed that is not the case.
	 *
	 * @return array{foreign:int,own:int,example:string} Count of cross-site campaigns, of own-site ones, and one example address.
	 */
	function wi_cross_site_shop_warning() {
		$out = array( 'foreign' => 0, 'own' => 0, 'example' => '' );
		if ( ! function_exists( 'get_option' ) || ! function_exists( 'home_url' ) ) {
			return $out;
		}
		global $wpdb;
		if ( ! is_object( $wpdb ) ) {
			return $out;
		}
		// FUND-5 (Prüfer 2026-10-16): the campaign options are NOT autoloaded (the house migration
		// switched that off on purpose, inc/migrations.php), so reading up to 500 of them on every
		// admin page costs ~270 queries and ~23 MB without a persistent object cache — measured on
		// staging (271 campaigns, 23.49 MB, 0 autoloaded). Two answers, both small and general:
		//   (a) ask the DATABASE which campaigns even carry a provider value — the SQL filter does
		//       the heavy lifting, so only the handful of trade campaigns is ever decoded
		//       (staging: 271 → ~10), and
		//   (b) remember the answer for this request, so the two outputs (notice + status row) never
		//       walk the list twice.
		static $cached = null;
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$like     = $wpdb->esc_like( 'webinarignition_campaign_' ) . '%';
		$has_trade = '%' . $wpdb->esc_like( 'wi_commerce_provider' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value LIKE %s LIMIT 1000",
				$like,
				$has_trade
			)
		);
		if ( ! is_array( $names ) ) {
			$cached = $out;
			return $cached;
		}

		$this_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		foreach ( $names as $name ) {
			$row = get_option( $name );
			// FUND-6 (Prüfer 2026-10-16): a campaign stored as an ARRAY must not become silence.
			// The house already answers this shape elsewhere (inc/wi-theme-capability.php): an array
			// is the same object, read through one decode — no second reader, no second shape.
			if ( is_array( $row ) ) {
				$row = json_decode( (string) wp_json_encode( $row ), false );
				// FUND-2 (Nachprüfung 2026-10-16 gemacht): wp_json_encode() liefert FALSE, wenn
				// irgendwo im Datensatz ein ungueltiges UTF-8-Byte steckt (gemessen: "\xC3\x28").
				// json_decode('') ist dann null und die Kampagne fiele still durch — genau das stille
				// Schweigen, das dieser Rückfall verhindern soll. Ein blanker Cast rettet den Fall:
				// die Eigenschaften bleiben lesbar, ohne dass etwas dekodiert werden muss.
				if ( ! is_object( $row ) ) {
					$row = (object) $row;
				}
			}
			if ( ! is_object( $row ) ) {
				continue;
			}
			// Only a WOOCOMMERCE shop on another site is affected: an external provider
			// (Digistore24, Stripe, a plain link) is opened as its own page or in its own frame by
			// the PROVIDER's rules — no WI-driven frame, no WooCommerce cookie, nothing this note is
			// about. The provider tag is therefore checked first, exactly as the kernel writes it.
			$provider = isset( $row->wi_commerce_provider ) ? strtolower( trim( (string) $row->wi_commerce_provider ) ) : '';
			if ( 'woo' !== $provider ) {
				continue;
			}
			$url = isset( $row->wi_commerce_url ) ? trim( (string) $row->wi_commerce_url ) : '';
			if ( '' === $url ) {
				continue;
			}
			$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			if ( '' === $host ) {
				continue;
			}
			// FUND-3 (Prüfer 2026-10-16): a SUBDOMAIN of this very site is NOT a foreign shop.
			// shop.example.com and www.example.com share the registrable domain, so the browser
			// treats their cookies as same-party — nothing is blocked there and there is nothing to
			// warn about. Without this line the notice told such a host to move a shop that was
			// already on his own site. `www.` is stripped from both sides first, then the site's own
			// host is accepted with and without any subdomain in front of it.
			$host_base = preg_replace( '/^www\./', '', $host );
			$self_base = preg_replace( '/^www\./', '', $this_host );
			if ( '' !== $self_base && ( $host_base === $self_base || substr( $host_base, - ( strlen( $self_base ) + 1 ) ) === '.' . $self_base ) ) {
				$out['own']++;
				continue;
			}
			$out['foreign']++;
			if ( '' === $out['example'] ) {
				$out['example'] = $host;
			}
		}

		$cached = $out;
		return $cached;
	}
}

if ( ! function_exists( 'wi_cross_site_shop_admin_notice' ) ) {
	/**
	 * The note itself, on the screens where a shop owner looks.
	 *
	 * Plain words, no jargon the host cannot act on: what breaks, for whom, and the two ways that
	 * work. Deliberately NOT a red error: nothing is broken in his installation — one browser rule
	 * is what it is, and he has a choice to make. Nothing here changes any setting.
	 *
	 * @return void
	 */
	function wi_cross_site_shop_admin_notice() {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// Only on the shop's own screens, on the dashboard, and in WebinarIgnition's own console —
		// not on every admin page, so it stays information and never becomes noise.
		// FUND-7 (Prüfer 2026-10-16): the WI console matters most: that is where the host sets the
		// offer up, and on a site without its own WooCommerce the shop screens do not exist at all.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$on_shop_screen = false;
		if ( is_object( $screen ) && isset( $screen->id ) ) {
			$id = (string) $screen->id;
			$on_shop_screen = ( false !== strpos( $id, 'woocommerce' ) )
				|| ( false !== strpos( $id, 'webinarignition' ) )
				|| ( 'edit-product' === $id )
				|| ( 'dashboard' === $id );
		}
		if ( ! $on_shop_screen ) {
			return;
		}

		$state = wi_cross_site_shop_warning();
		if ( $state['foreign'] < 1 ) {
			return; // this site holds no cross-site offer: nothing to say.
		}

		// FUND-2 (Prüfer 2026-10-16) + zweite Meinung + Quellen (MDN "Third-party cookies", WebKit
		// Tracking Prevention, MDN "Storage Access API"): the wording now states only what the
		// browser makers themselves document, and it names the ONE way that works everywhere.
		//
		//   - Safari (ITP) blocks third-party cookies by default since Safari 13.1 — `SameSite=None`
		//     is explicitly documented as NOT a workaround for that.
		//   - Firefox (Total Cookie Protection) does not block them; it gives them a separate cookie
		//     jar per site. Firefox is therefore NOT named as an outage — that was the wrong half of
		//     the first wording.
		//   - The Storage Access API is the documented door, but it requires a real user click, so it
		//     would put an extra click in front of the purchase.
		//   - What works in EVERY browser is a first-party flow: the purchase on a page of its own.
		$title = __( 'Webinar shop on another site: on the iPhone the cart may stay empty', 'webinar-ignition' );
		$body  = sprintf(
			/* translators: 1: number of webinars pointing at a shop on another site, 2: example host. */
			_n(
				'%1$d webinar of this site sells through a shop on another site (%2$s). A shop on another site has to be shown in a frame, and a frame needs the shop\'s cookies across sites. Safari — the browser on every iPhone — blocks that kind of cookie by default; those visitors get an empty cart and cannot buy. Firefox keeps those cookies apart per site instead of blocking them, so it usually still works there.',
				'%1$d webinars of this site sell through a shop on another site (%2$s). A shop on another site has to be shown in a frame, and a frame needs the shop\'s cookies across sites. Safari — the browser on every iPhone — blocks that kind of cookie by default; those visitors get an empty cart and cannot buy. Firefox keeps those cookies apart per site instead of blocking them, so it usually still works there.',
				(int) $state['foreign'],
				'webinar-ignition'
			),
			(int) $state['foreign'],
			(string) $state['example']
		);

		$fix = __( 'What works in every browser: the purchase happens on a page of its own. The offer appears as a button that opens the shop for that one click — the participant leaves the webinar for a moment and comes straight back.', 'webinar-ignition' )
			. ' '
			. __( 'The better way, if you can: install the shop on THIS site — WooCommerce here, take your products over here — and set the offer to "WooCommerce on this site". Then the checkout stands on the webinar page itself, with no frame and no cross-site cookie, and every browser can buy.', 'webinar-ignition' )
			. ' '
			. __( 'Note: this is a browser rule, not a fault in your installation — nothing here is switched off.', 'webinar-ignition' );

		$html = '<p><strong>' . esc_html( $title ) . '</strong></p>'
			. '<p>' . esc_html( $body ) . '</p>'
			. '<p>' . esc_html( $fix ) . '</p>';

		if ( function_exists( 'wp_admin_notice' ) ) {
			wp_admin_notice(
				$html,
				array(
					'type'               => 'warning',
					'id'                 => 'wi-cross-site-shop',
					'paragraph_wrap'     => false,
					'additional_classes' => array( 'wi-cross-site-shop-notice' ),
				)
			);
			return;
		}
		// Older WordPress without wp_admin_notice(): the same words, the classic wrapper.
		echo '<div class="notice notice-warning"><p><strong>' . esc_html( $title ) . '</strong></p><p>'
			. esc_html( $body ) . '</p><p>' . esc_html( $fix ) . '</p></div>';
	}
}
add_action( 'admin_notices', 'wi_cross_site_shop_admin_notice' );

if ( ! function_exists( 'wi_cross_site_shop_status_text' ) ) {
	/**
	 * The same information as a row in WooCommerce → Status, so it can be found later.
	 *
	 * The backend notice is seen once and then clicked away; the status row stays. Same words, same
	 * source (wi_cross_site_shop_warning()) — one truth, two places to read it.
	 *
	 * FUND-1 (Prüfer 2026-10-16): the first version hung on `woocommerce_debug_information` — a hook
	 * WooCommerce does NOT have (measured on staging, WooCommerce 11.1.2: `grep -rn
	 * woocommerce_debug_information .` → 0 hits), so the row could never appear. The hook WooCommerce
	 * really fires on its Status page is `woocommerce_system_status_report`
	 * (includes/admin/views/html-admin-page-status-report.php), and it PRINTS its table itself — so
	 * this is an action that echoes one row of WooCommerce's own table, not a filter handing rows
	 * back. Exactly the shape WooCommerce's own SystemStatusReport class uses.
	 *
	 * @return void
	 */
	function wi_cross_site_shop_status_text() {
		$state = wi_cross_site_shop_warning();
		if ( $state['foreign'] < 1 ) {
			return;
		}
		?>
		<table class="wc_status_table widefat" cellspacing="0">
			<tbody>
				<tr>
					<td data-export-label="<?php echo esc_attr__( 'Webinar shop on another site', 'webinar-ignition' ); ?>">
						<?php esc_html_e( 'Webinar shop on another site', 'webinar-ignition' ); ?>
					</td>
					<?php
					// FUND-1 (Nachprüfung 2026-10-16): WooCommerce baut seinen Bericht aus dem DOM und
					// liest den WERT aus der DRITTEN Zelle (system-status.js: td:eq(2)). Mit nur zwei
					// Zellen stand im kopierten/heruntergeladenen Bericht "Webinar shop on another
					// site:" OHNE Inhalt — genau der Zweck dieser Zeile waere verfehlt. WooCommerces
					// eigene Zeilen sind immer dreispaltig (Name / Hilfe / Wert), darum diese eine
					// leere Zelle dazwischen.
					?>
					<td class="help">&nbsp;</td>
					<td>
						<?php
						echo esc_html(
							__( 'What works in every browser: the purchase happens on a page of its own — the offer opens the shop for that one click. The better way: install the shop on THIS site (WooCommerce here, take the products over here) and set the offer to "WooCommerce on this site"; then the checkout stands on the webinar page itself and every browser can buy. Safari (iPhone) blocks the cookies a frame would need; Firefox keeps them apart per site instead.', 'webinar-ignition' )
						);
						?>
					</td>
				</tr>
			</tbody>
		</table>
		<?php
	}
}
add_action( 'woocommerce_system_status_report', 'wi_cross_site_shop_status_text' );
