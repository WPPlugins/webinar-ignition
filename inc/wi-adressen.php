<?php
/**
 * WI — Adressen: one façade for the six participant/preview surfaces.
 *
 * WHY THIS FILE EXISTS
 * --------------------
 * 54 places in this plugin build participant or preview URLs, and each one learned its own
 * lessons separately: registration grew three guards in five days, thank-you and ended got
 * theirs a day later, the third branch has none at all. That is the root cause — every step
 * learns alone.
 *
 * The real root cannot be repaired: WebinarignitionManager::webinarignition_get_permalink()
 * always ends in wi_ensure_absolute_email_url(), which turns an empty result into
 * home_url( '/' ). It therefore cannot say "I do not know" — and with 71 callers across 32
 * files, changing that would hit every existing customer. So this file does not touch it.
 *
 * Instead: legacy path plus a second, stricter path next to it — the same split the plugin
 * already uses for GB and HC. Old behaviour keeps running untouched, the new one can be
 * switched off in a single line (see wi_adressen_strict_erlaubt below).
 *
 * WHAT IS DIFFERENT HERE
 * ----------------------
 * Every function returns an address AND a reason. A caller does not get "here is a URL", it
 * gets either a URL, or an empty URL plus the reason why there is none: no page linked, page
 * is a draft, page belongs to a different webinar, page is the thank-you page, page carries
 * practically no content. Host warnings, previews and QA runs can then be fed from ONE source
 * instead of eleven.
 *
 * NOTHING NEW IS INVENTED HERE. All resolving is done by the existing, already-hardened
 * helpers: wi_room_base_url_for_page_id(), wi_resolve_webinar_room_base_url(), wi_page_role(),
 * the ownership pattern from wi_get_default_registration_page_id_for_campaign() (#A1428) and
 * wi_url_live_join().
 *
 * NOT WIRED UP YET. No caller is routed through this file, and this file registers no hooks.
 * It defines functions and nothing else.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_adressen_stufen' ) ) {
	/**
	 * The six steps this façade knows.
	 *
	 * @return array
	 */
	function wi_adressen_stufen() {
		return array( 'anmeldung', 'danke', 'raum', 'replay', 'beendet', 'vorschau' );
	}
}

if ( ! function_exists( 'wi_adressen_kampagne' ) ) {
	/**
	 * Campaign row for an id (or pass-through when a row object is already given).
	 *
	 * Campaigns live in wp_options as webinarignition_campaign_<id> — there is no campaign
	 * table to query, so this always goes through the manager's own reader.
	 *
	 * @param object|int $campaign Campaign row or campaign id.
	 * @return object|null
	 */
	function wi_adressen_kampagne( $campaign ) {
		if ( is_object( $campaign ) ) {
			return $campaign;
		}
		$campaign_id = absint( $campaign );
		if ( $campaign_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return null;
		}
		$data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		return ( is_object( $data ) && ! empty( $data ) ) ? $data : null;
	}
}

/* -------------------------------------------------------------------------
 * 1b — the switch
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'wi_adressen_modus_fuer_neue_kampagne' ) ) {
	/**
	 * The mode a newly created campaign is meant to be born with.
	 *
	 * Kept as its own function so the create path (wired in a later step) has exactly one
	 * constant to write into wi_addr_mode. Existing campaigns are never migrated — they keep
	 * answering 'legacy' until somebody switches them over deliberately.
	 *
	 * @return string
	 */
	function wi_adressen_modus_fuer_neue_kampagne() {
		return 'strict';
	}
}

if ( ! function_exists( 'wi_adressen_modus' ) ) {
	/**
	 * Address mode of one campaign: 'legacy' (default) or 'strict'.
	 *
	 * legacy — the façade returns exactly what the plugin returns today, character for
	 *          character. No extra gate, no empty answer.
	 * strict — the façade checks, and is allowed to answer "no address, because …".
	 *
	 * The global kill switch is applied LAST, so no other filter and no campaign field can
	 * re-enable strict once it has been turned off:
	 *
	 *     add_filter( 'wi_adressen_strict_erlaubt', '__return_false' );
	 *
	 * @param object|int $campaign Campaign row or campaign id.
	 * @return string legacy|strict
	 */
	function wi_adressen_modus( $campaign ) {
		$data        = wi_adressen_kampagne( $campaign );
		$campaign_id = ( $data && ! empty( $data->id ) ) ? (int) $data->id : absint( is_object( $campaign ) ? 0 : $campaign );

		$modus = '';
		if ( $data && isset( $data->wi_addr_mode ) ) {
			$modus = sanitize_key( (string) $data->wi_addr_mode );
		}
		if ( 'strict' !== $modus && 'legacy' !== $modus ) {
			$modus = 'legacy';
		}

		/**
		 * Filter the resolved mode of a single campaign.
		 *
		 * @param string $modus       legacy|strict.
		 * @param int    $campaign_id Campaign id.
		 */
		$modus = (string) apply_filters( 'wi_adressen_modus', $modus, $campaign_id );
		if ( 'strict' !== $modus ) {
			return 'legacy';
		}

		/**
		 * Global off switch for the strict path. Returning false here puts every campaign on
		 * this site back on the legacy behaviour immediately — the one line that has to work
		 * when something goes wrong in production.
		 *
		 * @param bool $erlaubt     Whether strict may run at all.
		 * @param int  $campaign_id Campaign id.
		 */
		if ( ! apply_filters( 'wi_adressen_strict_erlaubt', true, $campaign_id ) ) {
			return 'legacy';
		}

		return 'strict';
	}
}

