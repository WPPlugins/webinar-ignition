<?php
/**
 * Relative date/time words to ONE exact date and time (Tobias 2026-11-22).
 *
 * WHY THIS FILE EXISTS (measured on the funnel page 38.54.84.124, campaign "WI Funnel 4"):
 * the host said "außer nächsten Dienstag da ist frei" on Sunday, 22 November 2026, and the
 * chat answered "Ich nehme Dienstag, den 1. Dezember 2026". The next Tuesday was the 24th.
 * The chat carried today's date in its payload, but the model had to do the calendar
 * arithmetic itself — and a language model with no clock guesses. Days were off by a week,
 * and "in zwei Stunden" was never resolvable at all.
 *
 * THE RULE THIS FILE IMPLEMENTS (one reading, no guessing):
 *   - a named weekday means the NEXT upcoming one, strictly after today ("nächsten Dienstag"
 *     on a Sunday = Tuesday in two days). "übernächsten" / "after next" is the one after that.
 *   - "heute"/"morgen"/"übermorgen"/"in N Tagen"/"in N Wochen" are counted from today.
 *   - "in N Stunden"/"N Stunden später" is the wall clock plus N hours; it may roll to the next day.
 *   - an explicit calendar date in the message wins and is never re-interpreted here.
 *   - a recurring pattern ("montags", "jeweils", "jeden Montag") is NOT a single day and is
 *     handed back untouched: that is the evergreen schedule, not one start date.
 *
 * THE REFERENCE CLOCK is the page's clock, because that is what the host reads on his own
 * registration page: the site timezone (Settings → General). When the WordPress user carries
 * a timezone of his own (a user meta "timezone", not core WordPress), that one wins.
 *
 * Deliberately free of WordPress calls at parse time: the resolver takes the timezone and the
 * reference timestamp as arguments, so tests/wi-datum-undo-check.php can run it without a
 * site. wi_relative_time_site_zone() is the only WordPress-aware entry.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * German and English weekday names to ISO-8601 day numbers (1 = Monday … 7 = Sunday).
 *
 * Wire tokens, not host-facing copy: they are what a host or a model TYPES, so they are
 * matched literally and are deliberately not translatable.
 *
 * @return array<string,int>
 */
function wi_relative_time_weekday_map() {
	return array(
		// German, full and short.
		'montag'     => 1,
		'mo'         => 1,
		'mon'        => 1,
		'dienstag'   => 2,
		'di'         => 2,
		'tue'        => 2,
		'tues'       => 2,
		'tuesday'    => 2,
		'mittwoch'   => 3,
		'mi'         => 3,
		'wed'        => 3,
		'wednesday'  => 3,
		'donnerstag' => 4,
		'do'         => 4,
		'thu'        => 4,
		'thur'       => 4,
		'thurs'      => 4,
		'thursday'   => 4,
		'freitag'    => 5,
		'fr'         => 5,
		'fri'        => 5,
		'friday'     => 5,
		'samstag'    => 6,
		'sa'         => 6,
		'sat'        => 6,
		'saturday'   => 6,
		'sonntag'    => 7,
		'sun'        => 7,
		'sunday'     => 7,
		// English full names that are not already covered above.
		'monday'     => 1,
	);
}

/**
 * Number words for small hour/day counts (1–12), German and English.
 *
 * @return array<string,int>
 */
function wi_relative_time_number_words() {
	return array(
		'eine'     => 1,
		'einer'    => 1,
		'einen'    => 1,
		'eins'     => 1,
		'ein'      => 1,
		'one'      => 1,
		'zwei'     => 2,
		'zwo'      => 2,
		'two'      => 2,
		'drei'     => 3,
		'three'    => 3,
		'vier'     => 4,
		'four'     => 4,
		'fünf'     => 5,
		'fuenf'    => 5,
		'five'     => 5,
		'sechs'    => 6,
		'six'      => 6,
		'sieben'   => 7,
		'seven'    => 7,
		'acht'     => 8,
		'eight'    => 8,
		'neun'     => 9,
		'nine'     => 9,
		'zehn'     => 10,
		'ten'      => 10,
		'elf'      => 11,
		'eleven'   => 11,
		'zwölf'    => 12,
		'zwoelf'   => 12,
		'twelve'   => 12,
	);
}

