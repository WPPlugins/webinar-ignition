<!-- ON AIR AREA -->
<?php 
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
$results = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
$checkKeys = [
    'air_btn_copy',
    'air_tab_copy',
    'air_btn_url',
    'air_btn_color',
    'air_broadcast_message_width',
    'air_broadcast_message_bg_transparency',
    'live_webinar_ctas_position_radios',
    'live_webinar_ctas_alignment_radios',
    'air_html'
];
$shouldGenerateLiveCtas = false;
foreach ( $checkKeys as $key ) {
    if ( isset( $results->{$key} ) && $results->{$key} !== '' ) {
        $shouldGenerateLiveCtas = true;
        break;
    }
}
if ( $shouldGenerateLiveCtas ) {
    $key_map = [
        'air_toggle'                            => 'air_toggle',
        'air_amelia_toggle'                     => 'air_amelia_toggle',
        'air_html'                              => 'response',
        'air_btn_copy'                          => 'button_text',
        'air_btn_url'                           => 'button_url',
        'air_btn_color'                         => 'button_color',
        'air_tab_copy'                          => 'tab_text',
        'air_broadcast_message_width'           => 'box_width',
        'air_broadcast_message_bg_transparency' => 'bg_transparency',
        'live_webinar_ctas_alignment_radios'    => 'box_alignment',
        'live_webinar_ctas_position_radios'     => 'cta_position',
    ];
    $formatted_result = [
        'live_ctas' => [
            1 => [],
        ],
    ];
    foreach ( $key_map as $source => $target ) {
        $formatted_result['live_ctas'][1][$target] = ( isset( $results->{$source} ) ? $results->{$source} : null );
    }
    $results->live_ctas = $formatted_result['live_ctas'];
    // Remove unwanted keys
    foreach ( $checkKeys as $key ) {
        if ( isset( $results->{$key} ) ) {
            unset($results->{$key});
        }
    }
    if ( isset( $results->air_toggle ) ) {
        unset($results->air_toggle);
    }
    if ( isset( $results->air_amelia_toggle ) ) {
        unset($results->air_amelia_toggle);
    }
    update_option( 'webinarignition_campaign_' . $ID, $results );
}
$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
$live_ctas = ( !empty( $webinar_data->live_ctas ) ? $webinar_data->live_ctas : [] );
// print_r($live_ctas);
// #0p Teil 2: CTA slot 1 ships with a stock Freemius example so a host who never sold anything
// inside a webinar can see what it looks like (Tobias, 2026-07-28). It must never read like the
// host's own offer, so flag it here while it is still untouched — the console JS turns this into
// a visible hint next to slot 1 and drops it the moment the host writes their own content.
$wi_stock_cta_example_hint = array(
    'ctaId' => '1',
    'show'  => ( isset( $live_ctas['1'] ) && function_exists( 'wi_webinarignition_live_cta_slot_is_stock_example' ) ? wi_webinarignition_live_cta_slot_is_stock_example( $live_ctas['1'] ) : false ),
    'text'  => __( 'Example offer, so you can see what selling inside a webinar looks like. Replace it with your own before you go live.', 'webinar-ignition' ),
);
// #0s: CTA slot 2 ships (Trial/Unlimited+, Democracy Poll plugin active) with a ready-made
// audience poll example — same "example, untouched" hint pattern as slot 1 above. If the
// plugin is later deactivated, the slot's own stock check still fires, so we show an
// install hint instead of the plain example text (never a raw shortcode to participants —
// that guard lives in wi_build_live_ctas_payload_shared(), inc/callback.php).
$wi_democracy_poll_active = ( function_exists( 'shortcode_exists' ) ? shortcode_exists( 'democracy' ) : false );
$wi_poll_stock_default = ( function_exists( 'wi_webinarignition_default_live_cta_poll_example' ) ? wi_webinarignition_default_live_cta_poll_example() : array() );
$wi_poll_stock_response = ( isset( $wi_poll_stock_default['2']['response'] ) ? $wi_poll_stock_default['2']['response'] : '[democracy id="1"]' );
$wi_stock_cta_poll_example_hint = array(
    'ctaId'        => '2',
    'show'         => ( isset( $live_ctas['2'] ) && function_exists( 'wi_webinarignition_live_cta_slot_is_stock_example' ) ? wi_webinarignition_live_cta_slot_is_stock_example( $live_ctas['2'], $wi_poll_stock_response ) : false ),
    'pluginActive' => $wi_democracy_poll_active,
    'text'         => __( 'Example poll, so you can see how to involve your audience live. Switch it on to try it, replace or delete it before you go live.', 'webinar-ignition' ),
    'installUrl'   => esc_url( self_admin_url( 'plugin-install.php?tab=plugin-information&plugin=democracy-poll' ) ),
    'installText'  => __( 'Install Democracy Poll', 'webinar-ignition' ),
);
?>
<script>
    const existingCTAs = <?php 
echo json_encode( $live_ctas );
?>;
    const wiStockCtaExampleHint = <?php 
echo wp_json_encode( $wi_stock_cta_example_hint );
?>;
    const wiStockCtaPollExampleHint = <?php 
echo wp_json_encode( $wi_stock_cta_poll_example_hint );
?>;
</script>
<div id="onairTab" style="display:none;" class="consoleTabs">
	<div class="statsDashbord">
		<div class="statsTitle statsTitle-Air">
			<div class="statsTitleIcon">
				<?php 
echo wi_fa3_icon( 'microphone', array(
    'em'    => '28px',
    'attrs' => array(
        'style' => 'display:block;',
    ),
) );
?>
			</div>

			<div class="statsTitleCopy">
				<h2><?php 
esc_html_e( 'Live CTAs', 'webinar-ignition' );
?></h2>
				<p><?php 
esc_html_e( 'Manage the live broadcasting message to live viewers...', 'webinar-ignition' );
?></p>
			</div>

			<br clear="left" />
		</div>
	</div>

	<div class="innerOuterContainer">
		<div class="innerContainer">
			

			<div id="wi-notification-overlay" class="wi-notification-overlay wi-hidden"></div>
			<div id="wi-notification-box" class="wi-hidden">
				<div class="wi-notification-content">
					<span id="wi-notification-message"></span>
					<button id="wi-close-notification"><?php 
esc_html_e( 'Close', 'webinar-ignition' );
?></button>
				</div>
			</div>

			<?php 
/*
 * #woo-cta-coupon (2026-09-28) — the one-click WooCommerce offer.
 *
 * Pick product(s) + a voucher, press once, the offer stands in the live room. It
 * writes through the SAME kernel path the agent uses
 * (WI_Capability_Kernel::apply_commerce_frame()), so console and chat can never
 * describe two different CTAs. Nothing existing is removed or rewritten: the CTA
 * editor below keeps working exactly as it did — this panel is the fast lane next
 * to it, and it writes into the same live-CTA slots afterwards, where the host can
 * still edit the result by hand.
 *
 * The product list is unbounded in the data model; this panel starts with one row
 * and grows as the host adds products. Without a local WooCommerce catalog (the
 * webinar site may have no shop of its own) the search says so and product ids can
 * be entered by hand — never a silently empty dropdown.
 *
 * #woo-cta-gefuehrt (2026-09-28, Tobias): "Ich würde gerne eins nach dem anderen
 * durchgehen … im Moment ist es alles auf einmal und ich weiß nicht, wo ich anfangen
 * soll. Da sind keine conditional views drin. […] Einfach mehr conditional leiten."
 * The panel is therefore an ACCORDION that is CLOSED by default, and every question
 * appears only once the one before it is answered:
 *
 *   where the shop is?  →  which product?  →  which price?  →  which voucher?  →
 *   how long does the price hold?
 *
 * What is already answered stays visible and editable, and NOTHING was taken away:
 * catalog search, id entry, shop URL, takeover, replace, the honest status lines and
 * next_step all keep working — they are LED instead of dumped on one screen.
 * Where the shop is NOT on this site, the shop URL question is the only one that is
 * asked at all (WI cannot know a foreign address); where the shop IS this site, WI
 * knows its checkout page and does not ask for it (Tobias: "dann brauchst du es auch
 * nicht anzeigen").
 */
$wi_woo_cta_woo_active = function_exists( 'wc_get_products' );
/*
 * #FUND1 (2026-09-28): the stored preset is not always an ARRAY. Measured on this demo,
 * campaign 15: wi_commerce_coupon and wi_commerce_window come back as objects (stdClass,
 * the code maps with them) while wi_commerce_products is a plain array. A bare
 * is_array() therefore showed EMPTY fields for a campaign that carries 50 %,
 * FUND3WOO50 and a window — and a host pressing the button sent NO voucher at all.
 * One reader decides the shape (wi-woo-cta-coupon.php), with the same stand-in as the
 * kernel for a build where that file was not loaded.
 *
 * #Z6 (2026-09-28): the rule lives exactly ONCE — wi_commerce_field_to_array() in that
 * file. This closure only CALLS it (behind function_exists), so the panel and the kernel
 * cannot drift apart on what "the stored value" is; a build without that file reads
 * "nothing stored" instead of inventing a second reading of its own.
 */
$wi_woo_cta_stored = static function ( $value ) {
    return ( function_exists( 'wi_commerce_field_to_array' ) ? wi_commerce_field_to_array( $value ) : array() );
};
$wi_woo_cta_products = array_values( array_map( 'intval', $wi_woo_cta_stored( ( isset( $webinar_data->wi_commerce_products ) ? $webinar_data->wi_commerce_products : array() ) ) ) );
$wi_woo_cta_coupon_cfg = $wi_woo_cta_stored( ( isset( $webinar_data->wi_commerce_coupon ) ? $webinar_data->wi_commerce_coupon : array() ) );
$wi_woo_cta_window_cfg = $wi_woo_cta_stored( ( isset( $webinar_data->wi_commerce_window ) ? $webinar_data->wi_commerce_window : array() ) );
/*
 * #K2-offer-card (2026-09-30, Tobias): "Da auf jeden Fall mal die Option, die lange
 * Beschreibung auszublenden, damit diese Offer kompakt in einem Bild bleibt." The stored
 * answer is a plain word, not a form — read it as one. Anything that is not the word the
 * kernel writes ('short') reads as "the full card", so a campaign that never answered
 * this question shows the switch unticked and keeps the page it always had.
 */
$wi_woo_cta_card_short = 'short' === strtolower( trim( (string) (( isset( $webinar_data->wi_commerce_card ) ? $webinar_data->wi_commerce_card : '' )) ) );
// #CTA-zwei Teil 2 (2026-10-02, Tobias): the pinned-button switch — '1' means the buy
// button stays visible under the offer while the participant looks at it.
$wi_woo_cta_sticky = '1' === trim( (string) (( isset( $webinar_data->wi_commerce_sticky ) ? $webinar_data->wi_commerce_sticky : '' )) );
/*
 * #einspaltig-notizen (Tobias 2026-10-16): "Ich habe sie nicht gebraucht. Aus meiner Sicht
 * können sie jetzt erstmal weg … aber natürlich nicht programmatisch weg, sondern über
 * irgendeine Einstellung, dass der Admin sie wieder zurückstellen kann."
 *
 * Der gespeicherte Wert ist ein Wort, keine Form: 'on' = die Notiz-Kästen bleiben im
 * Same-Page-Checkout, alles andere = sie sind aus (der Default). Ein Feld, das der Admin
 * sieht und umlegen kann — damit der Leser in inc/wi-woo-same-page.php auch einen Setzer hat.
 */
$wi_woo_cta_same_page_notes = 'on' === trim( (string) (( isset( $webinar_data->wi_commerce_same_page_notes ) ? $webinar_data->wi_commerce_same_page_notes : '' )) );
/*
 * #eins-nach-dem-anderen (Tobias 2026-10-16 abends): "Keine Leiter ... Die kannst du optional
 * machen. Machst du auch wieder ein kleines Bildchen hin." Die Stufen-Ansicht ist damit eine
 * ausdrueckliche Option — und standardmaessig AUS. Der gespeicherte Wert ist ein Wort:
 * 'on' = alle Stufen gleichzeitig, alles andere = ein Produkt nach dem anderen.
 */
$wi_woo_cta_ladder = 'on' === trim( (string) (( isset( $webinar_data->wi_commerce_ladder ) ? $webinar_data->wi_commerce_ladder : '' )) );
// #email-readonly (2026-10-08, Tobias): "ziel immer nur eine email addresse im webinar
// und beim kauf. ADD: option read-only email, default ON."
//
// Warum: der Teilnehmer hat sich mit einer Adresse registriert. Tippt er an der Kasse
// eine ZWEITE ein, hat der Host zwei Adressen für denselben Menschen — der Kauf läuft
// dann unter einer Adresse, die im Webinar nie aufgetaucht ist, und die Zuordnung
// (Kunde ↔ Teilnehmer) bricht.
//
// Die Antwort ist ein Wort in der Kampagne, keine Form: '1' = das Feld ist im Frame
// schreibgeschützt (die Registrierungs-Adresse steht fest), alles andere = wie bisher,
// das Feld bleibt tippbar. Default ON heißt: eine Kampagne, die diese Frage nie
// beantwortet hat, liest '' — der Schutz greift dort also NICHT von allein. Genau das
// ist gewollt: ein stiller Eingriff in bestehende Funnels wäre schlimmer als der
// Zustand, den der Host heute hat. Der Haken steht im Panel auf AN, damit der nächste
// Speichervorgang ihn setzt.
$wi_woo_cta_email_readonly = ( '' !== trim( (string) (( isset( $webinar_data->wi_commerce_email_readonly ) ? $webinar_data->wi_commerce_email_readonly : '' )) ) ? '1' === trim( (string) $webinar_data->wi_commerce_email_readonly ) : true );
/*
 * #woo-cta-gefuehrt (2026-09-28): the URL this site's OWN shop would answer with, and a
 * stored shop URL, are told apart here — the FIRST question of the panel is "my shop or
 * another shop?", and that answer decides whether the URL is asked for at all.
 */
$wi_woo_cta_stored_url = ( isset( $webinar_data->wi_commerce_url ) ? trim( (string) $webinar_data->wi_commerce_url ) : '' );
$wi_woo_cta_local_url = ( $wi_woo_cta_woo_active && function_exists( 'wc_get_checkout_url' ) ? trim( (string) wc_get_checkout_url() ) : '' );
$wi_woo_cta_shop_url = ( '' !== $wi_woo_cta_stored_url ? $wi_woo_cta_stored_url : $wi_woo_cta_local_url );
// "another site" = a stored address that is NOT this site's own checkout page. An empty
// store means the host never answered the question — his own shop is the default, and
// WI already knows that address, so nothing is asked and nothing has to be left empty.
$wi_woo_cta_shop_other = '' !== $wi_woo_cta_stored_url && rtrim( $wi_woo_cta_stored_url, '/' ) !== rtrim( $wi_woo_cta_local_url, '/' );
/*
 * #drei-wege (2026-09-29, Tobias): "Mach's doch flexibel, dass wir WooCommerce und andere
 * Checkouts mit reinnehmen können … Dann kannst du sagen: WooCommerce, Shops und externe
 * CTAs." The FIRST question is therefore no longer "my shop or another shop?" but the way
 * itself — and the preset the campaign already holds answers it, so a host who built an
 * offer before sees HIS way selected again:
 *
 *   external  the stored offer came from a provider ('digistore'/'url' in
 *             wi_commerce_provider — the tag the kernel really wrote)
 *   other     a WooCommerce shop somewhere else: either this site has no WooCommerce at
 *             all (then there is no catalog here and no other way), or the stored
 *             address is not this site's own checkout
 *   own       everything else: WooCommerce on this site
 */
$wi_woo_cta_provider_stored = ( isset( $webinar_data->wi_commerce_provider ) ? (string) $webinar_data->wi_commerce_provider : '' );
$wi_woo_cta_route = 'own';
if ( in_array( $wi_woo_cta_provider_stored, array('digistore', 'url'), true ) ) {
    $wi_woo_cta_route = 'external';
} elseif ( !$wi_woo_cta_woo_active || $wi_woo_cta_shop_other ) {
    $wi_woo_cta_route = 'other';
}
/*
 * #affiliate (2026-09-29, Tobias): "Und wenn jemand WI als Affiliate im Webinar verkaufen
 * möchte, geht das nicht. Er kann als Parameter eine Affiliate-ID eingeben." The field is
 * his answer, stored with the rest of the preset (wi_commerce_affiliate) and shown again
 * here. It is only OFFERED for the external way: a Digistore/Freemius/CopeCart link is
 * the one place a provider DOCUMENTS such a parameter — for a WooCommerce shop (his own
 * or a foreign one) nothing is appended at all, and a field that can never do anything
 * is not shown (see the provider table's 'affiliate' entries and
 * wi_agent_checkout_apply_affiliate_param()).
 */
$wi_woo_cta_affiliate = ( isset( $webinar_data->wi_commerce_affiliate ) ? trim( (string) $webinar_data->wi_commerce_affiliate ) : '' );
/*
 * #waehrung-konsole (2026-09-30, Tobias): "Nur Premium-Code hat Paid Webinars und damit
 * das Waehrungssymbol … oder es gibt einen Platz fuer WooCommerce in der Konsole bei den
 * CTAs, das ist viel besser."
 *
 * Die Waehrung steht jetzt HIER, bei der Kasse — nicht mehr im Paid-Webinar-Block des
 * Editors (UI/app/tab3.php, dort entfernt) und nicht im Stripe-Block. Grund (gemessen
 * 2026-09-30, drei Leser): der Stripe-Zahlungspfad (inc/callback2.php), die Preis-Anzeige
 * der Stripe-Kasse (inc/lp/partials/registration_page/optin-form-generate.php) und die
 * Uebergabe an die Angebots-URL (WI_Capability_Kernel::apply_market_params →
 * wi_agent_checkout_apply_market_params(); dort bekommt sie JEDER Anbieter, der eine
 * Waehrung dokumentiert — Digistore24 `currency=EUR`, Freemius `currency=eur`). Im Editor
 * war das Feld an `paid_status = paid` UND an den Premium-Block gebunden: ein Host, der
 * mit einem Shop verkauft und Paid Webinars gar nicht einschaltet, hat es nie gesehen,
 * und im Free-Build faellt der ganze Block weg (gemessen im Free-ZIP 4.20.01: kein
 * `stripe_currency` in UI/). Dieses Panel ist in beiden Builds da (keine
 * is__premium_only-Umgebung, nicht in @fs_premium_only) — der Host findet es dort, wo er
 * sein Angebot baut, ohne Stripe und ohne Paid Webinars.
 *
 * Der gespeicherte Schluessel bleibt `stripe_currency`: alle drei Leser holen ihn dort,
 * jede bestehende Kampagne traegt ihren Wert darunter. Der Feldname im Formular bleibt
 * derselbe wie zuvor im Editor, damit "ein Feld, eine Wirkung" auch fuer den Speicherweg
 * gilt.
 */
$wi_woo_cta_currency = ( isset( $webinar_data->stripe_currency ) ? trim( (string) $webinar_data->stripe_currency ) : '' );
/*
 * #2-fundhinweis (2026-09-29): "You find the product id in your shop … (…/post.php?post=296)"
 * was a sentence the host could not act on. The address he needs is a LINK instead — for
 * his own shop WI knows it, for a foreign shop it is derived from the address he typed.
 * '' = nothing to link to (way ③, or no address yet), then the link is simply not shown.
 */
$wi_woo_cta_product_list_url = ( function_exists( 'wi_woo_cta_coupon_product_list_url' ) ? wi_woo_cta_coupon_product_list_url( $wi_woo_cta_route, $wi_woo_cta_shop_url ) : '' );
/*
 * #FUND-KLON (2026-09-28): the stored voucher carries the campaign it was created for
 * ('code_campaign'). A KLONE inherits the parent's whole preset — showing the parent's
 * code in this field would send that code for THIS campaign, the shop refuses it
 * (it belongs to the parent) and the offer would go out without a voucher. The field
 * therefore stays empty when the stored code belongs to another webinar, with one
 * sentence saying why; pressing the button creates a code of this campaign's own.
 * The rule itself is read from ONE place (wi_commerce_stored_code_may_be_reused(),
 * inc/wi-woo-cta-coupon.php) — the kernel asks the same question there.
 */
$wi_woo_cta_code = ( isset( $wi_woo_cta_coupon_cfg['code'] ) ? (string) $wi_woo_cta_coupon_cfg['code'] : '' );
$wi_woo_cta_code_other = '' !== $wi_woo_cta_code && function_exists( 'wi_commerce_stored_code_may_be_reused' ) && !wi_commerce_stored_code_may_be_reused( $wi_woo_cta_coupon_cfg, (int) $ID );
if ( $wi_woo_cta_code_other ) {
    $wi_woo_cta_code = '';
}
/*
 * Which questions this campaign has ALREADY answered. They decide what stands open on
 * load: a host who built an offer before sees his own answers again (nothing of his own
 * is lost), a fresh campaign sees exactly one question.
 */
$wi_woo_cta_amount = ( isset( $wi_woo_cta_coupon_cfg['amount'] ) && (float) $wi_woo_cta_coupon_cfg['amount'] > 0 ? (float) $wi_woo_cta_coupon_cfg['amount'] : 0 );
$wi_woo_cta_has_price = $wi_woo_cta_amount > 0;
$wi_woo_cta_window_set = !empty( $wi_woo_cta_window_cfg['start'] ) || !empty( $wi_woo_cta_window_cfg['end'] );
$wi_woo_cta_show_price = !empty( $wi_woo_cta_products ) || $wi_woo_cta_has_price;
$wi_woo_cta_show_voucher = !empty( $wi_woo_cta_products ) && $wi_woo_cta_has_price;
// The window is answered when it carries a date; it is OPEN once the voucher question is
// answered (a code was typed) — see the JS: an untouched code field keeps it closed.
$wi_woo_cta_show_window = $wi_woo_cta_window_set || $wi_woo_cta_show_voucher && '' !== $wi_woo_cta_code;
/*
 * #drei-wege: a voucher (and therefore a price and a window) only exists for a
 * WooCommerce checkout — sync_commerce_coupon() refuses anything else ("voucher is only
 * handled for WooCommerce"), so way ③ has no price question at all. The steps are not
 * deleted, they are only not offered where they could not do anything.
 */
if ( 'external' === $wi_woo_cta_route ) {
    $wi_woo_cta_show_price = false;
    $wi_woo_cta_show_voucher = false;
    $wi_woo_cta_show_window = false;
}
/*
 * The one instruction the agent gets. It walks the host through the SAME questions in the
 * SAME order and writes through the SAME one step (wi_woo_offer_in_room) this panel uses,
 * so console and chat cannot build two different offers. #drei-wege: it asks the way
 * first, in the same three words the panel offers.
 */
$wi_woo_cta_agent_text = __( 'Put an offer in the room for this webinar and walk me through it one question at a time: where my checkout lives (WooCommerce on this site, a shop on another site, or an external provider such as Digistore, Freemius or Stripe), which product I sell, which price has to hold inside the webinar (a percentage or a fixed amount), whether I use my own voucher code or get one created, how long the price holds — empty means until the end of my webinar, and, when I sell through a provider that documents it, my affiliate ID (leave it out and nothing is appended). Also ask whether the offer should stay compact — picture, short text and price only, with the long description hidden. Build it, then tell me where my participants really see it.', 'webinar-ignition' );
/*
 * #link-check (2026-09-29): the list of already-checked offer domains, so it stands there
 * the moment the panel opens — a host must not have to re-check an address to see what
 * was found before. One row per DOMAIN with its last result and its own timestamp; the
 * same list the pre-flight row reads.
 */
$wi_woo_cta_checked_list = ( function_exists( 'wi_cta_link_checks_list' ) ? wi_cta_link_checks_list() : array() );
if ( function_exists( 'wi_cta_link_checked_at_label' ) ) {
    foreach ( $wi_woo_cta_checked_list as $wi_woo_cta_checked_index => $wi_woo_cta_checked_row ) {
        $wi_woo_cta_checked_list[$wi_woo_cta_checked_index]['checked_at_label'] = wi_cta_link_checked_at_label( $wi_woo_cta_checked_row );
    }
}
/*
 * #CTA-zwei Teil 4 (2026-10-02, Tobias): the checkout state, in ONE sentence, read from
 * the one function (wi_checkout_setup_state(), inc/wi-checkout-clean.php). The three
 * steps below come from the same source (wi_checkout_setup_steps()), so the status line
 * and the guide can never describe two different checkouts. A build without that file
 * shows nothing (empty state) instead of inventing an answer of its own.
 */
$wi_woo_cta_checkout_state = ( function_exists( 'wi_checkout_setup_state' ) ? wi_checkout_setup_state( (int) $ID ) : array(
    'state'     => '',
    'sentence'  => '',
    'woo'       => false,
    'connected' => false,
    'provider'  => '',
) );
$wi_woo_cta_checkout_steps = ( function_exists( 'wi_checkout_setup_steps' ) ? wi_checkout_setup_steps() : array() );
$wi_woo_cta_state_tone = ( 'our_checkout' === $wi_woo_cta_checkout_state['state'] ? 'is-good' : (( 'no_adjustment' === $wi_woo_cta_checkout_state['state'] ? 'is-bad' : 'is-info' )) );
?>
			<details class="wi-woo-cta" id="wi-woo-cta-panel"
				data-ajax-url="<?php 
echo esc_url( admin_url( 'admin-ajax.php' ) );
?>"
				data-nonce="<?php 
echo esc_attr( wp_create_nonce( 'webinarignition_ajax_nonce' ) );
?>"
				data-campaign="<?php 
echo esc_attr( (string) $ID );
?>"
				data-route="<?php 
echo esc_attr( $wi_woo_cta_route );
?>"
				data-local-list-url="<?php 
echo esc_url( admin_url( 'edit.php?post_type=product' ) );
?>"
				data-woo-active="<?php 
