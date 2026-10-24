<?php
/**
 * WI — the salutation (Herr / Frau) as a value for the CHECKOUT: the mapping, the honest
 * conflict question, and the host's stored answer.
 *
 * WHY THIS FILE IS ALWAYS LOADED and not part of the agent stack:
 * the value is written at DELIVERY time, into the offer URL of a participant's live room
 * (wi_cta_get_placeholder_replacements() in inc/callback.php fills {SALUTATION_CODE}).
 * A participant is an ANONYMOUS request, and the ~2.4 MB agent stack is deliberately NOT
 * loaded for anonymous requests (inc/class-webinarignition.php: should_load_agent_stack() →
 * includes_agent_stack()). The mapping rules are therefore a handful of lines that must be
 * available everywhere — while the PROVIDER knowledge (which vendor documents a `salutation`
 * parameter at all) stays where it belongs: the provider table in
 * inc/wi-agent-checkout-links.php.
 *
 * WHAT IS DOCUMENTED, AND BY WHOM (checked 2026-09-30, live vendor pages):
 *   Digistore24 — "Pre-fill order form with GET parameters":
 *     DE: salutation=ANREDE  "Anrede (Herr, Frau), falls abgefragt"
 *     EN: salutation=SALUTATION  "Salutation (Mr, Ms), if applicable"
 *     https://help.digistore24.com/hc/en-us/articles/23640618463633-Pre-fill-order-form-with-GET-parameters
 *   The vendor names exactly TWO salutations per order-form language — a male and a female
 *   one. There is no documented third value ("Divers", "Sonstiges", …) and no documented
 *   value for a French or Spanish order form. That is the whole truth this file maps onto:
 *   everything else is NOT invented, it is asked (see wi_checkout_salutation_resolve()).
 *
 * AND WHAT THE LIVE ORDER FORM ACTUALLY ACCEPTS (measured 2026-09-30, product 371524, the one
 * form found whose address block really shows the field; proof and screenshots in
 * plans/abnahme-beweise/2026-09-30-anrede-prefill/):
 *     Frau · frau · F · Mrs · MRS  → the field switches to "Ms."
 *     Ms · Ms. · Miss · male · female · 1 · 2 · 3  → the field does NOT move (stays "Mr.")
 *     N (and the form's own codes M / F / N)        → "No title" / "Mr." / "Ms."
 *   Two consequences that belong here rather than in a comment about the vendor page:
 *     · The ENGLISH article's word for a woman (`Ms`) is the one spelling the vendor's own form
 *       ignores — while the GERMAN word `Frau` works on an English order form too. That is why
 *       the value table below sends neither word but the form's OWN option values `M` / `F`
 *       (Tobias decided 2026-09-30): same in every language, nothing to translate in between.
 *     · A form can be configured WITHOUT the Anrede field ("addr_salutation_mode":"never_shown"
 *       — the default order form of this plugin's own example product is). Then no value can
 *       arrive, however right it is. The field has to exist; that is what "falls abgefragt"
 *       means, and it is why a prefill counts only once a screenshot shows the filled field
 *       (see the knowledge entry checkout-prefill-proof, and the preview frame in
 *       inc/wi-cta-link-checks.php that now puts this value into its test address).
 *
 *   Digistore24's `title` (the buyer's academic title, "Prof.") is NOT mapped anywhere:
 *   with WebinarIgnition {TITLE} is the WEBINAR title, and the free-text registration field
 *   stores "Herr Dr." in ONE box — there is no person-title field. The title therefore never
 *   travels on its own; it is one of the honest questions the host answers below.
 *
 * Nothing here is guessed. Empty stays empty, an unknown word is a QUESTION for the host,
 * and a word the vendor does not document is never sent.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option key: the host's answer per campaign (campaign id => 'male' | 'female' | 'none'). */
if ( ! defined( 'WI_CHECKOUT_SALUTATION_OPTION' ) ) {
	define( 'WI_CHECKOUT_SALUTATION_OPTION', 'wi_cta_salutation_answers' );
}

