<?php
/**
 * WebinarIgnition — UTM → Zielgruppen-Registrierungsseite (Landingpage-Routing).
 *
 * A visitor who arrives on a campaign's *collector* registration page and brings UTM
 * parameters is sent (302) to the registration page that belongs to their audience —
 * carrying every UTM and every one-click parameter along unchanged. Without a matching
 * rule nothing happens: the collector page stays the page it always was.
 *
 * Why this exists (measured on webinarignition.com, campaign 10, 2026-09-29):
 *   The "invite" mails (Groundhogg broadcast #60/#61, 100 recipients, 2026-09-28) all point
 *   at one and the same page — /the-webinar-driving-school/ (8077) — regardless of who the
 *   recipient is. Broadcast #60 carries utm_content=inv1 and 69 of its 78 recipients are
 *   tagged "WI Status-0 WooCommerce Agency"; a page for that audience already exists
 *   (4577 "Build once. Enjoy every launch."). Until now the only way to reach it was a
 *   manual "Landingpage for" button block on /the-webinar-driving-school-page/ (2591) —
 *   the visitor had to pick, and on the page the mails actually use (8077) that block is
 *   not even present. The campaign funnel shows the cost: reg_view 17 vs registered 6.
 *
 * What this file is *not*: it is not a rule table. Which UTM value means which audience is
 * data, not code — it lives in the option 'wi_reg_routing' (see wi_reg_routing_config())
 * and can be extended by the host (or another component, via the wi_reg_routing_config
 * filter) without touching a single line here. Deleting the option switches the whole
 * feature off again; nothing else depends on it.
 *
 * Safety rules, in the order they are applied (each one alone can stop the redirect):
 *   1. Frontend GET render requests only — never admin, AJAX, REST, 404, preview, feed.
 *   2. Only pages explicitly listed as "sources" for that campaign redirect. Nothing else
 *      in the install is touched, and the campaign's own pages are untouched until the
 *      host puts one in the list.
 *   3. The target must be a published page of the *same* campaign and must not be a
 *      thank-you or ended page — a one-click link carries a real inbox address and may
 *      never travel into a foreign funnel. "Same campaign" is checked strictly (exactly
 *      like the sister guard wi_registration_page_offline_redirect()): a page whose
 *      campaign meta names a different campaign, or names none at all, is not a target.
 *      A loose read here would send a one-click link into a page where ?register-now does
 *      nothing, and the recipient would simply never be registered — silently.
 *   4. The route is a *fixed point*, and that is what makes a loop impossible rather than
 *      merely unlikely: the decision depends only on the UTM values, never on the page the
 *      visitor is standing on. A visitor sent from A to B is therefore asked the same
 *      question at B — and gets B as the answer, which is their current page. On top of
 *      that, a page that appears as a rule target is struck from the source list, so a
 *      rule pair that points both ways still cannot chain. Neither guard needs a cookie:
 *      measured 2026-09-29, demo.webinarignition.com strips the whole Cookie request
 *      header before PHP (a probe read an empty $_COOKIE for every request), so a
 *      cookie-based loop guard would silently not exist there.
 *   5. A campaign's own rule wins over a '*' rule for the same UTM key: the campaign entry
 *      is collected first, so "first hit wins" resolves in the campaign's favour. A general
 *      rule must never steal a visitor from the rule that was written for that campaign.
 *   6. Values are compared case-insensitively (the UTM value and the rule value are both
 *      lower-cased). utm_content is hand-written in a mail tool or a tag manager; "INV1"
 *      and "inv1" are the same send, and a routing table that only fires on exact spelling
 *      would fail quietly. Only the comparison is case-insensitive; the value itself is
 *      passed through untouched.
 *   7. Encoded values are re-encoded on the way out (add_query_arg() does not encode), so
 *      "catch+x@y" arrives as an address and not as "catch x@y".
 *   8. A collector URL carrying UTM is answered uncached. Otherwise an edge cache would keep
 *      answering a stale 200 for exactly the addresses the routing has to decide on — measured
 *      on webinarignition.com 2026-09-29, where such an entry outlived the deploy.
 *
 * ── The one-click link: the landing page becomes visible (2026-09-29, the second half) ──
 *
 * Measured problem: the mail link carries ?register-now&login=true. That is WebinarIgnition's
 * *silent* one-click: three separate code paths take the request over and register the lead
 * server-side — webinarignition_template_redirect() (template_redirect 10),
 * webinarignition_template_cb() (webinarignition_template filter) and
 * webinarignition_get_lp_optin_section() (the reg_optin_section block) — and the visitor ends
 * on the thank-you page without ever seeing a landing page:
 *
 *   GET /the-webinar-driving-school/?register-now&login=true&n=…&e=…
 *    302 → /ever-feel-like-every-client-project-starts-from-zero-😩/?…          ← this file
 *    302 → /the-marketing-sales-webinar-driving-school/?thankyou&lid=…          ← the takeover
 *    200   "You are registered"
 *
 * The recipient never sees the audience page that was picked for him, which is exactly the
 * complaint the routing was built for ("die Leute waren auf der Registrierungsseite und haben
 * sich nicht wieder gefunden") — and the 100 already delivered mails carry that link, so a
 * routing-only fix would not have healed a single one of them.
 *
 * Therefore the hop this file performs *for a one-click arrival* (register-now + login=true +
 * a real address) drops three parameters: register-now, login and readonly. What is left is a
 * plain address page with the addressee (n, e) and the UTM values — and WebinarIgnition's own
 * render path answers *that* with the audience's landing page. On that page a small confirm
 * block shows the addressee and the one-click button, so the one-click path is not lost, it is
 * only no longer silent:
 *
 *   GET /the-webinar-driving-school/?register-now&login=true&n=…&e=…
 *    302 → /ever-feel-like-every-client-project-starts-from-zero-😩/?n=…&e=…&utm_content=inv1
 *    200   audience landing page + confirm block   ← the recipient sees *his* page
 *
 * The block's button points back at this page with register-now&login=true — the original
 * link, one click later. That second request is not a source page, so the routing leaves it
 * alone and the normal one-click registers and forwards to the thank-you page. Nothing about
 * the one-click mechanism itself was changed or duplicated: the button emits the same URL the
 * mail carried.
 *
 * Why dropping the parameters instead of letting the page render *with* them: register-now is
 * read by the three takeovers above AND by the registration form's prefill gate
 * (inc/lp/partials/registration_page/optin-form-generate.php). The form gate sits inside the
 * very same call as the third takeover, so there is no point in the request where
 * "register-now visible for the form" and "register-now invisible for the takeover" can both
 * hold. Dropping it is the only way the page renders at all.
 *
 * The confirm block is shown only on a page that is a rule target of this campaign, only when
 * the request carries an address but no login/register-now (i.e. it is the landed hop of a
 * one-click arrival, definable by construction), and never for a cached response — it is
 * personal data, so the response is sent with nocache headers.
 *
 * Deliverability note: this repairs the links that are *already* in 100 inboxes. Nothing in
 * any broadcast was touched, and no mail link has to change for future sends either.
 *
 * ── Documented limit: the campaign id fallback from a page's own shortcode (2026-10-05) ──
 *
 * wi_reg_routing_page_campaign_id() checks, in order, the meta pair
 * (webinarignitionx_meta_box_select, then …_webinar_id — exactly like
 * webinarignition_post_has_webinar_id()), the campaign's custom thank-you page, and finally the
 * page's own [wi_webinar_block id="…"] shortcode. The last one,
 * wi_reg_routing_campaign_id_from_shortcode(), reads **only** post_content.
 *
 * The house resolver it mirrors, webinarignition_get_shortcode_attributes()
 * (inc/wi-frontend-functions.php:1944-2060), reads four sources for the same question: the post
 * content, the markup collected by WebinarIgnition_Theme_Manager::collect_markup_source_strings(),
 * classic text widgets (widget_<base>), block widgets (widget_block) and the FSE template parts
 * (wp_template_part). This routing reads the first one only. That is a deliberate, measured limit,
 * not an oversight:
 *
 *   - Latent, not acute. Measured on LIVE 2026-10-05: 46 published pages embed [wi_webinar_block]
 *     and **all 46 also carry the campaign meta pair**, so the fallback never has to answer for any
 *     of them. No page in this install is affected today.
 *   - It opens only for a page whose campaign exists *solely* in a widget/template-part shortcode
 *     (built the way the plugin's own builder does, with no custom fields). As a `sources` entry
 *     such a page was skipped entirely (campaign_id 0 → early return); as a rule target it was
 *     judged by the meta alone. Deliberately not closed here (Tobias 2026-10-05): scanning every
 *     sidebar, every block widget and every template part on each front-end request is not worth a
 *     latent, unmeasured case — the meta pair (plus the custom-thank-you fallback) covers the
 *     install, and a page that owns its campaign only through a widget is not a WI registration
 *     surface in the first place.
 *
 * Second, smaller limit of the same helper: it also matches an *escaped* shortcode,
 * [[wi_webinar_block id="10"]]. WordPress renders the escaped form as visible text, never executes
 * it — but the pattern \[\s*wi_webinar_block …] matches from the second bracket on and would read
 * its id as a real embed (a false positive). No page in the install uses the escaped form (measured
 * LIVE 2026-10-05: 0 pages), so it is named rather than guarded; a guard would have to reproduce
 * WordPress's own escaping rules for shortcodes.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_reg_routing_config' ) ) {
	/**
	 * The whole routing table.
	 *
	 * Shape — key '*' applies to every campaign, a numeric key to that campaign only,
	 * both are merged (the campaign's own entry is collected *first*, so on the same UTM
	 * key the campaign's rule wins over the general one):
	 *
	 *   array(
	 *     '*' => array(
	 *       'sources' => array( 8077, 2591 ),      // pages that may redirect away
	 *       'rules'   => array(
	 *         array( 'match' => 'utm_content', 'value' => 'inv1', 'prefix' => true, 'page' => 4577 ),
	 *       ),
	 *     ),
	 *     10  => array(
	 *       'sources' => array( 8077, 2591, 6292 ),
	 *       'rules'   => array(
	 *         array( 'match' => 'utm_content', 'value' => 'inv1', 'prefix' => true, 'page' => 4577 ),
	 *       ),
	 *     ),
	 *   )
	 *
	 * Field meaning:
	 *   match  — one of utm_source|utm_medium|utm_campaign|utm_term|utm_content.
	 *   value  — the value to compare against (case-insensitive, see rule 6 above).
	 *   prefix — false: the value must match exactly. true: it must start with value,
	 *            which is what the house convention needs ("inv1" also matches the
	 *            "inv1|nachfix" / "inv1-nachfix" variants that are really the same send).
	 *   page   — the registration page id to send the visitor to.
	 *
	 * The option is read once per request and is safe to edit by hand:
	 *   wp option get wi_reg_routing --format=json
	 *   wp option update wi_reg_routing '<json>' --format=json
	 *
	 * @return array Routing table.
	 */
	function wi_reg_routing_config() {
		$config = get_option( 'wi_reg_routing', array() );
		if ( ! is_array( $config ) ) {
			$config = array();
		}

		/**
		 * Filter the UTM → registration-page routing table.
		 *
		 * The option is the host's data; this filter is for code that wants to add or
		 * supersede rules (a sister plugin, an audience table, an A/B test).
		 *
		 * @param array $config Routing table, shape as documented above.
		 */
		return apply_filters( 'wi_reg_routing_config', $config );
	}
}

