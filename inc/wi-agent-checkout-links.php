<?php
/**
 * WI Agent — Checkout link knowledge + probe layer (#P122).
 *
 * Before WI promises anything about a host's checkout link, it must know four things:
 * is this actually a checkout link and from which provider, can the URL be embedded in
 * an iframe (X-Frame-Options / CSP frame-ancestors), does the provider document a way to
 * prefill name/e-mail via URL parameters, and does the current licence allow prefilling
 * (Plus). This file owns that knowledge and the live embeddability probe; callers
 * (inc/wi-agent-chat.php, inc/wi-capability-kernel.php) only ever ask it — never guess or
 * append parameters on their own.
 *
 * Provider table keys 'digistore', 'woo' and 'url' intentionally match the long-standing
 * commerce-frame provider enum used elsewhere (WI_Capability_Kernel::sanitize_commerce_frame())
 * so wi_agent_checkout_build_url() resolves correctly when called with that same tag.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_agent_checkout_provider_table' ) ) {
	/**
	 * Known checkout / booking providers: how to recognise them, whether they are a paid
	 * checkout at all, and — only where a vendor documents it — which URL parameters
	 * prefill the buyer's name/e-mail. An empty 'prefill' array is a correct, honest
	 * answer ("this provider does not document that") — never guessed.
	 *
	 * ONLY URL PARAMETERS COUNT. A field a vendor only accepts as a hidden POST form
	 * field (PayPal's checkout button) or only when the session is CREATED via API
	 * (Stripe's hosted Checkout `customer_email`) is not a query parameter, so it must
	 * not be entered here as one — the row stays empty and the comment says why.
	 *
	 * The value is the parameter NAME as the vendor writes it, wrapper included where
	 * the vendor wraps it (ThriveCart: 'passthrough[customer_email]').
	 *
	 * The KEY is WI's own field name — and only these six exist:
	 *
	 *     email · first_name · last_name · full_name · phone · salutation
	 *
	 * (wi_agent_checkout_build_url() turns them into {EMAIL}, {FIRSTNAME}, {LASTNAME},
	 * {FULLNAME}, {PHONENUM} and {SALUTATION_CODE}, which wi_cta_get_placeholder_replacements()
	 * fills with the registrant's value — or, where the registration left it empty, the
	 * logged-in WordPress user's.) `salutation` is the ONE canonical field whose value is not
	 * passed through as stored but TRANSLATED (free text "Herr Dr." → the vendor's documented
	 * "Herr"/"Mr" mapped onto the form's own value `M`/`F`): see inc/wi-checkout-salutation.php.
	 * A documented vendor field WI holds NO
	 * VALUE for (company, street, zip, city, country, tax id …) is not entered here: the row
	 * would promise a value that does not exist and the parameter would go out empty. That is
	 * also why Digistore24's `title` is absent although the vendor documents it — with WI,
	 * {TITLE} is the WEBINAR title, not the buyer's academic title ("Prof."), and the two must
	 * never be confused.
	 *
	 * ------------------------------------------------------------------ CURRENCY + LANGUAGE
	 * (Tobias 2026-09-29: "a German webinar has to get a German checkout … with EUR.")
	 * A German participant must not land on an English order form priced in dollars. So every
	 * row carries two more honest answers, in the same form as 'prefill':
	 *
	 *   'currency' / 'language' => array()   the vendor documents NO such URL parameter.
	 *                                          The comment names what really sets it instead
	 *                                          (a product setting, the account's region, the
	 *                                          saved button) — never guessed into a parameter.
	 *
	 *   'currency' / 'language' => array(
	 *       'param'  => 'currency',            the parameter NAME the vendor writes
	 *       'sets'   => 'one sentence …',      what it changes, in words
	 *       'format' => 'language',            'language' = bare ISO-639-1 code (de);
	 *                                          'locale'   = the locale as stored (de_DE).
	 *                                          Only consulted where 'values' is empty.
	 *       'aliases'=> array( 'locale' ),     other documented spelling(s) of the SAME setting
	 *                                          (Freemius documents one option as `language | locale`).
	 *                                          A url that already carries one of them is left
	 *                                          alone — the host's own spelling always wins.
	 *       'values' => array( 'EUR', 'USD' ), the vendor's OWN list, spelled the way the
	 *                                          vendor spells it. These — and ONLY these — are
	 *                                          ever sent, so a campaign value the vendor does
	 *                                          not list is left out instead of being guessed
	 *                                          into an order form that then breaks.
	 *       'doc'    => 'https://…',           the source, one click away
	 *   )
	 *
	 * An entry with a 'param' but an empty 'values' is passed through as the campaign stores
	 * it (the vendor documents the parameter but no closed list). A currency entry is NEVER
	 * passed through unlisted: the code decides what the buyer is charged, so an unlisted
	 * code stays out. Empty campaign values always stay out too — WI never invents one.
	 *
	 * ------------------------------------------------------------------ AFFILIATE ID
	 * (Tobias 2026-09-29: "Und wenn jemand WI als Affiliate im Webinar verkaufen möchte … Er kann als
	 * Parameter eine Affiliate-ID eingeben.") Every row carries the SAME honest answer in the SAME
	 * form as 'currency' / 'language':
	 *
	 *   'affiliate' => array()                the vendor documents NO affiliate parameter for a
	 *                                         checkout link. The comment names what really carries
	 *                                         the attribution instead — never guessed into a
	 *                                         parameter that would silently do nothing.
	 *
	 *   'affiliate' => array(
	 *       'param' => 'aff',                 the parameter NAME the vendor writes
	 *       'sets'  => 'one sentence …',      what it attributes, in words
	 *       'doc'   => 'https://…',           the source, one click away
	 *   )
	 *
	 * The VALUE rule differs from language/currency on purpose: an affiliate ID is customer data
	 * the host typed (a number or a username), not a value out of a closed list — so there is
	 * nothing to validate against. It is percent-encoded and set into exactly ONE parameter
	 * (wi_agent_checkout_apply_affiliate_param()). Where the URL already carries that parameter —
	 * our own Freemius checkout link ships with `affiliate_user_id=0` — the entered ID REPLACES
	 * that value; a second, contradicting parameter is never appended next to it.
	 *
	 * @return array<string,array{
	 *   label:string,
	 *   hosts:string[],
	 *   is_checkout:bool,
	 *   prefill:array<string,string>,
	 *   prefill_doc:string,
	 *   currency:array{param?:string,sets?:string,format?:string,aliases?:string[],values?:string[],doc?:string},
	 *   language:array{param?:string,sets?:string,format?:string,aliases?:string[],values?:string[],doc?:string},
	 *   affiliate:array{param?:string,sets?:string,doc?:string},
	 *   token_param?:string,
	 *   embeddable:string,
	 *   emb_reason?:string  -- optional OWN sentence for the row; used VERBATIM when 'embeddable'
	 *                          came from a MEASUREMENT, not from a vendor page (see elopage)
	 * }>
	 */
	function wi_agent_checkout_provider_table() {
		static $table = null;
		if ( null !== $table ) {
			return $table;
		}

		$table = array(
			// #kalender (2026-10-08, Tobias): "dieses ganze WooCommerce muss auch ausgeschaltet sein,
			// wenn das jetzt zum Beispiel nur ein Kalender, Buchungskalenderanbieter ist. Dafür muss
			// dann aber eingeschaltet sein, findet deren Parameter. Hatten wir jetzt bei Michael,
			// dass der Nameparameter von uns nicht funktioniert hat, weil es nur ein Namensfeld gab."
			//
			// Ein Buchungskalender ist KEINE Kasse: er nimmt keinen Kauf an, hat keinen Preis, keinen
			// Gutschein und keinen Warenkorb. Deshalb steht er hier als eigener Anbieter mit
			// `is_checkout: false` — der Kernel hängt damit kein add-to-cart und kein wi_at an (die
			// Adresse geht byte-gleich hinaus), und die Oberfläche fragt nicht nach Produkt, Preis
			// oder Voucher. Seine PREFILL-Felder sind echte Namen, die der Kalender liest.
			//
			// Der Name: Calendly, Cal.com und TidyCal kennen je EIN Namensfeld und ein E-Mail-Feld —
			// kein getrenntes Vor-/Nachname. Genau der Fall, den Michael gemessen hat. Deshalb ist
			// `name` hier die richtige Angabe, nicht `first_name`/`last_name`.
			'calendly'            => array(
				'label'       => 'Calendly',
				'hosts'       => array( 'calendly.com' ),
				'is_checkout' => false,
				// source: https://help.calendly.com/hc/en-us/articles/223195488 (URL-Parameter
				// "name" und "email" füllen die Buchungsmaske vor).
				'prefill'     => array(
					'full_name' => 'name',
					'email'     => 'email',
				),
				'prefill_doc' => 'https://help.calendly.com/hc/en-us/articles/223195488',
				'embeddable'  => 'yes',
			),
			'calcom'              => array(
				'label'       => 'Cal.com',
				'hosts'       => array( 'cal.com' ),
				'is_checkout' => false,
				// source: https://cal.com/docs (Buchungsseite liest name und email als URL-Parameter).
				'prefill'     => array(
					'full_name' => 'name',
					'email'     => 'email',
				),
				'prefill_doc' => 'https://cal.com/docs',
				'embeddable'  => 'yes',
			),
			'tidycal'             => array(
				'label'       => 'TidyCal',
				'hosts'       => array( 'tidycal.com' ),
				'is_checkout' => false,
				'prefill'     => array(
					'full_name' => 'name',
					'email'     => 'email',
				),
				'prefill_doc' => 'https://tidycal.com/',
				'embeddable'  => 'yes',
			),
			// Legacy commerce-frame tag 'digistore' (WI_Capability_Kernel) — keep this key.
			'digistore'           => array(
				'label'       => 'Digistore24',
				'hosts'       => array( 'digistore24.com', 'checkout-ds24.com', 'digistore.com' ),
				'is_checkout' => true,
				// The article's "Pre-fill customer data" table names 15 fields; WI sends the five
				// whose value it actually holds (canonical names on the left, see
				// wi_agent_checkout_build_url()). Deliberately NOT sent, and why:
				//   title       the article means the CUSTOMER's academic title ("Prof."), while
				//               WI's {TITLE} is the WEBINAR title — mapping it would push the
				//               webinar name into the buyer's name line. Never mapped, on purpose.
				//               A registration value that carries a title ("Herr Dr.") is not
				//               swallowed either: it becomes a QUESTION for the host
				//               (inc/wi-checkout-salutation.php).
				//   company / street / street_number / city / state / zipcode / country / tax_id
				//               WI has no source for any of them: the registration form asks for
				//               name, e-mail, phone, salutation, reason and custom fields only, and
				//               the WordPress user profile holds none of them either.
				// source: https://help.digistore24.com/hc/en-us/articles/23640618463633-Pre-fill-order-form-with-GET-parameters
				'prefill'     => array(
					'email'      => 'email',
					'first_name' => 'first_name',
					'last_name'  => 'last_name',
					'phone'      => 'phone_no',
					// salutation (#salutation, 2026-09-30): the vendor's own article names the
					// parameter AND its two values per order-form language — "Anrede (Herr, Frau),
					// falls abgefragt" in the German article, "Salutation (Mr, Ms), if applicable"
					// in the English one. It is therefore mapped, not skipped: the value that may
					// go out is decided per lead by inc/wi-checkout-salutation.php (which also
					// owns the honest question when a value cannot be translated). No candidate
					// field is invented for it here — {SALUTATION_CODE} is the ONLY thing this
					// builder writes, never the free text of {SALUTATION} itself.
					'salutation' => 'salutation',
				),
				'prefill_doc' => 'https://help.digistore24.com/hc/en-us/articles/23640618463633-Pre-fill-order-form-with-GET-parameters',
				// source: same article, section "Pre-select currency" — the vendor's own list,
				// upper case as written there. A currency the list does not name is never sent.
				'currency'    => array(
					'param'  => 'currency',
					'sets'   => 'the currency the order form bills in (ISO 4217)',
					'values' => array( 'EUR', 'USD', 'CHF', 'GBP', 'MXN', 'ZAR', 'AUD', 'CAD', 'NZD', 'PLN' ),
					'doc'    => 'https://help.digistore24.com/hc/en-us/articles/23640618463633-Pre-fill-order-form-with-GET-parameters',
				),
				// source: same article, section "Pre-select language" — "Use ISO-639 language
				// codes", the table names these four.
				'language'    => array(
					'param'  => 'lang',
					'sets'   => 'the language the order form is displayed in (ISO 639-1)',
					'values' => array( 'de', 'en', 'fr', 'es' ),
					'doc'    => 'https://help.digistore24.com/hc/en-us/articles/23640618463633-Pre-fill-order-form-with-GET-parameters',
				),
				// source: same article, section "Pass affiliate ID" — the documented GET parameter
				// is `aff=AFFILIATE_ID` ("The specified affiliate ID is passed to the order form.").
				// That is the vendor's own pre-fill article, i.e. the very page this row's other
				// parameters come from; no second source and no guessed spelling.
				'affiliate'   => array(
					'param' => 'aff',
					'sets'  => 'the affiliate ID the order form attributes the sale to',
					'doc'   => 'https://help.digistore24.com/hc/en-us/articles/23640618463633-Pre-fill-order-form-with-GET-parameters',
				),
				'embeddable'  => 'unknown',
			),
			'freemius'            => array(
				'label'       => 'Freemius Checkout',
				'hosts'       => array( 'checkout.freemius.com' ),
				'is_checkout' => true,
				'prefill'     => array(
					'email'      => 'user_email',
					'first_name' => 'user_firstname',
					'last_name'  => 'user_lastname',
				),
				// A phone is NOT here on purpose (checked 2026-09-30): the buy-button page lists
				// user_email / user_firstname / user_lastname only — no phone parameter. WI holds
				// the participant's phone, but a guessed name would fill nothing, so nothing goes out.
				// source: https://freemius.com/help/documentation/checkout/integration/freemius-checkout-buy-button/
				'prefill_doc' => 'https://freemius.com/help/documentation/checkout/integration/freemius-checkout-buy-button/',
				// source: https://freemius.com/help/documentation/checkout/features/local-languages-currencies
				// ('currency', lower case as Freemius writes it) — 'auto' = geo-detection.
				// Multi-currency pricing has to be set up in the Freemius dashboard first; a
				// currency missing there is not accepted, which is why only the listed ones go out.
				'currency'    => array(
					'param'  => 'currency',
					'sets'   => 'the currency the checkout bills in (ISO 4217), "auto" = geo-detection',
					'values' => array( 'auto', 'usd', 'eur', 'gbp', 'cad', 'aud', 'ils', 'pln', 'chf', 'rsd' ),
					'doc'    => 'https://freemius.com/help/documentation/checkout/features/local-languages-currencies',
				),
				// source: same page, section "Language" — the hosted checkout's own example is
				// https://checkout.freemius.com/plugin/…/plan/…/?language=de.
				// `locale` is the documented SIBLING of `language`: it takes a FULL locale
				// (de_DE) instead of the bare code, and both are valid on the hosted checkout
				// (the localization changelog announces `locale` explicitly). WI sends
				// `language`, so ONE value shape — the bare ISO-639-1 code — serves every
				// provider in this table; the `locale=auto` WI already writes elsewhere
				// (inc/callback2.php, inc/wi-agent-model-route.php) is documented and stays.
				'language'    => array(
					'param'   => 'language',
					'sets'    => 'the language the checkout is displayed in (ISO 639-1), "auto" = browser/geo',
					// Freemius documents ONE option under two names: `language | locale`. A link
					// that already carries `locale` is therefore left exactly as it is — WI never
					// puts a second, contradicting language parameter next to the host's own.
					'aliases' => array( 'locale' ),
					'values'  => array( 'auto', 'en', 'es', 'fr', 'de', 'it', 'nl', 'hr', 'pl', 'he' ),
					'doc'     => 'https://freemius.com/help/documentation/checkout/features/local-languages-currencies',
				),
				// source: https://freemius.com/help/documentation/checkout/integration/freemius-checkout-buy-button/
				// — `affiliate_user_id` (number, OPTIONAL): "An optional user ID to associate purchases
				// generated through the checkout with their affiliate account." Hosted Checkout takes
				// every buy-button option as a URL parameter, so this is the parameter WI sets.
				// WI's OWN checkout link (the shipped example CTA) already carries this parameter as
				// `affiliate_user_id=0`; a real ID therefore REPLACES that value instead of becoming a
				// second parameter (see wi_agent_checkout_apply_affiliate_param()).
				'affiliate'   => array(
					'param' => 'affiliate_user_id',
					'sets'  => 'the affiliate account a purchase through this checkout is credited to',
					'doc'   => 'https://freemius.com/help/documentation/checkout/integration/freemius-checkout-buy-button/',
				),
				'embeddable'  => 'unknown',
			),
			'stripe_payment_link' => array(
				'label'       => 'Stripe Payment Link',
				'hosts'       => array( 'buy.stripe.com' ),
				'is_checkout' => true,
				'prefill'     => array(
					'email' => 'prefilled_email',
				),
				// The customization table names ONE prefill field (`prefilled_email`) — no name and
				// no phone (checked 2026-09-30). A Payment Link therefore gets the e-mail and stays
				// untouched in every other field, instead of a guessed `prefilled_name`.
				// source (2026-09-29 nachgeprüft — die alte Adresse /payment-links/url-parameters
				// leitet nicht mehr auf die Parameter-Tabelle): die Tabelle mit `prefilled_email`
				// steht im Abschnitt "Customize checkout with URL parameters" dieser Seite.
				'prefill_doc' => 'https://docs.stripe.com/payment-links/customize',
				// source: same page, table "Customize checkout with URL parameters" — `locale`
				// is a documented URL parameter of a Payment Link ("display your payment link in
				// a specific language for your customers regardless of their location"); the
				// example link there is …&prefilled_promo_code=20off&locale=de.
				// The values are the enum Stripe lists for the Checkout Session's locale
				// (https://docs.stripe.com/api/checkout/sessions/create.md, parameter `locale`),
				// hyphenated exactly as Stripe writes them.
				'language'    => array(
					'param'  => 'locale',
					'sets'   => 'the language the payment page is displayed in (IETF language tag)',
					'values' => array(
						'bg', 'cs', 'da', 'de', 'el', 'en', 'en-GB', 'es', 'es-419', 'et', 'fi',
						'fil', 'fr', 'fr-CA', 'hr', 'hu', 'id', 'it', 'ja', 'ko', 'lt', 'lv',
						'ms', 'mt', 'nb', 'nl', 'pl', 'pt', 'pt-BR', 'ro', 'ru', 'sk', 'sl',
						'sv', 'th', 'tr', 'vi', 'zh', 'zh-HK', 'zh-TW',
					),
					'doc'    => 'https://docs.stripe.com/payment-links/customize',
				),
				// Stays empty ON PURPOSE (checked 2026-09-29): Stripe documents NO currency URL
				// parameter for a Payment Link. The language of the price is a property of the
				// link: each link carries its own price currency, Adaptive Pricing converts to the
				// buyer's local currency automatically, and manual per-currency prices are
				// configured on the Price itself. `prefilled_amount` is an AMOUNT, not a currency
				// — appending a currency name would be invented and could break the page. (The
				// API's `currency` applies when the Session is CREATED, not to a finished URL.)
				'currency'    => array(),
				// Stays empty ON PURPOSE (checked 2026-09-29): Stripe documents NO affiliate
				// parameter for a Payment Link, and Stripe Payment Links have no affiliate
				// programme at all — the customization table ("Customize checkout with URL
				// parameters", https://docs.stripe.com/payment-links/customize) names prefilled
				// e-mail, promo code and locale, nothing that attributes a sale. A guessed name
				// would silently do nothing, so nothing is appended.
				'affiliate'   => array(),
				'embeddable'  => 'unknown',
			),
			// Hosted Stripe Checkout (die von der API erzeugte Session-Seite auf
			// checkout.stripe.com) hat KEINEN eigenen Tabelleneintrag und bleibt bewusst ohne
			// URL-Parameter: `customer_email` wird beim ERZEUGEN der Session per API gesetzt
			// (POST an /v1/checkout/sessions), nicht an die fertige Session-URL gehängt. Eine
			// zweite Stripe-Zeile nur für "auch leer" würde die Erkennung neu verdrahten, ohne
			// etwas zu können — deshalb steht die Begründung hier und nicht als Zeile.
			'calendly'            => array(
				'label'       => 'Calendly',
				'hosts'       => array( 'calendly.com' ),
				'is_checkout' => false,
				'prefill'     => array(
					'email'      => 'email',
					'first_name' => 'first_name',
					'last_name'  => 'last_name',
					'full_name'  => 'name',
				),
				// The phone is NOT here on purpose (checked 2026-09-30): Calendly documents it only
				// as `location=` ("if the phone number comes from the event's location") or as one of
				// the custom-question variables a1/a2/… — and WHICH of those is the phone depends on
				// the host's own event setup, which WI cannot see. A guessed index would type the
				// number into the wrong answer ("Resume review"), so nothing is appended.
				// source: https://calendly.com/help/how-to-pre-fill-invitee-information-in-your-calendly-link
				'prefill_doc' => 'https://calendly.com/help/how-to-pre-fill-invitee-information-in-your-calendly-link',
				// Stays empty ON PURPOSE (checked 2026-09-29): Calendly's help centre documents no
				// URL parameter for the booking page's language. It is a setting of the EVENT TYPE
				// itself — Scheduling page → event type → "Change invitee language"
				// (https://calendly.com/help/how-to-change-your-event-type-language, updated
				// 2026-08-24), and it is a fixed choice, not something a link can carry. The one
				// German invitee view therefore comes from the event type, never from WI.
				'language'    => array(),
				// Stays empty ON PURPOSE (checked 2026-09-29): the amount and its currency are set
				// where the payment is configured (Calendly's Stripe/PayPal settings or the
				// meeting package); no link parameter selects a currency. Calendly is not a
				// checkout at all in this table ('is_checkout' => false) — WI appends nothing.
				'currency'    => array(),
				// Stays empty ON PURPOSE: Calendly is not a checkout here, and its help centre
				// documents no affiliate parameter for a booking link. Nothing is appended.
				'affiliate'   => array(),
				'embeddable'  => 'unknown',
			),
			'copecart'            => array(
				'label'       => 'CopeCart',
				'hosts'       => array( 'copecart.com' ),
				'is_checkout' => true,
				// source: https://help-us.copecart.com/en/articles/9330330-how-do-i-pre-fill-fields-on-the-order-form
				// Only `first_name` is documented in TEXT (the article's example URL is
				// `…/checkout?first_name=John`). The rest of the field list in that article is a
				// screenshot, so it is deliberately NOT entered here: a name read off a picture is
				// not a documented parameter. Everything else is tried one at a time instead.
				'prefill'     => array(
					'first_name' => 'first_name',
				),
				// No e-mail and no phone here (checked 2026-09-30): the article shows only ONE
				// parameter in TEXT (`?first_name=John`); the field list itself is a screenshot, and
				// a name read off a picture is not a documented parameter. The parameters the article
				// does spell out besides that (`?state`, `?country`, `?Company_name`, `?Private_person`)
				// carry data WI does not hold — no address, no company — so they stay out too.
				'prefill_doc' => 'https://help-us.copecart.com/en/articles/9330330-how-do-i-pre-fill-fields-on-the-order-form',
				// source: https://help-eu.copecart.com/en/articles/9775664-how-to-customize-the-language-of-the-checkout-form
				// — "simply add the corresponding code snippet to the URL of the checkout page":
				// ?locale=en / ?locale=es / ?locale=fr / ?locale=de. Those four are the values
				// the article names, so those four are what WI will send.
				'language'    => array(
					'param'  => 'locale',
					'sets'   => 'the language the order form is displayed in',
					'values' => array( 'en', 'es', 'fr', 'de' ),
					'doc'    => 'https://help-eu.copecart.com/en/articles/9775664-how-to-customize-the-language-of-the-checkout-form',
				),
				// Stays empty ON PURPOSE (checked 2026-09-29): CopeCart documents no currency URL
				// parameter. The currency follows the ACCOUNT'S REGION — CopeCart EU bills in
				// Euro, CopeCart USA in US Dollar, CopeCart UAE in dirham/US dollar — and the
				// product; you pick the region in the account menu
				// (https://help-us.copecart.com/en/articles/9957392-currencies-at-copecart).
				// There is no country-based currency switch on a checkout link at all, so
				// appending one would be invented.
				'currency'    => array(),
				// source: https://help-eu.copecart.com/en/articles/9054312-start-with-copecart-as-affiliate
				// — "A CopeCart affiliate link looks like this: …PRODUCTID/checkout?affiliate_id=
				// AFFILIATEUSERNAME". The vendor's own affiliate link IS the checkout URL plus this
				// query parameter, so `affiliate_id` is the documented spelling (the other published
				// shape is a PATH variant, /products/{id}/p/{affiliate}/, which is not a query
				// parameter and must not be pasted into one). The value is the affiliate's USERNAME.
				'affiliate'   => array(
					'param' => 'affiliate_id',
					'sets'  => "the affiliate's username the checkout attributes the sale to",
					'doc'   => 'https://help-eu.copecart.com/en/articles/9054312-start-with-copecart-as-affiliate',
				),
				'embeddable'  => 'unknown',
			),
			'elopage'             => array(
				'label'       => 'elopage',
				// 'hosts' matches the host — and the host is only HALF the truth here: an elopage
				// checkout may run on elopage.com / myablefy.com, but measurably just as often on
				// the HOST'S OWN domain (`…/s/<shop>/<product>/payment`, e.g. sinnvoll-erziehen.de).
				// Every external provider collapses onto the legacy commerce-frame tag 'url'
				// anyway, so the appliers resolve the real provider from this list — and a checkout
				// on the host's own domain simply cannot resolve through it. It still WORKS,
				// because the prefill appender can be handed the resolved key directly; only the
				// auto-detection from a bare link stays blind there. Do NOT "fix" this by matching
				// every domain — that would claim every WordPress site is an elopage checkout.
				// Signatures (the payment page's own markup) would be the honest way; not built.
				'hosts'       => array( 'elopage.com', 'myablefy.com' ),
				'is_checkout' => true,
				// ------------------------------------------------------------------ PREFILL (MEASURED)
				// The ablefy help centre documents NO prefill parameter — neither in "Parameter
				// für Marketing-Tools" (Affiliate/Programm, Campaign-ID, Content-ID, UTM,
				// Zahlungsplan, Tickets, Order Bumps, Funnel, Coupon-Code, Bezahlseiten-Template)
				// nor anywhere else. The parameter is nevertheless THERE, and that is precisely
				// the case [[finding-checkout-parameters]] describes: the doc is silent, the
				// measurement decides — "documented first" is not "stop when the doc is empty".
				//
				// Measured 2026-10-02 on a real, public checkout (GET only — nothing submitted,
				// nothing entered, no purchase), and confirmed INSIDE A REAL FRAME and not only in
				// the HTML: first_name, last_name and email are filled SERVER-SIDE into the field's
				// own value attribute. EXACTLY these three fill. `phone`, `phone_no`, `full_name`,
				// `salutation`, `payer_email`, `payer_first_name`, `vorname`, `nachname`, `name`
				// and invented names fill NOTHING (each measured on its own). The street/house
				// no/zip/city/country fields exist on the page but take no parameter either, and
				// WI holds no value for them regardless. The checkout shows NEITHER a phone NOR a
				// salutation field — which is why 'phone' and 'salutation' are absent on purpose:
				// a row entry for them would promise a value the form has nowhere to put.
				//
				// The REVERSE direction is a different thing and NOT this row: `payer_email` /
				// `payer_first_name` / `payer_last_name` / `payer_phone` are what ablefy hands BACK
				// after the purchase into the host's own redirect URL (article "URL-Parameter nach
				// Verkauf übergeben") — they never fill a checkout. A name that travels OUT of the
				// form is not a parameter that fills it.
				//
				// prefill_doc carries the MEASUREMENT's own wording, not a help-centre URL: there
				// is no vendor page that states this parameter, and crediting a doc that says
				// nothing would be a claim one click can expose.
				'prefill'     => array(
					'first_name' => 'first_name',
					'last_name'  => 'last_name',
					'email'      => 'email',
				),
				'prefill_doc' => 'measured live 2026-10-02 on a public elopage/ablefy checkout (no vendor doc names this parameter — see the row comment)',
				// MEASURED (2026-10-02): `?locale=de` switches the order form's OWN field labels
				// to Vorname/Nachname/E-Mail in the delivered HTML; `?locale=en` leaves them
				// English. The help centre documents the same parameter for its own pages
				// (article "UseCase: Shop-Seiten in mehreren Sprachen bereitstellen"), and the live
				// measurement matches it. Only 'de' and 'en' were measured, so only those two ever
				// go out — a language the measurement does not cover is left out instead of
				// guessed, the same rule every currency follows.
				'language'    => array(
					'param'  => 'locale',
					'sets'   => 'the language the order form is displayed in (bare ISO-639-1 code)',
					'values' => array( 'de', 'en' ),
					'doc'    => 'measured live 2026-10-02 (see the row comment)',
				),
				// Stays empty ON PURPOSE: the currency is a PRODUCT / PAYMENT-PLAN setting inside
				// ablefy, and no currency URL parameter was measured or documented — appending one
				// would be invented and could break the order form the buyer is standing in front of.
				'currency'    => array(),
				// Stays empty ON PURPOSE: the help centre names an "Affiliate/Programm" marketing
				// parameter, but it is assembled inside the account's own Marketing-Tools and its
				// literal query-parameter spelling is NOT published (re-checked live 2026-10-01).
				// An unconfirmable spelling would look like attribution and might credit nobody.
				'affiliate'   => array(),
				// MEASURED NO (2026-10-01) — deliberately not 'unknown' any more: an 'unknown'
				// reads to host and agent as "not proven either way", but this was measured on
				// THREE public elopage/ablefy checkouts and none of them sends X-Frame-Options
				// or a CSP frame-ancestors directive, so the page itself WOULD render inside our
				// frame. What blocks the sale is the session cookie: `p_user-session-id` is set
				// WITHOUT `SameSite=None; Secure`, so in a third-party frame — our webinar room —
				// the browser withholds it and the order cannot be completed. A frame here would
				// show the buyer a working order form and then break at the exact moment he pays,
				// which is the one failure this whole file exists to prevent. elopage therefore
				// takes the button/redirect route — and that is no loss: on that route the
				// checkout is the first page in its own tab (its cookie is first-party, so it
				// works) AND it receives the measured prefill parameters above.
				// source: relay knowledge base entry "checkout-iframe-pro-anbieter"
				// (wi-node-ai-relay/src/knowledge/checkout-iframe-pro-anbieter.md, 30e0f95/be5e660).
				'embeddable'  => 'no',
				// Handed to the host and the agent VERBATIM instead of the generic
				// "documentation says no": no vendor page says "no", a measurement does.
				'emb_reason'  => 'measured 2026-10-01 on three public checkouts: no X-Frame-Options and no CSP frame-ancestors — but the session cookie p_user-session-id is set without SameSite=None; Secure, so inside our frame it is not sent and the buyer cannot complete the purchase. Button instead of frame — and the button carries the buyer\'s name and e-mail, which elopage does fill (measured 2026-10-02).',
			),
			'thrivecart'          => array(
				'label'       => 'ThriveCart',
				'hosts'       => array( 'thrivecart.com' ),
				'is_checkout' => true,
				// source: https://support.thrivecart.com/help/pre-fill-your-checkout-fields/
				// ThriveCart's documented keys (customer_firstname / customer_lastname /
				// customer_email) are NOT bare query parameters: they travel wrapped in
				// `passthrough[…]` — the vendor's own example is
				// `?passthrough[customer_name]=Edward%20Mann&passthrough[customer_email]=…`.
				// The wrapper belongs to the parameter NAME, so it is part of the value here.
				// The appenders percent-encode it (`passthrough%5Bcustomer_email%5D=…`), which
				// decodes to the documented form on ThriveCart's side.
				'prefill'     => array(
					'email'      => 'passthrough[customer_email]',
					'first_name' => 'passthrough[customer_firstname]',
					'last_name'  => 'passthrough[customer_lastname]',
					'phone'      => 'passthrough[customer_contactno]',
				),
				// The same key mapping lists customer_company, customer_address_line1 / _city /
				// _state / _zip / _country — WI holds none of them, so none is sent. `customer_name`
				// (a full name) is documented as well and is deliberately NOT added next to the two
				// specific fields: the checkout fields a host switched on decide which of them lands,
				// and the specific pair is the safer one (a full name in a first-name box is a wrong
				// field; less filled is better than a wrong value).
				// Tobias confirmed this himself on 2026-09-30: "A) ohne / damit eine Logik die vor
				// und nachname separated funktioniert." A checkout (or the host's own automation
				// behind it) that needs the two parts apart gets them apart — the full name stays
				// the job of a field that really is a full-name field (Calendly's `name`, from
				// {FULLNAME}, which carries a title typed into the salutation box as well).
				'prefill_doc' => 'https://support.thrivecart.com/help/pre-fill-your-checkout-fields/',
				// Stays empty ON PURPOSE (checked 2026-09-29): ThriveCart documents no currency
				// parameter at all — its own FAQ says the currency is a property of the checkout
				// ("You can set a single currency on your checkout as ThriveCart can not show a
				// currency based on their location"; set per product)
				// (https://support.thrivecart.com/help/what-currencies-do-you-support).
				'currency'    => array(),
				// Stays empty ON PURPOSE (checked 2026-09-29): the checkout language is a saved
				// LANGUAGE PROFILE assigned per product — "choosing the language for your
				// checkouts is super easy and handled under your Product settings > Options tab"
				// (https://support.thrivecart.com/help/creating-your-own-custom-language-translations,
				// updated 2025-11-27). No URL parameter is documented for it.
				'language'    => array(),
				// Stays empty ON PURPOSE (checked 2026-09-29): ThriveCart's own help centre names a
				// URL shaped `vendor.thrivecart.com/product-name/?affiliate=affiliateid` — but it
				// says in the same paragraph that this is the REDIRECT target and that using it
				// "will not assign the affiliate to the transaction"; the URL that really credits an
				// affiliate is the one from the affiliate dashboard
				// (https://support.thrivecart.com/help/the-complete-affiliate-setup-walkthrough).
				// Appending `affiliate=` to a checkout would therefore look like tracking and
				// silently credit nobody — worse than nothing. Nothing is appended.
				'affiliate'   => array(),
				'embeddable'  => 'unknown',
			),
			'paypal'              => array(
				'label'       => 'PayPal',
				'hosts'       => array( 'paypal.com', 'paypal.me' ),
				'is_checkout' => true,
				// Stays empty ON PURPOSE (checked 2026-09-29): PayPal prefills the buyer's data
				// only through the BUTTON form — hidden POST fields (first_name, last_name, email
				// …) inside the checkout form. That is a form submission, not a URL parameter, so
				// there is nothing WI may append to a link. A POST-only field must never be entered
				// as if it were a GET parameter.
				'prefill'     => array(),
				'prefill_doc' => '',
				// Stays empty ON PURPOSE (checked 2026-09-29): PayPal sets the currency of a
				// payment link/button in the SAVED BUTTON, not in the link — the help centre says
				// a changed button currency only arrives on the page after pasting the new button
				// code, and "You can't add foreign currencies on buttons on the same web page"
				// (https://www.paypal.com/us/cshelp/article/paypal-pay-links-and-button-troubleshooting-tips-ts2341).
				// The SDK script carries `&currency=USD`, but that configures the SCRIPT, not a
				// finished payment link WI could append to.
				'currency'    => array(),
				// source: same article, "Do pay links and buttons support manually added locales
				// in the button code?" — a documented QUERY parameter on the payment link:
				// "appending locale.x=fr_FR and country.x=", example
				// https://www.paypal.com/ncp/payment/…?locale.x=ja_JP&country.x=JP.
				// PayPal names no closed list of its own here (it points at the JS SDK's locale
				// codes), so the campaign's own locale travels through unchanged; an unknown code
				// is not an error on PayPal's side, it simply falls back to PayPal's default.
				'language'    => array(
					'param'  => 'locale.x',
					'sets'   => 'the language of the payment page (PayPal locale code, e.g. de_DE, ja_JP)',
					'format' => 'locale',
					'values' => array(),
					'doc'    => 'https://www.paypal.com/us/cshelp/article/paypal-pay-links-and-button-troubleshooting-tips-ts2341',
				),
				// Stays empty ON PURPOSE (checked 2026-09-29): PayPal credits an affiliate through
				// its own referral links/buttons (`?referrer_id=` … those resolve to a SAVED button
				// in the affiliate's account), not through a documented query parameter on a
				// finished payment link WI holds. The troubleshooting article this row already
				// quotes names `locale.x` and `country.x` and nothing that attributes a sale to an
				// affiliate, so nothing is appended.
				'affiliate'   => array(),
				'embeddable'  => 'unknown',
			),
			// Legacy commerce-frame tag 'woo' — WooCommerce checkout lives on the host's own
			// domain, so it is never matched by host detection (empty 'hosts'); this key only
			// exists so wi_agent_checkout_build_url( $url, 'woo', … ) resolves to "no params".
			//
			// 'prefill' stays empty ON PURPOSE — the "woo: no prefill parameters, ever" rule
			// (see the long comment in wi_agent_checkout_build_url()) is unchanged: WI hands
			// name/e-mail over on the same domain, or a same-site tweak does it; a URL
			// parameter is not the WooCommerce way, so WI never invents one.
			//
			// 'token_param' is NOT prefill. It carries the signed webinar token ({WI_AT}), so
			// the shop can tell "this buyer sits in webinar X" from a stranger with the link
			// (donate-the-coupon case). Signing it is Strang A's job (wi_bridge_token_build);
			// this file only records the parameter NAME. appending the literal
			// '{WI_AT}' is done by the caller (WI_Capability_Kernel::apply_commerce_frame()).
			'woo'                 => array(
				'label'       => 'WooCommerce',
				'hosts'       => array(),
				'is_checkout' => true,
				'prefill'     => array(), // depends entirely on the host's own site/extensions.
				'prefill_doc' => '',
				// Empty ON PURPOSE, same rule as 'prefill', and it does NOT change with this
				// task: the WooCommerce checkout lives on the host's OWN domain, so its currency
				// and language come from the shop's own settings (WooCommerce → Settings →
				// General → currency; the site locale). WI knows neither, must not guess either
				// into a shop it does not own, and therefore appends nothing here — ever.
				'currency'    => array(),
				'language'    => array(),
				// Empty ON PURPOSE, same rule as 'prefill' / 'currency' / 'language': the WooCommerce
				// checkout lives on the host's OWN domain and its affiliate attribution belongs to
				// whatever extension runs THERE (WooCommerce itself ships no affiliate parameter and
				// documents none). WI knows neither the shop nor its plugins, must not guess one into
				// a shop it does not own, and therefore appends nothing — ever.
				'affiliate'   => array(),
				'token_param' => 'wi_at',
				'embeddable'  => 'unknown',
			),
			// Legacy commerce-frame tag 'url' — host gave a link with no recognised provider.
			// The tag says nothing about the page behind it: EVERY external provider is collapsed
			// onto it (the chat/console path stores 'digistore' or 'url' only). Its own rows are
			// therefore empty, and the three appliers resolve the REAL provider from the URL's HOST —
			// and the three appliers resolve the REAL provider from the URL's HOST —
			// wi_agent_checkout_build_url() (prefill), _apply_market_params() (currency/language)
			// and _apply_affiliate_param() (affiliate) all do it the same way, so a recognised
			// link stored here reaches its documented parameters and an unrecognised one stays
			// byte-identical.
			'url'                 => array(
				'label'       => 'Unrecognised link',
				'hosts'       => array(),
				'is_checkout' => false,
				// Empty ON PURPOSE, same rule as the three below: see the comment on the row.
				'prefill'     => array(),
				'prefill_doc' => '',
				// Empty ON PURPOSE: an unrecognised link has no documented parameter of ours. The
				// builder resolves the REAL provider from the URL's host first (see
				// wi_agent_checkout_build_url() and wi_agent_checkout_apply_market_params()), so a
				// Stripe/CopeCart/ThriveCart/Calendly link the host stored under this tag still gets
				// its documented prefill, language and currency — and a link from a provider that
				// documents nothing gets nothing, instead of a guessed parameter.
				'currency'    => array(),
				'language'    => array(),
				// Empty ON PURPOSE: an unrecognised link has no documented parameter of ours. The
				// applier resolves the REAL provider from the URL's host first (see
				// wi_agent_checkout_apply_affiliate_param()), so a Digistore/Freemius/CopeCart link
				// the host stored under this tag still reaches its documented affiliate parameter —
				// and a link from a provider that documents nothing gets nothing, instead of a
				// guessed parameter that would silently credit nobody.
				'affiliate'   => array(),
				'embeddable'  => 'unknown',
			),
		);

		return $table;
	}
}