/**
 * The page's timezone: the site timezone, or the logged-in user's own when one is stored.
 *
 * WordPress core has no per-user timezone. A user meta "timezone" (some site management
 * plugins add one) is honoured only when it is a real IANA zone; everything else falls back
 * to the site setting, which is what the registration page itself renders with.
 *
 * @return DateTimeZone
 */
function wi_relative_time_site_zone() {
	$candidate = '';
	if ( function_exists( 'get_current_user_id' ) && function_exists( 'get_user_meta' ) ) {
		$uid = (int) get_current_user_id();
		if ( $uid > 0 ) {
			$meta = get_user_meta( $uid, 'timezone', true );
			if ( is_string( $meta ) && '' !== trim( $meta ) ) {
				$candidate = trim( $meta );
			}
		}
	}
	if ( '' === $candidate && function_exists( 'wp_timezone_string' ) ) {
		$candidate = (string) wp_timezone_string();
	}
	if ( '' !== $candidate ) {
		try {
			return new DateTimeZone( $candidate );
		} catch ( Exception $e ) {
			// Not an IANA zone (an offset like "+02:00" is valid for DateTimeZone, a typo is not).
			unset( $e );
		}
	}
	return new DateTimeZone( 'UTC' );
}

/**
 * The reference clock as the chat shows it: date, clock, weekday and timezone.
 *
 * @param DateTimeZone|null $tz    Timezone (default: the page's timezone).
 * @param int|null          $now_ts Unix timestamp of "now" (default: current time).
 * @return array{date:string,time:string,weekday:string,weekday_number:int,timezone:string,iso:string}
 */