if ( ! function_exists( 'wi_reg_routing_utm_keys' ) ) {
	/**
	 * UTM keys in specificity order — a precise hit on utm_content beats a broad utm_source,
	 * so a "source only" rule can never steal a visitor from a "content" rule.
	 *
	 * @return string[]
	 */
	function wi_reg_routing_utm_keys() {
		return array( 'utm_content', 'utm_campaign', 'utm_term', 'utm_medium', 'utm_source' );
	}
}

if ( ! function_exists( 'wi_reg_routing_normalize_value' ) ) {
	/**
	 * Lower-case a value for comparison (rule 6).
	 *
	 * mb_strtolower when the mbstring extension is present (a non-ASCII UTM value would
	 * otherwise only lose its ASCII upper-case letters), strtolower as the portable
	 * fallback. Purely a comparison helper — never written back into a URL or a lead.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	function wi_reg_routing_normalize_value( $value ) {
		$value = (string) $value;
		if ( function_exists( 'mb_strtolower' ) ) {
			return mb_strtolower( $value, 'UTF-8' );
		}
		return strtolower( $value );
	}
}

if ( ! function_exists( 'wi_reg_routing_entry_for_campaign' ) ) {
	/**
	 * Normalized {sources, rules, configured} for one campaign.
	 *
	 * The campaign's own entry is read FIRST, the '*' entry second (rule 5), so the order of
	 * this list is what decides a tie between a general and a campaign rule.
	 *
	 * @param int        $campaign_id Campaign id.
	 * @param array|null $config      Optional already-read routing table.
	 * @return array{sources:int[],rules:array<int,array{match:string,value:string,prefix:bool,page:int}>,configured:bool}
	 */
	function wi_reg_routing_entry_for_campaign( $campaign_id, $config = null ) {
		$campaign_id = absint( $campaign_id );
		if ( null === $config ) {
			$config = wi_reg_routing_config();
		}

		$utm_keys    = wi_reg_routing_utm_keys();
		$sources     = array();
		$rules       = array();
		$rules_pages = array();
		$configured  = false;

		foreach ( array( $campaign_id, '*' ) as $key ) {
			if ( is_array( $config ) && isset( $config[ $key ] ) && is_array( $config[ $key ] ) ) {
				$configured = true;
			}
			$entry = ( is_array( $config ) && isset( $config[ $key ] ) && is_array( $config[ $key ] ) )
				? $config[ $key ]
				: array();

			if ( isset( $entry['sources'] ) && is_array( $entry['sources'] ) ) {
				foreach ( $entry['sources'] as $source_id ) {
					$source_id = absint( $source_id );
					if ( $source_id > 0 ) {
						$sources[ $source_id ] = $source_id;
					}
				}
			}

			if ( isset( $entry['rules'] ) && is_array( $entry['rules'] ) ) {
				foreach ( $entry['rules'] as $rule ) {
					if ( ! is_array( $rule ) ) {
						continue;
					}
					$match = isset( $rule['match'] ) ? sanitize_key( (string) $rule['match'] ) : '';
					$value = isset( $rule['value'] ) ? trim( (string) $rule['value'] ) : '';
					$page  = isset( $rule['page'] ) ? absint( $rule['page'] ) : 0;
					if ( '' === $match || '' === $value || $page < 1 || ! in_array( $match, $utm_keys, true ) ) {
						continue;
					}
					$rules[] = array(
						'match'  => $match,
						'value'  => $value,
						'prefix' => ! empty( $rule['prefix'] ),
						'page'   => $page,
					);
					$rules_pages[] = $page;
				}
			}
		}

		return array(
			'sources'    => array_values(
				// A page that a rule sends people *to* is never a page that sends people
				// away. For the same UTM this changes nothing at all — standing on B, the
				// match resolves to B again and the visitor is already there — but it makes
				// the one-hop bound explicit instead of leaving it to the rules being sane.
				array_diff( $sources, $rules_pages )
			),
			'rules'      => $rules,
			'configured' => $configured,
		);
	}
}