if ( ! function_exists( 'wi_agent_checkout_detect_provider' ) ) {
	/**
	 * Identify the provider behind a URL by its host, using wi_agent_checkout_provider_table().
	 *
	 * @param string $url URL to inspect.
	 * @return array|null Provider table row plus 'slug', or null when no known host matches.
	 */
	function wi_agent_checkout_detect_provider( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return null;
		}
		$parts = wp_parse_url( $url );
		$host  = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
		if ( '' === $host ) {
			return null;
		}
		foreach ( wi_agent_checkout_provider_table() as $slug => $row ) {
			if ( empty( $row['hosts'] ) || ! is_array( $row['hosts'] ) ) {
				continue;
			}
			foreach ( $row['hosts'] as $needle ) {
				$needle = strtolower( (string) $needle );
				if ( '' !== $needle && false !== strpos( $host, $needle ) ) {
					$row['slug'] = (string) $slug;
					return $row;
				}
			}
		}
		return null;
	}
}

if ( ! function_exists( 'wi_agent_checkout_is_booking_link' ) ) {
	/**
	 * Is this address a BOOKING link rather than a checkout (#kalender, 2026-10-08, Tobias)?
	 *
	 * Tobias: "dieses ganze WooCommerce muss auch ausgeschaltet sein, wenn das jetzt zum Beispiel
	 * nur ein Kalender, Buchungskalenderanbieter ist. Dafür muss dann aber eingeschaltet sein,
	 * findet deren Parameter."
	 *
	 * A booking page takes no purchase: no price, no cart, no voucher. Treating it as WooCommerce
	 * appended add-to-cart, a coupon and the signed token to an address that reads none of them.
	 * Two proofs, no guessing:
	 *
	 *   1. A KNOWN booking host (the provider table, is_checkout === false) — Calendly, Cal.com,
	 *      TidyCal. Measured, not inferred.
	 *   2. A host that names itself a booking service in its own address (calendly./cal.com/
	 *      tidycal./booking./termin/). This is the weaker signal and is used only to keep an
	 *      unknown booking page from being labelled a shop — it never PROMISES a parameter.
	 *
	 * @param string $url Address.
	 * @return bool
	 */
	function wi_agent_checkout_is_booking_link( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return false;
		}
		$row = wi_agent_checkout_detect_provider( $url );
		if ( is_array( $row ) && array_key_exists( 'is_checkout', $row ) && false === $row['is_checkout'] ) {
			return true;
		}
		$parts = wp_parse_url( $url );
		$host  = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
		$path  = isset( $parts['path'] ) ? strtolower( (string) $parts['path'] ) : '';
		if ( '' === $host ) {
			return false;
		}
		foreach ( array( 'calendly.', 'cal.com', 'tidycal.', 'youcanbook.me', 'savvycal.com', 'zcal.co', 'hubspot.com/meetings' ) as $needle ) {
			if ( false !== strpos( $host . $path, $needle ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_agent_checkout_looks_like_checkout_url' ) ) {
	/**
	 * Cheap, no-HTTP check: does this look like a checkout (or at least a commerce) link?
	 * Known providers answer from the table; unknown hosts fall back to a weak keyword scan
	 * so the agent still asks the live embeddability question, but never claims to *know*
	 * the provider when it does not.
	 *
	 * @param string $url URL to inspect.
	 * @return bool
	 */
	function wi_agent_checkout_looks_like_checkout_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return false;
		}
		$row = wi_agent_checkout_detect_provider( $url );
		if ( is_array( $row ) ) {
			return ! empty( $row['is_checkout'] );
		}
		$parts = wp_parse_url( $url );
		$host  = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
		$path  = isset( $parts['path'] ) ? strtolower( (string) $parts['path'] ) : '';
		if ( '' === $host ) {
			return false;
		}
		foreach ( array( 'checkout', 'buy', 'cart', 'order', 'payment' ) as $signal ) {
			if ( false !== strpos( $host, $signal ) || false !== strpos( $path, $signal ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_agent_checkout_prefill_allowed' ) ) {
	/**
	 * Licence gate: prefilling checkout URLs with the participant's name/e-mail is a Plus
	 * feature (same helper as unlimited 100ms — Plus, Plus VIP, trial). Missing helper (e.g.
	 * an unexpected build) means "promise nothing".
	 *
	 * @return bool
	 */
	function wi_agent_checkout_prefill_allowed() {
		if ( ! function_exists( 'wi_license_has_unlimited_100ms' ) ) {
			return false;
		}
		return (bool) wi_license_has_unlimited_100ms();
	}
}

if ( ! function_exists( 'wi_agent_checkout_csp_allows_this_site' ) ) {
	/**
	 * Does a CSP `frame-ancestors` directive name THIS site — the one that would do the framing?
	 *
	 * The same rule the live-room iframe check already applies
	 * (WI_Capability_Kernel::tool_check_iframe()): `'self'` covers a target on our own domain,
	 * and an origin that names our host covers a WI site we are paired with — which is exactly
	 * what inc/wi-iframe-checkout.php puts on the shop's answer. A directive that lists only
	 * OTHER domains stays a plain 'no'.
	 *
	 * Compared token by token on the host, never as a substring: `wi.com` must not match
	 * `evil-wi.com`, or the CTA would promise an iFrame that the browser then refuses.
	 *
	 * @param string $directive  Lower-cased `frame-ancestors` value.
	 * @param string $target_url URL that was probed.
	 * @return bool
	 */
	function wi_agent_checkout_csp_allows_this_site( $directive, $target_url ) {
		$own = wp_parse_url( home_url(), PHP_URL_HOST );
		$own = is_string( $own ) ? strtolower( $own ) : '';
		if ( '' === $own ) {
			return false;
		}
		$target = wp_parse_url( (string) $target_url, PHP_URL_HOST );
		$target = is_string( $target ) ? strtolower( $target ) : '';

		foreach ( preg_split( '/\s+/', (string) $directive ) as $token ) {
			$token = trim( (string) $token, " \t\"'" );
			if ( '' === $token || '*' === $token ) {
				continue; // '*' and '*.example.com' are answered by the caller's own branch.
			}
			if ( 'self' === $token ) {
				if ( '' !== $target && $target === $own ) {
					return true;
				}
				continue;
			}
			$token = preg_replace( '#^[a-z][a-z0-9+.\-]*://#', '', $token );
			$token = ltrim( (string) $token, '/' );
			$host  = wp_parse_url( 'https://' . $token, PHP_URL_HOST );
			$host  = is_string( $host ) ? strtolower( $host ) : '';
			if ( '' !== $host && $host === $own ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_agent_checkout_probe_embeddable' ) ) {
	/**
	 * Live check whether a URL can be framed: reads X-Frame-Options and the CSP
	 * frame-ancestors directive from a real HTTP response. Same SSRF guard pattern as
	 * wi_agent_fetch_url_text() in inc/wi-agent-chat.php. Result is cached per host so a
	 * chat turn never triggers a fresh outbound request for a URL already checked.
	 *
	 * Vendor-documented fallbacks (provider table 'embeddable') are applied by
	 * wi_agent_checkout_analyze(), not here — this function only reports what the live
	 * response actually said.
	 *
	 * @param string $url URL to probe.
	 * @return array{state:string,reason:string,checked:bool} state is 'yes'|'no'|'unknown'.
	 */
	function wi_agent_checkout_probe_embeddable( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url || ! function_exists( 'wp_http_validate_url' ) ) {
			return array( 'state' => 'unknown', 'reason' => 'no URL to check', 'checked' => false );
		}
		$parts  = wp_parse_url( $url );
		$scheme = isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return array( 'state' => 'unknown', 'reason' => 'not an http(s) URL', 'checked' => false );
		}
		$host = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
		if ( '' === $host || 'localhost' === $host || false !== strpos( $host, '.local' ) ) {
			return array( 'state' => 'unknown', 'reason' => 'blocked host', 'checked' => false );
		}
		// Reject literal private / loopback / link-local addresses outright.
		if ( filter_var( $host, FILTER_VALIDATE_IP ) && ! filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return array( 'state' => 'unknown', 'reason' => 'blocked host', 'checked' => false );
		}
		// wp_http_validate_url blocks loopback/private hosts by resolving them.
		if ( ! wp_http_validate_url( $url ) ) {
			return array( 'state' => 'unknown', 'reason' => 'blocked host', 'checked' => false );
		}

		$cache_key = 'wi_ck_frame_' . md5( $host );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && isset( $cached['state'] ) ) {
			return $cached;
		}

		$args = array(
			'timeout'     => 8,
			'redirection' => 5,
			'user-agent'  => 'WebinarIgnition-Agent/1.0 (+checks whether a checkout page allows framing)',
			// A real CTA iFrame is loaded from OUR page, so the browser sends our origin as the
			// referrer. Without it this probe measured a request that never happens: a shop that
			// relaxes its framing headers only for a WI-driven request (inc/wi-iframe-checkout.php)
			// answered the strict headers, and the CTA fell back to a button although the
			// browser's own frame is allowed.
			'headers'     => array( 'Referer' => home_url( '/' ) ),
		);

		// #CTA-embed-messen (2026-10-08, Tobias): "Da schreibst mir, das ist doch keine Antwort,
		// dann testest du einfach falsch. […] ich glaube, du kriegst das aufgrund von den
		// Header-Parametern schon hin."
		//
		// Gemessen an demo.webinarignition.com/checkout/: die Adresse antwortet mit 302 auf /cart/.
		// Der alte Kopf-only-Blick sah NUR den 302 — ohne X-Frame-Options, ohne CSP — und meldete
		// "unknown". Das war kein Urteil über das Framing, sondern über die falsche Anfrage.
		//
		// Deshalb wird jetzt das ENDZIEL beurteilt (wp_safe_remote_head folgt der Weiterleitung von
		// sich aus, bis zu 'redirection' Schritten) UND, wo nötig, ein echter GET nachgeschoben,
		// der die Weiterleitungskette mitbringt. Erst wenn auch das Ziel keine Header nennt, ist
		// "unknown" eine ehrliche Messung.
		$res      = wp_safe_remote_head( $url, $args );
		$head_xfo = is_wp_error( $res ) ? '' : trim( (string) wp_remote_retrieve_header( $res, 'x-frame-options' ) );
		$head_csp = is_wp_error( $res ) ? '' : trim( (string) wp_remote_retrieve_header( $res, 'content-security-policy' ) );
		// Ein Harness ohne WordPress kennt die Antwort-Leser nicht — dann gilt 0 (unbekannt), und
		// die Weiterleitungs-Regel unten greift nicht. Kein Fatale, nur ein kleineres Wissen.
		$status = ( is_wp_error( $res ) || ! function_exists( 'wp_remote_retrieve_response_code' ) )
			? 0
			: (int) wp_remote_retrieve_response_code( $res );

		// Ein 3xx ohne Header heisst: hier ist noch nicht das Ziel. Ein GET holt es (und bringt die
		// Header des Endziels mit, weil WP der Kette selbst folgt).
		if ( is_wp_error( $res ) || ( '' === $head_xfo && '' === $head_csp ) || ( $status >= 300 && $status < 400 ) ) {
			// Some hosts do not answer HEAD at all, and others answer it without the framing
			// headers they do send on a real GET (a bare 405 carries no CSP). Retry once with a
			// capped GET so "no header" is a measured fact, not an artefact of the method used.
			$get = wp_safe_remote_get( $url, array_merge( $args, array( 'limit_response_size' => 65536 ) ) );
			if ( ! is_wp_error( $get ) ) {
				$res = $get;
			}
		}
		if ( is_wp_error( $res ) ) {
			$result = array( 'state' => 'unknown', 'reason' => 'page did not answer', 'checked' => true );
			set_transient( $cache_key, $result, 10 * MINUTE_IN_SECONDS );
			return $result;
		}
		// A framing header is a real answer even on a non-2xx response (e.g. a checkout
		// page that 404s a made-up product id can still send its real CSP/X-Frame-Options).
		// Do not discard headers just because the status code is not success.

		$xfo = strtolower( trim( (string) wp_remote_retrieve_header( $res, 'x-frame-options' ) ) );
		if ( '' !== $xfo ) {
			if ( false !== strpos( $xfo, 'allowall' ) ) {
				$result = array( 'state' => 'yes', 'reason' => 'X-Frame-Options: ' . $xfo, 'checked' => true );
				set_transient( $cache_key, $result, 12 * HOUR_IN_SECONDS );
				return $result;
			}
			if ( false !== strpos( $xfo, 'deny' ) || false !== strpos( $xfo, 'sameorigin' ) ) {
				$result = array( 'state' => 'no', 'reason' => 'X-Frame-Options: ' . $xfo, 'checked' => true );
				set_transient( $cache_key, $result, 12 * HOUR_IN_SECONDS );
				return $result;
			}
			// Unrecognised X-Frame-Options value — fall through to the CSP check below.
		}

		$csp = (string) wp_remote_retrieve_header( $res, 'content-security-policy' );
		if ( '' !== $csp && preg_match( '/frame-ancestors\s*([^;]*)/i', $csp, $m ) ) {
			$directive = strtolower( trim( (string) $m[1] ) );
			if ( '' !== $directive ) {
				if ( false !== strpos( $directive, 'none' ) ) {
					$result = array( 'state' => 'no', 'reason' => 'CSP frame-ancestors: ' . $directive, 'checked' => true );
				} elseif ( false !== strpos( $directive, '*' ) ) {
					$result = array( 'state' => 'yes', 'reason' => 'CSP frame-ancestors: ' . $directive, 'checked' => true );
				} elseif ( wi_agent_checkout_csp_allows_this_site( $directive, $url ) ) {
					// The target names THIS site explicitly — that is the shop WI is paired with
					// relaxing its framing for the CTA iFrame (inc/wi-iframe-checkout.php), and it
					// means the browser really will render the frame.
					$result = array( 'state' => 'yes', 'reason' => 'CSP frame-ancestors allows this site: ' . $directive, 'checked' => true );
				} else {
					$result = array( 'state' => 'no', 'reason' => 'CSP frame-ancestors does not list our origin: ' . $directive, 'checked' => true );
				}
				set_transient( $cache_key, $result, 12 * HOUR_IN_SECONDS );
				return $result;
			}
		}

		$result = array( 'state' => 'unknown', 'reason' => 'no framing headers present', 'checked' => true );
		set_transient( $cache_key, $result, 12 * HOUR_IN_SECONDS );
		return $result;
	}
}

if ( ! function_exists( 'wi_agent_checkout_param_present' ) ) {
	/**
	 * Is this parameter already in the URL's query? Handles the vendor's bracketed names too.
	 *
	 * A plain name ('email') is a flat key. A wrapped name ('passthrough[customer_email]',
	 * ThriveCart) does NOT come back as that literal key: wp_parse_str() turns it into
	 * $existing['passthrough']['customer_email']. Comparing the literal string answered "no", so
	 * the appender put the parameter into the URL a SECOND time — the one thing the comments above
	 * promise never happens ("never overwrites or duplicates a parameter the host already put in
	 * the URL himself"). The path is therefore walked segment by segment.
	 *
	 * @param string $param    Parameter name, wrapper included ('passthrough[customer_email]').
	 * @param array  $existing Parsed query (wp_parse_str()).
	 * @return bool
	 */
	function wi_agent_checkout_param_present( $param, $existing ) {
		$param = (string) $param;
		if ( '' === $param || ! is_array( $existing ) ) {
			return false;
		}
		if ( array_key_exists( $param, $existing ) ) {
			return true;
		}
		$bracket = strpos( $param, '[' );
		if ( false === $bracket ) {
			return false;
		}
		$segments = array( substr( $param, 0, $bracket ) );
		if ( preg_match_all( '/\[\s*([^\[\]]*)\s*\]/', $param, $m ) ) {
			foreach ( $m[1] as $segment ) {
				$segments[] = (string) $segment;
			}
		}
		$cursor = $existing;
		foreach ( $segments as $segment ) {
			if ( ! is_array( $cursor ) ) {
				return false;
			}
			if ( '' === $segment ) {
				// 'a[]' — any element present counts as present.
				return ! empty( $cursor );
			}
			if ( ! array_key_exists( $segment, $cursor ) ) {
				return false;
			}
			$cursor = $cursor[ $segment ];
		}
		return true;
	}
}

if ( ! function_exists( 'wi_agent_checkout_build_url' ) ) {
	/**
	 * Append the provider's documented prefill parameters (WI placeholders, not real
	 * values) to a checkout URL — or return it unchanged. Never overwrites or duplicates a
	 * parameter the host already put in the URL himself, never invents a parameter name for
	 * an unknown/undocumented provider, and never runs the result through esc_url() (that
	 * would strip the {…} placeholders).
	 *
	 * WHICH provider: resolved from the URL's HOST first and only then from $provider_slug —
	 * the same "the host wins" rule wi_agent_checkout_apply_market_params() and
	 * wi_agent_checkout_apply_affiliate_param() already follow. It matters because the stored
	 * commerce-frame tag collapses every external provider onto 'url' (chat/console store only
	 * 'digistore' or 'url' — wi_woo_offer_frame_from_input() in inc/wi-woo-cta-coupon.php): a
	 * ThriveCart/Calendly/CopeCart/Stripe link is stored as 'url', and looking at that tag alone
	 * meant its DOCUMENTED parameters were never appended although wi_agent_checkout_analyze()
	 * reported them as supported — the preview showed filled fields, the delivered frame had none.
	 *
	 * @param string $url           Original checkout URL.
	 * @param string $provider_slug Provider table key (see wi_agent_checkout_provider_table()).
	 * @param bool   $with_prefill  Whether to add prefill parameters at all.
	 * @return string
	 */
	function wi_agent_checkout_build_url( $url, $provider_slug, $with_prefill ) {
		$url = trim( (string) $url );
		if ( '' === $url || ! $with_prefill ) {
			return $url;
		}
		// 'woo' keeps its long-standing "no prefill parameters, ever" rule — now stated in the
		// code and not only in the (empty) WooCommerce row, so resolving the provider by host
		// below can never start appending to a shop that reads nothing of ours.
		if ( 'woo' === (string) $provider_slug ) {
			return $url;
		}

		$table   = wi_agent_checkout_provider_table();
		$row     = isset( $table[ $provider_slug ] ) ? $table[ $provider_slug ] : null;
		// Only two slugs ever reach here from the stored commerce frame ('digistore' and 'url' —
		// wi_woo_offer_frame_from_input()); every OTHER provider is reached through 'url', whose
		// own row is empty on purpose. So a row the caller named itself is a REAL answer and must
		// not be overwritten by a host lookup that finds nothing:
		if ( ! is_array( $row ) || empty( $row['prefill'] ) ) {
			// Only now does the host decide — the host names the page that will really read the
			// parameters. This is what lets a ThriveCart/CopeCart/Stripe link stored under the
			// catch-all 'url' tag still reach its documented prefill.
			$by_host = wi_agent_checkout_detect_provider( $url );
			if ( is_array( $by_host ) ) {
				$row = $by_host;
			}
		}
		if ( ! is_array( $row ) || empty( $row['prefill'] ) || ! is_array( $row['prefill'] ) ) {
			return $url;
		}
		$prefill_map = $row['prefill'];

		// WI's own field name => the runtime placeholder wi_cta_get_placeholder_replacements()
		// fills from the registrant (falling back to the logged-in WordPress user). ONLY fields
		// WI really holds are listed: e-mail, first name, last name, full name, phone, and the
		// salutation. Company, website, street, zip, city and country are in neither the
		// registration form nor the WP user, and the salutation the form stores is FREE TEXT
		// ("Herr", "Herr Dr.") — so it is NOT pushed through as typed. {SALUTATION_CODE} is the
		// mapped value instead (the form's own codes M/F — see inc/wi-checkout-salutation.php)
		// and stays EMPTY whenever the free text cannot
		// be translated; the mapping and the question that goes with it live in
		// inc/wi-checkout-salutation.php (always loaded, because an anonymous participant
		// request is what delivers the offer). A provider row may name a documented parameter
		// for a field missing here; it is then skipped, not guessed (the `isset()` below).
		$placeholders = array(
			'email'      => '{EMAIL}',
			'first_name' => '{FIRSTNAME}',
			'last_name'  => '{LASTNAME}',
			'full_name'  => '{FULLNAME}',
			'phone'      => '{PHONENUM}',
			'salutation' => '{SALUTATION_CODE}',
		);

		$fragment = '';
		$hash_pos = strpos( $url, '#' );
		if ( false !== $hash_pos ) {
			$fragment = substr( $url, $hash_pos );
			$url      = substr( $url, 0, $hash_pos );
		}

		$existing = array();
		$q_pos    = strpos( $url, '?' );
		if ( false !== $q_pos ) {
			wp_parse_str( substr( $url, $q_pos + 1 ), $existing );
		}

		$additions = array();
		foreach ( $prefill_map as $canonical => $provider_param ) {
			if ( ! isset( $placeholders[ $canonical ] ) ) {
				continue;
			}
			$provider_param = (string) $provider_param;
			// Host already has this exact param (his own value, or his own placeholder) — never overwrite, never duplicate.
			if ( '' === $provider_param || wi_agent_checkout_param_present( $provider_param, $existing ) ) {
				continue;
			}
			$additions[] = rawurlencode( $provider_param ) . '=' . $placeholders[ $canonical ];
		}

		if ( empty( $additions ) ) {
			return $url . $fragment;
		}

		if ( false === $q_pos ) {
			$glue = '?';
		} elseif ( '?' === substr( $url, -1 ) || '&' === substr( $url, -1 ) ) {
			$glue = '';
		} else {
			$glue = '&';
		}

		return $url . $glue . implode( '&', $additions ) . $fragment;
	}
}

if ( ! function_exists( 'wi_agent_checkout_token_param' ) ) {
	/**
	 * The URL parameter name a provider accepts for WI's signed webinar token — or ''
	 * when WI has no business adding one. Not a prefill parameter: see the 'woo' row.
	 *
	 * @param string $provider_slug Provider table key.
	 * @return string
	 */
	function wi_agent_checkout_token_param( $provider_slug ) {
		$table = wi_agent_checkout_provider_table();
		$param = isset( $table[ $provider_slug ]['token_param'] ) ? (string) $table[ $provider_slug ]['token_param'] : '';
		/**
		 * Filter the token parameter a provider accepts.
		 *
		 * @param string $param         Parameter name ('' = none).
		 * @param string $provider_slug Provider table key.
		 */
		return (string) apply_filters( 'wi_agent_checkout_token_param', $param, (string) $provider_slug );
	}
}

if ( ! function_exists( 'wi_agent_checkout_append_query_args' ) ) {
	/**
	 * Append query arguments to a URL without duplicating a key the host already set.
	 * Same three rules as wi_agent_checkout_build_url(): the fragment survives, the
	 * joining ?/& is picked correctly, and the value is NOT run through esc_url() —
	 * callers pass literals such as '{WI_AT}', and escaping would strip the braces.
	 *
	 * A key already present in the URL (even with an empty value, even as the host's own
	 * placeholder) is never overwritten and never added a second time.
	 *
	 * @param string   $url  Original URL (may carry a fragment and/or a query).
	 * @param array    $args key => value. The value is used verbatim (rawurlencode($key)
	 *                       only); values are NOT percent-encoded, so placeholders survive.
	 * @param string[] $always_keys Keys that may be added even when they already exist.
	 * @return string
	 */
	function wi_agent_checkout_append_query_args( $url, $args, $always_keys = array() ) {
		$url = trim( (string) $url );
		if ( '' === $url || ! is_array( $args ) || empty( $args ) ) {
			return $url;
		}

		$fragment = '';
		$hash_pos = strpos( $url, '#' );
		if ( false !== $hash_pos ) {
			$fragment = substr( $url, $hash_pos );
			$url      = substr( $url, 0, $hash_pos );
		}

		$existing  = array();
		$q_pos     = strpos( $url, '?' );
		$has_query = false !== $q_pos;
		if ( $has_query ) {
			wp_parse_str( substr( $url, $q_pos + 1 ), $existing );
		}

		$additions = array();
		foreach ( $args as $key => $value ) {
			$key = (string) $key;
			if ( '' === $key ) {
				continue;
			}
			if ( ! in_array( $key, (array) $always_keys, true ) && array_key_exists( $key, $existing ) ) {
				continue;
			}
			$additions[] = rawurlencode( $key ) . '=' . (string) $value;
		}

		if ( empty( $additions ) ) {
			return $url . $fragment;
		}

		if ( ! $has_query ) {
			$glue = '?';
		} elseif ( '?' === substr( $url, -1 ) || '&' === substr( $url, -1 ) ) {
			$glue = '';
		} else {
			$glue = '&';
		}

		return $url . $glue . implode( '&', $additions ) . $fragment;
	}
}

if ( ! function_exists( 'wi_agent_checkout_market_currency_value' ) ) {
	/**
	 * The currency VALUE this provider accepts for the campaign's currency — or '' when the
	 * vendor does not document that currency (and never a made-up one).
	 *
	 * Matched against the vendor's OWN list, case-insensitively, and the vendor's spelling is
	 * what goes out (Digistore24 writes `EUR`, Freemius writes `eur`). An entry without a
	 * documented list answers '' on purpose: the currency decides what the buyer is charged,
	 * so an unchecked code must never reach an order form.
	 *
	 * @param array  $entry    The row's 'currency' entry.
	 * @param string $currency Campaign currency, e.g. 'eur'.
	 * @return string
	 */
	function wi_agent_checkout_market_currency_value( $entry, $currency ) {
		if ( ! is_array( $entry ) || empty( $entry['param'] ) ) {
			return '';
		}
		$code = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $currency ) );
		if ( strlen( $code ) < 3 ) {
			return '';
		}
		$allowed = ( isset( $entry['values'] ) && is_array( $entry['values'] ) ) ? $entry['values'] : array();
		foreach ( $allowed as $candidate ) {
			$candidate = (string) $candidate;
			if ( '' !== $candidate && strtoupper( $candidate ) === $code ) {
				return $candidate;
			}
		}
		return '';
	}
}

if ( ! function_exists( 'wi_agent_checkout_market_language_value' ) ) {
	/**
	 * The language VALUE this provider accepts for the campaign's language — or '' when the
	 * vendor does not document it.
	 *
	 * The campaign stores a WordPress locale (`webinar_lang`: de_DE, en_US) or a bare code
	 * (de). A language NAME ("Spanish", "Deutsch") is NOT a code and is never translated into
	 * one here — it stays out. `format` says which shape the vendor reads:
	 *
	 *  - 'language' (default): the bare ISO-639-1 code, and it must appear in the vendor's
	 *    documented list — 'de' for Digistore24's `lang`, for Freemius' `language`, for
	 *    CopeCart's and Stripe's `locale` (their lists also hold region forms such as en-GB,
	 *    which is why a full locale is matched WHOLE first and only then by its bare code).
	 *  - 'locale': the vendor reads a full locale (PayPal's `locale.x` → de_DE). PayPal names
	 *    no closed list of its own, so the stored locale travels through with `_` as the
	 *    separator PayPal writes; a documented list, when there is one, still wins.
	 *
	 * @param array  $entry    The row's 'language' entry.
	 * @param string $language Campaign language, e.g. 'de_DE'.
	 * @return string
	 */
	function wi_agent_checkout_market_language_value( $entry, $language ) {
		if ( ! is_array( $entry ) || empty( $entry['param'] ) ) {
			return '';
		}
		$raw = trim( (string) $language );
		// A code, not a word: 2–3 letters, optionally followed by a region or script.
		if ( '' === $raw || ! preg_match( '/^([A-Za-z]{2,3})(?:[_-]([A-Za-z]{2,4}|419))?$/', $raw, $matches ) ) {
			return '';
		}
		$short   = strtolower( $matches[1] );
		$has_reg = isset( $matches[2] ) && '' !== $matches[2];
		$region  = $has_reg ? ( '419' === $matches[2] ? '419' : strtoupper( $matches[2] ) ) : '';
		$allowed = ( isset( $entry['values'] ) && is_array( $entry['values'] ) ) ? $entry['values'] : array();

		// Whole value first: 'en_GB' must find Stripe's 'en-GB' before it falls back to 'en'.
		if ( $has_reg ) {
			$wanted_full = $short . $region;
			foreach ( $allowed as $candidate ) {
				$candidate_flat = strtolower( str_replace( '-', '', (string) $candidate ) );
				if ( '' !== $candidate_flat && $candidate_flat === strtolower( $wanted_full ) ) {
					return (string) $candidate;
				}
			}
		}

		foreach ( $allowed as $candidate ) {
			$candidate = strtolower( (string) $candidate );
			// Only a candidate WITHOUT a region can answer a bare code (never 'en-gb' for 'en').
			if ( '' !== $candidate && false === strpos( $candidate, '-' ) && false === strpos( $candidate, '_' ) && $candidate === $short ) {
				return (string) $candidate;
			}
		}

		// Documented parameter without a documented list (PayPal's locale.x): pass the stored
		// locale through — never a bare code where the vendor reads a locale.
		if ( empty( $allowed ) && 'locale' === ( isset( $entry['format'] ) ? (string) $entry['format'] : 'language' ) ) {
			return ( '' !== $region ) ? ( $short . '_' . $region ) : $short;
		}

		return '';
	}
}

if ( ! function_exists( 'wi_agent_checkout_apply_market_params' ) ) {
	/**
	 * Put the CAMPAIGN'S language and currency onto an offer URL — but only where the vendor
	 * documents that parameter (see the 'currency' / 'language' entries in
	 * wi_agent_checkout_provider_table()). A German webinar therefore reaches a German order
	 * form priced in EUR, and an English one keeps English and the shop's own currency.
	 *
	 * Which provider counts: the one the URL ITSELF belongs to, resolved by host — the same
	 * detection wi_agent_checkout_analyze() uses. A Stripe/CopeCart link a host stored under
	 * the generic 'url' tag is still recognised, and a link nobody recognises still gets
	 * nothing.
	 *
	 * Nothing is ever guessed: an empty campaign value stays out, a value the vendor does not
	 * list stays out, and a parameter the host already has in his own URL is never duplicated
	 * or overwritten (wi_agent_checkout_append_query_args()).
	 *
	 * @param string $url      Offer URL (may carry '{EMAIL}' style placeholders).
	 * @param string $provider Provider tag the frame was stored with ('digistore'|'woo'|'url').
	 * @param string $language Campaign language as stored (`webinar_lang`, e.g. 'de_DE').
	 * @param string $currency Campaign currency, the store's code (`stripe_currency`, shown in the
	 *                         console's offer panel as the provider-neutral "Currency of your
	 *                         webinar", inc/lp/console/air.php).
	 * @return string
	 */
	function wi_agent_checkout_apply_market_params( $url, $provider, $language, $currency ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return $url;
		}

		$table     = wi_agent_checkout_provider_table();
		$slug      = (string) $provider;
		$row       = isset( $table[ $slug ] ) ? $table[ $slug ] : null;
		$by_host   = wi_agent_checkout_detect_provider( $url );
		if ( is_array( $by_host ) ) {
			// The host wins: it names the page that will really read the parameters.
			$row  = $by_host;
			$slug = isset( $by_host['slug'] ) ? (string) $by_host['slug'] : $slug;
		}
		if ( ! is_array( $row ) ) {
			return $url;
		}

		$args = array();

		// What the host already wrote in HIS url. A provider may document the same setting
		// under two spellings (Freemius: `language | locale`) — his own spelling counts, and a
		// second, contradicting parameter is never added next to it.
		$existing = array();
		$q_pos    = strpos( $url, '?' );
		if ( false !== $q_pos ) {
			$query = substr( $url, $q_pos + 1 );
			$h_pos = strpos( $query, '#' );
			if ( false !== $h_pos ) {
				$query = substr( $query, 0, $h_pos );
			}
			wp_parse_str( $query, $existing );
		}

		foreach ( array( 'currency', 'language' ) as $slot ) {
			$entry = ( isset( $row[ $slot ] ) && is_array( $row[ $slot ] ) ) ? $row[ $slot ] : array();
			if ( empty( $entry['param'] ) ) {
				continue;
			}
			$names = array( (string) $entry['param'] );
			if ( ! empty( $entry['aliases'] ) && is_array( $entry['aliases'] ) ) {
				$names = array_merge( $names, $entry['aliases'] );
			}
			$already = false;
			foreach ( $names as $name ) {
				if ( wi_agent_checkout_param_present( (string) $name, $existing ) ) {
					$already = true;
					break;
				}
			}
			if ( $already ) {
				continue;
			}
			$value = ( 'currency' === $slot )
				? wi_agent_checkout_market_currency_value( $entry, $currency )
				: wi_agent_checkout_market_language_value( $entry, $language );
			if ( '' !== $value ) {
				$args[ (string) $entry['param'] ] = $value;
			}
		}

		if ( empty( $args ) ) {
			return $url;
		}

		/**
		 * Filter the currency/language parameters put onto an offer URL.
		 *
		 * @param array  $args     param name => value, ready to append.
		 * @param string $slug     Resolved provider slug.
		 * @param string $language Campaign language as stored.
		 * @param string $currency Campaign currency as stored.
		 */
		$args = apply_filters( 'wi_agent_checkout_market_params', $args, $slug, (string) $language, (string) $currency );
		if ( ! is_array( $args ) || empty( $args ) ) {
			return $url;
		}

		if ( ! function_exists( 'wi_agent_checkout_append_query_args' ) ) {
			return $url;
		}
		return wi_agent_checkout_append_query_args( $url, $args );
	}
}

if ( ! function_exists( 'wi_agent_checkout_set_query_arg' ) ) {
	/**
	 * Set ONE query parameter to a value — replacing the value it already carries, in place.
	 *
	 * This is the deliberate sibling of wi_agent_checkout_append_query_args(), and their
	 * difference is the whole point: appending refuses to touch a parameter that is already there
	 * (the host's own value always wins), while setting must overwrite it. Needed for exactly one
	 * case (Tobias 2026-09-29): "Bei Freemius trägt unser Link heute schon `affiliate_user_id=0`.
	 * Eine echte Affiliate-ID gehört dort hinein — nicht doppelt anhängen."
	 *
	 * The value is used VERBATIM (pre-encoded by the caller, like the append helper): the caller
	 * decides what encoding the value needs. The key is encoded here.
	 *
	 * Exactly ONE result carries the key: the first occurrence keeps its POSITION (so a parameter
	 * list stays readable for the host who pasted it), every further occurrence is dropped. A URL
	 * that already carried the parameter twice must not end up with two different values.
	 *
	 * @param string $url   Original URL (may carry a fragment and/or a query).
	 * @param string $key   Parameter name (not encoded yet).
	 * @param string $value Value as it should stand in the URL (already encoded).
	 * @return string
	 */
	function wi_agent_checkout_set_query_arg( $url, $key, $value ) {
		$url = trim( (string) $url );
		$key = (string) $key;
		if ( '' === $url || '' === $key ) {
			return $url;
		}

		$fragment  = '';
		$hash_pos  = strpos( $url, '#' );
		if ( false !== $hash_pos ) {
			$fragment = substr( $url, $hash_pos );
			$url      = substr( $url, 0, $hash_pos );
		}

		$base      = $url;
		$query     = '';
		$has_query = false;
		$q_pos     = strpos( $url, '?' );
		if ( false !== $q_pos ) {
			$has_query = true;
			$base      = substr( $url, 0, $q_pos );
			$query     = substr( $url, $q_pos + 1 );
		}

		$pairs    = array();
		$replaced = false;
		foreach ( explode( '&', $query ) as $pair ) {
			if ( '' === $pair ) {
				continue;
			}
			$eq   = strpos( $pair, '=' );
			$name = ( false === $eq ) ? $pair : substr( $pair, 0, $eq );
			if ( urldecode( $name ) === $key ) {
				if ( $replaced ) {
					continue; // a second occurrence of the same key is dropped, never kept.
				}
				$pairs[]  = rawurlencode( $key ) . '=' . (string) $value;
				$replaced = true;
				continue;
			}
			$pairs[] = $pair;
		}
		if ( ! $replaced ) {
			$pairs[] = rawurlencode( $key ) . '=' . (string) $value;
		}

		if ( empty( $pairs ) ) {
			return $base . $fragment;
		}

		return $base . '?' . implode( '&', $pairs ) . $fragment;
	}
}

if ( ! function_exists( 'wi_agent_checkout_apply_affiliate_param' ) ) {
	/**
	 * Put the HOST'S affiliate ID onto an offer URL — but only where the vendor documents such a
	 * parameter (see the 'affiliate' entries in wi_agent_checkout_provider_table()). Tobias
	 * 2026-09-29: "Und wenn jemand WI als Affiliate im Webinar verkaufen möchte … Er kann als
	 * Parameter eine Affiliate-ID eingeben."
	 *
	 * Which provider counts: the one the URL ITSELF belongs to, resolved by host — the same
	 * detection the market parameters use. A link the host stored under the generic 'url' tag is
	 * therefore still recognised, and a link nobody recognises still gets nothing.
	 *
	 * REPLACE, not append: our own Freemius checkout link ships with `affiliate_user_id=0`, and a
	 * real ID belongs IN that parameter. wi_agent_checkout_set_query_arg() overwrites it in place
	 * and guarantees exactly one occurrence; providers that document nothing return the URL
	 * byte-identical instead of getting a guessed name.
	 *
	 * @param string $url          Offer URL (may carry '{EMAIL}' style placeholders).
	 * @param string $provider     Provider tag the frame was stored with ('digistore'|'woo'|'url').
	 * @param string $affiliate_id The host's affiliate ID as he typed it.
	 * @return string
	 */
	function wi_agent_checkout_apply_affiliate_param( $url, $provider, $affiliate_id ) {
		$url          = trim( (string) $url );
		$affiliate_id = trim( (string) $affiliate_id );
		if ( '' === $url || '' === $affiliate_id ) {
			return $url;
		}

		$table = wi_agent_checkout_provider_table();
		$slug  = (string) $provider;
		$row   = isset( $table[ $slug ] ) ? $table[ $slug ] : null;
		$by_host = wi_agent_checkout_detect_provider( $url );
		if ( is_array( $by_host ) ) {
			// The host wins: it names the page that will really read the parameter.
			$row  = $by_host;
			$slug = isset( $by_host['slug'] ) ? (string) $by_host['slug'] : $slug;
		}
		if ( ! is_array( $row ) ) {
			return $url;
		}

		$entry = ( isset( $row['affiliate'] ) && is_array( $row['affiliate'] ) ) ? $row['affiliate'] : array();
		if ( empty( $entry['param'] ) ) {
			return $url;
		}

		$param = (string) $entry['param'];
		$value = rawurlencode( $affiliate_id );

		/**
		 * Filter the affiliate parameter put onto an offer URL.
		 *
		 * '' as the parameter name means "this provider gets none" and leaves the URL untouched;
		 * the value arrives already percent-encoded.
		 *
		 * @param string $param        Parameter name ('' = none).
		 * @param string $value        Encoded value.
		 * @param string $slug         Resolved provider slug.
		 * @param string $affiliate_id The host's raw affiliate ID.
		 */
		$param = (string) apply_filters( 'wi_agent_checkout_affiliate_param', $param, $value, $slug, $affiliate_id );
		if ( '' === $param ) {
			return $url;
		}

		if ( ! function_exists( 'wi_agent_checkout_set_query_arg' ) ) {
			return $url;
		}

		return wi_agent_checkout_set_query_arg( $url, $param, $value );
	}
}

if ( ! function_exists( 'wi_agent_checkout_analyze' ) ) {
	/**
	 * The full honest picture for one URL: provider, whether it is a checkout at all,
	 * live embeddability, documented prefill support, licence gate, which prefill params
	 * the host already covered himself, and whether an iframe or a plain button is the
	 * right call. Nothing here is guessed — unknown stays 'unknown', unsupported stays
	 * unsupported.
	 *
	 * @param string $url URL to analyze.
	 * @param string $provider_hint Provider slug the caller already resolved (e.g. the kernel's
	 *                              commerce-frame provider). Only consulted when the host lookup
	 *                              finds nothing — never invents a provider the table does not hold.
	 * @return array{
	 *   ok:bool, url:string, provider:string, provider_label:string,
	 *   is_checkout:bool, known:bool,
	 *   embeddable:string, embeddable_reason:string,
	 *   prefill_supported:bool, prefill_params:array, prefill_doc:string,
	 *   prefill_allowed_by_license:bool,
	 *   host_params_present:string[],
	 *   recommend:string
	 * }
	 */
	function wi_agent_checkout_analyze( $url, $provider_hint = '' ) {
		$url = trim( (string) $url );
		$out = array(
			'ok'                          => false,
			'url'                         => $url,
			'provider'                    => '',
			'provider_label'              => '',
			'is_checkout'                 => false,
			'known'                       => false,
			'embeddable'                  => 'unknown',
			'embeddable_reason'           => '',
			'prefill_supported'           => false,
			'prefill_params'              => array(),
			'prefill_doc'                 => '',
			'prefill_allowed_by_license'  => wi_agent_checkout_prefill_allowed(),
			'host_params_present'         => array(),
			'recommend'                   => 'button',
		);

		if ( '' === $url ) {
			return $out;
		}
		$parts = wp_parse_url( $url );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return $out;
		}
		$out['ok'] = true;

		$row = wi_agent_checkout_detect_provider( $url );
		if ( ! is_array( $row ) && '' !== (string) $provider_hint ) {
			// The host lookup is blind for one real, measured case: an elopage/ablefy checkout
			// running on the HOST'S OWN domain (`…/s/<shop>/<product>/payment`, 2026-10-02) — and
			// equally for any external provider stored under the catch-all 'url' tag. Where the
			// caller already knows the provider (the kernel resolves it), that knowledge beats a
			// host string that matches nothing. Still never invented: a slug the table does not
			// hold, or one whose row documents no prefill, falls through to the branch below.
			$table = wi_agent_checkout_provider_table();
			$slug  = (string) $provider_hint;
			if ( isset( $table[ $slug ] ) && is_array( $table[ $slug ] ) && ! empty( $table[ $slug ]['prefill'] ) ) {
				$row = $table[ $slug ];
			}
		}
		if ( is_array( $row ) ) {
			$out['known']             = true;
			$out['provider']          = isset( $row['slug'] ) ? (string) $row['slug'] : '';
			$out['provider_label']    = isset( $row['label'] ) ? (string) $row['label'] : '';
			$out['is_checkout']       = ! empty( $row['is_checkout'] );
			$out['prefill_params']    = ( isset( $row['prefill'] ) && is_array( $row['prefill'] ) ) ? $row['prefill'] : array();
			$out['prefill_doc']       = isset( $row['prefill_doc'] ) ? (string) $row['prefill_doc'] : '';
			$out['prefill_supported'] = ! empty( $out['prefill_params'] );
		} else {
			$out['is_checkout'] = wi_agent_checkout_looks_like_checkout_url( $url );
		}

		$probe      = wi_agent_checkout_probe_embeddable( $url );
		$embeddable = isset( $probe['state'] ) ? (string) $probe['state'] : 'unknown';
		$reason     = isset( $probe['reason'] ) ? (string) $probe['reason'] : '';
		if ( 'unknown' === $embeddable && is_array( $row ) && isset( $row['embeddable'] ) && 'unknown' !== $row['embeddable'] ) {
			$embeddable = (string) $row['embeddable'];
			// A row may carry its OWN sentence when the state comes from a MEASUREMENT rather
			// than from a vendor page (elopage: framing headers are absent, the purchase blocks
			// on the session cookie). That sentence is the honest one for host and agent — the
			// generic "documentation says …" would name a source that never said it.
			$row_reason = isset( $row['emb_reason'] ) ? trim( (string) $row['emb_reason'] ) : '';
			$reason     = ( '' !== $row_reason ) ? $row_reason : ( 'not confirmed live; ' . $out['provider_label'] . ' documentation says ' . $embeddable );
		}
		$out['embeddable']        = $embeddable;
		$out['embeddable_reason'] = $reason;

		if ( ! empty( $out['prefill_params'] ) && ! empty( $parts['query'] ) ) {
			$existing = array();
			wp_parse_str( (string) $parts['query'], $existing );
			foreach ( $out['prefill_params'] as $canonical => $provider_param ) {
				if ( wi_agent_checkout_param_present( (string) $provider_param, $existing ) ) {
					$out['host_params_present'][] = (string) $canonical;
				}
			}
		}

		// #CTA-embed-ehrlich (2026-10-08, Tobias): "Zum Beispiel dieses Analysieren auf Embedded.
		// Not confirmed. Das muss confirmed sein. […] wenn es nicht einbettbar ist, dann muss das
		// stehen, nicht embedbar. Also mit Button Link. Und sobald einer mit elopage kommt, gibt es
		// halt nur die Lösung mit dem Button."
		//
		// Die alte Regel warf 'unknown' und 'no' in denselben Topf ("Only a PROVEN 'yes' earns an
		// iframe"), und genau das nahm dem Host das Angebot weg, obwohl es meistens funktioniert:
		//
		//   yes     → iframe. Gemessen, nichts zu fragen.
		//   no      → KEIN iframe. Der Grund steht dabei (X-Frame-Options/CSP), und die Oberfläche
		//             nennt ihn beim Namen: "nicht einbettbar" + Button-Link. Kein "not confirmed".
		//   unknown → NICHT bestraft. Die Messung konnte von außen nicht durchkommen (kein HEAD,
		//             kein Header) — das ist kein Beweis gegen das Framing. Der Host bekommt den
		//             iframe trotzdem angeboten, zusammen mit dem Live-Test, der ihm im echten
		//             Browser zeigt, ob die Seite lädt. Er entscheidet, nicht der Server.
		//
		// 'unknown' bleibt damit ehrlich als 'unknown' benannt (die Oberfläche sagt "ungeprüft,
		// bitte im Test ansehen") — es wird nur nicht mehr als Nein ausgegeben.
		if ( 'yes' === $out['embeddable'] ) {
			$out['recommend'] = 'iframe';
		} elseif ( 'no' === $out['embeddable'] ) {
			$out['recommend'] = 'button';
		} else {
			// 'unknown': anbieten UND prüfen lassen. Der Aufrufer zeigt beides.
			$out['recommend'] = 'iframe-with-test';
		}

		return $out;
	}
}