/* -------------------------------------------------------------------------
 * Result shape
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'wi_adressen_meldung' ) ) {
	/**
	 * Human sentence for a reason key.
	 *
	 * @param string $grund Reason key.
	 * @return string
	 */
	function wi_adressen_meldung( $grund ) {
		switch ( (string) $grund ) {
			case 'ok':
				return '';
			case 'keine_kampagne':
				return __( 'This webinar does not exist on this site.', 'webinar-ignition' );
			case 'keine_seite':
				return __( 'No page is linked for this step.', 'webinar-ignition' );
			case 'entwurf':
				return __( 'The linked page is not published, so a visitor cannot open it.', 'webinar-ignition' );
			case 'nicht_oeffentlich':
				return __( 'The linked page is of a type visitors cannot open; WordPress sends them to the front page instead.', 'webinar-ignition' );
			case 'fremde_kampagne':
				return __( 'The linked page belongs to a different webinar.', 'webinar-ignition' );
			case 'danke_seite':
				return __( 'The linked page is the thank-you page, not a registration page.', 'webinar-ignition' );
			case 'keine_eigene_seite':
				return __( 'No separate page is set for this step. WebinarIgnition shows this step on the webinar page itself.', 'webinar-ignition' );
			case 'kein_aufloeser':
				return __( 'The resolver for this step is not available on this site.', 'webinar-ignition' );
			default:
				return __( 'No address could be resolved for this step.', 'webinar-ignition' );
		}
	}
}

if ( ! function_exists( 'wi_adressen_ergebnis' ) ) {
	/**
	 * Build the return value every façade function hands back.
	 *
	 * @param array $args Overrides.
	 * @return array
	 */
	function wi_adressen_ergebnis( $args = array() ) {
		$out = array(
			// The address, or '' when there honestly is none.
			'url'        => '',
			// True only when 'url' is a real, usable address.
			'ok'         => false,
			// Stable machine key — see wi_adressen_meldung() for the list.
			'grund'      => 'kein_ergebnis',
			// English sentence for the same key; translated through Loco.
			'meldung'    => '',
			// Which step this is.
			'stufe'      => '',
			// Page id behind the address when one is known.
			'seite'      => 0,
			// Which resolver produced it — so a reader never has to guess.
			'quelle'     => '',
			// legacy|strict.
			'modus'      => 'legacy',
			// Hint: the page carries practically no content of its own. Never a verdict — see
			// wi_adressen_seite_ist_leer().
			'leer'       => false,
			// The address is the site front page. Allowed: a front page may legitimately be the
			// registration page. Only meaningful together with 'seite' — a front page WITH a page
			// id was chosen, a front page WITHOUT one is what an empty resolver decays into.
			'startseite' => false,
			// True where an empty result is the normal, healthy state (ended step without its own
			// page — WebinarIgnition renders that state on the webinar page).
			'leer_ok'    => false,
		);
		$out = array_merge( $out, (array) $args );
		if ( '' === $out['meldung'] ) {
			$out['meldung'] = wi_adressen_meldung( $out['grund'] );
		}
		return $out;
	}
}

/* -------------------------------------------------------------------------
 * Gates — all borrowed, none invented
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'wi_adressen_seite_gehoert_fremd' ) ) {
	/**
	 * True when a page is claimed by a DIFFERENT campaign.
	 *
	 * Same ownership pattern as #A1428 in wi_get_default_registration_page_id_for_campaign():
	 * ownership is post meta only. A page id on its own is not ownership — imported campaigns
	 * carry funnel slots still pointing at the source campaign's pages.
	 *
	 * @param int $page_id     Page id.
	 * @param int $campaign_id Campaign id.
	 * @return bool
	 */
	function wi_adressen_seite_gehoert_fremd( $page_id, $campaign_id ) {
		$page_id     = absint( $page_id );
		$campaign_id = absint( $campaign_id );
		if ( $page_id < 1 || $campaign_id < 1 ) {
			return false;
		}
		$owner = (int) get_post_meta( $page_id, 'webinarignitionx_webinar_id', true );
		if ( $owner <= 0 ) {
			$owner = (int) get_post_meta( $page_id, 'webinarignitionx_meta_box_select', true );
		}
		return ( $owner > 0 && $owner !== $campaign_id );
	}
}