if ( ! function_exists( 'wi_reg_routing_match_page' ) ) {
	/**
	 * Resolve the target page id for a set of UTM values.
	 *
	 * Walks the keys from specific to general; within one key an exact rule beats a prefix
	 * rule, and the first hit wins (campaign rules are in front of '*' rules, see rule 5).
	 * No hit at all returns 0 — that is the normal case and means "leave the visitor where
	 * they are".
	 *
	 * @param array $utm   Column => value (from wi_lead_utm_columns_from_request()).
	 * @param array $rules Normalized rules.
	 * @return int Page id, or 0 when nothing matches.
	 */
	function wi_reg_routing_match_page( $utm, $rules ) {
		if ( ! is_array( $utm ) || empty( $utm ) || ! is_array( $rules ) || empty( $rules ) ) {
			return 0;
		}

		foreach ( wi_reg_routing_utm_keys() as $utm_key ) {
			$value_raw = isset( $utm[ $utm_key ] ) && is_string( $utm[ $utm_key ] ) ? trim( $utm[ $utm_key ] ) : '';
			if ( '' === $value_raw ) {
				continue;
			}
			// Rule 6: the comparison is case-insensitive, the value itself is not touched.
			$value = wi_reg_routing_normalize_value( $value_raw );

			// 1) Exact match — the same key, the identical value.
			foreach ( $rules as $rule ) {
				if ( $rule['match'] !== $utm_key || $rule['prefix']
					|| wi_reg_routing_normalize_value( $rule['value'] ) !== $value ) {
					continue;
				}
				return (int) $rule['page'];
			}

			// 2) Prefix match — "inv1" also covers "inv1|nachfix".
			foreach ( $rules as $rule ) {
				if ( $rule['match'] !== $utm_key || ! $rule['prefix'] ) {
					continue;
				}
				// strpos(), not str_starts_with(): the plugin supports PHP 7.4.
				if ( 0 === strpos( $value, wi_reg_routing_normalize_value( $rule['value'] ) ) ) {
					return (int) $rule['page'];
				}
			}
		}

		return 0;
	}
}

if ( ! function_exists( 'wi_reg_routing_page_campaign_id' ) ) {
	/**
	 * Campaign a WI-linked page belongs to (0 when it belongs to none).
	 *
	 * Both meta sources every other resolver in the plugin reads, in the order they are read
	 * there: webinarignitionx_meta_box_select first, webinarignitionx_webinar_id second
	 * (webinarignition_post_has_webinar_id(), inc/wi-frontend-functions.php). This function
	 * is the routing's membership test — for the page the visitor stands on *and* for the
	 * target — so it has to answer exactly like the code that later decides whether the page
	 * is a WI surface at all. Reading the pair the other way round made the routing claim a
	 * page belongs to a campaign that the front-end handler then refused to treat as a
	 * campaign page.
	 *
	 * The meta pair alone is not the whole answer, though (found by the reviewer 2026-10-05):
	 * webinarignition_post_has_webinar_id() carries two more fallbacks, and a page that owns
	 * its campaign only through one of them was invisible here. Measured on LIVE 2026-10-05:
	 * **46 published pages embed [wi_webinar_block], and all 46 also carry the meta** — so
	 * today no page in this install is affected and the gap is latent, not acute. It opens the
	 * moment a host builds a page the way the plugin's own builder does (shortcode, no custom
	 * fields): as a `sources` entry such a page was skipped entirely (campaign_id 0 -> early
	 * return), and as a rule target it was waved through by the `owner == 0` door below
	 * instead of being checked. With the fallback the routing answers like the rest of the
	 * plugin — and a foreign campaign's shortcode page is now refused instead of allowed.
	 *
	 * @param int $page_id Page id.
	 * @return int
	 */
	function wi_reg_routing_page_campaign_id( $page_id ) {
		$page_id     = absint( $page_id );
		$campaign_id = (int) get_post_meta( $page_id, 'webinarignitionx_meta_box_select', true );
		if ( $campaign_id < 1 ) {
			$campaign_id = (int) get_post_meta( $page_id, 'webinarignitionx_webinar_id', true );
		}
		// Fallback 1 of the house resolver: a custom thank-you page recorded on the campaign.
		if ( $campaign_id < 1 && function_exists( 'wi_lookup_campaign_id_for_custom_thankyou_page' ) ) {
			$campaign_id = (int) wi_lookup_campaign_id_for_custom_thankyou_page( $page_id );
		}
		// Fallback 2: the campaign named in the page's own [wi_webinar_block id="…"] shortcode.
		if ( $campaign_id < 1 ) {
			$campaign_id = wi_reg_routing_campaign_id_from_shortcode( $page_id );
		}
		return $campaign_id;
	}
}