echo ( $wi_woo_cta_woo_active ? '1' : '0' );
?>"
				data-demo="<?php 
echo ( isset( $webinar_data->wi_commerce_demo ) && 'on' === strtolower( trim( (string) $webinar_data->wi_commerce_demo ) ) ? '1' : '0' );
?>">
				<?php 
/*
 * The closed state is the whole panel for a host who does not sell right now: the
 * title he knows, and the way into the agent, which asks the same questions one at a
 * time. The link is the house helper for exactly this (Tobias 2026-09-14: a hint the
 * assistant can answer becomes a link that opens the Mini agent with the instruction
 * already typed in) — wi_agent_ask_link() drives only the DOM the Mini exposes, so it
 * works on every build of the Mini, and where no Mini is on the screen it navigates
 * to the webinar overview with the same prompt (#wi-ask=). It NEVER sends: the host
 * presses send, and may edit the wording first.
 */
?>
				<summary class="wi-woo-cta-summary">
					<h4 class="wi-woo-cta-title"><?php 
esc_html_e( 'WooCommerce, shops and external CTAs', 'webinar-ignition' );
?></h4>
					<?php 
if ( function_exists( 'wi_agent_ask_link' ) ) {
    echo wi_agent_ask_link(
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helper escapes its own output.
        $wi_woo_cta_agent_text,
        (int) $ID,
        __( 'Run this in the agent', 'webinar-ignition' ),
        'wi-woo-cta-agent'
    );
} else {
    // A build without the agent file: say that the agent is not reachable from here
    // instead of pointing at a screen that does not exist.
    echo '<span class="wi-woo-cta-agent">' . esc_html__( 'Run this in the agent', 'webinar-ignition' ) . '</span>';
}
?>
				</summary>
				<div class="wi-woo-cta-body">
					<?php 
// #CTA-plugin-hinweis (2026-10-08, Tobias): "existiert die Seite, kann es
// eingebettet werden. Und läuft da drauf WebinarIgnition. Und wenn nicht, dann
// fragen wir noch, was installieren kann."
//
// Der Woo-Block braucht das Advanced-iFrame-Plugin, um einen fremden Checkout
// WIRKLICH einzubetten. Fehlt es, baut WI zwar einen eigenen Rahmen (das Angebot
// erscheint), aber das Plugin ist der saubere Weg — und der Host muss das hier
// lesen, nicht erst im Teilnehmer-Raum merken.
$wi_woo_cta_adviframe_on = function_exists( 'is_plugin_active' ) && (is_plugin_active( 'advanced-iframe/advanced-iframe.php' ) || is_plugin_active( 'advanced-iframe-pro/advanced-iframe-pro.php' ));
if ( !$wi_woo_cta_adviframe_on ) {
    ?>
						<div class="wi-woo-cta-state is-info" id="wiwcc-adviframe-hint">
							<span class="wi-woo-cta-state-dot"></span>
							<span class="wi-woo-cta-state-text">
								<?php 
    esc_html_e( 'Advanced iFrame is not active on this site. Offers still appear — WebinarIgnition builds a plain frame of its own — but the clean way to embed a foreign checkout is the free Advanced iFrame plugin.', 'webinar-ignition' );
    ?>
								<a href="<?php 
    echo esc_url( self_admin_url( 'plugin-install.php?tab=plugin-information&plugin=advanced-iframe' ) );
    ?>" target="_blank" rel="noopener noreferrer"><?php 
    esc_html_e( 'Install Advanced iFrame', 'webinar-ignition' );
    ?></a>
							</span>
						</div>
					<?php 
}
?>
					<p class="wi-woo-cta-hint"><?php 
esc_html_e( 'One question at a time. Everything you answered stays here and can be changed.', 'webinar-ignition' );
?></p>

					<?php 
/*
 * #CTA-zwei Teil 4: the ONE status line the host must be able to trust — does our
 * checkout adjustment act here, does the shop need connecting, or is there honestly
 * nothing we can do? One sentence, from wi_checkout_setup_state(). Under it, the same
 * answer spelled out in three steps (a fixed text block, no field to fill in), with
 * the host's own situation marked. Both read the same source, so they always agree.
 */
?>
					<?php 
if ( '' !== (string) $wi_woo_cta_checkout_state['sentence'] ) {
    ?>
						<div class="wi-woo-cta-state <?php 
    echo esc_attr( $wi_woo_cta_state_tone );
    ?>" id="wiwcc-checkout-state">
							<span class="wi-woo-cta-state-dot"></span>
							<span class="wi-woo-cta-state-text"><?php 
    echo esc_html( (string) $wi_woo_cta_checkout_state['sentence'] );
    ?></span>
						</div>
						<?php 
    /*
     * #Fix14 (Tobias 14.10.2026): "du musst in der console auch die version checken,
     * vom shop und vom wi auf der seite das muss passen. damit beste automation und
     * uebergabe."
     *
     * Die Zeile darunter ist genau das — und sie ersetzt das falsche "Connected":
     * wi_bridge_is_connected() hiess nur "hier ist ein Geheimnis gesetzt". Gemessen
     * am 14.10.: das Panel sagte Connected, waehrend die beiden Seiten VERSCHIEDENE
     * Geheimnisse trugen; der Fehler kam erst, als ein Gutschein mit bad_signature
     * scheiterte. wi_bridge_shop_box_line() fragt den Shop mit EINEM signierten Ping
     * (gecacht 5 Minuten) und nennt Version, Adresse und "passt/passt nicht" — plus
     * einen Satz, was zu tun ist. Ist die Anzeigehaelfte nicht geladen, steht hier
     * NICHTS (kein erfundener Zustand).
     */
    ?>
						<?php 
    if ( function_exists( 'wi_bridge_shop_box_line' ) ) {
        ?>
							<?php 
        // #Prüfer-Fund 5 (15.10.2026): genau EINE Stelle ruft den Mehrdeutigkeits-
        // Hinweis jetzt — der Host-Blick auf die Konsole. Vorher hing die Logzeile
        // an jedem Listen-Lesen (also an jedem Seitenaufruf), auch wenn mit dem
        // Angebot nichts geschah.
        if ( function_exists( 'wi_bridge_live_ambiguity_check' ) ) {
            wi_bridge_live_ambiguity_check();
        }
        $wi_bridge_box_line = wi_bridge_shop_box_line();
        if ( is_array( $wi_bridge_box_line ) && '' !== (string) $wi_bridge_box_line['html'] ) {
            ?>
								<div class="wi-woo-cta-state <?php 
            echo esc_attr( (string) $wi_bridge_box_line['tone'] );
            ?>" id="wiwcc-shop-version">
									<span class="wi-woo-cta-state-dot"></span>
									<span class="wi-woo-cta-state-text"><?php 
            echo wp_kses_post( (string) $wi_bridge_box_line['html'] );
            ?></span>
								</div>
								<?php 
        }
        ?>
						<?php 
    }
    ?>
						<?php 
    // #CTA-drei-schritte (2026-10-08, Tobias): "Was mir extrem aufgefallen ist,
    // dass mir jetzt die drei Schritte fehlen. […] Da steht irgendwas mit Off 1, 2, 3,
    // aber das zeigt es irgendwie nicht an."
    //
    // Sie standen in einem eingeklappten <details> — der Host musste erst auf einen
    // kleinen Pfeil klicken, um sie überhaupt zu sehen. Ein Hinweis, den man erst
    // aufklappen muss, ist kein Hinweis. Die drei Schritte stehen jetzt OFFEN da,
    // als nummerierte Liste, mit der eigenen Situation farblich markiert — und
    // jeder Schritt hat eine an/aus-Pille, damit auf einen Blick klar ist, welcher
    // Schritt für DIESEN Host gilt.
    ?>
						<?php 
    if ( !empty( $wi_woo_cta_checkout_steps ) ) {
        ?>
							<div class="wi-woo-cta-guide" id="wiwcc-checkout-guide">
								<span class="wi-woo-cta-guide-title"><?php 
        esc_html_e( 'Your checkout in three steps', 'webinar-ignition' );
        ?></span>
								<ol class="wi-woo-cta-guide-steps">
									<?php 
        $wi_step_no = 0;
        foreach ( $wi_woo_cta_checkout_steps as $wi_woo_cta_step ) {
            $wi_step_no++;
            $wi_step_on = isset( $wi_woo_cta_step['key'] ) && $wi_woo_cta_step['key'] === $wi_woo_cta_checkout_state['state'];
            ?>
										<li class="<?php 
            echo ( $wi_step_on ? 'is-active' : '' );
            ?>">
											<span class="wi-woo-cta-guide-num"><?php 
            echo (int) $wi_step_no;
            ?></span>
											<span class="wi-woo-cta-guide-pill <?php 
            echo ( $wi_step_on ? 'is-on' : 'is-off' );
            ?>"><?php 
            echo ( $wi_step_on ? esc_html__( 'this is you', 'webinar-ignition' ) : esc_html__( 'not this one', 'webinar-ignition' ) );
            ?></span>
											<span class="wi-woo-cta-guide-text"><?php 
            echo esc_html( (string) $wi_woo_cta_step['text'] );
            ?></span>
										</li>
									<?php 
        }
        ?>
								</ol>
							</div>
						<?php 
    }
    ?>
					<?php 
}
?>

					<?php 
/*
 * #demo-kauf (Tobias 2026-10-17): „Wir brauchen sowieso eine live Demo webinar, wo jemand
 * sich einloggt und dann den Upsell durchlaufen sieht … Zu mindestens bei den ersten
 * webinaren der Seite." Ohne: keine Zahlung, keine Mail, kein Umsatz.
 */
$wi_woo_cta_demo_on = isset( $webinar_data->wi_commerce_demo ) && 'on' === strtolower( trim( (string) $webinar_data->wi_commerce_demo ) );
?>
					<div class="wi-woo-cta-demo" id="wiwcc-demo"
						data-label-on="<?php 
esc_attr_e( 'Demo-Kauf ist AN', 'webinar-ignition' );
?>"
						data-label-off="<?php 
esc_attr_e( 'Demo-Kauf einschalten', 'webinar-ignition' );
?>">
						<button type="button" class="button wi-woo-cta-demo-btn" data-wiwcc-demo="1"
							data-label-on="<?php 
esc_attr_e( 'Demo-Kauf ist AN', 'webinar-ignition' );
?>"
							data-label-off="<?php 
esc_attr_e( 'Demo-Kauf einschalten', 'webinar-ignition' );
?>"><?php 
echo ( $wi_woo_cta_demo_on ? esc_html__( 'Demo-Kauf ist AN', 'webinar-ignition' ) : esc_html__( 'Demo-Kauf einschalten', 'webinar-ignition' ) );
?></button>
						<span class="wi-woo-cta-status"><?php 
esc_html_e( 'Ein Durchklicken im Raum und in der Kasse: keine Zahlung, keine E-Mail an Kunde oder Admin, kein Umsatz. Für die ersten Live-Webinare einer Seite gedacht.', 'webinar-ignition' );
?></span>
					</div>

					<!-- Question 1: WHERE does the checkout live? (Tobias 17.10.: die URL ist die Frage) -->
					<div class="wi-woo-cta-step" id="wiwcc-step-shop">
						<span class="wi-woo-cta-q"><?php 
esc_html_e( 'Where is your shop or your offer?', 'webinar-ignition' );
?></span>
						<?php 
/*
 * #urabfrage (Tobias 2026-10-17, wörtlich: „Das fängt alles mit der URL an. Wo ist
 * dein Shop? Und dann hilfst du die Produkte zu finden. Stück für Stück, alles per
 * Condition. Musst du nicht alles sofort anzeigen.")
 *
 * Die Adresse steht deshalb OBEN — sie ist die einzige Frage, deren Antwort WI
 * selbst kennt (wi_cta_link_site_kind(): WooCommerce hier / woanders / fremder
 * Anbieter / keine Antwort). Was daraus folgt, steht als Satz darunter. Die drei
 * Wege von #drei-wege bleiben erhalten, aber eingeklappt: der Host soll nicht
 * wählen, was WI ihm sagen kann — er soll nur korrigieren können, wenn WI sich
 * irrt. Gespeichert wird weiter derselbe Schlüssel (wiwcc-route).
 */
?>
						<?php 
// #woo-cta-gefuehrt (B): the address is asked wherever WI cannot know it — for a
// foreign shop and for an external provider. For this site's own WooCommerce WI
// knows the checkout page, so no field and no sentence telling the host to leave
// something empty. The label follows the picked way (JS), because the same field
// answers two different questions.
?>
						<div class="wi-woo-cta-shopurl" id="wiwcc-shopurl-wrap">
							<label for="wiwcc-shop-url" id="wiwcc-shop-url-label"
								data-label-other="<?php 
esc_attr_e( 'Shop checkout URL', 'webinar-ignition' );
?>"
								data-label-external="<?php 
esc_attr_e( 'Checkout link of the provider', 'webinar-ignition' );
?>"><?php 
esc_html_e( 'Shop checkout URL', 'webinar-ignition' );
?></label>
							<input type="text" id="wiwcc-shop-url" value="<?php 
echo esc_attr( $wi_woo_cta_shop_url );
?>" placeholder="https://your-shop.example.com/checkout/" />
							<span class="wi-woo-cta-status" id="wiwcc-shop-url-hint"
								data-hint-other="<?php 
esc_attr_e( 'The address of your shop — the checkout lives there.', 'webinar-ignition' );
?>"
								data-hint-external="<?php 
esc_attr_e( 'The address of the offer — nothing is added to it.', 'webinar-ignition' );
?>"><?php 
esc_html_e( 'The address of your shop — the checkout lives there.', 'webinar-ignition' );
?></span>
							<?php 
/*
 * #site-kind (Tobias 2026-10-17): „Das fängt alles mit der URL an. Wo ist
 * dein Shop?" — WI liest die Antwort aus der Adresse (WooCommerce hier /
 * WooCommerce anderswo / kein WooCommerce) und schreibt sie in diesen Satz,
 * statt den Host raten zu lassen. Ausserdem setzt sie damit den Weg
 * (wiwcc-route) selbst, solange der Host keinen eigenen Weg angeklickt hat
 * — ein eigener Klick gewinnt immer. Der Satz ist eine ANZEIGE, kein
 * zweites Feld: gespeichert wird weiter der Weg wie bisher.
 */
?>
							<span class="wi-woo-cta-status" id="wiwcc-site-kind" role="status"></span>
						</div>
						<details class="wi-woo-cta-ways" id="wiwcc-ways">
							<summary><?php 
esc_html_e( 'Recognised differently? Set it yourself', 'webinar-ignition' );
?></summary>
							<?php 
if ( $wi_woo_cta_woo_active ) {
    ?>
								<label class="wi-woo-cta-radio"><input type="radio" name="wiwcc-route" value="own" <?php 
    echo ( 'own' === $wi_woo_cta_route ? 'checked="checked"' : '' );
    ?> /> <?php 
    esc_html_e( 'WooCommerce on this site', 'webinar-ignition' );
    ?></label>
							<?php 
}
?>
							<label class="wi-woo-cta-radio"><input type="radio" name="wiwcc-route" value="other" <?php 
echo ( 'other' === $wi_woo_cta_route ? 'checked="checked"' : '' );
?> /> <?php 
esc_html_e( 'A shop on another site', 'webinar-ignition' );
?></label>
							<label class="wi-woo-cta-radio"><input type="radio" name="wiwcc-route" value="external" <?php 
echo ( 'external' === $wi_woo_cta_route ? 'checked="checked"' : '' );
?> /> <?php 
esc_html_e( 'An external provider or link (Digistore, Freemius, Stripe …)', 'webinar-ignition' );
?></label>
						</details>
						<?php 
/*
 * #affiliate (2026-09-29, Tobias): "Er kann als Parameter eine Affiliate-ID
 * eingeben." Only the external way has a provider whose documentation names
 * such a parameter — the field therefore appears exactly there (JS,
 * refreshShop()) and nowhere else, so a host is never offered a field that
 * could not do anything. The hint says what really happens, provider by
 * provider; where a provider documents nothing, the ID is NOT appended and
 * the panel says so instead of promising a commission.
 */
?>
						<div class="wi-woo-cta-shopurl<?php 
echo ( 'external' === $wi_woo_cta_route ? '' : ' wi-hidden' );
?>" id="wiwcc-affiliate-wrap">
							<label for="wiwcc-affiliate"><?php 
esc_html_e( 'Affiliate ID (optional)', 'webinar-ignition' );
?></label>
							<input type="text" id="wiwcc-affiliate" value="<?php 
echo esc_attr( $wi_woo_cta_affiliate );
?>" placeholder="<?php 
esc_attr_e( 'e.g. 12345', 'webinar-ignition' );
?>" />
							<span class="wi-woo-cta-status" id="wiwcc-affiliate-hint"><?php 
esc_html_e( 'Added only where the provider documents an affiliate parameter: Digistore24 (aff), Freemius (affiliate_user_id), CopeCart (affiliate_id). Stripe, ThriveCart, PayPal and any shop get nothing added — there is no such parameter documented for them.', 'webinar-ignition' );
?></span>
						</div>
						<?php 
/*
 * #waehrung-konsole (2026-09-30, Tobias): das EINE Waehrungsfeld der Kampagne
 * — immer sichtbar, unabhaengig vom Weg. Es steht bewusst nicht in einem
 * `wiwcc-shopurl`-Block (der haengt am Weg): ein Host, der WooCommerce auf
 * DIESER Seite faehrt, ist genau der Host, fuer den das Feld sichtbar sein
 * muss, und fuer seinen eigenen Shop haengt WI nichts an — der Satz unter dem
 * Feld sagt ihm, wo dessen Waehrung wirklich steht (WooCommerce → Settings →
 * General). Gespeichert wird ueber denselben Schluessel
 * (`stripe_currency`) wie zuvor im Editor; geschrieben wird er sofort beim
 * Verlassen des Feldes (siehe JS: wi_woo_cta_currency_save) und noch einmal mit
 * dem Angebots-Lauf, weil beide dieselbe Option anfassen.
 */
?>
						<div class="wi-woo-cta-row" id="wiwcc-currency-wrap">
							<label for="wiwcc-currency"><?php 
esc_html_e( 'Currency of your webinar', 'webinar-ignition' );
?></label>
							<input type="text" id="wiwcc-currency" style="max-width:90px;" value="<?php 
echo esc_attr( $wi_woo_cta_currency );
?>" placeholder="<?php 
esc_attr_e( 'USD', 'webinar-ignition' );
?>" />
							<span class="wi-woo-cta-status" id="wiwcc-currency-status"></span>
						</div>
						<span class="wi-woo-cta-status" id="wiwcc-currency-hint"><?php 
esc_html_e( 'The currency of your webinar, e.g. EUR or USD. It reaches your checkout where the provider documents a currency (Digistore24: currency=EUR, Freemius: currency=eur) and is shown with a price WebinarIgnition prints. Your own WooCommerce shop bills in the currency from WooCommerce → Settings → General. Leave it empty to keep your provider\'s own default.', 'webinar-ignition' );
?></span>
						<?php 
// #drei-wege (B): the conditioning block follows from the analysis and stands
// UNDER the three ways — iframe or button (and why), whether the other shop needs
// WI, whether the connection stands (green/red), and what the provider can do.
// It is filled by the analyze call, never by a guess in the browser.
?>
						<div class="wi-woo-cta-cond wi-hidden" id="wiwcc-condition-wrap">
							<span class="wi-woo-cta-cond-title"><?php 
esc_html_e( 'What this address can do in the room', 'webinar-ignition' );
?></span>
							<div class="wi-woo-cta-cond-body" id="wiwcc-condition"></div>
						</div>
						<?php 
/*
 * #link-check (2026-09-29, Tobias): "Nicht jedes Mal, wenn der Teilnehmer den
 * Link benutzt. Sondern jedes Mal, wenn ein Admin einen neuen Link einfügt ins
 * Backend des CTAs. Das ist das Erste, was man macht." — the address is checked
 * the moment it is pasted, NOT when a participant clicks it: does the endpoint
 * live, may it be framed. Where it cannot carry the offer, ONE sentence stands
 * here that the host can forward to his host (no header names, no noise).
 *
 * Underneath: the prefill preview — HIS link with test data in it, in a frame,
 * so HE sees whether the fields fill ("Mach es so in einem iFrame, dass man
 * sehen kann, ob die Parameter ausgefüllt sind."). Which parameters go in comes
 * from the provider table where a vendor documents them; where nothing is
 * documented, every name WI itself already uses is TRIED, one per address.
 */
?>
						<div class="wi-woo-cta-check wi-hidden" id="wiwcc-linkcheck">
							<span class="wi-woo-cta-cond-title"><?php 
esc_html_e( 'Is this address still working?', 'webinar-ignition' );
?></span>
							<div class="wi-woo-cta-cond-body" id="wiwcc-linkcheck-body"></div>
							<p class="wi-woo-cta-status" id="wiwcc-linkcheck-status"></p>
							<div class="wi-woo-cta-hoster wi-hidden" id="wiwcc-linkcheck-sentence"></div>
							<div class="wi-woo-cta-prefill wi-hidden" id="wiwcc-prefill">
								<span class="wi-woo-cta-cond-title"><?php 
esc_html_e( 'Will the checkout fill in name and e-mail?', 'webinar-ignition' );
?></span>
								<p class="wi-woo-cta-status" id="wiwcc-prefill-note"></p>
								<p class="wi-woo-cta-row">
									<button type="button" class="button" id="wiwcc-prefill-open"><?php 
esc_html_e( 'Show the test in a frame', 'webinar-ignition' );
?></button>
									<a href="#" id="wiwcc-prefill-newtab" target="_blank" rel="noopener noreferrer"><?php 
esc_html_e( 'Open the test address in a new tab', 'webinar-ignition' );
?></a>
								</p>
								<div class="wi-woo-cta-frame wi-hidden" id="wiwcc-prefill-frame-wrap">
									<iframe id="wiwcc-prefill-frame" src="about:blank" title="<?php 
esc_attr_e( 'Checkout with test data — check whether the fields are filled', 'webinar-ignition' );
?>"></iframe>
								</div>
								<div class="wi-woo-cta-tries" id="wiwcc-prefill-tries"></div>
							</div>
							<?php 
/*
 * #salutation (2026-09-30, Tobias): "Wir haben auch salutation … Ziel:
 * intelligentes Mapping. Wenn nicht klar — natürlich kann der Mini-Agent
 * auch Konflikte aufzeigen und der Admin entscheidet."
 *
 * The registration field is FREE TEXT ("Herr", "Herr Dr.", "Divers" …),
 * while the checkout knows exactly two words per order-form language
 * (Digistore24: "Anrede (Herr, Frau)" / "Salutation (Mr, Ms)"). A clear
 * Herr/Frau is translated by itself; anything else is NOT silently
 * dropped — the question above stands here with the host's own value in
 * it, and HIS answer decides. Where the shop documents no salutation at
 * all, this whole block stays hidden (nothing is promised that cannot
 * happen).
 */
?>
							<div class="wi-woo-cta-prefill wi-hidden" id="wiwcc-salutation">
								<span class="wi-woo-cta-cond-title"><?php 
esc_html_e( 'The salutation in the checkout', 'webinar-ignition' );
?></span>
								<p class="wi-woo-cta-status" id="wiwcc-salutation-note"></p>
								<p class="wi-woo-cta-row" id="wiwcc-salutation-choices"></p>
							</div>
						</div>
					</div>

					<!-- Question 2: which product? -->
					<?php 
// #FUND-HANDTEST (2026-09-29): this question starts HIDDEN and opens only once
// question 1 is answered (see refreshSteps()). It used to stand there from the
// start, beside the first question — measured in the hand test (LIVE: the URL
// field + "Which product…"; Demo: "Where do you sell?" + "Which product…"),
// because PHP marked only steps 3/4/5 as wi-hidden and the JS only ever switched
// questions ON. A campaign that already carries products keeps it open (that
// answer WAS given); nothing the host answered is hidden anywhere.
?>
					<div class="wi-woo-cta-step<?php 
echo ( empty( $wi_woo_cta_products ) ? ' wi-hidden' : '' );
?>" id="wiwcc-step-product">
						<span class="wi-woo-cta-q"><?php 
esc_html_e( 'Which product do you want to sell?', 'webinar-ignition' );
?></span>
						<?php 
// #drei-wege: the catalog exists only where the products ARE — on this site. For a
// shop on another site WI cannot search it, so that way asks for the product ID
// (as it always did) — and the id itself is found through a LINK (#2-fundhinweis),
// never through a sentence about post.php?post=296.
?>
						<?php 
if ( $wi_woo_cta_woo_active ) {
    ?>
							<div class="wi-woo-cta-row<?php 
    echo ( 'own' === $wi_woo_cta_route ? '' : ' wi-hidden' );
    ?>" id="wiwcc-catalog-row">
								<input type="text" id="wiwcc-search" placeholder="<?php 
    esc_attr_e( 'Search product name or SKU', 'webinar-ignition' );
    ?>" />
								<button type="button" class="button" id="wiwcc-search-btn"><?php 
    esc_html_e( 'Search', 'webinar-ignition' );
    ?></button>
							</div>
						<?php 
}
?>
						<div class="wi-woo-cta-row">
							<input type="text" id="wiwcc-manual" style="max-width:160px;" placeholder="<?php 
esc_attr_e( 'Product ID', 'webinar-ignition' );
?>" />
							<button type="button" class="button" id="wiwcc-add-manual"><?php 
esc_html_e( 'Add ID', 'webinar-ignition' );
?></button>
							<span class="wi-woo-cta-status" id="wiwcc-product-status"></span>
						</div>
						<?php 