if ( ! function_exists( 'wi_adressen_seite_pruefen' ) ) {
	/**
	 * Judge one candidate page and say WHY it is or is not usable.
	 *
	 * Returns a reason key, never a URL — the caller decides what to do with it.
	 *
	 * @param int    $page_id     Candidate page id.
	 * @param int    $campaign_id Campaign id.
	 * @param string $rolle       Expected role: 'registration' to reject a thank-you page, '' to skip.
	 * @return string ok|keine_seite|entwurf|nicht_oeffentlich|fremde_kampagne|danke_seite
	 */
	function wi_adressen_seite_pruefen( $page_id, $campaign_id, $rolle = '' ) {
		$page_id = absint( $page_id );
		if ( $page_id < 1 || ! get_post( $page_id ) instanceof WP_Post ) {
			return 'keine_seite';
		}
		if ( in_array( (string) get_post_status( $page_id ), array( 'draft', 'pending', 'trash', 'auto-draft', 'private', 'future' ), true ) ) {
			return 'entwurf';
		}
		// A published post of a non-public type passes the status test and still canonical-redirects
		// guests to the front page (#A1420). wi_room_base_url_for_page_id() is the one resolver that
		// really returns empty here, so it decides — not a permalink comparison.
		if ( ! function_exists( 'wi_room_base_url_for_page_id' ) ) {
			return 'ok';
		}
		if ( '' === wi_room_base_url_for_page_id( $page_id ) ) {
			return 'nicht_oeffentlich';
		}
		if ( wi_adressen_seite_gehoert_fremd( $page_id, $campaign_id ) ) {
			return 'fremde_kampagne';
		}
		if ( 'registration' === $rolle && function_exists( 'wi_page_role' ) && 'thankyou' === wi_page_role( $page_id ) ) {
			return 'danke_seite';
		}
		return 'ok';
	}
}

if ( ! function_exists( 'wi_adressen_leer_schwelle' ) ) {
	/**
	 * Character threshold below which a page counts as carrying practically no own content.
	 *
	 * 60 is not a guess. Measured 2026-08-04 over the 200 resolvable campaigns on the staging
	 * site, and confirmed on a second run the same day: visible text per resolved registration
	 * page (block comments, shortcodes and tags removed) runs 0 (17×), 6, 17, 18, 19, 21, 21, 21,
	 * 25, 26, 29, 34, 41 — and then jumps to 81. Nothing at all sits between 41 and 81, so the line
	 * is placed inside that measured gap rather than on the edge of it.
	 *
	 * The threshold is sound; what it is USED for is the trap — see wi_adressen_seite_ist_leer().
	 *
	 * @return int
	 */
	function wi_adressen_leer_schwelle() {
		return (int) apply_filters( 'wi_adressen_leer_schwelle', 60 );
	}
}

if ( ! function_exists( 'wi_adressen_seite_ist_leer' ) ) {
	/**
	 * True when a page carries practically no content of its own.
	 *
	 * Two conditions, both required:
	 *   1. Less than wi_adressen_leer_schwelle() characters of visible text once block
	 *      comments, shortcodes and HTML tags are removed.
	 *   2. No WebinarIgnition marker at all — no WI shortcode, no WI block, no WI page
	 *      template, no _wi_primary_surface lock.
	 *
	 * Condition 2 is what keeps most healthy pages out. Re-measured on staging 2026-08-04 (203
	 * campaigns, 200 of them resolvable): 17 resolve to a page whose visible text is exactly 0
	 * because the whole page IS a WI shortcode or block — 8, 12, 66, 108, 127, 134, 145, 146, 148,
	 * 149, 150, 151, 153, 154, 156, 159, 161. A length rule alone would flag all 17. With condition 2
	 * exactly ONE of them is still flagged: campaign 108.
	 *
	 * (This block previously claimed 19 such pages and "none of them is flagged". Both were wrong.)
	 *
	 * -----------------------------------------------------------------------------------------
	 * NEVER TURN THIS FLAG INTO A HOST WARNING.
	 *
	 * It is a hint about the PAGE. About the FUNNEL it is wrong in about a third of cases. Measured
	 * on staging 2026-08-04 — every flagged campaign fetched as an anonymous visitor, opt-in markers
	 * counted in the delivered HTML (optinBTN / wi-optin-form), against a page known to have a form
	 * and a page known to have none:
	 *
	 *   flagged, yet the registration form IS there : 9, 108, 113           (3 of 9 — false alarm)
	 *   flagged, and there really is no form        : 4, 5, 6, 18, 157, 158 (6 of 9)
	 *   not flagged, and there is no form either    : 145, 146, 153         (missed)
	 *
	 * The reason is structural, not a tuning problem: the opt-in form does not have to come from the
	 * page's own content at all — it can come from the WI template or from the funnel. So the length
	 * of a page says nothing about whether a visitor sees a form. Moving the threshold cannot repair
	 * that: campaign 108 has zero visible characters AND a working form.
	 *
	 * A caller may use this to say "this page carries nothing of its own, maybe build a fresh
	 * webinar". A caller must never withhold an address because of it, and must never tell a host
	 * his registration is broken on this basis — one host in three would be told his working webinar
	 * is broken. Whoever needs that verdict has to measure the delivered page, not guess from its
	 * length. This façade only reports the flag; it never acts on it.
	 * -----------------------------------------------------------------------------------------
	 *
	 * @param int $page_id Page id.
	 * @return bool
	 */
	function wi_adressen_seite_ist_leer( $page_id ) {
		$page_id = absint( $page_id );
		if ( $page_id < 1 || ! get_post( $page_id ) instanceof WP_Post ) {
			return false;
		}

		$content = (string) get_post_field( 'post_content', $page_id, 'raw' );

		if ( preg_match( '/\[\s*(wi_webinar_block|webinarignition|wi_grid)/i', $content ) ) {
			return false;
		}
		if ( false !== stripos( $content, 'wp:webinarignition' ) ) {
			return false;
		}
		$template = (string) get_post_meta( $page_id, '_wp_page_template', true );
		if ( '' !== $template && false !== stripos( $template, 'webinar' ) ) {
			return false;
		}
		if ( '' !== (string) get_post_meta( $page_id, '_wi_primary_surface', true ) ) {
			return false;
		}

		$text = preg_replace( '/<!--.*?-->/s', ' ', $content );
		$text = strip_shortcodes( (string) $text );
		$text = wp_strip_all_tags( (string) $text );
		$text = trim( (string) preg_replace( '/\s+/u', ' ', (string) $text ) );
		$len  = function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );

		return ( $len < wi_adressen_leer_schwelle() );
	}
}