if ( ! function_exists( 'wi_reg_routing_campaign_id_from_shortcode' ) ) {
	/**
	 * Campaign id named by a page's own [wi_webinar_block id="…"] shortcode.
	 *
	 * Same source webinarignition_post_has_webinar_id() uses (webinarignition_get_shortcode_attributes(),
	 * inc/wi-frontend-functions.php) — but that helper only ever looks at the current $post, so it
	 * cannot answer for a target page the visitor is not standing on. This reads the page's raw
	 * content instead, tolerant of both write styles: plain `id="10"` and the block-editor's
	 * escaped `id=\"10\"` (wi_normalize_shortcode_quotes(), the same guard wi_page_role() uses).
	 *
	 * Deliberate limit (Tobias 2026-10-05, see the file header): only post_content is read — not
	 * widgets, widget_block or FSE template parts, which the house resolver additionally scans. It
	 * also matches an escaped [[wi_webinar_block …]] (a false positive). Both measured latent on
	 * LIVE 2026-10-05; keep them in mind before trusting this for a page that owns its campaign
	 * only through one of those sources.
	 *
	 * @param int $page_id Page id.
	 * @return int Campaign id, or 0.
	 */
	function wi_reg_routing_campaign_id_from_shortcode( $page_id ) {
		$content = (string) get_post_field( 'post_content', absint( $page_id ), 'raw' );
		if ( '' === $content ) {
			return 0;
		}
		if ( function_exists( 'wi_normalize_shortcode_quotes' ) ) {
			$content = wi_normalize_shortcode_quotes( $content );
		}
		if ( ! preg_match_all( '/\[\s*wi_webinar_block\b([^\]]*)\]/i', $content, $shortcodes ) ) {
			return 0;
		}
		foreach ( $shortcodes[1] as $attributes ) {
			// The attribute order is not fixed, so the id is looked up inside the attribute list.
			if ( preg_match( '/\bid\s*=\s*\\\\?["\']\s*(\d+)\s*\\\\?["\']/', (string) $attributes, $id_match ) ) {
				$campaign_id = absint( $id_match[1] );
				if ( $campaign_id > 0 ) {
					return $campaign_id;
				}
			}
		}
		return 0;
	}
}

if ( ! function_exists( 'wi_reg_routing_forward_args' ) ) {
	/**
	 * The query parameters a routed visitor keeps.
	 *
	 * A named list, never the raw query string — the same decision
	 * wi_registration_page_offline_redirect() already made for the draft-page hop:
	 *   - the five UTM columns, so attribution survives the hop;
	 *   - register-now / login / n / e / readonly (the one-click set the host's own link
	 *     builders emit) plus sal / r / ln / first / email, which the registration form
	 *     reads when it prefills.
	 * Room and thank-you state (lid, confirmed, wi_state, watch_type, live, replay) stays
	 * out: a registration page must never inherit room state.
	 *
	 * Why sal / r / ln / first / email are here although
	 * wi_registration_page_offline_redirect() deliberately leaves them out: that sister
	 * guard serves a *draft-page rescue*, where the link may come from anywhere and nothing
	 * is known about the sender. This hop only ever runs for a link the host put into a mail
	 * to one named recipient, and both receiving surfaces really consume these keys —
	 * inc/lp/auto-register.php reads n, e, sal, r, ln and login for the prefill, and
	 * inc/lp/partials/registration_page/optin-form-generate.php reads e, email, first, ln,
	 * sal, r (the last two even base64-decoded, which only makes sense if a mail tool writes
	 * them). Dropping them would silently un-personalise the very link this file exists for.
	 * They add no input class that n/e do not already carry on the same request.
	 *
	 * Values are rawurlencode()d because add_query_arg() does not encode — without this a
	 * "+" in an address would arrive as a space and the prefill would be wrong.
	 *
	 * @param array $request Raw request array ($_GET, or the parsed REQUEST_URI query).
	 * @return array<string,string> Key => encoded value.
	 */
	function wi_reg_routing_forward_args( $request ) {
		if ( ! is_array( $request ) ) {
			return array();
		}

		$forward_keys = array(
			'utm_source',
			'utm_medium',
			'utm_campaign',
			'utm_term',
			'utm_content',
			'register-now',
			'login',
			'n',
			'e',
			'readonly',
			'sal',
			'r',
			'ln',
			'first',
			'email',
			// The live 1-click's own no-JS fallback marker (inc/lp/auto-register.php). Without it
			// here, a routing hop would drop the marker and a JS-less visitor could never reach
			// the server route (Prüfer-Fund 5, 2026-09-30).
			'wi_ar_server',
		);

		$out = array();
		foreach ( $forward_keys as $key ) {
			if ( ! isset( $request[ $key ] ) || ! is_scalar( $request[ $key ] ) ) {
				// ?n[]=a arrives as an array; casting it would print "Array to string
				// conversion" into the body before the 302 and, on a server without an
				// output buffer, wp_redirect() would fail with "headers already sent".
				continue;
			}
			$value = sanitize_text_field( wp_unslash( (string) $request[ $key ] ) );
			if ( '' === $value && 'register-now' !== $key ) {
				continue;
			}
			$out[ $key ] = rawurlencode( $value );
		}

		return $out;
	}
}

if ( ! function_exists( 'wi_reg_routing_target_is_usable' ) ) {
	/**
	 * May this page receive a routed visitor?
	 *
	 * @param int $target_id   Candidate page id.
	 * @param int $campaign_id Campaign the visitor is currently in.
	 * @return bool
	 */
	function wi_reg_routing_target_is_usable( $target_id, $campaign_id ) {
		$target_id   = absint( $target_id );
		$campaign_id = absint( $campaign_id );
		if ( $target_id < 1 || $campaign_id < 1 ) {
			return false;
		}

		$post = get_post( $target_id );
		if ( ! ( $post instanceof WP_Post ) || 'page' !== $post->post_type ) {
			return false;
		}
		if ( in_array( (string) $post->post_status, array( 'draft', 'pending', 'trash', 'auto-draft' ), true ) ) {
			return false;
		}

		// Rule 3: the target must belong to the *same* campaign — not "no campaign at all"
		// and not "some other campaign". A one-click link is a real inbox address, and the
		// page it lands on must be a registration surface of the campaign the visitor is in;
		// on a page without campaign meta ?register-now does nothing at all, so the recipient
		// would not be registered — without an error anywhere. This is the same strict test
		// wi_registration_page_offline_redirect() applies before it forwards a one-click link
		// (inc/wi-participant-urls.php).
		$owner = wi_reg_routing_page_campaign_id( $target_id );
		if ( $owner !== $campaign_id ) {
			return false;
		}

		// A thank-you or ended page is not a registration surface. Only a *positive*
		// thankyou/closed answer blocks here — 'unknown' must never have a consequence.
		if ( function_exists( 'wi_page_role_blocks_registration_use' )
			&& wi_page_role_blocks_registration_use( $target_id ) ) {
			return false;
		}

		return true;
	}
}