function wi_relative_time_reference( $tz = null, $now_ts = null ) {
	$tz  = ( $tz instanceof DateTimeZone ) ? $tz : wi_relative_time_site_zone();
	$now = new DateTimeImmutable( '@' . (int) ( null === $now_ts ? time() : $now_ts ) );
	$now = $now->setTimezone( $tz );
	$map = array( 1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday' );
	$num = (int) $now->format( 'N' );
	return array(
		'date'           => $now->format( 'Y-m-d' ),
		'time'           => $now->format( 'H:i' ),
		'weekday'        => isset( $map[ $num ] ) ? $map[ $num ] : $now->format( 'l' ),
		'weekday_number' => $num,
		'timezone'       => $tz->getName(),
		'iso'            => $now->format( 'c' ),
	);
}

/**
 * Is this text naming a full calendar date (numeric or a month name)?
 *
 * Same shapes the rest of the plugin already reads. Such a message is never re-interpreted
 * as "next weekday": an explicit day is the host's own decision.
 *
 * @param string $text Lowercased message.
 * @return bool
 */
function wi_relative_time_has_absolute_date( $text ) {
	$months = 'januar|jänner|jaenner|februar|märz|maerz|april|mai|juni|juli|august|september|oktober|november|dezember'
		. '|january|february|march|april|may|june|july|august|september|october|november|december'
		. '|jan|feb|mar|mrz|apr|jun|jul|aug|sep|sept|okt|oct|nov|dez|dec';
	if ( preg_match( '/\b\d{1,2}[.\/-]\d{1,2}[.\/-]\d{2,4}\b/u', $text ) ) {
		return true;
	}
	if ( preg_match( '/\b\d{4}-\d{1,2}-\d{1,2}\b/u', $text ) ) {
		return true;
	}
	if ( preg_match( '/\b\d{1,2}\.?\s*(?:' . $months . ')\b/u', $text ) ) {
		return true;
	}
	if ( preg_match( '/\b(?:' . $months . ')\.?\s+\d{1,2}\b/u', $text ) ) {
		return true;
	}
	return false;
}

/**
 * Does the text describe a RECURRING pattern rather than one day?
 *
 * "montags", "jeden Montag", "jeweils 18 Uhr", "every Tuesday", "wöchentlich" and two
 * different weekdays in one sentence all belong to the evergreen schedule, which has its own
 * field (schedule blocks) and is never a single start date.
 *
 * @param string $text Lowercased message.
 * @return bool
 */
function wi_relative_time_is_recurring( $text ) {
	if ( preg_match( '/\b(?:jeweils|jeden|jede|jeder|jedes|montags|dienstags|mittwochs|donnerstags|freitags|samstags|sonntags|wöchentlich|woechentlich|wiederkehrend|every|each|weekly|recurring|every\s+other)\b/u', $text ) ) {
		return true;
	}
	$map   = wi_relative_time_weekday_map();
	$found = array();
	foreach ( $map as $word => $num ) {
		// Whole words only, so "die" inside "diese" and "so" inside "sonst" never count.
		if ( preg_match( '/(?<![\p{L}])' . preg_quote( $word, '/' ) . '(?![\p{L}])/u', $text ) ) {
			$found[ $num ] = true;
		}
	}
	return count( $found ) > 1;
}

/**
 * Turn a clock expression into "H:i", or '' when the text carries no readable clock.
 *
 * Uses the kernel's one clock reader when it is loaded (same ambiguity rules as every other
 * write), and a compact fallback for "18 Uhr", "18:30", "6 pm", "halb drei", "mittags" for
 * the test run outside WordPress.
 *
 * @param string $text Lowercased message.
 * @return string "H:i" or ''.
 */
function wi_relative_time_parse_clock( $text ) {
	$needle = '';
	if ( preg_match( '/\b\d{1,2}[.:]\d{2}\s*(?:uhr|am|pm)?\b/u', $text, $m ) ) {
		$needle = $m[0];
	} elseif ( preg_match( '/\b\d{1,2}\s*(?:uhr|am|pm)\b/u', $text, $m ) ) {
		$needle = $m[0];
	} elseif ( preg_match( '/\bhalb\s+(?:\d{1,2}|' . implode( '|', array_keys( wi_relative_time_number_words() ) ) . ')\b/u', $text, $m ) ) {
		$needle = $m[0];
	} elseif ( preg_match( '/\b(?:mittags|mitternacht|abends|nachmittags|vormittags|morgens)\b(?:\s+\d{1,2})?/u', $text, $m ) ) {
		$needle = $m[0];
	}
	if ( '' === $needle ) {
		return '';
	}
	if ( class_exists( 'WI_Capability_Kernel' ) && method_exists( 'WI_Capability_Kernel', 'parse_start_time_expression' ) ) {
		$parsed = WI_Capability_Kernel::parse_start_time_expression( $needle );
		if ( is_array( $parsed ) && isset( $parsed['status'], $parsed['value'] ) && 'ok' === $parsed['status'] ) {
			$clock = wi_relative_time_clock_from_12h( (string) $parsed['value'] );
			if ( '' !== $clock ) {
				return $clock;
			}
		}
	}
	return wi_relative_time_clock_fallback( $needle );
}

/**
 * Convert "6:30 PM" (the kernel's canonical clock value) into "18:30".
 *
 * @param string $value Clock in "h:i A" shape.
 * @return string "H:i" or ''.
 */
function wi_relative_time_clock_from_12h( $value ) {
	if ( ! preg_match( '/(\d{1,2}):(\d{2})\s*(AM|PM)/i', $value, $m ) ) {
		return '';
	}
	$hour   = (int) $m[1];
	$minute = (int) $m[2];
	$ap     = strtoupper( $m[3] );
	if ( 'PM' === $ap && $hour < 12 ) {
		$hour += 12;
	}
	if ( 'AM' === $ap && 12 === $hour ) {
		$hour = 0;
	}
	return sprintf( '%02d:%02d', $hour, $minute );
}

/**
 * Compact clock reader used when the kernel is not loaded (tests, CLI, early requests).
 *
 * @param string $needle The clock phrase only.
 * @return string "H:i" or ''.
 */
function wi_relative_time_clock_fallback( $needle ) {
	$text  = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $needle, 'UTF-8' ) : strtolower( (string) $needle );
	$words = wi_relative_time_number_words();
	if ( preg_match( '/\bhalb\s+(\d{1,2}|' . implode( '|', array_keys( $words ) ) . ')\b/u', $text, $m ) ) {
		$target = is_numeric( $m[1] ) ? (int) $m[1] : (int) $words[ $m[1] ];
		if ( $target >= 1 && $target <= 12 ) {
			$hour = ( 1 === $target ) ? 12 : $target - 1;
			return sprintf( '%02d:30', $hour );
		}
	}
	if ( preg_match( '/\b(\d{1,2})[.:](\d{2})\s*(am|pm)?\b/u', $text, $m ) ) {
		$hour   = (int) $m[1];
		$minute = (int) $m[2];
		$ap     = isset( $m[3] ) ? strtolower( $m[3] ) : '';
		if ( '' !== $ap ) {
			if ( 'pm' === $ap && $hour < 12 ) {
				$hour += 12;
			}
			if ( 'am' === $ap && 12 === $hour ) {
				$hour = 0;
			}
		}
		return sprintf( '%02d:%02d', $hour, $minute );
	}
	if ( preg_match( '/\b(\d{1,2})\s*(?:uhr|am|pm)\b/u', $text, $m ) ) {
		$hour = (int) $m[1];
		if ( preg_match( '/\bpm\b/u', $text ) && $hour < 12 ) {
			$hour += 12;
		}
		return sprintf( '%02d:00', $hour );
	}
	if ( preg_match( '/\bmittags\b/u', $text ) ) {
		return '12:00';
	}
	if ( preg_match( '/\bmitternacht\b/u', $text ) ) {
		return '00:00';
	}
	// "abends 8", "nachmittags 4" — a bare hour plus a time-of-day word.
	if ( preg_match( '/\b(?:abends|nachmittags|vormittags|morgens)\s+(\d{1,2})\b/u', $text, $m ) ) {
		$hour = (int) $m[1];
		if ( preg_match( '/\b(?:abends|nachmittags)\b/u', $text ) && $hour < 12 ) {
			$hour += 12;
		}
		return sprintf( '%02d:00', $hour );
	}
	return '';
}