if ( ! function_exists( 'wi_adressen_ist_startseite' ) ) {
	/**
	 * True when a URL points at the site front page.
	 *
	 * A front page IS allowed to be the registration page — campaign 161 on staging is exactly
	 * that case and must not be reported as broken. The flag alone is therefore never a fault;
	 * it only becomes one when no page id was resolved, i.e. when the front page is what an
	 * empty resolver decayed into (campaigns 162, 163, 164).
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	function wi_adressen_ist_startseite( $url ) {
		$url = (string) $url;
		if ( '' === $url ) {
			return false;
		}
		return ( untrailingslashit( (string) strtok( $url, '?' ) ) === untrailingslashit( home_url( '/' ) ) );
	}
}

/* -------------------------------------------------------------------------
 * The six steps
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'wi_adresse_anmeldung' ) ) {
	/**
	 * Step 1 — registration.
	 *
	 * legacy: WebinarignitionManager::webinarignition_get_permalink( $data, 'registration' ).
	 *         Note 'registration' — 'reg' is NOT a valid page type anywhere in this plugin and
	 *         drops into a legacy branch that hands back a formless orphan page.
	 * strict: default registration page → the host's explicit shortcode picks → the campaign's
	 *         own post, each one gated, and an honest empty answer when none survives.
	 *
	 * @param object|int $campaign Campaign row or campaign id.
	 * @return array See wi_adressen_ergebnis().
	 */
	function wi_adresse_anmeldung( $campaign ) {
		$data = wi_adressen_kampagne( $campaign );
		if ( ! $data ) {
			return wi_adressen_ergebnis( array( 'stufe' => 'anmeldung', 'grund' => 'keine_kampagne' ) );
		}
		$campaign_id = ! empty( $data->id ) ? (int) $data->id : 0;
		$modus       = wi_adressen_modus( $data );

		if ( 'legacy' === $modus ) {
			$url = class_exists( 'WebinarignitionManager' )
				? (string) WebinarignitionManager::webinarignition_get_permalink( $data, 'registration' )
				: '';
			return wi_adressen_ergebnis(
				array(
					'url'        => $url,
					'ok'         => ( '' !== $url ),
					'grund'      => ( '' !== $url ) ? 'ok' : 'keine_seite',
					'stufe'      => 'anmeldung',
					'quelle'     => "webinarignition_get_permalink( \$data, 'registration' )",
					'modus'      => $modus,
					'startseite' => wi_adressen_ist_startseite( $url ),
				)
			);
		}

		$kandidaten = array();
		if ( $campaign_id > 0 && function_exists( 'wi_get_default_registration_page_id_for_campaign' ) ) {
			$kandidaten[] = array( (int) wi_get_default_registration_page_id_for_campaign( $campaign_id ), 'wi_get_default_registration_page_id_for_campaign()' );
		}
		if ( ! empty( $data->custom_registration_page ) ) {
			foreach ( (array) $data->custom_registration_page as $wi_addr_pick ) {
				$kandidaten[] = array( (int) $wi_addr_pick, 'custom_registration_page' );
			}
		}
		$letzter_grund = 'keine_seite';
		$geprueft      = 0;

		$wi_addr_pruefe = static function ( $page_id, $quelle ) use ( $campaign_id, $modus, &$letzter_grund, &$geprueft ) {
			$page_id = (int) $page_id;
			if ( $page_id < 1 ) {
				return null;
			}
			++$geprueft;
			$grund = wi_adressen_seite_pruefen( $page_id, $campaign_id, 'registration' );
			if ( 'ok' !== $grund ) {
				$letzter_grund = $grund;
				return null;
			}
			$url = (string) wi_room_base_url_for_page_id( $page_id );
			return wi_adressen_ergebnis(
				array(
					'url'        => $url,
					'ok'         => true,
					'grund'      => 'ok',
					'stufe'      => 'anmeldung',
					'seite'      => $page_id,
					'quelle'     => $quelle,
					'modus'      => $modus,
					'leer'       => wi_adressen_seite_ist_leer( $page_id ),
					'startseite' => wi_adressen_ist_startseite( $url ),
				)
			);
		};

		foreach ( $kandidaten as $wi_addr_kandidat ) {
			$ergebnis = $wi_addr_pruefe( $wi_addr_kandidat[0], $wi_addr_kandidat[1] );
			if ( null !== $ergebnis ) {
				return $ergebnis;
			}
		}

		// Last candidate: the campaign's own post. Classic (HC) campaigns have no separate
		// registration page at all — WebinarIgnition renders the opt-in on the campaign page
		// itself, so dropping this would report "no page" for a set of working campaigns.
		//
		// Resolved HERE, only after the candidates above have failed — deliberately not while the
		// list is built. webinarignition_get_webinar_post_id() is an uncached query, so building it
		// up front cost one query on EVERY registration address: measured warm on staging
		// 2026-08-04, 50 calls = 50 queries, while the plugin's own registration link cost 5 for the
		// same 50 campaigns. At 600 seats that is ~600 extra queries for a candidate that is almost
		// never the one used. Same candidate order, same result — only paid for when needed.
		if ( $campaign_id > 0 && class_exists( 'WebinarignitionManager' ) ) {
			$ergebnis = $wi_addr_pruefe( WebinarignitionManager::webinarignition_get_webinar_post_id( $campaign_id ), 'webinarignition_get_webinar_post_id()' );
			if ( null !== $ergebnis ) {
				return $ergebnis;
			}
		}

		return wi_adressen_ergebnis(
			array(
				'stufe'  => 'anmeldung',
				'grund'  => $letzter_grund,
				'quelle' => 'checked candidates: ' . $geprueft,
				'modus'  => $modus,
			)
		);
	}
}

