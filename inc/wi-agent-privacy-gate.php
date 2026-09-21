<?php
/**
 * Agent chat privacy gate (#E-009, Tobias 2026-07-29).
 *
 * Canonical rule, and it replaces the older blunt "strip all names" idea: removing names makes the
 * agent DUMBER, not safer. "Denk wie Elon Musk" needs the full name to work, and "Maria Mueller
 * kommt nicht ins Webinar" is a support case the model cannot understand without the name. A single
 * name in prose is not a privacy problem.
 *
 * The danger is VOLUME. When a host drags his participant list into the chat — hundreds of rows,
 * always the same shape — real personal data of other people would go to a language model. That is
 * the case that must never happen silently.
 *
 * So this file does exactly two things, and never a third:
 *   1. It recognises a pasted LIST (repeating structure), and single high-risk identifiers
 *      (card number, IBAN, phone number, ID/passport number).
 *   2. It ASKS the host, in plain words, with the finding named out loud — and holds the message
 *      back until he answers. Nothing leaves the site in the meantime.
 *
 * Both extremes are forbidden: silently stripping (the host wonders why the model does not know his
 * example) and silently sending (someone drags in the wrong file and never finds out).
 *
 * If the host says "no, I need that, the number is made up, I am a payment provider" — then it goes
 * with. On his responsibility, and the decision is recorded.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How long a held message waits for the host's answer (seconds).
 */
if ( ! defined( 'WI_AGENT_PRIVACY_HOLD_TTL' ) ) {
	define( 'WI_AGENT_PRIVACY_HOLD_TTL', 1800 );
}

/**
 * Lift the shapes out of a text that only LOOK like contact data, so they cannot be misread.
 *
 * Same discipline as wi_agent_learn_scrub_contact_data() in inc/wi-agent-rest.php, and for the same
 * measured reason: the phone shape ("a digit, seven of [0-9 ().-], a digit") is also the shape of a
 * staging host name (wordpress-1301098-5039235...), of every date a host types (11.08.2026), of a
 * clock time, of a plugin version and of a price. Asking "is that a phone number?" about the
 * webinar date would be worse than not asking at all.
 *
 * @param string             $text      Text to protect.
 * @param array<int,string> $protected Filled with the lifted originals.
 * @return string Text with placeholders.
 */
function wi_agent_privacy_protect_lookalikes( $text, &$protected ) {
	$protected = array();
	return (string) preg_replace_callback(
		'#https?://\S+'                                    // links
		. '|\b\d{1,4}[-./]\d{1,2}[-./]\d{2,4}\b'           // dates
		. '|\b\d{1,2}:\d{2}(?::\d{2})?\b'                  // clock times
		. '|\bv?\d+\.\d+\.\d+\b'                           // versions
		. '|[€$£]\s?\d[\d.,]*|\b\d[\d.,]*\s?(?:€|\$|£|EUR|USD|CHF)\b' // prices
		. '|\b[a-z0-9][a-z0-9-]*(?:\.[a-z0-9-]+)*\.[a-z]{2,24}\b(?:/\S*)?#i', // bare host names
		function ( $m ) use ( &$protected ) {
			$protected[] = $m[0];
			return "\x00P" . ( count( $protected ) - 1 ) . "\x00";
		},
		(string) $text
	);
}

/**
 * Luhn check — the reason a card finding can be stated as a fact instead of a guess.
 *
 * @param string $digits Digits only.
 * @return bool
 */
function wi_agent_privacy_luhn_ok( $digits ) {
	$len = strlen( $digits );
	if ( $len < 13 || $len > 19 ) {
		return false;
	}
	$sum = 0;
	$alt = false;
	for ( $i = $len - 1; $i >= 0; $i-- ) {
		$d = (int) $digits[ $i ];
		if ( $alt ) {
			$d *= 2;
			if ( $d > 9 ) {
				$d -= 9;
			}
		}
		$sum += $d;
		$alt = ! $alt;
	}
	return 0 === $sum % 10;
}