if ( ! function_exists( 'wi_reg_routing_request_address' ) ) {
	/**
	 * The addressee a request carries: a real e-mail (plain or base64) plus an optional name.
	 *
	 * Same decoding as inc/lp/auto-register.php, so a link that would have registered a lead
	 * there is recognised here as well. A placeholder literal ("{first_name}", "EMAIL") counts
	 * as no addressee, exactly as it does over there.
	 *
	 * @param array $request Raw request array.
	 * @return array{email:string,name:string}|null
	 */
	function wi_reg_routing_request_address( $request ) {
		if ( ! is_array( $request ) ) {
			return null;
		}

		$plain_email = ( isset( $request['e'] ) && is_scalar( $request['e'] ) )
			? sanitize_text_field( wp_unslash( (string) $request['e'] ) )
			: '';
		if ( function_exists( 'wi_is_cta_placeholder_literal' ) && wi_is_cta_placeholder_literal( $plain_email ) ) {
			$plain_email = '';
		}
		$email = is_email( $plain_email ) ? $plain_email : base64_decode( $plain_email ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- house convention, same decode as inc/lp/auto-register.php.
		$email = is_email( $email ) ? sanitize_email( $email ) : '';
		if ( '' === $email ) {
			return null;
		}

		$name = ( isset( $request['n'] ) && is_scalar( $request['n'] ) )
			? sanitize_text_field( wp_unslash( (string) $request['n'] ) )
			: '';
		if ( '' !== $name && function_exists( 'wi_is_cta_placeholder_literal' ) && wi_is_cta_placeholder_literal( $name ) ) {
			$name = '';
		}

		return array(
			'email' => $email,
			'name'  => $name,
		);
	}
}

if ( ! function_exists( 'wi_reg_routing_click_confirm_args' ) ) {
	/**
	 * Is this request a one-click arrival that may be answered with the audience page?
	 *
	 * True only for the shape the host's own link builders emit (the same shape
	 * wi_participant_grid_register_url() produces and the invite mails carry):
	 *   ?register-now&login=true&n=…&e=…&readonly=true
	 * with a real address in e. Anything else — register-now without login, a placeholder
	 * address, no address — keeps the historic behaviour and is never converted into a
	 * confirm step; those links would not have registered anybody either.
	 *
	 * @param array $request Raw request array.
	 * @return array{email:string,name:string}|null
	 */
	function wi_reg_routing_click_confirm_args( $request ) {
		if ( ! is_array( $request ) || ! isset( $request['register-now'] ) ) {
			return null;
		}
		if ( ! isset( $request['login'] ) || ! is_scalar( $request['login'] ) ) {
			return null;
		}
		$login = strtolower( trim( (string) wp_unslash( $request['login'] ) ) );
		if ( ! in_array( $login, array( 'true', '1', 'yes' ), true ) ) {
			return null;
		}

		return wi_reg_routing_request_address( $request );
	}
}

if ( ! function_exists( 'wi_reg_routing_click_confirm_href' ) ) {
	/**
	 * The one-click URL the confirm block's button points at.
	 *
	 * Built from the *current* address — the hop has stripped register-now/login/readonly, so
	 * putting register-now and login back on reproduces the mail link exactly, with n/e/UTM
	 * already in place. Nothing is duplicated from the link builders: this is the same URL
	 * shape, only emitted one click later.
	 *
	 * The second request is never routed (a target page is struck from the source list), so
	 * it cannot loop; it reaches the normal one-click takeover, registers the lead and goes
	 * to the thank-you page.
	 *
	 * @param int   $page_id Page the visitor is on.
	 * @param array $request Raw request array.
	 * @return string Empty when the URL cannot be built.
	 */
	function wi_reg_routing_click_confirm_href( $page_id, $request ) {
		$page_id = absint( $page_id );
		if ( $page_id < 1 ) {
			return '';
		}
		$base = get_permalink( $page_id );
		if ( ! $base ) {
			return '';
		}

		$args = wi_reg_routing_forward_args( $request );
		// The hop removed them; the button is what puts the one-click back.
		unset( $args['readonly'] );
		$args['register-now'] = '';
		$args['login']        = 'true';

		return (string) esc_url_raw( add_query_arg( $args, $base ) );
	}
}

if ( ! function_exists( 'wi_reg_routing_report_idle_config' ) ) {
	/**
	 * Say something when the routing is configured but provably cannot act.
	 *
	 * Two silent dead ends exist: sources without rules (nothing can ever be redirected) and
	 * rules whose only sources are the rule targets themselves (the loop guard strikes them,
	 * the source list ends up empty). In both cases the host sees a routing table that looks
	 * filled in and a front end that does nothing at all — the one failure mode of this
	 * feature that nobody would notice. Reported once per campaign per hour, through
	 * error_log(), which is where the rest of the plugin's guarded diagnostics go.
	 *
	 * @param int   $campaign_id Campaign id.
	 * @param array $entry       Normalized entry (see wi_reg_routing_entry_for_campaign()).
	 * @return void
	 */
	function wi_reg_routing_report_idle_config( $campaign_id, $entry ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || empty( $entry['configured'] ) ) {
			return;
		}
		if ( ! empty( $entry['sources'] ) && ! empty( $entry['rules'] ) ) {
			return;
		}
		// A table with neither sources nor rules is simply the feature switched off; only
		// half-configured tables are worth a line, and only when they were filled in at all.
		if ( empty( $entry['sources'] ) && empty( $entry['rules'] ) ) {
			return;
		}

		$key = 'wi_reg_routing_idle_' . $campaign_id;
		if ( get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, HOUR_IN_SECONDS );

		$reason = empty( $entry['rules'] )
			? 'no rules'
			: 'no usable sources (every source is also a rule target)';
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		error_log( '[WI_REG_ROUTING] campaign ' . $campaign_id . ': routing table configured but idle — ' . $reason . '.' );
	}
}