if ( ! function_exists( 'wi_adresse_danke' ) ) {
	/**
	 * Step 2 — thank-you.
	 *
	 * legacy: wi_url_thankyou_base_for_auto_register() — the canonical thank-you base builder
	 *         every caller already uses.
	 * strict: wi_resolve_campaign_thankyou_page_id(), gated; an external thank-you URL set by
	 *         the host still wins, because that is a deliberate pick, not a resolver accident.
	 *         The ADDRESS itself comes from the same canonical builder as legacy, so it carries
	 *         the same state marker (?confirmed / ?thankyou). Strict decides whether there is an
	 *         address and why not; it does not build one of its own.
	 *
	 * @param object|int $campaign Campaign row or campaign id.
	 * @return array See wi_adressen_ergebnis().
	 */
	function wi_adresse_danke( $campaign ) {
		$data = wi_adressen_kampagne( $campaign );
		if ( ! $data ) {
			return wi_adressen_ergebnis( array( 'stufe' => 'danke', 'grund' => 'keine_kampagne' ) );
		}
		$campaign_id = ! empty( $data->id ) ? (int) $data->id : 0;
		$modus       = wi_adressen_modus( $data );

		if ( 'legacy' === $modus ) {
			$url = function_exists( 'wi_url_thankyou_base_for_auto_register' )
				? (string) wi_url_thankyou_base_for_auto_register( $data )
				: '';
			return wi_adressen_ergebnis(
				array(
					'url'        => $url,
					'ok'         => ( '' !== $url ),
					'grund'      => ( '' !== $url ) ? 'ok' : 'keine_seite',
					'stufe'      => 'danke',
					'quelle'     => 'wi_url_thankyou_base_for_auto_register()',
					'modus'      => $modus,
					'startseite' => wi_adressen_ist_startseite( $url ),
				)
			);
		}

		if ( isset( $data->custom_ty_url_state ) && 'show' === (string) $data->custom_ty_url_state && ! empty( $data->custom_ty_url ) ) {
			$url = esc_url_raw( (string) $data->custom_ty_url );
			return wi_adressen_ergebnis(
				array(
					'url'    => $url,
					'ok'     => ( '' !== $url ),
					'grund'  => ( '' !== $url ) ? 'ok' : 'keine_seite',
					'stufe'  => 'danke',
					'quelle' => 'custom_ty_url (external thank-you page set by the host)',
					'modus'  => $modus,
				)
			);
		}

		$page_id = function_exists( 'wi_resolve_campaign_thankyou_page_id' )
			? (int) wi_resolve_campaign_thankyou_page_id( $data )
			: 0;
		if ( $page_id < 1 ) {
			return wi_adressen_ergebnis(
				array(
					'stufe'  => 'danke',
					'grund'  => 'keine_seite',
					'quelle' => 'wi_resolve_campaign_thankyou_page_id()',
					'modus'  => $modus,
				)
			);
		}
		$grund = wi_adressen_seite_pruefen( $page_id, $campaign_id );
		if ( 'ok' !== $grund ) {
			return wi_adressen_ergebnis(
				array(
					'stufe'  => 'danke',
					'grund'  => $grund,
					'seite'  => $page_id,
					'quelle' => 'wi_resolve_campaign_thankyou_page_id()',
					'modus'  => $modus,
				)
			);
		}
		// The address has to carry the SAME state marker the rest of the plugin puts on it —
		// ?confirmed on Gutenberg, ?thankyou on classic. Without it the very same URL renders the
		// REGISTRATION form again, so somebody who just signed up is thrown back to the form.
		// Measured 2026-08-04 on campaign 96 with a real lead token: with ?confirmed the page has
		// optinBTN=0 / webinarContent=2 (the room), without it optinBTN=1 / webinarContent=0 (the
		// opt-in form). On campaign 92 the same omission keeps the visitor on the thank-you page and
		// he misses the live entry.
		//
		// The marker is deliberately NOT appended here. Hand-building it a second time is exactly the
		// duplication this file exists to end — wi_url_thankyou_base_for_auto_register() is the one
		// canonical builder (inc/wi-participant-urls.php), and it also carries the paid-webinar code.
		// So strict does what strict is for — it GATES the page and says why when it is unusable —
		// and then asks the canonical builder for the address.
		//
		// Both agree on which page that is: measured over all 203 campaigns on staging 2026-08-04,
		// the page gated above and the page the builder resolves were the same in every case where
		// strict answers ok.
		$url = function_exists( 'wi_url_thankyou_base_for_auto_register' )
			? (string) wi_url_thankyou_base_for_auto_register( $data )
			: '';
		if ( '' === $url ) {
			return wi_adressen_ergebnis(
				array(
					'stufe'  => 'danke',
					'grund'  => 'keine_seite',
					'seite'  => $page_id,
					'quelle' => 'wi_url_thankyou_base_for_auto_register()',
					'modus'  => $modus,
				)
			);
		}
		return wi_adressen_ergebnis(
			array(
				'url'        => $url,
				'ok'         => true,
				'grund'      => 'ok',
				'stufe'      => 'danke',
				'seite'      => $page_id,
				'quelle'     => 'wi_resolve_campaign_thankyou_page_id() gated + wi_url_thankyou_base_for_auto_register()',
				'modus'      => $modus,
				'leer'       => wi_adressen_seite_ist_leer( $page_id ),
				'startseite' => wi_adressen_ist_startseite( $url ),
			)
		);
	}
}