/**
 * Read a count ("2", "zwei", "two") at the start of a matched phrase.
 *
 * @param string $raw Digits or a number word.
 * @return int 0 when not readable.
 */
function wi_relative_time_count( $raw ) {
	$raw = trim( (string) $raw );
	if ( '' === $raw ) {
		return 0;
	}
	if ( ctype_digit( $raw ) ) {
		return (int) $raw;
	}
	$words = wi_relative_time_number_words();
	$key   = function_exists( 'mb_strtolower' ) ? mb_strtolower( $raw, 'UTF-8' ) : strtolower( $raw );
	return isset( $words[ $key ] ) ? (int) $words[ $key ] : 0;
}

/**
 * The ONE resolver: relative day and hour words in a host message to an exact date/time.
 *
 * @param string           $text     The host's message.
 * @param DateTimeZone|null $tz      Timezone of the reference clock (default: the page's).
 * @param int|null         $now_ts   Unix timestamp of "now" (default: current time).
 * @return array{
 *     status:string,
 *     date:string,
 *     time:string,
 *     phrase:string,
 *     day_source:string,
 *     shift_minutes:int,
 *     timezone:string,
 *     now:string
 * }
 *     status: ok (resolved), none (nothing relative in it), absolute (a full date is named —
 *     the existing date path owns it), recurring (a weekday pattern, not one day).
 */