/** How many campaigns the answer list keeps (oldest fall out — a list, not a log). */
if ( ! defined( 'WI_CHECKOUT_SALUTATION_MAX' ) ) {
	define( 'WI_CHECKOUT_SALUTATION_MAX', 200 );
}

if ( ! function_exists( 'wi_checkout_salutation_value_table' ) ) {
	/**
	 * The value that goes into the checkout for ONE host answer, per order-form LANGUAGE.
	 *
	 * NOT the vendor's words — the vendor's own OPTION VALUES (Tobias decided 2026-09-30).
	 * Measured on a live Digistore24 order form that really shows the field (product 371524,
	 * proof: plans/abnahme-beweise/2026-09-30-anrede-prefill/):
	 *
	 *     F · Frau · frau · Mrs · MRS   → the field switches to "Ms."
	 *     M · N (and the words Mr · Herr) → the field stays at its default "Mr." / "No title"
	 *     Ms · Ms. · Miss · male · female → the field does NOT move at all
	 *
	 * So `Ms` — the word the vendor's ENGLISH article names and the one this plugin used to send
	 * on an English campaign — is the single spelling the vendor's own form ignores: the buyer's
	 * Title stayed at "Mr." while the address looked perfect. The form's OWN values `M` and `F`
	 * are the same in every language and are what the form compares against, so they are what
	 * WI sends now: a German campaign and an English campaign get the same two codes, and no
	 * translation stands between the host's answer and the field.
	 *
	 * WHY THE LANGUAGE IS STILL THE KEY: the vendor documents a salutation parameter only for
	 * its German and English order forms ("Anrede (Herr, Frau), falls abgefragt"). A language the
	 * vendor does not document keeps answering '' below — the codes do not widen that.
	 * (Not yet measured: whether a French or Spanish order form of the vendor would accept the
	 * same codes. Until it is measured, nothing is sent for those languages.)
	 *
	 * The male case is indistinguishable from the form's default (M is preselected), so `F` is
	 * the measured one; `M` is the form's own option value and is read from its own list.
	 *
	 * @return array<string,array{male:string,female:string}>
	 */
	function wi_checkout_salutation_value_table() {
		return array(
			'de' => array(
				'male'   => 'M',
				'female' => 'F',
			),
			'en' => array(
				'male'   => 'M',
				'female' => 'F',
			),
		);
	}
}

if ( ! function_exists( 'wi_checkout_salutation_language_key' ) ) {
	/**
	 * The ISO-639-1 key of a campaign's language ('de_DE' → 'de'). '' when there is none.
	 *
	 * @param string $language Campaign language as stored (webinar_lang).
	 * @return string
	 */
	function wi_checkout_salutation_language_key( $language ) {
		$raw = strtolower( trim( (string) $language ) );
		if ( '' === $raw ) {
			return '';
		}
		$raw = str_replace( '-', '_', $raw );
		if ( ! preg_match( '/^([a-z]{2})(?:_|$)/', $raw, $m ) ) {
			return '';
		}
		return $m[1];
	}
}