if ( '' !== $wi_woo_cta_product_list_url ) {
    ?>
							<p class="wi-woo-cta-status">
								<a href="<?php 
    echo esc_url( $wi_woo_cta_product_list_url );
    ?>" id="wiwcc-product-list" target="_blank" rel="noopener noreferrer"><?php 
    esc_html_e( 'Open the product list — the product ID stands in the address of the product page', 'webinar-ignition' );
    ?></a>
							</p>
						<?php 
} else {
    ?>
							<?php 
    // Way ③ has no product list on this side: the link appears as soon as a shop address stands there (JS).
    ?>
							<p class="wi-woo-cta-status wi-hidden" id="wiwcc-product-list-row">
								<a href="#" id="wiwcc-product-list" target="_blank" rel="noopener noreferrer"><?php 
    esc_html_e( 'Open the product list — the product ID stands in the address of the product page', 'webinar-ignition' );
    ?></a>
							</p>
						<?php 
}
?>
						<div class="wi-woo-cta-results" id="wiwcc-results"></div>
						<div class="wi-woo-cta-picked" id="wiwcc-picked"></div>
					</div>

					<!-- Question 3: which webinar price? -->
					<div class="wi-woo-cta-step<?php 
echo ( $wi_woo_cta_show_price ? '' : ' wi-hidden' );
?>" id="wiwcc-step-price">
						<span class="wi-woo-cta-q"><?php 
esc_html_e( 'Which price has to hold inside the webinar?', 'webinar-ignition' );
?></span>
						<div class="wi-woo-cta-row">
							<label for="wiwcc-amount"><?php 
esc_html_e( 'Webinar price', 'webinar-ignition' );
?></label>
							<input type="text" id="wiwcc-amount" style="max-width:90px;" value="<?php 
echo ( $wi_woo_cta_has_price ? esc_attr( (string) $wi_woo_cta_amount ) : '' );
?>" placeholder="<?php 
esc_attr_e( 'e.g. 50', 'webinar-ignition' );
?>" />
							<select id="wiwcc-type">
								<option value="percent" <?php 
echo ( !isset( $wi_woo_cta_coupon_cfg['type'] ) || 'fixed' !== $wi_woo_cta_coupon_cfg['type'] ? 'selected="selected"' : '' );
?>><?php 
esc_html_e( 'percent', 'webinar-ignition' );
?></option>
								<option value="fixed" <?php 
echo ( isset( $wi_woo_cta_coupon_cfg['type'] ) && 'fixed' === $wi_woo_cta_coupon_cfg['type'] ? 'selected="selected"' : '' );
?>><?php 
esc_html_e( 'fixed amount', 'webinar-ignition' );
?></option>
							</select>
							<span class="wi-woo-cta-status"><?php 
esc_html_e( 'Leave it empty and the offer still goes out — without a voucher, so no discount applies.', 'webinar-ignition' );
?></span>
						</div>
					</div>

					<!-- Question 4: which voucher code? -->
					<div class="wi-woo-cta-step<?php 
echo ( $wi_woo_cta_show_voucher ? '' : ' wi-hidden' );
?>" id="wiwcc-step-voucher">
						<span class="wi-woo-cta-q"><?php 
esc_html_e( 'Which voucher code should apply?', 'webinar-ignition' );
?></span>
						<div class="wi-woo-cta-row">
							<label for="wiwcc-code"><?php 
esc_html_e( 'Voucher code', 'webinar-ignition' );
?></label>
							<input type="text" id="wiwcc-code" value="<?php 
echo esc_attr( $wi_woo_cta_code );
?>" placeholder="<?php 
esc_attr_e( 'leave empty = created automatically', 'webinar-ignition' );
?>" />
						</div>
						<?php 
// #FUND-KLON: the stored code belongs to ANOTHER webinar (this campaign was
// cloned from it). One sentence, right where the field is, instead of letting
// it look like an empty field that lost something.
if ( $wi_woo_cta_code_other ) {
    ?>
							<span class="wi-woo-cta-status"><?php 
    esc_html_e( 'The code this campaign inherited belongs to another webinar — it is not shown here and will not be used. Leave the field empty: your own code is created when you press the button.', 'webinar-ignition' );
    ?></span>
							<?php 
}
// #FUND1: a code that already lives in the shop as HIS OWN coupon is never
// re-written silently — it would stop working for every other customer of
// his. Without this switch the panel says so and sends the offer out
// without a voucher; the host either picks another code or says yes here.
?>
						<label class="wi-woo-cta-radio" title="<?php 
esc_attr_e( 'Only tick this when the coupon with this code in your shop is meant to become the webinar voucher. Untouched, it stays your own coupon and the offer goes out without a voucher.', 'webinar-ignition' );
?>">
							<input type="checkbox" id="wiwcc-takeover" value="1" />
							<?php 
esc_html_e( 'Use my existing coupon with this code', 'webinar-ignition' );
?>
						</label>
						<div class="wi-woo-cta-sub">
							<label><?php 
esc_html_e( 'Voucher applies', 'webinar-ignition' );
?></label>
							<?php 
$wi_woo_cta_mode = ( isset( $wi_woo_cta_coupon_cfg['mode'] ) ? (string) $wi_woo_cta_coupon_cfg['mode'] : 'all' );
?>
							<label class="wi-woo-cta-radio"><input type="radio" name="wiwcc-mode" value="all" <?php 
echo ( 'per_product' !== $wi_woo_cta_mode ? 'checked="checked"' : '' );
?> /> <?php 
esc_html_e( 'one code for all products', 'webinar-ignition' );
?></label>
							<label class="wi-woo-cta-radio"><input type="radio" name="wiwcc-mode" value="per_product" <?php 
echo ( 'per_product' === $wi_woo_cta_mode ? 'checked="checked"' : '' );
?> /> <?php 
esc_html_e( 'one code per product', 'webinar-ignition' );
?></label>
						</div>
					</div>

					<!-- Question 5: how long does the price hold? -->
					<div class="wi-woo-cta-step<?php 
echo ( $wi_woo_cta_show_window ? '' : ' wi-hidden' );
?>" id="wiwcc-step-window">
						<span class="wi-woo-cta-q"><?php 
esc_html_e( 'How long should the price hold?', 'webinar-ignition' );
?></span>
						<span class="wi-woo-cta-status"><?php 
esc_html_e( 'Leave both empty: the webinar price holds until the end of your webinar.', 'webinar-ignition' );
?></span>
						<div class="wi-woo-cta-row">
							<label for="wiwcc-window-start"><?php 
esc_html_e( 'Valid from', 'webinar-ignition' );
?></label>
							<input type="datetime-local" id="wiwcc-window-start" value="<?php 
echo esc_attr( ( isset( $wi_woo_cta_window_cfg['start'] ) ? str_replace( ' ', 'T', (string) $wi_woo_cta_window_cfg['start'] ) : '' ) );
?>" />
							<label for="wiwcc-window-end"><?php 
esc_html_e( 'Valid until', 'webinar-ignition' );
?></label>
							<input type="datetime-local" id="wiwcc-window-end" value="<?php 
echo esc_attr( ( isset( $wi_woo_cta_window_cfg['end'] ) ? str_replace( ' ', 'T', (string) $wi_woo_cta_window_cfg['end'] ) : '' ) );
?>" />
						</div>
					</div>

					<?php 
// #drei-wege: way ③ carries no voucher (the kernel creates one for WooCommerce
// only), so its price/voucher/window questions are not offered — but the host is
// told WHY instead of wondering where they went.
?>
					<p class="wi-woo-cta-status wi-hidden" id="wiwcc-no-voucher-hint"><?php 