if ( ! function_exists( 'wi_reg_routing_is_one_click_request' ) ) {
	/**
	 * Is this request the host's *one-click* link (the kind that registers without typing)?
	 *
	 * `?register-now&login=true&n=…&e=…` is that link (measured across the repo: the Groundhogg
	 * mails and every WI link builder emit `register-now` and `login=true` together). The two
	 * parameters are NOT the same thing, and treating them as one is what made the prefill-only
	 * form of the link unusable (Tobias 2026-10-05):
	 *
	 *   - `register-now` alone means "prefill the registration form from this link". A visitor
	 *     following it should land on the registration page, see their name and address already
	 *     in the fields, and press Register.
	 *   - `login=true` on top means "and register them straight away, without the form".
	 *
	 * The auto-register surface (`webinarignition_display_auto_register_page()`,
	 * inc/wi-frontend-functions.php) took over on `register-now` alone. Its own JS then bounced the
	 * visitor to the campaign's default registration page — with `register-now` stripped by the
	 * bounce, so the prefill gate closed again and the form arrived **empty** (measured
	 * 2026-10-05 on LIVE: both `#optName` and `#optEmail` `value=""`). Wrong page AND empty fields
	 * is the worst of both.
	 *
	 * @return bool
	 */
	function wi_reg_routing_is_one_click_request() {
		if ( ! isset( $_GET['register-now'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}
		if ( ! isset( $_GET['login'] ) || ! is_scalar( $_GET['login'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}
		$login = strtolower( trim( wp_unslash( (string) $_GET['login'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// Exactly the set inc/lp/auto-register.php uses for $login_enabled
		// (auto-register.php:61 — in_array(strtolower($login_raw), array('true','1','yes'))), and the
		// same one wi_reg_routing_click_confirm_args() (:641) uses. All three must stay identical:
		// WI's own link builders and the sent mails emit true/1/yes only, so "on" was an unproven
		// extra assumption (Tobias 2026-10-05, removed). The reason the sets must agree, not merely
		// "look alike": this helper decides whether the ?register-now *takeover* runs. Handing it a
		// value the takeover itself reads as "not login" ("on") sends the visitor into that surface
		// although no one-click was asked for — its JS then bounces to the campaign's default page,
		// which is the very failure this helper exists to remove. "on" is in truth a prefill-only
		// link and must take the prefill path.
		return in_array( $login, array( 'true', '1', 'yes' ), true );
	}
}

if ( ! function_exists( 'wi_reg_routing_maybe_redirect' ) ) {
	/**
	 * Send a visitor with UTM parameters to their audience's registration page.
	 *
	 * Runs on template_redirect priority 3: after the draft-page rescue (priority 1) and
	 * before webinarignition_template_redirect() (priority 10) hands the request to the
	 * ?register-now auto-register surface — so a one-click link is routed first, lands on the
	 * audience page as a *page*, and the one-click is offered there (see the file header).
	 *
	 * Two jobs, both decided from the same query string:
	 *   a) a source page with a matching rule redirects to the target;
	 *   b) a target page that a one-click arrival has landed on gets the confirm block
	 *      (state stashed here, rendered later by wi_reg_routing_click_confirm_content())
	 *      and is answered uncached, because it carries the recipient's address.
	 *
	 * @return void
	 */
	function wi_reg_routing_maybe_redirect() {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		if ( is_404() || is_preview() || is_feed() || is_robots() || is_trackback() || is_customize_preview() ) {
			return;
		}
		// The host's own draft preview is never competed with.
		if ( isset( $_GET['preview'] ) || isset( $_GET['preview_id'] ) || isset( $_GET['p'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( ! is_page() ) {
			return;
		}

		$page_id = (int) get_queried_object_id();
		if ( $page_id < 1 ) {
			return;
		}

		$campaign_id = wi_reg_routing_page_campaign_id( $page_id );
		if ( $campaign_id < 1 ) {
			return;
		}

		$entry = wi_reg_routing_entry_for_campaign( $campaign_id );
		if ( empty( $entry['rules'] ) ) {
			// Half-configured tables are reported once an hour (F5) — a table that is
			// completely empty is the feature switched off and stays silent.
			wi_reg_routing_report_idle_config( $campaign_id, $entry );
			return;
		}

		// The request as the visitor really sent it. $_GET is complete in the normal case;
		// the parsed REQUEST_URI covers hosts/edges that hand the query through differently
		// — the same fallback chain auto-register.php already uses.
		$request = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_SERVER['REQUEST_URI'] ) ) {
			$raw_query = (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_QUERY );
			if ( '' !== $raw_query ) {
				parse_str( $raw_query, $raw_parsed );
				if ( is_array( $raw_parsed ) && ! empty( $raw_parsed ) ) {
					$request = array_merge( $raw_parsed, $request );
				}
			}
		}

		// Only a page the host declared a collector redirects. Everything else — including
		// every audience page itself — leaves through the second branch below.
		$is_source = in_array( $page_id, $entry['sources'], true );

		if ( ! $is_source ) {
			// A rule target is never a source (see the loop guard), so this is where a landed
			// one-click arrival arrives. Pages outside the table leave without doing anything.
			wi_reg_routing_maybe_render_click_confirm( $page_id, $campaign_id, $entry, $request );
			wi_reg_routing_report_idle_config( $campaign_id, $entry );
			return;
		}

		if ( empty( $entry['sources'] ) ) {
			// Cannot happen for a page that just tested as a source, kept as a belt-and-braces
			// guard so the report below always has a caller.
			wi_reg_routing_report_idle_config( $campaign_id, $entry );
			return;
		}

		// Never hijack a thank-you or ended page, even if it sits in the list by mistake.
		if ( function_exists( 'wi_page_role' ) && 'thankyou' === wi_page_role( $page_id ) ) {
			return;
		}

		$utm = array();
		if ( function_exists( 'wi_lead_utm_columns_from_request' ) ) {
			$utm = wi_lead_utm_columns_from_request( $request );
		}

		// A collector's answer depends on the query string, so a stored 200 for such a URL is
		// always the wrong answer — either it hides the routing, or (worse) it hides the
		// visitor's own prefill. Measured 2026-09-29 on webinarignition.com: long after the
		// routing was deployed, the WordPress.com edge still answered
		//   /the-webinar-driving-school/?utm_source=groundhogg&utm_campaign=invite&utm_content=inv1
		// with a five-minute-old 200 (server-timing cache;desc=HIT) and the visitor was never
		// routed. Purging alone does not hold — the entry returns with the next cacheable
		// request, and there are as many URL variants as there are recipients. The header does
		// hold: a collector URL carrying utm_* never enters the edge cache at all. Pages
		// without UTM keep being cached exactly as before.
		if ( ! empty( $utm ) ) {
			wi_reg_routing_send_nocache();
		}

		if ( empty( $utm ) ) {
			return;
		}

		$target_id = wi_reg_routing_match_page( $utm, $entry['rules'] );
		if ( $target_id < 1 || $target_id === $page_id ) {
			return;
		}
		if ( ! wi_reg_routing_target_is_usable( $target_id, $campaign_id ) ) {
			return;
		}

		$target = get_permalink( $target_id );
		if ( ! $target ) {
			return;
		}

		// The landing-page-visible hop: a one-click arrival is forwarded *without* its
		// one-click parameters, so the audience page renders as a page instead of being
		// swallowed by the ?register-now takeover. The addressee (n/e) and the UTM values
		// stay on the URL; the confirm block on that page turns them back into a one-click
		// button (wi_reg_routing_click_confirm_href()). See the file header for the measured
		// hop chain this replaces.
		$forward      = wi_reg_routing_forward_args( $request );
		$one_click    = wi_reg_routing_click_confirm_args( $request );
		$show_page    = ( null !== $one_click );
		if ( $show_page ) {
			unset( $forward['register-now'], $forward['login'], $forward['readonly'] );
		}

		$target = esc_url_raw( add_query_arg( $forward, $target ) );

		// A redirect that depends on the query string must never be kept by an edge cache:
		// otherwise the next visitor without UTM would be sent to the audience page too.
		// The response depends on the URL alone, so no Vary header is needed.
		wi_reg_routing_send_nocache();

		// Self-redirect is never a redirect. wi_ty_safe_redirect_if_different() answers this
		// itself (and exits when it redirects), so the only thing left to do here is to make
		// sure the request does not fall through to a second, unguarded redirect below.
		// An unreadable current URL ('') is treated as "cannot rule a self-redirect out" and
		// stops the request as well: a redirect that cannot be proven to lead away is not sent.
		$current = function_exists( 'wi_ty_current_request_url' ) ? (string) wi_ty_current_request_url() : '';
		if ( '' === $current ) {
			return;
		}
		if ( untrailingslashit( $current ) === untrailingslashit( $target ) ) {
			return;
		}
		if ( function_exists( 'wi_ty_safe_redirect_if_different' ) ) {
			wi_ty_safe_redirect_if_different( $target, 302 );
			// Reached only when the helper declined (self/empty target) — no fallback.
			return;
		}

		// 302, not 301: the host can change or delete the mapping at any moment, and a
		// browser that cached a permanent redirect would keep skipping it long after that.
		wp_safe_redirect( $target, 302, 'WebinarIgnition' );
		exit;
	}
	add_action( 'template_redirect', 'wi_reg_routing_maybe_redirect', 3 );
}

if ( ! function_exists( 'wi_reg_routing_send_nocache' ) ) {
	/**
	 * Uncached response — through the house helper when it is loaded.
	 *
	 * wi_send_participant_nocache_headers() (inc/wi-cache-compat.php) does everything
	 * nocache_headers() does and adds the LiteSpeed signal (X-LiteSpeed-Cache-Control and,
	 * when the LSCWP hook exists, the litespeed_control_set_nocache action). A registration
	 * page on a LiteSpeed host without that header can otherwise be cached with a visitor's
	 * prefill in it — the same failure class as the measured edge-cache 200 for a collector
	 * URL. The add_action('send_headers') fallback of the old inline pair is unnecessary:
	 * wi-send_participant… is called during template_redirect, before headers are sent.
	 *
	 * @return void
	 */
	function wi_reg_routing_send_nocache() {
		if ( headers_sent() ) {
			return;
		}
		if ( function_exists( 'wi_send_participant_nocache_headers' ) ) {
			wi_send_participant_nocache_headers();
			return;
		}
		if ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}
		header( 'Cache-Control: no-store, no-cache, must-revalidate, private, max-age=0' );
	}
}

if ( ! function_exists( 'wi_reg_routing_maybe_render_click_confirm' ) ) {
	/**
	 * Prepare the confirm block for a landed one-click arrival.
	 *
	 * Conditions, all of them necessary: the page is a rule *target* of this campaign (so the
	 * host pointed at it), the request carries a real address in e but no register-now/login
	 * (i.e. it is the request this file created for a one-click arrival), and it is not a
	 * host preview. Anything else is a normal page view and stays untouched — including any
	 * page that is not part of a routing table at all.
	 *
	 * @param int   $page_id     Page the visitor is on.
	 * @param int   $campaign_id Its campaign.
	 * @param array $entry       Normalized entry.
	 * @param array $request     Raw request.
	 * @return void
	 */
	function wi_reg_routing_maybe_render_click_confirm( $page_id, $campaign_id, $entry, $request ) {
		if ( isset( $request['register-now'] ) || isset( $request['login'] ) ) {
			return;
		}
		// The hop strips all three of these flags (wi_reg_routing_maybe_redirect():763), so their
		// absence is what a request that came through it looks like. `readonly` is the one that
		// separates the hop from an unrelated auto-register prefill link — every WI-written
		// evergreen link carries it (auto-register.php:110-112 forwards it, the builder writes it),
		// and its own policy keeps such a link a prefill, never a registration. Without this check
		// the 20s auto-continue below would turn exactly that documented path into a silent
		// registration. (A hand-written link that omits readonly cannot be told apart from a hop
		// arrival without more state; it is none of this campaign's links.)
		if ( isset( $request['readonly'] ) ) {
			return;
		}
		if ( ! is_array( $entry['rules'] ) || empty( $entry['rules'] ) ) {
			return;
		}
		$rule_pages = array();
		foreach ( $entry['rules'] as $rule ) {
			$rule_pages[] = (int) $rule['page'];
		}
		if ( ! in_array( (int) $page_id, $rule_pages, true ) ) {
			return;
		}

		$args = wi_reg_routing_request_address( $request );
		if ( null === $args ) {
			// Needs the address, not the one-click flags: the hop kept e, the flags are gone.
			return;
		}
		if ( ! wi_reg_routing_target_is_usable( $page_id, $campaign_id ) ) {
			return;
		}

		$href = wi_reg_routing_click_confirm_href( $page_id, $request );
		if ( '' === $href ) {
			return;
		}

		$GLOBALS['wi_reg_routing_click_confirm'] = array(
			'page_id' => (int) $page_id,
			'email'   => (string) $args['email'],
			'name'    => (string) $args['name'],
			'href'    => $href,
		);

		// The block prints the recipient's name and address — personal data. It must never be
		// served from a shared cache, even though the URL it hangs on is already uniqued by
		// that address.
		wi_reg_routing_send_nocache();
	}
}

if ( ! function_exists( 'wi_reg_routing_click_confirm_content' ) ) {
	/**
	 * Render the confirm block in front of the page content.
	 *
	 * Priority 20: after do_blocks (9), do_shortcode (11) and wpautop (10), so the block's
	 * own markup is appended as-is and never re-paragraphed or expanded.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	function wi_reg_routing_click_confirm_content( $content ) {
		if ( empty( $GLOBALS['wi_reg_routing_click_confirm'] ) || ! is_array( $GLOBALS['wi_reg_routing_click_confirm'] ) ) {
			return $content;
		}
		$state = $GLOBALS['wi_reg_routing_click_confirm'];
		if ( ! is_singular( 'page' ) || (int) get_the_ID() !== (int) $state['page_id'] ) {
			return $content;
		}

		$html = wi_reg_routing_click_confirm_html( $state );
		if ( '' === $html ) {
			return $content;
		}
		return $html . $content;
	}
	add_filter( 'the_content', 'wi_reg_routing_click_confirm_content', 20 );
}

if ( ! function_exists( 'wi_reg_routing_click_confirm_html' ) ) {
	/**
	 * Markup + the optional auto-continue for the confirm block.
	 *
	 * The block is deliberately plain: one sentence naming the recipient, one button that
	 * carries the original one-click, one line pointing at the form underneath, and inline
	 * styles only (the page it lands on is the host's design, and this file must not depend
	 * on a stylesheet that may not be enqueued).
	 *
	 * The auto-continue length is filterable:
	 *   add_filter( 'wi_reg_routing_click_confirm_delay', fn() => 0 ); // button only
	 * Twenty seconds and a cancel on the first real interaction is the house pattern for
	 * "continue unless the visitor does something" (inc/wi-frontend-templates-functions.php).
	 * It is the reason the landing page is visible *without* costing the recipient a step: a
	 * reader touches something and keeps reading, an idle recipient is registered the way the
	 * mail promised.
	 *
	 * @param array $state {page_id, email, name, href}.
	 * @return string
	 */
	function wi_reg_routing_click_confirm_html( $state ) {
		$email = isset( $state['email'] ) ? (string) $state['email'] : '';
		$name  = isset( $state['name'] ) ? (string) $state['name'] : '';
		$href  = isset( $state['href'] ) ? (string) $state['href'] : '';
		if ( '' === $email || '' === $href ) {
			return '';
		}

		$lang_raw  = '';
		$campaign  = isset( $state['page_id'] ) && class_exists( 'WebinarignitionManager' )
			? WebinarignitionManager::webinarignition_get_webinar_data( wi_reg_routing_page_campaign_id( (int) $state['page_id'] ) )
			: null;
		if ( is_object( $campaign ) && ! empty( $campaign->webinar_lang ) ) {
			$lang_raw = (string) $campaign->webinar_lang;
		} elseif ( function_exists( 'get_bloginfo' ) ) {
			$lang_raw = (string) get_bloginfo( 'language' );
		}
		$is_de = ( 0 === strpos( strtolower( $lang_raw ), 'de' ) );

		// Two locales, deliberately: this file cannot add entries to the plugin's .po files, and
		// a __() call without a translation behind it answers in English — which would leave a
		// German campaign's recipient with an English confirm line. So German is served from the
		// literal below, everything else goes through the textdomain (translation-ready), with
		// the same English source text as its fallback. The %s in the hint is the address.
		if ( $is_de ) {
			$lead_in = ( '' !== $name )
				? sprintf( 'Hallo %s, diese Seite ist für dich.', $name )
				: 'Diese Seite ist für dich.';
			$button  = 'Jetzt mit einem Klick anmelden';
			$hint    = 'Angemeldet wird mit %s — oder nutze einfach das Formular auf dieser Seite.';
		} else {
			$lead_in = ( '' !== $name )
				? sprintf(
					/* translators: %s: recipient first name from the invitation link. */
					__( 'Hi %s, this page is for you.', 'webinar-ignition' ),
					$name
				)
				: __( 'This page is for you.', 'webinar-ignition' );
			$button  = __( 'Register with one click', 'webinar-ignition' );
			$hint    = __( 'You are registering as %s — or just use the form on this page.', 'webinar-ignition' );
		}

		$delay = (int) apply_filters( 'wi_reg_routing_click_confirm_delay', 20 );
		if ( $delay < 0 ) {
			$delay = 0;
		}

		$html  = '<div class="wi-reg-confirm" style="max-width:720px;margin:18px auto;padding:18px 20px;border:1px solid rgba(0,0,0,.12);border-radius:12px;background:rgba(0,0,0,.02);text-align:center;font-size:16px;line-height:1.5;">';
		$html .= '<p style="margin:0 0 12px;">' . esc_html( $lead_in ) . '</p>';
		$html .= '<p style="margin:0 0 12px;"><a class="wi-reg-confirm-button" href="' . esc_url( $href ) . '" style="display:inline-block;padding:14px 26px;border-radius:8px;background:#111;color:#fff;text-decoration:none;font-weight:600;">' . esc_html( $button ) . '</a></p>';
		$html .= '<p style="margin:0;font-size:14px;opacity:.75;">' . esc_html( sprintf( $hint, $email ) ) . '</p>';
		$html .= '</div>';

		if ( $delay > 0 ) {
			// Same shape as the existing "continue unless the visitor interacts" snippet
			// (inc/wi-frontend-templates-functions.php): one timer, cancelled by the first real
			// interaction. "Real" is the point — a bare focusin (the browser handing the document
			// focus on load) is not an interaction, only a focusin on a form field is. Measured
			// 2026-09-29 in the agent browser: the too-eager listener cancelled the timer on load,
			// so the one-click never continued and the "no extra step" promise silently broke.
			$js = '(function(){var u=' . wp_json_encode( $href ) . ';'
				. 'var t=window.setTimeout(function(){window.location.href=u;},' . ( $delay * 1000 ) . ');'
				. 'var c=function(){window.clearTimeout(t);};'
				. 'var f=function(e){var n=e&&e.target?String(e.target.nodeName||""):"";'
				. 'if(n==="INPUT"||n==="TEXTAREA"||n==="SELECT"){c();}};'
				. 'document.addEventListener("focusin",f,{once:true});'
				. '["keydown","pointerdown","touchstart","wheel","scroll"].forEach(function(e){'
				. 'document.addEventListener(e,c,{once:true,passive:true});});'
				. '}());';
			$html .= '<script>' . $js . '</script>' . "\n"; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- a single inline line, exactly like the existing house snippet.
		}

		return $html;
	}
}

if ( ! function_exists( 'wi_reg_routing_describe' ) ) {
	/**
	 * Human-readable view of the routing table — for the host's own check and for proofs.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return array{sources:array<int,string>,rules:array<int,string>} page id => "title (url)" pairs and rule texts.
	 */
	function wi_reg_routing_describe( $campaign_id ) {
		$entry = wi_reg_routing_entry_for_campaign( $campaign_id );

		$label = static function ( $page_id ) {
			$page_id = absint( $page_id );
			return $page_id . ' | ' . get_the_title( $page_id ) . ' | ' . (string) get_permalink( $page_id );
		};

		$sources = array();
		foreach ( $entry['sources'] as $source_id ) {
			$sources[ $source_id ] = $label( $source_id );
		}

		$rules = array();
		foreach ( $entry['rules'] as $rule ) {
			$rules[] = sprintf(
				'%s %s %s  ->  %s',
				strtoupper( $rule['match'] ),
				$rule['prefix'] ? 'beginnt mit' : '=',
				$rule['value'],
				$label( $rule['page'] )
			);
		}

		return array(
			'sources' => $sources,
			'rules'   => $rules,
		);
	}
}