if ( ! function_exists( 'wi_adressen_raum_basis' ) ) {
	/**
	 * Room base URL for the STRICT path — shared by room and replay.
	 *
	 * wi_resolve_webinar_room_base_url() is one of the two resolvers in this plugin that really can
	 * return empty, which is what lets strict answer "no address, because …". legacy must not use it:
	 * legacy has to reproduce the plugin's own answer, front-page decay included, so it goes through
	 * WebinarignitionManager::webinarignition_get_permalink( $data, 'webinar' ) instead — see the
	 * legacy branch in wi_adressen_raum_oder_replay().
	 *
	 * @param object $data Campaign row.
	 * @return string
	 */
	function wi_adressen_raum_basis( $data ) {
		if ( function_exists( 'wi_resolve_webinar_room_base_url' ) ) {
			return (string) wi_resolve_webinar_room_base_url( $data );
		}
		return class_exists( 'WebinarignitionManager' )
			? (string) WebinarignitionManager::webinarignition_get_permalink( $data, 'webinar' )
			: '';
	}
}

if ( ! function_exists( 'wi_adresse_raum' ) ) {
	/**
	 * Step 3 — the live room.
	 *
	 * With a lead token the canonical join builder wi_url_live_join() is used in BOTH modes, exactly
	 * as mail and the thank-you countdown do. Without one:
	 *
	 * legacy: webinarignition_get_permalink( $data, 'webinar' ) — the plugin's answer of today.
	 * strict: wi_resolve_webinar_room_base_url() + wi_build_room_query_args(), allowed to be empty.
	 *
	 * @param object|int $campaign Campaign row or campaign id.
	 * @param string     $lid      Lead token, '' for the bare base URL.
	 * @return array See wi_adressen_ergebnis().
	 */
	function wi_adresse_raum( $campaign, $lid = '' ) {
		return wi_adressen_raum_oder_replay( $campaign, $lid, 'live', 'raum' );
	}
}

if ( ! function_exists( 'wi_adresse_replay' ) ) {
	/**
	 * Step 4 — replay.
	 *
	 * @param object|int $campaign Campaign row or campaign id.
	 * @param string     $lid      Lead token, '' for the bare base URL.
	 * @return array See wi_adressen_ergebnis().
	 */
	function wi_adresse_replay( $campaign, $lid = '' ) {
		return wi_adressen_raum_oder_replay( $campaign, $lid, 'replay', 'replay' );
	}
}