/**
 * IBAN mod-97 check (ISO 13616) — same reason as Luhn above.
 *
 * @param string $iban Candidate without spaces, upper case.
 * @return bool
 */
function wi_agent_privacy_iban_ok( $iban ) {
	if ( ! preg_match( '/^[A-Z]{2}\d{2}[A-Z0-9]{10,30}$/', $iban ) ) {
		return false;
	}
	$rearranged = substr( $iban, 4 ) . substr( $iban, 0, 4 );
	$numeric    = '';
	$len        = strlen( $rearranged );
	for ( $i = 0; $i < $len; $i++ ) {
		$c        = $rearranged[ $i ];
		$numeric .= ctype_digit( $c ) ? $c : (string) ( ord( $c ) - 55 );
	}
	// String modulo — an IBAN is far longer than PHP's integer range.
	$remainder = 0;
	$len       = strlen( $numeric );
	for ( $i = 0; $i < $len; $i++ ) {
		$remainder = ( $remainder * 10 + (int) $numeric[ $i ] ) % 97;
	}
	return 1 === $remainder;
}

/**
 * Pull a real IBAN out of a candidate run, and say how much of the raw text it covers.
 *
 * A grouped IBAN ends in a group of two ("... 0130 00"), so a pattern that allows short groups also
 * swallows the next word ("... 0130 00 BITTE"), and the mod-97 check then fails on a number that is
 * perfectly valid. Measured on "Zahlung an DE89 3704 0044 0532 0130 00 bitte". So: take the longest
 * valid prefix instead of trusting the match boundary — and hand back the raw slice so masking
 * replaces the account number and nothing else.
 *
 * @param string $candidate Raw candidate run.
 * @return array{iban:string,raw:string}|null
 */
function wi_agent_privacy_find_iban( $candidate ) {
	$candidate = (string) $candidate;
	$flat      = preg_replace( '/[^A-Z0-9]/', '', strtoupper( $candidate ) );
	$max       = min( 34, strlen( $flat ) );
	for ( $len = $max; $len >= 15; $len-- ) {
		if ( ! wi_agent_privacy_iban_ok( substr( $flat, 0, $len ) ) ) {
			continue;
		}
		// Walk the raw text until $len alphanumerics are consumed — that slice is the IBAN.
		$seen = 0;
		$raw  = '';
		$n    = strlen( $candidate );
		for ( $i = 0; $i < $n && $seen < $len; $i++ ) {
			$c    = $candidate[ $i ];
			$raw .= $c;
			if ( ctype_alnum( $c ) ) {
				$seen++;
			}
		}
		return array(
			'iban' => substr( $flat, 0, $len ),
			'raw'  => $raw,
		);
	}
	return null;
}

/**
 * Does this block of lines look like a pasted contact list?
 *
 * Not by counting names — by recognising STRUCTURE. Three lines with "name, e-mail, phone" after
 * one another are a list no matter how they are formatted. A header row with contact words counts
 * as evidence too, so a CSV of names and cities without any e-mail is still caught.
 *
 * @param string $text Raw host message.
 * @return array{rows:int,reason:string}|null
 */