if ( ! function_exists( 'wi_checkout_salutation_parse' ) ) {
	/**
	 * Read ONE freely typed salutation. Recognises the male and the female word (German and
	 * English, with or without the trailing dot) and reports an academic title separately —
	 * it is never swallowed silently, because the checkout cannot carry it.
	 *
	 * @param string $raw The stored value of the registration form's salutation field.
	 * @return array{gender:string,title:bool,ambiguous:bool,tokens:string[]}
	 */
	function wi_checkout_salutation_parse( $raw ) {
		$raw = trim( (string) $raw );
		$out = array(
			'gender'    => '',
			'title'     => false,
			'ambiguous' => false,
			'tokens'    => array(),
		);
		if ( '' === $raw ) {
			return $out;
		}

		// ONE box, possibly several words ("Herr Dr."), possibly with punctuation.
		$normalized = function_exists( 'mb_strtolower' ) ? mb_strtolower( $raw ) : strtolower( $raw );
		$tokens     = preg_split( '/[\s,;\/|\.]+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $tokens ) ) {
			$tokens = array();
		}

		$male   = array( 'herr', 'herrn', 'hr', 'mr', 'mister', 'sir' );
		$female = array( 'frau', 'fr', 'ms', 'mrs', 'miss', 'madam' );
		$titles = array( 'dr', 'prof', 'professor', 'dipl', 'ing', 'mag', 'med', 'phd', 'rer', 'nat' );

		foreach ( $tokens as $token ) {
			$token = trim( (string) $token );
			if ( '' === $token ) {
				continue;
			}
			$out['tokens'][] = $token;
			if ( in_array( $token, $titles, true ) ) {
				$out['title'] = true;
				continue;
			}
			if ( in_array( $token, $male, true ) ) {
				$out['gender'] = ( '' === $out['gender'] || 'male' === $out['gender'] ) ? 'male' : 'both';
				continue;
			}
			if ( in_array( $token, $female, true ) ) {
				$out['gender'] = ( '' === $out['gender'] || 'female' === $out['gender'] ) ? 'female' : 'both';
				continue;
			}
		}

		if ( 'both' === $out['gender'] ) {
			$out['gender']    = '';
			$out['ambiguous'] = true;
		}

		return $out;
	}
}

if ( ! function_exists( 'wi_checkout_salutation_choice_value' ) ) {
	/**
	 * What ONE host answer means, per order-form language. '' whenever nothing may go out —
	 * an answer of 'none', a language the vendor does not document, or an unknown answer.
	 *
	 * @param string $choice   'male' | 'female' | 'none' | ''.
	 * @param string $language Campaign language as stored.
	 * @return string
	 */
	function wi_checkout_salutation_choice_value( $choice, $language ) {
		$choice = strtolower( trim( (string) $choice ) );
		if ( 'male' !== $choice && 'female' !== $choice ) {
			return '';
		}
		$table = wi_checkout_salutation_value_table();
		$key   = wi_checkout_salutation_language_key( $language );
		if ( '' === $key || empty( $table[ $key ][ $choice ] ) ) {
			return '';
		}
		return (string) $table[ $key ][ $choice ];
	}
}

if ( ! function_exists( 'wi_checkout_salutation_value' ) ) {
	/**
	 * THE delivery-side answer: the value that may stand in the checkout for this one raw
	 * registration value — or '' when nothing may go out.
	 *
	 * Order of truth, and nothing else:
	 *  1. The vendor must document the value for this language's order form. Otherwise ''.
	 *  2. A clear "Herr"/"Mr" or "Frau"/"Ms" (without a title) is mapped directly — onto the
	 *     checkout's own value for that gender (see the value table: `M` / `F`).
	 *  3. Anything else (a title in the box, an unknown word, a contradictory pair) sends
	 *     NOTHING — unless the host has answered for this campaign, and then exactly that
	 *     answer ('none' = nothing).
	 *
	 * This is the fast form used on EVERY participant request; the question for the host is
	 * built by wi_checkout_salutation_resolve(), which is only ever called from the console.
	 *
	 * @param string $raw      Raw salutation from the registration.
	 * @param string $language Campaign language as stored.
	 * @param string $choice   The host's stored answer for this campaign (optional).
	 * @return string
	 */
	function wi_checkout_salutation_value( $raw, $language, $choice = '' ) {
		$raw   = trim( (string) $raw );
		$table = wi_checkout_salutation_value_table();
		$key   = wi_checkout_salutation_language_key( $language );
		if ( '' === $raw || '' === $key || empty( $table[ $key ] ) ) {
			return '';
		}

		$parsed = wi_checkout_salutation_parse( $raw );
		if ( '' !== $parsed['gender'] && ! $parsed['title'] ) {
			return (string) $table[ $key ][ $parsed['gender'] ];
		}

		// Not settleable by itself — only the host's answer may decide, and only where it
		// names a gender.
		return wi_checkout_salutation_choice_value( $choice, $language );
	}
}