function wi_relative_time_resolve( $text, $tz = null, $now_ts = null ) {
	$tz  = ( $tz instanceof DateTimeZone ) ? $tz : wi_relative_time_site_zone();
	$ref = wi_relative_time_reference( $tz, $now_ts );
	$out = array(
		'status'        => 'none',
		'date'          => '',
		'time'          => '',
		'phrase'        => '',
		'day_source'    => '',
		'shift_minutes' => 0,
		'timezone'      => $ref['timezone'],
		'now'           => $ref['date'] . ' ' . $ref['time'],
	);
	$text = trim( (string) $text );
	if ( '' === $text ) {
		return $out;
	}
	$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	$text = str_replace( array( "\xc2\xa0", "\xe2\x80\x91", "\xe2\x80\x93" ), ' ', $text );

	if ( wi_relative_time_has_absolute_date( $text ) ) {
		$out['status'] = 'absolute';
		return $out;
	}
	if ( wi_relative_time_is_recurring( $text ) ) {
		$out['status'] = 'recurring';
		return $out;
	}

	$today = new DateTimeImmutable( $ref['date'] . ' ' . $ref['time'], $tz );
	$words = wi_relative_time_number_words();
	$word_alt = implode( '|', array_keys( $words ) );

	$days      = null; // day offset from today, when a day anchor was read.
	$phrase    = '';
	$day_source = '';

	if ( preg_match( '/\büberübermorgen\b|\bueberuebermorgen\b/u', $text ) ) {
		$days = 3;
		$phrase = 'überübermorgen';
		$day_source = 'relative_day';
	} elseif ( preg_match( '/\bübermorgen\b|\buebermorgen\b/u', $text ) ) {
		$days = 2;
		$phrase = 'übermorgen';
		$day_source = 'relative_day';
	} elseif ( preg_match( '/(?<!guten\s)\bmorgen\b/u', $text ) ) {
		$days = 1;
		$phrase = 'morgen';
		$day_source = 'relative_day';
	} elseif ( preg_match( '/\bheute\b|\bheut\b/u', $text ) ) {
		$days = 0;
		$phrase = 'heute';
		$day_source = 'relative_day';
	} elseif ( preg_match( '/\bin\s+(\d{1,3}|' . $word_alt . ')\s+(?:tagen|tage|days?)\b/u', $text, $m ) ) {
		$n = wi_relative_time_count( $m[1] );
		if ( $n > 0 && $n <= 365 ) {
			$days = $n;
			$phrase = $m[0];
			$day_source = 'distance';
		}
	} elseif ( preg_match( '/\b(\d{1,3}|' . $word_alt . ')\s+(?:tage?n?|days?)\s+(?:später|spaeter|later|from\s+now)\b/u', $text, $m ) ) {
		$n = wi_relative_time_count( $m[1] );
		if ( $n > 0 && $n <= 365 ) {
			$days = $n;
			$phrase = $m[0];
			$day_source = 'distance';
		}
	} elseif ( preg_match( '/\bin\s+(\d{1,2}|' . $word_alt . ')\s+(?:wochen?|weeks?)\b/u', $text, $m ) ) {
		$n = wi_relative_time_count( $m[1] );
		if ( $n > 0 && $n <= 52 ) {
			$days = $n * 7;
			$phrase = $m[0];
			$day_source = 'distance';
		}
	}

	if ( null === $days ) {
		$map      = wi_relative_time_weekday_map();
		$hit_word = '';
		$hit_num  = 0;
		// Longest words first, so "dienstag" wins over "di".
		$keys = array_keys( $map );
		usort(
			$keys,
			static function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);
		foreach ( $keys as $word ) {
			if ( preg_match( '/(?<![\p{L}])' . preg_quote( $word, '/' ) . '(?![\p{L}])/u', $text ) ) {
				$hit_word = $word;
				$hit_num  = (int) $map[ $word ];
				break;
			}
		}
		if ( $hit_num > 0 ) {
			$today_num = (int) $ref['weekday_number'];
			$delta     = ( $hit_num - $today_num + 7 ) % 7;
			if ( 0 === $delta ) {
				$delta = 7; // The same weekday means the NEXT one, never "still today".
			}
			// "übernächsten Dienstag" / "the Tuesday after next" = one week further.
			if ( preg_match( '/\b(?:übernächste[nmrs]?|uebernaechste[nmrs]?|after\s+next)\b/u', $text ) ) {
				$delta += 7;
				$day_source = 'weekday_after_next';
			} elseif ( preg_match( '/\b(?:nächste[nmrs]?|naechste[nmrs]?|kommende[nmrs]?|next)\s+(?:woche\s+|week\s+)?/u', $text ) ) {
				$day_source = 'weekday_next';
				// "nächste Woche Dienstag" = the Tuesday of next week, not tomorrow's Tuesday.
				if ( preg_match( '/\b(?:nächste|naechste|next)\s+(?:woche|week)\b/u', $text ) && $delta < 7 ) {
					$delta += 7;
				}
			} else {
				$day_source = 'weekday';
			}
			$days   = $delta;
			$phrase = $hit_word;
		}
	}

	// Hour or minute shift: "in zwei Stunden", "2 Stunden später", "in 30 Minuten".
	$shift = 0;
	$shift_phrase = '';
	if ( preg_match( '/\bin\s+einer\s+halben\s+stunde\b/u', $text ) ) {
		$shift = 30;
		$shift_phrase = 'in einer halben Stunde';
	} elseif ( preg_match( '/\b(?:anderthalb|eineinhalb)\s+stunden\b/u', $text ) ) {
		$shift = 90;
		$shift_phrase = 'anderthalb Stunden';
	} elseif ( preg_match( '/\bin\s+(\d{1,3}|' . $word_alt . ')\s+(?:stunden?|hours?|std)\b/u', $text, $m ) ) {
		$n = wi_relative_time_count( $m[1] );
		$shift = $n * 60;
		$shift_phrase = $m[0];
	} elseif ( preg_match( '/\b(\d{1,3}|' . $word_alt . ')\s+(?:stunden?|hours?)\s+(?:später|spaeter|later)\b/u', $text, $m ) ) {
		$n = wi_relative_time_count( $m[1] );
		$shift = $n * 60;
		$shift_phrase = $m[0];
	} elseif ( preg_match( '/\bin\s+(\d{1,3}|' . $word_alt . ')\s+(?:minuten?|minutes?|min)\b/u', $text, $m ) ) {
		$n = wi_relative_time_count( $m[1] );
		$shift = $n;
		$shift_phrase = $m[0];
	} elseif ( preg_match( '/\b(\d{1,3}|' . $word_alt . ')\s+(?:minuten?|minutes?)\s+(?:später|spaeter|later)\b/u', $text, $m ) ) {
		$n = wi_relative_time_count( $m[1] );
		$shift = $n;
		$shift_phrase = $m[0];
	}

	$clock = wi_relative_time_parse_clock( $text );

	if ( null === $days && 0 === $shift ) {
		// A plain clock ("achte auf 18 Uhr") is a time change, not a day: the existing time
		// path already reads it. Nothing to resolve here.
		return $out;
	}

	if ( null !== $days ) {
		$date = $today->modify( ( $days >= 0 ? '+' : '' ) . $days . ' days' );
		$out['date'] = $date->format( 'Y-m-d' );
		$out['phrase'] = ( '' !== $phrase ) ? $phrase : $shift_phrase;
		$out['day_source'] = $day_source;
	} else {
		// Pure hour shift: the clock of now + N; the day rolls with it.
		$base = $today->modify( '+' . $shift . ' minutes' );
		$out['date'] = $base->format( 'Y-m-d' );
		$out['time'] = $base->format( 'H:i' );
		$out['phrase'] = $shift_phrase;
		$out['day_source'] = 'shift';
		$out['shift_minutes'] = $shift;
		$out['status'] = 'ok';
		return $out;
	}

	if ( '' !== $clock ) {
		$out['time'] = $clock;
	}
	if ( $shift > 0 && null !== $days ) {
		// "nächsten Dienstag zwei Stunden später": the day anchor names the day, the shift
		// moves the clock. Without an explicit clock the shift starts at the current wall clock.
		$base = new DateTimeImmutable( $out['date'] . ' ' . ( '' !== $clock ? $clock : $ref['time'] ), $tz );
		$moved = $base->modify( '+' . $shift . ' minutes' );
		$out['date'] = $moved->format( 'Y-m-d' );
		$out['time'] = $moved->format( 'H:i' );
		$out['shift_minutes'] = $shift;
		if ( '' === $out['phrase'] ) {
			$out['phrase'] = $shift_phrase;
		}
	}

	// Verneinung nie als Termin lesen ("nicht nächsten Dienstag", "kein Termin am Dienstag"):
	// lieber einmal fragen als den falschen Tag schreiben.
	if ( preg_match( '/\b(?:nicht|kein(?:e|en|em|er|es)?|not|never|no)\b/u', $text ) ) {
		$out['status'] = 'ambiguous';
		$out['phrase'] = ( '' !== $out['phrase'] ) ? $out['phrase'] : 'negation';
		return $out;
	}

	$out['status'] = 'ok';
	return $out;
}