if ( ! function_exists( 'wi_adressen_raum_oder_replay' ) ) {
	/**
	 * Shared body of the room and replay steps — same resolution, different state.
	 *
	 * Both modes live here. See the legacy branch below for why room and replay must not run through
	 * the strict resolver when the kill switch is thrown.
	 *
	 * @param object|int $campaign Campaign row or campaign id.
	 * @param string     $lid      Lead token.
	 * @param string     $state    live|replay.
	 * @param string     $stufe    Step name for the result.
	 * @return array
	 */
	function wi_adressen_raum_oder_replay( $campaign, $lid, $state, $stufe ) {
		$data = wi_adressen_kampagne( $campaign );
		if ( ! $data ) {
			return wi_adressen_ergebnis( array( 'stufe' => $stufe, 'grund' => 'keine_kampagne' ) );
		}
		$campaign_id = ! empty( $data->id ) ? (int) $data->id : 0;
		$modus       = wi_adressen_modus( $data );
		$state       = ( 'replay' === $state ) ? 'replay' : 'live';
		$lid         = (string) $lid;

		if ( '' !== $lid && function_exists( 'wi_url_live_join' ) ) {
			$url = (string) wi_url_live_join( $data, $lid, $state );
			return wi_adressen_ergebnis(
				array(
					'url'        => $url,
					'ok'         => ( '' !== $url ),
					'grund'      => ( '' !== $url ) ? 'ok' : 'keine_seite',
					'stufe'      => $stufe,
					'quelle'     => "wi_url_live_join( \$data, \$lid, '" . $state . "' )",
					'modus'      => $modus,
					'startseite' => wi_adressen_ist_startseite( $url ),
				)
			);
		}

		// legacy has to be the plugin's answer of today, character for character — including the fact
		// that the plugin never says "I do not know" and decays an empty result into the front page.
		// Without this branch both modes ran through the strict code, so the one line that has to work
		// in an emergency (add_filter 'wi_adressen_strict_erlaubt', '__return_false') took back four of
		// the six steps and left room and replay on the new behaviour. Measured 2026-08-04 over all
		// campaigns on staging: room and replay differed from webinarignition_get_permalink( $data,
		// 'webinar' ) in every single one, and with the switch thrown the facade still answered empty
		// for 162/163/164 where the plugin hands out the front page.
		//
		// The lead-token branch above is intentionally shared: with a token, wi_url_live_join() IS what
		// the plugin does today, in both modes. Only the bare base differs.
		//
		// Replay uses the same room base here, exactly as wi_url_live_join() does. custom_replay_page
		// is only ever consulted by the admin preview (wi_replay_admin_dashboard_preview_url()), never
		// by a participant link — so honouring it here would invent behaviour, not preserve it.
		if ( 'legacy' === $modus ) {
			$url = class_exists( 'WebinarignitionManager' )
				? (string) WebinarignitionManager::webinarignition_get_permalink( $data, 'webinar' )
				: '';
			return wi_adressen_ergebnis(
				array(
					'url'        => $url,
					'ok'         => ( '' !== $url ),
					'grund'      => ( '' !== $url ) ? 'ok' : 'keine_seite',
					'stufe'      => $stufe,
					'quelle'     => "webinarignition_get_permalink( \$data, 'webinar' )",
					'modus'      => $modus,
					'startseite' => wi_adressen_ist_startseite( $url ),
				)
			);
		}

		$basis = wi_adressen_raum_basis( $data );
		if ( '' === $basis ) {
			return wi_adressen_ergebnis(
				array(
					'stufe'  => $stufe,
					'grund'  => 'keine_seite',
					'quelle' => 'wi_resolve_webinar_room_base_url()',
					'modus'  => $modus,
				)
			);
		}
		$url = $basis;
		if ( function_exists( 'wi_build_room_query_args' ) ) {
			$url = (string) add_query_arg( wi_build_room_query_args( $campaign_id, $state, $lid ), $basis );
		}
		return wi_adressen_ergebnis(
			array(
				'url'        => $url,
				'ok'         => true,
				'grund'      => 'ok',
				'stufe'      => $stufe,
				'quelle'     => "wi_resolve_webinar_room_base_url() + wi_build_room_query_args( \$id, '" . $state . "' )",
				'modus'      => $modus,
				'startseite' => wi_adressen_ist_startseite( $url ),
			)
		);
	}
}