if ( ! function_exists( 'wi_checkout_salutation_resolve' ) ) {
	/**
	 * The full, honest picture for ONE raw value — for the console, which shows it to the
	 * host. Same rules as wi_checkout_salutation_value(); this form additionally names WHY,
	 * asks the question when the host has to decide, and lists his choices.
	 *
	 * @param string $raw      Raw salutation from the registration (or an example value).
	 * @param string $language Campaign language as stored.
	 * @param string $choice   The host's stored answer for this campaign (optional).
	 * @return array{
	 *   state:string, reason:string, value:string, gender:string, title:bool,
	 *   raw:string, language:string, choice:string, question:string,
	 *   choices:array<string,string>
	 * }
	 */
	function wi_checkout_salutation_resolve( $raw, $language, $choice = '' ) {
		$raw     = trim( (string) $raw );
		$choice  = strtolower( trim( (string) $choice ) );
		$choices = array(
			'male'   => __( 'Herr / Mr', 'webinar-ignition' ),
			'female' => __( 'Frau / Ms', 'webinar-ignition' ),
			'none'   => __( 'Nothing — leave the field to the buyer', 'webinar-ignition' ),
		);
		$out     = array(
			'state'    => 'empty',
			'reason'   => 'empty',
			'value'    => '',
			'gender'   => '',
			'title'    => false,
			'raw'      => $raw,
			'language' => '',
			'choice'   => $choice,
			'question' => '',
			'choices'  => array(),
		);

		$table = wi_checkout_salutation_value_table();
		$key   = wi_checkout_salutation_language_key( $language );
		$out['language'] = $key;

		if ( '' === $raw ) {
			return $out;
		}
		if ( '' === $key || empty( $table[ $key ] ) ) {
			$out['state'] = 'unsupported_language';
			$out['reason'] = 'language';
			return $out;
		}

		$parsed              = wi_checkout_salutation_parse( $raw );
		$out['gender']       = $parsed['gender'];
		$out['title']        = $parsed['title'];
		$out['value']        = wi_checkout_salutation_value( $raw, $language, $choice );

		// Clear and complete: the plain salutation, no title in the same box.
		if ( '' !== $parsed['gender'] && ! $parsed['title'] ) {
			$out['state'] = 'mapped';
			$out['reason'] = 'clear';
			return $out;
		}

		// The host still has to decide — and until he does, nothing is sent.
		$out['reason']  = $parsed['title'] ? 'title' : ( $parsed['ambiguous'] ? 'ambiguous' : 'unknown' );
		$out['choices'] = $choices;
		$out['state']   = ( '' !== $out['value'] || 'none' === $choice ) ? 'answered' : 'question';
		$out['question'] = wi_checkout_salutation_question( $raw, $out['reason'] );

		return $out;
	}
}

if ( ! function_exists( 'wi_checkout_salutation_question' ) ) {
	/**
	 * The question the host answers — with HIS value in it, so he sees what it is about.
	 * Never a silent guess, never a silent omission: this is what the console shows.
	 *
	 * @param string $raw    The value as it stands in the registration / test data.
	 * @param string $reason 'title' | 'ambiguous' | 'unknown'.
	 * @return string
	 */
	function wi_checkout_salutation_question( $raw, $reason = 'unknown' ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			$raw = __( '(empty)', 'webinar-ignition' );
		}
		switch ( (string) $reason ) {
			case 'title':
				/* translators: %s: the value the host's form carries, e.g. "Herr Dr.". */
				return sprintf(
					__( 'Your form lets the salutation be typed freely — this entry is "%s". The checkout knows only the plain salutation (Herr/Mr or Frau/Ms) and takes an academic title in a separate field that WebinarIgnition does not have. What should stand in the checkout from now on?', 'webinar-ignition' ),
					$raw
				);
			case 'ambiguous':
				/* translators: %s: the value the host's form carries. */
				return sprintf(
					__( 'Your form lets the salutation be typed freely — this entry is "%s" and names more than one salutation. The checkout accepts exactly one. What should stand in the checkout from now on?', 'webinar-ignition' ),
					$raw
				);
			default:
				/* translators: %s: the value the host's form carries. */
				return sprintf(
					__( 'Your form lets the salutation be typed freely — this entry is "%s". The checkout knows only Herr/Mr and Frau/Ms, so this entry cannot be translated by itself. What should stand in the checkout from now on?', 'webinar-ignition' ),
					$raw
				);
		}
	}
}