function wi_agent_privacy_detect_list( $text ) {
	$text = (string) $text;

	// A plain address count is the cheapest and hardest signal there is: nobody types five
	// addresses into a sentence, that is a file.
	$emails = preg_match_all( '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $text );
	if ( $emails >= 5 ) {
		return array(
			'rows'   => (int) $emails,
			'reason' => 'emails',
		);
	}

	$lines = preg_split( '/\r\n|\r|\n/', $text );
	if ( ! is_array( $lines ) ) {
		return null;
	}

	$contact_rows = 0;
	$field_counts = array();
	$header_hit   = false;
	foreach ( $lines as $line ) {
		$line = trim( $line );
		if ( '' === $line ) {
			continue;
		}
		$cells = preg_split( '/\t|;|,|\s\|\s/', $line );
		$cells = is_array( $cells ) ? array_values( array_filter( array_map( 'trim', $cells ), 'strlen' ) ) : array();
		$n     = count( $cells );

		$has_email = (bool) preg_match( '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $line );
		$lifted    = wi_agent_privacy_protect_lookalikes( $line, $ignored );
		$has_phone = (bool) preg_match( '/(?:\+\d[\d\s().-]{7,}\d|\b\d{10,15}\b|\b\d{2,5}[\s().-]\d[\d\s().-]{5,}\d)/', $lifted );

		if ( $n >= 2 && ( $has_email || $has_phone ) ) {
			$contact_rows++;
		}
		if ( $n >= 3 ) {
			$key                  = 'n' . $n;
			$field_counts[ $key ] = isset( $field_counts[ $key ] ) ? $field_counts[ $key ] + 1 : 1;
		}
		if ( ! $header_hit && preg_match( '/\b(?:name|vorname|nachname|e-?mail|mail|phone|telefon|telefonnummer|mobil|handy|address|adresse|strasse|straße|plz|zip|city|ort|company|firma)\b/i', $line ) && $n >= 3 ) {
			$header_hit = true;
		}
	}

	if ( $contact_rows >= 3 ) {
		return array(
			'rows'   => $contact_rows,
			'reason' => 'contact_rows',
		);
	}
	// A table without addresses is only a list when a header says these columns are about people.
	// Without that a pasted agenda or a feature table would be questioned, which would be noise.
	if ( $header_hit ) {
		foreach ( $field_counts as $count ) {
			if ( $count >= 3 ) {
				return array(
					'rows'   => (int) $count,
					'reason' => 'table_header',
				);
			}
		}
	}
	return null;
}

/**
 * Find everything in a host message that has to be asked about before it is sent.
 *
 * @param string $text Raw host message.
 * @return array<string,array<string,mixed>> Findings keyed by kind.
 */
function wi_agent_privacy_scan( $text ) {
	$text     = (string) $text;
	$findings = array();

	$list = wi_agent_privacy_detect_list( $text );
	if ( null !== $list ) {
		$findings['list'] = $list;
	}

	$lifted = wi_agent_privacy_protect_lookalikes( $text, $protected );

	// Card number — Luhn-verified, so this is a statement and not a suspicion.
	if ( preg_match_all( '/\b(?:\d[ -]?){12,18}\d\b/', $lifted, $m ) ) {
		foreach ( $m[0] as $candidate ) {
			$digits = preg_replace( '/\D/', '', $candidate );
			if ( wi_agent_privacy_luhn_ok( $digits ) ) {
				$findings['card'] = array( 'digits' => strlen( $digits ) );
				break;
			}
		}
	}

	// IBAN — mod-97 verified.
	if ( preg_match_all( '/\b[A-Z]{2}\d{2}(?:[ ]?[A-Z0-9]{2,4}){2,10}/', strtoupper( $lifted ), $m ) ) {
		foreach ( $m[0] as $candidate ) {
			$hit = wi_agent_privacy_find_iban( $candidate );
			if ( null !== $hit ) {
				$findings['iban'] = array( 'country' => substr( $hit['iban'], 0, 2 ) );
				break;
			}
		}
	}

	// A SINGLE phone number is no longer asked about (Regel 1, Tobias 2026-09-05). It fired on ONE
	// number in prose ("Ruf mich an unter 0170 1234567") and that overzealous trigger was the cause
	// of the "Sorry" incident on 04.09. (log `phone:1`). A single number in a sentence is not a
	// volume problem — the same reasoning as a single name in prose (header of this file). Phone
	// numbers still count as evidence INSIDE wi_agent_privacy_detect_list(), so a pasted list or
	// table containing phone numbers is still found and asked about as a LIST (Regel 3). Cards,
	// IBANs and ID/passport numbers below stay hard-blocked as before (Regel 2).

	// ID / passport / social security number — anchored on the word the host himself writes. A bare
	// alphanumeric run cannot be told apart from an order number, and guessing there would produce
	// a question about nothing.
	if ( ! isset( $findings['list'] ) && preg_match( '/\b(?:ausweis|personalausweis|ausweisnummer|passnummer|passport|reisepass|steuer-?id|steuernummer|sozialversicherung|social security|ssn|national insurance|id[-\s]?number)\b[^\p{L}\d]{0,12}([A-Z0-9][A-Z0-9\s-]{5,})/iu', $text ) ) {
		$findings['id_number'] = array();
	}

	return $findings;
}

/**
 * Does the message context call for extra care?
 *
 * Tobias: "Wenn da Doktor Professor Mueller steht und die Webseite ist eine Hausbank, dann gehe ich
 * gezielter drauf ein." A title plus a regulated field turns the same name into a client or patient
 * relationship. This is NOT a new block — it only makes the sentence more precise.
 *
 * @param string $text Raw host message.
 * @return bool
 */
function wi_agent_privacy_context_is_sensitive( $text ) {
	$text = (string) $text;
	$has_title = (bool) preg_match( '/\b(?:dr\.?|prof\.?|dipl\.?|mag\.?|rechtsanwalt|rechtsanwältin|steuerberater|notar|attorney|patient|mandant)\b/iu', $text );
	$has_field = (bool) preg_match( '/\b(?:bank|hausbank|sparkasse|volksbank|versicherung|insurance|praxis|klinik|clinic|kanzlei|law firm|arzt|ärztin|therapie|apotheke)\b/iu', $text );
	return $has_title && $has_field;
}

/**
 * Mask contact data in a message, keeping names and everything else intact.
 *
 * Used only when the host himself says "take it out". Names stay: the model still has to understand
 * the case he is describing.
 *
 * @param string $text Raw host message.
 * @return string
 */
function wi_agent_privacy_mask( $text ) {
	$text = (string) $text;
	$text = preg_replace( '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email removed]', $text );

	$lifted = wi_agent_privacy_protect_lookalikes( $text, $protected );
	$lifted = preg_replace_callback(
		'/\b(?:\d[ -]?){12,18}\d\b/',
		function ( $m ) {
			$digits = preg_replace( '/\D/', '', $m[0] );
			return wi_agent_privacy_luhn_ok( $digits ) ? '[card number removed]' : $m[0];
		},
		$lifted
	);
	$lifted = preg_replace_callback(
		'/\b[A-Z]{2}\d{2}(?:[ ]?[A-Z0-9]{2,4}){2,10}/',
		function ( $m ) {
			$hit = wi_agent_privacy_find_iban( $m[0] );
			if ( null === $hit ) {
				return $m[0];
			}
			// Replace the account number only — the words that followed it stay readable.
			return '[bank account removed]' . substr( $m[0], strlen( $hit['raw'] ) );
		},
		$lifted
	);
	$lifted = preg_replace( '/(?:\+\d[\d\s().-]{7,}\d|\b\d{2,5}[\s().-]\d[\d\s().-]{5,}\d|\b\d{10,15}\b)/', '[phone removed]', $lifted );
	$lifted = preg_replace( '/\b((?:ausweis|personalausweis|ausweisnummer|passnummer|passport|reisepass|steuer-?id|steuernummer|sozialversicherung|social security|ssn|national insurance|id[-\s]?number))\b([^\p{L}\d]{0,12})[A-Z0-9][A-Z0-9\s-]{5,}/iu', '$1$2[number removed]', $lifted );

	foreach ( $protected as $i => $original ) {
		$lifted = str_replace( "\x00P" . $i . "\x00", $original, $lifted );
	}
	return trim( (string) $lifted );
}

/**
 * The sentence the host reads — his finding named out loud, no warning box.
 *
 * @param array<string,array<string,mixed>> $findings   From wi_agent_privacy_scan().
 * @param bool                              $sensitive  Context needs extra care.
 * @return string
 */
function wi_agent_privacy_question( $findings, $sensitive = false ) {
	$parts = array();
	if ( isset( $findings['list'] ) ) {
		$rows = (int) $findings['list']['rows'];
		/* translators: %d = number of rows/addresses found in a pasted contact list. Shown in the agent chat. */
		$parts[] = sprintf( _n( 'what looks like a contact list (%d entry)', 'what looks like a contact list (%d entries)', $rows, 'webinar-ignition' ), $rows );
	}
	if ( isset( $findings['card'] ) ) {
		$digits = isset( $findings['card']['digits'] ) ? (int) $findings['card']['digits'] : 16;
		/* translators: %d = number of digits in the card number found, e.g. 16. Shown in the agent chat. */
		$parts[] = sprintf( __( 'a %d-digit card number', 'webinar-ignition' ), $digits );
	}
	if ( isset( $findings['iban'] ) ) {
		$parts[] = __( 'a bank account number (IBAN)', 'webinar-ignition' );
	}
	if ( isset( $findings['phone'] ) ) {
		$parts[] = __( 'a phone number', 'webinar-ignition' );
	}
	if ( isset( $findings['id_number'] ) ) {
		$parts[] = __( 'an ID or passport number', 'webinar-ignition' );
	}
	if ( empty( $parts ) ) {
		return '';
	}

	if ( count( $parts ) > 1 ) {
		$last = array_pop( $parts );
		$what = implode( ', ', $parts ) . ' ' . __( 'and', 'webinar-ignition' ) . ' ' . $last;
	} else {
		$what = $parts[0];
	}

	// "None of IT" on purpose, not "nothing": a held turn still reports the FINDING to the learn
	// store (measured: one outbound call, body carries "[held for privacy confirmation]" and no host
	// data). Promising "nothing" would be a sentence the code does not keep.
	/* translators: %s = plain description of what was found, e.g. "a 16-digit card number". Colleague tone, not a warning. */
	$say = sprintf( __( 'You have %s in there. None of it has left your site yet. Should I take it out?', 'webinar-ignition' ), $what );

	if ( isset( $findings['list'] ) ) {
		$say .= ' ' . __( 'A participant list is the one thing I would rather not hand to the AI without your OK.', 'webinar-ignition' );
	}
	if ( $sensitive ) {
		$say .= ' ' . __( 'I am asking a little more carefully here because this reads like a client or patient relationship.', 'webinar-ignition' );
	}
	return $say;
}

/**
 * The two answers the host can click.
 *
 * @return array<int,string>
 */
function wi_agent_privacy_options() {
	return array(
		__( 'Yes, take it out', 'webinar-ignition' ),
		__( 'No, send it as it is', 'webinar-ignition' ),
	);
}

/**
 * Read the host's answer to the question above.
 *
 * @param string $text Host message.
 * @return string 'remove' | 'send' | 'unclear'
 */
function wi_agent_privacy_read_answer( $text ) {
	$t = strtolower( trim( wp_strip_all_tags( (string) $text ) ) );
	if ( '' === $t || strlen( $t ) > 200 ) {
		return 'unclear';
	}
	// The clicked chips first, in every language Loco may render them in — matched against the
	// live translation, so this keeps working after loco all.
	$opts = wi_agent_privacy_options();
	if ( strtolower( $opts[0] ) === $t ) {
		return 'remove';
	}
	if ( strtolower( $opts[1] ) === $t ) {
		return 'send';
	}
	if ( preg_match( '/\b(?:raus|rausnehmen|entfern\w*|nimm sie raus|nimm es raus|weg damit|lösch\w*|loesch\w*|remove|take it out|strip)\b/u', $t ) ) {
		return 'remove';
	}
	if ( preg_match( '/\b(?:schick\w*|mitschicken|senden?|behalt\w*|lass\w* drin|drin lassen|brauche ich|send it|keep it|leave it|as it is|go ahead)\b/u', $t ) ) {
		return 'send';
	}
	if ( preg_match( '/^(?:ja|yes|ok|okay|jep|jup|klar)\b/u', $t ) ) {
		// A bare "yes" answers the question that was asked: "should I take it out?"
		return 'remove';
	}
	if ( preg_match( '/^(?:nein|nope?|no)\b/u', $t ) ) {
		return 'send';
	}
	return 'unclear';
}

/**
 * Record who released what, so it stays traceable — kinds and counts only, never the data itself.
 *
 * @param string                            $decision 'send' | 'remove' | 'expired' | 'parked' | 'duplicate'.
 * @param array<string,array<string,mixed>> $findings From wi_agent_privacy_scan().
 * @param string                            $hash     Hash of the held message.
 * @return void
 */
function wi_agent_privacy_log_decision( $decision, $findings, $hash ) {
	$log = get_option( 'wi_agent_privacy_decisions', array() );
	if ( ! is_array( $log ) ) {
		$log = array();
	}
	$counts = array();
	foreach ( (array) $findings as $kind => $data ) {
		$counts[ sanitize_key( $kind ) ] = isset( $data['rows'] ) ? (int) $data['rows'] : 1;
	}
	$log[] = array(
		't'        => gmdate( 'c' ),
		'user'     => (int) get_current_user_id(),
		'decision' => sanitize_key( $decision ),
		'findings' => $counts,
		'hash'     => substr( (string) $hash, 0, 16 ),
	);
	if ( count( $log ) > 200 ) {
		$log = array_slice( $log, -200 );
	}
	update_option( 'wi_agent_privacy_decisions', $log, false );
}

/**
 * Where a held message waits. User meta, so it never crosses between admins.
 *
 * @return string
 */
function wi_agent_privacy_hold_key() {
	return 'wi_agent_privacy_hold';
}

/**
 * Take ownership of an open question, so exactly one turn may answer it.
 *
 * CD-1 (measured on staging 2026-07-30): the decision log held one and the same message hash
 * answered 'send' AND 'remove' within the same second. Two turns that arrive together both read the
 * open question and both consumed it — and because the 'send' branch hands the raw text on, a host
 * who said "take it out" could be overruled by a parallel "send it". That is the one thing this file
 * exists to prevent.
 *
 * The claim is a single `UPDATE ... WHERE meta_value = <the exact hold we read>`: WordPress adds the
 * previous value to the WHERE clause when `$prev_value` is passed and returns false when no row
 * matched (wp-includes/meta.php, update_metadata()). The winner leaves a spent marker behind instead
 * of deleting the row — a missing row would make update_user_meta() re-create it and report success,
 * which would hand the race to both turns again. A leftover marker is not an array, so the next turn
 * reads it as "no question open" and the following hold overwrites it.
 *
 * @param int                  $user_id Host whose question this is.
 * @param array<string,mixed>  $hold    The hold exactly as it was read back.
 * @return bool True for the single turn that now owns the answer.
 */
function wi_agent_privacy_claim_hold( $user_id, $hold ) {
	$key   = wi_agent_privacy_hold_key();
	$token = 'spent:' . wp_generate_uuid4();
	if ( ! update_user_meta( $user_id, $key, $token, $hold ) ) {
		return false;
	}
	return (string) get_user_meta( $user_id, $key, true ) === $token;
}

/**
 * Resolve the console address for a campaign's manual CSV import (Regel 6, Tobias 2026-09-05).
 *
 * The participant console's "Leads" tab is where the host pastes/imports a CSV himself — the data
 * never leaves his site (no language model involved). This is the "manual import" third way offered
 * next to "take it out" / "send it as it is". The deep import (AI maps fields and imports via
 * wi_import_leads_csv) is Stufe 2 and intentionally NOT built here — only the link is offered.
 *
 * @param array $facts Current turn facts (may carry existing_webinar_id / webinar_id / target_id).
 * @return string Console URL for the campaign's leads tab, or '' when not resolvable.
 */
function wi_agent_privacy_manual_import_url( $facts ) {
	$facts = is_array( $facts ) ? $facts : array();
	$id    = 0;
	foreach ( array( 'existing_webinar_id', 'webinar_id', 'target_id', 'id' ) as $wi_key ) {
		if ( isset( $facts[ $wi_key ] ) && is_numeric( $facts[ $wi_key ] ) ) {
			$id = absint( $facts[ $wi_key ] );
			break;
		}
	}
	if ( $id < 1 || ! function_exists( 'wi_get_console_url' ) ) {
		return '';
	}
	$url = wi_get_console_url( $id, 'registrants' );
	return is_string( $url ) ? esc_url_raw( $url ) : '';
}

/**
 * A short plain-text sentence offering the manual console import, appended to the hold's `say`
 * so the host sees the third way even in the bubble. The real link travels separately as
 * `privacy_link` (the two UIs render it); here it is named in words, no markup needed.
 *
 * @return string
 */
function wi_agent_privacy_manual_import_sentence() {
	/* translators: %s = short label of the manual CSV import in the console. */
	return ' ' . sprintf(
		__( 'Or import it yourself in the console — your data stays on your site (%s).', 'webinar-ignition' ),
		__( 'Manual import', 'webinar-ignition' )
	);
}

/**
 * Is a privacy hold currently open for the current user?
 *
 * The same check the gate runs at its top: read the hold, treat a spent/non-array marker as "no
 * question open", and delete the hold when its 30-min TTL has passed. The chat turn decorates
 * EVERY response with this as `privacy_pending` (wi_agent_chat_turn wrapper), so the two UIs
 * trust the server: a free answer like "nimm sie raus" consumes the hold, the next response
 * carries false and the banner disappears — no client-side label guessing (Prüfer-Befund
 * MEDIUM-3). A CLI / wp eval call without a user is not an error: it simply reports false.
 *
 * @return bool
 */
function wi_agent_privacy_pending() {
	$user_id = (int) get_current_user_id();
	if ( $user_id < 1 ) {
		return false;
	}
	$hold = get_user_meta( $user_id, wi_agent_privacy_hold_key(), true );
	$hold = is_array( $hold ) ? $hold : array();
	if ( ! empty( $hold['text'] ) && isset( $hold['ts'] ) && ( time() - (int) $hold['ts'] ) > WI_AGENT_PRIVACY_HOLD_TTL ) {
		delete_user_meta( $user_id, wi_agent_privacy_hold_key() );
		return false;
	}
	return ! empty( $hold['text'] );
}

/**
 * The gate itself. Called once per chat turn, before anything is sent anywhere.
 *
 * @param string $message Host message for this turn.
 * @param array  $facts   Current facts (returned unchanged on a hold).
 * @return array{hold?:array<string,mixed>,message?:string}
 */
function wi_agent_privacy_gate( $message, $facts = array() ) {
	$message = (string) $message;
	$facts   = is_array( $facts ) ? $facts : array();
	$user_id = (int) get_current_user_id();
	if ( $user_id < 1 ) {
		return array();
	}

	$hold = get_user_meta( $user_id, wi_agent_privacy_hold_key(), true );
	$hold = is_array( $hold ) ? $hold : array();
	if ( ! empty( $hold['text'] ) && isset( $hold['ts'] ) && ( time() - (int) $hold['ts'] ) > WI_AGENT_PRIVACY_HOLD_TTL ) {
		delete_user_meta( $user_id, wi_agent_privacy_hold_key() );
		$hold = array();
	}

	// A question is open — this turn is his answer.
	if ( ! empty( $hold['text'] ) ) {
		$answer   = wi_agent_privacy_read_answer( $message );
		$findings = ( isset( $hold['findings'] ) && is_array( $hold['findings'] ) ) ? $hold['findings'] : array();
		if ( 'send' === $answer || 'remove' === $answer ) {
			// CD-1: claim the question before acting on it. A turn that loses the claim must not
			// consume the same answer a second time — least of all through the branch that releases
			// the raw text.
			$hash = isset( $hold['hash'] ) ? $hold['hash'] : '';
			if ( ! wi_agent_privacy_claim_hold( $user_id, $hold ) ) {
				wi_agent_privacy_log_decision( 'duplicate', $findings, $hash );
				return array(
					'hold' => array(
						'ok'      => true,
						'say'     => __( 'I already have your answer to that one.', 'webinar-ignition' ),
						'facts'   => $facts,
						'ready'   => false,
						'options' => array(),
						'ask'     => null,
						'build'   => null,
						'model'   => '',
						'note'    => 'privacy_hold_already_answered',
					),
				);
			}
			wi_agent_privacy_log_decision( $answer, $findings, $hash );
			if ( 'send' === $answer ) {
				return array( 'message' => (string) $hold['text'] );
			}
			return array( 'message' => wi_agent_privacy_mask( (string) $hold['text'] ) );
		}
		// Neither an answer to the open question nor a clear send/remove. Regel 4 (Tobias
		// 2026-09-05, Prüfer-Befund HIGH-1 gehärtet): this is an UNRELATED message while a
		// privacy question is open. It must not be hijacked by a "Sorry, I did not get that"
		// reask — it runs normally to the model. BUT the unrelated message itself is scanned
		// too: a second pasted list, a card number or an IBAN must never pass unvetted just
		// because a question is already open. Two measured outcomes:
		//  - no new finding  => parked: return array(); the old hold stays open, the turn runs
		//    normally, a later real answer still works.
		//  - new finding     => the new hold REPLACES the old one (same shape as the first:
		//    text, findings, hash, ts) and the fresh question is asked again — note=privacy_hold,
		//    privacy_pending=true. The newer finding supersedes the older question.
		$new_findings = wi_agent_privacy_scan( $message );
		if ( empty( $new_findings ) ) {
			$hash = isset( $hold['hash'] ) ? (string) $hold['hash'] : '';
			wi_agent_privacy_log_decision( 'parked', $findings, $hash );
			return array();
		}
		$say = wi_agent_privacy_question( $new_findings, wi_agent_privacy_context_is_sensitive( $message ) );
		if ( '' === $say ) {
			return array();
		}
		$privacy_link = wi_agent_privacy_manual_import_url( $facts );
		if ( '' !== $privacy_link ) {
			$say .= wi_agent_privacy_manual_import_sentence();
		}
		update_user_meta(
			$user_id,
			wi_agent_privacy_hold_key(),
			array(
				'text'     => substr( $message, 0, 20000 ),
				'findings' => $new_findings,
				'hash'     => md5( $message ),
				'ts'       => time(),
			)
		);
		return array(
			'hold' => array(
				'ok'              => true,
				'say'             => $say,
				'facts'           => $facts,
				'ready'           => false,
				'options'         => wi_agent_privacy_options(),
				'ask'             => null,
				'build'           => null,
				'model'           => '',
				'note'            => 'privacy_hold',
				'privacy_pending' => true,
				'privacy_link'    => $privacy_link,
			),
		);
	}

	$findings = wi_agent_privacy_scan( $message );
	if ( empty( $findings ) ) {
		return array();
	}
	$say         = wi_agent_privacy_question( $findings, wi_agent_privacy_context_is_sensitive( $message ) );
	if ( '' === $say ) {
		return array();
	}

	// Regel 6 (Tobias 2026-09-05): third way next to the two chips — manual import in the
	// console (data stays on the site). Only offered when a campaign is resolvable from the facts;
	// the link travels as privacy_link for the banner UIs, plus one plain sentence in the say.
	$privacy_link = wi_agent_privacy_manual_import_url( $facts );
	if ( '' !== $privacy_link ) {
		$say .= wi_agent_privacy_manual_import_sentence();
	}

	// The held text stays on the host's own site (his own database, his own row) and is deleted the
	// moment he answers or the hold expires. That is the whole point: it must not travel.
	update_user_meta(
		$user_id,
		wi_agent_privacy_hold_key(),
		array(
			'text'     => substr( $message, 0, 20000 ),
			'findings' => $findings,
			'hash'     => md5( $message ),
			'ts'       => time(),
		)
	);

	// privacy_pending + privacy_link (Regel 3/6, Tobias 2026-09-05): the two UIs render a
	// persistent banner from these fields — the question stays visible while unrelated turns run
	// normally to the model, until it is answered or the 30-min TTL expires.
	return array(
		'hold' => array(
			'ok'              => true,
			'say'             => $say,
			'facts'           => $facts,
			'ready'           => false,
			'options'         => wi_agent_privacy_options(),
			'ask'             => null,
			'build'           => null,
			'model'           => '',
			'note'            => 'privacy_hold',
			'privacy_pending' => true,
			'privacy_link'    => $privacy_link,
		),
	);
}
