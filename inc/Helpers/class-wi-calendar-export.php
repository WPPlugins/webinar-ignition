<?php
/**
 * WiCalendarExport — builds RFC 5545-compliant ICS and Google Calendar URLs.
 *
 * Strategy: all DTSTART/DTEND are emitted as UTC "Zulu" strings (e.g. 20260528T170000Z).
 * This is the most Outlook-compatible form: no VTIMEZONE block needed, no DST ambiguity.
 * The correct UTC instant is derived from the webinar/lead timezone via WiEventSchedule.
 *
 * Public API (all static):
 *   resolve_lead_tz( $lead )                                 -> string  (IANA/offset)
 *   live_range_utc( $webinar, $lead )                        -> [DateTimeImmutable $start, DateTimeImmutable $end]
 *   evergreen_slot_range_utc( $webinar, $lead_row )          -> [DateTimeImmutable, DateTimeImmutable] | null
 *   evergreen_fixed_range_utc( $webinar )                    -> [DateTimeImmutable, DateTimeImmutable] | null
 *   google_url( $title, $desc, $location, $start, $end )     -> string
 *   ics_string( $title, $desc, $url, $start, $end, $uid )    -> string  (full VCALENDAR)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WiCalendarExport {

	// ──────────────────────────────────────────────
	// Lead timezone resolution
	// ──────────────────────────────────────────────

	/**
	 * Returns a valid IANA identifier or UTC-offset string for the lead's timezone.
	 * Prefers lead_timezone; falls back to lead_browser_and_os only when it is a
	 * syntactically valid timezone string (not a User-Agent / empty string).
	 *
	 * @param object|array $lead
	 * @return string
	 */
	public static function resolve_lead_tz( $lead ): string {
		if ( is_array( $lead ) ) {
			$lead = (object) $lead;
		}
		$candidates = [
			isset( $lead->lead_timezone )       ? (string) $lead->lead_timezone       : '',
			isset( $lead->lead_browser_and_os ) ? (string) $lead->lead_browser_and_os : '',
		];
		foreach ( $candidates as $raw ) {
			$raw = trim( $raw );
			if ( '' === $raw ) {
				continue;
			}
			$normalised = WiEventSchedule::normalize_tz( $raw );
			if ( 'UTC' !== $normalised || 'UTC' === strtoupper( $raw ) ) {
				return $normalised;
			}
		}
		return 'UTC';
	}

	// ──────────────────────────────────────────────
	// UTC range helpers
	// ──────────────────────────────────────────────

	/**
	 * Returns [start_utc, end_utc] for a live webinar campaign.
	 *
	 * @param object $webinar   Campaign option object.
	 * @param object|array $lead Lead row (needs lead_timezone).
	 * @return DateTimeImmutable[]  [start, end] both in UTC.
	 */
	public static function live_range_utc( $webinar, $lead ): array {
		$duration = ( isset( $webinar->webinar_start_duration ) && (int) $webinar->webinar_start_duration > 0 )
			? (int) $webinar->webinar_start_duration
			: 60;

		// Parse the canonical start from campaign (uses webinar_event_start_gmt or legacy fields).
		$start_dt = WiEventSchedule::from_campaign_live( $webinar );
		if ( ! $start_dt instanceof DateTimeImmutable ) {
			// Fallback: try webinar_date + webinar_start_time in webinar_timezone.
			$tz_raw  = isset( $webinar->webinar_timezone ) ? (string) $webinar->webinar_timezone : 'UTC';
			$tz_norm = WiEventSchedule::normalize_tz( $tz_raw );
			$start_dt = WiEventSchedule::parse_local(
				isset( $webinar->webinar_date ) ? (string) $webinar->webinar_date : '',
				isset( $webinar->webinar_start_time ) ? (string) $webinar->webinar_start_time : '00:00',
				$tz_norm
			);
		}
		if ( ! $start_dt instanceof DateTimeImmutable ) {
			$start_dt = new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
		}

		$start_utc = $start_dt->setTimezone( new DateTimeZone( 'UTC' ) );
		$end_utc   = $start_utc->modify( '+' . $duration . ' minutes' );
		return [ $start_utc, $end_utc ];
	}

	/**
	 * Returns [start_utc, end_utc] for an evergreen slot (date_picked_and_live in lead_timezone).
	 *
	 * @param object $webinar
	 * @param object|array $lead_row
	 * @return DateTimeImmutable[]|null  null on parse failure.
	 */
	public static function evergreen_slot_range_utc( $webinar, $lead_row ): ?array {
		if ( is_array( $lead_row ) ) {
			$lead_row = (object) $lead_row;
		}
		$date_str = isset( $lead_row->date_picked_and_live ) ? (string) $lead_row->date_picked_and_live : '';
		if ( '' === trim( $date_str ) ) {
			return null;
		}
		$tzid = self::resolve_lead_tz( $lead_row );
		$date = WebinarignitionManager::wi_ics_parse_datetime_string( $date_str, $tzid );
		if ( ! $date instanceof DateTime ) {
			return null;
		}
		$duration  = ( isset( $webinar->webinar_start_duration ) && (int) $webinar->webinar_start_duration > 0 )
			? (int) $webinar->webinar_start_duration : 60;
		$start_utc = DateTimeImmutable::createFromMutable( $date )->setTimezone( new DateTimeZone( 'UTC' ) );
		$end_utc   = $start_utc->modify( '+' . $duration . ' minutes' );
		return [ $start_utc, $end_utc ];
	}

	/**
	 * Returns [start_utc, end_utc] for an evergreen fixed-schedule webinar
	 * (host-wall: keeps the configured wall-clock time in auto_timezone_fixed).
	 *
	 * @param object $webinar
	 * @return DateTimeImmutable[]|null
	 */
	public static function evergreen_fixed_range_utc( $webinar ): ?array {
		$tzid = WebinarignitionManager::wi_normalize_tzid(
			(string) ( $webinar->auto_timezone_fixed ?? 'UTC' )
		);
		$date_str = (string) ( $webinar->auto_date_fixed_submit ?? '' );
		$time_str = (string) ( $webinar->auto_time_fixed_submit ?? '' );
		if ( '' === trim( $date_str ) ) {
			return null;
		}
		$tz  = new DateTimeZone( $tzid );
		$dt  = DateTime::createFromFormat( 'm-d-Y h:i A', $date_str . ' ' . $time_str, $tz );
		if ( ! $dt instanceof DateTime ) {
			$dt = DateTime::createFromFormat( 'm-d-Y H:i', $date_str . ' ' . $time_str, $tz );
		}
		if ( ! $dt instanceof DateTime ) {
			return null;
		}
		$duration  = ( isset( $webinar->webinar_start_duration ) && (int) $webinar->webinar_start_duration > 0 )
			? (int) $webinar->webinar_start_duration : 60;
		$start_utc = DateTimeImmutable::createFromMutable( $dt )->setTimezone( new DateTimeZone( 'UTC' ) );
		$end_utc   = $start_utc->modify( '+' . $duration . ' minutes' );
		return [ $start_utc, $end_utc ];
	}

	// ──────────────────────────────────────────────
	// Google Calendar URL
	// ──────────────────────────────────────────────

	/**
	 * Builds a Google Calendar "add event" URL with UTC Zulu timestamps.
	 *
	 * @param string           $title
	 * @param string           $desc
	 * @param string           $location  Webinar URL.
	 * @param DateTimeImmutable $start_utc
	 * @param DateTimeImmutable $end_utc
	 * @return string
	 */
	public static function google_url(
		string $title,
		string $desc,
		string $location,
		DateTimeImmutable $start_utc,
		DateTimeImmutable $end_utc
	): string {
		$fmt   = 'Ymd\THis\Z';
		$dates = $start_utc->format( $fmt ) . '/' . $end_utc->format( $fmt );
		return add_query_arg(
			[
				'action'   => 'TEMPLATE',
				'text'     => rawurlencode( $title ),
				'dates'    => rawurlencode( $dates ),
				'details'  => rawurlencode( $desc ),
				'location' => rawurlencode( $location ),
				'trp'      => 'true',
			],
			'https://calendar.google.com/calendar/render'
		);
	}

	// ──────────────────────────────────────────────
	// ICS string builder
	// ──────────────────────────────────────────────

	/**
	 * Builds a full VCALENDAR string using UTC Zulu timestamps.
	 * No VTIMEZONE block — maximally compatible with Outlook 2007+, Apple Calendar, Google.
	 *
	 * @param string           $title
	 * @param string           $desc      Plain text.
	 * @param string           $url       Webinar join URL.
	 * @param DateTimeImmutable $start_utc
	 * @param DateTimeImmutable $end_utc
	 * @param string           $uid       Stable event UID.
	 * @return string
	 */
	public static function ics_string(
		string $title,
		string $desc,
		string $url,
		DateTimeImmutable $start_utc,
		DateTimeImmutable $end_utc,
		string $uid
	): string {
		$fmt       = 'Ymd\THis\Z';
		$dtstamp   = gmdate( 'Ymd\THis\Z' );
		$esc_title = self::ics_escape( $title );
		$esc_desc  = self::ics_escape( $desc . '\n\nVisit: ' . $url );
		$esc_url   = esc_url_raw( $url );

		$lines = [
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//WebinarIgnition//NONSGML v1.0//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'BEGIN:VEVENT',
			'DTSTART:' . $start_utc->format( $fmt ),
			'DTEND:'   . $end_utc->format( $fmt ),
			'UID:'     . $uid,
			'DTSTAMP:' . $dtstamp,
			'SEQUENCE:0',
			'STATUS:CONFIRMED',
			'TRANSP:OPAQUE',
			'SUMMARY:' . $esc_title,
		];

		// RFC 5545 line-folding for DESCRIPTION (max 75 octets per line).
		foreach ( self::ics_fold( 'DESCRIPTION:' . $esc_desc ) as $folded_line ) {
			$lines[] = $folded_line;
		}
		$lines[] = 'URL;VALUE=URI:' . $esc_url;
		$lines[] = 'END:VEVENT';
		$lines[] = 'END:VCALENDAR';

		return implode( "\r\n", $lines ) . "\r\n";
	}

	// ──────────────────────────────────────────────
	// Internal helpers
	// ──────────────────────────────────────────────

	private static function ics_escape( string $str ): string {
		$str = str_replace( '\\', '\\\\', $str );
		$str = str_replace( ';', '\\;', $str );
		$str = str_replace( ',', '\\,', $str );
		$str = str_replace( "\n", '\\n', $str );
		return $str;
	}

	/**
	 * RFC 5545 §3.1 line folding: lines longer than 75 octets are broken.
	 * Uses mb_strcut() to respect UTF-8 character boundaries when folding.
	 *
	 * @return string[]
	 */
	private static function ics_fold( string $line ): array {
		if ( strlen( $line ) <= 75 ) {
			return [ $line ];
		}
		$result = [];
		$offset = 0;
		$len    = strlen( $line );
		$first  = true;
		while ( $offset < $len ) {
			$max_bytes = $first ? 75 : 74; // continuation lines: SPACE prefix eats 1 octet
			$chunk     = mb_strcut( $line, $offset, $max_bytes, 'UTF-8' );
			if ( '' === $chunk ) {
				break;
			}
			$result[] = $first ? $chunk : ' ' . $chunk;
			$offset  += strlen( $chunk );
			$first    = false;
		}
		return $result;
	}
}