if ( ! function_exists( 'wi_checkout_salutation_answers' ) ) {
	/**
	 * Every stored host answer, campaign id => 'male' | 'female' | 'none'.
	 *
	 * Read once per request (cached in $GLOBALS): the delivery path asks on every CTA render,
	 * and the answer cannot change inside one request — wi_checkout_salutation_choice_set()
	 * refreshes the same cache, so a write is visible immediately afterwards.
	 *
	 * @return array<int,string>
	 */
	function wi_checkout_salutation_answers() {
		$cached = isset( $GLOBALS['wi_checkout_salutation_answers_cache'] ) ? $GLOBALS['wi_checkout_salutation_answers_cache'] : null;
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$stored = function_exists( 'get_option' ) ? get_option( WI_CHECKOUT_SALUTATION_OPTION, array() ) : array();
		$out    = array();
		if ( is_array( $stored ) ) {
			foreach ( $stored as $campaign_id => $choice ) {
				$choice = strtolower( trim( (string) $choice ) );
				if ( in_array( $choice, array( 'male', 'female', 'none' ), true ) ) {
					$out[ (int) $campaign_id ] = $choice;
				}
			}
		}
		$GLOBALS['wi_checkout_salutation_answers_cache'] = $out;
		return $out;
	}
}

if ( ! function_exists( 'wi_checkout_salutation_choice_get' ) ) {
	/**
	 * The host's answer for ONE campaign — '' when he has not answered yet.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return string 'male' | 'female' | 'none' | ''.
	 */
	function wi_checkout_salutation_choice_get( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id < 1 ) {
			return '';
		}
		$answers = wi_checkout_salutation_answers();
		return isset( $answers[ $campaign_id ] ) ? (string) $answers[ $campaign_id ] : '';
	}
}

if ( ! function_exists( 'wi_checkout_salutation_choice_set' ) ) {
	/**
	 * Store the host's answer for one campaign. 'none' is a real answer and is kept; an empty
	 * answer REMOVES it (the host may take his decision back and be asked again).
	 *
	 * A plugin option and not a field on the campaign object: several campaign save paths
	 * rewrite that object, and a decision the host made must not disappear with the next save.
	 *
	 * @param int    $campaign_id Campaign id.
	 * @param string $choice      'male' | 'female' | 'none' | ''.
	 * @return string The stored answer ('' when cleared or unusable).
	 */
	function wi_checkout_salutation_choice_set( $campaign_id, $choice ) {
		$campaign_id = (int) $campaign_id;
		$choice      = strtolower( trim( (string) $choice ) );
		if ( $campaign_id < 1 || ! in_array( $choice, array( 'male', 'female', 'none', '' ), true ) ) {
			return '';
		}

		$answers = wi_checkout_salutation_answers();
		if ( '' === $choice ) {
			unset( $answers[ $campaign_id ] );
		} else {
			$answers[ $campaign_id ] = $choice;
		}
		// Keep the list bounded, newest last (same shape as the link-check list).
		if ( count( $answers ) > WI_CHECKOUT_SALUTATION_MAX ) {
			$answers = array_slice( $answers, -1 * WI_CHECKOUT_SALUTATION_MAX, null, true );
		}
		$GLOBALS['wi_checkout_salutation_answers_cache'] = $answers;
		if ( function_exists( 'update_option' ) ) {
			update_option( WI_CHECKOUT_SALUTATION_OPTION, $answers, false );
		}
		return '' === $choice ? '' : $choice;
	}
}