esc_html_e( 'No price and no voucher for an external provider — WebinarIgnition only creates vouchers in a WooCommerce shop. The link goes out as it is.', 'webinar-ignition' );
?></p>

					<!-- Question 6: how much should the offer show? (#K2-offer-card) -->
					<div class="wi-woo-cta-step wi-hidden" id="wiwcc-step-card">
						<span class="wi-woo-cta-q"><?php 
esc_html_e( 'How much should the offer show?', 'webinar-ignition' );
?></span>
						<?php 
// #CTA-bildchen (2026-10-08, Tobias): "das kann man auch irgendwie als kleines
// Bildchen machen." Eine Textwand (drei Zeilen Kleingedrucktes) beantwortet die
// Frage nicht — der Host will SEHEN, was der Teilnehmer sieht. Zwei klickbare
// Karten, gezeichnet mit CSS (keine Bilddateien, keine Ladezeit): links die
// lange Seite, rechts die kurze Karte. Genau die zwei Zustände, die der
// Schalter kennt — die Auswahl ist der Schalter selbst.
?>
						<div class="wi-woo-cta-cards" role="radiogroup" aria-label="<?php 
esc_attr_e( 'How much should the offer show?', 'webinar-ignition' );
?>">
							<label class="wi-woo-cta-card<?php 
echo ( $wi_woo_cta_card_short ? '' : ' is-chosen' );
?>" data-card="full">
								<input type="radio" name="wiwcc-card-mode" value="full" <?php 
echo ( $wi_woo_cta_card_short ? '' : 'checked="checked"' );
?> />
								<span class="wi-woo-cta-card-shot">
									<span class="wi-shot-title"></span>
									<span class="wi-shot-price"></span>
									<span class="wi-shot-line"></span>
									<span class="wi-shot-line"></span>
									<span class="wi-shot-line short"></span>
									<span class="wi-shot-btn"></span>
									<span class="wi-shot-line"></span>
									<span class="wi-shot-line short"></span>
								</span>
								<span class="wi-woo-cta-card-name"><?php 
esc_html_e( 'Everything', 'webinar-ignition' );
?></span>
								<span class="wi-woo-cta-card-note"><?php 
esc_html_e( 'The product page as it is, long description included.', 'webinar-ignition' );
?></span>
							</label>
							<label class="wi-woo-cta-card<?php 
echo ( $wi_woo_cta_card_short ? ' is-chosen' : '' );
?>" data-card="short">
								<input type="radio" name="wiwcc-card-mode" value="short" <?php 
echo ( $wi_woo_cta_card_short ? 'checked="checked"' : '' );
?> />
								<span class="wi-woo-cta-card-shot">
									<span class="wi-shot-title"></span>
									<span class="wi-shot-price"></span>
									<span class="wi-shot-line"></span>
									<span class="wi-shot-line short"></span>
									<span class="wi-shot-btn"></span>
								</span>
								<span class="wi-woo-cta-card-name"><?php 
esc_html_e( 'Compact', 'webinar-ignition' );
?></span>
								<span class="wi-woo-cta-card-note"><?php 
esc_html_e( 'Picture, short text and price — the offer fits in one picture.', 'webinar-ignition' );
?></span>
							</label>
						</div>
						<label class="wi-woo-cta-radio wi-hidden" aria-hidden="true" style="display:none;">
							<input type="checkbox" id="wiwcc-card-short" value="1" <?php 
echo ( $wi_woo_cta_card_short ? 'checked="checked"' : '' );
?> />
						</label>
					</div>

					<!-- Question 6b: should the buy button stay pinned under the offer? (#CTA-zwei Teil 2) -->
					<div class="wi-woo-cta-step wi-hidden" id="wiwcc-step-sticky">
						<?php 
// #CTA-bildchen (2026-10-08, Tobias): "keep the checkout button visible auch als
// kleines Bildchen." Zwei Karten: links der Knopf unter dem Angebot (wie immer),
// rechts der Knopf, der beim Scrollen unten stehen bleibt.
?>
						<span class="wi-woo-cta-q"><?php 
esc_html_e( 'Should the checkout button stay visible?', 'webinar-ignition' );
?></span>
						<div class="wi-woo-cta-cards" role="radiogroup" aria-label="<?php 
esc_attr_e( 'Should the checkout button stay visible?', 'webinar-ignition' );
?>">
							<label class="wi-woo-cta-card<?php 
echo ( $wi_woo_cta_sticky ? '' : ' is-chosen' );
?>" data-card="nosticky">
								<input type="radio" name="wiwcc-sticky-mode" value="0" <?php 
echo ( $wi_woo_cta_sticky ? '' : 'checked="checked"' );
?> />
								<span class="wi-woo-cta-card-shot">
									<span class="wi-shot-line"></span>
									<span class="wi-shot-line short"></span>
									<span class="wi-shot-btn"></span>
									<span class="wi-shot-line dim"></span>
									<span class="wi-shot-line dim short"></span>
								</span>
								<span class="wi-woo-cta-card-name"><?php 
esc_html_e( 'Below the offer', 'webinar-ignition' );
?></span>
								<span class="wi-woo-cta-card-note"><?php 
esc_html_e( 'The button sits under the offer, as it always did.', 'webinar-ignition' );
?></span>
							</label>
							<label class="wi-woo-cta-card<?php 
echo ( $wi_woo_cta_sticky ? ' is-chosen' : '' );
?>" data-card="sticky">
								<input type="radio" name="wiwcc-sticky-mode" value="1" <?php 
echo ( $wi_woo_cta_sticky ? 'checked="checked"' : '' );
?> />
								<span class="wi-woo-cta-card-shot">
									<span class="wi-shot-line"></span>
									<span class="wi-shot-line dim short"></span>
									<span class="wi-shot-line dim"></span>
									<span class="wi-shot-btn pinned"></span>
								</span>
								<span class="wi-woo-cta-card-name"><?php 
esc_html_e( 'Stays in view', 'webinar-ignition' );
?></span>
								<span class="wi-woo-cta-card-note"><?php 
esc_html_e( 'Stays at the bottom of the screen while the participant scrolls.', 'webinar-ignition' );
?></span>
							</label>
						</div>
						<label class="wi-woo-cta-radio wi-hidden" aria-hidden="true" style="display:none;">
							<input type="checkbox" id="wiwcc-sticky" value="1" <?php 
echo ( $wi_woo_cta_sticky ? 'checked="checked"' : '' );
?> />
						</label>
					</div>

					<!-- Question 6c-notes: the two note boxes in the checkout on the SAME page (#einspaltig-notizen) -->
					<div class="wi-woo-cta-step wi-hidden" id="wiwcc-step-notes">
						<label class="wi-woo-cta-radio" title="<?php 
esc_attr_e( 'Ticked: the checkout in the room shows a "Bestellhinweise" box. Unticked (recommended): no note box at all — in the narrow sidebar two text areas cost more room than they earn.', 'webinar-ignition' );
?>">
							<input type="checkbox" id="wiwcc-same-page-notes" value="1" <?php 
echo ( $wi_woo_cta_same_page_notes ? 'checked="checked"' : '' );
?> />
							<?php 
esc_html_e( 'Show a note box in the checkout that stands on the same page', 'webinar-ignition' );
?>
						</label>
						<span class="wi-woo-cta-status"><?php 
esc_html_e( 'This only concerns the checkout inside your webinar room — your normal shop checkout keeps its note box either way. In the narrow sidebar on a phone the note box is the most expensive thing on the form, so it is left out by default.', 'webinar-ignition' );
?></span>
					</div>

					<!-- Question 6d: the ladder (#eins-nach-dem-anderen) -->
					<div class="wi-woo-cta-step wi-hidden" id="wiwcc-step-ladder">
						<span class="wi-woo-cta-q"><?php 
esc_html_e( 'Should the participant see all stages at once?', 'webinar-ignition' );
?></span>
						<div class="wi-woo-cta-cards" role="radiogroup" aria-label="<?php 
esc_attr_e( 'Should the participant see all stages at once?', 'webinar-ignition' );
?>">
							<label class="wi-woo-cta-card<?php 
echo ( $wi_woo_cta_ladder ? '' : ' is-chosen' );
?>" data-card="single">
								<input type="radio" name="wiwcc-ladder-mode" value="0" <?php 
echo ( $wi_woo_cta_ladder ? '' : 'checked="checked"' );
?> />
								<span class="wi-woo-cta-card-shot">
									<span class="wi-shot-line"></span>
									<span class="wi-shot-btn"></span>
								</span>
								<span class="wi-woo-cta-card-name"><?php 
esc_html_e( 'One after another', 'webinar-ignition' );
?></span>
								<span class="wi-woo-cta-card-note"><?php 
esc_html_e( 'Recommended. You show one product, the participant takes it, then you show the next. He never sees where the price is going — that is what keeps him in.', 'webinar-ignition' );
?></span>
							</label>
							<label class="wi-woo-cta-card<?php 
echo ( $wi_woo_cta_ladder ? ' is-chosen' : '' );
?>" data-card="ladder">
								<input type="radio" name="wiwcc-ladder-mode" value="1" <?php 
echo ( $wi_woo_cta_ladder ? 'checked="checked"' : '' );
?> />
								<span class="wi-woo-cta-card-shot">
									<span class="wi-shot-line"></span>
									<span class="wi-shot-line"></span>
									<span class="wi-shot-line dim"></span>
									<span class="wi-shot-btn pinned"></span>
								</span>
								<span class="wi-woo-cta-card-name"><?php 
esc_html_e( 'All stages at once (ladder)', 'webinar-ignition' );
?></span>
								<span class="wi-woo-cta-card-note"><?php 
esc_html_e( 'The participant sees every stage side by side and picks for himself. Fits a shop where he chooses anyway — t-shirts, colours, sizes.', 'webinar-ignition' );
?></span>
							</label>
						</div>
					</div>

					<!-- Question 6c: should the buyer's e-mail stay the one from the registration? (#email-readonly) -->
					<div class="wi-woo-cta-step wi-hidden" id="wiwcc-step-email-readonly">
						<label class="wi-woo-cta-radio" title="<?php 
esc_attr_e( 'Ticked: the checkout shows the e-mail from the registration and does not let it be changed. One address for the whole funnel — the participant and the buyer are provably the same person, and the purchase can be matched to the registration automatically. Unticked, the buyer may enter another address.', 'webinar-ignition' );
?>">
							<input type="checkbox" id="wiwcc-email-readonly" value="1" <?php 
echo ( $wi_woo_cta_email_readonly ? 'checked="checked"' : '' );
?> />
							<?php 
esc_html_e( 'Keep the buyer\'s e-mail fixed to the registration (recommended)', 'webinar-ignition' );
?>
						</label>
						<span class="wi-woo-cta-status"><?php 
esc_html_e( 'One e-mail for the whole funnel: the address the participant registered with is the address the purchase runs under. That is what makes the buyer and the participant the same person — and it is what lets the voucher, the confirmation and your follow-up find the right person without guesswork. Untick it only when your checkout genuinely needs a different billing address.', 'webinar-ignition' );
?></span>
					</div>

					<?php 
// #link-check: the list of checked domains (Tobias: "Ergebnis in eine Liste
// schreiben — je Domain, mit Zeitstempel und Ergebnis."). Rendered by the one JS
// implementation (renderCheckList), fed with the rows PHP already has.
?>
					<div class="wi-woo-cta-checks wi-hidden" id="wiwcc-check-list-wrap">
						<span class="wi-woo-cta-cond-title"><?php 
esc_html_e( 'Checked addresses — one line per domain', 'webinar-ignition' );
?></span>
						<table class="wi-woo-cta-checks-table">
							<tbody id="wiwcc-check-list"></tbody>
						</table>
					</div>

					<?php 
// #CTA-neu-entscheidet-der-host (2026-10-07, Tobias): "Jedes Mal wieder. Machte
// irgendein CTA auf und möchte den ersetzen … Aber es sollte einfach am Ende einen
// NEUEN CTA anlegen." Der Klick legt deshalb IMMER einen neuen CTA an — ein früherer
// WI-CTA wird nicht mehr stillschweigend in place aktualisiert. Wer bewusst SEINEN
// bestehenden CTA fortschreiben will, sagt das hier: das Häkchen ist die einzige Tür
// zur In-place-Aktualisierung. Standard ist aus (neuer CTA).
?>
					<div class="wi-woo-cta-actions">
						<button type="button" class="button button-primary" id="wiwcc-build" style="background:#6bba40;border-color:#5aa334;"><?php 
echo wi_fa3_icon( 'tags' );
?> <span><?php 
esc_html_e( 'Put the offer in the room', 'webinar-ignition' );
?></span></button>
						<span class="wi-woo-cta-status" id="wiwcc-build-status"></span>
					</div>
					<p class="wi-woo-cta-status">
						<label class="wi-woo-cta-radio" title="<?php 
esc_attr_e( 'Ticked: the offer is written into the CTA this payment method already sits in, instead of adding a new one. Unticked (default): a NEW CTA is added and every CTA you already have stays exactly as it is.', 'webinar-ignition' );
?>">
							<input type="checkbox" id="wiwcc-update-current" value="1" />
							<?php 
esc_html_e( 'Update current CTA instead of adding a new one', 'webinar-ignition' );
?>
						</label>
					</p>
					<?php 
/*
 * #CTA-frage (Tobias 2026-10-14, wörtlich): "dann muss es fragen welchen
 * überschreiben und bei nicht angehakt einen neuen CTA anlegen."
 *
 * Das Häkchen oben ist die Tür zur In-place-Aktualisierung — aber es nannte
 * bisher NICHT, welchen CTA. Diese Liste fragt es, bevor der Lauf startet:
 * eine Zeile je Platz, der wirklich Inhalt trägt (Slot-Nummer · Tab-Name ·
 * sichtbarer Anfang des Inhalts · Zustand), mit der ehrlichen Herkunft
 * daneben — auch für einen ALTEN WI-Block ohne unsere Klasse, der heute als
 * der des Hosts gilt. Ohne Auswahl läuft NICHTS (kein stiller Fallback).
 *
 * Die Zeilen kommen vom Server (WI_Capability_Kernel::commerce_cta_choices(),
 * per admin-ajax, derselbe Guard wie der Bau) — NIE aus dem DOM: nur so kann
 * die Liste nicht behaupten, was der Writer nicht annähme. Doppelte Angebote
 * (zwei Slots, derselbe sichtbare Text, beide an) werden BENANNT, nicht
 * abgeschaltet (Grundregel 6).
 */
?>
					<div class="wi-woo-cta-picker wi-hidden" id="wiwcc-slot-picker">
						<span class="wi-woo-cta-picker-q"><?php 
esc_html_e( 'Which CTA should be overwritten?', 'webinar-ignition' );
?></span>
						<div class="wi-woo-cta-picker-rows" id="wiwcc-slot-rows"></div>
						<p class="wi-woo-cta-picker-loading" id="wiwcc-slot-loading"><?php 
esc_html_e( 'Reading the CTAs of this webinar…', 'webinar-ignition' );
?></p>
						<p class="wi-woo-cta-picker-empty wi-hidden" id="wiwcc-slot-empty"></p>
						<p class="wi-woo-cta-picker-note" id="wiwcc-slot-note"></p>
						<p class="wi-woo-cta-picker-dupes wi-hidden" id="wiwcc-slot-dupes"></p>
						<p class="wi-woo-cta-picker-result" id="wiwcc-slot-result"></p>
					</div>
					<p class="wi-woo-cta-status wi-hidden" id="wiwcc-replace-row">
						<span id="wiwcc-replace-text"></span>
						<button type="button" class="button" id="wiwcc-replace"><?php 
esc_html_e( 'Replace the visible offer', 'webinar-ignition' );
?></button>
					</p>
					<?php 
// #woo-cta-gefuehrt (E, Tobias): "Statt 'The offer is saved. Reload to see it in the
// CTA list below.' das neue CTA unten sichtbar machen und aufklappen." The JS puts the
// offer into the CTA list below itself and opens it. This row is only the honest
// fallback for the case where that could not happen (no CTA list on the page) — it
// never reads like a required step after a run that already showed the offer.
?>
					<p class="wi-woo-cta-status wi-hidden" id="wiwcc-reload-row">
						<?php 
esc_html_e( 'The offer is saved. This page could not put it into the CTA list below by itself.', 'webinar-ignition' );
?>
						<a href="#" id="wiwcc-reload"><?php 
esc_html_e( 'Reload the console', 'webinar-ignition' );
?></a>
					</p>
					<div class="wi-woo-cta-preview wi-hidden" id="wiwcc-preview"></div>
				</div>
			</details>

			<style>
				/* Tobias 2026-10-08: Der Block sass als weisser Kasten im cremigen Umfeld.
				 * Jetzt Marken-Creme mit Flammen-Rand, Innenabstand rundum (auch unten —
				 * vorher klebte der Inhalt am unteren Rand). */
				.wi-woo-cta{background:#fdfbf6;border:1px solid rgba(230,79,29,.16);border-radius:8px;padding:12px 16px;margin:0 0 18px;}
				.wi-woo-cta-summary{cursor:pointer;list-style:none;outline:none;}
				.wi-woo-cta-summary::-webkit-details-marker{display:none;}
				.wi-woo-cta-summary::before{content:"\25B8";display:inline-block;width:14px;color:#e64f1d;}
				.wi-woo-cta[open]>.wi-woo-cta-summary::before{content:"\25BE";}
				/* Titel klein und in Markenfarbe statt grau-gleich-gross. */
				.wi-woo-cta h4.wi-woo-cta-title{display:inline;margin:0;font-size:12px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#6b5c50;}
				.wi-woo-cta-agent{display:block;margin:2px 0 0 14px;font-weight:600;color:#3c2f26;text-decoration:none;}
				.wi-woo-cta-agent:hover{color:#e64f1d;text-decoration:underline;}
				/* Body bekommt Luft auf allen Seiten — vorher 6px 0 2px 14px. */
				.wi-woo-cta-body{padding:10px 0 4px 14px;}
				.wi-woo-cta-hint{margin:0 0 12px;color:#6b5c50;}
				/* #CTA-zwei Teil 4: the one checkout state line + the three-step guide beside it.
				   Same house palette as the conditioning block (green #00844a, red #b32d2e). */
				.wi-woo-cta-state{display:flex;gap:8px;align-items:baseline;margin:0 0 10px;padding:8px 10px;background:#f9f6ee;border:1px solid rgba(230,79,29,.16);border-radius:6px;max-width:720px;}
				.wi-woo-cta-state-dot{flex:0 0 auto;display:inline-block;width:8px;height:8px;border-radius:50%;background:#c3c4c7;transform:translateY(-1px);}
				.wi-woo-cta-state.is-good .wi-woo-cta-state-dot{background:#00844a;}
				.wi-woo-cta-state.is-bad .wi-woo-cta-state-dot{background:#b32d2e;}
				.wi-woo-cta-state.is-good .wi-woo-cta-state-text{color:#00844a;font-weight:600;}
				.wi-woo-cta-state.is-bad .wi-woo-cta-state-text{color:#b32d2e;font-weight:600;}
				.wi-woo-cta-guide{margin:0 0 14px;max-width:720px;}
				.wi-woo-cta-guide>summary{cursor:pointer;color:#50575e;font-size:12px;}
				.wi-woo-cta-guide-steps{margin:8px 0 0;padding:0 0 0 22px;color:#50575e;font-size:12px;}
				.wi-woo-cta-guide-steps li{margin:0 0 4px;}
				/* #CTA-drei-schritte (2026-10-08): die drei Schritte stehen offen, nummeriert, mit
				   einer an/aus-Pille pro Schritt — der Host sieht sofort, welcher für ihn gilt. */
				.wi-woo-cta-guide-title{display:block;font-weight:600;font-size:12px;color:#1d2327;margin:0 0 6px;}
				.wi-woo-cta-guide-steps{list-style:none;padding:0;margin:0;}
				.wi-woo-cta-guide-steps li{display:flex;align-items:flex-start;gap:8px;padding:8px 10px;margin:0 0 6px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:4px;font-size:12px;color:#50575e;line-height:1.45;}
				.wi-woo-cta-guide-steps li.is-active{background:#f0f9eb;border-color:#6bba40;}
				.wi-woo-cta-guide-steps li.is-active .wi-woo-cta-guide-text{color:#1d2327;font-weight:600;}
				.wi-woo-cta-guide-num{flex:0 0 auto;display:inline-flex;align-items:center;justify-content:center;width:18px;height:18px;border-radius:50%;background:#8c8f94;color:#fff;font-size:11px;font-weight:600;}
				.wi-woo-cta-guide-steps li.is-active .wi-woo-cta-guide-num{background:#6bba40;}
				.wi-woo-cta-guide-pill{flex:0 0 auto;display:inline-block;padding:1px 7px;border-radius:9px;font-size:10px;font-weight:600;text-transform:uppercase;letter-spacing:.02em;}
				.wi-woo-cta-guide-pill.is-on{background:#6bba40;color:#fff;}
				.wi-woo-cta-guide-pill.is-off{background:#e2e4e7;color:#646970;}
				.wi-woo-cta-guide-text{flex:1 1 auto;}
				.wi-woo-cta-guide-steps li.is-active{color:#1d2327;font-weight:600;}
				.wi-woo-cta-step{margin:0 0 16px;padding:0 0 14px;border-bottom:1px solid #f0f0f1;}
				.wi-woo-cta-step:last-of-type{border-bottom:0;}
				.wi-woo-cta-q{display:block;font-weight:600;margin-bottom:6px;}
				.wi-woo-cta-row{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:6px;}
				.wi-woo-cta-row label{font-weight:600;}
				.wi-woo-cta-shopurl{margin-top:8px;}
				.wi-woo-cta-shopurl label{display:block;font-weight:600;margin-bottom:4px;}
				.wi-woo-cta-shopurl input{width:100%;max-width:420px;}
				/* #drei-wege (B): the conditioning block under the three ways — green/red states,
				   the same house palette the dashboard uses (green #00844a, red #b32d2e). */
				.wi-woo-cta-cond{margin-top:10px;background:#f9f6ee;border:1px solid rgba(230,79,29,.16);border-radius:6px;padding:8px 10px;max-width:640px;}
				.wi-woo-cta-cond-title{display:block;font-weight:600;margin-bottom:6px;}
				.wi-woo-cta-cond-row{display:flex;gap:8px;align-items:baseline;margin:0 0 4px;}
				.wi-woo-cta-cond-row:last-child{margin-bottom:0;}
				.wi-woo-cta-cond-label{flex:0 0 110px;color:#50575e;}
				.wi-woo-cta-cond-text{flex:1 1 auto;}
				.wi-woo-cta-cond-row.is-good .wi-woo-cta-cond-text{color:#00844a;font-weight:600;}
				.wi-woo-cta-cond-row.is-bad .wi-woo-cta-cond-text{color:#b32d2e;font-weight:600;}
				.wi-woo-cta-cond-row.is-info .wi-woo-cta-cond-text{color:#50575e;}
				.wi-woo-cta-cond-dot{display:inline-block;width:8px;height:8px;border-radius:50%;margin-right:6px;background:#c3c4c7;}
				.wi-woo-cta-cond-row.is-good .wi-woo-cta-cond-dot{background:#00844a;}
				.wi-woo-cta-cond-row.is-bad .wi-woo-cta-cond-dot{background:#b32d2e;}
				.wi-woo-cta-radio{font-weight:400 !important;display:inline-block;margin-right:10px;}
				.wi-woo-cta-sub{margin-top:8px;}
				/* #link-check (2026-09-29): the address check, the one sentence for the host, the
				   prefill preview frame and the list of checked domains. Same palette as above. */
				.wi-woo-cta-check{margin-top:10px;background:#f9f6ee;border:1px solid rgba(230,79,29,.16);border-radius:6px;padding:8px 10px;max-width:720px;}
				.wi-woo-cta-hoster{margin:6px 0 0;padding:8px 10px;border-left:3px solid #b32d2e;background:#fcf0f0;color:#1d2327;font-size:13px;}
				.wi-woo-cta-prefill{margin-top:10px;padding-top:8px;border-top:1px solid #dcdcde;}
				.wi-woo-cta-frame{margin:8px 0;border:1px solid #dcdcde;background:#fff;}
				.wi-woo-cta-frame iframe{display:block;width:100%;height:420px;border:0;}
				.wi-woo-cta-tries{margin-top:4px;font-size:12px;line-height:1.9;word-break:break-all;}
				.wi-woo-cta-checks{margin:14px 0 4px;}
				.wi-woo-cta-checks-table{width:100%;max-width:720px;border-collapse:collapse;font-size:12px;}
				.wi-woo-cta-checks-table td{padding:4px 8px;border-bottom:1px solid #f0f0f1;vertical-align:top;}
				.wi-woo-cta-checks-table td.is-good{color:#00844a;font-weight:600;}
				.wi-woo-cta-checks-table td.is-bad{color:#b32d2e;font-weight:600;}
				.wi-woo-cta-checks-table td.is-info{color:#50575e;}
				.wi-woo-cta-sub label{font-weight:600;}
				.wi-woo-cta-results{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:8px;}
				.wi-woo-cta-results button{font-size:12px;}
				.wi-woo-cta-picked{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:6px;}
				.wi-woo-cta-chip{display:inline-flex;align-items:center;gap:6px;background:#f0f6fc;border:1px solid #c3d9ef;border-radius:14px;padding:3px 10px;font-size:12px;}
				.wi-woo-cta-chip button{border:0;background:none;cursor:pointer;font-size:12px;padding:0 2px;color:#1d2327;}
				.wi-woo-cta-actions{display:flex;align-items:center;gap:10px;margin-top:8px;}
				.wi-woo-cta-status{color:#50575e;font-size:12px;}
				.wi-woo-cta-preview{margin-top:10px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:4px;padding:8px;word-break:break-all;font-family:Menlo,Consolas,monospace;font-size:12px;}
				/* #CTA-bildchen (2026-10-08, Tobias): zwei klickbare Karten statt Kleingedrucktem.
				   Rein mit CSS gezeichnet (keine Bilddateien) — der Host sieht die zwei Zustände. */
				.wi-woo-cta-cards{display:flex;gap:12px;margin:8px 0 4px;flex-wrap:wrap;}
				.wi-woo-cta-card{display:block;width:150px;border:1px solid #dcdcde;border-radius:6px;padding:8px;background:#fff;cursor:pointer;transition:border-color .12s,box-shadow .12s;}
				.wi-woo-cta-card:hover{border-color:#8c8f94;}
				.wi-woo-cta-card.is-chosen{border-color:#6bba40;box-shadow:0 0 0 1px #6bba40;}
				.wi-woo-cta-card input{position:absolute;opacity:0;width:0;height:0;}
				.wi-woo-cta-card-shot{display:block;height:86px;background:#f6f7f7;border:1px solid #eceff1;border-radius:4px;padding:6px;box-sizing:border-box;overflow:hidden;}
				.wi-shot-title{display:block;height:6px;width:70%;background:#c3c4c7;border-radius:2px;margin-bottom:6px;}
				.wi-shot-price{display:block;height:10px;width:38%;background:#6bba40;border-radius:2px;margin-bottom:6px;}
				.wi-shot-line{display:block;height:5px;background:#dcdcde;border-radius:2px;margin-bottom:4px;}
				.wi-shot-line.short{width:60%;}
				.wi-shot-line.dim{opacity:.45;}
				.wi-shot-btn{display:block;height:12px;width:74%;background:#6bba40;border-radius:3px;margin:6px 0;}
				.wi-shot-btn.pinned{position:relative;margin-top:18px;box-shadow:0 -8px 0 -4px #fff;}
				.wi-woo-cta-card-name{display:block;font-weight:600;font-size:12px;margin-top:6px;color:#1d2327;}
				.wi-woo-cta-card-note{display:block;font-size:11px;color:#50575e;line-height:1.35;margin-top:2px;}
				/* #CTA-frage (Tobias 2026-10-14): die Auswahlliste "welchen CTA überschreiben?".
				   Eine Zeile je Platz, klickbar als Ganzes — Slot-Nummer, Tab-Name, der sichtbare
				   Anfang des Inhalts und der Zustand; die Herkunft steht klein darunter. */
				.wi-woo-cta-picker{margin:10px 0 4px;padding:10px 12px;background:#f9f6ee;border:1px solid rgba(230,79,29,.16);border-radius:6px;max-width:760px;}
				.wi-woo-cta-picker-q{display:block;font-weight:600;font-size:13px;color:#1d2327;margin:0 0 8px;}
				.wi-woo-cta-picker-rows{display:flex;flex-direction:column;gap:6px;}
				.wi-woo-cta-slot{display:flex;gap:8px;align-items:flex-start;padding:8px 10px;background:#fff;border:1px solid #dcdcde;border-radius:4px;cursor:pointer;}
				.wi-woo-cta-slot:hover{border-color:#8c8f94;}
				.wi-woo-cta-slot.is-chosen{border-color:#6bba40;box-shadow:0 0 0 1px #6bba40;}
				.wi-woo-cta-slot input{margin:2px 0 0;}
				.wi-woo-cta-slot-body{flex:1 1 auto;min-width:0;}
				.wi-woo-cta-slot-head{display:block;font-size:13px;color:#1d2327;}
				.wi-woo-cta-slot-num{font-weight:700;}
				.wi-woo-cta-slot-tab{color:#6b5c50;}
				.wi-woo-cta-slot-state{color:#50575e;}
				.wi-woo-cta-slot-excerpt{display:block;font-size:12px;color:#3c2f26;margin-top:2px;overflow-wrap:anywhere;}
				.wi-woo-cta-slot-origin{display:block;font-size:11px;color:#6b5c50;margin-top:2px;}
				.wi-woo-cta-slot.is-ours .wi-woo-cta-slot-origin{color:#00844a;}
				.wi-woo-cta-picker-loading,.wi-woo-cta-picker-note{font-size:12px;color:#6b5c50;margin:8px 0 0;}
				.wi-woo-cta-picker-empty{font-size:12px;color:#b32d2e;margin:8px 0 0;}
				.wi-woo-cta-picker-dupes{font-size:12px;color:#b32d2e;margin:8px 0 0;padding:6px 8px;background:#fcf0f0;border-left:3px solid #b32d2e;}
				.wi-woo-cta-picker-result{font-size:12px;font-weight:600;color:#00844a;margin:8px 0 0;}
				.wi-woo-cta-picker-result.is-bad{color:#b32d2e;}
				.wi-hidden{display:none;}
			</style>
			<script>
			( function () {
				var panel = document.getElementById( 'wi-woo-cta-panel' );
				if ( ! panel || ! window.jQuery ) { return; }
				var $ = window.jQuery;
				var ajaxUrl = panel.getAttribute( 'data-ajax-url' );
				var nonce   = panel.getAttribute( 'data-nonce' );
				var campaign = panel.getAttribute( 'data-campaign' );
				var wooActive = '1' === panel.getAttribute( 'data-woo-active' );
				// Selected products, in the host's order — the first one takes the first CTA slot.
				var picked = <?php 
echo wp_json_encode( $wi_woo_cta_products );
?>;
				// #link-check: the checked domains from the last session — one row per DOMAIN with its
				// last result and timestamp, rendered by renderCheckList() below.
				var wiCtaLinkCheckedList = <?php 
echo wp_json_encode( $wi_woo_cta_checked_list );
?>;
				var labels = {};
				// The voucher question counts as ANSWERED once the host touched it (typed a code,
				// ticked the takeover, picked a mode). That is what opens the LAST question, the
				// optional price window — see refreshSteps().
				var voucherTouched = false;
				// #FUND-HANDTEST (2026-09-29): the FIRST question ("my shop or another shop?") counts
				// as answered once the host touched it — otherwise question 2 would stand there
				// beside it from the start. A radio that is pre-selected by the stored preset still
				// needs his click: a default is not an answer he gave.
				// #drei-wege (2026-09-29): the same rule now applies to the WAY (own/other/external).
				var routeTouched = false;
				// #waehrung-konsole (2026-09-30, Tobias): the currency the campaign REALLY carries —
				// exactly the value this field was rendered with. Every save compares against it and
				// afterwards holds the SERVER's answer, never what the browser hoped it wrote.
				var currencySaved = <?php 
echo wp_json_encode( $wi_woo_cta_currency );
?>;

				function status( id, text ) { var el = document.getElementById( id ); if ( el ) { el.textContent = text; } }
				function show( id, on ) { var el = document.getElementById( id ); if ( el ) { el.classList.toggle( 'wi-hidden', ! on ); } }
				function idsFrom( raw ) {
					return String( raw || '' ).split( /[^0-9]+/ ).map( function ( s ) { return parseInt( s, 10 ); } )
						.filter( function ( n ) { return n > 0; } );
				}

				// ── "Run this in the agent": the link itself is built by wi_agent_ask_link() and the
				// console prints the ask-bootstrap (inc/lp/console/dash.php → wi_agent_ask_bootstrap()),
				// which opens the Mini and fills the instruction. That script drives the same DOM the
				// Mini exposes (#wi-fea-fab / #wi-fea-panel / #wi-fea-input) and never sends
				// anything. This is only the safety net for a page where that bootstrap is missing:
				// do exactly the same thing, so the click can never end in a silent nothing.
				document.addEventListener( 'click', function ( ev ) {
					if ( 'function' === typeof window.wiFeaAsk ) { return; } // the console's own bootstrap has it
					var a = ev.target && ev.target.closest ? ev.target.closest( 'a[data-wi-ask]' ) : null;
					if ( ! a || ! panel.contains( a ) ) { return; }
					var prompt = a.getAttribute( 'data-wi-ask' ) || '';
					var input  = document.getElementById( 'wi-fea-input' );
					if ( '' === prompt || ! input ) { return; } // no Mini on this screen → the href does its job
					ev.preventDefault();
					ev.stopPropagation(); // the link sits in the <summary>: keep the accordion as it is
					var miniPanel = document.getElementById( 'wi-fea-panel' );
					var fab       = document.getElementById( 'wi-fea-fab' );
					if ( miniPanel && miniPanel.hidden && fab ) { fab.click(); }
					try {
						input.value = prompt;
						input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
						input.focus();
					} catch ( e ) { /* ignore */ }
				} );

				// ── Question 1: WHERE does the checkout live? (#drei-wege: own | other | external)
				// The URL is only asked for a shop WI cannot know — another site's shop or an
				// external provider. This site's own WooCommerce checkout needs no field.
				function routeMode() {
					var r = document.querySelector( 'input[name="wiwcc-route"]:checked' );
					return r ? r.value : 'other'; // no WooCommerce here → the own shop is not offered at all
				}
				function shopUrl() { var el = document.getElementById( 'wiwcc-shop-url' ); return el ? ( el.value || '' ) : ''; }
				function shopNeedsUrl() { return 'own' !== routeMode(); }
				// The shop's product list — the LINK instead of the sentence about post.php?post=296.
				// For this site's own shop WI knows the address (PHP hands it over); for a foreign shop
				// it is derived from the address the host typed, because that is where the id stands.
				function productListUrl() {
					var mode = routeMode();
					if ( 'own' === mode ) { return panel.getAttribute( 'data-local-list-url' ) || ''; }
					if ( 'other' !== mode ) { return ''; }
					var raw = String( shopUrl() || '' ).trim();
					if ( ! raw ) { return ''; }
					if ( ! /^[a-z][a-z0-9+.\-]*:\/\//i.test( raw ) ) {
						if ( raw.indexOf( '.' ) === -1 ) { return ''; }
						raw = 'https://' + raw.replace( /^\/+/, '' );
					}
					var a = document.createElement( 'a' );
					a.href = raw;
					if ( ! a.host ) { return ''; }
					var origin = a.protocol + '//' + a.host;
					return origin + '/wp-admin/edit.php?post_type=product';
				}
				function refreshShop() {
					var mode = routeMode();
					// #urabfrage (2026-10-17): die Adresse bleibt IMMER sichtbar — sie ist Frage 1.
					// Vorher verschwand sie bei „diese Seite", und dann konnte WI gar nichts erkennen;
					// der Host sah nur einen Radioknopf und musste selbst wissen, was er ist.
					show( 'wiwcc-shopurl-wrap', true );
					// #affiliate (2026-09-29): the ID only has a place on the EXTERNAL way — that is
					// the one route whose provider documents such a parameter (see the provider
					// table's 'affiliate' entries). Way ①/② (a WooCommerce shop, here or elsewhere)
					// gets nothing appended, so no field is offered there.
					show( 'wiwcc-affiliate-wrap', 'external' === mode );
					// The same field answers two different questions, so its words follow the way.
					var label = document.getElementById( 'wiwcc-shop-url-label' );
					if ( label ) {
						label.textContent = label.getAttribute( ( 'external' === mode ) ? 'data-label-external' : 'data-label-other' ) || label.textContent;
					}
					var hint = document.getElementById( 'wiwcc-shop-url-hint' );
					if ( hint ) {
						hint.textContent = hint.getAttribute( ( 'external' === mode ) ? 'data-hint-external' : 'data-hint-other' ) || hint.textContent;
					}
					// Way ② has no catalog here: the search row belongs to the own shop alone, and the
					// results of a search in THIS site's catalog have nothing to do with a shop on
					// another site — they are cleared instead of leaving shelves from another store.
					show( 'wiwcc-catalog-row', 'own' === mode );
					if ( 'own' !== mode ) {
						var results = document.getElementById( 'wiwcc-results' );
						if ( results ) { results.innerHTML = ''; }
						status( 'wiwcc-product-status', '' );
					}
					// The product list link: hidden where there is nothing to link to (way ③), or
					// until an address stands there.
					var listUrl = productListUrl();
					var listRow = document.getElementById( 'wiwcc-product-list' );
					var listWrap = listRow ? listRow.parentNode : null;
					if ( listRow ) {
						if ( listUrl ) { listRow.setAttribute( 'href', listUrl ); }
						else { listRow.removeAttribute( 'href' ); }
					}
					if ( listWrap ) { listWrap.classList.toggle( 'wi-hidden', ! listUrl ); }
				}
				// #FUND-HANDTEST (2026-09-29): is question 1 answered? Where the address is asked it is
				// the answer itself; for this site's own shop it is the host's choice.
				function shopAnswered() {
					// #urabfrage (2026-10-17): steht eine Adresse da, ist Frage 1 beantwortet — in
					// jedem Weg. Sonst wartete die Kette bei „diese Seite" auf einen Klick, obwohl WI
					// die Antwort längst aus der Adresse gelesen hat.
					if ( '' !== String( shopUrl() || '' ).replace( /\s/g, '' ) ) { return true; }
					return routeTouched;
				}
				// 'click' beside 'change': a radio the preset pre-selected does not fire 'change'
				// when the host clicks his own answer — his click still counts as the answer.
				$( 'input[name="wiwcc-route"]' ).on( 'change click', function () { routeTouched = true; routeChanged(); } );
				// The address field: the analysis follows while the host types (debounced) and once
				// more when he leaves the field; the step logic reacts at once.
				$( '#wiwcc-shop-url' ).on( 'input', function () { refreshShop(); refreshSteps(); analyzeSoon(); } );
				$( '#wiwcc-shop-url' ).on( 'change blur', function () { refreshShop(); refreshSteps(); analyzeNow(); } );

				// ── #waehrung-konsole (2026-09-30, Tobias): "nur Premium-Code hat Paid Webinars und
				// damit das Waehrungssymbol." Die Waehrung gehoert der KAMPAGNE, nicht dem Angebot:
				// sie wird beim Verlassen des Feldes sofort gespeichert, damit auch ein Host ohne
				// Angebot sie setzen kann — seine Stripe-Kasse und die Preis-Anzeige haengen daran.
				// Der Angebots-Lauf schickt denselben Wert noch einmal mit (siehe payload in
				// buildOffer): beide schreiben dieselbe Option, und der Lauf darf den Wert nicht
				// verlieren, den diese Anfrage gerade auf dem Weg hat.
				$( '#wiwcc-currency' ).on( 'change', function () {
					var value = String( this.value || '' );
					if ( value === currencySaved ) { return; }
					status( 'wiwcc-currency-status', 'saving…' );
					$.post( ajaxUrl, {
						action: 'wi_woo_cta_currency_save',
						nonce: nonce,
						campaign_id: campaign,
						currency: value
					} ).done( function ( res ) {
						var field = document.getElementById( 'wiwcc-currency' );
						if ( ! res || ! res.success ) {
							// A refused value is never silently turned into a stored one: the field
							// goes back to what the campaign really carries, with the reason next to it.
							status( 'wiwcc-currency-status', ( res && res.data && res.data.message ) ? res.data.message : 'not saved' );
							if ( field ) { field.value = currencySaved; }
							return;
						}
						currencySaved = String( ( res.data && res.data.currency ) || '' );
						if ( field ) { field.value = currencySaved; }
						status( 'wiwcc-currency-status', 'saved' );
					} ).fail( function ( xhr ) {
						// A refused value (a word that is no code) and a dead request both end here:
						// the field goes back to what the campaign really carries and the reason stands
						// next to it — it must never keep looking like a saved value.
						var body  = ( xhr && xhr.responseJSON ) ? xhr.responseJSON : null;
						var field = document.getElementById( 'wiwcc-currency' );
						status( 'wiwcc-currency-status', ( body && body.data && body.data.message ) ? body.data.message : 'request failed' );
						if ( field ) { field.value = currencySaved; }
					} );
				} );

				// ── The conditioning block (#drei-wege B): what THIS address can do in the room —
				// provider, iframe or button, whether the other shop needs WI, whether the connection
				// stands (green/red). The words come from the server (wi_woo_cta_coupon_conditioning()),
				// so console and agent can never tell a host two different things.
				var analyzeTimer = null;
				var analyzeLast  = '';
				function renderCondition( data ) {
					var box = document.getElementById( 'wiwcc-condition' );
					if ( ! box ) { return; }
					box.innerHTML = '';
					var rows = ( data && data.rows ) ? data.rows : [];
					rows.forEach( function ( row ) {
						var line = document.createElement( 'div' );
						line.className = 'wi-woo-cta-cond-row is-' + ( row.tone || 'info' );
						var label = document.createElement( 'span' );
						label.className = 'wi-woo-cta-cond-label';
						label.textContent = row.label || '';
						var text = document.createElement( 'span' );
						text.className = 'wi-woo-cta-cond-text';
						var dot = document.createElement( 'span' );
						dot.className = 'wi-woo-cta-cond-dot';
						text.appendChild( dot );
						text.appendChild( document.createTextNode( row.text || '' ) );
						line.appendChild( label );
						line.appendChild( text );
						box.appendChild( line );
					} );
					show( 'wiwcc-condition-wrap', rows.length > 0 );
				}
				function analyzeNow() {
					var mode = routeMode();
					var url  = ( 'own' === mode ) ? '' : shopUrl();
					var signature = mode + '|' + url;
					if ( signature === analyzeLast ) { return; }
					analyzeLast = signature;
					$.post( ajaxUrl, {
						action: 'wi_woo_cta_coupon_analyze',
						nonce: nonce,
						campaign_id: campaign,
						route: mode,
						url: url
					} ).done( function ( res ) {
						// Only the answer to the address that stands in the field RIGHT NOW may be
						// drawn: a slow answer to an older address must never overwrite the newer one.
						if ( signature !== analyzeLast ) { return; }
						if ( res && res.success ) { renderCondition( res.data ); }
					} );
				}
				function analyzeSoon() {
					if ( analyzeTimer ) { clearTimeout( analyzeTimer ); }
					analyzeTimer = setTimeout( analyzeNow, 700 );
				}
				function routeChanged() {
					refreshShop();
					refreshSteps();
					analyzeNow();
				}

				// ── The address check (#link-check, 2026-09-29). Tobias: "Nicht jedes Mal, wenn der
				// Teilnehmer den Link benutzt. Sondern jedes Mal, wenn ein Admin einen neuen Link
				// einfügt ins Backend des CTAs." So this runs when the address in the field changes
				// (the same moment the conditioning above is asked), never on a participant's click.
				// It answers three things: does the endpoint live, may it be framed, and WHICH
				// parameters fill the checkout — the last one as a frame the host looks at himself.
				var linkCheckLast = '';
				var linkCheckLabel = {
					ok:       <?php 
echo wp_json_encode( __( 'embedding allowed — participants pay inside the webinar', 'webinar-ignition' ) );
?>,
					unproven: <?php 
echo wp_json_encode( __( 'frame goes out — embedding was not measurable from outside, check it below in the frame test', 'webinar-ignition' ) );
?>,
					no_frame: <?php 
echo wp_json_encode( __( 'not embeddable — the offer appears as a button', 'webinar-ignition' ) );
?>,
					dead:     <?php 
echo wp_json_encode( __( 'does not answer', 'webinar-ignition' ) );
?>,
					error:    <?php 
echo wp_json_encode( __( 'answers with a server error', 'webinar-ignition' ) );
?>,
					unchecked: <?php 
echo wp_json_encode( __( 'could not be checked from here', 'webinar-ignition' ) );
?>
				};
				var linkCheckText = {
					checking: <?php 
echo wp_json_encode( __( 'Checking this address…', 'webinar-ignition' ) );
?>,
					failed:   <?php 
echo wp_json_encode( __( 'The check could not run (the site could not reach the address). The offer still works as a link.', 'webinar-ignition' ) );
?>,
					endpoint: <?php 
echo wp_json_encode( __( 'Endpoint', 'webinar-ignition' ) );
?>,
					embedding: <?php 
echo wp_json_encode( __( 'Embedding', 'webinar-ignition' ) );
?>,
					checked:  <?php 
echo wp_json_encode( __( 'Checked', 'webinar-ignition' ) );
?>,
					embedYes: <?php 
echo wp_json_encode( __( 'allowed — participants pay inside the webinar', 'webinar-ignition' ) );
?>,
					embedNo:  <?php 
echo wp_json_encode( __( 'refused — the offer appears as a button (one click more, nothing lost)', 'webinar-ignition' ) );
?>,
					embedMay: <?php 
echo wp_json_encode( __( 'not measurable from outside — the offer goes out as a frame anyway; use the frame test below to see it live', 'webinar-ignition' ) );
?>,
					// #link-check-embeddable-source (2026-10-02): a second kind of "no". The page does
					// NOT forbid the frame; the purchase just cannot be completed inside it (measured
					// for elopage: the session cookie p_user-session-id has no SameSite=None; Secure).
					// Same outcome as embedNo (button), but the host must read the real reason — so
					// the measured sentence replaces embedNo whenever the table decided the 'no'
					// (record.embeddable_source === 'provider_table').
					embedRefused: <?php 
echo wp_json_encode( __( 'refused — the checkout cannot be completed inside the webinar (the provider\'s session cookie does not survive the frame). The offer appears as a button.', 'webinar-ignition' ) );
?>,
					documented: <?php 
echo wp_json_encode( __( 'This provider documents these parameters itself — the test below uses them:', 'webinar-ignition' ) );
?>,
					// #link-dead-direct (Tobias 2026-09-30): our own check is not the last word —
					// the address stays clickable so the host judges in his own browser.
					checkDirect: <?php 
echo wp_json_encode( __( 'Our own check could not see this address answering (%s). Open the test address in a new tab — in your browser you see the real page and its fields.', 'webinar-ignition' ) );
?>,
					convention: <?php 
echo wp_json_encode( __( 'This provider documents no parameters, so WebinarIgnition tries the names it uses itself — one address per try. Click through the test below and see which one fills the field.', 'webinar-ignition' ) );
?>,
					frameEmpty: <?php 
echo wp_json_encode( __( 'This page refuses to be embedded, so the frame below stays empty. Open the test address in a new tab — there you see the real fields.', 'webinar-ignition' ) );
?>,
					// #link-check-embeddable-source (2026-10-02): same second kind of "no" as
					// embedRefused — the page renders in a frame, but the purchase cannot be
					// completed there (elopage session cookie). The frame does NOT stay empty, so
					// "refuses to be embedded" would be the wrong sentence for the host.
					frameNoPurchase: <?php 
echo wp_json_encode( __( 'This checkout cannot be completed inside a frame (the provider\'s session cookie does not survive it). Open the test address in a new tab — there you see the real fields.', 'webinar-ignition' ) );
?>,
					frameMaybe: <?php 
echo wp_json_encode( __( 'Whether this page may be framed could not be measured from outside — the offer goes out as a frame anyway. Look at the test below: if the checkout appears, it works.', 'webinar-ignition' ) );
?>,
					testData: <?php 
echo wp_json_encode( __( 'Test data only (a reserved example address) — never a real registration.', 'webinar-ignition' ) );
?>,
					// #salutation (2026-09-30): the host answers ONE question about his own form.
					salutationAsk:    <?php 
echo wp_json_encode( __( 'What should stand there?', 'webinar-ignition' ) );
?>,
					salutationNow:    <?php 
echo wp_json_encode( __( 'Right now the checkout gets "%s".', 'webinar-ignition' ) );
?>,
					salutationNone:   <?php 
echo wp_json_encode( __( 'Right now nothing is sent for the salutation — the buyer fills the field in himself.', 'webinar-ignition' ) );
?>,
					salutationLang:   <?php 
echo wp_json_encode( __( 'This shop documents the salutation only for German and English order forms; this campaign is "%s". Nothing is sent, so the field stays as the buyer leaves it.', 'webinar-ignition' ) );
?>,
					salutationDoc:    <?php 
echo wp_json_encode( __( 'The provider documents this parameter himself:', 'webinar-ignition' ) );
?>,
					salutationSaving: <?php 
echo wp_json_encode( __( 'Saving…', 'webinar-ignition' ) );
?>,
					salutationDone:   <?php 
echo wp_json_encode( __( 'Saved — every checkout of this campaign gets this from now on.', 'webinar-ignition' ) );
?>
				};
				var prefillPlan = null;
				function checkRow( box, label, text, tone ) {
					var line = document.createElement( 'div' );
					line.className = 'wi-woo-cta-cond-row is-' + ( tone || 'info' );
					var l = document.createElement( 'span' );
					l.className = 'wi-woo-cta-cond-label';
					l.textContent = label;
					var t = document.createElement( 'span' );
					t.className = 'wi-woo-cta-cond-text';
					var dot = document.createElement( 'span' );
					dot.className = 'wi-woo-cta-cond-dot';
					t.appendChild( dot );
					t.appendChild( document.createTextNode( text || '' ) );
					line.appendChild( l );
					line.appendChild( t );
					box.appendChild( line );
				}
				function renderLinkCheck( record, sentence ) {
					var box = document.getElementById( 'wiwcc-linkcheck-body' );
					if ( ! box || ! record ) { return; }
					box.innerHTML = '';
					var alive = record.alive || 'unknown';
					var tone  = ( 'alive' === alive ) ? 'good' : ( ( 'dead' === alive ) ? 'bad' : 'info' );
					checkRow( box, linkCheckText.endpoint, record.alive_reason || '', tone );
					// "Nur die Felder zeigen, die zu den Antworten passen" (Tobias 2026-09-29): an
					// address that does not answer has no framing answer worth reading — a button
					// that leads nowhere helps nobody. The endpoint row above already says it.
					if ( 'alive' === alive ) {
						var emb = record.embeddable || 'unknown';
						if ( 'yes' === emb ) {
							checkRow( box, linkCheckText.embedding, linkCheckText.embedYes, 'good' );
						} else if ( 'no' === emb ) {
							// Two kinds of 'no': the address itself forbids the frame (live) or a
							// MEASURED table entry says the purchase cannot be completed in one
							// (provider_table, e.g. elopage's session cookie). The reason must match.
							var refused = ( 'provider_table' === ( record.embeddable_source || '' ) )
								? linkCheckText.embedRefused
								: linkCheckText.embedNo + ' ' + ( record.embeddable_reason || '' );
							checkRow( box, linkCheckText.embedding, refused, 'bad' );
						} else {
							checkRow( box, linkCheckText.embedding, linkCheckText.embedMay, 'info' );
						}
					}
					if ( record.checked_at_label ) {
						checkRow( box, linkCheckText.checked, record.checked_at_label, 'info' );
					}
					show( 'wiwcc-linkcheck', true );
					var sentenceBox = document.getElementById( 'wiwcc-linkcheck-sentence' );
					if ( sentenceBox ) {
						sentenceBox.textContent = sentence || '';
						show( 'wiwcc-linkcheck-sentence', !! sentence );
					}
					status( 'wiwcc-linkcheck-status', '' );
				}
				// ── #salutation (2026-09-30): the ONE question the host answers about his own
				// form. The registration field is free text ("Herr", "Herr Dr.", "Divers" …);
				// the checkout knows exactly two words per order-form language. A clear
				// Herr/Frau is translated by itself — everything else is asked here instead of
				// being dropped in silence. Where the shop documents no salutation at all, the
				// whole block stays hidden (nothing is promised that cannot happen).
				function renderSalutation( report ) {
					var wrap = document.getElementById( 'wiwcc-salutation' );
					if ( ! wrap ) { return; }
					if ( ! report || ! report.supported ) { show( 'wiwcc-salutation', false ); return; }

					var note = document.getElementById( 'wiwcc-salutation-note' );
					var box  = document.getElementById( 'wiwcc-salutation-choices' );
					var parts = [];

					if ( 'unsupported_language' === report.state ) {
						parts.push( linkCheckText.salutationLang.replace( '%s', report.language_raw || '—' ) );
					} else {
						if ( report.question ) { parts.push( report.question ); }
						if ( report.value ) {
							parts.push( linkCheckText.salutationNow.replace( '%s', report.value ) );
						} else {
							parts.push( linkCheckText.salutationNone );
						}
						if ( report.choice ) { parts.push( linkCheckText.salutationDone ); }
					}
					if ( report.doc ) {
						parts.push( linkCheckText.salutationDoc + ' ' + report.doc );
					}
					if ( note ) { note.textContent = parts.join( ' ' ); }

					if ( box ) {
						box.innerHTML = '';
						var choices = ( report.choices && typeof report.choices === 'object' ) ? report.choices : {};
						var keys    = Object.keys( choices );
						if ( keys.length ) {
							var ask = document.createElement( 'span' );
							ask.className = 'wi-woo-cta-status';
							ask.textContent = linkCheckText.salutationAsk;
							box.appendChild( ask );
							box.appendChild( document.createTextNode( ' ' ) );
						}
						keys.forEach( function ( key ) {
							var button = document.createElement( 'button' );
							button.type = 'button';
							button.className = ( report.choice === key ) ? 'button button-primary' : 'button';
							button.textContent = choices[ key ];
							button.onclick = function () { saveSalutation( key ); };
							box.appendChild( button );
							box.appendChild( document.createTextNode( ' ' ) );
						} );
						show( 'wiwcc-salutation-choices', keys.length > 0 );
					}
					show( 'wiwcc-salutation', true );
				}
				function saveSalutation( choice ) {
					status( 'wiwcc-salutation-note', linkCheckText.salutationSaving );
					$.post( ajaxUrl, {
						action: 'wi_cta_link_salutation',
						nonce: nonce,
						campaign_id: campaign,
						url: String( shopUrl() || '' ).trim(),
						choice: choice
					} ).done( function ( res ) {
						if ( ! res || ! res.success || ! res.data ) {
							status( 'wiwcc-salutation-note', linkCheckText.failed );
							return;
						}
						renderSalutation( res.data.salutation || {} );
					} ).fail( function () {
						status( 'wiwcc-salutation-note', linkCheckText.failed );
					} );
				}
				function renderPrefill( plan, record ) {
					prefillPlan = plan || null;
					// #salutation (2026-09-30): the question is about the PROVIDER (which field
					// exists there) and about THIS campaign — never about whether the frame opens.
					// It is therefore drawn before the address is judged, so a page that refuses
					// to be embedded still gets its answer.
					renderSalutation( plan ? plan.salutation : null );
					var wrap = document.getElementById( 'wiwcc-prefill' );
					if ( ! wrap || ! plan || ! plan.ok || ! plan.url ) { show( 'wiwcc-prefill', false ); return; }
					// #link-dead-direct (Tobias 2026-09-30: "und link ohne iframe direct im Browser
					// prüfen"): our own check CAN be wrong — measured that day, it called a working
					// Digistore24 checkout "HTTP 404" while the browser opened it fine. So the block
					// no longer disappears when the check is unhappy: the NOTE still says what was
					// measured, and the DIRECT address stays clickable, so the host judges himself.
					// Only the frame is left out then — a frame around an address that did not answer
					// would show him an error page and prove nothing.
					var alive = !! record && 'alive' === ( record.alive || '' );
					var note = document.getElementById( 'wiwcc-prefill-note' );
					// #CTA-klar (2026-10-08, Tobias): "Das ist unter dem iFrame noch ganz viel
					// blauer Text, der da nicht so sinnvoll ist. Kann ich nichts mit anfangen."
					//
					// Vorher stand hier die Liste der technischen Parameternamen (email=user_email,
					// first_name=user_firstname, …). Das ist Werkstatt-Sprache: sie sagt dem Host
					// nichts und macht die Oberfläche unlesbar. Die Namen bleiben im Test (die
					// Versuche-Links und der Frame sind die Wahrheit) — der Satz sagt jetzt, was der
					// Host TUN kann und was er SEHEN wird.
					var text = ( 'documented' === plan.source ? linkCheckText.documented : linkCheckText.convention );
					if ( ! alive ) {
						// The measured reason, in the host's words — then the way to check it himself.
						var why = ( record && record.alive_reason ) ? record.alive_reason : '';
						text += ' ' + linkCheckText.checkDirect.replace( '%s', why || '—' );
					} else {
						var emb = record && record.embeddable ? record.embeddable : 'unknown';
						if ( 'no' === emb ) {
							text += ' ' + ( ( 'provider_table' === ( record.embeddable_source || '' ) ) ? linkCheckText.frameNoPurchase : linkCheckText.frameEmpty );
						}
						else if ( 'yes' !== emb ) { text += ' ' + linkCheckText.frameMaybe; }
					}
					// Der Testdaten-Hinweis bleibt: er sagt, dass im Frame nur Beispieldaten stehen.
					text += ' ' + linkCheckText.testData;
					if ( note ) { note.textContent = text; }
					var newTab = document.getElementById( 'wiwcc-prefill-newtab' );
					if ( newTab ) { newTab.setAttribute( 'href', plan.url ); }
					var frame = document.getElementById( 'wiwcc-prefill-frame' );
					if ( frame ) { frame.setAttribute( 'src', 'about:blank' ); }
					show( 'wiwcc-prefill-open', alive );
					show( 'wiwcc-prefill-frame-wrap', false );
					show( 'wiwcc-prefill-tries', alive );
					var tries = document.getElementById( 'wiwcc-prefill-tries' );
					if ( tries ) {
						tries.innerHTML = '';
						var list = plan.tries || [];
						list.forEach( function ( t ) {
							var a = document.createElement( 'a' );
							a.href = t.url;
							a.textContent = t.param + '=' + t.value;
							a.setAttribute( 'rel', 'noopener noreferrer' );
							a.onclick = function ( ev ) {
								ev.preventDefault();
								if ( frame ) { frame.setAttribute( 'src', t.url ); }
								show( 'wiwcc-prefill-frame-wrap', true );
								var nb = document.getElementById( 'wiwcc-prefill-newtab' );
								if ( nb ) { nb.setAttribute( 'href', t.url ); }
								return false;
							};
							tries.appendChild( a );
							tries.appendChild( document.createTextNode( ' ' ) );
						} );
					}
					show( 'wiwcc-prefill', true );
				}
				var prefillOpen = document.getElementById( 'wiwcc-prefill-open' );
				if ( prefillOpen ) {
					prefillOpen.onclick = function () {
						if ( ! prefillPlan || ! prefillPlan.url ) { return; }
						var frame = document.getElementById( 'wiwcc-prefill-frame' );
						if ( frame ) { frame.setAttribute( 'src', prefillPlan.url ); }
						show( 'wiwcc-prefill-frame-wrap', true );
					};
				}
				function renderCheckList( rows ) {
					var box = document.getElementById( 'wiwcc-check-list' );
					var wrap = document.getElementById( 'wiwcc-check-list-wrap' );
					if ( ! box ) { return; }
					box.innerHTML = '';
					rows = rows || [];
					rows.forEach( function ( row ) {
						var tr = document.createElement( 'tr' );
						var td1 = document.createElement( 'td' );
						td1.textContent = row.service || '';
						var td2 = document.createElement( 'td' );
						// Pruefer-Fund 2026-10-02: dieselbe Verwechslung wie im Einzel-Satz — ein
						// 'no_frame' kann ZWEI Gruende haben, und der Host muss den echten lesen:
						//   (a) die Adresse verbietet den Rahmen (Live-Test), oder
						//   (b) die Adresse RENDERT im Rahmen, aber der Kauf bricht an der Sitzung
						//       (Anbieter-Tabelle, measured 2026-10-01 fuer elopage: Cookie ohne
						//       SameSite=None; Secure). Dort „refuses to be embedded" zu sagen waere
						//       schlicht falsch — die Seite weigert sich ja nicht.
						var rowLabel = linkCheckLabel[ row.result ] || ( row.result || '' );
						// The guard only REDIRECTS the table case; every other row (including an
						// old stored row without embeddable_source) keeps the plain label above —
						// a missing field must never blank the text or show 'undefined'.
						if ( 'no_frame' === row.result && 'provider_table' === ( row.embeddable_source || '' ) ) {
							rowLabel = linkCheckText.frameNoPurchase;
						}
						td2.textContent = rowLabel;
						td2.className = 'is-' + ( ( 'ok' === row.result ) ? 'good' : ( ( 'dead' === row.result || 'error' === row.result ) ? 'bad' : 'info' ) );
						var td3 = document.createElement( 'td' );
						td3.textContent = row.checked_at_label || '';
						tr.appendChild( td1 );
						tr.appendChild( td2 );
						tr.appendChild( td3 );
						box.appendChild( tr );
					} );
					if ( wrap ) { wrap.classList.toggle( 'wi-hidden', rows.length === 0 ); }
				}
				// ── #site-kind (Tobias 2026-10-17): „Das fängt alles mit der URL an. Wo ist dein Shop?"
				// WI beantwortet die Weggabelung selbst, sobald eine Adresse steht: WooCommerce auf
				// DIESER Seite, WooCommerce auf einer ANDEREN Seite, oder kein WooCommerce (externer
				// Anbieter). Der Satz darunter sagt es dem Host, und der Weg wird gesetzt, solange er
				// nicht selbst einen angeklickt hat (routeTouched) — sein Klick gewinnt immer. Die
				// Antwort kommt aus der Link-Prüfung (inc/wi-cta-link-checks.php,
				// wi_cta_link_site_kind()); hier wird nichts nachgebaut und nichts geraten: fehlt
				// die Antwort, bleibt alles wie es war.
				function applySiteKind( data ) {
					var el = document.getElementById( 'wiwcc-site-kind' );
					var kind = data && data.kind ? String( data.kind ) : '';
					var sentence = data && data.kind_sentence ? String( data.kind_sentence ) : '';
					if ( el ) {
						el.textContent = sentence;
						el.className = 'wi-woo-cta-status' + ( kind ? ' is-' + kind : '' );
					}
					if ( ! kind ) { return; }
					if ( routeTouched ) { return; } // der Host hat selbst gewählt — seine Wahl bleibt.
					var radio = document.querySelector( 'input[name="wiwcc-route"][value="' + kind + '"]' );
					if ( ! radio ) { return; } // z. B. 'own', wo kein WooCommerce läuft: nichts erfinden.
					if ( radio.checked ) { return; }
					radio.checked = true;
					refreshShop();
					refreshSteps();
				}
				// ── #demo-kauf (Tobias 2026-10-17): „Demo — keine echte Bestellung", im Raum UND in der
				// Kasse durchklickbar. Hier steht nur der Schalter; die Arbeit (Merker, keine Mails,
				// kein Umsatz) macht inc/wi-demo-purchase.php.
				var demoOn = panel ? ( panel.getAttribute( 'data-demo' ) === '1' ) : false;
				var demoWrap = document.getElementById( 'wiwcc-demo' );
				// Die Beschriftungen reisen als PHP auf den KNOPF (data-label-on/off), nicht auf einen
				// Text-<span>: jeder Text, der hier steht, muss aus der Datei kommen, die ihn denkt.
				var demoLabels = {
					on: demoBtns.length && demoBtns[0].getAttribute( 'data-label-on' ) ? demoBtns[0].getAttribute( 'data-label-on' ) : '',
					off: demoBtns.length && demoBtns[0].getAttribute( 'data-label-off' ) ? demoBtns[0].getAttribute( 'data-label-off' ) : ''
				};
				var demoBtns = document.querySelectorAll( '[data-wiwcc-demo]' );
				for ( var di = 0; di < demoBtns.length; di++ ) {
					if ( demoOn ) { demoBtns[ di ].className += ' is-on'; }
					// Gemessen 2026-10-17: textContent hat den inneren <span> der Beschriftung zerstört.
					// Die sichtbare Beschriftung steht im <span>, der Knopf bleibt sonst leer.
					demoBtns[ di ].textContent = demoOn ? demoLabels.on : demoLabels.off;
					demoBtns[ di ].addEventListener( 'click', function ( ev ) {
						ev.preventDefault();
						var btn = ev.currentTarget;
						var want = demoOn ? '0' : '1';
						btn.disabled = true;
						$.post( ajaxUrl, { action: 'wi_cta_demo_toggle', nonce: nonce, campaign_id: campaign, on: want } )
							.done( function ( res ) {
								if ( res && res.success ) { window.location.reload(); return; }
								btn.disabled = false;
							} )
							.fail( function () { btn.disabled = false; } );
					} );
				}
				function checkLink() {
					var mode = routeMode();
					// #site-kind (2026-10-17): die Adresse wird IMMER geprüft, wenn eine dasteht —
					// auch wenn der Weg gerade auf „diese Seite" steht. Genau daraus liest WI ja erst,
					// welcher Weg der richtige ist (vorher wurde bei „own" gar nicht geprüft, und die
					// Erkennung konnte den Weg nie korrigieren).
					var url  = String( shopUrl() || '' ).trim();
					if ( ! url ) { show( 'wiwcc-linkcheck', false ); show( 'wiwcc-salutation', false ); linkCheckLast = ''; return; }
					if ( url === linkCheckLast ) { return; }
					linkCheckLast = url;
					status( 'wiwcc-linkcheck-status', linkCheckText.checking );
					$.post( ajaxUrl, {
						action: 'wi_cta_link_check',
						nonce: nonce,
						campaign_id: campaign,
						route: mode,
						url: url
					} ).done( function ( res ) {
						// Same rule as the conditioning above: only the answer to the address that
						// stands in the field RIGHT NOW may be drawn.
						if ( url !== linkCheckLast ) { return; }
						if ( ! res || ! res.success || ! res.data ) {
							status( 'wiwcc-linkcheck-status', linkCheckText.failed );
							return;
						}
						if ( res.data.skip ) {
							// Our own site — no foreign service to check (see the AJAX handler).
							show( 'wiwcc-linkcheck', false );
							show( 'wiwcc-prefill', false );
							show( 'wiwcc-salutation', false );
							renderCheckList( res.data.list || [] );
							status( 'wiwcc-linkcheck-status', '' );
							applySiteKind( res.data );
							return;
						}
						renderLinkCheck( res.data.record || {}, res.data.host_sentence || '' );
						renderPrefill( res.data.prefill || {}, res.data.record || {} );
						renderCheckList( res.data.list || [] );
						applySiteKind( res.data );
					} ).fail( function () {
						if ( url === linkCheckLast ) { status( 'wiwcc-linkcheck-status', linkCheckText.failed ); }
					} );
				}
				$( '#wiwcc-shop-url' ).on( 'change blur', function () { checkLink(); } );
				$( 'input[name="wiwcc-route"]' ).on( 'change click', function () { checkLink(); } );
				// The list from the LAST session stands there from the first second (a host must not
				// have to re-check to see what was found before) — one implementation, fed by PHP.
				renderCheckList( wiCtaLinkCheckedList );

				// ── The product answer. On this site's own shop the picked chips are it; where there
				// is no catalog to search (a foreign shop, or no WooCommerce here) the single id
				// field is it (merged into the same list).
				function manualIds() {
					var el = document.getElementById( 'wiwcc-manual' );
					return idsFrom( el ? el.value : '' );
				}
				function productAnswered() {
					if ( picked.length ) { return true; }
					return manualIds().length > 0;
				}
				function offerProductIds() {
					var list = picked.slice();
					manualIds().forEach( function ( id ) { if ( list.indexOf( id ) === -1 ) { list.push( id ); } } );
					return list;
				}
				function amountValue() {
					var el = document.getElementById( 'wiwcc-amount' );
					var v = el ? String( el.value || '' ).replace( ',', '.' ).replace( /[^0-9.]/g, '' ) : '';
					var n = v ? parseFloat( v ) : 0;
					return ( n > 0 ) ? n : 0;
				}

				// ── Conditional leading: each question opens only once the one before it is answered,
				// and a question that opened STAYS open (an answer must never vanish while the host
				// edits it). #FUND-HANDTEST (2026-09-29): the PRODUCT question is led too — it starts
				// hidden (PHP) and opens here once question 1 ("my shop or another shop?", i.e. the
				// shop address where it is asked) is answered. Before, it stood there beside question
				// 1 from the very first second, because nothing ever hid it and this function only
				// switched questions ON. A product already picked counts as its own answer, so a
				// campaign that carries an offer keeps showing it.
				// #drei-wege (2026-09-29): the picked WAY decides which of them exist at all — an
				// external provider has no product list on this side and no voucher anywhere
				// (sync_commerce_coupon() creates vouchers for WooCommerce only), so its questions
				// stay closed and one sentence says why instead of leaving the host guessing.
				function refreshSteps() {
					var mode = routeMode();
					if ( ! shopAnswered() && ! picked.length ) { return; }
					// Way ③ asks for the address and nothing else: no product list on this side, no
					// voucher anywhere. Its questions are closed (answers from another way stay in
					// the fields and come back if he switches back) and one sentence says why.
					show( 'wiwcc-no-voucher-hint', 'external' === mode );
					show( 'wiwcc-step-product', 'external' !== mode );
					if ( 'external' === mode ) {
						show( 'wiwcc-step-price', false );
						show( 'wiwcc-step-voucher', false );
						show( 'wiwcc-step-window', false );
						// #K2-offer-card: an external link has no framed product page to shape — the
						// question would promise something this way cannot do.
						show( 'wiwcc-step-card', false );
						show( 'wiwcc-step-sticky', false );
						// #einspaltig-notizen: this switch concerns the checkout standing ON the
						// webinar page (same page, no frame) — an external link has no such checkout.
						show( 'wiwcc-step-notes', false );
						return;
					}
					if ( ! productAnswered() ) { return; }
					// #K2-offer-card: the card's shape belongs to the product, so it is asked as soon
					// as there IS a product. It stays answerable afterwards (the tick is a field of
					// its own) — nothing here depends on the price.
					show( 'wiwcc-step-card', true );
					// #CTA-zwei Teil 2: the pinned button is the same kind of question — both belong to
					// the framed offer and are asked together.
					show( 'wiwcc-step-sticky', true );
					// #einspaltig-notizen: the note-box switch belongs to the framed offer too (it
					// shapes the checkout on this very page), so it is asked together with them.
					show( 'wiwcc-step-notes', true );
					// #eins-nach-dem-anderen: ob der Teilnehmer alle Stufen auf einmal sieht, ist
					// dieselbe Art Frage — sie gehoert zum Angebot, also wird sie hier mit gestellt.
					show( 'wiwcc-step-ladder', true );
					var priceAnswered = amountValue() > 0;
					show( 'wiwcc-step-price', true );
					if ( ! priceAnswered ) { return; }
					show( 'wiwcc-step-voucher', true );
					if ( voucherTouched ) { show( 'wiwcc-step-window', true ); }
				}
				$( '#wiwcc-amount' ).on( 'input change', refreshSteps );
				$( '#wiwcc-code' ).on( 'change blur', function () { voucherTouched = true; refreshSteps(); } );
				$( '#wiwcc-takeover' ).on( 'change', function () { voucherTouched = true; refreshSteps(); } );
				// 'click' beside 'change', same as the shop radios above: one of the two mode radios
				// is ALWAYS pre-selected ("one code for all products"), and a pre-selected radio does
				// not fire 'change' when the host confirms it with a click. With 'change' alone,
				// question 5 ("how long should the price hold?") never opened on the natural path —
				// it only appeared after typing into the voucher field. #FUND-FENSTER (2026-09-29).
				$( 'input[name="wiwcc-mode"]' ).on( 'change click', function () { voucherTouched = true; refreshSteps(); } );
				$( '#wiwcc-manual' ).on( 'change', function () {
					// Without a catalog this one field IS the answer: show it as the picked product.
					// With a catalog the "Add ID" button does that; the field alone counts too
					// (offerProductIds() merges it), so a typed number is never silently ignored.
					if ( wooActive && 'own' === routeMode() ) { refreshSteps(); return; }
					idsFrom( $( this ).val() ).forEach( function ( id ) { addPicked( id, '' ); } );
					refreshSteps();
				} );
				$( '#wiwcc-manual' ).on( 'keydown', function ( e ) {
					if ( 'Enter' === e.key ) { e.preventDefault(); $( this ).trigger( 'change' ); }
				} );
				$( '#wiwcc-search' ).on( 'keydown', function ( e ) {
					if ( 'Enter' === e.key ) { e.preventDefault(); $( '#wiwcc-search-btn' ).trigger( 'click' ); }
				} );

				function renderPicked() {
					var box = document.getElementById( 'wiwcc-picked' );
					box.innerHTML = '';
					picked.forEach( function ( id, index ) {
						var chip = document.createElement( 'span' );
						chip.className = 'wi-woo-cta-chip';
						var name = labels[ id ] ? labels[ id ] : ( '#' + id );
						chip.appendChild( document.createTextNode( ( index + 1 ) + '. ' + name ) );

						var up = document.createElement( 'button' );
						up.type = 'button'; up.textContent = '↑'; up.title = 'up';
						up.disabled = index === 0;
						up.onclick = function () { var t = picked[ index - 1 ]; picked[ index - 1 ] = picked[ index ]; picked[ index ] = t; renderPicked(); };
						chip.appendChild( up );

						var down = document.createElement( 'button' );
						down.type = 'button'; down.textContent = '↓'; down.title = 'down';
						down.disabled = index === picked.length - 1;
						down.onclick = function () { var t = picked[ index + 1 ]; picked[ index + 1 ] = picked[ index ]; picked[ index ] = t; renderPicked(); };
						chip.appendChild( down );

						var rm = document.createElement( 'button' );
						rm.type = 'button'; rm.textContent = '✕'; rm.title = 'remove';
						rm.onclick = function () { picked.splice( index, 1 ); renderPicked(); };
						chip.appendChild( rm );

						box.appendChild( chip );
					} );
				}

				function addPicked( id, name ) {
					id = parseInt( id, 10 );
					if ( ! id || id < 1 ) { return; }
					if ( name ) { labels[ id ] = name; }
					if ( picked.indexOf( id ) === -1 ) { picked.push( id ); }
					renderPicked();
					refreshSteps();
				}

				function renderResults( products ) {
					var box = document.getElementById( 'wiwcc-results' );
					box.innerHTML = '';
					if ( ! products.length ) { return; }
					products.forEach( function ( p ) {
						var b = document.createElement( 'button' );
						b.type = 'button';
						b.className = 'button';
						b.textContent = '+ ' + ( p.name || ( '#' + p.id ) ) + ( p.sku ? ' (' + p.sku + ')' : '' );
						b.onclick = function () { addPicked( p.id, p.name ); };
						box.appendChild( b );
					} );
				}

				$( '#wiwcc-search-btn' ).on( 'click', function () {
					var term = $( '#wiwcc-search' ).val() || '';
					if ( ! wooActive ) {
						status( 'wiwcc-product-status', 'No WooCommerce catalog on this site — enter the product ID instead.' );
						return;
					}
					status( 'wiwcc-product-status', 'searching…' );
					$.post( ajaxUrl, { action: 'wi_woo_cta_coupon_products', nonce: nonce, search: term } )
						.done( function ( res ) {
							if ( ! res || ! res.success ) { status( 'wiwcc-product-status', 'search failed' ); return; }
							var data = res.data || {};
							status( 'wiwcc-product-status', ( data.products || [] ).length + ' found' );
							renderResults( data.products || [] );
						} )
						.fail( function () { status( 'wiwcc-product-status', 'search failed' ); } );
				} );

				$( '#wiwcc-add-manual' ).on( 'click', function () {
					addPicked( $( '#wiwcc-manual' ).val(), '' );
					$( '#wiwcc-manual' ).val( '' );
				} );

				// ── #woo-cta-gefuehrt (E): put the offer the run just wrote into the CTA list below
				// and open it. Server truth only: the slots and the slot data come from the build
				// answer itself (report.slots + the campaign's live_ctas), never from a guess here.
				// Returns false when there is nothing to show (an Auto-Webinar offer lives in another
				// place than this list) — the caller then falls back to the honest reload line.
				//
				// #CTA-neu-entscheidet-der-host (2026-10-07, Tobias): "ein alter CTA öffnet sich und
				// es wird nicht weiter gemacht." Genau das war dieser Zweig: stand der Slot schon in
				// der Liste, wurde der BESTEHENDE Block aufgeklappt. Der Host wollte aber einen NEUEN
				// CTA sehen. Ein bereits vorhandener Block wird deshalb nicht mehr geöffnet — er wird
				// nur noch gescrollt und markiert, damit sichtbar ist, wohin geschrieben wurde. Neu
				// angelegt (und dann geöffnet) wird ausschließlich, was wirklich neu ist.
				function showBuiltCta( res, wasNew ) {
					var data  = ( res && res.data ) ? res.data : {};
					var slots = ( data.report && data.report.slots ) ? data.report.slots : [];
					var ctas  = data.live_ctas || null;
					var mgr   = window.wiLiveCtaManager;
					if ( ! slots.length || ! ctas || ! mgr ) { return false; }
					var slot  = String( slots[ 0 ] );
					var block = document.querySelector( '#cta-container .additional_auto_action_item[data-cta-id="' + slot + '"]' );
					if ( block && wasNew === false ) {
						// Ein BESTEHENDES CTA wurde aktualisiert (Häkchen war gesetzt): öffnen wir es
						// nicht, sondern zeigen nur, wo es steht und was passiert ist.
						block.scrollIntoView( { block: 'center' } );
						block.classList.add( 'wi-cta-updated-marker' );
						setTimeout( function () { block.classList.remove( 'wi-cta-updated-marker' ); }, 4000 );
						return true;
					}
					if ( ! ctas[ slot ] ) { return false; }
					if ( block ) {
						// #CTA-neu-entscheidet-der-host (2026-10-07, Tobias): "Der Haken von Update
						// steht da nicht. Du musst also jetzt ein neues CTA machen und das fehlt
						// einfach."
						//
						// Genau das war der Fehler: Der Server hatte ein NEUES CTA in Slot 9
						// geschrieben (der Slot existierte, war aber leer), die Liste zeigte den
						// Slot-Block aber schon — und dieser Zweig übersprang daraufhin das Rendern.
						// Der neue Inhalt erschien nie.
						//
						// Ein Block, der schon in der Liste steht, wird deshalb jetzt mit dem
						// frischen Server-Stand AKTUALISIERT (Inhalt + Kopfdaten), statt übersprungen
						// zu werden. Nur wenn er inhaltlich schon genau das zeigt, sparen wir uns die
						// Arbeit — ein bereits offener Block bleibt dann offen.
						var serverHtml = ( ctas[ slot ].response !== undefined ) ? String( ctas[ slot ].response ) : '';
						var editorId   = 'aircodyEditor' + slot;
						var editorEl   = block.querySelector( '#' + editorId );
						var currentHtml = editorEl ? String( editorEl.value || '' ) : '';
						if ( currentHtml === serverHtml ) {
							// Schon identisch — nur zeigen.
							block.scrollIntoView( { block: 'center' } );
							return true;
						}
						// Den Inhalt des bestehenden Blocks auf den frischen Server-Stand ziehen.
						try {
							if ( editorEl ) { editorEl.value = serverHtml; }
							// TinyMCE, falls der Editor offen ist: Inhalt ebenfalls setzen.
							if ( window.tinymce && tinymce.get( editorId ) ) {
								tinymce.get( editorId ).setContent( serverHtml );
							}
							// Kopfdaten (Tab-Name, Position) mitziehen, damit die Liste stimmt.
							if ( ctas[ slot ].tab_text ) {
								var tabInput = block.querySelector( '[id^="air_tab_copy"]' );
								if ( tabInput ) {
									tabInput.value = ctas[ slot ].tab_text;
									$( tabInput ).trigger( 'input' );
								}
							}
						} catch ( e ) { /* Anzeige-Fehler darf den Lauf nicht als gescheitert melden */ }
						block.scrollIntoView( { block: 'center' } );
						// Den Block aufklappen, damit der Host den neuen Inhalt wirklich sieht (er
						// hat ja gerade ein NEUES CTA verlangt).
						var head = block.querySelector( '.auto_action_header' );
						if ( head && ! head.classList.contains( 'active' ) ) { $( head ).trigger( 'click' ); }
						return true;
					}
					var added = null;
					try {
						added = mgr.addCTA( $.extend( {}, ctas[ slot ], { ctaId: slot, openOnAdd: true } ) );
					} catch ( e ) { return false; }
					mgr.existingCTAs = ctas;
					mgr.nextId = Math.max( parseInt( mgr.nextId, 10 ) || 1, ( parseInt( slot, 10 ) || 1 ) + 1 );
					if ( added && added.length ) { added[ 0 ].scrollIntoView( { block: 'center' } ); }
					return true;
				}

				// ── "Which CTA should be overwritten?" (#CTA-frage, Tobias 2026-10-14).
				// The rows come from the SERVER (WI_Capability_Kernel::commerce_cta_choices())
				// through the same admin-ajax door the build uses. Nothing here reads the DOM for
				// slot names or content: what the host sees is read from the campaign, by the same
				// code the writer asks — so the list can never offer a slot the run would refuse.
				var slotPickerText = {
					needPick:  <?php 
echo wp_json_encode( __( 'Choose which CTA should be overwritten first — nothing was written.', 'webinar-ignition' ) );
?>,
					loadFail:  <?php 
echo wp_json_encode( __( 'The list of CTAs could not be read (the request failed). Reload the page and try again — nothing was written.', 'webinar-ignition' ) );
?>,
					empty:     <?php 
echo wp_json_encode( __( 'No CTA carries content yet — untick the box above and the run adds a NEW CTA.', 'webinar-ignition' ) );
?>,
					written:   <?php 
echo wp_json_encode( __( 'Written into %s.', 'webinar-ignition' ) );
?>,
					boxName:   <?php 
echo wp_json_encode( __( 'the Auto-Webinar offer box', 'webinar-ignition' ) );
?>,
					ctaName:   <?php 
echo wp_json_encode( __( 'CTA %s', 'webinar-ignition' ) );
?>,
					listName:  <?php 
echo wp_json_encode( __( 'Auto-Webinar CTA %s in the list', 'webinar-ignition' ) );
?>,
					notPlaced: <?php 
echo wp_json_encode( __( 'Nothing was written — the line above says why.', 'webinar-ignition' ) );
?>
				};
				function result( id, text, bad ) {
					var el = document.getElementById( id );
					if ( ! el ) { return; }
					el.textContent = text || '';
					el.classList.toggle( 'is-bad', !! bad );
				}
				// '' = nothing picked. '0' is a real pick (the Auto-Webinar offer box).
				function pickedSlot() {
					var r = document.querySelector( 'input[name="wiwcc-target-slot"]:checked' );
					return r ? String( r.value ) : '';
				}
				function renderChoices( data ) {
					var box  = document.getElementById( 'wiwcc-slot-rows' );
					var note = document.getElementById( 'wiwcc-slot-note' );
					var dupes = document.getElementById( 'wiwcc-slot-dupes' );
					if ( ! box ) { return; }
					box.innerHTML = '';
					var rows = ( data && data.rows ) ? data.rows : [];
					rows.forEach( function ( row ) {
						var label = document.createElement( 'label' );
						label.className = 'wi-woo-cta-slot' + ( 'ours' === row.origin ? ' is-ours' : '' );
						var radio = document.createElement( 'input' );
						radio.type = 'radio';
						radio.name = 'wiwcc-target-slot';
						radio.value = String( row.slot );
						var body = document.createElement( 'span' );
						body.className = 'wi-woo-cta-slot-body';
						var head = document.createElement( 'span' );
						head.className = 'wi-woo-cta-slot-head';
						var num = document.createElement( 'span' );
						num.className = 'wi-woo-cta-slot-num';
						num.textContent = row.label || '';
						head.appendChild( num );
						if ( row.state_text ) {
							var st = document.createElement( 'span' );
							st.className = 'wi-woo-cta-slot-state';
							st.textContent = ' · ' + row.state_text;
							head.appendChild( st );
						}
						if ( row.tab ) {
							var tab = document.createElement( 'span' );
							tab.className = 'wi-woo-cta-slot-tab';
							tab.textContent = ' · Tab: ' + row.tab;
							head.appendChild( tab );
						}
						body.appendChild( head );
						var ex = document.createElement( 'span' );
						ex.className = 'wi-woo-cta-slot-excerpt';
						ex.textContent = row.excerpt ? '“' + row.excerpt + '”' : '';
						body.appendChild( ex );
						var org = document.createElement( 'span' );
						org.className = 'wi-woo-cta-slot-origin';
						org.textContent = row.origin_text || '';
						body.appendChild( org );
						label.appendChild( radio );
						label.appendChild( body );
						// The whole row is the target: a click on any part of it picks THIS CTA.
						label.addEventListener( 'click', function () {
							document.querySelectorAll( '#wiwcc-slot-rows .wi-woo-cta-slot' ).forEach( function ( one ) { one.classList.remove( 'is-chosen' ); } );
							label.classList.add( 'is-chosen' );
							result( 'wiwcc-slot-result', '', false );
						} );
						box.appendChild( label );
					} );
					show( 'wiwcc-slot-loading', false );
					show( 'wiwcc-slot-empty', ! rows.length );
					if ( ! rows.length ) { result( 'wiwcc-slot-empty', slotPickerText.empty, true ); }
					if ( note ) { note.textContent = ( data && data.note ) ? data.note : ''; }
					if ( dupes ) {
						dupes.textContent = ( data && data.dupes ) ? data.dupes : '';
						dupes.classList.toggle( 'wi-hidden', ! ( data && data.dupes ) );
					}
				}
				function loadChoices() {
					var box = document.getElementById( 'wiwcc-slot-rows' );
					if ( box ) { box.innerHTML = ''; }
					show( 'wiwcc-slot-loading', true );
					$.post( ajaxUrl, { action: 'wi_woo_cta_panel_choices', nonce: nonce, campaign_id: campaign } )
						.done( function ( res ) {
							if ( res && res.success ) { renderChoices( res.data ); return; }
							show( 'wiwcc-slot-loading', false );
							result( 'wiwcc-slot-result', slotPickerText.loadFail, true );
						} )
						.fail( function () {
							show( 'wiwcc-slot-loading', false );
							result( 'wiwcc-slot-result', slotPickerText.loadFail, true );
						} );
				}

				function buildOffer( replaceVisible ) {
					// #CTA-frage (Tobias 2026-10-14): "dann muss es fragen welchen überschreiben."
					// The tick is the door to updating an EXISTING CTA — but only the host can say
					// WHICH one. Without a pick nothing runs (never a silent fallback into some
					// slot), and the panel says the one thing that is missing.
					if ( $( '#wiwcc-update-current' ).is( ':checked' ) && pickedSlot() === '' ) {
						show( 'wiwcc-slot-picker', true );
						result( 'wiwcc-slot-result', slotPickerText.needPick, true );
						return;
					}
					// A way that needs an address cannot be answered without one — ask for it instead
					// of sending a run that can only come back as an error.
					if ( shopNeedsUrl() && '' === shopUrl().replace( /\s/g, '' ) ) {
						show( 'wiwcc-shopurl-wrap', true );
						status( 'wiwcc-build-status', ( 'external' === routeMode() )
							? 'Enter the checkout link of the provider first.'
							: "Enter your shop's checkout address first." );
						var urlField = document.getElementById( 'wiwcc-shop-url' );
						if ( urlField ) { urlField.focus(); }
						return;
					}
					var payload = {
						action: 'wi_woo_cta_coupon_build',
						nonce: nonce,
						campaign_id: campaign,
						// #drei-wege: the way decides the provider tag the kernel writes
						// (woo | digistore | url) — the console never picks it itself.
						route: routeMode(),
						// Way ③ carries no product list and no voucher from this side: the address
						// already names the product, and a voucher is only handled for WooCommerce.
						// Answers from an earlier way must not travel with it.
						products: JSON.stringify( ( 'external' === routeMode() ) ? [] : offerProductIds() ),
						coupon_amount: ( 'external' === routeMode() ) ? '' : ( $( '#wiwcc-amount' ).val() || '' ),
						coupon_type: $( '#wiwcc-type' ).val() || 'percent',
						coupon_code: ( 'external' === routeMode() ) ? '' : ( $( '#wiwcc-code' ).val() || '' ),
						coupon_mode: $( 'input[name="wiwcc-mode"]:checked' ).val() || 'all',
						window_start: ( $( '#wiwcc-window-start' ).val() || '' ).replace( 'T', ' ' ),
						window_end: ( $( '#wiwcc-window-end' ).val() || '' ).replace( 'T', ' ' ),
						// The own shop leaves this empty: the server fills in this site's own checkout
						// page (wi_woo_cta_coupon_ajax_build()) — the host is never asked for an address
						// WI already knows.
						shop_url: shopNeedsUrl() ? ( $( '#wiwcc-shop-url' ).val() || '' ) : '',
						// #affiliate (2026-09-29): the host's affiliate ID for this offer. Always
						// sent — an emptied field is his answer "no affiliate ID" and clears a stored
						// one. The server decides whether his provider documents such a parameter at
						// all; where it does not, the URL goes out byte-identical.
						affiliate_id: $( '#wiwcc-affiliate' ).val() || '',
						// #K2-offer-card (2026-09-30, Tobias): how much the offer shows. Always sent —
						// the unticked box is the host's answer "show the long card again", and the
						// kernel only turns his stored answer when the key really travels (same rule
						// as the affiliate ID above).
						card: $( '#wiwcc-card-short' ).is( ':checked' ) ? 'short' : 'full',
						// #CTA-zwei Teil 2 (2026-10-02, Tobias): should the buy button stay pinned
						// under the offer while the participant looks at it? Always sent — the unticked
						// box is the host's answer "not pinned", and the kernel only turns his stored
						// answer when the key really travels (same rule as card/affiliate).
						sticky: $( '#wiwcc-sticky' ).is( ':checked' ) ? '1' : '',
						// #einspaltig-notizen (Tobias 2026-10-16): "über irgendeine Einstellung, dass
						// der Admin sie wieder zurückstellen kann." Immer gesendet — der abgehakte
						// Kasten ist seine Antwort "Notiz-Kästen wieder an", und der Kernel dreht
						// seine gespeicherte Antwort nur, wenn der Schlüssel wirklich reist.
						same_page_notes: $( '#wiwcc-same-page-notes' ).is( ':checked' ) ? 'on' : 'off',
						// #eins-nach-dem-anderen (Tobias 2026-10-16 abends): "Keine Leiter ... Die kannst du
						// optional machen." Immer gesendet — die gewaehlte Karte ist seine Antwort, und der
						// Kernel dreht seine gespeicherte Antwort nur, wenn der Schluessel wirklich reist.
						ladder: $( 'input[name="wiwcc-ladder-mode"]:checked' ).val() === '1' ? 'on' : 'off',
						// #email-readonly (2026-10-08, Tobias): "option read-only email, default ON.
						// ziel autmatisierbarkeit und keine kaufer email und webinar besucher email."
						// Always sent — the unticked box is the host's answer "let the buyer change
						// it", and the kernel only turns his stored answer when the key travels.
						email_readonly: $( '#wiwcc-email-readonly' ).is( ':checked' ) ? '1' : '0',
						// #FUND1: only the ticked switch means "yes, take my existing coupon
						// over" — the shop leaves his coupon alone otherwise.
						coupon_takeover: $( '#wiwcc-takeover' ).is( ':checked' ) ? '1' : '0',
						// #waehrung-konsole (2026-09-30): the currency the field shows travels with
						// the run. It is NOT part of the offer frame (the kernel never sees it) —
						// the handler stores it right before this run, because both write the SAME
						// campaign option: a save still on the wire from the currency field would be
						// overwritten by this run's write otherwise.
						currency: $( '#wiwcc-currency' ).val() || '',
						// Only the explicit "Replace the visible offer" click may touch an offer
						// box the host wrote himself. #FUND2: a real boolean, so an unchecked
						// click can never travel as "yes".
						replace_visible: replaceVisible ? '1' : '0',
						// #CTA-neu-entscheidet-der-host (2026-10-07, Tobias): without the tick the
						// run ALWAYS adds a new CTA — an earlier WI CTA is not silently rewritten.
						// With the tick the offer is written into the CTA it already sits in. A real
						// boolean for the same reason as replace_visible above.
						update_current: $( '#wiwcc-update-current' ).is( ':checked' ) ? '1' : '0'
					};
					// #CTA-frage (Tobias 2026-10-14): "dann muss es fragen welchen überschreiben."
					// The slot the host PICKED travels with the run — and only with the tick: the
					// kernel reads this field for the console's own request and uses it only when
					// the host's tick is there too. No pick, no key: a run without a named CTA
					// plans its own slot exactly as it always did.
					if ( $( '#wiwcc-update-current' ).is( ':checked' ) ) {
						payload.target_slot = String( pickedSlot() );
					}
					status( 'wiwcc-build-status', 'working…' );
					var statusEl = document.getElementById( 'wiwcc-build-status' );
					if ( statusEl ) { statusEl.style.color = ''; }
					$.post( ajaxUrl, payload )
						.done( function ( res ) {
							if ( ! res || ! res.success ) {
								var msg = ( res && res.data && res.data.message ) ? res.data.message : 'failed';
								status( 'wiwcc-build-status', msg );
								if ( statusEl ) { statusEl.style.color = '#b32d2e'; }
								return;
							}
							status( 'wiwcc-build-status', ( res.data && res.data.notice ) ? res.data.notice : 'done' );
							// 'created' is the only state that may read as success; everything
							// else is marked, so a "nobody listened" answer is visible. A code
							// the host keeps in his own shop (host_managed) is not a failure.
							var voucher = ( res.data && res.data.voucher ) ? res.data.voucher : 'none';
							var blocked = !!( res.data && res.data.blocked );
							// #FUND3: 'placed' is the honest key — false also when the room itself
							// cannot show the offer (live_stats = 'disabled'), which has no
							// 'blocked' flag and no replace click. Anything not placed is marked.
							var placed = !!( res.data && res.data.placed );
							if ( statusEl && ( ! placed || blocked || ( voucher !== 'created' && voucher !== 'none' && voucher !== 'host_managed' ) ) ) {
								statusEl.style.color = '#b32d2e';
							}
							// The host's own offer box stands untouched: offer the explicit click,
							// and name the step in the same words the chat would use.
							var replaceRow = document.getElementById( 'wiwcc-replace-row' );
							if ( replaceRow ) { replaceRow.classList.toggle( 'wi-hidden', ! blocked ); }
							var replaceText = document.getElementById( 'wiwcc-replace-text' );
							if ( replaceText ) {
								replaceText.textContent = blocked ? ( ( res.data && res.data.next_step ) ? res.data.next_step + ' ' : '' ) : '';
							}
							var prev = document.getElementById( 'wiwcc-preview' );
							if ( prev ) {
								if ( ! placed ) {
									// Nothing is in the room — show no preview that could read
									// as "it stands there".
									prev.classList.add( 'wi-hidden' );
									prev.textContent = '';
								} else {
									prev.classList.remove( 'wi-hidden' );
									prev.textContent = ( res.data && res.data.cta ) ? res.data.cta : '';
								}
							}
							// #woo-cta-gefuehrt (E): the offer appears in the CTA list below, open — no
							// reload. The reload line is only for the case the list could not be
							// refreshed here, and only on a LIVE campaign: an EVERGREEN offer does not
							// live in this list at all (it sits in the Auto-Webinar offer box / list),
							// so a "reload to see it below" would send the host after nothing. The
							// notice above names where an evergreen offer really landed. Everything was
							// answered by pressing the button, so every question stands open afterwards.
							var shownInList = placed ? showBuiltCta( res, ! ( res.data && res.data.report && res.data.report.reused_existing ) ) : false;
							var canShowBelow = ( 'live' === ( ( res.data && res.data.engine ) || '' ) );
							if ( placed ) {
								voucherTouched = true;
								show( 'wiwcc-step-price', true );
								show( 'wiwcc-step-voucher', true );
								show( 'wiwcc-step-window', true );
							}
							var row = document.getElementById( 'wiwcc-reload-row' );
							// #FUND5 (2026-09-28): "The offer is saved. Reload to see it…" was only
							// hidden when the visible offer was the host's own ('blocked'). A run that
							// was not placed for any OTHER reason — the room's CTA core is off
							// (room_cta_off) or there was no slot (no_slot) — still showed the happy
							// line. Anything that is not placed hides it: 'placed' is the one honest key.
							// The red status line above already carries the real notice + next step.
							if ( row ) { row.classList.toggle( 'wi-hidden', ! ( placed && canShowBelow && ! shownInList ) ); }
							// #CTA-frage (Tobias 2026-10-14): the host picked a CTA — so NAME the one
							// that was really written, and read the list again (this run changed the
							// slots). Without the tick nothing of this shows: then the run adds a CTA
							// and the notice above already says where it landed.
							var rep = ( res.data && res.data.report ) ? res.data.report : {};
							if ( $( '#wiwcc-update-current' ).is( ':checked' ) ) {
								if ( placed ) {
									var which = '';
									if ( 'evergreen' === ( ( res.data && res.data.engine ) || '' ) ) {
										which = ( 0 === Number( rep.forced_slot ) )
											? slotPickerText.boxName
											: slotPickerText.listName.replace( '%s', String( rep.cta_index || rep.forced_slot || '?' ) );
									} else {
										var first = ( rep.slots && rep.slots.length ) ? rep.slots[ 0 ] : ( rep.forced_slot || '?' );
										which = slotPickerText.ctaName.replace( '%s', String( first ) );
									}
									result( 'wiwcc-slot-result', slotPickerText.written.replace( '%s', which ), false );
								} else {
									result( 'wiwcc-slot-result', slotPickerText.notPlaced, true );
								}
								loadChoices();
							}
						} )
						.fail( function () {
							status( 'wiwcc-build-status', 'request failed' );
							if ( statusEl ) { statusEl.style.color = '#b32d2e'; }
						} );
				}

				$( '#wiwcc-build' ).on( 'click', function () {
					buildOffer( false );
				} );

				// #CTA-frage (Tobias 2026-10-14): the tick OPENS the question "which CTA should be
				// overwritten?" — the list is read from the campaign at that moment (and kept up to
				// date after every run). Unticking hides it again and takes the answer out of the
				// next run, exactly as the label above says.
				$( '#wiwcc-update-current' ).on( 'change', function () {
					var on = $( this ).is( ':checked' );
					show( 'wiwcc-slot-picker', on );
					result( 'wiwcc-slot-result', '', false );
					if ( on && ! document.querySelector( '#wiwcc-slot-rows .wi-woo-cta-slot' ) ) {
						loadChoices();
					}
				} );

				// #CTA-bildchen (2026-10-08, Tobias): die zwei Bildchen sind Radiogruppen; sie
				// setzen die versteckten Schalter, die der Payload liest (wiwcc-card-short /
				// wiwcc-sticky). So bleiben Payload und Server unveraendert — nur die Frage ist
				// jetzt eine, die man ansehen kann.
				$( '#wiwcc-step-card .wi-woo-cta-card input' ).on( 'change', function () {
					var val = String( $( this ).val() || '' );
					$( '#wiwcc-card-short' ).prop( 'checked', 'short' === val );
					$( '#wiwcc-step-card .wi-woo-cta-card' ).removeClass( 'is-chosen' );
					$( this ).closest( '.wi-woo-cta-card' ).addClass( 'is-chosen' );
				} );
				$( '#wiwcc-step-sticky .wi-woo-cta-card input' ).on( 'change', function () {
					var val = String( $( this ).val() || '' );
					$( '#wiwcc-sticky' ).prop( 'checked', '1' === val );
					$( '#wiwcc-step-sticky .wi-woo-cta-card' ).removeClass( 'is-chosen' );
					$( this ).closest( '.wi-woo-cta-card' ).addClass( 'is-chosen' );
				} );
				// #eins-nach-dem-anderen: die zwei Karten sind die Antwort, kein verstecktes Feld —
				// die gewaehlte Karte wird sichtbar markiert (gleiches Muster wie card/sticky oben).
				$( '#wiwcc-step-ladder .wi-woo-cta-card input' ).on( 'change', function () {
					$( '#wiwcc-step-ladder .wi-woo-cta-card' ).removeClass( 'is-chosen' );
					$( this ).closest( '.wi-woo-cta-card' ).addClass( 'is-chosen' );
				} );

				$( '#wiwcc-replace' ).on( 'click', function () {
					buildOffer( true );
				} );

				$( '#wiwcc-reload' ).on( 'click', function ( e ) {
					e.preventDefault();
					window.location.reload();
				} );

				if ( ! wooActive ) {
					status( 'wiwcc-product-status', '' );
				} else if ( picked.length ) {
					// Label the products already stored on the campaign (name/SKU), so the host
					// sees what is on the offer instead of bare ids.
					$.post( ajaxUrl, { action: 'wi_woo_cta_coupon_products', nonce: nonce, ids: JSON.stringify( picked ) } )
						.done( function ( res ) {
							if ( ! res || ! res.success ) { return; }
							( ( res.data && res.data.products ) || [] ).forEach( function ( p ) {
								if ( p && p.id ) { labels[ p.id ] = p.name || ( '#' + p.id ); }
							} );
							renderPicked();
						} );
				}
				renderPicked();
				refreshShop();
				// #FUND-HANDTEST (2026-09-29): settle the initial state once — questions the campaign
				// already answered stay open, everything else waits for its turn.
				// #drei-wege: and let the conditioning block speak once for the way the stored
				// preset already picked, so the host sees the state before he presses anything.
				refreshSteps();
				analyzeNow();
			} )();
			</script>

			<?php 
/* wi-explainer-video-panel:start */
/*
 * #Erklaervideo (Tobias 2026-10-14): "mach einen Auftrag für ein Video von Webinar im
 * CTA, Woo-Upsell-CTA" — "das Video zeigt WooCommerce-Upsell im Live-Webinar-Raum".
 *
 * The host presses ONE button and gets a short clip that SHOWS what the WooCommerce
 * upsell CTA in the live room looks like — for him, for sales and for marketing.
 * "show instead of describe". Made by MiniMax-H3 through engy in the panel itself.
 *
 * Three things this block deliberately does NOT do: it is not a participant video, it
 * changes NOTHING in the room (no CTA, no coupon, no checkout — the panel next to it
 * keeps working exactly as it did), and it never pretends a clip is finished before
 * the provider says succeeded and a link is there.
 *
 * The whole path lives in inc/wi-explainer-video.php and is the SAME one the backend
 * agent, the Mini agent and the MCP connector walk (wi_explainer_video /
 * wi_explainer_video_status). No second request is built here.
 *
 * Without an engy key this block renders one honest sentence and no button — the
 * whole file degrades quietly (Haus-Stil function_exists()).
 */
$wi_explainer_available = function_exists( 'wi_explainer_video_provider_available' ) && wi_explainer_video_provider_available();
$wi_explainer_state = ( function_exists( 'wi_explainer_video_state_get' ) && $ID > 0 ? wi_explainer_video_state_get( (int) $ID ) : array() );
$wi_explainer_status = ( isset( $wi_explainer_state['status'] ) ? (string) $wi_explainer_state['status'] : '' );
$wi_explainer_notice = ( isset( $wi_explainer_state['notice'] ) ? (string) $wi_explainer_state['notice'] : '' );
$wi_explainer_url = ( isset( $wi_explainer_state['url'] ) ? (string) $wi_explainer_state['url'] : '' );
$wi_explainer_task = ( isset( $wi_explainer_state['task_id'] ) ? (string) $wi_explainer_state['task_id'] : '' );
$wi_explainer_prompt = ( isset( $wi_explainer_state['prompt'] ) && '' !== trim( (string) $wi_explainer_state['prompt'] ) ? (string) $wi_explainer_state['prompt'] : (( function_exists( 'wi_explainer_video_default_prompt' ) ? wi_explainer_video_default_prompt() : '' )) );
$wi_explainer_seconds = ( isset( $wi_explainer_state['seconds'] ) && (int) $wi_explainer_state['seconds'] > 0 ? (int) $wi_explainer_state['seconds'] : (( defined( 'WI_EXPLAINER_VIDEO_DEFAULT_SECONDS' ) ? (int) WI_EXPLAINER_VIDEO_DEFAULT_SECONDS : 6 )) );
$wi_explainer_rate = ( function_exists( 'wi_explainer_video_price_per_second' ) ? wi_explainer_video_price_per_second() : 0.03 );
$wi_explainer_langs = ( defined( 'WI_EXPLAINER_VIDEO_MIN_SECONDS' ) ? (int) WI_EXPLAINER_VIDEO_MIN_SECONDS : 4 );
$wi_explainer_lange = ( defined( 'WI_EXPLAINER_VIDEO_MAX_SECONDS' ) ? (int) WI_EXPLAINER_VIDEO_MAX_SECONDS : 15 );
?>
			<details class="wi-explainer" id="wi-explainer-panel"
				data-ajax-url="<?php 
echo esc_url( admin_url( 'admin-ajax.php' ) );
?>"
				data-nonce="<?php 
echo esc_attr( wp_create_nonce( 'webinarignition_ajax_nonce' ) );
?>"
				data-campaign="<?php 
echo esc_attr( (string) $ID );
?>"
				data-rate="<?php 
echo esc_attr( (string) $wi_explainer_rate );
?>"
				data-task="<?php 
echo esc_attr( $wi_explainer_task );
?>"
				data-pending="<?php 
echo esc_attr( ( in_array( $wi_explainer_status, array('queued', 'running'), true ) ? '1' : '0' ) );
?>">
				<summary class="wi-explainer-summary">
					<h4 class="wi-explainer-title"><?php 
esc_html_e( 'Explainer clip: the WooCommerce offer in the room', 'webinar-ignition' );
?></h4>
					<span class="wi-explainer-sub"><?php 
esc_html_e( 'One clip that shows what the offer in your live room looks like — for you, sales and marketing.', 'webinar-ignition' );
?></span>
				</summary>
				<div class="wi-explainer-body">
					<?php 
if ( !$wi_explainer_available ) {
    ?>
						<?php 
    // No key: say it once, plainly, and offer nothing that cannot work. The
    // sentence names where the key goes (see wi_explainer_video_unavailable_notice()).
    ?>
						<div class="wi-explainer-state is-info" id="wiev-state">
							<span class="wi-explainer-dot"></span>
							<span class="wi-explainer-state-text" id="wiev-state-text"><?php 
    echo esc_html( ( function_exists( 'wi_explainer_video_unavailable_notice' ) ? wi_explainer_video_unavailable_notice() : __( 'This install has no engy key, so no clip can be created here.', 'webinar-ignition' ) ) );
    ?></span>
						</div>
					<?php 
} else {
    ?>
						<p class="wi-explainer-hint"><?php 
    esc_html_e( 'One description, one clip. The scene below is prefilled — change any word of it, or leave it as it is and press the button.', 'webinar-ignition' );
    ?></p>

						<div class="wi-explainer-line">
							<label for="wiev-prompt" class="wi-explainer-label"><?php 
    esc_html_e( 'What the clip should show', 'webinar-ignition' );
    ?></label>
							<textarea id="wiev-prompt" rows="5" class="wi-explainer-prompt"><?php 
    echo esc_textarea( $wi_explainer_prompt );
    ?></textarea>
						</div>

						<div class="wi-explainer-line">
							<label for="wiev-seconds" class="wi-explainer-label"><?php 
    esc_html_e( 'Length', 'webinar-ignition' );
    ?></label>
							<select id="wiev-seconds">
								<?php 
    foreach ( array(
        4,
        5,
        6,
        8,
        10,
        12,
        15
    ) as $wi_explainer_len ) {
        if ( $wi_explainer_len < $wi_explainer_langs || $wi_explainer_len > $wi_explainer_lange ) {
            continue;
        }
        ?>
									<option value="<?php 
        echo esc_attr( (string) $wi_explainer_len );
        ?>" <?php 
        selected( $wi_explainer_seconds, $wi_explainer_len );
        ?>><?php 
        echo esc_html( sprintf( 
            /* translators: %d: number of seconds */
            __( '%d seconds', 'webinar-ignition' ),
            $wi_explainer_len
         ) );
        ?></option>
								<?php 
    }
    ?>
							</select>
							<?php 
    // The estimate stands NEXT to the length and follows the select: the
    // host sees what he is about to spend before he presses anything.
    ?>
							<span class="wi-explainer-cost">
								<?php 
    echo esc_html( sprintf( 
        /* translators: %s: estimated price in US dollars */
        __( 'about $%s at the provider\'s per-second price', 'webinar-ignition' ),
        number_format( (float) $wi_explainer_rate * max( 1, (int) $wi_explainer_seconds ), 2 )
     ) );
    ?>
							</span>
						</div>

						<div class="wi-explainer-actions">
							<button type="button" class="button button-primary" id="wiev-create"><?php 
    esc_html_e( 'Create explainer clip', 'webinar-ignition' );
    ?></button>
							<button type="button" class="button" id="wiev-cancel" <?php 
    echo ( in_array( $wi_explainer_status, array('queued', 'running'), true ) ? '' : ' style="display:none;"' );
    ?>><?php 
    esc_html_e( 'Cancel clip', 'webinar-ignition' );
    ?></button>
							<button type="button" class="button" id="wiev-refresh" <?php 
    echo ( '' === $wi_explainer_task ? ' style="display:none;"' : '' );
    ?>><?php 
    esc_html_e( 'Check state', 'webinar-ignition' );
    ?></button>
							<span class="wi-explainer-status" id="wiev-hint"></span>
						</div>

						<?php 
    // The confirmation, inline and in the house's own words — never a browser
    // dialog. Money leaves the host's provider account, so he reads the price
    // and the storage fact at the moment he decides.
    ?>
						<div class="wi-explainer-confirm" id="wiev-confirm" style="display:none;">
							<span class="wi-explainer-confirm-text" id="wiev-confirm-text"></span>
							<button type="button" class="button button-primary" id="wiev-confirm-yes"><?php 
    esc_html_e( 'Yes, create it', 'webinar-ignition' );
    ?></button>
							<button type="button" class="button" id="wiev-confirm-no"><?php 
    esc_html_e( 'Cancel', 'webinar-ignition' );
    ?></button>
						</div>

						<div class="wi-explainer-state <?php 
    echo esc_attr( ( function_exists( 'wi_explainer_video_status_tone' ) ? wi_explainer_video_status_tone( $wi_explainer_status ) : 'is-info' ) );
    ?>" id="wiev-state">
							<span class="wi-explainer-dot"></span>
							<span class="wi-explainer-state-text" id="wiev-state-text">
								<strong id="wiev-state-label"><?php 
    echo esc_html( ( function_exists( 'wi_explainer_video_status_label' ) ? wi_explainer_video_status_label( $wi_explainer_status ) : '' ) );
    ?></strong>
								<span id="wiev-state-notice"><?php 
    echo esc_html( $wi_explainer_notice );
    ?></span>
							</span>
						</div>

						<?php 
    // The finished clip. Tone by CLICK only — no autoplay, ever: the console is
    // often open next to a live room. preload="metadata" so nothing is fetched
    // until the host really looks at it.
    ?>
						<div class="wi-explainer-video" id="wiev-video-wrap" <?php 
    echo ( '' === $wi_explainer_url ? ' style="display:none;"' : '' );
    ?>>
							<video id="wiev-video" controls preload="metadata" width="520">
								<?php 
    if ( '' !== $wi_explainer_url ) {
        ?>
									<source src="<?php 
        echo esc_url( $wi_explainer_url );
        ?>" type="video/mp4">
								<?php 
    }
    ?>
								<?php 
    esc_html_e( 'Your browser cannot play this clip. The link below opens it directly.', 'webinar-ignition' );
    ?>
							</video>
							<p class="wi-explainer-link">
								<a href="<?php 
    echo esc_url( ( '' !== $wi_explainer_url ? $wi_explainer_url : '#' ) );
    ?>" id="wiev-download" target="_blank" rel="noopener noreferrer"><?php 
    esc_html_e( 'Open the clip in a new tab', 'webinar-ignition' );
    ?></a>
								<span class="wi-explainer-expiry"><?php 
    esc_html_e( 'This link works for 24 hours. Checking the state again returns a fresh one.', 'webinar-ignition' );
    ?></span>
							</p>
						</div>
					<?php 
}
?>

					<?php 
// The privacy fact stands in the panel, not only in a prompt rule: the clip
// and its description are stored by the provider, and engy's own documentation
// says video is NOT covered by zero data retention (Tobias 2026-10-14).
?>
					<p class="wi-explainer-privacy"><?php 
echo esc_html( ( function_exists( 'wi_explainer_video_privacy_notice' ) ? wi_explainer_video_privacy_notice() : '' ) );
?></p>
					<?php 
// Honest limit, said once: a generated clip is a scene, not a screen
// recording of this console — nothing here promises the real product.
?>
					<p class="wi-explainer-note"><?php 
esc_html_e( 'The clip is generated, so prices, product names and labels in it are illustrative — it shows how the offer looks and feels, not your store\'s exact pixels or real data. Nothing in your live room changes because of it.', 'webinar-ignition' );
?></p>
				</div>
			</details>

			<style>
				.wi-explainer{background:#fdfbf6;border:1px solid rgba(230,79,29,.16);border-radius:8px;padding:12px 16px;margin:0 0 18px;}
				.wi-explainer-summary{cursor:pointer;list-style:none;outline:none;}
				.wi-explainer-summary::-webkit-details-marker{display:none;}
				.wi-explainer-summary::before{content:"\25B8";display:inline-block;width:14px;color:#e64f1d;}
				.wi-explainer[open]>.wi-explainer-summary::before{content:"\25BE";}
				.wi-explainer h4.wi-explainer-title{display:inline;margin:0;font-size:12px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#6b5c50;}
				.wi-explainer-sub{display:block;margin:2px 0 0 14px;color:#3c2f26;}
				.wi-explainer-body{padding:10px 0 4px 14px;max-width:760px;}
				.wi-explainer-hint{margin:0 0 12px;color:#6b5c50;}
				.wi-explainer-line{margin:0 0 12px;}
				.wi-explainer-label{display:block;font-weight:600;margin-bottom:4px;}
				.wi-explainer-prompt{width:100%;max-width:720px;font-family:inherit;}
				.wi-explainer-cost{margin-left:8px;color:#6b5c50;font-size:12px;}
				.wi-explainer-actions{display:flex;align-items:center;gap:10px;margin:0 0 10px;}
				.wi-explainer-status{color:#50575e;font-size:12px;}
				.wi-explainer-confirm{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:0 0 12px;padding:8px 10px;background:#fcf0f0;border-left:3px solid #b32d2e;}
				.wi-explainer-confirm-text{flex:1 1 320px;color:#1d2327;font-size:13px;}
				.wi-explainer-state{display:flex;gap:8px;align-items:baseline;margin:0 0 10px;padding:8px 10px;background:#f9f6ee;border:1px solid rgba(230,79,29,.16);border-radius:6px;}
				.wi-explainer-dot{flex:0 0 auto;display:inline-block;width:8px;height:8px;border-radius:50%;background:#c3c4c7;transform:translateY(-1px);}
				.wi-explainer-state.is-good .wi-explainer-dot{background:#00844a;}
				.wi-explainer-state.is-bad .wi-explainer-dot{background:#b32d2e;}
				.wi-explainer-state.is-good .wi-explainer-state-text{color:#00844a;font-weight:600;}
				.wi-explainer-state.is-bad .wi-explainer-state-text{color:#b32d2e;font-weight:600;}
				.wi-explainer-state-text{font-size:13px;}
				.wi-explainer-video{margin:0 0 12px;}
				.wi-explainer-video video{display:block;width:100%;max-width:520px;height:auto;background:#000;border-radius:6px;}
				.wi-explainer-link{margin:6px 0 0;font-size:12px;}
				.wi-explainer-expiry{display:block;color:#6b5c50;}
				.wi-explainer-privacy{margin:10px 0 4px;padding:8px 10px;background:#f9f6ee;border-left:3px solid #e64f1d;color:#3c2f26;font-size:12px;}
				.wi-explainer-note{margin:0;color:#6b5c50;font-size:12px;}
			</style>
			<script>
			( function () {
				var panel = document.getElementById( 'wi-explainer-panel' );
				if ( ! panel || ! window.jQuery ) { return; }
				var $ = window.jQuery;
				var ajaxUrl  = panel.getAttribute( 'data-ajax-url' );
				var nonce    = panel.getAttribute( 'data-nonce' );
				var campaign = panel.getAttribute( 'data-campaign' );
				var rate     = parseFloat( panel.getAttribute( 'data-rate' ) ) || 0.03;
				var timer    = null;

				function el( id ) { return document.getElementById( id ); }

				function hint( text ) {
					var node = el( 'wiev-hint' );
					if ( node ) { node.textContent = text || ''; }
				}

				// One renderer for every answer (submit and read) — the server sends ONE shape,
				// so the panel never has to guess which of two payloads it got.
				function render( data ) {
					data = data || {};
					var state = el( 'wiev-state' );
					var label = el( 'wiev-state-label' );
					var notice = el( 'wiev-state-notice' );
					if ( label ) { label.textContent = data.label || ''; }
					if ( notice ) { notice.textContent = data.notice || ''; }
					if ( state ) {
						state.className = 'wi-explainer-state ' + ( data.tone || 'is-info' );
					}
					// #FUND-N2 (Prüfer 2026-10-14): the button follows the task_id BOTH ways. It was
					// only ever shown, never hidden — after a cancel (the state carries no task any
					// more) the panel kept a "Check state" with nothing left to ask about, and its
					// click answered "No clip was started for this webinar yet.", overwriting the
					// honest sentence the cancel had just written.
					var refresh = el( 'wiev-refresh' );
					if ( refresh ) { refresh.style.display = data.task_id ? '' : 'none'; }

					// #FUND5: "Cancel clip" is offered only while the clip is really on its way —
					// the server answers "poll": true exactly then (queued or running). Once it is
					// finished or gone, deleting it is a different decision and belongs to the host,
					// not to a leftover button.
					var cancelBtn = el( 'wiev-cancel' );
					if ( cancelBtn ) { cancelBtn.style.display = data.poll ? '' : 'none'; }

					var wrap = el( 'wiev-video-wrap' );
					var video = el( 'wiev-video' );
					var link = el( 'wiev-download' );
					if ( data.url ) {
						// A link that is not already in the player: set it, then load. Never
						// autoplay — tone starts only when the host presses play.
						if ( video && video.getAttribute( 'data-src' ) !== data.url ) {
							video.setAttribute( 'data-src', data.url );
							var source = video.querySelector( 'source' );
							if ( ! source ) {
								source = document.createElement( 'source' );
								source.setAttribute( 'type', 'video/mp4' );
								video.appendChild( source );
							}
							source.setAttribute( 'src', data.url );
							try { video.load(); } catch ( e ) {}
						}
						if ( link ) { link.setAttribute( 'href', data.url ); }
						if ( wrap ) { wrap.style.display = ''; }
					}

					if ( data.poll ) {
						// It is queued or running: ask again every 15 seconds while the host has
						// this panel open. Nothing is spent by looking.
						schedule( 15000 );
					} else {
						stop();
					}
				}

				function stop() {
					if ( timer ) { window.clearTimeout( timer ); timer = null; }
				}

				function schedule( ms ) {
					stop();
					timer = window.setTimeout( function () { read(); }, ms );
				}

				function failure( xhr ) {
					var body = xhr && xhr.responseJSON ? xhr.responseJSON : null;
					var data = body && body.data ? body.data : {};
					// #FUND1: "a clip is still running" is NOT a broken panel. When the server
					// answers an error WITH a running state (poll true), that state is drawn as it
					// is — label, tone and the honest sentence — and the loop keeps asking, so the
					// cancel button stays reachable and the host sees when his clip is done.
					if ( data.poll === true ) {
						render( data );
						hint( '' );
						return;
					}
					if ( data.notice || data.message ) {
						render( { label: '', notice: data.notice || data.message, tone: 'is-bad', task_id: data.task_id || '', url: data.url || '', poll: false } );
					} else {
						render( { label: '', notice: 'The request failed. Nothing was created.', tone: 'is-bad', poll: false } );
					}
					hint( '' );
				}

				function post( action, extra ) {
					return $.post( ajaxUrl, $.extend( { action: action, nonce: nonce, campaign_id: campaign }, extra || {} ) );
				}

				function read() {
					post( 'wi_explainer_video_status', {} )
						.done( function ( res ) { if ( res && res.success ) { render( res.data ); } } )
						.fail( failure );
				}

				function cost( seconds ) {
					var cents = ( rate * seconds );
					return '$' + cents.toFixed( 2 );
				}

				var seconds = el( 'wiev-seconds' );
				var create  = el( 'wiev-create' );
				var confirm = el( 'wiev-confirm' );
				var confirmText = el( 'wiev-confirm-text' );

				if ( seconds ) {
					seconds.addEventListener( 'change', function () {
						var costNode = panel.querySelector( '.wi-explainer-cost' );
						if ( costNode ) {
							costNode.textContent = costNode.textContent.replace( /\$[0-9]+\.[0-9]{2}/, cost( parseInt( seconds.value, 10 ) || 6 ) );
						}
					} );
				}

				if ( create ) {
					create.addEventListener( 'click', function () {
						var len = parseInt( seconds ? seconds.value : '6', 10 ) || 6;
						if ( confirmText ) {
							confirmText.textContent = 'Create a ' + len + '-second clip now? engy will be charged about ' + cost( len ) + ', and the clip and its description stay stored there until the task is deleted.';
						}
						if ( confirm ) { confirm.style.display = ''; }
					} );
				}

				var confirmNo = el( 'wiev-confirm-no' );
				if ( confirmNo ) {
					confirmNo.addEventListener( 'click', function () { if ( confirm ) { confirm.style.display = 'none'; } } );
				}

				var confirmYes = el( 'wiev-confirm-yes' );
				if ( confirmYes ) {
					confirmYes.addEventListener( 'click', function () {
						// One press of "yes" = one clip. A second click while the first request
						// is in flight must not spend twice, so the button is locked right here.
						confirmYes.disabled = true;
						if ( confirm ) { confirm.style.display = 'none'; }
						hint( 'starting…' );
						post( 'wi_explainer_video_submit', {
							prompt: el( 'wiev-prompt' ) ? el( 'wiev-prompt' ).value : '',
							seconds: parseInt( seconds ? seconds.value : '6', 10 ) || 6
						} )
							.done( function ( res ) {
								hint( '' );
								if ( res && res.success ) { render( res.data ); }
							} )
							.fail( failure )
							.always( function () { confirmYes.disabled = false; } );
					} );
				}

				var refresh = el( 'wiev-refresh' );
				if ( refresh ) { refresh.addEventListener( 'click', function () { hint( 'reading…' ); read(); hint( '' ); } ); }

				// #FUND5: stop the clip and get the money back — a task that is still queued costs
				// nothing to cancel (the provider only bills produced seconds). It is the button the
				// 429 answer sends the host to — but of the webinar that HOLDS the queued clip: in
				// the webinar that just got the 429 there is no clip, so the button is hidden there.
				// One press is one call, the same one the chat tool wi_explainer_video_cancel uses.
				var cancelBtn = el( 'wiev-cancel' );
				if ( cancelBtn ) {
					cancelBtn.addEventListener( 'click', function () {
						cancelBtn.disabled = true;
						hint( 'cancelling…' );
						post( 'wi_explainer_video_cancel', {} )
							.done( function ( res ) { hint( '' ); if ( res && res.success ) { render( res.data ); } } )
							.fail( failure )
							.always( function () { cancelBtn.disabled = false; } );
					} );
				}

				// A clip that was still queued or running when the console was last open keeps
				// going here: one read on load, then the loop above.
				if ( '1' === panel.getAttribute( 'data-pending' ) ) {
					read();
				}
			} )();
			</script>
			<?php 
/* wi-explainer-video-panel:end */
?>

			<div class="cta-new-implementation">

				<div id="cta-container">
					<!-- CTA Blocks will be injected here -->
				</div>

				<div class="btn-container-new">
					<button id="add-cta" class="button button-primary">+ Create New CTA</button>
					<button id="save-cta" class="button button-primary" style="background: #6bba40;"><?php 
echo wi_fa3_icon( 'save' );
?> 
						<span id="saveAirText"><?php 
esc_html_e( 'Save', 'webinar-ignition' );
?></span>
					</button>
				</div>
				
			</div>
		
		</div>
	</div>

</div>
</div>

<!-- Template for cloning (can be hidden or loaded via AJAX) -->

<script type="text/template" id="cta-template">
	<div class="additional_auto_action_item" data-cta-id="{{ctaId}}">
		<!-- <div class="airSwitchRight airSwitchOnTeepa">
			<p class="field switch">
				<input type="hidden" id="airToggle{{ctaId}}" name="airToggle{{ctaId}}" value="off">
				<label class="cb-enable airToggleO" for="airToggleOn{{ctaId}}" id="airToggleLableOn{{ctaId}}"><span>On</span></label>
				<label class="cb-disable airToggleO selected" id="airToggleLableOff{{ctaId}}"><span>Off</span></label>
			</p>
		</div> -->
		<div class="auto_action_header">
			<h4> CTA <span class="index_holder">{{ctaId}}</span>:
				<span class="cta_position_desc_holder">Sidebar</span>
				<span class="cta_position_desc_holder_comma"></span>
				<span class="auto_action_desc_holder"></span>
			</h4>
			<div class="wi-cta-header-actions">
				<button type="button" class="blue-btn-44 btn clone-cta" data-cta-id="{{ctaId}}" style="color:#FFF;">
					<?php 
echo wi_fa3_icon( 'copy' );
?> <span><?php 
esc_html_e( 'copy', 'webinar-ignition' );
?></span>
				</button>
				<button type="button" class="blue-btn btn remove_cta" style="color:#FFF;">
					<?php 
echo wi_fa3_icon( 'remove' );
?> <span><?php 
esc_html_e( 'delete', 'webinar-ignition' );
?></span>
				</button>
			</div>
			<?php 
echo wi_fa3_icon( 'arrow-up', array(
    'class' => 'icon-arrow-up',
    'em'    => '12px',
) );
?>
			<?php 
echo wi_fa3_icon( 'arrow-down', array(
    'class' => 'icon-arrow-down',
    'em'    => '12px',
    'attrs' => array(
        'style' => 'display: none;',
    ),
) );
?>
		</div>
		<div class="auto_action_body">
			<div class="airSwitch">
				<div class="airSwitchLeft">
					<div class="flex justify-left gap-3">
						<span class="airSwitchTitle">Display CTA in iFrame</span>
						
					</div>
				</div>

		<?php 
if ( is_plugin_active( 'advanced-iframe/advanced-iframe.php' ) || is_plugin_active( 'advanced-iframe-pro/advanced-iframe-pro.php' ) ) {
    ?>
				<div class="airSwitchRight">
					<p class="field switch wiCtaIframeSwitch">
						<input type="hidden" class="input-hidden-fields" id="isAdvaceIframeActive{{ctaId}}" value="1" />
						<input type="hidden" class="input-hidden-fields" id="wiCtaIframeToggle{{ctaId}}" value="off">
						<label for="wiCtaIframeToggleOn{{ctaId}}" id="wiCtaIframeToggleLabelOn{{ctaId}}" class="cb-enable wiCtaIframeToggleBtn ">
							<span>On</span></label>
						<label for="wiCtaIframeToggleOff{{ctaId}}" id="wiCtaIframeToggleLabelOff{{ctaId}}" class="cb-disable wiCtaIframeToggleBtn selected">
							<span>Off</span>
						</label>
					</p>
				</div>
			<?php 
} else {
    ?>
				<div class="airSwitchRight">
					<a href="<?php 
    echo esc_url( self_admin_url( 'plugin-install.php?tab=plugin-information&plugin=advanced-iframe' ) );
    ?>" 
						target="_blank" class="wi-advanced-iframe-btn">
						<?php 
    esc_html_e( 'Install Advanced Iframe', 'webinar-ignition' );
    ?>
					</a>
				</div>
				<input type="hidden" id="isAdvaceIframeActive{{ctaId}}" value="0" />


				<?php 
}
?>

				<br clear="all" />
			</div>
			<div class="airExtraOptions mt-20">
				<span class="airSwitchTitle"><?php 
esc_html_e( 'CTA Position', 'webinar-ignition' );
?></span>
				<span class="airSwitchInfo"><?php 
esc_html_e( 'If you select overlay, CTA section will cover your webinar video.', 'webinar-ignition' );
?></span>
				<div class="PositionRadiosForLiveWebinarCTAs{{ctaId}}">
					<input class="live_webinar_ctas_position_radios input-radio-fields" type="radio" id="OverlayPos{{ctaId}}" name="ctaPosition{{ctaId}}" value="overlay">
					<label class="live_webinar_ctas_position_label" id="OverlayLabel{{ctaId}}" for="OverlayPos{{ctaId}}"> <?php 
esc_html_e( 'Overlay', 'webinar-ignition' );
?></label>

					<input class="live_webinar_ctas_position_radios input-radio-fields" type="radio" id="TabPos{{ctaId}}" name="ctaPosition{{ctaId}}" value="outer">
					<label class="live_webinar_ctas_position_label" id="TabLabel{{ctaId}}" for="TabPos{{ctaId}}"><?php 
esc_html_e( 'Sidebar', 'webinar-ignition' );
?></label>
				</div>
			</div>
			<div class="airExtraOptions">
				<span class="airSwitchTitle"><?php 
esc_html_e( 'CTA/Tab name', 'webinar-ignition' );
?></span>
				<span class="airSwitchInfo"><?php 
esc_html_e( 'This is the tab name that is displayed on the sidebar...', 'webinar-ignition' );
?></span>
				<input type="text" style="margin-top: 10px;" placeholder="<?php 
esc_html_e( 'Ex: Default Title', 'webinar-ignition' );
?>" id="air_tab_copy{{ctaId}}" value="">
				<input type="hidden" class="input-hidden-fields" id="isTabNameAvailable{{ctaId}}" value="1" />
			</div>

			<details class="airSwitchInfo code-display wi-interaction-examples">
				<summary><?php 
esc_html_e( 'Interaktionsbeispiele', 'webinar-ignition' );
?></summary>
				<div class="wi-interaction-examples-content">
					<p><?php 
esc_html_e( 'Shortcode examples (need free plugin to work):', 'webinar-ignition' );
?></p>
					<code class="copy-code" data-code='[booking id="1"]'>[booking id="1"] needs any appointment/booking plugin</code><br>
					<code class="copy-code" data-code='[democracy id="1"]'>[democracy id="1"] needs free Democracy Poll plugin. Works nicely with the admin reload CTA function, to update results after all voted</code><br>
					<code class="copy-code" data-code='[wise-chat channel="Welcome to QA" collect_user_stats="0" allow_post_links="0" enable_twitter_hashtags="0" show_users="0" show_users_counter="1" user_name_prefix="Visitor" messages_limit="60" messages_order="" multiline_support="1" allow_change_text_color="0" enable_images_uploader="0" enable_attachments_uploader="0" theme="airflow" chat_height="90dvh"]'>[wise-chat channel="Welcome to QA" collect_user_stats="0" allow_post_links="0" enable_twitter_hashtags="0" show_users="0" show_users_counter="1" user_name_prefix="Visitor" messages_limit="60" messages_order="" multiline_support="1" allow_change_text_color="0" enable_images_uploader="0" enable_attachments_uploader="0" theme="airflow" chat_height="90dvh"] Needs free Wise Chat plugin. Not translated!</code>
					<p><?php 
esc_html_e( 'Hint: Above shortcodes needs to be loaded in iframe to work.', 'webinar-ignition' );
?></p>
						<br><br>
					<p><?php 
esc_html_e( 'External services examples:', 'webinar-ignition' );
?></p>
					<code class="copy-code" data-code='[advanced_iframe src="https://your-shop.example.com/checkout/?email={EMAIL}&amp;first_name={FIRSTNAME}&amp;last_name={LASTNAME}" width="100%" height="100%" transparency="true" use_shortcode_attributes_only="true" scrolling="auto"]'>[advanced_iframe src="https://your-shop.example.com/checkout/?email={EMAIL}&amp;first_name={FIRSTNAME}&amp;last_name={LASTNAME}" width="100%" height="100%" transparency="true" use_shortcode_attributes_only="true" scrolling="auto"] Replace the URL with your own checkout / order page — any provider that accepts name / e-mail as URL parameters works.</code>
						<br>
						<br>
					<code class="copy-code" data-code='[advanced_iframe src="https://www.digistore24.com/product/581652?quantity=1&email={EMAIL}&first_name={FIRSTNAME}&last_name={LASTNAME}&phone_no={PHONENUM}&aff=&affiliate=&voucher=" width="100%" height="100%" transparency="true" use_shortcode_attributes_only="true" scrolling="auto"]'>[advanced_iframe src="https://www.digistore24.com/product/581652?quantity=1&email={EMAIL}&first_name={FIRSTNAME}&last_name={LASTNAME}&phone_no={PHONENUM}&aff=&affiliate=&voucher=" width="100%" height="100%" transparency="true" use_shortcode_attributes_only="true" scrolling="auto"]</code>
						<br><br>
					<code class="copy-code" data-code='[advanced_iframe src="https://tawk.to/chat/60041d64a9a34e36b96d49b5/1es8166a2" width="100%" height="100%" transparency="true" use_shortcode_attributes_only="true" scrolling="auto"]'>[advanced_iframe src="https://tawk.to/chat/60041d64a9a34e36b96d49b5/1es8166a2" width="100%" height="100%" transparency="true" use_shortcode_attributes_only="true" scrolling="auto"] Do answer questions directly in their app. Needs an free https://www.tawk.to/ account. For little money they offer AI...</code>
						<br><br>
					<code class="copy-code" data-code='[advanced_iframe src="https://demo.webinarignition.com/checkout/?add-to-cart=296&alg_apply_coupon=50off" width="100%" height="100%" transparency="true" use_shortcode_attributes_only="true" scrolling="auto"]'>[advanced_iframe src="https://demo.webinarignition.com/checkout/?add-to-cart=296&alg_apply_coupon=50off" width="100%" height="100%" transparency="true" use_shortcode_attributes_only="true" scrolling="auto"] No URL parameter needed we handover name / email. If WebinarIgnition and WooCommerce are on the same domain, the fields are filled automatically. Other cases need a same site tweak see KB.</code>
						<br><br>
					<p><?php 
esc_html_e( 'External interaction services examples:', 'webinar-ignition' );
?></p>
					<code class="copy-code" data-code='[advanced_iframe src="https://tidycal.com/hajocampfiremarketing/strategiegespraech-webinar-45min-wi-m8ejqn2?email={EMAIL}&name={FIRSTNAME}&lastname={LASTNAME}&phone={PHONENUM}" width="100%" height="100%" transparency="true" use_shortcode_attributes_only="true" scrolling="auto"]'>[advanced_iframe src="https://tidycal.com/hajocampfiremarketing/strategiegespraech-webinar-45min-wi-m8ejqn2?email={EMAIL}&name={FIRSTNAME}&lastname={LASTNAME}&phone={PHONENUM}" width="100%" height="100%" transparency="true" use_shortcode_attributes_only="true" scrolling="auto"] Tidycal.com link. Hint: Keep text short.</code>
						<br>
					<code class="copy-code" data-code='[advanced_iframe src="https://calendly.com/your-meeting-link?name={FIRSTNAME}%20{LASTNAME}&email={EMAIL}&a1={PHONENUM}&a2=&a3=" width="100%" height="100%" transparency="true" use_shortcode_attributes_only="true" scrolling="auto"]'>[advanced_iframe src="https://calendly.com/your-meeting-link?name={FIRSTNAME}%20{LASTNAME}&email={EMAIL}&a1={PHONENUM}&a2=&a3=" width="100%" height="100%" transparency="true" use_shortcode_attributes_only="true" scrolling="auto"] calendly.com. Hint: Keep text short.</code>
						<br>
				</div>
			</details>
			<span class="airSwitchInfo code-display special">
				<a href="https://webinarignition.tawk.help/article/sell-anything-inside-webinar" target="_blank" >Handbook: Sell, interact inside Webinar</a>
			</span>
			<textarea id="aircodyEditor{{ctaId}}" name="cta_response_{{ctaId}}" class="wi-lazy-wpeditor wp-editor-area form-control wi-cta-content-textarea" data-wi-lazy-editor="1" data-wi-editor-profile="cta" rows="8" placeholder="<?php 
esc_attr_e( 'Write your CTA content (HTML or shortcodes)', 'webinar-ignition' );
?>" style="width:100%;min-height:160px;"></textarea>

			<div style="margin-top: 10px;display:flex;">
				<p class="wi-heading" ><?php 
esc_html_e( 'Supported Placeholder:', 'webinar-ignition' );
?> <?php 
wiShowTooltip( 'The placeholder are available in the editor above. See "Insert Placeholder" drop-down.' );
?></p>
			</div>
			<?php 
echo '{EMAIL}: ' . esc_html__( 'Lead Email, ', 'webinar-ignition' ) . '{FIRSTNAME}: ' . esc_html__( 'Lead First Name, ', 'webinar-ignition' ) . '{LASTNAME}: ' . esc_html__( 'Lead Last Name, ', 'webinar-ignition' ) . '{PHONENUM}: ' . esc_html__( 'Lead Phone, ', 'webinar-ignition' ) . '{FULLNAME}: ' . esc_html__( 'Lead Full Name', 'webinar-ignition' );
?>

			<div class="flex items-center gap-3 mt-20 wi-grid-item-heading">
				<img src="<?php 
echo esc_url( WEBINARIGNITION_URL . 'images/hand.svg' );
?>" />
				<p class="wi-heading"><?php 
esc_html_e( 'Button Settings', 'webinar-ignition' );
?> </p>
			</div>
			<div class="flex gap-15 wi-cta-btn-wrap">
				<div class="airExtraOptions">
					<div class="flex justify-left gap-3">
						<span class="airSwitchTitle">
							<?php 
echo esc_html__( 'Text', 'webinar-ignition' );
?>
						</span>
						<?php 
wiShowTooltip( 'This is the text that will be displayed on the call to action button.' );
?>
					</div>
					<input type="text" style="margin-top: 10px;" placeholder="<?php 
esc_html_e( 'Ex: Click Here To Download Your Copy', 'webinar-ignition' );
?>" id="air_btn_copy{{ctaId}}" value="">
				</div>

				<div class="airExtraOptions">
					<div class="flex justify-left gap-3">
						<span class="airSwitchTitle"><?php 
esc_html_e( 'URL', 'webinar-ignition' );
?></span>
						<?php 
wiShowTooltip( 'This is the url the button goes to (leave blank if you don\'t want the button to appear).' );
?>
					</div>
					<input type="text" style="margin-top: 10px;" placeholder="<?php 
esc_html_e( 'Ex: http://yoursite.com/order-now', 'webinar-ignition' );
?>" id="air_btn_url{{ctaId}}" value="">
				</div>
				<div class="airExtraOptions">
					<div class="flex justify-left gap-3">
						<span class="airSwitchTitle"><?php 
esc_html_e( 'Color', 'webinar-ignition' );
?></span>
						<?php 
wiShowTooltip( 'This is the color of the call to action button.' );
?>
					</div>
					<?php 
$air_btn_color = ( !empty( $webinar_data->air_btn_color ) ? $webinar_data->air_btn_color : '#6BBA40' );
?>
					<input type="color" id="air_btn_color{{ctaId}}" name="air_btn_color{{ctaId}}" value="#205392">
				</div>
			</div>
			<div class="flex items-center gap-3 mt-20 wi-grid-item-heading">
				<img src="<?php 
echo esc_url( WEBINARIGNITION_URL . 'images/broadcast.svg' );
?>" />
				<p class="wi-heading"><?php 
esc_html_e( 'Broadcast Message Settings', 'webinar-ignition' );
?></p>
			</div>
			<div class="grid gap-15 wi-cta-btn-wrap wi-broadcast-wrap">
				<div class="airExtraOptions console-if-overlay-container{{ctaId}}">
					<div class="flex justify-left gap-3">
						<span class="airSwitchTitle"><?php 
esc_html_e( ' Background Transparency', 'webinar-ignition' );
?></span>
						<?php 
wiShowTooltip( 'Set BG transparancy from 0 to 100, where 100 - totally transparent' );
?>
					</div>

					<!-- <span class="airSwitchInfo"><?php 
esc_html_e( 'Set BG transparancy from 0 to 100, where 100 - totally transparent', 'webinar-ignition' );
?></span> -->
					<input type="text" style="margin-top: 10px;" placeholder="<?php 
esc_attr_e( 'Ex: 10', 'webinar-ignition' );
?>" id="air_broadcast_message_bg_transparency{{ctaId}}" value="">
				</div>
				<div class="airExtraOptions console-if-outer-container{{ctaId}}">
					<div class="flex justify-left gap-3">
						<span class="airSwitchTitle"><?php 
esc_html_e( ' Background Transparency', 'webinar-ignition' );
?></span>
						<?php 
wiShowTooltip( 'Set BG transparancy from 0 to 100, where 100 - totally transparent' );
?>
					</div>

					<span class="not-applicable"><?php 
esc_html_e( 'No BG transparency is applicable for sidebar CTA', 'webinar-ignition' );
?></span>
					<!-- <span class="airSwitchInfo"><?php 
esc_html_e( 'Set BG transparancy from 0 to 100, where 100 - totally transparent', 'webinar-ignition' );
?></span> -->
					<input type="hidden" class="input-hidden-fields" style="margin-top: 10px;" id="air_broadcast_message_bg_transparency{{ctaId}}" value="0">
				</div>
				<div class="airExtraOptions console-if-overlay-container{{ctaId}}">

					<div class="flex justify-left gap-3">
						<span class="airSwitchTitle"><?php 
esc_html_e( 'Width', 'webinar-ignition' );
?></span>
						<?php 
wiShowTooltip( esc_html__( 'Set maximum width for default CTA section. Pixel and percentage are available (e.g. 500px or 60%). Leave blank or set 0 if you want default CTA 60% width.', 'webinar-ignition' ) );
?>
					</div>


					<!-- <span class="airSwitchInfo"><?php 
esc_html_e( 'Set maximum width for default CTA section. Left blank or set 0 if you want to set CTA 60% width', 'webinar-ignition' );
?></span> -->
					<input type="text" style="margin-top: 10px;" placeholder="<?php 
esc_attr_e( 'Ex: 500px or 60%', 'webinar-ignition' );
?>" id="air_broadcast_message_width{{ctaId}}" value="">
				</div>
				<div class="airExtraOptions console-if-outer-container{{ctaId}}">

					<div class="flex justify-left gap-3">
						<span class="airSwitchTitle"><?php 
esc_html_e( 'Width', 'webinar-ignition' );
?></span>
						<?php 
wiShowTooltip( esc_html__( 'Set maximum width for default CTA section. Pixel and percentage are available (e.g. 500px or 60%). Leave blank or set 0 if you want default CTA 60% width.', 'webinar-ignition' ) );
?>
					</div>

					<span class="not-applicable"><?php 
esc_html_e( 'No width is applicable for sidebar CTA', 'webinar-ignition' );
?></span>
					<!-- <span class="airSwitchInfo"><?php 
esc_html_e( 'Set maximum width for default CTA section. Left blank or set 0 if you want to set CTA 60% width', 'webinar-ignition' );
?></span> -->
					<input type="hidden" class="input-hidden-fields" style="margin-top: 10px;" id="air_broadcast_message_width{{ctaId}}" value="100%">
				</div>
				<div class="airExtraOptions console-if-overlay-container{{ctaId}}">
					<div class="flex justify-left gap-3">
						<span class="airSwitchTitle"><?php 
esc_html_e( 'Alignment', 'webinar-ignition' );
?></span>

						<?php 
wiShowTooltip( 'Set alignment for default CTA section. If not selected then center will be the default option.' );
?>
					</div>
					<?php 
include WEBINARIGNITION_PATH . 'templates/notices/go-pro-btn.php';
?>
				</div>
				<div class="airExtraOptions console-if-outer-container{{ctaId}}">
					<div class="flex justify-left gap-3">
						<span class="airSwitchTitle"><?php 
esc_html_e( 'Alignment', 'webinar-ignition' );
?></span>
						<?php 
wiShowTooltip( 'Set alignment for default CTA section. If not selected then center will be the default option.' );
?>
					</div>
					<span class="not-applicable"><?php 
esc_html_e( 'Broadcast Message Alignment Not Applicable on Sidebar CTA', 'webinar-ignition' );
?></span>
					<input class="live_webinar_ctas_alignment_radios" 
					<?php 
echo ( isset( $cta['box_alignment'] ) ? checked( $cta['box_alignment'], 'center', 'center' ) : '' );
?>
						type="checkbox" id="centerAlign{{ctaId}}" name="alignment" value="center">
				</div>
		</div>

		<div class="auto_action_footer wi-cta-footer-spacer" style="display: none;" aria-hidden="true"></div>
	</div>
</script>

<!-- Template for pro notice when free users try to add more CTAs -->
<script type="text/template" id="pro-cta-notice-template">
    <div class="additional_auto_action_item">
        <div class="additional_auto_action_item auto_action_item auto_action_item_active">
            <div class="auto_action_header">
                <h4>
                    <?php 
echo esc_html__( 'CTA ', 'webinar-ignition' );
?><span class="index_holder"></span>:
                    <span class="cta_position_desc_holder"></span>
                    <span class="cta_position_desc_holder_comma"></span>
                    <span class="auto_action_desc_holder"></span>
                    <?php 
echo wi_fa3_icon( 'arrow-up', array(
    'class' => 'icon-arrow-up',
    'em'    => '12px',
) );
?>
                    <?php 
echo wi_fa3_icon( 'arrow-down', array(
    'class' => 'icon-arrow-down',
    'em'    => '12px',
    'attrs' => array(
        'style' => 'display :none;',
    ),
) );
?>
                </h4>
            </div>
            <div class="auto_action_body">
                <?php 
include WEBINARIGNITION_PATH . 'templates/notices/pro-notice.php';
?>
            </div>
        </div>
    </div>
</script>