if ( ! function_exists( 'wi_adresse_beendet' ) ) {
	/**
	 * Step 5 — ended.
	 *
	 * legacy: WebinarignitionManager::webinarignition_get_permalink( $data, 'closed' ).
	 * strict: the linked ended page, gated. No ended page is the NORMAL state — WebinarIgnition
	 *         then renders the ended state on the webinar page itself — so that answer is
	 *         reported with leer_ok = true and must not be shown to a host as a fault.
	 *
	 * @param object|int $campaign Campaign row or campaign id.
	 * @return array See wi_adressen_ergebnis().
	 */
	function wi_adresse_beendet( $campaign ) {
		$data = wi_adressen_kampagne( $campaign );
		if ( ! $data ) {
			return wi_adressen_ergebnis( array( 'stufe' => 'beendet', 'grund' => 'keine_kampagne' ) );
		}
		$campaign_id = ! empty( $data->id ) ? (int) $data->id : 0;
		$modus       = wi_adressen_modus( $data );

		if ( 'legacy' === $modus ) {
			$url = class_exists( 'WebinarignitionManager' )
				? (string) WebinarignitionManager::webinarignition_get_permalink( $data, 'closed' )
				: '';
			return wi_adressen_ergebnis(
				array(
					'url'        => $url,
					'ok'         => ( '' !== $url ),
					'grund'      => ( '' !== $url ) ? 'ok' : 'keine_seite',
					'stufe'      => 'beendet',
					'quelle'     => "webinarignition_get_permalink( \$data, 'closed' )",
					'modus'      => $modus,
					'startseite' => wi_adressen_ist_startseite( $url ),
				)
			);
		}

		$page_id = ! empty( $data->custom_closed_page ) ? (int) $data->custom_closed_page : 0;
		if ( $page_id < 1 ) {
			return wi_adressen_ergebnis(
				array(
					'stufe'   => 'beendet',
					'grund'   => 'keine_eigene_seite',
					'quelle'  => 'custom_closed_page',
					'modus'   => $modus,
					'leer_ok' => true,
				)
			);
		}
		$grund = wi_adressen_seite_pruefen( $page_id, $campaign_id );
		if ( 'ok' !== $grund ) {
			return wi_adressen_ergebnis(
				array(
					'stufe'  => 'beendet',
					'grund'  => $grund,
					'seite'  => $page_id,
					'quelle' => 'custom_closed_page',
					'modus'  => $modus,
				)
			);
		}
		$url = (string) wi_room_base_url_for_page_id( $page_id );
		return wi_adressen_ergebnis(
			array(
				'url'        => $url,
				'ok'         => true,
				'grund'      => 'ok',
				'stufe'      => 'beendet',
				'seite'      => $page_id,
				'quelle'     => 'custom_closed_page',
				'modus'      => $modus,
				'leer'       => wi_adressen_seite_ist_leer( $page_id ),
				'startseite' => wi_adressen_ist_startseite( $url ),
			)
		);
	}
}

if ( ! function_exists( 'wi_adresse_vorschau' ) ) {
	/**
	 * Step 6 — host preview (logged in only).
	 *
	 * Both modes delegate to the existing preview builders. In strict mode the room base is
	 * checked first, so an empty preview link comes back with a reason instead of silently
	 * pointing at the front page.
	 *
	 * @param object|int $campaign Campaign row or campaign id.
	 * @param string     $art      raum|replay.
	 * @return array See wi_adressen_ergebnis().
	 */
	function wi_adresse_vorschau( $campaign, $art = 'raum' ) {
		$data = wi_adressen_kampagne( $campaign );
		if ( ! $data ) {
			return wi_adressen_ergebnis( array( 'stufe' => 'vorschau', 'grund' => 'keine_kampagne' ) );
		}
		$modus = wi_adressen_modus( $data );
		$art   = ( 'replay' === $art ) ? 'replay' : 'raum';

		$fn = ( 'replay' === $art ) ? 'wi_replay_admin_dashboard_preview_url' : 'wi_webinar_admin_dashboard_preview_url';
		if ( ! function_exists( $fn ) ) {
			return wi_adressen_ergebnis(
				array(
					'stufe'  => 'vorschau',
					'grund'  => 'kein_aufloeser',
					'quelle' => $fn . '()',
					'modus'  => $modus,
				)
			);
		}
		$url = (string) call_user_func( $fn, $data );

		if ( 'strict' === $modus && '' === $url ) {
			return wi_adressen_ergebnis(
				array(
					'stufe'  => 'vorschau',
					'grund'  => 'keine_seite',
					'quelle' => $fn . '()',
					'modus'  => $modus,
				)
			);
		}

		return wi_adressen_ergebnis(
			array(
				'url'        => $url,
				'ok'         => ( '' !== $url ),
				'grund'      => ( '' !== $url ) ? 'ok' : 'keine_seite',
				'stufe'      => 'vorschau',
				'quelle'     => $fn . '()',
				'modus'      => $modus,
				'startseite' => wi_adressen_ist_startseite( $url ),
			)
		);
	}
}

if ( ! function_exists( 'wi_adressen_alle' ) ) {
	/**
	 * All six steps of one campaign in one call — the shape host warnings, preview and QA runs
	 * are meant to be fed from.
	 *
	 * @param object|int $campaign Campaign row or campaign id.
	 * @param string     $lid      Lead token for room / replay.
	 * @return array Keyed by step name.
	 */
	function wi_adressen_alle( $campaign, $lid = '' ) {
		return array(
			'anmeldung' => wi_adresse_anmeldung( $campaign ),
			'danke'     => wi_adresse_danke( $campaign ),
			'raum'      => wi_adresse_raum( $campaign, $lid ),
			'replay'    => wi_adresse_replay( $campaign, $lid ),
			'beendet'   => wi_adresse_beendet( $campaign ),
			'vorschau'  => wi_adresse_vorschau( $campaign, 'raum' ),
		);
	}
}
